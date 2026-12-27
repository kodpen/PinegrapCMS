<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a propose_change call that gives several fields of a record
 * (includes/workspace/ai_change_fields.php and ws_ai_propose_change()): one
 * call makes the change, every refused or missing field is named at once,
 * each field passes the checks a single one passes, and a list says which
 * long text it left out. The functions run in a namespace whose rights,
 * gate and whole check are the stand-ins below.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_new.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_fields.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_measures.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_moves.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_new_records.php');

function _ai_change_fields_source($file, $name)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
	$at = strpos($source, "\nfunction " . $name . '(');

	return ($at === false) ? '' : substr($source, $at, strpos($source, "\n}\n", $at) + 3 - $at);
}

function _ai_change_fields_load()
{
	static $loaded = false;

	if ($loaded) {
		return;
	}

	$loaded = true;

	// The kinds are written out: the real list reads the database.
	eval('namespace pg_test_change_fields;
		class S { public static $refuse = array(); public static $asked = array(); public static $checks = 0; public static $gate = array(); public static $open = false; }
		function ws_change_types() { return array(
			"product" => array("label" => "Product", "tag" => "product", "actions" => array("update", "create"), "required" => array("name"), "fields" => array(
				"name" => array("text", 100, "SKU", "name"), "short_description" => array("long", 100, "Product Name", "short_description"),
				"price" => array("money", 2147483647, "Price", "price"), "brand" => array("text", 100, "Brand", "brand"),
				"full_description" => array("long", 60000, "Full Description", "full_description"), "minimum_quantity" => array("int", array(0, 1000), "Min.", "minimum_quantity"))),
			"stock" => array("label" => "Stock", "tag" => "product", "actions" => array("update"), "fields" => array("quantity" => array("int", array(0, 1000), "Quantity", "quantity"))),
		); }
		function ws_change_fields_misread($changes) { return isset($changes[0]["fields"]["short_description"]) ? "changes[0]: no field short_description" : ""; }
		function ws_change_field_unknown($type, $action, $name) { return "no field " . $name; }
		function ws_change_fields_for($kind) { return $kind["fields"]; }
		function ws_ai_propose_refusal($row, $state, $type, $action, $id, $field, $value) { S::$asked[] = $field; return S::$refuse[$field] ?? ""; }
		function ws_changes_input($changes) { S::$checks++; $fields = $changes[0]["fields"]; $ok = ($changes[0]["action"] !== "create") || !empty($fields["name"]);
			return $ok ? array("ok" => true, "error" => "", "rows" => array(array("fields" => array()))) : array("ok" => false, "error" => "changes[0]: name is required", "rows" => array()); }
		function ws_change_card_told() { return array(); }
		function ws_change_told_to_others() { return false; }
		function ws_change_fields_typed() { return array(); }
		function ws_change_twins_told() { return ""; }
		function ws_off_sale_told() { return array(); }
		function ws_ai_viewer() { return null; }
		function ws_booking_move_half() { return ""; }
		function ws_assist_job() { return array("id" => 1, "actor_id" => 1); }
		function ws_assist_making_names() { return array(); }
		function ws_assist_tr_propose_refusal() { return ""; }
		function ws_assist_change_refusal() { return ""; }
		function ws_assist_held() { return array(); }
		function ws_assist_log() {}
		function ws_assist_told_keep() {}
		function ws_assist_gate($job, $type, $action, $id, $fields) { S::$gate[] = $fields; return (in_array("price", $fields, true) && !S::$open) ? "off" : "propose"; }
		' . _ai_change_fields_source('ai.php', 'ws_ai_propose_change') . _ai_change_fields_source('assist_jobs.php', 'ws_assist_tool_run'));
}

function _ai_change_fields_call($args, &$state)
{
	_ai_change_fields_load();
	\pg_test_change_fields\S::$asked = array();

	return \pg_test_change_fields\ws_ai_propose_change(array('requested_by' => 1, 'channel_id' => 0), $state, $args);
}

function test_ai_change_fields_new_product_in_one_call()
{
	$state = array();
	$told = _ai_change_fields_call(array('type' => 'product', 'action' => 'create', 'fields' => '{"name":"MUG-1","product_name":"Red mug","price":1250,"full_description":"<p>Red</p>","brand":"K","minimum_quantity":"2"}'), $state);

	pg_assert_true(!empty($told['ok']), json_encode($told));
	pg_assert_same(1, count($state['proposals']['changes']));
	pg_assert_same(array('name' => 'MUG-1', 'short_description' => 'Red mug', 'price' => 1250, 'full_description' => '<p>Red</p>', 'brand' => 'K', 'minimum_quantity' => '2'), reset($state['proposals']['changes'])['fields']);
	pg_assert_same(array('name', 'short_description', 'price', 'full_description', 'brand', 'minimum_quantity'), \pg_test_change_fields\S::$asked, 'each field passes the check of rights');
}

function test_ai_change_fields_one_field_a_call_goes_on()
{
	$state = array();

	foreach (array('name' => 'MUG-1', 'product_name' => 'Red mug', 'price' => '1250') as $field => $value) {
		$told = _ai_change_fields_call(array('type' => 'product', 'action' => 'create', 'field' => 'product.' . $field, 'value' => $value), $state);
		pg_assert_true(!empty($told['ok']), json_encode($told));
	}

	pg_assert_same(1, count($state['proposals']['changes']));
	pg_assert_same(array('name' => 'MUG-1', 'short_description' => 'Red mug', 'price' => '1250'), reset($state['proposals']['changes'])['fields']);
}

function test_ai_change_fields_every_refused_field_at_once()
{
	$state = array();
	\pg_test_change_fields\S::$refuse = array('brand' => 'not yours');
	$told = _ai_change_fields_call(array('type' => 'product', 'action' => 'create', 'fields' => array('name' => 'MUG-1', 'price' => '12.50', 'colour' => 'red', 'brand' => 'K')), $state);

	foreach (array('price - ', 'colour - no field colour', 'brand - not yours', 'Nothing of this call is kept', 'A product has these fields') as $words) {
		pg_assert_contains($words, $told['error']);
	}

	pg_assert_true(empty($state['proposals']), 'nothing is kept');

	// A reason they share is said once.
	\pg_test_change_fields\S::$refuse = array('brand' => 'unread', 'price' => 'unread');
	$told = _ai_change_fields_call(array('type' => 'product', 'action' => 'update', 'id' => 3, 'fields' => array('price' => 1, 'brand' => 'K')), $state);
	pg_assert_contains('price, brand - unread', $told['error']);
	\pg_test_change_fields\S::$refuse = array();
}

function test_ai_change_fields_missing_and_malformed()
{
	$state = array();
	$told = _ai_change_fields_call(array('type' => 'product', 'action' => 'create', 'fields' => array('price' => 5, 'brand' => 'K')), $state);
	pg_assert_contains('Still missing for the new record, give them in one call in fields: name.', $told['note']);

	pg_assert_same('fields is a JSON object of field => value.', _ai_change_fields_call(array('type' => 'product', 'action' => 'create', 'fields' => '{"name":'), $state)['error']);
	pg_assert_same(array('account_id', 'lines'), ws_ai_fields_missing('erp_quote', array(), array('lines' => array())));
	pg_assert_same(array('first_name or email'), ws_ai_fields_missing('contact', array('first_name', 'email'), array('phone' => '1')));
	pg_assert_same(array(), ws_ai_fields_missing('contact', array('first_name', 'email'), array('email' => 'a@b.c')));
}

// The stock is a kind of its own: alone it is one, beside others it is named.
function test_ai_change_fields_stock_beside_others()
{
	$state = array();
	$told = _ai_change_fields_call(array('type' => 'product', 'action' => 'update', 'id' => 3, 'fields' => array('price' => 5, 'quantity' => 9)), $state);
	pg_assert_contains('quantity - A product\'s stock is a change of its own', $told['error']);
	pg_assert_true(empty($state['proposals']));

	_ai_change_fields_call(array('type' => 'product', 'action' => 'update', 'id' => 3, 'fields' => array('stock' => 9)), $state);
	pg_assert_same(array('stock:update:3'), array_keys($state['proposals']['changes']));
}

// A job's permission is asked about every field of the call.
function test_ai_change_fields_job_gate_sees_every_field()
{
	_ai_change_fields_load();
	$state = array();
	$row = array('assist_job_id' => 1, 'requested_by' => 1, 'channel_id' => 0);
	$told = \pg_test_change_fields\ws_assist_tool_run($row, $state, 'propose_change', array('type' => 'product', 'action' => 'update', 'id' => 3, 'fields' => array('brand' => 'K', 'price' => 5)));

	pg_assert_same(array('brand', 'price'), \pg_test_change_fields\S::$gate[0]);
	pg_assert_contains('Outside the job\'s permission', $told['error']);
	pg_assert_contains('these fields: price.', $told['error']);
	pg_assert_true(empty($state['proposals']));

	$told = \pg_test_change_fields\ws_assist_tool_run($row, $state, 'propose_change', array('type' => 'product', 'action' => 'update', 'id' => 3, 'fields' => array('brand' => 'K', 'minimum_quantity' => 2)));
	pg_assert_true(!empty($told['ok']), json_encode($told));
}

// A job that sends an amount with a decimal mark reads how it is sent, and
// the next call takes it.
function test_ai_change_fields_job_is_told_how_money_is_sent()
{
	_ai_change_fields_load();
	\pg_test_change_fields\S::$open = true;
	$state = array();
	$row = array('assist_job_id' => 1, 'requested_by' => 1, 'channel_id' => 0);
	$call = function ($price) use (&$state, $row) {
		return \pg_test_change_fields\ws_assist_tool_run($row, $state, 'propose_change', array('type' => 'product', 'action' => 'update', 'id' => 3, 'fields' => json_encode(array('price' => $price, 'brand' => 'K'))));
	};

	foreach (array('31.00', '31,00', '$31,00') as $sent) {
		pg_assert_contains(' 3100', $call($sent)['error'] ?? '', $sent);
		pg_assert_true(empty($state['proposals']), $sent . ' leaves no card');
	}

	$told = $call('3100');
	\pg_test_change_fields\S::$open = false;
	pg_assert_true(!empty($told['ok']), json_encode($told));
	pg_assert_same('3100', reset($state['proposals']['changes'])['fields']['price']);
}

// The tools say so, and how an amount is written to a person.
function test_ai_change_fields_tools_lead_to_one_call()
{
	$tools = _ai_change_fields_source('ai.php', 'ws_ai_tools');
	pg_assert_contains('One call a record: give everything you set together in fields.', $tools);
	pg_assert_true(strpos($tools, 'Call it once per field') === false);
	pg_assert_contains('One call a record', _ai_change_fields_source('assist_jobs.php', 'ws_assist_tools'));
	pg_assert_contains('never speak of minor units', _ai_change_fields_source('ai.php', 'ws_ai_change_tool_guide'));
}

// A filled text left out of a list is not told as an empty one.
function test_ai_reads_name_the_texts_they_leave_out()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_reads.php');

	pg_assert_contains('full_description', ws_ai_reads_texts_left_out('products', true));
	pg_assert_contains('read_record', ws_ai_reads_texts_left_out('products', false));
	pg_assert_contains('description', ws_ai_reads_texts_left_out('product_groups', false));
	pg_assert_same('', ws_ai_reads_texts_left_out('product_groups', true), 'one group carries them');
	pg_assert_same('', ws_ai_reads_texts_left_out('orders', false));

	pg_assert_contains("['left_out'][] = (string) \$field;", _ai_change_fields_source('ai.php', 'ws_ai_tool_run'));
	pg_assert_contains("\$out['shortened']", _ai_change_fields_source('ai.php', 'ws_ai_record_present'));
}
