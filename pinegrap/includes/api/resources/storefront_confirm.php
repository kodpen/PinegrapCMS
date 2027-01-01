<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Places the order of a storefront API checkout: offline payment, nothing
 * due, a card typed into a payment service's own fields
 * (storefront_pay_fields.php), or a payment on the service's own page
 * (storefront_confirm_page.php). The checkout is read as
 * storefront_checkout.php answers it, the total is the one the caller showed
 * its shopper, and the order is refused by what refuses it on the website
 * (order_checks.php). A checkout page's own code does not run: the order has
 * no page.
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
require_once(dirname(__FILE__) . '/storefront_pay_fields.php');
require_once(dirname(__FILE__) . '/storefront_confirm_page.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_in_flight.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_checks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_placing.php');

function api_storefront_placed_order_schema() {

	return array(
		'id'             => 'integer',
		'order_number'   => 'string',
		'currency'       => 'string',
		'email'          => 'string',
		'payment_method' => 'string?',
		'payment_status' => 'string',
		'totals'         => 'StorefrontCheckoutTotals'
	);

}

// Refuses the order with the checkout as it stands now: its amounts and what
// the shopper is told, so that the caller can show them and ask again.
function api_storefront_confirm_refuse($code, $message, $checkout, $field = null) {

	api_fail(409, $code, $message, $field, null, null, array('totals' => $checkout['totals'], 'messages' => $checkout['messages']));

}

// What of the checkout stands in the way of the order, null for nothing:
// code, message, field. A warning says that the cart is no longer the one the
// shopper saw, as a notice does on the website. $charged is the total of the
// way the order is paid. A checkout with something missing has no totals. Pure.
function api_storefront_confirm_obstacle($checkout, $total, $charged = null) {

	if (!empty($checkout['missing'])) {

		return array('checkout_incomplete', $checkout['missing'][0]['message'], $checkout['missing'][0]['field']);

	}

	foreach (array('error', 'warning') as $type) {

		foreach ($checkout['messages'] as $message) {

			if ($message['type'] === $type) {

				return array('order_refused', $message['message'], null);

			}

		}

	}

	$charged = (int)(($charged === null) ? $checkout['totals']['total'] : $charged);
	$refusal = pg_order_total_refusal(array((int)($checkout['totals']['subtotal'] ?? 0), $charged));

	if ($refusal !== '') {

		return array('order_refused', $refusal, null);

	}

	if ($charged !== (int)$total) {

		return array('total_changed', lang('The total of the order has changed. Show the new one to the shopper and ask again.'), 'total');

	}

	return null;

}

// The documents that still have to be accepted. Pure.
function api_storefront_confirm_unaccepted($required, $accepted) {

	return array_values(array_diff($required, array_map('strval', (array)$accepted)));

}

// Whether the order is paid with a card in a payment service's own fields.
function api_storefront_confirm_by_card($params) {

	return (($params['method'] ?? '') === 'Credit/Debit Card') && (api_storefront_card_driver() !== '');

}

// The method the order is written with, '' when nothing is due.
function api_storefront_confirm_method($order_id, $checkout, $params) {

	if ($checkout['payment_required'] === false) {

		return '';

	}

	$method = isset($params['method']) ? (string)$params['method'] : '';

	if ($method === '') {

		api_fail_validation(lang('A payment method is required.'), 'method');

	}

	foreach (api_storefront_payment_rows($order_id, $checkout) as $row) {

		if ($row['method'] === $method) {

			if (($row['kind'] === 'offline') || ($row['kind'] === 'card_fields') || (($row['kind'] === 'redirect') && (api_storefront_confirm_page_driver($method) !== ''))) {

				return $method;

			}

			api_fail(409, 'payment_method_unavailable', ($row['message'] !== null) ? $row['message'] : lang('This call does not start a payment at a payment service.'), 'method');

		}

	}

	api_fail(409, 'payment_method_unavailable', lang('The selected payment method is not available.'), 'method');

}

