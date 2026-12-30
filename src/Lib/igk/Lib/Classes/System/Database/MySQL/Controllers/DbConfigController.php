<?php
// @author: C.A.D. BONDJE DOUE
// @filename: DbConfigController.php
// @date: 20220803 13:48:57
// @desc: 
namespace IGK\System\Database\MySQL\Controllers;

use Error;
use Exception;
use IGK\Controllers\BaseController;
use IGK\Controllers\SysDbController;
use IGK\Database\DbSchemas;
use IGK\Database\IDatabaseCreator;
use IGK\Helper\Database;
use IGK\Helper\IO;
use IGK\Helper\NotifyHelper;
use IGK\Helper\StringUtility;
use IGK\Models\Apps;
use IGK\Models\DbLogs;
use IGK\System\Models\IModelDefinitionInfo;
use IGK\Resources\R;
use IGK\System\Caches\DBCaches;
use IGK\System\Configuration\Controllers\ConfigControllerBase;
use IGK\System\Configuration\Controllers\ConfigControllerRegistry;
use IGK\System\Configuration\Controllers\ControllerAndArticlesController;
use IGK\System\Console\BalafonApplication;
use IGK\System\Console\Commands\ResetDbCommand;
use IGK\System\Console\Logger;
use IGK\System\Database\DbUtils;
use IGK\System\Database\IDatabaseHost;
use IGK\System\Database\MySQL\DataAdapter;
use IGK\System\Database\MySQL\Helper\MySQLDumpHelper;
use IGK\System\Exceptions\ArgumentTypeNotValidException;
use IGK\System\Exceptions\CssParserException;
use IGK\System\Exceptions\EnvironmentArrayException;
use IGK\System\Html\Dom\HtmlComponents;
use IGK\System\Html\Dom\HtmlSearchNode;
use IGK\System\Html\HtmlUtils;
use IGK\System\Http\NotAllowedRequestException;
use IGK\System\Http\RequestHandler;
use IGK\System\Http\RequestResponseCode;
use IGK\System\Number;
use IGKCSVDataAdapter;
use IGKEvents;
use IGKException;
use IGKLog;
use IGKModuleListMigration;
use IGK\IDataAdapter;
use IGK\System\Console\Commands\DbMigrateCommand;
use IGK\System\Database\MySQL\BooleanQueryResult;
use mysqli;
use ReflectionException;
use TypeError;
use function igk_resources_gets as __;

/**
 *  USE TO CONFIGURE MYSQL DATABASE ACCESS
 */
