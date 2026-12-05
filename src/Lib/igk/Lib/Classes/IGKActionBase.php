<?php
// @author: C.A.D. BONDJE DOUE
// @filename: IGKActionBase.php
// @date: 20220803 13:48:54
// @desc: 
// @file : IGKActionBase.php
use IGK\Actions\ActionRequestValidator;
use IGK\Actions\Dispatcher;
use IGK\Actions\IActionProcessor;
use IGK\Actions\MiddlewireActionBase;
use IGK\Constants;
use IGK\Controllers\BaseController;
use IGK\Controllers\ControllerEnvParams;
use IGK\Controllers\SysDbController;
use IGK\Helper\ActionHelper; 
use IGK\Helper\ViewHelper;
use IGK\System\EntryClassResolution;
use IGK\System\Exceptions\ActionNotFoundException;
use IGK\System\Exceptions\ArgumentTypeNotValidException;
use IGK\System\Http\NotAllowedRequestException;
use IGK\System\Http\Request;
use IGK\System\Http\RequestResponse;
use IGK\System\Http\RequestResponseCode;
use IGK\System\Http\Route;
use IGK\System\Http\Traits\HeaderOptionResponseTrait; 
use IGK\System\Traits\InjectableTrait;

/**
 * Represent view's action definition
 * @method static Handle(BaseController $controller, string $fname, array $args, $exit=1, $flag=0,$verb='GET'))
 */
abstract class IGKActionBase implements IActionProcessor
{
    use InjectableTrait;
    /**
     * default verb before handling the action 
     * @var string
     */
    protected $m_verb = 'GET';
    /**
     * model user used to handle the request
     * @var mixed
     */
    protected $m_user;
    /**
    * Constant: init trait prefix.
    * @var mixed
    */
    const INIT_TRAIT_PREFIX =   '_init_trait_' ;
    /**
    * auto generate doc.
    * @var BaseController
    */
    protected $ctrl;
    /**
    * Property: context.
    * @var mixed
    */
    protected $context;
    /**
    * Property: default entry method.
    * @var mixed
    */
    protected $defaultEntryMethod = 'index';
    /**
     * the view entry request 
     * @var string
     */
    protected $fname = '';
    /**
    * Property: validator.
    * @var mixed
    */
    private $m_validator;
    /**
     * store error message
     * @var array
     */
    protected $errors = [];
    /**
     * handle exit and force do_response
     * @var bool 
     */
    protected $handleExit = true;
    /**
     * throw no action found
     * @var true
     */
    protected $throwActionNotFound = true;

