<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The call that places an order over the storefront API when no payment
 * service is asked (includes/api/resources/storefront_confirm.php): what it
 * asks and in which order, what refuses it, two calls at once and a retry,
 * and what the order is written with (includes/fn/order_placing.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/vat_check.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/storefront.php');

function _storefront_confirm_run()
{
	static $run = null;

	if ($run === null) {
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/storefront_confirm_run.php') . ' 2>&1', $lines);
		$run = json_decode(implode("\n", $lines), true);
		pg_assert_true(is_array($run), implode("\n", $lines));
	}

	return (array) $run;
}

function test_storefront_confirm_asks_the_website_checks_and_places_once()
{
	$run = _storefront_confirm_run();
	$checks = array('shipping', 'cards', 'state', 'base', 'tax rule', 'lines', 'uses', 'hold');

	pg_assert_same(array('201 1001 awaiting_payment Offline Payment', array_merge($checks, array('contact, null', 'sealed', 'placed 100 Offline Payment preinfo,contract '))), $run['placed'], 'nobody was asked about marketing');
	pg_assert_same(array('state without credit', 'contact, true', 'placed 100 Offline Payment preinfo,contract,kvkk '), array($run['answered'][1][2], $run['answered'][1][8], $run['answered'][1][10]), 'what was answered, and only the shop\'s documents');
	pg_assert_same('201 1001 nothing_due -', $run['nothing due'][0], 'no method is kept');
	pg_assert_same('201 1001 awaiting_payment -', $run['card fell short'][0], 'a gift card that no longer covers it');
	pg_assert_same('placed 100 Offline Payment  ', $run['no documents'][1][10], 'a shop without documents');
	pg_assert_same(array('address of the recipient', 'contact, null'), array_slice($run['address not asked'][1], 8, 2), 'a site that asks no billing address');
	pg_assert_same($run['placed'], $run['address asked']);
	pg_assert_same(array('rehearsed placed', array_slice($checks, 0, 7)), $run['rehearsed'], 'a rehearsal holds no stock and writes no contact');
}

function test_storefront_confirm_refuses_and_leaves_the_order_open()
{
	$run = _storefront_confirm_run();
	$expected = array(
		'moving'         => '409 prices_updating',
		'missing'        => '409 checkout_incomplete city total 100',
		'unpriced'       => '409 checkout_incomplete arrival_date',
		'error'          => '409 order_refused total 100',
		'warning'        => '409 order_refused total 100',
		'higher'         => '409 total_changed total total 101',
		'lower'          => '409 total_changed total total 99',
		'past the top'   => '409 order_refused total 2147483648',
		'shipping'       => '409 checkout_incomplete shipping_method_id total 100',
		'card in use'    => '409 order_refused total 100',
		'no method'      => '422 method',
		'other method'   => '409 payment_method_unavailable method',
		'service method' => '409 payment_method_unavailable method',
		'code by SMS'    => '409 payment_method_unavailable method',
		'not accepted'   => '422 accepted_documents',
		'lines'          => '409 order_refused total 100',
		'uses'           => '409 order_refused total 100',
		'hold'           => '409 order_refused total 100',
	);

	pg_assert_same(array_keys($expected), array_keys($run['refused']));

	foreach ($expected as $case => $answer) {
		list($said, $steps, $status) = $run['refused'][$case];
		pg_assert_same(array($answer, 'incomplete'), array($said, $status), $case);
		pg_assert_same(array(), array_values(preg_grep('/^(contact|placed|sealed)/', $steps)), $case . ': nothing is written');
	}

	// What a check changed is priced again before the caller is told.
	foreach (array('lines', 'uses', 'hold') as $case) {
		pg_assert_same(array('priced', 'state'), array_slice($run['refused'][$case][1], -2), $case);
	}

	pg_assert_same(array('cards', 'state'), array_slice($run['placed'][1], 1, 2), 'the cards are held before their balance is read');
	pg_assert_same('409 order_refused', $run['blocked'], 'an address the shop has blocked');
}

// The second call comes while the first still works, waits at the cart's lock
// and finds it ordered.
function test_storefront_confirm_two_calls_at_once_make_one_order()
{
	$run = _storefront_confirm_run();
	$answers = array('201 1001 awaiting_payment Offline Payment', '410 cart_closed number 1001', 1);

	pg_assert_same($answers, $run['two at once']);
	pg_assert_same($answers, $run['one after the other']);
	pg_assert_same('410 cart_closed number 1001', $run['taken at the write'][0], 'the write finds the order taken');
}

// The first confirm was told to wait for the store: asked again, the payment
// turns out to be taken and the order is placed, as a second press does on the
// website.
function test_storefront_confirm_after_a_lost_answer_places_the_paid_order()
{
	$run = _storefront_confirm_run();

	pg_assert_same(array('410 cart_closed number 1001', array('service asked')), $run['paid before'], 'nothing is charged again');
	pg_assert_same(array('409 cart_being_paid', 'incomplete'), $run['paid before, rehearsed'], 'a rehearsal places nothing');
	pg_assert_same('409 cart_being_paid', $run['paid before, a gift card line'][0], 'no call of an application makes a gift card');
}

function test_storefront_confirm_a_retry_is_told_by_the_token_of_the_ordered_cart()
{
	pg_assert_same(array(1, '410 cart_closed number 1001', '401 cart_token_invalid', '401 cart_token_expired'), _storefront_confirm_run()['token']);

	$session = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/storefront_session.php');
	pg_assert_contains("api_storefront_cart_of_token(!empty(\$route['orders_cart']))", $session);
	$marked = array();

	foreach (api_storefront_routes() as $route) {
		if (!empty($route['orders_cart'])) {
			$marked[] = $route['id'];
		}
	}

	pg_assert_same(array('storefront.checkout.confirm'), $marked, 'no other call opens a closed cart');
}

function test_storefront_confirm_on_a_services_own_page()
{
	$page = _storefront_confirm_run()['page'];
	$away = '202 {"id":1,"payment_status":"shopper_needed","next_action":{"type":"redirect","url":"https:\/\/service.example\/pay"}}';

	foreach (array(
		'started'       => $away,
		'no address'    => $away,
		'no key'        => $away,
		'other host'    => '422 return_url',
		'paid before'   => '201 1001 paid PayPal Checkout',
		'not started'   => '402 payment_declined total 100',
		'unclear'       => '409 payment_unclear total 100',
		'other total'   => '409 total_changed total total 100',
		'nothing due'   => '201 1001 nothing_due -',
		'other service' => '409 payment_method_unavailable method',
		'none named'    => '409 payment_method_unavailable method',
		'rehearsed'     => 'rehearsed placed',
	) as $case => $answer) {
		pg_assert_same($answer, $page[$case][0], $case);
		pg_assert_same(in_array($case, array('started', 'no address', 'no key', 'paid before', 'not started', 'unclear'), true) ? 1 : 0, count(preg_grep('/^started/', $page[$case][1])), $case . ': started');
	}

	pg_assert_same(array('sealed', 'started 100 paypal PayPal Checkout 5.6.7.8 to https://shop.example/done?x=1'), array_slice($page['started'][1], -2));
	pg_assert_same(array(), preg_grep('/^placed/', $page['started'][1]), 'nothing is placed yet');
}

function test_storefront_confirm_what_the_order_is_written_with()
{
	$settled = array('payment_method' => '', 'payment_driver' => '', 'subtotal' => 100, 'discount' => 10, 'tax' => 5, 'shipping' => 5, 'gift_card_discount' => 100, 'surcharge' => 0, 'checkout_page_id' => 0, 'legal_acceptance' => '{}');
	$query = pg_order_payment_started_query(5, array('unpaid' => true, 'total' => 0), $settled, array('checkout_page_id', 'legal_acceptance', 'payment_driver'));
	pg_assert_contains("WHERE id = ? AND status = 'incomplete'", $query['sql'], 'an order placed meanwhile is left alone');
	pg_assert_same(array('', '0', '', '100', '10', '5', '5', '100', '0', '0', '', '{}', '5'), $query['params'], 'no payment, no page, no service');
	pg_assert_same(null, pg_order_payment_started_query(5, array('total' => 0), $settled, array()), 'a payment without an id is still no payment');

	// Only an order nothing is due for is completed without a method.
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');
	pg_assert_contains("if (((string) \$order['payment_method'] === '') && !((\$driver === '') && ((int) \$order['total'] === 0))) {", $source);

	// The confirm asks the same functions as submit_order(), and has no arithmetic of its own.
	$confirm = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_confirm.php');

	foreach (array('pg_order_lines_check(', 'pg_order_uses_check(', 'pg_order_stock_hold_check(', 'pg_market_cart_seal(') as $step) {
		pg_assert_same(1, substr_count($confirm, $step), $step);
		pg_assert_contains($step, (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php'));
	}
}

// Two answers of one request ask an unreachable VAT service once.
function test_storefront_confirm_vat_service_is_waited_for_once()
{
	pg_assert_same(null, pg_vat_check_unanswered('XX000000001'));
	$answer = array('status' => 'unavailable', 'id' => 'XX000000001');
	pg_assert_same($answer, pg_vat_check_unanswered('XX000000001', $answer));
	pg_assert_same($answer, pg_vat_check_unanswered('XX000000001'));
	pg_assert_same(null, pg_vat_check_unanswered('XX000000002'));
}
