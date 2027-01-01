<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A customer of the storefront API whose cart is closed by a payment only the
 * store can settle: its charge got no answer and the service cannot be asked
 * (payment_unanswered.php). Which orders those are, the cart the customer
 * goes on with, and what the cart's answers tell of the payment.
 *
 * Everything here only reads: such an order stays as it is, unlocked, until
 * the staff have looked. Loaded by storefront_cart.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_under_payment.php');

// The customer's carts that wait for the store, newest payment first: order
// id => at (when the charge was sent), payment, total. None for a guest: whose
// order it is, is known of an account alone.
function api_storefront_cart_waiting($user_id) {

	$waiting = array();

	foreach (((int)$user_id > 0) ? api_rows("SELECT id, transaction_id, total FROM orders
		WHERE (user_id = '" . (int)$user_id . "') AND (status = 'incomplete') AND (IFNULL(order_number, 0) = 0)"
		. (pg_schema_has('orders', 'type') ? " AND (type IN ('', 'online'))" : '') . "
			AND (transaction_id LIKE 'unanswered-%')") : array() as $row) {

		if (pg_order_under_payment_left($row['transaction_id'], time())) {

			$waiting[(int)$row['id']] = array(
				'at'      => pg_payment_unanswered_read($row['transaction_id'])['at'],
				'payment' => (string)$row['transaction_id'],
				'total'   => (int)$row['total']
			);

		}

	}

	uasort($waiting, function ($one, $other) { return $other['at'] - $one['at']; });

	return $waiting;

}

// The cart the customer has used since the last of those charges was sent,
// null for none: one with a product first, as the website chooses. An older
// cart is not taken up again by itself, as on the website.
function api_storefront_cart_since($user_id, $waiting) {

	$first = reset($waiting);

	return api_row("SELECT id FROM orders
		WHERE (user_id = '" . (int)$user_id . "') AND (user_id > 0) AND (status = 'incomplete') AND (IFNULL(order_number, 0) = 0) AND (order_date > 0)"
		. (pg_schema_has('orders', 'type') ? " AND (type IN ('', 'online'))" : '') . "
			AND (id NOT IN (" . implode(', ', array_map('intval', array_keys($waiting))) . "))
			AND (last_modified_timestamp >= '" . max((int)$first['at'], time() - PG_CART_SAVED_LIFETIME) . "')
		ORDER BY EXISTS (SELECT 1 FROM order_items WHERE (order_items.order_id = orders.id)" . pg_order_item_active_sql() . ") DESC, last_modified_timestamp DESC, id DESC
		LIMIT 1");

}

// Whether the start of a cart leaves the customer's own to the store and
// begins another: theirs waits, they have used none since, and no guest's cart
// with a product comes with the call to become theirs. Under the lock of the
// customer's first cart.
function api_storefront_cart_starts_beside($shopper) {

	if ($shopper['kind'] !== 'customer') {

		return false;

	}

	$guest = api_storefront_cart_of_token();

	if (($guest !== null) && api_storefront_cart_filled($guest['id'])) {

		return false;

	}

	api_storefront_cart_customer_lock($shopper['user_id']);
	$own = api_storefront_cart_of_customer($shopper['user_id']);

	return ($own !== null) && isset(api_storefront_cart_waiting($shopper['user_id'])[(int)$own['id']]);

}

// The payments that wait, as the cart's answer tells them to their own
// customer: the website's sentence, when, how much and for what. Neither the
// order nor the service is named. The amount is null for a charge sent before
// orders kept it.
function api_storefront_cart_waiting_payments($user_id) {

	$payments = array();

	foreach (api_storefront_cart_waiting($user_id) as $order_id => $waits) {

		$lines = array();

		foreach (api_rows("SELECT order_items.product_name, order_items.quantity, " . pg_order_line_title_sql() . " AS short_description
			FROM order_items
			LEFT JOIN products ON products.id = order_items.product_id
			WHERE (order_items.order_id = '" . $order_id . "')" . pg_order_item_active_sql('order_items') . "
			ORDER BY order_items.id") as $row) {

			$lines[] = array('name' => pg_tr_data_text(pg_product_store_name($row['short_description'], $row['product_name'])), 'quantity' => (int)$row['quantity']);

		}

		$payments[] = array(
			'message'      => pg_order_under_payment_sentence(true, $waits['payment'], time()),
			'sent_at'      => api_time($waits['at']),
			'sent_at_unix' => $waits['at'],
			'amount'       => ($waits['total'] > 0) ? api_money($waits['total']) : null,
			// These services take the shop's own currency alone.
			'currency'     => BASE_CURRENCY_CODE,
			'lines'        => $lines
		);

	}

	return $payments;

}
