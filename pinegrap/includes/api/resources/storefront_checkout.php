<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The checkout of a cart over the storefront API: who buys it, where the bill
 * goes, and what is still missing. It is the cart's own order, opened by what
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

/* ----- The answer --------------------------------------------------------- */

function api_storefront_checkout_schema() {

	$cart = api_storefront_cart_schema();

	return array(
		'id'        => 'integer',
		'currency'  => 'string',
		'email'     => 'string',
		'billing'   => $cart['recipients'][0]['address'],
		'po_number' => 'string?',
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
		'missing'     => array(array('field' => 'string', 'recipient_id' => 'integer?', 'message' => 'string')),
		'messages'    => $cart['messages']
	);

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
// it is sent by. $recipients as the cart's answer tells them. Pure.
function api_storefront_checkout_missing($order, $needs, $recipients, $offered, $filled, $today) {

	$missing = array();
	$names = array('billing_email_address' => 'email') + array_flip(api_storefront_checkout_columns());

	if (!$filled) {

		$missing[] = array('field' => 'lines', 'recipient_id' => null, 'message' => lang('The cart is empty.'));

	}

	foreach (pg_order_billing_missing($order, $needs) as $column => $message) {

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

	return $missing;

}

// Whether the cart holds a line that is bought now.
function api_storefront_checkout_filled($order_id) {

	return (bool)api_value("SELECT id FROM order_items WHERE (order_id = '" . (int)$order_id . "')" . pg_order_item_active_sql() . " LIMIT 1");

}

function api_storefront_checkout_row($order_id) {

	return api_row("SELECT " . implode(', ', pg_order_billing_columns()) . ", po_number, notes FROM orders WHERE id = '" . (int)$order_id . "'");

}

// The lines the website put in the cart and this API cannot sell, as messages.
function api_storefront_checkout_unsupported($order_id) {

	$messages = array();

	foreach (api_rows("SELECT id, product_id, product_name FROM order_items WHERE (order_id = '" . (int)$order_id . "')" . pg_order_item_active_sql() . " ORDER BY id") as $line) {

		if (((int)$line['product_id'] > 0) && api_storefront_cart_asks_details($line['product_id'])) {

			$messages[] = api_storefront_cart_message('error', 'unsupported_cart', lang(array(
				'string' => '{var:1} asks for details this API does not take. It can be bought on the website.',
				'vars'   => array(h($line['product_name']))
			)), 'lines.' . (int)$line['id']);

		}

	}

	return $messages;

}

// Brings the cart up to date and answers its checkout. Under
// pg_storefront_with_cart().
function api_storefront_checkout_answer($order_id, $status = 200) {

	$messages = api_storefront_cart_refresh($order_id);
	$cart = api_storefront_cart_present($order_id, array_merge($messages, api_storefront_checkout_unsupported($order_id)));
	$order = api_storefront_checkout_row($order_id);
	$recipients = (ECOMMERCE_SHIPPING == true) ? $cart['recipients'] : array();
	$offered = empty($recipients) ? array() : pg_arrival_dates_offered();
	$text = function ($column) use ($order) { return (string)$order[$column]; };

	api_ok(array(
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
		'note'          => (trim($text('notes')) !== '') ? trim($text('notes')) : null,
		'recipients'    => $recipients,
		'arrival_dates' => array_map('api_storefront_checkout_arrival_date_present', array_values($offered)),
		'cart_totals'   => $cart['totals'],
		'missing'       => api_storefront_checkout_missing($order, pg_ship_to_address_needs($text('billing_country')), $recipients, $offered,
			api_storefront_checkout_filled($order_id), date('Y-m-d')),
		'messages'      => $cart['messages']
	), $status);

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

	if (!empty($errors)) {

		api_fail_field_errors($errors);

	}

	return $values;

}

// Writes what a call sends. Under pg_storefront_with_cart(), and after
// api_storefront_cart_open(), which refused a cart that is being paid for.
function api_storefront_checkout_write($order_id, $params, $order, $values, $action) {

	api_dry_run_stop($action, 'checkout', array('fields' => array_keys($params)));

	// A tax exemption was given for the country the bill went to.
	if (isset($values['billing_country']) && ($values['billing_country'] !== (string)$order['billing_country'])) {

		$values['tax_exempt'] = 0;
		pg_vat_order_write($order_id, pg_vat_order_fields_empty());

	}

	if (!empty($values)) {

		pg_order_billing_write($order_id, $values);

	}

	if (isset($params['note'])) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_note.php');
		pg_order_note_save($order_id, $params['note']);

	}

	pg_cart_saved_touch($order_id);

}

// The cart of a call that changes its checkout.
function api_storefront_checkout_open() {

	$shopper = api_storefront_cart_open();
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

		api_storefront_checkout_write($shopper['order_id'], $params, $order, $values, $started ? 'updated' : 'created');
		api_storefront_checkout_answer($shopper['order_id'], $started ? 200 : 201);

	});

}

// GET /storefront/checkout
function api_storefront_checkout_get($params) {

	$shopper = api_storefront_cart_open();

	if (!api_storefront_checkout_started(api_storefront_checkout_row($shopper['order_id']))) {

		api_storefront_checkout_none();

	}

	pg_storefront_with_cart($shopper, function () use ($shopper) {

		api_storefront_checkout_answer($shopper['order_id']);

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

		api_storefront_checkout_write($shopper['order_id'], $params, $order, $values, 'updated');
		api_storefront_checkout_answer($shopper['order_id']);

	});

}
