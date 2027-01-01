<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the product screen settles about a product's sale beside its price: a
 * recurring payment, a gift card, the product its buyer must also have in the
 * cart, the affiliate commission, the e-mail and the contact group after the
 * order, the custom form and the comment a purchase makes, and the product's
 * own form. PATCH /products/{id}/sale-settings and a product change proposed
 * in the Workspace read their values here, by one set of rules.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(__FILE__) . '/product_fields.php');

// Every setting: how its value is read, its column (or, for the two lists,
// the action of its product_submit_form_fields rows), and the longest text
// or the values of a choice. Pure.
function api_product_sale_kinds() {

	$quantity = array('One Form per Quantity', 'One Form per Product');

	return array(
		'recurring'                               => array('switch', 'recurring'),
		'recurring_schedule_editable_by_customer' => array('switch', 'recurring_schedule_editable_by_customer'),
		'start_days'                              => array('number', 'start'),
		'number_of_payments'                      => array('number', 'number_of_payments'),
		'payment_period'                          => array('choice', 'payment_period', api_product_sale_periods()),
		'gift_card'                               => array('switch', 'gift_card'),
		'gift_card_email_subject'                 => array('text', 'gift_card_email_subject', 255),
		'gift_card_email_format'                  => array('choice', 'gift_card_email_format', array('plain_text', 'html')),
		'gift_card_email_body'                    => array('text', 'gift_card_email_body', 60000),
		'gift_card_email_page_id'                 => array('page', 'gift_card_email_page_id'),
		'required_product_id'                     => array('product', 'required_product'),
		'commissionable'                          => array('switch', 'commissionable'),
		'commission_rate_limit'                   => array('rate', 'commission_rate_limit'),
		'order_receipt_bcc_email_address'         => array('email', 'order_receipt_bcc_email_address', 100),
		'email_page_id'                           => array('page', 'email_page'),
		'email_bcc'                               => array('email', 'email_bcc', 100),
		'contact_group_id'                        => array('contact_group', 'contact_group_id'),
		'submit_form'                             => array('switch', 'submit_form'),
		'submit_form_custom_form_page_id'         => array('form_page', 'submit_form_custom_form_page_id'),
		'submit_form_create'                      => array('switch', 'submit_form_create'),
		'submit_form_create_fields'               => array('form_values', 'create'),
		'submit_form_update'                      => array('switch', 'submit_form_update'),
		'submit_form_update_fields'               => array('form_values', 'update'),
		'submit_form_update_where_field'          => array('where', 'submit_form_update_where_field', 100),
		'submit_form_update_where_value'          => array('text', 'submit_form_update_where_value', 255),
		'submit_form_quantity_type'               => array('choice', 'submit_form_quantity_type', $quantity),
		'add_comment'                             => array('switch', 'add_comment'),
		'add_comment_page_id'                     => array('page', 'add_comment_page_id'),
		'add_comment_name'                        => array('text', 'add_comment_name', 100),
		'add_comment_message'                     => array('text', 'add_comment_message', 60000),
		'add_comment_only_for_submit_form_update' => array('switch', 'add_comment_only_for_submit_form_update'),
		'product_form'                            => array('switch', 'form'),
		'form_name'                               => array('text', 'form_name', 100),
		'form_label_column_width'                 => array('number', 'form_label_column_width'),
		'form_quantity_type'                      => array('choice', 'form_quantity_type', $quantity)
	);

}

// The payment periods of the product screen's list, as the column holds them.
function api_product_sale_periods() {

	return array('Monthly', 'Weekly', 'Every Two Weeks', 'Twice every Month', 'Every Four Weeks', 'Quarterly', 'Twice every Year', 'Yearly');

}

