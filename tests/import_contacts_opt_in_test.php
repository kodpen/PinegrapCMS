<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the opt-in status on Import Contacts (import_contacts.php,
 * includes/fn/contact_import.php): a file without an Opt In column asks with
 * a switch that starts off, a file with one is read by its column, a clear no
 * in the file reaches every contact of the address, and a cell that says
 * nothing takes no consent away.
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

function import_contacts_opt_in_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_contacts.php');
}

// The screen's own heading reader, loaded under another name.
function import_contacts_opt_in_field($heading)
{
	if (!function_exists('import_contacts_opt_in_field_read')) {
		preg_match('/^function convert_column_name\(.*?^\}/ms', import_contacts_opt_in_source(), $match);
		eval(str_replace('function convert_column_name(', 'function import_contacts_opt_in_field_read(', $match[0]));
	}

	return import_contacts_opt_in_field_read($heading);
}

function import_contacts_opt_in_headings($text)
{
	$path = tempnam(sys_get_temp_dir(), 'pgtest');
	file_put_contents($path, $text);
	$headings = pg_contact_import_headings($path, 'contacts.csv');
	unlink($path);

	return $headings;
}

// The column's default of 1 opted in every contact of a file that did not
// have the column.
function test_import_contacts_without_the_column_follows_the_switch()
{
	pg_assert_true(function_exists('pg_contact_import_opt_in'), 'one function decides');

	if (!function_exists('pg_contact_import_opt_in')) {
		return;
	}

	pg_assert_same(array('value' => '0', 'refused' => false, 'silent' => false), pg_contact_import_opt_in(false, '', ''), 'switch off: not opted in, and nobody else is touched');
	pg_assert_same(array('value' => '1', 'refused' => false, 'silent' => false), pg_contact_import_opt_in(false, '', '1'), 'switch on: opted in');
	pg_assert_same(array('value' => '0', 'refused' => false, 'silent' => false), pg_contact_import_opt_in(false, '', array('1')), 'only the switch\'s own value');
}

function test_import_contacts_with_the_column_follows_the_column()
{
	if (!function_exists('pg_contact_import_opt_in')) {
		pg_assert_true(false, 'pg_contact_import_opt_in() is missing');
		return;
	}

	pg_assert_same(array('value' => '1', 'refused' => false, 'silent' => false), pg_contact_import_opt_in(true, 'yes', ''), 'a yes');
	pg_assert_same(array('value' => '0', 'refused' => true, 'silent' => false), pg_contact_import_opt_in(true, 'no', '1'), 'a no, whatever the switch posts');
	pg_assert_same(array('value' => '0', 'refused' => true, 'silent' => false), pg_contact_import_opt_in(true, 'Hayır', ''), 'a no in Turkish');
}

// An empty cell opted out every contact of the address that had said yes.
function test_import_contacts_a_silent_cell_takes_no_consent_away()
{
	$silent = array('value' => '0', 'refused' => false, 'silent' => true);

	foreach (array('', ' ', "\u{00A0}", '-', "'-", '–', 'maybe', 'vielleicht', 'belki', 'n/a', 'NULL', '?', '2', 'o', 'Never subscribed', 'NEVER_SUBSCRIBED', 'non-subscribed', 'not subscribed', 'Pending', 'Cleaned', 'Bounced', 'Active', 'Unconfirmed') as $cell) {
		pg_assert_same($silent, pg_contact_import_opt_in(true, $cell, '1'), '"' . $cell . '" says nothing, whatever the switch posts');
	}

	foreach (array('no', 'Nein', 'non', 'HAYIR', '0', 'FALSCH', 'off', 'n', 'Unsubscribed', 'OPTED_OUT', 'opt-out', 'Abgemeldet', 'Désabonné', 'Dado de baja', 'RET') as $cell) {
		pg_assert_same(true, pg_contact_import_opt_in(true, $cell, '')['refused'], '"' . $cell . '" is a clear no');
	}

	foreach (array('yes', 'JA', 'Sí', 'oui', 'Evet', '1', 'WAHR', 'on', 'x', 'checked', 'SUBSCRIBED', 'Opt-in', 'Abonniert', 'ONAY') as $cell) {
		pg_assert_same('1', pg_contact_import_opt_in(true, $cell, '')['value'], '"' . $cell . '" is a yes');
	}
}

// The word is named, not turned into a no; an empty cell needs no word.
function test_import_contacts_names_an_unknown_opt_in_word()
{
	foreach (array('', '-', ' ') as $cell) {
		pg_assert_same(array('value' => '', 'problem' => ''), pg_contact_import_value('opt_in', $cell, 0, 'Werbung'), '"' . $cell . '"');
	}

	$read = pg_contact_import_value('opt_in', 'vielleicht', 0, 'Werbung');
	pg_assert_same('', $read['value'], 'neither yes nor no');
	pg_assert_contains('vielleicht', $read['problem'], 'the word');
	pg_assert_contains('Werbung', $read['problem'], 'its heading');
	pg_assert_same(array('value' => '0', 'problem' => ''), pg_contact_import_value('opt_in', 'nein', 0, 'Werbung'), 'a no');
	pg_assert_same(array('value' => '1', 'problem' => ''), pg_contact_import_value('opt_in', 'Ja', 0, 'Werbung'), 'a yes');
}

