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
 * @param array[]|null $before those of them that were refunded before it: of
 *                        several papers with its pieces they have the first;
 *                        null: not asked, the newest is named
 * @return array state (none, already, or unsure: somebody has to look), paper
 *               (the one it has, or null)
 */
function pg_return_invoice_mine($mine, $papers, $others, $before = null)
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
        $first = ($before === null) ? count($equal) : count(array_filter($before, function ($units) use ($same, $mine) { return $same($units, $mine); }));

        return array('state' => 'already', 'paper' => $equal[min($first, count($equal) - 1)]);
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
 * @return array|null invoice line id => pieces, and of a kept part that comes
 *                    back later pg_return_invoice_key() => its units; null when
 *                    a line is not on it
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

    foreach ($return['items'] as $item) {
        foreach ($item['coming'] ?? array() as $part) {
            if (!isset($map[(int) $item['order_item_id']])) {
                return null;
            }

            if ($part['units'] > 0) {
                $units[pg_return_invoice_key($map[(int) $item['order_item_id']], $part['product_id'], 0)] = (float) $part['units'];
            }
        }
    }

    return $units;
}

/**
 * The name a line of a return invoice goes by: its sold line, or, for a kept
 * part of a returned set, the sold line and the part. Pure.
 *
 * @param int $line
 * @param int $product_id   the return line's product
 * @param int $sold_product the sold line's
 * @return int|string
 */
function pg_return_invoice_key($line, $product_id, $sold_product)
{
    return ((int) $product_id === (int) $sold_product) ? (int) $line : (int) $line . ':' . (int) $product_id;
}

/**
 * pg_return_invoice_mine() of a return on its invoice as they are now.
 *
 * @param array $return pg_return_load()
 * @param array $source erp_order_refund_lines() of its order
 * @return array state, paper; units (the return's own on the invoice) when it
 *               was looked for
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
    $sold = array_column($source['lines'], 'product_id', 'id');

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
        $key = pg_return_invoice_key($line, $row['product_id'], $sold[$line] ?? $row['product_id']);
        $papers[(int) $row['id']]['units'][$key] = ($papers[(int) $row['id']]['units'][$key] ?? 0) + (float) $row['quantity'];
    }

    if (!$papers) {
        return array('state' => 'none', 'paper' => null);
    }

    $others = array();

    $before = array();

    foreach ((array) db_items("SELECT id, refunded_at FROM order_returns WHERE order_id = '" . $order_id . "' AND id <> '" . (int) $return['id'] . "' AND refunded_at > 0") as $row) {
        $other = pg_return_load((int) $row['id']);
        $units = $other ? pg_return_invoice_units($other, $map) : null;

        if ($units === null) {
            return $unsure;
        }

        $others[] = $units;

        if (array((int) $row['refunded_at'], (int) $row['id']) < array((int) ($return['refunded_at'] ?? 0) ?: PHP_INT_MAX, (int) $return['id'])) {
            $before[] = $units;
        }
    }

    return pg_return_invoice_mine($mine, array_values($papers), $others, $before) + array('units' => $mine);
}

/**
 * The return invoice of a return that was refunded, or exchanged. Such a
 * return is asked about again: its Exchange card keeps offering the document
 * while it is missing, and it is refunded once more when its exchange order
 * was cancelled. A return not refunded yet has none.
 *
 * @param int   $return_id 0 for none
 * @param array $source    erp_order_refund_lines() of its order, an invoice's
 * @return array|null id, full_number, units, mine (the return's own units)
 */
function pg_return_invoice_paper($return_id, array $source)
{
    if (((int) $return_id <= 0) || !db_value("SELECT id FROM order_returns WHERE (id = '" . (int) $return_id . "') AND ((refunded_at > 0)"
        . (pg_schema_has('order_returns', 'exchange_order_id') ? " OR (exchange_order_id > 0)" : "") . ")")) {
        return null;
    }

    $return = pg_return_load((int) $return_id);
    $found = $return ? pg_return_invoice_found($return, $source) : array('state' => 'none');

    return ($found['state'] === 'already') ? $found['paper'] + array('mine' => $found['units']) : null;
}

/**
 * What a return's own invoice credits for it, the kept parts of its sets off
 * already: the whole paper, or of one written for more goods the share of the
 * return's lines, with the lines below zero in proportion.
 *
 * @param array $paper pg_return_invoice_paper()
 * @return int minor units
 */
function pg_return_invoice_credit(array $paper)
{
    $rows = (array) db_items("SELECT r.parent_line_id, r.product_id, sold.product_id AS sold_product, r.quantity, r.line_total, r.discount_amount, r.tax_total, "
        . (pg_schema_has('erp_invoice_items', 'withholding_amount') ? 'r.withholding_amount' : '0 AS withholding_amount') . ", d.grand_total
        FROM erp_invoices d INNER JOIN erp_invoice_items r ON r.invoice_id = d.id
        LEFT JOIN erp_invoice_items sold ON sold.id = r.parent_line_id
        WHERE d.id = '" . (int) $paper['id'] . "' ORDER BY r.id");

    return pg_return_invoice_share($rows, $paper['units'], $paper['mine']);
}

/**
 * pg_return_invoice_credit() of a paper's lines. Pure.
 *
 * @param array[] $rows  the paper's lines, each with the paper's grand_total
 * @param array   $units invoice line id => pieces on the paper
 * @param array   $mine  invoice line id => pieces of the return
 * @return int minor units, never below zero
 */
function pg_return_invoice_share(array $rows, array $units, array $mine)
{
    $more = array_filter(array_keys($units), function ($line) use ($units, $mine) {
        return (float) $units[$line] > (float) ($mine[$line] ?? 0) + 0.00001;
    });

    if (!$more) {
        return max(0, (int) ($rows[0]['grand_total'] ?? 0));
    }

    $goods = 0;
    $own = 0;
    $credits = 0;
    $amount = 0;

    foreach ($rows as $row) {
        $line = pg_return_invoice_key($row['parent_line_id'], $row['product_id'] ?? 0, $row['sold_product'] ?? ($row['product_id'] ?? 0));
        $worth = (int) $row['line_total'] - (int) $row['discount_amount'] + (int) $row['tax_total'] - (int) $row['withholding_amount'];

        if ((int) $row['line_total'] < 0) {
            $credits += $worth;
            continue;
        }

        $share = (float) ($mine[$line] ?? 0) / max(0.0001, (float) ($units[$line] ?? $row['quantity']));
        $goods += (int) $row['line_total'];
        $own += (int) $row['line_total'] * $share;
        $amount += (int) round($worth * $share);
    }

    return max(0, $amount + (($goods > 0) ? (int) round($credits * $own / $goods) : 0));
}

/**
 * Whether a refunded or exchanged return has its return invoice
 * (pg_return_invoice_paper()).
 *
 * @param int   $return_id 0 for none
 * @param array $source    erp_order_refund_lines() of its order, an invoice's
 * @return bool
 */
function pg_return_invoice_issued($return_id, array $source)
{
    return pg_return_invoice_paper($return_id, $source) !== null;
}
