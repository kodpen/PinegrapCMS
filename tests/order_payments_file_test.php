<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A carrier's list of collected payments read from a file
 * (includes/fn/order_payments_file.php): the file's columns in any language,
 * amounts as any country writes them, an unclear decimal mark that is asked
 * and never guessed, and which lines are recorded and which are left alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_payments_file.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_currency.php');

function order_payments_file_test_table($text)
{
	$path = tempnam(sys_get_temp_dir(), 'pay');
	file_put_contents($path, $text);
	$read = pg_order_payments_file_read($path, 'list.csv');
	unlink($path);

	return $read;
}

// The orders the lines are matched to: id => number, currency, amount, reason.
function order_payments_file_test_reads()
{
	$read = function ($number, $amount, $currency = 'USD', $reason = '') {
		return array('order' => array(), 'number' => $number, 'reason' => $reason, 'invoice' => null, 'currency' => $currency, 'amount' => $amount);
	};

	return array(
		1 => $read('1001', 125000), 2 => $read('1002', 5050), 3 => $read('1003', 0, 'USD', 'paid'), 4 => $read('1004', 900, 'USD', 'cancelled'),
		5 => $read('1005', 2000, 'EUR'), 6 => $read('1006', 125000, 'JPY'),
	);
}

function order_payments_file_test_judge($text, $mark = '', $receipts = false)
{
	$table = order_payments_file_test_table($text)['table'];
	$columns = pg_order_payments_file_columns($table);
	$lines = pg_order_payments_file_lines($table, $columns);
	$found = array('tracking' => array('1zaa1' => array(1), '1zaa2' => array(2), 'both1' => array(1, 2)), 'number' => array('1001' => array(1), '1002' => array(2), '1003' => array(3), '1004' => array(4), '1005' => array(5), '1006' => array(6)));

	return pg_order_payments_file_judge(pg_order_payments_file_match($lines, $found), order_payments_file_test_reads(), array('mark' => $mark, 'base' => 'USD', 'receipts' => $receipts));
}

function test_order_payments_file_reads_an_amount_under_each_decimal_mark()
{
	$cases = array(
		'1250' => array(125000, 125000), '1.250,50' => array(null, 125050), '1,250.50' => array(125050, null), "1'250.50" => array(125050, null),
		'1 250,50' => array(null, 125050), "1\u{202F}250,5" => array(null, 125050), '12.50' => array(1250, null), '12,5' => array(null, 1250),
		'0.250' => array(25, null), '1.250' => array(125, 125000), '1,250' => array(125000, 125), '1.250.000' => array(null, 125000000),
		'1,23,456.50' => array(12345650, null), '12.345' => array(false, 1234500), '-12.50' => array(-1250, null), '(12.50)' => array(-1250, null),
		'12,50-' => array(null, -1250), '250,-' => array(25000, 25000), '.50' => array(50, null),
		"\u{0661}\u{0662}\u{066B}\u{0665}\u{0660}" => array(1250, 1250), "\u{0661}\u{066C}\u{0662}\u{0665}\u{0660}\u{066B}\u{0665}" => array(125050, 125050),
	);

	foreach ($cases as $text => $ways) {
		$read = pg_order_payments_file_amount((string) $text);
		pg_assert_same($ways, array($read['.'], $read[',']), (string) $text);
	}

	foreach (array('', 'abc', '12.5.2026', '10 20', '1.2E+5', '1,2,3', '99999999999999999') as $text) {
		$read = pg_order_payments_file_amount($text);
		pg_assert_same(array(null, null), array($read['.'], $read[',']), $text);
	}
}

function test_order_payments_file_reads_the_currency_beside_an_amount()
{
	foreach (array('1.250,50 TL' => 'TL', 'USD 12.50' => 'USD', '€12,50' => '€', 'T.L. 12,50' => 'T.L.', '12.50' => '') as $text => $currency) {
		pg_assert_same($currency, pg_order_payments_file_amount((string) $text)['currency'], (string) $text);
	}

	pg_assert_same(array('TRY'), pg_order_payments_file_currencies('T.L.'));
	pg_assert_same(array('EUR'), pg_order_payments_file_currencies('eur'));
	pg_assert_true(in_array('CAD', pg_order_payments_file_currencies('$'), true), 'a dollar sign is any dollar');
	pg_assert_same(array(), pg_order_payments_file_currencies(''));
	pg_assert_same(array(''), pg_order_payments_file_currencies('??'), 'a word that is no currency fits no order');
}

function test_order_payments_file_a_number_cell_of_a_workbook_has_no_unclear_mark()
{
	$read = pg_order_payments_file_amount(array('1.25'));
	pg_assert_same(array(125, 125), array($read['.'], $read[',']));
	$read = pg_order_payments_file_amount(array('117.99999999999999'));
	pg_assert_same(11800, $read['.']);
}

