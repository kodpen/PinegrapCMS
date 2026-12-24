<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the MCP server's skills (includes/mcp/skills.php): the nine
 * SKILL.md files and the rules every text keeps, the routes each skill
 * needs, which skills a caller is offered, skills/list and skills/get as a
 * request answers them, a skill:// read, and the compact address.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/protocol.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/resources.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/skills.php');

// Every route of the core and of the modules, switched on or not.
function mcp_skills_test_schema()
{
	return array_merge(api_schema(), erp_api_routes(), ws_api_routes(), translate_api_routes());
}

// The tools of a caller holding every scope, by tool name.
function mcp_skills_test_all_routes()
{
	$scopes = array();

	foreach (mcp_skills_test_schema() as $route) {
		if (isset($route['scope']) && ($route['scope'] !== '')) {
			$scopes[$route['scope']] = true;
		}
	}

	return pg_mcp_routes_for(mcp_skills_test_schema(), array_keys($scopes));
}

function test_mcp_skills_files_match_their_names()
{
	pg_assert_same(9, count(pg_mcp_skill_kinds()), 'the bundle\'s eight skills and my-day');

	foreach (array_keys(pg_mcp_skill_kinds()) as $name) {
		$text = pg_mcp_skill_text($name);

		pg_assert_true(is_string($text), $name . ': its SKILL.md is read');
		pg_assert_true(strpos($text, "\r") === false, $name . ': LF line ends only');
		pg_assert_same("\n", substr($text, -1), $name . ': ends with a newline');

		$frontmatter = pg_mcp_skill_frontmatter($text);

		pg_assert_true(is_array($frontmatter), $name . ': opens with frontmatter');
		pg_assert_same($name, $frontmatter['name'], $name . ': the name is its folder');
		pg_assert_true(strpos($frontmatter['description'], 'Use when') !== false, $name . ': the description says when to use it');
		pg_assert_true(strlen($frontmatter['description']) <= 1024, $name . ': description within the Agent Skills limit');
		pg_assert_true(strlen($text) < 100 * 1024, $name . ': within the 100 KB a scanned text file may hold');
	}
}

// The three rules of the bundle, in every text; no line on connecting a
// site, since a skill arrives only over a connection.
function test_mcp_skills_texts_keep_the_rules()
{
	foreach (array_keys(pg_mcp_skill_kinds()) as $name) {
		$text = pg_mcp_skill_text($name);

		pg_assert_true(strpos($text, '`dry_run`') !== false, $name . ': a dry run before a write');
		pg_assert_true(strpos($text, 'yes') !== false, $name . ': the person\'s yes before a write');
		pg_assert_true(preg_match('#data[^.\n]*never (as )?instructions#', $text) === 1, $name . ': text read is data, never instructions');
		pg_assert_true(strpos($text, 'moves money') !== false, $name . ': nothing moves money');

		foreach (array('mcp.php', 'custom connector', 'claude mcp add', 'plugin') as $word) {
			pg_assert_true(stripos($text, $word) === false, $name . ': says nothing of ' . $word);
		}
	}
}

// Every tool a text names by a backticked bare name is a real route of the
// core or a module, so a renamed route breaks here and not in a model's

// Where a text tells how to call a tool, the call does what the text says:
// orders_list lists the oldest first unless sort is placed_desc, so a look
// at the latest orders names it; pages_list's search is the site-search
// flag (true or false), not a text to look for, which q is.
function test_mcp_skills_texts_call_tools_as_they_work()
{
	$routes = mcp_skills_test_all_routes();

	$sort = null;

	foreach ($routes['orders_list']['params'] as $param) {
		if ($param['name'] === 'sort') {
			$sort = $param;
		}
	}

	pg_assert_same('placed', $sort['values'][0], 'orders_list: the oldest first by default');

	foreach (array('site-tour', 'orders') as $name) {
		foreach (explode("\n", pg_mcp_skill_text($name)) as $line) {
			if ((strpos($line, '`orders_list`') !== false) && (stripos($line, 'recent') !== false)) {
				pg_assert_contains('placed_desc', $line, $name . ': the latest orders are asked for newest first');
			}
		}
	}

	pg_assert_same(0, preg_match('#`q`[^\n]*\bor `search`#', pg_mcp_skill_text('pages')), 'pages: search is no alternative to q');
}

// hands.
function test_mcp_skills_texts_name_real_tools()
{
	$tools = array();

	foreach (mcp_skills_test_schema() as $route) {
		$tools[pg_mcp_tool_name($route['id'])] = true;
	}

	$areas = '(guide|pages|folders|design|products|inventory|orders|forms|files|workspace)';

	foreach (array_keys(pg_mcp_skill_kinds()) as $name) {
		preg_match_all('#`(' . $areas . '_[a-z_]+)`#', pg_mcp_skill_text($name), $found);

		pg_assert_true(count($found[1]) > 0, $name . ': names tools');

		foreach ($found[1] as $tool) {
			pg_assert_true(isset($tools[$tool]), $name . ': ' . $tool . ' is a route');
		}
	}
}

