<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The named taxes of a placed order beyond its lines (tax_parts.php): those
 * inside its shipping and surcharges, written when it is placed, and each
 * name's share of what the order was charged, of the money given back and of
 * the goods of a return. Loaded where one of them is asked.
 *
 * What is given back is worked out each time from the parts as sold and what
 * the order's refunds and returns say; nothing of it is stored, so no refund
 * or return has rows of its own to keep right.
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
 * The tax the charges of an order hold, by the rate it is taken at, as the
 * order's invoice takes it out of them (erp_order_charge_lines()): each charge
 * shared between the rates of the goods, the tax of a rate taken with its
 * goods on their sum. Pure.
 *
 * @param array $lines    of ['amount' => int after the order discount and without tax, 'rate' => float,
 *                        'tax' => int after the discount, 'apart' => int, 'unsent' => true, 'whole' => int (pg_order_shipping_apart())]
 * @param array $charges  name => int minor units as charged, tax inside, in the order they are settled
 * @param int   $step     the order currency's smallest unit in hundredths
 * @return array  rate key => int minor units, the rates with tax alone
 */
function pg_order_charge_taxes(array $lines, array $charges, $step = 1)
{
    $step = (int) $step;

    if ($step > 1) {
        $step = pg_money_step_kept($step, array_merge(array_values($charges), array_column($lines, 'amount'), array_column($lines, 'tax'), array_column($lines, 'apart')));
    }

    if ($step > 1) {
        foreach ($lines as $key => $line) {
            foreach (array_intersect(array('amount', 'tax', 'apart'), array_keys($line)) as $figure) {
                $lines[$key][$figure] = intdiv((int) $line[$figure], $step);
            }
        }

        return array_map(function ($tax) use ($step) {
            return $tax * $step;
        }, pg_order_charge_taxes($lines, array_map(function ($charge) use ($step) {
            return intdiv((int) $charge, $step);
        }, $charges)));
    }

    $nets = array();
    $totals = array();
    $groups = array();
    $apart = 0;
    $apart_net = 0;
    $unsent = array();

    foreach ($lines as $line) {
        $rate = max(0, (float) $line['rate']);
        $key = number_format($rate, 3, '.', '');
        $amount = (int) $line['amount'];
        $nets[$key] = ($nets[$key] ?? 0) + $amount;
        $totals[$key] = ($totals[$key] ?? 0) + $amount + (int) $line['tax'];

        if ($amount > 0) {
            $groups[$key] = array('rate' => $rate, 'net' => ($groups[$key]['net'] ?? 0) + $amount, 'total' => 0);

            if (!empty($line['unsent'])) {
                $unsent[$key] = ($unsent[$key] ?? 0) + $amount;
            }
        }

        if (isset($line['apart'])) {
            $apart += (int) $line['apart'];
            $apart_net += max(0, $amount);
        }
    }

    if (!$groups) {
        list($groups, $apart_net, $unsent) = pg_order_charge_whole_groups($lines);
    }

    foreach (array_keys($groups) as $key) {
        $groups[$key]['total'] = $totals[$key];
    }

    $gross = array();
    $net = array();
    $pieces = array();

    foreach ($charges as $name => $charge) {
        $charge = max(0, (int) $charge);
        $shared = $groups;

        // The shipping of a recipient who pays no tax holds none, and no
        // line sent to nobody has a share of it.
        if (($name === 'shipping') && ($apart_net || $unsent)) {
            $charge -= $apart_net ? min($charge, $apart) : 0;
            $shared = pg_order_charge_shipping_groups($groups, $apart_net, $unsent);
        }

        if (($charge <= 0) || !$shared) {
            continue;
        }

        foreach (pg_order_charge_shares($charge, $shared) as $key => $share) {
            if (($share <= 0) || !isset($groups[$key])) {
                continue;
            }

            $rate = $groups[$key]['rate'];
            $groups[$key]['total'] += $share;
            $gross[$key] = ($gross[$key] ?? 0) + $share;
            $net[$key] = ($net[$key] ?? 0) + (pg_tax_rate_amount($share, $rate) ?? (int) round($share * 100 / (100 + $rate)));
            $pieces[$key] = ($pieces[$key] ?? 0) + 1;
        }
    }

    $taxes = array();

    foreach ($gross as $key => $share) {
        $amount = pg_tax_rate_amount($groups[$key]['total'], $groups[$key]['rate']);
        $move = ($amount === null) ? 0 : ($amount - $nets[$key] - $net[$key]);

        if ((abs($move) <= $pieces[$key] + 1) && ($net[$key] + $move >= 0) && ($net[$key] + $move <= $share)) {
            $net[$key] += $move;
        }

        if ($share !== $net[$key]) {
            $taxes[$key] = $share - $net[$key];
        }
    }

    return $taxes;
}

