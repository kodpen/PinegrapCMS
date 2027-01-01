<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Orders list (view_orders.php) read from the server a batch at a time:
 * the screen's filters as SQL, the columns with what each sorts by, the
 * search over what the cells show, the rows' cells and the orders a bulk
 * action works on.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/commerce_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/advanced_filters.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_tab.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cart.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_card_data.php');

/**
 * Who may read the list: the same right the screen asks for
 * (validate_ecommerce_access()).
 */
function pg_order_page_list_allowed($user)
{
    return is_array($user) && (((int) ($user['role'] ?? 9) < 3) || !empty($user['manage_ecommerce']));
}

/**
 * The filters a later batch, an export or a whole-range choice needs to read
 * the same orders again: the known names alone, as text. The advanced ones
 * only while their panel is open.
 */
function pg_order_page_list_state($state)
{
    $state = is_array($state) ? $state : array();
    $names = array('start_month', 'start_day', 'start_year', 'stop_month', 'stop_day', 'stop_year', 'status', 'type', 'profit', 'quick', 'product_id', 'product_bundles', 'card_data');

    if (!empty($state['advanced_filters'])) {
        $names = array_merge($names, array('advanced_filters', 'billing_country_code'), array_keys(pg_order_advanced_filters_empty(true, true, true)));
    }

    $kept = array();

    foreach ($names as $name) {
        if (isset($state[$name]) && is_scalar($state[$name])) {
            $kept[$name] = (string) $state[$name];
        }
    }

    return $kept;
}

/**
 * Whether a request reads the orders of a page already on screen rather than
 * opening the list: the three exports and the summary.
 *
 * @param array $request $_REQUEST
 * @return bool
 */
function pg_order_page_list_reads_tab(array $request)
{
    return in_array($request['submit_data'] ?? '', array('Export Orders (single file)', 'Export Orders (multiple files)'), true)
        || (($request['excel'] ?? '') === '1')
        || (($request['summary'] ?? '') === '1');
}

/**
 * The filters a request works with. Every tab of a browser shares one
 * session, so a page names its own filters (list_tab): the screen goes on
 * from those with the filters just sent, or from the ones kept last when the
 * page names none that are known. An export or the summary takes its page's
 * filters exactly as they were, the period included.
 *
 * @param array $kept    the filters kept last in the session
 * @param array $request $_REQUEST
 * @return array|null null: an export or the summary of a page whose filters
 *                    are no longer known
 */
function pg_order_page_list_opening_state(array $kept, array $request)
{
    $state = pg_list_tab_state('view_orders', $request['list_tab'] ?? '');

    if (pg_order_page_list_reads_tab($request)) {
        return $state;
    }

    if ($state === null) {
        $state = $kept;
    }

    // The shipping report opens this screen with a fresh view.
    if (($request['reset'] ?? '') === 'true') {
        $state = array();
    }

    unset($request['list_tab'], $request['reset'], $request['token'], $request['submit_data']);

    foreach ($request as $name => $value) {
        // Cookie arrays are part of $_REQUEST under some php.ini settings.
        if (is_string($value)) {
            $state[$name] = trim($value);
        }
    }

    return $state;
}

/**
 * Forgets the filters of an opening that never ended (memory, time limit, a
 * failed query): they are kept in the session, so the same range would close
 * the screen until the person signs out.
 */
function pg_order_page_list_drop_failed($session)
{
    $session = is_array($session) ? $session : array();

    if (!empty($session['view_orders_opening'])) {
        unset($session['view_orders_opening'], $session['ecommerce']['view_orders']);
    }

    return $session;
}

/** The Status filter's condition, '' for every status. */
function pg_order_page_list_status_sql($status, $refund_known, $paid_known, $short_known)
{
    switch ((string) $status) {
        case 'any':
            return '';

        // What the dashboard's figures and cards count.
        case 'placed':
            return "AND (orders.status != 'incomplete')";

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
                return "AND ((((orders.payment_method = 'Offline Payment') AND " . pg_order_payment_waits_sql(false, false) . " AND (orders.status IN ('complete', 'exported')))"
                    . ($short_known ? ' OR ' . pg_order_gift_card_short_waits_sql('orders') : '') . '))';
            }
            break;
    }

    return "AND ((orders.status = 'complete') OR (orders.status = 'exported'))";
}

/**
 * The Status filter's name for the unpaid offline payments: while the
 * cod_code event is on they are orders paid on delivery, not bank
 * transfers (pg_order_is_cod()).
 *
 * @param bool|null $cod_on pg_cod_event_on(), read when null
 * @return string
 */
