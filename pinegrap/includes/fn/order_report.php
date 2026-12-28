<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The figures of the Order Report (view_order_report.php).
 *
 * orders.total is written when the order is placed: subtotal - discount +
 * tax + shipping - gift card + card surcharge + installment charge. The
 * report carries every one of those figures, so a row's columns add up to
 * its Total. A cart (an incomplete order) has no such figures yet and is
 * reported from its active lines, as the orders list shows its cart total.
 *
 * Beside them stand what was sold in gift cards and the net sales
 * (pg_order_report_sale_names()): a part of the subtotal shown apart, no
 * further term of the Total.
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
 * The money figures of a report row, in column order. return_paid is what a
 * return paid of an exchange: the first order counts it, the total does not.
 *
 * @return array figure names
 */
function pg_order_report_figure_names()
{
    return array('subtotal', 'discount', 'tax', 'shipping', 'gift_card_discount', 'surcharge', 'installment_charges', 'return_paid', 'total');
}

/**
 * The figures that tell the sale of goods from the sale of gift cards: the
 * gift card lines after their share of the discount, and what is left of the
 * subtotal less the discount without them, before tax and shipping, as Profit
 * and loss counts net sales.
 *
 * @return array figure names
 */
function pg_order_report_sale_names()
{
    return array('gift_cards_sold', 'net_sales');
}

/**
 * One order's row of the report, in base minor units: the report adds
 * orders up, so an order kept in another currency counts at its rate
 * (pg_order_base_amount(); 0 when the rate is not known). Pure.
 *
 * @param array      $row  the orders row (id, order_number, order_date,
 *                         status, the figure columns, and charged_currency,
 *                         charged_rate and prices_include_tax when the site
 *                         has them)
 * @param array|null $cart an incomplete order's active lines summed
 *                         (subtotal, tax, shipping), null when it has none
 * @param int        $gift_cards_sold the order's gift card lines in base minor
 *                         units (pg_gift_card_sales())
 * @param int        $taken_back the goods an exchange took back, without tax,
 *                         in base minor units (pg_order_exchange_lines())
 * @return array id, order_number, order_date and the figures as int
 */
function pg_order_report_order($row, $cart = null, $gift_cards_sold = 0, $taken_back = 0)
{
    $order = pg_order_report_order_figures($row, $cart);
    $order['gift_cards_sold'] = (int) $gift_cards_sold;
    $order['net_sales'] = $order['subtotal'] - $order['discount'] - $order['gift_cards_sold'] - (int) $taken_back;

    return $order;
}

/**
 * The figures that make an order's Total (pg_order_report_figure_names()).
 * Pure.
 *
 * @param array      $row  as pg_order_report_order() takes it
 * @param array|null $cart as pg_order_report_order() takes it
 * @return array id, order_number, order_date and the figures as int
 */
function pg_order_report_order_figures($row, $cart)
{
    $order = array(
        'id' => $row['id'] ?? 0,
        'order_number' => $row['order_number'] ?? '',
        'order_date' => $row['order_date'] ?? 0,
    );

    if (($row['status'] ?? '') !== 'incomplete') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
        $row['return_paid'] = pg_order_return_paid($row);

        foreach (pg_order_report_figure_names() as $name) {
            $order[$name] = pg_order_base_amount((int) round((float) ($row[$name] ?? 0)), $row);
        }

        // Without the tax its prices hold, so that one column adds up orders
        // of both rules and the figures still make the total.
        $order['subtotal'] = pg_line_amount_without_tax($row['prices_include_tax'] ?? 0, $order['subtotal'], $order['tax']);
        $order['total'] = pg_order_base_amount(pg_order_revenue($row), $row);

        return $order;
    }

    foreach (pg_order_report_figure_names() as $name) {
        $order[$name] = 0;
    }

    if ($cart === null) {
        return $order;
    }

    // A discount is written on a cart only when it was sent to pay; the
    // gift card and the charges are settled when the order is placed. A
    // market's cart is priced in its own currency (charged_currency), so
    // each figure is brought to base as a placed order's is.
    $order['subtotal'] = pg_order_base_amount((int) round((float) ($cart['subtotal'] ?? 0)), $row);
    $order['discount'] = pg_order_base_amount((int) round((float) ($row['discount'] ?? 0)), $row);
    $order['tax'] = pg_order_base_amount((int) round((float) ($cart['tax'] ?? 0)), $row);
    $order['subtotal'] = pg_line_amount_without_tax($row['prices_include_tax'] ?? 0, $order['subtotal'], $order['tax']);
    $order['shipping'] = pg_order_base_amount((int) round((float) ($cart['shipping'] ?? 0)), $row);
    $order['total'] = $order['subtotal'] - $order['discount'] + $order['tax'] + $order['shipping'];

    return $order;
}

