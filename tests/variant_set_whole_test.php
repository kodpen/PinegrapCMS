<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a variant set made whole (includes/fn/variant_set_whole.php):
 * the words an attribute and an option are found by, the axes and pairs as
 * they are sent, and a set's words turned into ids against what a shop has.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_whole.php');

function variant_set_whole_test_shop()
{
	return array(
		3 => array('id' => 3, 'name' => 'Beden', 'label' => 'Beden:', 'title' => 'Beden', 'options' => array(31 => 'S', 32 => 'M')),
		5 => array('id' => 5, 'name' => 'IŞIK', 'label' => 'Işık', 'title' => 'Işık', 'options' => array(51 => 'Açık')),
		6 => array('id' => 6, 'name' => 'shirt-colour', 'label' => 'Colour', 'title' => 'Colour', 'options' => array(61 => 'Red')),
		7 => array('id' => 7, 'name' => 'shoe-colour', 'label' => 'Colour', 'title' => 'Colour', 'options' => array()),
	);
}

function variant_set_whole_test_row($name, $pairs)
{
	$attributes = array();

	foreach ($pairs as $attribute => $option) {
		$attributes[] = array('attribute' => $attribute, 'option' => $option);
	}

	return array('name' => $name, 'attributes' => $attributes);
}

function test_variant_set_whole_one_word_however_it_is_typed()
{
	$same = function ($a, $b) {
		return (bool) pg_variant_whole_match($a, array(1 => $b));
	};

	foreach (array('beden ', 'BEDEN', ' Beden', "Be\u{0064}en:") as $word) {
		pg_assert_true($same($word, 'Beden'), $word . ' is Beden');
	}

	pg_assert_true($same('IŞIK', 'Işık'), 'the Turkish capital of ı');
	pg_assert_true($same('KIRMIZI', 'Kırmızı'), 'and in an option');
	pg_assert_true($same('İNCE', 'ince'), 'İ is a small i');
	pg_assert_true($same('SIZE', 'size'), 'an English capital I is a small i too');
	pg_assert_true($same('GRÖSSE', 'Größe'), 'the German ß');
	pg_assert_true($same('light  blue', "Light\u{00A0}Blue"), 'spaces of any kind');
	pg_assert_false($same('Bede', 'Beden'), 'a part of a word is another word');
	pg_assert_false($same('Grün', 'Grun'), 'an umlaut is a letter of its own');
	pg_assert_same(array(2), pg_variant_whole_match('Red', array(1 => 'red', 2 => 'Red')), 'the same spelling wins');
}

function test_variant_set_whole_pairs_in_one_shape()
{
	pg_assert_same(array(array('attribute_id' => 3, 'option_id' => 31)), pg_variant_whole_pairs(array(array('attribute_id' => '3', 'option_id' => 31, 'x' => 1))), 'by id');
	pg_assert_same(array(array('attribute' => 'Size', 'option' => '42')), pg_variant_whole_pairs(array(array('attribute' => ' Size', 'option' => 42))), 'by word, a number too');
	pg_assert_same(array(array('attribute_id' => 3, 'option' => 'XL')), pg_variant_whole_pairs(array(array('attribute_id' => 3, 'option' => 'XL'))), 'a new option of a stored attribute');
	pg_assert_same(null, pg_variant_whole_pairs(array(array('attribute' => 'Size'))), 'no option');
	pg_assert_same(null, pg_variant_whole_pairs(array(array('attribute' => 'Size', 'option' => 'S'), array('attribute' => 'SIZE', 'option' => 'M'))), 'one attribute twice');
	pg_assert_same(null, pg_variant_whole_pairs(array(array('attribute_id' => PG_VARIANT_WHOLE_NEW, 'option_id' => 1))), 'a stand-in id is no id to send');
	pg_assert_same(null, pg_variant_whole_pairs(array(array('attribute_id' => 3, 'option_id' => 31.7))), 'a fraction is no id, never the whole number below it');
	pg_assert_same(null, pg_variant_whole_pairs(array(array('attribute_id' => true, 'option_id' => 31))), 'a boolean is no id');
	pg_assert_same(null, pg_variant_whole_pairs(array()), 'none');
	pg_assert_same(null, pg_variant_whole_pairs(array(array('attribute' => str_repeat('a', 101), 'option' => 'S'))), 'longer than a name may be');
}

