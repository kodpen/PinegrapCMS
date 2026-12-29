<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A step of a chain laid anew on a record that changed under it writes only
 * what the change alters: every other answer, cell, person, option or line
 * stays as it was corrected (includes/workspace/change_relaid.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_relaid.php');
require_once(__DIR__ . '/helpers/change_chain_scene.php');

function workspace_change_relaid_list($type, $from, $to, $now, $column = '__list')
{
	return ws_change_relaid_list(array($type, 0, '', $column), $from, $to, $now);
}

function test_workspace_change_relaid_answers_keep_what_was_corrected()
{
	$from = array('Name' => 'Ayse', 'Phone' => '111', 'City' => 'Izmir');
	$to = array('Name' => 'Ayse', 'Phone' => '111', 'City' => 'Ankara');

	pg_assert_same(array('Name' => 'Ayse', 'Phone' => '222', 'City' => 'Ankara'), ws_change_relaid_map($from, $to, array('Name' => 'Ayse', 'Phone' => '222', 'City' => 'Izmir')), 'the phone stays as it was corrected');
	pg_assert_same(array('Name' => 'Ayse', 'Phone' => '222', 'City' => 'Ankara'), ws_change_relaid_map($from, $to, array('Name' => 'Ayse', 'Phone' => '222', 'City' => 'Bursa')), 'a third value of its own answer is shown and asked');
	pg_assert_same(array('Name' => 'Ayse', 'City' => 'Ankara', 'Note' => ''), ws_change_relaid_map($from, $to, array('Name' => 'Ayse', 'City' => 'Izmir', 'Note' => '')), 'a field taken off the form and one put on it');
	pg_assert_same(array(5 => 'x', 7 => 'B'), ws_change_relaid_map(array(5 => '', 7 => 'b'), array(5 => '', 7 => 'B'), array(5 => 'x', 7 => 'b')), 'names that are numbers');
}

function test_workspace_change_relaid_lists_without_an_order()
{
	pg_assert_same(array(1, 4, 3), workspace_change_relaid_list('ids', array(1, 2), array(1, 3), array(1, 2, 4)), 'one goes, one comes, the one added by hand stays');
	pg_assert_same(array(2, 1), workspace_change_relaid_list('ids', array(1), array(1, 2), array(2, 1)), 'nothing left: as the record has it');
	pg_assert_same(array(3), workspace_change_relaid_list('ids', array(1), array(3), array(4)), 'one person for another is one value');
	pg_assert_same(array(2), workspace_change_relaid_list('ids', array(1, 2), array(2), array(2)), 'taken out by hand already');
	pg_assert_same(array(), workspace_change_relaid_list('ids', array(1), array(), array()));
	pg_assert_same(array('T1', 'T9', 'T2'), workspace_change_relaid_list('lines', array('T1'), array('T1', 'T2'), array('T1', 'T9')));
}

function test_workspace_change_relaid_lines_that_name_what_they_set()
{
	pg_assert_same(array('VAT: 20', 'City tax: 3'), workspace_change_relaid_list('lines', array('VAT: 18', 'City tax: 2'), array('VAT: 20', 'City tax: 2'), array('VAT: 18', 'City tax: 3'), '__taxes'));
	pg_assert_same(array('0: 1500', '50000: 0'), workspace_change_relaid_list('lines', array('0: 1000', '50000: 100'), array('0: 1500', '50000: 100'), array('0: 1200', '50000: 0'), '__base_rates'), 'one row for one amount');
	pg_assert_same(array('mon 16:00', 'tue'), workspace_change_relaid_list('lines', array('mon 14:00'), array('mon 16:00'), array('mon 15:00', 'tue'), '__offered_on'));
	pg_assert_same(array('2027-01-01', '2027-01-05 open 10:00-14:00'), workspace_change_relaid_list('lines', array('2027-01-05'), array('2027-01-05 open 10:00-14:00'), array('2027-01-01', '2027-01-05'), '__days'));
}

function test_workspace_change_relaid_lists_whose_order_counts()
{
	pg_assert_same(array('c.jpg', 'a.jpg', 'b.jpg', 'd.jpg'), workspace_change_relaid_list('images', array('a.jpg', 'b.jpg', 'c.jpg'), array('c.jpg', 'a.jpg', 'b.jpg'), array('a.jpg', 'b.jpg', 'c.jpg', 'd.jpg')), 'the new main picture is the first, the one added at the end stays there');
	pg_assert_same(array('b.jpg', 'a.jpg', 'n.jpg'), workspace_change_relaid_list('images', array('a.jpg', 'b.jpg'), array('a.jpg', 'n.jpg', 'b.jpg'), array('b.jpg', 'a.jpg')), 'an order set by hand stays where the change moves nothing');
	pg_assert_same(array('n.jpg', 'x.jpg', 'b.jpg'), workspace_change_relaid_list('images', array('a.jpg', 'b.jpg'), array('n.jpg', 'b.jpg'), array('x.jpg', 'a.jpg', 'b.jpg')), 'the main picture replaced');
	pg_assert_same(array('Open', 'Late', 'Busy', 'Done'), workspace_change_relaid_list('lines', array('Open', 'Done'), array('Open', 'Late', 'Done'), array('Open', 'Busy', 'Done'), '__choices'));
}

function test_workspace_change_relaid_lists_of_rows()
{
	$option = function ($attribute_id, $option_id) {
		return array('attribute_id' => $attribute_id, 'option_id' => $option_id);
	};
	$goods = function ($product_id, $quantity) {
		return array('product_id' => $product_id, 'quantity' => $quantity);
	};

	pg_assert_same(array($option(1, 12), $option(2, 22)), workspace_change_relaid_list('options', array($option(1, 11), $option(2, 21)), array($option(1, 12), $option(2, 21)), array($option(1, 11), $option(2, 22))), 'the size asked for, the color corrected by hand');
	pg_assert_same(array($option(1, 12), $option(2, 21)), workspace_change_relaid_list('options', array($option(1, 11), $option(2, 21)), array($option(1, 12), $option(2, 21)), array($option(1, 13), $option(2, 21))), 'one attribute never takes two');
	pg_assert_same(array($option(1, 11), $option(1, 13), $option(1, 12)), workspace_change_relaid_list('options', array($option(1, 11)), array($option(1, 11), $option(1, 12)), array($option(1, 11), $option(1, 13))), 'unless it holds several');
	pg_assert_same(array($goods(1, 5), $goods(2, 7), $goods(3, 1)), workspace_change_relaid_list('bundle_items', array($goods(1, 1), $goods(2, 2)), array($goods(1, 5), $goods(2, 2)), array($goods(1, 1), $goods(2, 7), $goods(3, 1))));
	pg_assert_same(array(array('form_field_id' => 4, 'value' => 'b'), array('form_field_id' => 5, 'value' => 'y')), workspace_change_relaid_list('sale_values',
		array(array('form_field_id' => 4, 'value' => 'a'), array('form_field_id' => 5, 'value' => 'x')),
		array(array('form_field_id' => 4, 'value' => 'b'), array('form_field_id' => 5, 'value' => 'x')),
		array(array('form_field_id' => 4, 'value' => 'a'), array('form_field_id' => 5, 'value' => 'y'))));
}

function test_workspace_change_relaid_steps_of_a_plan()
{
	$step = function ($id, $title, $done = false, $day = '') {
		return array('id' => $id, 'title' => $title, 'day' => $day, 'done' => $done);
	};
	$from = array($step(1, 'Pack'), $step(2, 'Drive'));

	pg_assert_same(array($step(1, 'Pack bags', true), $step(2, 'Drive', true)), workspace_change_relaid_list('objects', $from, array($step(1, 'Pack bags'), $step(2, 'Drive')), array($step(1, 'Pack', true), $step(2, 'Drive', true)), '__steps'), 'the title asked for, the ticks set meanwhile');
	pg_assert_same(array($step(1, 'Pack'), $step(0, 'Sleep'), $step(9, 'Eat'), $step(2, 'Drive')), workspace_change_relaid_list('objects', $from, array($step(1, 'Pack'), $step(0, 'Sleep'), $step(2, 'Drive')), array($step(1, 'Pack'), $step(9, 'Eat'), $step(2, 'Drive')), '__steps'));
	pg_assert_same(array($step(1, 'Pack'), $step(2, 'Drive'), $step(7, 'Sleep')), workspace_change_relaid_list('objects', $from, array($step(1, 'Pack'), $step(2, 'Drive'), $step(0, 'Sleep')), array($step(1, 'Pack'), $step(2, 'Drive'), $step(7, 'Sleep')), '__steps'), 'a step that is there already is not added twice');
}

// A submission whose answers, a table row whose cells and a page whose words
// one step sets, run through the chain's own presses.
function workspace_change_relaid_run($scene)
{
	return pg_test_change_chain('
$GLOBALS["held"] = array(20 => array("Name" => "Ann", "Phone" => "111", "E-mail" => "old@example.com"));
$GLOBALS["kinds"]["form"] = array("label" => "Form", "tag" => "form", "actions" => array("update", "reply"), "names" => array("title"),
	"fields" => array("answers" => array("answers", array(50, 500), "Answers", "__answers"), "cells" => array("answers", array(50, 500), "Cells", "__cells"), "words" => array("words", 500, "Words", "__words"), "message" => array("text", 500, "Message", "")),
	"record" => function ($id) {
		return array("id" => $id, "title" => "Ann") + array_fill_keys(array("__answers", "__cells", "__words"), $GLOBALS["held"][$id]);
	},
	"check" => function ($record, $values, $action) { return ""; },
	"write" => function ($record, $values, $action) {
		$GLOBALS["did"][] = $action . " " . json_encode($values);
		foreach (array("answers", "cells", "words") as $name) {
			foreach ((array) ($values[$name] ?? array()) as $key => $text) { $GLOBALS["held"][(int) $record["id"]][$key] = $text; }
		}
		return array("ok" => true, "error" => "", "id" => (int) $record["id"]);
	});
function ws_assist_pt_now($page, $was) {
	$out = array();
	foreach ((array) $was as $key => $text) { $out[$key] = isset($page[$key]) ? (string) $page[$key] : null; }
	return $out;
}
function step($position, $name, $from, $to, $status = "pending", $action = "update") {
	db_q("INSERT INTO ws_ai_changes (request_id, channel_id, message_id, requested_by, record_type, action, record_id, fields, snapshot, status, chain_id, chain_position) VALUES (1, 3, 9, 1, \'form\', ?, 20, ?, \'{}\', ?, 1, ?)",
		array($action, json_encode(array(array("name" => $name, "from" => $from, "to" => $to))), $status, $position));
}
function item($id) { return json_decode(db_value("SELECT fields FROM ws_ai_changes WHERE id = " . (int) $id), true)[0]; }
$was = $GLOBALS["held"][20];
' . $scene);
}

function test_workspace_change_relaid_again_writes_only_the_cards_answer()
{
	$ran = workspace_change_relaid_run('
step(1, "answers", $was, array("Name" => "Ann", "Phone" => "111", "E-mail" => "new@example.com"));
step(2, "message", null, "x");
$GLOBALS["held"][20]["Phone"] = "222";
$first = press(1, "step", 1);
$shown = item(1);
return array($first[1], $shown["from"], $shown["to"], press(1, "again", 1), $GLOBALS["held"][20], press(1, "again", 1)[0]);');

	if ($ran === null) {
		return;
	}

	$corrected = array('Name' => 'Ann', 'Phone' => '222', 'E-mail' => 'old@example.com');
	$wanted = array('E-mail' => 'new@example.com') + $corrected;
	ksort($wanted);
	$held = $ran['out'][4];
	ksort($held);
	pg_assert_same('stopped', $ran['out'][0]);
	pg_assert_same($corrected, $ran['out'][1], 'the card shows the record as it is');
	pg_assert_same('222', $ran['out'][2]['Phone'], 'and does not ask for the old phone back');
	pg_assert_same('ok', $ran['out'][3][0]);
	pg_assert_same($wanted, $held);
	pg_assert_contains('moved on', $ran['out'][5], 'the same card in a second window writes nothing');
}

function test_workspace_change_relaid_corrected_by_hand_to_what_the_card_wanted()
{
	$ran = workspace_change_relaid_run('
step(1, "answers", $was, array("Name" => "Ann", "Phone" => "111", "E-mail" => "new@example.com"));
step(2, "cells", array("Phone" => "111"), array("Phone" => "222"));
step(3, "words", array("Name" => "Ann"), array("Name" => "Anna"));
$GLOBALS["held"][20] = array("Name" => "Anna", "Phone" => "222", "E-mail" => "new@example.com");
return array(press(1, "step", 1), press(1, "step", 2), press(1, "step", 3), $GLOBALS["did"], steps());');

	if ($ran !== null) {
		pg_assert_same(array(array('ok', 'waiting', 1), array('ok', 'waiting', 2), array('ok', 'done', 3), array(), array(1 => 'applied', 2 => 'applied', 3 => 'applied')), $ran['out'], 'nothing left to change: each step says so and the chain goes on');
	}
}

function test_workspace_change_relaid_third_value_is_shown_and_asked()
{
	$ran = workspace_change_relaid_run('
step(1, "cells", array("Phone" => "111"), array("Phone" => "222"));
step(2, "words", array("Name" => "Ann"), array("Name" => "Anna"));
$GLOBALS["held"][20] = array("Name" => "Mary", "Phone" => "333", "E-mail" => "x@example.com");
return array(press(1, "step", 1)[1], item(1)["from"], item(1)["to"], press(1, "again", 1), press(1, "step", 2)[1], item(2)["from"], press(1, "again", 2), $GLOBALS["held"][20]);');

	if ($ran !== null) {
		pg_assert_same(array('stopped', array('Phone' => '333'), array('Phone' => '222'), array('ok', 'waiting', 1), 'stopped', array('Name' => 'Mary'), array('ok', 'done', 2), array('Name' => 'Anna', 'Phone' => '222', 'E-mail' => 'x@example.com')), $ran['out']);
	}
}

function test_workspace_change_relaid_field_gone_from_the_form()
{
	$ran = workspace_change_relaid_run('
step(1, "answers", $was, array("Name" => "Ann", "Phone" => "222", "E-mail" => "old@example.com"));
step(2, "words", array("Phone" => "111"), array("Phone" => "9"));
unset($GLOBALS["held"][20]["Phone"]);
$out = array(press(1, "step", 1), press(1, "again", 1), item(1)["to"]["Phone"], $GLOBALS["did"]);
db("UPDATE ws_ai_changes SET status = \'applied\' WHERE id = 1");
return array_merge($out, array(press(1, "step", 2)[1], press(1, "again", 2)[1], $GLOBALS["did"]));');

	if ($ran !== null) {
		$says = 'The form has no field named Phone that is filled here. The fields are: Name, E-mail.';
		pg_assert_same(array(array($says, 'stopped', 0), array($says, 'stopped', 0), '222', array(), 'stopped', 'stopped', array()), $ran['out'], 'said, and never taken for done');
	}
}

function test_workspace_change_relaid_a_reply_after_the_chain_corrected_the_address()
{
	$scene = '
$GLOBALS["address"] = "new@example.com";
function get_submitter_email_address($id) { return $GLOBALS["address"]; }
step(1, "answers", $was, array("Name" => "Ann", "Phone" => "111", "E-mail" => "new@example.com"), "%s");
db_q("INSERT INTO ws_ai_changes (request_id, channel_id, message_id, requested_by, record_type, action, record_id, fields, snapshot, status, chain_id, chain_position) VALUES (1, 3, 9, 1, \'form\', \'reply\', 20, ?, \'{}\', \'stale\', 1, 2)",
	array(json_encode(array(array("name" => "message", "from" => null, "to" => "Hello", "seen" => array("to" => "old@example.com", "reply" => 3, "request" => 0))))));
$says = ws_change_chain_relay(db_item("SELECT * FROM ws_ai_changes WHERE id = 2"), "The address changed.");
return array($says, item(2)["seen"]);';
	$ran = workspace_change_relaid_run(sprintf($scene, 'applied'));

	if ($ran === null) {
		return;
	}

	pg_assert_contains('Look at the values as they are now and try again.', $ran['out'][0]);
	pg_assert_same(array('to' => 'new@example.com', 'reply' => 3, 'request' => 0), $ran['out'][1], 'the card shows the corrected address and asks again; an answer given meanwhile still stops it');
	$ran = workspace_change_relaid_run(sprintf($scene, 'dismissed'));
	pg_assert_same('The address changed.', $ran['out'][0], 'an address nobody of this chain changed keeps the refusal');
	pg_assert_same('old@example.com', $ran['out'][1]['to']);
}
