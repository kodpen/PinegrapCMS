<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the side the money of a bank statement's line went
 * (includes/erp/bank_side.php, bank_guess.php): what a plus means, the
 * Direction column, the running balance that holds the taking in, what is
 * remembered for the next file; and the dates written 20260923 or with a
 * month's name (bank_dates.php). Every statement here is made up.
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

function erp_bank_side_test_rows($csv)
{
	return erp_bank_statement_rows(json_encode(array('csv' => explode("\n", trim($csv))), JSON_UNESCAPED_UNICODE), 'semicolon');
}

// The amounts the build would store, or the fields still asked.
function erp_bank_side_test_read($csv, $choices = array(), $card = false)
{
	$rows = erp_bank_side_test_rows($csv);
	$check = erp_bank_mapping_check($choices + erp_bank_screen_mapping(erp_bank_default_mapping(), $rows, $card), $rows, $card);

	if ($check['errors']) {
		return array_keys($check['errors']);
	}

	if (($check['balance'] !== null) && ($check['balance']['line'] !== null)) {
		return 'differs at ' . $check['balance']['line']['description'];
	}

	return array_column(erp_bank_preview($rows, $check['mapping'], 100)['lines'], 'amount');
}

function test_erp_bank_side_card_plus_is_asked()
{
	$files = array(
		'en' => 'Date;Description;Amount',
		'tr' => 'Tarih;Açıklama;Tutar',
		'de' => 'Datum;Verwendungszweck;Betrag',
		'fr' => 'Date;Libellé;Montant',
		'es' => 'Fecha;Concepto;Importe',
	);

	foreach ($files as $language => $heading) {
		$csv = $heading . "\n23.09.2026;Fuel station;100,00\n24.09.2026;Payment received;-500,00";
		pg_assert_same(array('amount_sign'), erp_bank_side_test_read($csv, array(), true), $language . ': asked');
		pg_assert_same(array(-10000, 50000), erp_bank_side_test_read($csv, array('sign' => 'plus_out'), true), $language . ': a purchase as a plus');
		pg_assert_same(array(10000, -50000), erp_bank_side_test_read($csv, array('sign' => 'plus_in'), true), $language . ': a purchase as a minus');
		// A bank account without a balance is asked as well.
		pg_assert_same(array('amount_sign'), erp_bank_side_test_read($csv), $language . ': no balance');
	}
}

function test_erp_bank_side_sign_by_the_balance()
{
	$up = "\n22.09.2026;Opening balance;;1.000,00\n23.09.2026;Invoice 1042;250,00;1.250,00\n24.09.2026;Rent;-800,00;450,00\n25.09.2026;Fee;-5,00;445,00";
	pg_assert_same(array(25000, -80000, -500), erp_bank_side_test_read('Date;Description;Amount;Balance' . $up));
	$down = "\n23.09.2026;Rechnung 1042;-250,00;1.250,00\n24.09.2026;Miete;800,00;450,00\n25.09.2026;Entgelt;5,00;445,00";
	pg_assert_same(array(25000, -80000, -500), erp_bank_side_test_read('Datum;Verwendungszweck;Betrag;Saldo' . $down));
	$rows = erp_bank_side_test_rows('Datum;Verwendungszweck;Betrag;Saldo' . $down);
	$screen = erp_bank_screen_mapping(erp_bank_default_mapping(), $rows);
	pg_assert_same(array('plus_out', true, true), array($screen['sign'], in_array('sign', $screen['guessed'], true), in_array('balance', $screen['guessed'], true)), 'marked as guessed');
	// A card's balance is a debt here and a negative sum there: asked.
	pg_assert_same(array('amount_sign'), erp_bank_side_test_read("Date;Description;Amount;Balance\n23.09.2026;Fuel;100,00;100,00\n24.09.2026;Food;50,00;150,00\n25.09.2026;Paid;-20,00;130,00", array(), true));
	pg_assert_same(array(-10000, -5000, 2000), erp_bank_side_test_read("Date;Description;Amount;Balance\n23.09.2026;Fuel;100,00;100,00\n24.09.2026;Food;50,00;150,00\n25.09.2026;Paid;-20,00;130,00", array('sign' => 'plus_out'), true));
	// Two lines of one day and one amount read both ways.
	pg_assert_same(array('amount_sign'), erp_bank_side_test_read("Date;Description;Amount;Balance\n23.09.2026;One;50,00;150,00\n23.09.2026;Two;50,00;200,00"));
}

