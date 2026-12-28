<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the ERP accounts CSV import's reading and matching
 * (includes/erp/import.php): rows Excel leaves with only separators, the
 * "sep=" line and a UTF-16 "Unicode Text" file; an e-mail match that would
 * update another taxpayer's card; two rows of one file that open one
 * account twice; Turkish headings and the TL / TRL currency code.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/accounts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/import.php');

/**
 * erp_import_read() over the given text.
 *
 * @param string $text
 * @param string $delimiter
 * @return array|null
 */
function erp_accounts_import_hunt_read($text, $delimiter)
{
	$path = tempnam(sys_get_temp_dir(), 'pgimp');
	file_put_contents($path, $text);
	$read = erp_import_read($path, $delimiter);
	unlink($path);

	return $read;
}

function test_erp_import_read_skips_rows_of_empty_cells()
{
	$read = erp_accounts_import_hunt_read("Ad;VKN\nA Ltd;\n;;\n ; \nB;\n", ';');

	pg_assert_same(2, count($read['rows']), 'a row of separators only is no row');
	pg_assert_same(2, $read['rows'][0]['line'], 'the first row keeps its line');
	pg_assert_same(5, $read['rows'][1]['line'], 'a later row keeps its line in the file');
}

function test_erp_import_read_skips_the_excel_separator_line()
{
	$read = erp_accounts_import_hunt_read("sep=;\nAd;VKN\nA Ltd;1\n", ';');

	pg_assert_same(array('Ad', 'VKN'), $read['header'], 'the line after sep= is the header');
	pg_assert_same(1, count($read['rows']), 'one data row');
	pg_assert_same(3, $read['rows'][0]['line'], 'the row keeps its line in the file');
}

function test_erp_import_to_utf8_reads_utf16_unicode_text()
{
	$text = "Ünvan\tŞehir\nIşık Ltd\tİzmir\n";
	$le = "\xFF\xFE" . mb_convert_encoding($text, 'UTF-16LE', 'UTF-8');
	$be = "\xFE\xFF" . mb_convert_encoding($text, 'UTF-16BE', 'UTF-8');

	$encoding = '';
	pg_assert_same($text, erp_import_to_utf8($le, $encoding), 'UTF-16LE with its mark is read');
	pg_assert_same('UTF-16LE', $encoding, 'and named');
	pg_assert_same($text, erp_import_to_utf8($be, $encoding), 'UTF-16BE with its mark is read');
	pg_assert_same("a;b\n", erp_import_to_utf8("\xEF\xBB\xBFa;b\r\n", $encoding), 'a UTF-8 mark is still dropped');
}

function test_erp_import_email_match_needs_the_same_taxpayer()
{
	pg_assert_true(erp_import_email_match_usable('', '1234567890'), 'a row without a number matches by e-mail');
	pg_assert_true(erp_import_email_match_usable('1234567890', ''), 'a card without a number takes the row');
	pg_assert_true(erp_import_email_match_usable('DE 123', 'de123'), 'one number written two ways');
	pg_assert_false(erp_import_email_match_usable('1234567890', '9876543210'), 'two numbers are two taxpayers');
}

function test_erp_import_file_duplicate_by_any_key()
{
	$seen = array();
	$row = function ($tax, $email, $title) {
		return array('tax_number' => $tax, 'email' => $email, 'title' => $title);
	};

	pg_assert_same(0, erp_import_file_duplicate($row('1234567890', 'info@a.com', 'A'), 2, $seen), 'the first row is new');
	pg_assert_same(2, erp_import_file_duplicate($row('', 'info@a.com', 'A'), 3, $seen), 'the same e-mail without a number is that row');
	pg_assert_same(2, erp_import_file_duplicate($row('123 456 7890', '', 'A2'), 4, $seen), 'the same number is that row');
	pg_assert_same(0, erp_import_file_duplicate($row('9876543210', 'info@a.com', 'B'), 5, $seen), 'another number on the same address is another account');
	pg_assert_same(0, erp_import_file_duplicate($row('', '', 'C'), 6, $seen), 'a name alone is new');
	pg_assert_same(6, erp_import_file_duplicate($row('', '', 'c '), 7, $seen), 'and the same name again is that row');
	pg_assert_same(0, erp_import_file_duplicate($row('', 'c@c.com', 'C'), 8, $seen), 'a name with an e-mail is keyed by the e-mail');
}

