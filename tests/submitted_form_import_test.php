<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Import Submitted Forms: how a CSV cell becomes a field's values
 * (pg_submitted_form_import_values()) and how the screen reads the file.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_import.php');

function submitted_form_import_test_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_submitted_forms.php');
}

// How the headings are read, pg_submitted_form_import_map().
function submitted_form_import_test_map_source()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_import.php');

	return (string) substr($source, (int) strpos($source, 'function pg_submitted_form_import_map('));
}

function test_submitted_form_import_reference_names_only_existing_records()
{
	$codes = array('AB12' => 'AB12', 'CD34' => 'CD34');
	$exists = function ($code) use ($codes) {
		return $codes[$code] ?? null;
	};
	$reference = array('type' => 'text box', 'multiple' => 0, 'kind' => 'reference');

	pg_assert_same(array('values' => array('AB12'), 'problem' => ''), pg_submitted_form_import_values('AB12', $reference, $exists), 'a stored record');
	pg_assert_same(array('values' => array('AB12, CD34'), 'problem' => ''), pg_submitted_form_import_values('AB12, CD34', $reference, $exists), 'codes of a text box stay one value');
	pg_assert_same(array('values' => array(), 'problem' => 'choice'), pg_submitted_form_import_values('ZZ99', $reference, $exists), 'a code of no record');
	pg_assert_same(array('values' => array(), 'problem' => 'choice'), pg_submitted_form_import_values('AB12,ZZ99', $reference, $exists), 'one unknown code refuses the cell');
	pg_assert_same(array('values' => array(''), 'problem' => ''), pg_submitted_form_import_values('', $reference, $exists), 'an empty cell');

	$group = array('type' => 'check box', 'multiple' => 0, 'kind' => 'product');
	pg_assert_same(array('values' => array('AB12', 'CD34'), 'problem' => ''), pg_submitted_form_import_values('AB12, CD34', $group, $exists), 'a check box group of products');
	pg_assert_same(array('values' => array(), 'problem' => 'choice'), pg_submitted_form_import_values('7', array('type' => 'pick list', 'multiple' => 0, 'kind' => 'page'), $exists), 'a page that is not offered');

	pg_assert_same(array('values' => array('ZZ99'), 'problem' => ''), pg_submitted_form_import_values('ZZ99', array('type' => 'text box', 'multiple' => 0, 'kind' => ''), $exists), 'a field of no kind is not checked');
	pg_assert_same(array('values' => array("=1+1"), 'problem' => ''), pg_submitted_form_import_values("'=1+1", array('type' => 'text box'), null), 'the formula guard is taken off');
	pg_assert_same(array('values' => array(), 'problem' => 'date'), pg_submitted_form_import_values('not a date', array('type' => 'date'), null), 'a date that cannot be read');
}

// The lists and the screens compare a stored code exactly.
function test_submitted_form_import_stores_a_code_as_its_record_has_it()
{
	$codes = array('ab12' => 'AB12', 'AB12' => 'AB12', 'cd34' => 'CD34', '007' => '7');
	$code_of = function ($code) use ($codes) {
		return $codes[$code] ?? null;
	};
	$read = function ($cell, $type, $kind) use ($code_of) {
		return pg_submitted_form_import_values($cell, array('type' => $type, 'multiple' => 0, 'kind' => $kind), $code_of);
	};

	pg_assert_same(array('values' => array('AB12'), 'problem' => ''), $read('ab12', 'pick list', 'reference'), 'another letter case');
	pg_assert_same(array('values' => array('AB12, CD34'), 'problem' => ''), $read('ab12, cd34', 'text box', 'reference'), 'several in a text box');
	pg_assert_same(array('values' => array('AB12', 'CD34'), 'problem' => ''), $read('AB12, cd34', 'check box', 'reference'), 'a check box group');
	pg_assert_same(array('values' => array('7'), 'problem' => ''), $read('007', 'pick list', 'product'), 'zeros before an id');
	pg_assert_same(array('values' => array(), 'problem' => 'choice'), $read('ab12,zz', 'text box', 'reference'), 'one that names nothing');
	pg_assert_same(array('values' => array('007'), 'problem' => ''), $read('007', 'text box', ''), 'a field that names nothing keeps its zeros');
}

function test_submitted_form_import_screen_checks_collection_choices()
{
	$source = submitted_form_import_test_source();

	pg_assert_true(strpos($source, 'pg_submitted_form_import_values(') !== false, 'the screen reads cells through pg_submitted_form_import_values()');
	pg_assert_true(strpos($source, 'pg_submitted_form_import_choice_code(') !== false, 'a reference, product or page is looked up');
}

function test_submitted_form_import_refuses_a_binned_form()
{
	$source = submitted_form_import_test_source();

	pg_assert_true(strpos($source, 'pg_submitted_form_list_options(pg_submitted_form_live_forms(pg_submitted_form_list_custom_forms()))') !== false, 'the picker leaves out forms in the Recycle Bin');
	pg_assert_true(strpos($source, 'pg_submitted_form_add_refusal(') !== false, 'a posted form in the Recycle Bin is refused');
}

