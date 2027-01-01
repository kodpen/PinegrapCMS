<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the content topic's recipes
 * (includes/fn/agent_guide_content_recipes.php): each is listed under its
 * topic and named where its job begins, keeps a topic's size, and names only
 * tools, fields, screens and buttons that are there.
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

require_once(__DIR__ . '/helpers/language_map.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide_content_recipes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/protocol.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/resources.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/skills.php');

function agent_guide_content_recipes_test_routes()
{
	return array_column(array_merge(api_schema(), translate_api_routes(), ws_api_routes()), null, 'id');
}

function agent_guide_content_recipes_test_text($id)
{
	return (string) pg_agent_guide_topic_text(pg_agent_guide_registry(), $id, array('store', 'workspace', 'erp'));
}

// The parameters of a route by name.
function agent_guide_content_recipes_test_params($route_id)
{
	return array_column(agent_guide_content_recipes_test_routes()[$route_id]['params'], null, 'name');
}

function test_agent_guide_content_recipes_are_listed()
{
	$registry = pg_agent_guide_registry();

	pg_assert_same(array('content/translated-picture'), array_keys(pg_agent_guide_subtopics($registry, 'content')));

	pg_assert_contains("  - content/translated-picture: A picture with translated words.\n", pg_agent_guide_list_text($registry, array('start', 'content', 'forms')));

	foreach (array('start', 'content', 'forms') as $id) {
		pg_assert_contains('content/translated-picture', agent_guide_content_recipes_test_text($id), $id . ' names the recipe');
	}

	pg_assert_contains('"content/translated-picture"', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/mcp/skills/blog-post/SKILL.md'), 'the skill blog-post points at it');
	pg_assert_same('pinegrap://guide/content/translated-picture', pg_mcp_resource_uri('guide_topic', array('topic' => 'content/translated-picture')));

	$answer = pg_agent_guide_answer($registry, array('start', 'content'), array(), 'content/translated-picture', 'agent');

	pg_assert_same(200, $answer['status']);
	pg_assert_contains('files_drawings_create', $answer['body']['text']);
}

function test_agent_guide_content_recipes_sizes_and_tools()
{
	$registry = pg_agent_guide_registry();
	$routes = agent_guide_content_recipes_test_routes();

	foreach (array_keys(pg_agent_guide_subtopics($registry, 'content')) as $id) {
		pg_assert_true(pg_agent_guide_id_valid($id) && (strlen($id) <= 32), $id . ': fits the route\'s topic parameter');

		$named = pg_agent_guide_named_routes(pg_agent_guide_sections($registry, $id));

		pg_assert_true(count($named) >= 2, $id . ': names its tools');

		foreach ($named as $route_id) {
			pg_assert_true(isset($routes[$route_id]) && pg_mcp_route_is_offered($routes[$route_id]), $id . ' names ' . $route_id . ', which is no tool');
		}

		$text = agent_guide_content_recipes_test_text($id);

		pg_assert_true(strlen($text) <= pg_agent_guide_sizes()['topic'], $id . ' is ' . strlen($text) . ' bytes');
		pg_assert_same(0, preg_match('/\{tool:/', $text), $id . ': every mark is written as a name');
		pg_assert_same(0, preg_match('#\b(GET|POST|DELETE|PATCH) /#', $text), $id . ': names no REST path');
	}
}

// What stands in quotes is a text of the panel, by its English label.
function test_agent_guide_content_recipes_name_real_buttons()
{
	$map = pg_test_language_map('tr');
	// The rich text editor's button is a text of its script bundle.
	$editor = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/editor.php');

	preg_match_all('/"([^"]+)"/', agent_guide_content_recipes_test_text('content/translated-picture'), $found);

	pg_assert_true(count($found[1]) >= 15, 'the screens and buttons are quoted');

	foreach (array_unique($found[1]) as $label) {
		pg_assert_true(isset($map[$label]) || (strpos($editor, "'" . $label . "'") !== false), $label . ' is no text of the panel');
	}
}

// An article's words are listed only while a widget includes the form's
// records: the recipe says so, by the label the designer draws.
function test_agent_guide_content_recipes_name_the_records_switch()
{
	$text = agent_guide_content_recipes_test_text('content/translated-picture');

	pg_assert_contains('"Include the contents in translation"', $text);
	pg_assert_contains('"Scan for new texts"', $text);
	pg_assert_contains('translations_refresh', $text);
}

// A person translates the words in the canvas' Languages list first, the
// Translations screen is the second way.
function test_agent_guide_content_recipes_name_the_languages_list_first()
{
	$sections = array_column(pg_agent_guide_recipe_translated_picture(), 'lines', 'id');
	$text = implode("\n", $sections['person']);

	pg_assert_true(strpos($text, '"Save texts"') !== false, 'the texts are saved in the list');
	pg_assert_true(strpos($text, '"Languages"') < strpos($text, '"Translations"'), 'the list comes before the screen');
	pg_assert_contains('"Translate pending"', $text);
}

// A cover with words is set by a proposed change, by the kinds that take a
// file of the site in an upload field; without the Workspace the line goes.
function test_agent_guide_content_recipes_set_a_cover_by_a_proposal()
{
	$without = (string) pg_agent_guide_topic_text(pg_agent_guide_registry(), 'content/translated-picture', array('store'));

	pg_assert_contains('workspace_changes_propose', agent_guide_content_recipes_test_text('content/translated-picture'));
	pg_assert_same(false, strpos($without, 'workspace_changes_propose'));

	// ws_change_types() keeps its first answer for the process: read instead.
	$types = pg_test_ws_change_types();
	$types += ws_assist_rn_kinds($types);

	foreach (array('form' => 'update', 'record_new' => 'create') as $type => $action) {
		$kind = $types[$type];

		pg_assert_true(in_array($action, $kind['actions'], true), $type . ' takes ' . $action);
		pg_assert_same('record_files', $kind['fields']['files'][0]);
	}
}

// The fields and answers it tells of are the routes' own; a group the
// recipe sends is one the route takes.
function test_agent_guide_content_recipes_name_real_fields()
{
	$routes = agent_guide_content_recipes_test_routes();
	$drawing = agent_guide_content_recipes_test_params('files.drawings.create');

	foreach (array('file', 'layers', 'name', 'description') as $field) {
		pg_assert_true(isset($drawing[$field]), 'files.drawings.create takes ' . $field);
	}

	foreach (array('file', 'texts', 'texts_left', 'layers_kept', 'pending') as $field) {
		pg_assert_true(isset($routes['files.drawings.create']['returns'][$field]), 'files.drawings.create answers ' . $field);
	}

	$strings = agent_guide_content_recipes_test_params('translations.strings.list');

	pg_assert_true(in_array('pictures', $strings['group']['values'], true) && in_array('pending', $strings['status']['values'], true));
	pg_assert_true(in_array('pictures', agent_guide_content_recipes_test_params('translations.updates.start')['group']['values'], true));
	pg_assert_true(in_array('machine', agent_guide_content_recipes_test_params('translations.write')['status']['values'], true));

	foreach (array('forms.submission_create', 'forms.submission_update') as $route_id) {
		pg_assert_true(isset(agent_guide_content_recipes_test_params($route_id)['complete']), $route_id . ' takes complete');
	}
}
