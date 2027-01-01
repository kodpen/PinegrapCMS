<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The cart over the storefront API: start, read, lines, coupon. Whose cart it
 * is comes from the cart token or the customer token (storefront_cart.php).
 * What the website refuses and what a cart comes to are asked of the
 * functions its pages ask.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(dirname(__FILE__)) . '/storefront_cart.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_cart.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php');

/* ----- The answer --------------------------------------------------------- */

function api_storefront_cart_schema() {

	return array(
		'id'                    => 'integer',
		'cart_token'            => 'string?',
		'cart_token_expires_at' => 'datetime?',
		'cart_token_expires_at_unix' => 'integer?',
		'currency'              => 'string',
		'lines' => array(array(
			'id'              => 'integer',
			'product_id'      => 'integer?',
			'sku'             => 'string',
			'name'            => 'string',
			'quantity'        => 'integer',
			'unit_price'      => 'integer',
			'unit_price_per_base' => 'integer?',
			'total'           => 'integer',
			'tax'             => 'integer',
			'added_by_offer'  => 'boolean',
			'saved_for_later' => 'boolean',
			'recipient_id'    => 'integer?'
		)),
		'recipients' => array(array(
			'id'      => 'integer',
			'name'    => 'string',
			'address' => array(
				'first_name' => 'string',
				'last_name'  => 'string',
				'company'    => 'string',
				'line_1'     => 'string',
				'line_2'     => 'string',
				'city'       => 'string',
				'state'      => 'string',
				'zip'        => 'string',
				'country'    => 'string',
				'phone'      => 'string'
			),
			'shipping_method_id'   => 'integer?',
			'shipping_method_name' => 'string?',
			'shipping'             => 'integer?',
			'arrival_date_id'      => 'integer?',
			'arrival_date'         => 'date?'
		)),
		'coupon' => 'string?',
		'offers' => array(array('id' => 'integer', 'name' => 'string')),
		'totals' => array(
			'subtotal'      => 'integer',
			'discount'      => 'integer',
			'tax'           => 'integer',
			'tax_included'  => 'boolean',
			'tax_estimated' => 'boolean',
			'shipping'      => 'integer',
			'total'         => 'integer'
		),
		'messages' => array(array('type' => 'string', 'code' => 'string', 'message' => 'string', 'path' => 'string?')),
		'waiting_payments' => array(array(
			'message'      => 'string',
			'sent_at'      => 'datetime',
			'sent_at_unix' => 'integer',
			'amount'       => 'integer?',
			'currency'     => 'string',
			'lines'        => array(array('name' => 'string', 'quantity' => 'integer'))
		))
	);

}

// One line as the answer tells it; $tax is the line's part of the cart's tax
// before an order discount. $contents is pg_unit_price_products() of the
// cart's products and $step the smallest unit of its currency: the price of
// one kilo, litre, metre or piece at the price the line pays. Pure.
function api_storefront_cart_line_present($row, $tax, $contents, $step) {

	return array(
		'id'              => (int)$row['id'],
		'product_id'      => ((int)$row['product_id'] > 0) ? (int)$row['product_id'] : null,
		'sku'             => (string)$row['product_name'],
		'name'            => (string)$row['name'],
		'quantity'        => (int)$row['quantity'],
		'unit_price'      => api_money($row['price']),
		'unit_price_per_base' => pg_unit_price((int)$row['price'], $contents[(int)$row['product_id']] ?? array(), $step),
		'total'           => api_money((int)$row['price'] * (int)$row['quantity']),
		'tax'             => api_money($tax),
		'added_by_offer'  => ((int)$row['added_by_offer'] === 1),
		'saved_for_later' => ((int)$row['saved_for_later'] === 1),
		'recipient_id'    => ((int)$row['ship_to_id'] > 0) ? (int)$row['ship_to_id'] : null
	);

}

// A day as Y-m-d, null for none and for one "as soon as possible". Pure.
function api_storefront_cart_day($day) {

	return in_array((string)$day, array('', '0000-00-00'), true) ? null : (string)$day;

}

