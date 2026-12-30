<?php
// @author: C.A.D. BONDJE DOUE
// @filename: SchemaMigration.php
// @date: 20220803 13:48:56
// @desc: 
namespace IGK\System\Database;

use Exception;
use IGK\Controllers\BaseController;
use IGK\Controllers\SysDbController;
use IGK\Database\DbColumnInfo;
use IGK\Database\DbRelation;
use IGK\Database\DbSchemas;
use IGK\System\Html\Dom\DomNodeBase;
use IGK\System\Html\XML\XmlNode;
use IGKSysUtil;
use IGK\Database\DbColumnInfoPropertyConstants as DB;
use IGK\Database\DbColumnInfoPropertyConstants;
use IGK\Database\DbModuleReferenceTable;
use IGK\Database\DbSchemasConstants;
use IGK\Helper\Activator;
use IGK\Helper\Database;
use IGK\Helper\IO;
use IGK\Helper\JSon;
use IGK\Helper\StringUtility;
use IGK\IDbGetTableReferenceHandler;
use IGK\System\Caches\DBCaches;
use IGK\System\Console\Logger;
use IGK\System\Database\Helper\DbUtility;
use IGK\System\Database\Traits\SchemaGenerationFieldTrait;
use IGK\System\Exceptions\ArgumentTypeNotValidException;
use IGK\System\Html\HtmlReader;
use IGK\System\IO\Path;
use IGKEvents;
use IGKException;
use IGKModuleListMigration;
use ReflectionException;

/**
 * migration handler. use to update schema migration definition . 
 * @package IGK\System\Database
 */
