<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a refund through the payment service as a change an assistant
 * proposes (includes/workspace/change_order_refund.php): only the amount the
 * card shows is sent, once, and an unclear answer ends the chain.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/change_order_refund_scene.php');

function workspace_change_order_refund_test_sent($ran)
{
	return array_values(preg_grep('/^sent /', $ran['did']));
}

function test_workspace_change_order_refund_sends_what_the_card_shows_once()
{
	$ran = pg_test_order_refund_scene('$ids = propose(array($here, $refund)); $card = card(); $money = ws_change_chain_money((array) db_item("SELECT * FROM ws_ai_changes WHERE action = \'refund\'"));
return array($ids, press(1, "step", 1), press(1, "step", 2), press(1, "step", 2), $card, $money, propose(array($there, $refund)));');

	if ($ran === null) {
		return;
	}

	pg_assert_true(is_array($ran['out'][0]), json_encode($ran['out'][0]));
	pg_assert_same('ok', $ran['out'][2][0], json_encode($ran));
	pg_assert_same(array('sent 5000 booking null'), workspace_change_order_refund_test_sent($ran), 'all that is left, once');
	pg_assert_same(array('amount' => 5000, 'left' => 5000), $ran['out'][4]);
	pg_assert_same('5000', $ran['out'][5]['amount'], 'the confirm names it');
	pg_assert_contains('payment service', $ran['out'][5]['where']);
	pg_assert_contains('is cancelled.', json_encode($ran['out'][6]), 'nor proposed again');
	pg_assert_false(strpos(implode("\n", $ran['told']), '$50') !== false, 'the channel reads no amount');
}

function test_workspace_change_order_refund_of_a_part_leaves_the_order()
{
	$ran = pg_test_order_refund_scene('propose(array($here, $refund + array("fields" => array("amount" => 2000)))); $card = card(); press(1, "step", 1); $a = press(1, "step", 2);
return array($card, $a, db_value("SELECT status FROM orders WHERE id = 7"), propose(array($there, $refund)), card(), propose(array($there, $refund + array("fields" => array("amount" => 4000)))));');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array('amount' => 2000, 'left' => 5000), array_map('intval', $ran['out'][0]));
	pg_assert_same('ok', $ran['out'][1][0], json_encode($ran));
	pg_assert_same('complete', $ran['out'][2]);
	pg_assert_same(array('amount' => 3000, 'left' => 3000), $ran['out'][4], 'the next one is of the rest');
	pg_assert_contains('Too much.', json_encode($ran['out'][5]));
}

// Another refund, or a changed total, between the card and the press.
function test_workspace_change_order_refund_changed_amount_stops_the_chain()
{
	$ran = pg_test_order_refund_scene('propose(array($here, $refund + array("fields" => array("amount" => 2000)))); press(1, "step", 1); pay("refunded_amount = 1000"); return array(press(1, "step", 2), press(1, "again", 2));');

	if ($ran === null) {
		return;
	}

	pg_assert_contains('$40 can be refunded of this order now', $ran['out'][0][0], 'the new amount is named, though the part would still fit');
	pg_assert_contains('$40 can be refunded of this order now', $ran['out'][1][0]);
	pg_assert_same(array(), workspace_change_order_refund_test_sent($ran));
}

function test_workspace_change_order_refund_unclear_answer_stops_and_is_not_sent_again()
{
	$ran = pg_test_order_refund_scene('propose(array($refund, $here)); $GLOBALS["says"] = "unclear"; $a = press(1, "step", 1); $GLOBALS["says"] = "ok"; return array($a, press(1, "again", 1), press(1, "step", 2), steps(), propose(array($there, $refund)));');

	if ($ran === null) {
		return;
	}

	pg_assert_contains('may have been sent all the same', $ran['out'][0][0], json_encode($ran));
	pg_assert_contains('open the order', $ran['out'][0][0], 'where it is found out');
	pg_assert_contains('waits for its answer', $ran['out'][1][0]);
	pg_assert_true($ran['out'][2][0] !== 'ok', 'the next step does not run');
	pg_assert_contains('waits for its answer', json_encode($ran['out'][4]));
	pg_assert_same(1, count(workspace_change_order_refund_test_sent($ran)));
	pg_assert_false(in_array('followed by 1', $ran['did'], true), 'nothing is cancelled');
}

function test_workspace_change_order_refund_refused_says_no_money_went()
{
	$ran = pg_test_order_refund_scene('propose(array($refund, $here)); $GLOBALS["says"] = "refused"; $a = press(1, "step", 1); $GLOBALS["says"] = "ok"; return array($a, press(1, "again", 1));');

	if ($ran === null) {
		return;
	}

	pg_assert_contains('To give back by hand: $50. The payment was NOT refunded automatically.', $ran['out'][0][0]);
	pg_assert_same('ok', $ran['out'][1][0], 'a plain refusal can be tried again');
	pg_assert_same(2, count(workspace_change_order_refund_test_sent($ran)));
}

// A request that died in it may have sent the money: nothing is tried twice.
function test_workspace_change_order_refund_after_a_break_sends_nothing()
{
	$ran = pg_test_order_refund_scene('propose(array($refund, $here)); $GLOBALS["die_in"] = "order.refund"; try { press(1, "step", 1); } catch (Exception $gone) { } $GLOBALS["die_in"] = ""; db("UPDATE ws_ai_changes SET status = \'failed\' WHERE status = \'applying\'"); return press(1, "again", 1);');

	if ($ran === null) {
		return;
	}

	pg_assert_true($ran['out'][0] !== 'ok', json_encode($ran));
	pg_assert_same(array(), workspace_change_order_refund_test_sent($ran));
}

function test_workspace_change_order_refund_says_why_it_sends_none()
{
	$ran = pg_test_order_refund_scene('$out = array(); $ask = function () use ($here, $refund, &$out) { $out[] = json_encode(propose(array($here, $refund))); };
$GLOBALS["ready"] = false; $ask(); $GLOBALS["ready"] = true;
$GLOBALS["refuses"] = array("refund_unavailable", "No service."); $ask();
$GLOBALS["refuses"] = array("money_elsewhere", "It pays another invoice."); $ask(); $GLOBALS["refuses"] = array("", "");
pay("refunded_amount = 5000"); $ask(); pay("refunded_amount = 0");
$out[] = json_encode(propose(array(array("fields" => array("status" => "cancelled")) + $here, $refund))); return $out;');

	if ($ran === null) {
		return;
	}

	foreach (array('own screen', 'No service.', 'It pays another invoice. Nothing was sent.', 'nothing left to refund') as $at => $why) {
		pg_assert_contains($why, $ran['out'][$at]);
	}
}

// With the ERP on the order screen refunds by lines: all of them, or there.
function test_workspace_change_order_refund_by_lines_with_the_erp()
{
	$ran = pg_test_order_refund_scene('$GLOBALS["holds"]["erp"] = true; $GLOBALS["lines"] = array("source" => "invoice", "lines" => array(array("id" => 4, "remaining_qty" => 3), array("id" => 5, "remaining_qty" => 0)));
$part = propose(array($here, $refund + array("fields" => array("amount" => 1000)))); propose(array($refund, $here)); $card = card();
return array($part, $card, ws_order_refund_write(array("id" => 1, "role" => 0) + $GLOBALS["holds"], 7, $card));');

	if ($ran === null) {
		return;
	}

	pg_assert_contains('refunded by its lines', json_encode($ran['out'][0]));
	pg_assert_same(array('amount' => 3000, 'left' => 5000), $ran['out'][1]);
	pg_assert_same(array('sent 3000 lines {"4":3} booking null'), workspace_change_order_refund_test_sent($ran));
	pg_assert_contains('return invoice', implode(' ', $ran['out'][2]['told']));
}

// Who only reads the ERP is not told to issue the return invoice.
function test_workspace_change_order_refund_tells_the_accountant_who_issues()
{
	$ran = pg_test_order_refund_scene('$GLOBALS["holds"]["erp"] = true; $GLOBALS["lines"] = array("source" => "invoice", "invoice_number" => "SAT7", "lines" => array(array("id" => 4, "remaining_qty" => 3)));
propose(array($refund, $here)); return ws_order_refund_write(array("id" => 1, "role" => 3, "erp_readonly" => true) + $GLOBALS["holds"], 7, card());');

	if ($ran === null) {
		return;
	}

	$told = implode(' ', $ran['out']['told']);
	pg_assert_contains('The return invoice for SAT7 is not issued here: someone who uses the ERP must issue it', $told);
	pg_assert_false(strpos($told, 'to finish'));
}

function test_workspace_change_order_refund_card_and_answer_say_what_happens()
{
	$ran = pg_test_order_refund_scene('$who = $me + $GLOBALS["holds"]; $out = array(ws_order_documents_warning($who, "refund", 7, array()), ws_order_documents_warning($who, "refund", 7, array("amount" => 2000)));
$GLOBALS["booking"] = array("asks" => true, "facts" => array()); propose(array($here, $refund + array("fields" => array("amount" => 2000)))); $out[] = card(); propose(array($here, $refund)); $out[] = card();
$GLOBALS["cancels"] = array("status" => "busy", "message" => "Try again."); $GLOBALS["told_mail"] = array("mailed" => false, "error" => "no server");
$out[] = implode(" ", ws_order_refund_write($who, 7, array("cancel_booking" => false) + card())["told"]); $GLOBALS["busy"] = true; $out[] = ws_order_refund_write($who, 7, card())["error"];
$out[] = ws_order_refund_write($who, 7, array())["error"]; $GLOBALS["holds"]["ecommerce"] = false; $out[] = ws_order_documents_warning($me + $GLOBALS["holds"], "refund", 7, array()); return $out;');

	if ($ran === null) {
		return;
	}

	$out = $ran['out'];

	foreach (array('$50 is sent back through Stand-in', 'the order is cancelled too', 'told by e-mail', 'no way back') as $says) {
		pg_assert_contains($says, $out[0]);
	}

	pg_assert_contains('$20 is sent back', $out[1]);
	pg_assert_contains('Lines stay as they are.', $out[1]);
	pg_assert_false(strpos($out[1], 'cancelled') !== false, 'a part cancels nothing');
	pg_assert_false(array_key_exists('cancel_booking', $out[2]), 'so nothing is asked of its booking');
	pg_assert_same(true, $out[3]['cancel_booking'] ?? null);
	pg_assert_same(array('sent 5000 booking false'), workspace_change_order_refund_test_sent($ran), 'the person\'s choice goes on');
	pg_assert_contains('$50 was sent back through Stand-in.', $out[4]);
	pg_assert_contains('the order was not cancelled. Try again.', $out[4]);
	pg_assert_contains('The mail did not go: no server', $out[4]);
	pg_assert_contains('already being sent', $out[5]);
	pg_assert_same('Invalid request.', $out[6], 'no amount was shown, so none is sent');
	pg_assert_same('', $out[7], 'without the right nothing is said of the money');
}

// The plan says whether the order is cancelled, and the card names the lines
// gift cards paid for, which go too: their money does not go back with it.
function test_workspace_change_order_refund_beside_gift_cards()
{
	$ran = pg_test_order_refund_scene('$who = $me + $GLOBALS["holds"]; $GLOBALS["cards_owed"] = 5000;
$out = array(ws_order_documents_warning($who, "refund", 7, array())); $GLOBALS["goods_left"] = true; $out[] = ws_order_documents_warning($who, "refund", 7, array());
$GLOBALS["booking"] = array("asks" => true, "facts" => array()); propose(array($here, $refund)); $out[] = card(); $GLOBALS["goods_left"] = false; propose(array($here, $refund)); $out[] = card(); return $out;');

	if ($ran === null) {
		return;
	}

	$out = $ran['out'];
	pg_assert_contains('The order is cancelled too, with the lines gift cards or store credit paid for.', $out[0]);
	pg_assert_false(strpos($out[0], 'full amount') !== false, 'not all of it goes back');
	pg_assert_false(strpos($out[1], 'cancelled') !== false, 'goods the cards pay for stay, and the order with them');
	pg_assert_false(array_key_exists('cancel_booking', $out[2]));
	pg_assert_same(true, $out[3]['cancel_booking'] ?? null);
}

// The order is cancelled with the refund: what its cards paid goes back by
// hand, and the subscription it started ends. Both are said.
function test_workspace_change_order_refund_says_what_ends_with_the_order()
{
	$ran = pg_test_order_refund_scene('$who = $me + $GLOBALS["holds"]; $GLOBALS["cards_owed"] = 5000; $GLOBALS["subs"] = array(array("id" => 3, "product_name" => "Coffee box"));
$GLOBALS["cancels"] = array("status" => "success", "message" => "", "subscriptions" => array(array("id" => 3, "text" => "The subscription to Coffee box was cancelled too.")));
$out = array(ws_order_documents_warning($who, "refund", 7, array()), ws_order_documents_warning($who, "refund", 7, array("amount" => 2000))); propose(array($here, $refund));
$out[] = implode(" ", ws_order_refund_write($who, 7, card())["told"]); return $out;');

	if ($ran === null) {
		return;
	}

	$out = $ran['out'];
	pg_assert_contains('subscription', $out[0] ?? json_encode($ran));
	pg_assert_false(strpos($out[1], 'subscription'), 'a part ends nothing');
	pg_assert_contains('The order was cancelled. $50 paid by gift card was NOT returned automatically.', $out[2]);
	pg_assert_contains('The subscription to Coffee box was cancelled too.', $out[2]);
}

// Two people, each with a card of their own, at the same moment.
function test_workspace_change_order_refund_two_people_send_it_once()
{
	require_once(__DIR__ . '/workspace_change_order_money_test.php');

	foreach (array(5000, 2000) as $amount) {
		$ran = workspace_change_order_money_test_two('refund', array('status' => 'complete', 'transaction_id' => 't1', 'paid_at' => 5), array('amount' => $amount, 'left' => 5000));

		if ($ran === null) {
			return;
		}

		pg_assert_same(1, count(array_filter(array_column($ran['answers'], 'ok'))), json_encode($ran));
		pg_assert_same(1, count(array_keys($ran['log'], 'sent ' . $amount, true)), json_encode($ran));
		pg_assert_same($amount, (int) $ran['order']['refunded_amount']);
	}
}

/** ws_ai_changes.error keeps 255 characters: what the site says comes before the service's own words. */
function test_workspace_change_order_refund_failure_says_first_what_to_do()
{
	$ran = pg_test_order_refund_scene('$say = function ($code) { return ws_order_refund_failed_text(array("code" => $code, "error" => str_repeat("Service words. ", 20), "order" => array("id" => 7), "cents" => 4000, "driver" => "x")); }; return array($say("unclear"), $say("refused"));');

	if ($ran === null) {
		return;
	}

	foreach (array('open the order', 'NOT refunded automatically. Refund it on') as $at => $where) {
		pg_assert_contains($where, mb_substr($ran['out'][$at], 0, 255));
		pg_assert_contains('Service words.', $ran['out'][$at]);
	}
}
