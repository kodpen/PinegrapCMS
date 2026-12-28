<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the shipping label of an order as a change an assistant proposes
 * (includes/workspace/change_order_label.php): the right it asks for, the
 * address it is for, and that a press buys one label or says why not.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_label.php');
require_once(__DIR__ . '/helpers/change_chain_scene.php');

function workspace_change_order_label_test_plan($check, $values = array(), $status = 'complete', $addresses = null, $rows = array())
{
	$addresses = $addresses ?? array(array('id' => 4, 'first_name' => 'Ada', 'last_name' => 'Ak', 'company' => '', 'city' => 'İzmir'));
	$plan = ws_order_label_plan($status, $addresses, $values, $check, $rows);
	pg_assert_same($plan['run'] === '', $plan['why'] !== '', 'it runs or says why not');

	return $plan;
}

// shipment_label.php opens to the order screen's right, the ERP's is not asked.
function test_workspace_change_order_label_asks_the_right_of_its_screen()
{
	pg_assert_same('', ws_order_documents_refused(array('ecommerce' => true, 'erp' => false), 'order', 'label'));
	pg_assert_true(ws_order_documents_refused(array('ecommerce' => false, 'erp' => true), 'order', 'label') !== '', 'the ERP\'s right does not open a label');
	pg_assert_contains('validate_ecommerce_access($user)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/shipment_label.php'), 'as its screen');
	pg_assert_same('ecommerce', ws_record_kinds()['label']['right'], 'and its tag');
}

function test_workspace_change_order_label_is_for_one_address()
{
	$two = array(array('id' => 4, 'first_name' => 'Ada', 'last_name' => 'Ak', 'company' => '', 'city' => 'İzmir'), array('id' => 5, 'first_name' => 'Can', 'last_name' => 'Er', 'company' => '', 'city' => 'Bursa'));
	$ok = array('ok' => true, 'code' => '', 'error' => '');

	pg_assert_same('label', workspace_change_order_label_test_plan($ok)['run'], 'the only one');
	$plan = workspace_change_order_label_test_plan(null, array(), 'complete', $two);
	pg_assert_contains('more than one address', $plan['why'], 'never the first of several');
	pg_assert_contains('5 (Can Er)', $plan['why'], 'they are named');
	pg_assert_same(false, strpos($plan['why'], 'Bursa'), 'and not where they are');
	pg_assert_same('label', workspace_change_order_label_test_plan($ok, array('address_id' => 5), 'complete', $two)['run']);
	pg_assert_contains('not one of this order', workspace_change_order_label_test_plan(null, array('address_id' => 9), 'complete', $two)['why']);
	pg_assert_contains('no shipping address', workspace_change_order_label_test_plan(null, array(), 'complete', array())['why']);
}

function test_workspace_change_order_label_says_why_not()
{
	$no = function ($code) { return array('ok' => false, 'code' => $code, 'error' => 'Because ' . $code . '.'); };
	$rows = array(array('id' => 30, 'state' => 'active', 'is_return' => 1), array('id' => 31, 'state' => 'cancelled', 'is_return' => 0), array('id' => 32, 'state' => 'active', 'is_return' => 0, 'came_back' => 1), array('id' => 33, 'state' => 'active', 'is_return' => 0, 'came_back' => 0));

	$plan = workspace_change_order_label_test_plan($no('label_exists'), array(), 'complete', null, $rows);
	pg_assert_same(array('already', array('type' => 'label', 'id' => 33)), array($plan['key'], $plan['made']), 'the label that goes with the parcel');
	$plan = workspace_change_order_label_test_plan($no('label_exists'));
	pg_assert_same(array('', null), array($plan['key'], $plan['made']), 'one that cannot be named is not said to be there');
	pg_assert_same('order_cancelled', workspace_change_order_label_test_plan($no('not_completed'), array(), 'cancelled')['key']);
	pg_assert_same('', workspace_change_order_label_test_plan($no('not_completed'), array(), 'incomplete')['key']);

	foreach (array('cod_not_collected', 'asked_before', 'refunded_before_sending', 'proof_waits') as $code) {
		pg_assert_contains('own screen', workspace_change_order_label_test_plan($no($code))['why'], $code . ' is confirmed by a person there');
	}

	pg_assert_same('Because no_driver.', workspace_change_order_label_test_plan($no('no_driver'))['why']);
}

