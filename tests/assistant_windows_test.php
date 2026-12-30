<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the one list of the windows a person asks an assistant in and
 * the tools each offers (includes/workspace/assistant_windows.php). The list
 * is held against the code: every place of ws_talk_place_origins(), every
 * function that starts a request, every tool and tool group, and, with
 * ws_ai_tools() run for a request of each kind on a site where every module,
 * right and permission is there, what each window really offers.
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

if (!class_exists('db')) {
	eval('class db { public static $con; }');
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_claude_added.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_parity_claude.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_windows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_design3d.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_reading.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_drawing.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_live.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_work.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_bulk.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/function_text.php');

/**
 * ws_ai_tools() and the gates it asks, copied under the prefix awt_: what a
 * gate asks of the database, the site or a permission is answered yes, what
 * it asks of the request is asked as it is. Defined once.
 */
function assistant_windows_load()
{
	if (function_exists('awt_ws_ai_tools')) {
		return;
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_drawing_3d.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_draft_reads.php');


	$answers = array(
		'ws_channel'                   => 'return $GLOBALS["awt_channels"][(int) func_get_arg(0)] ?? null;',
		// The person's line speaks of something said before.
		'ws_past_tools'                => 'return array(call_user_func(func_get_arg(0), "search_past_talks", "", array(), array()));',
		'ws_ai_viewer'                 => 'return array("id" => 3, "member" => 1, "role" => 0, "ecommerce" => 1, "erp" => 1, "calendars" => 1, "translate" => 1);',
		'ws_task'                      => 'return array("id" => 9, "channel_id" => 5);',
		'ws_ai_app'                    => 'return array("id" => 1, "scopes" => pg_design_ai_scopes());',
		'ws_talk_canvas_asked'         => 'return (int) func_get_arg(0) === 2 ? array("file" => 1) : null;',
		'ws_talk_work_file'            => 'return array("own_plans" => true);',
		'ws_team_ids'                  => 'return array(3);',
		'ws_ai_readable_types'         => 'return array("order" => "x", "product" => "x", "contact" => "x");',
		'ws_report_ai_keys_for'        => 'return array_keys(ws_report_ai_catalogue());',
		'ws_talk_channel_read'         => 'return array(null, "not_remembered");',
		'ws_ai_change_tool_guide'      => 'return "";',
		'ws_bulk_guide'                => 'return "";',
		'ws_record_ai_kinds'           => 'return array();',
		'ws_ai_channel_request_words'  => 'return "";',
		'ws_message'                   => 'return null;',
		// Where the screen may be asked for: tests/assistant_screen_question_test.php.
		'ws_talk_screen_ask_tools'     => 'return array();',
		'ws_canvas_ai_drawing_closed'  => 'return "";',
		// Which memory a window reads: tests/assistant_memory_test.php.
		'ws_assistant_memory_place'    => 'return array();',
		'ws_assistant_memory_reach'    => 'return array("general" => true, "channel" => null, "person" => 3);',
		// A flow's job whose box leaves every area open; a tool that is none
		// of its own goes on to the windows' list.
		'ws_assist_job'                => 'return array("id" => 4, "actor_id" => 3, "assistant" => "ai", "channel_id" => 5);',
		'ws_assist_job_settings'       => 'return array("areas" => array_fill_keys(array_keys(ws_assist_areas()), "propose"), "tier3" => true, "second" => array("assistant" => ""));',
		'ws_assist_site_settings'      => 'return array("outside" => "all", "ceiling" => "apply", "never" => array());',
		'ws_assist_gate'               => '$to = array("make" => "propose", "schedule" => "propose", "create" => "apply"); return $to[func_get_arg(2)] ?? "read";',
		'ws_assist_tool_run'           => 'return null;',
		// What a server that draws nothing leaves out: tests/workspace_assist_making_test.php.
		'ws_assist_making_closed'      => 'return "";',
	);

	foreach (array('ws_ai_request_proposes', 'ws_ai_talk_holds', 'ws_mail_ready', 'ws_mail_ai_scope_held', 'ws_search_ai_scope_held', 'ws_runs_ai_scope_held', 'ws_flows_ready', 'ws_can_schedule', 'ws_changes_ready',
		'ws_scheduled_draft_ready', 'pg_file_versions_ready', 'ws_assistant_writer', 'pg_design_ai_ready', 'pg_design_ai_user_may', 'ws_design_ai', 'ws_ai_vision',
		'ws_bulk_ready', 'ws_voice_speech_ready', 'ws_change_allowed', 'ws_personal_plans_ready', 'ws_ai_screen_watching', 'ws_ai_feedback_shown', 'ws_ai_channel_asked',
		'ws_ai_loop_channel_allowed', 'pg_drawing_3d_offered', 'ws_ai_web_offered', 'ws_ai_web_own', 'ws_ai_web_job_may', 'ws_can_read_channel', 'ws_report_ai_erp_on', 'ws_memory_ready', 'ws_memory_person_ready', 'ws_assistant_memory_any') as $yes) {
		$answers[$yes] = 'return true;';
	}

	foreach (array('ws_approval_agent_request_of', 'ws_ai_answer_takes_emoji', 'ws_digest_ai_is_request', 'pg_design_ai_fix_of') as $no) {
		$answers[$no] = 'return false;';
	}

	$copied = pg_test_functions_followed(array('ws_ai_tools', 'ws_mail_ai_offered', 'ws_search_ai_offered', 'ws_runs_ai_base_offered', 'ws_runs_ai_flows_offered', 'ws_runs_ai_waiting_offered',
		'ws_report_ai_offered', 'ws_canvas_ai_offered', 'ws_page_ai_offered', 'pg_design_ai_tools_allowed', 'ws_flow_ai_offered', 'ws_scheduled_draft_ai_offered',
		'ws_ai_channel_of_request', 'ws_ai_channel_tools', 'ws_ai_allowance_offered', 'ws_ai_allowance_tools', 'ws_ai_feedback_tools',
		'ws_ai_own_plans_offered', 'ws_ai_own_plans_tools', 'ws_ai_screen_offered', 'ws_ai_screen_tools', 'ws_ai_request_channel',
		'ws_assist_job_tools', 'ws_assist_reading_tools', 'ws_assist_reading_kinds', 'ws_assist_making_tools', 'ws_assist_drawing_tools', 'ws_assist_design_tools', 'ws_assist_live_tools', 'ws_assist_work_tools', 'ws_assist_work_post_applies', 'ws_assist_bulk_tools', 'ws_assist_bulk_kinds', 'ws_ai_module_reads_offered', 'ws_ai_reads_offered',
		'ws_assistant_window_of', 'ws_voice_message_place', 'ws_ai_draft_reads_told', 'ws_ai_draft_reads_window', 'ws_ai_tool_run', 'ws_canvas_ai_drawing_tools', 'ws_canvas_design3d_tools', 'pg_picture_drawing_3d_tools',
		'ws_assistant_memory_tools', 'ws_ai_web_tools'), array_keys($answers));
	$code = '';

	foreach ($answers as $name => $body) {
		$code .= 'function awt_' . $name . '() { ' . $body . " }\n";
	}

	$code .= implode("\n", $copied);

	$names = array_merge(array_keys($copied), array_keys($answers));

	// Calls and definitions alone: a name in a string stays, and so does the
	// function_exists() that asks for it.
	$code = preg_replace('/(?<![A-Za-z0-9_\'"$>])(' . implode('|', $names) . ')\(/', 'awt_$1(', $code);
	$code = str_replace('SUBSCRIPTION_KEY', 'AWT_KEY', $code);

	define('AWT_KEY', 'key');

	$GLOBALS['awt_channels'] = array(
		5 => array('id' => 5, 'kind' => 'public', 'created_by' => 4),
		6 => array('id' => 6, 'kind' => 'assistant', 'assistant' => 'ai', 'created_by' => 3),
		7 => array('id' => 7, 'kind' => 'direct', 'created_by' => 4),
	);

	eval($code);
}

/**
 * A request of each kind, as its row stands.
 *
 * @return array kind => row
 */
function assistant_windows_rows()
{
	$row = array('id' => 1, 'requested_by' => 3, 'channel_id' => 0, 'message_id' => 11, 'note_id' => 0, 'task_id' => 0, 'page_id' => 0, 'node_id' => '',
		'mcp_server_id' => 0, 'assist_job_id' => 0, 'agent' => 'ai', 'status' => 'running');

	return array(
		'talk'    => array('channel_id' => 6) + $row,
		'canvas'  => array('id' => 2, 'channel_id' => 6) + $row,
		'studio'  => array('channel_id' => 6, 'page_id' => 40) + $row,
		'channel' => array('channel_id' => 5) + $row,
		'task'    => array('channel_id' => 5, 'task_id' => 9) + $row,
		'note'    => array('note_id' => 8) + $row,
		'job'     => array('channel_id' => 5, 'assist_job_id' => 4) + $row,
	);
}

// The names of a list of tools.
function assistant_windows_names($tools)
{
	return array_map(function ($tool) {
		return (string) $tool['function']['name'];
	}, $tools);
}

// Every place a line is asked from, and every kind of request, has its row.
function test_assistant_windows_places()
{
	$windows = ws_assistant_windows();
	$kinds = ws_assistant_window_kinds();
	$places = array();

	foreach ($windows as $key => $window) {
		pg_assert_true(isset($kinds[$window['request']]), $key . ' starts a request of a known kind');

		if ($window['place'] !== '') {
			$places[] = $window['place'];
		}
	}

	sort($places);
	$origins = array_keys(ws_talk_place_origins());
	sort($origins);

	pg_assert_same($origins, $places, 'a new place of ws_talk_place_origins() needs a window in ws_assistant_windows()');
	pg_assert_same(array_keys($kinds), array_values(array_intersect(array_keys($kinds), array_column($windows, 'request'))), 'no kind without a window');
	pg_assert_same(array_keys(assistant_windows_rows()), array_keys($kinds), 'each kind is tried below');
}

// Every function that starts a request is named: of a window, or of none.
function test_assistant_windows_starters()
{
	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes', FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		if (substr($file->getFilename(), -4) !== '.php') {
			continue;
		}

		$source = (string) file_get_contents($file->getPathname());

		if (stripos($source, 'INTO ws_ai_requests') === false) {
			continue;
		}

		$function = '';

		foreach (preg_split('/\R/', $source) as $line) {
			// A sentence of a comment starts nothing.
			if (preg_match('/^\s*(\*|\/\/|\/\*)/', $line)) {
				continue;
			}

			if (preg_match('/^\s*function\s+([a-z0-9_]+)\s*\(/i', $line, $match)) {
				$function = $match[1];
			}

			if (preg_match('/(INSERT|REPLACE)\s+(IGNORE\s+)?INTO\s+ws_ai_requests\b/i', $line)) {
				$found[$function] = true;
			}
		}
	}

	$found = array_keys($found);
	$listed = array_keys(ws_assistant_window_starters());
	sort($found);
	sort($listed);

	pg_assert_true(count($found) > 10, 'the starters are found');
	pg_assert_same(array(), array_values(array_diff($found, $listed)), 'a function that starts a request needs its line in ws_assistant_window_starters()');

	// One that starts it through another calls that one.
	foreach (array_diff($listed, $found) as $function) {
		pg_assert_true((bool) preg_match('/\b(' . implode('|', $found) . ')\(/', pg_test_function_source($function)), $function . ' starts a request');
	}

	foreach (ws_assistant_window_starters() as $function => $kinds) {
		if (is_array($kinds)) {
			pg_assert_same(array(), array_diff($kinds, array_keys(ws_assistant_window_kinds())), $function . ' names known kinds');
		} else {
			pg_assert_true(strlen((string) $kinds) > 20, $function . ' says why it is no window');
		}
	}
}

