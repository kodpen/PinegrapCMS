<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How a cart is shipped, over the storefront API: the methods that reach an
 * address and the choice of one. The methods, their costs and the check of a
 * choice are the checkout's (shipping.php), and so is the write
 * (includes/fn/ship_to_choice.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(__FILE__) . '/storefront_cart.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ship_to_choice.php');

// The fields of a shipping address by the name of the API, each with its
// column of ship_tos.
function api_storefront_cart_address_fields() {

	return array(
		'first_name' => 'first_name',
		'last_name'  => 'last_name',
		'company'    => 'company',
		'address_1'  => 'address_1',
		'address_2'  => 'address_2',
		'city'       => 'city',
		'state'      => 'state',
		'zip'        => 'zip_code',
		'country'    => 'country',
		'phone'      => 'phone_number'
	);

}

function api_storefront_shipping_method_schema() {

	return array(
		'id'            => 'integer',
		'name'          => 'string',
		'description'   => 'string',
		'cost'          => 'integer',
		'original_cost' => 'integer',
		'discounted'    => 'boolean',
		'chosen'        => 'boolean'
	);

}

// One method of get_shipping_methods(), whose costs are in major units. Pure.
function api_storefront_shipping_method_present($method, $chosen_id) {

	return array(
		'id'            => (int)$method['id'],
		'name'          => (string)$method['name'],
		'description'   => api_storefront_plain($method['description']),
		'cost'          => api_money(round((float)$method['cost'] * 100)),
		'original_cost' => api_money(round((float)$method['original_cost'] * 100)),
		'discounted'    => (bool)$method['discounted'],
		'chosen'        => ((int)$method['id'] === (int)$chosen_id)
	);

}

