<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Buyers' statements of withdrawal (view_returns.php, tab Withdrawals, and
// view_withdrawal.php): the list, one statement, one recorded for a buyer, and
// what staff do with it. The rules are the model's (includes/fn/withdrawals.php)
// and the moves the screen's (includes/fn/withdrawal_staff.php), so the
// receipt, the bell, the mails, the audit lines and the order.withdrawal.*
// events hold. Cancelling the order stays POST /orders/{id}, which answers the
// statement by itself; the statement names that call while it is open.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_staff.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_page.php');

// 503 until the update that brings the tables has run: an empty list would
// read as "no buyer has withdrawn".
function api_withdrawals_ready_or_fail() {

	if (!pg_withdrawals_ready()) {

		api_fail(503, 'service_unavailable', lang('The database has not been upgraded yet. Run the software update first.'));

	}

}

// The query of one page of GET /withdrawals: the newest id first, or under
// modified_since the oldest change first, keyset on (updated_at, id). $cursor
// is array('v' => int, 'i' => int) or null. Pure.
function api_withdrawals_list_sql($params, $cursor, $limit) {

	$where = array();

	$modified = isset($params['modified_since']);

	if ($modified) {

		$where[] = "(updated_at >= '" . (int)$params['modified_since'] . "')";

	}

	if (isset($params['status']) && in_array($params['status'], pg_withdrawal_statuses(), true)) {

		$where[] = "(status = '" . $params['status'] . "')";

	}

	if (isset($params['order_id'])) {

		$where[] = "(order_id = '" . (int)$params['order_id'] . "')";

	}

	if ($cursor !== null) {

		$where[] = $modified
			? "((updated_at > '" . (int)$cursor['v'] . "') OR ((updated_at = '" . (int)$cursor['v'] . "') AND (id > '" . (int)$cursor['i'] . "')))"
			: "(id < '" . (int)$cursor['i'] . "')";

	}

	return "SELECT id, updated_at FROM order_withdrawals"
		. ($where ? " WHERE " . implode(" AND ", $where) : "")
		. ($modified ? " ORDER BY updated_at, id" : " ORDER BY id DESC")
		. " LIMIT " . ((int)$limit + 1);

}

// GET /withdrawals
function api_withdrawals_list($params) {

	api_withdrawals_ready_or_fail();

	$cursor = null;

	$modified = isset($params['modified_since']);

	if (isset($params['cursor']) && ($params['cursor'] !== '')) {

		// The cursor of the changes carries a mark that is not in the cursor's
		// alphabet, so one made for the other listing is not read as this one's.
		$marked = strpos($params['cursor'], 'm.') === 0;

		$cursor = ($marked === $modified) ? api_cursor_decode($marked ? (string)substr($params['cursor'], 2) : $params['cursor']) : null;

		if ($cursor === null) {

			api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');

		}

	}

	$limit = (int)$params['limit'];

	$found = api_rows(api_withdrawals_list_sql($params, $cursor, $limit));

	$next = null;

	if (count($found) > $limit) {

		array_pop($found);

		$last = end($found);

		$next = $modified ? 'm.' . api_cursor_encode((int)$last['updated_at'], (int)$last['id']) : api_cursor_encode(0, (int)$last['id']);

	}

	$ids = array_map('intval', array_column($found, 'id'));

	$statements = $ids ? _pg_withdrawals_read("(order_withdrawals.id IN (" . implode(', ', $ids) . "))") : array();

	$orders = array_values(array_unique(array_map('intval', array_column($statements, 'order_id'))));

	$numbers = array();

	$returns = array();

	if ($orders) {

		$numbers = array_column(api_rows("SELECT id, order_number FROM orders WHERE id IN (" . implode(', ', $orders) . ")"), 'order_number', 'id');

		foreach (api_rows("SELECT id, withdrawal_id FROM order_returns WHERE (order_id IN (" . implode(', ', $orders) . ")) AND (withdrawal_id > 0) ORDER BY id") as $row) {

			$returns[(int)$row['withdrawal_id']][] = (int)$row['id'];

		}

	}

	$dues = pg_withdrawals_money_due($statements);

	$out = array();

	foreach ($ids as $id) {

		// One removed with its order since the page was read is left out.
		if (isset($statements[$id])) {

			$out[] = api_withdrawal_present($statements[$id], (string)($numbers[(int)$statements[$id]['order_id']] ?? ''), $returns[$id] ?? array(), $dues[$id]);

		}

	}

	api_ok_list($out, $limit, $next);

}

