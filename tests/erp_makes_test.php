<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rules of a make (includes/erp/makes.php): what is refused, and
 * how the cost of what went in is shared over what came out. The moves
 * themselves are tested in erp_make_ledger_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once dirname(__DIR__) . '/pinegrap/includes/erp/bootstrap.php';

function erp_makes_test_products(array $changes = array())
{
	$products = array();

	foreach (array(1 => 'Flour', 2 => 'Bread', 3 => 'Cake', 4 => 'Ribbon') as $id => $name) {
		$products[$id] = ($changes[$id] ?? array()) + array(
			'name' => $name, 'tracked' => ($id !== 4), 'bundle' => false, 'binned' => false, 'weight' => 0.0, 'available' => 10,
		);
	}

	return $products;
}

// array(field, product id) of the refusal, null when there is none.
function erp_makes_test_refusal(array $out, array $in, array $changes = array())
{
	$side = function (array $lines) {
		return array_map(function ($line) {
			return array('product_id' => $line[0], 'quantity' => $line[1]);
		}, $lines);
	};
	$refusal = erp_make_lines_refusal(erp_make_lines($side($out)), erp_make_lines($side($in)), erp_makes_test_products($changes));

	return ($refusal === null) ? null : array($refusal['field'], $refusal['product_id'], $refusal['error']);
}

function test_erp_make_lines_drop_the_rows_left_empty()
{
	pg_assert_same(array(
		array('product_id' => 1, 'quantity' => '2'),
		array('product_id' => 0, 'quantity' => '3'),
		array('product_id' => 5, 'quantity' => ''),
	), erp_make_lines(array(
		array('product_id' => '1', 'quantity' => '2'),
		array('product_id' => '', 'quantity' => ' '),
		array('product_id' => '0', 'quantity' => '3'),
		array('product_id' => '5'),
		'x',
	)));
	pg_assert_same(array(), erp_make_lines('x'));
}

function test_erp_make_accepts_what_the_stock_holds()
{
	pg_assert_same(null, erp_makes_test_refusal(array(array(1, '10')), array(array(2, 3))));
	pg_assert_same(null, erp_makes_test_refusal(array(array(4, '0.25')), array(array(2, '1'))), 'a product whose stock is not counted may be used in parts, and past its count');
	pg_assert_same(null, erp_makes_test_refusal(array(array(4, '500')), array(array(2, '1'))));
}

function test_erp_make_refuses_a_side_left_empty_and_an_unknown_product()
{
	pg_assert_same('out', erp_makes_test_refusal(array(), array(array(2, '1')))[0]);
	pg_assert_same('in', erp_makes_test_refusal(array(array(1, '1')), array())[0]);
	pg_assert_same(array('out', 99), array_slice(erp_makes_test_refusal(array(array(99, '1')), array(array(2, '1'))), 0, 2));
	pg_assert_same(array('in', 0), array_slice(erp_makes_test_refusal(array(array(1, '1')), array(array(0, '1'))), 0, 2));
}

function test_erp_make_refuses_a_bad_quantity()
{
	foreach (array('', '0', '-2', 'abc', '5%', -1, 0, null, array(1), '0.00001', '100000000000') as $typed) {
		pg_assert_same(array('out', 1), array_slice((array) erp_makes_test_refusal(array(array(1, $typed)), array(array(2, '1'))), 0, 2), json_encode($typed));
	}
}

function test_erp_make_refuses_parts_of_a_counted_unit_on_both_sides()
{
	pg_assert_same(array('out', 1), array_slice((array) erp_makes_test_refusal(array(array(1, '1.5')), array(array(2, '1'))), 0, 2));
	pg_assert_same(array('in', 2), array_slice((array) erp_makes_test_refusal(array(array(1, '1')), array(array(2, '1.5'))), 0, 2));
}

function test_erp_make_refuses_more_than_there_is()
{
	pg_assert_same(array('out', 1), array_slice((array) erp_makes_test_refusal(array(array(1, '11')), array(array(2, '1'))), 0, 2));
	pg_assert_same(null, erp_makes_test_refusal(array(array(1, '1')), array(array(2, '500'))), 'what comes out is not limited by the stock');
}