// What of the documents the order keeps as accepted.
function api_storefront_confirm_documents($params) {

	$accepted = isset($params['accepted_documents']) ? (array)$params['accepted_documents'] : array();
	$labels = pg_legal_document_labels();
	$required = pg_legal_documents_enabled() ? array_keys(pg_legal_document_types()) : array();

	foreach (api_storefront_confirm_unaccepted($required, $accepted) as $type) {

		api_fail_validation(lang(array('string' => '{var:1} must be accepted.', 'vars' => array($labels[$type]))), 'accepted_documents');

	}

	return array_values(array_intersect(array_merge($required, pg_legal_kvkk_enabled() ? array('kvkk') : array()), $accepted));

}

// Asks what the website asks between its button and the payment. What a check
// takes off or lowers stays so, priced again, and the order is refused with
// it.
function api_storefront_confirm_check($order_id, $credit, $hold) {

	$form = new liveform('storefront_confirm');

	if ($hold) {

		pg_order_stock_hold_check($order_id, $form);

	} else {

		// Kept for a page left open; here the caller's total says whether the
		// shopper saw today's amounts.
		pg_base_move_cart_confirm($order_id);
		pg_cart_tax_rule_notices($order_id);

		$lines = array();
		$result = db_q(pg_order_lines_sql(), array((string)$order_id)) or output_error('Query failed.');

		while ($line = mysqli_fetch_assoc($result)) {

			$lines[] = $line;

		}

		pg_order_lines_check($order_id, $lines, $form);
		pg_order_uses_check($order_id, $form);

	}

	$told = array();

	foreach (array('error' => $form->get_errors(), 'warning' => $form->get_notices()) as $type => $sentences) {

		foreach ($sentences as $sentence) {

			$told[] = api_storefront_cart_message($type, 'order_refused', $sentence);

		}

	}

	$form->remove();

	if (!empty($told)) {

		update_order_item_prices();
		apply_offers_to_cart();
		api_storefront_confirm_refuse('order_refused', $told[0]['message'], api_storefront_checkout_state($order_id, $told, $credit));

	}

}

// Holds the gift cards and the store credit the order spends until the call
// ends, so that another order spending them waits and reads what is left.
// False when another order holds them.
function api_storefront_confirm_cards($order_id, $credit) {

	pg_credit_checkout_choose($order_id, $credit);
	pg_credit_checkout_sync($order_id);

	return pg_order_gift_card_use_lock(pg_order_gift_cards_applied($order_id));

}

