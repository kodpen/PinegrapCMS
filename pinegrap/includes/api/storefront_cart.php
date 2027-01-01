<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The cart behind a storefront call: the guest's cart token, whose cart a
 * call opens, and how the shop's own cart code runs on it.
 *
 * A cart token is ct1.<order id>.<issued>.<mac> and is stored nowhere: the
 * mac covers the application, the order and the order's reference code, which
 * no answer tells. A cart an account owns is opened by that customer's token
 * alone. Loaded by the calls that name a cart.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_saved.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_under_payment.php');
require_once(dirname(__FILE__) . '/storefront_cart_waiting.php');

function api_storefront_cart_lifetime() {

	return 30 * 86400;

}

// Changes of one cart in ten minutes.
function api_storefront_cart_writes() {

	return 120;

}

/* ---------------------------------------------------------------------------
   The token (pure)
   --------------------------------------------------------------------------- */

function api_storefront_cart_token($order_id, $reference_code, $issued, $app_id, $key) {

	$mac = hash_hmac('sha256', "pg-storefront-cart\n" . (int)$app_id . "\n" . (int)$order_id . "\n" . $reference_code . "\n" . (int)$issued, (string)$key);

	return 'ct1.' . (int)$order_id . '.' . (int)$issued . '.' . $mac;

}

// The order a token names and when it was issued, null for anything else. It
// says nothing of the token being right: api_storefront_cart_token_state().
function api_storefront_cart_token_parts($token) {

	if (!is_string($token) || (preg_match('/\Act1\.([1-9][0-9]{0,9})\.([0-9]{1,12})\.[0-9a-f]{64}\z/', $token, $part) !== 1)) {

		return null;

	}

	return array('order_id' => (int)$part[1], 'issued' => (int)$part[2]);

}

// What a token may do with the order it names:
//
//   ok       it opens this cart
//   invalid  not this order's, another application's, no such order, or a
//            cart that belongs to an account now
//   closed   the order was placed, cancelled or is a sale of the counter
//   expired  thirty days after it was issued
//
// Everything a token that is not right could learn is 'invalid'.
function api_storefront_cart_token_state($token, $order, $app_id, $now, $key) {

	$parts = api_storefront_cart_token_parts($token);

	if (((string)$key === '') || ($parts === null) || !is_array($order) || ((int)$order['id'] !== $parts['order_id'])
		|| ((string)$order['reference_code'] === '')
		|| !hash_equals(api_storefront_cart_token($parts['order_id'], (string)$order['reference_code'], $parts['issued'], $app_id, $key), $token)) {

		return 'invalid';

	}

	if (!api_storefront_cart_is_open($order)) {

		return 'closed';

	}

	if ((int)$order['user_id'] > 0) {

		return 'invalid';

	}

	return (((int)$now - $parts['issued']) > api_storefront_cart_lifetime()) ? 'expired' : 'ok';

}

function api_storefront_cart_is_open($order) {

	return is_array($order) && ((string)$order['status'] === 'incomplete') && ((int)$order['order_number'] === 0)
		&& in_array((string)($order['type'] ?? ''), array('', 'online'), true);

}

/* ---------------------------------------------------------------------------
   Whose cart
   --------------------------------------------------------------------------- */

