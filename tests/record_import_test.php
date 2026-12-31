<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Correcting existing records from a second file
 * (includes/fn/record_import.php): how a line finds its record, what a cell
 * changes, the restore file read back, and what a run does in which order.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_import.php');
require_once(__DIR__ . '/helpers/php_run.php');

function record_import_test_field($type, $more = array())
{
	return $more + array('id' => 1, 'name' => 'field', 'label' => 'Field', 'type' => $type, 'wysiwyg' => 0, 'multiple' => 0, 'kind' => '', 'options' => array());
}

function record_import_test_cell($cell, $field, $stored, $empty = false)
{
	$read = pg_record_import_cell($cell, $field, $stored, $empty);

	return ($read['state'] === 'new') ? $read['values'] : $read['state'];
}

// A code in another letter case is the stored one, or is written as its
// record has it.
function test_record_import_reads_a_code_as_its_record_has_it()
{
	$field = record_import_test_field('text box', array('kind' => 'reference'));
	$code_of = function ($code) {
		return in_array(strtoupper($code), array('AB12', 'CD34'), true) ? strtoupper($code) : $code;
	};

	pg_assert_same('same', pg_record_import_cell('ab12', $field, array('AB12'), false, $code_of)['state'], 'the stored one');
	pg_assert_same(array('CD34'), pg_record_import_cell('cd34', $field, array('AB12'), false, $code_of)['values'], 'another one');
	pg_assert_same(array('AB12'), pg_record_import_cell('AB12', $field, array('ab12'), false, $code_of)['values'], 'one stored in the wrong case is put right');
	pg_assert_same(array('zz'), pg_record_import_cell('zz', $field, array('AB12'), false, $code_of)['values'], 'one that names nothing goes on to the check');
}

// The body of one function of the module.
function record_import_test_source($name)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/record_import.php');
	$start = (int) strpos($source, 'function ' . $name . '(');

	return substr($source, $start, (int) strpos($source, "\n}\n", $start) - $start);
}

function test_record_import_key_finds_the_record_whatever_the_case_and_spaces()
{
	$text = record_import_test_field('text box');

	pg_assert_same(pg_record_import_key('Ab12', $text), pg_record_import_key("\xC2\xA0 aB12 ", $text), 'case and the spaces around it');
	pg_assert_true(pg_record_import_key('012', $text) !== pg_record_import_key('12', $text), 'zeros in front are part of a number that names');
	pg_assert_same(pg_record_import_key('+90', $text), pg_record_import_key("'+90", $text), 'the formula guard of an export');
	pg_assert_same(pg_record_import_key('2026-02-01', record_import_test_field('date')), pg_record_import_key('2026/2/1', record_import_test_field('date')), 'a day in two spellings');
	pg_assert_same('12.5', pg_record_import_key('12.50', record_import_test_field('text box', array('kind' => 'number'))), 'a number');
	pg_assert_same('', pg_record_import_key("  \t", $text), 'spaces alone name nothing');
}

function test_record_import_key_fields()
{
	foreach (array('text box', 'email address', 'pick list', 'radio button', 'date') as $type) {
		pg_assert_true(pg_record_import_key_ok(record_import_test_field($type)), $type);
	}

	foreach (array('check box', 'text area', 'file upload', 'signature', 'information') as $type) {
		pg_assert_true(!pg_record_import_key_ok(record_import_test_field($type)), $type);
	}

	pg_assert_true(!pg_record_import_key_ok(record_import_test_field('pick list', array('multiple' => 1))), 'a list of several');
	pg_assert_true(!pg_record_import_key_ok(record_import_test_field('text box', array('kind' => 'rows'))), 'a rows field');
}

function test_record_import_key_labels_are_told_apart()
{
	pg_assert_same(array(3 => 'Date of birth', 5 => 'Phone (home)', 6 => 'Phone (work)', 7 => 'code'), pg_record_import_key_labels(array(
		3 => array('name' => 'born', 'label' => '<b>Date of birth</b>: *'),
		5 => array('name' => 'home', 'label' => 'Phone'),
		6 => array('name' => 'work', 'label' => 'Phone:'),
		7 => array('name' => 'code', 'label' => ''),
	)));
}

function test_record_import_code_column()
{
	pg_assert_same(1, pg_record_import_code_column(pg_submitted_form_export_columns()), 'the export');
	pg_assert_same(2, pg_record_import_code_column(array('bib', 'time', ' Reference_Code ')), 'a hand-made file');
	pg_assert_same(null, pg_record_import_code_column(array('bib', 'time')), 'none');
}

function test_record_import_plain_number()
{
	foreach (array('12.50' => '12.5', '12.0' => '12', '-0.0' => '0', '007' => '7', '100' => '100', '-1.20' => '-1.2', '0' => '0', 'abc' => 'abc') as $number => $plain) {
		pg_assert_same($plain, pg_record_import_plain_number((string) $number), (string) $number);
	}
}

