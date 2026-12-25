<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the weights and sizes of the Workspace's record changes: the
 * unit taken beside the figure, the stored pounds and inches, the card's
 * text in the site's Units, the drawer's boxes and what an assistant is
 * told.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// A product's fields as ws_change_types() gives them, without a shop.
function ws_change_measures_test_kind()
{
	$sizes = array();

	foreach (array('weight' => 'Weight', 'length' => 'Length', 'width' => 'Width', 'height' => 'Height') as $name => $label) {
		$sizes[$name] = array('decimal', array(0, 99999999, 4, false), $label, $name);
	}

	$types = ws_change_measures_marked(array('product' => array('fields' => $sizes + array(
		'tax_rate' => array('decimal', array(0, 100, 3, true), 'Tax rate', 'tax_rate'),
	)), 'ad' => array('fields' => array('height' => array('int', array(0, 9), 'Height', 'height')))));

	pg_assert_same('', ws_change_measure($types['ad']['fields']['height']), 'a height in pixels');

	return $types['product'];
}

function test_measure_with_unit_reads_the_unit()
{
	pg_assert_same(0.6614, pg_measure_with_unit('300 g', 'weight'));
	pg_assert_same(0.6614, pg_measure_with_unit('0,3 kg', 'weight'));
	pg_assert_same(0.6614, pg_measure_with_unit('0.3KG', 'weight'));
	pg_assert_same(0.6614, pg_measure_with_unit(' 300 gram. ', 'weight'));
	pg_assert_same(0.5, pg_measure_with_unit('8 oz', 'weight'));
	pg_assert_same(1.5, pg_measure_with_unit('1,5 lbs', 'weight'));
	pg_assert_same(11.811, pg_measure_with_unit('30 cm', 'length'));
	pg_assert_same(11.811, pg_measure_with_unit('300 mm', 'width'));
	pg_assert_same(39.3701, pg_measure_with_unit('1 m', 'height'));
	pg_assert_same(12.0, pg_measure_with_unit('12"', 'height'));
	pg_assert_same(24.0, pg_measure_with_unit('2 ft', 'height'));
	pg_assert_same(0.0, pg_measure_with_unit('0 g', 'weight'));
	pg_assert_same(-2.2046, pg_measure_with_unit('-1 kg', 'weight'));
}

function test_measure_with_unit_refuses_the_rest()
{
	foreach (array('0.3', '', 'kg', '5 cm', '1,234.5 g', '3 stones', '1 kg 200 g', 0.3, null, array('1 kg')) as $value) {
		pg_assert_same(null, pg_measure_with_unit($value, 'weight'), json_encode($value));
	}
}

function test_change_value_keeps_pounds_and_inches()
{
	$fields = ws_change_measures_test_kind()['fields'];

	pg_assert_same('0.6614', ws_change_value($fields['weight'], '300 g'));
	pg_assert_same('0.3', ws_change_value($fields['weight'], 0.3), 'a bare figure is pounds, as it was');
	pg_assert_same('0.3', ws_change_value($fields['weight'], '0,3'));
	pg_assert_same('0', ws_change_value($fields['weight'], '0 kg'));
	pg_assert_same('11.811', ws_change_value($fields['length'], '30 cm'));
	pg_assert_same(null, ws_change_value($fields['weight'], '30 cm'));
	pg_assert_same(null, ws_change_value($fields['weight'], '-1 kg'));
	pg_assert_same(null, ws_change_value($fields['weight'], ''));
	pg_assert_same(null, ws_change_value($fields['tax_rate'], '20 kg'));
}

function test_change_refusal_says_what_a_measure_takes()
{
	$fields = ws_change_measures_test_kind()['fields'];

	pg_assert_same('', ws_change_value_refusal($fields['weight'], '300 g', 'weight'));
	pg_assert_contains('300 g', ws_change_value_refusal($fields['weight'], '30 cm', 'weight'));
	pg_assert_contains('30 cm', ws_change_value_refusal($fields['width'], 'wide', 'width'));
	pg_assert_same(ws_change_value_refusal($fields['weight'], -1, 'weight'), ws_change_value_refusal($fields['weight'], '-1 kg', 'weight'));
}

// What the card says is what Edit Product's box shows of the stored figure.
function test_change_card_shows_the_sites_units()
{
	$fields = ws_change_measures_test_kind()['fields'];

	pg_assert_same('0.3 kg', ws_change_measure_show($fields['weight'], '0.6614', true));
	pg_assert_same('0.1361 kg', ws_change_measure_show($fields['weight'], 0.3, true), 'a card kept before');
	pg_assert_same('0.3 kg', ws_change_measure_show($fields['weight'], '300 g', true), 'a value not read yet');
	pg_assert_same('0.6614 ' . lang('lbs'), ws_change_measure_show($fields['weight'], '0.6614', false));
	pg_assert_same('30 cm', ws_change_measure_show($fields['length'], '11.811', true));
	pg_assert_same('11.811 ' . lang('in'), ws_change_measure_show($fields['length'], '11.811', false));
	pg_assert_same('0 kg', ws_change_measure_show($fields['weight'], '0', true));
	pg_assert_same(null, ws_change_measure_show($fields['weight'], '', true));
}

function test_change_box_takes_and_gives_the_sites_units()
{
	$kind = ws_change_measures_test_kind();
	$weight = $kind['fields']['weight'];

	pg_assert_same('0.3', ws_change_measure_box($weight, '0.6614', true));
	pg_assert_same('0.6614', ws_change_measure_box($weight, '0.6614', false));
	pg_assert_same('20', ws_change_measure_box($kind['fields']['tax_rate'], '20', true));
	pg_assert_same(null, ws_change_measure_box($weight, null, true));
	pg_assert_same('Weight (kg)', ws_change_measure_label($weight, true));
	pg_assert_same('Weight (' . lang('lbs') . ')', ws_change_measure_label($weight, false));
	pg_assert_same('Tax rate', ws_change_measure_label($kind['fields']['tax_rate'], true));

	$typed = ws_change_measures_typed($kind, array('weight' => '0,3', 'length' => '12 in', 'tax_rate' => '20', 'height' => ''), true);
	pg_assert_same(array('weight' => '0,3 kg', 'length' => '12 in', 'tax_rate' => '20', 'height' => ''), $typed);
	pg_assert_same(array('weight' => '0,3'), ws_change_measures_typed($kind, array('weight' => '0,3'), false));

	// A box left as it was reads back as the figure the record shows.
	pg_assert_same('0.3', ws_change_measure_box($weight, ws_change_value($weight, $typed['weight']), true));
}

function test_assistant_is_asked_for_the_unit()
{
	$kind = ws_change_measures_test_kind();

	pg_assert_contains('300 g', ws_change_measures_unsaid($kind, array('weight' => 0.3)));
	pg_assert_contains('30 cm', ws_change_measures_unsaid($kind, array('height' => '30')));
	pg_assert_same('', ws_change_measures_unsaid($kind, array('weight' => '300 g', 'height' => 0, 'width' => '0,0', 'tax_rate' => 20)));
	pg_assert_same('', ws_change_measures_unsaid(null, array('weight' => 0.3)));
	pg_assert_contains('site shows kg', ws_change_measure_guide('weight', true));
	pg_assert_contains('site shows in', ws_change_measure_guide('width', false));
}
