<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the letter in a bank statement's amount cell and on its running
 * balance (includes/erp/bank_letters.php): 800,00 D, 1.250,00 CR, 200,00 DR;
 * a currency beside a number that is no such letter; what is asked, what is
 * remembered, dates written with points that contradict their usual reading,
 * and a statement nothing checks. Every statement here is made up.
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

function erp_bank_letters_test_rows($csv)
{
	return erp_bank_statement_rows(json_encode(array('csv' => explode("\n", trim($csv))), JSON_UNESCAPED_UNICODE), 'semicolon');
}

// The amounts the build would store, or the fields still asked.
function erp_bank_letters_test_read($csv, $choices = array(), $card = false, $stored = null)
{
	$rows = erp_bank_letters_test_rows($csv);
	$check = erp_bank_mapping_check($choices + erp_bank_screen_mapping(($stored === null) ? erp_bank_default_mapping() : $stored, $rows, $card), $rows, $card);

	if ($check['errors']) {
		return array_keys($check['errors']);
	}

	if (($check['balance'] !== null) && ($check['balance']['line'] !== null)) {
		return 'differs at ' . $check['balance']['line']['description'];
	}

	return array_column(erp_bank_preview($rows, $check['mapping'], 100)['lines'], 'amount');
}

function test_erp_bank_letters_currency_is_no_letter()
{
	foreach (array('800,00', '800,00 TL', 'TL 800,00', '1.234,56 T.L.', '800,00 TL.', "\u{20BA}800,00", 'EUR 12.50', "12.50 \u{20AC}", 'US$ 12.50', 'R$ 12,50', 'C$12.50', '$US 12.50', '12.50 CRC', 'DKK 100,00', 'BAM 12,50', 'SAR 12.50',
		'S/ 12.50', 'S/. 12.50', 'B/. 12.50', "100,00 z\u{0142}", "100,00 K\u{010D}", '100 Ft', "100,00 \u{0440}\u{0443}\u{0431}.", 'CHF -12.50', 'Rs. 1,250.00', "12.50 \u{062F}.\u{0625}", '12.50 USD-', "\u{20AA}12.50", "12.50 \u{05E9}\"\u{05D7}") as $cell) {
		pg_assert_same('', erp_bank_amount_letter($cell)['key'], $cell);
	}

	foreach (array('800,00 D' => 'd', 'D 800,00' => 'd', '1.250,00 CR' => 'cr', '1.250,00 EUR CR' => 'cr', '1.250,00Cr.' => 'cr', '1.250,00 C.R.' => 'cr', "800,00 TL Bor\u{00E7}" => 'borc', '800,00 kr D' => 'd', '800,00 (B)' => 'b', 'S 800,00' => 's', '800,00 DB' => 'db',
		'800,00 D-' => 'd', "D\u{20AC} 800,00" => 'd', '800,00 kr' => 'kr', 'R 800,00' => 'r', '800,00 X' => 'x', 'Rs. 1,250.00 Cr' => 'cr') as $cell => $key) {
		pg_assert_same($key, erp_bank_amount_letter($cell)['key'], $cell);
	}

	// No code looks like a word that names a direction.
	pg_assert_same(array(), array_intersect_key(erp_bank_currency_words()['sure'], erp_bank_direction_words()));
	// A letter of a direction pair alone is never taken for a currency.
	foreach (erp_bank_direction_pairs() as $pair) {
		foreach (array($pair[0], $pair[1]) as $letter) {
			pg_assert_false(isset(erp_bank_currency_words()['alone'][$letter]) || isset(erp_bank_currency_words()['sure'][$letter]), $letter);
		}
	}
}

