<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the MailChimp sync of the general job (mailchimp.php and
 * includes/fn/mailchimp_sync.php): every page of a MailChimp list is read,
 * and a product or variant always carries a title. No database and no
 * MailChimp.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/mailchimp_sync.php');

function mailchimp_sync_test_source($from, $to)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/mailchimp.php');
	$start = strpos($source, $from);
	$end = strpos($source, $to, ($start === false) ? 0 : $start);

	pg_assert_true(($start !== false) && ($end !== false), $from . ' found');

	return (string) substr($source, (int) $start, (int) $end - (int) $start);
}

function test_mailchimp_sync_page_path_asks_for_one_page()
{
	pg_assert_same('/ecommerce/stores/s1/products?count=1000&offset=0', pg_mailchimp_page_path('/ecommerce/stores/s1/products', 0));
	pg_assert_same('/lists/l1/merge-fields?fields=merge_fields.tag,total_items&count=1000&offset=2000', pg_mailchimp_page_path('/lists/l1/merge-fields?fields=merge_fields.tag,total_items', 2000));
}

function test_mailchimp_sync_next_offset_reads_until_total()
{
	$full = array('total_items' => 2500, 'products' => array_fill(0, 1000, array('id' => 'p-1')));
	$last = array('total_items' => 2500, 'products' => array_fill(0, 500, array('id' => 'p-1')));

	pg_assert_same(1000, pg_mailchimp_next_offset($full, 'products', 0), 'a full first page asks for the second');
	pg_assert_same(2000, pg_mailchimp_next_offset($full, 'products', 1000), 'a full second page asks for the third');
	pg_assert_same(null, pg_mailchimp_next_offset($last, 'products', 2000), 'the last page ends the reading');
	pg_assert_same(null, pg_mailchimp_next_offset(array('total_items' => 0, 'products' => array()), 'products', 0), 'an empty list ends at once');
	pg_assert_same(null, pg_mailchimp_next_offset(null, 'products', 0), 'an answer that is not JSON ends the reading');
	pg_assert_same(null, pg_mailchimp_next_offset(array('products' => array()), 'products', 0), 'an empty page ends even without a total');
}

function test_mailchimp_sync_lists_are_read_page_by_page()
{
	$products = mailchimp_sync_test_source('function mailchimp_sync_products()', 'function mailchimp_sync_orders()');
	$orders = mailchimp_sync_test_source('function mailchimp_sync_orders()', 'function mailchimp_request(');

	pg_assert_same(0, preg_match('/count=999999/', $products . $orders), 'no single request asks for the whole list');
	pg_assert_true(strpos($products, "mailchimp_request_all('/ecommerce/stores/'") !== false, 'the product sync reads every page of the store products');
	pg_assert_same(2, substr_count($orders, 'mailchimp_request_all('), 'the order sync reads every page of the products and merge fields');
}

function test_mailchimp_sync_title_falls_back_to_the_name()
{
	pg_assert_same('Blue mug', pg_mailchimp_title('Blue mug', 'MUG-1'));
	pg_assert_same('MUG-1', pg_mailchimp_title('', 'MUG-1'), 'an empty short description takes the product name');
	pg_assert_same('MUG-1', pg_mailchimp_title('   ', 'MUG-1'), 'a blank short description takes the product name');
	pg_assert_same('MUG-1', pg_mailchimp_title(null, 'MUG-1'), 'a deleted product (no short description) takes the order line name');
}

function test_mailchimp_sync_products_and_variants_carry_a_title()
{
	$products = mailchimp_sync_test_source('function mailchimp_sync_products()', 'function mailchimp_sync_orders()');

	pg_assert_same(0, preg_match("/\\['title'\\] = \\\$product\\['short_description'\\]/", $products), 'no title is the bare short description');
	pg_assert_same(3, substr_count($products, "pg_mailchimp_title(\$product['short_description'], \$product['name'])"), 'the group variant, the variant and the standalone product take a title');
}

function test_mailchimp_sync_order_without_lines_is_marked()
{
	$orders = mailchimp_sync_test_source('function mailchimp_sync_orders()', 'function mailchimp_request(');
	$start = strpos($orders, 'if (!$items) {');
	$block = (string) substr($orders, (int) $start, 400);

	pg_assert_true($start !== false, 'the order without lines is found');
	$mark = strpos($block, "UPDATE orders SET mailchimp_sync_timestamp = '\" . e(\$timestamp) . \"'");

	pg_assert_true(($mark !== false) && ($mark < strpos($block, 'continue;')), 'it is marked before the next order, so it does not come back in every batch');
}

function test_mailchimp_sync_order_already_in_mailchimp_is_marked()
{
	$orders = mailchimp_sync_test_source('function mailchimp_sync_orders()', 'function mailchimp_request(');
	$start = strpos($orders, "'path' => '/ecommerce/stores/' . MAILCHIMP_STORE_ID . '/orders',");
	$block = (string) substr($orders, (int) $start, 3000);
	$check = preg_match("/'\\/orders\\/' \\.\\s+rawurlencode\\(\\\$order\\['id'\\]\\)/", $block, $found, PREG_OFFSET_CAPTURE) ? $found[0][1] : false;
	$abort = strpos($block, 'return $response;');

	pg_assert_true($start !== false, 'the order post is found');
	pg_assert_true(($check !== false) && ($check < $abort), 'a refused post asks whether MailChimp already has the order before the sync stops');
}

function test_mailchimp_sync_opt_in_follows_the_order_box()
{
	pg_assert_same(false, pg_mailchimp_opt_in_status(0, null), 'an unticked box without a contact is not subscribed');
	pg_assert_same(false, pg_mailchimp_opt_in_status(0, array('opt_in' => '1')), 'a contact that started at 1 does not subscribe an unticked order');
	pg_assert_same(true, pg_mailchimp_opt_in_status(1, null), 'a ticked box without a contact is subscribed');
	pg_assert_same(true, pg_mailchimp_opt_in_status('1', array('opt_in' => '1')), 'a ticked box and a contact still opted in are subscribed');
	pg_assert_same(false, pg_mailchimp_opt_in_status(1, array('opt_in' => '0')), 'a later opt-out on the site wins over the ticked box');
	pg_assert_same(false, pg_mailchimp_opt_in_status(null, false), 'an order without the column is not subscribed');
}

function test_mailchimp_sync_orders_send_the_decided_opt_in()
{
	$orders = mailchimp_sync_test_source('function mailchimp_sync_orders()', 'function mailchimp_request(');

	pg_assert_true(strpos($orders, "\$mailchimp_order['customer']['opt_in_status'] = pg_mailchimp_opt_in_status(\$order['opt_in'], \$contact);") !== false, 'the order sends the opt-in of the order box and the newest contact');
}
