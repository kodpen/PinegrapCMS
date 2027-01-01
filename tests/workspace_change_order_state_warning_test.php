<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the card of a change says before an order is cancelled or
 * restored (includes/workspace/change_order_state_warning.php) and after it:
 * only what is true for that order, and no promise left once it is written.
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
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * Runs $script over an order whose facts stand in $f: order, ahead
 * (ws_order_money_ahead()), address, subs, cards, folder, membership, names
 * (the kinds this reader may read), mail_refused, restore.
 */
function _test_order_state_warning($script)
{
	return pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
define("EMAIL_ADDRESS", "shop@example.test");
$f = array("order" => array("id" => 7, "status" => "complete", "type" => "online", "user_id" => 3, "cancelled_at" => 0), "ahead" => null, "address" => "a@example.test", "subs" => array(),
	"cards" => 0, "folder" => array(), "membership" => array("action" => "none"), "names" => array("subscription", "product", "booking"), "mail_refused" => false, "restore" => array(), "refused" => false);
function lang($text) {
	if (!is_array($text)) { return $text; }
	$out = $text["string"];
	foreach ((array) ($text["vars"] ?? array()) as $at => $value) { $out = str_replace("{var:" . ($at + 1) . "}", $value, $out); }
	foreach ((array) ($text["suffix"] ?? array()) as $at => $value) { $out = str_replace("{suffix:" . ($at + 1) . "}", $value, $out); }
	return $out;
}
function db_item($sql) { return $GLOBALS["f"]["order"]; }
function db_value($sql) { return $GLOBALS["f"]["cards"]; }
function ws_order_money_out($order, $cents) { return "$" . $cents; }
function pg_order_cancellation_mail_on() { return true; }
function pg_order_cancellation_mails_customer($order) { return $order["type"] !== "marketplace"; }
function pg_subscriptions_ready() { return true; }
function pg_subscription_transition_allowed($from, $to) { return $from !== "cancelled"; }
function pg_subscription_product_code_sql() { return "1"; }
function db_items($sql) { return $GLOBALS["f"]["subs"]; }
function e($text) { return $text; }
function pg_order_folder_access_lines($id) { return array(); }
function pg_order_rights_user_id($order) { return 3; }
function pg_order_folder_access_back($lines, $user, $except) { return $GLOBALS["f"]["folder"]; }
function prepare_form_data_for_output($date, $type) { return $date; }
function ws_order_restock_warning($id, $values) { return empty($values["restock"]) ? "" : "2 units go back to the stock."; }
function ws_order_booking_warning($viewer, $id, $values) { return ""; }
function pg_order_status_move($from, $to) { return ($from === "cancelled") ? "restore" : "set"; }
function pg_order_restore_refused($id) { return $GLOBALS["f"]["refused"]; }
// The files the warning reads for itself stand in here.
$code = "";
foreach (array("change_order_state_warning" => array("require_once")) as $file => $cut) {
	$code .= preg_replace("/^\s*require_once\(PG_FUNCTIONS_DIR[^\n]*\n/m", "", substr(file_get_contents($pg_dir . "/includes/workspace/" . $file . ".php"), 5));
}
function pg_order_mail_address($id) { return $GLOBALS["f"]["address"]; }
function ws_order_money_ahead($id) { return $GLOBALS["f"]["ahead"]; }
function ws_change_warning_names($viewer, $kind, $id) { return in_array($kind, $GLOBALS["f"]["names"], true); }
function pg_order_membership_back($id) { return $GLOBALS["f"]["membership"]; }
function pg_order_membership_cancel_effect($action, $end, $until) { return ($action === "close") ? array("text" => array("string" => "The membership this order sold ends now.")) : null; }
function pg_order_subscriptions_running($id) { return $GLOBALS["f"]["subs"]; }
function pg_order_subscription_name($row) { return $row["product_name"]; }
function pg_order_state_cancel_mail_setting() { return true; }
function pg_order_state_restored_mail_due($order, $setting, $to) { return ($order["status"] === "complete") && pg_order_cancellation_mails_customer($order) && ($to !== ""); }
function pg_order_state_cancel_mail_refused($order, $at) { return $GLOBALS["f"]["mail_refused"]; }
function pg_order_restore_preview($id) { return array(); }
function pg_order_restore_sentences($id, $found) { return $GLOBALS["f"]["restore"]; }
eval($code);
$cancel = function ($values = array(), $step = false) { return ws_order_cancel_warning(array("id" => 1), 7, $values, $step); };
$restore = function ($to = "complete") { return ws_order_restore_warning(array("id" => 1), 7, $to); };
' . $script);
}

