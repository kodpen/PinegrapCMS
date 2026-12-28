<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A product's content written and read beside its own screen: the products
 * file, the Site API, the storefront cart and the assistant's change card.
 * All of them take the amounts and units pg_product_content_parse() takes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function product_content_doors_run()
{
	static $answers = null;

	if ($answers === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/product_content_doors_run.php') . ' 2>&1');
		$answers = json_decode($output, true);

		pg_assert_true(is_array($answers), 'the helper answered: ' . substr($output, 0, 600));
	}

	return $answers;
}

function test_product_content_read_as_people_write_it()
{
	$cases = array(
		array('250', 'g', '250 g'),
		array('0,75', 'l', '0.75 l'),
		array('0.75', 'L', '0.75 l'),
		array('750 ml', '', '750 ml'),
		array('750ml', 'ML', '750 ml'),
		array('750 ml', 'l', false),
		array('100', 'gr', '100 g'),
		array('100', 'Gr.', '100 g'),
		array('1,5', 'lt', '1.5 l'),
		array('1', 'Litre', '1 l'),
		array('6', 'adet', '6 piece'),
		array('6 ADET', '', '6 piece'),
		array('12', 'pcs', '12 piece'),
		array('2 metre', '', '2 m'),
		array('70', 'SANTİM', '70 cm'),
		array('4,2', 'm²', '4.2 m2'),
		array('4.2 m³', '', '4.2 m3'),
		array('1.250,5', 'g', '1250.5 g'),
		array('1,250.5', 'g', '1250.5 g'),
		array('1 250', 'g', '1250 g'),
		array("1\xc2\xa0250 g", '', '1250 g'),
		array('1.250.000', 'mg', '1250000 mg'),
		array('0,1250', 'kg', '0.125 kg'),
		array('250.0000', 'g', '250 g'),
		array(',5', 'l', '0.5 l'),
		array('1E-3', 'kg', '0.001 kg'),
		array('2.5E+2', 'g', '250 g'),
		array('', '', null),
		array(null, null, null),
		array('250', '', false),
		array('', 'g', false),
		array('0', 'g', false),
		array('-5', 'g', false),
		array('5', 'lb', false),
		array('5 lb', '', false),
		array('01.05.2026', '', false),
		array('0,00001', 'kg', false),
		array('100000000', 'g', false),
		array('about 5 g', '', false),
		array('5 x 20 g', '', false),
		array('1E30', 'g', false),
		array(array('5'), 'g', false),
	);

	foreach ($cases as $case) {
		$read = pg_product_content_read($case[0], $case[1]);

		pg_assert_same($case[2], is_array($read) ? $read['amount'] . ' ' . $read['unit'] : $read, json_encode(array($case[0], $case[1])));
	}

	// What is told is read again as it was, whatever the panel's language.
	foreach (array_keys(pg_product_content_units()) as $unit) {
		$told = array('amount' => '2.5', 'unit' => $unit);

		pg_assert_same($told, pg_product_content_read(pg_product_content_plain(array('content_amount' => '2.5000', 'content_unit' => $unit))), $unit);
	}

	pg_assert_same('', pg_product_content_plain(array('content_amount' => null, 'content_unit' => '')));
}

function test_product_content_columns_go_together()
{
	pg_assert_same(array('content_amount' => null, 'content_unit' => ''), pg_product_content_columns(null));
	pg_assert_same(array('content_amount' => '0.75', 'content_unit' => 'l'), pg_product_content_columns(array('amount' => '0.75', 'unit' => 'l')));
	pg_assert_same("content_amount = NULL, content_unit = ''", pg_product_content_set_sql(pg_product_content_columns(null)));
	pg_assert_same("content_amount = '0.75', content_unit = 'l'", pg_product_content_set_sql(pg_product_content_columns(array('amount' => '0.75', 'unit' => 'l'))));
}

function test_product_content_in_a_products_file()
{
	$got = product_content_doors_run()['import'];

	$expected = array(
		'no such column'                => 'left',
		'both cells empty'              => 'left',
		'both cells'                    => '750 ml',
		'a comma'                       => '0.75 l',
		'one cell with its unit'        => '750 ml',
		'an amount alone'               => '300 g',
		'a unit alone'                  => '250 kg',
		'an amount with another unit'   => '1 l',
		'zero'                          => 'off',
		'zero with a unit'              => 'off',
		'zero with places'              => 'off',
		'a unit that is none'           => 'refused',
		'an amount that is none'        => 'refused',
		'an amount and unit that clash' => 'refused',
		'new: an amount alone'          => 'refused',
		'new: a unit alone'             => 'refused',
		'new: both cells'               => '6 piece',
		'new: empty'                    => 'left',
		'new: zero'                     => 'off',
	);

	foreach ($expected as $case => $answer) {
		pg_assert_same($answer, $got[$case] ?? null, $case);
	}
}

function test_product_content_comes_back_from_an_exported_file()
{
	$got = product_content_doors_run()['export'];

	pg_assert_same(array('content_amount', 'content_unit'), array_slice($got['headings'], -2), 'after every older column');
	pg_assert_same(array('content_amount', 'content_unit'), $got['read as']);
	pg_assert_same(array('250', 'g'), $got['jar']);
	pg_assert_same(array('0.75', 'l'), $got['bottle']);
	pg_assert_same(array('', ''), $got['none']);
	pg_assert_same(array('250 g', '0.75 l', 'left'), $got['imported again']);
	pg_assert_same(array(), array_intersect(array('content_amount', 'content_unit'), $got['headings before the upgrade']));
}

