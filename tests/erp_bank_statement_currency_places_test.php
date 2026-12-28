<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a statement that names its currency away from the lines
 * (includes/erp/bank_currency_places.php): in the amount column's heading,
 * above the table and in a workbook cell's number format. Every statement is
 * made up.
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

// What the screen opens with and what taking it in would answer, for a file
// as it is kept: a CSV's lines, or a workbook's rows.
function erp_bank_places_test_check($raw, $currency = 'TRY', $choices = array(), $stored = null)
{
	$rows = erp_bank_statement_rows($raw, 'auto');
	$stored = array('named' => function_exists('erp_bank_statement_named') ? erp_bank_statement_named($raw, 'auto') : array()) + (($stored === null) ? erp_bank_default_mapping() : $stored);
	$mapping = $choices + erp_bank_screen_mapping($stored, $rows, false, $currency);
	$check = erp_bank_mapping_check($mapping, $rows, false, $currency);
	$check['lines'] = array_column(erp_bank_preview($rows, $check['mapping'], 100, $currency)['lines'], 'amount');

	return $check;
}

function erp_bank_places_test_csv($csv)
{
	return json_encode(array('csv' => explode("\n", $csv)), JSON_UNESCAPED_UNICODE);
}

// A statement of two lines under the heading and the title given.
function erp_bank_places_test_file($heading, $title = '')
{
	return erp_bank_places_test_csv((($title !== '') ? $title . "\n" : '') . 'Date;Description;' . $heading . ";Balance\n23.09.2026;Invoice 1042;1.250,00;1.250,00\n24.09.2026;Rent;-800,00;450,00");
}

function test_erp_bank_places_heading_names_another_currency()
{
	foreach (array('Amount (USD)' => 'USD', 'Amount USD' => 'USD', 'USD Amount' => 'USD', 'Tutar (EUR)' => 'EUR', 'Tutar €' => 'EUR', 'TUTAR (USD)' => 'USD', 'amount_usd' => 'USD', 'AmountUSD' => 'USD', 'TutarEUR' => 'EUR', 'Betrag in EUR' => 'EUR', 'Betrag (Euro)' => 'EUR', 'Amount (US$)' => 'USD', 'Tutar (ABD Doları)' => 'USD') as $heading => $code) {
		$check = erp_bank_places_test_check(erp_bank_places_test_file($heading));

		pg_assert_same(array('col_amount'), array_keys($check['errors']), $heading);
		pg_assert_true(strpos($check['errors']['col_amount'], $code . ' (2)') !== false, $heading . ': the currency of the file');
		pg_assert_true(strpos($check['errors']['col_amount'], 'TRY') !== false, $heading . ': the account\'s');
		pg_assert_same(array($code => 2), $check['others'], $heading);

		pg_assert_same(array(125000, -80000), erp_bank_places_test_check(erp_bank_places_test_file($heading), $code)['lines'], $heading . ': into its own account');
	}
}

function test_erp_bank_places_heading_of_the_account_reads_as_before()
{
	foreach (array('Amount', 'Tutar (TL)', 'Tutar TL', 'TutarTL', 'AmountTRY', 'Amount (TRY)', 'Tutar (₺)', 'Tutar (Lira)', 'Amount ALL', 'TOTAL AMOUNT', 'Tutar (Türk Lirası)', 'Amount (all)', 'Amount (+/-)', 'Tutar (TL Karşılığı)', 'Amount (net)') as $heading) {
		$check = erp_bank_places_test_check(erp_bank_places_test_file($heading));

		pg_assert_same(array(), $check['errors'], $heading);
		pg_assert_same(array(), $check['others'], $heading);
		pg_assert_same(array(125000, -80000), $check['lines'], $heading);
	}

	pg_assert_same(array(), erp_bank_places_test_check(erp_bank_places_test_file('Amount ($)'), 'CAD')['errors'], 'a dollar account');
	pg_assert_same(array(), erp_bank_places_test_check(erp_bank_places_test_file('Amount (£)'), 'EGP')['errors'], 'a pound account');
	pg_assert_same(array(), erp_bank_places_test_check(erp_bank_places_test_file('Amount (USD)'), '')['errors'], 'no currency known');
}

