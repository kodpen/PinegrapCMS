<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Trello import through the external API: the two routes,
 * the body read as the New channel window's choices, the answers, and the
 * handlers' order of checks, dry run and writes over the panel's functions.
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

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/oauth/server.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/dry_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/protocol.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

function ws_api_board_imports_test_board()
{
	$read = ws_board_import_trello_read((string) file_get_contents(dirname(__FILE__) . '/fixtures/trello/board.json'), array('green' => 'Green'), 'Europe/Istanbul');

	return $read['board'];
}

function ws_api_board_imports_test_body($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $function . '(');

	return ($start === false) ? '' : substr($source, $start, strpos($source, "\n}\n", $start) - $start);
}

// Two POST routes, workspace:write, rehearsable, kept out of MCP.
function test_ws_api_board_import_routes()
{
	$routes = array();

	foreach (ws_api_routes() as $route) {
		$routes[$route['id']] = $route;
	}

	foreach (array('workspace.board_imports.create' => '/workspace/board-imports', 'workspace.board_imports.run' => '/workspace/board-imports/{id}/run') as $id => $path) {
		pg_assert_true(isset($routes[$id]), $id . ' is declared');
		pg_assert_same('POST', $routes[$id]['method']);
		pg_assert_same($path, $routes[$id]['path']);
		pg_assert_same('workspace:write', $routes[$id]['scope']);
		pg_assert_true(!empty($routes[$id]['dry_run']), $id . ' rehearses');
		pg_assert_true(!pg_mcp_route_is_offered($routes[$id]), $id . ' is no MCP tool: an export is too large for one');
	}

	pg_assert_same(201, $routes['workspace.board_imports.create']['status']);

	$objects = ws_openapi_objects();

	pg_assert_same('ws_api_board_import_schema', $objects['WorkspaceBoardImport'] ?? null);
	pg_assert_same('ws_api_board_import_run_schema', $objects['WorkspaceBoardImportRun'] ?? null);
}

// A list or member left out keeps the guess; a choice replaces it.
function test_ws_api_board_import_request_takes_the_guesses_and_choices()
{
	$board = ws_api_board_imports_test_board();
	$asked = ws_api_board_import_request($board, array('lists' => array('li1' => 'waiting'), 'members' => array('m2' => 0), 'archived' => true), array(7, 8), array('m1' => 7, 'm2' => 8));

	pg_assert_true($asked['ok']);
	pg_assert_same('waiting', $asked['request']['lists']['li1'], 'the chosen status');
	pg_assert_same('doing', $asked['request']['lists']['li2'], 'a list left out keeps the guess');
	pg_assert_same(7, $asked['request']['members']['m1'], 'a member left out keeps the person guessed');
	pg_assert_same(0, $asked['request']['members']['m2'], '0 is nobody');
	pg_assert_true($asked['request']['archived']);

	$none = ws_api_board_import_request($board, array(), array(), array());

	pg_assert_true($none['ok']);
	pg_assert_same(false, $none['request']['archived'], 'archived cards stay out unless asked');
}

// What the window could never send is refused, naming the field.
function test_ws_api_board_import_request_refuses()
{
	$board = ws_api_board_imports_test_board();
	$cases = array(
		array(array('lists' => array('nope' => 'todo')), 'lists'),
		array(array('lists' => array('li1' => 'cancelled')), 'lists.li1'),
		array(array('lists' => array('li1' => 3)), 'lists.li1'),
		array(array('members' => array('nope' => 7)), 'members'),
		array(array('members' => array('m1' => 99)), 'members.m1'),
		array(array('members' => array('m1' => '7x')), 'members.m1'),
	);

	foreach ($cases as $case) {
		$asked = ws_api_board_import_request($board, $case[0], array(7, 8), array());

		pg_assert_true(!$asked['ok'], $case[1] . ' is refused');
		pg_assert_same($case[1], $asked['field']);
	}

	$string_id = ws_api_board_import_request($board, array('members' => array('m1' => '8')), array(7, 8), array());

	pg_assert_same(8, $string_id['request']['members']['m1'], 'a user id sent as digits is taken');
}