function test_erp_bank_side_direction_languages()
{
	$files = array(
		'en' => array('Date;Description;D/C;Amount', 'C', 'D'),
		'en 2' => array('Date;Description;Type;Amount', 'CR', 'DR'),
		'tr' => array('Tarih;Açıklama;B/A;Tutar', 'A', 'B'),
		'tr 2' => array('Tarih;Açıklama;Borç/Alacak;Tutar', 'Alacak', 'Borç'),
		'de' => array('Datum;Verwendungszweck;S/H;Betrag', 'H', 'S'),
		'de 2' => array('Datum;Verwendungszweck;Art;Betrag', 'Haben', 'Soll'),
		'es' => array('Fecha;Concepto;D/H;Importe', 'H', 'D'),
		'es 2' => array('Fecha;Concepto;Tipo;Importe', 'Haber', 'Debe'),
		'es 3' => array('Fecha;Concepto;Cargo/Abono;Importe', 'A', 'C'),
		'it' => array('Data;Causale;D/A;Importo', 'A', 'D'),
		'it 2' => array('Data;Causale;Segno;Importo', 'Avere', 'Dare'),
		'nl' => array('Datum;Omschrijving;Af Bij;Bedrag', 'Bij', 'Af'),
		'nl 2' => array('Datum;Omschrijving;Af/Bij;Bedrag', 'B', 'A'),
		'fr' => array('Date;Libellé;Sens;Montant', 'Crédit', 'Débit'),
		'words' => array('Date;Description;Sign;Amount', 'plus', 'minus'),
		'signs' => array('Date;Description;+/-;Amount', '+', "\u{2212}"),
		'no headings' => array('', 'C', 'D'),
	);

	foreach ($files as $what => $file) {
		$csv = $file[0] . "\n23.09.2026;Invoice 1042;" . $file[1] . ";1.250,00\n24.09.2026;Rent for the shop;" . $file[2] . ';800,00';
		pg_assert_same(array(125000, -80000), erp_bank_side_test_read($csv), $what);
	}

	pg_assert_same(array(), erp_bank_direction_read(array('d')), 'one letter alone: a debit here, a deposit there');
	pg_assert_same(array('d' => 'out'), erp_bank_direction_read(array('d'), 'D/C'));
	pg_assert_same(array('b' => 'in'), erp_bank_direction_read(array('b'), 'Af/Bij'));
	pg_assert_same(array('b' => 'out'), erp_bank_direction_read(array('b'), 'Borç / Alacak'));
}

function test_erp_bank_side_direction_unknown_value_holds()
{
	$csv = "Date;Description;D/C;Amount\n23.09.2026;Invoice 1042;C;1.250,00\n24.09.2026;Rent;D;800,00\n25.09.2026;Odd one;X;7,00\n26.09.2026;None;;3,00";
	$x = erp_bank_direction_field(2, 'x');
	$empty = erp_bank_direction_field(2, '');
	pg_assert_same(array($x, $empty), erp_bank_side_test_read($csv), 'asked by value');
	pg_assert_same(array($x), erp_bank_side_test_read($csv, array('directions' => array('c' => 'in', 'd' => 'out', '' => 'out'))));
	pg_assert_same(array(125000, -80000, 700, -300), erp_bank_side_test_read($csv, array('directions' => array('c' => 'in', 'd' => 'out', 'x' => 'in', '' => 'out'))));
	// A description is no direction, and its texts are not kept.
	$rows = erp_bank_side_test_rows($csv);
	$check = erp_bank_mapping_check(array('direction' => 1) + erp_bank_guess($rows), $rows);
	pg_assert_same(array(array('col_direction'), array()), array(array_keys($check['errors']), $check['mapping']['directions']));
}

