<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the guess of a bank statement's columns
 * (includes/erp/bank_guess.php): headings in several languages, files
 * without headings, one amount column and two, the running balance, the
 * date order and the decimal mark by the whole column, what is left for the
 * person to choose, and the preview. Every statement here is made up.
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

function erp_bank_guess_test_rows($csv, $separator = 'auto')
{
	return erp_bank_statement_rows(json_encode(array('csv' => explode("\n", trim($csv))), JSON_UNESCAPED_UNICODE), $separator);
}

// date, description, amount, debit, credit, balance of the guess.
function erp_bank_guess_test_columns($guess)
{
	return array($guess['date'], $guess['description'], $guess['amount'], $guess['debit'], $guess['credit'], $guess['balance']);
}

function erp_bank_guess_test_same($expected, $csv, $what, $card = false)
{
	$guess = erp_bank_guess(erp_bank_guess_test_rows($csv), $card);
	pg_assert_same($expected, erp_bank_guess_test_columns($guess), $what);

	return $guess;
}

// Heading rows of one amount column: the values are the same, only the words
// differ. Too few lines for the balance to prove anything.
function test_erp_bank_guess_headings_one_amount()
{
	$headings = array(
		'en' => 'Date;Description;Amount;Balance',
		'en long' => 'Transaction Date;Transaction Details;Amount in account currency;Running balance',
		'tr' => 'İŞLEM TARİHİ;AÇIKLAMA;TUTAR;BAKİYE',
		'tr plain' => 'Tarih;Aciklama;Islem Tutari;Kalan',
		'de' => 'Buchungstag;Verwendungszweck;Betrag (EUR);Saldo nach Buchung',
		'fr' => 'Date opération;Libellé;Montant;Solde',
		'es' => 'Fecha;Concepto;Importe;Saldo',
		'it' => 'Data operazione;Descrizione;Importo;Saldo',
		'pt' => 'Data;Descrição;Valor;Saldo',
		'nl' => 'Boekdatum;Omschrijving;Bedrag;Saldo',
		'pl' => 'Data księgowania;Tytuł;Kwota;Saldo po operacji',
		'sv' => 'Bokföringsdag;Text;Belopp;Saldo',
		'da' => 'Dato;Tekst;Beløb;Saldo',
		'cs' => 'Datum;Popis;Částka;Zůstatek',
		'hu' => 'Dátum;Közlemény;Összeg;Egyenleg',
		'ru' => 'Дата;Назначение платежа;Сумма;Остаток',
		'el' => 'Ημερομηνία;Περιγραφή;Ποσό;Υπόλοιπο',
	);

	foreach ($headings as $language => $heading) {
		$guess = erp_bank_guess_test_same(array(0, 1, 2, -1, -1, 3), $heading . "\n23.09.2026;Invoice 1042;1.250,00;5.000,00\n24.09.2026;Rent;-800,00;4.200,00", $language);
		pg_assert_same(true, $guess['header'], $language . ': heading row');
	}
}

function test_erp_bank_guess_headings_two_amounts()
{
	$headings = array(
		'en' => 'Date;Description;Money Out;Money In',
		'en 2' => 'Date;Details;Debit;Credit',
		'tr' => 'Tarih;Açıklama;Borç;Alacak',
		'tr 2' => 'Tarih;Açıklama;Çıkan Tutar;Giren Tutar',
		'de' => 'Datum;Verwendungszweck;Soll;Haben',
		'de 2' => 'Datum;Verwendungszweck;Umsatz Soll;Umsatz Haben',
		'fr' => 'Date;Libellé;Débit;Crédit',
		'es' => 'Fecha;Concepto;Cargos;Abonos',
		'es 2' => 'Fecha;Concepto;Debe;Haber',
		'it' => 'Data;Causale;Dare;Avere',
		'it 2' => 'Data;Causale;Uscite;Entrate',
		'pt' => 'Data;Descrição;Débito;Crédito',
		'nl' => 'Datum;Omschrijving;Af;Bij',
		'pl' => 'Data;Opis operacji;Obciążenia;Uznania',
		'no' => 'Dato;Forklaring;Ut fra konto;Inn på konto',
		'one unknown' => 'Date;Description;Withdrawals;Zzz',
	);

	foreach ($headings as $language => $heading) {
		erp_bank_guess_test_same(array(0, 1, -1, 2, 3, -1), $heading . "\n23.09.2026;Invoice 1042;;1.250,00\n24.09.2026;Rent;800,00;", $language);
	}

	// The order of the two follows the heading, not the place.
	erp_bank_guess_test_same(array(0, 1, -1, 3, 2, -1), "Date;Description;Paid in;Paid out\n23.09.2026;Invoice 1042;1.250,00;\n24.09.2026;Rent;0,00;800,00", 'paid in first');
	// A month with no money in still has its column, and an opening balance
	// is a line in neither.
	erp_bank_guess_test_same(array(0, 1, -1, 2, 3, 4), "Date;Description;Debit;Credit;Balance\n22.09.2026;Opening balance;;;900,00\n23.09.2026;Fee;5,00;;895,00\n24.09.2026;Rent;800,00;;95,00", 'nothing came in');
}