/**
 * The carts' figures by order id: subtotal and tax from their active lines,
 * shipping from their recipients' shipping_cost. The cost is what the
 * shipping step charged: the method's and the zone's base rates and the
 * shipping offer's discount are in it, while order_items.shipping holds
 * only a line's own rate per unit, rounded. A cart with no active line is
 * left out. Pure.
 *
 * @param array $lines      rows of id, subtotal, tax (the active lines summed)
 * @param array $recipients rows of id, shipping (the recipients summed)
 * @return array id => subtotal, tax, shipping
 */
function pg_order_report_carts(array $lines, array $recipients)
{
    $shipping = array();

    foreach ($recipients as $row) {
        $shipping[(string) ($row['id'] ?? '')] = $row['shipping'] ?? 0;
    }

    $carts = array();

    foreach ($lines as $row) {
        $id = (string) ($row['id'] ?? '');
        $carts[$id] = array(
            'subtotal' => $row['subtotal'] ?? 0,
            'tax' => $row['tax'] ?? 0,
            'shipping' => $shipping[$id] ?? 0,
        );
    }

    return $carts;
}

/**
 * An empty group of the report: its name, its order count and its figures.
 * Pure.
 *
 * @param string $name the group's name
 * @return array
 */
function pg_order_report_bucket($name)
{
    $bucket = array('name' => $name, 'count' => 0);

    foreach (array_merge(pg_order_report_figure_names(), pg_order_report_sale_names()) as $figure) {
        $bucket[$figure] = 0;
    }

    return $bucket;
}

/**
 * A group with one more order counted in. Pure.
 *
 * @param array $bucket pg_order_report_bucket()
 * @param array $order  pg_order_report_order()
 * @return array
 */
function pg_order_report_add($bucket, $order)
{
    $bucket['count']++;

    foreach (array_merge(pg_order_report_figure_names(), pg_order_report_sale_names()) as $figure) {
        $bucket[$figure] += $order[$figure];
    }

    return $bucket;
}

/**
 * The charge columns the report shows: the gift card, the card surcharge,
 * the installment charge and what returns paid, each only when its grand total is not zero.
 * Pure.
 *
 * @param array $grand the grand total bucket
 * @return array figure names, in column order
 */
function pg_order_report_charge_columns($grand)
{
    $columns = array();

    foreach (array('gift_card_discount', 'surcharge', 'installment_charges', 'return_paid') as $figure) {
        if ((int) ($grand[$figure] ?? 0) !== 0) {
            $columns[] = $figure;
        }
    }

    return $columns;
}

/**
 * The columns after Total: Gift cards sold and Net sales, only when the report
 * holds a sold gift card. Without one the net sales are the subtotal less the
 * discount, which the table already shows. Pure.
 *
 * @param array $grand the grand total bucket
 * @return array figure names, in column order
 */
function pg_order_report_sale_columns($grand)
{
    return ((int) ($grand['gift_cards_sold'] ?? 0) !== 0) ? pg_order_report_sale_names() : array();
}

/**
 * The sort choices of a summarize-by level, label => stored value. The
 * first keeps the level's own order: names A to Z, dates oldest first, as
 * the query returns them. Its stored value stays 'alphabet' so saved and
 * ready reports open in the same order; only its label changed, since
 * "Alphabetical" was wrong on a Year, Month or Day level.
 *
 * @return array
 */
