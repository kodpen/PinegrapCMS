<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Product attributes: what a variant is told apart by (Size, Colour) and the
// options it comes in (S, M, L), or a quality of the product or a way to look
// at it, as its role says (includes/fn/product_attribute_kinds.php). A product
// carries one option per attribute
// (POST /products, attributes) and a product group lists the attributes its
// variants are picked by.
//
// Made, changed and removed as on the product attribute screens, under the
// products scope that already writes which options a product carries. The
// name is the attribute's code and unique; the label is what the shop shows.
//
// Options are never removed by being left out: an option goes only when its id
// is sent in remove_option_ids, and with it every product's link to it, as the
// attribute screen removes it. Removing an attribute a product or a group uses
// asks for force, because it takes the attribute off all of them at once.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(dirname(__FILE__)) . '/list_order.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_write.php');

// The attribute as the Site Log names it: old → new on a rename, as the
// attribute screen writes it.
function api_product_attribute_log_name($old, $new) {

	return ((string)$old === (string)$new) ? (string)$new : $old . ' → ' . $new;

}

// $kind is the attribute's: only a number has an amount.
function api_product_attribute_option_present($row, $kind = PG_ATTRIBUTE_KIND_TEXT) {

	$text = function ($key) use ($row) {

		return ((string)($row[$key] ?? '') !== '') ? (string)$row[$key] : null;

	};

	return array(
		'id'       => (int)$row['id'],
		'label'    => (string)$row['label'],
		// The "no thanks" choice: picking it means the shopper wants none of
		// what the attribute offers.
		'no_value' => ((int)$row['no_value'] === 1),
		'color'    => $text('color'),
		'color2'   => $text('color2'),
		'image'    => ($text('image_name') !== null) ? pg_product_picture_url($row['image_name'], URL_SCHEME . HOSTNAME_SETTING . PATH) : null,
		'amount'   => (($kind === PG_ATTRIBUTE_KIND_NUMBER) && isset($row['amount'])) ? (float)$row['amount'] : null,
		'meaning_value' => $text('meaning_value')
	);

}

function api_product_attribute_option_schema() {

	return array(
		'id'       => 'integer',
		'label'    => 'string',
		'no_value' => 'boolean',
		'color'    => 'string?',
		'color2'   => 'string?',
		'image'    => 'string?',
		'amount'   => 'number?',
		'meaning_value' => 'string?'
	);

}

// A row of options_not_chosen (pg_product_attribute_meaning_open()).
function api_product_attribute_option_not_chosen_schema() {

	return array(
		'id'         => 'integer',
		'label'      => 'string',
		'suggestion' => 'string?'
	);

}

function api_product_attribute_present($row, $extras) {

	$id = (int)$row['id'];
	// The plain ones on a site whose database has none of them yet.
	$settings = pg_product_attribute_settings_of($row);

	return array(
		'id'              => $id,
		'name'            => (string)$row['name'],
		'label'           => (string)$row['label'],
		'role'            => $settings['role'],
		// A quality a product can have several of.
		'several'         => $settings['several'],
		'kind'            => $settings['kind'],
		'unit'            => $settings['unit'],
		'meaning'         => ($settings['meaning'] !== '') ? $settings['meaning'] : null,
		'view_list'       => $settings['view_list'],
		'view_product'    => $settings['view_product'],
		'options'         => isset($extras['options'][$id]) ? $extras['options'][$id] : array(),
		// The options a person has yet to tie to a value of the meaning.
		'options_not_chosen' => pg_product_attribute_meaning_value_ready() ? pg_product_attribute_meaning_open($settings['meaning'], $extras['options'][$id] ?? array()) : array(),
		// How many products carry one of its options, and how many product
		// groups pick their variants by it, Recycle Bin included.
		'products'        => isset($extras['products'][$id]) ? (int)$extras['products'][$id] : 0,
		'product_groups'  => isset($extras['product_groups'][$id]) ? (int)$extras['product_groups'][$id] : 0,
		'created_at'      => api_time($row['created_timestamp']),
		'updated_by'      => ((string)$row['last_modified_username'] !== '') ? (string)$row['last_modified_username'] : null,
		'updated_at'      => api_time($row['last_modified_timestamp']),
		'updated_at_unix' => (int)$row['last_modified_timestamp']
	);

}

