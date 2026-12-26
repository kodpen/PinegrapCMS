<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What leaves the shop says what an attribute means
 * (includes/fn/product_attribute_meanings.php): which labels Google takes,
 * the rows of the feeds, the push, the product data of a page, the first
 * match of a marketplace's variant attribute and the name of an imported one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_meanings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_feeds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/merchant_center.php');

// Runs $test with these attributes in the shop: id => settings.
function product_meanings_test_shop($settings, $test)
{
	$state = &pg_product_attribute_settings_state();
	$before = $state;
	$state = array_map('pg_product_attribute_settings_of', $settings);

	try {
		return $test();
	} finally {
		$state = $before;
	}
}

function product_meanings_test_row($attribute_id, $option_id, $label, $extra = array())
{
	return $extra + array('attribute_id' => $attribute_id, 'option_id' => $option_id, 'option_label' => $label,
		'option_sort' => $option_id, 'no_value' => 0, 'sort_order' => 1, 'name' => 'A' . $attribute_id, 'label' => '');
}

function test_product_meanings_of_rows()
{
	$settings = array(1 => array('meaning' => 'color'), 2 => array('meaning' => 'size'), 3 => array(),
		4 => array('meaning' => 'color', 'role' => 'view'), 5 => array('meaning' => 'material', 'role' => 'quality', 'several' => 1), 6 => array('meaning' => 'size'));
	$rows = array(
		product_meanings_test_row(5, 52, 'Cotton'), product_meanings_test_row(5, 51, 'Wool'), product_meanings_test_row(2, 21, '32'),
		product_meanings_test_row(6, 11, '34'), product_meanings_test_row(1, 12, ' Red '), product_meanings_test_row(1, 13, 'No Thanks', array('no_value' => 1)),
		product_meanings_test_row(3, 31, 'Other'), product_meanings_test_row(4, 41, 'Lit'),
	);
	$read = product_meanings_test_shop($settings, function () use ($rows) {
		return pg_product_meanings_of($rows);
	});

	pg_assert_same(array('material' => array('Wool', 'Cotton'), 'size' => array('32', '34'), 'color' => array('Red')), $read,
		'by attribute, options in its own order; no "No Thanks", no view, nothing without a meaning');
	pg_assert_same(array(), product_meanings_test_shop(array(1 => array(), 2 => array()), function () use ($rows) {
		return pg_product_meanings_of($rows);
	}), 'a shop that set no meaning');
}

function test_product_meanings_google_takes()
{
	$cases = array(
		array('color', array('Red', 'Green', 'Black'), 'Red/Green/Black'),
		array('color', array('Red', 'Green', 'Black', 'White'), null),
		array('color', array('Red/Green', 'Black/White'), null),
		array('color', array('Açık Mavi'), 'Açık Mavi'),
		array('color', array('红'), '红'),
		array('color', array('R'), null),
		array('color', array('42'), null),
		array('color', array('#fff000'), null),
		array('color', array('Red, Green'), null),
		array('color', array('N/A'), null),
		array('color', array('Variety'), null),
		array('color', array(str_repeat('a', 40)), str_repeat('a', 40)),
		array('color', array(str_repeat('a', 41)), null),
		array('size', array('48 1/2'), '48 1/2'),
		array('size', array('32', '34'), '32/34'),
		array('size', array('S', 'M', 'L', 'XL'), 'S/M/L/XL'),
		array('size', array('n/a'), null),
		array('size', array('multisize'), null),
		array('size', array('small, medium'), null),
		array('size', array('42,5'), '42.5'),
		array('size', array('7,5 UK', '8'), '7.5 UK/8'),
		array('size', array('42,5, 43'), null),
		array('size', array('32,34'), null),
		array('size', array('8,10'), null),
		array('size', array('42,50 EU'), null),
		array('size', array('1,5,2'), null),
		array('size', array('42, 5'), null),
		array('size', array('S,5'), null),
		array('gender', array('not_sent'), null),
		array('size', array(str_repeat('9', 101)), null),
		array('material', array('Cotton', 'Polyester'), 'Cotton/Polyester'),
		array('material', array('A', 'B', 'C', 'D'), null),
		array('material', array(str_repeat('a', 200)), str_repeat('a', 200)),
		array('material', array(str_repeat('a', 201)), null),
		array('pattern', array('Striped'), 'Striped'),
		array('pattern', array('Striped', 'Dotted'), null),
		array('gender', array('Female'), 'female'),
		array('gender', array('Women'), null),
		array('gender', array('male', 'female'), null),
		array('age_group', array('Kids'), 'kids'),
		array('age_group', array('3-6 years'), null),
	);

	foreach ($cases as $case) {
		pg_assert_same(($case[2] === null) ? array() : array($case[0] => $case[2]), pg_product_meanings_google(array($case[0] => $case[1])),
			$case[0] . ': ' . implode(' + ', $case[1]));
	}
}

