<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a product switched off says of the places it goes on in
 * (includes/fn/product_off_sale.php): the sentence, the subscriptions it
 * counts, the products list's view it links to, and the screens that say it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_off_sale.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');

function product_off_sale_test_facts($bundles, $subscriptions = array(), $products = 1)
{
	$rows = array();

	foreach ($bundles as $id => $name) {
		$rows[] = array('id' => $id, 'name' => 'SKU-' . $id, 'short_description' => $name);
	}

	return array('products' => $products, 'bundles' => $rows, 'subscriptions' => $subscriptions);
}

function test_product_off_sale_says_nothing_without_a_place()
{
	pg_assert_same('', pg_product_off_sale_sentence(product_off_sale_test_facts(array())));
	pg_assert_same('', pg_product_off_sale_sentence(product_off_sale_test_facts(array(), array(4 => 0))));
	pg_assert_same('', pg_product_off_sale_sentence(array()));
	pg_assert_same('', pg_product_off_sale_sentence(product_off_sale_test_facts(array()), false));
}

function test_product_off_sale_names_the_bundle_and_counts_the_subscriptions()
{
	$facts = product_off_sale_test_facts(array(9 => 'Tea set'), array(4 => 3));

	pg_assert_same('Still sold in the bundle Tea set. 3 subscriptions go on renewing it.', pg_product_off_sale_sentence($facts, false));

	$html = pg_product_off_sale_sentence($facts);
	pg_assert_contains('Still sold in the bundle <a href="', $html);
	pg_assert_contains('edit_product.php?id=9">Tea set</a>.', $html);
	pg_assert_contains('view_subscriptions.php?renews=4">', $html, 'the list of just those subscriptions');

	pg_assert_same('1 subscription goes on renewing it.', pg_product_off_sale_sentence(product_off_sale_test_facts(array(), array(4 => 1)), false));
	pg_assert_same('Still sold in the bundles Tea set, Gift box.', pg_product_off_sale_sentence(product_off_sale_test_facts(array(9 => 'Tea set', 10 => 'Gift box')), false));
}

function test_product_off_sale_of_several_products()
{
	$facts = product_off_sale_test_facts(array(), array(4 => 2, 5 => 0, 6 => 1), 5);

	pg_assert_same('3 subscriptions go on renewing them.', pg_product_off_sale_sentence($facts, false));
	pg_assert_contains('view_subscriptions.php?renews=4,6">', pg_product_off_sale_sentence($facts), 'only the products that have some');
	pg_assert_same('1 subscription goes on renewing one of them.', pg_product_off_sale_sentence(product_off_sale_test_facts(array(), array(4 => 1), 5), false));

	// Past what the subscriptions list reads from its address, no filter is
	// written that the list would cut short.
	$html = pg_product_off_sale_sentence(product_off_sale_test_facts(array(), array_fill(1, PG_SUBSCRIPTION_RENEWS_MAX + 1, 1), 500));
	pg_assert_contains('view_subscriptions.php">', $html);
}

function test_product_off_sale_counts_many_bundles()
{
	$names = array(1 => 'A', 2 => 'B', 3 => 'C');
	pg_assert_same('Still sold in the bundles A, B, C.', pg_product_off_sale_sentence(product_off_sale_test_facts($names), false));

	$names[4] = 'D';
	pg_assert_same('Still sold in 4 bundles.', pg_product_off_sale_sentence(product_off_sale_test_facts($names), false));

	$html = pg_product_off_sale_sentence(product_off_sale_test_facts($names, array(4 => 2)));
	pg_assert_contains('view_products.php?filter=off_sale_part_bundles">', $html);
	pg_assert_contains('Still sold in 4 bundles. 2 subscriptions go on renewing it. <a', $html, 'the links stand after the sentences');
}

function test_products_list_draws_its_messages_inside_the_frame()
{
	// Before the frame they print as site markup, unreadable on a dark panel.
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/view_products.php');
	pg_assert_true(strpos($source, '$liveform->get_warnings()') > strrpos($source, 'pg_page_shell('));
}

function test_product_off_sale_links_as_data()
{
	$links = pg_product_off_sale_links(product_off_sale_test_facts(array(9 => 'Tea & set'), array(4 => 3, 5 => 0)));

	pg_assert_same('Tea & set', $links['bundles'][0]['label'], 'not escaped');
	pg_assert_contains('edit_product.php?id=9', $links['bundles'][0]['url']);
	pg_assert_same(1, count($links['lists']));
	pg_assert_contains('view_subscriptions.php?renews=4', $links['lists'][0]['url']);
	pg_assert_same(array('bundles' => array(), 'lists' => array()), pg_product_off_sale_links(array()));
}

function test_product_off_sale_names_are_text()
{
	$facts = product_off_sale_test_facts(array(9 => '<b>Tea & "set"</b>', 10 => ''));

	$html = pg_product_off_sale_sentence($facts);
	pg_assert_contains('&lt;b&gt;Tea &amp; &quot;set&quot;&lt;/b&gt;</a>', $html);
	pg_assert_contains('>SKU-10</a>', $html, 'without a title, its code');
	pg_assert_contains('<b>Tea & "set"</b>', pg_product_off_sale_sentence($facts, false), 'the plain text is not escaped');
}

function test_subscriptions_that_renew_products()
{
	pg_assert_same(array(4, 6), pg_subscription_operator_filter(array('renews' => '4,6,4,x,-2'))['renews']);
	pg_assert_same(array(), pg_subscription_operator_filter(array('renews' => array('4')))['renews']);
	pg_assert_same(array(), pg_subscription_operator_filter(array())['renews']);
	pg_assert_same(PG_SUBSCRIPTION_RENEWS_MAX, count(pg_subscription_operator_filter(array('renews' => implode(',', range(1, PG_SUBSCRIPTION_RENEWS_MAX + 20))))['renews']));

	$where = pg_subscription_operator_where(array('renews' => array(4, 6)));
	pg_assert_contains("(s.status IN ('active', 'past_due'))", $where, 'what the renewal charges: a paused one waits for its customer');
	pg_assert_contains('(s.product_id IN (4,6))', $where);
	pg_assert_same('1 = 1', pg_subscription_operator_where(array('renews' => array())));
}

function test_bundles_with_a_product_off_sale_view()
{
	$sql = pg_product_off_sale_part_bundles_where();

	pg_assert_contains("products.bundle = '1'", $sql);
	pg_assert_contains("products.enabled = '1'", $sql, 'a bundle on sale alone');
	pg_assert_contains("part.enabled = '0'", $sql);
	pg_assert_contains("'off_sale_part_bundles'", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php'));
}

function test_product_off_sale_is_said_where_a_product_is_switched_off()
{
	foreach (array('/edit_product.php', '/edit_products.php', '/view_products.php', '/includes/explorer/handle_products_bulk.php') as $file) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . $file);
		$before = strpos($source, 'pg_products_on_sale_among(');
		$after = strpos($source, 'pg_product_switched_off_');

		pg_assert_true(($before !== false) && ($after !== false) && ($before < $after), $file . ' reads what was on sale before its write, and tells after it');
	}

	$loop = pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_products.php');
	pg_assert_true(strpos($loop, 'pg_products_on_sale_among(') < strpos($loop, 'foreach ($product_ids as $product_id)'), 'one read, not one for each product');

	pg_assert_contains('toast(saveResponse.message_html', pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php'));
	pg_assert_contains('notice_html', pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_list_table_edit.js'));
}
