<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The checkout of a cart over the storefront API: who buys it, where the bill
 * goes, what is still missing and what will be charged. It is the cart's own order, opened by what
 * opens the cart (storefront_cart.php); one that has an e-mail address has
 * been started. Recipients, their methods and dates stay with the calls of
 * the cart (storefront_cart_shipping.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(__FILE__) . '/storefront_cart_shipping.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_billing.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_gift_cards.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_number.php');

/* ----- The answer --------------------------------------------------------- */

function api_storefront_checkout_schema() {

	$cart = api_storefront_cart_schema();

	return array(
		'id'        => 'integer',
		'currency'  => 'string',
		'email'     => 'string',
		'billing'   => $cart['recipients'][0]['address'],
		'po_number' => 'string?',
		'tax_number' => 'string?',
		'tax_office' => 'string?',
		'tax_exempt' => 'boolean',
		'vat_id'     => 'string?',
		'note'      => 'string?',
		'recipients'    => $cart['recipients'],
		'arrival_dates' => array(array(
			'id'           => 'integer',
			'code'         => 'string',
			'name'         => 'string',
			'description'  => 'string',
			'arrival_date' => 'date?',
			'custom'       => 'boolean',
			'latest'       => 'date?'
		)),
		'cart_totals' => $cart['totals'],
		'totals'      => 'StorefrontCheckoutTotals?',
		'payment_required' => 'boolean?',
		'store_credit'     => array('available' => 'integer', 'used' => 'boolean'),
		'missing'     => array(array('field' => 'string', 'recipient_id' => 'integer?', 'line_id' => 'integer?', 'message' => 'string')),
		'messages'    => $cart['messages']
	);

}

function api_storefront_checkout_totals_schema() {

	return array(
		'subtotal'        => 'integer',
		'discount'        => 'integer',
		'tax'             => 'integer',
		'tax_included'    => 'boolean',
		'shipping'        => 'integer',
		'gift_card'       => 'integer',
		'total'           => 'integer',
		'card_surcharge'  => 'integer',
		'total_with_card' => 'integer'
	);

}

// pg_express_order_live_totals() by the names of the API. Pure.
function api_storefront_checkout_totals_present($totals, $included) {

	return array(
		'subtotal'        => api_money($totals['subtotal']),
		'discount'        => api_money($totals['discount']),
		'tax'             => api_money($totals['tax']),
		'tax_included'    => (bool)$included,
		'shipping'        => api_money($totals['shipping']),
		'gift_card'       => api_money($totals['gift_card_discount']),
		'total'           => api_money($totals['total']),
		'card_surcharge'  => api_money($totals['surcharge']),
		'total_with_card' => api_money($totals['total_with_surcharge'])
	);

}

// Takes the order's tax on the addresses it has, as the express order page
// does before it draws its totals, and gives what the shopper is told. What an
// exemption stands on is asked again first, as submit_order() does before the
// payment: a VAT id confirmed on an earlier day, else the certificate. A
// rehearsal does not ask the EU's service.
function api_storefront_checkout_tax($order_id, $order) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_exemption_box.php');

	$ship_tos = api_rows("SELECT id, country, state FROM ship_tos WHERE (order_id = '" . (int)$order_id . "')" . pg_ship_to_active_sql() . " ORDER BY id");
	$billing = array('billing_country' => (string)$order['billing_country'], 'billing_state' => (string)$order['billing_state']);
	$told = array();
	$notice = api_dry_run_requested() ? '' : (string)pg_vat_order_recheck($order_id);

	if ($notice !== '') {

		$told[] = api_storefront_cart_message('warning', 'vat_id', h($notice), 'vat_id');

	} elseif (($notice = (string)pg_checkout_exempt_settle($order_id)) !== '') {

		$told[] = api_storefront_cart_message('warning', 'tax_exempt', h($notice), 'tax_exempt');

	}

	pg_checkout_exempt_open($order_id, pg_express_order_tax_addresses($ship_tos, $billing, ''));
	pg_express_order_tax_pass($order_id, $ship_tos, $billing, '');

	return $told;

}

// One of pg_arrival_dates_offered(); latest is the last day a custom one
// takes. Pure.
function api_storefront_checkout_arrival_date_present($row) {

	return array(
		'id'           => (int)$row['id'],
		'code'         => (string)$row['code'],
		'name'         => (string)pg_tr_data_text((string)$row['name']),
		'description'  => api_storefront_plain(pg_tr_data_text((string)$row['description'])),
		'arrival_date' => ((int)$row['custom'] === 1) ? null : api_storefront_cart_day($row['arrival_date']),
		'custom'       => ((int)$row['custom'] === 1),
		'latest'       => ((int)$row['custom'] === 1) ? api_storefront_cart_day($row['custom_maximum_arrival_date']) : null
	);

}

