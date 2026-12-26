<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the fixed value an option of a gender or an age group stands for
 * (includes/fn/product_attribute_meaning_values.php): what leaves the shop
 * with and without it, the words that fill in a new option's, what is refused
 * and that every way an option is written carries it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_meanings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_write.php');

// What Google takes of a product: rows of (attribute, label, meaning_value,
// amount), in a shop with a gender (1), an age group (2), a size (3) and a
// size of the kind number (4).
function product_meaning_values_test_google($rows)
{
	$state = &pg_product_attribute_settings_state();
	$before = $state;
	$state = array_map('pg_product_attribute_settings_of', array(1 => array('meaning' => 'gender'), 2 => array('meaning' => 'age_group'),
		3 => array('meaning' => 'size'), 4 => array('meaning' => 'size', 'kind' => 'number')));

	try {
		return pg_product_meanings_google(pg_product_meanings_of(array_map(function ($row, $at) {
			return array('attribute_id' => $row[0], 'option_id' => $at, 'option_sort' => $at, 'no_value' => 0, 'option_label' => $row[1])
				+ (isset($row[2]) ? array('meaning_value' => $row[2]) : array()) + (isset($row[3]) ? array('amount' => $row[3]) : array());
		}, $rows, array_keys($rows))));
	} finally {
		$state = $before;
	}
}

function test_product_meaning_values_go_out()
{
	$google = 'product_meaning_values_test_google';

	pg_assert_same(array('gender' => 'female', 'age_group' => 'kids'), $google(array(array(1, 'Kız Çocuk', 'female'), array(2, 'Çocuk', 'kids'))));
	pg_assert_same(array(), $google(array(array(1, 'Kadın', ''))), 'nothing chosen, and the label is no such word');
	pg_assert_same(array(), $google(array(array(1, 'Kadın'))), 'a site without the column');
	pg_assert_same(array('gender' => 'female'), $google(array(array(1, 'Female', ''))), 'nothing chosen: the label counts');
	pg_assert_same(array(), $google(array(array(1, 'Female', PG_ATTRIBUTE_VALUE_NOT_SENT))), 'a person said not sent');
	pg_assert_same(array('gender' => 'male'), $google(array(array(1, 'Male', 'kids'))), 'a value of another meaning is none');
	pg_assert_same(array('age_group' => 'kids'), $google(array(array(2, '4-6', 'kids'), array(2, '7-9', 'kids'))), 'two options of one value');
	pg_assert_same(array(), $google(array(array(1, 'Kadın', 'female'), array(1, 'Erkek', 'male'))), 'two values say nothing');
	pg_assert_same(array('size' => 'kids'), $google(array(array(3, 'kids', 'adult'))), 'a size is its label');
}

function test_product_meaning_values_numbers()
{
	foreach (array(array('42,5', '42.5000', '42.5'), array('1.500', '1500.0000', '1500'), array('0', '0.0000', '0'), array('large', '0.0000', 'large'), array('42', null, '42'), array('100', '100', '100'), array('32,34', '32.3400', '32.34')) as $case) {
		pg_assert_same($case[2], pg_product_meaning_amount($case[0], $case[1]), $case[0]);
	}

	pg_assert_same(array('size' => '1500'), product_meaning_values_test_google(array(array(4, '1.500', '', '1500.0000'))), 'the amount, not the label');
	pg_assert_same(array('size' => '42.5'), product_meaning_values_test_google(array(array(3, '42,5', '', '0.0000'))));
}

function test_product_meaning_values_words()
{
	foreach (array('Kadın' => 'female', 'KADIN' => 'female', 'Damen' => 'female', 'Women’s' => 'female', ' Erkek  Çocuk ' => 'male', 'UNISEX' => 'unisex', 'ERKEK' => 'male',
		'女性' => 'female', 'Мужской' => 'male', 'Women shoes' => '', '' => '') as $label => $value) {
		pg_assert_same($value, pg_product_attribute_meaning_known('gender', $label), $label);
	}

	pg_assert_same('kids', pg_product_attribute_meaning_known('age_group', 'Kız Çocuk'));
	pg_assert_same('infant', pg_product_attribute_meaning_known('age_group', 'BEBEK'));
	pg_assert_same('', pg_product_attribute_meaning_known('size', 'Kadın'), 'a size takes any text');

	foreach (pg_product_attribute_meaning_words() as $meaning => $values) {
		pg_assert_same(array_keys($values), pg_product_attribute_meaning_values()[$meaning]);
		$all = array_merge(...array_values($values));
		pg_assert_same(array(), array_keys(array_filter(array_count_values($all), function ($times) { return $times > 1; })), $meaning . ': a word names one value');

		foreach ($all as $word) {
			pg_assert_true(in_array($word, pg_product_attribute_meaning_label_keys($word), true), $word . ' is in small letters');
		}
	}
}

