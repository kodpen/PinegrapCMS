<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The accounting sync's records that change after they were sent (table
 * accounting_sync): an ERP receipt whose money was put on an invoice, taken
 * off it or moved to another one; and, without the ERP module, an order whose
 * payment was taken back, that was cancelled with its payment given back, or
 * a refund of which came back from the payment service.
 *
 * A record taken back leaves "voided:<its id>" in its row's sync_token, so
 * the next one is made under a key that names it: the services answer a
 * repeated key with the first record, voided or not.
 *
 * Loaded by includes/fn/accounting_sync.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// How long a cancelled invoice waits for its payments to be taken back first.
define('PG_ACCOUNTING_SYNC_PAYMENT_FIRST', 60);

// The local_table of what a cancellation gave back of an order (kind refund,
// local_id the order): the payment voided, or marked as given back by staff,
// writes no order_refunds row.
define('PG_ACCOUNTING_SYNC_CANCELLED', 'orders_cancelled');

// Orders read in one pass of the scan.
define('PG_ACCOUNTING_SYNC_ORDER_ROWS', 200);

/**
 * The sync_token of a record that was taken back. Pure.
 *
 * @param string $remote_id
 * @return string
 */
function pg_accounting_sync_voided($remote_id)
{
    return 'voided:' . $remote_id;
}

/**
 * The operation a record's key is made of: the plain one for the first
 * record of a row, with the id of the one it replaces after that. Pure.
 *
 * @param string $operation
 * @param string $sync_token
 * @return string
 */
function pg_accounting_sync_operation($operation, $sync_token)
{
    return (strpos((string) $sync_token, 'voided:') === 0) ? $operation . '-' . substr((string) $sync_token, 7) : (string) $operation;
}

/**
 * Keeps on a row that its record was taken back.
 *
 * @param array  $row
 * @param string $remote_id
 * @return array the row as it stands now
 */
function pg_accounting_sync_taken_back(array $row, $remote_id)
{
    $values = array('remote_id' => '', 'sync_token' => pg_accounting_sync_voided($remote_id));
    pg_accounting_sync_update((int) $row['id'], $values);

    return $values + $row;
}

/* ---------------------------------------------------------------------------
   An ERP receipt's allocations
   --------------------------------------------------------------------------- */

/**
 * Queues an ERP receipt whose allocations changed: one the service has goes
 * back in the queue, and its driver brings the payments to what the receipt
 * settles now; one without a row gets it once it settles an invoice the
 * service has. Money paid out is left alone
 * (includes/fn/accounting_sync_payout.php).
 *
 * @param int $receipt_id erp_cash_transactions.id
 * @return int rows written or put back
 */
