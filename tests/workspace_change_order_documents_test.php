<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an order's documents as changes an assistant proposes
 * (includes/workspace/change_order_documents.php): who may, what each does to
 * an order as it stands, which refusal an earlier step of a chain ends, and
 * that nothing is issued twice.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_documents.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_flow_returns.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/change_chain_scene.php');

function workspace_change_order_documents_test_state($steps, $order = array(), $invoice = null, $provider = 'x')
{
	return array('order' => $order + array('id' => 5, 'status' => 'complete', 'refunded_amount' => 0), 'invoice' => $invoice, 'waybill' => null, 'provider' => $provider, 'steps' => $steps);
}

function workspace_change_order_documents_test_facts($facts = array())
{
	return $facts + array('row' => null, 'addresses' => array(), 'waybills' => array('several' => false, 'rows' => array(), 'missing' => array(), 'waybill' => null), 'kept' => '', 'cash' => '', 'edoc' => false, 'returned' => null);
}

// The key, the step it runs and the document that is there.
function workspace_change_order_documents_test_plan($action, $state, $facts = array(), $values = array())
{
	$plan = ws_order_document_plan($action, $state, workspace_change_order_documents_test_facts($facts), $values);
	pg_assert_same($plan['run'] === '', $plan['why'] !== '', $action . ' runs or says why not');

	return array($plan['key'], $plan['run'], $plan['made']);
}

function test_workspace_change_order_documents_need_both_rights()
{
	$both = array('ecommerce' => true, 'erp' => true);

	pg_assert_same('', ws_order_documents_right_refusal($both, true));
	pg_assert_contains('right to the ERP', ws_order_documents_right_refusal(array('ecommerce' => true, 'erp' => false), true), 'the shop\'s right alone');
	pg_assert_contains('right to orders', ws_order_documents_right_refusal(array('ecommerce' => false, 'erp' => true), true), 'the ERP\'s right alone');
	pg_assert_same(lang('Your account can read the ERP but not change anything in it.'), ws_order_documents_right_refusal($both + array('erp_readonly' => true), true));
	pg_assert_same(lang('The ERP module is off.'), ws_order_documents_right_refusal($both, false));
	pg_assert_same('', ws_order_documents_refused(array(), 'order', 'ship'), 'another change is not asked');
	pg_assert_same('', ws_order_documents_refused(array(), 'erp_quote', 'invoice'), 'nor a quote\'s invoice');
}

function test_workspace_change_order_documents_are_a_persons_press()
{
	$types = pg_test_ws_change_types();

	foreach (ws_order_document_actions() as $action) {
		pg_assert_true(in_array($action, $types['order']['actions'], true), $action);
		pg_assert_same(3, ws_change_tier('order', $action, array(), $types), $action . ' is tier 3');
		pg_assert_contains("'" . $action . "'", pg_test_function_source('ws_assist_change_tier'), $action . ' for a job as well');
		pg_assert_same(in_array($action, array('waybill', 'label'), true) ? array('address_id') : (in_array($action, ws_order_money_actions(), true) ? array_keys(ws_order_money_fields_of($action)) : array()), array_keys(ws_change_fields_for($types['order'], $action)), $action);
		pg_assert_contains('Claude\'s proposal', ws_order_document_sentence($action));
		pg_assert_true((ws_order_document_way_back($action) !== '') && isset(ws_order_document_labels()[$action], ws_order_document_done_words()[$action]), $action . ' is told');
	}

	$apply = pg_test_function_source('ws_change_apply');
	pg_assert_contains("(\$by_kind !== '') && ws_change_document_is(\$type, \$action)", $apply, 'a tier, a leave, a job and an application are refused');
	pg_assert_contains('$as_job && ws_change_document_is($type, $action)', pg_test_function_source('ws_change_write'), 'so are a flow, a bulk and a scheduled change');
	pg_assert_contains("ws_order_documents_refused(\$viewer, \$type, (string) \$row['action'], (array) json_decode((string) \$row['fields'], true)) === ''", pg_test_function_source('ws_changes_map'), 'the button asks for the right');
	pg_assert_true(strpos(ws_order_document_way_back('edocument'), 'cannot be cancelled') !== false);
	pg_assert_true(strpos(ws_order_document_way_back('waybill'), 'no e-Delivery Note is sent') !== false);
}

