<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the guide for AI agents (includes/fn/agent_guide.php and its
 * topic files): the sizes it is held to, every tool its text names is an
 * offered route, the digest follows the text, a topic without its file is not
 * listed, and the doors - GET /guide, the MCP tool, resources and opening
 * instructions - give it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/guide.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/protocol.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/resources.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/prompts.php');

// Every route of the core and of the modules, switched on or not, by id.
function agent_guide_test_routes()
{
	$routes = array();

	foreach (array_merge(api_schema(), erp_api_routes(), ws_api_routes(), translate_api_routes()) as $route) {
		if (!isset($routes[$route['id']])) {
			$routes[$route['id']] = $route;
		}
	}

	return $routes;
}

// The topics whose file is there, for a caller holding every route on a site
// running every module.
function agent_guide_test_listed_all()
{
	return pg_agent_guide_listed(pg_agent_guide_registry(), array_keys(agent_guide_test_routes()), array('store', 'workspace', 'erp', 'drawing_3d'));
}

function test_agent_guide_registry_names_the_ten_topics()
{
	$registry = pg_agent_guide_registry();

	pg_assert_same(array('start', 'designer', '3d', 'content', 'forms', 'store', 'workspace', 'erp', 'panel', 'easy_to_miss'), array_keys($registry));

	foreach ($registry as $id => $topic) {
		pg_assert_same(1, preg_match('/^(3d|[a-z_]+)$/', $id), $id . ': id');
		pg_assert_same(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide_' . $id . '.php', $topic['file'], $id . ': its own file');

		foreach (array('title', 'when', 'module', 'tools') as $key) {
			pg_assert_true(array_key_exists($key, $topic), $id . ': ' . $key);
		}

		pg_assert_true(in_array($topic['module'], array('', 'store', 'workspace', 'erp', 'drawing_3d'), true), $id . ': a module the guide knows');
	}

	pg_assert_true(in_array('start', agent_guide_test_listed_all(), true), 'start has its file');
}

// The list, a topic and the opening instructions stay within their bytes.
function test_agent_guide_sizes()
{
	$sizes = pg_agent_guide_sizes();
	$registry = pg_agent_guide_registry();
	$listed = agent_guide_test_listed_all();
	$modules = array('store', 'workspace', 'erp', 'drawing_3d');

	$list = pg_agent_guide_answer($registry, $listed, $modules);

	pg_assert_same(200, $list['status']);
	pg_assert_true(strlen($list['body']['text']) <= $sizes['list'], 'the topic list is ' . strlen($list['body']['text']) . ' bytes');

	foreach ($listed as $id) {
		$text = pg_agent_guide_topic_text($registry, $id, $modules);

		pg_assert_true(is_string($text) && ($text !== ''), $id . ': has text');
		pg_assert_true(strlen($text) <= $sizes['topic'], $id . ' is ' . strlen($text) . ' bytes');
	}

	pg_assert_true(strlen(pg_mcp_instructions()) <= $sizes['instructions'], 'the opening instructions are ' . strlen(pg_mcp_instructions()) . ' bytes');
}

// A tool the guide names is a route an MCP client is offered, so a renamed or
// removed route fails here rather than leaving the guide behind.
function test_agent_guide_every_named_tool_is_an_offered_route()
{
	$registry = pg_agent_guide_registry();
	$routes = agent_guide_test_routes();

	foreach (agent_guide_test_listed_all() as $id) {
		$sections = pg_agent_guide_sections($registry, $id);
		$named = pg_agent_guide_named_routes($sections);

		if ($id === 'start') {
			pg_assert_true(count($named) >= 10, 'start names the tools of its jobs');
		}

		foreach ($named as $route_id) {
			pg_assert_true(isset($routes[$route_id]), $id . ' names ' . $route_id . ', which is no route');
			pg_assert_true(isset($routes[$route_id]) && pg_mcp_route_is_offered($routes[$route_id]), $id . ' names ' . $route_id . ', which is no tool');
		}

		$text = pg_agent_guide_topic_text($registry, $id, array('store', 'workspace', 'erp'));

		pg_assert_same(0, preg_match('/\{tool:/', $text), $id . ': every mark is written as a name');
	}
}

function test_agent_guide_start_says_the_records_and_rules()
{
	$text = pg_agent_guide_topic_text(pg_agent_guide_registry(), 'start', array('store', 'workspace', 'erp'));

	foreach (array('Page:', 'Folder:', 'Design:', 'Region:', 'System widget:', 'Collection:', 'Form:', 'Product:', 'Order:', 'Channel:', 'minor units', 'next_cursor', 'dry_run', 'Propose rather than write', 'design_proposals_create', 'guide_read') as $needle) {
		pg_assert_contains($needle, $text, 'start says ' . $needle);
	}

	foreach (array('records', 'jobs', 'writes', 'calls', 'next') as $section) {
		pg_assert_contains('(#' . $section . ')', $text, 'section ' . $section);
	}
}

// Not every tool outside *_list and *_get writes: meta_read, forms_fields or
// erp_reports_vat only read, so the start topic tells reads from writes by the
// annotation every tool carries (readOnlyHint, true for a GET route), and an
// agent does not ask the person's yes before a report.
function test_agent_guide_start_tells_reads_by_the_annotation()
{
	$routes = agent_guide_test_routes();
	$reads = array();

	foreach (array('start', 'content', 'forms', 'store', 'workspace', 'erp') as $id) {
		foreach (pg_agent_guide_named_routes(pg_agent_guide_sections(pg_agent_guide_registry(), $id)) as $route_id) {
			$name = pg_agent_guide_tool_name($route_id);

			if (($routes[$route_id]['method'] === 'GET') && !preg_match('/_(list|get)$/', $name)) {
				$reads[$name] = true;
			}
		}
	}

	pg_assert_true(isset($reads['meta_read']) && isset($reads['forms_fields']), 'the topics name reads outside *_list and *_get');

	$text = pg_agent_guide_topic_text(pg_agent_guide_registry(), 'start', array('store', 'workspace', 'erp'));

	pg_assert_false(strpos($text, 'the rest write') !== false, 'start does not call every other tool a write');
	pg_assert_contains('readOnlyHint', $text, 'start names the annotation that tells a read');
}

// dry_run is a tool argument; over REST it is the X-Dry-Run header or the
// query string, and a body field called dry_run is refused (unknown_field).
function test_agent_guide_start_says_how_rest_asks_for_a_dry_run()
{
	$text = pg_agent_guide_topic_text(pg_agent_guide_registry(), 'start', array());

	pg_assert_contains('X-Dry-Run', $text, 'start names the dry run header');
	pg_assert_contains('?dry_run=true', $text, 'start names the dry run query value');
}

// A line kept for a module is left out while the module is off.
function test_agent_guide_module_lines_follow_the_module()
{
	$text = pg_agent_guide_topic_text(pg_agent_guide_registry(), 'start', array());

	pg_assert_false(strpos($text, 'Product:') !== false, 'no store, no product line');
	pg_assert_false(strpos($text, 'workspace_changes_propose') !== false, 'no workspace, no proposal card line');
	pg_assert_contains('Page:', $text, 'the rest stays');
}

function test_agent_guide_digest_changes_with_the_text()
{
	pg_assert_same(16, strlen(pg_agent_guide_digest('a')));
	pg_assert_same(pg_agent_guide_digest('a'), pg_agent_guide_digest('a'), 'the same text, the same digest');
	pg_assert_false(pg_agent_guide_digest('a') === pg_agent_guide_digest('b'), 'another text, another digest');

	$registry = pg_agent_guide_registry();
	$listed = agent_guide_test_listed_all();
	$all = pg_agent_guide_answer($registry, $listed, array('store', 'workspace', 'erp'), 'start');
	$none = pg_agent_guide_answer($registry, $listed, array(), 'start');

	pg_assert_same(pg_agent_guide_digest($all['body']['text']), $all['body']['digest'], 'the digest is the text\'s');
	pg_assert_false($all['body']['digest'] === $none['body']['digest'], 'a module line more, another digest');
}

// A topic named in the registry whose builder file is not there is not
// listed, nor answered; one with its file is.
function test_agent_guide_topic_without_its_file_is_not_listed()
{
	$dir = sys_get_temp_dir() . '/pg_agent_guide_test_' . getmypid();
	@mkdir($dir);
	$file = $dir . '/agent_guide_testonly.php';
	file_put_contents($file, "<?php\nfunction pg_agent_guide_testonly_sections() { return array(array('id' => 'one', 'heading' => 'One', 'lines' => array('A line.'))); }\n");

	$registry = array(
		'start'    => pg_agent_guide_registry()['start'],
		'missing'  => array('title' => 'Missing', 'when' => 'Never.', 'module' => '', 'tools' => array(), 'file' => $dir . '/agent_guide_missing.php'),
		'testonly' => array('title' => 'Test', 'when' => 'Now.', 'module' => '', 'tools' => array('design.'), 'file' => $file)
	);

	pg_assert_same(array('start'), pg_agent_guide_listed($registry, array('meta.read'), array()), 'no file, no topic; no design tool, no design topic');
	pg_assert_same(array('start', 'testonly'), pg_agent_guide_listed($registry, array('design.pages.get'), array()), 'a file and a tool, listed');

	$answer = pg_agent_guide_answer($registry, array('start'), array(), 'missing');

	pg_assert_same(404, $answer['status']);
	pg_assert_same('topic', $answer['what']);

	$answer = pg_agent_guide_answer($registry, array('start', 'testonly'), array(), 'testonly', 'one');

	pg_assert_same(200, $answer['status']);
	pg_assert_same("## One (#one)\n- A line.\n", $answer['body']['text'], 'one section alone');
	pg_assert_same('section', pg_agent_guide_answer($registry, array('start', 'testonly'), array(), 'testonly', 'two')['what'], 'a section it does not have');

	pg_assert_same('testonly', pg_agent_guide_topic_of_route($registry, array('start', 'testonly'), 'design.pages.get'));
	pg_assert_same('', pg_agent_guide_topic_of_route($registry, array('start'), 'design.pages.get'), 'not listed, no guide line');

	@unlink($file);
	@rmdir($dir);

	$registry = pg_agent_guide_registry();
	$store = $registry['store'];

	pg_assert_same(array(), pg_agent_guide_listed(array('store' => array('file' => $registry['start']['file']) + $store), array('products.list'), array()), 'a module off, not listed');
}

function test_agent_guide_list_answer()
{
	$answer = pg_agent_guide_answer(pg_agent_guide_registry(), array('start'), array());

	pg_assert_same(200, $answer['status']);
	pg_assert_same(null, $answer['body']['topic']);
	pg_assert_same(array('start'), $answer['body']['topics']);
	pg_assert_contains('- start: Start here.', $answer['body']['text']);
	pg_assert_same(array('version', 'digest', 'topic', 'section', 'topics', 'text'), array_keys($answer['body']));
}

// The route: no scope, credentials needed, offered over MCP as guide_read.
function test_agent_guide_route_is_a_tool_without_a_scope()
{
	$routes = agent_guide_test_routes();
	$route = $routes['guide.read'];

	pg_assert_same('', $route['scope']);
	pg_assert_true(empty($route['public']), 'credentials are needed');
	pg_assert_true(pg_mcp_route_is_offered($route), 'offered as a tool');
	pg_assert_true(isset(pg_mcp_routes_for(api_schema(), array())['guide_read']), 'to a caller with no scope at all');

	$auth_me = $routes['auth.me'];

	pg_assert_false(pg_mcp_route_is_offered($auth_me), 'an empty scope alone is still no tool');

	$tool = pg_mcp_tool_from_route($route);

	pg_assert_same('guide_read', $tool['name']);
	pg_assert_true($tool['annotations']['readOnlyHint'], 'read only');
}

function test_agent_guide_mcp_resources()
{
	pg_assert_same(array('kind' => 'guide', 'arguments' => array()), pg_mcp_resource_parse('pinegrap://guide'));
	pg_assert_same(array('kind' => 'guide_topic', 'arguments' => array('topic' => 'start')), pg_mcp_resource_parse('pinegrap://guide/start'));

	// A topic the guide does not have goes on to its route, which names the
	// ones there are; what a template takes at all holds no space or query.
	foreach (array('Start', '3d', '%73tart', 'designer/hero/more') as $asked) {
		pg_assert_same(array('kind' => 'guide_topic', 'arguments' => array('topic' => $asked)), pg_mcp_resource_parse('pinegrap://guide/' . $asked), $asked . ': as written');
	}

	foreach (array('', 'start ', "start\n", 'start?x=1', 'start#jobs') as $asked) {
		pg_assert_same(null, pg_mcp_resource_parse('pinegrap://guide/' . $asked), json_encode($asked) . ': names no topic');
	}

	$error = array('code' => 'not_found', 'message' => "Guide topic not found. The guide topics you can read:\n- start: Start here.", 'topics' => array('start'));
	$answer = pg_mcp_resource_answer('pinegrap://guide/Start', 404, array('error' => $error), true)['error'];

	pg_assert_same('Resource not found: ' . $error['message'], $answer['message'], 'the message names the topics');
	pg_assert_same($error, $answer['data']['error']);
	pg_assert_same('Resource not found', pg_mcp_resource_answer('pinegrap://forms/9/fields', 404, array('error' => array('code' => 'not_found', 'message' => 'Form not found.')), true)['error']['message'], 'any other refusal as before');

	$routes = pg_mcp_routes_for(api_schema(), array());
	$target = pg_mcp_resource_target(array('uri' => 'pinegrap://guide/start'), $routes, true);

	pg_assert_same('guide.read', $target['route']['id']);
	pg_assert_same(array('topic' => 'start'), $target['arguments']);

	$uris = array();

	foreach (pg_mcp_resources_list($routes) as $entry) {
		$uris[] = $entry['uri'];
	}

	pg_assert_true(in_array('pinegrap://guide', $uris, true), 'listed to every caller');
}

function test_agent_guide_opening_instructions_point_at_it()
{
	$text = pg_mcp_instructions();

	pg_assert_same(2, count(pg_mcp_instructions_guide()));

	foreach (pg_mcp_instructions_guide() as $line) {
		pg_assert_contains($line, $text);
	}

	pg_assert_contains('pinegrap://guide', $text);
	pg_assert_contains('guide_read', $text);
	pg_assert_true(strpos($text, 'pinegrap://guide') < strpos($text, "\n\nRules:\n"), 'before the rules');
}

// A tool of an area with a listed topic ends with "Guide: <topic>."; while
// only start is built, no tool carries the line and the form lines stay.
function test_agent_guide_tool_guidance_line()
{
	$registry = pg_agent_guide_registry();
	$routes = array_keys(agent_guide_test_routes());

	// pg_mcp_tool_guide_line() keeps the modules on at its first call, which
	// may come before or after another test file defines ECOMMERCE: the
	// line must match the listing with the store either off or on.
	foreach (array('design.pages.get', 'forms.submission_create', 'products.list') as $route_id) {
		$lines = array();

		foreach (array(array(), array('store')) as $modules) {
			$topic = pg_agent_guide_topic_of_route($registry, pg_agent_guide_listed($registry, $routes, $modules), $route_id);
			$lines[] = ($topic === '') ? '' : 'Guide: ' . $topic . '.';
		}

		pg_assert_true(in_array(pg_mcp_tool_guide_line($route_id), $lines, true), $route_id);
	}

	pg_assert_contains('Answers go by field name, as forms_fields', pg_mcp_tool_guidance('forms.submission_create'), 'the form line stays');
	pg_assert_same('', pg_mcp_tool_guide_line('meta.read'), 'start names no tools of its own');
}

// Every topic or recipe the start and "Easy to miss" name opens for the
// reader: a line that leads to a topic is kept only while it is listed.
function test_agent_guide_names_only_topics_that_open()
{
	$registry = pg_agent_guide_registry();
	$modules = array('store', 'workspace', 'erp');

	foreach (array(array(), array('content'), array('content', 'store'), array('workspace'), array('designer', 'content', 'store', 'workspace')) as $areas) {
		$listed = array_merge(array('start'), $areas, array('panel', 'easy_to_miss'));
		$text = pg_agent_guide_answer($registry, $listed, $modules, 'start')['body']['text'];

		preg_match_all('#\b(designer|content|store|workspace)/[a-z][a-z-]+#', $text, $named);

		foreach (array_unique($named[0]) as $id) {
			pg_assert_same(200, pg_agent_guide_answer($registry, $listed, $modules, $id)['status'], implode(', ', $listed) . ': ' . $id);
		}

		foreach (array('designer', 'content', 'store', 'workspace') as $area) {
			pg_assert_same(in_array($area, $areas, true), in_array($area, $named[1], true), implode(', ', $listed) . ': recipes of ' . $area);
		}

		pg_assert_contains('easily missed: easy_to_miss.', $text);
	}
}

function test_agent_guide_line_of_a_topic()
{
	$section = array('id' => 'one', 'heading' => 'One', 'lines' => array('Always.', array('topic' => 'content', 'text' => 'Leads there.')));

	pg_assert_same("## One (#one)\n- Always.\n", pg_agent_guide_section_text($section, array(), null, array('start')), 'left out while not listed');
	pg_assert_contains('Leads there.', pg_agent_guide_section_text($section, array(), null, array('start', 'content')));
	pg_assert_contains('Leads there.', pg_agent_guide_section_text($section, array()), 'kept for a reader with no list');
}

// The same of every area's topic and recipes, read by somebody whose guide
// lists that area alone: a forms manager, a Workspace member.
function test_agent_guide_areas_name_only_topics_that_open()
{
	$registry = pg_agent_guide_registry();
	$modules = array('store', 'workspace', 'erp');

	foreach (array('designer', 'content', 'forms', 'store', 'workspace', 'erp') as $area) {
		$listed = array('start', $area, 'panel', 'easy_to_miss');

		foreach (array_merge(array($area), array_keys(pg_agent_guide_subtopics($registry, $area))) as $id) {
			$text = pg_agent_guide_answer($registry, $listed, $modules, $id)['body']['text'];

			preg_match_all('#(?<![\w/])(?:designer|content|store|workspace)/[a-z][a-z-]+#', $text, $named);

			foreach (array_unique($named[0]) as $other) {
				pg_assert_same(200, pg_agent_guide_answer($registry, $listed, $modules, $other)['status'], $id . ' names ' . $other);
			}
		}
	}
}

// A topic, a recipe or a section the guide does not give is answered with what
// this caller can ask for, and never with more.
function test_agent_guide_choices_name_what_can_be_read()
{
	$registry = pg_agent_guide_registry();
	$modules = array('store', 'workspace', 'erp');
	$listed = array('start', 'designer', 'store');

	$choices = pg_agent_guide_choices($registry, $listed, $modules, 'products');

	pg_assert_same('topics', $choices['kind']);
	pg_assert_contains("- store: Store.", $choices['lines']['store'], 'products names store');
	pg_assert_same(pg_agent_guide_list_lines($registry, $listed), $choices['lines'], 'the list without a topic');

	foreach (array('Products!', 'workspace', 'workspace/own-plan', 'nothing/hero', 'start/hero', '../start', '/', str_repeat('x', 5000)) as $asked) {
		pg_assert_same($choices, pg_agent_guide_choices($registry, $listed, $modules, $asked), substr($asked, 0, 20) . ': the same list, a topic that is not listed included');
		pg_assert_same($choices, pg_agent_guide_choices($registry, $listed, $modules, $asked, 'tasks'), substr($asked, 0, 20) . ': with a section too');
	}

	$text = pg_agent_guide_choices_text(pg_agent_guide_choices($registry, $listed, $modules, 'workspace'));

	pg_assert_same(0, preg_match('/^\s*- (workspace|erp|content|forms)\b/m', $text), 'no topic that is not listed');

	$recipes = pg_agent_guide_choices($registry, $listed, $modules, 'designer/nothing');

	pg_assert_same('recipes', $recipes['kind']);
	pg_assert_same(array_keys(pg_agent_guide_subtopics($registry, 'designer')), array_keys($recipes['lines']));
}

function test_agent_guide_choices_name_the_sections_the_caller_gets()
{
	$dir = sys_get_temp_dir() . '/pg_agent_guide_choices_test_' . getmypid();
	@mkdir($dir);
	$file = $dir . '/agent_guide_choicesonly.php';
	file_put_contents($file, "<?php\nfunction pg_agent_guide_choicesonly_sections() { return array(array('id' => 'one', 'heading' => 'One', 'lines' => array('Use {tool:pages.list}.')), array('id' => 'two', 'heading' => 'Two', 'lines' => array('Use {tool:orders.update}.')), array('id' => 'three', 'heading' => 'Three', 'lines' => array(array('text' => 'A line.', 'module' => 'erp')))); }\n");

	$registry = array('choicesonly' => array('title' => 'Choices', 'when' => 'Now.', 'module' => '', 'tools' => array(), 'file' => $file));

	$choices = pg_agent_guide_choices($registry, array('choicesonly'), array(), 'choicesonly', 'two', array('pages.list'));

	pg_assert_same(array('kind' => 'sections', 'lines' => array('one' => "- one: One.\n")), $choices, 'no emptied section, none of a module that is off');
	pg_assert_same(array('one', 'two', 'three'), array_keys(pg_agent_guide_choices($registry, array('choicesonly'), array('erp'), 'choicesonly', 'none')['lines']), 'every tool: every section');
	pg_assert_same(array('kind' => 'topics', 'lines' => array()), pg_agent_guide_choices($registry, array(), array(), 'choicesonly', 'none'), 'not listed: no section');

	@unlink($file);
	@rmdir($dir);
}
