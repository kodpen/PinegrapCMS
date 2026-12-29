<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that an answer of the API holds what its declaration says: a refusal
 * of 409, 413 or 423 a handler gives is named in the document, the fields a
 * customer is written with are read back, the parts that may be null are
 * declared so, a filter of the task list narrows every scope, a record of a
 * task left out for its type is told, and the example bodies carry words the
 * endpoints take.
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/customers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_cart.php');

function api_answer_declared_test_routes()
{
	return array_merge(api_schema(), erp_api_routes(), ws_api_routes(), translate_api_routes());
}

// The source of every function of the API's files, by name.
function api_answer_declared_test_functions()
{
	$found = array();
	$files = array_merge(
		glob(PG_FUNCTIONS_DIR . '/includes/api/*.php'),
		glob(PG_FUNCTIONS_DIR . '/includes/api/resources/*.php'),
		glob(PG_FUNCTIONS_DIR . '/includes/*/api*.php')
	);

	foreach (array_unique($files) as $file) {
		$parts = preg_split('/^function\s+&?(\w+)\s*(?=\()/m', (string) file_get_contents($file), -1, PREG_SPLIT_DELIM_CAPTURE);

		for ($i = 1; $i < count($parts); $i += 2) {
			$found[$parts[$i]] = $parts[$i + 1];
		}
	}

	return $found;
}

// 409, 413 and 423 tell a client what stands in the way, so a route whose
// handler gives one, itself or in a function it calls, names it.
function test_api_answer_declared_a_refusal_of_a_handler_is_in_the_document()
{
	$functions = api_answer_declared_test_functions();
	$missing = array();
	$read = 0;

	foreach (api_answer_declared_test_routes() as $route) {
		if (!isset($functions[$route['handler']])) {
			continue;
		}

		$read++;
		$source = $functions[$route['handler']];
		preg_match_all('/\b(\w*api_\w+)\s*\(/', $source, $calls);

		foreach (array_unique($calls[1]) as $name) {
			$source .= isset($functions[$name]) ? $functions[$name] : '';
		}

		preg_match_all('/\bapi_fail\(\s*(409|413|423)\b/', $source, $codes);
		$declared = api_openapi_responses($route);

		foreach (array_unique($codes[1]) as $code) {
			if (!isset($declared[$code])) {
				$missing[] = $route['id'] . ' ' . $code;
			}
		}
	}

	pg_assert_true($read > 700, 'the handlers are found: ' . $read);
	pg_assert_same(array(), $missing, 'every refusal is declared (also_answers)');
}

function test_api_answer_declared_a_customer_reads_back_what_was_written()
{
	$present = api_customer_present(array(
		'id' => '7', 'member_id' => null, 'salutation' => 'Ms.', 'first_name' => 'Ada', 'last_name' => null, 'title' => 'Buyer',
		'email_address' => null, 'company' => null, 'mobile_phone' => null, 'business_phone' => null, 'home_phone' => null,
		'business_address_1' => 'Road 1', 'business_address_2' => 'Flat 2', 'business_city' => null, 'business_state' => null,
		'business_zip_code' => null, 'business_country' => null, 'lead_source' => '',
	));

	pg_assert_same('Ms.', $present['salutation']);
	pg_assert_same('Buyer', $present['title']);
	pg_assert_same('Flat 2', $present['address']['line_2']);
	pg_assert_same(array_keys(api_customer_schema()['address']), array_keys($present['address']));

	foreach (array('salutation', 'title', 'business_address_2') as $column) {
		pg_assert_contains('contacts.' . $column, api_customer_select());
	}
}

function test_api_answer_declared_parts_that_may_be_null()
{
	pg_assert_same('integer?', api_storefront_cart_schema()['cart_token_expires_at_unix']);
	pg_assert_same('WorkspaceScreenLastFill?', ws_api_screen_schema()['last_fill']);
	pg_assert_same('WorkspacePersonalPlanMail?', ws_api_personal_plan_schema()['mail']);
	pg_assert_same(array('conversation_id' => 'integer', 'subject' => 'string'), ws_api_personal_plan_mail_schema());
}

