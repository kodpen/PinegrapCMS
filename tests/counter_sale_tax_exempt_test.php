<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a counter sale without tax: who answers whether a buyer is
 * exempt, the lines and the total of such a sale, what the till keeps of the
 * switch while customers and sessions change, and POST /orders.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/local_order.php');

function counter_tax_exempt_test_source($file)
{
	return str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file));
}

// Runs $try with the till's session as given, and gives the session back.
function counter_tax_exempt_test_till(array $ecommerce, callable $try)
{
	$before = $_SESSION ?? null;
	$_SESSION = array('ecommerce' => $ecommerce);

	try {
		return $try();
	} finally {
		$_SESSION = $before;
	}
}

function test_counter_tax_exempt_only_where_somebody_says_so()
{
	pg_assert_false(pg_contact_tax_exempt(7, 'US', 'TX', '2026-12-24', null, true), 'nobody is exempt by themselves');
	pg_assert_true(pg_contact_tax_exempt(7, 'US', 'TX', '2026-12-24', true, true), 'switched on');
	pg_assert_true(pg_contact_tax_exempt(0, 'US', 'TX', '2026-12-24', true, true), 'a walk-in buyer too');
	pg_assert_false(pg_contact_tax_exempt(7, 'US', 'TX', '2026-12-24', false, true), 'switched off');
	pg_assert_false(pg_contact_tax_exempt(7, 'US', 'TX', '2026-12-24', true, false), 'never while the shop does not offer it');
	pg_assert_false(pg_local_order_tax_exempt(7, true), 'the runner has no shop settings: not offered');
}

function test_counter_tax_exempt_lines_carry_no_tax()
{
	$rows = array(
		array('id' => 1, 'product_id' => 1, 'quantity' => 3, 'price' => 795, 'taxable' => 1, 'tax_rate' => '10.000'),
		array('id' => 2, 'product_id' => 2, 'quantity' => 1, 'price' => 1999, 'taxable' => 1, 'tax_rate' => null),
	);
	$lines = pg_local_order_lines($rows, true);
	$totals = local_sale_totals($lines);

	pg_assert_same(array(0.0, 0.0), array_column($lines, 'rate'), 'the product\'s own rate too');
	pg_assert_same(array(0, 0), array_column($lines, 'tax'));
	pg_assert_same(4384, $totals['net']);
	pg_assert_same(4384, $totals['gross'], 'the buyer pays the price');
	pg_assert_same(array(795, 1999), array_column($lines, 'unit_gross'));
}

// The exemption is the buyer's: it stays when the first customer is picked
// on a walk-in sale and goes when the customer is replaced or removed.
function test_counter_tax_exempt_follows_the_customer()
{
	$on = array('on' => true, 'by' => 'ayse');
	$school = array('contact_id' => 7, 'account_id' => 0, 'label' => 'School', 'name' => 'School');
	$shop = array('contact_id' => 8) + $school;

	counter_tax_exempt_test_till(array('local_sale_tax_exempt' => $on, 'local_sale_customer' => $school), function () use ($school, $shop) {
		pg_assert_same('', local_sale_drop_tax_exempt(null), 'the first customer picked');
		pg_assert_same('', local_sale_drop_tax_exempt($school), 'the same customer picked again');
		pg_assert_same(true, local_sale_tax_exempt_switched());

		pg_assert_contains('Tax-exempt was switched off', local_sale_drop_tax_exempt($shop), 'another one: said to the operator');
		pg_assert_same(null, local_sale_tax_exempt_switched());
		pg_assert_same('', local_sale_drop_tax_exempt($shop), 'nothing was on: nothing said');
	});

	counter_tax_exempt_test_till(array('local_sale_tax_exempt' => array('on' => false) + $on, 'local_sale_customer' => $school), function () use ($school) {
		pg_assert_same('', local_sale_drop_tax_exempt($school));
		pg_assert_same(false, local_sale_tax_exempt_switched(), 'switched off for this customer: stays off');
		pg_assert_same('', local_sale_drop_tax_exempt(null));
		pg_assert_same(null, local_sale_tax_exempt_switched(), 'switched off before any customer: the first one\'s certificate answers');
	});

	counter_tax_exempt_test_till(array('local_sale_tax_exempt' => $on, 'local_sale_customer' => $school), function () {
		$cleared = local_sale_clear_customer();
		pg_assert_contains('Tax-exempt was switched off', $cleared['message'], 'the customer removed');
		pg_assert_same(null, local_sale_tax_exempt_switched());
	});
}