function test_product_content_import_writes_both_columns_at_once()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/import_products.php');

	pg_assert_same(2, substr_count($source, 'pg_products_import_content('), 'the update and the new product ask the same reader');
	pg_assert_contains('foreach (array_diff($column_names, pg_products_import_content_columns()) as $column_name) {', $source, 'the update writes neither of them alone');
	pg_assert_contains('!in_array($column_name, pg_products_import_content_columns(), true)', $source, 'nor does the new row');
	pg_assert_contains("if ((\$column === 'content_amount') || (\$column === 'content_unit')) {", $source);
}

function test_product_content_over_the_api()
{
	$got = product_content_doors_run()['api'];

	pg_assert_same(array(), $got['nothing sent']);
	pg_assert_same(array('content_amount' => '250', 'content_unit' => 'g'), $got['both']);
	pg_assert_same(array('content_amount' => '0.75', 'content_unit' => 'l'), $got['a decimal']);
	pg_assert_same(array('content_amount' => '300', 'content_unit' => 'g'), $got['the amount alone']);
	pg_assert_same(array('content_amount' => '250', 'content_unit' => 'kg'), $got['the unit alone']);

	foreach (array('both null', 'the amount null', 'the unit null', 'the unit empty') as $case) {
		pg_assert_same(array('content_amount' => null, 'content_unit' => ''), $got[$case], $case . ' takes it off');
	}

	foreach (array(
		'null with a unit' => 'content_amount', 'an amount with null' => 'content_unit', 'an amount on a product without one' => 'content_unit',
		'a unit on a product without one' => 'content_amount', 'zero' => 'content_amount', 'five places' => 'content_amount', 'too large' => 'content_amount',
		'a spelling' => 'content_unit',
	) as $case => $field) {
		pg_assert_same(array($field, 422), $got[$case], $case);
	}

	pg_assert_same(array('content_amount', 503), $got['before the upgrade']);
	pg_assert_same(array(), $got['before the upgrade, not sent']);
}

function test_product_content_and_unit_price_in_the_product_answer()
{
	$got = product_content_doors_run()['present'];

	pg_assert_same(array(250.0, 'g', 35960), $got['jar']);
	pg_assert_same(array(0.75, 'l', 11987), $got['bottle']);
	pg_assert_same(array(null, null, null), $got['none']);
	pg_assert_same(array(1.0, 'kg', null), $got['the base itself']);
	pg_assert_same(array(250.0, 'g', null), $got['gift card']);
	pg_assert_same(array(250.0, 'g', null), $got['donation']);
	pg_assert_same(array(250.0, 'g', null), $got['no price']);
	pg_assert_same(array('number?', 'string?', 'integer?'), $got['schema']);
}

function test_product_content_is_declared_for_both_writes()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');

	foreach (api_schema() as $route) {
		if (!in_array($route['id'], array('products.create', 'products.update'), true)) {
			continue;
		}

		$params = array_column($route['params'], null, 'name');

		pg_assert_same('decimal', $params['content_amount']['type'] ?? '', $route['id']);
		pg_assert_true(!empty($params['content_amount']['nullable']) && !empty($params['content_unit']['nullable']), $route['id'] . ': null takes it off');
		pg_assert_contains(implode(', ', array_keys(pg_product_content_units())), $params['content_unit']['description'], $route['id'] . ' names the units');
		pg_assert_false(isset($params['unit_price']), $route['id'] . ': the unit price is worked out, never sent');
	}
}

function test_unit_price_of_a_storefront_cart_line()
{
	$got = product_content_doors_run()['cart'];

	pg_assert_same(array(35960, 'integer?'), array($got['jar'], $got['schema']));
	pg_assert_same(28768, $got['at an offer price'], 'the price paid, not the list price');
	pg_assert_same(36000, $got['a currency without cents'], 'rounded to what the currency has');
	pg_assert_same(null, $got['none']);
	pg_assert_same(null, $got['free with an offer']);
	pg_assert_same(null, $got['a product that is gone']);
}

function test_product_content_on_the_assistants_card()
{
	$got = product_content_doors_run()['assistant'];

	pg_assert_same(array('content', 24, 'content'), $got['field']);
	pg_assert_same('250 g', $got['record']);
	pg_assert_same('', $got['record without one']);
	pg_assert_same(array('0.75 l', '0.75 l', '6 piece', '', ''), $got['values'], 'one shape, however it was written');
	pg_assert_same(array('250 g', '0.75 l', lang(array('string' => '{var:1} piece{suffix:1}', 'vars' => '6', 'suffix' => 's')), lang('(empty)')), $got['shown']);
	pg_assert_same("content_amount = '0.75', content_unit = 'l'", $got['set']);
	pg_assert_same("content_amount = NULL, content_unit = ''", $got['taken off']);
	pg_assert_contains('250 g', $got['refused'], 'the refusal shows how it is written');
	pg_assert_same('', $got['not refused']);
}