// A product row and its form values as the settings are sent: a number that
// says "none" (no page, no product, no group) as null. Pure.
//
// $values: array('create' => rows, 'update' => rows) of
// product_submit_form_fields, each with form_field_id and value.
function api_product_sale_present($row, $values = array()) {

	$out = array('product_id' => (int)(isset($row['id']) ? $row['id'] : 0));

	foreach (api_product_sale_kinds() as $name => $kind) {

		$stored = isset($row[$kind[1]]) ? $row[$kind[1]] : null;

		switch ($kind[0]) {

			case 'switch':

				$out[$name] = ((int)$stored === 1);

				break;

			case 'number':

				$out[$name] = (int)$stored;

				break;

			case 'rate':

				$out[$name] = (float)$stored;

				break;

			case 'page':
			case 'form_page':
			case 'product':
			case 'contact_group':

				$out[$name] = ((int)$stored > 0) ? (int)$stored : null;

				break;

			case 'form_values':

				$out[$name] = array();

				foreach (isset($values[$kind[1]]) ? $values[$kind[1]] : array() as $value) {

					$out[$name][] = array('form_field_id' => (int)$value['form_field_id'], 'value' => (string)$value['value']);

				}

				break;

			default:

				$out[$name] = (string)$stored;

		}

	}

	return $out;

}

// What api_product_sale_present() answers with.
function api_product_sale_schema() {

	$types = array('switch' => 'boolean', 'number' => 'integer', 'rate' => 'number', 'form_values' => 'ProductFormValue[]')
		+ array_fill_keys(array('page', 'form_page', 'product', 'contact_group'), 'integer?');
	$out = array('product_id' => 'integer');

	foreach (api_product_sale_kinds() as $name => $kind) {

		$out[$name] = isset($types[$kind[0]]) ? $types[$kind[0]] : 'string';

	}

	return $out;

}

// One value a purchase writes into a field of the custom form.
function api_product_form_value_schema() {

	return array('form_field_id' => 'integer', 'value' => 'string');

}

// Read the settings a write sent against the product as it is stored, before
// anything is written.
//
// $stored: api_product_sale_present() of the product as it is.
// $site: gift_cards, affiliate, starts_later (bool: whether the product
// screen draws those settings), component (whether a bundle holds the
// product), page, form_page, product and contact_group (callables: id =>
// whether the person may choose it),
// form_fields (callable: form page id => array(form field id => type)).
//
// Answers 'columns' (column => value), 'form_values' (the two lists whole, or
// null when neither changes) and 'sent' - or 'refused'. A value the product
// already has passes whatever the settings are, so what GET answers can be
// sent back.
function api_product_sale_read($params, $stored, $site) {

	$kinds = api_product_sale_kinds();
	$columns = array();
	$sent = array_intersect_key($params, $kinds);
	$left = $stored;
	$lists = false;

	foreach ($sent as $name => $value) {

		$read = api_product_sale_value($kinds[$name], $value);

		if ($read === null) {

			return api_product_field_refusal($name, api_product_sale_shape_message($name, $kinds[$name]));

		}

		$value = $read[0];
		$left[$name] = $value;

		if ($value === $stored[$name]) {

			continue;

		}

		if ($kinds[$name][0] === 'form_values') {

			$lists = true;

			continue;

		}

		$refused = api_product_sale_problem($name, $kinds[$name], $value, $site);

		if ($refused !== null) {

			return $refused;

		}

		$columns[$kinds[$name][1]] = is_bool($value) ? ($value ? '1' : '0') : (($value === null) ? '0' : (string)$value);

		// No width is the empty column: the form would draw a 0 as "0%".
		if (($name === 'form_label_column_width') && ($value === 0)) {

			$columns[$kinds[$name][1]] = '';

		}

	}

	$refused = api_product_sale_together_problem($left, $stored, $columns, $lists, $site);

	if ($refused !== null) {

		return $refused;

	}

	return array(
		'columns'     => $columns,
		'form_values' => $lists ? array('create' => $left['submit_form_create_fields'], 'update' => $left['submit_form_update_fields']) : null,
		'sent'        => !empty($sent)
	);

}

