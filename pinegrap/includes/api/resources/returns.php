<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Customer returns across every order (view_returns.php, view_return.php):
// the list a helpdesk or fulfilment tool works through, one return, and the
// moves staff make on its screen. The writes are the screen's own
// (pg_return_staff_move(), pg_return_refund() in includes/fn/returns.php), so
// the screen's rules, mails, audit lines and order.return.* events hold. A
// return is shaped by api_order_return_present() (resources/orders.php), the
// object GET /orders/{id}/returns answers too.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(__FILE__) . '/orders.php');

// The actions POST /returns/{id} takes, each with the status it moves the
// return to: the buttons of view_return.php but the return label, which may
// cost money at the carrier and stays on the screen. stock moves no status: it
// says where the goods of a received return went, or puts that right. Nor does
// not_sent: a closed return stays closed and gives its goods free. without_goods
// approves a request, or leaves an approved return approved, and says that its
// goods are not wanted back.
function api_return_actions() {

	return array(
		'approve' => 'approved',
		'without_goods' => 'without_goods',
		'reject'  => 'rejected',
		'ship'    => 'shipped',
		'receive' => 'received',
		'stock'   => 'stock',
		'close'   => 'closed',
		'not_sent' => 'not_sent',
		'give_back' => 'given_back',
		'refund'  => 'refunded'
	);

}

// Which body fields each action reads; a field sent with another action is
// refused rather than dropped in silence.
function api_return_action_fields() {

	return array(
		'approve' => array('note', 'carrier', 'carrier_code', 'notify'),
		'reject'  => array('note', 'notify'),
		'ship'    => array('tracking_number', 'carrier'),
		'receive' => array('items'),
		'stock'   => array('items'),
		'close'   => array(),
		'not_sent' => array(),
		'without_goods' => array('note', 'notify'),
		'give_back' => array(),
		'refund'  => array('amount', 'method', 'reference', 'confirm_money_elsewhere', 'notify', 'money_to_buyer', 'put_stock_back')
	);

}

// Whether a fit_quantity is a whole number that needs no guess: a JSON number
// without a fraction, or text of digits alone, as the quantity of a new
// return (pg_return_check_lines()). "1.000" is a thousand to one caller and
// one to another. Pure.
function api_return_fit_quantity_ok($value) {

	if (is_string($value) && (preg_match('/^\s*\d{1,9}\s*$/D', $value) !== 1)) {

		return false;

	}

	return pg_stock_clean_quantity($value) !== null;

}

// The items of receive and stock as pg_return_stock_check() takes them: ok,
// message and said (order line id => what is said of it). Pure.
function api_return_goods_read($items) {

	$said = array();

	$numbers = array('fit_quantity', 'fit_location_id', 'unfit_location_id');

	foreach ((array)$items as $item) {

		$id = (is_array($item) && isset($item['order_item_id'])) ? (int)pg_stock_clean_quantity($item['order_item_id']) : 0;

		if (($id <= 0) || isset($said[$id])) {

			return array('ok' => false, 'message' => lang('Each entry of items names an order_item_id of the return, each once.'), 'said' => array());

		}

		foreach ($numbers as $name) {

			if (isset($item[$name]) && !(($name === 'fit_quantity') ? api_return_fit_quantity_ok($item[$name]) : (pg_stock_clean_quantity($item[$name]) !== null))) {

				return array('ok' => false, 'message' => lang(array('string' => '{var:1} has to be a whole number.', 'vars' => array($name))), 'said' => array());

			}

		}

		$parts = array();

		$kept = array();

		foreach ((isset($item['parts']) && is_array($item['parts'])) ? $item['parts'] : array() as $part) {

			$product_id = (is_array($part) && isset($part['product_id'])) ? (int)pg_stock_clean_quantity($part['product_id']) : 0;

			if (($product_id <= 0) || isset($parts[$product_id]) || isset($kept[$product_id])
				|| (!isset($part['fit_quantity']) && !isset($part['kept_quantity']))
				|| (isset($part['fit_quantity']) && !api_return_fit_quantity_ok($part['fit_quantity']))
				|| (isset($part['kept_quantity']) && !api_return_fit_quantity_ok($part['kept_quantity']))) {

				return array('ok' => false, 'message' => lang('Each entry of parts names a product_id of the set, each once, with its fit_quantity, its kept_quantity or both.'), 'said' => array());

			}

			if (isset($part['fit_quantity'])) {

				$parts[$product_id] = (int)$part['fit_quantity'];

			}

			if (isset($part['kept_quantity'])) {

				$kept[$product_id] = (int)$part['kept_quantity'];

			}

		}

		$said[$id] = array(
			'fit_quantity'   => isset($item['fit_quantity']) ? (int)$item['fit_quantity'] : null,
			'parts'          => $parts,
			'location'       => isset($item['fit_location_id']) ? (int)$item['fit_location_id'] : 0,
			'unfit_location' => isset($item['unfit_location_id']) ? (int)$item['unfit_location_id'] : 0,
			'reason'         => (isset($item['unfit_reason']) && is_scalar($item['unfit_reason'])) ? (string)$item['unfit_reason'] : ''
		) + ($kept ? array('kept' => $kept) : array());

	}

	return array('ok' => true, 'message' => '', 'said' => $said);

}

