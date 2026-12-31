<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The exports of the Orders list (view_orders.php): the single file, its
 * Excel form and the archive of multiple files.
 *
 * The orders are read and written a portion at a time, with their
 * recipients, lines, tracking numbers and form answers, so neither the
 * memory nor the number of queries grows with every order of the shop. What
 * the first rows need of all orders (the names of the custom fields, whether
 * there is a recipient, the currency column) is looked up before them. All
 * reads see the shop as it was when the export began.
 *
 * Nothing is sent before the last row was read (export_hold.php), and no
 * order is marked as exported before the file left whole.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_number.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_pieces.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_rich_answer.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/export_hold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/zip_stream.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_exemption_order.php');

/**
 * Ends the request with an export of the filtered orders.
 *
 * @param string $kind   'single' (also for Excel) or 'multiple'
 * @param array  $filter pg_order_page_list_filter()
 * @param array  $user   the signed-in user: role, view_card_data
 * @return void
 */
function pg_order_export($kind, array $filter, array $user)
{
    // Long reads would keep the person's other pages waiting for the session.
    session_write_close();

    $limit = (int) @ini_get('max_execution_time');

    if (pg_time_limit(0)) {
        $limit = 0;
    }

    $GLOBALS['pg_order_export_until'] = (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true)) + pg_order_export_seconds($limit);

    if ($kind === 'single') {
        pg_list_excel_capture(pg_order_export_excel_types(), lang('Orders'), true);
    }

    pg_export_hold_start();
    db('START TRANSACTION WITH CONSISTENT SNAPSHOT');

    $marks = ($kind === 'single')
        ? pg_order_export_single(pg_order_export_ids($filter, 'orders.order_number'), $filter, $user)
        : pg_order_export_multiple(pg_order_export_ids($filter, 'orders.id'), $filter, $user);

    db('COMMIT');
    pg_export_hold_ready();

    // A closed browser window must not end the request before it is known
    // whether the file arrived.
    pg_ignore_user_abort(true);

    if (pg_list_excel_capturing()) {
        // The workbook leaves at the end of the request
        // (pg_list_excel_finish(), registered earlier); one that could not
        // be made ends the request there.
        register_shutdown_function(function () use ($marks) {
            flush();
            pg_order_export_received($marks);
        });
    }

    $excel = pg_list_excel_capturing();
    pg_export_hold_send(($kind === 'single') ? pg_csv_download_headers('orders.csv') : array(
        'Content-type: application/octet-stream',
        'Content-disposition: attachment; filename=orders.zip',
    ));

    if (!$excel) {
        pg_order_export_received($marks);
    }
}

/**
 * After the file went out: marks its orders as exported, unless the browser
 * left before the end. Those orders stay as they were and are in the next
 * export.
 *
 * @param array $marks pg_order_export_mark()
 * @return void
 */
function pg_order_export_received(array $marks)
{
    if (connection_aborted()) {
        return;
    }

    pg_order_export_done(pg_order_export_marked($marks));
}

/**
 * How long the reading may take. A web server commonly gives up on a page
 * that has sent nothing for 60 seconds, and the visitor gets an empty page
 * or the server's own; the export answers before that. Pure.
 *
 * @param int $limit PHP's time limit, 0 when there is none or it was lifted
 * @return float seconds since the request began
 */
function pg_order_export_seconds($limit)
{
    return ($limit > 0) ? min(50.0, $limit * 0.8) : 50.0;
}

/**
 * How many orders to offer for one export after the time ran out: those that
 * were done, rounded down to a number that is easy to say. Pure.
 *
 * @param int $done orders
 * @return int
 */
function pg_order_export_offer($done)
{
    foreach (array(1000, 100, 10) as $step) {
        if ($done >= $step) {
            return $done - ($done % $step);
        }
    }

    return max(1, $done);
}

/**
 * Between two portions: ends the export with a page that says how many
 * orders one takes on this server, when its time has run out.
 *
 * @param int $done orders the file could have held by now
 * @return void
 */
function pg_order_export_check_time($done)
{
    if (microtime(true) < $GLOBALS['pg_order_export_until']) {
        return;
    }

    pg_export_hold_died();
    output_error(lang(array(
        'string' => 'The export takes too long on this server, which can export about {var:1} orders at a time. Please choose a shorter period.',
        'vars' => array(pg_format_number(pg_order_export_offer($done), 0)),
    )) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 422);
}

/**
 * How many orders are read at a time, and how many order lines at most.
 *
 * @return array orders, lines
 */
function pg_order_export_limits()
{
    return array('orders' => 500, 'lines' => 5000);
}

/**
 * Orders cut into portions: each holds at most so many orders and so many
 * lines, and at least one order. Pure.
 *
 * @param array $ids    order ids in the order of the file
 * @param array $lines  order id => its number of lines
 * @param array $limits pg_order_export_limits()
 * @return array list of lists of ids
 */
function pg_order_export_portions(array $ids, array $lines, array $limits)
{
    $portions = array();
    $portion = array();
    $held = 0;

    foreach ($ids as $id) {
        $count = $lines[$id] ?? 0;

        if ($portion && ((count($portion) >= $limits['orders']) || ($held + $count > $limits['lines']))) {
            $portions[] = $portion;
            $portion = array();
            $held = 0;
        }

        $portion[] = $id;
        $held += $count;
    }

    if ($portion) {
        $portions[] = $portion;
    }

    return $portions;
}

/**
 * A query of the filtered orders, or of one of their tables. The joins of
 * the advanced filters can repeat a row, so with one in place each row is
 * taken once.
 *
 * @param array      $filter  pg_order_page_list_filter()
 * @param string     $table   orders, ship_tos, order_items or
 *                            shipping_tracking_numbers
 * @param string     $columns
 * @param string     $order   ORDER BY, its columns among $columns
 * @param array|null $ids     only these orders; null for all
 * @return string
 */
