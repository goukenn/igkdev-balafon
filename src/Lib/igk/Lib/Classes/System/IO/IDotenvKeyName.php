<?php
// @author: C.A.D. BONDJE DOUE
// @file: IDotenvKeyName.php
// @date: 20261207 22:12:07
namespace IGK\System\IO;


/**
* 
* @package IGK\System\IO
* @author C.A.D. BONDJE DOUE
*/
interface IDotenvKeyName{
    function dotenvKeyName(?string $name=null):string;
}