<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reorder of the order history (order_history_reorder.php): the lines of a
 * placed order as they are added to a new cart. They go in through
 * add_order_item(), so a line is priced, sent to a recipient and refused by
 * the rules of any other add to cart.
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

// The lines of a placed order to order again: the shopper's own ones (an
// offer puts its gifts into the new cart itself). Each keeps the calendar
// event date it reserved a place on; without it the shopper would pay for the
// ticket and hold no place. product_id is null for a product that is gone.
// Lines without a recipient come first, then recipient by recipient.
// same_name counts the order's products that share the line's name, as the
// variants of a set can.
function pg_order_reorder_lines($order_id)
{
    return (array) db_items(
        "SELECT
            products.id AS product_id,
            products.enabled,
            products.selection_type,
            " . pg_order_line_title_sql() . " AS short_description,
            products.inventory,
            " . pg_stock_web_sql('products') . " AS inventory_quantity,
            products.backorder,
            order_items.product_name,
            order_items.quantity,
            order_items.price AS old_price,
            order_items.calendar_event_id,
            order_items.recurrence_number,
            order_items.id AS order_item_id,
            (SELECT COUNT(DISTINCT same.id)
                FROM order_items AS same_line
                INNER JOIN products AS same ON same.id = same_line.product_id
                WHERE same_line.order_id = order_items.order_id
                    AND " . pg_order_line_title_sql('same_line', 'same') . " = " . pg_order_line_title_sql() . ") AS same_name,
            IFNULL(ship_tos.ship_to_name, '') AS ship_to_name
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        LEFT JOIN ship_tos ON ship_tos.id = order_items.ship_to_id
        WHERE
            (order_items.order_id = '" . (int) $order_id . "')
            AND (order_items.added_by_offer = '0')
        ORDER BY order_items.ship_to_id, order_items.id");
}

// What an order pays for when its line is no goods but the money of a record:
// 'booking' (a booking's deposit), 'form' (a form's fee) or '' for any other
// order. Its line ordered again would be paid with no booking or form behind
// it.
function pg_order_reorder_paid_record($order_id)
{
    $order_id = (int) $order_id;

    if ($order_id <= 0) {
        return '';
    }

    if (pg_booking_deposit_ready() && ((int) db_value("SELECT COUNT(*) FROM bookings WHERE order_id = '" . $order_id . "'") > 0)) {
        return 'booking';
    }

    return (pg_form_payment_ready() && ((int) db_value("SELECT COUNT(*) FROM forms WHERE order_id = '" . $order_id . "'") > 0)) ? 'form' : '';
}

// What the shopper reads when that order is ordered again, '' for an order
// that can be. Plain text. Pure.
function pg_order_reorder_paid_record_message($record)
{
    if ($record === 'booking') {
        return lang('This order is the deposit of a booking. Please make a new booking.');
    }

    return ($record === 'form') ? lang('This order is the fee of a form. Please fill in the form again.') : '';
}

// Whether a line's product can be ordered now: it is still there, switched
// on and not sold out. Pure.
function pg_order_reorder_line_sold($line)
{
    if (((int) ($line['product_id'] ?? 0) <= 0) || ((int) ($line['enabled'] ?? 0) !== 1)) {
        return false;
    }

    return ((int) ($line['inventory'] ?? 0) !== 1)
        || ((int) ($line['backorder'] ?? 0) === 1)
        || ((int) ($line['inventory_quantity'] ?? 0) > 0);
}

// Seconds after a reorder in which the same order's Reorder is the same press.
define('PG_ORDER_REORDER_REPEAT_SECONDS', 10);

// Whether a Reorder repeats the one that made the session's cart: the same
// order a moment ago ($last holds from, cart and at), with that cart still
// the active one. Pure.
function pg_order_reorder_repeated($last, $order_id, $cart_id, $now)
{
    return is_array($last)
        && ((int) $order_id > 0)
        && ((int) $cart_id > 0)
        && ((int) ($last['from'] ?? 0) === (int) $order_id)
        && ((int) ($last['cart'] ?? 0) === (int) $cart_id)
        && ((int) $now - (int) ($last['at'] ?? 0) <= PG_ORDER_REORDER_REPEAT_SECONDS);
}

// What the shopper reads about the lines that did not come back, '' for
// none: each product once, by its description, else its name. Plain text. Pure.
function pg_order_reorder_left_message($lines)
{
    $names = array();

    foreach ($lines as $line) {
        $name = trim((string) ($line['short_description'] ?? ''));

        if ($name === '') {
            $name = trim((string) ($line['product_name'] ?? ''));
        }

        // Of several products of one name, the code says which one.
        $code = trim((string) ($line['product_name'] ?? ''));

        if (((int) ($line['same_name'] ?? 0) > 1) && ($code !== '') && ($code !== $name)) {
            $name .= ' (' . $code . ')';
        }

        $names[($name === '') ? lang('an item') : $name] = true;
    }

    if (!$names) {
        return '';
    }

    return lang(array('string' => 'These products cannot be ordered now and were left out: {var:1}.', 'vars' => implode(', ', array_keys($names))));
}

// The cart rules a new cart is held to (quantity limits, stock, the places
// of an event) on the order in the session, and what they said. Run before
// the shopper is sent on, so an order none of whose lines can be bought is
// found out while the cart they had is still there to go back to.
function pg_order_reorder_check()
{
    $form = new liveform('order_history_reorder');
    check_quantity($form);
    check_inventory($form);
    check_reservations($form);
    $notices = $form->get_notices();
    $form->remove_form();

    return $notices;
}

// Whether the prices of a placed order can be held against a new cart's: both
// in one currency, and both with the tax inside or both without it. Pure but
// for pg_order_amount_currency().
function pg_order_reorder_prices_comparable($order, $cart_currency, $base, $include_tax)
{
    return (pg_order_amount_currency((array) $order, $base) === pg_order_currency_code(($cart_currency === '') ? $base : $cart_currency))
        && ((bool) (int) ($order['prices_include_tax'] ?? 0) === (bool) $include_tax);
}

// The lines that came back at another price than they were ordered at: line
// id => name, from, to. $lines hold line, name and old_price, $prices the new
// lines' price by id. Two old lines that became one are told only when the
// price is neither's. Pure.
function pg_order_reorder_price_moves($lines, $prices)
{
    $moves = array();
    $kept = array();

    foreach ($lines as $line) {
        $id = (int) $line['line'];

        if (!isset($prices[$id])) {
            continue;
        }

        if ((int) $prices[$id] === (int) $line['old_price']) {
            $kept[$id] = true;
        }

        $moves[$id] = array('name' => (string) $line['name'], 'from' => (int) $line['old_price'], 'to' => (int) $prices[$id]);
    }

    return array_diff_key($moves, $kept);
}

// What the shopper reads about the prices that are not the old order's any
// more, in the sentence an open cart says it with. The offers are weighed
// first, so a quantity price or a campaign counts as the price. HTML.
function pg_order_reorder_price_notices($order_id, $old_order, $lines)
{
    $market = pg_market_cart($order_id);
    $base = defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '';

    if (!$lines || !pg_order_reorder_prices_comparable($old_order, (string) ($market['code'] ?? ''), $base, pg_prices_include_tax())) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_product_changes.php');
    update_order_item_prices();
    apply_offers_to_cart();

    $prices = array();

    foreach ((array) db_items("SELECT id, price FROM order_items WHERE order_id = '" . (int) $order_id . "'") as $row) {
        $prices[(int) $row['id']] = (int) $row['price'];
    }

    $moves = pg_order_reorder_price_moves($lines, $prices);

    return $moves ? pg_cart_price_change_sentences($order_id, $moves) : array();
}