/**
 * The tax inside an order's charges by name: that of each rate shared between
 * the goods taxed at it by what they come to, then split over their names.
 * Goods of a zone without names beside named ones have their share in a part
 * without a name, so the parts always add up to the tax. Goods the discount
 * took whole count with what they came to before it. Pure.
 *
 * @param array $taxes  pg_order_charge_taxes()
 * @param array $lines  of ['amount' => int, 'rate' => float, 'parts' => array, 'whole' => int]
 * @param int   $step
 * @return array  pg_tax_parts_split() of every rate one after the other; empty where no line has names
 */
function pg_order_charge_tax_parts(array $taxes, array $lines, $step = 1)
{
    if (!array_filter(array_column($lines, 'parts'))) {
        return array();
    }

    $charged = array();
    $weight = (max(array_map('intval', array_column($lines, 'amount'))) > 0) ? 'amount' : 'whole';

    foreach ($taxes as $key => $tax) {
        $names = array();
        $amounts = array();

        foreach ($lines as $line) {
            if ((number_format(max(0, (float) $line['rate']), 3, '.', '') !== (string) $key) || ((int) ($line[$weight] ?? 0) <= 0)) {
                continue;
            }

            $of = array();

            foreach ($line['parts'] as $part) {
                $of[] = array('name' => $part['name'], 'rate' => $part['rate']);
            }

            $of = $of ?: array(array('name' => '', 'rate' => $key));
            $group = serialize($of);
            $names[$group] = $of;
            $amounts[$group] = ($amounts[$group] ?? 0) + (int) $line[$weight];
        }

        foreach (pg_tax_spread($tax, $amounts, $step) as $group => $share) {
            foreach (pg_tax_parts_split($share, $names[$group], $key, $step) as $part) {
                $same = $part['name'] . '/' . $part['rate'];
                $part['amount'] += $charged[$same]['amount'] ?? 0;
                $charged[$same] = $part;
            }
        }
    }

    return array_values($charged);
}

/**
 * A placed order as its parts are asked of it: its row, and the lines charged
 * with it as the order discount left them, each with its parts.
 *
 * @param int $order_id
 * @return array|null  pg_orders_tax_parts_sales(); null for an order whose tax has no names
 */
function pg_order_tax_parts_sale($order_id)
{
    return pg_orders_tax_parts_sales(array($order_id))[(int) $order_id] ?? null;
}

/**
 * pg_order_tax_parts_sale() of several orders, in three queries however many
 * they are, and in one when none of them has names.
 *
 * @param int[] $order_ids
 * @param array $figures    order id => ['discount' => int, 'tax' => int] of an order that is not
 *                          placed yet, whose row does not hold them
 * @return array  order id => 'order', 'step', 'lines' => order_items id => ['amount' => without tax,
 *                'rate', 'tax', 'quantity', 'parts'], 'charges' => the charges' parts, 'sold' =>
 *                order_items id => every line's parts before the discount; the orders with names alone
 */
