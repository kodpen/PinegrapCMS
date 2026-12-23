<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the boxes that take a figure with a decimal part: they are text
 * boxes with the decimal keyboard, since a number box drops the comma in a
 * browser whose language writes a point ("50,00" is given to the page as
 * 5000) and cuts "1.234,56" to 1.23456 in every language, and what is typed
 * in them reaches the save as it was meant.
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

/**
 * The input tags of a source whose name attribute starts with $name.
 */
function typed_number_boxes_tags($file, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	preg_match_all('/<input\b(?:<\?.*?\?>|\' \. .*? \. \'|[^>])*\bname="' . preg_quote($name, '/') . '.*$/m', $source, $found);

	return $found[0];
}

function typed_number_boxes_assert_text($file, $name, $count)
{
	$tags = typed_number_boxes_tags($file, $name);
	pg_assert_same($count, count($tags), $file . ': ' . $name . ' boxes found');

	foreach ($tags as $tag) {
		pg_assert_contains('type="text"', $tag, $file . ': ' . $name . ' keeps the comma typed in it');
		pg_assert_contains('inputmode="decimal"', $tag, $file . ': ' . $name . ' opens the decimal keyboard');
	}
}

function test_donation_boxes_keep_the_comma_typed()
{
	typed_number_boxes_assert_text('includes/templates/order_form.php', 'donation_', 1);

	foreach (array('shopping_cart', 'express_order') as $page) {
		typed_number_boxes_assert_text('includes/templates/' . $page . '.php', 'donations[', 2);
		typed_number_boxes_assert_text('includes/templates/' . $page . '.php', 'quick_add_amount', 1);
	}
}