// One recipient; $cost is what they are charged (pg_order_shipping_costs()),
// told once a method is chosen. Pure.
function api_storefront_cart_recipient_present($row, $cost) {

	$chosen = ((int)$row['complete'] === 1) && ((int)$row['shipping_method_id'] > 0);

	return array(
		'id'      => (int)$row['id'],
		'name'    => (string)$row['ship_to_name'],
		'address' => array(
			'first_name' => (string)$row['first_name'],
			'last_name'  => (string)$row['last_name'],
			'company'    => (string)$row['company'],
			'line_1'     => (string)$row['address_1'],
			'line_2'     => (string)$row['address_2'],
			'city'       => (string)$row['city'],
			'state'      => (string)$row['state'],
			'zip'        => (string)$row['zip_code'],
			'country'    => (string)$row['country'],
			'phone'      => (string)$row['phone_number']
		),
		'shipping_method_id'   => $chosen ? (int)$row['shipping_method_id'] : null,
		'shipping_method_name' => $chosen ? (string)pg_tr_data_text((string)$row['method_name']) : null,
		'shipping'             => $chosen ? api_money($cost) : null,
		'arrival_date_id'      => ((int)$row['arrival_date_id'] > 0) ? (int)$row['arrival_date_id'] : null,
		'arrival_date'         => api_storefront_cart_day($row['arrival_date'])
	);

}