// Places the order and answers it. Under pg_storefront_with_cart(), on a cart
// api_storefront_cart_open() holds: a second call waits for this one and then
// finds the cart ordered.
function api_storefront_confirm_place($shopper, $params) {

	$order_id = (int)$shopper['order_id'];
	$credit = !isset($params['use_store_credit']) || $params['use_store_credit'];
	$address = api_storefront_stated_address(api_header('Pinegrap-Shopper-Address'));
	$card = api_storefront_confirm_by_card($params) ? api_storefront_pay_asked($params) : null;

	if (pg_base_move_sale_held()) {

		api_extra_headers('Retry-After', '60');
		api_fail(409, 'prices_updating', pg_base_move_sale_text());

	}

	if (($address !== '') && !waf_ip_is_allowed($address) && waf_ip_is_blocked($address)) {

		api_fail(409, 'order_refused', lang('Sorry, we were not able to accept your request.'));

	}

	// A method or a day the shop closed since it was chosen is asked for again.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_restored_shipping.php');
	$closed = (ECOMMERCE_SHIPPING == true) ? pg_cart_checkout_shipping_check($order_id) : array();

	$held = api_storefront_confirm_cards($order_id, $credit);
	$checkout = api_storefront_checkout_state($order_id, array(), $credit);

	if (!$held) {

		api_storefront_confirm_refuse('order_refused', lang('Another order is using the same gift card or store credit right now. Please submit the order again in a moment.'), $checkout);

	}

	if (!empty($closed)) {

		api_storefront_confirm_refuse('checkout_incomplete', api_storefront_plain(pg_cart_shipping_change_text(reset($closed))), $checkout, 'shipping_method_id');

	}

	$obstacle = api_storefront_confirm_obstacle($checkout, $params['total'], (($card !== null) && $checkout['payment_required']) ? $checkout['totals']['total_with_card'] : null);

	if ($obstacle !== null) {

		api_storefront_confirm_refuse($obstacle[0], $obstacle[1], $checkout, $obstacle[2]);

	}

	$method = api_storefront_confirm_method($order_id, $checkout, $params);
	$accepted = api_storefront_confirm_documents($params);
	$card = ($method !== '') ? $card : null;
	$page = api_storefront_confirm_page_driver($method);
	$return = ($page !== '') ? api_storefront_pay_return_url($params) : '';

	api_storefront_confirm_check($order_id, $credit, false);
	api_dry_run_stop('placed', 'order', array('total' => ($card !== null) ? $checkout['totals']['total_with_card'] : $checkout['totals']['total'], 'payment_method' => ($method !== '') ? $method : null));
	api_storefront_confirm_check($order_id, $credit, true);

	// The address nobody was asked for is that of the order's one recipient.
	$asked = pg_order_preview_billing_asked($order_id);

	if ($asked && !in_array('billing_country', $asked, true)) {

		pg_order_preview_billing_from_recipient($order_id);

	}

	pg_order_placing_contact($order_id, $shopper['user_id'], $shopper['contact_id'], $params['opt_in'] ?? null);
	pg_market_cart_seal($order_id);

	if ($card !== null) {

		api_storefront_pay_place($order_id, $shopper, $checkout, $card, pg_order_placing_acceptance($order_id, $accepted, $address), $address);

	}

	if ($page !== '') {

		api_storefront_confirm_page_start($order_id, $shopper, $checkout, $method, $page, $return, pg_order_placing_acceptance($order_id, $accepted, $address), $address);

	}

	$totals = $checkout['totals'];
	$placed = pg_order_placing_complete($order_id, array(
		'subtotal'           => $totals['subtotal'],
		'discount'           => $totals['discount'],
		'tax'                => $totals['tax'],
		'shipping'           => $totals['shipping'],
		'gift_card_discount' => $totals['gift_card'],
		'total'              => $totals['total']
	), $method, pg_order_placing_acceptance($order_id, $accepted, $address), $address);

	if ($placed['status'] !== 'completed') {

		pg_stock_hold_release($order_id);
		api_storefront_cart_hold(api_storefront_cart_row($order_id));
		api_storefront_confirm_refuse('order_refused', lang('The order could not be placed. Read the checkout again and try once more.'), $checkout);

	}

	// What a gift card no longer covered is still to be paid.
	$due = ($totals['total'] > 0) || ((int)api_value("SELECT gift_card_short FROM orders WHERE id = '" . $order_id . "'") > 0);

	api_ok(array(
		'id'             => $order_id,
		'order_number'   => (string)$placed['order_number'],
		'currency'       => $checkout['currency'],
		'email'          => $checkout['email'],
		'payment_method' => ($method !== '') ? $method : null,
		'payment_status' => $due ? 'awaiting_payment' : 'nothing_due',
		'totals'         => $totals
	), 201);

}

// POST /storefront/checkout/confirm
function api_storefront_checkout_confirm($params) {

	$shopper = api_storefront_checkout_open(true);

	if (!api_storefront_checkout_started(api_storefront_checkout_row($shopper['order_id']))) {

		api_storefront_checkout_none();

	}

	pg_storefront_with_cart($shopper, function () use ($shopper, $params) {

		api_storefront_confirm_place($shopper, $params);

	});

}