// Every tool and every tool group stands in one ability.
function test_assistant_windows_abilities()
{
	$abilities = ws_assistant_abilities();
	$count = array_count_values(array_merge(...array_values($abilities)));

	foreach ($count as $name => $times) {
		pg_assert_same(1, $times, $name . ' stands once');
	}

	$names = array_merge(ws_ai_tool_names(), array_keys(ws_ai_parity_tools()), pg_design_ai_console_tool_names(), assistant_windows_names(pg_design_ai_tools()), assistant_windows_names(pg_design_ai_site_tools()));

	foreach (ws_ai_tool_groups() as $group) {
		$names = array_merge($names, $group['tools']);
	}

	foreach (array_unique($names) as $name) {
		pg_assert_true(isset($count[$name]), $name . ' needs an ability in ws_assistant_abilities()');
	}
}

// What a window lacks is an ability there is, with its reason.
function test_assistant_windows_reasons()
{
	$abilities = ws_assistant_abilities();

	foreach (ws_assistant_window_kinds() as $kind => $lacks) {
		foreach ($lacks as $ability => $reason) {
			pg_assert_true(isset($abilities[$ability]), $kind . ': ' . $ability . ' is an ability');
			pg_assert_true((bool) preg_match('/^(left_out|owed): .{20,}$/', $reason), $kind . ': ' . $ability . ' has its reason');
		}
	}
}