function test_erp_import_two_flats_of_one_owner()
{
	$seen = array();
	$row = function ($tax, $email, $title) {
		return array('tax_number' => $tax, 'email' => $email, 'title' => $title);
	};

	pg_assert_same(0, erp_import_file_duplicate($row('', 'a@a.com', 'Daire 1'), 2, $seen), 'the first flat');
	pg_assert_same(0, erp_import_file_duplicate($row('', 'a@a.com', 'Daire 2'), 3, $seen), 'another name on the same address is another account');
	pg_assert_same(3, erp_import_file_duplicate($row('', 'a@a.com', 'daire 2 '), 4, $seen), 'the same name on it is that row');
	pg_assert_same(2, erp_import_file_duplicate($row('', 'a@a.com', ''), 5, $seen), 'a row without a name says nothing else');
}

function test_erp_import_email_pick_reads_the_name()
{
	$flats = array(
		array('id' => 1, 'title' => 'Daire 1', 'tax_number' => ''),
		array('id' => 2, 'title' => 'Daire 2', 'tax_number' => ''),
	);

	pg_assert_same(2, erp_import_email_pick($flats, '', 'daire 2', false), 'the account of the row\'s name');
	pg_assert_same(0, erp_import_email_pick($flats, '', 'Daire 3', false), 'neither of two is written over');
	pg_assert_same(1, erp_import_email_pick(array($flats[0]), '', 'Daire 1A', false), 'the one account of the address may be renamed');
	pg_assert_same(0, erp_import_email_pick(array($flats[0]), '', 'Daire 2', true), 'not when the file names another account on the address');
	pg_assert_same(1, erp_import_email_pick(array($flats[0]), '', 'Daire 1', true), 'the row of its name still finds it');
	pg_assert_same(0, erp_import_email_pick(array(array('id' => 5, 'title' => 'A', 'tax_number' => '1234567890')), '9876543210', 'A', false), 'another number is another taxpayer');
}

function test_erp_import_shared_emails()
{
	$row = function ($tax, $email, $title) {
		return array('tax_number' => $tax, 'email' => $email, 'title' => $title);
	};

	pg_assert_same(array('a@a.com' => true), erp_import_shared_emails(array(
		$row('', 'a@a.com', 'Daire 1'), $row('', 'b@b.com', 'Daire 3'), $row('', 'a@a.com', 'Daire 2'), $row('', 'b@b.com', 'DAIRE 3'),
		$row('1234567890', 'c@c.com', 'C'), $row('', 'c@c.com', 'C2'), $row('', '', 'X'), $row('', '', 'Y'),
	)));
}

function test_erp_import_headings_turkish_title_and_tax_id()
{
	$all = array();
	foreach (erp_import_field_synonyms() as $field => $synonyms) {
		foreach ($synonyms as $synonym) {
			$all[erp_import_normalize_header($synonym)][$field] = true;
		}
	}

	foreach (array('Ünvanı' => 'title', 'Cari Ünvanı' => 'title', 'Firma Ünvanı' => 'title', 'Ticari Ünvan' => 'title',
		'Vergi Kimlik No' => 'tax_number', 'Vergi Kimlik Numarası' => 'tax_number', 'T.C. Kimlik Numarası' => 'tax_number',
		'TCKN/VKN' => 'tax_number', 'Vergi No / TCKN' => 'tax_number') as $heading => $field) {
		$key = erp_import_normalize_header($heading);
		pg_assert_true(isset($all[$key][$field]), $heading . ' maps to ' . $field);
		pg_assert_same(1, isset($all[$key]) ? count($all[$key]) : 0, $heading . ' names one field');
	}
}

function test_erp_import_parse_currency_turkish_lira_codes()
{
	pg_assert_same('TRY', erp_import_parse_currency('TL'), 'TL');
	pg_assert_same('TRY', erp_import_parse_currency('trl'), 'TRL, the Paraşüt code');
	pg_assert_same('TRY', erp_import_parse_currency('₺'), 'the sign');
	pg_assert_same('EUR', erp_import_parse_currency(' eur '), 'a code is upper case');
	pg_assert_same('USD', erp_import_parse_currency('USD'), 'unchanged');
}
