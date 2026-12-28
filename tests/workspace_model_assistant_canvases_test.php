<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a model assistant on the Artifact Canvas, in the Studio, on the
 * dashboard and on a flow's start card: who the Studio lists and at what
 * cost, whose application its work goes through, what closes its design
 * request, and whether it is shown pictures.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/workspace_talk_assistants_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_permission.php');
require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

/**
 * $scenario on the site of workspace_talk_assistants_run(), with the
 * applications of its model assistants: 13 changes pages, 14 reads them.
 *
 * @param string $scenario
 * @return array|null
 */
function workspace_model_assistant_canvases_run($scenario)
{
	return workspace_talk_assistants_run(<<<'PHP'
$pdo->exec("CREATE TABLE api_apps (id INT, name TEXT, status TEXT, scopes TEXT, owner_user_id INT);
INSERT INTO api_apps VALUES (13, 'Zed app', 'active', 'design:read,design:write', 9), (14, 'Anna app', 'active', 'design:read', 9)");
function ws_claude_scopes_of($stored) { return array_filter(explode(',', (string) $stored)); }
function ws_claude_app($id = 0) { return db_item("SELECT * FROM api_apps WHERE id = " . ($id ? (int) $id : 13)); }
function ws_ai_app() { return db_item("SELECT * FROM api_apps WHERE id = 14"); }
function api_scope_groups() { return array('design' => array('label' => 'Page design', 'read' => 'design:read', 'write' => 'design:write')); }
function ws_agents_ready() { return true; }
function api_load_owner() {}
function api_missing_label() {}
function api_row() {}
// The world has its own ws_model_agent_row().
foreach (array('assistant_permission', 'designer_ai_permission') as $file) {
	eval('?>' . preg_replace('/^\s*pg_api_panel_require\(.*$/m', '', str_replace(array("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');", "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_agents.php');", "require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_permission.php');"), '', file_get_contents($pg_dir . '/includes/fn/' . $file . '.php'))));
}
PHP
	. "\n" . $scenario);
}

// Every one a person can talk with, one query for all their applications;
// a site without any asks nothing.
function test_workspace_model_assistant_canvases_studio_list()
{
	$run = workspace_model_assistant_canvases_run(<<<'PHP'
$out = array('list' => pg_design_ai_model_agents());
$count = function ($rows) {
	$GLOBALS['pdo']->exec("DELETE FROM ws_agents");
	$GLOBALS['passed'] = array();
	for ($i = 1; $i <= $rows; $i++) {
		$GLOBALS['pdo']->exec("INSERT INTO ws_agents (id, handle, name, status, app_id) VALUES ($i, 'h$i', 'N$i', 'active', " . (100 + $i) . ")");
		$GLOBALS['pdo']->exec("INSERT INTO api_apps VALUES (" . (100 + $i) . ", 'A', 'active', 'design:write,design:read', 9)");
		$GLOBALS['passed'][] = 'model:' . $i;
	}
	again();
	$GLOBALS['sql'] = array();
	return array(count(pg_design_ai_model_agents()), count($GLOBALS['sql']));
};
foreach (array(0, 1, 10) as $rows) { $out['cost'][$rows] = $count($rows); }
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('model:3', 'model:4'), array_values(array_intersect(array('model:3', 'model:4', 'model:5', 'model:6'), array_keys($run['list']))), 'active, tested and with an application');
	pg_assert_same(array('Zed', 'zed', true, ''), array($run['list']['model:3']['label'], $run['list']['model:3']['handle'], $run['list']['model:3']['ready'], $run['list']['model:3']['problem']));
	pg_assert_false($run['list']['model:4']['ready'], 'an application that may only read pages');
	pg_assert_same('Its application cannot change pages yet', $run['list']['model:4']['problem']);
	pg_assert_false($run['list']['model:4']['may_give'], 'nobody named to give it');
	pg_assert_same('Give Anna\'s application the permission to read and change page designs?', $run['list']['model:4']['question']);

	pg_assert_same(array(0, 0), $run['cost'][0], 'none: no query');
	pg_assert_same(1, $run['cost'][1][0]);
	pg_assert_same(10, $run['cost'][10][0]);
	pg_assert_same($run['cost'][1][1], $run['cost'][10][1], 'ten cost what one costs');
}

// An application that is gone or closed is said, never taken for a right.
function test_workspace_model_assistant_canvases_entry()
{
	$run = workspace_model_assistant_canvases_run(<<<'PHP'
$row = array('handle' => 'zed', 'app_id' => 13);
$out = array();
foreach (array('none' => null, 'closed' => array('name' => 'A', 'status' => 'revoked', 'scopes' => 'design:read,design:write'), 'nothing' => array('name' => 'A', 'status' => 'active', 'scopes' => ''), 'open' => array('name' => 'A', 'status' => 'active', 'scopes' => 'design:read,design:write')) as $name => $app) {
	$entry = pg_design_ai_model_entry('model:3', $row, $app);
	$out[$name] = array($entry['ready'], $entry['problem']);
}
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(
		'none'    => array(false, 'It has no application to write through: open it in Site Settings and save it, and one is made.'),
		'closed'  => array(false, 'The application it writes through is not active.'),
		'nothing' => array(false, 'Its application cannot change pages yet'),
		'open'    => array(true, ''),
	), $run);
}

// The same people as for Claude's and Pinegrap AI's application, and none
// for one that is closed.
function test_workspace_model_assistant_canvases_who_gives()
{
	$run = workspace_model_assistant_canvases_run(<<<'PHP'
$row = array('handle' => 'anna', 'app_id' => 14);
$out = array();
foreach (array(0, 1, 2, 3) as $role) {
	foreach (array('none' => null, 'admin' => '0', 'manager' => '2') as $owner => $owner_role) {
		foreach (array('active', 'revoked') as $status) {
			$entry = pg_design_ai_model_entry('model:4', $row, array('name' => 'A', 'status' => $status, 'scopes' => 'design:read', 'owner_role' => $owner_role), array('id' => 5, 'role' => $role));
			$out[] = array($entry['may_give'], ($status === 'active') && pg_design_ai_may_give($role, $owner_role));
		}
	}
}
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array_column($run, 1), array_column($run, 0));
	pg_assert_same(5, count(array_filter(array_column($run, 0))), 'an administrator always, a designer but on an administrator\'s application');
}

// Its own application, never another assistant's.
function test_workspace_model_assistant_canvases_application()
{
	$run = workspace_model_assistant_canvases_run(<<<'PHP'
$out = array();
foreach (array('claude', 'ai', 'model:4', 'model:6', 'model:99', 'model:0', 'agent:3', '') as $tag) { $out[$tag] = (int) (pg_assistant_permission_app($tag)['id'] ?? 0); }
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('claude' => 13, 'ai' => 14, 'model:4' => 14, 'model:6' => 0, 'model:99' => 0, 'model:0' => 0, 'agent:3' => 0, '' => 0), $run, 'without one of its own there is none');
}

function test_workspace_model_assistant_canvases_in_steps()
{
	foreach (array('ai' => true, 'model:3' => true, 'claude' => false, 'agent:3' => false, 'model:0' => false, "model:3\n" => false, '' => false) as $tag => $steps) {
		pg_assert_same($steps, pg_design_ai_in_steps($tag), json_encode($tag));
	}
}

// The name in front of the words is taken off as a whole word.
function test_workspace_model_assistant_canvases_prompt_bare()
{
	pg_assert_same('make it blue', pg_design_ai_prompt_bare('@claude, make it blue'));
	pg_assert_same('make it blue', pg_design_ai_prompt_bare('/ai make it blue', 'zed'));
	pg_assert_same('make it blue', pg_design_ai_prompt_bare(' @Zed: make it blue', 'zed'));
	pg_assert_same('@zed make it blue', pg_design_ai_prompt_bare('@zed make it blue'), 'another one\'s name stays');
	pg_assert_same('@zed-2 make it blue', pg_design_ai_prompt_bare('@zed-2 make it blue', 'zed'));
	pg_assert_same('@ai-helper make it blue', pg_design_ai_prompt_bare('@ai-helper make it blue'));
}

// A design request has no channel that closes it: the person's right to use
// assistants and the assistant itself are asked at every step.
function test_workspace_model_assistant_canvases_design_request_closes()
{
	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
function lang($text) { return $text; }
function ws_talk_model_id($tag) { return preg_match('/^model:([1-9][0-9]*)$/D', $tag, $m) ? (int) $m[1] : 0; }
function ws_user_may_use_assistants($id) { return (int) $id === 1; }
function ws_assistants_off_note() { return 'person off'; }
function ws_talk_closed_reason($tag) { return $GLOBALS['closed'][$tag] ?? ''; }
function ws_design_ai() { return true; }
function pg_design_ai_is_design_request($row) { return true; }
$closed = array('model:4' => 'closed');
require_once($pg_dir . '/includes/workspace/request_place.php');
$out = array();
foreach (array(array('model:3', 1), array('model:4', 1), array('model:3', 2), array('ai', 1)) as $case) {
	foreach (array('page_id', 'note_id') as $place) {
		$out[] = ws_request_assistant_refusal(array($place => 5, 'agent' => $case[0], 'requested_by' => $case[1]), array('channel' => null, 'task_channel_id' => 0));
	}
}
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('', '', 'closed', 'closed', 'person off', 'person off', '', ''), $run);
}

