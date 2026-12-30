<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// POST /returns/{id}/exchange-order and POST /orders/{id}/send-again: the
// "Make the exchange order" button of View Return and "Send again" of View
// Order, through the functions of those screens. Loaded only by the calls that
// use it (includes/api/route_files.php).

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(__FILE__) . '/orders.php');
require_once(dirname(__FILE__) . '/returns.php');

/* ---------------------------------------------------------------------------
   What both rehearsals say
   --------------------------------------------------------------------------- */

// What an order of these products takes from the stock as it stands now, a set
// as its parts: product_id, name, quantity, stock (null when it is not counted)
// and leaves_stock, never more than there is.
function api_order_follow_stock($wanted) {

	$sets = pg_bundle_ids_among(array_keys($wanted));

	$contents = pg_bundle_items_of(array_keys($sets));

	$units = array();

	foreach ($wanted as $product_id => $quantity) {

		$parts = isset($sets[$product_id]) ? ($contents[$product_id] ?? array()) : array(array('product_id' => $product_id, 'quantity' => 1));

		foreach ($parts as $part) {

			$units[(int)$part['product_id']] = ($units[(int)$part['product_id']] ?? 0) + (max(1, (int)$part['quantity']) * (int)$quantity);

		}

	}

	$out = array();

	foreach ($units ? api_rows("SELECT id, name, inventory, inventory_quantity FROM products WHERE id IN (" . implode(',', array_keys($units)) . ") ORDER BY id") : array() as $row) {

		$stock = ((string)$row['inventory'] === '1') ? (int)$row['inventory_quantity'] : null;

		$quantity = $units[(int)$row['id']];

		$out[] = array(
			'product_id'   => (int)$row['id'],
			'name'         => $row['name'],
			'quantity'     => $quantity,
			'stock'        => $stock,
			'leaves_stock' => ($stock === null) ? 0 : max(0, min($stock, $quantity))
		);

	}

	return $out;

}

// What the site log says of the application that made an order, beside the
// screen's own line: the order's number, the application and its key.
function api_order_follow_log_vars($order_id) {

	$app = api_current_app();

	$order = api_row("SELECT order_number FROM orders WHERE id = '" . (int)$order_id . "' LIMIT 1");

	return array((string)($order['order_number'] ?? ''), $app['name'], $app['api_key']);

}

// Answers with the order. Never returns.
function api_order_follow_answer($order_id, $status, $more = array()) {

	$order = api_order_full((int)$order_id);

	if ($order === null) {

		api_fail_server();

	}

	api_ok($order + $more, $status);

}

/* ---------------------------------------------------------------------------
   The exchange order of a return
   --------------------------------------------------------------------------- */

// The choices of a call as the fields of the Exchange card. Returns error (''
// when they can be read) and posted. Pure but for lang().
function api_return_exchange_posted($items, $lines) {

	$posted = array();

	foreach ((array)$items as $item) {

		$line = is_array($item) ? ($item['order_item_id'] ?? null) : null;

		if ((!is_int($line) && !(is_string($line) && ctype_digit($line))) || !isset($lines[(int)$line])) {

			return array('error' => lang('order_item_id is the id of one of the return\'s lines.'), 'posted' => array());

		}

		if (isset($posted['exchange_to_' . (int)$line])) {

			return array('error' => lang('Name each order line once.'), 'posted' => array());

		}

		$product = array_key_exists('product_id', $item) ? ($item['product_id'] ?? 0) : false;

		if (!(is_int($product) && ($product >= 0)) && !(is_string($product) && ctype_digit($product))) {

			return array('error' => lang('product_id is the id of the product wanted instead, or null for money back.'), 'posted' => array());

		}

		$posted['exchange_to_' . (int)$line] = (string)(int)$product;

	}

	return array('error' => '', 'posted' => $posted);

}

// The sums as the card lists them, and the word that confirms them.
function api_return_exchange_sums($sums, $currency) {

	return array(
		'currency'        => $currency,
		'subtotal'        => api_money($sums['subtotal']),
		'discount'        => api_money($sums['discount']),
		'tax'             => api_money($sums['tax']),
		'shipping'        => api_money($sums['shipping']),
		'total'           => api_money($sums['total']),
		'paid_by_return'  => api_money($sums['paid']),
		'buyer_pays'      => api_money($sums['due']),
		'buyer_gets_back' => api_money($sums['back']),
		'confirm_sums'    => pg_return_exchange_order_seen($sums)
	);

}

// The receipt the first order's checkout page sends, null when it sends none.
function api_return_exchange_mail($order) {

	$page = pg_order_checkout_page_row(pg_order_checkout_page_id($order['checkout_page_id'] ?? 0));

	$to = (string)$order['billing_email_address'];

	if (((string)pg_order_payment_page_settings($page)['receipt']['email'] !== '1') || ($to === '')) {

		return null;

	}

	return array('kind' => 'order_receipt', 'to' => pg_privacy_shown_address($to, 'api'));

}

