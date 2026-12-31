<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests: the refund step of an order whose return paid an exchange order.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
    exit;
}

defined('PG_ERP_ENTRY') || define('PG_ERP_ENTRY', true);
require_once PG_FUNCTIONS_DIR . '/includes/erp/order_exchange_money.php';

// Two lines of 120.00, both sent back: one refunded, one exchanged.
function test_the_exchanged_part_of_a_first_order_is_not_owed_back()
{
    $owed = 24000 - 0 - 12000 - erp_order_exchange_shift(12000, 0, 0, 0, 24000, 12000, false);
    pg_assert_same(0, $owed, 'the refunded line went back, the exchanged line paid the new order');
}

function test_a_refund_still_owed_is_not_hidden_while_the_exchange_has_no_return_invoice()
{
    // The invoice gave back the refunded line alone, 120.00 is still its worth.
    $owed = 24000 - 12000 - 0 - erp_order_exchange_shift(12000, 0, 0, 0, 12000, 12000, false);
    pg_assert_same(12000, $owed);
}

function test_a_receipt_moved_to_the_new_invoice_is_not_taken_off_twice()
{
    pg_assert_same(0, erp_order_exchange_shift(12000, 12000, 0, 0, 12000, 0, false), 'the first order');
    pg_assert_same(0, erp_order_exchange_shift(0, 0, 12000, 12000, 0, 0, false), 'the exchange order');
}

function test_the_exchange_order_counts_what_the_return_paid()
{
    // 12.00 came in for a total of 132.00, all of it returned.
    pg_assert_same(13200, 1200 - 0 - erp_order_exchange_shift(0, 0, 12000, 0, 13200, 0, false));
}

function test_a_cancelled_exchange_order_gives_the_money_back_to_the_first_order()
{
    // The receipt still stands on the exchange order's returned invoice.
    pg_assert_same(12000, 0 - erp_order_exchange_shift(0, 12000, 0, 0, 12000, 0, false), 'the first order owes it');
    pg_assert_same(1200, 13200 - erp_order_exchange_shift(0, 0, 0, 12000, 13200, 0, false), 'the exchange order owes the difference alone');
}

function test_a_cancelled_invoice_is_worth_nothing_so_the_whole_part_counts()
{
    pg_assert_same(12000, erp_order_exchange_shift(12000, 0, 0, 0, 0, 0, true));
}

// First order 5 with invoice 1, its exchange order 6 (made at 200) with
// invoice 2. The first order's receipt is ledger row 10, the difference 11.
function test_the_first_order_s_receipts_are_known_on_the_new_invoice()
{
    require_once(__DIR__ . '/helpers/php_run.php');
    $run = !extension_loaded('pdo_sqlite') ? null : pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
function db_value($sql) { return $GLOBALS['pdo']->query($sql)->fetchColumn(); }
function db_values($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function pg_schema_has($table, $column = '') { return $table === 'erp_invoice_items'; }
require $pg_dir . '/includes/erp/order_exchange_money.php';
foreach (array(
    "CREATE TABLE orders (id INT, follows_order_id INT, follows_kind TEXT, order_date INT)", "INSERT INTO orders VALUES (5, 0, '', 100), (6, 5, 'exchange', 200)",
    "CREATE TABLE erp_invoice_items (invoice_id INT, order_id INT, line_no INT)",
    "CREATE TABLE erp_invoices (id INT, order_id INT, doc_type TEXT, status TEXT)", "INSERT INTO erp_invoices VALUES (1, 5, 'invoice', 'issued'), (2, 6, 'invoice', 'paid')",
    "CREATE TABLE erp_cash_transactions (id INT, order_id INT)", "INSERT INTO erp_cash_transactions VALUES (20, 5), (21, 6)",
    "CREATE TABLE erp_account_transactions (id INT, doc_type TEXT, doc_id INT, created_at INT)", "INSERT INTO erp_account_transactions VALUES (10, 'collection', 20, 300), (11, 'collection', 21, 300)",
    "CREATE TABLE erp_settlements (id INTEGER PRIMARY KEY, invoice_id INT, account_txn_id INT, amount INT, amount_base INT, doc_date TEXT, created_at INT)",
    "INSERT INTO erp_settlements (invoice_id, account_txn_id, amount, amount_base) VALUES (1, 10, 12000, 12000), (1, 10, -12000, -12000), (2, 10, 12000, 12000), (2, 11, 1200, 1200)",
) as $sql) { $pdo->exec($sql); }
$out['tied'] = array(erp_order_exchange_moved(5), erp_order_exchange_moved(5, 6), erp_order_exchange_moved(5, 7));
$pdo->exec("UPDATE erp_cash_transactions SET order_id = 0 WHERE id = 20");
$out['taken_back'] = erp_order_exchange_moved(5);
$pdo->exec("DELETE FROM erp_settlements WHERE invoice_id = 1");
$out['no_trace'] = erp_order_exchange_moved(5);
$pdo->exec("UPDATE erp_account_transactions SET created_at = 150 WHERE id = 10");
$out['filed_before'] = erp_order_exchange_moved(5);
$pdo->exec("INSERT INTO erp_settlements (invoice_id, account_txn_id, amount, amount_base) VALUES (2, 10, -12000, -12000)");
$out['off_again'] = erp_order_exchange_moved(5);
echo json_encode($out);
PHP
    );

    if ($run === null) {
        pg_assert_true(true, 'PHP cannot be started again here');

        return;
    }

    pg_assert_same(array(12000, 12000, 0), $run['tied'], 'the receipt filed for the first order, never the difference');
    pg_assert_same(12000, $run['taken_back'], 'typed by hand and taken whole off the first invoice');
    pg_assert_same(array(0, 12000), array($run['no_trace'], $run['filed_before']), 'its allocation removed without a trace: known by its day');
    pg_assert_same(0, $run['off_again']);
}