function test_erp_bank_letters_currency_files_read_as_before()
{
	$csv = "Date;Description;Amount\n23.09.2026;Invoice 1042;%s\n24.09.2026;Rent for the shop;%s";
	$files = array(
		'TL after' => array('1.250,00 TL', '-800,00 TL'), 'TL before' => array('TL 1.250,00', 'TL -800,00'), 'sign' => array("\u{20BA}1.250,00", "-\u{20BA}800,00"), 'code' => array('EUR 1250.00', 'EUR -800.00'), 'krona' => array('1 250,00 kr', '-800,00 kr'), 'rand' => array('R 1,250.00', '-R 800.00'),
		'dinar' => array('1.250,00 DT', '-800,00 DT'), 'sol' => array('S/ 1,250.00', 'S/ -800.00'), 'balboa' => array('B/. 1,250.00', 'B/. -800.00'), 'colon' => array('1.250,00 CRC', '-800,00 CRC'), 'two of them' => array('1.250,00 USD', '-800,00 EUR'),
	);

	foreach ($files as $what => $cells) {
		pg_assert_same(array('amount_sign'), erp_bank_letters_test_read(vsprintf($csv, $cells)), $what . ': only the plus is asked');
		pg_assert_same(array(125000, -80000), erp_bank_letters_test_read(vsprintf($csv, $cells), array('sign' => 'plus_in')), $what);
	}

	// A krona on some lines only, or beside a debit, is asked.
	$field = erp_bank_direction_field(2, 'kr');
	pg_assert_true(in_array($field, erp_bank_letters_test_read(vsprintf($csv, array('1.250,00', '800,00 KR')), array('letters' => array())), true));
	pg_assert_same(array(125000, -80000), erp_bank_letters_test_read(vsprintf($csv, array('1.250,00 KR', '800,00 DB'))));
	// What nobody knows is asked and may be a currency.
	$quatloo = vsprintf($csv, array('1.250,00 Quatloo', '-800,00 Quatloo'));
	$rows = erp_bank_letters_test_rows($quatloo);
	$mapping = array('header' => true, 'date' => 0, 'description' => 1, 'amount' => 2, 'debit' => -1, 'credit' => -1, 'sign' => 'plus_in');
	pg_assert_same(array(erp_bank_direction_field(2, 'quatloo'), erp_bank_direction_field(2, '')), array_merge(array_keys(erp_bank_mapping_check($mapping, $rows)['errors']), array(erp_bank_direction_field(2, ''))));
	pg_assert_same(array(125000, -80000), array_column(erp_bank_preview($rows, erp_bank_mapping_check(array('letters' => array('quatloo' => 'none')) + $mapping, $rows)['mapping'])['lines'], 'amount'));
}

function test_erp_bank_letters_languages()
{
	$files = array(
		'en' => array('Date;Description;Amount', '1.250,00 CR', '800,00 DR'),
		'en 2' => array('Date;Description;Amount', '1.250,00 C', '800,00 D'),
		'en 3' => array('Date;Details;Amount', 'CR 1.250,00', 'DB 800,00'),
		'en 4' => array('Date;Details;Amount', '1.250,00 EUR CR', '800,00 EUR DR'),
		'tr' => array("Tarih;A\u{00E7}\u{0131}klama;Tutar", '1.250,00 A', '800,00 B'),
		'tr 2' => array("Tarih;A\u{00E7}\u{0131}klama;Tutar", '1.250,00 TL Alacak', "800,00 TL Bor\u{00E7}"),
		'de' => array('Datum;Verwendungszweck;Betrag', '1.250,00 H', '800,00 S'),
		'de 2' => array('Datum;Verwendungszweck;Betrag', '1.250,00 Haben', '800,00 Soll'),
		'fr' => array("Date;Libell\u{00E9};Montant", "1.250,00 Cr\u{00E9}dit", "800,00 D\u{00E9}bit"),
		'es' => array('Fecha;Concepto;Importe', '1.250,00 H', '800,00 D'),
		'it' => array('Data;Causale;Importo', '1.250,00 A', '800,00 D'),
		'nl' => array('Datum;Omschrijving;Bedrag', '1.250,00 Bij', '800,00 Af'),
	);

	foreach ($files as $what => $file) {
		$lines = array('csv_lines' => array($file[0], '23.09.2026;Invoice 1042;' . $file[1], '24.09.2026;Rent for the shop;' . $file[2]));
		pg_assert_same(true, erp_bank_read_has_movement($lines), $what . ': taken in at the upload');
		$csv = implode("\n", $lines['csv_lines']);
		pg_assert_same(array(125000, -80000), erp_bank_letters_test_read($csv), $what);
		$screen = erp_bank_screen_mapping(erp_bank_default_mapping(), erp_bank_letters_test_rows($csv));
		pg_assert_same(array(2, -1, '', 2), array($screen['amount'], $screen['direction'], $screen['sign'], count($screen['letters_guessed'])), $what . ': marked as guessed');

		// With a running balance: a plain one, and one with the same letters.
		$mark = function ($sum, $side) use ($file) {
			return preg_replace('/[\d.]+,\d\d/', $sum, $file[($side === 'in') ? 1 : 2]);
		};
		$plain = $file[0] . ";Saldo\n23.09.2026;Invoice 1042;" . $file[1] . ";1.350,00\n24.09.2026;Rent for the shop;" . $file[2] . ";550,00\n25.09.2026;Second rent;" . $file[2] . ';-250,00';
		pg_assert_same(array(125000, -80000, -80000), erp_bank_letters_test_read($plain), $what . ': balance');
		$lettered = $file[0] . ";Saldo\n23.09.2026;Invoice 1042;" . $file[1] . ';' . $mark('1.350,00', 'in') . "\n24.09.2026;Rent for the shop;" . $file[2] . ';' . $mark('550,00', 'in') . "\n25.09.2026;Second rent;" . $file[2] . ';' . $mark('250,00', 'out');
		pg_assert_same(array(125000, -80000, -80000), erp_bank_letters_test_read($lettered), $what . ': balance with letters');
	}
}

