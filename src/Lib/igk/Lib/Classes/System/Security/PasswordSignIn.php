<?php
// @author: C.A.D. BONDJE DOUE
// @file: PasswordSignIn.php
// @desc: rule of the password sign-in of the core
namespace IGK\System\Security;

/**
 * The password alone never opens the session of an account which has an authenticator code. The rule is applied by
 * `UsersConfigurationController::connect()`, hence by every `$ctrl->login($login, $password)`.
 * A project which asks for the code checks the password with `checkLogin()`, which opens no session, then the code, and
 * calls `$ctrl->login($user)` with the user model.
 * @package IGK\System\Security
 */
abstract class PasswordSignIn
{
    /** value of the environment key `connect_error` when the password is right but a code is needed */
    const CODE_REQUIRED = 'authenticator code required';

    /**
     * does this account need more than its password
     * @param mixed $user row or model of the users table
     */
    public static function NeedsCode($user): bool
    {
        return is_object($user) && !empty($user->auth_2fa_key);
    }

    /** was the last sign-in of this request refused because the account needs its code */
    public static function CodeRequired(): bool
    {
        return igk_environment()->get('connect_error') === self::CODE_REQUIRED;
    }
}
