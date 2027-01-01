<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The amount column of the orders list (view_orders.php).
 *
 * orders.total is written when the order is placed (submit_order()), so a
 * cart that never reached the payment step reads 0 there. The list shows
 * such an incomplete order with the sum of its cart lines instead, drawn
 * apart from a charged total: it is what the cart holds, not money taken.
 * The filter totals and the chart keep adding orders.total only.
 *
 * The Customer, Payment, Shipping and Items columns: the page's rows are
 * read once per column (the first line of each order, the lines with their
 * address, the parcels) and the payment and shipping pills come from View
 * Order's own function (pg_order_view_states()).
 *
 * Also the tax of one order line for the orders CSV exports, the
 * discount of each line of the Paraşüt export, and the list's Summary (the
 * best sellers and the payment methods opened under the figure strip).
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

// Which card orders wait for the store to charge them; every reader of the
// payment state asks it.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/card_charge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_sale.php');

/**
 * The columns a contact's orders list reads (view_orders_for_contact.php):
 * what its status and amount cells need. The Awaiting Payment pill reads
 * transaction_id too: a card payment the service left pending ("pi_" id,
 * paid_at 0) waits for its money as a bank transfer does
 * (pg_order_awaiting_payment()). Pure.
 *
 * @param bool $charged_ready    pg_order_charged_ready()
 * @param bool $paid_at_exists   pg_schema_has('orders', 'paid_at')
 * @param bool $gift_short_ready pg_order_gift_card_short_ready()
 * @return string the select list
 */
function pg_order_contact_list_columns_sql($charged_ready, $paid_at_exists, $gift_short_ready)
{
    return "id, order_number, total, order_date, status, type, payment_method, transaction_id, parasut_exported, parasut_invoice_id"
        . ($charged_ready ? ", charged_currency, charged_rate" : "")
        . ($paid_at_exists ? ", paid_at, " . pg_order_gift_card_short_select_sql('orders', (bool) $gift_short_ready) : "");
}

/**
 * The positive order ids among those given, each once, as integers.
 *
 * @param mixed $order_ids
 * @return array id => id
 */
function pg_order_list_ids($order_ids)
{
    $ids = array();

    foreach ((array) $order_ids as $order_id) {
        $order_id = (int) $order_id;

        if ($order_id > 0) {
            $ids[$order_id] = $order_id;
        }
    }

    return $ids;
}

/**
 * The query that sums the cart lines of the given orders, one row per order
 * (order_id, cart_total in minor units). Lines saved for later are left out,
 * as the cart's own subtotal leaves them out. The price may be negative and
 * the quantity is unsigned, so the quantity is cast before the product.
 *
 * @param array  $order_ids order ids; anything but a positive integer is dropped
 * @param string $active_sql pg_order_item_active_sql() of the caller
 * @return string '' when no id is left
 */
function pg_order_list_cart_totals_sql($order_ids, $active_sql = '')
{
    $ids = pg_order_list_ids($order_ids);

    if (!$ids) {
        return '';
    }

    return "SELECT
            order_items.order_id,
            SUM(order_items.price * CAST(order_items.quantity AS signed)) AS cart_total
        FROM order_items
        WHERE
            (order_items.order_id IN (" . implode(', ', $ids) . "))" . $active_sql . "
        GROUP BY order_items.order_id";
}

/**
 * The cart totals of the incomplete orders among a page of the orders list.
 *
 * @param array $rows the list's rows (id, status)
 * @return array order id => cart total in minor units
 */
function pg_order_list_cart_totals($rows)
{
    $ids = array();

    foreach ((array) $rows as $row) {
        if (($row['status'] ?? '') === 'incomplete') {
            $ids[] = $row['id'];
        }
    }

    $query = pg_order_list_cart_totals_sql($ids, pg_order_item_active_sql());

    if ($query === '') {
        return array();
    }

    $totals = array();
    $result = db_q($query);

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $totals[(int) $row['order_id']] = (int) $row['cart_total'];
        }
    }

    return $totals;
}

/**
 * The amount cell's content: the charged total, or for an incomplete order
 * with lines in its cart the cart's total, muted and titled so it does not
 * read as money taken. An order kept in another currency than the base
 * prints in it (pg_order_money()).
 *
 * @param string   $status     orders.status
 * @param int      $total      orders.total in minor units
 * @param int|null $cart_total the cart's total in minor units, null when unknown
 * @param array    $order      charged_currency; array() for an order in base
 * @return string HTML
 */
function pg_order_list_amount_html($status, $total, $cart_total = null, $order = array())
{
    $own = (pg_order_display_for((array) $order, defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '', array()) !== null);
    $money = function ($minor) use ($own, $order) {
        return $own ? h(pg_order_money((array) $order, (int) $minor)) : prepare_amount((int) $minor / 100);
    };

    if (pg_order_list_shows_cart_total($status, $total, $cart_total)) {
        return '<span class="fg-secondary fst-italic" title="' . h(lang('Cart total')) . '">' . $money($cart_total) . '</span>';
    }

    return $money($total);
}

/**
 * Whether the amount cell shows the cart's total instead of the order's: an
 * incomplete order with no total yet and a known cart total.
 *
 * @param string   $status     orders.status
 * @param int      $total      orders.total in minor units
 * @param int|null $cart_total the cart's total in minor units, null when unknown
 * @return bool
 */
function pg_order_list_shows_cart_total($status, $total, $cart_total)
{
    return ($status === 'incomplete') && ((int) $total === 0) && ($cart_total !== null);
}

/**
 * The amount the cell shows, in minor units: the order's total, or the
 * cart's total where the cell shows that (pg_order_list_amount_html()).
 *
 * @param string   $status
 * @param int      $total
 * @param int|null $cart_total
 * @return int
 */
function pg_order_list_amount_minor($status, $total, $cart_total = null)
{
    return pg_order_list_shows_cart_total($status, $total, $cart_total) ? (int) $cart_total : (int) $total;
}

/**
 * Whether every order of a list is kept in the base currency, so its
 * amounts may be written to "Export this view to Excel" as numbers that add
 * up. One order in another currency (a market's, a marketplace's) keeps the
 * whole column as the shown text, the currency beside each figure.
 *
 * @param array  $orders the list's order rows, with charged_currency where
 *                       the column exists
 * @param string $base   BASE_CURRENCY_CODE
 * @return bool
 */
function pg_order_list_one_currency(array $orders, $base)
{
    foreach ($orders as $order) {
        if (pg_order_display_for((array) $order, $base, array()) !== null) {
            return false;
        }
    }

    return true;
}

/**
 * The tax of one order line in minor units, as the order's tax counted it.
 * Checkout writes the line's tax to tax_total and 0 to the old per-unit tax
 * column; a marketplace import writes only the per-unit tax, and its order
 * tax is that tax times the quantity. So tax_total is taken when it is set,
 * else the unit tax for each unit.
 *
 * @param int|string|null $tax_total order_items.tax_total
 * @param int|string|null $unit_tax order_items.tax
 * @param int|string|null $quantity order_items.quantity
 * @return int
 */
function pg_order_item_line_tax($tax_total, $unit_tax, $quantity)
{
    $tax_total = (int) round((float) $tax_total);

    if ($tax_total !== 0) {
        return $tax_total;
    }

    return (int) round((float) $unit_tax * (float) $quantity);
}

/**
 * The tax of one order line for the orders CSV exports, in minor units: its
 * own tax (pg_order_item_line_tax()) less its share of the order discount,
 * so the lines of an order add up to orders.tax (pg_order_line_charged_taxes()).
 *
 * The order's lines are read whole on the first call for it, not from the
 * export's own rows: a product filter can leave some of them out of the
 * export, and the discount is shared over all of them. Only the last order
 * read is kept, as the exports go through the lines order by order. A
 * donation takes no share of it (pg_order_discount_order_lines()). A
 * recurring line not charged with the order (pg_order_line_charged_today())
 * keeps its own tax.
 *
 * @param int|string $order_id
 * @param int|string $item_id
 * @return int
 */
