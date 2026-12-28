<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Content switch of the product screen
 * (includes/fn/product_content_screen.php): how a typed amount is read, what
 * a save writes and refuses, and what the line under the two fields says.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_content_screen.php');

function product_content_test_post($amount, $unit, $more = array())
{
	return $more + array('content_enabled' => '1', 'content_amount' => $amount, 'content_unit' => $unit, 'selection_type' => 'quantity');
}

function product_content_test_line($typed_price, $amount, $unit, $more = array(), $stored = null, $offer = null)
{
	return pg_content_line(product_content_test_post($amount, $unit, $more) + array('price' => $typed_price), $stored, $offer);
}

// A comma and a point are both a decimal mark where nothing says otherwise;
// what is not a figure is refused, never read without its letters or sign.
function test_product_content_typed_amount()
{
	$read = array('0,75' => '0.75', '0.75' => '0.75', ' 250 ' => '250', '0,125' => '0.125', '1,5' => '1.5', '1.234,5' => '1234.5',
		'1,234.5' => '1234.5', ',5' => '0.5', '2,2200' => '2.22', '99999999' => '99999999');

	foreach ($read as $typed => $amount) {
		pg_assert_same(array('content_amount' => $amount, 'content_unit' => 'g'), pg_content_columns(product_content_test_post((string) $typed, 'g')), 'typed ' . $typed);
	}

	foreach (array('0', '0,0', '-5', '-0,75', 'abc', '250 g', '1e3', '0,12345', '100000000', '1.2.3', '٢٥٠', '½') as $typed) {
		pg_assert_same(false, pg_content_columns(product_content_test_post((string) $typed, 'g')), 'typed ' . $typed);
		pg_assert_true(pg_content_refusal(product_content_test_post((string) $typed, 'g')) !== '', 'the refusal of ' . $typed);
	}
}

function test_product_content_goes_together()
{
	$none = array('content_amount' => null, 'content_unit' => '');

	pg_assert_same($none, pg_content_columns(product_content_test_post('', '')), 'empty is none');
	pg_assert_same($none, pg_content_columns(array('content_enabled' => '') + product_content_test_post('250', 'g')), 'switched off');
	pg_assert_same($none, pg_content_columns(array('content_enabled' => '') + product_content_test_post('abc', '')), 'switched off, whatever is left in the box');
	pg_assert_same('', pg_content_refusal(array('content_enabled' => '') + product_content_test_post('abc', '')));
	pg_assert_contains('Unit', pg_content_refusal(product_content_test_post('250', '')), 'an amount without a unit');
	pg_assert_contains('Content amount', pg_content_refusal(product_content_test_post('', 'g')), 'a unit without an amount');
	pg_assert_true(pg_content_refusal(product_content_test_post('250', 'lb')) !== '', 'a unit that is not in the list');
	pg_assert_same(false, pg_content_columns(product_content_test_post(array('250'), 'g')), 'a list');
}

// A form drawn before the row was there, another caller, a gift card and a
// donation leave the stored content alone.
function test_product_content_is_kept_where_the_row_is_not_offered()
{
	pg_assert_same(array(), pg_content_columns(array('name' => 'A', 'price' => '10')));
	pg_assert_same(array(), pg_content_columns(array('content_enabled' => '1')));
	pg_assert_same(array(), pg_content_columns(product_content_test_post('abc', 'g', array('gift_card' => '1'))));
	pg_assert_same(array(), pg_content_columns(product_content_test_post('', '', array('selection_type' => 'donation'))));
	pg_assert_same('', pg_content_refusal(product_content_test_post('abc', 'g', array('gift_card' => '1'))));
	pg_assert_same(array('content_amount' => '250', 'content_unit' => 'g'), pg_content_columns(product_content_test_post('250', 'g', array('bundle' => '1', 'recurring' => '1'))), 'a bundle and a subscription have one');
}

function test_product_content_box_reads_back()
{
	foreach (array('250.0000' => '250', '0.7500' => '0.75', '1250.5000' => '1250.5', '1.1250' => '1.125') as $stored => $shown) {
		$box = pg_content_box((string) $stored);
		pg_assert_same(str_replace('.', pg_number_separators()['decimal'], $shown), $box);
		pg_assert_same($shown, pg_content_columns(product_content_test_post($box, 'g'))['content_amount'], 'saved as it was');
	}

	pg_assert_same('', pg_content_box(null));
}