function test_workspace_change_order_documents_invoice()
{
	$ready = array('invoice' => array('action' => 'invoice'));
	$outside = array('invoice' => array('action' => 'invoice:outside', 'reason' => 'Elsewhere.'));

	pg_assert_same(array('', 'invoice', null), workspace_change_order_documents_test_plan('invoice', workspace_change_order_documents_test_state($ready)));
	pg_assert_same(array('already', '', array('type' => 'invoice', 'id' => 9)), workspace_change_order_documents_test_plan('invoice', workspace_change_order_documents_test_state($ready, array(), array('id' => 9, 'status' => 'issued', 'full_number' => 'A1'))), 'the one there is given');
	pg_assert_same(array('', '', null), workspace_change_order_documents_test_plan('invoice', workspace_change_order_documents_test_state($outside)), 'the mark of an invoice written elsewhere is never pressed');
	pg_assert_same(array('order_cancelled', '', null), workspace_change_order_documents_test_plan('invoice', workspace_change_order_documents_test_state(array('invoice' => array('reason' => 'Cancelled.')), array('status' => 'cancelled'))));
}

function test_workspace_change_order_documents_edocument()
{
	$issued = array('id' => 9, 'status' => 'issued', 'full_number' => 'A1');
	$plan = function ($step, $invoice, $provider = 'x') {
		return workspace_change_order_documents_test_plan('edocument', workspace_change_order_documents_test_state(array('edoc' => $step), array(), $invoice, $provider));
	};

	pg_assert_same(array('no_invoice', '', null), $plan(array('state' => 'later', 'reason' => 'After.'), null));
	pg_assert_same(array('', '', null), $plan(array('state' => 'unavailable', 'reason' => 'None.'), null, ''), 'no provider: an invoice would not help');
	pg_assert_same(array('', '', null), $plan(array('state' => 'later', 'reason' => 'After.'), array('status' => 'draft') + $issued), 'a draft invoice is not issued by an earlier step');
	pg_assert_same(array('', 'edoc_send', null), $plan(array('state' => 'ready', 'action' => 'edoc_send'), $issued));
	pg_assert_same(array('', 'edoc_submit', null), $plan(array('state' => 'ready', 'action' => 'edoc_submit'), $issued), 'a draft at the provider is handed over');
	pg_assert_same(array('already', '', array('type' => 'invoice', 'id' => 9)), $plan(array('state' => 'waiting', 'action' => 'edoc_poll'), $issued), 'sent and waiting is not sent again');
}

function test_workspace_change_order_documents_waybill()
{
	$state = function ($action, $status = 'complete') {
		return workspace_change_order_documents_test_state(array('waybill' => array('action' => $action, 'reason' => 'The next one is 7.')), array('status' => $status));
	};
	$one = array('addresses' => array(7), 'waybills' => array('several' => false, 'rows' => array(), 'missing' => array(), 'waybill' => null));
	$note = array('id' => 30, 'status' => 'issued', 'full_number' => 'W1');
	$two = array('addresses' => array(6, 7, 8), 'waybills' => array('several' => true, 'missing' => array(7, 8), 'waybill' => null, 'rows' => array(
		array('ship_to_id' => 6, 'waybills' => array($note)), array('ship_to_id' => 7, 'waybills' => array()), array('ship_to_id' => 8, 'waybills' => array()))));
	$plan = function ($state, $facts, $address = 0) {
		return workspace_change_order_documents_test_plan('waybill', $state, $facts, $address ? array('address_id' => $address) : array());
	};
	$found = array('already', '', array('type' => 'waybill', 'id' => 30));

	pg_assert_same(array('', 'waybill', null), $plan($state('waybill'), $one));
	pg_assert_same(array('', '', null), $plan($state('waybill'), $one, 99), 'another order\'s address');
	pg_assert_same(array('order_cancelled', '', null), $plan($state('', 'cancelled'), $one));
	pg_assert_same($found, $plan($state(''), array('waybills' => array('waybill' => $note) + $one['waybills']) + $one));
	pg_assert_same(array('', 'waybill:7-8', null), $plan($state('waybill:7-8'), $two, 7));
	pg_assert_same(array('waybill_turn', '', null), $plan($state('waybill:7-8'), $two, 8), 'the note of 7 comes first');
	pg_assert_same($found, $plan($state('waybill:7-8'), $two, 6));
}

