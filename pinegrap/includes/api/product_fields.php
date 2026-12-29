<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The product screen's further fields as POST and PATCH /products take them
 * and GET gives them back: shipping cost and points, back order, messages,
 * quantities, reward points, custom fields, prices by market, the page
 * address, the rate class and the VAT exemption code.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

// Every parameter read here, with the way its value becomes the column's.
// slug is products.address_name, the word GET /product-groups uses for it.
function api_product_field_kinds() {

	return array(
		'extra_shipping_cost'     => 'number',
		'primary_weight_points'   => 'number',
		'secondary_weight_points' => 'number',
		'container_required'      => 'switch',
		'preparation_time'        => 'number',
		'inventory'               => 'switch',
		'backorder'               => 'switch',
		'out_of_stock_message'    => 'html',
		'selection_type'          => 'text',
		'default_quantity'        => 'number',
		'minimum_quantity'        => 'number',
		'maximum_quantity'        => 'number',
		'maximum_quantity_scope'  => 'number',
		'maximum_quantity_days'   => 'number',
		'reward_points'           => 'number',
		'order_receipt_message'   => 'html',
		'custom_field_1'          => 'text',
		'custom_field_2'          => 'text',
		'custom_field_3'          => 'text',
		'custom_field_4'          => 'text',
		'tax_class'               => 'text',
		'on_behalf'               => 'switch',
		'vat_exemption_code'      => 'text',
		'access_when_paid'        => 'switch',
		'proof_required'          => 'switch',
		'withdrawal_exempt'       => 'text',
		'slug'                    => 'text',
		'market_prices'           => 'prices'
	);

}

// What a new product has in these columns before anything is written.
// access_when_paid is not the column's default: pg_pb_create_product() writes
// it on for a product made new.
function api_product_field_defaults() {

	return array(
		'id' => 0, 'bundle' => 0, 'inventory' => 0, 'inventory_quantity' => 0, 'preorder' => 0, 'preorder_date' => null,
		'extra_shipping_cost' => 0, 'primary_weight_points' => 0, 'secondary_weight_points' => 0,
		'container_required' => 0, 'preparation_time' => 0, 'backorder' => 0, 'bundle_backorder' => 0,
		'out_of_stock_message' => '', 'selection_type' => 'checkbox', 'default_quantity' => 1,
		'on_behalf' => 0, 'minimum_quantity' => 0, 'maximum_quantity' => 0, 'maximum_quantity_scope' => 0, 'maximum_quantity_days' => 0, 'reward_points' => 0, 'order_receipt_message' => '',
		'custom_field_1' => '', 'custom_field_2' => '', 'custom_field_3' => '', 'custom_field_4' => '',
		'tax_class' => 'standard', 'vat_exemption_code' => '', 'access_when_paid' => 1, 'address_name' => '', 'market_prices' => array(),
		'proof_required' => 0, 'withdrawal_exempt' => ''
	);

}

// The columns a product read adds for these fields. A column the site's
// database does not have yet reads as what the site does without it.
function api_product_fields_select() {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_quantity_limit.php');

	return "products.extra_shipping_cost, products.primary_weight_points, products.secondary_weight_points,
			products.container_required, products.preparation_time, products.backorder,
			" . (pg_bundle_backorder_ready() ? "products.bundle_backorder," : "products.backorder AS bundle_backorder,") . "
			products.out_of_stock_message, products.selection_type, products.default_quantity,
			products.minimum_quantity, products.maximum_quantity, products.reward_points,
			" . (pg_customer_quantity_ready() ? "products.maximum_quantity_scope, products.maximum_quantity_days," : "0 AS maximum_quantity_scope, 0 AS maximum_quantity_days,") . "
			products.order_receipt_message, products.custom_field_1, products.custom_field_2,
			products.custom_field_3, products.custom_field_4, products.address_name,
			" . (pg_schema_has('products', 'tax_class') ? "products.tax_class," : "'standard' AS tax_class,") . "
			" . (pg_schema_has('products', 'on_behalf') ? "products.on_behalf," : "0 AS on_behalf,") . "
			" . (pg_schema_has('products', 'vat_exemption_code') ? "products.vat_exemption_code," : "'' AS vat_exemption_code,") . "
			" . (pg_schema_has('products', 'access_when_paid') ? "products.access_when_paid," : "0 AS access_when_paid,") . "
			" . (pg_schema_has('products', 'proof_required') ? "products.proof_required," : "0 AS proof_required,") . "
			" . (pg_schema_has('products', 'withdrawal_exempt') ? "products.withdrawal_exempt," : "'' AS withdrawal_exempt,");

}

