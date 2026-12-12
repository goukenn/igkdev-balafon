<?php
// @author: C.A.D. BONDJE DOUE
// @filename: ModuleConfigurationController.php
// @date: 20220803 13:48:58
// @desc: 
namespace IGK\Ext\Controllers;
use IGK\Controllers\BaseController;
use IGK\System\Configuration\Controllers\ConfigControllerBase;
use IGK\System\Modules\Packages\ModulePackageRequest;
use IGK\System\WinUI\Menus\MenuItem;
use IGK\System\WinUI\Paginator;
use function igk_resources_gets as __;

/**
* Module configuration controller.
* @package IGK\Ext\Controllers
*/
class ModuleConfigurationController extends ConfigControllerBase{
    /**
     * Constant: name of the notification host of the page.
     */
    const NOTIFY_KEY = "sys://config/modules";
    /**
     * Returns the unique name identifier for this controller.
     *
     * @return string
     */
    public function getName(): string{
        return IGK_MODULE_CNF_CTRL;
    }
    /**
     * Returns the configuration menu items for the module config section.
     *
     * @return array
     */
    public function initConfigMenu()
	{
		return [
			new MenuItem(
				$this->getConfigPage(),
				__("Modules"),
				$this->getUri("showConfig"),
				30, null, $this->getConfigGroup()
			)
		];
	}
    /**
     * Returns the configuration page identifier for this controller.
     *
     * @return string
     */
    public function getConfigPage(){
        return "Module";
    }
    /**
    * Returns Config Group.
    */
    public function getConfigGroup(){
        return "controller";
    }
    /**
    * View.
    * @return BaseController
    */
    public function View():BaseController{
        if (!$this->getIsVisible())
		{
			igk_html_rm($this->TargetNode);
			return $this;
		}
        $t = $this->getTargetNode()->clearChilds();
        $box = $t->panelbox();
        $box->h2()->Content = __("Modules");
        $box->div()->notifyhost(self::NOTIFY_KEY);
        $tools = $box->div()->setClass("igk-module-tools");
        $tools->ajxa($this->getUri("module_install_ajx"))->setClass("igk-btn")->Content = __("Install a module");
        $box->div()->ajxuriloader($this->getUri("module_view"));
        return $this;
    }
    /**
    * Module view.
    */
    public function module_view(){
        $t = igk_create_node("notagnode");
        if ($tab = igk_get_modules()){
            $pan = $t->div();
            $pan->form()->actionbar(function($a){
                $group = $a->actiongroup()->setClass("floatr");
                $group->form()
                ->fields([
                    'search_box'=>['type'=>'text', 'label_text'=>'', 'value'=>$this->getParam('module:search'),
                    'placeholder'=>__('search for module'),
                    'attribs'=>['class'=>'collapse dispib']]
                ]);
            });            
            $pan->host(function($t, $tab){
                $table = $t->table();
                $table->header("", "Name","Version", "Author", "Description","","");
                $search = igk_getr("search_box");
                $table->loop($tab)->host(function($n, $p)use($search){
                    if ($search && !preg_match("/".$search."/i", $p->name)){
                        return;
                    }
                    $tr = $n->tr();
                    $tr->td()->nbsp();
                    $tr->td()->Content = $p->name;                    
                    $tr->td()->Content = $p->version;
                    $tr->td()->Content = $this->_getAuthor($p->author);
                    $tr->td()->Content = igk_getv($p, "desc");
                    $q = "&name=" . rawurlencode($p->name);
                    $tr->td()->add("a", ["href" => $this->getUri("module_download" . $q)])->Content = __("Download");
                    $td = $tr->td();
                    if (!ModulePackageRequest::isLocked($p->name)) {
                        $td->ajxa($this->getUri("module_uninstall_ajx" . $q))->Content = __("Uninstall");
                    } else {
                        $td->nbsp();
                    }
                    $extra = null;
                    if ($extra){
                        $n->tr()->td()->setAttribute("colspan", 7)
                            ->Content = "Extra info";
                    }
                });
            }, $tab);
        }
        else {
            $t->panelbox()->Content = __("No modules founds");
        }
        return $t;
    }
    /**
     * 
     * @param mixed $author 
     * @return mixed|string 
     */
    private function _getAuthor($author){
        if (!is_string($author)){
            list($a) = igk_extract($author, 'author');
            return $a;
        }
        return $author;
    }
    /**
     * send the zip of a module
     */
    public function module_download(){        
        ModulePackageRequest::download();
    }
    /**
     * dialog: confirm the removal of a module
     */
    public function module_uninstall_ajx(){
        $name = (string) igk_getr("name");
        $n = igk_create_node("div");
        $n->p()->Content = htmlspecialchars($name, ENT_QUOTES);
        $n->p()->Content = __("The folder of the module is moved to the backup folder. Every site and project that uses it loses it; its database tables are kept.");
        $frm = $n->form();
        $frm["action"] = $this->getUri("module_uninstall");
        $frm->cref();
        $frm->fields(["name" => ["type" => "hidden", "value" => $name]]);
        $frm->actionbar()->submit("btn_uninstall", __("Uninstall"));
        igk_ajx_panel_dialog(__("Uninstall"), $n);
        igk_exit();
    }
    /**
     * dialog: install a module from a zip or from GitHub
     */
    public function module_install_ajx(){
        $replace = ["type" => "checkbox", "value" => "1", "label_text" => __("Replace the module if it is already installed")];
        $n = igk_create_node("div");
        $n->p()->Content = __("A module runs PHP code on this server: only install a module you trust.");
        foreach ([
            "zip" => [__("Zip file"), [
                "archive" => ["type" => "file", "label_text" => __("Zip file") . " (max. " . ini_get("upload_max_filesize") . ")", "attribs" => ["accept" => ".zip", "required" => "required"]],
            ]],
            "github" => ["GitHub", [
                "repo" => ["type" => "text", "label_text" => __("GitHub repository"), "placeholder" => "https://github.com/owner/repository", "attribs" => ["required" => "required", "autocomplete" => "off"]],
                "ref" => ["type" => "text", "placeholder" => "main", "label_text" => __("Branch or tag (optional)"), "attribs" => ["autocomplete" => "off"]],
            ]],
        ] as $source => [$title, $fields]) {
            $n->h3()->Content = $title;
            $frm = $n->form();
            $frm["action"] = $this->getUri("module_install");
            $frm["enctype"] = "multipart/form-data";
            $frm->cref();
            $frm->fields(["source" => ["type" => "hidden", "value" => $source]] + $fields + [
                "replace" => $replace + ["id" => "replace_" . $source],
            ]);
            $frm->actionbar()->submit("btn_install", __("Install"));
        }
        igk_ajx_panel_dialog(__("Install a module"), $n);
        igk_exit();
    }
    /**
     * remove a module
     */
    public function module_uninstall(){
        $this->_moduleResult(ModulePackageRequest::uninstall());
    }
    /**
     * install a module
     */
    public function module_install(){
        $this->_moduleResult(ModulePackageRequest::install());
    }
    /**
     * show the result of an operation on the page
     * @param array $result
     */
    private function _moduleResult(array $result){
        $notify = igk_notifyctrl(self::NOTIFY_KEY);
        $message = htmlspecialchars($result["message"], ENT_QUOTES);
        $result["ok"] ? $notify->addSuccess($message) : $notify->addError($message);
        igk_navto(igk_io_baseuri() . "/Configs/" . ltrim($this->getUri("showConfig"), "./"));
    }
}
