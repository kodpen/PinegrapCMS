<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the columns a bank account's last statement was taken in with,
 * offered for a file whose headings name them otherwise
 * (erp_bank_screen_mapping(), includes/erp/bank_guess.php). Every statement
 * is made up.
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

function erp_bank_remembered_test_rows($csv)
{
	return array_map(function ($line) {
		return explode(';', $line);
	}, explode("\n", $csv));
}

// The columns a file is taken in with, as the build stores them.
function erp_bank_remembered_test_store($csv, $choices = array(), $stored = null, $currency = 'USD')
{
	$rows = erp_bank_remembered_test_rows($csv);
	$mapping = $choices + erp_bank_screen_mapping(($stored === null) ? erp_bank_default_mapping() : $stored, $rows, false, $currency);
	$mapping = erp_bank_mapping_check($mapping, $rows, false, $currency)['mapping'];

	return json_decode(json_encode(array('headings' => erp_bank_heading_marks($rows, $mapping)) + $mapping), true);
}

// What the next file opens with: kept or read anew, the columns, the amounts.
function erp_bank_remembered_test_next($csv, $stored, $currency = 'USD')
{
	$rows = erp_bank_remembered_test_rows($csv);
	$screen = erp_bank_screen_mapping($stored, $rows, false, $currency);
	$check = erp_bank_mapping_check($screen, $rows, false, $currency);

	return array(
		'remembered' => $screen['remembered'],
		'reread' => $screen['reread'],
		'columns' => array($screen['date'], $screen['description'], $screen['amount'], $screen['debit'], $screen['credit'], $screen['balance']),
		'currency' => $screen['currency'],
		'amounts' => $check['errors'] ? array_keys($check['errors']) : array_column(erp_bank_preview($rows, $check['mapping'], 100, $currency)['lines'], 'amount'),
	);
}

const ERP_BANK_REMEMBERED_PAIR = "Date;Description;Debit;Credit;Balance\n02.09.2026;Sale;;1.000,00;1.000,00\n23.09.2026;Card payment;50,00;;950,00";
const ERP_BANK_REMEMBERED_SINGLE = "Date;Description;Amount;Balance\n05.10.2026;Sale;2.000,00;2.670,00\n06.10.2026;Rent;-1.250,00;1.420,00\n07.10.2026;Hosting;-20,00;1.400,00";

function test_erp_bank_remembered_balance_is_not_money_in()
{
	$single = array('remembered' => false, 'reread' => true, 'columns' => array(0, 1, 2, -1, -1, 3), 'currency' => -1, 'amounts' => array(200000, -125000, -2000));
	$pair = erp_bank_remembered_test_store(ERP_BANK_REMEMBERED_PAIR);

	pg_assert_same($single, erp_bank_remembered_test_next(ERP_BANK_REMEMBERED_SINGLE, $pair));
	// Stored before the headings were kept.
	pg_assert_same($single, erp_bank_remembered_test_next(ERP_BANK_REMEMBERED_SINGLE, array_diff_key($pair, array('headings' => 0))));

	// And back again: two kinds of export in turn.
	$back = erp_bank_remembered_test_next(ERP_BANK_REMEMBERED_PAIR, erp_bank_remembered_test_store(ERP_BANK_REMEMBERED_SINGLE, array(), $pair));
	pg_assert_same(array('remembered' => false, 'reread' => true, 'columns' => array(0, 1, -1, 2, 3, 4), 'currency' => -1, 'amounts' => array(100000, -5000)), $back);
}

function test_erp_bank_remembered_columns_stay_under_the_same_headings()
{
	$pair = erp_bank_remembered_test_store(ERP_BANK_REMEMBERED_PAIR);
	$next = erp_bank_remembered_test_next(str_replace('09.2026', '10.2026', ERP_BANK_REMEMBERED_PAIR), $pair);
	pg_assert_same(array(true, false, array(0, 1, -1, 2, 3, 4)), array($next['remembered'], $next['reread'], $next['columns']));

	// Other words for the same columns, and words no list knows.
	foreach (array('Date;Details;Money out;Money in;Balance', 'Datum;Text;Soll;Haben;Saldo', 'One;Two;Three;Four;Five') as $headings) {
		$next = erp_bank_remembered_test_next(str_replace('Date;Description;Debit;Credit;Balance', $headings, ERP_BANK_REMEMBERED_PAIR), $pair);
		pg_assert_same(array(true, array(0, 1, -1, 2, 3, 4)), array($next['remembered'], $next['columns']), $headings);
	}

	// A file without headings says nothing against them.
	$next = erp_bank_remembered_test_next(substr(ERP_BANK_REMEMBERED_PAIR, strpos(ERP_BANK_REMEMBERED_PAIR, "\n") + 1), $pair);
	pg_assert_same(array(true, false, array(0, 1, -1, 2, 3, 4)), array($next['remembered'], $next['reread'], $next['columns']));
}