function test_order_state_warning_of_a_cancel_says_what_is_true_of_the_order()
{
	$out = _test_order_state_warning('
$out = array();
$f["ahead"] = array("amount" => "$7995", "where" => "The payment will NOT be refunded automatically.", "by_itself" => false);
$out["card"] = $cancel(array("restock" => true)); $out["step"] = $cancel(array(), true);
$f["ahead"] = array("amount" => "$7995", "where" => "Back the way it was paid, where the payment service can send it.", "by_itself" => true);
$out["service"] = $cancel();
$f["ahead"] = array("amount" => "", "where" => "Refund attempt 7 got no clear answer.", "by_itself" => false);
$out["attempt"] = $cancel();
$f["ahead"] = null; $out["unpaid"] = $cancel();
$f["address"] = ""; $out["counter"] = $cancel();
$f["address"] = "a@example.test"; $f["order"]["type"] = "marketplace"; $out["marketplace"] = $cancel();
$f["order"]["type"] = "online"; $f["order"]["status"] = "cancelled"; $out["gone"] = $cancel();
echo json_encode($out);');

	if ($out === null) {
		return;
	}

	pg_assert_same('To give back by hand: $7995. The payment will NOT be refunded automatically. The customer gets an e-mail. 2 units go back to the stock.', $out['card'] ?? null, json_encode($out));
	pg_assert_same('The customer gets an e-mail.', $out['step'], 'a chain names its money in its own question');
	pg_assert_contains('$7995 – Back the way it was paid', $out['service']);
	pg_assert_same('Refund attempt 7 got no clear answer. The customer gets an e-mail.', $out['attempt']);
	pg_assert_same('The customer gets an e-mail.', $out['unpaid'], 'no refund is promised where nothing came in');
	pg_assert_same('No e-mail is sent.', $out['counter'], 'nobody is written to without an address');
	pg_assert_same('No e-mail is sent.', $out['marketplace']);
	pg_assert_same('', $out['gone'], 'cancelled by somebody since: the press says it');
}

function test_order_state_warning_of_a_cancel_names_what_the_customer_loses()
{
	$out = _test_order_state_warning('
$f["cards"] = 2; $f["folder"] = array(9 => array("action" => "delete")); $f["membership"] = array("action" => "close");
echo json_encode(array($cancel()));');

	if ($out === null) {
		return;
	}

	foreach (array('The 2 gift cards this order issued stop working.', 'The folder access this order gave is taken back.', 'The membership this order sold ends now.') as $says) {
		pg_assert_contains($says, $out[0] ?? json_encode($out));
	}
}

// The card of an order already cancelled by it promises nothing any more.
function test_order_state_warning_stands_only_while_the_card_waits()
{
	$card = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php');

	pg_assert_contains("if (\$sees && \$pending && (\$type === 'order') && (\$action === 'update') && isset(\$values['status'])) {", $card);
	pg_assert_contains('ws_order_cancel_warning($viewer, (int) $row[\'record_id\'], $values, (int) ($row[\'chain_id\'] ?? 0) > 0)', $card);
	pg_assert_contains('ws_order_cancel_mails($order)', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_card.php'), 'the mark of a step asks the same');
}

/* ---- The subscriptions that end with the order ---- */

function test_order_state_warning_of_a_cancel_names_the_subscription()
{
	$out = _test_order_state_warning('
$f["subs"] = array(array("id" => 5, "product_name" => "Coffee box"));
$out = array($cancel()); $f["names"] = array(); $out[] = $cancel(); echo json_encode($out);');

	if ($out === null) {
		return;
	}

	pg_assert_contains('The subscription to Coffee box is cancelled too: its card is not charged again.', $out[0] ?? json_encode($out));
	pg_assert_contains('A linked subscription is cancelled too.', $out[1]);
	pg_assert_false(strpos($out[1], 'Coffee'), 'not named to who may not read it');
}

function test_order_state_warning_cancel_says_afterwards_what_became_of_the_subscription()
{
	$write = pg_test_function_source('ws_change_write_order');
	$told = strpos($write, "pg_order_subscriptions_cancel_texts(\$outcome['subscriptions'] ?? array())");

	pg_assert_true($told !== false, 'also one whose card is charged again');
	pg_assert_true($told > strpos($write, 'process_order_cancellation('));
	pg_assert_contains("array('subscription' => \$subscription_said['id'])", $write, 'read by the right to it');
}

/* ---- Restore ---- */

function test_order_state_warning_of_a_restore_is_restore_orders_question()
{
	$out = _test_order_state_warning('
$f["order"] = array("status" => "cancelled", "cancelled_at" => 100) + $f["order"];
$f["restore"] = array(array("text" => "3 units are taken from the stock again.", "names" => array("product" => 0)), array("text" => "$50 was paid back.", "names" => array("receipt" => 0)));
$out = array("all" => $restore());
$f["names"][] = "receipt"; $out["books"] = $restore();
$f["mail_refused"] = true; $f["restore"] = array(); $out["unheard"] = $restore();
$f["refused"] = true; $out["refused"] = $restore();
$f["refused"] = false; $f["order"]["status"] = "complete"; $out["set"] = $restore("exported");
echo json_encode($out);');

	if ($out === null) {
		return;
	}

	pg_assert_same('The customer gets an e-mail. 3 units are taken from the stock again. Restore Order on the order\'s screen lists what else it cannot give back.', $out['all'] ?? null, json_encode($out));
	pg_assert_same('The customer gets an e-mail. 3 units are taken from the stock again. $50 was paid back.', $out['books']);
	pg_assert_same('No e-mail is sent.', $out['unheard'], 'who never heard of the cancel is not told that the order stands');
	pg_assert_same('', $out['refused'], 'the press says why');
	pg_assert_same('', $out['set'], 'no restore, no question');
}

function test_order_state_warning_of_a_restore_is_on_the_card()
{
	pg_assert_contains("ws_order_restore_warning(\$viewer, (int) \$row['record_id'], (string) \$values['status'])", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php'));
	pg_assert_contains('ws_order_restore_mails(', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_card.php'), 'a step of a chain is marked as one that mails');
}
