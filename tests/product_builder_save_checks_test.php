<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Checks the product screen makes before a save: count boxes read
 * strictly, the quantity range (pg_pb_whole_number_from_input(),
 * pg_pb_number_fields_problem()) and a variant set member's combination
 * (pg_pb_variant_set_clash()), and when an edit post unticked every option
 * (pg_pb_attributes_cleared()).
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
require_once(PG_FUNCTIONS_DIR . '/product_builder.php');


function test_product_builder_whole_number_reads_digits_and_groups()
{
	pg_assert_same('', pg_pb_whole_number_from_input('', '.'), 'empty stays empty');
	pg_assert_same('', pg_pb_whole_number_from_input('  ', '.'), 'blank stays empty');
	pg_assert_same(0, pg_pb_whole_number_from_input('0', '.'), 'zero');
	pg_assert_same(12, pg_pb_whole_number_from_input(' 12 ', '.'), 'digits');
	pg_assert_same(7, pg_pb_whole_number_from_input('007', '.'), 'leading zeros');
	pg_assert_same(1200, pg_pb_whole_number_from_input('1.200', '.'), 'Turkish grouping');
	pg_assert_same(1200000, pg_pb_whole_number_from_input('1.200.000', '.'), 'two groups');
	pg_assert_same(1200, pg_pb_whole_number_from_input('1 200', '.'), 'space grouping');
	pg_assert_same(1200, pg_pb_whole_number_from_input('1,200', ','), 'English grouping');
	pg_assert_same(5, pg_pb_whole_number_from_input(5, ','), 'an int');
}

function test_product_builder_whole_number_refuses_signs_fractions_letters()
{
	foreach (array('-2', '-0', '+3', '12,5', '3,5', '12.5', 'abc', '1e3', '1.20', '1,200', '12a') as $value) {
		pg_assert_same(false, pg_pb_whole_number_from_input($value, '.'), 'refused with a dot separator: ' . $value);
	}

	pg_assert_same(false, pg_pb_whole_number_from_input('1.200', ','), 'a dot is no group with a comma separator');
	pg_assert_same(false, pg_pb_whole_number_from_input(array('1'), '.'), 'an array');
}

function test_product_builder_number_fields_name_the_bad_field()
{
	pg_assert_same('', pg_pb_number_fields_problem(array(), '.'), 'nothing posted');
	pg_assert_same('', pg_pb_number_fields_problem(array('number_of_payments' => '', 'reward_points' => '1.200', 'form_label_column_width' => '', 'price' => '12,50', 'weight' => '0'), '.'), 'valid values');

	pg_assert_contains(lang('Number of Payments'), pg_pb_number_fields_problem(array('number_of_payments' => '-2'), '.'), 'negative payments');
	pg_assert_contains(lang('Reward Points'), pg_pb_number_fields_problem(array('reward_points' => '12,5'), '.'), 'fractional points');
	pg_assert_contains(lang('Start (days)'), pg_pb_number_fields_problem(array('start' => 'abc'), '.'), 'letters in start');
	pg_assert_contains(lang('Access duration'), pg_pb_number_fields_problem(array('private_days' => '3,5'), '.'), 'fractional days');
}

function test_product_builder_label_width_and_signs()
{
	pg_assert_same('', pg_pb_number_fields_problem(array('form_label_column_width' => '35'), '.'), 'a width');
	pg_assert_same('', pg_pb_number_fields_problem(array('form_label_column_width' => '100'), '.'), 'the top width');
	pg_assert_same('', pg_pb_number_fields_problem(array('form_label_column_width' => '0'), '.'), 'a stored 0 reads as none');

	foreach (array('abc', '101', '-5', '35%') as $value) {
		pg_assert_contains(lang('Label Column Width'), pg_pb_number_fields_problem(array('form_label_column_width' => $value), '.'), 'width refused: ' . $value);
	}

	pg_assert_contains(lang('Unit Price'), pg_pb_number_fields_problem(array('price' => '-5'), '.'), 'negative price');
	pg_assert_contains(lang('Weight'), pg_pb_number_fields_problem(array('weight' => ' -3'), '.'), 'negative weight');
	pg_assert_same('', pg_pb_number_fields_problem(array('price' => '-0,00'), '.'), 'minus zero is zero');
}