// A heading is believed only where the values agree with it.
function test_erp_bank_guess_heading_words()
{
	pg_assert_same('amount', erp_bank_heading_kind('Debit/Credit', 'money'));
	pg_assert_same('amount', erp_bank_heading_kind('Money in / out', 'money'));
	pg_assert_same('amount', erp_bank_heading_kind('Amount in EUR', 'money'), '"in" inside a heading');
	pg_assert_same('other', erp_bank_heading_kind('Original amount', 'money'));
	pg_assert_same('other', erp_bank_heading_kind('İşlem No', 'money'));
	pg_assert_same('credit', erp_bank_heading_kind(" CRE\u{0301}DIT ", 'money'), 'a mark of its own');
	pg_assert_same(null, erp_bank_heading_kind('Quux', 'money'));
	pg_assert_same(null, erp_bank_heading_kind('', 'date'));

	$guess = erp_bank_guess(erp_bank_guess_test_rows("Amount;Date;Description\n23.09.2026;1.250,00;Invoice 1042\n24.09.2026;-800,00;Rent for the shop"));
	pg_assert_same(array(0, 2, 1), array($guess['date'], $guess['description'], $guess['amount']), 'headings over the wrong columns');
}

function test_erp_bank_guess_two_dates()
{
	$rows = "\n23.09.2026;22.09.2026;Invoice 1042;1.250,00\n24.09.2026;24.09.2026;Rent;-800,00";
	erp_bank_guess_test_same(array(1, 2, 3, -1, -1, -1), 'Value date;Booking date;Description;Amount' . $rows, 'the value date is not taken');
	erp_bank_guess_test_same(array(0, 2, 3, -1, -1, -1), 'Buchungsdatum;Wertstellung;Verwendungszweck;Betrag' . $rows, 'German');
	erp_bank_guess_test_same(array(0, 2, 3, -1, -1, -1), 'Tarih;Valör;Açıklama;Tutar' . $rows, 'Turkish');
	erp_bank_guess_test_same(array(-1, 2, 3, -1, -1, -1), trim($rows), 'no headings and two different days: not chosen');
	erp_bank_guess_test_same(array(0, 2, 3, -1, -1, -1), "23.09.2026 10:15;23.09.2026;Invoice 1042;1.250,00\n24.09.2026 09:00;24.09.2026;Rent paid;-800,00", 'the same days');
}

function test_erp_bank_guess_without_headings()
{
	$guess = erp_bank_guess_test_same(array(0, 2, 3, -1, -1, 4), "23.09.2026;1001;Invoice 1042;1.250,00;5.000,00\n24.09.2026;1002;Rent for the shop;-800,00;4.200,00\n25.09.2026;1003;Transfer fee;-8,50;4.191,50", 'one amount and a balance');
	pg_assert_same(false, $guess['header'], 'the first line is a line');

	// Newest line first.
	erp_bank_guess_test_same(array(0, 1, 2, -1, -1, 3), "25.09.2026;Transfer fee;-8,50;4.191,50\n24.09.2026;Rent for the shop;-800,00;4.200,00\n23.09.2026;Invoice 1042;1.250,00;5.000,00", 'newest first');
	// Two columns, one always empty: only the balance says which is which.
	erp_bank_guess_test_same(array(0, 1, -1, 3, 2, 4), "23.09.2026;Invoice 1042;1.250,00;;5.000,00\n24.09.2026;Rent for the shop;;800,00;4.200,00\n25.09.2026;Transfer fee;;8,50;4.191,50", 'two columns and a balance');
	$guess = erp_bank_guess_test_same(array(0, 1, -1, -1, -1, -1), "23.09.2026;Invoice 1042;1.250,00;\n24.09.2026;Rent for the shop;;800,00", 'two columns alone are not told apart');
	pg_assert_same('two_ways', $guess['why']);
	erp_bank_guess_test_same(array(0, 1, -1, 2, 3, -1), "23.09.2026;Invoice 1042;;1.250,00\n24.09.2026;Rent for the shop;-800,00;", 'the minus tells them apart');
	erp_bank_guess_test_same(array(0, 1, 2, -1, -1, -1), "23.09.2026;Invoice 1042;1.250,00\n24.09.2026;Rent for the shop;-800,00", 'one signed column');
	// Two columns of amounts and nothing that says which is the balance.
	erp_bank_guess_test_same(array(0, 1, -1, -1, -1, -1), "23.09.2026;Invoice 1042;1.250,00;-300,00\n24.09.2026;Rent for the shop;-800,00;77,00", 'no proof');
}