function pg_order_export_line_tax($order_id, $item_id)
{
    static $cache = array('order_id' => 0, 'taxes' => array());

    $order_id = (int) $order_id;
    $item_id = (int) $item_id;

    if ($cache['order_id'] !== $order_id) {
        $cache = array('order_id' => $order_id, 'taxes' => array());

        $order = db_item("SELECT id, status, discount, tax, order_date" . (pg_schema_has('orders', 'charged_currency') ? ", charged_currency" : "") . (pg_schema_has('orders', 'prices_include_tax') ? ", prices_include_tax" : "") . " FROM orders WHERE id = '" . $order_id . "'");
        $with_rate = pg_schema_has('order_items', 'tax_rate');
        $order_day = date('Y-m-d', (int) ($order['order_date'] ?? 0));
        $clearcommerce = defined('ECOMMERCE_CREDIT_DEBIT_CARD') && (ECOMMERCE_CREDIT_DEBIT_CARD == true)
            && defined('ECOMMERCE_PAYMENT_GATEWAY') && (ECOMMERCE_PAYMENT_GATEWAY == 'ClearCommerce');
        $donations = pg_order_donation_items($order_id);
        $lines = array();

        foreach ((array) db_items(
            "SELECT id, price, quantity, tax, tax_total, recurring_payment_period, recurring_start_date" . ($with_rate ? ", tax_rate" : "") . "
             FROM order_items
             WHERE order_id = '" . $order_id . "'" . pg_order_item_active_sql() . "
             ORDER BY id") as $item) {
            $lines[(int) $item['id']] = array(
                'amount' => (int) $item['price'] * max(1, (int) $item['quantity']),
                'rate' => $with_rate ? $item['tax_rate'] : null,
                'tax' => pg_order_item_line_tax($item['tax_total'], $item['tax'], $item['quantity']),
                'donation' => isset($donations[(int) $item['id']]),
                'alone' => !pg_order_line_charged_today((string) $item['recurring_payment_period'] !== '', $item['recurring_start_date'], 0, $order_day, $clearcommerce),
            );
        }

        $cache['taxes'] = is_array($order)
            ? pg_order_line_charged_taxes(pg_order_discount_order_lines($lines, $order_id), (int) $order['discount'], (int) $order['tax'],
                pg_currency_minor_step(pg_order_amount_currency($order, defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '')), $order['prices_include_tax'] ?? 0)
            : array_map(function ($line) { return $line['tax']; }, $lines);
    }

    return (int) ($cache['taxes'][$item_id] ?? 0);
}

/**
 * Whether an order may go into the Paraşüt export of the orders list: only a
 * completed or exported order is a sale. A cancelled order or an open cart
 * would reach the accountant as a sales invoice with no customer.
 *
 * @param string $status orders.status
 * @return bool
 */
function pg_order_parasut_exportable($status)
{
    return in_array((string) $status, array('complete', 'exported'), true);
}

/**
 * The ADRES cell of the Paraşüt contacts sheet: the two billing address
 * lines and the postal code, a space between each, empty parts left out.
 *
 * @param mixed $line_1
 * @param mixed $line_2
 * @param mixed $zip_code
 * @return string
 */
function pg_order_parasut_address($line_1, $line_2, $zip_code)
{
    $parts = array();

    foreach (array($line_1, $line_2, $zip_code) as $part) {
        $part = trim((string) $part);

        if ($part !== '') {
            $parts[] = $part;
        }
    }

    return implode(' ', $parts);
}

/**
 * The product VAT rate typed in the Paraşüt export dialog, as a percentage.
 * Empty means 0; anything that is not a number from 0 to 100 is refused.
 *
 * @param mixed $raw the posted value
 * @return float|null null when refused
 */
function pg_order_parasut_tax_rate($raw)
{
    $raw = str_replace(',', '.', trim((string) $raw));

    if ($raw === '') {
        return 0.0;
    }

    if (!is_numeric($raw)) {
        return null;
    }

    $rate = (float) $raw;

    if (($rate < 0) || ($rate > 100)) {
        return null;
    }

    return $rate;
}

/**
 * The İNDİRİM TUTARI (discount, column Q) of each product line of an order in
 * the Paraşüt export: the order discount (orders.discount) spread over the
 * lines by their value (unit price x quantity) with pg_tax_spread(), so the
 * shares add up to the discount and the remainder goes by largest remainder.
 * A line of no value or below zero takes none, and no line takes more than
 * its value: Paraşüt refuses a line below zero. The gift card is a means of
 * payment, not a discount, and is not passed in.
 *
 * @param int   $discount    orders.discount, minor units
 * @param array $line_totals key => the line's value in minor units
 * @return array key => the line's discount in minor units
 */
function pg_order_parasut_line_discounts($discount, $line_totals)
{
    $shares = array();
    $weights = array();

    foreach ((array) $line_totals as $key => $total) {
        $shares[$key] = 0;

        if ((int) $total > 0) {
            $weights[$key] = (int) $total;
        }
    }

    $discount = min((int) $discount, array_sum($weights));

    if (($discount <= 0) || empty($weights)) {
        return $shares;
    }

    foreach (pg_tax_spread($discount, $weights) as $key => $share) {
        $shares[$key] = $share;
    }

    return $shares;
}

/**
 * How an order's amounts go into the Paraşüt export. The workbook reads an
 * invoice with no DÖVİZ CİNSİ (column D) as lira, and names USD, EUR and GBP
 * with the rate in DÖVİZ KURU (column E). An order charged in one of the
 * three on a lira store keeps its amounts and names its currency; one in any
 * other currency than the base has its amounts put in base at its own rate.
 * An order in the base currency goes as it is. Pure.
 *
 * @param array  $order charged_currency, charged_rate
 * @param string $base  BASE_CURRENCY_CODE
 * @return array currency (column D, '' for none), rate (column E, 0.0 for
 *               none), factor (what each amount is multiplied by)
 */
function pg_order_parasut_currency($order, $base)
{
    $base = pg_order_currency_code($base);
    $code = pg_order_amount_currency($order, $base);
    $rate = (float) ($order['charged_rate'] ?? 0);

    if (($code === $base) || ($code === '') || ($rate <= 0)) {
        // With no rate known the currency is still named, so Paraşüt asks
        // for the rate instead of taking the amounts as lira.
        $named = ($code !== $base) && in_array($code, array('USD', 'EUR', 'GBP'), true);

        return array('currency' => $named ? $code : '', 'rate' => 0.0, 'factor' => 1.0);
    }

    if (($base === 'TRY') && in_array($code, array('USD', 'EUR', 'GBP'), true)) {
        return array('currency' => $code, 'rate' => $rate, 'factor' => 1.0);
    }

    return array('currency' => '', 'rate' => 0.0, 'factor' => $rate);
}

/**
 * The card number cell of the orders CSV exports. The '#' keeps a number from
 * being read as a number by a spreadsheet; an order without one gets an
 * empty cell.
 *
 * @param string $card_number the masked or decrypted number
 * @return string
 */
function pg_order_export_card_cell($card_number)
{
    $card_number = (string) $card_number;

    return ($card_number === '') ? '' : '#' . $card_number;
}

/**
 * A date cell of the orders CSV exports in the site's date format; an empty
 * date ('0000-00-00') gets an empty cell instead of '0/0/0000'.
 *
 * @param string $date a DATE column value
 * @return string
 */
function pg_order_export_date_cell($date)
{
    $date = trim((string) $date);

    if (($date === '') || ($date === '0000-00-00')) {
        return '';
    }

    return prepare_form_data_for_output($date, 'date');
}

/**
 * The exact country a sales map link opened the orders list on, kept while the
 * Country filter still names that country: the link sends the stored name with
 * its code, and a person who edits or clears the field gets the free-text
 * filter (part of a name) back. '' when there is no exact country.
 *
 * @param string   $code    the billing_country_code request value
 * @param string   $text    the Country filter's text
 * @param callable $resolve stored country text => ISO code (pg_sales_map_country_code)
 * @return string code or ''
 */
function pg_order_country_exact_code($code, $text, callable $resolve)
{
    $code = strtoupper(trim((string) $code));

    if (($code === '') || (trim((string) $text) === '')) {
        return '';
    }

    return (strtoupper((string) $resolve(trim((string) $text))) === $code) ? $code : '';
}

/**
 * The values of a country column that mean one country: its code, and every
 * stored spelling that resolves to it (an imported order may carry "Niger"
 * instead of "NE"). Matched exactly, so Niger never takes Nigeria's orders.
 *
 * @param string   $code    the ISO code
 * @param array    $stored  the distinct values of the column
 * @param callable $resolve stored country text => ISO code
 * @return array values, the code first
 */
function pg_order_country_spellings($code, array $stored, callable $resolve)
{
    $code = strtoupper(trim((string) $code));
    $spellings = array($code);

    foreach ($stored as $value) {
        $value = (string) $value;

        if (($value !== '') && !in_array($value, $spellings, true) && (strtoupper((string) $resolve($value)) === $code)) {
            $spellings[] = $value;
        }
    }

    return $spellings;
}

/**
 * The states of orders with no country that the Sales map credits to one
 * country (pg_sales_map_country_code() places an empty country by a province
 * of a country it has a region map for), so that country's link lists them.
 *
 * @param string   $code    the ISO code
 * @param array    $states  the distinct billing_state values of orders with no country
 * @param callable $resolve (country text, state) => ISO code
 * @return array states
 */
function pg_order_country_empty_states($code, array $states, callable $resolve)
{
    $code = strtoupper(trim((string) $code));
    $found = array();

    foreach ($states as $state) {
        $state = (string) $state;

        if (($state !== '') && !in_array($state, $found, true) && (strtoupper((string) $resolve('', $state)) === $code)) {
            $found[] = $state;
        }
    }

    return $found;
}

/**
 * The condition for one exact billing country from its stored spellings and
 * the states of its orders with no country.
 *
 * @param array $spellings pg_order_country_spellings()
 * @param array $states    pg_order_country_empty_states()
 * @return string ' AND (...)'
 */
function pg_order_billing_country_exact_where(array $spellings, array $states)
{
    $in = "orders.billing_country IN ('" . implode("', '", array_map('escape', $spellings)) . "')";

    if (empty($states)) {
        return " AND (" . $in . ")";
    }

    return " AND ((" . $in . ") OR ((orders.billing_country = '') AND (orders.billing_state IN ('" . implode("', '", array_map('escape', $states)) . "'))))";
}

/**
 * The orders list's condition for one exact billing country
 * (pg_order_country_spellings() over the stored values of orders.billing_country,
 * and the orders with no country the Sales map credits to it).
 *
 * @param string $code the ISO code
 * @return string ' AND (...)'
 */
function pg_order_billing_country_exact_sql($code)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/sales_map.php');

    $stored = array_column((array) db_items("SELECT DISTINCT billing_country FROM orders"), 'billing_country');
    $spellings = pg_order_country_spellings($code, $stored, 'pg_sales_map_country_code');
    $states = array_column((array) db_items("SELECT DISTINCT billing_state FROM orders WHERE billing_country = ''"), 'billing_state');

    return pg_order_billing_country_exact_where($spellings, pg_order_country_empty_states($code, $states, 'pg_sales_map_country_code'));
}

/**
 * The country codes whose name, as the panel shows it, contains the text of
 * the orders list's Country filter ("Türkiye" finds TR on a Turkish panel,
 * while countries.name holds "Turkey"). Case is ignored.
 *
 * @param string $term   the filter text
 * @param array  $labels countries.code => the name in the panel's language
 * @return array codes
 */
function pg_order_country_codes_by_label($term, array $labels)
{
    $term = pg_order_country_fold($term);

    if ($term === '') {
        return array();
    }

    $codes = array();

    foreach ($labels as $code => $label) {
        if (mb_strpos(pg_order_country_fold($label), $term) !== false) {
            $codes[] = (string) $code;
        }
    }

    return $codes;
}

/**
 * Text folded for the country filter's match: trimmed and lower case, the
 * Turkish dotted and dotless I folded alike ("TÜRKİYE", "türkiye").
 *
 * @param string $text
 * @return string
 */
function pg_order_country_fold($text)
{
    $text = str_replace(array('İ', 'I', 'ı'), 'i', trim((string) $text));

    return mb_strtolower($text, 'UTF-8');
}

/**
 * The SQL condition that adds the codes of the countries whose shown name
 * matches the filter text (pg_order_country_codes_by_label()) to a Country
 * filter of the orders list, read from the site's countries table once per
 * request; '' when no name matches.
 *
 * @param string $column the column holding the stored code, e.g. orders.billing_country
 * @param string $term   the filter text
 * @return string ' OR (column IN (...))' or ''
 */
function pg_order_country_filter_sql($column, $term)
{
    static $labels = null;

    if ($labels === null) {
        $labels = array();

        foreach ((array) db_items("SELECT code, name FROM countries") as $row) {
            $code = strtoupper(trim((string) $row['code']));

            if ($code !== '') {
                $labels[$code] = pg_geo_country_label($row['name'], $code);
            }
        }
    }

    $codes = pg_order_country_codes_by_label($term, $labels);

    if (empty($codes)) {
        return '';
    }

    return " OR (" . $column . " IN ('" . implode("', '", array_map('escape', $codes)) . "'))";
}

/**
 * The join that names an address's state for the orders list's State
 * filters. A state code is unique only inside its country (state_form.php),
 * so the states row is matched by code within the address's own country:
 * matched by code alone, a code two countries share (WA in the United States
 * and Australia) repeated the order in the CSV exports and let one country's
 * state name find another country's orders. The country is read by a
 * subquery, never joined, so no row is repeated.
 *
 * @param string $alias          the states alias, e.g. billing_states
 * @param string $state_column   the column holding the stored state code
 * @param string $country_column the column holding the stored country code
 * @return string ' LEFT JOIN states AS ...'
 */
function pg_order_list_state_join($alias, $state_column, $country_column)
{
    return " LEFT JOIN states AS " . $alias
        . " ON " . $alias . ".code = " . $state_column
        . " AND " . $alias . ".country_id IN (SELECT " . $alias . "_country.id FROM countries AS " . $alias . "_country WHERE " . $alias . "_country.code = " . $country_column . ")";
}

/**
 * The rows of one Summary part of the orders list, each with the length of
 * its bar: the largest value draws the whole track, the others in proportion,
 * and a value above zero keeps at least a sliver so it is never drawn empty.
 *
 * @param array $rows each array('label' => string, 'value' => number)
 * @return array the same rows with 'share' (0..100, integer) added
 */
function pg_order_list_summary_bars(array $rows)
{
    $max = 0.0;

    foreach ($rows as $row) {
        $max = max($max, (float) ($row['value'] ?? 0));
    }

    $bars = array();

    foreach ($rows as $row) {
        $value = (float) ($row['value'] ?? 0);
        $share = ($max > 0 && $value > 0) ? max(2, (int) round($value / $max * 100)) : 0;
        $bars[] = array('label' => (string) ($row['label'] ?? ''), 'value' => $value, 'share' => $share);
    }

    return $bars;
}

/**
 * One part of the orders list's Summary: its title and a row per entry with
 * the name, the bar and the figure. The figure is printed as text, so the
 * bar adds nothing a screen reader misses and is hidden from it.
 *
 * @param string $title the part's title, plain text
 * @param array  $rows  pg_order_list_summary_bars() rows
 * @param string $empty the sentence shown when there is no row, plain text
 * @return string HTML
 */
