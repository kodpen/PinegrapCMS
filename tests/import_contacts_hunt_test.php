<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults met importing real files on Import Contacts
 * (import_contacts.php, includes/fn/contact_import.php): a second press
 * while a file runs, the address read as it is stored, the export read back,
 * commission rates, rows and files with nothing in them, and what the
 * result says about opted-out addresses and line numbers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/contact_import.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_import.php');
}

function import_contacts_hunt_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_contacts.php');
}

// A file of thousands of rows runs longer than the window guard's 3 seconds;
// a press after them sent it again and made every contact twice.
function test_import_contacts_sends_once()
{
	$source = import_contacts_hunt_source();

	pg_assert_contains('<form id="import_contacts_form" name="form" action="import_contacts.php"', $source, 'the form has an id');
	pg_assert_contains('id="import_contacts_status" role="status" aria-live="polite"', $source, 'a status line is there');
	pg_assert_contains('window.addEventListener("submit", function (event) {', $source, 'the listener sits on window');
	pg_assert_contains('if (import_contacts_sent) { event.preventDefault(); return; }', $source, 'a later submit is cancelled');
	pg_assert_contains('if (event.defaultPrevented) { return; }', $source, 'a submit another check refused does not count');
	pg_assert_contains('window.addEventListener("pageshow", function (event) {', $source, 'a restored page resets it');
	pg_assert_contains('form.setAttribute("aria-busy", "true");', $source, 'the form is busy while the import runs');
	pg_assert_contains("escape_javascript(lang('Importing…'))", $source, 'the status line says the import is running');
}

// The address was compared as the cell held it and stored as
// pg_import_contact_value() read it, so an opted-out address behind the
// export's apostrophe was stored again as opted in.
function test_import_contacts_reads_the_address_as_it_is_stored()
{
	pg_assert_true(function_exists('pg_contact_import_email'), 'one reader for the address');

	if (!function_exists('pg_contact_import_email')) {
		return;
	}

	pg_assert_same(array('value' => '+a@example.com', 'problem' => ''), pg_contact_import_email(" '+a@example.com ", 100), 'the export guard and the spaces are gone');
	pg_assert_same(array('value' => "o'neil@example.com", 'problem' => ''), pg_contact_import_email("o'neil@example.com", 100), 'an apostrophe of the address stays');
	pg_assert_same(array('value' => '', 'problem' => ''), pg_contact_import_email('  ', 100), 'an empty cell is no problem');

	$bad = pg_contact_import_email('not-an-address', 100);
	pg_assert_same('', $bad['value'], 'an invalid address is not stored');
	pg_assert_contains('not-an-address', $bad['problem'], 'and is named');

	$source = import_contacts_hunt_source();
	$read = strpos($source, "\$row[\$email_address_key] = \$email_address['value'];");
	pg_assert_true($read !== false, 'the row carries the read address');
	pg_assert_true($read < strpos($source, "case 'import_all_contacts':"), 'before either mode compares or stores it');
	pg_assert_false(strpos($source, 'validate_email_address(') !== false, 'no second reading in the screen');
}

// An address longer than its column was cut and stored as another address.
function test_import_contacts_refuses_an_address_longer_than_the_column()
{
	if (!function_exists('pg_contact_import_email')) {
		pg_assert_true(false, 'pg_contact_import_email() is missing');
		return;
	}

	$long = str_repeat('a', 90) . '@example.com';
	$read = pg_contact_import_email($long, 100);
	pg_assert_same('', $read['value'], 'a cut address is another address');
	pg_assert_contains('100', $read['problem'], 'the limit is named');
	pg_assert_same($long, pg_contact_import_email($long, 102)['value'], 'an address that fits is kept');
	pg_assert_same($long, pg_contact_import_email($long, 0)['value'], 'no known length, no limit');
	pg_assert_contains("'<span class=\"text-break\">' . implode('<br>', array_map('h', pg_csv_problem_list(", import_contacts_hunt_source(), 'the named address breaks on a phone');
}

// The contacts export doubles every quote and leaves a backslash alone. Read
// with a backslash escape, a cell ending in one swallowed the cells after it.
function test_import_contacts_reads_a_backslash_as_text()
{
	pg_assert_true(function_exists('pg_contact_import_csv_escape'), 'the escape is chosen by the file');

	if (!function_exists('pg_contact_import_csv_escape')) {
		return;
	}

	// Not a file PHP received by upload: the CSV a workbook was turned into.
	pg_assert_same('\\', pg_contact_import_csv_escape(__FILE__), 'the converted sheet is written for the backslash reader');
	pg_assert_same(pg_csv_escape_char(), pg_contact_import_csv_escape(__FILE__, function () { return true; }), 'an uploaded CSV is read as the export writes it');

	if (PHP_VERSION_ID >= 70400) {
		$cells = array('C:\\x\\', 'say \\"hi\\"', 'a@example.com');
		$line = implode(',', array_map(function ($cell) { return '"' . csv_cell($cell) . '"'; }, $cells));
		$escape = pg_contact_import_csv_escape(__FILE__, function () { return true; });
		pg_assert_same($cells, str_getcsv($line, ',', '"', $escape), 'the export line reads back unchanged');
	}

	pg_assert_contains("\$separator, '\"', \$csv_escape)", import_contacts_hunt_source(), 'the header is read with it');
	pg_assert_contains('pg_list_run_csv_rows($handle, $separator, $csv_escape,', import_contacts_hunt_source(), 'and the rows');
}

