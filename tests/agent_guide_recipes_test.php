<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the recipes (includes/fn/agent_guide_designer_recipes.php,
 * includes/fn/designer_ai_recipe.php): the designer topic's six sub-topics,
 * each within a topic's size, read over the guide's doors as designer/<name>
 * and by the Assistant's tool read_recipe, listed by the topic list and the
 * start, and the line a read leaves on the work's list.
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
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/protocol.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/resources.php');
require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai_work.php');
require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai_context.php');

function _agent_guide_recipes_all_modules()
{
	return array('store', 'workspace', 'erp');
}

function test_agent_guide_recipes_are_the_designer_subtopics()
{
	$subtopics = pg_agent_guide_subtopics(pg_agent_guide_registry(), 'designer');

	pg_assert_same(array('designer/hero', 'designer/landing-page', 'designer/shop-page', 'designer/forms', 'designer/type-and-colour', 'designer/pictures', 'designer/bind-list', 'designer/move-to-variables'), array_keys($subtopics));

	foreach ($subtopics as $id => $subtopic) {
		pg_assert_true(pg_agent_guide_id_valid($id), $id . ': a valid id');
		pg_assert_true(strlen($id) <= 32, $id . ': fits the route\'s topic parameter');
		pg_assert_true(function_exists($subtopic['builder']), $id . ': its builder');
		pg_assert_true(($subtopic['title'] !== '') && ($subtopic['when'] !== ''), $id . ': title and when');
	}

	pg_assert_same(array(), pg_agent_guide_subtopics(pg_agent_guide_registry(), 'start'), 'a topic without sub-topics');
}

function test_agent_guide_recipes_ids()
{
	pg_assert_same(array('designer', 'hero'), pg_agent_guide_split('designer/hero'));
	pg_assert_same(array('start', ''), pg_agent_guide_split('start'));
	pg_assert_true(pg_agent_guide_id_valid('start'));
	pg_assert_true(pg_agent_guide_id_valid('designer/type-and-colour'));
	pg_assert_false(pg_agent_guide_id_valid('designer/'), 'no empty name');
	pg_assert_false(pg_agent_guide_id_valid('designer/hero/x'), 'one level');
	pg_assert_false(pg_agent_guide_id_valid('Designer/hero'), 'lowercase');
	pg_assert_false(pg_agent_guide_id_valid('../start'), 'no path');
}

// Each recipe within a topic's size, with text, every section an id, every
// named tool an offered route and written as its name.
function test_agent_guide_recipes_sizes_and_tools()
{
	$registry = pg_agent_guide_registry();
	$limit = pg_agent_guide_sizes()['topic'];
	$routes = array();

	foreach (api_schema() as $route) {
		$routes[$route['id']] = $route;
	}

	foreach (array_keys(pg_agent_guide_subtopics($registry, 'designer')) as $id) {
		$sections = pg_agent_guide_sections($registry, $id);

		pg_assert_true(is_array($sections) && (count($sections) >= 2), $id . ': sections');

		foreach ($sections as $section) {
			pg_assert_same(1, preg_match('/^[a-z_]+$/', $section['id']), $id . ': section id ' . $section['id']);
		}

		foreach (pg_agent_guide_named_routes($sections) as $route_id) {
			pg_assert_true(isset($routes[$route_id]) && pg_mcp_route_is_offered($routes[$route_id]), $id . ' names ' . $route_id . ', which is no tool');
		}

		$text = pg_agent_guide_topic_text($registry, $id, _agent_guide_recipes_all_modules());

		pg_assert_true(is_string($text) && (strpos($text, '# ' . pg_agent_guide_about($registry, $id)['title'] . "\n") === 0), $id . ': its title heads it');
		pg_assert_true(strlen($text) <= $limit, $id . ' is ' . strlen($text) . ' bytes');
		pg_assert_same(0, preg_match('/\{tool:/', $text), $id . ': every mark is written as a name');
	}
}

function test_agent_guide_recipes_answer()
{
	$registry = pg_agent_guide_registry();
	$modules = _agent_guide_recipes_all_modules();

	$answer = pg_agent_guide_answer($registry, array('start', 'designer'), $modules, 'designer/hero');

	pg_assert_same(200, $answer['status']);
	pg_assert_same('designer/hero', $answer['body']['topic']);
	pg_assert_contains("# A hero that sells\n", $answer['body']['text']);

	$section = pg_agent_guide_answer($registry, array('start', 'designer'), $modules, 'designer/hero', 'check');

	pg_assert_same(200, $section['status']);
	pg_assert_contains('(#check)', $section['body']['text']);

	pg_assert_same(array('status' => 404, 'what' => 'section'), pg_agent_guide_answer($registry, array('start', 'designer'), $modules, 'designer/hero', 'nothing'));
	pg_assert_same(array('status' => 404, 'what' => 'topic'), pg_agent_guide_answer($registry, array('start', 'designer'), $modules, 'designer/nothing'));
	pg_assert_same(array('status' => 404, 'what' => 'topic'), pg_agent_guide_answer($registry, array('start'), $modules, 'designer/hero'), 'closed with its topic');
	pg_assert_same(array('status' => 404, 'what' => 'topic'), pg_agent_guide_answer($registry, array('start', 'designer'), $modules, 'start/hero'), 'start has none');
}