// The WHERE parts of GET /returns. status is one stored status or open (the
// panel's default: requested, approved, shipped, received); modified_since
// keeps the returns changed at or after it (order_returns.updated_at).
function api_returns_where($params) {

	$where = array();

	if (isset($params['modified_since'])) {

		$where[] = "updated_at >= '" . (int)$params['modified_since'] . "'";

	}

	if (isset($params['status']) && ($params['status'] !== '')) {

		$statuses = ($params['status'] === 'open') ? pg_return_open_statuses() : array($params['status']);

		$where[] = "status IN ('" . implode("', '", array_map('e', $statuses)) . "')";

	}

	if (isset($params['order_id']) && ((int)$params['order_id'] > 0)) {

		$where[] = "order_id = '" . (int)$params['order_id'] . "'";

	}

	return $where;

}

// Which listing a call asks for: 'newest' (newest id first, as the panel
// lists them, the default) or 'modified' (oldest change first, under
// modified_since, so a client walks forward from its last read).
function api_returns_list_order($params) {

	return isset($params['modified_since']) ? 'modified' : 'newest';

}

// The cursor without its mark, or null when it was made for the other
// listing. The newest-first cursor has no mark (it was handed out before
// modified_since existed); the modified one starts with 'm.', and '.' is not
// in the cursor's alphabet, so neither is read as the other.
function api_returns_cursor_parts($cursor, $order) {

	$cursor = (string)$cursor;

	if ($order === 'modified') {

		return (strpos($cursor, 'm.') === 0) ? (string)substr($cursor, 2) : null;

	}

	return (strpos($cursor, '.') === false) ? $cursor : null;

}

// The cursor of the page after the one ending with $last.
function api_returns_cursor_after($last, $order) {

	if ($order === 'modified') {

		return 'm.' . api_cursor_encode((int)$last['updated_at'], (int)$last['id']);

	}

	return api_cursor_encode(0, (int)$last['id']);

}

// One page of a listing: newest id first (id < the cursor's), or keyset paged
// on (updated_at, id) oldest first under 'modified'. $cursor is
// array('v' => int, 'i' => int) or null.
function api_returns_list_sql($where, $order, $cursor, $limit) {

	if ($order === 'modified') {

		if ($cursor !== null) {

			$value = "'" . (int)$cursor['v'] . "'";

			$where[] = "(updated_at > " . $value . " OR (updated_at = " . $value . " AND id > '" . (int)$cursor['i'] . "'))";

		}

		$sort = "updated_at ASC, id ASC";

	} else {

		if ($cursor !== null) {

			$where[] = "id < '" . (int)$cursor['i'] . "'";

		}

		$sort = "id DESC";

	}

	return "SELECT * FROM order_returns"
		. (empty($where) ? '' : ' WHERE ' . implode(' AND ', $where)) . "
		ORDER BY " . $sort . "
		LIMIT " . ((int)$limit + 1);

}

