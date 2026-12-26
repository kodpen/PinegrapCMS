<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the doors a tax zone's named taxes are written through: the
 * reader they share (pg_zone_taxes_typed()), the Taxes card of the tax zone
 * form, the All Tax Zones list, the API's tax zone and a region file's zone.
 * A zone with no named taxes stays what it was in each of them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/tax_zone_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_zone_list_edit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_region.php');

function tax_zone_named_taxes_test_rows(array $rates)
{
	$rows = array();

	foreach ($rates as $name => $rate) {
		$rows[] = array('name' => $name, 'rate' => $rate);
	}

	return $rows;
}

// field of the first error => its row.
function tax_zone_named_taxes_test_error(array $rows)
{
	$errors = pg_zone_taxes_typed($rows)['errors'];

	return $errors ? array($errors[0]['field'] => $errors[0]['row']) : array();
}

function tax_zone_named_taxes_test_list_row(array $over = array())
{
	return $over + array('id' => '4', 'name' => 'Québec', 'tax_rate' => '14.975', 'country_count' => '1', 'last_modified_username' => 'admin', 'last_modified_timestamp' => '1700000000', 'countries' => array('Canada'), 'states' => array('Canada: Québec'));
}

function test_zone_taxes_typed_reads_two_names_and_their_sum()
{
	$typed = pg_zone_taxes_typed(array(array('name' => ' GST ', 'rate' => '5'), array('name' => 'QST', 'rate' => '9,975')));

	pg_assert_same(array(), $typed['errors'], 'nothing refused');
	pg_assert_same(array(array('name' => 'GST', 'rate' => '5.000'), array('name' => 'QST', 'rate' => '9.975')), $typed['taxes'], 'a comma is a decimal point, three decimals stay');
	pg_assert_same('14.975', $typed['rate'], 'the sum');
}

function test_zone_taxes_typed_one_row_without_a_name_is_todays_zone()
{
	$typed = pg_zone_taxes_typed(array(array('name' => '  ', 'rate' => '18')));

	pg_assert_same(array(), $typed['taxes'], 'no rows are stored');
	pg_assert_same('18.000', $typed['rate'], 'its rate');
	pg_assert_same(array(), $typed['errors'], 'it needs no name');
	pg_assert_same(array(array('name' => 'VAT', 'rate' => '18.000')), pg_zone_taxes_typed(array(array('name' => 'VAT', 'rate' => 18)))['taxes'], 'one tax may have one');
}

function test_zone_taxes_typed_refusals()
{
	pg_assert_same(array('name' => 1), tax_zone_named_taxes_test_error(array(array('name' => 'GST', 'rate' => '5'), array('name' => '', 'rate' => '9'))), 'two rows need a name each');
	pg_assert_same(array('name' => 1), tax_zone_named_taxes_test_error(array(array('name' => 'GST', 'rate' => '5'), array('name' => 'gst', 'rate' => '9'))), 'one name twice');
	pg_assert_same(array('name' => 0), tax_zone_named_taxes_test_error(array(array('name' => str_repeat('ç', 51), 'rate' => '5'))), 'a name past its column');
	pg_assert_same(array(), tax_zone_named_taxes_test_error(array(array('name' => str_repeat('ç', 50), 'rate' => '5'))), 'fifty letters fit');

	foreach (array('', 'abc', '-1', '150', array('5'), null) as $rate) {
		pg_assert_same(array('rate' => 0), tax_zone_named_taxes_test_error(array(array('name' => 'GST', 'rate' => $rate))), 'refused: ' . json_encode($rate));
	}

	pg_assert_same(array('rate' => 1), tax_zone_named_taxes_test_error(tax_zone_named_taxes_test_rows(array('A' => '60', 'B' => '40.001'))), 'more than 100 % together');
	pg_assert_same(array(), tax_zone_named_taxes_test_error(tax_zone_named_taxes_test_rows(array('A' => '60', 'B' => '40'))), '100 % together');
	pg_assert_same(array('rate' => 0), tax_zone_named_taxes_test_error(array()), 'no row at all');
	pg_assert_same(array('name' => 0), tax_zone_named_taxes_test_error(array('GST', 'QST')), 'a row that is no object');
}

function test_tax_zone_form_posts_its_rows_as_typed()
{
	$read = function ($names, $rates) {
		return pg_tax_zone_form_post_values(array('name' => 'Q', 'tax_names' => $names, 'tax_rates' => $rates))['taxes'];
	};

	pg_assert_same(tax_zone_named_taxes_test_rows(array('GST' => '5', 'QST' => '9,975')), $read(array('GST', '', 'QST'), array('5', ' ', '9,975')), 'a blank row between two is dropped');
	pg_assert_same(array(array('name' => 'GST', 'rate' => '')), $read(array('GST'), array()), 'a name without its rate stays, to be refused');
	pg_assert_same(array(array('name' => '', 'rate' => '')), $read('x', null), 'never without a row');
}

function test_tax_zone_form_without_names_draws_one_row()
{
	$html = pg_tax_zone_form_cards(array('name' => 'EU', 'tax_rate' => '20.000', 'taxes' => array()), '', '');
	$list = substr($html, 0, (int) strpos($html, '<template'));

	pg_assert_same(1, substr_count($list, 'data-pg-tax-row'), 'one row');
	pg_assert_contains('name="tax_names[]" maxlength="50" value="" aria-label="Name" class="form-control" />', $list, 'its name is empty and not asked for');
	pg_assert_contains('pg-icon-button invisible" data-pg-tax-remove', $list, 'it cannot be removed');
}