// Each receiver writes the same values its own way.
function test_product_meanings_receivers()
{
	$values = pg_product_meanings_google(array('color' => array('Red', 'Blue'), 'gender' => array('unisex'), 'age_group' => array('newborn')));
	$input = pg_merchant_product_input(array('id' => '7', 'price' => 100, 'currency' => 'TRY', 'availability' => 'in_stock', 'meanings' => $values), 'tr', 'TR');

	pg_assert_same(array('color' => 'Red/Blue', 'gender' => 'UNISEX', 'ageGroup' => 'NEWBORN'), array_slice($input['productAttributes'], -3), 'the push');
	pg_assert_same(array('color' => 'Red/Blue', 'audience' => array('@type' => 'PeopleAudience', 'suggestedGender' => 'unisex', 'suggestedMinAge' => 0, 'suggestedMaxAge' => 0.25)),
		pg_product_meanings_jsonld($values), 'the product data');
	pg_assert_same(array('audience' => array('@type' => 'PeopleAudience', 'suggestedMinAge' => 13)), pg_product_meanings_jsonld(array('age_group' => 'adult')), 'an adult has no greatest age');
	pg_assert_same(array(), pg_product_meanings_jsonld(array()));

	$block = array('@type' => 'Product', 'name' => 'Shirt');
	pg_assert_same($block, pg_product_jsonld_apply_parts($block, array('meanings' => array())), 'no meaning, the same block');
	pg_assert_same($block + array('color' => 'Red'), pg_product_jsonld_apply_parts($block, array('meanings' => array('color' => 'Red'))));
}

function test_product_meanings_feed_rows()
{
	$item = array('id' => '7', 'title' => 'Shirt', 'description' => 'Shirt', 'url' => 'https://shop.example/shirt', 'image_urls' => array('https://shop.example/a.jpg'),
		'outside_image_urls' => array(), 'price' => 100, 'sale_price' => null, 'currency' => 'TRY', 'availability' => 'in_stock', 'brand' => 'B', 'gtin' => '', 'mpn' => '',
		'condition' => 'new', 'category_path' => '', 'google_product_category' => '', 'group_id' => '', 'choices' => array());
	$plain = $item + array('meanings' => array());
	$meant = $item + array('meanings' => array('color' => 'Red & "x"', 'gender' => 'male'));

	foreach (array_keys(pg_product_feed_formats()) as $format) {
		$options = array('seller_name' => 'Shop');
		$before = pg_product_feed_render($format, array($item), $options)['body'];

		pg_assert_same($before, pg_product_feed_render($format, array($plain), $options)['body'], $format . ': no meaning, the same bytes');

		if (strpos($format, 'openai_') === 0) {
			$body = pg_product_feed_render($format, array(array('meanings' => $meant['meanings'] + array('pattern' => 'Striped')) + $item), $options)['body'];
			pg_assert_contains(($format === 'openai_jsonl') ? '"color":"Red & \\"x\\"","gender":"male"' : ',"Red & ""x""",male,', $body, $format);
			pg_assert_same(false, strpos($body, 'Striped'), $format . ' has no field for a pattern');
		}
	}

	pg_assert_contains('<g:color>Red &amp; &quot;x&quot;</g:color>', pg_product_feed_render('google_xml', array($meant))['body']);
	$lines = array_map(function ($line) {
		return explode("\t", $line);
	}, explode("\n", trim(pg_product_feed_render('google_tsv', array($meant))['body'])));
	pg_assert_same('male', array_combine($lines[0], $lines[1])['gender'], 'the column stands under its name');
}