// A sent value as api_product_sale_present() gives it, in an array of its
// own (false and null are values), or null for one that is not of its kind.
// Pure.
function api_product_sale_value($kind, $value) {

	if ($kind[0] === 'form_values') {

		$values = api_product_sale_form_values($value);

		return ($values === null) ? null : array($values);

	}

	if (!is_scalar($value) && ($value !== null)) {

		return null;

	}

	$text = ($value === null) ? '' : trim((string)$value);

	switch ($kind[0]) {

		case 'switch':

			return array((bool)$value);

		case 'number':

			return preg_match('/^\d{0,18}\z/', $text) ? array((int)$text) : null;

		case 'rate':

			$fits = ($text === '') || (is_numeric($text) && ((float)$text >= 0) && ((float)$text <= 999.99));

			return $fits ? array(round((float)$text, 2)) : null;

		case 'page':
		case 'form_page':
		case 'product':
		case 'contact_group':

			if (!preg_match('/^\d{0,10}\z/', $text)) {

				return null;

			}

			return array(((int)$text > 0) ? (int)$text : null);

		case 'email':

			return array($text);

	}

	return array((string)$value);

}

// The whole list of {form_field_id, value} of one action, each field once,
// or null. The value is trimmed as pg_pb_save_submit_form_fields() stores
// it. Pure.
function api_product_sale_form_values($sent) {

	if ($sent === null) {

		return array();

	}

	if (!is_array($sent) || (count($sent) > 100)) {

		return null;

	}

	$values = array();

	foreach ($sent as $item) {

		$id = (is_array($item) && isset($item['form_field_id']) && is_scalar($item['form_field_id'])) ? (string)$item['form_field_id'] : '';
		$value = (is_array($item) && isset($item['value'])) ? $item['value'] : '';

		if (!preg_match('/^[1-9]\d{0,9}\z/', $id) || isset($values[$id]) || !is_scalar($value)) {

			return null;

		}

		$values[$id] = array('form_field_id' => (int)$id, 'value' => trim((string)$value));

	}

	return array_values($values);

}

// The sentence for a value that is not of its setting's kind.
function api_product_sale_shape_message($name, $kind) {

	if ($kind[0] === 'form_values') {

		return lang(array('string' => '{var:1} is a list of at most 100 {form_field_id, value}, each form field once.', 'vars' => array($name)));

	}

	if ($kind[0] === 'rate') {

		return lang(array('string' => '{var:1} must be between {var:2} and {var:3}.', 'vars' => array($name, 0, 999.99)));

	}

	return lang(array('string' => '{var:1} must be a whole number of 0 or more.', 'vars' => array($name)));

}

