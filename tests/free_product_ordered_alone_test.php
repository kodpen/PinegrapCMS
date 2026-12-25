<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for free products ordered on their own (pg_free_lines_alone() with the
 * shop's switch, pg_free_products_alone_on(), includes/fn/ecommerce.php) and
 * for what the payment services are sent when only the delivery is charged.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function free_product_line($id, $changes = array())
{
	return array_merge(array(
		'id' => (string) $id, 'ship_to_id' => '10', 'price' => '0',
		'added_by_offer' => '0', 'discounted_by_offer' => '0', 'discount_product_target' => null,
		'product_price' => '0', 'selection_type' => 'quantity',
	), $changes);
}

function free_product_ids($lines, $on = true)
{
	return array_map('intval', array_column(pg_free_lines_alone($lines, $on), 'id'));
}

function test_free_product_goes_alone_only_with_the_switch_on()
{
	pg_assert_same(array(1), free_product_ids(array(free_product_line(1)), false), 'off');
	pg_assert_same(array(1), array_map('intval', array_column(pg_free_lines_alone(array(free_product_line(1))), 'id')), 'off unless said');
	pg_assert_same(array(), free_product_ids(array(free_product_line(1))), 'on');
	pg_assert_same(array(), free_product_ids(array(free_product_line(1), free_product_line(2))), 'two free products together');
	pg_assert_same(array(), free_product_ids(array(free_product_line(1), free_product_line(2, array('ship_to_id' => '20')))), 'and to two recipients');
}

function test_free_product_an_offers_line_stays_refused()
{
	$gift = array('added_by_offer' => '1', 'discounted_by_offer' => '1');

	pg_assert_same(array(1), free_product_ids(array(free_product_line(1, $gift + array('product_price' => '2500')))), 'a gift');
	pg_assert_same(array(1), free_product_ids(array(free_product_line(1, $gift))), 'a gift whose own price is 0');
	pg_assert_same(array(2), free_product_ids(array(free_product_line(1), free_product_line(2, $gift))), 'a free product does not carry a gift');
	pg_assert_same(array(1), free_product_ids(array(free_product_line(1, array('discounted_by_offer' => '1', 'product_price' => '2500')))), 'a paid product a coupon made free');
	pg_assert_same(array(), free_product_ids(array(free_product_line(1, array('discounted_by_offer' => '1')))), 'a coupon on a product that is free anyway');
}

function test_free_product_only_its_own_price_counts()
{
	// A customer's price list or a market's price took it to 0.
	pg_assert_same(array(1), free_product_ids(array(free_product_line(1, array('product_price' => '2500')))), 'a price list');
	// The product was deleted: what it cost is not known.
	pg_assert_same(array(1), free_product_ids(array(free_product_line(1, array('product_price' => null, 'selection_type' => null)))), 'no product');
	// Each variant is a product with its own price.
	pg_assert_same(array(2), free_product_ids(array(free_product_line(1), free_product_line(2, array('product_price' => '900', 'ship_to_id' => '20')))), 'a variant at 0 beside a paid one made free');
	// A line whose price comes from an option or the buyer is a paid line.
	pg_assert_same(array(), free_product_ids(array(free_product_line(1, array('price' => '500'))), false), 'a paid option');
	pg_assert_same(array(), free_product_ids(array(free_product_line(1, array('price' => '500', 'selection_type' => 'donation'))), false), 'an amount typed');
	pg_assert_same(array(1), free_product_ids(array(free_product_line(1, array('selection_type' => 'donation')))), 'no amount typed');
}

// The statement hands the rule what it reads.
function test_free_product_the_cart_and_the_submit_read_the_switch()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	$start = strpos($source, 'function pg_cart_free_lines_alone(');
	$body = substr($source, $start, 1500);

	pg_assert_contains('products.price AS product_price', $body);
	pg_assert_contains('products.selection_type', $body);
	pg_assert_contains('pg_free_products_alone_on()', $body);
}

function test_free_product_settings_switch()
{
	$card = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/commerce.php');
	$save = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/commerce.save.php');

	pg_assert_contains("lang('Free products can be ordered on their own')", $card);
	pg_assert_contains('name="ecommerce_free_products_alone_card" value="1"', $card);
	pg_assert_contains("if (post_value('ecommerce_free_products_alone_card') && pg_schema_has('config_text')) {", $save, 'saved only when drawn');
	pg_assert_contains("pg_config_text_save('ecommerce_free_products_alone', post_value('ecommerce_free_products_alone') ? '1' : '');", $save);
}

// Goods at no price with a delivery to pay: the services want a price above 0
// and a basket that adds up to it.
function test_free_product_delivery_alone_is_what_the_basket_holds()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/payments/paytr.php');
	pg_payment_iyzico_sdk();
	$lines = array(array('id' => '1', 'product_name' => 'SAMPLE', 'short_description' => 'Sample', 'price' => '0', 'quantity' => '1', 'shippable' => '1'));

	pg_assert_same(4990, pg_payment_iyzico_price(0, 4990), 'the delivery');
	pg_assert_same(9490, pg_payment_iyzico_price(9490, 10714), 'the goods');
	pg_assert_same(0, pg_payment_iyzico_price(0, 0));

	$items = pg_payment_iyzico_basket($lines, 4990);
	pg_assert_same(1, count($items));
	pg_assert_same('49.90', $items[0]->getPrice());
	pg_assert_same(lang('Shipping'), $items[0]->getName());
	pg_assert_same(lang('Shipping'), $items[0]->getCategory1());
	pg_assert_true((string) $items[0]->getId() !== '');
	pg_assert_same(array(), pg_payment_iyzico_basket($lines, 0), 'nothing charged');

	pg_assert_same(array(array(lang('Shipping'), '49.90', 1)), json_decode(base64_decode(pg_payment_paytr_basket($lines, 4990)), true), 'PayTR');
	pg_assert_same(array(), json_decode(base64_decode(pg_payment_paytr_basket($lines)), true));
	pg_assert_same(array(array(lang('Shipping'), '49.90', 1)), json_decode(base64_decode(pg_payment_paytr_basket($lines, null, '', 4990)), true), 'PayTR, the tax on top of the prices');
}

function test_free_product_paypal_is_sent_no_item_total_of_zero()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php');

	pg_assert_same(2, substr_count($source, 'if (($gift_card_discount == 0) && ($surcharge == 0) && ($subtotal > $discount)) {'));
}
