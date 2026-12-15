<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Currency box of an expense opened again for a change after its
 * currency was taken off the ERP's list. The box offered only the enabled
 * currencies, so it showed the home currency and a plain save wrote the
 * same figure in it: 100 EUR became 100 of the home currency. The stored
 * code now stays in the list, marked as not enabled, and the save refuses
 * it with "That currency is not enabled for the ERP." until another
 * currency is picked on purpose.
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

function test_erp_expense_form_keeps_a_stored_expense_currency()
{
	$options = array('TRY - Lira' => 'TRY', 'USD - Dollar' => 'USD');
	$expense = array('id' => 7, 'currency' => 'EUR', 'exchange_rate' => 35.5, 'total_amount' => 10000);
	$kept = erp_invoice_form_keep_currency($options, $expense);

	pg_assert_same('EUR', end($kept), 'the stored expense currency is offered, so the box does not fall to the home currency');
	pg_assert_same('EUR (' . lang('not enabled for the ERP') . ')', key($kept), 'the option says the currency is off the list');
	pg_assert_same($options, erp_invoice_form_keep_currency($options, null), 'a new expense adds nothing');
}

function test_erp_expense_form_currency_box_wired()
{
	$form = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_erp_expense.php');

	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_form.php');", $form, 'the expense form loads the shared helper');
	pg_assert_contains("'options' => erp_invoice_form_keep_currency(erp_fx_currency_options(), \$existing)", $form, 'the Currency box keeps the stored code');
}
