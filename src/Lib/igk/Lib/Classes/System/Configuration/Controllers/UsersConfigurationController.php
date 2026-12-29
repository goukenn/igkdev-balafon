<?php
// @author: C.A.D. BONDJE DOUE
// @filename: UsersConfigurationController.php
// @date: 20220803 13:48:57
// @desc: 
namespace  IGK\System\Configuration\Controllers;
use IGK\Controllers\BaseController;
use IGK\Helper\ActionHelper;
use IGK\Helper\StringUtility;
use IGK\Helper\SysUtils;
use IGK\System\Models\IModelDefinitionInfo;
use IGK\Models\Authorizations;
use IGK\Models\Groupauthorizations;
use IGK\Models\Groups;
use IGK\Models\Usergroups;
use IGK\Models\Users;
use IGK\System\Database\QueryBuilder;
use IGK\System\Security\PasswordSignIn;
use IGK\System\Exceptions\ArgumentTypeNotValidException;
use IGK\System\Exceptions\CrefNotValidException;
use IGK\System\Html\Dom\IGKHtmlMailDoc;
use IGK\System\Html\HtmlUtils;
use IGK\System\Http\Cookies;
use IGK\System\Http\Request;
use IGK\System\WinUI\Views;
use IGKAppType;
use IGKDbModelUtility;
use IGKEvents;
use IGKException;
use IGKHtmlDoc;
use IGKSysUtil;
use IGKValidator;
use ReflectionException;
use function igk_resources_gets as __;

/**
 * class used to register global user in system
 */