function test_erp_bank_letters_unmapped_holds()
{
	$csv = "Date;Description;Amount\n23.09.2026;Invoice 1042;1.250,00 C\n24.09.2026;Rent;800,00 D\n25.09.2026;Odd one;7,00 X\n26.09.2026;None;3,00";
	$x = erp_bank_direction_field(2, 'x');
	$none = erp_bank_direction_field(2, '');
	pg_assert_same(array($x, $none), erp_bank_letters_test_read($csv));
	$known = array('c' => 'in', 'd' => 'out');
	pg_assert_same(array($none), erp_bank_letters_test_read($csv, array('letters' => $known + array('x' => 'in'))));
	pg_assert_same(array(125000, -80000, 700, -300), erp_bank_letters_test_read($csv, array('letters' => $known + array('x' => 'in', '' => 'out'))));
	pg_assert_same(array($none), erp_bank_letters_test_read($csv, array('letters' => $known + array('x' => 'out', '' => 'none'))), 'no letter is no currency');

	// The reader itself never gives the bare number.
	$mapping = array('date' => 0, 'description' => 1, 'amount' => 2);
	foreach (array(array('sign' => 'plus_in'), array('sign' => 'plus_out'), array('sign' => 'letters'), array('sign' => 'letters', 'letters' => array('c' => 'in')), array('sign' => 'plus_in', 'letters' => array('d' => 'out')), array('direction' => 1, 'directions' => array('rent' => 'out')), array()) as $choices) {
		pg_assert_same(null, erp_bank_line_read(array('24.09.2026', 'Rent', '800,00 D'), $choices + $mapping));
	}
	pg_assert_same(null, erp_bank_line_read(array('24.09.2026', 'Rent', '800,00 D'), array('date' => 0, 'description' => 1, 'debit' => 2, 'credit' => -1)), 'nor in a money-out column');
	pg_assert_same(-80000, erp_bank_line_read(array('24.09.2026', 'Rent', '800,00 TL'), array('sign' => 'plus_out') + $mapping)['amount']);

	// A description chosen as the amount is refused, its words are not kept.
	$words = "Date;Description;Amount\n23.09.2026;Invoice 1042;12,00\n24.09.2026;Rent 9 of the shop;13,00\n25.09.2026;Card 77 fuel;14,00\n26.09.2026;Loan 3;15,00\n27.09.2026;Gift 4 you;16,00";
	$check = erp_bank_mapping_check(array('header' => true, 'date' => 0, 'description' => 1, 'amount' => 1, 'debit' => -1, 'credit' => -1, 'sign' => 'plus_in'), erp_bank_letters_test_rows($words));
	pg_assert_same(array(array('col_amount'), array()), array(array_keys($check['errors']), $check['mapping']['letters']));

	// A Direction column beside amounts that carry their own.
	$both = "Date;Description;D/C;Amount\n23.09.2026;Invoice 1042;C;1.250,00 CR\n24.09.2026;Rent;D;800,00 DR";
	pg_assert_same(array(125000, -80000), erp_bank_letters_test_read($both));
	pg_assert_same(array('col_direction'), erp_bank_letters_test_read($both, array('direction' => 2, 'directions' => array('c' => 'in', 'd' => 'out'))));
}

