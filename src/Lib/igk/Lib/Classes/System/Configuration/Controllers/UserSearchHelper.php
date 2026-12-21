<?php
// @author: C.A.D. BONDJE DOUE
// @filename: UserSearchHelper.php
// @desc: user search shared by the configuration pages (user's group, check authorization):
//        the user list is never fully loaded, the page searches it (2 characters min., 20 results max.)
namespace IGK\System\Configuration\Controllers;

use IGK\Models\Users;
use function igk_resources_gets as __;

/**
 * search users for a select field filled on demand
 * @package IGK\System\Configuration\Controllers
 */
abstract class UserSearchHelper{
    /**
     * minimum length of the searched text
     */
    const MIN_LENGTH = 2;
    /**
     * maximum number of results
     */
    const MAX_RESULTS = 20;
    /**
     * text shown for a user: "First Last (login)" or the login
     * @param mixed $u user row
     * @return string
     */
    public static function Display($u): string{
        // + | display name and full name may differ: show both, so the user is found by either
        $name = trim(igk_getv($u, "clFirstName")." ".igk_getv($u, "clLastName"));
        $disp = trim(igk_getv($u, "clDisplay") ?? "");
        $parts = array_values(array_unique(array_filter([$disp, $name])));
        $fn = implode(" - ", $parts);
        return empty($fn) ? $u->clLogin : sprintf("%s (%s)", $fn, $u->clLogin);
    }
    /**
     * search users by first name, last name or login
     * @param string $q searched text
     * @param array $exclude user ids to skip ([id=>1])
     * @param int $max maximum number of results
     * @return array [['i'=>id, 't'=>display], ...]
     */
    public static function Search(string $q, array $exclude = [], int $max = self::MAX_RESULTS): array{
        $q = trim($q);
        $out = [];
        if (strlen($q) < self::MIN_LENGTH){
            return $out;
        }
        $like = "%".str_replace(["%", "_"], ["\\%", "\\_"], $q)."%";
        $users = Users::select_all([(object)[
            "operand"=>"OR",
            "conditions"=>[
                "@@clFirstName"=>$like,
                "@@clLastName"=>$like,
                "@@clLogin"=>$like,
            ]
        ]], [
            "OrderBy"=>["clFirstName|Asc", "clLastName|Asc"],
            "Limit"=>$max + count($exclude),
        ]);
        if ($users) foreach ($users as $u){
            if (isset($exclude[$u->clId])){
                continue;
            }
            $out[] = ["i"=>$u->clId, "t"=>self::Display($u)];
            if (count($out) >= $max){
                break;
            }
        }
        return $out;
    }
    /**
     * fields definition of the search box and of the user select
     * @param string $userField name of the user select
     * @return array fields for ->fields()
     */
    public static function Fields(string $userField = "user"): array{
        return [
            "q"=>["type"=>"text", "label_text"=>__("Search a user"), "attribs"=>[
                "placeholder"=>__("Search a user (name, login) - 2 characters min."),
                "autocomplete"=>"off",
                "role"=>"searchbox",
                "enterkeyhint"=>"search",
            ]],
            $userField=>["type"=>"select", "label_text"=>__("User"), "data"=>[
                ["i"=>"", "t"=>__("Type at least 2 characters")]
            ], "attribs"=>["required"=>1]],
        ];
    }
    /**
     * script that fills the user select from the search box
     * @param string $formId id of the form
     * @param string $searchUri uri returning the json result of Search()
     * @param string $userField name of the user select
     * @param null|string $paramField name of a field sent with the search (as its own name), the search is run again when it changes
     * @return string
     */
    public static function Script(string $formId, string $searchUri, string $userField = "user", ?string $paramField = null): string{
        $js_fid = json_encode($formId);
        $js_uri = json_encode($searchUri);
        $js_user = json_encode($userField);
        $js_param = json_encode($paramField);
        $js_none = json_encode(__("No user found"));
        $js_min = json_encode(__("Type at least 2 characters"));
        $min = self::MIN_LENGTH;
        return <<<JS
(function(){
    const frm = document.getElementById({$js_fid});
    if (!frm) return;
    const q = frm.querySelector('[name="q"]'), sl = frm.querySelector('select[name=' + JSON.stringify({$js_user}) + ']'),
        pn = {$js_param}, p = pn ? frm.querySelector('[name=' + JSON.stringify(pn) + ']') : null;
    if (!q || !sl) return;
    let tm = 0, seq = 0;
    function fill(items, empty){
        sl.innerHTML = '';
        const o = document.createElement('option');
        o.value = ''; o.textContent = items.length ? '---' : empty;
        sl.appendChild(o);
        items.forEach(function(i){
            const e = document.createElement('option');
            e.value = (i.i === undefined || i.i === null) ? '' : i.i; e.textContent = i.t;
            sl.appendChild(e);
        });
        if (items.length == 1) sl.value = items[0].i;
        sl.dispatchEvent(new Event('change', {bubbles: true}));
    }
    function search(){
        const v = q.value.trim();
        if (v.length < {$min}){ fill([], {$js_min}); return; }
        const n = ++seq;
        let u = {$js_uri} + '&q=' + encodeURIComponent(v);
        if (p) u += '&' + encodeURIComponent(pn) + '=' + encodeURIComponent(p.value);
        igk.ajx.get(u, null, function(xhr){
            if (!this.isReady() || (n != seq)) return;
            let d = [];
            try { d = JSON.parse(xhr.responseText); } catch(e){ }
            fill(Array.isArray(d) ? d : [], {$js_none});
        });
    }
    function delayed(){ clearTimeout(tm); tm = setTimeout(search, 300); }
    q.addEventListener('input', delayed);
    q.addEventListener('keydown', function(e){ if (e.key == 'Enter'){ e.preventDefault(); search(); } });
    if (p) p.addEventListener('change', search);
})();
JS;
    }
}