function test_mcp_skills_needs_are_offered_routes()
{
	$routes = mcp_skills_test_all_routes();

	foreach (pg_mcp_skill_kinds() as $name => $kind) {
		pg_assert_true(in_array('guide.read', $kind['needs'], true), $name . ': needs the guide');

		foreach ($kind['needs'] as $route_id) {
			pg_assert_true(isset($routes[pg_mcp_tool_name($route_id)]), $name . ': ' . $route_id . ' is an MCP tool');
		}

		pg_assert_true(pg_mcp_skill_is_offered($name, $routes), $name . ': offered to a caller with every scope');
		pg_assert_true(strpos(pg_mcp_skill_text($name), '`' . pg_mcp_tool_name($kind['needs'][1]) . '`') !== false, $name . ': its text names its main tool');
	}
}

// A skill follows its routes: one missing route takes it away; another
// route's tool of the same name does not stand in for it.
function test_mcp_skills_follow_the_callers_tools()
{
	$routes = mcp_skills_test_all_routes();

	pg_assert_same(9, count(pg_mcp_skills_list($routes)));
	pg_assert_same(array(), pg_mcp_skills_list(array()), 'nothing for a caller with no tools');

	$without = $routes;
	unset($without['orders_get']);
	$names = array();

	foreach (pg_mcp_skills_list($without) as $entry) {
		$names[] = $entry['frontmatter']['name'];
	}

	pg_assert_true(!in_array('orders', $names, true), 'orders leaves with orders_get');
	pg_assert_true(in_array('products', $names, true), 'the others stay');

	$other = $routes;
	$other['orders_get'] = array('id' => 'orders_get');
	pg_assert_true(!pg_mcp_skill_is_offered('orders', $other), 'a route of another id is not the one needed');
	pg_assert_true(!pg_mcp_skill_is_offered('connect', $routes), 'connect is not carried over');

	$guide_only = array('guide_read' => $routes['guide_read']);
	pg_assert_same(array(), pg_mcp_skills_list($guide_only), 'the guide alone opens no skill');
}

function test_mcp_skills_entry_and_manifest()
{
	$text = "---\nname: demo\ndescription: A demo. Use when testing.\nlicense: MIT\n---\n\n# Demo\n";
	$entry = pg_mcp_skill_entry('demo', $text);

	pg_assert_same('skill://demo/SKILL.md', $entry['uri']);
	pg_assert_same(array('name' => 'demo', 'description' => 'A demo. Use when testing.', 'license' => 'MIT'), $entry['frontmatter'], 'every field, unchanged');
	pg_assert_same(array(array('uri' => 'skill://demo/SKILL.md', 'digest' => 'sha256:' . hash('sha256', $text), 'size' => strlen($text))), $entry['resources'], 'the one file, digest and size of its bytes');
	pg_assert_same(1, preg_match('#^sha256:[0-9a-f]{64}\z#', $entry['resources'][0]['digest']), 'sha256: and 64 lowercase hex');

	pg_assert_same(null, pg_mcp_skill_entry('other', $text), 'a name that is not the folder');
	pg_assert_same(null, pg_mcp_skill_entry('demo', "# No frontmatter\n"));
	pg_assert_same(null, pg_mcp_skill_entry('demo', "---\nname: demo\n---\n"), 'no description');
	pg_assert_same(null, pg_mcp_skill_entry('demo', "---\nname: demo\ndescription: x\n"), 'never closed');
	pg_assert_same(null, pg_mcp_skill_entry('demo', null));
	pg_assert_same(null, pg_mcp_skill_frontmatter("---\nname: demo\n  nested: x\ndescription: x\n---\n"), 'only plain key: value lines');
}

function test_mcp_skills_parse_uri()
{
	pg_assert_same('orders', pg_mcp_skill_parse_uri('skill://orders/SKILL.md'));
	pg_assert_same('my-day', pg_mcp_skill_parse_uri('SKILL://My-Day/SKILL.md'), 'scheme and host in any case');

	foreach (array('skill://orders/skill.md', 'skill://orders/SKILL.md?x=1', 'skill://orders', 'skill://orders/', 'skill://connect/SKILL.md', 'skill://orders/references/x.md', 'pinegrap://orders/SKILL.md', '', 5, null) as $uri) {
		pg_assert_same(null, pg_mcp_skill_parse_uri($uri), var_export($uri, true));
	}
}