// Why one changed value cannot be written, as api_product_field_refusal(), or
// null: what the product screen does not draw or offer, and what it refuses.
function api_product_sale_problem($name, $kind, $value, $site) {

	if ((strpos($name, 'gift_card') === 0) && !$site['gift_cards']) {

		return api_product_field_refusal($name, lang(array(
			'string' => '{var:1} cannot be written while gift cards are off in Site Settings › Ecommerce › Gift cards.',
			'vars'   => array($name)
		)));

	}

	if (in_array($name, array('commissionable', 'commission_rate_limit'), true) && !$site['affiliate']) {

		return api_product_field_refusal($name, lang(array(
			'string' => '{var:1} cannot be written while the affiliate programme is off in Site Settings › Ecommerce › Affiliate programme.',
			'vars'   => array($name)
		)));

	}

	if (($name === 'start_days') && !$site['starts_later']) {

		return api_product_field_refusal($name, lang(array(
			'string' => '{var:1} cannot be written: with this site\'s payment gateway a recurring payment starts at once.',
			'vars'   => array($name)
		)));

	}

	switch ($kind[0]) {

		case 'switch':

			// Completion reads the bundle's own row, so what a part of it
			// gives or repeats would be paid for once and never done.
			if ($value && $site['component'] && in_array($name, array('gift_card', 'recurring'), true)) {

				return api_product_field_refusal($name, lang(pg_bundle_component_problem(array($name => 1))));

			}

			return null;

		case 'number':

			$problem = pg_pb_number_fields_problem(array($kind[1] => (string)$value), ',', true);

			return ($problem !== '') ? api_product_field_refusal($name, $problem) : null;

		case 'choice':

			return in_array($value, $kind[2], true) ? null : api_product_field_refusal($name, lang(array(
				'string' => '{var:1} must be one of: {var:2}.',
				'vars'   => array($name, implode(', ', $kind[2]))
			)));

		case 'email':

			if (($value !== '') && !validate_email_address($value)) {

				return api_product_field_refusal($name, ($name === 'email_bcc')
					? lang('The BCC e-mail address is invalid.')
					: lang('The order receipt bcc e-mail address is invalid.'));

			}

			break;

		case 'page':
		case 'form_page':
		case 'product':
		case 'contact_group':

			if (($value === null) || call_user_func($site[$kind[0]], $value)) {

				return null;

			}

			$messages = array(
				'page'          => lang(array('string' => 'There is no page {var:1} that can be chosen here.', 'vars' => array($value))),
				'form_page'     => lang(array('string' => 'There is no custom form page {var:1} that can be chosen here.', 'vars' => array($value))),
				'product'       => lang(array('string' => 'There is no product {var:1} that can be chosen here.', 'vars' => array($value))),
				'contact_group' => lang(array('string' => 'There is no contact group with the id {var:1}.', 'vars' => array($value)))
			);

			return api_product_field_refusal($name, $messages[$kind[0]]);

	}

	// The columns are varchar: a longer text was cut on write without a word.
	if (isset($kind[2]) && is_int($kind[2]) && (mb_strlen((string)$value, 'UTF-8') > $kind[2])) {

		return api_product_field_refusal($name, lang(array(
			'string' => '{var:1} can be at most {var:2} characters long.',
			'vars'   => array($name, $kind[2])
		)));

	}

	return null;

}

// The settings that stand together, as the write would leave them: a
// recurring payment and its period, the custom form and the fields of it that
// are named. Nothing of a group changed, nothing of it is checked.
function api_product_sale_together_problem($left, $stored, $columns, $lists, $site) {

	// Checkout has no length for a payment of no period.
	if ($left['recurring'] && ($left['payment_period'] === '') && (isset($columns['recurring']) || isset($columns['payment_period']))) {

		return api_product_field_refusal('payment_period', lang(array('string' => '{var:1} is required', 'vars' => array('payment_period'))));

	}

	$moved = isset($columns['submit_form_custom_form_page_id']);

	if (!$moved && !$lists && !isset($columns['submit_form_update_where_field'])) {

		return null;

	}

	$form = (int)$left['submit_form_custom_form_page_id'];
	$types = ($form > 0) ? call_user_func($site['form_fields'], $form) : array();
	$where = $left['submit_form_update_where_field'];
	$named = array();

	foreach (array('submit_form_create_fields', 'submit_form_update_fields') as $name) {

		// A row of a field deleted since is dropped by the next save, as the
		// screen drops it; one of the form chosen before has to be sent anew.
		if ($moved || ($left[$name] !== $stored[$name])) {

			$named[$name] = array_column($left[$name], 'form_field_id');

		}

	}

	if (($where !== '') && ($where !== 'reference_code') && ($moved || ($where !== $stored['submit_form_update_where_field']))) {

		$named['submit_form_update_where_field'] = array($where);

	}

	foreach ($named as $name => $ids) {

		foreach ($ids as $id) {

			if (!isset($types[$id])) {

				return api_product_field_refusal($name, lang(array(
					'string' => '{var:1}: the custom form chosen has no field {var:2}. Send the fields of the form together with it.',
					'vars'   => array($name, $id)
				)));

			}

			if (($name === 'submit_form_update_where_field') && ($types[$id] === 'file upload')) {

				return api_product_field_refusal($name, lang(array(
					'string' => '{var:1}: a file upload field is no value to find a form by.',
					'vars'   => array($name)
				)));

			}

		}

	}

	return null;

}

