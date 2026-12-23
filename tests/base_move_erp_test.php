<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ERP's part of the move to another base currency
 * (includes/fn/base_move_erp.php): what a document, a ledger row, a till and
 * a cost get, how a batch is cut and ended, who is refused while it runs.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_erp.php');

// A shop that moved from USD to EUR at 0.8 on second 1000.
function base_move_erp_test_move(array $more = array())
{
	return $more + pg_base_move_record('USD', 'EUR', '0.80000000', 1000, array());
}

// The document keeps its currency; its base figure and its rate are of the
// new base. No row is treated apart by its code: one drawn in the new base's
// currency keeps the value it was booked at, so its rate is not 1.
function test_base_move_erp_document_values()
{
	$move = base_move_erp_test_move();

	$old = pg_base_move_erp_values('erp_invoices', array('currency' => 'USD', 'exchange_rate' => '1.00000000', 'grand_total_base' => '5115'), $move);
	pg_assert_same(array('exchange_rate' => '0.80000000', 'grand_total_base' => 4092), $old['set']);
	pg_assert_same(array('exchange_rate' => '1.00000000', 'grand_total_base' => 5115), $old['was']);

	$third = pg_base_move_erp_values('erp_invoices', array('currency' => 'TRY', 'exchange_rate' => '0.02500000', 'grand_total_base' => '250'), $move);
	pg_assert_same(array('exchange_rate' => '0.02000000', 'grand_total_base' => 200), $third['set']);

	$new = pg_base_move_erp_values('erp_invoices', array('currency' => 'EUR', 'exchange_rate' => '1.20000000', 'grand_total_base' => '12000'), $move);
	pg_assert_same(array('exchange_rate' => '0.96000000', 'grand_total_base' => 9600), $new['set'], '100 EUR booked at 120 USD stay 96 EUR in the books');

	$none = pg_base_move_erp_values('erp_cash_transactions', array('currency' => '', 'exchange_rate' => '1.00000000', 'amount_base' => '100'), $move);
	pg_assert_same(array('currency' => 'USD', 'exchange_rate' => '0.80000000', 'amount_base' => 80), $none['set'], 'no currency was the old base');

	pg_assert_same(array(), pg_base_move_erp_values('erp_cash_accounts', array('currency' => 'EUR'), $move)['set'], 'a till keeps its currency');
	pg_assert_same(array('currency' => 'USD'), pg_base_move_erp_values('erp_cash_accounts', array('currency' => ''), $move)['set']);
}

// A ledger row is rounded plainly, also to 0; a unit cost never is.
function test_base_move_erp_rounding()
{
	$move = base_move_erp_test_move(array('rate' => '0.02000000'));

	pg_assert_same(0, pg_base_move_erp_values('erp_account_transactions', array('currency' => 'USD', 'exchange_rate' => '1', 'amount_base' => '1'), $move)['set']['amount_base']);
	pg_assert_same(array('avg_cost' => 1, 'last_cost' => 2), pg_base_move_erp_values('erp_product_costs', array('avg_cost' => '3', 'last_cost' => '99'), $move)['set']);
	pg_assert_same(array(), pg_base_move_erp_values('erp_product_costs', array('avg_cost' => '0', 'last_cost' => '0'), $move)['set']);
	pg_assert_same(-4000, pg_base_move_erp_values('erp_reconciliation_log', array('balance_base' => '-200000'), $move)['set']['balance_base']);

	$yen = base_move_erp_test_move(array('new' => 'JPY', 'rate' => '150.50000000'));
	pg_assert_same(15100, pg_base_move_erp_amount(100, $yen['rate'], 'JPY'), 'whole yen, kept in hundredths');
}

function test_base_move_erp_expense_adds_up()
{
	$set = pg_base_move_erp_values('erp_expenses', array('currency' => 'USD', 'exchange_rate' => '1.00000000', 'net_base' => '103', 'tax_base' => '103', 'total_base' => '206'), base_move_erp_test_move(array('rate' => '0.50000000')))['set'];

	pg_assert_same($set['total_base'], $set['net_base'] + $set['tax_base']);
	pg_assert_same(103, $set['total_base']);
}