function test_order_payments_file_finds_its_columns_in_any_language()
{
	$files = array(
		"Tracking Number,Order No,COD Amount,Currency\n1ZAA1,1001,12.50,USD\n",
		"Takip No;Sipariş Numarası;Tahsilat Tutarı;Para Birimi\n1ZAA1;1001;12,50;TL\n",
		"Sendungsnummer;Bestellnummer;Nachnahmebetrag;Währung\n1ZAA1;1001;12,50;EUR\n",
		"Numéro de suivi\tNuméro de commande\tMontant encaissé\tDevise\n1ZAA1\t1001\t12,50\tEUR\n",
		"Número de seguimiento|Número de pedido|Importe|Moneda\n1ZAA1|1001|12,50|EUR\n",
		"Номер отправления;Номер заказа;Сумма;Валюта\n1ZAA1;1001;12,50;RUB\n",
	);

	foreach ($files as $file) {
		$columns = pg_order_payments_file_columns(order_payments_file_test_table($file)['table']);
		pg_assert_same(array('header' => 0, 'tracking' => 0, 'order' => 1, 'amount' => 2, 'currency' => 3), $columns, $file);
	}
}

function test_order_payments_file_prefers_the_collected_amount_and_steps_over_a_title()
{
	$read = order_payments_file_test_table("Acme Parcel, weekly list\n\nWaybill,Total,Collected Amount (EUR),Fee\n1ZAA1,99.00,12.50,1.00\n");
	$columns = pg_order_payments_file_columns($read['table']);
	pg_assert_same(array('header' => 1, 'tracking' => 0, 'order' => -1, 'amount' => 2, 'currency' => -1), $columns);

	$lines = pg_order_payments_file_lines($read['table'], $columns);
	pg_assert_same(4, $lines[0]['line'], 'the line of the file');
	pg_assert_same('EUR', $lines[0]['currency'], 'the heading names it');
}

function test_order_payments_file_reads_a_two_column_file_with_decimal_commas()
{
	$table = order_payments_file_test_table("1ZAA1;250,00\n1ZAA2;12,50\n")['table'];
	pg_assert_same(array('1ZAA1', '250,00'), $table[0][1]);
	pg_assert_same(-1, pg_order_payments_file_columns($table)['header'], 'no heading line');

	$table = order_payments_file_test_table("sep=;\nTakip No;Tutar\n1ZAA1;250,00\n")['table'];
	pg_assert_same(array(2, array('Takip No', 'Tutar')), $table[0]);
}

function test_order_payments_file_asks_when_the_decimal_mark_is_not_clear()
{
	$file = "Order No;Amount\n1001;1.250\n";
	$asked = order_payments_file_test_judge($file);
	pg_assert_same('1.250', $asked['ask']);
	pg_assert_same(array(), $asked['amounts'], 'nothing is guessed, not even from the order\'s own amount');

	pg_assert_same(array(1 => 125000), order_payments_file_test_judge($file, ',')['amounts']);
	pg_assert_same('differs', order_payments_file_test_judge($file, '.')['lines'][0]['reason']);

	pg_assert_same(array(1 => 125000, 2 => 5050), order_payments_file_test_judge("Order No;Amount\n1001;1.250\n1002;50,50\n")['amounts'], 'another line shows the mark');
	pg_assert_same('1.250', order_payments_file_test_judge("Order No;Amount\n1001;1.250\n1002;50,50\n1003;50.50\n")['ask'], 'two marks in one file');
	pg_assert_same(array(6 => 125000), order_payments_file_test_judge("Order No;Amount\n1006;1.250\n")['amounts'], 'a currency without decimals has no decimal mark');
}

function test_order_payments_file_names_why_a_line_is_left_alone()
{
	$judged = order_payments_file_test_judge("Tracking,Order No,Amount,Currency\n"
		. "1zaa1,,1250.00,USD\n1Z AA1,,1250.00,\n,1002,40.00,\n,1003,10.00,\n,1004,9.00,\n,1005,20.00,USD\n,7777,5.00,\nBOTH1,,5.00,\n"
		. "1ZAA1,1002,50.50,\n1.2E+11,,5.00,\n,1002,0.00,\n,1002,x,\n");

	pg_assert_same(array(1 => 125000), $judged['amounts']);
	pg_assert_same(array('', 'twice', 'differs', 'paid', 'cancelled', 'other_currency', 'not_found', 'several', 'several', 'shortened', 'no_amount', 'unread'), array_column($judged['lines'], 'reason'));
	pg_assert_same(array('USD' => array('count' => 1, 'amount' => 125000)), $judged['sums']);
	pg_assert_same(5050, $judged['lines'][2]['asked'], 'the order\'s own amount is shown beside');

	foreach ($judged['lines'] as $line) {
		pg_assert_true(in_array($line['reason'], array('', 'differs'), true) || (pg_order_payments_file_reason_text($line) !== ''), $line['reason']);
	}
}