// No writer without a screen stores a value nobody saw: the answer names the
// options tied to none and what their label suggests.
function test_product_meaning_values_not_chosen()
{
	$options = array(array('id' => 1, 'label' => 'Kadın'), array('id' => 2, 'label' => 'Other', 'meaning_value' => ''), array('id' => 3, 'label' => 'Male'),
		array('id' => 4, 'label' => 'Erkek', 'meaning_value' => 'male'), array('id' => 5, 'label' => 'Damen', 'meaning_value' => 'not_sent'), array('id' => 6, 'label' => 'None', 'no_value' => 1));

	pg_assert_same(array(array('id' => 1, 'label' => 'Kadın', 'suggestion' => 'female'), array('id' => 2, 'label' => 'Other', 'suggestion' => null)), pg_product_attribute_meaning_open('gender', $options));
	pg_assert_same(array(), pg_product_attribute_meaning_open('size', $options));

	foreach (array('product_attribute_action.php', 'includes/fn/product_attribute_write.php', 'includes/import/write_product.php') as $file) {
		pg_assert_same(false, strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), 'pg_product_attribute_meaning_known('), $file);
	}
}

function test_product_meaning_values_refused()
{
	$refusal = function ($meaning, $value) {
		return pg_product_attribute_meaning_values_refusal($meaning, array(array('label' => 'S'), array('label' => 'Kadın', 'meaning_value' => $value)));
	};

	pg_assert_same('', $refusal('gender', 'female') . $refusal('gender', 'not_sent') . $refusal('gender', '') . $refusal('', ''));
	pg_assert_contains('male, female, unisex, not_sent', $refusal('gender', 'kids'));
	pg_assert_contains('Kadın', $refusal('size', 'female'));

	$read = pg_product_attribute_options_from(array(array('label' => 'A', 'meaning_value' => ' Female '), array('label' => 'B', 'meaning_value' => null), array('label' => 'C')), false);
	pg_assert_same(array('female', '', null), array($read['options'][0]['meaning_value'], $read['options'][1]['meaning_value'], $read['options'][2]['meaning_value'] ?? null));
	pg_assert_same('shape', pg_product_attribute_options_from(array(array('label' => 'A', 'meaning_value' => array('x'))), false)['problem']['kind']);

	$plan = pg_product_attribute_option_plan(array(array('id' => 1, 'label' => 'A', 'no_value' => 0)), array(array('id' => 1, 'label' => 'A', 'meaning_value' => 'male')), array());
	pg_assert_same('male', $plan['update'][0]['meaning_value']);
}

function test_product_meaning_values_workspace_lines()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

	$current = array(array('id' => 11, 'label' => 'Kadın'), array('id' => 12, 'label' => 'Erkek'));
	$looks = function ($line) use ($current) {
		return ws_ai_store_attribute_looks(array(), $current, array('option_meanings' => array($line)));
	};

	pg_assert_same(array(array('id' => 11, 'label' => 'Kadın', 'meaning_value' => 'female')), $looks('kadın: Female'));
	pg_assert_same(array(array('id' => 12, 'label' => 'Erkek', 'meaning_value' => '')), $looks('12: Erkek:'), 'taken off');
	pg_assert_true(is_string($looks('Kadın')));
	pg_assert_same(array('11: Kadın: female'), ws_ai_store_read_line('product_attribute', array('id' => 1, 'name' => 'Gender', 'label' => '', '__options' => array(array('id' => 11, 'label' => 'Kadın', 'meaning_value' => 'female'))))['option_meanings']);
}

function test_product_meaning_values_schema_step()
{
	$file = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	pg_assert_same(1, substr_count($file, "\tupgrade_2026_11_0_option_meaning_value();"));
	pg_assert_contains("install_add_column('product_attribute_options', 'meaning_value', \"VARCHAR(24) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL DEFAULT ''\")", $file);
	pg_assert_contains("  `meaning_value` varchar(24) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL DEFAULT '',", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql'));

	foreach (pg_product_attribute_meaning_values() as $meaning => $values) {
		foreach (pg_product_attribute_meaning_allowed($meaning) as $value) {
			pg_assert_true((strlen($value) <= 24) && isset(pg_product_attribute_meaning_value_words()[$value]), $value);
		}
	}
}