function test_erp_bank_side_direction_by_the_balance()
{
	// The balance's word goes before the letter's.
	$csv = "Date;Description;B/A;Amount;Balance\n23.09.2026;One;B;100,00;1.100,00\n24.09.2026;Two;A;30,00;1.070,00\n25.09.2026;Three;B;5,00;1.075,00";
	pg_assert_same(array(10000, -3000, 500), erp_bank_side_test_read($csv));
	pg_assert_same('differs at Two', erp_bank_side_test_read($csv, array('directions' => array('b' => 'out', 'a' => 'in'))), 'turned round by hand');
}

function test_erp_bank_side_minus_beside_a_direction()
{
	$csv = function ($lines) {
		return "Date;Description;D/C;Amount\n23.09.2026;" . implode("\n23.09.2026;", $lines);
	};
	pg_assert_same(array(125000, -80000), erp_bank_side_test_read($csv(array('In;C;1.250,00', 'Out;D;-800,00'))), 'the minus repeats it');
	pg_assert_same(array(125000, -80000, 2000), erp_bank_side_test_read($csv(array('In;C;1.250,00', 'Out;D;800,00', 'Back;D;-20,00'))), 'a payment taken back');
	$open = $csv(array('In;C;-1.250,00', 'Out;D;800,00'));
	pg_assert_same(array('minus'), erp_bank_side_test_read($open), 'not said');
	pg_assert_same(array(125000, -80000), erp_bank_side_test_read($open, array('minus' => 'repeat')));
	pg_assert_same(array(-125000, -80000), erp_bank_side_test_read($open, array('minus' => 'turn')));
}

function test_erp_bank_side_balance_holds()
{
	$csv = "Datum;Verwendungszweck;Betrag;Saldo\n23.09.2026;Eins;100,00;1.100,00\n24.09.2026;Zwei;-30,00;1.070,00\n25.09.2026;Drei;5,00;1.075,00\n26.09.2026;Vier;1,00;1.090,00\n27.09.2026;Fünf;1,00;1.091,00";
	$rows = erp_bank_side_test_rows($csv);
	$mapping = array('header' => true, 'date' => 0, 'description' => 1, 'amount' => 2, 'debit' => -1, 'credit' => -1, 'balance' => 3, 'sign' => 'plus_in', 'date_order' => '', 'decimal' => '');
	$check = erp_bank_mapping_check($mapping, $rows);
	pg_assert_same(array('Vier', 107600, 109000, 4), array($check['balance']['line']['description'], $check['balance']['expected'], $check['balance']['found'], $check['balance']['checked']), 'the first line that differs');
	pg_assert_contains('Vier', erp_bank_balance_refusal($check['balance'], ''));
	pg_assert_same('Zwei', erp_bank_mapping_check(array('sign' => 'plus_out') + $mapping, $rows)['balance']['line']['description']);
	pg_assert_same(null, erp_bank_mapping_check(array('balance' => -1) + $mapping, $rows)['balance'], 'no balance chosen');

	// Money-out and money-in columns the wrong way round.
	$pair = "Tarih;Açıklama;Borç;Alacak;Bakiye\n23.09.2026;Bir;;100,00;1.100,00\n24.09.2026;İki;30,00;;1.070,00";
	pg_assert_same(array(10000, -3000), erp_bank_side_test_read($pair));
	pg_assert_same('differs at İki', erp_bank_side_test_read($pair, array('debit' => 3, 'credit' => 2)));

	// Newest day first, the lines of a day oldest first.
	pg_assert_same(array(-3000, 500, 10000), erp_bank_side_test_read("Date;Description;Amount;Balance\n24.09.2026;Two;-30,00;1.070,00\n24.09.2026;Three;5,00;1.075,00\n23.09.2026;One;100,00;1.100,00"));
	// The balance written at the end of the day only.
	pg_assert_same(array(10000, -3000, 500), erp_bank_side_test_read("Date;Description;Amount;Balance\n22.09.2026;Opening;;1.000,00\n23.09.2026;One;100,00;1.100,00\n24.09.2026;Two;-30,00;\n24.09.2026;Three;5,00;1.075,00", array('sign' => 'plus_in')));
}

