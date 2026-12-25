<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a cart with several products that may not go to the address
 * (wine to a country the shop sends only glasses to): every one of them is
 * named at once, and no message blames the address or the shipping method
 * (includes/fn/shipping_forced_methods.php, express_order.php, shipping.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping_forced_methods.php');

function wine_shop_destination_items()
{
	return array(
		array('product_id' => 76, 'name' => 'RIESLING', 'short_description' => 'Riesling 2025'),
		array('product_id' => 80, 'name' => 'GLASS', 'short_description' => 'Wine glasses'),
		array('product_id' => 82, 'name' => 'MIXED-6', 'short_description' => 'Mixed case'),
		array('product_id' => 76, 'name' => 'RIESLING', 'short_description' => 'Riesling 2025'),
	);
}

function test_wine_shop_destination_every_refused_product_is_named_once()
{
	$asked = array();
	$names = pg_shipping_refused_names(wine_shop_destination_items(), 'NL', '', function ($product_id, $country, $state) use (&$asked) {
		$asked[] = $country;
		return ($product_id === 80);
	});

	pg_assert_same(array('RIESLING - Riesling 2025', 'MIXED-6 - Mixed case'), $names, 'both wines, the glasses not, a second line of one product once');
	pg_assert_same(array('NL'), array_values(array_unique($asked)));

	$text = pg_shipping_refused_text($names, 'We cannot send this there.');
	pg_assert_same('We cannot send this there. (RIESLING - Riesling 2025, MIXED-6 - Mixed case)', $text, 'the shop\'s own sentence, then every name');
	pg_assert_contains('RIESLING - Riesling 2025, MIXED-6', pg_shipping_refused_text($names, ''), 'the built-in sentence names them too');
}

function test_wine_shop_destination_nothing_refused_says_nothing()
{
	pg_assert_same(array(), pg_shipping_refused_names(wine_shop_destination_items(), 'DE', '', function () {
		return true;
	}));
}

// An error is kept under its field: with one empty field for all of them the
// last product, and the last recipient, overwrote the ones before.
function test_wine_shop_destination_express_order_keeps_one_error_a_recipient()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/express_order.php');

	pg_assert_contains("\$liveform->mark_error(\$prefix . 'destination', h(pg_shipping_refused_text(\$refused_names, ECOMMERCE_PRODUCT_RESTRICTION_MESSAGE)) . \$output_message_ship_to_name);", $source);
	pg_assert_contains('if ($order_submitted && empty($refused_names)) {', $source, 'a refused product asks for no shipping method');
}

function test_wine_shop_destination_method_list_names_every_product()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/shipping.php');

	pg_assert_contains('pg_shipping_refused_text($refused_names, ECOMMERCE_PRODUCT_RESTRICTION_MESSAGE)', $source);
}
