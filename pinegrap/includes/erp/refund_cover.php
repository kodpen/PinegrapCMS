<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which of an order's refunded pieces its return invoices do not carry yet,
 * and what of a refund they leave uncovered.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_invoice_found.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');

/**
 * What was refunded of an order and stands on no return invoice of its
 * invoice. A difference no piece explains is not one while the program's own
 * workings of the refunded pieces lie as far apart (erp_order_refund_span()).
 *
 * @param int $order_id
 * @param int $refunded orders.refunded_amount
 * @param int $returned erp_invoice_returned_total()
 * @return int minor units, 0 when the return invoices cover the refunds
 */
function erp_order_refund_uncovered($order_id, $refunded, $returned)
{
    $open = max(0, (int) $refunded - (((int) $refunded > 0) ? erp_order_returned_own($order_id, $returned) : 0));

    if ($open === 0) {
        return 0;
    }

    $read = erp_order_refund_pieces_read($order_id);

    if (($read === null) || $read['open'] || !$read['events']) {
        return $open;
    }

    return ($open <= erp_order_refund_span($read['source'], $read['events'], $read['estimate'])) ? 0 : $open;
}

/**
 * Whether goods of an order came back with no money to give back: a return
 * closed with a refund of 0 while the order stood on the customer's account
 * or was not paid yet (pg_return_without_money()), or units of a counter sale
 * nobody paid that were taken off it (order_refund_till.php).
 *
 * @param int $order_id
 * @return bool
 */
function erp_order_returned_unpaid($order_id)
{
    if (erp_order_taken_off_unpaid($order_id)) {
        return true;
    }

    if (!pg_returns_ready() || !pg_schema_has('order_returns', 'refund_amount')) {
        return false;
    }

    $returns = (array) db_items("SELECT * FROM order_returns WHERE order_id = '" . (int) $order_id . "' AND status = 'refunded' AND refund_amount = 0");
    $order = $returns ? db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'") : null;

    foreach ($order ? $returns : array() as $return) {
        if (pg_return_without_money($return, $order)) {
            return true;
        }
    }

    return false;
}

/**
 * Whether a refund by lines took units off an order with no money to give.
 *
 * @param int $order_id
 * @return bool
 */
function erp_order_taken_off_unpaid($order_id)
{
    return pg_schema_has('order_refunds', 'notes')
        && ((array) db_items("SELECT notes FROM order_refunds WHERE order_id = '" . (int) $order_id . "' AND refund_type = 'refund' AND amount_cents = 0 AND notes LIKE '%lines%' LIMIT 1") !== array());
}

/**
 * Whether such goods still wait for the return invoice that credits them.
 * With no pieces known on the invoice, any return invoice settles it.
 *
 * @param int $order_id
 * @param int $returned erp_invoice_returned_total()
 * @return bool
 */
function erp_order_credit_open($order_id, $returned)
{
    if (!erp_order_returned_unpaid($order_id)) {
        return false;
    }

    $read = erp_order_refund_pieces_read($order_id);

    return ($read === null) ? (erp_order_returned_own($order_id, $returned) <= 0) : (bool) erp_order_credit_units($read['open']);
}

/**
 * The goods that came back unpaid and still wait for their return invoice. An
 * order holds whole units, so a part of one is left only where staff credited
 * a part of it on purpose (some wet bags of a pallet): that unit is settled.
 * Pure.
 *
 * @param array $open invoice line id => pieces no return invoice carries
 * @return array the same in whole units, without the lines that have none
 */
function erp_order_credit_units(array $open)
{
    return array_filter(array_map(function ($units) {
        return floor((float) $units + 0.00001);
    }, $open));
}

/**
 * What the return invoices of an order's invoice gave back for that order: on
 * an invoice of several orders its own lines alone, or another order's return
 * would pass for this one's.
 *
 * @param int $order_id
 * @param int $returned erp_invoice_returned_total() of the order's invoice
 * @return int minor units
 */
