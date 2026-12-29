<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A marketplace order of a product on pre-order (mp_order_write(),
 * includes/api/outbound/orders.php): its line keeps the day the goods come, as
 * the checkout's does, before it takes stock; a package that already left
 * waits for nothing.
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_sale.php');
require_once(__DIR__ . '/helpers/marketplace_preorder_day_run.php');

function test_marketplace_preorder_day_is_stored_before_the_stock_is_taken()
{
	pg_assert_same(array(
		array('store', 101, 41, '2026-12-29'),
		array('store', 102, 45, '2026-12-29'),
		array('take', array(101, 102)),
		array('sold', 9, array(array('product_id' => 41, 'quantity' => 2), array('product_id' => 45, 'quantity' => 1))),
	), pg_marketplace_preorder_day\write('open'));
}

function test_marketplace_preorder_day_is_not_stored_for_a_package_that_left()
{
	foreach (array('shipped', 'delivered') as $stage) {
		$steps = pg_marketplace_preorder_day\write($stage);

		pg_assert_same(array('take', 'sold'), array_column($steps, 0), $stage);
	}
}
