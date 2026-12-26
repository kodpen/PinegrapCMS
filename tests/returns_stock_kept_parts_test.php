<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the return of a set names what the set held when it was sold and
 * takes the parts the buyer kept: they go into no stock, and are not counted
 * as units not fit for sale (includes/fn/returns_stock.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_locations_closed.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock_form.php');

// Two tea sets came back: sold with two cups and a pot each, though the set
// holds something else today.
function returns_stock_kept_test_lines($moves = array(), $set = array())
{
	$product = function ($id, $name, $bundle = '0') {
		return array('id' => $id, 'name' => 'SKU' . $id, 'short_description' => $name, 'inventory' => $bundle ? '0' : '1', 'bundle' => $bundle, 'recycled' => '0');
	};

	return pg_return_stock_lines_of(
		array($set + array('order_item_id' => 51, 'quantity' => 2, 'name' => 'Tea set')),
		array(51 => array('product_id' => 71, 'stock_returned' => null)),
		array(51 => array(
			array('product_id' => 72, 'quantity' => 2, 'stock_returned' => null),
			array('product_id' => 73, 'quantity' => 1, 'stock_returned' => null),
		)),
		array(71 => $product(71, 'Tea set', '1'), 72 => $product(72, 'Cup'), 73 => $product(73, 'Pot')),
		$moves, 1, true);
}

function returns_stock_kept_test_check($answer)
{
	return pg_return_stock_check(returns_stock_kept_test_lines(), array(51 => $answer), array(
		array('id' => 1, 'name' => 'Warehouse', 'enabled' => 1, 'is_default' => 1, 'closed_to_sale' => 0),
		array('id' => 3, 'name' => 'Repairs', 'enabled' => 1, 'is_default' => 0, 'closed_to_sale' => 1),
	));
}

function test_returns_stock_kept_contents_as_sold()
{
	pg_assert_same(lang('Contents') . ': 4 × Cup, 2 × Pot', pg_return_stock_contents_text(returns_stock_kept_test_lines()[51]));
	pg_assert_contains('pg_return_stock_contents_text(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_return.php'), 'the return\'s line');
}

function test_returns_stock_kept_parts_go_into_no_stock()
{
	$checked = returns_stock_kept_test_check(array('parts' => array(72 => '1', 73 => '2'), 'kept' => array(72 => '2'), 'location' => 1, 'unfit_location' => 3));
	pg_assert_same('', $checked['error']);

	$moves = array();
	foreach (pg_return_stock_plan(returns_stock_kept_test_lines(), $checked['targets'], '') as $change) {
		$moves[] = array($change['product_id'], $change['location_id'], $change['delta']);
	}
	sort($moves);
	pg_assert_same(array(array(72, 1, 1), array(72, 3, 1), array(73, 1, 2)), $moves, 'of four cups one is sold again, one is not fit, two never came');
}

function test_returns_stock_kept_whole_needs_no_other_figure()
{
	$checked = returns_stock_kept_test_check(array('parts' => array(72 => '4', 73 => ''), 'kept' => array(73 => '2'), 'location' => 1));
	pg_assert_same('', $checked['error']);
	pg_assert_same(0, $checked['targets'][51]['parts'][73]);
	pg_assert_same(array(73 => 2), $checked['targets'][51]['kept']);
}

function test_returns_stock_kept_refuses_more_than_came()
{
	pg_assert_true(returns_stock_kept_test_check(array('parts' => array(72 => '3', 73 => '2'), 'kept' => array(72 => '2'), 'location' => 1))['error'] !== '', 'three fit and two kept of four');
	pg_assert_true(returns_stock_kept_test_check(array('parts' => array(72 => '0', 73 => '2'), 'kept' => array(72 => '5'), 'location' => 1))['error'] !== '');
	pg_assert_true(returns_stock_kept_test_check(array('parts' => array(72 => '0', 73 => '2'), 'kept' => array(72 => 'x'), 'location' => 1))['error'] !== '');
	pg_assert_true(returns_stock_kept_test_check(array('parts' => array(72 => '4', 73 => '2'), 'kept' => array(99 => '1'), 'location' => 1))['error'] !== '', 'no part of the set');
}

function test_returns_stock_kept_in_words()
{
	$move = function ($product_id, $location_id, $delta, $ref) {
		return array('product_id' => $product_id, 'location_id' => $location_id, 'delta' => $delta, 'ref' => $ref, 'note' => '');
	};
	$kept = lang(array('string' => '{var:1} kept by the buyer', 'vars' => array(2)));
	$moves = array($move(72, 1, 1, 'return:12:51'), $move(73, 1, 2, 'return:12:51'));

	$line = returns_stock_kept_test_lines(array_merge($moves, array($move(72, 3, 1, 'return_unfit:12:51'))), array('fit_quantity' => 0))[51];
	pg_assert_same(2, pg_return_stock_kept($line, $line['parts'][72]), 'the unfit ones stand at Repairs, so the rest was kept');
	pg_assert_contains($kept, pg_return_stock_line_text($line));

	$line = returns_stock_kept_test_lines($moves, array('fit_quantity' => 0))[51];
	pg_assert_same(null, pg_return_stock_kept($line, $line['parts'][72]), 'kept or thrown away: no move says which');
	pg_assert_same(0, pg_return_stock_kept($line, $line['parts'][73]));
	pg_assert_contains(lang(array('string' => '{var:1} in no stock: kept by the buyer or thrown away', 'vars' => array(3))), pg_return_stock_line_text($line));
	pg_assert_contains($kept, pg_return_stock_audit(array(51 => $line), array(51 => array('reason' => '', 'kept' => array(72 => 2))))['stock'][51], 'the audit trail is told');
}

function test_returns_stock_kept_in_words_of_a_shop_that_keeps_no_move_per_part()
{
	$line = array('state' => 'final', 'fit_quantity' => 1, 'said' => true) + returns_stock_kept_test_lines()[51];
	$sets = lang(array('string' => '{var:1} of {var:2} sets complete and for sale', 'vars' => array(1, 2)));

	pg_assert_same($sets, pg_return_stock_line_text($line), 'read back: nothing names the part');
	pg_assert_same($sets . '; Pot: ' . lang(array('string' => '{var:1} kept by the buyer', 'vars' => array(1))),
		pg_return_stock_line_text($line, '', array(72 => 0, 73 => 1)), 'the log says it as it was said');
}

function test_returns_stock_kept_box_for_a_set_alone()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock_form.php');
	pg_assert_contains("\$kept = 'kept_' . \$id . '_' . \$product_id;", $source);
	pg_assert_contains("- fit - kept", $source, 'the units not fit leave the kept ones out');
}