// The recipient a call is about: the one it names, else the cart's only one.
function api_storefront_cart_recipient($order_id, $recipient_id) {

	if (ECOMMERCE_SHIPPING != true) {

		api_fail(409, 'nothing_to_ship', lang('The site does not ship.'));

	}

	$rows = api_rows("SELECT * FROM ship_tos
		WHERE (order_id = '" . (int)$order_id . "')" . pg_ship_to_active_sql() . "
		ORDER BY id");

	if (empty($rows)) {

		api_fail(409, 'nothing_to_ship', lang('Nothing in the cart is shipped.'));

	}

	if ($recipient_id > 0) {

		foreach ($rows as $row) {

			if ((int)$row['id'] === (int)$recipient_id) {

				return $row;

			}

		}

		api_fail_not_found(lang('Recipient'));

	}

	if (count($rows) > 1) {

		api_fail_validation(lang('The cart goes to several recipients. Name one in recipient_id.'), 'recipient_id');

	}

	return $rows[0];

}

// The code of the state a text names in a country, null where the shop lists
// the country's states and it is none of them: such an address would be taxed
// and shipped as the whole country is. A country without a list takes any text.
function api_storefront_cart_state($country, $text) {

	$states = api_rows("SELECT states.code, states.name FROM states
		INNER JOIN countries ON countries.id = states.country_id
		WHERE countries.code = '" . escape($country) . "'
		ORDER BY states.id ASC");

	foreach ($states as $state) {

		if (pg_state_is($state, $text)) {

			return (string)$state['code'];

		}

	}

	return empty($states) ? $text : null;

}

// The address as the shop writes it: blanks cut, the country by its code, a
// Turkish district in its listed spelling. $errors gets what is refused;
// $whole asks for every field a delivery needs, and null for none, as a
// checkout that is filled in step by step.
function api_storefront_cart_address($params, $whole, &$errors) {

	$address = array();

	foreach (api_storefront_cart_address_fields() as $name => $column) {

		$address[$column] = isset($params[$name]) ? trim((string)$params[$name]) : '';

	}

	$code = ($address['country'] !== '') ? api_value("SELECT code FROM countries WHERE code = '" . escape($address['country']) . "' ORDER BY id ASC LIMIT 1") : null;

	if (($address['country'] !== '') && !$code) {

		$errors[] = api_field_error('country', 'invalid', lang('The country is not one of the store\'s countries.'));

		return $address;

	}

	$address['country'] = (string)$code;

	if (($address['country'] !== '') && ($address['state'] !== '')) {

		$state = api_storefront_cart_state($address['country'], $address['state']);

		if ($state === null) {

			$errors[] = api_field_error('state', 'invalid', lang('The state is not one of the country\'s states in the store.'));

		} else {

			$address['state'] = $state;

		}

	}

	$address['city'] = pg_place_city_fix($address['country'], $address['state'], $address['city']);
	$needs = pg_ship_to_address_needs($address['country']);
	$required = array('country' => lang('Country is required.'));

	if ($needs['state']) {

		$required['state'] = pg_address_required_error('state', $address['country']);

	}

	if ($needs['zip_code']) {

		$required['zip'] = pg_address_required_error('zip', $address['country']);

	}

	if ($whole === null) {

		$required = array();

	}

	if ($whole) {

		$required += array(
			'first_name' => lang('First Name is required.'),
			'last_name'  => lang('Last Name is required.'),
			'address_1'  => lang('Address 1 is required.'),
			'city'       => pg_address_required_error('city', $address['country'])
		);

	}

	foreach ($required as $name => $message) {

		if ($address[api_storefront_cart_address_fields()[$name]] === '') {

			$errors[] = api_field_error($name, 'required', $message);

		}

	}

	// The lengths and the phone number, by the form's own check.
	require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');

	$form = new liveform('storefront_cart_address');

	foreach ($address as $column => $value) {

		$form->assign_field_value($column, $value);

	}

	pg_address_liveform_lengths($form);
	$address['zip_code'] = (string)$form->get_field_value('zip_code');

	foreach ($form->field_error_texts() as $column => $message) {

		$errors[] = api_field_error((string)array_search($column, api_storefront_cart_address_fields(), true), 'invalid', api_storefront_plain($message));

	}

	$form->remove();

	return $address;

}

// The arrival date a call names for a recipient, checked as the checkout does:
// id, code and arrival_date, all '' when it names none. Pure but for the
// dates offered.
function api_storefront_cart_arrival_date($params) {

	$day = isset($params['arrival_date']) ? trim((string)$params['arrival_date']) : '';

	if (!isset($params['arrival_date_id'])) {

		if ($day !== '') {

			api_fail_validation(lang('Name the arrival date the day belongs to in arrival_date_id.'), 'arrival_date_id');

		}

		return array('id' => '', 'code' => '', 'arrival_date' => '');

	}

	if (($day !== '') && (preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $day) !== 1)) {

		api_fail_validation(lang('The custom arrival date is not valid.'), 'arrival_date');

	}

	$choice = pg_arrival_date_choice(pg_arrival_dates_offered(), (int)$params['arrival_date_id'], $day, $day !== '');
	$passed = ($choice['error'] === '') && pg_arrival_date_passed($choice['date']['arrival_date'], date('Y-m-d'));

	if (($choice['error'] !== '') || $passed) {

		api_fail_validation($passed ? lang('Sorry, the requested arrival date has already passed. Please choose a later date.') : api_storefront_plain($choice['error']),
			$choice['custom'] ? 'arrival_date' : 'arrival_date_id');

	}

	return $choice['date'];

}

// Answers a refusal of get_shipping_methods(): the day asked for, or the
// address.
function api_storefront_cart_undeliverable($found) {

	$day = (($found['code'] ?? '') === 'arrival_date');

	api_fail(409, $day ? 'arrival_date_unavailable' : 'address_undeliverable', api_storefront_plain($found['message']), $day ? 'arrival_date_id' : null);

}

// GET /storefront/cart/shipping-methods
function api_storefront_cart_shipping_methods($params) {

	$shopper = api_storefront_cart_open();

	pg_storefront_with_cart($shopper, function () use ($shopper, $params) {

		$recipient = api_storefront_cart_recipient($shopper['order_id'], isset($params['recipient_id']) ? (int)$params['recipient_id'] : 0);

		// Without an address in the call, the one the recipient has.
		if (!isset($params['country'])) {

			foreach (api_storefront_cart_address_fields() as $name => $column) {

				$params[$name] = $recipient[$column];

			}

		}

		$arrival = api_storefront_cart_arrival_date($params);

		$errors = array();
		$address = api_storefront_cart_address($params, false, $errors);

		if (!empty($errors)) {

			api_fail_field_errors($errors);

		}

		require_once(PG_FUNCTIONS_DIR . '/shipping.php');

		$found = get_shipping_methods(array('ship_to_id' => (int)$recipient['id'], 'arrival_date' => (string)$arrival['arrival_date']) + $address);

		if ($found['status'] !== 'success') {

			api_storefront_cart_undeliverable($found);

		}

		$chosen_id = ((int)$recipient['complete'] === 1) ? (int)$recipient['shipping_method_id'] : 0;
		$rows = array();

		foreach ($found['shipping_methods'] as $method) {

			$rows[] = api_storefront_shipping_method_present($method, $chosen_id);

		}

		api_ok_list($rows, count($rows), null, count($rows));

	});

}

// What a call cannot name and a recipient filled in on the website may have:
// the salutation holds for the same person, the district and the address type
// for the same place. Anything else would go on another address's label. Pure.
function api_storefront_cart_address_kept($recipient, $address) {

	$same = function ($columns) use ($recipient, $address) {

		foreach ($columns as $column) {

			if (mb_strtolower(trim((string)$recipient[$column]), 'UTF-8') !== mb_strtolower((string)$address[$column], 'UTF-8')) {

				return false;

			}

		}

		return true;

	};

	$person = $same(array('first_name', 'last_name'));
	$place = $same(array('address_1', 'address_2', 'city', 'state', 'zip_code', 'country'));

	return array(
		'salutation'   => $person ? (string)$recipient['salutation'] : '',
		'address_type' => $place ? (string)$recipient['address_type'] : '',
		'district'     => $place ? (string)($recipient['district'] ?? '') : ''
	);

}

// POST /storefront/cart/shipping
function api_storefront_cart_shipping($params) {

	api_storefront_cart_change(function ($order_id) use ($params) {

		$recipient = api_storefront_cart_recipient($order_id, isset($params['recipient_id']) ? (int)$params['recipient_id'] : 0);
		$errors = array();
		$address = api_storefront_cart_address($params, true, $errors);

		if (!empty($errors)) {

			api_fail_field_errors($errors);

		}

		require_once(PG_FUNCTIONS_DIR . '/shipping.php');

		$arrival = api_storefront_cart_arrival_date($params);
		$asked = array('ship_to_id' => (int)$recipient['id'], 'arrival_date' => (string)$arrival['arrival_date']) + $address;
		$found = get_shipping_methods($asked);

		if ($found['status'] !== 'success') {

			api_storefront_cart_undeliverable($found);

		}

		$check = check_shipping_method(array('shipping_method_id' => (int)$params['shipping_method_id']) + $asked);

		if (($check['status'] !== 'success') || !in_array((int)$params['shipping_method_id'], array_map('intval', array_column($found['shipping_methods'], 'id')), true)) {

			api_fail(409, 'shipping_method_unavailable', api_storefront_plain($check['message'] ?? lang('Sorry, that shipping method is not valid for the recipient. It may not be available anymore or might not be valid for the recipient\'s address. Please select a different method.')), 'shipping_method_id');

		}

		api_dry_run_stop('updated', 'cart', array('recipient_id' => (int)$recipient['id'], 'shipping_method_id' => (int)$params['shipping_method_id']));

		pg_ship_to_choice_write($recipient['id'],
			$address + api_storefront_cart_address_kept($recipient, $address),
			$arrival, $check['shipping_method'], $check['zone'] ?? array());
		update_shipping_cost_for_ship_to($recipient['id']);

		// A live rate that cannot be had now leaves the recipient without a method.
		if ((string)api_value("SELECT complete FROM ship_tos WHERE id = '" . (int)$recipient['id'] . "'") === '0') {

			api_fail(409, 'shipping_method_unavailable', lang('Sorry, we could not find a shipping method for this recipient because we could not get the real-time rate. Please check that the address is correct.  If it is already correct, then you might try again in a few minutes.'), 'shipping_method_id');

		}

	});

}
