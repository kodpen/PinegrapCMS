<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The next page of a classic checkout step (shipping address and arrival,
 * shipping method, billing information). A step whose next page is not set,
 * deleted or in the Recycle Bin finds the page of the step that follows it:
 * a designed page carrying that step's widget, then the site's classic page
 * of that type. The widgets use it when they are drawn and the handlers when
 * they redirect, so no step sends the visitor to the site's home page. The
 * cart finds the checkout's first step the same way, and a placed order its
 * receipt page.
 *
 * Also whether a page is a checkout page now (pg_checkout_page_now()), what a
 * submit from one that is no longer gets, and where its buyer is led back.
 *
 * Also which page a step may be posted from (pg_checkout_step_page_known())
 * and which next page a posted id may choose (pg_checkout_posted_next_page_id()).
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
 * The step that follows each step of the checkout: its widget kind and its
 * classic page type. The cart has two (one for a cart with something to ship)
 * and 'order' is an order just placed, which goes on to its receipt. Pure.
 *
 * @return array step => array('widget' => kind, 'page_type' => type)
 */
function pg_checkout_next_step_map()
{
    return array(
        'shopping_cart_shipping'       => array('widget' => 'shipping_address_and_arrival', 'page_type' => 'shipping address and arrival'),
        'shopping_cart'                => array('widget' => 'billing_information', 'page_type' => 'billing information'),
        'shipping_address_and_arrival' => array('widget' => 'shipping_method', 'page_type' => 'shipping method'),
        'shipping_method'              => array('widget' => 'billing_information', 'page_type' => 'billing information'),
        'billing_information'          => array('widget' => 'order_preview', 'page_type' => 'order preview'),
        'order'                        => array('widget' => 'order_view', 'page_type' => 'order receipt'),
    );
}

/**
 * The steps a missing next page is looked for in, in this order. The cart
 * goes on to a checkout in steps or to an express order page: the kind its
 * missing page was comes first, then the other. Pure.
 *
 * @param string $step        a key of pg_checkout_next_step_map()
 * @param bool   $was_express whether the missing page was an express order page
 * @return array list of array('widget' => kind, 'page_type' => type)
 */