// Shown pictures only while its own test says so.
function test_workspace_model_assistant_canvases_pictures()
{
	$source = pg_test_function_source('ws_ai_vision');
	$run = pg_test_php_run('define(\'PG_FUNCTIONS_DIR\', $pg_dir); $asked = array(); $holds = false;'
		. 'function ws_model_running() { return array("id" => 3); }'
		. 'function ws_model_test_passed($assistant, $part = "") { $GLOBALS["asked"] = array($assistant, $part); return $GLOBALS["holds"]; }'
		. $source . '$out = array(ws_ai_vision()); $holds = true; $out[] = ws_ai_vision(); $out[] = $asked; echo json_encode($out);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(false, true, array('model:3', 'pictures')), $run);

	pg_assert_contains("ws_model_test_passed(\$key, 'pictures')", pg_test_function_source('pg_assistant_panel_assistants'), 'the tab is told');
	pg_assert_contains('(data.words || {}).no_pictures', pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_assistant.js'), 'and says it in words');
}

// The licence of a 3D drawing is asked where the drawing is made; no
// assistant is told apart there.
function test_workspace_model_assistant_canvases_drawing_licence()
{
	foreach (array('ws_canvas_ai_drawing_closed', 'ws_canvas_ai_drawing_shut') as $name) {
		require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_drawing3d.php');
		pg_assert_same(false, strpos(pg_test_function_source($name), 'agent'), $name);
	}

	pg_assert_contains('ws_canvas_ai_drawing_shut(', pg_test_function_source('ws_canvas_ai_drawing_answer'), 'asked on the server for every caller');
}

// "@name" picks one by its whole word.
function test_workspace_model_assistant_canvases_named_agent()
{
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$js = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/designer_ai.js');
	pg_assert_same(1, preg_match('/^    function namedAgent\(.*?^    \}/ms', $js, $match), 'the function is there');
	$file = tempnam(sys_get_temp_dir(), 'pgjs');
	file_put_contents($file, $match[0] . "\nvar list = [{ agent: 'claude' }, { agent: 'ai' }, { agent: 'model:3', handle: 'zed' }];\n"
		. "console.log(JSON.stringify(['@Zed make', '/ai make', '@zed-2 make', '@claude', 'zed make', '@zed, make', '@model:3 make'].map(function (t) { return namedAgent(t, list); })));");
	$said = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $said);
	unlink($file);

	pg_assert_same(array('model:3', 'ai', '', 'claude', '', 'model:3', ''), json_decode(implode('', $said), true));
}
