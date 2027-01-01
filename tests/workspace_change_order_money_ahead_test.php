<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the question before a chain of changes says of the money of
 * an order it cancels (includes/workspace/change_order_money_ahead.php): the
 * sum the cancellation owes, never the order's total, and who sends it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * Runs $script over the store's own plan, sums and sentences. Stand-ins are
 * the order's row ($order), what the books say came in ($came, null for
 * nothing named), the cards' part ($cards), what a till paid back ($sent), an
 * open refund attempt ($attempt) and money that pays another invoice
 * ($elsewhere).
 *
 * @param string $script ends with a return
 * @return mixed
 */
function workspace_change_order_money_ahead_test_run($script)
{
	$file = tempnam(sys_get_temp_dir(), 'pgwoma');
	$source = preg_replace('/^\s*require_once\(PG_FUNCTIONS_DIR[^\n]*\n/m', '', substr(pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_money_ahead.php'), 5));
	$real = '';
	require_once PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_paid_back.php';

	foreach (array('pg_order_refund_left', 'pg_order_cancel_paid_back', 'pg_order_cancel_plan_paid_back', 'pg_order_cancel_settle', 'pg_order_cancel_payment_plan', 'pg_order_cancel_plan_kept', 'pg_order_money_kept', 'pg_order_cancel_refund_owed', 'pg_order_cancel_effects',
		'pg_payment_provider_cancel_effects', 'pg_order_cancel_parts_lines', 'pg_refund_elsewhere_asks') as $name) {
		$real .= preg_replace('/^\s*require_once\(PG_FUNCTIONS_DIR[^\n]*\n/m', '', pg_test_function_source($name)) . "\n";
	}

	file_put_contents($file, "<?php\ndefine('PG_FUNCTIONS_DIR', '');\ndefine('ECOMMERCE_ORDER_CANCEL_AUTO_REFUND', true);\n" . <<<'STUBS'
error_reporting(E_ALL);
set_error_handler(function ($level, $text, $file, $line) { echo $text . ' at ' . $line . "\n"; exit(1); });
function lang($text) { if (!is_array($text)) { return $text; } $out = $text['string']; foreach ((array) ($text['vars'] ?? array()) as $i => $var) { $out = str_replace('{var:' . ($i + 1) . '}', $var, $out); } return $out; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function db_item($sql) { return $GLOBALS['order']; }
function pg_order_cancel_row($id) { return $GLOBALS['order']; }
function pg_payment_cancel_driver($order) { return ((string) $order['transaction_id'] !== '') ? 'stand_in' : ''; }
function pg_order_money_asked($order) { return (int) $order['total']; }
function pg_order_exchanged_away($order) { return 0; }
function pg_order_card_uncharged($order) { return false; }
function pg_order_payment_may_pend($method, $transaction) { return false; }
function pg_order_cancel_received($order) { return $GLOBALS['came']; }
function pg_order_cancel_nothing_left($order) { return false; }
function pg_order_gift_card_owed($id) { return $GLOBALS['cards']; }
function pg_order_cancel_parts_of($order) { return array('gift_card' => $GLOBALS['cards'], 'store_credit' => 0, 'closed' => 0, 'provider' => 0); }
function pg_credit_refund_cancel_owed($order, $owed) { $sent = min($owed['payment'], $GLOBALS['sent']); return array('payment' => $owed['payment'] - $sent, 'sent' => $sent) + $owed; }
function pg_refund_attempt_open($id) { return $GLOBALS['attempt']; }
function pg_refund_attempt_held_text($order, $attempt) { return 'Attempt ' . $attempt['id'] . ' got no clear answer.'; }
function pg_refund_elsewhere($id, $amount) { return array('amount' => $GLOBALS['elsewhere']); }
function pg_order_refund_way($order) { return (string) $order['payment_method']; }
function pg_payment_provider_name($order) { return $GLOBALS['provider']; }
function ws_order_money_out($order, $cents) { return (($order['charged_currency'] === 'EUR') ? '€' : '$') . number_format($cents / 100, 2, '.', ''); }
$came = null; $cards = 0; $sent = 0; $attempt = null; $elsewhere = 0; $provider = '';
$order = array('id' => 7, 'status' => 'complete', 'payment_method' => 'Offline Payment', 'transaction_id' => '', 'total' => 12100, 'refunded_amount' => 0, 'paid_at' => 0, 'charged_currency' => '');
function step($position, $action, $fields, $over = array()) {
	$list = array();
	foreach ($fields as $name => $to) { $list[] = array('name' => $name, 'to' => $to); }
	return $over + array('record_type' => 'order', 'action' => $action, 'record_id' => 7, 'status' => 'pending', 'chain_position' => $position, 'fields' => json_encode($list));
}
function lines($rows, $at = 0) { return ws_order_money_ahead_lines($rows[$at], $rows); }
$cancel = step(2, 'update', array('status' => 'cancelled'));

STUBS
		. $real . $source . "\n\$out = (function () {\nglobal \$order, \$came, \$cards, \$sent, \$attempt, \$elsewhere, \$provider, \$cancel;\n" . $script . "\n})();\necho '@@' . json_encode(\$out);");
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $lines);
	unlink($file);
	$out = explode('@@', implode("\n", $lines), 2);
	pg_assert_true(isset($out[1]), 'the script ran: ' . $out[0]);

	return json_decode($out[1] ?? '', true);
}

// The window asked about $121.00 of a transfer that never came.
function test_order_money_ahead_names_no_money_where_none_came()
{
	$out = workspace_change_order_money_ahead_test_run('$transfer = lines(array($cancel)); $order["payment_method"] = ""; return array($transfer, lines(array($cancel)));');
	pg_assert_same(array(array(), array()), $out, 'an unpaid transfer, and a counter sale to be paid later');
}

function test_order_money_ahead_names_the_part_that_came()
{
	$out = workspace_change_order_money_ahead_test_run('$came = 5000; $transfer = lines(array($cancel));
$order["payment_method"] = ""; $came = 9000; $order["refunded_amount"] = 200; $counter = lines(array($cancel));
$order["charged_currency"] = "EUR"; return array($transfer, $counter, lines(array($cancel))[0]["amount"]);');
	pg_assert_same(array(array('amount' => '$50.00', 'where' => 'The payment will NOT be refunded automatically. Send the amount back to the customer by bank transfer.', 'with' => 0, 'instead' => 0)), $out[0]);
	pg_assert_same(array('$88.00', 'The payment will NOT be refunded automatically. Give the amount back to the customer.'), array($out[1][0]['amount'], $out[1][0]['where']));
	pg_assert_same('€88.00', $out[2], 'in the order\'s currency');
}

function test_order_money_ahead_tells_the_gift_card_part_apart()
{
	$card = '$order = array("payment_method" => "Credit/Debit Card", "transaction_id" => "t1", "paid_at" => 5, "total" => 9100) + $order; $cards = 3000; $provider = "A & B";';
	$out = workspace_change_order_money_ahead_test_run($card . '$order["refunded_amount"] = 2000; $part = lines(array($cancel));
$order["refunded_amount"] = 0; $whole = lines(array($cancel)); $order["refunded_amount"] = 9100; return array($part, $whole, lines(array($cancel)));');
	$by_hand = '$30.00 paid by gift card will NOT be returned automatically. Return it to the cards after the cancellation; the site log will name them.';
	pg_assert_same(array('$71.00', 'The payment will NOT be refunded automatically. Refund it on the provider\'s own screen (A & B). ' . $by_hand), array($out[0][0]['amount'], $out[0][0]['where']));
	pg_assert_same(array('$91.00', 'Back the way it was paid, where the payment service can send it. ' . $by_hand), array($out[1][0]['amount'], $out[1][0]['where']), 'the service is asked for a whole payment');
	pg_assert_same(array('', $by_hand), array($out[2][0]['amount'], $out[2][0]['where']), 'the card\'s part alone');
}

function test_order_money_ahead_leaves_out_what_does_not_go()
{
	$out = workspace_change_order_money_ahead_test_run('$order["paid_at"] = 5; $sent = 3300; $till = lines(array($cancel))[0]["amount"];
$sent = 0; $attempt = array("id" => 4); $held = lines(array($cancel)); $attempt = null;
$order["payment_method"] = "Credit/Debit Card"; $order["transaction_id"] = "t1"; $elsewhere = 500; $moved = lines(array($cancel)); $elsewhere = 0;
$order["status"] = "cancelled"; return array($till, $held, $moved, lines(array($cancel)));');
	pg_assert_same('$88.00', $out[0], 'a till paid 33.00 back');
	pg_assert_same(array('', 'Attempt 4 got no clear answer.'), array($out[1][0]['amount'], $out[1][0]['where']));
	pg_assert_same(array(), $out[2], 'the step is refused: its money pays another invoice');
	pg_assert_same(array(), $out[3], 'cancelled already');
}

// The same money was named twice, by the cancel and by the step beside it.
function test_order_money_ahead_beside_a_step_about_the_same_money()
{
	$out = workspace_change_order_money_ahead_test_run('$order["paid_at"] = 5; $credit = step(3, "credit", array("amount" => 12100)); $refund = step(1, "refund", array("amount" => 5000));
$first = lines(array($cancel, $credit)); $after = lines(array($refund, $cancel), 1);
$done = lines(array(array("status" => "applied") + $refund, $cancel), 1); $other = lines(array($cancel, array("record_id" => 8) + $credit));
$order["payment_method"] = "Credit/Debit Card"; $order["transaction_id"] = "t1";
return array($first, $after, $done, $other, lines(array($cancel, $credit)));');
	$told = function ($lines) {
		return array_map(function ($line) { return array($line['amount'], $line['with'], $line['instead']); }, $lines);
	};
	pg_assert_same(array(array('$121.00', 0, 3)), $told($out[0]), 'only while the store credit is left out');
	pg_assert_same(array(array('$71.00', 1, 0), array('$121.00', 0, 1)), $told($out[1]), 'less what the refund before it sends');
	pg_assert_same(array(array('$121.00', 0, 0)), $told($out[2]), 'a refund that ran is in the order\'s own row');
	pg_assert_same(array(array('$121.00', 0, 0)), $told($out[3]), 'another order\'s credit');
	pg_assert_same(array(array('$121.00', 0, 0)), $told($out[4]), 'the service sends it before the credit is given');
}
