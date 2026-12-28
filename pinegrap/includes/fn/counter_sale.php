<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A counter sale among the orders (orders.type 'local', made on Create Order
 * or by POST /orders): the one test that tells it apart, its SQL twin, and
 * the phone it keeps of the customer picked. The buyer gave that phone at a
 * till, for the sale: whatever sends to an order's phone by itself (surveys,
 * flows, consent lookups, ad platforms) asks pg_order_is_counter_sale()
 * first.
 *
 * Loaded by the modules that ask it, not by functions.php.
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
 * Whether an order is a counter sale. Pure.
 *
 * @param array|null $order a row with `type`; one without it (a site that
 *                          lacks the column) is not
 * @return bool
 */
function pg_order_is_counter_sale($order)
{
    return is_array($order) && ((string) ($order['type'] ?? '') === 'local');
}

/**
 * The SQL condition of a counter sale paid at the till whose ERP invoice is
 * still open: the store has yet to record the money. '' on a site without
 * the columns.
 *
 * @return string over the orders table
 */
function pg_counter_sale_to_record_sql()
{
    if (!pg_schema_has('orders', 'type') || !pg_schema_has('orders', 'paid_at') || !pg_schema_has('orders', 'erp_invoice_id') || !pg_schema_has('erp_invoices')) {
        return '';
    }

    return "((orders.type = 'local') AND (orders.paid_at > 0) AND (orders.status IN ('complete', 'exported')) AND EXISTS (
        SELECT 1 FROM erp_invoices
        WHERE (erp_invoices.id = orders.erp_invoice_id) AND (erp_invoices.status IN ('issued', 'partially_paid'))))";
}

/**
 * The SQL condition that leaves counter sales out of a query on orders,
 * led by AND; '' on a site without orders.type.
 *
 * @param string $alias the orders table's name or alias in the query, trusted
 * @return string
 */
function pg_counter_sale_left_out_sql($alias)
{
    return pg_schema_has('orders', 'type') ? " AND (" . $alias . ".type <> 'local')" : '';
}

/**
 * The phone a counter sale is written with: the picked contact's mobile,
 * business or home phone, the first one filled, else the picked ERP
 * account's; '' for a walk-in sale.
 *
 * @param array|null $customer pg_local_order_customer()
 * @return string
 */
function pg_counter_sale_phone($customer)
{
    $contact_id = is_array($customer) ? (int) ($customer['contact_id'] ?? 0) : 0;
    $account_id = is_array($customer) ? (int) ($customer['account_id'] ?? 0) : 0;
    $phone = '';

    if ($contact_id > 0) {
        $contact = db_item("SELECT mobile_phone, business_phone, home_phone FROM contacts WHERE id = '" . $contact_id . "' LIMIT 1");
        $phone = pg_phone_search_shown(is_array($contact) ? $contact : array(), array('mobile_phone', 'business_phone', 'home_phone'));
    }

    if (($phone === '') && ($account_id > 0)) {
        $account = db_item("SELECT phone FROM erp_accounts WHERE id = '" . $account_id . "' LIMIT 1");
        $phone = is_array($account) ? trim((string) $account['phone']) : '';
    }

    return $phone;
}

/**
 * Whether the payment of counter sales is recorded: the ERP is on and an
 * order names its invoice. Without it a counter sale counts as paid.
 *
 * @return bool
 */
function pg_counter_sale_payment_recorded()
{
    return defined('ERP_ENABLED') && ERP_ENABLED && pg_schema_has('orders', 'type') && pg_schema_has('orders', 'erp_invoice_id');
}

/**
 * What the receipts against a counter sale's invoice came to, in minor units,
 * as SQL over the current orders row: the receipts its order screen lists,
 * the rounding of cash to a coin counted with them, one cancelled since left
 * out. Once the invoice was cancelled in the ERP the receipts stand on the
 * order alone and are read there. MySQL and SQLite both read it.
 *
 * @param bool $tied pg_order_cancel_received_ready(); false: the invoice alone
 * @return string
 */
