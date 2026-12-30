<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A signed-in shopper's address book and their return requests over the
 * storefront API. Whose they are comes from the customer token alone. What
 * is not the shopper's own is answered as what does not exist.
 *
 * The website's own functions check and write: includes/fn/address_book.php
 * and includes/fn/return_customer.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(__FILE__) . '/storefront_customer.php');
require_once(dirname(__FILE__) . '/storefront_account.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/address_book.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_customer.php');

/* ----- Address book ------------------------------------------------------- */

// The fields of an address by the name of the API, each with its column.
function api_storefront_address_fields() {

	return array(
		'ship_to_name' => 'ship_to_name',
		'salutation'   => 'salutation',
		'first_name'   => 'first_name',
		'last_name'    => 'last_name',
		'company'      => 'company',
		'address_1'    => 'address_1',
		'address_2'    => 'address_2',
		'city'         => 'city',
		'state'        => 'state',
		'zip'          => 'zip_code',
		'country'      => 'country',
		'phone'        => 'phone_number',
		'address_type' => 'address_type'
	);

}

// The shopper's addresses, or the one named, each with the subscriptions
// delivered there. In the order of the website.
function api_storefront_address_rows($user_id, $id = 0) {

	return (array)pg_subscription_address_book_uses(api_rows("SELECT id, " . implode(', ', api_storefront_address_fields()) . "
		FROM address_book
		WHERE (user = '" . (int)$user_id . "') AND (user > 0)" . (($id > 0) ? " AND (id = '" . (int)$id . "')" : '') . "
		ORDER BY ship_to_name, id"), $user_id);

}

// One address of the shopper, or the 404 of one that is not theirs.
function api_storefront_address_row($user_id, $id) {

	$rows = ((int)$id > 0) ? api_storefront_address_rows($user_id, (int)$id) : array();

	if (empty($rows)) {

		api_fail_not_found(lang('Address'));

	}

	return $rows[0];

}

// Pure.
function api_storefront_address_present($row) {

	return array(
		'id'           => (int)$row['id'],
		'ship_to_name' => (string)$row['ship_to_name'],
		'salutation'   => (string)$row['salutation'],
		'first_name'   => (string)$row['first_name'],
		'last_name'    => (string)$row['last_name'],
		'company'      => (string)$row['company'],
		'phone'        => (string)$row['phone_number'],
		'address' => array(
			'line_1'  => (string)$row['address_1'],
			'line_2'  => (string)$row['address_2'],
			'city'    => (string)$row['city'],
			'state'   => (string)$row['state'],
			'zip'     => (string)$row['zip_code'],
			'country' => (string)$row['country']
		),
		'address_type'  => ((string)$row['address_type'] !== '') ? (string)$row['address_type'] : null,
		'subscriptions' => isset($row['subscriptions']) ? array_map('strval', $row['subscriptions']) : array()
	);

}

// GET /storefront/customer/addresses
function api_storefront_customer_addresses($params) {

	$shopper = api_storefront_customer();
	$rows = array_map('api_storefront_address_present', api_storefront_address_rows($shopper['user_id']));

	api_ok_list($rows, count($rows), null, count($rows));

}

// POST /storefront/customer/addresses and /storefront/customer/addresses/{id}
//
// A change is judged as the address it leaves behind: the stored entry with
// the sent fields over it. Only the sent fields are written.
function api_storefront_customer_address_save($params) {

	$shopper = api_storefront_customer();
	$user_id = (int)$shopper['user_id'];
	$id = isset($params['id']) ? (int)$params['id'] : 0;
	$stored = ($id > 0) ? api_storefront_address_row($user_id, $id) : array();
	$fields = array_intersect_key(api_storefront_address_fields(), array_filter($params, 'is_string'));

	if (empty($fields)) {

		api_fail_validation(lang('No writable field was sent.'));

	}

	// The website's form takes its values without the blanks around them.
	foreach (array_keys($fields) as $name) {

		$params[$name] = trim($params[$name]);

	}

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

	$state = api_storefront_state_kept($params, $fields, $stored['country'] ?? '', $stored['state'] ?? '', $errors);

	if ($state !== null) {

		$params['state'] = $state;
		$fields['state'] = api_storefront_address_fields()['state'];

	}

	require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');

	$form = new liveform('update_address_book');

	foreach (api_storefront_address_fields() as $name => $column) {

		$form->assign_field_value($column, isset($fields[$name]) ? $params[$name] : (isset($stored[$column]) ? (string)$stored[$column] : ''));

	}

	$controls = array_values($fields);
	$address_type = isset($fields['address_type']) ? 1 : 0;

	if (!pg_address_book_check($form, api_storefront_address_judged($controls, $id), $user_id, $id, $address_type)) {

		$errors = array_merge($errors, api_storefront_address_errors($form->field_error_texts(), array_column($errors, 'field')));

	}

	if (!empty($errors)) {

		$form->remove();

		api_fail_field_errors($errors);

	}

	api_dry_run_stop(($id > 0) ? 'updated' : 'created', 'address', array_filter(array('id' => $id)) + array('fields' => array_keys($fields)));

	$saved = pg_address_book_save($form, $controls, $user_id, $id, $address_type);

	$form->remove();

	if ($saved <= 0) {

		api_fail_server();

	}

	api_storefront_address_log($user_id);

	api_ok(api_storefront_address_present(api_storefront_address_row($user_id, $saved)), ($id > 0) ? 200 : 201);

}

// The state an address is to keep after a change: its code where the shop lists
// the country's states. The website offers them as a list, and taxes and
// shipping zones compare codes. null: the state is not touched. A state that
// is on no list is refused in $errors when the call brings it, or brings the
// country it is not of; one kept from before blocks no other change.
function api_storefront_state_kept($params, $fields, $stored_country, $stored_state, &$errors) {

	$country = isset($fields['country']) ? $params['country'] : (string)$stored_country;
	$state = isset($fields['state']) ? $params['state'] : (string)$stored_state;
	$changed = ($country !== (string)$stored_country) || ($state !== (string)$stored_state);

	if (($country === '') || ($state === '') || (!isset($fields['state']) && !$changed) || in_array('country', array_column($errors, 'field'), true)) {

		return null;

	}

	$code = pg_state_code_among(api_rows("SELECT states.code, states.name FROM states
		INNER JOIN countries ON countries.id = states.country_id
		WHERE countries.code = '" . escape($country) . "'
		ORDER BY states.id ASC"), $state);

	if (($code === null) && $changed) {

		$errors[] = api_field_error('state', 'invalid', lang('The state is not one of the country\'s states in the store.'));

	}

	return $code;

}

// The columns whose presence is asked for: every one of a new address (null),
// the sent ones of a change. A country decides whether a state and a postal
// code are needed, so a new country asks for them again. Pure.
function api_storefront_address_judged($controls, $id) {

	if ((int)$id <= 0) {

		return null;

	}

	return in_array('country', $controls, true) ? array_values(array_unique(array_merge($controls, array('state', 'zip_code')))) : $controls;

}

// What the form marked, by the names the caller sent; $told: the fields that
// have their sentence already. Pure.
function api_storefront_address_errors($texts, $told = array()) {

	$names = array_flip(api_storefront_address_fields());
	$errors = array();

	foreach ((array)$texts as $column => $message) {

		$name = isset($names[$column]) ? $names[$column] : (string)$column;

		if (!in_array($name, $told, true)) {

			$errors[] = api_field_error($name, 'invalid', ($message !== '') ? $message : lang('The value is not valid.'));

		}

	}

	return $errors;

}

// POST /storefront/customer/addresses/{id}/delete
function api_storefront_customer_address_delete($params) {

	$shopper = api_storefront_customer();
	$row = api_storefront_address_present(api_storefront_address_row($shopper['user_id'], $params['id']));

	api_dry_run_stop('deleted', 'address', array('id' => $row['id'], 'ship_to_name' => $row['ship_to_name'], 'subscriptions' => $row['subscriptions']));

	if (!pg_address_book_delete($row['id'], $shopper['user_id'])) {

		api_fail_server();

	}

	api_storefront_address_log($shopper['user_id']);

	api_ok(array('id' => $row['id'], 'deleted' => true, 'subscriptions' => $row['subscriptions']));

}

function api_storefront_address_log($user_id) {

	log_activity(pg_log_lang(array(
		'string' => 'customer changed their address book through an application ({var:1})',
		'vars'   => array(api_storefront_app_name(api_current_app()))
	)), api_storefront_username($user_id));

}

/* ----- Returns ------------------------------------------------------------ */

// What the shopper may still ask back of an order and what became of what
// they asked, for the order's answer: return_options and returns. $titles:
// api_storefront_order_titles().
function api_storefront_order_returns($order_id, $titles) {

	return api_storefront_returns_present(pg_return_customer_view($order_id), pg_returns_of_order($order_id), $titles,
		pg_return_reasons(), URL_SCHEME . HOSTNAME);

}

// $view: pg_return_customer_view(); $rows: pg_returns_of_order(), the rows it
// was made from and in its order; $site: what a path of the site is put
// behind. Every key is named here. Pure.
function api_storefront_returns_present($view, $rows, $titles, $reasons, $site) {

	$options = null;

	if ($view['enabled']) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exempt.php');

		$options = array('open' => (bool)$view['can_request'], 'reasons' => array(), 'shipments' => array());

		foreach ($reasons as $code => $label) {

			$options['reasons'][] = array('code' => (string)$code, 'label' => (string)$label, 'note_required' => ($code === 'other'), 'shop_fault' => pg_return_reason_is_fault($code));

		}

		foreach ($view['deliveries'] as $delivery) {

			$items = array();

			foreach ($delivery['lines'] as $line) {

				$pieces = array();

				foreach (pg_return_pieces_open($line) as $piece) {

					$pieces[] = array('number' => (int)$piece, 'label' => pg_return_piece_label($line, $piece));

				}

				$exchanges = array();

				foreach (isset($line['exchanges']) ? $line['exchanges'] : array() as $offer) {

					$exchanges[] = array('product_id' => $offer['product_id'], 'label' => $offer['label'], 'price_difference' => $offer['difference']);

				}

				$kept = array();

				foreach ($line['kept_parts'] ?? array() as $part) {

					$kept[] = array('product_id' => (int)$part['product_id'], 'name' => (string)$part['name'], 'returnable' => (int)$part['open']);

				}

				$items[] = array(
					'order_item_id' => (int)$line['id'],
					'name'          => isset($titles[$line['id']]) ? $titles[$line['id']] : (string)$line['name'],
					'quantity'      => (int)$line['quantity'],
					'exchanges'     => $exchanges,
					'returnable'    => (int)$line['returnable'],
					'kept_parts'    => $kept,
					'withdrawal_exempt'       => ((string)($line['exempt'] ?? '') !== '') ? (string)$line['exempt'] : null,
					'withdrawal_exempt_label' => ((string)($line['exempt'] ?? '') !== '') ? pg_withdrawal_line_reason($line['exempt']) : null,
					'sent'          => isset($line['sent']) ? (int)$line['sent'] : null,
					'pieces'        => $pieces
				);

			}

			$options['shipments'][] = array(
				'shipment_id' => (int)$delivery['ship_to_id'],
				'until'       => (string)$delivery['deadline'],
				'shipping'    => (string)$delivery['shipping'],
				'items'       => $items
			);

		}

	}

	$returns = array();

	foreach (array_values($view['returns']) as $at => $shown) {

		$row = $rows[$at];
		$items = array();

		foreach (array_values($row['items']) as $index => $item) {

			$line = (int)$item['order_item_id'];
			$kept = array();

			// The parts of a set the shopper kept, in the order of the row's lines.
			foreach (isset($shown['lines'][$index]['kept']) ? $shown['lines'][$index]['kept'] : array() as $part) {

				$kept[] = array('product_id' => (int)$part['product_id'], 'name' => (string)$part['name'], 'quantity' => (int)$part['units']);

			}

			// The kept parts of a set that come back with this return.
			$parts = array();

			foreach ($item['coming'] ?? array() as $part) {

				$parts[] = array('product_id' => (int)$part['product_id'], 'name' => (string)$part['name'], 'quantity' => (int)$part['quantity']);

			}

			$items[] = array(
				'order_item_id' => $line,
				'name'          => isset($titles[$line]) ? $titles[$line] : (string)$item['name'],
				'quantity'      => (int)$item['quantity'],
				'exchange_product_id' => !empty($item['exchange_product_id']) ? (int)$item['exchange_product_id'] : null,
				'exchange'      => !empty($item['exchange']) ? (string)$item['exchange'] : null,
				'kept'          => $kept,
				'parts'         => $parts
			);

		}

		$returns[] = array(
			'id'                => (int)$shown['id'],
			'shipment_id'       => (int)$row['ship_to_id'],
			'status'            => (string)$shown['status'],
			'status_label'      => (string)$shown['status_label'],
			'requested_at'      => api_time($row['requested_at']),
			'requested_at_unix' => (int)$row['requested_at'],
			'items'             => $items,
			'reason'            => (string)$row['reason'],
			'reason_label'      => (string)$shown['reason_label'],
			'customer_note'     => (string)$shown['customer_note'],
			'decision_note'     => (string)$shown['decision_note'],
			'carrier'           => (string)$shown['carrier'],
			'carrier_code'      => (string)$shown['carrier_code'],
			'tracking_number'   => (string)$shown['tracking_number'],
			'send_to'           => isset($shown['send_to']) ? (string)$shown['send_to'] : '',
			'shipping'          => isset($shown['shipping']) ? (string)$shown['shipping'] : '',
			'refund_deadline'   => ($shown['refund_deadline'] !== '') ? (string)$shown['refund_deadline'] : null,
			'can_withdraw'      => (bool)$shown['can_withdraw'],
			'can_mark_sent'     => (bool)$shown['can_mark_sent'],
			'label_url'         => ($shown['label_url'] !== '') ? $site . $shown['label_url'] : null
		);

	}

	return array('return_options' => $options, 'returns' => $returns);

}

// The shopper and their order, once the switch says a customer may ask.
function api_storefront_return_order($number) {

	$shopper = api_storefront_customer();
	$order = api_storefront_order_row($shopper['user_id'], $number);

	if (!pg_returns_customer_enabled()) {

		api_fail(409, 'returns_off', lang('Return requests are not enabled on this site.'));

	}

	return array((int)$shopper['user_id'], array('id' => (int)$order['id'], 'order_number' => (string)(int)$number));

}

// The hourly allowance the website's form counts in too. A rehearsal is
// refused as the call would be, and counts nothing.
function api_storefront_return_allowance($user_id) {

	if (api_dry_run_requested() ? pg_return_customer_used_up($user_id) : pg_return_customer_limited($user_id)) {

		api_storefront_too_many(3600 - (time() % 3600), lang('Too many return requests in a short time. Please try again later.'));

	}

}

// One return as the order's answer lists it. Never returns.
function api_storefront_return_answer($order_id, $return_id, $status = 200) {

	$known = api_storefront_order_returns($order_id, api_storefront_order_titles($order_id));

	foreach ($known['returns'] as $return) {

		if ($return['id'] === (int)$return_id) {

			api_ok($return, $status);

		}

	}

	api_fail_not_found(lang('Return request'));

}

// POST /storefront/customer/orders/{number}/returns
function api_storefront_customer_return_create($params) {

	require_once(dirname(__FILE__) . '/orders.php');

	list($user_id, $order) = api_storefront_return_order($params['number']);
	$lines = api_order_returns_lines($params['items']);

	if (!$lines['ok']) {

		api_fail_validation($lines['error'], 'items');

	}

	// The only delivery need not be named.
	$ship_to_id = isset($params['shipment_id']) ? (int)$params['shipment_id'] : 0;

	if ($ship_to_id === 0) {

		$deliveries = array_values(array_unique(array_filter(array_map('intval', array_column(pg_return_order_lines($order['id']), 'ship_to_id')))));

		if (count($deliveries) > 1) {

			api_fail_validation(lang('This order\'s goods went to more than one address: say which delivery the return is for.'), 'shipment_id');

		}

		$ship_to_id = empty($deliveries) ? 0 : $deliveries[0];

	}

	api_storefront_return_allowance($user_id);

	$note = isset($params['note']) ? $params['note'] : '';
	$checked = pg_return_create_check($order['id'], $ship_to_id, $lines['quantities'], $params['reason'], $note,
		array('source' => 'customer', 'user_id' => $user_id, 'pieces' => $lines['pieces'], 'exchange' => $lines['exchange'], 'parts' => $lines['parts']));

	if (!$checked['ok']) {

		api_storefront_return_refuse($checked, $ship_to_id);

	}

	// The same request again: nothing is written, so a rehearsal gets the
	// answer of the call.
	if ($checked['repeat'] > 0) {

		api_storefront_return_answer($order['id'], $checked['repeat']);

	}

	$items = array();

	foreach ($checked['lines'] as $line => $quantity) {

		$items[] = array('order_item_id' => (int)$line, 'quantity' => (int)$quantity, 'exchange_product_id' => !empty($checked['exchange'][$line]) ? (int)$checked['exchange'][$line] : null, 'parts' => array());

	}

	$items = array_merge($items, api_order_returns_parts($checked['parts']));

	api_dry_run_stop('created', 'return', array('shipment_id' => $ship_to_id, 'reason' => $checked['reason'], 'items' => $items));

	$created = pg_return_customer_request($order, $user_id, $ship_to_id, $lines['quantities'], $params['reason'], $note, $lines['pieces'],
		api_storefront_username($user_id), $lines['exchange'], $lines['parts']);

	if (!$created['ok']) {

		api_storefront_return_refuse($created, $ship_to_id);

	}

	api_storefront_return_answer($order['id'], $created['id'], empty($created['repeat']) ? 201 : 200);

}

// The refusals of the panel's route (api_orders_returns_refuse()), with the
// delivery by its name here. Never returns.
function api_storefront_return_refuse($result, $ship_to_id) {

	require_once(dirname(__FILE__) . '/orders.php');

	if ($result['field'] === 'ship_to_id') {

		$result['field'] = 'shipment_id';

	}

	api_orders_returns_refuse($result, ($ship_to_id > 0) ? 'sent' : 'none');

}

// POST /storefront/customer/orders/{number}/returns/{id}/withdraw
function api_storefront_customer_return_withdraw($params) {

	api_storefront_customer_return_move($params, 'closed', '');

}

// POST /storefront/customer/orders/{number}/returns/{id}/shipped
function api_storefront_customer_return_shipped($params) {

	api_storefront_customer_return_move($params, 'shipped', isset($params['tracking_number']) ? $params['tracking_number'] : '');

}

function api_storefront_customer_return_move($params, $target, $tracking_number) {

	list($user_id, $order) = api_storefront_return_order($params['number']);
	$id = (int)$params['id'];

	api_storefront_return_allowance($user_id);

	$moved = pg_return_customer_move_check($order['id'], $id, $target);

	if ($moved['ok']) {

		api_dry_run_stop('updated', 'return', array('id' => $id, 'status' => $target));

		$moved = pg_return_customer_move($order, $user_id, $id, $target, $tracking_number, api_storefront_username($user_id));

	}

	if (!$moved['ok']) {

		if ($moved['code'] === 'return_missing') {

			api_fail_not_found(lang('Return request'));

		}

		api_fail(409, $moved['code'], $moved['error']);

	}

	api_storefront_return_answer($order['id'], $id);

}

/* ----- Response shapes ---------------------------------------------------- */

function api_storefront_address_schema() {

	return array(
		'id'           => 'integer',
		'ship_to_name' => 'string',
		'salutation'   => 'string',
		'first_name'   => 'string',
		'last_name'    => 'string',
		'company'      => 'string',
		'phone'        => 'string',
		'address' => array(
			'line_1'  => 'string',
			'line_2'  => 'string',
			'city'    => 'string',
			'state'   => 'string',
			'zip'     => 'string',
			'country' => 'string'
		),
		'address_type'  => 'string?',
		'subscriptions' => 'string[]'
	);

}

function api_storefront_return_options_schema() {

	return array(
		'open'    => 'boolean',
		'reasons' => array(array(
			'code'          => 'string',
			'label'         => 'string',
			'note_required' => 'boolean',
			'shop_fault'    => 'boolean'
		)),
		'shipments' => array(array(
			'shipment_id' => 'integer',
			'until'       => 'date',
			'shipping'    => 'string',
			'items'       => array(array(
				'order_item_id' => 'integer',
				'name'          => 'string',
				'quantity'      => 'integer',
				'exchanges'     => array(array('product_id' => 'integer', 'label' => 'string', 'price_difference' => 'integer?')),
				'returnable'    => 'integer',
				'kept_parts'    => array(array('product_id' => 'integer', 'name' => 'string', 'returnable' => 'integer')),
				'withdrawal_exempt'       => 'string?',
				'withdrawal_exempt_label' => 'string?',
				'sent'          => 'integer?',
				'pieces'        => array(array('number' => 'integer', 'label' => 'string'))
			))
		))
	);

}

function api_storefront_return_schema() {

	return array(
		'id'                => 'integer',
		'shipment_id'       => 'integer',
		'status'            => 'string',
		'status_label'      => 'string',
		'requested_at'      => 'datetime?',
		'requested_at_unix' => 'integer',
		'items'             => array(array(
			'order_item_id' => 'integer',
			'name'          => 'string',
			'quantity'      => 'integer',
			'exchange_product_id' => 'integer?',
			'exchange'      => 'string?',
			'kept'          => array(array('product_id' => 'integer', 'name' => 'string', 'quantity' => 'integer')),
			'parts'         => array(array('product_id' => 'integer', 'name' => 'string', 'quantity' => 'integer'))
		)),
		'reason'            => 'string',
		'reason_label'      => 'string',
		'customer_note'     => 'string',
		'decision_note'     => 'string',
		'carrier'           => 'string',
		'carrier_code'      => 'string',
		'tracking_number'   => 'string',
		'send_to'           => 'string',
		'shipping'          => 'string',
		'refund_deadline'   => 'date?',
		'can_withdraw'      => 'boolean',
		'can_mark_sent'     => 'boolean',
		'label_url'         => 'string?'
	);

}