function test_variant_set_whole_axes_in_one_shape()
{
	pg_assert_same(array(array('attribute' => 'Size', 'options' => array('S', 'M'))), pg_variant_whole_axes(array(array('name' => 'Size', 'options' => array('S ', array('label' => 'M'))))), 'a name and its options');
	pg_assert_same(null, pg_variant_whole_axes(array(array('name' => 'Size', 'options' => array('S', 's')))), 'an option twice');
	pg_assert_same(null, pg_variant_whole_axes(array(array('name' => 'Beden'), array('name' => 'BEDEN '))), 'an axis twice');
	pg_assert_same(null, pg_variant_whole_axes(array(array('options' => array('S')))), 'no name');
	pg_assert_same(null, pg_variant_whole_axes('Size'), 'no list');
}

// An existing attribute is found and never made twice; what is new is made
// once, however many rows name it.
function test_variant_set_whole_finds_what_the_shop_has_and_makes_the_rest_once()
{
	$plan = pg_variant_whole_resolve(array('variants' => array(
		variant_set_whole_test_row('T-S', array('BEDEN ' => 's', 'Renk' => 'Kırmızı')),
		variant_set_whole_test_row('T-XL', array('beden' => 'XL', 'renk' => 'KIRMIZI')),
	)), variant_set_whole_test_shop());

	pg_assert_same('', $plan['error'], 'nothing in the way');
	pg_assert_same(2, count($plan['axes']), 'two axes');
	pg_assert_false($plan['axes'][3]['new'], 'Beden is the shop\'s');
	pg_assert_same(1, count($plan['axes'][3]['made']), 'one option added to it');

	$new = array_keys($plan['axes'])[1];

	pg_assert_true($new >= PG_VARIANT_WHOLE_NEW, 'Renk has a stand-in id');
	pg_assert_same(1, count($plan['axes'][$new]['options']), 'its option once');
	pg_assert_same(array('attribute_id' => 3, 'option_id' => 31), $plan['variants'][0]['attributes'][0], 'S is the shop\'s S');
	pg_assert_same($plan['variants'][0]['attributes'][1], $plan['variants'][1]['attributes'][1], 'both rows hold the same new option');
	pg_assert_same(array(lang(array('string' => 'New options of {var:1}: {var:2}', 'vars' => array('Beden', 'XL'))), lang(array('string' => 'Attribute {var:1}: {var:2}', 'vars' => array('Renk', 'Kırmızı')))),
		pg_variant_whole_new_lines($plan + array('parent_name' => '')), 'what the card says is new');
}

