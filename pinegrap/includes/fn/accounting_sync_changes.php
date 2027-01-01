<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The accounting sync's records that change after they were sent (table
 * accounting_sync): an ERP receipt whose money was put on an invoice, taken
 * off it or moved to another one.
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
 * Whether a cancelled invoice waits at Xero, which voids none that is paid,
 * for the payments this site made of it: each is put back in the queue, to
 * be brought to what its receipt settles now.
 *
 * @param array  $context
 * @param string $remote_id InvoiceID
 * @return array|null the driver's answer, null when the invoice can be voided
 */
function pg_accounting_sync_xero_payments_first(array $context, $remote_id)
{
    $call = pg_accounting_sync_xero_call($context, 'GET', '/Invoices/' . rawurlencode((string) $remote_id));

    if (!$call['ok']) {
        return pg_accounting_sync_xero_failure($call);
    }

    $wait = null;

    foreach (array_column((array) ($call['data']['Invoices'][0]['Payments'] ?? array()), 'PaymentID') as $payment_id) {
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

        if (is_array($row) && ($row['status'] === 'sent')) {
            pg_accounting_sync_receipt_changed((int) $row['local_id']);
        }

        $failed = is_array($row) && ($row['status'] === 'failed');
        $wait = array('wait' => ($failed || (($wait['wait'] ?? 0) > PG_ACCOUNTING_SYNC_PAYMENT_FIRST)) ? PG_ACCOUNTING_SYNC_XERO_NOT_READY : PG_ACCOUNTING_SYNC_PAYMENT_FIRST)
            + pg_accounting_sync_xero_not_ready(lang('The invoice is voided once its payment is taken back.'));
    }

    return $wait;
}
