<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the guide's content, forms and store topics
 * (includes/fn/agent_guide_content.php, agent_guide_forms.php,
 * agent_guide_store.php): each has its file and sections, says the records,
 * jobs, writes and mistakes of its area, carries the values its registry
 * owns as that registry lists them, and names every tool of its area that
 * moves money.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_MCP_ENTRY')) {
	define('PG_MCP_ENTRY', true);
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide.php');
require_once(PG_FUNCTIONS_DIR . '/includes/oauth/server.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/dry_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/folders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/protocol.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');

// A topic's whole text on a site running every module.
function agent_guide_areas_test_text($id)
{
	return pg_agent_guide_topic_text(pg_agent_guide_registry(), $id, array('store', 'workspace', 'erp'));
}

function test_agent_guide_areas_have_their_files_and_sections()
{
	$registry = pg_agent_guide_registry();
	$route_ids = array();

	foreach (api_schema() as $route) {
		$route_ids[] = $route['id'];
	}

	$listed = pg_agent_guide_listed($registry, $route_ids, array('store'));

	foreach (array('content', 'forms', 'store') as $id) {
		pg_assert_true(is_file($registry[$id]['file']), $id . ': its file');
		pg_assert_true(in_array($id, $listed, true), $id . ': listed to a caller holding its tools');

		$text = agent_guide_areas_test_text($id);

		pg_assert_true(is_string($text), $id . ': has text');

		foreach (array('records', 'jobs', 'writes', 'mistakes') as $section) {
			pg_assert_contains('(#' . $section . ')', (string)$text, $id . ': section ' . $section);
		}
	}

	pg_assert_false(in_array('store', pg_agent_guide_listed($registry, $route_ids, array()), true), 'store: not listed with the module off');
	pg_assert_same(array('start', 'content'), array_values(array_intersect(pg_agent_guide_listed($registry, array('pages.list'), array('store')), array('start', 'content', 'forms', 'store'))), 'a caller holding only pages.list gets content alone');
}

// The values a topic carries are the ones their registry lists, in its order,
// so a changed list fails here rather than leaving the guide behind.
function test_agent_guide_areas_values_follow_their_registries()
{
	$content = (string)agent_guide_areas_test_text('content');

	pg_assert_contains(implode(', ', array_keys(api_folder_access_ranks())), $content, 'content: the folder access rules');
	pg_assert_contains(implode(', ', api_files_allowed_types()), $content, 'content: the upload types');

	$forms = (string)agent_guide_areas_test_text('forms');

	// The update checks through the create's own function, so the guide says
	// it writes what the create writes.
	pg_assert_contains('writes every field the create writes', $forms, 'forms: the update writes what the create writes');
	$update = new ReflectionFunction('api_form_submission_update');
	$lines = file($update->getFileName());
	pg_assert_contains('api_form_submission_answers(', implode('', array_slice($lines, $update->getStartLine() - 1, $update->getEndLine() - $update->getStartLine() + 1)), 'the update checks as the create does');

	$store = (string)agent_guide_areas_test_text('store');

	pg_assert_contains(implode(', ', api_order_statuses()), $store, 'store: the order statuses');
}

// Every tool of an area that moves money is named in the area's topic, so an
// agent knows which call is a sale or a purchase before it makes one.
function test_agent_guide_areas_name_the_money_tools()
{
	$registry = pg_agent_guide_registry();

	$routes = array_merge(api_schema(), erp_api_routes());

	foreach (array('content', 'forms', 'store', 'erp') as $id) {
		$named = pg_agent_guide_named_routes(pg_agent_guide_sections($registry, $id));

		foreach ($routes as $route) {
			if (!empty($route['moves_money']) && pg_mcp_route_is_offered($route) && pg_agent_guide_holds($registry[$id]['tools'], array($route['id']))) {
				pg_assert_true(in_array($route['id'], $named, true), $id . ' names the money tool ' . $route['id']);
			}
		}
	}

	$store = (string)agent_guide_areas_test_text('store');

	pg_assert_contains('orders_create', $store);
	pg_assert_contains('orders_labels_create', $store);

	// A return's refund moves money: its tools are the store's, so they end
	// with "Guide: store." and the topic names the refund.
	$listed = pg_agent_guide_listed($registry, array('returns.update', 'returns.list'), array('store'));

	pg_assert_true(in_array('store', $listed, true), 'store listed to a caller holding the returns tools');
	pg_assert_same('store', pg_agent_guide_topic_of_route($registry, $listed, 'returns.update'), 'returns.update is a store tool');
	pg_assert_contains('returns_update', $store, 'store names the refund');
}

