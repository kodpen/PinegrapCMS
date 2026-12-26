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
