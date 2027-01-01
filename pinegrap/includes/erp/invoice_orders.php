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
 * Loaded by the shop's own files too, so it stands on its own: nothing here
 * needs the rest of the ERP.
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

    return array_map('intval', array_column((array) db_items("SELECT order_id FROM erp_invoice_items
        WHERE invoice_id = '" . (int) $invoice['id'] . "' AND order_id > 0
        GROUP BY order_id
        ORDER BY MIN(line_no) ASC, order_id ASC"), 'order_id'));
}

/**
 * erp_invoice_orders() of a list, with one statement for all of it.
 *
 * @param array[] $invoices  erp_invoices rows (id, order_id)
 * @return array  Invoice id => int[]; an empty list for a typed invoice and
 *                for a row that is no invoice (an id below zero)
 */
function erp_invoices_orders($invoices)
{
    $orders = array();
    $ask = array();

    foreach ($invoices as $invoice) {
        $id = (int) $invoice['id'];
        $orders[$id] = erp_invoice_orders_from($invoice, array());

        if (!$orders[$id] && ($id > 0)) {
            $ask[$id] = $id;
        }
    }

    if ($ask && erp_invoice_line_orders_ready()) {
        foreach ((array) db_items("SELECT invoice_id, order_id FROM erp_invoice_items
            WHERE invoice_id IN (" . implode(', ', $ask) . ") AND order_id > 0
            GROUP BY invoice_id, order_id
            ORDER BY invoice_id ASC, MIN(line_no) ASC, order_id ASC") as $row) {
            $orders[(int) $row['invoice_id']][] = (int) $row['order_id'];
        }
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
 * The order an invoice of one order is for; 0 for a typed invoice and for one
 * of several orders. For what only an order with an invoice of its own has:
 * an exchange, a counter sale, goods on the road, money kept for the order.
 *
 * @param array $invoice  erp_invoices row (order_id)
 * @return int
 */
function erp_invoice_one_order($invoice)
{
    return (int) ($invoice['order_id'] ?? 0);
}

/**
 * erp_invoice_one_order() as a SQL column.
 *
 * @param string $alias  The name erp_invoices has in the statement
 * @return string
 */
function erp_invoice_one_order_sql($alias = 'i')
{
    return $alias . '.order_id';
}

/**
 * Whether one of an invoice's orders meets a condition, as a SQL condition.
 *
 * @param string $alias  The name erp_invoices has in the statement
 * @param string $where  A condition over its_order, the orders row
 * @return string
 */
function erp_invoice_has_order_sql($alias, $where)
{
    $own = 'EXISTS (SELECT 1 FROM orders its_order WHERE its_order.id = ' . $alias . '.order_id AND ' . $where . ')';

    if (!erp_invoice_line_orders_ready()) {
        return '(' . $alias . '.order_id > 0 AND ' . $own . ')';
    }

    return '((' . $alias . '.order_id > 0 AND ' . $own . ') OR (' . $alias . '.order_id = 0 AND EXISTS (SELECT 1 FROM erp_invoice_items its_line
        INNER JOIN orders its_order ON its_order.id = its_line.order_id
        WHERE its_line.invoice_id = ' . $alias . '.id AND ' . $where . ')))';
}

/**
 * Whether an invoice stands for several orders.
 *
 * @param array $invoice  erp_invoices row (id, order_id)
 * @return bool
 */
function erp_invoice_is_shared($invoice)
{
    return ((int) $invoice['order_id'] <= 0) && !erp_invoice_is_typed($invoice);
}

/**
 * The sales invoice an order stands on, cancelled ones left out: its own, or
 * the one it shares with other orders. One of its own that was returned in
 * full and that the order names no more is left out too: the order was
 * cancelled and restored (erp_order_returned_invoice_free()).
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
          AND NOT (id <> COALESCE((SELECT o.erp_invoice_id FROM orders o WHERE o.id = '" . $order_id . "'), id)
            AND grand_total <= (SELECT COALESCE(SUM(back.grand_total), -1) FROM erp_invoices back
                WHERE back.parent_invoice_id = erp_invoices.id AND back.doc_type = 'return' AND back.status <> 'cancelled'))
        LIMIT 1");

    if (($invoice_id > 0) || !erp_invoice_line_orders_ready()) {
        return $invoice_id;
    }

    return (int) db_value("SELECT id FROM erp_invoices
        WHERE id IN (SELECT invoice_id FROM erp_invoice_items WHERE order_id = '" . $order_id . "') AND order_id <> '" . $order_id . "' AND " . $live . "
        LIMIT 1");
}

/**
 * Every document that names an order, by its header or by a line: cancelled
 * ones and returns too.
 *
 * @param int $order_id
 * @return int[]  Invoice ids, the oldest first
 */
function erp_invoices_of_order($order_id)
{
    $order_id = (int) $order_id;

    if ($order_id <= 0) {
        return array();
    }

    $ids = (array) db_values("SELECT id FROM erp_invoices WHERE order_id = '" . $order_id . "'");

    // Two statements: joined into one, neither index of the order is used.
    if (erp_invoice_line_orders_ready()) {
        $ids = array_merge($ids, (array) db_values("SELECT DISTINCT invoice_id FROM erp_invoice_items WHERE order_id = '" . $order_id . "'"));
    }

    $ids = array_values(array_unique(array_map('intval', $ids)));
    sort($ids);

    return $ids;
}

/**
 * Every document that names an order (erp_invoices_of_order()), for IN (...).
 *
 * @param int $order_id
 * @return string  '0' when none does
 */
function erp_order_documents_in($order_id)
{
    return implode(',', erp_invoices_of_order($order_id) ?: array(0));
}

/**
 * Whether a document names an order, as a SQL condition. No index answers it:
 * only for a statement that has found the invoice another way.
 *
 * @param string $alias     The name erp_invoices has in the statement
 * @param string $order_sql The order: a number or a column
 * @return string
 */
function erp_invoice_of_order_sql($alias, $order_sql)
{
    $lines = erp_invoice_line_orders_ready() ? ' OR (' . $alias . '.order_id = 0 AND EXISTS (SELECT 1 FROM erp_invoice_items order_line
        WHERE order_line.invoice_id = ' . $alias . '.id AND order_line.order_id = ' . $order_sql . '))' : '';

    return '(' . $order_sql . ' > 0 AND (' . $alias . '.order_id = ' . $order_sql . $lines . '))';
}