    /**
     * redirect
     * null to try to handle with request 
     * @var null|false|string
     */
    var $redirect = false;
    /**
    * Property: handle all action.
    * @var mixed
    */
    var $handleAllAction;
    /**
    * Name of base action name.
    * @var mixed
    */
    var $baseActionName;
    /**
    * Constant: failed status.
    * @var mixed
    */
    const FAILED_STATUS = "@error";
    /**
     * define function handle
     * @var string[]
     */
    protected $defineHandle = [
        self::FAILED_STATUS => "handleError"
    ];
    /**
     * the notification name
     * @var ?string
     */
    protected $notify_name;
    /**
     * change the controller
     * @param null|BaseController $controller 
     * @return void 
     * @deprecated
     */
    public function setController(?BaseController $controller){          
        ($controller ? $this->initialize($controller) : $this->ctrl = null);
    }
    /**
     * get default entry method
     * @return string 
     */
    public function getDefaultEntryMethod(): string{
        return $this->defaultEntryMethod;
    }
    /**
     * .ctr
     * @return void 
     */
    protected function __construct()
    {
        if (empty($this->notify_name)) {
            $this->notify_name = igk_uri(static::class);
        } 
    }
    /**
    * auto generate doc.
    * @return mixed
    */
    public function getNotifyName(){
        return $this->notify_name;
    }
    /**
     * called before invoke - used to initialize 
     * @return void 
     */
    protected function setup(){ 
    }
    /**
     * action processor host
     * @return $this 
     */
    public function getHost()
    {
        return $this;
    }
    /**
     * current app action 
     * @return mixed 
     */
    public static function CurrentAction()
    {
        return igk_environment()->get(IGKEnvironment::VIEW_CURRENT_ACTION);
    }
    /**
    * Current view name.
    */
    public static function CurrentViewName()
    {
        return igk_environment()->get(IGKEnvironment::VIEW_CURRENT_VIEW_NAME);
    }
    /**
    * Action params.
    */
    public static function ActionParams()
    {
        return igk_environment()->get(IGKEnvironment::VIEW_ACTION_PARAMS);
    }
    /**
    * auto generate doc.
    * @return void
    */
    public static function & DispatchedCall(){
        $key = 'sys://actions/dispatched-call';
        $tab = & igk_environment()->getRefArray($key); 
        return $tab;
    }
    /**
     * get action request validate
     * @return ActionRequestValidator 
     */
    protected function getValidator(){
        if (is_null($this->m_validator)){
            $this->m_validator = new ActionRequestValidator($this);
        }
        return $this->m_validator;
    }
    /**
     * handle notify bool
     * @param null|bool $result 
     * @param string $successMsg 
     * @param string $dangerMsg 
     * @return null|bool 
     * @throws IGKException 
     */
    protected function handleBool(?bool $result, string $successMsg, string $dangerMsg)
    {
        if ($result) {
            $this->notify_success($successMsg);
        } else {
            $this->notify_danger($dangerMsg);
        }
        return $result;
    }
    /**
     * override this to handle request header
     * @return void 
     */
    protected function fetchRequestHeader()
    {
    }   
    /**
     * initialize controller definition 
     * @param mixed $ctrl 
     * @return IGKActionBase
     */
    protected function initialize(BaseController $ctrl): IGKActionBase
    {    
        $this->ctrl = $ctrl;
        $this->fname = ViewHelper::GetViewArgs('fname', '');
        $traits = class_uses(static::class);
        foreach($traits as $f){
            $n = basename(igk_uri($f)); 
            if (method_exists($this, $fc = self::INIT_TRAIT_PREFIX.$n)){
                $this->$fc($ctrl);  
            }
        } 
        return $this;
    }
    /**
     * get system current user id 
     * @return mixed 
     * @throws Exception 
     */
    public function getUserId()
    {
        return igk_sys_current_user_id();
    }
    /**
    * create action instance on controller
    * @param mixed $ctrl
    * @param mixed|null $context
    * @return static
    */
    public static function CreateInstance($ctrl, $context = null)
    {
        $cl = static::class;
        if ($cl == __CLASS__) {
            igk_die("Operation not allowed");
        }
        $o = new $cl();
        $o->ctrl = $ctrl;
        $o->context = $context;
        $o->initialize($ctrl);
        return $o;
    }
    /**
     * init self static action 
     * @param static $action 
     * @return void 
     */
    protected static function InitSelfAction( $action){
        igk_environment()->action_handler_instance = $action ; 
    }
    /**
    * Triggered when calling an inaccessible or undefined static method.
    * @param mixed $name
    * @param mixed $arguments
    */
    public static function __callStatic($name, $arguments)
    {
        $c =  (new static);
        self::InitSelfAction($c);
        return $c->$name(...$arguments);
    }
    /**
    * parameter mixing handle fonction
    * @param mixed|BaseController|string $fname
    * @param mixed $args
    * @param int $exit
    * @param int $flag
    * @param mixed $verb
    * @param mixed $user
    * @throws Exception- override 1 :  (BaseController , $fname, $args, $exit=1, $flag=0,$verb='GET')- override 2 :  ($fname, $args,  $exit=1, $flag=0, $verb='GET')
    * @return mixed
    */
    protected function Handle($fname, $args, $exit = 1, $flag = 0, $verb='GET', $user=null)
    {
         

        $ctrl = null;
        if ($fname instanceof BaseController) {
            if (func_num_args() < 3) {
                throw new \Exception("Require 3 arguments in that case");
            }
            $ctrl = $fname;
            $c = func_get_args();
            array_shift($c);
            extract([
                "fname" => $c[0],
                "args" => $c[1],
                "exit" => igk_getv($c, 2, $this->handleExit ? 1 : 0),
                "flag" => igk_getv($c, 3, 0),
                "verb" => igk_getv($c, 4, 'GET'),
                "user" => igk_getv($c, 5, null)
            ], EXTR_OVERWRITE);
        }
        $ctrl = $ctrl ? $ctrl : igk_ctrl_current_view_ctrl();
        // + | --------------------------------------------------------------------
        // + | BLF: init and setup controller 
        // + |
        $r = $this->initialize($ctrl);
        if (is_null($r)){
            igk_dev_wln_e(get_class($this), __FILE__.":".__LINE__ ,  $m= 'failed to initiliaze controller action ... ');
            throw new \IGKException($m);
        }
        $r->setup();
        $b = $this->getActionProcessor();
        if (is_string($b)) {
            if (!class_exists($b)) {
                return false;
            }
            $cargs = [$this];
            $b = new $b(...$cargs);
        }
        $this->m_verb = $verb;
        $this->m_user = $user;
        if ($args && !$this->checkMethodExists($args[0]) && ($em = $this->defaultEntryMethod)){
            array_unshift($args, $em);
        }
     
        return self::HandleActions($fname, $b, $args, $exit, $flag);
    }
    /**
    * Checks Method Exists.
    * @param string $m
    * @param ?string $topVerb
    * @return bool
    */
    protected function checkMethodExists(string $m, ?string $topVerb=null){
        $p = $m = ActionHelper::SanitizeMethodName($m);
        $c_verb = $topVerb ?? $this->m_verb;
        $verb = null;
        $tab = [$m];
        if (false!== ($ipos = stripos($p, '_', 0))){
            $verb = substr($m, $ipos+1);
            if (in_array(strtoupper($verb), explode('|', Route::SUPPORT_VERBS))){
                $tab[] = substr($m, 0, $ipos);
            }
        } 
        if (is_null($topVerb) && ((is_null($verb) && $c_verb) || ($c_verb && ($c_verb!= $verb)))){
            $tab[] = $m.'_'.strtolower($c_verb);      
        }
        foreach($tab as $m){
            if (method_exists($this, $m))
                return true;
        }
        return false;
    }
    /**
     * invoke actions 
     * @param mixed $name 
     * @param mixed $arguments 
     * @return mixed 
     * @throws IGKException 
     * @throws ArgumentTypeNotValidException 
     * @throws ReflectionException 
     * @throws ActionNotFoundException 
     */
    public function __call($name, $arguments)
    {
        // + : -----------------------------------------
        // + : fallback to index if numeric name is call 
        // + : -----------------------------------------
        $_invoke_dispatched = & self::DispatchedCall();
        if (is_null($_invoke_dispatched)){
            $_invoke_dispatched = [];
        }
        $verb = $this->m_verb; 
        if (is_numeric($name)) {
            array_unshift($arguments, $name);
            $name = $this->defaultEntryMethod;           
            if (($verb && method_exists($this, $fc=$name."_".$verb)) || method_exists($this, $fc = $name)) {
                $rf = new ReflectionMethod($this, $fc);
                $arguments = Dispatcher::GetInjectArgs($rf, $arguments);
                return $this->$fc(...$arguments);
            }
        }
        if ($fc = \IGK\System\Actions\Services\MacrosServices::GetFunc($name)) {
            return $fc(...$arguments);
        }
        // + |-------------------------------------------
        // + | handle fetch request header
        // + |
        $this->fetchRequestHeader(Request::getInstance());
        if ($fc = igk_getv($this->defineHandle, $name)) {
            if (method_exists($this, $fc)) {
                return $this->$fc(...$arguments);
            }
        }
        if ($verb && (method_exists($this, $fc = $name . "_" . $verb) || method_exists($this, $fc = $name))) {
            return $this->_dispatchAndInvoke($fc, $arguments);       
        } else if ($verb == "options") {
            \IGK\System\Http\Helper\Response::OptionResponse();
        }
        if ($name != $this->defaultEntryMethod){
            // + | dispatch to default view args method 
            array_unshift($arguments, $name);
            $name = $this->defaultEntryMethod;
            if (($verb && method_exists($this, $fc=$name."_".$verb)) || method_exists($this, $fc = $name)) {
                if (isset($_invoke_dispatched[$fc])){
                    igk_environment()->isDev() && igk_trace();
                    igk_die(sprintf('action already dispatched ... [%s]', $fc));
                }
                $_invoke_dispatched[$fc] = 1;
                $rf = new ReflectionMethod($this, $fc);
                $arguments = Dispatcher::GetInjectArgs($rf, $arguments);
                return $this->$fc(...$arguments);
            }
        }
        $this->_handleMethodNotFound($name);
        return false;
    }
    /**
    * Handle method not found.
    * @param mixed $name
    */
    protected function _handleMethodNotFound($name){
        if ($this->throwActionNotFound) {
            throw new ActionNotFoundException(sprintf("[%s]->%s(...)", get_class($this), $name));
        }
    }
    /**
    * auto generate doc.
    * @return string|object classname or IActionProcessor Object
    */
    protected function getActionProcessor()
    {
        return IGK\Actions\Dispatcher::class;
    }
    /**
     * get controller
     * @return BaseController 
     */
    public function getController()
    {
        return $this->ctrl;
    }
    /**
     * get current user profile
     * @return ?object session user profile
     */
    protected function currentUser(){
        return $this->getController()->getUser();
    }
    /**
    * auto generate doc.
    * @return void
    */
    protected function currentUserProfile(){
        return $this->getController()->getUserProfile();
    }
    /**
    * .destructor
    * @param mixed $n
    */
    public function __get($n)
    {
        if (method_exists($this, $fc = "get" . $n)) {
            return $this->$fc();
        }
        return null;
    }
    /**
    * auto generate doc.
    * @param mixed $viewname
    * @param mixed $arrayList
    * @param mixed $params
    * @param ?bool|int $exit
    * @param int $flag extra flag
    * @return mixed
    */
    public static function HandleActions($viewname, $arrayList, $params, $exit = 1, $flag = 0)
    {
        igk_set_env(IGKEnvironment::VIEW_HANDLE_ACTIONS, array("v" => $viewname, "list" => $arrayList, "args" => $params));
        $b = 0;
        if (is_string($arrayList)) {
            if (class_exists($arrayList)) {
                $arrayList = new $arrayList();
            } else {
                igk_die("not allowed view action handler");
            }
        }
        if (is_array($arrayList)) {
            foreach ($arrayList as $k => $v) {
                igk_view_reg_action($viewname, $k, $v);
            }
            igk_do_response($b = igk_view_handle_action($viewname, $params));
        } else if (is_object($arrayList)) {
            $b = self::HandleObjAction($viewname, $arrayList, $params, $exit, $flag);
        }
        igk_set_env(IGKEnvironment::VIEW_HANDLE_ACTIONS, null);
        if ($b && $exit) {
            $c = igk_get_current_base_ctrl();
            if ($c)
                $c->regSystemVars(null);
            igk_exit();
        }
        return $b;
    }
    /**
     * determine if handling response 
     * @param mixed $response 
     * @return bool 
     * @throws IGKException 
     */
    protected function _handleResponse($response): bool
    {
        // + | --------------------------------------------------------------------
        // + | by default in ajx context and not null 
        // + |
        return ((igk_is_ajx_demand() || igk_server()->accept('json')) && !is_null($response) && $this->handleExit) 
        || ($response instanceof RequestResponse) || (function(Request $request){
            $q = $request->getQueryInfo()->query_options;
            if ($q && (igk_getv($q, 'fmt'))){
                return true;
            }
            return false;
        })(Request::getInstance());
    }
    /**
     * Handle action
     * @param string $fname 
     * @param mixed $object target
     * @param array $params parameters
     * @param int $exit stop after execution
     * @param int $flag flag use
     * @return mixed 
     * @throws IGKException 
     */
    public static function HandleObjAction(string $fname, $object, array $params = [], $exit = 1, $flag = 0)
    {
                    
        // + | -------------------------------------------------------------
        // + | handle object action
        $actionMethod = "";
        $v_env = igk_environment();
        $redirect_status = igk_server()->REDIRECT_STATUS;
        $v_host = null;
        if ($redirect_status && ($redirect_status != 200)) {
            $actionMethod = self::FAILED_STATUS;
            array_unshift($params, 0, igk_server()->REDIRECT_STATUS);
        } else {
            // + | -------------------------------------------------------------
            // + |  sanitize action name                 
            $actionMethod = ActionHelper::SanitizeMethodName(igk_getv($params, 0));
        }
        if (!empty($actionMethod)) {
            $args = array_slice($params, 1);
            $v_env->set(IGKEnvironment::VIEW_CURRENT_ACTION, $actionMethod);
            $v_env->set(IGKEnvironment::VIEW_CURRENT_VIEW_NAME, $fname);
            $v_env->set(IGKEnvironment::VIEW_ACTION_PARAMS, $args);
            $verbs = ['']; 
            $skip_check = false; 
            $v_host = $object instanceof IActionProcessor ? $object->getHost() : null;
            $v_is_dispatcher = $object instanceof Dispatcher;
            if ($v_is_dispatcher){
                $skip_check = $object->skipVerbCheck($actionMethod);
            }
            try {
                if ($verb = igk_server()->REQUEST_METHOD) {
                    if (!$skip_check && preg_match("/(.)_(" . Route::SUPPORT_VERBS . ")$/i", $actionMethod)
                    ) {
                        throw new NotAllowedRequestException(null, "blf_explicit_verb: explicit verbs not allowed missmatch");
                    }
                    $verbs[] = '_'.strtolower($verb);
                }
                $_is_middelwire = $object instanceof MiddlewireActionBase;
                if ($_is_middelwire) {
                    $c =  $object->__call($actionMethod, $args);
                } else {
                    // + | target host 
                    $v_thost = $v_host ?? $object; 
                    $baseActionName = $actionMethod;
                    while(count($verbs)>0){
                        $c = array_pop($verbs);
                        if (method_exists($v_thost, $fc = $actionMethod.$c)) {
                            $actionMethod = $fc;
                            ActionHelper::BindRequestArgs($v_thost, $actionMethod, $args);
                            break;
                        }
                    }
                    if ($verb && (strtolower($verb) == 'options') && ((strrpos(strtolower($actionMethod), "_options")===false))){
                        if ($v_host instanceof HeaderOptionResponseTrait){
                            $v_host->optionResponse();
                        }else {
                            \IGK\System\Http\Helper\Response::OptionResponse();
                        } 
                    }
                    if ($v_is_dispatcher){
                        $object->setBaseActionName($baseActionName);
                        $c = $object->invoke($actionMethod, ...$args);
                    } else {
                        $c = call_user_func_array([$object, $actionMethod], $args);
                    }
                }
                // + | bind action response
                $object->getController()->{ControllerEnvParams::ActionViewResponse} = $c;
                // + | --------------------------------------------------------------------
                // + | FORCE REDIRECTION BEFORE RENDER
                // + |
                if ($v_host && !empty($v_host->redirect)){ 
                    igk_navto($v_host->redirect);
                }
                // + | --------------------------------------------------------------------
                // + | CHECK EXIT FOR DO RESPONSE   
                // + |      
                $v_host->handleExit = $exit; 
                if ($exit || ($v_host->_handleResponse($c))) { 
                    if (is_array($c) && !key_exists(Request::ARRAY_RESPONSE_CODE, $c)){
                        $c[Request::ARRAY_RESPONSE_CODE] = $v_host->status ?? RequestResponseCode::Ok;
                    }
                    return igk_do_response($c);
                }
            } catch (IGK\System\Http\RequestException $ex) {
                if ($ex->handle()) {
                    igk_exit();
                }
                throw new IGKException($ex->getMessage(), $ex->getCode(), $ex);
            } catch (Throwable $ex) {
                if ($v_host && ($v_host instanceof static)){
                    $v_host->_handleThrowable($ex);
                }
                header('Status: 501');
                igk_dev_wln_e(__FILE__.":".__LINE__ , 
                'error: ', $ex->getMessage(),
                'code:' . $ex->getCode(), 
                $ex->getFile().':'.$ex->getLine(),
                'is host ',  $v_host ,
                'lastQuery:'. SysDbController::ctrl()->getDataAdapter()->getLastQuery() );
                throw new IGKException($ex->getMessage(), $ex->getCode(), $ex);
            }
            return $c;
        }
    }
    /**
    * auto generate doc.
    * @param Throwable $ex
    * @return false
    */
    protected function _handleThrowable(Throwable $ex){
        return false;
    }
    /**
    * auto generate doc.
    * @param mixed $code
    * @param mixed ...$params
    * @return mixed|void
    */
    protected function handleError($code, ...$params)
    {
        $c = $this->getController();
        if ($c && ($f = $c::getErrorViewFile($code)) && igk_io_file_exists($f)) {
            return $c::viewError($code);
        } 
        igk_dev_wln_e(__FILE__ . ":" . __LINE__,  "No handle error: ", compact("code", "f", "params"));
    }
    /**
    * get notify controller list
    * @param ?string $notifykey
    * @throws IGKException
    * @return mixed
    */
    protected function get_notify(?string $notifykey = null)
    {
        $notkey = $notifykey ?? $this->getController()->notifyKey($this->notify_name);
        return igk_notifyctrl($notkey);
    }
    /**
     * assert notify
     * @param mixed $result condition
     * @param mixed $success 
     * @param mixed $danger 
     * @return mixed 
     * @throws IGKException 
     */
    protected function assert_notify($result, $success, $danger)
    {
        if ($result) {
            $this->notify_success($success);
        } else {
            $this->notify_danger($danger);
        }
        return $result;
    }
    /**
    * Notifies danger.
    * @param mixed $msg
    * @param null|string $target_name
    */
    protected function notify_danger($msg, ?string $target_name = null)
    {
        $this->get_notify($target_name)->danger($msg);
    }
    /**
    * Notifies success.
    * @param mixed $msg
    * @param null|string $target_name
    */
    protected function notify_success($msg, ?string $target_name = null)
    {
        $this->get_notify($target_name)->success($msg);
    }
     /**
     * retrieve base uri attached to this controller's action 
     * @return string 
     */
    protected function getActionUri(){
        $action_ns = igk_uri($this->getController()->getEntryNamespace().'/'. EntryClassResolution::Actions);
        $uri = '@/'.lcfirst(ltrim(igk_str_rm_start( igk_str_rm_last($uri = igk_uri(static::class), 
            EntryClassResolution::ActionClassSuffix), $action_ns), '/'));
        $g = $this->getController()::uri($uri);           
        return $g;
    }
    /**
     * index action entry point
     * @return void|mixed|IResponse|null 
     */
    public function index()
    {
    }
}