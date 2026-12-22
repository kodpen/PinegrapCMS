<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for reading an imported key code file (import_key_codes.php,
 * includes/fn/ecommerce.php): the header names, the separator, the yes/no
 * and date cells, and a row read into the columns it writes.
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

function test_key_code_import_column()
{
	pg_assert_same('code', pg_key_code_import_column('key_code'), 'export heading');
	pg_assert_same('code', pg_key_code_import_column("\xEF\xBB\xBFkey_code"), 'byte order mark on the first cell');
	pg_assert_same('code', pg_key_code_import_column(' Key Code '), 'case and spaces');
	pg_assert_same('offer_code', pg_key_code_import_column('Offer-Code'), 'dash');
	pg_assert_same('expiration_date', pg_key_code_import_column('expiration_date'), 'date');
	pg_assert_same('single_use', pg_key_code_import_column('SINGLE_USE'), 'flag');
	pg_assert_same('report', pg_key_code_import_column('report'), 'report');
	pg_assert_same('', pg_key_code_import_column('last_modified'), 'a column the import does not write');
	pg_assert_same('', pg_key_code_import_column('id'), 'no id');
}

function test_key_code_import_separator()
{
	pg_assert_same(',', pg_key_code_import_separator('"key_code","offer_code","enabled"'), 'the export');
	pg_assert_same(';', pg_key_code_import_separator('key_code;offer_code;enabled'), 'Excel in Turkish');
	pg_assert_same("\t", pg_key_code_import_separator("key_code\toffer_code"), 'tab');
	pg_assert_same(',', pg_key_code_import_separator('key_code'), 'one column');
}

function test_key_code_import_flag()
{
	pg_assert_same(1, pg_key_code_import_flag('1'), '1');
	pg_assert_same(0, pg_key_code_import_flag('0'), '0');
	pg_assert_same(1, pg_key_code_import_flag('TRUE'), 'Excel TRUE');
	pg_assert_same(0, pg_key_code_import_flag('FALSE'), 'Excel FALSE');
	pg_assert_same(1, pg_key_code_import_flag('DOĞRU'), 'Excel TRUE in Turkish');
	pg_assert_same(0, pg_key_code_import_flag('YANLIŞ'), 'Excel FALSE in Turkish');
	pg_assert_same(1, pg_key_code_import_flag(' Yes '), 'yes');
	pg_assert_same(0, pg_key_code_import_flag('Hayır'), 'hayır');
	pg_assert_same(0, pg_key_code_import_flag('HAYIR'), 'HAYIR');
	pg_assert_same(null, pg_key_code_import_flag(''), 'empty');
	pg_assert_same(false, pg_key_code_import_flag('2'), 'not a flag');
	pg_assert_same(false, pg_key_code_import_flag('maybe'), 'not a flag either');
}

function test_key_code_import_date()
{
	pg_assert_same('2026-12-31', pg_key_code_import_date('2026-12-31', 'day_month'), 'the export');
	pg_assert_same('2026-01-05', pg_key_code_import_date('2026-1-5', 'month_day'), 'ISO without zeros');
	pg_assert_same('0000-00-00', pg_key_code_import_date('', 'day_month'), 'empty: does not expire');
	pg_assert_same('0000-00-00', pg_key_code_import_date('0000-00-00', 'day_month'), 'zero date');
	pg_assert_same('2026-12-31', pg_key_code_import_date('31.12.2026', 'month_day'), 'dots are day first');
	pg_assert_same(false, pg_key_code_import_date('12.31.2026', 'month_day'), 'dots never month first');
	pg_assert_same('2026-06-05', pg_key_code_import_date('05/06/2026', 'day_month'), 'site order, day first');
	pg_assert_same('2026-05-06', pg_key_code_import_date('05/06/2026', 'month_day'), 'site order, month first');
	pg_assert_same('2026-12-31', pg_key_code_import_date('12/31/2026', 'day_month'), 'the other order when the site order is not a date');
	pg_assert_same('2026-12-31', pg_key_code_import_date('31-12-2026', 'month_day'), 'dashes, the other order');
	pg_assert_same(false, pg_key_code_import_date('2026-02-30', 'day_month'), 'no such day');
	pg_assert_same(false, pg_key_code_import_date('31/12/26', 'day_month'), 'two-digit year');
	pg_assert_same(false, pg_key_code_import_date('31.12.2026 00:00', 'day_month'), 'a time after the date');
	pg_assert_same(false, pg_key_code_import_date('soon', 'day_month'), 'not a date');
}