function test_erp_bank_places_heading_not_certain_is_asked()
{
	foreach (array('Amount ($)', 'Amount (Dollar)', 'Amount (USD/EUR)', 'Beløp (kr)') as $heading) {
		$raw = erp_bank_places_test_file($heading);
		$check = erp_bank_places_test_check($raw);
		$field = erp_bank_currency_field(-1, erp_bank_currency_key($heading));

		pg_assert_same(array($field), array_keys($check['errors']), $heading);
		pg_assert_true(strpos($check['errors'][$field], $heading) !== false, $heading);

		$own = erp_bank_places_test_check($raw, 'TRY', array('currencies' => array(erp_bank_currency_key($heading) => 'own')));
		pg_assert_same(array(), $own['errors'], $heading);
		pg_assert_same(array(125000, -80000), $own['lines'], $heading);

		$other = erp_bank_places_test_check($raw, 'TRY', array('currencies' => array(erp_bank_currency_key($heading) => 'other')));
		pg_assert_same(array($heading => 2), $other['others']);
		pg_assert_same(array('col_amount'), array_keys($other['errors']));
	}
}

function test_erp_bank_places_a_cell_goes_before_its_heading()
{
	$raw = erp_bank_places_test_csv("Date;Description;Amount (USD)\n23.09.2026;Invoice 1042;1.250,00 TL\n24.09.2026;Rent;-800,00");
	$check = erp_bank_places_test_check($raw, 'TRY', array('sign' => 'plus_in'));

	pg_assert_same(array(125000), $check['lines']);
	pg_assert_same(array('USD' => 1), $check['others']);
}

function test_erp_bank_places_two_amount_columns()
{
	$raw = erp_bank_places_test_csv("Date;Description;Amount (USD);Amount (TRY)\n23.09.2026;Invoice 1042;100,00;4.100,00\n24.09.2026;Rent;-20,00;-820,00");

	pg_assert_same(array(410000, -82000), erp_bank_places_test_check($raw, 'TRY', array('sign' => 'plus_in'))['lines']);
	pg_assert_same(array(10000, -2000), erp_bank_places_test_check($raw, 'USD', array('sign' => 'plus_in'))['lines']);

	$raw = erp_bank_places_test_csv("Date;Description;Debit (USD);Credit (USD);Debit (TL);Credit (TL)\n23.09.2026;Invoice 1042;;100,00;;4.100,00\n24.09.2026;Rent;20,00;;820,00;");
	pg_assert_same(array(410000, -82000), erp_bank_places_test_check($raw)['lines']);

	// A fee is no amount because the amount is in dollars.
	$raw = erp_bank_places_test_csv("Date;Description;Fee;Amount (USD)\n23.09.2026;Invoice 1042;1,00;100,00\n24.09.2026;Rent;1,00;-20,00");
	pg_assert_same(array(), erp_bank_places_test_check($raw, 'TRY', array('sign' => 'plus_in'))['lines']);
}

function test_erp_bank_places_title_names_another_currency()
{
	foreach (array("Example Bank;;\nCurrency: USD" => 'USD', "Currency;EUR\nPeriod;01.09.2026 - 30.09.2026" => 'EUR', 'Währung: EUR' => 'EUR', 'Kontowährung;EUR;' => 'EUR', 'Hesap Para Birimi: USD' => 'USD', "Döviz Cinsi :;;USD" => 'USD', 'Hesap türü: USD' => 'USD', 'Currency=US Dollar' => 'USD') as $title => $code) {
		$raw = erp_bank_places_test_file('Amount', $title);
		$check = erp_bank_places_test_check($raw);

		pg_assert_same(array('col_amount'), array_keys($check['errors']), $title);
		pg_assert_same(array($code => 2), $check['others'], $title);
		pg_assert_same(array(125000, -80000), erp_bank_places_test_check($raw, $code)['lines'], $title);
	}

	pg_assert_same(array(), erp_bank_places_test_check(erp_bank_places_test_file('Amount (TRY)', 'Currency: USD'))['others'], 'the heading is nearer');
}

