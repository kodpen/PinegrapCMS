<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The order a return is exchanged into ("Make the exchange order" on View
 * Return): what its lines cost, and how the return's worth is set against
 * them.
 *
 * Loaded by the return's screen where it is needed, never by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange.php');

/**
 * What an exchange order comes to: each piece costs what the buyer paid for
 * the returned one, plus or less today's difference of the two variants.
 *
 * What was paid is asked of the refund's own function line by line, with the
 * lines before counted as given back, so the lines add up to exactly what the
 * return is worth: an exchange at the same price leaves no cent open. The
 * buyer's share of the first order's discount stays a discount, so the lines
 * keep the price they were sold at. Pure.
 *
 * @param array $sale    the first order: lines (as pg_return_refund_estimate()
 *                       takes them), discount, tax (orders.tax), include
 *                       (orders.prices_include_tax), step (pg_order_money_step())
 * @param array $wanted  order item id => quantity, difference (one piece,
 *                       minor units, below zero for a cheaper variant), rate
 *                       (the tax rate of the new line)
 * @param array $earlier order item id => how many earlier refunds gave back
 * @return array lines (order item id => price, quantity, tax_total before the
 *               discount as order_items keeps it, rate), subtotal, discount,
 *               tax, total; minor units
 */
function pg_return_exchange_order_price(array $sale, array $wanted, array $earlier = array())
{
    $step = max(1, (int) $sale['step']);
    $include = !empty($sale['include']);
    $answer = array('lines' => array(), 'subtotal' => 0, 'discount' => 0, 'tax' => 0, 'total' => 0);

    // Without tax lines and order tax the estimate is the goods alone.
    $goods = array_map(function ($line) {
        return array('tax_total' => 0, 'tax_rate' => null) + $line;
    }, $sale['lines']);

    foreach ($wanted as $id => $want) {
        $line = $sale['lines'][$id];
        $quantity = (int) $want['quantity'];
        $rate = (float) $want['rate'];
        $back = array($id => $quantity);

        $net = pg_return_refund_estimate($goods, $back, $sale['discount'], $step, 0, $earlier, 0);
        $worth = $include ? $net : pg_return_refund_estimate($sale['lines'], $back, $sale['discount'], $step, $sale['tax'], $earlier, 0);
        $earlier[$id] = ($earlier[$id] ?? 0) + $quantity;

        $price = max(0, (int) $line['price'] + (int) $want['difference']);
        $gross = $price * $quantity;
        $charged = max(0, min($gross, $net + $gross - (int) $line['price'] * $quantity));

        $on = function ($amount) use ($rate, $step, $include) {
            return $include ? (int) pg_tax_inside($amount, $rate, $step) : (int) pg_round_to_step((int) pg_tax_apply_rate($amount, $rate), $step);
        };

        // At the same price and rate the tax paid on the returned pieces goes
        // on, to the cent; every other line is taxed anew.
        $same = !$include && ($charged === $net) && (abs($rate - (float) ($line['tax_rate'] ?? 0)) <= 0.0005);
        $tax = $same ? max(0, $worth - $net) : $on($charged);

        $answer['lines'][$id] = array('price' => $price, 'quantity' => $quantity, 'tax_total' => $on($gross), 'rate' => $rate);
        $answer['subtotal'] += $gross;
        $answer['discount'] += $gross - $charged;
        $answer['tax'] += $tax;
        $answer['total'] += $charged + ($include ? 0 : $tax);
    }

    return $answer;
}

/**
 * The price of an equal exchange of all that came back, at what the return is
 * worth. A return of an invoiced order is worth what its return invoice comes
 * to, and that document shares the tax out its own way: a cent or two away
 * from the order's own figures, which the buyer would owe, or the shop. The
 * tax takes the difference, the discount where the prices hold the tax. Pure.
 *
 * @param array    $priced   pg_return_exchange_order_price()'s, for every line
 *                           of the return
 * @param array    $sale     as that function takes it
 * @param array    $wanted   as that function takes it
 * @param array    $earlier  as that function takes it
 * @param int|null $estimate what the return is worth (pg_return_refund_plan())
 * @return array $priced
 */