// What each kind of request is really given is what the list says: every
// ability but the ones it lacks. Red both for a tool a window lost and for
// one it was given.
function test_assistant_windows_offered()
{
	assistant_windows_load();
	$abilities = ws_assistant_abilities();

	foreach (assistant_windows_rows() as $kind => $row) {
		$names = assistant_windows_names(awt_ws_ai_tools($row));
		$offered = array();

		pg_assert_same(array(), array_values(array_diff($names, array_merge(...array_values($abilities)))), $kind . ' is given a tool that needs an ability in ws_assistant_abilities()');

		foreach ($abilities as $ability => $tools) {
			// A job reads the memory and lacks the ability's writing tools.
			if (array_intersect($tools, ($kind === 'job') ? array_diff($names, array('read_memory')) : $names)) {
				$offered[] = $ability;
			}
		}

		$listed = array_values(array_diff(array_keys($abilities), array_keys(ws_assistant_window_kinds()[$kind])));

		pg_assert_same(array(), array_values(array_diff($listed, $offered)), $kind . ' is said to have, and is not given');
		pg_assert_same(array(), array_values(array_diff($offered, $listed)), $kind . ' is given, and is said to lack');
		pg_assert_same($names, assistant_windows_names(ws_assistant_window_tools(awt_ws_ai_tools($row), $kind)), $kind . ' loses nothing at the list');
	}

	// A direct message is a channel that keeps its recordings on the site.
	pg_assert_same(
		array_values(array_diff(assistant_windows_names(awt_ws_ai_tools(assistant_windows_rows()['channel'])), array('send_voice_message'))),
		assistant_windows_names(awt_ws_ai_tools(array('channel_id' => 7) + assistant_windows_rows()['channel']))
	);
}