function pg_order_export_sql(array $filter, $table, $columns, $order, $ids = null)
{
    $joins = $filter['joins'];
    $distinct = (($joins['order_items'] !== '') || ($joins['ship_tos'] !== '')) ? 'DISTINCT ' : '';

    // The table read is not joined to itself: its filter keeps only the
    // recipients or lines that match, not every one of the order.
    if (isset($joins[$table])) {
        $joins[$table] = '';
    }

    return 'SELECT ' . $distinct . $columns
        . ' FROM ' . $table . (($table === 'orders') ? '' : ' LEFT JOIN orders ON ' . $table . '.order_id = orders.id')
        . ' LEFT JOIN user ON orders.user_id = user.user_id LEFT JOIN contacts ON orders.contact_id = contacts.id' . pg_contact_since_sql('orders', null) . ' '
        . implode(' ', array_filter($joins))
        . ' ' . $filter['where'] . ' ' . $filter['status'] . ' ' . $filter['type']
        . (($ids === null) ? '' : ' AND orders.id IN (' . implode(',', array_map('intval', $ids)) . ')')
        . ' ORDER BY ' . $order;
}

/**
 * The ids of the filtered orders in the order of the file.
 *
 * @param array  $filter
 * @param string $order  orders column to sort by
 * @return array list of int
 */
function pg_order_export_ids(array $filter, $order)
{
    // Orders with the same number, or none, stand in the order they came in.
    $result = mysqli_query(db::$con, pg_order_export_sql($filter, 'orders', 'orders.id, orders.order_number', $order . (($order === 'orders.id') ? '' : ', orders.id')));

    if ($result === false) {
        pg_db_failed();
    }

    $ids = array();

    while ($row = mysqli_fetch_row($result)) {
        $ids[] = (int) $row[0];
    }

    mysqli_free_result($result);

    return $ids;
}

/**
 * What the headings need to know of all orders, and the portions to read
 * them in.
 *
 * @param array $filter
 * @param array $ids
 * @return array billing and shipping (names of the custom fields), ship_tos
 *               (whether there is a recipient), currency (whether the file
 *               names each order's currency), include_tax (whether an order's
 *               prices hold their tax, so the file says which), key_code
 *               (whether an order names its key code), staff_note (whether
 *               an order has one), tax_number (whether one goes by a tax
 *               number or a tax office), certificate (whether an order
 *               was sold tax-exempt by the box), refunded
 *               (whether units were refunded before they were sent), portions
 */
function pg_order_export_look(array $filter, array $ids)
{
    $limits = pg_order_export_limits();
    $names = array('billing' => array(), 'shipping' => array());
    $lines = array();
    $ship_tos = false;
    $include_tax = false;
    $key_code = false;
    $staff_note = false;
    $tax_number = false;
    $certificate = false;
    $refunded = false;
    $currency = pg_order_page_list_export_currency_on(array(), BASE_CURRENCY_CODE, ECOMMERCE_MULTICURRENCY === true);

    foreach (array_chunk($ids, $limits['orders']) as $number => $portion) {
        // This look takes a small part of the time the rows need.
        pg_order_export_check_time(intdiv($number * $limits['orders'], 4));
        $in = ' IN (' . implode(',', $portion) . ')';

        foreach (array('billing' => "ship_to_id = '0' AND order_item_id = '0'", 'shipping' => "ship_to_id != '0'") as $form => $condition) {
            foreach (db_items("SELECT id, name FROM form_data WHERE order_id" . $in . " AND " . $condition) as $field) {
                $first = $names[$form][$field['name']] ?? 0;

                if (($first === 0) || ((int) $field['id'] < $first)) {
                    $names[$form][$field['name']] = (int) $field['id'];
                }
            }
        }

        foreach (db_items("SELECT order_id, COUNT(*) AS lines_held FROM order_items WHERE order_id" . $in . " GROUP BY order_id") as $count) {
            $lines[(int) $count['order_id']] = (int) $count['lines_held'];
        }

        if (!$ship_tos) {
            $ship_tos = (bool) db_items(pg_order_export_sql($filter, 'ship_tos', 'ship_tos.id', 'ship_tos.id', $portion) . ' LIMIT 1');
        }

        if (!$currency && pg_order_charged_ready()) {
            $currency = pg_order_page_list_export_currency_on(
                db_items("SELECT id, status, order_date, charged_currency FROM orders WHERE id" . $in), BASE_CURRENCY_CODE, false);
        }

        if (!$include_tax && pg_schema_has('orders', 'prices_include_tax')) {
            $include_tax = (bool) array_filter(array_column(db_items("SELECT id, prices_include_tax FROM orders WHERE id" . $in), 'prices_include_tax'));
        }

        if (!$certificate && pg_tax_exemptions_ready()) {
            $certificate = (bool) db_items('SELECT orders.id FROM orders WHERE orders.id' . $in . ' AND ' . pg_order_exempt_by_box_sql() . ' LIMIT 1');
        }

        if (!$key_code && pg_schema_has('orders', 'key_code')) {
            $key_code = (bool) array_filter(array_column(db_items("SELECT id, key_code FROM orders WHERE id" . $in . " AND key_code <> '' LIMIT 1"), 'key_code'), 'strlen');
        }

        if (!$staff_note && pg_schema_has('orders', 'staff_note')) {
            $staff_note = (bool) array_filter(array_column(db_items("SELECT id, staff_note FROM orders WHERE id" . $in . " AND staff_note <> '' LIMIT 1"), 'staff_note'), 'strlen');
        }

        // Any order that goes by a number or an office (pg_order_tax_joined()).
        if (!$tax_number) {
            $tax_number = (bool) array_filter(db_items("SELECT orders.id, " . pg_order_tax_columns_sql() . " FROM orders
                LEFT JOIN contacts ON orders.contact_id = contacts.id" . pg_contact_since_sql('orders', null) . " WHERE orders.id" . $in), function ($order) {
                return implode('', pg_order_tax_joined($order)) !== '';
            });
        }

        $refunded = $refunded || (bool) pg_order_export_refunded($portion);
    }

    return array(
        'billing'  => pg_order_export_names($names['billing']),
        'shipping' => pg_order_export_names($names['shipping']),
        'ship_tos' => $ship_tos,
        'currency' => $currency,
        'include_tax' => $include_tax,
        'key_code' => $key_code,
        'staff_note' => $staff_note,
        'tax_number' => $tax_number,
        'certificate' => $certificate,
        'refunded' => $refunded,
        'portions' => pg_order_export_portions($ids, $lines, $limits),
    );
}