function pg_checkout_next_step_targets($step, $was_express)
{
    $map = pg_checkout_next_step_map();

    if (!isset($map[$step])) {
        return array();
    }

    if (($step !== 'shopping_cart') && ($step !== 'shopping_cart_shipping')) {
        return array($map[$step]);
    }

    $express = array('widget' => 'express_order', 'page_type' => 'express order');

    return $was_express ? array($express, $map[$step]) : array($map[$step], $express);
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
 * Whether a stored page id is, or was before it was deleted, an express
 * order page: a classic one, or a designed page with the widget, which gives
 * its page an express_order_pages row.
 */
function pg_checkout_page_is_express($page_id)
{
    $page_id = (int)$page_id;
    if ($page_id <= 0) return false;
    $type = db_value("SELECT page_type FROM page WHERE page_id = '" . $page_id . "'");
    if ($type === 'express order') return true;
    if (($type !== null) && ($type !== false) && ($type !== '') && ($type !== 'standard')) return false;
    return (int)db_value("SELECT page_id FROM express_order_pages WHERE page_id = '" . $page_id . "' LIMIT 1") === $page_id;
}

/**
 * The site's classic page of a type outside the Recycle Bin: the first one
 * the visitor may open (a site keeps the page its receipt e-mail is drawn
 * from in a private folder), else the first one; 0 for none.
 */
function pg_checkout_classic_page_id($page_type)
{
    $rows = db_items("SELECT page_id, page_folder FROM page WHERE page_type = '" . e($page_type) . "'"
        . pg_designer_not_binned_sql_for(pg_recycle_bin_folder_ids(), 'page_folder')
        . " ORDER BY page_id");
    if (!is_array($rows) || !$rows) return 0;
    foreach ($rows as $row) {
        if (pg_preview_as_page_view_access($row['page_id'], $row['page_folder'])) return (int)$row['page_id'];
    }
    return (int)$rows[0]['page_id'];
}

/**
 * The id of the page step $step (a key of pg_checkout_next_step_map()) on
 * page $page_id goes on to, given the next page it has set; 0 when none is
 * set and none can be found. A designed page of the step page's own design
 * comes first.
 */
function pg_checkout_next_page_id($step, $page_id, $next_page_id)
{
    $next_page_id = (int)$next_page_id;
    $exists = $next_page_id > 0
        && (int)db_value("SELECT page_id FROM page WHERE page_id = '" . $next_page_id . "'") === $next_page_id;
    $missing = pg_checkout_next_page_missing($next_page_id, $exists, $exists && pg_recycle_page_binned($next_page_id));
    if (!$missing) return $next_page_id;

    $from_cart = ($step === 'shopping_cart') || ($step === 'shopping_cart_shipping');

    return pg_checkout_target_page_id(pg_checkout_next_step_targets($step, $from_cart && pg_checkout_page_is_express($next_page_id)), $page_id);
}

/**
 * The first page of the site that is one of the given steps: a designed page
 * carrying the step's widget, of page $page_id's own design first, else the
 * classic page of the step's type.
 *
 * @param array $targets list of array('widget' => kind, 'page_type' => type)
 * @param int   $page_id
 * @return int 0 for none
 */
function pg_checkout_target_page_id($targets, $page_id)
{
    if (!$targets) return 0;

    $designed = !function_exists('pg_multi_page_design_ready') || pg_multi_page_design_ready();
    $style_id = ($designed && (int)$page_id > 0) ? (int)db_value("SELECT page_style FROM page WHERE page_id = '" . (int)$page_id . "' LIMIT 1") : 0;

    foreach ($targets as $target) {
        $designed_id = 0;
        $name = $designed ? _pg_sw_open_widget_page_name($target['widget'], $style_id) : '';
        if ($name !== '') {
            $designed_id = (int)db_value("SELECT page_id FROM page WHERE page_name = '" . e($name) . "' LIMIT 1");
        }
        $classic_id = ($designed_id > 0) ? 0 : pg_checkout_classic_page_id($target['page_type']);
        $found = pg_checkout_next_page_pick(0, true, $designed_id, $classic_id);
        if ($found > 0) return $found;
    }

    return 0;
}

/**
 * The settings of a system widget a page carries, on the page itself or inside
 * a component placed on it, or null. The page's layout is read once per
 * request.
 *
 * @param int    $page_id
 * @param string $kind the widget's regionType
 * @return array|null its system_region_config
 */
function pg_checkout_page_widget($page_id, $kind)
{
    static $read = array();

    if (function_exists('pg_multi_page_design_ready') && !pg_multi_page_design_ready()) {
        return null;
    }

    $page_id = (int) $page_id;

    if (!isset($read[$page_id])) {
        $read[$page_id] = pg_checkout_page_widgets_read($page_id);
    }

    return $read[$page_id][$kind] ?? null;
}

/**
 * The settings of the system widgets on a page's layout, by kind, the first of
 * a kind: on the page, in a component placed on it or in one inside that.
 *
 * @param int $page_id
 * @return array regionType => system_region_config
 */
function pg_checkout_page_widgets_read($page_id)
{
    $found = array();
    $ask = pg_sw_tree_shared_ids(pg_page_tree_json($page_id));
    $seen = array();

    // Components are drawn eight deep at most (_expand_shared_refs()).
    for ($depth = 0; $ask && ($depth < 8); $depth++) {
        $rows = (array) db_items("SELECT id, tree_json, system_region_config FROM shared_components WHERE id IN (" . implode(', ', array_map('intval', $ask)) . ")");
        $seen = array_merge($seen, $ask);
        $inside = array();

        foreach ($rows as $row) {
            $found += pg_checkout_widget_kind((string) $row['system_region_config']);
            $inside = array_merge($inside, pg_sw_tree_shared_ids((string) $row['tree_json']));
        }

        $ask = array_values(array_diff(array_unique($inside), $seen));
    }

    return $found;
}

/**
 * A component's widget settings under its kind; empty for a component that is
 * no system widget. Pure.
 *
 * @param string $config system_region_config
 * @return array
 */
function pg_checkout_widget_kind($config)
{
    $settings = json_decode($config, true);

    return (is_array($settings) && is_string($settings['regionType'] ?? null)) ? array($settings['regionType'] => $settings) : array();
}

/**
 * The settings of every system widget a page can draw for a buyer, by kind,
 * wherever a site owner can place one: pg_own_form_page_texts() puts together
 * the page's texts as get_page_content.php does (the desktop and mobile
 * design or style, a running experiment's variants, components, designer,
 * common, dynamic, ad and login regions, the system region's header and
 * footer, the pop-ups that open on it). A new kind of container is added
 * there. A region tag typed into a page region is drawn by neither. Costs more than the layout alone, so it is asked only when that one
 * has no such widget. Read once per request, as a background render: a
 * layout's messages part would otherwise use up the errors and notices the
 * visitor's own page has still to show.
 *
 * @param int $page_id
 * @return array regionType => system_region_config
 */
function pg_checkout_page_widgets_drawn($page_id)
{
    static $read = array();

    if (!isset($read[$page_id])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_page_own_form.php');
        $read[$page_id] = array();
        $rendering = pg_seo_rendering();
        pg_seo_rendering(true);

        try {
            $texts = pg_own_form_page_texts($page_id, true);
        } finally {
            pg_seo_rendering($rendering);
        }

        preg_match_all('/<!--pg-widget-drawn:(\d+)-->/', implode("\n", $texts), $match);
        $ids = array_unique(array_map('intval', $match[1]));

        foreach ($ids ? (array) db_items("SELECT system_region_config FROM shared_components WHERE id IN (" . implode(', ', $ids) . ") ORDER BY id") : array() as $row) {
            $read[$page_id] += pg_checkout_widget_kind((string) $row['system_region_config']);
        }
    }

    return $read[$page_id];
}

/**
 * Whether a page takes the billing details: a billing information or an
 * express order page, by its own type or by the widget it draws. A page that
 * is not on the site is not asked: it counts as before.
 *
 * @param int $page_id
 * @return bool
 */
function pg_checkout_page_takes_billing($page_id)
{
    $page_type = db_value("SELECT page_type FROM page WHERE page_id = '" . (int) $page_id . "'");

    if (in_array($page_type, array('billing information', 'express order'), true) || pg_checkout_page_off_site($page_id)) {
        return true;
    }

    foreach (array('billing_information', 'express_order') as $kind) {
        if (pg_checkout_page_widget($page_id, $kind) !== null) {
            return true;
        }
    }

    $drawn = pg_checkout_page_widgets_drawn((int) $page_id);

    return isset($drawn['billing_information']) || isset($drawn['express_order']);
}

/**
 * The page that takes the billing details of this visit's order, 0 when the
 * site has none. The session's billing_information_page_id is the next page of
 * the cart or of the shipping method step, whatever that page is: where it is
 * the order preview itself, or another page without the billing form, a page
 * that has the form is looked for.
 *
 * @param array $ecommerce $_SESSION['ecommerce']
 * @return int
 */
function pg_checkout_billing_page_id(array $ecommerce)
{
    $kept_id = (int) ($ecommerce['billing_information_page_id'] ?? 0);

    if (($kept_id > 0) && ((string) get_page_name($kept_id) !== '') && !pg_checkout_page_takes_billing($kept_id)) {
        $kept_id = 0;
    }

    return pg_checkout_next_page_id('shopping_cart', $ecommerce['shopping_cart_page_id'] ?? 0, $kept_id);
}

/**
 * Whether a page's folder is off the site: Drafts or the Recycle Bin.
 *
 * @param int $page_id
 * @return bool
 */
function pg_checkout_page_off_site($page_id)
{
    return in_array((int) db_value("SELECT page_folder FROM page WHERE page_id = '" . (int) $page_id . "'"), pg_page_off_site_folder_ids(), true);
}

/**
 * What makes a page a checkout page of a type now, or null when nothing does:
 * its own page type, or the type's widget anywhere the live page can draw it
 * (pg_checkout_page_widgets_drawn()). A page in Drafts or in the Recycle Bin
 * is none. The settings row does not count: it stays when the page stops being
 * a checkout. A page whose own code drew the checkout for this visit is one
 * too (pg_checkout_page_drawn_note()).
 *
 * @param string $type_value express_order or order_preview
 * @param mixed  $page_id
 * @return array|null widget: the widget's settings, null on a classic page
 */
function pg_checkout_page_now($type_value, $page_id)
{
    $page_id = pg_order_checkout_page_id($page_id);
    $found = pg_checkout_page_found($type_value, $page_id);

    if (($found === null) && !empty($_SESSION['ecommerce']['checkout_drawn'][$type_value][$page_id]) && !pg_checkout_page_off_site($page_id)) {
        return array('widget' => array('regionType' => $type_value));
    }

    return $found;
}

/**
 * pg_checkout_page_now() by what the site has stored. Asked once per request.
 *
 * @param string $type_value express_order or order_preview
 * @param int    $page_id
 * @return array|null
 */
function pg_checkout_page_found($type_value, $page_id)
{
    static $read = array();

    $page_id = (int) $page_id;
    $key = $type_value . ' ' . $page_id;

    if (!array_key_exists($key, $read)) {
        $read[$key] = null;
        $page_type = ($page_id > 0) ? db_value("SELECT page_type FROM page WHERE page_id = '" . $page_id . "'") : null;

        if (is_string($page_type) && !pg_checkout_page_off_site($page_id)) {
            $classic = (pg_order_checkout_type_value($page_type) === $type_value);
            $widget = pg_checkout_page_widget($page_id, $type_value);

            if (($widget === null) && !$classic) {
                $widget = pg_checkout_page_widgets_drawn($page_id)[$type_value] ?? null;
            }

            if (($widget !== null) || $classic) {
                $read[$key] = array('widget' => $widget);
            }
        }
    }

    return $read[$key];
}

/**
 * Notes for the visit that a page drew the checkout although nothing stored
 * says so: the site's own PHP printed it, or a record's text named the region
 * it stands in. The order sent from it is then served by the page as before.
 *
 * @param string $type_value express_order or order_preview
 * @param int    $page_id the page drawn
 * @return void
 */
function pg_checkout_page_drawn_note($type_value, $page_id)
{
    $page_id = (int) $page_id;

    if (($page_id <= 0) || !pg_preview_as_may_write()) {
        return;
    }

    if (pg_checkout_page_found($type_value, $page_id) === null) {
        $_SESSION['ecommerce']['checkout_drawn'][$type_value][$page_id] = true;
    } else {
        unset($_SESSION['ecommerce']['checkout_drawn'][$type_value][$page_id]);
    }
}

/**
 * Whether a submit is served by the settings of the page it names: the page
 * is a checkout page now, or the visitor comes back from a payment service
 * with an order whose submit was. Any other order gets the site's rule.
 *
 * @param string $type_value express_order or order_preview
 * @param mixed  $page_id
 * @return bool
 */
function pg_checkout_page_serves($type_value, $page_id)
{
    if (pg_checkout_page_now($type_value, $page_id) !== null) {
        return true;
    }

    $page_id = pg_order_checkout_page_id($page_id);

    return ($page_id > 0) && pg_payment_is_return_mode($_GET['mode'] ?? '')
        && ($page_id === (int) ($_SESSION['ecommerce']['placed_by_page_id'] ?? 0));
}

/**
 * The page a submit leads its buyer back to: the page it names while that is
 * a checkout page, else the site's page of the same step, whose form holds
 * what was typed, else the cart, which then says what is wrong
 * (pg_checkout_gone_tell()).
 *
 * @param string $type_value express_order or order_preview
 * @param mixed  $page_id
 * @return mixed the given value, or a page's id
 */
function pg_checkout_back_page_id($type_value, $page_id)
{
    if ((pg_order_checkout_page_id($page_id) <= 0) || (pg_checkout_page_now($type_value, $page_id) !== null)) {
        return $page_id;
    }

    $found_id = pg_checkout_target_page_id(array(array('widget' => $type_value, 'page_type' => str_replace('_', ' ', $type_value))), $page_id);

    if (($found_id > 0) && (pg_checkout_page_now($type_value, $found_id) !== null)) {
        return $found_id;
    }

    $found_id = pg_checkout_target_page_id(array(array('widget' => 'shopping_cart', 'page_type' => 'shopping cart')), $page_id);

    if ($found_id <= 0) {
        return $page_id;
    }

    $_SESSION['ecommerce']['checkout_page_gone'] = $type_value;

    return $found_id;
}

/**
 * Says on the cart what a submit from a page that is no checkout any more was
 * turned back for, once. What was typed stays in the checkout's own form.
 *
 * @param liveform|null $form the cart's form
 * @return void
 */
function pg_checkout_gone_tell($form)
{
    $type_value = $_SESSION['ecommerce']['checkout_page_gone'] ?? '';

    if (!$form || !is_string($type_value) || ($type_value === '')) {
        return;
    }

    unset($_SESSION['ecommerce']['checkout_page_gone']);
    $checkout = new liveform($type_value);

    foreach ($checkout->get_errors() as $index => $message) {
        $form->mark_error('checkout_' . $index, $message);
    }

    foreach ($checkout->get_notices() as $notice) {
        $form->add_notice($notice);
    }

    $checkout->unmark_errors();
    $checkout->clear_notices();
}

/**
 * The next page the owner chose on a step's own page: in the widget's settings,
 * else in the page's settings row; 0 when none is chosen.
 *
 * @param string $step    'shipping_method' or 'billing_information'
 * @param int    $page_id the step's page
 * @return int
 */
function pg_checkout_own_next_page_id($step, $page_id)
{
    $page_id = (int) $page_id;

    if ($step === 'shipping_method') {
        // The widget writes no settings row.
        $settings = pg_checkout_page_widget($page_id, 'shipping_method');
        $next_page_id = (int) ($settings['next_page_id'] ?? 0);

        return ($next_page_id > 0) ? $next_page_id : (int) db_value("SELECT next_page_id FROM shipping_method_pages WHERE page_id = '" . $page_id . "'");
    }

    return (int) db_value("SELECT next_page_id FROM billing_information_pages WHERE page_id = '" . $page_id . "'");
}

/**
 * The page a step goes on to when its form posts one: the posted page counts
 * when it is the one chosen on the step's own page, or another page of the
 * checkout the visitor may open; else the chosen one does. A missing one is
 * found as in pg_checkout_next_page_id().
 *
 * @param string $step           'shipping_method' or 'billing_information'
 * @param int    $page_id        the step's page, already asked for
 * @param mixed  $posted_page_id the form's next_page_id
 * @return int 0 when there is none
 */
function pg_checkout_posted_next_page_id($step, $page_id, $posted_page_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_answer.php');

    $next_page_id = pg_checkout_own_next_page_id($step, $page_id);

    if (is_scalar($posted_page_id) && ((string) $posted_page_id !== (string) $next_page_id)) {
        foreach (array('billing information', 'order preview', 'express order', 'shipping address and arrival', 'shipping method') as $page_type) {
            $page = pg_page_for_visitor($posted_page_id, $page_type, true);

            if ($page !== null) {
                $next_page_id = $page['page_id'];
                break;
            }
        }
    }

    return pg_checkout_next_page_id($step, $page_id, $next_page_id);
}

/**
 * Whether an order may be placed from the page the request names: a page of
 * the step the visitor may open. It is kept in the session, so a visitor who
 * comes back from a payment service still finishes the order when the page was
 * closed or their sign-in ended meanwhile. A return names its page in the
 * address, in the posted values or in both, and its readers differ in which
 * comes first: each is asked for. One that brings no id is let through.
 *
 * @param string $page_type 'express order' or 'order preview'
 * @param bool   $returning whether the visitor comes back from a payment service
 * @return bool
 */
function pg_checkout_step_page_known($page_type, $returning)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_answer.php');

    if ($returning) {
        foreach (array($_GET['page_id'] ?? '', $_POST['page_id'] ?? '') as $page_id) {
            // Read as the return's own readers read it: "12abc" is 12.
            $page_id = is_scalar($page_id) ? (int) $page_id : 0;

            if (($page_id !== 0)
                && ($page_id !== (int) ($_SESSION['ecommerce']['placed_from_page_id'] ?? 0))
                && (pg_page_for_visitor($page_id, $page_type, true) === null)
            ) {
                return false;
            }
        }

        return true;
    }

    $page = pg_page_for_visitor($_POST['page_id'] ?? '', $page_type, true);

    if ($page === null) {
        return false;
    }

    $_SESSION['ecommerce']['placed_from_page_id'] = $page['page_id'];
    // Whose settings the order is placed with; 0 for the site's rule.
    $_SESSION['ecommerce']['placed_by_page_id'] = (pg_checkout_page_now(str_replace(' ', '_', $page_type), $page['page_id']) !== null) ? $page['page_id'] : 0;

    return true;
}

