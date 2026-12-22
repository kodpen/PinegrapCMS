<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The next page of a classic checkout step (shipping address and arrival,
 * shipping method, billing information). A step whose next page is not set,
 * deleted or in the Recycle Bin finds the page of the step that follows it:
 * a designed page carrying that step's widget, then the site's classic page
 * of that type. The widgets use it when they are drawn and the handlers when
 * they redirect, so no step sends the visitor to the site's home page.
 *
 * Also the name of any other page a stored id sends a visitor to
 * (pg_live_page_name()): '' once it was deleted or lies in the Recycle Bin.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The step that follows each step which posts a next page: its widget kind
 * and its classic page type. Pure.
 *
 * @return array step widget kind => array('widget' => kind, 'page_type' => type)
 */
function pg_checkout_next_step_map()
{
    return array(
        'shipping_address_and_arrival' => array('widget' => 'shipping_method', 'page_type' => 'shipping method'),
        'shipping_method'              => array('widget' => 'billing_information', 'page_type' => 'billing information'),
        'billing_information'          => array('widget' => 'order_preview', 'page_type' => 'order preview'),
    );
}

/**
 * Whether a step's next page is missing: 0, a page that no longer exists or
 * a page in the Recycle Bin (deleting a page keeps its row in the bin
 * folder). The custom form's confirmation page follows the same rule. Pure.
 */
function pg_checkout_next_page_missing($page_id, $exists, $binned)
{
    return (int)$page_id <= 0 || !$exists || $binned;
}

/**
 * The page a step goes on to: the set page unless it is missing, else the
 * designed page carrying the next step's widget, else the classic page of
 * the next step's type, else 0. Pure.
 */
function pg_checkout_next_page_pick($set_id, $set_missing, $designed_id, $classic_id)
{
    if (!$set_missing && (int)$set_id > 0) return (int)$set_id;
    if ((int)$designed_id > 0) return (int)$designed_id;
    if ((int)$classic_id > 0) return (int)$classic_id;
    return 0;
}

/**
 * The id of the page step $step (a widget kind of pg_checkout_next_step_map())
 * on page $page_id goes on to, given the next page it has set; 0 when none
 * is set and none can be found. A designed page of the step page's own
 * design comes first.
 */
function pg_checkout_next_page_id($step, $page_id, $next_page_id)
{
    $map = pg_checkout_next_step_map();
    $next_page_id = (int)$next_page_id;
    $exists = $next_page_id > 0
        && (int)db_value("SELECT page_id FROM page WHERE page_id = '" . $next_page_id . "'") === $next_page_id;
    $missing = pg_checkout_next_page_missing($next_page_id, $exists, $exists && pg_recycle_page_binned($next_page_id));
    if (!$missing) return $next_page_id;
    if (!isset($map[$step])) return 0;

    $designed_id = 0;
    if (!function_exists('pg_multi_page_design_ready') || pg_multi_page_design_ready()) {
        $style_id = ((int)$page_id > 0) ? (int)db_value("SELECT page_style FROM page WHERE page_id = '" . (int)$page_id . "' LIMIT 1") : 0;
        $name = _pg_sw_open_widget_page_name($map[$step]['widget'], $style_id);
        if ($name !== '') {
            $designed_id = (int)db_value("SELECT page_id FROM page WHERE page_name = '" . e($name) . "' LIMIT 1");
        }
    }
    $classic = ($designed_id > 0) ? null : pg_page_type_live_row($map[$step]['page_type'], 'page_id');
    return pg_checkout_next_page_pick($next_page_id, true, $designed_id, is_array($classic) ? (int)$classic['page_id'] : 0);
}

/** What the shopper is told when the checkout's next step cannot be found. */
function pg_checkout_next_page_missing_message()
{
    return lang('The next step of the checkout is not set up on this site, so your order cannot go on from here. What you entered has been saved. Please contact us to complete your order.');
}

/**
 * The warning a step's widget shows staff (a signed-in role under 3) when it
 * has no next page and none can be found, or '' for anyone else.
 */
function pg_checkout_next_page_staff_warning($next_page_id)
{
    if ((int)$next_page_id > 0) return '';
    if (!defined('USER_LOGGED_IN') || !USER_LOGGED_IN || !defined('USER_ROLE') || USER_ROLE >= 3) return '';
    return lang('This checkout step has no next page, and no page for the next step was found on the site, so shoppers cannot go on from here. Choose one in the widget\'s Next page setting.');
}

/**
 * The name of a page a visitor can be sent to: '' when none is set, when the
 * page was deleted or when it lies in the Recycle Bin, where it keeps its row
 * under a parked name that answers nobody but staff.
 *
 * @param mixed $page_id a stored page id
 * @return string
 */
function pg_live_page_name($page_id)
{
    $page_id = (int) $page_id;

    if (($page_id <= 0) || pg_recycle_page_binned($page_id)) {
        return '';
    }

    return (string) get_page_name($page_id);
}

/**
 * Where a visitor goes once something was added to the cart: the next page
 * the product page, order form or event sets; when that page was deleted or
 * lies in the Recycle Bin, the site's cart, else its express order page. The
 * home page when no next page is set or the site has neither.
 *
 * @param mixed $page_id the next page's stored id
 * @return string a path on this site
 */
function pg_cart_next_page_path($page_id)
{
    if ((int) $page_id <= 0) {
        return PATH;
    }

    $page_name = pg_live_page_name($page_id);

    if ($page_name !== '') {
        return PATH . encode_url_path($page_name);
    }

    foreach (array('shopping cart', 'express order') as $page_type) {
        $url = (string) get_page_type_url($page_type);

        if ($url !== '') {
            return $url;
        }
    }

    return PATH;
}
