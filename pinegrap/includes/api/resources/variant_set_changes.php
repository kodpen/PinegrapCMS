<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * POST /product-groups/variant-sets/{id}: variants added to a variant set
 * that is there or taken out of it, and options added to its attributes. Read
 * and written by includes/fn/variant_set_change.php, as the Workspace's
 * variant_set update is.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(__FILE__) . '/product_groups.php');
require_once(dirname(__FILE__) . '/products.php');

function api_product_groups_variant_sets_update($params) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_whole.php');

	$app = api_current_app();

	$id = (int)$params['id'];

	$group = api_row("SELECT id, name, display_type" . (api_catalog_bin_columns() ? ", recycled" : ", 0 AS recycled") . "
		FROM product_groups WHERE id = '" . $id . "' LIMIT 1");

	if ($group === null) {

		api_fail_not_found(lang('Product group'));

	}

	if ((int)$group['recycled'] === 1) {

		api_fail(409, 'already_recycled', lang('This product group is in the Recycle Bin.'));

	}

	if ($group['display_type'] !== 'select') {

		api_fail_validation(lang('This product group is not a variant set.'), 'id');

	}

	$raw = isset($params['variants']) ? array_values((array)$params['variants']) : array();

	$change = array(
		'axes'     => array(),
		'variants' => api_product_group_variant_rows($raw),
		'remove'   => isset($params['remove']) ? array_map('intval', (array)$params['remove']) : array(),
		'measures' => array()
	);

	foreach ($raw as $index => $entry) {

		$change['variants'][$index]['stock_given'] = isset($entry['inventory']);

	}

	if (!empty($params['axes'])) {

		$change['axes'] = pg_variant_whole_axes($params['axes']);

		if ($change['axes'] === null) {

			api_fail_validation(lang(array('string' => '{var:1} is a list of {name, options}: each attribute once, each of its options once.', 'vars' => 'axes')), 'axes');

		}

	}

	$params = api_product_measures_or_fail($params);

	foreach (array('weight', 'length', 'width', 'height') as $measure) {

		if (isset($params[$measure])) {

			$change['measures'][$measure] = $params[$measure];

		}

	}

	$plan = pg_variant_change_plan($id, $change);

	if ($plan['error'] !== '') {

		api_product_groups_variant_sets_refuse($plan);

	}

	api_answer_warnings(pg_variant_change_notes($plan));

	$measures = api_product_groups_variant_sets_measures($change['measures'] + $plan['shared']['common']);

	api_dry_run_stop('updated', 'variant_set', array(
		'id'       => $id,
		'added'    => count($change['variants']),
		'removed'  => count($plan['remove']),
		'variants' => $plan['total'],
		'prices'   => $plan['prices'],
		'measures' => $change['variants'] ? $measures : null,
		'new'      => pg_variant_whole_new_lines($plan)
	));

	$written = pg_variant_change_write($id, $change, api_products_create_defaults((int)$app['owner']['id']), (int)$app['owner']['id'], array('price_source' => 'api', 'api' => true));

	if ($written['code'] === 500) {

		api_fail_server($written['error']);

	}

	// Another request changed the set, or took a name, meanwhile.
	if ($written['error'] !== '') {

		api_fail(409, 'conflict', $written['error'], $written['field']);

	}

	foreach ($written['added'] as $product_id) {

		pg_audit_record('create', 'products', $product_id);

	}

	log_activity(lang(array(
		'string' => 'Variant set ({var:1}) was changed through the API by the application {var:2} (key {var:3}): {var:4} added, {var:5} taken out.',
		'vars'   => array($group['name'], $app['name'], $app['api_key'], count($written['added']), count($written['removed']))
	)), $app['owner']['username']);

	pg_announce('product_group.updated', array('id' => $id, 'name' => $group['name']), array('listeners' => false));

	$row = api_row(api_product_group_select() . " WHERE id = '" . $id . "' LIMIT 1");

	api_ok(array(
		'product_group' => api_product_group_present($row, api_product_group_extras(array($id), true), true),
		'added_ids'     => $written['added'],
		'removed_ids'   => array_keys($written['removed']),
		'measures'      => $written['added'] ? $measures : null
	));

}

// A change that cannot be written, in the code its reason has.
function api_product_groups_variant_sets_refuse($plan) {

	if ($plan['code'] === 409) {

		api_fail(409, 'name_taken', $plan['error'], $plan['field']);

	}

	api_fail_validation($plan['error'], $plan['field']);

}

// The weight and sizes the new variants get, each beside its unit. Pure.
function api_product_groups_variant_sets_measures($row) {

	$row += array('weight' => 0, 'length' => 0, 'width' => 0, 'height' => 0);

	return array(
		'weight' => api_product_measure_weight($row['weight']),
		'length' => api_product_measure_size($row['length']),
		'width'  => api_product_measure_size($row['width']),
		'height' => api_product_measure_size($row['height'])
	) + api_product_measure_unit_names();

}

function api_variant_set_measures_schema() {

	return array(
		'weight'         => 'number?',
		'length'         => 'number?',
		'width'          => 'number?',
		'height'         => 'number?',
		'weight_unit'    => 'string',
		'dimension_unit' => 'string'
	);

}
