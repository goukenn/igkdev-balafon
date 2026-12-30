<?php
// @author: C.A.D. BONDJE DOUE
// @file: FS.php
// @date: 20250520 06:35:43
namespace IGK\System\IO\Cache;

use Exception;
use IGK\System\IO\FileSystem;
use IGK\System\IO\FileWriter;
use IGK\System\IO\StringBuilder;
use IGKEvents;



/**
 * system file caches
 * @package IGK\System\IO\Cache
 * @author C.A.D. BONDJE DOUE
 */
class FS
{
    /**
    * auto generate doc.
    * @var ?FS
    */
    private static $sm_instance;
    /**
     * Cache: caches.
     * @var mixed
     */
    private $m_caches;
    /**
     * Cache: auto cache.
     * @var mixed
     */
    private $m_auto_cache;
    /**
     * cache directory prefix: its files are never listed, they can be removed at any time
     * @var string
     */
    private $m_cache_dir = '';
    /**
     * the list was loaded from the cache file
     * @var bool
     */
    private $m_loaded = false;
    /**
     * get cache file path
     * @return string 
     */
    public static function CacheFile()
    {
        return igk_io_cachedir() . "/.fs-caches.php";
    }
    /**
     * file cache exists
     * @param string $file
     * @param bool $autocheck
     * @return bool
     */
    public function fileExists(string $file, bool $autocheck = false)
    {
        if ($this->m_cache_dir && (strpos($file, $this->m_cache_dir) === 0)) {
            return file_exists($file);
        }
        $l = isset($this->m_caches[$file]);
        if (!$l && ($autocheck || $this->m_auto_cache)) {
            if ($l = file_exists($file)) {
                $this->m_caches[$file] = $file;
                if ($autocheck && !$this->m_auto_cache) {
                    $this->m_auto_cache = true;
                    $this->_registerStoreCache();
                }
            } else {
                return false;
            }
        }
        return $l;
    }
    /**
     * check for file exists
     * @param string $file 
     * @return bool 
     */
    public function checkExists(string $file): bool
    {
        if (!$this->fileExists($file)) {
            if (file_exists($file)) {
                $this->m_caches[$file] = igk_realpath($file);
            } else {
                return false;
            }
        }
        return true;
    }
    /**
     * Loads Cache.
     */
    private function _loadCache()
    {
        $file = self::CacheFile();
        $this->m_cache_dir = rtrim(igk_io_cachedir(), '/\\') . '/';
        // + | check the file first: opcache still serves a removed file for few seconds
        $c = is_file($file) ? @include $file : false;
        $this->m_loaded = is_array($c);
        $this->m_caches = $this->m_loaded ? $c : [];
        if ($c === false) {
            $this->m_auto_cache = true;
            $this->_registerStoreCache();
        }
    }
    /**
     * Register store cache.
     */
    protected function _registerStoreCache()
    {
        static $clean_cache;
        igk_reg_hook(IGKEvents::HOOK_APP_CLEAN_CACHE, function () use (&$clean_cache) {
            $clean_cache = true;
        });
        igk_reg_hook(
            IGKEvents::HOOK_APP_SHUTDOWN,
            function () use (&$clean_cache) {
                if (!$clean_cache) {
                    $this->storeCache();
                }
            }
        );
    }
    /**
     * auto generate doc.
     * @return void
     */
    public function storeCache()
    {
        if ($this->m_loaded) {
            // + | the cache was cleared during this request: do not restore the old list
            clearstatcache(true, self::CacheFile());
            if (!is_file(self::CacheFile())) {
                return;
            }
        }
        $sb = new StringBuilder;
        $ch = '';
        foreach ($this->m_caches as $k => $v) {
            $sb->appendLine($ch . '"' . $k . '"=>"' . $v . '"');
            $ch = ',';
        }
        // + | this file is included by every request: never expose a partial content
        FileWriter::SaveAtomic(self::CacheFile(), igk_cache_array_content($sb . ''));
    }

    /**
     * clear cache file 
     * @return void 
     */
    public static function ClearCacheFile()
    {
        $fs = self::CacheFile();
        if (file_exists($fs)) {
            @unlink($fs);
        }
        self::getInstance()->m_caches = [];
    }
    /**
    * auto generate doc.
    * @return mixed
    */
    public static function getInstance()
    {
        if (is_null(self::$sm_instance)) {
            $FS = new FS();
            $FS->_loadCache();
            $env_outside = igk_env_count_get('file_exists_outside');
            if ($env_outside) {
                igk_environment()->getDebugger()->fs_filesystem_check_counter =
                    $env_outside;
            }
            self::$sm_instance = $FS;
        }
        return self::$sm_instance;
    }
}