function pg_order_report_sort_options()
{
    return array(
        lang('Name or date') => 'alphabet',
        lang('Number of orders') => 'number of orders',
        lang('Total') => 'total',
    );
}

/**
 * The group figure a stored sort choice orders by, largest first, or ''
 * to keep the level's own order. Pure.
 *
 * @param string $order_by the stored value
 * @return string
 */
function pg_order_report_sort_key($order_by)
{
    switch ((string) $order_by) {
        case 'number of orders': return 'count';
        case 'total': return 'total';
    }

    return '';
}

/**
 * A part's share of its whole as the table prints it: "12.50%", or a dash
 * when the whole is zero. A share of nothing has no meaning, so an empty
 * period's Grand Total and the rows of free orders never read 100% or 0%.
 *
 * @param int|float $part
 * @param int|float $whole
 * @return string
 */
function pg_order_report_share_text($part, $whole)
{
    if ((float) $whole == 0.0) {
        return '—';
    }

    return lang(array('string' => '{var:1}%', 'vars' => pg_format_number($part / $whole * 100, 2)));
}

/**
 * The group keys a row is filed under, one per summarize-by level, level 1
 * first. A name is matched without case within its parent group, also when
 * rows of other names came in between: the query sorts by the database's
 * collation, which reads Çorum and Corum as one value and leaves them in
 * order number order, so opening a group on every change of name printed
 * Çorum twice with its orders split. A name not seen before, an empty one
 * included, gets the next key of its parent: level 1 counts from 1, the
 * levels under it from 0, as the screen's arrays are keyed.
 *
 * @param array $index the keys given so far, updated: parent path => (name => key)
 * @param array $names the row's group values, level 1 first
 * @return array the key per level
 */
function pg_order_report_group_keys(array &$index, array $names)
{
    $keys = array();
    $parent = '';

    foreach (array_values($names) as $level => $name) {
        // The prefix keeps a numeric name ('10', '010') a string key.
        $name = 'g' . mb_strtolower(trim((string) $name));

        if (!isset($index[$parent][$name])) {
            $index[$parent][$name] = (isset($index[$parent]) ? count($index[$parent]) : 0) + (($level === 0) ? 1 : 0);
        }

        $key = $index[$parent][$name];
        $keys[] = $key;
        $parent .= '/' . $key;
    }

    return $keys;
}

/**
 * The orders column of a summarize-by level that names no person and no card:
 * the levels GET /reports/sales groups by too. '' for any other level, which
 * only the screen reads (get_summarize_by_column()). Pure.
 *
 * @param string $level a summarize-by value
 * @return string SQL
 */
function pg_order_report_level_column($level)
{
    $columns = array(
        'order_status'         => 'status',
        'special_offer_code'   => 'special_offer_code',
        'referral_source_code' => 'referral_source_code',
        'payment_method'       => 'payment_method',
        'billing_state'        => 'billing_state',
        'billing_country'      => 'billing_country',
        'currency_code'        => 'currency_code',
        'utm_source'           => 'utm_source',
        'utm_medium'           => 'utm_medium',
        'utm_campaign'         => 'utm_campaign',
        'utm_term'             => 'utm_term',
        'utm_content'          => 'utm_content',
    );

    return isset($columns[$level]) ? 'orders.' . $columns[$level] : '';
}

/**
 * What a group of one of those levels is called: the status, the payment
 * method and the currency by their names, any other value as stored, and
 * "[Not Specified]" for the orders without one ("None" for the payment
 * method). A country's name is added by pg_report_view_country_name().
 *
 * @param string $value the stored value
 * @param string $level a summarize-by value
 * @return string
 */
function pg_order_report_level_name($value, $level)
{
    $value = (string) $value;

    if ($level === 'payment_method') {
        return ($value === '') ? lang('None') : pg_payment_method_label($value);
    }

    if ($value === '') {
        return '[' . lang('Not Specified') . ']';
    }

    if ($level === 'order_status') {
        return pg_order_log_status($value);
    }

    if ($level === 'currency_code') {
        return pg_currency_name_and_code(get_currency_name_from_code($value), $value);
    }

    return $value;
}