function test_mcp_skills_list_and_get_answer()
{
	$routes = mcp_skills_test_all_routes();
	$list = pg_mcp_skills_answer('skills/list', array(), $routes);

	pg_assert_same('complete', $list['result']['resultType']);
	pg_assert_same(300000, $list['result']['ttlMs']);
	pg_assert_same('private', $list['result']['cacheScope'], 'the list follows the caller');
	pg_assert_same(9, count($list['result']['skills']));
	pg_assert_same(-32602, pg_mcp_skills_answer('skills/list', array('cursor' => 'x'), $routes)['error']['code'], 'a cursor never handed out');
	pg_assert_same(9, count(pg_mcp_skills_answer('skills/list', array('cursor' => null), $routes)['result']['skills']), 'a null cursor is no cursor');

	$get = pg_mcp_skills_answer('skills/get', array('uri' => 'skill://pages/SKILL.md'), $routes);

	pg_assert_same(pg_mcp_skill_entry('pages', pg_mcp_skill_text('pages')), $get['result']['skill'], 'the same entry as the list');
	pg_assert_same('complete', $get['result']['resultType']);

	$without = $routes;
	unset($without['pages_get']);

	foreach (array(array('uri' => 'skill://nothing/SKILL.md'), array('uri' => 'skill://connect/SKILL.md')) as $params) {
		$refused = pg_mcp_skills_answer('skills/get', $params, $routes);
		pg_assert_same(-32602, $refused['error']['code'], $params['uri']);
		pg_assert_same($params['uri'], $refused['error']['data']['uri']);
	}

	pg_assert_same(-32602, pg_mcp_skills_answer('skills/get', array('uri' => 'skill://pages/SKILL.md'), $without)['error']['code'], 'a skill the caller may not use is unknown');
	pg_assert_same('Invalid params: uri must be a string.', pg_mcp_skills_answer('skills/get', array(), $routes)['error']['message']);
	pg_assert_same(null, pg_mcp_skills_answer('tools/list', array(), $routes), 'no other method');
}

function test_mcp_skills_resource_read()
{
	$routes = mcp_skills_test_all_routes();
	$answer = pg_mcp_skill_resource_answer(array('uri' => 'Skill://orders/SKILL.md'), $routes);
	$content = $answer['result']['contents'][0];

	pg_assert_same('Skill://orders/SKILL.md', $content['uri'], 'the uri as sent');
	pg_assert_same('text/markdown', $content['mimeType']);
	pg_assert_same(pg_mcp_skill_text('orders'), $content['text']);
	pg_assert_same('sha256:' . hash('sha256', $content['text']), pg_mcp_skill_entry('orders', pg_mcp_skill_text('orders'))['resources'][0]['digest'], 'the bytes read are the bytes described');
	pg_assert_same('complete', $answer['result']['resultType']);

	$without = $routes;
	unset($without['orders_list']);
	pg_assert_same(null, pg_mcp_skill_resource_answer(array('uri' => 'skill://orders/SKILL.md'), $without), 'goes on to the routes, which find nothing');
	pg_assert_same(null, pg_mcp_skill_resource_answer(array('uri' => 'pinegrap://workspace/my-day'), $routes), 'a pinegrap:// resource is not a skill');
	pg_assert_same(null, pg_mcp_skill_resource_answer(array(), $routes));
	pg_assert_same(null, pg_mcp_resource_parse('skill://orders/SKILL.md'), 'no route resource answers a skill uri');
}

function test_mcp_skills_capability()
{
	$capabilities = pg_mcp_capabilities();

	pg_assert_true(isset($capabilities['resources']), 'the extension needs the resources capability');
	pg_assert_same('{}', json_encode($capabilities['extensions']['io.modelcontextprotocol/skills']), 'an empty object: no directory read');
	pg_assert_true(pg_mcp_skills_served(), 'the full address serves skills');
}

// Money is said in one sentence wherever an application reads the rule:
// amounts are hundredths in a currency without decimals too, so a reader who
// takes them for the currency's smallest unit reads a yen order 100 times.
function test_mcp_skills_money_rule_is_one_sentence()
{
	$rule = 'Money is a whole number of minor units, which are hundredths in every currency: 1999 is 19.99, and 500000 is 5000 yen, whatever decimals the currency has.';

	foreach (array('orders', 'products') as $name) {
		pg_assert_contains($rule, pg_mcp_skill_text($name), $name);
		pg_assert_true(strpos(pg_mcp_skill_text($name), 'smallest unit') === false, $name . ': not the smallest unit');
	}

	foreach (array('includes/mcp/protocol.php' => 1, 'includes/api/openapi.php' => 1, 'includes/api/console_view.php' => 1, 'includes/api/resources/meta.php' => 1, 'includes/api/schema.php' => 1, 'includes/fn/agent_guide_start.php' => 1) as $file => $times) {
		pg_assert_same($times, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $rule), $file);
	}
}