// A return of 454.54 paid the exchange order, whole or in part; the account's
// credit is read as the order's own money up to its total less this.
function test_the_credit_a_return_paid_is_not_read_as_the_exchange_order_s_money()
{
    pg_assert_same(0, 45454 - erp_order_exchange_guess_shift(45454, 0, 0, 0, 0), 'cheaper or equal: the first order offers it');
    pg_assert_same(6000, 51454 - erp_order_exchange_guess_shift(45454, 0, 0, 0, 0), 'dearer: the difference its buyer paid');
    pg_assert_same(0, 51454 - erp_order_exchange_guess_shift(45454, 0, 6000, 0, 0), 'dearer, the difference never paid');
    pg_assert_same(0, 45454 - erp_order_exchange_guess_shift(45454, 45454, 0, 45454, 0), 'its goods were exchanged once more');
    pg_assert_same(0, erp_order_exchange_guess_shift(0, 0, 0, 0, 0), 'an order without an exchange');
}

function test_money_paid_out_on_the_exchange_order_is_not_owed_on_the_first_again()
{
    pg_assert_same(20000, erp_order_exchange_given_part(26000, 6000, 6000, 20000, 0), 'the difference is its own');
    pg_assert_same(0, erp_order_exchange_given_part(6000, 6000, 6000, 20000, 0));
    pg_assert_same(0, erp_order_exchange_given_part(6000, 0, 6000, 20000, 0), 'the difference paid with no receipt');
    pg_assert_same(10000, erp_order_exchange_given_part(10000, 0, 0, 20000, 0), 'a part of it');
    pg_assert_same(5000, erp_order_exchange_given_part(15000, 0, 0, 15000, 10000), 'the order counts 100.00 of it already');
    pg_assert_same(20000, erp_order_exchange_given_part(90000, 0, 0, 20000, 0), 'never more than the return paid');
}

