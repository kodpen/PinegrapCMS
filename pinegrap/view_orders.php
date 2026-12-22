<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/commerce_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/advanced_filters.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');

// A status changed in place on the list (pg_list_edit_request() in
// includes/fn/output.php). Answered in JSON before anything below runs: the
// request is not copied into the list's session filters, and the write is
// the order module's own (pg_order_quick_update()).
if (pg_list_edit_requested()) {
    $edit = pg_list_edit_request(pg_order_quick_edit_columns(), function ($user) {
        return ($user['role'] < 3) || !empty($user['manage_ecommerce']);
    });

    $saved = pg_order_quick_update($edit['id'], $edit['field'], $edit['value']);

    pg_list_edit_reply($saved, $saved['ok'] ? 200 : 422);
}

$output = '';
$where = '';

// These joins are only added for some of the advanced filters, so they have to start out empty.
$join_order_items = '';
$join_ship_tos = '';
$join_billing_states = '';
$join_billing_countries = '';
$join_shipping_states = '';
$join_shipping_countries = '';

// Set by the advanced filters on a ship-to field; the ship_tos join follows it.
$shipping = false;

$liveform = new liveform('view_orders');

$user = validate_user();
validate_ecommerce_access($user);

// The column an operator can change on the list without opening the order:
// the status, between complete and exported.
$quick_edit = pg_order_quick_edit_columns();

// If the reset parameter was sent in the query string,
// then clear all session values for this screen.
// The shipping report screen uses this feature in order to link to this screen
// with a fresh view.
if ((isset($_GET['reset'])) && ($_GET['reset'] == 'true')) {
    unset($_SESSION['software']['ecommerce']['view_orders']);

    // The sort is kept apart by pg_list_state(); a fresh view starts from
    // the default sort as well.
    unset($_SESSION['software']['list_state']['view_orders']);
}

// store all values collected in request to session
foreach ($_REQUEST as $key => $value) {
    // if the value is a string then add it to the session
    // we have to do this check because cookie arrays are sometimes included in the $_REQUEST array,
    // for certain php.ini settings
    if (is_string($value) == TRUE) {
        $_SESSION['software']['ecommerce']['view_orders'][$key] = trim($value);
    }
}

// A sales map link opens one exact country (billing_country_code with its
// stored name in billing_country); the Country filter's free text matches part
// of a name, so "Niger" alone also found Nigeria. The code is dropped once the
// field no longer names that country.
if ((string) ($_SESSION['software']['ecommerce']['view_orders']['billing_country_code'] ?? '') !== '') {
    require_once(PG_FUNCTIONS_DIR . '/includes/sales_map.php');

    $_SESSION['software']['ecommerce']['view_orders']['billing_country_code'] = pg_order_country_exact_code(
        $_SESSION['software']['ecommerce']['view_orders']['billing_country_code'],
        $_SESSION['software']['ecommerce']['view_orders']['billing_country'] ?? '',
        'pg_sales_map_country_code');
}

// if advanced filters value was passed in the query string
if (isset($_REQUEST['advanced_filters']) == true) {
    // if advanced filters should be turned on
    if ($_REQUEST['advanced_filters'] == 'true') {
        $_SESSION['software']['ecommerce']['view_orders']['advanced_filters'] = true;

    // else advanced filters should be turned off
    } else {
        $_SESSION['software']['ecommerce']['view_orders']['advanced_filters'] = false;
    }
}


// Set default values for some fields.

if (isset($_SESSION['software']['ecommerce']['view_orders']['date_type']) == false) {
    $_SESSION['software']['ecommerce']['view_orders']['date_type'] = 'order_date';
}

// A month ago to today, worked out on every request, unless the user picked
// a range (pg_list_period_state()); a non-numeric date part falls back to the
// default, since the year math and mktime() below throw a TypeError for one.
$_SESSION['software']['ecommerce']['view_orders'] = pg_list_period_state($_SESSION['software']['ecommerce']['view_orders'] ?? array(), $_REQUEST, time());

if (isset($_SESSION['software']['ecommerce']['view_orders']['status']) == false) {
    $_SESSION['software']['ecommerce']['view_orders']['status'] = 'complete_or_exported';
}

// The list opens on every type (pg_order_list_default_type()); the Type
// filter still narrows it.
if (isset($_SESSION['software']['ecommerce']['view_orders']['type']) == false) {
    $_SESSION['software']['ecommerce']['view_orders']['type'] = pg_order_list_default_type();
}

// The refund columns arrive with the 2026.1.27 upgrade. Probed once and reused
// by both the filter below and its pick-list entry further down, so an
// installation that has not been upgraded never offers an option that cannot
// work.
$refund_columns_exist = pg_schema_has('orders', 'refund_status');

// paid_at arrives with the 2026.4.4 upgrade and is what tells a bank transfer
// order that is still unpaid from one whose money came in. Probed the same way.
$paid_at_column_exists = pg_schema_has('orders', 'paid_at');

// The refunded amount (2026.1.14) and the account flag (2026.4.10) feed the
// Payment column's pill; probed the same way.
$refunded_amount_exists = pg_schema_has('orders', 'refunded_amount');
$on_account_exists = pg_schema_has('orders', 'erp_on_account');

$sql_status = "";

// Prepare SQL status filter differently based on the selected status.
switch (($_SESSION['software']['ecommerce']['view_orders']['status'] ?? '')) {
    case 'any':
        $sql_status = "";
        break;

    case 'incomplete':
        $sql_status = "AND (orders.status = 'incomplete')";
        break;

    case 'complete':
        $sql_status = "AND (orders.status = 'complete')";
        break;

    case 'exported':
        $sql_status = "AND (orders.status = 'exported')";
        break;

    case 'canceled':
    case 'cancelled':
        // Accept both spellings in the session value for backward compat with
        // any bookmarked / linked filter URLs; the canonical enum (2026.1.26+)
        // is 'cancelled'.
        $sql_status = "AND (orders.status = 'cancelled')";
        break;

    case 'refund_pending':
        // Cancelled orders whose money has not gone back to the customer yet.
        // Not a value of orders.status — the order's own status stays
        // 'cancelled' — so this reads the refund column instead. 'pending' and
        // 'failed' belong here with 'manual_required': all three mean the
        // customer is still owed. Only 'refunded' and '' are settled.
        if ($refund_columns_exist) {
            $sql_status = "AND (orders.refund_status IN ('manual_required', 'failed', 'pending'))";
            break;
        }

        // Column not present, which means a filter kept in the session from a
        // newer build. Falls through to the default view rather than quietly
        // listing something that means something else.
        // no break

    case 'awaiting_transfer':
        // Bank transfer orders whose money has not arrived. Also not a value of
        // orders.status: the order is complete, the payment is what is missing,
        // so this is the same predicate pg_order_awaiting_payment() applies to a
        // single row. Falls through to the default view on an older schema.
        // An order whose gift cards left part unpaid waits for that money too.
        if ($paid_at_column_exists) {
            $sql_status = "AND ((((orders.payment_method = 'Offline Payment') AND (orders.paid_at = 0) AND (orders.status IN ('complete', 'exported')))"
                . (pg_order_gift_card_short_ready() ? " OR " . pg_order_gift_card_short_waits_sql('orders') : '') . "))";
            break;
        }
        // no break

    case 'complete_or_exported':
    default:
        $sql_status = "AND ((orders.status = 'complete') OR (orders.status = 'exported'))";
        break;
}

// Prepare SQL type filter.
$sql_type = "";
switch (($_SESSION['software']['ecommerce']['view_orders']['type'] ?? '')) {
    // "Online" means the order came from outside rather than being typed in
    // here, so a marketplace order belongs inside it. Giving marketplace orders
    // a type of their own and leaving this reading `= 'online'` would hide them
    // behind a filter nobody changed, which is how an order gets missed.
    case 'online':
        $sql_type = "AND (orders.type IN ('online', 'marketplace'))";
        break;

    case 'marketplace':
        $sql_type = "AND (orders.type = 'marketplace')";
        break;

    case 'local':
        $sql_type = "AND (orders.type = 'local')";
        break;

    case 'any':
    default:
        $sql_type = "";
        break;
}

// The Type filter alone, taken apart by the count of what the filters hide.
$sql_type_only = $sql_type;

// The order's net profit (includes/erp/order_profit_view.php): the column
// and the "Sold at a loss" filter only with Accounting on and ERP access,
// as product cost is seen nowhere else. Without it neither is drawn and a
// filter kept in the session does nothing.
$order_profit_on = false;
if (defined('ERP_ENABLED') && ERP_ENABLED && (((int) $user['role'] < 3) || !empty($user['manage_erp']))) {
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit_view.php');
    $order_profit_on = erp_order_profit_shown($user);
}

if ($order_profit_on) {
    $sql_type .= ' ' . erp_order_profit_filter_sql((string) ($_SESSION['software']['ecommerce']['view_orders']['profit'] ?? ''));
}

// The quick filters (All, Awaiting payment, To ship, Shipped, Delivered),
// kept in the session as the status select is. They narrow every query the
// other filters narrow; their counts are taken over the list without them.
$quick_filter = pg_order_list_quick_value($_SESSION['software']['ecommerce']['view_orders']['quick'] ?? '');
$_SESSION['software']['ecommerce']['view_orders']['quick'] = $quick_filter;
$quick_today = date('Y-m-d');
$quick_status_ready = pg_shipment_rows_ready();
$sql_type_without_quick = $sql_type;
$sql_quick = pg_order_list_quick_sql($quick_filter, $quick_today, $paid_at_column_exists, $quick_status_ready);

if ($sql_quick !== '') {
    $sql_type .= ' AND ' . $sql_quick;
}

// The filters after Type (profit, quick filter): kept by that count.
$sql_type_rest = (string) substr($sql_type, strlen($sql_type_only));

$decrease_year['start_month'] = '01';
$decrease_year['start_day'] = '01';
$decrease_year['start_year'] = ($_SESSION['software']['ecommerce']['view_orders']['start_year'] ?? '') - 1;
$decrease_year['stop_month'] = '12';
$decrease_year['stop_day'] = '31';
$decrease_year['stop_year'] = ($_SESSION['software']['ecommerce']['view_orders']['start_year'] ?? '') - 1;

$current_year['start_month'] = '01';
$current_year['start_day'] = '01';
$current_year['start_year'] = date('Y');
$current_year['stop_month'] = '12';
$current_year['stop_day'] = '31';
$current_year['stop_year'] = date('Y');

$increase_year['start_month'] = '01';
$increase_year['start_day'] = '01';
$increase_year['start_year'] = ($_SESSION['software']['ecommerce']['view_orders']['start_year'] ?? '') + 1;
$increase_year['stop_month'] = '12';
$increase_year['stop_day'] = '31';
$increase_year['stop_year'] = ($_SESSION['software']['ecommerce']['view_orders']['start_year'] ?? '') + 1;

// The arrows of the month unit step from the last month on screen
// (pg_list_period_month_steps()).
$month_steps = pg_list_period_month_steps($_SESSION['software']['ecommerce']['view_orders'] ?? array());
$decrease_month = $month_steps['previous'];

$current_month['new_month'] = date('m');
$current_month['new_year'] = date('Y');
$current_month['start_month'] = $current_month['new_month'];
$current_month['start_day'] = '01';
$current_month['start_year'] = $current_month['new_year'];
$current_month['stop_month'] = $current_month['new_month'];
$current_month['stop_day'] = date('t');
$current_month['stop_year'] = $current_month['new_year'];

$increase_month = $month_steps['next'];

// The week starts on the panel language's first day (Monday in Turkish).
$week_steps = pg_list_period_week_steps($_SESSION['software']['ecommerce']['view_orders'] ?? array());
$decrease_week = $week_steps['previous'];
$current_week = $week_steps['current'];
$increase_week = $week_steps['next'];

$decrease_day['new_time'] = mktime(0, 0, 0, ($_SESSION['software']['ecommerce']['view_orders']['start_month'] ?? ''), ($_SESSION['software']['ecommerce']['view_orders']['start_day'] ?? '') - 1, ($_SESSION['software']['ecommerce']['view_orders']['start_year'] ?? ''));
$decrease_day['new_month'] = date('m', $decrease_day['new_time']);
$decrease_day['new_day'] = date('d', $decrease_day['new_time']);
$decrease_day['new_year'] = date('Y', $decrease_day['new_time']);
$decrease_day['start_month'] = $decrease_day['new_month'];
$decrease_day['start_day'] = $decrease_day['new_day'];
$decrease_day['start_year'] = $decrease_day['new_year'];
$decrease_day['stop_month'] = $decrease_day['new_month'];
$decrease_day['stop_day'] = $decrease_day['new_day'];
$decrease_day['stop_year'] = $decrease_day['new_year'];

$current_day['new_month'] = date('m');
$current_day['new_day'] = date('d');
$current_day['new_year'] = date('Y');
$current_day['start_month'] = $current_day['new_month'];
$current_day['start_day'] = $current_day['new_day'];
$current_day['start_year'] = $current_day['new_year'];
$current_day['stop_month'] = $current_day['new_month'];
$current_day['stop_day'] = $current_day['new_day'];
$current_day['stop_year'] = $current_day['new_year'];

$increase_day['new_time'] = mktime(0, 0, 0, ($_SESSION['software']['ecommerce']['view_orders']['start_month'] ?? ''), ($_SESSION['software']['ecommerce']['view_orders']['start_day'] ?? '') + 1, ($_SESSION['software']['ecommerce']['view_orders']['start_year'] ?? ''));
$increase_day['new_month'] = date('m', $increase_day['new_time']);
$increase_day['new_day'] = date('d', $increase_day['new_time']);
$increase_day['new_year'] = date('Y', $increase_day['new_time']);
$increase_day['start_month'] = $increase_day['new_month'];
$increase_day['start_day'] = $increase_day['new_day'];
$increase_day['start_year'] = $increase_day['new_year'];
$increase_day['stop_month'] = $increase_day['new_month'];
$increase_day['stop_day'] = $increase_day['new_day'];
$increase_day['stop_year'] = $increase_day['new_year'];

// get timestamps for start and stop dates
$start_timestamp = mktime(0, 0, 0, ($_SESSION['software']['ecommerce']['view_orders']['start_month'] ?? ''), ($_SESSION['software']['ecommerce']['view_orders']['start_day'] ?? ''), ($_SESSION['software']['ecommerce']['view_orders']['start_year'] ?? ''));
$stop_timestamp = mktime(23, 59, 59, ($_SESSION['software']['ecommerce']['view_orders']['stop_month'] ?? ''), ($_SESSION['software']['ecommerce']['view_orders']['stop_day'] ?? ''), ($_SESSION['software']['ecommerce']['view_orders']['stop_year'] ?? ''));

// The range on screen, in the site's date order, short so the bar stays one row.
$output_date_range_time = h(pg_list_period_heading($_SESSION['software']['ecommerce']['view_orders'] ?? array(), null, true));

// if advanced filters are not set yet, then default them to off
if (isset($_SESSION['software']['ecommerce']['view_orders']['advanced_filters']) == false) {
    $_SESSION['software']['ecommerce']['view_orders']['advanced_filters'] = false;
}

// The period reads the order date, or with the advanced filters open the
// ship date or the delivered date the Date Type picks
// (pg_order_list_date_type()). The delivered date keeps the orders with a
// parcel delivered in the period: the dashboard's Delivered box counts the
// same orders (pg_order_list_delivered_sql()).
$delivered_date_ready = pg_schema_has('shipping_tracking_numbers', 'delivered_at');
$order_date_type = pg_order_list_date_type(
    $_SESSION['software']['ecommerce']['view_orders']['date_type'] ?? '',
    (bool) ($_SESSION['software']['ecommerce']['view_orders']['advanced_filters'] ?? false),
    $delivered_date_ready);

if ($order_date_type === 'ship_date') {
    $where = "WHERE (ship_tos.ship_date >= '" . date('Y-m-d', $start_timestamp) . "') AND (ship_tos.ship_date <= '" . date('Y-m-d', $stop_timestamp) . "')";

} elseif ($order_date_type === 'delivered_date') {
    $where = "WHERE " . pg_order_list_delivered_sql($start_timestamp, $stop_timestamp);

} else {
    $where = "WHERE (orders.order_date >= $start_timestamp) AND (orders.order_date <= $stop_timestamp)";
}

// The same condition over the period before, of the same length: the
// filtered figures of the strip show their change against it.
list($previous_start_timestamp, $previous_stop_timestamp) = pg_order_list_previous_period($start_timestamp, $stop_timestamp);
$where_period = $where;
$where_previous_period = str_replace(
    array((string) $start_timestamp, (string) $stop_timestamp, date('Y-m-d', $start_timestamp), date('Y-m-d', $stop_timestamp)),
    array((string) $previous_start_timestamp, (string) $previous_stop_timestamp, date('Y-m-d', $previous_start_timestamp), date('Y-m-d', $previous_stop_timestamp)),
    $where_period
);


// One product by its id (product_id=), as Edit Product's Performance card
// links to it: its orders and carts only. Not an advanced filter, so it
// applies with the panel closed; the Product Name search stays a search.
$order_product_id = pg_order_list_product_id($_SESSION['software']['ecommerce']['view_orders']['product_id'] ?? '');
$where .= pg_order_list_product_sql($order_product_id, pg_order_item_active_sql('order_items'));
$output_product_filter = '';

if ($order_product_id > 0) {
    $order_product = db_item("SELECT name, short_description FROM products WHERE id = '" . $order_product_id . "'");
    $output_product_filter = pg_order_list_product_note_html($order_product_id, (string) ($order_product['short_description'] ?? ''), (string) ($order_product['name'] ?? ''));
}