function test_erp_bank_side_remembered_is_tried()
{
	$stored = array('header' => true, 'date' => 0, 'description' => 1, 'amount' => 2, 'debit' => -1, 'credit' => -1, 'direction' => -1, 'balance' => 3, 'sign' => 'plus_in', 'sign_asked' => true, 'minus' => '', 'directions' => array(), 'date_order' => '', 'separator' => 'semicolon');
	$fits = erp_bank_side_test_rows("Date;Description;Amount;Balance\n23.09.2026;One;100,00;1.100,00\n24.09.2026;Two;-30,00;1.070,00\n25.09.2026;Three;-5,00;1.065,00");
	$screen = erp_bank_screen_mapping($stored, $fits);
	pg_assert_same(array(true, false, 'plus_in', array()), array($screen['remembered'], $screen['refit'], $screen['sign'], $screen['guessed']));

	$turned = erp_bank_side_test_rows("Date;Description;Amount;Balance\n23.09.2026;One;-100,00;1.100,00\n24.09.2026;Two;30,00;1.070,00\n25.09.2026;Three;5,00;1.065,00");
	$screen = erp_bank_screen_mapping($stored, $turned);
	pg_assert_same(array(true, true, 'plus_out', array('sign')), array($screen['remembered'], $screen['refit'], $screen['sign'], $screen['guessed']), 'read anew from the balance');

	$neither = erp_bank_side_test_rows("Date;Description;Amount;Balance\n23.09.2026;One;-100,00;1.100,00\n24.09.2026;Two;30,00;7,00\n25.09.2026;Three;5,00;1.065,00");
	$screen = erp_bank_screen_mapping($stored, $neither);
	pg_assert_same(array(true, ''), array($screen['refit'], $screen['sign']), 'asked again');

	// Without a balance the answer stands; columns stored before the question
	// was asked answer nothing.
	$plain = erp_bank_side_test_rows("Date;Description;Amount\n23.09.2026;One;100,00\n24.09.2026;Two;30,00");
	pg_assert_same('plus_in', erp_bank_screen_mapping($stored, $plain)['sign']);
	$old = $stored;
	unset($old['sign'], $old['balance'], $old['direction']);
	pg_assert_same('', erp_bank_screen_mapping($old, $plain)['sign']);
	$dates = erp_bank_side_test_rows("Date;Description;Amount\n03/04/2026;One;100,00\n05/04/2026;Two;30,00");
	pg_assert_same(array('', true), array(erp_bank_screen_mapping(array('date_order' => 'dmy') + $old, $dates)['date_order'], erp_bank_screen_mapping(array('date_order' => 'dmy') + $old, $dates)['date_open']), 'the old "day first" nobody chose');
	pg_assert_same('dmy', erp_bank_screen_mapping(array('date_order' => 'dmy') + $stored, $dates)['date_order'], 'a chosen one');

	// Directions: the ones known stand, a new value is guessed or asked.
	$letters = array('amount' => 3, 'direction' => 2, 'sign' => '', 'balance' => -1, 'directions' => array('d' => 'out', 'c' => 'in')) + $stored;
	$rows = erp_bank_side_test_rows("Date;Description;D/C;Amount\n23.09.2026;One;C;100,00\n24.09.2026;Two;DR;30,00\n25.09.2026;Three;Q;5,00");
	$screen = erp_bank_screen_mapping($letters, $rows);
	pg_assert_same(array(array('c' => 'in', 'dr' => 'out'), array('dr')), array($screen['directions'], $screen['directions_guessed']));
	$rows = erp_bank_side_test_rows("Date;Description;D/C;Amount;Balance\n23.09.2026;One;D;100,00;1.100,00\n24.09.2026;Two;C;30,00;1.070,00\n25.09.2026;Three;D;5,00;1.075,00");
	$screen = erp_bank_screen_mapping($letters, $rows);
	pg_assert_same(array(true, 'in', 'out'), array($screen['refit'], $screen['directions']['d'], $screen['directions']['c']), 'the letters mean the opposite here');

	// A pair of columns that no longer fits is guessed anew.
	$pair = array('amount' => -1, 'debit' => 3, 'credit' => 2, 'sign' => '', 'balance' => 4) + $stored;
	$rows = erp_bank_side_test_rows("Date;Description;Debit;Credit;Balance\n23.09.2026;One;;100,00;1.100,00\n24.09.2026;Two;30,00;;1.070,00");
	$screen = erp_bank_screen_mapping($pair, $rows);
	pg_assert_same(array(true, 2, 3), array($screen['reread'], $screen['debit'], $screen['credit']), 'by its headings');
	$rows[0] = array('Date', 'Description', 'One', 'Two', 'Balance');
	$screen = erp_bank_screen_mapping($pair, $rows);
	pg_assert_same(array(true, false, 2, 3), array($screen['refit'], $screen['reread'], $screen['debit'], $screen['credit']), 'by the balance');
}

