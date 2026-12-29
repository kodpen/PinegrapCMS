<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The confirm of an order that is paid on a payment service's own page: the
 * payment is started and the answer says where the shopper goes on. The
 * order is placed when the shopper comes back
 * (includes/fn/storefront_payment.php). Only a service named in
 * api_storefront_payment_services() is started, and none is named yet.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(__DIR__) . '/return_hosts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/storefront_payment.php');

// The driver of a method that is paid on the service's own page and may be
// started by an application, '' for any other.
function api_storefront_confirm_page_driver($method) {

	$driver = ($method !== '') ? (string)pg_payment_order_driver($method) : '';

	return (isset(pg_storefront_payment_drivers()[$driver]) && in_array($driver, api_storefront_payment_services(), true)) ? $driver : '';

}

// Where the shopper goes on after the service's page, '' for the site's own.
function api_storefront_confirm_page_address($params) {

	$address = isset($params['return_address']) ? $params['return_address'] : '';

	if (($address === '') || ($address === null)) {

		return '';

	}

	$app = api_current_app();
	$checked = api_return_address_check($address, api_return_hosts_of($app['id'], $app['api_key']), $app['api_key']);

	if ($checked['refused'] !== '') {

		api_fail_validation(lang('The return address must be an https address on a host that Application Access lists for this application.'), 'return_address');

	}

	return $checked['address'];

}

// Starts the payment and answers where the shopper goes on. The cart stays
// held by the payment until the shopper is back or the payment runs out.
function api_storefront_confirm_page_start($shopper, $checkout, $method, $driver, $totals, $acceptance, $address, $return) {

	$order_id = (int)$shopper['order_id'];
	$started = pg_storefront_payment_start($order_id, $totals, $method, $driver, $acceptance, array(
		'user_id' => (int)$shopper['user_id'],
		'ip'      => api_storefront_shopper_address(),
		'stated'  => $address
	), $return);

	if ($started['url'] === '') {

		pg_stock_hold_release($order_id);
		api_storefront_cart_hold(api_storefront_cart_row($order_id));
		api_storefront_confirm_refuse('order_refused', $started['error'], $checkout);

	}

	api_ok(array(
		'id'             => $order_id,
		'order_number'   => null,
		'currency'       => $checkout['currency'],
		'email'          => $checkout['email'],
		'payment_method' => $method,
		'payment_status' => 'action_required',
		'next_action'    => array('type' => 'redirect', 'url' => $started['url']),
		'totals'         => $checkout['totals']
	), 202);

}
