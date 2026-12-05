<?php
// @author: C.A.D. BONDJE DOUE
// @file: QueryArgs.php
// @date: 20261128 18:07:08
namespace IGK\Core\Http;


/**
* list system query argument constant 
* @package IGK\Core\Http
* @author C.A.D. BONDJE DOUE
*/
abstract class QueryArgs{
    const VIEW = 'v';
    const FUNCTION = 'f';
    const CONTROLLER = 'c';
    const REDIRECT = 'redirect';
}