function test_product_meanings_names()
{
	foreach (array('Color' => 'color', 'COLOUR:' => 'color', 'RENK' => 'color', 'Size' => 'size', 'SIZE' => 'size', 'Beden' => 'size', 'age_group' => 'age_group',
		'YAŞ GRUBU' => 'age_group', 'Cinsiyet' => 'gender', 'CİNSİYET' => 'gender', 'Frame color' => '', 'Screen Size' => '', '' => '') as $name => $meaning) {
		pg_assert_same($meaning, pg_product_meaning_of_name($name), (string) $name);
	}

	pg_assert_same(array_values(array_diff(pg_product_attribute_meanings(), array(''))), array_keys(pg_product_meaning_names()), 'every meaning has its names');
}

// The first match of a variant attribute: the name, then the meaning, then
// the value alone, then what a person chose for the article.
function test_product_meanings_marketplace_match()
{
	$definition = array('attribute_id' => '47', 'name' => 'Beden', 'is_variant' => 1, 'mandatory' => 1, 'custom_allowed' => 1,
		'values' => array(array('id' => '1', 'value' => '40'), array('id' => '2', 'value' => '42')));
	$option = function ($name, $value, $meaning = '') {
		return array('name' => $name, 'value' => $value, 'meaning' => $meaning);
	};
	$match = function ($own, $chosen = array(), $custom = 1) use ($definition) {
		$sent = mp_listing_attributes_of(array(array('custom_allowed' => $custom) + $definition), $chosen, $own);

		return $sent ? (($sent[0]['value_id'] !== '') ? $sent[0]['value_id'] : $sent[0]['custom_value']) : $sent;
	};

	pg_assert_same('2', $match(array($option('Width', '42'), $option('EU', '40'))), 'no meaning: the first value on the list, as before');
	pg_assert_same('1', $match(array($option('Width', '42'), $option('EU', '40', 'size'))), 'the size, not the width');
	pg_assert_same('2', $match(array($option('Beden', '42'), $option('EU', '40', 'size'))), 'an attribute of that name comes first');
	pg_assert_same('2', $match(array($option('EU', '39', 'size')), array('47' => '2')), 'what a person chose for the article stands');
	pg_assert_same('39', $match(array($option('EU', '39', 'size'))), 'a size on no list goes as text');
	pg_assert_same(null, $match(array($option('EU', '39', 'size')), array(), 0), 'not where the category takes its list alone');
	pg_assert_same(null, $match(array($option('EU', '39', 'size'), $option('Leg', '34', 'size'))), 'two sizes: nothing says which');
	pg_assert_same(null, $match(array($option('EU', '39', 'color'))), 'another meaning is no match');
}

function test_product_meanings_import()
{
	$out = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/product_attribute_meanings_import_run.php')), true);

	if (isset($out['skipped'])) {
		return;
	}

	pg_assert_same(array('Renk' => 'color', 'Size' => '', 'Ayak' => '', 'Cinsiyet' => 'gender'), $out['meanings'], 'made by the import: its meaning; there before or unnamed: as it was');
	pg_assert_same(9, $out['options'], 'every option written');
	pg_assert_same(array('Kadın' => '', 'Başka' => ''), $out['values'], 'no value a person did not see');
	pg_assert_same(array('Kadın', 'Başka'), $out['open'], 'and the import names them');
	$ids = array_map('intval', array_column($out['chosen'], 0));
	pg_assert_same(array(81, 81, 91, 91), array($ids[0], $ids[1], $ids[4], $ids[5]), 'the same number and a yes are the option there is');
	pg_assert_true(($ids[2] > 91) && ($ids[3] === $ids[2]) && ($out['chosen'][2][1]['amount'] == 12), 'a new number once, with its amount');
	pg_assert_true(($ids[6] > 91) && ($ids[7] === $ids[6]) && ($out['chosen'][6][1]['no_value'] == 1), 'a no is an option of no value, never the tick');
}