/**
 * The filters a new report starts with: carts and cancelled orders left
 * out, so the report sums only placed sales. Pure.
 *
 * @return array field, operator and value of each filter
 */
function pg_order_report_default_filters()
{
    return array(
        array('field' => 'order_status', 'operator' => 'is not equal to', 'value' => 'incomplete'),
        array('field' => 'order_status', 'operator' => 'is not equal to', 'value' => 'cancelled'),
    );
}

/**
 * Whether a column can keep a value: an ENUM takes one it does not list as ''
 * without an error, so a report would be saved without it. Pure.
 *
 * @param mixed  $type  pg_schema_column_type(), '' when it is not known
 * @param string $value
 * @return bool
 */
function pg_report_column_keeps($type, $value)
{
    $type = (string) $type;

    if (stripos($type, 'enum(') === 0) {
        return stripos($type, "'" . str_replace("'", "''", (string) $value) . "'") !== false;
    }

    return (preg_match('/^(?:var)?char\((\d+)\)/i', $type, $match) === 1) && (mb_strlen((string) $value) <= (int) $match[1]);
}

/**
 * The SQL a filter field compares, or '' for an empty or unknown field: such
 * a filter adds nothing to the report, so a report saved with one still
 * opens. A field of the order's lines reads order_items, one of its
 * recipients ship_tos. $from and $to bound the orders an order date is read
 * over in the site's own time (pg_site_time_sql()). The card number is
 * compared as $user is shown it.
 *
 * @param mixed      $field the filter's field
 * @param int|null   $from
 * @param int|null   $to
 * @param array|null $user  the signed-in user: role, view_card_data
 * @return string
 */
function pg_order_report_filter_column($field, $from = null, $to = null, $user = null)
{
    if (!is_string($field) || ($field === '')) {
        return '';
    }

    if ($field === 'card_number') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_card_data.php');

        return pg_order_card_number_sql($user);
    }

    $columns = array(
        'order_number', 'transaction_id', 'authorization_code', 'special_offer_code', 'referral_source_code',
        'reference_code', 'tracking_code', 'http_referer', 'currency_code',
        'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content',
        'payment_method', 'card_type', 'cardholder', 'custom_field_1', 'custom_field_2',
        'billing_salutation', 'billing_first_name', 'billing_last_name', 'billing_company',
        'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state', 'billing_zip_code',
        'billing_country', 'billing_phone_number', 'billing_fax_number', 'billing_email_address', 'po_number',
    );

    if (in_array($field, $columns, true)) {
        return 'orders.' . $field;
    }

    $recipient_columns = array(
        'shipping_salutation' => 'salutation', 'shipping_first_name' => 'first_name',
        'shipping_last_name' => 'last_name', 'shipping_company' => 'company',
        'shipping_address_1' => 'address_1', 'shipping_address_2' => 'address_2',
        'shipping_city' => 'city', 'shipping_state' => 'state', 'shipping_zip_code' => 'zip_code',
        'shipping_country' => 'country', 'shipping_address_type' => 'address_type',
        'shipping_phone_number' => 'phone_number', 'ship_to_name' => 'ship_to_name',
        'arrival_date_code' => 'arrival_date_code', 'shipping_method_code' => 'shipping_method_code',
    );

    if (isset($recipient_columns[$field])) {
        return 'ship_tos.' . $recipient_columns[$field];
    }

    switch ($field) {
        case 'order_date':
            return pg_site_time_sql('orders.order_date', '%Y-%m-%d', $from, $to);

        case 'order_status':
            return 'orders.status';

        case 'payment_driver':
            return pg_payment_provider_listed('order_report_filters', array('field')) ? pg_payment_provider_sql() : '';

        case 'opt_in_status':
            return 'orders.opt_in';

        case 'tax_status':
            return 'orders.tax_exempt';

        case 'ip_address':
            return 'CASE WHEN (INET_NTOA(orders.ip_address) = "0.0.0.0") THEN "" ELSE INET_NTOA(orders.ip_address) END';

        case 'product_name':
            return 'order_items.product_name';
    }

    return '';
}