function test_erp_bank_letters_one_side_marked()
{
	// A card: the purchases bare, the payments with CR.
	$csv = "Date;Description;Amount\n23.09.2026;Fuel station;100,00\n24.09.2026;Payment received;500,00 CR";
	pg_assert_same(array(erp_bank_direction_field(2, '')), erp_bank_letters_test_read($csv, array(), true), 'the bare ones are asked');
	pg_assert_same(array(-10000, 50000), erp_bank_letters_test_read($csv, array('letters' => array('cr' => 'in', '' => 'out')), true));
	// With a balance the file says it.
	$csv = "Date;Description;Amount;Balance\n23.09.2026;Sale;100,00;1.100,00\n24.09.2026;Rent;30,00 DR;1.070,00\n25.09.2026;Sale two;5,00;1.075,00";
	pg_assert_same(array(10000, -3000, 500), erp_bank_letters_test_read($csv));
	// The balance's word goes before the letter's.
	$csv = "Date;Description;Amount;Balance\n23.09.2026;One is in;100,00 B;1.100,00\n24.09.2026;Two is out;30,00 A;1.070,00\n25.09.2026;Three is in;5,00 B;1.075,00";
	pg_assert_same(array(10000, -3000, 500), erp_bank_letters_test_read($csv));
	pg_assert_same('differs at Two is out', erp_bank_letters_test_read($csv, array('letters' => array('b' => 'out', 'a' => 'in'))));
}

function test_erp_bank_letters_on_the_balance()
{
	// Signed amounts, a balance that turns to a debt by its letter.
	$csv = "Date;Description;Amount;Balance\n23.09.2026;Invoice 1042;1.250,00;1.250,00 CR\n24.09.2026;Rent;-1.450,00;200,00 DR\n25.09.2026;Sale;300,00;100,00 CR";
	pg_assert_same(array(125000, -145000, 30000), erp_bank_letters_test_read($csv));
	// Turned round as a whole such a balance still follows: it proves the
	// lines, not which letter is money in, and the screen says so.
	$rows = erp_bank_letters_test_rows($csv);
	$check = erp_bank_mapping_check(array('sign' => 'plus_out', 'letters' => array('cr' => 'out', 'dr' => 'in')) + erp_bank_screen_mapping(erp_bank_default_mapping(), $rows), $rows);
	pg_assert_same(null, $check['balance']['line']);
	pg_assert_same(true, erp_bank_letters_on_balance(erp_bank_letter_values(erp_bank_body($rows, $check['mapping']), $check['mapping']), $check['mapping']));
	pg_assert_same('differs at Sale', erp_bank_letters_test_read(str_replace('100,00 CR', '110,00 CR', $csv), array('sign' => 'plus_in')), 'a wrong one still holds');
	$csv = "Tarih;A\u{00E7}\u{0131}klama;Bor\u{00E7};Alacak;Bakiye\n23.09.2026;Bir;;1.250,00;1.250,00 A\n24.09.2026;\u{0130}ki;1.450,00;;200,00 B\n25.09.2026;\u{00DC}\u{00E7};;300,00;100,00 A";
	pg_assert_same(array(125000, -145000, 30000), erp_bank_letters_test_read($csv), 'a pair of columns');
	// Only the debt is marked, only the credit is marked.
	$mapping = array('letters' => array('dr' => 'out', 'cr' => 'in'));
	pg_assert_same(array(30000, -20000), erp_bank_balances(array('300,00', '200,00 DR'), $mapping));
	pg_assert_same(array(-120000, 5000, 0), erp_bank_balances(array('1.200,00', '50,00 CR', '0,00'), $mapping));
	pg_assert_same(array(null, 100), erp_bank_balances(array('1,00 X', '1,00'), $mapping), 'one nobody mapped is no balance');
	// An unknown letter on the balance is asked.
	pg_assert_true(in_array(erp_bank_direction_field(2, 'q'), erp_bank_letters_test_read("Date;Description;Amount;Balance\n23.09.2026;One of two;100,00;100,00 Q\n24.09.2026;Two of two;-150,00;50,00 DR"), true));
}