function test_erp_make_refuses_bundles_binned_products_and_a_product_named_twice()
{
	$out = array(array(1, '1'));
	$in = array(array(2, '1'));

	pg_assert_same(array('out', 1), array_slice((array) erp_makes_test_refusal($out, $in, array(1 => array('bundle' => true))), 0, 2));
	pg_assert_same(array('in', 2), array_slice((array) erp_makes_test_refusal($out, $in, array(2 => array('bundle' => true))), 0, 2));
	pg_assert_same(array('in', 2), array_slice((array) erp_makes_test_refusal($out, $in, array(2 => array('binned' => true))), 0, 2));

	$both = erp_makes_test_refusal($out, array(array(2, '1'), array(1, '1')));
	$twice = erp_makes_test_refusal(array(array(1, '6'), array(1, '6')), $in);
	pg_assert_same(array('in', 1), array_slice((array) $both, 0, 2));
	pg_assert_same(array('out', 1), array_slice((array) $twice, 0, 2));
	pg_assert_true($both[2] !== $twice[2], 'the two mistakes are told apart');
}

function test_erp_make_refuses_too_many_products()
{
	$lines = array_fill(0, ERP_MAKE_MAX_LINES, array(1, '1'));
	pg_assert_contains((string) ERP_MAKE_MAX_LINES, erp_makes_test_refusal($lines, array(array(2, '1')))[2]);
}

function test_erp_make_shares_by_weight_only_when_every_made_product_has_one()
{
	$in = array(array('product_id' => 2, 'quantity' => 2.0), array('product_id' => 3, 'quantity' => 1.0));
	$heavy = erp_makes_test_products(array(2 => array('weight' => 0.5), 3 => array('weight' => 3.0)));
	$partly = erp_makes_test_products(array(2 => array('weight' => 0.5)));

	pg_assert_same('weight', erp_make_share_by('', $in, $heavy));
	pg_assert_same('quantity', erp_make_share_by('', $in, $partly));
	pg_assert_same('quantity', erp_make_share_by('quantity', $in, $heavy));
	pg_assert_same('weight', erp_make_share_by('weight', $in, $heavy));
	pg_assert_same('', erp_make_share_by('weight', $in, $partly));

	pg_assert_same(array(250, 750), erp_make_shares(1000, $in, $heavy, 'weight'));
	pg_assert_same(1000, array_sum(erp_make_shares(1000, $in, $heavy, 'quantity')));
	pg_assert_same(array(0, 0), erp_make_shares(0, $in, $heavy, 'weight'));
}

function test_erp_make_shares_add_up_exactly_for_very_large_and_small_quantities()
{
	$products = erp_makes_test_products(array(2 => array('weight' => 99999999.0), 3 => array('weight' => 0.0001)));
	$in = array(array('product_id' => 2, 'quantity' => 99999999999.0), array('product_id' => 3, 'quantity' => 1.0));
	$shares = erp_make_shares(1000000, $in, $products, 'weight');

	pg_assert_same(1000000, array_sum($shares));
	pg_assert_true(($shares[0] >= 999999) && ($shares[1] >= 0));
}

function test_erp_make_undo_asks_for_a_reason_and_is_done_once()
{
	$make = array('id' => 3, 'make_date' => '2026-01-05', 'status' => 'done');

	pg_assert_same('', erp_make_undo_refusal($make));
	pg_assert_same('', erp_make_undo_refusal($make, 'Typed twice'));
	pg_assert_true(erp_make_undo_refusal($make, '  ') !== '');
	pg_assert_true(erp_make_undo_refusal(array('status' => 'cancelled') + $make, 'x') !== '');
	pg_assert_true(erp_make_undo_refusal('', 'x') !== '');
}

// A plain read fixes what the transaction sees: a make committed after it would
// be missed, and its average written over.
function test_erp_opening_costs_lock_every_row_before_they_ask_for_makes()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/erp_openings.php');
	$source = substr($source, (int) strpos($source, 'function erp_openings_costs_save('));
	$lock = strpos($source, 'FOR UPDATE');
	$loop = strpos($source, 'foreach ($costs');
	$asked = strpos($source, 'erp_openings_made_sql(');

	pg_assert_true(($lock !== false) && ($lock < $loop) && ($loop < $asked));
}