function test_import_contacts_counts_the_silent_rows()
{
	pg_assert_same(array(), pg_contact_import_opt_in_result(0, 0, 0, 0, false, 0, 0)['notices'], 'none, no line');

	$one = pg_contact_import_opt_in_result(0, 0, 0, 0, false, 0, 1)['notices'];
	$many = pg_contact_import_opt_in_result(0, 0, 0, 0, false, 0, 1200)['notices'];

	pg_assert_same(1, count($one), 'one line');
	pg_assert_contains('1', $one[0], 'for one row');
	pg_assert_contains(pg_format_number(1200, 0), $many[0], 'how many, in the reader\'s number format');
	pg_assert_false(strpos($many[0], '1 row ') !== false, 'the plural is a sentence of its own');
}

function test_import_contacts_asks_only_for_a_file_without_the_column()
{
	pg_assert_true(function_exists('pg_contact_import_headings'), 'the headings are read before the import');

	if (!function_exists('pg_contact_import_headings')) {
		return;
	}

	$asks = function ($text) {
		return pg_contact_import_asks_opt_in(import_contacts_opt_in_headings($text), 'import_contacts_opt_in_field');
	};

	pg_assert_true($asks("First Name,Email\nAda,a@example.com\n"), 'no column');
	pg_assert_false($asks("Email,Opt In\na@example.com,no\n"), 'the column');
	pg_assert_false($asks("\xEF\xBB\xBF\"E-posta\";\"İleti İzni\"\n"), 'the column in Turkish, semicolons and a byte order mark');
	pg_assert_false($asks("Email,opt_in"), 'the export\'s own heading, without a line end');
	pg_assert_false($asks(''), 'an empty file, which the import refuses');

	$sheets = array(array('Email', 'Opt In'), array('Email'));
	pg_assert_true(pg_contact_import_asks_opt_in($sheets, 'import_contacts_opt_in_field'), 'one sheet of a workbook lacks it');
	pg_assert_false(pg_contact_import_asks_opt_in(array($sheets[0]), 'import_contacts_opt_in_field'), 'its only sheet has it');

	$rows = PG_FUNCTIONS_DIR . '/../tests/fixtures/sheet_import/rows.xlsx';
	$read = pg_contact_import_headings($rows, 'rows.xlsx');
	pg_assert_same(2, count($read), 'every sheet of a workbook');
	pg_assert_true(count($read[0]) > 1, 'with its headings');
}

function test_import_contacts_draws_the_switch_off_and_hidden()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/contact_import.php');

	pg_assert_contains('<input type="checkbox" class="pg-switch" id="opt_in_agreed" name="opt_in_agreed" value="1" aria-describedby="opt_in_agreed_hint" disabled>', $source, 'Create Contact\'s switch, off');
	pg_assert_contains("lang('These contacts agreed to receive commercial messages')", $source, 'its label');
	pg_assert_contains('id="opt_in_agreed_row" hidden', $source, 'not drawn until a file without the column is chosen');
}

function test_import_contacts_writes_the_answer()
{
	$source = import_contacts_opt_in_source();

	pg_assert_contains("\$column_list .= implode(', ', array_keys(pg_contact_import_row_opt_in(array(), '')['values'])) . ', ';", $source, 'the insert names the column, so its default never counts');
	pg_assert_contains('pg_contact_import_consent(', $source, 'the switch writes a consent record');
	pg_assert_contains('pg_contact_import_refuse_address(', $source, 'a no reaches the other contacts of the address');

	$result = pg_contact_import_opt_in_result(5, 3, 2, 1);
	pg_assert_same(2, count($result['notices']), 'the result has two lines');
	pg_assert_contains('3', $result['notices'][0], 'how many opted in');
	pg_assert_contains('2', $result['notices'][1], 'and the contacts changed');
	pg_assert_same(1, count($result['warnings']), 'those kept opted out');
	pg_assert_same(array('notices' => array(), 'warnings' => array()), pg_contact_import_opt_in_result(0, 0, 0, 0), 'nothing to say');

	$event = function_exists('pg_contact_import_consent_event') ? pg_contact_import_consent_event('a@example.com', 7) : array();
	pg_assert_same(array(
		'channel' => 'email', 'purpose' => 'marketing', 'status' => 'granted', 'source' => 'import',
		'email' => 'a@example.com', 'contact_id' => 7, 'user_id' => 0, 'ip' => '', 'user_agent' => '',
	), $event, 'granted by the import, without this request\'s address');
	pg_assert_true(is_array(pg_consent_log_row($event)), 'a row the log takes');
}