function pg_order_list_summary_part_html($title, array $rows, $empty)
{
    $id = 'pg_orders_summary_' . substr(md5($title), 0, 8);
    $html = '<div class="pg-orders-summary-part"><h3 class="pg-group-label" id="' . $id . '">' . h($title) . '</h3>';

    if (!$rows) {
        return $html . '<p class="pg-figure-note">' . h($empty) . '</p></div>';
    }

    $html .= '<ul class="pg-orders-summary-bars" aria-labelledby="' . $id . '">';

    foreach ($rows as $row) {
        $html .= '<li>'
            . '<span class="pg-orders-summary-name" title="' . h($row['label']) . '">' . h($row['label']) . '</span>'
            . '<span class="pg-orders-summary-track" aria-hidden="true"><i style="width: ' . (int) $row['share'] . '%"></i></span>'
            . '<b class="pg-orders-summary-value">' . h(pg_format_number($row['value'], 0)) . '</b>'
            . '</li>';
    }

    return $html . '</ul></div>';
}

/**
 * The orders list's Summary, opened under the figure strip: the five best
 * sellers by quantity and the orders by payment method, over the orders the
 * list shows. view_orders.php?summary=1 answers with it when Summary opens.
 *
 * @param array $top      array('label', 'value') rows, best first
 * @param array $payments array('label', 'value') rows, most first
 * @return string HTML
 */
function pg_order_list_summary_html(array $top, array $payments)
{
    $empty = lang('No orders in this range.');

    return '<div class="pg-orders-summary-grid">'
        . pg_order_list_summary_part_html(lang('Top 5 products'), pg_order_list_summary_bars($top), $empty)
        . pg_order_list_summary_part_html(lang('Payment methods'), pg_order_list_summary_bars($payments), $empty)
        . '</div>';
}

/**
 * The Customer cell's text: the billing first and last name, else the
 * billing company, else the order's contact. A cart has no billing name
 * before the checkout's billing step, but a signed-in shopper's cart, and
 * every cart the abandoned-order mail goes to, holds a contact. Plain text,
 * not escaped.
 *
 * @param mixed $first_name         orders.billing_first_name
 * @param mixed $last_name          orders.billing_last_name
 * @param mixed $company            orders.billing_company
 * @param mixed $contact_first_name contacts.first_name of orders.contact_id
 * @param mixed $contact_last_name  contacts.last_name of orders.contact_id
 * @param mixed $country            orders.billing_country
 * @return string
 */
function pg_order_list_customer_text($first_name, $last_name, $company, $contact_first_name = '', $contact_last_name = '', $country = '')
{
    $name = pg_person_name($first_name, $last_name, $country);

    if ($name !== '') {
        return $name;
    }

    if (trim((string) $company) !== '') {
        return trim((string) $company);
    }

    return pg_person_name($contact_first_name, $contact_last_name, $country);
}

/**
 * The query that reads the first line of each order and how many lines it
 * has (order_id, product_name, line_count). product_name is the name people
 * know (pg_order_line_name_sql()), as Summary reads it: order_items keeps
 * the SKU there, which a deleted product falls back to. Lines saved for
 * later are left out, as the cart and the order leave them out.
 *
 * @param array  $order_ids  order ids; anything but a positive integer is dropped
 * @param string $active_sql pg_order_item_active_sql() of the caller
 * @return string '' when no id is left
 */
function pg_order_list_items_sql($order_ids, $active_sql = '')
{
    $ids = pg_order_list_ids($order_ids);

    if (!$ids) {
        return '';
    }

    return "SELECT
            first_line.order_id,
            " . pg_order_line_name_sql() . " AS product_name,
            first_line.line_count
        FROM (
            SELECT
                order_items.order_id,
                MIN(order_items.id) AS first_id,
                COUNT(*) AS line_count
            FROM order_items
            WHERE
                (order_items.order_id IN (" . implode(', ', $ids) . "))" . $active_sql . "
            GROUP BY order_items.order_id
        ) AS first_line
        INNER JOIN order_items ON order_items.id = first_line.first_id
        LEFT JOIN products ON products.id = order_items.product_id";
}

/**
 * The query that reads every line with an address of the given orders,
 * with its address's dates, as View Order reads its addresses: from the
 * lines, so an address no line points to is not one of the order's.
 *
 * @param array $order_ids
 * @return string '' when no id is left
 */
function pg_order_list_ship_lines_sql($order_ids)
{
    $ids = pg_order_list_ids($order_ids);

    if (!$ids) {
        return '';
    }

    return "SELECT
            order_items.id,
            order_items.order_id,
            order_items.ship_to_id,
            order_items.quantity,
            order_items.show_shipped_quantity,
            order_items.shipped_quantity,
            ship_tos.ship_date,
            ship_tos.delivery_date
        FROM order_items
        LEFT JOIN ship_tos ON order_items.ship_to_id = ship_tos.id
        WHERE
            (order_items.order_id IN (" . implode(', ', $ids) . "))
            AND (order_items.ship_to_id > 0)
        ORDER BY order_items.ship_to_id ASC, order_items.id ASC";
}

/**
 * The query that reads the parcels of the given orders (ship_to_id, number,
 * status, source, delivered_at).
 *
 * @param array $order_ids
 * @param bool  $status_ready pg_shipment_rows_ready(): the status column exists
 * @return string '' when no id is left
 */
function pg_order_list_parcels_sql($order_ids, $status_ready)
{
    $ids = pg_order_list_ids($order_ids);

    if (!$ids) {
        return '';
    }

    return "SELECT
            ship_to_id,
            number,
            " . ($status_ready ? 'status, status_at, source, shipped_at, delivered_at' : "'' AS status, 0 AS status_at, '' AS source, 0 AS shipped_at, 0 AS delivered_at") . "
        FROM shipping_tracking_numbers
        WHERE order_id IN (" . implode(', ', $ids) . ")
        ORDER BY ship_to_id ASC, id ASC";
}

/**
 * The addresses of each order as pg_order_view_states() takes them, built
 * from the rows of pg_order_list_ship_lines_sql() and
 * pg_order_list_parcels_sql(). A parcel without a number is left out; the
 * others are the pill's words (pg_shipment_pill_word()), as on View Order.
 *
 * @param array $lines   rows of the lines query
 * @param array $parcels rows of the parcels query
 * @return array order id => ship_to_id => ship_date, delivery_date, lines, parcels
 */
function pg_order_list_addresses(array $lines, array $parcels)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

    $orders = array();
    $owner = array();

    foreach ($lines as $line) {
        $order_id = (int) ($line['order_id'] ?? 0);
        $ship_to_id = (int) ($line['ship_to_id'] ?? 0);

        if (($order_id <= 0) || ($ship_to_id <= 0)) {
            continue;
        }

        if (!isset($orders[$order_id][$ship_to_id])) {
            $orders[$order_id][$ship_to_id] = array(
                'ship_date' => (string) ($line['ship_date'] ?? ''),
                'delivery_date' => (string) ($line['delivery_date'] ?? ''),
                'lines' => array(),
                'parcels' => array(),
            );
            $owner[$ship_to_id] = $order_id;
        }

        $orders[$order_id][$ship_to_id]['lines'][] = array(
            'id' => (int) ($line['id'] ?? 0),
            'quantity' => (int) ($line['quantity'] ?? 0),
            'show_shipped_quantity' => (int) ($line['show_shipped_quantity'] ?? 0),
            'shipped_quantity' => (int) ($line['shipped_quantity'] ?? 0),
        );
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_returned.php');
    $of_address = array();

    foreach ($parcels as $parcel) {
        if (trim((string) ($parcel['number'] ?? '')) !== '') {
            $of_address[(int) ($parcel['ship_to_id'] ?? 0)][] = $parcel;
        }
    }

    foreach ($parcels as $parcel) {
        $ship_to_id = (int) ($parcel['ship_to_id'] ?? 0);

        if (!isset($owner[$ship_to_id]) || (trim((string) ($parcel['number'] ?? '')) === '')
            || pg_shipment_made_good($parcel, $of_address[$ship_to_id])) {
            continue;
        }

        $orders[$owner[$ship_to_id]][$ship_to_id]['parcels'][] = pg_shipment_pill_word($parcel);
    }

    return $orders;
}

/**
 * The addresses of each order as pg_order_view_states() takes them, their
 * lines with the units money went back for (pg_orders_units_refunded()).
 *
 * @param array $orders order id => ship_to_id => address with lines (id)
 * @return array the same, the lines that have some with refunded and returned
 */
function pg_order_addresses_refunded(array $orders)
{
    if (!$orders) {
        return $orders;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

    foreach (pg_orders_units_refunded(array_keys($orders)) as $order_id => $units) {
        $orders[$order_id] = pg_order_addresses_units($orders[$order_id] ?? array(), $units);
    }

    return $orders;
}

/**
 * pg_order_addresses_refunded() of one order. Pure.
 *
 * @param array $addresses ship_to_id => address with lines (id)
 * @param array $units     line id => refunded, returned
 * @return array
 */
function pg_order_addresses_units(array $addresses, array $units)
{
    foreach ($addresses as $ship_to_id => $address) {
        foreach ((array) ($address['lines'] ?? array()) as $index => $line) {
            if (isset($units[(int) ($line['id'] ?? 0)])) {
                $addresses[$ship_to_id]['lines'][$index] = $units[(int) $line['id']] + $line;
            }
        }
    }

    return $addresses;
}

/**
 * The units of the line l the order screen's refunds by lines gave back, as
 * pg_credit_points_screen_noted() reads them: a note holds
 * "lines:31=2,32=1", or on an invoiced order "lines@5:1=2 points-lines:31=2",
 * whose first list is of invoice lines.
 *
 * @param string $line the order_items row's alias in the query
 * @return string
 */
function pg_order_line_refunded_sql($line = 'l')
{
    // ",31=2,32=1,": every pair stands between commas, and only its digits are
    // cast: an UPDATE under a strict sql_mode refuses "2,32=1" as a number.
    $list = "CONCAT(REPLACE(REPLACE(REPLACE(SUBSTR(r.notes, INSTR(r.notes, 'lines:') + 5), ':', ','), ' ', ','), '.', ','), ',')";
    $mark = "CONCAT(',', " . $line . ".id, '=')";
    $rest = "SUBSTR(" . $list . ", INSTR(" . $list . ", " . $mark . ") + LENGTH(" . $mark . "))";

    return "(SELECT COALESCE(SUM(CASE WHEN INSTR(" . $list . ", " . $mark . ") > 0"
        . " THEN CAST(SUBSTR(" . $rest . ", 1, INSTR(" . $rest . ", ',') - 1) AS UNSIGNED) ELSE 0 END), 0)"
        . " FROM order_refunds AS r WHERE r.order_id = " . $line . ".order_id AND r.refund_type = 'refund' AND r.notes LIKE '%lines:%')";
}

/**
 * The units of the line l that refunded returns brought back: a return counts
 * once its money went back (refunded_at > 0, which a refund the payment
 * service refused clears, and a return closed after its refund keeps).
 *
 * @param string $line  the order_items row's alias in the query
 * @param string $which '' for all, 'paid' for the returns refunded with money or
 *                      exchanged for another order,
 *                      'recorded' for those recorded as refunded with 0,
 *                      'unsent' for the units that had not left the shop when
 *                      their money went back, 'apart' for all units of the
 *                      paid returns that kept that figure
 * @return string
 */
function pg_order_line_returned_sql($line = 'l', $which = '')
{
    $amount = array();

    if ($which !== '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');
        $paid = ' AND NOT ' . pg_return_only_recorded_sql('rt');
        $amount = array('paid' => $paid, 'recorded' => ' AND ' . pg_return_only_recorded_sql('rt'), 'apart' => ' AND ri.unsent_quantity IS NOT NULL' . $paid);
    }

    return "(SELECT COALESCE(SUM(ri." . (($which === 'unsent') ? 'unsent_quantity' : 'quantity') . "), 0) FROM order_return_items AS ri INNER JOIN order_returns AS rt ON rt.id = ri.return_id WHERE ri.order_item_id = " . $line . ".id AND rt.refunded_at > 0" . ($amount[$which] ?? '') . ")";
}

