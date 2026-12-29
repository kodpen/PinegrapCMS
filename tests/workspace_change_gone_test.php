<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The card of a proposed change whose record was deleted for good
 * (includes/workspace/change_gone.php): it says so and offers Dismiss alone,
 * by itself, on a change to many and in a chain.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_gone.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_cards.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_cards.php');
require_once(__DIR__ . '/helpers/change_chain_scene.php');
require_once(__DIR__ . '/helpers/chain_card.php');

function test_workspace_change_gone_card_offers_dismiss_alone()
{
	$entry = array('id' => 4, 'type' => 'product', 'type_label' => 'Product', 'action' => 'update', 'action_label' => '', 'record_html' => '', 'record_label' => 'Cup',
		'fields' => array(), 'count' => 1, 'status' => 'pending', 'warning' => 'Seen by all.', 'can_apply' => true, 'can_dismiss' => true, 'can_undo' => false, 'no_right' => false, 'for_good' => array('text' => 'x'), 'choices_html' => '<p></p>');
	$out = ws_change_gone_told(array(4 => true), array(9 => array($entry, array('id' => 5) + $entry)));

	pg_assert_same(array(false, true, 'The record is gone.', '', null), array($out[9][0]['can_apply'], $out[9][0]['can_dismiss'], $out[9][0]['blocked'], $out[9][0]['choices_html'], $out[9][0]['for_good']));
	pg_assert_same(true, $out[9][1]['can_apply'], 'the other card stays');

	// Whoever had no right to the kind reads why too, not that.
	$other = ws_change_gone_told(array(4 => true), array(9 => array(array('can_apply' => false, 'no_right' => true) + $entry)));
	pg_assert_same(array(false, 'The record is gone.'), array($other[9][0]['no_right'], $other[9][0]['blocked']));

	// Nor a row at a time on a card of work.
	$bulk = ws_change_gone_told(array(4 => true), array(9 => array(array('bulk' => array('work' => true, 'each' => true, 'take_out' => true, 'total' => 2)) + $entry)));
	pg_assert_same(array('work' => true, 'each' => false, 'take_out' => false, 'total' => 2), $bulk[9][0]['bulk']);
}

function test_workspace_change_gone_a_bulk_change_names_its_records()
{
	pg_assert_same(array(3, 5), ws_change_gone_named(array('type' => 'product', 'action' => 'update', 'scope' => 'ids', 'ids' => array('3', 5, 3))));
	pg_assert_same(array(3, 5), ws_change_gone_named(array('type' => 'product', 'action' => 'update', 'scope' => 'values', 'values' => array(3 => 'a', 5 => 'b'))));
	pg_assert_same(array(), ws_change_gone_named(array('type' => 'product', 'action' => 'update', 'scope' => 'all', 'values' => array())), 'it looks for its records at the press');
	pg_assert_same(array(), ws_change_gone_named(array('type' => 'product', 'action' => 'create', 'rows' => array(array('id' => 3)))), 'new records');
}

function test_workspace_change_gone_steps_that_wait_on_it_go_too()
{
	$step = function ($position, $status, $after = array()) {
		return array('id' => 10 + $position, 'chain_id' => 11, 'chain_position' => $position, 'status' => $status, 'snapshot' => json_encode(array('chain' => array('after' => $after))));
	};
	$steps = array($step(1, 'applied'), $step(2, 'pending'), $step(3, 'pending', array(2)), $step(4, 'pending', array(3)), $step(5, 'pending', array(1)));

	pg_assert_same(array(2, 3, 4), array_keys(ws_change_gone_steps($steps, array(12 => true))));
	pg_assert_same(array(), ws_change_gone_steps($steps, array(11 => true)), 'an applied step is done');
	pg_assert_same(array(), ws_change_gone_steps($steps, array()));
}

// Read from the database, and left as it was when a read fails.
function test_workspace_change_gone_is_read_from_the_table()
{
	$ran = pg_test_change_chain('
take("change_gone");
if (!function_exists("ws_bulk_work_is")) { function ws_bulk_work_is($spec) { return false; } }
propose(array(array("type" => "order", "id" => 7, "fields" => array("place" => "Hall")), array("type" => "visit", "action" => "create", "fields" => array("title" => "V", "order" => 7))));
$types = array("order" => array("table" => "records"), "lost" => array("table" => "no_such_table"));
$rows = function () { return db_items("SELECT * FROM ws_ai_changes ORDER BY id"); };
$there = ws_change_gone_ids($rows(), $types);
db("DELETE FROM records WHERE id = 7");
$gone = ws_change_gone_ids($rows(), $types);
$many = array("id" => 50, "record_type" => "order", "action" => "bulk", "status" => "pending", "record_id" => 0, "fields" => json_encode(array("type" => "order", "action" => "update", "scope" => "ids", "ids" => array(7))));
$bulk = ws_change_gone_ids(array($many), $types);
db("UPDATE ws_ai_changes SET status = \'dismissed\'");
return array($there, $gone, $bulk, ws_change_gone_ids($rows(), $types));');

	if ($ran !== null) {
		pg_assert_same(array(array(), array(1 => true), array(50 => true), array()), $ran['out']);
	}
}

function test_workspace_change_gone_reaches_every_card()
{
	$map = pg_test_function_source('ws_changes_map');
	pg_assert_true(strpos($map, 'ws_change_gone_told(') < strpos($map, 'ws_change_chain_entries('), 'before the steps of a chain are read');
	pg_assert_contains("empty(\$entry['record_gone']) && ws_assist_decider_may(", pg_test_function_source('ws_assist_decide_entries'), 'nor for the deciders of a job');
	pg_assert_contains("!empty(\$change['record_gone'])", pg_test_function_source('ws_talk_change_card'), 'the talk says why');

	$chain = array('state' => 'waiting', 'can_apply' => false, 'can_try' => false, 'can_leave' => true, 'asker' => 'Ada', 'steps' => array(array('gone' => true)));
	pg_assert_same('The record is gone.', ws_change_chain_why($chain));
}
