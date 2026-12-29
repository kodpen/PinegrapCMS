<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The end of the confirm of an order that is paid on a payment service's own
 * page: the payment is started and the answer says where the shopper goes on.
 * The order is placed when the shopper is back (payment_return.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(__FILE__) . '/storefront_pay_fields.php');

// The driver of a method that is paid on the service's own page and may be
// started by an application, '' for any other.
function api_storefront_confirm_page_driver($method) {

	$driver = ($method !== '') ? (string)pg_payment_order_driver($method) : '';

	return in_array($driver, api_storefront_pay_pages(api_storefront_payment_services()), true) ? $driver : '';

}

// Starts the payment and answers the confirm. The cart stays held by the
// payment until the shopper is back or the payment runs out.
function api_storefront_confirm_page_start($order_id, $shopper, $checkout, $method, $driver, $return, $acceptance, $address) {

	$totals = $checkout['totals'];
	$figures = array(
		'subtotal'           => $totals['subtotal'],
		'discount'           => $totals['discount'],
		'tax'                => $totals['tax'],
		'shipping'           => $totals['shipping'],
		'gift_card_discount' => $totals['gift_card'],
		'surcharge'          => 0,
		'total'              => $totals['total']
	);

	api_storefront_pay_answer($order_id, $checkout, $method, pg_api_order_pay($order_id, array(
		'method'      => $method,
		'driver'      => $driver,
		'totals'      => $figures,
		'acceptance'  => $acceptance,
		'address'     => $address,
		'token'       => '',
		'return_to'   => $return,
		'app_id'      => (int)api_current_app()['id'],
		'customer_id' => (int)$shopper['user_id'],
		'request'     => pg_storefront_payment_request($order_id, $figures, api_storefront_shopper_address())
	)));

}