function test_erp_bank_places_title_without_another_currency()
{
	foreach (array('Currency: TRY', 'Hesap türü: TL', 'Para Birimi;TL', "Exchange rate USD: 41,20", 'Branch: Example', "Currency: TRY\nBalance: 10,00 USD", 'Customer: Euro Example Ltd', 'Hesap adı: Örnek Ltd', 'Original currency: USD') as $title) {
		$check = erp_bank_places_test_check(erp_bank_places_test_file('Amount', $title));

		pg_assert_same(array(), $check['errors'], $title);
		pg_assert_same(array(125000, -80000), $check['lines'], $title);
	}
}

function test_erp_bank_places_title_not_certain_is_asked()
{
	foreach (array('Currency: $', 'Currency: USD/EUR', 'Closing balance: 450,00 USD', 'Vadesiz USD Hesabı', 'Hesap: 1234 USD') as $title) {
		$raw = erp_bank_places_test_file('Amount', $title);
		$check = erp_bank_places_test_check($raw);

		pg_assert_same(1, count($check['errors']), $title);
		$field = (string) key($check['errors']);
		pg_assert_same(0, strpos($field, 'side_c'), $title);

		$asked = erp_bank_currency_asked(erp_bank_statement_rows($raw, 'auto'), $check['mapping'], 'TRY');
		pg_assert_same(1, count($asked), $title);
		pg_assert_same(2, current($asked)['lines'], $title);

		$own = erp_bank_places_test_check($raw, 'TRY', array('currencies' => array(key($asked) => 'own')));
		pg_assert_same(array(), $own['errors'], $title);
		pg_assert_same(array(125000, -80000), $own['lines'], $title);
	}
}

function test_erp_bank_places_currency_column_goes_before_the_title()
{
	$raw = erp_bank_places_test_csv("Currency: USD\nDate;Description;Amount;Currency\n23.09.2026;Invoice 1042;1.250,00;TRY\n24.09.2026;Rent;-800,00;");
	$check = erp_bank_places_test_check($raw, 'TRY', array('sign' => 'plus_in'));

	pg_assert_same(array(125000), $check['lines']);
	pg_assert_same(array('USD' => 1), $check['others'], 'an empty cell is what the file says above');
}

function test_erp_bank_places_a_workbook_keeps_what_its_title_named()
{
	$all = array(array('Example Bank'), array('Customer', 'Example Ltd'), array('Currency:', 'USD'), array('Date', 'Description', 'Amount', 'Balance'), array('2026-09-23', 'Invoice 1042', '1250.00', '1250.00'), array('2026-09-24', 'Rent', '-800.00', '450.00'));
	$raw = erp_bank_statement_raw(array('rows' => erp_bank_rows_from_heading($all), 'named' => erp_bank_title_currencies($all), 'error' => ''));

	pg_assert_same(false, strpos($raw, 'Example Ltd'), 'nothing else of the title');
	pg_assert_same(array_slice($all, 3), erp_bank_statement_rows($raw, 'auto'));
	pg_assert_same(false, erp_bank_statement_is_csv($raw));
	pg_assert_same(array('USD' => 2), erp_bank_places_test_check($raw)['others']);

	// Without one the rows are kept as they always were.
	pg_assert_same(json_encode(array(array('a'))), erp_bank_statement_raw(array('rows' => array(array('a')), 'named' => array(), 'error' => '')));
}

function test_erp_bank_places_the_last_files_title_is_not_kept()
{
	$stored = erp_bank_places_test_check(erp_bank_places_test_file('Amount', 'Currency: USD'), 'USD')['mapping'];
	$check = erp_bank_places_test_check(erp_bank_places_test_file('Amount'), 'USD', array(), $stored);

	pg_assert_same(array(), $check['errors']);
	pg_assert_same(array(), $check['mapping']['named']);
}