// The answer carries the status and the person the import will use.
function test_ws_api_board_import_present()
{
	$preview = array(
		'stage' => 'abc', 'file' => 'b.json', 'name' => 'Road', 'topic' => 'T', 'summary' => 's',
		'counts' => array('cards' => 5), 'archived' => 1, 'people' => array(array('id' => 7, 'name' => 'Ada')),
		'lists' => array(array('key' => 'li1', 'name' => 'Ideas', 'status' => 'todo', 'cards' => 3)),
		'members' => array(array('key' => 'm1', 'name' => 'Ada L', 'username' => 'ada', 'person' => 0, 'cards' => 2)),
		'labels' => array(array('key' => 'la1', 'name' => 'Urgent', 'tone' => 'rose', 'extra' => 1)),
		'fields' => array(array('key' => 'cf1', 'name' => 'Budget', 'type' => 'number', 'options' => array('decimals' => 6), 'on_card' => true)),
		'warnings' => array('Covers are left out.'),
	);
	$out = ws_api_board_import_present($preview, array('lists' => array('li1' => 'waiting'), 'members' => array('m1' => 7)), 6);

	pg_assert_same('abc', $out['id']);
	pg_assert_same('waiting', $out['lists'][0]['status']);
	pg_assert_same(7, $out['members'][0]['user_id']);
	pg_assert_same(6, $out['columns']);
	pg_assert_same(5, $out['cards']);
	pg_assert_same(array('key' => 'la1', 'name' => 'Urgent', 'tone' => 'rose'), $out['labels'][0]);
	pg_assert_same(array('key' => 'cf1', 'name' => 'Budget', 'type' => 'number', 'on_card' => true), $out['fields'][0]);
	pg_assert_same(array_keys(ws_api_board_import_schema()), array_keys($out), 'every declared field, in order');
}

function test_ws_api_board_import_run_present()
{
	$progress = array('channel_id' => 4, 'next' => 3, 'order' => array(0, 1, 2, 3), 'tasks' => 2, 'failed' => 1, 'comments' => 5);
	$out = ws_api_board_import_run_present('abc', $progress, false, null);

	pg_assert_same(4, $out['total']);
	pg_assert_same(null, $out['text'], 'no summary before the end');
	pg_assert_same(array_keys(ws_api_board_import_run_schema()), array_keys($out));

	$end = ws_api_board_import_run_present('abc', $progress, true, array('channel_id' => 4, 'text' => '2 tasks in 6 columns'));

	pg_assert_same('2 tasks in 6 columns', $end['text']);
}

// Every check before the dry run, the dry run before the stage; the run
// rehearses before it takes the lock and writes through the panel's steps.
function test_ws_api_board_import_handlers_order()
{
	$file = 'includes/workspace/api_board_imports.php';
	$create = ws_api_board_imports_test_body($file, 'ws_api_board_imports_create');
	$dry = strpos($create, 'api_dry_run_stop(');

	foreach (array('ws_board_import_trello_read(', 'ws_api_board_import_request(', 'ws_board_import_columns(', 'ws_channel_name_taken(', 'ws_department(', 'ws_api_user_ids(') as $check) {
		pg_assert_true(($dry !== false) && (strpos($create, $check) !== false) && (strpos($create, $check) < $dry), $check . ' runs before the dry run');
	}

	pg_assert_true(strpos($create, 'ws_board_import_stage_board(') > $dry, 'staged after the dry run');

	$run = ws_api_board_imports_test_body($file, 'ws_api_board_imports_run');
	$dry = strpos($run, 'api_dry_run_stop(');

	pg_assert_true(($dry !== false) && ($dry < strpos($run, 'ws_api_board_import_lock(')), 'a dry run takes no lock');

	foreach (array('ws_board_import_begin(', 'ws_board_import_batch(', 'ws_board_import_finish(') as $step) {
		pg_assert_true(strpos($run, $step) > $dry, $step . ' is the panel\'s own step');
	}

	pg_assert_true(strpos(ws_api_board_imports_test_body($file, 'ws_api_board_import_or_404'), "\$stage['app']") !== false, 'a stage of the panel or another application is not found');
	pg_assert_true(strpos(ws_api_board_imports_test_body('includes/workspace/board_import.php', 'ws_board_import_stage'), 'ws_board_import_stage_board(') !== false, 'the panel\'s upload stages the same way');
}

