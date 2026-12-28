<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the later changes of a variant set (includes/fn/variant_set_change.php):
 * a variant added by its words or ids, an option added to an attribute, a
 * variant taken out, the price a new variant gets from the rules the set
 * keeps, and what it shares with the variants already there.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_change.php');

// A shop with two attributes called Colour; the set varies on 6 and 3, in
// that order, and holds three of its variants.
function variant_set_change_test_set($more = array())
{
	return $more + array(
		'attributes' => array(6, 3),
		'shop'       => array(
			3 => array('id' => 3, 'name' => 'Size', 'label' => 'Size:', 'title' => 'Size', 'options' => array(31 => 'S', 32 => 'M', 33 => 'L')),
			6 => array('id' => 6, 'name' => 'shirt-colour', 'label' => 'Colour', 'title' => 'Colour', 'options' => array(61 => 'Red', 62 => 'Blue')),
			7 => array('id' => 7, 'name' => 'shoe-colour', 'label' => 'Colour', 'title' => 'Colour', 'options' => array(71 => 'Red')),
			8 => array('id' => 8, 'name' => 'Fabric', 'label' => 'Fabric', 'title' => 'Fabric', 'options' => array(81 => 'Wool')),
		),
		'options'    => array(101 => array(6 => 61, 3 => 31), 102 => array(6 => 61, 3 => 32), 103 => array(6 => 62, 3 => 31)),
		'names'      => array(101 => 'T-RED-S', 102 => 'T-RED-M', 103 => 'T-BLUE-S'),
		'prices'     => array(101 => 1990, 102 => 1990, 103 => 1990),
		'base'       => 1990,
		'rules'      => null,
	);
}

function variant_set_change_test_row($name, $pairs, $price = 1990)
{
	$attributes = array();

	foreach ($pairs as $attribute => $option) {
		$attributes[] = array('attribute' => $attribute, 'option' => $option);
	}

	return array('name' => $name, 'attributes' => $attributes, 'price' => (int) $price, 'price_manual' => ($price !== null));
}

function test_variant_set_change_adds_a_variant_by_its_words()
{
	$plan = pg_variant_change_resolve(array('variants' => array(variant_set_change_test_row('T-BLUE-M', array('size' => 'm', 'COLOUR' => 'blue')))), variant_set_change_test_set());

	pg_assert_same('', $plan['error'], 'the set\'s own Colour is meant, not the shoes\'');
	pg_assert_same(array(array('attribute_id' => 6, 'option_id' => 62), array('attribute_id' => 3, 'option_id' => 32)), $plan['variants'][0]['attributes'], 'in the set\'s order');
	pg_assert_same(array(), array_merge($plan['axes'][3]['made'], $plan['axes'][6]['made']), 'nothing is made');
	pg_assert_same(4, $plan['total'], 'four variants after it');
	pg_assert_same(array(1990), $plan['prices'], 'the price sent');

	$row = array('name' => 'T-BLUE-M', 'price' => 5, 'price_manual' => true, 'attributes' => array(array('attribute_id' => 3, 'option_id' => 32), array('attribute_id' => 6, 'option_id' => 62)));
	pg_assert_same($plan['variants'][0]['attributes'], pg_variant_change_resolve(array('variants' => array($row)), variant_set_change_test_set())['variants'][0]['attributes'], 'by id the same');
}

function test_variant_set_change_adds_an_option()
{
	$plan = pg_variant_change_resolve(array('axes' => array(array('attribute' => 'Size', 'options' => array('M', 'XL')))), variant_set_change_test_set());

	pg_assert_same('', $plan['error'], 'an option alone is a change');
	pg_assert_same(array('XL'), array_values(array_intersect_key($plan['axes'][3]['options'], array_flip($plan['axes'][3]['made']))), 'only the one that is not there');
	pg_assert_same(3, $plan['total'], 'no variant yet');

	// The option listed does not shut out the ones the set has.
	$plan = pg_variant_change_resolve(array(
		'axes'     => array(array('attribute_id' => 3, 'options' => array('XL'))),
		'variants' => array(variant_set_change_test_row('T-RED-XL', array('Size' => 'xl', 'Colour' => 'Red')), variant_set_change_test_row('T-BLUE-M', array('Size' => 'M', 'Colour' => 'Blue'))),
	), variant_set_change_test_set());

	pg_assert_same('', $plan['error'], 'beside a variant of an option it has');
	pg_assert_same(1, count($plan['axes'][3]['made']), 'made once');
	pg_assert_same($plan['axes'][3]['made'][0], $plan['variants'][0]['attributes'][1]['option_id'], 'and worn by the variant');

	$plan = pg_variant_change_resolve(array('variants' => array(variant_set_change_test_row('T-RED-XL', array('Size' => 'XL', 'Colour' => 'Red')))), variant_set_change_test_set());
	pg_assert_same(1, count($plan['axes'][3]['made']), 'a variant brings its option without the attribute being listed');
}

