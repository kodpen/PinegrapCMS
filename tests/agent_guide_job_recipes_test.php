<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the recipes of an assistant's everyday jobs: the sub-topics of
 * the guide's store and workspace topics (agent_guide_store_recipes.php,
 * agent_guide_workspace_recipes.php), Pinegrap AI's texts of the same jobs
 * (includes/workspace/ai_job_recipes.php) and the skills that point at them.
 * The names are equal on every side, each text keeps a topic's size, and the
 * tools and fields it names are there.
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

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_job_recipes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/protocol.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/skills.php');

// The guide's job recipes: full id => name.
function agent_guide_job_recipes_test_ids()
{
	$ids = array();

	foreach (array('store', 'workspace') as $topic) {
		foreach (array_keys(pg_agent_guide_subtopics(pg_agent_guide_registry(), $topic)) as $id) {
			$ids[$id] = pg_agent_guide_split($id)[1];
		}
	}

	return $ids;
}

function agent_guide_job_recipes_test_routes()
{
	$routes = array();

	foreach (array_merge(api_schema(), ws_api_routes()) as $route) {
		$routes[$route['id']] = $route;
	}

	return $routes;
}

function agent_guide_job_recipes_test_text($id)
{
	return (string) pg_agent_guide_topic_text(pg_agent_guide_registry(), $id, array('store', 'workspace', 'erp'));
}

// Neither assistant has a job the other is not told how to do.
function test_agent_guide_job_recipes_both_lists_are_equal()
{
	pg_assert_same(array('variant-product', 'product-fields', 'give-out-work', 'decisions-to-tasks', 'plan-for-people', 'own-plan', 'fill-screen'), array_values(agent_guide_job_recipes_test_ids()));
	pg_assert_same(array_values(agent_guide_job_recipes_test_ids()), array_keys(ws_ai_job_recipes()), 'the guide and Pinegrap AI name the same jobs');
}

function test_agent_guide_job_recipes_sizes_and_tools()
{
	$registry = pg_agent_guide_registry();
	$routes = agent_guide_job_recipes_test_routes();
	$limit = pg_agent_guide_sizes()['topic'];

	foreach (array_keys(agent_guide_job_recipes_test_ids()) as $id) {
		pg_assert_true(pg_agent_guide_id_valid($id) && (strlen($id) <= 32), $id . ': fits the route\'s topic parameter');

		$sections = pg_agent_guide_sections($registry, $id);
		$found = array();

		foreach ((array) $sections as $section) {
			$found[] = $section['id'];
		}

		pg_assert_same(array('ask', 'steps', 'card', 'limits'), $found, $id . ': its sections');

		$named = pg_agent_guide_named_routes($sections);

		pg_assert_true(count($named) >= 2, $id . ': names its tools');

		foreach ($named as $route_id) {
			pg_assert_true(isset($routes[$route_id]) && pg_mcp_route_is_offered($routes[$route_id]), $id . ' names ' . $route_id . ', which is no tool');
		}

		$text = agent_guide_job_recipes_test_text($id);

		pg_assert_true(strlen($text) <= $limit, $id . ' is ' . strlen($text) . ' bytes');
		pg_assert_same(0, preg_match('/\{tool:/', $text), $id . ': every mark is written as a name');
		pg_assert_same(0, preg_match('#\b(GET|POST|DELETE|PATCH) /#', $text), $id . ': names no REST path');
	}
}

