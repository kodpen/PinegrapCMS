<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a line without a price that is alone in its recipient
 * (pg_free_lines_alone(), includes/fn/ecommerce.php): a gift there holds the
 * checkout, a piece the shopper chose and "the cheapest item" freed does not.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/checkout_source.php');

function free_alone_line($id, $ship_to_id, $price, $changes = array())
{
	return array_merge(array(
		'id' => (string) $id, 'ship_to_id' => (string) $ship_to_id, 'price' => (string) $price,
		'added_by_offer' => '0', 'discounted_by_offer' => '0', 'discount_product_target' => null,
	), $changes);
}

function free_alone_ids($lines)
{
	return array_map('intval', array_column(pg_free_lines_alone($lines), 'id'));
}

function test_free_alone_a_freed_piece_goes_to_a_recipient_of_its_own()
{
	foreach (array('cheapest', 'cheapest_each', 'cheapest_group', 'cheapest_group_each') as $target) {
		$freed = free_alone_line(3, 30, 0, array('discounted_by_offer' => '1', 'discount_product_target' => $target));
		pg_assert_same(array(), free_alone_ids(array(free_alone_line(1, 10, 1000), free_alone_line(2, 20, 800), $freed)));
	}
}

function test_free_alone_other_free_lines_need_a_paid_line_beside_them()
{
	$paid = free_alone_line(1, 10, 1000);

	pg_assert_same(array(2), free_alone_ids(array($paid, free_alone_line(2, 20, 0, array('added_by_offer' => '1', 'discounted_by_offer' => '1')))));
	pg_assert_same(array(2), free_alone_ids(array($paid, free_alone_line(2, 20, 0))));
	pg_assert_same(array(2), free_alone_ids(array($paid, free_alone_line(2, 20, 0, array('discounted_by_offer' => '1', 'discount_product_target' => 'group')))));
	// The action's column outlives the discount: without the mark it says nothing.
	pg_assert_same(array(2), free_alone_ids(array($paid, free_alone_line(2, 20, 0, array('discount_product_target' => 'cheapest_each')))));
}

function test_free_alone_a_paid_line_beside_it_or_no_recipient_holds_nothing()
{
	pg_assert_same(array(), free_alone_ids(array(free_alone_line(1, 10, 1000), free_alone_line(2, 10, 0))));
	pg_assert_same(array(), free_alone_ids(array(free_alone_line(1, 0, 0))));
}

function test_free_alone_the_cart_and_the_submit_ask_one_rule()
{
	foreach (array('shopping_cart.php', 'submit_order.php') as $file) {
		$source = pg_test_checkout_source($file);
		pg_assert_contains('pg_cart_free_lines_alone(', $source, $file);
	}
}