// The text is read over MCP too, where only tools can be called: a topic
// names no REST path, and no header a tool call cannot send without saying so.
function test_agent_guide_areas_name_only_what_a_tool_call_can_do()
{
	foreach (array('start', 'content', 'forms', 'store', 'workspace', 'erp') as $id) {
		$text = (string)agent_guide_areas_test_text($id);

		pg_assert_same(0, preg_match('#\b(GET|POST|DELETE|PATCH) /#', $text), $id . ' names no REST path');
	}

	$store = (string)agent_guide_areas_test_text('store');

	pg_assert_contains('a tool call carries none', $store, 'store says a tool call sends no Idempotency-Key');
	pg_assert_same(1, preg_match('/a tool call carries none[^\n]*orders_list/', $store), 'store says to read the orders before sending a sale again');

	$workspace = (string)agent_guide_areas_test_text('workspace');

	pg_assert_contains('workspace_mail_messages_send', $workspace, 'workspace names the e-mail send tool');
	pg_assert_contains('workspace_mail_drafts_create', $workspace, 'workspace names the draft tool');
}

// The start topic's folder access rules are the content topic's: the ones
// api_folder_access_ranks() lists.
function test_agent_guide_start_folder_access_follows_the_registry()
{
	pg_assert_contains('(' . implode(', ', array_keys(api_folder_access_ranks())) . ')', (string)agent_guide_areas_test_text('start'), 'start: the folder access rules');
}

// The store settings named are written by their own create and update, under
// a scope of their own (store:write): each is named, so a caller without it
// reads them as not on its connection.
function test_agent_guide_store_names_the_settings_writes()
{
	$store = (string)agent_guide_areas_test_text('store');

	foreach (array('shipping_methods', 'zones', 'tax_zones', 'currencies') as $setting) {
		foreach (array('create', 'update') as $write) {
			pg_assert_contains('store_' . $setting . '_' . $write, $store, 'store names store_' . $setting . '_' . $write);
		}
	}

	// The records line names countries and states: their read is named too.
	pg_assert_contains('store_countries', $store, 'store names store_countries');
}

function test_agent_guide_areas_say_the_rules_of_their_writes()
{
	$content = (string)agent_guide_areas_test_text('content');

	foreach (array('design_pages_create', 'pages_update', 'folders_create', 'files_create', 'access_widening_refused', 'permanent', 'guide topic designer') as $needle) {
		pg_assert_contains($needle, $content, 'content says ' . $needle);
	}

	$forms = (string)agent_guide_areas_test_text('forms');

	foreach (array('forms_fields', 'forms_submission_create', 'forms_submission_update', 'is_collection', 'html_allowed', 'option value', 'send_notifications') as $needle) {
		pg_assert_contains($needle, $forms, 'forms says ' . $needle);
	}

	$store = (string)agent_guide_areas_test_text('store');

	foreach (array('inventory_write', 'products_prices', 'Idempotency-Key', 'minor units', 'orders_ship', 'name_taken') as $needle) {
		pg_assert_contains($needle, $store, 'store says ' . $needle);
	}
}

// A form without a status field, or with one its record page does not filter
// on, answers publishes null on every option: its record can be on the site the
// moment it is sent, so the person is asked before that send.
function test_agent_guide_forms_asks_first_where_there_is_no_draft()
{
	$forms = (string)agent_guide_areas_test_text('forms');

	pg_assert_contains('If no option has publishes false, the form has no draft', $forms, 'what a missing draft option means');
	pg_assert_contains('ask before you send it without dry_run', $forms, 'the person is asked first');
	pg_assert_true(strlen($forms) <= pg_agent_guide_sizes()['topic'], 'forms is ' . strlen($forms) . ' bytes');
}