// The list is the last gate: a tool a window lacks does not pass it.
function test_assistant_windows_gate()
{
	$tool = function ($name) {
		return array('type' => 'function', 'function' => array('name' => $name));
	};
	$tools = array_map($tool, array('answer', 'look_at_screen', 'read_report', 'a_new_tool'));

	pg_assert_same(array('answer', 'read_report', 'a_new_tool'), assistant_windows_names(ws_assistant_window_tools($tools, 'channel')));
	pg_assert_same(array('answer', 'look_at_screen', 'read_report', 'a_new_tool'), assistant_windows_names(ws_assistant_window_tools($tools, 'talk')));
	pg_assert_same(4, count(ws_assistant_window_tools($tools, '')), 'a request of no window keeps its own list');
}

// The windows draw their tools from the list: both the step's tools and
// load_tools go through ws_ai_request_tools(), and it asks the list last.
function test_assistant_windows_wired()
{
	$source = pg_test_function_source('ws_ai_request_tools');

	// The made-up site of a model assistant's test has tools of its own.
	pg_assert_contains("if (ws_ai_test_site(\$row)) {\n        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_test_run.php');\n        return ws_model_test_tools((string) (ws_model_test_now()['job']['key'] ?? ''));", $source);
	pg_assert_same(2, substr_count($source, 'return '), 'one way out for every real request');
	pg_assert_contains('return ws_assistant_window_tools($tools, ws_assistant_window_of($row));', $source);
	pg_assert_contains('/includes/workspace/assistant_windows.php', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_permission_needs.php'));

	foreach (array('ws_ai_tools_offered', 'ws_ai_load_tools_run') as $function) {
		pg_assert_contains('ws_ai_request_tools($row)', pg_test_function_source($function));
	}
}

// Every window's answer may link a screen.
function test_assistant_windows_screens()
{
	$kinds = ws_assistant_window_kinds();

	foreach (array('talk', 'canvas', 'studio', 'channel', 'task', 'note') as $kind) {
		pg_assert_true(!isset($kinds[$kind]['screen']), $kind . ' finds screens');
	}
}

// A tool that is not offered is refused when it is called by its name, by the
// same list, in every kind of window; one that is offered is not.
function test_assistant_windows_refused()
{
	assistant_windows_load();
	$abilities = ws_assistant_abilities();

	foreach (assistant_windows_rows() as $kind => $row) {
		foreach (array_keys(ws_assistant_window_kinds()[$kind]) as $ability) {
			// A channel's reading of the talk has its own gate.
			if (($kind === 'channel') && ($ability === 'talk_read')) {
				continue;
			}

			foreach ($abilities[$ability] as $name) {
				if (($kind === 'job') && ($name === 'read_memory')) {
					continue;
				}

				$state = array();
				pg_assert_same(array('error' => $name . ' is not one of the tools of this request. Use the tools you were given.'), awt_ws_ai_tool_run($row, $state, $name, array()), $kind . ': ' . $name);
			}
		}

		foreach (assistant_windows_names(awt_ws_ai_tools($row)) as $name) {
			pg_assert_same(false, ws_assistant_window_refuses($name, $kind), $kind . ': ' . $name . ' is offered');
		}
	}

	pg_assert_same(false, ws_assistant_window_refuses('read_talk', 'channel'), 'read where the asker chose "Remember"');
	pg_assert_same(false, ws_assistant_window_refuses('read_memory', 'job'), 'read where the box says General');
	pg_assert_true(in_array('read_memory', assistant_windows_names(awt_ws_ai_tools(assistant_windows_rows()['job'])), true), 'and offered there');
	pg_assert_same(false, ws_assistant_window_refuses('change_canvas', ''), 'a request of no window keeps its own gates');
}

// Which kind a row is.
function test_assistant_windows_kind_of()
{
	$talk = array('kind' => 'assistant');

	foreach (assistant_windows_rows() as $kind => $row) {
		$channel = in_array($kind, array('talk', 'canvas', 'studio'), true) ? $talk : array('kind' => 'channel');

		pg_assert_same($kind, ws_assistant_window_kind($row, $channel, $kind === 'studio', $kind === 'canvas'));
	}

	pg_assert_same('job', ws_assistant_window_kind(array('assist_job_id' => 3, 'channel_id' => 5), null, false, false), 'a flow\'s job, whatever channel it reports in');
	pg_assert_same('', ws_assistant_window_kind(array('mcp_server_id' => 3, 'channel_id' => 5), null, false, false), 'an MCP server\'s alias');
}

// Claude's half: the routes that serve one kind of window alone.
function test_assistant_windows_claude()
{
	$routes = ws_assistant_claude_routes();
	$abilities = ws_assistant_abilities();
	$handlers = array();
	$sources = array();

	foreach (ws_claude_api_routes() as $route) {
		if (strpos($route['id'], 'workspace.claude.requests.') === 0) {
			$source = pg_test_function_source($route['handler']);
			// The gate the 3D drawings' handlers share.
			$source .= (strpos($source, 'ws_api_claude_drawing_request(') !== false) ? pg_test_function_source('ws_api_claude_drawing_request') : '';
			// The gate the talk's lines share with its files.
			$source .= (strpos($source, 'ws_api_claude_talk_open(') !== false) ? pg_test_function_source('ws_api_claude_talk_open') : '';
			$sources[$route['id']] = $source;
			$handlers[$route['id']] = (strpos($source, 'ws_api_claude_talk_request(') !== false) || (strpos($source, "'not_talk'") !== false);
		}
	}

	$talk_only = array_keys(array_filter($handlers));
	$listed = array_keys($routes);
	sort($talk_only);
	sort($listed);

	pg_assert_true(count($talk_only) >= 6, 'the routes are found');
	pg_assert_same($talk_only, $listed, 'a route that refuses the other windows needs its line in ws_assistant_claude_routes()');

	foreach ($routes as $id => $route) {
		pg_assert_true(($route['ability'] === '') || isset($abilities[$route['ability']]), $id . ' names an ability');
		pg_assert_same(array(), array_diff($route['kinds'], array_keys(ws_assistant_window_kinds())), $id . ' names known kinds');

		// ws_api_claude_talk_request() refuses the Studio and a note.
		if (strpos($sources[$id], 'ws_api_claude_talk_request(') !== false) {
			$open_canvas = strpos($sources[$id], "'not_canvas'") !== false;
			// Its last argument names the windows, a talk alone when left out.
			$named = preg_match("/ws_api_claude_talk_request\\(.*, array\\(([^)]*)\\)\\);/", $sources[$id], $match) ? array_map(function ($window) {
				return trim($window, " '");
			}, explode(',', $match[1])) : array('talk');
			$in = array_merge(in_array('talk', $named, true) ? array('talk', 'canvas') : array(), array_values(array_diff($named, array('talk'))));
			pg_assert_same($open_canvas ? array('canvas') : $in, $route['kinds'], $id . ' is served in these windows');
		}
	}
}
