<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an assistant is told of an order's documents
 * (includes/workspace/change_order_advice.php, change_chain_order.php): how
 * the invoice is taken back once the order is cancelled, a return invoice
 * refused where the invoice can be cancelled, the shop's own missing details
 * and a site without an e-document provider.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/organization_address.php');

// Orders 7 and 8 are open, 9 is cancelled. $erp says how the ERP stands.
function workspace_change_order_advice_test_scene($scene)
{
	return pg_test_change_chain('
define("ERP_ENABLED", true);
require_once(PG_FUNCTIONS_DIR . "/includes/fn/order_status.php");
require_once(PG_FUNCTIONS_DIR . "/includes/fn/organization_address.php");
db("CREATE VIEW orders AS SELECT id, status FROM records WHERE kind = \'order\'");
$GLOBALS["holds"] = array("ecommerce" => true, "erp" => true, "erp_cash" => true);
$GLOBALS["erp"] = array("invoice" => "issued", "provider" => "", "sent" => false, "receipts" => 0, "locked" => false, "refunded" => false, "waybill" => false, "warn" => "", "tax" => 100, "returns" => array());
foreach (array("ORGANIZATION_ADDRESS_1", "ORGANIZATION_ADDRESS_2", "ORGANIZATION_CITY", "ORGANIZATION_STATE", "ORGANIZATION_ZIP_CODE") as $name) { define($name, ""); }
function ws_order_ship_addresses($id) { return array(); }
function ws_order_ship_load() { }
function pg_returns_ready() { return false; }
function ws_order_money_now($id) { return array(); }
function ws_order_ship_refusal($status, $addresses, $values, $day) { return ""; }
function erp_invoice_returns($id) { return $GLOBALS["erp"]["returns"]; }
function erp_invoice_order_share($invoice, $order_id) { return null; }
function erp_invoice_returned_total($id) { return 0; }
function erp_invoice_shares_order($invoice, $order_id) { return false; }
function erp_order_flow_returned_in_full($grand, $returned, $count) { return false; }
function erp_invoice_receipt_count($id) { return $GLOBALS["erp"]["receipts"]; }
function erp_order_flow_cancel_refusal($receipts, $cash) { return ($receipts && !$cash) ? "Needs the cash right." : ""; }
function erp_lock_refusal($day) { return $GLOBALS["erp"]["locked"] ? "The books are locked." : ""; }
function erp_edoc_invoice_cancellable($row) { return $GLOBALS["erp"]["sent"] ? array("ok" => false, "reason" => "GIB has it.") : array("ok" => true, "reason" => ""); }
function erp_order_flow_actions() { return array("invoice" => array("Issue the Invoice"), "waybill" => array("Issue the Delivery Note"), "invoice_cancel" => array("Cancel the invoice")); }
function erp_order_flow_return_offered($state) { return !empty($state["steps"]["reverse"]["goto"]); }
function erp_order_flow_return_refusal($state) { return ""; }
function erp_order_flow_invoice_row($order) { global $erp; return $erp["invoice"] ? array("id" => 90, "status" => $erp["invoice"], "issue_date" => "2026-01-01", "grand_total" => 1000, "edoc_external_id" => $erp["sent"] ? "E1" : "") : null; }
function erp_order_flow_state($id) {
	global $erp;
	$status = db_value("SELECT status FROM records WHERE id = " . (int) $id);
	$order = array("id" => $id, "status" => $status, "tax" => $erp["tax"], "refunded_amount" => $erp["refunded"] ? 1000 : 0);
	$row = erp_order_flow_invoice_row($order);
	$steps = array("invoice" => $row ? array("label" => "Invoice", "state" => "done", "title" => "INV-90", "action" => "", "reason" => "")
		: array("label" => "Invoice", "state" => "ready", "title" => "", "action" => "invoice", "reason" => $erp["warn"], "warn" => $erp["warn"] !== "") + (isset($erp["told"]) ? array("told" => $erp["told"]) : array()));
	if ($erp["provider"] !== "") {
		$steps["edoc"] = array("label" => "e-Invoice", "state" => $erp["sent"] ? "done" : "later", "title" => "", "action" => "", "reason" => "");
		$steps["ewaybill"] = array("label" => "e-Delivery Note", "state" => "unavailable", "title" => "", "action" => "", "reason" => "x");
	}
	$steps["waybill"] = $erp["waybill"] ? array("label" => "Delivery Note", "state" => "done", "title" => "W-31", "action" => "", "reason" => "")
		: array("label" => "Delivery Note", "state" => "ready", "title" => "", "action" => "waybill", "reason" => "The note takes the items.");
	if ($row && ($erp["refunded"] || $erp["sent"]) && (($status === "cancelled") || $erp["refunded"])) { $steps["reverse"] = array("label" => "Return", "state" => "ready", "title" => "", "action" => "", "reason" => "", "goto" => array("url" => "add_erp_return.php")); }
	return array("order" => $order, "invoice" => $row, "waybill" => null, "provider" => $erp["provider"], "steps" => $steps);
}
take("change_chain_order");
function now($set = array(), $id = 7, $scopes = array("erp:read")) {
	$GLOBALS["erp"] = $set + $GLOBALS["erp"];
	$now = ws_change_order_now(ws_change_viewer_for_id(1), $id, $scopes);
	$now["documents"] = array_column($now["documents"] ?? array(), null, "step");
	return $now;
}
$cancel = array("type" => "order", "id" => 7, "fields" => array("status" => "cancelled"));
$unbill = array("type" => "order", "action" => "unbill", "id" => 7);
$return = array("type" => "order", "action" => "return_inv", "id" => 7);
' . $scene);
}

function test_workspace_change_order_advice_says_what_a_cancellation_opens()
{
	$ran = workspace_change_order_advice_test_scene('return array(now(), now(array("sent" => true, "provider" => "x")), now(array("sent" => false)), now(array("receipts" => 1)), now(array("locked" => true, "receipts" => 0)));');

	if ($ran === null) {
		return;
	}

	list($paper, $sent, $unsent, $paid, $locked) = $ran['out'];
	pg_assert_same('unbill', $paper['after_cancelled']['propose'] ?? null, 'paper');
	pg_assert_false(isset($paper['documents']['reverse']), 'nothing of it is possible yet');
	pg_assert_same(array('propose' => 'return_inv', 'note' => 'GIB has it.'), $sent['after_cancelled'], 'the tax office has it');
	pg_assert_same('unbill', $unsent['after_cancelled']['propose'], 'a provider that does not have it');
	pg_assert_same('unbill', $paid['after_cancelled']['propose'], 'the cash right takes its receipts off');
	pg_assert_same('return_inv', $locked['after_cancelled']['propose']);
}

function test_workspace_change_order_advice_says_nothing_where_nothing_opens()
{
	$ran = workspace_change_order_advice_test_scene('$out = array(now(array(), 9), now(array("invoice" => "")), now(array("invoice" => "draft")), now(array("invoice" => "cancelled")));
alter(8, "status", "incomplete"); $out[] = now(array("invoice" => "issued"), 8);
$GLOBALS["holds"]["reads"] = true; $out[] = now(); unset($GLOBALS["holds"]["reads"]);
$out[] = now(array(), 7, array()); $GLOBALS["holds"]["erp_cash"] = false; $out[] = now(array("receipts" => 1)); return $out;');

	if ($ran === null) {
		return;
	}

	foreach (array('cancelled already', 'no invoice', 'a draft', 'a cancelled invoice', 'an order that cannot be cancelled', 'a reader', 'no permission to the ERP') as $index => $case) {
		pg_assert_false(isset($ran['out'][$index]['after_cancelled']), $case);
	}

	pg_assert_same(array('why_not' => 'Needs the cash right.'), $ran['out'][7]['after_cancelled']);
	pg_assert_same('Read only.', $ran['out'][5]['documents']['waybill']['why_not'], 'a reader is told what stands in the way');
}

function test_workspace_change_order_advice_chain_takes_the_cancellation_not_the_return()
{
	$ran = workspace_change_order_advice_test_scene('$try = function ($set, $steps) { $GLOBALS["erp"] = $set + $GLOBALS["erp"]; return propose($steps); };
return array($try(array(), array($cancel, $return)), $try(array("refunded" => true), array($cancel, $return)), $try(array("refunded" => false, "provider" => "x"), array($cancel, $return)),
$try(array("provider" => ""), array($cancel, $unbill)), $try(array("provider" => "x", "sent" => true), array($cancel, $return)), $try(array(), array($cancel, $unbill)), $try(array("sent" => false, "provider" => ""), array($return, $cancel)));');

	if ($ran === null) {
		return;
	}

	foreach (array('paper', 'paper of a refunded order', 'a provider that does not have it') as $index => $case) {
		pg_assert_true(is_string($ran['out'][$index]), $case . ' takes no return invoice');
		pg_assert_contains('unbill in place of return_inv', $ran['out'][$index], $case);
		pg_assert_contains('chain[1]', $ran['out'][$index], $case);
	}

	pg_assert_true(is_array($ran['out'][3]), 'the invoice is cancelled: ' . json_encode($ran['out'][3]));
	pg_assert_true(is_array($ran['out'][4]), 'the tax office has it, so it is returned: ' . json_encode($ran['out'][4]));
	pg_assert_same('chain[1]: GIB has it.', $ran['out'][5]);
	pg_assert_contains('can still be cancelled', $ran['out'][6], 'a return by itself says what to do');
}

// A warning with words of its own for others is told in those alone, also
// beside the shop's own gap.
function test_workspace_change_order_advice_tells_a_warning_without_values()
{
	$ran = workspace_change_order_advice_test_scene('return array(now(array("invoice" => "", "warn" => "The account ACME holds 1234567808.", "told" => "The two differ.")));');

	if ($ran === null) {
		return;
	}

	$warning = $ran['out'][0]['documents']['invoice']['warning'] ?? '';
	pg_assert_contains('The two differ.', $warning);
	pg_assert_true((strpos($warning, 'ACME') === false) && (strpos($warning, '1234567808') === false), $warning);
}

function test_workspace_change_order_advice_names_the_shops_own_gap()
{
	$ran = workspace_change_order_advice_test_scene('$out = array(now(array("invoice" => "")), now(array("warn" => "Another tax number.")));
$me += $GLOBALS["holds"]; $GLOBALS["erp"]["warn"] = ""; $out[] = ws_order_documents_warning($me, "invoice", 7, array()); return $out;');

	if ($ran === null) {
		return;
	}

	$gap = pg_invoice_seller_gaps_text(array('address', 'number'));
	pg_assert_contains('shop\'s own', $gap);
	pg_assert_contains('Site Settings › General › Organization', $gap);
	pg_assert_same($gap, $ran['out'][0]['documents']['invoice']['warning']);
	pg_assert_same('invoice', $ran['out'][0]['documents']['invoice']['propose']);
	pg_assert_false(isset($ran['out'][0]['documents']['invoice']['why_not']), 'nothing refuses it');
	pg_assert_same('Another tax number. ' . $gap, $ran['out'][1]['documents']['invoice']['warning'], 'beside another warning');
	pg_assert_same(0, strpos($ran['out'][2], $gap), 'the card says it before the press');

	foreach (array(array('address', 'number'), array('address'), array('number')) as $gaps) {
		pg_assert_false(strpos(pg_invoice_seller_gaps_text($gaps), 'your') !== false, 'not the reader\'s, not the customer\'s');
	}
}

function test_workspace_change_order_advice_without_a_provider()
{
	$ran = workspace_change_order_advice_test_scene('return array(now(), now(array("waybill" => true)), ws_order_document_plan("edocument", erp_order_flow_state(7), array(), array())["why"], now(array("provider" => "x")));');

	if ($ran === null) {
		return;
	}

	list($open, $noted, $refused, $provider) = $ran['out'];
	pg_assert_contains('Site Settings › Accounting › E-Invoice', $open['documents']['edoc']['why_not']);
	pg_assert_same($open['documents']['edoc']['why_not'], $refused, 'a proposal is refused in the same words');
	pg_assert_contains('nor from the order\'s own screen', $open['documents']['ewaybill']['why_not']);
	pg_assert_contains('can be issued', $open['documents']['ewaybill']['why_not']);
	pg_assert_same(array('waybill', 'The note takes the items.'), array($open['documents']['waybill']['propose'], $open['documents']['waybill']['note']));

	pg_assert_contains('issued already', $noted['documents']['ewaybill']['why_not']);
	pg_assert_contains('issued already', $noted['documents']['waybill']['note']);
	pg_assert_false(isset($noted['documents']['waybill']['propose']));
	pg_assert_false(strpos(json_encode($ran['out']), 'W-31') !== false, 'no number is told');
	pg_assert_false(strpos(json_encode($provider), 'No e-document provider') !== false);
}
