<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The return invoice of a kept part that comes back after its set
 * (includes/fn/returns_kept_later.php). The part stands on it as a line of
 * its own: its product and units, the set's invoice line as parent_line_id.
 * A return line whose product is not its parent line's is such a part; the
 * set's own units came back before, so it never counts as returned quantity.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept_later.php');

/**
 * Whether a return line is a part of its sold line's set and not units of the
 * line itself. Pure.
 *
 * @param string $back the return line's table alias
 * @param string $sold the sold line's
 * @return string SQL condition
 */
function erp_return_part_sql($back, $sold)
{
    return '((' . $back . '.parent_line_id = ' . $sold . '.id) AND (' . $back . '.product_id > 0) AND (' . $back . '.product_id <> ' . $sold . '.product_id))';
}

/**
 * erp_return_part_sql() for a query that has the return line alone. Pure.
 *
 * @param string $back the return line's table alias
 * @return string SQL condition
 */
function erp_return_part_exists_sql($back)
{
    return '(EXISTS (SELECT 1 FROM erp_invoice_items sold_set WHERE ' . erp_return_part_sql($back, 'sold_set') . '))';
}

/**
 * The parts a later return gives back, on the lines of its order's invoice;
 * none once a return invoice credits them.
 *
 * @param array $parent       the sale's erp_invoices row
 * @param array $parent_lines erp_returnable_lines()
 * @param int   $return_id    the order's return
 * @return array line id => product id => units, amount
 */
function erp_return_later_parts(array $parent, array $parent_lines, $return_id)
{
    if (((int) $return_id <= 0) || ((string) $parent['direction'] !== 'sales')) {
        return array();
    }

    // On an invoice of several orders, the one the return is of.
    $orders = erp_invoice_orders_from($parent, $parent_lines);
    $order_id = (count($orders) > 1)
        ? (int) db_value("SELECT order_id FROM order_returns WHERE id = '" . (int) $return_id . "'")
        : (int) reset($orders);

    if (!in_array($order_id, $orders, true)) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_invoice_found.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');
    $source = erp_order_refund_lines($order_id);

    // A second press of the same hand-over would credit the parts twice.
    if (is_array($source) && (pg_return_invoice_paper((int) $return_id, $source) !== null)) {
        return array();
    }

    $first = reset($parent_lines);
    $later = pg_return_later_of_return($order_id, (int) $return_id, (int) ($first['money_step'] ?? 1))['lines'];
    $parts = array();

    foreach ($later ? erp_return_line_items($parent, array($order_id)) : array() as $line_id => $item_id) {
        if (isset($later[$item_id])) {
            $parts[$line_id] = array_filter($later[$item_id], function ($part) {
                return $part['amount'] > 0;
            });
        }
    }

    return array_filter($parts);
}

/**
 * The refunded return of an order whose kept parts stand on no return invoice
 * yet, the first one refunded: whoever issues it is not always the one who
 * refunded, and the hand-off of the refund is in that person's session.
 *
 * @param array $parent       the sale's erp_invoices row
 * @param array $parent_lines erp_returnable_lines()
 * @param int   $order_id
 * @return array return_id (0 for none), quantities (invoice line id => 0, as
 *               pg_return_later_hand_off() names the lines)
 */
