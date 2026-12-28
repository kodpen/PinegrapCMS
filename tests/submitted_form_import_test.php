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
	pg_assert_true((strpos($source, 'pg_submitted_form_import_row($handle, $separator') !== false) && (strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/list_import_run_records.php'), 'pg_submitted_form_import_row($handle, $separator, count($columns))') !== false), 'the header and the records are read with pg_submitted_form_import_row()');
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
	pg_assert_same(2, substr_count($source, '$liveform->clear_warnings();'), 'what an import warned of is not said on the next visit');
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

function submitted_form_import_test_field($id, $name, $label, $type = 'text box')
{
	return array('id' => (string) $id, 'name' => $name, 'label' => $label, 'type' => $type);
}

// What pg_submitted_form_import_columns() makes of $headings, the database's
// comparison of names done by case alone.
function submitted_form_import_test_columns($headings, $fields, $labels = true, $rows_ids = array())
{
	$named = array();

	foreach ($headings as $key => $heading) {
		$matches = array_values(array_filter($fields, function ($field) use ($heading) {
			return mb_strtolower($field['name'], 'UTF-8') === mb_strtolower($heading, 'UTF-8');
		}));
		$named[$key] = array('heading' => $heading, 'field' => pg_submitted_form_import_field($matches, $heading), 'known' => (bool) $matches);
	}

	$columns = pg_submitted_form_import_columns($named, $fields, function ($field) use ($rows_ids) {
		return in_array($field['id'], $rows_ids, true);
	}, $labels);
	$columns['fields'] = array_map(function ($field) {
		return $field['name'];
	}, $columns['fields']);

	return $columns;
}

function test_submitted_form_import_heading_is_the_label_of_the_form()
{
	foreach (array(
		array('Date of birth', 'Date of birth'),
		array('  DATE  of birth * ', 'Date of birth:'),
		array('Date of birth', "<b>Date</b>&nbsp;of<br>birth&#58; <span class=\"r\">*</span>"),
		array('Fees & dues', 'Fees &amp; dues'),
		array('Doğum tarihi', 'DOĞUM TARİHİ'),
		array('DOGUM TARIHI', 'Doğum tarihi'),
		array('KAPI NO', 'Kapı no'),
		array('Téléphone', "T\u{65}\u{301}l\u{65}\u{301}phone"),
		array('الاسم الكامل', 'الاسم الكامل:'),
		array('الاسم', 'الاِسْم'),
		array('生年月日', '生年月日：'),
		array('メール', 'メール＊'),
		array('Дата рождения', 'ДАТА РОЖДЕНИЯ'),
		array('ΟΝΟΜΑ ΧΡΗΣΤΗΣ', 'Όνομα χρήστης'),
	) as $pair) {
		$fields = array(submitted_form_import_test_field(1, 'other', 'Something else'), submitted_form_import_test_field(2, 'the_field', $pair[1]));
		$columns = submitted_form_import_test_columns(array($pair[0]), $fields);
		pg_assert_same(array(0 => 'the_field'), $columns['fields'], $pair[0] . ' is ' . $pair[1]);
		pg_assert_same(array(trim(preg_replace('/\s+/u', ' ', $pair[0])) . ' (the_field)'), $columns['labels'], 'and the screen says so');
	}
}

// A mark that makes another letter keeps two labels apart, and no text at
// all is no label.
function test_submitted_form_import_label_that_says_something_else()
{
	foreach (array(array('か', 'が'), array('', ''), array('*', ':'), array('Phone 2', 'Phone'), array('Имя', '')) as $pair) {
		$columns = submitted_form_import_test_columns(array($pair[0]), array(submitted_form_import_test_field(1, 'the_field', $pair[1])));
		pg_assert_same(array(), $columns['fields'], '"' . $pair[0] . '" is not "' . $pair[1] . '"');
		pg_assert_same(array($pair[0]), $columns['unknown']);
	}
}

function test_submitted_form_import_name_comes_before_a_label()
{
	$fields = array(
		submitted_form_import_test_field(1, 'phone', 'Mobile'),
		submitted_form_import_test_field(2, 'mobile', 'Phone'),
		submitted_form_import_test_field(3, 'born', 'Date of birth', 'date'),
		submitted_form_import_test_field(4, 'notice', 'Notice', 'information'),
		submitted_form_import_test_field(5, 'about', 'Notice'),
	);

	$columns = submitted_form_import_test_columns(array('Phone', 'Mobile'), $fields);
	pg_assert_same(array('phone', 'mobile'), $columns['fields'], 'each by its name');
	pg_assert_same(array(), $columns['labels']);

	$columns = submitted_form_import_test_columns(array('Date of birth', 'born'), $fields);
	pg_assert_same(array(1 => 'born'), $columns['fields'], 'the column of the name, though it comes later');
	pg_assert_same(array('Date of birth'), $columns['repeated']);

	$columns = submitted_form_import_test_columns(array('Date of birth', 'DATE OF BIRTH'), $fields);
	pg_assert_same(array(0 => 'born'), $columns['fields'], 'the first of two labels');
	pg_assert_same(array('DATE OF BIRTH'), $columns['repeated']);

	$columns = submitted_form_import_test_columns(array('notice'), $fields);
	pg_assert_same(array(), $columns['fields'], 'the name of a block that takes no column is not read as another field\'s label');
	pg_assert_same(array('notice'), $columns['unknown']);

	pg_assert_same(array(), submitted_form_import_test_columns(array('Date of birth'), $fields, false)['fields'], 'a stored name is never read as a label');
}

function test_submitted_form_import_label_of_two_fields_fills_neither()
{
	$fields = array(
		submitted_form_import_test_field(1, 'phone_home', 'Phone'),
		submitted_form_import_test_field(2, 'phone_work', 'Phone:'),
		submitted_form_import_test_field(3, 'olum', 'Ölüm'),
		submitted_form_import_test_field(4, 'olum2', 'Olum'),
	);
	$columns = submitted_form_import_test_columns(array('Phone', 'phone_home', 'Ölüm'), $fields);

	pg_assert_same(array(1 => 'phone_home', 2 => 'olum'), $columns['fields'], 'a label written exactly is the one meant');
	pg_assert_same(array('Phone (phone_home, phone_work)'), $columns['double']);
	pg_assert_same(array('olum', 'olum2'), array_column(pg_submitted_form_import_by_label($fields, 'olüm'), 'name'), 'no label is written so');
}

function test_submitted_form_import_rows_field_by_its_label()
{
	$columns = submitted_form_import_test_columns(array('Guests', 'Name'), array(submitted_form_import_test_field(1, 'guest_rows', 'Guests'), submitted_form_import_test_field(2, 'n', 'Name')), true, array('1'));

	pg_assert_same(array(1 => 'n'), $columns['fields']);
	pg_assert_same(array('Guests'), $columns['rows']);
}

// An exported file's headings are names: neither its record columns nor the
// column of a field renamed since goes into the field labelled so. A value
// put back is asked for by the stored name.
function test_submitted_form_import_reads_no_label_where_the_heading_is_a_stored_name()
{
	$map = submitted_form_import_test_map_source();

	pg_assert_contains('$labels && !$fixed_columns', $map);
	pg_assert_contains("array(\$field['name']), array(), false)", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/record_import.php'));
}

function test_submitted_form_import_notes_name_each_heading_left_out()
{
	$map = array('fields' => array(array('id' => 1)), 'unknown' => array('Colour', ' '), 'double' => array('Phone (a, b)'), 'repeated' => array('City'), 'rows' => array('Guests'), 'labels' => array());
	$notes = pg_submitted_form_import_notes($map);

	pg_assert_same(4, count($notes));

	foreach (array('Colour', 'Phone (a, b)', 'City', 'Guests') as $index => $heading) {
		pg_assert_true(substr($notes[$index], -strlen(': ' . $heading)) === ': ' . $heading, $notes[$index]);
	}

	pg_assert_same(array(), pg_submitted_form_import_notes(array('fields' => array(), 'unknown' => array(''))), 'a column without a heading is not named');
}

function test_submitted_form_import_tells_the_columns_before_the_import()
{
	$fields = array(submitted_form_import_test_field(1, 'date_of_birth', '<b>Date of birth</b>*'));
	$fits = array('fields' => array(array('id' => 1)), 'unknown' => array(), 'double' => array(), 'repeated' => array(), 'rows' => array(), 'labels' => array('Date of birth (date_of_birth)'));
	$none = array('fields' => array(), 'unknown' => array('<i>Colour</i>'), 'labels' => array()) + $fits;

	$calm = pg_submitted_form_import_columns_html(array(array('name' => '', 'records' => 1234, 'map' => $fits)), $fields);
	pg_assert_contains('theme-primary', $calm);
	pg_assert_contains(pg_format_number(1234, 0) . ' record(s)', $calm);
	pg_assert_contains('Date of birth (date_of_birth)', $calm);
	pg_assert_false(strpos($calm, 'theme-warning'));

	$bad = pg_submitted_form_import_columns_html(array(array('name' => '', 'records' => 3, 'map' => $none)), $fields);
	pg_assert_contains('theme-warning', $bad);
	pg_assert_contains('&lt;i&gt;Colour&lt;/i&gt;', $bad);
	pg_assert_contains('date_of_birth', $bad, 'an example of a name');
	pg_assert_contains('Date of birth', $bad, 'and of its label');

	$sheets = pg_submitted_form_import_columns_html(array(array('name' => 'A & B', 'records' => 3, 'map' => $fits), array('name' => 'Old', 'records' => 0, 'map' => $fits)), $fields);
	pg_assert_contains('A &amp; B', $sheets, 'the sheets of a workbook by name');
	pg_assert_same('', pg_submitted_form_import_columns_html(array(), $fields), 'a file that cannot be read says so when it is sent');
}

// One reading of the file answers both questions.
function test_submitted_form_import_counts_the_records_of_the_file()
{
	$path = tempnam(sys_get_temp_dir(), 'pgsfi');
	file_put_contents($path, "\xEF\xBB\xBFname;born\r\n\"C:\\\";05.04.2026\r\n;\r\n\r\n\"two\r\nlines\";06.04.2026\r\nlast;\r\n");
	$told = pg_import_dates_told(pg_import_dates_tables($path, 'club.csv', 'pg_submitted_form_import_row'), function ($headings) {
		return pg_submitted_form_import_date_readers(array(1 => 'date'));
	}, array('/'));
	unlink($path);

	pg_assert_same(array('/'), $told['marks'], 'the dates of the row after the backslash are read');
	pg_assert_same(array(array('name' => '', 'headings' => array('name', 'born'), 'records' => 3)), $told['tables'], 'blank lines are no records');
}

// A line of cells as a spreadsheet writes them: a quote doubled, nothing else.
function submitted_form_import_test_plain_line($cells, $end = "\n", $quote_all = true)
{
	return implode(',', array_map(function ($cell) use ($quote_all) {
		return ($quote_all || preg_match('/[",\r\n]/', $cell)) ? '"' . str_replace('"', '""', $cell) . '"' : $cell;
	}, $cells)) . $end;
}

// The files of a spreadsheet, of the export before pg_csv_export_line() and
// after it: every cell as it was written, whatever stands beside a quote.
function test_submitted_form_import_reads_a_backslash_as_written()
{
	// A line break right beside a backslash and a quote can end a row in both
	// ways of writing; no reader can tell those apart.
	$pieces = array('\\', '\\', '"', '"', ',', "x\ny", 'a', 'ş', ' b', '\\"', '\\\\');
	$rows = array(array('C:\\dir\\', 'next', 'last'), array('say \\"hi\\"', '{"a":"b\\"c"}', 'x\\'), array('a, b\\', '', 'c'), array('<p title=\\"a\\">1, 2</p>', "two\nlines\\", '\\'));
	mt_srand(20461);

	for ($i = 0; $i < 1500; $i++) {
		$row = array('r' . $i);

		for ($c = 0; $c < 3; $c++) {
			$cell = '';

			for ($n = mt_rand(0, 6); $n > 0; $n--) {
				$cell .= $pieces[mt_rand(0, count($pieces) - 1)];
			}

			$row[] = 'v' . $cell;
		}

		$rows[] = $row;
	}

	$writers = array(
		'Excel' => function ($row) { return submitted_form_import_test_plain_line($row, "\r\n", false); },
		'LibreOffice, every text quoted' => 'submitted_form_import_test_plain_line',
		'the export' => function ($row) { return pg_sheet_import_csv_line($row, ','); },
	);

	foreach ($writers as $name => $writer) {
		$handle = fopen('php://temp', 'w+');
		fwrite($handle, implode('', array_map($writer, $rows)));
		rewind($handle);
		$wrong = array();

		foreach ($rows as $row) {
			$read = pg_submitted_form_import_row($handle, ',', count($row));

			if ($read !== $row) {
				$wrong[] = array($row, $read);
				break;
			}
		}

		pg_assert_same(array(), $wrong, $name);
		pg_assert_same(false, pg_submitted_form_import_row($handle, ','), $name . ': the end of the file');
		fclose($handle);
	}
}

// The text typed beside "Other" is one answer however many commas it holds.
function test_submitted_form_import_keeps_an_other_answer_with_a_comma()
{
	$rules = json_encode(array('other' => array('label' => 'Something else', 'earlier' => array('Other'))));
	$group = array('type' => 'check box', 'multiple' => 0, 'kind' => '', 'options' => array('Blue', 'Red, dark'), 'labels' => array('Blue' => 'Blue', 'Red, dark' => 'Red, dark'), 'rules' => $rules);
	$values = function ($cell, $field) {
		return pg_submitted_form_import_values($cell, $field)['values'];
	};

	pg_assert_same(array('Blue', 'Something else: pink, green'), $values('Blue, Something else: pink, green', $group), 'the last answer');
	pg_assert_same(array('Something else: pink, green'), $values('Something else: pink, green', $group), 'the only answer');
	pg_assert_same(array('Other: pink, green', 'Red, dark', 'Blue'), $values('Other: pink, green, Red, dark, Blue', $group), 'the text the option had before, and the options after it');
	pg_assert_same(array('Something else: pink, green', 'Blue'), $values('Something else: pink, green, blue', $group), 'an option in another letter case ends it');
	pg_assert_same(array('Something else', 'Blue'), $values('Something else, Blue', $group), 'no text typed');
	pg_assert_same(array('Blue', 'Something else: pink', 'green'), $values('Blue, Something else: pink, green', array('rules' => '') + $group), 'a field without the option');

	pg_assert_true(strpos(submitted_form_import_test_source(), "'rules' => \$field['rules']") !== false, 'the screen hands the rules on');
}
