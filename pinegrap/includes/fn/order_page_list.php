<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The filters of the Orders list (view_orders.php) as SQL: the period, the
 * status, the type, the quick filter, one product and the advanced filters.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/advanced_filters.php');

/** The Status filter's condition, '' for every status. */
function pg_order_page_list_status_sql($status, $refund_known, $paid_known, $short_known)
{
    switch ((string) $status) {
        case 'any':
            return '';

        case 'incomplete':
        case 'complete':
        case 'exported':
            return "AND (orders.status = '" . $status . "')";

        // Both spellings, for an address kept from before the enum's
        // 'cancelled'.
        case 'canceled':
        case 'cancelled':
            return "AND (orders.status = 'cancelled')";

        case 'refund_pending':
            // Cancelled orders whose money has not gone back to the customer
            // yet: 'pending', 'failed' and 'manual_required' all mean the
            // customer is still owed. Not a value of orders.status, which
            // stays 'cancelled'. Without the column, the default view.
            if ($refund_known) {
                return "AND (orders.refund_status IN ('manual_required', 'failed', 'pending'))";
            }
            break;

        case 'awaiting_transfer':
            // The order is complete, its payment is what is missing: the
            // same condition pg_order_awaiting_payment() reads off one row.
            // An order whose gift cards left part unpaid waits for that too.
            if ($paid_known) {
                return "AND ((((orders.payment_method = 'Offline Payment') AND (orders.paid_at = 0) AND (orders.status IN ('complete', 'exported')))"
                    . ($short_known ? ' OR ' . pg_order_gift_card_short_waits_sql('orders') : '') . '))';
            }
            break;
    }

    return "AND ((orders.status = 'complete') OR (orders.status = 'exported'))";
}

/**
 * The Type filter's condition, '' for every type. "Online" means the order
 * came from outside rather than being typed in here, so a marketplace order
 * belongs inside it.
 */
function pg_order_page_list_type_sql($type)
{
    $types = array(
        'online' => "AND (orders.type IN ('online', 'marketplace'))",
        'marketplace' => "AND (orders.type = 'marketplace')",
        'local' => "AND (orders.type = 'local')",
    );

    return $types[(string) $type] ?? '';
}

/**
 * The advanced filters: their conditions and the joins they need. The
 * order_items and ship_tos joins repeat an order, so every reader takes the
 * orders distinct.
 */
