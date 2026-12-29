<?php
// @author: C.A.D. BONDJE DOUE
// @file: AdminDashboardLoginTrait.php
// @date: 20230617 13:50:29
namespace IGK\Actions\Traits;
use IGK\System\Http\Request;
use IGK\System\Security\PasswordSignIn;
use IGKException;
use function igk_resources_gets as __;

/**
* auto generate doc.
* @package IGK\Actions\Traits
*/
trait AdminDashboardLoginTrait{
    #region login - logout request
    /**
    * Logout get.
    */
    public function logout_get(){
        $this->getController()->logout(); 
    }
    /**
     * login for admin dash board 
     * @param Request $request 
     * @return bool 
     * @throws IGKException 
     */
    public function login_post(Request $request){ 
        $notkey = $this->baseActionName ?? 'login';      
        $ctrl = $this->getController();
        $data = $errors = null;  
        if (!$this->getUser()){        
            if ($this->getValidator()->validate($_REQUEST, [
                'login'=>$request->getContentSecurity('LoginAccess'),          
                'password'=>$request->getContentSecurity('Password'),
            ]
            ,null,null, $data, $errors))
            {
                if ($ctrl->login($data->login, $data->password, false)){ 
                    $ctrl->setEnvParam('dashboard:login', 1);
                    return true;
                }else if (PasswordSignIn::CodeRequired()){
                    $this->notify_danger(__('This account signs in with its authenticator code: sign in from a page which asks for it.'), $notkey);
                }else{
                    $this->notify_danger(__('Wrong login or password.'), $notkey);
                }
            } else if ($errors){
                // the details of the validation are not readable, and would describe the expected password
                $this->notify_danger(__('Wrong login or password.'), $notkey);
            }
        }
        return false;
    }
    #endregion 
}