function pg_counter_sale_received_sql($tied = false)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_settled.php');

    if ($tied) {
        return '(CASE WHEN orders.erp_invoice_id > 0 THEN ' . pg_counter_sale_received_sql() . ' ELSE COALESCE(' . pg_order_cancel_received_sql() . ', 0) END)';
    }

    return pg_erp_settled_sql("e.invoice_id = orders.erp_invoice_id AND orders.erp_invoice_id > 0"
        . " AND EXISTS (SELECT 1 FROM erp_account_transactions AS entry WHERE entry.id = e.account_txn_id AND entry.doc_type IN ('collection', 'cash_rounding')"
        . " AND NOT EXISTS (SELECT 1 FROM erp_cash_transactions AS undone WHERE undone.doc_type = 'cancel' AND undone.doc_id = entry.doc_id))");
}

/**
 * What each counter sale among the given orders received; the other orders,
 * and every one while no payment is recorded, are left out.
 *
 * @param int[] $order_ids
 * @return array order id => minor units
 */
function pg_counter_sale_received(array $order_ids)
{
    $ids = array_filter(array_map('intval', $order_ids));

    if (!$ids || !pg_counter_sale_payment_recorded()) {
        return array();
    }

    return array_map('intval', array_column((array) db_items("SELECT orders.id, " . pg_counter_sale_received_sql(pg_order_cancel_received_ready()) . " AS received
        FROM orders WHERE orders.id IN (" . implode(', ', $ids) . ") AND orders.type = 'local'"), 'received', 'id'));
}

/**
 * What went back on the return invoices of the given orders, those with none
 * left out. No ids, no query.
 *
 * @param int[] $order_ids
 * @return array order id => minor units
 */
function pg_counter_sale_returned(array $order_ids)
{
    $ids = array_filter(array_map('intval', $order_ids));

    if (!$ids || !pg_counter_sale_payment_recorded() || !pg_schema_has('erp_invoices', 'parent_invoice_id')) {
        return array();
    }

    return array_filter(array_map('intval', array_column((array) db_items("SELECT orders.id, " . pg_order_erp_returned_amount_sql() . " AS returned
        FROM orders WHERE orders.id IN (" . implode(', ', $ids) . ")"), 'returned', 'id')));
}

/**
 * What came in of a cancelled counter sale, in minor units, as SQL over the
 * current orders row. Its receipts leave the invoice when that is cancelled
 * and stand on the order instead, so the invoice alone would say nothing
 * came. Pure.
 *
 * @param bool $tied pg_order_cancel_received_ready(); false: the site cannot
 *                   tie a receipt to an order, its invoice is all there is
 * @return string
 */
function pg_counter_sale_cancel_received_sql($tied)
{
    return $tied ? 'COALESCE(' . pg_order_cancel_received_sql() . ', 0)' : pg_counter_sale_received_sql();
}

/**
 * What came in of each cancelled counter sale among the given orders; the
 * other orders, and every one while no payment is recorded, are left out.
 *
 * @param int[] $order_ids
 * @return array order id => minor units
 */
function pg_counter_sale_cancel_received(array $order_ids)
{
    $ids = array_filter(array_map('intval', $order_ids));

    if (!$ids || !pg_counter_sale_payment_recorded()) {
        return array();
    }

    return array_map('intval', array_column((array) db_items("SELECT orders.id, " . pg_counter_sale_cancel_received_sql(pg_order_cancel_received_ready()) . " AS received
        FROM orders WHERE orders.id IN (" . implode(', ', $ids) . ") AND orders.type = 'local' AND orders.status = 'cancelled'"), 'received', 'id'));
}

/**
 * The payment pill of a counter sale that is not paid in full, as its order
 * screen words it (pg_order_view_counter_payment()). Pure but for lang().
 *
 * @param int    $received minor units, pg_counter_sale_received()
 * @param int    $total    minor units
 * @param string $status   orders.status
 * @param bool   $paid_now paid at the till (orders.paid_at), recorded or not
 * @param int    $returned minor units, pg_counter_sale_returned()
 * @return array|null [translated text, tone], null when nothing is owed
 */
function pg_counter_sale_payment_pill($received, $total, $status, $paid_now = false, $returned = 0)
{
    $payment = pg_order_view_counter_payment(array(
        'erp' => true,
        'receipts' => ((int) $received > 0) ? array(array('amount' => (int) $received)) : array(),
        'total' => (int) $total,
        'returned' => (int) $returned,
        'cancelled' => ((string) $status === 'cancelled'),
        'paid_now' => (bool) $paid_now,
    ));

    return is_array($payment['pill']) ? array(lang($payment['pill'][0]), $payment['pill'][1]) : null;
}
