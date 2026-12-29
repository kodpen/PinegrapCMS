<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the counter sale's payment (includes/local_sale.php,
 * includes/fn/local_order.php, assets/js/add_order.js): the way of paying
 * the next sale starts from, and what a completed sale says when its
 * invoice failed and the money taken was therefore not recorded.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(dirname(__DIR__) . '/pinegrap/includes/fn/local_order.php');
require_once(__DIR__ . '/add_order_cash_test.php');

// "Collect later" puts the amount on the buyer's account. It is this
// buyer's, like a split: the next sale (whose customer card starts empty)
// started on "Collect later" too, and a walk-in buyer's cash went unrecorded
// with the amount owed by the walk-in account.
function test_local_sale_payment_next_method_on_the_server()
{
	pg_assert_same('cash', local_sale_next_method('later'), 'Collect later is not carried to the next sale');
	pg_assert_same('cash', local_sale_next_method('split'), 'a split is not carried either');
	pg_assert_same('card', local_sale_next_method('card'), 'card is remembered');
	pg_assert_same('cheque', local_sale_next_method('cheque'), 'cheque is remembered');
	pg_assert_same('cash', local_sale_next_method('cash'), 'cash is remembered');

	$sale = pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/local_sale.php');
	pg_assert_contains("'method' => local_sale_next_method(\$pay_method)", $sale, 'the session remembers the next sale\'s method');
}

function test_local_sale_payment_next_method_on_the_screen()
{
	$methods = add_order_cash_test_run(array('nextSaleMethod'), '[nextSaleMethod("later"), nextSaleMethod("split"), nextSaleMethod("card"), nextSaleMethod("transfer"), nextSaleMethod("cash")]');

	if ($methods === null) {
		return;
	}

	pg_assert_same(array('cash', 'cash', 'card', 'transfer', 'cash'), $methods, 'the done card resets later and split to cash');

	$script = pg_test_read_source(dirname(__DIR__) . '/pinegrap/assets/js/add_order.js');
	pg_assert_contains('nextSaleMethod(state.method)', $script, 'showDone() uses it');
}

// The next sale's cash has to go to a drawer: after a card, a transfer, a
// split or "Collect later" the way of paying went back to cash and the till
// of that sale stayed, so the cash was recorded at the card terminal.
function test_local_sale_payment_next_till_on_the_server()
{
	$tills = array(
		array('id' => '2', 'kind' => 'bank'),
		array('id' => '3', 'kind' => 'pos'),
		array('id' => '1', 'kind' => 'cash'),
		array('id' => '4', 'kind' => 'cash'),
	);

	pg_assert_same(1, local_sale_start_till($tills, 'cash', 3, true), 'back to cash: the first drawer, not the card terminal');
	pg_assert_same(4, local_sale_start_till($tills, 'cash', 4, true), 'the second drawer stays');
	pg_assert_same(2, local_sale_start_till($tills, 'cash', 2, false), 'a till picked by hand for cash is remembered');
	pg_assert_same(3, local_sale_start_till($tills, 'card', 3, false), 'the card terminal goes on with cards');
	pg_assert_same(1, local_sale_start_till($tills, 'cash', 0, false), 'nothing remembered: a drawer for cash, not the first in the list');
	pg_assert_same(3, local_sale_start_till($tills, 'card', 9, false), 'a closed till is replaced by one of the kind');
	pg_assert_same(2, local_sale_start_till(array($tills[0]), 'cash', 0, false), 'no drawer: the first there is');
	pg_assert_same(0, local_sale_start_till(array(), 'cash', 3, true), 'no till at all');
}

function test_local_sale_payment_next_till_on_the_screen()
{
	$options = 'function till(kind) { var o = ["bank", "pos", "cash", "cash"].map(function (k) { return {getAttribute: function () { return k; }}; }); return {options: o, selectedIndex: kind}; }';
	$run = 'function (at, method, touched, keep) { el.till = till(at); state.tillTouched = touched; pickTill(method, keep); return el.till.selectedIndex; }';
	$tills = add_order_cash_test_run(array('tillFits', 'pickTill', 'pickTillIn'), '(function () { global.el = {}; global.state = {}; global.tillKinds = {cash: ["cash"], card: ["pos", "credit_card", "bank"]}; ' . $options . ' var run = ' . $run . '; return ['
		. 'run(1, "cash", false, true), run(3, "cash", false, true), run(1, "cash", true, false), run(3, "cash", true, false), run(0, "card", false, false)]; })()');

	if ($tills === null) {
		return;
	}

	pg_assert_same(array(2, 3, 2, 3, 1), $tills, 'a done sale and a pressed way of paying leave no till that cannot hold the money');

	$script = pg_test_read_source(dirname(__DIR__) . '/pinegrap/assets/js/add_order.js');
	pg_assert_contains('pickTill(state.method, true)', $script, 'showDone() puts the till right with the way of paying');
}

// A failed invoice ended the completion before the money was recorded: the
// cash or card payment taken was in no till and nothing said so, and
// "Try the invoice again" then issued an invoice left owed on the account.
function test_local_sale_payment_unrecorded_when_the_invoice_failed()
{
	foreach (array('cash', 'card', 'transfer', 'cheque', 'other', 'split') as $method) {
		pg_assert_true(pg_local_order_payment_unrecorded_warning($method, true, 15281) !== '', $method . ': the payment taken is named as not recorded');
	}

	pg_assert_same('', pg_local_order_payment_unrecorded_warning('later', true, 15281), 'Collect later takes no money');
	pg_assert_same('', pg_local_order_payment_unrecorded_warning('cash', false, 15281), 'without the cash right the payment is never recorded here');
	pg_assert_same('', pg_local_order_payment_unrecorded_warning('cash', true, 0), 'a sale of nothing takes no money');

	$order = pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/fn/local_order.php');
	pg_assert_contains('pg_local_order_payment_unrecorded_warning($pay_method, local_sale_can_cash($user), (int) $totals[\'gross\'])', $order, 'the failed invoice adds it');
}