function test_erp_bank_guess_minus_behind_and_brackets()
{
	foreach (array('800,00-', '(800,00)', '800,00 TL-', '-₺800,00', 'EUR -800,00', "\u{2212}800,00") as $out) {
		$guess = erp_bank_guess_test_same(array(0, 1, 2, -1, -1, -1), "Date;Description;Amount\n23.09.2026;Invoice 1042;1.250,00\n24.09.2026;Rent;" . $out, $out);
		$line = erp_bank_line_read(array('24.09.2026', 'Rent', $out), $guess);
		pg_assert_same(-80000, $line['amount'], $out);
	}
}

// Amounts without a minus do not say which way the money went.
function test_erp_bank_guess_no_minus()
{
	$guess = erp_bank_guess_test_same(array(0, 1, 2, -1, -1, -1), "Date;Description;Amount\n23.09.2026;Invoice 1042;1.250,00\n24.09.2026;Rent;800,00", 'the column is known, its plus is not');
	pg_assert_same(array('', 'no_minus'), array($guess['sign'], $guess['why']));
	// All money in, and the balance says so.
	$guess = erp_bank_guess_test_same(array(0, 1, 2, -1, -1, 3), "Date;Description;Amount;Balance\n23.09.2026;Invoice 1042;100,00;1.100,00\n24.09.2026;Invoice 1043;50,00;1.150,00\n25.09.2026;Invoice 1044;25,00;1.175,00", 'the balance rises');
	pg_assert_same('plus_in', $guess['sign']);
	$guess = erp_bank_guess_test_same(array(0, 1, 2, -1, -1, 3), "Date;Description;Amount;Balance\n23.09.2026;Fee;100,00;900,00\n24.09.2026;Fee;50,00;850,00\n25.09.2026;Fee;25,00;825,00", 'the balance falls');
	pg_assert_same('plus_out', $guess['sign']);
	// Headings and balance say opposite things.
	erp_bank_guess_test_same(array(0, 1, -1, -1, -1, 4), "Date;Description;Credit;Debit;Balance\n23.09.2026;A;100,00;;900,00\n24.09.2026;B;;50,00;950,00\n25.09.2026;C;25,00;;925,00", 'against the balance');
}

function test_erp_bank_guess_credit_card()
{
	$csv = "Date;Description;Amount\n23.09.2026;Fuel;100,00\n24.09.2026;Payment, thank you;-500,00";
	$guess = erp_bank_guess_test_same(array(0, 1, 2, -1, -1, -1), $csv, 'a purchase written as a plus', true);
	pg_assert_same(array('', 'card'), array($guess['sign'], $guess['why']));
	erp_bank_guess_test_same(array(0, 1, -1, 2, 3, -1), "Date;Description;Debit;Credit\n23.09.2026;Fuel;100,00;\n24.09.2026;Payment;;500,00", 'two headings', true);
}

function test_erp_bank_guess_other_money_columns()
{
	erp_bank_guess_test_same(array(0, 1, 3, -1, -1, -1), "Date;Description;Fee;Amount;Exchange rate\n23.09.2026;Invoice 1042;-1,00;1.250,00;41,2500\n24.09.2026;Rent;-2,00;-800,00;41,3000", 'a fee and a rate');
	erp_bank_guess_test_same(array(0, 2, 3, -1, -1, -1), "Date,Currency,Payee and purpose,Amount\n23/09/2026,EUR,Invoice 1042,\"1,250.00\"\n24/09/2026,EUR,Rent for the shop,-800.00", 'a currency is no description');
	erp_bank_guess_test_same(array(0, -1, 3, -1, -1, -1), "Date;Zzz;Yyy;Amount\n23.09.2026;Invoice 1042;Quarter one;1.250,00\n24.09.2026;Rent shop;Quarter two;-800,00", 'two texts of one length');
}

