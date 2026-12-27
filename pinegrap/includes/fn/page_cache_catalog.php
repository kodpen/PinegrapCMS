<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The "Back" button of the classic catalog and product pages on a page the
 * page cache may keep. Drawn as ever, each item link names a line of the
 * visitor's own list of addresses (previous_url_id, generate_url_id()), so
 * no copy could be shared and no product opened from the catalog came from
 * one. While the forms of kept pages are on, a visitor who is not signed in
 * gets plain links and a hidden button; the page's script keeps in the
 * browser tab which catalog page led to which address, and shows the button
 * where it knows one.
 *
 * Loaded on demand (the classic catalog and product page).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_forms.php');

// What stands for the list's line, and for the button's address, until the
// page is drawn.
define('PG_CATALOG_BACK_ID', 'pg-back');
define('PG_CATALOG_BACK_URL', '#pg-catalog-back');

/**
 * The value of previous_url_id in the page's links.
 *
 * @return int|string
 */
function pg_catalog_back_id()
{
    return pg_form_values_for_visitor() ? PG_CATALOG_BACK_ID : generate_url_id();
}

/**
 * The address of the "Back" button; '' for a page nobody was led to. An id
 * sent as a list is no id.
 *
 * @return string
 */
function pg_catalog_back_url()
{
    $id = $_GET['previous_url_id'] ?? null;

    if (is_string($id) && isset($_SESSION['software']['urls'][$id])) {
        return (string) $_SESSION['software']['urls'][$id];
    }

    return pg_form_values_for_visitor() ? PG_CATALOG_BACK_URL : '';
}

/**
 * The drawn catalog or product page with plain links and a hidden button, and
 * its script; nothing drawn (the shop is off), or drawn the other way, comes
 * back as it is.
 *
 * @param string $html
 * @return string
 */
function pg_catalog_back_drawn($html)
{
    return (((string) $html !== '') && pg_form_values_for_visitor()) ? pg_catalog_back_plain((string) $html) . pg_catalog_back_script() : $html;
}

/**
 * Takes the stand-ins out: a link loses the parameter and is marked
 * data-pg-catalog-link, the button is hidden without an address. Pure.
 *
 * @param string $html
 * @return string
 */
function pg_catalog_back_plain($html)
{
    $html = preg_replace_callback(
        '~\shref="([^"]*?)(\?|&(?:amp;)?)previous_url_id=' . PG_CATALOG_BACK_ID . '(&(?:amp;)?[^"]*)?"~',
        function ($match) {
            $rest = $match[3] ?? '';

            if (($rest !== '') && ($match[2] === '?')) {
                $rest = '?' . preg_replace('~^&(?:amp;)?~', '', $rest);
            }

            return ' href="' . $match[1] . $rest . '" data-pg-catalog-link';
        },
        $html);

    return str_replace(' href="' . PG_CATALOG_BACK_URL . '"', ' href="" hidden data-pg-catalog-back', $html);
}

/**
 * The page's script. A followed link is kept with the address it was on, the
 * last fifty of a tab; a button whose page was reached that way gets that
 * address, a path of this site, and is shown. A theme's display rule never
 * shows a hidden one.
 *
 * @return string
 */
function pg_catalog_back_script()
{
    return '<style>[data-pg-catalog-back][hidden]{display:none!important}</style>'
        . '<script>(function(){var k="pg_catalog_back",w=window;if(w.pgCatalogBack)return;w.pgCatalogBack=1;'
        . 'function r(){try{var l=JSON.parse(sessionStorage.getItem(k));return Array.isArray(l)?l:[];}catch(e){return [];}}'
        . 'document.addEventListener("click",function(e){var a=e.target.closest?e.target.closest("a[data-pg-catalog-link]"):null;if(!a)return;'
        . 'var l=r().filter(function(x){return x[0]!==a.pathname;});l.push([a.pathname,location.pathname+location.search]);'
        . 'try{sessionStorage.setItem(k,JSON.stringify(l.slice(-50)));}catch(x){}},true);'
        . 'function f(){var t=r().filter(function(x){return x[0]===location.pathname;})[0],u=t?String(t[1]):"";'
        . 'if(!/^\/(?![\/\\\\])/.test(u))return;'
        . '[].forEach.call(document.querySelectorAll("[data-pg-catalog-back]"),function(b){b.setAttribute("href",u);b.hidden=false;});}'
        . 'if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",f);}else{f();}})();</script>';
}