function test_erp_bank_letters_in_a_pair_of_columns()
{
	$csv = "Date;Description;Debit;Credit\n23.09.2026;Invoice 1042;;1.250,00 CR\n24.09.2026;Rent;800,00 DR;\n25.09.2026;Rent back;20,00 CR;";
	pg_assert_same(array(125000, -80000, 2000), erp_bank_letters_test_read($csv));
	pg_assert_same(array(125000, -80000), erp_bank_letters_test_read("Date;Description;Debit;Credit\n23.09.2026;Invoice 1042;;1.250,00 TL\n24.09.2026;Rent;800,00 TL;"));
}

function test_erp_bank_letters_minus()
{
	$csv = "Date;Description;Amount\n23.09.2026;Sale;1.250,00 C\n24.09.2026;Rent;%s\n25.09.2026;Third;%s";
	pg_assert_same(array(125000, -80000, -2000), erp_bank_letters_test_read(sprintf($csv, '-800,00 D', '-20,00 D')), 'says the same once more');
	pg_assert_same(array(125000, -80000, 2000), erp_bank_letters_test_read(sprintf($csv, '800,00 D', '20,00- D')), 'a payment taken back');
	$open = sprintf($csv, '800,00 D', '(20,00) C');
	pg_assert_same(array(125000, -80000, -2000), erp_bank_letters_test_read($open));

	foreach (array('800,00-', "800,00\u{2212}", "800,00\u{2013}", '800,00 -', '800,00(-)', '(-) 800,00', '(800,00)', '(800,00 TL)', '(800,00) TL', 'TL (800,00)', '800,00 TL (-)', '-800,00 (D)', '800,00- D', '800,00 D-', '(800,00 D)') as $cell) {
		pg_assert_same(-80000, erp_bank_amount($cell), $cell);
		pg_assert_same(true, erp_bank_cell_is_money($cell), $cell . ': an amount');
	}

	foreach (array('800,00', '800,00 (D)', '(D) 800,00', '(EUR) 800,00 (D)', '+800,00') as $cell) {
		pg_assert_same(80000, erp_bank_amount($cell), $cell);
	}
}