// First order 5 (600.00), its cancelled exchange order 6 (260.00, of which a
// return paid 200.00), a plain order 7: each with a cancelled invoice and no
// receipt, on one account that holds 460.00 of credit.
function test_a_cancelled_exchange_order_does_not_offer_the_first_order_s_refund()
{
    require_once(__DIR__ . '/helpers/php_run.php');
    $run = !extension_loaded('pdo_sqlite') ? null : pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
require $pg_dir . '/../tests/helpers/sqlite.php';
$pdo = pg_test_sqlite(array('GREATEST' => 'max', 'LEAST' => 'min'));
function db_value($sql) { return $GLOBALS['pdo']->query($sql)->fetchColumn(); }
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_values($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function pg_schema_has($table, $column = '') { return $table === 'orders'; }
function escape($text) { return $text; }
function erp_overdue_column_exists() { return true; }
function erp_base_currency() { return 'USD'; }
function erp_store_credit_posted() { return array('amount' => 0, 'base' => 0); }
function erp_held_deposit_position() { return 0; }
// The invoice is of one order.
function erp_invoice_order_share($invoice, $order_id) { return null; }
function erp_invoice_returned_total() { return 0; }
function erp_fx_day_rate() { return 1.0; }
function erp_fx_money_sum($rows) { return array('amount' => array_sum(array_column($rows, 'amount'))); }
function erp_order_money_own_rows($invoice, $order_id) { return erp_order_money_rows($invoice, $order_id); }
function erp_order_money_rows($invoice, $order_id) { return array('receipts' => array(), 'refunds' => $GLOBALS['paid_out'][$order_id] ?? array()); }
$source = file_get_contents($pg_dir . '/includes/erp/order_flow.php');
foreach (array('erp_order_flow_money', 'erp_order_flow_guessed_owed') as $name) {
    $from = strpos($source, 'function ' . $name . '(');
    eval(substr($source, $from, strpos($source, "\n}\n", $from) + 3 - $from));
}
function erp_order_flow_money_currency($invoice) { return $invoice['currency']; }
function erp_order_flow_money_count($receipts, $refunds, $worth, $settled) { return array('in' => array_sum(array_column($receipts, 'amount')), 'owed' => -$settled, 'currency' => 'USD'); }
function erp_order_flow_invoice_row($order) { return $GLOBALS['invoice']((int) $order['id']); }
require $pg_dir . '/includes/fn/refund_money_elsewhere.php';
foreach (array(
    "CREATE TABLE orders (id INT, follows_order_id INT, follows_kind TEXT, order_date INT, status TEXT, total INT, return_paid INT, gift_card_short INT, refunded_amount INT)",
    "INSERT INTO orders VALUES (5, 0, '', 100, 'cancelled', 60000, 0, 0, 0), (6, 5, 'exchange', 200, 'cancelled', 26000, 20000, 0, 0), (7, 0, '', 300, 'cancelled', 26000, 0, 0, 0)",
    "CREATE TABLE erp_invoices (id INT, order_id INT, doc_type TEXT, status TEXT)",
    "CREATE TABLE erp_cash_transactions (id INT, order_id INT)",
    "CREATE TABLE erp_settlements (id INT, invoice_id INT, account_txn_id INT, amount INT, amount_base INT, doc_date TEXT, created_at INT)",
    "CREATE TABLE erp_account_transactions (id INT, account_id INT, direction TEXT, amount INT, amount_base INT, currency TEXT, kind TEXT, doc_type TEXT, doc_id INT, created_at INT)",
    "INSERT INTO erp_account_transactions VALUES (1, 9, 'credit', 46000, 46000, 'USD', 'collection', '', 0, 0)",
) as $sql) { $pdo->exec($sql); }
$invoice = function ($order_id, $currency = 'USD', $rate = 1) {
    $total = (int) db_value('SELECT total FROM orders WHERE id = ' . $order_id);
    return array('id' => $order_id, 'order_id' => $order_id, 'account_id' => 9, 'status' => 'cancelled', 'doc_type' => 'invoice',
        'currency' => $currency, 'exchange_rate' => $rate, 'grand_total' => $total, 'grand_total_base' => $total * $rate);
};
$owed = function ($order_id, $currency = 'USD', $rate = 1) use ($invoice) { return erp_order_flow_money(array('id' => $order_id), $invoice($order_id, $currency, $rate))['owed']; };
$out['dearer'] = $owed(6);
$out['return_paid'] = array(erp_order_flow_money(array('id' => 6), $invoice(6))['return_paid'], erp_order_flow_money(array('id' => 7), $invoice(7))['return_paid']);
$out['rate'] = $owed(6, 'EUR', 2);
$out['plain'] = $owed(7);
$pdo->exec("UPDATE orders SET gift_card_short = 6000 WHERE id = 6");
$out['unpaid'] = $owed(6);
$pdo->exec("UPDATE orders SET total = 20000, gift_card_short = 0 WHERE id = 6");
$out['equal'] = $owed(6);
$out['given_none'] = erp_order_exchange_given(5);
$paid_out = array(6 => array(array('amount' => 15000)));
$out['given'] = erp_order_exchange_given(5);
echo json_encode($out);
PHP
    );

    if ($run === null) {
        pg_assert_true(true, 'PHP cannot be started again here');

        return;
    }

    pg_assert_same(6000, $run['dearer'], 'the difference alone');
    pg_assert_same(array(20000, 0), $run['return_paid'], 'the card says that a return paid it');
    pg_assert_same(12000, $run['rate'], 'the same share of an invoice in another currency');
    pg_assert_same(26000, $run['plain'], 'an order no return paid is offered as before');
    pg_assert_same(array(0, 0), array($run['unpaid'], $run['equal']), 'a return paid all that was paid');
    pg_assert_same(array(0, 15000), array($run['given_none'], $run['given']), 'what the till paid out on it is off the first order');
}