// A statement as the API gives it. period and moves read the order as it is
// now, some twenty queries: only the answer about one statement has them. Pure
// but for the site's texts.
function api_withdrawal_present($statement, $order_number, $return_ids, $due, $period = null, $moves = null, $done = null) {

	$items = array();

	foreach ($statement['lines'] as $item_id => $quantity) {

		$items[] = array('order_item_id' => (int)$item_id, 'quantity' => (int)$quantity);

	}

	return array(
		'id'              => (int)$statement['id'],
		'order_id'        => (int)$statement['order_id'],
		'order_number'    => (string)$order_number,
		'status'          => (string)$statement['status'],
		'source'          => (string)$statement['source'],
		'whole'           => (int)$statement['whole'] === 1,
		'items'           => $items,
		'name'            => (string)$statement['name'],
		// Null once the buyer's personal data was erased.
		'email'           => pg_privacy_shown_address($statement['email'], 'api'),
		'note'            => (string)$statement['note'],
		'submitted_at'    => api_time($statement['submitted_at']),
		'receipt_sent_at' => api_time($statement['receipt_sent_at']),
		// The day the money is due while it is not paid, and whether it may
		// wait for the goods (pg_withdrawals_money_due()).
		'refund_due_by'   => ($due['day'] !== '') ? $due['day'] : null,
		'refund_may_wait' => ($due['day'] !== '') ? $due['waits'] : null,
		'handled_at'      => api_time($statement['handled_at']),
		'handled_by'      => ((int)$statement['handled_by'] > 0) ? (int)$statement['handled_by'] : null,
		'staff_note'      => (string)$statement['staff_note'],
		'return_ids'      => array_map('intval', $return_ids),
		'modified_at'     => api_time($statement['updated_at']),
		'period'          => $period,
		'moves'           => $moves,
		'done'            => $done
	);

}

// What api_withdrawal_present() returns, declared for the OpenAPI document.
function api_withdrawal_schema() {

	return array(
		'id'              => 'integer',
		'order_id'        => 'integer',
		'order_number'    => 'string',
		'status'          => 'string',
		'source'          => 'string',
		'whole'           => 'boolean',
		'items'           => array(array('order_item_id' => 'integer', 'quantity' => 'integer')),
		'name'            => 'string',
		'email'           => 'string?',
		'note'            => 'string',
		'submitted_at'    => 'datetime',
		'receipt_sent_at' => 'datetime?',
		'refund_due_by'   => 'date?',
		'refund_may_wait' => 'boolean?',
		'handled_at'      => 'datetime?',
		'handled_by'      => 'integer?',
		'staff_note'      => 'string',
		'return_ids'      => 'integer[]',
		'modified_at'     => 'datetime',
		'period'          => 'OrderWithdrawalPeriod?',
		'moves'           => 'OrderWithdrawalMoves?',
		'done'            => 'OrderWithdrawalDone?'
	);

}

// How the statement stands to the legal period (pg_withdrawal_timing()).
function api_withdrawal_period_schema() {

	return array('until' => 'date?', 'estimated' => 'boolean', 'late' => 'boolean');

}

// What can be done with a statement now (pg_withdrawal_standing()). Pure.
function api_withdrawal_moves_present($statement, $standing, $order_number) {

	$deliveries = array();

	foreach ($standing['deliveries'] as $ship_to_id => $delivery) {

		$items = array();

		foreach ($delivery['lines'] as $item_id => $line) {

			$items[] = array('order_item_id' => (int)$item_id, 'quantity' => (int)$line['quantity']);

		}

		if ($items) {

			$deliveries[] = array('ship_to_id' => (int)$ship_to_id, 'items' => $items);

		}

	}

	return array(
		'open_return'       => $deliveries,
		'mark_handled'      => (string)$statement['status'] === 'received',
		'refuse'            => (bool)$standing['refuse'],
		'waits_for_payment' => (bool)$standing['waits_for_payment'],
		'cancel_order'      => $standing['cancel'] ? array(
			'route'        => 'orders.update',
			'method'       => 'POST',
			'path'         => '/orders/' . (int)$statement['order_id'],
			'order_id'     => (int)$statement['order_id'],
			'order_number' => (string)$order_number,
			'status'       => 'cancelled'
		) : null
	);

}

