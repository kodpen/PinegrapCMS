<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the storefront API says of paying at a payment service: the services
 * an application may start a payment at, and the calls, parameters, answers
 * and error codes that are there only while one is named. With none named the
 * API's document and its calls are the ones without a payment service.
 *
 * Pure.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

// The payment services (driver keys) an application may start a payment at.
// The list of methods leaves out every other, and the confirm takes only what
// the list answers. Stripe alone, for a card typed into its own fields; PayPal,
// iyzico and PayTR are not started from an application. An empty array takes
// payment services out of the API again, its document included.
function api_storefront_payment_services() {

	return array('stripe');

}

// Whether a card is typed into a service's own fields on the application's
// page.
function api_storefront_pay_takes_cards($services) {

	return in_array('stripe', $services, true);

}

// The named services that are paid at on a page of their own.
function api_storefront_pay_pages($services) {

	return array_values(array_intersect(array('paypal', 'pay_with_iyzico'), $services));

}

// The storefront routes with what a card needs: the call the page builds its
// fields with, and the confirm's token, return address and further answers.
function api_storefront_pay_routes($routes, $services) {

	$cards = api_storefront_pay_takes_cards($services);
	$pages = api_storefront_pay_pages($services) !== array();

	if (!$cards && !$pages) {

		return $routes;

	}

	$out = array();

	foreach ($routes as $route) {

		if ($cards && ($route['id'] === 'storefront.payment_methods')) {

			$route = api_storefront_pay_methods_route($route);

		}

		if ($route['id'] === 'storefront.checkout.confirm') {

			if ($cards) {

				$out = array_merge($out, api_storefront_pay_intent_routes());
				$route = api_storefront_pay_confirm_route($route);

			}

			$route = $pages ? api_storefront_pay_page_route($route, $cards) : $route;

		}

		$out[] = $route;

	}

	return $out;

}

function api_storefront_pay_intent_shape() {

	return array(
		'method'   => 'string',
		'service'  => 'string',
		'total'    => 'integer',
		'currency' => 'string',
		'client'   => array(
			'script'               => 'string',
			'publishable_key'      => 'string',
			'amount'               => 'integer',
			'currency'             => 'string',
			'payment_method_types' => array('string'),
			'capture_method'       => 'string',
			'locale'               => 'string',
			'setup_future_usage'   => 'string?'
		)
	);

}

function api_storefront_pay_return_param() {

	return array('name' => 'return_url', 'in' => 'body', 'type' => 'string', 'max_length' => 1000, 'description' => 'Where the shopper goes on after the bank\'s or the payment service\'s page: an https address on a host written for the application under Return addresses after a payment. Left out, they see a page of the site.');

}

// The answer that sends the shopper away.
function api_storefront_pay_away() {

	return array('202' => array(
		'description' => 'The bank asks the shopper, or the payment is made on the service\'s own page: send the browser to next_action.url. The order is not placed yet. Once the shopper is back, GET /storefront/checkout says how it went: 410 cart_closed with order_number, the order is placed; 409 cart_being_paid, not settled yet, ask again, unless its message asks to wait for the shop; 200, nothing was paid and the checkout is open.',
		'returns'     => array('id' => 'integer', 'payment_status' => 'string', 'next_action' => array('type' => 'string', 'url' => 'string'))
	));

}

// The list of the ways to pay, with the card in it.
function api_storefront_pay_methods_route($route) {

	$route['description'] = str_replace(
		array('kind: offline,', 'A card, PayPal and any other payment service are not listed: no payment made from an application\'s page has been tried with them yet.'),
		array('kind: card_fields, a card typed into Stripe\'s own fields on your page (POST /storefront/checkout/payment-intent); offline,', 'A card is listed where the shop takes cards through Stripe. PayPal and any other payment service are not listed: this API does not start a payment at them yet.'),
		$route['description']);
	$route['details'] = str_replace(
		array('A service that is offered later brings the kind card_fields (the card is typed into the service\'s own fields; no call of this API takes a card number) or redirect (the shopper goes on at the service\'s page): pass over a kind you do not know.', 'Such a service sends'),
		array('No call of this API takes a card number. A service that is offered later may bring the kind redirect (the shopper goes on at the service\'s page): pass over a kind you do not know.', 'A service sends'),
		$route['details']);

	return $route;

}

function api_storefront_pay_confirm_route($route) {

	$route['params'][] = array('name' => 'payment_token', 'in' => 'body', 'type' => 'string', 'max_length' => 257, 'description' => 'For a method whose kind is card_fields: the ConfirmationToken (ctoken_...) Stripe gave the page.');
	$route['params'][] = api_storefront_pay_return_param();

	$route['also_succeeds'] = api_storefront_pay_away();
	$route['also_answers'] = array('402' => 'payment_declined: the card was refused and nothing was taken; the message is for the shopper. The checkout stays open for another try with a new token and a new Idempotency-Key.');

	$route['description'] = str_replace(
		array('Places the order of a checkout that is paid offline or for which nothing is due,', 'the method is not offered, or goes through a payment service, which this API does not start yet.'),
		array('Places the order of a checkout that is paid offline, with a card in the payment service\'s own fields, or for which nothing is due,', 'the method is not offered, or only the website takes it. For a card, total is the one of POST /storefront/checkout/payment-intent, payment_token is needed, and so is an Idempotency-Key (400 idempotency_key_required). 409 payment_unclear: the service gave no clear answer or took money the order could not be completed with; the shop is told, and the shopper should not pay again before it has looked. A later confirm asks the service about that payment first: 410 cart_closed with order_number, it was taken and the order is placed; 409 cart_being_paid, still not known; nothing is charged beside it.'),
		$route['description']);
	$route['details'] .= ' For a card, payment_status is paid, held (the shop takes the money later) or settling (the service reports it later).';

	foreach ($route['params'] as $index => $param) {

		if ($param['name'] === 'method') {

			$route['params'][$index]['description'] = 'method of a payment method whose kind is offline or card_fields. Not needed when payment_required is false.';

		}

		if ($param['name'] === 'total') {

			$route['params'][$index]['description'] = 'totals.total of the checkout the shopper saw, in minor units; for a card total_with_card.';

		}

	}

	return $route;

}

// The confirm with what a service's own page adds to it.
function api_storefront_pay_page_route($route, $cards) {

	if (!$cards) {

		$route['params'][] = api_storefront_pay_return_param();
		$route['also_succeeds'] = api_storefront_pay_away();
		$route['also_answers'] = array('402' => 'payment_declined: the payment service did not start the payment and nothing was taken; the message is for the shopper. The checkout stays open.');
		$route['description'] = str_replace('the method is not offered, or goes through a payment service, which this API does not start yet.', 'the method is not offered, or only the website takes it.', $route['description']);

	}

	$route['details'] .= ' A method whose kind is redirect is paid on the service\'s own page: the answer is always 202, and the order is placed when the shopper comes back from next_action.url.';

	foreach ($route['params'] as $index => $param) {

		if ($param['name'] === 'method') {

			$route['params'][$index]['description'] = 'method of a payment method whose kind is offline, redirect' . ($cards ? ' or card_fields' : '') . '. Not needed when payment_required is false.';

		}

	}

	return $route;

}

// The error catalogue without the codes only a payment at a service answers.
function api_storefront_pay_codes($catalogue, $services) {

	if (api_storefront_pay_takes_cards($services)) {

		return $catalogue;

	}

	return array_diff_key($catalogue, array('idempotency_key_required' => 1) + ((api_storefront_pay_pages($services) === array()) ? array('payment_declined' => 1) : array()));

}
