<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Subscriptions across every customer: the recurring payments the store
// charges from stored cards (view_subscriptions.php), for a billing or
// support system that wants them all rather than one customer's.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(dirname(__FILE__)) . '/list_order.php');
require_once(dirname(__FILE__) . '/customers.php');
require_once(dirname(__FILE__) . '/orders.php');

// The rows an owner with the user role (3) reaches: the subscriptions of the
// customers in its contact groups, the rule of the customers routes
// (api_customer_owner_filter()); an account that is no contact is outside.
// Roles 0-2 reach every row.
function api_subscription_owner_filter($owner) {

	if ((int)$owner['role'] < 3) {

		return '';

	}

	return pg_contact_owner_sql($owner['id'], 'u.user_contact');

}

// The filters of the list as conditions, apart from the cursor, with the row
// rule of the owner last.
function api_subscriptions_where($params, $owner) {

	$where = array();

	// The router checked the enum; the list of stored statuses is the one the
	// screen filters by, so no escaping is needed.
	if (isset($params['status']) && in_array((string)$params['status'], pg_subscription_statuses(), true)) {

		$where[] = "s.status = '" . (string)$params['status'] . "'";

	}

	if (isset($params['customer_id'])) {

		$where[] = "u.user_contact = '" . (int)$params['customer_id'] . "'";

	}

	if (isset($params['product_id'])) {

		$where[] = "s.product_id = '" . (int)$params['product_id'] . "'";

	}

	if (isset($params['order_id'])) {

		$where[] = "s.order_id = '" . (int)$params['order_id'] . "'";

	}

	if (isset($params['updated_since'])) {

		$where[] = "s.updated_at >= '" . (int)$params['updated_since'] . "'";

	}

	$rule = api_subscription_owner_filter($owner);

	if ($rule !== '') {

		$where[] = $rule;

	}

	return $where;

}

// By when each was last changed, then by id, so updated_since walks forward
// without repeating a row, and a subscription whose status or charge moves
// comes round again at the end.
function api_subscriptions_list($params) {

	api_subscriptions_open_or_fail();

	$where = api_subscriptions_where($params, api_current_app()['owner']);

	// The oldest change first; sort=newest walks the same pair the other way.
	$descending = api_list_descending($params);

	$cursor = api_list_cursor($params, $descending);

	if ($cursor !== null) {

		$where[] = api_list_keyset_sql('s.updated_at', 's.id', $cursor, $descending);

	}

	$limit = (int)$params['limit'];

	$rows = pg_subscriptions_ready()
		? api_rows(api_customer_subscriptions_select_sql()
			. (empty($where) ? '' : ' WHERE ' . implode(' AND ', $where)) . "
			ORDER BY " . api_list_order_sql('s.updated_at', 's.id', $descending) . "
			LIMIT " . ($limit + 1))
		: array();

	$next = null;

	if (count($rows) > $limit) {

		array_pop($rows);

		$last = end($rows);

		$next = api_list_cursor_encode((int)$last['updated_at'], (int)$last['id'], $descending);

	}

	$out = array();

	$order_data = api_subscription_order_data_shown(api_current_scopes());

	foreach (api_subscription_rows_skip_ends(pg_subscription_rows_addresses(pg_subscription_rows_price_pending($rows))) as $row) {

		$out[] = api_subscription_present($row, $order_data);

	}

	api_ok_list($out, $limit, $next);

}

function api_subscriptions_get($params) {

	api_subscriptions_open_or_fail();

	$where = array("s.id = '" . (int)$params['id'] . "'");

	$rule = api_subscription_owner_filter(api_current_app()['owner']);

	if ($rule !== '') {

		$where[] = $rule;

	}

	$row = pg_subscriptions_ready()
		? api_row(api_customer_subscriptions_select_sql() . ' WHERE ' . implode(' AND ', $where) . ' LIMIT 1')
		: null;

	if ($row === null) {

		api_fail_not_found(lang('Subscription'));

	}

	$row['price_pending'] = pg_subscription_price_pending($row);

	$row = api_subscription_rows_skip_ends(pg_subscription_rows_addresses(array($row)))[0];

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_answers.php');

	$order_data = api_subscription_order_data_shown(api_current_scopes());

	api_ok(api_subscription_present($row, $order_data) + array(
		'answers' => api_subscription_answers($order_data ? pg_subscription_answers_rows($row['id']) : array(), $order_data)
	));

}

// The product form answers the next order carries, as an order's line gives
// its own; null for a key that reads no order data. $rows:
// pg_subscription_answers_rows(), all of one line.
function api_subscription_answers($rows, $order_data) {

	if ($order_data !== true) {

		return null;

	}

	$lines = array_values(api_order_item_answers_present($rows, api_order_answers_base()));

	return isset($lines[0]) ? $lines[0] : array();

}

// One subscription read alone: the list's fields and its answers.
function api_subscription_detail_schema() {

	return api_subscription_schema() + array('answers' => 'OrderAnswer[]?');

}
