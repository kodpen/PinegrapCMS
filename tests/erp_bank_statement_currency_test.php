<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the currency of a bank statement's lines
 * (includes/erp/bank_currency.php): the Currency column, a currency in the
 * amount's own cell, what is left out and named, what is asked, and the
 * running balance over the lines that are kept. Every statement is made up.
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

// The rows of a CSV written in the test, split on its semicolons.
function erp_bank_currency_test_rows($csv)
{
	return array_map(function ($line) {
		return explode(';', $line);
	}, explode("\n", $csv));
}

// What the screen opens with, and what taking it in would answer.
function erp_bank_currency_test_check($csv, $currency = 'TRY', $choices = array(), $stored = null)
{
	$rows = erp_bank_currency_test_rows($csv);
	$mapping = $choices + erp_bank_screen_mapping(($stored === null) ? erp_bank_default_mapping() : $stored, $rows, false, $currency);
	$check = erp_bank_mapping_check($mapping, $rows, false, $currency);
	$check['lines'] = array_column(erp_bank_preview($rows, $check['mapping'], 100, $currency)['lines'], 'amount');
	$check['differs'] = ($check['balance'] !== null) && ($check['balance']['line'] !== null);

	return $check;
}

function test_erp_bank_currency_column_of_the_issue_is_refused()
{
	$check = erp_bank_currency_test_check("Date;Description;Amount;Currency\n23.09.2026;Invoice 1042;1.250,00;USD\n24.09.2026;Rent;-800,00;USD", 'TRY', array('sign' => 'plus_in'));

	pg_assert_same(array('col_currency'), array_keys($check['errors']));
	pg_assert_true(strpos($check['errors']['col_currency'], 'TRY') !== false);
	pg_assert_true(strpos($check['errors']['col_currency'], 'USD (2)') !== false);
	pg_assert_same(array('USD' => 2), $check['others']);
}

function test_erp_bank_currency_mixed_lines_are_left_out_and_named()
{
	$csv = "Date;Description;Amount;Currency;Balance\n"
		. "22.09.2026;Sale;1.000,00;TRY;1.000,00\n"
		. "23.09.2026;Invoice 1042;1.250,00;USD;1.250,00\n"
		. "24.09.2026;Rent;-800,00;;200,00\n"
		. "25.09.2026;Fee;-3,50;usd;1.246,50\n"
		. "26.09.2026;Fee;-5,25;EUR;94,75\n"
		. "27.09.2026;Fee;-10,10;tl;189,90";
	$check = erp_bank_currency_test_check($csv);

	pg_assert_same(array(), $check['errors']);
	pg_assert_same(3, $check['mapping']['currency']);
	pg_assert_same('plus_in', $check['mapping']['sign'], 'read from the balance of the kept lines');
	pg_assert_same(array(100000, -80000, -1010), $check['lines']);
	pg_assert_same(array('USD' => 2, 'EUR' => 1), $check['others']);
	pg_assert_same(false, $check['differs'], 'the balance over the kept lines');

	// The same file, taken into its account in dollars: an empty cell is that
	// account's currency, and its balance does not follow it.
	pg_assert_same(array(125000, -80000, -350), erp_bank_currency_test_check($csv, 'USD', array('sign' => 'plus_in', 'balance' => -1))['lines']);
}

function test_erp_bank_currency_in_the_amounts_cell_keeps_the_same_rule()
{
	$csv = "Date;Description;Debit;Credit;Balance\n22.09.2026;Sale;;1.000,00;1.000,00\n23.09.2026;Invoice;;50,00 €;50,00 €\n24.09.2026;Rent;800,00;;200,00";
	$check = erp_bank_currency_test_check($csv);

	pg_assert_same(array(), $check['errors']);
	pg_assert_same(array(100000, -80000), $check['lines']);
	pg_assert_same(array('EUR' => 1), $check['others']);

	// Either place is enough.
	$check = erp_bank_currency_test_check("Date;Description;Amount;Currency\n22.09.2026;Sale;1.000,00;TRY\n23.09.2026;Invoice;-50,00 USD;TRY\n24.09.2026;Rent;-70,00 TL;EUR", 'TRY', array('sign' => 'plus_in'));
	pg_assert_same(array(100000), $check['lines']);
	pg_assert_same(array('USD' => 1, 'EUR' => 1), $check['others']);
}

