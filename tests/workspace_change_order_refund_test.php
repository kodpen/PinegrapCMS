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

require_once(__DIR__ . '/helpers/change_chain_scene.php');

// A shop of its own: order 7, paid 5000 through a stand-in service that
// answers as $GLOBALS["says"] tells it. $GLOBALS["lines"] are the lines the
// order screen would let choose with the ERP on.
function workspace_change_order_refund_test_scene($scene)
{
	return pg_test_change_chain('
$GLOBALS["holds"] = array("ecommerce" => true, "erp" => false);
$GLOBALS["says"] = "ok"; $GLOBALS["lines"] = null; $GLOBALS["refuses"] = array("", ""); $GLOBALS["ready"] = true; $GLOBALS["held"] = false; $GLOBALS["booking"] = null; $GLOBALS["told_mail"] = array("mailed" => true, "error" => "");
$GLOBALS["pdo"]->exec("CREATE TABLE money (id INT, total INT, refunded_amount INT DEFAULT 0)");
$GLOBALS["pdo"]->exec("INSERT INTO money (id, total) VALUES (7, 5000)");
$GLOBALS["pdo"]->exec("DROP VIEW orders");
$GLOBALS["pdo"]->exec("CREATE VIEW orders AS SELECT r.id, r.status, \'local\' AS type, m.total, m.refunded_amount FROM records r LEFT JOIN money m ON m.id = r.id WHERE r.kind = \'order\'");
function pay($set) { db("UPDATE money SET " . $set . " WHERE id = 7"); }
function pg_refund_attempts_ready() { return $GLOBALS["ready"]; }
function pg_order_money_asked($order) { return (int) $order["total"]; }
function pg_order_exchanged_away($order) { return 0; }
function pg_order_refund_source($id, $user) { return $user["manage_erp"] ? $GLOBALS["lines"] : null; }
function pg_payment_provider_label($driver) { return "Stand-in"; }
function pg_payment_refund_lock_name($id) { return "refund" . $id; }
function pg_payment_refund_locks_take($names, $wait) { return empty($GLOBALS["busy"]); }
function pg_payment_refund_locks_release($names) { }
function pg_order_refund_mail_asked($send, $message) { return array("send" => true, "message" => ""); }
function pg_order_refund_mail_refusal($order, $to) { return ""; }
function pg_order_mail_address($id) { return "a@example.com"; }
function pg_order_refund_amount_text($id) { return "Lines stay as they are."; }
function pg_order_refund_cards_spent_texts($id) { return array(); }
function pg_order_refund_told_failure($told) { return "The mail did not go: " . $told["error"]; }
function pg_booking_deposit_cancel_offer($id, $viewer, $now) { return $GLOBALS["booking"]; }
function pg_booking_deposit_name($facts) { return "Massage"; }
function pg_booking_deposit_cancel_line($offer, $now) { return ""; }
function pg_booking_deposit_cancel_notices($booking, $panel) { return array(); }
function pg_order_group_left_notes($id) { return array(); }
function pg_order_subscriptions_cancel_notices($result) { return array(); }
function pg_audit_fetch($table, $id) { return array("id" => $id); }
function pg_order_money($order, $amount) { return "$" . ($amount / 100); }
function ws_order_money_out($order, $amount) { return "$" . ($amount / 100); }
function pg_payment_provider_name($order) { return "Stand-in"; }
function pg_refund_attempt_open($id) { return null; }
function pg_order_refund_waits($status) { return $status === "failed"; }
function pg_order_cancel_refund_owed($order) { return array("payment" => $order["total"], "gift_card" => 0); }
function pg_order_refund_instruction($method, $provider) { return "The payment was NOT refunded automatically. Refund it on the provider\'s own screen (" . $provider . ")."; }
function pg_order_refund_refusal_text($provider, $words) { return "The answer of " . $provider . ": " . $words; }
function ws_change_log($text) { log_activity($text); }
function ws_order_money_load() { }
function ws_order_refund_load() { }
function pg_order_refund_plan($id, $ask) {
	$order = db_item("SELECT * FROM orders WHERE id = " . (int) $id);
	$plan = array("ok" => false, "code" => "", "error" => "", "order" => $order, "cents" => 0, "remaining" => $order["total"] - $order["refunded_amount"], "driver" => "", "source" => null);
	$no = function ($code, $error) use (&$plan) { return array("code" => $code, "error" => $error) + $plan; };
	if ($order["status"] === "cancelled") { return $no("order_cancelled", "It is cancelled."); }
	if ($GLOBALS["held"]) { return $no("refund_unclear", "A refund waits for its answer."); }
	$plan["cents"] = isset($ask["quantities"]) ? min(array_sum($ask["quantities"]) * 1000, $plan["remaining"]) : (int) $ask["cents"];
	$plan["source"] = isset($ask["quantities"]) ? $GLOBALS["lines"] : null;
	if ($plan["cents"] <= 0) { return $no("amount_refused", "More than 0."); }
	if ($plan["cents"] > $plan["remaining"]) { return $no("amount_exceeds_remaining", "Too much."); }
	$plan["driver"] = "stand_in";
	return ($GLOBALS["refuses"][0] !== "") ? $no($GLOBALS["refuses"][0], $GLOBALS["refuses"][1]) : array("ok" => true) + $plan;
}
function pg_order_refund_send($id, $ask) {
	$plan = pg_order_refund_plan($id, $ask) + array("unclear" => false);
	if (!$plan["ok"]) { return $plan; }
	$GLOBALS["did"][] = "sent " . $plan["cents"] . (isset($ask["quantities"]) ? " lines " . json_encode($ask["quantities"]) : "") . " booking " . json_encode($ask["cancel_booking"]);
	if ($GLOBALS["says"] === "unclear") { $GLOBALS["held"] = true; }
	if ($GLOBALS["says"] !== "ok") { return array("ok" => false, "code" => $GLOBALS["says"], "unclear" => $GLOBALS["says"] === "unclear", "error" => "The service said so.") + $plan; }
	pay("refunded_amount = refunded_amount + " . $plan["cents"]);
	return array("refunded_total" => 0) + $plan;
}
function pg_order_refund_follow($done, $mail, $user, $before) {
	$GLOBALS["did"][] = "followed by " . $user;
	$all = (int) db_value("SELECT refunded_amount - total FROM orders WHERE id = 7") >= 0;
	if ($all) { alter(7, "status", "cancelled"); }
	return array("cancelled" => $all ? ($GLOBALS["cancels"] ?? array("status" => "success", "message" => "")) : null, "told" => $GLOBALS["told_mail"]);
}
$here = array("type" => "order", "id" => 7, "fields" => array("title" => "Here"));
$refund = array("type" => "order", "action" => "refund", "id" => 7);
$there = array("fields" => array("title" => "There")) + $here;
function card() { return array_column(json_decode(db_value("SELECT fields FROM ws_ai_changes WHERE action = \'refund\' ORDER BY id DESC"), true), "to", "name"); }
' . $scene);
}

function workspace_change_order_refund_test_sent($ran)
{
	return array_values(preg_grep('/^sent /', $ran['did']));
}

function test_workspace_change_order_refund_sends_what_the_card_shows_once()
{
	$ran = workspace_change_order_refund_test_scene('$ids = propose(array($here, $refund)); $card = card(); $money = ws_change_chain_money((array) db_item("SELECT * FROM ws_ai_changes WHERE action = \'refund\'"));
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
	$ran = workspace_change_order_refund_test_scene('propose(array($here, $refund + array("fields" => array("amount" => 2000)))); $card = card(); press(1, "step", 1); $a = press(1, "step", 2);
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
	$ran = workspace_change_order_refund_test_scene('propose(array($here, $refund + array("fields" => array("amount" => 2000)))); press(1, "step", 1); pay("refunded_amount = 1000"); return array(press(1, "step", 2), press(1, "again", 2));');

	if ($ran === null) {
		return;
	}

	pg_assert_contains('$40 can be refunded of this order now', $ran['out'][0][0], 'the new amount is named, though the part would still fit');
	pg_assert_contains('$40 can be refunded of this order now', $ran['out'][1][0]);
	pg_assert_same(array(), workspace_change_order_refund_test_sent($ran));
}

function test_workspace_change_order_refund_unclear_answer_stops_and_is_not_sent_again()
{
	$ran = workspace_change_order_refund_test_scene('propose(array($refund, $here)); $GLOBALS["says"] = "unclear"; $a = press(1, "step", 1); $GLOBALS["says"] = "ok"; return array($a, press(1, "again", 1), press(1, "step", 2), steps(), propose(array($there, $refund)));');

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
	$ran = workspace_change_order_refund_test_scene('propose(array($refund, $here)); $GLOBALS["says"] = "refused"; $a = press(1, "step", 1); $GLOBALS["says"] = "ok"; return array($a, press(1, "again", 1));');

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
	$ran = workspace_change_order_refund_test_scene('propose(array($refund, $here)); $GLOBALS["die_in"] = "order.refund"; try { press(1, "step", 1); } catch (Exception $gone) { } $GLOBALS["die_in"] = ""; db("UPDATE ws_ai_changes SET status = \'failed\' WHERE status = \'applying\'"); return press(1, "again", 1);');

	if ($ran === null) {
		return;
	}

	pg_assert_true($ran['out'][0] !== 'ok', json_encode($ran));
	pg_assert_same(array(), workspace_change_order_refund_test_sent($ran));
}

function test_workspace_change_order_refund_says_why_it_sends_none()
{
	$ran = workspace_change_order_refund_test_scene('$out = array(); $ask = function () use ($here, $refund, &$out) { $out[] = json_encode(propose(array($here, $refund))); };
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
	$ran = workspace_change_order_refund_test_scene('$GLOBALS["holds"]["erp"] = true; $GLOBALS["lines"] = array("source" => "invoice", "lines" => array(array("id" => 4, "remaining_qty" => 3), array("id" => 5, "remaining_qty" => 0)));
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

function test_workspace_change_order_refund_card_and_answer_say_what_happens()
{
	$ran = workspace_change_order_refund_test_scene('$who = $me + $GLOBALS["holds"]; $out = array(ws_order_documents_warning($who, "refund", 7, array()), ws_order_documents_warning($who, "refund", 7, array("amount" => 2000)));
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
	$ran = workspace_change_order_refund_test_scene('$say = function ($code) { return ws_order_refund_failed_text(array("code" => $code, "error" => str_repeat("Service words. ", 20), "order" => array("id" => 7), "cents" => 4000, "driver" => "x")); }; return array($say("unclear"), $say("refused"));');

	if ($ran === null) {
		return;
	}

	foreach (array('open the order', 'NOT refunded automatically. Refund it on') as $at => $where) {
		pg_assert_contains($where, mb_substr($ran['out'][$at], 0, 255));
		pg_assert_contains('Service words.', $ran['out'][$at]);
	}
}