// A cashier without the ERP cash right got no ways of paying, so a sale the
// buyer pays later went in as cash: no credit limit weighed, paid access open
// at once. They say whether it is paid now or collected later.
function test_local_sale_payment_choices_without_the_cash_right()
{
	pg_assert_same(array('cash', 'later'), array_keys(local_sale_pay_choices(true, false)), 'paid now or collected later');
	pg_assert_same(array('cash', 'card', 'transfer', 'later'), array_keys(local_sale_pay_choices(true, true)), 'with the right and a till as before');
	pg_assert_same(array(), local_sale_pay_choices(false, false), 'the ERP off as before');

	// A shop with no till set up records no money either.
	$sale = pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/local_sale.php');
	pg_assert_contains('return local_sale_can_cash($user) && (local_sale_tills() !== array());', $sale, 'the right and a till');

	$without = local_sale_method_labels(false);
	pg_assert_same('Paid now', $without['cash'], 'the money taken is not called cash');
	pg_assert_same('Collect later', $without['later']);
	pg_assert_same(local_sale_methods(), local_sale_method_labels(true), 'with the right as before');
}

// Both start on "Paid now": nothing of the last sale sticks, nor a way of
// paying remembered from before the right was taken away.
function test_local_sale_payment_starts_paid_now_without_the_cash_right()
{
	$choices = local_sale_pay_choices(true, false);

	foreach (array('', 'cash', 'card', 'cheque', 'later', 'split') as $remembered) {
		pg_assert_same('cash', local_sale_start_method($remembered, false), 'remembered: ' . $remembered);
	}

	pg_assert_true(isset($choices[local_sale_start_method('card', false)]), 'the start is one of the choices');
	pg_assert_same('card', local_sale_start_method('card', true), 'with the right the last way is kept');
	pg_assert_same('cheque', local_sale_start_method('cheque', true));
	pg_assert_same('cash', local_sale_start_method('nonsense', true));
}

// "Collect later" is weighed and holds back paid access whoever sells: the
// completion asks the way of paying, never the right.
function test_local_sale_payment_later_is_weighed_for_everybody()
{
	$account = array('credit_limit' => 10000, 'balance' => 9000);
	$owed = pg_local_order_owed('later', 1500, null);

	pg_assert_same('warn', pg_local_order_credit_answer($account, 0, $owed, 'warn')['answer']);
	pg_assert_same('refuse', pg_local_order_credit_answer($account, 0, $owed, 'block')['answer']);
	pg_assert_same('', pg_local_order_credit_answer($account, 0, pg_local_order_owed('cash', 1500, null), 'block')['answer'], 'paid now owes nothing');

	$order = pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/fn/local_order.php');
	pg_assert_contains("'access_waits_payment' => \$erp && ((int) \$totals['gross'] > 0) && in_array(pg_local_order_pay_method(\$input['pay_method'] ?? 'cash'), array('later', 'split'), true),", $order, 'the access waits by the way of paying alone');
}

// Every sale paid in full keeps the moment, whether a receipt follows or not:
// the reminders and the late fee ask the order, not who sold it.
function test_local_sale_payment_paid_now_is_stamped()
{
	foreach (array('cash', 'card', 'transfer', 'cheque', 'other') as $method) {
		pg_assert_true(pg_local_order_paid_now(true, $method, 1500), $method);
	}

	pg_assert_false(pg_local_order_paid_now(true, 'later', 1500), 'collected later');
	pg_assert_false(pg_local_order_paid_now(true, 'split', 1500), 'a split');
	pg_assert_false(pg_local_order_paid_now(true, 'cash', 0), 'nothing to pay, as on the site');
	pg_assert_false(pg_local_order_paid_now(false, 'cash', 1500), 'the ERP off');

	$order = pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/fn/local_order.php');
	$stamp = strpos($order, "\" . \$sql_paid . \"");
	pg_assert_true(($stamp !== false) && ($stamp < strpos($order, "pg_announce('order.created'")), 'written before the sale is announced');
}

// Create Order listed the tills kept in a foreign currency too. A sale is in
// the store's base currency, so such a till refused the receipt once the sale
// was complete: the money taken stood in no till and the invoice stayed open.
function test_local_sale_payment_takes_no_till_in_another_currency()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/cash.php');

	$base = erp_base_currency();
	$other = ($base === 'GBP') ? 'CHF' : 'GBP';

	pg_assert_same('', local_sale_till_refusal(array('id' => 1, 'currency' => $base), true), 'the store\'s own currency');
	pg_assert_same('', local_sale_till_refusal(array('id' => 1, 'currency' => ''), true), 'a blank one is the store\'s');
	pg_assert_contains($other, local_sale_till_refusal(array('id' => 2, 'currency' => $other), true), 'the refusal names the currency of the till');

	$sale = pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/local_sale.php');
	$tills = substr($sale, (int) strpos($sale, 'function local_sale_tills()'), 500);
	pg_assert_contains("local_sale_till_refusal(\$till) === ''", $tills, 'the lists offer none of them');

	$order = pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/fn/local_order.php');
	$check = substr($order, (int) strpos($order, 'function pg_local_order_check('));
	pg_assert_contains('? pg_local_order_till_refusal(pg_local_order_pay_method($pay_method_in), (int) ($input[\'pay_till\'] ?? 0), $split, $total)', $check, 'asked before the sale is claimed');
}
