<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A return invoice for sets of which the buyer kept some parts: the set stays
 * one line, its amount is lowered by what the kept parts took off the refund
 * (order_return_item_parts.kept_amount) and its text names them.
 *
 * Loaded by its callers.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/return_kept_later.php');

/**
 * What the buyer kept of the quantities a return invoice takes back.
 *
 * @param array    $parent       the sale's erp_invoices row
 * @param array    $parent_lines erp_returnable_lines()
 * @param array    $quantities   line id => quantity
 * @param int|null $return_id    the order's return the document is for; 0:
 *                               none; null: not known, the order's returns
 *                               are laid over the units in the order they were
 *                               refunded in
 * @return array line id => pg_return_kept_over(); only lines with a kept part
 */
function erp_return_kept_lines(array $parent, array $parent_lines, array $quantities, $return_id = null)
{
    if (((string) $parent['direction'] !== 'sales') || ($return_id === 0)) {
        return array();
    }

    // The orders whose goods come back; an order line is of one order alone.
    $pieces = array();
    $orders = array();

    foreach (erp_invoice_orders_from($parent, array_filter($parent_lines, function ($line) use ($quantities) {
        return (float) ($quantities[(int) $line['id']] ?? 0) > 0;
    })) as $order_id) {
        $of_order = array_filter(pg_return_kept_pieces($order_id, (int) $return_id, true), function ($of_line) {
            return array_filter(array_column($of_line, 'kept')) !== array();
        });

        if ($of_order) {
            $pieces += $of_order;
            $orders[] = $order_id;
        }
    }

    if (!$pieces) {
        return array();
    }

    $items = erp_return_line_items($parent, $orders);
    $kept = array();

    foreach ($parent_lines as $line) {
        $id = (int) $line['id'];
        $count = (float) ($quantities[$id] ?? 0);

        if (($count > 0) && isset($items[$id], $pieces[$items[$id]])) {
            $over = pg_return_kept_over($pieces[$items[$id]], ($return_id === null) ? (float) $line['returned_qty'] : 0, $count, (int) ($line['money_step'] ?? 1));

            if ($over['parts']) {
                $kept[$id] = $over;
            }
        }
    }

    return $kept;
}

/**
 * The lines of an invoice and the order lines they were made from, of each of
 * the orders asked about.
 *
 * @param array $parent the sale's erp_invoices row
 * @param int[] $orders the orders the lines are asked of
 * @return array invoice line id => order item id; without the lines of an
 *               order that has another document or whose lines do not match
 */
function erp_return_line_items(array $parent, array $orders)
{
    $items = array();

    foreach ($orders as $order_id) {
        $items += erp_return_order_line_items($parent, (int) $order_id);
    }

    return $items;
}

/**
 * erp_return_line_items() of one order.
 *
 * @param array $parent   the sale's erp_invoices row
 * @param int   $order_id
 * @return array invoice line id => order item id
 */
function erp_return_order_line_items(array $parent, $order_id)
{
    $source = erp_order_refund_lines($order_id);

    if (!is_array($source) || ($source['source'] !== 'invoice') || ((int) $source['invoice_id'] !== (int) $parent['id'])) {
        return array();
    }

    $products = array();

    foreach ((array) db_items("SELECT id, product_id FROM order_items WHERE (order_id = '" . $order_id . "') AND (saved_for_later = 0) ORDER BY id") as $row) {
        $products[(int) $row['id']] = (int) $row['product_id'];
    }

    return array_flip(pg_return_erp_line_map($products, $source) ?? array());
}

/**
 * The names the parts of some lines' sets were sold under in the order each
 * line came from (pg_return_kept_names()).
 *
 * @param array $parent       the sale's erp_invoices row
 * @param array $parent_lines erp_returnable_lines()
 * @param array $parts        line id => product ids
 * @return array line id => product id => name, plain text
 */
function erp_return_part_names(array $parent, array $parent_lines, array $parts)
{
    $orders = array();

    foreach ($parent_lines as $line) {
        if (!empty($parts[(int) $line['id']])) {
            $orders[erp_invoice_line_order($parent, $line)][] = (int) $line['id'];
        }
    }

    $names = array();

    foreach ($orders as $order_id => $line_ids) {
        $of_order = array_intersect_key($parts, array_flip($line_ids));
        $names += array_fill_keys($line_ids, pg_return_kept_names(array_merge(...array_values($of_order)), $order_id));
    }

    return $names;
}

/**
 * The totals of a return's lines. Pure.
 *
 * @param array $lines erp_return_build()['lines']
 * @return array
 */