// A shop of its own: addresses, and a service that makes, refuses or does not
// answer.
function workspace_change_order_label_test_scene($scene)
{
	return pg_test_change_chain('
$GLOBALS["holds"] = array("ecommerce" => true, "erp" => false);
$GLOBALS["shop"] = array("addresses" => array(4), "labels" => array(), "answer" => "", "asked" => false, "beside" => false, "cancels" => true);
function ws_order_ship_addresses($id) { return array_map(function ($one) { return array("id" => $one, "first_name" => "Ada", "last_name" => "Ak", "company" => "", "city" => "City " . $one); }, $GLOBALS["shop"]["addresses"]); }
function pg_person_name($first, $last, $country = "") { return trim($first . " " . $last); }
function pg_shipment_label_rows($id) { return isset($GLOBALS["shop"]["labels"][$id]) ? array(array("id" => $GLOBALS["shop"]["labels"][$id], "state" => "active", "is_return" => 0, "came_back" => 0)) : array(); }
function pg_shipment_label_create_check($id) {
	if (isset($GLOBALS["shop"]["labels"][$id])) { return array("ok" => false, "code" => "label_exists", "error" => "It has a label.", "driver" => "x"); }
	if ($GLOBALS["shop"]["asked"]) { return array("ok" => false, "code" => "asked_before", "error" => "The service did not say whether this label was created.", "driver" => "x"); }
	return array("ok" => true, "code" => "", "error" => "", "driver" => "x");
}
function pg_shipment_label_driver_name($driver) { return "Test Kargo"; }
function pg_label_can($driver, $what) { return $GLOBALS["shop"]["cancels"]; }
function pg_label_ready($driver) { return true; }
function pg_shipment_label_create($id, $user) {
	global $shop;
	$GLOBALS["did"][] = "label " . $id . " by " . $user;
	if ($shop["beside"]) { $shop["labels"][$id] = 91; return array("ok" => false, "error" => "It is being made.", "code" => "busy"); }
	if ($shop["answer"] === "unclear") { $shop["asked"] = true; return array("ok" => false, "error" => "Test Kargo did not say whether the label was created. Check the shipment there before trying again.", "unclear" => true); }
	if ($shop["answer"] !== "") { return array("ok" => false, "error" => $shop["answer"]); }
	$shop["labels"][$id] = 90;
	return array("ok" => true, "error" => "", "id" => 90, "number" => "TR123", "collect_text" => "");
}
function ws_change_log($text) { log_activity($text); }
$label = array("type" => "order", "action" => "label", "id" => 7);
' . $scene);
}

function test_workspace_change_order_label_press_buys_one_and_tags_it()
{
	$ran = workspace_change_order_label_test_scene('$first = array("type" => "order", "id" => 7, "fields" => array("title" => "Here")); $ids = propose(array($first, $label)); $card = db_value("SELECT fields FROM ws_ai_changes WHERE action = \'label\'");
return array($ids, press(1, "step", 1), press(1, "step", 2), press(1, "step", 2), $card, propose(array($label, $label)));');

	if ($ran === null) {
		return;
	}

	pg_assert_true(is_array($ran['out'][0]), json_encode($ran['out'][0]));
	pg_assert_same('ok', $ran['out'][2][0]);
	pg_assert_same(1, count(array_keys($ran['did'], 'label 4 by 1', true)), 'bought once however often it is pressed');
	pg_assert_contains('<#label:90> – label created', implode("\n", $ran['told']), 'its tag opens it');
	pg_assert_same(4, json_decode($ran['out'][4], true)[0]['to'], 'the card names the only address');
	pg_assert_contains('It has a label.', json_encode($ran['out'][5]), 'nor proposed again');
	pg_assert_false(strpos(implode("\n", $ran['told']), 'TR123') !== false, 'the channel reads no tracking number');
}

function test_workspace_change_order_label_several_addresses_are_asked_for()
{
	$ran = workspace_change_order_label_test_scene('$GLOBALS["shop"]["addresses"] = array(4, 5); $first = array("type" => "order", "id" => 7, "fields" => array("title" => "Here"));
$none = propose(array($first, $label)); $ids = propose(array($first, $label + array("fields" => array("address_id" => 5)))); return array($none, $ids, press(1, "step", 1), press(1, "step", 2));');

	if ($ran === null) {
		return;
	}

	pg_assert_contains('more than one address', json_encode($ran['out'][0]));
	pg_assert_same('ok', $ran['out'][3][0], json_encode($ran['out']));
	pg_assert_true(in_array('label 5 by 1', $ran['did'], true) && !in_array('label 4 by 1', $ran['did'], true), 'the one that was named');
}

function test_workspace_change_order_label_unclear_is_never_no_label()
{
	$ran = workspace_change_order_label_test_scene('propose(array(array("type" => "order", "id" => 7, "fields" => array("title" => "Here")), $label)); press(1, "step", 1);
$GLOBALS["shop"]["answer"] = "unclear"; $a = press(1, "step", 2); $GLOBALS["shop"]["answer"] = ""; return array($a, steps(), press(1, "again", 2));');

	if ($ran === null) {
		return;
	}

	pg_assert_contains('did not say whether the label was created', $ran['out'][0][0]);
	pg_assert_same('failed', array_values($ran['out'][1])[1]);
	pg_assert_contains('did not say whether', $ran['out'][2][0], 'pressed again it is not bought a second time');
	pg_assert_same(1, count(array_keys($ran['did'], 'label 4 by 1', true)));
}

function test_workspace_change_order_label_refused_then_mended_and_made_beside()
{
	$ran = workspace_change_order_label_test_scene('propose(array(array("type" => "order", "id" => 7, "fields" => array("title" => "Here")), $label)); press(1, "step", 1);
$GLOBALS["shop"]["answer"] = "No such postcode."; $a = press(1, "step", 2); $GLOBALS["shop"]["answer"] = ""; $GLOBALS["shop"]["beside"] = true; return array($a, press(1, "again", 2), json_decode(db_value("SELECT snapshot FROM ws_ai_changes WHERE action = \'label\'"), true)["chain"]["made"]);');

	if ($ran === null) {
		return;
	}

	pg_assert_same('No such postcode.', $ran['out'][0][0]);
	pg_assert_same('ok', $ran['out'][1][0], 'the label bought at the same moment is the one');
	pg_assert_same(array('type' => 'label', 'id' => 91), $ran['out'][2]);
}

function test_workspace_change_order_label_right_taken_and_no_other_door()
{
	$ran = workspace_change_order_label_test_scene('$first = array("type" => "order", "id" => 7, "fields" => array("title" => "Here")); $checked = ws_changes_input(array($label), 1, 3); $ids = ws_changes_store(array("id" => 1, "channel_id" => 3, "requested_by" => 1), 9, $checked["rows"]); $out = array();
foreach (array(true, "assist", "leave", "agent") as $by) { $out[] = ws_change_apply($me + $GLOBALS["holds"], $ids[0], $by)["error"]; }
$GLOBALS["holds"]["ecommerce"] = false; return array($out, ws_change_apply($me + $GLOBALS["holds"], $ids[0], "")["error"], propose(array($first, $label)));');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array_fill(0, 4, 'Only a person applies this change, with the button on its card.'), $ran['out'][0]);
	pg_assert_same('You do not have access to orders.', $ran['out'][1], 'taken away between proposing and pressing');
	pg_assert_contains('access to orders', json_encode($ran['out'][2]));
	pg_assert_same(array(), $ran['did']);
}

// What the card says before the press: that it may cost, and whether the
// service takes a cancellation.
function test_workspace_change_order_label_says_what_it_costs()
{
	$ran = workspace_change_order_label_test_scene('$read = ws_order_label_read(7, array()); $a = ws_order_label_warning($read); $GLOBALS["shop"]["cancels"] = false; $b = ws_order_label_warning($read); $GLOBALS["shop"]["labels"][4] = 90; return array($a, $b, ws_order_label_warning(ws_order_label_read(7, array())));');

	if ($ran === null) {
		return;
	}

	pg_assert_contains('Test Kargo', $ran['out'][0]);
	pg_assert_contains('may charge', $ran['out'][0]);
	pg_assert_contains('can be cancelled on the order\'s own screen', $ran['out'][0]);
	pg_assert_contains('only in its own panel', $ran['out'][1]);
	pg_assert_same('', $ran['out'][2], 'nothing is bought where the label is there');
}