// Answers a press that made no order. Never returns.
function api_return_exchange_refuse($made, $confirmed, $currency) {

	if ($made['code'] === 'sums') {

		api_fail(409, 'sums_not_confirmed', ($confirmed === '')
			? lang('Show the person these sums first, then send confirm_sums as it stands here.')
			: lang('The sums have changed. Show them to the person again, then send confirm_sums as it stands here.'),
			'confirm_sums', null, null, array('sums' => api_return_exchange_sums($made['sums'], $currency)));

	}

	switch ($made['code']) {

		case 'not_found':
			api_fail_not_found(lang('Return request'));

		case 'choice':
			api_fail_validation($made['error'], 'items');

		case 'busy':
			api_fail(409, 'return_in_progress', $made['error']);

		case 'refused':
			api_fail(409, 'exchange_refused', $made['error']);

	}

	api_fail_server($made['error']);

}

function api_returns_exchange_order($params) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange_press.php');

	$return = api_return_load_or_fail($params['id']);

	$id = (int)$return['id'];

	// One a return: the order that is there is the answer, also of a rehearsal.
	$there = pg_return_exchange_order($return);

	if ($there !== null) {

		api_order_follow_answer($there['id'], 200);

	}

	$read = pg_return_exchange_order_read($return, time());

	$given = api_return_exchange_posted($params['items'] ?? array(), ($read === null) ? array() : $read['lines']);

	// A return no order can be made for says that, not what is wrong in a line.
	if (($read !== null) && ($read['refusal'] !== '')) {

		api_fail(409, 'exchange_refused', $read['refusal']);

	}

	if (($given['error'] !== '') && ($read !== null)) {

		api_fail_validation($given['error'], 'items');

	}

	$currency = ($read === null) ? '' : pg_order_amount_currency($read['first']['order'], defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '');

	$confirmed = (string)($params['confirm_sums'] ?? '');

	$user_id = (int)api_current_app()['owner']['id'];

	if (api_dry_run_requested()) {

		$made = pg_return_exchange_order_make($id, $given['posted'], '', $user_id, true);

		if (($made['code'] !== 'sums') || ($read === null)) {

			api_return_exchange_refuse($made, $confirmed, $currency);

		}

		$wanted = array();

		foreach (array_filter(pg_return_exchange_order_choice($read['lines'], $given['posted'])) as $line => $product_id) {

			$wanted[$product_id] = ($wanted[$product_id] ?? 0) + $read['lines'][$line]['quantity'];

		}

		api_dry_run_stop('created', 'order', array(
			'return_id'     => $id,
			'follows_order_id' => (int)$return['order_id'],
			'follows_kind'  => 'exchange',
			'sums'          => api_return_exchange_sums($made['sums'], $currency),
			'stock'         => api_order_follow_stock($wanted),
			'mail'          => api_return_exchange_mail($read['first']['order'])
		));

	}

	$made = pg_return_exchange_order_make($id, $given['posted'], $confirmed, $user_id);

	if (empty($made['ok'])) {

		// Another request made it while this one waited for the lock.
		$there = ($made['code'] === 'refused') ? pg_return_exchange_order((array)pg_return_load($id)) : null;

		if ($there !== null) {

			api_order_follow_answer($there['id'], 200);

		}

		api_return_exchange_refuse($made, $confirmed, $currency);

	}

	log_activity(lang(array(
		'string' => 'Exchange order {var:1} was made through the API by the application {var:2} (key {var:3}).',
		'vars'   => api_order_follow_log_vars($made['order_id'])
	)), api_current_app()['owner']['username']);

	api_order_follow_answer($made['order_id'], 201);

}

/* ---------------------------------------------------------------------------
   Goods sent again
   --------------------------------------------------------------------------- */

// The address of a call over the delivery's own: a field left out keeps it.
// Returns error and address (the columns of ship_tos). Pure but for lang().
function api_order_send_again_address($given, $first) {

	$columns = array(
		'first_name' => 'first_name', 'last_name' => 'last_name', 'company' => 'company', 'phone' => 'phone_number',
		'line_1' => 'address_1', 'line_2' => 'address_2', 'city' => 'city', 'state' => 'state', 'zip' => 'zip_code', 'country' => 'country'
	);

	$address = array();

	foreach ($columns as $name => $column) {

		$address[$column] = (string)($first[$column] ?? '');

	}

	// The state of one country is not one of another.
	if (isset($given['country']) && ($given['country'] !== $address['country'])) {

		$address['state'] = '';

	}

	foreach ($given as $name => $value) {

		if (!isset($columns[$name]) || (($value !== null) && !is_string($value))) {

			return array('error' => lang(array('string' => 'address takes these fields, each a text: {var:1}.', 'vars' => array(implode(', ', array_keys($columns))))), 'address' => array());

		}

		$address[$columns[$name]] = (string)$value;

	}

	return array('error' => '', 'address' => $address);

}