function erp_return_line_totals(array $lines)
{
    $totals = array();

    foreach (array('subtotal' => 'line_total', 'discount_total' => 'discount_amount', 'tax_total' => 'tax_total',
        'tax2_total' => 'tax2_amount', 'withholding_total' => 'withholding_amount') as $total => $field) {
        $totals[$total] = array_sum(array_column($lines, $field));
    }

    return $totals + array('grand_total' => $totals['subtotal'] - $totals['discount_total'] + $totals['tax_total'] - $totals['withholding_total']);
}

/**
 * erp_return_build() for a return invoice, with the parts the buyer kept
 * taken off, and the kept parts that come back later as lines of their own.
 * A line of which nothing came back is left out of the document.
 *
 * @param array    $parent       the sale's erp_invoices row
 * @param array    $parent_lines erp_returnable_lines()
 * @param array    $quantities   line id => quantity
 * @param int|null $return_id    erp_return_kept_lines()
 * @return array erp_return_build()'s, with kept (line id => product id =>
 *               units left out of the stock moves)
 */
function erp_return_build_kept(array $parent, array $parent_lines, array $quantities, $return_id = null)
{
    $later = erp_return_later_parts($parent, $parent_lines, (int) $return_id);

    if (!$later) {
        return erp_return_build_less($parent, $parent_lines, $quantities, $return_id);
    }

    $built = array_filter($quantities) ? erp_return_build_less($parent, $parent_lines, $quantities, $return_id)
        : array('lines' => array(), 'totals' => array(), 'is_full' => false, 'error' => '', 'kept' => array());

    return ($built['error'] === '') ? erp_return_later_add($built, $parent, $parent_lines, $later) : $built;
}

/**
 * erp_return_build_kept() without the parts that come back later.
 *
 * @param array    $parent       the sale's erp_invoices row
 * @param array    $parent_lines erp_returnable_lines()
 * @param array    $quantities   line id => quantity
 * @param int|null $return_id    erp_return_kept_lines()
 * @return array as erp_return_build_kept()
 */
function erp_return_build_less(array $parent, array $parent_lines, array $quantities, $return_id = null)
{
    $kept = erp_return_kept_lines($parent, $parent_lines, $quantities, $return_id);
    $before = count(array_filter($quantities));

    foreach ($kept as $id => $of_line) {
        if ($of_line['whole'] >= (float) $quantities[$id] - 0.00001) {
            unset($quantities[$id], $kept[$id]);
        }
    }

    if (($before > 0) && !array_filter($quantities)) {
        return array('lines' => array(), 'totals' => array(), 'is_full' => false, 'kept' => array(),
            'error' => lang('The buyer kept every part of these sets, so there is nothing for a return invoice to take back.'));
    }

    $built = erp_return_build($parent_lines, $quantities);

    if (($built['error'] !== '') || !$kept) {
        return $built + array('kept' => array());
    }

    $first = reset($parent_lines);
    $names = erp_return_part_names($parent, $parent_lines, array_map(function ($of_line) {
        return array_keys($of_line['parts']);
    }, $kept));
    $texts = array();

    // Each order in its own language.
    foreach (erp_invoice_orders_from($parent, array_filter($parent_lines, function ($line) use ($kept) {
        return isset($kept[(int) $line['id']]);
    })) as $order_id) {
        $of_order = array_intersect_key($kept, array_flip(array_column(erp_invoice_order_lines($parent, $parent_lines, $order_id), 'id')));
        $texts += (array) pg_order_mail_lang(db_item("SELECT * FROM orders WHERE id = '" . $order_id . "'"), function () use ($of_order, $names) {
            $texts = array();

            foreach ($of_order as $line_id => $of_line) {
                $parts = array();

                foreach ($of_line['parts'] as $product_id => $part) {
                    $parts[] = array('units' => $part['units'], 'name' => $names[$line_id][$product_id]);
                }

                $texts[$line_id] = lang(array('string' => 'kept by the buyer: {var:1}', 'vars' => array(pg_return_kept_list($parts))));
            }

            return $texts;
        });
    }

    return erp_return_kept_lower($built, $kept, $texts, (int) ($first['money_step'] ?? 1));
}

/**
 * Lower a built return by what was kept of its lines. The line keeps its
 * quantity, unit price and amount; what comes off stands in its discount and,
 * in proportion, in its taxes, so the line still adds up on the paper. Pure.
 *
 * @param array $built erp_return_build()
 * @param array $kept  line id => amount, parts (product id => units)
 * @param array $texts line id => what its text says of the kept parts
 * @param int   $step  the currency's smallest unit in hundredths
 * @return array $built with kept
 */
