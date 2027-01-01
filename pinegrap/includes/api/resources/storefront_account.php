<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a signed-in shopper reads and changes of their own account over the
 * storefront API: the profile and the orders. Whose they are comes from the
 * customer token alone; no parameter names a person. An order the website's
 * order history does not list is answered as one that does not exist.
 *
 * The answers are built key by key from the panel's shapes, never by taking
 * keys away: what is added to an order for the staff does not reach a shopper
 * by itself.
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
require_once(dirname(__FILE__) . '/storefront_customer.php');
require_once(dirname(__FILE__) . '/storefront_addresses_returns.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/member_profile.php');
require_once(dirname(__FILE__) . '/orders.php');

// The profile's fields by the name of the API, each with its column on the
// contact (timezone: on the account).
function api_storefront_profile_fields() {

	return array(
		'salutation'     => 'salutation',
		'first_name'     => 'first_name',
		'last_name'      => 'last_name',
		'suffix'         => 'suffix',
		'company'        => 'company',
		'title'          => 'title',
		'home_phone'     => 'home_phone',
		'mobile_phone'   => 'mobile_phone',
		'business_phone' => 'business_phone',
		'fax'            => 'business_fax',
		'address_1'      => 'business_address_1',
		'address_2'      => 'business_address_2',
		'city'           => 'business_city',
		'state'          => 'business_state',
		'zip'            => 'business_zip_code',
		'country'        => 'business_country',
		'timezone'       => 'timezone',
		'tax_number'     => 'tax_number',
		'tax_office'     => 'tax_office'
	);

}

// GET /storefront/customer
function api_storefront_customer_me($params) {

	$shopper = api_storefront_customer();

	api_ok(api_storefront_profile_present(api_storefront_profile_row($shopper['user_id'])));

}

