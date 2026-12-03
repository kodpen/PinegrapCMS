<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The showcase seed's ERP section: two tills, the invoices of the last
 * weeks' seeded orders with the money most of them were paid with, and two
 * months of expenses. Everything is written through the module's own
 * functions, so the ledgers, balances and the audit trail agree.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('SC_TAG')) {
    exit;
}

/**
 * A till by its name, opened when it is not there yet.
 *
 * @param string $name
 * @param string $kind     cash, bank, pos or credit_card
 * @param string $currency
 * @param int    $opening  minor units
 * @return int
 */
function sc_erp_till($name, $kind, $currency, $opening)
{
    $id = (int) db_value("SELECT id FROM erp_cash_accounts WHERE name = '" . e($name) . "' LIMIT 1");

    if ($id > 0) {
        return $id;
    }

    $id = sc_insert('erp_cash_accounts', array(
        'name'            => $name,
        'kind'            => $kind,
        'currency'        => $currency,
        'bank_name'       => ($kind === 'bank') ? 'Harbour Bank' : '',
        'opening_balance' => (int) $opening,
        'is_active'       => 1,
        'created_at'      => time(),
        'updated_at'      => time(),
    ));

    erp_cash_refresh_balance($id);

    return $id;
}

function sc_section_erp()
{
    require_once PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php';

    $admin = sc_admin_id();
    $currency = erp_base_currency();
    $today = date('Y-m-d');

    $bank = sc_erp_till('Main bank account', 'bank', $currency, 1250000);
    $cash = sc_erp_till('Office cash', 'cash', $currency, 90000);
    $card = sc_erp_till('Card terminal', 'pos', $currency, 0);

    // Invoices for the complete orders of the last six weeks, oldest first so
    // the numbers follow the dates; nine in ten are paid a day or two later.
    $orders = db_items("SELECT id, order_date, payment_method FROM orders
        WHERE (custom_field_1 = '" . SC_TAG . "') AND (status = 'complete') AND (order_date > " . (time() - 42 * 86400) . ")
        ORDER BY order_date");

    $invoiced = 0;
    $paid = 0;

    foreach ($orders as $order) {
        $date = date('Y-m-d', (int) $order['order_date']);

        $result = erp_invoice_from_order((int) $order['id'], array('created_by' => $admin, 'issue_date' => $date));

        if (empty($result['success'])) {
            sc_say('  order ' . $order['id'] . ' not invoiced: ' . $result['error']);
            continue;
        }

        $invoiced++;

        $invoice = db_item("SELECT id, account_id, grand_total, due_date FROM erp_invoices WHERE id = " . (int) $result['invoice_id']);

        // The newest stay open and a few older ones run late, so the
        // receivables and their ages have something to show.
        $age = (int) floor((time() - (int) $order['order_date']) / 86400);

        if (($age < 1) || sc_chance(6)) {
            continue;
        }

        $offline = ((string) $order['payment_method'] === 'Offline Payment');
        $pay_date = date('Y-m-d', min(time(), (int) $order['order_date'] + 86400 * mt_rand(0, 2)));

        $receipt = erp_post_receipt(array(
            'direction'       => 'collection',
            'account_id'      => (int) $invoice['account_id'],
            'cash_account_id' => $offline ? $bank : $card,
            'amount'          => (int) $invoice['grand_total'],
            'doc_date'        => $pay_date,
            'currency'        => $currency,
            'payment_method'  => $offline ? 'transfer' : 'card',
            'description'     => 'Payment for ' . $result['full_number'],
            'created_by'      => $admin,
            'invoice_id'      => (int) $invoice['id'],
        ));

        if (empty($receipt['success'])) {
            sc_say('  invoice ' . $result['full_number'] . ' not paid: ' . $receipt['error']);
            continue;
        }

        $paid++;
    }

    sc_say('  ' . $invoiced . ' invoices, ' . $paid . ' paid');

    // Expenses: the category by its place in the starting list, days back,
    // supplier, what it was, the amount with tax, and whether it is paid.
    $categories = erp_expense_categories(true);
    $expenses = array(
        array(0, 33, 'Quayside Properties', 'Studio rent, November', 185000, true),
        array(0, 3, 'Quayside Properties', 'Studio rent, December', 185000, false),
        array(1, 27, 'Northgrid Energy', 'Electricity, October and November', 21840, true),
        array(2, 24, 'Fibreline', 'Internet and phones', 8900, true),
        array(3, 30, 'Pixelbench', 'Design tools, yearly plan', 59900, true),
        array(3, 12, 'Mailwright', 'Newsletter service', 4900, true),
        array(7, 21, 'Swift Parcel', 'Courier account, November', 64250, true),
        array(7, 2, 'Swift Parcel', 'Courier account, first days of December', 18730, false),
        array(8, 18, 'Brightside Ads', 'Autumn campaign', 120000, true),
        array(8, 6, 'Brightside Ads', 'Winter sale, first week', 48000, false),
        array(6, 15, 'Paperhouse', 'Packing paper and labels', 13560, true),
        array(10, 9, 'Ledger & Lane', 'Bookkeeping, November', 45000, true),
        array(4, 13, 'City Rail', 'Trip to the photo studio', 7420, true),
        array(5, 8, 'The Corner Table', 'Team lunch after the shoot', 16800, true),
        array(11, 5, 'Fixwell', 'Label printer repair', 9500, true),
        array(12, 1, 'Harbour Bank', 'Card terminal fees, November', 31240, true),
    );

    $written = 0;

    foreach ($expenses as $expense) {
        if (!isset($categories[$expense[0]])) {
            continue;
        }

        $date = date('Y-m-d', time() - 86400 * $expense[1]);

        $result = erp_expense_save(array(
            'expense_date'    => $date,
            'category_id'     => (int) $categories[$expense[0]]['id'],
            'supplier'        => $expense[2],
            'document_no'     => 'R-' . (4100 + $written * 7),
            'description'     => $expense[3],
            'currency'        => $currency,
            'amount'          => $expense[4],
            'includes_tax'    => true,
            'tax_rate'        => 20,
            'tax_deductible'  => true,
            'due_date'        => $expense[5] ? $date : date('Y-m-d', time() + 86400 * 10),
            'pay'             => $expense[5],
            'cash_account_id' => ($expense[4] < 20000) ? $cash : $bank,
            'payment_method'  => ($expense[4] < 20000) ? 'cash' : 'transfer',
            'paid_date'       => $date,
        ), $admin);

        if (empty($result['success'])) {
            sc_say('  expense "' . $expense[3] . '" not written: ' . $result['error']);
            continue;
        }

        $written++;
    }

    sc_say('  ' . $written . ' expenses');

    // The day's takings moved from the terminal to the bank.
    $moved = (int) db_value("SELECT balance FROM erp_cash_accounts WHERE id = " . $card);

    if ($moved > 200000) {
        $transfer = erp_post_transfer(array(
            'from_id'     => $card,
            'to_id'       => $bank,
            'amount'               => $moved - 150000,
            'doc_date'             => $today,
            'description'          => 'Card takings to the bank',
            'created_by'           => $admin,
        ));

        if (empty($transfer['success'])) {
            sc_say('  transfer not written: ' . ($transfer['error'] ?? ''));
        }
    }

    return true;
}
