<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a refund of the part a gift card paid on the order's documents
 * card (includes/erp/order_flow.php): the card asks for the return invoice as
 * it does after a refund of payment money.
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

// The order's row as erp_order_flow_state() reads it, on SQLite: order 9 with
// $amount of payment money refunded and the given order_refunds rows. Answers
// what was given back and the "Return or cancellation" step of an invoice of
// 73.50 of which $returned is credited already.
function erp_gift_card_refund_run($amount, array $rows, $returned)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	return pg_test_php_run('$amount = ' . (int) $amount . '; $rows = ' . var_export($rows, true) . '; $returned = ' . (int) $returned . ";\n" . <<<'PHP'
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE orders (id INTEGER, status TEXT, refunded_amount INTEGER)");
$pdo->exec("CREATE TABLE order_refunds (order_id INTEGER, amount_cents INTEGER, refund_type TEXT)");
$pdo->exec("INSERT INTO orders VALUES (9, 'complete', $amount), (10, 'complete', 0)");
$pdo->exec("INSERT INTO order_refunds VALUES (10, 500, 'return_gift_card')");
foreach ($rows as $row) { $pdo->exec("INSERT INTO order_refunds VALUES (9, {$row[0]}, '{$row[1]}')"); }
function lang($text) { return is_array($text) ? $text['string'] . '|' . implode('|', $text['vars']) : $text; }
function pg_schema_has() { return true; }
function erp_lock_refusal($date) { return ''; }
// The invoice is of one order.
function erp_invoice_order_share($invoice, $order_id) { return null; }
function erp_invoice_returned_total($id) { return $GLOBALS['returned']; }
function erp_invoice_returns($id) { return $GLOBALS['returned'] ? array(array('id' => 6, 'full_number' => 'R-6')) : array(); }
function erp_money_out_currency($amount, $code) { return $code . ' ' . $amount; }
$flow = file_get_contents($pg_dir . '/includes/erp/order_flow.php');
preg_match_all('/^function (\w+)\(.*?^\}/ms', $flow, $all);
foreach ($all[0] as $i => $body) {
	if ($all[1][$i] === 'erp_order_flow_money') { $body = "function erp_order_flow_money() { return array('refunds' => array(), 'receipts' => array(), 'owed' => 0, 'in' => 0, 'currency' => 'CAD', 'guessed' => false); }"; }
	if ($all[1][$i] === 'erp_order_flow_refund_uncovered') { $body = 'function erp_order_flow_refund_uncovered($order_id, $refunded, $returned) { return max(0, $refunded - $returned); }'; }
	eval($body);
}
$order = $pdo->query("SELECT id, status, refunded_amount, " . erp_order_flow_gift_refunded_sql(true) . " AS refunded_gift_card FROM orders WHERE id = 9")->fetch(PDO::FETCH_ASSOC);
$steps = erp_order_flow_reverse_steps($order, array('id' => 5, 'full_number' => 'A-5', 'issue_date' => '2026-12-28', 'status' => 'paid', 'currency' => 'CAD', 'grand_total' => 7350, 'edoc_status' => 'none'), array(), '');
echo json_encode(array(erp_order_flow_refunded($order), $steps['reverse']['state'], $steps['reverse']['goto']['url'] ?? '', $steps['reverse']['reason']));
PHP
	);
}

function erp_gift_card_refund_check(array $expected, $amount, array $rows, $returned, $label)
{
	$run = erp_gift_card_refund_run($amount, $rows, $returned);

	if ($run === null) {
		pg_assert_true(true, 'no SQLite, or PHP cannot be started again here');
		return;
	}

	pg_assert_same($expected, $run, $label);
}

function test_erp_gift_card_refund_asks_for_the_return_invoice()
{
	$url = 'add_erp_return.php?invoice_id=5&back_order=9';
	$text = '{var:1} was refunded, and return invoices cover {var:2}. Choose the lines that came back.|CAD 3675|CAD 0';

	erp_gift_card_refund_check(array(3675, 'ready', $url, $text), 0, array(array(3675, 'return_gift_card')), 0, 'paid by gift card alone');
	erp_gift_card_refund_check(array(3675, 'ready', $url, $text), 2350, array(array(2350, 'return_credit'), array(1325, 'return_gift_card')), 0, 'paid by gift card in part: the whole amount is named');
}

function test_erp_gift_card_refund_is_covered_by_its_return_invoice()
{
	erp_gift_card_refund_check(array(3675, 'done', '', ''), 0, array(array(3675, 'return_gift_card')), 3675, 'by gift card alone');
	erp_gift_card_refund_check(array(3675, 'done', '', ''), 2350, array(array(1325, 'return_gift_card')), 3675, 'in part');
}

// Without this the steps are not on the card at all.
function test_erp_gift_card_refund_brings_the_steps_onto_the_card()
{
	$flow = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php');
	$at = (int) strpos($flow, '// ---------------------------------------------- cancellation, refunds');
	$gate = substr($flow, $at, 620);

	pg_assert_contains('$refunded = erp_order_flow_refunded($order);', $gate, 'what the gate reads');
	pg_assert_contains('($cancelled || ($refunded > 0))', $gate, 'the gate');
}

function test_erp_gift_card_refund_expression_without_the_refunds_table()
{
	$run = pg_test_php_run(<<<'PHP'
preg_match('/^function erp_order_flow_gift_refunded_sql\(.*?^\}/ms', file_get_contents($pg_dir . '/includes/erp/order_flow.php'), $m);
eval($m[0]);
echo json_encode(erp_order_flow_gift_refunded_sql(false));
PHP
	);

	pg_assert_same('0', $run, 'nothing is read');
}
