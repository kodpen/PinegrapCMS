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

function test_base_move_erp_cost_in_millionths()
{
	pg_assert_same(240000000, pg_base_move_erp_millionths('300000000', '0.80000000'));
	pg_assert_same(135467, pg_base_move_erp_millionths('169334', '0.80000000'), 'rounded to the millionth');
	pg_assert_same(1, pg_base_move_erp_millionths('1', '0.01000000'), 'never 0 from one that was not');
	pg_assert_same(0, pg_base_move_erp_millionths('0', '0.80000000'));
}

function test_base_move_erp_expense_adds_up()
{
	$set = pg_base_move_erp_values('erp_expenses', array('currency' => 'USD', 'exchange_rate' => '1.00000000', 'net_base' => '103', 'tax_base' => '103', 'total_base' => '206'), base_move_erp_test_move(array('rate' => '0.50000000')))['set'];

	pg_assert_same($set['total_base'], $set['net_base'] + $set['tax_base']);
	pg_assert_same(103, $set['total_base']);
}

// A batch ends where the record would be too long, never before its first
// row, and never leaves a row uncounted.
function test_base_move_erp_batch_is_cut_to_the_record()
{
	$rows = array();

	for ($id = 900; $id > 600; $id--) {
		$rows[] = array('id' => (string) $id, 'currency' => 'TRY', 'exchange_rate' => '0.02500000', 'net_base' => (string) (9000000000 + $id), 'tax_base' => (string) $id, 'total_base' => (string) (9000000000 + 2 * $id), 'again' => false);
	}

	$built = pg_base_move_erp_writes('erp_expenses', $rows, base_move_erp_test_move());

	pg_assert_true(($built['taken'] > 50) && ($built['taken'] < 300));
	pg_assert_same($built['taken'], $built['counts']['erp_expenses']);
	pg_assert_true(strlen(json_encode($built['writes'])) <= PG_BASE_MOVE_ERP_BYTES + 100);
	pg_assert_same(false, $built['old'], 'only documents of another currency');
	pg_assert_same(1, pg_base_move_erp_writes('erp_expenses', $rows, base_move_erp_test_move(), 1)['taken']);
}

// Rows with the same values share a write, one that already reads right has
// none, and a cost row is found by its product.
function test_base_move_erp_writes()
{
	$built = pg_base_move_erp_writes('erp_product_costs', array(
		array('id' => '9', 'avg_cost' => '500', 'last_cost' => '500', 'again' => false),
		array('id' => '8', 'avg_cost' => '0', 'last_cost' => '0', 'again' => false),
		array('id' => '7', 'avg_cost' => '500', 'last_cost' => '500', 'again' => true),
	), base_move_erp_test_move());

	pg_assert_same(1, count($built['writes']));
	pg_assert_same(array(9, 7), $built['writes'][0]['ids']);
	pg_assert_same('product_id', $built['writes'][0]['key']);
	pg_assert_same(array('erp_product_costs' => 1), $built['counts'], 'a row tried again is counted once');
	pg_assert_same(3, $built['taken']);

	$query = pg_base_move_write_query($built['writes'][0]);
	pg_assert_true(strpos($query[0], 'WHERE product_id IN (9, 7)') !== false);
	pg_assert_true(strpos(pg_base_move_missed_query($built['writes'][0])[0], 'SELECT product_id FROM') === 0);
}

// An account's balance is what its converted rows add up to.
function test_base_move_erp_account_balance()
{
	$values = pg_base_move_erp_account_values(array('currency' => 'USD', 'balance' => '10000', 'balance_fc' => '10000', 'ledger' => '7999', 'ledger_fc' => '10000'), base_move_erp_test_move());
	pg_assert_same(array('balance' => 7999), $values['set']);
	pg_assert_same(array('balance' => 10000), $values['was']);

	$even = pg_base_move_erp_account_values(array('currency' => 'EUR', 'balance' => '0', 'balance_fc' => '0', 'ledger' => '0', 'ledger_fc' => '0'), base_move_erp_test_move());
	pg_assert_same(array(), $even['set']);
}

function test_base_move_erp_tables_follow_each_other()
{
	$place = array('table' => '', 'before' => 0, 'tops' => array('erp_invoices' => 31, 'erp_accounts' => 5), 'old' => 1);
	$first = pg_base_move_erp_next($place);
	pg_assert_same(array('erp_invoices', 31), array($first['table'], $first['before']));
	$second = pg_base_move_erp_next($first);
	pg_assert_same(array('erp_accounts', 5), array($second['table'], $second['before']));
	$last = pg_base_move_erp_next($second);
	pg_assert_same(array('fx', 1), array($last['table'], $last['old']));
	$tables = array_keys(pg_base_move_erp_tables());
	pg_assert_same('erp_accounts', end($tables), 'the balances are added up from the converted ledger');
}