// GET /returns
function api_returns_list($params) {

	$order = api_returns_list_order($params);

	// The stamp comes with 11.0.168; until the update runs no return can be
	// found by its last change, and an empty list would read as "none".
	if (($order === 'modified') && !pg_schema_has('order_returns', 'updated_at')) {

		api_fail(503, 'service_unavailable', lang('The database has not been upgraded yet. Run the software update first.'));

	}

	$where = api_returns_where($params);

	$cursor = null;

	if (isset($params['cursor']) && ($params['cursor'] !== '')) {

		$parts = api_returns_cursor_parts($params['cursor'], $order);

		$cursor = ($parts === null) ? null : api_cursor_decode($parts);

		if ($cursor === null) {

			api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');

		}

	}

	$limit = (int)$params['limit'];

	$rows = pg_returns_ready()
		? pg_return_rows_stated(pg_return_rows_waived(api_rows(api_returns_list_sql($where, $order, $cursor, $limit))))
		: array();

	$next = null;

	if (count($rows) > $limit) {

		array_pop($rows);

		$next = api_returns_cursor_after(end($rows), $order);

	}

	// The lines of the page in one query, the deliveries once each.
	$items = pg_return_items_of(array_map(function ($row) { return (int)$row['id']; }, $rows));

	foreach ($rows as $index => $row) {

		$rows[$index]['items'] = isset($items[(int)$row['id']]) ? $items[(int)$row['id']] : array();

	}

	// Before the payments, which ask each row whether its refund still falls due.
	$rows = pg_return_rows_exchanged($rows);

	$reasons = pg_return_reasons();

	$windows = api_return_windows_of_orders($rows);

	$payments = api_order_return_payments($rows);

	$rows = api_rows_numbered(api_order_returns_with_parts($rows));

	$out = array();

	foreach ($rows as $row) {

		$out[] = api_order_return_present($row, $reasons, isset($windows[(int)$row['order_id']]) ? $windows[(int)$row['order_id']] : array(), $payments);

	}

	api_ok_list($out, $limit, $next);

}

// The return windows of returns of several orders: order id => the map
// api_order_return_windows() makes for that order's returns. A delivery id is
// an id of the order's own ship_tos, so the maps are kept per order.
function api_return_windows_of_orders($rows) {

	$by_order = array();

	foreach ((array)$rows as $row) {

		$by_order[(int)$row['order_id']][] = $row;

	}

	$out = array();

	foreach ($by_order as $order_id => $order_rows) {

		$out[$order_id] = api_order_return_windows($order_rows);

	}

	return $out;

}

// The return of an id, with its lines, or 404.
function api_return_load_or_fail($id) {

	$row = pg_return_load((int)$id);

	if ($row === null) {

		api_fail_not_found(lang('Return request'));

	}

	return $row;

}

// A return with the amount its screen suggests giving back: the goods' worth
// less the parts of a set the buyer kept. Only while it can be refunded; the
// plan reads the whole order, so a list of returns does not carry it. The row
// comes back with what its exchange order says, asked once.
function api_return_with_suggestion($row) {

	$row = api_order_returns_with_parts(array($row))[0];

	$plan = pg_return_can_refund($row) ? pg_return_refund_plan($row) : null;

	return is_array($plan) ? array('refund_suggested' => (int)$plan['suggested'], 'paid_back_by_hand' => $plan['paid_by_hand'] ?? null) + $row : $row;

}

// GET /returns/{id}
function api_returns_get($params) {

	$row = api_rows_numbered(array(api_return_with_suggestion(api_return_load_or_fail($params['id']))))[0];

	api_ok(api_order_return_present($row, null, api_order_return_windows(array($row)), api_order_return_payments(array($row))));

}