/**
 * The units of a portion's lines that were refunded before they were sent:
 * pick waves, Pack and the packing slip leave them out, so a list of what is
 * to be made has to name them.
 *
 * @param array $ids orders
 * @return array order_items.id => units, only lines that have some
 */
function pg_order_export_refunded(array $ids)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

    $refunded = array();
    $asked = array_keys(pg_orders_units_refunded($ids));

    foreach ($asked ? pg_orders_units_to_send($asked) : array() as $lines) {
        foreach ($lines as $line_id => $units) {
            if ($units['known'] && ($units['refunded'] > 0)) {
                $refunded[$line_id] = $units['refunded'];
            }
        }
    }

    return $refunded;
}

/**
 * The names of the custom fields as headings: in the order they were first
 * answered, numbers that are equal ("1", "01") once. Pure.
 *
 * @param array $first name => the id of its first answer
 * @return array list of names
 */
function pg_order_export_names(array $first)
{
    asort($first);
    $names = array();

    foreach (array_keys($first) as $name) {
        // An array key turns "1" into a number.
        $name = (string) $name;

        if (!in_array($name, $names)) {
            $names[] = $name;
        }
    }

    return $names;
}

/**
 * The custom answers of a portion's orders, several values of one field
 * joined with a comma, a rich text answer as text.
 *
 * @param array  $ids
 * @param string $form 'billing' or 'shipping'
 * @return array billing: order id => name => text;
 *               shipping: order id => recipient id => name => text
 */
function pg_order_export_answers(array $ids, $form)
{
    $answers = array();

    foreach (db_items("SELECT form_data.order_id, form_data.ship_to_id, form_data.data, form_data.name, " . pg_form_answer_text_sql() . "
        FROM form_data
        LEFT JOIN form_fields ON form_fields.id = form_data.form_field_id
        WHERE form_data.order_id IN (" . implode(',', $ids) . ") AND "
        . (($form === 'billing') ? "form_data.ship_to_id = '0' AND form_data.order_item_id = '0'" : "form_data.ship_to_id != '0'") . " ORDER BY form_data.id") as $field) {
        if ($form === 'billing') {
            $answer = &$answers[$field['order_id']][$field['name']];
        } else {
            $answer = &$answers[$field['order_id']][$field['ship_to_id']][$field['name']];
        }

        $text = pg_form_answer_text($field);
        $answer = ((string) $answer === '') ? $text : $answer . ', ' . $text;
        unset($answer);
    }

    return $answers;
}

/**
 * The orders of a portion.
 *
 * @param array $filter
 * @param array $ids
 * @return array id => row, in the order of $ids
 */
function pg_order_export_orders(array $filter, array $ids)
{
    $columns = array('id', 'order_number', 'custom_field_1', 'custom_field_2', 'billing_salutation', 'billing_first_name', 'billing_last_name',
        'billing_email_address', 'billing_company', 'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state', 'billing_zip_code',
        'billing_country', 'billing_phone_number', 'billing_fax_number', 'payment_method', 'card_type', 'cardholder', 'card_number',
        'expiration_month', 'expiration_year', 'card_verification_number', 'referral_source_code', 'po_number', 'tax_exempt', 'opt_in',
        'subtotal', 'discount', 'tax', 'shipping', 'gift_card_discount', 'surcharge', 'installment_charges', 'total', 'commission', 'order_date',
        'transaction_id', 'authorization_code', 'special_offer_code', 'status', 'reference_code', 'tracking_code', 'utm_source', 'utm_medium',
        'utm_campaign', 'utm_term', 'utm_content', 'affiliate_code', 'http_referer', 'notes');

    if (pg_order_charged_ready()) {
        $columns[] = 'charged_currency';
    }

    if (pg_schema_has('orders', 'prices_include_tax')) {
        $columns[] = 'prices_include_tax';
    }

    if (pg_schema_has('orders', 'key_code')) {
        $columns[] = 'key_code';
    }

    if (pg_schema_has('orders', 'staff_note')) {
        $columns[] = 'staff_note';
    }

    // Whether the payment arrived (pg_order_payment_not_arrived()).
    foreach (array('type', 'paid_at') as $column) {
        if (pg_schema_has('orders', $column)) {
            $columns[] = $column;
        }
    }

    // The tax number the order goes by: the contact's columns follow one of
    // the order's own.
    $columns[] = 'contact_id, ' . pg_order_tax_columns_sql();

    $orders = array_fill_keys($ids, null);

    foreach (db_items(pg_order_export_sql($filter, 'orders',
        'orders.' . implode(', orders.', $columns) . pg_order_no_certificate_column() . pg_payment_provider_select() . ', INET_NTOA(orders.ip_address) AS ip_address, contacts.member_id', 'orders.id', $ids)) as $order) {
        $orders[$order['id']] = $order;
    }

    return array_filter($orders);
}

/**
 * The recipients of a portion's orders that the filter leaves, by id.
 *
 * @param array $filter
 * @param array $ids
 * @return array rows
 */