// The bank's address and the period over the headings.
function test_erp_bank_guess_title_block()
{
	$guess = erp_bank_guess_test_same(array(0, 1, 2, -1, -1, 3), "Example Bank, 1 Sample Street, 10115 Sampletown\nStatement;01.09.2026;30.09.2026\nDatum;Verwendungszweck;Betrag;Saldo\n23.09.2026;Rechnung 1042;1.250,00;5.000,00\n24.09.2026;Miete;-800,00;4.200,00", 'title block');
	pg_assert_same(true, $guess['header']);
}

function test_erp_bank_guess_date_order()
{
	$order = function ($cells) {
		$read = erp_bank_date_order(array_map(function ($cell) { return array($cell); }, $cells), 0);

		return array('order' => $read['order'], 'open' => $read['open']);
	};

	pg_assert_same(array('order' => 'dmy', 'open' => true), $order(array('Date', '03/04/2026', '23/04/2026')), 'a day above twelve');
	pg_assert_same(array('order' => 'mdy', 'open' => true), $order(array('03/04/2026', '04/23/2026')), 'month first');
	pg_assert_same(array('order' => '', 'open' => true), $order(array('03/04/2026', '05/04/2026')), 'open');
	pg_assert_same(array('order' => '', 'open' => false), $order(array('04/04/2026', '05/05/2026')), 'the same day either way');
	pg_assert_same(array('order' => 'dmy', 'open' => true), $order(array('03.04.2026', '05.04.2026')), 'points are day first');
	pg_assert_same(array('order' => '', 'open' => true), $order(array('03.04.2026', '04.23.2026')), 'a cell that says otherwise is asked about');
	pg_assert_same(array('order' => '', 'open' => false), $order(array('2026-04-03')), 'year first');
	pg_assert_same(array('order' => '', 'open' => true), $order(array('03/04/2026', '23/04/2026', '04/23/2026')), 'both ways');
}

function test_erp_bank_guess_decimal_mark()
{
	$mark = function ($cells) {
		return erp_bank_decimal_mark(array_map(function ($cell) { return array($cell); }, $cells), array(0));
	};

	pg_assert_same(array('mark' => 'comma', 'open' => true), $mark(array('Amount', '1.234', '10,50')));
	pg_assert_same(array('mark' => 'point', 'open' => true), $mark(array('1,234', '10.50')));
	pg_assert_same(array('mark' => 'point', 'open' => true), $mark(array('1,234', '1,234,567')), 'thousands twice');
	pg_assert_same(array('mark' => 'point', 'open' => true), $mark(array('1.250', '0.500')), 'three decimals');
	pg_assert_same(array('mark' => '', 'open' => true), $mark(array('1,234', '500')), 'open');
	pg_assert_same(array('mark' => '', 'open' => false), $mark(array('1234', '500')), 'nothing to ask');
	pg_assert_same(array('mark' => '', 'open' => true), $mark(array('1,234', '10,50', '10.50')), 'both marks');

	pg_assert_same(123400, erp_bank_amount('1,234'), 'alone: thousands, as before');
	pg_assert_same(123400, erp_bank_amount('1,234', 'point'));
	pg_assert_same(-123, erp_bank_amount('-1,234', 'comma'));
	pg_assert_same(124, erp_bank_amount('1,235', 'comma'), 'rounded');
	pg_assert_same(200, erp_bank_amount('1.999', 'point'), 'carried over');
	pg_assert_same(123456789, erp_bank_amount('1,234,567.891', 'point'));
	pg_assert_same(1050, erp_bank_amount('10,50', 'point'), 'reads one way only');
	pg_assert_same(123456700, erp_bank_amount('1.234.567', 'point'), 'twice is thousands');
}

// What the file leaves open is asked, in the guess and again when the
// choices come back.
function test_erp_bank_guess_asks_what_is_open()
{
	$rows = erp_bank_guess_test_rows("Date;Description;Amount\n03/04/2026;Invoice 1042;1,234\n05/04/2026;Rent;-800");
	$guess = erp_bank_guess($rows);
	pg_assert_same(array('', true, '', true), array($guess['date_order'], $guess['date_open'], $guess['decimal'], $guess['decimal_open']));

	$chosen = array('header' => true, 'date' => 0, 'description' => 1, 'amount' => 2, 'debit' => -1, 'credit' => -1, 'date_order' => '', 'decimal' => '', 'sign' => 'plus_in');
	pg_assert_same(array('date_order', 'decimal'), array_keys(erp_bank_mapping_check($chosen, $rows)['errors']));

	$check = erp_bank_mapping_check(array('date_order' => 'mdy', 'decimal' => 'comma') + $chosen, $rows);
	pg_assert_same(array(), $check['errors']);
	pg_assert_same(array('date' => '2026-03-04', 'amount' => 123, 'description' => 'Invoice 1042'), erp_bank_line_read($rows[1], $check['mapping']));

	// The balance beside the amounts settles the mark.
	$rows = erp_bank_guess_test_rows("Date;Description;Amount;Balance\n13/04/2026;Invoice 1042;1,234;5,000.50\n15/04/2026;Rent;-800;4,200.50");
	$check = erp_bank_mapping_check($chosen, $rows);
	pg_assert_same(array(array(), 'dmy', 'point'), array($check['errors'], $check['mapping']['date_order'], $check['mapping']['decimal']));

	// The balance column chosen as the amount is a column like any other.
	$rows = erp_bank_guess_test_rows("Date;Description;Balance\n13/04/2026;Invoice 1042;1,234\n15/04/2026;Rent;-1,800");
	pg_assert_same(array('decimal'), array_keys(erp_bank_mapping_check($chosen, $rows)['errors']));
}