// A product's settings as they are stored, those of a new product for id 0.
function api_product_sale_stored($id) {

	$row = ((int)$id > 0) ? db_item("SELECT * FROM products WHERE id = '" . (int)$id . "' LIMIT 1") : null;

	return is_array($row)
		? api_product_sale_present($row, api_product_sale_stored_values($id))
		: api_product_sale_present(array('commissionable' => 1));

}

// The form values of a product, by action, in the order the screen lists them.
function api_product_sale_stored_values($id) {

	$values = array('create' => array(), 'update' => array());

	foreach ((array)db_items("SELECT action, form_field_id, value FROM product_submit_form_fields WHERE product_id = '" . (int)$id . "' ORDER BY id ASC") as $row) {

		$values[$row['action']][] = $row;

	}

	return $values;

}

// What api_product_sale_read() asks of the site, for one product (0 for a new
// one) and the person who writes it: the pages, products and contact groups
// that person is offered on the product screen.
function api_product_sale_site($id, $user) {

	$id = (int)$id;

	require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');

	$page = function ($kind) use ($user) {

		return function ($page_id) use ($kind, $user) {

			$kinds = pg_picker_kinds();

			return (bool)db_items(pg_picker_select($kinds[$kind], pg_picker_where_for($kinds[$kind], $user)) . " AND (page.page_id = '" . (int)$page_id . "') LIMIT 1");

		};

	};

	return array(
		'gift_cards'    => (defined('ECOMMERCE_GIFT_CARD') && (ECOMMERCE_GIFT_CARD == true)),
		'affiliate'     => (defined('AFFILIATE_PROGRAM') && (AFFILIATE_PROGRAM == true)),
		'starts_later'  => (defined('ECOMMERCE_PAYMENT_GATEWAY') && (ECOMMERCE_PAYMENT_GATEWAY != 'ClearCommerce')),
		'component'     => ($id > 0) && pg_bundles_ready() && pg_bundle_is_component($id),
		'page'          => $page('page'),
		'form_page'     => $page('page_custom_form'),
		'product'       => function ($product_id) {

			return (bool)db_value("SELECT id FROM products WHERE id = '" . (int)$product_id . "'"
				. (pg_schema_has('products', 'recycled') ? " AND recycled = '0'" : '') . " LIMIT 1");

		},
		'contact_group' => function ($group_id) use ($user) {

			return db_value("SELECT id FROM contact_groups WHERE id = '" . (int)$group_id . "' LIMIT 1")
				&& validate_contact_group_access($user, (int)$group_id);

		},
		'form_fields'   => function ($page_id) {

			return array_column((array)db_items("SELECT id, type FROM form_fields WHERE page_id = '" . (int)$page_id . "'"), 'type', 'id');

		}
	);

}

// Writes what api_product_sale_read() answered on a product that is there.
function api_product_sale_write($id, $read) {

	require_once(PG_FUNCTIONS_DIR . '/product_builder.php');

	if ($read['columns']) {

		pg_pb_update_row('products', $read['columns'], 'id', (int)$id);

	}

	if ($read['form_values'] === null) {

		return;

	}

	$posted = array('submit_form_custom_form_page_id' => (int)db_value("SELECT submit_form_custom_form_page_id FROM products WHERE id = '" . (int)$id . "'"));

	foreach ($read['form_values'] as $action => $values) {

		$posted['last_submit_form_' . $action . '_field_number'] = count($values);

		foreach ($values as $index => $value) {

			$posted['submit_form_' . $action . '_field_' . ($index + 1) . '_form_field_id'] = $value['form_field_id'];
			$posted['submit_form_' . $action . '_field_' . ($index + 1) . '_value'] = $value['value'];

		}

	}

	pg_pb_save_submit_form_fields((int)$id, $posted);

}
