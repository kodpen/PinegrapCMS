<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which return invoice of the ERP a customer return has already. Every screen
 * that offers to issue one asks here first, so the same goods are not taken
 * back twice. The callers load the ERP and the returns.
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
 * The return invoice a return has already. The register keeps no word of
 * which return a return invoice was written for, so it is told by its lines
 * among those written since the return was opened: one that gives back exactly
 * this return's pieces is its own unless another return of the order has the
 * same pieces. Pure.
 *
 * @param array   $mine   invoice line id => pieces of this return
 * @param array[] $papers return invoices of the invoice: id, full_number,
 *                        units (invoice line id => pieces)
 * @param array[] $others the same pieces of the order's other refunded returns
 * @return array state (none, already, or unsure: somebody has to look), paper
 *               (the one it has, or null)
 */
function pg_return_invoice_mine($mine, $papers, $others)
{
    $same = function ($a, $b) {
        foreach ($a + $b as $line => $unused) {
            if (abs((float) ($a[$line] ?? 0) - (float) ($b[$line] ?? 0)) > 0.00001) {
                return false;
            }
        }

        return true;
    };
    $equal = array();
    $near = array();

    foreach ($papers as $paper) {
        if ($same($mine, $paper['units'])) {
            $equal[] = $paper;
        } elseif (array_intersect_key($mine, $paper['units'])
            && !array_filter($others, function ($units) use ($same, $paper) { return $same($units, $paper['units']); })) {
            $near[] = $paper;
        }
    }

    $rivals = array_filter($others, function ($units) use ($same, $mine) { return $same($units, $mine); });

    if (count($equal) > count($rivals)) {
        return array('state' => 'already', 'paper' => end($equal));
    }

    if (!$equal && !$near) {
        return array('state' => 'none', 'paper' => null);
    }

    // Written for more than this return, and no other return has its lines.
    if (!array_filter($others, function ($units) use ($mine) { return (bool) array_intersect_key($units, $mine); })) {
        foreach ($near as $paper) {
            $short = array_filter(array_keys($mine), function ($line) use ($mine, $paper) {
                return (float) ($paper['units'][$line] ?? 0) < (float) $mine[$line] - 0.00001;
            });

            if (!$short) {
                return array('state' => 'already', 'paper' => $paper);
            }
        }
    }

    return array('state' => 'unsure', 'paper' => null);
}

/**
 * The pieces of a return on its order's invoice: a set of which nothing came
 * back stands on no return invoice (pg_return_refund_plan()).
 *
 * @param array $return pg_return_load()
 * @param array $map    order item id => invoice line id
 * @return array|null invoice line id => pieces; null when a line is not on it
 */
function pg_return_invoice_units($return, $map)
{
    $kept = pg_return_kept_of_return((int) $return['order_id'], (int) $return['id']);
    $units = array();

    foreach (array_diff_key(pg_return_refund_quantities($return), $kept['whole']) as $item_id => $count) {
        if (!isset($map[$item_id])) {
            return null;
        }

        $units[(int) $map[$item_id]] = ($units[(int) $map[$item_id]] ?? 0) + (float) $count;
    }

    return $units;
}

/**
 * pg_return_invoice_mine() of a return on its invoice as they are now.
 *
 * @param array $return pg_return_load()
 * @param array $source erp_order_refund_lines() of its order
 * @return array state, paper
 */
function pg_return_invoice_found($return, $source)
{
    $unsure = array('state' => 'unsure', 'paper' => null);
    $order_id = (int) $return['order_id'];
    $items = array_column((array) db_items("SELECT id, product_id FROM order_items WHERE order_id = '" . $order_id . "' AND saved_for_later = 0 ORDER BY id"), 'product_id', 'id');
    $map = pg_return_erp_line_map($items, $source);
    $mine = is_array($map) ? pg_return_invoice_units($return, $map) : null;

    if (!$mine) {
        return $unsure;
    }

    $papers = array();
    $lines = array_flip($map);
    $by_product = array_column($source['lines'], 'id', 'product_id');

    foreach ((array) db_items("SELECT d.id, d.full_number, r.parent_line_id, r.product_id, r.quantity
        FROM erp_invoices d INNER JOIN erp_invoice_items r ON r.invoice_id = d.id
        WHERE d.parent_invoice_id = '" . (int) $source['invoice_id'] . "' AND d.doc_type = 'return' AND d.status <> 'cancelled'
            AND d.created_at >= '" . (int) $return['requested_at'] . "'
        ORDER BY d.id, r.id") as $row) {
        // A line written before the register knew its parent goes by its product.
        $line = (int) $row['parent_line_id'] ?: (int) ($by_product[(int) $row['product_id']] ?? 0);

        // Shipping, or a discount line, which follows the goods.
        if (!isset($lines[$line])) {
            continue;
        }

        $papers += array((int) $row['id'] => array('id' => (int) $row['id'], 'full_number' => (string) $row['full_number'], 'units' => array()));
        $papers[(int) $row['id']]['units'][$line] = ($papers[(int) $row['id']]['units'][$line] ?? 0) + (float) $row['quantity'];
    }

    if (!$papers) {
        return array('state' => 'none', 'paper' => null);
    }

    $others = array();

    foreach ((array) db_items("SELECT id FROM order_returns WHERE order_id = '" . $order_id . "' AND id <> '" . (int) $return['id'] . "' AND refunded_at > 0") as $row) {
        $other = pg_return_load((int) $row['id']);
        $units = $other ? pg_return_invoice_units($other, $map) : null;

        if ($units === null) {
            return $unsure;
        }

        $others[] = $units;
    }

    return pg_return_invoice_mine($mine, array_values($papers), $others);
}

/**
 * Whether a return that was refunded, or exchanged, has its return invoice.
 * Such a return is asked about again: its Exchange card keeps offering the
 * document while it is missing, and it is refunded once more when its
 * exchange order was cancelled. A return not refunded yet has none.
 *
 * @param int   $return_id 0 for none
 * @param array $source    erp_order_refund_lines() of its order, an invoice's
 * @return bool
 */
function pg_return_invoice_issued($return_id, array $source)
{
    if (((int) $return_id <= 0) || !db_value("SELECT id FROM order_returns WHERE (id = '" . (int) $return_id . "') AND ((refunded_at > 0)"
        . (pg_schema_has('order_returns', 'exchange_order_id') ? " OR (exchange_order_id > 0)" : "") . ")")) {
        return false;
    }

    $return = pg_return_load((int) $return_id);

    return $return && (pg_return_invoice_found($return, $source)['state'] === 'already');
}