// What api_withdrawal_moves_present() returns, declared for the OpenAPI document.
function api_withdrawal_moves_schema() {

	return array(
		'open_return'       => array(array('ship_to_id' => 'integer', 'items' => array(array('order_item_id' => 'integer', 'quantity' => 'integer')))),
		'mark_handled'      => 'boolean',
		'refuse'            => 'boolean',
		'waits_for_payment' => 'boolean',
		'cancel_order'      => 'OrderWithdrawalCancel?'
	);

}

// The call that cancels the order of a statement.
function api_withdrawal_cancel_schema() {

	return array('route' => 'string', 'method' => 'string', 'path' => 'string', 'order_id' => 'integer', 'order_number' => 'string', 'status' => 'string');

}

// What a POST /withdrawals/{id} did.
function api_withdrawal_done_schema() {

	return array('action' => 'string', 'return_id' => 'integer?', 'return_approved' => 'boolean?', 'buyer_mailed' => 'boolean', 'message' => 'string?');

}

// One statement with its period and its moves, or 404.
function api_withdrawal_answer($id, $done = null) {

	$statement = pg_withdrawal_load((int)$id);

	if ($statement === null) {

		api_fail_not_found(lang('Withdrawal'));

	}

	$standing = pg_withdrawal_standing($statement);

	$timing = pg_withdrawal_timing($statement);

	$order_number = (string)db_value("SELECT order_number FROM orders WHERE id = '" . (int)$statement['order_id'] . "'");

	return api_withdrawal_present(
		$statement,
		$order_number,
		$standing['returns'],
		pg_withdrawals_money_due(array($statement))[(int)$statement['id']],
		array('until' => ($timing['until'] !== '') ? $timing['until'] : null, 'estimated' => (bool)$timing['estimated'], 'late' => (bool)$timing['late']),
		api_withdrawal_moves_present($statement, $standing, $order_number),
		$done
	);

}

// GET /withdrawals/{id}
function api_withdrawals_get($params) {

	api_withdrawals_ready_or_fail();

	api_ok(api_withdrawal_answer($params['id']));

}

// Turns down a statement pg_withdrawal_create() or its check did not take, by
// its code: the words and the lines are the sender's to mend (422), the state
// of the order is a 409.
function api_withdrawals_create_refuse($refused) {

	switch ($refused['code']) {

		case 'order_missing':
			api_fail_not_found(lang('Order'));

		case 'not_ready':
			api_fail(503, 'service_unavailable', $refused['error']);

		case 'busy':
			api_fail(409, 'withdrawal_in_progress', $refused['error']);

		case 'often':
			api_fail(409, 'withdrawals_too_often', $refused['error']);

		case 'failed':
			api_fail_server();

	}

	if ($refused['field'] !== '') {

		api_fail_validation($refused['error'], ($refused['field'] === 'lines') ? 'items' : $refused['field']);

	}

	api_fail(409, 'order_not_withdrawable', $refused['error']);

}

// The lines of a request: order line id => pieces. A line named twice, or one
// without its number, is the sender's mistake. Pure.
function api_withdrawal_lines($items) {

	$lines = array();

	foreach ((array)$items as $item) {

		$id = is_array($item) ? ($item['order_item_id'] ?? null) : null;

		$quantity = is_array($item) ? ($item['quantity'] ?? null) : null;

		if (!is_int($id) || !is_int($quantity) || ($id < 1) || ($quantity < 1) || isset($lines[$id])) {

			return null;

		}

		$lines[$id] = $quantity;

	}

	return $lines ? $lines : null;

}

