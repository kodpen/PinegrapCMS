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
 * erp_invoice_orders() of several invoices, their lines in one read.
 *
 * @param array $invoices  erp_invoices rows (id, order_id)
 * @return array  Invoice id => its orders, every invoice given among them
 */
function erp_invoices_orders($invoices)
{
    $orders = array();
    $lines = array();

    foreach ($invoices as $invoice) {
        $orders[(int) $invoice['id']] = erp_invoice_orders_from($invoice, array());

        if ((int) $invoice['order_id'] <= 0) {
            $lines[] = (int) $invoice['id'];
        }
    }

    if (!$lines || !erp_invoice_line_orders_ready()) {
        return $orders;
    }

    foreach ((array) db_items("SELECT invoice_id, order_id FROM erp_invoice_items
        WHERE invoice_id IN (" . implode(',', $lines) . ") AND order_id > 0
        GROUP BY invoice_id, order_id
        ORDER BY invoice_id ASC, MIN(line_no) ASC, order_id ASC") as $line) {
        $orders[(int) $line['invoice_id']][] = (int) $line['order_id'];
    }

    return $orders;
}

/**
 * The numbers of the orders an invoice stands for, from lines already read.
 *
 * @param array $invoice  erp_invoices row (order_id)
 * @param array $lines    Its erp_invoice_items rows, by line_no
 * @return string[]  In the order of the lines; an order that is gone or has no number is left out
 */
function erp_invoice_order_numbers($invoice, $lines)
{
    $orders = erp_invoice_orders_from($invoice, $lines);

    if (!$orders) {
        return array();
    }

    $numbers = array_column((array) db_items("SELECT id, order_number FROM orders WHERE id IN (" . implode(',', $orders) . ")"), 'order_number', 'id');
    $named = array();

    foreach ($orders as $order_id) {
        if ((string) ($numbers[$order_id] ?? '') !== '') {
            $named[] = (string) $numbers[$order_id];
        }
    }

    return $named;
}

/**
 * The condition that an invoice, a return or a draft stands for one of these
 * orders, by its header or by a line. The lines are read here, so that the
 * condition names invoice ids and the server can use its keys.
 *
 * @param int|int[] $order_ids
 * @param string    $alias  The name erp_invoices has in the statement
 * @return string
 */
function erp_invoice_of_orders_sql($order_ids, $alias = 'i')
{
    $order_ids = array_filter(array_map('intval', (array) $order_ids), function ($order_id) {
        return $order_id > 0;
    });

    if (!$order_ids) {
        return '(1 = 0)';
    }

    $orders = implode(',', array_unique($order_ids));
    $shared = erp_invoice_line_orders_ready()
        ? array_filter(array_map('intval', (array) db_values("SELECT DISTINCT invoice_id FROM erp_invoice_items WHERE order_id IN (" . $orders . ")"))) : array();

    return '(' . $alias . '.order_id IN (' . $orders . ')' . ($shared ? ' OR ' . $alias . '.id IN (' . implode(',', $shared) . ')' : '') . ')';
}

/**
 * The rows of another table that name an order, each with the invoices that
 * stand for it: a derived table of id and invoice_id. The orders of the
 * headers and of the lines are read apart, so that each has the key of its
 * order_id; a condition with OR would have none.
 *
 * @param string $table  A table with id and order_id
 * @param string $where  The condition of its rows, the table named r
 * @return string
 */
function erp_invoices_of_rows_sql($table, $where)
{
    $rows = " AND r.order_id > 0 AND " . $where;

    return "(SELECT r.id, order_header.id AS invoice_id FROM " . $table . " r INNER JOIN erp_invoices order_header ON order_header.order_id = r.order_id" . $rows
        . (erp_invoice_line_orders_ready()
            ? " UNION SELECT r.id, order_line.invoice_id FROM " . $table . " r INNER JOIN erp_invoice_items order_line ON order_line.order_id = r.order_id" . $rows : '') . ")";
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