/**
 * The condition that a phone column holds the very number a filter was given,
 * however either is written. Both are cut into calling code and national part
 * (pg_phone_search_national()): the national parts are one, and so are the
 * codes where both numbers carry one. A number without a code is one with any
 * country's, but the national part inside a longer number is another number,
 * and a leading 0 is not dialled in North America.
 *
 * @param string $stripped pg_sms_number_sql()
 * @param string $value    the filter's value
 * @return string '' when the value is no phone number
 */
function pg_order_report_same_phone_sql($stripped, $value)
{
    $national = pg_phone_search_national($value);

    if ($national === '') {
        return '';
    }

    static $codes = array();

    if (!$codes) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/ad_conversions.php');

        // Code => what is dialled before the national part inside the country:
        // a 0, and the table's own where it names another (Russia's 8).
        foreach (pg_ad_conversion_calling_codes() as $entry) {
            $entry = explode('/', $entry, 2);
            $codes[$entry[0]] = (($entry[1] ?? '') === '') ? '0' : '0|' . $entry[1];
        }

        $codes['1'] = '1';
    }

    // What was typed before the national part: a calling code, a 0, or both.
    $typed = str_replace(pg_sms_number_separators(), '', trim((string) $value));
    $before = substr($typed, 0, -strlen($national));
    $code = (string) preg_replace('/^(?:\+|00)/', '', $before);

    if (!isset($codes[$code]) && (substr($code, -1) === '0')) {
        $code = (string) substr($code, 0, -1);
    }

    if (isset($codes[$code])) {
        return "(" . $stripped . " REGEXP '^(([+]|00)?" . $code . ")?(" . $codes[$code] . ")?" . $national . "$')";
    }

    // No code: any country's after + or 00, and the two known without them.
    $dialled = ($before === '0');
    $known = $codes;
    $bare = array('0');

    if ($dialled) {
        unset($known['1']);
    }

    if (preg_match('/^[1-9]\d{9}$/D', $national)) {
        $bare[] = '900?';

        if (!$dialled && ($national[0] > '1')) {
            $bare[] = '1';
        }
    }

    // Digits alone may be a whole number typed without its +.
    if (!$dialled) {
        $bare[] = '[+]|00';
    }

    return "(" . $stripped . " REGEXP '^(([+]|00)(" . implode('|', array_keys($known)) . ")0?|" . implode('|', $bare) . ")?" . $national . "$')";
}

/**
 * A phone filter's comparison: the value as typed, or the same number
 * written another way (pg_phone_search_national()). "Contains" looks for the
 * national part, "is equal to" for the very number
 * (pg_order_report_same_phone_sql()). The two negations ask that neither
 * matches. Any other column, a size comparison and a value that is
 * no phone number compare as prepare_sql_operation() does.
 *
 * @param string $operator  the filter's operator
 * @param string $column    the filter's column
 * @param string $operand_2 the value it is compared with
 * @return string
 */
function pg_order_report_compare_sql($operator, $column, $operand_2)
{
    $typed = prepare_sql_operation($operator, $column, $operand_2);

    if (!in_array($column, array('orders.billing_phone_number', 'ship_tos.phone_number'), true)) {
        return $typed;
    }

    $digits = pg_phone_search_national($operand_2);

    if ($digits === '') {
        return $typed;
    }

    $stripped = pg_sms_number_sql($column);

    switch ($operator) {
        case 'contains':
            return '(' . $typed . ' OR ' . prepare_sql_operation($operator, $stripped, $digits) . ')';

        case 'does not contain':
            return '(' . $typed . ' AND ' . prepare_sql_operation($operator, $stripped, $digits) . ')';

        case 'is equal to':
        case 'is not equal to':
            $same = pg_order_report_same_phone_sql('IFNULL(' . $stripped . ", '')", $operand_2);

            return '(' . $typed . (($operator === 'is equal to') ? ' OR ' : ' AND NOT ') . $same . ')';
    }

    return $typed;
}