function test_erp_bank_letters_remembered()
{
	$stored = array('header' => true, 'date' => 0, 'description' => 1, 'amount' => 2, 'debit' => -1, 'credit' => -1, 'direction' => -1, 'balance' => -1, 'sign' => 'letters', 'sign_asked' => false, 'minus' => '', 'directions' => array(), 'letters' => array('d' => 'out', 'c' => 'in'), 'date_order' => '', 'separator' => 'semicolon');
	$csv = "Date;Description;Amount\n23.09.2026;Invoice 1042;1.250,00 C\n24.09.2026;Rent;800,00 D";
	$screen = erp_bank_screen_mapping($stored, erp_bank_letters_test_rows($csv));
	pg_assert_same(array(true, false, array('d' => 'out', 'c' => 'in'), array()), array($screen['remembered'], $screen['refit'], $screen['letters'], $screen['letters_guessed']));
	pg_assert_same(array(125000, -80000), erp_bank_letters_test_read($csv, array(), false, $stored));
	pg_assert_same(array(-125000, 80000), erp_bank_letters_test_read($csv, array(), false, array('letters' => array('d' => 'in', 'c' => 'out')) + $stored), 'the answer, not the word');
	// A letter not seen before is asked, known word or not.
	pg_assert_same(array(erp_bank_direction_field(2, 'dr')), erp_bank_letters_test_read(str_replace('800,00 D', '800,00 DR', $csv), array(), false, $stored));
	// Letters in a file of an account that had none.
	$plain = array('sign' => 'plus_in', 'sign_asked' => true, 'letters' => array()) + $stored;
	pg_assert_same(2, count(erp_bank_letters_test_read($csv, array(), false, $plain)));
	// Columns stored before letters were read: guessed, and marked.
	$old = $plain;
	unset($old['letters'], $old['sign_asked']);
	$screen = erp_bank_screen_mapping($old, erp_bank_letters_test_rows($csv));
	pg_assert_same(array('c' => 'in', 'd' => 'out'), $screen['letters']);
	pg_assert_same(2, count($screen['letters_guessed']));
	// Where the balance contradicts them they are read anew.
	$turned = "Date;Description;Amount;Balance\n23.09.2026;One is in;100,00 D;1.100,00\n24.09.2026;Two is out;30,00 C;1.070,00\n25.09.2026;Three is in;5,00 D;1.075,00";
	$screen = erp_bank_screen_mapping(array('balance' => 3) + $stored, erp_bank_letters_test_rows($turned));
	pg_assert_same(array(true, 'in', 'out'), array($screen['refit'], $screen['letters']['d'], $screen['letters']['c']));
	// A file without letters after one with them: the plus is asked.
	pg_assert_same(array('amount_sign'), erp_bank_letters_test_read("Date;Description;Amount\n23.09.2026;Invoice 1042;1.250,00\n24.09.2026;Rent;-800,00", array(), false, $stored));
}

function test_erp_bank_letters_dates_with_points()
{
	$order = function ($cells) {
		$read = erp_bank_date_order(array_map(function ($cell) { return array($cell); }, $cells), 0);

		return array($read['order'], $read['open'], $read['against']);
	};
	pg_assert_same(array('dmy', true, ''), $order(array('05.04.2026', '05.03.2026', '04.05.2026')), 'day first, whichever way the lines run');
	pg_assert_same(array('dmy', false, ''), $order(array('23.09.2026', '24.09.2026')));
	pg_assert_same(array('', false, ''), $order(array('2026.09.23', '2026.09.24')), 'year first asks nothing');
	pg_assert_same(array('', true, '09.23.2026'), $order(array('09.23.2026', '09.24.2026')), 'never month first in silence');
	pg_assert_same(array('', true, '09.23.2026'), $order(array('23.09.2026', '09.23.2026')));
	pg_assert_same(array('', true, '2026.23.09'), $order(array('2026.23.09', '2026.24.09')));
	pg_assert_same(array('', true, ''), $order(array('26.09.23', '26.09.24')), 'a year apart day first: asked');
	pg_assert_same(array('mdy', false, ''), $order(array('09/23/2026', '09/24/2026')), 'slashes as before');

	foreach (array('Date;Description;Amount;Balance', "Tarih;A\u{00E7}\u{0131}klama;Tutar;Bakiye", 'Datum;Verwendungszweck;Betrag;Saldo', "Date;Libell\u{00E9};Montant;Solde") as $heading) {
		$csv = $heading . "\n09.23.2026;Invoice 1042;1.250,00;2.250,00\n09.24.2026;Rent;-800,00;1.450,00";
		pg_assert_same(array('date_order'), erp_bank_letters_test_read($csv), $heading);
		pg_assert_same(array(125000, -80000), erp_bank_letters_test_read($csv, array('date_order' => 'mdy')), $heading);
	}
	pg_assert_same('2026-09-23', erp_bank_date('2026.23.09', 'ydm'));
	pg_assert_contains('09.23.2026', erp_bank_date_against('09.23.2026'));

	// "Month first" said for this bank goes before the usual reading.
	$rows = erp_bank_letters_test_rows("Date;Description;Amount\n10.05.2026;One;1,00\n10.07.2026;Two;2,00");
	$stored = array('header' => true, 'date' => 0, 'description' => 1, 'amount' => 2, 'debit' => -1, 'credit' => -1, 'sign' => 'plus_in', 'sign_asked' => true, 'letters' => array(), 'date_order' => 'mdy');
	pg_assert_same('mdy', erp_bank_screen_mapping($stored, $rows)['date_order']);
	pg_assert_same('dmy', erp_bank_screen_mapping(array('date_order' => '') + $stored, $rows)['date_order']);
}

