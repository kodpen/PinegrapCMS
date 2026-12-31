<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the paid orders in a customer's credit limit.
 *
 * A card payment and Payment Received write orders.paid_at and leave the
 * order's invoice open until staff record the receipt. The customer owes
 * nothing on it, so it does not weigh on the credit limit
 * (erp_credit_owed()). Which invoices those are is My Account's reader
 * (erp_storefront_paid_ids()), and so is the arithmetic
 * (erp_storefront_paid_orders_off()): money the account holds unallocated may
 * be the receipt and has lowered the balance already.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_orders.php');

/**
 * The last day of the ledger as the credit limit reads it: the balance has
 * every entry in it, whatever day it carries.
 */
define('ERP_CREDIT_EVERY_DAY', '9999-12-31');

/**
 * What the credit limit leaves out of accounts' balances for the invoices of
 * paid orders whose receipt is not written yet, base currency. An account
 * without one is not in the answer.
 *
 * @param int[]|null $account_ids  null for every account with a credit limit
 * @return array  account id => kurus, above 0
 */
function erp_credit_paid_positions($account_ids = null)
{
    $positions = array();

    foreach (array_chunk(erp_credit_paid_accounts($account_ids), 500) as $chunk) {
        foreach (erp_credit_paid_read($chunk) as $account_id => $read) {
            $position = erp_storefront_paid_orders_off(array('base' => 0, 'fc' => 0, 'other' => 0, 'currency' => ''), $read['paid'], $read['held']);

            if ($position['base'] < 0) {
                $positions[$account_id] = -$position['base'];
            }
        }
    }

    return $positions;
}

/**
 * erp_credit_paid_positions() as SQL for a list: the figures stand in the
 * statement, so no row asks a query of its own.
 *
 * @param string $column  the column that names the account
 * @return string  '0' when no account has one
 */
function erp_credit_paid_position_sql($column)
{
    $cases = '';

    foreach (erp_credit_paid_positions() as $account_id => $position) {
        $cases .= ' WHEN ' . (int) $account_id . ' THEN ' . (int) $position;
    }

    return ($cases === '') ? '0' : '(CASE ' . $column . $cases . ' ELSE 0 END)';
}

/**
 * The accounts an open invoice of a paid order was written to: the few whose
 * open documents are then read.
 *
 * @param int[]|null $account_ids  null for every account with a credit limit
 * @return int[]
 */
