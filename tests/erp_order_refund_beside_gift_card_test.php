<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests: the refund step of an order paid partly by gift card. The invoice
 * carries the whole sale, the receipts the payment money alone, so what the
 * cards still pay of the goods kept is not taken off the money.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
    exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

// What erp_order_flow_money() owes for a sale of 600.00: cases of the invoice's
// gift card part, the money received, what the return invoices credit, what of
// the card part a return gave back, what the till paid back, the invoice's
// status and what the cards gave in the order's currency.
function erp_beside_gift_card_owed(array $cases)
{
    if (!extension_loaded('pdo_sqlite')) {
        return null;
    }

    return pg_test_php_run('$cases = ' . var_export($cases, true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
require $pg_dir . '/../tests/helpers/sqlite.php';
$pdo = pg_test_sqlite(array('GREATEST' => 'max', 'LEAST' => 'min'));
function db_value($sql) { return $GLOBALS['pdo']->query($sql)->fetchColumn(); }
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function pg_schema_has($table, $column = '') { return $table !== 'orders'; }
function escape($text) { return $text; }
function erp_overdue_column_exists() { return true; }
function erp_base_currency() { return 'USD'; }
function erp_store_credit_posted() { return array('amount' => 0, 'base' => 0); }
function erp_held_deposit_position() { return 0; }
// The invoice is of one order.
function erp_invoice_order_share($invoice, $order_id) { return null; }
function erp_invoice_returned_total() { return $GLOBALS['case'][2]; }
function erp_order_flow_money_currency($invoice) { return $invoice['currency']; }
function erp_fx_day_rate() { return 1.0; }
function erp_fx_money_sum($rows) { return array('amount' => array_sum(array_column($rows, 'amount')), 'slack' => 0); }
function pg_refund_elsewhere_gone() { return array('takes' => array()); }
function erp_order_exchange_owed_off() { return 0; }
function erp_order_exchange_given() { return 0; }
function erp_order_exchange_guess_off() { return 0; }
function pg_order_return_paid() { return 0; }
function erp_order_money_rows() {
    $row = function ($amount) { return $amount ? array(array('amount' => $amount, 'amount_base' => $amount, 'currency' => 'USD')) : array(); };
    return array('receipts' => $row($GLOBALS['case'][1]), 'refunds' => $row($GLOBALS['case'][4]));
}
foreach (array(
    '/includes/erp/order_flow.php' => 'erp_order_flow_money|erp_order_flow_money_count|erp_order_flow_money_worth|erp_order_flow_guessed_owed',
    '/includes/fn/ecommerce.php' => 'pg_order_gift_card_redeemed_sql|pg_order_gift_card_rest_sql|pg_order_gift_card_came_sql|pg_order_gift_card_owed_sql|pg_order_gift_card_owed_amount|pg_order_gift_card_owed',
) as $file => $names) {
    preg_match_all('/^function (?:' . $names . ')\(.*?^\}/ms', str_replace("\r", '', file_get_contents($pg_dir . $file)), $found);
    foreach ($found[0] as $body) { eval(preg_replace('/^\s*require_once.*$/m', '', $body)); }
}
$pdo->exec("CREATE TABLE applied_gift_cards (order_id INT, amount INT, gift_card_id INT)");
$pdo->exec("CREATE TABLE order_refunds (order_id INT, amount_cents INT, refund_type TEXT, notes TEXT DEFAULT NULL)");
$pdo->exec("CREATE TABLE erp_account_transactions (account_id INT, direction TEXT, amount INT, amount_base INT, currency TEXT, kind TEXT)");
foreach ($cases as $name => $case) {
    $pdo->exec("DELETE FROM applied_gift_cards"); $pdo->exec("DELETE FROM order_refunds");
    $pdo->exec("INSERT INTO applied_gift_cards VALUES (9, " . (int) ($case[6] ?? $case[0]) . ", 1), (10, 7700, 2)");
    if ($case[3]) { $pdo->exec("INSERT INTO order_refunds (order_id, amount_cents, refund_type) VALUES (9, {$case[3]}, 'return_gift_card')"); }
    $out[$name] = erp_order_flow_money(array('id' => 9), array('id' => 5, 'account_id' => 1, 'status' => $case[5] ?? 'paid', 'currency' => 'USD',
        'exchange_rate' => 1, 'grand_total' => 60000, 'grand_total_base' => 60000, 'gift_card_total' => $case[0]))['owed'];
}
echo json_encode($out);
PHP
    );
}

function erp_beside_gift_card_check(array $cases, array $expected)
{
    $run = erp_beside_gift_card_owed($cases);

    if ($run === null) {
        pg_assert_true(true, 'no SQLite, or PHP cannot be started again here');

        return;
    }

    pg_assert_same($expected, $run);
}

function test_a_return_of_an_order_paid_partly_by_gift_card_offers_its_payment_money()
{
    erp_beside_gift_card_check(array(
        'one of three back'          => array(30000, 30000, 20000, 0, 0),
        'two back, 100.00 to a card' => array(30000, 30000, 40000, 10000, 0),
        'more than the money'        => array(45000, 15000, 20000, 5000, 0),
        'a small card'               => array(10000, 50000, 20000, 0, 0),
        'all back'                   => array(30000, 30000, 60000, 30000, 0),
        'the till paid it back'      => array(30000, 30000, 20000, 0, 20000),
    ), array(
        'one of three back'          => 20000,
        'two back, 100.00 to a card' => 30000,
        'more than the money'        => 15000,
        'a small card'               => 20000,
        'all back'                   => 30000,
        'the till paid it back'      => 0,
    ));
}

function test_goods_kept_that_no_money_paid_yet_are_still_taken_off()
{
    erp_beside_gift_card_check(array(
        'no money came in'        => array(30000, 0, 40000, 10000, 0),
        '100.00 of 300.00, one'   => array(30000, 10000, 20000, 0, 0),
        '100.00 of 300.00, two'   => array(30000, 10000, 40000, 10000, 0),
        '200.00 of 300.00, one'   => array(30000, 20000, 20000, 0, 0),
        'nothing back'            => array(30000, 30000, 0, 0, 0),
    ), array(
        'no money came in'        => 0,
        '100.00 of 300.00, one'   => 0,
        '100.00 of 300.00, two'   => 10000,
        '200.00 of 300.00, one'   => 10000,
        'nothing back'            => 0,
    ));
}

function test_the_card_part_leaves_other_orders_and_cancelled_invoices_as_they_were()
{
    erp_beside_gift_card_check(array(
        'no gift card'         => array(0, 60000, 20000, 0, 0),
        'a cancelled invoice'  => array(30000, 30000, 0, 0, 0, 'cancelled'),
        'cards in another currency, half given back' => array(30000, 30000, 45000, 7500, 0, 'paid', 15000),
    ), array(
        'no gift card'         => 20000,
        'a cancelled invoice'  => 30000,
        'cards in another currency, half given back' => 30000,
    ));
}
