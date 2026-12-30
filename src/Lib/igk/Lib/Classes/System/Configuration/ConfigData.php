<?php
// @author: C.A.D. BONDJE DOUE
// @filename: ConfigData.php
// @date: 20220803 13:48:57
// @desc: 
namespace IGK\System\Configuration;

use Exception;
use IGK\Resources\R;
use IGK\System\Console\Logger;
use IGK\System\IO\FileWriter;
use IGK\System\IO\Path;
use IGKCSVDataAdapter;
use IGKEvents;
use IGKException;
use function igk_resources_gets as __;

/**
 * represent system config data - \
 *   this can have extra proprerties depend on environment 'extra_config' list. \
 *   check with haveExtra method. \
 *   extra properties are readonly and will not be stored.
 * @exemple  
 *  $this->$property will return extra properties if exists against configurable property
 *  $this->get($property) which will always return configurable properties value
 * update : when set with magic property the extra property will be unset
 * 
 * @property array $default_ext_file_handlers
 */
class ConfigData implements ISysConfigurationData
{
    const ModuleConfigFile = 'app.configs.php';
    const CSS_default_theme_selector_format = 'css.default_theme_selector_format';
    /**
     * filter to get all settings
     */
    const FILTER_ALL_SETTINGS = IGKEvents::FILTER_SCHEME . '/config-data/allsettings';
    /**
     * configuration controller
     * @var mixed
     */
    private $m_configCtrl;
    /**
     * stored config entrie
     * @var array
     */
    private $m_configEntries;
    /**
     * file of this configuration data
     * @var mixed
     */
    private $m_confile;
    /**
     * extra properties
     * @var array
     */
    private $m_extra;
    /**
     * auto generate doc.
     * @param string $conffile
     * @param mixed $configCtrl
     * @param mixed $entries
     * @param ?array $extra
     */
    public function __construct($conffile, $configCtrl, $entries, ?array $extra = null)
    {
        $this->m_confile = $conffile;
        $this->m_configCtrl = $configCtrl;
        $this->m_configEntries = $entries;
        $this->m_extra = $extra;
    }
    /**
     * loaded files 
     * @return array 
     * @throws Exception 
     */
    public function loadedFiles(): array
    {
        $f = [$this->m_confile];
        $extras = (array)($this->m_extra ?? []);
        return array_merge($f, $extras);
    }
    /**
     * auto generate doc.
     * @param mixed $key
     */
    public function __get($key)
    {
        if ($this->m_extra) {
            if (key_exists($key, $this->m_extra)) {
                return igk_getv($this->m_extra, $key);
            }
        }
        return igk_getv($this->m_configEntries, $key);
    }
    /**
     * 
     * @param mixed $key
     */
    /**
     * auto generate doc.
     * @param mixed $n
     * @return bool
     */
    public function __isset($n)
    {
        if ($this->m_extra) {
            if (key_exists($n, $this->m_extra)) {
                return true;
            }
        }
        return isset($this->m_configEntries[$n]);
    }
    /**
     * auto generate doc.
     * @param mixed $key
     * @param mixed $value
     */
    public function __set($key, $value)
    {
        if ($this->m_extra &&  key_exists($key, $this->m_extra)) {
            unset($this->m_extra[$key]);
        }
        if (isset($this->m_configEntries[$key])) {
            if ($value === null) {
                unset($this->m_configEntries[$key]);
            } else {
                $this->m_configEntries[$key] = $value;
            }
        } else {
            if (($value !== null) && !(is_string($value) && empty($value))) {
                $this->m_configEntries[$key] = $value;
            }
        }
    }
    /**
     * display value
     */
    public function __toString()
    {
        return "IGKConfigurationData [Count: " . count($this->m_configEntries) . "]";
    }
    /**
     * auto generate doc.
     * @param mixed $name
     * @param mixed $default the default value is null
     */
    public function getConfig($name, $default = null)
    {
        return igk_getv($this->m_configEntries, $name, $default);
    }
    /**
     * get default global stored configuration data
     * @param mixed $xpath 
     * @param mixed $default 
     * @return mixed 
     * @throws IGKException 
     */
    public function get($xpath, $default = null)
    {
        return igk_conf_get($this->m_configEntries, $xpath, $default);
    }
    /**
     * get environment data
     * @param mixed $xpath 
     * @return mixed 
     */
    public function real($xpath)
    {
        return $this->{$xpath};
    }
    /**
     * check if contain extra properties
     * @return bool 
     */
    public function haveExtra()
    {
        return count($this->m_extra) > 0;
    }
    /**
     * get extra keys
     * @return string[]|null 
     */
    public function extraKeys()
    {
        return $this->m_extra ? array_keys($this->m_extra) : null;
    }
    /**
     * auto generate doc.
     */
    public function getEntries()
    {
        return $this->m_configEntries;
    }
    /**
     * auto generate doc.
     */
    public function getEntriesKeys()
    {
        return array_keys($this->m_configEntries);
    }
    /**
     * auto generate doc.
     * @param mixed $force
     */
    public function saveData($force = false)
    {
        if (!$force && defined("IGK_FRAMEWORK_ATOMIC")) {
            return false;
        }
        $file = $this->m_confile;
        $m = igk_map_array_to_str($this->m_configEntries);
        $out = igk_cache_array_content($m, $file);
        ($r = igk_io_w2file($file, $out, true)) && FileWriter::Invalidate($file);
        return $r;
    }
    /**
     * auto generate doc.
     * @param mixed $name
     * @param mixed $entries
     * @return void
     */
    public function set($name, $entries)
    {
        if (is_array($entries)) {
            igk_die("array entries not allowed");
        }
        $k = key($entries);
        $v = array_unshift($entries);
        while (count($entries) > 0) {
            $k = key($entries);
            $v = array_shift($entries);
            $key = implode(".", [$name, $k]);
            if (is_array($v)) {
                igk_die("array not allowed for configuration");
            } else {
                $this->m_configEntries[$key] = $v;
            }
        }
        $this->saveData();
    }
    /**
     * set configuration
     * @param string $name
     * @param mixed $value
     */
    public function setConfig($name, $value)
    {
        if ($name)
            $this->m_configEntries[$name] = $value;
    }
    /**
     * auto generate doc.
     */
    public function SortByKeys()
    {
        $keys = array_keys($this->m_configEntries);
        sort($keys);
        $t = array();
        foreach ($keys as $k) {
            $t[$k] = $this->m_configEntries[$k];
        }
        $this->m_configEntries = $t;
    }
    /**
     * get language settings
     * @param mixed $key 
     * @return mixed 
     */
    public function getLangSetting($key)
    {
        $ckey = "@sysconfig:" . $key;
        if (R::Contains($ckey)) {
            return  __($ckey);
        }
        return $this->get($key);
    }
    /**
     * Menu default page.
     */
    public function menu_default_page()
    {
        return $this->get(__FUNCTION__, "default");
    }
    /**
     * Reload.
     */
    public function reload()
    {
        if (file_exists($this->m_confile))
            $this->m_configEntries = include ($this->m_confile) ?? [];
    }
    /**
     * get the primary configuration file
     * @return ?string 
     */
    public function getConfigFile()
    {
        return $this->m_confile;
    }
    /**
     * get web site title
     * @param mixed $default
     * @throws IGKException
     * @return mixed
     */
    public function website_title($default = "IGKDEV")
    {
        return $this->get(__FUNCTION__, $default);
    }
    /**
     * asset cache output
     * @param int $default 
     * @return mixed 
     * @throws IGKException 
     */
    public function assets_cache_output($default = 3600)
    {
        return $this->get(__FUNCTION__, $default);
    }
    /**
     * init load module 
     * @param mixed $conf 
     * @return array 
     */
    private static function _InitmoduleConfigs($conf)
    {
        $extra_module_settings = [];
        foreach (igk_get_modules() as $inf) {
            $mod = igk_get_module($inf->name);
            $path = Path::Combine($mod->getDeclaredDir(), IGK_CONF_FOLDER, self::ModuleConfigFile);
            self::LoadExtraModulePropertiesFromFile($conf, $mod->getName(), $extra_module_settings, $path);
            // if (igk_io_file_exists($path, true)) {
            //     $setting = include $path;
            //     if ($setting) {
            //         $name = $mod->getName();
            //         array_map(function ($a) use ($conf, &$extra_module_settings, $name, &$setting) {
            //             // Logger::info(implode(' - ', ['setting for ', $name, $a]));
            //             $k = $name . '.' . $a;
            //             if (!$conf->__isset($k)) {
            //                 $p = igk_getv($setting, $a);
            //                 $v = igk_getv($p, 'default');
            //                 $conf->{$k} = $extra_module_settings[$k] =  $v;
            //             }
            //         }, array_keys($setting));
            //     }
            // }
        }
        return $extra_module_settings;
    }
    /**
     * 
     * @param mixed $conf 
     * @param string $name 
     * @param mixed &$extra_module_settings 
     * @param string $path 
     * @return void 
     */
    public static function LoadExtraModulePropertiesFromFile($conf, string $name, &$extra_module_settings, string $path)
    {
        if (igk_io_file_exists($path, true)) {
            $setting = include $path;
            if ($setting) {
                array_map(function ($a) use ($conf, &$extra_module_settings, $name, &$setting) {
                    // Logger::info(implode(' - ', ['setting for ', $name, $a]));
                    $k = $name . '.' . $a;
                    if (!$conf->__isset($k)) {
                        $p = igk_getv($setting, $a);
                        $v = igk_getv($p, 'default');
                        $conf->{$k} = $extra_module_settings[$k] =  $v;
                    }
                }, array_keys($setting));
            }
        }
    }
    /**
     * controller name 
     * @param mixed $contoller 
     * @param string $name 
     * @return string 
     */
    public static function FmtName($contoller, string $name)
    {
        return implode('.', [$contoller->getName(), $name]);
    }
    /**
     * retrieve all system setting keys 
     * @return array 
     */
    public function getAllSettingKeys()
    {
        $fc_file = Path::Combine(igk_io_cachedir(), '.config-setting-properties.php');
        // + | rebuild the file when it is missing or not readable
        if (is_file($fc_file) && is_array($tb = @include $fc_file)) {
            array_map(function ($t, $k) {
                $this->{$k} = $t;
            }, $tb, array_keys($tb));
            $tb = array_keys($this->m_configEntries);
            sort($tb);
            return $tb;
        }
        $extra = self::_InitmoduleConfigs($this);
        igk_hook(self::FILTER_ALL_SETTINGS, ['filter' => $extra]);
        $r = $this->getEntriesKeys();
        sort($r);
        igk_io_w2file($fc_file, igk_cache_array_content(
            igk_map_array_to_str($extra, true),
            $fc_file,
            'extra properties with default value'
        ));
        return $r;
    }
}
