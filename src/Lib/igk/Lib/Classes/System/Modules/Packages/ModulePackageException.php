<?php
// @author: C.A.D. BONDJE DOUE
// @file: ModulePackageException.php
// @date: 20261211
// @desc: refusal of a module operation, with a message that the page can translate
namespace IGK\System\Modules\Packages;

/**
 * The message is a language key ({0}, {1}... are replaced by $args).
 */
class ModulePackageException extends \RuntimeException
{
    /** @var string[] */
    public $args;

    public function __construct(string $key, string ...$args)
    {
        parent::__construct($key);
        $this->args = $args;
    }
}
