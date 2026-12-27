<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - which orders are still to be invoiced.
 *
 * A shop that sold for years before it switched the accounting on has orders
 * nobody will invoice here. Two things keep an order out: it was placed before
 * the day the books start (the config_text row erp_books_start_date), or somebody marked it
 * "Invoiced outside Pinegrap" (orders.erp_invoiced_outside). The Invoice an
 * Order screen, the invoice an order gets on its own, the reports, the
 * delivery notes and the API ask here, so they give one answer. An order kept
 * out can still be invoiced from its own screen.
 *
 * The mark's column comes with an upgrade step; before it has run, no order is
 * marked and the mark is not offered. No row, or an empty one, is no day.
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
 * Whether the order mark's column is there.
 *
 * @return bool
 */
function erp_invoiced_outside_ready()
{
    return pg_schema_has('orders', 'erp_invoiced_outside');
}

/**
 * The day the books start, or '' when none is set. Read once a request;
 * the settings hand over the day they have just saved.
 *
 * @param string|null $set  Internal: the day just saved
 * @return string  Y-m-d or ''
 */
function erp_books_start_date($set = null)
{
    static $date = null;

    if ($set !== null) {
        $date = (string) $set;
    }

    if ($date === null) {
        $date = erp_books_start_read(pg_config_text('erp_books_start_date'))['date'];
    }

    return $date;
}

/**
 * The first moment of a day in the site's own time zone, which is PHP's
 * (init.php). An order placed at or after it belongs to the books. Pure but
 * for the time zone.
 *
 * @param string $date  Y-m-d, '' for none
 * @return int  Unix time, 0 for none
 */
function erp_books_start_time($date)
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date) || ((string) $date <= '0000-00-00')) {
        return 0;
    }

    return (int) strtotime($date . ' 00:00:00');
}

/**
 * The day typed in the settings, read and checked. Pure.
 *
 * @param mixed $posted  Y-m-d, or '' for no day
 * @return array ['date' => Y-m-d or '', 'error' => string]
 */
function erp_books_start_read($posted)
{
    $posted = is_string($posted) ? trim($posted) : '';

    if ($posted === '') {
        return array('date' => '', 'error' => '');
    }

    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $posted, $parts) || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
        || ((int) $parts[1] < 1970) || ((int) $parts[1] > 2100)) {
        return array('date' => '', 'error' => lang('Enter the day the books start as a date, or leave it empty.'));
    }

    return array('date' => $posted, 'error' => '');
}

/**
 * Keeps the day, '' for none. The rest of the request reads the new one, and
 * the change is written to the site log and, as every line of an ERP file, to
 * the ERP audit trail. The day it already is writes nothing.
 *
 * @param string $date  erp_books_start_read()'s date
 * @return bool  false when it could not be written
 */
function erp_books_start_save($date)
{
    $date = (string) $date;
    $before = erp_books_start_date();

    if ($date === $before) {
        return true;
    }

    if (!pg_config_text_save('erp_books_start_date', $date)) {
        return false;
    }

    erp_books_start_date($date);

    log_activity(($date !== '')
        ? pg_log_lang(array('string' => 'ERP books start on {var:1} (was {var:2}).', 'vars' => array($date, ($before !== '') ? $before : '-')))
        : pg_log_lang(array('string' => 'ERP books start day removed (was {var:1}).', 'vars' => array($before))));

    return true;
}

/**
 * Why an order without an invoice is not waiting for one, '' when it is.
 * Pure.
 *
 * @param array $order       orders row: order_date, erp_invoiced_outside (absent: not marked),
 *                           follows_kind (absent: a sale)
 * @param int   $start_time  erp_books_start_time(), 0 for none
 * @return string  '' | 'invoiced_outside' | 'sent_again' | 'before_books'
 */
function erp_order_kept_out($order, $start_time)
{
    if ((int) ($order['erp_invoiced_outside'] ?? 0) === 1) {
        return 'invoiced_outside';
    }

    // Goods sent again at no price are no sale: their delivery note is the
    // paper that goes with them.
    if (strpos((string) ($order['follows_kind'] ?? ''), 'resend_') === 0) {
        return 'sent_again';
    }

    if (((int) $start_time > 0) && isset($order['order_date']) && ((int) $order['order_date'] < (int) $start_time)) {
        return 'before_books';
    }

    return '';
}

/**
 * Whether an order is still to be invoiced: a finished sale with no invoice
 * here that nothing keeps out. Pure.
 *
 * @param array $order       orders row: status, erp_invoice_id, order_date, erp_invoiced_outside
 * @param int   $start_time  erp_books_start_time(), 0 for none
 * @return bool
 */