function erp_order_returned_own($order_id, $returned)
{
    if (((int) $returned <= 0) || !erp_invoice_line_orders_ready()) {
        return (int) $returned;
    }

    $invoice = db_item("SELECT i.id, i.order_id FROM orders o INNER JOIN erp_invoices i ON i.id = o.erp_invoice_id
        WHERE o.id = '" . (int) $order_id . "' AND i.order_id = 0");

    return ($invoice && erp_invoice_shares_order($invoice, $order_id))
        ? erp_invoice_order_returned((int) $invoice['id'], $order_id)
        : (int) $returned;
}

/**
 * The refunded pieces of an order on its issued invoice.
 *
 * @param int $order_id
 * @return array|null source (erp_order_refund_lines()), open (invoice line id
 *                    => pieces no return invoice carries), events and estimate
 *                    (erp_order_refund_span()'s); null when the pieces are not
 *                    known on an invoice
 */
function erp_order_refund_pieces_read($order_id)
{
    $order_id = (int) $order_id;
    $order = db_item("SELECT * FROM orders WHERE id = '" . $order_id . "'");

    if (!$order) {
        return null;
    }

    $order = pg_order_in_move($order);
    $figures = pg_return_refund_figures(0, $order, array());
    $source = $figures['source'];
    $map = $figures['map'];

    if (!is_array($source) || ($source['source'] !== 'invoice') || !$map) {
        return null;
    }

    $pieces = array();

    foreach (pg_credit_points_lines_counted($order_id) as $item_id => $counts) {
        if (isset($figures['lines'][$item_id])) {
            $pieces[$item_id] = pg_credit_points_units_taken($figures['lines'][$item_id]['quantity'], $counts);
        }
    }

    $open = erp_order_refund_open_pieces($source, $map, $pieces, pg_return_kept_pieces($order_id));

    if ($open === null) {
        return null;
    }

    return array(
        'source'   => $source,
        'open'     => array_map(function ($line) { return $line['units']; }, array_filter($open, function ($line) { return $line['units'] > 0.00001; })),
        'events'   => erp_order_refund_events($order_id, $source, $map),
        'estimate' => function (array $units, array $earlier) use ($figures, $order) {
            return pg_return_refund_estimate($figures['lines'], $units, (int) ($order['discount'] ?? 0), $figures['step'],
                (int) ($order['tax'] ?? 0), $earlier, $order['prices_include_tax'] ?? 0);
        },
    );
}

/**
 * The refunds of an order that name their pieces, the oldest return first:
 * the returns that gave money, then the order screen's refunds by lines.
 *
 * @param int   $order_id
 * @param array $source erp_order_refund_lines(), an invoice's
 * @param array $map    order item id => invoice line id
 * @return array[] lines (invoice line id => pieces), items (order item id =>
 *                 pieces)
 */
function erp_order_refund_events($order_id, array $source, array $map)
{
    $events = array();
    $order_id = (int) $order_id;

    if (pg_returns_ready() && pg_schema_has('order_returns', 'refund_amount')) {
        foreach ((array) db_items("SELECT id FROM order_returns WHERE order_id = '" . $order_id . "' AND refunded_at > 0 AND refund_amount > 0 ORDER BY refunded_at, id") as $row) {
            $return = pg_return_load((int) $row['id']);
            // A kept part of a set that came back later is no piece of the line:
            // its refund and its return invoice are one figure.
            $lines = $return ? array_filter((array) pg_return_invoice_units($return, $map), 'is_int', ARRAY_FILTER_USE_KEY) : null;

            if ($lines) {
                $events[] = array('lines' => $lines, 'items' => array_diff_key(pg_return_refund_quantities($return), pg_return_kept_of_return($order_id, (int) $row['id'])['whole']));
            }
        }
    }

    if (pg_schema_has('order_refunds', 'notes')) {
        foreach ((array) db_items("SELECT notes FROM order_refunds WHERE order_id = '" . $order_id . "' AND refund_type = 'refund' AND notes LIKE '%lines%' ORDER BY id") as $row) {
            $items = array_intersect_key(pg_credit_points_screen_noted(array($row['notes'])), $map);
            $lines = erp_order_refund_lines_noted(array($row['notes']), (int) $source['invoice_id']);

            foreach ($lines ? array() : $items as $item_id => $count) {
                $lines[(int) $map[$item_id]] = $count;
            }

            if ($lines) {
                $events[] = array('lines' => $lines, 'items' => $items);
            }
        }
    }

    return $events;
}

/**
 * How far apart the program's own workings of the same refunded pieces lie,
 * all refunds of an order together. A piece comes to another cent when others
 * of its line went back before it, and when the shop's estimate stood in for
 * the invoice's figure, so a refund and the return invoice of the same pieces
 * may differ by that and no more. Pure but for the estimate.
 *
 * @param array    $source   erp_order_refund_lines(), an invoice's
 * @param array[]  $events   erp_order_refund_events()
 * @param callable $estimate items, earlier items => minor units
 * @return int minor units
 */
function erp_order_refund_span(array $source, array $events, callable $estimate)
{
    $span = 0;
    $sold = array_column($source['lines'], 'quantity', 'id');
    $sum = function (array $of, $key) {
        return array_reduce(array_column($of, $key), 'erp_order_refund_add_quantities', array());
    };

    foreach ($events as $index => $event) {
        $others = $events;
        unset($others[$index]);
        $worth = array();

        // None before it, those refunded before it and all the others; the
        // last two with itself as well: a refund worked out after its own
        // return invoice took the pieces still left, when there were enough.
        $earlier = array_slice($events, 0, $index);

        foreach (array(array(), $earlier, $others, array_slice($events, 0, $index + 1), $events) as $before) {
            $lines = $sum($before, 'lines');

            foreach ($event['lines'] as $id => $count) {
                if (($lines[$id] ?? 0) + $count > ($sold[$id] ?? 0) + 0.00001) {
                    continue 2;
                }
            }

            foreach (array(true, false) as $figured) {
                $built = erp_order_refund_amount(erp_order_refund_before($source, $lines, $figured), $event['lines']);

                if ($built['error'] === '') {
                    $worth[] = (int) $built['amount'];
                }
            }

            if ($event['items']) {
                $worth[] = (int) $estimate($event['items'], $sum($before, 'items'));
            }
        }

        $span += $worth ? max($worth) - min($worth) : 0;
    }

    return $span;
}

/**
 * The refund lines as they stood with some pieces given back. Pure.
 *
 * @param array $source  erp_order_refund_lines()
 * @param array $given   line id => pieces given back
 * @param bool  $figured with what the given pieces came to, as after their
 *                       return invoice; without, as after a refund that only
 *                       noted them
 * @return array
 */
function erp_order_refund_before(array $source, array $given, $figured)
{
    $none = array('returned_line_total' => 0, 'returned_discount' => 0, 'returned_tax' => 0, 'returned_tax2' => 0, 'returned_withholding' => 0);
    $lines = array();

    foreach ($source['lines'] as $line) {
        $lines[(int) $line['id']] = array('returned_qty' => 0, 'remaining_qty' => (float) $line['quantity']) + $none + $line;
    }

    $back = array();

    foreach (array_intersect_key($given, $lines) as $id => $count) {
        if ($count > 0.00001) {
            $back[$id] = (float) $count;
        }
    }

    $built = ($figured && $back) ? erp_return_build($lines, $back, (int) ($source['step'] ?? 1)) : array('lines' => array());
    $figures = array_column($built['lines'], null, 'parent_line_id');

    foreach ($back as $id => $count) {
        $lines[$id]['returned_qty'] = $count;
        $lines[$id]['remaining_qty'] = (float) $lines[$id]['quantity'] - $count;

        if (!isset($figures[$id])) {
            $lines[$id] = array_diff_key($lines[$id], $none);
            continue;
        }

        $lines[$id]['returned_line_total'] = $figures[$id]['line_total'];
        $lines[$id]['returned_discount'] = $figures[$id]['discount_amount'];
        $lines[$id]['returned_tax'] = $figures[$id]['tax_total'];
        $lines[$id]['returned_tax2'] = $figures[$id]['tax2_amount'];
        $lines[$id]['returned_withholding'] = $figures[$id]['withholding_amount'];
    }

    return array('lines' => array_values($lines)) + $source;
}

/**
 * The quantities the return form opens with when it is asked from the
 * documents card of an order that goes on: the refunded pieces no return
 * invoice carries, never the goods the customer kept.
 *
 * @param array $invoice  the sale's erp_invoices row
 * @param int   $order_id the order the form was opened from
 * @return array|null invoice line id => quantity, empty when the refund names
 *                    none; null when everything left goes back. On an invoice
 *                    of several orders everything left of this order is named
 *                    line by line.
 */
function erp_return_order_preset(array $invoice, $order_id)
{
    $order = ((int) $order_id > 0) ? db_item("SELECT id, status, erp_invoice_id, " . (pg_schema_has('orders', 'refunded_amount') ? 'refunded_amount' : '0 AS refunded_amount') . "
        FROM orders WHERE id = '" . (int) $order_id . "'") : null;

    if (!$order || ((int) $order['erp_invoice_id'] !== (int) $invoice['id'])) {
        return null;
    }

    $shared = erp_invoice_shares_order($invoice, (int) $order['id']);
    $sold = $shared ? erp_invoice_order_sold((int) $invoice['id'], (int) $order['id']) : (int) $invoice['grand_total'];

    // The whole order goes back, or nothing was refunded: goods that came
    // back unpaid are named as well.
    if (((string) $order['status'] === 'cancelled') || ((int) $order['refunded_amount'] >= $sold)
        || (((int) $order['refunded_amount'] <= 0) && !erp_order_returned_unpaid((int) $order['id']))) {
        return $shared ? erp_return_order_left(erp_returnable_lines((int) $invoice['id']), (int) $order['id']) : null;
    }

    $open = erp_order_refund_pieces_read((int) $order['id'])['open'] ?? array();

    return ((int) $order['refunded_amount'] <= 0) ? erp_order_credit_units($open) : $open;
}

/**
 * What is left to give back of one order on an invoice of several. A credit
 * line is left out: it comes back with the goods (erp_return_build()). Pure.
 *
 * @param array $lines    erp_returnable_lines()
 * @param int   $order_id
 * @return array invoice line id => quantity
 */
function erp_return_order_left(array $lines, $order_id)
{
    $left = array();

    foreach ($lines as $line) {
        if (((int) $line['order_id'] === (int) $order_id) && ((int) $line['line_total'] >= 0) && ((float) $line['remaining_qty'] > 0.00001)) {
            $left[(int) $line['id']] = (float) $line['remaining_qty'];
        }
    }

    return $left;
}
