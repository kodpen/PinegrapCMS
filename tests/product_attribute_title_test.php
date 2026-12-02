<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an attribute's shown title (includes/fn/product_attributes.php):
 * the label, or the name without one, and the "Title: option" line the
 * packing list and the pick list print.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_product_attribute_title()
{
	pg_assert_same('Colour', pg_product_attribute_title('Colour', 'color'), 'a label is the title');
	pg_assert_same('color', pg_product_attribute_title('', 'color'), 'no label gives the name');
	pg_assert_same('color', pg_product_attribute_title('   ', ' color '), 'a label of spaces only gives the name');
	pg_assert_same('Color:', pg_product_attribute_title('Color:', 'color'), 'a label keeps its closing colon for the layouts');
	pg_assert_same('Size', pg_product_attribute_title(' Size ', 'size'), 'the label is trimmed');
	pg_assert_same('', pg_product_attribute_title(null, null), 'neither gives nothing');
}

function test_product_attribute_choice_text()
{
	pg_assert_same('Color: Green', pg_product_attribute_choice_text('Color:', 'color', 'Green'), 'a closing colon is cut once');
	pg_assert_same('Size: M', pg_product_attribute_choice_text('Size', 'size', 'M'), 'a label without a colon');
	pg_assert_same('size: S', pg_product_attribute_choice_text('', 'size', 'S'), 'no label prints the name');
	pg_assert_same('size: S', pg_product_attribute_choice_text('  ', 'size', 'S'), 'a label of spaces only prints the name');
	pg_assert_same('Color: Green', pg_product_attribute_choice_text('Color : ', 'color', 'Green'), 'spaces around the colon go too');
	pg_assert_same('S', pg_product_attribute_choice_text('', '', 'S'), 'no title prints the option alone');
}