function test_erp_bank_side_dates()
{
	$dates = array(
		'20260923' => '2026-09-23', '20260923 10:15' => '2026-09-23', '20261323' => '', '12345678' => '', '202609231' => '',
		'23 Sep 2026' => '2026-09-23', '23-Sep-26' => '2026-09-23', '23Sep2026' => '2026-09-23', 'Sep 23, 2026' => '2026-09-23', 'Sept. 23, 2026 10:15 AM' => '2026-09-23', 'September 23rd, 2026' => '2026-09-23',
		'23 Eyl 2026' => '2026-09-23', '23 EYLÜL 2026' => '2026-09-23', '1 Şubat 2026' => '2026-02-01', '12 Ağu. 2026' => '2026-08-12', '3 KASIM 2026' => '2026-11-03', '3 Aralık 2026' => '2026-12-03',
		'23. September 2026' => '2026-09-23', '5. März 2026' => '2026-03-05', '5. Mrz. 2026' => '2026-03-05', '5 Dez 26' => '2026-12-05',
		'1er août 2026' => '2026-08-01', '3 févr. 2026' => '2026-02-03', "3 de\u{0301}cembre 2026" => '2026-12-03',
		'23 de septiembre de 2026' => '2026-09-23', '4 ene 2026' => '2026-01-04', '4 giugno 2026' => '2026-06-04', '4 lug 2026' => '2026-07-04', '4 de março de 2026' => '2026-03-04', '4 out 2026' => '2026-10-04',
		'4 mrt 2026' => '2026-03-04', '4 maart 2026' => '2026-03-04', '4 października 2026' => '2026-10-04', '4 paź 2026' => '2026-10-04', '4 maj 2026' => '2026-05-04', '4 okt. 2026' => '2026-10-04', '4 des 2026' => '2026-12-04',
		'4. července 2026' => '2026-07-04', '4. června 2026' => '2026-06-04', '2026. szeptember 23.' => '2026-09-23', '4 iunie 2026' => '2026-06-04', '4. tammikuuta 2026' => '2026-01-04',
		'4 июля 2026' => '2026-07-04', '4 мая 2026' => '2026-05-04', '4 Μαΐου 2026' => '2026-05-04', '4 Σεπ 2026' => '2026-09-04',
		'31 Feb 2026' => '', '23 Foo 2026' => '', '12 Mart 2026 kira' => '', 'Invoice 23 Sep 2026' => '', 'May 2026' => '', '12 Mart' => '',
	);

	foreach ($dates as $text => $expected) {
		pg_assert_same($expected, erp_bank_date((string) $text), (string) $text);
	}

	foreach (array('Date;Description;Amount;Balance|23 Sep 2026|24 Sep 2026', 'Tarih;Açıklama;Tutar;Bakiye|23 Eyl 2026|24 Eyl 2026', 'Datum;Verwendungszweck;Betrag;Saldo|23. Sept. 2026|24. Sept. 2026',
		'Date;Libellé;Montant;Solde|23 sept. 2026|24 sept. 2026', 'Data;Descrizione;Importo;Saldo|23 set 2026|24 set 2026', 'Date;Description;Amount;Balance|20260923|20260924') as $file) {
		list($heading, $first, $second) = explode('|', $file);
		$read = array('csv_lines' => array($heading, $first . ';Invoice 1042;1.250,00;2.250,00', $second . ';Rent;-800,00;1.450,00'));
		pg_assert_same(true, erp_bank_read_has_movement($read), $first . ': taken in at the upload');
		pg_assert_same(array(125000, -80000), erp_bank_side_test_read(implode("\n", $read['csv_lines'])), $first);
	}

	// Eight digits are a date only where the row has no other.
	pg_assert_same(true, erp_bank_cells_are_movement(array('23.09.2026', 'x', '20260923')));
	pg_assert_same(false, erp_bank_cells_are_movement(array('20260923', '20260924')), 'a period');
	pg_assert_same('2026-09-23', erp_bank_date('26/09/23', 'ymd'));
	pg_assert_same('2026-09-23', erp_bank_date('23/09/2026', 'ymd'), 'a year of four digits says itself');
	pg_assert_same('', erp_bank_date('23/09/202'));
}

