<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Edit Product saved after Modify Selected or a colleague changed
 * a column without a guard of its own (product_builder.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php');
}
require_once(PG_FUNCTIONS_DIR . '/product_builder.php');

function pg_product_left_open($change, $post = array())
{
	$kinds = array('tax_rate' => 'number_null', 'name' => 'text', 'backorder' => 'number', 'preorder' => 'number', 'preorder_date' => 'date', 'preorder_limit' => 'number_null');
	$drawn = array('tax_rate' => '20.000', 'name' => 'shirt', 'backorder' => '0', 'preorder' => '0', 'preorder_date' => null, 'preorder_limit' => null);

	return pg_pb_untouched_columns(array_merge(array('tax_rate' => 20, 'name' => 'shirt', 'backorder' => '0', 'preorder' => 0, 'preorder_date' => '', 'preorder_limit' => null, 'price' => 100), $change),
		array('opened_values' => pg_form_opened_text($drawn, $kinds)) + $post, $kinds);
}

function test_a_product_tax_rate_nobody_changed_is_not_written()
{
	pg_assert_same(array('tax_rate', 'backorder', 'preorder', 'preorder_date', 'preorder_limit'), pg_product_left_open(array('name' => 'shirts')));
}

function test_a_product_tax_rate_changed_here_is_written()
{
	pg_assert_false(in_array('tax_rate', pg_product_left_open(array('tax_rate' => 0)), true));
	pg_assert_false(in_array('tax_rate', pg_product_left_open(array('tax_rate' => null)), true));
}

function test_a_product_pre_order_is_written_whole()
{
	pg_assert_same(array('tax_rate', 'name'), pg_product_left_open(array('preorder' => 1, 'backorder' => '1', 'preorder_date' => '2027-05-01')));
}

function test_a_bundle_box_is_not_compared_with_the_products_own_backorder()
{
	pg_assert_same(array('tax_rate', 'name', 'preorder', 'preorder_date', 'preorder_limit'), pg_product_left_open(array(), array('bundle' => '1')));
}