final class DbConfigController extends ConfigControllerBase implements IDatabaseHost
{
    const LOG_TAG = 'sys-dbconfig';
    const NOTIFY_TAG = 'mysql:tools';
    /**
     * session parameter: result of the last restore, waiting to be shown
     */
    const RESTORE_RESULT = 'mysql:restore-result';
    /**
     * Constant: loadtables db.
     * @var mixed
     */
    const LOADTABLES_DB = 0xa4;
    /**
     * Constant: search db.
     * @var mixed
     */
    const SEARCH_DB = 0xa4;
    /**
     * Constant: selected db.
     * @var mixed
     */
    const SELECTED_DB = 0xa1;
    /**
     * Constant: tabinfo db.
     * @var mixed
     */
    const TABINFO_DB = 0xa3;
    /**
     * Constant: viewmyadmin db.
     * @var mixed
     */
    const VIEWMYADMIN_DB = 0xa2;
    /**
     * Property: tabinfo.
     * @var mixed
     */
    static $sm_tabinfo;
    /**
     * Returns Can Init Db.
     */
    public function getCanInitDb()
    {
        return false;
    }
    /**
     * indicate if use data schema
     * @return bool 
     */
    function getUseDataSchema(): bool
    {
        return igk_getctrl(SysDbController::class)->getUseDataSchema();
    }
    /**
     * indicate data adpater name to use
     * @return null|string 
     */
    function getDataAdapterName(): string
    {
        return igk_getctrl(SysDbController::class)->getDataAdapterName();
    }
    /**
     * return data definition. \
     * if getUseDataSchema() return false
     * @return  ?IModelDefinitionInfo 
     */
    function getDataTableInfo(): ?IModelDefinitionInfo
    {
        return igk_getctrl(SysDbController::class)->getDataTableInfo();
    }
    /**
     * Returns Data Table Definition.
     * @param null|string $tablename
     */
    public function getDataTableDefinition(?string $tablename = null)
    {
        return SysDbController::ctrl()->getDataTableDefinition($tablename);
    }
    /**
     * auto generate doc.
     * @param mixed $tr
     * @param mixed $tablename
     * @param mixed $selectedDb the default value is null
     */
    private function __addEditTable($tr, $tablename, $selectedDb = null)
    {
        $tr->addTd()->li()->add("a", array("href" => igk_js_post_frame($this->getUri("db_viewtableentries_ajx&n=" . $tablename . ($selectedDb ? "&from=" . $this->selectedDb : IGK_STR_EMPTY)))))->add("img", array(
            "width" => "16px",
            "height" => "16px",
            "src" => R::GetImgUri("edit_16x16"),
            "alt" => __("tip.editdatabase")
        ));
    }
    /**
     * send query request
     */
    public function __db_query_r_ajx()
    {
        $g = null;
        $mysql = igk_get_data_adapter(IGK_MYSQL_DATAADAPTER, true);
        $q = trim(igk_getr("clQuery", ''), ' ;');
        $data = null;
        if (empty($q) || ((php_sapi_name() != 'cli') && !igk_is_conf_connected()))
            igk_exit();
        if (!preg_match("#^(SELECT|UPDATE|DELETE|SHOW|ALTER|INSERT|CREATE|DROP|DESCRIBE) (.)+#i", $q)) {
            igk_wl("/!\\" . __("Query not allowed : {0}", $q));
            igk_exit();
        }
        if (preg_match("/^SELECT /i", $q)) {
            $g = $mysql->sendQuery("SELECT COUNT(*) as count FROM (" . $mysql->escape_string($q) . ") as dummy");
            if ($g) {
                if ($g instanceof BooleanQueryResult) {
                    if (!$g->success()) {
                        // + | --------------------------------------------------------------------
                        // + | not found or 
                        // + |
                        igk_wl_e("/!\\ " . __("Not found or missing"));
                    }
                    igk_wl_e("/!\\ response ");
                }
                $r = $g->getRowAtIndex(0);
                if ($r && ($r->count > 20)) {
                    $q .= " Limit 1, 20";
                }
                igk_ilog('query: ' . $q);
                $data = $mysql->sendQuery($q);
            }
        }
        if ($q) {
            $this->setParam("query", $q);
            $r = $mysql->sendQuery($q, true);
            if ($r && ($r->getRowCount() > 0)) {
                $uri = igk_register_temp_uri(__CLASS__) . "/page/";
                $selected = 1;
                $dv = igk_create_node("div");
                $dv->setClass("fitw");
                $dv->div()->Content = $q;
                $dv->div()
                    ->setStyle("min-height:80px; line-height:1")
                    ->tablehost()->setClass("posab fit overflow-y-a")
                    ->addDbResult($g ? $r : [], $uri, $selected, igk_configs()->db_query_page_result ?? 50, "#query-s-r");

                //$dv->renderAJX();
                if ($data) {
                    $headers = array_keys($data->getRowAtIndex(0)->to_array());
                    array_unshift($headers, ' ');
                    array_push($headers, ' ');
                    array_push($headers, ' ');
                    array_push($headers, ' ');
                    $dv->div()->tablehost()->setClass("fitw overflow-x-a")
                        ->dbTableView($data->getRows(), $headers, null);
                }
                $dv->renderAJX();
            } else {
                if ($error = $mysql->getError()) {
                    igk_ilog("SQLError: " . json_encode($error));
                } else {
                    igk_ilog("no data found");
                }
            }
        }
    }
    /**
     * Page.
     * @param mixed $view
     */
    public function page($view = 0)
    {
        $q = $this->getParam("query");
        if ($q && ($mysql = igk_get_data_adapter(IGK_MYSQL_DATAADAPTER, true)) && $mysql->connect()) {
            $g = $mysql->sendQuery($q);
            if ($g && ($g->RowCount > 0)) {
                $uri = igk_register_temp_uri(__CLASS__) . "/page/";
                $selected = $view;
                $dv = igk_create_node("div");
                $dv->div()->Content = $q;
                $dv->div()->setClass("igk-table-host overflow-x-a fitw bdr-1")
                    ->addDbResult($g, $uri, $selected, 5);
                $dv->renderAJX();
            }
            $mysql->close();
        }
    }
    /**
     * auto generate doc.
     * @param mixed $o
     * @param mixed $e
     */
    private function __inittable_callback($o, $e)
    {
        $tbname = $e[0];
        $desc = $e[1];
        $this->_regTableDefinition($o, $tbname, $desc);
    }
    /**
     * restore data base table from definition
     * @param mixed $table
     * @param mixed $header
     * @param mixed $definition
     * @param mixed $sync
     */
    private function __restoredb($table, $header, $definition, $sync = 0)
    {
        throw new \IGKException("method not implement : " . __METHOD__);
    }
    /**
     * auto generate doc.
     * @param mixed $tb
     * @param mixed $ctrl
     */
    private function _addTable($tb, $ctrl)
    {
        if (empty($tb))
            return false;
        $v_table = &$this->getLoadTables();
        if ($v_table === null) {
            igk_die("loaded table is empty");
        }
        if (isset($v_table[$tb]) && ($v_table[$tb] !== $ctrl)) {
            igk_die("Table '$tb' already loaded by : " . get_class($v_table[$tb]) . "<br />" . ", Requested =&gt; " . get_class($ctrl) . "<br />" . ", " . (igk_sys_reflect_class(get_class($v_table[$tb])))->getFileName() . " Instance possibly missmatch");
            return false;
        }
        $v_table[$tb] = $ctrl;
        return true;
    }
    /**
     * auto generate doc.
     * @param mixed $h
     * @param mixed $mysql
     */
    private function _db_viewTables($h, $mysql)
    {
        $conf_title = array("class" => "igk-cnf-title");
        $conf_search = $this->getParam('db:searchtable');
        $d = $h->div();
        $d->Content = __("User not allowed to view database");
        $d->addBr();
        if ($mysql->connect()) {
            $mysql->selectdb(igk_configs()->db_name);
            try {
                $r = $this->_getTables($conf_search);
                $d->add("div", $conf_title)->Content = igk_configs()->db_name . " Tables";
                $d->addHSep();
                $d->add(new HtmlSearchNode($this->getUri("searchtable"), $conf_search))->setClass("dispb");
                $d->addHSep();
                $frm = $d->addForm();
                $frm["action"] = $this->getUri("tableview");
                $v_table = $frm->addTable();
                if ($r && ($r->Rows != null)) {
                    $v_theader = false;
                    foreach ($r->Rows as $tab) {
                        if ($tab) {
                            if (!$v_theader) {
                                $v_theader = true;
                                $li = $v_table->addTr();
                                HtmlUtils::AddToggleAllCheckboxTh($li);
                                $li->add("th", array("class" => "fitw"))->Content = __(IGK_FD_NAME);
                                $li->add("th")->Content = IGK_HTML_SPACE;
                                $li->add("th")->Content = IGK_HTML_SPACE;
                            }
                            $tr = $v_table->addTr();
                            foreach ($tab as  $v) {
                                $s = $v;
                                $tr->addTd()->addInput("tname[]", "checkbox", $s);
                                $tr->addTd()->li()->addA(igk_js_post_frame($this->getUri("db_viewtableentries_ajx&n=" . $s . "&from=" . igk_configs()->db_name)))->Content = $s;
                                $this->__addEditTable($tr, $s, igk_configs()->db_name);
                                $tr->td()->li()->ajxa($this->getUri("db_droptable_ajx&n=" . $s . "&from=" . igk_configs()->db_name))
                                    ->Content = igk_svg_use("close");
                            }
                        }
                    }
                    $div = $frm->addActionBar();
                    $div->addAJXA($this->getUri("db_dropSelectedTable_ajx"))->Content = __("btn.droptableselection");
                }
                igk_html_toggle_class($v_table, "tr");
            } catch (\Exception $ex) {
            }
            $mysql->close();
        } else {
            $h->div()->Content = "failed to connect to database";
        }
    }
    /**
     * auto generate doc.
     * @param mixed $searchkey the default value is null
     */
    private function _getTables($searchkey = null)
    {
        $r = null;
        $ad = igk_get_data_adapter($this, true);
        $tab = [];
        if ($ad && $ad->connect(igk_configs()->db_name)) {
            $r = $ad->listTables();
            $ad->close();
            if ($r) {
                if (count($r) > 0) {
                    if ($searchkey != null) {
                        $q = strtolower($searchkey);
                        foreach ($r as $t) {
                            if (strstr(strtolower($t->table), $q)) {
                                $tab[] = $r;
                            }
                        }
                    } else {
                        $tab = $r;
                    }
                    return $tab;
                }
            }
        }
        return null;
    }
    /**
     * auto generate doc.
     * @param mixed $searchkey the default value is null
     */
    private function _getTablesFromSelectedDb($searchkey = null)
    {
        if (empty($this->SelectedDb))
            return;
        $r = null;
        $mysql = igk_get_data_adapter($this, true);
        if ($mysql) {
            $mysql->connect($this->SelectedDb);
            $r = $mysql->listTables();
            $mysql->close();
            if ($r && !$r->resultTypeIsBoolean()) {
                $tab = $r->createEmptyResult($r);
                $n = $r->Columns[0]->name;
                if ($searchkey != null) {
                    $q = strtolower($searchkey);
                    foreach ($r->Rows as $t) {
                        if (strstr(strtolower($t->$n), $q)) {
                            $tab->addRow(array("Table" => $t->$n));
                        }
                    }
                    return $tab;
                } else {
                    foreach ($r->Rows as $t) {
                        $tab->addRow(array("Table" => $t->$n));
                    }
                    return $tab;
                }
            }
        }
        return null;
    }
    /**
     * dialog that tells if the restore succeeded or not
     * @param mixed $target
     * @param array $result success, message
     */
    private function _showRestoreResult($target, array $result)
    {
        $success = !empty($result["success"]);
        $d = igk_create_node("div");
        $d->div()->setClass("igk-panel " . ($success ? "igk-success" : "igk-danger"))->setAttribute("role", $success ? "status" : "alert")
            ->Content = igk_getv($result, "message");
        $d->actionbar()->addABtn("#")
            ->on("click", "igk.winui.controls.panelDialog.close(); return false;")
            ->Content = __("btn.close");
        $target->paneldialog(__($success ? "title.mysqlrestore.success" : "title.mysqlrestore.failed"), $d, ["closeBtn" => "drop"]);
    }
    /**
     * auto generate doc.
     * @param mixed $frm
     */
    private function _showDataBaseBackup($frm)
    {
        $v_dir = igk_io_applicationdir() . "/" . IGK_BACKUP_FOLDER;
        $bckdiv = $frm->div();
        $bckdiv->h2()->Content = __("title.backup");
        // no autohide: the result of a restore must stay readable
        $frm->notifyhost("db_restore", false);
        if ($result = $this->getParam(self::RESTORE_RESULT)) {
            $this->setParam(self::RESTORE_RESULT, null);
            $this->_showRestoreResult($frm, $result);
        }
        $frm->actionbar()->addABtn($this->getUri("mysqldumpDb"))->Content = __("btn.mysqldump");
        $v_table = $frm->table()->setClass('igk-table-striped');
        $v_hasfile = false;
        if (is_dir($v_dir)) {
            $v_theader = false;
            foreach (igk_io_getfiles($v_dir, "/\.(csv|zip|sql\.gz)$/", false) as $file) {
                if (!$v_theader) {
                    $v_theader = true;
                    $li = $v_table->tr();
                    HtmlUtils::AddToggleAllCheckboxTh($li);
                    $li->th()->Content = __(IGK_FD_NAME);
                    $li->th()->setStyle("text-align: right")->Content = __("Size");
                    $li->th()->Content = IGK_HTML_SPACE;
                    $li->th()->Content = IGK_HTML_SPACE;
                }
                $f = basename($file);
                $li = $v_table->tr();
                $li->td()->addInput(IGK_STR_EMPTY, "checkbox");
                $li->td()->add("a", array("href" => $this->getUri("downloadbackupfile&file=" . $f)))->Content = $f;
                $li->td()->setStyle("text-align: right; white-space: nowrap")->Content = IO::GetFileSize((int)@filesize($file));
                $td = $li->td();
                $is_dump = substr($f, -strlen(MySQLDumpHelper::EXTENSION)) === MySQLDumpHelper::EXTENSION;
                $td->ajxa($this->getUri(($is_dump ? "mysqlRestoreDb" : "db_dbRestore") . "&file=" . $f))
                    ->Content = igk_svg_use("reload");
                $li->td()->ajxa(
                    $this->getUri("dropBackup&file=" . $f)
                )
                    ->content = igk_svg_use("close");
                $v_hasfile = true;
            }
        }
        if ($v_hasfile) {
            $bar = $frm->actionbar();
            $bar->ajxa($this->getUri("ClearBackup"))
                ->setClass("igk-btn")
                ->Content = __("btn.clearAllBackup");
        } else {
            $frm->div()->Content = __("No backup found");
        }
        igk_html_toggle_class($v_table, "tr");
    }
    /**
     * auto generate doc.
     * @param mixed $r
     * @param mixed $c
     * @param mixed $conf_title the default value is null
     */
    private function _showDataBases($r, $c, $conf_title = null)
    {
        $conf_title = $conf_title ?? array("class" => "igk-cnf-title");
        igk_html_add_title($c, "title.DATABASES");
        $c->addHSep();
        $sdb = $this->SelectedDb;
        if (!empty($sdb)) {
            $c->div()->addTip()->Content = __("tip.db.selecteddb", $sdb);
        } else {
            $c->div()->Content = __("No Database selected");
        }
        $div = $c->div();
        $div["class"] = "no-wrap";
        $frm = $div->form();
        $frm["action"] = $this->getUri("dataview");
        $v_table = $frm->div()->setClass("overflow-x-a")->addTable()->setClass("igk-table-striped");
        $v_theader = false;
        if ($r->RowCount > 0) {
            if ($this->SelectedDb == null)
                $this->SelectedDb = strtolower(igk_configs()->db_name);
            foreach ($r->Rows as $tab) {
                if (!$v_theader) {
                    $v_theader = true;
                    $li = $v_table->addTr();
                    $li->add("th")->space();
                    $li->add("th", array("class" => "fitw"))->Content = __("clDataBaseName");
                    $li->add("th")->Content = IGK_HTML_SPACE;
                    $li->add("th")->Content = IGK_HTML_SPACE;
                }
                foreach ($tab as  $v) {
                    $tr = $v_table->addTr();
                    if (strtolower($v) == $this->SelectedDb) {
                        $tr["class"] = "+igk-selectdb-row";
                    }
                    $tr->addTd()->space();
                    $li = $tr->addTd()->li();
                    if ($this->__canEditDb($v)) {
                        $li->add("a", array("href" => $this->getUri("selectdb&n=" . $v)))
                            ->Content = $v;
                    } else {
                        $li->Content = $v;
                    }
                    $tr->addTd()->space();
                    $tr->addTd()->space();
                }
            }
        }
        $frm->addBr();
        igk_html_toggle_class($v_table, "tr");
        $frm = $div->form();
        $frm["id"] = "details";
        $frm["action"] = $this->getUri("viewtables");
        return $frm;
    }
    /**
     * can edit database
     * @param string $db 
     * @return bool 
     */
    private function __canEditDb(string $db)
    {
        return !in_array($db, ["mysql", DataAdapter::DB_INFORMATION_SCHEMA, "performance_schema", 'sys']);
    }
    /**
     * auto generate doc.
     * @param mixed $c
     * @param mixed $conf_title
     * @param mixed $selected
     */
    private function _showSelectedDbTables($c, $conf_title = null, $selected = 1)
    {
        $k = "request:" . __FUNCTION__;
        $h = $this->getParam($k);
        $c->setId("tableview");
        if (!igk_is_ajx_demand()) {
            if (!$h) {
                $this->setParam($k, 1);
                $c->div()->addAJXScriptContent($this->getUri("demandToShowDataBase_ajx"));
            } else {
                $this->getParam($k, null);
                igk_die(array(
                    "code" => 404,
                    "message" => "/!\\ loaping on getting database is not allowed."
                ));
            }
            return;
        }
        $db = "";
        $v_search = $this->getParam('db:searchtable');
        $this->setParam($k, null);
        $tab = $this->_getTablesFromSelectedDb($db);
        if (count($tab) <= 0) {
            return;
        }
        igk_html_add_title($c, "title.Tables");
        $c->addHSep();
        $s = new HtmlSearchNode($this->getUri("searchtable"), $v_search);
        $c->div()->add($s);
        $div = $c->div()->setId("igkdb_tablelist");
        $frm = $div->addForm();
        $frm["action"] = $this->getUri("db_dropSelectedTable");
        $frm->div()->Content = $tab->RowCount;
        $table = $frm->div()->setStyle("overflow:auto;")->addTable();
        $tr = $table->addTr();
        HtmlUtils::AddToggleAllCheckboxTh($tr);
        $tr->add("th", array("class" => "fitw"))->Content = __("lb.Name");
        $tr->add("th")->Content = IGK_HTML_SPACE;
        $tr->add("th")->Content = IGK_HTML_SPACE;
        igk_html_paginate(
            $table,
            $frm,
            $tab->Rows,
            10,
            function ($table, $k, $v) {
                $s = $v["Table"];
                $tr = $table->addTr();
                $tr->addTd()->addInput("tname[]", "checkbox", $s);
                $tr->addTd()->add("a", array("href" => igk_js_post_frame($this->getUri("db_viewtableentries_ajx&n=" . $s . "&from=" . $this->SelectedDb))))->Content = $s;
                $this->__addEditTable($tr, $s, $this->SelectedDb);
                $tr->addTd()->li()->add("a", array("href" => igk_js_post_frame($this->getUri("db_droptable_ajx&n=" . $s))))->add("img", array(
                    "width" => "16px",
                    "height" => "16px",
                    "src" => R::GetImgUri("drop_16x16"),
                    "alt" => __("tip.dropdatabase")
                ));
            },
            igk_io_currenturi() . '/' . $this->getUri("viewtable&v="),
            $selected
        );
        $div = $frm->addActionBar();
        $div->addAJXA($this->getUri("db_dropSelectedTable_ajx"))->Content = __("btn.droptableselection");
        $div->addAJXA($this->getUri("db_drop_alltable_ajx"))->Content = __("btn.dropall");
    }
    /**
     * auto generate doc.
     * @param mixed $reset the default value is 0
     */
    private function _storeDbCache($reset = 0)
    {
        // + | --------------------------------------------------------------
        // + | store all loaded tables info that matche the MySQL dataAdapter
        // + |
        $f = $this->getCacheFile();
        $o = "";
        $tables = &$this->getLoadTables();
        if ($tables) {
            $kt = 0;
            foreach ($tables as $k => $v) {
                if ($kt) {
                    $o .= IGK_LF;
                }
                $o .= $k . ":" . get_class($v);
                $kt = 1;
            }
            igk_io_w2file($f, $o, true);
        }
        if (!$reset) {
            $tables = [];
        }
    }
    /**
     * auto generate doc.
     * @param mixed $zdiv
     */
    private function _view_conf_backup($zdiv)
    {
        $this->_showDataBaseBackup($zdiv->addPanelBox());
    }
    /**
     * shows datas base
     * @param mixed $zdiv
     */
    private function _view_conf_datas($zdiv)
    {
        $zdiv->clearChilds();
        $frm = null;
        $mysql = igk_get_data_adapter(IGK_MYSQL_DATAADAPTER, true);
        $v_table = null;
        $pan = $zdiv->addPanelbox();
        $pan->h2()->Content = __("Datas");
        $h = $pan->addRow();
        $div1 = $h->addCol("igk-col-3-3")->div()->setClass("db_info");
        $conf_title = null;
        if ($mysql) {
            if ($mysql->connect()) {
                try {
                    $r = $mysql->sendQuery("SHOW DATABASES");
                    if ($r && !$r->resultTypeIsBoolean() && ($r->RowCount > 0)) {
                        $this->_showDataBases($r, $div1, $conf_title);
                        $div1 = $div1->addActionBar();
                        $div1->addABtn($this->getUri("pinitSDb"))->Content = __("btn.initDb");
                        $div1->addABtn($this->getUri("backupDb"))->Content = __("btn.backupdatabase");
                    } else {
                        $row = $div1->div()->addRow();
                        $row->addCol()->Content = __("msg.cantshowdatabase");
                        $this->_db_viewTables($h, $mysql);
                    }
                    if (!empty($this->SelectedDb)) {
                        $div2 = $h->addCol("igk-col-3-2")->div();
                        $this->_showSelectedDbTables($div2, $conf_title);
                    }
                } catch (Exception $ex) {
                    $this->_db_viewTables($h->addCol("igk-col-3-3"), $mysql);
                }
                $mysql->close();
            } else {
                $div1->panel()->setClass('igk-danger')->Content = __("Failed to connect or select the default database.");
            }
        }
    }
    /**
     * auto generate doc.
     * @param mixed $zdiv
     */
    private function _view_conf_general($zdiv)
    {
        $pan = $zdiv->addPanelBox();
        $pan->h3()->Content = __("Mysql Database Configuration");
        $pan->div()->p()->article(null, "help/mysql.db.config.help");
        $frm = $pan->addForm();
        $frm->setStyle("max-width:300px;");
        $frm["method"] = "POST";
        $frm["action"] = $this->getUri("updatedb");
        $cnf = igk_configs();
        $frm->addFields(
            [
                "dbServer" => ["attribs" => ["class" => "igk-form-control required", "placeholder" => __("Server"), "value" => $cnf->db_server]],
                "dbUser" =>   ["attribs" => ["class" => "igk-form-control", "placeholder" => __("user"), "value" => $cnf->db_user]],
                "dbPasswd" => ["type" => "password", "attribs" => [
                    "class" => "igk-form-control",
                    "placeholder" => __("password"),
                    "autocomplete" => 'new-password',
                    "value" => null
                ]],
                "dbName" =>   ["attribs" => ["class" => "igk-form-control", "placeholder" => __("dbname"), "value" => $cnf->db_name]],
                "dbPort" =>   ["attribs" => ["class" => "igk-form-control", "placeholder" => __("dbport"), "value" => $cnf->db_port]],
            ]
        );
        $frm->addBr();
        $_cbar = $frm->addActionBar();
        $_cbar->addBtn("btn_update", __("Update"))->setClass("-clsubmit +igk-btn");
        $check_uri = $this->getUri("check_con_ajx");
        $_cbar->addBtn("btn_checkconnect", __("Check connection"))->setClass("-clsubmit +igk-btn")->setAttribute("onclick", "javascript: ns_igk.ajx.get('{$check_uri}'); return false");
    }
    /**
     * auto generate doc.
     * @param mixed $zdiv
     */
    private function _view_conf_query($zdiv)
    {
        $pan = $zdiv->addPanelBox();
        $pan->h2()->Content =  __("MySQL Query Tool");
        $h = $pan->div()->addRow();
        $dv = $h->addCol("fitw")->div();
        $frm = $dv->addForm();
        $frm["action"] = $this->getUri("__db_query_r_ajx");
        $frm["igk-ajx-form"] = 1;
        $frm["igk-ajx-form-no-autoreset"] = 1;
        $frm["igk-ajx-form-target"] = "#query-s-r";
        $row = $frm->row();
        $row['class'] = 'dispflex';
        $row->col("igk-col-12-9")->div()->addTextArea()->setId("clQuery")->setClass("igk-form-control fitw-i")->setStyle("height:150px")
            ->Content = igk_getr('clQuery') ?? "Select * From `table` ";
        $ul = $row->col("igk-col-12-3")->div()->setId("query_helper")->ul();
        try {
            if ($r = $this::db_query("SHOW TABLES", false)) {
                $g = $r->getColumns();
                $clname = $g[0]->name;
                $ul->loop($r->getRows())->host(function ($n, $i) use ($clname) {
                    $n->li()->a("#")
                        ->setStyle('padding: 5px 12px;')
                        ->on("click", "\$igk('#clQuery').first().o.value = 'SELECT * from `'+this.o.innerHTML+'`'; return false;")->content = $i->{$clname};
                });
                $ul->setStyle("max-height: 150px; overflow-x:clip; overflow-y:auto;");
            }
            $acb = $frm->addActionBar();
            $acb->addInput("btn.send", "submit", __('Execute'))->setClass("-clsubmit +igk-btn igk-btn-default");
        } catch (TypeError $error) {
            $ul->panelbox()->setclass('igk-danger')->Content = __("failed to get tables from MySQL database");
        }
        $dv->div()->setId("query-s-r")->setClass("fitw-i");
    }
    /**
     * auto generate doc.
     * @param mixed $zdiv
     */
    private function _view_conf_tools($zdiv)
    {
        $pan = $zdiv->addPanelBox();
        $pan->div()->h2()->Content = __("Tools");
        $notify = $pan->notifyhost(self::NOTIFY_TAG);
        $notify->setAutohide(false);// = false;

        $frm = $pan->form();
        $bar = $frm->addActionBar();
        if (igk_server_is_local() && ($h = igk_configs()->phpmyadmin_uri)) {
            $bar->addABtn($this->getUri("gotophpmyadmin"))->Content = __("btn.phpmyadmin");
        }
        $frm->fields([
            'confirm' => ['type' => 'hidden', 'value' => 0]
        ])->cref()->ajx();
        // + | --------------------------------------------------------------------
        // + | mysql database tools actions 
        // + |
        $bar->addABtn($this->getUri("pinitSDb"))
            ->on('click', igk_environment()->isOps() ? 'igk.ctrl.db.configs.confirmBeforeInitSystemDatabase' : 'true')
            ->Content = __("btn.initDb");
        $bar->addABtn($this->getUri("backupDb"))->Content = __("btn.backupdatabase");
        $bar->addABtn($this->getUri("pdropDb"))->Content = __("Drop database");
        $bar->addABtn($this->getUri("pMigrate"))->Content = __("Migrate");
        $bar->abtn($this->getUri("pCleanTable"))->Content = __("Clean Database");
        if (!igk_environment()->isOPS()){
            $bar->addABtn($this->getUri("pSeed"))->Content = __("Seed");
        }
        $bar->addAJXA($this->getUri("db_reload_sys_tables_ajx"))->setClass("igk-btn")->Content = __("btn.reloadsystables");
        $bar->script()->Content = <<<'JS'
            (function(){
                /**
                * auto generate doc.
                * @return mixed
                */
                function confirmBeforeInitSystemDatabase(e){
                    if (e){
                        e.preventDefault();
                        $igk('.initdb-dialog').first().showDialog();
                        $igk('.initdb-dialog').first().toggleClass('dispn');
                        return false;
                    }
                    }
                    igk.system.createNS('igk.ctrl.db.configs',{confirmBeforeInitSystemDatabase}); 
            }
            )();
JS;
        $pan->host(function ($o) {
            $form = igk_create_node('form');
            $form['action'] = $this->getUri("pinitSDb");
            $form['class'] = 'google-Roboto';
            $form->fields([
                'clean' => ['type' => 'checkbox', 'value' => 1]
            ]);
            $form->cref()->ajx()->confirm();
            $form['igk-ajx-form-complete'] = 'igk.winui.controls.panelDialog.close()';
            $a = $form->actionbar();
            $a['class'] = 'dispflex flex-row flex-justify-e';
            $dv = $a->div();
            $dv->submit('btn.init', __('Init'))->setClass("igk-btn igk-primary posr");
            $a->div()->button('btn.cancel')->setValue(__('cancel'))
                ->setClass("igk-btn igk-form-control")
                ->on('click', 'igk.winui.controls.panelDialog.close()');
            $dialog = igk_ajx_panel_dialog(__('Initialize database'), $form, 'close', function ($dialog) {
                $dialog['class'] = 'initdb-dialog google-Roboto dispn fit loc-t loc-l';
            }, false);
            $o->add($dialog);
        });
    }
    /**
     * auto generate doc.
     * @return mixed
     */
    private function notifyctrl()
    {
        return igk_notifyctrl(self::NOTIFY_TAG);
    }
    /**
     * P drop db.
     */
    public function pDropDb()
    {
        if (igk_is_conf_connected()) {
            $c = new \IGK\System\Console\Commands\MysqlCommand();
            ob_start();
            $o = $c->exec((object)[
                "options" => (object)["--action" => "dropdb"]
            ]);
            $r = ob_get_clean();
            $this->notifyctrl()->success("database cleaned");
        }
        return igk_navtocurrent();
    }
    /**
     * P clean table.
     */
    public function pCleanTable()
    {
        $ad = $this->getDataAdapter();
        $q = igk_configs()->get("db_prefix", "tbigk_") . "%";
        if (!$ad->connect()) {
            return null;
        }
        $dbname = igk_configs()->db_name;
        $op = "NOT";
        $q = $ad->escape_string($q);
        $field = "tables_in_{$dbname}";
        $rg = $ad->sendQuery("SHOW TABLES WHERE `$field` {$op} LIKE '$q'");
        if ($rg && ($rg->getRowCount() > 0)) {
            $field = ucfirst($field);
            $ad->stopRelationChecking();
            $ad->beginTransaction();
            foreach ($rg->getRows() as $r) {
                $ad->sendQuery("DROP TABLE `" . $ad->escape_string($r->$field) . "`");
            }
            $ad->commit();
            $ad->restoreRelationChecking();
        }
        $ad->close();
        return igk_navtocurrent();
    }
    /**
     * run mysql migrate
     * @return void 
     * @throws IGKException 
     * @throws ArgumentTypeNotValidException 
     * @throws ReflectionException 
     * @throws Exception 
     * @throws CssParserException 
     * @throws EnvironmentArrayException 
     * @throws Error 
     */
    public function pMigrate()
    {
        $r = null;
        if (igk_is_conf_connected()) {
            DbMigrateCommand::DoMigration(null, true);
            // igk_module_inject_all();
            // $c = new \IGK\System\Console\Commands\MysqlCommand();
            // ob_start();
            // $o = $c->exec((object)[
            //     "options" => (object)["--action" => "migrate"]
            // ]);
            // $r = ob_get_clean();
            // // + | --------------------------------------------------------------------
            // // + | pause to se report
            // // + |
            igk_ilog('migrate response: success. ' . $r, self::LOG_TAG);
            $this->notifyctrl()->success(__("database migrate"));
        }
        return igk_navtocurrent();
    }
    /**
     * P seed.
     */
    public function pSeed()
    {
        if (igk_is_conf_connected()) {
            if (igk_environment()->isOPS()) {
                $this->notifyctrl()->error(__("database seeding is not for ops"));
                return igk_navtocurrent();
            }
            $c = new \IGK\System\Console\Commands\MysqlCommand();
            $v_notify = $this->notifyctrl(); 
            try {
                ob_start();
                $o = $c->exec((object)[
                    "options" => (object)["--action" => "seed"]
                ]);
                ob_get_clean();
                $v_notify->success(__("database seed"));
            } catch (Exception $ex) {
                $v_notify->danger(__("something bad happend. {0}", $ex->getMessage()));
            }
        }
        return igk_navtocurrent();
    }
    /**
     * backup mysql database
     */
    public function backupDb()
    {
        /**
         * @var mixed $adapter 
         */
        $mysql = igk_get_data_adapter($this, true);
        if (!$mysql) {
            igk_notifyctrl()->addError("can't get " . IGK_MYSQL_DATAADAPTER . " data adapter");
            return;
        }
        $adapter = igk_get_data_adapter(IGK_CSV_DATAADAPTER);
        if (!$adapter) {
            igk_notifyctrl()->addError("can't get csv adapter");
            return;
        }
        $v_date = igk_date_now("Ymd_his");
        $v_file = igk_io_applicationdir() . "/" . IGK_BACKUP_FOLDER . "/backup_" . $v_date . ".csv";
        $out = IGK_STR_EMPTY;
        $db_table = $this->_getTables(null);
        $skip_array = [
            DbLogs::table()
        ];
        $warn = "";
        if ($adapter instanceof IGKCSVDataAdapter)
            if ($mysql->connect()) {
                if ($db_table) {
                    foreach ($db_table as $v) {
                        $v_tbname = $v->table;
                        if (in_array($v_tbname, $skip_array)) {
                            continue;
                        }
                        $query = $mysql->getGrammar()->createSelectQuery($v_tbname, null);
                        $r = $mysql->sendQuery($query);
                        if ($r) {
                            $out .= $v_tbname . IGK_LF;
                            $out .= $adapter->toCSVLineEntry($r->Columns, "name") . IGK_LF;
                            if ($r->Rows) {
                                foreach ($r->Rows as $e) {
                                    $out .= $adapter->toCSVLineEntry($e) . IGK_LF;
                                }
                            } else {
                                $warn .= ("notice: no data row for [" . $v_tbname . "]\r\n");
                            }
                            $out .= "\0" . IGK_LF;
                        } else {
                            igk_debug_wln("error: mysql adapter failed");
                            igk_debug_wln($r);
                            igk_notifyctrl()->addMsgr("Error.Config");
                        }
                    }
                } else {
                    igk_debug_wln("error: no table");
                    igk_notifyctrl()->addMsgr("Msg.NoTable");
                }
                $mysql->close();
            }
        if (!empty($warn) && !igk_sys_env_production()) {
            igk_ilog($warn);
        }
        IO::CreateDir(dirname($v_file));
        $cout = igk_str_encode_to_utf8($out);
        if (strlen($out) > 1000000) {
            igk_zip_content($v_file . ".zip", basename($v_file), $cout);
        } else {
            igk_io_w2file($v_file, $cout, true, 0666);
        }
        $this->View();
        igk_notifyctrl()->addMsgr("msg.dataBackup");
        igk_navtocurrent();
    }
    /**
     * connection settings for the mysql command line clients
     * @return array
     */
    private function _mysqlAccess(): array
    {
        $cnf = igk_configs();
        return [
            "server" => $cnf->db_server,
            "port" => $cnf->db_port,
            "user" => $cnf->db_user,
            "password" => $cnf->db_pwd
        ];
    }
    /**
     * only one dump or restore at a time. The lock is released when the handle is closed, or the process ends.
     * @return resource|false
     */
    private function _lockDbTask()
    {
        $h = @fopen(igk_io_cachedir() . "/.db-task.lock", "c");
        if ($h && !flock($h, LOCK_EX | LOCK_NB)) {
            fclose($h);
            return false;
        }
        return $h;
    }
    /**
     * dump the configured database in the backup folder
     * @param string $bin mysqldump client
     * @param string $suffix added to the file name
     * @return string created file
     */
    private function _mysqldumpFile(string $bin, string $suffix = ""): string
    {
        $dbname = igk_configs()->db_name;
        $name = "mysqldump_" . preg_replace("/[^a-z0-9_.-]/i", "_", $dbname) . "_" . date("Ymd_His") . $suffix;
        $file = igk_io_applicationdir() . "/" . IGK_BACKUP_FOLDER . "/" . $name . MySQLDumpHelper::EXTENSION;
        MySQLDumpHelper::Dump($bin, $this->_mysqlAccess(), $dbname, $file);
        return $file;
    }
    /**
     * restore the configured database from a compressed mysqldump file, after a confirmation.
     * The current database is dumped first.
     */
    public function mysqlRestoreDb()
    {
        if (!igk_is_conf_connected()) {
            return;
        }
        $cnf = igk_configs();
        $name = basename((string)igk_getr("file"));
        $file = igk_io_applicationdir() . "/" . IGK_BACKUP_FOLDER . "/" . $name;
        if (!(igk_server()->method("POST") && igk_qr_confirm())) {
            $form = igk_create_node("form");
            $form["action"] = $this->getUri("mysqlRestoreDb");
            $form->cref();
            // one click only: a restore takes time
            $form->setAttribute("onsubmit", "this.querySelectorAll('[type=submit]').forEach(function(b){ b.disabled = true; });");
            $form->div()->setStyle("max-width: 360px")->Content = __("msg.mysqlrestore.question", htmlspecialchars($name), htmlspecialchars($cnf->db_name));
            $form->addInput("file", "hidden", $name);
            $form->addInput("confirm", "hidden", "1");
            $form->actionbar(HtmlUtils::ConfirmAction());
            igk_ajx_panel_dialog(__("Confirm db restore"), $form);
            return;
        }
        $success = false;
        $dump = MySQLDumpHelper::Locate($cnf->get(MySQLDumpHelper::CONFIG_BIN));
        $client = MySQLDumpHelper::Locate($cnf->get(MySQLDumpHelper::CONFIG_CLIENT_BIN), MySQLDumpHelper::CLIENT_NAMES);
        if (!igk_valid_cref(1)) {
            $message = __("msg.mysqlrestore.expired");
        } else if (!$dump) {
            $message = __("msg.mysqldump.notfound", MySQLDumpHelper::CONFIG_BIN);
        } else if (!$client) {
            $message = __("msg.mysqlrestore.notfound", MySQLDumpHelper::CONFIG_CLIENT_BIN);
        } else if ((substr($name, -strlen(MySQLDumpHelper::EXTENSION)) !== MySQLDumpHelper::EXTENSION) || !MySQLDumpHelper::IsComplete($file)) {
            $message = __("msg.mysqlrestore.invalid", htmlspecialchars($name));
        } else if (!($lock = $this->_lockDbTask())) {
            $message = __("msg.mysqldump.running");
        } else {
            // a closed browser must not stop a restore half way
            ignore_user_abort(true);
            @set_time_limit(0);
            $safety = null;
            try {
                $safety = $this->_mysqldumpFile($dump, "_before-restore");
                MySQLDumpHelper::Restore($client, $this->_mysqlAccess(), $cnf->db_name, $file);
                $message = __("msg.mysqlrestore.done", htmlspecialchars($name), basename($safety));
                $success = true;
            } catch (Exception $ex) {
                igk_ilog("mysql restore: " . $ex->getMessage());
                $message = $safety ?
                    __("msg.mysqlrestore.failed", htmlspecialchars($ex->getMessage()), basename($safety)) :
                    __("msg.mysqlrestore.nosafety", htmlspecialchars($ex->getMessage()));
            } finally {
                fclose($lock);
            }
        }
        // shown once in a dialog, when the backup tab is displayed again
        $this->setParam(self::RESTORE_RESULT, ["success" => $success, "message" => (string)$message]);
        $this->View();
        igk_navtocurrent();
    }
    /**
     * backup the configured database with the mysqldump client, gzip compressed
     */
    public function mysqldumpDb()
    {
        if (!igk_is_conf_connected()) {
            return;
        }
        $cnf = igk_configs();
        $bin = MySQLDumpHelper::Locate($cnf->get(MySQLDumpHelper::CONFIG_BIN));
        if (!$bin) {
            igk_notifyctrl("db_restore")->addError(__("msg.mysqldump.notfound", MySQLDumpHelper::CONFIG_BIN));
        } else if (!($lock = $this->_lockDbTask())) {
            igk_notifyctrl("db_restore")->addError(__("msg.mysqldump.running"));
        } else {
            @set_time_limit(0);
            try {
                $file = $this->_mysqldumpFile($bin);
                igk_notifyctrl("db_restore")->addMsg(__("msg.mysqldump.done", basename($file)));
            } catch (Exception $ex) {
                igk_ilog("mysqldump: " . $ex->getMessage());
                igk_notifyctrl("db_restore")->addError(__("msg.mysqldump.failed", htmlspecialchars($ex->getMessage())));
            } finally {
                fclose($lock);
            }
        }
        $this->View();
        igk_navtocurrent();
    }
    /**
     * auto generate doc.
     */
    public function check_con_ajx()
    {
        igk_reset_db_dataadapter();
        $ad = igk_get_data_adapter(IGK_MYSQL_DATAADAPTER);
        $con = "failed";
        $type = "igk-danger";
        igk_set_env("sys://Db/NODBSELECT", 1);
        if ($ad && $ad->connect()) {
            $con = "success";
            $type = "igk-success";
            $ad->close();
        } else {
            if ($msg = igk_db_get_error()) {
                if (igk_environment()->isDev()) {
                    $con .= "Error message : " . $msg;
                }
                igk_ilog($msg);
            }
        }
        igk_ajx_toast(implode(" ", [__("Connection:"), __($con)]), $type);
        igk_exit();
    }
    /**
     * auto generate doc.
     */
    public function ClearBackup()
    {
        if (igk_qr_confirm()) {
            $v_dir = igk_io_applicationdir() . "/" . IGK_BACKUP_FOLDER;
            IO::RmDir($v_dir);
            $this->View();
            igk_navtocurrent();
        }
        $d = igk_create_node("div");
        $form = $d->form();
        $form["action"] = $this->getUri(__FUNCTION__);
        $form->div()->p()->Content = __(IGK_MSG_DELETEALLDATABASEBACKUP_QUESTION);
        $form->actionbar(function ($a) {
            $a->submit();
        });
        $form->confirm();
        igk_ajx_panel_dialog(__("Confirm Clear Backup"), $d);
    }
    /**
     * backup table associated to a controller
     * @param BaseController $controller
     * @param ?string $outtag
     * @param mixed $dbname
     * @param mixed $storetableinfo
     * @return mixed|bool 
     */
    public function db_backup_tables(BaseController $controller, ?string $outtag = null, $dbname = null, $storetableinfo = true)
    {
        // + | --------------------------------------------------------------------
        // + | long task
        // + |
        igk_set_timeout(0);
        $def = DBCaches::Update($controller) ?? igk_die('no definition found');
        $tables = $def->tables;
        $ad = $controller::getDataAdapter();
        $outtag = igk_create_node($outtag ?? IGK_SCHEMA_TAGNAME);
        $e = $outtag->add(IGK_ENTRIES_TAGNAME);
        if ((count($tables) > 0) && $ad && $ad->connect()) {
            $ad->setForeignKeyCheck(false);
            foreach ($tables as $table => $tabinfo) {
                if (!$tabinfo)
                    continue;
                $this->_store_info($outtag, $table, $tabinfo, $e, $ad, $storetableinfo);
            }
            $ad->setForeignKeyCheck(true);
            $ad->close();
            return true;
        }
        return false;
    }
    /**
     * Store info.
     * @param mixed $node
     * @param mixed $table
     * @param mixed $tabinfo
     * @param mixed $e
     * @param mixed $ad
     * @param mixed $storetableinfo
     */
    function _store_info($node, $table, $tabinfo, $e, $ad, $storetableinfo = true)
    {
        if ($storetableinfo) {
            $def = $node->add(DbSchemas::DATA_DEFINITION);
            $def["TableName"] = $tabinfo->tableName;
            $def["Description"] = $tabinfo->description;
            foreach ($tabinfo->columnInfo as $ck => $c) {
                $col = $def->add(IGK_COLUMN_TAGNAME);
                $col->setAttributes((array)$c);
            }
        }
        $table = $e->addNode($tabinfo);
        if ($r = $ad->selectAll($tabinfo->tableName)) {
            foreach ($r->Rows as $m => $n) {
                $table->addNode(IGK_ROW_TAGNAME)->setAttributes($n);
            }
        }
    }
    /**
     * auto generate doc.
     */
    public function db_Clearall_db_entry()
    {
        $r = $this->getParam("db:r");
        $dbname = $this->getParam("db:dbname");
        $tbname = $this->getParam("db:table");
        if (igk_qr_confirm()) {
            $db = igk_get_data_adapter($this, true);
            if ($db) {
                $db->connect();
                $db->selectdb($dbname);
                $db->deleteAll($tbname);
                $db->close();
            }
            $this->db_viewtableentries($dbname, $tbname);
        } else {
            $frame = igk_frame_add_confirm($this, "frame_Clearall", $this->getUri("db_Clearall_db_entry"));
            $frame->Form->Div->Content = __("Q.WILLYOUDROPTHECONTENTOFTHISTABLE", $tbname);
        }
    }
    /**
     * auto generate doc.
     * @param mixed $file
     * @param mixed $mode
     * @return mixed
     */
    private function _db_restore_db($file, $mode)
    {
        $r = igk_io_applicationdir() . "/" . IGK_BACKUP_FOLDER . "/" . $file;
        $v_file = igk_io_basedir($r);
        $result = false;
        if (igk_io_file_exists($v_file)) {
            $str = "";
            if (igk_io_path_ext($v_file) == "zip") {
                if (igk_app()->getApplication()->lib("zip") == false) {
                    return false;
                }
                $str = igk_zip_unzip_filecontent($v_file,  $n = igk_io_basenamewithoutext($v_file));
            } else {
                $str = igk_io_read_allfile($v_file);
            }
            $h = explode("\0", $str);
            $table = null;
            $definition = null;
            $header = null;
            $warn = "";
            $syncdata = array();
            foreach ($h as  $v) {
                $lines = explode(IGK_LF, trim($v));
                if (count($lines) < 2)
                    continue;
                $entries = array_slice($lines, 2);
                $table = trim($lines[0]);
                $header = igk_array_tokeys(IGKCSVDataAdapter::LoadString(trim($lines[1]))[0]);
                $entriecs = array();
                $definition = IGKCSVDataAdapter::LoadString(implode(IGK_LF, $entries), true, $header);
                if (igk_count($definition) == 0)
                    continue;
                $th = igk_count($header);
                $ec = -1;
                foreach ($definition as $m => $n) {
                    $ec++;
                    if (igk_count($n) != $th) {
                        $warn .= "column header doest not match the entries definition of : {$table} : {$ec} " . IGK_LF;
                        continue;
                    }
                    $row = igk_createobj($header);
                    $i = 0;
                    foreach ($header as $ss => $tt) {
                        $row->{$ss} = $n[$i];
                        $i++;
                    }
                    $entriecs[] = $row;
                }
                $syncdata[$table] = $entriecs;
            }
            $adapt = igk_get_data_adapter(IGK_MYSQL_DATAADAPTER);
            $r = 1;
            if (($adapt != null) && ($adapt->connect())) {
                $adapt->beginTransaction();
                $adapt->sendQuery("SET foreign_key_checks = 0;");
                $_syncfc = function ($adapt, $t, $e, $m) {
                    if (!($ge = $adapt->sendQuery("SELECT * FROM `{$t}` LIMIT 0")))
                        return false;
                    $tbinfo = igk_db_getdatatableinfokey($t);
                    $o = igk_createobj();
                    $g = $ge->Columns;
                    if (!$g) {
                        igk_ilog("db : $t no column found");
                        return false;
                    }
                    foreach ($ge->Columns as $d) {
                        if (!isset($tbinfo[$d->name])) {
                            igk_set_error('sys', "data table columns not match", 0xDB0001);
                            return 0;
                        }
                        $o->{$d->name} = null;
                    }
                    $r = 0;
                    switch ($m) {
                        case 1:
                            $r = $adapt->delete($t);
                            if ($r) {
                                if (is_array($e)) {
                                    foreach ($e as $v) {
                                        $mm = igk_createobj_filter($v, $o);
                                        $r = $r && $adapt->insert($t, $mm);
                                    }
                                } else
                                    $r = $r && $adapt->insert($t, $e);
                            }
                            break;
                    }
                    return $r;
                };
                $r = 1;
                foreach ($syncdata as $t => $e) {
                    $e_x = $adapt->sendQuery("SELECT * FROM `{$t}` LIMIT 0");
                    if (!$e_x) {
                        $warn .= "table [{$t}] does not exists" . IGK_LF;
                        continue;
                    }
                    $r = $r && $_syncfc($adapt, $t, $e, $mode);
                    if (!$r)
                        break;
                }
                $adapt->sendQuery("SET foreign_key_checks = 1;");
                if ($r) {
                    $adapt->commit();
                } else {
                    $adapt->rollback();
                }
                $adapt->close();
            }
            $result = $r;
        }
        return $result;
    }
    /**
     * auto generate doc.
     */
    public function db_dbRestore()
    {
        $v_f = igk_getr("file");
        $v_mode = igk_getr("mode", 1);
        if (igk_qr_confirm() && $v_mode) {
            if (!$this->_db_restore_db($v_f, $v_mode)) {
                igk_notifyctrl("db_restore")->addError(__("restore db from file failed"));
            }
            $this->View();
        } else {
            $form = igk_create_node("form");
            $form["action"] = $this->getUri("db_dbRestore");
            $form->div()->setStyle("max-width: 200px")->Content = __(IGK_MSG_RESTOREBACKUPFILE_QUESTION, $v_f);
            $form->addInput("file", "hidden", $v_f);
            $form->addInput("confirm", "hidden", "1");
            $form->actionbar(
                HtmlUtils::ConfirmAction()
            );
            igk_ajx_panel_dialog(__("Confirm db restore"), $form);
        }
    }
    /**
     * drop all tables
     */
    public function db_drop_alltable_ajx()
    {
        if (igk_qr_confirm()) {
            $this->db_drop_sys_tables();
            igk_ajx_replace_ctrl_view($this);
            igk_exit();
        }
        $b = igk_create_node();
        $frm = $b->addForm();
        $frm["action"] = $this->getUri(__FUNCTION__);
        $frm["igk-ajx-form"] = 1;
        $frm["igk-ajx-form-data"] = "{complete: function(){ ns_igk.winui.notify.close(); }}";
        $frm->addConfirm(1);
        igk_html_binddata($this, $frm->div(), "confirm.dialog.template", (object)array("clMessage" => __("msg.confirmalltablesuppression")));
        $frmdial = igk_ajx_notify_dialog(__("title.confirmalltablesuppression"), $b);
        $frmdial->renderAJX();
    }
    /**
     * auto generate doc.
     */
    public function db_drop_entry()
    {
        $n = igk_getr("n");
        $s = igk_getr("s");
        $dbname = $this->getParam("db:dbname");
        $table = $this->getParam("db:table");
        $db = igk_get_data_adapter($this, true);
        if ($db && $db->connect()) {
            $db->selectdb($dbname);
            $db->delete($table, array($s => $n));
            $db->close();
        }
        $this->db_viewtableentries($dbname, $table);
    }
    /**
     * drop all tables
     */
    public function db_drop_sys_tables()
    {
        $ldtables = &$this->getLoadTables();
        $adapter = igk_get_data_adapter($this);
        if (!($tables = $adapter->listTables())) {
            return;
        }
        igk_ilog("START: drop system database...");
        $time = igk_start_time(__METHOD__);
        $adapter->initForInitDb();
        if ($adapter instanceof IDataAdapter)
            $adapter->setForeignKeyCheck(0);
        foreach ($tables as $t) {
            $adapter->dropTable($t->table);
        }
        if ($adapter instanceof IDataAdapter)
            $adapter->setForeignKeyCheck(1);
        $adapter->flushForInitDb();
        igk_ilog("END: drop system database " . igk_execute_time(__METHOD__, $time));
        $ldtables = [];
    }
    /**
     * drop table associated to a controller
     * @param BaseController $ctrl
     * @param mixed $dbname
     */
    public function db_drop_tables(BaseController $ctrl, $dbname = null)
    {
        return DbUtils::DropControllerTables($ctrl, $dbname);
    }
    /**
     * auto generate doc.
     * @param mixed $dbname the default value is null
     */
    public function db_dropSelectedTable_ajx($dbname = null)
    {
        if (!$this->ConfigCtrl->IsConnected)
            return;
        $db = $dbname ? $dbname : igk_configs()->db_name;
        if (igk_qr_confirm()) {
            if ($db == null) {
                igk_wln("no db name selected");
                return;
            }
            $h = null;
            $adapter = igk_get_data_adapter($this, true);
            if (!$adapter)
                return;
            $query = $this->getParam("db:dropSelectedTable");
            $h = igk_getv($query, "tname");
            if ($h && $adapter->connect($db)) {
                if ($adapter->dropTable($h)) {
                    igk_notifyctrl()->addMsgr("msg.db.tabledelete_1", igk_count($h));
                } else {
                    igk_notifyctrl()->addErrorr("e.db.deletetableerror_1", igk_debuggerview()->getMessage());
                }
                $adapter->close();
            } else {
                igk_notifyctrl()->addError("Aucune table selectionner");
            }
            $this->setParam("frame:tname", null);
            $this->setParam("db:dropSelectedTable", null);
            igk_notifyctrl()->addMsgr("msg.databaseupdated");
            $c = igk_debuggerview()->getMessage();
            if (!empty($c))
                igk_notifyctrl()->addError($c);
            $this->View();
            igk_navtocurrent();
        } else {
            $tname = igk_getv($_REQUEST, "tname");
            if ($tname && (count($tname) > 0)) {
                $frame = igk_frame_add_confirm($this, "confirm_Clear_backup_file", $this->getUri("db_dropSelectedTable_ajx"));
                $frame->Form->Div->Content = __("q.deleteallselecteddbtable");
                $frame->Form->addInput("dbname", "hidden", $dbname);
                $this->setParam("db:dropSelectedTable", $_REQUEST);
                $frame->renderAJX();
            }
        }
    }
    /**
     * auto generate doc.
     * @param mixed $dbname
     * @param mixed $table
     * @param mixed $navigate the default value is false
     */
    public function db_droptable($dbname = null, $table = null, $navigate = false)
    {
        $n = igk_getr("n", $table);
        if (igk_qr_confirm()) {
            $mysql = igk_get_data_adapter($this, true);
            if (!$mysql)
                return;
            $dbname = igk_getr("from", $dbname);
            if ($mysql->connect($dbname)) {
                $r = $mysql->dropTable($n);
                $mysql->close();
                if (igk_is_ajx_demand()) {
                    if ($r) {
                        igk_ajx_toast('datatable : ' . $n, 'success');
                    } else {
                        igk_ajx_toast('failed : ' . $n, 'danger');
                    }
                }
            }
            if ($navigate) {
                $this->View();
                igk_navtocurrent("./#igkdb_tablelist");
                igk_exit();
            }
        } else {
            $frame = igk_frame_add_confirm($this, "confirm_drop_table", $this->getUri("db_droptable"));
            $frame->Form->Div->Content = __(IGK_MSG_DELETESINGLETABLE_QUESTION, $n);
            $frame->Form->addInput("n", "hidden", $n);
            return $frame;
        }
    }
    /**
     * auto generate doc.
     */
    public function db_droptable_ajx()
    {
        $frame = $this->db_droptable();
        if ($frame != null) {
            $frame->renderAJX();
        }
    }
    /**
     * auto generate doc.
     */
    public function db_edit_entry_ajx()
    {
        $n = igk_getr("n");
        $s = igk_getr("s");
        $dbname = $this->getParam("db:dbname");
        $table = $this->getParam("db:table");
        $this->db_edit_entry_frame($this, $dbname, $table, $n, $s, true);
    }
    /**
     * Returns Ignore List.
     * @param mixed $table
     */
    public function getIgnoreList($table)
    {
        static $ignoreList = null;
        if ($ignoreList === null) {
            $tb = igk_db_get_table_name(IGK_TB_USERS);
            $ignoreList = [
                $tb => ["clPwd", "clDate", "clLastLogin", "clPicture", "clId"]
            ];
        }
        return igk_getv($ignoreList, $table, ["clId"]);
    }
    /**
     * Returns Field Handler.
     * @param mixed $table
     */
    public function getFieldHandler($table)
    {
        $tb = igk_db_get_table_name(IGK_TB_USERS);
        $r = array_merge([$tb => function ($columninfo, $li, $value, $iparam) {
            $v = $columninfo->name;
            switch ($v) {
                case "clClassName":
                    $li->add("label")->Content = __("lb.{$v}");
                    $sl = $li->add("select");
                    $sl->setId($v);
                    $sl->setClass("igk-form-control");
                    $sl->add("option")->setAttributes(array("value" => "0"));
                    $h = 1;
                    $cllist = igk_sys_get_projects_controllers();
                    $tcllist = array();
                    foreach ($cllist as $b => $c) {
                        $n = get_class($c);
                        $o = $sl->add("option");
                        $o['value'] = $h;
                        $o->Content = $n;
                        $h++;
                        $tcllist[] = $n;
                        if ($n == $value) {
                            $o["selected"] = "true";
                        }
                    }
                    $iparam->setParam("update:cllist", array($v => $tcllist));
                    return 1;
                case "clParent_Id":
                    return 1;
            }
        }], igk_environment()->{"db.fieldhandler"} ?? []);
        return igk_getv($r, $table);
    }
    /**
     * auto generate doc.
     * @param mixed $ctrl
     * @param mixed $dbname
     * @param mixed $table
     * @param mixed $n
     * @param mixed $s
     * @param mixed $render the default value is true
     */
    public function db_edit_entry_frame($ctrl, $dbname, $table, $n, $s, $render = true)
    {
        $this->setParam("update:n", $n);
        $this->setParam("update:s", $s);
        $frm = igk_create_node("form");
        $frm["action"] = $this->getUri("db_update_entry");
        $frm["class"] = ["db-update-entry-form"];
        $frm->setStyle("min-width: 360px");
        $frm->addInput("cltable", "hidden", $table);
        $frm->addInput("cldb", "hidden", $dbname);
        $frm->addInput("cln", "hidden", $n);
        $frm->addInput("cls", "hidden", $s);
        igk_html_form_initfield($frm);
        if ($ctrl !== $this) {
            $frm->addInput("clexternal", "hidden", 1);
            $frm->addInput("ctrl", "hidden", $ctrl->getName());
        }
        $table = igk_db_get_table_name($table);
        $mysql = igk_get_data_adapter($ctrl, true);
        if (($mysql != null) && $mysql->connect($dbname)) {
            $e = $mysql->select($table, array($s => $n));
            $ignore_list = $this->getIgnoreList($table);
            $field_handler = $this->getFieldHandler($table);
            if ($e->RowCount == 1) {
                $ul = $frm->add("ul");
                $l = $e->getRowAtIndex(0);
                foreach ($e->Columns as $k) {
                    $li = $ul->li();
                    $v = $k->name;
                    if (in_array($v, $ignore_list))
                        continue;
                    if ($field_handler && $field_handler($k, $li, $l->$v, $this)) {
                        continue;
                    }
                    igk_html_build_form_array_entry($v, $k->typeName, $li, $l->$v);
                }
            }
            $mysql->close();
        }
        $frm->addHSep();
        $frm->addInput("btn_update", "submit", __("Update"));
        if ($render) {
            igk_ajx_panel_dialog(__("Edition") . " : " . $table, $frm);
        }
        return $frm;
    }
    /**
     * auto generate doc.
     */
    public function db_insert_db_entry()
    {
        $r = $this->getParam("db:r");
        $dbname = $this->getParam("db:dbname");
        $n = $this->getParam("db:table");
        $b = igk_get_robj();
        $db = igk_get_data_adapter($this, true);
        if ($db) {
            $db->connect();
            $db->selectdb($dbname);
            $t = igk_db_getdatatableinfokey($n);
            $db->insert($n, (array)$b, $t);
            $db->close();
        }
        $this->db_viewtableentries($dbname, $n);
        igk_exit();
    }
    /**
     * auto generate doc.
     */
    public function db_insert_db_entry_frame_ajx()
    {
        $frame = igk_html_frame($this, __FUNCTION__);
        $frame->clearChilds();
        $frame->Title = __("title.db.insertnewentry");
        $d = $frame->BoxContent;
        $frm = $d->addForm();
        $frm["action"] = $this->getUri("db_insert_db_entry");
        $ul = $frm->add("ul");
        $c = $this->getParam("db:columns");
        if ($c) {
            foreach ($c as $k) {
                $li = $ul->li();
                $pwd = $k->name == IGK_FD_PASSWORD;
                switch (strtolower($k->type)) {
                    case "blob":
                        $li->addSLabelTextarea($k->name, "lb." . $k->name, array("class" => "-cltextarea"));
                        break;
                    case "string":
                    case "text":
                    default:
                        $li->addSLabelInput($k->name, $pwd ? "password" : "text", $pwd ? "" : $k->def);
                        break;
                }
            }
        }
        $frm->addHSep();
        $frm->addBtn("btn_add", __("btn.add"));
        $frame->renderAJX();
    }
    /**
     * auto generate doc.
     */
    public function db_reload_sys_tables_ajx()
    {
        if (RequestHandler::IsHandling($this->getUri(__FUNCTION__)) && !igk_is_conf_connected()) {
            throw new NotAllowedRequestException();
        }
        if (igk_server()->method("POST") && igk_qr_confirm()) {
            $this->db_drop_sys_tables();
            $this->pinitSDb(false);
            if (igk_is_ajx_demand()) {
                $this->View();
                igk_ajx_panel_dialog_close();
                igk_ajx_replace_node($this->ConfigNode);
                igk_ajx_toast(__("Operation Complete"), "igk-success");
            } else {
                igk_navto_referer();
            }
        } else {
            $frm = igk_create_node("form");
            $frm["action"] = $this->getUri(__FUNCTION__);
            $frm["igk-ajx-form"] = 1;
            $frm->div()->p()->Content = __("q.reloadsystables");
            $frm->actionbar(HtmlUtils::ConfirmAction());
            $frm->confirm();
            igk_ajx_panel_dialog(__("Confirm"), $frm);
        }
    }
    /**
     * auto generate doc.
     */
    public function db_update_entry()
    {
        if (!$this->ConfigCtrl->getIsConnected())
            return;
        $dbname = igk_getr("cldb", $this->getParam("db:dbname"));
        $table = igk_db_get_table_name(igk_getr("cltable", $this->getParam("db:table")));
        $n = igk_getr("cln", $this->getParam("update:n"));
        $s = igk_getr("cls", $this->getParam("update:s"));
        $tclist = $this->getParam("update:cllist");
        $this->setParam("update:cllist", null);
        $adapter = igk_get_data_adapter($this, true);
        $ext = igk_getr('clexternal');
        if ($adapter) {
            $o = igk_get_robj();
            igk_array_filter((array)$o, array_fill_keys($v_list = ["cln", "cldb", "cls", "cltable", "clexternal"], null));
            foreach ($v_list as $m) {
                unset($o->$m);
            }
            if ($tclist) {
                foreach ($tclist as $k => $v) {
                    $ii = $o->$k - 1;
                    if ($ii >= 0)
                        $o->$k = igk_getv($v, $ii);
                }
            }
            $info = DbSchemas::GetTableColumnInfo($table);
            $adapter->connect($dbname);
            $adapter->update($table, $o, array($s => $n), $info);
            $adapter->close();
        }
        if (!$ext) {
            $this->db_viewtableentries($dbname, $table);
        } else {
            $ctrl = igk_getctrl(igk_getr("ctrl"));
            if ($ctrl != null) {
                igk_navto($ctrl->getUri('showConfig'));
            }
        }
    }
    /**
     * auto generate doc.
     * @param mixed $dbname
     * @param mixed $table
     * @param mixed $navigate
     * @param mixed $adapter the default value is null
     */
    public function db_viewtableentries($dbname = null, $table = null, $navigate = true, $adapter = null)
    {
        $tb = $table ? $table : igk_getr("n");
        $db = $dbname == null ? igk_getr("from") : $dbname;
        $mysql = $adapter == null ? igk_get_data_adapter($this, true) : $adapter;
        if (!$mysql)
            return;
        $mysql->connect($db);
        $r = $mysql->selectAll($tb);
        $frame = igk_html_frame($this, "db_view_entries", "./#igkdb_tablelist");
        $frame->Title = __("title.db_viewtableentries_1", $tb);
        $frame->clearChilds();
        $div = $frame->BoxContent->div();
        $div["class"] = "igk-db-tableentries";
        $title = $div->div();
        $div->addHSep();
        $title->setClass("title");
        $content = $div->div();
        $content["class"] = "datas";
        $content["style"] = "overflow:auto;";
        $title->Content = __("title.TableInfo", $db . "." . $tb);
        $table = $content->addTable();
        $table["class"] = "fitw";
        $table["style"] = "border:1px solid black";
        $tr = $table->addTr();
        $tr->add("th")->Content = IGK_HTML_SPACE;
        $pkey = null;
        $pkname = null;
        foreach ($r->Columns as $k) {
            $td = $tr->add("th");
            $td->Content = __($k->name);
            if (($pkey == null) && $k->primary_key == 1) {
                $pkey = $k->name;
            }
        }
        $tr->add("th")->Content = IGK_HTML_SPACE;
        $tr->add("th")->Content = IGK_HTML_SPACE;
        foreach ($r->Rows as $k) {
            $tr = $table->addTr();
            $tr->addTd()->Content = IGK_HTML_SPACE;
            foreach ($k as $e => $v) {
                $tr->addTd()->Content = ($e == IGK_FD_PASSWORD) ? IGK_HTML_SPACE : $v;
            }
            HtmlUtils::AddImgLnk($tr->addTd(), igk_js_post_frame($this->getUri("db_edit_entry_ajx&n=" . $k->$pkey . "&s=" . $pkey)), "edit_16x16");
            HtmlUtils::AddImgLnk($tr->addTd(), $this->getUri("db_drop_entry&n=" . $k->$pkey . "&s=" . $pkey), "drop_16x16");
        }
        $div->addHSep();
        $this->setParam("db:dbname", $db);
        $this->setParam("db:table", $tb);
        $this->setParam("db:r", $r);
        $this->setParam("db:columns", $r->Columns);
        $cdiv = $div->div();
        HtmlUtils::AddImgLnk($cdiv, igk_js_post_frame($this->getUri("db_insert_db_entry_frame_ajx")), "add_16x16");
        HtmlUtils::AddImgLnk($cdiv, $this->getUri("db_Clearall_db_entry"), "drop_16x16");
        HtmlUtils::AddBtnLnk($div, __("btn.close"), $frame->CloseUri)->setAttribute("onclick", "javascript: (function(q){ ns_igk.winui.framebox.close_currentframe(q); })(this); return false;");
        HtmlUtils::ToggleTableClassColor($table, "tr");
        $mysql->Close();
        if ($navigate) {
            igk_navtocurrent();
            igk_exit();
        }
        return $frame;
    }
    /**
     * auto generate doc.
     * @param mixed $dbname
     * @param mixed $table
     * @param mixed $adapter the default value is null
     */
    public function db_viewtableentries_ajx($dbname = null, $table = null, $adapter = null)
    {
        $frame = $this->db_viewtableentries($dbname, $table, false, $adapter);
        $frame->renderAJX();
        igk_exit();
    }
    /**
     * auto generate doc.
     */
    public function dbChanged()
    {
        $this->resetDataTableDefinition();
    }
    /**
     * auto generate doc.
     */
    public function demandToShowDataBase_ajx()
    {
        $c = igk_create_node("div");
        $c["class"] = "igk-dbview";
        $this->_showSelectedDbTables($c, "Database");
        $c->renderAJX();
        igk_exit();
    }
    /**
     * auto generate doc.
     */
    public function downloadbackupfile()
    {
        // basename: only files of the backup folder can be downloaded
        $v_file = basename((string)igk_getr("file"));
        $v_f = igk_io_applicationdir() . "/" . IGK_BACKUP_FOLDER . "/" . $v_file;
        // check the disk: igk_io_file_exists() relies on the FS cache, that ignores files created after it was built
        if (is_file($v_f)) {
            igk_download_file(basename($v_f), $v_f);
        } else {
            igk_notifyctrl()->addError("file not present");
        }
    }
    /**
     * auto generate doc.
     */
    public function dropBackup()
    {
        $v_file = igk_getr("file");
        if (igk_qr_confirm()) {
            $v_file = !empty($v_file) ? StringUtility::Uri($v_file) : die("file not valid");
            if (strpos($v_file, "/") !== false)
                die("not allowed not valid");
            $v_f =  igk_io_applicationdir() . "/" . IGK_BACKUP_FOLDER . "/" . $v_file;
            @unlink($v_f);
            $this->View();
            igk_navtocurrent();
        }
        $d = igk_create_node("div");
        $d->p()->Content = __(IGK_MSG_DELETEABACKUPFILE_QUESTION, $v_file);
        $form = $d->form();
        $form["action"] = $this->getUri(__FUNCTION__);
        $form->input("file", "hidden", $v_file);
        $form->input("confirm", "hidden", 1);
        $form->actionbar(function ($a) {
            $a->submit();
        });
        igk_ajx_panel_dialog("Drop", $d);
    }
    /**
     * auto generate doc.
     */
    public function dropsysdb()
    {
        if (igk_is_conf_connected()) {
            $ad = igk_get_data_adapter($this);
            if ($ad && $ad->connect()) {
                $ad->sendQuery("drop database if exists " . igk_configs()->db_name . " ");
                $ad->close();
            }
        }
    }
    /**
     * auto generate doc.
     * @param mixed $ctrl
     * @param mixed $exp
     */
    public function dropTablesRegex($ctrl, $exp)
    {
        \IGK\Helper\Database::DropTableFromRegex($ctrl, $exp);
    }
    /**
     * auto generate doc.
     */
    public function editdb()
    {
        $this->View();
    }
    /**
     * auto generate doc.
     */
    public function getAllTableNames()
    {
        $tables = [];
        $adName = $this->getDataAdapterName();
        if ($ctrl_s = igk_app()->getControllerManager()->getControllers()) {
            foreach ($ctrl_s as $c) {
                if (($c === $this) || ($c->getDataAdapterName() != $adName))
                    continue;
                if ($c->getUseDataSchema()) {
                    $r = $this->loadDataAndNewEntriesFromSchemas();
                    if ($r && ($tb = $r->Data)) {
                        $tables = array_merge($tables, array_keys($tb));
                    }
                } else {
                    if ($table = $c->getTableName()) {
                        $tables[] = $table;
                    }
                }
            }
        }
        return $tables;
    }
    /**
     * get the cache faile used to store table:controller definition
     */
    public function getCacheFile()
    {
        return igk_io_cachedir() . DIRECTORY_SEPARATOR . ".mysql.db.cache";
    }
    /**
     * auto generate doc.
     */
    public function getConfigPage()
    {
        return "mysqldatabase";
    }
    /**
     * return the controller that manage the table name
     * @param mixed $tablename
     */
    public function getDataTableCtrl($tablename)
    {
        $tab = &$this->getLoadTables();
        if (isset($tab[$tablename])) {
            return $tab[$tablename];
        }
        return null;
    }
    /**
     * 
     * @param mixed $tablename
     * @param mixed $global the default value is true
     */
    /**
     * auto generate doc.
     */
    public function getDbConstantFile()
    {
        return igk_sys_db_constant_cache();
    }
    /**
     * auto generate doc.
     * @return array tables list
     */
    public function &getLoadTables()
    {
        static $tables = null;
        if ($tables == null) {
            $tables = array();
        }
        return $tables;
    }
    /**
     * auto generate doc.
     */
    public function getName(): string
    {
        return IGK_MYSQL_DB_CTRL;
    }
    /**
     * auto generate doc.
     */
    public function getSearhTable()
    {
        return $this->getParam(self::SEARCH_DB);
    }
    /**
     * auto generate doc.
     */
    public function getSelectedDb()
    {
        return $this->getParam(self::SELECTED_DB) ?? igk_configs()->db_name;
    }
    /**
     * auto generate doc.
     */
    public function getTabInfo()
    {
        return $this->getParam(self::TABINFO_DB);
    }
    /**
     * auto generate doc.
     * @param mixed $ctrl
     * @param bool $include_dependency
     * @deprecated use DbSchema insteed
     * @return false|array
     */
    public function getTablesFor($ctrl, $include_dependency = false)
    {
        igk_die("deprecated " . __METHOD__ . " use schema instead");
        // return null;
        // if (is_string($ctrl)) {
        //     $h = igk_getctrl($ctrl);
        //     if ($h == null)
        //         return false;
        //     $ctrl = $h;
        // }
        // $t = array();
        // $tab = &$this->getLoadTables();
        // foreach ($tab as $k => $v) {
        //     if ($v == $ctrl) {
        //         $t[$k] = $k;
        //     }
        // }
        // if ($include_dependency) {
        //     $s = array_merge($t, array());
        //     while ($s && (igk_count($s) > 0)) {
        //         $d = array_pop($s);
        //         $tabinfo = $this->getDataTableDefinition($d, false);
        //         if (!$tabinfo)
        //             continue;
        //         $info = igk_array_object_refkey(igk_getv($tabinfo, "ColumnInfo"), IGK_FD_NAME);
        //         foreach ($info as $m => $n) {
        //             if (!isset($n->clLinkType) || isset($s[$n->clLinkType]) || isset($t[$n->clLinkType]))
        //                 continue;
        //             $s[$n->clLinkType] = $n->clLinkType;
        //             $t[$n->clLinkType] = $n->clLinkType;
        //         }
        //     }
        // }
        // return $t;
    }
    /**
     * auto generate doc.
     */
    public function getViewMyAdmin()
    {
        return $this->getParam(self::VIEWMYADMIN_DB);
    }
    /**
     * auto generate doc.
     */
    public function gotophpmyadmin()
    {
        if (igk_server_is_local() && $h = igk_configs()->phpmyadmin_uri) {
            igk_navto($h);
            igk_exit();
        }
        igk_exit();
    }
    /**
     * auto generate doc.
     * @param mixed $args
     */
    public function init_table($args)
    {
        $e = $args->args;
        $o = igk_getv($e, 0);
        $tbn = igk_getv($e, 1);
        $data = igk_getv($e, 2);
        $this->_addTable($tbn, $o);
    }
    /**
     * auto generate doc.
     * @param mixed $ctrlid the default value is null
     */
    function initCtrlDb($ctrlid = null)
    {
        $ctrl = igk_getctrl($ctrlid);
        if ($ctrl) {
            igk_set_env(IGK_ENV_DB_INIT_CTRL, $ctrl);
            $ctrl->initDb();
            igk_set_env(IGK_ENV_DB_INIT_CTRL, null);
        }
    }
    /**
     * auto generate doc.
     * @param mixed $view
     * @param mixed $nav the default value is true
     */
    public function initSDb($view = true, $nav = true)
    {
        // + | --------------------------------------------------------------------
        // + | init system database 
        // + |
        $ad = igk_get_data_adapter($this, true);
        if ($ad) {
            igk_set_env("sys://Db/NODBSELECT", 1);
            $ad->initForInitDb();
            if (!$ad->connect()) {
                igk_wln("/!\\ connection failed");
                igk_exit();
            }
            igk_set_timeout(0);
            $ad->beginTransaction();
            // + | init db environment
            igk_set_env("sys://Db/NODBSELECT", null);
            igk_set_env("sys://db_init", 1);
            igk_set_env("sys://db_init/error", 0);
            igk_set_env(IGK_ENV_DB_INIT_CTRL, null);
            $callable = array($this, "init_table");
            $db_name = igk_configs()->db_name;
            igk_reg_hook(IGK_NOTIFICATION_INITTABLE, $callable);
            if ($ad instanceof IDatabaseCreator) {
                $ad->createdb($db_name);
                $ad->selectdb($db_name);
            }
            $icomplete = [];
            if (function_exists($global_fc = "InitDb")) {
                call_user_func_array($global_fc, []);
            } else {
                $ad_n = $this->getDataAdapterName();
                $v_cctab = ConfigControllerRegistry::ResolvAndInitControllers();
                if (($index = array_search($this, $v_cctab)) > 0) {
                    unset($v_cctab[$index]);
                };
                $sysdb =  SysDbController::ctrl();
                if (($index = array_search($sysdb, $v_cctab)) > 0) {
                    unset($v_cctab[$index]);
                    array_unshift($v_cctab, $sysdb);
                }
                foreach ($v_cctab as $k) {
                    if (($k == $this) || ($k->getDataAdapterName() != $ad_n))
                        continue;
                    igk_set_env(IGK_ENV_DB_INIT_CTRL, $k);
                    $k->initDb();
                    if (method_exists($k, "initDataComplete")) {
                        $icomplete[] = $k;
                    }
                }
            }
            igk_notifyctrl()->addMsgr("msg.db.initialized");
            igk_notification_unreg_event(IGK_NOTIFICATION_INITTABLE, $callable);
            $ad->flushForInitDb();
            if (igk_get_env("sys://db_init/error") > 0) {
                $ad->rollback();
            } else {
                $ad->commit();
                igk_hook(IGKEvents::HOOK_DB_INIT_ENTRIES, array($this));
                igk_hook(IGKEvents::HOOK_DB_INIT_COMPLETE, ["controller" => $this]);
            }
            igk_set_env("sys://db_init", null);
            igk_set_env("sys://db_init/error", null);
            $ad->close();
            if ($view) {
                $this->View();
            }
        } else {
            igk_notifyctrl()->addError(__("E.DbNotConnected"));
            igk_ilog("/!\\ Connect FAILED");
        }
        if ($nav) {
            igk_navtocurrent();
        }
    }
    /**
     * reset entire database init db.clean all databases. with clean request args
     * @param mixed $nav
     * @param mixed $clean
     */
    function pinitSDb($nav = true, $clean = null)
    {
        if (!igk_is_conf_connected()) {
            igk_set_header(403);
            igk_navtocurrent();
        }

        if (igk_environment()->isOPS()) {
            if (!igk_qr_confirm()) {
                igk_ajx_toast(__('need to "confirm" before reset mysql database'));
                igk_exit();
            }
        }

        return self::_StartpinitSDb($this, $nav, $clean);
    }
    /**
     * auto generate doc.
     * @param mixed $ctrl
     * @param bool $nav
     * @param mixed $clean
     * @return void
     */
    public static function _StartpinitSDb($ctrl, $nav = true, $clean = null)
    {
        require_once IGK_LIB_DIR . "/igk_html_utils.php";
        $success = 1;
        $is_ajx = igk_is_ajx_demand();
        $not = $ctrl->notifyctrl();
        set_time_limit(0);
        igk_set_env(__FUNCTION__, 1);
        igk_notification_reset(IGKEvents::HOOK_DB_INIT_ENTRIES);
        IO::RmDir(IGK_APP_DIR . "/Caches/db");
        DBCaches::Reset();
        igk_module_inject_all();
        $db = $ctrl->getDataAdapter();
        $clean = $clean ?? igk_getr('clean') ?? false;
        if ($db->connect()) {
            $command = new ResetDbCommand;
            if ($command->globalResetDatabase(true, false, $clean)) {
                if ($m = IGKModuleListMigration::CreateModulesMigration()) {
                    igk_ilog('migrate .... ');
                    BalafonApplication::BindCommandController($m, null);
                    $cl = get_class($m);
                    if ($m->getCanInitDb()) {
                        Logger::info("init-db: " . $cl);
                        $m::initDb($force);
                        Logger::success("complete: " . $cl);
                    } else {
                        Logger::warn("can't initdb of " . $cl);
                    }
                }
                $not->success(__("MYSQL Db init complete"));
            } else {
                $not->danger(__("something bad append"));
                $success = 0;
            }
            $db->close();
        }
        igk_wl(json_encode(['error' => "debug", "script" => "alert"]));
        igk_exit();

        if ($nav && !$is_ajx) {
            igk_close_session();
            igk_ob_clean();
            igk_navtocurrent();
        }
        if ($is_ajx) {
            $msg = $not->getMessages();
            $msg = igk_html_tag("ul", implode("", array_map(function ($a) {
                return igk_html_tag('li', $a);
            }, $msg)));
            if (!empty($msg)) {
                igk_ajx_toast($msg, $success ? 'igk-success' : 'igk_danger');
            }
            $not->clear();
            igk_close_session();
            igk_exit();
        }
    }
    /**
     * auto generate doc.
     * @param mixed $tablename
     * @param mixed $inf
     */
    private function regInfo($tablename, $inf)
    {
        if (self::$sm_tabinfo === null)
            self::$sm_tabinfo = array();
        self::$sm_tabinfo[$tablename] = $inf;
    }
    /**
     * auto generate doc.
     */
    protected function registerHook()
    {
        igk_reg_hook(IGK_HOOK_DB_CHANGED, function ($e) {
            $this->dbChanged($e);
        });
        igk_reg_hook(IGK_NOTIFICATION_INITTABLE, function ($e) {
            $this->_addTable($e->args[1], $e->args[0]);
        });
    }
    /**
     * auto generate doc.
     * @param mixed $ctrl
     * @param mixed $tbname
     * @param mixed $inf
     */
    private function _regTableDefinition($ctrl, $tbname, $inf)
    {
        $tab = &$this->getLoadTables();
        $tab[$tbname] = $ctrl;
    }
    /**
     * auto generate doc.
     */
    public function resetDataTableDefinition()
    {
        return;
        igk_die(__METHOD__);
        /**
         * @var array $tab
         */
    }
    /**
     * auto generate doc.
     */
    public function searchtable()
    {
        $q = igk_getr("q");
        $this->setParam('db:searchtable', $q);
        $this->View();
    }
    /**
     * auto generate doc.
     */
    public function selectdb()
    {
        $n = igk_getr("n");
        $this->setSelectedDb($n);
        $this->View();
        if ($this->__canEditDb($n)) {
            $cnf = igk_configs();
            $cnf->db_name = $n;
            igk_save_config();
        }
        igk_navtocurrent();
    }
    /**
     * auto generate doc.
     * @param mixed $v
     */
    private function setSelectedDb($v)
    {
        $this->setParam(self::SELECTED_DB, $v);
    }
    /**
     * auto generate doc.
     */
    public function updatedb()
    {
        $server = igk_getr("dbServer");
        $user = igk_getr("dbUser");
        $pwd = igk_getr("dbPasswd");
        $dbname = igk_getr("dbName");
        $dbPort = igk_getr("dbPort");
        $cnf = igk_configs();
        $cnf->db_pwd = $pwd;
        $cnf->db_server = $server;
        $cnf->db_user = $user;
        $cnf->db_name = $dbname;
        $cnf->db_port = $dbPort;
        igk_save_config();
        igk_notifyctrl()->addSuccessr("msg.databaseinfoupdated");
        try {
            if ($db = igk_get_data_adapter($this)) {
                if (method_exists($this, 'reset'))
                    $db->{'reset'}();
            }
        } catch (\Exception $ex) {
            igk_ilog(__("failed to reset and connect to db: " . $ex->getMessage()));
        }
        igk_resetr();
        $this->View();
        igk_navtocurrent();
    }
    /**
     * auto generate doc.
     */
    public function View(): BaseController
    {
        if (igk_is_ajx_demand()) {
            $p = igk_getr("v", null);
            if (!empty($p)) {
                $t = igk_create_node("div");
                $f = "_view_conf_{$p}";
                if (method_exists($this, $f)) {
                    $this->setParam("tabview", $p);
                    call_user_func_array(array($this, $f), array($t));
                    $t->obdata(function () use ($p) {
                        igk_ajx_replace_uri(igk_io_baseuri() . igk_io_request_uri_path() . "?p=" . $p);
                    });
                    igk_do_response($t);
                } else {
                    igk_set_header(RequestResponseCode::NotFound);
                    igk_wln_e(__("no function to found!", $p));
                }
            }
            return $this;
        }
        $c = $this->getTargetNode();
        if (!$this->getIsVisible()) {
            $c->remove();
        } else {
            $this->ConfigNode->add($c);
            $c = $c->clearChilds()->addPanelBox();
            igk_html_title($c, __("Configure MySQL Database"));
            $c->addNotifyHost();
            $h = $c->addRow();
            $div = $h->div();
            $pan = $div->addPanelBox()->setClass('flex gap-10 flex-row');
            $pan->div()->Content = sprintf(__("DataBase : %s"), "MySQL");
            $is_mysql_ad = defined('IGK_MSQL_DB_ADAPTER');
            $pan->div()->Content = sprintf(__("Available : %s"), igk_parsebool($is_mysql_ad));
            $pan->div()->Content = "MySQL : " . ($is_mysql_ad ? igk_parsebool($is_mysql_ad) : 0);
            $pan->div()->Content = "MySQLi : " . (defined('IGK_MSQLI_DB_ADAPTERFUNC') ? igk_parsebool(constant('IGK_MSQLI_DB_ADAPTERFUNC')) : 0);
            $cview = $this->getParam("tabview");
            $tab = $div->addComponent($this, HtmlComponents::AJXTabControl, "db:tab-control", 1);
            $tab->addTabPage(__("General"), $this->getUri("view&v=general"), empty($cview) || $cview == 'general');
            $tab->addTabPage(__("Datas"), $this->getUri("view&v=datas"), $cview == 'datas');
            $tab->addTabPage(__("Backup"), $this->getUri("view&v=backup"), $cview == 'backup');
            $tab->addTabPage(__("Tools"), $this->getUri("view&v=tools"), $cview == 'tools');
            $tab->addTabPage(__("Query"), $this->getUri("view&v=query"), $cview == 'query');
        }
        return $this;
    }
    /**
     * auto generate doc.
     */
    public function viewtable()
    {
        $selected = igk_getr("v") ?? 1;
        $n = igk_create_node("div");
        $this->_showSelectedDbTables($n, null, $selected);
        $n->renderAJX();
        igk_exit();
    }
    /**
     * Initializes Complete.
     * @param null|mixed $context
     */
    protected function initComplete($context = null)
    {
        parent::initComplete($context);
        igk_reg_hook(IGK_NOTIFICATION_APP_DOWNLOADED, function ($e) {
            $appName = $e->args["name"];
            IGKLog::WriteDbLog(
                "download app - " . $appName,
                "APP_DOWNLOAD",
                true
            );
            if ($s = Apps::select_row(array("clName" => $appName))) {
                $t =  Number::FromBase($s->clDownloadTime, 36);
                $t++;
                $s->clDownloadTime = Number::ToBase($t, 36);
                $s->clLast = null;
                $s->update();
            } else {
                Apps::create(array(
                    "clName" => $appName,
                    "clDownloadTime" => 1
                ));
            }
        });
        $g = ControllerAndArticlesController::ctrl();
        igk_reg_hook($g::hookName(ControllerAndArticlesController::hookControllerConfigOptionName), function (
            $e
        ) {
            extract($e->args);
            if ($ctrl->getCanInitDb()) {
                $this->setParam('ctrl', get_class($ctrl));
                $cl = '-clbutton no-border';
                $group = $target->actiongroup();
                $group->setClass('db');
                $group->input('', 'button', __('initdb'))
                    ->on('click', igk_js_post_frame($this->getUri("db-initdb-controller")));
                if (($ctrl->getDataAdapterName() == IGK_MYSQL_DATAADAPTER)) {
                    $group = $target->actiongroup();
                    $group->setClass('db mysql');
                    $group->input('', 'button', __('mysql - migrate'))->setClass($cl)
                        ->on('click', igk_js_post_frame($this->getUri("db-migrate-controller")));
                    $group->input('', 'button', __('mysql - resetdb'))->setClass($cl)
                        ->on('click', igk_js_post_frame($this->getUri("db-resetdb-controller")));
                    $group->input('', 'button', __('mysql - backup'))->setClass($cl)
                        ->on('click', igk_js_post_frame($this->getUri("db-backup-controller")));
                    $group->input('', 'button', __('mysql - dropdb'))->setClass($cl)
                        ->on('click', igk_js_post_frame($this->getUri("db-dropdb-controller")));
                }
            } else
                $this->setParam('ctrl', null);
        });
    }
    /**
     * auto generate doc.
     * @param mixed $method
     * @return mixed
     */
    private function _db_check_command($method)
    {
        if (!igk_is_conf_connected()) {
            throw new NotAllowedRequestException();
        }
        $ctrl = igk_getctrl($this->getParam('ctrl'));
        $ctrl->register_autoload();
        return $ctrl;
    }
    /**
     * Db migrate controller.
     */
    public function db_migrate_controller()
    {
        $ctrl = $this->_db_check_command(__FUNCTION__);
        /**
         * clear caches 
         */
        // DBCaches::Clear();
        DBCaches::ClearControllerCache($ctrl);

        NotifyHelper::Notify(
            __FUNCTION__,
            $ctrl::migrate(),
            'update migration',
            'migration failed'
        );
    }
    /**
     * Db resetdb controller.
     */
    public function db_resetdb_controller()
    {
        $ctrl = $this->_db_check_command(__FUNCTION__);
        NotifyHelper::Notify(
            __FUNCTION__,
            $this->_resetdb($ctrl),
            'reset db success',
            'reset db failed'
        );
    }
    /**
     * Db initdb controller.
     */
    public function db_initdb_controller()
    {
        $ctrl = $this->_db_check_command(__FUNCTION__);
        NotifyHelper::Notify(
            __FUNCTION__,
            $this->_initdb_engine($ctrl),
            'initdb engine',
            'failed to drop tables'
        );
    }
    /**
     * auto generate doc.
     * @param mixed $ctrl
     * @return mixed
     */
    private function _initdb_engine($ctrl)
    {
        igk_ilog('initdb_engine');
        $ctrl->initDb(true);
        igk_ilog('check data? ' . Database::InitData($ctrl));
        return 1;
    }
    /**
     * Db dropdb controller.
     */
    public function db_dropdb_controller()
    {
        $ctrl = $this->_db_check_command(__FUNCTION__);
        NotifyHelper::Notify(
            __FUNCTION__,
            $this->_dropdb($ctrl),
            'drop controller db complete',
            'failed to drop tables'
        );
    }
    /**
     * Db backup controller.
     */
    public function db_backup_controller()
    {
        $ctrl = $this->_db_check_command(__FUNCTION__);
        NotifyHelper::Notify(
            __FUNCTION__,
            $this->_backup($ctrl),
            'backup db complete',
            'failed to backup'
        );
    }
    /**
     * reset single db logic
     * @param BaseController $controller 
     * @return bool 
     * @throws IGKException 
     */
    private function _resetdb(BaseController $controller): bool
    {
        return DbUtils::ResetControllerDb($controller);
    }
    /**
     * auto generate doc.
     * @param BaseController $controller
     * @return bool
     */
    private function _dropdb(BaseController $controller): bool
    {
        return $this->db_drop_tables($controller);
    }
    /**
     * auto generate doc.
     * @param BaseController $controller
     * @return bool
     */
    private function _backup(BaseController $controller): bool
    {
        return (bool)$this->db_backup_tables($controller, "backup");
    }
}