// The fields as the product object carries them, each in the form it is
// sent in. A bundle's backorder is its own choice: the column is a cache its
// components may have lowered (includes/fn/bundles.php). Pure but for the
// site's base path in the two messages.
function api_product_fields_present($row, $market_prices = array()) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawals.php');

	$row = array_merge(api_product_field_defaults(), $row);
	$withdrawal_mark = pg_withdrawal_exempt_mark($row['withdrawal_exempt'], $row['selection_type']);

	return array(
		'slug'                    => (string)$row['address_name'],
		'extra_shipping_cost'     => api_money($row['extra_shipping_cost']),
		'primary_weight_points'   => (int)$row['primary_weight_points'],
		'secondary_weight_points' => (int)$row['secondary_weight_points'],
		'container_required'      => ((int)$row['container_required'] === 1),
		'preparation_time'        => (int)$row['preparation_time'],
		'backorder'               => ((int)$row[empty($row['bundle']) ? 'backorder' : 'bundle_backorder'] === 1),
		'out_of_stock_message'    => prepare_rich_text_editor_content_for_output((string)$row['out_of_stock_message']),
		'selection_type'          => (string)$row['selection_type'],
		'default_quantity'        => pg_product_default_quantity($row['default_quantity']),
		'minimum_quantity'        => (int)$row['minimum_quantity'],
		'maximum_quantity'        => (int)$row['maximum_quantity'],
		'maximum_quantity_scope'  => (int)$row['maximum_quantity_scope'],
		'maximum_quantity_days'   => (int)$row['maximum_quantity_days'],
		'reward_points'           => (int)$row['reward_points'],
		'order_receipt_message'   => prepare_rich_text_editor_content_for_output((string)$row['order_receipt_message']),
		'custom_field_1'          => (string)$row['custom_field_1'],
		'custom_field_2'          => (string)$row['custom_field_2'],
		'custom_field_3'          => (string)$row['custom_field_3'],
		'custom_field_4'          => (string)$row['custom_field_4'],
		'tax_class'               => (string)$row['tax_class'],
		'on_behalf'               => ((int)$row['on_behalf'] === 1),
		'vat_exemption_code'      => ((string)$row['vat_exemption_code'] !== '') ? (string)$row['vat_exemption_code'] : null,
		'access_when_paid'        => ((int)$row['access_when_paid'] === 1),
		'proof_required'          => ((int)$row['proof_required'] === 1),
		'withdrawal_exempt'       => ($withdrawal_mark !== '') ? $withdrawal_mark : null,
		'market_prices'           => api_product_market_prices_object($market_prices)
	);

}

// What api_product_fields_present() returns, for api_product_schema().
function api_product_fields_schema() {

	return array(
		'slug'                    => 'string',
		'extra_shipping_cost'     => 'integer',
		'primary_weight_points'   => 'integer',
		'secondary_weight_points' => 'integer',
		'container_required'      => 'boolean',
		'preparation_time'        => 'integer',
		'backorder'               => 'boolean',
		'out_of_stock_message'    => 'string',
		'selection_type'          => 'string',
		'default_quantity'        => 'integer',
		'minimum_quantity'        => 'integer',
		'maximum_quantity'        => 'integer',
		'maximum_quantity_scope'  => 'integer',
		'maximum_quantity_days'   => 'integer',
		'reward_points'           => 'integer',
		'order_receipt_message'   => 'string',
		'custom_field_1'          => 'string',
		'custom_field_2'          => 'string',
		'custom_field_3'          => 'string',
		'custom_field_4'          => 'string',
		'tax_class'               => 'string',
		'on_behalf'               => 'boolean',
		'vat_exemption_code'      => 'string?',
		'access_when_paid'        => 'boolean',
		'proof_required'          => 'boolean',
		'withdrawal_exempt'       => 'string?',
		'market_prices'           => 'object'
	);

}