function test_submitted_form_import_keeps_an_option_value_with_a_comma()
{
	$group = array('type' => 'check box', 'multiple' => 0, 'kind' => '', 'options' => array('Red, dark', 'Blue', 'Green,light'));

	pg_assert_same(array('Red, dark'), pg_submitted_form_import_values('Red, dark', $group)['values'], 'one option holding a comma');
	pg_assert_same(array('Red, dark', 'Blue'), pg_submitted_form_import_values('Red, dark, Blue', $group)['values'], 'as the export joins two ticked boxes');
	pg_assert_same(array('Blue', 'Green,light'), pg_submitted_form_import_values('Blue, Green,light', $group)['values'], 'an option without a space after its comma');
	pg_assert_same(array('Blue', 'Other'), pg_submitted_form_import_values('Blue, Other', $group)['values'], 'a value of no option is still its own item');

	$list = array('type' => 'pick list', 'multiple' => 1, 'kind' => '', 'options' => array('Ankara, Çankaya', 'İzmir'));
	pg_assert_same(array('İzmir', 'Ankara, Çankaya'), pg_submitted_form_import_values('İzmir, Ankara, Çankaya', $list)['values'], 'a multiple pick list');

	pg_assert_same(array('a, b'), pg_submitted_form_import_values('a, b', array('type' => 'pick list', 'multiple' => 0, 'options' => array()))['values'], 'a single pick list keeps the cell');
}

function test_submitted_form_import_screen_passes_the_options()
{
	pg_assert_true(strpos(submitted_form_import_test_map_source(), "pg_submitted_form_option_values(\$field_id)") !== false, 'the field\'s option values are read');
}

function test_submitted_form_import_stores_a_number_as_the_add_screen_does()
{
	$number = array('type' => 'text box', 'multiple' => 0, 'kind' => 'number');

	pg_assert_same(array('values' => array('12.5'), 'problem' => ''), pg_submitted_form_import_values('12,5', $number), 'a decimal comma');
	pg_assert_same(array('values' => array('0.5'), 'problem' => ''), pg_submitted_form_import_values(' +.5 ', $number), 'a plus sign and a missing zero');
	pg_assert_same(array('values' => array('-3'), 'problem' => ''), pg_submitted_form_import_values("'-3", $number), 'a guarded minus');
	pg_assert_same(array('values' => array(''), 'problem' => ''), pg_submitted_form_import_values('', $number), 'an empty cell');
	pg_assert_same(array('values' => array('1234.50'), 'problem' => ''), pg_submitted_form_import_values('1.234,50', $number), 'a thousands separator');
	pg_assert_same(array('values' => array(), 'problem' => 'number'), pg_submitted_form_import_values('about ten', $number), 'no number');
}

function test_submitted_form_import_reads_a_long_unquoted_cell_as_one_row()
{
	$path = tempnam(sys_get_temp_dir(), 'pgsfi');
	file_put_contents($path, "notes,city\n" . str_repeat('x', 150000) . ",Ankara\nshort,İzmir\n");
	$handle = fopen($path, 'r');

	$rows = array();
	while (($row = pg_submitted_form_import_row($handle, ',')) !== false) {
		$rows[] = $row;
	}

	fclose($handle);
	unlink($path);

	pg_assert_same(3, count($rows), 'header and two records, no row cut in two');
	pg_assert_same(150000, strlen($rows[1][0]), 'the long cell whole');
	pg_assert_same('Ankara', $rows[1][1], 'its next cell on the same row');
}

function test_submitted_form_import_screen_reads_rows_without_a_length_cap()
{
	$source = submitted_form_import_test_source();

	pg_assert_true(strpos($source, 'fgetcsv(') === false, 'the screen reads no row through a capped fgetcsv()');
	pg_assert_true(substr_count($source, 'pg_submitted_form_import_row($handle, $separator)') === 2, 'the header and the records are read with pg_submitted_form_import_row()');
}

function test_submitted_form_import_heading_never_fills_an_information_block()
{
	$info = array('id' => '4', 'name' => 'notice', 'type' => 'information');
	$text = array('id' => '5', 'name' => 'city', 'type' => 'text box');

	pg_assert_same(null, pg_submitted_form_import_field(array($info), 'notice'), 'an information block takes no column');
	pg_assert_same(null, pg_submitted_form_import_field(array(array('id' => '5', 'name' => 'sign', 'type' => 'signature')), 'sign'), 'nor does a signature: the export names its file, which signs nothing');
	pg_assert_same($text, pg_submitted_form_import_field(array($text), 'city'), 'a field does');
	pg_assert_same(null, pg_submitted_form_import_field(array(), 'city'), 'no field of that name');
	pg_assert_true(strpos(submitted_form_import_test_map_source(), 'pg_submitted_form_import_field($matches, $field_name)') !== false, 'the screen picks the field through pg_submitted_form_import_field()');
}

