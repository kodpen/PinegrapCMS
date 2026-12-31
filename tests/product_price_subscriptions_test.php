<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a price changed in a list, in bulk or by an import says of
 * the subscriptions that follow it
 * (includes/fn/product_price_subscriptions.php), and the screens that say it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_price_subscriptions.php');

function price_subscriptions_test_rows($names)
{
	$rows = array();

	foreach ($names as $id => $name) {
		$rows[] = array('id' => (string) $id, 'price' => '1000', 'name' => 'SKU-' . $id, 'short_description' => $name, 'number' => '2');
	}

	return $rows;
}

function price_subscriptions_test_say($more = array())
{
	return $more + array('products' => 1, 'named' => false, 'mailed' => true, 'door' => 'view_email_campaign_profiles.php');
}

function test_price_subscriptions_only_a_price_that_is_another_now()
{
	$rows = price_subscriptions_test_rows(array(4 => 'Tea', 5 => 'Cup', 6 => 'Pot', 7 => 'Gone'));
	$moved = pg_product_price_moved($rows, array(4 => '1100', 5 => '1000', 6 => 900));

	pg_assert_same(array('4', '6'), array_column($moved, 'id'), 'up and down, not the same price again nor a product that is gone');
	pg_assert_same(array(), pg_product_price_moved(array(), array(4 => 1)));
}

function test_price_subscriptions_of_the_product_on_the_screen()
{
	$rows = price_subscriptions_test_rows(array(4 => 'Tea'));

	pg_assert_same('', pg_product_price_sentence(array(), price_subscriptions_test_say()));
	pg_assert_same('2 subscriptions go on renewing it. A changed price is charged from the first renewal that is at least ' . pg_subscription_price_notice_days() . ' days away. The customers are e-mailed before.',
		pg_product_price_sentence($rows, price_subscriptions_test_say(), false));

	$html = pg_product_price_sentence($rows, price_subscriptions_test_say());
	pg_assert_contains('view_subscriptions.php?renews=4">Show the subscriptions</a>', $html);
	pg_assert_same(false, strpos($html, 'view_email_campaign_profiles.php'));
}

function test_price_subscriptions_says_when_nobody_is_mailed()
{
	$rows = price_subscriptions_test_rows(array(4 => 'Tea'));

	pg_assert_contains('No e-mail tells the customers of a changed price', pg_product_price_sentence($rows, price_subscriptions_test_say(array('mailed' => false)), false));
	pg_assert_contains('view_email_campaign_profiles.php', pg_product_price_sentence($rows, price_subscriptions_test_say(array('mailed' => false))));
	pg_assert_same(false, strpos(pg_product_price_sentence($rows, price_subscriptions_test_say(array('mailed' => false, 'door' => ''))), 'view_email_campaign_profiles.php'), 'no link without the e-mail right');
}

function test_price_subscriptions_of_many_names_the_first_and_counts_the_rest()
{
	$rows = price_subscriptions_test_rows(array(4 => '<b>Tea</b>', 5 => 'Cup', 6 => 'Pot', 7 => 'Tray', 8 => ''));
	$say = price_subscriptions_test_say(array('products' => 5, 'named' => true));

	pg_assert_contains('5 products with a new price have running subscriptions: <b>Tea</b>, Cup, Pot and 2 more. 10 subscriptions go on renewing them.', pg_product_price_sentence($rows, $say, false));

	$html = pg_product_price_sentence($rows, $say);
	pg_assert_contains('edit_product.php?id=4">&lt;b&gt;Tea&lt;/b&gt;</a>', $html);
	pg_assert_contains('renews=4,5,6,7,8"', $html);

	pg_assert_contains('1 product with a new price has running subscriptions: SKU-8. 2 subscriptions go on renewing it.',
		pg_product_price_sentence(array_slice($rows, 4), price_subscriptions_test_say(array('named' => true)), false));
}

function test_price_subscriptions_of_a_value_applied_row_by_row()
{
	pg_assert_same(null, pg_product_notice_ids(array()), 'a single cell');
	pg_assert_same(array(), pg_product_notice_ids(array('notice_ids' => '')), 'the first row of many');
	pg_assert_same(array(4, 6), pg_product_notice_ids(array('notice_ids' => '4,6,4,x,-2')));
	pg_assert_same(null, pg_product_notice_ids(array('notice_ids' => array('4'))));

	$rows = price_subscriptions_test_rows(array(4 => 'Tea', 5 => 'Cup', 6 => 'Pot'));
	$moved = pg_product_price_moved($rows, array(4 => 1000, 5 => 1000, 6 => 900), array(4));
	pg_assert_same(array('4', '6'), array_column($moved, 'id'), 'the row before and this one');

	$script = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_list_table_edit.js');
	pg_assert_contains('told = data.notice_ids', $script);
	pg_assert_contains('html: result.notice', $script);
}

function test_price_subscriptions_query()
{
	$sql = preg_replace('/\s+/', ' ', pg_product_price_renewed_sql(array(4, '6 OR 1=1'), true));

	pg_assert_contains("s.status IN ('active', 'past_due')", $sql);
	pg_assert_contains("products.selection_type <> 'donation'", $sql);
	pg_assert_contains('products.id IN (4,6) OR', $sql);
	pg_assert_contains("products.bundle_pricing = 'sum'", $sql, 'a bundle whose price follows its products');
	pg_assert_same(false, strpos(pg_product_price_renewed_sql(array(4), false), 'bundle'), 'before the upgrade adds bundles');
	pg_assert_same(false, strpos(pg_product_price_renewed_sql(null, true), 'products.id IN'), 'a file: every renewed product');
	pg_assert_same(false, strpos(pg_subscription_operator_where(array('renewing' => true)), 'product_id'));
}

function test_price_subscriptions_is_said_at_every_quick_door()
{
	foreach (array(
		'/view_products.php' => 'pg_pb_quick_update($edit',
		'/edit_products.php' => 'foreach ($product_ids as $product_id)',
		'/includes/explorer/handle_products_bulk.php' => 'foreach ($product_ids as $product_id => $product_row)',
		'/includes/explorer/handle_catalog_edit.php' => '"UPDATE products',
		'/import_products.php' => 'UPDATE products',
	) as $file => $write) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . $file);
		$before = strpos($source, 'pg_product_price_renewed(');
		$at = strpos($source, $write, (int) $before);
		$after = strpos($source, 'pg_product_price_told(');

		pg_assert_same(1, substr_count($source, 'pg_product_price_renewed('), $file . ' reads once');
		pg_assert_true(($before !== false) && ($at !== false) && ($after !== false) && ($before < $at) && ($at < $after), $file . ' reads the prices before its write and tells after it');
	}

	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');
	pg_assert_contains('response.price_subscriptions_html', $screen);
	pg_assert_contains("price_subscriptions_html' => pg_product_price_ahead_html(", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_products_bulk.php'));
}
