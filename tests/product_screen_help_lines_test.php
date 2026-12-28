<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the help lines of Create Product and Edit Product
 * (product_builder.php): every help a field names is drawn, and the settings
 * of the two screens say what they are for.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function product_screen_help_lines_test_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/product_builder.php');
}

// Each "…_help" a field names stands on the page once in the source, so a
// renamed line never leaves its field unexplained.
function test_product_screen_help_lines_named_are_drawn()
{
	$source = product_screen_help_lines_test_source();
	$named = array();

	preg_match_all('/(?:aria-describedby="|\'describedby\'\s*=>\s*\')([a-z0-9_ ]+)["\']/', $source, $found);

	foreach ($found[1] as $ids) {
		foreach (explode(' ', $ids) as $id) {
			if (substr($id, -5) === '_help') {
				$named[$id] = true;
			}
		}
	}

	pg_assert_true(count($named) > 30, 'the fields name their help lines');

	foreach (array_keys($named) as $id) {
		pg_assert_same(1, substr_count($source, ' id="' . $id . '"'), $id . ' is drawn once');
	}
}

// The product form's switch says where the questions stand and where the
// answers are read.
function test_product_screen_help_lines_product_form()
{
	$source = product_screen_help_lines_test_source();

	pg_assert_contains('Questions the customer answers in the cart, under this product, before paying.', $source);
	pg_assert_contains('on its screen here, on the receipt and on the packing slip.', $source);
	pg_assert_false(strpos($source, 'Ask the customer for information when they order this.'), 'the line that said neither is gone');
}
