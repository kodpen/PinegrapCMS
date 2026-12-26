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
require $pg_dir . '/includes/erp/order_exchange_money.php';
foreach (array(
    "CREATE TABLE orders (id INT, follows_order_id INT, follows_kind TEXT, order_date INT)", "INSERT INTO orders VALUES (5, 0, '', 100), (6, 5, 'exchange', 200)",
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