// The columns of the billing address by the name of the API.
function api_storefront_checkout_columns() {

	$columns = array();

	foreach (api_storefront_cart_address_fields() as $name => $column) {

		$columns[$name] = 'billing_' . $column;

	}

	return $columns;

}

// What the website's checkout would still ask of the cart, each with the name
// it is sent by. $recipients as the cart's answer tells them, $forms as
// pg_product_form_cart_missing() does. $asked: the billing columns the site's
// Order Preview asks (pg_order_preview_billing_asked()), empty where a page of
// the site takes them all. Pure.
function api_storefront_checkout_missing($order, $needs, $recipients, $offered, $filled, $today, $forms = array(), $asked = array()) {

	$missing = array();
	$names = array('billing_email_address' => 'email') + array_flip(api_storefront_checkout_columns());

	if (!$filled) {

		$missing[] = array('field' => 'lines', 'recipient_id' => null, 'message' => lang('The cart is empty.'));

	}

	$billing = pg_order_billing_missing($order, $needs);

	foreach ($asked ? array_intersect_key($billing, array_flip($asked)) : $billing as $column => $message) {

		$missing[] = array('field' => $names[$column], 'recipient_id' => null, 'message' => $message);

	}

	foreach ($recipients as $recipient) {

		if ($recipient['shipping_method_id'] === null) {

			$missing[] = array('field' => 'shipping_method_id', 'recipient_id' => $recipient['id'], 'message' => lang('Please select a shipping method.'));

		}

		// A date that is no longer offered, or whose day is over, is asked again.
		if (!empty($offered) && (!isset($offered[(int)$recipient['arrival_date_id']]) || pg_arrival_date_passed((string)$recipient['arrival_date'], $today))) {

			$missing[] = array('field' => 'arrival_date_id', 'recipient_id' => $recipient['id'], 'message' => lang('Requested Arrival Date is required.'));

		}

	}

	foreach ($missing as $key => $row) {

		$missing[$key] = array('field' => $row['field'], 'recipient_id' => $row['recipient_id'], 'line_id' => null, 'message' => $row['message']);

	}

	// A field once a line, however many pieces leave it empty.
	$told = array();

	foreach ($forms as $form) {

		$line_id = (preg_match('/\Aorder_item_([0-9]+)_/', $form['name'], $part) === 1) ? (int)$part[1] : null;

		if (!isset($told[$line_id . ':' . $form['label']])) {

			$told[$line_id . ':' . $form['label']] = true;
			$missing[] = array('field' => 'form', 'recipient_id' => null, 'line_id' => $line_id,
				'message' => api_storefront_plain(lang(array('string' => '{var:1} is required.', 'vars' => h($form['label'])))));

		}

	}

	return $missing;

}

// Whether the cart holds a line that is bought now.
function api_storefront_checkout_filled($order_id) {

	return (bool)api_value("SELECT id FROM order_items WHERE (order_id = '" . (int)$order_id . "')" . pg_order_item_active_sql() . " LIMIT 1");

}

function api_storefront_checkout_row($order_id) {

	return api_row("SELECT id, " . implode(', ', pg_order_billing_columns()) . ", po_number, notes, tax_exempt FROM orders WHERE id = '" . (int)$order_id . "'");

}

// The lines the website put in the cart and this API cannot sell, as messages:
// a gift card, whose recipient no call takes. A product form answered on the
// website stands in nobody's way; one that is not is told by missing.
function api_storefront_checkout_unsupported($order_id) {

	$messages = array();

	foreach (api_rows("SELECT id, product_id, product_name FROM order_items WHERE (order_id = '" . (int)$order_id . "')" . pg_order_item_active_sql() . " ORDER BY id") as $line) {

		if (api_storefront_checkout_gift_card($line['product_id'])) {

			$messages[] = api_storefront_cart_message('error', 'unsupported_cart', lang(array(
				'string' => '{var:1} asks for details this API does not take. It can be bought on the website.',
				'vars'   => array(h($line['product_name']))
			)), 'lines.' . (int)$line['id']);

		}

	}

	return $messages;

}