// The fields a recipe tells to send are parameters of the tool it names.
function test_agent_guide_job_recipes_name_real_fields()
{
	$routes = agent_guide_job_recipes_test_routes();

	$told = array(
		'store/variant-product'        => array('product_groups.variant_sets_create' => array('parent_name', 'parent_id', 'axes', 'variants', 'price_rules', 'enabled', 'weight_unit', 'dimension_unit'), 'product_groups.variant_sets_update' => array('variants', 'axes', 'remove')),
		'store/product-fields'         => array('products.update' => array('market_prices', 'images', 'group_ids', 'zone_ids', 'attributes', 'weight_unit', 'dimension_unit')),
		'workspace/give-out-work'      => array('workspace.tasks.create' => array('assignees', 'due_date', 'due_time', 'checklist', 'priority', 'estimate_minutes', 'labels', 'column', 'channel_id', 'refs')),
		'workspace/decisions-to-tasks' => array('workspace.decisions.list' => array('channel_id', 'from', 'to'), 'workspace.messages.mark' => array('kind')),
		'workspace/plan-for-people'    => array('workspace.plan_items.create' => array('scope', 'people', 'department_id', 'start_date', 'start_time', 'end_time')),
		'workspace/own-plan'           => array('workspace.personal_plans.create' => array('title', 'start', 'end', 'all_day', 'start_time', 'end_time', 'note', 'steps', 'repeat', 'visibility'), 'workspace.personal_plans.update' => array('mode', 'day')),
		'workspace/fill-screen'        => array('workspace.screen.fill' => array('look', 'fields')),
	);

	pg_assert_same(array_keys(agent_guide_job_recipes_test_ids()), array_keys($told), 'every recipe is checked');

	foreach ($told as $id => $tools) {
		$text = agent_guide_job_recipes_test_text($id);

		foreach ($tools as $route_id => $fields) {
			$params = array_map(function ($param) {
				return $param['name'];
			}, $routes[$route_id]['params']);

			foreach ($fields as $field) {
				pg_assert_true(preg_match('/\b' . $field . '\b/', $text) === 1, $id . ' tells ' . $field);
				pg_assert_true(in_array($field, $params, true), $route_id . ' takes ' . $field);
			}
		}
	}
}