// Answers a send-again that made no order, by the field of the dialog it
// refuses. Never returns.
function api_order_send_again_refuse($made) {

	if (!$made['errors']) {

		if ($made['before'] > 0) {

			api_fail(409, 'order_already_follows', lang(array(
				'string' => 'Order {var:1} (id {var:2}) was already made after this order. If the goods are to go once more, send its id as last_order_id.',
				'vars'   => array((string)(api_row("SELECT order_number FROM orders WHERE id = '" . (int)$made['before'] . "' LIMIT 1")['order_number'] ?? ''), (int)$made['before'])
			)), 'last_order_id', null, (int)$made['before']);

		}

		api_fail_validation(lang('last_order_id is not the newest order that follows this one: none does.'), 'last_order_id');

	}

	$message = (string)reset($made['errors']);

	switch ($made['code']) {

		case 'busy':
			api_fail(409, 'order_in_progress', $message);

		case 'refused':
			api_fail(409, 'order_not_sendable', $message);

		case 'failed':
			api_fail_server($message);

	}

	$fields = array('send_again_ship_to' => 'ship_to_id', 'send_again_qty' => 'items', 'send_again_kind' => 'kind', 'send_again_note' => 'note', 'send_again_address' => 'address');

	api_fail_validation($message, $fields[key($made['errors'])] ?? null);

}

function api_orders_send_again($params) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_send_again_make.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_paid_mail.php');

	$id = (int)$params['id'];

	$order = api_row("SELECT * FROM orders WHERE id = '" . $id . "' LIMIT 1");

	if ($order === null) {

		api_fail_not_found(lang('Order'));

	}

	if (!pg_order_send_again_ready()) {

		api_fail(503, 'service_unavailable', lang('The database has to be updated first.'));

	}

	$lines = api_order_returns_lines($params['items']);

	if (!$lines['ok']) {

		api_fail_validation($lines['error'], 'items');

	}

	// Parts alone come back; what goes again is a line.
	if ($lines['parts']) {

		api_fail_validation(lang('Each item is an object of order_item_id and quantity.'), 'items');

	}

	$addresses = api_rows("SELECT * FROM ship_tos WHERE order_id = '" . $id . "' ORDER BY id");

	$ship_to_id = (int)($params['ship_to_id'] ?? ((count($addresses) === 1) ? $addresses[0]['id'] : 0));

	$sent = array(
		'send_again_seen'    => (int)($params['last_order_id'] ?? 0),
		'send_again_ship_to' => $ship_to_id,
		'send_again_qty'     => $lines['quantities'],
		'send_again_piece'   => $lines['pieces'],
		'send_again_kind'    => $params['kind'],
		'send_again_note'    => $params['note'] ?? ''
	);

	foreach (isset($params['address']) ? $addresses : array() as $first) {

		if ((int)$first['id'] === $ship_to_id) {

			$typed = api_order_send_again_address((array)$params['address'], $first);

			if ($typed['error'] !== '') {

				api_fail_validation($typed['error'], 'address');

			}

			$sent['send_again_address'] = $typed['address'];

		}

	}

	if (api_dry_run_requested()) {

		$made = pg_order_send_again_make($order, $sent, true);

		if ($made['code'] !== 'checked') {

			api_order_send_again_refuse($made);

		}

		$wanted = array();

		foreach ($made['lines'] as $line) {

			$wanted[$line['product_id']] = ($wanted[$line['product_id']] ?? 0) + $line['quantity'];

		}

		$to = pg_order_paid_mail_to($order);

		api_dry_run_stop('created', 'order', array(
			'follows_order_id' => $id,
			'follows_kind'     => $params['kind'],
			'ship_to_id'       => $ship_to_id,
			'new_address'      => $made['address_changed'],
			'buyer_pays'       => 0,
			'stock'            => api_order_follow_stock($wanted),
			'mail'             => ($to === '') ? null : array('kind' => 'goods_sent_again', 'to' => pg_privacy_shown_address($to, 'api'))
		));

	}

	$made = pg_order_send_again_make($order, $sent);

	if ($made['order_id'] < 1) {

		api_order_send_again_refuse($made);

	}

	api_idempotency_written('api_order_follow_answer', array($made['order_id'], 201, array('buyer_mailed' => $made['mailed'])));

	log_activity(lang(array(
		'string' => 'Order {var:1}, goods sent again, was made through the API by the application {var:2} (key {var:3}).',
		'vars'   => api_order_follow_log_vars($made['order_id'])
	)), api_current_app()['owner']['username']);

	api_order_follow_answer($made['order_id'], 201, array('buyer_mailed' => $made['mailed']));

}