function pg_order_export_ship_tos(array $filter, array $ids)
{
    return db_items(pg_order_export_sql($filter, 'ship_tos',
        'ship_tos.id, ship_tos.order_id, ship_tos.ship_to_name, ship_tos.salutation, ship_tos.first_name, ship_tos.last_name, ship_tos.company,
        ship_tos.address_1, ship_tos.address_2, ship_tos.city, ship_tos.state, ship_tos.zip_code, ship_tos.country, ship_tos.address_type,
        ship_tos.address_verified, ship_tos.arrival_date_code, ship_tos.arrival_date, ship_tos.ship_date, ship_tos.delivery_date,
        ship_tos.shipping_method_code, ship_tos.shipping_cost', 'ship_tos.id', $ids));
}

/**
 * The lines of a portion's orders that the filter leaves, by id, each with
 * its product's texts and its charged tax (line_tax, minor units).
 *
 * @param array $filter
 * @param array $ids
 * @return array rows
 */
function pg_order_export_lines(array $filter, array $ids)
{
    $lines = db_items(pg_order_export_sql($filter, 'order_items',
        'order_items.id, order_items.order_id, order_items.ship_to_id, order_items.product_id, order_items.product_name, order_items.quantity,
        order_items.price, order_items.recurring_payment_period, order_items.recurring_number_of_payments, order_items.recurring_start_date,
        order_items.show_shipped_quantity, order_items.shipped_quantity'
        . (pg_order_line_title_ready() ? ', order_items.product_title' : ''), 'order_items.id', $ids));

    if (!$lines) {
        return array();
    }

    // A product's notes can be long and stand on many lines: read once.
    $products = db_items("SELECT id, short_description, custom_field_1, custom_field_2, custom_field_3, custom_field_4, notes FROM products
        WHERE id IN (" . implode(',', array_unique(array_map('intval', array_column($lines, 'product_id')))) . ")", 'id');
    $taxes = pg_order_export_line_taxes($ids);
    $blank = array_fill_keys(array('short_description', 'custom_field_1', 'custom_field_2', 'custom_field_3', 'custom_field_4', 'notes'), '');

    foreach ($lines as $key => $line) {
        $product = $products[$line['product_id']] ?? array();
        unset($product['id']);
        $title = (string) ($line['product_title'] ?? '');
        unset($line['product_title']);
        $lines[$key] = $line + $product + $blank;

        if ($title !== '') {
            $lines[$key]['short_description'] = $title;
        }

        $lines[$key]['line_tax'] = $taxes[(int) $line['id']] ?? 0;
    }

    return $lines;
}

/**
 * pg_order_export_line_tax() (order_list.php) for all lines of several
 * orders: each line's own tax less its share of the order's discount, over
 * every line of the order and not only those the filter leaves.
 *
 * @param array $ids order ids
 * @return array order_items.id => minor units
 */
function pg_order_export_line_taxes(array $ids)
{
    $with_rate = pg_schema_has('order_items', 'tax_rate');
    $clearcommerce = defined('ECOMMERCE_CREDIT_DEBIT_CARD') && (ECOMMERCE_CREDIT_DEBIT_CARD == true)
        && defined('ECOMMERCE_PAYMENT_GATEWAY') && (ECOMMERCE_PAYMENT_GATEWAY == 'ClearCommerce');
    $in = ' IN (' . implode(',', array_map('intval', $ids)) . ')';
    $orders = db_items("SELECT id, status, discount, tax, order_date" . (pg_schema_has('orders', 'charged_currency') ? ", charged_currency" : "") . (pg_schema_has('orders', 'prices_include_tax') ? ", prices_include_tax" : "") . " FROM orders WHERE id" . $in, 'id');
    $lines = array();
    $donations = array();

    foreach (db_items("SELECT order_items.id, order_items.order_id, order_items.price, order_items.quantity, order_items.tax, order_items.tax_total,
            order_items.recurring_payment_period, order_items.recurring_start_date" . ($with_rate ? ", order_items.tax_rate" : "") . ", products.selection_type
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE order_items.order_id" . $in . pg_order_item_active_sql() . "
        ORDER BY order_items.id") as $item) {
        $order_day = date('Y-m-d', (int) ($orders[$item['order_id']]['order_date'] ?? 0));
        $donation = ($item['selection_type'] === 'donation');
        $lines[$item['order_id']][(int) $item['id']] = array(
            'amount' => (int) $item['price'] * max(1, (int) $item['quantity']),
            'rate' => $with_rate ? $item['tax_rate'] : null,
            'tax' => pg_order_item_line_tax($item['tax_total'], $item['tax'], $item['quantity']),
            'donation' => $donation,
            'alone' => !pg_order_line_charged_today((string) $item['recurring_payment_period'] !== '', $item['recurring_start_date'], 0, $order_day, $clearcommerce),
        );

        if ($donation) {
            $donations[$item['order_id']] = true;
        }
    }

    $taxes = array();
    $held = pg_order_line_discounts(array_keys($lines));

    foreach ($lines as $order_id => $order_lines) {
        $order = $orders[$order_id];

        // An order placed before the site began to spare donations.
        if (isset($donations[$order_id]) && !pg_order_discount_spares_donations($order['status'], $order['order_date'], pg_order_discount_donation_since())) {
            foreach ($order_lines as $id => $line) {
                $order_lines[$id]['donation'] = false;
            }
        }

        $order_lines = pg_order_discount_own_lines($order_lines, $held[$order_id] ?? array());
        $taxes += pg_order_line_charged_taxes($order_lines, (int) $order['discount'], (int) $order['tax'], pg_currency_minor_step(pg_order_amount_currency($order, defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '')), $order['prices_include_tax'] ?? 0);
    }

    return $taxes;
}

/**
 * The tracking numbers of a portion's orders that the filter leaves, by id.
 *
 * @param array $filter
 * @param array $ids
 * @return array rows
 */
function pg_order_export_tracking(array $filter, array $ids)
{
    return db_items(pg_order_export_sql($filter, 'shipping_tracking_numbers',
        'shipping_tracking_numbers.id, shipping_tracking_numbers.order_id, orders.order_number, shipping_tracking_numbers.ship_to_id, shipping_tracking_numbers.number',
        'shipping_tracking_numbers.id', $ids));
}

/**
 * The answers of several lines' product forms, as rows of the single file:
 * the line's own form, then under its name that of each product inside a
 * bundle. A line with pieces given back has the column given_back.
 *
 * @param array  $lines  pg_order_export_lines()
 * @param string $indent the empty cells before the answers
 * @return array order_items.id => rows
 */
function pg_order_export_product_forms(array $lines, $indent)
{
    if (!$lines) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_made_state.php');

    $answers = array();
    $back = pg_orders_units_back(array_column($lines, 'order_id'));

    foreach (db_items(
        "SELECT
            form_data.order_item_id,
            " . pg_form_data_part_column_sql() . ",
            form_data.quantity_number,
            form_data.form_field_id,
            " . pg_form_data_name_sql() . " AS name,
            form_data.data,
            " . pg_form_answer_text_sql() . ",
            files.name AS file_name,
            part.id AS part_id, part.name AS part_code, " . pg_order_part_answer_title_sql('part', pg_form_data_part_ready() && pg_order_part_title_ready()) . " AS part_title,
            " . (pg_schema_has('products', 'recycled') ? 'part.recycled' : '0') . " AS part_recycled
        FROM form_data
        LEFT JOIN form_fields ON form_fields.id = form_data.form_field_id
        LEFT JOIN files ON (files.id = form_data.file_id) AND (form_data.file_id > 0)
        LEFT JOIN products AS part ON part.id = " . (pg_form_data_part_ready() ? 'form_data.part_product_id' : '0') . "
        WHERE form_data.order_item_id IN (" . implode(',', array_map('intval', array_column($lines, 'id'))) . ")
        ORDER BY " . pg_form_data_part_order_sql() . "form_data.quantity_number, (form_fields.id IS NULL), form_fields.sort_order, form_data.id") as $row) {
        $answers[$row['order_item_id']][(int) $row['part_product_id']][] = $row;
    }

    foreach ($answers as $id => $forms) {
        $answers[$id] = '';

        foreach ($forms as $part => $rows) {
            $answers[$id] .= (($part > 0) ? pg_order_export_row(array(csv_cell(pg_order_part_form_name(array(
                    'title' => (string) $rows[0]['part_title'], 'code' => (string) $rows[0]['part_code'],
                    'gone' => empty($rows[0]['part_id']) || !empty($rows[0]['part_recycled'])), true))), $indent) : '')
                . pg_product_form_pieces_csv($rows, $indent, ($part > 0) ? null : ($back[$id] ?? null));
        }
    }

    return $answers;
}

/**
 * The type of the columns that are no text, for the Excel form.
 *
 * @return array
 */
function pg_order_export_excel_types()
{
    return array_fill_keys(array('subtotal', 'discount', 'tax', 'shipping', 'gift_card_discount', 'surcharge', 'total', 'commission',
            'installment_charges', 'shipping_cost', 'price'), 'money')
        + array_fill_keys(array('order_number', 'quantity', 'shipped_quantity', 'refunded_before_sending'), 'number')
        + array_fill_keys(array('order_date', 'arrival_date', 'ship_date', 'delivery_date', 'recurring_start_date'), 'date');
}

/**
 * A row of the file: the given cells, already escaped, each in quotes.
 *
 * @param array  $cells
 * @param string $indent
 * @return string
 */
function pg_order_export_row(array $cells, $indent = '')
{
    return $indent . '"' . implode('","', $cells) . '"' . "\n";
}

/**
 * An amount cell.
 *
 * @param int|string|null $amount minor units
 * @return string
 */
function pg_order_export_amount($amount)
{
    return sprintf("%01.2lf", (int) $amount / 100);
}

/**
 * The cells of the custom fields, one a heading.
 *
 * @param array $names
 * @param array $answers name => text
 * @return array
 */
function pg_order_export_custom_cells(array $names, array $answers)
{
    $cells = array();

    foreach ($names as $name) {
        $cells[] = csv_cell($answers[$name] ?? '');
    }

    return $cells;
}

/**
 * The name of the provider that took an order's payment. An open cart, an
 * order with nothing to pay and one whose money has not arrived have none,
 * whichever way to pay was chosen.
 *
 * @param array $order pg_order_export_orders()
 * @return string '' too when the order does not say who took it
 */
function pg_order_export_provider(array $order)
{
    $waits = array_key_exists('paid_at', $order) && pg_order_payment_not_arrived($order);

    return ((($order['status'] ?? '') === 'incomplete') || ((int) $order['total'] <= 0) || $waits) ? '' : pg_payment_provider_name($order);
}

/**
 * The headings of an order's row. The provider, the buyer's note, whether
 * the prices hold their tax, the key code and the tax number with its office
 * stand after the custom fields, so every other column keeps its place in
 * the file.
 *
 * @param array $look pg_order_export_look()
 * @return array
 */
function pg_order_export_order_headings(array $look)
{
    return array_merge(
        array('order_number', 'custom_field_1', 'custom_field_2', 'billing_salutation', 'billing_first_name', 'billing_last_name',
            'billing_email_address', 'billing_company', 'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state',
            'billing_zip_code', 'billing_country', 'billing_phone_number', 'billing_fax_number', 'payment_method', 'card_type', 'cardholder',
            'card_number', 'expiration_month', 'expiration_year', 'card_verification_number', 'referral_source_code', 'po_number',
            'tax_exempt', 'opt_in', 'subtotal', 'discount', 'tax', 'shipping', 'gift_card_discount', 'surcharge', 'total', 'commission',
            'order_date', 'transaction_id', 'authorization_code', 'special_offer_code', 'reference_code', 'tracking_code', 'utm_source',
            'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'member_id', 'affiliate_code'),
        $look['currency'] ? array('currency_code') : array(),
        array('http_referer', 'ip_address', 'installment_charges'),
        array_map('csv_cell', $look['billing']),
        array('payment_provider', 'order_note'),
        !empty($look['include_tax']) ? array('prices_include_tax') : array(),
        !empty($look['key_code']) ? array('key_code') : array(),
        !empty($look['staff_note']) ? array('staff_note') : array(),
        !empty($look['tax_number']) ? array('tax_number', 'tax_office') : array(),
        !empty($look['certificate']) ? array('certificate_on_file') : array());
}

/**
 * The cells of an order's row.
 *
 * @param array $order
 * @param array $answers its custom billing answers, name => text
 * @param array $look    pg_order_export_look()
 * @param array $user
 * @return array
 */
function pg_order_export_order_cells(array $order, array $answers, array $look, array $user)
{
    // A site user (role 3) without the right sees no whole card.
    $card_hidden = ($user['role'] == 3) && ($user['view_card_data'] == false);
    $card_number = (string) $order['card_number'];
    $card_read = true;

    // An encrypted card number.
    if ((mb_substr($card_number, 0, 1) != '*') && (mb_strlen($card_number) > 16)) {
        $card_number = (defined('ENCRYPTION_KEY') && extension_loaded('openssl')) ? decrypt_credit_card_number($card_number, ENCRYPTION_KEY) : '';
        $card_read = is_numeric($card_number);
    }

    // The rule of the order's screen; the quotes are doubled after it, so
    // none is cut in two.
    $card_number = $card_read ? str_replace('"', '""', pg_card_number_for_user($card_number, $user)) : '[decryption error]';

    $card_verification_number = str_replace('"', '""', (string) $order['card_verification_number']);

    if ((mb_substr($card_verification_number, 0, 1) != '*') && $card_hidden) {
        $card_verification_number = protect_card_verification_number($card_verification_number);
    }

    $cells = array($order['order_number']);

    foreach (array('custom_field_1', 'custom_field_2', 'billing_salutation', 'billing_first_name', 'billing_last_name', 'billing_email_address',
        'billing_company', 'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state', 'billing_zip_code', 'billing_country',
        'billing_phone_number', 'billing_fax_number', 'payment_method', 'card_type', 'cardholder') as $name) {
        $cells[] = csv_cell(($name === 'billing_email_address') ? pg_privacy_shown_address($order[$name], 'words') : $order[$name]);
    }

    array_push($cells,
        pg_order_export_card_cell($card_number),
        csv_cell($order['expiration_month']),
        csv_cell($order['expiration_year']),
        pg_csv_formula_guard($card_verification_number),
        csv_cell($order['referral_source_code']),
        csv_cell($order['po_number']),
        $order['tax_exempt'] ? 'yes' : 'no',
        $order['opt_in'] ? 'yes' : 'no');

    // The tax is NULL on a cart whose tax was never worked out.
    foreach (array('subtotal', 'discount', 'tax', 'shipping', 'gift_card_discount', 'surcharge', 'total', 'commission') as $name) {
        $cells[] = pg_order_export_amount($order[$name]);
    }

    $cells[] = pg_csv_export_time($order['order_date']);

    foreach (array('transaction_id', 'authorization_code', 'special_offer_code', 'reference_code', 'tracking_code', 'utm_source', 'utm_medium',
        'utm_campaign', 'utm_term', 'utm_content', 'member_id', 'affiliate_code') as $name) {
        $cells[] = csv_cell(($name === 'transaction_id') ? pg_payment_unanswered_shown($order[$name]) : $order[$name]);
    }

    if ($look['currency']) {
        $cells[] = csv_cell(pg_order_amount_currency($order, BASE_CURRENCY_CODE));
    }

    // 0.0.0.0 stands for an address that is not known.
    array_push($cells,
        csv_cell($order['http_referer']),
        ($order['ip_address'] === '0.0.0.0') ? '' : csv_cell($order['ip_address']),
        pg_order_export_amount($order['installment_charges']));

    return array_merge($cells, pg_order_export_custom_cells($look['billing'], $answers), array(csv_cell(pg_order_export_provider($order)), csv_cell($order['notes'])),
        !empty($look['include_tax']) ? array($order['prices_include_tax'] ? 'yes' : 'no') : array(),
        !empty($look['key_code']) ? array(csv_cell($order['key_code'])) : array(),
        !empty($look['staff_note']) ? array(csv_cell($order['staff_note'])) : array(),
        !empty($look['tax_number']) ? array_map('csv_cell', array_values(pg_order_tax_joined($order))) : array(),
        !empty($look['certificate']) ? array(pg_order_certificate_word($order)) : array());
}

/**
 * The cells of a recipient's row up to its shipping method.
 *
 * @param array $ship_to its row; array() for one that is not in the file
 *                       but whose line, tracking number or answer is
 * @return array
 */
function pg_order_export_ship_to_cells(array $ship_to)
{
    // A verified address is written in capitals.
    if (($ship_to['address_verified'] ?? 0) == 1) {
        $ship_to['salutation'] = mb_strtoupper((string) $ship_to['salutation']);
        $ship_to['country'] = mb_strtoupper((string) $ship_to['country']);
    }

    $cells = array();

    foreach (array('ship_to_name', 'salutation', 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'zip_code',
        'country', 'address_type', 'arrival_date_code') as $name) {
        $cells[] = csv_cell($ship_to[$name] ?? '');
    }

    foreach (array('arrival_date', 'ship_date', 'delivery_date') as $name) {
        $cells[] = pg_order_export_date_cell($ship_to[$name] ?? '');
    }

    $cells[] = csv_cell($ship_to['shipping_method_code'] ?? '');

    return $cells;
}

/**
 * The names the site gave to the custom product fields it uses.
 *
 * @return array column of products => name
 */
function pg_order_export_product_fields()
{
    return array_filter(array(
        'custom_field_1' => (string) ECOMMERCE_CUSTOM_PRODUCT_FIELD_1_LABEL,
        'custom_field_2' => (string) ECOMMERCE_CUSTOM_PRODUCT_FIELD_2_LABEL,
        'custom_field_3' => (string) ECOMMERCE_CUSTOM_PRODUCT_FIELD_3_LABEL,
        'custom_field_4' => (string) ECOMMERCE_CUSTOM_PRODUCT_FIELD_4_LABEL,
    ), 'strlen');
}

/**
 * The headings of a line's row from its quantity on. The units refunded
 * before sending stand last, so every other column keeps its place.
 *
 * @param array $look pg_order_export_look()
 * @return array
 */
function pg_order_export_line_headings(array $look)
{
    return array_merge(
        array('quantity', 'shipped_quantity', 'price', 'tax', 'recurring_payment_period', 'recurring_number_of_payments', 'recurring_start_date'),
        array_map('csv_cell', array_values(pg_order_export_product_fields())),
        array('notes'),
        !empty($look['refunded']) ? array('refunded_before_sending') : array());
}

/**
 * The cells of a line's row from its quantity on.
 *
 * @param array      $line     pg_order_export_lines()
 * @param array|null $refunded pg_order_export_refunded(), null in a file
 *                             without the column
 * @return array
 */
function pg_order_export_line_cells(array $line, $refunded)
{
    $recurring = ($line['recurring_payment_period'] != '');
    $cells = array(
        $line['quantity'],
        ($line['show_shipped_quantity'] == 1) ? $line['shipped_quantity'] : '',
        pg_order_export_amount($line['price']),
        pg_order_export_amount($line['line_tax']),
        $recurring ? csv_cell($line['recurring_payment_period']) : '',
        $recurring ? $line['recurring_number_of_payments'] : '',
        $recurring ? prepare_form_data_for_output($line['recurring_start_date'], 'date') : '',
    );

    foreach (array_keys(pg_order_export_product_fields()) as $name) {
        $cells[] = csv_cell($line[$name]);
    }

    $cells[] = csv_cell($line['notes']);

    if ($refunded !== null) {
        $cells[] = $refunded[(int) $line['id']] ?? 0;
    }

    return $cells;
}

/**
 * Whether an order of the file has named taxes: only then does the file have
 * a last column with them, on the orders' rows and on the lines'.
 *
 * @param array $portions pg_order_export_portions()
 * @return bool
 */
function pg_order_export_tax_named(array $portions)
{
    foreach ($portions as $portion) {
        if (pg_orders_tax_parts($portion)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_parts_lines.php');

            return true;
        }
    }

    return false;
}

/**
 * The cell of the tax by name, "GST 5%: 5.00; QST 9.975%: 9.98".
 *
 * @param bool  $named pg_order_export_tax_named()
 * @param array $lines of pg_orders_tax_lines()
 * @return array no cell in a file without the column
 */
function pg_order_export_tax_cell($named, array $lines)
{
    return $named ? array(csv_cell(pg_tax_lines_text($lines))) : array();
}

/**
 * Prints the single file: each order, its lines, then each recipient with
 * its lines.
 *
 * @param array $ids    pg_order_export_ids()
 * @param array $filter
 * @param array $user
 * @return array pg_order_export_mark() of the orders to mark
 */
function pg_order_export_single(array $ids, array $filter, array $user)
{
    $look = pg_order_export_look($filter, $ids);
    $named = pg_order_export_tax_named($look['portions']);
    $tax_heading = $named ? array('tax_lines') : array();
    $marks = array();
    $done = 0;
    $ship_to_indent = '';
    $line_indent = '"",';
    $form_indent = '"","",';

    echo "\xEF\xBB\xBF" . pg_order_export_row(array_merge(pg_order_export_order_headings($look), $tax_heading));

    if ($look['ship_tos']) {
        $ship_to_indent = '"",';
        $line_indent = '"","",';
        $form_indent = '"","","",';

        echo pg_order_export_row(array_merge(
            array('ship_to_name', 'salutation', 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'zip_code',
                'country', 'address_type', 'arrival_date_code', 'arrival_date', 'ship_date', 'delivery_date', 'shipping_method_code',
                'shipping_tracking_numbers', 'shipping_cost'),
            array_map('csv_cell', $look['shipping'])), $ship_to_indent);
    } else {
        $look['shipping'] = array();
    }

    echo pg_order_export_row(array_merge(array('product_name', 'product_description'), pg_order_export_line_headings($look), $tax_heading), $line_indent);

    foreach ($look['portions'] as $portion) {
        pg_order_export_check_time($done);
        $done += count($portion);
        $orders = pg_order_export_orders($filter, $portion);
        $taxes = $named ? pg_orders_tax_lines($portion) : array();
        $billing = pg_order_export_answers($portion, 'billing');
        $shipping = $look['ship_tos'] ? pg_order_export_answers($portion, 'shipping') : array();
        $lines = pg_order_export_lines($filter, $portion);
        $refunded = $look['refunded'] ? pg_order_export_refunded($portion) : null;
        $forms = pg_order_export_product_forms($lines, $form_indent);
        $recipients = array();
        $own = array();
        $sent = array();
        $tracking = array();

        // A recipient the filter left out still gets a row, without its
        // address, when one of its lines, tracking numbers or answers is in.
        foreach (pg_order_export_ship_tos($filter, $portion) as $ship_to) {
            $recipients[$ship_to['order_id']][$ship_to['id']] = $ship_to;
        }

        foreach ($lines as $line) {
            $text = pg_order_export_row(array_merge(
                array(csv_cell($line['product_name']), csv_cell($line['short_description'])), pg_order_export_line_cells($line, $refunded), pg_order_export_tax_cell($named, $taxes[$line['order_id']]['charged'][$line['id']] ?? array())), $line_indent)
                . ($forms[$line['id']] ?? '');

            if ($line['ship_to_id'] == 0) {
                $own[$line['order_id']] = ($own[$line['order_id']] ?? '') . $text;
            } else {
                $recipients[$line['order_id']] = ($recipients[$line['order_id']] ?? array()) + array($line['ship_to_id'] => array());
                $sent[$line['order_id']][$line['ship_to_id']] = ($sent[$line['order_id']][$line['ship_to_id']] ?? '') . $text;
            }
        }

        foreach (pg_order_export_tracking($filter, $portion) as $number) {
            $recipients[$number['order_id']] = ($recipients[$number['order_id']] ?? array()) + array($number['ship_to_id'] => array());
            $tracking[$number['order_id']][$number['ship_to_id']][] = $number['number'];
        }

        foreach ($shipping as $order_id => $answers) {
            $recipients[$order_id] = ($recipients[$order_id] ?? array()) + array_fill_keys(array_keys($answers), array());
        }

        foreach ($orders as $id => $order) {
            echo pg_order_export_row(array_merge(pg_order_export_order_cells($order, $billing[$id] ?? array(), $look, $user), pg_order_export_tax_cell($named, $taxes[$id]['order'] ?? array()))) . ($own[$id] ?? '');

            foreach ($recipients[$id] ?? array() as $ship_to_id => $ship_to) {
                echo pg_order_export_row(array_merge(
                    pg_order_export_ship_to_cells($ship_to),
                    array(csv_cell(implode(', ', $tracking[$id][$ship_to_id] ?? array())), pg_order_export_amount($ship_to['shipping_cost'] ?? 0)),
                    pg_order_export_custom_cells($look['shipping'], $shipping[$id][$ship_to_id] ?? array())), $ship_to_indent)
                    . ($sent[$id][$ship_to_id] ?? '');
            }

            pg_order_export_mark($marks, $order);
        }
    }

    return $marks;
}

/**
 * Prints the archive of the multiple files: orders, recipients, lines and
 * tracking numbers, one file each.
 *
 * @param array $ids    pg_order_export_ids()
 * @param array $filter
 * @param array $user
 * @return array pg_order_export_mark() of the orders to mark
 */
function pg_order_export_multiple(array $ids, array $filter, array $user)
{
    $look = pg_order_export_look($filter, $ids);
    $named = pg_order_export_tax_named($look['portions']);
    $tax_heading = $named ? array('tax_lines') : array();
    $marks = array();
    $done = 0;
    $tracked = false;
    $files = array();

    foreach (array(
        'orders' => array_merge(array('order_id'), pg_order_export_order_headings($look), $tax_heading),
        'ship_tos' => array_merge(
            array('ship_to_id', 'order_id', 'order_number', 'ship_to_name', 'salutation', 'first_name', 'last_name', 'company', 'address_1',
                'address_2', 'city', 'state', 'zip_code', 'country', 'address_type', 'arrival_date_code', 'arrival_date', 'ship_date',
                'delivery_date', 'shipping_method_code', 'shipping_cost'),
            array_map('csv_cell', $look['shipping'])),
        'order_items' => array_merge(array('order_item_id', 'order_id', 'order_number', 'ship_to_id', 'product_name'), pg_order_export_line_headings($look), $tax_heading),
        'shipping_tracking_numbers' => array('shipping_tracking_number_id', 'order_id', 'order_number', 'ship_to_id', 'number'),
    ) as $name => $headings) {
        $files[$name] = pg_zip_stream_file($name . '.csv');
        pg_zip_stream_add($files[$name], "\xEF\xBB\xBF" . pg_order_export_row($headings));
    }

    // By order, then by id, as the ids of an order's rows need not follow
    // those of the order before it.
    $by_order = function (array $rows) {
        $sorted = array();

        foreach ($rows as $row) {
            $sorted[$row['order_id']][] = $row;
        }

        ksort($sorted);

        return $sorted ? array_merge(...array_values($sorted)) : array();
    };

    foreach ($look['portions'] as $portion) {
        pg_order_export_check_time($done);
        $done += count($portion);
        $orders = pg_order_export_orders($filter, $portion);
        $taxes = $named ? pg_orders_tax_lines($portion) : array();
        $billing = pg_order_export_answers($portion, 'billing');

        foreach ($orders as $id => $order) {
            pg_zip_stream_add($files['orders'], pg_order_export_row(array_merge(array($id),
                array_merge(pg_order_export_order_cells($order, $billing[$id] ?? array(), $look, $user), pg_order_export_tax_cell($named, $taxes[$id]['order'] ?? array())))));
            pg_order_export_mark($marks, $order);
        }

        $shipping = $look['ship_tos'] ? pg_order_export_answers($portion, 'shipping') : array();

        foreach ($look['ship_tos'] ? $by_order(pg_order_export_ship_tos($filter, $portion)) : array() as $ship_to) {
            pg_zip_stream_add($files['ship_tos'], pg_order_export_row(array_merge(
                array($ship_to['id'], $ship_to['order_id'], $orders[$ship_to['order_id']]['order_number']),
                pg_order_export_ship_to_cells($ship_to),
                array(pg_order_export_amount($ship_to['shipping_cost'])),
                pg_order_export_custom_cells($look['shipping'], $shipping[$ship_to['order_id']][$ship_to['id']] ?? array()))));
        }

        $refunded = $look['refunded'] ? pg_order_export_refunded($portion) : null;

        foreach ($by_order(pg_order_export_lines($filter, $portion)) as $line) {
            pg_zip_stream_add($files['order_items'], pg_order_export_row(array_merge(
                array($line['id'], $line['order_id'], $orders[$line['order_id']]['order_number'], $line['ship_to_id'], csv_cell($line['product_name'])),
                pg_order_export_line_cells($line, $refunded), pg_order_export_tax_cell($named, $taxes[$line['order_id']]['charged'][$line['id']] ?? array()))));
        }

        foreach ($by_order(pg_order_export_tracking($filter, $portion)) as $number) {
            $tracked = true;
            pg_zip_stream_add($files['shipping_tracking_numbers'], pg_order_export_row(array(
                $number['id'], $number['order_id'], $number['order_number'], $number['ship_to_id'], csv_cell($number['number']))));
        }
    }

    // A file without a row is left out, but the orders and lines always stand.
    if (!$look['ship_tos']) {
        unset($files['ship_tos']);
    }

    if (!$tracked) {
        unset($files['shipping_tracking_numbers']);
    }

    pg_zip_stream_print(array_values($files));

    return $marks;
}

/**
 * Remembers what the file held of an order that changes once it was sent:
 * 1 a complete order, 2 card data. A cart paid while the export ran is in
 * the file as a cart, so what the order is by then does not count.
 *
 * @param array $marks order id => 1, 2 or 3
 * @param array $order
 * @return void
 */
function pg_order_export_mark(array &$marks, array $order)
{
    $mark = (($order['status'] === 'complete') ? 1 : 0)
        + (pg_card_data_needs_clearing($order['card_number'], $order['card_verification_number']) ? 2 : 0);

    if ($mark > 0) {
        $marks[(int) $order['id']] = $mark;
    }
}

/**
 * The orders to mark, read a portion at a time, as pg_order_export_done()
 * takes them. Each portion is written in one transaction: thousands of
 * orders are marked in seconds, and a request that ends in between leaves
 * whole portions.
 *
 * @param array $marks pg_order_export_mark()
 * @return Generator
 */
function pg_order_export_marked(array $marks)
{
    foreach (array_chunk($marks, pg_order_export_limits()['orders'], true) as $portion) {
        db('START TRANSACTION');

        try {
            foreach (db_items("SELECT id, order_number, reference_code, card_number, card_verification_number FROM orders
                WHERE id IN (" . implode(',', array_keys($portion)) . ")") as $order) {
                $mark = $portion[(int) $order['id']];
                $order['status'] = ($mark & 1) ? 'complete' : '';

                if (!($mark & 2)) {
                    $order['card_number'] = '';
                    $order['card_verification_number'] = '';
                }

                yield $order;
            }
        } finally {
            db_q('COMMIT');
        }
    }
}
