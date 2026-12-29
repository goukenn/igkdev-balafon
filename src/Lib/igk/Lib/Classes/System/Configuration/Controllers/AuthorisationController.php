<?php
// @author: C.A.D. BONDJE DOUE
// @filename: AuthorisationController.php
// @date: 20220803 13:48:57
// @desc: 
namespace IGK\System\Configuration\Controllers;
use IGK\Controllers\BaseController;
use IGK\Helper\Authorization;
use IGK\Helper\NotifyHelper;
use IGK\Helper\SysUtils;
use IGK\Models\Authorizations;
use IGK\Models\Groupauthorizations;
use IGK\Models\Groups;
use IGK\Models\Usergroups;
use IGK\Models\Users;
use IGK\Resources\R;
use IGK\System\Html\Dom\HtmlComponents;
use IGK\System\Html\Forms\FormHelper;
use IGK\System\Html\Forms\FormUtils;
use IGK\System\Html\HtmlUtils;
use IGK\System\WinUI\Menus\MenuItem;
use IGK\System\WinUI\Views;
use IGKSysUtil;
use function igk_resources_gets as __;

/**
* Authorisation controller.
* @package IGK\System\Configuration\Controllers
*/
class AuthorisationController extends ConfigControllerBase{
    /**
    * Returns Name.
    * @return string
    */
    public function getName(): string{
        return  IGK_AUTH_CTRL;
    }
    /**
    * Returns Is Available.
    */
    public function getIsAvailable(){
        return true;
    }
    /**
    * Returns Is Visible.
    * @return bool
    */
    public function getIsVisible():bool
    {
        return true;
    }
    /**
    * Returns Is Config Page Available.
    */
    public function getIsConfigPageAvailable()
    {
        return true;
    }
     /**
    * Represent getConfigCategory function
    */
    public function getConfigCategory(){
        return "administration";
    }
    /**
    * Represent getConfigPage function
    */
    public function getConfigPage(){
        return "auth";
    }
    /**
    * Initializes Config Menu.
    */
    public function initConfigMenu()
    { 
        return array(
            new MenuItem("auth",
            "menu-1",
            $this->getUri("showConfig"),
            80,
            "",
            "administration")
        );
    }
    /**
    * Represent _auth_options function
    * @param  $frm
    */
    private function _auth_options($frm){
        $frm->span()->ajxa($this->getUri("auth_add_authorisation_ajx"))->Content = igk_svg_use("add");
    }
    /**
    * Represent _isAuth function
    * @param  $q
    * @param  $t
    */
    private function _isAuth($q, $t){
        foreach($q->Rows as $k=>$v){
            if($v->clGroup_Id == $t)
                return $t;
        }
        return false;
    }
    /**
    * Represent auth function
    */
    public function auth(){ 
        $r = igk_create_notagnode();
        $r->balafonJS()->Content = "igk.winui.ajx.lnk.host = igk.dom.body().qselect('.igk-tabcontrol .igk-tabcontent').first();";
        $d = $r->div(); 
        $frm= $d->div()->setClass("auth-page")->form();
        $frm->notifyhost("auth");
        $this->_auth_options($frm);
        $table=$frm->div()->setClass("overflow-x-a")->table();
        $table["class"]="igk-table igk-table-striped igk-table-hover";
        $tr=$table->addTr();
        $tr->th()->addSpace();
        // + | sortable name column (server side, kept in the controller params)
        $sorted = $this->getParam("auth:sort") == "name";
        $dir = ($sorted && $this->getParam("auth:dir") == "desc") ? "desc" : "asc";
        $th = $tr->th()->setClass("fitw");
        $th->setAttribute("aria-sort", $sorted ? ($dir == "desc" ? "descending" : "ascending") : "none");
        $a = $th->ajxa($this->getUri("auth_level_ajx&by=name"))
            ->setClass("auth-sort".($sorted ? " active ".$dir : ""))
            ->setAttribute("title", __("Sort by {0}", __("Name")));
        $a->span()->Content = R::ngets("lb.clName");
        $a->span()->setClass("arrow")->setAttribute("aria-hidden", "true")->Content =
            $sorted ? ($dir == "desc" ? "&#9660;" : "&#9650;") : "&#8661;";
        $tr->th()->setClass("fitw")->Content= __("Controller");
        $tr->th()->addSpace();        
        $v_options = $sorted ? ["OrderBy"=>["clName|".($dir == "desc" ? "Desc" : "Asc")]] : null;
        $limit = Views::ModelViewLimit($table, Authorizations::class, function($table, $v){           
            $tr=$table->addTr();
            $tr->td()->addInput("clAuths[]", "checkbox");
            $tr->td()->Content=$v->clName;
            $tr->td()->Content=$v->clController;
            HtmlUtils::AddImgLnk($tr->td(), igk_js_post_frame($this->getUri("auth_delete_authorisation_ajx&clId=".$v->clId)), "drop_16x16");
        }, null, $v_options);      
        if ($limit){
            $d->add($limit->list(1, $this->getUri("auth_level_ajx")));
        }  
        return $r;
    }
    /**
    * Auth level 
    */
    public function auth_level_ajx(){
        if (igk_getr("by") == "name"){
            // + | toggle the sort direction on the name column
            $asc = !($this->getParam("auth:sort") == "name" && $this->getParam("auth:dir") != "desc");
            $this->setParam("auth:sort", "name");
            $this->setParam("auth:dir", $asc ? "asc" : "desc");
        }
        $this->auth()->renderAJX();
        igk_exit();
    }
    /**
    * Represent auth_add_authorisation_ajx function
    */
    public function auth_add_authorisation_ajx(){
        if(igk_qr_confirm()){
            $o=igk_get_robj();
            NotifyHelper::Notify(
                "auth",
                Authorizations::insert($o),
                __("Auth added"),
                __("Auth not added")
            ); 
            $this->View();
            return igk_ajx_replace_node($this->getTargetNode());
        }
        $d = igk_create_node("div");
        $frm=$d->addForm();
        $frm["action"]=$this->getUri(__FUNCTION__);
        $frm["igk-ajx-form"] = 1;
        $m=$frm->div();
        $m["class"]="igk-form-group";
        $m->addSLabelInput(IGK_FD_NAME);
        $frm->hsep();
        $frm->confirm();
        $frm->submit("submit");
        igk_ajx_panel_dialog(__("add auth"), $d);
    }
    /**
    * Represent auth_add_group_ajx function
    */
    public function auth_add_group_ajx(){
        $id=igk_getr("clId");
        $row=igk_db_table_select_row(IGK_TB_AUTHORISATIONS, $id);
        if($row == null){
            igk_navtocurrent();
            igk_exit();
        }
        if(igk_qr_confirm()){
            igk_frame_close(__FUNCTION__);
            $gp=igk_getr("clGroups");
            igk_db_delete($this, $this->getDataTableName(), array(IGK_FD_AUTH_ID=>$id));
            if($gp){
                foreach($gp as $k=>$v){
                    igk_db_insert($this, $this->getDataTableName(), array(IGK_FD_AUTH_ID=>$id, IGK_FD_GROUP_ID=>$v));
                }
                igk_db_reload_index($this, $this->getDataTableName());
            }
            $this->View();
            igk_navtocurrent();
        }
        else{
            $frame=igk_html_frame($this, __FUNCTION__);
            $frame->Title=R::ngets("title.add_group_1", $row->clName);
            $frame->BoxContent->ClearChilds();
            $d=$frame->BoxContent->div();
            $frm=$d->addForm();
            $frm["action"]=$this->getUri(__FUNCTION__);
            $d=$frm->div();
            $d["class"]="igk-form-group";
            $table=$d->addTable();
            $table ["class"]="igk-table-striped";
            $table->setHeader(IGK_STR_EMPTY, R::ngets("lb.clGgroupName"), IGK_STR_EMPTY);
            $r=igk_db_table_select_where(IGK_TB_GROUPS);
            foreach($r->Rows as $k=>$v){
                $tr=$table->addRow();
                $tr->addTd()->addInput("clGroups[]", "checkbox", $v->clId);
                $tr->addTd()->Content=$v->clName;
            }
            $frm->addHSep();
            $frm->addInput("confirm", "hidden", "1");
            $frm->addInput("clId", "hidden", $id);
            $frm->addInput("btn.confirm", "submit");
            $frame->RenderAJX();
        }
    }
    /**
    * check user auth 
    */
    public function auth_check_auth(){
        $uid = intval(igk_getr("clUser"));
        $aid = intval(igk_getr("clAuth"));
        $user = $uid ? Users::select_row([IGK_FD_ID=>$uid]) : null;
        $auth = $aid ? Authorizations::select_row([IGK_FD_ID=>$aid]) : null;
        $n = igk_create_node("div");
        $n["id"] = "checkauth-result";
        $n["aria-live"] = "polite";
        if (!igk_server()->method("POST") || !igk_valid_cref()){
            $n->div()->setClass("checkauth-box igk-danger")->Content = __("Invalid request");
        } else if (!$user || !$auth){
            $n->div()->setClass("checkauth-box igk-danger")->Content = __("Select a user and an authorization");
        } else {
            $ok = $user->auth($auth->clName);
            // groups of the user that grant (clGrant=1) or deny (clGrant=0) this authorization
            $user_groups = [];
            if ($rows = Usergroups::select_all([IGK_FD_USER_ID=>$user->clId])){
                foreach ($rows as $r){
                    $user_groups[$r->clGroup_Id] = 1;
                }
            }
            $granted = $denied = [];
            if ($user_groups && ($rows = Groupauthorizations::select_all(["clAuth_Id"=>$auth->clId]))){
                foreach ($rows as $r){
                    if (isset($user_groups[$r->clGroup_Id]) && ($g = Groups::select_row([IGK_FD_ID=>$r->clGroup_Id]))){
                        $label = empty($g->clController) ? $g->clName : sprintf("%s (%s)", $g->clName, $g->clController);
                        if ($r->clGrant){
                            $granted[] = $label;
                        } else {
                            $denied[] = $label;
                        }
                    }
                }
            }
            $box = $n->div()->setClass("checkauth-box ".($ok ? "granted" : "refused"));
            $box->div()->setClass("checkauth-status")->Content = $ok ? "&#10004; ".__("Authorized") : "&#10008; ".__("Not authorized");
            $dl = $box->dl();
            $dl->dt()->Content = __("User");
            $dl->dd()->Content = UserSearchHelper::Display($user);
            $dl->dt()->Content = __("Authorization");
            $dl->dd()->Content = (empty($auth->clController) || preg_match('#[/@]#', $auth->clName)) ? $auth->clName : sprintf("%s (%s)", $auth->clName, $auth->clController);
            $dl->dt()->Content = __("Granted by");
            $dl->dd()->Content = $granted ? implode(", ", $granted) : __("no group of the user");
            if ($denied){
                $dl->dt()->Content = __("Denied by");
                $dl->dd()->Content = implode(", ", $denied);
            }
            $dl->dt()->Content = __("User's groups");
            $dl->dd()->Content = count($user_groups);
        }
        if (igk_is_ajx_demand()){
            igk_ajx_replace_node($n, "#checkauth-result");
            igk_exit();
        }
        igk_navto($this->getUri("showConfig"));
    }
    /**
    * Represent auth_delete_authorisation_ajx function
    */
    public function auth_delete_authorisation_ajx(){
        $id=igk_getr("clId");
        $row=igk_db_table_select_row(IGK_TB_AUTHORISATIONS, $id);
        if(igk_qr_confirm() && $row){
            igk_db_delete($this, IGK_TB_AUTHORISATIONS, array("clId"=>$id));
            $this->View();
            igk_navtocurrent();
        }
        else{
            $frame=igk_frame_add_confirm($this, __FUNCTION__, $this->getUri(__FUNCTION__));
            $frame->Form->addInput("clId", "hidden", $id);
            $frame->Form->Div->Content=R::ngets("q.confirm_auth_suppression");
            $frame->RenderAJX();
        }
    }
    /**
    * Represent auth_edit_frame_ajx function
    */
    public function auth_edit_frame_ajx(){
        $id=igk_getr("clId");
        $row=igk_db_table_select_row(IGK_TB_AUTHORISATIONS, $id);
        if($row == null){
            igk_navtocurrent();
        }
        if(igk_qr_confirm()){
            igk_frame_close(__FUNCTION__);
            $tbname=$this->getDataTableName();
            $gp=igk_getr("clGroups");
            igk_db_delete($this, $tbname, array(IGK_FD_AUTH_ID=>$id));
            if($gp){
                foreach($gp as $k=>$v){
                    igk_db_insert($this, $tbname, array(IGK_FD_AUTH_ID=>$id, IGK_FD_GROUP_ID=>$v, "clGrant"=>1));
                }
                igk_db_reload_index($this, $tbname);
            }
            $this->View();
            igk_navtocurrent();
        }
        else{
            $frame=igk_html_frame($this, __FUNCTION__);
            $frame->Title=R::ngets("title.edit_authorisation_1", $row->clName);
            $frame->BoxContent->ClearChilds();
            $d=$frame->BoxContent->div();
            $frm=$d->addForm();
            $frm["action"]=$this->getUri(__FUNCTION__);
            $d=$frm->div();
            $d["class"]="igk-form-group";
            $table=$d->addTable();
            $table["class"]="igk-table igk-table-hover";
            $r=igk_db_table_select_where(IGK_TB_GROUPS, null);
            if($r){
                $g=igk_db_table_select_where($this->getDataTableName(), array(IGK_FD_AUTH_ID=>$id));
                $groupindex=array();
                foreach($g->Rows as $k=>$v){
                    $groupindex[$v->clGroup_Id]=$v;
                }
                $tr=$table->addTr();
                $tr->add("th")->addSpace();
                $tr->add("th")->Content=R::ngets("lb.Group");
                $tr->add("th")->addSpace();
                foreach($r->Rows as $k=>$v){
                    $tr=$table->addTr();
                    $tr->addTd()->addInput("clGroups[]", "checkbox", $v->clId)->setAttribute("checked", isset($groupindex[$v->clId]));
                    $tr->addTd()->Content=$v->clName;
                    $tr->td()->ajxa($this->getUri("auth_remove_group_ajx&clId=".$id."&clGroupId=".$v->clId))->Content = igk_svg_use("close"); 
                }
            }
            $div=$frm->div();
            $frm->addHSep();
            $frm->addInput("clId", "hidden", $id);
            $frm->addInput("confirm", "hidden", 1);
            $frm->addInput("btn.confim", "submit", R::ngets("btn.confirm"));
            $frame->RenderAJX();
        }
    }
    /**
    * Represent auth_remove_group_ajx function
    */
    public function auth_remove_group_ajx(){
        if(igk_qr_confirm()){
            igk_frame_close(__FUNCTION__);
            $h=igk_db_delete($this, $this->getDataTableName(), array(
                "clId"=>igk_getr("clId"),
                IGK_FD_GROUP_ID=>igk_getr(IGK_FD_GROUP_ID)
            ));
            if($h)
                igk_notifyctrl()->addMsgr("msg.group.removed");
            else{
                igk_notifyctrl()->addErrorr("msg.group.not_removed");
            }
            $this->View();
            igk_navtocurrent();
        }
        else{
            $id = "confirm_dialog";
            $frame=igk_frame_add_confirm($this, __FUNCTION__, $this->getUri(__FUNCTION__));
            $frame->Form->addInput("clId", "hidden", $id);
            $frame->Form->Div->Content=R::ngets("q.confirm_remove_group_auth");
            $frame->RenderAJX();
        }
    }
    /**
    * Represent checkauth function
    */
    public function checkauth(){
        $d=igk_create_node("div");
        $fid = "check-auth-".igk_create_guid();
        $frm=$d->form();
        $frm["id"] = $fid;
        $frm["action"]=$this->getUri("auth_check_auth");
        $frm["igk-ajx-form"] = 1;
        // + | keep the values after a check: the next check often changes one field only
        $frm["igk-ajx-form-no-autoreset"] = 1;
        $frm->setClass("igk-checkauth");
        $v_cl = Authorizations::FD_CL_CONTROLLER;
        $cg = Authorizations::select_all(['!clController'=>null], ['Distinct'=>true, 'OrderBy'=>[
            $v_cl,
        ],  'Columns'=>[
            $v_cl,
        ]]);
        $controllers = FormUtils::SelectData($cg, $v_cl, $v_cl, [
            // + | the select of the fields component sorts by text: '(' keeps this entry first
            'empty'=>['text'=>__('(all controllers)'), 'value'=>''],
        ]);
        $frm->fields(array_merge(UserSearchHelper::Fields("clUser"), [
            'clController'=>['type'=>'select', 'label_text'=>__('Controller'), 'data'=>$controllers],
            'clAuth'=>['type'=>'select', 'label_text'=>__('Authorization'), 'data'=>$this->_authSelectData(null),
                'attribs'=>['required'=>1]],
        ]));
        $frm->cref();
        $frm->actionbar(function($a){
            $a->submit("btn.check", __("Check"));
        });
        // + | result of the check, replaced by auth_check_auth
        $d->div()->setAttribute("id", "checkauth-result")->setAttribute("aria-live", "polite");
        $js_fid = json_encode($fid);
        $js_auth_uri = json_encode($this->getUri("auth_list_ajx"));
        $frm->add("balafonjs")->Content = UserSearchHelper::Script($fid, $this->getUri("auth_users_search_ajx"), "clUser").<<<JS
(function(){
    const frm = document.getElementById({$js_fid});
    if (!frm) return;
    const c = frm.querySelector('select[name="clController"]'), a = frm.querySelector('select[name="clAuth"]');
    let seq = 0;
    c && a && c.addEventListener('change', function(){
        const n = ++seq;
        igk.ajx.get({$js_auth_uri} + '&clController=' + encodeURIComponent(c.value), null, function(xhr){
            if (!this.isReady() || (n != seq)) return;
            let d = [];
            try { d = JSON.parse(xhr.responseText); } catch(e){ }
            a.innerHTML = '';
            (Array.isArray(d) ? d : []).forEach(function(i){
                const o = document.createElement('option');
                o.value = (i.i === undefined || i.i === null) ? '' : i.i; o.textContent = i.t;
                a.appendChild(o);
            });
        });
    });
})();
JS;
        return $d;
    }
    /**
    * authorizations of a controller (all when empty) for the check select.
    * @param null|string $controller
    * @return array [['i'=>id, 't'=>name], ...]
    */
    private function _authSelectData(?string $controller): array{
        $cond = empty($controller) ? null : [Authorizations::FD_CL_CONTROLLER=>$controller];
        $rows = Authorizations::select_all($cond, ['OrderBy'=>['clName|Asc']]);
        $data = [['i'=>'', 't'=>'---']];
        if ($rows) foreach ($rows as $r){
            $t = $r->clName;
            // + | names often carry their controller already (Ctrl/auth, Ctrl@auth)
            if (empty($controller) && !empty($r->clController) && !preg_match('#[/@]#', $t)){
                $t = sprintf("%s (%s)", $t, $r->clController);
            }
            $data[] = ['i'=>$r->clId, 't'=>$t];
        }
        return $data;
    }
    /**
    * json: authorizations of the selected controller (check authorization tab)
    */
    public function auth_list_ajx(){
        $c = trim((string)igk_getr("clController"));
        igk_json($this->_authSelectData($c ?: null));
    }
    /**
    * json: users matching the searched text (check authorization tab)
    */
    public function auth_users_search_ajx(){
        igk_json(UserSearchHelper::Search((string)igk_getr("q")));
    }
    /**
    * Represent getDataTableName function
    */
    public function getDataTableName(): ?string{
        return Groupauthorizations::table(); 
    }
    /**
    * Represent IsUserAuthorized function
    * @param  $s
    * @param  $actionName
    * @param  $authTable the default value is IGK_TB_AUTHORISATIONS
    * @param  $userGroupTable the default value is IGK_TB_GROUPAUTHS
    */
    public function IsUserAuthorized($s, $actionName, $authTable=IGK_TB_AUTHORISATIONS, $userGroupTable=IGK_TB_GROUPAUTHS){
        if(($s == null) || empty($actionName))
            return false;
        if($s->clLevel == -1)
            return true;
        return igk_db_is_user_authorized($s, $actionName, $authTable, $userGroupTable);
    }
    /**
    * Represent View function
    */
    public function View():BaseController{ 
        $t = $this->getTargetNode();
        if(!$this->getIsVisible()){ 
            $t->remove();
            return $this;
        } 		
		$cnf = $this->getConfigNode();	
        $cnf->add($t);      
        $t->ClearChilds();
        $box=$this->viewConfig($t, "title.manageauth", ".help/auth.managerdesc");
        $box->notifyhost("auth");
        $box->host(function($c){
            $buri=igk_register_temp_uri(__CLASS__);
            $tab=$c->component($this, HtmlComponents::AJXTabControl , "auth-tab");
            $tab->addTabPage(__("Authorization"), $buri."/auth");
            $tab->addTabPage(__("Auth Management"), $buri."/auth_management_ajx");
            $tab->addTabPage(__("CheckAuth"), $buri."/checkauth"); 
            $tab->select(HtmlComponents::GetParam($this, "auth-tab", 0));
        });
        return $this;		 
    }
    /**
    * Auth management ajx.
    */
    public function auth_management_ajx(){
        $buri=igk_register_temp_uri(__CLASS__);
        if (igk_server()->method('POST')){
            // + | bind the user to the group (the group belongs to the selected controller)
            $user = ($uid = intval(igk_getr("user"))) ? Users::select_row([IGK_FD_ID=>$uid]) : null;
            $group = ($gid = intval(igk_getr("group"))) ? Groups::select_row([IGK_FD_ID=>$gid]) : null;
            $msg = null;
            if (!igk_valid_cref()){
                $msg = ["danger", __("Invalid request")];
            } else if (!$user || !$group){
                $msg = ["danger", __("Select a user, a controller and a group")];
            } else if (Usergroups::select_row([IGK_FD_USER_ID=>$user->clId, IGK_FD_GROUP_ID=>$group->clId])){
                $msg = ["warning", __("The user is already in this group")];
            } else if (Usergroups::insertIfNotExists([IGK_FD_USER_ID=>$user->clId, IGK_FD_GROUP_ID=>$group->clId])){
                $msg = ["success", __("User associated to the group")];
            } else {
                $msg = ["danger", __("e.group.association.failed")];
            }
            $this->_renderUserGroupsCard($user, $group ? $group->clController : igk_getr("owner"), $msg);
        }
        $n = igk_create_node('div');
        $cl = Groups::FD_CL_CONTROLLER;
        $g = Groups::select_all(['!clController'=>null], ['Distinct'=>true, 'OrderBy'=>[$cl], 'Columns'=>[$cl]]);
        $fid = "auth-mgmt-".igk_create_guid();
        $frm = $n->form($this->getUri(__FUNCTION__));
        $frm["id"] = $fid;
        $frm["igk-ajx-form"] = 1;
        $frm["igk-ajx-form-no-autoreset"] = 1;
        $frm->setClass("igk-checkauth igk-authmgmt");
        $frm->fields(array_merge(UserSearchHelper::Fields("user"), [
            "owner"=>[
                'type'=>'select',
                'label_text'=>__('Controller'),
                'data'=>FormUtils::SelectData($g, $cl, $cl, [
                    'empty'=>['text'=>'---', 'value'=>''],
                ]),
                'attribs'=>['required'=>1],
            ],
            "group"=>[
                'type'=>'select',
                'label_text'=>__('Group'),
                'data'=>[['i'=>'', 't'=>__('Select a controller')]],
                'attribs'=>['required'=>1],
            ],
        ]));
        $frm->cref();
        $frm->actionbar(function($a){
            $a->submit("btn.bind", __("Add to the group"));
        });
        // + | groups of the selected user in the selected controller (replaced on change, after a bind or an unbind)
        $n->div()->setAttribute("id", "authmgmt-result")->setAttribute("aria-live", "polite");
        $js_fid = json_encode($fid);
        $js_groups = json_encode($this->getUri("auth_groups_list_ajx"));
        $js_card = json_encode($this->getUri("auth_user_groups_ajx"));
        $js_unbind = json_encode($this->getUri("auth_unbind_ajx"));
        $js_select = json_encode(__("Select a controller"));
        $frm->add("balafonjs")->Content = UserSearchHelper::Script($fid, $this->getUri("auth_users_search_ajx"), "user").<<<JS
(function(){
    const frm = document.getElementById({$js_fid});
    if (!frm) return;
    const u = frm.querySelector('select[name="user"]'), o = frm.querySelector('select[name="owner"]'),
        g = frm.querySelector('select[name="group"]');
    let gs = 0, cs = 0;
    // + | the card node is replaced after a form submit: always look it up again
    function card(html){ const r = document.getElementById('authmgmt-result'); if (r) r.innerHTML = html; }
    function loadCard(){
        const n = ++cs;
        if (!u.value || !o.value){ card(''); return; }
        igk.ajx.get({$js_card} + '&user=' + encodeURIComponent(u.value) + '&owner=' + encodeURIComponent(o.value), null, function(xhr){
            if (this.isReady() && (n == cs)) card(xhr.responseText);
        });
    }
    function loadGroups(){
        const n = ++gs;
        g.innerHTML = '';
        if (!o.value){
            const e = document.createElement('option'); e.value = ''; e.textContent = {$js_select}; g.appendChild(e);
            return;
        }
        igk.ajx.get({$js_groups} + '&owner=' + encodeURIComponent(o.value), null, function(xhr){
            if (!this.isReady() || (n != gs)) return;
            let d = [];
            try { d = JSON.parse(xhr.responseText); } catch(e){ }
            (Array.isArray(d) ? d : []).forEach(function(i){
                const e = document.createElement('option');
                e.value = (i.i === undefined || i.i === null) ? '' : i.i; e.textContent = i.t;
                g.appendChild(e);
            });
        });
    }
    o.addEventListener('change', function(){ loadGroups(); loadCard(); });
    u.addEventListener('change', loadCard);
    // + | unbind: POST with the form token (delegated: the card is replaced)
    document.addEventListener('click', function(e){
        const b = e.target.closest ? e.target.closest('#authmgmt-result [data-unbind]') : null;
        if (!b || !document.body.contains(frm)) return;
        e.preventDefault();
        const p = new URLSearchParams(new FormData(frm));
        p.set('group', b.getAttribute('data-unbind'));
        igk.ajx.post({$js_unbind}, p.toString(), function(xhr){
            if (this.isReady()) card(xhr.responseText);
        });
    });
    loadGroups();
})();
JS;
        return $n;
    }
    /**
    * json: groups of a controller (auth management tab)
    */
    public function auth_groups_list_ajx(){
        $owner = trim((string)igk_getr("owner"));
        $data = [['i'=>'', 't'=>'---']];
        if ($owner && ($rows = Groups::select_all([Groups::FD_CL_CONTROLLER=>$owner], ['OrderBy'=>['clName|Asc']]))){
            foreach ($rows as $r){
                $data[] = ['i'=>$r->clId, 't'=>$r->clName];
            }
        }
        igk_json($data);
    }
    /**
    * html: groups of the user in the controller (auth management tab)
    */
    public function auth_user_groups_ajx(){
        $user = ($uid = intval(igk_getr("user"))) ? Users::select_row([IGK_FD_ID=>$uid]) : null;
        $this->_renderUserGroupsCard($user, (string)igk_getr("owner"), null, false);
    }
    /**
    * remove the user from a group (auth management tab), POST with the form token
    */
    public function auth_unbind_ajx(){
        $user = ($uid = intval(igk_getr("user"))) ? Users::select_row([IGK_FD_ID=>$uid]) : null;
        $group = ($gid = intval(igk_getr("group"))) ? Groups::select_row([IGK_FD_ID=>$gid]) : null;
        $msg = ["danger", __("Invalid request")];
        if (igk_server()->method("POST") && igk_valid_cref() && $user && $group){
            $msg = Usergroups::delete([IGK_FD_USER_ID=>$user->clId, IGK_FD_GROUP_ID=>$group->clId]) ?
                ["success", __("User removed from the group")] :
                ["danger", __("failed to remove the user from the group")];
        }
        $this->_renderUserGroupsCard($user, $group ? $group->clController : (string)igk_getr("owner"), $msg, false);
    }
    /**
    * render the card of the groups of a user in a controller, then end the request.
    * @param null|Users $user
    * @param null|string $owner controller name
    * @param null|array $msg [type, text]
    * @param bool $replace true: ajax replacement of #authmgmt-result (form submit), false: inner html (igk.ajx.get/post)
    */
    private function _renderUserGroupsCard($user, ?string $owner, ?array $msg = null, bool $replace = true){
        $n = igk_create_node("div");
        $n["id"] = "authmgmt-result";
        $n["aria-live"] = "polite";
        $box = $n;
        if (!$replace){
            $box = igk_create_notagnode();
        }
        if ($msg){
            $box->div()->setClass("checkauth-msg igk-".$msg[0])->Content = $msg[1];
        }
        if ($user && $owner){
            $card = $box->div()->setClass("checkauth-box");
            $card->div()->setClass("checkauth-status")->Content = __("Groups of {0} in {1}", UserSearchHelper::Display($user), $owner);
            $rows = Usergroups::prepare()->join([
                    Groups::table()=>[
                        Groups::column("clId")."=".Usergroups::column("clGroup_Id")
                    ]
                ])
                ->conditions([
                    Usergroups::column("clUser_Id")=>$user->clId,
                    Groups::column("clController")=>$owner,
                ])
                ->orderBy(["clName|Asc"])
                ->query();
            if ($rows && ($rows->RowCount > 0)){
                $ul = $card->ul()->setClass("authmgmt-groups");
                foreach ($rows->getRows() as $r){
                    $li = $ul->li();
                    $li->span()->Content = $r->clName;
                    $li->add("button")->setClass("igk-svg-btn")
                        ->setAttribute("type", "button")
                        ->setAttribute("data-unbind", $r->clGroup_Id)
                        ->setAttribute("title", __("Remove from the group"))
                        ->setAttribute("aria-label", __("Remove from the group")." ".$r->clName)
                        ->Content = igk_svg_use("close");
                }
            } else {
                $card->p()->Content = __("no group in this controller");
            }
        }
        if (igk_is_ajx_demand()){
            if ($replace){
                igk_ajx_replace_node($n, "#authmgmt-result");
            } else {
                $box->renderAJX();
            }
            igk_exit();
        }
        igk_navto($this->getUri("showConfig"));
    }
    /**
    * Lists group ajx.
    */
    public function list_group_ajx(){ 
        $g = igk_getr("v");
        $cl = Groups::FD_CL_CONTROLLER;
        $g = Groups::prepare()
        ->distinct(true)
        ->Columns(['clName', $cl])
        ->where([$cl =>$g])
        ->execute();
        $n = igk_create_notagnode();
        $n->Content = FormHelper::SelectOptions($g->to_array(), Groups::FD_CL_ID, Groups::FD_CL_NAME);
        igk_wl($n->renderAJX());        
        igk_exit();
        return $n;
    }
}