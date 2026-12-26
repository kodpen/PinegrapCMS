<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the designed Catalog List's filter of a number attribute and of a
 * yes or no one (includes/fn/catalog_list_range.php): the forms its address
 * can have, the products it finds, what it says of the shop, its markup and
 * the twin on the designer's canvas, its chip and assets/js/pg_catalog_range.js;
 * and the one writer of a number with its unit.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_list_range.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_sample.php');
require_once(__DIR__ . '/catalog_listing_closed_blocks_test.php');

function catalog_list_range_run()
{
	static $answer = null;

	if ($answer === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/catalog_list_range_run.php') . ' 2>&1');
		$answer = json_decode($output, true);
		pg_assert_true(is_array($answer), 'the shop answers: ' . substr($output, 0, 600));
	}

	return $answer;
}

function test_catalog_list_range_compares_amounts_not_labels()
{
	$answer = catalog_list_range_run();

	if (isset($answer['skipped'])) {
		return;
	}

	pg_assert_same(array(5 => 'number', 7 => 'yesno'), $answer['kinds'], 'a view is no filter');
	$found = $answer['found'];
	pg_assert_same(array(1, 2, 3), $found['9..100'], '9 is less than 10, and both than 100');
	pg_assert_same(array(2, 3), $found['10..']);
	pg_assert_same(array(1, 4, 5, 7), $found['..9'], 'neither "Custom" nor "No Thanks" is a number');
	pg_assert_same(array(4), $found['2.5..2.5']);
	pg_assert_same(array(5), $found['-5..-1']);
	pg_assert_same(array(7), $found['0..0'], 'zero itself is one');
	pg_assert_same(array(), $found['200..300']);
	pg_assert_same(array(1, 2), $found['tick'], 'an option that says no is no tick');
}

function test_catalog_list_range_address()
{
	$answer = catalog_list_range_run();

	if (isset($answer['skipped'])) {
		return;
	}

	$kept = array('10..25' => '10..25', '10..' => '10..', '..25' => '..25', '25..10' => '10..25', '2.50..' => '2.5..', '-3..-1' => '-3..-1',
		'10..x' => '10..', "10..25'" => '10..', '52' => '10..10');

	foreach ($answer['read'] as $value => $read) {
		$expected = $kept[$value] ?? null;
		pg_assert_same(array($expected, $expected, 11, 'x'), $read, json_encode((string) $value));
	}
}

function test_catalog_list_range_boxes_are_read_as_the_page_writes()
{
	$answer = catalog_list_range_run();

	if (isset($answer['skipped'])) {
		return;
	}

	foreach (array('comma' => '2.5..1000', 'point' => '2.5..1000', 'unit' => '10..', 'turned' => '20..30', 'arabic' => '12..', 'long' => '1.2346..',
		'words' => null, 'huge' => '5..', 'empty' => null, 'other' => null) as $case => $expected) {
		pg_assert_same($expected, $answer['typed'][$case][0], $case);
		pg_assert_same($expected, $answer['typed'][$case][1], $case . ': the links have the same');
	}

	pg_assert_same(array(array('5' => '1..', '7' => 71), array('pg_attr_5' => '1..', 'pg_attr_7' => '71')), $answer['tick']);
	pg_assert_same(array(), $answer['no_tick']);
}