function pg_accounting_sync_receipt_changed($receipt_id)
{
    $receipt_id = (int) $receipt_id;
    $target = (($receipt_id > 0) && pg_accounting_sync_erp_on()) ? pg_accounting_sync_target() : null;

    if (($target === null)
        || ((string) db_value("SELECT doc_type FROM erp_cash_transactions WHERE id = '" . $receipt_id . "'") !== 'collection')) {
        return 0;
    }

    $row = pg_accounting_sync_pair($target, 'payment', 'erp_cash_transactions', $receipt_id);

    if ($row !== null) {
        // Xero's payments half made: the first is kept as the row's record,
        // so the driver takes it back with the rest.
        if (($target['service'] === 'xero') && ((string) $row['remote_id'] === '') && (preg_match('/^[0-9a-f-]{36}$/i', (string) $row['sync_token']) === 1)) {
            pg_accounting_sync_update((int) $row['id'], array('remote_id' => (string) $row['sync_token']));
        }

        return pg_accounting_sync_again($target, 'payment', 'erp_cash_transactions', $receipt_id);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync_xero.php');

    foreach (pg_accounting_sync_receipt_settlements($receipt_id) as $settled) {
        if (pg_accounting_sync_invoice_row($target, $settled['invoice_id']) !== null) {
            return pg_accounting_sync_write($target, 'payment', 'erp_cash_transactions', $receipt_id);
        }
    }

    return 0;
}

/**
 * The row of an ERP invoice or return invoice.
 *
 * @param array $target     service, company
 * @param int   $invoice_id
 * @return array|null
 */
function pg_accounting_sync_invoice_row(array $target, $invoice_id)
{
    $row = pg_accounting_sync_pair($target, 'sale', 'erp_invoices', (int) $invoice_id);

    return ($row !== null) ? $row : pg_accounting_sync_pair($target, 'refund', 'erp_invoices', (int) $invoice_id);
}

/**
 * The receipts of a cancelled invoice's orders, whose allocations were taken
 * off it before the cancellation.
 *
 * @param int[] $order_ids
 * @return int rows written or put back
 */
function pg_accounting_sync_invoice_freed(array $order_ids)
{
    $order_ids = array_filter(array_map('intval', $order_ids));
    $rows = 0;

    foreach ($order_ids ? (array) db_items("SELECT c.id FROM erp_cash_transactions c WHERE c.order_id IN (" . implode(', ', $order_ids) . ")
        AND c.direction = 'in' AND c.doc_type = 'collection'") : array() as $receipt) {
        $rows += pg_accounting_sync_receipt_changed((int) $receipt['id']);
    }

    return $rows;
}

/**
 * Whether a cancelled invoice or return waits at Xero, which voids none that
 * is paid, for the payments this site made of it: each is put back in the
 * queue, to be brought to what its receipt settles now.
 *
 * @param array  $context
 * @param string $collection Invoices or CreditNotes
 * @param string $remote_id  InvoiceID or CreditNoteID
 * @return array|null the driver's answer, null when the document can be voided
 */
function pg_accounting_sync_xero_payments_first(array $context, $collection, $remote_id)
{
    $call = pg_accounting_sync_xero_call($context, 'GET', '/' . $collection . '/' . rawurlencode((string) $remote_id));

    if (!$call['ok']) {
        return pg_accounting_sync_xero_failure($call);
    }

    $wait = null;

    foreach (array_column((array) ($call['data'][$collection][0]['Payments'] ?? array()), 'PaymentID') as $payment_id) {
        $result = db_q("SELECT local_table, local_id, status, sync_token FROM accounting_sync
            WHERE service = ? AND company = ? AND kind = 'payment' AND (remote_id = ? OR sync_token = ?) LIMIT 1",
            array((string) $context['target']['service'], (string) $context['target']['company'], strtolower((string) $payment_id), strtolower((string) $payment_id)));
        $row = $result ? mysqli_fetch_assoc($result) : null;

        if (!is_array($row)) {
            continue;
        }

        // Another settlement's pairing names its receipt.
        if ($row['local_table'] === 'erp_settlements') {
            $row = pg_accounting_sync_pair($context['target'], 'payment', 'erp_cash_transactions', (int) $row['sync_token']);
        }

        if (is_array($row) && ($row['status'] === 'sent') && (pg_accounting_sync_receipt_changed((int) $row['local_id']) === 0)) {
            pg_accounting_sync_again($context['target'], 'payment', 'erp_cash_transactions', (int) $row['local_id']);
        }

        $failed = is_array($row) && ($row['status'] === 'failed');
        $wait = array('wait' => ($failed || (($wait['wait'] ?? 0) > PG_ACCOUNTING_SYNC_PAYMENT_FIRST)) ? PG_ACCOUNTING_SYNC_XERO_NOT_READY : PG_ACCOUNTING_SYNC_PAYMENT_FIRST)
            + pg_accounting_sync_xero_not_ready(lang('The invoice is voided once its payment is taken back.'));
    }

    return $wait;
}

/* ---------------------------------------------------------------------------
   An order's money, without the ERP module
   --------------------------------------------------------------------------- */

/**
 * The general job's reading of the orders changed since its last pass, while
 * the ERP module is off: those with a sale row whose records no longer say
 * what the order does go back in the queue. Reads on by the time of the last
 * change, kept in a file; an order changed before the first pass is left as
 * the books have it.
 *
 * @return int rows written or put back
 */
function pg_accounting_sync_queue_orders()
{
    $target = pg_accounting_sync_erp_on() ? null : pg_accounting_sync_target();

    if ($target === null) {
        return 0;
    }

    $path = PG_FUNCTIONS_DIR . '/data/temp/accounting_sync_orders.txt';
    $read = is_file($path) ? explode(':', (string) @file_get_contents($path)) : array();

    // A second is read once it is over, so no change in it is missed.
    $until = time() - 2;
    $whole = $until . ':4294967295';

    if (count($read) !== 2) {
        @file_put_contents($path, $whole, LOCK_EX);

        return 0;
    }

    $result = db_q("SELECT o.*, s.status AS sale_status, s.remote_id AS sale_remote_id
        FROM orders o
        INNER JOIN accounting_sync s ON s.service = ? AND s.company = ? AND s.kind = 'sale' AND s.local_table = 'orders' AND s.local_id = o.id
        WHERE o.last_modified_timestamp >= ? AND o.last_modified_timestamp <= ? AND (o.last_modified_timestamp > ? OR o.id > ?)
        ORDER BY o.last_modified_timestamp, o.id
        LIMIT " . PG_ACCOUNTING_SYNC_ORDER_ROWS,
        array((string) $target['service'], (string) $target['company'], (int) $read[0], $until, (int) $read[0], (int) $read[1]));

    if (!$result) {
        return 0;
    }

    $orders = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $orders[(int) $row['id']] = $row;
    }

    $rows = 0;

    foreach ($orders as $order_id => $order) {
        $sold = ((string) $order['sale_remote_id'] !== '');

        if (pg_accounting_sync_order_unpaid($order)) {
            $rows += $sold ? pg_accounting_sync_again($target, 'sale', 'orders', $order_id) : 0;
            continue;
        }

        // Paid again after its sale was taken back.
        if (!$sold && ($order['sale_status'] === 'sent')) {
            $rows += pg_accounting_sync_again($target, 'sale', 'orders', $order_id) + pg_accounting_sync_again($target, 'payment', 'orders', $order_id);
        }

        $rows += pg_accounting_sync_refund_follows($target, PG_ACCOUNTING_SYNC_CANCELLED, $order_id, pg_accounting_sync_cancel_back($order),
            pg_accounting_sync_pair($target, 'refund', PG_ACCOUNTING_SYNC_CANCELLED, $order_id));
    }

    foreach ($orders ? (array) db_items("SELECT id, amount_cents FROM order_refunds WHERE order_id IN (" . implode(', ', array_keys($orders)) . ") AND refund_type NOT IN ('points', 'gift_card_rest_paid')") : array() as $refund) {
        $rows += pg_accounting_sync_refund_follows($target, 'order_refunds', (int) $refund['id'], (int) $refund['amount_cents'],
            pg_accounting_sync_pair($target, 'refund', 'order_refunds', (int) $refund['id']));
    }

    $last = end($orders);
    @file_put_contents($path, (count($orders) < PG_ACCOUNTING_SYNC_ORDER_ROWS) ? $whole : (int) $last['last_modified_timestamp'] . ':' . (int) $last['id'], LOCK_EX);

    return $rows;
}

/**
 * Queues a refund whose amount the service does not have, or has although
 * nothing was given back.
 *
 * @param array      $target
 * @param string     $local_table
 * @param int        $local_id
 * @param int        $amount given back now, minor units
 * @param array|null $row    its row
 * @return int rows written or put back
 */
function pg_accounting_sync_refund_follows(array $target, $local_table, $local_id, $amount, $row)
{
    if ($row === null) {
        return ($amount > 0) ? pg_accounting_sync_write($target, 'refund', $local_table, $local_id) : 0;
    }

    $there = ((string) $row['remote_id'] !== '');

    return (($amount > 0) ? (!$there && ($row['status'] === 'sent')) : $there) ? pg_accounting_sync_again($target, 'refund', $local_table, $local_id) : 0;
}

/**
 * Whether an order that had a sale row, so was paid, is no longer: Payment
 * Received was taken back. Pure.
 *
 * @param array $order orders row
 * @return bool
 */
function pg_accounting_sync_order_unpaid(array $order)
{
    return array_key_exists('paid_at', $order) && ((int) $order['paid_at'] === 0);
}

/**
 * What a cancelled order's payment gave back beside its order_refunds rows.
 *
 * @param array $order orders row
 * @return int minor units, 0 while the money is not back
 */
function pg_accounting_sync_cancel_back(array $order)
{
    return (((string) ($order['status'] ?? '') === 'cancelled') && ((string) ($order['refund_status'] ?? '') === 'refunded'))
        ? max(0, (int) pg_order_cancel_refund_owed($order)['payment']) : 0;
}

/**
 * The refund a row is of: an order_refunds row, or what a cancellation gave
 * back, in the same shape.
 *
 * @param array $row
 * @return array|null
 */
function pg_accounting_sync_refund_of(array $row)
{
    if ($row['local_table'] !== PG_ACCOUNTING_SYNC_CANCELLED) {
        $refund = db_item("SELECT * FROM order_refunds WHERE id = '" . (int) $row['local_id'] . "' LIMIT 1");

        return is_array($refund) ? $refund : null;
    }

    $order = db_item("SELECT * FROM orders WHERE id = '" . (int) $row['local_id'] . "' LIMIT 1");

    return is_array($order) ? array('id' => 0, 'order_id' => (int) $order['id'], 'amount_cents' => pg_accounting_sync_cancel_back($order), 'refund_type' => 'cancel', 'notes' => '',
        'created_at' => $order['refunded_at'] ?? 0) : null;
}

/**
 * Takes an order's sale back: at Xero its payments deleted and its invoice
 * voided, at QuickBooks its sales receipt deleted.
 *
 * @param array  $context
 * @param array  $row     the sale's
 * @param array  $order   orders row
 * @param string $service xero or quickbooks
 * @return array the driver's answer
 */
function pg_accounting_sync_sale_taken_back(array $context, array $row, array $order, $service)
{
    $remote_id = (string) $row['remote_id'];

    if ($remote_id === '') {
        return array('ok' => true);
    }

    if ($service === 'quickbooks') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync_quickbooks.php');

        $undone = pg_accounting_sync_quickbooks_void($context, 'SalesReceipt', $remote_id, pg_accounting_sync_key($row, 'void-' . $remote_id));

        // 610: QuickBooks has no such record any more.
        if (empty($undone['ok']) && (strpos((string) ($undone['error'] ?? ''), '(610)') === false)) {
            return $undone;
        }
    } else {
        $read = pg_accounting_sync_xero_call($context, 'GET', '/Invoices/' . rawurlencode($remote_id));

        if (!$read['ok']) {
            return pg_accounting_sync_xero_failure($read);
        }

        $invoice = (array) ($read['data']['Invoices'][0] ?? array());
        $paid = pg_accounting_sync_pair($context['target'], 'payment', 'orders', (int) $row['local_id']);

        // The order's own payments carry its number, one whose answer was
        // lost too.
        foreach ((array) ($invoice['Payments'] ?? array()) as $payment) {
            $id = strtolower((string) ($payment['PaymentID'] ?? ''));

            if (!in_array($id, array((string) ($paid['remote_id'] ?? ''), (string) ($paid['sync_token'] ?? '')), true) && ((string) ($payment['Reference'] ?? '') !== (string) $order['order_number'])) {
                continue;
            }

            $undone = pg_accounting_sync_xero_void($context, 'Payments', $id, pg_accounting_sync_key($row, 'void-' . $id));

            if (empty($undone['ok'])) {
                return $undone;
            }
        }

        $undone = in_array((string) ($invoice['Status'] ?? ''), array('VOIDED', 'DELETED'), true) ? array('ok' => true)
            : pg_accounting_sync_xero_void($context, 'Invoices', $remote_id, pg_accounting_sync_key($row, 'void-' . $remote_id));

        if (empty($undone['ok'])) {
            return $undone;
        }

        if (is_array($paid)) {
            pg_accounting_sync_update((int) $paid['id'], array('remote_id' => '', 'sync_token' => ''));
        }
    }

    pg_accounting_sync_taken_back($row, $remote_id);

    return array('ok' => true);
}

/**
 * The answer of a refund that gives nothing back now: what was made of it is
 * taken back. Null for a refund that stands.
 *
 * @param array  $context
 * @param array  $row
 * @param array  $refund  pg_accounting_sync_refund_of()
 * @param string $service xero or quickbooks
 * @return array|null the driver's answer
 */
function pg_accounting_sync_refund_taken_back(array $context, array $row, array $refund, $service)
{
    if ((int) $refund['amount_cents'] > 0) {
        return null;
    }

    if ((string) $row['remote_id'] === '') {
        return array('ok' => true);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync_exchange.php');
    $undone = pg_accounting_sync_exchange_undo($context, $row, $service, (string) $row['remote_id'], (string) $row['sync_token']);

    if (!empty($undone['ok'])) {
        pg_accounting_sync_taken_back($row, (string) $row['remote_id']);
    }

    return !empty($undone['ok']) ? array('ok' => true) : $undone;
}