function erp_credit_paid_accounts($account_ids = null)
{
    if (($account_ids === array()) || !function_exists('erp_storefront_paid_ids') || !pg_schema_has('orders', 'paid_at')) {
        return array();
    }

    return array_map('intval', array_column((array) db_items("SELECT DISTINCT i.account_id
        FROM erp_accounts a
        INNER JOIN erp_invoices i ON i.account_id = a.id
        WHERE " . (($account_ids === null) ? 'a.credit_limit > 0' : 'a.id IN (' . implode(',', array_map('intval', $account_ids)) . ')') . "
          AND i.direction = 'sales' AND i.doc_type = 'invoice' AND i.status IN ('issued', 'partially_paid')
          AND " . erp_invoice_has_order_sql('i', 'its_order.paid_at > 0')), 'account_id'));
}

/**
 * The open invoices of paid orders and the money no document has taken, by
 * account.
 *
 * @param int[] $account_ids
 * @return array  account id => paid (erp_aging_invoices() rows), held (erp_aging_unallocated())
 */
function erp_credit_paid_read(array $account_ids)
{
    if (!$account_ids) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_lines.php');

    $day = ERP_CREDIT_EVERY_DAY;
    $open = erp_opening_lines_joined(erp_aging_invoices('', $day, array('account_ids' => $account_ids)), $day, $account_ids);
    $sales = array_values(array_filter($open, function ($row) {
        return (string) $row['direction'] === 'sales';
    }));
    $orders = erp_overdue_orders($sales);
    $paid_ids = erp_storefront_paid_ids($sales, $orders);
    $parts = erp_credit_paid_parts($sales, $orders, $paid_ids);
    $held = ($paid_ids || $parts) ? erp_aging_unallocated($open, 'sales', $day) : array();
    $read = array();

    foreach ($sales as $row) {
        if (isset($paid_ids[(int) $row['id']]) || isset($parts[(int) $row['id']])) {
            $account_id = (int) $row['account_id'];
            $read[$account_id]['paid'][] = $parts[(int) $row['id']] ?? $row;
            $read[$account_id]['held'] = $held[$account_id] ?? array();
        }
    }

    return $read;
}

/**
 * Of the open invoices of several orders the part that is paid: what they
 * ask for beyond their unpaid orders (erp_overdue_unpaid_documents()). Pure.
 *
 * @param array $sales     erp_aging_invoices() rows
 * @param array $orders    erp_overdue_orders() of them
 * @param array $paid_ids  the invoices that are paid as a whole, by id
 * @return array  invoice id => the row with that part as its open sums
 */
function erp_credit_paid_parts($sales, $orders, $paid_ids)
{
    $shared = erp_overdue_shared_orders($orders);
    $open = $shared ? array_column(erp_overdue_unpaid_documents($sales, $orders), 'open', 'id') : array();
    $parts = array();

    foreach ($shared ? $sales : array() as $row) {
        $id = (int) $row['id'];
        $off = (int) $row['open'] - (int) ($open[$id] ?? 0);

        if (isset($shared[$id]) && !isset($paid_ids[$id]) && ($off > 0)) {
            $part = $off / (int) $row['open'];
            $parts[$id] = array(
                'open' => $off,
                'open_base' => (int) round((int) $row['open_base'] * $part),
                'open_ledger' => (int) round((int) ($row['open_ledger'] ?? $row['open_base']) * $part),
            ) + $row;
        }
    }

    return $parts;
}

/**
 * The money an account holds that no document has taken
 * (erp_storefront_unallocated()), without what may be the receipt of a paid
 * order's open invoice: the same money frees the limit once, not for a paid
 * order without an invoice too.
 *
 * @param int $account_id
 * @return array  currency => amount, amount_base
 */
function erp_credit_unallocated($account_id)
{
    $account_id = (int) $account_id;
    $read = erp_credit_paid_read(erp_credit_paid_accounts(array($account_id)));

    return isset($read[$account_id])
        ? erp_credit_unallocated_left($read[$account_id]['paid'], $read[$account_id]['held'])
        : erp_storefront_unallocated($account_id);
}

/**
 * What the open invoices of paid orders leave of the money held, each in its
 * own currency. Pure.
 *
 * @param array $paid  erp_aging_invoices() rows
 * @param array $held  currency => amount, amount_base
 * @return array  held, less that
 */
function erp_credit_unallocated_left($paid, $held)
{
    foreach ($paid as $row) {
        $code = erp_fx_money_currency($row);
        $amount = (int) ($held[$code]['amount'] ?? 0);
        $taken = min($amount, (int) $row['open']);

        if ($taken > 0) {
            $held[$code]['amount_base'] -= (int) round((int) $held[$code]['amount_base'] * ($taken / $amount));
            $held[$code]['amount'] = $amount - $taken;
        }
    }

    return $held;
}

/**
 * What an invoice about to be issued adds to what the limit weighs. The
 * invoice of a paid order adds only as much as the money on the account
 * comes to, up to its total: that may be its receipt and is in the balance
 * already.
 *
 * @param array $invoice     account_id, order_id, currency
 * @param int   $total       its total, minor units of its currency
 * @param int   $total_base  kurus, base currency
 * @return int  kurus, base currency
 */
function erp_credit_adding($invoice, $total, $total_base)
{
    $order_id = erp_invoice_one_order($invoice);

    if (($order_id <= 0) || !function_exists('erp_storefront_paid_ids') || !pg_schema_has('orders', 'paid_at')
        || !erp_storefront_paid_ids(array(array('id' => 1, 'order_id' => $order_id)))) {
        return (int) $total_base;
    }

    return erp_storefront_paid_orders_held(
        array(array('currency' => (string) ($invoice['currency'] ?? ''), 'amount' => (int) $total, 'base' => (int) $total_base)),
        erp_credit_unallocated((int) $invoice['account_id'])
    );
}