function test_counter_tax_exempt_switch_is_refused_while_not_offered()
{
	counter_tax_exempt_test_till(array('local_sale_tax_exempt' => array('on' => true, 'by' => 'ayse')), function () {
		$res = local_sale_set_tax_exempt(array('username' => 'ayse'), true);
		pg_assert_false($res['ok']);
		pg_assert_contains('Allow tax-exempt', $res['message']);
		pg_assert_same('', local_sale_render_tax_exempt(), 'no switch is drawn');
		pg_assert_false(local_sale_tax_exempt(), 'switched on before the setting went off: taxed again');

		pg_assert_true(local_sale_set_tax_exempt(array('username' => 'ayse'), false)['ok'], 'switching off is always taken');
	});
}

function test_counter_tax_exempt_every_door_asks_one_function()
{
	$code = counter_tax_exempt_test_source('includes/fn/local_order.php');
	$complete = substr($code, strpos($code, 'function pg_local_order_complete('));

	pg_assert_contains("\$input['tax_exempt'] ?? null);", $complete, 'the completion asks again');
	pg_assert_contains("tax_exempt = '\" . (\$tax_exempt ? 1 : 0) . \"',", $complete, 'written on the order');

	pg_assert_same(1, substr_count($code, 'pg_contact_tax_exempt($contact_id, (string) pg_erp_store_country(), $state, date('), 'asked for the shop\'s own place, today');

	$till = counter_tax_exempt_test_source('includes/local_sale.php');
	$done = substr($till, strpos($till, 'function local_sale_complete('), 2200);
	pg_assert_true(strpos($done, 'local_sale_log_tax_exempt(') < strpos($done, "unset(\$_SESSION['ecommerce']['local_sale_tax_exempt'])"), 'logged with the person, then off for the next sale');
	pg_assert_same(1, substr_count($till, 'pg_local_order_tax_exempt($customer'), 'the till asks in one place');

	$script = counter_tax_exempt_test_source('assets/js/add_order.js');
	pg_assert_contains("body.append('cart_tax_exempt', state.taxExempt ? 1 : 0);", $script, 'a cart taken up again keeps it');
}

function test_counter_tax_exempt_api_refuses_by_name()
{
	$code = counter_tax_exempt_test_source('includes/api/resources/orders_create.php');
	$refused = strpos($code, "'tax_exempt');");
	$checked = strpos($code, '$checked = pg_local_order_check(');

	pg_assert_true(($refused !== false) && ($refused < $checked), 'before any figure is worked out');
	pg_assert_contains('if ($tax_exempt && !pg_tax_exempt_offered())', $code);
	pg_assert_contains("'tax_exempt'       => \$tax_exempt", $code, 'handed to the completion');

	// Kept to customers with a certificate, and this one has none.
	$kept = strpos($code, "if (\$tax_exempt && !\$exempt) {");
	pg_assert_true(($kept !== false) && ($kept < $checked));
	pg_assert_same(2, substr_count($code, "'tax_exempt');"));
}

function test_counter_tax_exempt_prices_do_not_say_tax_included()
{
	pg_assert_same(lang('Tax-Exempt'), local_sale_till_price_label(true));
	pg_assert_contains('data-sale-price-label', counter_tax_exempt_test_source('add_order.php'), 'the column captions follow the switch');
}