function test_key_code_import_row()
{
	$columns = array(0 => 'code', 1 => 'offer_code', 2 => 'enabled', 3 => 'expiration_date', 4 => 'notes', 5 => 'single_use', 6 => 'report');

	$read = pg_key_code_import_row(array(' ABC ', 'OFFER', '0', '', '', '1', 'offer_code'), $columns, 'day_month');
	pg_assert_same('', $read['error'], 'an exported row reads');
	pg_assert_same(array('code' => 'ABC', 'offer_code' => 'OFFER', 'enabled' => 0, 'expiration_date' => '0000-00-00', 'notes' => '', 'single_use' => 1, 'report' => 'offer_code'), $read['values'], 'every column of the export');

	// A file of codes alone writes the code only: a code already there keeps
	// its offer code, its enabled flag and the rest.
	$read = pg_key_code_import_row(array('ABC'), array(0 => 'code'), 'day_month');
	pg_assert_same(array('code' => 'ABC'), $read['values'], 'codes alone');

	// Empty flags, offer code and report are left out; a short row is read
	// as empty cells.
	$read = pg_key_code_import_row(array('ABC', '', ''), $columns, 'day_month');
	pg_assert_same('', $read['error'], 'a short row');
	pg_assert_same(array('code' => 'ABC', 'expiration_date' => '0000-00-00', 'notes' => ''), $read['values'], 'empty cells');

	$read = pg_key_code_import_row(array('ABC', 'OFFER', 'TRUE', '31.12.2026', 'n', 'FALSE', 'Key Code'), $columns, 'day_month');
	pg_assert_same('', $read['error'], 'Excel wrote it back');
	pg_assert_same(array('code' => 'ABC', 'offer_code' => 'OFFER', 'enabled' => 1, 'expiration_date' => '2026-12-31', 'notes' => 'n', 'single_use' => 0, 'report' => 'key_code'), $read['values'], 'Excel cells');

	$read = pg_key_code_import_row(array('ABC', 'OFFER', '1', '31/13/2026'), $columns, 'day_month');
	pg_assert_contains('31/13/2026', $read['error'], 'a date that is not one names the cell');

	$read = pg_key_code_import_row(array('ABC', 'OFFER', 'sometimes'), $columns, 'day_month');
	pg_assert_contains('sometimes', $read['error'], 'a flag that is not one names the cell');

	$read = pg_key_code_import_row(array('ABC', 'OFFER', '1', '', '', '1', 'both'), $columns, 'day_month');
	pg_assert_contains('both', $read['error'], 'an unknown report');

	$read = pg_key_code_import_row(array(str_repeat('K', 51), 'OFFER'), $columns, 'day_month');
	pg_assert_contains('50', $read['error'], 'a code longer than the column');
	pg_assert_same(str_repeat('K', 51), $read['values']['code'], 'a code longer than the column is kept, so the row is reported, not taken for a blank line');

	$read = pg_key_code_import_row(array('ABC', str_repeat('O', 51)), $columns, 'day_month');
	pg_assert_contains('50', $read['error'], 'an offer code longer than the column');
	pg_assert_same(false, isset($read['values']['offer_code']), 'an offer code too long to store is left out');

	$read = pg_key_code_import_row(array(str_repeat('ğ', 50), 'OFFER'), $columns, 'day_month');
	pg_assert_same('', $read['error'], '50 letters fit, whatever their bytes');
}

function test_key_code_import_row_takes_the_formula_guard_off()
{
	$columns = array(0 => 'code', 1 => 'offer_code', 2 => 'notes');

	// The export guards a cell that starts with = + - @, so the file read
	// back unchanged must give the stored text again.
	$read = pg_key_code_import_row(array("'=1+1 pg-test", "'+OFFER", "'=2+3"), $columns, 'day_month');
	pg_assert_same('', $read['error'], 'a guarded export reads');
	pg_assert_same(array('code' => '=1+1 pg-test', 'offer_code' => '+OFFER', 'notes' => '=2+3'), $read['values'], 'the apostrophe the export added is dropped');

	$read = pg_key_code_import_row(array("'ABC", 'OFFER', "it's"), $columns, 'day_month');
	pg_assert_same("'ABC", $read['values']['code'], 'an apostrophe before no formula sign stays');
}

function test_key_code_import_row_names_the_flag_column_by_its_label()
{
	$columns = array(0 => 'code', 1 => 'enabled', 2 => 'single_use');

	$read = pg_key_code_import_row(array('ABC', 'maybe'), $columns, 'day_month');
	pg_assert_contains('Enabled', $read['error'], 'the enabled column by its label');
	pg_assert_same(false, strpos($read['error'], 'enabled column') !== false, 'not by its database name');

	$read = pg_key_code_import_row(array('ABC', '1', 'maybe'), $columns, 'day_month');
	pg_assert_contains('Single-Use', $read['error'], 'the single use column by its label');
}