// if advanced filters are on, prepare SQL
if (($_SESSION['software']['ecommerce']['view_orders']['advanced_filters'] ?? '') == true) {
    if (($_SESSION['software']['ecommerce']['view_orders']['order_number'] ?? '')) {$where .= " AND (orders.order_number LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['order_number'] ?? ''))) . "')";}
    if (($_SESSION['software']['ecommerce']['view_orders']['transaction_id'] ?? '')) {$where .= " AND (orders.transaction_id LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['transaction_id'] ?? ''))) . "')";}
    if (($_SESSION['software']['ecommerce']['view_orders']['authorization_code'] ?? '')) {$where .= " AND (orders.authorization_code LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['authorization_code'] ?? ''))) . "')";}
    if (($_SESSION['software']['ecommerce']['view_orders']['special_offer_code'] ?? '')) {$where .= " AND (orders.special_offer_code LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['special_offer_code'] ?? ''))) . "')";}
    if (($_SESSION['software']['ecommerce']['view_orders']['referral_source_code'] ?? '')) {$where .= " AND (orders.referral_source_code LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['referral_source_code'] ?? ''))) . "')";}
    if (($_SESSION['software']['ecommerce']['view_orders']['reference_code'] ?? '')) {$where .= " AND (orders.reference_code LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['reference_code'] ?? ''))) . "')";}
    if (($_SESSION['software']['ecommerce']['view_orders']['tracking_code'] ?? '')) {$where .= " AND (orders.tracking_code LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['tracking_code'] ?? ''))) . "')";}
    if (($_SESSION['software']['ecommerce']['view_orders']['http_referer'] ?? '')) {$where .= " AND (orders.http_referer LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['http_referer'] ?? ''))) . "')";}
    if (($_SESSION['software']['ecommerce']['view_orders']['ip_address'] ?? '')) {$where .= " AND (INET_NTOA(orders.ip_address) LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['ip_address'] ?? ''))) . "')";}
    // order_items.product_name is the SKU (products.name); the name people
    // know is products.short_description, so the filter matches either. A
    // subquery, not a join: the order items exports read order_items
    // directly, without $join_order_items.
    if (($_SESSION['software']['ecommerce']['view_orders']['product_name'] ?? '')) {
        $product_name_like = escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['product_name'] ?? '')));
        $where .= " AND ((order_items.product_name LIKE '" . $product_name_like . "') OR (order_items.product_id IN (SELECT products.id FROM products WHERE products.short_description LIKE '" . $product_name_like . "')))";
    }

    // If payment method has not been set yet, then set it to any by default.
    if (isset($_SESSION['software']['ecommerce']['view_orders']['payment_method']) == false) {
        $_SESSION['software']['ecommerce']['view_orders']['payment_method'] = 'any';
    }

    // The methods the filter offers: none, the built-in ones it has always
    // listed and each redirect driver's (pg_payment_driver_methods()).
    $payment_method_filters = array_merge(array('', 'Credit/Debit Card', 'PayPal Express Checkout', 'Offline Payment'), array_keys(pg_payment_driver_methods()));

    if (in_array((string) ($_SESSION['software']['ecommerce']['view_orders']['payment_method'] ?? ''), $payment_method_filters, true)) {
        $where .= " AND (orders.payment_method = '" . escape(($_SESSION['software']['ecommerce']['view_orders']['payment_method'] ?? '')) . "')";
    }

    if (($_SESSION['software']['ecommerce']['view_orders']['card_type'] ?? '')) {$where .= " AND (orders.card_type LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['card_type'] ?? ''))) . "')";}
    if (($_SESSION['software']['ecommerce']['view_orders']['cardholder'] ?? '')) {$where .= " AND (orders.cardholder LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['cardholder'] ?? ''))) . "')";}
    if (($_SESSION['software']['ecommerce']['view_orders']['card_number'] ?? '')) {$where .= " AND (orders.card_number LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['card_number'] ?? ''))) . "')";}

    if (AFFILIATE_PROGRAM == true) {
        if (($_SESSION['software']['ecommerce']['view_orders']['affiliate_code'] ?? '')) {$where .= " AND (orders.affiliate_code LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['affiliate_code'] ?? ''))) . "')";}
    }

    if (($_SESSION['software']['ecommerce']['view_orders']['custom_field_1'] ?? '')) {$where .= " AND (orders.custom_field_1 LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['custom_field_1'] ?? ''))) . "')";}
    if (($_SESSION['software']['ecommerce']['view_orders']['custom_field_2'] ?? '')) {$where .= " AND (orders.custom_field_2 LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['custom_field_2'] ?? ''))) . "')";}
    if (($_SESSION['software']['ecommerce']['view_orders']['billing_salutation'] ?? '')) {$where .= " AND (orders.billing_salutation LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['billing_salutation'] ?? ''))) . "')";}
    if (($_SESSION['software']['ecommerce']['view_orders']['billing_first_name'] ?? '')) {$where .= " AND (orders.billing_first_name LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['billing_first_name'] ?? ''))) . "')";}
    if (($_SESSION['software']['ecommerce']['view_orders']['billing_last_name'] ?? '')) {$where .= " AND (orders.billing_last_name LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['billing_last_name'] ?? ''))) . "')";}
    if (($_SESSION['software']['ecommerce']['view_orders']['billing_company'] ?? '')) {$where .= " AND (orders.billing_company LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['billing_company'] ?? ''))) . "')";}
    if (($_SESSION['software']['ecommerce']['view_orders']['billing_address_1'] ?? '')) {$where .= " AND (orders.billing_address_1 LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['billing_address_1'] ?? ''))) . "')";}
    if (($_SESSION['software']['ecommerce']['view_orders']['billing_address_2'] ?? '')) {$where .= " AND (orders.billing_address_2 LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['billing_address_2'] ?? ''))) . "')";}
    if (($_SESSION['software']['ecommerce']['view_orders']['billing_city'] ?? '')) {$where .= " AND (orders.billing_city LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['billing_city'] ?? ''))) . "')";}
    if (($_SESSION['software']['ecommerce']['view_orders']['billing_state'] ?? '')) {$where .= " AND ((orders.billing_state LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['billing_state'] ?? ''))) . "') OR (billing_states.name LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['billing_state'] ?? ''))) . "'))";}
    if (($_SESSION['software']['ecommerce']['view_orders']['billing_zip_code'] ?? '')) {$where .= " AND (orders.billing_zip_code LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['billing_zip_code'] ?? ''))) . "')";}
    if (($_SESSION['software']['ecommerce']['view_orders']['billing_country_code'] ?? '') !== '') {$where .= pg_order_billing_country_exact_sql($_SESSION['software']['ecommerce']['view_orders']['billing_country_code']);}
    elseif (($_SESSION['software']['ecommerce']['view_orders']['billing_country'] ?? '')) {$where .= " AND ((orders.billing_country LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['billing_country'] ?? ''))) . "') OR (billing_countries.name LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['billing_country'] ?? ''))) . "')" . pg_order_country_filter_sql('orders.billing_country', $_SESSION['software']['ecommerce']['view_orders']['billing_country']) . ")";}
    if (($_SESSION['software']['ecommerce']['view_orders']['billing_phone_number'] ?? '')) {$where .= " AND (orders.billing_phone_number LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['billing_phone_number'] ?? ''))) . "')";}
    if (($_SESSION['software']['ecommerce']['view_orders']['billing_fax_number'] ?? '')) {$where .= " AND (orders.billing_fax_number LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['billing_fax_number'] ?? ''))) . "')";}
    if (($_SESSION['software']['ecommerce']['view_orders']['billing_email_address'] ?? '')) {$where .= " AND (orders.billing_email_address LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['billing_email_address'] ?? ''))) . "')";}

    if (($_SESSION['software']['ecommerce']['view_orders']['opt_in_status'] ?? '') == 'opt_in') {
        $where .= " AND (orders.opt_in = '1')";
    } else if (($_SESSION['software']['ecommerce']['view_orders']['opt_in_status'] ?? '') == 'opt_out') {
        $where .= " AND (orders.opt_in = '0')";
    }

    if (($_SESSION['software']['ecommerce']['view_orders']['po_number'] ?? '')) {$where .= " AND (orders.po_number LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['po_number'] ?? ''))) . "')";}

    if (($_SESSION['software']['ecommerce']['view_orders']['tax_status'] ?? '') == 'tax_exempt') {
        $where .= " AND (orders.tax_exempt = '1')";
    } else if (($_SESSION['software']['ecommerce']['view_orders']['tax_status'] ?? '') == 'not_tax_exempt') {
        $where .= " AND (orders.tax_exempt = '0')";
    }

    if (($_SESSION['software']['ecommerce']['view_orders']['ship_to_name'] ?? '')) {$where .= " AND (ship_tos.ship_to_name LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['ship_to_name'] ?? ''))) . "')"; $shipping = true;}
    if (($_SESSION['software']['ecommerce']['view_orders']['shipping_salutation'] ?? '')) {$where .= " AND (ship_tos.salutation LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['shipping_salutation'] ?? ''))) . "')"; $shipping = true;}
    if (($_SESSION['software']['ecommerce']['view_orders']['shipping_first_name'] ?? '')) {$where .= " AND (ship_tos.first_name LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['shipping_first_name'] ?? ''))) . "')"; $shipping = true;}
    if (($_SESSION['software']['ecommerce']['view_orders']['shipping_last_name'] ?? '')) {$where .= " AND (ship_tos.last_name LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['shipping_last_name'] ?? ''))) . "')"; $shipping = true;}
    if (($_SESSION['software']['ecommerce']['view_orders']['shipping_company'] ?? '')) {$where .= " AND (ship_tos.company LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['shipping_company'] ?? ''))) . "')"; $shipping = true;}
    if (($_SESSION['software']['ecommerce']['view_orders']['shipping_address_1'] ?? '')) {$where .= " AND (ship_tos.address_1 LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['shipping_address_1'] ?? ''))) . "')"; $shipping = true;}
    if (($_SESSION['software']['ecommerce']['view_orders']['shipping_address_2'] ?? '')) {$where .= " AND (ship_tos.address_2 LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['shipping_address_2'] ?? ''))) . "')"; $shipping = true;}
    if (($_SESSION['software']['ecommerce']['view_orders']['shipping_city'] ?? '')) {$where .= " AND (ship_tos.city LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['shipping_city'] ?? ''))) . "')"; $shipping = true;}
    if (($_SESSION['software']['ecommerce']['view_orders']['shipping_state'] ?? '')) {$where .= " AND ((ship_tos.state LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['shipping_state'] ?? ''))) . "') OR (shipping_states.name LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['shipping_state'] ?? ''))) . "'))"; $shipping = true;}
    if (($_SESSION['software']['ecommerce']['view_orders']['shipping_zip_code'] ?? '')) {$where .= " AND (ship_tos.zip_code LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['shipping_zip_code'] ?? ''))) . "')"; $shipping = true;}
    if (($_SESSION['software']['ecommerce']['view_orders']['shipping_country'] ?? '')) {$where .= " AND ((ship_tos.country LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['shipping_country'] ?? ''))) . "') OR (shipping_countries.name LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['shipping_country'] ?? ''))) . "')" . pg_order_country_filter_sql('ship_tos.country', $_SESSION['software']['ecommerce']['view_orders']['shipping_country']) . ")"; $shipping = true;}
    
    // If address type has not been set yet, then set it to any by default.
    if (isset($_SESSION['software']['ecommerce']['view_orders']['address_type']) == false) {
        $_SESSION['software']['ecommerce']['view_orders']['address_type'] = 'any';
    }

    if ((($_SESSION['software']['ecommerce']['view_orders']['address_type'] ?? '') == '') || (($_SESSION['software']['ecommerce']['view_orders']['address_type'] ?? '') == 'residential') || (($_SESSION['software']['ecommerce']['view_orders']['address_type'] ?? '') == 'business')) {
        $where .= " AND (ship_tos.address_type = '" . escape(($_SESSION['software']['ecommerce']['view_orders']['address_type'] ?? '')) . "')";
        $shipping = true;
    }
    
    if (($_SESSION['software']['ecommerce']['view_orders']['shipping_phone_number'] ?? '')) {$where .= " AND (ship_tos.phone_number LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['shipping_phone_number'] ?? ''))) . "')"; $shipping = true;}
    if (($_SESSION['software']['ecommerce']['view_orders']['arrival_date_code'] ?? '')) {$where .= " AND (ship_tos.arrival_date_code LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['arrival_date_code'] ?? ''))) . "')"; $shipping = true;}
    if (($_SESSION['software']['ecommerce']['view_orders']['shipping_method_code'] ?? '')) {$where .= " AND (ship_tos.shipping_method_code LIKE '" . escape(pg_list_like_pattern(($_SESSION['software']['ecommerce']['view_orders']['shipping_method_code'] ?? ''))) . "')"; $shipping = true;}

    // If shipping status has not been set yet, then set it to any by default.
    if (isset($_SESSION['software']['ecommerce']['view_orders']['shipping_status']) == false) {
        $_SESSION['software']['ecommerce']['view_orders']['shipping_status'] = 'any';
    }

    if (($_SESSION['software']['ecommerce']['view_orders']['shipping_status'] ?? '') == 'shipped') {
        $where .=
            " AND
            ((SELECT COUNT(*)
            FROM order_items
            WHERE
                (order_items.order_id = orders.id)
                AND (order_items.ship_to_id != '0')
                AND (order_items.quantity > order_items.shipped_quantity)) = 0)";

    } else if (($_SESSION['software']['ecommerce']['view_orders']['shipping_status'] ?? '') == 'unshipped') {
        $where .=
            " AND
            ((SELECT COUNT(*)
            FROM order_items
            WHERE
                (order_items.order_id = orders.id)
                AND (order_items.ship_to_id != '0')
                AND (order_items.quantity > order_items.shipped_quantity)) > 0)";
    }

    if ((ECOMMERCE_MULTICURRENCY === true) && (($_SESSION['software']['ecommerce']['view_orders']['currency_code'] ?? ''))) {$where .= " AND (orders.currency_code = '" . escape(($_SESSION['software']['ecommerce']['view_orders']['currency_code'] ?? '')) . "')";}

    if ($order_date_type === 'ship_date') {
        $shipping = true;
    }

    // if user is searching by product name, add a left join
    if (($_SESSION['software']['ecommerce']['view_orders']['product_name'] ?? '')) {
        $join_order_items = " LEFT JOIN order_items ON orders.id = order_items.order_id";
    }

    // if user is searching by a shipping field, add a left join
    if ($shipping == true) {
        $join_ship_tos = " LEFT JOIN ship_tos ON orders.id = ship_tos.order_id";
    }

    // if user is searching by billing state, add a left join
    if (($_SESSION['software']['ecommerce']['view_orders']['billing_state'] ?? '')) {
        $join_billing_states = pg_order_list_state_join('billing_states', 'orders.billing_state', 'orders.billing_country');
    }

    // if user is searching by billing country, add a left join
    if (($_SESSION['software']['ecommerce']['view_orders']['billing_country'] ?? '')) {
        $join_billing_countries = " LEFT JOIN countries as billing_countries ON orders.billing_country = billing_countries.code";
    }

    // if user is searching by shipping state, add a left join
    if (($_SESSION['software']['ecommerce']['view_orders']['shipping_state'] ?? '')) {
        $join_shipping_states = pg_order_list_state_join('shipping_states', 'ship_tos.state', 'ship_tos.country');
    }

    // if user is searching by shipping country, add a left join
    if (($_SESSION['software']['ecommerce']['view_orders']['shipping_country'] ?? '')) {
        $join_shipping_countries = " LEFT JOIN countries as shipping_countries ON ship_tos.country = shipping_countries.code";
    }
}

// The question of "Mark Shipped Selected" promises the shipping e-mail only
// where an enabled "Order Shipped" e-mail sends it; with none it warns and
// offers "Set it up"; where a flow took the profile over it says neither.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');
$mark_shipped_mail = pg_order_shipped_mail_status();

if ($mark_shipped_mail === 'ready') {
    $output_mark_shipped_confirm = 'data-confirm-content="' . h(lang('The selected order(s) will be marked shipped today and their customers sent the shipping e-mail. Orders that already have a tracking number are skipped.')) . '"';
} elseif ($mark_shipped_mail === 'none') {
    $output_mark_shipped_confirm = 'data-confirm-content="' . h(lang('The selected order(s) will be marked shipped today. Orders that already have a tracking number are skipped.') . ' ' . lang('No shipping e-mail is set up: the customer will not be told.')) . '"'
        . ' data-confirm-link-href="view_email_campaign_profiles.php" data-confirm-link-text="' . h(lang('Set it up')) . '"';
} else {
    $output_mark_shipped_confirm = 'data-confirm-content="' . h(lang('The selected order(s) will be marked shipped today. Orders that already have a tracking number are skipped.')) . '"';
}

//if parasut configuration enabled from site settings.
//output export for parasut.
$output_generate_xlsl_button = '';

// Carrier labels of the selected orders (shipment_label.php), shown for a
// carrier label service or a marketplace account whose labels it makes:
// open the missing ones, print them all as one PDF in a new tab, or download the
// ZPL ones as one .zpl file for a thermal printer.
$output_shipment_label_buttons = '';

if (pg_shipment_labels_ready() && (pg_shipment_label_drivers() || pg_shipment_label_marketplace_offers())) {
    // Only a marketplace account: no shipment is bought, Trendyol's label is fetched.
    $shipment_label_confirm = pg_shipment_label_drivers()
        ? lang('A shipment is opened and its label bought at the carrier label service for every address of the selected orders that has no label yet, 20 at a time. Continue?')
        : lang('A Trendyol common label is fetched for every qualifying package of the selected orders that has no label yet, 20 at a time. Continue?');
    $output_shipment_label_buttons =
        '<button type="submit" formaction="shipment_label.php" name="label_request" value="bulk_create" title="' . h(lang('Create Labels')) . '" class="btn btn-sm btn-solid theme-secondary" data-confirm-content="' . h($shipment_label_confirm) . '"><i class="bi bi-upc-scan me-1" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Create Labels') . '</span></button>
        <button type="submit" formaction="shipment_label.php" formtarget="_blank" name="label_request" value="bulk_print" title="' . h(lang('Print Labels')) . '" class="btn btn-sm btn-solid theme-secondary"><i class="bi bi-printer me-1" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Print Labels') . '</span></button>
        <button type="submit" formaction="shipment_label.php" name="label_request" value="bulk_zpl" title="' . h(lang('Download ZPL Labels')) . '" class="btn btn-sm btn-solid theme-secondary"><i class="bi bi-download me-1" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Download ZPL Labels') . '</span></button>';
}

// A carrier pickup for the active labels of the selected orders: a dialog
// inside the list form asks the date and window (shipment_label.php).
$output_shipment_pickup_dialog = '';

if ($output_shipment_label_buttons !== '' && pg_shipment_label_pickup_drivers()) {
    $output_shipment_label_buttons .= '
        <button type="button" class="no-submit btn btn-sm btn-solid theme-secondary" data-bs-toggle="dialog" data-bs-target="#shipment_pickup_dialog" title="' . h(lang('Request Pickup')) . '"><i class="bi bi-truck me-1" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Request Pickup') . '</span></button>';
    $output_shipment_pickup_dialog = pg_shipment_label_pickup_dialog('shipment_pickup_dialog', '', 'bulk_pickup');
}
$output_xlsl_setup_modal = '';
if(defined('ENABLE_PARASUT') && ENABLE_PARASUT != 0){
    $output_xlsl_setup_modal = 
    '<dialog id="xlsl_setup_modal" class="dialog" aria-labelledby="xlsl_setup_title">
                <div class="dialog-header">
                    <h5 class="dialog-title" id="xlsl_setup_title">' . lang('Options & Confirmation') . '</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
                </div>
                <div class="dialog-body">
                    <div class="row">
                        <div class="col-12 my-3">
                            <label class="form-label" for="tax_rate_included_for_parasut">' . lang('Product Tax Type') . '</label>
                            <div class="form-field">
                                <input class="check" type="checkbox" id="tax_rate_included_for_parasut" name="tax_rate_included_for_parasut" value="1" />
                                <label class="" for="tax_rate_included_for_parasut">' . lang('Product taxes included in the product price') . '</label>
                                <div class="form-text fg-info">' . lang('If you are determining product prices by adding tax amounts, select this checkbox.') . '</div>
                            </div>
                        </div>
                        <div class="col-12 my-1">
                            <label class="form-label" for="tax_rate_for_parasut">' . lang('Products Tax Rate') . '</label>
                            <label class="form-control form-adorn form-adorn-end w-auto">
                                <span class="form-adorn-text" aria-hidden="true">%</span><input type="number" id="tax_rate_for_parasut" name="tax_rate_for_parasut" class="form-ghost text-end" value="20" placeholder="20" min="0" max="100" step="0.01" />
                            </label>
                            <div class="form-text text-end">' . lang('Each product is processed at its tax-deducted price and tax rates are processed in a separate column.') . '</div>
                        </div>
                    </div>
                </div>
                <div class="dialog-footer">
                <p>' . lang('Do you approve to create 2 excel files suitable for using the selected orders in Paraşüt application?') . '</p>
                    <button type="button" class="no-submit btn btn-solid theme-secondary" data-bs-dismiss="dialog">' . lang('Close') . '</button>
                    <button type="button" name="submit_data" value="Export Orders For Parasut" class="btn btn-solid theme-success" data-wait-text="' . h(lang('Preparing the export file. Please wait.')) . '" data-error-text="' . h(lang('The export file could not be created. Please try again.')) . '"><i class="bi bi-check-lg me-3" aria-hidden="true"></i>' . lang(array('string'=>'Confirm') ) . '</button>
                </div>
    </dialog>';
    $output_generate_xlsl_button = '<button type="button" class="no-submit btn btn-sm btn-solid theme-success" data-bs-toggle="dialog" data-bs-target="#xlsl_setup_modal" title="' . h(lang('Export for Parasut Selected')) . '"><i class="bi bi-file-earmark-spreadsheet me-1" aria-hidden="true"></i><span class="pg-btn-label">' . lang(array('string'=>'Export for Parasut Selected') ) . '</span></button>';
}

// The product and shipping filters join order_items and ship_tos, one row
// per item or recipient of an order. The export queries read one table's
// rows, so with a join in place an order (or recipient, item, tracking
// number) that matches more than once is selected once. Without a join the
// rows are unique already and no temporary table is paid for.
$export_distinct = (($join_order_items !== '') || ($join_ship_tos !== '')) ? 'DISTINCT ' : '';

// The orders the list shows (same joins and conditions as its count), one row
// each: the joins for the advanced filters can repeat an order, so every
// figure of the strip and of Summary is taken over this distinct set.
// Its total is in base units (pg_order_base_sql()), so every sum over it
// adds one currency.
$orders_filtered_select = "SELECT DISTINCT orders.id, " . pg_order_base_sql('orders.total') . " AS total, orders.order_date, orders.payment_method, " . (pg_schema_has('orders', 'type') ? 'orders.type' : "'' AS type") . "
    FROM orders
    LEFT JOIN user ON orders.user_id = user.user_id
    LEFT JOIN contacts on orders.contact_id = contacts.id
    $join_order_items
    $join_ship_tos
    $join_billing_states
    $join_billing_countries
    $join_shipping_states
    $join_shipping_countries
    $where
    $sql_status";
$orders_filtered_sql = $orders_filtered_select . "
    $sql_type";

// The same orders without the quick filter: what the quick filters count.
$orders_quick_base_sql = $orders_filtered_select . "
    $sql_type_without_quick";

// The same orders over the period before (the change figures).
// $where starts with $where_period; only that first part is swapped.
$orders_previous_sql = substr_replace($orders_filtered_sql, $where_previous_period, (int) strpos($orders_filtered_sql, $where_period), strlen($where_period));

// Summary under the figure strip, read only when it is opened: the best
// sellers by quantity, named as the catalog names them (order_items.product_name
// is the SKU), and the orders by payment method. A counter sale keeps its
// payment in the ERP's receipts, not on the order: it counts as a counter
// sale, not as "None". Answered as markup for the strip's script.
if (($_GET['summary'] ?? '') === '1') {
    $top_products = array();

    foreach ((array) db_items(
        "SELECT
            order_items.product_id,
            MAX(COALESCE(NULLIF(products.short_description, ''), order_items.product_name)) AS name,
            SUM(order_items.quantity) AS quantity
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE order_items.order_id IN (SELECT f.id FROM ($orders_filtered_sql) AS f)
        GROUP BY order_items.product_id
        ORDER BY quantity DESC
        LIMIT 5") as $top_row) {

        $top_products[] = array('label' => trim(strip_tags((string) $top_row['name'])), 'value' => (float) $top_row['quantity']);
    }

    $payment_split = array();

    foreach ((array) db_items(
        "SELECT IF(f.payment_method = '' AND f.type = 'local', '#local', f.payment_method) AS payment_method, COUNT(*) AS n
        FROM ($orders_filtered_sql) AS f
        GROUP BY 1
        ORDER BY n DESC") as $payment_row) {

        $payment_split[] = array(
            'label' => ((string) $payment_row['payment_method'] === '#local') ? lang('Counter sale') : (((string) $payment_row['payment_method'] === '') ? lang('None') : lang((string) $payment_row['payment_method'])),
            'value' => (int) $payment_row['n'],
        );
    }

    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    print pg_order_list_summary_html($top_products, $payment_split);
    exit;
}

// if user requested to export orders, export orders
if (($_GET['submit_data'] ?? '') == 'Export Orders (multiple files)') {
    // The export marks every complete order as exported, so the button's form
    // carries the token even though it submits with GET.
    validate_token_field();

    $orders = array();
    
    // Prepare array in order to store which orders will appear in this report
    // we will use this later for dealing with custom shipping/billing form data.
    $order_ids = array();

    // get order data
    $query = "SELECT {$export_distinct}
                orders.*,
                INET_NTOA(ip_address) as ip_address,
                contacts.member_id
             FROM orders
             LEFT JOIN user ON orders.user_id = user.user_id
             LEFT JOIN contacts on orders.contact_id = contacts.id
             $join_order_items
             $join_ship_tos
             $join_billing_states
             $join_billing_countries
             $join_shipping_states
             $join_shipping_countries
             $where
             $sql_status
             $sql_type
             ORDER BY orders.id";
    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');

    while ($row = mysqli_fetch_assoc($result)) {
        $orders[] = $row;
        $order_ids[] = $row['id'];
    }

    // Initialize array that will be used for storing custom billing form data for all orders.
    $custom_billing_form_data = array();
    
    // Initialize array that will be used for storing custom field names for custom billing form data.
    $custom_billing_field_names = array();

    // Get all custom billing form data in database.
    $fields = db_items(
        "SELECT
            order_id,
            data,
            name
        FROM form_data
        WHERE
            (order_id != '0')
            AND (ship_to_id = '0')
            AND (order_item_id = '0')
        ORDER BY id ASC");

    // Loop through the fields in order to determine custom field names
    // and add fields to orders array for custom billing form data.
    foreach ($fields as $field) {
        // If this field is for an order that will appear in this export then deal with this field.
        if (in_array($field['order_id'], $order_ids) == true) {
            // If this field name has not been added to the custom field names array, then add it,
            // so we can keep track of all necessary field names
            if (in_array($field['name'], $custom_billing_field_names) == false) {
                $custom_billing_field_names[] = $field['name'];
            }
            
            // If there is not already form data for this field, then just add data to the array.
            if ((isset($custom_billing_form_data[$field['order_id']][$field['name']]) == FALSE) || ($custom_billing_form_data[$field['order_id']][$field['name']] == '')) {
                $custom_billing_form_data[$field['order_id']][$field['name']] = $field['data'];
                
            // Otherwise there is already form data for this field, so this is probably a field that supports multiple values,
            // so just append this additional value.
            } else {
                $custom_billing_form_data[$field['order_id']][$field['name']] .= ', ' . $field['data'];
            }
        }
    }

    // if multi currency is enabled
    if (ECOMMERCE_MULTICURRENCY === true) {
        $multi_currency_column_name = '"currency_code",';
    } else {
        $multi_currency_column_name = '';
    }

    // prepare first row of orders.csv data
    $order_data =
        '"order_id",' .
        '"order_number",' .
        '"custom_field_1",' .
        '"custom_field_2",' .
        '"billing_salutation",' .
        '"billing_first_name",' .
        '"billing_last_name",' .
        '"billing_email_address",' .
        '"billing_company",' .
        '"billing_address_1",' .
        '"billing_address_2",' .
        '"billing_city",' .
        '"billing_state",' .
        '"billing_zip_code",' .
        '"billing_country",' .
        '"billing_phone_number",' .
        '"billing_fax_number",' .
        '"payment_method",' .
        '"card_type",' .
        '"cardholder",' .
        '"card_number",' .
        '"expiration_month",' .
        '"expiration_year",' .
        '"card_verification_number",' .
        '"referral_source_code",' .
        '"po_number",' .
        '"tax_exempt",' .
        '"opt_in",' .
        '"subtotal",' .
        '"discount",' .
        '"tax",' .
        '"shipping",' .
        '"gift_card_discount",' .
        '"surcharge",' .
        '"total",' .
        '"commission",' .
        '"order_date",' .
        '"transaction_id",' .
        '"authorization_code",' .
        '"special_offer_code",' .
        '"reference_code",' .
        '"tracking_code",' .
        '"utm_source",' .
        '"utm_medium",' .
        '"utm_campaign",' .
        '"utm_term",' .
        '"utm_content",' .
        '"member_id",' .
        '"affiliate_code",' .
        $multi_currency_column_name .
        '"http_referer",' .
        '"ip_address",' .
        '"installment_charges"';

    // Loop through the custom billing field names in order to
    // output them in the first row of the orders.csv data.
    foreach ($custom_billing_field_names as $custom_billing_field_name) {
        $order_data .= ',"' . csv_cell($custom_billing_field_name) . '"';
    }
    
    $order_data .= "\n";

    // Orders the export moved to exported and orders whose card data it
    // cleared, for the Site Log lines written after the loop.
    $number_of_exported_orders = 0;
    $number_of_card_data_cleared = 0;

    // Loop through all orders in order to prepare CSV rows.
    foreach ($orders as $order) {
        // for each value in the row
        foreach ($order as $key => $value) {
           // replace quotation mark with two quotation marks
           $value = str_replace('"', '""', $value);
           // set new value
           $order[$key] = $value;
        }
        
        $card_number = $order['card_number'];
        
        // if the credit card number is encrypted
        if ((mb_substr($card_number, 0, 1) != '*') && (mb_strlen($card_number) > 16)) {
            // if encryption is enabled, then decrypt the credit card number
            if (
                (defined('ENCRYPTION_KEY') == TRUE)
                && (extension_loaded('openssl') == TRUE)
            ) {
                $card_number = decrypt_credit_card_number($card_number, ENCRYPTION_KEY);
                
                // if the credit card number is not numeric, then there was a decryption error
                if (is_numeric($card_number) == FALSE) {
                    $card_number = '[decryption error]';

                // else the credit card number was decrypted successfully,
                // so if the user does not have access to view card data,
                // then protect the credit card number
                } else if (($user['role'] == 3) && ($user['view_card_data'] == FALSE)) {
                    $card_number = protect_credit_card_number($card_number);
                }
                
            // else encryption is disabled, so output error
            } else {
                $card_number = '[decryption error]';
            }
        }
        
        $card_verification_number = $order['card_verification_number'];
        
        // if the card verification number is not already protected,
        // and the user does not have access to view card data,
        // then protect it
        if (
            (mb_substr($card_verification_number, 0, 1) != '*')
            && (($user['role'] == 3) && ($user['view_card_data'] == FALSE))
        ) {
            $card_verification_number = protect_card_verification_number($card_verification_number);
        }

        if ($order['tax_exempt']) {
            $tax_exempt = 'yes';
        } else {
            $tax_exempt = 'no';
        }

        if ($order['opt_in']) {
            $opt_in = 'yes';
        } else {
            $opt_in = 'no';
        }

        // if multi currency is enabled
        if (ECOMMERCE_MULTICURRENCY === true) {
            $currency_code = '"' . pg_csv_formula_guard($order['currency_code']) . '",';
        } else {
            $currency_code = '';
        }
        
        $ip_address = $order['ip_address'];
        
        // if the IP address is 0.0.0.0, then we don't know the IP address, so set the value to empty string
        if ($ip_address == '0.0.0.0') {
            $ip_address = '';
        }

        // prepare row for orders.csv data
        $order_data .=
            '"' . $order['id'] . '",' .
            '"' . $order['order_number'] . '",' .
            '"' . pg_csv_formula_guard($order['custom_field_1']) . '",' .
            '"' . pg_csv_formula_guard($order['custom_field_2']) . '",' .
            '"' . pg_csv_formula_guard($order['billing_salutation']) . '",' .
            '"' . pg_csv_formula_guard($order['billing_first_name']) . '",' .
            '"' . pg_csv_formula_guard($order['billing_last_name']) . '",' .
            '"' . pg_csv_formula_guard($order['billing_email_address']) . '",' .
            '"' . pg_csv_formula_guard($order['billing_company']) . '",' .
            '"' . pg_csv_formula_guard($order['billing_address_1']) . '",' .
            '"' . pg_csv_formula_guard($order['billing_address_2']) . '",' .
            '"' . pg_csv_formula_guard($order['billing_city']) . '",' .
            '"' . pg_csv_formula_guard($order['billing_state']) . '",' .
            '"' . pg_csv_formula_guard($order['billing_zip_code']) . '",' .
            '"' . pg_csv_formula_guard($order['billing_country']) . '",' .
            '"' . pg_csv_formula_guard($order['billing_phone_number']) . '",' .
            '"' . pg_csv_formula_guard($order['billing_fax_number']) . '",' .
            '"' . pg_csv_formula_guard($order['payment_method']) . '",' .
            '"' . pg_csv_formula_guard($order['card_type']) . '",' .
            '"' . pg_csv_formula_guard($order['cardholder']) . '",' .
            '"' . pg_order_export_card_cell($card_number) . '",' .
            '"' . pg_csv_formula_guard($order['expiration_month']) . '",' .
            '"' . pg_csv_formula_guard($order['expiration_year']) . '",' .
            '"' . pg_csv_formula_guard($card_verification_number) . '",' .
            '"' . pg_csv_formula_guard($order['referral_source_code']) . '",' .
            '"' . pg_csv_formula_guard($order['po_number']) . '",' .
            '"' . $tax_exempt . '",' .
            '"' . $opt_in . '",' .
            '"' . sprintf("%01.2lf", $order['subtotal'] / 100) . '",' .
            '"' . sprintf("%01.2lf", $order['discount'] / 100) . '",' .
            '"' . sprintf("%01.2lf", $order['tax'] / 100) . '",' .
            '"' . sprintf("%01.2lf", $order['shipping'] / 100) . '",' .
            '"' . sprintf("%01.2lf", $order['gift_card_discount'] / 100) . '",' .
            '"' . sprintf("%01.2lf", $order['surcharge'] / 100) . '",' .
            '"' . sprintf("%01.2lf", $order['total'] / 100) . '",' .
            '"' . sprintf("%01.2lf", $order['commission'] / 100) . '",' .
            '"' . pg_csv_export_time($order['order_date']) . '",' .
            '"' . pg_csv_formula_guard($order['transaction_id']) . '",' .
            '"' . pg_csv_formula_guard($order['authorization_code']) . '",' .
            '"' . pg_csv_formula_guard($order['special_offer_code']) . '",' .
            '"' . pg_csv_formula_guard($order['reference_code']) . '",' .
            '"' . pg_csv_formula_guard($order['tracking_code']) . '",' .
            '"' . pg_csv_formula_guard($order['utm_source']) . '",' .
            '"' . pg_csv_formula_guard($order['utm_medium']) . '",' .
            '"' . pg_csv_formula_guard($order['utm_campaign']) . '",' .
            '"' . pg_csv_formula_guard($order['utm_term']) . '",' .
            '"' . pg_csv_formula_guard($order['utm_content']) . '",' .
            '"' . pg_csv_formula_guard($order['member_id']) . '",' .
            '"' . pg_csv_formula_guard($order['affiliate_code']) . '",' .
            $currency_code .
            '"' . pg_csv_formula_guard($order['http_referer']) . '",' .
            '"' . pg_csv_formula_guard($ip_address) . '",' .
            '"' . sprintf("%01.2lf", $order['installment_charges'] / 100) . '"';

        // Loop through the custom billing field names in order to
        // output custom billing form data for this order row.
        foreach ($custom_billing_field_names as $custom_billing_field_name) {
            $order_data .= ',"' . csv_cell($custom_billing_form_data[$order['id']][$custom_billing_field_name] ?? '') . '"';
        }

        $order_data .= "\n";

        // If the status of this order is complete, then update the status to be exported.
        if ($order['status'] == 'complete') {
            db(pg_order_export_mark_sql($order['id']));

            // Only the status changed, so the line is written from what the
            // export read rather than reading thousands of rows again. An
            // order listed twice (a product name search joins its items) is
            // changed, and recorded, once.
            if (mysqli_affected_rows(db::$con) > 0) {
                $number_of_exported_orders++;

                if (function_exists('pg_audit')) {
                    pg_audit('update', 'order', (int) $order['id'], array('status' => 'complete'), array('status' => 'exported'), pg_audit_label_of('orders', $order));
                }
            }
        }

        // An exported order is processed: the card data the file carried
        // leaves the order (the number masked, the security code emptied).
        if (pg_card_data_needs_clearing($order['card_number'], $order['card_verification_number'])) {
            if (pg_order_card_data_clear($order['id'])) {
                $number_of_card_data_cleared++;
            }
        }
    }

    if ($number_of_exported_orders > 0) {
        log_activity(lang(array('string' => '{var:1} order(s) were exported.', 'vars' => array(pg_format_number($number_of_exported_orders, 0)))), $_SESSION['sessionusername']);
    }

    if ($number_of_card_data_cleared > 0) {
        log_activity(lang(array('string' => 'Card data was removed from {var:1} order(s).', 'vars' => array(pg_format_number($number_of_card_data_cleared, 0)))), $_SESSION['sessionusername']);
    }
    
    // get all custom shipping form data in database
    $query =
        "SELECT
            order_id,
            ship_to_id,
            data,
            name
        FROM form_data
        WHERE ship_to_id != '0'
        ORDER BY id ASC";
    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
    
    // initialize array that will be used for storing custom shipping form data for ship tos
    $ship_tos = array();
    
    // initialize array that will be used for storing custom field names for custom shipping form data
    $custom_field_names = array();
    
    // loop through the fields in order to determine custom field names and add fields to ship tos array for custom shipping form data
    while ($field = mysqli_fetch_assoc($result)) {
        // if this field is for an order that will appear in this export then deal with this field
        if (in_array($field['order_id'], $order_ids) == TRUE) {
            // if this field name has not been added to the custom field names array, then add it,
            // so we can keep track of all necessary field names
            if (in_array($field['name'], $custom_field_names) == FALSE) {
                $custom_field_names[] = $field['name'];
            }
            
            // if there is not already form data for this field in the ship tos array, then just add data to the array
            if ((isset($ship_tos[$field['ship_to_id']][$field['name']]) == FALSE) || ($ship_tos[$field['ship_to_id']][$field['name']] == '')) {
                $ship_tos[$field['ship_to_id']][$field['name']] = $field['data'];
                
            // else there is already form data for this field, so this is probably a field that supports multiple values,
            // so just append this additional value
            } else {
                $ship_tos[$field['ship_to_id']][$field['name']] .= ', ' . $field['data'];
            }
        }
    }

    // prepare first row of ship_tos.csv data
    $ship_to_data =
        '"ship_to_id",' .
        '"order_id",' .
        '"order_number",' .
        '"ship_to_name",' .
        '"salutation",' .
        '"first_name",' .
        '"last_name",' .
        '"company",' .
        '"address_1",' .
        '"address_2",' .
        '"city",' .
        '"state",' .
        '"zip_code",' .
        '"country",' .
        '"address_type",' .
        '"arrival_date_code",' .
        '"arrival_date",' .
        '"ship_date",' .
        '"delivery_date",' .
        '"shipping_method_code",' .
        '"shipping_cost"';
    
    // loop through the custom field names in order to output them in the first row of ship_tos.csv data
    foreach ($custom_field_names as $custom_field_name) {
        $ship_to_data .= ',"' . csv_cell($custom_field_name) . '"';
    }
    
    $ship_to_data .= "\n";

    // get ship to data
    $query =
        "SELECT {$export_distinct}
            ship_tos.*,
            orders.order_number
        FROM ship_tos
        LEFT JOIN orders on ship_tos.order_id = orders.id
        LEFT JOIN user ON orders.user_id = user.user_id
        LEFT JOIN contacts on orders.contact_id = contacts.id
        $join_order_items
        $join_billing_states
        $join_billing_countries
        $join_shipping_states
        $join_shipping_countries
        $where
        $sql_status
        $sql_type
        ORDER BY ship_tos.order_id, ship_tos.id";
    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');

    // assume that there is not a ship to until we find one
    $ship_to_exists = false;

    while ($row = mysqli_fetch_assoc($result)) {
        // for each value in the row
        foreach ($row as $key => $value) {
           // replace quotation mark with two quotation marks
           $value = str_replace('"', '""', $value);
           // set new value
           $row[$key] = $value;
        }
        
        // if this shipping address is verified, then convert salutation and country to all uppercase
        if ($row['address_verified'] == 1) {
            $row['salutation'] = mb_strtoupper($row['salutation']);
            $row['country'] = mb_strtoupper($row['country']);
        }

        // prepare row for ship_tos.csv data
        $ship_to_data .=
            '"' . $row['id'] . '",' .
            '"' . $row['order_id'] . '",' .
            '"' . $row['order_number'] . '",' .
            '"' . pg_csv_formula_guard($row['ship_to_name']) . '",' .
            '"' . pg_csv_formula_guard($row['salutation']) . '",' .
            '"' . pg_csv_formula_guard($row['first_name']) . '",' .
            '"' . pg_csv_formula_guard($row['last_name']) . '",' .
            '"' . pg_csv_formula_guard($row['company']) . '",' .
            '"' . pg_csv_formula_guard($row['address_1']) . '",' .
            '"' . pg_csv_formula_guard($row['address_2']) . '",' .
            '"' . pg_csv_formula_guard($row['city']) . '",' .
            '"' . pg_csv_formula_guard($row['state']) . '",' .
            '"' . pg_csv_formula_guard($row['zip_code']) . '",' .
            '"' . pg_csv_formula_guard($row['country']) . '",' .
            '"' . pg_csv_formula_guard($row['address_type']) . '",' .
            '"' . pg_csv_formula_guard($row['arrival_date_code']) . '",' .
            '"' . pg_order_export_date_cell($row['arrival_date']) . '",' .
            '"' . pg_order_export_date_cell($row['ship_date']) . '",' .
            '"' . pg_order_export_date_cell($row['delivery_date']) . '",' .
            '"' . pg_csv_formula_guard($row['shipping_method_code']) . '",' .
            '"' . sprintf("%01.2lf", $row['shipping_cost'] / 100) . '"';
        
        // loop through the custom field names in order to output custom shipping form data for this ship to row
        foreach ($custom_field_names as $custom_field_name) {
            $ship_to_data .= ',"' . csv_cell($ship_tos[$row['id']][$custom_field_name] ?? '') . '"';
        }
        
        $ship_to_data .= "\n";

        $ship_to_exists = true;
    }

    $output_custom_field_1_heading = '';

    // If the first custom product field is active, then output heading for it.
    if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_1_LABEL != '') {
        $output_custom_field_1_heading = '"' . csv_cell(ECOMMERCE_CUSTOM_PRODUCT_FIELD_1_LABEL) . '",';
    }

    $output_custom_field_2_heading = '';

    // If the second custom product field is active, then output heading for it.
    if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_2_LABEL != '') {
        $output_custom_field_2_heading = '"' . csv_cell(ECOMMERCE_CUSTOM_PRODUCT_FIELD_2_LABEL) . '",';
    }

    $output_custom_field_3_heading = '';

    // If the third custom product field is active, then output heading for it.
    if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_3_LABEL != '') {
        $output_custom_field_3_heading = '"' . csv_cell(ECOMMERCE_CUSTOM_PRODUCT_FIELD_3_LABEL) . '",';
    }

    $output_custom_field_4_heading = '';

    // If the fourth custom product field is active, then output heading for it.
    if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_4_LABEL != '') {
        $output_custom_field_4_heading = '"' . csv_cell(ECOMMERCE_CUSTOM_PRODUCT_FIELD_4_LABEL) . '",';
    }

    // prepare first row of order_items.csv data
    $order_item_data =
        '"order_item_id",' .
        '"order_id",' .
        '"order_number",' .
        '"ship_to_id",' .
        '"product_name",' .
        '"quantity",' .
        '"shipped_quantity",' .
        '"price",' .
        '"tax",' .
        '"recurring_payment_period",' .
        '"recurring_number_of_payments",' .
        '"recurring_start_date",' .
        $output_custom_field_1_heading .
        $output_custom_field_2_heading .
        $output_custom_field_3_heading .
        $output_custom_field_4_heading .
        '"notes"' . "\n";

    // get order item data
    $query =
        "SELECT {$export_distinct}
            order_items.*,
            orders.order_number,
            products.custom_field_1,
            products.custom_field_2,
            products.custom_field_3,
            products.custom_field_4,
            products.notes
        FROM order_items
        LEFT JOIN orders on order_items.order_id = orders.id
        LEFT JOIN user ON orders.user_id = user.user_id
        LEFT JOIN contacts on orders.contact_id = contacts.id
        LEFT JOIN products on order_items.product_id = products.id
        $join_ship_tos
        $join_billing_states
        $join_billing_countries
        $join_shipping_states
        $join_shipping_countries
        $where
        $sql_status
        $sql_type
        ORDER BY order_items.order_id, order_items.id";
    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');

    while ($row = mysqli_fetch_assoc($result)) {
        // for each value in the row
        foreach ($row as $key => $value) {
           // replace quotation mark with two quotation marks
           $value = str_replace('"', '""', $value);
           // set new value
           $row[$key] = $value;
        }
        
        $shipped_quantity = '';
        
        // if shipped quantity should be shown then show it
        if ($row['show_shipped_quantity'] == 1) {
            $shipped_quantity = $row['shipped_quantity'];
        }
        
        $recurring_payment_period = '';
        $recurring_number_of_payments = '';
        $recurring_start_date = '';

        // if order item is a recurring order item, then prepare values
        if ($row['recurring_payment_period'] != '') {
            $recurring_payment_period = $row['recurring_payment_period'];
            $recurring_number_of_payments = $row['recurring_number_of_payments'];
            $recurring_start_date = prepare_form_data_for_output($row['recurring_start_date'], 'date');
        }

        $output_custom_field_1 = '';

        // If the first custom product field is active, then output value for it.
        if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_1_LABEL != '') {
            $output_custom_field_1 = '"' . pg_csv_formula_guard($row['custom_field_1']) . '",';
        }

        $output_custom_field_2 = '';

        // If the second custom product field is active, then output value for it.
        if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_2_LABEL != '') {
            $output_custom_field_2 = '"' . pg_csv_formula_guard($row['custom_field_2']) . '",';
        }

        $output_custom_field_3 = '';

        // If the third custom product field is active, then output value for it.
        if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_3_LABEL != '') {
            $output_custom_field_3 = '"' . pg_csv_formula_guard($row['custom_field_3']) . '",';
        }

        $output_custom_field_4 = '';

        // If the fourth custom product field is active, then output value for it.
        if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_4_LABEL != '') {
            $output_custom_field_4 = '"' . pg_csv_formula_guard($row['custom_field_4']) . '",';
        }

        // prepare row for order_items.csv data
        $order_item_data .=
            '"' . $row['id'] . '",' .
            '"' . $row['order_id'] . '",' .
            '"' . $row['order_number'] . '",' .
            '"' . $row['ship_to_id'] . '",' .
            '"' . pg_csv_formula_guard($row['product_name']) . '",' .
            '"' . $row['quantity'] . '",' .
            '"' . $shipped_quantity . '",' .
            '"' . sprintf("%01.2lf", $row['price'] / 100) . '",' .
            '"' . sprintf("%01.2lf", pg_order_export_line_tax($row['order_id'], $row['id']) / 100) . '",' .
            '"' . pg_csv_formula_guard($recurring_payment_period) . '",' .
            '"' . $recurring_number_of_payments . '",' .
            '"' . $recurring_start_date . '",' .
            $output_custom_field_1 .
            $output_custom_field_2 .
            $output_custom_field_3 .
            $output_custom_field_4 .
            '"' . pg_csv_formula_guard($row['notes']) . '"' . "\n";
    }
    
    $shipping_tracking_number_data = '';

    // get shipping tracking numbers
    $query =
        "SELECT {$export_distinct}
            shipping_tracking_numbers.id,
            shipping_tracking_numbers.order_id,
            orders.order_number,
            shipping_tracking_numbers.ship_to_id,
            shipping_tracking_numbers.number
        FROM shipping_tracking_numbers
        LEFT JOIN orders on shipping_tracking_numbers.order_id = orders.id
        LEFT JOIN user ON orders.user_id = user.user_id
        LEFT JOIN contacts on orders.contact_id = contacts.id
        $join_order_items
        $join_ship_tos
        $join_billing_states
        $join_billing_countries
        $join_shipping_states
        $join_shipping_countries
        $where
        $sql_status
        $sql_type
        ORDER BY shipping_tracking_numbers.order_id, shipping_tracking_numbers.id";
    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
    $shipping_tracking_numbers = mysqli_fetch_items($result);
    
    // if there is at least one shipping tracking number, then prepare CSV data
    if (count($shipping_tracking_numbers) > 0) {
        // prepare first row of shipping_tracking_numbers.csv data
        $shipping_tracking_number_data .=
            '"shipping_tracking_number_id",' .
            '"order_id",' .
            '"order_number",' .
            '"ship_to_id",' .
            '"number"' . "\n";
            
        // loop through the shipping tracking numbers in order to prepare CSV data
        foreach ($shipping_tracking_numbers as $shipping_tracking_number) {
            // prepare row for shipping_tracking_numbers.csv data
            $shipping_tracking_number_data .=
                '"' . $shipping_tracking_number['id'] . '",' .
                '"' . $shipping_tracking_number['order_id'] . '",' .
                '"' . $shipping_tracking_number['order_number'] . '",' .
                '"' . $shipping_tracking_number['ship_to_id'] . '",' .
                '"' . csv_cell($shipping_tracking_number['number']) . '"' . "\n";
        }
    }
    
    $zipfile = new zipfile();

    $zipfile->add_file("\xEF\xBB\xBF" . $order_data, 'orders.csv');

    // if at least one ship to exists, then include ship tos file
    if ($ship_to_exists == true) {
        $zipfile->add_file("\xEF\xBB\xBF" . $ship_to_data, 'ship_tos.csv');
    }

    $zipfile->add_file("\xEF\xBB\xBF" . $order_item_data, 'order_items.csv');
    
    // if there is at least one shipping tracking number, then include file for it
    if ($shipping_tracking_number_data != '') {
        $zipfile->add_file("\xEF\xBB\xBF" . $shipping_tracking_number_data, 'shipping_tracking_numbers.csv');
    }

    header("Content-type: application/octet-stream");
    header("Content-disposition: attachment; filename=orders.zip");
    print $zipfile->file();

} else if ((($_GET['submit_data'] ?? '') == 'Export Orders (single file)') || pg_list_excel_asked()) {
    // Same status change as the multiple-file export, same token requirement.
    validate_token_field();

    // get orders
    $query =
        "SELECT {$export_distinct}
            orders.id,
            orders.order_number,
            orders.custom_field_1,
            orders.custom_field_2,
            orders.billing_salutation,
            orders.billing_first_name,
            orders.billing_last_name,
            orders.billing_email_address,
            orders.billing_company,
            orders.billing_address_1,
            orders.billing_address_2,
            orders.billing_city,
            orders.billing_state,
            orders.billing_zip_code,
            orders.billing_country,
            orders.billing_phone_number,
            orders.billing_fax_number,
            orders.payment_method,
            orders.card_type,
            orders.cardholder,
            orders.card_number,
            orders.expiration_month,
            orders.expiration_year,
            orders.card_verification_number,
            orders.referral_source_code,
            orders.po_number,
            orders.tax_exempt,
            orders.opt_in,
            orders.subtotal,
            orders.discount,
            orders.tax,
            orders.shipping,
            orders.gift_card_discount,
            orders.surcharge,
            orders.installment_charges,
            orders.total,
            orders.commission,
            orders.order_date,
            orders.transaction_id,
            orders.authorization_code,
            orders.special_offer_code,
            orders.status,
            orders.reference_code,
            orders.tracking_code,
            orders.utm_source,
            orders.utm_medium,
            orders.utm_campaign,
            orders.utm_term,
            orders.utm_content,
            orders.affiliate_code,
            orders.currency_code,
            orders.http_referer,
            INET_NTOA(ip_address) as ip_address,
            contacts.member_id
        FROM orders
        LEFT JOIN user ON orders.user_id = user.user_id
        LEFT JOIN contacts on orders.contact_id = contacts.id
        $join_order_items
        $join_ship_tos
        $join_billing_states
        $join_billing_countries
        $join_shipping_states
        $join_shipping_countries
        $where
        $sql_status
        $sql_type
        ORDER BY orders.order_number";
    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');

    $orders = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $orders[$row['id']] = $row;
        $orders[$row['id']]['order_items'] = array();
        $orders[$row['id']]['ship_tos'] = array();
        $orders[$row['id']]['custom_fields'] = array();
    }

    // get ship tos
    $query =
        "SELECT {$export_distinct}
            ship_tos.id,
            ship_tos.order_id,
            ship_tos.ship_to_name,
            ship_tos.salutation,
            ship_tos.first_name,
            ship_tos.last_name,
            ship_tos.company,
            ship_tos.address_1,
            ship_tos.address_2,
            ship_tos.city,
            ship_tos.state,
            ship_tos.zip_code,
            ship_tos.country,
            ship_tos.address_type,
            ship_tos.address_verified,
            ship_tos.arrival_date_code,
            ship_tos.arrival_date,
            ship_tos.ship_date,
            ship_tos.delivery_date,
            ship_tos.shipping_method_code,
            ship_tos.shipping_cost
        FROM ship_tos
        LEFT JOIN orders on ship_tos.order_id = orders.id
        LEFT JOIN user ON orders.user_id = user.user_id
        LEFT JOIN contacts on orders.contact_id = contacts.id
        $join_order_items
        $join_billing_states
        $join_billing_countries
        $join_shipping_states
        $join_shipping_countries
        $where
        $sql_status
        $sql_type
        ORDER BY ship_tos.id";
    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');

    // if a ship to exists, add ship tos to orders array
    if (mysqli_num_rows($result) > 0) {
        $ship_tos_exist = true;

        while ($row = mysqli_fetch_assoc($result)) {
            $orders[$row['order_id']]['ship_tos'][$row['id']] = $row;
            $orders[$row['order_id']]['ship_tos'][$row['id']]['order_items'] = array();
            $orders[$row['order_id']]['ship_tos'][$row['id']]['custom_fields'] = array();
            $orders[$row['order_id']]['ship_tos'][$row['id']]['shipping_tracking_numbers'] = array();
        }

    // else a ship to does not exist
    } else {
        $ship_tos_exist = false;
    }

    // get order items
    $query =
        "SELECT {$export_distinct}
            order_items.id,
            order_items.order_id,
            order_items.ship_to_id,
            order_items.product_name,
            products.short_description,
            order_items.quantity,
            order_items.price,
            order_items.tax,
            order_items.tax_total,
            order_items.recurring_payment_period,
            order_items.recurring_number_of_payments,
            order_items.recurring_start_date,
            order_items.show_shipped_quantity,
            order_items.shipped_quantity,
            products.custom_field_1,
            products.custom_field_2,
            products.custom_field_3,
            products.custom_field_4,
            products.notes
        FROM order_items
        LEFT JOIN orders on order_items.order_id = orders.id
        LEFT JOIN user ON orders.user_id = user.user_id
        LEFT JOIN contacts on orders.contact_id = contacts.id
        LEFT JOIN products on order_items.product_id = products.id
        $join_ship_tos
        $join_billing_states
        $join_billing_countries
        $join_shipping_states
        $join_shipping_countries
        $where
        $sql_status
        $sql_type
        ORDER BY order_items.id";
    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');

    while ($row = mysqli_fetch_assoc($result)) {
        // if order item does not have a ship to, then add order item to orders array
        if ($row['ship_to_id'] == 0) {
            $orders[$row['order_id']]['order_items'][$row['id']] = $row;

        // else order item does have a ship to, so add order item to ship tos array in orders array
        } else {
            $orders[$row['order_id']]['ship_tos'][$row['ship_to_id']]['order_items'][$row['id']] = $row;
        }
    }
    
    // get shipping tracking numbers
    $query =
        "SELECT {$export_distinct}
            shipping_tracking_numbers.id,
            shipping_tracking_numbers.order_id,
            shipping_tracking_numbers.ship_to_id,
            shipping_tracking_numbers.number
        FROM shipping_tracking_numbers
        LEFT JOIN orders on shipping_tracking_numbers.order_id = orders.id
        LEFT JOIN user ON orders.user_id = user.user_id
        LEFT JOIN contacts on orders.contact_id = contacts.id
        $join_order_items
        $join_ship_tos
        $join_billing_states
        $join_billing_countries
        $join_shipping_states
        $join_shipping_countries
        $where
        $sql_status
        $sql_type
        ORDER BY shipping_tracking_numbers.id ASC";
    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');

    while ($row = mysqli_fetch_assoc($result)) {
         $orders[$row['order_id']]['ship_tos'][$row['ship_to_id']]['shipping_tracking_numbers'][$row['id']] = $row;
    }

    // if multi currency is enabled
    if (ECOMMERCE_MULTICURRENCY === true) {
        $multi_currency_column_name = '"currency_code",';
    } else {
        $multi_currency_column_name = '';
    }

    // Initialize array that will be used for storing custom field names for custom billing form data.
    $custom_billing_field_names = array();

    // Get all custom billing form data in database.
    $fields = db_items(
        "SELECT
            order_id,
            data,
            name
        FROM form_data
        WHERE
            (order_id != '0')
            AND (ship_to_id = '0')
            AND (order_item_id = '0')
        ORDER BY id ASC");

    // Loop through the fields in order to determine custom field names
    // and add fields to orders array for custom billing form data.
    foreach ($fields as $field) {
        // If this field is for an order that will appear in this export then deal with this field.
        if (isset($orders[$field['order_id']]) == true) {
            // If this field name has not been added to the custom field names array, then add it,
            // so we can keep track of all necessary field names
            if (in_array($field['name'], $custom_billing_field_names) == false) {
                $custom_billing_field_names[] = $field['name'];
            }

            // If there is not already form data for this field, then just add data to the array.
            if ((isset($orders[$field['order_id']]['custom_fields'][$field['name']]) == false) || ($orders[$field['order_id']]['custom_fields'][$field['name']] == '')) {
                $orders[$field['order_id']]['custom_fields'][$field['name']] = $field['data'];
                
            // Otherwise there is already form data for this field, so this is probably a field that supports multiple values,
            // so just append this additional value.
            } else {
                $orders[$field['order_id']]['custom_fields'][$field['name']] .= ', ' . $field['data'];
            }
        }
    }

    // Export to Excel: the same file, its figures and dates typed.
    $money = 'money';
    pg_list_excel_capture(array(
        'order_number' => 'number', 'subtotal' => $money, 'discount' => $money, 'tax' => $money, 'shipping' => $money,
        'gift_card_discount' => $money, 'surcharge' => $money, 'total' => $money, 'commission' => $money,
        'installment_charges' => $money, 'shipping_cost' => $money, 'price' => $money, 'quantity' => 'number',
        'shipped_quantity' => 'number', 'order_date' => 'date', 'arrival_date' => 'date', 'ship_date' => 'date',
        'delivery_date' => 'date', 'recurring_start_date' => 'date',
    ), lang('Orders'));

    // initialize download dialog
    pg_csv_download_start('orders.csv');

    // prepare column headings for order records
    echo
        '"order_number",' .
        '"custom_field_1",' .
        '"custom_field_2",' .
        '"billing_salutation",' .
        '"billing_first_name",' .
        '"billing_last_name",' .
        '"billing_email_address",' .
        '"billing_company",' .
        '"billing_address_1",' .
        '"billing_address_2",' .
        '"billing_city",' .
        '"billing_state",' .
        '"billing_zip_code",' .
        '"billing_country",' .
        '"billing_phone_number",' .
        '"billing_fax_number",' .
        '"payment_method",' .
        '"card_type",' .
        '"cardholder",' .
        '"card_number",' .
        '"expiration_month",' .
        '"expiration_year",' .
        '"card_verification_number",' .
        '"referral_source_code",' .
        '"po_number",' .
        '"tax_exempt",' .
        '"opt_in",' .
        '"subtotal",' .
        '"discount",' .
        '"tax",' .
        '"shipping",' .
        '"gift_card_discount",' .
        '"surcharge",' .
        '"total",' .
        '"commission",' .
        '"order_date",' .
        '"transaction_id",' .
        '"authorization_code",' .
        '"special_offer_code",' .
        '"reference_code",' .
        '"tracking_code",' .
        '"utm_source",' .
        '"utm_medium",' .
        '"utm_campaign",' .
        '"utm_term",' .
        '"utm_content",' .
        '"member_id",' .
        '"affiliate_code",' .
        $multi_currency_column_name .
        '"http_referer",' .
        '"ip_address",' .
        '"installment_charges"';
        
    // Loop through the custom billing field names in order to output them in the order heading row.
    foreach ($custom_billing_field_names as $custom_billing_field_name) {
        echo ',"' . csv_cell($custom_billing_field_name) . '"';
    }
    
    echo "\n";

    // if ship tos exist
    if ($ship_tos_exist == true) {
        // get all custom shipping form data in database
        $query =
            "SELECT
                order_id,
                ship_to_id,
                data,
                name
            FROM form_data
            WHERE ship_to_id != '0'
            ORDER BY id ASC";
        $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
        
        // initialize array that will be used for storing custom field names for custom shipping form data
        $custom_field_names = array();
        
        // loop through the fields in order to determine custom field names and add fields to orders array for custom shipping form data
        while ($field = mysqli_fetch_assoc($result)) {
            // if this field is for an order that will appear in this export then deal with this field
            if (isset($orders[$field['order_id']]) == TRUE) {
                // if this field name has not been added to the custom field names array, then add it,
                // so we can keep track of all necessary field names
                if (in_array($field['name'], $custom_field_names) == FALSE) {
                    $custom_field_names[] = $field['name'];
                }
                
                // if there is not already form data for this field in the orders array, then just add data to the array
                if ((isset($orders[$field['order_id']]['ship_tos'][$field['ship_to_id']]['custom_fields'][$field['name']]) == FALSE) || ($orders[$field['order_id']]['ship_tos'][$field['ship_to_id']]['custom_fields'][$field['name']] == '')) {
                    $orders[$field['order_id']]['ship_tos'][$field['ship_to_id']]['custom_fields'][$field['name']] = $field['data'];
                    
                // else there is already form data for this field, so this is probably a field that supports multiple values,
                // so just append this additional value
                } else {
                    $orders[$field['order_id']]['ship_tos'][$field['ship_to_id']]['custom_fields'][$field['name']] .= ', ' . $field['data'];
                }
            }
        }
        
        $ship_to_indentation = '"",';
        $order_item_indentation = '"","",';
        $submitted_product_form_indentation = '"","","",';

        // prepare column headings for ship to records
        print
            $ship_to_indentation .
            '"ship_to_name",' .
            '"salutation",' .
            '"first_name",' .
            '"last_name",' .
            '"company",' .
            '"address_1",' .
            '"address_2",' .
            '"city",' .
            '"state",' .
            '"zip_code",' .
            '"country",' .
            '"address_type",' .
            '"arrival_date_code",' .
            '"arrival_date",' .
            '"ship_date",' .
            '"delivery_date",' .
            '"shipping_method_code",' .
            '"shipping_tracking_numbers",' .
            '"shipping_cost"';
        
        // loop through the custom field names in order to output them in the ship to heading row
        foreach ($custom_field_names as $custom_field_name) {
            print ',"' . csv_cell($custom_field_name) . '"';
        }
        
        print "\n";
        
    } else {
        $order_item_indentation = '"",';
        $submitted_product_form_indentation = '"","",';
    }

    $output_custom_field_1_heading = '';

    // If the first custom product field is active, then output heading for it.
    if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_1_LABEL != '') {
        $output_custom_field_1_heading = '"' . csv_cell(ECOMMERCE_CUSTOM_PRODUCT_FIELD_1_LABEL) . '",';
    }

    $output_custom_field_2_heading = '';

    // If the second custom product field is active, then output heading for it.
    if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_2_LABEL != '') {
        $output_custom_field_2_heading = '"' . csv_cell(ECOMMERCE_CUSTOM_PRODUCT_FIELD_2_LABEL) . '",';
    }

    $output_custom_field_3_heading = '';

    // If the third custom product field is active, then output heading for it.
    if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_3_LABEL != '') {
        $output_custom_field_3_heading = '"' . csv_cell(ECOMMERCE_CUSTOM_PRODUCT_FIELD_3_LABEL) . '",';
    }

    $output_custom_field_4_heading = '';

    // If the fourth custom product field is active, then output heading for it.
    if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_4_LABEL != '') {
        $output_custom_field_4_heading = '"' . csv_cell(ECOMMERCE_CUSTOM_PRODUCT_FIELD_4_LABEL) . '",';
    }

    // prepare column headings for order item records
    print
        $order_item_indentation .
        '"product_name",' .
        '"product_description",' .
        '"quantity",' .
        '"shipped_quantity",' .
        '"price",' .
        '"tax",' .
        '"recurring_payment_period",' .
        '"recurring_number_of_payments",' .
        '"recurring_start_date",' .
        $output_custom_field_1_heading .
        $output_custom_field_2_heading .
        $output_custom_field_3_heading .
        $output_custom_field_4_heading .
        '"notes"' . "\n";

    // Orders the export moved to exported and orders whose card data it
    // cleared, for the Site Log lines written after the loop.
    $number_of_exported_orders = 0;
    $number_of_card_data_cleared = 0;

    // loop through orders in order to prepare data
    foreach ($orders as $order) {
        // loop through all values for this order in order to replace quotation marks with two quotation marks
        foreach ($order as $key => $value) {
            // if value is not the order items or ship tos array, replace quotation mark with two quotation marks;
            // the custom billing answers are escaped by csv_cell() where they are printed
            if (!in_array($key, array('order_items', 'ship_tos', 'custom_fields'), true)) {
               $value = str_replace('"', '""', $value);
               $order[$key] = $value;
            }
        }
        
        $card_number = $order['card_number'];
        
        // if the credit card number is encrypted
        if ((mb_substr($card_number, 0, 1) != '*') && (mb_strlen($card_number) > 16)) {
            // if encryption is enabled, then decrypt the credit card number
            if (
                (defined('ENCRYPTION_KEY') == TRUE)
                && (extension_loaded('openssl') == TRUE)
            ) {
                $card_number = decrypt_credit_card_number($card_number, ENCRYPTION_KEY);
                
                // if the credit card number is not numeric, then there was a decryption error
                if (is_numeric($card_number) == FALSE) {
                    $card_number = '[decryption error]';

                // else the credit card number was decrypted successfully,
                // so if the user does not have access to view card data,
                // then protect the credit card number
                } else if (($user['role'] == 3) && ($user['view_card_data'] == FALSE)) {
                    $card_number = protect_credit_card_number($card_number);
                }
                
            // else encryption is disabled, so output error
            } else {
                $card_number = '[decryption error]';
            }
        }
        
        $card_verification_number = $order['card_verification_number'];
        
        // if the card verification number is not already protected,
        // and the user does not have access to view card data,
        // then protect it
        if (
            (mb_substr($card_verification_number, 0, 1) != '*')
            && (($user['role'] == 3) && ($user['view_card_data'] == FALSE))
        ) {
            $card_verification_number = protect_card_verification_number($card_verification_number);
        }

        if ($order['tax_exempt']) {
            $tax_exempt = 'yes';
        } else {
            $tax_exempt = 'no';
        }

        if ($order['opt_in']) {
            $opt_in = 'yes';
        } else {
            $opt_in = 'no';
        }

        // if multi currency is enabled
        if (ECOMMERCE_MULTICURRENCY === true) {
            $currency_code = '"' . pg_csv_formula_guard($order['currency_code']) . '",';
        } else {
            $currency_code = '';
        }
        
        $ip_address = $order['ip_address'];
        
        // if the IP address is 0.0.0.0, then we don't know the IP address, so set the value to empty string
        if ($ip_address == '0.0.0.0') {
            $ip_address = '';
        }

        // prepare order row
        echo
            '"' . $order['order_number'] . '",' .
            '"' . pg_csv_formula_guard($order['custom_field_1']) . '",' .
            '"' . pg_csv_formula_guard($order['custom_field_2']) . '",' .
            '"' . pg_csv_formula_guard($order['billing_salutation']) . '",' .
            '"' . pg_csv_formula_guard($order['billing_first_name']) . '",' .
            '"' . pg_csv_formula_guard($order['billing_last_name']) . '",' .
            '"' . pg_csv_formula_guard($order['billing_email_address']) . '",' .
            '"' . pg_csv_formula_guard($order['billing_company']) . '",' .
            '"' . pg_csv_formula_guard($order['billing_address_1']) . '",' .
            '"' . pg_csv_formula_guard($order['billing_address_2']) . '",' .
            '"' . pg_csv_formula_guard($order['billing_city']) . '",' .
            '"' . pg_csv_formula_guard($order['billing_state']) . '",' .
            '"' . pg_csv_formula_guard($order['billing_zip_code']) . '",' .
            '"' . pg_csv_formula_guard($order['billing_country']) . '",' .
            '"' . pg_csv_formula_guard($order['billing_phone_number']) . '",' .
            '"' . pg_csv_formula_guard($order['billing_fax_number']) . '",' .
            '"' . pg_csv_formula_guard($order['payment_method']) . '",' .
            '"' . pg_csv_formula_guard($order['card_type']) . '",' .
            '"' . pg_csv_formula_guard($order['cardholder']) . '",' .
            '"' . pg_order_export_card_cell($card_number) . '",' .
            '"' . pg_csv_formula_guard($order['expiration_month']) . '",' .
            '"' . pg_csv_formula_guard($order['expiration_year']) . '",' .
            '"' . pg_csv_formula_guard($card_verification_number) . '",' .
            '"' . pg_csv_formula_guard($order['referral_source_code']) . '",' .
            '"' . pg_csv_formula_guard($order['po_number']) . '",' .
            '"' . $tax_exempt . '",' .
            '"' . $opt_in . '",' .
            '"' . sprintf("%01.2lf", $order['subtotal'] / 100) . '",' .
            '"' . sprintf("%01.2lf", $order['discount'] / 100) . '",' .
            '"' . sprintf("%01.2lf", $order['tax'] / 100) . '",' .
            '"' . sprintf("%01.2lf", $order['shipping'] / 100) . '",' .
            '"' . sprintf("%01.2lf", $order['gift_card_discount'] / 100) . '",' .
            '"' . sprintf("%01.2lf", $order['surcharge'] / 100) . '",' .
            '"' . sprintf("%01.2lf", $order['total'] / 100) . '",' .
            '"' . sprintf("%01.2lf", $order['commission'] / 100) . '",' .
            '"' . pg_csv_export_time($order['order_date']) . '",' .
            '"' . pg_csv_formula_guard($order['transaction_id']) . '",' .
            '"' . pg_csv_formula_guard($order['authorization_code']) . '",' .
            '"' . pg_csv_formula_guard($order['special_offer_code']) . '",' .
            '"' . pg_csv_formula_guard($order['reference_code']) . '",' .
            '"' . pg_csv_formula_guard($order['tracking_code']) . '",' .
            '"' . pg_csv_formula_guard($order['utm_source']) . '",' .
            '"' . pg_csv_formula_guard($order['utm_medium']) . '",' .
            '"' . pg_csv_formula_guard($order['utm_campaign']) . '",' .
            '"' . pg_csv_formula_guard($order['utm_term']) . '",' .
            '"' . pg_csv_formula_guard($order['utm_content']) . '",' .
            '"' . pg_csv_formula_guard($order['member_id']) . '",' .
            '"' . pg_csv_formula_guard($order['affiliate_code']) . '",' .
            $currency_code .
            '"' . pg_csv_formula_guard($order['http_referer']) . '",' .
            '"' . pg_csv_formula_guard($ip_address) . '",' .
            '"' . sprintf("%01.2lf", $order['installment_charges'] / 100) . '"';
        
        // Loop through the custom billing field names in order to output custom billing form data for this order row.
        foreach ($custom_billing_field_names as $custom_billing_field_name) {
            echo ',"' . csv_cell($order['custom_fields'][$custom_billing_field_name] ?? '') . '"';
        }
        
        echo "\n";

        // loop through order items for this order in order to prepare data
        foreach ($order['order_items'] as $order_item) {
            // for each value in the row
            foreach ($order_item as $key => $value) {
               // replace quotation mark with two quotation marks
               $value = str_replace('"', '""', $value);
               // set new value
               $order_item[$key] = $value;
            }
            
            $shipped_quantity = '';
            
            // if shipped quantity should be shown then show it
            if ($order_item['show_shipped_quantity'] == 1) {
                $shipped_quantity = $order_item['shipped_quantity'];
            }

            $recurring_payment_period = '';
            $recurring_number_of_payments = '';
            $recurring_start_date = '';

            // if order item is a recurring order item, then prepare values
            if ($order_item['recurring_payment_period'] != '') {
                $recurring_payment_period = $order_item['recurring_payment_period'];
                $recurring_number_of_payments = $order_item['recurring_number_of_payments'];
                $recurring_start_date = prepare_form_data_for_output($order_item['recurring_start_date'], 'date');
            }

            $output_custom_field_1 = '';

            // If the first custom product field is active, then output value for it.
            if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_1_LABEL != '') {
                $output_custom_field_1 = '"' . pg_csv_formula_guard($order_item['custom_field_1']) . '",';
            }

            $output_custom_field_2 = '';

            // If the second custom product field is active, then output value for it.
            if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_2_LABEL != '') {
                $output_custom_field_2 = '"' . pg_csv_formula_guard($order_item['custom_field_2']) . '",';
            }

            $output_custom_field_3 = '';

            // If the third custom product field is active, then output value for it.
            if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_3_LABEL != '') {
                $output_custom_field_3 = '"' . pg_csv_formula_guard($order_item['custom_field_3']) . '",';
            }

            $output_custom_field_4 = '';

            // If the fourth custom product field is active, then output value for it.
            if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_4_LABEL != '') {
                $output_custom_field_4 = '"' . pg_csv_formula_guard($order_item['custom_field_4']) . '",';
            }

            // prepare order item row
            print
                $order_item_indentation .
                '"' . pg_csv_formula_guard($order_item['product_name']) . '",' .
                '"' . pg_csv_formula_guard($order_item['short_description']) . '",' .
                '"' . $order_item['quantity'] . '",' .
                '"' . $shipped_quantity . '",' .
                '"' . sprintf("%01.2lf", $order_item['price'] / 100) . '",' .
                '"' . sprintf("%01.2lf", pg_order_export_line_tax($order_item['order_id'], $order_item['id']) / 100) . '",' .
                '"' . pg_csv_formula_guard($recurring_payment_period) . '",' .
                '"' . $recurring_number_of_payments . '",' .
                '"' . $recurring_start_date . '",' .
                $output_custom_field_1 .
                $output_custom_field_2 .
                $output_custom_field_3 .
                $output_custom_field_4 .
                '"' . pg_csv_formula_guard($order_item['notes']) . '"' . "\n";

            // get maximum quantity number, so we can determine how many product forms there are for this order item
            $query = "SELECT MAX(quantity_number) as number_of_forms FROM form_data WHERE order_item_id = ?";
            $result = db_q($query, array((string) $order_item['id'])) or output_error('Query failed.');
            $row = mysqli_fetch_assoc($result);
            $number_of_forms = $row['number_of_forms'];

            // if there is a form for this order item, then prepare to output form
            if ($number_of_forms > 0) {
                $heading_row = $submitted_product_form_indentation;
                $data_rows = '';

                // create loop in order to output all forms
                for ($quantity_number = 1; $quantity_number <= $number_of_forms; $quantity_number++) {
                    // get form data items for order item
                    $query =
                        "SELECT
                            form_data.form_field_id,
                            form_data.data,
                            " . pg_form_data_name_sql() . " AS name,
                            MAX(files.name) AS file_name,
                            count(*) as number_of_values
                        FROM form_data
                        LEFT JOIN files ON (files.id = form_data.file_id) AND (form_data.file_id > 0)
                        WHERE
                            (form_data.order_item_id = ?)
                            AND (form_data.quantity_number = ?)
                        GROUP BY form_data.form_field_id
                        ORDER BY form_data.id";
                    $result = db_q($query, array((string) $order_item['id'], (string) $quantity_number)) or output_error('Query failed.');

                    $form_data_items = array();

                    // loop through form data items in order to add them to array
                    while ($row = mysqli_fetch_assoc($result)) {
                        $form_data_items[] = $row;
                    }

                    // loop through form data items in order to prepare rows of data
                    foreach ($form_data_items as $key => $form_data_item) {
                        // if this is the first product form, then prepare heading row
                        if ($quantity_number == 1) {
                            // if this is not the first form data item, then add a comma to the heading
                            if ($key != 0) {
                                $heading_row .= ',';
                            }

                            $heading_row .= '"' . csv_cell($form_data_item['name']) . '"';

                            // if this is the last data item, then add a new line
                            if ($key == (count($form_data_items) - 1)) {
                                $heading_row .= "\n";
                            }
                        }

                        // if this is the first form data item, then add indentation
                        if ($key == 0) {
                            $data_rows .= $submitted_product_form_indentation;

                        // else this is not the first form data item, so add a comma
                        } else {
                            $data_rows .= ',';
                        }

                        $data = '';

                        // if there is more than one value, then get all values so data can be set to all values
                        if ($form_data_item['number_of_values'] > 1) {
                            $query =
                                "SELECT data
                                FROM form_data
                                WHERE
                                    (order_item_id = ?)
                                    AND (quantity_number = ?)
                                    AND (form_field_id = ?)
                                ORDER BY id";
                            $result = db_q($query, array((string) $order_item['id'], (string) $quantity_number, (string) $form_data_item['form_field_id'])) or output_error('Query failed.');

                            while ($row = mysqli_fetch_assoc($result)) {
                                // if data is not empty, then add comma and space
                                if ($data != '') {
                                    $data .= ', ';
                                }

                                $data .= $row['data'];
                            }

                        // else there is just one value, so set data
                        } else {
                            // A File Upload answer shows its file's name.
                            $data = pg_pfu_answer_text($form_data_item['data'], $form_data_item['file_name']);
                        }

                        $data_rows .= '"' . csv_cell($data) . '"';

                        // if this is the last data item, then add a new line
                        if ($key == (count($form_data_items) - 1)) {
                            $data_rows .= "\n";
                        }
                    }
                }

                print $heading_row;
                print $data_rows;
            }
        }

        // loop through ship tos for this order in order to prepare data
        foreach ($order['ship_tos'] as $ship_to) {
            // loop through all values for this ship to in order to replace quotation marks with two quotation marks
            foreach ($ship_to as $key => $value) {
                // if value is not the order items and shipping_tracking_numbers arrays, replace quotation mark with two quotation marks;
                // the custom shipping answers are escaped by csv_cell() where they are printed
                if (!in_array($key, array('order_items', 'shipping_tracking_numbers', 'custom_fields'), true)) {
                   $value = str_replace('"', '""', $value);
                   $ship_to[$key] = $value;
                }
            }
            
            // if this shipping address is verified, then convert salutation and country to all uppercase
            if ($ship_to['address_verified'] == 1) {
                $ship_to['salutation'] = mb_strtoupper($ship_to['salutation']);
                $ship_to['country'] = mb_strtoupper($ship_to['country']);
            }
            
            $shipping_tracking_number_list = '';

            if (is_array($ship_to['shipping_tracking_numbers']) == true) {
                foreach ($ship_to['shipping_tracking_numbers'] as $shipping_tracking_number) {
                    // if this is not the first shipping tracking number then add a comma and space for separation
                    if ($shipping_tracking_number_list != '') {
                        $shipping_tracking_number_list .= ', ';
                    }
                    
                    $shipping_tracking_number_list .= $shipping_tracking_number['number'];
                }
            }

            // prepare ship to row
            print
                $ship_to_indentation .
                '"' . pg_csv_formula_guard($ship_to['ship_to_name']) . '",' .
                '"' . pg_csv_formula_guard($ship_to['salutation']) . '",' .
                '"' . pg_csv_formula_guard($ship_to['first_name']) . '",' .
                '"' . pg_csv_formula_guard($ship_to['last_name']) . '",' .
                '"' . pg_csv_formula_guard($ship_to['company']) . '",' .
                '"' . pg_csv_formula_guard($ship_to['address_1']) . '",' .
                '"' . pg_csv_formula_guard($ship_to['address_2']) . '",' .
                '"' . pg_csv_formula_guard($ship_to['city']) . '",' .
                '"' . pg_csv_formula_guard($ship_to['state']) . '",' .
                '"' . pg_csv_formula_guard($ship_to['zip_code']) . '",' .
                '"' . pg_csv_formula_guard($ship_to['country']) . '",' .
                '"' . pg_csv_formula_guard($ship_to['address_type']) . '",' .
                '"' . pg_csv_formula_guard($ship_to['arrival_date_code']) . '",' .
                '"' . pg_order_export_date_cell($ship_to['arrival_date']) . '",' .
                '"' . pg_order_export_date_cell($ship_to['ship_date']) . '",' .
                '"' . pg_order_export_date_cell($ship_to['delivery_date']) . '",' .
                '"' . pg_csv_formula_guard($ship_to['shipping_method_code']) . '",' .
                '"' . csv_cell($shipping_tracking_number_list) . '",' .
                '"' . sprintf("%01.2lf", $ship_to['shipping_cost'] / 100) . '"';
            
            // loop through the custom field names in order to output custom shipping form data for this ship to row
            foreach ($custom_field_names as $custom_field_name) {
                print ',"' . csv_cell($ship_to['custom_fields'][$custom_field_name] ?? '') . '"';
            }
            
            print "\n";

            // loop through order items for this ship to in order to prepare data
            foreach ($ship_to['order_items'] as $order_item) {
                // for each value in the row
                foreach ($order_item as $key => $value) {
                   // replace quotation mark with two quotation marks
                   $value = str_replace('"', '""', $value);
                   // set new value
                   $order_item[$key] = $value;
                }
                
                $shipped_quantity = '';
                
                // if shipped quantity should be shown then show it
                if ($order_item['show_shipped_quantity'] == 1) {
                    $shipped_quantity = $order_item['shipped_quantity'];
                }

                $recurring_payment_period = '';
                $recurring_number_of_payments = '';
                $recurring_start_date = '';

                // if order item is a recurring order item, then prepare values
                if ($order_item['recurring_payment_period'] != '') {
                    $recurring_payment_period = $order_item['recurring_payment_period'];
                    $recurring_number_of_payments = $order_item['recurring_number_of_payments'];
                    $recurring_start_date = prepare_form_data_for_output($order_item['recurring_start_date'], 'date');
                }

                $output_custom_field_1 = '';

                // If the first custom product field is active, then output value for it.
                if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_1_LABEL != '') {
                    $output_custom_field_1 = '"' . pg_csv_formula_guard($order_item['custom_field_1']) . '",';
                }

                $output_custom_field_2 = '';

                // If the second custom product field is active, then output value for it.
                if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_2_LABEL != '') {
                    $output_custom_field_2 = '"' . pg_csv_formula_guard($order_item['custom_field_2']) . '",';
                }

                $output_custom_field_3 = '';

                // If the third custom product field is active, then output value for it.
                if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_3_LABEL != '') {
                    $output_custom_field_3 = '"' . pg_csv_formula_guard($order_item['custom_field_3']) . '",';
                }

                $output_custom_field_4 = '';

                // If the fourth custom product field is active, then output value for it.
                if (ECOMMERCE_CUSTOM_PRODUCT_FIELD_4_LABEL != '') {
                    $output_custom_field_4 = '"' . pg_csv_formula_guard($order_item['custom_field_4']) . '",';
                }

                // prepare order item row
                print
                    $order_item_indentation .
                    '"' . pg_csv_formula_guard($order_item['product_name']) . '",' .
                    '"' . pg_csv_formula_guard($order_item['short_description']) . '",' .
                    '"' . $order_item['quantity'] . '",' .
                    '"' . $shipped_quantity . '",' .
                    '"' . sprintf("%01.2lf", $order_item['price'] / 100) . '",' .
                    '"' . sprintf("%01.2lf", pg_order_export_line_tax($order_item['order_id'], $order_item['id']) / 100) . '",' .
                    '"' . pg_csv_formula_guard($recurring_payment_period) . '",' .
                    '"' . $recurring_number_of_payments . '",' .
                    '"' . $recurring_start_date . '",' .
                    $output_custom_field_1 .
                    $output_custom_field_2 .
                    $output_custom_field_3 .
                    $output_custom_field_4 .
                    '"' . pg_csv_formula_guard($order_item['notes']) . '"' . "\n";

                // get maximum quantity number, so we can determine how many product forms there are for this order item
                $query = "SELECT MAX(quantity_number) as number_of_forms FROM form_data WHERE order_item_id = ?";
                $result = db_q($query, array((string) $order_item['id'])) or output_error('Query failed.');
                $row = mysqli_fetch_assoc($result);
                $number_of_forms = $row['number_of_forms'];

                // if there is a form for this order item, then prepare to output form
                if ($number_of_forms > 0) {
                    $heading_row = $submitted_product_form_indentation;
                    $data_rows = '';

                    // create loop in order to output all forms
                    for ($quantity_number = 1; $quantity_number <= $number_of_forms; $quantity_number++) {
                        // get form data items for order item
                        $query =
                            "SELECT
                                form_data.form_field_id,
                                form_data.data,
                                " . pg_form_data_name_sql() . " AS name,
                                MAX(files.name) AS file_name,
                                count(*) as number_of_values
                            FROM form_data
                            LEFT JOIN files ON (files.id = form_data.file_id) AND (form_data.file_id > 0)
                            WHERE
                                (form_data.order_item_id = ?)
                                AND (form_data.quantity_number = ?)
                            GROUP BY form_data.form_field_id
                            ORDER BY form_data.id";
                        $result = db_q($query, array((string) $order_item['id'], (string) $quantity_number)) or output_error('Query failed.');

                        $form_data_items = array();

                        // loop through form data items in order to add them to array
                        while ($row = mysqli_fetch_assoc($result)) {
                            $form_data_items[] = $row;
                        }

                        // loop through form data items in order to prepare rows of data
                        foreach ($form_data_items as $key => $form_data_item) {
                            // if this is the first product form, then prepare heading row
                            if ($quantity_number == 1) {
                                // if this is not the first form data item, then add a comma to the heading
                                if ($key != 0) {
                                    $heading_row .= ',';
                                }

                                $heading_row .= '"' . csv_cell($form_data_item['name']) . '"';

                                // if this is the last data item, then add a new line
                                if ($key == (count($form_data_items) - 1)) {
                                    $heading_row .= "\n";
                                }
                            }

                            // if this is the first form data item, then add indentation
                            if ($key == 0) {
                                $data_rows .= $submitted_product_form_indentation;

                            // else this is not the first form data item, so add a comma
                            } else {
                                $data_rows .= ',';
                            }

                            $data = '';

                            // if there is more than one value, then get all values so data can be set to all values
                            if ($form_data_item['number_of_values'] > 1) {
                                $query =
                                    "SELECT data
                                    FROM form_data
                                    WHERE
                                        (order_item_id = ?)
                                        AND (quantity_number = ?)
                                        AND (form_field_id = ?)
                                    ORDER BY id";
                                $result = db_q($query, array((string) $order_item['id'], (string) $quantity_number, (string) $form_data_item['form_field_id'])) or output_error('Query failed.');

                                while ($row = mysqli_fetch_assoc($result)) {
                                    // if data is not empty, then add comma and space
                                    if ($data != '') {
                                        $data .= ', ';
                                    }

                                    $data .= $row['data'];
                                }

                            // else there is just one value, so set data
                            } else {
                                // A File Upload answer shows its file's name.
                                $data = pg_pfu_answer_text($form_data_item['data'], $form_data_item['file_name']);
                            }

                            $data_rows .= '"' . csv_cell($data) . '"';

                            // if this is the last data item, then add a new line
                            if ($key == (count($form_data_items) - 1)) {
                                $data_rows .= "\n";
                            }
                        }
                    }

                    print $heading_row;
                    print $data_rows;
                }
            }
        }

        // If the status of this order is complete, then update the status to be exported.
        if ($order['status'] == 'complete') {
            db(pg_order_export_mark_sql($order['id']));

            // Only the status changed, so the line is written from what the
            // export read rather than reading thousands of rows again. An
            // order listed twice (a product name search joins its items) is
            // changed, and recorded, once.
            if (mysqli_affected_rows(db::$con) > 0) {
                $number_of_exported_orders++;

                if (function_exists('pg_audit')) {
                    pg_audit('update', 'order', (int) $order['id'], array('status' => 'complete'), array('status' => 'exported'), pg_audit_label_of('orders', $order));
                }
            }
        }

        // An exported order is processed: the card data the file carried
        // leaves the order (the number masked, the security code emptied).
        if (pg_card_data_needs_clearing($order['card_number'], $order['card_verification_number'])) {
            if (pg_order_card_data_clear($order['id'])) {
                $number_of_card_data_cleared++;
            }
        }
    }

    if ($number_of_exported_orders > 0) {
        log_activity(lang(array('string' => '{var:1} order(s) were exported.', 'vars' => array(pg_format_number($number_of_exported_orders, 0)))), $_SESSION['sessionusername']);
    }

    if ($number_of_card_data_cleared > 0) {
        log_activity(lang(array('string' => 'Card data was removed from {var:1} order(s).', 'vars' => array(pg_format_number($number_of_card_data_cleared, 0)))), $_SESSION['sessionusername']);
    }

// else user did not request to export orders, so view orders
} else {
    $statuses = array();

    $statuses[] = array('label' => lang('All statuses'), 'value' => 'any');
    $statuses[] = array('label' => lang('Incomplete'), 'value' => 'incomplete');
    $statuses[] = array('label' => lang('Complete'), 'value' => 'complete');
    $statuses[] = array('label' => lang('Exported'), 'value' => 'exported');
    $statuses[] = array('label' => lang('Complete or Exported'), 'value' => 'complete_or_exported');
    $statuses[] = array('label' => lang('Cancelled'), 'value' => 'cancelled');

    if ($refund_columns_exist) {
        $statuses[] = array('label' => lang('Refund Pending'), 'value' => 'refund_pending');
    }

    if ($paid_at_column_exists) {
        $statuses[] = array('label' => lang('Awaiting Bank Transfer'), 'value' => 'awaiting_transfer');
    }

    // The status filter in the toolbar (pg_filter_select()).
    $status_filter_options = array();

    foreach ($statuses as $status) {
        $status_filter_options[$status['value']] = $status['label'];
    }

    // Build type filter options (online / marketplace / local / any).
    //
    // Marketplace is offered only where there is one to look at. On a shop with
    // no marketplace account it is a filter that can only ever return nothing.
    $types = array();
    $types[] = array('label' => lang('All types'), 'value' => 'any');
    $types[] = array('label' => lang('Online'), 'value' => 'online');

    if (pg_schema_has('marketplace_accounts')
        && db_value("SELECT COUNT(*) FROM marketplace_accounts")) {

        $types[] = array('label' => lang('Marketplace'), 'value' => 'marketplace');
    }

    $types[] = array('label' => lang('Local'),  'value' => 'local');

    $type_filter_options = array();

    foreach ($types as $type) {
        $type_filter_options[$type['value']] = $type['label'];
    }

    // get oldest timestamp
    $query = "SELECT MIN(order_date) FROM orders";
    $result = mysqli_query(db::$con, $query) or output_error("Query failed.");
    $row = mysqli_fetch_row($result);
    $oldest_timestamp = $row[0];

    // get minimum year from oldest timestamp
    $oldest_year = date('Y', $oldest_timestamp);
    if (($_SESSION['software']['ecommerce']['view_orders']['start_year'] ?? '') < $oldest_year) {
        $oldest_year = ($_SESSION['software']['ecommerce']['view_orders']['start_year'] ?? '');
    }

    $this_year = date('Y', strtotime('+1 year'));
    if (($_SESSION['software']['ecommerce']['view_orders']['stop_year'] ?? '') > $this_year) {
        $this_year = ($_SESSION['software']['ecommerce']['view_orders']['stop_year'] ?? '');
    }

    $years = array();

    // create html for year options
    for ($i = $oldest_year; $i <= $this_year; $i++) {
        $years[] = $i;
    }

    // The page asked for, a whole number of 1 or more (pg_list_page_number()).
    $screen = pg_list_page_number($_REQUEST['screen'] ?? '');

    // The columns this list sorts by, in the order the table shows them.
    // pg_list_state() keeps the choice in the session as a code, so it
    // survives a language change, and falls back to the default for anything
    // else. Affiliate Code is a column only while the affiliate program is on.
    $sort_columns = array(
        'order_number'  => lang('Order Number'),
        'order_date'    => lang('Order Date'),
        'customer'      => lang('Customer'),
        'status'        => lang('Status'),
        'total'         => lang('Total'),
        'first_name'    => lang('First Name'),
        'last_name'     => lang('Last Name'),
        'type'          => lang('Type'),
        'user'          => lang('User'),
        'tracking_code' => lang('Tracking Code'),
        'member_id'     => MEMBER_ID_LABEL,
    );

    if (AFFILIATE_PROGRAM == true) {
        $sort_columns['affiliate_code'] = lang('Affiliate Code');
    }

    $sort_default = array('sort' => 'order_date', 'order' => 'desc');

    $list_state = pg_list_state('view_orders', $sort_columns, $sort_default);
    $sort_levels = $list_state['sorts'];

    // What each sort code orders by. Only codes pg_list_state() let through
    // reach pg_list_order_by(), and it writes nothing but these.
    $order_by = pg_list_order_by($sort_levels, array(
        'customer'       => "IF(TRIM(CONCAT(orders.billing_first_name, orders.billing_last_name)) = '', orders.billing_company, TRIM(CONCAT(orders.billing_first_name, ' ', orders.billing_last_name)))",
        'first_name'     => 'orders.billing_first_name',
        'last_name'      => 'orders.billing_last_name',
        'status'         => 'orders.status',
        'type'           => 'orders.type',
        'order_number'   => 'orders.order_number',
        'total'          => 'orders.total',
        'user'           => 'user.user_username',
        'tracking_code'  => 'orders.tracking_code',
        'member_id'      => 'contacts.member_id',
        'affiliate_code' => 'orders.affiliate_code',
        'order_date'     => 'orders.order_date',
    ));

    // Get all orders
    $query = "SELECT count(distinct(orders.id)) as count
             FROM orders";
    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);
    $all_orders = $row['count'];

    // get total number of results for all screens, so that we can output links to different screens
    $query = "SELECT count(distinct(orders.id)) as count
             FROM orders
             LEFT JOIN user ON orders.user_id = user.user_id
             LEFT JOIN contacts on orders.contact_id = contacts.id
             $join_order_items
             $join_ship_tos
             $join_billing_states
             $join_billing_countries
             $join_shipping_states
             $join_shipping_countries
             $where
             $sql_status
             $sql_type";
    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);
    $number_of_results = $row['count'];

    // What the Type and Status filters hide: one count over the same joins,
    // dates and search, the other filters kept (pg_order_list_hidden_note()).
    $hidden_counts = (array) db_item(pg_order_list_hidden_counts_sql("FROM orders
             LEFT JOIN user ON orders.user_id = user.user_id
             LEFT JOIN contacts on orders.contact_id = contacts.id
             $join_order_items
             $join_ship_tos
             $join_billing_states
             $join_billing_countries
             $join_shipping_states
             $join_shipping_countries
             $where", $sql_status, $sql_type_only, $sql_type_rest));
    $hidden_note = pg_order_list_hidden_note((int) $number_of_results, (int) ($hidden_counts['without_type'] ?? 0), (int) ($hidden_counts['without_status'] ?? 0), (int) ($hidden_counts['without_both'] ?? 0));

    // Narrowed past Type and Status: a quick filter, the profit filter, the
    // product or an advanced filter, so "no order in these dates" would not
    // be true.
    $hidden_narrowed = ($quick_filter !== '') || (trim($sql_type_rest) !== '') || ($order_product_id > 0)
        || (($_SESSION['software']['ecommerce']['view_orders']['advanced_filters'] ?? false)
            && pg_advanced_filters_count($_SESSION['software']['ecommerce']['view_orders'] ?? array(), pg_order_advanced_filters_empty(AFFILIATE_PROGRAM == true, ECOMMERCE_MULTICURRENCY === true, ECOMMERCE_SHIPPING == true)) > 0);
    $output_hidden = pg_order_list_hidden_html($hidden_note, USER_MANAGE_ECOMMERCE, $hidden_narrowed);

  
    

    /* get results for just this screen*/
    $query = "SELECT
                orders.id,
                orders.billing_first_name,
                orders.billing_last_name,
                orders.billing_company,
                contacts.first_name AS contact_first_name,
                contacts.last_name AS contact_last_name,
                orders.status,
                orders.payment_method,
                orders.transaction_id,
                " . (pg_order_charged_ready() ? "orders.charged_currency, orders.charged_rate," : "") . "
                " . ($paid_at_column_exists ? "orders.paid_at" : "0 AS paid_at") . ",
                " . pg_order_gift_card_short_select_sql('orders', pg_order_gift_card_short_ready()) . ",
                " . ($refunded_amount_exists ? "orders.refunded_amount" : "0 AS refunded_amount") . ",
                " . ($on_account_exists ? "orders.erp_on_account" : "0 AS erp_on_account") . ",
                orders.parasut_exported,
                orders.parasut_invoice_id,
                orders.order_number,
                user.user_username as username,
                orders.tracking_code,
                contacts.member_id,
                orders.affiliate_code,
                orders.card_number,
                orders.card_verification_number,
                orders.total,
                orders.order_date,
                orders.type
             FROM orders
             LEFT JOIN user ON orders.user_id = user.user_id
             LEFT JOIN contacts on orders.contact_id = contacts.id
             $join_order_items
             $join_ship_tos
             $join_billing_states
             $join_billing_countries
             $join_shipping_states
             $join_shipping_countries
             $where
             $sql_status
             $sql_type
             GROUP BY orders.id
             ORDER BY $order_by";
    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');

    $order_rows = array();
    while ($row = mysqli_fetch_assoc($result)) {
        $order_rows[] = $row;
    }

    // An incomplete order has no total yet: the cell shows its cart instead
    // (includes/fn/order_list.php), one query for the whole page.
    $cart_totals = pg_order_list_cart_totals($order_rows);

    // The Payment, Shipping and Items cells: View Order's pills and the
    // first line, read for the page's rows in one query each.
    $row_states = pg_order_list_row_states($order_rows, $paid_at_column_exists, date('Y-m-d'));

    // The page's profit rows, one read for the whole list.
    $order_profits = $order_profit_on ? erp_order_profit_for_orders(array_column($order_rows, 'id')) : array();

    // Every order of the filter is printed: the list table driver sorts and
    // searches them in the browser (browser mode).
    $list_rows = array();

    $filter_totals = 0;
    $filter_totals_minor = 0;
    // The amounts are written to an Excel export as numbers only while
    // every order is in the base currency; else each keeps its shown text.
    $orders_one_currency = pg_order_list_one_currency($order_rows, defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '');
    foreach ($order_rows as $row) {
        $id = $row['id'];
        $billing_first_name = $row['billing_first_name'];
        $billing_last_name = $row['billing_last_name'];
        $status = $row['status'];
        $order_number = $row['order_number'];
        $username = $row['username'];
        $tracking_code = $row['tracking_code'];
        $member_id = $row['member_id'] ?? '';
        $affiliate_code = $row['affiliate_code'];
        $card_number = $row['card_number'];
        $order_type = $row['type'];
            
        // Three now, and the marketplace one has to be nameable: an order that
        // came from n11 and one that came from the shop's own checkout are the
        // same row otherwise, and they are not the same order - the marketplace
        // has its own dispatch clock and its own customer.
        $output_order_type = '';
        if ($order_type == 'local') {
            $output_order_type = lang('Local');
        } elseif ($order_type == 'marketplace') {
            $output_order_type = lang('Marketplace');
        } else {
            $output_order_type = lang('Online');
        }
        $card_verification_number = $row['card_verification_number'];
        // The filter's sum is in base units; the row prints the order's own.
        $total_base = pg_order_base_amount((int) $row['total'], $row);
        $filter_totals = $filter_totals + ($total_base / 100);
        $filter_totals_minor += $total_base;
        $order_date = get_relative_time(array('timestamp' => $row['order_date']));
        
        $output_link_url = 'view_order.php?id=' . $id . '&send_to=' . h(escape_javascript(PATH . SOFTWARE_DIRECTORY)) . '/view_orders.php';

        // set checkmark image for columns to use
        $output_checkmark = '<span class="material-icons" aria-hidden="true">task_alt</span><span class="visually-hidden">' . h(lang('Yes')) . '</span>';

        $output_card_data_check_mark = '';
        
        // if there is a credit card number and the credit card number is not protected or there is a card verification number and it is not protected, then output check mark
        if (
            (($card_number != '') && (mb_substr($card_number, 0, 1) != '*'))
            || (($card_verification_number != '') && (mb_substr($card_verification_number, 0, 1) != '*'))
        ) {
            $output_card_data_check_mark = $output_checkmark;
        }

        $output_shipping_tracking_cell = '';

        // If shipping is enabled, then get shipping tracking numbers and output a icon for each one.
        if (ECOMMERCE_SHIPPING == true) {
            $output_shipping_tracking_icons = '';

            // If the order is complete, then continue to get shipping tracking info.
            if ($status != 'incomplete') {
                $shipping_tracking_numbers = db_values(
                    "SELECT number
                    FROM shipping_tracking_numbers
                    WHERE order_id = '" . $id . "'
                    ORDER BY
                        ship_to_id ASC,
                        id ASC");
                
                // Loop through the shipping tracking numbers in order to output icons for them.
                $i = 0;
                foreach ($shipping_tracking_numbers as $shipping_tracking_number) {
                        $i++;
                        $output_shipping_tracking_icons = '
                        <a class="pg-icon-button pg-icon-button-sm position-relative" href="' . h($output_link_url . '#trackin_number_from_view_orders') . '" title="' . h(lang('Shipment Tracking')) . '">
                            <i class="bi bi-truck" aria-hidden="true"></i>
                            <span class="visually-hidden">' . h(lang('Shipment Tracking')) . '</span>
                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill badge-subtle theme-success">
                                ' . $i . '
                            </span>
                        </a>';
                }
            }
            
            $output_shipping_tracking_cell = $output_shipping_tracking_icons;
        }


        
        // The status badge, "Awaiting Payment" and the Parasut mark, drawn by
        // the same function that draws them again in the answer to a quick
        // edit. Only a complete or exported order's status changes here.
        $output_status = pg_order_list_status_html($row, $paid_at_column_exists);
        $output_status_edit = isset($quick_edit['status']['options'][$status])
            ? pg_list_edit_cell_attributes($quick_edit, 'status', $id, $status)
            : array();
        



        // Per-row "Cancel Order" item of the row's menu, offered when the order is not already
        // cancelled. The 2026.1.26 cancel feature lives on a separate POST
        // endpoint (cancel_order.php) rather than the bulk edit_orders.php
        // dispatch so the visitor-facing endpoint and the admin per-row
        // action share one code path.
        //
        // IMPORTANT: this MUST NOT be a <form>. Every row is rendered inside
        // the page-wide <form action="edit_orders.php">, and HTML forbids
        // nested forms — the parser silently DROPS the inner <form> start tag,
        // which (a) leaves the button submitting the OUTER form to
        // edit_orders.php with an empty action, (b) makes the row's hidden
        // inputs and a duplicate CSRF token leak into every bulk submit, and
        // (c) makes querySelectorAll('.pg-admin-cancel-form') match nothing so
        // the confirm handler never binds. That is exactly why the per-row
        // cancel button did nothing. Instead we emit a plain menu button carrying
        // the order id, and JS posts a single shared form that lives OUTSIDE
        // the page form (see #pg-admin-cancel-form near the bottom).
        $output_cancel_button = '';
        if ($status !== 'cancelled' && $status !== 'canceled' && $status !== 'incomplete') {
            $output_cancel_button =
                '<li><button type="button" class="menu-item fg-emphasis-danger pg-admin-cancel-btn no-submit" data-order-id="' . $id . '" data-order-number="' . h($order_number) . '"><i class="bi bi-x-octagon me-3" aria-hidden="true"></i>' . h(lang('Cancel Order')) . '</button></li>';
        }

        $output_customer = pg_order_list_customer_text($billing_first_name, $billing_last_name, $row['billing_company'], $row['contact_first_name'], $row['contact_last_name']);

        // An incomplete order has no number yet: the row's link is named by
        // the customer, else by the id.
        $output_row_name = (trim((string) $order_number) !== '') ? $order_number : $output_customer;

        if ($output_row_name === '') {
            $output_row_name = '#' . $id;
        }

        $list_rows[] = array(
            'id' => (int) $id,
            'cells' => array(
                'order_number' => pg_list_cell(pg_commerce_list_open_link('view_order.php?id=' . (int) $id . '&send_to=' . urlencode(PATH . SOFTWARE_DIRECTORY . '/view_orders.php'), h($output_row_name)), 'align-middle', array('data-pg-sort-value' => (string) $order_number)),
                'customer' => pg_list_cell(pg_order_list_customer_html($output_customer), 'align-middle', array('data-pg-sort-value' => $output_customer)),
                'payment' => pg_list_cell(pg_order_list_pill_html($row_states[(int) $id]['payment'] ?? null), 'align-middle text-nowrap'),
                'shipping' => pg_list_cell(pg_order_list_pill_html($row_states[(int) $id]['shipping'] ?? null), 'align-middle text-nowrap'),
                'items' => pg_list_cell(pg_order_list_items_html($row_states[(int) $id]['items'] ?? null)),
                'first_name' => pg_list_cell(h($billing_first_name)),
                'last_name' => pg_list_cell(h($billing_last_name)),
                'status' => pg_list_cell($output_status, 'align-middle', $output_status_edit + array('data-pg-sort-value' => (string) $status)),
                'type' => pg_list_cell(h($output_order_type)),
                'total' => pg_list_cell(pg_order_list_amount_html($status, $row['total'], $cart_totals[(int) $id] ?? null, $row), 'align-middle', array('data-pg-sort-value' => (string) pg_order_list_amount_minor($status, $row['total'], $cart_totals[(int) $id] ?? null))),
                'user' => pg_list_cell(h($username)),
                'tracking_code' => pg_list_cell(h($tracking_code)),
                'member_id' => pg_list_cell(h($member_id)),
                'affiliate_code' => pg_list_cell(h($affiliate_code)),
                'card_data' => pg_list_cell($output_card_data_check_mark),
                'order_date' => pg_list_cell($order_date, 'align-middle', array('data-pg-sort-value' => (string) (int) $row['order_date'])),
                // Shipment Tracking, then the row's menu: Cancel Order and
                // "Ask the assistant" (the row's tag, below).
                'actions' => pg_list_cell($output_shipping_tracking_cell . ' ' . pg_list_row_ask_menu($output_cancel_button), 'align-middle text-nowrap'),
            ),
            // The row drags into the Assistant column's field as the order's tag.
            'ref' => pg_list_table_ref('order', (int) $id, $output_row_name, 'bi-bag-check'),
        );

        $last = count($list_rows) - 1;
        $list_rows[$last]['cells']['order_date'] = pg_list_cell_export($list_rows[$last]['cells']['order_date'], 'datetime', (int) $row['order_date'] ?: null);

        if ($orders_one_currency) {
            $list_rows[$last]['cells']['total'] = pg_list_cell_export($list_rows[$last]['cells']['total'], 'money', pg_order_list_amount_minor($status, $row['total'], $cart_totals[(int) $id] ?? null));
        }

        if ($order_profit_on) {
            // The profit is counted in the base currency whatever the order's.
            $list_rows[$last]['cells']['profit'] = pg_list_cell(erp_order_profit_list_cell($order_profits[(int) $id] ?? null), 'align-middle', array('data-pg-sort-value' => isset($order_profits[(int) $id]) ? (string) (int) $order_profits[(int) $id]['net'] : ''));

            if (isset($order_profits[(int) $id])) {
                $list_rows[$last]['cells']['profit'] = pg_list_cell_export($list_rows[$last]['cells']['profit'], 'money', (int) $order_profits[(int) $id]['net']);
            }
        }
    }

    $list = pg_list_table_printed(array(
        'list' => 'view_orders',
        'columns' => pg_commerce_list_specs(pg_order_list_columns(AFFILIATE_PROGRAM == true, MEMBER_ID_LABEL, $order_profit_on), $sort_columns, $quick_edit),
        'levels' => $sort_levels,
        'rows' => $list_rows,
        'edit' => array('url' => 'view_orders.php', 'columns' => $quick_edit),
    ));

    $filter_totals = prepare_amount($filter_totals);

    // if the advanced filters are off
    if (($_SESSION['software']['ecommerce']['view_orders']['advanced_filters'] ?? '') == false) {
      
        $output_advanced_filters_value = 'true';
        $output_advanced_filters_label = lang('Add Advanced Filters');
        $output_advanced_filters = '';
        $advanced_filters_icon = 'bi-funnel';
        $output_advanced_filters_class = '';

    // else the advanced filters are on
    } else {
   
        $output_advanced_filters_value = 'false';
        $output_advanced_filters_label = lang('Remove Advanced Filters');
        $advanced_filters_icon = 'bi-funnel-fill';
        $output_advanced_filters_class = ' active';

        // The picklists' selected marks: only the matching one is set below.
        $payment_method_any_selected = '';
        $payment_method_none_selected = '';
        $payment_method_credit_debit_card_selected = '';
        $payment_method_paypal_express_checkout_selected = '';
        $payment_method_offline_selected = '';
        $opt_in_status_any_selected = '';
        $opt_in_status_opt_in_selected = '';
        $opt_in_status_opt_out_selected = '';
        $tax_status_any_selected = '';
        $tax_status_tax_exempt_selected = '';
        $tax_status_not_tax_exempt_selected = '';
        $address_type_any_selected = '';
        $address_type_none_selected = '';
        $address_type_residential_selected = '';
        $address_type_business_selected = '';
        $shipping_status_any_selected = '';
        $shipping_status_unshipped_selected = '';
        $shipping_status_shipped_selected = '';
        $date_type_order_date_selected = '';
        $date_type_ship_date_selected = '';
        $date_type_delivered_date_selected = '';

        // prepare selection for payment method field
        if (($_SESSION['software']['ecommerce']['view_orders']['payment_method'] ?? '') == 'any') {
            $payment_method_any_selected = ' selected="selected"';
        } elseif ((isset($_SESSION['software']['ecommerce']['view_orders']['payment_method']) == true) && (($_SESSION['software']['ecommerce']['view_orders']['payment_method'] ?? '') == '')) {
            $payment_method_none_selected = ' selected="selected"';
        } elseif (($_SESSION['software']['ecommerce']['view_orders']['payment_method'] ?? '') == 'Credit/Debit Card') {
            $payment_method_credit_debit_card_selected = ' selected="selected"';
        } elseif (($_SESSION['software']['ecommerce']['view_orders']['payment_method'] ?? '') == 'PayPal Express Checkout') {
            $payment_method_paypal_express_checkout_selected = ' selected="selected"';
        } elseif (($_SESSION['software']['ecommerce']['view_orders']['payment_method'] ?? '') == 'Offline Payment') {
            $payment_method_offline_selected = ' selected="selected"';
        }

        // Each redirect driver's method after the built-in ones.
        $output_payment_method_driver_options = '';

        foreach (array_keys(pg_payment_driver_methods()) as $payment_method_driver) {
            $output_payment_method_driver_options .= '<option value="' . h($payment_method_driver) . '"' . ((($_SESSION['software']['ecommerce']['view_orders']['payment_method'] ?? '') === $payment_method_driver) ? ' selected="selected"' : '') . '>' . h(pg_payment_method_label($payment_method_driver)) . '</option>';
        }

        if (AFFILIATE_PROGRAM == true) {
            $output_affiliate ='
                <div class="col-12"><h3 class="pg-group-label mt-7 mb-3">' . lang('Affiliate') . '</h3></div>
                <div class="col-12">
                    <label for="filter_affiliate_code" class="pg-field-label">' . lang('Affiliate Code') . '</label>
                    <input class="pg-input" type="text" id="filter_affiliate_code" name="affiliate_code" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['affiliate_code'] ?? '')) . '" />
                </div>';
        }

        // prepare selection for opt-in status
        if (($_SESSION['software']['ecommerce']['view_orders']['opt_in_status'] ?? '') == 'any') {
            $opt_in_status_any_selected = ' selected="selected"';
        } elseif (($_SESSION['software']['ecommerce']['view_orders']['opt_in_status'] ?? '') == 'opt_in') {
            $opt_in_status_opt_in_selected = ' selected="selected"';
        } elseif (($_SESSION['software']['ecommerce']['view_orders']['opt_in_status'] ?? '') == 'opt_out') {
            $opt_in_status_opt_out_selected = ' selected="selected"';
        }

        // prepare selection for tax status
        if (($_SESSION['software']['ecommerce']['view_orders']['tax_status'] ?? '') == 'any') {
            $tax_status_any_selected = ' selected="selected"';
        } elseif (($_SESSION['software']['ecommerce']['view_orders']['tax_status'] ?? '') == 'tax_exempt') {
            $tax_status_tax_exempt_selected = ' selected="selected"';
        } elseif (($_SESSION['software']['ecommerce']['view_orders']['tax_status'] ?? '') == 'not_tax_exempt') {
            $tax_status_not_tax_exempt_selected = ' selected="selected"';
        }

        // if multi currency is enabled, output miscellaneous fieldset with currency pick list
        if (ECOMMERCE_MULTICURRENCY === true) {
            $output_currency_row =
                '<div class="col-12 sm:col-6 md:col-12 my-1">
                    <label for="filter_currency_code" class="pg-field-label">' . lang('Currency') . '</label>
                    <select class="pg-input" id="filter_currency_code" name="currency_code"><option value="">' . lang('Any') . '</option>' . get_currency_options(($_SESSION['software']['ecommerce']['view_orders']['currency_code'] ?? '')) . '</select>
                </div>';
        } else {
            $output_currency_row = '';
        }
        
        // prepare selection for address type field
        if (($_SESSION['software']['ecommerce']['view_orders']['address_type'] ?? '') == 'any') {
            $address_type_any_selected = ' selected="selected"';
        } elseif ((isset($_SESSION['software']['ecommerce']['view_orders']['address_type']) == true) && (($_SESSION['software']['ecommerce']['view_orders']['address_type'] ?? '') == '')) {
            $address_type_none_selected = ' selected="selected"';
        } elseif (($_SESSION['software']['ecommerce']['view_orders']['address_type'] ?? '') == 'residential') {
            $address_type_residential_selected = ' selected="selected"';
        } elseif (($_SESSION['software']['ecommerce']['view_orders']['address_type'] ?? '') == 'business') {
            $address_type_business_selected = ' selected="selected"';
        }

        // Prepare selection for shipping status field.
        if (($_SESSION['software']['ecommerce']['view_orders']['shipping_status'] ?? '') == 'any') {
            $shipping_status_any_selected = ' selected="selected"';

        } elseif (($_SESSION['software']['ecommerce']['view_orders']['shipping_status'] ?? '') == 'unshipped') {
            $shipping_status_unshipped_selected = ' selected="selected"';

        } elseif (($_SESSION['software']['ecommerce']['view_orders']['shipping_status'] ?? '') == 'shipped') {
            $shipping_status_shipped_selected = ' selected="selected"';
        }

        $output_date_type_field = '';

        // If shipping is enabled then output date type field.
        if (ECOMMERCE_SHIPPING == true) {
            if (($_SESSION['software']['ecommerce']['view_orders']['date_type'] ?? '') == 'order_date') {
                $date_type_order_date_selected = ' selected="selected"';

            } elseif (($_SESSION['software']['ecommerce']['view_orders']['date_type'] ?? '') == 'ship_date') {
                $date_type_ship_date_selected = ' selected="selected"';

            } elseif ((($_SESSION['software']['ecommerce']['view_orders']['date_type'] ?? '') == 'delivered_date') && $delivered_date_ready) {
                $date_type_delivered_date_selected = ' selected="selected"';
            }

            // Delivered Date: an order with a parcel delivered in the period,
            // offered once the parcel's delivered time is kept.
            $output_date_type_field = '<select class="pg-input" name="date_type" aria-label="' . h(lang('Date Type')) . '"><option value="order_date"' . $date_type_order_date_selected . '>' . lang('Order Date') . '</option><option value="ship_date"' . $date_type_ship_date_selected . '>' . lang('Ship Date') . '</option>'
                . ($delivered_date_ready ? '<option value="delivered_date"' . $date_type_delivered_date_selected . '>' . lang('Delivered Date') . '</option>' : '')
                . '</select>';
        }

        // The head's count and Clear read the same fields: those the panel draws.
        $advanced_filters_empty = pg_order_advanced_filters_empty(AFFILIATE_PROGRAM == true, ECOMMERCE_MULTICURRENCY === true, ECOMMERCE_SHIPPING == true);

        $output_advanced_filters =
            '<div class="advanced_filters advanced-filter-bar" id="advanced_filters">
                ' . pg_advanced_filters_head('view_orders.php?advanced_filters=' . $output_advanced_filters_value, $output_advanced_filters_label, pg_advanced_filters_count($_SESSION['software']['ecommerce']['view_orders'] ?? array(), $advanced_filters_empty)) . '
                <form class="advanced-filter-body disable_shortcut" id="search_advanced" action="view_orders.php" method="get">
                    <div class="advanced-filter-scroll">
                    <div class="row">
                        <div class="col-12"><h3 class="pg-group-label mt-7 mb-3">' . lang('Order') . '</h3></div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_order_number" class="pg-field-label">' . lang('Order Number') . '</label>
                            <input class="pg-input" type="text" id="filter_order_number" name="order_number" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['order_number'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_transaction_id" class="pg-field-label">' . lang('Transaction ID') . '</label>
                            <input class="pg-input" type="text" id="filter_transaction_id" name="transaction_id" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['transaction_id'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_authorization_code" class="pg-field-label">' . lang('Authorization Code') . '</label>
                            <input class="pg-input" type="text" id="filter_authorization_code" name="authorization_code" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['authorization_code'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_special_offer_code" class="pg-field-label">' . lang('Special Offer Code') . '</label>
                            <input class="pg-input" type="text" id="filter_special_offer_code" name="special_offer_code" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['special_offer_code'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_referral_source_code" class="pg-field-label">' . lang('Referral Source Code') . '</label>
                            <input class="pg-input" type="text" id="filter_referral_source_code" name="referral_source_code" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['referral_source_code'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_reference_code" class="pg-field-label">' . lang('Reference Code') . '</label>
                            <input class="pg-input" type="text" id="filter_reference_code" name="reference_code" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['reference_code'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_tracking_code" class="pg-field-label">' . lang('Tracking Code') . '</label>
                            <input class="pg-input" type="text" id="filter_tracking_code" name="tracking_code" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['tracking_code'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_http_referer" class="pg-field-label">' . lang('Referring URL') . '</label>
                            <input class="pg-input" type="text" id="filter_http_referer" name="http_referer" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['http_referer'] ?? '')) . '" />
                        </div>
                        ' . $output_currency_row . '
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_ip_address" class="pg-field-label">' . lang('Customer\'s IP Address') . '</label>
                            <input class="pg-input" type="text" id="filter_ip_address" name="ip_address" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['ip_address'] ?? '')) . '" />
                        </div>
                        <div class="col-12"><h3 class="pg-group-label mt-7 mb-3">' . lang('Product') . '</h3></div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_product_name" class="pg-field-label">' . lang('Product Name') . '</label>
                            <input class="pg-input" type="text" id="filter_product_name" name="product_name" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['product_name'] ?? '')) . '" />
                        </div>
                        <div class="col-12"><h3 class="pg-group-label mt-7 mb-3">' . lang('Payment') . '</h3></div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_payment_method" class="pg-field-label">' . lang('Payment Method') . '</label>
                            <select class="pg-input" id="filter_payment_method" name="payment_method"><option value="any"' . $payment_method_any_selected . '>' . lang('Any') . '</option><option value=""' . $payment_method_none_selected . '>' . lang('None') . '</option><option value="Credit/Debit Card"' . $payment_method_credit_debit_card_selected . '>' . lang('Credit/Debit Card') . '</option><option value="PayPal Express Checkout"' . $payment_method_paypal_express_checkout_selected . '>' . lang('PayPal Express Checkout') . '</option><option value="Offline Payment"' . $payment_method_offline_selected . '>' . lang('Offline Payment') . '</option>' . $output_payment_method_driver_options . '</select>
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_card_type" class="pg-field-label">' . lang('Card Type') . '</label>
                            <input class="pg-input" type="text" id="filter_card_type" name="card_type" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['card_type'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_cardholder" class="pg-field-label">' . lang('Cardholder') . '</label>
                            <input class="pg-input" type="text" id="filter_cardholder" name="cardholder" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['cardholder'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_card_number" class="pg-field-label">' . lang('Card Number') . '</label>
                            <input class="pg-input" type="text" id="filter_card_number" name="card_number" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['card_number'] ?? '')) . '" />
                        </div>
                        ' . $output_affiliate . '
                        <div class="col-12"><h3 class="pg-group-label mt-7 mb-3">' . lang('Billing') . '</h3></div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_custom_field_1" class="pg-field-label">' . lang('Custom Field') . '  #1</label>
                            <input class="pg-input" type="text" id="filter_custom_field_1" name="custom_field_1" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['custom_field_1'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_custom_field_2" class="pg-field-label">' . lang('Custom Field') . '  #2</label>
                            <input class="pg-input" type="text" id="filter_custom_field_2" name="custom_field_2" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['custom_field_2'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_billing_salutation" class="pg-field-label">' . lang('Salutation') . '</label>
                            <input class="pg-input" type="text" id="filter_billing_salutation" name="billing_salutation" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['billing_salutation'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_billing_first_name" class="pg-field-label">' . lang('First Name') . '</label>
                            <input class="pg-input" type="text" id="filter_billing_first_name" name="billing_first_name" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['billing_first_name'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_billing_last_name" class="pg-field-label">' . lang('Last Name') . '</label>
                            <input class="pg-input" type="text" id="filter_billing_last_name" name="billing_last_name" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['billing_last_name'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_billing_company" class="pg-field-label">' . lang('Company') . '</label>
                            <input class="pg-input" type="text" id="filter_billing_company" name="billing_company" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['billing_company'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_billing_address_1" class="pg-field-label">' . lang('Address') . ' 1</label>
                            <input class="pg-input" type="text" id="filter_billing_address_1" name="billing_address_1" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['billing_address_1'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_billing_address_2" class="pg-field-label">' . lang('Address') . ' 2</label>
                            <input class="pg-input" type="text" id="filter_billing_address_2" name="billing_address_2" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['billing_address_2'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_billing_city" class="pg-field-label">' . lang('City') . '</label>
                            <input class="pg-input" type="text" id="filter_billing_city" name="billing_city" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['billing_city'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_billing_state" class="pg-field-label">' . lang('State') . '</label>
                            <input class="pg-input" type="text" id="filter_billing_state" name="billing_state" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['billing_state'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_billing_zip_code" class="pg-field-label">' . lang('Zip Code') . '</label>
                            <input class="pg-input" type="text" id="filter_billing_zip_code" name="billing_zip_code" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['billing_zip_code'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_billing_country" class="pg-field-label">' . lang('Country') . '</label>
                            <input class="pg-input" type="text" id="filter_billing_country" name="billing_country" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['billing_country'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_billing_phone_number" class="pg-field-label">' . lang('Phone') . '</label>
                            <input class="pg-input" type="text" id="filter_billing_phone_number" name="billing_phone_number" autocomplete="pg-no-autofill" inputmode="tel" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['billing_phone_number'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_billing_fax_number" class="pg-field-label">' . lang('Fax') . '</label>
                            <input class="pg-input" type="text" id="filter_billing_fax_number" name="billing_fax_number" autocomplete="pg-no-autofill" inputmode="tel" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['billing_fax_number'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_billing_email_address" class="pg-field-label">' . lang('Email') . '</label>
                            <input class="pg-input" type="text" id="filter_billing_email_address" name="billing_email_address" autocomplete="pg-no-autofill" inputmode="email" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['billing_email_address'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_opt_in_status" class="pg-field-label">' . lang('Opt-In Status') . '</label>
                            <select class="pg-input" id="filter_opt_in_status" name="opt_in_status"><option value="any"' . $opt_in_status_any_selected . '>' . lang('Any') . '</option><option value="opt_in"' . $opt_in_status_opt_in_selected . '>' . lang('Opt-In') . '</option><option value="opt_out"' . $opt_in_status_opt_out_selected . '>' . lang('Opt-Out') . '</option></select>
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_po_number" class="pg-field-label">' . lang('PO Number') . '</label>
                            <input class="pg-input" type="text" id="filter_po_number" name="po_number" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['po_number'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_tax_status" class="pg-field-label">' . lang('Tax Status') . '</label>
                            <select class="pg-input" id="filter_tax_status" name="tax_status"><option value="any"' . $tax_status_any_selected . '>' . lang('Any') . '</option><option value="tax_exempt"' . $tax_status_tax_exempt_selected . '>' . lang('Tax-Exempt') . '</option><option value="not_tax_exempt"' . $tax_status_not_tax_exempt_selected . '>' . lang('Not Tax-Exempt') . '</option></select>
                        </div>
                        <div class="col-12"><h3 class="pg-group-label mt-7 mb-3">' . lang('Shipping') . '</h3></div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_shipping_salutation" class="pg-field-label">' . lang('Salutation') . '</label>
                            <input class="pg-input" type="text" id="filter_shipping_salutation" name="shipping_salutation" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['shipping_salutation'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_shipping_first_name" class="pg-field-label">' . lang('First Name') . '</label>
                            <input class="pg-input" type="text" id="filter_shipping_first_name" name="shipping_first_name" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['shipping_first_name'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_shipping_last_name" class="pg-field-label">' . lang('Last Name') . '</label>
                            <input class="pg-input" type="text" id="filter_shipping_last_name" name="shipping_last_name" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['shipping_last_name'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_shipping_company" class="pg-field-label">' . lang('Company') . '</label>
                            <input class="pg-input" type="text" id="filter_shipping_company" name="shipping_company" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['shipping_company'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_shipping_address_1" class="pg-field-label">' . lang('Address') . ' 1</label>
                            <input class="pg-input" type="text" id="filter_shipping_address_1" name="shipping_address_1" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['shipping_address_1'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_shipping_address_2" class="pg-field-label">' . lang('Address') . ' 2</label>
                            <input class="pg-input" type="text" id="filter_shipping_address_2" name="shipping_address_2" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['shipping_address_2'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_shipping_city" class="pg-field-label">' . lang('City') . '</label>
                            <input class="pg-input" type="text" id="filter_shipping_city" name="shipping_city" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['shipping_city'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_shipping_state" class="pg-field-label">' . lang('State') . '</label>
                            <input class="pg-input" type="text" id="filter_shipping_state" name="shipping_state" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['shipping_state'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_shipping_zip_code" class="pg-field-label">' . lang('Zip Code') . '</label>
                            <input class="pg-input" type="text" id="filter_shipping_zip_code" name="shipping_zip_code" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['shipping_zip_code'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_shipping_country" class="pg-field-label">' . lang('Country') . '</label>
                            <input class="pg-input" type="text" id="filter_shipping_country" name="shipping_country" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['shipping_country'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_address_type" class="pg-field-label">' . lang('Address Type') . '</label>
                            <select class="pg-input" id="filter_address_type" name="address_type"><option value="any"' . $address_type_any_selected . '>' . lang('Any') . '</option><option value=""' . $address_type_none_selected . '>' . lang('None') . '</option><option value="residential"' . $address_type_residential_selected . '>' . lang('Residential') . '</option><option value="business"' . $address_type_business_selected . '>' . lang('Business') . '</option></select>
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_shipping_phone_number" class="pg-field-label">' . lang('Phone') . '</label>
                            <input class="pg-input" type="text" id="filter_shipping_phone_number" name="shipping_phone_number" autocomplete="pg-no-autofill" inputmode="tel" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['shipping_phone_number'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_ship_to_name" class="pg-field-label">' . lang('Ship to Name') . '</label>
                            <input class="pg-input" type="text" id="filter_ship_to_name" name="ship_to_name" autocomplete="pg-no-autofill" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['ship_to_name'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_arrival_date_code" class="pg-field-label">' . lang('Arrival Date Code') . '</label>
                            <input class="pg-input" type="text" id="filter_arrival_date_code" name="arrival_date_code" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['arrival_date_code'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_shipping_method_code" class="pg-field-label">' . lang('Shipping Method Code') . '</label>
                            <input class="pg-input" type="text" id="filter_shipping_method_code" name="shipping_method_code" value="' . h(($_SESSION['software']['ecommerce']['view_orders']['shipping_method_code'] ?? '')) . '" />
                        </div>
                        <div class="col-12 sm:col-6 md:col-12 my-1">
                            <label for="filter_shipping_status" class="pg-field-label">' . lang('Shipping Status') . '</label>
                            <select class="pg-input" id="filter_shipping_status" name="shipping_status"><option value="any"' . $shipping_status_any_selected . '>' . lang('Any') . '</option><option value="unshipped"' . $shipping_status_unshipped_selected . '>' . lang('Unshipped') . '</option><option value="shipped"' . $shipping_status_shipped_selected . '>' . lang('Shipped') . '</option></select>
                        </div>
                        <div class="col-12"><h3 class="pg-group-label mt-7 mb-3">' . lang('Date Range') . '</h3></div>
                        <div class="col-12 my-1">' . $output_date_type_field . '</div>
                        <fieldset class="col-12" data-pg-date-selects>
                            <legend class="pg-field-label">' . lang('Start') . '</legend>
                            <select class="form-control my-1" name="start_month" aria-label="' . h(lang('Month')) . '">' . select_month(($_SESSION['software']['ecommerce']['view_orders']['start_month'] ?? '')) . '</select>
                            <div class="input-group input-group-sm">
                                <select class="form-control my-1" name="start_day" aria-label="' . h(lang('Day')) . '">' . select_day(($_SESSION['software']['ecommerce']['view_orders']['start_day'] ?? '')) . '</select>
                                <select class="form-control my-1" name="start_year" aria-label="' . h(lang('Year')) . '">' . select_year($years, ($_SESSION['software']['ecommerce']['view_orders']['start_year'] ?? '')) . '</select>
                            </div>
                        </fieldset>
                        <fieldset class="col-12" data-pg-date-selects>
                            <legend class="pg-field-label">' . lang('End') . '</legend>
                            <select class="form-control my-1" name="stop_month" aria-label="' . h(lang('Month')) . '">' . select_month(($_SESSION['software']['ecommerce']['view_orders']['stop_month'] ?? '')) . '</select>
                            <div class="input-group input-group-sm">
                                <select class="form-control my-1" name="stop_day" aria-label="' . h(lang('Day')) . '">' . select_day(($_SESSION['software']['ecommerce']['view_orders']['stop_day'] ?? '')) . '</select>
                                <select class="form-control my-1" name="stop_year" aria-label="' . h(lang('Year')) . '">' . select_year($years, ($_SESSION['software']['ecommerce']['view_orders']['stop_year'] ?? '')) . '</select>
                            </div>
                        </fieldset>
                        ' . get_date_picker_format() . pg_fields_script() . '
                    </div>
                    </div>
                    ' . pg_advanced_filters_foot(pg_advanced_filters_clear_url('view_orders.php', $advanced_filters_empty)) . '
                </form>
            </div>';
    }
	
	// Get Payment Gateway for button bar output
	$output_gateway_buttons = '';
    $output_payment_mode = '';
	if(ECOMMERCE_PAYMENT_GATEWAY == 'Iyzipay'){
		// if test or live mode for iyzipay gateway. 
		if (ECOMMERCE_PAYMENT_GATEWAY_MODE == 'test') {
			$output_payment_mode = 'sandbox-merchant';
		}else {
            $output_payment_mode = 'merchant';
		}
        
		// The payment provider's own merchant panel, in a tab of its own.
		$output_gateway_buttons = '<a class="btn btn-sm btn-text theme-secondary" href="https://' . $output_payment_mode . '.iyzipay.com/dashboard" target="_blank" rel="noopener noreferrer"><i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>' . h(lang(array('string' => '{var:1} panel', 'vars' => ECOMMERCE_PAYMENT_GATEWAY))) . '</a>';
	}



    // Total of all online sales.
    //
    // This card said "sales" and summed `SELECT total FROM orders` with no
    // condition at all - every abandoned cart, every cancelled order and every
    // order typed in at the counter, added to the figure an operator reads as
    // revenue. It also fetched every order in the shop into PHP to add them up,
    // which is a full table read on each view of this screen.
    //
    // Now it means what the label says: money actually taken, from orders that
    // came from outside. A marketplace order is one of those - the sale is real
    // and the money is real, it was simply made on somebody else's site.
    $online_orders_total = (float) db_value(
        "SELECT SUM(" . pg_order_base_sql('orders.total') . ") FROM orders
        WHERE (status IN ('complete', 'exported'))
          AND (type IN ('online', 'marketplace'))") / 100;

    $online_orders_total_all = prepare_amount($online_orders_total);

    // Money already taken from customers that has not gone back yet.
    //
    // Site-wide like the online total beside it, NOT filtered by the date
    // range or the status picker: a debt does not stop existing because the
    // operator is looking at last year. Filtering it would also make the
    // figure vanish exactly when someone is browsing history, which is when
    // an unnoticed refund is most likely to be sitting there.
    //
    // Each order counts what it still owes (pg_order_cancel_refund_owed()):
    // the payment money only when a payment arrived, plus the gift card part,
    // the figure the order screen shows. Shown through prepare_amount like
    // the other two cards; on a multi-currency shop all three are equally
    // approximate.
    //
    // The column arrives with 2026.1.27. Without it the card shows zero
    // rather than disappearing — an install that cannot answer the question
    // is not an install that owes refunds.
    $refund_pending_total = 0;

    if ($refund_columns_exist) {
        $refund_pending_total = ((float) db_value(
            "SELECT COALESCE(SUM(" . pg_order_base_sql(pg_order_cancel_refund_owed_sql(pg_schema_has('orders', 'paid_at'), pg_schema_has('orders', 'refunded_amount'))) . "), 0)
             FROM orders
             WHERE refund_status IN ('manual_required', 'failed', 'pending')")) / 100;
    }

    $refund_pending_total_all = prepare_amount($refund_pending_total);

    // ── Period navigator ── (pg_period_nav(): the unit is read off the range)
    $vo = $_SESSION['software']['ecommerce']['view_orders'];
    $period_start = mktime(0, 0, 0, (int) ($vo['start_month'] ?? 1), (int) ($vo['start_day'] ?? 1), (int) ($vo['start_year'] ?? date('Y')));
    $period_stop = mktime(0, 0, 0, (int) ($vo['stop_month'] ?? 1), (int) ($vo['stop_day'] ?? 1), (int) ($vo['stop_year'] ?? date('Y')));
    $period_days = (int) round(($period_stop - $period_start) / 86400) + 1;

    $output_period_navigator = pg_period_nav('view_orders.php', $vo, array(
        'day'   => array($decrease_day, $current_day, $increase_day),
        'week'  => array($decrease_week, $current_week, $increase_week),
        'month' => array($decrease_month, $current_month, $increase_month),
        'year'  => array($decrease_year, $current_year, $increase_year),
    ), $output_date_range_time, ' pg-orders-period');

    // ── Statistics strip ──
    // Daily buckets over the range on screen; a range longer than a year is
    // drawn by month. Each order's day is read with the zone's offset of that
    // day (pg_site_time_sql()), as date() reads it: the connection has the
    // offset of today, an hour off for the orders before a clock change.
    $spark_monthly = ($period_days > 366);
    $spark_keys = array();

    if ($spark_monthly) {
        for ($i = 0; ($i < 240) && (($spark_time = mktime(0, 0, 0, (int) date('n', $period_start) + $i, 1, (int) date('Y', $period_start))) <= $period_stop); $i++) {
            $spark_keys[date('Y-m', $spark_time)] = date('m.Y', $spark_time);
        }
    } else {
        for ($i = 0; $i < max(1, $period_days); $i++) {
            $spark_time = mktime(0, 0, 0, (int) date('n', $period_start), (int) date('j', $period_start) + $i, (int) date('Y', $period_start));
            $spark_keys[date('Y-m-d', $spark_time)] = date('d.m', $spark_time);
        }
    }

    $spark_counts = array_fill_keys(array_keys($spark_keys), 0);
    $spark_totals = array_fill_keys(array_keys($spark_keys), 0);

    foreach ((array) db_items(
        "SELECT " . pg_site_time_sql('f.order_date', $spark_monthly ? '%Y-%m' : '%Y-%m-%d', $period_start, mktime(23, 59, 59, (int) date('n', $period_stop), (int) date('j', $period_stop), (int) date('Y', $period_stop))) . " AS bucket, COUNT(*) AS n, SUM(f.total) AS t
        FROM ($orders_filtered_sql) AS f
        GROUP BY bucket") as $spark_row) {

        if (isset($spark_counts[$spark_row['bucket']])) {
            $spark_counts[$spark_row['bucket']] = (int) $spark_row['n'];
            $spark_totals[$spark_row['bucket']] = round(((int) $spark_row['t']) / 100, 2);
        }
    }

    $orders_chart_data = array(
        'labels'   => array_values($spark_keys),
        'counts'   => array_values($spark_counts),
        'totals'   => array_values($spark_totals),
        // The tooltip draws on the canvas, which shows an entity as it is.
        'currency' => html_entity_decode(BASE_CURRENCY_SYMBOL, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
    );

    // One figure of the strip: its label, the value and, at its right, the
    // sparkline of the period when it has one.
    $strip_cell = function ($value, $label, $canvas, $value_class = '', $note = '') {
        return '
                    <div class="pg-figure-strip-cell">
                        <div class="pg-figure-label">' . $label . '</div>
                        <div class="pg-figure-strip-line">
                            <div class="pg-figure-value' . $value_class . '">' . $value . '</div>
                            ' . $note . '
                            ' . (($canvas !== '') ? '<div class="pg-orders-spark"><canvas id="' . $canvas . '" aria-hidden="true"></canvas></div>' : '') . '
                        </div>
                    </div>';
    };

    // The two filtered figures over the period before, of the same length.
    $previous_figures = db_item("SELECT COUNT(*) AS n, COALESCE(SUM(f.total), 0) AS t FROM ($orders_previous_sql) AS f");
    $change_total = pg_order_list_change_html($filter_totals_minor, (int) ($previous_figures['t'] ?? 0));
    $change_count = pg_order_list_change_html((int) $number_of_results, (int) ($previous_figures['n'] ?? 0));

    // The quick filters and their counts over the list without them.
    $output_quick_filters = pg_order_list_quick_html($quick_filter, (array) db_item(pg_order_list_quick_counts_sql($orders_quick_base_sql, $quick_today, $paid_at_column_exists, $quick_status_ready)));

    // Today's four figures as cells of one card; Summary at its end opens the
    // best sellers and the payment methods under it, read when it opens
    // (view_orders.php?summary=1). Open or closed is the person's, kept in
    // the browser as the list's columns are.
    $output_order_stats = '
                <section class="pg-card pg-figure-strip" aria-label="' . h(lang('Figures')) . '">'
                    . $strip_cell($online_orders_total_all, h(lang('Total Sales Amount')) . ' (' . h(lang('Online')) . ')', '')
                    . $strip_cell($filter_totals, h(lang('Total Sales Amount')) . ' (' . h(lang('Current filter')) . ')', 'pg_orders_spark_total', '', $change_total)
                    . $strip_cell(h(pg_format_number((int) $number_of_results, 0)), h(lang('Orders')) . ' (' . h(lang('Current filter')) . ')', 'pg_orders_spark_count', '', $change_count)
                    . $strip_cell($refund_pending_total_all, h(lang('Refund Pending')), '', ($refund_pending_total > 0) ? ' is-bad' : '') . '
                    <div class="pg-figure-strip-end">
                        <button type="button" class="pg-button pg-button-quiet pg-button-sm" id="pg_orders_summary_toggle" aria-expanded="false" aria-controls="pg_orders_summary" data-pg-user="' . (defined('USER_ID') ? (int) USER_ID : 0) . '"><i class="bi bi-bar-chart" aria-hidden="true"></i>' . h(lang('Summary')) . '<i class="bi bi-chevron-down" aria-hidden="true"></i></button>
                    </div>
                    <div class="pg-figure-strip-more" id="pg_orders_summary" data-src="view_orders.php?summary=1" data-failed="' . h(lang('The summary could not be loaded.')) . '" hidden></div>
                </section>';

    // The list named to the assistant: the heading, the period and the
    // toolbar's filters by their labels; the advanced filters' free text
    // stays on the screen.
    $view_orders_state = $_SESSION['software']['ecommerce']['view_orders'] ?? array();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
    pg_assistant_panel_view(lang('View Orders'), array(
        lang('Period')        => pg_list_period_heading($view_orders_state),
        lang('Status')        => (($view_orders_state['status'] ?? '') !== 'any') ? ($status_filter_options[$view_orders_state['status'] ?? ''] ?? '') : '',
        lang('Order Type')    => (($view_orders_state['type'] ?? '') !== 'any') ? ($type_filter_options[$view_orders_state['type'] ?? ''] ?? '') : '',
        lang('Quick filters') => ($quick_filter !== '') ? (pg_order_list_quick_filters()[$quick_filter] ?? '') : '',
        lang('Profit')        => ($order_profit_on && (($view_orders_state['profit'] ?? '') === 'loss')) ? lang('Sold at a loss') : '',
    ));

    $output .=
    pg_page_shell(
        array(
            'title'=> lang('View Orders'),
            'extra classes'=>'store pg-measure-list',
            'icon'=>'store', 
            'heading'=>lang('View Orders'),
            'heading_description' => lang('View and export website orders.'),
            'cancel'=>false
        )
    ) . '
<main id="content" class="container-fluid">
            <div class="row">
            <div class="col-12">
                ' . $liveform->output_errors() . '
                ' . $liveform->get_warnings() . '
                ' . $liveform->output_notices() . '
                <nav id="button_bar" class="pg-toolbar pg-toolbar-rows navigation" aria-label="' . h(lang('Button Bar')) . '">
                    <div class="pg-toolbar-head"><div class="pg-toolbar-part">
                    <a class="pg-button pg-button-fill" href="add_order.php"><i class="bi bi-cart-plus" aria-hidden="true"></i>' . lang(array('string' => 'Add {var:1}', 'vars' => array(lang('Order')))) . '</a>
                    </div></div>
                    <div class="pg-toolbar-tools"><div class="pg-toolbar-part">
                    <form id="search" action="view_orders.php" class="disable_shortcut" method="get">
                        ' . get_token_field() . '
                        <div class="pg-menu-wrap d-inline-block">
                            <button type="button" class="btn btn-sm btn-text theme-secondary no-popover pg-menu-caret" data-bs-toggle="menu" aria-expanded="false"><i class="bi bi-file-earmark-arrow-down me-1" aria-hidden="true"></i>' . lang('Export') . '</button>
                            <ul class="menu shadow">
                                <li><button type="submit" name="submit_data" value="Export Orders (single file)" class="menu-item"><i class="bi bi-file-earmark-arrow-down me-3" aria-hidden="true"></i>' . lang('Single file') . '</button></li>
                                <li><button type="submit" name="submit_data" value="Export Orders (multiple files)" class="menu-item"><i class="bi bi-file-earmark-zip me-3" aria-hidden="true"></i>' . lang('Multiple files') . '</button></li>
                                <li>' . pg_list_excel_button('menu-item') . '</li>
                            </ul>
                        </div>
                        ' . $output_gateway_buttons . '
                    </form>
                    <a class="btn btn-sm btn-text theme-secondary" href="import_shipments.php"><i class="bi bi-truck me-1" aria-hidden="true"></i>' . lang('Import Tracking Numbers') . '</a>
                    <span class="pg-orders-bar-rule" aria-hidden="true"></span>
                    ' . $output_period_navigator . '
                    <div class="pg-orders-bar-end">
                    ' . pg_list_sort_menu('view_orders.php', $sort_columns, $sort_levels, $sort_default) . '
                    ' . pg_filter_select('status', $status_filter_options, (string) ($_SESSION['software']['ecommerce']['view_orders']['status'] ?? ''), array('label' => lang('Status'), 'action' => 'view_orders.php', 'id' => 'status')) . '
                    ' . pg_filter_select('type', $type_filter_options, (string) ($_SESSION['software']['ecommerce']['view_orders']['type'] ?? ''), array('label' => lang('Order Type'), 'action' => 'view_orders.php', 'id' => 'type')) . '
                    ' . ($order_profit_on ? pg_filter_select('profit', array('' => lang('Any profit'), 'loss' => lang('Sold at a loss')), (string) ($_SESSION['software']['ecommerce']['view_orders']['profit'] ?? ''), array('label' => lang('Profit'), 'action' => 'view_orders.php', 'id' => 'profit')) : '') . '
                    <a class="btn btn-sm btn-text theme-secondary' . $output_advanced_filters_class . '" title="' . $output_advanced_filters_label . '" aria-label="' . $output_advanced_filters_label . '" href="view_orders.php?advanced_filters=' . $output_advanced_filters_value . '"><i class="bi ' . $advanced_filters_icon . '" aria-hidden="true"></i></a>
                    </div>
                    </div></div>
                </nav>
                ' . $output_quick_filters . '
                ' . $output_product_filter . '
                ' . $output_advanced_filters . '
                ' . $output_order_stats . '
                <form name="form" action="edit_orders.php" method="post" class="view_orders disable_shortcut">
                    ' . get_token_field() . '
                    <input type="hidden" name="action">
                    <span id="pg_orders_selected" hidden></span>
                    ' . (((int) $number_of_results === 0) ? $output_hidden : $output_hidden . pg_list_table_html($list['source'], $list['page'], lang('View Orders'), '
                                        ' . $output_generate_xlsl_button . '
                                        <button type="button" value="Remove Card Data for Selected" class="btn btn-sm btn-solid theme-primary" title="' . h(lang('Remove Card Data for Selected')) . '" data-confirm-content="' . lang(array('string'=>'WARNING: {var:1} will be permanently removed from the selected order(s).','vars'=>array(lang('Card Data')))) . '"><i class="bi bi-credit-card-2-front me-1" aria-hidden="true"></i><span class="pg-btn-label">' . lang(array('string'=>'Remove Card Data for Selected') ) . '</span></button>
                                        <button type="button" value="Mark Shipped Selected" class="btn btn-sm btn-solid theme-success" title="' . h(lang('Mark Shipped Selected')) . '" ' . $output_mark_shipped_confirm . '><i class="bi bi-truck me-1" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Mark Shipped Selected') . '</span></button>
                                        ' . $output_shipment_label_buttons . '
                                        <button type="button" value="Cancel Selected" class="btn btn-sm btn-solid theme-warning" title="' . h(lang('Cancel Selected')) . '" data-confirm-content="' . h(lang('WARNING: The selected order(s) will be cancelled; orders never completed are skipped. Customers may be sent a cancellation e-mail and payments cancelled or refunded, which cannot be undone. A cancelled order can be restored from its order screen.') . ' ' . lang('The stock of orders with no tracking number is put back.')) . '"><i class="bi bi-x-octagon me-1" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Cancel Selected') . '</span></button>
                                        <button type="button" value="Delete Selected" class="btn btn-sm btn-solid theme-danger" title="' . h(lang('Delete Selected')) . '" data-confirm-content="' . lang(array('string'=>'WARNING: Selected {var:1} will be permanently deleted.','vars'=>array(lang('orders')))) . '"><i class="bi bi-trash me-1" aria-hidden="true"></i><span class="pg-btn-label">' . lang(array('string'=>'Delete Selected') ) . '</span></button>
                    ')) . '
                    ' . $output_xlsl_setup_modal . '
                    ' . $output_shipment_pickup_dialog . '
                </form>
                        <!-- Per-row cancel POST target. Deliberately a sibling of the
                             page form above, never a child: nested forms are dropped by
                             the HTML parser and the button would silently submit the
                             wrong form. One shared form serves every row; the JS below
                             fills in order_id before submitting. -->
                        <form method="post" action="cancel_order.php" id="pg-admin-cancel-form" class="d-none">
                            ' . get_token_field() . '
                            <input type="hidden" name="order_id" value="">
                            <input type="hidden" name="cancellation_reason" value="">
                            <input type="hidden" name="admin_context" value="view_orders">
                            <input type="hidden" name="send_to" value="' . h(PATH . SOFTWARE_DIRECTORY . '/view_orders.php') . '">
                        </form>
            </div>
        </div>
        <script>
        // The bulk actions (edit_orders.php, shipment_label.php) read the
        // selected orders as orders[]: the list is printed whole, so its
        // selection is always a list of ids.
        (function () {
            var root = document.querySelector(".pg-list-table[data-pg-list-table=\"view_orders\"]");
            var holder = document.getElementById("pg_orders_selected");

            if (!root || !holder) { return; }

            root.addEventListener("pg-list-table:selection", function (event) {
                var ids = (event.detail.payload && event.detail.payload.ids) || [];

                holder.textContent = "";
                ids.forEach(function (id) {
                    var input = document.createElement("input");
                    input.type = "hidden";
                    input.name = "orders[]";
                    input.value = id;
                    holder.appendChild(input);
                });
            });
        })();

        // Per-row cancel button — confirm via pgConfirm(), then post the shared
        // #pg-admin-cancel-form (which lives OUTSIDE the page form; see the
        // comment where the button markup is built).
        //
        // The listener is delegated from document rather than bound per button:
        // the list table driver moves rows when it sorts and searches, so
        // delegation keeps the button of every row working.
        //
        // The buttons carry class "no-submit" so the global click handler in
        // backend.src.js leaves them alone.
        (function () {
            document.addEventListener("click", function (ev) {
                var btn = ev.target && ev.target.closest ? ev.target.closest(".pg-admin-cancel-btn") : null;
                if (!btn) return;

                ev.preventDefault();
                ev.stopPropagation();

                var form = document.getElementById("pg-admin-cancel-form");
                var orderId = btn.getAttribute("data-order-id");
                if (!form || !orderId) return;

                var label = btn.getAttribute("data-order-number") || orderId;
                var question = ' . json_encode(lang('Are you sure you want to cancel this order?')) . ' + " (#" + label + ") " + ' . json_encode(lang('The customer may be sent a cancellation e-mail and the payment cancelled or refunded, which cannot be undone. The order can be restored from its order screen.') . ' ' . lang('The stock of orders with no tracking number is put back.')) . ';

                function submitCancel() {
                    form.elements["order_id"].value = orderId;
                    form.submit();
                }

                if (typeof window.pgConfirm !== "function") {
                    if (window.confirm(question)) submitCancel();
                    return;
                }
                window.pgConfirm({
                    title: ' . json_encode(lang('Cancel Order')) . ',
                    message: question,
                    confirmText: ' . json_encode(lang('Cancel Order')) . ',
                    cancelText: ' . json_encode(lang('Do Not Cancel')) . ',
                    variant: "danger"
                }).then(function (ok) {
                    if (ok) submitCancel();
                });
            });
        })();
        </script>
        <script>
        // Summary under the figure strip: closed until opened, its markup read
        // the first time it opens. Open or closed is kept per person in the
        // browser, as the list columns are (pg.list.<user id>.<list>).
        (function () {
            var button = document.getElementById("pg_orders_summary_toggle");
            var box = document.getElementById("pg_orders_summary");

            if (!button || !box) { return; }

            var key = "pg.orders." + (button.getAttribute("data-pg-user") || "0") + ".summary";
            var chevron = button.querySelector(".bi-chevron-down, .bi-chevron-up");
            var state = "";

            var fill = function (html) {
                if (window.jQuery) { window.jQuery(box).html(html); } else { box.innerHTML = html; }
            };

            var load = function () {
                if (state === "loading" || state === "loaded") { return; }
                state = "loading";
                box.setAttribute("aria-busy", "true");
                fetch(box.getAttribute("data-src"), { credentials: "same-origin", headers: { "X-Requested-With": "XMLHttpRequest" } })
                    .then(function (response) {
                        if (!response.ok) { throw new Error(String(response.status)); }
                        return response.text();
                    })
                    .then(function (html) {
                        state = "loaded";
                        fill(html);
                    }, function () {
                        state = "";
                        fill("");
                        var note = document.createElement("p");
                        note.className = "pg-figure-note is-bad";
                        note.setAttribute("role", "alert");
                        note.textContent = box.getAttribute("data-failed");
                        box.appendChild(note);
                    })
                    .then(function () { box.removeAttribute("aria-busy"); });
            };

            var show = function (open) {
                box.hidden = !open;
                button.setAttribute("aria-expanded", open ? "true" : "false");
                button.classList.toggle("is-open", open);
                if (chevron) { chevron.className = "bi " + (open ? "bi-chevron-up" : "bi-chevron-down"); }
                if (open) { load(); }
            };

            button.addEventListener("click", function () {
                var open = box.hidden;
                show(open);
                try {
                    if (open) { localStorage.setItem(key, "1"); } else { localStorage.removeItem(key); }
                } catch (e) { /* storage refused: the choice holds for the page */ }
            });

            var saved = "";
            try { saved = localStorage.getItem(key) || ""; } catch (e) { saved = ""; }
            if (saved === "1") { show(true); }
        })();
        </script>
        <script src="assets/lib/chartjs/chart.umd.min.js"></script>
        <script>
        // The figure strip: the sparklines at the right of two of the figures.
        // Colours come from the theme variables, so the dark theme draws them
        // too. Nothing here replaces the canvases later, so nothing has to be
        // destroyed.
        (function () {
            if (typeof Chart === "undefined") { return; }
            var data = ' . json_encode($orders_chart_data, JSON_HEX_TAG | JSON_HEX_AMP) . ';
            // A panel token can read back as light-dark() text a canvas
            // cannot parse, so every colour is resolved through a probe.
            var probe = document.createElement("span");
            document.body.appendChild(probe);
            var color = function (name, fallback) {
                probe.style.color = "";
                probe.style.color = "var(" + name + ", " + fallback + ")";
                return getComputedStyle(probe).color || fallback;
            };
            var locale = document.documentElement.lang || undefined;
            var money = function (value) { return data.currency + Number(value).toLocaleString(locale, { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
            var count = function (value) { return Number(value).toLocaleString(locale); };
            var primary = color("--pg-primary", "#0d6efd");
            var spark = function (id, type, values, format) {
                var canvas = document.getElementById(id);
                if (!canvas) { return; }
                new Chart(canvas, {
                    type: type,
                    data: { labels: data.labels, datasets: [{ data: values, borderColor: primary, backgroundColor: type === "bar" ? primary : "transparent",
                        borderWidth: 1.5, pointRadius: 0, tension: 0.35, fill: false, barPercentage: 0.9, categoryPercentage: 1 }] },
                    options: {
                        maintainAspectRatio: false,
                        animation: false,
                        interaction: { mode: "index", intersect: false },
                        plugins: { legend: { display: false }, tooltip: { displayColors: false, callbacks: { label: function (ctx) { return format(ctx.parsed.y); } } } },
                        scales: { x: { display: false }, y: { display: false, beginAtZero: true } }
                    }
                });
            };
            spark("pg_orders_spark_total", "line", data.totals, money);
            spark("pg_orders_spark_count", "bar", data.counts, count);
            probe.remove();
        })();
        </script>
    
</main>
' . pg_js_bundle_tags('assets/js/pg_list_table.min.js') .
    output_footer();

    print $output;
    
    $liveform->remove_form('view_orders');
}

class zipfile
{

    var $datasec = array(); // array to store compressed data
    var $ctrl_dir = array(); // central directory
    var $eof_ctrl_dir = "\x50\x4b\x05\x06\x00\x00\x00\x00"; //end of Central directory record
    var $old_offset = 0;

    function add_dir($name)

    // adds "directory" to archive - do this before putting any files in directory!
    // $name - name of directory... like this: "path/"
    // ...then you can add files using add_file with names like "path/file.txt"
    {
        $name = str_replace("\\", "/", $name);

        $fr = "\x50\x4b\x03\x04";
        $fr .= "\x0a\x00";    // ver needed to extract
        $fr .= "\x00\x00";    // gen purpose bit flag
        $fr .= "\x00\x00";    // compression method
        $fr .= "\x00\x00\x00\x00"; // last mod time and date

        $fr .= pack("V",0); // crc32
        $fr .= pack("V",0); //compressed filesize
        $fr .= pack("V",0); //uncompressed filesize
        $fr .= pack("v", strlen($name) ); //length of pathname
        $fr .= pack("v", 0 ); //extra field length
        $fr .= $name;
        // end of "local file header" segment

        // no "file data" segment for path

        // "data descriptor" segment (optional but necessary if archive is not served as file);
        // a directory has no data, so its CRC and both sizes are zero
        $fr .= pack("V",0); //crc32
        $fr .= pack("V",0); //compressed filesize
        $fr .= pack("V",0); //uncompressed filesize

        // add this entry to array
        $this -> datasec[] = $fr;

        $new_offset = strlen(implode("", $this->datasec));

        // ext. file attributes mirrors MS-DOS directory attr byte, detailed
        // at http://support.microsoft.com/support/kb/articles/Q125/0/19.asp

        // now add to central record
        $cdrec = "\x50\x4b\x01\x02";
        $cdrec .="\x00\x00";    // version made by
        $cdrec .="\x0a\x00";    // version needed to extract
        $cdrec .="\x00\x00";    // gen purpose bit flag
        $cdrec .="\x00\x00";    // compression method
        $cdrec .="\x00\x00\x00\x00"; // last mod time & date
        $cdrec .= pack("V",0); // crc32
        $cdrec .= pack("V",0); //compressed filesize
        $cdrec .= pack("V",0); //uncompressed filesize
        $cdrec .= pack("v", strlen($name) ); //length of filename
        $cdrec .= pack("v", 0 ); //extra field length
        $cdrec .= pack("v", 0 ); //file comment length
        $cdrec .= pack("v", 0 ); //disk number start
        $cdrec .= pack("v", 0 ); //internal file attributes
        $ext = "\x00\x00\x10\x00";
        $ext = "\xff\xff\xff\xff";
        $cdrec .= pack("V", 16 ); //external file attributes  - 'directory' bit set

        $cdrec .= pack("V", $this -> old_offset ); //relative offset of local header
        $this -> old_offset = $new_offset;

        $cdrec .= $name;
        // optional extra field, file comment goes here
        // save to array
        $this -> ctrl_dir[] = $cdrec;


    }


    function add_file($data, $name)

    // adds "file" to archive
    // $data - file contents
    // $name - name of file in archive. Add path if your want

    {
        $name = str_replace("\\", "/", $name);
        //$name = str_replace("\\", "\\\\", $name);

        $fr = "\x50\x4b\x03\x04";
        $fr .= "\x14\x00";    // ver needed to extract
        $fr .= "\x00\x00";    // gen purpose bit flag
        $fr .= "\x08\x00";    // compression method
        $fr .= "\x00\x00\x00\x00"; // last mod time and date

        $unc_len = strlen($data);
        $crc = crc32($data);
        $zdata = gzcompress($data);
        $zdata = substr( substr($zdata, 0, strlen($zdata) - 4), 2); // fix crc bug
        $c_len = strlen($zdata);
        $fr .= pack("V",$crc); // crc32
        $fr .= pack("V",$c_len); //compressed filesize
        $fr .= pack("V",$unc_len); //uncompressed filesize
        $fr .= pack("v", strlen($name) ); //length of filename
        $fr .= pack("v", 0 ); //extra field length
        $fr .= $name;
        // end of "local file header" segment

        // "file data" segment
        $fr .= $zdata;

        // "data descriptor" segment (optional but necessary if archive is not served as file)
        $fr .= pack("V",$crc); //crc32
        $fr .= pack("V",$c_len); //compressed filesize
        $fr .= pack("V",$unc_len); //uncompressed filesize

        // add this entry to array
        $this -> datasec[] = $fr;

        $new_offset = strlen(implode("", $this->datasec));

        // now add to central directory record
        $cdrec = "\x50\x4b\x01\x02";
        $cdrec .="\x00\x00";    // version made by
        $cdrec .="\x14\x00";    // version needed to extract
        $cdrec .="\x00\x00";    // gen purpose bit flag
        $cdrec .="\x08\x00";    // compression method
        $cdrec .="\x00\x00\x00\x00"; // last mod time & date
        $cdrec .= pack("V",$crc); // crc32
        $cdrec .= pack("V",$c_len); //compressed filesize
        $cdrec .= pack("V",$unc_len); //uncompressed filesize
        $cdrec .= pack("v", strlen($name) ); //length of filename
        $cdrec .= pack("v", 0 ); //extra field length
        $cdrec .= pack("v", 0 ); //file comment length
        $cdrec .= pack("v", 0 ); //disk number start
        $cdrec .= pack("v", 0 ); //internal file attributes
        $cdrec .= pack("V", 32 ); //external file attributes - 'archive' bit set

        $cdrec .= pack("V", $this -> old_offset ); //relative offset of local header
//        echo "old offset is ".$this->old_offset.", new offset is $new_offset<br>";
        $this -> old_offset = $new_offset;

        $cdrec .= $name;
        // optional extra field, file comment goes here
        // save to central directory
        $this -> ctrl_dir[] = $cdrec;
    }

    function file() { // dump out file
        $data = implode("", $this -> datasec);
        $ctrldir = implode("", $this -> ctrl_dir);

        return
            $data.
            $ctrldir.
            $this -> eof_ctrl_dir.
            pack("v", sizeof($this -> ctrl_dir)).     // total # of entries "on this disk"
            pack("v", sizeof($this -> ctrl_dir)).     // total # of entries overall
            pack("V", strlen($ctrldir)).             // size of central dir
            pack("V", strlen($data)).                 // offset to start of central dir
            "\x00\x00";                             // .zip file comment length
    }
}