// The run's first call checks the name the channel will get before its dry
// run: a rehearsal answered "begins" while the call itself answered 409.
function test_ws_api_board_import_run_checks_the_name_before_the_dry_run()
{
	$stage = array('board' => array('name' => '  Road map '), 'request' => array('channel' => array('name' => '')));

	pg_assert_same('Road map', ws_api_board_import_channel_name($stage), 'no name kept: the board\'s');

	$stage['request']['channel']['name'] = '#Launch';
	pg_assert_same('Launch', ws_api_board_import_channel_name($stage), 'the name the create call kept');

	$run = ws_api_board_imports_test_body('includes/workspace/api_board_imports.php', 'ws_api_board_imports_run');
	$taken = strpos($run, 'ws_channel_name_taken(');

	pg_assert_true(($taken !== false) && ($taken < strpos($run, 'api_dry_run_stop(')), 'the name is checked before the dry run');
}

// The run's lock: held on a stage that is still there, busy while another
// call holds it, gone once the stage was removed (the call that wrote the
// last card ended it); a removed stage was begun again or answered 409.
function test_ws_api_board_import_lock_states()
{
	$token = bin2hex(random_bytes(16));
	$dir = ws_board_import_stage_dir($token);

	pg_assert_true($dir !== '' && @mkdir($dir, 0755, true), 'a stage folder');
	file_put_contents($dir . '/stage.json', '{}');

	$held = ws_api_board_import_lock($dir);
	pg_assert_same('held', $held['state']);

	$busy = ws_api_board_import_lock($dir);
	pg_assert_same('busy', $busy['state'], 'a second call while the first holds it');
	ws_api_board_import_unlock($held);

	@unlink($dir . '/stage.json');
	$gone = ws_api_board_import_lock($dir);
	pg_assert_same('gone', $gone['state'], 'the folder is left but the stage was removed');

	ws_board_import_remove($dir);
	$none = ws_api_board_import_lock($dir);
	pg_assert_same('gone', $none['state'], 'the folder was removed');
}

// A new create drops the application's stages that were never run, but not
// one whose first run holds the lock: the channel was being made, and its
// stage went from under it, leaving a channel without its cards.
function test_ws_api_board_import_drop_unrun_spares_a_running_stage()
{
	$app = 900000 + random_int(1, 99999);
	$stages = array();

	foreach (array('running', 'idle', 'begun', 'other') as $which) {
		$dir = ws_board_import_stage_dir(bin2hex(random_bytes(16)));
		@mkdir($dir, 0755, true);
		file_put_contents($dir . '/stage.json', '{}');
		file_put_contents($dir . '/app.txt', (string) (($which === 'other') ? $app + 1 : $app));
		$stages[$which] = $dir;
	}

	file_put_contents($stages['begun'] . '/write.json', '{}');
	$lock = ws_api_board_import_lock($stages['running']);
	pg_assert_same('held', $lock['state']);

	ws_api_board_import_drop_unrun($app);

	pg_assert_true(is_file($stages['running'] . '/stage.json'), 'the stage being begun stays');
	pg_assert_true(!is_dir($stages['idle']), 'a stage never run goes');
	pg_assert_true(is_dir($stages['begun']), 'a stage with progress stays');
	pg_assert_true(is_dir($stages['other']), 'another application\'s stage stays');

	ws_api_board_import_unlock($lock);
	ws_api_board_import_drop_unrun($app);
	pg_assert_true(!is_dir($stages['running']), 'once free, it goes');

	foreach ($stages as $dir) {
		ws_board_import_remove($dir);
	}
}

// The create route's description names the status a client meets: a board
// over the size limit answers 413 file_too_large, not 422.
function test_ws_api_board_import_description_names_413()
{
	foreach (ws_board_import_api_routes() as $route) {
		if ($route['id'] === 'workspace.board_imports.create') {
			pg_assert_true(strpos($route['description'], '413 file_too_large') !== false, 'the size refusal is 413');
			pg_assert_true(strpos($route['description'], 'larger than the upload limit;') === false, 'not among the 422 refusals');
		}
	}
}
