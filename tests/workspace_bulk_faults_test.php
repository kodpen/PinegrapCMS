<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rules of Workspace bulk changes (includes/workspace/bulk.php):
 * a lowered amount of money never ends at or below zero, a change that
 * reaches more records than one bulk change takes is refused instead of cut,
 * and the card's sample shows only records the person may change.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk.php');

function pg_test_ws_bulk_faults_code($function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/bulk.php');
	$start = strpos($source, 'function ' . $function . '(');

	pg_assert_true($start !== false, $function . ' exists');

	$end = strpos($source, "\nfunction ", $start + 1);

	return substr($source, $start, ($end === false) ? strlen($source) : $end - $start);
}

function test_ws_bulk_money_decrease_never_ends_at_zero()
{
	$price = array('money', 2147483647, 'Price', 'price');
	$add = array('operation' => 'add', 'value' => -1000.0, 'round' => '');
	$percent = array('operation' => 'percent', 'value' => -99.9, 'round' => '');

	pg_assert_same(null, ws_bulk_new_value($add, $price, array('id' => 1, 'price' => 500)), 'a price of 5.00 lowered by 10.00 is left as it was, not made free');
	pg_assert_same(null, ws_bulk_new_value($add, $price, array('id' => 1, 'price' => 1000)), 'a decrease that ends at exactly zero is left too');
	pg_assert_same(500, ws_bulk_new_value($add, $price, array('id' => 1, 'price' => 1500)), 'a decrease that stays above zero is written');
	pg_assert_same(null, ws_bulk_new_value($percent, $price, array('id' => 1, 'price' => 100)), 'a percentage that rounds a price to zero is left');
	pg_assert_same(null, ws_bulk_new_value(array('operation' => 'percent', 'value' => -50.0, 'round' => 'whole'), $price, array('id' => 1, 'price' => 80)), 'rounding to whole units never lands a lowered price on zero');
}

function test_ws_bulk_count_decrease_may_still_reach_zero()
{
	$quantity = array('int', array(0, 1000000), 'Quantity', 'inventory_quantity');

	pg_assert_same(0, ws_bulk_new_value(array('operation' => 'add', 'value' => -5.0, 'round' => ''), $quantity, array('id' => 1, 'inventory_quantity' => 3)), 'a count is not money: it may end at zero');
}

function test_ws_bulk_count_percent_is_rounded_never_cut()
{
	$quantity = array('int', array(0, 1000000), 'Quantity', 'inventory_quantity');

	foreach (array(array(100, 15.0, 115), array(3, 50.0, 5), array(100, 10.0, 110), array(10, -25.0, 8), array(29, 100.0, 58), array(1, -90.0, 0)) as $case) {
		pg_assert_same($case[2], ws_bulk_new_value(array('operation' => 'percent', 'value' => $case[1], 'round' => ''), $quantity, array('id' => 1, 'inventory_quantity' => $case[0])), $case[0] . ' by ' . $case[1] . '%');
	}
}

function test_ws_bulk_reach_refuses_more_than_one_change_takes()
{
	pg_assert_same('', ws_bulk_reach_refusal(1), 'one record fits');
	pg_assert_same('', ws_bulk_reach_refusal(WS_BULK_MAX), 'the ceiling itself fits');
	pg_assert_true(strpos(ws_bulk_reach_refusal(WS_BULK_MAX + 1), (string) (WS_BULK_MAX + 1)) !== false, 'one more is refused, naming how many it reaches');
}

function test_ws_bulk_input_refuses_instead_of_cutting()
{
	$code = pg_test_ws_bulk_faults_code('ws_bulk_input');

	pg_assert_true(strpos($code, 'array_slice(array_values(array_unique(') === false, 'a list of ids is not cut silently at the ceiling');
	pg_assert_true(substr_count($code, 'ws_bulk_reach_refusal(') >= 4, 'both a list of ids and the records matched are laid against the ceiling');
	pg_assert_true(strpos(pg_test_ws_bulk_faults_code('ws_bulk_guide'), 'WS_BULK_MAX') !== false, 'the assistants are told the ceiling');
}

function test_ws_bulk_sample_shows_only_records_the_person_may_change()
{
	$code = pg_test_ws_bulk_faults_code('ws_bulk_sample');

	pg_assert_true(strpos($code, 'ws_change_allowed($asker, $spec[\'type\'], (int) $id)') !== false, 'a page, file or event out of the person\'s reach is not shown on the card');
}

function test_ws_bulk_start_refuses_generate_without_pinegrap_ai()
{
	$code = pg_test_ws_bulk_faults_code('ws_bulk_start');
	$ready = strpos($code, 'ws_bulk_generate_ready()');
	$match = strpos($code, 'ws_bulk_match(');

	pg_assert_true(($ready !== false) && ($match !== false) && ($ready < $match), 'a generate change is refused at Apply when Pinegrap AI is no longer ready, before any record is taken');
}

function test_ws_change_fields_label_column_is_capped()
{
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');
	$start = strpos($css, "\n.ws-change-fields {");
	$rule = ($start === false) ? '' : substr($css, $start, strpos($css, '}', $start) - $start);

	pg_assert_true(strpos($rule, 'max-content') === false, 'a long record name on a bulk card does not take the whole width and squeeze its values to one letter a line');
	pg_assert_true(strpos($rule, 'fit-content(40%)') !== false, 'the label column stops at 40% and wraps');
}

// A bulk change wrote HTML into a plain text and "<#contact:5>" as it stands,
// which a change of one record refuses and puts in words.
function test_ws_bulk_texts_are_held_to_the_rule_of_one_record()
{
	$types = ws_change_types();
	$title = $types['product']['fields']['title'];
	$asker = array('id' => 0, 'role' => 0);

	$sent = ws_bulk_texts($asker, 'product', 'title', $title, array('<b>Bold</b> shoes'));
	pg_assert_contains('<b>', $sent['error'], 'the tag is named');

	pg_assert_same('', ws_bulk_texts($asker, 'product', 'title', $title, array('Size <M>, a < b'))['error'], 'an angle bracket is text');
	pg_assert_same('', ws_bulk_texts($asker, 'product', 'details', $types['product']['fields']['details'], array('<b>Bold</b>'))['error'], 'a rich field takes HTML');

	$sent = ws_bulk_texts($asker, 'product', 'price', $types['product']['fields']['price'], array(1000));
	pg_assert_same(array(1000), $sent['values'], 'a number is left as it is');

	$code = pg_test_ws_bulk_faults_code('ws_bulk_input');
	pg_assert_same(2, substr_count($code, 'ws_bulk_texts('), 'one value for all, and one a record');
}