function pg_order_page_list_advanced(array $state, $order_date_type)
{
    $value = function ($name) use ($state) {
        return (string) ($state[$name] ?? '');
    };
    $like = function ($column, $text) {
        return '(' . $column . " LIKE '" . escape(pg_list_like_pattern($text)) . "')";
    };

    $where = '';
    $joins = array('order_items' => '', 'ship_tos' => '', 'billing_states' => '', 'billing_countries' => '', 'shipping_states' => '', 'shipping_countries' => '');
    $shipping = ($order_date_type === 'ship_date');

    // A text box of the panel => its column.
    $columns = array('ip_address' => 'INET_NTOA(orders.ip_address)');

    foreach (array('order_number', 'transaction_id', 'authorization_code', 'special_offer_code', 'referral_source_code', 'reference_code', 'tracking_code', 'http_referer',
        'card_type', 'cardholder', 'card_number', 'custom_field_1', 'custom_field_2', 'billing_salutation', 'billing_first_name', 'billing_last_name', 'billing_company',
        'billing_address_1', 'billing_address_2', 'billing_city', 'billing_zip_code', 'billing_phone_number', 'billing_fax_number', 'billing_email_address', 'po_number') as $name) {
        $columns[$name] = 'orders.' . $name;
    }

    if (AFFILIATE_PROGRAM == true) {
        $columns['affiliate_code'] = 'orders.affiliate_code';
    }

    $ship_columns = array(
        'ship_to_name' => 'ship_to_name', 'shipping_salutation' => 'salutation', 'shipping_first_name' => 'first_name', 'shipping_last_name' => 'last_name',
        'shipping_company' => 'company', 'shipping_address_1' => 'address_1', 'shipping_address_2' => 'address_2', 'shipping_city' => 'city',
        'shipping_zip_code' => 'zip_code', 'shipping_phone_number' => 'phone_number', 'arrival_date_code' => 'arrival_date_code', 'shipping_method_code' => 'shipping_method_code',
    );

    foreach ($columns as $name => $column) {
        if ($value($name)) {
            $where .= ' AND ' . $like($column, $value($name));
        }
    }

    foreach ($ship_columns as $name => $column) {
        if ($value($name)) {
            $where .= ' AND ' . $like('ship_tos.' . $column, $value($name));
            $shipping = true;
        }
    }

    // order_items.product_name is the SKU (products.name); the name people
    // know is products.short_description, so the filter matches either. A
    // subquery, not a join: the order items exports read order_items
    // directly, without the order_items join.
    if ($value('product_name')) {
        $where .= ' AND (' . $like('order_items.product_name', $value('product_name'))
            . ' OR (order_items.product_id IN (SELECT products.id FROM products WHERE ' . $like('products.short_description', $value('product_name')) . ')))';
        $joins['order_items'] = ' LEFT JOIN order_items ON orders.id = order_items.order_id';
    }

    // The methods the filter offers: none, the built-in ones it has always
    // listed and each redirect driver's (pg_payment_driver_methods()).
    $payment_method = (string) ($state['payment_method'] ?? 'any');

    if (in_array($payment_method, array_merge(array('', 'Credit/Debit Card', 'PayPal Express Checkout', 'Offline Payment'), array_keys(pg_payment_driver_methods())), true)) {
        $where .= " AND (orders.payment_method = '" . escape($payment_method) . "')";
    }

    if ($value('billing_state')) {
        $where .= ' AND (' . $like('orders.billing_state', $value('billing_state')) . ' OR ' . $like('billing_states.name', $value('billing_state')) . ')';
        $joins['billing_states'] = pg_order_list_state_join('billing_states', 'orders.billing_state', 'orders.billing_country');
    }

    if ($value('billing_country_code') !== '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/sales_map.php');
        $where .= pg_order_billing_country_exact_sql($value('billing_country_code'));
    } elseif ($value('billing_country')) {
        $where .= ' AND (' . $like('orders.billing_country', $value('billing_country')) . ' OR ' . $like('billing_countries.name', $value('billing_country'))
            . pg_order_country_filter_sql('orders.billing_country', $value('billing_country')) . ')';
    }

    if ($value('billing_country')) {
        $joins['billing_countries'] = ' LEFT JOIN countries as billing_countries ON orders.billing_country = billing_countries.code';
    }

    // The choices with two sides: a yes/no column of the order.
    foreach (array('opt_in_status' => array('orders.opt_in', 'opt_in', 'opt_out'), 'tax_status' => array('orders.tax_exempt', 'tax_exempt', 'not_tax_exempt')) as $name => $choice) {
        if ($value($name) === $choice[1]) {
            $where .= ' AND (' . $choice[0] . " = '1')";
        } elseif ($value($name) === $choice[2]) {
            $where .= ' AND (' . $choice[0] . " = '0')";
        }
    }

    if ($value('shipping_state')) {
        $where .= ' AND (' . $like('ship_tos.state', $value('shipping_state')) . ' OR ' . $like('shipping_states.name', $value('shipping_state')) . ')';
        $joins['shipping_states'] = pg_order_list_state_join('shipping_states', 'ship_tos.state', 'ship_tos.country');
        $shipping = true;
    }

    if ($value('shipping_country')) {
        $where .= ' AND (' . $like('ship_tos.country', $value('shipping_country')) . ' OR ' . $like('shipping_countries.name', $value('shipping_country'))
            . pg_order_country_filter_sql('ship_tos.country', $value('shipping_country')) . ')';
        $joins['shipping_countries'] = ' LEFT JOIN countries as shipping_countries ON ship_tos.country = shipping_countries.code';
        $shipping = true;
    }

    $address_type = (string) ($state['address_type'] ?? 'any');

    if (in_array($address_type, array('', 'residential', 'business'), true)) {
        $where .= " AND (ship_tos.address_type = '" . $address_type . "')";
        $shipping = true;
    }

    if (in_array($value('shipping_status'), array('shipped', 'unshipped'), true)) {
        $where .= " AND ((SELECT COUNT(*) FROM order_items WHERE (order_items.order_id = orders.id) AND (order_items.ship_to_id != '0')"
            . ' AND (order_items.quantity > order_items.shipped_quantity)) ' . (($value('shipping_status') === 'shipped') ? '=' : '>') . ' 0)';
    }

    if ((ECOMMERCE_MULTICURRENCY === true) && $value('currency_code')) {
        $where .= " AND (orders.currency_code = '" . escape($value('currency_code')) . "')";
    }

    if ($shipping) {
        $joins['ship_tos'] = ' LEFT JOIN ship_tos ON orders.id = ship_tos.order_id';
    }

    return array('where' => $where, 'joins' => $joins);
}

/**
 * Every filter of the screen as SQL. The screen's figures, its list
 * and its exports all read the orders with it.
 */