function test_tax_zone_form_draws_a_row_a_tax_and_the_total()
{
	$html = pg_tax_zone_form_cards(array('name' => 'Q', 'tax_rate' => '14.975', 'taxes' => tax_zone_named_taxes_test_rows(array('G<S>T' => '5.000', 'QST' => '9.975'))), '', '');
	$list = substr($html, 0, (int) strpos($html, '<template'));

	pg_assert_same(2, substr_count($list, 'data-pg-tax-row'), 'two rows');
	pg_assert_contains('value="G&lt;S&gt;T" aria-label="Name" class="form-control" required', $list, 'a name, escaped and asked for');
	pg_assert_contains('value="' . str_replace('.', pg_number_separators()['decimal'], '9.975') . '"', $list, 'three decimals');
	pg_assert_contains('<strong id="tax_zone_total" aria-live="polite">' . h(pg_tax_zone_form_rate_label('14.975')) . '</strong>', $html, 'the total');
}

function test_tax_zone_form_shows_a_refusal_under_its_box()
{
	$rows = array(array('name' => 'GST', 'rate' => '250'), array('name' => '', 'rate' => '9'));
	$html = pg_tax_zone_form_cards(array('name' => 'Q', 'taxes' => $rows), '', '', array('taxes' => pg_zone_taxes_typed($rows)['errors']));

	pg_assert_contains('value="250"', $html, 'the rate as it was typed, not 100');
	pg_assert_contains('id="tax_rate_1_error" class="invalid-feedback d-block">Enter a tax rate between 0 and 100.', $html, 'under the first rate');
	pg_assert_contains('id="tax_name_2_error" class="invalid-feedback d-block">', $html, 'under the second name');
}

function test_tax_zone_list_names_the_taxes_and_keeps_their_sum()
{
	$taxes = tax_zone_named_taxes_test_rows(array('GST' => '5.000', 'QST' => '9.975'));
	$fields = pg_tax_zone_quick_edit_columns();
	$cells = pg_tax_zone_list_cells(tax_zone_named_taxes_test_list_row(array('taxes' => $taxes)), $fields);
	$plain = pg_tax_zone_list_cells(tax_zone_named_taxes_test_list_row(), $fields);

	pg_assert_contains(h(pg_zone_taxes_text($taxes)), $cells['tax_rate']['html'], 'the names with their rates');
	pg_assert_contains('GST ', pg_zone_taxes_text($taxes), 'a name');
	pg_assert_same('', pg_zone_taxes_text(array()), 'no names, no text');
	pg_assert_false(isset($cells['tax_rate']['attributes']['data-pg-edit']), 'the rate is not typed in the list');
	pg_assert_same('14.975', $cells['tax_rate']['attributes']['data-pg-sort-value'], 'it sorts by the sum');
	pg_assert_same('tax_rate', $plain['tax_rate']['attributes']['data-pg-edit'] ?? '', 'a zone without names keeps its quick edit');
	pg_assert_false(strpos($plain['tax_rate']['html'], '<div') !== false, 'and shows its rate alone');

	$stored = array('name' => 'Québec', 'tax_rate' => '14.975', 'taxes' => $taxes);
	pg_assert_false(pg_tax_zone_quick_change($stored, 'tax_rate', '15')['ok'], 'a rate sent all the same is refused');
	pg_assert_same('14.975', pg_tax_zone_quick_change($stored, 'name', 'QC')['tax_rate'], 'the name is changed, the rate stays');
}

function test_region_zone_taxes_follow_their_zone_in_one_statement()
{
	$data = pg_install_region_data('default');
	$zone = $data['tax_zones'] ? $data['tax_zones'][0] : array('name' => array('string' => 'Zone'), 'countries' => array('US'), 'states' => array());
	$zone['tax_rate'] = '14.975';
	$zone['taxes'] = array(array('name' => array('string' => 'GST'), 'rate' => '5.000'), array('name' => array('string' => 'QST'), 'rate' => '9.975'));
	$data['tax_zones'] = array($zone);

	pg_assert_same(array(), pg_install_region_problems($data), 'the file is whole');

	$statements = pg_install_region_statements($data, 'en');
	$found = array_values(array_filter($statements, function ($statement) {
		return strpos($statement, 'INTO tax_zone_taxes') !== false;
	}));

	pg_assert_same(array("INSERT INTO tax_zone_taxes (tax_zone_id, name, rate, position) VALUES (LAST_INSERT_ID(), 'GST', '5.000', 0), (LAST_INSERT_ID(), 'QST', '9.975', 1)"), $found, 'one INSERT, so both read the zone\'s id');

	$data['tax_zones'][0]['tax_rate'] = '15.000';
	pg_assert_same(1, count(pg_install_region_problems($data)), 'a rate that is not the sum');

	$data['tax_zones'][0]['tax_rate'] = '14.975';
	unset($data['tax_zones'][0]['taxes'][1]['name']);
	pg_assert_same(1, count(pg_install_region_problems($data)), 'a tax without a name');

	unset($data['tax_zones'][0]['taxes']);
	pg_assert_same(array(), pg_install_region_problems($data), 'the key may be left out');
	pg_assert_false(strpos(implode("\n", pg_install_region_statements($data, 'en')), 'tax_zone_taxes') !== false, 'and writes nothing');
}

function test_only_the_module_names_the_table()
{
	foreach (array('add_tax_zone.php', 'edit_tax_zone.php', 'view_tax_zones.php', 'includes/forms/tax_zone_form.php', 'includes/fn/tax_zone_list_edit.php', 'includes/fn/store_zones.php', 'includes/fn/install_region.php', 'includes/api/resources/store.php', 'includes/workspace/ai_store_setting_kinds.php') as $file) {
		pg_assert_false(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), 'tax_zone_taxes ') !== false, $file . ' leaves the table to tax_parts.php');
	}
}