// A product that is off, or in a group closed to the visitor, is not even
// guessed at by the ends of the range.
function test_catalog_list_range_says_nothing_of_a_closed_product()
{
	$answer = catalog_list_range_run();

	if (isset($answer['skipped'])) {
		return;
	}

	pg_assert_same(array(5, 7), array_keys($answer['facts']));
	pg_assert_same(array('-4', '100', 1), array($answer['facts'][5]['low'], $answer['facts'][5]['high'], $answer['facts'][5]['places']));
	pg_assert_same(array('Dishwasher safe', 71), array($answer['facts'][7]['attr_label'], $answer['facts'][7]['option_id']));
	pg_assert_same('900', $answer['facts_open'], 'the same product where it is open');
	pg_assert_same(array(), $answer['facts_group'], 'no product, no filter');
	pg_assert_same(array(5, 7), array_keys($answer['names']));
	pg_assert_same(array(), $answer['closed_name'], 'an attribute only a closed product has');
	pg_assert_same(null, $answer['read']['59'][0], 'nor the amount of an option only a closed one has');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php');
	pg_assert_contains("pg_catalog_range_facts(\$_pg_ranges, (\$active_group_id > 0) ? \$_af_scope_list : '', \$_af_open)", $source);
	pg_assert_contains("\$_af_open  = (\$active_group_id > 0) ? \$_pg_open_products : '';", $source);
	pg_assert_same(2, substr_count($source, 'WHERE _p.enabled = 1$_af_where'), 'the options of the other attributes too');
	pg_assert_contains("pg_catalog_open_holders_sql('option_id', \$_pg_unnamed, '_p')", $source, 'and the names of the chips');
}

function test_catalog_list_range_assets_once_a_page()
{
	$answer = catalog_list_range_run();

	if (isset($answer['skipped'])) {
		return;
	}

	list($tick, $range, $again) = $answer['assets'];
	pg_assert_contains('<noscript><style>', $tick, 'without script the Filters panel stands open');
	pg_assert_contains('.pg-sw-filters-offcanvas{position:static!important', $tick);
	pg_assert_same(false, strpos($tick, '<script'), 'a tick needs no script');
	pg_assert_contains('pg_catalog_range.js', $range, 'a list after it still gets its slider');
	pg_assert_same(false, strpos($range, '<noscript>'));
	pg_assert_same('', $again);
}

