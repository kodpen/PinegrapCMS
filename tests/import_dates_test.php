<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The line that names the date order before an import
 * (includes/fn/import_dates.php): which cells of the contact, user and key
 * code files bring it, and what it says for each way a date is written.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/import_dates.php');

// Key codes of a site of $order as the screen reads them.
function import_dates_test_key_codes($order)
{
	return function ($headings) use ($order) {
		return pg_key_code_import_date_readers($headings, $order);
	};
}

function test_import_dates_contact_cells_that_bring_the_line()
{
	$column = function ($heading) {
		return ($heading === 'Ends') ? 'expiration_date' : false;
	};
	$readers = function ($headings) use ($column) {
		return pg_contact_import_date_readers($headings, $column);
	};

	foreach (array('05/04/2026', '05.04.2026', '5-4-2026', '05/04/2026 00:00') as $cell) {
		pg_assert_same(array('/'), pg_import_dates_marks(array(array(array('Name', 'Ends'), array('Ada', $cell))), $readers, array('/')), $cell);
	}

	foreach (array('', '31/12/2026', '12/31/2026', '05/05/2026', '2026-04-05', '0000-00-00', 'soon') as $cell) {
		pg_assert_same(array(), pg_import_dates_marks(array(array(array('Name', 'Ends'), array('Ada', $cell))), $readers, array('/')), '"' . $cell . '" is one day or none');
	}

	pg_assert_same(array(), pg_import_dates_marks(array(array(array('Name', 'Note'), array('Ada', '05/04/2026'))), $readers, array('/')), 'a column that is no date');
	pg_assert_same(array('/'), pg_import_dates_marks(array(array(array('Name')), array(array('Ends'), array('2026-01-01'), array('05.04.2026'))), $readers, array('/')), 'a later row of a later sheet, one line for every writing');
}

// The import takes the first of two columns of one field.
function test_import_dates_contact_second_column_of_the_field()
{
	$readers = pg_contact_import_date_readers(array('Ends', 'Name', 'ends'), function ($heading) {
		return (strtolower($heading) === 'ends') ? 'expiration_date' : false;
	});

	pg_assert_same(array(0), array_keys($readers));
}

function test_import_dates_key_code_marks()
{
	$file = function ($cells) {
		$rows = array(array('key_code', 'expiration_date'));

		foreach ($cells as $cell) {
			$rows[] = array('ABC', $cell);
		}

		return array($rows);
	};
	$both = array('/', '.');

	pg_assert_same(array('/'), pg_import_dates_marks($file(array('05/04/2026')), import_dates_test_key_codes('month_day'), $both), 'slashes');
	pg_assert_same(array('/'), pg_import_dates_marks($file(array('05-04-2026')), import_dates_test_key_codes('month_day'), $both), 'dashes follow the order of slashes');
	pg_assert_same(array('.'), pg_import_dates_marks($file(array('05.04.2026')), import_dates_test_key_codes('month_day'), $both), 'dots');
	pg_assert_same($both, pg_import_dates_marks($file(array('05.04.2026', '05/04/2026')), import_dates_test_key_codes('month_day'), $both), 'both, in the order of the lines');
	pg_assert_same(array('/'), pg_import_dates_marks($file(array('05.04.2026')), import_dates_test_key_codes('day_month'), array('/')), 'one line says both on a day-first site');
	pg_assert_same(array(), pg_import_dates_marks($file(array('31.12.2026', '12/31/2026', '31/12/2026', '05/04/2026 10:00', '')), import_dates_test_key_codes('month_day'), $both), 'one reading, or none');
}

// Whatever the site's order, each line says the day its writing is stored as.
function test_import_dates_key_code_lines_are_true()
{
	$month = pg_key_code_import_date_lines('month_day');
	$day = pg_key_code_import_date_lines('day_month');

	pg_assert_same(array('/', '.'), array_keys($month));
	pg_assert_contains('month first: 05/04/2026 is 4 May 2026', $month['/']);
	pg_assert_contains('day first: 05.04.2026 is 5 April 2026', $month['.']);
	pg_assert_same('2026-05-04', pg_key_code_import_date('05/04/2026', 'month_day'));
	pg_assert_same('2026-04-05', pg_key_code_import_date('05.04.2026', 'month_day'));

	pg_assert_same(array('/'), array_keys($day));
	pg_assert_contains('day first: 05/04/2026 is 5 April 2026', $day['/']);
	pg_assert_same(pg_key_code_import_date('05/04/2026', 'day_month'), pg_key_code_import_date('05.04.2026', 'day_month'), 'the one line is true of dots');
}

function test_import_dates_line_starts_hidden()
{
	$html = pg_import_dates_line(array('/' => 'One <b>', '.' => 'Two'));

	pg_assert_contains('role="status"', $html);
	pg_assert_contains('id="import_dates" hidden', $html);
	pg_assert_contains('</i>One &lt;b&gt;</div>', $html);
	pg_assert_contains('<div data-import-dates-mark=".">', $html);
}

// The CSV file is read with the separator its heading line uses.
function test_import_dates_tables_of_a_csv_file()
{
	$path = tempnam(sys_get_temp_dir(), 'pgdates');
	file_put_contents($path, "\xEF\xBB\xBFkey_code;expiration_date\nABC;05.04.2026\n");
	$marks = pg_import_dates_marks(pg_import_dates_tables($path, 'codes.csv'), import_dates_test_key_codes('month_day'), array('/', '.'));
	unlink($path);

	pg_assert_same(array('.'), $marks);
}

function test_import_dates_screens_say_it_before_the_import()
{
	foreach (array('import_contacts', 'import_users', 'import_key_codes', 'import_submitted_forms') as $screen) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen . '.php');

		pg_assert_same(1, substr_count($source, 'pg_import_dates_line('), $screen . ' draws the line once');
		pg_assert_same(1, substr_count($source, "pg_import_dates_script('" . $screen . ".php'"), $screen . ' asks about the file');
		$answer = strpos($source, "isset(\$_POST['read_dates'])");
		pg_assert_true($answer !== false, $screen . ' answers it');
		pg_assert_true($answer < strpos($source, 'validate_token_field();'), $screen . ' answers in JSON, its own token check included');
	}
}