function test_workspace_change_order_documents_unbill_and_return()
{
	$row = array('id' => 9, 'order_id' => 7, 'status' => 'issued', 'full_number' => 'A1', 'grand_total' => 1000, 'currency' => 'TRY');
	$cancelled = array('status' => 'cancelled');
	$cancel = array('reverse' => array('action' => 'invoice_cancel'));
	$form = array('reverse' => array('goto' => array('url' => 'add_erp_return.php?invoice_id=9')));
	$plan = function ($action, $steps, $order, $facts) use ($row) {
		$facts += array('row' => $row);

		return workspace_change_order_documents_test_plan($action, workspace_change_order_documents_test_state($steps, $order, ($facts['row']['status'] ?? '') === 'cancelled' ? null : $facts['row']), $facts);
	};
	$void = array('row' => array('status' => 'cancelled') + $row);

	pg_assert_same(array('', 'invoice_cancel', null), $plan('unbill', $cancel, $cancelled, array()));
	pg_assert_same(array('order_open', '', null), $plan('unbill', array(), array(), array()), 'after the order is cancelled');
	pg_assert_same(array('', '', null), $plan('unbill', array(), array(), array('kept' => 'At the tax office.')), 'cancelling the order would not help');
	pg_assert_same(array('', '', null), $plan('unbill', $cancel, $cancelled, array('cash' => 'No cash right.')));
	pg_assert_same(array('already', '', array('type' => 'invoice', 'id' => 9)), $plan('unbill', array(), $cancelled, $void));
	pg_assert_same(array('', '', null), $plan('unbill', array(), $cancelled, array('row' => array('status' => 'draft') + $row)));

	pg_assert_same(array('', 'invoice_return', null), $plan('return_inv', $form, $cancelled, array('kept' => 'At the tax office.')));
	pg_assert_same(array('', 'invoice_return', null), $plan('return_inv', $form, array('refunded_amount' => 1000), array('kept' => 'At the tax office.')), 'the whole sale refunded');
	pg_assert_same(array('order_open', '', null), $plan('return_inv', array(), array(), array('kept' => 'At the tax office.')));
	pg_assert_same(array('', '', null), $plan('return_inv', $cancel, $cancelled, array()), 'it can still be cancelled');
	pg_assert_same(array('', '', null), $plan('return_inv', array(), $cancelled, $void));
	pg_assert_same(array('already', '', array('type' => 'invoice', 'id' => 12)), $plan('return_inv', array(), $cancelled, array('returned' => array('id' => 12, 'status' => 'issued', 'full_number' => 'R1'))));
}

function test_workspace_change_order_documents_step_is_proposed_as()
{
	pg_assert_same('invoice', ws_order_document_action_of('invoice', 'invoice', false));
	pg_assert_same('', ws_order_document_action_of('invoice', 'invoice:outside', false));
	pg_assert_same('edocument', ws_order_document_action_of('edoc', 'edoc_submit', false));
	pg_assert_same('', ws_order_document_action_of('edoc', 'edoc_poll', false));
	pg_assert_same('waybill', ws_order_document_action_of('waybill', 'waybill:7-8', false));
	pg_assert_same('', ws_order_document_action_of('ewaybill', 'ewaybill', false));
	pg_assert_same('unbill', ws_order_document_action_of('reverse', 'invoice_cancel', true));
	pg_assert_same('return_inv', ws_order_document_action_of('reverse', '', true));
}

