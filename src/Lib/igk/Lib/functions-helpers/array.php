<?php
// @author: C.A.D. BONDJE DOUE
// @filename: array.php
// @date: 20230119 08:32:49
// @desc: store array her utility 
use IGK\System\Regex\Replacement;

if (!function_exists("igk_array_find_first")) {
    /**
    * Igk array find first.
    * @param array $tab
    * @param callable $callback
    * @return mixed
    */
function igk_array_find_first(array $tab, callable $callback)
    {
        foreach ($tab as $value) {
            if (($p = $callback($value)) !== null) {
                return $p;
            }
        }
    }
}
/**
 * 
 * @param mixed $array 
 * @param mixed $key 
 * @return mixed|null 
 */
function igk_array_search_value($array, $key){
    $tk = strtolower($key);
    foreach($array as $k){
        if ($k && (strtolower($k)==$tk)){
            return $k;
        }
    }
    return null;
}

if (!function_exists('igk_array_value_keys')){
/**
 * 
 * @param mixed $tab 
 * @return (mixed[]|int[]|string[])[] 
 */
function igk_array_value_keys($tab){
    return [array_values($tab) , array_keys($tab)];
}

}

if (!function_exists("igk_array_keysv")) {
    /**
    * return only non numeric keys value
    * @param array $tab
    * @return mixed
    */
    function igk_array_keysv(array $tab)
    {
        $o = [];
        foreach ($tab as $k => $value) {
            if (is_numeric($k)) continue;
            $o[$k] = $value;
        }
        return $o;
    }
}
if (!function_exists('igk_array_pad')) {
    /**
     * trucate array or append to max length
     * @param mixed $array 
     * @param int $length 
     * @param mixed $default 
     * @return mixed 
     */
    function igk_array_pad($array, int $length, $default = null)
    {
        if (count($array) > $length) {
            return array_slice($array, 0, $length);
        }
        while (count($array) < $length) {
            array_push($array, $default);
        };
        return $array;
    }
}
if (!function_exists("igk_array_copy")) {
    /**
    * copy array
    * @param array $c source to copy
    * @param int $from start index
    * @param int $to -1 for all or end index .
    * @return mixed
    */
    function igk_array_copy(array $c, $from = 0, $to = -1)
    {
        $tab = array();
        $tc = igk_count($c);
        $t = ($to == -1) ? $tc : $to;
        if ($t <= $tc) {
            if ($from == 0) {
                foreach ($c as $k => $v) {
                    $tab[$k] = $v;
                    $t--;
                    if ($t <= 0)
                        break;
                }
            } else {
                for ($i = $from; $i < $tc; $i++) {
                    $tab[] = $c[$i];
                }
            }
        }
        return $tab;
    }
}
if (!function_exists("igk_array_createkeyarray")) {
    /**
    * create a key array for value
    * @param mixed $tab
    * @param mixed $default
    * @return mixed
    */
    function igk_array_createkeyarray($tab, $default = 1)
    {
        return array_fill_keys($tab, $default);
    }
}
if (!function_exists("igk_array_exclude")) {
    /**
    * exclude some properties array
    * @param mixed $args
    * @param mixed $property
    * @return mixed
    */
    function igk_array_exclude($args, $property)
    {
        if (is_string($property))
            $property = explode("|", $property);
        if ($args) {
            foreach ($property as $s) {
                unset($args[$s]);
            }
        }
        return $args;
    }
}
if (!function_exists("igk_array_extract")) {
    /**
     * extract property list
     * @param mixed $t source object 
     * @param string|array $property list of data to extract
     * @return ?array
     */
    function igk_array_extract($t, $property): ?array
    {
        if (is_string($property)) {
            $property = explode("|", $property);
        }
        if (empty($property)) {
            return null;
        }
        $tab = [];
        foreach ($property as $k) {
            $tab[$k] = igk_getv($t, $k);
        }
        return $tab;
    }
}
if (!function_exists("igk_array_fill")) {
    /**
    * auto generate doc.
    * @param mixed $tab
    * @param mixed $size
    * @param mixed $default
    * @return mixed
    */
    function igk_array_fill($tab, $size = 0, $default = 0)
    {
        if (($s = igk_count($tab)) < $size) {
            while ($s > 0) {
                $tab[] = $default;
                $s--;
            }
        }
        return $tab;
    }
}
if (!function_exists("igk_array_filter")) {
    /**
    * array filter data, throw if require parameter is missing
    * @param mixed $data
    * @param mixed $list
    * @param mixed $die
    * @var mixed $data object to filter
    * @var mixed $data object to filter
    * @var mixed $list list of defined value key=>required
    * @return mixed
    */
    function igk_array_filter($data, $list, $die = true)
    {
        $q = [];
        foreach ($list as $k => $v) {
            if (!array_key_exists($k, $data)) {
                if ($v) {
                    if ($die)
                        igk_die("require parameter not present : " . $k);
                    else
                        return null;
                }
                continue;
            }
            $q[$k] = $data[$k];
        }
        return $q;
    }
}
if (!function_exists("igk_array_first")) {
    /**
    * first element on array
    * @param mixed $c
    * @return mixed
    */
    function igk_array_first($c)
    {
        if (is_array($c) && (igk_count($c) > 0)) {
            $key = array_keys($c)[0];
            return $c[$key];
        }
        return null;
    }
}
if (!function_exists("igk_array_is_assoc")) {
    /**
    * Check if an array is an associative array. It contains at least one non-numeric index.
    * @param array $tab
    * @return mixed
    */
    function igk_array_is_assoc(array $tab)
    {
        foreach (array_keys($tab) as $c) {
            if (!is_numeric($c))
                return true;
        }
        return false;
    }
}
if (!function_exists("igk_array_is_indexed")) {
    /**
    * get if an array is indexed
    * @param mixed $arr
    * @return mixed
    */
    function igk_array_is_indexed($arr)
    {
        return array_values($arr) === $arr;
    }
}
if (!function_exists("igk_array_is_assoc_only")) {
    /**
    * get if an array is indexed
    * @param mixed $arr
    * @return mixed
    */
    function igk_array_is_assoc_only($arr)
    {
        foreach (array_keys($arr) as $c) {
            if (is_numeric($c))
                return false;
        }
        return true;
    }
}
if (!function_exists("igk_array_key_value_toggle")) {
    /**
    * used to get array of toggled value . keys=>keys
    * @param mixed $d
    * @return mixed
    */
    function igk_array_key_value_toggle($d)
    {
        $b = array();
        foreach ($d as $k => $v) {
            if (isset($b[$v]))
                continue;
            $b[$v] = $k;
        }
        return $b;
    }
}
if (!function_exists("igk_array_last")) {
    /**
    * last element on array
    * @param mixed $c
    * @return mixed
    */
    function igk_array_last($c)
    {
        if (is_array($c) && (igk_count($c) > 0)) {
            return $c[igk_count($c) - 1];
        }
        return null;
    }
}
if (!function_exists("igk_array_log_print")) {
    /**
    * Represent igk_array_log_print function
    * @param array $tab
    * @return mixed
    */
    function igk_array_log_print(array $tab)
    {
        $str = "";
        array_map(
            function ($v, $k) use (&$str) {
                $str .= $k . ":" . igk_ob_get($v) . "\n";
            },
            $tab,
            array_keys($tab)
        );
        return $str;
    }
}
if (!function_exists("igk_array_object_refkey")) {
    /**
    * Create a reference assoc key from object
    * @param mixed $d array of object
    * @param mixed $key key that will be used as the association key
    * @return mixed
    */
    function igk_array_object_refkey($d, $key)
    {
        $b = array();
        if ($d) {
            foreach ($d as $v) {
                if (is_object($v))
                    $b[$v->$key] = $v;
            }
        }
        return $b;
    }
}
if (!function_exists("igk_array_push_keyvalue")) {
    /**
    * add value to array. if key is present make an array
    * @param mixed & $tab
    * @param mixed $k
    * @param mixed $v
    * @param mixed $replace
    * @return mixed
    */
    function igk_array_push_keyvalue(&$tab, $k, $v, $replace = true)
    {
        if (!isset($tab[$k]) || $replace) {
            $tab[$k] = $v;
        } else {
            if (is_array($tab[$k])) {
                $tab[$k][] = $v;
            } else {
                $t = array($tab[$k]);
                $t[] = $v;
                $tab[$k] = $t;
            }
        }
    }
}
if (!function_exists("igk_array_rand_indexes")) {
    /**
     * get rand unique indexes 
     * @param int $length 
     * @param int $min 
     * @param int $max 
     * @return array 
     */
    function igk_array_rand_indexes(int $length, int $min, int $max)
    {
        if ($max <= $min)
            die(sprintf("not a valid value [%s]", __FUNCTION__));
        $len =  $length;
        $indexes = [];
        $no_unique = ($max - $min >= $len);
        while ($len > 0) {
            $len--;
            while (true) {
                $c = rand($min, $max);
                if ($no_unique || !in_array($c, $indexes)) {
                    $indexes[] = $c;
                    break;
                }
            }
        }
        return $indexes;
    }
}
if (!function_exists("igk_array_remove_empty")) {
    /**
    * remove empty entries from the table
    * @param mixed & $tab
    * @return mixed
    */
    function igk_array_remove_empty(&$tab)
    {
        $ot = array();
        foreach ($tab as $v) {
            if (empty($v))
                continue;
            $ot[] = $v;
        }
        $tab = $ot;
        return $ot;
    }
}
if (!function_exists("igk_array_remove_keys")) {
    /**
    * remove array keys and return a tab
    * @param array $tab
    * @param array $keys
    * @return mixed
    */
    function igk_array_remove_keys(array $tab, array $keys): array
    {
        foreach ($keys as $k) {
            unset($tab[$k]);
        }
        return $tab;
    }
}
if (!function_exists("igk_array_replace_key")) {
    /**
    * function __desc__
    * @param array & $tab
    * @param mixed $oldkey
    * @param mixed $newkey
    * @param mixed $value
    * @return mixed
    */
    function igk_array_replace_key(array &$tab, $oldkey, $newkey, $value)
    {
        $keys = array_keys($tab);
        if (false === ($pos = array_search($oldkey, $keys))) {
            return false;
        }
        $keys[$pos] = $newkey;
        $vtabcl = array_slice($tab, 0, $pos);
        $vtabcl[] = $value;
        $vtabcl += array_slice($tab, $pos + 1);
        $vtabcl = array_combine($keys, array_values($vtabcl));
        $tab = $vtabcl;
    }
}
if (!function_exists("igk_array_replace_key_array")) {
    /**
     * replace arrauy association 
     * @param array $t 
     * @param array $replace_assoc 
     * @return array 
     */
    function igk_array_replace_key_array(array $t, array $replace_assoc)
    {
        $rt = [];
        foreach (array_keys($t) as $p) {
            $v = $t[$p];
            if (!is_int($p)) {
                $n = $p;
                if (key_exists($p, $replace_assoc)) {
                    $n = $replace_assoc[$p];
                }
                $rt[$n] = $v;
            } else {
                $rt[] = $v;
            }
        }
        return $rt;
    }
}
if (!function_exists("igk_array_set")) {
    /**
    * append array keys
    * @param mixed & $array
    * @param mixed $key
    * @param mixed $value
    * @return mixed
    */
    function igk_array_set(&$array, $key, $value)
    {
        $m = igk_getv($array, $key);
        if ($m) {
            if (!is_array($m)) {
                $m = [$m];
            }
            $m[] = $value;
        } else {
            $m = $value;
        }
        $array[$key] = $m;
    }
}
if (!function_exists("igk_array_sort_bykey")) {
    /**
    * auto generate doc.
    * @param mixed & $tab
    * @param mixed $key
    * @return mixed
    */
    function igk_array_sort_bykey(&$tab, $key)
    {
        $sorter = new IGKSorter();
        $sorter->key = $key;
        usort($tab, array($sorter, "SortValue"));
    }
}
if (!function_exists("igk_array_sortbykey")) {
    /**
    * array utility. sort assoc array by key
    * @param mixed & $tab
    * @return mixed
    */
    function igk_array_sortbykey(&$tab)
    {
        $k = array_keys($tab);
        $o = array();
        sort($k);
        foreach ($k as $s => $t) {
            $o[$t] = $tab[$t];
        }
        $tab = $o;
        return $tab;
    }
}
if (!function_exists("igk_array_sortkey")) {
    /**
    * auto generate doc.
    * @param mixed & $tab
    * @return mixed
    */
    function igk_array_sortkey(&$tab)
    {
        if (!is_array($tab))
            return false;
        $ckey = array_keys($tab);
        igk_usort($ckey, "igk_key_sort");
        $t = array();
        foreach ($ckey as $k) {
            $t[$k] = $tab[$k];
        }
        $tab = $t;
        return true;
    }
}
if (!function_exists("igk_array_to_obj")) {
    /**
    * convert assoc-array to object presentation
    * @param mixed $c
    * @param mixed $ns
    * @return mixed
    */
    function igk_array_to_obj($c, $ns)
    {
        if (($c == null) || !is_array($c)) {
            igk_assert_die(!igk_sys_env_production(), __FUNCTION__ . " Invalid argument");
            return null;
        }
        $t = array();
        $ln = strlen($ns) + 1;
        $ln -= $ns[$ln - 2] == '/' ? 1 : 0;
        foreach ($c as $k => $v) {
            if (!strstr($k, $ns))
                continue;
            $n = substr($k, $ln);
            $tt = explode("/", $n);
            if (igk_count($tt) == 1) {
                $t[$n] = $v;
            } else {
                /**
                 * @var mixed
                 */
                $g = null;
                $nn = array_pop($tt);
                foreach ($tt as $m) {
                    if (($g == null)) {
                        if (isset($t[$m])) {
                            $g = $t[$m];
                        } else {
                            $g = igk_createobj();
                            $t[$m] = $g;
                        }
                    } else {
                        if (!isset($g->$m)) {
                            $g->$m = igk_createobj();
                            $g = $g->$m;
                        }
                    }
                }
                $g->$nn = $v;
            }
        }
        return (object)$t;
    }
}
if (!function_exists("igk_array_tokeys")) {
    /**
    * Used to convert array to values to assoc table of (value => value)helper: array_combine($d, $d)helper: array_fill_keys
    * @param mixed $d
    * @param mixed $value
    * @return mixed
    */
    function igk_array_tokeys($d, $value = true)
    {
        if (!$d) {
            igk_trace();
            igk_wln_e("array key failed", $value);
        }
        if ($value) {
            return array_combine($d, $d);
        }
        $b = array();
        foreach ($d as $v) {
            $b[$v] = $value ? $v : null;
        }
        return $b;
    }
}
if (!function_exists("igk_array_value_exist")) {
    /**
    * auto generate doc.
    * @param mixed $tab
    * @param mixed $obj
    * @return mixed
    */
    function igk_array_value_exist($tab, $obj)
    {
        if ($tab === null) {
            igk_die(__FILE__ . ":" . __LINE__, __FUNCTION__);
        }
        foreach ($tab as $v) {
            if ($v === $obj)
                return true;
        }
        return false;
    }
}
if (!function_exists("igk_array_peek_last")) {
    /**
     * load array
     * @param mixed $tab 
     * @return mixed 
     */
    function igk_array_peek_last($tab)
    {
        if (($c = count($tab)) > 0) {
            return $tab[$c - 1];
        }
        return null;
    }
}
if (!function_exists("igk_array_key_map_implode")) {
    /**
    * key map implode
    * @param mixed $tab
    * @param mixed $delimiter
    * @param mixed $separator
    * @param mixed $sub_start
    * @param mixed $sub_end
    * @param mixed $string_delimit
    * @param string $empty_value
    * @return mixed
    */
    function igk_array_key_map_implode($tab, $delimiter = ':', $separator = ';', $sub_start = '{', $sub_end = '}', $string_delimit = true, string $empty_value = "")
    {
        $sep = '';
        $delim = '';
        $s = '';
        $refs = [$tab];
        $ss = 0;
        $count = 0;
        $sub = 0;
        while (count($refs)) {
            if (!$sub) {
                $tab = array_shift($refs);
                $keys = array_keys($tab);
            } else {
                $q = array_shift($refs);
                extract($q, EXTR_OVERWRITE);
            }
            while (count($keys) > 0) {
                $k = array_shift($keys);
                $v = $tab[$k];
                $d = $delimiter;
                $v_delimt = false;
                if (empty($v)) {
                    $v = $empty_value;
                } else {
                    if (is_object($v)) {
                        if (method_exists($v, "to_array")) {
                            $v = $v->to_array();
                        } else {
                            $v = (array)$v;
                        }
                    } else if (is_callable($v) && ($v instanceof Closure)) {
                        $v = $v();
                    }
                    if (is_array($v) && (count($v) == 1)) {
                        if (is_numeric($sk = array_keys($v)[0])) {
                            $v = $v[$sk];
                        }
                    }
                    if (is_numeric($k)) {
                        $k = '';
                        $d = '';
                        $v_delimt = true;
                        if (is_string($v)){
                            $v = igk_str_rm_last(rtrim($v), $separator, 1 );
                        }
                    }
                    if (is_array($v)) {
                        $s .= $sep . $delim . $k . $d . $sub_start;
                        array_unshift($refs, ['keys' => $keys, 'tab' => $tab, 'sep' => $sep]);
                        array_unshift($refs, ['keys' => array_keys($v), 'tab' => $v, 'sep' => '']);
                        $sub = 1;
                        $ss++;
                        continue 2;
                    }
                    if (!$v_delimt  && $string_delimit && (strpos($v, $delimiter) !== false)) {
                        $v = '"' . $v . '"';
                    }
                }
                $s .= $sep . $delim . sprintf('%s%s%s', $k, $d, $v);
                $sep = $separator;
                $count++;
                $delim = ' ';
            }
            if ($ss) {
                $s .= $delim . $sub_end;
                $sep = '';
                $ss--;
            }
        }
        if ($count > 1)
            $s .= $sep;
        return $s;
    }
}
if (!function_exists("igk_array_unique_string")) {
    /**
    * Igk array unique string.
    * @param mixed $sep
    * @param mixed $source
    * @param mixed $add
    * @return mixed
    */
function igk_array_unique_string($sep, $source, $add)
    {
        return implode(",", array_unique(array_merge(
            explode($sep, $source),
            explode($sep, $add)
        )));
    }
}
if (!function_exists('igk_array_dump_short')) {
    /**
     * dump short 
     * @param mixed $obj 
     * @param callable $valueListenerer 
     * @return string 
     */
    function igk_array_dump_short($obj, $valueListenerer = null): string
    {
        $s = '';
        $depth = 0;
        $tab = [['n' => $obj, 'start' => false, "ch" => "", 'keys' => null]];
        $rp = new Replacement;
        $rp->add("/\\$/i", "\\\\$");
        $fc_value = $valueListenerer ?? function ($v, $rp) {
            return igk_str_surround($rp->replace($v));
        };
        while (count($tab)) {
            $q = array_shift($tab);
            extract($q);
            if (is_object($n)) {
                $n = (array)$n;
            }
            if (is_array($n)) {
                $keys = $keys ?? array_keys($n);
                if (!$start)
                    $s .= $ch . '[';
                $start = true;
                $stop = false;
                while (!$stop && (count($keys) > 0)) {
                    $t = array_shift($keys);
                    $v = $n[$t];
                    if (is_numeric($t) && is_string($v)) {
                        if (!empty($v)) {
                            $s .= $ch . $fc_value($v, $rp);
                            $ch = ',';
                        }
                        continue;
                    }
                    $s .= $ch;
                    if (is_string($t))
                        $s .= igk_str_surround($rp->replace($t)) . "=>";
                    if (is_array($v)) {
                        if (count($v) == 1) {
                            if (is_numeric($ky = array_keys($v)[0])) {
                                $s .= $fc_value($v[$ky], $rp);
                                $ch = ',';
                                continue;
                            }
                        }
                        array_unshift($tab, ['n' => $n, 'start' => $start, "ch" => ',', 'keys' => $keys]);
                        array_unshift($tab, ['n' => $v, 'start' => false, "ch" => "", 'keys' => null]);
                        $stop = true;
                        $ch = ',';
                        continue;
                    } else {
                        if (is_null($v)) {
                            $s .= 'null';
                        } else
                            $s .= $fc_value($v, $rp);
                    }
                    $ch = ',';
                }
                if (!$stop) {
                    $s .= ']';
                    $ch = ',';
                }
            } else {
                $s .= $ch . $fc_value($v, $rp) . PHP_EOL;
                $ch = ',';
            }
        }
        return $s;
    }
}
if (!function_exists('igk_array_order_by')) {
    /**
    * auto generate doc.
    * @param string $property
    * @param mixed &$array
    * @return mixed
    */
    function igk_array_order_by(string $property, &$array)
    {
        usort($array, function ($a, $b) use ($property) {
            $aa = igk_getv($a, $property);
            $ab = igk_getv($b, $property);
            return $aa <=> $ab;
        });
        return $array;
    }
}
if (!function_exists('igk_array_merge_assoc')) {
    /**
    * merge array by preserving last key association
    * @param mixed ...$args
    * @return array
    */
    function igk_array_merge_assoc(...$args)
    {
        $r = [];
        while (count($args) > 0) {
            $q = (array)array_shift($args);
            foreach ($q as $k => $v) {
                $r[$k] = $v;
            }
        }
        return $r;
    }
} 