function test_erp_bank_remembered_choice_against_a_heading_stands()
{
	// The person took the amounts from a column the bank heads "Fee", and
	// the day from the value date.
	$csv = "Booking date;Value date;Description;Fee;Amount\n02.09.2026;03.09.2026;Sale;10,00;99,00\n23.09.2026;24.09.2026;Card;-5,00;98,00";
	$stored = erp_bank_remembered_test_store($csv, array('date' => 1, 'amount' => 3, 'sign' => 'plus_in', 'sign_asked' => true));
	$next = erp_bank_remembered_test_next($csv, $stored);

	pg_assert_same(array(true, false, array(1000, -500)), array($next['remembered'], $next['reread'], $next['amounts']));
	pg_assert_same(1, $next['columns'][0]);
}

function test_erp_bank_remembered_columns_in_another_order()
{
	$stored = erp_bank_remembered_test_store("Date;Description;Debit;Credit\n02.09.2026;Sale;;1.000,00\n23.09.2026;Card;50,00;");
	$next = erp_bank_remembered_test_next("Date;Description;Credit;Debit\n02.10.2026;Sale;1.000,00;\n23.10.2026;Card;;50,00", $stored);
	pg_assert_same(array(true, array(100000, -5000)), array($next['reread'], $next['amounts']), 'debit and credit changed places');

	// A direction that was not there before: the plus means nothing alone.
	$stored = erp_bank_remembered_test_store("Date;Description;Amount\n02.09.2026;Sale;1.000,00\n23.09.2026;Card;-50,00", array('sign' => 'plus_in', 'sign_asked' => true));
	$next = erp_bank_remembered_test_next("Date;Description;Amount;D/C\n02.10.2026;Sale;1.000,00;C\n23.10.2026;Card;50,00;D", $stored);
	pg_assert_same(array(true, array(100000, -5000)), array($next['reread'], $next['amounts']));
}

function test_erp_bank_remembered_currency_column_follows_the_same_rule()
{
	$stored = erp_bank_remembered_test_store("Date;Description;Amount;Currency\n02.09.2026;Sale;1.000,00;USD\n23.09.2026;Card;-50,00;EUR", array('sign' => 'plus_in', 'sign_asked' => true));
	pg_assert_same(3, $stored['currency']);

	$next = erp_bank_remembered_test_next("Date;Description;Amount;Original currency;Currency\n02.10.2026;Sale;1.000,00;EUR;USD\n23.10.2026;Card;-50,00;GBP;USD", $stored);
	pg_assert_same(array(true, 4), array($next['reread'], $next['currency']));

	// A Currency column that is new leaves the others as they were.
	$stored = erp_bank_remembered_test_store("Date;Description;Amount\n02.09.2026;Sale;1.000,00\n23.09.2026;Card;-50,00", array('sign' => 'plus_in', 'sign_asked' => true));
	$next = erp_bank_remembered_test_next("Date;Description;Amount;Currency\n02.10.2026;Sale;1.000,00;USD\n23.10.2026;Card;-50,00;EUR", $stored);
	pg_assert_same(array(true, false, 3, array(100000)), array($next['remembered'], $next['reread'], $next['currency'], $next['amounts']));
}

function test_erp_bank_remembered_headings_are_kept_as_marks()
{
	$rows = erp_bank_remembered_test_rows("Date;Name of Ayşe Örnek\n02.09.2026;5,00");
	$marks = erp_bank_heading_marks($rows, array('header' => true));

	pg_assert_same(2, count($marks));
	pg_assert_same(false, strpos(json_encode($marks), 'rnek'), 'a mark, not the text');
	pg_assert_same(array(), erp_bank_heading_marks($rows, array('header' => false)));
	pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/bank_import.php'), "\$mapping['headings'] = erp_bank_heading_marks(") !== false, 'the build stores them');
}
