<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the own-currency side of an ERP account's balance where it leaves
 * the panel: the reconciliation letter's currency sentence
 * (erp_reconciliation_fc_sentence(), includes/erp/reconciliation.php) and the
 * balance a sent letter shows in the file manager (erp_files_letter_payload(),
 * includes/erp/files.php). The letter wrote the own-currency figure unsigned
 * with its ISO code twice, so a figure running against the base balance read
 * as running the same way; the file manager wrote the base balance unsigned.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/reconciliation.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/archive.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/files.php');

// The currency code is left empty: a named currency reads its symbol from the
// currencies table, and the side is what is under test. Each expected value is
// the formatted amount alone, so a code added after it would fail the match.

// Both figures run the same way: the letter's base sentence already says the
// side, so the currency sentence only restates the amount, once.
function test_erp_reconciliation_fc_sentence_same_side_states_amount()
{
	$amount = erp_money_out_currency(25000, '', false);

	pg_assert_same(lang(array('string' => 'In the currency of your account that is {var:1}.', 'vars' => $amount)), erp_reconciliation_fc_sentence(25000, 2500, ''));
	pg_assert_same(lang(array('string' => 'In the currency of your account that is {var:1}.', 'vars' => $amount)), erp_reconciliation_fc_sentence(-25000, -2500, ''));
}

// The own-currency figure runs against the base balance: a credit in base terms
// with the account owing in its own currency names that debit, and the other
// way round.
function test_erp_reconciliation_fc_sentence_other_side_names_its_side()
{
	$amount = erp_money_out_currency(25000, '', false);

	pg_assert_same(lang(array('string' => 'In the currency of your account that is a debit balance of {var:1} in our favour.', 'vars' => $amount)), erp_reconciliation_fc_sentence(25000, -2500, ''));
	pg_assert_same(lang(array('string' => 'In the currency of your account that is a credit balance of {var:1} in your favour.', 'vars' => $amount)), erp_reconciliation_fc_sentence(-25000, 2500, ''));
}

// A zero base balance says no side, so a non-zero own-currency figure names its
// own.
function test_erp_reconciliation_fc_sentence_zero_base_names_its_side()
{
	$amount = erp_money_out_currency(9900, '', false);

	pg_assert_same(lang(array('string' => 'In the currency of your account that is a credit balance of {var:1} in your favour.', 'vars' => $amount)), erp_reconciliation_fc_sentence(-9900, 0, ''));
}

// Money of another currency on the account: the own-currency figure is not the
// base balance said in another currency, so the sentence does not restate it.
function test_erp_reconciliation_fc_sentence_with_money_of_another_currency()
{
	$amount = erp_money_out_currency(100000, '', false);

	pg_assert_same(lang(array('string' => 'The movements made in the currency of your account, taken alone, show a debit balance of {var:1} in our favour.', 'vars' => $amount)), erp_reconciliation_fc_sentence(100000, 55000, '', -55000));
	pg_assert_same(lang(array('string' => 'The movements made in the currency of your account, taken alone, show a credit balance of {var:1} in your favour.', 'vars' => $amount)), erp_reconciliation_fc_sentence(-100000, 55000, '', 165000));
}

// The figure under the letter's balance box sits above the base balance's
// Debit / Credit caption: it carries its own caption when it runs the other
// way or the base balance is zero, and its code once.
function test_erp_reconciliation_fc_figure_names_its_side()
{
	$amount = erp_money_out_currency(25000, '', false);

	pg_assert_same($amount, erp_reconciliation_fc_figure(25000, 2500, ''));
	pg_assert_same($amount . ' ' . lang('Debit'), erp_reconciliation_fc_figure(25000, -2500, ''));
	pg_assert_same($amount . ' ' . lang('Credit'), erp_reconciliation_fc_figure(-25000, 2500, ''));
	pg_assert_same($amount . ' ' . lang('Credit'), erp_reconciliation_fc_figure(-25000, 0, ''));
}

function erp_reconciliation_fc_side_test_letter_row($balance_base)
{
	return array(
		'id' => 4,
		'created_at' => 0,
		'kept_file_id' => 0,
		'kept_file_name' => '',
		'kept_size' => 0,
		'kept_at' => 0,
		'reference' => 'MUT-20261215-7',
		'account_title' => 'Acme',
		'tax_number' => '',
		'as_of' => '2026-12-15',
		'from_date' => '2026-01-01',
		'account_id' => 7,
		'balance_base' => $balance_base,
		'sent_to' => 'acme@example.com',
		'user_username' => '',
	);
}

// The file manager's balance of a sent letter says which side it is on.
function test_erp_files_letter_balance_names_its_side()
{
	$owes = erp_files_letter_payload(erp_reconciliation_fc_side_test_letter_row(2500));
	$owed = erp_files_letter_payload(erp_reconciliation_fc_side_test_letter_row(-2500));
	$zero = erp_files_letter_payload(erp_reconciliation_fc_side_test_letter_row(0));

	pg_assert_same(erp_money_out(2500) . ' ' . lang('owes you'), $owes['balance_label']);
	pg_assert_same(erp_money_out(2500) . ' ' . lang('you owe'), $owed['balance_label']);
	pg_assert_same(erp_money_out(0), $zero['balance_label']);
}

// A movement made in another currency writes its own-currency amount in
// brackets with the money formatter's symbol or code alone; the code was added
// once more after it ("250,00 EUR EUR").
function test_erp_reconciliation_movement_amount_writes_code_once()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/reconciliation.php');

	pg_assert_contains("' (' . erp_money_out_currency((int) \$row['amount'], \$row_currency, false) . ')'", $source, 'the bracketed amount is the formatter\'s alone');
	pg_assert_true(strpos($source, "false) . ' ' . \$row_currency") === false, 'no code added after it');
}
