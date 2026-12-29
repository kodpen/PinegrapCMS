<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that what a GET of the external API answers can go back in the PATCH
 * of the same field: every pair of the route tables is compared, so a new
 * route is judged too, and each field that was refused is tried. Tests as
 * well that the document declares warnings on every write the router may add
 * them to (api_openapi_with_warnings()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/router.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/product_sale_settings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/design_ads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/users.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/api.php');

function api_sent_back_test_routes()
{
	return array_merge(api_schema(), erp_api_routes(), ws_api_routes(), translate_api_routes());
}

// A described schema with its references put in.
function api_sent_back_test_open($schema)
{
	static $objects = null;

	if ($objects === null) {
		api_openapi_load_declarations();
		$objects = api_openapi_objects() + erp_openapi_objects() + ws_openapi_objects() + translate_openapi_objects();
	}

	if (isset($schema['$ref'])) {
		$name = substr($schema['$ref'], strlen('#/components/schemas/'));

		return isset($objects[$name]) ? api_openapi_type_spec(call_user_func($objects[$name])) : array();
	}

	if (isset($schema['allOf'])) {
		$properties = array();

		foreach ($schema['allOf'] as $part) {
			$part = api_sent_back_test_open($part);
			$properties += isset($part['properties']) ? $part['properties'] : array();
		}

		return array('type' => 'object', 'nullable' => !empty($schema['nullable']), 'properties' => $properties);
	}

	return $schema;
}

// The fields the read of a record answers: its GET, its row in the list where
// it has none of its own, else what the write itself answers.
function api_sent_back_test_answered($route, $reads)
{
	$list = preg_replace('~/\{[^}]+\}$~', '', $route['path']);
	$read = isset($reads[$route['path']]) ? $reads[$route['path']] : (isset($reads[$list]) ? $reads[$list] : $route);
	$schema = api_sent_back_test_open((array) api_openapi_success_schema($read));

	if (!isset($reads[$route['path']]) && isset($schema['properties']['data']['items'])) {
		$schema = api_sent_back_test_open($schema['properties']['data']['items']);
	}

	return isset($schema['properties']) ? $schema['properties'] : array();
}

// Whether the document says a success may carry warnings.
function api_sent_back_test_warns($schema)
{
	$schema = api_sent_back_test_open($schema);

	return isset($schema['properties']['warnings']);
}

function test_api_every_write_the_router_may_warn_on_declares_warnings()
{
	$missing = array();
	$lists = 0;
	$updates = 0;

	foreach (api_sent_back_test_routes() as $route) {
		$methods = array_merge(array($route['method']), isset($route['also_accepts']) ? $route['also_accepts'] : array());
		$list = false;

		foreach (isset($route['params']) ? $route['params'] : array() as $param) {
			// The rule of api_unread_fields().
			$list = $list || (isset($param['of']) && is_array($param['of']) && empty($param['more_fields']));
		}

		$update = in_array('PATCH', $methods, true);

		if (!empty($route['binary']) || (!$list && !$update)) {
			continue;
		}

		$lists += $list ? 1 : 0;
		$updates += $update ? 1 : 0;

		foreach (api_openapi_responses($route) as $code => $answer) {
			if (($code >= 200) && ($code < 300) && isset($answer['content']['application/json']['schema'])) {
				$schema = $answer['content']['application/json']['schema'];

				foreach (isset($schema['anyOf']) ? $schema['anyOf'] : array($schema) as $one) {
					// A rehearsal's answer declares them for every write.
					if (($one !== array('$ref' => '#/components/schemas/DryRun')) && !api_sent_back_test_warns($one)) {
						$missing[] = $route['id'] . ' ' . $code;
					}
				}
			}
		}
	}

	pg_assert_same(array(), $missing, 'a write whose answer may carry warnings and does not say so');
	pg_assert_true(($lists > 40) && ($updates > 80), 'the walk found the writes: ' . $lists . ' with a list, ' . $updates . ' updates');
}

function test_api_warnings_of_an_answer_stay_as_it_declares_them()
{
	$own = api_openapi_with_warnings(array('type' => 'object', 'properties' => array('warnings' => array('type' => 'array', 'items' => array('type' => 'object')))));
	pg_assert_same('object', $own['properties']['warnings']['items']['type'], 'a flow warns in objects');

	$component = array('$ref' => '#/components/schemas/ProductGroupUpdated');
	pg_assert_same($component, api_openapi_with_warnings($component), 'a component with warnings is left as it is');

	$added = api_openapi_with_warnings(array('$ref' => '#/components/schemas/Folder'));
	pg_assert_same('#/components/schemas/Folder', $added['allOf'][0]['$ref']);
	pg_assert_same('string', $added['allOf'][1]['properties']['warnings']['items']['type']);

	$plain = api_openapi_responses(array('id' => 'x.y', 'method' => 'POST', 'returns' => 'Product', 'params' => array(array('name' => 'ids', 'in' => 'body', 'type' => 'list', 'of' => 'integer'))));
	pg_assert_same('#/components/schemas/Product', $plain['200']['content']['application/json']['schema']['$ref'], 'a list of numbers holds nothing unread');
}

// Fields whose PATCH takes less than the type their GET answers, each looked
// at: the read never answers the missing value, or the limit protects.
function api_sent_back_test_kept()
{
	$kept = array(
		'the record always holds one of the values' => array(
			'campaigns.profiles.update' => 'action format purpose schedule_base schedule_period schedule_unit',
			'campaigns.update' => 'purpose', 'design.ad_regions.update' => 'display_type transition_type',
			'erp.accounts.update' => 'kind status', 'erp.invoices.update' => 'direction', 'folders.update' => 'access',
			'key_codes.update' => 'report', 'marketplaces.repricing.update' => 'strategy',
			'menus.update' => 'effect first_level_popup_position second_level_popup_position',
			'product_attributes.update' => 'kind role view_list',
			'products.sale_settings_update' => 'form_quantity_type gift_card_email_format submit_form_quantity_type',
			'products.update' => 'dimension_unit selection_type tax_class weight_unit', 'short_links.update' => 'destination_type',
			'store.ship_date_adjustments.update' => 'direction', 'users.update' => 'role', 'webhooks.update' => 'status',
			'workspace.channels.columns.update' => 'tone', 'workspace.flow_templates.update' => 'category', 'workspace.labels.update' => 'tone',
			'workspace.mail_conversations.update' => 'status', 'workspace.personal_plans.update' => 'repeat_end visibility',
			'workspace.plan_items.update' => 'kind scope', 'workspace.tasks.update' => 'priority status'
		),
		'a state the record reaches by another step is not set by hand' => array(
			'campaigns.sms.update' => 'status', 'campaigns.update' => 'status', 'commissions.update' => 'status', 'orders.update' => 'status'
		),
		'the record cannot be without it' => array(
			'design.ads.update' => 'ad_region_id', 'erp.expenses.update' => 'category_id', 'erp.invoices.update' => 'account_id',
			'erp.purchase_orders.update' => 'account_id', 'erp.quotes.update' => 'account_id', 'pages.update' => 'folder_id',
			'store.ship_date_adjustments.update' => 'days shipping_method_id', 'store.states.update' => 'country_id', 'store.verified_addresses.update' => 'state_id'
		),
		'counted from 1, or read as at least 1' => array(
			'bookings.resources.update' => 'position', 'design.auto_dialogs.update' => 'open_scroll', 'products.update' => 'default_quantity',
			'workspace.messages.canvas.edit' => 'version', 'workspace.messages.page.edit' => 'version', 'workspace.personal_plans.update' => 'repeat_every',
			'workspace.table_columns.update' => 'position', 'workspace.table_rows.update' => 'revision'
		),
		'the write takes another shape than the read by design' => array(
			'content_review.update' => 'interval_months', 'erp.accounts.update' => 'address', 'pages.update' => 'comments',
			'products.update' => 'bundle inventory', 'workspace.memory.update' => 'tags'
		)
	);
	$flat = array();

	foreach ($kept as $routes) {
		foreach ($routes as $id => $fields) {
			foreach (explode(' ', $fields) as $field) {
				$flat[] = $id . ' ' . $field;
			}
		}
	}

	return $flat;
}

function test_api_what_a_get_answers_can_go_back_in_the_patch()
{
	$written = array('int' => 'integer', 'money' => 'integer', 'decimal' => 'number', 'bool' => 'boolean', 'list' => 'array', 'object' => 'object');
	$reads = array();
	$found = array();
	$pairs = 0;

	foreach (api_sent_back_test_routes() as $route) {
		if (($route['method'] === 'GET') && empty($route['binary'])) {
			$reads[$route['path']] = $route;
		}
	}

	foreach (api_sent_back_test_routes() as $route) {
		if (!in_array('PATCH', array_merge(array($route['method']), isset($route['also_accepts']) ? $route['also_accepts'] : array()), true)) {
			continue;
		}

		$answered = api_sent_back_test_answered($route, $reads);

		foreach ($route['params'] as $param) {
			if ((($param['in'] ?? 'query') !== 'body') || !isset($answered[$param['name']])) {
				continue;
			}

			$pairs++;
			$field = api_sent_back_test_open($answered[$param['name']]);
			$type = isset($param['type']) ? $param['type'] : 'string';
			$blank = !empty($param['nullable']) || !empty($param['blank']);
			// A field that may be null answers its nothing as null, and null
			// is never refused: it clears or counts as not sent.
			$null = !empty($field['nullable']);

			$short = (isset($param['min']) && ($param['min'] > 0) && !$null && empty($param['blank']))
				|| (($type === 'enum') && !$blank && !$null && empty($field['enum']))
				|| (empty($param['blank']) && (($written[$type] ?? 'string') !== ($field['type'] ?? '')));

			if ($short) {
				$found[] = $route['id'] . ' ' . $param['name'];
			}
		}
	}

	$kept = api_sent_back_test_kept();

	pg_assert_same(array(), array_values(array_diff($found, $kept)), 'the read may answer a value the write refuses: take it (nullable, blank, a smaller min), or put it in the list with its reason');
	pg_assert_same(array(), array_values(array_diff($kept, $found)), 'no longer refused, take it off the list');
	pg_assert_true($pairs > 400, 'the walk compared the fields: ' . $pairs);
}

// The body of one update route as the router reads it.
function api_sent_back_test_read($id, $body)
{
	foreach (api_sent_back_test_routes() as $route) {
		if ($route['id'] === $id) {
			return api_validate_collect($route + array('path_values' => array('id' => '4', 'product_id' => '4')), $body, array_keys($body));
		}
	}

	return null;
}

function test_api_ad_region_interval_0_is_the_blank()
{
	$row = array('display_type' => 'dynamic', 'transition_type' => 'fade', 'transition_duration' => '0', 'slideshow' => '1', 'slideshow_interval' => '7', 'slideshow_continuous' => '1');

	foreach (array('design.ad_regions.update', 'design.ad_regions.create') as $id) {
		foreach (array(0, null) as $sent) {
			$read = api_sent_back_test_read($id, array('name' => 'A', 'interval' => $sent));

			pg_assert_same(array(), $read['errors'], $id);
			$fields = api_design_ad_region_fields($row, $read['values']);
			pg_assert_same('', $fields['slideshow_interval'], $id . ' ' . json_encode($sent));
		}
	}

	$fields = api_design_ad_region_fields($row, array('interval' => 5));
	pg_assert_same('5', $fields['slideshow_interval']);

	$over = api_sent_back_test_read('design.ad_regions.update', array('interval' => 1000));
	pg_assert_same(1, count($over['errors']), 'the most stays');
}

// 'blank' takes the empty text alone: null still counts as not sent.
function test_api_blank_field_takes_the_empty_text_and_leaves_null()
{
	foreach (array('products.sale_settings_update' => 'payment_period', 'workspace.personal_plans.update' => 'repeat_count') as $id => $name) {
		$blank = api_sent_back_test_read($id, array($name => ''));
		pg_assert_same(array(), $blank['errors'], $id);
		pg_assert_same('', $blank['values'][$name]);

		$null = api_sent_back_test_read($id, array($name => null));
		pg_assert_false(array_key_exists($name, $null['values']), $id . ': null is not sent');

		$wrong = api_sent_back_test_read($id, array($name => 'x'));
		pg_assert_same(1, count($wrong['errors']), $id . ': anything else is judged as before');
	}

	// The MCP tool lists the empty text among the values.
	require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
	$period = array('name' => 'p', 'in' => 'body', 'type' => 'enum', 'values' => array('Monthly'), 'blank' => true);
	$tool = pg_mcp_param_schema($period);
	pg_assert_same(array('Monthly', ''), $tool['enum']);

	$site = array('gift_cards' => true, 'affiliate' => true, 'starts_later' => true, 'component' => false);
	$stored = api_product_sale_present(array('id' => 4), array());

	pg_assert_same('', $stored['payment_period']);

	$back = api_product_sale_read(array('payment_period' => ''), $stored, $site);
	pg_assert_false(isset($back['refused']), 'the product never had a period');

	$cleared = api_product_sale_read(array('payment_period' => ''), array('payment_period' => 'Monthly') + $stored, $site);
	pg_assert_true(isset($cleared['refused']), 'a chosen period is not taken away');
}

function test_api_users_rights_go_back_with_one_the_site_does_not_offer()
{
	$fields = array('role' => 3, 'manage_erp' => '1', 'manage_contacts' => 'no');
	$held = api_user_permissions_present(array('manage_erp' => '1', 'use_assistants' => '0', 'user_set_page_type_catalog' => '1'));
	$apply = function ($rights) use ($fields, $held) {
		return api_user_fields_apply($fields, array('permissions' => $rights), 0, array('manage_contacts'), array('folder_view'), $held);
	};

	$whole = array('manage_contacts' => true, 'manage_erp' => true, 'use_assistants' => false, 'page_types' => array('catalog', 'folder_view'));
	$done = $apply($whole);
	pg_assert_same('yes', $done['fields']['manage_contacts'] ?? '', 'the rights as GET answers them, one changed');
	pg_assert_same('1', $done['fields']['manage_erp'] ?? '', 'the one not offered keeps its value');
	pg_assert_same('1', $done['fields']['set_page_type_folder_view'] ?? '');
	pg_assert_false(isset($done['fields']['use_assistants']), 'a right that is only read is not written');

	foreach (array(array('manage_erp' => false), array('use_assistants' => true), array('manage_ecommerce' => true), array('manage_erp' => 1), array('nothing' => false), array('page_types' => array('order_form'))) as $changed) {
		$refused = $apply($changed);
		pg_assert_same('permissions', $refused['field'] ?? '', json_encode($changed));
	}

	pg_assert_true(in_array('use_assistants', api_user_write_columns(array('assistants' => true), false), true), 'the write reads the right it compares');
	pg_assert_false(in_array('use_assistants', api_user_write_columns(array(), false), true));
}

// One handler of a resource, run in a namespace of its own on stand-ins: gives
// the code of a refusal, or what was answered and written.
function api_sent_back_test_handler($file, $function, $stand_ins, $params)
{
	$space = 'PgTestSentBack_' . $function;

	if (!function_exists($space . '\\' . $function)) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/' . $file);
		$start = (int) strpos($source, 'function ' . $function . '(');
		$body = substr($source, $start, strpos($source, "\n}", $start) + 2 - $start);

		eval('namespace ' . $space . ';
			class Stop extends \Exception {}
			class Calls { public static $wrote = 0; }
			function api_current_app() { return array("name" => "Sync", "api_key" => "k1", "owner" => array("id" => 1, "role" => 0, "username" => "owner")); }
			function api_fail_validation($text, $field = "") { throw new Stop("422 " . $field); }
			function api_fail($status, $code) { throw new Stop($status . " " . $code); }
			function api_dry_run_stop() {}
			function api_exec($sql) { Calls::$wrote++; }
			function api_ok($data) { throw new Stop("ok"); }
			' . $stand_ins . $body);
	}

	$calls = $space . '\\Calls';
	$calls::$wrote = 0;

	try {
		call_user_func($space . '\\' . $function, $params);
	} catch (\Exception $stop) {
		return $stop->getMessage() . ', wrote ' . $calls::$wrote;
	}

	return 'nothing';
}

// The value a record already has, sent alone: answered with the record,
// nothing written. A request with no field in it is refused as before.
function test_api_a_value_the_record_already_has_is_no_empty_request()
{
	$folder = '
		function api_folders_caller() { return array(); }
		function api_folders_person($caller) { return array(); }
		function api_folder_load_or_fail($id) { return array("folder_parent" => "2", "folder_name" => "A", "folder_level" => "1"); }
		function api_folder_drafts_id() { return 90; }
		function api_folder_bin_ids() { return array(91); }
		function pg_folder_edit_access() { return true; }
		function api_folder_tree() { return array(4 => array("access" => "", "parent" => 2)); }
		function api_folder_access_in($access) { return ($access === "inherit") ? "" : $access; }
		function api_folder_answer($id) { throw new Stop("ok"); }
	';

	pg_assert_same('ok, wrote 0', api_sent_back_test_handler('folders.php', 'api_folders_update', $folder, array('id' => 4, 'parent_id' => 2)));
	pg_assert_same('ok, wrote 0', api_sent_back_test_handler('folders.php', 'api_folders_update', $folder, array('id' => 4, 'access' => 'inherit')));
	pg_assert_same('422 , wrote 0', api_sent_back_test_handler('folders.php', 'api_folders_update', $folder, array('id' => 4)));

	$link = '
		function api_short_links_helpers() {}
		function api_short_link_live_or_fail($id) { return array("id" => "4", "name" => "spring"); }
		function api_short_link_name_or_fail($name) { return $name; }
		function api_short_link_present($row) { return $row; }
	';

	pg_assert_same('ok, wrote 0', api_sent_back_test_handler('short_links.php', 'api_short_links_update', $link, array('id' => 4, 'name' => 'spring')));
	pg_assert_same('422 , wrote 0', api_sent_back_test_handler('short_links.php', 'api_short_links_update', $link, array('id' => 4)));

	$attribute = '
		function api_product_attribute_load_or_fail($id) { return array("id" => "4", "name" => "Size"); }
		function api_product_attribute_settings_sent($params) { return array(); }
		function api_product_attribute_options_or_fail($options) { return $options; }
		function pg_product_attribute_options_of($id) { return array(); }
		function pg_product_attribute_option_plan() { return array("problem" => null, "update" => array(), "insert" => array(), "remove" => array()); }
		function pg_product_attribute_settings_of($row) { return array(); }
		function pg_product_attribute_settings_plan() { return array("problem" => null, "after" => array()); }
		function pg_product_attribute_plan_options() { return array(); }
		function api_product_attribute_refuse($problem) {}
		function pg_audit_attribute($id) { return array(); }
		function pg_product_attribute_update() { return null; }
		function pg_audit_attribute_record() {}
		function api_product_attribute_log_name($name) { return $name; }
		function log_activity($text) {}
		function api_product_attribute_answer($id) { throw new Stop("ok"); }
	';

	pg_assert_same('ok, wrote 0', api_sent_back_test_handler('product_attributes.php', 'api_product_attributes_update', $attribute, array('id' => 4, 'options' => array())));
	pg_assert_same('422 , wrote 0', api_sent_back_test_handler('product_attributes.php', 'api_product_attributes_update', $attribute, array('id' => 4)));
}
