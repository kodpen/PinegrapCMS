<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Compare" on the card of a change of many records
 * (includes/workspace/bulk_compare.php): which records write over a filled
 * field, in which order they stand, and the list a part at a time.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_compare.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_difference.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_diff.php');

function test_bulk_compare_what_is_written_over()
{
	$text = array('text', 100, 'Brand', 'brand');
	$money = array('money', 0, 'Price', 'price');

	pg_assert_true(ws_bulk_over($text, 'Acme', 'Zenith'));
	pg_assert_true(ws_bulk_over($text, 'Acme', ''), 'emptied, what it held is gone');
	pg_assert_false(ws_bulk_over($text, '', 'Zenith'), 'an empty one is filled');
	pg_assert_false(ws_bulk_over($text, 'Acme', 'Acme'), 'the same value again');
	pg_assert_true(ws_bulk_over($text, '0', '1'), 'a nought somebody wrote is a text');
	pg_assert_true(ws_bulk_over($money, 1000, 1100));
	pg_assert_false(ws_bulk_over($money, 0, 1100), 'no price was given');
	pg_assert_false(ws_bulk_over(array('decimal', array(0, 0, 2), 'Weight', 'weight'), '0.00', '1.50'));
	pg_assert_true(ws_bulk_over(array('ids', 'person', 'Assignees', '__assignees'), array(3), array(4)));
	pg_assert_false(ws_bulk_over(array('ids', 'person', 'Assignees', '__assignees'), array(), array(4)));
	pg_assert_false(ws_bulk_over(array('bool', 0, 'On sale', 'enabled'), true, false), 'a yes or no always holds one');
	pg_assert_false(ws_bulk_over(array('enum', array('a', 'b'), 'Status', 'status'), 'a', 'b'));
	pg_assert_false(ws_bulk_over(null, 'a', 'b'), 'a field that is gone');
}

function test_bulk_compare_written_over_stand_first()
{
	pg_assert_same(array(3, 5, 1, 2, 4), ws_bulk_over_first(array(1, 2, 3, 4, 5), array(5, 3)));

	// Two pictures of product 8: one of them has a text already.
	$rows = array(array('row' => 7, 'label' => 'a'), array('row' => 8, 'label' => 'b'), array('row' => 8, 'label' => 'c', 'over' => true), array('row' => 9, 'label' => 'd', 'over' => true));
	pg_assert_same(array('b', 'c', 'd', 'a'), array_column(ws_bulk_over_rows_first($rows), 'label'), 'the rows of a product stay together');
	pg_assert_same(2, ws_bulk_over_count($rows));
	pg_assert_same(1, ws_bulk_over_count(array(array('row' => 8, 'over' => true), array('row' => 8, 'over' => true))), 'a product is one record');
	pg_assert_same(0, ws_bulk_over_count(array(array('row' => 8, 'over' => true, 'state' => 'done'))), 'a row that is decided');
	pg_assert_same(2, ws_bulk_over_count(array(array('over' => true), array('over' => true))));
}

function test_bulk_compare_says_how_many()
{
	pg_assert_same('27 records, 2 of them write over a filled field', ws_bulk_over_said(27, 2));
	pg_assert_same('27 records, 1 of them writes over a filled field', ws_bulk_over_said(27, 1));
	pg_assert_same('', ws_bulk_over_said(27, 0));
	pg_assert_same('Writes over a filled field', ws_bulk_over_mark(true, 2, 27));
	pg_assert_same('', ws_bulk_over_mark(false, 2, 27));
	pg_assert_same('', ws_bulk_over_mark(true, 27, 27), 'the line has said it of all');
}

function test_bulk_compare_parts()
{
	pg_assert_same(array(-1, -2, -3), ws_bulk_compare_kept_keys(array(1, 2, 3)));
	pg_assert_same(array(), ws_bulk_compare_kept_keys(array()));
	pg_assert_same(array(5, -1, 2), ws_bulk_compare_asked('5,-1,2,99,x', array(-1, 2, 5)), 'in the order asked, none that is not on the list');
	pg_assert_same(array(), ws_bulk_compare_asked('', array(1)));
	pg_assert_same(WS_BULK_COMPARE_PART, count(ws_bulk_compare_asked(implode(',', range(1, 300)), range(1, 300))));
}

function test_bulk_compare_rows()
{
	$long = str_repeat('word ', 200);
	$row = ws_bulk_compare_row('Mug', array(array('label' => 'Description', 'from' => $long . 'old', 'to' => $long . 'new')), array('over' => true));
	pg_assert_same('', $row['parts'][0]['name'], 'one field needs no name');
	pg_assert_same($long . 'old', implode('', array_column($row['parts'][0]['from'], 'text')), 'nothing is cut');
	pg_assert_same(array('del', 'ins'), array(end($row['parts'][0]['from'])['kind'], end($row['parts'][0]['to'])['kind']));

	$row = ws_bulk_compare_row('Mug', array(array('label' => 'Name', 'from' => '', 'to' => 'Mug'), array('label' => 'Price', 'from' => '', 'to' => '10.00')), array(), 'create');
	pg_assert_same(array('Name', 'Price'), array_column($row['parts'], 'name'));
	pg_assert_same(array(), $row['parts'][0]['from']);
	pg_assert_same(array(), ws_bulk_compare_row('Mug', array())['parts'], 'a deletion names the record alone');
}

function test_bulk_compare_asks_what_the_card_asks()
{
	$compare = pg_test_function_source('ws_change_compare');
	pg_assert_true(strpos($compare, 'ws_can_read_channel') < strpos($compare, 'ws_bulk_compare('), 'the place first');
	pg_assert_contains("!empty(\$entry['bulk']['list'])", $compare, 'a card that is open to the reader');
	pg_assert_contains("'list'     => \$sees,", pg_test_function_source('ws_changes_map'));

	$list = pg_test_function_source('ws_bulk_compare');
	pg_assert_contains('ws_bulk_work_rows_for($viewer', $list, 'work by the rows of the reader');
	pg_assert_contains('ws_ai_mk_sample_for($viewer', $list, 'e-mail by its channel');
	$record = pg_test_function_source('ws_bulk_compare_record');
	pg_assert_true(strpos($record, 'ws_change_allowed($asker') < strpos($record, 'ws_change_card_name('), 'no name of one the change leaves out');
}

function test_bulk_compare_is_loaded_by_who_calls_it()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/product_picture_texts.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_twins.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_fields.php');
	$load = "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_compare.php');";

	// A page that draws cards of work alone runs none of the others.
	foreach (array('ws_changes_map' => 'ws_bulk_over_', 'ws_bulk_present' => 'ws_bulk_over_', 'ws_bulk_input' => 'ws_bulk_over_', 'ws_bulk_work_input' => 'ws_bulk_over_', 'ws_bulk_pictures_input' => 'ws_bulk_over_',
		'ws_pt_bulk_input' => 'ws_bulk_over_', 'ws_change_twin_without' => 'ws_bulk_over_', 'ws_change_bulk_told' => 'ws_bulk_over_', 'ws_change_card_many_told' => 'ws_bulk_over_', 'ws_change_compare' => 'ws_bulk_compare(') as $function => $called) {
		$source = pg_test_function_source($function);
		pg_assert_true((strpos($source, $load) !== false) && (strpos($source, $load) < strpos($source, $called)), $function);
	}
}