/**
 * What a query may read of the refunded returns.
 *
 * @param bool|string|null $asked null asks the schema; else the answer itself
 * @return bool|string false: nothing; true: their units; 'unsent': also how
 *                     many of them had not left the shop
 */
function pg_order_returns_known($asked = null)
{
    if ($asked !== null) {
        return ($asked === 'unsent') ? 'unsent' : (bool) $asked;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

    return pg_return_unsent_ready() ? 'unsent' : pg_returns_ready();
}

/**
 * The condition that units of a line are still to send: pg_units_to_send() in
 * SQL. A line with no quantity typed has sent none of its own here; beside a
 * parcel it went with it, which the caller asks.
 *
 * The refunds are read only for a line that is not sent in full. A unit
 * refunded by lines that also came back as a return had been sent, as far as
 * so many were; of a line given back whole either way nothing is left. The
 * refunds stand first in a comparison: their SQL is deep, and SQLite's
 * parser, which the tests read it with, holds a limited stack.
 *
 * @param string    $line    the order_items row's alias in the query
 * @param bool|null $notes   order_refunds.notes exists; null asks the schema
 * @param bool|string|null $returns pg_order_returns_known()
 * @return string
 */
function pg_order_line_units_left_sql($line, $notes = null, $returns = null)
{
    $notes = ($notes === null) ? pg_schema_has('order_refunds', 'notes') : (bool) $notes;
    $unsent = $line . ".quantity > " . $line . ".shipped_quantity";

    if (!$notes) {
        return $unsent;
    }

    $returns = pg_order_returns_known($returns);
    $back = $returns ? pg_order_line_returned_sql($line) : '0';
    $refunded = pg_order_line_refunded_sql($line);

    if ($returns === 'unsent') {
        $kept = pg_order_line_returned_sql($line, 'unsent');
        $refunded .= " + " . pg_order_line_returned_sql($line, 'apart');

        return $unsent . " AND " . $refunded . " < " . $line . ".quantity"
            . " AND " . $line . ".quantity > " . $back
            . " AND " . $line . ".shipped_quantity + " . $kept . " < " . $line . ".quantity"
            . " AND " . $refunded . " + " . $line . ".shipped_quantity + " . $kept . " < " . $line . ".quantity + " . $back;
    }

    return $unsent . " AND " . $refunded . " < " . $line . ".quantity"
        . ($returns ? " AND " . $line . ".quantity > " . $back : '')
        . " AND " . $refunded . " + " . $line . ".shipped_quantity < " . $line . ".quantity + " . $back;
}

/**
 * The condition that a row of a line took all the units it still needs of the
 * stock: those refunded before they were sent, as pg_units_to_send() counts
 * them, are not needed. The refunds stand first in a comparison, as in
 * pg_order_line_units_left_sql(), and nothing is subtracted from an unsigned
 * column.
 *
 * @param string    $line    the order_items row's alias in the query
 * @param string    $taken   the units the row took, never NULL
 * @param string    $asked   the units it asked for
 * @param string    $each    its units in one unit of the line
 * @param bool|null $notes   order_refunds.notes exists; null asks the schema
 * @param bool|string|null $returns pg_order_returns_known()
 * @return string '' when nothing records a refund of a line
 */
function pg_order_line_has_rest_sql($line, $taken, $asked, $each = '1', $notes = null, $returns = null)
{
    $notes = ($notes === null) ? pg_schema_has('order_refunds', 'notes') : (bool) $notes;
    $returns = pg_order_returns_known($returns);
    $rest = $taken . " >= " . $asked;

    if (!$returns) {
        return $notes ? pg_order_line_refunded_sql($line) . " * " . $each . " + " . $rest : '';
    }

    $back = pg_order_line_returned_sql($line);
    $kept = ($returns === 'unsent') ? pg_order_line_returned_sql($line, 'unsent') : '0';
    $apart = ($returns === 'unsent') ? pg_order_line_returned_sql($line, 'apart') . " * " . $each . " + " : '';

    // A returned unit had been sent, as far as so many were.
    $rest .= " + " . $each . " * LEAST(" . $back . " - " . $kept . ", " . $line . ".shipped_quantity)";

    return ($notes ? pg_order_line_refunded_sql($line) . " * " . $each . " + " . $apart . $rest . " OR " : '')
        . $back . " * " . $each . " + " . $rest;
}

/**
 * The units of the line l its refunds gave back, by returns and by lines on
 * the order screen, a unit both name once: pg_credit_points_units_taken() in
 * SQL, without its cap at the line's quantity.
 *
 * @param string    $line         the order_items row's alias in the query
 * @param bool|null $returns      the returns tables exist; null asks
 * @param bool|null $notes        order_refunds.notes exists; null asks
 * @param bool|null $amount_known order_returns.refund_amount exists; null
 *                                asks. Without it every return counts as paid.
 * @return string '' when nothing records a refund of a line
 */
function pg_order_line_given_back_sql($line = 'l', $returns = null, $notes = null, $amount_known = null)
{
    $returns = ($returns === null) ? pg_returns_ready() : (bool) $returns;
    $notes = ($notes === null) ? pg_schema_has('order_refunds', 'notes') : (bool) $notes;

    if (!$returns) {
        return $notes ? pg_order_line_refunded_sql($line) : '';
    }

    if (!$notes) {
        return pg_order_line_returned_sql($line);
    }

    $amount_known = ($amount_known === null) ? pg_schema_has('order_returns', 'refund_amount') : (bool) $amount_known;

    if (!$amount_known) {
        return "(" . pg_order_line_returned_sql($line) . " + " . pg_order_line_refunded_sql($line) . ")";
    }

    return "(" . pg_order_line_returned_sql($line, 'paid') . " + GREATEST(" . pg_order_line_refunded_sql($line) . ", " . pg_order_line_returned_sql($line, 'recorded') . "))";
}

/**
 * What the Payment, Shipping and Items cells of a page of the orders list
 * show, read in one query each.
 *
 * @param array $rows       the list's rows (id, status, total, payment_method,
 *                          paid_at, refunded_amount, erp_on_account,
 *                          gift_card_short, refund_status and
 *                          pg_order_refund_cards_select_sql())
 * @param bool  $paid_known whether orders.paid_at exists
 * @param string $today     Y-m-d
 * @return array order id => array('payment' => pill|null, 'shipping' => pill|null, 'items' => first line row|null)
 */
function pg_order_list_row_states(array $rows, $paid_known, $today)
{
    $ids = pg_order_list_ids(array_column($rows, 'id'));

    if (!$ids) {
        return array();
    }

    $first_lines = array();
    foreach (db_items(pg_order_list_items_sql($ids, pg_order_item_active_sql())) as $line) {
        $first_lines[(int) $line['order_id']] = $line;
    }

    $addresses = pg_order_list_addresses(
        db_items(pg_order_list_ship_lines_sql($ids)),
        db_items(pg_order_list_parcels_sql($ids, pg_shipment_rows_ready()))
    );

    $addresses = pg_order_addresses_refunded($addresses);
    $parts = $paid_known ? pg_order_part_payments($rows) : array();
    // A counter sale has no payment method: its receipts say what was paid.
    $received = pg_counter_sale_received($ids);
    // A cancelled one's are asked for by themselves: they may be off its
    // invoice. A page without such a sale asks nothing.
    $cancelled = array();
    // Goods credited are not owed: asked for the sales the receipts leave short.
    $short = array();
    foreach ($rows as $row) {
        if (isset($received[(int) $row['id']]) && ($received[(int) $row['id']] < (int) $row['total'])) {
            $short[] = (int) $row['id'];
        }

        if (((string) $row['status'] === 'cancelled') && isset($received[(int) $row['id']]) && ((int) ($row['paid_at'] ?? 0) === 0)) {
            $cancelled[] = (int) $row['id'];
        }
    }
    $cancel_received = $paid_known ? pg_counter_sale_cancel_received($cancelled) : array();
    $returned = pg_counter_sale_returned($short);
    $states = array();

    foreach ($rows as $row) {
        $id = (int) $row['id'];

        // Without the paid_at column nothing tells an unpaid transfer from a
        // paid one, so the awaiting state is off, as on View Order.
        if (!$paid_known) {
            unset($row['paid_at']);
        }

        $row['part_payment'] = $parts[$id] ?? null;
        $row['counter_received'] = $cancel_received[$id] ?? null;
        $pills = pg_order_view_states($row, $addresses[$id] ?? array(), $today);
        $owed = (isset($received[$id]) && ((string) $row['status'] !== 'incomplete'))
            ? pg_counter_sale_payment_pill($received[$id], (int) $row['total'], (string) $row['status'], (int) ($row['paid_at'] ?? 0) > 0, $returned[$id] ?? 0)
            : null;
        $states[$id] = array(
            'payment' => ($owed !== null) ? $owed : $pills['payment'],
            'shipping' => $pills['shipping'],
            'items' => $first_lines[$id] ?? null,
        );
    }

    return $states;
}

/**
 * A Payment or Shipping cell: the pill, or nothing.
 *
 * @param array|null $pill array(translated text, tone) from pg_order_view_states()
 * @return string HTML
 */
function pg_order_list_pill_html($pill)
{
    if (!is_array($pill) || !isset($pill[0], $pill[1])) {
        return '';
    }

    return pg_pill((string) $pill[0], (string) $pill[1]);
}

/**
 * The text of a cell that gives way when the list is narrow: one line cut
 * with an ellipsis, the whole text as its title.
 *
 * @param string $html  the cell's markup
 * @param string $title the whole text, plain
 * @return string HTML
 */
function pg_order_list_clip_html($html, $title)
{
    if ((string) $html === '') {
        return '';
    }

    return '<span class="pg-orders-clip pg-cell-truncate" title="' . h((string) $title) . '">' . $html . '</span>';
}

/**
 * The Customer cell: the name, cut with an ellipsis when it is long.
 *
 * @param string $text pg_order_list_customer_text()
 * @return string HTML
 */
function pg_order_list_customer_html($text)
{
    return pg_order_list_clip_html(h((string) $text), (string) $text);
}

/**
 * The Items cell: the first line's product and "+N more" for the others,
 * cut with an ellipsis when it is long.
 *
 * @param array|null $line pg_order_list_items_sql() row
 * @return string HTML
 */
function pg_order_list_items_html($line)
{
    if (!is_array($line)) {
        return '';
    }

    $name = pg_product_title_text($line['product_name'] ?? '');
    $html = h($name);
    $title = $name;
    $others = (int) ($line['line_count'] ?? 0) - 1;

    if ($others > 0) {
        $more = lang(array('string' => '+{var:1} more', 'vars' => array($others)));
        $html .= ' <small class="fg-secondary">' . h($more) . '</small>';
        $title .= ' ' . $more;
    }

    return pg_order_list_clip_html($html, $title);
}

/**
 * The date the list's period reads, from the advanced filters' Date Type:
 * order_date, ship_date, no_ship_date (the order date of the orders without a
 * ship date) or delivered_date. With the advanced filters closed
 * the period is the order date; the delivered date waits for its column.
 * Pure.
 *
 * @param mixed $value          the session's date_type
 * @param bool  $advanced       the advanced filters are open
 * @param bool  $delivered_known shipping_tracking_numbers.delivered_at exists
 * @return string
 */
function pg_order_list_date_type($value, $advanced, $delivered_known)
{
    $value = is_string($value) ? trim($value) : '';

    if (!$advanced) {
        return 'order_date';
    }

    if (($value === 'ship_date') || ($value === 'no_ship_date') || (($value === 'delivered_date') && $delivered_known)) {
        return $value;
    }

    return 'order_date';
}

/**
 * The orders with a parcel delivered between two unix times, both kept:
 * the list's "Delivered date" period. A parcel without a number is not one,
 * as for the quick filters. The dashboard's Delivered box counts the orders
 * this keeps (pg_dashboard_v2_pipeline_delivered_sql()), so the box and the
 * list it opens show one number. Pure.
 *
 * @param int $start
 * @param int $stop
 * @return string
 */
function pg_order_list_delivered_sql($start, $stop)
{
    return "EXISTS (SELECT 1 FROM shipping_tracking_numbers AS d WHERE d.order_id = orders.id AND TRIM(d.number) <> ''"
        . " AND d.delivered_at >= " . (int) $start . " AND d.delivered_at <= " . (int) $stop . ")";
}

/**
 * The orders with goods for an address that has no ship date: the ones whose
 * units the Shipping Report counts under "No date". The shipping status is
 * asked of those goods alone, unit by unit as the report counts them: an
 * order whose dated address waits and whose undated one is sent is no
 * unshipped one here, nor is one refunded before it was sent. Pure.
 *
 * @param string    $shipping_status unshipped (some still to send), shipped
 *                                   (some sent); anything else is either
 * @param bool|null $status_ready    as for pg_order_line_shipped_units_sql()
 * @param bool|null $refunds_known   as for pg_order_line_units_to_send_sql()
 * @return string
 */
function pg_order_list_no_ship_date_sql($shipping_status, $status_ready = null, $refunds_known = null)
{
    $sent = '(' . pg_order_line_shipped_units_sql($status_ready, $refunds_known) . ' > 0)';
    $waits = '(' . pg_order_item_units_to_send_sql($status_ready, $refunds_known) . ' > 0)';

    if ($shipping_status === 'unshipped') {
        $units = ' AND ' . $waits;
    } elseif ($shipping_status === 'shipped') {
        $units = ' AND ' . $sent;
    } else {
        $units = ' AND (' . $sent . ' OR ' . $waits . ')';
    }

    return "(orders.id IN (SELECT order_items.order_id FROM order_items INNER JOIN ship_tos ON ship_tos.id = order_items.ship_to_id"
        . " WHERE ((ship_tos.ship_date IS NULL) OR (ship_tos.ship_date = '0000-00-00'))" . $units . '))';
}

/**
 * The first time within the two times a parcel of the order was delivered,
 * read with pg_order_list_delivered_sql(): the box places each order in the
 * span of that time. Pure.
 *
 * @param int $start
 * @param int $stop
 * @return string
 */
function pg_order_list_delivered_first_sql($start, $stop)
{
    return "(SELECT MIN(f.delivered_at) FROM shipping_tracking_numbers AS f WHERE f.order_id = orders.id AND TRIM(f.number) <> ''"
        . " AND f.delivered_at >= " . (int) $start . " AND f.delivered_at <= " . (int) $stop . ")";
}

/**
 * The quick filters over the orders list, in their order: code => label.
 * '' is All.
 *
 * @return array
 */
function pg_order_list_quick_filters()
{
    return array(
        '' => lang('All'),
        'awaiting_payment' => lang('Awaiting payment'),
        'to_ship' => lang('To ship'),
        'shipped' => lang('Shipped'),
        'delivered' => lang('Delivered'),
        'proof' => lang('Waiting for proof approval'),
        'no_certificate' => lang('No certificate on file'),
        'hand_over' => lang('To hand over'),
    );
}

/**
 * A quick filter's code as kept in the session, '' (All) for anything that
 * is not one.
 *
 * @param mixed $value
 * @return string
 */
function pg_order_list_quick_value($value)
{
    $value = is_string($value) ? trim($value) : '';

    return (($value !== '') && array_key_exists($value, pg_order_list_quick_filters())) ? $value : '';
}

/**
 * The condition that an order was placed on the customer's ERP account ("Put
 * it on my account" at the checkout). It asks how this order was placed, not
 * whether its customer has an account: their order by bank transfer is none.
 *
 * @param bool $known orders.erp_on_account exists (before 2026.4.10 no order
 *                    is on the account)
 * @return string
 */
function pg_order_on_account_sql($known)
{
    return $known ? '(orders.erp_on_account = 1)' : '(0 = 1)';
}

/**
 * The condition that an order's payment has not arrived and the shop's work
 * waits for it: orders.paid_at still 0, except on an order with nothing to
 * pay (total 0: free, discounted or covered by gift cards), whose paid_at is
 * never set, on a cash-on-delivery order (pg_order_is_cod_sql()), which is
 * paid at the door, on an order put on the customer's ERP account
 * (pg_order_on_account_sql()), which the account pays by its due date, and on
 * a bank transfer order from before the store recorded payments (pg_transfer_payment_unknown_sql()). The one rule behind
 * the Operations Desk's To ship lane, the pick waves, Pack and the orders
 * list's To ship; each adds which payment methods it asks about.
 *
 * @param bool $cod_on           pg_cod_event_on()
 * @param bool $on_account_known orders.erp_on_account exists; false with
 *                               $cod_on false asks whether the order is unpaid,
 *                               whoever waits for it
 * @return string conditions joined by AND, to stand inside parentheses
 */
function pg_order_payment_waits_sql($cod_on, $on_account_known)
{
    $unknown = pg_transfer_payment_unknown_sql();

    return "(orders.paid_at = 0) AND (orders.total > 0)" . ($cod_on ? ' AND NOT ' . pg_order_is_cod_sql(true, $on_account_known) : '')
        . ($on_account_known ? ' AND NOT ' . pg_order_on_account_sql(true) : '')
        . (($unknown !== '') ? ' AND NOT ' . $unknown : '');
}

/**
 * The condition, over the current orders row, that a quick filter keeps:
 * the rule pg_order_awaiting_payment() and the shipping pill of
 * pg_order_view_states() apply to one order, written in SQL that MySQL and
 * SQLite both read (tests/order_list_quick_test.php runs it over the same
 * sample orders as the pills).
 *
 * The addresses of an order are those its lines point to, as View Order
 * reads them; a parcel without a number is not one, and a parcel status
 * that is not known reads as created. One that has not left the shop
 * (pg_shipment_left_shop_sql()) ships nothing.
 *
 * The ship and delivery date are not read, as pg_order_view_address_shipping()
 * does not: checkout writes its estimates there.
 *
 * An address whose every parcel came back is not delivered: its order stays
 * under Shipped, and the code 'returned', which no quick filter offers, keeps
 * the orders whose pill reads Returned to sender.
 *
 * An unpaid cash-on-delivery order, and one put on the ERP account, is both
 * awaiting payment, as its badge says, and to ship
 * (pg_order_payment_waits_sql()).
 *
 * A shipped quantity below the line's own says more than a parcel does: units
 * of it are left to send, and its address is neither shipped nor delivered.
 * Beside a parcel that left it is to ship only while a unit of the rest is in
 * the shop (pg_units_rest_here_sql()): it comes back once the goods come in.
 *
 * An address with only advance orders, whose products are not out yet, is not
 * to ship: the pick waves and the automatic label leave it out by the same
 * condition (pg_preorder_address_waits_sql()). An order with another address
 * to send stays.
 *
 * Two more codes no quick filter offers ask about the goods alone, whatever
 * the order's status and payment, for the advanced filter "Shipping Status":
 * 'unshipped' is the shipping half of To ship, 'sent' keeps the orders whose
 * every address is shipped, returned or delivered.
 *
 * 'to_ship_line' is To ship asked of a line: the order_items row a joined to
 * its orders row. An order is to ship when one of its lines is, so a query
 * over the whole history starts at the lines (pg_order_to_ship_menu_sql()).
 *
 * @param string $quick        a code of pg_order_list_quick_filters()
 * @param string $today        Y-m-d; To ship reads the pre-orders that wait by it
 * @param bool   $paid_known   orders.paid_at exists
 * @param bool   $status_ready shipping_tracking_numbers.status exists
 * @param bool|null $short_known orders.gift_card_short exists; null asks
 *                               the schema
 * @param bool|null $cod_on    pg_cod_event_on(), read when null
 * @param bool|null $on_account_known orders.erp_on_account exists; null asks
 *                               the schema
 * @param bool|string|null $refunds_known order_refunds.notes and the returns exist
 *                               ('unsent': pg_order_returns_known()); null asks
 *                               the schema for each
 * @param bool|null $preorder_known pg_preorder_address_ready(), read when null
 * @param bool|null $taken_known as for pg_units_rest_here_sql()
 * @return string '' for All or an unknown code
 */
function pg_order_list_quick_sql($quick, $today, $paid_known, $status_ready, $short_known = null, $cod_on = null, $on_account_known = null, $refunds_known = null, $preorder_known = null, $taken_known = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

    $notes_known = ($refunds_known === null) ? pg_schema_has('order_refunds', 'notes') : (bool) $refunds_known;
    $returns_known = pg_order_returns_known($refunds_known);
    $short_known = ($short_known === null) ? pg_order_gift_card_short_ready() : (bool) $short_known;

    // Without paid_at nothing is known to be unpaid, as on View Order. A part
    // the gift cards left unpaid waits whatever the total.
    $awaiting_sql = function ($unpaid) use ($paid_known, $short_known) {
        $awaiting = $paid_known
            ? "(((orders.payment_method = 'Offline Payment') OR " . pg_order_payment_may_pend_sql('orders') . " OR " . pg_order_card_uncharged_sql() . ") AND " . $unpaid . " AND (orders.status IN ('complete', 'exported')) AND (orders.total > 0))"
            : '(1 = 0)';

        return $short_known ? "(" . $awaiting . " OR " . pg_order_gift_card_short_waits_sql('orders') . ")" : $awaiting;
    };

    // The lines of the order that go to an address.
    $address = "FROM order_items AS a WHERE a.order_id = orders.id AND a.ship_to_id > 0";
    $left = function ($line) use ($notes_known, $returns_known) {
        return pg_order_line_units_left_sql($line, $notes_known, $returns_known);
    };
    $gone = pg_shipment_left_shop_sql('p', (bool) $status_ready);
    // The addresses a parcel left for are read once as a set, not once a line,
    // and speak for a line with no quantity typed.
    // An address with nothing gone and nothing left to send (every unit
    // refunded first) is on neither side: the others speak for the order.
    // CASE keeps the order of the questions: joined by AND, the server asked
    // the refunds and the pre-orders of every line before its parcels.
    $unsent = "a.quantity > a.shipped_quantity AND CASE WHEN a.show_shipped_quantity = 0 AND a.shipped_quantity = 0 AND (a.order_id, a.ship_to_id) IN (SELECT p.order_id, p.ship_to_id FROM shipping_tracking_numbers AS p WHERE " . $gone . ") THEN 0 ";
    $waits = $unsent . "WHEN " . $left('a') . " THEN 1 ELSE 0 END = 1";
    $unshipped = "EXISTS (SELECT 1 " . $address . " AND " . $waits . ")";

    switch ((string) $quick) {
        case 'proof':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');

            return pg_order_proof_waits_sql();

        case 'no_certificate':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_exemption_order.php');

            return pg_order_no_certificate_sql();

        case 'hand_over':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_handover.php');

            return pg_counter_order_ready_sql($today);

        case 'awaiting_payment':
            return $awaiting_sql(pg_order_payment_waits_sql(false, false));

        case 'to_ship':
        case 'to_ship_line':
            $cod_on = ($cod_on === null) ? pg_cod_event_on() : (bool) $cod_on;
            $on_account_known = ($on_account_known === null) ? pg_schema_has('orders', 'erp_on_account') : (bool) $on_account_known;
            $preorder_known = ($preorder_known === null) ? pg_preorder_address_ready() : (bool) $preorder_known;
            $advance = $preorder_known ? ' AND NOT ' . pg_preorder_address_waits_sql($today, pg_order_item_active_sql('order_items'), 'a.ship_to_id') : '';

            // Few lines have a quantity typed below their own: their parcels
            // are looked up one by one.
            $unsent .= "WHEN (a.show_shipped_quantity <> 0 OR a.shipped_quantity > 0) AND EXISTS (SELECT 1 FROM shipping_tracking_numbers AS p WHERE p.order_id = a.order_id AND p.ship_to_id = a.ship_to_id AND " . $gone . ")"
                . " AND NOT " . pg_units_rest_here_sql('a', $today, $taken_known, $preorder_known) . " THEN 0 ";
            $placed = "(orders.status IN ('complete', 'exported')) AND NOT " . $awaiting_sql(pg_order_payment_waits_sql($cod_on, $on_account_known));

            if ((string) $quick === 'to_ship_line') {
                return "(a.ship_to_id > 0 AND " . $unsent . "ELSE 1 END = 1 AND CASE WHEN " . $placed . " THEN " . $left('a') . $advance . " ELSE 0 END = 1)";
            }

            return "(" . $placed . " AND EXISTS (SELECT 1 " . $address . " AND " . $unsent . "WHEN " . $left('a') . $advance . " THEN 1 ELSE 0 END = 1))";

        case 'unshipped':
            return "(" . $unshipped . ")";

        // The number itself, which the counts read once for each order.
        case 'state':
            return pg_order_list_quick_state_sql($status_ready, $left, $gone);

        case 'sent':
            return "(" . pg_order_list_quick_state_sql($status_ready, $left, $gone) . " IN (1, 2))";

        case 'shipped':
            return "(" . pg_order_list_quick_state_sql($status_ready, $left, $gone) . " = 2)";

        case 'delivered':
            return "(" . pg_order_list_quick_state_sql($status_ready, $left, $gone) . " = 1)";

        case 'returned':
            return "(" . pg_order_list_quick_state_sql($status_ready, $left, $gone, 'returned') . " = 1)";
    }

    return '';
}

/**
 * How far the goods of the current orders row are, in SQL: 3 when an address
 * still has units to send, else 2 when a shipped address is not at $end, else
 * 1 when the shipped addresses all are, else 0 (nothing went, nothing is left
 * to send). NULL without an address.
 *
 * The highest number any line of an address gives is the order's, so each
 * order's lines are walked once: asked with a nested EXISTS for each state,
 * the same answer took seconds over 100,000 orders. The first case answers
 * nearly every line of a shop with one look at its parcels.
 *
 * @param bool     $status_ready shipping_tracking_numbers.status exists
 * @param callable $left         a line's alias => the condition that units of
 *                               it are left to send
 * @param string   $gone         the condition that the parcel p left the shop
 * @param string   $end          delivered or returned: the parcel status that
 *                               ends an address
 * @return string a scalar subquery
 */
function pg_order_list_quick_state_sql($status_ready, $left, $gone, $end = 'delivered')
{
    $parcel = "FROM shipping_tracking_numbers AS p WHERE p.order_id = a.order_id AND p.ship_to_id = a.ship_to_id AND ";
    $numbered = "TRIM(p.number) <> ''";
    $went = "EXISTS (SELECT 1 " . $parcel . $gone . ")";
    // Without the parcels' status no address is known to be at its end. A
    // parcel that came back keeps no address from being delivered once the
    // one sent after it arrived.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_returned.php');
    $made_good = ($end === 'delivered') ? " WHEN " . pg_shipment_made_good_sql('p') . " THEN 0" : '';
    $ended = $status_ready
        ? "((SELECT MAX(CASE WHEN p.status = '" . $end . "' THEN 1" . $made_good . " ELSE 2 END) " . $parcel . $numbered . ") = 1)"
        : '(1 = 0)';
    // A quantity typed on the line, of which units are left, keeps its
    // address from being shipped or delivered, whatever parcel went; a
    // returned address is one all the same.
    $typed = ($end === 'delivered') ? "(a.show_shipped_quantity <> 0 OR a.shipped_quantity > 0)" : '(1 = 0)';
    $every_line_sent = "NOT EXISTS (SELECT 1 FROM order_items AS l WHERE l.order_id = a.order_id AND l.ship_to_id = a.ship_to_id AND " . $left('l') . ")";

    return "(SELECT MAX(CASE"
        . " WHEN NOT " . $typed . " AND " . $ended . " THEN 1"
        . " WHEN a.quantity > a.shipped_quantity AND (" . $typed . " OR NOT " . $went . ") AND " . $left('a') . " THEN 3"
        . " WHEN " . $typed . " AND " . $ended . " THEN 1"
        . " WHEN " . $went . " OR (a.shipped_quantity > 0 AND " . $every_line_sent . ") THEN 2"
        . " ELSE 0 END)"
        . " FROM order_items AS a WHERE a.order_id = orders.id AND a.ship_to_id > 0)";
}

/**
 * What pg_units_to_send() calls sent, in SQL over the order_items row of the
 * query, for the Shipping Report: the shipped quantity where one was typed,
 * else the whole line once its address has a parcel that left, less the units
 * refunded before it did.
 *
 * @param bool|null $status_ready  the parcel columns exist; null asks the schema
 * @param bool|null $refunds_known the refunds' notes and the returns can be
 *                                 read; null asks the schema, false counts the
 *                                 whole line
 * @return string
 */
function pg_order_line_shipped_units_sql($status_ready = null, $refunds_known = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

    $stayed = pg_order_line_stayed_units_sql($status_ready, $refunds_known);

    return "(CASE WHEN order_items.show_shipped_quantity = 0 AND order_items.shipped_quantity = 0 AND EXISTS (SELECT 1 FROM shipping_tracking_numbers AS sent_parcel"
        . " WHERE sent_parcel.order_id = order_items.order_id AND sent_parcel.ship_to_id = order_items.ship_to_id AND " . pg_shipment_left_shop_sql('sent_parcel', $status_ready) . ")"
        . " THEN order_items.quantity" . (($stayed === '0') ? '' : ' - ' . $stayed) . " ELSE order_items.shipped_quantity END)";
}

/**
 * The units of the order_items row of the query refunded before the first
 * parcel of its address left, as pg_units_to_send() takes them off a line
 * that has only a tracking number.
 *
 * @param bool|null $status_ready  as for pg_order_line_shipped_units_sql()
 * @param bool|null $refunds_known
 * @return string '0' when it cannot be read
 */
function pg_order_line_stayed_units_sql($status_ready = null, $refunds_known = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

    $asks = ($refunds_known === null);

    if (!(($status_ready === null) ? pg_shipment_rows_ready() : $status_ready)
        || !($asks ? pg_schema_has('order_refunds', 'notes') : $refunds_known)) {
        return '0';
    }

    $first_left = "(SELECT MIN(" . pg_shipment_left_time_sql('first_parcel') . ") FROM shipping_tracking_numbers AS first_parcel"
        . " WHERE first_parcel.order_id = order_items.order_id AND first_parcel.ship_to_id = order_items.ship_to_id AND " . pg_shipment_left_shop_sql('first_parcel', $status_ready) . ")";
    $before = str_replace("r.notes LIKE '%lines:%'", "r.notes LIKE '%lines:%' AND UNIX_TIMESTAMP(r.created_at) < " . $first_left, pg_order_line_refunded_sql('order_items'));

    $returns = pg_order_returns_known($refunds_known);
    $returned = $returns ? pg_order_line_returned_sql('order_items') : '0';
    $recorded = ($returns && (!$asks || pg_schema_has('order_returns', 'refund_amount')))
        ? pg_order_line_returned_sql('order_items', 'recorded')
        : '0';

    if ($returns === 'unsent') {
        $kept = pg_order_line_returned_sql('order_items', 'unsent');

        return "(CASE WHEN order_items.quantity + " . $kept . " <= " . $returned . " THEN 0"
            . " WHEN " . $before . " <= " . $recorded . " AND order_items.quantity >= " . $returned . " THEN " . $kept
            . " WHEN " . $before . " > " . $recorded . " AND " . $before . " + " . $returned . " < order_items.quantity + " . $recorded . " THEN " . $before . " + " . $kept . " - " . $recorded
            . " ELSE order_items.quantity + " . $kept . " - " . $returned . " END)";
    }

    return "(CASE WHEN " . $before . " <= " . $recorded . " OR order_items.quantity <= " . $returned . " THEN 0"
        . " WHEN " . $before . " - " . $recorded . " < order_items.quantity - " . $returned . " THEN " . $before . " - " . $recorded
        . " ELSE order_items.quantity - " . $returned . " END)";
}

/**
 * What pg_units_to_send() says is still to send of an order placed lately,
 * in SQL over the order_items row l of the query: the ordered units less
 * those sent and those given back before they were sent. The dashboard sums
 * thousands of lines with it in one query.
 *
 * @param bool|null $status_ready  the parcel columns exist; null asks the schema
 * @param bool|string|null $refunds_known as for pg_order_list_quick_sql()
 * @return string
 */
function pg_order_line_units_to_send_sql($status_ready = null, $refunds_known = null)
{
    // A line with only a tracking number has nothing left to send, whatever
    // was refunded: the refunds need not be read for it.
    $sent = str_replace('order_items.', 'l.', pg_order_line_shipped_units_sql($status_ready, false));
    $notes_known = ($refunds_known === null) ? pg_schema_has('order_refunds', 'notes') : (bool) $refunds_known;
    $returns_known = pg_order_returns_known($refunds_known);

    if (!$notes_known) {
        return "(CASE WHEN l.quantity > " . $sent . " THEN l.quantity - " . $sent . " ELSE 0 END)";
    }

    $refunded = pg_order_line_refunded_sql();
    $returned = $returns_known ? pg_order_line_returned_sql() : '0';

    if ($returns_known === 'unsent') {
        $refunded = "(" . $refunded . " + " . pg_order_line_returned_sql('l', 'apart') . ")";
        $sent = "(" . $sent . " + " . pg_order_line_returned_sql('l', 'unsent') . ")";
    }

    return "(CASE WHEN l.quantity <= " . $sent . " THEN 0"
        . " WHEN l.quantity <= " . $refunded . " OR l.quantity <= " . $returned . " THEN 0"
        . " WHEN " . $returned . " > " . $sent . " THEN l.quantity - (CASE WHEN " . $refunded . " > " . $returned . " THEN " . $refunded . " ELSE " . $returned . " END)"
        . " WHEN " . $refunded . " <= " . $returned . " THEN l.quantity - " . $sent
        . " WHEN l.quantity + " . $returned . " <= " . $sent . " + " . $refunded . " THEN 0"
        . " ELSE l.quantity + " . $returned . " - " . $sent . " - " . $refunded . " END)";
}

/**
 * pg_order_line_units_to_send_sql() over the order_items row of the query,
 * for a query that names the table itself.
 *
 * @param bool|null $status_ready as for pg_order_line_units_to_send_sql()
 * @param bool|null $refunds_known
 * @return string
 */
function pg_order_item_units_to_send_sql($status_ready = null, $refunds_known = null)
{
    return "(SELECT " . pg_order_line_units_to_send_sql($status_ready, $refunds_known) . " FROM order_items AS l WHERE l.id = order_items.id)";
}

/**
 * The query that counts the orders of each quick filter among the orders
 * of $base_sql (the list's other filters and period), in one row: n_all
 * and n_<code>.
 *
 * Shipped and Delivered are one reading of the order's lines
 * (pg_order_list_quick_state_sql()), so each order is asked once for both.
 * The GROUP BY keeps the database from folding the inner query into the
 * outer one, where that reading would run again for every sum.
 *
 * @param string $base_sql     a query whose id column names the orders
 * @param string $today        Y-m-d
 * @param bool   $paid_known
 * @param bool   $status_ready
 * @param bool|string|null $refunds_known as for pg_order_list_quick_sql()
 * @return string
 */
function pg_order_list_quick_counts_sql($base_sql, $today, $paid_known, $status_ready, $refunds_known = null)
{
    $filter = function ($code) use ($today, $paid_known, $status_ready, $refunds_known) {
        return pg_order_list_quick_sql($code, $today, $paid_known, $status_ready, null, null, null, $refunds_known);
    };

    return "SELECT COUNT(*) AS n_all,
        SUM(quick.awaiting) AS n_awaiting_payment,
        SUM(quick.proof) AS n_proof,
        SUM(quick.no_certificate) AS n_no_certificate,
        SUM(quick.hand_over) AS n_hand_over,
        SUM(CASE WHEN quick.state = 3 AND EXISTS (SELECT 1 FROM orders WHERE orders.id = quick.id AND " . $filter('to_ship') . ") THEN 1 ELSE 0 END) AS n_to_ship,
        SUM(CASE WHEN quick.state = 2 THEN 1 ELSE 0 END) AS n_shipped,
        SUM(CASE WHEN quick.state = 1 THEN 1 ELSE 0 END) AS n_delivered
        FROM (SELECT orders.id,
            MAX(CASE WHEN " . $filter('awaiting_payment') . " THEN 1 ELSE 0 END) AS awaiting,
            MAX(CASE WHEN " . $filter('proof') . " THEN 1 ELSE 0 END) AS proof,
            MAX(CASE WHEN " . $filter('no_certificate') . " THEN 1 ELSE 0 END) AS no_certificate,
            MAX(CASE WHEN " . $filter('hand_over') . " THEN 1 ELSE 0 END) AS hand_over,
            " . $filter('state') . " AS state
            FROM orders
            WHERE orders.id IN (SELECT quick_base.id FROM (" . $base_sql . ") AS quick_base)
            GROUP BY orders.id) AS quick";
}

/**
 * The query behind the main menu's Orders count: the orders the quick filter
 * "To ship" keeps over every period and every other filter, with the order
 * date of the oldest of them and how many were placed before a moment (n,
 * oldest, older).
 *
 * It starts at the lines, not at the orders: few lines of an old shop are
 * unsent, and only their orders are read. The LEFT JOIN keeps that order; a
 * line without its order counts nothing. The older ones are told apart in the
 * figure: a date in the WHERE makes the server start at the orders.
 *
 * @param string $today        Y-m-d
 * @param bool   $paid_known   whether orders.paid_at exists
 * @param bool   $status_ready whether the parcel status column exists
 * @param bool|string|null $refunds_known as for pg_order_list_quick_sql()
 * @param int    $since        Unix time the older ones were placed before
 * @return string
 */
function pg_order_to_ship_menu_sql($today, $paid_known, $status_ready, $refunds_known = null, $since = 0)
{
    return "SELECT COUNT(DISTINCT orders.id) AS n, MIN(orders.order_date) AS oldest,
            COUNT(DISTINCT CASE WHEN orders.order_date < " . (int) $since . " THEN orders.id END) AS older
        FROM order_items AS a
        LEFT JOIN orders ON orders.id = a.order_id
        WHERE " . pg_order_list_quick_sql('to_ship_line', $today, $paid_known, $status_ready, null, null, null, $refunds_known);
}

/**
 * The orders to ship placed since a moment: how many, and since when the one
 * that waits longest does (an advance order from the day its product is out). The dashboard's greeting and its line of steps count with it, over
 * the orders pg_order_to_ship_list_url() lists.
 *
 * @param int $since Unix time
 * @return array count, oldest (Unix time, 0 when none)
 */
function pg_order_to_ship_since($since)
{
    $now = time();
    $row = db_item("SELECT COUNT(*) AS n, MIN(" . pg_preorder_order_waiting_since_sql((int) ceil(($now - (int) $since) / 86400), $now) . ") AS oldest
        FROM orders
        WHERE (orders.order_date >= " . (int) $since . ") AND " . pg_order_quick_to_ship_sql());

    return array('count' => (int) ($row['n'] ?? 0), 'oldest' => (int) ($row['oldest'] ?? 0));
}

/**
 * The condition of the quick filter "To ship" on this site's schema.
 *
 * @return string
 */
function pg_order_quick_to_ship_sql()
{
    return pg_order_list_quick_sql('to_ship', date('Y-m-d'), pg_schema_has('orders', 'paid_at'), pg_shipment_rows_ready());
}

/**
 * All Orders on its quick filter "To ship" over a period, every other filter
 * reset: the list that shows what a count of pg_order_quick_to_ship_sql() says.
 *
 * @param int $start Unix time
 * @param int $stop  Unix time
 * @return string a URL relative to the panel's directory
 */
function pg_order_to_ship_list_url($start, $stop)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');

    return pg_dashboard_list_url('view_orders.php', array(
        'reset' => 'true',
        'type'  => 'any',
        'quick' => 'to_ship'), (int) $start, (int) $stop);
}

/**
 * Where the Orders panel's "To ship" entry leads: All Orders afresh
 * (reset=true drops a status, type or search left in the screen's session)
 * on the quick filter, its period started on the oldest order to ship when
 * that is older than the list's default month, so the list shows every
 * order the menu counted.
 *
 * @param int $oldest the order date (Unix time) of the oldest order to ship;
 *                    0 when none
 * @param int $now    Unix time
 * @return string a URL relative to the panel's directory
 */
function pg_order_to_ship_menu_url($oldest, $now)
{
    $url = 'view_orders.php?reset=true&quick=to_ship';
    $oldest = (int) $oldest;
    $default = pg_list_period_default((int) $now);

    if (($oldest > 0) && (date('Y-m-d', $oldest) < $default['start_year'] . '-' . $default['start_month'] . '-' . $default['start_day'])) {
        $url .= '&start_month=' . date('m', $oldest) . '&start_day=' . date('d', $oldest) . '&start_year=' . date('Y', $oldest);
    }

    return $url;
}

/**
 * The main menu's Orders count: the orders to ship, the date of the oldest
 * and, for the dashboard's quiet line (pg_older_orders_line()), how many are
 * from before the shipping lane's window. The count reads every order line and
 * the menu is drawn on every panel page, so one request a minute works it out
 * for the whole site (pg_menu_count_kept()).
 *
 * No page waits for it: when the minute has run out the page draws the last
 * number and the browser asks for the new one (includes/fn/menu_to_ship.php).
 *
 * @param bool $now whether the count is worked out here when it is due
 * @return array array('count' => int, 'oldest' => int Unix time or 0,
 *               'older' => int), and 'late' => true when a newer number is
 *               to be asked for
 */
function pg_order_to_ship_menu_count($now = false)
{
    static $result = null;

    if ($now || ($result === null)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/menu_counts.php');

        $result = pg_menu_count_kept('to_ship', function () {
            require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_9.php');

            $since = pg_dashboard_ops_shipping_scope()['since'];
            $row = pg_menu_count_row(pg_order_to_ship_menu_sql(date('Y-m-d'), pg_schema_has('orders', 'paid_at'), pg_shipment_rows_ready(), null, $since));

            return ($row === null) ? null : array('count' => (int) $row['n'], 'oldest' => (int) $row['oldest'], 'older' => (int) $row['older']);
        }, null, !$now);
    }

    return $result;
}

/**
 * The part of a link that keeps the list on its own tab's filters
 * (pg_list_tab_keep()), '' without a key. Pure.
 *
 * @param string $list_tab the page's key
 * @return string for an href, escaped
 */
function pg_order_list_tab_query($list_tab)
{
    return ((string) $list_tab !== '') ? '&amp;list_tab=' . h(rawurlencode((string) $list_tab)) : '';
}

/**
 * The quick filters as a segmented control of links, each with its count;
 * the ones of the proofs, of the exempt orders without a certificate and of
 * the counter's goods to hand over only while an order is on them, or while they are on.
 *
 * @param string $current a code of pg_order_list_quick_filters()
 * @param array  $counts  the row of pg_order_list_quick_counts_sql(); a
 *                        count that is missing is not shown
 * @param string $list_tab the page's key (pg_list_tab_keep())
 * @return string HTML
 */
function pg_order_list_quick_html($current, array $counts, $list_tab = '')
{
    $current = pg_order_list_quick_value($current);
    $items = '';

    foreach (pg_order_list_quick_filters() as $code => $label) {
        $key = 'n_' . (($code === '') ? 'all' : $code);

        // A shop that sends no proofs, sells nothing tax-exempt, or no
        // pre-order at the counter, is not offered their filter.
        if (in_array($code, array('proof', 'no_certificate', 'hand_over'), true) && ($code !== $current) && ((int) ($counts[$key] ?? 0) === 0)) {
            continue;
        }

        $count = isset($counts[$key]) ? ' <span class="pg-seg-count pg-tabular">' . pg_format_number((int) $counts[$key], 0) . '</span>' : '';
        $items .= '<a class="pg-seg-item' . (($code === $current) ? ' is-active" aria-current="true"' : '"')
            . ' href="view_orders.php?quick=' . h($code) . pg_order_list_tab_query($list_tab) . '">' . h($label) . $count . '</a>';
    }

    return '<div class="pg-seg pg-seg-wrap pg-orders-quick" role="group" aria-label="' . h(lang('Quick filters')) . '">' . $items . '</div>';
}

/**
 * The period before a period, of the same number of days: it ends the
 * second before the period starts.
 *
 * @param int $start the period's first second (00:00:00 of its first day)
 * @param int $stop  the period's last second (23:59:59 of its last day)
 * @return array array(first second, last second)
 */
function pg_order_list_previous_period($start, $stop)
{
    $start = (int) $start;
    $days = max(1, (int) round(((int) $stop + 1 - $start) / 86400));

    // mktime() counts in days, so a change of clocks inside the period
    // moves neither end off midnight.
    $previous_start = mktime(0, 0, 0, (int) date('n', $start), (int) date('j', $start) - $days, (int) date('Y', $start));

    return array($previous_start, $start - 1);
}

/**
 * The change of a figure against the period before, in whole per cent, or
 * null when the period before had nothing to compare with.
 *
 * @param int|float $now
 * @param int|float $before
 * @return int|null
 */
function pg_order_list_change($now, $before)
{
    $before = (float) $before;

    if ($before <= 0) {
        return null;
    }

    return (int) round((((float) $now - $before) / $before) * 100);
}

/**
 * The change note beside a figure of the strip: "+12%", "−8%", "0%", in the
 * strip's note ink, a rise good and a fall bad; nothing when there is no
 * period before to compare with.
 *
 * @param int|float $now
 * @param int|float $before
 * @return string HTML
 */
function pg_order_list_change_html($now, $before)
{
    $change = pg_order_list_change($now, $before);

    if ($change === null) {
        return '';
    }

    $text = ($change > 0) ? '+' . $change . '%' : (($change < 0) ? "\u{2212}" . abs($change) . '%' : '0%');
    $class = ($change > 0) ? ' is-good' : (($change < 0) ? ' is-bad' : '');
    $title = lang('Against the period before, of the same length');

    return '<span class="pg-figure-note pg-tabular' . $class . '" title="' . h($title) . '">' . h($text) . '<span class="visually-hidden"> ' . h($title) . '</span></span>';
}

/**
 * The sentence under a total of orders that keeps the refunded money: how
 * much of it was refunded and what is left without it, the figure the
 * Customers Report and the profit screens start from. Nothing when no order
 * in the total has a refund.
 *
 * @param int $total    minor units, base currency
 * @param int $refunded minor units, base currency, part of $total
 * @return string HTML
 */
function pg_order_list_refunded_note_html($total, $refunded)
{
    if ((int) $refunded <= 0) {
        return '';
    }

    return '<p class="pg-text-meta fg-secondary my-3">' . lang(array(
        'string' => 'The total still holds {var:1} refunded on these orders; without it {var:2} is left.',
        'vars' => array(prepare_amount((int) $refunded / 100), prepare_amount(((int) $total - (int) $refunded) / 100)),
    )) . '</p>';
}

/**
 * The product of the Orders list's product filter (product_id=), or 0 for
 * none. Edit Product's Performance card links to it: one product by its id,
 * where the Product Name search also matches other SKUs and names holding
 * the typed text. Pure.
 *
 * @param mixed $value the session's or request's value
 * @return int
 */
function pg_order_list_product_id($value)
{
    if (!is_string($value) && !is_int($value)) {
        return 0;
    }

    $value = trim((string) $value);

    return (preg_match('/^[0-9]+$/', $value) === 1) ? (int) $value : 0;
}

/**
 * The product filter's condition ("AND (…)", '' for none): the orders that
 * hold a line of the product, the same lines the Performance card counts.
 * A subquery, so neither the list nor its exports repeat an order. With
 * $bundles the orders of a bundle the product was sold in as well
 * (order_item_components), which the card does not count. Pure.
 *
 * @param int    $product_id pg_order_list_product_id()
 * @param string $active     pg_order_item_active_sql('order_items'): only the
 *                           lines in the cart, not the saved ones
 * @param bool   $bundles    the bundles too
 * @return string
 */
function pg_order_list_product_sql($product_id, $active, $bundles = false)
{
    $product_id = (int) $product_id;

    if ($product_id <= 0) {
        return '';
    }

    $own = "(orders.id IN (SELECT order_items.order_id FROM order_items WHERE order_items.product_id = '" . $product_id . "'" . (string) $active . "))";

    if (!$bundles) {
        return ' AND ' . $own;
    }

    return ' AND (' . $own . " OR (orders.id IN (SELECT order_item_components.order_id FROM order_item_components WHERE order_item_components.product_id = '" . $product_id . "')))";
}

/**
 * The Product Name search's part for bundles (" OR (…)", '' before the
 * bundles exist): the lines of a bundle that held a product whose SKU or name
 * matches. Pure.
 *
 * @param string $pattern the quoted LIKE pattern
 * @param bool   $ready   order_item_components exists
 * @return string
 */
function pg_order_list_bundle_name_sql($pattern, $ready, $titled = false)
{
    if (!$ready) {
        return '';
    }

    return ' OR (order_items.id IN (SELECT order_item_components.order_item_id FROM order_item_components'
        . ($titled ? ' LEFT' : ' INNER') . ' JOIN products ON products.id = order_item_components.product_id'
        . ' WHERE (products.name LIKE ' . $pattern . ') OR (products.short_description LIKE ' . $pattern . ')'
        . ($titled ? ' OR (order_item_components.product_title LIKE ' . $pattern . ')' : '') . '))';
}

/**
 * The line above the Orders table while the product filter is set: which
 * product it is, a link that takes the orders of its bundles in or out when
 * it was sold in one, and a link that takes the filter off. '' for none. Pure.
 *
 * @param int    $product_id
 * @param string $name products.short_description ('' when none or deleted)
 * @param string $sku  products.name ('' when deleted)
 * @param string $list_tab the page's key (pg_list_tab_keep())
 * @param bool|null $bundles the orders of its bundles are in the list; null
 *                           when it was never sold in one
 * @return string HTML
 */
function pg_order_list_product_note_html($product_id, $name, $sku, $list_tab = '', $bundles = null)
{
    $product_id = (int) $product_id;

    if ($product_id <= 0) {
        return '';
    }

    $name = trim((string) $name);
    $sku = trim((string) $sku);
    $label = ($name !== '') ? $name . (($sku !== '') ? ' (' . $sku . ')' : '') : (($sku !== '') ? $sku : '#' . $product_id);

    return '<p class="pg-text-meta pg-orders-hidden-note"><i class="bi bi-funnel" aria-hidden="true"></i> '
        . h($bundles
            ? lang(array('string' => 'Orders of the product {var:1} and of the bundles it was sold in', 'vars' => array($label)))
            : lang(array('string' => 'Orders of the product {var:1}', 'vars' => array($label))))
        . (($bundles === null) ? '' : ' <a class="pg-link-secondary" href="view_orders.php?product_bundles=' . ($bundles ? '' : '1') . pg_order_list_tab_query($list_tab) . '">'
            . h($bundles ? lang('Leave the bundles out') : lang('Show the orders of its bundles too')) . '</a>')
        . ' <a class="pg-link-secondary" href="view_orders.php?product_id=' . pg_order_list_tab_query($list_tab) . '">' . h(lang('Show every product')) . '</a></p>';
}

/**
 * The Type the Orders list opens on while its session holds none: every
 * type, so a counter sale or a marketplace order is never hidden behind a
 * filter nobody set. The Type filter still narrows it.
 *
 * @return string a value of the list's Type filter
 */
function pg_order_list_default_type()
{
    return 'any';
}

/**
 * A filter fragment of the Orders list ("AND (…)", or '' for none) as a
 * condition of its own, for a count that takes it apart: "1 = 1" for none.
 * Pure.
 *
 * @param string $fragment
 * @return string SQL
 */
function pg_order_list_condition_sql($fragment)
{
    $condition = trim(preg_replace('/^\s*AND\s+/i', '', (string) $fragment));

    return ($condition === '') ? '1 = 1' : '(' . $condition . ')';
}

/**
 * The one count of what the Type and Status filters hide: the orders of the
 * list's dates and search (its joins and WHERE, other filters kept) with
 * Type off, with Status off and with both off, each order once.
 *
 * @param string $from_where  "FROM orders … WHERE …" with the list's joins
 * @param string $sql_status  the Status fragment ("AND (…)" or '')
 * @param string $sql_type    the Type fragment ("AND (…)" or '')
 * @param string $sql_other   the other filters' fragments, kept in all three
 * @return string SQL answering without_type, without_status, without_both
 */
function pg_order_list_hidden_counts_sql($from_where, $sql_status, $sql_type, $sql_other = '')
{
    return "SELECT
            COUNT(DISTINCT IF(" . pg_order_list_condition_sql($sql_status) . ", orders.id, NULL)) AS without_type,
            COUNT(DISTINCT IF(" . pg_order_list_condition_sql($sql_type) . ", orders.id, NULL)) AS without_status,
            COUNT(DISTINCT orders.id) AS without_both
        $from_where
        $sql_other";
}

/**
 * What the Orders list says about the orders its filters hide. Pure.
 *
 * - "none": no order at all in the dates and search; the empty state with
 *   "Add order".
 * - "empty": the filters hide every order; the empty state carries the line.
 * - "note": rows are shown and more are hidden; a quiet line above them.
 * - "": nothing is hidden, nothing is said.
 *
 * A link is offered only when it would add rows: "all_types" when the list
 * without Type has more, "every_status" when the list without Status has
 * more, "all" (both off) only when neither one alone adds any.
 *
 * @param int $shown          the orders the list shows
 * @param int $without_type   the same with the Type filter off
 * @param int $without_status the same with the Status filter off
 * @param int $without_both   the same with both off
 * @return array array('state' => string, 'hidden' => int, 'all_types' => bool,
 *               'every_status' => bool, 'all' => bool)
 */
function pg_order_list_hidden_note($shown, $without_type, $without_status, $without_both)
{
    $shown = max(0, (int) $shown);
    $hidden = max(0, (int) $without_both - $shown);
    $all_types = ((int) $without_type > $shown);
    $every_status = ((int) $without_status > $shown);
    $note = array('state' => '', 'hidden' => $hidden, 'all_types' => false, 'every_status' => false, 'all' => false);

    if ($hidden === 0) {
        $note['state'] = ($shown === 0) ? 'none' : '';

        return $note;
    }

    $note['state'] = ($shown === 0) ? 'empty' : 'note';
    $note['all_types'] = $all_types;
    $note['every_status'] = $every_status;
    $note['all'] = (!$all_types && !$every_status);

    return $note;
}

/**
 * The links of the hidden line, each keeping the dates and the search (both
 * live in the list's session): "Show all types", "Show every status", or
 * "Show all types and statuses" when only both together add rows. Pure.
 *
 * @param array  $note  pg_order_list_hidden_note()'s answer
 * @param string $class the links' class
 * @param string $list_tab the page's key (pg_list_tab_keep())
 * @return string[] HTML links
 */
function pg_order_list_hidden_links(array $note, $class, $list_tab = '')
{
    $tab = pg_order_list_tab_query($list_tab);
    $links = array();

    if (!empty($note['all_types'])) {
        $links[] = '<a class="' . h($class) . '" href="view_orders.php?type=any' . $tab . '">' . h(lang('Show all types')) . '</a>';
    }

    if (!empty($note['every_status'])) {
        $links[] = '<a class="' . h($class) . '" href="view_orders.php?status=any' . $tab . '">' . h(lang('Show every status')) . '</a>';
    }

    if (!empty($note['all'])) {
        $links[] = '<a class="' . h($class) . '" href="view_orders.php?type=any&amp;status=any' . $tab . '">' . h(lang('Show all types and statuses')) . '</a>';
    }

    return $links;
}

/**
 * The hidden line's sentence. Pure.
 *
 * @param int $hidden
 * @return string text
 */
function pg_order_list_hidden_text($hidden)
{
    return ((int) $hidden === 1)
        ? lang('One order of these dates is hidden by the filters.')
        : lang(array('string' => '{var:1} orders of these dates are hidden by the filters.', 'vars' => array(pg_format_number((int) $hidden, 0))));
}

/**
 * What stands in place of the Orders table when it has no row, or above it
 * when the filters hide some: the look's empty screen (Design examples,
 * "Empty screen") or a quiet line. '' when there is nothing to say. Pure.
 *
 * With nothing in the dates the empty screen says so and offers "Add order";
 * when a quick filter, the profit filter or an advanced filter narrowed the
 * dates, it names them instead, as they are what to change.
 *
 * @param array $note      pg_order_list_hidden_note()'s answer
 * @param bool  $can_add   whether the viewer may open the counter (add_order.php)
 * @param bool  $narrowed  whether a filter other than Type and Status is set
 * @param string $list_tab the page's key (pg_list_tab_keep())
 * @return string HTML
 */
function pg_order_list_hidden_html(array $note, $can_add, $narrowed = false, $list_tab = '')
{
    $empty = function ($tone, $icon, $title, $text, $actions) {
        return '<div class="pg-card pg-orders-empty"><div class="ws-empty-screen">'
            . '<span class="pg-icon-tile ws-empty-screen-tile pg-tone-' . $tone . '" aria-hidden="true"><i class="bi ' . $icon . '"></i></span>'
            . '<div class="pg-title-section ws-empty-screen-title">' . h($title) . '</div>'
            . '<p class="pg-text-2 ws-empty-screen-text">' . h($text) . '</p>'
            . (($actions !== '') ? '<div class="d-flex flex-wrap justify-content-center gap-2 mt-2">' . $actions . '</div>' : '')
            . '</div></div>';
    };

    switch ($note['state'] ?? '') {
        case 'none':
            if ($narrowed) {
                return $empty('gray', 'bi-funnel', lang('No order matches the filters'), lang('No order of these dates matches the search and the filters.'), '');
            }

            return $empty('blue', 'bi-receipt', lang('No orders in these dates'), lang('Orders from the site, the marketplaces and the counter show here.'),
                $can_add ? '<a class="pg-button pg-button-quiet pg-button-sm" href="add_order.php"><i class="bi bi-cart-plus" aria-hidden="true"></i>' . h(lang('Add order')) . '</a>' : '');

        case 'empty':
            return $empty('gray', 'bi-funnel', lang('No order matches the filters'), pg_order_list_hidden_text($note['hidden']),
                implode('', pg_order_list_hidden_links($note, 'pg-button pg-button-quiet pg-button-sm', $list_tab)));

        case 'note':
            return '<p class="pg-text-meta pg-orders-hidden-note"><i class="bi bi-funnel" aria-hidden="true"></i> ' . h(pg_order_list_hidden_text($note['hidden']))
                . ' ' . implode(' · ', pg_order_list_hidden_links($note, 'pg-link-secondary', $list_tab)) . '</p>';
    }

    return '';
}
