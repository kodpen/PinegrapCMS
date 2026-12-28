<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for bank statement files as banks of several countries write them
 * (includes/erp/bank_import.php, bank_guess.php): the quotes of a CSV, a
 * payment taken back in its own column, amounts that name another currency,
 * the digits, groups and years of other scripts and calendars, and files too
 * long to be taken in whole. Every statement here is made up.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/bank_import.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/bank_guess.php');

// The rows of a CSV, read as an uploaded file is.
function erp_bank_files_test_rows($csv)
{
	$path = tempnam(sys_get_temp_dir(), 'pgbank');
	file_put_contents($path, $csv);
	$read = erp_bank_read_file($path, 'statement.csv');
	unlink($path);

	return ($read['error'] !== '') ? $read['error'] : erp_bank_statement_rows(erp_bank_statement_raw($read), 'auto');
}

// 'day amount text' of each line the build would store, or the fields still asked.
function erp_bank_files_test_read($csv, $choices = array(), $card = false)
{
	$rows = erp_bank_files_test_rows($csv);

	if (is_string($rows)) {
		return $rows;
	}

	$check = erp_bank_mapping_check($choices + erp_bank_screen_mapping(erp_bank_default_mapping(), $rows, $card), $rows, $card);

	if ($check['errors']) {
		return array_keys($check['errors']);
	}

	if (($check['balance'] !== null) && ($check['balance']['line'] !== null)) {
		return 'differs at ' . $check['balance']['line']['description'];
	}

	return array_map(function ($line) {
		return $line['date'] . ' ' . $line['amount'] . ' ' . $line['description'];
	}, erp_bank_preview($rows, $check['mapping'], 100)['lines']);
}

function test_erp_bank_files_backslash_ends_a_quoted_text()
{
	$csv = "\"Date\";\"Description\";\"Amount\";\"Balance\"\n"
		. "\"23.09.2026\";\"Invoice 1042\";\"1.000,00\";\"1.000,00\"\n"
		. "\"24.09.2026\";\"share C:\\\";\"-50,00\";\"950,00\"\n"
		. "\"25.09.2026\";\"Rent\";\"-800,00\";\"150,00\"";

	pg_assert_same(array('2026-09-23 100000 Invoice 1042', '2026-09-24 -5000 share C:\\', '2026-09-25 -80000 Rent'), erp_bank_files_test_read($csv));
}

function test_erp_bank_files_text_over_several_lines()
{
	$csv = "Buchungstag;Verwendungszweck;Betrag;Saldo\n"
		. "23.09.2026;\"Rechnung 1042\r\nKunde 77\";1.000,00;1.000,00\n"
		. "24.09.2026;\"Miete\n01.09.2026 bis 30.09.2026\n\nBüro; Lager\";-800,00;200,00\n"
		. "25.09.2026;\"Rechnung vom\n02.09.2026\";-50,00;150,00\n"
		. "26.09.2026;Entgelt;-5,00;145,00";

	pg_assert_same(array(
		'2026-09-23 100000 Rechnung 1042 Kunde 77',
		'2026-09-24 -80000 Miete 01.09.2026 bis 30.09.2026 Büro; Lager',
		'2026-09-25 -5000 Rechnung vom 02.09.2026',
		'2026-09-26 -500 Entgelt',
	), erp_bank_files_test_read($csv));
}

function test_erp_bank_files_stray_quote()
{
	$csv = "Date;Description;Amount;Balance\n"
		. "23.09.2026;Invoice 1042;1.000,00;1.000,00\n"
		. "24.09.2026;\"Pipe 5;-50,00;950,00\n"
		. "25.09.2026;Pipe 3\";-20,00;930,00\n"
		. "26.09.2026;Rent;-800,00;130,00";

	pg_assert_same(array('2026-09-23 100000 Invoice 1042', '2026-09-24 -5000 "Pipe 5', '2026-09-25 -2000 Pipe 3"', '2026-09-26 -80000 Rent'), erp_bank_files_test_read($csv));
}

function test_erp_bank_csv_cells()
{
	foreach (array(
		'a;b;' => array('a', 'b', ''),
		'"a;b";c' => array('a;b', 'c'),
		'"a ""b""; c";d' => array('a "b"; c', 'd'),
		' "a" ;"";x' => array('a ', '', 'x'),
		'"abc"def;1' => array('abcdef', '1'),
		'"a \"b; c\" d";1' => array('a \"b; c\" d', '1'),
		'"Pipe 5;-50,00;"950,00"' => array('"Pipe 5', '-50,00', '950,00'),
		'"";""' => array('', ''),
		'x;"open' => array('x', '"open'),
	) as $line => $cells) {
		pg_assert_same($cells, erp_bank_csv_cells($line, ';'), $line);
	}

	pg_assert_same(array('a', "b\tc", ''), erp_bank_csv_cells("a\t\"b\tc\"\t", "\t"));
}