function test_erp_bank_side_date_order()
{
	$order = function ($cells) {
		$read = erp_bank_date_order(array_map(function ($cell) { return array($cell); }, $cells), 0);

		return array($read['order'], $read['open']);
	};

	pg_assert_same(array('dmy', true), $order(array('05/04/2026', '03/05/2026', '10/05/2026')), 'the days run one way day first');
	pg_assert_same(array('mdy', true), $order(array('05/04/2026', '05/03/2026', '04/05/2026')), 'newest first, month first');
	pg_assert_same(array('', true), $order(array('03/04/2026', '05/04/2026')), 'both run one way: asked');
	pg_assert_same(array('', true), $order(array('03/04/2026')), 'one line: asked');
	pg_assert_same(array('dmy', true), $order(array('23/09/26', '24/09/26')), 'the last part is the year');
	pg_assert_same(array('ymd', true), $order(array('26/09/23', '26/09/24')), 'the first part is the year');
	pg_assert_same(array('ymd', true), $order(array('26-09-23', '26-10-01')));
	pg_assert_same(array('', true), $order(array('23/09/26')), 'one line of a two-digit year: asked');
	pg_assert_same(array('mdy', false), $order(array('09/23/26', '09/24/26')));
	pg_assert_same(array('dmy', true), $order(array('03.01.2026', '05.12.2026')), 'points are not month first');
}

// The refusals stand before the build, and the build holds on its own.
function test_erp_bank_side_wired()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_bank_statement.php');
	$map = substr($screen, strpos($screen, "if (\$action === 'map') {"), 3000);
	pg_assert_contains('$refusal = erp_bank_balance_refusal(', $map);
	pg_assert_true(strpos($map, 'erp_bank_balance_refusal(') < strpos($map, 'erp_bank_statement_build('), 'the balance is asked first');

	$import = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/bank_import.php');
	$build = substr($import, strpos($import, 'function erp_bank_statement_build('), 6000);
	pg_assert_true(strpos($build, "array('plus_in', 'plus_out'), true)") < strpos($build, 'erp_tx_begin()'), 'no side assumed');
	pg_assert_contains('Choose for every value of the direction column', $build);

	// The ERP's shared load carries neither file.
	$load = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
	pg_assert_true((strpos($load, 'bank_side.php') === false) && (strpos($load, 'bank_dates.php') === false));
}
