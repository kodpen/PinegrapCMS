<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a card, a scheduled action, an application and an assistant
 * are told of the money of an order a change cancelled
 * (includes/workspace/change_order_money_left.php): it never reads as given
 * back while it is still owed.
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
 * Runs $script beside the file, over the shop's own words and stand-ins for
 * the order's row ($GLOBALS['order']), what it owes ($GLOBALS['owed']) and
 * its refund attempts.
 *
 * @param string $script ends with a return
 * @return mixed
 */
function _wcom_run($script)
{
	$file = tempnam(sys_get_temp_dir(), 'pgwcom');
	$source = preg_replace('/^\s*require_once\(PG_FUNCTIONS_DIR[^\n]*\n/m', '', substr(pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_money_left.php'), 5));
	$real = '';

	foreach (array('pg_order_refund_instruction', 'pg_order_refund_refusal_text', 'pg_order_refund_waits', 'pg_credit_refund_card_id', 'pg_order_cancel_parts_lines', 'ws_change_notice_lines') as $name) {
		$real .= pg_test_function_source($name) . "\n";
	}

	file_put_contents($file, "<?php\ndefine('PG_FUNCTIONS_DIR', '');\ndefine('OUTPUT_PATH', '/');\ndefine('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');\n" . <<<'STUBS'
function lang($text) { if (!is_array($text)) { return $text; } $out = $text['string']; foreach ((array) $text['vars'] as $i => $var) { $out = str_replace('{var:' . ($i + 1) . '}', $var, $out); } return $out; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function e($text) { return addslashes((string) $text); }
function db_item($sql) { return $GLOBALS['order']; }
function db_value($sql) { return $GLOBALS['voided'] ?? 0; }
function pg_refund_attempts_ready() { return true; }
function pg_refund_attempt_open($id) { return $GLOBALS['attempt'] ?? null; }
function pg_refund_attempt_held_text($order, $attempt) { return 'Attempt ' . $attempt['id'] . ' got no clear answer: settle it first.'; }
function pg_order_cancel_refund_owed($order) { return $GLOBALS['owed'] + array('payment' => 0, 'gift_card' => 0); }
function pg_credit_refund_cancel_owed($order, $owed) { $sent = min((int) $owed['payment'], (int) ($GLOBALS['sent'] ?? 0)); return array('payment' => $owed['payment'] - $sent, 'gift_card' => $owed['gift_card'], 'total' => 0, 'sent' => $sent); }
function pg_order_cancel_nothing_left($order) { return $GLOBALS['moved'] ?? false; }
function pg_order_cancel_parts_of($order) { return array('gift_card' => $GLOBALS['owed']['gift_card'], 'store_credit' => 0, 'closed' => 0, 'provider' => 0); }
function pg_order_refund_way(array $order) { return empty($order['booking_deposit']) ? (string) ($order['payment_method'] ?? '') : ''; }
function pg_payment_provider_name($order) { return $GLOBALS['provider'] ?? ''; }
function ws_order_money_out($order, $cents) { return ($order['charged_currency'] ?? '$') . number_format($cents / 100, 2, '.', ''); }
$GLOBALS['order'] = array('id' => 7, 'status' => 'cancelled', 'refund_status' => 'manual_required', 'payment_method' => 'Credit/Debit Card');
$GLOBALS['owed'] = array('payment' => 8102, 'gift_card' => 0);
$row = array('id' => 3, 'record_type' => 'order', 'action' => 'update', 'record_id' => 7, 'status' => 'applied', 'fields' => '[{"name":"status","from":"complete","to":"cancelled"}]');

STUBS
		. $real . $source . "\n\$run = function () use (\$row) {\n" . $script . "\n};\necho '@@' . json_encode(\$run());");
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $lines);
	unlink($file);
	$out = explode('@@', implode("\n", $lines), 2);
	pg_assert_true(isset($out[1]), 'the script ran: ' . $out[0]);

	return json_decode($out[1] ?? '', true);
}

// "Done" and nothing else, though the payment service gave nothing back.
function test_order_money_left_says_the_payment_was_not_given_back()
{
	$left = _wcom_run('return ws_order_money_left($GLOBALS["order"]);');
	pg_assert_same('by_hand', $left['state']);
	pg_assert_same('$81.02 to give back by hand', $left['mark']);
	pg_assert_same(array('To give back by hand: $81.02. The payment was NOT refunded automatically. Process the refund in your payment provider dashboard.'), $left['lines']);
}

function test_order_money_left_answers_every_refund_status()
{
	$cases = array(
		'refunded'                 => array('$o["refund_status"] = "refunded";', 'refunded', ''),
		'given as store credit'    => array('$o["refund_status"] = "refunded"; $o["refund_reference"] = "store_credit:3";', 'refunded', ''),
		'nothing paid'             => array('$o["refund_status"] = ""; $GLOBALS["owed"]["payment"] = 0;', '', ''),
		'failed'                   => array('$o["refund_status"] = "failed";', 'by_hand', '$81.02 to give back by hand'),
		'pending'                  => array('$o["refund_status"] = "pending";', 'by_hand', '$81.02 to give back by hand'),
		'no clear answer'          => array('$GLOBALS["attempt"] = array("id" => 4);', 'unclear', 'No clear answer about the refund'),
		'a part returned before'   => array('$GLOBALS["owed"]["payment"] = 5102;', 'by_hand', '$51.02 to give back by hand'),
		'cards alone'              => array('$GLOBALS["owed"] = array("payment" => 0, "gift_card" => 2500);', 'by_hand', '$25.00 to give back by hand'),
		'payment and cards'        => array('$GLOBALS["owed"]["gift_card"] = 2500;', 'by_hand', '$106.02 to give back by hand'),
		'voided, cards left'       => array('$o["refund_status"] = "refunded"; $GLOBALS["voided"] = 1; $GLOBALS["owed"]["gift_card"] = 2500;', 'by_hand', '$25.00 to give back by hand'),
		'cards marked as returned' => array('$o["refund_status"] = "refunded"; $GLOBALS["owed"]["gift_card"] = 2500;', 'refunded', ''),
		'another currency'         => array('$o["charged_currency"] = "EUR ";', 'by_hand', 'EUR 81.02 to give back by hand'),
		'restored since'           => array('$o["status"] = "complete";', '', ''),
	);

	foreach ($cases as $case => $c) {
		$left = _wcom_run('$o = $GLOBALS["order"]; ' . $c[0] . ' return ws_order_money_left($o);');
		pg_assert_same(array($c[1], $c[2]), array($left['state'], $left['mark']), $case);
		pg_assert_same($c[1] === '', $left['lines'] === array(), $case . ': the sentences');
		pg_assert_same((($c[1] === 'refunded') && ($case !== 'given as store credit')) || ($case === 'voided, cards left'), in_array('The payment has been refunded.', $left['lines'], true), $case . ': given back');
	}
}

function test_order_money_left_sends_nobody_to_pay_twice()
{
	$left = _wcom_run('$GLOBALS["attempt"] = array("id" => 4); return ws_order_money_left($GLOBALS["order"], array("payment_by_hand" => true));');
	pg_assert_same(array('Attempt 4 got no clear answer: settle it first.'), $left['lines']);
}

function test_order_money_left_names_the_way_the_money_goes_back()
{
	$lines = _wcom_run('$o = array("payment_method" => "Offline Payment") + $GLOBALS["order"];
		$till = array("payment_method" => "") + $o;
		$deposit = array("booking_deposit" => 1) + $o;
		$GLOBALS["provider"] = "A & B";
		return array(ws_order_money_left($o)["lines"][0], ws_order_money_left($till)["lines"][0], ws_order_money_left($GLOBALS["order"], array("payment_by_hand" => true, "refund_refusal" => "Not <allowed>"))["lines"], ws_order_money_left($deposit)["lines"][0]);');
	pg_assert_contains('by bank transfer', $lines[0]);
	pg_assert_contains('Give the amount back to the customer.', $lines[1]);
	pg_assert_contains('Give the amount back to the customer.', $lines[3], 'a deposit paid on arrival');
	pg_assert_contains('(A & B)', $lines[2][0], 'plain text, no entity');
	$moved = _wcom_run('$GLOBALS["moved"] = true; $GLOBALS["owed"]["payment"] = 0; return ws_order_money_left(array("payment_method" => "") + $GLOBALS["order"])["lines"];');
	pg_assert_same(array('Nothing is left to give back: the money pays another invoice, or its receipt was cancelled.'), $moved, 'the deposit pays another sale');
	pg_assert_same('The answer of A & B: Not <allowed>', $lines[2][1]);
}

// The row alone does not know of a pending payment whose void was refused.
function test_order_money_left_takes_the_cancels_own_word()
{
	$lines = _wcom_run('$GLOBALS["owed"] = array("payment" => 0, "gift_card" => 2500);
		return array(count(ws_order_money_left($GLOBALS["order"], array("payment_by_hand" => false))["lines"]), count(ws_order_money_left($GLOBALS["order"], array("payment_by_hand" => true))["lines"]));');
	pg_assert_same(array(1, 2), $lines);
}

function test_order_money_left_stands_on_the_card()
{
	$out = _wcom_run('$entry = array("id" => 3, "action" => "update", "hidden" => false);
		$other = array("status" => "pending") + $row;
		$note = array("fields" => "[{\"name\":\"notes\",\"to\":\"x\"}]") + $row;
		$shown = ws_order_money_told(array($row), array(9 => array($entry)));
		$hidden = ws_order_money_told(array($row), array(9 => array(array("hidden" => true) + $entry)));
		$GLOBALS["order"]["refund_status"] = "refunded";
		return array($shown[9][0]["found"], isset($hidden[9][0]["found"]), ws_order_money_cancelled($other), ws_order_money_cancelled($note), ws_order_money_told(array($row), array(9 => array($entry)))[9][0]);');
	pg_assert_same(array('$81.02 to give back by hand', true, false), array($out[0]['line'], $out[0]['owed'], $out[0]['fix']));
	pg_assert_same(array('text' => 'Open the order', 'url' => '/pinegrap/view_order.php?id=7'), $out[0]['link']);
	pg_assert_same(false, $out[1], 'not for who may not read the order');
	pg_assert_same(array(0, 0), array($out[2], $out[3]), 'only an applied cancellation');
	pg_assert_true(!isset($out[4]['found']), 'gone once the refund is recorded');
}

function test_order_money_left_is_told_to_the_assistant()
{
	$out = _wcom_run('$owed = ws_order_money_state_told($row);
		$GLOBALS["order"]["refund_status"] = "refunded"; $back = ws_order_money_state_told($row);
		$GLOBALS["order"]["refund_status"] = ""; $none = ws_order_money_state_told($row);
		return array($owed, $back, $none, ws_order_money_state_told(array("fields" => "") + $row));');
	pg_assert_contains('NOT refunded automatically', $out[0]);
	pg_assert_contains('The payment has been refunded.', $out[1]);
	pg_assert_contains('gave no payment back', $out[2]);
	pg_assert_same('', $out[3], 'nothing where the asker may not read the values');
}

// The writer's notice is what the decision, the scheduled run, the API's
// answer and the press all say.
function test_order_money_left_goes_with_every_way_a_change_is_written()
{
	$write = pg_test_function_source('ws_change_write_order');
	pg_assert_contains('ws_order_money_notice(', $write);
	pg_assert_true(strpos($write, 'ws_order_money_notice(') > strpos($write, 'process_order_cancellation('), 'once the order is cancelled');
	pg_assert_contains('ws_change_notice_lines($done)', pg_test_function_source('ws_change_apply'));
	pg_assert_contains('ws_order_money_state_told($change)', pg_test_function_source('ws_talk_card_state'));
	pg_assert_contains('ws_talk_card_state($change)', pg_test_function_source('ws_talk_card'));
	pg_assert_contains('ws_talk_card_state($change)', pg_test_function_source('ws_ai_card_change_whole'));
}

// An application without the order's scope is told hidden, and no amount.
function test_order_money_left_in_the_api_follows_the_scope()
{
	$out = _wcom_run('eval(' . var_export(pg_test_function_source('ws_api_change_present'), true) . ');
		function ws_api_change_task_id($row) { return 0; }
		function ws_change_agent_key($agent) { return $agent; }
		function ws_api_change_record_present($row, $entry) { return null; }
		function ws_api_change_fields_present($row, $action, $entry) { return array(); }
		function ws_api_person_ref($id, $people) { return null; }
		function api_time($at) { return null; }
		$row += array("request_id" => 1, "channel_id" => 2, "message_id" => 9, "error" => "", "requested_by" => 1, "decided_by" => 1, "decided_at" => 1, "decision_message_id" => 0, "created_at" => 1);
		$entry = ws_order_money_told(array($row), array(9 => array(array("id" => 3, "action" => "update", "hidden" => false, "reason" => ""))))[9][0];
		return array(ws_api_change_present($row, $entry, array())["left_to_do"], ws_api_change_present($row, array("hidden" => true) + $entry, array())["left_to_do"]);');
	pg_assert_contains('NOT refunded automatically', $out[0][0]);
	pg_assert_same(array(), $out[1]);
}

// A refund of an order that goes on: its own amount, never what a
// cancellation would owe.
function test_order_money_notice_of_a_refund_without_a_cancel()
{
	$out = _wcom_run('$GLOBALS["order"]["status"] = "complete"; $GLOBALS["order"]["refund_status"] = ""; $GLOBALS["owed"]["gift_card"] = 2500;
		return array(ws_order_money_notice(7, array("refund_status" => "manual_required", "payment_by_hand" => true, "amount" => 1500)), ws_order_money_notice(7, array("refund_status" => "refunded", "amount" => 1500)), ws_order_money_notice(7), ws_order_money_notice(0));');
	pg_assert_same(array('by_hand', '$15.00 to give back by hand', 1), array($out[0]['state'], $out[0]['mark'], count($out[0]['lines'])));
	pg_assert_same('/pinegrap/view_order.php?id=7', $out[0]['link']['url']);
	pg_assert_same(array('refunded', ''), array($out[1]['state'], $out[1]['mark']));
	pg_assert_same(array(), $out[2]['lines'], 'nothing without an outcome');
	pg_assert_same(null, $out[3]);
}

// A till had paid 33.00 of 121.00 back for a return before the cancel, and the
// card asked staff to send the whole 121.00.
function test_order_money_left_leaves_out_what_a_till_paid_back()
{
	$left = _wcom_run('$GLOBALS["owed"]["payment"] = 12100; $GLOBALS["sent"] = 3300; return ws_order_money_left(array("payment_method" => "Offline Payment") + $GLOBALS["order"]);');
	pg_assert_same('$88.00 to give back by hand', $left['mark']);
	pg_assert_contains('To give back by hand: $88.00.', $left['lines'][0]);
	pg_assert_same('$33.00 was paid back already, as the ERP records.', $left['lines'][1]);

	$left = _wcom_run('$GLOBALS["owed"]["payment"] = 12100; $GLOBALS["sent"] = 12100; return ws_order_money_left($GLOBALS["order"]);');
	pg_assert_same(array('by_hand', 'Refund Pending'), array($left['state'], $left['mark']), 'the refund is still to be marked as processed');
	pg_assert_same(array('$121.00 was paid back already, as the ERP records. Mark the refund as processed on the order\'s screen.'), $left['lines'], 'nobody is told to send it again');

	$left = _wcom_run('$GLOBALS["owed"] = array("payment" => 12100, "gift_card" => 2500); $GLOBALS["sent"] = 12100; return ws_order_money_left($GLOBALS["order"]);');
	pg_assert_same('$25.00 to give back by hand', $left['mark'], 'the cards\' part is still owed');
}