function test_order_payments_file_takes_the_line_that_fits_of_two_for_one_order()
{
	$judged = order_payments_file_test_judge("Order No,Amount\n1002,10.00\n1002,50.50\n");
	pg_assert_same(array(2 => 5050), $judged['amounts']);
	pg_assert_same(array('twice', ''), array_column($judged['lines'], 'reason'));
}

function test_order_payments_file_shows_the_files_own_total()
{
	$judged = order_payments_file_test_judge("Order No,Amount\n1001,1250.00\n7777,5.00\nTotal,1255.00\n");
	pg_assert_same(2, count($judged['lines']), 'the total line is no payment');
	pg_assert_same(array('USD' => array('count' => 2, 'amount' => 125500)), $judged['file']);
	pg_assert_same(125500, $judged['total']);

	pg_assert_same(null, order_payments_file_test_judge("Order No,Amount\n1001,1250.00\n")['total']);
}

function test_order_payments_file_total_over_two_currencies_is_no_difference()
{
	$judged = order_payments_file_test_judge("Order No,Amount,Currency\n1001,1250.00,USD\n1005,20.00,EUR\nTotal,1270.00,\n");
	pg_assert_same(2, count($judged['file']), 'never one sum over two currencies');
	pg_assert_same($judged['total'], array_sum(array_column($judged['file'], 'amount')));
}

function test_order_payments_file_records_no_more_than_one_run_takes()
{
	$lines = array();
	$reads = array();

	for ($i = 1; $i <= pg_order_payments_max() + 1; $i++) {
		$lines[] = array('line' => $i, 'order' => (string) $i, 'tracking' => '', 'amount' => '1.00', 'currency' => '', 'order_id' => $i, 'reason' => '');
		$reads[$i] = array('number' => (string) $i, 'reason' => '', 'invoice' => null, 'currency' => 'USD', 'amount' => 100);
	}

	$judged = pg_order_payments_file_judge($lines, $reads, array('mark' => '', 'base' => 'USD', 'receipts' => false));
	pg_assert_same(pg_order_payments_max(), count($judged['amounts']));
	pg_assert_same('too_many', end($judged['lines'])['reason']);
}

function test_order_payments_file_table_goes_through_the_form_and_back()
{
	$table = array(array(1, array('Takip No', 'Tutar')), array(2, array('1ZÇ', array('12.5'))));
	pg_assert_same($table, pg_order_payments_file_unpack(pg_order_payments_file_pack($table)));

	foreach (array(null, '', 'x', array('a'), base64_encode(gzcompress('{"a":1}')), base64_encode(gzcompress('[[1,[{"a":1}]]]')), base64_encode(gzcompress('[["1",["a"]]]'))) as $bad) {
		pg_assert_same(null, pg_order_payments_file_unpack($bad));
	}
}

function test_order_payments_file_reads_a_workbook_with_its_number_cells()
{
	$read = pg_order_payments_file_read(__DIR__ . '/fixtures/sheet_import/rows.xlsx', 'rows.xlsx');
	pg_assert_same('', $read['error']);
	pg_assert_true(count($read['table']) > 1);

	$numbers = 0;
	foreach ($read['table'] as $row) {
		$numbers += count(array_filter($row[1], 'is_array'));
	}
	pg_assert_true($numbers > 0, 'a number cell keeps its kind');
}

function test_order_payments_file_screen_has_no_recording_of_its_own()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_payments.php');
	$module = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_payments_file.php');

	pg_assert_contains('validate_ecommerce_access($user)', $screen);
	pg_assert_contains('validate_token_field()', $screen);
	pg_assert_contains('pg_order_payments_record(', $module);
	pg_assert_false(strpos($module, 'pg_order_record_payment('));
	pg_assert_false(strpos($module, 'erp_post_receipt('));
	pg_assert_contains('import_payments.php', (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_orders.php'));
}

// A backslash at the end of a cell stays in it: the amount beside it, and the
// next line, used to run into the cell.
function test_order_payments_file_keeps_a_backslash_before_a_quote()
{
	$path = tempnam(sys_get_temp_dir(), 'pgo');
	file_put_contents($path, "\"Tracking number\";\"Note \\\";\"Collected amount\"\n\"1ZAA1\";\"C:\\\";\"250,00\"\n\"1ZAA2\";\"a \\\"\"b\"\"\";\"10,50\"\n");
	$rows = array();

	foreach (pg_order_payments_file_csv_rows(fopen($path, 'rb')) as $line => $cells) {
		$rows[$line] = $cells;
	}

	@unlink($path);
	pg_assert_same(array(
		1 => array('Tracking number', 'Note \\', 'Collected amount'),
		2 => array('1ZAA1', 'C:\\', '250,00'),
		3 => array('1ZAA2', 'a \\"b"', '10,50'),
	), $rows);
}