function test_api_answer_declared_the_error_names_its_docs_and_record()
{
	foreach (api_schema() as $route) {
		if ($route['id'] === 'products.get') {
			$responses = api_openapi_responses($route);
			$error = $responses['404']['content']['application/json']['schema']['properties']['error']['properties'];
			pg_assert_same('string', $error['docs']['type']);
			pg_assert_same('integer', $error['id']['type']);
		}
	}
}

// department_id and channel_id were read only by the scope of their name:
// beside mine, created or all they were dropped without a word.
function test_api_answer_declared_the_task_list_narrows_every_scope()
{
	pg_assert_same(
		array("t.department_id = '4'", "t.channel_id = '9'"),
		ws_tasks_filters_sql(array('status' => 'all', 'in_department' => 4, 'in_channel' => 9))['where']
	);
	pg_assert_same(array(), ws_tasks_filters_sql(array('status' => 'all', 'department_id' => 4, 'channel_id' => 9))['where'], 'the Board keeps its own reading');

	$filters = ws_api_tasks_list_narrow(array('id' => 1), array('department_id' => 4, 'channel_id' => 9));
	pg_assert_same(4, $filters['in_department']);
	pg_assert_same(9, $filters['in_channel']);
}

function test_api_answer_declared_a_ref_left_out_is_told()
{
	pg_assert_same(array(), ws_api_task_refs_left_out(array()));
	pg_assert_same(array(), ws_api_task_refs_left_out(array('refs' => null)));
	pg_assert_same(array(), ws_api_task_refs_left_out(array('refs' => array(array('type' => 'order', 'id' => 1)))));

	$told = ws_api_task_refs_left_out(array('refs' => array(array('type' => 'order', 'id' => 1), array('type' => 'nothing', 'id' => 2), 'x')));
	pg_assert_same(1, count($told));
	pg_assert_contains('refs[1], refs[2]', $told[0]);
}

// {} and not []: a client that reads an object refuses a list.
function test_api_answer_declared_fields_of_a_record_stay_an_object()
{
	if (!function_exists('shell_exec')) {
		return;
	}

	$said = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/api_response_fields_run.php') . ' 2>&1');

	pg_assert_contains("nosuch {}\n", $said);
	pg_assert_contains('name {"name":"Shop"}', $said);
	pg_assert_contains('name,nosuch {"name":"Shop"}', $said);
	pg_assert_contains("empty []\n", $said);
}

function test_api_answer_declared_examples_are_words_the_endpoints_take()
{
	$bodies = array();

	foreach (api_answer_declared_test_routes() as $route) {
		$bodies[$route['id']] = (array) api_openapi_example_body($route);
	}

	pg_assert_same('g', $bodies['products.create']['content_unit']);
	pg_assert_same('Ms.', $bodies['customers.create']['salutation']);
	pg_assert_same('name@example.com', $bodies['products.sale_settings_update']['order_receipt_bcc_email_address']);
	pg_assert_same('name@example.com', $bodies['products.sale_settings_update']['email_bcc']);
	pg_assert_same(301, $bodies['short_links.create']['redirect_code']);
	pg_assert_true($bodies['erp.cash_transfers.create']['from_cash_account_id'] !== $bodies['erp.cash_transfers.create']['to_cash_account_id'], 'two accounts');
	pg_assert_true($bodies['campaigns.sms.create']['contact_group_ids'] !== $bodies['campaigns.sms.create']['excluded_contact_group_ids'], 'two groups');
	pg_assert_false(isset($bodies['orders.refund.record']['lines']), 'lines go with method service');

	foreach (array($bodies['erp.expenses.create']['receipt_base64'], $bodies['erp.expenses.receipt_put']['content_base64'], $bodies['files.create']['content_base64']) as $picture) {
		pg_assert_same("\x89PNG", substr((string) base64_decode($picture, true), 0, 4), 'a picture');
	}
}

// A route that declares a listing answers {data, page}. The values of a flow's
// variables came as a bare list.
function test_api_answer_declared_a_listing_has_its_envelope()
{
	$functions = api_answer_declared_test_functions();
	$bare = array();

	foreach (api_answer_declared_test_routes() as $route) {
		if (is_array($route['returns'] ?? null) && isset($route['returns']['list']) && isset($functions[$route['handler']]) && preg_match('/\bapi_ok\(array_(?:values|map)\(/', $functions[$route['handler']])) {
			$bare[] = $route['id'];
		}
	}

	pg_assert_same(array(), $bare, 'api_ok_list() answers a listing');
}
