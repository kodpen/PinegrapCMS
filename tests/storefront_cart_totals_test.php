<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The storefront API's cart and the cart page tell one cart the same amounts:
 * both take them from pg_cart_totals(). The expected figures are those the
 * cart page printed while it still worked them out by itself.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A cart of three chairs, one on offer and a file to download, and two more
// chairs for somebody else, priced as the cart holds them. A line is the
// recipient's number (0: nothing to ship), the quantity and the unit price.
function _storefront_cart_totals_cases()
{
	$usd = array(array(1, 3, 29995), array(1, 1, 26996), array(0, 1, 1495));
	$eur = array(array(1, 3, 27406), array(1, 1, 24665), array(0, 1, 1366));
	$taxed = array('US', 'TX');
	$untaxed = array('US', 'NY');

	return array(
		'tax added, no address yet' => array(
			array('include' => 0, 'currency' => 'USD', 'discount' => 0, 'lines' => array($usd[0]), 'recipients' => array(1 => array('', '', 0))),
			array(89985, 0, 7424, 0, 97409)),
		'a discount and a gift card' => array(
			array('include' => 0, 'currency' => 'USD', 'discount' => 11848, 'gift_card' => 2500, 'lines' => $usd, 'recipients' => array(1 => array('', '', 0))),
			array(118476, 11848, 8797, 0, 115425)),
		'two addresses, one without tax' => array(
			array('include' => 0, 'currency' => 'USD', 'discount' => 17847, 'gift_card' => 2500, 'lines' => array_merge($usd, array(array(2, 2, 29995))), 'recipients' => array(1 => array_merge($taxed, array(58800)), 2 => array_merge($untaxed, array(29400)))),
			array(178466, 17847, 8797, 88200, 257616)),
		'the prices hold their tax' => array(
			array('include' => 1, 'currency' => 'USD', 'discount' => 17389, 'gift_card' => 2500, 'lines' => array_merge($usd, array(array(2, 2, 27709))), 'recipients' => array(1 => array_merge($taxed, array(58800)), 2 => array_merge($untaxed, array(29400)))),
			array(173894, 17389, 8126, 88200, 244705)),
		'a second currency' => array(
			array('include' => 0, 'currency' => 'EUR', 'discount' => 16306, 'gift_card' => 2500, 'lines' => array_merge($eur, array(array(2, 2, 27406))), 'recipients' => array(1 => array_merge($taxed, array(53726)), 2 => array_merge($untaxed, array(26863)))),
			array(163061, 16306, 8037, 80589, 235381)),
		'a second currency, the tax in the prices' => array(
			array('include' => 1, 'currency' => 'EUR', 'discount' => 15888, 'gift_card' => 2500, 'lines' => array_merge($eur, array(array(2, 2, 25317))), 'recipients' => array(1 => array_merge($taxed, array(53726)), 2 => array_merge($untaxed, array(26863)))),
			array(158883, 15888, 7425, 80589, 223584)),
	);
}

function test_storefront_cart_totals_are_the_cart_pages()
{
	$cases = _storefront_cart_totals_cases();
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/storefront_cart_totals_run.php') . ' '
		. escapeshellarg(json_encode(array_column($cases, 0))) . ' 2>&1');
	$got = json_decode(substr($output, (int) strrpos($output, '@@') + 2), true);

	pg_assert_true(is_array($got), 'the helper answered: ' . substr($output, 0, 500));

	foreach (array_keys($cases) as $number => $name) {
		list($case, $expected) = $cases[$name];
		$totals = $got[$number];
		pg_assert_same($expected, array($totals['subtotal'], $totals['discount'], $totals['tax'], $totals['shipping'], $totals['total']), $name);
		pg_assert_same((bool) $case['include'], $totals['tax_included'], $name);
	}
}

// Neither place has arithmetic of its own that could come to another figure.
function test_storefront_cart_totals_have_one_place()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_cart.php');
	$page = substr($page, (int) strpos($page, 'function _render_system_widget_shopping_cart('));
	$page = (string) preg_replace('#^\s*//.*$#m', '', substr($page, 0, (int) strpos($page, "\n}\n")));
	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_cart.php');

	pg_assert_same(1, substr_count($page, 'pg_cart_totals($order_id)'), 'the page');
	pg_assert_same(1, substr_count($api, 'pg_cart_totals($order_id)'), 'the API');

	foreach (array('pg_cart_estimate_tax(', 'pg_cart_estimate_line_taxes(', 'pg_order_tax_added(', 'get_order_subtotal(', 'pg_order_shipping_sum(') as $step) {
		pg_assert_false(strpos($api, $step) !== false, 'the API works out no ' . $step);

		if ($step !== 'get_order_subtotal(') {
			pg_assert_false(strpos($page, $step) !== false, 'nor does the page ' . $step);
		}
	}
}
