<?php
// @author: C.A.D. BONDJE DOUE
// @file: ModulePackage.php
// @date: 20261211
// @desc: download, removal and installation of the modules
namespace IGK\System\Modules\Packages;

/**
 * File operations on one modules folder (no request, no output). Every refusal is a ModulePackageException.
 * Nothing is ever erased: a removed or replaced module is moved to the backup folder, next to the modules folder so that
 * the move stays on one file system, and out of it so that the core does not list the backup as a module.
 */
class ModulePackage
{
    const MANIFEST = 'balafon.module.json';
    const BACKUP = '.modules-backup';
    /** limits of an installed archive */
    const MAX_FILES = 20000;
    const MAX_BYTES = 268435456;

    /** folder/file names that never go in the archive of a module (at any depth) */
    const EXCLUDE = ['.git', 'node_modules', '.DS_Store', '.idea', '.Caches', '.env', '.env.production'];

    private $root;

    public function __construct(string $modulesDir)
    {
        $d = realpath($modulesDir);
        if ($d === false) {
            throw new ModulePackageException('The modules folder is missing.');
        }
        $this->root = $d;
    }

    /**
     * a name is also a path: segments of letters, digits and underscores (the characters the core keeps in a module name)
     */
    public static function validName(string $name): bool
    {
        return strlen($name) < 200 && preg_match('#^[A-Za-z0-9_]+(/[A-Za-z0-9_]+)*\z#', $name) === 1;
    }

    /**
     * folder of an installed module
     */
    public function dir(string $name): string
    {
        $dir = $this->root . '/' . $name;
        // realpath: a symbolic link must not lead outside of the modules folder
        if (!self::validName($name) || !is_file($dir . '/' . self::MANIFEST)
            || strpos((string) realpath($dir), $this->root . DIRECTORY_SEPARATOR) !== 0) {
            throw new ModulePackageException('Module not found: {0}', $name);
        }
        return $dir;
    }

