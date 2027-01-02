<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the times a scheduled job has when its crontab line runs PHP as
 * LiteSpeed's lsphp. PHP_SAPI is "litespeed" there as in a web request, so a
 * place that gives a job more time asks pg_command_line(). The product's own
 * functions are run in a process where PHP_SAPI is "litespeed": a constant of
 * a namespace stands before PHP's own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/function_text.php');

/**
 * The waits for the database that a file writes with a time for a job and
 * one for a web request, as the code stands there.
 */
function _lsphp_job_times_waits()
{
	$waits = array();
	$tree = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($tree as $file) {
		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) !== '.php') || preg_match('~^(data|files|temp)/|/vendor/~', $path)) {
			continue;
		}

		if (preg_match_all('/pg_db_guard_wait_back\((.+ \? \d+ : \d+)\)/', (string) file_get_contents($file->getPathname()), $found)) {
			foreach ($found[1] as $i => $expression) {
				$waits[$path . ' #' . ($i + 1)] = $expression;
			}
		}
	}

	ksort($waits);

	return $waits;
}

/**
 * Every time as a process under lsphp takes it.
 *
 * @param array $server what $_SERVER holds of a request
 * @return array by the place's name
 */
function _lsphp_job_times_run($server)
{
	$code = "<?php\nnamespace Lsphp;\nconst PHP_SAPI = 'litespeed';\nfunction php_sapi_name() { return PHP_SAPI; }\n"
		. "define('PG_FUNCTIONS_DIR', " . var_export(PG_FUNCTIONS_DIR, true) . ");\n"
		. "foreach (array('WS_AI_CALL_TIMEOUT' => 100, 'WS_AI_CALL_TIMEOUT_JOB' => 240, 'WS_MCP_ASK_TIMEOUT' => 15, 'WS_MCP_ASK_TIMEOUT_JOB' => 45, 'WS_MCP_ASK_MAX_CALLS' => 9, 'WS_MCP_ASK_MAX_TURN_CALLS' => 9, 'WS_CARRY_SECONDS' => 240) as \$name => \$value) { define(\$name, \$value); }\n"
		. "\$_SERVER['SCRIPT_FILENAME'] = \$_SERVER['argv'][0];\n"
		. "unset(\$_SERVER['REQUEST_METHOD'], \$_SERVER['REQUEST_URI'], \$_SERVER['REMOTE_ADDR']);\n"
		. "\$_SERVER = " . var_export($server, true) . " + \$_SERVER;\n"
		. "\$GLOBALS['took'] = null;\n"
		// What the functions call, as far as the question goes.
		. "function pg_db_guard_wait_back(\$seconds) { \$GLOBALS['took'] = \$seconds; }\n"
		. "function function_exists(\$name) { return true; }\n"
		. "function ws_mcp_connection(\$server, \$timeout, \$person) { throw new \\Exception((string) \$timeout); }\n"
		. "function ws_mcp_server(\$id) { return array('id' => 1, 'status' => 'active'); }\n"
		. "function ws_mcp_ask_functions(\$server) { return array('find' => array('name' => 'find')); }\n"
		. "function ws_assist_outside_mcp_arguments(\$arguments) { return array(); }\n"
		. "function ws_keeper_job_is(\$job) { return false; }\n"
		. "function pg_cron_time_left(\$seconds) { return 480; }\n"
		. "function ws_requests_carry_budget(\$left, \$cli) { \$GLOBALS['took'] = \$cli ? 240 : 20; return 0; }\n"
		. "function pg_image_font_request_time() { return 7; }\n"
		. pg_test_function_text('includes/fn/ini_set.php', 'pg_command_line') . "\n"
		. pg_test_function_text('includes/workspace/ai.php', 'ws_ai_call_timeout') . "\n"
		. pg_test_function_text('includes/workspace/ai.php', 'ws_ai_database_back') . "\n"
		. pg_test_function_text('includes/workspace/mcp_ask.php', 'ws_mcp_ask_tool_run') . "\n"
		. pg_test_function_text('includes/workspace/assist_outside.php', 'ws_assist_outside_mcp_run') . "\n"
		. pg_test_function_text('includes/workspace/assist_carry.php', 'ws_requests_carry') . "\n"
		. pg_test_function_text('includes/fn/image_font_fetch.php', 'pg_image_font_until') . "\n"
		. "\$times = array('model call' => ws_ai_call_timeout());\n"
		. "ws_ai_database_back();\n\$times['database after a call'] = \$GLOBALS['took'];\n"
		. "\$state = array('messages' => array());\n"
		. "try { ws_mcp_ask_tool_run(array('mcp_server_id' => 1, 'requested_by' => 1), \$state, 'find', array()); } catch (\\Exception \$e) { \$times['service asked in a channel'] = (int) \$e->getMessage(); }\n"
		. "\$servers = array(array('alias' => 'a', 'name' => 'A', 'server' => array(), 'tools' => array('find' => array('name' => 'find'))));\n"
		. "try { ws_assist_outside_mcp_run(array('id' => 1, 'actor_id' => 1), \$servers, array('tool' => 'a.find'), null); } catch (\\Exception \$e) { \$times['outside server of a job'] = (int) \$e->getMessage(); }\n"
		. "ws_requests_carry();\n\$times['carried requests'] = \$GLOBALS['took'];\n"
		. "\$times['font files'] = (int) round(pg_image_font_until(500, 20) - microtime(true));\n";

	foreach (_lsphp_job_times_waits() as $place => $expression) {
		$code .= '$times[' . var_export($place, true) . '] = ' . $expression . ";\n";
	}

	$file = tempnam(sys_get_temp_dir(), 'pg_lsphp_');
	file_put_contents($file, $code . 'echo json_encode($times);');
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=1 ' . escapeshellarg($file) . ' 2>&1', $lines);
	unlink($file);

	$times = json_decode(implode("\n", $lines), true);

	if (!is_array($times)) {
		throw new RuntimeException('The run said: ' . implode("\n", $lines));
	}

	return $times;
}

