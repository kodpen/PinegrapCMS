<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The visitor beacon of the page cache: a page the router answered from a
 * stored copy posts here once it is shown, so the view is counted as if the
 * page had been drawn; a drawn page the browser only prefetched posts its
 * experiment view and page goal here once it is shown. A click on a site search result, the page speed and
 * click beacon and a pop-up's events post here too.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// The stored page carries a payload signed with the site's key: the page, the
// address the visitor used, the catalogue item and the record a record page
// showed (pg_page_cache_beacon_payload()). Only a payload this site signed is
// counted, so nobody can count views of pages of their choosing; a replayed
// one counts what a reload would. The answer is always an empty 204, whether
// or not anything was counted.
//
// A session, on purpose: the visitor's row in visitors is found again through
// it on the next page, as when pages are drawn.
//
// Except for the page speed beacon on its own (vp, without the clicks, search
// click, pop-up or goal fields): it reads and writes nothing of the session.
// It is sent when the visitor leaves a page, alongside the request for the
// next one, and PHP lets one request of a session run at a time, so with a
// session it waited in session_start() until the next page was drawn.
if (isset($_POST['vp']) && !isset($_POST['c']) && !isset($_POST['ct']) && !isset($_POST['sc']) && !isset($_POST['ad']) && !isset($_POST['xg'])) {
    define('PG_NO_SESSION', true);

    $_SESSION = array();
}

include('init.php');

header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit();
}

http_response_code(204);

if (pg_post_body_discarded()) {
    exit();
}

// A click on a site search result (pg_site_search_click_script()): the term
// the results page signed and the address clicked, counted in the day's
// search rollup; nothing else is counted for it.
if (isset($_POST['sc'])) {
    if (pg_site_search_click_verify($_POST['sc'], $_POST['ss'] ?? '', defined('ENCRYPTION_KEY') ? (string) ENCRYPTION_KEY : '')) {
        pg_site_search_click($_POST['sc'], $_POST['u'] ?? '');
    }
    exit();
}

// A pop-up's event (software.count_auto_dialog()): shown, closed or taken,
// with the day signature its page printed; counted in the pop-up's day row
// for a visitor who allows statistics, never for staff or crawlers, at most
// PG_AUTO_DIALOG_COUNT_RATE_LIMIT a minute from one address. A take-up behind
// the same gates is a touch of the visitor's cart (cart_recovery.php).
if (isset($_POST['ad'])) {
    if (!pg_auto_dialog_count_rate_exceeded() && pg_auto_dialog_count_allowed()) {
        $auto_dialog_event = pg_auto_dialog_count_parse($_POST, defined('ENCRYPTION_KEY') ? (string) ENCRYPTION_KEY : '');

        if ($auto_dialog_event !== null) {
            pg_auto_dialog_count($auto_dialog_event[0], $auto_dialog_event[1]);

            // A take-up by a visitor with a cart is a recovered-carts touch.
            pg_cart_recovery_popup_taken($auto_dialog_event[0], $auto_dialog_event[1]);
        }
    }
    exit();
}

// Clicks and scroll depth (includes/fn/page_clicks.php): a page this site
// signed today or yesterday, counted in the day's rollup unless the switch
// is off, the visitor is signed in or refused statistics. It travels with the speed figures of
// the same beacon, which are then counted below. Where the visitor got stuck
// (ct, includes/fn/page_trouble.php) comes with it, or alone when a form was
// left after the clicks had been sent.
if (isset($_POST['c']) || isset($_POST['ct'])) {
    pg_page_clicks_beacon($_POST);

    if (!isset($_POST['vp'])) {
        exit();
    }
}

