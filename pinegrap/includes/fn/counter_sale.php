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
