<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the parts of a returned set as they are kept
 * (order_return_item_parts, includes/fn/returns_stock.php): every part has a
 * row, also one without stock; kept and fit together are never more than the
 * part's units; a set is read from its rows, contents included, on a site
 * with and without locations; a set without a tracked part is asked what was
 * kept and nothing is written for a question nobody answered.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock_form.php');

// Two gift sets came back, each sold with two cups, a pot and a card. The
// card tracks no stock. $rows as pg_return_stock_part_rows() reads them.
function returns_part_rows_test_lines($rows = array(), $options = array())
{
	$product = function ($id, $name, $tracked) {
		return array('id' => $id, 'name' => 'SKU' . $id, 'short_description' => $name, 'inventory' => $tracked ? '1' : '0', 'bundle' => '0', 'recycled' => '0');
	};
	$tracked = isset($options['tracked']) ? $options['tracked'] : true;
	$part = function ($product_id, $quantity) {
		return array('product_id' => $product_id, 'quantity' => $quantity, 'stock_returned' => null, 'stock_taken' => null);
	};
	$stored = array();

	foreach ($rows as $product_id => $row) {
		$stored[$product_id] = array('product_id' => $product_id, 'quantity' => $row[0], 'kept_quantity' => $row[1], 'fit_quantity' => $row[2]);
	}

	return pg_return_stock_lines_of(
		array((isset($options['item']) ? $options['item'] : array()) + array('order_item_id' => 51, 'quantity' => 2, 'name' => 'Gift set')),
		array(51 => array('product_id' => 71, 'stock_returned' => null, 'stock_taken' => null)),
		isset($options['contents']) ? $options['contents'] : array(51 => array($part(72, 2), $part(73, 1), $part(74, 1))),
		array(71 => array('bundle' => '1') + $product(71, 'Gift set', false), 72 => $product(72, 'Cup', $tracked), 73 => $product(73, 'Pot', $tracked), 74 => $product(74, 'Card', false)),
		isset($options['moves']) ? $options['moves'] : array(),
		isset($options['default']) ? $options['default'] : 1,
		isset($options['kept']) ? $options['kept'] : true,
		$stored ? array(51 => $stored) : array());
}

function returns_part_rows_test_check($lines, $answer, $locations = true)
{
	return pg_return_stock_check($lines, array(51 => $answer), $locations ? array(
		array('id' => 1, 'name' => 'Warehouse', 'enabled' => 1, 'is_default' => 1, 'closed_to_sale' => 0),
		array('id' => 3, 'name' => 'Repairs', 'enabled' => 1, 'is_default' => 0, 'closed_to_sale' => 1),
	) : array());
}

function test_return_part_rows_hold_every_part()
{
	$lines = returns_part_rows_test_lines();
	$checked = returns_part_rows_test_check($lines, array('parts' => array(72 => '3', 73 => '1'), 'kept' => array(73 => '1', 74 => '1'), 'location' => 1));

	pg_assert_same('', $checked['error']);
	pg_assert_same(array(
		72 => array('quantity' => 4, 'kept_quantity' => 0, 'fit_quantity' => 3),
		73 => array('quantity' => 2, 'kept_quantity' => 1, 'fit_quantity' => 1),
		74 => array('quantity' => 2, 'kept_quantity' => 1, 'fit_quantity' => null),
	), pg_return_stock_part_values($lines[51], $checked['targets'][51]), 'the card moves no stock and is kept all the same');

	$changes = pg_return_stock_plan($lines, $checked['targets']);
	pg_assert_same(array(72, 73), array_column($changes, 'product_id'), 'no stock move of the card');
	pg_assert_same(1, $checked['targets'][51]['fit_quantity'], 'complete sets');

	$checked = returns_part_rows_test_check($lines, array('fit_quantity' => '2', 'kept' => array(74 => '2'), 'location' => 1));
	pg_assert_same(0, $checked['targets'][51]['fit_quantity'], 'a set without its card is not complete');
}

function test_return_part_rows_kept_and_fit_stay_within_the_units()
{
	$lines = returns_part_rows_test_lines();

	foreach (array(
		array('parts' => array(72 => '3', 73 => '2'), 'kept' => array(72 => '2')),
		array('fit_quantity' => '2', 'kept' => array(73 => '1')),
		array('fit_quantity' => '2', 'kept' => array(74 => '3')),
		array('fit_quantity' => '2', 'kept' => array(74 => '1.5')),
		array('fit_quantity' => '2', 'kept' => array(74 => '-1')),
		array('fit_quantity' => '2', 'kept' => array(74 => false)),
		array('fit_quantity' => '2', 'kept' => array(99 => '1')),
	) as $answer) {
		$checked = returns_part_rows_test_check($lines, $answer + array('location' => 1));
		pg_assert_same(array(false, 'parts', array()), array($checked['ok'], $checked['field'], $checked['targets']), json_encode($answer));
	}
}