// Whether an action may be made on a return as it stands, and with what:
// every check of the screen and of the write function, before anything is
// written, so a rehearsal answers what the call would. Pure: the caller reads
// the refund plan (pg_return_refund_plan(), only for refund) and the approval
// suggestion and the address the customer would be told
// (pg_return_suggested_approval(), pg_return_approval_codes() and
// pg_return_send_address(), only for approve).
//
// Returns ok, http, code, field, message, to (the status the return moves
// to) and options (what pg_return_staff_move() or pg_return_refund() take).
function api_return_action_check($row, $params, $context = array()) {

	$refuse = function ($http, $code, $message, $field = null) {

		return array('ok' => false, 'http' => $http, 'code' => $code, 'field' => $field, 'message' => $message, 'to' => '', 'options' => array());

	};

	$actions = api_return_actions();

	$action = isset($params['action']) ? (string)$params['action'] : '';

	if (!isset($actions[$action])) {

		return $refuse(422, 'validation_failed', lang('Invalid request.'), 'action');

	}

	$fields = api_return_action_fields();

	foreach (array('note', 'carrier', 'carrier_code', 'tracking_number', 'amount', 'method', 'reference', 'confirm_money_elsewhere', 'notify', 'money_to_buyer', 'put_stock_back') as $field) {

		if (array_key_exists($field, $params) && !in_array($field, $fields[$action], true)) {

			return $refuse(422, 'validation_failed', lang(array('string' => '{var:1} is not read by the action {var:2}.', 'vars' => array($field, $action))), $field);

		}

	}

	if (array_key_exists('items', $params) && !in_array('items', $fields[$action], true)) {

		return $refuse(422, 'validation_failed', lang(array('string' => '{var:1} is not read by the action {var:2}.', 'vars' => array('items', $action))), 'items');

	}

	$status = (string)$row['status'];

	// The status the caller last saw, as the screen's forms post it: a move
	// meant for another state is refused rather than made on one the caller
	// never saw.
	if (isset($params['status_was']) && ($params['status_was'] !== '') && !pg_return_status_seen($params['status_was'], $status)) {

		return $refuse(409, 'return_changed', lang('The return was changed in the meantime. Open it again.'), 'status_was');

	}

	$to = $actions[$action];

	if ($to === 'stock') {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock.php');

		if (!pg_return_stock_open($row)) {

			return $refuse(409, 'return_not_movable', lang('Only goods that were received can go into stock.'), 'action');

		}

		if (empty($params['items'])) {

			return $refuse(422, 'validation_failed', lang('items is needed: which units of which line are fit for sale.'), 'items');

		}

	}

	// The two moves of a return closed while its parcel was on its way.
	if ((($to === 'not_sent') || (($to === 'received') && ($status === 'closed'))) && !pg_return_can_take_up($row)) {

		return $refuse(409, 'return_not_movable', pg_return_take_up_text(), 'action');

	}

	if (($to === 'without_goods') && !pg_return_can_waive_goods($row)) {

		return $refuse(409, 'return_not_movable', pg_return_waive_text(), 'action');

	}

	// It promises a refund: a cancelled order's money went back already.
	if (($to === 'without_goods') && isset($context['order_open']) && !$context['order_open']) {

		return $refuse(409, 'refund_order_cancelled', lang('The order was cancelled: its money goes back with the cancellation, not with the return.'));

	}

	if (($to === 'refunded') && (($status === 'approved') || ((int)($row['refunded_at'] ?? 0) > 0)) && !pg_return_can_refund($row)) {

		return $refuse(409, 'return_not_movable', pg_return_not_refundable_text($row), 'action');

	}

	$allowed = in_array($to, array('stock', 'not_sent', 'without_goods'), true) ? true : (($to === 'refunded') ? pg_return_can_refund($row) : in_array($to, pg_return_staff_actions($status, $row), true));

	if (!$allowed) {

		return $refuse(409, 'return_not_movable', lang(array(
			'string' => 'A return that is "{var:1}" cannot become "{var:2}".',
			'vars'   => array(pg_return_status_label($status), pg_return_status_label($to))
		)), 'action');

	}

	$note = isset($params['note']) ? (string)$params['note'] : '';

	$options = array();

	switch ($action) {

		case 'receive':
		case 'stock':

			// What was read of the items and planned with them (goods), or
			// why not. Left out with receive, no stock moves.
			$goods = isset($context['goods']) ? $context['goods'] : null;

			if ($goods !== null) {

				if (!$goods['ok']) {

					return $refuse(422, 'validation_failed', $goods['message'], 'items');

				}

				$options['stock'] = $goods['said'];

			}

			break;

		case 'without_goods':

			// Left out, an approved return keeps the note it has.
			if (array_key_exists('note', $params)) {

				$options['note'] = $note;

			}

			break;

		case 'reject':

			if (trim($note) === '') {

				return $refuse(422, 'validation_failed', lang('Tell the customer why the return is rejected.'), 'note');

			}

			$options['note'] = $note;

			break;

		case 'approve':

			// Units that never left the shop have no way back.
			require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_never_left.php');

			if (pg_return_never_left($row)) {

				return $refuse(409, 'return_not_movable', pg_return_never_left_approval_refusal($row), 'action');

			}

			// What the screen's form starts with; a carrier sent without its
			// code takes that carrier's code from the earlier approvals, as
			// the form swaps an untouched code when the carrier changes.
			$suggested = isset($context['suggested']) ? (array)$context['suggested'] : array('carrier' => '', 'carrier_code' => '');

			$codes = isset($context['codes']) ? (array)$context['codes'] : array();

			$options['note'] = $note;

			if (array_key_exists('carrier', $params)) {

				// The key, a name or an alias of a carrier, in any letter case.
				$read = pg_return_carrier_with_code($params['carrier'], $codes);

				$options['carrier'] = $read['carrier'];

				$options['carrier_code'] = array_key_exists('carrier_code', $params) ? (string)$params['carrier_code'] : $read['carrier_code'];

			} else {

				$options['carrier'] = (string)$suggested['carrier'];

				$options['carrier_code'] = array_key_exists('carrier_code', $params) ? (string)$params['carrier_code'] : (string)$suggested['carrier_code'];

			}

			// As pg_return_staff_move() refuses it: the customer would not
			// read where to send the goods.
			if (isset($context['send_address']) && pg_return_approval_needs_note($options, $context['send_address'])) {

				return $refuse(422, 'validation_failed', pg_return_approval_note_text(), 'note');

			}

			break;

		case 'ship':

			$options['tracking_number'] = isset($params['tracking_number']) ? (string)$params['tracking_number'] : '';

			// An empty carrier keeps the one given with the approval.
			if (isset($params['carrier']) && (trim((string)$params['carrier']) !== '')) {

				$options['carrier'] = pg_return_carrier($params['carrier']);

			}

			break;

		case 'refund':

			$plan = isset($context['plan']) ? $context['plan'] : null;

			if (!is_array($plan)) {

				return $refuse(404, 'not_found', lang('The order could not be found.'));

			}

			// A cancelled order's money went back with the cancellation.
			if (isset($plan['order']['status']) && !pg_return_refund_order_open($plan['order']['status'])) {

				return $refuse(409, 'refund_order_cancelled', lang('The order was cancelled: its money goes back with the cancellation, not with the return.'));

			}

			if (!isset($params['amount'])) {

				return $refuse(422, 'validation_failed', lang('Enter the amount to refund.'), 'amount');

			}

			$method = isset($params['method']) ? (string)$params['method'] : '';

			// Store credit is given on the panel only: the API keeps driver
			// and manual.
			if (!in_array($method, array('driver', 'manual'), true)) {

				return $refuse(422, 'validation_failed', lang('Choose how the money goes back: driver or manual.'), 'method');

			}

			$amount = (int)$params['amount'];

			if (($method === 'driver') && ((string)$plan['driver'] === '')) {

				return $refuse(409, 'refund_driver_unavailable', lang('The payment of this order cannot be refunded from here. Refund it another way and record it.'), 'method');

			}

			if (($amount < 0) || (($method === 'driver') && ($amount === 0))) {

				return $refuse(422, 'validation_failed', lang('The refund amount must be greater than 0.'), 'amount');

			}

			$fraction = pg_return_refund_fraction_refusal($plan, $amount);

			if ($fraction !== '') {

				return $refuse(422, 'validation_failed', $fraction, 'amount');

			}

			// What the return gave already, or its exchange order has of it.
			require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_less.php');

			$rest = pg_return_rest_refusal($plan, $amount, $method);

			if ($rest !== '') {

				return $refuse(422, 'validation_failed', $rest, 'amount');

			}

			$plan = pg_return_refund_plan_for($plan, $method);

			// A recorded refund may also give back the gift card part still
			// owed; the payment service gives back payment money alone.
			if (pg_return_refund_split($method, $amount, (int)$plan['remaining'], isset($plan['gift_card_owed']) ? (int)$plan['gift_card_owed'] : 0) === null) {

				$gift_card_owed = isset($plan['gift_card_owed']) ? (int)$plan['gift_card_owed'] : 0;

				// What gift cards or store credit paid cannot go back through
				// the payment service: say how much can, as the screen does.
				if (($method === 'driver') && ($amount <= (int)$plan['remaining'] + $gift_card_owed)) {

					return $refuse(422, 'validation_failed', lang(array('string' => 'The payment service can give back at most {var:1}; the rest was paid with gift cards or store credit. Give it as store credit or record it.', 'vars' => array(pg_return_money_text((int)$plan['remaining'], isset($plan['order']) ? $plan['order'] : null)))), 'amount');

				}

				return $refuse(422, 'validation_failed', (!empty($plan['payment_waiting']) || !empty($plan['part'])) ? pg_return_refund_waiting_text($plan) : lang('The refund amount exceeds the remaining refundable amount.'), 'amount');

			}

			$options = array(
				'amount'    => $amount,
				'method'    => $method,
				'reference' => ($method === 'manual') && isset($params['reference']) ? (string)$params['reference'] : '',
				'money_elsewhere' => !empty($params['confirm_money_elsewhere'])
			);

			// Left out, the write function reads it from where the goods went.
			if (($method === 'manual') && isset($params['money_to_buyer'])) {

				$options['money_to_buyer'] = (bool)$params['money_to_buyer'];

			}

			// Left out, the units that had not left the shop go back in stock.
			if (isset($params['put_stock_back'])) {

				$options['put_stock_back'] = (bool)$params['put_stock_back'];

			}

			break;

	}

	// Left out, the write function mails the customer.
	if (isset($params['notify'])) {

		$options['notify'] = (bool)$params['notify'];

	}

	if (!in_array($to, array('refunded', 'stock'), true)) {

		$options['status_was'] = $status;

	}

	return array('ok' => true, 'http' => 200, 'code' => '', 'field' => null, 'message' => '', 'to' => $to, 'options' => $options);

}

