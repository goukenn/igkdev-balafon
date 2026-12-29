<?php
// @author: C.A.D. BONDJE DOUE
// @file: PasswordSignInTest.php
// @desc: the password alone does not open the session of an account which has a code
namespace IGK\Tests\System\Security;

use IGK\System\Security\PasswordSignIn;
use IGK\Tests\BaseTestCase;

/**
 * @package IGK\Tests\System\Security
 */
class PasswordSignInTest extends BaseTestCase
{
    public function test_account_with_code_needs_it()
    {
        $this->assertTrue(PasswordSignIn::NeedsCode((object)['auth_2fa_key' => 'KEY']));
    }
    public function test_account_without_code()
    {
        $this->assertFalse(PasswordSignIn::NeedsCode((object)['auth_2fa_key' => null]));
        $this->assertFalse(PasswordSignIn::NeedsCode((object)['auth_2fa_key' => '']));
        $this->assertFalse(PasswordSignIn::NeedsCode((object)['clLogin' => 'a@local.test']));
        $this->assertFalse(PasswordSignIn::NeedsCode(null));
        $this->assertFalse(PasswordSignIn::NeedsCode(false));
    }
    public function test_reason_of_the_refusal()
    {
        $env = igk_environment();
        $env->set('connect_error', 'user not active');
        $this->assertFalse(PasswordSignIn::CodeRequired());
        $env->set('connect_error', PasswordSignIn::CODE_REQUIRED);
        $this->assertTrue(PasswordSignIn::CodeRequired());
        $env->set('connect_error', null);
        $this->assertFalse(PasswordSignIn::CodeRequired());
    }
}
