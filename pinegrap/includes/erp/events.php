<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - telling the outside world what the module just did.
 *
 * Every event the module announces goes through erp_event(), which hands it to
 * pg_announce() and so to the API's webhook queue and never delivers anything
 * itself: a slow subscriber must not hold up a receipt. The event names are declared in
 * includes/erp/api.php (erp_webhook_events()); a name that is not declared
 * there cannot be subscribed to, and the queue drops it without a word.
 *
 * The payload builders read the record again rather than trusting what the
 * caller had in hand, so every subscriber sees the same shape for the same
 * event whichever screen or endpoint caused it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/on_behalf.php');

/**
 * Queue one event for the applications subscribed to it.
 *
 * Safe to call from inside a ledger transaction: the queue row rides on the
 * same connection and rolls back with the receipt it announces. Safe when the
 * API is not installed: without the queue there is nobody to tell.
 *
 * @param string $event    'erp.invoice.created' and the like
 * @param array  $payload
 * @return int  Rows queued (one per subscription)
 */
function erp_event($event, $payload)
{
    if (!defined('PG_INIT_LOADED') || !defined('PG_FUNCTIONS_DIR')) {
        return 0;
    }

    // The audit trail keeps every announced event, with the API or without
    // it (includes/erp/audit.php).
    if (function_exists('erp_audit_event')) {
        erp_audit_event($event, $payload);
    }

    // The bell and the devices, for the events the store asked to be told
    // about as they happen (includes/erp/alerts.php).
    if (function_exists('erp_alert_event')) {
        erp_alert_event($event, $payload);
    }

    // A sales invoice, a return invoice, a receipt or their cancellation
    // waits for the connected accounting service; on the same connection,
    // so it rolls back with the record too (includes/fn/accounting_sync.php).
    if (in_array($event, array('erp.invoice.created', 'erp.invoice.cancelled', 'erp.receipt.created', 'erp.receipt.cancelled'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync.php');
        pg_accounting_sync_erp_event((string) $event, (array) $payload);
    }

    // The Workspace record and the webhook queue, through the door every
    // announced moment takes (includes/fn/events.php), without its in-process
    // listeners.
    return (int) pg_announce((string) $event, (array) $payload, array('listeners' => false));
}

/**
 * The date columns as the wire wants them: null for the empty date.
 *
 * @param string $value  Y-m-d or 0000-00-00
 * @return string|null
 */
function erp_event_date($value)
{
    $value = (string) $value;

    return (($value === '') || ($value === '0000-00-00')) ? null : $value;
}

/**
 * A unix moment as the wire wants it: ISO-8601 UTC, null for none - what
 * api_time() gives, written here because a panel screen that announces an
 * event has not loaded the API's response helpers.
 *
 * @param int $unix
 * @return string|null
 */
function erp_event_time($unix)
{
    $unix = (int) $unix;

    return ($unix > 0) ? gmdate('Y-m-d\TH:i:s\Z', $unix) : null;
}

/**
 * Announce an invoice: issued, paid or cancelled, its e-document status or
 * its internal note changed.
 *
 * @param int    $invoice_id
 * @param string $event  'erp.invoice.created' | 'erp.invoice.paid' | 'erp.invoice.cancelled' | 'erp.invoice.edoc_changed' | 'erp.invoice.note_changed' | 'erp.invoice.overdue'
 * @param array  $extra  Fields one event adds to the common shape (note_changed: notes; overdue: days_overdue)
 * @return int
 */
function erp_event_invoice($invoice_id, $event, $extra = array())
{
    $invoice = db_item("SELECT id, full_number, direction, doc_type, status, account_id, order_id,
            parent_invoice_id, issue_date, due_date, currency, grand_total, paid_total,
            edoc_provider, edoc_status, gib_number, gib_uuid,
            (SELECT order_number FROM orders WHERE orders.id = erp_invoices.order_id) AS order_number,
            (SELECT parent.full_number FROM erp_invoices parent WHERE parent.id = erp_invoices.parent_invoice_id) AS parent_number"
        . (pg_schema_has('erp_invoices', 'quote_id') ? ", quote_id, (SELECT full_number FROM erp_quotes WHERE erp_quotes.id = erp_invoices.quote_id) AS quote_number" : "") . "
        FROM erp_invoices WHERE id = '" . (int) $invoice_id . "' LIMIT 1");

    if (!is_array($invoice)) {
        return 0;
    }

    // The document as issued is kept once the request that issued it is
    // over (includes/erp/archive.php); a purchase invoice has none of ours.
    if (($event === 'erp.invoice.created') && function_exists('erp_archive_defer')
        && erp_archive_keeps_rendering((string) $invoice['direction'])) {
        erp_archive_defer('invoice', (int) $invoice['id']);
    }

    // A purchase invoice made from a purchase order: the order reads what has
    // come in again (includes/erp/purchase_orders.php).
    if (in_array($event, array('erp.invoice.created', 'erp.invoice.cancelled'), true)
        && ((string) $invoice['direction'] === 'purchase') && function_exists('erp_purchase_order_refresh_for_invoice')) {
        erp_purchase_order_refresh_for_invoice((int) $invoice['id']);
    }

    // The customer's copy by e-mail, where the store sends invoices on their
    // own (includes/erp/mail.php): on the issue, or on GIB's acceptance.
    if (in_array($event, array('erp.invoice.created', 'erp.invoice.edoc_changed'), true) && function_exists('erp_mail_auto_consider')) {
        erp_mail_auto_consider((int) $invoice['id'], $event);
    }

    return erp_event($event, array(
        'id' => (int) $invoice['id'],
        'number' => (string) $invoice['full_number'],
        'direction' => (string) $invoice['direction'],
        'doc_type' => (string) $invoice['doc_type'],
        'status' => (string) $invoice['status'],
        'account_id' => (int) $invoice['account_id'],
        'order_id' => (int) $invoice['order_id'],
        'order_ids' => erp_invoice_orders($invoice),
        'order_number' => pg_event_number($invoice['order_number'] ?? ''),
        'parent_invoice_id' => (int) $invoice['parent_invoice_id'],
        'parent_invoice_number' => pg_event_number($invoice['parent_number'] ?? ''),
        'quote_id' => (int) ($invoice['quote_id'] ?? 0),
        'quote_number' => pg_event_number($invoice['quote_number'] ?? ''),
        'issue_date' => erp_event_date($invoice['issue_date']),
        'due_date' => erp_event_date($invoice['due_date']),
        'currency' => (string) $invoice['currency'],
        'grand_total' => (int) $invoice['grand_total'],
        'paid_total' => (int) $invoice['paid_total'],
        'edoc' => array(
            'provider' => (string) $invoice['edoc_provider'],
            'status' => (string) $invoice['edoc_status'],
            'gib_number' => (string) $invoice['gib_number'],
            'gib_uuid' => (string) $invoice['gib_uuid'],
        ),
    ) + (array) $extra);
}

/**
 * Announce a receipt or a payment: recorded or cancelled.
 *
 * @param int    $cash_id  The till movement's id (what the receipt screen calls the receipt)
 * @param string $event    'erp.receipt.created' | 'erp.receipt.cancelled'
 * @param int    $invoice_id  The invoice the money was named for, when one was
 * @return int
 */
function erp_event_receipt($cash_id, $event, $invoice_id = 0)
{
    $receipt = db_item("SELECT id, doc_type, doc_date, amount, currency, amount_base, account_id,
            cash_account_id, payment_method, description, " . erp_receipt_number_select('erp_cash_transactions') . " AS full_number,
            (SELECT full_number FROM erp_invoices WHERE erp_invoices.id = '" . (int) $invoice_id . "') AS invoice_number
        FROM erp_cash_transactions
        WHERE id = '" . (int) $cash_id . "' AND doc_type IN ('collection', 'payment') LIMIT 1");

    if (!is_array($receipt)) {
        return 0;
    }

    return erp_event($event, array(
        'id' => (int) $receipt['id'],
        'number' => (string) $receipt['full_number'],
        'direction' => (string) $receipt['doc_type'],
        'date' => erp_event_date($receipt['doc_date']),
        'amount' => (int) $receipt['amount'],
        'currency' => (string) $receipt['currency'],
        'amount_base' => (int) $receipt['amount_base'],
        'account_id' => (int) $receipt['account_id'],
        'cash_account_id' => (int) $receipt['cash_account_id'],
        'payment_method' => (string) $receipt['payment_method'],
        'invoice_id' => (int) $invoice_id,
        'invoice_number' => pg_event_number($receipt['invoice_number'] ?? ''),
        'description' => (string) $receipt['description'],
    ));
}

/**
 * The connected accounting service follows a receipt whose allocations
 * changed after it was written: put on an invoice, taken off it or moved.
 * Nothing else is announced. Called once the change is committed.
 *
 * @param int $cash_id
 * @return void
 */
function erp_event_receipt_allocated($cash_id)
{
    if (defined('PG_INIT_LOADED') && defined('PG_FUNCTIONS_DIR')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync.php');
        pg_accounting_sync_receipt_changed((int) $cash_id);
    }
}

/**
 * Announce an account that was just opened.
 *
 * @param int $account_id
 * @return int
 */
function erp_event_account($account_id)
{
    $account = db_item("SELECT id, kind, title, tax_number, contact_id, currency
        FROM erp_accounts WHERE id = '" . (int) $account_id . "' LIMIT 1");

    if (!is_array($account)) {
        return 0;
    }

    return erp_event('erp.account.created', array(
        'id' => (int) $account['id'],
        'kind' => (string) $account['kind'],
        'title' => (string) $account['title'],
        'tax_number' => (string) $account['tax_number'],
        'contact_id' => (int) $account['contact_id'],
        'currency' => erp_account_own_currency($account['currency']),
    ));
}

/**
 * Announce a delivery note: issued or cancelled.
 *
 * @param int    $waybill_id
 * @param string $event  'erp.waybill.created' | 'erp.waybill.cancelled'
 * @return int
 */
function erp_event_waybill($waybill_id, $event = 'erp.waybill.created')
{
    $waybill = db_item("SELECT id, full_number, status, account_id, order_id, invoice_id, issue_date, ship_date, carrier_title,
            (SELECT order_number FROM orders WHERE orders.id = erp_waybills.order_id) AS order_number,
            (SELECT full_number FROM erp_invoices WHERE erp_invoices.id = erp_waybills.invoice_id) AS invoice_number
        FROM erp_waybills WHERE id = '" . (int) $waybill_id . "' LIMIT 1");

    if (!is_array($waybill)) {
        return 0;
    }

    // The note as issued is kept; a cancelled one keeps that copy.
    if (($event === 'erp.waybill.created') && function_exists('erp_archive_defer')) {
        erp_archive_defer('waybill', (int) $waybill['id']);
    }

    return erp_event($event, array(
        'id' => (int) $waybill['id'],
        'number' => (string) $waybill['full_number'],
        'status' => (string) $waybill['status'],
        'account_id' => (int) $waybill['account_id'],
        'order_id' => (int) $waybill['order_id'],
        'order_number' => pg_event_number($waybill['order_number'] ?? ''),
        'invoice_id' => (int) $waybill['invoice_id'],
        'invoice_number' => pg_event_number($waybill['invoice_number'] ?? ''),
        'issue_date' => erp_event_date($waybill['issue_date']),
        'ship_date' => erp_event_date($waybill['ship_date']),
        'carrier_title' => (string) $waybill['carrier_title'],
    ));
}

/**
 * Announce an expense: recorded, paid or cancelled. Called inside the
 * writer's transaction, after the row has its final state for that step, so
 * an expense recorded as paid announces itself as paid.
 *
 * @param int    $expense_id
 * @param string $event  'erp.expense.created' | 'erp.expense.paid' | 'erp.expense.cancelled'
 * @return int
 */
function erp_event_expense($expense_id, $event)
{
    $expense = db_item("SELECT e.id, e.expense_date, e.category_id, c.name AS category_name, e.supplier, e.supplier_tax_number,
            e.document_no, e.description, e.currency, e.net_amount, e.tax_amount, e.total_amount, e.total_base,
            e.tax_deductible," . (erp_on_behalf_ready('erp_expenses') ? ' e.on_behalf,' : '') . " e.due_date, e.status, e.paid_date, e.cash_account_id, e.cash_id
        FROM erp_expenses e
        LEFT JOIN erp_expense_categories c ON c.id = e.category_id
        WHERE e.id = '" . (int) $expense_id . "' LIMIT 1");

    if (!is_array($expense)) {
        return 0;
    }

    return erp_event($event, array(
        'id' => (int) $expense['id'],
        'date' => erp_event_date($expense['expense_date']),
        'category_id' => (int) $expense['category_id'],
        'category_name' => (string) $expense['category_name'],
        'supplier' => (string) $expense['supplier'],
        'supplier_tax_number' => (string) $expense['supplier_tax_number'],
        'document_no' => (string) $expense['document_no'],
        'description' => (string) $expense['description'],
        'currency' => (string) $expense['currency'],
        'net_amount' => (int) $expense['net_amount'],
        'tax_amount' => (int) $expense['tax_amount'],
        'total_amount' => (int) $expense['total_amount'],
        'total_base' => (int) $expense['total_base'],
        'tax_deductible' => ((int) $expense['tax_deductible'] === 1),
        'on_behalf' => erp_on_behalf_marked($expense),
        'due_date' => erp_event_date($expense['due_date']),
        'status' => (string) $expense['status'],
        'paid_date' => erp_event_date($expense['paid_date']),
        'cash_account_id' => (int) $expense['cash_account_id'],
        'cash_id' => (int) $expense['cash_id'],
    ));
}

/**
 * Announce a quote: written, changed, decided, signed, opened again or invoiced. A quote moves
 * no money, so it feeds the webhook queue and the audit trail only; the
 * alerts (includes/erp/alerts.php) do not answer to it. What a customer does
 * through the guest link rings the bell itself (erp_alert_quote_answered()).
 *
 * @param int    $quote_id
 * @param string $event  'erp.quote.created' | 'erp.quote.accepted' | 'erp.quote.rejected'
 *                       | 'erp.quote.cancelled' | 'erp.quote.reopened' | 'erp.quote.invoiced'
 *                       | 'erp.quote.signed' | 'erp.quote.changed' | 'erp.quote.change_requested'
 * @param array  $extra  Fields added to the payload (what a change replaced)
 * @return int
 */
function erp_event_quote($quote_id, $event, $extra = array())
{
    $quote = db_item("SELECT q.id, q.full_number, q.status, q.account_id, q.invoice_id, q.issue_date, q.valid_until,
            q.currency, q.grand_total, i.status AS invoice_status, i.full_number AS invoice_number
        FROM erp_quotes q
        LEFT JOIN erp_invoices i ON i.id = q.invoice_id
        WHERE q.id = '" . (int) $quote_id . "' LIMIT 1");

    if (!is_array($quote)) {
        return 0;
    }

    $payload = array(
        'id' => (int) $quote['id'],
        'number' => (string) $quote['full_number'],
        'status' => (string) $quote['status'],
        'state' => function_exists('erp_quote_state') ? erp_quote_state($quote) : (string) $quote['status'],
        'account_id' => (int) $quote['account_id'],
        'invoice_id' => (int) $quote['invoice_id'],
        'invoice_number' => pg_event_number($quote['invoice_number'] ?? ''),
        'issue_date' => erp_event_date($quote['issue_date']),
        'valid_until' => erp_event_date($quote['valid_until']),
        'currency' => (string) $quote['currency'],
        'grand_total' => (int) $quote['grand_total'],
    );

    // Who signed and when, as GET /erp/quotes shows it; the drawing and the
    // rest of the evidence stay with the panel.
    if ($event === 'erp.quote.signed') {
        $signature = function_exists('erp_signature') ? erp_signature('quote', (int) $quote['id']) : null;

        $payload['signer_name'] = is_array($signature) ? (string) $signature['signer_name'] : '';
        $payload['signed_at'] = is_array($signature) ? erp_event_time($signature['signed_at']) : null;
    }

    $payload += (array) $extra;

    return erp_event($event, $payload);
}

/**
 * Announce a purchase order: written, changed, sent, received in full,
 * cancelled, opened again or turned into a purchase invoice draft. An order moves no money, so like a quote it feeds the
 * webhook queue and the audit trail only.
 *
 * @param int    $order_id
 * @param string $event  'erp.purchase_order.created' | 'erp.purchase_order.sent'
 *                       | 'erp.purchase_order.received' | 'erp.purchase_order.cancelled'
 *                       | 'erp.purchase_order.reopened' | 'erp.purchase_order.changed'
 *                       | 'erp.purchase_order.invoiced'
 * @return int
 */
function erp_event_purchase_order($order_id, $event)
{
    $order = db_item("SELECT id, full_number, status, account_id, issue_date, expected_date, currency, grand_total, sent_at
        FROM erp_purchase_orders WHERE id = '" . (int) $order_id . "' LIMIT 1");

    if (!is_array($order)) {
        return 0;
    }

    return erp_event($event, array(
        'id' => (int) $order['id'],
        'number' => (string) $order['full_number'],
        'status' => (string) $order['status'],
        'account_id' => (int) $order['account_id'],
        'issue_date' => erp_event_date($order['issue_date']),
        'expected_date' => erp_event_date($order['expected_date']),
        'currency' => (string) $order['currency'],
        'grand_total' => (int) $order['grand_total'],
        'sent_at' => erp_event_time($order['sent_at']),
    ));
}

/**
 * Announce a stock count that was applied: the store's stock of the products
 * on it was set to what was counted, moved as erp_stock_count_target() says.
 *
 * @param int $count_id
 * @param int $changed  How many products' stock it changed
 * @return int
 */
function erp_event_stock_count($count_id, $changed)
{
    $count = db_item("SELECT c.id, c.title, c.status, c.applied_at,
            (SELECT COUNT(*) FROM erp_stock_count_items i WHERE i.count_id = c.id) AS line_count
        FROM erp_stock_counts c WHERE c.id = '" . (int) $count_id . "' LIMIT 1");

    if (!is_array($count)) {
        return 0;
    }

    return erp_event('erp.stock_count.applied', array(
        'id' => (int) $count['id'],
        'title' => (string) $count['title'],
        'status' => (string) $count['status'],
        'line_count' => (int) $count['line_count'],
        'changed' => (int) $changed,
        'applied_at' => erp_event_time($count['applied_at']),
    ));
}

/**
 * Announce a make that was saved or undone. Costs are in the base currency's
 * minor units.
 *
 * @param int    $make_id
 * @param string $event  erp.make.created or erp.make.cancelled
 * @return int
 */
function erp_event_make($make_id, $event)
{
    $make = erp_make($make_id);

    if ($make === null) {
        return 0;
    }

    $items = function ($side) use ($make) {
        return array_map(function ($item) {
            return array(
                'product_id' => $item['product_id'],
                'name' => $item['product_name'],
                'quantity' => $item['quantity'],
                'cost_total' => $item['cost_total'],
            );
        }, $make[$side]);
    };

    return erp_event($event, array(
        'id' => $make['id'],
        'make_date' => erp_event_date($make['make_date']),
        'status' => (string) $make['status'],
        'share_by' => (string) $make['share_by'],
        'note' => (string) $make['note'],
        'cancel_reason' => (string) $make['cancel_reason'],
        'currency' => $make['currency'],
        'cost_total' => $make['cost_total'],
        'used' => $items('out'),
        'made' => $items('in'),
        'created_at' => erp_event_time($make['created_at']),
        'cancelled_at' => erp_event_time($make['cancelled_at']),
    ));
}
