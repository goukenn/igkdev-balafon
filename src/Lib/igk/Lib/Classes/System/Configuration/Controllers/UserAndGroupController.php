<?php
// @author: C.A.D. BONDJE DOUE
// @filename: UserAndGroupController.php
// @date: 20220803 13:48:57
// @desc: 
namespace IGK\System\Configuration\Controllers;
use IGK\Controllers\BaseController;
use IGK\Helper\NotifyHelper;
use IGK\Helper\StringUtility;
use IGK\Helper\SysUtils;
use IGK\Models\Authorizations;
use IGK\Models\Groupauthorizations;
use IGK\Models\Groups;
use IGK\Models\Usergroups;
use IGK\Models\Users;
use IGK\Resources\R;
use IGK\System\Configuration\Controllers\ConfigControllerBase;
use IGK\System\Html\Forms\FormUtils;
use IGK\System\Html\Forms\Validations\FormValidation;
use IGK\System\Html\HtmlUtils;
use IGK\System\Http\WebResponse;
use IGK\System\WinUI\Menus\MenuItem;
use IGK\System\WinUI\Views;
use IGKEvents;
use PhpMyAdmin\ConfigStorage\UserGroups as ConfigStorageUserGroups;
use function igk_resources_gets as __;

/**
 * use and group control
 * @package IGK\System\Configuration\Controllers
 */
