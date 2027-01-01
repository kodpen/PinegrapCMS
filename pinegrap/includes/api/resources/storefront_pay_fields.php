<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A storefront API checkout paid with a card typed into the payment service's
 * own fields on the application's page: what the page builds the fields with,
 * and the end of the confirm that charges the token the page was given. No
 * card number reaches this site or the application.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(__FILE__) . '/storefront_checkout_pay.php');
require_once(dirname(dirname(__FILE__)) . '/return_hosts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/api_order_payment.php');

// Refuses a call without an Idempotency-Key: a repeated one must be the same
// payment.
function api_storefront_pay_key_required() {

	if (api_idempotency_key() === '') {

		api_fail(400, 'idempotency_key_required', lang('Send an Idempotency-Key with this call, so that a repeated one is not a second payment.'));

	}

}

// Where the shopper goes on after a page away from the application, '' for the
// site's own.
function api_storefront_pay_return_url($params) {

	$address = isset($params['return_url']) ? (string)$params['return_url'] : '';

	if ($address !== '') {

		$app = api_current_app();
		$checked = api_return_address_check($address, api_return_hosts_of($app['id'], $app['api_key']), $app['api_key']);

		if ($checked['refused'] !== '') {

			api_fail_validation(lang('return_url must be an https address on a host written for this application under Return addresses after a payment.'), 'return_url');

		}

		$address = $checked['address'];

	}

	return $address;

}

// What a confirm that pays with a card has to bring, read before anything is
// asked or written: array(token, return address or '').
function api_storefront_pay_asked($params) {

	api_storefront_pay_key_required();

	$token = isset($params['payment_token']) ? (string)$params['payment_token'] : '';

	if (!preg_match('/^ctoken_[A-Za-z0-9_]{1,250}$/D', $token)) {

		api_fail_validation(lang('Send the token the payment service gave the page for the card.'), 'payment_token');

	}

	return array($token, api_storefront_pay_return_url($params));

}

// Charges the card and answers the confirm. The cart is held and every check
// has passed; the contact is written and the prices are sealed.
function api_storefront_pay_place($order_id, $shopper, $checkout, $asked, $acceptance, $address) {

	$totals = $checkout['totals'];
	$app = api_current_app();

	$paid = pg_api_order_pay($order_id, array(
		'method'      => 'Credit/Debit Card',
		'driver'      => pg_payment_hosted_card_driver(),
		'totals'      => array(
			'subtotal'           => $totals['subtotal'],
			'discount'           => $totals['discount'],
			'tax'                => $totals['tax'],
			'shipping'           => $totals['shipping'],
			'gift_card_discount' => $totals['gift_card'],
			'surcharge'          => $totals['card_surcharge'],
			'total'              => $totals['total_with_card']
		),
		'acceptance'  => $acceptance,
		'address'     => $address,
		'token'       => $asked[0],
		'return_to'   => $asked[1],
		'app_id'      => (int)$app['id'],
		'customer_id' => (int)$shopper['user_id']
	));

	api_storefront_pay_answer($order_id, $checkout, 'Credit/Debit Card', $paid);

}

// Answers the confirm with what became of the payment (pg_api_order_pay()).
function api_storefront_pay_answer($order_id, $checkout, $method, $paid) {

	$totals = $checkout['totals'];

	if ($paid['status'] === 'redirect') {

		api_ok(array('id' => $order_id, 'payment_status' => 'shopper_needed', 'next_action' => array('type' => 'redirect', 'url' => $paid['url'])), 202);

	}

	if ($paid['status'] === 'ordered') {

		api_storefront_cart_closed($paid);

	}

	if ($paid['status'] !== 'placed') {

		$now = array('totals' => $totals, 'messages' => $checkout['messages']);

		if ($paid['status'] === 'declined') {

			api_fail(402, 'payment_declined', api_storefront_plain($paid['error']), null, null, null, $now);

		}

		api_fail(409, 'payment_unclear', api_storefront_plain($paid['error']), null, null, null, $now);

	}

	api_ok(array(
		'id'             => $order_id,
		'order_number'   => (string)$paid['order_number'],
		'currency'       => $checkout['currency'],
		'email'          => $checkout['email'],
		'payment_method' => $method,
		'payment_status' => $paid['payment'],
		'totals'         => $totals
	), 201);

}

// POST /storefront/checkout/payment-intent
function api_storefront_checkout_payment_intent($params) {

	api_storefront_pay_key_required();

	api_storefront_checkout_read($params, function ($order_id, $checkout) {

		if ($checkout['totals'] === null) {

			api_fail(409, 'checkout_incomplete', $checkout['missing'][0]['message'] ?? lang('The order could not be placed. Read the checkout again and try once more.'), $checkout['missing'][0]['field'] ?? null);

		}

		$offered = array_filter(api_storefront_payment_rows($order_id, $checkout), function ($row) {
			return $row['kind'] === 'card_fields';
		});

		if (empty($offered)) {

			api_fail(409, 'payment_method_unavailable', lang('The selected payment method is not available.'));

		}

		$driver = pg_payment_hosted_card_driver();
		$order = api_row("SELECT * FROM orders WHERE id = '" . (int)$order_id . "'");
		$prepared = pg_payment_call($driver, 'prepare', array(array('recurring' => pg_payment_order_recurring($order_id)) + $order, $checkout['totals']['total_with_card']));

		if (!$prepared['success']) {

			api_fail(409, 'payment_method_unavailable', api_storefront_plain($prepared['error']));

		}

		$client = array();

		foreach (array_keys(api_storefront_pay_intent_shape()['client']) as $name) {

			$client[$name] = $prepared['client'][$name] ?? null;

		}

		api_ok(array(
			'method'   => 'Credit/Debit Card',
			'service'  => $driver,
			'total'    => $checkout['totals']['total_with_card'],
			'currency' => $checkout['currency'],
			'client'   => $client
		));

	});

}