function erp_order_to_invoice($order, $start_time)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');

    return in_array((string) ($order['status'] ?? ''), erp_order_billable_statuses(), true)
        && ((int) ($order['erp_invoice_id'] ?? 0) === 0)
        && (erp_order_kept_out($order, $start_time) === '');
}

/**
 * What the SQL conditions below are written from.
 *
 * @return array ['start' => erp_books_start_time(), 'outside' => erp_invoiced_outside_ready(),
 *                'resent' => whether an order names the kind it follows another by]
 */
function erp_order_kept_out_facts()
{
    return array('start' => erp_books_start_time(erp_books_start_date()), 'outside' => erp_invoiced_outside_ready(),
        'resent' => pg_schema_has('orders', 'follows_kind'));
}

/**
 * "Marked as invoiced outside Pinegrap" as a condition. Pure when $facts is
 * given, as the two below.
 *
 * @param string     $table  The orders table's name or alias in the query
 * @param array|null $facts  erp_order_kept_out_facts()
 * @return string
 */
function erp_order_outside_sql($table = 'orders', $facts = null)
{
    $facts = $facts ?? erp_order_kept_out_facts();

    return !empty($facts['outside']) ? '(' . $table . '.erp_invoiced_outside = 1)' : '(1 = 0)';
}

/**
 * "Goods of another order sent again at no price" as a condition.
 *
 * @param string     $table
 * @param array|null $facts  erp_order_kept_out_facts()
 * @return string
 */
function erp_order_sent_again_sql($table = 'orders', $facts = null)
{
    $facts = $facts ?? erp_order_kept_out_facts();

    return !empty($facts['resent']) ? "(SUBSTR(" . $table . ".follows_kind, 1, 7) = 'resend_')" : '(1 = 0)';
}

/**
 * "Placed before the day the books start" as a condition.
 *
 * @param string     $table
 * @param array|null $facts  erp_order_kept_out_facts()
 * @return string
 */
function erp_order_before_books_sql($table = 'orders', $facts = null)
{
    $facts = $facts ?? erp_order_kept_out_facts();

    return ((int) $facts['start'] > 0) ? '(' . $table . '.order_date < ' . (int) $facts['start'] . ')' : '(1 = 0)';
}

/**
 * The SQL twin of erp_order_to_invoice(), and of the two groups it leaves
 * out: the finished sales with no invoice here that are still to be invoiced
 * ('waiting'), that were placed before the books start ('before') or that
 * were invoiced outside Pinegrap ('outside'). An order is in one of them,
 * goods sent again in none unless they were marked: nobody waits for their
 * invoice.
 *
 * @param string     $group  'waiting' | 'before' | 'outside'
 * @param string     $table
 * @param array|null $facts  erp_order_kept_out_facts()
 * @return string
 */
function erp_order_to_invoice_sql($group = 'waiting', $table = 'orders', $facts = null)
{
    $facts = $facts ?? erp_order_kept_out_facts();
    $outside = erp_order_outside_sql($table, $facts);
    $before = erp_order_before_books_sql($table, $facts);
    $open = erp_order_billable_sql($table . '.status') . ' AND COALESCE(' . $table . '.erp_invoice_id, 0) = 0';

    if ($group === 'outside') {
        return '(' . $open . ' AND ' . $outside . ')';
    }

    return '(' . $open . ' AND NOT ' . $outside . ' AND NOT ' . erp_order_sent_again_sql($table, $facts) . ' AND ' . (($group === 'before') ? '' : 'NOT ') . $before . ')';
}

/**
 * The condition of an order that can be billed at all, over orders with
 * contacts joined on orders.contact_id: it belongs to a contact that still
 * exists or already has an account, or to an account named on the order, the
 * way a counter sale does. erp_invoice_from_order() refuses any other.
 *
 * @return string
 */
function erp_order_has_buyer_sql()
{
    return "(contacts.id IS NOT NULL
        OR COALESCE(orders.erp_account_id, 0) > 0
        OR EXISTS (SELECT 1 FROM erp_accounts linked WHERE linked.contact_id = orders.contact_id AND orders.contact_id > 0))";
}

/**
 * How many orders each group of erp_order_to_invoice_sql() holds. The marked
 * ones are counted with or without a buyer: somebody marked them.
 *
 * @return array ['waiting' => int, 'before' => int, 'outside' => int]
 */