function test_erp_bank_letters_without_a_balance_the_plus_is_asked()
{
	$rows = erp_bank_letters_test_rows("Date;Description;Amount;Balance\n23.09.2026;One of three;100,00;1.100,00\n24.09.2026;Two of three;-30,00;1.070,00\n25.09.2026;Three;-5,00;1.065,00");
	$screen = erp_bank_screen_mapping(erp_bank_default_mapping(), $rows);
	pg_assert_same(array('plus_in', false), array($screen['sign'], $screen['sign_asked']));
	$off = erp_bank_unproven_answers(array('balance' => -1) + $screen, $rows, true, array());
	pg_assert_same(array('amount_sign'), array_keys(erp_bank_mapping_check($off, $rows)['errors']), 'the guess does not stand without its balance');
	$said = erp_bank_unproven_answers(array('balance' => -1) + $screen, $rows, false, array());
	$check = erp_bank_mapping_check($said, $rows);
	pg_assert_same(array(array(), true, null), array($check['errors'], $check['mapping']['sign_asked'], $check['balance']));
	pg_assert_same(array('plus_in', false), array(erp_bank_unproven_answers($screen, $rows, true, array())['sign'], erp_bank_unproven_answers($screen, $rows, true, array())['sign_asked']), 'with it, it does');

	// Remembered from a balance, tried on a file without one: asked.
	$plain = erp_bank_letters_test_rows("Date;Description;Amount\n23.09.2026;One of two;100,00\n24.09.2026;Two of two;-30,00");
	$stored = array('letters' => array(), 'sign' => 'plus_in') + $screen;
	pg_assert_same('', erp_bank_screen_mapping(array('sign_asked' => false) + $stored, $plain)['sign']);
	pg_assert_same('plus_in', erp_bank_screen_mapping(array('sign_asked' => true) + $stored, $plain)['sign']);

	// A letter only the balance explained is asked as well; one read by its word stands.
	$rows = erp_bank_letters_test_rows("Date;Description;Amount;Balance\n23.09.2026;One of three;100,00 X;1.100,00\n24.09.2026;Two of three;30,00 DR;1.070,00\n25.09.2026;Three;5,00 X;1.075,00");
	$screen = erp_bank_screen_mapping(erp_bank_default_mapping(), $rows);
	pg_assert_same(array('dr' => 'out', 'x' => 'in'), $screen['letters']);
	$marks = array(erp_bank_direction_field(2, 'x'), erp_bank_direction_field(2, 'dr'));
	pg_assert_same(array('dr' => 'out'), erp_bank_unproven_answers(array('balance' => -1) + $screen, $rows, false, $marks)['letters']);
	pg_assert_same(2, count(erp_bank_unproven_answers(array('balance' => -1) + $screen, $rows, false, array())['letters']));
}

// A build with a letter left open is refused whole, and the shared load
// carries none of this.
function test_erp_bank_letters_wired()
{
	$import = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/bank_import.php');
	$build = substr($import, strpos($import, 'function erp_bank_statement_build('), 6500);
	pg_assert_contains('Choose for every letter beside the amounts', $build);
	pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php'), 'bank_letters') === false);

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_bank_statement.php');
	pg_assert_contains('These lines are not checked against a running balance', $screen);
	pg_assert_contains('data-erp-bank-lines', $screen);
	pg_assert_contains('erp_bank_unproven_answers(', $screen);
}