function test_erp_bank_places_format_codes()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/sheet_read.php');

	foreach (array(
		'[$€-407]#,##0.00' => '€', '#,##0.00 [$USD]' => 'USD', '#,##0.00\ [$€-1];[Red]-#,##0.00\ [$€-1]' => '€', '_-* #,##0.00 "TL"_-;-* #,##0.00 "TL"_-;_-* "-"?? "TL"_-;_-@_-' => 'TL',
		'"$"#,##0.00' => '$', '$#,##0.00' => '$', '#,##0.00\ "€"' => '€', '#,##0.00\ \€' => '€', '[$$-409]#,##0.00' => '$', '#,##0.00 [$kr-41D]' => 'SEK', '#,##0.00 [$kr-414]' => 'NOK', '[$CHF-807] #,##0.00' => 'CHF',
		'#,##0.00' => '', 'General' => '', '[$-409]#,##0.00' => '', '0.00%' => '', '[Red]-#,##0.00' => '', '[$-F800]dddd' => '', '#,##0.00 "€";#,##0.00 "$"' => '', '0 "kg"' => 'kg',
	) as $code => $text) {
		pg_assert_same($text, pg_sheet_format_currency($code), $code);
	}
}

function test_erp_bank_places_format_of_a_cell()
{
	$cell = function ($value, $currency) {
		return erp_bank_xls_cell(array('t' => 'n', 'v' => $value, 'currency' => $currency));
	};

	pg_assert_same('1250.50 EUR', $cell('1250.5', '€'));
	pg_assert_same('-800 USD', $cell('-800', 'USD'));
	pg_assert_same('1250 TRY', $cell('1250', 'TL'));
	pg_assert_same('1250 $', $cell('1250', '$'));
	pg_assert_same('1250 £', $cell('1250', '£'), 'sterling or another pound');

	foreach (array('kg', 'Adet', 'kr', '', '€/$') as $text) {
		pg_assert_same('1250', $cell('1250', $text), $text);
	}

	$rows = array(array('Date', 'Description', 'Amount'), array('2026-09-23', 'Invoice 1042', '1250.50 EUR'), array('2026-09-24', 'Rent', '-800 $'));
	$raw = json_encode($rows, JSON_UNESCAPED_UNICODE);
	$check = erp_bank_places_test_check($raw, 'TRY', array('sign' => 'plus_in'));
	pg_assert_same(array(erp_bank_currency_field(-1, '$')), array_keys($check['errors']), 'a dollar sign beside an amount of a lira account');
	pg_assert_same(array('EUR' => 1), $check['others']);
	pg_assert_same(array(-80000), erp_bank_places_test_check($raw, 'USD', array('sign' => 'plus_in'))['lines']);
}

function test_erp_bank_places_formats_of_a_workbook()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/sheet_read.php');

	$path = tempnam(sys_get_temp_dir(), 'pgb') . '.xlsx';
	$zip = new ZipArchive();
	$zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
	$zip->addFromString('xl/workbook.xml', '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="A" sheetId="1" r:id="rId1"/></sheets></workbook>');
	$zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
	$zip->addFromString('xl/styles.xml', '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="2"><numFmt numFmtId="170" formatCode="[$€-407]#,##0.00"/><numFmt numFmtId="171" formatCode="yyyy-mm-dd"/></numFmts><cellXfs count="3"><xf numFmtId="0"/><xf numFmtId="170"/><xf numFmtId="171"/></cellXfs></styleSheet>');
	$text = function ($text) {
		return '<c t="inlineStr"><is><t>' . $text . '</t></is></c>';
	};
	$zip->addFromString('xl/worksheets/sheet1.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
		. '<row>' . $text('Hesap Para Birimi') . $text('EUR') . '</row><row>' . $text('Date') . $text('Description') . $text('Amount') . '</row>'
		. '<row><c s="2"><v>46288</v></c>' . $text('Invoice 1042') . '<c s="1"><v>1250</v></c></row><row><c s="2"><v>46289</v></c>' . $text('Rent') . '<c><v>-800</v></c></row></sheetData></worksheet>');
	$zip->close();
	$read = erp_bank_read_file($path, 'statement.xlsx');
	unlink($path);

	pg_assert_same('', $read['error']);
	pg_assert_same(array('1250 EUR', '-800'), array($read['rows'][1][2], $read['rows'][2][2]));
	pg_assert_same(array('EUR' => 2), erp_bank_places_test_check(erp_bank_statement_raw($read), 'TRY', array('sign' => 'plus_in'))['others']);
	pg_assert_same(array(125000, -80000), erp_bank_places_test_check(erp_bank_statement_raw($read), 'EUR', array('sign' => 'plus_in'))['lines']);
}