function test_return_part_rows_are_the_contents()
{
	$rows = array(72 => array(4, 1, 2), 73 => array(2, 0, 2), 74 => array(2, 1, null));
	$options = array('item' => array('fit_quantity' => 1, 'fit_location_id' => 1), 'contents' => array());
	$line = returns_part_rows_test_lines($rows, $options)[51];

	pg_assert_true($line['bundle'], 'a marketplace took the order\'s own copy away');
	pg_assert_same(array(72 => 4, 73 => 2, 74 => 2), array_map(function ($part) {
		return $part['units'];
	}, $line['parts']));
	pg_assert_same(array(72 => 1, 73 => 0, 74 => 1), array_map(function ($part) use ($line) {
		return pg_return_stock_kept($line, $part);
	}, $line['parts']), 'said, never worked out from the moves');
	pg_assert_contains('4 × Cup (' . lang(array('string' => '{var:1} for sale', 'vars' => array(2))) . ', ' . lang(array('string' => '{var:1} kept by the buyer', 'vars' => array(1))) . ')', pg_return_stock_contents_text($line, true));
	pg_assert_contains('4 × Cup, 2 × Pot', pg_return_stock_contents_text($line));
}

// Without locations no stock move is kept: the row says what went in, so the
// set is put right as anything else, and a first location takes it over.
function test_return_part_rows_put_a_set_right_without_locations()
{
	$rows = array(72 => array(4, 1, 3), 73 => array(2, 0, 2), 74 => array(2, 0, null));
	$options = array('item' => array('fit_quantity' => 1, 'fit_location_id' => 0), 'default' => 0, 'kept' => false);
	$lines = returns_part_rows_test_lines($rows, $options);

	pg_assert_same('ask', $lines[51]['state']);
	pg_assert_same(array(0 => 3), $lines[51]['parts'][72]['fit']);

	$checked = returns_part_rows_test_check($lines, array('parts' => array(72 => '4', 73 => '1')), false);
	pg_assert_same('', $checked['error']);
	pg_assert_same(array(array(72, 0, 1), array(73, 0, -1)), array_map(function ($change) {
		return array($change['product_id'], $change['location_id'], $change['delta']);
	}, pg_return_stock_plan($lines, $checked['targets'])), 'only the difference');

	// The first location came later: the units stand in it; what was moved
	// since is in the history and is not counted twice.
	$options['default'] = 1;
	pg_assert_same(array(1 => 3), returns_part_rows_test_lines($rows, $options)[51]['parts'][72]['fit']);
	pg_assert_same(1, returns_part_rows_test_lines($rows, $options)[51]['fit_location_id']);
	$options['moves'] = array(array('product_id' => 72, 'location_id' => 1, 'delta' => -1, 'ref' => 'return:9:51', 'note' => ''));
	pg_assert_same(array(1 => 3), returns_part_rows_test_lines($rows, $options)[51]['parts'][72]['fit']);

	unset($options['moves']);
	pg_assert_same('final', returns_part_rows_test_lines(array(), $options)[51]['state'], 'received before the rows: how many of each is not known');
}

function test_return_part_rows_of_a_set_without_a_tracked_part()
{
	$lines = returns_part_rows_test_lines(array(), array('tracked' => false));
	pg_assert_same('ask', $lines[51]['state']);
	pg_assert_same(array(), pg_return_stock_taken_out($lines), 'nobody has said anything');

	$checked = returns_part_rows_test_check($lines, array('parts' => array(72 => ''), 'kept' => array(72 => '', 73 => '', 74 => '')));
	pg_assert_same(array(true, array()), array($checked['ok'], $checked['targets']), 'empty boxes are no answer: no 0 is written');

	$checked = returns_part_rows_test_check($lines, array('fit_quantity' => '2'));
	pg_assert_same(array(false, 'fit_quantity'), array($checked['ok'], $checked['field']), 'it has no stock to say');

	$checked = returns_part_rows_test_check($lines, array('kept' => array(72 => '1', 73 => '', 74 => '')));
	pg_assert_same(array('', null), array($checked['error'], $checked['targets'][51]['fit_quantity']));
	pg_assert_same(array(), pg_return_stock_plan($lines, $checked['targets']));
	pg_assert_same(array(1, 0, 0), array_column(pg_return_stock_part_values($lines[51], $checked['targets'][51]), 'kept_quantity'));

	$said = returns_part_rows_test_lines(array(72 => array(4, 1, null), 73 => array(2, 0, null), 74 => array(2, 0, null)), array('tracked' => false));
	pg_assert_true($said[51]['said']);
	pg_assert_same(array(51), array_keys(pg_return_stock_taken_out($said)), 'given back: its rows go');
	pg_assert_same('Cup: ' . lang(array('string' => '{var:1} kept by the buyer', 'vars' => array(1))), pg_return_stock_line_text($said[51]));
	pg_assert_false(returns_part_rows_test_check($said, array('kept' => array(72 => '')))['ok'], 'an answer is put right, never emptied');
	pg_assert_same(lang('Every part came back.'), pg_return_stock_line_text(returns_part_rows_test_lines(array(72 => array(4, 0, null)), array('tracked' => false))[51]));

	$html = pg_return_stock_fields_html($lines, array(), function ($name, $default) {
		return $default;
	});
	pg_assert_contains('name="kept_51_72"', $html);
	pg_assert_false(strpos($html, 'data-pg-return-line=') !== false, 'the count of units not fit has nothing to count');
	pg_assert_same(array('72' => '2'), array_filter(pg_return_stock_posted($lines, array('kept_51_72' => '2'))[51]['kept']));
}

