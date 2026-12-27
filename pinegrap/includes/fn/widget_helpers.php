<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: the small questions about widgets that screens,
// jobs and other modules ask without drawing one. A function stands here only
// if it draws nothing and loads no file, and all it calls is here too or in a
// module functions.php loads for everybody. What draws a widget is loaded by
// pg_widget_load() (widget_load.php).
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// ============================================================================
// What a widget is, and what the page is being drawn for.
// ============================================================================

/**
 * The kind of a system widget, as the panel, the palette, a template's
 * starter and the census name it: its regionType, except a comments widget
 * in the recent mode ('mode' => 'recent'), which is 'comments_recent'. The
 * row still stores regionType 'comments', and _expand_system_widgets()
 * dispatches on that. '' for a config without a kind. Pure.
 *
 * The editor's twin is _swKindOf() in assets/js/style_designer.js.
 *
 * @param mixed $cfg system_region_config, decoded
 * @return string
 */
function pg_sw_widget_kind($cfg)
{
    if (!is_array($cfg) || !isset($cfg['regionType']) || !is_string($cfg['regionType'])) {
        return '';
    }

    if (($cfg['regionType'] === 'comments') && isset($cfg['mode']) && ($cfg['mode'] === 'recent')) {
        return 'comments_recent';
    }

    return $cfg['regionType'];
}

/**
 * What the page is being drawn for, as the system widgets need to know it.
 *
 * get_page_content() sets 'email' for its whole render (true when the page is
 * the body of an e-mail), and around its widget pass adds 'page_id' and the
 * dynamic properties the sender passed with it - 'form_id' for a form's
 * confirmation or notification, 'order_id' for an order receipt, 'comment_id'
 * for a comment e-mail whose page places a comments widget (mail.php). A
 * widget on an e-mail page has no address to read ?r= or ?order_id= from, and
 * the recipient is chosen by the server, so the checks that keep a visitor to
 * their own records do not apply there. The comments widget draws only the
 * comment named, for nobody. 'page_id' is the page being drawn: a widget
 * whose data is the page's own (the comments widget's thread) reads it here,
 * never through _pg_sw_current_page_id(), which is 0 on the live home page,
 * in e-mails and in the search index, and is cached for the whole request.
 * Pass an array to set (the previous context comes back, for restoring); pass
 * nothing to read.
 *
 * @param array|null $set
 * @return array
 */
function pg_sw_render_context($set = null)
{
    static $ctx = array();
    if (is_array($set)) {
        $old = $ctx;
        $ctx = $set;
        return $old;
    }
    return $ctx;
}

// The page the widget is drawn on, as the handler needs it in page_id: the
// page being drawn, else the one the address names.
function _pg_sa_page_id()
{
    $ctx = pg_sw_render_context();
    if (!empty($ctx['page_id'])) return (int)$ctx['page_id'];
    if (isset($_GET['page']) && is_string($_GET['page']) && $_GET['page'] !== '') {
        $id = (int)db_value("SELECT page_id FROM page WHERE page_name = '" . e($_GET['page']) . "' LIMIT 1");
        if ($id > 0) return $id;
    }
    return (int)pg_rendered_page();
}

// The site feature a system widget kind needs, when it is switched off now:
// 'calendars' (Calendars in Features) for the calendar widgets, 'ecommerce'
// (the shop) for the catalog listing, the product page and Favourites; ''
// when the widget may draw. A widget whose feature is off draws nothing on
// the site, so a visitor never meets a calendar picker or an "Add to cart"
// button that leads nowhere; the canvas fades the widget instead (_sdWidgetFeatureOff() in
// style_designer.src.js, the twin to keep in step). $features overrides the
// site's switches: array('calendars' => bool, 'ecommerce' => bool).
function pg_sw_feature_off($region_type, $features = null)
{
    $needs = array(
        'calendar_view'       => 'calendars',
        'calendar_event_view' => 'calendars',
        'catalog_listing'     => 'ecommerce',
        'catalog_item_view'   => 'ecommerce',
        'wishlist'            => 'ecommerce',
    );
    if (!is_string($region_type) || !isset($needs[$region_type])) return '';
    if (!is_array($features)) {
        $features = array(
            'calendars' => defined('CALENDARS') && CALENDARS,
            'ecommerce' => defined('ECOMMERCE') && ECOMMERCE,
        );
    }
    $feature = $needs[$region_type];
    return empty($features[$feature]) ? $feature : '';
}

