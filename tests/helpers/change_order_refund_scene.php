<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An order of a scene of tests/helpers/change_chain_run.php whose money can be
 * refunded: the real change_order_refund.php over a stand-in payment service,
 * for tests/workspace_change_order_refund_test.php and
 * tests/workspace_change_booking_chain_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/change_chain_scene.php');

// A shop of its own: order 7, paid 5000 through a stand-in service that
// answers as $GLOBALS["says"] tells it. $GLOBALS["lines"] are the lines the
// order screen would let choose with the ERP on, $GLOBALS["takes"] is the
// record a refund cancels where it is told to take the booking with it.
function pg_test_order_refund_scene($scene)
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
function pg_order_gift_card_owed($id) { return $GLOBALS["cards_owed"] ?? 0; }
function pg_order_refund_remaining($order) { return $order["total"] - $order["refunded_amount"]; }
function pg_order_refund_source($id, $user) { return $user["manage_erp"] ? $GLOBALS["lines"] : null; }
function pg_order_refund_lines_needed($user) { return $user["manage_erp"]; }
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
function pg_order_refund_short_text($done) { return ""; }
function pg_booking_deposit_cancel_offer($id, $viewer, $now) { return $GLOBALS["booking"]; }
function pg_booking_deposit_name($facts) { return "Massage"; }
function pg_booking_deposit_cancel_line($offer, $now) { return ""; }
function pg_booking_deposit_cancel_notices($booking, $panel) { return array(); }
function pg_order_group_left_notes($id) { return array(); }
function pg_order_subscriptions_cancel_texts($result) { return $result; }
function pg_order_subscriptions_running($id) { return $GLOBALS["subs"] ?? array(); }
function ws_record_kinds() { return array(); }
function pg_order_subscription_name($row) { return $row["product_name"]; }
function pg_order_cancel_parts_of($order) { return array("gift_card" => 5000); }
function pg_order_cancel_parts_lines($parts, $money, $before) { return array($money($parts["gift_card"]) . " paid by gift card was NOT returned automatically."); }
function pg_audit_fetch($table, $id) { return array("id" => $id); }
function pg_order_money($order, $amount) { return "$" . ($amount / 100); }
function ws_order_money_out($order, $amount) { return "$" . ($amount / 100); }
function pg_payment_provider_name($order) { return "Stand-in"; }
function pg_refund_attempt_open($id) { return null; }
function pg_order_refund_waits($status) { return $status === "failed"; }
function pg_order_cancel_refund_owed($order) { return array("payment" => $order["total"], "gift_card" => $GLOBALS["cards_owed"] ?? 0); }
function pg_order_refund_way(array $order) { return empty($order["booking_deposit"]) ? (string) ($order["payment_method"] ?? "") : ""; }
function pg_order_refund_instruction($method, $provider) { return "The payment was NOT refunded automatically. Refund it on the provider\'s own screen (" . $provider . ")."; }
function pg_order_refund_refusal_text($provider, $words) { return "The answer of " . $provider . ": " . $words; }
function ws_change_log($text) { log_activity($text); }
function ws_order_money_load() { }
function ws_order_refund_load() { }
function pg_order_refund_plan($id, $ask) {
	$order = db_item("SELECT * FROM orders WHERE id = " . (int) $id);
	$plan = array("ok" => false, "code" => "", "error" => "", "order" => $order, "cents" => 0, "remaining" => $order["total"] - $order["refunded_amount"], "driver" => "", "source" => null, "cancels" => false);
	$no = function ($code, $error) use (&$plan) { return array("code" => $code, "error" => $error) + $plan; };
	if ($order["status"] === "cancelled") { return $no("order_cancelled", "It is cancelled."); }
	if ($GLOBALS["held"]) { return $no("refund_unclear", "A refund waits for its answer."); }
	$plan["cents"] = isset($ask["quantities"]) ? min(array_sum($ask["quantities"]) * 1000, $plan["remaining"]) : (int) $ask["cents"];
	$plan["source"] = isset($ask["quantities"]) ? $GLOBALS["lines"] : null;
	if ($plan["cents"] <= 0) { return $no("amount_refused", "More than 0."); }
	if ($plan["cents"] > $plan["remaining"]) { return $no("amount_exceeds_remaining", "Too much."); }
	$plan["driver"] = "stand_in";
	$plan["cancels"] = empty($GLOBALS["goods_left"]) && ($order["refunded_amount"] + $plan["cents"] >= $order["total"]);
	return ($GLOBALS["refuses"][0] !== "") ? $no($GLOBALS["refuses"][0], $GLOBALS["refuses"][1]) : array("ok" => true) + $plan;
}
function pg_order_refund_send($id, $ask) {
	$plan = pg_order_refund_plan($id, $ask) + array("unclear" => false);
	if (!$plan["ok"]) { return $plan; }
	$GLOBALS["did"][] = "sent " . $plan["cents"] . (isset($ask["quantities"]) ? " lines " . json_encode($ask["quantities"]) : "") . " booking " . json_encode($ask["cancel_booking"]);
	if ($GLOBALS["says"] === "unclear") { $GLOBALS["held"] = true; }
	if ($GLOBALS["says"] !== "ok") { return array("ok" => false, "code" => $GLOBALS["says"], "unclear" => $GLOBALS["says"] === "unclear", "error" => "The service said so.") + $plan; }
	pay("refunded_amount = refunded_amount + " . $plan["cents"]);
	if (!empty($ask["cancel_booking"]) && isset($GLOBALS["takes"])) { alter($GLOBALS["takes"], "status", "cancelled"); }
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