// The answer for a refusal of the write itself, by its code: the checks above
// already ran, so what is left is a race (another move or refund came first,
// the order's return lock was busy) or the payment service's refusal.
function api_return_write_refuse($code, $message) {

	switch ($code) {

		case 'stock':
			api_fail(409, 'stock_refused', $message, 'items');

		case 'never_left':
		case 'not_received':
			api_fail(409, 'return_not_movable', $message, 'action');

		case 'busy':
			api_fail(409, 'return_in_progress', $message);

		case 'refused':
			api_fail(409, 'refund_refused', $message);

		case 'note_required':
			api_fail_validation($message, 'note');

		case 'no_driver':
			api_fail(409, 'refund_driver_unavailable', $message, 'method');

		case 'order_cancelled':
			api_fail(409, 'refund_order_cancelled', $message);

		case 'money_elsewhere':
			api_fail(409, 'refund_money_elsewhere', $message, 'confirm_money_elsewhere');

		case 'amount':
		case 'amount_exceeds':
			api_fail_validation($message, 'amount');

		case 'not_installed':
			api_fail(503, 'service_unavailable', $message);

		case 'not_found':
			api_fail_not_found(lang('Return request'));

	}

	api_fail(409, 'return_changed', $message);

}

// POST /returns/{id}
//
// One move, as the return's screen makes it, by the application's owner: the
// decision mail on approve and reject, the refund mail, the audit trail line,
// and order.return.approved, .received and .refunded. A refund through the
// payment service whose answer was unclear keeps the return refunded with
// refund.unclear true, as the screen does; the answer is 200 with that
// return, nothing is booked, and order.return.refunded is announced once the
// refund attempt is settled as paid on the order's screen.
function api_returns_update($params) {

	$row = api_return_load_or_fail($params['id']);

	$action = (string)$params['action'];

	$context = array();

	if ($action === 'refund') {

		$context['plan'] = pg_return_can_refund($row) ? pg_return_refund_plan($row) : array('driver' => '', 'remaining' => 0);

	}

	if ($action === 'without_goods') {

		$context['order_open'] = pg_return_refund_order_open((string)db_value("SELECT status FROM orders WHERE id = '" . (int)$row['order_id'] . "'"));

	}

	if ($action === 'approve') {

		$context['suggested'] = pg_return_suggested_approval($row);

		$context['codes'] = pg_return_approval_codes(pg_return_previous_approvals((int)$row['id']));

		// A parcel nobody collected is on its way back: its customer is told
		// that, and needs no address.
		$context['send_address'] = pg_return_came_back($row) ? pg_return_came_back_text() : pg_return_send_address();

	}

	// Checked against the lines before anything is written, so that a
	// rehearsal says what would move.
	if (in_array($action, array('receive', 'stock'), true) && !empty($params['items'])) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock.php');

		$goods = api_return_goods_read($params['items']);

		if ($goods['ok']) {

			$plan = pg_return_stock_prepare($row, $goods['said']);

			$goods['ok'] = $plan['ok'];

			$goods['message'] = $plan['error'];

			$goods['changes'] = $plan['changes'];

			$goods['seen'] = pg_return_stock_seen($plan['lines']);

		}

		$context['goods'] = $goods;

	}

	$checked = api_return_action_check($row, $params, $context);

	if (!$checked['ok']) {

		if ($checked['code'] === 'validation_failed') {

			api_fail_validation($checked['message'], $checked['field']);

		}

		if ($checked['code'] === 'not_found') {

			api_fail_not_found(lang('Order'));

		}

		api_fail($checked['http'], $checked['code'], $checked['message'], $checked['field']);

	}

	// A rehearsal hears that the money pays another invoice, too. The refund
	// itself asks again under its locks.
	if (($checked['to'] === 'refunded') && api_dry_run_requested()) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/refund_money_elsewhere.php');

		$split = pg_return_refund_split($checked['options']['method'], $checked['options']['amount'], $context['plan']['remaining'], $context['plan']['gift_card_owed']);

		$elsewhere = pg_refund_elsewhere((int)$row['order_id'], ($split === null) ? 0 : (int)$split['payment']);

		if (pg_refund_elsewhere_asks($elsewhere, $checked['options']['money_elsewhere'])) {

			api_return_write_refuse('money_elsewhere', pg_refund_elsewhere_text($elsewhere));

		}

	}

	// The units the refund would put back in stock.
	$put_back = array();

	if (($checked['to'] === 'refunded') && api_dry_run_requested()) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_unsent.php');

		$put_back['stock_put_back'] = ((($checked['options']['put_stock_back'] ?? true) === false) || ((int)$row['refunded_at'] > 0)) ? 0 : pg_return_unsent_stock_offer($row, $checked['options']['amount'] > 0);

	}

	api_dry_run_stop('updated', 'order_return', array(
		'id'              => (int)$row['id'],
		'action'          => $action,
		'status'          => in_array($checked['to'], array('stock', 'not_sent'), true) ? (string)$row['status'] : (($checked['to'] === 'without_goods') ? 'approved' : (((int)$row['refunded_at'] > 0) && ($checked['to'] === 'refunded') ? (string)$row['status'] : $checked['to'])),
		'previous_status' => (string)$row['status']
	) + (isset($context['goods']) ? array('stock_moves' => api_return_stock_moves_present($context['goods']['changes'])) : array())
		+ (isset($context['plan']['suggested']) ? array('refund_suggested' => (int)$context['plan']['suggested'], 'paid_back_by_hand' => $context['plan']['paid_by_hand'] ?? null) : array()) + $put_back);

	$app = api_current_app();

	$user_id = (int)$app['owner']['id'];

	$log_user = (string)$app['owner']['username'];

	$options = $checked['options'];

	$options['log_user'] = $log_user;

	if ($checked['to'] === 'refunded') {

		$done = pg_return_refund((int)$row['id'], $options, $user_id);

		if (!$done['ok'] && ($done['code'] !== 'unclear')) {

			// Another refund of the order waits for a clear answer.
			if ($done['code'] === 'refund_unclear') {

				api_fail(409, 'refund_unclear', $done['error'], null, null, (int)$done['attempt']);

			}

			api_return_write_refuse($done['code'], $done['error']);

		}

	} elseif ($checked['to'] === 'stock') {

		$done = pg_return_stock_save((int)$row['id'], $options['stock'], $user_id, array('log_user' => $log_user, 'seen' => $context['goods']['seen']));

		if (!$done['ok']) {

			api_return_write_refuse($done['code'], $done['error']);

		}

		$done['stock'] = array('done' => $done['done']);

	} elseif (in_array($checked['to'], array('not_sent', 'without_goods'), true)) {

		$done = ($checked['to'] === 'not_sent') ? pg_return_not_sent((int)$row['id'], $options) : pg_return_waive_goods((int)$row['id'], $options, $user_id);

		if (!$done['ok']) {

			api_return_write_refuse($done['code'], $done['error']);

		}

	} else {

		$done = pg_return_staff_move((int)$row['id'], $checked['to'], $options, $user_id);

		if (!$done['ok']) {

			api_return_write_refuse($done['code'], $done['error']);

		}

	}

	$after = pg_return_load((int)$row['id']);

	if ($after === null) {

		api_fail_server();

	}

	$after = api_rows_numbered(array(api_return_with_suggestion($after)))[0];

	$after['stock_moves'] = isset($done['stock']['done']) ? $done['stock']['done'] : array();

	$after['stock_put_back'] = isset($done['stock_put_back']) ? (int)$done['stock_put_back'] : 0;

	api_ok(api_order_return_present($after, null, api_order_return_windows(array($after)), api_order_return_payments(array($after))));

}