function test_catalog_list_range_shop_without_these_kinds()
{
	$answer = catalog_list_range_run();

	if (isset($answer['skipped'])) {
		return;
	}

	pg_assert_same(array(array('1' => 11), true, 0, ''), $answer['none'], 'nothing is read, asked or printed');
	pg_assert_contains("if (\$_pg_ranges) \$_pg_assets .= pg_catalog_range_assets(", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php'));
}

function catalog_list_range_test_look($more = array())
{
	return $more + array('kind' => 'number', 'hidden' => '<input type="hidden" name="q" value="a">', 'unit' => 'c"m', 'min' => '12,5', 'max' => '', 'low' => '2,5', 'high' => '120',
		'slide' => array('low' => '2.5', 'high' => '120', 'step' => '0.1', 'from' => '12.5', 'to' => '120', 'mark' => ','));
}

function test_catalog_list_range_markup_and_its_twin()
{
	$tick = array('kind' => 'yesno', 'hidden' => '', 'value' => 71, 'ticked' => true);
	$looks = array(5 => catalog_list_range_test_look(), 6 => catalog_list_range_test_look(array('slide' => null, 'unit' => '')), 7 => $tick, 8 => array('ticked' => false) + $tick);
	$attrs = array();

	foreach (array(5 => 'Length <b>', 6 => 'Power:', 7 => 'Safe:', 8 => 'Oven') as $id => $title) {
		$attrs[$id] = array('attr_label' => $title, 'options' => array());
	}

	$site = pg_catalog_attribute_filters_html($attrs, array(5 => '12.5..', 7 => 71), 'checkboxes', 'catalog_listing_blocks_test_query', 7, $looks);

	pg_assert_contains('name="pg_attr_5[min]" value="12,5" placeholder="2,5" aria-label="Minimum"', $site);
	pg_assert_contains('name="pg_attr_5[max]" value="" placeholder="120" aria-label="Maximum"', $site);
	pg_assert_contains('<input type="range" min="2.5" max="120" step="0.1" value="12.5"', $site, 'with no name of its own, so it is not sent');
	pg_assert_same(1, substr_count($site, 'pg-range-slider'), 'no slider where there is one amount');
	pg_assert_contains('<label class="form-check-label" for="pg-af-7-7">Safe</label>', $site);
	pg_assert_same(1, substr_count($site, ' checked'));
	pg_assert_false(strpos($site, '<b>') !== false);

	$drawn = catalog_listing_blocks_test_run('_sdCatalogAttrFiltersHtml(' . json_encode($attrs) . ', {}, "checkboxes", query, 7, ' . json_encode($looks) . ')');

	if ($drawn !== null) {
		pg_assert_same($site, $drawn, 'the canvas draws the same');
	}
}

// Runs $use with the settings of a request replaced.
function catalog_list_range_test_settings($settings, $use)
{
	product_choice_test_kinds($settings, $use);
}

function test_catalog_list_range_chip_and_unit()
{
	require_once(__DIR__ . '/product_choice_by_kind_test.php');

	catalog_list_range_test_settings(array(5 => array('kind' => 'number', 'unit' => 'cm'), 7 => array('kind' => 'yesno'), 8 => array('unit' => 'cm')), function () {
		pg_assert_same('12 cm', pg_product_attribute_value_text(5, '12'));
		pg_assert_same('٦ cm', pg_product_attribute_value_text(5, '٦'));
		pg_assert_same('No Thanks', pg_product_attribute_value_text(5, 'No Thanks'), 'no number, no unit');
		pg_assert_same('12', pg_product_attribute_value_text(8, '12'), 'another kind keeps its unit unused');

		pg_assert_same('Length: 10–25 cm', pg_catalog_range_chip(5, 'number', '10..25', 'Length:'));
		pg_assert_same('Length: 10 cm', pg_catalog_range_chip(5, 'number', '10..10', 'Length'));
		pg_assert_same('Length: ≥ 10 cm', pg_catalog_range_chip(5, 'number', '10..', 'Length'));
		pg_assert_same('Length: ≤ 25 cm', pg_catalog_range_chip(5, 'number', '..25', 'Length'));
		pg_assert_same('Safe', pg_catalog_range_chip(7, 'yesno', 71, 'Safe'));
		pg_assert_same('Attribute', pg_catalog_range_chip(7, 'yesno', 71, ''));

		$samples = pg_product_attribute_samples('number', array(array('label' => '1'), array('label' => '6')), 'cm', 1);
		pg_assert_contains('1 cm <span', $samples);
		pg_assert_contains('title="6 cm"', $samples, 'the ones not drawn have it too');

		$row = array('attribute_id' => '5', 'name' => 'Length', 'label' => '', 'option_id' => '1', 'option_label' => '12', 'no_value' => '0', 'sort_order' => '1', 'option_sort' => '1');
		pg_assert_same(array('Length: 12 cm'), pg_product_option_texts(array($row)));
		pg_assert_same(array('Length' => '12 cm'), pg_product_option_values(array($row)));
	});
}

function test_catalog_list_range_search_engines_see_one_page()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php');
	pg_assert_same(false, strpos($source, 'pg_attr_'), 'the canonical address has no filter');
}

function test_catalog_list_range_script()
{
	$out = array();
	$code = 1;
	@exec('node -e ' . escapeshellarg('var r = require(' . json_encode(realpath(PG_FUNCTIONS_DIR . '/assets/js/pg_catalog_range.js'), JSON_UNESCAPED_SLASHES) . ');'
		. 'console.log(JSON.stringify([r.typed("2,5", ","), r.typed("2.5", "."), r.typed("1.000", ","), r.typed("1.000,5", ","), r.typed("-4", "."), r.typed("abc", "."), r.typed("", "."),'
		. ' r.shown("2.5", 120, ","), r.shown("120", 120, ","), r.shown("2.5", 1, ".")]))') . ' 2>&1', $out, $code);

	if ($code === 127 || $code === 1 && strpos(implode('', $out), 'not found') !== false) {
		return;
	}

	pg_assert_same('[2.5,2.5,1000,1000.5,-4,null,null,"2,5","","2.5"]', implode("\n", $out));
}
