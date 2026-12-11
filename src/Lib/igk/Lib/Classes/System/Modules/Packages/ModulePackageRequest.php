<?php
// @author: C.A.D. BONDJE DOUE
// @file: ModulePackageRequest.php
// @date: 20261211
// @desc: module operations asked by a page of the CPanel
namespace IGK\System\Modules\Packages;

use IGK\System\Controllers\ApplicationModules;
use IGK\System\IO\Cache\FS;
use function igk_resources_gets as __;

/**
 * Reads the request, checks the rights and runs the operation. The caller only shows the result, so the CPanel page and
 * a dashboard module share the same rules.
 */
class ModulePackageRequest
{
    /**
     * POST: installs a module from a zip (file `archive`) or from a GitHub repository (`source`=github, `repo`, `ref`);
     * `replace` allows the replacement of an installed module
     * @return array{ok:bool,status:int,message:string}
     */
    public static function install(): array
    {
        return self::run(function (ModulePackage $package) {
            @set_time_limit(180);
            $tmp = null;
            try {
                if (igk_getr('source') === 'github') {
                    $url = ModulePackage::githubZip((string) igk_getr('repo', ''), (string) igk_getr('ref', ''));
                    $zip = $tmp = tempnam(sys_get_temp_dir(), 'blf-mod-');
                    ModulePackage::fetch($url, $zip);
                } else {
                    $f = $_FILES['archive'] ?? null;
                    $code = is_array($f) && is_int($f['error']) ? $f['error'] : UPLOAD_ERR_NO_FILE;
                    if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
                        throw new ModulePackageException('The file is larger than the upload limit of the server ({0}).', ini_get('upload_max_filesize'));
                    }
                    if ($code !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
                        throw new ModulePackageException('Choose a zip file.');
                    }
                    $zip = $f['tmp_name'];
                }
                $r = $package->install($zip, (string) igk_getr('replace', '') !== '');
            } finally {
                $tmp && @unlink($tmp);
            }
            $msg = __('Module {0} (version {1}) installed.', $r['name'], $r['version']);
            if ($r['backup'] !== '') {
                $msg .= ' ' . __('Backup of the previous version: {0}', ModulePackage::BACKUP . '/' . basename($r['backup']));
            }
            if ($r['nested']) {
                $msg .= ' ' . __('Included modules: {0}', implode(', ', $r['nested']));
            }
            return [array_merge([$r['name']], $r['nested']), $msg];
        });
    }

    /**
     * POST: removes a module (`name`); its folder goes to the backup folder
     * @return array{ok:bool,status:int,message:string}
     */
    public static function uninstall(): array
    {
        return self::run(function (ModulePackage $package) {
            $name = (string) igk_getr('name', '');
            if (self::isLocked($name)) {
                throw new ModulePackageException('The active dashboard cannot be uninstalled.');
            }
            $backup = $package->uninstall($name, self::manifests());
            return [[$name], __('Module {0} uninstalled. Backup: {1}', $name, ModulePackage::BACKUP . '/' . basename($backup))];
        });
    }

    /**
     * GET: sends the zip of a module (`name`) and ends the request
     */
    public static function download()
    {
        $tmp = null;
        $name = (string) igk_getr('name', '');
        $status = 403;
        if (igk_is_conf_connected()) {
            $tmp = tempnam(sys_get_temp_dir(), 'blf-mod-');
            try {
                self::package()->archive($name, $tmp);
                $status = 200;
            } catch (ModulePackageException $ex) {
                $status = 404;
            }
        }
        self::clean();
        igk_set_header($status);
        if ($status === 200) {
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="' . str_replace('/', '-', $name) . '-' . date('Ymd') . '.zip"');
            header('Content-Length: ' . filesize($tmp));
            header('Cache-Control: private, no-store');
            readfile($tmp);
        }
        isset($tmp) && @unlink($tmp);
        igk_exit();
    }

    /**
     * the module that draws the CPanel cannot be removed from it
     */
    public static function isLocked(string $name): bool
    {
        $active = strtolower(trim((string) (igk_configs()->configuration_dashboard ?? '')));
        return $active !== '' && strtolower($name) === $active;
    }

    /**
     * drops what was already written: the answer is a file or a JSON document
     */
    public static function clean(): void
    {
        while (ob_get_level()) {
            ob_end_clean();
        }
    }

    /**
     * definitions of the installed modules, read from their files (the list of the core is a cache)
     */
    private static function manifests(): array
    {
        $r = [];
        foreach (igk_get_modules() ?? [] as $name => $m) {
            $f = igk_get_module_dir() . '/' . $name . '/' . ModulePackage::MANIFEST;
            $r[$name] = (is_file($f) ? json_decode((string) file_get_contents($f)) : null) ?? $m;
        }
        return $r;
    }

    private static function package(): ModulePackage
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new ModulePackageException('The zip extension of PHP is missing.');
        }
        return new ModulePackage(igk_get_module_dir());
    }

    /**
     * Updates the caches that depend on the installed modules, and only those: a scan of all the modules or a rebuild of all
     * the caches takes from twenty seconds to more than a minute. The lists are written rather than deleted because a
     * running request may still count on the files.
     * @param string[] $names the modules that were installed or removed
     */
    private static function refresh(array $names): void
    {
        $list = igk_get_modules() ?? [];
        foreach ($names as $name) {
            $f = igk_get_module_dir() . '/' . $name . '/' . ModulePackage::MANIFEST;
            unset($list[$name]);
            $m = is_file($f) ? json_decode((string) file_get_contents($f)) : null;
            // same condition as the list of the core
            if ($m && igk_is_valid_module_info($m)) {
                $list[$name] = $m;
            }
        }
        ksort($list);
        if ($cache = ApplicationModules::GetCacheFile()) {
            igk_io_w2file($cache, json_encode($list, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }
        $boot = array_filter($list, function ($m) {
            return !empty($m->autoload);
        });
        igk_io_w2file(igk_io_cachedir() . '/.modules.boot.cache', serialize(array_keys($boot)));
        ($f = ApplicationModules::GetSystemRequireCachedFile()) && @unlink($f);
        // after the shutdown hook of the core, which may write this file: a partial list would hide the files it does not hold
        $files = FS::CacheFile();
        register_shutdown_function(function () use ($files) {
            is_file($files) && @unlink($files);
        });
        function_exists('opcache_reset') && @opcache_reset();
    }

    /**
     * Administrators only, with the token of the form. The token is not renewed: the page stays open with its other forms.
     */
    private static function run(callable $operation): array
    {
        if (!igk_server()->ispost() || !igk_is_conf_connected() || !igk_valid_cref()) {
            return ['ok' => false, 'status' => 403, 'message' => __('Request refused: reload the page and try again.')];
        }
        try {
            [$names, $message] = $operation(self::package());
        } catch (ModulePackageException $ex) {
            return ['ok' => false, 'status' => 422, 'message' => __($ex->getMessage(), ...$ex->args)];
        }
        self::refresh($names);
        return ['ok' => true, 'status' => 200, 'message' => $message];
    }
}