/**
 * A filter's condition on its column (pg_order_report_filter_column()). A
 * column of the order's lines or recipients is read through the joined row,
 * so a comparison keeps an order when one of its lines or recipients
 * matches. "Does not contain" and "is not equal to" keep it only when none
 * matches: row by row, the order's other product passed and an order
 * holding the excluded product was listed. An order with no line or
 * recipient is read as one empty row, as the join reads it.
 *
 * @param string $column    the filter's column
 * @param string $operator  the filter's operator
 * @param string $operand_2 the value it is compared with
 * @return string
 */
function pg_order_report_filter_sql($column, $operator, $operand_2)
{
    $negations = array('does not contain' => 'contains', 'is not equal to' => 'is equal to');

    foreach (array('order_items', 'ship_tos') as $table) {
        if ((strpos($column, $table . '.') === 0) && isset($negations[$operator])) {
            return "NOT EXISTS (SELECT 1 FROM orders AS filter_order LEFT JOIN " . $table . " ON " . $table . ".order_id = filter_order.id"
                . " WHERE (filter_order.id = orders.id) AND (" . pg_order_report_compare_sql($negations[$operator], $column, $operand_2) . "))";
        }
    }

    return pg_order_report_compare_sql($operator, $column, $operand_2);
}

/**
 * The report's WHERE with the incomplete orders nobody put anything in left
 * out (pg_order_cart_lines_sql()), so the report counts the carts the Orders
 * list shows, whatever its own filters ask. Pure.
 *
 * @param string $where the WHERE of the filters and the period, '' for none
 * @return string
 */
function pg_order_report_where_carts($where)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cart.php');

    $where = rtrim((string) $where);

    return (($where === '') ? 'WHERE ' : $where . ' AND ') . pg_order_cart_lines_sql();
}

/**
 * The screen's date ranges with a newly saved report given the range of the
 * new report it was saved from. A new report keeps its range under index 0
 * and a saved one under its id, so without this the saved report opened on
 * the default range instead of the period that was on screen at Save. A
 * range already kept under the id is left alone. Pure.
 *
 * @param mixed $ranges the screen's session ranges, by report id (0: new)
 * @param int   $id     the id the report was saved under
 * @return array
 */
function pg_order_report_saved_range($ranges, $id)
{
    $ranges = is_array($ranges) ? $ranges : array();
    $id = (int) $id;

    if (($id > 0) && isset($ranges[0]) && is_array($ranges[0]) && !isset($ranges[$id])) {
        $ranges[$id] = $ranges[0];
    }

    return $ranges;
}

/**
 * The period a report opens on before one is picked: 31 calendar days
 * before the day of $now, to that day. All six parts come from the one
 * moment, so a page opened at midnight never mixes two days. Pure.
 *
 * @param int $now Unix timestamp
 * @return array start_month, start_day, start_year, stop_month, stop_day, stop_year
 */
function pg_order_report_default_range($now)
{
    $now = (int) $now;
    $start = pg_calendar_days_later(-31, $now);

    return array(
        'start_month' => date('m', $start),
        'start_day' => date('d', $start),
        'start_year' => date('Y', $start),
        'stop_month' => date('m', $now),
        'stop_day' => date('d', $now),
        'stop_year' => date('Y', $now),
    );
}

/**
 * Whether a "day(s) ago" count can be stored: a whole number from 0 up to
 * what the INT UNSIGNED column holds; empty means today. Pure.
 *
 * @param mixed $text the submitted count
 * @return bool
 */
function pg_order_report_days_ago_valid($text)
{
    if (!is_scalar($text)) {
        return false;
    }

    $text = trim((string) $text);

    if ($text === '') {
        return true;
    }

    return ctype_digit($text) && (strlen($text) <= 10) && ((float) $text <= 4294967295);
}

/**
 * The offers that changed the orders of a report, a row an order and offer:
 * the three marks pg_offer_usage_counts() (includes/fn/ecommerce.php) counts
 * an offer's uses by, so the report and the offer's limit read the same
 * orders. An order discount is on the order, a product discount or a gift on
 * its line, a shipping discount on its recipient. Pure.
 *
 * @param string $picked the SELECT of the report's order ids
 * @param string $active pg_order_item_active_sql()
 * @return string the query: order_id, offer_id
 */
