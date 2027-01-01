<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What an order's return invoices take off its profit, in the Accounting
 * module: their amount without tax off the revenue, and the cost of the units
 * they took back off the product cost (includes/erp/order_profit.php).
 *
 * A return invoice and a refund usually give the same money back, so the two
 * count once. Where the refund says which lines it was for (the order screen's
 * refund by lines, or a return request) those lines are looked up on the
 * return invoices; what neither side can tie to the other counts as the larger
 * of the two sums.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit.php');

require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept.php');

/**
 * A batch of orders with returns on each: the return invoices that stand
 * against its invoice, with their totals. They are part of the profit's basis,
 * so a return issued or cancelled makes the pass work the order out again. A
 * draft is no return yet, as in the profit and loss report.
 *
 * @param array         $orders  orders rows with erp_invoice_id
 * @param callable|null $reader  invoice ids => rows of id, parent_invoice_id, grand_total; null for the documents
 * @return array  returns: return invoice id => total, on an invoice of several orders what this one's
 *                lines come to, empty for none; returns_kept: what the buyers
 *                kept of the returned sets of such an order (erp_order_profit_kept_parts())
 */
function erp_order_profit_with_returns($orders, $reader = null)
{
    $orders = (array) $orders;
    $ids = array();

    foreach ($orders as $order) {
        if ((int) ($order['erp_invoice_id'] ?? 0) > 0) {
            $ids[] = (int) $order['erp_invoice_id'];
        }
    }

    $returns = array();
    $shares = array();

    if (!empty($ids)) {
        $rows = ($reader !== null) ? call_user_func($reader, $ids) : db_items("SELECT id, parent_invoice_id, grand_total, order_id FROM erp_invoices
            WHERE parent_invoice_id IN (" . implode(',', $ids) . ") AND doc_type = 'return' AND status NOT IN ('draft', 'cancelled')
            ORDER BY id");

        foreach ((array) $rows as $row) {
            $returns[(int) $row['parent_invoice_id']][(int) $row['id']] = (int) $row['grand_total'];
        }

        $shares = erp_order_profit_return_shares((array) $rows);
    }

    foreach ($orders as $key => $order) {
        $invoice_id = (int) ($order['erp_invoice_id'] ?? 0);
        $orders[$key]['returns'] = array();

        foreach (($invoice_id > 0) ? ($returns[$invoice_id] ?? array()) : array() as $return_id => $total) {
            // A return of another order of the invoice is none of this one's.
            if (!isset($shares[$return_id])) {
                $orders[$key]['returns'][$return_id] = $total;
            } elseif (isset($shares[$return_id][(int) ($order['id'] ?? 0)])) {
                $orders[$key]['returns'][$return_id] = $shares[$return_id][(int) $order['id']];
            }
        }
    }

    if ($returns && ($reader === null)) {
        $kept = erp_order_profit_kept_parts(array_column(array_filter($orders, function ($order) {
            return !empty($order['returns']);
        }), 'id'));

        foreach ($orders as $key => $order) {
            if (isset($kept[(int) $order['id']])) {
                $orders[$key]['returns_kept'] = $kept[(int) $order['id']];
            }
        }
    }

    return $orders;
}

/**
 * What each order has in the return invoices of an invoice of several orders.
 *
 * @param array $rows  return invoices with id and order_id; one that names an order, or a row
 *                     without order_id, is that order's whole
 * @return array  return invoice id => order id => total of its lines
 */
function erp_order_profit_return_shares($rows)
{
    $ids = array();

    foreach ($rows as $row) {
        if (isset($row['order_id']) && ((int) $row['order_id'] === 0)) {
            $ids[] = (int) $row['id'];
        }
    }

    $shares = array();

    if (!$ids || !erp_invoice_line_orders_ready()) {
        return $shares;
    }

    foreach ((array) db_items("SELECT l.invoice_id, l.order_id, SUM(" . erp_invoice_line_payable_sql('l') . ") AS total
        FROM erp_invoice_items l
        WHERE l.invoice_id IN (" . implode(',', $ids) . ") AND l.order_id > 0
        GROUP BY l.invoice_id, l.order_id") as $row) {
        $shares[(int) $row['invoice_id']][(int) $row['order_id']] = (int) $row['total'];
    }

    return $shares;
}

/**
 * The parts of returned sets the buyers of these orders kept.
 *
 * @param array $order_ids
 * @return array  order id => 'order line id:product id' => units; only orders with a kept part
 */
function erp_order_profit_kept_parts($order_ids)
{
    $kept = array();

    if (empty($order_ids) || !pg_return_stock_parts_ready()) {
        return $kept;
    }

    foreach ((array) db_items("SELECT order_returns.order_id, order_return_items.order_item_id, order_return_item_parts.product_id,
            SUM(order_return_item_parts.kept_quantity) AS units
        FROM order_returns
        INNER JOIN order_return_items ON order_return_items.return_id = order_returns.id
        INNER JOIN order_return_item_parts ON order_return_item_parts.return_item_id = order_return_items.id
        WHERE order_returns.order_id IN (" . implode(',', array_map('intval', $order_ids)) . ") AND order_return_item_parts.kept_quantity > 0 AND order_return_items.quantity > 0
        GROUP BY order_returns.order_id, order_return_items.order_item_id, order_return_item_parts.product_id
        ORDER BY order_return_items.order_item_id, order_return_item_parts.product_id") as $row) {
        $kept[(int) $row['order_id']][(int) $row['order_item_id'] . ':' . (int) $row['product_id']] = (int) $row['units'];
    }

    return $kept;
}

/**
 * Which order line each line of the order's invoice stands for: by position
 * and product, as erp_order_refund_align() pairs them; on an invoice that does
 * not line up, the first order line of the same product not taken yet. Pure.
 *
 * @param array $invoice_lines  id, product_id, in line order
 * @param array $items          the order's charged lines: id, product_id, in line order
 * @return array  invoice line id => order line id; a charge has -1, -2 ... or no entry
 */
function erp_order_profit_return_map($invoice_lines, $items)
{
    $order_lines = array();

    foreach ((array) $items as $item) {
        $order_lines[] = array('id' => (int) $item['id'], 'product_id' => (int) $item['product_id']);
    }

    // The charges stand after the goods and have no order line.
    for ($extra = 1; count($order_lines) < count($invoice_lines); $extra++) {
        $order_lines[] = array('id' => -$extra, 'product_id' => 0);
    }

    $map = erp_order_refund_align((array) $invoice_lines, $order_lines);

    if ($map !== null) {
        return $map;
    }

    $map = array();

    foreach ((array) $invoice_lines as $line) {
        foreach ($order_lines as $index => $item) {
            if (((int) $line['product_id'] > 0) && ($item['product_id'] === (int) $line['product_id'])) {
                $map[(int) $line['id']] = $item['id'];
                unset($order_lines[$index]);
                break;
            }
        }
    }

    return $map;
}

/**
 * What the standing return invoices of these orders took back and what their
 * refunds say they were for, as erp_order_profit_given_back() and
 * erp_order_profit_returned_units() take it. Only an order that has return
 * invoices (erp_order_profit_with_returns()) is read.
 *
 * @param array $orders  orders rows with returns, erp_invoice_id, charged_currency and charged_rate
 * @param array $items   order id => its charged lines: id, product_id
 * @return array  order id =>
 *                  lines      invoice line id => units, net and gross (with tax; the order's currency),
 *                             cost (base, null when not known) and gift_card; 0 for a line that names none
 *                  sold       invoice line id => units, gross (with tax), item (order line id, 0 for a charge)
 *                             and gift_card, set as well on a line paid on the customer's behalf
 *                  refunds    list of amount, lines (invoice line id => units) and lump (an amount
 *                             typed for the lines, which may hold more than them)
 *                  kept       order line id => product id => units of a returned set's part the buyer kept
 */
function erp_order_profit_returns_read($orders, $items)
{
    $by_order = array();

    foreach ((array) $orders as $order) {
        if (!empty($order['returns'])) {
            $by_order[(int) $order['id']] = $order;
        }
    }

    $out = array();

    foreach (array_chunk($by_order, 200, true) as $chunk) {
        $out += erp_order_profit_returns_read_chunk($chunk, $items);
    }

    return $out;
}

/** erp_order_profit_returns_read() for at most 200 orders, by their id. */
function erp_order_profit_returns_read_chunk($by_order, $items)
{
    $documents = array();
    $order_ids = array_keys($by_order);

    foreach ($by_order as $order) {
        $documents[(int) $order['erp_invoice_id']] = true;
        $documents += array_fill_keys(array_keys($order['returns']), true);
    }

    $in = implode(',', array_keys($documents));
    $lines = array();

    foreach ((array) db_items("SELECT id, invoice_id, parent_line_id, product_id, quantity, line_total, discount_amount" . (erp_invoice_line_orders_ready() ? ', order_id' : '') . erp_home_tax_columns() . erp_profit_on_behalf_column() . "
        FROM erp_invoice_items WHERE invoice_id IN (" . $in . ")
        ORDER BY invoice_id ASC, line_no ASC, id ASC") as $line) {
        $lines[(int) $line['invoice_id']][] = $line;
    }

    $headers = array_column((array) db_items("SELECT id, order_id, currency, exchange_rate, grand_total, grand_total_base, withholding_total
        FROM erp_invoices WHERE id IN (" . $in . ")"), null, 'id');

    // The cost the profit and loss report takes for the same lines.
    $costs = array();

    if (function_exists('erp_stock_ready') && erp_stock_ready()) {
        $costs = erp_profit_move_costs(db_items("SELECT line_id, kind, cost_total, " . pg_stock_cost_columns('unit_cost') . " FROM erp_stock_moves
            WHERE invoice_id IN (" . $in . ") AND kind IN ('sale', 'sales_return')"));
    }

    list($refunds, $requests, $noted_invoices) = erp_order_profit_refund_notes($order_ids);
    $cards = erp_profit_gift_card_products(array_unique(array_map('intval', array_column(array_merge(array(), ...array_values($lines)), 'product_id'))));
    $out = array();

    foreach ($by_order as $order_id => $order) {
        $invoice_id = (int) $order['erp_invoice_id'];
        $sold_lines = erp_invoice_order_lines($headers[$invoice_id] ?? array(), $lines[$invoice_id] ?? array(), $order_id);
        // Whether the invoice has lines of other orders as well.
        $shared = count($sold_lines) < count($lines[$invoice_id] ?? array());
        $map = erp_order_profit_return_map($sold_lines, $items[$order_id] ?? array());
        $read = array('lines' => array(), 'sold' => array(), 'refunds' => array());
        $products = array();

        foreach ($sold_lines as $line) {
            $line_id = (int) $line['id'];
            $products[$line_id] = (int) $line['product_id'];
            $read['sold'][$line_id] = array(
                'units' => (float) $line['quantity'],
                'gross' => erp_order_profit_line_with_tax($line),
                'item' => max(0, (int) ($map[$line_id] ?? 0)),
                'gift_card' => isset($cards[(int) $line['product_id']]) || erp_on_behalf_marked($line),
            );
        }

        foreach (array_keys($order['returns']) as $return_id) {
            $document = $headers[$return_id] ?? array();
            $nets = erp_order_profit_return_amounts($order, $document, $lines[$return_id] ?? array(), 'erp_profit_line_net');
            $grosses = erp_order_profit_return_amounts($order, $document, $lines[$return_id] ?? array(), 'erp_order_profit_line_with_tax');

            foreach ($lines[$return_id] ?? array() as $index => $line) {
                if ($shared && ((int) ($line['order_id'] ?? 0) !== $order_id)) {
                    continue;
                }

                $sold_id = isset($read['sold'][(int) $line['parent_line_id']]) ? (int) $line['parent_line_id'] : 0;
                $product_id = ((int) $line['product_id'] > 0) ? (int) $line['product_id'] : ($products[$sold_id] ?? 0);
                $cost = $costs['sales_return:' . (int) $line['id']] ?? null;
                // A kept part of a set that came back later stands beside the
                // set's line: its units are none of it.
                $part = ($sold_id > 0) && ($products[$sold_id] > 0) && ($product_id !== $products[$sold_id]);
                $key = $part ? $sold_id . ':' . $product_id : $sold_id;

                if (($cost === null) && !$part && isset($costs['sale:' . $sold_id]) && ($read['sold'][$sold_id]['units'] > 0)) {
                    $cost = (int) round($costs['sale:' . $sold_id] * (float) $line['quantity'] / $read['sold'][$sold_id]['units']
                        * erp_order_profit_returned_share(array('units' => (float) $line['quantity'], 'gross' => $grosses[$index]), $read['sold'][$sold_id]));
                }

                $card = isset($cards[$product_id]) || erp_on_behalf_marked($line);
                $before = $read['lines'][$key] ?? array('units' => 0.0, 'net' => 0, 'gross' => 0, 'cost' => null, 'gift_card' => $card);
                $read['lines'][$key] = ($part ? array('of' => $sold_id, 'product_id' => $product_id) : array()) + array(
                    'units' => $before['units'] + (float) $line['quantity'],
                    'net' => $before['net'] + ($card ? 0 : $nets[$index]),
                    'gross' => $before['gross'] + $grosses[$index],
                    'cost' => ($card || ($cost === null)) ? $before['cost'] : (int) $before['cost'] + $cost,
                    'gift_card' => $before['gift_card'] && $card,
                );
            }
        }

        if (!empty($order['returns_kept'])) {
            $read['kept'] = erp_order_profit_returned_kept($read, pg_return_kept_pieces($order_id, 0, true));
        }

        $item_lines = array_flip(array_filter($map, function ($item_id) {
            return $item_id > 0;
        }));

        foreach ($refunds[$order_id] ?? array() as $refund) {
            $units = array();

            if ($refund['request'] > 0) {
                foreach ($requests[$refund['request']][$order_id] ?? array() as $item_id => $quantity) {
                    if (isset($item_lines[$item_id])) {
                        $units[$item_lines[$item_id]] = $quantity;
                    }
                }
            } else {
                $order_lines = array_map(function ($line_id, $order_line) use ($products) {
                    return array('id' => $order_line, 'product_id' => $products[$line_id]);
                }, array_keys($map), $map);
                $units = erp_order_refund_noted_lines(array($refund['notes']), $order_lines, $noted_invoices[$order_id] ?? array(),
                    $invoice_id, $sold_lines);
            }

            $read['refunds'][] = array('amount' => (int) $refund['amount_cents'], 'lines' => $units, 'lump' => ($refund['request'] > 0));
        }

        $out[$order_id] = $read;
    }

    return $out;
}

/**
 * The refunds of these orders with what their notes name: the lines of a
 * return request, and the lines of the invoices a refund by lines was chosen
 * from.
 *
 * @param int[] $order_ids
 * @return array  [order id => order_refunds rows with request,
 *                 request id => order id => order line id => units,
 *                 order id => invoice id => its lines (id, product_id)]
 */
function erp_order_profit_refund_notes($order_ids)
{
    $refunds = array();
    $requests = array();
    $firsts = array();
    $noted_invoices = array();

    if (pg_schema_has('order_refunds', 'notes')) {
        foreach ((array) db_items("SELECT order_id, amount_cents, refund_type, notes FROM order_refunds
            WHERE order_id IN (" . implode(',', $order_ids) . ") ORDER BY id") as $refund) {
            $refund['request'] = erp_order_profit_refund_request($refund);

            // The rest a return gave later is money for the same units, and so
            // is the part that went back to a gift card.
            if (isset($firsts[$refund['request']])) {
                $refunds[(int) $refund['order_id']][$firsts[$refund['request']]]['amount_cents'] += (int) $refund['amount_cents'];
                continue;
            }

            $refunds[(int) $refund['order_id']][] = $refund;

            if ($refund['request'] > 0) {
                $firsts[$refund['request']] = count($refunds[(int) $refund['order_id']]) - 1;
                $requests[$refund['request']] = array();
            }

            foreach (erp_order_refund_noted_invoices(array($refund['notes'])) as $noted_id) {
                $noted_invoices[(int) $refund['order_id']][$noted_id] = array();
            }
        }
    }

    if (!empty($requests) && pg_returns_ready()) {
        foreach ((array) db_items("SELECT order_returns.order_id, order_return_items.return_id, order_return_items.order_item_id, order_return_items.quantity
            FROM order_return_items INNER JOIN order_returns ON order_returns.id = order_return_items.return_id
            WHERE order_return_items.return_id IN (" . implode(',', array_keys($requests)) . ")") as $row) {
            $requests[(int) $row['return_id']][(int) $row['order_id']][(int) $row['order_item_id']] = (int) $row['quantity'];
        }
    }

    foreach ($noted_invoices as $order_id => $noted) {
        foreach ((array) db_items("SELECT i.id, i.invoice_id, i.product_id FROM erp_invoice_items i
            INNER JOIN erp_invoices d ON d.id = i.invoice_id
            WHERE i.invoice_id IN (" . implode(',', array_keys($noted)) . ") AND " . erp_invoice_line_order_sql('i', 'd') . " = '" . (int) $order_id . "'
            ORDER BY i.line_no ASC, i.id ASC") as $line) {
            $noted_invoices[$order_id][(int) $line['invoice_id']][] = $line;
        }
    }

    return array($refunds, $requests, $noted_invoices);
}

/**
 * The refunds of an order that sold a gift card, or a line paid on the
 * customer's behalf (gift_card is set on both), and has no return invoice, as
 * erp_order_profit_given_back() takes them, on the order's own lines: the
 * card's money was never in the revenue, so a refund of it takes nothing off.
 * Shipping is line -1 and the surcharge -2, as a refund by lines notes them.
 *
 * @param array $order  orders row
 * @param array $items  its charged lines: id, product_id, price, quantity, tax_total, gift_card
 * @return array|null  the shape of erp_order_profit_returns_read(), without lines; null when there is nothing to tell apart
 */
function erp_order_profit_card_refunds_read($order, $items)
{
    if (((int) ($order['refunded_amount'] ?? 0) <= 0) || !in_array(true, array_column($items, 'gift_card'), true)) {
        return null;
    }

    $order_id = (int) $order['id'];
    list($refunds, $requests, $noted_invoices) = erp_order_profit_refund_notes(array($order_id));
    $read = array('lines' => array(), 'sold' => array(), 'refunds' => array());
    $order_lines = array();

    foreach ($items as $item) {
        $read['sold'][(int) $item['id']] = array('units' => (float) $item['quantity'], 'gross' => erp_order_profit_line_gross($item),
            'item' => (int) $item['id'], 'gift_card' => !empty($item['gift_card']));
        $order_lines[] = array('id' => (int) $item['id'], 'product_id' => (int) $item['product_id']);
    }

    foreach (array_values(array_filter(array((int) ($order['shipping'] ?? 0), (int) ($order['surcharge'] ?? 0)))) as $index => $charge) {
        $read['sold'][-$index - 1] = array('units' => 1.0, 'gross' => $charge, 'item' => 0, 'gift_card' => false);
        $order_lines[] = array('id' => -$index - 1, 'product_id' => 0);
    }

    foreach ($refunds[$order_id] ?? array() as $refund) {
        $read['refunds'][] = array(
            'amount' => (int) $refund['amount_cents'],
            'lines' => ($refund['request'] > 0) ? ($requests[$refund['request']][$order_id] ?? array())
                : erp_order_refund_noted_lines(array($refund['notes']), $order_lines, $noted_invoices[$order_id] ?? array()),
            'lump' => ($refund['request'] > 0),
        );
    }

    return $read;
}

/**
 * The return request a refund was made for, from the note its refund leaves
 * (pg_return_refund()), or 0. Pure.
 *
 * @param array $refund  order_refunds row: refund_type, notes
 * @return int
 */
function erp_order_profit_refund_request($refund)
{
    if (!in_array((string) $refund['refund_type'], array('return', 'return_credit', 'return_manual', 'return_gift_card'), true)) {
        return 0;
    }

    return (preg_match('/^Return request #(\d+)/', (string) $refund['notes'], $found) === 1) ? (int) $found[1] : 0;
}

/** An invoice line's amount with its taxes, in the document's currency. Pure. */
function erp_order_profit_line_with_tax($line)
{
    return erp_profit_line_net($line) + (int) ($line['tax_total'] ?? 0) + (int) ($line['tax2_amount'] ?? 0);
}

/**
 * One amount of each line of a return invoice in the order's own currency: as
 * written when the document is in it, else through the base currency.
 *
 * @param array    $order     orders row with charged_currency and charged_rate
 * @param array    $document  the return's erp_invoices row
 * @param array    $lines     its erp_invoice_items rows
 * @param callable $amount    a line => the amount, in the document's currency
 * @return int[]  by the lines' index; 0 when the order's rate is not known
 */
function erp_order_profit_return_amounts($order, $document, $lines, $amount)
{
    $currency = pg_order_amount_currency($order, erp_base_currency());

    if (strtoupper(trim((string) ($document['currency'] ?? ''))) === $currency) {
        return array_map($amount, $lines);
    }

    $rate = pg_order_card_rate($order, erp_base_currency());

    return array_map(function ($net) use ($rate, $currency) {
        return (int) erp_order_profit_from_base($net, $rate, pg_currency_minor_step($currency));
    }, erp_vat_line_bases($document, $lines, $amount));
}

/**
 * What came off an order's revenue: its return invoices without their tax and
 * its refunds without theirs, the money both gave back counted once.
 *
 * A refund that names its lines is tied to the return invoices by them: the
 * units both name count as the return invoice says, the rest of the refund
 * beside them. A refund that names none, and returned units no refund names,
 * may be the same money: the larger of the two sums counts. So may what a tied
 * refund left unpaid of its units' credit, which the shop still owes. They are compared
 * with their tax, as they were paid, and only what the refund has more loses the
 * order's share of tax: two equal amounts never differ by how the tax of one is
 * worked out. An invoice given back whole leaves nothing.
 *
 * A gift card is no revenue, so what was refunded for its line takes nothing
 * off. A refund that names no line is shared between the goods and the card by
 * what is left of each. Pure.
 *
 * @param array      $order       orders row
 * @param array|null $returns     one order of erp_order_profit_returns_read(), null for none
 * @param int        $charge_tax  the tax the order's charges hold
 * @param int        $cards       what of the order's revenue its gift cards took
 * @return array ['amount' => int without tax, 'used' => '' (nothing given back), 'refund', 'return' or 'both',
 *                'once' => bool a refund and a return were the same money,
 *                'split' => bool a refund was shared between the goods and a gift card]
 */
function erp_order_profit_given_back($order, $returns, $charge_tax = 0, $cards = 0)
{
    $refunded = max(0, (int) ($order['refunded_amount'] ?? 0));
    $full = erp_order_profit_revenue(array('refunded_amount' => 0) + $order, $charge_tax);
    $goods = $full - (int) $cards;

    // A gift card bears no tax: what the order paid beside it is the goods with
    // all of the tax.
    $goods_gross = (int) ($order['total'] ?? 0) + (int) ($order['gift_card_discount'] ?? 0) - (int) $cards;
    $without_tax = function ($amount) use ($goods, $goods_gross) {
        return ($goods_gross > 0) ? (int) round(min((int) round($amount), $goods_gross) * $goods / $goods_gross) : (int) round($amount);
    };

    if (empty($returns['lines']) && ($cards <= 0)) {
        return array('amount' => $without_tax($refunded), 'used' => ($refunded > 0) ? 'refund' : '', 'once' => false, 'split' => false);
    }

    $lines = (array) ($returns['lines'] ?? array());
    $all_sold = (array) ($returns['sold'] ?? array());
    $whole = !empty($all_sold);

    foreach ($all_sold as $line_id => $sold) {
        $whole = $whole && (($lines[$line_id]['units'] ?? 0) > $sold['units'] - 0.00001)
            && (erp_order_profit_returned_share($lines[$line_id], $sold) >= 1);
    }

    if ($whole) {
        return array('amount' => max(0, $goods), 'used' => 'return', 'once' => ($refunded > 0), 'split' => false);
    }

    $units = array_map(function ($line) {
        return $line['units'];
    }, $lines);
    $tied = 0.0;
    $tied_gross = 0.0;
    $beside = 0.0;
    $card_gone = 0.0;
    $free = $refunded;
    $ties = false;
    // What is still owed of the credit of units whose own refund gave less.
    $owed = 0.0;

    foreach ((array) ($returns['refunds'] ?? array()) as $refund) {
        $amount = min((int) $refund['amount'], $free);
        $value = 0.0;
        $other = 0.0;
        $other_card = 0.0;
        $credited = 0.0;

        foreach ((array) $refund['lines'] as $line_id => $quantity) {
            $sold = $all_sold[$line_id] ?? null;

            if (($sold === null) || ($sold['units'] <= 0) || ($quantity <= 0)) {
                continue;
            }

            $each = $sold['gross'] / $sold['units'];
            $both = min($quantity, $units[$line_id] ?? 0);
            $value += $each * $quantity;

            if (empty($sold['gift_card'])) {
                $other += $each * ($quantity - $both);
            } else {
                $other_card += $each * ($quantity - $both);
            }

            if ($both > 0) {
                $units[$line_id] -= $both;
                $tied += $lines[$line_id]['net'] * $both / $lines[$line_id]['units'];
                $credited += $lines[$line_id]['gross'] * $both / $lines[$line_id]['units'];
                $ties = true;
            }
        }

        $tied_gross += $credited;
        $owed += $credited;

        if (($amount <= 0) || ($value <= 0)) {
            continue;
        }

        // An amount typed for a return may hold more than its lines, the
        // shipping for one: that part names nothing.
        $named = empty($refund['lump']) ? $amount : min($amount, (int) round($value));
        $free -= $named;
        // A refund of less than its units are worth may be credited as a part of
        // a unit: no more of it stands beside the return invoice than it has more.
        $over = $named * ($other + $other_card) / $value;
        $share = ($over > 0) ? min($over, max(0, $named - $credited)) / $over : 0;
        $beside += $share * $named * $other / $value;
        $card_gone += $share * $named * $other_card / $value;
        $owed -= min($credited, $named - $share * $over);
    }

    $rest = array_sum(array_column($lines, 'net')) - (int) round($tied);
    $rest_gross = array_sum(array_column($lines, 'gross')) - (int) round($tied_gross);
    $more = max(0, $free - $rest_gross - (int) round($owed));
    $split = false;

    if (($cards > 0) && ($more > 0)) {
        $returned_gross = 0;

        foreach ($lines as $line) {
            if ($line['gift_card']) {
                $card_gone += $line['gross'];
            } else {
                $returned_gross += $line['gross'];
            }
        }

        $card_left = max(0, $cards - $card_gone);
        $goods_left = max(0, $goods_gross - $beside - $returned_gross);
        $split = ($card_left > 0) && ($goods_left > 0);
        $more = ($goods_left > 0) ? $more * $goods_left / ($goods_left + $card_left) : 0;
    }

    $tied = (int) round($tied);
    $beside = $without_tax($beside);
    $more = $without_tax($more);
    $by_refund = ($beside > 0) || ($more > 0);
    $by_return = ($tied > 0) || (($rest_gross > 0) && ($free <= $rest_gross));

    // Everything paid was given back: the parts, each rounded on its own, may
    // come to a cent less than the whole.
    $all = ($goods_gross > 0) && ($refunded >= $goods_gross + (int) $cards);

    return array(
        'amount' => max(0, $all ? $goods : min($goods, $tied + $beside + $rest + $more)),
        'used' => $by_return ? ($by_refund ? 'both' : 'return') : ($by_refund ? 'refund' : ''),
        'once' => ($refunded > 0) && ($ties || (($free > 0) && ($rest_gross > 0))),
        'split' => $split,
    );
}

/**
 * How much of its returned units' price a returned line gave back: below 1
 * for a set of which the buyer kept a part. Within half a percent, or a minor
 * unit, it is the whole: the line's own amounts are rounded, and so is a price
 * brought over from another currency. Pure.
 *
 * @param array $line units, gross
 * @param array $sold units, gross of the sold line; empty for a line that names none
 * @return float
 */
function erp_order_profit_returned_share($line, $sold)
{
    $worth = ((float) ($sold['units'] ?? 0) > 0) ? $sold['gross'] / $sold['units'] * (float) $line['units'] : 0;
    $gross = max(0, (float) $line['gross']);
    $share = ($worth > 0) ? $gross / $worth : 1;

    return (($share < 0.995) && ($worth - $gross > 1)) ? $share : 1;
}

/**
 * What the buyer kept of the sets the return invoices took back and has not
 * returned since. Pure.
 *
 * @param array $returns  one order of erp_order_profit_returns_read()
 * @param array $pieces   pg_return_kept_pieces()
 * @return array  order line id => product id => units; only lines whose return gave back less than their price
 */
function erp_order_profit_returned_kept($returns, $pieces)
{
    $kept = array();

    foreach ($returns['lines'] as $line_id => $line) {
        $sold = $returns['sold'][$line_id] ?? array();
        $item_id = (int) ($sold['item'] ?? 0);

        if (isset($pieces[$item_id]) && (erp_order_profit_returned_share($line, $sold) < 1)) {
            $kept[$item_id] = array_map(function ($part) {
                return (float) $part['units'];
            }, pg_return_kept_over($pieces[$item_id], 0, $line['units'])['parts']);

            foreach ($returns['lines'] as $later) {
                if ((($later['of'] ?? 0) === $line_id) && isset($kept[$item_id][$later['product_id']])) {
                    $kept[$item_id][$later['product_id']] = max(0, $kept[$item_id][$later['product_id']] - $later['units']);
                }
            }

            $kept[$item_id] = array_filter($kept[$item_id]);
        }
    }

    return array_filter($kept);
}

/**
 * How many sets the parts that came back make by what they cost: the units
 * taken back less what the kept parts cost. The price share would leave a
 * part of a dear machine's cost on the order when only a free service was
 * kept. Pure.
 *
 * @param float    $units   the sets taken back, whole
 * @param array    $kept    product id => units kept
 * @param array    $parts   the line's components: product_id, quantity (in one set)
 * @param callable $cost_of a component => the cost of one, 0 for none, null when not known
 * @return float|null  null when it cannot be told
 */
function erp_order_profit_returned_by_cost($units, $kept, $parts, $cost_of)
{
    $set = 0;
    $left = 0;

    foreach ($parts as $part) {
        $cost = $cost_of($part);

        if ($cost === null) {
            return null;
        }

        $set += $cost * (float) $part['quantity'];
        $left += $cost * min((float) ($kept[(int) $part['product_id']] ?? 0), $units * (float) $part['quantity']);
    }

    return ($set > 0) ? max(0, $units - $left / $set) : null;
}

/**
 * The units the return invoices took back of each order line, without those
 * the order already lost before they were sent (order unsent): a refund and a
 * return of one line name the same units, so their cost comes off once. A set
 * of which the buyer kept a part is taken back by the share of its price that
 * was given back: the rest of it stays sold. Such a line also says how many
 * sets went back (sets) and what was kept of them (kept), for their cost. A
 * kept part that came back later adds its money and its cost to its set. Pure.
 *
 * @param array|null $returns  one order of erp_order_profit_returns_read()
 * @param array      $unsent   order_item_id => units given back before they were sent
 * @return array  order_item_id => units and cost (base, null when not known); 0 for the
 *                goods of an invoice line no order line stands for
 */
function erp_order_profit_returned_units($returns, $unsent = array())
{
    $out = array();
    $lines = array();
    $read = (array) ($returns['lines'] ?? array());

    // The sets first: a part's return invoice may be the older one.
    $parts = array_filter($read, function ($line) {
        return isset($line['of']);
    });

    foreach (array_diff_key($read, $parts) + $parts as $line_id => $line) {
        if (isset($line['of'])) {
            $sold = $returns['sold'][$line['of']];
            $line_id = $line['of'];
            // Beside no other line the part is that much of a set by its price.
            $before = $lines[$line_id] ?? array('units' => 0.0, 'gross' => 0, 'cost' => null);
            $gross = $before['gross'] + $line['gross'];
            $line = array(
                'units' => isset($returns['lines'][$line_id]) ? $before['units'] : (($sold['gross'] > 0) ? $gross * $sold['units'] / $sold['gross'] : 0.0),
                'gross' => $gross,
                'cost'  => ($line['cost'] === null) ? $before['cost'] : (int) $before['cost'] + $line['cost'],
            ) + $line;
        }

        $lines[$line_id] = $line;
    }

    foreach ($lines as $line_id => $line) {
        if ($line['gift_card'] || ($line['units'] <= 0)) {
            continue;
        }

        $item_id = (int) ($returns['sold'][$line_id]['item'] ?? 0);
        $units = max(0, $line['units'] - (($item_id > 0) ? (float) ($unsent[$item_id] ?? 0) : 0));

        if (($units <= 0) || (($item_id === 0) && ($line['cost'] === null))) {
            continue;
        }

        $cost = ($line['cost'] === null) ? null : (int) round($line['cost'] * $units / $line['units']);
        $whole = $units;
        $units *= erp_order_profit_returned_share($line, $returns['sold'][$line_id] ?? array());
        $before = $out[$item_id] ?? array('units' => 0, 'cost' => null);
        $out[$item_id] = array('units' => $before['units'] + $units,
            'cost' => ($cost === null) ? $before['cost'] : (int) $before['cost'] + $cost);

        if (!empty($returns['kept'][$item_id])) {
            $out[$item_id] += array('sets' => $whole, 'kept' => $returns['kept'][$item_id]);
        }
    }

    return $out;
}

/**
 * The cost rows of the units return invoices took back, below zero
 * (returned:<order_item_id>), beside the rows they come off. On an order
 * costed by its invoice each line at what its return's stock moves say, in the
 * order's currency; otherwise the returned part of the line's own row, of a
 * set with a kept part by what the parts cost (cost_units). Never more than is left of the cost. Pure.
 *
 * @param array      $rows        the order's product rows, those below zero included
 * @param array      $returned    erp_order_profit_returned_units()
 * @param array      $quantities  order_item_id => quantity
 * @param float|null $rate        pg_order_card_rate()
 * @param int        $step        the smallest unit of the order's currency
 * @return array  the rows to add
 */
function erp_order_profit_returned_rows($rows, $returned, $quantities, $rate, $step)
{
    $own = array();
    $left = array();
    $invoice = null;

    foreach ($rows as $row) {
        list($of, $id) = explode(':', $row['ref'], 2);

        if ($of === 'invoice') {
            $invoice = $row;
        } elseif ($of === 'item') {
            $own[(int) $id] = $row;
        }

        $key = ($of === 'invoice') ? 0 : (int) $id;
        $left[$key] = ($left[$key] ?? 0) + (int) $row['amount'];
    }

    $total = array_sum($left);
    $base = 0;
    $taken = 0;
    $out = array();

    foreach ($returned as $item_id => $back) {
        if ($invoice !== null) {
            // The running total is converted, so an invoice given back whole
            // takes back exactly what it cost.
            $base += (int) $back['cost'];
            $amount = min($total, (int) erp_order_profit_from_base($base, $rate, $step)) - $taken;
            $row = $invoice;
        } elseif (isset($own[$item_id]) && ((float) ($quantities[$item_id] ?? 0) > 0)) {
            $row = $own[$item_id];
            $amount = min($left[$item_id], (int) (round($row['amount'] * min(1, ($back['cost_units'] ?? $back['units']) / (float) $quantities[$item_id]) / $step) * $step));
        } else {
            continue;
        }

        if ($amount > 0) {
            $taken += $amount;
            $out[] = array('ref' => 'returned:' . $item_id, 'amount' => -$amount) + $row;
        }
    }

    return $out;
}

/**
 * What the Profit card says of the money given back: which of the refund and
 * the return invoices its revenue is less, or that the order changed since it
 * was worked out.
 *
 * @param int    $order_id
 * @param string $basis  the profit row's basis
 * @return string  '' when nothing was given back
 */
function erp_order_profit_given_back_text($order_id, $basis)
{
    $order = erp_order_profit_with_returns(erp_order_profit_with_unsent(erp_order_profit_with_charge_tax(erp_order_profit_with_gift_cards(erp_order_profit_with_costless(db_items("SELECT "
        . erp_order_profit_order_columns() . " FROM orders WHERE orders.id = '" . (int) $order_id . "' LIMIT 1"))))))[0] ?? null;

    if ($order === null) {
        return '';
    }

    if (erp_order_profit_basis($order) !== (string) $basis) {
        return lang('The order changed: the general job works its profit out again within the hour.');
    }

    $input = erp_order_profit_input($order, array());
    $numbers = empty($order['returns']) ? array() : db_values("SELECT full_number FROM erp_invoices
        WHERE id IN (" . implode(',', array_map('intval', array_keys($order['returns']))) . ") ORDER BY id");

    return erp_order_profit_given_back_words(erp_order_profit_given_back($order,
        $input['returns'] ?? erp_order_profit_card_refunds_read($order, $input['items']), $input['charge_tax'], $input['gift_card_charged']), $numbers,
        in_array(true, array_column($input['items'], 'on_behalf'), true));
}

/**
 * The sentence for what erp_order_profit_given_back() counted. Pure.
 *
 * @param array    $back     erp_order_profit_given_back()
 * @param string[] $numbers  the numbers of the return invoices that stand
 * @param bool     $paid_on  whether the order has a line paid on the customer's behalf
 * @return string
 */
function erp_order_profit_given_back_words($back, $numbers, $paid_on = false)
{
    $numbers = implode(', ', (array) $numbers);

    if (!empty($back['split'])) {
        return trim(erp_order_profit_given_back_words(array('split' => false) + $back, array_filter(array($numbers), 'strlen')) . ' '
            . ($paid_on
                ? lang('A refund that names no line is shared between the goods and what is not a sale by their amounts.')
                : lang('A refund that names no line is shared between the goods and the gift card by their amounts.')));
    }

    if ($back['used'] === 'refund') {
        return ($numbers === '')
            ? lang('The revenue is less the refund, without its tax.')
            : lang(array('string' => 'The revenue is less the refund, without its tax. It is larger than return invoice {var:1}, and the same money is counted once.', 'vars' => array($numbers)));
    }

    if ($back['used'] === 'both') {
        return lang(array('string' => 'The revenue is less return invoice {var:1} and the part of the refund it does not cover, without tax.', 'vars' => array($numbers)));
    }

    if ($back['used'] === 'return') {
        return $back['once']
            ? lang(array('string' => 'The revenue is less return invoice {var:1}, without its tax. The refund is the same money and is not counted again.', 'vars' => array($numbers)))
            : lang(array('string' => 'The revenue is less return invoice {var:1}, without its tax.', 'vars' => array($numbers)));
    }

    return '';
}
