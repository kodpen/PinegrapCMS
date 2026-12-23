<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Edit Product guard of the money columns and the Enabled
 * switch (product_builder.php): the screen posts what each opened with as
 * <column>_was, and a save leaves out of the row what was not changed there,
 * so a price raised while the screen was open is not put back. Also the
 * posted options that no longer exist.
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

function pg_price_was_row($change = array())
{
	return array_merge(array(
		'name' => 'shirt',
		'price' => 10000,
		'extra_shipping_cost' => 500,
		'compare_at_price' => 12000,
		'enabled' => '1',
	), $change);
}

function pg_price_was_post($change = array())
{
	return array_merge(array(
		'price_was' => '100.00',
		'extra_shipping_cost_was' => '5.00',
		'compare_at_price_was' => '120.00',
		'enabled_was' => '1',
	), $change);
}

function pg_price_was_body($name)
{
	$function = new ReflectionFunction($name);

	return implode('', array_slice(
		file($function->getFileName()),
		$function->getStartLine() - 1,
		$function->getEndLine() - $function->getStartLine() + 1));
}

function test_price_was_unchanged_values_are_left_out()
{
	pg_assert_same(array('name' => 'shirt'), pg_pb_drop_unchanged_columns(pg_price_was_row(), pg_price_was_post()), 'only the rest of the row is written');

	pg_assert_same(
		array('name' => 'shirt'),
		pg_pb_drop_unchanged_columns(
			pg_price_was_row(array('compare_at_price' => null, 'enabled' => '')),
			pg_price_was_post(array('compare_at_price_was' => '', 'enabled_was' => '0'))),
		'no compare-at price and an off switch are unchanged too');
}

function test_price_was_reads_both_separators()
{
	$row = pg_pb_drop_unchanged_columns(pg_price_was_row(array('price' => 123450)), pg_price_was_post(array('price_was' => '1.234,50')));
	pg_assert_false(array_key_exists('price', $row), 'the same amount written the Turkish way is no change');
}

function test_price_was_changed_values_are_written()
{
	$changed = pg_price_was_row(array('price' => 15000, 'extra_shipping_cost' => 0, 'compare_at_price' => null, 'enabled' => ''));
	pg_assert_same($changed, pg_pb_drop_unchanged_columns($changed, pg_price_was_post()), 'a changed amount, one taken off and a switch turned off are written');

	$row = pg_pb_drop_unchanged_columns(pg_price_was_row(array('enabled' => '1')), pg_price_was_post(array('enabled_was' => '0')));
	pg_assert_same('1', $row['enabled'], 'a switch turned on is written');
}

function test_price_was_post_without_the_fields_writes_as_before()
{
	pg_assert_same(pg_price_was_row(), pg_pb_drop_unchanged_columns(pg_price_was_row(), array()), 'no was value');
	pg_assert_same(pg_price_was_row(), pg_pb_drop_unchanged_columns(pg_price_was_row(), array('price_was' => array('100.00'))), 'a list is no was value');

	$row = pg_pb_drop_unchanged_columns(array('name' => 'shirt'), pg_price_was_post());
	pg_assert_same(array('name' => 'shirt'), $row, 'a column the row lacks is not added');
}

function test_price_was_save_uses_the_guard()
{
	$body = pg_price_was_body('pg_pb_update_product');

	$guard = strpos($body, 'pg_pb_drop_unchanged_columns($product, $_POST)');
	pg_assert_true($guard !== false, 'the save drops what was not changed');
	pg_assert_true($guard > strpos($body, "\$product['compare_at_price']"), 'after the last money column is read');
	pg_assert_true($guard < strpos($body, "pg_pb_update_row('products', \$row"), 'before the row is written');
	pg_assert_false(strpos($body, "!empty(\$_POST['enabled'])") !== false, 'the tag cloud follows the stored switch, not the posted one');
}

function test_product_screen_tax_rate_help_has_the_panel_decimal_mark()
{
	$body = pg_price_was_body('pg_pb_render_product_screen');

	pg_assert_contains("return str_replace('.', pg_number_separators()['decimal'], format_tax_rate(\$rate));", $body, 'a rate is written in the panel language');
	pg_assert_contains("'vars'   => \$output_tax_rate_placeholder", $body, 'the sentence follows the panel language');
	pg_assert_contains('placeholder="\' . h($output_tax_rate_placeholder) . \'"', $body, 'the text box shows the same figure');
}

function test_price_was_removed_option_is_not_written_again()
{
	$attributes = array(
		3 => array('id' => 3, 'options' => array(array('id' => '12'), array('id' => '13'))),
		4 => array('id' => 4),
	);
	$variants = array(array('name' => 'shirt', 'attributes' => array(
		array('attribute_id' => 3, 'option_id' => 13),
		array('attribute_id' => 3, 'option_id' => 99),
		array('attribute_id' => 4, 'option_id' => 13),
		array('attribute_id' => 7, 'option_id' => 12),
	)));

	$kept = pg_pb_variants_existing_options($variants, $attributes);

	pg_assert_same(array(array('attribute_id' => 3, 'option_id' => 13)), $kept[0]['attributes'], 'only an option of its own attribute stays');
	pg_assert_same('shirt', $kept[0]['name'], 'the row itself stays');
	pg_assert_same(array(), pg_pb_variants_existing_options(array(), $attributes), 'no rows');

	foreach (array('pg_pb_update_product', 'pg_pb_validate_product_post') as $function) {
		pg_assert_contains('pg_pb_variants_existing_options(', pg_price_was_body($function), $function . ' reads the existing options');
	}
}