function test_key_code_export_line_guards_text_cells()
{
	$line = pg_key_code_export_line(array(
		'code' => '=1+1 pg-test',
		'offer_code' => '@OFFER',
		'enabled' => '1',
		'expiration_date' => '0000-00-00',
		'notes' => '=2+3 "quoted"',
		'single_use' => '0',
		'report' => 'key_code',
		'last_modified_timestamp' => 0,
		'last_modified_username' => '-admin',
	));

	pg_assert_contains('"\'=1+1 pg-test","\'@OFFER","1","","\'=2+3 ""quoted""","0","key_code",', $line, 'text cells guarded and quoted, empty date for no expiry');
	pg_assert_contains('"\'-admin"' . "\n", $line, 'the user name guarded');

	$line = pg_key_code_export_line(array('code' => 'ABC', 'offer_code' => 'O', 'enabled' => '0', 'expiration_date' => '2027-06-15', 'notes' => '', 'single_use' => '1', 'report' => 'offer_code', 'last_modified_timestamp' => 0, 'last_modified_username' => null));
	pg_assert_contains('"ABC","O","0","2027-06-15","","1","offer_code",', $line, 'a plain row as before');
}

function test_key_code_import_screen_skips_an_offers_own_code()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/import_key_codes.php');

	pg_assert_contains("This is an offer\\'s own code.", $source, 'a code that is an offer\'s own code is refused with the form\'s words');
	pg_assert_contains('aria-hidden="true">file_upload', $source, 'the button icon is not read out');
	pg_assert_contains('key_code, offer_code', $source, 'the screen names the columns it reads');

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/view_key_codes.php');
	pg_assert_contains('pg_key_code_export_line(', $source, 'the export writes guarded lines');
}

function test_key_code_import_offer_code_compares_as_the_database()
{
	$existing = array(
		array('offer_code' => 'GROUP1', 'enabled' => '1', 'expiration_date' => '0000-00-00', 'notes' => '', 'single_use' => '0', 'report' => 'key_code'),
		array('offer_code' => 'GROUP2', 'enabled' => '1', 'expiration_date' => '0000-00-00', 'notes' => '', 'single_use' => '0', 'report' => 'key_code'),
	);

	// A file that writes the offer code in another case names the same offer:
	// only its row is compared, the other offer's row is left alone.
	pg_assert_same(array($existing[1]), pg_key_code_import_offer_rows($existing, 'group2 '), 'the row of the offer, whatever the case');
	pg_assert_same(array(), pg_key_code_import_offer_rows($existing, 'GROUP3'), 'no row of another offer');

	pg_assert_same(array(), pg_key_code_import_changes(array('code' => 'P', 'offer_code' => 'group2', 'enabled' => 1), array($existing[1])), 'case alone is no change');
	pg_assert_same(array('enabled' => 0), pg_key_code_import_changes(array('code' => 'P', 'offer_code' => 'GROUP2', 'enabled' => 0), array($existing[1])), 'a changed column');
	pg_assert_same(array('offer_code' => 'GROUP9'), pg_key_code_import_changes(array('code' => 'P', 'offer_code' => 'GROUP9'), $existing), 'another offer code');
}

// A code the spreadsheet damaged is reported, not added beside the original.
function test_pg_key_code_import_damaged_names_what_the_spreadsheet_did()
{
	$stored = array('00123', '0042', 'YAZ25');

	pg_assert_contains('00123', pg_key_code_import_damaged('123', $stored), 'the code on file is named');
	pg_assert_contains('1,23457E+15', pg_key_code_import_damaged('1,23457E+15', $stored), 'the shortened cell is named');
	pg_assert_same('', pg_key_code_import_damaged('124', $stored), 'another number is a new code');
	pg_assert_same('', pg_key_code_import_damaged('YAZ26', $stored), 'so is a word');
	pg_assert_same('', pg_key_code_import_damaged('000123', $stored), 'and a longer code');
}

function test_import_key_codes_checks_a_new_code_for_damage()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_key_codes.php');
	$check = strpos($source, "pg_key_code_import_damaged(\$values['code'],");

	pg_assert_true($check !== false, 'the import asks');
	pg_assert_true($check < strpos($source, 'INSERT INTO key_codes'), 'before a code is added');
}