function test_variant_set_change_refuses_what_does_not_fit()
{
	$why = function ($change, $over = array()) {
		return pg_variant_change_resolve($change, variant_set_change_test_set($over))['error'];
	};

	pg_assert_contains('T-RED-S', $why(array('variants' => array(variant_set_change_test_row('T-NEW', array('Size' => 'S', 'Colour' => 'Red'))))), 'the variant that has these options is named');
	pg_assert_contains('Colour', $why(array('variants' => array(variant_set_change_test_row('T-NEW', array('Size' => 'L'))))), 'an attribute left out');
	pg_assert_contains('Fabric', $why(array('variants' => array(variant_set_change_test_row('T-NEW', array('Size' => 'L', 'Colour' => 'Red', 'Fabric' => 'Wool'))))), 'an attribute the set does not vary on');
	pg_assert_contains('Fabric', $why(array('axes' => array(array('attribute' => 'Fabric', 'options' => array('Silk'))))), 'nor by an option of it');
	pg_assert_contains('#7', $why(array('axes' => array(array('attribute_id' => 7, 'options' => array('Pink'))))), 'nor by its id');
	pg_assert_contains('T-B', $why(array('variants' => array(variant_set_change_test_row('T-A', array('Size' => 'L', 'Colour' => 'Red')), variant_set_change_test_row('T-B', array('Colour' => 'red', 'Size' => 'l'))))), 'two new ones alike');
	pg_assert_contains('55', $why(array('remove' => array(55))), 'a product that is not in the set');
	pg_assert_true($why(array('axes' => array(array('attribute' => 'Size', 'options' => array('S', 'M'))))) !== '', 'nothing would change');
	pg_assert_true($why(array()) !== '', 'nothing was asked');
	pg_assert_true($why(array('remove' => array(101, 102, 103))) !== '', 'a set keeps a variant');
	pg_assert_true($why(array('variants' => array(variant_set_change_test_row('T-NEW', array('Size' => 'L')))), array('attributes' => array())) !== '', 'a set that varies on nothing');
}

function test_variant_set_change_takes_a_variant_out_and_frees_its_options()
{
	$plan = pg_variant_change_resolve(array('remove' => array('103', 103, 101)), variant_set_change_test_set());

	pg_assert_same('', $plan['error'], 'down to one is allowed, as on the group screen');
	pg_assert_same(array(103 => 'T-BLUE-S', 101 => 'T-RED-S'), $plan['remove'], 'each once, by its SKU');
	pg_assert_same(1, $plan['total'], 'one left');

	$plan = pg_variant_change_resolve(array('remove' => array(101), 'variants' => array(variant_set_change_test_row('T-RED-S2', array('Size' => 'S', 'Colour' => 'Red')))), variant_set_change_test_set());
	pg_assert_same('', $plan['error'], 'another product in its place');
	pg_assert_same(3, $plan['total']);
}

function test_variant_set_change_holds_a_set_to_its_limit()
{
	$options = array();
	$names = array();

	for ($id = 1; $id <= 250; $id++) {
		$options[$id] = array(3 => 1000 + $id);
		$names[$id] = 'P' . $id;
	}

	$full = array('attributes' => array(3), 'options' => $options, 'names' => $names);
	$row = array('variants' => array(variant_set_change_test_row('P251', array('Size' => 'L'))));

	pg_assert_contains('250', pg_variant_change_resolve($row, variant_set_change_test_set($full))['error'], 'a full set takes no more');
	pg_assert_same('', pg_variant_change_resolve($row + array('remove' => array(1)), variant_set_change_test_set($full))['error'], 'but one in the place of another');
	pg_assert_same('', pg_variant_change_resolve(array('remove' => array(1)), variant_set_change_test_set(array('options' => $options + array(251 => array(3 => 9)), 'names' => $names + array(251 => 'P')) + $full))['error'], 'a set past it can be made smaller');
}