function pg_order_page_list_filter(array $state, $user)
{
    // The columns that came with later upgrades, probed once.
    $filter = array(
        'refund_known' => pg_schema_has('orders', 'refund_status'),
        'paid_known' => pg_schema_has('orders', 'paid_at'),
        'today' => date('Y-m-d'),
        'status_ready' => pg_shipment_rows_ready(),
    );

    $filter['status'] = pg_order_page_list_status_sql((string) ($state['status'] ?? ''), $filter['refund_known'], $filter['paid_known'], pg_order_gift_card_short_ready());

    // The Type filter alone, taken apart by the count of what the filters hide.
    $filter['type_only'] = pg_order_page_list_type_sql($state['type'] ?? '');
    $filter['type'] = $filter['type_only'];

    // The order's net profit (includes/erp/order_profit_view.php): the column
    // and the "Sold at a loss" filter only with Accounting on and ERP access,
    // as product cost is seen nowhere else. Without it neither is drawn and a
    // filter kept in the session does nothing.
    $filter['profit_on'] = false;

    if (defined('ERP_ENABLED') && ERP_ENABLED && (((int) ($user['role'] ?? 9) < 3) || !empty($user['manage_erp']))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit_view.php');
        $filter['profit_on'] = erp_order_profit_shown($user);
    }

    if ($filter['profit_on']) {
        $filter['type'] .= ' ' . erp_order_profit_filter_sql((string) ($state['profit'] ?? ''));
    }

    // The quick filters narrow every query the other filters narrow; their
    // counts are taken over the list without them.
    $filter['type_without_quick'] = $filter['type'];
    $quick = pg_order_list_quick_sql(pg_order_list_quick_value($state['quick'] ?? ''), $filter['today'], $filter['paid_known'], $filter['status_ready']);

    if ($quick !== '') {
        $filter['type'] .= ' AND ' . $quick;
    }

    // The filters after Type (profit, quick filter): kept by that count.
    $filter['type_rest'] = (string) substr($filter['type'], strlen($filter['type_only']));

    $start = (int) mktime(0, 0, 0, (int) ($state['start_month'] ?? 0), (int) ($state['start_day'] ?? 0), (int) ($state['start_year'] ?? 0));
    $stop = (int) mktime(23, 59, 59, (int) ($state['stop_month'] ?? 0), (int) ($state['stop_day'] ?? 0), (int) ($state['stop_year'] ?? 0));

    // The period reads the order date, or with the advanced filters open the
    // ship date or the delivered date the Date Type picks
    // (pg_order_list_date_type()). The delivered date keeps the orders with a
    // parcel delivered in the period: the dashboard's Delivered box counts the
    // same orders (pg_order_list_delivered_sql()).
    $advanced_on = !empty($state['advanced_filters']);
    $filter['delivered_ready'] = pg_schema_has('shipping_tracking_numbers', 'delivered_at');
    $date_type = pg_order_list_date_type($state['date_type'] ?? '', $advanced_on, $filter['delivered_ready']);
    $filter['date_type'] = $date_type;
    $period = function ($start, $stop) use ($date_type) {
        if ($date_type === 'ship_date') {
            return "WHERE (ship_tos.ship_date >= '" . date('Y-m-d', $start) . "') AND (ship_tos.ship_date <= '" . date('Y-m-d', $stop) . "')";
        }

        if ($date_type === 'delivered_date') {
            return 'WHERE ' . pg_order_list_delivered_sql($start, $stop);
        }

        return 'WHERE (orders.order_date >= ' . $start . ') AND (orders.order_date <= ' . $stop . ')';
    };

    // The same condition over the period before, of the same length: the
    // filtered figures of the strip show their change against it.
    list($previous_start, $previous_stop) = pg_order_list_previous_period($start, $stop);
    $filter['where_period'] = $period($start, $stop);
    $filter['where_previous_period'] = $period((int) $previous_start, (int) $previous_stop);
    $filter['start'] = $start;
    $filter['stop'] = $stop;

    // One product by its id (product_id=), as Edit Product's Performance card
    // links to it: its orders and carts only. Not an advanced filter, so it
    // applies with the panel closed; the Product Name search stays a search.
    $filter['product_id'] = pg_order_list_product_id($state['product_id'] ?? '');
    $filter['where'] = $filter['where_period'] . pg_order_list_product_sql($filter['product_id'], pg_order_item_active_sql('order_items'));

    $advanced = $advanced_on
        ? pg_order_page_list_advanced($state, $date_type)
        : array('where' => '', 'joins' => array_fill_keys(array('order_items', 'ship_tos', 'billing_states', 'billing_countries', 'shipping_states', 'shipping_countries'), ''));
    $filter['where'] .= $advanced['where'];
    $filter['joins'] = $advanced['joins'];

    return $filter;
}

/**
 * Whether an export of the orders carries the currency_code column: always
 * with several currencies on, else only when an order is in another currency
 * (a market's), as its amounts would read as base money.
 */
function pg_order_page_list_export_currency_on(array $orders, $base, $multicurrency)
{
    return $multicurrency || !pg_order_list_one_currency($orders, $base);
}

/** The currency_code cell of an export: the currency the order's amounts are in. */
function pg_order_page_list_export_currency_cell(array $order, $base, $column_on)
{
    return $column_on ? '"' . pg_csv_formula_guard(pg_order_amount_currency($order, $base)) . '",' : '';
}