// The account with its contact, or the 404 of an account removed meanwhile.
function api_storefront_profile_row($user_id) {

	$columns = array();

	foreach (api_storefront_profile_fields() as $column) {

		if ($column !== 'timezone') {

			$columns[] = 'contacts.' . $column;

		}

	}

	$row = api_row("SELECT user.user_id, user.user_username, user.user_email, user.timezone, " . implode(', ', $columns) . "
		FROM user
		LEFT JOIN contacts ON contacts.id = user.user_contact
		WHERE user.user_id = '" . (int)$user_id . "'
		LIMIT 1");

	if ($row === null) {

		api_fail_not_found(lang('Customer'));

	}

	return $row;

}

// An account without a contact has empty fields, as its profile form does. Pure.
function api_storefront_profile_present($row) {

	$text = function ($column) use ($row) {

		return isset($row[$column]) ? (string)$row[$column] : '';

	};

	return array(
		'id'             => (int)$row['user_id'],
		'username'       => $text('user_username'),
		'email'          => $text('user_email'),
		'salutation'     => $text('salutation'),
		'first_name'     => $text('first_name'),
		'last_name'      => $text('last_name'),
		'suffix'         => $text('suffix'),
		'company'        => $text('company'),
		'title'          => $text('title'),
		'home_phone'     => $text('home_phone'),
		'mobile_phone'   => $text('mobile_phone'),
		'business_phone' => $text('business_phone'),
		'fax'            => $text('business_fax'),
		'address' => array(
			'line_1'  => $text('business_address_1'),
			'line_2'  => $text('business_address_2'),
			'city'    => $text('business_city'),
			'state'   => $text('business_state'),
			'zip'     => $text('business_zip_code'),
			'country' => $text('business_country')
		),
		'timezone'       => pg_timezone_list_value($text('timezone')),
		'tax_number'     => $text('tax_number'),
		'tax_office'     => $text('tax_office')
	);

}

// POST /storefront/customer
//
// The website's own check and write (includes/fn/member_profile.php). The
// values reach it as the form's do, on a liveform, which this entry point
// keeps for the request alone.
function api_storefront_customer_update($params) {

	$shopper = api_storefront_customer();
	$fields = array_intersect_key(api_storefront_profile_fields(), array_filter($params, 'is_string'));

	if (empty($fields)) {

		api_fail_validation(lang('No writable field was sent.'));

	}

	// Still there, or 404, before anything is judged.
	$row = api_storefront_profile_row($shopper['user_id']);

	$errors = array();

	// The form offers these two as lists; it drops a value that is on neither.
	if (isset($fields['salutation']) && ($params['salutation'] !== '') && (pg_salutation_value($params['salutation']) === '')) {

		$errors[] = api_field_error('salutation', 'invalid', lang(array(
			'string' => '{var:1} must be one of: {var:2}',
			'vars'   => array('salutation', implode(', ', array_filter(get_salutation_options(), 'strlen')))
		)));

	}

	if (isset($fields['country']) && ($params['country'] !== '')) {

		$code = api_value("SELECT code FROM countries WHERE code = '" . escape($params['country']) . "' ORDER BY id ASC LIMIT 1");

		if (!$code) {

			$errors[] = api_field_error('country', 'invalid', lang('The country is not one of the store\'s countries.'));

		} else {

			$params['country'] = (string)$code;

		}

	}

	$state = api_storefront_state_kept($params, $fields, $row['business_country'] ?? '', $row['business_state'] ?? '', $errors);

	if ($state !== null) {

		$params['state'] = $state;
		$fields['state'] = api_storefront_profile_fields()['state'];

	}

	require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');

	$form = new liveform('my_account_profile');

	foreach ($fields as $name => $column) {

		$form->assign_field_value($column, $params[$name]);

	}

	$controls = array_values($fields);

	if (!pg_member_profile_check($form, $controls)) {

		$errors = array_merge($errors, api_storefront_profile_errors($form->field_error_texts()));

	}

	if (!empty($errors)) {

		$form->remove();

		api_fail_field_errors($errors);

	}

	api_dry_run_stop('updated', 'customer', array('id' => (int)$shopper['user_id'], 'fields' => array_keys($fields)));

	$saved = pg_member_profile_save($form, $shopper['user_id'], $controls);

	$form->remove();

	if ($saved <= 0) {

		api_fail_server();

	}

	log_activity(lang(array(
		'string' => 'customer updated their account through an application ({var:1})',
		'vars'   => api_storefront_app_name(api_current_app())
	)), api_storefront_username($shopper['user_id']));

	api_ok(api_storefront_profile_present(api_storefront_profile_row($shopper['user_id'])));

}

// What the form marked, by the names the caller sent. Pure.
function api_storefront_profile_errors($texts) {

	$names = array_flip(api_storefront_profile_fields());
	$errors = array();

	foreach ((array)$texts as $column => $message) {

		$errors[] = api_field_error(isset($names[$column]) ? $names[$column] : $column, 'invalid',
			($message !== '') ? $message : lang('The value is not valid.'));

	}

	return $errors;

}

// GET /storefront/customer/orders, newest first.
function api_storefront_customer_orders($params) {

	$shopper = api_storefront_customer();
	$where = array(pg_order_history_sql($shopper['user_id']));
	$cursor = null;

	if (isset($params['cursor']) && ($params['cursor'] !== '')) {

		$parts = api_orders_cursor_parts($params['cursor'], 'placed_desc');
		$cursor = ($parts === null) ? null : api_cursor_decode($parts);

		if ($cursor === null) {

			api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');

		}

	}

	$limit = isset($params['limit']) ? (int)$params['limit'] : 20;
	$rows = api_rows(api_orders_list_sql($where, 'placed_desc', $cursor, $limit));
	$next_cursor = null;

	if (count($rows) > $limit) {

		array_pop($rows);

		$last = $rows[count($rows) - 1];
		$next_cursor = api_orders_cursor_mark('placed_desc') . api_cursor_encode($last['order_date'], $last['id']);

	}

	$total = null;

	if (!empty($params['include_count'])) {

		$total = (int)api_value("SELECT COUNT(*) FROM orders WHERE " . $where[0]);

	}

	$out = array();

	foreach ($rows as $row) {

		$out[] = api_storefront_order_list_present(api_order_present($row), pg_order_customer_state_of($row));

	}

	api_ok_list($out, $limit, $next_cursor, $total);

}

// One order of the list, from api_order_present() and the state its buyer
// reads (pg_order_customer_state_of()). Pure.
function api_storefront_order_list_present($order, $state) {

	return array(
		'id'             => $order['id'],
		'order_number'   => $order['order_number'],
		'status'         => $order['status'],
		'state'          => array('text' => (string)$state['text'], 'stage' => (string)$state['stage']),
		'placed_at'      => $order['placed_at'],
		'placed_at_unix' => $order['placed_at_unix'],
		'currency'       => $order['currency'],
		'total'          => $order['totals']['total']
	);

}

// GET /storefront/customer/orders/{number}
function api_storefront_customer_order($params) {

	$shopper = api_storefront_customer();

	$row = api_storefront_order_row($shopper['user_id'], $params['number']);
	$order = api_order_full((int)$row['id']);

	if ($order === null) {

		api_fail_not_found(lang('Order'));

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_note.php');
	require_once(dirname(__FILE__) . '/storefront_proofs.php');
	require_once(dirname(__FILE__) . '/order_payment_refund.php');

	$id = (int)$row['id'];
	$order['reference_code'] = (string)$row['reference_code'];
	$order['note'] = pg_order_note($id);
	$order['state'] = pg_order_customer_state_of($row);
	$order['withdrawal'] = pg_legal_withdrawal_of_order($id);
	$order['payment'] = api_storefront_order_due($order['payment'], api_order_payment_read($id));
	$order['payment']['shown'] = pg_order_payment_method_shown($row);
	$order['payment']['card'] = (string)_pg_mask_order_card_number((string)$row['card_number']);

	$titles = api_storefront_order_titles($id);
	$order += api_storefront_order_returns($id, $titles);
	$order['proofs'] = api_storefront_order_proofs($row, $params['number']);

	api_ok(api_storefront_order_present($order, $titles, api_storefront_order_days($order)));

}

// The payment of an order with what its buyer still has to pay. The payment
// of an exchange order counts as made only once its difference is paid: its
// paid_at is the day it was made, whatever is open. $row:
// api_order_payment_read(). Pure but for the goods given back.
function api_storefront_order_due($payment, $row) {

	$payment['amount_due'] = null;

	if ($payment['awaiting_payment'] !== null) {

		$payment['amount_due'] = $payment['awaiting_payment'] ? api_money(pg_order_amount_due($row)) : 0;

	}

	if (pg_order_exchange_unpaid($row)) {

		$payment['paid_at'] = null;

	}

	return $payment;

}

// An order of the shopper by its number, or the 404. The condition is the
// list's, so another person's order, a cart and a number nobody has are one
// answer.
function api_storefront_order_row($user_id, $number) {

	$row = api_row("SELECT orders.id, orders.status, orders.total, orders.payment_method, orders.transaction_id, orders.order_date,
			orders.reference_code, orders.card_type, orders.card_number
		FROM orders
		WHERE " . pg_order_history_sql($user_id) . "
			AND (orders.order_number = '" . (int)$number . "')
		ORDER BY orders.id DESC
		LIMIT 1");

	if ($row === null) {

		api_fail_not_found(lang('Order'));

	}

	return $row;

}

// The title the website prints for each line, by line id.
function api_storefront_order_titles($order_id) {

	$titles = array();

	foreach (api_rows("SELECT order_items.id, order_items.product_name, " . pg_order_line_title_sql() . " AS short_description
		FROM order_items
		LEFT JOIN products ON products.id = order_items.product_id
		WHERE order_items.order_id = '" . (int)$order_id . "'") as $row) {

		$titles[(int)$row['id']] = (string)pg_product_store_name($row['short_description'], $row['product_name']);

	}

	return $titles;

}

// The days the order page shows for each recipient, by shipment id: the
// checkout's estimate while something is on its way or left to ship, the day
// the last goods arrived after it (pg_sw_order_recipient_days()). A
// cancelled order ships nothing, so it has no estimate.
function api_storefront_order_days($order) {

	pg_widget_load('order_lists');
	$lines = array();

	foreach (api_rows("SELECT ship_to_id, quantity, shipped_quantity, show_shipped_quantity
		FROM order_items
		WHERE order_id = '" . (int)$order['id'] . "' AND ship_to_id > 0") as $line) {

		$lines[(int)$line['ship_to_id']][] = $line;

	}

	$days = array();

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_line_state.php');
	$back_orders = pg_pack_back_order_addresses(array_column($order['shipments'], 'id'));
	$waits = pg_sw_order_addresses_wait(array_column($order['shipments'], 'id'));

	foreach ($order['shipments'] as $shipment) {

		$own = isset($lines[$shipment['id']]) ? $lines[$shipment['id']] : array();
		$parcels = array();

		foreach ($shipment['parcels'] as $parcel) {

			$parcels[] = array(
				'status'       => (string)$parcel['status'],
				'delivered_at' => ($parcel['delivered_at'] === null) ? 0 : (int)strtotime($parcel['delivered_at'])
			);

		}

		$shown = pg_sw_order_recipient_days(
			array('arrival_date' => (string)$shipment['requested_arrival'], 'delivery_date' => (string)$shipment['delivery_date']),
			($waits[$shipment['id']] ?? array()) + array('back_order' => isset($back_orders[$shipment['id']]), 'ship_date' => (string)($shipment['ship_date'] ?? ''), 'parcels' => $parcels, 'lines' => $own, 'shipped_quantity' => array_sum(array_column($own, 'shipped_quantity')),
				'told' => (($shipment['delivered_at'] ?? null) === null) ? 0 : (int)strtotime($shipment['delivered_at'])));

		$days[$shipment['id']] = array(
			'estimated_arrival' => (($shown['arrival_date'] !== '') && ($order['status'] !== 'cancelled')) ? $shown['arrival_date'] : null,
			'delivered_on'      => ($shown['delivery_date'] !== '') ? $shown['delivery_date'] : null
		);

	}

	return $days;

}

// One order as its buyer reads it, from api_order_full() and what the handler
// added to it. $titles: api_storefront_order_titles(); $days:
// api_storefront_order_days(). Every key is named here. Pure.
function api_storefront_order_present($order, $titles, $days) {

	$customer = $order['customer'];
	$payment = $order['payment'];

	$out = api_storefront_order_list_present($order, $order['state']);
	unset($out['total']);

	$out += array(
		'reference_code' => $order['reference_code'],
		'customer' => array(
			'first_name' => $customer['first_name'],
			'last_name'  => $customer['last_name'],
			'email'      => $customer['email'],
			'company'    => $customer['company'],
			'phone'      => $customer['phone']
		),
		'billing_address' => api_storefront_pick($order['billing_address'], array('line_1', 'line_2', 'city', 'state', 'zip', 'country')),
		'totals'  => api_storefront_pick($order['totals'], api_order_money_fields()),
		'tax_lines' => $order['tax_lines'],
		'payment' => array(
			'method'           => $payment['shown'],
			'paid_with'        => $payment['paid_with'],
			'card'             => $payment['card'],
			'installments'     => $order['payment_installment'],
			'paid_at'          => $payment['paid_at'],
			'awaiting_payment' => $payment['awaiting_payment'],
			'amount_due'       => $payment['amount_due']
		),
		'offer_code'          => $order['offer_code'],
		'note'                => $order['note'],
		'cancelled_at'        => $order['cancelled_at'],
		'cancellation_reason' => $order['cancellation_reason'],
		'refunded_amount'     => $order['refunded_amount'],
		'withdrawal'          => ($order['withdrawal'] === null) ? null : api_storefront_pick($order['withdrawal'], array('deadline', 'estimated', 'open')),
		'return_options'      => $order['return_options'],
		'returns'             => $order['returns'],
		'items'               => array(),
		'shipments'           => array()
	);

	$shown = array();

	foreach ($order['shipments'] as $shipment) {

		// A recipient whose address was never finished is on no page.
		if (!$shipment['complete']) {

			continue;

		}

		$shown[$shipment['id']] = true;
		$parcels = array();

		foreach ($shipment['parcels'] as $parcel) {

			$parcels[] = api_storefront_pick($parcel, array('number', 'carrier', 'carrier_name', 'tracking_url', 'status', 'shipped_at', 'delivered_at'));

		}

		$out['shipments'][] = array(
			'id'        => $shipment['id'],
			'name'      => $shipment['name'],
			'recipient' => api_storefront_pick($shipment['recipient'], array('salutation', 'first_name', 'last_name', 'company', 'phone')),
			'address'   => api_storefront_pick($shipment['address'], array('line_1', 'line_2', 'district', 'city', 'state', 'zip', 'country')),
			'method'    => $shipment['method']['name'],
			'shipping'  => $shipment['shipping'],
			'estimated_arrival' => isset($days[$shipment['id']]) ? $days[$shipment['id']]['estimated_arrival'] : null,
			'delivered_on'      => isset($days[$shipment['id']]) ? $days[$shipment['id']]['delivered_on'] : null,
			'parcels'   => $parcels
		);

	}

	foreach ($order['items'] as $item) {

		$components = array();

		// A bundle's products by the names they were sold under.
		foreach ($item['components'] as $component) {

			$components[] = array(
				'product_id' => $component['product_id'],
				'name'       => $component['product_title'],
				'quantity'   => $component['quantity']
			);

		}

		$answers = array();

		foreach ($item['answers'] as $answer) {

			$answers[] = array(
				'unit'  => $answer['unit'],
				'label' => ($answer['label'] !== null) ? $answer['label'] : $answer['name'],
				'value' => $answer['value'],
				'file_url' => ($answer['file'] === null) ? null : $answer['file']['url']
			);

		}

		$out['items'][] = array(
			'id'          => $item['id'],
			'product_id'  => $item['product_id'],
			'sku'         => $item['name'],
			'name'        => isset($titles[$item['id']]) ? $titles[$item['id']] : $item['name'],
			'quantity'    => $item['quantity'],
			'price'       => $item['price'],
			'tax'         => $item['tax'],
			'tax_lines'   => $item['tax_lines'],
			'shipment_id' => isset($shown[(int)$item['ship_to_id']]) ? $item['ship_to_id'] : null,
			'access_from' => $item['access_from'],
			'answers'     => $answers,
			'components'  => $components,
			'proof'       => isset($order['proofs'][$item['id']]) ? $order['proofs'][$item['id']] : null
		);

	}

	return $out;

}

// The named keys of a row, in the order named. Pure.
function api_storefront_pick($row, $keys) {

	$out = array();

	foreach ($keys as $key) {

		$out[$key] = isset($row[$key]) ? $row[$key] : null;

	}

	return $out;

}

/* ----- Response shapes ---------------------------------------------------- */

function api_storefront_customer_schema() {

	return array(
		'id'             => 'integer',
		'username'       => 'string',
		'email'          => 'string',
		'salutation'     => 'string',
		'first_name'     => 'string',
		'last_name'      => 'string',
		'suffix'         => 'string',
		'company'        => 'string',
		'title'          => 'string',
		'home_phone'     => 'string',
		'mobile_phone'   => 'string',
		'business_phone' => 'string',
		'fax'            => 'string',
		'address' => array(
			'line_1'  => 'string',
			'line_2'  => 'string',
			'city'    => 'string',
			'state'   => 'string',
			'zip'     => 'string',
			'country' => 'string'
		),
		'timezone'       => 'string',
		'tax_number'     => 'string',
		'tax_office'     => 'string'
	);

}

function api_storefront_order_list_schema() {

	return array(
		'id'             => 'integer',
		'order_number'   => 'string?',
		'status'         => 'string',
		'state'          => array('text' => 'string', 'stage' => 'string'),
		'placed_at'      => 'datetime?',
		'placed_at_unix' => 'integer',
		'currency'       => 'string',
		'total'          => 'integer'
	);

}

function api_storefront_order_schema() {

	$full = api_order_schema();
	$schema = api_storefront_order_list_schema();
	unset($schema['total']);

	return $schema + array(
		'reference_code' => 'string',
		'customer' => array(
			'first_name' => 'string?',
			'last_name'  => 'string?',
			'email'      => 'string?',
			'company'    => 'string?',
			'phone'      => 'string?'
		),
		'billing_address' => $full['billing_address'],
		'totals'  => $full['totals'],
		'tax_lines' => $full['tax_lines'],
		'payment' => array(
			'method'           => 'string',
			'paid_with'        => 'string',
			'card'             => 'string',
			'installments'     => 'integer',
			'paid_at'          => 'datetime?',
			'awaiting_payment' => 'boolean?',
			'amount_due'       => 'integer?'
		),
		'offer_code'          => 'string',
		'note'                => 'string',
		'cancelled_at'        => 'datetime?',
		'cancellation_reason' => 'string?',
		'refunded_amount'     => 'integer?',
		'withdrawal'          => 'StorefrontWithdrawal?',
		'return_options'      => 'StorefrontReturnOptions?',
		'returns'             => 'StorefrontReturn[]',
		'items' => array(array(
			'id'          => 'integer',
			'product_id'  => 'integer?',
			'sku'         => 'string',
			'name'        => 'string',
			'quantity'    => 'integer',
			'price'       => 'integer',
			'tax'         => 'integer',
			'tax_lines'   => $full['tax_lines'],
			'shipment_id' => 'integer?',
			'access_from' => 'date?',
			'answers'     => array(array(
				'unit'     => 'integer',
				'label'    => 'string',
				'value'    => 'string',
				'file_url' => 'string?'
			)),
			'components'  => array(array(
				'product_id' => 'integer',
				'name'       => 'string?',
				'quantity'   => 'integer'
			)),
			'proof'       => 'StorefrontOrderProof?'
		)),
		'shipments' => array(array(
			'id'        => 'integer',
			'name'      => 'string',
			'recipient' => $full['shipments'][0]['recipient'],
			'address'   => $full['shipments'][0]['address'],
			'method'    => 'string?',
			'shipping'  => 'integer',
			'estimated_arrival' => 'date?',
			'delivered_on'      => 'date?',
			'parcels'   => array(array(
				'number'       => 'string',
				'carrier'      => 'string?',
				'carrier_name' => 'string?',
				'tracking_url' => 'string?',
				'status'       => 'string',
				'shipped_at'   => 'datetime?',
				'delivered_at' => 'datetime?'
			))
		))
	);

}

function api_storefront_withdrawal_schema() {

	return array(
		'deadline'  => 'date',
		'estimated' => 'boolean',
		'open'      => 'boolean'
	);

}