function api_storefront_cart_row($order_id) {

	return ((int)$order_id > 0) ? api_row("SELECT id, reference_code, user_id, contact_id, status, IFNULL(order_number, 0) AS order_number, special_offer_code"
		. (pg_schema_has('orders', 'type') ? ', type' : '')
		. (pg_schema_has('orders', 'market_id') ? ', market_id' : '') . "
		FROM orders WHERE id = '" . (int)$order_id . "'") : null;

}

// The guest's cart the Pinegrap-Cart-Token header opens, null without the
// header. A token that was sent and does not hold is refused, never read as
// no token. $ordered lets one that was right for a cart since closed name it:
// the retry of the call that ordered it is given its recorded answer.
function api_storefront_cart_of_token($ordered = false) {

	$token = trim((string)api_header('Pinegrap-Cart-Token'));

	if ($token === '') {

		return null;

	}

	$app = api_current_app();
	$parts = api_storefront_cart_token_parts($token);
	$order = ($parts === null) ? null : api_storefront_cart_row($parts['order_id']);
	$state = api_storefront_cart_token_state($token, $order, (int)$app['id'], time(), pg_encryption_key_own());

	if (($state === 'closed') && !$ordered) {

		api_storefront_cart_closed($order);

	}

	if ($state === 'expired') {

		api_fail(401, 'cart_token_expired', lang('The cart token has expired. Start a new cart.'));

	}

	if (!in_array($state, array('ok', 'closed'), true)) {

		api_fail(401, 'cart_token_invalid', lang('The cart token is not valid.'));

	}

	return $order;

}

function api_storefront_cart_closed($order) {

	$number = (int)$order['order_number'];

	api_fail(410, 'cart_closed', ($number > 0) ? lang('The cart has already been ordered.') : lang('The cart is no longer open.'),
		null, null, null, ($number > 0) ? array('order_number' => $number) : array());

}

// The customer's open cart: the one the website would open for the account
// (pg_cart_saved_of_account()), else one that waits for its first product.
// One whose payment is left to the store gives way to the cart used since.
function api_storefront_cart_of_customer($user_id) {

	$cart = pg_cart_saved_of_account((int)$user_id);
	$waiting = ($cart !== null) ? api_storefront_cart_waiting($user_id) : array();

	if (($cart !== null) && isset($waiting[(int)$cart['id']])) {

		$cart = api_storefront_cart_since($user_id, $waiting) ?: $cart;

	}

	if ($cart === null) {

		$cart = api_row("SELECT id FROM orders
			WHERE (user_id = '" . (int)$user_id . "') AND (user_id > 0) AND (status = 'incomplete') AND (IFNULL(order_number, 0) = 0)"
			. (pg_schema_has('orders', 'type') ? " AND (type IN ('', 'online'))" : '') . "
				AND (last_modified_timestamp >= '" . (time() - PG_CART_SAVED_LIFETIME) . "')
				AND NOT EXISTS (SELECT 1 FROM order_items WHERE order_items.order_id = orders.id)
			ORDER BY id DESC
			LIMIT 1");

	}

	return $cart ? api_storefront_cart_row((int)$cart['id']) : null;

}

// Whether this call rehearses a change. A read rehearses nothing: X-Dry-Run is
// left alone there, as on every read of the API.
function api_storefront_cart_rehearsed() {

	return !in_array(api_request_method(), array('GET', 'HEAD'), true) && api_dry_run_requested();

}

// The shopper of this call with their cart in order_id, 0 when a customer has
// none ($required answers that 404).
//
// The cart is held for the call, so that two calls on one cart follow each
// other, and is closed while it is being paid for, as it is on the website. A
// guest's cart sent beside a customer token becomes the customer's
// (api_storefront_cart_join()), but not in a rehearsal. $places: the call
// places the order (api_storefront_cart_hold()).
function api_storefront_cart_open($required = true, $places = false) {

	$shopper = api_storefront_shopper();
	$order = api_storefront_cart_of_token();
	$guest = ($order !== null);

	if (!$guest && ($shopper['kind'] !== 'customer')) {

		api_fail(401, 'cart_token_required', lang('Send the cart token in the Pinegrap-Cart-Token header, or a customer token.'));

	}

	if ($shopper['kind'] === 'customer') {

		api_storefront_cart_customer_lock($shopper['user_id']);
		$own = api_storefront_cart_of_customer($shopper['user_id']);

		// A guest's cart without a product gives way to the customer's own.
		if (!$guest || (($own !== null) && !api_storefront_cart_filled($order['id']))) {

			$order = $own;
			$guest = false;

		}

	}

	if ($order === null) {

		if ($required) {

			api_fail_not_found(lang('Cart'));

		}

		return $shopper;

	}

	$order = api_storefront_cart_hold($order, $places, (int)$shopper['user_id']);
	$joined = false;

	if ($guest && ($shopper['kind'] === 'customer') && !api_storefront_cart_rehearsed()) {

		$order = api_storefront_cart_join($order, $shopper);
		$joined = true;

	}

	return array('joined' => $joined, 'order_id' => (int)$order['id'], 'market_id' => (int)($order['market_id'] ?? 0)) + $shopper;

}

function api_storefront_cart_filled($order_id) {

	return (bool)api_value("SELECT id FROM order_items WHERE order_id = '" . (int)$order_id . "' LIMIT 1");

}

// Two first calls of one customer make one cart.
function api_storefront_cart_customer_lock($user_id) {

	api_storefront_cart_lock("SELECT GET_LOCK(CONCAT('pg_sfc_', MD5(CONCAT(DATABASE(), ':', " . (int)$user_id . "))), 10)");

}

function api_storefront_cart_lock($sql) {

	if ((string)api_value($sql) === '0') {

		api_extra_headers('Retry-After', '5');

		api_fail(409, 'cart_busy', lang('Another change of this cart is being made. Try again in a moment.'));

	}

}

// What pg_order_under_payment() does here with a payment it finds taken: it
// leaves the order alone, which stays 'open'. Completing it makes the gift
// cards bought with it, and a call of an application makes none: the payment
// service's own notice completes the order.
function api_storefront_cart_payment_look() {

	return array(
		'complete' => function ($order, $answer, $driver) { return array('status' => 'refused', 'reason' => ''); },
		'log'      => function ($line) {},
		'alert'    => function ($line, $order) { return true; }
	);

}

// Holds the cart until the call ends and reads it again: what was read before
// the wait may have been ordered, or have changed hands, in it.
//
// The call that places the order asks the payment service itself, and an
// earlier payment found taken completes the order, as a second press does on
// the website: the first confirm may have got no answer. Not in a rehearsal,
// and not with a gift card among the lines, which no application makes.
//
// The refusal says what the website says of such a cart: $user_id is the
// customer who asks, 0 for a guest.
function api_storefront_cart_hold($order, $places = false, $user_id = 0) {

	$order_id = (int)$order['id'];

	if ($places) {

		require_once(dirname(__FILE__) . '/resources/storefront_checkout.php');
		$places = !api_storefront_cart_rehearsed() && (api_storefront_checkout_unsupported($order_id) === array());

	}

	api_storefront_cart_lock('SELECT GET_LOCK(' . pg_payment_order_lock_name($order_id) . ', 10)');

	$state = pg_order_under_payment($order_id, $places ? array() : api_storefront_cart_payment_look(), $places);
	$held = api_storefront_cart_row($order_id);

	if (($state === 'taken') || !api_storefront_cart_is_open($held)) {

		api_storefront_cart_closed($held ?: $order);

	}

	if ($state !== 'free') {

		$own = ($user_id > 0) && ($user_id === (int)$held['user_id']);

		api_fail(409, 'cart_being_paid', pg_order_under_payment_sentence($own, api_value("SELECT transaction_id FROM orders WHERE id = '" . $order_id . "'"), time()));

	}

	if (((int)$held['user_id'] !== (int)$order['user_id']) || ((string)$held['reference_code'] !== (string)$order['reference_code'])) {

		api_fail(401, 'cart_token_invalid', lang('The cart token is not valid.'));

	}

	return $held;

}

// Makes a guest's cart the customer's. Its new reference code ends the cart
// token: whoever else holds it no longer reads what is an account's now.
// Asked under api_storefront_cart_hold(), which refused an order being paid.
function api_storefront_cart_join($order, $shopper) {

	api_exec("UPDATE orders SET
			user_id = '" . (int)$shopper['user_id'] . "',
			contact_id = '" . (int)$shopper['contact_id'] . "',
			reference_code = '" . escape(generate_order_reference_code()) . "',
			last_modified_timestamp = UNIX_TIMESTAMP()
		WHERE (id = '" . (int)$order['id'] . "') AND (user_id = 0) AND (status = 'incomplete')");

	return api_storefront_cart_row($order['id']);

}

// Starts an empty cart for the shopper, in the prices of the country's
// market; without a country, or in one of no market, in the shop's own.
function api_storefront_cart_start($shopper, $country = '') {

	$market = ($country !== '') ? pg_market_for_country(pg_market_site_markets(), $country) : null;
	$shopper['order_id'] = 0;
	$shopper['market_id'] = ($market !== null) ? (int)$market['id'] : 0;

	$shopper['order_id'] = pg_storefront_with_cart($shopper, function () use ($country, $market) {

		initialize_order();
		pg_market_choose($country, $market);
		pg_market_cart_sync();

		return (int)$_SESSION['ecommerce']['order_id'];

	});

	api_storefront_cart_hold(api_storefront_cart_row($shopper['order_id']));

	return $shopper;

}

// Runs $callback with the shopper's cart as the session's cart, the shopper
// as the buyer and the cart's own market, and puts back what stood there: MCP
// and POST /batch run a handler inside another request. The shop's cart code
// reads all three there. What it keeps in the session between two pages (a
// refused gift, a notice) lasts for this call.
function pg_storefront_with_cart($shopper, $callback) {

	$had = array_key_exists('ecommerce', $_SESSION);
	$before = $had ? $_SESSION['ecommerce'] : null;
	$contact = ($shopper['contact_id'] > 0)
		? api_row("SELECT member_id, expiration_date FROM contacts WHERE id = '" . (int)$shopper['contact_id'] . "'") : null;
	$expires = $contact ? (string)$contact['expiration_date'] : '';

	$_SESSION['ecommerce'] = ($shopper['order_id'] > 0) ? array('order_id' => (int)$shopper['order_id']) : array();

	// Prices that become the account's are no change of the shop's prices
	// (pg_cart_priced_as()).
	if (!empty($shopper['joined'])) {

		$_SESSION['ecommerce']['priced_as'] = array((int)$shopper['order_id'] => '');

	}

	pg_buyer(array(
		'id'         => (int)$shopper['user_id'],
		'contact_id' => (int)$shopper['contact_id'],
		'member'     => $contact && ((string)$contact['member_id'] !== '') && (($expires === '') || ($expires === '0000-00-00') || ($expires >= date('Y-m-d')))
	));
	pg_market_cart_place((int)($shopper['market_id'] ?? 0));

	try {

		return $callback();

	} finally {

		pg_buyer(false);
		pg_market_cart_place(false);

		if ($had) {

			$_SESSION['ecommerce'] = $before;

		} else {

			unset($_SESSION['ecommerce']);

		}

	}

}

// Counts a change of the cart. Asked before the dry run's stop, and not
// counted by a rehearsal.
function api_storefront_cart_limit($shopper) {

	$subject = 'storefront:cart:' . (($shopper['order_id'] > 0) ? (int)$shopper['order_id'] : 'u' . (int)$shopper['user_id']);

	if (api_storefront_cart_rehearsed() ? (waf_rate_hits($subject, 'sfc', 600) >= api_storefront_cart_writes()) : waf_rate_exceeded($subject, 'sfc', api_storefront_cart_writes(), 600)) {

		api_storefront_too_many(600, lang('Too many changes of this cart. Please wait a few minutes and try again.'));

	}

}

// The counters of codes that opened nothing: subject => scope, limit, seconds.
// By application and address, the website's own limit for a call worth
// guessing at (Site Settings, Sign-in, Forms and Checkout); by the application
// alone, since the address is its own word. Neither is the cart's: a new cart
// begins no new count. An application that may make more calls serves more
// shoppers.
function api_storefront_coupon_limits() {

	$app = api_current_app();

	return array(
		api_storefront_address_subject()      => array('sfg', max(1, (int)waf_setting('waf_rate_limit_sensitive', 30)), 60),
		'storefront:codes:' . (int)$app['id'] => array('sfg', max(600, 5 * (int)($app['rate_limit_per_min'] ?? 0)), 3600)
	);

}

// Asked before a code is looked at, so that the answer past the limit says
// nothing of it.
function api_storefront_coupon_guard() {

	foreach (api_storefront_coupon_limits() as $subject => $limit) {

		if (waf_rate_hits($subject, $limit[0], $limit[2]) >= $limit[1]) {

			api_storefront_coupon_refused($limit[2]);

		}

	}

}

// Counts a code that opened nothing, in a rehearsal too: it says as much of
// the code as the real call.
function api_storefront_coupon_failed() {

	$over = 0;

	foreach (api_storefront_coupon_limits() as $subject => $limit) {

		if (waf_rate_record($subject, $limit[0], $limit[2]) > $limit[1]) {

			$over = $limit[2];

		}

	}

	if ($over > 0) {

		api_storefront_coupon_refused($over);

	}

}

function api_storefront_coupon_refused($seconds) {

	api_storefront_too_many($seconds, lang('Too many codes were tried. Please wait a while and try again.'));

}

/* ---------------------------------------------------------------------------
   The cart as it stands now
   --------------------------------------------------------------------------- */

// The site's sentences are HTML. What stands on a line of its own there is
// parted by a space here.
function api_storefront_plain($html) {

	$html = preg_replace('~(?:\s*</?(?:br|p|div|ul|ol|li|h[1-6]|table|tr|td|th)\b[^>]*>\s*)+~i', ' ', (string)$html);

	return trim(html_entity_decode(strip_tags((string)$html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

}

function api_storefront_cart_message($type, $code, $html, $path = null) {

	return array('type' => $type, 'code' => $code, 'message' => api_storefront_plain($html), 'path' => $path);

}

// Gives a recurring line the schedule the cart page gives it: the product's
// own, unless the shopper chose one. It decides whether the line is charged
// today, and no subscription is made of a line without it. The website refuses
// a start date that has passed and has the shopper choose again; no call takes
// one here, so it moves to the product's own day; left alone it would be
// charged today whatever the product says.
function api_storefront_cart_schedules($order_id) {

	pg_widget_load('cart');

	foreach (api_rows("SELECT
			order_items.id,
			order_items.recurring_payment_period,
			order_items.recurring_start_date,
			products.recurring,
			products.recurring_schedule_editable_by_customer,
			products.payment_period,
			products.number_of_payments AS product_number_of_payments,
			products.start AS recurring_start_days
		FROM order_items
		INNER JOIN products ON products.id = order_items.product_id
		WHERE (order_items.order_id = '" . (int)$order_id . "') AND (products.recurring = 1)" . pg_order_item_active_sql('order_items')) as $line) {

		$today = date('Y-m-d');
		$start = (string)$line['recurring_start_date'];
		$schedule = _pg_cart_recurring_defaults($line);

		if (_pg_cart_recurring_needs_defaults($line, $today)) {

			api_exec("UPDATE order_items
				SET recurring_payment_period = '" . escape($schedule['period']) . "',
					recurring_number_of_payments = '" . $schedule['payments'] . "',
					recurring_start_date = '" . escape($schedule['start_date']) . "'
				WHERE id = '" . (int)$line['id'] . "'");

		} elseif (($start !== '') && ($start !== '0000-00-00') && ($start < $today)) {

			api_exec("UPDATE order_items SET recurring_start_date = '" . escape($schedule['start_date']) . "' WHERE id = '" . (int)$line['id'] . "'");

		}

	}

}

// The lines on pre-order as messages, with the note the cart page writes beside
// them. $rows: id, name, preorder_label. Pure.
function api_storefront_cart_preorder_messages($rows) {

	$messages = array();

	foreach ($rows as $row) {

		if ((string)$row['preorder_label'] !== '') {

			$messages[] = api_storefront_cart_message('info', 'preorder', h($row['name'] . ': ' . $row['preorder_label']), 'lines.' . (int)$row['id']);

		}

	}

	return $messages;

}

// The lines whose several pieces add their days up for one account, in the
// words of the cart page. $lines: pg_order_access_quantity_lines(). Pure but
// for lang() and the site's number format.
function api_storefront_cart_access_messages($lines) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_sale.php');

	$messages = array();

	foreach ($lines as $line) {

		foreach (pg_order_access_quantity_rows(array($line)) as $row) {

			$messages[] = api_storefront_cart_message('info', 'access_adds_up', h(pg_order_access_quantity_text($row)), 'lines.' . (int)$line['id']);

		}

	}

	return $messages;

}

// The active lines of a cart with their pre-order note.
function api_storefront_cart_preorder_lines($order_id) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

	$rows = api_rows("SELECT order_items.id, order_items.product_id, order_items.product_name, " . pg_order_line_title_sql() . " AS short_description
		FROM order_items
		LEFT JOIN products ON products.id = order_items.product_id
		WHERE (order_items.order_id = '" . (int)$order_id . "')" . pg_order_item_active_sql('order_items') . "
		ORDER BY order_items.id");

	foreach ($rows as $key => $row) {

		$rows[$key]['name'] = pg_tr_data_text(pg_product_store_name($row['short_description'], $row['product_name']));

	}

	return pg_preorder_label_rows($rows, 'product_id');

}

// Brings the cart up to date with the steps of the cart page, in their order,
// and gives what the page would tell the shopper as messages. Under
// pg_storefront_with_cart().
function api_storefront_cart_refresh($order_id) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_ended_notices.php');
	require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');

	// The prices written below are the buyer's own: never on a cart that is
	// not theirs.
	$order = api_storefront_cart_row($order_id);

	if (($order === null) || ((int)$order['user_id'] !== pg_buyer()['id'])) {

		api_fail_server();

	}

	$messages = array();

	pg_stock_hold_release_left($order_id);
	update_order_item_prices();
	pg_cart_take_ended_gift_cards($order_id);

	// Taken here one by one, each with its own code; check_quantity() would
	// put them all into one list.
	foreach (pg_cart_price_changes_take($order_id) as $line_id => $change) {

		foreach (pg_cart_price_change_sentences($order_id, array($change)) as $notice) {

			$messages[] = api_storefront_cart_message('warning', 'price_changed', $notice, 'lines.' . (int)$line_id);

		}

	}

	foreach (pg_cart_ended_notices($order_id) as $notice) {

		$messages[] = api_storefront_cart_message('warning', 'offer_ended', $notice);

	}

	foreach (pg_cart_gone_line_notices($order_id) as $notice) {

		$messages[] = api_storefront_cart_message('warning', 'line_removed', $notice);

	}

	foreach (pg_cart_unshipped_line_notices($order_id) as $notice) {

		$messages[] = api_storefront_cart_message('info', 'line_not_shipped', $notice);

	}

	foreach (array('check_quantity' => 'quantity_changed', 'check_inventory' => 'out_of_stock', 'check_reservations' => 'reservation_changed') as $check => $code) {

		$form = new liveform('storefront_' . $check);
		$check($form);

		foreach (array_merge($form->get_errors(), $form->get_notices()) as $notice) {

			$messages[] = api_storefront_cart_message('warning', $code, $notice);

		}

		$form->remove_form();

	}

	api_storefront_cart_schedules($order_id);
	update_order_item_prices();
	apply_offers_to_cart();

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_sale.php');

	return array_merge(
		$messages,
		api_storefront_cart_preorder_messages(api_storefront_cart_preorder_lines($order_id)),
		api_storefront_cart_access_messages(pg_order_access_quantity_lines($order_id)));

}
