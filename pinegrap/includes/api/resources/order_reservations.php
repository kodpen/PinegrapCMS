<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// What View Order does with an order line that reserves an event's date: "Move
// to another date" (POST /orders/{id}/reservations/{line_id}/move) and "Fewer
// pieces" (POST /orders/{id}/reservations/{line_id}/reduce). Both are the
// screens' own functions (includes/fn/event_ticket_move.php and
// event_ticket_fewer.php), with the same refusals. A repeat answers changed
// false: nothing is written and nobody is mailed.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_fewer.php');
require_once(dirname(__FILE__) . '/calendars.php');

// The line, or 404: it must be a reservation of the order in the address.
function api_order_reservation_line($params) {

	api_calendars_require();

	$line = pg_event_ticket_move_line((int)$params['line_id']);

	if (($line === null) || ((int)$line['order_id'] !== (int)$params['id'])) {

		api_fail_not_found(lang('Reservation'));

	}

	return $line;

}

// The owner of the application as the screens' functions ask a person: whose
// calendars count is read from the owner's own (pg_check_in_day_allowed()).
function api_order_reservation_user() {

	$owner = api_current_app()['owner'];

	return array('id' => (int)$owner['id'], 'role' => (int)$owner['role'], 'manage_calendars' => !empty($owner['manage_calendars']) && ($owner['manage_calendars'] !== 'no'));

}

// A refusal of the screens as this API says it. Pure but for lang().
function api_order_reservation_refusal($refusal, $text) {

	if ($refusal === 'missing') {

		return array(404, 'not_found', $text);

	}

	if ($refusal === 'denied') {

		return array(403, 'forbidden', $text);

	}

	if (in_array($refusal, array('busy', 'failed'), true)) {

		return array(409, 'order_busy', $text);

	}

	return array(409, 'reservation_' . $refusal, $text);

}

function api_order_reservation_refuse($refusal, $text) {

	list($status, $code, $message) = api_order_reservation_refusal($refusal, $text);

	api_fail($status, $code, $message);

}

function api_order_reservation_move_schema() {

	return array(
		'order_id'          => 'integer',
		'order_number'      => 'string?',
		'line_id'           => 'integer',
		'changed'           => 'boolean',
		'event_id'          => 'integer',
		'recurrence_number' => 'integer',
		'quantity'          => 'integer',
		'customer_notice'   => 'string'
	);

}

// POST /orders/{id}/reservations/{line_id}/move
function api_orders_reservation_move($params) {

	// The screen asks the event's right, so the key holds the scope that
	// changes events beside the one that changes orders.
	if (!api_has_scope(api_current_scopes(), 'calendars:write')) {

		api_fail_scope('calendars:write');

	}

	$line = api_order_reservation_line($params);

	$user = api_order_reservation_user();

	// An order's line on an event the owner may not open reads as none.
	if (!pg_check_in_day_allowed($user, array((int)$line['calendar_event_id']))) {

		api_fail_not_found(lang('Reservation'));

	}

	$from = array((int)$line['calendar_event_id'], (int)$line['recurrence_number']);

	$to = array((int)$params['event_id'], (int)$params['recurrence_number']);

	$answer = array('order_id' => (int)$line['order_id'], 'order_number' => pg_event_number($line['order_number']), 'line_id' => (int)$line['order_item_id'], 'changed' => false,
		'event_id' => $to[0], 'recurrence_number' => $to[1], 'quantity' => (int)$line['pieces'], 'customer_notice' => 'nothing_new');

	if ($from === $to) {

		api_ok($answer);

	}

	$refusal = pg_event_ticket_move_refusal($line);

	if ($refusal === '') {

		if (api_dry_run_requested()) {

			$refusal = pg_event_ticket_move_write((int)$line['order_item_id'], $from, $to, $user, time(), true)['refusal'];

			if ($refusal === '') {

				api_dry_run_stop('updated', 'order_reservation', array('changed' => true, 'customer_notice' => $params['notify'] ? 'email' : 'not_requested') + $answer);

			}

		} else {

			$moved = pg_event_ticket_move((int)$line['order_item_id'], $from, $to, (bool)$params['notify'], $user, api_current_app()['owner']['username'], time());

			$refusal = $moved['refusal'];

			$told = array('' => 'not_requested', 'told' => 'email', 'texted' => 'text', 'failed' => 'failed');

		}

	}

	if ($refusal !== '') {

		api_order_reservation_refuse($refusal, pg_event_ticket_move_refusal_text($refusal));

	}

	api_ok(array('changed' => true, 'customer_notice' => $told[$moved['told']] ?? 'failed') + $answer);

}

function api_order_reservation_reduce_schema() {

	return array(
		'order_id'        => 'integer',
		'order_number'    => 'string?',
		'line_id'         => 'integer',
		'changed'         => 'boolean',
		'quantity'        => 'integer',
		'quantity_was'    => 'integer',
		'total'           => 'integer',
		'total_was'       => 'integer',
		'currency'        => 'string',
		'customer_notice' => 'string'
	);

}

// POST /orders/{id}/reservations/{line_id}/reduce
function api_orders_reservation_reduce($params) {

	$line = api_order_reservation_line($params);

	$order = api_row("SELECT * FROM orders WHERE id = '" . (int)$line['order_id'] . "' LIMIT 1");

	$item = (int)$line['order_item_id'];

	$was = (int)$line['quantity'];

	$keep = (int)$params['quantity'];

	$total = (int)$order['total'];

	$answer = array('order_id' => (int)$order['id'], 'order_number' => pg_event_number($order['order_number']), 'line_id' => $item, 'changed' => false, 'quantity' => $keep, 'quantity_was' => $was, 'total' => $total, 'total_was' => $total,
		'currency' => pg_order_amount_currency($order, defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : ''), 'customer_notice' => 'nothing_new');

	// The call sent again: the line has that many pieces already, and the
	// total the caller read is the one from before.
	if ($keep === $was) {

		api_ok($answer);

	}

	if ((int)$params['total'] !== $total) {

		api_fail(409, 'total_changed', lang(array('string' => 'The total sent is {var:1}, but this order comes to {var:2} (in hundredths). Nothing was changed: read the order again.', 'vars' => array((int)$params['total'], $total))), 'total');

	}

	$try = api_dry_run_requested();

	$done = $try ? pg_event_ticket_fewer_write($item, $was, $total, $keep, true)
		: pg_event_ticket_fewer($item, $was, $total, $keep, (bool)$params['notify'], api_current_app()['owner']['username']);

	if ($done['refusal'] !== '') {

		api_order_reservation_refuse($done['refusal'], pg_event_ticket_fewer_refusal_text($done['refusal']));

	}

	$answer = array('changed' => true, 'total' => $done['amounts']['total']) + $answer;

	if ($try) {

		$mails = $params['notify'] ? ((pg_order_paid_mail_to($order) !== '') ? 'email' : 'failed') : 'not_requested';

		api_dry_run_stop('updated', 'order_reservation', array('customer_notice' => $mails) + $answer);

	}

	api_ok(array('customer_notice' => array('' => 'not_requested', 'told' => 'email', 'failed' => 'failed')[$done['told']]) + $answer);

}