function pg_order_report_offer_marks_sql($picked, $active)
{
    return "SELECT orders.id AS order_id, orders.discount_offer_id AS offer_id
        FROM orders
        WHERE (orders.discount_offer_id != 0) AND (orders.id IN (" . $picked . "))
        UNION
        SELECT order_items.order_id, order_items.offer_id
        FROM order_items
        WHERE (order_items.offer_id != 0)" . $active . " AND (order_items.order_id IN (" . $picked . "))
        UNION
        SELECT ship_tos.order_id, ship_tos.offer_id
        FROM ship_tos
        WHERE (ship_tos.offer_id != 0) AND (ship_tos.order_id IN (" . $picked . "))
        ORDER BY order_id, offer_id";
}

/**
 * The group values an order is filed under: one set, or with an "offer"
 * level one for each offer that changed it. An order no offer changed keeps
 * an empty value on that level. Pure.
 *
 * @param array $levels the summarize-by values, level 1 first
 * @param array $names  the row's group values, in the same order
 * @param array $offers the ids of the offers that changed the order
 * @return array a list of group values for each place the order stands in
 */
function pg_order_report_offer_paths(array $levels, array $names, array $offers)
{
    if (!in_array('offer', $levels, true)) {
        return array($names);
    }

    $paths = array();

    foreach ($offers ? $offers : array('') as $offer) {
        $path = $names;

        foreach (array_keys($levels, 'offer', true) as $level) {
            $path[$level] = (string) $offer;
        }

        $paths[] = $path;
    }

    return $paths;
}

/**
 * Files an order under its groups. Every group on the way counts it once,
 * also when it stands in several groups below, so an order of two offers is
 * one order of its year. The order itself is kept on the last level. Pure.
 *
 * @param array $results the groups so far, updated: key => pg_order_report_bucket()
 *                       with the next level in 'results'
 * @param array $index   pg_order_report_group_keys()'s index, updated
 * @param array $paths   the group values of each place the order stands in
 * @param array $order   pg_order_report_order()
 * @param mixed $kept    what the last level keeps of the order: null for the
 *                       order itself, false for nothing, else this value
 */
function pg_order_report_file(array &$results, array &$index, array $paths, array $order, $kept = null)
{
    $counted = array();

    foreach ($paths as $names) {
        $names = array_values($names);
        $last = count($names) - 1;
        $groups = &$results;
        $place = '';

        foreach (pg_order_report_group_keys($index, $names) as $level => $key) {
            $place .= '/' . $key;

            if (!isset($groups[$key])) {
                $groups[$key] = pg_order_report_bucket($names[$level]);
            }

            if (!isset($counted[$place])) {
                $counted[$place] = true;
                $groups[$key] = pg_order_report_add($groups[$key], $order);

                if (($level === $last) && ($kept !== false)) {
                    $groups[$key]['orders'][] = ($kept === null) ? $order : $kept;
                }
            }

            if ($level < $last) {
                if (!isset($groups[$key]['results'])) {
                    $groups[$key]['results'] = array();
                }

                $groups = &$groups[$key]['results'];
            }
        }

        unset($groups);
    }
}

/**
 * The names of the offers of a report, by id; '' is the orders no offer
 * changed. An offer is named as All Offers names it, by its code; two offers
 * of one code add their message or number, and an offer deleted since is
 * named by its number.
 *
 * @param array $ids  the ids the report holds
 * @param array $rows the offers' rows: id, code, description
 * @return array id => name
 */