class SchemaMigration
{
    use SchemaGenerationFieldTrait;
    /**
     * param used to load migrating info parameter
     */
    const MIGRATION_INFO_PARAM = 'migration:info';
    /**
     * Property: node.
     * @var mixed
     */
    var $node;
    /**
     * Property: reload.
     * @var mixed
     */
    var $reload;
    /**
     * Name of resovlname.
     * @var mixed
     */
    var $resovlname;
    /**
     * Map of table.
     * @var mixed
     */
    var $table;
    /**
     * Property: tbrelations.
     * @var mixed
     */
    var $tbrelations;
    /**
     * auto generate doc.
     * @var ?array
     */
    var $migrations;
    /**
     * auto generate doc.
     * @var ?array loaded entries to initialize
     */
    var $entries;
    /**
     * resolve name
     * @var ?string
     */
    var $resolvname;
    /**
     * default operation
     * @var mixed
     */
    var $operation;
    /**
     * migrate and load schema definition base on controller
     * @param mixed $ctrl 
     * @return array 
     */
    public function load($ctrl)
    {
        // + | --------------------------------------------------------------------
        // + | LOAD DB-SCHEMA DEFINITION 
        // + |
        $reload = $this->reload;
        $n = $this->node;
        $indexes = [];
        $resolvname = $this->resolvname;
        $version = $this->node['version'];
        $author = $n['author'];
        $date = $n['date'];
        $tables = &$this->table;
        $tbrelations = &$this->tbrelations;
        $migrations = &$this->migrations;
        $entries = &$this->entries;
        $tentries = [];
        $relations = [];
        $links = [];
        $qtb = [$n];
        $v_loadschema = [];
        $v_roots = [];
        $v_tprefix = null;
        while (count($qtb) > 0) {
            $n = array_shift($qtb);
            if (!$n) continue;
            if ($v_roots && ($v_roots[0] === $n)) {
                array_pop($v_roots);
            } else {
                if ($requires = $n->getElementsByTagName(DbSchemas::RT_REQUIRESCHEMA_TAG)) {
                    $ts = [];
                    foreach ($requires as $rq) {
                        self::_LoadRequireSchema($ts, $rq, $v_loadschema);
                    }
                    if ($ts) {
                        $qtb += $ts;
                        $v_roots[] = $n;
                        array_push($qtb, $n);
                        continue;
                    }
                }
            }
            $v_param_info = $n->getInheritedParam(self::MIGRATION_INFO_PARAM);
            if ($ctrl instanceof IDbGetTableReferenceHandler) {
                $gtables = $ctrl->getDataTablesReference($tables);
                $tables = &$gtables->getRefTableDefinition();
            }
            $entries = $n->getElementsByTagName(DbSchemas::ENTRIES_TAG);
            if ($entries) {
                while ($c_entries = array_shift($entries)) {
                    foreach ($c_entries->getElementsByTagName(DbSchemas::ROWS_TAG) as $v) {
                        if ($tb = $v["For"]) {
                            $tb = $resolvname ? IGKSysUtil::DBGetTableName($tb, $ctrl) : $tb;
                            $rtab = [];
                            foreach ($v->getElementsByTagName("Row") as $item) {
                                if ($attr = $item->getAttributes()) {
                                    array_push($rtab, $attr->to_array());
                                }
                            }
                            if (isset($tentries[$tb])) {
                                $tentries[$tb] = array_merge($tentries[$tb], $rtab);
                            } else {
                                $tentries[$tb] = $rtab;
                            }
                        }
                    }
                }
            }
            foreach ($n->getElementsByTagName(DbSchemas::DATA_DEFINITION) as $v) {
                $this->_loadTableDataDefinition($v);
                $c = array();
                $indexes = null;
                $tb = $stb = $v["TableName"];
                // $constant = $v['clConstant'];
                $prefix = $v['Prefix'];
                if (empty($tb)) {
                    continue;
                }
                if ($resolvname)
                    $tb = IGKSysUtil::DBGetTableName($stb, $ctrl);
                foreach ($v->getElementsByTagName(IGK_COLUMN_TAGNAME) as $vv) {
                    $cl = DbColumnInfo::CreateWithRelation(igk_to_array($vv->Attributes), $tb, $ctrl, $tbrelations);
                    $this->_treatColumnName($cl, $prefix); //, $tb);
                    $c[$cl->clName] = $cl;
                    // + | --------------------------------------------------------------------
                    // + | Load links
                    // + |
                    $lnk = $vv['clLinkType'];
                    if ($lnk) {
                        if (!isset($links[$lnk])) {
                            $links[$lnk] = [];
                        }
                        $links[$lnk][$tb][] = $cl->clName;
                    }
                }
                $passing = null;
                $v_info = (object)[
                    "table" => $tb,
                    "prefix" => $prefix
                ];
                foreach ($v->getElementsByTagName(IGK_GEN_COLUMS) as $vv) {
                    self::UpdateGenColumn($vv, $c, $passing, $v_info);
                }
                // + | load table constraint schema            
                $fconstraints = null;
                foreach ($v->getElementsByTagName(IGK_FOREIGN_CONSTRAINT) as $vv) {
                    if (is_null($fconstraints)) {
                        $fconstraints = [];
                    }
                    $on = $vv["on"];
                    $from = $vv["from"];
                    $columns = $vv["columns"];
                    $foreignKeyName = $vv["foreignKeyName"];
                    $fconstraints[] = Activator::CreateNewInstance(SchemaForeignConstraintInfo::class, compact('on', 'from', 'columns', 'foreignKeyName'));
                }
                // + | load indexed
                $t_index = $v->getElementsByTagName(DbSchemas::Index);
                if ($t_index) {
                    call_user_func_array([$this, '_load_index'], [$t_index, &$indexes]);
                }
                $info = new SchemaMigrationInfo;
                $info->defTableName = $stb;
                $info->columnInfo = $c;
                $info->controller = $ctrl;
                $info->tableName = $tb;
                $info->prefix = $prefix;
                $info->display = igk_getv($v, DbColumnInfoPropertyConstants::Display);
                $info->description = igk_getv($v,  DbColumnInfoPropertyConstants::Description);
                $info->entries = igk_getv(
                    $tentries,
                    $tb
                );
                DBCaches::UpdateModelClass($info, $stb, $ctrl);
                $info->foreignConstraint = $fconstraints;
                $info->indexes = $indexes;
                $tables[$tb] =  $info;
            }
            $this->_load_migration($n, $resolvname, $v_mlist, $tables, $ctrl);

            if ($v_t_relation = igk_getv($n->getElementsByTagName(DbSchemas::RELATIONS_TAG), 0)) {
                foreach ($v_t_relation->getElementsByTagName(DbSchemas::RELATION_TAG) as $vv) {
                    $cl = DbRelation::Create(igk_to_array($vv->Attributes), $ctrl);
                    if ($cl) {
                        $relations[$cl->name] = $cl;
                    }
                }
            }
            if ($tables instanceof DbModuleReferenceTable) {
                if ($this->table) {
                    igk_dev_wln_e(__FILE__ . ":" . __LINE__,  "table defined");
                }
                // + | change tables to updated data
                $tables = $tables->udpate();
            }
        }
        $entries = $tentries;
        $v_result = compact(
            "tables",
            "tbrelations",
            "migrations",
            "relations",
            "links",
            'indexes',
            "version",
            "author",
            "date",
            "entries"
        );
        return $v_result;
    }
    /**
    * auto generate doc.
    * @param mixed $n
    * @param mixed $resolvname
    * @param mixed &$v_mlist
    * @param mixed &$tables
    * @param mixed $ctrl
    * @return void
    */
    protected function _load_migration($n, $resolvname, &$v_mlist, &$tables, $ctrl)
    {
        $v_op = $this->operation;
        if (
            in_array($v_op, [
                DbSchemasConstants::Downgrade,
                DbSchemasConstants::Migrate
            ]) &&
            ($resolvname && ($nmigrations = igk_getv($n->getElementsByTagName(DbSchemas::MIGRATIONS_TAG), 0)))
        ) {
            $v_mlist = $nmigrations->getElementsByTagName(DbSchemas::MIGRATION_TAG);
            switch ($this->operation) {
                case DbSchemasConstants::Downgrade:
                    !empty($tables) && $v_mlist && $this->downgrade($v_mlist, $tables, $ctrl);
                    break;
                default:
                    $v_mlist && $this->upgrade($v_mlist, $tables, $ctrl);
                    break;
            }
        }
    }
    /**
    * auto generate doc.
    * @param XmlNode $data_definition
    * @return void
    */
    protected function _loadTableDataDefinition(XmlNode $data_definition)
    {
        // + | php does not remember a failed autoload: keep the result per class, a schema has thousands of nodes
        static $sm_loaders = [];
        $children = $data_definition->getChilds()->to_array();
        $def = [];

        while (count($children) > 0) {
            $q = array_shift($children);
            if ($n = $q->tagName) {
                $n = ucfirst($n);
                $cl = sprintf('%s\\SchemaDefinitionLoaders\\%s', __NAMESPACE__, $n);
                if (!isset($sm_loaders[$cl])) {
                    $sm_loaders[$cl] = class_exists($cl, true);
                }
                if ($sm_loaders[$cl]) {
                    $loader = new $cl();
                    $loader->load($q, $def);
                } else {
                    $fc = sprintf('_loadTableData%sDefinition', ucfirst($n));

                    if (method_exists($this, $fc))
                        call_user_func_array([$this, $fc], [$q, &$def]);
                }
            }
        }
    }
    /**
     * Treat column name.
     * @param mixed $cl
     * @param null|string $prefix
     */
    protected function _treatColumnName($cl, ?string $prefix)
    {
        if ($prefix) {
            $cl->clName = DbUtility::TreatColumnName($cl->clName, $prefix);
        }
    }
    /**
     * column column tables index
     * @param mixed $list 
     * @param mixed &$indexes 
     * @return void 
     */
    protected function _load_index($list, &$indexes)
    {
        while (count($list) > 0) {
            $q = array_shift($list);
            $tab = igk_to_array($q->Attributes);
            if (!empty(array_filter($tab))) {
                $info = Activator::CreateNewInstance(SchemaIndexInfo::class, $tab);
                $indexes[] = $info;
            } else {
                igk_dev_wln('-:missing loading index:-');
            }
        }
    }
    /**
     * udpate the generated columns
     * @param mixed $node
     * @param mixed &$cl
     * @param mixed $passing
     * @param mixed $info
     * @return void
     */
    public static function UpdateGenColumn($node, &$cl, $passing = null, $info = null)
    {
        $name = $node["name"];
        $prefix = $node["prefix"] ?? igk_getv($info, 'prefix');
        if (!empty($name)) {
            if (method_exists(self::class, $fc = "_Gen_" . $name)) {
                if ($passing === null) {
                    $passing = (object)["columns" => &$cl];
                }
                call_user_func_array([self::class, $fc], [$passing, $prefix]);
            }
        }
    }
    /**
     * load require schema
     * @param array & $tab
     * @param mixed $rq
     * @param mixed & $load_schema
     * @throws IGKException
     * @throws ArgumentTypeNotValidException
     * @throws ReflectionException
     * @return void
     */
    private static function _LoadRequireSchema(array &$tab, $rq, &$load_schema)
    {
        extract(igk_extract_ref((array)igk_createobj_filter($rq->getAttributes()->to_array(), "from|name|argument|file")));
        switch ($from) {
            case 'self':
                list($file, $p) = $rq->getInheritedParam(self::MIGRATION_INFO_PARAM) ?? [null, null];
                if ($file) {
                    self::_loadControllerRequireSchema($p, $tab, $argument, $load_schema);
                }
                break;
            case 'module':
                if ($p = igk_require_module($name, null, 1, 0)) {
                    self::_loadControllerRequireSchema($p, $tab, $argument, $load_schema);
                }
                break;
            case 'controller':
            case 'project':
                if ($p = $name ? igk_getctrl($name) : null) {
                    self::_loadControllerRequireSchema($p, $tab, $argument, $load_schema);
                }
                break;
        }
    }
    /**
     * load required schema
     * @param null|BaseController $p 
     * @param mixed &$tab 
     * @param mixed $argument 
     * @param mixed &$load_schema 
     * @return void 
     * @throws IGKException 
     * @throws ArgumentTypeNotValidException 
     * @throws ReflectionException 
     * @throws Exception 
     */
    private static function _loadControllerRequireSchema(?BaseController $p, &$tab, $argument, &$load_schema)
    {
        $v_use_arg = true;
        if (is_null($argument)) {
            $files = [Path::Combine($p->getDataDir(), 'data.schema.xml')];
        } else {
            if ($argument == "*") {
                $files = IO::GetFiles($p->getDataDir(), "/\.db-schema.xml$/", false);
                $v_use_arg = false;
            } else
                $files = [$argument];
        }
        while (count($files) > 0) {
            $f = $argument = array_shift($files);
            if (!$f) continue;
            $tc = [$f];
            if ($v_use_arg) {
                $tc[] = $p->getDataDir() . "/" . $argument . ".db-schema.xml";
                $tc[] = $p->getDataSchemaFile($argument);
            }
            $f = null;
            while (count($tc) > 0) {
                $f = array_shift($tc);
                if (!igk_io_cache_file_exists($f)) {
                    $f = null;
                } else {
                    break;
                }
            }
            if ($f) {
                if (isset($load_schema[$f])) {
                    continue;
                }
                if ($n = HtmlReader::LoadFile($f)) {
                    if ($c = igk_getv($n->getElementsByTagName(DbSchemas::RT_SCHEMA_TAG), 0)) {
                        $c->setParam(self::MIGRATION_INFO_PARAM, [$f, $p]);
                        array_push($tab, $c);
                    }
                }
                $load_schema[$f] = 1;
            }
        }
    }
    /**
    * Load schema and migrate
    * @param DomNodeBase $node schema node
    * @param mixed & $result
    * @param ?array & $tables
    * @param mixed & $tbrelations
    * @param mixed & $migrations
    * @param mixed & $entries
    * @param mixed $ctrl
    * @param mixed $resolvname
    * @param mixed $reload
    * @param mixed $operation
    * @return static
    */
    public static function LoadSchema(
        DomNodeBase $node,
        &$result,
        ?array &$tables = null,
        &$tbrelations = null,
        &$migrations = null,
        &$entries = null,
        $ctrl = null,
        $resolvname = true,
        $reload = false,
        $operation = DbSchemasConstants::Migrate
    ) {
        $mi = new static;
        $mi->node = $node;
        $mi->table = &$tables;
        $mi->tbrelations = &$tbrelations;
        $mi->migrations = &$migrations;
        $mi->entries = &$entries;
        $mi->resolvname = $resolvname;
        $mi->reload = $reload;
        $mi->operation = $operation;
        $result = $mi->load($ctrl);
        return $mi;
    }
    /**
    * resolve db cache information
    * @param array & $tables
    * @param string $tb
    * @throws IGKException
    * @return bool
    */
    private static function _ResolvDbCacheDefinition(array &$tables, string $tb): bool
    {
        if ($tbinfo = DBCaches::GetTableInfo($tb, null)) {
            $tables[$tb] = $tbinfo;
            if (!$tbinfo->modelClass) {
                DBCaches::UpdateModelClass( $tbinfo, $tbinfo->defTableName, $tbinfo->controller);
            }
            return true;
        } else {
            igk_dev_wln_e("try to get migration " . $tb);
        }
        return false;
    }
    /**
     * do update and update the list of current schema data tables
     * @param string $key
     * @param mixed $item
     * @param array & $tables
     * @param mixed $c
     * @param ?BaseController $ctrl
     */
    private static function _DoUpgrade(string $key, $item, array &$tables, $c, ?BaseController $ctrl)
    {
        $v_is_debug = igk_is_debug();
        $v_is_debug && Logger::info('doUpgrade: ' . $key);
        // + | --------------------------------------------------------------------
        // + | upgrade the schema definition file 
        // + |
        $tb = null;
        switch ($key) {
            case DbSchemasConstants::OP_ADD_COLUMN: // + | on add column in migration
                $tb = IGKSysUtil::DBGetTableName($item->table, $ctrl);
                igk_is_debug() && igk_ilog("add column to :=> " . $tb);
                if (!isset($tables[$tb])) {
                    if (!self::_ResolvDbCacheDefinition($tables, $tb)) {
                        return;
                    }
                }
                $tabcl = &$tables[$tb]->columnInfo;
                list($prefix) = igk_extract($tables[$tb], 'prefix');
                $after = $item->after ? Database::AutoPrefixColumn($item->after, $prefix) : null;
                $keys = null;
                foreach ($c->getElementsByTagName(IGK_COLUMN_TAGNAME) as $vv) {
                    $cl = DbColumnInfo::CreateWithRelation(igk_to_array($vv->Attributes), $tb, $ctrl, $tbrelations);
                    $v_clkey = Database::AutoPrefixColumn($cl->clName, $prefix);
                    if ($after) {
                        $keys[$v_clkey] = $cl;
                    } else {
                        $tabcl[$v_clkey] = $cl;
                    }
                    $cl->clName = $v_clkey;
                }
                if ($keys) {
                    $index = array_search($after, array_keys($tabcl));
                    $ckey = array_merge(array_slice($tabcl, 0, $index + 1), $keys, array_slice($tabcl, $index));
                    $tabcl = $ckey;
                }
                break;
            case DbSchemasConstants::OP_RM_COLUMN:
                // + removeColumn migration 
                $tb = IGKSysUtil::DBGetTableName($item->table, $ctrl);
                if (key_exists($tb, $tables)) {
                    $ctab = $tables[$tb];
                    $tabcl = &$ctab->columnInfo;
                    $nslist = [$item->column];
                    if ($ctab->prefix)
                        $nslist[] = $ctab->prefix . $item->column;
                    while (count($nslist) > 0) {
                        $qn = array_shift($nslist);
                        if (igk_getv($tabcl, $qn)) {
                            unset($tabcl[$qn]);
                            break;
                        }
                    }
                } else {
                    $inf = DbSchemas::GetTableColumnInfo($tb);
                    if ($inf) {
                        $tables[$tb] = &$inf;
                        if (isset($inf[$item->column])) {
                            unset($inf[$item->column]);
                        }
                        break;
                    }
                    igk_dev_wln_e(__FILE__ . ":" . __LINE__, "table not present is schema tables definition");
                }
                break;
            case DbSchemasConstants::OP_CHANGE_COLUMN:
                self::_ChangeColumn($c, $item, $ctrl, $tables);
                break;
            case DbSchemasConstants::OP_RENAME_COLUMN:
                $tb = IGKSysUtil::DBGetTableName($item->table, $ctrl);
                if (!isset($tables[$tb])) {
                    break;
                }
                $v_table = $tables[$tb];
                $tabcl = &$v_table->columnInfo;
                if ($tabcl) {
                    $column = igk_getv($tabcl, $item->column);
                    if (!$column) {
                        igk_wln_e(__FILE__ . ":" . __LINE__, "missing column " . $item->column);
                    }
                    $column->clName = $item->new_name;
                    // + | --------------------------------------------
                    // + | rename a single key by replacing the old one ($arr, $old_key, $new_new, $new_value)
                    // + | 
                    $keys = array_keys($tabcl);
                    $pos = array_search($item->column, $keys);
                    $keys[$pos] = $item->new_name;
                    $vtabcl = array_slice($tabcl, 0, $pos);
                    $vtabcl[] = $column;
                    $vtabcl += array_slice($tabcl, $pos + 1);
                    $vtabcl = array_combine($keys, array_values($vtabcl));
                    $tabcl = $vtabcl;
                    igk_hook(IGKEvents::HOOK_DB_RENAME_COLUMN, [
                        'table' => $tb,
                        'new_name' => $item->new_name,
                        'column' => $item->column
                    ]);
                }
                break;
            case DbSchemasConstants::OP_CREATE_TABLE:
                $tb = IGKSysUtil::DBGetTableName($item->table, $ctrl);
                $p = Activator::CreateNewInstance(SchemaMigrationInfo::class, [
                    DB::ColumnInfo => $item->columns,
                    DB::DefTableName => $item->table,
                    strtolower(DB::Description) => $item->description,
                    'tableName' => $tb,
                    '::context_db' => 'from create table - SchemaMigration',
                    'controller' => $ctrl,
                    'prefix' => $item->prefix,
                    'definitionResolver' => null,
                ]);
                if (!isset($tables[$tb])) {
                    $tables[$tb] = $p;
                } else {
                    igk_dev_wln_e("detect table already created ", __FILE__ . ":" . __LINE__);
                }
                break;
            case DbSchemasConstants::OP_DROP_TABLE:
                break;
            case DbSchemasConstants::OP_RENAME_TABLE:
                $tb = IGKSysUtil::DBGetTableName($item->to, $ctrl);
                $to = IGKSysUtil::DBGetTableName($item->table, $ctrl);
                $p = igk_getv($tables, $to);
                if ($p) {
                    $p->defTableName = $item->to;
                    $p->tableName = $tb;
                    $p->modelClass = null;
                    igk_array_replace_key($tables, $to, $tb, $p);
                }
                break;
            default:
                if ($item && method_exists($item, 'doUpgrade')){
                    $item->doUpgrade($tables, $ctrl);
                }
                break;
        }
    }
    /**
    * auto generate doc.
    * @param mixed $c
    * @param mixed $item
    * @param mixed $ctrl
    * @param mixed &$tables
    * @throws IGKException
    * @return void
    */
    static function _ChangeColumn($c, $item, $ctrl, &$tables)
    {
        $item->table || igk_die("migration: change column missing table name");
        $tb = IGKSysUtil::DBGetTableName($item->table, $ctrl);
        $cl = $item->column;

        if (empty($cl)) {
            throw new \IGKException(" changeColumn migration [column] not defined");
        }
        if (empty($tb)) {
            throw new \IGKException(" changeColumn migration [table] not defined");
        }
        $v_tinf = $tables[$tb];
        $v_prefix = $v_tinf->prefix;
        $tabcl = &$v_tinf->columnInfo;
        if (!isset($tabcl[$cl]) &&  ($v_prefix && !isset($tabcl[$cl = StringUtility::AutoPrefix($cl, $v_prefix)]))) {
            igk_dev_wln_e("[schemap-migration] - change missing table column ", $cl);
            return;
        }
        // column to replace 
        $v_src_cl = $cl;
        $v_real_cl = $cl;
        // $item->columnInfo = $tabcl[$cl];
        // $vv = igk_getv($c->getElementsByTagName(IGK_COLUMN_TAGNAME), 0);
        // $v_ncl = DbColumnInfo::CreateWithRelation(igk_to_array($vv->Attributes), $tb, $ctrl, $tbrelations);
        $v_ncl = DbColumnInfo::CreateWithRelation($item->columnInfo, $tb, $ctrl, $tbrelations);
        if ($v_src_cl == $v_ncl->clName) {
            $v_ncl->clName = $cl;
        } else {
            $cl = $v_prefix ? StringUtility::AutoPrefix($v_ncl->clName, $v_prefix) : $v_ncl->clName;
            $v_ncl->clName = $cl;
        }
        igk_array_replace_key($tabcl, $v_real_cl, $cl, $v_ncl);
    }
    /**
     * auto generate doc.
     * @param mixed $key
     * @param mixed $item
     * @param mixed & $tables
     * @param mixed $c
     * @param BaseController $ctrl
     * @return mixed
     */
    private static function _DoDowngrade($key, $item, &$tables, $c, BaseController $ctrl)
    {
        switch ($key) {
            case DbSchemasConstants::OP_RENAME_TABLE:
                $tb = IGKSysUtil::DBGetTableName($item->table, $ctrl);
                $to = IGKSysUtil::DBGetTableName($item->to, $ctrl);
                $p = igk_getv($tables, $to);
                if ($p) {
                    $p->defTableName = $item->table;
                    $p->tableName = $to;
                    $p->modelClass = null;
                    igk_array_replace_key($tables, $to, $tb, $p);
                }
                break;
            case DbSchemasConstants::OP_RM_COLUMN:
                $tb = IGKSysUtil::DBGetTableName($item->table, $ctrl);
                if (!isset($tables[$tb])) {
                    break;
                }
                $tabcl = &$tables[$tb]->columnInfo;
                $after = $item->after;
                $keys = null;
                foreach ($c->getElementsByTagName(IGK_COLUMN_TAGNAME) as $vv) {
                    $cl = DbColumnInfo::CreateWithRelation(igk_to_array($vv->Attributes), $tb, $ctrl, $tbrelations);
                    if ($after) {
                        $keys[$cl->clName] = $cl;
                    } else {
                        $tabcl[$cl->clName] = $cl;
                    }
                }
                if ($keys) {
                    $index = array_search($after, array_keys($tabcl));
                    $ckey = array_merge(array_slice($tabcl, 0, $index + 1), $keys, array_slice($tabcl, $index));
                    $tabcl = $ckey;
                }
                break;
            case DbSchemasConstants::OP_ADD_COLUMN:
                $tb = IGKSysUtil::DBGetTableName($item->table, $ctrl);
                $ref = igk_getv($tables, $tb);
                if (is_null($ref)) {
                    break;
                    // igk_wln_e(__FILE__.":".__LINE__, $tb, "op migration add column [$ref] is null", $item);
                }
                $tabcl = &$tables[$tb]->columnInfo;
                $columns = $item->columns;
                foreach ($c->getElementsByTagName(IGK_COLUMN_TAGNAME) as $vv) {
                    $name = $vv['clName'];
                    if ($name)
                        unset($tabcl[$name]);
                }
                break;
            case DbSchemasConstants::OP_CHANGE_COLUMN:
                if (empty($item->column)) {
                    igk_ilog('changecolumn, $item->column is empty');
                } else {
                    $tb = IGKSysUtil::DBGetTableName($item->table, $ctrl);
                    $tabcl = &$tables[$tb]->columnInfo;
                    $tabcl[$item->column] = $item->columnInfo;
                }
                break;
            case DbSchemasConstants::OP_RENAME_COLUMN:
                $tb = IGKSysUtil::DBGetTableName($item->table, $ctrl);
                $tabcl = &$tables[$tb]->columnInfo;
                $column = $tabcl[$item->new_name];
                $column->clName = $item->column;
                $tabcl[$column->clName] = $column;
                unset($tabcl[$item->new_name]);
                break;
            case DbSchemasConstants::OP_CREATE_TABLE:
                $tb = IGKSysUtil::DBGetTableName($item->table, $ctrl);
                if (!isset($tables[$tb])) {
                    unset($tables[$tb]);
                }
                break;
            case DbSchemasConstants::OP_DROP_TABLE:
                Logger::danger('restore data table is missing');
                break;
        }
    }
    /**
     * auto generate doc.
     * @param mixed $tmigrations
     * @param array & $tables
     * @param null|BaseController $ctrl
     * @param mixed $callback
     * @return mixed
     */
    private function _do_migration($tmigrations, array &$tables, ?BaseController $ctrl, $callback)
    {
        $migrations = &$this->migrations;
        $mighandler = new SchemaMigrationHookHandler;
        $mighandler->controller =  $ctrl;
        $mighandler->tables =  &$tables;
        $mighandler->register();
        foreach ($tmigrations as $mig) {
            $v_m = new \IGK\System\Database\SchemaBuilderMigration();
            $v_m->controller = $ctrl;
            foreach ($mig->getChilds() as $c) {
                if (empty($fc = $c->tagName) || ($c instanceof \IGK\System\Html\Dom\HtmlCommentNode))
                    continue;
                $item = $v_m->$fc()->load($c);
                $key = strtolower($fc);
                $callback($key, $item, $tables, $c, $ctrl);
            }
            $migrations[] = $v_m;
            if ($v_m->controller instanceof IGKModuleListMigration) {
                $v_m->controller = $v_m->controller->getHost();
            }
        }
        $mighandler->unregister();
    }
    /**
    * oad schema and downgrade
    * @param mixed $migrations
    * @param array & $tables
    * @param ?BaseController $ctrl
    * @return void
    */
    public function upgrade($migrations, array &$tables, ?BaseController $ctrl)
    {
        return $this->_do_migration($migrations, $tables, $ctrl, [self::class, '_DoUpgrade']);
    }
    /**
     * load schema and downgrade
     * @param mixed $migrations
     * @param array & $tables
     * @param BaseController $ctrl
     * @return void
     */
    public function downgrade($migrations, array &$tables,  BaseController $ctrl)
    {
        return $this->_do_migration($migrations, $tables, $ctrl, [self::class, '_DoDowngrade']);
    }
}
