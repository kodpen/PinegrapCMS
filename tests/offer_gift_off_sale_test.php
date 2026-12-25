<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an offer whose gift was taken off sale (ecommerce.php:
 * pg_offer_gift_product_join_sql()). The cart takes a line of a product that
 * is not on sale off with a notice, so an offer that still gave it put the
 * line back on every view of the cart.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php';

function pg_test_gift_off_sale_function($source, $name)
{
	$start = strpos($source, 'function ' . $name . '(');
	pg_assert_true($start !== false, $name . '() is there');
	$end = strpos($source, "\n}", $start);

	return substr($source, $start, $end - $start);
}

function test_offer_gift_off_sale_join_reads_products_on_sale_only()
{
	$sql = pg_offer_gift_product_join_sql('add_products');
	pg_assert_contains('LEFT JOIN products AS add_products', $sql, 'the action stays, its product comes back empty');
	pg_assert_contains('(add_products.id = offer_actions.add_product_product_id)', $sql);
	pg_assert_contains('(add_products.enabled = 1)', $sql, 'off sale and in the Recycle Bin are both enabled 0');
}

function test_offer_gift_off_sale_every_reader_uses_the_join()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');

	foreach (array('apply_offer_gift_to_cart', 'apply_offers_to_cart', 'get_best_offer_id', 'add_pending_offers') as $name) {
		$body = pg_test_gift_off_sale_function($source, $name);
		pg_assert_contains('pg_offer_gift_product_join_sql(', $body, $name . '() leaves out a gift that is off sale');
		pg_assert_false(strpos($body, 'offer_actions.add_product_product_id = '), $name . '() joins the gift in no other way');
	}
}