// 250 was stored as 250.00, -7.5 as 7.50 and "ten" as 0.00 without a word;
// the contact form refuses the first two.
function test_import_contacts_takes_only_a_commission_rate_from_0_to_100()
{
	pg_assert_true(function_exists('pg_contact_import_value'), 'the screen has its own reader');

	if (!function_exists('pg_contact_import_value')) {
		return;
	}

	foreach (array('12,5' => '12.50', '100' => '100.00', '%7.5' => '7.50', '0' => '0.00', '' => '0.00', '0.00' => '0.00') as $cell => $stored) {
		pg_assert_same(array('value' => $stored, 'problem' => ''), pg_contact_import_value('affiliate_commission_rate', (string) $cell, 0, 'Rate'), 'rate ' . $cell);
	}

	foreach (array('250', '-7.5', "'-7.5", '100,01', 'ten') as $cell) {
		$read = pg_contact_import_value('affiliate_commission_rate', $cell, 0, 'Rate');
		pg_assert_same('0.00', $read['value'], $cell . ' is not stored');
		pg_assert_contains(ltrim($cell, "'"), $read['problem'], $cell . ' is named');
		pg_assert_contains('Rate', $read['problem'], 'with its heading');
	}

	pg_assert_same(pg_import_contact_value('first_name', ' Ada ', 50, 'Ad'), pg_contact_import_value('first_name', ' Ada ', 50, 'Ad'), 'every other cell is read as before');
	pg_assert_contains('$read = pg_contact_import_value($column,', import_contacts_hunt_source(), 'the screen uses it');
}

// A total line, a note beside the table, or a row whose only value was a
// refused address became a contact with nothing in it.
function test_import_contacts_makes_no_empty_contact()
{
	pg_assert_true(function_exists('pg_contact_import_row_empty'), 'a row is asked before it is stored');

	if (!function_exists('pg_contact_import_row_empty')) {
		return;
	}

	$columns = array(0 => 'email_address', 1 => 'first_name', 3 => 'opt_in', 4 => 'expiration_date', 5 => 'affiliate_commission_rate');

	pg_assert_true(pg_contact_import_row_empty(array('', '', 'Total: 1'), $columns), 'only a column the import does not know');
	pg_assert_true(pg_contact_import_row_empty(array('', ' ', '', '1', '0000-00-00', '0.00'), $columns), 'a permission, a date or a rate names nobody');
	pg_assert_false(pg_contact_import_row_empty(array('a@example.com'), $columns), 'an address is a contact');
	pg_assert_false(pg_contact_import_row_empty(array('', 'Ada', '', '1'), $columns), 'a name is a contact');
	pg_assert_false(pg_contact_import_row_empty(array('0' => '', 1 => '0'), $columns), 'a 0 is a value');

	$source = import_contacts_hunt_source();
	$asked = strpos($source, 'if (pg_contact_import_row_empty($row, $column_names)) {');
	pg_assert_true($asked !== false, 'the screen asks');
	pg_assert_contains('cannot be used and the row names nobody else, so it was not imported.', $source, 'a refused address is named');
	pg_assert_true($asked > strpos($source, "\$row[\$email_address_key] = \$email_address['value'];"), 'after a refused address is emptied');
	pg_assert_true($asked < strpos($source, "case 'import_all_contacts':"), 'before the row is stored');
}

// A file with only its headings ended on a green "0 contacts were imported".
function test_import_contacts_refuses_a_file_without_rows()
{
	$source = import_contacts_hunt_source();
	$refusal = strpos($source, "lang('The file has no rows under its headings, so nothing was imported.')");
	pg_assert_true($refusal !== false, 'the file is refused with its reason');
	pg_assert_true($refusal > strpos($source, 'while ($entry = pg_list_run_next($run))'), 'once every row was read');
	pg_assert_true($refusal < strpos($source, 'pg_contact_import_result($import_mode'), 'before the result is written');
	pg_assert_contains("if (\$run['head']['total'] === 0) {", $source, 'a row with a value counts, imported or not');
}

// "yes" in the file is stored as no when the address opted out earlier; the
// result did not say so.
function test_import_contacts_says_how_many_were_kept_opted_out()
{
	$source = import_contacts_hunt_source();
	pg_assert_contains('UPDATE contacts SET opt_in = 0" . pg_contact_answered_sql() . " WHERE (id = ?) AND (opt_in = 1)', $source, 'only a contact the file made opted in is changed');
	pg_assert_contains('$row_kept = mysqli_affected_rows(db::$con) > 0;', $source, 'and counted');
	pg_assert_contains('$totals[\'opted_out_on_file\'], $totals[\'kept_opted_out\'], $updates_members, $totals[\'moved_opted_out\'], $totals[\'silent\'])', $source, 'the number goes to the result');
	pg_assert_contains('7', pg_contact_import_opt_in_result(9, 1, 0, 7)['warnings'][0] ?? '', 'which names it');
}

// A heading with a line break in it (Alt+Enter in a spreadsheet) put every
// line number in the result one too low, and the heading was not known.
function test_import_contacts_counts_the_lines_of_the_headings()
{
	pg_assert_contains('$csv_escape, 1 + pg_csv_row_lines($columns))', import_contacts_hunt_source(), 'the first row starts after the last line of the headings');
	pg_assert_same(2, 1 + pg_csv_row_lines(array('Email', 'First Name')), 'line 2 after plain headings');
	pg_assert_same(3, 1 + pg_csv_row_lines(array('Email', "First\nName")), 'line 3 after a broken one');

	preg_match('/^function convert_column_name\(.*?^\}/ms', import_contacts_hunt_source(), $match);
	eval(str_replace('function convert_column_name(', 'function import_contacts_hunt_heading(', $match[0]));
	pg_assert_same('first_name', import_contacts_hunt_heading("First\nName"), 'the broken heading is known');
	pg_assert_same('mobile_phone', import_contacts_hunt_heading("Cep\r\nTelefonu"), 'in Turkish too');
}
