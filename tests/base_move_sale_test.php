<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for new sales while the shop moves to another base currency
 * (includes/fn/base_move_sale.php): every way that adds a product to a cart
 * or places an order asks first, the open payment of a fee or a deposit is
 * worked out again, and a stuck move is told.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/checkout_source.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_sale.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_in_flight.php');

// A shop that moves from USD to EUR at 0.8 since second 1000.
function base_move_sale_test_move(array $more = array())
{
	return $more + pg_base_move_record('USD', 'EUR', '0.80000000', 1000, array());
}

// The catalogue is converted, orders and ERP are not.
function base_move_sale_test_priced(array $more = array())
{
	return base_move_sale_test_move($more + array('done' => array('balances' => array(), 'catalogue' => array(), pg_base_move_sale_part() => array())));
}

// Every file of the software with a call of a function, not its definition,
// a method of the same name or a comment.
function base_move_sale_test_callers($function)
{
	$found = array();
	$files = array_merge(glob(PG_FUNCTIONS_DIR . '/*.php'), array());
	$walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes', FilesystemIterator::SKIP_DOTS));

	foreach ($walk as $file) {
		if (substr((string) $file, -4) === '.php') {
			$files[] = (string) $file;
		}
	}

	foreach ($files as $file) {
		$source = (string) file_get_contents($file);

		if ((strpos($source, $function . '(') !== false)
			&& (preg_match('/^(?!\s*(?:\/\/|\*|#))(?!.*function ' . $function . '\().*(?<![\w$>:])' . $function . '\(/m', preg_replace('/\/\/.*$/m', '', $source)) === 1)) {
			$found[] = str_replace('\\', '/', substr($file, strlen(PG_FUNCTIONS_DIR) + 1));
		}
	}

	sort($found);

	return $found;
}

// Each way that puts a product into a cart asks before it does.
function test_base_move_sale_every_add_to_cart_asks()
{
	foreach (array('add_order_item', 'add_pending_offers') as $function) {
		$callers = base_move_sale_test_callers($function);
		pg_assert_true(count($callers) >= 3, $function . ' has its callers');

		foreach ($callers as $file) {
			$source = pg_test_checkout_source($file);
			pg_assert_true((strpos($source, 'pg_base_move_sale_held()') !== false) || (strpos($source, 'pg_base_move_sale_refuse(') !== false),
				$file . ' calls ' . $function . '() without asking whether sales are held');
		}
	}
}

// Both checkouts stop in the call submit_order() makes before the payment.
function test_base_move_sale_submit_stops()
{
	pg_assert_same('express_order', pg_base_move_sale_checkout(array('/site/pinegrap/init.php', '/site/pinegrap/express_order.php', '/site/pinegrap/submit_order.php')));
	pg_assert_same('express_order', pg_base_move_sale_checkout(array('C:\\site\\pinegrap\\express_order.php')));
	pg_assert_same('order_preview', pg_base_move_sale_checkout(array('/site/pinegrap/order_preview.php', '/site/pinegrap/get_express_order.php')));

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/base_move_in_flight.php');
	$body = substr($source, (int) strpos($source, 'function pg_base_move_cart_confirm('), 700);
	pg_assert_contains('pg_base_move_sale_held()', $body);
	pg_assert_true(strpos($body, 'pg_base_move_sale_held()') < strpos($body, 'pg_market_cart_sync()'));

	$submit = pg_test_checkout_source('submit_order.php');
	pg_assert_contains('!$payment_returned && pg_base_move_cart_confirm(', $submit, 'a payment that has started goes on');
}

// The part a sale waits for has one name; a job without it goes by the catalogue.
function test_base_move_sale_part()
{
	pg_assert_same('settings', pg_base_move_sale_part_for('settings', array('balances', 'catalogue', 'settings', 'orders')));
	pg_assert_same('catalogue', pg_base_move_sale_part_for('settings', array('balances', 'catalogue', 'orders')));
	pg_assert_true(in_array(pg_base_move_sale_part(), pg_base_move_parts(), true));

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/base_move_sale.php');
	pg_assert_same(1, substr_count($source, "'catalogue'"), 'the fallback, nowhere else');
	pg_assert_same(1, substr_count($source, "'settings'"), 'the constant, nowhere else');
}

