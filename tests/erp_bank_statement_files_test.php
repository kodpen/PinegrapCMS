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

function test_erp_bank_files_payment_taken_back_in_its_column()
{
	$csv = "Date,Description,Debit,Credit,Balance\n"
		. "23/09/2026,Card payment,50.00,,950.00\n"
		. "24/09/2026,Card payment taken back,-20.00,,970.00\n"
		. "25/09/2026,Salary,,\"1,000.00\",\"1,970.00\"\n"
		. "26/09/2026,Salary taken back,,-100.00,\"1,870.00\"\n"
		. "27/09/2026,Rent,800.00,,\"1,070.00\"\n"
		. "28/09/2026,Interest,,1.00,\"1,071.00\"";
	$lines = array('2026-09-23 -5000 Card payment', '2026-09-24 2000 Card payment taken back', '2026-09-25 100000 Salary', '2026-09-26 -10000 Salary taken back', '2026-09-27 -80000 Rent', '2026-09-28 100 Interest');
	pg_assert_same($lines, erp_bank_files_test_read($csv));

	// Without a balance the sign fewer amounts have is the one taken back.
	$bare = preg_replace('/,(Balance|"[^"]*"|[\d.]+)$/m', '', $csv);
	pg_assert_same($lines, erp_bank_files_test_read($bare));

	// The columns remembered from the last file read it the same way.
	$rows = erp_bank_files_test_rows($csv);
	$check = erp_bank_mapping_check(erp_bank_screen_mapping(erp_bank_default_mapping(), $rows), $rows);
	$again = erp_bank_screen_mapping(json_decode(json_encode($check['mapping']), true), $rows);
	pg_assert_same(array(true, false, 2, 3), array($again['remembered'], $again['refit'], $again['debit'], $again['credit']));
}

function test_erp_bank_files_money_out_written_with_a_minus()
{
	// Every debit has its minus: nothing is taken back.
	$csv = "Date;Description;Debit;Credit;Balance\n23.09.2026;Fee;-50,00;;950,00\n24.09.2026;Rent;-800,00;;150,00\n25.09.2026;Salary;;100,00;250,00";
	pg_assert_same(array('2026-09-23 -5000 Fee', '2026-09-24 -80000 Rent', '2026-09-25 10000 Salary'), erp_bank_files_test_read($csv));

	// One of them taken back has none, and the balance says so where as many
	// have a minus as have not.
	$csv = "Date;Description;Debit;Credit;Balance\n22.09.2026;Opening balance;;;1.000,00\n23.09.2026;Fee;-50,00;;950,00\n24.09.2026;Fee taken back;50,00;;1.000,00\n25.09.2026;Salary;;100,00;1.100,00";
	pg_assert_same(array('2026-09-23 -5000 Fee', '2026-09-24 5000 Fee taken back', '2026-09-25 10000 Salary'), erp_bank_files_test_read($csv));
}

function test_erp_bank_files_amounts_of_another_currency()
{
	$fields = function ($amounts, $currency, $heading = 'Date;Description;Amount;Balance') {
		$rows = erp_bank_files_test_rows($heading . "\n23.09.2026;Invoice 1042;" . $amounts[0] . "\n24.09.2026;Rent;" . $amounts[1]);
		$check = erp_bank_mapping_check(erp_bank_screen_mapping(erp_bank_default_mapping(), $rows), $rows, false, $currency);

		return array_keys($check['errors']);
	};
	$dollars = array('1.000,00 USD;1.000,00 USD', '-800,00 USD;200,00 USD');

	pg_assert_same(array('col_amount'), $fields($dollars, 'TRY'));
	pg_assert_same(array(), $fields($dollars, 'USD'));
	pg_assert_same(array(), $fields($dollars, 'usd '), 'the account\'s code in small letters');
	pg_assert_same(array(), $fields($dollars, ''), 'no currency known');
	pg_assert_same(array('col_amount'), $fields(array('1.000,00;1.000,00', '-800,00 €;200,00'), 'TRY'), 'one line of them');
	pg_assert_same(array('col_credit'), $fields(array(';1.000,00 £;1.000,00 £', '800,00;;200,00 £'), 'EUR', 'Date;Description;Debit;Credit;Balance'));

	pg_assert_same(array(), $fields(array('1.000,00 £;1.000,00', '-800,00 £;200,00'), 'EGP'), 'a pound that is not sterling');

	// A sign or a word of several currencies says none of them.
	foreach (array('$', 'kr', 'dollars') as $word) {
		pg_assert_same(array(), $fields(array('1.000,00 ' . $word . ';1.000,00', '-800,00 ' . $word . ';200,00'), 'CAD'), $word);
	}

	foreach (array('TL', '₺', 'TRY', 'YTL') as $word) {
		pg_assert_same(array(), $fields(array('1.000,00 ' . $word . ';1.000,00', '-800,00 ' . $word . ';200,00'), 'TRY'), $word);
	}

	pg_assert_same(2, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_bank_statement.php'), "\$rows, \$card, (string) \$statement['till_currency'])"), 'the preview and the taking in');
}

function test_erp_bank_files_years_of_another_calendar()
{
	foreach (array('23/09/2569', '1405/07/01', '1446-03-20', '23 Sep 2569', '23.09.0026') as $day) {
		pg_assert_same('', erp_bank_date($day), $day);
		pg_assert_same(false, erp_bank_cell_is_date($day), $day);
	}

	pg_assert_same(array('2026-09-23', '2099-12-31', '1999-01-02'), array(erp_bank_date('23/09/2026'), erp_bank_date('31.12.99'), erp_bank_date('1999-01-02')));

	$read = array('rows' => array(array('Date', 'Description', 'Amount'), array('23/09/2569', 'Rent', '-800.00')));
	pg_assert_same('2569', erp_bank_other_calendar($read));
	pg_assert_same('115', erp_bank_other_calendar(array('rows' => array(array('115/09/23', 'Rent', '-800.00')))));
	pg_assert_same('', erp_bank_other_calendar(array('rows' => array(array('23/09/2026', 'Order 1405/07/01', '-800.00'), array('12/2569', '', '')))));
	pg_assert_contains('erp_bank_other_calendar($read)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/bank_import.php'));
}