function test_record_import_cell_that_says_the_same_changes_nothing()
{
	pg_assert_same('same', record_import_test_cell('Ada ', record_import_test_field('text box'), array('Ada')), 'spaces around it');
	pg_assert_same('same', record_import_test_cell("a\r\nb", record_import_test_field('text area'), array("a\nb")), 'the other line break');
	pg_assert_same('same', record_import_test_cell('12.5', record_import_test_field('text box', array('kind' => 'number')), array('12.50')), 'a workbook drops the last zero');
	pg_assert_same('same', record_import_test_cell('M, S', record_import_test_field('check box', array('options' => array('S', 'M'))), array('S', 'M')), 'ticked boxes in another order');
	pg_assert_same('same', record_import_test_cell('next week', record_import_test_field('date'), array('next week')), 'an answer older than the field is a date');
	pg_assert_same('same', record_import_test_cell("'=x", record_import_test_field('text box'), array("'=x")), 'a text that begins as a guard');
	pg_assert_same('same', record_import_test_cell('yes, please', record_import_test_field('check box'), array('yes, please')), 'a lone box with a comma');
}

function test_record_import_empty_cell_empties_only_when_asked()
{
	$text = record_import_test_field('text box');

	pg_assert_same('same', record_import_test_cell(' ', $text, array('Ada')));
	pg_assert_same(array(''), record_import_test_cell(' ', $text, array('Ada'), true));
	pg_assert_same('same', record_import_test_cell('', $text, array(), true), 'empty already');
}

function test_record_import_refused_cell_names_the_field_and_the_value()
{
	$read = pg_record_import_cell('31.31.2020', record_import_test_field('date', array('label' => 'Born')), array('1990-01-01'), false);

	pg_assert_same('refused', $read['state']);
	pg_assert_true((strpos($read['reason'], 'Born') !== false) && (strpos($read['reason'], '31.31.2020') !== false), $read['reason']);
	pg_assert_same('refused', record_import_test_cell('soon', record_import_test_field('text box', array('kind' => 'number')), array('1')));
}