function pg_return_exchange_order_even(array $priced, array $sale, array $wanted, array $earlier, $estimate)
{
    $gap = (int) $estimate - $priced['total'];

    if (($estimate === null) || ($gap === 0) || (abs($gap) > (count($wanted) + 1) * max(1, (int) $sale['step']))
        || (pg_return_refund_estimate($sale['lines'], array_map(function ($want) {
            return (int) $want['quantity'];
        }, $wanted), $sale['discount'], $sale['step'], $sale['tax'], $earlier, $sale['include']) !== $priced['total'])) {
        return $priced;
    }

    if (empty($sale['include']) && ($priced['tax'] > 0) && ($priced['tax'] + $gap > 0)) {
        $priced['tax'] += $gap;

        // Without a discount the lines' tax is the order's.
        if ($priced['discount'] === 0) {
            $taxes = array_map(function ($line) {
                return $line['tax_total'];
            }, $priced['lines']);
            $most = array_search(max($taxes), $taxes, true);
            $priced['lines'][$most]['tax_total'] += $priced['tax'] - array_sum($taxes);
        }
    } elseif (!empty($sale['include']) && ($priced['discount'] - $gap >= 0)) {
        $priced['discount'] -= $gap;
    } else {
        return $priced;
    }

    $priced['total'] += $gap;

    return $priced;
}

/**
 * How a return's worth is set against what the exchange order costs. Pure.
 *
 * @param int $worth what the return can still pay, minor units
 * @param int $total what the order costs, its shipping in it
 * @return array{paid:int, due:int, back:int} what the return pays, what the
 *               buyer still owes, what goes back to the buyer
 */
function pg_return_exchange_order_settle($worth, $total)
{
    $worth = max(0, (int) $worth);
    $total = max(0, (int) $total);
    $paid = min($worth, $total);

    return array('paid' => $paid, 'due' => $total - $paid, 'back' => $worth - $paid);
}


/**
 * Whether the shop charges the delivery of an exchange order as the checkout
 * charges it (Site Settings, E-Commerce: a config_text row, free without it).
 *
 * @return bool
 */
function pg_return_exchange_delivery_charged()
{
    return trim((string) pg_config_text('return_exchange_delivery')) === '1';
}

/**
 * The exchange order a return was made into. One that was cancelled, or never
 * completed, is none: the return is free again.
 *
 * @param array $return an order_returns row; exchange_made is taken from it
 *                      (pg_return_exchange_rows())
 * @return array|null id, order_number, status, total, gift_card_short, charged_currency, user_id, type, contact_id, follows_kind, return_paid
 */