function test_erp_bank_currency_cells_that_say_it()
{
	foreach (array('TRY', 'try', ' TL ', '₺', 'TRL', 'YTL', 'Türk Lirası', 'TÜRK LİRASI', 'Turkish Lira', 'Türkische Lira', 'TRY - Türk Lirası', 'TRY Türk Lirası', 'Türk Lirası (TL)', "\u{00A0}TRY") as $cell) {
		pg_assert_same('TRY', erp_bank_currency_read($cell, 'TRY'), $cell);
	}

	foreach (array('EUR' => '€', 'USD' => 'US$', 'GBP' => 'İngiliz Sterlini', 'CHF' => 'Schweizer Franken') as $code => $cell) {
		pg_assert_same($code, erp_bank_currency_read($cell, 'TRY'), $cell);
	}

	pg_assert_same('USD', erp_bank_currency_read('Amerikan Doları', 'TRY'));
	pg_assert_same('EUR', erp_bank_currency_read('EUR (€)', 'TRY'));
	pg_assert_same('', erp_bank_currency_read('  ', 'TRY'));

	// Several currencies have it, or the cell says two things.
	foreach (array('$', 'kr', '¥', 'Dollar', 'Dolar', 'Lira', 'Lübnan Lirası', 'Mısır Lirası', 'TRY/USD', '-', '949', 'lei', 'Invoice') as $cell) {
		pg_assert_same(null, erp_bank_currency_read($cell, 'TRY'), $cell);
	}

	pg_assert_same('GBP', erp_bank_currency_read('£', 'TRY'));
	pg_assert_same(null, erp_bank_currency_read('£', 'EGP'));
}

function test_erp_bank_currency_a_sign_of_several_is_asked()
{
	$csv = "Date;Description;Amount;Currency\n22.09.2026;Sale;1.000,00;\$\n23.09.2026;Invoice;50,00;CAD\n24.09.2026;Rent;-70,00;\$";
	$field = erp_bank_currency_field(3, '$');
	$check = erp_bank_currency_test_check($csv, 'CAD', array('sign' => 'plus_in'));

	pg_assert_same(array($field), array_keys($check['errors']));

	$own = erp_bank_currency_test_check($csv, 'CAD', array('sign' => 'plus_in', 'currencies' => array('$' => 'own')));
	pg_assert_same(array(100000, 5000, -7000), $own['lines']);

	$other = erp_bank_currency_test_check($csv, 'CAD', array('sign' => 'plus_in', 'currencies' => array('$' => 'other')));
	pg_assert_same(array(5000), $other['lines']);
	pg_assert_same(array('$' => 2), $other['others']);

	// The answer stands for the next file; a new sign is asked.
	$next = str_replace('CAD', 'kr', $csv);
	$check = erp_bank_currency_test_check($next, 'CAD', array(), array('sign_asked' => true) + $own['mapping']);
	pg_assert_same(array(erp_bank_currency_field(3, 'kr')), array_keys($check['errors']));
	pg_assert_same(array('$' => 'own'), $check['mapping']['currencies']);
}