function test_erp_bank_guess_remembered_columns_win()
{
	$rows = erp_bank_guess_test_rows("Date;Value date;Description;Amount\n03/04/2026;02/04/2026;Invoice 1042;1.250,00\n05/04/2026;05/04/2026;Rent;-800,00");
	$stored = array('header' => true, 'date' => 1, 'description' => -1, 'amount' => 3, 'debit' => -1, 'credit' => -1, 'date_order' => 'mdy', 'separator' => 'semicolon', 'sign' => 'plus_in');
	$screen = erp_bank_screen_mapping($stored, $rows);
	pg_assert_same(array(1, -1, 3), array($screen['date'], $screen['description'], $screen['amount']));
	pg_assert_same(array(true, array(), 'mdy', false, 'semicolon'), array($screen['remembered'], $screen['guessed'], $screen['date_order'], $screen['date_open'], $screen['separator']));

	// A file that says how its dates are written is read that way.
	$rows[2][1] = '23/04/2026';
	pg_assert_same('dmy', erp_bank_screen_mapping($stored, $rows)['date_order']);

	// Columns that read no line of this file are guessed anew.
	$screen = erp_bank_screen_mapping(array('date' => 2, 'amount' => 3) + $stored, $rows);
	pg_assert_same(array(false, 0, 2, 3), array($screen['remembered'], $screen['date'], $screen['description'], $screen['amount']));

	// A separator alone is no remembered choice.
	$screen = erp_bank_screen_mapping(array('separator' => 'semicolon') + erp_bank_default_mapping(), $rows);
	pg_assert_same(array(false, array('date', 'description', 'amount'), 'semicolon'), array($screen['remembered'], $screen['guessed'], $screen['separator']));
}

function test_erp_bank_guess_preview()
{
	$rows = erp_bank_guess_test_rows("Date;Description;Debit;Credit\n23.09.2026;Invoice 1042;;1.250,00\n24.09.2026;Rent;800,00;\n;Total;800,00;1.250,00");
	$preview = erp_bank_preview($rows, erp_bank_guess($rows), 1);
	pg_assert_same(array('lines' => array(array('date' => '2026-09-23', 'amount' => 125000, 'description' => 'Invoice 1042')), 'read' => 2, 'left' => 1), $preview);
}

function test_erp_bank_guess_nothing_to_guess()
{
	pg_assert_same(array(-1, -1, -1, -1, -1, -1), erp_bank_guess_test_columns(erp_bank_guess(array())));
	pg_assert_same(array(-1, -1, -1, -1, -1, -1), erp_bank_guess_test_columns(erp_bank_guess(array(array('a', 'b'), array()))));
	pg_assert_same(false, erp_bank_cell_is_date('05.03.2026 card payment'));
	pg_assert_same(true, erp_bank_cell_is_date('2026-03-05T10:15:00Z'));

	foreach (array('TR12 0001 0002', '0012345', '12:30', 'Invoice 1042', '12345678901234', '') as $text) {
		pg_assert_same(false, erp_bank_cell_is_money($text), $text);
	}

	foreach (array('1.234,56 T.L.', "1'234.50", "1\u{00A0}234,56 €", '-5', '(12.00)', 'US$ 5.00', '12.00 CR', '.50') as $text) {
		pg_assert_same(true, erp_bank_cell_is_money($text), $text);
	}
}

// The screen loads the file; the ERP's shared load does not.
function test_erp_bank_guess_loaded_by_its_screen()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_bank_statement.php');
	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/erp/bank_guess.php');", $screen);
	pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php'), 'bank_guess.php') === false);
	pg_assert_contains("\$mapping = erp_bank_screen_mapping(", $screen);
	pg_assert_contains("erp_bank_mapping_check(", $screen);
}