function test_submitted_form_import_heading_with_spaces_names_its_field()
{
	$city = array('id' => '5', 'name' => 'city', 'type' => 'text box');
	$other = array('id' => '6', 'name' => 'City', 'type' => 'text box');

	pg_assert_same($city, pg_submitted_form_import_field(array($other, $city), ' city'), 'a space after the comma of "name, city"');
	pg_assert_same($city, pg_submitted_form_import_field(array($other, $city), "city \t"), 'spaces after it');
	pg_assert_true(strpos(submitted_form_import_test_map_source(), '$field_name = trim((string) $field_name);') !== false, 'the screen looks the field up by the trimmed heading');
}

// Whether a cell of a field of $type brings the line about the date order.
function submitted_form_import_test_two_ways($cell, $type)
{
	$readers = function () use ($type) {
		return pg_submitted_form_import_date_readers(array(0 => $type));
	};

	return pg_import_dates_marks(array(array(array('field'), array($cell))), $readers, array('/')) === array('/');
}

// Which cells the line about the date order is for: a date the field stores
// that is another day with day and month the other way round.
function test_submitted_form_import_knows_a_date_read_two_ways()
{
	foreach (array('05.04.2026', '05/04/2026', ' 5-4-2026 ', '05/04/2026 00:00') as $cell) {
		pg_assert_true(submitted_form_import_test_two_ways($cell, 'date'), $cell . ' is 5 April or 4 May');
	}

	pg_assert_true(submitted_form_import_test_two_ways('05.04.2026 17:05', 'date and time'), 'with its time');

	foreach (array('', '29.10.2026', '10/29/2026', '05.05.2026', '2026-04-05', '2026/04/05', 'soon', '05.04.2026 17:05') as $cell) {
		pg_assert_false(submitted_form_import_test_two_ways($cell, 'date'), '"' . $cell . '" has no second reading a date field stores');
	}

	pg_assert_false(submitted_form_import_test_two_ways('05.04.2026', 'date and time'), 'refused without a time');
	pg_assert_false(submitted_form_import_test_two_ways('17:05', 'time'), 'a time has no order');
	pg_assert_false(submitted_form_import_test_two_ways('05.04.2026', 'text box'), 'a text is stored as written');
}

function test_submitted_form_import_finds_the_date_column_of_the_file()
{
	$readers = function ($headings) {
		$fields = array('visit' => 'date', 'arrival' => 'date and time', 'city' => 'text box');

		return pg_submitted_form_import_date_readers(array_map(function ($heading) use ($fields) {
			return $fields[$heading] ?? '';
		}, $headings));
	};
	$found = function ($rows) use ($readers) {
		return pg_import_dates_marks(array($rows), $readers, array('/')) === array('/');
	};

	pg_assert_true($found(array(array('city', 'visit'), array('Bursa', '2026-04-05'), array('Bursa', '05.04.2026'))), 'a later row counts');
	pg_assert_true($found(array(array('city', 'other', 'arrival'), array('Bursa', '', '05.04.2026 09:00'))), 'a date and time column');
	pg_assert_false($found(array(array('city', 'other'), array('05.04.2026', '05.04.2026'))), 'a date in a text column or a column of no field');
	pg_assert_false($found(array(array('visit'), array('29.10.2026'), array())), 'no date that can be read both ways');
	pg_assert_false($found(array()), 'an empty file');
}

function test_submitted_form_import_screen_says_the_date_order()
{
	$source = submitted_form_import_test_source();

	pg_assert_same(1, substr_count($source, 'pg_import_dates_line()'), 'the line of the other imports, once');
	pg_assert_contains("isset(\$_POST['read_dates'])", $source, 'the screen answers its form before the import');
	pg_assert_same(1, substr_count($source, 'pg_submitted_form_import_map('), 'the import reads the headings with the map');
	pg_assert_same(2, substr_count(submitted_form_import_test_map_source(), 'pg_submitted_form_import_map('), 'and so does the answer');
}

// A Time field keeps hours and minutes: a finish time's seconds were cut
// without a word (01:59:07 came in as 01:59).
function test_submitted_form_import_says_when_seconds_are_left_out()
{
	foreach (array('01:59:07', '1:59:07', ' 17:05:30 ', '5:05:30 PM', '1899-12-30 01:59:07') as $cell) {
		pg_assert_true(pg_submitted_form_import_seconds($cell), $cell);
	}

	foreach (array('', '17:05', '17:05:00', '5:05 PM', '59:07', 'text 1:2', '2026-10-29') as $cell) {
		pg_assert_true(!pg_submitted_form_import_seconds($cell), $cell);
	}

	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/import_submitted_forms.php');
	pg_assert_contains("(\$field['type'] === 'time') && pg_submitted_form_import_seconds(\$shown)", $source, 'the screen names the line');
}