function test_lsphp_job_has_the_times_of_a_job()
{
	$times = _lsphp_job_times_run(array());

	pg_assert_same(240, $times['model call'], 'one model call');
	pg_assert_same(120, $times['database after a call'], 'the database after a model call');
	pg_assert_same(45, $times['service asked in a channel'], 'an MCP server asked in a channel');
	pg_assert_same(45, $times['outside server of a job'], 'an outside server of an assistant\'s job');
	pg_assert_same(240, $times['carried requests'], 'the requests carried on');
	pg_assert_same(460, $times['font files'], 'the font files of a drawing');

	$waits = _lsphp_job_times_waits();
	pg_assert_true(count($waits) >= 15, 'the senders are found');

	foreach (array_keys($waits) as $place) {
		pg_assert_same(120, $times[$place], $place);
	}
}

// Whatever a request brings in its query, it keeps the time of a request.
function test_lsphp_web_request_cannot_claim_the_times_of_a_job()
{
	$web = array('REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/pinegrap/job.php?/pinegrap/job.php', 'REMOTE_ADDR' => '192.0.2.1');

	foreach (array($web, array('REMOTE_ADDR' => '192.0.2.1'), array('REQUEST_METHOD' => 'POST'), array('argv' => array('--now'))) as $server) {
		$times = _lsphp_job_times_run($server);
		$said = json_encode($server);

		pg_assert_same(100, $times['model call'], 'one model call: ' . $said);
		pg_assert_same(20, $times['database after a call'], 'the database after a model call: ' . $said);
		pg_assert_same(15, $times['service asked in a channel'], 'an MCP server asked in a channel: ' . $said);
		pg_assert_same(15, $times['outside server of a job'], 'an outside server of an assistant\'s job: ' . $said);
		pg_assert_same(20, $times['carried requests'], 'the requests carried on: ' . $said);
		pg_assert_same(7, $times['font files'], 'the font files of a drawing: ' . $said);

		foreach (array_keys(_lsphp_job_times_waits()) as $place) {
			pg_assert_same(20, $times[$place], $place . ': ' . $said);
		}
	}
}