function pg_order_report_offer_names(array $ids, array $rows)
{
    $names = array('' => lang('No offer applied'));
    $offers = array();
    $uses = array();

    foreach ($rows as $row) {
        $name = trim((string) $row['code']);
        $message = trim((string) $row['description']);

        if ($name === '') {
            $name = $message;
            $message = '';
        }

        $offers[(string) $row['id']] = array($name, $message);
        $uses[mb_strtolower($name)] = ($uses[mb_strtolower($name)] ?? 0) + 1;
    }

    foreach ($ids as $id) {
        $id = (string) $id;

        if ($id === '') {
            continue;
        }

        if (!isset($offers[$id])) {
            $names[$id] = lang(array('string' => 'Deleted offer ({var:1})', 'vars' => $id));
            continue;
        }

        list($name, $message) = $offers[$id];

        if ($name === '') {
            $name = lang('Offer') . ' (' . $id . ')';
        } elseif ($uses[mb_strtolower($name)] > 1) {
            $name .= ' (' . (($message !== '') ? $message : $id) . ')';
        }

        $names[$id] = $name;
    }

    return $names;
}

/**
 * The groups with their offer levels named and in the order of those names,
 * the orders without an offer last; the query cannot sort them, as it reads
 * an order once. Pure.
 *
 * @param array $groups pg_order_report_file()'s groups
 * @param array $levels the summarize-by values from this level on
 * @param array $names  pg_order_report_offer_names()
 * @return array
 */
function pg_order_report_name_offers(array $groups, array $levels, array $names)
{
    if (!in_array('offer', $levels, true)) {
        return $groups;
    }

    $level = array_shift($levels);

    foreach ($groups as $key => $group) {
        if (isset($group['results'])) {
            $groups[$key]['results'] = pg_order_report_name_offers($group['results'], $levels, $names);
        }
    }

    if ($level !== 'offer') {
        return $groups;
    }

    uasort($groups, function ($a, $b) use ($names) {
        if (($a['name'] === '') || ($b['name'] === '')) {
            return (int) ($a['name'] === '') - (int) ($b['name'] === '');
        }

        return strnatcmp(mb_strtolower($names[$a['name']] ?? ''), mb_strtolower($names[$b['name']] ?? ''));
    });

    foreach ($groups as $key => $group) {
        $groups[$key]['name'] = $names[$group['name']] ?? $group['name'];
    }

    return $groups;
}

/**
 * The levels of a report its table cannot store. The columns are ENUMs, and
 * an ENUM takes a value it does not list as '' without an error: the report
 * would be saved without the level. Pure.
 *
 * @param array $levels level number => summarize-by value ('' for none)
 * @param array $types  level number => the column's type, '' when unread
 * @return array the level numbers refused
 */
function pg_report_levels_refused(array $levels, array $types)
{
    $refused = array();

    foreach ($levels as $number => $level) {
        if ((string) $level === '') {
            continue;
        }

        $type = (string) ($types[$number] ?? '');

        if (($type === '') || ((stripos($type, 'enum(') === 0) && (stripos($type, "'" . str_replace("'", "''", (string) $level) . "'") === false))) {
            $refused[] = $number;
        }
    }

    return $refused;
}

/**
 * Marks an error on each level of a posted report its table cannot store, so
 * the save is refused. A level the screen knows stays in the form and is
 * shown; any other value is dropped, as no report can be drawn by it.
 *
 * @param liveform $liveform the report's form
 * @param string   $table    order_reports or visitor_reports
 * @param callable $column   the screen's get_summarize_by_column()
 */
function pg_report_levels_mark_refused($liveform, $table, $column)
{
    $levels = array();
    $types = array();

    for ($number = 1; $number <= 3; $number++) {
        $levels[$number] = (string) $liveform->get_field_value('summarize_by_' . $number);
        $types[$number] = ($levels[$number] === '') ? '' : pg_schema_column_type($table, 'summarize_by_' . $number);
    }

    foreach (pg_report_levels_refused($levels, $types) as $number) {
        if ((string) $column($levels[$number]) === '') {
            $liveform->assign_field_value('summarize_by_' . $number, '');
            $liveform->mark_error('summarize_by_' . $number, lang('Please select what to summarize by from the list.'));
        } else {
            $liveform->mark_error('summarize_by_' . $number, lang(array('string' => 'The report was not saved: the database of this site cannot store the choice of level {var:1} under "Summarize by" yet. Its results are shown below; to save it, choose another one.', 'vars' => $number)));
        }
    }
}
