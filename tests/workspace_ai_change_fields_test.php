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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_change_fields.php');

function _ai_change_fields_source($file, $name)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
	$at = strpos($source, "\nfunction " . $name . '(');

	return ($at === false) ? '' : substr($source, $at, strpos($source, "\n}\n", $at) + 3 - $at);
}

/** What the kind's own check answers for these fields, null for a kind of the stand-in alone. */
function _ai_change_fields_kind_refusal($type, $action, $fields)
{
	if ($type === 'booking') {
		return (($action === 'update') && (ws_booking_move_asked($fields) || array_key_exists('notify', $fields)))
			? ws_booking_move_fields_refusal($fields)
			: ws_ai_agenda_booking_refusal($action, $fields, array('confirmed', 'cancelled'));
	}

	if ($type === 'group_members') {
		return ws_ai_cm_members_refusal(array('add' => $fields['add'] ?? '', 'remove' => $fields['remove'] ?? ''), $fields['opt_in'] ?? null, 1, $fields['add'] ?? array());
	}

	if ($type === 'message_file') {
		$move = ws_ai_wf_message_move($fields);

		return (($move['error'] === '') && ($move['what'] === 'cells') && empty($fields['version'])) ? 'version is required' : $move['error'];
	}

	return null;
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
		class S { public static $refuse = array(); public static $asked = array(); public static $checks = 0; public static $gate = array(); public static $open = false; public static $level = "propose"; public static $trial = 0; public static $kept = array(); }
		function ws_change_types() { return array(
			"product" => array("label" => "Product", "tag" => "product", "actions" => array("update", "create"), "required" => array("name"), "fields" => array(
				"name" => array("text", 100, "SKU", "name"), "short_description" => array("long", 100, "Product Name", "short_description"),
				"price" => array("money", 2147483647, "Price", "price"), "brand" => array("text", 100, "Brand", "brand"),
				"full_description" => array("long", 60000, "Full Description", "full_description"), "minimum_quantity" => array("int", array(0, 1000), "Min.", "minimum_quantity"))),
			"stock" => array("label" => "Stock", "tag" => "product", "actions" => array("update"), "fields" => array("quantity" => array("int", array(0, 1000), "Quantity", "quantity"))),
			"booking" => array("label" => "Booking", "tag" => "", "actions" => array("update", "create"), "required" => array("name"), "fields" => array(
				"status" => array("enum", array("confirmed", "requested", "cancelled"), "Status", "status"), "reason" => array("long", 500, "Reason", ""),
				"staff_id" => array("int", array(0, 99), "Staff member", "staff_id"), "start_at" => array("text", 30, "Time", "__start"),
				"notify" => array("bool", 0, "Tell the customer", ""), "name" => array("text", 100, "Name", "name"))),
			"group_members" => array("label" => "Members", "tag" => "", "actions" => array("update"), "fields" => array(
				"add" => array("text", 90, "Into the group", ""), "remove" => array("text", 90, "Out of the group", ""), "opt_in" => array("bool", 0, "Subscription", ""))),
			"message_file" => array("label" => "File", "tag" => "", "actions" => array("update"), "fields" => array(
				"version" => array("int", array(1, 99), "Version", ""), "cells" => array("text", 90, "Cells", ""), "content" => array("text", 90, "Text", ""),
				"replace" => array("bool", 0, "Replace", ""), "copy" => array("bool", 0, "Copy", ""))),
		); }
		function ws_change_fields_misread($changes) { return isset($changes[0]["fields"]["short_description"]) ? "changes[0]: no field short_description" : ""; }
		function ws_change_field_unknown($type, $action, $name) { return "no field " . $name; }
		function ws_change_fields_for($kind) { return $kind["fields"]; }
		function ws_ai_propose_refusal($row, $state, $type, $action, $id, $field, $value) { S::$asked[] = $field; return S::$refuse[$field] ?? ""; }
		function ws_changes_input($changes) { S::$checks++; $fields = $changes[0]["fields"];
			$why = _ai_change_fields_kind_refusal($changes[0]["type"], $changes[0]["action"], $fields);
			if ($why !== null) { return array("ok" => $why === "", "error" => ($why === "") ? "" : "changes[0]: " . $why, "rows" => ($why === "") ? array(array("fields" => array())) : array()); }
			$ok = ($changes[0]["action"] !== "create") || !empty($fields["name"]);
			return $ok ? array("ok" => true, "error" => "", "rows" => array(array("fields" => array()))) : array("ok" => false, "error" => "changes[0]: name is required", "rows" => array()); }
		function ws_change_card_told() { return array(); }
		function ws_change_told_to_others() { return false; }
		function ws_change_fields_typed() { return array(); }
		function ws_change_twins_told() { return ""; }
		function ws_off_sale_told() { return array(); }
		function ws_ai_viewer() { return null; }
		function ws_booking_move_half() { return ""; }
		function ws_assist_job() { return array("id" => 1, "actor_id" => 1, "trial" => S::$trial); }
		function ws_assist_making_names() { return array(); }
		function ws_assist_tr_propose_refusal() { return ""; }
		function ws_assist_trial_keep($row, $job, $change, $place = 0) { S::$kept[] = array($change["fields"], $place); }
		function ws_assist_held() { return array(); }
		function ws_assist_log() {}
		function ws_assist_told_keep() {}
		function ws_assist_gate($job, $type, $action, $id, $fields) { S::$gate[] = $fields; return (in_array("price", $fields, true) && !S::$open) ? "off" : S::$level; }
		' . _ai_change_fields_source('ai.php', 'ws_ai_propose_change') . _ai_change_fields_source('assist_jobs.php', 'ws_assist_tool_run')
		. _ai_change_fields_source('assist_jobs.php', 'ws_assist_change_refusal') . _ai_change_fields_source('assist_jobs.php', 'ws_assist_change_key')
		. _ai_change_fields_source('assist_trial.php', 'ws_assist_trial_propose')
		. _ai_change_fields_source('assist_words.php', 'ws_assist_words_note'));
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