// Prices by market as a JSON object, {} for none: an empty PHP array would
// be written as a list. Pure.
function api_product_market_prices_object($prices) {

	$object = new stdClass();

	foreach ($prices as $market_id => $price) {

		$object->{(string)$market_id} = (int)$price;

	}

	return $object;

}

// The fixed prices of a page of products, product id => (market id => minor
// units of the market's currency).
function api_product_market_prices_of($ids) {

	$prices = array();

	if (empty($ids) || !pg_market_prices_ready()) {

		return $prices;

	}

	foreach (api_rows("SELECT product_id, market_id, price FROM market_prices
		WHERE product_id IN (" . implode(',', array_map('intval', $ids)) . ")
		ORDER BY product_id ASC, market_id ASC") as $row) {

		$prices[(int)$row['product_id']][(int)$row['market_id']] = (int)$row['price'];

	}

	return $prices;

}

function api_product_field_refusal($field, $message, $status = 422, $code = 'validation_failed') {

	return array('refused' => array('field' => $field, 'message' => $message, 'status' => $status, 'code' => $code));

}

// Read the fields a write sent against the product as it is stored (the
// defaults for a new one) and the site's settings, before anything is
// written.
//
// $site: shipping (bool), labels (1..4 => custom field label), tax_class
// (whether the screen draws it), quantity_ready, vat_ready, access_ready,
// proof_ready, withdrawal_ready, country (two letters), markets
// (id => row with currency_code), bundle_backorder (whether the column is
// there), on_behalf_ready, component (whether a bundle holds the product), slug_taken
// (callable: slug => bool).
//
// Answers 'columns' (column => value), 'market_prices' (market id => minor
// units or null), 'sent' (whether any of these fields came) - or 'refused'.
// A value the product already has passes whatever the settings are, so a
// product read by GET can be sent back.
function api_product_fields_read($params, $stored, $site) {

	$kinds = api_product_field_kinds();
	$columns = array();
	$prices = array();
	$sent = false;

	$bundle = array_key_exists('bundle', $params) ? !empty($params['bundle']) : !empty($stored['bundle']);

	foreach ($kinds as $field => $kind) {

		if (!array_key_exists($field, $params)) {

			continue;

		}

		$sent = true;

		if ($kind === 'prices') {

			$read = api_product_market_prices_read($params[$field], $stored['market_prices'], $site['markets']);

			if (isset($read['refused'])) {

				return $read;

			}

			$prices = $read['prices'];

			continue;

		}

		$column = ($field === 'slug') ? 'address_name' : $field;

		// A new product's inventory is written by the route itself.
		if (($field === 'inventory') && empty($stored['id'])) {

			continue;

		}

		if ($kind === 'switch') {

			$value = $params[$field] ? '1' : '0';

		} elseif ($kind === 'number') {

			$value = (string)(int)$params[$field];

		} elseif ($kind === 'html') {

			$value = prepare_rich_text_editor_content_for_input((string)$params[$field]);

		} else {

			$value = (string)$params[$field];

		}

		if (($field === 'backorder') && $bundle && $site['bundle_backorder']) {

			$column = 'bundle_backorder';

			// Switched into a bundle, the product's own setting is the choice.
			$was = empty($stored['bundle']) ? (string)(int)$stored['backorder'] : (string)(int)$stored['bundle_backorder'];

		} elseif ($field === 'default_quantity') {

			$was = (string)pg_product_default_quantity($stored[$column]);

		} elseif ($field === 'withdrawal_exempt') {

			require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawals.php');

			// As it reads for the kind the product has after the request.
			$was = pg_withdrawal_exempt_mark($stored[$column], $params['selection_type'] ?? $stored['selection_type']);

		} elseif (($kind === 'number') || ($kind === 'switch')) {

			$was = (string)(int)$stored[$column];

		} else {

			$was = (string)$stored[$column];

		}

		// A pre-order switches back orders on, so the two sent together are
		// checked even where the product takes none yet.
		if (($value !== $was) || (($field === 'backorder') && !empty($params['preorder_date']))) {

			$refused = api_product_field_problem($field, $value, $params, $stored, $site, $bundle);

			if ($refused !== null) {

				return $refused;

			}

		} elseif (in_array($field, array('maximum_quantity_scope', 'maximum_quantity_days', 'tax_class', 'vat_exemption_code', 'access_when_paid', 'proof_required', 'withdrawal_exempt', 'slug'), true) || (($field === 'inventory') && $bundle)) {

			// Unchanged: the column may be missing, or is a cache.
			continue;

		}

		// Unchanged, and the table may have no column for it yet.
		if (($field === 'on_behalf') && ($value === $was)) {

			continue;

		}

		$columns[$column] = $value;

	}

	$refused = api_product_quantities_problem($columns, $stored);

	if ($refused !== null) {

		return $refused;

	}

	return array('columns' => $columns, 'market_prices' => $prices, 'sent' => $sent);

}

// Why one changed value cannot be written, as api_product_field_refusal(),
// or null.
function api_product_field_problem($field, $value, $params, $stored, $site, $bundle) {

	switch ($field) {

		case 'extra_shipping_cost':
		case 'primary_weight_points':
		case 'secondary_weight_points':
		case 'container_required':
		case 'preparation_time':

			return $site['shipping'] ? null : api_product_field_refusal($field, lang(array(
				'string' => '{var:1} cannot be written while Shipping is off in Site Settings.',
				'vars'   => array($field)
			)));

		case 'custom_field_1':
		case 'custom_field_2':
		case 'custom_field_3':
		case 'custom_field_4':

			$number = (int)substr($field, -1);

			return (isset($site['labels'][$number]) && ((string)$site['labels'][$number] !== '')) ? null : api_product_field_refusal($field, lang(array(
				'string' => '{var:1} has no label in Site Settings, so the shop does not use it.',
				'vars'   => array($field)
			)));

		case 'maximum_quantity_scope':
		case 'maximum_quantity_days':

			return $site['quantity_ready'] ? null : api_product_field_refusal($field, lang('The database has to be updated first.'), 503, 'service_unavailable');

		case 'tax_class':

			return $site['tax_class'] ? null : api_product_field_refusal($field, lang(array(
				'string' => '{var:1} cannot be written while "Rates by the buyer\'s country" is off in Site Settings.',
				'vars'   => array($field)
			)));

		case 'vat_exemption_code':

			if (!$site['vat_ready']) {

				return api_product_field_refusal($field, lang('The database has to be updated first.'), 503, 'service_unavailable');

			}

			if ($value === '') {

				return null;

			}

			// The list of the Turkish tax authority numbers its reasons with
			// three digits; other countries write letters and marks (VATEX-EU-O).
			if ($site['country'] === 'TR') {

				return preg_match('/^\d{3}\z/', $value) ? null : api_product_field_refusal($field, lang('The VAT exemption code is a number of three digits.'));

			}

			return preg_match('/^[A-Za-z0-9.\/-]+\z/', $value) ? null : api_product_field_refusal($field, lang('The VAT exemption code may hold only letters, digits, dots, slashes and hyphens.'));

		case 'on_behalf':

			return !empty($site['on_behalf_ready']) ? null : api_product_field_refusal($field, lang('The database has to be updated first.'), 503, 'service_unavailable');

		case 'access_when_paid':

			return $site['access_ready'] ? null : api_product_field_refusal($field, lang('The database has to be updated first.'), 503, 'service_unavailable');

		case 'proof_required':

			return !empty($site['proof_ready']) ? null : api_product_field_refusal($field, lang('The database has to be updated first.'), 503, 'service_unavailable');

		case 'withdrawal_exempt':

			if (empty($site['withdrawal_ready'])) {

				return api_product_field_refusal($field, lang('The database has to be updated first.'), 503, 'service_unavailable');

			}

			require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawals.php');

			// Only a product whose amount the buyer types can be said to be a
			// purchase; any other one is.
			$kind = $params['selection_type'] ?? $stored['selection_type'];

			if (pg_withdrawal_exempt_code($value, $kind) === $value) {

				return null;

			}

			if ($kind === 'donation') {

				return api_product_field_refusal($field, lang(array(
					'string' => '{var:1} takes one of {var:2}, or nothing for a donation or a payment on an account, which is not withdrawn from.',
					'vars'   => array($field, implode(', ', array_merge(array('purchase'), array_keys(pg_withdrawal_exempt_reasons()))))
				)));

			}

			return api_product_field_refusal($field, lang(array(
				'string' => '{var:1} takes one of {var:2}, or nothing for a product that has the right of withdrawal.',
				'vars'   => array($field, implode(', ', array_keys(pg_withdrawal_exempt_reasons())))
			)));

		case 'inventory':

			return $bundle ? api_product_field_refusal($field, lang('The stock of a bundle follows its products and is not set on it.')) : null;

		case 'backorder':

			$preorder = array_key_exists('preorder_date', $params)
				? ((string)$params['preorder_date'] !== '')
				: (pg_preorder_active_date($stored, pg_preorder_today()) !== '');

			return (($value === '0') && $preorder)
				? api_product_field_refusal($field, lang('A product on pre-order takes back orders. End the pre-order first.'))
				: null;

		case 'selection_type':

			return (($value === 'donation') && ($bundle || $site['component']))
				? api_product_field_refusal($field, lang('A donation cannot be part of a bundle.'))
				: null;

		case 'slug':

			return api_product_slug_problem($value, $site);

	}

	return null;

}

// A page address has to be free and written as the address will be: the
// product screen cleans and numbers what is typed and shows the result, a
// caller here would not learn that its product is somewhere else.
function api_product_slug_problem($value, $site) {

	if (trim($value) === '') {

		return api_product_field_refusal('slug', lang(array('string' => '{var:1} is required', 'vars' => array('slug'))));

	}

	$clean = pg_catalog_address_slug($value);

	if ($clean !== $value) {

		return api_product_field_refusal('slug', lang(array(
			'string' => 'slug may hold only the letters A to Z, digits, hyphens and single underscores, up to 245 characters. {var:1} would do.',
			'vars'   => array($clean)
		)));

	}

	if (call_user_func($site['slug_taken'], $value)) {

		return api_product_field_refusal('slug', lang(array(
			'string' => 'The catalog name {var:1} is already used by another product or product group.',
			'vars'   => array($value)
		)), 409, 'slug_taken');

	}

	return null;

}

// Minimum, maximum and default quantity stand together: a change of one is
// checked with the stored others, by the product screen's own rule. Nothing
// changed, nothing is checked.
function api_product_quantities_problem($columns, $stored) {

	$names = array('minimum_quantity', 'maximum_quantity', 'default_quantity');
	$values = array();
	$changed = '';

	foreach ($names as $name) {

		$was = ($name === 'default_quantity') ? pg_product_default_quantity($stored[$name]) : (int)$stored[$name];
		$values[$name] = isset($columns[$name]) ? $columns[$name] : (string)$was;

		if (($changed === '') && ((int)$values[$name] !== $was)) {

			$changed = $name;

		}

	}

	$problem = ($changed !== '') ? pg_pb_number_fields_problem($values, ',', true) : '';

	return ($problem !== '') ? api_product_field_refusal($changed, $problem) : null;

}

// Prices by market as sent: an object of market id => whole minor units in
// the market's own currency; null, '' or 0 takes the market's price off.
// Every currency is kept in hundredths, so an amount with cents in one that
// has none is refused rather than rounded at the till. Pure.
function api_product_market_prices_read($sent, $stored, $markets) {

	$prices = array();

	foreach ((array)$sent as $market_id => $price) {

		if (!isset($markets[$market_id])) {

			return api_product_field_refusal('market_prices', lang(array('string' => 'There is no market {var:1}.', 'vars' => array((string)$market_id))));

		}

		if (($price === null) || ($price === '')) {

			$prices[(int)$market_id] = null;

			continue;

		}

		if (!(is_int($price) || (is_string($price) && preg_match('/^\d{1,10}\z/', $price))) || ((int)$price < 0) || ((int)$price > 2147483647)) {

			return api_product_field_refusal('market_prices', lang(array(
				'string' => 'The price for market {var:1} must be a whole number of minor units from 0 to {var:2}.',
				'vars'   => array((int)$market_id, 2147483647)
			)));

		}

		$price = (int)$price;
		$currency = (string)$markets[$market_id]['currency_code'];
		$step = pg_currency_minor_step($currency);

		if ((($price % $step) !== 0) && (!isset($stored[$market_id]) || ((int)$stored[$market_id] !== $price))) {

			return api_product_field_refusal('market_prices', lang(array(
				'string' => 'The price for market {var:1} has cents, and {var:2} has none: send a multiple of {var:3}.',
				'vars'   => array((int)$market_id, $currency, $step)
			)));

		}

		$prices[(int)$market_id] = ($price === 0) ? null : $price;

	}

	return array('prices' => $prices);

}

// A product as api_product_fields_read() compares with it: its row over the
// defaults, and its prices by market. $id is 0 for a new product.
function api_product_fields_stored($id = 0) {

	$stored = api_product_field_defaults();

	if ((int)$id > 0) {

		$row = db_item("SELECT * FROM products WHERE id = '" . (int)$id . "' LIMIT 1");

		// Without the column the product reads as off.
		$stored['access_when_paid'] = 0;

		$stored = array_merge($stored, is_array($row) ? $row : array());
		$stored['market_prices'] = pg_market_prices_for_product((int)$id);

	}

	return $stored;

}

// The site's settings api_product_fields_read() asks, for one product (0 for
// a new one).
function api_product_fields_site($id = 0) {

	$id = (int)$id;

	require_once(dirname(dirname(dirname(__FILE__))) . '/product_builder.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_quantity_limit.php');

	return array(
		'shipping'         => (defined('ECOMMERCE_SHIPPING') && (ECOMMERCE_SHIPPING == true)),
		'labels'           => pg_pb_custom_product_field_labels(),
		'tax_class'        => pg_product_tax_class_drawn(),
		'quantity_ready'   => pg_customer_quantity_ready(),
		'on_behalf_ready'  => pg_schema_has('products', 'on_behalf'),
		'vat_ready'        => pg_schema_has('products', 'vat_exemption_code'),
		'access_ready'     => pg_schema_has('products', 'access_when_paid'),
		'proof_ready'      => pg_schema_has('products', 'proof_required'),
		'withdrawal_ready' => pg_schema_has('products', 'withdrawal_exempt'),
		'country'          => pg_erp_store_country(),
		'markets'          => pg_market_prices_ready() ? pg_market_list() : array(),
		'bundle_backorder' => pg_bundle_backorder_ready(),
		'component'        => ($id > 0) && pg_bundles_ready() && pg_bundle_is_component($id),
		'slug_taken'       => function ($slug) use ($id) {

			return (bool)db_items("SELECT id FROM products WHERE address_name = '" . escape($slug) . "' AND id != '" . $id . "'
				UNION ALL SELECT id FROM product_groups WHERE address_name = '" . escape($slug) . "' LIMIT 1");

		}
	);

}

// What a reader answered, for a request: a refusal
// (api_product_field_refusal()) ends it, anything else is given back.
function api_product_read_or_fail($read) {

	if (is_array($read) && isset($read['refused'])) {

		api_fail($read['refused']['status'], $read['refused']['code'], $read['refused']['message'], $read['refused']['field']);

	}

	return $read;

}

// api_product_fields_read() for a request: the stored row and the site's
// settings are read here, and a refusal ends the request. $id is 0 for a new
// product.
function api_product_fields_or_fail($params, $id = 0) {

	if (!array_intersect_key($params, api_product_field_kinds())) {

		return array('columns' => array(), 'market_prices' => array(), 'sent' => false, 'stored' => api_product_field_defaults());

	}

	$site = api_product_fields_site($id);
	$stored = api_product_fields_stored($id);
	$read = api_product_read_or_fail(api_product_fields_read($params, $stored, $site));

	$read['stored'] = $stored;

	return $read;

}

// The stock steps after a write that sent inventory, once the stock locations
// follow the switch: the out of stock mark follows the count, and a product
// that starts to be tracked is announced with its count, as the product
// screen's save does.
function api_product_tracking_written($id, $stored, $on) {

	pg_stock_refresh_out_of_stock($id);

	$delta = pg_product_stock_delta(((int)$stored['inventory'] === 1), $stored['inventory_quantity'], $on, $stored['inventory_quantity']);

	if ($delta) {

		pg_product_stock_changed($id, $delta[0], $delta[1], 'api');

	}

}