function test_product_builder_quantity_range()
{
	pg_assert_same('', pg_pb_number_fields_problem(array('default_quantity' => '1', 'minimum_quantity' => '', 'maximum_quantity' => ''), '.'), 'no limits');
	pg_assert_same('', pg_pb_number_fields_problem(array('default_quantity' => '2', 'minimum_quantity' => '2', 'maximum_quantity' => '5'), '.'), 'inside the range');
	pg_assert_same('', pg_pb_number_fields_problem(array('default_quantity' => '10', 'minimum_quantity' => '10', 'maximum_quantity' => '0'), '.'), 'a zero maximum is no limit');

	$problem = pg_pb_number_fields_problem(array('default_quantity' => '1', 'minimum_quantity' => '10', 'maximum_quantity' => '2'), '.');
	pg_assert_contains(lang('Min. Quantity'), $problem, 'minimum above maximum');
	pg_assert_contains(lang('Max. Quantity'), $problem, 'names the maximum');

	pg_assert_contains(lang('Default Quantity'), pg_pb_number_fields_problem(array('default_quantity' => '1', 'minimum_quantity' => '3'), '.'), 'default below minimum');
	pg_assert_contains(lang('Default Quantity'), pg_pb_number_fields_problem(array('default_quantity' => '9', 'maximum_quantity' => '5'), '.'), 'default above maximum');
}

function test_product_builder_variant_set_clash()
{
	$set = array(1, 2);
	$siblings = array(202 => array(1 => 38, 2 => 10), 204 => array(1 => 39, 2 => 10), 205 => array(2 => 11, 1 => 39));
	$pair = function ($size, $colour) {
		return array(array('attribute_id' => 1, 'option_id' => $size), array('attribute_id' => 2, 'option_id' => $colour));
	};

	pg_assert_same(array(), pg_pb_variant_set_clash($pair(38, 11), $set, $siblings), 'a combination of its own');
	pg_assert_same(array('clash' => 202), pg_pb_variant_set_clash($pair(38, 10), $set, $siblings), 'another member holds it');
	pg_assert_same(array('clash' => 205), pg_pb_variant_set_clash($pair(39, 11), $set, $siblings), 'order of the pairs does not matter');
	pg_assert_same(array('missing' => 1), pg_pb_variant_set_clash(array(array('attribute_id' => 3, 'option_id' => 5)), $set, $siblings), 'only an attribute outside the set');
	pg_assert_same(array(), pg_pb_variant_set_clash(array(array('attribute_id' => 3, 'option_id' => 5)), array(), array()), 'a set naming no attributes');
	pg_assert_same(array('missing' => 2), pg_pb_variant_set_clash(array(array('attribute_id' => 1, 'option_id' => 38)), $set, $siblings), 'a part of a combination leaves the picker no way to it');
	pg_assert_same(array('missing' => 1), pg_pb_variant_set_clash(array(array('attribute_id' => 2, 'option_id' => 11)), $set, array()), 'the first attribute left out');
	pg_assert_same(array(), pg_pb_variant_set_clash(array(array('attribute_id' => 1, 'option_id' => 38)), array(), $siblings), 'a set naming no attributes asks for none');
	pg_assert_same(array(), pg_pb_variant_set_clash(array(), $set, $siblings), 'nothing chosen');
}

function test_product_builder_weight_and_dimensions_read_as_numbers()
{
	pg_assert_same('', pg_pb_number_fields_problem(array('weight' => '0,125', 'length' => '12.5', 'width' => ' 1.234,5 ', 'height' => ''), '.'), 'decimals, grouping and an empty box');
	pg_assert_same('', pg_pb_number_fields_problem(array('weight' => '99999999.9999'), '.'), 'the column top');
	pg_assert_same('', pg_pb_number_fields_problem(array('weight' => '-0'), '.'), 'minus zero');

	foreach (array('abc', '1e5', '12 kg', '5x', '.', ',') as $value) {
		pg_assert_contains(lang('Length'), pg_pb_number_fields_problem(array('length' => $value), '.'), 'letters refused: ' . $value);
	}

	pg_assert_contains(lang('Weight'), pg_pb_number_fields_problem(array('weight' => '123456789012'), '.'), 'above the column');
	pg_assert_contains(lang('Weight'), pg_pb_number_fields_problem(array('weight' => array('1')), '.'), 'an array');
	// Kilograms are stored as pounds: 50,000,000 kg is above the column once converted.
	pg_assert_same('', pg_pb_number_fields_problem(array('weight' => '50000000'), '.'), 'fits in pounds');
	pg_assert_contains(lang('Weight'), pg_pb_number_fields_problem(array('weight' => '50000000'), '.', true), 'too large once converted');
	pg_assert_same('', pg_pb_number_fields_problem(array('height' => '99999999'), '.', true), 'centimetres shrink to inches');
}

