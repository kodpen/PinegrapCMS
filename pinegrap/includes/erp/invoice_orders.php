<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - which orders an invoice stands for.
 *
 * An invoice of one order names it on its header (erp_invoices.order_id) and
 * on each of its lines (erp_invoice_items.order_id). An invoice of several
 * orders has 0 on the header and an order on every line. A typed invoice has
 * 0 in both. So the header's 0 alone does not tell the last two apart; the
 * questions below do.
 *
 * Lines written before the column came hold 0 and are read through the header.
 * Until the update has run there is no such column: no statement names it then
 * and the header answers alone.
 *
 * A cancel takes the invoice off its orders (orders.erp_invoice_id) and leaves
 * the lines, so a cancelled invoice still says whose they were.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

/**
 * Whether an invoice's lines name their order (2026.11.0).
 *
 * @return bool
 */
function erp_invoice_line_orders_ready()
{
    return pg_schema_has('erp_invoice_items', 'order_id');
}

/**
 * The order of a new line, for its INSERT; '' while there is no such column.
 *
 * @param int $order_id  0 for a line of no order
 * @return string  "order_id = '…'," on a line of its own
 */
function erp_invoice_line_order_set_sql($order_id)
{
    return erp_invoice_line_orders_ready() ? "
                order_id = '" . (int) $order_id . "'," : '';
}

/**
 * The order an invoice's line came from: its own, else the header's. Pure.
 *
 * @param array $invoice  erp_invoices row (order_id)
 * @param array $line     erp_invoice_items row (order_id, missing before the update)
 * @return int  0 for a line of no order
 */
function erp_invoice_line_order($invoice, $line)
{
    $order_id = (int) ($line['order_id'] ?? 0);

    return ($order_id > 0) ? $order_id : (int) $invoice['order_id'];
}

/**
 * The orders an invoice stands for, from lines already read. Pure.
 *
 * @param array $invoice  erp_invoices row (order_id)
 * @param array $lines    Its erp_invoice_items rows, by line_no
 * @return int[]  Each order once, in the order of the lines; empty on a typed invoice
 */
function erp_invoice_orders_from($invoice, $lines)
{
    if ((int) $invoice['order_id'] > 0) {
        return array((int) $invoice['order_id']);
    }

    $orders = array();

    foreach ($lines as $line) {
        $order_id = erp_invoice_line_order($invoice, $line);

        if ($order_id > 0) {
            $orders[$order_id] = $order_id;
        }
    }

    return array_values($orders);
}

/**
 * The orders an invoice stands for. The lines are read only where the header
 * names no order.
 *
 * @param array $invoice  erp_invoices row (id, order_id)
 * @return int[]  Each order once, in the order of the lines; empty on a typed invoice
 */
function erp_invoice_orders($invoice)
{
    if (((int) $invoice['order_id'] > 0) || !erp_invoice_line_orders_ready()) {
        return erp_invoice_orders_from($invoice, array());
    }

    return array_map('intval', (array) db_values("SELECT order_id FROM erp_invoice_items
        WHERE invoice_id = '" . (int) $invoice['id'] . "' AND order_id > 0
        GROUP BY order_id
        ORDER BY MIN(line_no) ASC, order_id ASC"));
}

/**
 * Whether an invoice is typed: no order on its header and none on a line. A
 * typed sales invoice takes its goods out of stock; the goods of an order
 * left with the order.
 *
 * @param array $invoice  erp_invoices row (id, order_id)
 * @return bool
 */
function erp_invoice_is_typed($invoice)
{
    return count(erp_invoice_orders($invoice)) === 0;
}

/**
 * erp_invoice_is_typed() as a SQL condition.
 *
 * @param string $alias  The name erp_invoices has in the statement
 * @return string
 */
function erp_invoice_typed_sql($alias = 'i')
{
    if (!erp_invoice_line_orders_ready()) {
        return '(' . $alias . '.order_id = 0)';
    }

    return '(' . $alias . '.order_id = 0 AND NOT EXISTS (SELECT 1 FROM erp_invoice_items typed_line
        WHERE typed_line.invoice_id = ' . $alias . '.id AND typed_line.order_id > 0))';
}

/**
 * The sales invoice an order stands on, cancelled ones left out: its own, or
 * the one it shares with other orders.
 *
 * @param int $order_id
 * @return int  Invoice id, or 0
 */