/**
 * Where a shopper goes once the order is placed: the checkout page's next
 * page or, when that is not set, deleted or in the Recycle Bin, the site's
 * page that shows an order's receipt. The home page only on a site that has
 * neither.
 *
 * @param mixed $page_id      the checkout page
 * @param mixed $next_page_id its next page's stored id
 * @param int   $order_id     the placed order, 0 to name none
 * @return string an absolute address
 */
function pg_order_next_page_url($page_id, $next_page_id, $order_id)
{
    $page_id = is_scalar($page_id) ? (int) $page_id : 0;
    $found_id = pg_checkout_next_page_id('order', $page_id, $next_page_id);
    $url = URL_SCHEME . HOSTNAME . PATH . (($found_id > 0) ? encode_url_path((string) get_page_name($found_id)) : '');

    return ((int) $order_id > 0) ? $url . '?order_id=' . (int) $order_id : $url;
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

/**
 * Where the cart's Remove link sends the shopper from the shipping method
 * step, once the removed line was the last of its recipient: the next
 * recipient's address, the express order page they came from, billing
 * information or, with that filled in, the order preview. The pages are the
 * ones the session keeps; one that was deleted or lies in the Recycle Bin is
 * replaced as the checkout's own steps do. An empty cart, or a site without
 * such a page: the cart.
 *
 * @param array $kept             $_SESSION['ecommerce']
 * @param int   $next_ship_to_id  the next recipient to ask, 0 for none
 * @param bool  $has_items        whether the cart still holds a line
 * @param bool  $billing_complete
 * @return string a path on this site
 */
function pg_cart_remove_next_url($kept, $next_ship_to_id, $has_items, $billing_complete)
{
    $ids = array();

    foreach (array('shopping_cart', 'shipping_address_and_arrival', 'billing_information', 'order_preview', 'express_order') as $step) {
        $ids[$step] = (int) ($kept[$step . '_page_id'] ?? 0);
    }

    $found_id = 0;
    $query = '';

    if ((int) $next_ship_to_id > 0) {
        $found_id = pg_checkout_next_page_id('shopping_cart_shipping', $ids['shopping_cart'], $ids['shipping_address_and_arrival']);

        // An express order page takes every recipient itself.
        if (($found_id > 0) && !pg_checkout_page_is_express($found_id)) {
            $query = '?ship_to_id=' . (int) $next_ship_to_id;
        }
    } elseif (pg_live_page_name($ids['express_order']) !== '') {
        $found_id = $ids['express_order'];
    } elseif ($has_items) {
        if ($billing_complete && ($ids['express_order'] <= 0)) {
            $found_id = pg_checkout_next_page_id('billing_information', $ids['billing_information'], $ids['order_preview']);
        }

        // A missing express order page is replaced by another one first.
        if ($found_id <= 0) {
            $found_id = pg_checkout_next_page_id('shopping_cart', $ids['shopping_cart'], $ids['express_order'] ?: $ids['billing_information']);
        }
    }

    $name = ($found_id > 0) ? pg_live_page_name($found_id) : '';

    if ($name !== '') {
        return PATH . encode_url_path($name) . $query;
    }

    return pg_sw_cart_url() ?: PATH;
}

/**
 * Where the Remove link goes back to: the page it stood on, or the cart when
 * that was the cart or express order page the session keeps and it has been
 * deleted or put in the Recycle Bin since. An address that names another
 * page is followed as it is.
 *
 * @param mixed $send_to the address of the link's page
 * @param mixed $screen  'shopping_cart', 'express_order' or 'shipping_method'
 * @param array $kept    $_SESSION['ecommerce']
 * @return string a path on this site
 */
function pg_cart_remove_back_path($send_to, $screen, $kept)
{
    $path = pg_safe_redirect_path($send_to);
    $kept_id = (($screen === 'shopping_cart') || ($screen === 'express_order')) ? (int) ($kept[$screen . '_page_id'] ?? 0) : 0;

    if (($kept_id <= 0) || (pg_live_page_name($kept_id) !== '')) {
        return $path;
    }

    $name = rawurldecode((string) strtok($path, '?#'));
    $name = trim((strpos($name, PATH) === 0) ? substr($name, strlen(PATH)) : $name, '/');

    if ($name === '') {
        return $path;
    }

    // An item's address goes on after its page's name.
    while ($name !== '') {
        $page_id = (int) db_value("SELECT page_id FROM page WHERE page_name = '" . e($name) . "' LIMIT 1");

        if (($page_id > 0) && (pg_live_page_name($page_id) !== '')) {
            return $path;
        }

        $name = (string) substr($name, 0, (int) strrpos($name, '/'));
    }

    return pg_sw_cart_url() ?: PATH;
}