// The ERP as a page of its own: an order whose invoice is there or not, and a
// run that issues it.
function workspace_change_order_documents_test_scene($scene)
{
	return pg_test_change_chain('
define("ERP_ENABLED", true);
$GLOBALS["holds"] = array("ecommerce" => true, "erp" => true);
$GLOBALS["erp"] = array("invoice" => null, "sent" => false, "error" => "", "beside" => false, "auto" => false);
function erp_order_flow_state($id) {
	global $erp;
	$status = db_value("SELECT status FROM records WHERE id = " . (int) $id);
	if ($erp["auto"] && ($status === "complete") && !$erp["invoice"]) { $erp["invoice"] = 90; }
	$invoice = $erp["invoice"] ? array("id" => $erp["invoice"], "status" => "issued", "full_number" => "INV-90", "grand_total" => 1000, "currency" => "TRY") : null;
	return array("order" => array("id" => $id, "status" => $status), "invoice" => $invoice, "waybill" => null, "provider" => "x", "steps" => array(
		"invoice" => array("state" => $invoice ? "done" : "ready", "action" => ($invoice || ($status === "cancelled")) ? "" : "invoice", "reason" => ($status === "cancelled") ? "The order is cancelled." : ""),
		"edoc" => $erp["sent"] ? array("state" => "waiting", "action" => "edoc_poll") : ($invoice ? array("state" => "ready", "action" => "edoc_send") : array("state" => "later", "reason" => "Once the invoice is issued."))));
}
function erp_order_flow_run($id, $action, $user) {
	global $erp;
	$GLOBALS["did"][] = $action . " " . $id . " by " . $user;
	if ($erp["beside"]) { $erp["invoice"] = 91; return array("success" => false, "error" => "It was invoiced just now.", "messages" => array()); }
	if ($erp["error"] !== "") { return array("success" => false, "error" => $erp["error"], "messages" => array()); }
	if ($action === "invoice") { $erp["invoice"] = 90; } else { $erp["sent"] = true; }
	return array("success" => true, "error" => "", "messages" => array("Invoice INV-90 issued."), "made" => array("type" => "invoice", "id" => 90));
}
function ws_change_log($text) { log_activity($text); }
$invoice = array("type" => "order", "action" => "invoice", "id" => 7);
$send = array("type" => "order", "action" => "edocument", "id" => 7);
' . $scene);
}

function test_workspace_change_order_documents_chain_tags_each_document()
{
	$ran = workspace_change_order_documents_test_scene('$ids = propose(array($invoice, $send)); return array($ids, press(1, "step", 1), press(1, "step", 2));');

	if ($ran === null) {
		return;
	}

	pg_assert_true(is_array($ran['out'][0]), json_encode($ran['out'][0]));
	pg_assert_same('ok', $ran['out'][1][0]);
	pg_assert_same('ok', $ran['out'][2][0]);
	pg_assert_same(array('invoice 7 by 1', 'edoc_send 7 by 1'), $ran['did']);
	pg_assert_contains('1. <#invoice:90> – issued', implode("\n", $ran['told']), 'named by its tag');
	pg_assert_contains('2. <#invoice:90> – sent to the provider, waiting', implode("\n", $ran['told']));
	pg_assert_false(strpos(implode("\n", $ran['told']), 'INV-90') !== false, 'the channel reads no number');
}

function test_workspace_change_order_documents_chain_goes_on_once_mended()
{
	$ran = workspace_change_order_documents_test_scene('propose(array($invoice, $send)); $a = press(1, "step", 1); $GLOBALS["erp"]["error"] = "The provider is away."; $b = press(1, "step", 2); $was = steps();
$GLOBALS["erp"]["error"] = ""; return array($a, $b, $was, press(1, "again", 2), steps());');

	if ($ran === null) {
		return;
	}

	pg_assert_same('The provider is away.', $ran['out'][1][0]);
	pg_assert_same(array(1 => 'applied', 2 => 'failed'), array_combine(array(1, 2), array_values($ran['out'][2])));
	pg_assert_same('ok', $ran['out'][3][0]);
	pg_assert_same(array('applied', 'applied'), array_values($ran['out'][4]));
	pg_assert_same(1, count(array_keys($ran['did'], 'invoice 7 by 1', true)), 'invoiced once');
}

// The ERP invoices by itself as the order is completed.
function test_workspace_change_order_documents_finds_what_the_erp_issued()
{
	$ran = workspace_change_order_documents_test_scene('$GLOBALS["erp"]["auto"] = true; alter(9, "status", "cancelled");
$ids = propose(array(array("type" => "order", "id" => 9, "fields" => array("status" => "complete")), array("type" => "order", "action" => "invoice", "id" => 9)));
return array($ids, press(1, "step", 1), press(1, "step", 2), steps(), propose(array($invoice, $send)));');

	if ($ran === null) {
		return;
	}

	pg_assert_true(is_array($ran['out'][0]), 'the restore ends the refusal: ' . json_encode($ran['out'][0]));
	pg_assert_same('ok', $ran['out'][2][0]);
	pg_assert_same(array('applied', 'applied'), array_values($ran['out'][3]));
	pg_assert_false(in_array('invoice 9 by 1', $ran['did'], true), 'nothing is issued again');
	pg_assert_contains('<#invoice:90> – it was already there', implode("\n", $ran['told']));
	pg_assert_contains('INV-90', $ran['out'][4], 'a new proposal is told of it');
}

function test_workspace_change_order_documents_issued_beside_it_in_the_same_moment()
{
	$ran = workspace_change_order_documents_test_scene('propose(array($invoice, $send)); $GLOBALS["erp"]["beside"] = true; $a = press(1, "step", 1); return array($a, steps(), db_value("SELECT snapshot FROM ws_ai_changes WHERE id = 1"));');

	if ($ran === null) {
		return;
	}

	pg_assert_same('ok', $ran['out'][0][0]);
	pg_assert_same(array('applied', 'pending'), array_values($ran['out'][1]));
	pg_assert_same(array('type' => 'invoice', 'id' => 91), json_decode($ran['out'][2], true)['chain']['made']);
	pg_assert_same(array('invoice 7 by 1'), $ran['did']);
}

function test_workspace_change_order_documents_right_taken_before_the_press()
{
	$ran = workspace_change_order_documents_test_scene('$ids = propose(array($invoice, $send)); $GLOBALS["holds"]["erp"] = false; return array($ids, press(1, "step", 1), steps(), propose(array($invoice, $send)));');

	if ($ran === null) {
		return;
	}

	pg_assert_true(is_array($ran['out'][0]));
	pg_assert_contains('right to the ERP', $ran['out'][1][0]);
	pg_assert_same(array(), $ran['did']);
	pg_assert_contains('right to the ERP', $ran['out'][3], 'and it is not proposed');
}

function test_workspace_change_order_documents_no_door_but_the_press()
{
	$ran = workspace_change_order_documents_test_scene('$checked = ws_changes_input(array($invoice), 1, 3); $ids = ws_changes_store(array("id" => 1, "channel_id" => 3, "requested_by" => 1), 9, $checked["rows"]); $out = array();
foreach (array(true, "assist", "leave", "agent") as $by) { $out[] = ws_change_apply($me + $GLOBALS["holds"], $ids[0], $by)["error"]; }
return array($out, db_value("SELECT status FROM ws_ai_changes WHERE id = 1"));');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array_fill(0, 4, 'Only a person applies this change, with the button on its card.'), $ran['out'][0]);
	pg_assert_same('pending', $ran['out'][1]);
	pg_assert_same(array(), $ran['did']);
}

function test_workspace_change_order_documents_return_covers_the_rest()
{
	$ran = pg_test_php_run(<<<'PHP'
define('PG_ERP_ENTRY', true);
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_log_lang($text) { return lang($text); }
function log_activity($text) { }
function erp_money_out_currency($amount, $code) { return $code . ' ' . $amount; }
function erp_stock_shortage_warnings($id) { return array('short'); }
function erp_stock_fraction_warnings($id) { return array(); }
function erp_returnable_lines($id) { return array(array('id' => 1, 'line_total' => 500, 'remaining_qty' => '2.000'), array('id' => 2, 'line_total' => -100, 'remaining_qty' => '1.000')); }
function erp_invoice_return($data) { $GLOBALS['sent'][] = $data; return array('success' => true, 'invoice_id' => 12, 'full_number' => 'R1', 'error' => ''); }
$sent = array();
define('PG_FUNCTIONS_DIR', $pg_dir);
require $pg_dir . '/includes/erp/order_flow.php';
require_once $pg_dir . '/includes/erp/invoice_orders.php';
require_once $pg_dir . '/includes/erp/order_flow_returns.php';
$state = array('order' => array('status' => 'complete', 'refunded_amount' => 300), 'invoice' => array('id' => 9, 'grand_total' => 400, 'currency' => 'TRY'), 'steps' => array('reverse' => array('goto' => array('url' => 'add_erp_return.php?id=9'))));
$part = erp_order_flow_return_rest($state, 3);
$state['order']['refunded_amount'] = 400;
$whole = erp_order_flow_return_rest($state, 3);
$state['steps'] = array();
print json_encode(array($part['success'], $whole, erp_order_flow_return_rest($state, 3)['success'], $sent));
PHP
	);

	pg_assert_same(false, $ran[0], 'a part refund does not say which lines');
	pg_assert_same(array('type' => 'invoice', 'id' => 12), $ran[1]['made']);
	pg_assert_same(array('Return {var:1} created.', 'short'), $ran[1]['messages']);
	pg_assert_same(false, $ran[2], 'not offered by the card');
	pg_assert_same(1, count($ran[3]));
	pg_assert_same(array(1 => 2, 2 => 0), array_map('intval', $ran[3][0]['quantities']));
}

// On an invoice of several orders the rest is the order's own: its refund is
// measured by what it sold there, and the other orders' lines stay.
function test_workspace_change_order_documents_return_leaves_the_other_orders()
{
	$ran = pg_test_php_run(<<<'PHP'
define('PG_ERP_ENTRY', true);
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_log_lang($text) { return lang($text); }
function log_activity($text) { }
function erp_money_out_currency($amount, $code) { return $code . ' ' . $amount; }
function erp_stock_shortage_warnings($id) { return array(); }
function erp_stock_fraction_warnings($id) { return array(); }
function erp_invoice_shares_order($invoice, $order_id) { return ((int) $invoice['order_id'] === 0) && in_array((int) $order_id, array(1, 2), true); }
function erp_invoice_order_sold($invoice_id, $order_id) { return ((int) $order_id === 2) ? 300 : 400; }
function erp_returnable_lines($id) { return array(
	array('id' => 1, 'order_id' => 1, 'line_total' => 400, 'remaining_qty' => '4.000'),
	array('id' => 2, 'order_id' => 2, 'line_total' => 350, 'remaining_qty' => '2.000'),
	array('id' => 3, 'order_id' => 2, 'line_total' => -50, 'remaining_qty' => '1.000')); }
function erp_invoice_return($data) { $GLOBALS['sent'][] = $data; return array('success' => true, 'invoice_id' => 12, 'full_number' => 'R1', 'error' => ''); }
$sent = array();
define('PG_FUNCTIONS_DIR', $pg_dir);
require $pg_dir . '/includes/erp/order_flow.php';
require_once $pg_dir . '/includes/erp/order_flow_returns.php';
$state = array('order' => array('id' => 2, 'status' => 'complete', 'refunded_amount' => 299), 'invoice' => array('id' => 9, 'order_id' => 0, 'grand_total' => 700, 'currency' => 'TRY'), 'steps' => array('reverse' => array('goto' => array('url' => 'add_erp_return.php?id=9'))));
$part = erp_order_flow_return_rest($state, 3);
$state['order']['refunded_amount'] = 300;
$whole = erp_order_flow_return_rest($state, 3);
print json_encode(array($part['success'], $whole['success'], $sent));
PHP
	);

	pg_assert_same(false, $ran[0], 'a part refund of the order does not say which lines');
	pg_assert_same(true, $ran[1], 'the order was refunded in full');
	pg_assert_same(1, count($ran[2]));
	pg_assert_same(array(2 => 2, 3 => 0), array_map('intval', $ran[2][0]['quantities']));
}

// What the card says of a return names the order's own part of an invoice of
// several orders, and only a return of this order counts as made.
function test_workspace_change_order_documents_facts_are_the_orders_own()
{
	$ran = pg_test_php_run(<<<'PHP'
define('PG_API_PANEL', true);
define('PG_ERP_ENTRY', true);
define('PG_FUNCTIONS_DIR', $pg_dir);
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function erp_order_flow_invoice_row($order) { return array('id' => 9, 'order_id' => 0, 'status' => 'issued', 'issue_date' => '2026-12-01', 'grand_total' => 700); }
function erp_invoice_returns($id) { return array(array('id' => 11, 'full_number' => 'R1', 'status' => 'issued'), array('id' => 12, 'full_number' => 'R2', 'status' => 'issued')); }
function erp_invoice_returned_total($id) { return 350; }
function erp_edoc_invoice_cancellable($row) { return array('ok' => true, 'reason' => ''); }
function erp_invoice_receipt_count($id) { return 0; }
function erp_order_flow_cancel_refusal($receipts, $cash) { return ''; }
function erp_order_flow_returned_in_full($grand, $returned, $returns) { return $returned >= $grand; }
function erp_invoice_order_share($invoice, $order_id) { return ($order_id === 2) ? array('total' => 300, 'returned' => 300) : array('total' => 400, 'returned' => 50); }
function erp_order_flow_own_returns($returns, $order_id) { return array($returns[($order_id === 2) ? 0 : 1]); }
function erp_order_flow_shared_kept($invoice, $order_id, $share) { return 'also stands for others, ' . ($share['total'] - $share['returned']) . ' left'; }
require $pg_dir . '/includes/workspace/change_order_documents.php';
$out = array();
foreach (array(1, 2) as $id) {
	$facts = ws_order_document_facts('return_inv', array('order' => array('id' => $id), 'invoice' => array('id' => 9)), array('erp_cash' => true));
	$out[] = array($facts['share']['total'] - $facts['share']['returned'], $facts['returned']['id'] ?? null);
	$kept = $facts['kept'];
}
print json_encode(array_merge($out, array($kept)));
PHP
	);

	pg_assert_same(array(350, null), $ran[0], 'part of the first order came back');
	pg_assert_same(array(0, 11), $ran[1], 'the second is returned in full, by its own return invoice');
	pg_assert_same('also stands for others, 0 left', $ran[2], 'a cancel would take the invoice from the other orders');
}

// The screen's step names what it made; nothing it said before changes.
function test_workspace_change_order_documents_run_names_what_it_made()
{
	$run = pg_test_function_source('erp_order_flow_run');

	pg_assert_same(4, substr_count($run, "'made' =>"), 'the invoice, the note, the cancelled invoice and the shared end');
	pg_assert_contains("erp_order_flow_return_rest(\$state, (int) \$user_id)", $run);
}