// Whether a product is a gift card, or a set that holds one.
function api_storefront_checkout_gift_card($product_id) {

	$product_id = (int)$product_id;

	return ($product_id > 0) && (bool)api_value("SELECT products.id FROM products
		WHERE (products.gift_card = 1) AND ((products.id = '" . $product_id . "')"
		. (pg_bundles_ready() ? " OR products.id IN (SELECT product_bundle_items.product_id FROM product_bundle_items WHERE product_bundle_items.bundle_id = '" . $product_id . "')" : '') . ")
		LIMIT 1");

}

// Why the shop would refuse the order however it is filled in, as messages.
function api_storefront_checkout_minimum() {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/minimum_order.php');

	$minimum = pg_minimum_order_check(pg_minimum_order_customer(), (int)round((float)get_order_subtotal()), 1.0, 'cart');

	return $minimum['ok'] ? array() : array(api_storefront_cart_message('error', 'minimum_order', $minimum['message']));

}

// Brings the cart up to date and gives its checkout as it is answered. A
// customer's store credit is used unless $credit says no, as on the website.
// Under pg_storefront_with_cart().
function api_storefront_checkout_state($order_id, $messages = array(), $credit = true) {

	$messages = array_merge($messages, api_storefront_cart_refresh($order_id));
	pg_credit_checkout_choose($order_id, $credit);
	$box = pg_credit_checkout_box($order_id, pg_credit_checkout_sync($order_id));

	foreach (pg_order_gift_cards_refresh($order_id) as $notice) {

		$messages[] = api_storefront_cart_message('warning', 'gift_card_removed', $notice);

	}

	$cart = api_storefront_cart_present($order_id, array_merge($messages, api_storefront_checkout_unsupported($order_id), api_storefront_checkout_minimum()));
	$order = api_storefront_checkout_row($order_id);
	$recipients = (ECOMMERCE_SHIPPING == true) ? $cart['recipients'] : array();
	$offered = empty($recipients) ? array() : pg_arrival_dates_offered();
	$text = function ($column) use ($order) { return (string)$order[$column]; };
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_pieces.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_preview_billing.php');
	$tax = pg_order_tax_own($order_id);
	$totals = null;
	$missing = api_storefront_checkout_missing($order, pg_ship_to_address_needs($text('billing_country')), $recipients, $offered,
		api_storefront_checkout_filled($order_id), date('Y-m-d'), pg_product_form_cart_missing($order_id), pg_order_preview_billing_asked($order_id));

	// The sum exists once nothing that decides it is missing. The tax is not
	// taken before: a delivery without an address yet would be taxed as none.
	if (empty($missing)) {

		$told = (ECOMMERCE_TAX == true) ? api_storefront_checkout_tax($order_id, $order) : array();
		$order = api_storefront_checkout_row($order_id);
		$cart = api_storefront_cart_present($order_id, array_merge($cart['messages'], $told));
		$totals = api_storefront_checkout_totals_present(pg_express_order_items_totals($order_id, pg_express_order_total_items($order_id)), pg_order_include_tax($order_id));

	}

	$vat_id = trim((string)pg_vat_order_id($order_id));

	return array(
		'id'       => $cart['id'],
		'currency' => $cart['currency'],
		'email'    => $text('billing_email_address'),
		'billing'  => array(
			'first_name' => $text('billing_first_name'),
			'last_name'  => $text('billing_last_name'),
			'company'    => $text('billing_company'),
			'line_1'     => $text('billing_address_1'),
			'line_2'     => $text('billing_address_2'),
			'city'       => $text('billing_city'),
			'state'      => $text('billing_state'),
			'zip'        => $text('billing_zip_code'),
			'country'    => $text('billing_country'),
			'phone'      => $text('billing_phone_number')
		),
		'po_number'     => ($text('po_number') !== '') ? $text('po_number') : null,
		'tax_number'    => ($tax['tax_number'] !== '') ? $tax['tax_number'] : null,
		'tax_office'    => ($tax['tax_office'] !== '') ? $tax['tax_office'] : null,
		'tax_exempt'    => ((int)$order['tax_exempt'] === 1),
		'vat_id'        => ($vat_id !== '') ? $vat_id : null,
		'note'          => (trim($text('notes')) !== '') ? trim($text('notes')) : null,
		'recipients'    => $recipients,
		'arrival_dates' => array_map('api_storefront_checkout_arrival_date_present', array_values($offered)),
		'cart_totals'   => $cart['totals'],
		'totals'        => $totals,
		'payment_required' => ($totals === null) ? null : (($totals['total'] > 0) || pg_payment_order_recurring($order_id)),
		'store_credit'  => array('available' => api_money($box['balance']), 'used' => $box['show'] && $box['checked']),
		'missing'       => $missing,
		'messages'      => $cart['messages']
	);

}

// Under pg_storefront_with_cart().
function api_storefront_checkout_answer($order_id, $messages = array(), $status = 200) {

	api_ok(api_storefront_checkout_state($order_id, $messages), $status);

}

// Reads a checkout that was started and gives it to $answer.
function api_storefront_checkout_read($params, $answer) {

	$shopper = api_storefront_cart_open();

	if (!api_storefront_checkout_started(api_storefront_checkout_row($shopper['order_id']))) {

		api_storefront_checkout_none();

	}

	pg_storefront_with_cart($shopper, function () use ($shopper, $params, $answer) {

		$answer($shopper['order_id'], api_storefront_checkout_state($shopper['order_id'], array(), !isset($params['use_store_credit']) || $params['use_store_credit']));

	});

}

/* ----- The calls ---------------------------------------------------------- */

// The columns a call changes, checked as the website's form checks them;
// $order holds what the checkout has.
function api_storefront_checkout_values($params, $order) {

	$errors = array();
	$values = array();

	if (isset($params['email'])) {

		$values['billing_email_address'] = trim((string)$params['email']);

		if ($values['billing_email_address'] === '') {

			$errors[] = api_field_error('email', 'required', lang('Email is required.'));

		} elseif (!validate_email_address($values['billing_email_address'])) {

			$errors[] = api_field_error('email', 'invalid', lang('Email is invalid.'));

		}

	}

	$columns = api_storefront_checkout_columns();
	$sent = array_intersect_key($params, $columns);

	if (!empty($sent)) {

		$whole = array();

		foreach ($columns as $name => $column) {

			$whole[$name] = (string)$order[$column];

		}

		// A state and a zip code are those of their country.
		$moved = isset($sent['country']) && (strcasecmp(trim((string)$sent['country']), $whole['country']) !== 0);

		if ($moved) {

			$whole['state'] = '';
			$whole['zip'] = '';

		}

		foreach (api_storefront_cart_address($sent + $whole, null, $errors) as $column => $value) {

			$values['billing_' . $column] = $value;

		}

	}

	if (isset($params['po_number'])) {

		$values['po_number'] = trim((string)$params['po_number']);

	}

	if (isset($params['tax_number'])) {

		api_fail_text_too_long('tax_number', trim((string)$params['tax_number']), pg_tax_number_length());

	}

	$errors = array_merge($errors, api_storefront_checkout_tax_errors($params, $order, $values));

	if (!empty($errors)) {

		api_fail_field_errors($errors);

	}

	return $values;

}

// The tax number a call leaves the order with, as the checkout writes it, and
// the country it is of.
function api_storefront_checkout_tax_number($params, $order, $values) {

	$country = (string)($values['billing_country'] ?? $order['billing_country']);
	$number = isset($params['tax_number']) ? (string)$params['tax_number'] : pg_order_tax_own($order['id'])['tax_number'];

	return array(pg_checkout_tax_number($number, $country), $country);

}

// Whether a call touches what the order's tax exemption stands on.
function api_storefront_checkout_tax_touched($params, $order, $values) {

	return isset($params['tax_number']) || isset($params['tax_exempt'])
		|| (isset($values['billing_country']) && ($values['billing_country'] !== (string)$order['billing_country']));

}

// What is wrong with the tax number: its form, or the EU's VAT service does
// not know it. A rehearsal does not ask the service.
function api_storefront_checkout_tax_errors($params, $order, $values) {

	if (!api_storefront_checkout_tax_touched($params, $order, $values)) {

		return array();

	}

	list($number, $country) = api_storefront_checkout_tax_number($params, $order, $values);
	$error = pg_order_tax_number_error($number, $country);
	$site = (string)pg_erp_store_country();

	if (($error === '') && (ECOMMERCE_TAX == true) && pg_vat_order_ready() && !api_dry_run_requested() && pg_vat_checkout_applies($number, $country, $site)) {

		$check = pg_vat_check($number, array('country' => strtoupper($country)));
		$error = pg_vat_checkout_outcome($check, pg_vat_exempt_decision($check, $country, $site))['error'];

	}

	return ($error !== '') ? array(api_field_error('tax_number', 'invalid', $error)) : array();

}

// Settles the exemption by the website's step (pg_vat_checkout_apply()) and
// writes the tax number; gives what the shopper is told.
function api_storefront_checkout_tax_write($order_id, $params, $order, $values, &$exempt) {

	require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');

	list($number, $country) = api_storefront_checkout_tax_number($params, $order, $values);
	$moved = ($country !== (string)$order['billing_country']);

	// An exemption was given for the country the bill went to.
	$asked = isset($params['tax_exempt']) ? (int)$params['tax_exempt']
		: ($moved ? 0 : (int)pg_tax_exempt_box_start($order + array('vat_id' => pg_vat_order_id($order_id))));

	$form = new liveform('storefront_checkout_tax');
	$form->assign_field_value('tax_number', $number);
	$form->assign_field_value('billing_country', $country);
	$exempt = (int)pg_vat_checkout_apply($form, $asked, $order_id);

	// An empty box is kept as the customer's answer for the visit. A call has
	// no visit: kept for the rest of this one, it would tax a customer whose
	// certificate exempts them in the next.
	if ((pg_checkout_exempt_mark($order_id)['by'] ?? '') === 'no') {

		pg_checkout_exempt_mark($order_id, array());

	}

	$told = array();

	foreach (pg_vat_checkout_notices_take($form) as $notice) {

		$told[] = api_storefront_cart_message('info', 'vat_id', $notice, 'vat_id');

	}

	$form->remove();

	return $told;

}

// Writes what a call sends and gives what the shopper is told of it. Under pg_storefront_with_cart(), and after
// api_storefront_cart_open(), which refused a cart that is being paid for.
function api_storefront_checkout_write($order_id, $params, $order, $values, $action) {

	api_dry_run_stop($action, 'checkout', array('fields' => array_keys($params)));

	$told = array();

	if (api_storefront_checkout_tax_touched($params, $order, $values)) {

		$told = api_storefront_checkout_tax_write($order_id, $params, $order, $values, $values['tax_exempt']);

	}

	pg_order_tax_write($order_id, pg_order_tax_typed($params['tax_number'] ?? null, $params['tax_office'] ?? null,
		(string)($values['billing_country'] ?? $order['billing_country'])));

	if (!empty($values)) {

		pg_order_billing_write($order_id, $values);

	}

	if (isset($params['note'])) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_note.php');
		pg_order_note_save($order_id, $params['note']);

	}

	pg_cart_saved_touch($order_id);

	return $told;

}

// The cart of a call that changes its checkout, or places its order.
function api_storefront_checkout_open($places = false) {

	$shopper = api_storefront_cart_open(true, $places);
	api_storefront_cart_limit($shopper);

	if (!api_storefront_checkout_filled($shopper['order_id'])) {

		api_fail(409, 'cart_empty', lang('The cart is empty.'));

	}

	return $shopper;

}

function api_storefront_checkout_none() {

	api_fail(404, 'not_found', lang('No checkout was started for this cart.'));

}

function api_storefront_checkout_started($order) {

	return is_array($order) && (trim((string)$order['billing_email_address']) !== '');

}

// POST /storefront/checkout
function api_storefront_checkout_create($params) {

	$shopper = api_storefront_checkout_open();
	$order = api_storefront_checkout_row($shopper['order_id']);
	$started = api_storefront_checkout_started($order);

	if (!$started && !isset($params['email'])) {

		$own = ($shopper['kind'] === 'customer')
			? trim((string)api_value("SELECT IF(IFNULL(contacts.email_address, '') != '', contacts.email_address, user.user_email)
				FROM user
				LEFT JOIN contacts ON contacts.id = user.user_contact
				WHERE user.user_id = '" . (int)$shopper['user_id'] . "'"))
			: '';

		if ($own === '') {

			api_fail_validation(lang('Email is required.'), 'email');

		}

		$params['email'] = $own;

	}

	$values = api_storefront_checkout_values($params, $order);

	pg_storefront_with_cart($shopper, function () use ($shopper, $params, $order, $values, $started) {

		$told = api_storefront_checkout_write($shopper['order_id'], $params, $order, $values, $started ? 'updated' : 'created');
		api_storefront_checkout_answer($shopper['order_id'], $told, $started ? 200 : 201);

	});

}

// GET /storefront/checkout
function api_storefront_checkout_get($params) {

	api_storefront_checkout_read($params, function ($order_id, $checkout) {

		api_ok($checkout);

	});

}

// POST /storefront/checkout/update
function api_storefront_checkout_update($params) {

	$shopper = api_storefront_checkout_open();
	$order = api_storefront_checkout_row($shopper['order_id']);

	if (!api_storefront_checkout_started($order)) {

		api_storefront_checkout_none();

	}

	$values = api_storefront_checkout_values($params, $order);

	pg_storefront_with_cart($shopper, function () use ($shopper, $params, $order, $values) {

		$told = api_storefront_checkout_write($shopper['order_id'], $params, $order, $values, 'updated');
		api_storefront_checkout_answer($shopper['order_id'], $told);

	});

}