// The page speed beacon (pg_vitals.min.js): the figures of a page this site
// signed today or yesterday, counted in the hour's rollup, at most
// PG_VITALS_RATE_LIMIT a minute from one address; nothing else is counted
// for it.
if (isset($_POST['vp'])) {
    if (pg_vitals_rate_exceeded()) {
        exit();
    }

    $page_vitals_page = pg_vitals_verify($_POST['vp'], $_POST['vs'] ?? '', defined('ENCRYPTION_KEY') ? (string) ENCRYPTION_KEY : '');
    $page_vitals = pg_vitals_parse($_POST['v'] ?? '');

    if (($page_vitals_page > 0) && ($page_vitals !== null)) {
        pg_vitals_record($page_vitals_page, $page_vitals);
    }
    exit();
}

// A click on an element marked data-pg-goal on a page experiment's page
// (pg_experiment_click_inject()): counted for the variant the visitor's
// pg_exp cookie holds, once a day; nothing else is counted for it.
if (isset($_POST['xg'])) {
    if (is_string($_POST['xg']) && ctype_digit($_POST['xg'])) {
        pg_experiment_goal('click', array('experiment_id' => (int) $_POST['xg'], 'name' => pg_experiment_goal_name($_POST['xn'] ?? '')));
    }
    exit();
}

$page_view_payload = (isset($_POST['p']) && is_string($_POST['p'])) ? $_POST['p'] : '';
$page_view_signature = (isset($_POST['s']) && is_string($_POST['s'])) ? $_POST['s'] : '';

$page_view = pg_page_cache_beacon_verify($page_view_payload, $page_view_signature, defined('ENCRYPTION_KEY') ? (string) ENCRYPTION_KEY : '')
    ? pg_page_cache_beacon_read($page_view_payload)
    : null;

// Crawlers, scripts and other Pinegrap installations are not counted, as on
// a drawn page.
if (($page_view === null) || pg_request_is_automated()) {
    exit();
}

// A page experiment's copy counts a view of its variant while that
// experiment still runs on the page, outside the visitor tracking switch.
if ($page_view['exp_id'] > 0) {
    $page_view_experiment = pg_experiment_beacon_view(pg_experiment_for_page($page_view['page_id']), $page_view['exp_id'], $page_view['variant_id']);

    if ($page_view_experiment !== null) {
        pg_experiment_count_view($page_view_experiment[0], $page_view_experiment[1]);
    }
}

// A cached copy of a page another page's experiment names as its goal.
pg_experiment_goal('page', array('page_id' => (int) $page_view['page_id']));

// A drawn page the browser only prefetched carries a beacon for the
// experiment alone (pg_experiment_prefetch_beacon_view()): its page view was
// counted when it was drawn.
if ($page_view['exp_only']) {
    exit();
}

// The returning visitor's cookie, which a page drawn for this visitor would
// have moved on (only while a page asks who returns, and statistics are allowed).
pg_audience_returning_touch();

if (defined('VISITOR_TRACKING') && VISITOR_TRACKING) {

    // init_tracking() reads the referring site from the request; here that
    // is the beacon's own page, so the page's referrer is put in its place.
    $page_view_referer = pg_page_cache_referer($_POST['r'] ?? '');

    if ($page_view_referer !== '') {
        $_SERVER['HTTP_REFERER'] = $page_view_referer;
    } else {
        unset($_SERVER['HTTP_REFERER']);
    }

    if ($page_view['pretty'] !== '') {
        define('PRETTY_URL_PATH', $page_view['pretty']);
    }

    if (($page_view['item_type'] !== '') && ($page_view['item_id'] > 0)) {
        pg_track_content($page_view['item_type'], $page_view['item_id']);
    }

    init_tracking();

    update_visitor_page_data($page_view['page_name'], $page_view['page_id']);
}

// The record a record page showed counts one view, outside the visitor
// tracking switch, as get_page.php counts it.
$page_view_record = array('form_id' => $page_view['form_id'], 'page_id' => $page_view['record_page_id']);

if (pg_sw_should_count_record_view($page_view_record, 'GET', false)) {
    pg_sfv_count_view($page_view_record['form_id'], $page_view_record['page_id']);
}