// POST /orders/{id}/withdrawals
//
// Records what a buyer stated another way than on withdraw.php, or for an app
// that acts for them. The buyer gets the receipt the law asks for, staff are
// told. No account is stored with it: the statement's account is its buyer's,
// and an erasure of that person follows it.
function api_withdrawals_create($params) {

	api_withdrawals_ready_or_fail();

	$id = (int)$params['id'];

	$order = pg_withdrawal_order($id);

	if ($order === null) {

		api_fail_not_found(lang('Order'));

	}

	if (!pg_withdrawal_online_on()) {

		api_fail(409, 'withdrawals_off', lang('Withdrawal online is switched off in Site Settings.'));

	}

	$whole = !empty($params['whole']);

	if ($whole === isset($params['items'])) {

		api_fail_validation(lang('Send either whole as true or the items.'), 'items');

	}

	$lines = $whole ? array() : api_withdrawal_lines($params['items']);

	if ($lines === null) {

		api_fail_validation(lang('Each item needs an order_item_id and a quantity of at least 1, and is named once.'), 'items');

	}

	$known = pg_withdrawal_first_words($order, 'link');

	$input = array(
		'name'  => $params['name'] ?? $known['name'],
		'email' => $params['email'] ?? $known['email'],
		'whole' => $whole,
		'lines' => $lines,
		'note'  => $params['note'] ?? ''
	);

	$checked = pg_withdrawal_check($id, $input);

	if (!$checked['ok']) {

		api_withdrawals_create_refuse($checked);

	}

	// The same statement again: nothing is written, so a rehearsal gets the
	// same answer as the call.
	if ($checked['repeat'] > 0) {

		api_ok(api_withdrawal_answer($checked['repeat']));

	}

	$detail = array('order_id' => $id, 'whole' => $whole, 'email' => $checked['statement']['email'], 'items' => array());

	foreach ($checked['lines'] as $item_id => $quantity) {

		$detail['items'][] = array('order_item_id' => (int)$item_id, 'quantity' => (int)$quantity);

	}

	api_dry_run_stop('created', 'order_withdrawal', $detail);

	$created = pg_withdrawal_create($id, $input, array('source' => 'api', 'language' => pg_auto_campaign_order_language($id)));

	if (!$created['ok']) {

		api_withdrawals_create_refuse($created);

	}

	if ($created['repeat'] > 0) {

		api_ok(api_withdrawal_answer($created['id']));

	}

	$app = api_current_app();

	pg_withdrawal_receipt_send($created['id']);

	pg_withdrawal_tell_staff($created['id']);

	log_activity(pg_log_lang(array(
		'string' => 'Withdrawal {var:1} from order {var:2} was recorded through the API by the application {var:3} (key {var:4}).',
		'vars'   => array($created['id'], $order['order_number'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	api_ok(api_withdrawal_answer($created['id']), 201);

}

// Which body fields each action of POST /withdrawals/{id} reads; a field sent
// with another action is refused rather than dropped in silence.
function api_withdrawal_action_fields() {

	return array(
		'open_return'  => array('ship_to_id', 'carrier', 'carrier_code', 'note', 'notify'),
		'mark_handled' => array('note'),
		'refuse'       => array('note')
	);

}

// Turns down a move by the code its function gave.
function api_withdrawal_move_refuse($code, $message) {

	switch ($code) {

		case 'missing':
			api_fail_not_found(lang('Withdrawal'));

		case 'note':
		case 'reason':
		case 'approval_note':
			api_fail_validation($message, 'note');

		case 'returned':
			api_fail(409, 'withdrawal_returned', $message);

		case 'busy':
			api_fail(409, 'withdrawal_in_progress', $message);

		case 'changed':
			api_fail(409, 'withdrawal_changed', $message);

	}

	api_fail(409, 'return_refused', $message);

}

// POST /withdrawals/{id}
//
// One move of the statement's screen, by the application's owner.
function api_withdrawals_update($params) {

	api_withdrawals_ready_or_fail();

	$id = (int)$params['id'];

	$statement = pg_withdrawal_load($id);

	if ($statement === null) {

		api_fail_not_found(lang('Withdrawal'));

	}

	$action = (string)$params['action'];

	foreach (array('ship_to_id', 'carrier', 'carrier_code', 'note', 'notify') as $field) {

		if (isset($params[$field]) && !in_array($field, api_withdrawal_action_fields()[$action], true)) {

			api_fail_validation(lang(array('string' => '{var:1} is not read by the action {var:2}.', 'vars' => array($field, $action))), $field);

		}

	}

	$standing = pg_withdrawal_standing($statement);

	$note = pg_return_text($params['note'] ?? '', PG_WITHDRAWAL_NOTE_MAX);

	$ship_to_id = 0;

	$options = array();

	if ((string)$statement['status'] !== 'received') {

		api_withdrawal_move_refuse('changed', pg_withdrawal_move_refusal('changed'));

	}

	if ($action === 'open_return') {

		$open = array_filter($standing['deliveries'], function ($delivery) { return (bool)$delivery['lines']; });

		// One delivery is the normal case; of several the caller names one.
		if (!isset($params['ship_to_id']) && (count($open) > 1)) {

			api_fail_validation(lang('The goods went to several addresses. Name one of moves.open_return with ship_to_id.'), 'ship_to_id');

		}

		$ship_to_id = isset($params['ship_to_id']) ? (int)$params['ship_to_id'] : (int)key($open);

		if (!isset($open[$ship_to_id])) {

			api_fail(409, 'nothing_to_return', lang('No goods of this statement left for this address that a return could take back.'), 'ship_to_id');

		}

		$options = array('note' => $note, 'carrier' => trim($params['carrier'] ?? ''), 'carrier_code' => trim($params['carrier_code'] ?? ''), 'notify' => $params['notify'] ?? true);

		// Without a carrier the screen's suggestion; a carrier alone takes its
		// latest code, as POST /returns/{id} does.
		if (($ship_to_id > 0) && !isset($params['carrier']) && !isset($params['carrier_code'])) {

			$options = array_intersect_key(pg_return_suggested_approval(array('id' => 0, 'order_id' => $statement['order_id'], 'ship_to_id' => $ship_to_id)), array('carrier' => 1, 'carrier_code' => 1)) + $options;

		} elseif (($options['carrier'] !== '') && !isset($params['carrier_code'])) {

			$options['carrier_code'] = (string)(pg_return_approval_codes(pg_return_previous_approvals(0))[$options['carrier']] ?? '');

		}

		if (($ship_to_id > 0) && pg_return_approval_needs_note($options, pg_return_send_address())) {

			api_withdrawal_move_refuse('approval_note', pg_return_approval_note_text());

		}

	} elseif ($note === '') {

		$code = ($action === 'refuse') ? 'reason' : 'note';

		api_withdrawal_move_refuse($code, pg_withdrawal_move_refusal($code));

	} elseif (($action === 'refuse') && !$standing['refuse']) {

		api_withdrawal_move_refuse('returned', pg_withdrawal_move_refusal('returned'));

	}

	api_dry_run_stop('updated', 'order_withdrawal', array('id' => $id, 'action' => $action)
		+ (($action === 'open_return') ? array('ship_to_id' => $ship_to_id, 'carrier' => $options['carrier'], 'carrier_code' => $options['carrier_code']) : array()));

	$user_id = (int)api_current_app()['owner']['id'];

	$done = array('action' => $action, 'return_id' => null, 'return_approved' => null, 'buyer_mailed' => false, 'message' => null);

	if ($action === 'open_return') {

		$made = pg_withdrawal_open_return($id, $ship_to_id, $options, $user_id);

		if ($made['ok']) {

			// Goods sent to no address are received at once: nothing to approve.
			$approved = $made['approved'];

			$done['return_id'] = (int)$made['id'];

			$done['return_approved'] = ($approved === null) ? true : (bool)$approved['ok'];

			$done['buyer_mailed'] = !empty($approved['mailed']);

			// The return stands though its approval was refused: POST
			// /returns/{id} approves it.
			$done['message'] = $done['return_approved'] ? null : (string)$approved['error'];

		}

	} elseif ($action === 'refuse') {

		$made = pg_withdrawal_refuse($id, $note, $user_id);

		$done['buyer_mailed'] = $made['mailed'];

	} else {

		$made = pg_withdrawal_mark_handled($id, $note, $user_id);

	}

	if (!$made['ok']) {

		api_withdrawal_move_refuse($made['code'], $made['error']);

	}

	$app = api_current_app();

	log_activity(pg_log_lang(array(
		'string' => 'Withdrawal {var:1} was answered through the API by the application {var:2} (key {var:3}): {var:4}.',
		'vars'   => array($id, $app['name'], $app['api_key'], $action)
	)), $app['owner']['username']);

	api_ok(api_withdrawal_answer($id, $done));

}