function test_variant_set_whole_axes_give_the_order_and_hold_the_rows()
{
	$axes = pg_variant_whole_axes(array(array('name' => 'Color', 'options' => array('Navy', 'White')), array('name' => 'Size', 'options' => array('S', 'M', 'L'))));
	$rows = array(
		variant_set_whole_test_row('T-W-S', array('Size' => 'S', 'Color' => 'White')),
		variant_set_whole_test_row('T-N-M', array('Color' => 'Navy', 'Size' => 'M')),
	);
	$plan = pg_variant_whole_resolve(array('axes' => $axes, 'variants' => $rows), array());

	pg_assert_same(array('Color', 'Size'), array_column($plan['axes'], 'title'), 'the axes\' order');
	pg_assert_same(array('S', 'M', 'L'), array_values(end($plan['axes'])['options']), 'the options\' order, one no row has yet too');
	pg_assert_same(array_keys($plan['axes']), array_column($plan['variants'][0]['attributes'], 'attribute_id'), 'a row\'s options in it');

	$rows[] = variant_set_whole_test_row('T-N-XL', array('Color' => 'Navy', 'Size' => 'XL'));
	pg_assert_contains('T-N-XL', pg_variant_whole_resolve(array('axes' => $axes, 'variants' => $rows), array())['error'], 'an option the axis has not');

	$rows[2] = variant_set_whole_test_row('T-N-L', array('Color' => 'Navy', 'Size' => 'L', 'Cut' => 'Slim'));
	pg_assert_contains('T-N-L', pg_variant_whole_resolve(array('axes' => $axes, 'variants' => $rows), array())['error'], 'an attribute no axis is');

	$rows = array(variant_set_whole_test_row('A', array('Color' => 'Navy')), variant_set_whole_test_row('B', array('Color' => 'White')));
	pg_assert_contains('Size', pg_variant_whole_resolve(array('axes' => $axes, 'variants' => $rows), array())['error'], 'an axis every row leaves out');
}

function test_variant_set_whole_refusals_name_the_variant()
{
	$shop = variant_set_whole_test_shop();
	$error = function ($rows, $rules = array()) use ($shop) {
		return pg_variant_whole_resolve(array('variants' => $rows, 'price_rules' => $rules), $shop)['error'];
	};

	pg_assert_contains('T-2', $error(array(variant_set_whole_test_row('T-1', array('Beden' => 'S', 'Kol' => 'Uzun')), variant_set_whole_test_row('T-2', array('Beden' => 'M')))), 'an attribute left out');

	$clash = $error(array(variant_set_whole_test_row('T-1', array('Beden' => 'S')), variant_set_whole_test_row('T-2', array('BEDEN' => 's '))));
	pg_assert_contains('T-1', $clash, 'one combination twice');
	pg_assert_contains('T-2', $clash, 'names both');

	$id = array('name' => 'T-9', 'attributes' => array(array('attribute_id' => 3, 'option_id' => 61)));
	pg_assert_contains('61', $error(array($id, variant_set_whole_test_row('T-1', array('Beden' => 'S')))), 'an option of another attribute');

	$twice = array('name' => 'T-9', 'attributes' => array(array('attribute_id' => 3, 'option_id' => 31), array('attribute' => 'beden', 'option' => 'M')));
	pg_assert_contains('T-9', $error(array($twice, variant_set_whole_test_row('T-1', array('Beden' => 'S')))), 'one attribute by id and by word');

	pg_assert_contains('6, 7', $error(array(variant_set_whole_test_row('T-1', array('Colour' => 'Red')), variant_set_whole_test_row('T-2', array('Colour' => 'Blue')))), 'two attributes of one label');
	pg_assert_same('', $error(array(variant_set_whole_test_row('T-1', array('shirt-colour' => 'Red')), variant_set_whole_test_row('T-2', array('shirt-colour' => 'Blue')))), 'told apart by the name');
}

