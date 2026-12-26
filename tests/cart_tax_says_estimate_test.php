<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the cart calls its tax an estimate until the checkout took it on
 * the buyer's address (pg_cart_tax_is_estimate(), pg_cart_tax_estimate_html(),
 * includes/fn/widgets_cart.php), and no longer after that.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A line of 100.00; $charged: the rate the checkout wrote, null for none yet.
function cart_tax_says_estimate_test_line($charged, $address, $more = array())
{
	return $more + array('price' => 10000, 'quantity' => 1, 'taxable' => 1, 'tax_rate' => null,
		'tax_total' => ($charged === null) ? 0 : (int) round(100 * $charged), 'charged_rate' => $charged, 'has_address' => $address);
}

function test_cart_tax_says_estimate_without_an_address()
{
	pg_assert_same(true, pg_cart_tax_is_estimate(array(cart_tax_says_estimate_test_line(null, false)), 20.0), 'nobody was asked yet');
	pg_assert_same(true, pg_cart_tax_is_estimate(array(cart_tax_says_estimate_test_line(20, false)), 20.0), 'a tax no address stands behind');
	pg_assert_same(true, pg_cart_tax_is_estimate(array(cart_tax_says_estimate_test_line(null, true)), 20.0), 'an address the checkout has not taxed');
}

// The express order page starts its form with the shop's default country and
// writes it on the order when it is opened.
function test_cart_tax_says_estimate_after_the_checkout_was_only_opened()
{
	pg_assert_same(false, pg_cart_billing_is_buyers(array('billing_country' => ''), 'US'));
	pg_assert_same(false, pg_cart_billing_is_buyers(array('billing_country' => 'US', 'billing_state' => '', 'billing_city' => ''), 'US'), 'the form\'s own start');
	pg_assert_same(true, pg_cart_billing_is_buyers(array('billing_country' => 'DE'), 'US'), 'a country the buyer picked');
	pg_assert_same(true, pg_cart_billing_is_buyers(array('billing_country' => 'US', 'billing_zip_code' => '78701'), 'US'), 'an address typed');
	pg_assert_same(true, pg_cart_billing_is_buyers(array('billing_country' => 'DE'), ''), 'a shop with no default country');
}

function test_cart_tax_says_estimate_no_more_after_the_checkout()
{
	$taxed = cart_tax_says_estimate_test_line(20, true);

	pg_assert_same(false, pg_cart_tax_is_estimate(array($taxed), 20.0));
	pg_assert_same(false, pg_cart_tax_is_estimate(array(cart_tax_says_estimate_test_line(0, true)), 0.0), 'a zone without a tax was taken too');
	pg_assert_same(true, pg_cart_tax_is_estimate(array($taxed, cart_tax_says_estimate_test_line(null, true)), 20.0), 'a line added since');
	pg_assert_same(true, pg_cart_tax_is_estimate(array(array('quantity' => 2) + $taxed), 20.0), 'a quantity changed since');
	pg_assert_same(false, pg_cart_tax_is_estimate(array($taxed, cart_tax_says_estimate_test_line(null, false, array('taxable' => 0))), 20.0), 'an untaxable line asks nothing');
	pg_assert_same(false, pg_cart_tax_is_estimate(array(), 20.0));
}

function test_cart_tax_says_estimate_under_the_amount()
{
	pg_assert_same('$20.00', pg_cart_tax_estimate_html('$20.00', false), 'the checkout\'s tax stands as it did');
	$html = pg_cart_tax_estimate_html('$20.00', true);
	pg_assert_contains('$20.00', $html);
	pg_assert_contains(h(lang('Estimated, final at checkout')), $html);

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_cart.php');
	pg_assert_true(preg_match("/'__cart_tax'\s*=> pg_cart_tax_estimate_html\(/", $source) === 1, 'the cart\'s tax token');
}

function test_cart_tax_says_estimate_in_the_notice()
{
	if (defined('ECOMMERCE_TAX') && ECOMMERCE_TAX != true) return;

	pg_assert_contains(lang('The tax shown is an estimate'), _pg_cart_tax_shipping_notice(true, true, false, 0, true));
	pg_assert_false(stripos(_pg_cart_tax_shipping_notice(true, true, false, 0, false), 'tax'), 'not of a tax the checkout took');
}