// The limits a recipe tells are the ones the cards are held to.
function test_agent_guide_job_recipes_limits()
{
	pg_assert_contains('At most ' . WS_BULK_CREATE_MAX . ' rows a card', agent_guide_job_recipes_test_text('workspace/give-out-work'));
	pg_assert_contains('undone together for 7 days', agent_guide_job_recipes_test_text('workspace/give-out-work'));

	$variants = agent_guide_job_recipes_test_text('store/variant-product');

	pg_assert_contains('At most ' . WS_BULK_SETS_MAX . ' sets a card', $variants);
	pg_assert_contains('a set takes at most ' . pg_test_ws_change_types()['variant_set']['create']['variants'][1][0] . ' variants', $variants);
	pg_assert_contains('WS_BULK_SETS_MAX : ' . WS_BULK_SETS_MAX . ')', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide_store_recipes.php'), 'the number told without the Workspace loaded');
}

// Many new variant sets are told as one bulk card, by the recipe and by the
// tool that takes it.
function test_agent_guide_job_recipes_many_variant_sets_are_one_card()
{
	$text = agent_guide_job_recipes_test_text('store/variant-product');

	pg_assert_true(in_array('variant_set', ws_bulk_create_types(), true), 'made in bulk');
	pg_assert_false(in_array('variant_set', ws_bulk_types(), true), 'not changed in bulk');
	pg_assert_contains('{type variant_set, action bulk, bulk {action create, rows}}', $text);
	pg_assert_contains('not changed in bulk', $text);
	pg_assert_same(false, strpos($text, 'not a row of a bulk change'));
	pg_assert_same(false, strpos((string) pg_agent_guide_topic_text(pg_agent_guide_registry(), 'store/variant-product', array('store')), 'action bulk'), 'no card without the Workspace');

	pg_assert_contains('at most ' . WS_BULK_CREATE_MAX . '; variant_set: ' . WS_BULK_SETS_MAX, ws_api_changes_param('the person', false, true, true)['description']);
}

// The topic list, the start and the area's topic lead to the recipes, and
// only on a site that runs the module.
function test_agent_guide_job_recipes_are_listed()
{
	$registry = pg_agent_guide_registry();
	$start = (string) pg_agent_guide_topic_text($registry, 'start', array('store', 'workspace'));
	$plain = (string) pg_agent_guide_topic_text($registry, 'start', array());
	$list = pg_agent_guide_list_text($registry, array('start', 'store', 'workspace'));

	foreach (array_keys(agent_guide_job_recipes_test_ids()) as $id) {
		pg_assert_contains('  - ' . $id . ': ', $list);
		pg_assert_contains($id, $start, 'start names ' . $id);
		pg_assert_same(false, strpos($plain, $id), $id . ': not named with its module off');
	}

	pg_assert_contains('store/variant-product', agent_guide_job_recipes_test_text('store'));
	pg_assert_contains('workspace/<name>', agent_guide_job_recipes_test_text('workspace'));

	$modules = array('store', 'workspace');

	pg_assert_same(200, pg_agent_guide_answer($registry, array('start', 'store'), $modules, 'store/variant-product')['status']);
	pg_assert_same(array('status' => 404, 'what' => 'topic'), pg_agent_guide_answer($registry, array('start', 'store'), $modules, 'workspace/own-plan'), 'closed with its topic');
}

// The skills say the same jobs and send to the recipe itself.
function test_agent_guide_job_recipes_the_skills_point_at_them()
{
	foreach (array_keys(agent_guide_job_recipes_test_ids()) as $id) {
		$skill = (strpos($id, 'store/') === 0) ? 'products' : 'workspace-tasks';

		pg_assert_contains('`topic` "' . $id . '"', (string) pg_mcp_skill_text($skill), $skill . ' names ' . $id);
	}
}

// Pinegrap AI reads each recipe in the tool that ends the job, and only of
// what the person who asked may change.
function test_agent_guide_job_recipes_are_told_with_their_tool()
{
	$tools = array();

	foreach (array('answer', 'propose_change', 'propose_bulk_change', 'read_my_plans', 'fill_screen') as $name) {
		$tools[] = array('type' => 'function', 'function' => array('name' => $name, 'description' => 'Tool.'));
	}

	$told = array();

	foreach (ws_ai_job_recipes_laid($tools, array_keys(ws_ai_job_recipes())) as $tool) {
		$told[$tool['function']['name']] = $tool['function']['description'];
	}

	pg_assert_same('Tool.', $told['answer'], 'a tool that ends no job is left as it is');

	foreach (ws_ai_job_recipes() as $name => $recipe) {
		pg_assert_true(in_array($recipe['tool'], ws_ai_tool_names(), true), $name . ': ' . $recipe['tool'] . ' is a tool');
		pg_assert_true(strlen($recipe['text']) <= 500, $name . ' is ' . strlen($recipe['text']) . ' bytes');
		pg_assert_contains('- ' . $name . ': ', $told[$recipe['tool']], $name . ': told with its tool');
	}
}

// Whether agent_guide_job_recipes_test_told()'s person may change a kind.
function agent_guide_job_recipes_test_allowed($asker, $kind)
{
	return in_array($kind, (array) $asker, true);
}

// The right to a kind decides which recipes are told. ws_change_types() keeps
// its first answer for the whole run, so the function is read as a copy that
// asks the right above and leaves that answer alone.
function test_agent_guide_job_recipes_follow_the_right()
{
	$source = str_replace(array('function ws_ai_job_recipes_told(', 'ws_change_allowed('), array('function agent_guide_job_recipes_test_told(', 'agent_guide_job_recipes_test_allowed('), pg_test_function_source('ws_ai_job_recipes_told'), $replaced);

	pg_assert_same(2, $replaced, 'the copy asks the right in one place');
	eval($source);

	$tools = array(
		array('type' => 'function', 'function' => array('name' => 'propose_change', 'description' => 'Tool.')),
		array('type' => 'function', 'function' => array('name' => 'fill_screen', 'description' => 'Tool.')),
	);
	$told = agent_guide_job_recipes_test_told($tools, array('plan_item'));

	pg_assert_contains('- plan-for-people: ', $told[0]['function']['description']);
	pg_assert_same(false, strpos($told[0]['function']['description'], 'variant-product'), 'not without the right to change products');
	pg_assert_contains('- fill-screen: ', $told[1]['function']['description'], 'a recipe of no kind needs no right');

	$told = agent_guide_job_recipes_test_told($tools, array('variant_set', 'product'));

	pg_assert_contains('- variant-product: ', $told[0]['function']['description']);
	pg_assert_contains('- product-fields: ', $told[0]['function']['description']);
	pg_assert_same($tools[0], agent_guide_job_recipes_test_told($tools, null)[0], 'nobody asked, no change told');
}