function test_variant_set_whole_price_rules_take_words()
{
	$rules = pg_variant_whole_rules(array(
		array('attribute' => 'Size', 'mode' => 'adjust', 'options' => array(array('option' => 'S', 'amount' => 0), array('option' => 'XL', 'amount' => 200))),
	));

	pg_assert_same('Size', $rules[0]['attribute'], 'kept by the word');
	pg_assert_same('XL', $rules[0]['options'][1]['option'], 'the option too');
	pg_assert_false(isset($rules[0]['attribute_id']), 'no stand-in is stored');

	$rows = array(variant_set_whole_test_row('T-S', array('Size' => 'S')), variant_set_whole_test_row('T-XL', array('Size' => 'XL')));
	$plan = pg_variant_whole_resolve(array('variants' => $rows, 'price_rules' => $rules), array());

	pg_assert_same('', $plan['error'], 'rules of a new attribute');
	pg_assert_same($plan['variants'][1]['attributes'][0]['option_id'], $plan['price_rules'][0]['options'][1]['option_id'], 'on the option the row has');

	$plan = pg_variant_whole_resolve(array('variants' => array(variant_set_whole_test_row('T-S', array('Size' => 'S')), variant_set_whole_test_row('T-M', array('Size' => 'M'))), 'price_rules' => $rules), array());
	pg_assert_contains('XL', $plan['error'], 'a rule on an option no variant has');
	pg_assert_same('price_rules', $plan['field'], 'is the rules\' fault');

	pg_assert_same(null, pg_variant_whole_rules(array(
		array('attribute' => 'Size', 'mode' => 'adjust', 'options' => array(array('option' => 'S', 'amount' => 1))),
		array('attribute' => 'SIZE', 'mode' => 'multiply', 'options' => array(array('option' => 'M', 'factor' => 2))),
	)), 'an attribute with two rules');
	pg_assert_same(null, pg_variant_whole_rules(array(array('attribute' => 'Size', 'mode' => 'multiply', 'options' => array(array('option' => 'S', 'factor' => 2), array('option' => 'M', 'factor' => 0))))), 'a value the mode cannot use is not left out in silence');
}

// A variant nobody named is named as the product screen names it, never
// left to show its bare SKU in a cart.
function test_variant_set_whole_names_a_variant_left_without_one()
{
	$plan = pg_variant_whole_resolve(array('variants' => array(
		variant_set_whole_test_row('T-S', array('Color' => 'Navy', 'Beden' => 'S')),
		variant_set_whole_test_row('T-XL', array('Color' => 'White', 'Beden' => 'XL')),
	)), variant_set_whole_test_shop());
	$data = array('name' => 'OX', 'short_description' => 'Oxford Shirt', 'variants' => array(array('short_description' => ' '), array('short_description' => 'My own')));

	$titled = pg_variant_whole_titles($data, $plan);

	pg_assert_same('Oxford Shirt Navy / S', $titled['variants'][0]['short_description'], 'the set and its options');
	pg_assert_same('My own', $titled['variants'][1]['short_description'], 'a given name stays');

	$data['short_description'] = '';
	pg_assert_same('OX Navy / S', pg_variant_whole_titles($data, $plan)['variants'][0]['short_description'], 'the name when there is no other');
}

// MySQL forgets an insert's id at the next statement, and an option's fields
// may be read and written right after its row.
function test_variant_set_whole_a_new_option_keeps_the_id_it_was_given()
{
	$text = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/variant_set_whole_run.php') . ' 2>&1');
	$at = strpos($text, '@@RESULT@@');
	pg_assert_same(0, $at, 'the helper ran without a warning: ' . substr($text, 0, 800));
	$out = json_decode(substr($text, $at + 10), true);

	pg_assert_true(is_array($out['plan']), 'the options were made');
	pg_assert_same(array(41, 42), array_map(function ($variant) { return $variant['options'][0]['option_id']; }, $out['plan']['variants']));
	pg_assert_same(array(41, 42), $out['written'], 'the fields go on the same rows');
}

function test_variant_set_whole_is_written_in_one_transaction()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_whole.php');
	$writer = substr($source, strpos($source, 'function pg_variant_whole_write('));
	$at = array_map(function ($piece) use ($writer) {
		return strpos($writer, $piece);
	}, array('GET_LOCK(', 'pg_variant_whole_plan(', 'START TRANSACTION', 'pg_variant_whole_make(', 'pg_catalog_variant_set_create(', '"ROLLBACK"', 'RELEASE_LOCK('));

	$sorted = $at;
	sort($sorted);

	pg_assert_false(in_array(false, $at, true), 'every step is there');
	pg_assert_same($sorted, $at, 'read again under the lock, made and undone as one');
}
