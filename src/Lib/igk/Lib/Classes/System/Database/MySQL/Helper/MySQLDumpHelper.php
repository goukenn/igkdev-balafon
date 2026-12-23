<?php
// @author: C.A.D. BONDJE DOUE
// @file: MySQLDumpHelper.php
// @date: 20261223 14:00:00
namespace IGK\System\Database\MySQL\Helper;

use IGK\Helper\IO;
use IGKException;

/**
 * backup and restore a database with the mysql command line clients (gzip compressed sql files)
 * @package IGK\System\Database\MySQL\Helper
 */
class MySQLDumpHelper
{
    /**
     * configuration key: full path to the mysqldump client
     */
    const CONFIG_BIN = 'mysqldump_bin';
    /**
     * configuration key: full path to the mysql client, used to restore
     */
    const CONFIG_CLIENT_BIN = 'mysql_bin';
    /**
     * names of the restore client
     */
    const CLIENT_NAMES = ['mysql', 'mariadb'];
    /**
     * message of a failed write
     */
    const WRITE_ERROR = 'can not write the dump, is the disk full?';
    /**
     * extension of the generated files
     */
    const EXTENSION = '.sql.gz';
    /**
     * locate a client: the configured path first, then the PATH and the usual folders
     * @param null|string $bin configured path
     * @param string[] $names client names, by order of preference
     * @return null|string
     */
    public static function Locate(?string $bin = null, array $names = ['mysqldump', 'mariadb-dump']): ?string
    {
        if ($bin) {
            return @is_executable($bin) ? $bin : null;
        }
        $dirs = array_filter(explode(PATH_SEPARATOR, (string)getenv('PATH')));
        $dirs = array_merge($dirs, ['/usr/bin', '/usr/local/bin', '/usr/local/mysql/bin', '/opt/homebrew/bin']);
        foreach ($names as $name) {
            foreach (array_unique($dirs) as $dir) {
                $file = rtrim($dir, '/') . '/' . $name;
                if (@is_file($file) && @is_executable($file)) {
                    return $file;
                }
            }
        }
        return null;
    }
    /**
     * check if a client comes from MariaDB. Its dumps give a value to the generated columns, MySQL refuses to restore them.
     * @param string $bin
     * @return bool
     */
    public static function IsMariaDb(string $bin): bool
    {
        return stripos((string)@shell_exec(escapeshellarg($bin) . ' --version 2>/dev/null'), 'mariadb') !== false;
    }
    /**
     * dump a database to a gzip file. The target only exists when the dump is complete.
     * @param string $bin mysqldump client
     * @param array $access server, port, user, password
     * @param string $dbname
     * @param string $target output file
     * @return void
     * @throws IGKException
     */
    public static function Dump(string $bin, array $access, string $dbname, string $target): void
    {
        if (!function_exists('proc_open') || !function_exists('gzopen')) {
            throw new IGKException('proc_open and zlib are required');
        }
        IO::CreateDir(dirname($target));
        $part = $target . '.part';
        $option_file = tempnam(sys_get_temp_dir(), 'igk');
        $error_file = tempnam(sys_get_temp_dir(), 'igk');
        $gz = null;
        try {
            // the password goes through a private option file (tempnam: 0600), never on the command line
            if (!$option_file || !$error_file ||
                (file_put_contents($option_file, self::OptionFileContent($access)) === false)) {
                throw new IGKException('can not write the temporary files');
            }
            if (!($gz = @gzopen($part, 'wb6'))) {
                throw new IGKException('can not write in the backup folder');
            }
            @chmod($part, 0600);
            $args = [
                $bin,
                '--defaults-extra-file=' . $option_file,
                '--single-transaction',
                '--quick',
                '--no-tablespaces',
                '--hex-blob',
                '--default-character-set=utf8mb4'
            ];
            $ignore = [];
            // the MariaDB client gives a value to the generated columns and MySQL refuses it:
            // the rows of these tables are written here. They come first, views may use them.
            if (self::IsMariaDb($bin) && ($db = self::_Connect($access, $dbname))) {
                foreach (self::_GeneratedTables($db, $dbname) as $table => $columns) {
                    self::_DumpPart(array_merge($args, ['--no-data', '--skip-triggers', '--', $dbname, $table]), $gz, $error_file);
                    self::_DumpRows($db, $table, $columns, $gz);
                    self::_DumpPart(array_merge($args, ['--no-data', '--no-create-info', '--triggers', '--', $dbname, $table]), $gz, $error_file);
                    $ignore[] = '--ignore-table=' . $dbname . '.' . $table;
                }
                $db->close();
            }
            self::_DumpPart(array_merge($args, $ignore, ['--', $dbname]), $gz, $error_file);
            $closed = gzclose($gz);
            $gz = null;
            if (!$closed) {
                throw new IGKException(self::WRITE_ERROR);
            }
            if (!rename($part, $target)) {
                throw new IGKException('can not store the dump file');
            }
        } finally {
            if ($gz) {
                gzclose($gz);
            }
            foreach ([$part, $option_file, $error_file] as $f) {
                if ($f && is_file($f)) {
                    @unlink($f);
                }
            }
        }
    }
    /**
     * shell command that also writes its exit code on the descriptor 3.
     * When PHP is built with --enable-sigchild (some hosting providers) proc_close always returns -1.
     * @param string[] $args
     * @return string
     */
    private static function _Command(array $args): string
    {
        return '(' . implode(' ', array_map('escapeshellarg', $args)) . ') 3>&-; code=$?; echo $code >&3; exit $code';
    }
    /**
     * end a process started with _Command
     * @param resource $process
     * @param resource $pipe descriptor 3
     * @return int exit code, -1 if it is unknown
     */
    private static function _Close($process, $pipe): int
    {
        $status = trim((string)stream_get_contents($pipe));
        fclose($pipe);
        $code = proc_close($process);
        return is_numeric($status) ? (int)$status : $code;
    }
    /**
     * run mysqldump and append its output to the gzip file
     * @param string[] $args
     * @param resource $gz
     * @param string $error_file
     * @throws IGKException
     */
    private static function _DumpPart(array $args, $gz, string $error_file): void
    {
        // stderr goes to a file: an unread pipe could block the process
        $process = proc_open(self::_Command($args), [
            0 => ['file', '/dev/null', 'r'],
            1 => ['pipe', 'w'],
            2 => ['file', $error_file, 'w'],
            3 => ['pipe', 'w']
        ], $pipes);
        if (!is_resource($process)) {
            throw new IGKException('can not start mysqldump');
        }
        $written = true;
        while ($written && !feof($pipes[1])) {
            $data = fread($pipes[1], 65536);
            if ($data === false) {
                break;
            }
            $written = ($data === '') || (gzwrite($gz, $data) === strlen($data));
        }
        fclose($pipes[1]);
        $code = self::_Close($process, $pipes[3]);
        if (!$written) {
            throw new IGKException(self::WRITE_ERROR);
        }
        if ($code !== 0) {
            throw new IGKException(trim((string)file_get_contents($error_file)) ?: 'mysqldump exit code: ' . $code);
        }
    }
    /**
     * open a connection that reads the data as mysqldump does: utf8mb4, UTC, one snapshot
     * @param array $access
     * @param string $dbname
     * @return \mysqli
     * @throws IGKException
     */
    private static function _Connect(array $access, string $dbname)
    {
        $db = mysqli_init();
        if (!@$db->real_connect($access['server'] ?? null, $access['user'] ?? null, $access['password'] ?? null, $dbname, (int)($access['port'] ?? 0) ?: null)) {
            throw new IGKException('can not connect to the database: ' . mysqli_connect_error());
        }
        $db->set_charset('utf8mb4');
        foreach (["SET SESSION time_zone='+00:00'", 'SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ', 'START TRANSACTION WITH CONSISTENT SNAPSHOT'] as $q) {
            self::_Query($db, $q);
        }
        return $db;
    }
    /**
     * send a query, any error is an exception whatever the PHP version is
     * @param \mysqli $db
     * @param string $query
     * @param int $mode
     * @return \mysqli_result|bool
     * @throws IGKException
     */
    private static function _Query($db, string $query, int $mode = MYSQLI_STORE_RESULT)
    {
        if (!($r = $db->query($query, $mode))) {
            throw new IGKException($db->error);
        }
        return $r;
    }
    /**
     * tables with generated columns of a MySQL server
     * @param \mysqli $db
     * @param string $dbname
     * @return array<string, array<string, string>> table => [column => type], without the generated columns
     */
    private static function _GeneratedTables($db, string $dbname): array
    {
        if (stripos($db->server_info, 'mariadb') !== false) {
            return [];
        }
        $schema = "'" . $db->real_escape_string($dbname) . "'";
        $r = self::_Query($db, 'SELECT c.table_name, c.column_name, c.data_type, c.extra FROM information_schema.columns c ' .
            "INNER JOIN information_schema.tables t ON t.table_schema=c.table_schema AND t.table_name=c.table_name AND t.table_type='BASE TABLE' " .
            "WHERE c.table_schema=$schema ORDER BY c.table_name, c.ordinal_position");
        $tables = $found = [];
        while ($row = $r->fetch_row()) {
            // not DEFAULT_GENERATED: it is only an expression used as default value
            if (preg_match('/\b(VIRTUAL|STORED) GENERATED\b/i', $row[3])) {
                $found[$row[0]] = 1;
            } else {
                $tables[$row[0]][$row[1]] = strtolower($row[2]);
            }
        }
        return array_intersect_key($tables, $found);
    }
    /**
     * write the rows of a table, with the name of the columns
     * @param \mysqli $db
     * @param string $table
     * @param array<string, string> $columns column => type
     * @param resource $gz
     * @throws IGKException
     */
    private static function _DumpRows($db, string $table, array $columns, $gz): void
    {
        $id = function ($n) {
            return '`' . str_replace('`', '``', $n) . '`';
        };
        $select = $hex = [];
        foreach ($columns as $n => $type) {
            $hex[] = $h = (bool)preg_match('/blob|binary|^bit$|geom|point|linestring|polygon/', $type);
            $select[] = $h ? 'HEX(' . $id($n) . ')' : $id($n);
        }
        $insert = 'INSERT INTO ' . $id($table) . ' (' . implode(', ', array_map($id, array_keys($columns))) . ") VALUES\n";
        $write = function (string $data) use ($gz) {
            if (gzwrite($gz, $data) !== strlen($data)) {
                throw new IGKException(self::WRITE_ERROR);
            }
        };
        $write("\nSET NAMES utf8mb4;\nSET @IGK_TIME_ZONE=@@TIME_ZONE, TIME_ZONE='+00:00';\n" .
            "SET @IGK_FK=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0;\nSET @IGK_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n");
        $r = self::_Query($db, 'SELECT ' . implode(', ', $select) . ' FROM ' . $id($table), MYSQLI_USE_RESULT);
        $size = 0;
        while ($row = $r->fetch_row()) {
            $values = [];
            foreach ($row as $k => $v) {
                $values[] = is_null($v) ? 'NULL' : (($hex[$k] && ($v !== '')) ? '0x' . $v : "'" . $db->real_escape_string($v) . "'");
            }
            $line = '(' . implode(',', $values) . ')';
            // statements of about 512 KB, under the default max_allowed_packet
            if ($size && ($size + strlen($line) > 524288)) {
                $write(";\n");
                $size = 0;
            }
            $write(($size ? ",\n" : $insert) . $line);
            $size += strlen($line);
        }
        if ($db->errno) {
            throw new IGKException($db->error);
        }
        $r->free();
        $write(($size ? ";\n" : '') . "SET TIME_ZONE=@IGK_TIME_ZONE;\nSET FOREIGN_KEY_CHECKS=@IGK_FK;\nSET SQL_MODE=@IGK_SQL_MODE;\n\n");
    }
    /**
     * check that a file is a readable gzip with a complete dump
     * @param string $file
     * @return bool
     */
    public static function IsComplete(string $file): bool
    {
        if (!is_file($file) || (file_get_contents($file, false, null, 0, 2) !== "\x1f\x8b") || !($gz = @gzopen($file, 'rb'))) {
            return false;
        }
        $tail = '';
        while (!gzeof($gz)) {
            $data = @gzread($gz, 65536);
            if (($data === false) || ($data === '')) {
                break;
            }
            $tail = substr($tail . $data, -512);
        }
        $complete = gzeof($gz);
        gzclose($gz);
        // mysqldump writes this comment last
        return $complete && (strpos($tail, '-- Dump completed') !== false);
    }
    /**
     * restore a database from a gzip file created by Dump. Tables of the file are replaced, the others are kept.
     * @param string $bin mysql client
     * @param array $access server, port, user, password
     * @param string $dbname
     * @param string $file
     * @return void
     * @throws IGKException
     */
    public static function Restore(string $bin, array $access, string $dbname, string $file): void
    {
        if (!function_exists('proc_open') || !function_exists('gzopen')) {
            throw new IGKException('proc_open and zlib are required');
        }
        if (!self::IsComplete($file)) {
            throw new IGKException('the file is damaged or is not a complete dump');
        }
        $option_file = tempnam(sys_get_temp_dir(), 'igk');
        $error_file = tempnam(sys_get_temp_dir(), 'igk');
        $gz = null;
        try {
            if (!$option_file || !$error_file ||
                (file_put_contents($option_file, self::OptionFileContent($access)) === false)) {
                throw new IGKException('can not write the temporary files');
            }
            $args = [$bin, '--defaults-extra-file=' . $option_file, '--default-character-set=utf8mb4'];
            // MySQL 8.4+ refuses foreign keys on non unique columns, even if the dumped database has some.
            // The variable is unknown elsewhere, and may be denied: only use it when it is accepted.
            $init = '--init-command=SET SESSION restrict_fk_on_non_standard_key=OFF';
            if (self::_Run(array_merge($args, [$init, '--execute=SELECT 1', '--', $dbname]), $error_file) === 0) {
                $args[] = $init;
            }
            if (!($gz = @gzopen($file, 'rb'))) {
                throw new IGKException('can not read the dump file');
            }
            $code = self::_Run(array_merge($args, ['--', $dbname]), $error_file, $gz);
            if ($code !== 0) {
                throw new IGKException(trim((string)file_get_contents($error_file)) ?: 'mysql exit code: ' . $code);
            }
        } finally {
            if ($gz) {
                gzclose($gz);
            }
            foreach ([$option_file, $error_file] as $f) {
                if ($f && is_file($f)) {
                    @unlink($f);
                }
            }
        }
    }
    /**
     * run a command, with the content of a gzip stream as input
     * @param string[] $args
     * @param string $error_file
     * @param null|resource $gz
     * @return int exit code
     * @throws IGKException
     */
    private static function _Run(array $args, string $error_file, $gz = null): int
    {
        $process = proc_open(self::_Command($args), [
            0 => $gz ? ['pipe', 'r'] : ['file', '/dev/null', 'r'],
            1 => ['file', '/dev/null', 'w'],
            2 => ['file', $error_file, 'w'],
            3 => ['pipe', 'w']
        ], $pipes);
        if (!is_resource($process)) {
            throw new IGKException('can not start the mysql client');
        }
        $sent = true;
        if ($gz) {
            while ($sent && !gzeof($gz)) {
                $data = gzread($gz, 65536);
                if (($data === false) || ($data === '')) {
                    $sent = false;
                }
                // a pipe may accept a part of the data only; 0 or false: the client stopped
                while ($sent && ($data !== '')) {
                    $n = @fwrite($pipes[0], $data);
                    $sent = (bool)$n;
                    $data = $sent ? (string)substr($data, $n) : $data;
                }
            }
            fclose($pipes[0]);
        }
        $code = self::_Close($process, $pipes[3]);
        return (!$sent && ($code === 0)) ? -1 : $code;
    }
    /**
     * content of the option file that carries the connection settings
     * @param array $access
     * @return string
     */
    public static function OptionFileContent(array $access): string
    {
        $out = "[client]\n";
        foreach (['host' => 'server', 'port' => 'port', 'user' => 'user', 'password' => 'password'] as $k => $n) {
            $v = (string)($access[$n] ?? '');
            if ($v !== '') {
                $v = str_replace(['\\', '"', "\n", "\r"], ['\\\\', '\\"', '\\n', '\\r'], $v);
                $out .= $k . '="' . $v . "\"\n";
            }
        }
        return $out;
    }
}