class UserAndGroupController extends ConfigControllerBase{
    /**
    * Returns Name.
    * @return string
    */
    public function getName(): string{
        return IGK_USER_AND_GROUP_CTRL;
    }
    /**
    * Returns Is Config Page Available.
    */
    public function getIsConfigPageAvailable(){
        return true;
    }
    /**
    * Initializes Config Menu.
    */
    public function initConfigMenu(){
        return [
            new MenuItem(
                "usergroups",
                __("User's group"),
                $this->getUri("showConfig"),50,null,
                "administration"
            )
        ];
    }
    /**
    * View.
    * @return BaseController
    */
    public function View():BaseController{
        $t = $this->getTargetNode();
        $t->clearChilds();
        $t->panelbox()->host(static::class."::Presentation", $this);
        return $this;
    }
    /**
    * Presentation.
    * @param mixed $t
    * @param mixed $ctrl
    */
    public static function Presentation($t, $ctrl){
        $t->h2()->Content = __("User's group");
        $t->hr();
        $t->blockquote()->article($ctrl, "group.description");
        $frm=$t->form();
        $frm->setClass("igk-usergroups");
        $table=$frm->addDiv()->setClass("overflow-x-a")->addTable();
        $table["class"]="igk-table";
        $tr=$table->tr();
        // + | toggle all: select every group for the general (bulk) actions
        $tr->th()->setAttributes(array("style"=>"width:16px;"))->input("", "checkbox")
            ->setAttribute("id", null)
            ->setAttribute("name", null)
            ->setAttribute("class", "grp-toggle-all")
            ->setAttribute("title", __("Select all"))
            ->setAttribute("aria-label", __("Select all"));
        // + | sortable columns (server side, kept in the controller params)
        list($sort, $dir) = $ctrl->getGroupSort();
        foreach (["name"=>__("Name"), "controller"=>__("Controller")] as $k=>$label){
            $th = $tr->th();
            $active = $sort == $k;
            $th->setAttribute("aria-sort", $active ? ($dir == "desc" ? "descending" : "ascending") : "none");
            $a = $th->ajxa($ctrl->getUri("group_sort_ajx&by=".$k))
                ->setClass("grp-sort".($active ? " active ".$dir : ""))
                ->setAttribute("title", __("Sort by {0}", $label));
            $a->span()->Content = $label;
            $a->span()->setClass("arrow")->setAttribute("aria-hidden", "true")->Content =
                $active ? ($dir == "desc" ? "&#9660;" : "&#9650;") : "&#8661;";
        }
        $tr->th()->setAttributes(array("class"=>"fitw"))->Content = __("Users");
        $tr->th()->setAttributes(array("style"=>"width:16px;"))->Content=IGK_HTML_SPACE;
        $tr->th()->setAttributes(array("style"=>"width:16px;"))->Content=IGK_HTML_SPACE;
        $tr->th()->setAttributes(array("style"=>"width:16px;"))->Content=IGK_HTML_SPACE;
        $d = $dir == "desc" ? "Desc" : "Asc";
        $e= \IGK\Models\Groups::select_all(null, ["OrderBy"=> $sort == "controller" ?
            ["clController|".$d, "clName|".$d] :
            ["clName|".$d, "clController|".$d]
        ]);
        if($e)
        foreach($e as $v){
            $tr=$table->addTr();
            $tr->addTd()->input("", "checkbox", $v->clId)
                ->setAttribute("id", null)
                ->setAttribute("name", "r[]")
                ->setAttribute("class", "grp-select")
                ->setAttribute("aria-label", $v->clName);
            $tr->addTd()->Content=$v->clName;
            $tr->addTd()->Content=$v->clController;
            $tr->addTd()->Content= Usergroups::count([IGK_FD_GROUP_ID=>$v->clId]);
            $tr->td()->ajxa($ctrl->getUri("group_association_ajx&clId=".$v->clId))
                ->setClass("igk-svg-btn")
                ->setAttribute("title", __("Associate a user"))
                ->Content = igk_svg_use("people");
            $tr->td()->ajxa($ctrl->getUri("group_view_user&clId=".$v->clId))
                ->setClass("igk-svg-btn")
                ->setAttribute("title", __("Users of the group"))
                ->Content = igk_svg_use("user");
            $tr->td()->ajxa($ctrl->getUri("group_dropgroup_ajx&clId=".$v->clId))
                ->setClass("igk-svg-btn")
                ->setAttribute("title", __("Delete the group"))
                ->Content = igk_svg_use("close");
        }
        $uri = $ctrl->getUri("group_add_group_ajx");
        $assoc_uri = $ctrl->getUri("group_association_ajx");
        $drop_uri = $ctrl->getUri("group_dropgroups_ajx");
        $frm->actionbar(function($a)use($uri, $assoc_uri, $drop_uri){
            $a->setClass("grp-actions");
            $b = $a->ajxa($uri)->setClass("igk-btn grp-btn");
            $b->span()->setClass("ico txt")->Content = "+";
            $b->span()->Content = __("Add a group");
            $b = $a->ajxa($assoc_uri)->setClass("igk-btn grp-btn");
            $b->span()->setClass("ico")->Content = igk_svg_use("people");
            $b->span()->Content = __("Associate a user");
            // + | bulk action: enabled by the selection (see script below)
            $b = $a->ajxa($drop_uri)->setClass("igk-btn grp-btn danger grp-drop-selected is-disabled")
                ->setAttribute("aria-disabled", "true");
            $b->span()->setClass("ico")->Content = igk_svg_use("close");
            $b->span()->Content = __("Delete selection");
            $b->span()->setClass("grp-count")->Content = "";
        });
        $frm->add("balafonjs")->Content = self::_SelectionScript();
    }
    /**
    * current sort of the group list.
    * @return array [by (name|controller), dir (asc|desc)]
    */
    public function getGroupSort(): array{
        $sort = $this->getParam("usergroups:sort", "name");
        $dir = $this->getParam("usergroups:dir", "asc");
        return [
            in_array($sort, ["name", "controller"]) ? $sort : "name",
            $dir == "desc" ? "desc" : "asc"
        ];
    }
    /**
    * sort the group list: by=name|controller, a second click on the same column reverses the order.
    */
    public function group_sort_ajx(){
        $by = igk_getr("by");
        if (in_array($by, ["name", "controller"])){
            list($sort, $dir) = $this->getGroupSort();
            $this->setParam("usergroups:dir", ($sort == $by && $dir == "asc") ? "desc" : "asc");
            $this->setParam("usergroups:sort", $by);
        }
        igk_ajx_replace_uri($this->getUri("showConfig"));
        $this->_ajx_refresh_view();
    }
    /**
    * selection script: toggle all, selection count, bulk delete link.
    * delegated on the document (registered once): it still works after the
    * table is replaced by an ajax refresh.
    */
    private static function _SelectionScript(): string{
        return <<<'JS'
(function(){
    if (window.__igkUsergroupsSel) return;
    window.__igkUsergroupsSel = 1;
    function host(e){ return e && e.closest ? e.closest('form.igk-usergroups') : null; }
    function update(f){
        const all = f.querySelectorAll('input.grp-select');
        const sel = f.querySelectorAll('input.grp-select:checked');
        const tg = f.querySelector('input.grp-toggle-all');
        if (tg){
            tg.checked = all.length > 0 && sel.length == all.length;
            tg.indeterminate = sel.length > 0 && sel.length < all.length;
        }
        const b = f.querySelector('a.grp-drop-selected');
        if (!b) return;
        if (!b.dataset.base) b.dataset.base = b.getAttribute('href');
        const ids = Array.prototype.map.call(sel, function(i){ return i.value; });
        b.setAttribute('href', b.dataset.base + (ids.length ? '&ids=' + ids.join(',') : ''));
        b.classList.toggle('is-disabled', !ids.length);
        b.setAttribute('aria-disabled', ids.length ? 'false' : 'true');
        const c = b.querySelector('.grp-count');
        if (c) c.textContent = ids.length ? '(' + ids.length + ')' : '';
    }
    document.addEventListener('change', function(e){
        const t = e.target, f = host(t);
        if (!f) return;
        if (t.classList.contains('grp-toggle-all')){
            f.querySelectorAll('input.grp-select').forEach(function(i){ i.checked = t.checked; });
        }
        if (t.classList.contains('grp-toggle-all') || t.classList.contains('grp-select')) update(f);
    });
    // + | capture: block the ajax link while nothing is selected
    document.addEventListener('click', function(e){
        const b = e.target.closest ? e.target.closest('a.grp-drop-selected.is-disabled') : null;
        if (b){ e.preventDefault(); e.stopPropagation(); }
    }, true);
})();
JS;
    }
    /**
    * bulk delete of the selected groups (dialog box).
    * GET  : confirmation dialog listing the selected groups (ids=1,2,3).
    * POST : delete the groups and their memberships, refresh the page.
    */
    public function group_dropgroups_ajx(){
        $ids = igk_getr("ids");
        $ids = array_values(array_unique(array_filter(array_map("intval",
            is_array($ids) ? $ids : explode(",", (string)$ids)))));
        $groups = [];
        foreach (array_slice($ids, 0, 500) as $id){
            if ($g = Groups::select_row([IGK_FD_ID=>$id])){
                $groups[] = $g;
            }
        }
        if (!$groups){
            igk_ajx_toast(__("No group selected"), "igk-danger");
            SysUtils::exitOnAJX();
            igk_navto($this->getUri("showConfig"));
            return;
        }
        if (igk_qr_confirm() && igk_server()->method("POST") && igk_valid_cref()){
            $n = 0;
            foreach ($groups as $g){
                Usergroups::delete([IGK_FD_GROUP_ID=>$g->clId]);
                if (Groups::delete($g->clId)){
                    $n++;
                }
            }
            igk_ajx_toast(__("{0} group(s) removed", $n), $n == count($groups) ? "igk-success" : "igk-danger");
            igk_ajx_panel_dialog_close();
            igk_ajx_replace_uri($this->getUri("showConfig"));
            $this->_ajx_refresh_view();
        }
        $d = igk_create_node('div');
        $frm = $d->form();
        $frm["action"] = $this->getUri("group_dropgroups_ajx");
        $frm["igk-ajx-form"] = 1;
        $frm->setStyle("min-width: 320px");
        $frm->p()->Content = __("Delete these {0} group(s)? Their user associations are removed too.", count($groups));
        $ul = $frm->ul();
        foreach ($groups as $g){
            $ul->li()->Content = empty($g->clController) ? $g->clName : sprintf("%s (%s)", $g->clName, $g->clController);
        }
        $frm->input("ids", "hidden", implode(",", array_map(function($g){ return $g->clId; }, $groups)));
        $frm->confirm();
        $frm->cref();
        $frm->actionbar(function($a){
            $a->submit("btn.delete", __("Delete"));
        });
        igk_ajx_panel_dialog(__("Delete the selected groups"), $d);
    }
    /**
    * dialog box: associate a user to a group.
    * GET  : render the association form in a panel dialog (clId preselects the group).
    * POST : register the association, refresh the page and close the dialog.
    */
    public function group_association_ajx(){
        $gid = intval(igk_getr("group", igk_getr("clId")));
        if (igk_server()->method("POST") && igk_valid_cref()){
            $uid = intval(igk_getr("user"));
            $group = $gid ? Groups::select_row([IGK_FD_ID=>$gid]) : null;
            $user = $uid ? Users::select_row([IGK_FD_ID=>$uid]) : null;
            if (!$group || !$user){
                igk_ajx_toast(__("Select a user and a group"), "igk-danger");
            } else if (Usergroups::select_row([IGK_FD_USER_ID=>$uid, IGK_FD_GROUP_ID=>$gid])){
                igk_ajx_toast(__("The user is already in this group"), "igk-warning");
            } else if (Usergroups::insertIfNotExists([IGK_FD_USER_ID=>$uid, IGK_FD_GROUP_ID=>$gid])){
                igk_ajx_toast(__("User associated to the group"), "igk-success");
                igk_ajx_panel_dialog_close();
                igk_ajx_replace_uri($this->getUri("showConfig"));
                $this->_ajx_refresh_view();
            } else {
                igk_ajx_toast(__("e.group.association.failed"), "igk-danger");
            }
            SysUtils::exitOnAJX();
            igk_navto($this->getUri("showConfig"));
        }
        // + | users are not all loaded: the user list is filled by group_association_users_ajx (search)
        $groups = FormUtils::SelectData(Groups::select_all(), IGK_FD_ID, null, [
            "callback"=>function($g)use($gid){
                // same group name may exist for several controllers
                $o = ["i"=>$g->clId, "t"=>empty($g->clController) ? $g->clName : sprintf("%s (%s)", $g->clName, $g->clController)];
                if ($gid && ($gid == $g->clId)){
                    $o["selected"] = true;
                }
                return $o;
            },
            "empty"=>["text"=>"---", "value"=>""],
        ]);
        $d = igk_create_node("div");
        $frm = $d->form();
        $frm["action"] = $this->getUri("group_association_ajx");
        $frm["igk-ajx-form"] = 1;
        $frm->setStyle("min-width: 320px");
        $fid = "grp-assoc-".igk_create_guid();
        $frm["id"] = $fid;
        $frm->fields(array_merge([
            "group"=>["type"=>"select", "label_text"=>__("Group"), "data"=>$groups, "attribs"=>["required"=>1]],
        ], UserSearchHelper::Fields("user")));
        $frm->cref();
        $frm->actionbar(function($a){
            $a->submit("btn.associate", __("Associate"));
        });
        $frm->add("balafonjs")->Content = UserSearchHelper::Script($fid,
            $this->getUri("group_association_users_ajx"), "user", "group");
        igk_ajx_panel_dialog(__("Associate a user to a group"), $d);
    }
    /**
    * search users to associate (json: [{i:id, t:display}], 20 max).
    * users already members of the selected group are excluded.
    */
    public function group_association_users_ajx(){
        $gid = intval(igk_getr("group"));
        $members = [];
        if ($gid && ($rows = Usergroups::select_all([IGK_FD_GROUP_ID=>$gid]))){
            foreach ($rows as $r){
                $members[$r->clUser_Id] = 1;
            }
        }
        igk_json(UserSearchHelper::Search((string)igk_getr("q"), $members));
    }
     /**
    * Represent addAuthToGroup function
    * @param  $groupname
    * @param  $n
    */
    public function addAuthToGroup($groupname, $n){
        Groups::grantAuthorization($groupname, $n);
        $ad=igk_get_data_adapter($this);
        if(!$ad->connect()){
            return false;
        }
        $gid=igk_db_table_select_where(IGK_TB_GROUPS, array(IGK_FD_NAME=>$groupname), $this)->getRowAtIndex(0);
        if(!$gid)
            return false;
        $auth=igk_db_table_select_where(IGK_TB_AUTHORISATIONS, array(IGK_FD_NAME=>$n), $this)->getRowAtIndex(0);
        if(!$auth)
            return false;
        $b=array("clGroup_Id"=>$gid->clId, "clAuth_Id"=>$auth->clId);
        $h= Authorizations::select_all($b);
        $s=0;
        if(!$h || ($h->RowCount == 0)){
            $obj= Groupauthorizations::createEmptyRow();
            $obj->clGroup_Id=$gid->clId;
            $obj->clAuth_Id=$auth->clId;
            $obj->clGrant=1;
            Groupauthorizations::insertIfNotExists($obj->to_array());
        }
        $ad->close();
        return $s;
    }
    /**
    * Represent addUserToGroup function
    * @param  $groupname
    * @param  $u
    */
    public function addUserToGroup($groupname, $u){
        if(empty($groupname) || !$u)
            return false;
        $gid = Groups::select_row([IGK_FD_NAME=>$groupname]);
        if($gid == null){
            if(!Groups::insert([Groups::FD_CL_NAME=>$groupname])){
                return false;
            } 
        }
        $b=array(IGK_FD_USER_ID=>$u->clId, IGK_FD_GROUP_ID=>$gid->clId);
        $s = Usergroups::select_all($b); 
        return $s;
    }
    /**
    * return an array of authorisation that this user support
    * @param mixed $u
    */
    public function getUserAuths($u){
        igk_die( __METHOD__." not implement");
    }
    /**
    * return an array of groups that this user is member of
    * @param mixed $u
    */
    public function getUserGroups($u){
        $ad=igk_get_data_adapter($this);
        if(!$ad->connect())
            return;
        $gid=igk_db_table_select_where(IGK_TB_USERGROUPS, array(IGK_FD_USER_ID=>$u->clId), $this);
        $t=array();
        if($gid && $gid->Success){
            foreach($gid->Rows as $k=>$v){
                $g=$ad->select(IGK_TB_GROUPS, array(IGK_FD_ID=>$v->clGroup_Id))->getRowAtIndex(0);
                $t[$v->clGroup_Id]=$g->clName;
            }
        }
        $ad->close();
        return $t;
    }
    /**
    * add group
    * @param  $n the default value is null
    */
    public function group_add($n=null){
        $conditions = null;
        if($n == null){
            $field = $this->getAddGroupFields();
            $v =  FormValidation::ValidateFormFields($field);            
            if($v){
                $conditions = array(IGK_FD_NAME=>$v->clName);
            }             
        } else {
            $conditions = array(IGK_FD_NAME=>$n);
        }
        if ($conditions){
            $e = Groups::select_row($conditions); 
            if(!$e){                   
                Groups::insert($v);                    
            }
            $this->View();
        }
    }
    /**
    * auto generate doc.
    * @return mixed
    */
    private function getAddGroupFields(){
        $fields = [
            IGK_FD_NAME=>["type"=>"text", "pattern"=>"^[_a-zA-Z][a-zA-Z0-9\/_]*$","required"=>1, "maxlength"=>30]
        ];
        return $fields;
    }
    /**
    * Represent group_add_group_ajx function
    */
    public function group_add_group_ajx(){
        $fields = $this->getAddGroupFields();
        $div= igk_create_node("div"); 
        $frm=$div->form();
        $frm["action"]=$this->getUri("group_add");        
        $frm->fields($fields); 
        $frm->addHSep();
        $frm->addInput("btn.add", "submit",__("btn.Add"));
        igk_ajx_panel_dialog(__("add group"), $div);
    }
    /**
    * Represent group_add_userto_group function
    */
    public function group_add_userto_group(){
        $obj=igk_get_robj();
        if(Usergroups::insertIfNotExists([
            IGK_FD_USER_ID=>$obj->clUser_Id,
            IGK_FD_GROUP_ID=>$obj->clGroup_Id
        ])){
            igk_notifyctrl()->addMsgr("msg.group.association.success");
        }
        else{
            igk_notifyctrl()->addErrorr("e.group.association.failed");
        }
        $this->View();
    }
    /**
    * Represent group_default_view function
    */
    public function group_default_view(){
        $this->CurrentView=null;
        $this->View();
    }
    /**
    * drop group
    */
    public function group_dropgroup_ajx(){
        $id=intval(igk_getr("clId"));
        if(igk_qr_confirm() && igk_server()->method("POST")){
            if($id){
                // + | memberships of the group are removed with the group
                Usergroups::delete([IGK_FD_GROUP_ID=>$id]);
                if (Groups::delete($id)){
                    igk_ajx_toast(__("Group removed"), "igk-success");
                }else{
                    igk_ajx_toast(__("Group not removed"), "igk-danger");
                }
            }
            igk_ajx_panel_dialog_close();
            igk_ajx_replace_uri($this->getUri("showConfig"));
            $this->_ajx_refresh_view();
        }
        $d = igk_create_node('div');
        $frame= $d->form();
        $frame["action"] = $this->getUri("group_dropgroup_ajx&clId=".$id);
        $frame["igk-ajx-form"] = 1;
        $frame->p()->Content = R::ngets("msg.confirmsuppression");
        $frame->input("clId", "hidden", $id);
        $frame->confirm();
        $frame->actionbar(function($a){
            $a->submit("btn.delete", __("Delete"));
        });
        igk_ajx_panel_dialog(__("Drop group"), $d );
    }
    /**
    * refresh the group table of the configuration page.
    * igk_ajx_replace_node sends the response and ends the request: call it last.
    */
    private function _ajx_refresh_view(){
        $this->View();
        igk_ajx_replace_node($this->getTargetNode(), "#igk-cnf-content #cb");
        SysUtils::exitOnAJX();
        igk_navto($this->getUri("showConfig"));
    }
    /**
    * Represent group_remove_user function
    */
    public function group_remove_user(){
        igk_db_delete($this, IGK_TB_USERGROUPS, igk_getr("clId"));
        $this->View();
    }
    /**
    * Represent group_view_auth function
    */
    public function group_view_auth(){
        $this->CurrentView="viewauth";
        $this->View();
    }
    /**
    * view user in groups
    */
    public function group_view_user(){
        $id = intval(igk_getr("clId"));
        if ($id){
            $this->CurrentView="viewusers";
            $this->selectedGroup= $id;
            $group = Groups::select_row([IGK_FD_ID=>$id]);
            if ($group && Usergroups::count([IGK_FD_GROUP_ID=>$id])){
                $d = igk_create_node("div");
                $d->add($this->_group_members_node($id));
                igk_ajx_panel_dialog(__("User in group - {0}", $group->clName), $d);
            }else {
                igk_ajx_toast(__("no user found in this group"), "igk-danger");
            }
        }
        SysUtils::exitOnAJX();
        $this->View();
    }
    /**
    * members list of a group (replaced in place after a removal).
    * @param int $id group id
    */
    private function _group_members_node(int $id){
        $n = igk_create_node("div");
        $n["id"] = "igk-grp-members-".$id;
        $g = Usergroups::prepare()->join([
                Users::table()=>[
                    Users::column("clId")."=".Usergroups::column("clUser_Id")
                ]])
            ->conditions([Usergroups::column("clGroup_Id")=>$id])
            ->distinct(true)
            ->orderBy([
                "clFirstName|Asc"
            ])
            ->query();
        if($g && ($g->RowCount > 0)){
            $n->ul()->loop($g->getRows())->host(function($c, $i)use($id){
                $li = $c->li();
                $li->Content = StringUtility::NameDisplay($i->clFirstName, $i->clLastName);
                $li->span()->ajxa($this->getUri("remove_user_from_group&id=".$id."&uid=".$i->clUser_Id."&gid=".$id))
                    ->setAttribute("title", __("Remove from the group"))
                    ->Content = igk_svg_use("close");
            });
        } else {
            $n->p()->Content = __("no user found in this group");
        }
        return $n;
    }
    /**
    * Removes user from group.
    */
    public function remove_user_from_group(){
        $g = igk_get_robj('uid|gid|id');
        $gid = intval($g->gid ?: $g->id);
        $uid = intval($g->uid);
        NotifyHelper::Notify(
            "usergroup",
            ($gid && $uid) ? Usergroups::delete([IGK_FD_GROUP_ID=>$gid, IGK_FD_USER_ID=>$uid]) : false,
            __("User removed from the group"),
            __("failed to remove the user from the group")
        );
        if (Usergroups::count([IGK_FD_GROUP_ID=>$gid])){
            // + | update the members list of the opened dialog
            igk_ajx_replace_node($this->_group_members_node($gid), "#igk-grp-members-".$gid, null, false)->renderAJX();
        } else {
            igk_ajx_panel_dialog_close();
        }
        $this->_ajx_refresh_view();
    }
    /**
    * Represent registerHook function
    */
    protected function registerHook(){
        igk_reg_hook(IGKEvents::HOOK_DB_DATA_ENTRY, function($hook){
            $db=$hook->args[0];
            $n=$hook->args[1];
            if($n == $this->getDataTableName()){
                $db->insert($n, array(IGK_FD_NAME=>"user"));
                $db->insert($n, array(IGK_FD_NAME=>"administrator"));
                $db->insert($n, array(IGK_FD_NAME=>"client"));
                $db->insert($n, array(IGK_FD_NAME=>"vendor"));
                $db->insert($n, array(IGK_FD_NAME=>"robot"));
            }
        });
    }
}