function test_product_content_line_says_the_unit_price()
{
	pg_assert_contains('359.60 / kg', product_content_test_line('89.90', '250', 'g')['text']);
	pg_assert_contains('172.67 / l', product_content_test_line('129.50', '0,75', 'l')['text']);
	pg_assert_same('', product_content_test_line('89.90', '250', 'g')['refused']);
	// A mark read as a grouping one is told, so 1,250 g is not taken for 1.25.
	pg_assert_contains('1,250 g', product_content_test_line('89.90', '1,250', 'g')['text']);
}

function test_product_content_line_says_why_there_is_none()
{
	$cases = array(
		'one of its base' => array('10', '1', 'kg'),
		'the base in grams' => array('10', '1000', 'g'),
		'no price' => array('0', '250', 'g'),
		'under one cent' => array('1', '1000', 'piece'),
		'too large' => array('9999999', '1', 'mg'),
		'nothing typed' => array('10', '', ''),
	);
	$texts = array();

	foreach ($cases as $name => $case) {
		$line = product_content_test_line($case[0], $case[1], $case[2]);
		pg_assert_true($line['text'] !== '', $name);
		pg_assert_same('', $line['refused'], $name . ' is saved all the same');
		pg_assert_false(strpos($line['text'], ' / ') !== false, $name . ' has no unit price');
		$texts[] = $line['text'];
	}

	pg_assert_same($texts[0], $texts[1]);
	pg_assert_same(5, count(array_unique($texts)), 'each says its own reason');
	pg_assert_same('content_amount', product_content_test_line('10', 'abc', 'g')['refused']);
	pg_assert_same('content_amount', product_content_test_line('10', 'abc', '')['refused'], 'the amount before the unit');
	pg_assert_same('content_amount', product_content_test_line('10', '', 'g')['refused']);
	pg_assert_same('content_unit', product_content_test_line('10', '5', '')['refused']);
	pg_assert_same(pg_content_refusal(product_content_test_post('abc', 'g')), product_content_test_line('10', 'abc', 'g')['text'], 'the sentence of the save');
}

// An offer decides the price the shop shows while the stored price stands;
// a price typed over it has no offer worked out yet, and the line says so.
function test_product_content_line_names_the_price_it_is_counted_from()
{
	$stored = array('price' => '8990', 'bundle' => '0', 'bundle_pricing' => 'fixed');

	$line = product_content_test_line('89.90', '250', 'g', array(), $stored, 7192)['text'];
	pg_assert_contains('287.68 / kg', $line);
	pg_assert_contains('71.92', $line);

	$line = product_content_test_line('100.00', '250', 'g', array(), $stored, 7192)['text'];
	pg_assert_contains('400.00 / kg', $line);
	pg_assert_contains('100.00', $line);
	pg_assert_same(false, strpos(product_content_test_line('100.00', '250', 'g', array(), $stored)['text'], '100.00'), 'no offer: nothing to tell apart');
}

// The price of a bundle priced as the sum of its products is worked out by
// the save, so the typed one is not what the shop shows.
function test_product_content_line_of_a_summed_bundle()
{
	$post = array('bundle' => '1', 'bundle_pricing' => 'sum');

	pg_assert_contains('400.00 / kg', product_content_test_line('1.00', '250', 'g', $post, array('price' => '10000', 'bundle' => '1', 'bundle_pricing' => 'sum'))['text']);
	pg_assert_false(strpos(product_content_test_line('1.00', '250', 'g', $post, array('price' => '10000', 'bundle' => '0', 'bundle_pricing' => 'fixed'))['text'], ' / ') !== false, 'not one yet');
}

// Both saves take the columns from the one function, after the refusals of
// pg_pb_validate_product_post(), and two people on one product never leave
// an amount of one with the unit of the other.
function test_product_content_in_the_saves()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/product_builder.php');

	foreach (array('pg_pb_save_new_product', 'pg_pb_update_product') as $function) {
		$start = strpos($source, "\nfunction " . $function . '(');
		$body = substr($source, $start, strpos($source, "\nfunction ", $start + 10) - $start);
		pg_assert_contains('pg_content_columns($_POST)', $body, $function);
	}

	$kinds = array('content_amount' => 'number', 'content_unit' => 'text');
	$opened = pg_form_opened_text(array('content_amount' => '250.0000', 'content_unit' => 'g'), $kinds);
	$post = array('opened_values' => $opened);

	pg_assert_same(array('content_amount', 'content_unit'), pg_pb_untouched_columns(array('content_amount' => '250', 'content_unit' => 'g'), $post, $kinds));
	pg_assert_same(array(), pg_pb_untouched_columns(array('content_amount' => '250', 'content_unit' => 'kg'), $post, $kinds), 'the unit changed: both are written');
	pg_assert_same(array(), pg_pb_untouched_columns(array('content_amount' => null, 'content_unit' => ''), $post, $kinds), 'switched off');
}