function test_erp_bank_files_lakh_grouping()
{
	$csv = "Date,Narration,Amount,Balance\n23/09/2026,Rent,\"-1,23,456.00\",\"8,76,544.00\"\n24/09/2026,Sale,\"2,00,000.00\",\"10,76,544.00\"";
	pg_assert_same(array('2026-09-23 -12345600 Rent', '2026-09-24 20000000 Sale'), erp_bank_files_test_read($csv));

	foreach (array('1,23,456.00', '₹1,23,456', '12,34,56,789.50', '-1,23,456.00') as $text) {
		pg_assert_same(true, erp_bank_cell_is_money($text), $text);
		pg_assert_same('point', erp_bank_amount_mark($text), $text);
	}

	foreach (array('1,23,45', '12,34', '1.23.456') as $text) {
		pg_assert_same($text === '12,34', erp_bank_cell_is_money($text), $text);
	}
}

function test_erp_bank_files_digits_of_other_scripts()
{
	$csv = "Date;Description;Amount;Balance\n٢٣/٠٩/٢٠٢٦;Rent ١٠٤٢;-١٬٢٥٠٫٠٠;٨٬٧٥٠٫٠٠\n٢٤/٠٩/٢٠٢٦;٥ boxes;۲۰۰٫۵۰;۸٬۹۵۰٫۵۰";
	pg_assert_same(array('2026-09-23 -125000 Rent ١٠٤٢', '2026-09-24 20050 ٥ boxes'), erp_bank_files_test_read($csv));

	$csv = "Date,Description,Amount,Balance\n2026年9月23日,家賃,-80000.00,120000.00\n2026年10月1日,利息,５０．２５,120050.25";
	pg_assert_same(array('2026-09-23 -8000000 家賃', '2026-10-01 5025 利息'), erp_bank_files_test_read($csv));

	foreach (array('٢٣/٠٩/٢٠٢٦' => '23/09/2026', "\u{200F}-۱٬۲۵۰٫۵۰\u{200E}" => '-1,250.50', '２０２６／０９／２３' => '2026/09/23', "\u{200E}1.250,00 TL" => '1.250,00 TL',
		'Rent ١٠٤٢' => 'Rent ١٠٤٢', '٠٥٣٢١٢٣٤٥٦٧' => '٠٥٣٢١٢٣٤٥٦٧', '家賃９月' => '家賃９月', '５００円' => '500円', '1.250,00' => '1.250,00', '' => '') as $text => $plain) {
		pg_assert_same($plain, erp_bank_plain_cell((string) $text), (string) $text);
	}

	pg_assert_same(array('2026-09-23', '2026-09-23', '2026-09-23', ''), array_map('erp_bank_date', array('2026年9月23日', '2026年09月23日 14:05', '2026년 9월 23일', '2026年9月23日 家賃')));
	pg_assert_contains('erp_bank_plain_cell(', implode('', preg_grep('/erp_bank_xls_cell\(\$cell\)/', file(PG_FUNCTIONS_DIR . '/includes/erp/bank_import.php'))), 'a workbook too');
}

function test_erp_bank_files_longer_than_a_statement_can_be()
{
	$csv = function ($lines) {
		$text = 'Date;Description;Amount';

		for ($at = 1; $at <= $lines; $at++) {
			$text .= "\n23.09.2026;Sale " . $at . ';' . $at . ',00';
		}

		return $text;
	};

	$rows = erp_bank_files_test_rows($csv(ERP_BANK_IMPORT_MAX_ROWS - 1));
	pg_assert_same(ERP_BANK_IMPORT_MAX_ROWS, is_array($rows) ? count($rows) : $rows, 'as many as it takes');
	pg_assert_same(erp_bank_too_long(), erp_bank_files_test_rows($csv(ERP_BANK_IMPORT_MAX_ROWS)), 'the last line is not left out in silence');
	pg_assert_same(2, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/bank_import.php'), "'error' => erp_bank_too_long()"), 'a CSV and a workbook');
}

function test_erp_bank_files_opening_row_of_nothing()
{
	$csv = "Date;Description;Debit;Credit;Balance\n01.09.2026;Opening balance;0,00;0,00;0,00\n02.09.2026;Sale;;500,00;500,00\n03.09.2026;Rent;200,00;;300,00";
	$rows = erp_bank_files_test_rows($csv);
	pg_assert_same('Date', $rows[0][0]);
	pg_assert_same(array('2026-09-02 50000 Sale', '2026-09-03 -20000 Rent'), erp_bank_files_test_read($csv));

	// The bank's title block above the heading still goes.
	$rows = erp_bank_files_test_rows("Example Bank;;;;\nAccount;1;;;\n" . $csv);
	pg_assert_same('Date', $rows[0][0]);
	$rows = erp_bank_files_test_rows("Taken on;03.09.2026;;\n02.09.2026;Sale;500,00;500,00\n03.09.2026;Rent;-200,00;300,00");
	pg_assert_same('Taken on', $rows[0][0]);
}
