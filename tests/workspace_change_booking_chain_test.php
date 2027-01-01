<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a booking in a chain of an assistant (includes/workspace/
 * change_booking_chain.php): cancelled together with the refund of its order,
 * and its link sent to the customer again.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_card.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_booking_chain.php');
require_once(__DIR__ . '/helpers/change_order_refund_scene.php');

// Booking 21 rests on order 7, booking 22 on none. $GLOBALS["money"] is what
// became of the order's money as the booking's page reads it.
function workspace_change_booking_chain_test_scene($scene)
{
	return pg_test_order_refund_scene('
take("change_booking_chain");
$GLOBALS["money"] = array("state" => "", "paid" => 5000, "back" => 0);
$GLOBALS["booking"] = array("asks" => true, "facts" => array()); $GLOBALS["takes"] = 21; $GLOBALS["answers"] = "sent"; $GLOBALS["mailed"] = false; $GLOBALS["goes"] = true;
db("INSERT INTO records (id, kind, title, status, order_id) VALUES (21, \'booking\', \'Ada\', \'confirmed\', 7), (22, \'booking\', \'Bo\', \'confirmed\', 0)");
function pg_booking_deposit_rows($rows) { return array_map(function ($row) { return $row + array("paid_at" => $GLOBALS["money"]["state"] === "unpaid" ? 0 : 1, "deposit_back" => $GLOBALS["money"]); }, $rows); }
function pg_booking_deposit_view($row) { $state = $GLOBALS["money"]["state"]; return array("state" => $state === "" ? "paid" : $state, "back" => $row["deposit_back"]); }
function pg_booking_link_again_open($row, $key, $now) { return $row["status"] === "confirmed"; }
function pg_booking_link_again_text($answer, $email = "") { return "link " . $answer; }
function pg_booking_link_again_send($id, $now) { $GLOBALS["did"][] = "link of " . $id; return $GLOBALS["answers"]; }
function pg_booking_message_mailed($id, $event, $since) { return $GLOBALS["mailed"]; }
function pg_booking_key() { return "key"; }
function pg_booking_mail_goes($action, $row) { return $GLOBALS["goes"]; }
$GLOBALS["kinds"]["booking"] = array("label" => "Booking", "tag" => "", "hangs" => array("order" => "order_id"), "actions" => array("create", "update", "email"), "names" => array("title"), "fields" => array("status" => array("text", 50, "Status", "status"), "reason" => array("text", 500, "Reason", "")),
	"check" => function ($record, $values, $action) { return ($action === "email") ? ws_booking_link_refusal($record) : ((($values["status"] ?? "") !== "" && $record["status"] === "cancelled") ? "It is cancelled already." : ""); },
	"write" => function ($record, $values, $action) {
		if ($action === "email") { return ws_booking_link_write($record); }
		$GLOBALS["did"][] = "booking " . $record["id"] . " " . $values["status"] . ", customer told";
		alter($record["id"], "status", $values["status"]);
		$GLOBALS["booking"] = null;
		return array("ok" => true, "error" => "", "id" => (int) $record["id"]);
	});
$cancel = array("type" => "booking", "id" => 21, "fields" => array("status" => "cancelled", "reason" => "Ill"));
$link = array("type" => "booking", "action" => "email", "id" => 21);
' . $scene);
}

function test_workspace_change_booking_chain_cancels_and_gives_the_money_back()
{
	$ran = workspace_change_booking_chain_test_scene('$ids = propose(array($cancel, $refund));
return array($ids, card(), press(1, "step", 1), press(1, "step", 2), steps());');

	if ($ran === null) {
		return;
	}

	pg_assert_true(is_array($ran['out'][0]), json_encode($ran));
	pg_assert_same(array('amount' => 5000, 'left' => 5000), $ran['out'][1], 'the booking is the first step\'s to cancel');
	pg_assert_same('ok', $ran['out'][2][0], json_encode($ran));
	pg_assert_same(array('ok', 'done', 2), $ran['out'][3], json_encode($ran));
	pg_assert_same(array('booking 21 cancelled, customer told', 'sent 5000 booking null', 'followed by 1'), $ran['did'], 'each once, the customer told once');
}

// The other way round the refund takes the booking with it, and the second
// step finds it done, whatever its reason.
function test_workspace_change_booking_chain_refund_first()
{
	$ran = workspace_change_booking_chain_test_scene('$ids = propose(array($refund, $cancel));
return array($ids, card(), press(1, "step", 1), press(1, "step", 2), steps());');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array('amount' => 5000, 'left' => 5000, 'cancel_booking' => true), $ran['out'][1], json_encode($ran));
	pg_assert_same(array('ok', 'done', 2), $ran['out'][3], json_encode($ran));
	pg_assert_same(array('sent 5000 booking true', 'followed by 1'), $ran['did'], 'it is not cancelled again');
}

function test_workspace_change_booking_chain_refuses_a_refund_of_nothing()
{
	$ran = workspace_change_booking_chain_test_scene('$none = array("id" => 22) + $cancel;
$out["none"] = propose(array($none, array("type" => "order", "action" => "refund")));
$out["none, another order"] = propose(array($none, $refund));
$GLOBALS["money"] = array("state" => "unpaid", "paid" => 0, "back" => 0); $out["unpaid"] = propose(array($cancel, $refund)); $out["unpaid, first"] = propose(array($refund, $cancel));
$GLOBALS["money"] = array("state" => "refunded", "paid" => 5000, "back" => 5000); $out["back"] = propose(array($cancel, $refund));
$GLOBALS["rights"]["order"] = false; $out["no right"] = propose(array($cancel, $refund)); $GLOBALS["rights"] = array();
$GLOBALS["rights"]["booking"] = false; $out["no booking"] = propose(array($cancel, $refund)); $GLOBALS["rights"] = array();
$GLOBALS["money"] = array("state" => "partly", "paid" => 5000, "back" => 2000); pay("refunded_amount = 2000"); $out["partly"] = propose(array($cancel, $refund));
return array($out, (int) db_value("SELECT COUNT(*) FROM ws_ai_changes"));');

	if ($ran === null) {
		return;
	}

	list($said, $kept) = $ran['out'];

	foreach (array('none' => 'chain[1]: This booking has no order', 'none, another order' => 'This booking has no order', 'unpaid' => 'chain[1]: Nothing was paid', 'unpaid, first' => 'chain[0]: Nothing was paid', 'back' => 'already been given back') as $case => $words) {
		pg_assert_contains($words, json_encode($said[$case]), $case);
		pg_assert_contains('Propose its cancellation on its own.', json_encode($said[$case]), $case);
	}

	pg_assert_same(false, strpos((string) json_encode($said['no right']), 'given back'), 'what became of the money is not told without the right');
	pg_assert_true(is_string($said['no right']) && is_string($said['no booking']), 'a chain gives no right');
	pg_assert_true(is_array($said['partly']), 'the rest can go back: ' . json_encode($said['partly']));
	pg_assert_same(2, $kept, 'a refused chain leaves nothing');
}

// The assistant's own tool says it before it asks for an order that was read,
// as there is none to read; a refund it only guesses is asked for its id.
function test_workspace_change_booking_chain_tool_says_there_is_no_order()
{
	$ran = workspace_change_booking_chain_test_scene('
function ws_ai_propose_refusal($row, $state, $type, $action, $id, $field, $value) { return ($id > 0) ? "" : "Do not guess ids."; }
function ws_change_measures_unsaid($kind, $fields) { return ""; }
function ws_ai_viewer($id) { return array("id" => (int) $id, "role" => 0); }
take("ai", array("ws_ai_changes_count", "ws_ai_change_out")); take("ai_standing", array("ws_ai_standing_id"));
take("ai_change_kinds", array("ws_ai_change_kinds_gate", "ws_ai_change_kinds_job", "ws_ai_change_kind_mapped")); take("ai_chain", array("ws_ai_chain_steps", "ws_ai_propose_chain"));
$say = function ($chain) { $state = array(); return ws_ai_propose_chain(array("requested_by" => 1, "channel_id" => 3), $state, array("chain" => $chain))["error"] ?? ""; };
$guess = array("type" => "order", "action" => "refund", "id" => 0);
$out = array($say(array(array("id" => 22) + $cancel, $guess)), $say(array($cancel, $guess)), $say(array($guess, $cancel)));
$GLOBALS["rights"]["booking"] = false; $out[] = $say(array(array("id" => 22) + $cancel, $guess));
return $out;');

	if ($ran === null) {
		return;
	}

	pg_assert_contains('chain[1]: This booking has no order', $ran['out'][0], json_encode($ran));
	pg_assert_contains('Do not guess ids.', $ran['out'][1], 'it has one to be read');
	pg_assert_contains('Do not guess ids.', $ran['out'][2]);
	pg_assert_false(strpos($ran['out'][3], 'no order') !== false, 'nor is it told of a booking the asker does not see');
}

function test_workspace_change_booking_chain_sends_the_link_again()
{
	$ran = workspace_change_booking_chain_test_scene('
$out["cancelled with it"] = propose(array($cancel, $link)); $out["asked"] = is_array(propose(array($here, $link)));
$out["pressed"] = array(press(1, "step", 1), press(1, "step", 2));
$GLOBALS["goes"] = false; $out["no mail"] = propose(array(array("fields" => array("title" => "More")) + $here, $link)); $GLOBALS["goes"] = true;
alter(21, "status", "requested"); $out["closed"] = propose(array(array("fields" => array("title" => "More")) + $here, $link));
$row = array("record_type" => "booking", "action" => "email", "record_id" => 21, "requested_by" => 1, "fields" => "[]");
$out["not taken for sent"] = ws_change_chain_already($row + array("snapshot" => "{}")); $GLOBALS["mailed"] = true;
$out["mailed before"] = ws_change_chain_already($row + array("snapshot" => "{}"));
foreach (array("sent", "closed", "no_mail", "failed") as $answer) { $GLOBALS["answers"] = $answer; $out["answers"][] = ws_booking_link_write(array("id" => 21)); }
return $out;');

	if ($ran === null) {
		return;
	}

	$out = $ran['out'];
	pg_assert_contains('link closed', json_encode($out['cancelled with it']), 'a cancelled booking has no link');
	pg_assert_true($out['asked']);
	pg_assert_same('ok', $out['pressed'][1][0], json_encode($ran));
	pg_assert_true(in_array('link of 21', $ran['did'], true));
	pg_assert_contains('link no_mail', json_encode($out['no mail']));
	pg_assert_contains('link closed', json_encode($out['closed']));
	pg_assert_same(null, $out['not taken for sent']);
	pg_assert_same(null, $out['mailed before'], 'a mail of before the press is not this one');
	pg_assert_same(array('', 'link closed', 'link no_mail', 'link failed'), array_column($out['answers'], 'error'));
	pg_assert_same(array(true, false, false, false), array_column($out['answers'], 'ok'));
}

// A person presses it every time, and no permission or job stands for them.
function test_workspace_change_booking_chain_link_asks_a_person()
{
	$types = ws_ai_agenda_kinds(true);

	pg_assert_true(in_array('email', $types['booking']['actions'], true));
	pg_assert_same(array(), ws_change_fields_for($types['booking'], 'email'), 'it holds no address');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('booking', 'email', array(), $types));
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_assist_change_tier('booking', 'email', array(), $types));

	// A quote's and an invoice's mail keep the class they had by their kind.
	foreach (array('erp_quote', 'erp_invoice') as $kind) {
		pg_assert_true(in_array($kind, ws_change_tier3_types(), true), $kind);
		pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier($kind, 'email', array(), $types), $kind);
		pg_assert_same(WS_TIER_IRREVERSIBLE, ws_assist_change_tier($kind, 'email', array(), $types), $kind);
	}
	pg_assert_true(ws_change_no_way_back(array('record_type' => 'booking', 'action' => 'email', 'fields' => '[]'), $types));
	pg_assert_same(array('lasting', 'mail'), array_column(ws_change_chain_marks(array('record_type' => 'booking', 'action' => 'email', 'record_id' => 21, 'fields' => '[]'), $types), 'key'));
}

function test_workspace_change_booking_chain_says_no_address()
{
	$types = ws_ai_agenda_kinds(true);
	$said = ws_change_decision_text($types, 'booking', 'email', array(), array(), array('id' => 21, 'name' => 'Ada Lovelace', 'email' => 'ada@example.com'), 21, array('ok' => true, 'id' => 21), '', false);

	pg_assert_contains('sent to the customer again', $said['body']);
	pg_assert_false(strpos(json_encode($said), 'Ada') !== false, $said['body']);
	pg_assert_false(strpos(json_encode($said), 'ada@') !== false, $said['body']);
	pg_assert_contains('not taken back', ws_booking_chain_warning('email', 21, array()));
	pg_assert_same('', ws_booking_chain_warning('update', 21, array('status' => 'done')));
	pg_assert_same('the link was sent again', ws_change_chain_does(array('record_type' => 'booking', 'action' => 'email')));
}

// Said before a refund is proposed at all: the model reads the booking first.
function test_workspace_change_booking_chain_guide_says_nothing_was_paid()
{
	$guide = pg_test_function_source('ws_ai_agenda_kinds');

	pg_assert_contains('without an order_id nothing was paid for it: say so, propose the cancellation alone, look for no order and ask for no number', $guide);
	pg_assert_contains('say that the customer gets the e-mail, never write the address', $guide);
}

// A booking made or confirmed writes to its customer at the press, so the
// card says it first, as it does of a cancellation.
function test_workspace_change_booking_chain_says_a_confirmation_is_mailed()
{
	$ran = workspace_change_booking_chain_test_scene('
foreach (array("pg_booking_message_action", "pg_booking_message_ways", "pg_booking_message_ways_now", "pg_booking_message_ahead_text") as $name) { eval(pg_test_function_text("includes/fn/booking_messages.php", $name)); }
function pg_privacy_shown_address($address) { return $address; }
function pg_booking_flow_mails($action) { return false; }
$GLOBALS["pdo"]->exec("CREATE TABLE bookings (id INT, name TEXT, email TEXT, phone TEXT, user_id INT, status TEXT, end_at INT)");
db("INSERT INTO bookings VALUES (31, \'Ada\', \'ada@example.com\', \'\', 0, \'requested\', 0), (32, \'Ada\', \'ada@example.com\', \'\', 0, \'held\', 0), (33, \'Ada\', \'ada@example.com\', \'\', 0, \'confirmed\', 0), (34, \'Bo\', \'\', \'\', 0, \'requested\', 0)");
$new = array("name" => "Ada", "email" => "ada@example.com");
$out = array();
foreach (array("made confirmed" => array("create", 0, array("status" => "confirmed") + $new), "made as a request" => array("create", 0, array("status" => "requested") + $new), "made without an address" => array("create", 0, array("status" => "confirmed", "name" => "Ada")),
	"request confirmed" => array("update", 31, array("status" => "confirmed")), "hold confirmed" => array("update", 32, array("status" => "confirmed")), "confirmed already" => array("update", 33, array("status" => "confirmed")), "no address" => array("update", 34, array("status" => "confirmed")), "done" => array("update", 31, array("status" => "done"))) as $case => $one) {
	$row = array("record_type" => "booking", "action" => $one[0], "record_id" => $one[1], "fields" => json_encode(array_map(function ($name, $to) { return array("name" => $name, "from" => null, "to" => $to); }, array_keys($one[2]), $one[2])));
	$out[$case] = array(ws_booking_chain_warning($one[0], $one[1], $one[2]), in_array("mail", array_column(ws_change_chain_marks($row, ws_change_types()), "key"), true));
}
return $out;');

	if ($ran === null) {
		return;
	}

	$told = 'The customer is told by e-mail.';
	$untold = 'The customer gets no e-mail or text about this. Please tell them yourself.';
	pg_assert_same(array(
		'made confirmed' => array($told, true), 'made as a request' => array('', false), 'made without an address' => array($untold, false),
		'request confirmed' => array($told, true), 'hold confirmed' => array($told, true), 'confirmed already' => array('', false), 'no address' => array($untold, false), 'done' => array('', false),
	), $ran['out'], json_encode($ran));
}

// Cancelling a booking that is over corrects the record and a hold's tells
// nobody, as Edit Booking says: nothing is left to tell the customer.
function test_workspace_change_booking_chain_says_when_a_cancel_tells_nobody()
{
	$ran = workspace_change_booking_chain_test_scene('
$texts = pg_test_function_text("includes/fn/booking_agenda.php", "pg_booking_cancel_tells_customer");
foreach (array("pg_booking_message_action", "pg_booking_message_ways", "pg_booking_message_ways_now", "pg_booking_message_ahead_text") as $name) { $texts .= "\n" . pg_test_function_text("includes/fn/booking_messages.php", $name); }
eval($texts);
function pg_privacy_shown_address($address) { return $address; }
function pg_booking_flow_mails($action) { return false; }
function pg_booking_cancel_order_read($booking) { return null; }
$GLOBALS["pdo"]->exec("CREATE TABLE bookings (id INT, name TEXT, email TEXT, phone TEXT, user_id INT, status TEXT, end_at INT)");
db("INSERT INTO bookings VALUES (31, \'Ada\', \'ada@example.com\', \'\', 0, \'confirmed\', 4000000000), (32, \'Ada\', \'ada@example.com\', \'\', 0, \'confirmed\', 1000), (33, \'Ada\', \'ada@example.com\', \'\', 0, \'held\', 4000000000), (34, \'Bo\', \'\', \'\', 0, \'confirmed\', 4000000000)");
$out = array();
foreach (array("to come" => 31, "over" => 32, "hold" => 33, "no address" => 34) as $case => $id) {
	$row = array("record_type" => "booking", "action" => "update", "record_id" => $id, "fields" => json_encode(array(array("name" => "status", "from" => "", "to" => "cancelled"))));
	$out[$case] = array(ws_booking_chain_warning("update", $id, array("status" => "cancelled")), in_array("mail", array_column(ws_change_chain_marks($row, ws_change_types()), "key"), true));
}
return $out;');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(
		'to come' => array('The customer is told by e-mail.', true),
		'over' => array('The booking has ended: cancelling corrects the record and sends the customer no message.', false),
		'hold' => array('', false),
		'no address' => array('The customer gets no e-mail or text about this. Please tell them yourself.', false),
	), $ran['out'], json_encode($ran));
}