function pg_orders_tax_parts_sales(array $order_ids, array $figures = array())
{
    $sales = array();

    foreach (pg_orders_tax_parts($order_ids) as $order_id => $order_parts) {
        foreach ($order_parts as $part) {
            if ($part['order_item_id'] === null) {
                $sales[$order_id]['charges'][] = $part;
            } else {
                $sales[$order_id]['sold'][$part['order_item_id']][] = $part;
            }
        }
    }

    $sales = array_filter($sales, function ($sale) {
        return isset($sale['sold']);
    });

    if (!$sales) {
        return array();
    }

    $in = ' IN (' . implode(', ', array_keys($sales)) . ')';
    $with_rate = pg_schema_has('order_items', 'tax_rate');
    $clearcommerce = defined('ECOMMERCE_CREDIT_DEBIT_CARD') && ECOMMERCE_CREDIT_DEBIT_CARD
        && defined('ECOMMERCE_PAYMENT_GATEWAY') && (ECOMMERCE_PAYMENT_GATEWAY == 'ClearCommerce');
    $orders = array_column((array) db_items("SELECT * FROM orders WHERE id" . $in), null, 'id');
    $lines = array();

    foreach ((array) db_items("SELECT order_items.id, order_items.order_id, order_items.price, order_items.quantity, order_items.tax_total, " . ($with_rate ? "order_items.tax_rate, " : "") . "
            order_items.recurring_payment_period, order_items.recurring_start_date, products.start, products.selection_type
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE order_items.order_id" . $in . pg_order_item_active_sql('order_items') . "
        ORDER BY order_items.id") as $row) {
        $order_id = (int) $row['order_id'];
        $quantity = max(1, (int) $row['quantity']);
        $day = isset($figures[$order_id]) ? date('Y-m-d') : date('Y-m-d', (int) ($orders[$order_id]['order_date'] ?? 0));

        if (pg_order_line_charged_today(trim((string) $row['recurring_payment_period']) !== '', $row['recurring_start_date'], $row['start'], $day, $clearcommerce)) {
            $lines[$order_id][(int) $row['id']] = array(
                'amount' => (int) $row['price'] * $quantity,
                'rate' => $with_rate ? $row['tax_rate'] : null,
                'tax' => (int) $row['tax_total'],
                'donation' => ($row['selection_type'] === 'donation'),
                'quantity' => $quantity,
                'parts' => $sales[$order_id]['sold'][(int) $row['id']] ?? array(),
            );
        }
    }

    $discounts = pg_order_line_discounts(array_keys($sales));

    foreach ($sales as $order_id => $sale) {
        if (!isset($orders[$order_id])) {
            unset($sales[$order_id]);
            continue;
        }

        $order = $orders[$order_id];
        $figure = $figures[$order_id] ?? $order;
        // Read off the row in a list, where asking for each order costs a query.
        $step = (count($order_ids) === 1) ? pg_order_money_step($order_id)
            : pg_currency_minor_step(pg_order_amount_currency($order, defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : ''));
        $held = pg_order_tax_lines_settled(
            array('discount' => $figure['discount'], 'tax' => $figure['tax']) + $order,
            pg_order_discount_order_lines($lines[$order_id] ?? array(), $order_id, $discounts[$order_id] ?? array()),
            $step
        );

        $sales[$order_id] = array('order' => $order, 'step' => $step, 'lines' => $held, 'charges' => $sale['charges'] ?? array(), 'sold' => $sale['sold']);
    }

    return $sales;
}

/**
 * The lines charged with an order as its discount left them. Pure.
 *
 * @param array $order  discount, tax, prices_include_tax
 * @param array $lines  order_items id => ['amount' => price by quantity, 'rate', 'tax', 'donation' (settled by
 *                      pg_order_discount_order_lines()), 'parts' => as sold]
 * @param int   $step   the order currency's smallest unit in hundredths
 * @return array  $lines with 'amount' without tax, 'tax' and 'parts' after the discount
 */
function pg_order_tax_lines_settled(array $order, array $lines, $step = 1)
{
    $include = $order['prices_include_tax'] ?? 0;
    $discount = max(0, (int) ($order['discount'] ?? 0));
    $taxes = pg_order_line_charged_taxes($lines, $discount, (int) ($order['tax'] ?? 0), $step, $include);
    $shares = pg_order_discount_shares($discount, $lines, $step);

    foreach ($lines as $id => $line) {
        $lines[$id]['parts'] = pg_tax_parts_share($line['parts'], $taxes[$id], $step);
        $lines[$id]['tax'] = $taxes[$id];
        $lines[$id]['amount'] = pg_line_amount_without_tax($include, $line['amount'] - $shares[$id], $taxes[$id]);
    }

    return $lines;
}

/**
 * The charges of an order that hold tax, tax inside, in the order they are
 * settled. None where nothing was charged, the shop's charges hold no tax
 * (pg_order_charges_taxed()) or a line without its rate cannot say how much.
 *
 * @param array $order  orders row
 * @param array $lines  of ['rate']
 * @return array  name => int minor units, as pg_order_charge_taxes() takes them
 */
function pg_order_charges_with_tax(array $order, array $lines)
{
    $charges = array(
        'shipping' => (int) ($order['shipping'] ?? 0),
        'surcharge' => (int) ($order['surcharge'] ?? 0),
        'installment' => (int) ($order['installment_charges'] ?? 0),
    );

    return ((max($charges) > 0) && !in_array(null, array_column($lines, 'rate'), true) && pg_order_charges_taxed()) ? $charges : array();
}

/**
 * Writes the parts of the tax inside an order's shipping, surcharge and
 * instalment charge, once they are as charged (pg_order_complete()). An order
 * without named taxes, without charges, or of a shop whose charges hold no
 * tax (pg_order_charges_taxed()) has none.
 *
 * @param int $order_id
 * @return bool  false when a query failed
 */
function pg_order_charge_tax_parts_save($order_id)
{
    $sale = pg_order_tax_parts_sale($order_id);

    if ($sale === null) {
        return true;
    }

    $charges = pg_order_charges_with_tax($sale['order'], $sale['lines']);
    $parts = array();

    if ($charges) {
        $lines = ($charges['shipping'] > 0) ? pg_order_shipping_apart($order_id, $sale['lines']) : $sale['lines'];
        $parts = pg_order_charge_tax_parts(pg_order_charge_taxes($lines, $charges, $sale['step']), $lines, $sale['step']);
    }

    return (!$parts && !$sale['charges']) || pg_order_tax_parts_save($order_id, null, $parts);
}

/**
 * What an order charged under each name: its lines' parts less what the order
 * discount took, which add up to orders.tax where every taxed line has names,
 * and the parts inside its charges (order_item_id null).
 *
 * @param int $order_id
 * @return array  pg_order_tax_parts() rows; empty for an order whose tax has no names
 */
function pg_order_tax_parts_charged($order_id)
{
    $sale = pg_order_tax_parts_sale($order_id);

    return ($sale === null) ? array() : array_merge($sale['charges'], ...array_values(array_column($sale['lines'], 'parts')));
}

/**
 * Each name's share of the money an order gave back so far, whatever sent it
 * back: all of it once the order is refunded, else the refund's part of what
 * was paid, as the order's profit takes the tax out of a refund
 * (erp_order_profit_revenue()). pg_order_refund_state() says which.
 *
 * @param int $order_id
 * @return array  pg_order_tax_parts_charged() rows with the amounts given back;
 *                empty when nothing came back or the tax has no names
 */
function pg_order_tax_parts_back($order_id)
{
    $charged = pg_order_tax_parts_charged($order_id);
    $order = $charged ? db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'") : null;

    if (!is_array($order)) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_state.php');
    $order = pg_order_refund_cards_of($order_id) + $order;
    $state = pg_order_refund_state($order);

    if ($state !== 'partly') {
        return ($state === 'refunded') ? $charged : array();
    }

    $cards = pg_order_refund_cards_gave($order);
    $paid = (int) $order['total'] + $cards;
    $back = (int) ($order['refunded_amount'] ?? 0) + max(0, $cards - (int) ($order['gift_card_owed'] ?? 0));
    $tax = array_sum(array_column($charged, 'amount'));
    $step = pg_money_step_kept(pg_order_money_step($order_id), array_column($charged, 'amount'));

    return pg_tax_parts_share($charged, pg_order_tax_of_money_back($tax, $back, $paid, $step), $step);
}

/**
 * The tax in money given back without saying for which goods: its part of what
 * was paid. Pure.
 *
 * @param int $tax   what the order charged
 * @param int $back  the money given back so far
 * @param int $paid  what the order was paid with
 * @param int $step  the smallest unit in hundredths
 * @return int
 */
function pg_order_tax_of_money_back($tax, $back, $paid, $step = 1)
{
    return ($paid > 0) ? (int) pg_round_to_step((int) round($tax * min($back, $paid) / $paid), $step) : 0;
}

/**
 * Each name's share of the tax on some pieces of a line that go back. The
 * pieces take what all pieces given back so far hold with them less what they
 * hold without, so the last ones take the rest. Pure.
 *
 * @param array $parts    the line's, as charged
 * @param int   $sold     the line's quantity
 * @param int   $count    how many go back
 * @param array $earlier  of int, how many each earlier return gave back, oldest first
 * @param int   $step
 * @return array  $parts with each 'amount' its share
 */
function pg_line_tax_parts_back(array $parts, $sold, $count, array $earlier = array(), $step = 1)
{
    $tax = array_sum(array_column($parts, 'amount'));
    $step = pg_money_step_kept($step, array_column($parts, 'amount'));
    $sold = max(1, (int) $sold);
    $given = 0;
    $before = 0;
    $pieces = array();

    foreach (array_merge(array_values($earlier), array($count)) as $quantity) {
        $given = min($sold, $given + max(0, (int) $quantity));
        $upto = (int) pg_round_to_step((int) round($tax * $given / $sold), $step);
        $pieces[] = $upto - $before;
        $before = $upto;
    }

    return pg_tax_parts_share($parts, array_pop($pieces), $step, $pieces);
}

/**
 * Each name's share of the tax on the goods of a return, after the refunded
 * returns of the order before it.
 *
 * @param int $return_id
 * @return array  pg_order_tax_parts() rows of the returned lines; empty for an order whose tax has no names
 */
function pg_return_tax_parts($return_id)
{
    $return = db_item("SELECT id, order_id, refunded_at FROM order_returns WHERE id = '" . (int) $return_id . "'");
    $sale = is_array($return) ? pg_order_tax_parts_sale($return['order_id']) : null;

    if ($sale === null) {
        return array();
    }

    $counts = array();
    $earlier = array();
    $refunded_at = (int) $return['refunded_at'];

    foreach ((array) db_items("SELECT order_returns.id, order_return_items.order_item_id, order_return_items.quantity
        FROM order_returns
        INNER JOIN order_return_items ON order_return_items.return_id = order_returns.id
        WHERE (order_returns.order_id = '" . (int) $return['order_id'] . "')
            AND ((order_returns.id = '" . (int) $return['id'] . "')
                OR ((order_returns.refunded_at > 0)" . (($refunded_at > 0) ? "
                    AND ((order_returns.refunded_at < '" . $refunded_at . "') OR ((order_returns.refunded_at = '" . $refunded_at . "') AND (order_returns.id < '" . (int) $return['id'] . "')))" : "") . "))
        ORDER BY order_returns.refunded_at, order_returns.id, order_return_items.id") as $row) {
        if ((int) $row['id'] === (int) $return['id']) {
            $counts[(int) $row['order_item_id']] = ($counts[(int) $row['order_item_id']] ?? 0) + (int) $row['quantity'];
        } else {
            $earlier[(int) $row['order_item_id']][] = (int) $row['quantity'];
        }
    }

    $back = array();

    foreach (array_intersect_key($counts, $sale['lines']) as $id => $count) {
        $line = $sale['lines'][$id];
        $back[] = pg_line_tax_parts_back($line['parts'], $line['quantity'], $count, $earlier[$id] ?? array(), $sale['step']);
    }

    return array_merge(array(), ...$back);
}