// The cart as api_storefront_cart_refresh() left it. Under
// pg_storefront_with_cart().
function api_storefront_cart_present($order_id, $messages) {

	$order_id = (int)$order_id;
	$totals = pg_cart_totals($order_id);
	$market = pg_market_cart($order_id);
	$order = api_storefront_cart_row($order_id);
	$lines = array();
	$recipients = array();
	$offers = array();
	$currency = (($market !== null) && ($market['code'] !== '')) ? $market['code'] : BASE_CURRENCY_CODE;

	$rows = api_rows("SELECT order_items.id, order_items.product_id, order_items.product_name, order_items.quantity, order_items.price,
			order_items.added_by_offer, order_items.ship_to_id, " . pg_order_line_title_sql() . " AS short_description,
			" . (pg_schema_has('order_items', 'saved_for_later') ? 'order_items.saved_for_later' : '0') . " AS saved_for_later
		FROM order_items
		LEFT JOIN products ON products.id = order_items.product_id
		WHERE order_items.order_id = '" . $order_id . "'
		ORDER BY order_items.id");
	$contents = pg_unit_price_products(array_column($rows, 'product_id'));
	$step = pg_currency_minor_step($currency);

	foreach ($rows as $row) {

		$row['name'] = pg_tr_data_text(pg_product_store_name($row['short_description'], $row['product_name']));
		$lines[] = api_storefront_cart_line_present($row, $totals['line_taxes'][(int)$row['id']]['tax'] ?? 0, $contents, $step);

	}

	$costs = pg_order_shipping_costs($order_id);

	foreach (api_rows("SELECT ship_tos.*, shipping_methods.name AS method_name
		FROM ship_tos
		LEFT JOIN shipping_methods ON shipping_methods.id = ship_tos.shipping_method_id
		WHERE (ship_tos.order_id = '" . $order_id . "')" . pg_ship_to_active_sql() . "
		ORDER BY ship_tos.id") as $row) {

		$recipients[] = api_storefront_cart_recipient_present($row, $costs[(int)$row['id']]['cost'] ?? $row['shipping_cost']);

	}

	$offer_ids = array_map('intval', array_column(pg_order_used_offers($order_id), 'id'));

	foreach ($offer_ids ? api_rows("SELECT id, code, description FROM offers WHERE id IN (" . implode(', ', $offer_ids) . ") ORDER BY id") : array() as $row) {

		$offers[] = array('id' => (int)$row['id'], 'name' => (string)pg_tr_data_text(pg_offer_public_label($row)));

	}

	return array(
		'id'                    => $order_id,
		'cart_token'            => null,
		'cart_token_expires_at' => null,
		'cart_token_expires_at_unix' => null,
		'currency'              => $currency,
		'lines'                 => $lines,
		'recipients'            => $recipients,
		'coupon'                => (trim((string)$order['special_offer_code']) !== '') ? (string)$order['special_offer_code'] : null,
		'offers'                => $offers,
		'totals' => array(
			'subtotal'      => api_money($totals['subtotal']),
			'discount'      => api_money($totals['discount']),
			'tax'           => api_money($totals['tax']),
			'tax_included'  => $totals['tax_included'],
			'tax_estimated' => $totals['tax_estimated'],
			'shipping'      => api_money($totals['shipping']),
			'total'         => api_money($totals['total'])
		),
		'messages' => $messages
	);

}

// Refreshes the cart and answers it. Under pg_storefront_with_cart().
function api_storefront_cart_answer($order_id, $messages = array(), $status = 200, $more = array()) {

	$told = api_storefront_cart_refresh($order_id);

	api_ok($more + api_storefront_cart_present($order_id, array_merge($messages, $told))
		+ array('waiting_payments' => api_storefront_cart_waiting_payments(pg_buyer()['id'])), $status);

}

/* ----- The cart ----------------------------------------------------------- */

// The guest's token for a cart, as the answer that starts it tells it.
function api_storefront_cart_token_fields($order_id, $issued) {

	$app = api_current_app();
	$order = api_storefront_cart_row($order_id);
	$expires = (int)$issued + api_storefront_cart_lifetime();

	return array(
		'cart_token' => api_storefront_cart_token($order_id, (string)$order['reference_code'], $issued, (int)$app['id'], pg_encryption_key_own()),
		'cart_token_expires_at'      => api_time($expires),
		'cart_token_expires_at_unix' => $expires
	);

}

// The 'idempotency_restore' function of the start: a retry gets the token the
// record leaves out, while the cart is still the guest's.
function api_storefront_cart_restore($stored) {

	if (!is_array($stored) || empty($stored['id']) || empty($stored['cart_token_expires_at_unix'])) {

		return $stored;

	}

	$order = api_storefront_cart_row($stored['id']);

	if (!api_storefront_cart_is_open($order) || ((int)$order['user_id'] > 0) || (pg_encryption_key_own() === '')) {

		return $stored;

	}

	return array_merge($stored, api_storefront_cart_token_fields($stored['id'], (int)$stored['cart_token_expires_at_unix'] - api_storefront_cart_lifetime()));

}

// POST /storefront/cart
function api_storefront_cart_create($params) {

	// The token is signed with a key of the site's own.
	if (pg_encryption_key_own() === '') {

		api_fail(503, 'service_unavailable', lang('The cart is not ready on this site yet. System Status says what is missing.'));

	}

	$country = isset($params['country']) ? strtoupper(trim((string)$params['country'])) : '';

	if (($country !== '') && (preg_match('/\A[A-Z]{2}\z/', $country) !== 1)) {

		api_fail_validation(lang('The country is a code of two letters.'), 'country');

	}

	$shopper = api_storefront_shopper();
	$named = trim((string)api_header('Pinegrap-Cart-Token')) !== '';

	if (!api_storefront_cart_starts_beside($shopper) && ($named || ($shopper['kind'] === 'customer'))) {

		$shopper = api_storefront_cart_open(false);

	}

	$status = 200;
	$more = array();

	if ($shopper['order_id'] === 0) {

		$shopper = api_storefront_cart_start($shopper, $country);
		$status = 201;

		if ($shopper['kind'] !== 'customer') {

			$more = api_storefront_cart_token_fields($shopper['order_id'], time());

		}

	}

	pg_storefront_with_cart($shopper, function () use ($shopper, $status, $more) {

		api_storefront_cart_answer($shopper['order_id'], array(), $status, $more);

	});

}

// GET /storefront/cart
function api_storefront_cart_get($params) {

	$shopper = api_storefront_cart_open();

	pg_storefront_with_cart($shopper, function () use ($shopper) {

		api_storefront_cart_answer($shopper['order_id']);

	});

}

// Runs a change of the cart: $work gets the order's id, 0 only in a rehearsal
// of a customer's first line, and calls api_dry_run_stop() itself.
function api_storefront_cart_change($work, $starts = false) {

	$shopper = api_storefront_cart_open(!$starts);
	api_storefront_cart_limit($shopper);

	if (($shopper['order_id'] === 0) && !api_dry_run_requested()) {

		$shopper = api_storefront_cart_start($shopper);

	}

	pg_storefront_with_cart($shopper, function () use ($shopper, $work) {

		$messages = $work($shopper['order_id']);
		pg_cart_saved_touch($shopper['order_id']);

		api_storefront_cart_answer($shopper['order_id'], is_array($messages) ? $messages : array());

	});

}

/* ----- Lines -------------------------------------------------------------- */

// The units of a product the cart holds, without a gift of an offer.
function api_storefront_cart_units($order_id, $product_id) {

	return (int)api_value("SELECT SUM(quantity) FROM order_items
		WHERE (order_id = '" . (int)$order_id . "') AND (product_id = '" . (int)$product_id . "') AND (added_by_offer = 0)" . pg_order_item_active_sql());

}

// The refusal of pg_add_to_cart_refusal() as an answer; none, no answer.
function api_storefront_cart_refuse($check) {

	$message = api_storefront_plain($check['message']);

	if ($check['code'] === '') {

		return;

	}

	if ($check['code'] === 'closed') {

		api_fail_not_found(lang('Product'));

	}

	if ($check['code'] === 'amount') {

		api_storefront_cart_unsupported($check['product']);

	}

	if (in_array($check['code'], array('unavailable', 'short'), true)) {

		api_fail(409, 'out_of_stock', $message, 'quantity', null, null, array('available' => max(0, (int)$check['product']['inventory_quantity'])));

	}

	api_fail(409, 'quantity_refused', $message, 'quantity');

}

function api_storefront_cart_unsupported($product) {

	api_fail(422, 'unsupported_cart', lang(array(
		'string' => '{var:1} asks for details this API does not take. It can be bought on the website.',
		'vars'   => array(pg_product_store_name($product['short_description'], $product['name']))
	)), 'product_id');

}

// Whether a set holds a part whose own form asks something.
function api_storefront_cart_parts_ask($product_id) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');

	if (!pg_bundles_ready() || !pg_form_data_part_ready()) {

		return false;

	}

	list($joins, $where) = pg_bundle_part_asks_sql();

	return (bool)api_value("SELECT product_bundle_items.id FROM product_bundle_items " . $joins . "
		WHERE (product_bundle_items.bundle_id = '" . (int)$product_id . "') AND " . $where . "
		LIMIT 1");

}

// Whether a product asks the shopper for more than a quantity: a gift card
// its recipient, a product form its answers, a set what its parts ask.
function api_storefront_cart_asks_details($product_id) {

	return api_storefront_cart_parts_ask($product_id) || (bool)api_value("SELECT products.id FROM products
		WHERE (products.id = '" . (int)$product_id . "')
			AND ((products.gift_card = 1) OR ((products.form = 1) AND EXISTS (
				SELECT 1 FROM form_fields WHERE (form_fields.product_id = products.id) AND (form_fields.form_type = 'product'))))");

}

function api_storefront_cart_sale_held() {

	if (pg_base_move_sale_held()) {

		api_fail(409, 'sales_held', api_storefront_plain(pg_base_move_sale_text()));

	}

}

// POST /storefront/cart/lines
function api_storefront_cart_line_add($params) {

	$product_id = (int)$params['product_id'];
	$quantity = isset($params['quantity']) ? (int)$params['quantity'] : 1;

	api_storefront_cart_change(function ($order_id) use ($product_id, $quantity) {

		api_storefront_cart_sale_held();

		require_once(PG_FUNCTIONS_DIR . '/add_to_cart.php');

		$check = pg_add_to_cart_refusal($product_id, $quantity, api_storefront_cart_units($order_id, $product_id));
		$product = $check['product'];

		// What is off sale and what only closed pages list are not told apart
		// from what does not exist.
		if (($product === null) || ($check['code'] === 'closed')) {

			api_fail_not_found(lang('Product'));

		}

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_only.php');

		$ticket = pg_event_ticket_only_refusal($product_id, pg_product_store_name($product['short_description'], $product['name']));

		if ($ticket !== '') {

			api_fail(422, 'unsupported_cart', $ticket, 'product_id');

		}

		if (api_storefront_cart_asks_details($product_id)) {

			api_storefront_cart_unsupported($product);

		}

		api_storefront_cart_refuse($check);
		api_dry_run_stop('created', 'cart_line', array('product_id' => $product_id, 'quantity' => $quantity));

		// A donation is one unit of an amount (add_to_cart()).
		$donation = ((string)$product['selection_type'] === 'donation');

		if ($donation) {

			pg_market_cart_sync();

		}

		$line_id = $donation
			? add_order_item($product_id, 1, pg_market_cart_price($product['price'], $product_id) * $quantity, 'myself', '')
			: add_order_item($product_id, $quantity, 0, 'myself', '');
		$refusal = pg_line_quantity_refusal_take();

		if ($refusal !== '') {

			api_fail(409, 'quantity_refused', $refusal, 'quantity');

		}

		if (!$line_id) {

			api_fail_not_found(lang('Product'));

		}

	}, true);

}

// A line of this cart, or the 404 of one that is not in it. An offer's gift
// is refused: the cart puts it back while the offer runs, and the shopper's
// refusal of it is remembered by a visit alone.
function api_storefront_cart_line($order_id, $line_id) {

	$line = api_row("SELECT order_items.id, order_items.product_id, order_items.quantity, order_items.added_by_offer, order_items.ship_to_id,
			ship_tos.complete, products.selection_type, order_items.product_name AS name, " . pg_order_line_title_sql() . " AS short_description
		FROM order_items
		LEFT JOIN ship_tos ON ship_tos.id = order_items.ship_to_id
		LEFT JOIN products ON products.id = order_items.product_id
		WHERE (order_items.id = '" . (int)$line_id . "') AND (order_items.order_id = '" . (int)$order_id . "')");

	if ($line === null) {

		api_fail_not_found(lang('Cart line'));

	}

	if ((int)$line['added_by_offer'] === 1) {

		api_fail(409, 'offer_gift', lang('An offer put this line in the cart. It goes when the offer no longer applies.'));

	}

	return $line;

}

// POST /storefront/cart/lines/{id}
function api_storefront_cart_line_update($params) {

	$line_id = (int)$params['id'];
	$quantity = (int)$params['quantity'];

	api_storefront_cart_change(function ($order_id) use ($line_id, $quantity) {

		$line = api_storefront_cart_line($order_id, $line_id);
		$before = (int)$line['quantity'];

		if ((string)$line['selection_type'] === 'donation') {

			api_storefront_cart_unsupported($line);

		}

		$refusal = pg_order_item_quantity_refusal($line_id, $quantity, 'cart');

		if ($refusal !== '') {

			api_fail(409, 'quantity_refused', $refusal, 'quantity');

		}

		// Only a raise is held against the stock and the limits, as an add of
		// the units it brings: a line may always be lowered.
		if ($quantity > $before) {

			api_storefront_cart_sale_held();
			require_once(PG_FUNCTIONS_DIR . '/add_to_cart.php');
			api_storefront_cart_refuse(pg_add_to_cart_refusal($line['product_id'], $quantity - $before, api_storefront_cart_units($order_id, $line['product_id'])));

		}

		api_dry_run_stop('updated', 'cart_line', array('id' => $line_id, 'quantity' => $quantity));

		pg_cart_line_quantity_write($order_id, $line_id, $quantity, $before);

		if (($quantity !== $before) && ((int)$line['ship_to_id'] > 0) && ((int)$line['complete'] === 1)) {

			require_once(PG_FUNCTIONS_DIR . '/shipping.php');
			pg_shipping_costs_update(array((int)$line['ship_to_id']));

		}

	});

}

// POST /storefront/cart/lines/{id}/delete
function api_storefront_cart_line_delete($params) {

	$line_id = (int)$params['id'];

	api_storefront_cart_change(function ($order_id) use ($line_id) {

		api_storefront_cart_line($order_id, $line_id);
		api_dry_run_stop('deleted', 'cart_line', array('id' => $line_id));

		pg_cart_remove_line($line_id);

	});

}

/* ----- Coupon ------------------------------------------------------------- */

// POST /storefront/cart/coupon
function api_storefront_cart_coupon($params) {

	$code = trim((string)$params['code']);

	api_storefront_cart_change(function ($order_id) use ($code) {

		api_storefront_coupon_guard();

		if (($code === '') || !pg_special_offer_code_running($code)) {

			api_storefront_coupon_failed();

			api_fail(409, 'coupon_invalid', lang(array('string' => 'The coupon "{var:1}" is invalid or expired.', 'vars' => array($code))), 'code');

		}

		api_dry_run_stop('updated', 'cart', array('coupon' => $code));

		api_exec("UPDATE orders SET special_offer_code = '" . escape($code) . "' WHERE id = '" . (int)$order_id . "'");
		update_order_item_prices();
		apply_offers_to_cart();

		// A code whose conditions the cart does not meet yet stays on it.
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_offer_code.php');
		$waits = pg_cart_offer_code_not_met($order_id, $code);

		return ($waits !== '') ? array(api_storefront_cart_message('info', 'coupon_not_met', $waits, 'coupon')) : array();

	});

}

// POST /storefront/cart/coupon/delete
function api_storefront_cart_coupon_delete($params) {

	api_storefront_cart_change(function ($order_id) {

		api_dry_run_stop('deleted', 'coupon');
		api_exec("UPDATE orders SET special_offer_code = '' WHERE id = '" . (int)$order_id . "'");

	});

}
