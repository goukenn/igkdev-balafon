<?php
// @author: C.A.D. BONDJE DOUE
namespace IGK\Tests\System\Modules;

use IGK\Tests\BaseTestCase;
use IGK\System\Modules\Packages\ModulePackage;
use IGK\System\Modules\Packages\ModulePackageException;

class ModulePackageTest extends BaseTestCase
{
    private $tmp;

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/tamtam-pkg-' . bin2hex(random_bytes(4));
        mkdir($this->tmp . '/Modules', 0775, true);
    }

    protected function tearDown(): void
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->tmp, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            $f->isDir() && !$f->isLink() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($this->tmp);
    }

    private function manifest(string $name, string $version = '1.0'): string
    {
        return json_encode(['name' => $name, 'author' => 'A', 'version' => $version]);
    }

    private function zip(array $files): string
    {
        $f = $this->tmp . '/' . bin2hex(random_bytes(4)) . '.zip';
        $z = new \ZipArchive();
        $z->open($f, \ZipArchive::CREATE);
        foreach ($files as $n => $c) {
            $z->addFromString($n, $c);
        }
        $z->close();
        return $f;
    }

    private function refused(callable $fc, string $part): void
    {
        try {
            $fc();
        } catch (ModulePackageException $ex) {
            $this->assertStringContainsString($part, $ex->getMessage());
            return;
        }
        $this->fail('not refused: ' . $part);
    }

    private function pkg(): ModulePackage
    {
        return new ModulePackage($this->tmp . '/Modules');
    }

    public function test_install_download_replace_uninstall()
    {
        $p = $this->pkg();
        $dir = $this->tmp . '/Modules/x/demo';
        // GitHub layout: a top folder; what is outside of it and .git are ignored
        $r = $p->install($this->zip(['repo-main/balafon.module.json' => $this->manifest('x/demo'), 'repo-main/Lib/a.php' => 'one', 'repo-main/.git/hooks/h' => 'h', 'other.txt' => 'o']));
        $this->assertSame(['x/demo', '1.0', ''], array_values($r));
        $this->assertSame('one', file_get_contents($dir . '/Lib/a.php'));
        $this->assertFalse(is_dir($dir . '/.git'));
        // the downloaded archive can be installed again
        $p->archive('x/demo', $zip = $this->tmp . '/out.zip');
        $this->refused(function () use ($p, $zip) {
            $p->install($zip);
        }, 'already installed');
        file_put_contents($dir . '/Lib/a.php', 'changed');
        $r = $p->install($zip, true);
        $this->assertSame('one', file_get_contents($dir . '/Lib/a.php'));
        $this->assertSame('changed', file_get_contents($r['backup'] . '/Lib/a.php'));
        $b = $p->uninstall('x/demo');
        $this->assertFalse(is_dir(dirname($dir)));
        $this->assertSame('one', file_get_contents($b . '/Lib/a.php'));
        $this->assertSame([], glob($this->tmp . '/.modules-backup/.install-*'));
    }

    public function test_refused_archives()
    {
        $p = $this->pkg();
        file_put_contents($this->tmp . '/bad.zip', 'not a zip');
        $this->refused(function () use ($p) {
            $p->install($this->tmp . '/bad.zip');
        }, 'valid zip');
        $this->refused(function () use ($p) {
            $p->install($this->zip(['a.txt' => 'a']));
        }, 'No balafon.module.json');
        $this->refused(function () use ($p) {
            $p->install($this->zip(['a/balafon.module.json' => $this->manifest('x/a'), 'b/balafon.module.json' => $this->manifest('x/b')]));
        }, 'several modules');
        foreach (['../x', 'x/../../y', '/x', '', "x/y\n"] as $n) {
            $this->refused(function () use ($p, $n) {
                $p->install($this->zip(['balafon.module.json' => json_encode(['name' => $n, 'version' => '1']) ]));
            }, 'valid name');
        }
        foreach (['../evil.php', 'a/../../evil.php', '/evil.php', '..\\evil.php'] as $n) {
            $this->refused(function () use ($p, $n) {
                $p->install($this->zip(['balafon.module.json' => $this->manifest('x/a'), $n => 'x']));
            }, 'unsafe path');
        }
        $f = $this->zip(['balafon.module.json' => $this->manifest('x/a'), 'lnk' => '/etc']);
        $z = new \ZipArchive();
        $z->open($f);
        $z->setExternalAttributesName('lnk', \ZipArchive::OPSYS_UNIX, 0120777 << 16);
        $z->close();
        $this->refused(function () use ($p, $f) {
            $p->install($f);
        }, 'unsafe path');
        // a folder that only groups modules (igk/js) is never replaced
        mkdir($this->tmp . '/Modules/grp/sub', 0775, true);
        $this->refused(function () use ($p) {
            $p->install($this->zip(['balafon.module.json' => $this->manifest('grp')]), true);
        }, 'not a module');
    }

    public function test_uninstall_guards()
    {
        $p = $this->pkg();
        $p->install($this->zip(['balafon.module.json' => $this->manifest('x/a'), 'k.txt' => 'k']));
        $p->install($this->zip(['balafon.module.json' => $this->manifest('x/a/sub'), 's.txt' => 's']));
        $this->refused(function () use ($p) {
            $p->uninstall('x/a');
        }, 'contains other modules');
        $this->refused(function () use ($p) {
            $p->uninstall('x/a/sub', ['x/b' => (object) ['require' => ['x.a.sub']]]);
        }, 'required by');
        $this->refused(function () use ($p) {
            $p->uninstall('../Modules/x/a');
        }, 'not found');
        // the archive of a module leaves out the modules it contains
        $p->archive('x/a', $f = $this->tmp . '/a.zip');
        $z = new \ZipArchive();
        $z->open($f);
        $this->assertSame([2, false], [$z->numFiles, $z->locateName('a/sub/s.txt')]);
        $this->assertSame(['x/b'], ModulePackage::dependents('x/a', ['x/b' => ['require' => ['x/a' => '^1.0']], 'x/c' => ['require' => null]]));
    }

    public function test_github_address()
    {
        $z = 'https://codeload.github.com/o/r/zip/';
        $this->assertSame(
            [$z . 'HEAD', $z . 'HEAD', $z . 'HEAD', $z . 'dev/a', $z . 'v1.0'],
            [
                ModulePackage::githubZip('o/r'), ModulePackage::githubZip('https://github.com/o/r.git'), ModulePackage::githubZip('git@github.com:o/r.git'),
                ModulePackage::githubZip('https://github.com/o/r/tree/dev/a'), ModulePackage::githubZip('o/r', 'v1.0'),
            ]
        );
        foreach (['', 'o', 'https://evil.test/o/r', 'https://github.com.evil.test/o/r', 'o/..', 'file:///etc/passwd'] as $u) {
            $this->refused(function () use ($u) {
                ModulePackage::githubZip($u);
            }, 'GitHub repository');
        }
        $this->refused(function () {
            ModulePackage::githubZip('o/r', '../x');
        }, 'branch or tag');
    }
}