function erp_invoice_of_order($order_id)
{
    $order_id = (int) $order_id;

    if ($order_id <= 0) {
        return 0;
    }

    $live = "direction = 'sales' AND doc_type = 'invoice' AND status <> 'cancelled'";
    $invoice_id = (int) db_value("SELECT id FROM erp_invoices
        WHERE order_id = '" . $order_id . "' AND " . $live . "
        LIMIT 1");

    if (($invoice_id > 0) || !erp_invoice_line_orders_ready()) {
        return $invoice_id;
    }

    return (int) db_value("SELECT id FROM erp_invoices
        WHERE id IN (SELECT invoice_id FROM erp_invoice_items WHERE order_id = '" . $order_id . "') AND " . $live . "
        LIMIT 1");
}

/**
 * Every sales invoice an order stands or stood on, cancelled ones included:
 * its own and those it shares with other orders.
 *
 * @param int $order_id
 * @return int[]
 */
function erp_sales_invoices_of_order($order_id)
{
    $order_id = (int) $order_id;

    if ($order_id <= 0) {
        return array();
    }

    $sales = "direction = 'sales' AND doc_type = 'invoice'";
    $ids = (array) db_values("SELECT id FROM erp_invoices WHERE order_id = '" . $order_id . "' AND " . $sales);

    if (erp_invoice_line_orders_ready()) {
        $ids = array_merge($ids, (array) db_values("SELECT id FROM erp_invoices
            WHERE id IN (SELECT invoice_id FROM erp_invoice_items WHERE order_id = '" . $order_id . "') AND " . $sales));
    }

    return array_values(array_unique(array_map('intval', $ids)));
}

/**
 * The lines of an invoice that belong to one order. Pure.
 *
 * Every line of an invoice that names the order on its header, and every line
 * of one whose lines name no order at all: such an invoice is not shared, and
 * the caller took it for the order's own.
 *
 * @param array $invoice  erp_invoices row (order_id)
 * @param array $lines    Its erp_invoice_items rows
 * @param int   $order_id
 * @return array  Rows of $lines, in their order
 */
function erp_invoice_order_lines($invoice, $lines, $order_id)
{
    if (((int) ($invoice['order_id'] ?? 0) > 0) || !erp_invoice_orders_from(array('order_id' => 0), $lines)) {
        return $lines;
    }

    return array_values(array_filter($lines, function ($line) use ($order_id) {
        return (int) ($line['order_id'] ?? 0) === (int) $order_id;
    }));
}

/**
 * erp_invoice_line_order() as a SQL expression.
 *
 * @param string $line    The name erp_invoice_items has in the statement
 * @param string $header  The name erp_invoices has in the statement
 * @return string
 */
function erp_invoice_line_order_sql($line, $header)
{
    return erp_invoice_line_orders_ready()
        ? 'COALESCE(NULLIF(' . $line . '.order_id, 0), ' . $header . '.order_id)'
        : $header . '.order_id';
}

/**
 * Whether an invoice stands for an order, as a SQL condition.
 *
 * @param string $alias  The name erp_invoices has in the statement
 * @param string $order  The order, a number or a column with its table's name
 * @return string
 */
function erp_invoice_names_order_sql($alias, $order)
{
    if (!erp_invoice_line_orders_ready()) {
        return '(' . $alias . '.order_id = ' . $order . ')';
    }

    return '(' . $alias . '.order_id = ' . $order . ' OR (' . $alias . '.order_id = 0 AND EXISTS (SELECT 1 FROM erp_invoice_items named_line
        WHERE named_line.invoice_id = ' . $alias . '.id AND named_line.order_id = ' . $order . ')))';
}

/**
 * What a line comes to, as a SQL expression: without its discount, with its
 * tax, less what the buyer withholds.
 *
 * @param string $line  The name erp_invoice_items has in the statement
 * @return string
 */
function erp_invoice_line_payable_sql($line)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/withholding.php');

    return '(' . $line . '.line_total - ' . $line . '.discount_amount + ' . $line . '.tax_total'
        . (erp_invoice_lines_have_withholding() ? ' - ' . $line . '.withholding_amount' : '') . ')';
}

/**
 * Whether an invoice stands for one of several orders, this one among them.
 *
 * @param array $invoice  erp_invoices row (id, order_id)
 * @param int   $order_id
 * @return bool  False for the order's own invoice, a typed one and another order's
 */
function erp_invoice_shares_order($invoice, $order_id)
{
    return ((int) ($invoice['order_id'] ?? 0) === 0) && ((int) $order_id > 0)
        && in_array((int) $order_id, erp_invoice_orders($invoice), true);
}

/**
 * What one order sold on an invoice it shares.
 *
 * @param int $invoice_id
 * @param int $order_id
 * @return int  Hundredths of the invoice's currency
 */
function erp_invoice_order_sold($invoice_id, $order_id)
{
    return (int) db_value("SELECT COALESCE(SUM(" . erp_invoice_line_payable_sql('l') . "), 0)
        FROM erp_invoice_items l
        WHERE l.invoice_id = '" . (int) $invoice_id . "' AND l.order_id = '" . (int) $order_id . "'");
}

/**
 * How much of one order has been given back on an invoice it shares.
 *
 * @param int $invoice_id
 * @param int $order_id
 * @return int  Hundredths of the invoice's currency
 */
function erp_invoice_order_returned($invoice_id, $order_id)
{
    return (int) db_value("SELECT COALESCE(SUM(" . erp_invoice_line_payable_sql('l') . "), 0)
        FROM erp_invoice_items l
        INNER JOIN erp_invoices d ON d.id = l.invoice_id
        WHERE d.parent_invoice_id = '" . (int) $invoice_id . "'
          AND d.doc_type = 'return'
          AND d.status <> 'cancelled'
          AND l.order_id = '" . (int) $order_id . "'");
}