/**
 * Whether an invoice stands for orders its header does not name, as a SQL
 * condition: an invoice of several orders.
 *
 * @param string $alias  The name erp_invoices has in the statement
 * @return string
 */
function erp_invoice_shared_sql($alias = 'i')
{
    if (!erp_invoice_line_orders_ready()) {
        return '(0 = 1)';
    }

    return '(' . $alias . '.order_id = 0 AND EXISTS (SELECT 1 FROM erp_invoice_items shared_line
        WHERE shared_line.invoice_id = ' . $alias . '.id AND shared_line.order_id > 0))';
}

/**
 * The newest sales invoice that names an order, cancelled ones too, as SQL:
 * its own or one of several orders. Pure.
 *
 * @param string $order_sql The order: a number or a column
 * @return string  A scalar expression, 0 for an order never invoiced
 */
function erp_order_last_invoice_sql($order_sql)
{
    $sales = "(last_bill.direction = 'sales') AND (last_bill.doc_type = 'invoice')";
    $own = "COALESCE((SELECT MAX(last_bill.id) FROM erp_invoices last_bill WHERE (last_bill.order_id = " . $order_sql . ") AND " . $sales . "), 0)";

    return erp_invoice_line_orders_ready() ? "GREATEST(" . $own . ", COALESCE((SELECT MAX(last_bill.id) FROM erp_invoice_items last_line
        INNER JOIN erp_invoices last_bill ON last_bill.id = last_line.invoice_id
        WHERE (last_line.order_id = " . $order_sql . ") AND " . $sales . "), 0))" : $own;
}

/**
 * Whether the invoice an orders row points at stands for other orders too, as
 * a SQL condition.
 *
 * @param string $table  The name orders has in the statement
 * @return string
 */
function erp_order_shares_invoice_sql($table = 'orders')
{
    if (!erp_invoice_line_orders_ready()) {
        return '(0 = 1)';
    }

    return '(' . $table . '.erp_invoice_id > 0 AND EXISTS (SELECT 1 FROM erp_invoices shared_bill
        WHERE shared_bill.id = ' . $table . '.erp_invoice_id AND ' . erp_invoice_shared_sql('shared_bill') . '))';
}

/**
 * The invoice an order shares with other orders, a cancelled one left out.
 *
 * @param int $order_id
 * @return array|null  id, full_number, status, orders (int[], this one among them);
 *                     null for an order with no invoice or one of its own
 */