// A yen shop's rules: 1200 for S and M, L 300 more; a colour is no rule.
function test_variant_set_change_prices_by_the_rules_the_set_keeps()
{
	$rules = array('version' => 1, 'attributes' => array(array('attribute_id' => 3, 'mode' => 'adjust', 'options' => array(array('option_id' => 32, 'amount' => 0), array('option_id' => 33, 'amount' => 300)))));
	$set = array('rules' => $rules, 'base' => 1200, 'prices' => array(101 => 1200, 102 => 1200, 103 => 1500));
	$ask = function ($pairs, $over) {
		return pg_variant_change_resolve(array('variants' => array(variant_set_change_test_row('T-NEW', $pairs, null))), variant_set_change_test_set($over));
	};

	$plan = $ask(array('Size' => 'L', 'Colour' => 'Red'), $set);
	pg_assert_same('', $plan['error']);
	pg_assert_same(array(1500), $plan['prices'], 'the base and the size\'s amount');

	pg_assert_same(array(1200), $ask(array('Size' => 'M', 'Colour' => 'Blue'), $set)['prices'], 'an option with no amount');
	pg_assert_contains('XL', $ask(array('Size' => 'XL', 'Colour' => 'Red'), $set)['error'], 'an option the rules do not know is not sold at the base');
	pg_assert_same('', $ask(array('Size' => 'M', 'Colour' => 'Green'), $set)['error'], 'a new colour, which no rule prices by, is');
	pg_assert_contains('T-NEW', $ask(array('Size' => 'L', 'Colour' => 'Red'), array())['error'], 'a set without rules needs a price');
	pg_assert_contains('T-NEW', $ask(array('Size' => 'L', 'Colour' => 'Red'), array('prices' => array(101 => 1300, 102 => 1300, 103 => 1300)) + $set)['error'],
		'rules no variant is priced by any more give no price');
}

// Gold and silver at a base of 90.00, gold 390.00 more; then gold alone goes
// up. Most of the set still follows the rules, its gold does not.
function test_variant_set_change_asks_for_a_price_where_that_option_moved_away()
{
	$rules = array('version' => 1, 'attributes' => array(array('attribute_id' => 6, 'mode' => 'adjust', 'options' => array(array('option_id' => 61, 'amount' => 39000), array('option_id' => 62, 'amount' => 0)))));
	$set = array(
		'rules'   => $rules,
		'base'    => 9000,
		'options' => array(101 => array(6 => 61, 3 => 31), 102 => array(6 => 62, 3 => 31), 103 => array(6 => 62, 3 => 32)),
		'prices'  => array(101 => 49632, 102 => 9000, 103 => 9000),
	);
	$ask = function ($pairs, $over) {
		return pg_variant_change_resolve(array('variants' => array(variant_set_change_test_row('T-NEW', $pairs, null))), variant_set_change_test_set($over));
	};

	$gold = $ask(array('Size' => 'L', 'Colour' => 'Red'), $set);
	pg_assert_contains('T-NEW', $gold['error'], 'a new gold ring is not sold at the price gold had before');
	pg_assert_contains('Red', $gold['error'], 'and the message says which variants moved away');
	pg_assert_same(array(null), $gold['prices']);

	pg_assert_same(array(9000), $ask(array('Size' => 'L', 'Colour' => 'Blue'), $set)['prices'], 'silver still follows');
	pg_assert_same(array(48000), $ask(array('Size' => 'L', 'Colour' => 'Red'), array('prices' => array(101 => 48000, 102 => 9000, 103 => 9000)) + $set)['prices'], 'so does gold before its price rises');
}

function test_variant_set_change_reads_german_words()
{
	$shop = array(4 => array('id' => 4, 'name' => 'Größe', 'label' => 'Größe', 'title' => 'Größe', 'options' => array(41 => 'Groß', 42 => 'Übergroß')));
	$set = array('attributes' => array(4), 'shop' => $shop, 'options' => array(201 => array(4 => 41)), 'names' => array(201 => 'HEMD-GROSS'));

	pg_assert_contains('HEMD-GROSS', pg_variant_change_resolve(array('variants' => array(variant_set_change_test_row('H-2', array('GRÖSSE' => 'GROSS')))), variant_set_change_test_set($set))['error'], 'ß in capitals is the same option');
	pg_assert_same(array(array('attribute_id' => 4, 'option_id' => 42)), pg_variant_change_resolve(array('variants' => array(variant_set_change_test_row('H-2', array('größe' => 'ÜBERGROSS')))), variant_set_change_test_set($set))['variants'][0]['attributes']);
}

