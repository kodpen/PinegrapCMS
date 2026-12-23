<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the parts get_page_content.php draws on the older page types: the
 * header's cart region, the comments block of a product page and the
 * Add Comment form.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The source of get_page_content.php from $from up to $to.
function older_page_regions_part($from, $to)
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/get_page_content.php');
	$start = strpos($source, $from);
	$end = ($start === false) ? false : strpos($source, $to, $start);

	pg_assert_true($end !== false, 'found: ' . $from);

	return substr($source, (int) $start, (int) $end - (int) $start);
}

// A market's cart keeps its lines in the market's currency: €149.00 was
// printed as €3.99, converted from the base currency once more.
function test_older_page_cart_region_prints_in_the_cart_currency()
{
	$region = older_page_regions_part("preg_match('/<cart><\\/cart>/i'", "\$content = preg_replace('/<cart>");
	$begin = strpos($region, "= pg_order_display_begin((int) (\$_SESSION['ecommerce']['order_id'] ?? 0));");
	$price = strpos($region, 'prepare_price_for_output(get_order_subtotal()');
	$end = strpos($region, 'pg_order_display_end($cart_region_display);');

	pg_assert_true(($begin !== false) && ($price !== false) && ($end !== false), 'the display is set and put back');
	pg_assert_true(($begin < $price) && ($price < $end), 'around the subtotal');
}
