<?php
// @author: C.A.D. BONDJE DOUE
// @file: MySQLDumpHelperTest.php
// @date: 20261223 14:00:00
namespace IGK\Tests\System\Database\MySQL\Helper;

use IGK\System\Database\MySQL\Helper\MySQLDumpHelper;
use IGK\Tests\BaseTestCase;
use IGKException;

/**
 * test the mysqldump helper with fake clients
 */
class MySQLDumpHelperTest extends BaseTestCase
{
    private $dir;
    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/igk-dump-' . uniqid();
        mkdir($this->dir);
    }
    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*'));
        rmdir($this->dir);
        parent::tearDown();
    }
    private function client(string $body): string
    {
        $f = $this->dir . '/client';
        file_put_contents($f, "#!/bin/sh\n" . $body . "\n");
        chmod($f, 0700);
        return $f;
    }
    public function test_dump_is_compressed()
    {
        $out = $this->dir . '/a.sql.gz';
        MySQLDumpHelper::Dump($this->client('echo "-- ok"'), ['password' => 'secret'], 'db', $out);
        $this->assertSame("-- ok\n", gzdecode(file_get_contents($out)));
    }
    public function test_failed_dump_leaves_no_file()
    {
        $out = $this->dir . '/a.sql.gz';
        $message = null;
        try {
            MySQLDumpHelper::Dump($this->client('echo partial; echo denied >&2; exit 2'), [], 'db', $out);
        } catch (IGKException $ex) {
            $message = $ex->getMessage();
        }
        $this->assertStringContainsString('denied', (string)$message);
        $this->assertSame([$this->dir . '/client'], glob($this->dir . '/*'));
    }
    public function test_password_is_not_on_command_line()
    {
        $out = $this->dir . '/a.sql.gz';
        MySQLDumpHelper::Dump($this->client('echo "$@"'), ['password' => 'secret'], 'db', $out);
        $this->assertStringNotContainsString('secret', gzdecode(file_get_contents($out)));
    }
    public function test_option_file_escape()
    {
        $this->assertSame("[client]\npassword=\"a\\\"b\\\\c#\"\n", MySQLDumpHelper::OptionFileContent(['password' => 'a"b\\c#']));
    }
    public function test_restore_sends_the_whole_dump()
    {
        $sql = str_repeat("INSERT INTO a VALUES (1);\n", 20000) . "-- Dump completed on 2026-12-23\n";
        file_put_contents($this->dir . '/a.sql.gz', gzencode($sql));
        $client = $this->client('case "$*" in *--execute*) exit 1;; esac; cat > ' . $this->dir . '/received');
        MySQLDumpHelper::Restore($client, [], 'db', $this->dir . '/a.sql.gz');
        $this->assertSame($sql, file_get_contents($this->dir . '/received'));
    }
    public function test_restore_reports_client_error()
    {
        file_put_contents($this->dir . '/a.sql.gz', gzencode(str_repeat("x\n", 200000) . '-- Dump completed'));
        $this->expectException(IGKException::class);
        $this->expectExceptionMessage('denied');
        MySQLDumpHelper::Restore($this->client('echo denied >&2; exit 1'), [], 'db', $this->dir . '/a.sql.gz');
    }
    public function test_incomplete_files_are_refused()
    {
        $f = $this->dir . '/a.sql.gz';
        $data = gzencode(random_bytes(200000) . "\n-- Dump completed");
        file_put_contents($f, $data);
        $this->assertTrue(MySQLDumpHelper::IsComplete($f));
        file_put_contents($f, substr($data, 0, 100000));
        $this->assertFalse(MySQLDumpHelper::IsComplete($f));
        file_put_contents($f, gzencode('SELECT 1;'));
        $this->assertFalse(MySQLDumpHelper::IsComplete($f));
        file_put_contents($f, '-- Dump completed');
        $this->assertFalse(MySQLDumpHelper::IsComplete($f));
        $this->assertFalse(MySQLDumpHelper::IsComplete($this->dir . '/none'));
    }
    /**
     * same effect as a PHP built with --enable-sigchild: proc_close returns -1
     */
    public function test_exit_code_when_proc_close_can_not_read_it()
    {
        if (!function_exists('pcntl_signal')) {
            $this->markTestSkipped('pcntl is required');
        }
        $out = $this->dir . '/a.sql.gz';
        $message = null;
        pcntl_signal(SIGCHLD, SIG_IGN);
        try {
            MySQLDumpHelper::Dump($this->client('echo "-- Dump completed"'), [], 'db', $out);
            MySQLDumpHelper::Restore($this->client('cat > /dev/null'), [], 'db', $out);
            try {
                MySQLDumpHelper::Restore($this->client('exit 3'), [], 'db', $out);
            } catch (IGKException $ex) {
                $message = $ex->getMessage();
            }
        } finally {
            pcntl_signal(SIGCHLD, SIG_DFL);
        }
        $this->assertTrue(MySQLDumpHelper::IsComplete($out));
        $this->assertSame('mysql exit code: 3', $message);
    }
    public function test_locate_unknown_path()
    {
        $this->assertNull(MySQLDumpHelper::Locate($this->dir . '/none'));
    }
}
