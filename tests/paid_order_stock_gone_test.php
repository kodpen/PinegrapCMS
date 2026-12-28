<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an order whose stock or event places went while its shopper was
 * paying (#18222): the payment's return takes no line off and lowers no
 * quantity, the order is placed as it was submitted, and the team is told.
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
require_once(__DIR__ . '/helpers/checkout_source.php');

function test_paid_order_return_checks_neither_stock_nor_places()
{
	$source = pg_test_checkout_source('submit_order.php');

	pg_assert_same(1, preg_match('/if \(!\$payment_returned\) \{\s*check_inventory\(\$liveform\);[^{}]*check_reservations\(\$liveform\);\s*\}/', $source),
		'both checks run on a submit and neither on a payment\'s return');
	pg_assert_same(1, substr_count($source, 'check_reservations('), 'nowhere else');
}

function test_paid_order_short_places_are_summed_per_date()
{
	pg_assert_same(array('asked' => 0, 'had' => 0), pg_reservation_spots_short(array()), 'no reservation');
	pg_assert_same(array('asked' => 0, 'had' => 0), pg_reservation_spots_short(array(array(5, 0, 2, 2))), 'the last places are not short');
	pg_assert_same(array('asked' => 2, 'had' => 0), pg_reservation_spots_short(array(array(5, 0, 2, 0))), 'none was left');
	pg_assert_same(array('asked' => 4, 'had' => 3), pg_reservation_spots_short(array(array(5, 0, 2, 3), array(5, 0, 2, 1))), 'two lines of one date: what it had before the first');
	pg_assert_same(array('asked' => 5, 'had' => 1), pg_reservation_spots_short(array(array(5, 1, 2, 1), array(5, 2, 4, 9), array(6, 1, 3, 0))), 'only the short dates count');
}

function test_paid_order_places_a_date_had()
{
	pg_assert_same(10, pg_reservation_spots_had(array(), 10, null), 'nobody reserved yet');
	pg_assert_same(3, pg_reservation_spots_had(array(3), 10, null), 'its row');
	pg_assert_same(4, pg_reservation_spots_had(array(6, 4), 10, 5), 'several rows: the merge');
}

function test_paid_order_bell_line_says_asked_and_had()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

	pg_assert_same('2', pg_stock_oversold_counts(2, array('asked' => 0, 'had' => 0)), 'stock only, as before');
	pg_assert_same('0/4/3', pg_stock_oversold_counts(0, array('asked' => 4, 'had' => 3)));
	pg_assert_same(array('products' => 1, 'asked' => 0, 'had' => 0), pg_stock_oversold_counts_read('1'), 'a line written before the places');

	$line = array('action' => 'oversold', 'title' => '1001', 'order_id' => '7');

	$places = pg_notification_display(array('order_total' => '0/4/3') + $line);
	pg_assert_same('Sold beyond places #1001', $places['short']);
	pg_assert_same('Event places: 4 asked, there were 3', $places['brief']);
	pg_assert_same('view_order.php?id=7', $places['url']);

	$both = pg_notification_display(array('order_total' => '1/2/0') + $line);
	pg_assert_same('Sold beyond stock #1001', $both['short']);
	pg_assert_same('Products short of stock: 1 · Event places: 2 asked, there were 0', $both['brief'], 'one line for a line that is both');

	pg_assert_same('Products short of stock: 1', pg_notification_display(array('order_total' => '1') + $line)['brief'], 'an earlier line reads as it did');
}

function test_paid_order_completion_hands_the_places_to_the_bell()
{
	$lines = pg_test_function_source('pg_order_complete_lines');
	pg_assert_contains('pg_order_complete_places_short($order_id, $lines, $place_takes)', $lines, 'one bell line for the order');
	pg_assert_contains('pg_reservation_spots_short($place_takes)', pg_test_function_source('pg_order_complete_places_short'));
	pg_assert_contains("(int) \$line['number_of_initial_spots'], \$had, ", pg_test_function_source('pg_order_complete_line_reservation'), 'read under the date\'s lock');
}

function test_paid_order_cart_page_opened_meanwhile_cuts_nothing()
{
	foreach (array('check_inventory', 'check_reservations') as $check) {
		$source = pg_test_function_source($check);
		pg_assert_same(1, preg_match('/\\{\\s*if \\(pg_cart_checks_wait\\(\\)\\) \\{\\s*return;/', $source), $check . '() starts with the wait');
	}

	$session = $_SESSION['ecommerce'] ?? null;
	$method = $_SERVER['REQUEST_METHOD'] ?? null;
	$_SESSION['ecommerce'] = array('payment_state' => array('stripe' => array('order_id' => 7)));

	$_SERVER['REQUEST_METHOD'] = 'GET';
	pg_assert_true(pg_cart_checks_wait(), 'a cart page looked at while the payment is open');
	$_SERVER['REQUEST_METHOD'] = 'POST';
	pg_assert_false(pg_cart_checks_wait(), 'a submit is checked');
	$_SESSION['ecommerce'] = array();
	$_SERVER['REQUEST_METHOD'] = 'GET';
	pg_assert_false(pg_cart_checks_wait(), 'no payment: the cart is checked as ever');

	$_SESSION['ecommerce'] = $session;
	$_SERVER['REQUEST_METHOD'] = $method;
}