function test_product_builder_attributes_cleared_needs_the_mark()
{
	pg_assert_same(true, pg_pb_attributes_cleared(array('pg_pb_attributes_posted' => '1', 'variants_json' => '[]')), 'every option unticked');
	pg_assert_same(true, pg_pb_attributes_cleared(array('pg_pb_attributes_posted' => '1', 'variants_json' => ' [] ')), 'spaces around the list');
	pg_assert_same(false, pg_pb_attributes_cleared(array('variants_json' => '[]')), 'no mark: no script read the ticks');
	pg_assert_same(false, pg_pb_attributes_cleared(array('pg_pb_attributes_posted' => '1', 'variants_json' => '')), 'an empty field is not an empty list');
	pg_assert_same(false, pg_pb_attributes_cleared(array('pg_pb_attributes_posted' => '1', 'variants_json' => '[{"name":"A"}]')), 'an option ticked');
	pg_assert_same(false, pg_pb_attributes_cleared(array('pg_pb_attributes_posted' => '1', 'variants_json' => array('[]'))), 'an array');
	pg_assert_same(false, pg_pb_attributes_cleared(array('pg_pb_attributes_posted' => '1')), 'nothing posted');
}

function test_product_builder_shipping_counts_and_stock_read_as_whole_numbers()
{
	pg_assert_same('', pg_pb_number_fields_problem(array('primary_weight_points' => '3', 'secondary_weight_points' => '', 'preparation_time' => '1.200', 'inventory_quantity' => '0'), '.'), 'whole counts and an empty box');

	pg_assert_contains(lang('Primary Weight Points'), pg_pb_number_fields_problem(array('primary_weight_points' => '-4'), '.'), 'negative points');
	pg_assert_contains(lang('Secondary Weight Points'), pg_pb_number_fields_problem(array('secondary_weight_points' => 'abc'), '.'), 'letters in points');
	pg_assert_contains(lang('Preparation Time'), pg_pb_number_fields_problem(array('preparation_time' => '2,5'), '.'), 'fractional days');
	pg_assert_contains(lang('Inventory Quantity'), pg_pb_number_fields_problem(array('inventory_quantity' => '-5'), '.'), 'negative stock');
	pg_assert_contains(lang('Inventory Quantity'), pg_pb_number_fields_problem(array('inventory_quantity' => array('1')), '.'), 'an array');
}

function test_product_builder_counts_fit_their_columns()
{
	pg_assert_same('', pg_pb_number_fields_problem(array('maximum_quantity' => '4294967295'), '.'), 'the column top');
	pg_assert_contains(lang('Max. Quantity'), pg_pb_number_fields_problem(array('maximum_quantity' => '4294967296'), '.'), 'above the column');
	pg_assert_same('', pg_pb_number_fields_problem(array('maximum_quantity_days' => '65535'), '.'), 'the top of the days');
	pg_assert_contains(lang('Days counted'), pg_pb_number_fields_problem(array('maximum_quantity_days' => '65536'), '.'), 'above the days');
	pg_assert_contains(lang('Days counted'), pg_pb_number_fields_problem(array('maximum_quantity_days' => '1.5'), '.'), 'half a day');
	pg_assert_contains(lang('Reward Points'), pg_pb_number_fields_problem(array('reward_points' => '99999999999999999999'), '.'), 'far above the column');
}

function test_product_builder_posted_stock_quantity_reads_groups()
{
	$saved = $_POST;

	$_POST = array();
	pg_assert_same('', pg_pb_posted_stock_quantity(), 'absent');

	$_POST = array('inventory_quantity' => ' 12 ');
	pg_assert_same('12', pg_pb_posted_stock_quantity(), 'spaces trimmed');

	$_POST = array('inventory_quantity' => '1 200');
	pg_assert_same('1200', pg_pb_posted_stock_quantity(), 'grouped by a space');

	$_POST = $saved;
}

// A weight or a size typed with the separator first (",5", ".75") is the
// fraction: max() of strrpos() kept the "not found" false over position 0,
// so ",5" kg was stored as 0 and the product shipped weightless.
function test_product_builder_decimal_reads_leading_separator()
{
	pg_assert_same(0.5, pg_pb_decimal_from_input(',5'), 'Turkish half');
	pg_assert_same(0.75, pg_pb_decimal_from_input('.75'), 'English three quarters');
	pg_assert_same(12.5, pg_pb_decimal_from_input('12,5'));
	pg_assert_same(1234.56, pg_pb_decimal_from_input('1.234,56'));
	pg_assert_same(7.0, pg_pb_decimal_from_input('7'));
	pg_assert_same(0.0, pg_pb_decimal_from_input(''));
}

// 150 was saved as 100 and "abc" as no rate, each without a word.
function test_product_builder_refuses_a_tax_rate_it_cannot_store()
{
	foreach (array('', ' ', '0', '7,5', '7.5', '100') as $value) {
		pg_assert_same('', pg_pb_number_fields_problem(array('tax_rate' => $value), '.', true), 'taken: ' . $value);
	}

	foreach (array('150', '-1', 'abc', array('7')) as $value) {
		pg_assert_same(lang('Enter a tax rate between 0 and 100.'), pg_pb_number_fields_problem(array('tax_rate' => $value), '.', true), 'refused: ' . json_encode($value));
	}
}