function erp_return_kept_lower(array $built, array $kept, array $texts, $step = 1)
{
    $built['kept'] = array();

    foreach ($built['lines'] as $index => $line) {
        $id = (int) $line['parent_line_id'];

        if (!isset($kept[$id])) {
            continue;
        }

        $built['kept'][$id] = array_map(function ($part) {
            return $part['units'];
        }, $kept[$id]['parts']);
        $line['description'] = erp_return_kept_text((string) $line['description'], $texts[$id] ?? '');
        $payable = (int) $line['line_total'] - (int) $line['discount_amount'] + (int) $line['tax_total'] - (int) $line['withholding_amount'];
        $off = min(max(0, $payable), max(0, (int) $kept[$id]['amount']));

        if ($off > 0) {
            $built['is_full'] = false;

            foreach (array('tax_total', 'tax2_amount', 'withholding_amount') as $field) {
                $line[$field] = (int) pg_round_to_step((int) round((int) $line[$field] * (($payable - $off) / $payable)), $step);
            }

            $line['tax2_amount'] = min($line['tax2_amount'], $line['tax_total']);
            $line['discount_amount'] = (int) $line['line_total'] - ($payable - $off - $line['tax_total'] + $line['withholding_amount']);
        }

        $built['lines'][$index] = $line;
    }

    $built['totals'] = erp_return_line_totals($built['lines']);

    return $built;
}

/**
 * A return line's text with the kept parts after it, within the 255
 * characters a line holds; a long product name is cut before the parts are.
 * Pure.
 *
 * @param string $description
 * @param string $text
 * @return string
 */
function erp_return_kept_text($description, $text)
{
    if ($text === '') {
        return $description;
    }

    $text = mb_substr($text, 0, 200, 'UTF-8');
    $room = 255 - mb_strlen($text, 'UTF-8') - 3;

    if (mb_strlen($description, 'UTF-8') > $room) {
        $description = rtrim(mb_substr($description, 0, $room - 1, 'UTF-8')) . '…';
    }

    return $description . ' (' . $text . ')';
}

/**
 * The sold lines with what their earlier returns would have given back in
 * full. A return invoice lowered by a kept part says less than its units come
 * to, and the return that empties the line takes what is left of it: without
 * this it would give the kept part back after all.
 *
 * @param array $lines erp_returnable_lines() with money_step, tax_inside,
 *                     returned_* and remaining_qty
 * @return array the same lines
 */
function erp_return_kept_natural(array $lines)
{
    $asked = array();

    foreach ($lines as $index => $line) {
        $sold = (float) $line['quantity'];
        $back = (float) $line['returned_qty'];

        // Only the discount grows when a line is lowered.
        if (($back > 0.00001) && ($sold > 0) && ((int) $line['line_total'] > 0)
            && ((int) ($line['returned_discount'] ?? 0) > (int) $line['discount_amount'] * $back / $sold + (int) $line['money_step'])) {
            $asked[(int) $line['id']] = $index;
        }
    }

    if (!$asked) {
        return $lines;
    }

    $pieces = array();

    foreach ((array) db_items("SELECT r.parent_line_id, r.quantity FROM erp_invoice_items r
        INNER JOIN erp_invoices d ON d.id = r.invoice_id
        WHERE (r.parent_line_id IN (" . implode(',', array_keys($asked)) . ")) AND (d.doc_type = 'return') AND (d.status <> 'cancelled')
            AND NOT " . erp_return_part_exists_sql('r') . "
        ORDER BY d.id, r.id") as $row) {
        $pieces[(int) $row['parent_line_id']][] = (float) $row['quantity'];
    }

    foreach ($asked as $id => $index) {
        $lines[$index] = erp_return_kept_replayed($lines[$index], $pieces[$id] ?? array());
    }

    return $lines;
}

/**
 * One sold line with its earlier returns worked out again, piece by piece,
 * when they gave back less than their units come to. Pure.
 *
 * @param array   $line
 * @param float[] $pieces the quantities that came back, in their order
 * @return array
 */
function erp_return_kept_replayed(array $line, array $pieces)
{
    $fields = array('returned_line_total' => 'line_total', 'returned_discount' => 'discount_amount', 'returned_tax' => 'tax_total',
        'returned_tax2' => 'tax2_amount', 'returned_withholding' => 'withholding_amount');
    $full = array_merge($line, array_fill_keys(array_keys($fields), 0), array('returned_qty' => 0, 'remaining_qty' => (float) $line['quantity']));

    foreach ($pieces as $quantity) {
        $built = erp_return_build(array($full), array((int) $line['id'] => $quantity));

        if ($built['error'] !== '') {
            return $line;
        }

        foreach ($fields as $returned => $field) {
            $full[$returned] += (int) $built['lines'][0][$field];
        }

        $full['returned_qty'] += $quantity;
        $full['remaining_qty'] -= $quantity;
    }

    // A rounding of one unit a piece is not a kept part.
    if ((int) $line['returned_discount'] - $full['returned_discount'] <= count($pieces) * (int) $line['money_step']) {
        return $line;
    }

    return array_merge($line, array_intersect_key($full, array_intersect_key($fields, $line)));
}