// Every stored answer goes out into a restore file, is read back as any
// other file and says what is stored again, on sites of both date orders.
function test_record_import_restore_file_reads_back()
{
	foreach (array('month_day', 'day_month') as $format) {
		$answer = pg_test_php_run('define("DATE_FORMAT", ' . var_export($format, true) . '); define("PATH", "/");
			require $pg_dir . "/functions.php";
			require_once $pg_dir . "/includes/fn/record_import.php";
			$stored = array(
				array("text box", array("001")),
				array("text box", array("=1+1")),
				array("text box", array("+90 532")),
				array("text box", array("a, \"b\"; c\\\\\"d\\\\")),
				array("text area", array("one\ntwo, \"x\"\n\nthree\\\\")),
				array("text area", array("<p title=\"a\">1, 2</p>"), array("wysiwyg" => 1)),
				array("date", array("1990-02-03")),
				array("date and time", array("2026-10-26 17:05")),
				array("time", array("00:09")),
				array("text box", array("1234.5"), array("kind" => "number")),
				array("text box", array("1.250"), array("kind" => "number")),
				array("check box", array("S", "Red, dark"), array("options" => array("S", "M", "Red, dark"))),
				array("pick list", array("A,B"), array("options" => array("A,B"))),
				array("text box", array("")),
				array("date", array()),
			);
			$fields = $was = array();
			foreach ($stored as $i => $one) {
				$fields[$i + 1] = ($one[2] ?? array()) + array("id" => $i + 1, "name" => "f" . $i, "label" => "", "type" => $one[0], "wysiwyg" => 0, "multiple" => 0, "kind" => "", "options" => array());
				$was[$i + 1] = array("was" => array_map(function ($data) { return array($data, "standard", 0); }, $one[1]));
			}
			$record = array("reference_code" => "ABCDEFGHIJ", "complete" => 1, "address_name" => "x", "submitted_timestamp" => 1, "last_modified_timestamp" => 1, "quiz_score" => 0, "values" => array());
			$path = tempnam(sys_get_temp_dir(), "pgri");
			$heads = array_merge(pg_submitted_form_export_columns(), array("quiz_score"), array_column($fields, "name"));
			file_put_contents($path, "\xEF\xBB\xBF" . pg_sheet_import_csv_line($heads, ",") . pg_record_import_restore_line("Race", $fields, $record, $was));
			$handle = pg_csv_open($path);
			$separator = pg_csv_read_separator($handle);
			$columns = pg_csv_row_read($handle, $separator);
			$row = pg_csv_row_read($handle, $separator);
			$out = array("fixed" => pg_submitted_form_import_fixed_columns($columns), "code" => $row[pg_record_import_code_column($columns)], "end" => pg_csv_row_read($handle, $separator), "wrong" => array());
			unlink($path);
			foreach (array_values($fields) as $i => $field) {
				$cell = $row[13 + $i];
				$other = in_array($field["type"], array("date", "date and time", "time"), true) ? "2001-01-01" : "9";
				$read = pg_record_import_cell($cell, $field, array($other), true);
				$back = array_map(function ($value) use ($field) { return (string) prepare_form_data_for_input($value, $field["type"]); }, $read["values"]);
				if (($read["state"] !== "new") || ($back !== ($stored[$i][1] ?: array("")))) $out["wrong"][] = array($stored[$i], $cell, $read);
				if (pg_record_import_cell($cell, $field, $stored[$i][1], true)["state"] !== "same") $out["wrong"][] = array("not the same", $stored[$i]);
			}
			echo json_encode($out);');

		if ($answer === null) {
			return;
		}

		pg_assert_same(array('fixed' => 13, 'code' => 'ABCDEFGHIJ', 'end' => false, 'wrong' => array()), $answer, $format);
	}
}

// A new line is the record the file names: the value that names it is one of
// its answers, for a record that is there it is not.
function test_record_import_new_line_keeps_the_value_that_names_it()
{
	$fields = array(
		5 => record_import_test_field('text box', array('id' => 5, 'name' => 'title', 'label' => 'Title', 'rss_field' => 'title')),
		6 => record_import_test_field('text box', array('id' => 6, 'name' => 'summary', 'label' => 'Summary', 'rss_field' => '')),
	);
	$context = array('form' => array('page_id' => 1, 'pretty' => false), 'fields' => $fields, 'mapped' => array(6 => 'summary'), 'named_by' => array(5 => 'title'), 'status_key' => false, 'empty' => false, 'add_new' => true);
	$item = array('id' => 0, 'reason' => '', 'row' => array('title' => 'Lentil Soup', 'summary' => 'Warm'));

	pg_assert_same(array('new', array('values' => array(5 => array('Lentil Soup'), 6 => array('Warm')), 'complete' => 1)), pg_record_import_plan_line($context, $item, null));

	$record = array('id' => 9, 'page_id' => 1, 'complete' => 1, 'reference_code' => 'ABC', 'hash' => 'h', 'values' => array(5 => array(array('LENTIL SOUP', 'standard', 0)), 6 => array(array('Cold', 'standard', 0))));
	list($kind, $entry) = pg_record_import_plan_line($context, array('id' => 9) + $item, $record);

	pg_assert_same('change', $kind);
	pg_assert_same(array(6), array_keys($entry['fields']), 'the value that names a record is not corrected');
}

function test_record_import_token_never_leaves_its_folder()
{
	pg_assert_same('', pg_record_import_path('../../config', 'php'));
	pg_assert_same('', pg_record_import_path(array('a'), 'json'));
	pg_assert_same('', pg_record_import_path(str_repeat('a', 32) . "\n", 'json'));
	pg_assert_true(strpos(pg_record_import_path(str_repeat('a', 32), 'csv'), '/data/record_imports/' . str_repeat('a', 32) . '.csv') !== false);
	pg_assert_same(null, pg_record_import_state_read('nothing'));
}

function test_record_import_progress()
{
	$state = array('status' => 'writing', 'add_new' => false, 'hashes' => array('x'), 'counts' => array('change' => 5, 'new' => 3, 'same' => 1, 'left' => 2), 'done' => array('changed' => 2, 'added' => 0, 'skipped' => 1));

	pg_assert_same(array('done' => false, 'position' => 3, 'total' => 5, 'restore' => true, 'changed' => 2, 'added' => 0, 'skipped' => 1), pg_record_import_progress($state));

	$state['add_new'] = true;
	pg_assert_same(8, pg_record_import_progress($state)['total'], 'new lines count once they are added');
}

// Nothing is written before the restore file stands, and a run that is done
// writes nothing again.
function test_record_import_order_of_a_run()
{
	$part = record_import_test_source('pg_record_import_write_part');
	$restore = strpos($part, 'pg_record_import_restore_make(');
	$refused = strpos($part, 'The restore file could not be made, so nothing was changed.');
	$write = strpos($part, 'pg_record_import_write_record(');

	pg_assert_true(($restore !== false) && ($restore < $refused) && ($refused < $write));
	pg_assert_true(strpos($part, "if (\$state['status'] === 'writing') {") < $write);
	pg_assert_true(strpos($part, 'pg_record_import_state_write($token, $state)') < strpos($part, 'pg_record_import_write_new('), 'the place is kept before a line is added');
}

// What a save of Edit Submitted Form does besides the answers.
function test_record_import_write_does_what_the_edit_screen_does()
{
	$write = record_import_test_source('pg_record_import_write_locked');
	$last = 0;

	foreach (array('pg_record_import_may(', "\$record['hash'] !== \$entry['hash']", 'pg_record_import_written(', 'pg_record_import_check(', 'pg_record_revision_before(', 'pg_submitted_form_save_value(', 'last_modified_user_id', 'update_submitted_form_address_name(', 'pg_page_cache_mark_dirty(', 'pg_record_revision_after(', 'log_activity(', 'pg_tr_records_saved(') as $step) {
		$at = strpos($write, $step);
		pg_assert_true(($at !== false) && ($at > $last), $step);
		$last = (int) $at;
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/record_import.php');
	pg_assert_true(strpos($source, 'DELETE FROM forms') === false, 'no record is deleted');
	pg_assert_true(strpos($source, 'pg_send_custom_form_notifications') === false, 'no e-mail is sent');
	pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/job.php'), 'pg_record_import_sweep()') !== false, 'the kept files end');
}

// One reading of the form for a part: each record on its own would read the
// whole form again, and the texts of all of a part go out together.
function test_record_import_texts_go_to_the_languages_once_a_part()
{
	$part = record_import_test_source('pg_record_import_write_part');

	pg_assert_same(1, substr_count($part, 'pg_tr_records_saved('), 'once a part');
	pg_assert_true(strpos($part, 'pg_tr_records_saved(') > strpos($part, 'fclose($plan)'), 'after its last line');

	foreach (array('pg_record_import_write_locked' => "pg_tr_records_saved(\$record['page_id'], \$user_id, false)", 'pg_record_import_write_new' => "pg_tr_records_saved(\$form['page_id'], (int) \$user['id'], false)") as $name => $call) {
		pg_assert_contains($call, record_import_test_source($name), $name . ': the pictures alone');
	}
}

// A line that adds a record, cut off at any place: its reference code is kept
// before the record is made, so the record is found again.
function test_record_import_new_line_is_added_once_and_whole()
{
	$part = record_import_test_source('pg_record_import_write_part');
	$kept = strpos($part, "array('offset' => \$before) + \$state");
	$made = strpos($part, "pg_record_import_write_new(\$user, \$form, \$fields, \$entry, \$state['adding'])");
	pg_assert_true(($kept !== false) && ($made !== false) && ($kept < $made), 'the code is kept with the line still to come');

	$create = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');
	pg_assert_true(strpos($create, "WHERE reference_code = '\" . e(\$begun_code)") < strpos($create, 'DELETE FROM form_data WHERE form_id = ?'), 'one cut off in its write is written to its end');
}

// A correction given up keeps a restore file of the lines that are done.
function test_record_import_given_up_restores_what_was_done()
{
	pg_assert_contains("ftell(\$plan) < \$state['offset']", record_import_test_source('pg_record_import_restore_make'));
	pg_assert_contains("\$state['given_up'] && !pg_record_import_begun(\$state, \$fields, \$entry)", record_import_test_source('pg_record_import_write_part'), 'only a line cut off in its write is finished');

	$fields = array(5 => array('id' => 5, 'type' => 'text box', 'kind' => '', 'multiple' => 0, 'wysiwyg' => 0));
	$entry = array('kind' => 'change', 'id' => 9, 'fields' => array(5 => array('was' => array(array('old', 'standard', 0)), 'now' => array('new'))));
	pg_assert_true(pg_record_import_written(array('values' => array(5 => array(array('new', 'standard', 0)))), $fields, $entry, false));
	pg_assert_false(pg_record_import_written(array('values' => array(5 => array(array('old', 'standard', 0)))), $fields, $entry, false));
}

// An answer behind the field's "Other" is one the form itself takes.
function test_record_import_takes_an_other_answer()
{
	$field = record_import_test_field('check box', array(
		'required' => 0, 'rss_field' => '', 'options' => array('Blue', 'Red'), 'labels' => array('Blue' => 'Blue', 'Red' => 'Red'),
		'rules' => json_encode(array('other' => array('label' => 'Other')))));
	$refusal = function ($field, $values) {
		return pg_record_import_check(array('page_id' => 0, 'pretty' => false), array(1 => $field), array('id' => 0, 'values' => array()), array(1 => $values), false)[0];
	};

	pg_assert_same(array('Blue', 'Other: pink, green'), record_import_test_cell('Blue, Other: pink, green', $field, array('Blue')));
	pg_assert_same('', $refusal($field, array('Blue', 'Other: pink, green')), 'a typed answer');
	pg_assert_same('', $refusal(array('type' => 'radio button') + $field, array('Other: pink')), 'of a radio group');
	pg_assert_true($refusal($field, array('Blue', 'Pink')) !== '', 'an answer behind nothing');
	pg_assert_true($refusal(array('rules' => '') + $field, array('Other: pink')) !== '', 'a field without the option');
}