    /**
     * files of a folder as [relative path (unix separators) => absolute path], sorted; symbolic links are skipped
     * @return array<string,string>
     */
    public static function files(string $root): array
    {
        $r = [];
        $it = new \RecursiveIteratorIterator(
            new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
                function (\SplFileInfo $f) {
                    return !$f->isLink() && !in_array($f->getFilename(), self::EXCLUDE, true);
                }
            ),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($it as $f) {
            if ($f->isFile()) {
                $r[str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1))] = $f->getPathname();
            }
        }
        ksort($r);
        return $r;
    }

    /**
     * modules installed inside the folder of a module (igk/Google holds igk/Google/flutter)
     * @return string[]
     */
    public function nested(string $name): array
    {
        $r = [];
        foreach (array_keys(self::files($this->dir($name))) as $f) {
            if (basename($f) === self::MANIFEST && $f !== self::MANIFEST) {
                $r[] = $name . '/' . dirname($f);
            }
        }
        return $r;
    }

    /**
     * modules of a list that require a module
     * @param iterable $modules name => definition
     * @return string[]
     */
    public static function dependents(string $name, iterable $modules): array
    {
        $norm = function ($s) {
            return strtolower(str_replace(['.', '\\'], '/', trim((string) $s)));
        };
        $r = [];
        foreach ($modules as $k => $m) {
            $m = json_decode((string) json_encode($m), true);
            foreach ((array) ($m['require'] ?? []) as $i => $v) {
                // a list of names, or a map name => version
                if ($norm(is_int($i) ? (is_string($v) ? $v : '') : $i) === $norm($name)) {
                    $r[] = (string) $k;
                    break;
                }
            }
        }
        return $r;
    }

    /**
     * ignore file s
     * @return string 
     */
    public static function IngoreFileSpecification(){
        return "/\/(temp|node_modules)$|\.(balafon|Caches|vscode|env(\.(local|production|ops))?|phpunit|git(ignore)?|gkds|DS_Store|phpunit\.result\.cache)$/";
    }
    /**
     * writes the zip of a module (igk_sys_zip_module): manifest.xml, then the module under its full name, with the modules
     * it contains
     */
    public function archive(string $name, string $zipPath): void
    {
        $dir = $this->dir($name);
        // $nested = array_map(function ($n) use ($name) {
        //     return substr($n, strlen($name) + 1) . '/';
        // }, $this->nested($name));
        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new ModulePackageException('The archive could not be created.');
        }
        igk_sys_zip_module($name, $dir, $zip, self::IngoreFileSpecification());
        // igk_sys_zip_project()
        // foreach (self::files($dir) as $rel => $abs) {
        //     foreach ($nested as $n) {
        //         if (strpos($rel, $n) === 0) {
        //             continue 2;
        //         }
        //     }
        //     $zip->addFile($abs, basename($name) . '/' . $rel);
        // }
        if (!@$zip->close()) {
            throw new ModulePackageException('The archive could not be created.');
        }
    }

    /**
     * removes a module: its folder goes to the backup folder
     * @param iterable $modules installed modules, to find those that require this one
     * @return string path of the backup
     */
    public function uninstall(string $name, iterable $modules = []): string
    {
        $dir = $this->dir($name);
        if ($l = $this->nested($name)) {
            throw new ModulePackageException('This module contains other modules: {0}. Uninstall them first.', implode(', ', $l));
        }
        if ($l = self::dependents($name, $modules)) {
            throw new ModulePackageException('This module is required by: {0}.', implode(', ', $l));
        }
        $backup = $this->backup($name, $dir);
        // rmdir only removes an empty folder: the group folders that still hold a module stay
        for ($p = dirname($dir); $p !== $this->root && @rmdir($p); $p = dirname($p)) {
        }
        return $backup;
    }

    private function backup(string $name, string $dir): string
    {
        $base = dirname($this->root) . '/' . self::BACKUP;
        $this->mkdir($base);
        if (!is_file($base . '/.htaccess')) {
            @file_put_contents($base . '/.htaccess', 'deny from all');
        }
        $to = $base . '/' . str_replace('/', '.', $name) . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3));
        if (!@rename($dir, $to)) {
            throw new ModulePackageException('The module folder could not be moved to the backup folder.');
        }
        return $to;
    }

    private function mkdir(string $dir): void
    {
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new ModulePackageException('The folder could not be created: {0}', basename($dir));
        }
    }

    /**
     * Installs a module from an archive: the module is the folder of the archive that holds balafon.module.json (the root, or
     * a sub folder as in a GitHub archive) and the `name` of that file says where it goes. In an archive of
     * igk_sys_zip_module the folder is the name. The modules it contains are installed with it.
     * @param bool $replace replace the module when it is already installed
     * @return array{name:string,version:string,backup:string,nested:string[]} backup is '' for a new module, nested: names of the modules it contains
     */
    public function install(string $zipPath, bool $replace = false): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::RDONLY) !== true) {
            throw new ModulePackageException('The file is not a valid zip archive.');
        }
        $stage = dirname($this->root) . '/' . self::BACKUP . '/.install-' . bin2hex(random_bytes(6));
        try {
            [$top, $entries, $inner] = $this->inspect($zip);
            $m = json_decode((string) $zip->getFromName($top . self::MANIFEST), true);
            $text = function ($k) use ($m) {
                return is_array($m) && is_scalar($m[$k] ?? null) ? trim((string) $m[$k]) : '';
            };
            $name = str_replace('\\', '/', $text('name'));
            // author and version: the core does not list a module without them
            if (!self::validName($name) || $text('version') === '' || !isset($m['author'])) {
                throw new ModulePackageException('balafon.module.json must give a valid name, a version and an author.');
            }
            if (self::isModuleArchive($zip) && $top !== $name . '/') {
                throw new ModulePackageException('The folder of the archive does not match the name of the module: {0}', $name);
            }
            $nested = [];
            foreach ($inner as $n) {
                $n = $name . '/' . $n;
                if (self::validName($n)) {
                    $nested[] = $n;
                }
            }
            $target = $this->root . '/' . $name;
            $exists = file_exists($target) || is_link($target);
            if ($exists) {
                if (!is_file($target . '/' . self::MANIFEST)) {
                    throw new ModulePackageException('The folder {0} already exists and is not a module.', $name);
                }
                if (!$replace) {
                    throw new ModulePackageException('The module {0} is already installed. Tick "Replace" to update it.', $name);
                }
                $this->dir($name);
                // the folder is replaced as a whole: a module it holds must be in the archive too, or it would be lost
                if ($l = array_diff($this->nested($name), $nested)) {
                    throw new ModulePackageException('The archive does not hold these installed modules: {0}. Uninstall them first.', implode(', ', $l));
                }
            }
            // the parent folders must not go through a link that leaves the modules folder
            for ($p = dirname($target); !is_dir($p); $p = dirname($p)) {
            }
            if (strpos(realpath($p) . DIRECTORY_SEPARATOR, $this->root . DIRECTORY_SEPARATOR) !== 0) {
                throw new ModulePackageException('balafon.module.json must give a valid name, a version and an author.');
            }
            $this->extract($zip, $top, $entries, $stage);
            $this->mkdir(dirname($target));
            $backup = $exists ? $this->backup($name, $target) : '';
            if (!@rename($stage, $target)) {
                if ($backup !== '') {
                    @rename($backup, $target);
                }
                throw new ModulePackageException('The module could not be written to the modules folder.');
            }
            return ['name' => $name, 'version' => $text('version'), 'backup' => $backup, 'nested' => $nested];
        } finally {
            $zip->close();
            self::erase($stage);
        }
    }

    /**
     * checks every entry of the archive and finds the module in it
     * @return array{0:string,1:string[],2:string[]} folder of the module in the archive ('' or 'a/b/'), files of that folder,
     * folders of the modules it contains (relative to it)
     */
    private function inspect(\ZipArchive $zip): array
    {
        if ($zip->numFiles > self::MAX_FILES) {
            throw new ModulePackageException('The archive is too large.');
        }
        $names = [];
        $size = 0;
        $tops = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $st = $zip->statIndex($i);
            $n = (string) $st['name'];
            $size += $st['size'];
            $attr = $os = 0;
            $link = $zip->getExternalAttributesIndex($i, $os, $attr)
                && $os === \ZipArchive::OPSYS_UNIX && (($attr >> 16) & 0170000) === 0120000;
            if ($n === '' || $link || preg_match('#^/|\\\\|[\x00-\x1f:]|(^|/)\.\.?(/|\z)|//#', $n)) {
                throw new ModulePackageException('The archive holds an unsafe path.');
            }
            if ($size > self::MAX_BYTES) {
                throw new ModulePackageException('The archive is too large.');
            }
            if (substr($n, -1) !== '/') {
                $names[] = $n;
                if (basename($n) === self::MANIFEST && strpos($n, '__MACOSX/') !== 0) {
                    $tops[] = substr($n, 0, -strlen(self::MANIFEST));
                }
            }
        }
        if (!$tops) {
            throw new ModulePackageException('No balafon.module.json in the archive: this is not a Balafon module.');
        }
        usort($tops, function ($a, $b) {
            return substr_count($a, '/') - substr_count($b, '/');
        });
        if (count($tops) > 1 && substr_count($tops[0], '/') === substr_count($tops[1], '/')) {
            throw new ModulePackageException('The archive holds several modules: install them one by one.');
        }
        $top = $tops[0];
        $files = array_values(array_filter($names, function ($n) use ($top) {
            // a version control folder of an archive could hold hooks: it is not part of a module
            return strncmp($n, $top, strlen($top)) === 0
                && !preg_match('#(^|/)(\.git|__MACOSX|\.DS_Store)(/|\z)#', substr($n, strlen($top)));
        }));
        $inner = [];
        foreach ($files as $n) {
            $n = substr($n, strlen($top));
            if (basename($n) === self::MANIFEST && $n !== self::MANIFEST) {
                $inner[] = dirname($n);
            }
        }
        return [$top, $files, $inner];
    }

    /**
     * true for an archive of igk_sys_zip_module: its root holds a manifest.xml of type `module`
     */
    private static function isModuleArchive(\ZipArchive $zip): bool
    {
        $src = $zip->getFromName('manifest.xml', 65536);
        $xml = $src ? @simplexml_load_string($src, \SimpleXMLElement::class, LIBXML_NONET) : false;
        return $xml && (string) $xml['type'] === 'module';
    }

    private function extract(\ZipArchive $zip, string $top, array $files, string $to): void
    {
        $left = self::MAX_BYTES;
        foreach ($files as $n) {
            $out = $to . '/' . substr($n, strlen($top));
            $this->mkdir(dirname($out));
            $in = $zip->getStream($n);
            $h = $in ? @fopen($out, 'wb') : false;
            // the size announced by an archive can be false: the bytes really written are counted
            $done = $h ? stream_copy_to_stream($in, $h, $left + 1) : false;
            $in && fclose($in);
            $h && fclose($h);
            if ($done === false) {
                throw new ModulePackageException('The module could not be written to the modules folder.');
            }
            $left -= $done;
            if ($left < 0) {
                throw new ModulePackageException('The archive is too large.');
            }
        }
    }

    /**
     * removes a working folder
     */
    private static function erase(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($dir);
    }

    /**
     * Address of the zip of a GitHub repository: `owner/repo`, its https or ssh address, or the page of a branch or a tag.
     * The host is always GitHub's, whatever was typed.
     * @param string $ref branch, tag or commit ('' = the one of the address, else the default branch)
     */
    public static function githubZip(string $repo, string $ref = ''): string
    {
        $repo = preg_replace('#^(git@github\.com:|(https?://)?(www\.)?github\.com/)#i', '', trim($repo));
        if (!preg_match('#^([A-Za-z0-9][A-Za-z0-9-]*)/([\w.-]+?)(?:\.git)?(?:/tree/([^?\#]+?))?/?\z#', $repo, $m) || in_array($m[2], ['.', '..'], true)) {
            throw new ModulePackageException('This is not the address of a GitHub repository.');
        }
        $ref = trim($ref) !== '' ? trim($ref) : ($m[3] ?? '');
        if ($ref !== '' && (!preg_match('#^[\w./+@-]+\z#', $ref) || strpos($ref, '..') !== false)) {
            throw new ModulePackageException('The branch or tag is not valid.');
        }
        return 'https://codeload.github.com/' . $m[1] . '/' . $m[2] . '/zip/' . ($ref === '' ? 'HEAD' : implode('/', array_map('rawurlencode', explode('/', $ref))));
    }

    /**
     * downloads a file over https (certificate checked), within a size limit
     */
    public static function fetch(string $url, string $file, int $max = 67108864): void
    {
        $h = fopen($file, 'wb');
        $c = curl_init($url);
        curl_setopt_array($c, [
            CURLOPT_FILE => $h,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 100,
            CURLOPT_USERAGENT => 'balafon-module-installer',
            CURLOPT_FAILONERROR => true,
            CURLOPT_NOPROGRESS => false,
            CURLOPT_PROGRESSFUNCTION => function ($c, $total, $now) use ($max) {
                return $now > $max || $total > $max ? 1 : 0;
            },
        ]);
        $ok = curl_exec($c);
        $code = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        $err = curl_errno($c);
        fclose($h);
        if ($ok) {
            return;
        }
        if ($code === 404) {
            throw new ModulePackageException('Repository, branch or tag not found on GitHub (a private repository cannot be installed).');
        }
        if ($err === CURLE_ABORTED_BY_CALLBACK) {
            throw new ModulePackageException('The archive is too large.');
        }
        throw new ModulePackageException('The download from GitHub failed.');
    }
}