function pg_return_exchange_order($return)
{
    if (array_key_exists('exchange_made', $return)) {
        return $return['exchange_made'];
    }

    $order_id = (int) ($return['exchange_order_id'] ?? 0);

    if (($order_id <= 0) || !pg_schema_has('orders', 'follows_order_id')) {
        return null;
    }

    $order = db_item("SELECT id, order_number, status, total, gift_card_short, charged_currency, user_id, type, contact_id, follows_kind, return_paid FROM orders
        WHERE (id = '" . $order_id . "') AND (follows_kind = 'exchange') AND (status NOT IN ('incomplete', 'cancelled'))");

    return $order ? $order : null;
}

/**
 * Whether a return's worth went into its exchange order to the last cent, so
 * that no money is left to give back. Goods that cost the buyer nothing, those
 * of an order sent again, are worth nothing: their exchange order settles them.
 * Nor is a part left that the buyer never paid, the difference their own
 * exchange order still waits for.
 *
 * @param array $return order_returns row; exchange_settled is taken from it
 *                      when the caller asked before
 * @return bool
 */
function pg_return_exchange_settled($return)
{
    if (isset($return['exchange_settled'])) {
        return (bool) $return['exchange_settled'];
    }

    if (pg_return_exchange_order($return) === null) {
        return false;
    }

    $loaded = isset($return['items']) ? $return : pg_return_load((int) $return['id']);
    $plan = $loaded ? pg_return_refund_plan($loaded) : null;

    if ($plan === null) {
        return false;
    }

    if ($plan['exchanged'] <= 0) {
        return ($plan['rest'] <= 0) && ((int) ($plan['estimate'] ?? 1) <= 0);
    }

    if (($plan['rest'] <= 0) || ((int) ($plan['credit_remaining'] ?? 1) > 0)) {
        return $plan['rest'] <= 0;
    }

    // An order paid in part, with nothing of it left beyond the goods the
    // buyer keeps: the rest is what they never paid.
    if (!empty($plan['part'])) {
        return true;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

    return $plan['rest'] <= (int) pg_order_return_paid_row(array('id' => $plan['order']['id']))['gift_card_short'];
}

/**
 * Whether a return marked refunded still owes the buyer money: the exchange
 * order it paid was cancelled, or another took its place and cost less. Only
 * its refund, or a further exchange, ends that.
 *
 * @param array $return order_returns row; exchange_owes is taken from it when
 *                      the caller asked before
 * @return bool
 */
function pg_return_exchange_owes($return)
{
    if (isset($return['exchange_owes'])) {
        return (bool) $return['exchange_owes'];
    }

    if (!pg_return_exchange_freed($return)) {
        return false;
    }

    $loaded = isset($return['items']) ? $return : pg_return_load((int) $return['id']);
    $plan = $loaded ? pg_return_refund_plan($loaded) : null;

    return ($plan !== null) && pg_return_refund_order_open($plan['order']['status']) && (min((int) $plan['rest'], (int) $plan['credit_remaining']) > 0);
}

/**
 * Such a return as one that waits for its refund, for whoever reads its
 * status: it was marked refunded with the exchange, not with money.
 *
 * @param array $return order_returns row
 * @return array the row, unchanged when it owes nothing
 */
function pg_return_exchange_reopened($return)
{
    if (!pg_return_exchange_owes($return)) {
        return $return;
    }

    return array('status' => pg_return_without_goods($return) ? 'approved' : 'received', 'refunded_at' => 0, 'exchange_owes' => true, 'exchange_settled' => false) + $return;
}

/**
 * The returns marked refunded that owe the buyer money.
 *
 * @return int[] ids
 */
function pg_return_exchange_owing_ids()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

    if (!pg_order_return_paid_ready() || !pg_schema_has('order_returns', 'exchange_order_id')) {
        return array();
    }

    $rows = (array) db_items("SELECT order_returns.* FROM order_returns
        INNER JOIN orders ON orders.id = order_returns.exchange_order_id
        WHERE (order_returns.status = 'refunded') AND (orders.follows_kind = 'exchange') AND (orders.return_paid > 0)
            AND ((orders.status = 'cancelled') OR (orders.order_date > order_returns.refunded_at))");

    return array_map('intval', array_column(array_filter($rows, 'pg_return_exchange_owes'), 'id'));
}

/**
 * Return rows with what their exchange orders say, read for all of them at
 * once: exchange_made (pg_return_exchange_order()), for a return not
 * refunded yet exchange_settled (pg_return_exchange_settled()), and for one
 * whose refund stands exchange_owes (pg_return_exchange_owes()). The
 * refund's own function works out what the goods are worth; a return whose
 * figure needs more than the order's lines (parts of a set the buyer kept, an
 * invoice, a price not paid yet, an order a move of the currency has not
 * reached) is asked of its refund plan on its own.
 *
 * @param array $returns order_returns rows; the others are left as they are
 * @return array the rows, their keys kept
 */
function pg_return_exchange_rows(array $returns)
{
    $list = function ($values) { return implode(',', array_unique(array_map('intval', $values))); };
    $keyed = function ($rows) { return array_column((array) $rows, null, 'id'); };
    $exchanged = array_filter($returns, function ($return) { return (int) ($return['exchange_order_id'] ?? 0) > 0; });

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock.php');

    if (!$exchanged || !pg_schema_has('orders', 'follows_order_id') || !pg_order_return_paid_ready()) {
        return $returns;
    }

    $made = $keyed(db_items("SELECT id, order_number, status, total, gift_card_short, charged_currency, user_id, type, contact_id, follows_kind, return_paid, order_date FROM orders
        WHERE (id IN (" . $list(array_column($exchanged, 'exchange_order_id')) . ")) AND (follows_kind = 'exchange') AND (status <> 'incomplete')"));
    $open = array();

    foreach ($exchanged as $key => $return) {
        $order = $made[(int) $return['exchange_order_id']] ?? null;
        $standing = ($order !== null) && ((string) $order['status'] !== 'cancelled');
        $returns[$key]['exchange_made'] = $standing ? $order : null;

        // The few others are asked one by one.
        if (($order === null) || ($standing && ((int) $order['order_date'] <= (int) ($return['refunded_at'] ?? 0)))) {
            $returns[$key]['exchange_owes'] = false;
        }

        if (($returns[$key]['exchange_made'] !== null) && ((int) ($return['refunded_at'] ?? 0) <= 0)) {
            $open[$key] = $return;
        }
    }

    if (!$open) {
        return $returns;
    }

    $order_ids = $list(array_column($open, 'order_id'));
    $orders = $keyed(db_items("SELECT id, discount, tax, charged_currency, gift_card_short,
        " . (pg_schema_has('orders', 'prices_include_tax') ? 'prices_include_tax' : '0 AS prices_include_tax') . ",
        " . (pg_schema_has('orders', 'erp_invoice_id') ? 'erp_invoice_id' : '0 AS erp_invoice_id') . "
        FROM orders WHERE id IN (" . $order_ids . ")"));
    $lines = array();
    $back = array();
    $earlier = array();

    foreach ((array) db_items("SELECT order_items.id, order_items.order_id, order_items.price, order_items.quantity, order_items.tax_total,
            " . (pg_schema_has('order_items', 'tax_rate') ? 'order_items.tax_rate,' : '') . " (COALESCE(products.selection_type, '') = 'donation') AS donation
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id IN (" . $order_ids . ")) AND (order_items.saved_for_later = 0)
        ORDER BY order_items.id") as $line) {
        $lines[(int) $line['order_id']][(int) $line['id']] = array('donation' => (bool) $line['donation']) + $line;
    }

    foreach ((array) db_items("SELECT order_returns.id, order_returns.order_id, order_returns.refunded_at, order_return_items.order_item_id, order_return_items.quantity
        FROM order_returns
        INNER JOIN order_return_items ON order_return_items.return_id = order_returns.id
        WHERE order_returns.order_id IN (" . $order_ids . ")") as $item) {
        $line = (int) $item['order_item_id'];

        if ((int) $item['refunded_at'] > 0) {
            $earlier[(int) $item['order_id']][$line] = ($earlier[(int) $item['order_id']][$line] ?? 0) + (int) $item['quantity'];
        } else {
            $back[(int) $item['id']][$line] = ($back[(int) $item['id']][$line] ?? 0) + (int) $item['quantity'];
        }
    }

    $kept = pg_return_stock_part_rows(array_column($open, 'id'));
    $discounts = pg_order_line_discounts(array_keys($lines));
    $erp = defined('ERP_ENABLED') && ERP_ENABLED;

    foreach ($open as $key => $return) {
        $order_id = (int) $return['order_id'];
        $order = $orders[$order_id] ?? null;

        if (($order === null) || (pg_order_open_move() !== null) || ($erp && ((int) $order['erp_invoice_id'] > 0))) {
            continue;
        }

        $code = pg_order_currency_code($order['charged_currency']);
        $paid = pg_order_return_paid($returns[$key]['exchange_made']);
        $worth = pg_return_refund_estimate(pg_order_discount_order_lines($lines[$order_id] ?? array(), $order_id, $discounts[$order_id] ?? array()), $back[(int) $return['id']] ?? array(), (int) $order['discount'],
            ($code === '') ? pg_shop_money_step() : pg_currency_minor_step($code), (int) $order['tax'], $earlier[$order_id] ?? array(), $order['prices_include_tax']);

        // Kept parts only lower the figure: a worth all paid stays so.
        if ($worth <= $paid) {
            $returns[$key]['exchange_settled'] = true;
        } elseif (($paid <= 0) || (!$erp && ((int) $order['gift_card_short'] <= 0) && empty($kept[(int) $return['id']]))) {
            $returns[$key]['exchange_settled'] = false;
        }
    }

    return $returns;
}

/**
 * The part of a variant's price difference a line is charged: the whole of
 * it, or what is left without the tax it holds where the line's buyer paid
 * none. Pure.
 *
 * @param int|null $difference minor units, null when not known
 * @param bool     $include    the order's prices hold their tax
 * @param float    $charged    the tax rate the new line is charged at
 * @param float    $own        the rate the product's price holds
 * @param int      $step
 * @return int|null
 */
function pg_return_exchange_difference_charged($difference, $include, $charged, $own, $step)
{
    if (($difference === null) || !$include || ($charged > 0) || ($own <= 0)) {
        return $difference;
    }

    return (($difference < 0) ? -1 : 1) * (int) pg_price_without_tax(abs($difference), $own, $step);
}

/**
 * A return as the exchange card shows it and the press reads it again: its
 * lines with the variants each can be exchanged for now, what it is worth and
 * why no order can be made.
 *
 * @param array $return pg_return_load()'s
 * @param int   $now
 * @return array|null null where the card has no place: a marketplace's order,
 *                    a counter sale, an order that is gone, a database not
 *                    updated yet. Else return_id, first (pg_order_follow_first()), plan,
 *                    sale and earlier (pg_return_exchange_order_price()),
 *                    worth, charged (delivery), refusal (plain text, '' when
 *                    an order can be made) and lines: order item id => id,
 *                    name, product_id, gift_card, quantity, pieces (the
 *                    numbers of those that come back, empty while not said),
 *                    wish, exchanges
 *                    (product id => label, difference, rate, name)
 */
function pg_return_exchange_order_read($return, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

    $order_id = (int) $return['order_id'];

    if (!pg_order_return_paid_ready() || !pg_schema_has('order_returns', 'exchange_order_id') || !pg_order_follow_ready() || !pg_return_exchange_open($order_id)) {
        return null;
    }

    $first = pg_order_follow_first($order_id);
    $plan = $first ? pg_return_refund_plan($return) : null;

    if (($plan === null) || $plan['counter'] || ((string) ($first['order']['type'] ?? '') === 'marketplace')) {
        return null;
    }

    $lines = array();
    $sold = array();

    foreach ($first['lines'] as $id => $row) {
        $sold[$id] = array(
            'product_id' => (int) $row['product_id'],
            'price'      => (int) $row['price'],
            'quantity'   => (int) $row['quantity'],
            'tax_total'  => (int) $row['tax_total'],
            'tax_rate'   => $row['tax_rate'] ?? null,
            'donation'   => ((string) $row['selection_type'] === 'donation'),
        );
    }

    foreach ((array) $return['items'] as $item) {
        $id = (int) $item['order_item_id'];

        // A set whose every part the buyer kept did not come back, and one of
        // which kept parts come later is back already.
        if (!isset($first['lines'][$id]) || isset($plan['kept']['whole'][$id]) || ((int) $item['quantity'] <= 0)) {
            continue;
        }

        $lines[$id] = array(
            'id'         => $id,
            'name'       => (string) $item['name'],
            'product_id' => (int) $first['lines'][$id]['product_id'],
            'gift_card'  => $first['lines'][$id]['gift_card'],
            'quantity'   => (int) $item['quantity'],
            'returnable' => (int) $item['quantity'],
            'pieces'     => (array) ($item['pieces'] ?? array()),
            'wish'       => (int) ($item['exchange_product_id'] ?? 0),
            'exchanges'  => array(),
        );
    }

    $include = !empty($first['order']['prices_include_tax']);
    $products = array();
    $offered = pg_return_exchange_lines($lines, $order_id);

    foreach ($offered as $line) {
        foreach ($line['exchanges'] as $exchange) {
            $products[(int) $exchange['product_id']] = array();
        }
    }

    foreach ($products ? (array) db_items("SELECT id, name, taxable, tax_rate" . (pg_schema_has('products', 'tax_class') ? ', tax_class' : '') . "
        FROM products WHERE id IN (" . implode(',', array_keys($products)) . ")") : array() as $row) {
        $products[(int) $row['id']] = $row;
    }

    foreach ($offered as $id => $line) {
        foreach ($line['exchanges'] as $exchange) {
            $product = $products[(int) $exchange['product_id']];

            if (!$product) {
                continue;
            }

            $rate = pg_order_follow_rate($first, $id, $product, $now);
            $lines[$id]['exchanges'][(int) $exchange['product_id']] = array(
                'label'      => (string) $exchange['label'],
                'name'       => (string) $product['name'],
                'rate'       => $rate,
                'difference' => pg_return_exchange_difference_charged($exchange['difference'], $include, (float) $rate,
                    $include ? (float) pg_subscription_own_rate($product) : 0.0, $first['step']),
            );
        }
    }

    // A refund nobody knows the end of may have sent this money already.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_attempts.php');
    $held = pg_refund_attempt_open($order_id);

    return array(
        'return_id' => (int) $return['id'],
        'first'   => $first,
        'plan'    => $plan,
        'lines'   => $lines,
        'sale'    => array(
            'lines'    => pg_order_discount_order_lines($sold, $order_id),
            'discount' => (int) $first['order']['discount'],
            'tax'      => (int) $first['order']['tax'],
            'include'  => $include,
            'step'     => $first['step'],
        ),
        'earlier' => pg_return_refunded_quantities($order_id, (int) $return['id']),
        'worth'   => max(0, min((int) $plan['rest'], (int) $plan['credit_remaining'])),
        'charged' => pg_return_exchange_delivery_charged(),
        'refusal' => ($held !== null) ? pg_refund_attempt_held_text($plan['order'], $held) : pg_return_exchange_order_refusal($return, $plan, $lines, pg_base_move_waits()),
    );
}

/**
 * Why no exchange order can be made from a return now. Pure, but for lang().
 *
 * @param array $return an order_returns row
 * @param array $plan   pg_return_refund_plan()'s
 * @param array $lines  pg_return_exchange_order_read()'s
 * @param bool  $moving the base currency is being changed
 * @return string plain text, '' when one can be made
 */
function pg_return_exchange_order_refusal($return, array $plan, array $lines, $moving)
{
    if (!pg_return_exchange_freed($return)
        && (!in_array((string) $return['status'], array('approved', 'shipped', 'received'), true) || ((int) $return['refunded_at'] > 0))) {
        return lang('An exchange order is made from a return that was approved and not refunded.');
    }

    if (!pg_return_refund_order_open($plan['order']['status'])) {
        return lang('The order was cancelled: its money goes back with the cancellation, not with the return.');
    }

    if ($moving) {
        return lang('The base currency is being changed. Make the exchange order when that is finished.');
    }

    if ($plan['payment_waiting']) {
        return lang('The payment of this order has not arrived yet, so the return cannot pay for another one.');
    }

    if (((int) $plan['estimate'] > 0) && ((int) $plan['credit_remaining'] <= 0)) {
        $part = (array) ($plan['part'] ?? array());

        // Paid in part, and no more than the goods the buyer keeps come to.
        if (((int) ($part['received'] ?? 0) > 0) && ((int) $part['received'] <= (int) $part['kept'])) {
            return lang(array('string' => '{var:1} was received for this order, and what the customer keeps of it comes to {var:2}, shipping and fees included: nothing of it is left to pay for another order.',
                'vars' => array(pg_return_money_text((int) $part['received'], $plan['order']), pg_return_money_text((int) $part['kept'], $plan['order']))))
                . (((int) $part['open'] > 0) ? ' ' . lang('If the rest of the payment has arrived, record its receipt first.') : '');
        }

        return lang('The money of this order went back already, so the return cannot pay for another one.');
    }

    if (!$lines && !empty($plan['kept']['whole'])) {
        return lang('The buyer kept every part of these products, so nothing came back to exchange.');
    }

    if (!array_filter(array_column($lines, 'exchanges'))) {
        return lang('None of these products has another size or colour that can be bought now.');
    }

    // A refund by lines gave the money of these same pieces back.
    if (((int) $plan['estimate'] > 0) && ((int) ($plan['went'] ?? 0) > 0) && ((int) $plan['rest'] <= 0)) {
        return lang('The money of this order went back already, so the return cannot pay for another one.');
    }

    return '';
}

/**
 * What a form or a call chose for each line. A line it did not name keeps
 * the buyer's wish while that can be bought. Pure.
 *
 * @param array $lines  pg_return_exchange_order_read()'s
 * @param mixed $posted fields named exchange_to_<line>; null for none sent
 * @return array order item id => product id, 0 for money back
 */
function pg_return_exchange_order_choice(array $lines, $posted)
{
    $choice = array();

    foreach ($lines as $id => $line) {
        $sent = is_array($posted) ? ($posted['exchange_to_' . $id] ?? null) : null;

        if (is_scalar($sent)) {
            $choice[$id] = (preg_match('/^[1-9]\d{0,9}$/D', (string) $sent) === 1) ? (int) $sent : 0;
        } else {
            $choice[$id] = isset($line['exchanges'][$line['wish']]) ? $line['wish'] : 0;
        }
    }

    return $choice;
}

/**
 * Checks a choice against what can be bought now: the variant is still sold,
 * as many are left as come back, and its price is known.
 *
 * @param array $read   pg_return_exchange_order_read()'s
 * @param array $choice order item id => product id
 * @return string plain text, '' when the order can be made
 */
function pg_return_exchange_order_choice_refusal(array $read, array $choice)
{
    $chosen = array_filter($choice);

    if (!$chosen) {
        return lang('Choose what at least one line is exchanged for.');
    }

    $checked = pg_return_exchange_check(array('ok' => true, 'error' => '', 'lines' => array_column($read['lines'], 'quantity', 'id'), 'pieces' => array()),
        $read['lines'], $chosen, (int) $read['first']['order']['id']);

    if (!$checked['ok']) {
        return $checked['error'];
    }

    foreach ($chosen as $id => $product_id) {
        if (!isset($read['lines'][$id]['exchanges'][$product_id]['difference'])) {
            return lang(array('string' => '{var:1}: what the chosen size or colour costs in the currency of this order is not known.', 'vars' => array($read['lines'][$id]['name'])));
        }
    }

    return '';
}

/**
 * What the order of a choice comes to, and how the return is set against it.
 * Pure, but for the refund's own estimate.
 *
 * @param array    $read     pg_return_exchange_order_read()'s
 * @param array    $choice   order item id => product id; its differences known
 * @param int|null $shipping minor units; null while it is not worked out
 * @return array lines, subtotal, discount, tax, goods, shipping, total, worth,
 *               paid, due, back
 */
function pg_return_exchange_order_sums(array $read, array $choice, $shipping)
{
    $wanted = array();

    foreach (array_filter($choice) as $id => $product_id) {
        $exchange = $read['lines'][$id]['exchanges'][$product_id];
        $wanted[$id] = array('quantity' => $read['lines'][$id]['quantity'], 'difference' => $exchange['difference'], 'rate' => $exchange['rate']);
    }

    $priced = pg_return_exchange_order_price($read['sale'], $wanted, $read['earlier']);

    if (count($wanted) === count($read['lines'])) {
        $priced = pg_return_exchange_order_even($priced, $read['sale'], $wanted, $read['earlier'], $read['plan']['estimate'] ?? null);
    }

    $sums = array('goods' => $priced['total'], 'shipping' => $shipping, 'worth' => $read['worth']) + $priced;
    $sums['total'] += (int) $shipping;

    return $sums + pg_return_exchange_order_settle($read['worth'], $sums['total']);
}

/**
 * The sums a page showed, as its form sends them back with the press. Pure.
 *
 * @param array $sums pg_return_exchange_order_sums()'s
 * @return string '' while the delivery is not worked out
 */
function pg_return_exchange_order_seen(array $sums)
{
    return ($sums['shipping'] === null) ? '' : implode(':', array($sums['total'], $sums['due'], $sums['back']));
}

/**
 * The select of one line on the Exchange card: money back, or a variant that
 * can be bought now, with what one piece more or less costs.
 *
 * @param array $line    one of pg_return_exchange_order_read()'s lines
 * @param int   $chosen  product id, 0 for money back
 * @param array $order   charged_currency
 * @return string HTML
 */
function pg_return_exchange_order_select($line, $chosen, $order)
{
    $name = 'exchange_to_' . (int) $line['id'];
    $html = '<option value="0">' . h(lang('Money back')) . '</option>';

    foreach ($line['exchanges'] as $id => $exchange) {
        $difference = pg_return_exchange_difference_text($exchange['difference'], $order);
        $html .= '<option value="' . (int) $id . '"' . (((int) $id === (int) $chosen) ? ' selected' : '') . '>'
            . h($exchange['label'] . (($difference !== '') ? ' (' . $difference . ')' : '')) . '</option>';
    }

    return '<select class="form-control" id="' . h($name) . '" name="' . h($name) . '" autocomplete="off" onchange="this.form.querySelector(\'[value=exchange_sums]\').click()">' . $html . '</select>';
}

/**
 * The Exchange card's lines: what comes back, what the buyer wished for and
 * the select staff may change.
 *
 * @param array $read   pg_return_exchange_order_read()'s
 * @param array $choice order item id => product id
 * @return string HTML
 */
function pg_return_exchange_order_lines_html(array $read, array $choice)
{
    $html = '';
    $gone = array();

    foreach ($read['lines'] as $line) {
        if (($line['wish'] > 0) && !isset($line['exchanges'][$line['wish']])) {
            $gone[] = $line['wish'];
        }
    }

    $names = $gone ? pg_return_exchange_names($gone) : array();

    foreach ($read['lines'] as $id => $line) {
        $wish = $line['wish'];

        if ($wish <= 0) {
            $wished = lang('The customer asked for the money back.');
        } elseif (isset($line['exchanges'][$wish])) {
            $wished = lang(array('string' => 'The customer asked for: {var:1}', 'vars' => array($line['exchanges'][$wish]['label'])));
        } else {
            $wished = lang(array('string' => 'The customer asked for: {var:1}. It cannot be bought now.', 'vars' => array($names[$wish] ?? '')));
        }

        $html .= '
                        <div class="row g-5 mb-5">
                            <div class="col-12 md:col-6">
                                <div class="text-break">' . h($line['name']) . ' × ' . (int) $line['quantity'] . '</div>
                                <div class="small fg-secondary text-break">' . h($wished) . '</div>
                            </div>
                            <div class="col-12 md:col-6">' . ($line['exchanges'] ? '
                                <label for="exchange_to_' . (int) $id . '" class="form-label">' . h(lang('Exchange for')) . '</label>
                                ' . pg_return_exchange_order_select($line, $choice[$id] ?? 0, $read['first']['order']) : '
                                <div class="small fg-secondary">' . h(lang('No other size or colour can be bought now: its money goes back.')) . '</div>') . '
                            </div>
                        </div>';
    }

    return $html;
}