// Whether a tree node is a list: a loop_area whose props.source is a
// non-empty string. An unknown source is still a list (it draws nothing),
// never the main loop.
function pg_sw_list_is_sourced($node)
{
    return is_array($node) && isset($node['type']) && $node['type'] === 'loop_area'
        && isset($node['props']) && is_array($node['props'])
        && isset($node['props']['source']) && is_string($node['props']['source']) && $node['props']['source'] !== '';
}

// The error being shown in this request: its message (as output_error()
// received it, HTML allowed) and its response code. Called with arguments by
// output_error(), without by the renderer. null until an error happened.
function pg_sw_error_context($message = null, $code = null)
{
    static $stored = null;
    if ($message !== null || $code !== null) {
        $stored = array(
            'message' => is_scalar($message) ? (string)$message : '',
            'code'    => (int)$code,
        );
    }
    return $stored;
}

// ============================================================================
// The widgets a page holds, and the pages a widget stands on.
// ============================================================================

// The system widgets placed on a page, in tree order: [['id' => sid,
// 'cfg' => system_region_config]]. Read from the page's own layout tree (the
// style's, for a page saved before the multi-page editor), so a widget that
// sits in the design library but not on the page does not count.
function pg_sw_page_widgets($page_id)
{
    static $cache = array();
    $page_id = (int)$page_id;
    if ($page_id <= 0) return array();
    if (isset($cache[$page_id])) return $cache[$page_id];
    $cache[$page_id] = array();

    $tree = json_decode((string)pg_page_tree_json($page_id), true);
    if (!is_array($tree)) return array();

    $sids = array();
    $find = function ($n) use (&$find, &$sids) {
        if (!is_array($n)) return;
        if (isset($n['type']) && $n['type'] === 'shared_ref') {
            $sid = (int)(isset($n['props']['sharedId']) ? $n['props']['sharedId'] : 0);
            if ($sid > 0 && !in_array($sid, $sids, true)) $sids[] = $sid;
            return;
        }
        if (!empty($n['children']) && is_array($n['children'])) foreach ($n['children'] as $c) $find($c);
    };
    $find($tree);
    if (!$sids) return array();

    $rows = db_items(
        "SELECT id, system_region_config FROM shared_components
         WHERE id IN (" . implode(',', array_map('intval', $sids)) . ")
           AND system_region_config IS NOT NULL AND system_region_config != ''");
    $by_id = array();
    foreach ((array)$rows as $row) {
        $cfg = json_decode((string)$row['system_region_config'], true);
        if (is_array($cfg)) $by_id[(int)$row['id']] = $cfg;
    }
    $out = array();
    foreach ($sids as $sid) {
        if (isset($by_id[$sid])) $out[] = array('id' => $sid, 'cfg' => $by_id[$sid]);
    }
    return $cache[$page_id] = $out;
}

// The first widget of $type on the page — its config narrowed by $test when
// one is given — as ['id', 'cfg'], or null.
function pg_sw_page_widget($page_id, $type, $test = null)
{
    foreach (pg_sw_page_widgets($page_id) as $w) {
        if (!isset($w['cfg']['regionType']) || $w['cfg']['regionType'] !== $type) continue;
        if ($test !== null && !$test($w['cfg'])) continue;
        return $w;
    }
    return null;
}

// Pages that carry a widget of $type ($test narrows by config):
// [['page_id', 'page_name', 'page_title']], binned pages left out. For the
// page pickers, and for finding a companion page (the event page of a
// calendar, the detail page of a list) when none is configured. The page
// trees are read once per request (pg_sw_widget_page_index()); only the
// type's components are asked for on each call.
function pg_sw_widget_pages($type, $test = null)
{
    $rows = db_page_items(
        "SELECT id, system_region_config FROM shared_components
         WHERE system_region_config LIKE '%\"regionType\":\"" . e($type) . "\"%'");
    $sids = array();
    foreach ((array)$rows as $row) {
        $cfg = json_decode((string)$row['system_region_config'], true);
        if (!is_array($cfg) || !isset($cfg['regionType']) || $cfg['regionType'] !== $type) continue;
        if ($test !== null && !$test($cfg)) continue;
        $sid = (int)$row['id'];
        if ($sid <= 0) continue;
        $sids[] = $sid;
    }
    if (!$sids) return array();
    $index = pg_sw_widget_page_index();
    return pg_sw_pick_widget_pages($index['pages'], $index['by_sid'], $sids);
}

// Every page that is not in the recycle bin, ordered by title then name, and
// the shared component ids its tree names: array('pages' => rows,
// 'by_sid' => sid => positions in 'pages'). Built once per request: the
// sitemap asks for about twenty widget types, and a LIKE scan of every tree
// per component took seconds on a site with many components (#4459). The
// trees are read in chunks by page id and dropped once their ids are taken.
function pg_sw_widget_page_index()
{
    static $index = null;
    if ($index !== null) return $index;

    $not_binned = pg_designer_not_binned_sql('page.page_folder');
    $pages = db_items(
        "SELECT page.page_id, page.page_name, page.page_title, page.page_folder, page.page_style
         FROM page
         INNER JOIN style ON page.page_style = style.style_id
         WHERE 1 = 1" . $not_binned . "
         ORDER BY page.page_title ASC, page.page_name ASC");
    $pages = is_array($pages) ? array_values($pages) : array();
    $position = array();
    foreach ($pages as $i => $page) $position[(int)$page['page_id']] = $i;

    $by_sid = array();
    $after = 0;
    do {
        $chunk = db_items(
            "SELECT page.page_id, " . pg_page_tree_sql_expr() . " AS tree
             FROM page
             INNER JOIN style ON page.page_style = style.style_id
             WHERE page.page_id > '" . (int)$after . "'
               AND " . pg_page_tree_sql_expr() . " LIKE '%\"sharedId\":%'" . $not_binned . "
             ORDER BY page.page_id ASC
             LIMIT 100");
        $chunk = is_array($chunk) ? $chunk : array();
        foreach ($chunk as $row) {
            $page_id = (int)$row['page_id'];
            $after = $page_id;
            if (!isset($position[$page_id])) continue;
            foreach (pg_sw_tree_shared_ids((string)$row['tree']) as $sid) {
                $by_sid[$sid][] = $position[$page_id];
            }
        }
    } while (count($chunk) === 100);

    return $index = array('pages' => $pages, 'by_sid' => $by_sid);
}

// The shared component ids a layout tree's JSON names, each once, in the
// order they first appear: "sharedId":N followed by "," or "}", case
// ignored, matched as the column's LIKE '%"sharedId":N,%' /
// '%"sharedId":N}%' pair did.
function pg_sw_tree_shared_ids($json)
{
    $json = (string)$json;
    if ($json === '' || !preg_match_all('/"sharedId":([1-9][0-9]*)[,}]/i', $json, $m)) return array();
    $out = array();
    foreach ($m[1] as $sid) $out[(int)$sid] = true;
    return array_keys($out);
}

// The rows of $pages whose positions $by_sid lists under one of $sids, each
// once and in the order of $pages.
function pg_sw_pick_widget_pages(array $pages, array $by_sid, array $sids)
{
    $picked = array();
    foreach ($sids as $sid) {
        if (!isset($by_sid[$sid])) continue;
        foreach ($by_sid[$sid] as $i) $picked[(int)$i] = true;
    }
    ksort($picked);
    $out = array();
    foreach (array_keys($picked) as $i) {
        if (isset($pages[$i])) $out[] = $pages[$i];
    }
    return $out;
}

// The first of $pages (rows with 'page_folder') whose folder $can_view
// accepts, in their order; null when there is none. With $prefer_styles
// (design ids, best first; 0 is passed over), an accepted page of one of
// those designs (rows with 'page_style') comes before the others. Pure.
function pg_sw_first_viewable_page(array $pages, $can_view, array $prefer_styles = array())
{
    $open = array();
    foreach ($pages as $page) {
        if (isset($page['page_folder']) && call_user_func($can_view, (int)$page['page_folder'], (int)($page['page_id'] ?? 0))) $open[] = $page;
    }
    foreach ($prefer_styles as $style_id) {
        if ((int)$style_id <= 0) continue;
        foreach ($open as $page) {
            if (isset($page['page_style']) && (int)$page['page_style'] === (int)$style_id) return $page;
        }
    }
    return $open ? $open[0] : null;
}

// The custom form a form widget shows, from its config: custom_form_page_id,
// the older form_page_id, or the source_page name. 0 when it names none.
function pg_sw_form_widget_form_page_id($cfg)
{
    if (!is_array($cfg)) return 0;
    if (!empty($cfg['custom_form_page_id'])) return (int)$cfg['custom_form_page_id'];
    if (!empty($cfg['form_page_id'])) return (int)$cfg['form_page_id'];
    if (!empty($cfg['source_page'])) {
        return (int)db_value("SELECT page_id FROM page WHERE page_name = '" . e($cfg['source_page']) . "' LIMIT 1");
    }
    return 0;
}

// The filters a form_item_view widget holds its record to: the list widget's
// `filters` shape (pg_sw_form_list_filter_sql()). An empty list means every
// record of the form may be shown, under the access setting alone.
function pg_sw_record_view_filters($cfg)
{
    if (!is_array($cfg) || !isset($cfg['filters']) || !is_array($cfg['filters'])) return array();
    $out = array();
    foreach ($cfg['filters'] as $filter) {
        if (is_array($filter)) $out[] = $filter;
    }
    return $out;
}

// ============================================================================
// The designed page that stands in for a legacy page type.
// ============================================================================

// The system widget that stands in for each legacy page type.
function pg_sw_page_type_widgets()
{
    return array(
        'my account'            => 'my_account',
        'my account profile'    => 'account_profile',
        'email preferences'     => 'email_preferences',
        'update address book'   => 'address_book',
        'change password'       => 'change_password',
        'set password'          => 'set_password',
        'logout'                => 'logout',
        'login'                 => 'login_form',
        'forgot password'       => 'forgot_password',
        'registration entrance' => 'registration',
        'membership entrance'   => 'membership',
        'search results'        => 'search_results',
        'shopping cart'         => 'shopping_cart',
        'express order'         => 'express_order',
        'shipping address and arrival' => 'shipping_address_and_arrival',
        'shipping method'       => 'shipping_method',
        'billing information'   => 'billing_information',
        'order preview'         => 'order_preview',
        'order form'            => 'order_form',
        'folder view'           => 'folder_view',
        'photo gallery'         => 'photo_gallery',
        'affiliate sign up form' => 'affiliate_sign_up_form',
        'view order'            => 'order_view',
        'calendar view'         => 'calendar_view',
        'calendar event view'   => 'calendar_event_view',
    );
}

// The designs whose widget pages a link on the page being drawn prefers, in
// order: the design of that page, then the published design (the home
// page's). A site with two designs has an account or Favourites page in
// each, and the one of the visitor's design keeps its header and footer.
function _pg_sw_preferred_style_ids()
{
    $current_id = function_exists('_pg_sw_current_page_id') ? (int)_pg_sw_current_page_id() : 0;
    $current_style = ($current_id > 0) ? (int)db_value("SELECT page_style FROM page WHERE page_id = '" . $current_id . "' LIMIT 1") : 0;
    return array($current_style, pg_sw_home_style_id());
}

// Address of the designed page carrying the widget that stands in for
// $page_type, or '' when there is none. get_page_type_url() asks this when
// the site has no page of the legacy type, so a password reset link, a
// "back to my account" redirect or a logout lands on the designed page.
// Only a page the visitor can open counts: a design tried out as a draft
// keeps its account pages in a private folder, and a link there sent the
// visitor to the sign-in page (#4451). A guest or registration folder
// counts, as the visitor can get in. The password reset link goes out by
// e-mail to a visitor who cannot sign in, so its page must be public. Among
// the pages left, one of the design of the page asked for comes first, then
// one of the published design (the home page's).
function pg_sw_page_type_widget_url($page_type)
{
    static $cache = array();
    $page_type = (string)$page_type;
    // A Preview widget's visitor is not the request's: no cache either way.
    $preview = pg_preview_as_viewer()['preview'];
    if (!$preview && array_key_exists($page_type, $cache)) return $cache[$page_type];
    $cache[$page_type] = '';

    $map = pg_sw_page_type_widgets();
    if (!isset($map[$page_type])) return '';
    // page_tree_json arrived with the multi-page editor; before that upgrade
    // no designed page can carry a widget.
    if (function_exists('pg_multi_page_design_ready') && !pg_multi_page_design_ready()) return '';

    $pages = pg_sw_widget_pages($map[$page_type]);
    // The order receipt e-mail page carries an order view too, sits in a
    // private folder and sorts before the public order page by title.
    if ($page_type === 'view order') $pages = pg_sw_pages_without($pages, _pg_sw_order_receipt_email_page_ids());
    if (!$pages) return '';
    $anyone = ($page_type === 'set password');
    $can_view = function ($folder_id, $page_id) use ($anyone) {
        if (!$anyone && (defined('USER_LOGGED_IN') || pg_preview_as_viewer()['preview'])) return pg_preview_as_page_view_access($page_id, $folder_id, true);
        if (pg_page_is_draft($folder_id)) return false;
        $type = get_access_control_type($folder_id);
        return $anyone ? ($type === 'public') : in_array($type, array('public', 'guest', 'registration'), true);
    };
    $page = pg_sw_first_viewable_page($pages, $can_view, _pg_sw_preferred_style_ids());
    if ($page === null) return '';
    return $cache[$page_type] = (defined('PATH') ? PATH : '/') . encode_url_path((string)$page['page_name']);
}

// $pages (rows with page_id) without those whose id is in $skip_ids, in the
// same order, re-indexed.
function pg_sw_pages_without(array $pages, array $skip_ids)
{
    $skip = array();
    foreach ($skip_ids as $id) $skip[(int)$id] = true;
    $left = array();
    foreach ($pages as $page) {
        if (!isset($skip[(int)$page['page_id']])) $left[] = $page;
    }
    return $left;
}

// Ids of the pages set as an order receipt e-mail: the express order and
// order preview page rows, and the widgets' own settings (a template site
// mirrors the widget value into express_order_pages only once it renders).
function _pg_sw_order_receipt_email_page_ids()
{
    $ids = array();
    foreach (array('express_order_pages', 'order_preview_pages') as $table) {
        $rows = db_items("SELECT order_receipt_email_page_id FROM $table WHERE order_receipt_email_page_id > 0");
        foreach ((is_array($rows) ? $rows : array()) as $row) $ids[] = (int)$row['order_receipt_email_page_id'];
    }
    $rows = db_items(
        "SELECT system_region_config FROM shared_components
         WHERE system_region_config LIKE '%order_receipt_email_page_id%'");
    foreach ((array)$rows as $row) {
        $cfg = json_decode((string)$row['system_region_config'], true);
        if (!is_array($cfg) || !isset($cfg['regionType'], $cfg['order_receipt_email_page_id'])) continue;
        if (!in_array($cfg['regionType'], array('express_order', 'order_preview'), true)) continue;
        if ((int)$cfg['order_receipt_email_page_id'] > 0) $ids[] = (int)$cfg['order_receipt_email_page_id'];
    }
    return $ids;
}

// Whether a page belongs to a visual design (its own tree, or a design made
// in the visual editor) - what pg_sw_sign_in_url() is told as $designed_first.
function pg_sw_page_is_visual($page_id)
{
    if (!function_exists('pg_page_edit_row')) return false;
    $row = pg_page_edit_row($page_id);
    return is_array($row) && pg_page_is_visual_design($row);
}

// The address one of the account widgets links to: the page its config
// names, else a designed page carrying the matching widget, else the legacy
// page type's page. '' when the site has none.
function _pg_acct_page_url($page_ref, $legacy_type)
{
    $url = _pg_member_page_url($page_ref);
    if ($url !== '') return $url;
    $url = pg_sw_page_type_widget_url($legacy_type);
    if ($url !== '') return $url;
    $row = pg_page_type_live_row($legacy_type, 'page_name');
    return $row ? (defined('PATH') ? PATH : '/') . encode_url_path((string)$row['page_name']) : '';
}

// ============================================================================
// The site's sign-in page.
// ============================================================================

// Where a visitor who has to sign in before a page opens is sent: the
// site's designed sign-in page (one carrying the login widget), with the
// page as send_to. A site that keeps a legacy page of $legacy_type ('login',
// 'registration entrance') is served by the legacy screen, which shows that
// page - unless the page asked for is itself a visual design page
// ($designed_first): its visitor is on the designed site, and the sample
// content every installation starts with carries the legacy pages. A site
// with no designed sign-in page gets the legacy screen too. $fallback is the
// legacy screen's own address. $page_id is the page asked for: a site with
// two designs has a sign-in page in each, and the one of that page's design
// is the one that looks like it and links to its own sign-up and account
// pages. That one may be a classic page of $legacy_type (a design moved from
// classic styles has one): it comes before another design's designed page.
// The legacy screen draws one page of the type for the whole site, so it
// answers only when that is the page; else the page's own address does.
// On a page drawn in another language the sign-in page is that
// language's (_pg_sw_page_base()).
function pg_sw_sign_in_url($send_to, $fallback, $legacy_type = 'login', $designed_first = false, $page_id = 0)
{
    if (function_exists('pg_multi_page_design_ready') && !pg_multi_page_design_ready()) return $fallback;
    if (!$designed_first && pg_page_type_live_row($legacy_type) !== null) return $fallback;
    $style_id = ((int)$page_id > 0) ? (int)db_value("SELECT page_style FROM page WHERE page_id = '" . (int)$page_id . "' LIMIT 1") : 0;
    $found_style = 0;
    $name = _pg_sw_open_widget_page_name('login_form', $style_id, $found_style);
    if ($style_id > 0 && $found_style !== $style_id) {
        $own = _pg_sw_open_classic_page($legacy_type, $style_id);
        if ($own !== null) {
            $drawn = pg_page_type_live_row($legacy_type);
            if ($drawn !== null && (int)$drawn['page_id'] === (int)$own['page_id']) return $fallback;
            $name = (string)$own['page_name'];
        }
    }
    if ($name === '') return $fallback;
    $url = _pg_sw_page_base() . encode_url_path($name);
    return ((string)$send_to === '') ? $url : $url . '?send_to=' . urlencode((string)$send_to);
}

// Where the address of a page starts when it is a redirect or a script's
// answer: the language's directory (LANGUAGE_PATH, /en/) on a request in
// another language, else PATH. The translation adds the directory to the
// links inside a page it draws, never to a Location header, so a redirect
// built from PATH left /en/ for the source language's page (#9052).
function _pg_sw_page_base()
{
    if (defined('LANGUAGE_PATH')) return (string)LANGUAGE_PATH;
    return defined('PATH') ? (string)PATH : '/';
}

// Name of the first designed page carrying a widget of $type that the
// visitor may open, or ''. A page in a folder that itself asks for a sign-in
// does not count: sending a signed-out visitor there to sign in would send
// them round in a circle. $style_ids (one id or a list) names the designs
// whose pages come first, in that order; $found_style is the design of the
// page named, 0 for none.
function _pg_sw_open_widget_page_name($type, $style_ids = 0, &$found_style = 0)
{
    $open = array();
    foreach (pg_sw_widget_pages($type) as $p) {
        $row = db_item("SELECT page_folder, page_style FROM page WHERE page_id = '" . (int)$p['page_id'] . "' LIMIT 1");
        if (!is_array($row) || (string)$row['page_folder'] === '' || !pg_preview_as_page_view_access($p['page_id'], $row['page_folder'])) continue;
        $open[] = array('page_name' => (string)$p['page_name'], 'page_folder' => (int)$row['page_folder'], 'page_style' => (int)$row['page_style']);
    }
    $page = pg_sw_first_viewable_page($open, function () { return true; }, (array)$style_ids);
    $found_style = ($page === null) ? 0 : (int)$page['page_style'];
    return ($page === null) ? '' : (string)$page['page_name'];
}

// The first classic page of $page_type in the design $style_id that the
// visitor may open (page_id, page_name, page_folder), or null: not one in the
// Drafts folder or the Recycle Bin, nor, as above, one that itself asks for a
// sign-in.
function _pg_sw_open_classic_page($page_type, $style_id)
{
    $off = array_map('intval', pg_page_off_site_folder_ids());
    $rows = db_items("SELECT page_id, page_name, page_folder FROM page
                      WHERE page_type = '" . e($page_type) . "' AND page_style = '" . (int)$style_id . "'"
                      . ($off ? " AND page_folder NOT IN (" . implode(',', $off) . ")" : '') . "
                      ORDER BY page_id");
    foreach ((is_array($rows) ? $rows : array()) as $row) {
        if (pg_preview_as_view_access($row['page_folder'])) return $row;
    }
    return null;
}

// ============================================================================
// Whether the visitor is signed in, and what a link and a menu are built with.
// ============================================================================

function _pg_acct_signed_in()
{
    // A page drawn as an e-mail body is read by its recipients, not by the
    // visitor whose request draws it (a campaign is drawn in the sender's
    // panel request): it shows nobody's account, address book or links.
    $ctx = function_exists('pg_sw_render_context') ? pg_sw_render_context() : array();
    if (!empty($ctx['email'])) return false;
    $viewer = pg_preview_as_viewer();
    if ($viewer['preview'] || defined('USER_LOGGED_IN')) return $viewer['signed_in'];
    return function_exists('pg_session_signed_in') && pg_session_signed_in();
}

// Whether the visitor is signed in, as the sign-in, sign-up and password
// forms ask it: in a Preview widget, the visitor the operator chose.
function _pg_member_session_signed_in()
{
    $viewer = pg_preview_as_viewer();
    if ($viewer['preview']) return $viewer['signed_in'];
    return function_exists('pg_session_signed_in') && pg_session_signed_in();
}

function _pg_acct_software_path()
{
    return (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : '');
}

// $url without the named query parameters.
function _pg_acct_url_without($url, $drop)
{
    $parts = explode('?', (string)$url, 2);
    if (count($parts) < 2) return $parts[0];
    parse_str($parts[1], $query);
    foreach ($drop as $key) unset($query[$key]);
    $qs = http_build_query($query);
    return $parts[0] . ($qs !== '' ? '?' . $qs : '');
}

// The stacking level of a menu that drops out of a site's header area: the
// account menu of the login region and the language switcher's list.
// Bootstrap 5 draws an open dropdown at 1000 and a sticky header
// (.sticky-top) at 1020, so a menu opened from an account bar placed above a
// sticky header came down under that header, which hid its first rows.
// 1025 is above the sticky layer and below .fixed-top (1030), the offcanvas
// (1045) and the modal (1055). A menu inside a positioned header is held by
// that header's own stacking context, where the number changes nothing.
function pg_sw_header_menu_z_index()
{
    return 1025;
}

/**
 * What an affiliate's link does on arrival when visits are not recorded:
 * the code is kept for the visit, as a referral link's is
 * (pg_referral_arrival()), so the affiliate is paid for the order. With
 * visits recorded init_tracking() keeps it, in the cookie too. A code no
 * approved affiliate holds is left, and the visitor's earlier one stays.
 *
 * @param mixed $code ?a=
 * @return void
 */
function pg_aff_link_arrival($code)
{
    if ((AFFILIATE_PROGRAM != true) || (defined('VISITOR_TRACKING') && VISITOR_TRACKING) || !is_string($code)) {
        return;
    }

    $code = trim($code);

    if (($code !== '') && (pg_order_affiliate_row($code) !== null)) {
        $_SESSION['software']['affiliate_code'] = $code;
    }
}

// ============================================================================
// A product's name and a date's format.
// ============================================================================

/**
 * The name the store shows for a product: its Product Name (the short
 * description), else its Product ID / SKU (name), the one box the product
 * screen insists on. A card, a cart line or a heading without either would
 * be an empty link. A product group's name stands in the same way. Plain
 * text; the token map escapes it.
 *
 * @param string|null $short_description
 * @param string|null $name
 * @return string
 */
function pg_product_store_name($short_description, $name)
{
    return (trim((string)$short_description) !== '') ? (string)$short_description : (string)$name;
}

/**
 * A product named by both its boxes, "SKU - Product Name", for a message or
 * a picker. A product with one of them is named by it alone, without the
 * dash that would join them. Plain text.
 *
 * @param string|null $name
 * @param string|null $short_description
 * @return string
 */
function pg_product_pair_name($name, $short_description)
{
    return implode(' - ', array_filter(array(trim((string)$name), trim((string)$short_description)), 'strlen'));
}

// The format a date takes when the design gives none. The software writes
// dates as the classic screens do, in the order the site reads them
// (DATE_FORMAT); a language file changes the shape by translating these
// PHP date() formats (tr.json: "j/n/Y" → "d.m.Y"). The time beside a day is
// on the site's clock; $time_format (TIME_FORMAT when null) is
// pg_time_format_code()'s. '' for anything that is not a date.
function pg_sw_default_date_format($type, $time_format = null)
{
    if (!in_array($type, array('date', 'date and time'), true)) return '';
    // A page served in another language writes dates that language's way,
    // with a 24-hour clock.
    $locale = function_exists('pg_tr_locale') ? pg_tr_locale('date') : '';
    if ($locale !== '') return ($type === 'date') ? $locale : $locale . ' H:i';
    $day = (defined('DATE_FORMAT') && DATE_FORMAT == 'month_day') ? lang('n/j/Y') : lang('j/n/Y');
    return ($type === 'date') ? $day : $day . ' ' . pg_time_format_code($time_format);
}

// ============================================================================
// What the comments widget and the page around it tell each other. The record
// stands here once: every drawn page asks it, with a comments widget or not.
// ============================================================================

/**
 * The pages whose comment thread a comments widget drew in the current
 * get_page_content() pass, as page id => true, and under 'ids' the ids their
 * markup took (pg_comments_page_own_ids()).
 *
 * get_page_content() starts each widget pass with an empty record and puts
 * the previous one back afterwards, keeping the pass's own record for its
 * classic comments block: an e-mail or another page drawn while a page is
 * drawn (the search index, the SEO pass) neither adds to the page's record
 * nor clears it. Pass an array to replace the record (the previous one comes
 * back); pass nothing to read it.
 *
 * @param array|null $set
 * @return array
 */
function pg_comments_widget_pages($set = null)
{
    static $pages = array();

    if (is_array($set)) {
        $old = $pages;
        $pages = $set;
        return $old;
    }

    return $pages;
}

/**
 * The comment settings the editor holds for the page it previews, saved or
 * not: array('page_id' => int, 'columns' => column => value), the columns as
 * pg_comment_editor_columns() gives them. pg_designer_preview_widgets() sets
 * it around the Preview and clears it after.
 *
 * Pass an array with a page id to set it; pass anything else to clear it;
 * either way the previous value comes back. Pass nothing to read (null when
 * none is set).
 *
 * @param mixed $set
 * @return array|null
 */
function pg_comments_preview_page($set = null)
{
    static $preview = null;

    if (func_num_args() === 0) {
        return $preview;
    }

    $old = $preview;
    $page_id = (is_array($set) && isset($set['page_id']) && is_scalar($set['page_id']) && !is_bool($set['page_id'])) ? (int) $set['page_id'] : 0;
    $preview = ($page_id > 0)
        ? array('page_id' => $page_id, 'columns' => (isset($set['columns']) && is_array($set['columns'])) ? $set['columns'] : array())
        : null;

    return $old;
}

/**
 * An e-mail address with its name part hidden: the first letter, then ***
 * and the domain (j***@example.com); an address without @ keeps its first
 * letter; '' stays ''. Pure.
 *
 * @param mixed $email
 * @return string
 */
function pg_comments_mask_email($email)
{
    $email = (is_scalar($email) && !is_bool($email)) ? trim((string) $email) : '';

    if ($email === '') {
        return '';
    }

    $at = mb_strrpos($email, '@', 0, 'UTF-8');

    if ($at === false) {
        return mb_substr($email, 0, 1, 'UTF-8') . '***';
    }

    return mb_substr($email, 0, min(1, $at), 'UTF-8') . '***' . mb_substr($email, $at, null, 'UTF-8');
}

// ============================================================================
// The nodes a design tree is put together of; nothing is drawn here.
// ============================================================================

// One element of a part: a semantic node of $tag with $class, the
// editor's $name, $props on top and $children.
function pg_sw_part_el($tag, $class, $name, $props = array(), $children = array())
{
    return array(
        'type'     => 'semantic',
        'props'    => array_merge(array('tag' => $tag, 'cssClass' => $class, 'customName' => $name), $props),
        'children' => $children,
    );
}

// The props of an element drawn only when $token passes $op ($value).
function pg_sw_part_when($token, $op, $value = '')
{
    $param = array('op' => $op);
    if ($value !== '') $param['value'] = $value;
    return array('_bindings' => array('show_if' => $token), '_bindParams' => array('show_if' => $param));
}

// A sentence with one value (W26): $text holds {var:1} where the span
// bound to $token stands.
function pg_sw_part_sentence($tag, $class, $name, $text, $token, $props = array())
{
    return pg_sw_part_el($tag, $class, $name, array_merge(array('text' => $text, '_sentence' => true), $props), array(
        pg_sw_part_el('span', '', 'Value', array('_bindings' => array('text' => $token))),
    ));
}
