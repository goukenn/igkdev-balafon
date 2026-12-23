<?php
// @author: C.A.D. BONDJE DOUE
// @filename: Pagination.php
// @date: 20220803 13:48:55
// @desc: 
namespace IGK\System\WinUI;
use Exception;
use IGK\Helper\UriHelper; 
use IGKException;
use function igk_resources_gets as __;

/**
* Pagination.
* @package IGK\System\WinUI
*/
class Pagination{
    /**
     * selected pan
     * @var int 
     */
    var $total; 
    /**
     * count data
     * @var mixed
     */
    var $count;
    /**
     * current page
     * @var mixed
     */
    var $page; 
    /**
     * shits selction 
     * @var int
     */
    var $shift;
    /**
     * pagination type
     * @var mixed
     */
    var $type; 
    /**
     * default css class 
     * @var string
     */
    var $className = "igk-pagination";
    /**
    * Property: page query.
    * @var mixed
    */
    var $pageQuery;
    /**
    * auto generate doc.
    * @param int $itemPerPage
    * @param int $total
    * @param string $p request page field
    * @param mixed $default_page
    * @param mixed $shift
    * @return void
    */
    public function __construct(int $itemPerPage, int $total, $p="p", $default_page=1, $shift=1)
    {
        if (!$default_page){
            $default_page = 1;
        }
        if ($shift<1){
            throw new Exception("shift must be greather or equal to one");
        }
        $page = igk_getr($p, $default_page);
        if ($page <= 0){
            throw new Exception("page no allowed");
        }
        $this->total = $total;
        $this->count = $itemPerPage;
        $this->shift = $shift;
        $this->pageQuery = $p;
        $this->page = $page;
    }
    /**
    * generate list
    * @param mixed $ajx
    * @param mixed $request_uri
    * @throws IGKException
    * @return mixed|object
    */
    public function list($ajx=0, $request_uri = null){ 
        $total = floor($this->total/$this->count)+1;
        $n = igk_create_node("ul");
        $n["class"] = $this->className;
        $min = max($this->page - $this->shift, 1);
        $max = min($this->page + $this->shift + 1, $total);
        $l = ($this->shift * 2) - ($max - $min);
        if ($l>0){
            $max = min($max+$l,  $total);
            $min = max($min-$l, 1);
        }
        $request_uri = $request_uri ?? igk_io_request_uri();
        $query = UriHelper::GetQueryTab($request_uri);
        $request_uri = explode("?", $request_uri)[0];
        if (empty($query)){
            $q = "?".$this->pageQuery."=";
        }else{
            unset($query[$this->pageQuery]);
            $q = "?";
            if(!empty($s = http_build_query($query))){
                $q .= $s."&";
            }
            $q .= $this->pageQuery."=";
        }
        $query[$this->pageQuery] = 0;
        $u = $request_uri.$q;
        $this->_prefix($n , $u, $total, $ajx);
        for($i = $min; $i<= $max; $i++){
            $li = $n->li();
            $bu = $u.$i;
            $a = null;
            $a = $ajx ? $li->ajxa($bu) : $li->a($bu);
            $a->setContent($i);
            if ($i==$this->page){
                $li->setClass("+igk-active");
            }            
        }
        $this->_postfix($n, $u,   $total , $ajx);
        return $n;
    }
    /**
    * Geta.
    * @param mixed $n
    * @param mixed $ajx
    * @param mixed $param
    */
    function _geta($n, $ajx, $param){
        if ($ajx){
            return $n->ajxa($param);
        }
        return $n->a($param);
    }
    /**
    * auto generate doc.
    * @param mixed $n
    * @param mixed $u
    * @param mixed $total
    * @param mixed $ajx
    * @return mixed
    */
    private function _prefix($n, $u, $total, $ajx=0 ){
        $link = "#";
        switch($this->type){
            default:        
            $li = $n->li();
            $li->setClass("pagination-group");
            $this->_geta($li, $ajx, $u."1")->Content = __("First");
                $li = $n->li();
                $li->setClass("pagination-group pagination-group-end");
                $this->_geta($li, $ajx, $u. ($this->page-1))->setClass([
                    "disable"=>$this->page<=1
                ])->Content = __("Prev");      
            break;
        }
    }
    /**
    * auto generate doc.
    * @param mixed $n
    * @param mixed $u
    * @param mixed $total
    * @param mixed $ajx
    * @return mixed
    */
    private function _postfix($n, $u, $total, $ajx){
        $next = min($this->page+1, $total);
        switch($this->type){
            default:        
            $li = $n->li();
            $this->_geta($li, $ajx, $u.$next)->Content = __("Next");
            $li = $n->li();
            $this->_geta($li, $ajx, $u.$total)->Content = __("Last");
            break;
        }
    }
    /**
    * Returns Limit.
    */
    public function getLimit(){     
        $p = $this->page - 1;   
        return implode(",", [($p * $this->count),  
            $this->count
            ]);
    }
}