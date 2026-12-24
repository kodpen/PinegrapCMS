<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The currency of a draft invoice, quote or purchase order opened again for
 * editing after its currency was taken off the ERP's list, or after foreign
 * currencies were switched off. The Currency box offered only the enabled
 * currencies, so it showed the home currency and a plain save rewrote the
 * document in it, its figures unchanged: 100 EUR became 100 of the home
 * currency. The stored currency now stays in the list, and with foreign
 * currencies off the save keeps it, so the save is refused with "That
 * currency is not enabled for the ERP." instead.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_form.php');

function test_erp_invoice_form_keep_currency_adds_the_stored_currency()
{
	$options = array('TRY - Lira' => 'TRY', 'USD - Dollar' => 'USD');
	$kept = erp_invoice_form_keep_currency($options, array('currency' => 'eur'));

	pg_assert_same(3, count($kept), 'one option is added');
	pg_assert_same('EUR', end($kept), 'the stored code is offered');
	pg_assert_same('EUR (' . lang('not enabled for the ERP') . ')', key($kept), 'the option says the currency is off the list');
}

function test_erp_invoice_form_keep_currency_leaves_listed_or_missing()
{
	$options = array('TRY - Lira' => 'TRY', 'USD - Dollar' => 'USD');

	pg_assert_same($options, erp_invoice_form_keep_currency($options, array('currency' => 'usd')), 'a listed currency is not added twice');
	pg_assert_same($options, erp_invoice_form_keep_currency($options, null), 'a new document adds nothing');
	pg_assert_same($options, erp_invoice_form_keep_currency($options, array('currency' => '')), 'no stored currency adds nothing');
}

function test_erp_invoice_form_currency_follows_the_box_while_fx_is_on()
{
	pg_assert_same('USD', erp_invoice_form_currency(' usd ', true, array('currency' => 'EUR'), 'TRY'), 'the box decides');
	pg_assert_same('TRY', erp_invoice_form_currency('', true, null, 'TRY'), 'an empty box is the home currency');
}

function test_erp_invoice_form_currency_keeps_the_stored_one_while_fx_is_off()
{
	pg_assert_same('EUR', erp_invoice_form_currency('', false, array('currency' => 'eur'), 'TRY'), 'a stored foreign currency is kept, not turned into the home one');
	pg_assert_same('TRY', erp_invoice_form_currency('USD', false, null, 'TRY'), 'a new document is in the home currency');
	pg_assert_same('TRY', erp_invoice_form_currency('', false, array('currency' => 'TRY'), 'TRY'), 'a stored home currency stays');
}

function test_erp_invoice_form_currency_wired_into_the_form()
{
	$form = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/invoice_form.php');

	pg_assert_contains("erp_invoice_form_keep_currency(erp_fx_currency_options(), \$options['stored'] ?? null)", $form);
	pg_assert_contains("erp_invoice_form_currency(\$liveform->get_field_value('currency'), erp_fx_enabled(), \$stored, \$base)", $form);
}

function test_erp_invoice_form_currency_steps_names_the_whole_unit_currencies()
{
	pg_assert_same(array('JPY' => 100, 'KRW' => 100), erp_invoice_form_currency_steps(array('EUR', '', 'JPY', 'krw', 'USD')));
	pg_assert_same(array(), erp_invoice_form_currency_steps(array('EUR', '')), 'no such currency');

	// The invoice editor and the expense form hand their scripts one list.
	foreach (array('includes/erp/invoice_form.php', 'add_erp_expense.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains('erp_invoice_form_currency_steps(', $source, $file);
		pg_assert_contains('data-currency-steps="', $source, $file);
	}
}
