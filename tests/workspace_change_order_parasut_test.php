<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the invoice and delivery note of a site that writes them at
 * Paraşüt itself, as changes an assistant proposes
 * (includes/workspace/change_order_parasut.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_parasut.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/parasut.php');
require_once(__DIR__ . '/helpers/change_chain_scene.php');

function workspace_change_order_parasut_test_plan($action, $order = array(), $facts = array(), $values = array())
{
	$plan = ws_order_parasut_plan($action, $order + array('id' => 7, 'status' => 'complete', 'contact_id' => 3, 'parasut_invoice_id' => '', 'parasut_shipment_id' => '', 'custom_field_1' => '', 'custom_field_2' => ''),
		$facts + array('erp' => null, 'goods' => 1, 'others' => 0, 'identity' => '', 'unsure' => false), $values);
	pg_assert_same($plan['run'] === '', $plan['why'] !== '', $action . ' runs or says why not');

	return array($plan['key'], $plan['run'], $plan['made']);
}

function test_workspace_change_order_parasut_runs_the_buttons_checks()
{
	$there = array('type' => 'order', 'id' => 7);

	pg_assert_same(array('', 'invoice', null), workspace_change_order_parasut_test_plan('invoice'));
	pg_assert_same(array('', 'shipment', null), workspace_change_order_parasut_test_plan('waybill'));
	pg_assert_same(array('already', '', $there), workspace_change_order_parasut_test_plan('invoice', array('parasut_invoice_id' => '88')));
	pg_assert_same(array('already', '', $there), workspace_change_order_parasut_test_plan('waybill', array('parasut_shipment_id' => '89')));
	pg_assert_same(array('order_cancelled', '', null), workspace_change_order_parasut_test_plan('invoice', array('status' => 'cancelled')));
	pg_assert_same(array('', '', null), workspace_change_order_parasut_test_plan('invoice', array('contact_id' => 0)));
	pg_assert_same(array('', '', null), workspace_change_order_parasut_test_plan('waybill', array(), array('goods' => 0)), 'nothing to ship');
	pg_assert_same(array('', '', null), workspace_change_order_parasut_test_plan('waybill', array(), array('identity' => 'No tax number.')));
	pg_assert_same(array('', '', null), workspace_change_order_parasut_test_plan('waybill', array(), array(), array('address_id' => 4)), 'one note for the whole order');
	$shared = parasut_order_erp_invoice_shared(parasut_order_erp_invoice_record(null), array('full_number' => 'PGF2026000000003', 'edoc_status' => 'none'), 3);
	pg_assert_same(array('', '', null), workspace_change_order_parasut_test_plan('invoice', array(), array('erp' => $shared)), 'an order on an invoice of several orders is not invoiced by itself');
	pg_assert_same(array('', 'shipment', null), workspace_change_order_parasut_test_plan('waybill', array(), array('erp' => $shared)), 'its goods still ship by themselves');
	pg_assert_false(ws_order_parasut_road('label') || ws_order_parasut_road('unbill'), 'the other actions are not its own');
}

function workspace_change_order_parasut_test_scene($scene)
{
	return pg_test_change_chain('
define("ENABLE_PARASUT", true);
$GLOBALS["holds"] = array("ecommerce" => true, "erp" => false);
$GLOBALS["par"] = array("in_erp" => false, "invoice" => "", "error" => "");
$GLOBALS["pdo"]->exec("DROP VIEW orders");
$GLOBALS["pdo"]->exec("CREATE TABLE orders (id INT, status TEXT, type TEXT, contact_id INT, custom_field_1 TEXT, custom_field_2 TEXT, parasut_invoice_id TEXT, parasut_shipment_id TEXT)");
$GLOBALS["pdo"]->exec("CREATE TABLE order_items (id INT, order_id INT, product_id INT)");
$GLOBALS["pdo"]->exec("CREATE TABLE products (id INT, inventory TEXT)");
db("INSERT INTO orders VALUES (7, \'complete\', \'online\', 3, \'\', \'\', \'\', \'\')");
db("INSERT INTO order_items VALUES (1, 7, 1)"); db("INSERT INTO products VALUES (1, \'1\')");
function pg_order_item_active_sql() { return ""; }
function parasut_order_buttons_on() { return true; }
function parasut_order_documents_in_erp() { return $GLOBALS["par"]["in_erp"]; }
function parasut_order_erp_invoice($id) { return null; }
function parasut_order_invoice_unsure($kept) { return false; }
function parasut_order_status_refusal($status, $button) { return ""; }
function parasut_order_press_refusal($order, $button, $erp) { return ""; }
function parasut_order_shipment_unsure_refusal($kept) { return ""; }
function pg_order_tax($id, $contact) { return array("tax_number" => "1"); }
function _parasut_shipment_identity_refusal($field, $order, $number) { return ""; }
function parasut_create_invoice($id, &$notices) {
	$GLOBALS["did"][] = "parasut invoice " . $id;
	if ($GLOBALS["par"]["error"] !== "") { return array("success" => false, "error" => $GLOBALS["par"]["error"]); }
	db("UPDATE orders SET parasut_invoice_id = \'88\' WHERE id = " . (int) $id);
	return array("success" => true, "parasut_invoice_id" => "88", "edoc_kind" => "einvoice", "edoc_state" => "done");
}
function parasut_create_shipment($id, &$notices) { $GLOBALS["did"][] = "parasut shipment " . $id; db("UPDATE orders SET parasut_shipment_id = \'89\' WHERE id = " . (int) $id); return array("success" => true, "parasut_shipment_id" => "89"); }
function ws_change_log($text) { log_activity($text); }
$steps = array(array("type" => "order", "action" => "invoice", "id" => 7), array("type" => "order", "action" => "waybill", "id" => 7));
' . $scene);
}

function test_workspace_change_order_parasut_chain_presses_its_buttons_once()
{
	$ran = workspace_change_order_parasut_test_scene('$ids = propose($steps); $GLOBALS["par"]["error"] = "It is away."; $a = press(1, "step", 1); $GLOBALS["par"]["error"] = ""; return array($ids, $a, press(1, "again", 1), press(1, "step", 2), press(1, "step", 2), propose($steps));');

	if ($ran === null) {
		return;
	}

	pg_assert_true(is_array($ran['out'][0]), 'the order\'s right is enough, as for its buttons: ' . json_encode($ran['out'][0]));
	pg_assert_contains('It is away.', $ran['out'][1][0]);
	pg_assert_same('ok', $ran['out'][2][0], json_encode($ran));
	pg_assert_same('ok', $ran['out'][3][0]);
	pg_assert_same(array('parasut invoice 7', 'parasut invoice 7', 'parasut shipment 7'), $ran['did'], 'one failed, then one each');
	pg_assert_contains('already has a sales invoice', json_encode($ran['out'][5]));
	pg_assert_contains('<#order:7> – issued', implode("\n", $ran['told']), 'the order is named: the record is Paraşüt\'s');
}

function test_workspace_change_order_parasut_right_and_road()
{
	$ran = workspace_change_order_parasut_test_scene('$ids = propose($steps); $GLOBALS["holds"]["ecommerce"] = false; $a = press(1, "step", 1); $GLOBALS["holds"]["ecommerce"] = true; $said = ws_order_document_sentence("invoice"); $GLOBALS["par"]["in_erp"] = true; return array($a, press(1, "step", 1), ws_order_document_road("invoice"), $said);');

	if ($ran === null) {
		return;
	}

	pg_assert_contains('access to orders', $ran['out'][0][0]);
	pg_assert_true($ran['out'][1][0] !== 'ok', 'once the ERP writes them its own right is asked for');
	pg_assert_same('erp', $ran['out'][2]);
	pg_assert_contains('invoiced in Paraşüt on', $ran['out'][3]);
	pg_assert_same(array(), $ran['did']);
}