// What every variant has alike goes on the new one; a setting made of
// several columns goes whole or not at all.
function test_variant_set_change_shares_what_the_variants_have_alike()
{
	$row = array('brand' => 'Nord', 'weight' => '0.6600', 'taxable' => '1', 'tax_rate' => null, 'submit_form' => '1', 'submit_form_custom_form_page_id' => '7', 'gtin' => '1', 'price' => '5', 'notes' => '');
	$shared = pg_variant_change_shared(array($row, array('gtin' => '2') + $row));

	pg_assert_same('Nord', $shared['common']['brand']);
	pg_assert_same('0.6600', $shared['common']['weight'], 'in the pounds the column keeps');
	pg_assert_true(array_key_exists('tax_rate', $shared['common']) && ($shared['common']['tax_rate'] === null), 'no rate of its own stays none');
	pg_assert_same('7', $shared['common']['submit_form_custom_form_page_id']);
	pg_assert_false(isset($shared['common']['gtin']) || isset($shared['common']['price']), 'what tells one product from another does not');
	pg_assert_same(array(), $shared['unlike']);

	$shared = pg_variant_change_shared(array($row, array('weight' => '1.0000', 'tax_rate' => '0.000', 'submit_form_custom_form_page_id' => '8') + $row));

	pg_assert_false(isset($shared['common']['weight']), 'a weight they differ in is not guessed');
	pg_assert_false(isset($shared['common']['submit_form']), 'no custom form without its page');
	pg_assert_false(array_key_exists('tax_rate', $shared['common']), 'the zone\'s rate');
	pg_assert_contains(lang('Weight'), $shared['unlike'], 'and the card says so');
	pg_assert_contains(lang('Tax Rate'), $shared['unlike']);
}

// A new colour of a 250 g pack holds 250 g; beside 250 g and 1 kg nobody
// can say what a new one holds, so it starts without a content.
function test_variant_set_change_shares_the_content()
{
	$row = array('price' => '5', 'content_amount' => '250.0000', 'content_unit' => 'g');
	$shared = pg_variant_change_shared(array($row, array('price' => '6') + $row));

	pg_assert_same(array('content_amount' => '250.0000', 'content_unit' => 'g'), array_intersect_key($shared['common'], array('content_amount' => 1, 'content_unit' => 1)));

	$shared = pg_variant_change_shared(array($row, array('content_unit' => 'ml') + $row));

	pg_assert_false(isset($shared['common']['content_amount']) || isset($shared['common']['content_unit']), 'an amount never goes without its unit');
	pg_assert_same(array(lang('Content')), $shared['unlike']);
}

// The columns a new variant takes are those the product screen gives every
// variant of a set, but for what is the variant's own or the set's form.
function test_variant_set_change_shares_the_screens_columns()
{
	$source = pg_test_function_source('pg_pb_common_from_post');
	require_once(PG_FUNCTIONS_DIR . '/product_builder.php');

	preg_match_all("/^\s*'(\w+)'\s*=>|\\\$common\['(\w+)'\]\s*=/m", $source, $found);
	$screen = array_unique(array_filter(array_merge($found[1], $found[2])));
	$own = array('enabled', 'gtin', 'form', 'form_name', 'form_label_column_width', 'form_quantity_type');
	$shared = array();

	foreach (pg_variant_change_columns() as $part) {
		$shared = array_merge($shared, $part['columns']);
	}

	pg_assert_same(array(), array_values(array_diff($screen, $shared, $own)), 'a column the screen shares and a new variant would lose');
	pg_assert_same($shared, array_values(array_unique($shared)), 'each once');
}

// Read again after it was applied, the change meets the variants it made:
// their prices are still told, and one no rule can price has none.
function test_variant_set_change_prices_a_variant_already_there()
{
	$plan = pg_variant_change_resolve(array('variants' => array(
		variant_set_change_test_row('T-RED-S', array('Size' => 'S', 'Colour' => 'Red'), 2490),
		variant_set_change_test_row('T-RED-M', array('Size' => 'M', 'Colour' => 'Red'), null),
	)), variant_set_change_test_set());

	pg_assert_contains('same options', $plan['error'], 'the first refusal stands');
	pg_assert_same(array(2490, null), $plan['prices']);
}
