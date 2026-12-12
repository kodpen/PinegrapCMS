<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Product screen's Details editor folds and opens by itself when it
 * holds anything a visitor would see (pg_pb_rich_text_filled()); the two
 * quantity choices sit in their own groups under one legend each.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/product_builder.php');

function test_product_builder_rich_text_filled()
{
	pg_assert_false(pg_pb_rich_text_filled(''));
	pg_assert_false(pg_pb_rich_text_filled('<p>&nbsp;</p>'));
	pg_assert_false(pg_pb_rich_text_filled("<p> </p>\n<br />"));
	pg_assert_true(pg_pb_rich_text_filled('<p>Size chart</p>'));
	pg_assert_true(pg_pb_rich_text_filled('<p><img src="chart.png" alt="" /></p>'));
	pg_assert_true(pg_pb_rich_text_filled('<table><tr><td></td></tr></table>'));
}

function test_product_builder_quantity_groups()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/product_builder.php');

	// The Submit Form / Add Comment choice is its own accordion item, not
	// inside the Add Comment switch's panel.
	$item = strpos($source, 'id="pg_pb_submit_quantity"');
	pg_assert_true($item !== false);
	pg_assert_true(strpos($source, 'name="submit_form_quantity_type"') > $item);
	pg_assert_true(strpos($source, "lang('Form/Comment Quantity Type')") === false);

	// Both choices carry a legend.
	pg_assert_same(2, substr_count($source, "<legend class=\"form-label pg-field-label\">' . lang('When a customer buys more than one')"));
}