function erp_order_to_invoice_counts()
{
    $facts = erp_order_kept_out_facts();
    $sums = array();

    foreach (array('waiting', 'before', 'outside') as $group) {
        $sums[] = 'COALESCE(SUM(CASE WHEN ' . erp_order_to_invoice_sql($group, 'orders', $facts)
            . (($group === 'outside') ? '' : ' AND ' . erp_order_has_buyer_sql()) . ' THEN 1 ELSE 0 END), 0) AS ' . $group . '_orders';
    }

    $row = db_item('SELECT ' . implode(', ', $sums) . '
        FROM orders
        LEFT JOIN contacts ON contacts.id = orders.contact_id
        WHERE ' . erp_order_billable_sql('orders.status') . ' AND COALESCE(orders.erp_invoice_id, 0) = 0');

    return array(
        'waiting' => (int) ($row['waiting_orders'] ?? 0),
        'before' => (int) ($row['before_orders'] ?? 0),
        'outside' => (int) ($row['outside_orders'] ?? 0),
    );
}

/**
 * The orders of a period a report leaves out of "no invoice yet": how many
 * there are of a group and what one of their amounts comes to in the home
 * currency.
 *
 * @param string $group   'before' | 'outside'
 * @param string $from    Y-m-d
 * @param string $to      Y-m-d
 * @param string $amount  SQL over orders, in the order's own currency
 * @return array ['count' => int, 'amount' => int]
 */
function erp_orders_kept_out_period($group, $from, $to, $amount = '0')
{
    $facts = erp_order_kept_out_facts();

    // Nothing to read while the group cannot hold an order.
    if (($group === 'outside') ? !$facts['outside'] : ($facts['start'] <= 0)) {
        return array('count' => 0, 'amount' => 0);
    }

    $row = db_item("SELECT COUNT(*) AS count, COALESCE(SUM(" . pg_order_base_sql($amount) . "), 0) AS amount
        FROM orders
        WHERE " . erp_order_to_invoice_sql($group, 'orders', $facts) . "
          AND orders.order_date BETWEEN '" . (int) strtotime($from . ' 00:00:00') . "' AND '" . (int) strtotime($to . ' 23:59:59') . "'");

    return array('count' => (int) ($row['count'] ?? 0), 'amount' => (int) ($row['amount'] ?? 0));
}

/**
 * Whether an order carries the mark now, read from the database.
 *
 * @param int $order_id
 * @return bool
 */
function erp_order_is_outside($order_id)
{
    return erp_invoiced_outside_ready()
        && ((int) db_value("SELECT erp_invoiced_outside FROM orders WHERE id = '" . (int) $order_id . "' LIMIT 1") === 1);
}

/**
 * Marks orders "Invoiced outside Pinegrap", or takes the mark back. Only a
 * finished sale with no invoice here can be marked. Who did it and when goes
 * to the site log and, with it, to the ERP audit trail: the orders are named
 * by number, fifty to a line.
 *
 * @param array $order_ids
 * @param bool  $outside  true to mark, false to take the mark back
 * @return array ['success' => bool, 'changed' => int[] order ids, 'error' => string]
 */
function erp_orders_mark_outside(array $order_ids, $outside)
{
    $changed = array();

    if (!erp_invoiced_outside_ready()) {
        return array('success' => false, 'changed' => $changed, 'error' => lang('This mark comes with the software update; run the update to use it.'));
    }

    $order_ids = array_values(array_unique(array_filter(array_map('intval', $order_ids), function ($id) {
        return $id > 0;
    })));

    foreach (array_chunk($order_ids, 50) as $chunk) {
        $may = "id IN (" . implode(',', $chunk) . ") AND erp_invoiced_outside = '" . ($outside ? 0 : 1) . "'"
            . ($outside ? ' AND ' . erp_order_billable_sql('status') . ' AND COALESCE(erp_invoice_id, 0) = 0' : '');

        $orders = (array) db_items("SELECT id, order_number FROM orders WHERE " . $may . " ORDER BY id");

        if (empty($orders)) {
            continue;
        }

        if (erp_query("UPDATE orders SET erp_invoiced_outside = '" . ($outside ? 1 : 0) . "' WHERE " . $may) === false) {
            return array('success' => false, 'changed' => $changed, 'error' => erp_db_error());
        }

        $changed = array_merge($changed, array_map('intval', array_column($orders, 'id')));
        $numbers = '#' . implode(', #', array_column($orders, 'order_number'));

        log_activity($outside
            ? pg_log_lang(array('string' => 'Marked as invoiced outside Pinegrap: {var:1}', 'vars' => array($numbers)))
            : pg_log_lang(array('string' => 'No longer marked as invoiced outside Pinegrap: {var:1}', 'vars' => array($numbers))));
    }

    return array('success' => true, 'changed' => $changed, 'error' => '');
}