function api_product_attribute_schema() {

	return array(
		'id'              => 'integer',
		'name'            => 'string',
		'label'           => 'string',
		'role'            => 'string',
		'several'         => 'boolean',
		'kind'            => 'string',
		'unit'            => 'string',
		'meaning'         => 'string?',
		'view_list'       => 'string',
		'view_product'    => 'boolean',
		'options'         => 'ProductAttributeOption[]',
		'options_not_chosen' => 'ProductAttributeOptionNotChosen[]',
		'products'        => 'integer',
		'product_groups'  => 'integer',
		'created_at'      => 'datetime?',
		'updated_by'      => 'string?',
		'updated_at'      => 'datetime?',
		'updated_at_unix' => 'integer'
	);

}

function api_product_attribute_select() {

	return "SELECT product_attributes.*, last_modified_user.user_username AS last_modified_username
		FROM product_attributes
		LEFT JOIN user AS last_modified_user ON last_modified_user.user_id = product_attributes.last_modified_user_id";

}

// Options and usage for many attributes in three queries, whatever the page
// size.
function api_product_attribute_extras($ids) {

	$extras = array('options' => array(), 'products' => array(), 'product_groups' => array());

	$ids = array_values(array_unique(array_map('intval', $ids)));

	if (empty($ids)) {

		return $extras;

	}

	$in = implode(',', $ids);

	foreach (api_rows("SELECT * FROM product_attribute_options
		WHERE product_attribute_id IN (" . $in . ")
		ORDER BY product_attribute_id ASC, sort_order ASC, id ASC") as $row) {

		$extras['options'][(int)$row['product_attribute_id']][] = api_product_attribute_option_present($row, pg_product_attribute_setting($row['product_attribute_id'])['kind']);

	}

	foreach (api_rows("SELECT attribute_id, COUNT(DISTINCT product_id) AS products FROM products_attributes_xref
		WHERE attribute_id IN (" . $in . ") GROUP BY attribute_id") as $row) {

		$extras['products'][(int)$row['attribute_id']] = (int)$row['products'];

	}

	foreach (api_rows("SELECT attribute_id, COUNT(DISTINCT product_group_id) AS product_groups FROM product_groups_attributes_xref
		WHERE attribute_id IN (" . $in . ") GROUP BY attribute_id") as $row) {

		$extras['product_groups'][(int)$row['attribute_id']] = (int)$row['product_groups'];

	}

	return $extras;

}

function api_product_attribute_load_or_fail($id) {

	$row = api_row(api_product_attribute_select() . " WHERE product_attributes.id = '" . (int)$id . "' LIMIT 1");

	if ($row === null) {

		api_fail_not_found(lang('Product attribute'));

	}

	return $row;

}

function api_product_attribute_answer($id, $status = 200) {

	$row = api_product_attribute_load_or_fail($id);

	api_ok(api_product_attribute_present($row, api_product_attribute_extras(array((int)$row['id']))), $status);

}

// By id, so a page boundary never moves when an attribute is renamed.
function api_product_attributes_list($params) {

	$where = array();

	if (isset($params['q']) && $params['q'] !== '') {

		$like = escape(escape_like($params['q']));

		$where[] = "(product_attributes.name LIKE '%" . $like . "%' OR product_attributes.label LIKE '%" . $like . "%')";

	}

	// sort=newest walks the id the other way (list_order.php).
	$descending = api_list_descending($params);

	$cursor = api_list_cursor($params, $descending);

	if ($cursor !== null) {

		$where[] = api_list_keyset_sql('', 'product_attributes.id', $cursor, $descending);

	}

	$limit = (int)$params['limit'];

	$rows = api_rows(api_product_attribute_select()
		. (empty($where) ? '' : ' WHERE ' . implode(' AND ', $where)) . "
		ORDER BY " . api_list_order_sql('', 'product_attributes.id', $descending) . "
		LIMIT " . ($limit + 1));

	$next = null;

	if (count($rows) > $limit) {

		array_pop($rows);

		$last = end($rows);

		$next = api_list_cursor_encode((int)$last['id'], (int)$last['id'], $descending);

	}

	$ids = array();

	foreach ($rows as $row) {

		$ids[] = (int)$row['id'];

	}

	$extras = api_product_attribute_extras($ids);

	$out = array();

	foreach ($rows as $row) {

		$out[] = api_product_attribute_present($row, $extras);

	}

	api_ok_list($out, $limit, $next);

}

function api_product_attributes_get($params) {

	api_product_attribute_answer($params['id']);

}
function api_product_attribute_options_or_fail($raw, $with_ids) {

	$read = pg_product_attribute_options_from($raw, $with_ids);

	if ($read['problem'] !== null) {

		api_fail_validation(pg_product_attribute_options_problem_text($read['problem'], $with_ids), 'options');

	}

	return api_product_attribute_pictures_or_fail($read['options']);

}

// A swatch's picture is a file of the Files library, sent by its name or by
// this site's own address of it, as a product's images are. The name is
// compared letter for letter: the table's collation reads kase.jpg as kaşe.jpg.
function api_product_attribute_pictures_or_fail($options) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_pictures.php');

	foreach ($options as $index => $option) {

		if ((string)($option['image_name'] ?? '') === '') {

			continue;

		}

		$name = pg_product_picture_own_name($option['image_name'], URL_SCHEME . HOSTNAME_SETTING . PATH);

		$file = api_row("SELECT type FROM files WHERE name = BINARY '" . escape($name) . "' LIMIT 1");

		if ($file === null) {

			api_fail_validation(lang(array('string' => 'There is no file named {var:1} in the Files library.', 'vars' => array($name))), 'options');

		}

		if (!in_array(strtolower((string)$file['type']), array('jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg'), true)) {

			api_fail_validation(lang(array('string' => 'The file {var:1} is not an image.', 'vars' => array($name))), 'options');

		}

		$options[$index]['image_name'] = $name;

	}

	return $options;

}

// The attribute's name is its code: the shop, the importers and product
// groups refer to it by name, so a second attribute of the same name would be
// a mapping resolved to the wrong one sooner or later.
function api_product_attribute_name_or_fail($name, $except_id = 0) {

	$name = trim((string)$name);

	if ($name === '') {

		api_fail_validation(lang(array('string' => '{var:1} is required.', 'vars' => array('name'))), 'name');

	}

	$taken = pg_product_attribute_name_taken($name, $except_id);

	if ($taken > 0) {

		api_fail(409, 'name_taken', pg_product_attribute_name_taken_text($name, $taken), 'name');

	}

	return $name;

}

// The settings a call names. null leaves a field as it is, but for meaning,
// where it is the answer for none.
function api_product_attribute_settings_sent($params) {

	$sent = array();

	foreach (array('kind', 'role', 'unit', 'view_list', 'view_product', 'several') as $field) {

		if (isset($params[$field])) { $sent[$field] = $params[$field]; }

	}

	if (array_key_exists('meaning', $params)) { $sent['meaning'] = (string)$params['meaning']; }

	return $sent;

}

// Answers a problem of pg_product_attribute_settings_plan(): products or
// variant sets in the way are 409 attribute_in_use, fields that contradict
// each other or the options 422, a site before its upgrade 503.
function api_product_attribute_refuse($problem) {

	if ($problem === null) {

		return;

	}

	if ($problem['status'] === 'unready') {

		api_fail(503, 'service_unavailable', $problem['text']);

	}

	if ($problem['status'] === 'in_use') {

		api_fail(409, 'attribute_in_use', $problem['text'], ($problem['field'] !== '') ? $problem['field'] : null);

	}

	api_fail_validation($problem['text'], $problem['field']);

}

function api_product_attributes_create($params) {

	$app = api_current_app();

	$name = api_product_attribute_name_or_fail($params['name']);

	$label = isset($params['label']) ? (string)$params['label'] : '';

	$options = api_product_attribute_options_or_fail($params['options'], false);

	if (empty($options)) {

		api_fail_validation(lang('Please add an option.'), 'options');

	}

	$settings = api_product_attribute_settings_sent($params);

	api_product_attribute_refuse(pg_product_attribute_settings_plan(0, pg_product_attribute_settings_of(array()), $settings, array_map(function ($option) {

		return $option + array('touched' => true);

	}, $options), 'api_rows')['problem']);

	api_dry_run_stop('created', 'product_attribute', array('name' => $name, 'options' => count($options)));

	$id = pg_product_attribute_create($name, $label, $options, (int)$app['owner']['id'], $settings);

	if ($id <= 0) {

		api_fail_server();

	}

	pg_audit_attribute_record('create', $id);

	log_activity(lang(array(
		'string' => 'Product attribute ({var:1}) was created through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($name, $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	api_product_attribute_answer($id, 201);

}

// Only what is sent is changed. options changes the options it names by id
// and adds the ones without one at the end; the others stay as they are.
function api_product_attributes_update($params) {

	$app = api_current_app();

	$row = api_product_attribute_load_or_fail($params['id']);

	$id = (int)$row['id'];

	$set = array();

	if (isset($params['name'])) {

		$set['name'] = ((string)$params['name'] === (string)$row['name'])
			? (string)$row['name']
			: api_product_attribute_name_or_fail($params['name'], $id);

	}

	if (isset($params['label'])) {

		$set['label'] = (string)$params['label'];

	}

	$settings = api_product_attribute_settings_sent($params);

	$sent = array_key_exists('options', $params) ? api_product_attribute_options_or_fail($params['options'], true) : array();

	$remove = array();

	if (array_key_exists('remove_option_ids', $params)) {

		foreach ((array)$params['remove_option_ids'] as $option_id) {

			if (!is_numeric($option_id) || ((int)$option_id <= 0)) {

				api_fail_validation(lang('remove_option_ids must be a list of option ids.'), 'remove_option_ids');

			}

			$remove[] = (int)$option_id;

		}

	}

	// An empty list was sent too: it is what the read answers for an attribute
	// without options.
	if (empty($set) && empty($settings) && !array_key_exists('options', $params) && !array_key_exists('remove_option_ids', $params)) {

		api_fail_validation(lang('No writable field was sent.'));

	}

	$current = pg_product_attribute_options_of($id);

	$plan = pg_product_attribute_option_plan($current, $sent, $remove);

	if ($plan['problem'] !== null) {

		$problem = $plan['problem'];

		$field = (($problem['kind'] === 'empty') || (($problem['kind'] === 'foreign') && ($problem['label'] === ''))) ? 'remove_option_ids' : 'options';

		api_fail_validation(pg_product_attribute_plan_problem_text($problem, $id, $current), $field);

	}

	$before = pg_product_attribute_settings_of($row);

	$after = pg_product_attribute_settings_plan($id, $before, $settings, pg_product_attribute_plan_options($current, $plan), 'api_rows');

	api_product_attribute_refuse($after['problem']);

	api_dry_run_stop('updated', 'product_attribute', array(
		'id'              => $id,
		'changes'         => array_merge(array_keys($set), array_keys(array_intersect_key(array_diff_assoc($after['after'], $before), $settings))),
		'options_changed' => count($plan['update']),
		'options_added'   => count($plan['insert']),
		'options_removed' => count($plan['remove'])
	));

	$audit_before = pg_audit_attribute($id);

	// Refused here (another change was saved meanwhile), nothing is written.
	api_product_attribute_refuse(pg_product_attribute_update($id, $set, $plan, (int)$app['owner']['id'], $settings));

	pg_audit_attribute_record('update', $id, $audit_before);

	log_activity(lang(array(
		'string' => 'Product attribute ({var:1}) was changed through the API by the application {var:2} (key {var:3}).',
		'vars'   => array(api_product_attribute_log_name($row['name'], isset($set['name']) ? $set['name'] : $row['name']), $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	api_product_attribute_answer($id);

}

// As on the attribute screen: the attribute, its options and every product's
// and product group's link to it. It cannot be undone, and taking an attribute
// off products changes what the shop offers, so one that is in use asks for
// force.
function api_product_attributes_delete($params) {

	$app = api_current_app();

	$row = api_product_attribute_load_or_fail($params['id']);

	$id = (int)$row['id'];

	$extras = api_product_attribute_extras(array($id));

	$products = isset($extras['products'][$id]) ? (int)$extras['products'][$id] : 0;

	$groups = isset($extras['product_groups'][$id]) ? (int)$extras['product_groups'][$id] : 0;

	if ((($products > 0) || ($groups > 0)) && empty($params['force'])) {

		api_fail(409, 'attribute_in_use', lang(array(
			'string' => 'This attribute is on {var:1} products and {var:2} product groups. Send force=true to take it off them and delete it.',
			'vars'   => array($products, $groups)
		)));

	}

	api_dry_run_stop('deleted', 'product_attribute', array('id' => $id, 'products' => $products, 'product_groups' => $groups));

	$audit_before = pg_audit_attribute($id);

	pg_product_attribute_delete($id);

	pg_audit_attribute_record('delete', $id, $audit_before);

	log_activity(lang(array(
		'string' => 'Product attribute ({var:1}) was deleted through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($row['name'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	api_ok(array('id' => $id, 'deleted' => true, 'products' => $products, 'product_groups' => $groups));

}
