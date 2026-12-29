<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the API's writes on an order's event reservation (includes/api/
 * resources/order_reservations.php): the routes and what they ask, the
 * refusals' codes, a call sent twice, and the events about a changed
 * reservation and a closed day.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/order_reservations.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_day_close.php');

function api_order_reservations_test_route($id)
{
	foreach (api_schema() as $route) {
		if ($route['id'] === $id) {
			return $route;
		}
	}

	return null;
}

function test_api_order_reservations_routes()
{
	foreach (array('move' => array('event_id', 'recurrence_number', 'notify'), 'reduce' => array('quantity', 'total', 'notify')) as $name => $fields) {
		$route = api_order_reservations_test_route('orders.reservations.' . $name);
		pg_assert_same(array('POST', '/orders/{id}/reservations/{line_id}/' . $name, 'orders:write', true), array($route['method'], $route['path'], $route['scope'], $route['dry_run']));

		foreach ($route['params'] as $param) {
			pg_assert_true(!empty($param['required']) && !array_key_exists('default', $param), $name . ' ' . $param['name'] . ' is asked, never guessed');
		}

		pg_assert_same(array_merge(array('id', 'line_id'), $fields), array_column($route['params'], 'name'));
	}
}

function test_api_order_reservations_every_refusal_is_told()
{
	foreach (array('order', 'returned', 'used', 'moved', 'full', 'date') as $refusal) {
		list($status, $code, $text) = api_order_reservation_refusal($refusal, pg_event_ticket_move_refusal_text($refusal));
		pg_assert_same(array(409, 'reservation_' . $refusal), array($status, $code));
		pg_assert_true($text !== '');
		pg_assert_contains($code, api_order_reservations_test_route('orders.reservations.move')['details']);
	}

	foreach (array('order', 'marketplace', 'document', 'returned', 'pending', 'paid', 'reduced', 'charge', 'one', 'used', 'commission', 'product', 'delivery', 'amounts', 'count', 'changed') as $refusal) {
		pg_assert_contains('reservation_' . $refusal, api_order_reservations_test_route('orders.reservations.reduce')['details']);
	}

	pg_assert_same(404, api_order_reservation_refusal('missing', '')[0]);
	pg_assert_same(403, api_order_reservation_refusal('denied', '')[0]);
	pg_assert_same(array(409, 'order_busy'), array_slice(api_order_reservation_refusal('busy', ''), 0, 2));
	pg_assert_same(array(409, 'order_busy'), array_slice(api_order_reservation_refusal('failed', ''), 0, 2));
}

// The right is asked before the line is read, a repeat is answered before
// anything is written, and the total is compared before the change.
function test_api_order_reservations_ask_in_this_order()
{
	foreach (array(
		'api_orders_reservation_move'   => array("'calendars:write'", 'api_order_reservation_line(', 'pg_check_in_day_allowed(', '$from === $to', 'api_dry_run_requested()', 'pg_event_ticket_move('),
		'api_orders_reservation_reduce' => array('api_order_reservation_line(', '$keep === $was', "'total_changed'", 'api_dry_run_requested()', 'pg_event_ticket_fewer('),
	) as $function => $steps) {
		$source = pg_test_function_source($function);
		$at = -1;

		foreach ($steps as $step) {
			$next = strpos($source, $step);
			pg_assert_true(($next !== false) && ($next > $at), $function . ': ' . $step);
			$at = $next;
		}
	}
}

function test_api_order_reservations_events()
{
	$line = array('order_item_id' => 9, 'order_id' => 1, 'order_number' => 1001, 'contact_id' => 0, 'pieces' => 2);
	$event = pg_event_ticket_line_event($line, 3, 4, array('shared' => false, 'windows' => array(4 => array(86400, 90000))));

	pg_assert_same(array(3, 4, 2, null, '1970-01-02T00:00:00Z', '1970-01-02T01:00:00Z'), array($event['id'], $event['recurrence_number'], $event['quantity'], $event['contact_id'], $event['start_at'], $event['end_at']));
	pg_assert_same(2, $event['places']);
	pg_assert_same(20, pg_event_ticket_line_event(array('piece_places' => 10) + $line, 3, 4, array('shared' => false, 'windows' => array()))['places'], 'two groups of ten');
	pg_assert_same(0, pg_event_ticket_line_event(array('piece_places' => 0) + $line, 3, 4, array('shared' => false, 'windows' => array()))['places'], 'a kind that takes no place');
	pg_assert_same(null, pg_event_ticket_line_event($line, 3, 4, array('shared' => false, 'windows' => array()))['start_at'], 'a date that is gone');
	pg_assert_same(array('day' => '2026-11-22', 'dates' => array(array('event_id' => 3, 'recurrence_number' => 1), array('event_id' => 4, 'recurrence_number' => 0))),
		pg_calendar_day_close_event('2026-11-22', array('off' => array('3:1', '4:0'))));
}
