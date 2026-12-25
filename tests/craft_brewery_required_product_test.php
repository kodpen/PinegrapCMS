<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The product another one requires, put in the cart by the checkout
 * (includes/fn/cart_product_changes.php, submit_order.php,
 * shopping_cart.php): how the shopper reads about it and whom it goes to.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_product_changes.php');

// The designed checkout said "IPA-330 requires DEP-BOTTLE": item codes.
function test_craft_brewery_required_product_notice_names()
{
	$notice = pg_required_product_notice(
		array('short_description' => 'Harbour IPA <b>', 'product_name' => 'IPA-330'),
		array('short_description' => 'Bottle deposit', 'name' => 'DEP-BOTTLE')
	);
	pg_assert_contains('Harbour IPA &lt;b&gt;', $notice, 'the product by its shown name, escaped');
	pg_assert_contains('Bottle deposit', $notice, 'the required product by its shown name');
	pg_assert_same(false, strpos($notice, 'IPA-330'), 'no item code');
	pg_assert_same(false, strpos($notice, 'DEP-BOTTLE'), 'no item code of the required product');

	$coded = pg_required_product_notice(array('short_description' => '', 'name' => 'IPA-330'), array('short_description' => ' ', 'name' => 'DEP-BOTTLE'));
	pg_assert_contains('IPA-330', $coded, 'the code where there is no shown name');
	pg_assert_contains('DEP-BOTTLE', $coded, 'the required code where there is no shown name');
}

function test_craft_brewery_required_product_notice_callers()
{
	foreach (array('submit_order.php', 'shopping_cart.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains('$liveform->add_notice(pg_required_product_notice(', $source, $file . ' writes the one notice');
	}
}