function erp_order_shared_invoice($order_id)
{
    if (((int) $order_id <= 0) || !erp_invoice_line_orders_ready()) {
        return null;
    }

    $invoice_id = erp_invoice_of_order($order_id);
    $invoice = ($invoice_id > 0) ? db_item("SELECT id, order_id, full_number, status FROM erp_invoices WHERE id = '" . $invoice_id . "'") : null;

    if (!is_array($invoice) || ((int) $invoice['order_id'] > 0)) {
        return null;
    }

    return array('id' => $invoice_id, 'full_number' => (string) $invoice['full_number'], 'status' => (string) $invoice['status'], 'orders' => erp_invoice_orders($invoice));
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
    return '(' . $line . '.line_total - ' . $line . '.discount_amount + ' . $line . '.tax_total'
        . (pg_schema_has('erp_invoice_items', 'withholding_amount') ? ' - ' . $line . '.withholding_amount' : '') . ')';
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

/**
 * The orders of an invoice whose lines all went back: the returns that stand
 * give back what the order sold on it. An order of 0.00 gives no money back
 * and is never among them.
 *
 * @param int $invoice_id
 * @return int[]
 */
function erp_invoice_orders_given_back($invoice_id)
{
    $sum = "SELECT l.order_id, COALESCE(SUM(" . erp_invoice_line_payable_sql('l') . "), 0) AS amount FROM erp_invoice_items l";
    $sold = array_column((array) db_items($sum . "
        WHERE l.invoice_id = '" . (int) $invoice_id . "' AND l.order_id > 0
        GROUP BY l.order_id"), 'amount', 'order_id');
    $returned = array_column((array) db_items($sum . "
        INNER JOIN erp_invoices d ON d.id = l.invoice_id
        WHERE d.parent_invoice_id = '" . (int) $invoice_id . "' AND d.doc_type = 'return' AND d.status <> 'cancelled' AND l.order_id > 0
        GROUP BY l.order_id"), 'amount', 'order_id');

    return array_map('intval', array_keys(array_filter($returned, function ($amount, $order_id) use ($sold) {
        return ((int) $amount > 0) && ((int) $amount >= (int) ($sold[$order_id] ?? 0));
    }, ARRAY_FILTER_USE_BOTH)));
}

/**
 * The orders each of these invoices stands for, with what a screen or a paper
 * says of them. Two statements for a whole list.
 *
 * @param array $invoices  Rows with id and order_id
 * @return array  invoice id => list of [id, number, day, po_number, exists] in the
 *                order of the lines; an order that is gone has '' and exists false
 */
function erp_invoice_orders_read($invoices)
{
    $of = erp_invoices_orders($invoices);
    $ids = array();

    foreach ($of as $orders) {
        foreach ($orders as $order_id) {
            $ids[$order_id] = $order_id;
        }
    }

    $rows = array();

    if ($ids) {
        foreach ((array) db_items("SELECT id, order_number, order_date, po_number FROM orders WHERE id IN (" . implode(', ', $ids) . ")") as $row) {
            $rows[(int) $row['id']] = $row;
        }
    }

    foreach ($of as $invoice_id => $orders) {
        foreach ($orders as $at => $order_id) {
            $row = $rows[$order_id] ?? array();
            $of[$invoice_id][$at] = array(
                'id' => $order_id,
                'number' => (string) ($row['order_number'] ?? ''),
                'day' => ((int) ($row['order_date'] ?? 0) > 0) ? date('Y-m-d', (int) $row['order_date']) : '',
                'po_number' => trim((string) ($row['po_number'] ?? '')),
                'exists' => (bool) $row,
            );
        }
    }

    return $of;
}

/**
 * The orders of one invoice as erp_invoice_orders_read() gives them.
 *
 * @param array $invoice  erp_invoices row (id, order_id)
 * @return array
 */
function erp_invoice_orders_named($invoice)
{
    return erp_invoice_orders_read(array($invoice))[(int) $invoice['id']];
}

/**
 * The numbers of an invoice's orders in one line. Pure.
 *
 * @param array $orders  From erp_invoice_orders_read()
 * @return string  '' for none; an order without a number, or gone, by its id
 */
function erp_invoice_orders_text($orders)
{
    $numbers = array();

    foreach ($orders as $order) {
        $numbers[] = ((string) $order['number'] !== '') ? (string) $order['number'] : ('#' . (int) $order['id']);
    }

    return implode(', ', $numbers);
}

/**
 * An invoice's orders as links to their screens.
 *
 * @param array $orders  From erp_invoice_orders_read()
 * @return string  HTML, '' for none
 */
function erp_invoice_orders_links($orders)
{
    return implode(', ', array_map(function ($order) {
        return erp_order_link_html($order['id'], $order['number'], $order['exists']);
    }, $orders));
}

/**
 * A list's invoices with order_number, the numbers of the orders each stands
 * for; '' where none has a number or is still there.
 *
 * @param array $invoices  Rows with id and order_id; the keys are kept
 * @return array
 */
function erp_invoices_order_numbers($invoices)
{
    $orders = erp_invoice_orders_read($invoices);

    foreach ($invoices as $key => $invoice) {
        $invoices[$key]['order_number'] = implode(', ', array_filter(array_column($orders[(int) $invoice['id']], 'number'), 'strlen'));
    }

    return $invoices;
}

/**
 * The heading over one order's lines on an invoice of several orders: its
 * number and its day.
 *
 * @param array $order  One of erp_invoice_orders_read()
 * @return string  Plain text in the language in use
 */
function erp_invoice_order_heading($order)
{
    $number = erp_invoice_orders_text(array($order));

    if ((string) $order['day'] === '') {
        return lang(array('string' => 'Order {var:1}', 'vars' => $number));
    }

    return lang(array('string' => 'Order {var:1}, {var:2}', 'vars' => array($number, erp_document_date($order['day']))));
}

/**
 * The printed lines of an invoice of several orders, each run of one order's
 * lines with that order's heading (order_heading) on its first. The lines paid
 * on the customer's behalf stand together at the end and start their own runs.
 *
 * @param array $lines   Printed lines with order_id, in the order they are printed
 * @param array $orders  From erp_invoice_orders_read()
 * @return array  The lines, order_heading '' on the others
 */
function erp_invoice_lines_headed($lines, $orders)
{
    $headings = array();
    $last = null;

    foreach ($orders as $order) {
        $headings[(int) $order['id']] = erp_invoice_order_heading($order);
    }

    foreach ($lines as $index => $line) {
        $run = (int) $line['order_id'] . (empty($line['is_on_behalf']) ? '' : ' on behalf');
        $lines[$index]['order_heading'] = ($run !== $last) ? ($headings[(int) $line['order_id']] ?? '') : '';
        $last = $run;
    }

    return $lines;
}

/**
 * Whether an invoice stands for one of the orders a statement finds, as a SQL
 * condition: by its header, or by a line.
 *
 * @param string $alias       The name erp_invoices has in the statement
 * @param string $orders_sql  What goes between the brackets of IN (): ids, or a SELECT of ids
 * @return string  $orders_sql stands in it erp_invoice_orders_in_times() times
 */
function erp_invoice_orders_in_sql($alias, $orders_sql)
{
    if (!erp_invoice_line_orders_ready()) {
        return '(' . $alias . '.order_id IN (' . $orders_sql . '))';
    }

    return '(' . $alias . '.order_id IN (' . $orders_sql . ') OR ' . $alias . '.id IN (SELECT found_line.invoice_id
        FROM erp_invoice_items found_line WHERE found_line.order_id IN (' . $orders_sql . ')))';
}

/**
 * How often erp_invoice_orders_in_sql() repeats its statement, for the values
 * of its placeholders.
 *
 * @return int
 */
function erp_invoice_orders_in_times()
{
    return erp_invoice_line_orders_ready() ? 2 : 1;
}

/**
 * The last sales invoice written for an order, a cancelled one too.
 *
 * @param int $order_id
 * @return int  Invoice id, or 0
 */
function erp_invoice_last_of_order($order_id)
{
    return (int) db_value("SELECT MAX(i.id) FROM erp_invoices i
        WHERE " . erp_invoice_of_orders_sql((int) $order_id) . " AND i.direction = 'sales' AND i.doc_type = 'invoice'");
}

/**
 * What each order's lines come to on an invoice of several orders, taxes
 * included, in the invoice's currency. Its shipping and charges are lines of
 * the order too, so the parts add up to the grand total. Pure.
 *
 * @param array $invoice  erp_invoices row (order_id)
 * @param array $lines    Its erp_invoice_items rows
 * @return array  order id => minor units, 0 the key of lines of no order
 */
function erp_invoice_order_parts($invoice, $lines)
{
    $parts = array();

    foreach ($lines as $line) {
        $order_id = erp_invoice_line_order($invoice, $line);
        $parts[$order_id] = ($parts[$order_id] ?? 0) + (int) $line['line_total'] - (int) $line['discount_amount']
            + (int) $line['tax_total'] - (int) ($line['withholding_amount'] ?? 0);
    }

    return $parts;
}

/**
 * One order's part of an invoice it shares with other orders, and what the
 * returns that stand gave back of that part.
 *
 * @param array $invoice   erp_invoices row (id, order_id)
 * @param int   $order_id
 * @return array|null  total, returned in minor units of the invoice's currency;
 *                     null where the invoice is the order's alone
 */
function erp_invoice_order_share($invoice, $order_id)
{
    if (count(erp_invoice_orders($invoice)) < 2) {
        return null;
    }

    $part = "SELECT COALESCE(SUM(line.line_total - line.discount_amount + line.tax_total - line.withholding_amount), 0)
        FROM erp_invoice_items line";

    return array(
        'total' => (int) db_value($part . " WHERE line.invoice_id = '" . (int) $invoice['id'] . "' AND line.order_id = '" . (int) $order_id . "'"),
        'returned' => (int) db_value($part . "
            INNER JOIN erp_invoices back ON back.id = line.invoice_id
            WHERE back.parent_invoice_id = '" . (int) $invoice['id'] . "' AND back.doc_type = 'return' AND back.status <> 'cancelled'
              AND line.order_id = '" . (int) $order_id . "'"),
    );
}
