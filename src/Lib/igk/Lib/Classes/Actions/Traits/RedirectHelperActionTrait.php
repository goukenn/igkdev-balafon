<?php
// @author: C.A.D. BONDJE DOUE
// @file: RedirectHelperActionTrait.php
// @date: 20221118 01:35:40
namespace IGK\Actions\Traits;

use IGKAccordeonHtmlItemCtrl;
use IGKActionBase;

/**
 * auto generate doc.
 * @package IGK\Actions\Traits
 */
trait RedirectHelperActionTrait
{
    /**
     * Path to redirect.
     * @var bool|false
     */
    var $redirect = false;
    /**
     * Path to redirect coder.
     * @var mixed
     */
    var $redirectCode;
    /**
     * set the redirect
     * @param string $path
     * @param ?int $code
     * @return void
     */
    protected function redirectTo(?string $path = null, ?int $code = 301)
    {
        if ($this instanceof IGKActionBase) {
            $ctrl = $this->getController();
            $this->redirect = $ctrl->uri($path);
            $this->redirectCode = $code;
        }
    }
}