function erp_return_later_waiting(array $parent, array $parent_lines, $order_id)
{
    foreach (pg_returns_ready() ? (array) db_items("SELECT DISTINCT order_returns.id, order_returns.refunded_at
        FROM order_returns
        INNER JOIN order_return_items ON order_return_items.return_id = order_returns.id
        WHERE (order_returns.order_id = '" . (int) $order_id . "') AND (order_returns.refunded_at > 0) AND (order_return_items.quantity = 0)
        ORDER BY order_returns.refunded_at, order_returns.id") : array() as $row) {
        $parts = erp_return_later_parts($parent, $parent_lines, (int) $row['id']);

        if ($parts) {
            return array('return_id' => (int) $row['id'], 'quantities' => array_fill_keys(array_keys($parts), 0));
        }
    }

    return array('return_id' => 0, 'quantities' => array());
}

/**
 * One part that comes back, as a line of a return invoice: worth its amount,
 * tax included. It takes its share of the set's taxes, worked out over all that
 * came back so far, so that a set given back part by part leaves no cent of
 * tax behind; never more than earlier returns left of them, and all of what is
 * left when it takes the last of the set's money. Pure.
 *
 * @param array  $sold        the set's invoice line
 * @param array  $back        what every return line of it gave back so far:
 *                            line_total, discount_amount, tax_total,
 *                            tax2_amount, withholding_amount
 * @param int    $product_id
 * @param array  $part        units, amount
 * @param string $description
 * @param int    $step        the currency's smallest unit in hundredths
 * @return array|null a line of erp_return_build(); null when nothing is left
 */
function erp_return_part_line(array $sold, array $back, $product_id, array $part, $description, $step = 1)
{
    $payable = function (array $line) {
        return (int) $line['line_total'] - (int) $line['discount_amount'] + (int) $line['tax_total'] - (int) ($line['withholding_amount'] ?? 0);
    };
    $paid = $payable($sold);
    $rest = $paid - $payable($back);
    $amount = min((int) $part['amount'], $rest);
    $units = (int) $part['units'];

    if (($amount <= 0) || ($units <= 0)) {
        return null;
    }

    $taxes = array();

    foreach (array('tax_total', 'tax2_amount', 'withholding_amount') as $field) {
        $left = max(0, (int) ($sold[$field] ?? 0) - (int) ($back[$field] ?? 0));
        $taxes[$field] = ($amount === $rest) ? $left
            : min($left, max(0, (int) pg_round_to_step((int) round((int) ($sold[$field] ?? 0) * (($paid - $rest + $amount) / $paid)), $step) - (int) ($back[$field] ?? 0)));
    }

    // What is left may be more tax than money, after a line of no tax.
    $taxes['tax_total'] = min($taxes['tax_total'], $amount + $taxes['withholding_amount']);
    $taxes['tax2_amount'] = min($taxes['tax2_amount'], $taxes['tax_total']);
    $net = $amount - $taxes['tax_total'] + $taxes['withholding_amount'];
    // The unit price is rounded up, and what that is too much is a discount.
    $price = (int) (ceil($net / ($units * $step)) * $step);

    return array(
        'parent_line_id'     => (int) $sold['id'],
        'product_id'         => (int) $product_id,
        'description'        => $description,
        'quantity'           => $units,
        'unit_code'          => $sold['unit_code'],
        'unit_price'         => $price,
        'discount_amount'    => $price * $units - $net,
        'tax_rate'           => (float) $sold['tax_rate'],
        'tax_total'          => $taxes['tax_total'],
        'tax2_rate'          => (float) ($sold['tax2_rate'] ?? 0),
        'tax2_amount'        => $taxes['tax2_amount'],
        'withholding_code'   => (string) ($sold['withholding_code'] ?? ''),
        'vat_exemption_code' => (string) ($sold['vat_exemption_code'] ?? ''),
        'gtip'               => '',
        'withholding_rate'   => (float) ($sold['withholding_rate'] ?? 0),
        'withholding_amount' => $taxes['withholding_amount'],
        'line_total'         => $price * $units,
        'on_behalf'          => erp_on_behalf_marked($sold) ? 1 : 0,
    );
}

/**
 * A built return with the lines of a later return's parts after its own.
 *
 * @param array $built        erp_return_build(), or no lines at all
 * @param array $parent       the sale's erp_invoices row
 * @param array $parent_lines erp_returnable_lines()
 * @param array $parts        erp_return_later_parts()
 * @return array $built
 */
function erp_return_later_add(array $built, array $parent, array $parent_lines, array $parts)
{
    $step = (int) (reset($parent_lines)['money_step'] ?? 1);
    $names = erp_return_part_names($parent, $parent_lines, array_map('array_keys', $parts));
    $orders = array();
    $fields = array('line_total', 'discount_amount', 'tax_total', 'tax2_amount', 'withholding_amount');
    $given = array();

    foreach ((array) db_items("SELECT r.parent_line_id, r.line_total, r.discount_amount, r.tax_total, "
        . (erp_invoice_lines_have_tax2() ? "r.tax2_amount" : "0 AS tax2_amount") . ", "
        . (erp_invoice_lines_have_withholding() ? "r.withholding_amount" : "0 AS withholding_amount") . "
        FROM erp_invoice_items r INNER JOIN erp_invoices d ON d.id = r.invoice_id
        WHERE (r.parent_line_id IN (" . implode(',', array_map('intval', array_keys($parts))) . ")) AND (d.doc_type = 'return') AND (d.status <> 'cancelled')") as $row) {
        $given[(int) $row['parent_line_id']][] = $row;
    }

    foreach ($parent_lines as $sold) {
        $id = (int) $sold['id'];
        $order_id = erp_invoice_line_order($parent, $sold);

        if (!empty($parts[$id]) && !isset($orders[$order_id])) {
            $orders[$order_id] = db_item("SELECT * FROM orders WHERE id = '" . $order_id . "'");
        }

        foreach ($parts[$id] ?? array() as $product_id => $part) {
            $back = array();

            foreach ($fields as $field) {
                $back[$field] = array_sum(array_column($given[$id] ?? array(), $field));
            }

            $text = (string) pg_order_mail_lang($orders[$order_id], function () use ($sold) {
                return lang(array('string' => 'part of {var:1}', 'vars' => array((string) $sold['description'])));
            });
            $line = erp_return_part_line($sold, $back, $product_id, $part, erp_return_kept_text($names[$id][$product_id], $text), $step);

            if ($line !== null) {
                $built['lines'][] = $line;
                $given[$id][] = $line;
            }
        }
    }

    if (!$built['lines']) {
        return array('error' => lang('Choose at least one line to return.')) + $built;
    }

    $built['is_full'] = false;
    $built['totals'] = erp_return_line_totals($built['lines']);

    return $built;
}

/**
 * The moves of a part that comes back: its units from what the set's line
 * moved of the product, at their cost. Pure.
 *
 * @param array $parent_moves the sale's moves of the set's line
 * @param int   $product_id   the part
 * @param float $units
 * @param float $before       units of the part earlier returns took back
 * @return array erp_stock_return_moves()
 */
function erp_return_part_moves(array $parent_moves, $product_id, $units, $before)
{
    $moves = array_values(array_filter($parent_moves, function ($move) use ($product_id) {
        return (int) $move['product_id'] === (int) $product_id;
    }));
    $moved = array_sum(array_column($moves, 'quantity'));
    $units = min((float) $units, $moved - (float) $before);

    return ($units > 0) ? erp_stock_return_moves($moves, $moved, $units, $before) : array();
}
