<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Import Contacts reading an export that went through a
 * spreadsheet: a phone number shortened to 9,05321E+11 is left empty and
 * named, a row with nothing else makes no contact, and the export's own
 * mail_status column is not called unknown.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_import.php');

function contact_import_shortened_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_contact_import_leaves_a_shortened_number_empty()
{
	$columns = array('business_phone', 'business_fax', 'home_phone', 'home_fax', 'mobile_phone', 'business_zip_code', 'home_zip_code', 'member_id', 'affiliate_code');

	foreach ($columns as $column) {
		foreach (array('9,05321E+11', '9.05321E+11', ' 9E+11 ') as $cell) {
			$read = pg_contact_import_value($column, $cell, 50, 'Cep Telefonu');
			pg_assert_same('', $read['value'], $column . ' does not store ' . $cell);
			pg_assert_contains(trim($cell), $read['problem'], $column . ' names the number');
			pg_assert_contains('Cep Telefonu', $read['problem'], $column . ' names the heading');
		}
	}
}

function test_contact_import_keeps_every_other_cell()
{
	foreach (array('+905321112233', '905321112233', '0212 111 22 33', '') as $phone) {
		pg_assert_same(array('value' => $phone, 'problem' => ''), pg_contact_import_value('mobile_phone', $phone, 50, 'Phone'), '"' . $phone . '" is stored');
	}

	pg_assert_same(array('value' => '9E+11', 'problem' => ''), pg_contact_import_value('description', '9E+11', 0, 'Note'), 'a text column keeps it');
	pg_assert_same(array('value' => '9E+11', 'problem' => ''), pg_contact_import_value('company', '9E+11', 50, 'Company'), 'a company may be called so');
}

function test_contact_import_makes_no_contact_of_a_shortened_number_alone()
{
	$columns = array(0 => 'first_name', 1 => 'mobile_phone', 2 => 'opt_in');

	pg_assert_true(pg_contact_import_row_empty(array('', '9,05321E+11', '1'), $columns), 'nothing is left to store');
	pg_assert_false(pg_contact_import_row_empty(array('Ada', '9,05321E+11', '1'), $columns), 'the name is a contact');
	pg_assert_false(pg_contact_import_row_empty(array('', '905321112233', '1'), $columns), 'a whole number is a contact');

	$headings = array(0 => 'Ad', 1 => ' Cep Telefonu ', 2 => 'opt_in');
	$problems = pg_contact_import_shortened_problems(array('', '9,05321E+11', '1'), $columns, $headings);
	pg_assert_same(1, count($problems), 'one problem for the one number');
	pg_assert_same(pg_contact_import_value('mobile_phone', '9,05321E+11', 50, 'Cep Telefonu')['problem'], $problems[0], 'worded as in a row that is stored');
	pg_assert_same(array(), pg_contact_import_shortened_problems(array('Ada'), $columns, $headings), 'a short row has none');

	$source = contact_import_shortened_source('import_contacts.php');
	$named = strpos($source, 'pg_contact_import_shortened_problems($row, $column_names, $columns)');
	pg_assert_true($named !== false, 'the screen names the number of a row it leaves out');
	pg_assert_true($named > strpos($source, 'if (pg_contact_import_row_empty($row, $column_names)) {'), 'where the row is left out');
}

// Every heading the export writes is one the import reads or one it knows as
// the export's own, so a file exported here never warns about a column.
function test_contact_import_knows_every_heading_of_the_export()
{
	preg_match('/^function convert_column_name\(.*?^\}/ms', contact_import_shortened_source('import_contacts.php'), $match);
	eval(str_replace('function convert_column_name(', 'function contact_import_shortened_heading(', $match[0]));

	$export = contact_import_shortened_source('view_contacts.php');
	preg_match("/print '(first_name,[a-z0-9_,]+)' \. \\\$output_affiliate_headings \. '([a-z0-9_,]+)'/", $export, $line);
	preg_match("/output_affiliate_headings = '(,[a-z0-9_,]+)'/", $export, $affiliate);
	$headings = explode(',', ($line[1] ?? '') . ($affiliate[1] ?? '') . ($line[2] ?? ''));
	pg_assert_true(count($headings) > 35, 'the export headings were read');
	pg_assert_true(in_array('mail_status', $headings, true), 'mail_status is among them');

	foreach ($headings as $heading) {
		pg_assert_true((contact_import_shortened_heading($heading) !== false) || pg_contact_import_export_only($heading), $heading . ' is known');
	}

	pg_assert_true(pg_contact_import_export_only(' Mail_Status '), 'however it is cased');
	pg_assert_false(pg_contact_import_export_only('Status'), 'another heading is still named');
	pg_assert_false(pg_contact_import_export_only(''), 'an empty one too');
	pg_assert_contains('($value === FALSE) && !pg_contact_import_export_only($columns[$key])', contact_import_shortened_source('import_contacts.php'), 'the screen asks');
}

function test_contact_import_help_says_to_format_numbers_as_text()
{
	pg_assert_contains("lang('Spreadsheets drop the first zeros of a number and shorten long ones.", contact_import_shortened_source('import_contacts.php'), 'the help under the file box');
}
