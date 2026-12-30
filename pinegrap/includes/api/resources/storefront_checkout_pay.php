<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How a checkout of the storefront API can be paid, and the legal documents
 * its shopper is shown before. Both read the checkout as storefront_checkout.php
 * answers it: no payment service is asked here and nothing is accepted.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(__FILE__) . '/storefront_checkout.php');
require_once(dirname(dirname(__FILE__)) . '/storefront_pay.php');

/* ----- Payment methods ---------------------------------------------------- */

function api_storefront_payment_method_schema() {

	return array(
		'method'    => 'string',
		'label'     => 'string',
		'kind'      => 'string',
		'surcharge' => 'integer?',
		'total'     => 'integer?',
		'message'   => 'string?'
	);

}

// How a method the website offers is paid over the API, '' when it cannot be:
// a card typed into a form of this site would pass through the application.
// $hosted is the card's driver with fields of the service's own, $driver the
// method's, $starts whether that one can start a payment, $services
// api_storefront_payment_services(). Pure.
function api_storefront_payment_kind($method, $hosted, $driver, $starts, $services) {

	if ($method === 'Offline Payment') {

		return 'offline';

	}

	if ($method === 'Credit/Debit Card') {

		return in_array($hosted, $services, true) ? 'card_fields' : '';

	}

	return ($starts && in_array($driver, $services, true)) ? 'redirect' : '';

}

// One method; the surcharge is the card's alone, as at the checkout. Pure.
function api_storefront_payment_method_present($method, $label, $kind, $totals, $message = null) {

	$card = ($method === 'Credit/Debit Card');

	return array(
		'method'    => $method,
		'label'     => $label,
		'kind'      => $kind,
		'surcharge' => ($totals === null) ? null : ($card ? $totals['card_surcharge'] : 0),
		'total'     => ($totals === null) ? null : ($card ? $totals['total_with_card'] : $totals['total']),
		'message'   => $message
	);

}

// Why an offline payment is not taken by a call: the shop texts a code to who
// pays at the door, and only the website asks for it.
function api_storefront_payment_texts_code($order_id) {

	return function_exists('pg_sms_code_on') && pg_sms_code_on('cod') && pg_order_hands_over($order_id);

}

// The driver whose own fields take the card on an application's page, '' for
// none: the service is offered to applications, the shop's cards go through it
// and its keys are stored.
function api_storefront_card_driver() {

	$driver = pg_payment_hosted_card_driver();

	return (in_array($driver, api_storefront_payment_services(), true) && pg_payment_driver_ready($driver)) ? $driver : '';

}

// The ways to pay an order, with those the website alone can take (kind
// website, message says why). Under pg_storefront_with_cart().
function api_storefront_payment_rows($order_id, $checkout) {

	$rows = array();

	// Nothing is due: the order is placed without a method.
	if ($checkout['payment_required'] !== false) {

		$methods = pg_payment_checkout_methods(array(
			'card_brands'     => true,
			'recurring'       => pg_payment_order_recurring($order_id),
			'offline_allowed' => pg_offline_payment_offered(0, api_value("SELECT offline_payment_allowed FROM orders WHERE id = '" . (int)$order_id . "'"))
		));

		foreach ($methods as $method) {

			$driver = pg_payment_order_driver($method);
			$kind = api_storefront_payment_kind($method, api_storefront_card_driver(), $driver, ($driver !== '') && pg_payment_can($driver, 'authorize'), api_storefront_payment_services());

			$message = null;

			if (($kind === 'offline') && api_storefront_payment_texts_code($order_id)) {

				$kind = 'website';
				$message = lang('The shop confirms this order with a code sent by SMS, which only the website asks for.');

			}

			// The service's fields charge the token they give; saving a card
			// for a subscription that starts later is the website's.
			if (($kind === 'card_fields') && ($checkout['totals'] !== null) && ((int)$checkout['totals']['total'] === 0)) {

				$kind = 'website';
				$message = lang('Nothing is due today: the card is only saved for the subscription, which only the website does.');

			}

			if ($kind !== '') {

				$rows[] = api_storefront_payment_method_present($method, api_storefront_plain(pg_payment_method_label($method)), $kind, $checkout['totals'], $message);

			}

		}

		if ((pg_buyer()['id'] > 0) && defined('ERP_OPEN_ACCOUNT_PAYMENT') && ERP_OPEN_ACCOUNT_PAYMENT) {

			$rows[] = api_storefront_payment_method_present('On Account', lang('Put it on my account'), 'website', $checkout['totals'],
				lang('An order is put on a customer\'s account on the website only.'));

		}

	}

	return $rows;

}

// GET /storefront/checkout/payment-methods
function api_storefront_payment_methods($params) {

	api_storefront_checkout_read($params, function ($order_id, $checkout) {

		$rows = api_storefront_payment_rows($order_id, $checkout);

		api_ok_list($rows, count($rows), null, count($rows));

	});

}

/* ----- Legal documents ---------------------------------------------------- */

function api_storefront_checkout_document_schema() {

	return array(
		'type'     => 'string',
		'label'    => 'string',
		'required' => 'boolean',
		'html'     => 'string?',
		'url'      => 'string?',
		'consent'  => 'string?',
		'total'    => 'integer'
	);

}

// The documents with the total they were printed with: the two the shop asks
// to be accepted, and the notice on personal data, whose consent never is a
// condition of the order. Pure.
function api_storefront_checkout_documents_present($documents, $labels, $notice, $total) {

	$rows = array();

	foreach ($documents as $type => $html) {

		$rows[] = array('type' => $type, 'label' => $labels[$type], 'required' => true, 'html' => $html, 'url' => null, 'consent' => null, 'total' => $total);

	}

	if (($notice['full_url'] !== '') || ($notice['consent'] !== '')) {

		$rows[] = array('type' => 'kvkk', 'label' => $labels['kvkk'], 'required' => false, 'html' => null,
			'url'     => ($notice['full_url'] !== '') ? $notice['full_url'] : null,
			'consent' => ($notice['consent'] !== '') ? $notice['consent'] : null,
			'total'   => $total);

	}

	return $rows;

}

// GET /storefront/checkout/documents
function api_storefront_checkout_documents($params) {

	api_storefront_checkout_read($params, function ($order_id, $checkout) use ($params) {

		if ($checkout['totals'] === null) {

			api_fail(409, 'checkout_incomplete', lang('The checkout is not filled in yet: the documents name the buyer, the delivery and the amount to pay.'),
				$checkout['missing'][0]['field'] ?? null);

		}

		$total = $checkout['totals']['total'];
		$documents = pg_legal_documents_enabled() ? pg_legal_documents_for_order($order_id, array(
			'total'          => $total,
			'order_discount' => (int)round((float)($_SESSION['ecommerce']['order_discount'] ?? 0)),
			'payment_method' => isset($params['method']) ? (string)$params['method'] : ''
		)) : array();

		$rows = api_storefront_checkout_documents_present($documents, pg_legal_document_labels(), pg_legal_kvkk_settings(), $total);

		api_ok_list($rows, count($rows), null, count($rows));

	});

}