function pg_order_page_list_awaiting_label($cod_on = null)
{
    $cod_on = ($cod_on === null) ? pg_cod_event_on() : (bool) $cod_on;

    return $cod_on ? lang('Awaiting payment') : lang('Awaiting Bank Transfer');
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
 * orders distinct. The card number is compared as $user is shown it.
 */
function pg_order_page_list_advanced(array $state, $order_date_type, $user = null)
{
    $value = function ($name) use ($state) {
        return (string) ($state[$name] ?? '');
    };
    $like = function ($column, $text) {
        return '(' . $column . " LIKE '" . escape(pg_list_like_pattern($text)) . "')";
    };
    // A phone box: the text as typed, or the same number written another way.
    $like_phone = function ($column, $text) use ($like) {
        $digits = pg_phone_search_national($text);

        return ($digits === '') ? $like($column, $text) : '(' . $like($column, $text) . ' OR ' . $like(pg_sms_number_sql($column), $digits) . ')';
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

    $columns['card_number'] = pg_order_card_number_sql($user);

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
            $where .= ' AND ' . (($name === 'billing_phone_number') ? $like_phone($column, $value($name)) : $like($column, $value($name)));
        }
    }

    foreach ($ship_columns as $name => $column) {
        if ($value($name)) {
            $where .= ' AND ' . (($name === 'shipping_phone_number') ? $like_phone('ship_tos.' . $column, $value($name)) : $like('ship_tos.' . $column, $value($name)));
            $shipping = true;
        }
    }

    // order_items.product_name is the SKU (products.name); the name people
    // know is products.short_description, or the title the line keeps
    // (pg_order_line_title_sql()), so the filter matches any of them. A
    // subquery, not a join: the order items exports read order_items
    // directly, without the order_items join.
    if ($value('product_name')) {
        $where .= ' AND (' . $like('order_items.product_name', $value('product_name'))
            . ' OR (order_items.product_id IN (SELECT products.id FROM products WHERE ' . $like('products.short_description', $value('product_name')) . '))'
            . (pg_order_line_title_ready() ? ' OR ' . $like('order_items.product_title', $value('product_name')) : '')
            . pg_order_list_bundle_name_sql("'" . escape(pg_list_like_pattern($value('product_name'))) . "'", pg_schema_has('order_item_components'), pg_order_part_title_ready()) . ')';
        $joins['order_items'] = ' LEFT JOIN order_items ON orders.id = order_items.order_id';
    }

    // The methods the filter offers: none, and every one a checkout stores.
    $payment_method = (string) ($state['payment_method'] ?? 'any');

    if (in_array($payment_method, array_merge(array(''), pg_payment_method_values()), true)) {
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

    // The quick filters' own reading of what has left, without the payment:
    // the Shipping Report links here and counts unpaid orders too.
    if (in_array($value('shipping_status'), array('shipped', 'unshipped'), true)) {
        $where .= ' AND ' . pg_order_list_quick_sql(($value('shipping_status') === 'shipped') ? 'sent' : 'unshipped', date('Y-m-d'), false, pg_shipment_rows_ready());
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
 * Every filter of the screen as SQL. The screen's figures and exports, a
 * later batch and a whole-range choice all read the orders with it.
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
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit_view.php');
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
    $shipping_status = (string) ($state['shipping_status'] ?? '');
    $moved = '';

    // An address that waits for a moved pre-order is under its day of now, as
    // the Shipping Report counts it.
    if ($date_type === 'ship_date') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/preorder_address_day.php');
        $moved = pg_preorder_address_moved_sql($filter['today']);
    }

    $period = function ($start, $stop) use ($date_type, $shipping_status, $moved) {
        if ($date_type === 'ship_date') {
            return 'WHERE ' . pg_preorder_ship_date_between_sql(date('Y-m-d', $start), date('Y-m-d', $stop), $shipping_status === 'unshipped', $moved);
        }

        if ($date_type === 'delivered_date') {
            return 'WHERE ' . pg_order_list_delivered_sql($start, $stop);
        }

        $order_date = 'WHERE (orders.order_date >= ' . $start . ') AND (orders.order_date <= ' . $stop . ')';

        // Without a ship date the order date is the one to go by.
        if ($date_type === 'no_ship_date') {
            return $order_date . ' AND ' . pg_order_list_no_ship_date_sql($shipping_status);
        }

        return $order_date;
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
    // The orders of a bundle it was sold in come with product_bundles=1.
    $filter['product_id'] = pg_order_list_product_id($state['product_id'] ?? '');
    $filter['product_bundles'] = (($state['product_bundles'] ?? '') === '1') && pg_schema_has('order_item_components');
    $filter['where'] = $filter['where_period'] . pg_order_list_product_sql($filter['product_id'], pg_order_item_active_sql('order_items'), $filter['product_bundles']);

    // The orders that need only their card's last four digits, as System
    // Status links to them; read for whoever may see card data.
    $filter['card_data'] = pg_order_card_data_filter_on($state, $user);

    if ($filter['card_data']) {
        $filter['where'] .= ' AND ' . pg_order_card_data_kept_where();
    }

    // An open order nobody put a line in is no cart: on no status, and in no
    // count of what the filters hide.
    $filter['where'] .= ' AND ' . pg_order_cart_lines_sql();

    // The orders without a ship date have read the shipping status above.
    $advanced = $advanced_on
        ? pg_order_page_list_advanced((($date_type === 'no_ship_date') ? array('shipping_status' => 'any') : array()) + $state, $date_type, $user)
        : array('where' => '', 'joins' => array_fill_keys(array('order_items', 'ship_tos', 'billing_states', 'billing_countries', 'shipping_states', 'shipping_countries'), ''));
    $filter['where'] .= $advanced['where'];
    $filter['joins'] = $advanced['joins'];

    return $filter;
}

/** The orders with their user, contact and the joins of the advanced filters. */
function pg_order_page_list_from(array $joins)
{
    return 'orders LEFT JOIN user ON orders.user_id = user.user_id LEFT JOIN contacts ON orders.contact_id = contacts.id' . pg_contact_since_sql('orders', null) . ' ' . implode(' ', array_filter($joins));
}

/**
 * The columns an order sorts by, code => heading, in the order the table
 * shows them. Affiliate Code only while the affiliate program is on.
 */
function pg_order_page_list_sort_columns()
{
    $columns = array(
        'order_number' => lang('Order Number'),
        'order_date' => lang('Order Date'),
        'customer' => lang('Customer'),
        'status' => lang('Status'),
        'total' => lang('Total'),
        'first_name' => lang('First Name'),
        'last_name' => lang('Last Name'),
        'type' => lang('Type'),
        'user' => lang('User'),
        'tracking_code' => lang('Tracking Code'),
        'member_id' => MEMBER_ID_LABEL,
    );

    if (AFFILIATE_PROGRAM == true) {
        $columns['affiliate_code'] = lang('Affiliate Code');
    }

    return $columns;
}

function pg_order_page_list_sort_default()
{
    return array('sort' => 'order_date', 'order' => 'desc');
}

/** A first and a last name as one text, as SQL; '' for none. */
function pg_order_page_list_name_sql($first, $last)
{
    return 'TRIM(CONCAT(TRIM(COALESCE(' . $first . ", '')), ' ', TRIM(COALESCE(" . $last . ", ''))))";
}

/** The customer the order itself names, as SQL: the name, else the company; NULL for none. */
function pg_order_page_list_order_name_sql()
{
    return 'COALESCE(NULLIF(' . pg_order_page_list_name_sql('orders.billing_first_name', 'orders.billing_last_name') . ", ''), NULLIF(TRIM(orders.billing_company), ''))";
}

/** The Customer cell's text as SQL (pg_order_list_customer_text()). */
function pg_order_page_list_customer_sql()
{
    return 'COALESCE(' . pg_order_page_list_order_name_sql() . ', ' . pg_order_page_list_name_sql('contacts.first_name', 'contacts.last_name') . ')';
}

/** The search columns that stand in other tables than the order's, looked up order by order. */
function pg_order_page_list_search_looked_up()
{
    return array(
        pg_name_search_column(pg_order_page_list_customer_sql()),
        // The product the Products cell names: the first line's.
        "(SELECT " . pg_order_line_name_sql('line', 'line_product') . " FROM order_items AS line LEFT JOIN products AS line_product ON line_product.id = line.product_id"
            . ' WHERE line.order_id = orders.id' . pg_order_item_active_sql('line') . ' ORDER BY line.id LIMIT 1)',
        pg_name_search_column('user.user_username'),
        // The parcels' numbers, which a carrier's list and a customer's call
        // name; the Action cell opens them.
        '(SELECT GROUP_CONCAT(sent_parcel.number) FROM shipping_tracking_numbers AS sent_parcel WHERE sent_parcel.order_id = orders.id)',
        'contacts.member_id',
    );
}

/**
 * The same cells as pg_order_page_list_search_looked_up(), and the same
 * orders for a word, with each table read once: the matching contacts, users,
 * lines and parcels first, then their orders. Its time does not follow the
 * period, so it serves the long ones (pg_order_list_from_lines()).
 *
 * @return array pg_list_search_where() columns
 */
function pg_order_page_list_search_tables()
{
    $order_name = pg_order_page_list_order_name_sql();
    $since = pg_contact_since_sql('orders', null);

    // The product the Products cell names is the first line's, by
    // pg_order_line_name_sql(): the stored title, else the product's name of
    // today, else the line's code. One column for each, so a product's name is
    // looked for among the products and not again for every line.
    $active = pg_order_item_active_sql('line');
    $first = 'NOT EXISTS (SELECT 1 FROM order_items AS earlier WHERE earlier.order_id = line.order_id AND earlier.id < line.id' . pg_order_item_active_sql('earlier') . ')';
    $titled = pg_order_line_title_ready();
    $untitled = $titled ? " AND NULLIF(line.product_title, '') IS NULL" : '';
    $lines = array();

    if ($titled) {
        $lines[] = array(
            'expr' => "NULLIF(line.product_title, '')",
            'in' => 'orders.id IN (SELECT line.order_id FROM order_items AS line WHERE 1 = 1' . $active,
            'and' => $first,
        );
    }

    $lines[] = array(
        'expr' => "NULLIF(line_product.short_description, '')",
        // Grouped in a table of its own: joined straight into the IN, the
        // database looks the line and its product up for every order.
        'in' => 'orders.id IN (SELECT named.order_id FROM (SELECT line.order_id FROM products AS line_product INNER JOIN order_items AS line ON line.product_id = line_product.id WHERE 1 = 1' . $untitled . $active,
        'and' => $first . ' GROUP BY line.order_id) AS named',
    );
    $lines[] = array(
        'expr' => 'line.product_name',
        'in' => 'orders.id IN (SELECT line.order_id FROM order_items AS line WHERE 1 = 1' . $untitled . $active,
        'and' => "NOT EXISTS (SELECT 1 FROM products AS line_product WHERE line_product.id = line.product_id AND NULLIF(line_product.short_description, '') IS NOT NULL) AND " . $first,
    );

    return array_merge(array(
        pg_name_search_column($order_name),
        // The contact's name shows only on an order without a name of its own.
        pg_name_search_column(pg_order_page_list_name_sql('search_contact.first_name', 'search_contact.last_name'),
            '(' . $order_name . ') IS NULL' . $since . ' AND orders.contact_id IN (SELECT search_contact.id FROM contacts AS search_contact WHERE 1 = 1'),
        array(
            'expr' => 'search_member.member_id',
            'in' => (($since === '') ? '' : '(1 = 1' . $since . ') AND ') . 'orders.contact_id IN (SELECT search_member.id FROM contacts AS search_member WHERE 1 = 1',
        ),
        pg_name_search_column('search_user.user_username', 'orders.user_id IN (SELECT search_user.user_id FROM user AS search_user WHERE 1 = 1'),
        array(
            'expr' => 'sent_parcel.number',
            'in' => 'orders.id IN (SELECT sent_parcel.order_id FROM (SELECT parcel.order_id, GROUP_CONCAT(parcel.number) AS number FROM shipping_tracking_numbers AS parcel GROUP BY parcel.order_id) AS sent_parcel WHERE 1 = 1',
        ),
    ), $lines);
}

/**
 * The Total cell's amount as SQL, in minor units: an unfinished order with no
 * total yet shows its cart (pg_order_list_amount_minor()).
 */
function pg_order_page_list_amount_sql()
{
    return "IF(orders.status = 'incomplete' AND orders.total = 0, COALESCE((SELECT SUM(cart_line.price * CAST(cart_line.quantity AS signed)) FROM order_items AS cart_line WHERE cart_line.order_id = orders.id"
        . pg_order_item_active_sql('cart_line') . '), 0), orders.total)';
}

function pg_order_page_list_columns($profit_on, array $quick_edit)
{
    $columns = pg_commerce_list_specs(pg_order_list_columns(AFFILIATE_PROGRAM == true, MEMBER_ID_LABEL, $profit_on), pg_order_page_list_sort_columns(), $quick_edit);
    $sorts = array(
        'order_number' => 'orders.order_number',
        'order_date' => 'orders.order_date',
        'customer' => pg_order_page_list_customer_sql(),
        // As text: an enum is ordered by its place in the list but compared
        // as a word, so the next batch would not start where this one ends.
        'status' => 'CAST(orders.status AS CHAR)',
        'total' => pg_order_page_list_amount_sql(),
        'first_name' => 'orders.billing_first_name',
        'last_name' => 'orders.billing_last_name',
        'type' => 'orders.type',
        'user' => 'user.user_username',
        'tracking_code' => 'orders.tracking_code',
        'member_id' => 'contacts.member_id',
        'affiliate_code' => 'orders.affiliate_code',
    );

    foreach ($sorts as $code => $sql) {
        if (isset($columns[$code])) {
            $columns[$code]['sort'] = $sql;
        }
    }

    return $columns;
}

/**
 * A searched word as the amount FORMAT() writes: the currency sign off, the
 * panel's separators turned into the English ones. '' for a word that is no
 * amount, which leaves the column out of the search.
 */
function pg_order_page_list_amount_term($term, array $separators, $symbol)
{
    $term = trim(str_replace($symbol === '' ? array() : array($symbol), '', (string) $term));
    // The space a language keeps between the sign and the figure.
    $term = (string) preg_replace('/^\x{00A0}+|\x{00A0}+$/u', '', $term);

    if ($separators['thousands'] !== '') {
        $term = str_replace($separators['thousands'], "\t", $term);
    }

    $term = str_replace("\t", ',', str_replace($separators['decimal'], '.', $term));

    return preg_match('/^-?[0-9][0-9.,]*$/', $term) ? $term : '';
}

/**
 * The word of an order's payment pill, as pg_order_view_states() picks it.
 *
 * @param bool   $paid_known orders.paid_at exists
 * @param string $on_account orders.erp_on_account, '0' without the column
 * @param string $refund     pg_order_refund_state_sql()
 * @param string $short      the condition of a part the gift cards left unpaid
 * @param string $awaiting   the condition that the payment is awaited
 * @param string $cod        pg_order_is_cod_sql(), '' while no order is one
 * @param string $part       pg_order_part_payment_unmarked_sql(), '' where
 *                           no receipt is known
 * @param string $received   pg_counter_sale_received_sql(), '' while the
 *                           payment of counter sales is not recorded. Asked
 *                           first: a counter sale's pill stands over any other
 * @param string $cards      pg_order_gift_card_came_sql(): an order of
 *                           total 0 they gave anything of was paid by them
 * @param string $cancelled_received pg_counter_sale_cancel_received_sql(), ''
 *                           while the payment of counter sales is not recorded
 * @param string $exchange   the condition of an exchange order, whose unpaid
 *                           part is its difference; '' where none is known
 * @param string $returned   pg_order_erp_returned_amount_sql(), what a counter
 *                           sale that took money is not asked for; '' where
 *                           no return invoice is known
 * @return string a CASE; '' for no pill
 */
function pg_order_page_list_payment_word_sql($paid_known, $on_account, $refund, $short, $awaiting, $cod = '', $part = '', $received = '', $cards = '0', $cancelled_received = '', $exchange = '', $returned = '')
{
    $unknown = $paid_known ? pg_transfer_payment_unknown_sql() : '';
    // As pg_order_view_counter_payment(): a sale that took nothing is asked
    // for its whole total.
    $credited = (($received !== '') && ($returned !== ''))
        ? ' AND ((' . $received . ' <= 0' . ($paid_known ? ' AND orders.paid_at = 0' : '') . ') OR ' . $received . ' + ' . $returned . ' < orders.total)' : '';

    return 'CASE'
        . (($received !== '') ? " WHEN orders.type = 'local' AND orders.status NOT IN ('incomplete', 'cancelled') AND orders.total > 0 AND " . $received . " < orders.total" . $credited . " THEN CASE" . ($paid_known ? " WHEN orders.paid_at > 0 THEN 'to_record'" : '') . " WHEN " . $received . " > 0 THEN 'part' ELSE 'unpaid' END" : '')
        . ' WHEN ' . $short . (($exchange !== '') ? " THEN CASE WHEN " . $exchange . " THEN 'difference' ELSE 'short' END" : " THEN 'short'")
        . (($part !== '') ? ' WHEN ' . $on_account . ' = 0 AND ' . $part . " THEN CASE WHEN orders.status = 'cancelled' THEN '' ELSE 'part' END" : '')
        . " WHEN orders.status = 'incomplete' OR (orders.total <= 0 AND " . $cards . " <= 0) THEN ''"
        . " WHEN orders.total <= 0 THEN CASE " . $refund . " WHEN 'refunded' THEN 'refunded' WHEN 'partly' THEN 'partly' ELSE 'paid' END"
        . ' WHEN ' . $awaiting . ' THEN CASE WHEN ' . $on_account . " <> 0 THEN 'account_waits' WHEN " . pg_order_card_uncharged_sql() . " THEN 'card' WHEN orders.payment_method = 'Credit/Debit Card' THEN 'stripe'"
        . pg_order_page_list_deposit_word_sql()
        . (($cod !== '') ? ' WHEN ' . $cod . " THEN 'cod'" : '')
        . " WHEN orders.payment_method = 'Offline Payment' THEN 'offline' ELSE 'paypal' END"
        . ' WHEN ' . $refund . " = 'refunded' THEN 'refunded' WHEN " . $refund . " = 'partly' THEN 'partly' WHEN " . $on_account . " <> 0 THEN 'account'"
        . (($unknown !== '') ? ' WHEN ' . $unknown . " THEN ''" : '')
        . (($paid_known && ($cancelled_received !== '')) ? " WHEN orders.type = 'local' AND orders.status = 'cancelled' AND orders.paid_at = 0 THEN CASE WHEN " . $cancelled_received . " >= orders.total THEN 'paid' WHEN " . $cancelled_received . " > 0 THEN '' ELSE 'not_received' END" : '')
        . ($paid_known ? " WHEN orders.status = 'cancelled' AND orders.paid_at = 0 AND ((orders.payment_method = 'Offline Payment') OR " . pg_order_payment_may_pend_sql('orders') . ' OR ' . pg_order_card_uncharged_sql() . ") THEN 'not_received'" : '')
        . " ELSE 'paid' END";
}

/**
 * The payment word of a booking's unpaid deposit, one WHEN of
 * pg_order_page_list_payment_word_sql(); '' where no booking takes one.
 *
 * @param bool|null $ready pg_booking_deposit_ready(), read when null
 * @return string
 */
function pg_order_page_list_deposit_word_sql($ready = null)
{
    $deposit = pg_order_booking_deposit_sql($ready);

    return ($deposit !== '') ? " WHEN orders.payment_method = 'Offline Payment' AND " . $deposit . " THEN 'arrival'" : '';
}

/**
 * What the Payment and Shipping cells say, as SQL: the pills of
 * pg_order_view_states() by a word each, and the words' labels.
 */
function pg_order_page_list_pill_search(array $filter)
{
    $short_ready = pg_order_gift_card_short_ready();
    $on_account = pg_schema_has('orders', 'erp_on_account') ? 'orders.erp_on_account' : '0';
    $short = $short_ready ? pg_order_gift_card_short_waits_sql('orders') : '(1 = 0)';
    $quick = function ($name) use ($filter) {
        return pg_order_list_quick_sql($name, $filter['today'], $filter['paid_known'], $filter['status_ready'], false, null, null, $filter['refunds_known'] ?? null);
    };

    $payment = pg_order_page_list_payment_word_sql($filter['paid_known'], $on_account, pg_order_refund_state_sql(), $short, $quick('awaiting_payment'),
        pg_cod_event_on() ? pg_order_is_cod_sql(true, pg_schema_has('orders', 'erp_on_account')) : '',
        ($filter['paid_known'] && pg_order_erp_received_ready()) ? pg_order_part_payment_unmarked_sql(pg_schema_has('erp_invoices', 'parent_invoice_id'), pg_order_cancel_received_ready()) : '',
        pg_counter_sale_payment_recorded() ? pg_counter_sale_received_sql(pg_order_cancel_received_ready()) : '', pg_order_gift_card_came_sql('orders.id', pg_schema_has('order_refunds', 'refund_type')),
        pg_counter_sale_payment_recorded() ? pg_counter_sale_cancel_received_sql(pg_order_cancel_received_ready()) : '',
        pg_schema_has('orders', 'follows_kind') ? "orders.follows_kind = 'exchange'" : '',
        (pg_counter_sale_payment_recorded() && pg_schema_has('erp_invoices', 'parent_invoice_id')) ? pg_order_erp_returned_amount_sql() : '');

    // An address counts as begun with a parcel that left the shop or a counted
    // line partly sent.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
    $lines = 'EXISTS (SELECT 1 FROM order_items AS sent'
        . " LEFT JOIN shipping_tracking_numbers AS parcel ON parcel.order_id = sent.order_id AND parcel.ship_to_id = sent.ship_to_id AND " . pg_shipment_left_shop_sql('parcel', (bool) $filter['status_ready'])
        . ' WHERE sent.order_id = orders.id AND sent.ship_to_id > 0';
    $shipping = 'CASE WHEN ' . $quick('returned') . " THEN 'returned' WHEN " . $quick('delivered') . " THEN 'delivered' WHEN " . $quick('shipped') . " THEN 'shipped'"
        . ' WHEN ' . $lines . ' AND (parcel.id IS NOT NULL'
        . " OR (sent.shipped_quantity > 0))) THEN 'partial'"
        . " WHEN orders.status <> 'cancelled' AND " . $lines . ") THEN 'none' ELSE '' END";

    $labels = array(
        array('expr' => $payment, 'labels' => array(
            'short' => lang(array('string' => 'Awaiting {var:1} (gift cards)', 'vars' => array(''))),
            'difference' => lang(array('string' => 'Awaiting {var:1} (exchange difference)', 'vars' => array(''))),
            'part' => lang('Partially paid'),
            'account_waits' => lang('On account'),
            'card' => pg_order_card_uncharged_label(),
            'stripe' => lang('Payment pending on Stripe'),
            'paypal' => lang('Payment pending on PayPal'),
            'arrival' => lang('Payment on arrival'),
            'cod' => lang('Payment on delivery'),
            'offline' => lang('Awaiting bank transfer'),
            'refunded' => lang('Refunded'),
            'partly' => lang('Partially refunded'),
            'account' => lang('Put on account'),
            'not_received' => lang('No payment received'),
            'paid' => lang('Paid'),
            'unpaid' => lang('Unpaid'),
            'to_record' => lang('Payment to record'),
        )),
        array('expr' => $shipping, 'labels' => array(
            'returned' => lang('Returned to sender'),
            'delivered' => lang('Delivered'),
            'shipped' => lang('Shipped'),
            'partial' => lang('Partially shipped'),
            'none' => lang('Not shipped'),
        )),
    );

    if ($filter['paid_known']) {
        // The amber pill beside the status.
        $labels[] = array('expr' => 'IF(' . $quick('awaiting_payment') . ' OR ' . $short . ', 1, 0)', 'labels' => array('1' => lang('Awaiting Payment')));
    }

    $labels[] = array('expr' => 'IF(' . $quick('proof') . ', 1, 0)', 'labels' => array('1' => lang('Waiting for proof approval')));
    $labels[] = array('expr' => 'IF(' . $quick('no_certificate') . ', 1, 0)', 'labels' => array('1' => lang('No certificate on file')));

    return $labels;
}

/** The Order Date cell's date as SQL, in the site's order ("5 Mar 2024"). */
function pg_order_page_list_date_sql($start, $stop)
{
    $months = array();

    foreach (pg_short_month_names() as $month) {
        $months[] = "'" . escape($month) . "'";
    }

    $part = function ($format) use ($start, $stop) {
        return pg_site_time_sql('orders.order_date', $format, $start, $stop);
    };
    $month = 'ELT(' . $part('%c') . ', ' . implode(', ', $months) . ')';
    $tokens = array('j' => $part('%e'), 'M' => $month, 'Y' => $part('%Y'));
    $parts = array();

    foreach (str_split(pg_date_pattern('plain', DATE_FORMAT)) as $character) {
        $parts[] = $tokens[$character] ?? "'" . escape($character) . "'";
    }

    return 'CONCAT(' . implode(', ', $parts) . ')';
}

/**
 * Whether the Order Date cell may hold a search word: false when the word has
 * more letters or more digits in a row than any date, whose day, month and
 * year stand apart. LIKE compares letter by letter, so no spelling of a longer
 * run matches; ss is counted as one, since the search also tries it as ß.
 * Pure.
 *
 * @param string   $term
 * @param string[] $months the short month names
 * @return bool true when in doubt
 */
function pg_order_page_list_date_can_hold($term, array $months)
{
    $longest = max(4, max(array_map(function ($month) {
        return mb_strlen((string) $month, 'UTF-8');
    }, $months)));
    $term = str_ireplace('ss', 's', (string) $term);

    return preg_match('/[a-z]{' . ($longest + 1) . '}|[0-9]{' . ($longest + 1) . '}/i', $term) !== 1;
}

/** What the search reads: the cells as they are shown, hidden columns too. */
function pg_order_page_list_search(array $filter)
{
    $separators = pg_number_separators();
    $symbol = defined('BASE_CURRENCY_SYMBOL') ? html_entity_decode((string) BASE_CURRENCY_SYMBOL, ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
    $amount = 'FORMAT(' . pg_order_page_list_amount_sql() . ' / 100, 2)';
    // The cells that stand in other tables: over a short period looked up for
    // each of its few orders, over a long one found in their tables first.
    // Asked with the first word, as most openings of the list search nothing.
    $long = null;
    $if_long = function ($answer) use (&$long, $filter) {
        return function () use (&$long, $filter, $answer) {
            if ($long === null) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_list_figures.php');
                $long = pg_order_list_from_lines($filter);
            }

            return $long === $answer;
        };
    };
    $columns = array(
        'orders.order_number',
        pg_name_search_column('orders.billing_first_name'),
        pg_name_search_column('orders.billing_last_name'),
        'orders.tracking_code',
        // Working the date out is the dearest part of the order's own cells.
        array(
            'expr' => pg_order_page_list_date_sql($filter['start'], $filter['stop']),
            'can' => function ($term) {
                return pg_order_page_list_date_can_hold($term, pg_short_month_names());
            },
        ),
        array(
            'expr' => ($separators['thousands'] === '') ? 'REPLACE(' . $amount . ", ',', '')" : $amount,
            'term' => function ($term) use ($separators, $symbol) {
                return pg_order_page_list_amount_term($term, $separators, $symbol);
            },
        ),
    );

    foreach (pg_order_page_list_search_looked_up() as $column) {
        $columns[] = (is_array($column) ? $column : array('expr' => $column)) + array('can' => $if_long(false));
    }

    foreach (pg_order_page_list_search_tables() as $column) {
        $columns[] = $column + array('can' => $if_long(true));
    }

    if (AFFILIATE_PROGRAM == true) {
        $columns[] = 'orders.affiliate_code';
    }

    $statuses = array();

    foreach (array('incomplete', 'complete', 'exported', 'cancelled') as $status) {
        $statuses[$status] = pg_order_status_pill($status)[0];
    }

    $unsure = defined('ERP_EDOC_PARASUT_UNSURE') ? ERP_EDOC_PARASUT_UNSURE : '?';
    $labels = array_merge(array(
        array('expr' => 'orders.status', 'labels' => $statuses),
        array('expr' => "IF(orders.type IN ('local', 'marketplace'), orders.type, 'online')", 'labels' => array('local' => lang('Local'), 'marketplace' => lang('Marketplace'), 'online' => lang('Online'))),
        array('expr' => "IF((orders.card_number <> '' AND LEFT(orders.card_number, 1) <> '*') OR (orders.card_verification_number <> '' AND LEFT(orders.card_verification_number, 1) <> '*'), 1, 0)", 'labels' => array('1' => lang('Yes'))),
        // The mark of an invoice Paraşüt never answered, in hex: a ? in the
        // SQL would be taken for a placeholder (parasut_order_invoice_unsure()).
        array('expr' => 'IF(LEFT(TRIM(orders.parasut_invoice_id), ' . strlen($unsure) . ') = 0x' . bin2hex($unsure) . ', 1, 0)', 'labels' => array('1' => lang('Check Paraşüt'))),
    ), pg_order_page_list_pill_search($filter));

    return array('columns' => $columns, 'labels' => $labels);
}

/** How many tracking numbers each order has: one query for the rows read. */
function pg_order_page_list_parcel_counts(array $ids)
{
    $ids = pg_order_list_ids($ids);

    return $ids ? array_map('intval', array_column((array) db_items(
        'SELECT order_id, COUNT(*) AS parcels FROM shipping_tracking_numbers WHERE order_id IN (' . implode(', ', $ids) . ') GROUP BY order_id'), 'parcels', 'order_id')) : array();
}

/** The rows of a batch, each query once for all of them. */
function pg_order_page_list_rows(array $records, array $filter, array $quick_edit, $one_currency)
{
    $ids = array_column($records, 'id');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');
    if ($filter['profit_on']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit_view.php');
    }

    $context = array(
        'proofs' => pg_order_proofs_waiting($ids),
        'bookings_gone' => pg_booking_cancel_order_marks($ids),
        'cart_totals' => pg_order_list_cart_totals($records),
        'states' => pg_order_list_row_states($records, $filter['paid_known'], $filter['today']),
        'profits' => $filter['profit_on'] ? erp_order_profit_for_orders($ids) : array(),
        'parcels' => (ECOMMERCE_SHIPPING == true) ? pg_order_page_list_parcel_counts($ids) : array(),
        'profit_on' => $filter['profit_on'],
        'paid_known' => $filter['paid_known'],
        'quick_edit' => $quick_edit,
        // Written out: a later batch's address is api.php.
        'back' => PATH . SOFTWARE_DIRECTORY . '/view_orders.php',
        'one_currency' => $records ? (bool) call_user_func($one_currency) : true,
    );
    $rows = array();

    foreach ($records as $record) {
        $rows[] = pg_order_page_list_row($record, $context);
    }

    return $rows;
}

/** One order's row. */
function pg_order_page_list_row(array $row, array $context)
{
    $id = (int) $row['id'];
    $status = (string) $row['status'];
    $order_number = (string) $row['order_number'];
    $url = 'view_order.php?id=' . $id . '&send_to=' . urlencode($context['back']);
    $cart_total = $context['cart_totals'][$id] ?? null;
    $amount = pg_order_list_amount_minor($status, $row['total'], $cart_total);
    $state = $context['states'][$id] ?? array();
    $quick_edit = $context['quick_edit'];

    // An order that came from a marketplace is named so: the marketplace has
    // its own dispatch clock and its own customer.
    $types = array('local' => lang('Local'), 'marketplace' => lang('Marketplace'));

    // Card data still readable: a number or a code not starred out.
    $card_data = '';

    foreach (array('card_number', 'card_verification_number') as $name) {
        if (((string) $row[$name] !== '') && (mb_substr((string) $row[$name], 0, 1) !== '*')) {
            $card_data = '<span class="material-icons" aria-hidden="true">task_alt</span><span class="visually-hidden">' . h(lang('Yes')) . '</span>';
        }
    }

    $tracking = '';

    if (!empty($context['parcels'][$id]) && ($status !== 'incomplete')) {
        $tracking = '
            <a class="pg-icon-button pg-icon-button-sm position-relative" href="' . h($url . '#trackin_number_from_view_orders') . '" title="' . h(lang('Shipment Tracking')) . '">
                <i class="bi bi-truck" aria-hidden="true"></i>
                <span class="visually-hidden">' . h(lang('Shipment Tracking')) . '</span>
                <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill badge-subtle theme-success">' . (int) $context['parcels'][$id] . '</span>
            </a>';
    }

    // "Cancel Order" in the row's menu posts to cancel_order.php, not to the
    // bulk actions. It MUST NOT be a <form>: the row stands inside the page's
    // form, and the parser drops a nested form's start tag, so the button
    // would submit the bulk form. A plain button carries the order's id and
    // the screen's script posts one shared form outside the page's.
    $cancel = '';

    if (!in_array($status, array('cancelled', 'canceled', 'incomplete'), true)) {
        $cancel = '<li><button type="button" class="menu-item fg-emphasis-danger pg-admin-cancel-btn no-submit" data-order-id="' . $id . '" data-order-number="' . h($order_number) . '"><i class="bi bi-x-octagon me-3" aria-hidden="true"></i>' . h(lang('Cancel Order')) . '</button></li>';
    }

    $output_customer = pg_order_list_customer_text($row['billing_first_name'], $row['billing_last_name'], $row['billing_company'], $row['contact_first_name'], $row['contact_last_name'], $row['billing_country'] ?? '');

    // An unfinished order has no number yet: its link is named by the
    // customer, else by the id.
    $output_row_name = (trim($order_number) !== '') ? $order_number : (($output_customer !== '') ? $output_customer : '#' . $id);

    $cells = array(
        'order_number' => pg_list_cell(pg_commerce_list_open_link($url, h($output_row_name))),
        'customer' => pg_list_cell(pg_order_list_customer_html($output_customer)),
        'payment' => pg_list_cell(pg_order_list_pill_html($state['payment'] ?? null), 'align-middle text-nowrap'),
        'shipping' => pg_list_cell(pg_order_list_pill_html($state['shipping'] ?? null), 'align-middle text-nowrap'),
        'items' => pg_list_cell(pg_order_list_items_html($state['items'] ?? null)),
        'first_name' => pg_list_cell(h($row['billing_first_name'])),
        'last_name' => pg_list_cell(h($row['billing_last_name'])),
        // Only a complete or exported order's status changes on the list.
        'status' => pg_list_cell(pg_order_list_status_html($row + array('proof_waits' => isset($context['proofs'][$id]), 'booking_gone' => isset($context['bookings_gone'][$id])), $context['paid_known']), 'align-middle',
            isset($quick_edit['status']['options'][$status]) ? pg_list_edit_cell_attributes($quick_edit, 'status', $id, $status) : array()),
        'type' => pg_list_cell(h($types[(string) $row['type']] ?? lang('Online'))),
        'total' => pg_list_cell(pg_order_list_amount_html($status, $row['total'], $cart_total, $row)),
        'user' => pg_list_cell(h($row['username'])),
        'tracking_code' => pg_list_cell(h($row['tracking_code'])),
        'member_id' => pg_list_cell(h($row['member_id'])),
        'affiliate_code' => pg_list_cell(h($row['affiliate_code'])),
        'card_data' => pg_list_cell($card_data),
        'order_date' => pg_list_cell_export(pg_list_cell(get_relative_time(array('timestamp' => $row['order_date']))), 'datetime', (int) $row['order_date'] ?: null),
        'actions' => pg_list_cell($tracking . ' ' . pg_list_row_ask_menu($cancel), 'align-middle text-nowrap'),
    );

    if ($context['one_currency']) {
        $cells['total'] = pg_list_cell_export($cells['total'], 'money', $amount);
    }

    if ($context['profit_on']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit_view.php');

        // The profit is counted in the base currency whatever the order's.
        $cells['profit'] = pg_list_cell(erp_order_profit_list_cell($context['profits'][$id] ?? null));

        if (isset($context['profits'][$id])) {
            $cells['profit'] = pg_list_cell_export($cells['profit'], 'money', (int) $context['profits'][$id]['net']);
        }
    }

    return array('id' => $id, 'cells' => $cells, 'ref' => pg_list_table_ref('order', $id, $output_row_name, 'bi-bag-check'));
}

/** The columns the rows are drawn from. */
function pg_order_page_list_select($paid_known)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_exemption_order.php');

    return 'orders.id, orders.billing_first_name, orders.billing_last_name, orders.billing_company, orders.billing_country, contacts.first_name AS contact_first_name, contacts.last_name AS contact_last_name,'
        . ' orders.status, orders.payment_method, orders.transaction_id, ' . (pg_order_charged_ready() ? 'orders.charged_currency, orders.charged_rate, ' : '')
        . ($paid_known ? 'orders.paid_at, ' : '0 AS paid_at, ')
        . pg_order_gift_card_short_select_sql('orders', pg_order_gift_card_short_ready()) . ', '
        . (pg_schema_has('orders', 'refunded_amount') ? 'orders.refunded_amount, ' : '0 AS refunded_amount, ')
        . (pg_schema_has('orders', 'refund_status') ? 'orders.refund_status, ' : '') . pg_order_refund_cards_select_sql() . ', '
        . (pg_schema_has('orders', 'erp_on_account') ? 'orders.erp_on_account, ' : '0 AS erp_on_account, ')
        . (pg_cod_event_on() ? pg_order_hands_over_sql() . ' AS hands_over, ' : '')
        . ((pg_order_booking_deposit_sql() !== '') ? pg_order_booking_deposit_sql() . ' AS booking_deposit, ' : '0 AS booking_deposit, ')
        . 'orders.parasut_exported, orders.parasut_invoice_id, orders.order_number, user.user_username AS username, orders.tracking_code, contacts.member_id, orders.affiliate_code,'
        . ' orders.card_number, orders.card_verification_number, orders.total, orders.order_date, orders.type' . pg_order_no_certificate_column();
}

/**
 * The query that gives 1 while an order of the list was charged in another
 * currency than the base one. The currency is asked before the list's own
 * condition: a shipping filter reads every line of an order, and an order of
 * the base currency has no need of it. Pure.
 *
 * @param string $from  the list's tables
 * @param string $where the list's condition
 * @param string $base  base currency code
 * @return string
 */
function pg_order_page_list_other_currency_sql($from, $where, $base)
{
    return 'SELECT 1 FROM ' . $from . " WHERE (UPPER(TRIM(orders.charged_currency)) NOT IN ('', '" . escape($base) . "')) AND (" . $where . ') LIMIT 1';
}

/**
 * The list's source, null for a user who may not read it. $params are the
 * screen's filters (pg_order_page_list_state()).
 */
function pg_order_page_list_source($user, $params)
{
    if (!pg_order_page_list_allowed($user)) {
        return null;
    }

    $state = pg_order_page_list_state($params);
    $filter = pg_order_page_list_filter($state, $user);
    $quick_edit = pg_order_quick_edit_columns();
    $from = pg_order_page_list_from($filter['joins']);
    $where = preg_replace('/^WHERE /', '', $filter['where']) . ' ' . $filter['status'] . ' ' . $filter['type'];

    // The amounts are written to an Excel export as numbers only while every
    // order of the list is in the base currency; asked once for all batches.
    $answer = null;
    $one_currency = function () use (&$answer, $from, $where) {
        if ($answer === null) {
            $base = pg_order_currency_code(defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '');
            $answer = !pg_order_charged_ready()
                || !db_value(pg_order_page_list_other_currency_sql($from, $where, $base));
        }

        return $answer;
    };

    // The filters hold the typed words as literals. A ? in one is no
    // placeholder: the literal is closed around it and the ? bound as a word
    // of its own, and MySQL joins literals that stand side by side.
    $marks = substr_count($where, '?');

    return pg_list_table_source(array(
        'list' => 'view_orders',
        'records' => 'order',
        'columns' => pg_order_page_list_columns($filter['profit_on'], $quick_edit),
        'from' => $from,
        'where' => str_replace('?', "' ? '", $where),
        'params' => $marks ? array_fill(0, $marks, '?') : array(),
        'id' => 'orders.id',
        // The kind says whose rest an unpaid part is (pg_order_short_reason()).
        'select' => pg_order_page_list_select($filter['paid_known']) . (pg_schema_has('orders', 'follows_kind') ? ', orders.follows_kind' : ''),
        // Only these two joins repeat an order.
        'group' => ($filter['joins']['order_items'] !== '') || ($filter['joins']['ship_tos'] !== ''),
        'search' => pg_order_page_list_search($filter),
        'levels' => pg_list_state('view_orders', pg_order_page_list_sort_columns(), pg_order_page_list_sort_default())['sorts'],
        'created' => 'orders.order_date',
        'rows' => function ($records) use ($filter, $quick_edit, $one_currency) {
            return pg_order_page_list_rows($records, $filter, $quick_edit, $one_currency);
        },
        'params_out' => $state,
        'edit' => array('url' => 'view_orders.php', 'columns' => $quick_edit),
    ));
}

/**
 * The orders a bulk action works on, from the list's selection: the rows
 * picked one by one, or the whole list by its condition, read again with the
 * user's rights. null when they are more than $limit, false on a failed query.
 */
function pg_order_page_list_selected_ids($user, $selection, $limit = 10000)
{
    $selection = pg_list_table_selection_parse(is_string($selection) ? json_decode($selection, true) : null, time());

    if (($selection === null) || !pg_order_page_list_allowed($user)) {
        return array();
    }

    if ($selection['mode'] !== 'condition') {
        return (count($selection['ids']) > $limit) ? null : array_map('intval', $selection['ids']);
    }

    $selected = pg_list_table_selected_ids(pg_order_page_list_source($user, $selection['params']), $selection, $limit);

    if ($selected === false) {
        return false;
    }

    return $selected['more'] ? null : $selected['ids'];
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