// The database before the table: a set without a tracked part is not asked.
function test_return_part_rows_before_the_table()
{
	$line = pg_return_stock_lines_of(array(array('order_item_id' => 51, 'quantity' => 1, 'name' => 'Set')), array(51 => array('product_id' => 71, 'stock_returned' => null)),
		array(51 => array(array('product_id' => 74, 'quantity' => 1, 'stock_returned' => null))),
		array(74 => array('name' => 'C', 'short_description' => 'Card', 'inventory' => '0', 'bundle' => '0', 'recycled' => '0')), array(), 0, true)[51];
	pg_assert_same('none', $line['state']);
}

function test_return_part_rows_screen_shown_before_a_kept_unit_was_saved()
{
	$one = returns_part_rows_test_lines(array(72 => array(4, 0, null)), array('tracked' => false));
	$two = returns_part_rows_test_lines(array(72 => array(4, 1, null)), array('tracked' => false));
	pg_assert_true(pg_return_stock_seen($one) !== pg_return_stock_seen($two), 'no stock moved, yet the figures are others');
}

function test_return_part_rows_of_a_part_switched_off_since()
{
	$line = returns_part_rows_test_lines(array(72 => array(4, 0, 3), 74 => array(2, 0, null)), array('tracked' => false))[51];
	$values = pg_return_stock_part_values($line, array('kept' => array(72 => 2), 'parts' => array()));
	pg_assert_same(array('quantity' => 4, 'kept_quantity' => 2, 'fit_quantity' => 2), $values[72], 'what went in stands, as far as it came back');
}

// The counter sale: an empty box is everything that came back.
function test_return_part_rows_short_form()
{
	$lines = returns_part_rows_test_lines();
	$places = array('location' => 1, 'unfit_location' => 0, 'reason' => '');

	$answer = pg_return_stock_short_said($lines, array(51 => ''), array(51 => array(72 => '1', 74 => '2')), true, $places);
	pg_assert_same(array(72 => 3, 73 => 2), $answer['said'][51]['parts']);
	pg_assert_same(array(72 => '1', 74 => '2'), $answer['said'][51]['kept']);
	pg_assert_true($answer['asks_place']);
	pg_assert_same('', returns_part_rows_test_check($lines, $answer['said'][51])['error']);

	$answer = pg_return_stock_short_said($lines, array(51 => ''), array(51 => array(72 => '4', 73 => '2')), true, $places);
	pg_assert_false($answer['asks_place'], 'all of it was kept');
	pg_assert_false(pg_return_stock_short_said($lines, array(51 => ''), array(51 => array(72 => false)), true, $places)['asks_place'], 'what cannot be read is named first');

	$untracked = returns_part_rows_test_lines(array(), array('tracked' => false));
	pg_assert_same(array(), pg_return_stock_short_said($untracked, array(51 => ''), array(), true, $places)['said'], 'not answered: no row says 0');
	pg_assert_same(array(51 => array('kept' => array(72 => '0'))), pg_return_stock_short_said($untracked, array(51 => ''), array(51 => array(72 => '0')), false, $places)['said']);

	$html = pg_return_stock_short_html($lines, array(), function ($name, $default) {
		return $default;
	});
	pg_assert_true(strpos($html, 'kept_51_72') < strpos($html, '<details'), 'asked in the open');
	$html = pg_return_stock_short_html($untracked, array(), function ($name, $default) {
		return $default;
	});
	pg_assert_contains('kept_51_74', $html);
	pg_assert_false(strpos($html, 'fit_into') !== false, 'no place for units that have no stock');
}

// One writer, inside the transaction that moves the stock.
function test_return_part_rows_one_writer()
{
	$write = pg_test_function_source('pg_return_stock_parts_write');
	pg_assert_contains('ON DUPLICATE KEY UPDATE', $write);
	pg_assert_contains('DELETE FROM order_return_item_parts', $write);
	pg_assert_contains('pg_return_stock_parts_write(', pg_test_function_source('pg_return_stock_write'));
}

function test_return_part_rows_go_with_the_order()
{
	$delete = pg_test_function_source('pg_returns_delete_for_order');
	$parts = strpos($delete, 'DELETE order_return_item_parts');
	pg_assert_true($parts !== false, 'the parts are deleted');
	pg_assert_true($parts < strpos($delete, 'DELETE order_return_items'), 'while their lines still stand');
	pg_assert_contains("\$row['parts'] = \$parts[(int) \$row['id']];", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/privacy_export.php'));
}