// The topic list names each recipe under designer; the designer topic and
// the start point at them.
function test_agent_guide_recipes_are_listed()
{
	$registry = pg_agent_guide_registry();
	$modules = _agent_guide_recipes_all_modules();
	$list = pg_agent_guide_list_text($registry, array('start', 'designer', 'content'));
	$start = pg_agent_guide_topic_text($registry, 'start', $modules);

	pg_assert_contains("- designer: Visual Page Editor.", $list);
	pg_assert_contains("  - designer/hero: A hero that sells.\n", $list);
	pg_assert_true(strpos($list, 'designer/pictures') < strpos($list, '- content:'), 'under their topic');
	pg_assert_same(false, strpos(pg_agent_guide_list_text($registry, array('start')), 'designer/'), 'not without designer');

	foreach (array_keys(pg_agent_guide_subtopics($registry, 'designer')) as $id) {
		pg_assert_contains($id, $start, 'start names ' . $id);
	}

	pg_assert_contains('Recipes: designer/<name> topics', pg_agent_guide_topic_text($registry, 'designer', $modules));
}

function test_agent_guide_recipes_mcp_resource()
{
	pg_assert_same(array('kind' => 'guide_topic', 'arguments' => array('topic' => 'designer/type-and-colour')), pg_mcp_resource_parse('pinegrap://guide/designer/type-and-colour'));
	pg_assert_same(array('kind' => 'guide_topic', 'arguments' => array('topic' => 'start')), pg_mcp_resource_parse('pinegrap://guide/start'));
	pg_assert_same(null, pg_mcp_resource_parse('pinegrap://guide/designer/hero/more'));
	pg_assert_same('pinegrap://guide/designer/hero', pg_mcp_resource_uri('guide_topic', array('topic' => 'designer/hero')));
	pg_assert_same('[a-z][a-z_]{0,31}', pg_mcp_resource_variable_pattern('type'), 'a type stays a word');
}

function test_agent_guide_recipes_read_recipe_tool()
{
	$names = array();

	foreach (pg_design_ai_tools(null) as $tool) {
		$names[$tool['function']['name']] = $tool['function'];
	}

	pg_assert_true(isset($names['read_recipe']), 'offered to every request');
	pg_assert_true(in_array('read_recipe', pg_design_ai_tool_names(), true), 'a page tool, routed through the designer');
	pg_assert_same(array_keys(pg_agent_guide_designer_subtopics()), $names['read_recipe']['parameters']['properties']->name['enum']);
	pg_assert_contains('hero (A hero that sells)', $names['read_recipe']['description']);
	pg_assert_true(strlen($names['read_recipe']['description']) <= 600, 'within a tool description\'s length');
	pg_assert_same('recipes', pg_design_ai_context_tool_kind('read_recipe'), 'counted as Recipes');
}

function test_agent_guide_recipes_read_recipe_answers()
{
	$read = pg_design_ai_recipe_read(array('name' => 'forms'));

	pg_assert_same('forms', $read['recipe']);
	pg_assert_same('Forms people finish', $read['title']);
	pg_assert_same(pg_agent_guide_topic_text(pg_agent_guide_registry(), 'designer/forms', pg_agent_guide_modules_on()), $read['text'], 'the guide\'s own text');

	pg_assert_same('hero', pg_design_ai_recipe_read(array('name' => 'designer/hero'))['recipe'], 'named with its topic');

	$none = pg_design_ai_recipe_read(array('name' => 'footer'));

	pg_assert_contains('There is no recipe "footer"', $none['error']);
	pg_assert_contains('hero, landing-page', $none['error']);
	pg_assert_true(isset(pg_design_ai_recipe_read(array())['error']), 'no name');
}

function test_agent_guide_recipes_start_list_follows_the_guide()
{
	$recipes = pg_design_ai_recipes();
	$names = array();

	foreach ($recipes as $recipe) {
		$names[] = $recipe['name'];
		pg_assert_true($recipe['title'] !== $recipe['name'], $recipe['name'] . ': a title of its own');
	}

	pg_assert_same(array_keys(pg_agent_guide_designer_subtopics()), $names);
}

function test_agent_guide_recipes_work_line()
{
	$line = pg_design_ai_work_line_of('read_recipe', array('name' => 'hero'), array('recipe' => 'hero', 'title' => 'A hero that sells', 'text' => '…'), 'Home');

	pg_assert_same('recipe', $line['kind']);
	pg_assert_same('hero', $line['q']);
	pg_assert_same('', $line['where'], 'no page of its own');
	pg_assert_same('- read the recipe hero', pg_design_ai_work_line_text($line));

	$shown = pg_design_ai_work_present(array($line));

	pg_assert_same('done', $shown[0]['state']);
	pg_assert_contains('A hero that sells', $shown[0]['what']);

	$refused = pg_design_ai_work_line_of('read_recipe', array('name' => 'footer'), array('error' => 'There is no recipe'), '');

	pg_assert_same('refused', pg_design_ai_work_present(array($refused))[0]['state']);
}
