<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The doors a chain of changes is proposed through: what an application is
 * asked for each step, how an assistant's call is read, what a flow's job may
 * put into one, and what the reader of an order says can be done to it now.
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

function test_workspace_change_chain_propose_an_applications_scopes_look_into_the_chain()
{
	$ran = pg_test_change_chain('
function ws_change_own_scope($kind) { return $kind["tag"] . ":read"; }
function ws_ai_type_scope($type) { return $type . "s:read"; }
take("proposals", array("ws_proposal_changes_flat", "ws_proposal_scopes", "ws_proposal_closed_change"));
$types = array("order" => array("tag" => "order"), "visit" => array("tag" => "visit"), "form" => array("tag" => "form"), "user" => array("tag" => "user_account"), "setting" => array("tag" => ""));
$chain = array("chain" => array(array("type" => "order"), array("type" => "form", "fields" => array("contact_id" => 3))));
return array(
	ws_proposal_scopes(array(array("type" => "visit"), $chain), $types),
	array_keys(ws_proposal_changes_flat(array(array("type" => "visit"), $chain, $chain))),
	ws_proposal_closed_change(array(array("type" => "visit"), $chain), $types),
	ws_proposal_closed_change(array(array("type" => "visit"), array("chain" => array(array("type" => "order"), array("type" => "setting")))), $types),
	ws_proposal_closed_change(array(array("chain" => array(array("type" => "order"), array("type" => "user")))), $types),
	ws_proposal_closed_change(array(array("chain" => array(array("chain" => array(array("type" => "user")))))), $types),
);');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array('visit:read', 'order:read', 'form:read', 'contacts:read'), $ran['out'][0], 'each step asks for its own kind');
	pg_assert_same(array('changes[0]', 'chain[0]', 'chain[1]', 'changes[2].chain[0]', 'changes[2].chain[1]'), $ran['out'][1]);
	pg_assert_same(array(-1, 1, 0, 0), array_slice($ran['out'], 2), 'a kind no application proposes is found inside a chain');
}

function test_workspace_change_chain_propose_an_assistants_call_is_read()
{
	$ran = pg_test_change_chain('
take("ai_standing", array("ws_ai_standing_id"));
take("ai_chain", array("ws_ai_chain_steps"));
return array(
	ws_ai_chain_steps(\'[{"type":" Order ","id":"7","fields":{"order.title":"B"},"reason":" why "},{"type":"visit","action":"CREATE","id":5,"fields":"{\"title\":\"V\"}","new":"v"},{"type":"visit","id":"step:2","fields":{"place":"Hall"}},{"type":"product","id":3,"fields":{"quantity":4}}]\'),
	ws_ai_chain_steps("no list"), ws_ai_chain_steps(null), count(ws_ai_chain_steps(array("x"))),
);');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(
		array('type' => 'order', 'action' => 'update', 'id' => 7, 'fields' => array('title' => 'B'), 'reason' => 'why'),
		array('type' => 'visit', 'action' => 'create', 'fields' => array('title' => 'V'), 'new' => 'v'),
		array('type' => 'visit', 'action' => 'update', 'id' => 'step:2', 'fields' => array('place' => 'Hall')),
		array('type' => 'stock', 'action' => 'update', 'id' => 3, 'fields' => array('quantity' => 4)),
	), $ran['out'][0]);
	pg_assert_same(array(array(), array(), 1), array_slice($ran['out'], 1));
}

function test_workspace_change_chain_propose_a_jobs_permission_holds_for_every_step()
{
	$ran = pg_test_change_chain('
function ws_assist_log($id, $kind, $more = array()) { $GLOBALS["log"][] = $kind; }
function ws_assist_tr_propose_refusal($type, $writing) { return ($type === "words") ? "Written with write_translation." : ""; }
function ws_assist_held() { return array(); }
function ws_assist_gate($job, $type, $action, $id, $fields, $area, $made) { $GLOBALS["gate"][] = array($type, $id, $made); return ($type === "secret") ? "deny" : "propose"; }
take("ai_standing", array("ws_ai_standing_id"));
take("ai_chain", array("ws_ai_chain_steps", "ws_assist_chain_refusal"));
$say = function ($steps, $state = array(), $job = array("id" => 1)) { return ws_assist_chain_refusal($job, $state, array("chain" => $steps)); };
$order = array("type" => "order", "id" => 7, "fields" => array("title" => "B"));
$place = array("type" => "visit", "id" => "step:1", "fields" => array("place" => "Hall"));
return array(
	$say(array($order, $place)), $GLOBALS["gate"],
	$say(array($order, array("type" => "secret", "id" => 2, "fields" => array("title" => "x")))),
	$say(array($order, array("type" => "words", "id" => 2, "fields" => array("title" => "x")))),
	$say(array($order, $place), array("record" => "order:7")),
	$say(array($order, $place), array("record" => "order:8")),
	$say(array($order, array("id" => 8) + $order), array("record" => "order:7")),
	$say(array($order, $place), array(), array("id" => 1, "trial" => 1)),
);');

	if ($ran === null) {
		return;
	}

	list($free, $gate, $secret, $words, $turn, $other, $beside, $trial) = $ran['out'];
	pg_assert_same('', $free);
	pg_assert_same(array(array('order', 7, false), array('visit', 0, true)), $gate, 'a record a step makes has no id to ask about');
	pg_assert_contains('chain[1]: outside the job\'s permission', $secret);
	pg_assert_contains('chain[1]: Written with', $words);
	pg_assert_same('', $turn);
	pg_assert_contains('only', $other);
	pg_assert_contains('chain[1]: this turn is about the record <#order:7>', $beside);
	pg_assert_contains('A trial', $trial);
}

function test_workspace_change_chain_propose_an_order_says_what_can_be_done_now()
{
	$ran = pg_test_change_chain('
define("ERP_ENABLED", true);
db("INSERT INTO records (id, kind, status) VALUES (5, \'order\', \'complete\')");
function pg_shipment_label_create_check($id) { return array("ok" => true, "code" => "", "error" => "", "driver" => "x"); }
function pg_order_status_move($from, $to) { return ($from === $to) ? "none" : (($to === "exported") ? "refuse" : "move"); }
require_once(PG_FUNCTIONS_DIR . "/includes/fn/organization_address.php");
function erp_order_flow_state($id) { return array("provider" => "parasut", "order" => array("id" => 5, "tax" => 0), "invoice" => null, "steps" => array(
	"invoice" => array("label" => "Invoice", "state" => "ready", "action" => "invoice", "reason" => ""),
	"waybill" => array("label" => "Waybill", "state" => "later", "action" => "", "reason" => "The invoice comes first."),
	"ewaybill" => array("label" => "e-Delivery Note", "state" => "ready", "action" => "ewaybill", "reason" => ""))); }
function erp_order_flow_invoice_row($order) { return null; }
function erp_order_flow_return_offered($state) { return false; }
function erp_order_flow_actions() { return array("invoice" => array("Create the invoice")); }
function ws_order_ship_addresses($id) { return array(array("id" => 1, "city" => "İzmir")); }
function pg_person_name($first, $last, $country = "") { return trim($first . " " . $last); }
function pg_shipment_label_rows($id) { return array(); }
function ws_order_ship_load() { }
function ws_order_ship_refusal() { return ""; }
function pg_order_ship_mark_read($id, $address) { return array("offered" => true); }
function pg_returns_ready() { return true; }
function pg_return_never_left_rooms($id, $lines) { return array(); }
function pg_return_staff_open($id, $type, $today) { return array("deliveries" => array(array("breach" => "window", "lines" => array(array("id" => 11, "name" => "Mug", "event" => "Kennel: December 30", "returnable" => 2), array("id" => 12, "name" => "Cup", "returnable" => 0)))), "unpaid" => false, "empty" => ""); }
function pg_return_staff_breach_text($breach) { return ($breach === "") ? "" : "Late."; }
function pg_withdrawal_line_name($name, $event) { return ($event === "") ? $name : $name . " - " . $event; }
take("change_return_open", array("ws_return_open_now"));
function ws_order_money_now($id) { return array(array("step" => "paid")); }
take("change_chain_order", array("ws_change_order_now", "ws_change_order_now_added"));
$who = array("id" => 1, "ecommerce" => true, "erp" => true);
return array(
	ws_change_order_now($who, 5, array("erp:read")),
	ws_change_order_now($who, 5, array("orders:read")),
	ws_change_order_now(array("erp" => false) + $who, 5, array("erp:read")),
	ws_change_order_now(array("reads" => true) + $who, 5, array("erp:read"))["documents"][2],
	ws_change_order_now(array("ecommerce" => false) + $who, 5, array("erp:read")),
	ws_change_order_now($who, 6, array("erp:read")),
	ws_change_order_now_added(array("id" => 5), $who, "visit", 5, array()),
	ws_change_order_now_added(array("error" => "no"), $who, "order", 5, array()),
);');

	if ($ran === null) {
		return;
	}

	$whole = $ran['out'][0];
	pg_assert_same(array('now' => 'complete', 'may_become' => array('cancelled')), $whole['status']);
	pg_assert_same(array('possible' => true, 'addresses_left' => 1), $whole['ship']);
	$label = array('step' => 'label', 'label' => 'Shipping Label', 'address_id' => 1, 'state' => 'ready', 'propose' => 'label');
	$money = array('step' => 'paid');
	pg_assert_same(array(
		$label,
		$money,
		array('step' => 'invoice', 'label' => 'Invoice', 'state' => 'ready', 'can' => 'Create the invoice', 'propose' => 'invoice'),
		array('step' => 'waybill', 'label' => 'Waybill', 'state' => 'later', 'why_not' => 'The invoice comes first.'),
		array('step' => 'ewaybill', 'label' => 'e-Delivery Note', 'state' => 'unavailable', 'why_not' => 'The e-Delivery Note is sent on the order\'s own screen, not from here.'),
	), $whole['documents']);
	pg_assert_same(array('possible' => true, 'deliveries' => array(array('lines' => array(array('order_item_id' => 11, 'product' => 'Mug - Kennel: December 30', 'returnable' => 2)), 'late' => 'Late.'))), $whole['return'], 'what can come back, by the numbers a return is proposed with');
	pg_assert_same(array($label, $money), $ran['out'][1]['documents'], 'an application without erp:read reads no document but the label, and the shop\'s money');
	pg_assert_same(array($label, $money), $ran['out'][2]['documents'], 'nor does a person without the ERP');
	pg_assert_false(isset($ran['out'][3]['can']) || isset($ran['out'][3]['propose']), 'whoever only reads the ERP is offered nothing');
	pg_assert_same(array(array(), array(), array('id' => 5), array('error' => 'no')), array_slice($ran['out'], 4));
}

// A chain that makes the task answers the request for one: the model is not
// told to propose it a second time.
function test_change_chain_propose_counts_a_step_as_the_task_asked_for()
{
	$step = array('type' => 'task', 'action' => 'create');

	pg_assert_same(true, ws_ai_changes_have(array('a' => array('chain' => array(array('type' => 'form', 'action' => 'reply'), $step))), 'task'));
	pg_assert_same(true, ws_ai_changes_have(array('a' => $step), 'task'));
	pg_assert_same(false, ws_ai_changes_have(array('a' => array('chain' => array(array('type' => 'form', 'action' => 'reply')))), 'task'));
	pg_assert_same(false, ws_ai_changes_have(array(), 'task'));
	pg_assert_contains("!ws_ai_changes_have((array) (\$state['proposals']['changes'] ?? array()), 'task')", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php'));
}