// Where the job applies the change by itself its note names no person; where
// it only proposes, and in a talk, a person applies it.
function test_ai_change_fields_note_by_the_jobs_level()
{
	_ai_change_fields_load();
	$told = array();

	foreach (array('talk' => array(0, 'apply'), 'proposes' => array(1, 'propose'), 'applies' => array(1, 'apply')) as $name => $case) {
		$state = array();
		\pg_test_change_fields\S::$level = $case[1];
		$told[$name] = \pg_test_change_fields\ws_ai_propose_change(array('requested_by' => 1, 'channel_id' => 0, 'assist_job_id' => $case[0]), $state,
			array('type' => 'product', 'action' => 'update', 'id' => 5, 'fields' => '{"brand":"K"}'))['note'];
	}

	\pg_test_change_fields\S::$level = 'propose';
	\pg_test_change_fields\S::$gate = array();

	foreach (array('talk', 'proposes') as $name) {
		pg_assert_contains('Proposed, not done: it is shown under your answer and the person who asked applies it.', $told[$name], $name);
		pg_assert_contains('Then call answer, saying that you propose it.', $told[$name], $name);
	}

	pg_assert_same(false, strpos($told['applies'], 'the person who asked'));
	pg_assert_contains('the site writes beside your answer what becomes of it', $told['applies']);
	pg_assert_contains('neither that it is done nor that it waits', $told['applies']);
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

/** One propose_change call on record 3, as it is told; its fields as they are kept after it. */
function _ai_change_fields_on($type, $fields, &$state, $action = 'update')
{
	$told = _ai_change_fields_call(array('type' => $type, 'action' => $action, 'id' => ($action === 'create') ? 0 : 3, 'fields' => $fields), $state);

	$kept = array_values($state['proposals']['changes'] ?? array());

	return array($told, $kept[0]['fields'] ?? array());
}

// What an answer that found the change unkept leaves in the conversation.
function _ai_change_fields_answer_refused(&$state)
{
	$state['fields_refused'] = array_fill_keys(array_keys($state['proposals']['changes']), 1);
}

// Asked to cancel, with "tell the customer" beside it: refused in the same
// answer, by name, and the call without it is the card.
function test_ai_change_fields_cancelled_booking_with_notify()
{
	foreach (array(true, false) as $notify) {
		$state = array();
		list($told) = _ai_change_fields_on('booking', array('status' => 'cancelled', 'reason' => 'x', 'notify' => $notify), $state);
		pg_assert_same(lang('The customer is always told of a cancellation, so “Tell the customer” (notify) is not chosen for it. Leave it out.'), $told['error'] ?? json_encode($told));
		pg_assert_true(empty($state['proposals']['changes']), 'nothing half is kept');

		list($told, $kept) = _ai_change_fields_on('booking', array('status' => 'cancelled', 'reason' => 'x'), $state);
		pg_assert_contains('Proposed, not done', $told['note'] ?? json_encode($told));
		pg_assert_same(array('status' => 'cancelled', 'reason' => 'x'), $kept);
	}

	// Given after the cancellation: the card stands as it was.
	list($told, $after) = _ai_change_fields_on('booking', array('notify' => true), $state);
	pg_assert_contains('stands as it was', $told['error']);
	pg_assert_same($kept, $after);
	list($told, $after) = _ai_change_fields_on('booking', array('staff_id' => 4), $state);
	pg_assert_contains('stands as it was', $told['error'], 'a move beside a status');
	pg_assert_same($kept, $after, 'what stood is never taken out for a later call');
}

// The refused field leaves what is kept once the change is proposed again
// without it, it is named, and the other kept fields stay.
function test_ai_change_fields_refused_field_leaves_every_kind()
{
	foreach (array(
		array('booking', 'update', array('notify' => true), array('status' => 'cancelled'), array('status' => 'cancelled'), 'notify'),
		array('group_members', 'update', array('opt_in' => false), array('remove' => '5'), array('remove' => '5'), 'opt_in'),
		array('message_file', 'update', array('replace' => true), array('copy' => true), array('copy' => true), 'replace'),
		array('booking', 'create', array('notify' => true, 'reason' => 'x'), array('name' => 'Ann', 'status' => 'requested'), array('name' => 'Ann', 'status' => 'requested'), 'notify'),
	) as $case) {
		list($type, $action, $first, $again, $holds, $name) = $case;
		$state = array();
		list($told) = _ai_change_fields_on($type, $first, $state, $action);
		pg_assert_contains('no card stands', $told['note'] ?? json_encode($told), $type . ': half a change is no card');
		list($told) = _ai_change_fields_on($type, $again, $state, $action);
		pg_assert_true(isset($told['error']), $type . ': ' . json_encode($told));
		list($told, $kept) = _ai_change_fields_on($type, $again, $state, $action);
		pg_assert_contains('Taken out of it', $told['note'] ?? json_encode($told), $type);
		pg_assert_contains($name, $told['note'], $type);
		pg_assert_contains('Proposed, not done', $told['note'], $type);
		pg_assert_same($holds, $kept, $type);
		pg_assert_true(empty($state['fields_refused']), $type . ': it stands');
	}

	// The fields that were right stay, whichever the call names.
	$state = array();
	_ai_change_fields_on('message_file', array('version' => 7), $state);
	_ai_change_fields_on('message_file', array('replace' => true), $state);
	_ai_change_fields_answer_refused($state);
	pg_assert_same(array('version' => 7, 'replace' => true, 'cells' => 'A1'), _ai_change_fields_on('message_file', array('cells' => 'A1'), $state)[1]);
}

// Refused as the answer was written: a field that only waited leaves as well.
// Until then it waits for its pair.
function test_ai_change_fields_waiting_field_after_the_answer()
{
	$state = array();
	list($told, $kept) = _ai_change_fields_on('booking', array('notify' => false), $state);
	pg_assert_contains('Not proposed yet: no card stands for it. Still missing for this change', $told['note']);
	pg_assert_false(isset($told['card']) || isset($told['words']), 'no card is described');
	pg_assert_same(array('notify' => false, 'staff_id' => 4), _ai_change_fields_on('booking', array('staff_id' => 4), $state)[1], 'its pair comes');

	$state = array();
	_ai_change_fields_on('booking', array('notify' => false), $state);
	_ai_change_fields_answer_refused($state);
	pg_assert_same(array('status' => 'cancelled'), _ai_change_fields_on('booking', array('status' => 'cancelled'), $state)[1]);

	$source = pg_test_function_source('ws_ai_finish_answer');
	pg_assert_contains("\$state['fields_refused'] = array_fill_keys(array_column(\$settled['left'], 'key'), 1)", $source);
	pg_assert_contains("array('key' => \$key, 'name' =>", pg_test_function_source('ws_ai_new_settle'));
}

function test_ai_change_fields_let_go()
{
	$ok = function ($bad) {
		return function ($change) use ($bad) {
			return array('ok' => !array_intersect(array_keys($change['fields']), $bad) && isset($change['fields']['name']));
		};
	};
	$change = array('fields' => array('name' => 'a', 'x' => 1, 'y' => 2, 'z' => 3));

	pg_assert_same(array(), ws_ai_fields_let_go(false, $change, array('z'), $ok(array('x'))), 'not refused yet');
	pg_assert_same(array('x'), ws_ai_fields_let_go(true, $change, array('z'), $ok(array('x'))));
	pg_assert_same(array(), ws_ai_fields_let_go(true, $change, array('z'), $ok(array('z'))), 'the call\'s own field is refused, not dropped');
	pg_assert_same(array('x', 'y'), ws_ai_fields_let_go(true, $change, array('name'), $ok(array('x', 'y'))), 'two, and the one that was right stays');
	pg_assert_same('', ws_ai_fields_let_go_told('booking', array(), 'x'));
}

// A new record's lone value that does not fit is refused, not kept in it.
function test_ai_change_fields_new_record_lone_bad_value()
{
	$state = array();
	list($told) = _ai_change_fields_on('product', array('price' => 'cheap'), $state, 'create');
	pg_assert_true(isset($told['error']) && empty($state['proposals']['changes']), json_encode($told));
	list($told) = _ai_change_fields_on('product', array('price' => 5), $state, 'create');
	pg_assert_contains('no card stands for it until the rest is given', $told['note']);
	pg_assert_false(strpos($told["note"], 'saying that you propose it'), "it is not called proposed");
}

// A new record written field by field is one change of the job's limit, in a
// run and in its trial.
function test_ai_change_fields_new_record_is_one_change_of_the_limit()
{
	_ai_change_fields_load();
	$row = array('requested_by' => 1, 'channel_id' => 0, 'assist_job_id' => 1);

	foreach (array('a run' => 0, 'a trial' => 1) as $case => $trial) {
		\pg_test_change_fields\S::$trial = $trial;
		\pg_test_change_fields\S::$level = 'propose';
		\pg_test_change_fields\S::$open = true;
		$state = array('changes_max' => 1);
		$call = function ($args) use ($row, &$state) {
			return \pg_test_change_fields\ws_assist_tool_run($row, $state, 'propose_change', $args);
		};

		foreach (array('name' => 'MUG-1', 'brand' => 'K', 'price' => 1250) as $field => $value) {
			$told = $call(array('type' => 'product', 'action' => 'create', 'field' => $field, 'value' => $value));
			pg_assert_true(!empty($told['ok']), $case . ', ' . $field . ': ' . json_encode($told));
		}

		$list = $trial ? $state['trial_changes'] : $state['proposals']['changes'];
		pg_assert_same(array('name' => 'MUG-1', 'brand' => 'K', 'price' => 1250), $list['product:create:new']['fields'], $case);
		pg_assert_same(1, count($list), $case);
		$told = $call(array('type' => 'product', 'action' => 'update', 'id' => 5, 'field' => 'brand', 'value' => 'L'));
		pg_assert_contains('limit of 1 changes', $told['error'] ?? '', $case . ', a second change');
	}

	\pg_test_change_fields\S::$trial = 0;
	\pg_test_change_fields\S::$open = false;
	\pg_test_change_fields\S::$kept = array();
}