function test_erp_bank_places_question_does_not_hang_on_the_currency_column()
{
	$stored = array('date' => 0, 'description' => 1, 'amount' => 2, 'balance' => 3, 'currency' => 4, 'sign' => 'plus_in', 'sign_asked' => true) + erp_bank_default_mapping();
	$check = erp_bank_places_test_check(erp_bank_places_test_file('Amount ($)'), 'TRY', array(), $stored);

	pg_assert_same(-1, $check['mapping']['currency'], 'the last file had a fifth column');
	pg_assert_same(array(erp_bank_currency_field(-1, 'amount ($)')), array_keys($check['errors']));
}

function test_erp_bank_places_format_of_an_old_workbook()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/sheet_read.php');

	$error = '';
	$rows = iterator_to_array(pg_sheet_rows(dirname(__FILE__) . '/fixtures/sheet_read/book.xls', 'xls', $error));

	pg_assert_same(array('t' => 'n', 'v' => '1234.56', 'currency' => '₺'), $rows[7][1]);
	pg_assert_same('1234.56 TRY', erp_bank_xls_cell($rows[7][1]));
}

function test_erp_bank_places_the_nearest_place_speaks()
{
	// The Currency column goes before the heading, line by line.
	$raw = erp_bank_places_test_csv("Date;Description;Amount (USD);Currency\n23.09.2026;Invoice 1042;1.250,00;TRY\n24.09.2026;Rent;-800,00;\n25.09.2026;Fee;-5,00;EUR");
	$check = erp_bank_places_test_check($raw, 'TRY', array('sign' => 'plus_in'));
	pg_assert_same(array(125000), $check['lines']);
	pg_assert_same(array('USD' => 1, 'EUR' => 1), $check['others']);
	pg_assert_same(array(-80000), erp_bank_places_test_check($raw, 'USD', array('sign' => 'plus_in'))['lines'], 'the empty cell is the heading\'s');

	// The heading goes before the title.
	$raw = erp_bank_places_test_file('Amount (EUR)', 'Currency: USD');
	pg_assert_same(array('EUR' => 2), erp_bank_places_test_check($raw)['others']);
	pg_assert_same(array(125000, -80000), erp_bank_places_test_check($raw, 'EUR')['lines']);
	pg_assert_same(array('EUR' => 2), erp_bank_places_test_check($raw, 'USD')['others']);
}

function test_erp_bank_places_a_peso_account_takes_the_dollar_sign()
{
	$files = array(erp_bank_places_test_file('Amount ($)'), erp_bank_places_test_file('Amount', 'Moneda: $'),
		erp_bank_places_test_csv("Date;Description;Amount;Balance\n23.09.2026;Invoice 1042;\$1.250,00;\$1.250,00\n24.09.2026;Rent;-\$800,00;\$450,00"));

	foreach (array('MXN', 'ARS', 'CLP', 'COP', 'UYU', 'DOP', 'CUP', 'USD') as $currency) {
		foreach ($files as $index => $raw) {
			$check = erp_bank_places_test_check($raw, $currency);
			pg_assert_same(array(), $check['errors'], $currency . ' ' . $index);
			pg_assert_same(array(125000, -80000), $check['lines'], $currency . ' ' . $index);
		}
	}

	foreach ($files as $index => $raw) {
		pg_assert_same(1, count(erp_bank_places_test_check($raw, 'PHP')['errors']), 'a peso with a sign of its own ' . $index);
	}
}