// Held for more than a quarter of an hour, until the catalogue part has ended.
function test_base_move_sale_stuck()
{
	pg_assert_false(pg_base_move_sale_stuck(null, 5000), 'no move');
	pg_assert_false(pg_base_move_sale_stuck(base_move_sale_test_move(), 1900));
	pg_assert_true(pg_base_move_sale_stuck(base_move_sale_test_move(), 1901));
	pg_assert_false(pg_base_move_sale_stuck(base_move_sale_test_priced(), 90000), 'the prices are converted');
	pg_assert_false(pg_base_move_sale_stuck(base_move_sale_test_move(array('finished' => 1100)), 90000));
}

// Told once a move, to whom the shop's alerts go, with its state on System Status.
function test_base_move_sale_stuck_is_told()
{
	$codes = pg_ops_alert_codes();
	pg_assert_true(isset($codes['base_move_stuck']));
	pg_assert_same('error', $codes['base_move_stuck']['type']);
	pg_assert_true(pg_ops_alert_window('base_move_stuck') > 31536000, 'one notification');
	pg_assert_true(pg_ops_alert_about_shop('base_move_stuck'));
	pg_assert_same('pg_base_move_sale_tell', pg_ops_alert_sources()['base_move']);
	pg_assert_true(pg_ops_alert_holds('base_move_stuck', array('base_move' => true)));
}

// The note is kept only while the prices are the base's own.
function test_base_move_sale_payment_note()
{
	pg_assert_same(array('order_id' => 7, 'base' => 'USD', 'move' => 0), pg_base_move_payment_note(7, null, 'usd'));
	pg_assert_same(null, pg_base_move_payment_note(7, base_move_sale_test_move(), 'EUR'));
	pg_assert_same(array('order_id' => 7, 'base' => 'EUR', 'move' => 1000), pg_base_move_payment_note(7, base_move_sale_test_priced(), 'EUR'));
}

// An open fee or deposit: held, worked out again once, shown before it is charged.
function test_base_move_sale_payment_step()
{
	$move = base_move_sale_test_priced();
	$old = array('order_id' => 7, 'priced' => pg_base_move_payment_note(7, null, 'USD'));
	$new = array('order_id' => 7, 'priced' => pg_base_move_payment_note(7, $move, 'EUR'));

	pg_assert_same('held', pg_base_move_payment_step($old, base_move_sale_test_move(), 'EUR', true, false, true));
	pg_assert_same('', pg_base_move_payment_step($old, base_move_sale_test_move(), 'EUR', true, false, false), 'shown as it is while held');
	pg_assert_same('again', pg_base_move_payment_step($old, $move, 'EUR', false, false, true));
	pg_assert_same('again', pg_base_move_payment_step($old, $move, 'EUR', false, false, false));
	pg_assert_same('', pg_base_move_payment_step($old, $move, 'EUR', false, true, false), 'a payment that has started is not touched by a look at the page');
	pg_assert_same('again', pg_base_move_payment_step($old, $move, 'EUR', false, true, true), 'a new payment asks the new amount');
	pg_assert_same('again', pg_base_move_payment_step(array('order_id' => 7), $move, 'EUR', false, false, true), 'unsure: again');
	pg_assert_same('', pg_base_move_payment_step($new, $move, 'EUR', false, false, true));

	$new['priced']['confirm'] = true;
	pg_assert_same('confirm', pg_base_move_payment_step($new, $move, 'EUR', false, false, true));
	pg_assert_same('', pg_base_move_payment_step($new, $move, 'EUR', false, false, false));
	pg_assert_same('', pg_base_move_payment_step($old, null, 'USD', false, false, true), 'a shop that never moved');
}

// The base went away and came back: the note's moment tells it.
function test_base_move_sale_payment_step_base_came_back()
{
	$first = array('order_id' => 7, 'priced' => array('order_id' => 7, 'base' => 'EUR', 'move' => 500));
	pg_assert_same('again', pg_base_move_payment_step($first, base_move_sale_test_priced(array('finished' => 1100)), 'EUR', false, false, true));
}

// A fee comes from the form as it is today; a typed figure stays the figure typed.
function test_base_move_sale_fee_today()
{
	$product = array('product_id' => 4, 'amount_source' => 'product', 'product_price' => 1920);
	pg_assert_same(array('amount' => 1920, 'product_id' => 4, 'error' => ''), pg_base_move_fee_today($product, 2400, 'EUR'));

	$typed = array('product_id' => 4, 'amount_source' => 'field', 'amount_field' => 'gift', 'amount_min' => 1000, 'amount_max' => 200000);
	pg_assert_same(array('amount' => 123456, 'product_id' => 4, 'error' => ''), pg_base_move_fee_today($typed, 123456, 'EUR'));
	pg_assert_true(pg_base_move_fee_today($typed, 900, 'EUR')['error'] !== '', 'under today\'s minimum');
	pg_assert_true(pg_base_move_fee_today(null, 2400, 'EUR')['error'] !== '', 'the form asks for no fee any more');
	pg_assert_true(pg_base_move_fee_today(array('product_price' => 0) + $product, 2400, 'EUR')['error'] !== '');
}