function test_erp_bank_currency_balance_that_counts_the_lines_left_out()
{
	$csv = "Date;Description;Amount;Currency;Balance\n22.09.2026;Sale;1.000,00;TRY;1.000,00\n23.09.2026;Card abroad;-50,00;USD;950,00\n24.09.2026;Rent;-100,00;TRY;850,00\n25.09.2026;Fee;-10,00;TRY;840,00";
	$check = erp_bank_currency_test_check($csv, 'TRY', array('sign' => 'plus_in', 'balance' => 4));

	pg_assert_same(true, $check['differs']);
	pg_assert_same(true, $check['balance']['counts']);
	pg_assert_true(strpos(erp_bank_balance_refusal($check['balance'], 'TRY', $check['others']), 'USD (1)') !== false);

	// With no currency column the amounts are the account's own.
	$check = erp_bank_currency_test_check($csv, 'TRY', array('sign' => 'plus_in', 'balance' => 4, 'currency' => -1));
	pg_assert_same(false, $check['differs']);
	pg_assert_same(4, count($check['lines']));
}

function test_erp_bank_currency_column_is_found_by_heading_and_values()
{
	$guess = function ($heading, $cells) {
		$rows = erp_bank_currency_test_rows($heading . "\n23.09.2026;Invoice 1042;1.250,00;" . $cells[0] . "\n24.09.2026;Rent of the shop;-800,00;" . $cells[1]);

		return erp_bank_guess($rows)['currency'];
	};

	foreach (array('Currency', 'Para Birimi', 'Döviz Cinsi', 'Währung', 'WÄHRUNG', 'Devise', 'Moneda', 'Valuta', 'Waluta', 'Unknown word') as $word) {
		pg_assert_same(3, $guess('Date;Description;Amount;' . $word, array('EUR', 'TRY')), $word);
	}

	pg_assert_same(3, $guess('Date;Description;Amount;Currency', array('$', 'TRY')), 'the heading says it');
	pg_assert_same(-1, $guess('Date;Description;Amount;Note', array('$', 'TRY')));
	pg_assert_same(-1, $guess('Date;Description;Amount;Original currency', array('EUR', 'USD')));
	pg_assert_same(-1, $guess('Date;Description;Amount;İşlem Para Birimi', array('EUR', 'USD')), 'left to the person');

	// The balance has a currency of its own.
	pg_assert_same(3, $guess('Buchungstag;Text;Betrag;Währung;Saldo;Währung', array('EUR;100,00;TRY', 'USD;200,00;TRY')));
	// The currency of the amount the bank converted from.
	pg_assert_same(-1, $guess('Date;Description;Amount;Foreign amount;Currency', array('30,00;USD', '20,00;EUR')));
}

function test_erp_bank_currency_column_is_remembered_and_looked_for_again()
{
	$plain = "Date;Description;Amount\n22.09.2026;Sale;1.000,00\n23.09.2026;Rent;-70,00";
	$first = erp_bank_currency_test_check($plain, 'TRY', array('sign' => 'plus_in'));
	pg_assert_same(-1, $first['mapping']['currency']);

	$next = erp_bank_currency_test_check("Date;Description;Amount;Currency\n22.10.2026;Sale;1.000,00;USD\n23.10.2026;Rent;-70,00;TRY", 'TRY', array('sign' => 'plus_in'), $first['mapping']);
	pg_assert_same(3, $next['mapping']['currency']);
	pg_assert_true(in_array('currency', $next['mapping']['guessed'], true));
	pg_assert_same(array(-7000), $next['lines']);

	// Columns stored before this one was known.
	$old = array_diff_key($first['mapping'], array('currency' => 0, 'currencies' => 0));
	pg_assert_same(3, erp_bank_currency_test_check("Date;Description;Amount;Currency\n22.10.2026;Sale;1.000,00;USD\n23.10.2026;Rent;-70,00;TRY", 'TRY', array(), $old)['mapping']['currency']);
}

function test_erp_bank_currency_wrong_column_is_refused()
{
	$csv = "Date;Description;Amount\n22.09.2026;Invoice 1042;1.000,00\n23.09.2026;Rent;-70,00";

	foreach (array(1, 2) as $column) {
		$check = erp_bank_currency_test_check($csv, 'TRY', array('sign' => 'plus_in', 'currency' => $column));
		pg_assert_same(array('col_currency'), array_keys($check['errors']), 'column ' . $column);
	}
}
