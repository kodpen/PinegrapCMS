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
            return $include ? (int) pg_tax_inside($amount, $rate, $step) : (int) pg_round_to_step((int) round($amount * $rate / 100), $step);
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
 * @param array $return an order_returns row
 * @return array|null id, order_number, status, total, gift_card_short, charged_currency
 */
function pg_return_exchange_order($return)
{
    $order_id = (int) ($return['exchange_order_id'] ?? 0);

    if (($order_id <= 0) || !pg_schema_has('orders', 'follows_order_id')) {
        return null;
    }

    $order = db_item("SELECT id, order_number, status, total, gift_card_short, charged_currency FROM orders
        WHERE (id = '" . $order_id . "') AND (follows_kind = 'exchange') AND (status NOT IN ('incomplete', 'cancelled'))");

    return $order ? $order : null;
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
 *                    name, product_id, gift_card, quantity, wish, exchanges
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

        // A set whose every part the buyer kept did not come back.
        if (!isset($first['lines'][$id]) || isset($plan['kept']['whole'][$id])) {
            continue;
        }

        $lines[$id] = array(
            'id'         => $id,
            'name'       => (string) $item['name'],
            'product_id' => (int) $first['lines'][$id]['product_id'],
            'gift_card'  => $first['lines'][$id]['gift_card'],
            'quantity'   => (int) $item['quantity'],
            'returnable' => (int) $item['quantity'],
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
        return lang('The money of this order went back already, so the return cannot pay for another one.');
    }

    if (!$lines && !empty($plan['kept']['whole'])) {
        return lang('The buyer kept every part of these products, so nothing came back to exchange.');
    }

    if (!array_filter(array_column($lines, 'exchanges'))) {
        return lang('None of these products has another size or colour that can be bought now.');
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