function test_base_move_sale_deposit_today()
{
	$service = array('price' => 8000, 'deposit' => 1600, 'deposit_product_id' => 9);
	pg_assert_same(array('amount' => 1600, 'product_id' => 9, 'error' => ''), pg_base_move_deposit_today($service));
	pg_assert_true(pg_base_move_deposit_today(array('deposit' => 0) + $service)['error'] !== '');
	pg_assert_true(pg_base_move_deposit_today(null)['error'] !== '', 'the service is gone');
}

// A form drawn before the prices were converted is shown again, once.
function test_base_move_sale_form_behind()
{
	$move = base_move_sale_test_priced();
	$done = base_move_sale_test_priced(array('finished' => 1100));
	$fresh = pg_base_move_payment_note(3, $move, 'EUR');

	pg_assert_true(pg_base_move_form_behind(null, 3, 990, $move, 'EUR', 1200), 'drawn before the move');
	pg_assert_true(pg_base_move_form_behind($fresh, 3, 990, $move, 'EUR', 1200), 'another window still shows the old one');
	pg_assert_true(pg_base_move_form_behind(null, 3, 1050, $move, 'EUR', 1200), 'drawn while the prices were converted');
	pg_assert_false(pg_base_move_form_behind($fresh, 3, 1150, $move, 'EUR', 1200));
	pg_assert_false(pg_base_move_form_behind(null, 3, 1150, $done, 'EUR', 1200), 'drawn after the whole move, from a kept page');
	pg_assert_false(pg_base_move_form_behind(null, 3, 0, $done, 'EUR', 200000), 'no drawn time: a form is good for a day');
	pg_assert_false(pg_base_move_form_behind(null, 3, 990, null, 'USD', 1200));
	pg_assert_false(pg_base_move_form_behind(null, 3, 990, $done, 'USD', 1200), 'the base was set back by hand');
}

// The fee and the deposit ask before anything is charged.
function test_base_move_sale_payments_are_wired()
{
	$form = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/form_payment_step.php');
	$charge = substr($form, (int) strpos($form, 'function pg_form_payment_charge('), 3000);
	pg_assert_true((strpos($charge, 'pg_form_payment_settle(') !== false) && (strpos($charge, 'pg_form_payment_settle(') < strpos($charge, "'authorize'")));
	pg_assert_contains('pg_base_move_form_refusal(', $form);
	pg_assert_contains("'priced' => pg_base_move_order_note(", $form);

	$booking = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/booking_deposit_pay.php');
	$charge = substr($booking, (int) strpos($booking, 'function pg_booking_pay_charge('), 3500);
	$start = substr($booking, (int) strpos($booking, 'function pg_booking_pay_start('), 1500);
	pg_assert_true((strpos($charge, 'pg_booking_pay_settle(') !== false) && (strpos($charge, 'pg_booking_pay_settle(') < strpos($charge, 'pg_booking_pay_keep_hold(')));
	pg_assert_true((strpos($start, 'pg_base_move_sale_held()') !== false) && (strpos($start, 'pg_base_move_sale_held()') < strpos($start, 'pg_booking_deposit_order_write(')));
	pg_assert_contains('pg_base_move_order_note(', $start);
}

// The counter and the API pass one check; the API says when to come back.
function test_base_move_sale_api_answer()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders_create.php');

	$error = api_local_sale_refusal(array('ok' => false, 'code' => 'prices_updating', 'message' => 'Wait.'), array(), 'later');
	pg_assert_same(array('status' => 503, 'code' => 'service_unavailable', 'field' => null, 'message' => 'Wait.'), $error);

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/local_order.php');
	$check = substr($source, (int) strpos($source, 'function pg_local_order_check('), 500);
	pg_assert_contains('pg_base_move_sale_held()', $check);
	pg_assert_contains("api_extra_headers('Retry-After'", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/orders_create.php'));
}

// The button of Edit Currency: a POST behind the screen's own checks.
function test_base_move_sale_button()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_currency.php');
	$turn = strpos($source, 'pg_base_move_sale_turn(');
	pg_assert_true($turn !== false);
	pg_assert_true(strpos($source, 'validate_ecommerce_access(') < $turn);
	pg_assert_true(strpos($source, 'validate_token_field()') < $turn);
	pg_assert_contains('pg_base_move_sale_card($id)', $source);
}