// A figure or a rate the columns cannot keep refuses the move.
function test_base_move_erp_too_large()
{
	pg_assert_same(false, pg_base_move_erp_too_large(1000000, 1, 0.025, '41.37500000'));
	pg_assert_same(true, pg_base_move_erp_too_large('9000000000000000', 1, 1, '41.37500000'));
	pg_assert_same(true, pg_base_move_erp_too_large(0, 1, '0.00000002', '0.02417000'), 'a rate that would become 0');
	pg_assert_same(true, pg_base_move_erp_too_large(0, 9000000000, 1, '41.37500000'));
	pg_assert_same(false, pg_base_move_erp_too_large(0, 0, 0, '0.02417000'), 'an empty table');
}

function test_base_move_erp_fx_codes()
{
	pg_assert_same('USD,EUR,GBP', pg_base_move_erp_fx_codes('USD,EUR,GBP', 'USD', 'EUR'));
	pg_assert_same('TRY,USD,GBP', pg_base_move_erp_fx_codes('usd, gbp', 'TRY', 'EUR'));
	pg_assert_same('TRY', pg_base_move_erp_fx_codes('', 'TRY', 'EUR'));

	$full = implode(',', array('EUR', 'AAA', 'BBB', 'CCC', 'DDD', 'EEE', 'FFF', 'GGG', 'HHH', 'III', 'JJJ', 'KKK', 'LLL', 'MMM', 'NNN', 'OOO'));
	$codes = pg_base_move_erp_fx_codes($full, 'TRY', 'EUR');
	pg_assert_true((strlen($codes) <= 64) && (strpos($codes, 'TRY,AAA') === 0) && (substr($codes, -3) === 'OOO'), 'the new base gives way');
}

// The old base's records ask for foreign currency; an incoming e-document
// and a row in another currency do not.
function test_base_move_erp_row_is_old()
{
	$move = base_move_erp_test_move();
	pg_assert_same(true, pg_base_move_erp_row_is_old('erp_invoices', array('currency' => 'USD'), $move));
	pg_assert_same(true, pg_base_move_erp_row_is_old('erp_cash_accounts', array('currency' => ''), $move));
	pg_assert_same(false, pg_base_move_erp_row_is_old('erp_invoices', array('currency' => 'EUR'), $move));
	pg_assert_same(false, pg_base_move_erp_row_is_old('erp_edoc_inbox', array('currency' => 'USD'), $move));
	pg_assert_same(false, pg_base_move_erp_row_is_old('erp_settlements', array(), $move));
}

// Refused from the opening until this part is through, and afterwards only a
// request that may have begun before the change.
function test_base_move_erp_who_is_refused()
{
	$open = base_move_erp_test_move();
	pg_assert_same('open', pg_base_move_erp_state($open, 'EUR'));
	pg_assert_same('open', pg_base_move_erp_state($open, 'USD'));

	$through = base_move_erp_test_move(array('done' => array('erp' => array())));
	pg_assert_same('', pg_base_move_erp_state($through, 'EUR'));
	pg_assert_same('old', pg_base_move_erp_state($through, 'USD'));
	pg_assert_same('', pg_base_move_erp_state(array('finished' => 5) + $through, 'EUR'));
	pg_assert_same('', pg_base_move_erp_state(null, 'USD'));

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/ledger.php');
	pg_assert_true(strpos($source, 'pg_base_move_erp_refusal(true)') !== false, 'every ERP write asks where its transaction begins');
}

function test_base_move_erp_pack_note()
{
	$move = base_move_erp_test_move(array('at' => mktime(12, 0, 0, 12, 23, 2026), 'done' => array('erp' => array())));

	pg_assert_true(strpos(pg_base_move_erp_note('2026-12-01', 'EUR', $move), '0.80000000') !== false);
	pg_assert_same('', pg_base_move_erp_note('2026-12-24', 'EUR', $move), 'a pack of later days');
	pg_assert_same('', pg_base_move_erp_note('2026-12-01', 'TRY', $move), 'the base was changed again by hand');
	pg_assert_same('', pg_base_move_erp_note('2026-12-01', 'EUR', null));
}

// A document drawn in what is now the base, booked at another value: it is
// read at its rate, and its exchange difference is real.
function test_base_move_erp_document_of_the_new_base_has_a_difference()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
	$base = erp_base_currency();

	pg_assert_same(true, erp_document_in_base(array('currency' => $base, 'exchange_rate' => '1.00000000'), true));
	pg_assert_same(true, erp_document_in_base(array('currency' => $base), true));
	pg_assert_same(false, erp_document_in_base(array('currency' => $base, 'exchange_rate' => '0.96000000'), true));
	pg_assert_same(true, erp_document_in_base(array('currency' => $base, 'exchange_rate' => '0.96000000'), false), 'a base changed by hand left rates to the old one');
	pg_assert_same(false, erp_document_in_base(array('currency' => 'XXX', 'exchange_rate' => '1.00000000'), false));

	// 100.00 booked at 96.00, paid with 100.00 of the base: 4.00 gained.
	pg_assert_same(400, erp_fx_difference(10000, 10000, 10000, 9600, 0, 0, 0.96));
}