// A discount that could not be read sold the bundle at the full sum.
function test_product_builder_refuses_a_bundle_discount_it_cannot_read()
{
	foreach (array('', ' ', '0', '12,5', '12.5', '10 %', '%10', '100') as $value) {
		pg_assert_same('', pg_pb_bundle_discount_problem($value), 'taken: ' . $value);
	}

	foreach (array('150', '100,5', '-5', 'abc', '12,5,5', '%', '10 %%', array('10')) as $value) {
		pg_assert_contains(lang('Discount on the Sum (%)'), pg_pb_bundle_discount_problem($value), 'refused: ' . json_encode($value));
	}

	// Asked before anything is written, and only where the box is shown.
	$body = (string) pg_test_function_source('pg_pb_bundle_post_problem');
	pg_assert_contains('pg_pb_bundle_discount_problem(', $body, 'the post check asks');
	pg_assert_contains("=== 'sum'", $body, 'only of a bundle priced as the sum');
}

// The price reader drops a sign and letters: "-5" was 5 and "1e5" was 15.
function test_product_builder_refuses_a_variant_price_it_cannot_read()
{
	$rows = function ($price) {
		return array(array('name' => 'SHIRT-S', 'price' => '10'), array('name' => 'SHIRT-M', 'price' => $price));
	};

	foreach (array('', '0', '12,50', '12.50', '1.234,56', '1,234.56', '₺12', '12 TL', '1 234,56') as $price) {
		pg_assert_same('', pg_pb_variant_prices_problem($rows($price)), 'taken: ' . $price);
	}

	foreach (array('-5', 'abc', '1e5', '5-10', '99999999999') as $price) {
		$problem = pg_pb_variant_prices_problem($rows($price));
		pg_assert_contains('SHIRT-M', $problem, 'names the row: ' . $price);
		pg_assert_contains(lang('Unit Price'), $problem, 'names the box: ' . $price);
	}

	pg_assert_same('', pg_pb_variant_prices_problem(array()), 'no rows');

	$body = (string) pg_test_function_source('pg_pb_validate_product_post');
	pg_assert_contains('pg_pb_variant_prices_problem($variant_rows, ', $body, 'asked before anything is written');
}

// "Go back" from a refusal comes back without the variant rows, so the page
// stops the save itself, by the same two rules as the server.
function test_product_builder_page_stops_what_the_save_refuses()
{
	$source = str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/product_builder.js'));
	pg_assert_contains('!discountReadable($discount.val())', $source, 'the submit asks of the discount');
	pg_assert_contains('return stopSubmit(event, $badPrice, priceProblemText(priceProblem, $badPrice.val()));', $source, 'the submit asks of the rows');

	$script = "var window = {};\n" . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_typed_amount.js') . "\nvar cfg = {moneySeparators: " . json_encode(pg_number_separators()) . "};\n";

	foreach (array('priceToNumber', 'tooFine', 'rowPriceProblem', 'discountReadable') as $name) {
		pg_assert_same(1, preg_match('/^    function ' . $name . '\(.*?^    \}$/ms', $source, $match), $name . '() is found');
		$script .= ($match[0] ?? '') . "\n";
	}

	$out = array();
	$code = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $out, $code);
	}

	if ($code !== 0) {
		return;
	}

	$prices = array('', '0', '-0,00', '12,50', '12.50', '1.234,56', '₺12', '12 TL', '1 234,56', '21474836,47', '21474836,48', '-5', 'abc', '1e5', '5-10', '99999999999', '0.085', '0,085', '1.085', '1,085', '1.0850', '1.080', '1234.567', '1.2.3', '1,2,3', '1,234,567', '1,23,456', '1,234.5.6', '19.99', '1005.10');
	$discounts = array('', ' ', '0', '12,5', '12.5', '10 %', '%10', '100', '150', '100,5', '-5', 'abc', '12,5,5', '%', '10 %%');
	$file = tempnam(sys_get_temp_dir(), 'pgpb');
	file_put_contents($file, $script . 'console.log(JSON.stringify([' . json_encode($prices) . '.map(rowPriceProblem), ' . json_encode($discounts) . '.map(discountReadable)]));');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));
	$answer = json_decode(implode("\n", $out), true);

	foreach ($prices as $index => $price) {
		$server = pg_pb_variant_prices_problem(array(array('name' => 'A', 'price' => $price)));
		pg_assert_same($server === '', $answer[0][$index] === '', 'page and save agree on the price ' . $price);
	}

	foreach ($discounts as $index => $discount) {
		pg_assert_same(pg_pb_bundle_discount_problem($discount) === '', $answer[1][$index], 'page and save agree on the discount ' . $discount);
	}
}