class UsersConfigurationController extends ConfigControllerBase
{
    /**
    * Constant: view action.
    * @var mixed
    */
    const view_action = self::class . "::ViewAction";
    /**
    * Constant: notify key.
    * @var mixed
    */
    const NOTIFY_KEY = 'sys://uc/auf';
    /**
    * auto generate doc.
    * @param mixed $a
    */    
    public static function ViewAction($a)
    {
        $ctrl = self::ctrl();
        $a->searchbox($ctrl->getUri("search"));
    }
    /**
    * Searches.
    */
    public function search()
    {
        $this->setParam("search", igk_getr("search"));
        $this->View();
    }
    /**
    * auto generate doc.
    */
    public function begin_pwd_reset()
    {
        $doc = new IGKHtmlDoc("reset_pwd");
        $domain = igk_configs()->website_domain;
        $doc->Title = __("title.welcome_1", $domain);
        $mbox = $doc->body->getBodyBox()->setClass("igk-register");
        $mbox->addIGKHeaderBar()->Title = __("title.beginpwdreset");
        $p = $mbox->div()->container()->div();
        $p["style"] = "max-width:380px; margin:auto;";
        $p->div()->setClass("igk-title-5")->Content = __("title.findyouraccount_1", $domain);
        $frm = $p->addForm();
        $frm["action"] = $this->getUri("check_email");
        $div = $frm->div();
        $div->addLabel("clEmail")->Content = "lb.youremail";
        $div->addInput("clEmail", "text")->setClass("igk-form-control")->setAttribute("placeholder", "tip.yourmail");
        $div->div()->addInput("btn_search", "submit", "btn.search")->setClass("igk-btn");
        $p->div();
        $p->div()->Content = igk_configs()->copyright;
        $doc->renderAJX();
        igk_exit();
    }
    /**
     * General connection method
     * @param mixed $log display login
     * @param mixed $pwd clear pwd
     */
    public function connect(?string $log = null, ?string $pwd = null)
    {
        $u = igk_app()->session->User;
        if ($u !== null)
            return false;
        $rm_me = null;
        if ($log == null) {
            if (!igk_server()->ispost()) {
                return false;
            }
            $log = igk_getr("clLogin");
            $pwd = igk_getr("clPwd");
            $rm_me = igk_getr("remember_me");
            unset($_REQUEST["clPwd"]);
            if (empty($log) || empty($pwd)) {
                return false;
            }
        } else {
            $rm_me = 1;
        }
        igk_environment()->set("connect_error", null);
        $condition = self::GetCheckCondition($log, $pwd); 
        if ($r = Users::select_row($condition)){
            if ($r->clStatus == 1) {
                if ($this->_refusePasswordAlone($r)) {
                    return false;
                }
                igk_app()->session->lastLogin = $r->clLastLogin;
                Users::update(
                    ["clLastLogin" =>
                    QueryBuilder::Expression("CURRENT_TIMESTAMP")],
                    $r->clId
                );
                $t = igk_sys_create_user($r->to_array());
                $this->setGlobalUser($t);
                if ($rm_me) {
                    igk_user_store_tokenid($t);
                }
                return true;
            } else {
                igk_environment()->set("connect_error", "user not active");
                $this->app->Session->ErrorString = "[connectfailed] : status of the requested user is not activated";
            }
            return false;
        }
        $e = Users::query_all([], [
            "Columns" => ["clLogin", "clPwd"]
        ]);
        if ($e) {
            if (!preg_match("/@(.)+$/i", $log)) {
                $log = $log . "@" . igk_configs()->website_domain;
            }
            $tab = self::GetCheckCondition($log, $pwd); 
            $t = $e->searchEqual($tab);
            if ($t && is_object($t)) {
                if ($t->clStatus == 1) {
                    // + | the listed columns do not hold the key of the code: read the account
                    if ($this->_refusePasswordAlone(Users::select_row(["clLogin" => $log]))) {
                        return false;
                    }
                    $t = igk_sys_create_user($t);
                    $this->setGlobalUser($t);
                    $u = igk_app()->session->User;
                    if ($rm_me) {
                        igk_user_store_tokenid($t);
                    }
                    return true;
                } else {
                    $this->app->Session->ErrorString = "[connectfailed] : status of the requested user is not activated";
                    return false;
                }
            }
        } else {
            igk_notifyctrl("login")->addWarningr("warn.connection.db.failed");
        }
        return false;
    }
    /**
     * the password is right: refuse it when the account also needs its authenticator code
     * @param mixed $user
     * @return bool true when refused
     */
    private function _refusePasswordAlone($user): bool
    {
        if (!PasswordSignIn::NeedsCode($user)) {
            return false;
        }
        igk_environment()->set("connect_error", PasswordSignIn::CODE_REQUIRED);
        $this->app->Session->ErrorString = "[connectfailed] : " . PasswordSignIn::CODE_REQUIRED;
        return true;
    }
    /**
    * auto generate doc.
    * @param string $login
    * @param string $pwd
    * @return array
    */
    public static function GetCheckCondition(string $login, string $pwd){
        $condition = [];
        if (!IGKValidator::IsEmail($login)) {
            $condition[] = (object)[
                "operand" => "OR",
                "conditions" => [
                    ["clLogin" => $login],
                    ["clLogin" => $login . "@" . igk_configs()->website_domain]
                ]
            ];
        } else {
            $condition['clLogin'] = $login;
        }
        $crypt_pwd = igk_encrypt($pwd);
        $condition["clPwd"] = $crypt_pwd;
        return $condition;
    }
    /**
     * check login 
     * @param string $login 
     * @param string $pwd 
     * @return Users|false 
     */
    public function checkLogin(string $login, string $pwd){
        $condition = self::GetCheckCondition($login, $pwd);
        if ($r = Users::select_row($condition)){
            return $r;
        }
        return false;
    }
    /**
    * auto generate doc.
    */
    public function connectpage()
    {
        $u = igk_app()->session->User;
        if ($u != null) {
            igk_navto(igk_io_baseuri());
        }
        $doc = igk_get_document("system/connectionpage");
        $ctrl = igk_get_current_base_ctrl();
        $pa = $ctrl::handleView("connect");
        if ($pa)
            return;
        $doc->Title = __("title.welcome_1", igk_configs()->website_title);
        $mbox = $doc->body->getBodyBox()->setClass("igk-connect");
        $mbox->clearChilds();
        $mbox->addIGKHeaderBar()->Title = __("title.connect");
        $d = $mbox->addConnectForm();
        $d->GoodUri = $this->getAppUri("");
        $d->BadUri = $this->getAppUri("");
        $doc->renderAJX();
        igk_exit();
    }
    /**
     * setting config page name
     */
    public function getConfigPage()
    {
        return "users";
    }
    /**
    * auto generate doc.
    */
    public function getDataTableInfo(): ?IModelDefinitionInfo
    {
        return null;
    }
    /**
    * auto generate doc.
    */
    public function getDataTableName(): ?string
    {
        return igk_db_get_table_name(IGK_TB_USERS);
    }
    /**
    * auto generate doc.
    */
    public function getDb()
    {
        static $db;
        if ($db === null) {
            if (method_exists($this, "_createDbUtility")) {
                $db = $this->_createDbUtility();
            }
            if (!$db) {
                $db = new IGKDbModelUtility($this);
            }
        }
        return $db;
    }
    /**
    * auto generate doc.
    */
    public function getName(): string
    {
        return IGK_USER_CTRL;
    }
    /**
    * auto generate doc.
    * @param mixed $u the default value is null
    */
    public function getRootUser($u = null)
    {
        if ($u == null)
            $u = $this->app->Session->User;
        if ($u == null)
            return null;
        $s = new IGKDbModelUtility($this);
        if ($s->connect()) {
            while ($u->clParent_Id) {
                $r = $s->selectFirstRow($this->getDataTableName(), array("clId" => $u->clParent_Id));
                if (!$r) {
                    $u = null;
                    break;
                }
                $u = $r;
            }
            $s->close();
        }
        return $u;
    }
    /**
    * auto generate doc.
    * @param mixed $u the default value is null
    */
    public function getSubUsers($u = null)
    {
        if ($u == null)
            $u = $this->app->Session->User;
        if ($u == null)
            return null;
        $s = new IGKDbModelUtility($this);
        if ($s->connect()) {
            $r = $s->select($this->getDataTableName(), array("clParent_Id" => $u->clId));
            if ($r->RowCount == 0)
                return array();
            return $r->Rows;
        }
        return null;
    }
    /**
    * Initializes Complete.
    * @param null|mixed $context
    */
    protected function initComplete($context = null)
    {
        parent::initComplete();
        if ( ($v_type = igk_environment()->context()) != IGKAppType::balafon){
            return;
            igk_reg_hook(IGKEvents::HOOK_DB_TABLECREATED, function ($e) {
                if (($e->args["1"] == Users::table())) {
                    $this->setEnvParam('table_created_callback', $fc =  function(){
                        $this->initDataEntry();
                        $fc = $this->getEnvParam('table_created_callback');
                        igk_unreg_hook(IGKEvents::HOOK_DB_INIT_COMPLETE, $fc);
                        igk_unreg_hook(IGKEvents::HOOK_DB_POST_GROUP, $fc);
                        $this->setEnvParam('table_created_callback', null);
                    });
                    igk_reg_hook(IGKEvents::HOOK_DB_INIT_COMPLETE, $fc);
                    igk_reg_hook(IGKEvents::HOOK_DB_POST_GROUP, $fc); 
                }
            });
        }
    }
    /**
     * Initialize default users
     */
    protected function initDataEntry()
    {       
        if (igk_environment()->isDev()) {
            Users::InitSystemUsers(); 
        }
    }
    /**
    * auto generate doc.
    * @param mixed $func
    */
    protected function IsFunctionExposed($func)
    {
        return true;
    }
    /**
     * logout the current user
     */
    public function logout()
    {
        $u = igk_app()->session->User;
        if ($u != null) {
            if (isset($u->clTokenStored))
                igk_user_set_info("TOKENID", null);
            igk_app()->session->setUser(null, $this);
        }
        if (igk_app()->getApplication()->lib("session")) {
            igk_app()->getApplication()->getLibrary()->session->destroy();
        }
        $n = igk_get_cookie_name(igk_sys_domain_name() . "/".Cookies::USER_ID );         
        setcookie($n, "", time() - (3600), igk_get_cookie_path());
        unset($_COOKIE[$n]);
        igk_clear_cookie(Cookies::USER_ID);
        return true;
    }
    /**
    * auto generate doc.
    */
    public function logout_lnk()
    {
        $this->logout();
        igk_navto(igk_io_baseuri());
    }
    /**
     * List user group
     * @param mixed $id the default value is null
     */
    public function lstgrp($id = null)
    {
        $id = $id ?? igk_getr("id");
        if ($id && ($user = Users::cacheRow($id))) {
            $n = igk_create_node("div")->addPanelBox();
            $frm = $n->addAJXForm();
            $frm->setStyle("min-width: 320px");
            $group = igk_db_user_groups($id);
            if (igk_count($group) > 0) {
                $frm->addObData(function () use ($group, $id) {
                    $dv = igk_create_node("div")->setClass("group-list");
                    $table = $dv
                        ->tablehost()->table()->header(
                            "",
                            __("name"),
                            __("controller"),
                            __("path"),
                            "",
                            ""
                        );
                    foreach ($group as $v) {
                        $gid = $v->clId;
                        $tr = $table->tr();
                        $tr->td()->nbsp();
                        $tr->td()->Content = $v->clName;
                        $tr->td()->Content = $v->clController;
                        $tr->td()->Content = StringUtility::AuthorizationPath($v->clName, $v->clController);
                        $tr->td()->a($this->getUri("rm_grp_from_group&id={$id}&gid=" . $gid))
                            ->google_icon(
                                $v->clStatus == 2? 'enable' : "delete");
                        $tr->td()->nbsp();
                    }
                    $dv->renderAJX();
                });
                igk_ajx_panel_dialog(__("User's group") . " - " . $user->fullname(), $n);
            } else {
                igk_ajx_toast("no group", "igk-danger");
            }
        }
    }
    /**
     * dialog box: edit the authorizations of a user.
     * a user gets authorizations from its groups only: the dialog edits the groups and shows what they grant.
     * GET  : render the form in a panel dialog.
     * POST : apply the differences between the opening state (initial) and the checked groups.
     */
    public function user_auths_ajx()
    {
        // + | every function of this controller is exposed: the configuration session must be checked here
        if (!igk_is_conf_connected()) {
            http_response_code(403);
            igk_exit();
        }
        $id = intval(igk_getr("id"));
        $user = $id ? Users::select_row([IGK_FD_ID => $id]) : null;
        if (!$user) {
            igk_ajx_toast(__("User not found"), "igk-danger");
            igk_exit();
        }
        if (igk_server()->method("POST")) {
            if (!igk_valid_cref()) {
                igk_ajx_toast(__("Invalid request"), "igk-danger");
            } else if ($this->_updateUserGroups($user, self::_IdList(igk_getr("initial")), self::_IdList(igk_getr("groups")))) {
                igk_ajx_toast(__("Authorizations updated"), "igk-success");
                igk_ajx_panel_dialog_close();
            } else {
                igk_ajx_toast(__("Authorizations not updated"), "igk-danger");
            }
            igk_exit();
        }
        igk_ajx_panel_dialog(__("User's authorizations"), $this->_userAuthsForm($user));
        igk_exit();
    }
    /**
     * positive integers of a request value.
     * @param mixed $v array or comma separated list
     * @return int[]
     */
    private static function _IdList($v): array
    {
        $v = is_array($v) ? array_filter($v, 'is_scalar') : explode(",", (string)$v);
        return array_values(array_unique(array_filter(array_map("intval", $v), function ($i) {
            return $i > 0;
        })));
    }
    /**
     * apply the group changes, all or nothing.
     * groups changed elsewhere since the dialog was opened are left as they are.
     * @param Users $user
     * @param int[] $initial groups of the user when the dialog was opened
     * @param int[] $selected checked groups
     * @return bool
     */
    private function _updateUserGroups($user, array $initial, array $selected): bool
    {
        $add = array_diff($selected, $initial);
        $remove = array_diff($initial, $selected);
        foreach ($add as $gid) {
            if (!Groups::select_row([IGK_FD_ID => $gid])) {
                return false;
            }
        }
        if (!$add && !$remove) {
            return true;
        }
        Usergroups::beginTransaction();
        try {
            foreach (["add" => $add, "remove" => $remove] as $op => $ids) {
                foreach ($ids as $gid) {
                    $cond = [IGK_FD_USER_ID => $user->clId, IGK_FD_GROUP_ID => $gid];
                    $exists = (bool)Usergroups::select_row($cond);
                    if ($exists == ($op == "add")) {
                        continue;
                    }
                    if (!($op == "add" ? Usergroups::insertIfNotExists($cond) : Usergroups::delete($cond))) {
                        throw new IGKException(sprintf("failed to %s group %s", $op, $gid));
                    }
                }
            }
            Usergroups::commit();
            return true;
        } catch (\Exception $ex) {
            Usergroups::rollback();
            igk_ilog($ex->getMessage(), __METHOD__);
        }
        return false;
    }
    /**
     * form of the user's authorizations dialog
     * @param Users $user
     * @return mixed node
     */
    private function _userAuthsForm($user)
    {
        $members = [];
        foreach (Usergroups::select_all([IGK_FD_USER_ID => $user->clId]) ?: [] as $r) {
            $members[$r->clGroup_Id] = 1;
        }
        // + | authorizations of all the groups in one query
        $auths = [];
        $rows = Groupauthorizations::prepare()
            ->join([
                Authorizations::table() => [
                    Authorizations::column("clId") . "=" . Groupauthorizations::column("clAuth_Id")
                ]
            ])
            ->columns([
                Groupauthorizations::column("clGroup_Id") => "gid",
                Groupauthorizations::column("clGrant") => "allowed",
                Authorizations::column("clName") => "name",
            ])
            ->orderBy([Authorizations::column("clName") . "|Asc"])
            ->execute();
        if ($rows) foreach ($rows->to_array() as $r) {
            $auths[igk_getv($r, "gid")][] = [igk_getv($r, "name"), igk_getv($r, "allowed") == 1];
        }
        $sections = [];
        foreach (Groups::select_all(null, ["OrderBy" => ["clController|Asc", "clName|Asc"]]) ?: [] as $g) {
            $sections[$g->clController ?: ""][] = $g;
        }
        $e = function ($s) {
            return htmlspecialchars((string)$s, ENT_QUOTES);
        };
        $fid = "user-auths-" . $user->clId;
        $frm = igk_create_node("form");
        $frm["id"] = $fid;
        $frm["action"] = $this->getUri("user_auths_ajx");
        $frm["igk-ajx-form"] = 1;
        // + | keep the choices when the update fails
        $frm["igk-ajx-form-no-autoreset"] = 1;
        $frm->setClass("igk-user-auths");
        $frm->div()->setClass("ua-user")->Content = $e(UserSearchHelper::Display($user));
        $frm->p()->setClass("ua-help")->Content = __("A user gets authorizations from its groups. Turn on the groups of this user.");
        $frm->add("input")->setAttributes([
            "type" => "text",
            "role" => "searchbox",
            "class" => "igk-form-control ua-filter",
            "autocomplete" => "off",
            "placeholder" => __("Filter by group, controller or authorization"),
            "aria-label" => __("Filter by group, controller or authorization"),
        ]);
        $list = $frm->div()->setClass("ua-groups");
        if (!$sections) {
            $list->p()->Content = __("No group");
        }
        foreach ($sections as $controller => $groups) {
            $sec = $list->div()->setClass("ua-section");
            $sec->div()->setClass("ua-controller")->Content = $controller === "" ? __("System") : $e($controller);
            foreach ($groups as $g) {
                $item = $sec->div()->setClass("ua-group");
                $label = $item->add("label");
                $input = $label->add("input")->setAttributes([
                    "type" => "checkbox",
                    "role" => "switch",
                    "name" => "groups[]",
                    "value" => $g->clId,
                ]);
                if (isset($members[$g->clId])) {
                    $input->setAttribute("checked", "checked");
                }
                $label->span()->setClass("ua-name")->Content = $e($g->clName);
                if (!($items = igk_getv($auths, $g->clId))) {
                    $item->div()->setClass("ua-none")->Content = __("no authorization");
                    continue;
                }
                $details = $item->add("details");
                $details->add("summary")->Content = __("{0} authorization(s)", count($items));
                $ul = $details->ul();
                foreach ($items as list($name, $allowed)) {
                    $li = $ul->li();
                    $li["data-grant"] = $allowed ? "1" : "0";
                    $li->span()->setClass("ua-auth")->Content = $e($name);
                    if (!$allowed) {
                        $li->span()->setClass("ua-denied")->Content = __("denied");
                    }
                }
            }
        }
        $res = $frm->add("details")->setClass("ua-result");
        $sum = $res->add("summary");
        $sum->span()->Content = __("Resulting authorizations");
        $sum->span()->setClass("ua-count")->setAttribute("aria-live", "polite")->Content = "";
        $res->ul();
        $frm->fields([
            "id" => ["type" => "hidden", "value" => $user->clId],
            "initial" => ["type" => "hidden", "value" => implode(",", array_keys($members))],
        ]);
        $frm->cref();
        $frm->actionbar(function ($a) {
            $a->submit("btn.save", __("Save"));
        });
        $frm->add("balafonjs")->Content = self::_UserAuthsScript($fid);
        return $frm;
    }
    /**
     * script of the user's authorizations dialog: filter and live summary.
     * same rule as Users::auths(): one group that grants is enough.
     * @param string $formId
     * @return string
     */
    private static function _UserAuthsScript(string $formId): string
    {
        $js_fid = json_encode($formId);
        $js_none = json_encode(__("no authorization"));
        return <<<JS
(function(){
    const all = document.querySelectorAll('form[id=' + JSON.stringify({$js_fid}) + ']'), frm = all[all.length - 1];
    if (!frm) return;
    const filter = frm.querySelector('.ua-filter'), out = frm.querySelector('.ua-result ul'), count = frm.querySelector('.ua-count');
    function text(tag, cl, v){ const n = document.createElement(tag); if (cl) n.className = cl; n.textContent = v; return n; }
    function update(){
        const m = new Map();
        frm.querySelectorAll('.ua-group').forEach(function(g){
            if (!g.querySelector('input[role="switch"]').checked) return;
            const gn = g.querySelector('.ua-name').textContent;
            g.querySelectorAll('li[data-grant="1"] .ua-auth').forEach(function(a){
                const k = a.textContent;
                if (!m.has(k)) m.set(k, []);
                m.get(k).push(gn);
            });
        });
        count.textContent = '(' + m.size + ')';
        out.textContent = '';
        if (!m.size) out.appendChild(text('li', 'ua-none', {$js_none}));
        Array.from(m.keys()).sort().forEach(function(k){
            const li = document.createElement('li');
            li.appendChild(text('span', 'ua-auth', k));
            li.appendChild(text('span', 'ua-from', m.get(k).join(', ')));
            out.appendChild(li);
        });
    }
    function apply(){
        const v = filter.value.trim().toLowerCase();
        frm.querySelectorAll('.ua-section').forEach(function(s){
            const ok = s.querySelector('.ua-controller').textContent.toLowerCase().includes(v);
            let n = 0;
            s.querySelectorAll('.ua-group').forEach(function(g){
                const show = ok || Array.from(g.querySelectorAll('.ua-name, .ua-auth')).some(function(i){
                    return i.textContent.toLowerCase().includes(v);
                });
                g.hidden = !show;
                if (show) n++;
            });
            s.hidden = !n;
        });
    }
    frm.addEventListener('change', update);
    filter.addEventListener('input', apply);
    filter.addEventListener('keydown', function(e){ if (e.key == 'Enter') e.preventDefault(); });
    update();
})();
JS;
    }
    /**
     * remove user from group
     * @param mixed $userid 
     * @param mixed $groupid 
     * @return void 
     * @throws IGKException 
     */
    function rm_grp_from_group($userid = null, $groupid = null)
    {
        $userid = $userid ?? igk_getr("id");
        $groupid = $groupid ?? igk_getr("gid");
        $r = Usergroups::delete([
            "clGroup_Id" => $groupid,
            "clUser_Id" => $userid
        ]);
        $msg = "";
        $type = "success";
        if (!$r) {
            $type = "danger";
            $msg = __("failed to remove user from group");
        }
        if (igk_is_ajx_demand()) {
            igk_ajx_toast($msg, $type);
            igk_exit();
        }
        igk_notifyctrl("base")->setResponse(["msg" => $msg, "type" => $type]);
        igk_navto_referer();
    }
    /**
    * auto generate doc.
    * @param mixed $login
    * @param mixed $pwd
    * @param mixed $firstname
    * @param mixed $lastname
    * @param mixed $parentclass
    * @param mixed $level the default value is 1
    */
    public function register($login, $pwd, $firstname, $lastname, $parentclass = null, $level = 1)
    {
        $row = Users::createEmptyRow();        
        $row->clLogin = $login;
        $row->clPwd = IGKSysUtil::Encrypt($pwd);
        $row->clFirstName = $firstname;
        $row->clLastName = $lastname;
        $row->clLevel = $level;
        $row->clStatus = 1;
        $row->clClassName = $parentclass;
        $row->clParent_Id = null; 
        $result = Users::insert($row);       
        return $result;
    }
    /**
    * Registers Or Connect.
    * @param mixed $_edata
    */
    public function registerOrConnect($_edata)
    {
        if (igk_is_uri_demand($this->getUri(__FUNCTION__)))
            igk_die("uri request not allowed");
        if (!($user = igk_get_user_bylogin($_edata->email))) {
            $user = $this->register(
                $_edata->email,
                igk_create_guid(),
                igk_getv($_edata, "given_name"),
                igk_getv($_edata, "family_name")
            );
            $user = igk_get_user_bylogin($_edata->email);
            $user->clDisplay = igk_getv($_edata, "name");
            $user->clLocale = igk_getv($_edata, "locale");
            $user->clPicture = igk_getv($_edata, "picture");
            if (($ad = igk_get_data_adapter($this->getDataAdapterName())) && $ad->connect()) {
                $ad->update($this->getDataTableName(), $user);
                $ad->close();
            }
        }
        return $user;
    }
    /**
    * auto generate doc.
    */
    protected function registerHook()
    {
        igk_reg_hook(IGKEvents::HOOK_DB_DATA_ENTRY, function ($hook) {
            $tb = igk_db_get_table_name($this->getDataTableName(), $this);
            if ($hook->args[1] == $tb) {
                $this->initDataEntry($hook->args[0], $tb);
            }
        });
    }
    /**
     * store sessgin global user info
     * @param mixed $u
     */
    public function setGlobalUser($u){
        igk_app()->session->setUser($u, $this);
    }
    /**
    * auto generate doc.
    * @param mixed $u
    */
    public function setUser($u)
    { 
        if (is_object($u)){ 
            $tu = ["clId" => $u->clId, "clLogin" => $u->clLogin];
            $k = Users::select_row($tu);
            if ($k) {
                $this->setGlobalUser($u);
                return 1;
            }
        }
        return 0;
    }
    /**
    * auto generate doc.
    */
    public function signup()
    {
        $doc = igk_get_document("system/signup");
        $doc->Title = __("title.welcome_1", igk_configs()->website_title);
        $mbox = $doc->body->getBodyBox()->setClass("igk-register");
        $mbox->clearChilds();
        $mbox->addIGKHeaderBar()->Title = __("title.registration");
        $d = $mbox->div()->container()->addRow();
        $regfrm = $d->addCol()->setClass("igk-col-4-4")->addRegistrationForm();
        $regfrm->Action = $this->getUri("uc_auf");
        $regfrm->GoodUri = "";
        $regfrm->BadUri = "";
        $regfrm->initView();
        $d = $mbox->div();
        $d->div()->Content = igk_configs()->copyright;
        $doc->renderAJX();
        igk_exit();
    }
    /**
     * toggle lock activate
     */
    public function u_block()
    {
        if (!igk_sys_authorize('sys://auth/blockuser')) {
            igk_exit();
        }
        $u = $this->getUser(igk_getr("id"));
        if ($u) {
            if ($u->clStatus == 1) {
                $u->clStatus = 2;
            } else
                $u->clStatus = 1;
                if (method_exists($u, $fc='save')){
                    call_user_func_array([$u, $fc], []);
                }
            igk_notifyctrl(self::NOTIFY_KEY)->addSuccessr("msg.user.inforupdated");
            $this->View();
        }
        igk_wl($this->ConfigNode->getinnerHtml());
        igk_exit();
    }
    /**
    * auto generate doc.
    */
    public function u_edit()
    {
        if (!igk_sys_authorize('sys://auth/edituser')) {
            igk_exit();
        }
        $id = igk_getr("id");
        igk_getctrl(IGK_MYSQL_DB_CTRL)->db_edit_entry_frame($this, igk_configs()->db_name, $this->getDataTableName(), $id, IGK_FD_ID, true);
        SysUtils::exitOnAJX();
    }
    /**
     * add user frame - - 
     */
    public function uc_auf()
    {
        $data = Request::getInstance()->getJsonData();
        $model_data = array_keys((array)\IGK\Models\Users::createEmptyRow());
        $model_data[] = 'clRePwd';
        if ($data) {
            $o = igk_get_robj(implode('|', $model_data), 0, (array)$data);
        } else {
            $o = igk_get_robj(implode('|', $model_data));
        }
        $not = igk_notifyctrl(self::NOTIFY_KEY);
        if (igk_qr_confirm()) {           
            if (IGKValidator::IsStringNullOrEmpty($o->clLogin)) {
                $not->addErrorr("e.loginIsNullOrEmpty");
                return;
            }
            if (!igk_user_pwd_required($o->clPwd, $o->clRePwd)) {
                $not->addErrorr("e.passwordnotmatchrequirement");
                return;
            }
            $o->clLogin = strtolower($o->clLogin);
            unset($o->clRePwd);
            unset($o->clAcceptCondition);
            $i = 0;
            $error = 0;
            if (Users::Get('clLogin', $o->clLogin)) {
                $not->danger(__('user already register'));
            } else {
                try {
                    $i = Users::Register($o, null);
                } catch (\Exception $ex) {
                    $error = $ex->getMessage();
                    igk_ilog('--- failed to register user ----');
                    igk_ilog($ex->getMessage());
                }
            }
            if ($i) {
                $not->addSuccessr("msg.useradded");                                           
            } else {
                $not->addErrorr("e.registrationnotpossible");
                igk_wl("erreur : ",$error );
                igk_exit();
            }
            $nonav = !igk_getr("noNavigation");
            igk_resetr();
            $this->View();
            if (igk_is_ajx_demand()){
                igk_navto($this->getUri('showConfig'));
            }
            if ($nonav)
                igk_navtocurrent();
            return;
        } else {
            $frm = igk_create_node("form");
            $frm["action"] = $this->getUri(__FUNCTION__);
            $frm["autocomplete"] = "off";
            $frm->cref()->ajx();  
            $ul = $frm->add("ul");
            $frm->fields([
                "clFirstName" => array("require" => 0),
                "clLastName" => array("require" => 1),
                "clLogin" => array("require" => 1, "attribs" => array("autocomplete" => "nope")),
                "clPwd" => array(
                    "require" => 1,
                    "type" => "password",
                    "attribs" => array("autocomplete" => "off")
                ),
                "clRePwd" => array(
                    "require" => 1,
                    "type" => "password",
                    "attribs" => array("autocomplete" => "off")
                ),
                "clLevel" => array("require" => 1, "attribs" => array("value" => "0"))
            ], $ul);
            $frm->addInput("confirm", "hidden", 1);
            $frm->addInput("conf", "hidden", 1);
            $frm->addHSep();
            $frm->addInput("btn.add", "submit", __("add"));
            $frm->script()->Content = file_get_contents(IGK_LIB_DIR . "/Inc/js/register_user.js");
            igk_ajx_panel_dialog(__("Add user"), $frm);
        }
        igk_exit();
    }
    /**
    * auto generate doc.
    * @param mixed $frm
    */
    private function uc_options($frm)
    {
        $g = $frm->addActionBar();
        HtmlUtils::AddImgLnk($g, igk_js_post_frame($this->getUri("uc_auf")), "add_16x16")->setClass("igk-btn");
    }
    /**
    * auto generate doc.
    */
    public function us_activate()
    {
        /**
         * @var mixed $e
         */
        $rp = igk_getquery_args(base64_decode(igk_getr("q")));
        $email = igk_getv($rp, "u");
        $gooduri = igk_getv($rp, "redirect");
        $date = igk_getv($rp, "d");
        if (is_object($e = $this->getDbEntries())) {
            $t = $e->searchEqual(array("clLogin" => $email));
        }
        if ($t && is_object($t)) {
            $o = 0;
            if ($t->clStatus != 1) {
                $t->clStatus = 1;
                unset($t->clPwd);
                $o = igk_db_update($this, $this->getDataTableName(), $t);
            }
            if ($o && $gooduri) {
                igk_navto($gooduri);
                igk_exit();
            }
            $f = igk_io_basedir() . "/pages/signup_confirmation.php";
            if (igk_io_file_exists($f)) {
                $f = igk_uri(igk_io_baseuri() . "/" . igk_io_basepath($f));
                igk_hook("user/activate_login", $this);
                igk_navto($f);
            }
        }
        igk_navtocurrent();
    }
    /**
    * auto generate doc.
    */
    public function us_lockuser()
    {
        /**
         * @var object $e
         */
        $email = igk_getr("email");
        $e = $this->getDbEntries();
        $t = $e->searchEqual(array("clLogin" => $email));
        if ($t && is_object($t)) {
            $t->clStatus = 2;
            igk_db_update($this, $this->getDataTableName(), $t);
            igk_navtocurrent("userlocked");
        } else {
            igk_navtocurrent();
        }
    }
    /**
    * auto generate doc.
    */
    public function us_resetpwd()
    {
        /**
         * @var mixed $e
         */
        $npwd = igk_getr("clNewPwd");
        $e = $this->getDbEntries();
        $t = $e->searchEqual(array("clPwd" => igk_getr("clLogin")));
        if ($t && is_object($t)) {
            $t->clStatus = 1;
            $this->update($t);
            igk_navtocurrent("pwdchanged");
        } else {
            igk_navtocurrent();
        }
    }
    /**
    * auto generate doc.
    */
    public function View(): BaseController
    {
        $t = $this->getTargetNode();
        if (!$this->getIsVisible()) {
            igk_html_rm($t);
            return $this;
        }
        $cnf = $this->getConfigNode();
        $cnf->add($t);
        $search = $this->getParam("search");
        $condition = null;
        if ($search) {
            $condition = [(object) [
                "operand" => "OR",
                "conditions" => [
                    "@@clFirstName" => "%" . $search . "%",
                    "@@clLogin" => "%" . $search . "%",
                    "@@clLastName" => "%" . $search . "%"
                ]
            ]];
        }
        $t->clearChilds();
        $t = $t->addPanelBox();
        igk_html_add_title($t, __("System's Users"));
        $t->addPanelBox()->div()->setClass("article-host")->article($this, "users");
        $t->nav()->setClass("actions")->host(self::view_action);
        $frm = $t->addForm();
        $frm->addNotifyHost(self::NOTIFY_KEY); 
        $table = $frm->div()->setClass("igk-table-host overflow-x-a")->addTable();
        $table["class"] = "igk-table igk-table-striped igk-users-list";
        $this->uc_options($frm);
        Views::ModelViewHandleLimit($frm, $table, Users::class, function ($table, $v) {
            static $header;
            if (!$header) {
                $header = true;
                $tr = $table->addTr();
                $tr->add("th")->addSpace();
                $tr->add("th")->Content = __("lb.clFirstName");
                $tr->add("th")->Content = __("lb.clLastName");
                $tr->add("th")->setClass("fitw")->Content = __("lb.clLogin");
                $tr->add("th")->Content = __("lb.clLevel");
                $tr->add("th")->Content = __("lb.clStatus");
                $tr->add("th")->Content = __("lb.clDate");
                $tr->add("th")->Content = __("lb.clClassName");
                $tr->add("th")->addSpace();
                $tr->add("th")->addSpace();
                $tr->add("th")->addSpace();
                $tr->add("th")->addSpace();
                $tr->add("th")->addSpace();
            }
            $grpuri = $this->getUri("lstgrp&id=");
            $edit_uri = $this->getUri('u_edit&id=' . $v->clId);
            $lock_uri = $this->getUri('u_block&id=' . $v->clId);
            $tr = $table->addTr();
            $tr->addTd()->addInput(null, "checkbox", $v->clId)
                ->setAttribute('id', null)
                ->setAttribute('name', 'r[]');
            $tr->addTd()->addAJXA($edit_uri)->Content = $v->clFirstName;
            $tr->addTd()->addAJXA($edit_uri)->Content = $v->clLastName;
            $tr->addTd()->Content = $v->clLogin;
            $tr->addTd()->Content = $v->clLevel;
            $tr->addTd()->Content = $v->clStatus;
            $tr->addTd()->Content = $v->clDate;
            $tr->addTd()->Content = $v->clClassName;
            HtmlUtils::AddImgLnk($tr->addTd(), igk_js_post_frame($edit_uri), "edit_16x16");
            $tr->addTd()->addAJXA($grpuri . $v->clId)->setClass("igk-svg-btn svg-32")->Content = igk_svg_use("people");
            $tr->addTd()->addAJXA($this->getUri("user_auths_ajx&id=" . $v->clId))->setClass("igk-svg-btn svg-32")
                ->setAttribute("title", __("Edit the authorizations"))
                ->setAttribute("aria-label", __("Edit the authorizations"))
                ->Content = igk_svg_use("list");
            $tr->addTd()->addAJXA($this->getUri("changePassword&id=" . $v->clId))->setClass("igk-svg-btn svg-32")
                ->setAttribute("title", __("change password"))
                ->Content =
                igk_svg_use("cog-outline");
            HtmlUtils::AddImgLnk($tr->addTd(), igk_js_post_frame($lock_uri, '^.igk-cnf-content'), 
                $v->clStatus == 2 ? 'active_16x16': "drop_16x16" );
        }, $condition, null);
        return $this;
    }
    /**
    * Change user password.
    * @param mixed $userid
    * @param mixed $password
    * @param mixed $repassword
    * @param mixed & $msg
    */
    public function changeUserPassword($userid, $password, $repassword, &$msg = [])
    {
        if (igk_is_uri_demand($this->getUri(__FUNCTION__))) {
            igk_ilog("call on uri demand");
            return 0;
        }
        $msg = 'password not changed';
        $type = 'danger';
        if ($user = Users::Get(IGK_FD_ID, $userid)) {
            if (ActionHelper::ChangePassword($user, $password, $repassword)) {
                $msg = 'password changed';
                $type = 'success';
            }
        }
        SysUtils::Notify(__($msg), $type);
        return $user;
    }
    /**
     * change user password
     * @param int|null $id 
     * @return void 
     * @throws IGKException 
     * @throws ArgumentTypeNotValidException 
     * @throws ReflectionException 
     * @throws CrefNotValidException 
     */
    public function changePassword(?int $id = null)
    {
        if (!igk_is_conf_connected()) {
            igk_get_header_status(403);
        }
        $tb = $this->getDataTableName();
        $id = $id ? $id : igk_getr("id");
        if (!$id) {
            igk_die("id not set", 403);
        }
        $rid = Users::Get('clId', $id);
        if (!$rid) {
            igk_die("user not found", 403);
        }
        if (igk_server()->method("POST")) {
            if (!igk_valid_cref(1)) {
                igk_die("not a valid cref", 500);
            }
            $r = (object)igk_getr_k(["pwd", "rpwd"]);
            if (ActionHelper::ChangePassword($rid, $r->pwd, $r->rpwd)) {
                SysUtils::Notify(__('password changed'), 'igk-success');
            }else{
                SysUtils::Notify(__('password not changed'), 'igk-danger');
            }
            igk_ajx_panel_dialog_close();
            SysUtils::exitOnAJX();
        }
        $form = igk_create_node("form");
        $form["action"] = $this->getUri(__FUNCTION__);
        $form["igk-ajx-form"] = 1;
        $form->setStyle("min-width: 360px;");
        igk_html_form_initfield($form);
        $form->div()->setStyle("margin-bottom:2.1em")->Content = igk_user_fullname($rid);
        $form->span()->fields([
            "pwd" => ["type" => "password", "label_text" => __("Password"), 'placeholder' => __('password')],
            "rpwd" => ["type" => "password", "label_text" => __("Re-Password"), 'placeholder' => __('confirm password')],
            "id" => ["type" => "hidden", "value" => $id],
        ]);
        $form->addActions([
            "btn.ok" => ["value" => __("Modify"), "type" => "submit", "attribs" => ["class" => "igk-btn igk-default"]]
        ]);
        igk_ajx_panel_dialog(__("Change user's Password"), $form);
        SysUtils::exitOnAJX();
    }
}