<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Pinegrap AI's accounting, translation, calendar, booking, plan
 * and memory reads (includes/workspace/ai_module_reads.php):
 * read_module is named, grouped, offered and handled; each module kind is
 * a GET route of the Site API under its own scope, the one Claude reads,
 * whose handler needs no calling application; the application's scope is
 * checked before the person's, and its refusal names the permission to
 * grant; each query and path carries only what the route declares;
 * nothing is written.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/router.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_parity.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide_hints.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');

function workspace_ai_module_reads_function($function)
{
	static $files = null;

	if ($files === null) {
		$files = array();
		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes', FilesystemIterator::SKIP_DOTS));

		foreach ($iterator as $file) {
			if (substr((string) $file, -4) === '.php') {
				$files[] = (string) $file;
			}
		}
	}

	foreach ($files as $file) {
		$source = (string) file_get_contents($file);

		if (preg_match('/\nfunction ' . preg_quote($function, '/') . '\(.*?\n\}\n/s', $source, $match)) {
			return $match[0];
		}
	}

	return '';
}

function workspace_ai_module_reads_routes()
{
	$routes = array();

	foreach (array_merge(api_all_routes(), erp_api_routes(), translate_api_routes(), ws_api_routes()) as $route) {
		$routes[$route['id']] = $route;
	}

	return $routes;
}

// The tool is Pinegrap AI's: named, offered behind its gate, handled, in a
// tool group, in the register's accounting, calendar and translation
// families and the Workspace's plan and memory.
function test_workspace_ai_module_reads_named_offered_handled()
{
	pg_assert_true(in_array('read_module', ws_ai_tool_names(), true), 'read_module is named');
	pg_assert_contains("case 'read_module':", workspace_ai_module_reads_function('ws_ai_tool_run'), 'handled');
	pg_assert_contains('ws_ai_module_reads_tools($tool, ws_ai_module_reads_offered($row, $asker))', workspace_ai_module_reads_function('ws_ai_tools'), 'offered behind its gate');

	$groups = ws_ai_tool_groups();

	pg_assert_same(array('read_module'), $groups['module']['tools'], 'loaded with its group');
	pg_assert_true(in_array('module', ws_ai_tool_groups_called('Açık faturaları listele', false, array()), true), 'called by its words');
	pg_assert_true(in_array('module', ws_ai_tool_groups_called('Çeviri ne kadar ilerledi?', false, array()), true), 'translations call it');

	$families = ws_ai_parity();

	foreach (array('erp', 'calendars', 'translations', 'memory', 'plans', 'forms', 'campaigns') as $key) {
		pg_assert_true(in_array('read_module', $families[$key]['tools'], true), $key . ' is read with read_module');
	}

	foreach (array('erp', 'calendars', 'translations', 'forms', 'campaigns') as $key) {
		pg_assert_contains('propose_change', $families[$key]['tools'], $key . ' is proposed as well');
	}

	pg_assert_same(lang('Looked up a record'), ws_talk_work_label('read_module'), 'the talk\'s work list names it a read');
}

// Each module kind is a GET route Claude reads, under the scope the
// catalogue says, in the family the register gives it; each query
// parameter it fills is one the route declares.
function test_workspace_ai_module_reads_catalogue_matches_routes()
{
	$routes = workspace_ai_module_reads_routes();
	$families = ws_ai_parity();
	$area_family = array('erp' => 'erp', 'erp_cash' => 'erp', 'translations' => 'translations', 'calendars' => 'calendars', 'bookings' => 'calendars', 'volunteers' => 'calendars', 'forms' => 'forms', 'campaigns' => 'campaigns', 'plans' => 'plans');

	foreach (ws_ai_module_reads_catalogue() as $key => $kind) {
		if ($kind['area'] === 'workspace') {
			pg_assert_same('', $kind['list'] . $kind['get'], $key . ': read through the routes\' functions');
			continue;
		}

		pg_assert_true(isset($area_family[$kind['area']]), $key . ': a known area');
		pg_assert_true(($kind['list'] !== '') || ($kind['get'] !== ''), $key . ': has a route');

		foreach (array('list', 'get') as $which) {
			if ($kind[$which] === '') {
				continue;
			}

			pg_assert_true(isset($routes[$kind[$which]]), $key . ': ' . $kind[$which] . ' is a route');
			$route = $routes[$kind[$which]];

			pg_assert_same('GET', $route['method'], $kind[$which] . ' reads');
			pg_assert_same($kind['scope'], $route['scope'], $kind[$which] . ' is under ' . $kind['scope']);
			// An application's / commands may sit with the agents' plumbing
			// in the register; the list the person types from is read here.
			// Decisions sit with the channels they are taken in.
			$family = ws_ai_parity_family_of($kind[$which], $families);
			pg_assert_true(($family === $area_family[$kind['area']]) || (($key === 'commands') && ($family === 'agents')) || (($key === 'decisions') && ($family === 'channels')), $kind[$which] . ' is in its family');
			if ($which === 'get') {
				pg_assert_contains('{id}', $route['path'], $kind['get'] . ' takes the id in its path');
				continue;
			}

			pg_assert_same(($kind['query']['of'] ?? '') === '{id}', strpos($route['path'], '{id}') !== false, $kind['list'] . ' takes of_id in its path exactly when of fills it');

			$params = array();

			foreach ($route['params'] as $param) {
				if (($param['in'] ?? '') === 'query') {
					$params[] = $param['name'];
				}
			}

			foreach ($kind['query'] as $arg => $field) {
				if ($field !== '{id}') {
					pg_assert_true(in_array($field, $params, true), $key . ': ' . $field . ' is a parameter of ' . $kind['list']);
				}
			}
		}
	}
}

// No module kind is read with a function that reads the calling
// application, which a panel request has not: neither directly nor through
// the owner the ERP or the Workspace reads from it. A handler that reads it
// is read through its row function (its name with _for), which is given
// the owner: the route passes its application's.
function test_workspace_ai_module_reads_no_application_needed()
{
	$routes = workspace_ai_module_reads_routes();
	$owned = array('forms', 'form_fields', 'form_submissions', 'submission_replies', 'submission_revisions', 'form_record_view', 'application_programmes', 'application_entries',
		'campaigns', 'campaign_recipients', 'sms_campaigns', 'campaign_profiles', 'volunteer_programmes', 'volunteer_shifts', 'volunteer_hours', 'quote_templates');

	foreach (ws_ai_module_reads_catalogue() as $key => $kind) {
		foreach (array('list', 'get') as $which) {
			if ($kind[$which] === '') {
				continue;
			}

			$handler = (string) $routes[$kind[$which]]['handler'];
			$row = workspace_ai_module_reads_function($handler . '_for');

			if (in_array($key, $owned, true)) {
				pg_assert_true($row !== '', $handler . ' has a row function taking the owner');
				pg_assert_true(preg_match('/' . preg_quote($handler . '_for(', '/') . '(\(array\) \()?api_current_app\(\)\[\'owner\'\]/', workspace_ai_module_reads_function($handler)) === 1, $handler . ' passes its application\'s owner');
			}

			$source = ($row !== '') ? $row : workspace_ai_module_reads_function($handler);

			pg_assert_true($source !== '', $handler . ' is found');

			if ($kind['area'] === 'plans') {
				pg_assert_true($row !== '', $handler . ' has a row function taking the viewer');
				pg_assert_true(preg_match('/' . preg_quote($handler . '_for(', '/') . '(ws_api_viewer\(\)|\$viewer)/', workspace_ai_module_reads_function($handler)) === 1, $handler . ' passes its application\'s viewer');
				pg_assert_true(ws_report_ai_runner_takes_viewer($handler . '_for'), $handler . '_for is given the viewer');
			}

			foreach (array('api_current_app()', 'erp_api_owner()', 'erp_api_expense_cash_gate()', 'ws_api_viewer()', 'translate_api_is_docs_trial()', 'erp_api_log(', 'ws_api_is_claude()', 'ws_api_app_id()', 'api_current_device()', 'ws_api_person_only(') as $call) {
				pg_assert_false(strpos($source, $call) !== false, $kind[$which] . ' does not call ' . $call);
			}
		}
	}
}

// The functions a kind's reads run that take the caller from the calling
// application without being given the asker, three calls deep: a helper that
// reads api_current_app() has none in a panel request, so it would read every
// row, or refuse everybody. The answer's senders are left out. By the
// module's areas.
function workspace_ai_module_reads_callerless($areas)
{
	static $functions = null;

	if ($functions === null) {
		$functions = array();

		foreach (array('api', 'api/resources', 'erp', 'translate', 'workspace') as $folder) {
			foreach (glob(PG_FUNCTIONS_DIR . '/includes/' . $folder . '/*.php') as $file) {
				if (preg_match_all('/\nfunction (\w+)\(.*?\n\}\n/s', (string) file_get_contents($file), $matches)) {
					foreach ($matches[1] as $index => $name) {
						$functions[$name] = preg_replace('#^\s*//.*$#m', '', $matches[0][$index]);
					}
				}
			}
		}
	}

	$routes = workspace_ai_module_reads_routes();
	$senders = array('api_ok', 'api_ok_list', 'api_send', 'api_fail', 'api_fail_validation', 'api_fail_not_found', 'api_fail_server', 'api_log_request', 'ws_can_read_channel');
	$found = array();

	foreach (ws_ai_module_reads_catalogue() as $key => $kind) {
		if (!in_array($kind['area'], $areas, true)) {
			continue;
		}

		foreach (array('list', 'get') as $which) {
			if ($kind[$which] === '') {
				continue;
			}

			$handler = (string) $routes[$kind[$which]]['handler'];
			$next = array(isset($functions[$handler . '_for']) ? $handler . '_for' : $handler);
			$seen = array();

			for ($depth = 0; $depth < 4; $depth++) {
				$calls = array();

				foreach ($next as $name) {
					$seen[$name] = true;

					if (preg_match('/\b(api_current_app|ws_api_viewer|erp_api_owner)\(\)/', $functions[$name]) && (strpos($functions[$name], '$owner = null') === false)) {
						$found[] = $key . ' ' . $which . ': ' . $name;
					}

					// A call given the owner reads no application.
					preg_match_all('/\b(\w+)\((?!\$owner\b)(?=([^()]*))/', substr($functions[$name], strpos($functions[$name], '{')), $called, PREG_SET_ORDER);

					foreach ($called as $call) {
						if (isset($functions[$call[1]]) && !isset($seen[$call[1]]) && !in_array($call[1], $senders, true)) {
							$calls[$call[1]] = $call[1];

							if ((strpos($functions[$call[1]], '$owner = null') !== false) && (strpos($call[2], '$owner') === false)) {
								$found[] = $key . ' ' . $which . ': ' . $call[1] . ' without the owner';
							}
						}
					}
				}

				$next = array_values($calls);
			}
		}
	}

	return array_values(array_unique($found));
}

// A person with the user role reads only the calendars assigned to them, and
// no event locations, as over the API and on the screens.
function test_workspace_ai_module_reads_calendars_of_the_asker()
{
	pg_assert_same(array(), workspace_ai_module_reads_callerless(array('calendars')), 'every calendar read is given the asker');
	pg_assert_same(null, api_calendar_ids_visible(array('id' => 1, 'role' => 0)), 'every calendar for a manager');
}

// A booking staff member with the user role reads only their own bookings.
function test_workspace_ai_module_reads_bookings_of_the_asker()
{
	pg_assert_same(array(), workspace_ai_module_reads_callerless(array('bookings')), 'every booking read is given the asker');
}

// No kind is one only another application may read: the translation jobs are
// Claude's queue, refused to everyone else, so read_module told every person
// that they may not open them in the panel.
function test_workspace_ai_module_reads_no_kind_of_another_application()
{
	$areas = array_values(array_unique(array_column(ws_ai_module_reads_catalogue(), 'area')));

	pg_assert_same(array(), workspace_ai_module_reads_callerless(array_values(array_diff($areas, array('workspace', 'plans')))), 'no read asks which application calls');
	pg_assert_contains('translation_updates', implode(' ', array_keys(ws_ai_module_reads_catalogue())), 'the updates of every engine stay');
}

// The application's scope is checked first; then the person's.
function test_workspace_ai_module_reads_scope_order()
{
	pg_assert_same('app', ws_ai_module_reads_refused_by('erp:read', array('workspace:read'), array('erp:read')), 'the application first');
	pg_assert_same('person', ws_ai_module_reads_refused_by('erp:read', array('erp:read'), array()), 'then the person');
	pg_assert_same('', ws_ai_module_reads_refused_by('erp:read', array('erp:read'), array('erp:read')), 'both hold it');
}

// The refusal names the permission and where it is granted, with Claude's
// hint for insufficient_scope.
function test_workspace_ai_module_reads_refusal_names_permission()
{
	$text = ws_ai_module_reads_scope_refusal('translations:read');
	$hint = pg_agent_guide_hint('insufficient_scope');

	pg_assert_contains('translations:read', $text, 'the permission');
	pg_assert_contains('Site Settings > Assistants and agents > Pinegrap AI', $text, 'where');
	pg_assert_contains($hint['hint'], $text, 'Claude\'s hint');
}

// Kinds follow the asker's rights; no kind for an MCP alias, a flow's job
// or the Studio.
function test_workspace_ai_module_reads_offers()
{
	$member = array('id' => 5, 'member' => true, 'erp' => false, 'erp_cash' => false, 'calendars' => false);
	$keys = ws_ai_module_reads_offered_for(array(), $member, false);

	pg_assert_true(in_array('languages', $keys, true), 'translations by scope alone');
	pg_assert_true(in_array('bookings', $keys, true), 'bookings by scope alone');
	pg_assert_true(in_array('plan_items', $keys, true), 'the plan to every member');
	pg_assert_true(in_array('form_submissions', $keys, true), 'forms by scope alone');
	pg_assert_true(in_array('campaigns', $keys, true), 'campaigns by scope alone');
	pg_assert_true(in_array('volunteer_shifts', $keys, true), 'volunteers by scope alone');
	pg_assert_false(in_array('invoices', $keys, true), 'no accounting without its right');
	pg_assert_false(in_array('calendar_events', $keys, true), 'no calendar without its right');

	$keys = ws_ai_module_reads_offered_for(array(), array('erp' => true, 'erp_cash' => false) + $member, false);

	pg_assert_true(in_array('invoices', $keys, true), 'accounting with its right');
	pg_assert_false(in_array('receipts', $keys, true), 'no cash without its right');

	pg_assert_same(array(), ws_ai_module_reads_offered_for(array('mcp_server_id' => 3), $member, false), 'not to an MCP alias');
	pg_assert_same(array(), ws_ai_module_reads_offered_for(array('assist_job_id' => 3), $member, false), 'not to a flow\'s job');
	pg_assert_same(array(), ws_ai_module_reads_offered_for(array(), $member, true), 'not to the Studio');
	pg_assert_same(array(), ws_ai_module_reads_offered_for(array(), null, false), 'not without an asker');
}

// The query carries only the kind's parameters, days checked, the limit
// bounded and sent only where the route takes one.
function test_workspace_ai_module_reads_query()
{
	$kinds = ws_ai_module_reads_catalogue();

	pg_assert_same(
		array('account_id' => '7', 'issued_from' => '2026-01-01', 'number' => 'A-1', 'limit' => '50', 'cursor' => 'abc'),
		ws_ai_module_reads_query($kinds['invoices'], array('of_id' => 7, 'from' => '2026-01-01', 'to' => '2026-02-31', 'search' => 'A-1', 'limit' => 500, 'cursor' => 'abc', 'language' => 'de'), array('account_id', 'issued_from', 'issued_to', 'number', 'limit', 'cursor')),
		'invoices: the mapped fields, a wrong day dropped, the limit capped'
	);
	pg_assert_same(array(), ws_ai_module_reads_query($kinds['languages'], array('search' => 'x', 'limit' => 5), array()), 'an unpaged route takes no limit');
	pg_assert_same(array('limit' => '20'), ws_ai_module_reads_query($kinds['account_transactions'], array('of_id' => 9), array('from', 'to', 'limit', 'cursor')), 'of fills the path, not the query');
	pg_assert_same(array('language' => 'de', 'status' => 'new', 'limit' => '20'), ws_ai_module_reads_query($kinds['translation_updates'], array('language' => 'de', 'status' => 'new'), array('language', 'status', 'limit', 'cursor')), 'the language');
}

// The last day asked counts whole in every kind: a route whose bound is
// "before" is sent the day after it, one whose bound is "to" the day itself
// (api_time_parse_end_bound()).
function test_workspace_ai_module_reads_last_day_counts()
{
	$kinds = ws_ai_module_reads_catalogue();

	pg_assert_same(
		array('starts_after' => '2026-12-01', 'starts_before' => '2027-01-01'),
		ws_ai_module_reads_query(array('query' => array('from' => 'starts_after', 'to' => 'starts_before')), array('from' => '2026-12-01', 'to' => '2026-12-31'), array()),
		'a bound that is not in it is the day after'
	);
	pg_assert_same(
		array('from' => '2026-12-01', 'to' => '2026-12-31'),
		ws_ai_module_reads_query($kinds['calendar_events'], array('from' => '2026-12-01', 'to' => '2026-12-31'), array()),
		'calendar events by the window, a repeating one on each of its days'
	);
	pg_assert_same(array('from' => '2026-12-01', 'to' => '2026-12-31'), ws_ai_module_reads_query($kinds['bookings'], array('from' => '2026-12-01', 'to' => '2026-12-31'), array()), 'the day itself');

	foreach ($kinds as $key => $kind) {
		$field = $kind['query']['to'] ?? '';

		pg_assert_true(($field === '') || api_param_is_end_bound($field) || (substr($field, -7) === '_before'), $key . ': its last day is one of the two');
	}
}

// The id goes into the path: a list's {id} is of_id, a record's is id.
function test_workspace_ai_module_reads_path()
{
	pg_assert_same(array('path' => '/erp/accounts/9/transactions', 'values' => array('id' => '9')), ws_ai_module_reads_path('/erp/accounts/{id}/transactions', false, 0, 9), 'a list of a record');
	pg_assert_same(array('path' => '/erp/invoices/4', 'values' => array('id' => '4')), ws_ai_module_reads_path('/erp/invoices/{id}', true, 4, 0), 'one record');
	pg_assert_same(array('path' => '/erp/accounts', 'values' => array()), ws_ai_module_reads_path('/erp/accounts', false, 0, 0), 'a plain list');
	pg_assert_same(null, ws_ai_module_reads_path('/erp/invoices/{id}', true, 0, 4), 'the record is needed');
	pg_assert_same(null, ws_ai_module_reads_path('/erp/accounts/{id}/transactions', false, 0, 0), 'the account is needed');
	pg_assert_same(array('path' => '/forms/3/submissions/8', 'values' => array('id' => '3', 'submission_id' => '8')), ws_ai_module_reads_path('/forms/{id}/submissions/{submission_id}', true, 8, 3), 'a submission: the form, then the submission');
	pg_assert_same(array('path' => '/forms/3/submissions/8/replies', 'values' => array('id' => '3', 'submission_id' => '8')), ws_ai_module_reads_path('/forms/{id}/submissions/{submission_id}/replies', false, 8, 3), 'a list of a submission');
	pg_assert_same(null, ws_ai_module_reads_path('/forms/{id}/submissions/{submission_id}', true, 8, 0), 'the form is needed');
	pg_assert_same(null, ws_ai_module_reads_path('/a/{id}/b/{x}/c/{y}', true, 8, 3), 'no path of three ids');
}

// The plan's days: today and two weeks by default, a bounded span.
function test_workspace_ai_module_reads_plan_days()
{
	pg_assert_same(array('from' => '2026-12-21', 'to' => '2027-01-03'), ws_ai_module_reads_plan_days(array(), '2026-12-21'), 'two weeks from today');
	pg_assert_same(array('from' => '2026-12-01', 'to' => '2026-12-05'), ws_ai_module_reads_plan_days(array('from' => '2026-12-01', 'to' => '2026-12-05'), '2026-12-21'), 'as asked');
	pg_assert_same(array('from' => '2026-01-01', 'to' => '2026-03-03'), ws_ai_module_reads_plan_days(array('from' => '2026-01-01', 'to' => '2026-12-31'), '2026-12-21'), 'at most the longest span');
	pg_assert_same(array('from' => '2026-12-10', 'to' => '2026-12-23'), ws_ai_module_reads_plan_days(array('from' => '2026-12-10', 'to' => '2026-12-01'), '2026-12-21'), 'an end before the start is left out');
}

// The cursor of a page is given as has_more and next_cursor.
function test_workspace_ai_module_reads_answer()
{
	pg_assert_same(array('has_more' => true, 'next_cursor' => 'c2', 'data' => array()), ws_ai_module_reads_answer(array('data' => array(), 'page' => array('has_more' => true, 'next_cursor' => 'c2'))), 'the page');
	pg_assert_same(array('id' => 1), ws_ai_module_reads_answer(array('id' => 1)), 'a record as it is');
}

// Nothing is written: no write, no route but GET.
function test_workspace_ai_module_reads_writes_nothing()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai_module_reads.php');

	foreach (array('db("INSERT', 'db("UPDATE', 'db("DELETE', 'ws_change_write', 'erp_event(', 'api_request_method(\'POST') as $write) {
		pg_assert_false(strpos($source, $write) !== false, 'no ' . $write);
	}
}

// The day, time, the board, departments, commands and the meeting link are
// Workspace routes read through their row functions with the asker as the
// viewer: offered to every member, the person's own plans never.
function test_workspace_ai_module_reads_plans_kinds()
{
	$member = array('id' => 5, 'member' => true, 'erp' => false, 'erp_cash' => false, 'calendars' => false);
	$keys = ws_ai_module_reads_offered_for(array(), $member, false);
	$kinds = ws_ai_module_reads_catalogue();

	foreach (array('my_day', 'time_entries', 'plan_board', 'departments', 'commands', 'meeting_link') as $key) {
		pg_assert_true(in_array($key, $keys, true), $key . ' is offered to a member');
		pg_assert_same('plans', $kinds[$key]['area'], $key . ' is read through its route');
	}

	foreach ($kinds as $key => $kind) {
		pg_assert_false(strpos($kind['list'] . $kind['get'], 'workspace.personal_plans.') === 0, $key . ': a person\'s own plans are not read here');
	}

	pg_assert_same(array('from' => '2026-12-01', 'to' => '2026-12-07', 'limit' => '20'), ws_ai_module_reads_query($kinds['time_entries'], array('from' => '2026-12-01', 'to' => '2026-12-07', 'of_id' => 3), array('from', 'to', 'cursor', 'limit')), 'time: the days and a page');
	pg_assert_same(array('from' => '2026-12-21', 'department_id' => '4'), ws_ai_module_reads_query($kinds['plan_board'], array('from' => '2026-12-21', 'of_id' => 4, 'limit' => 5), array('from', 'days', 'department_id', 'agent_channels')), 'the board: the first day and a department, no limit');
	pg_assert_same(array(), ws_ai_module_reads_query($kinds['my_day'], array('search' => 'x'), array()), 'the day takes nothing');
}

// A Workspace row function is given the viewer and the assistant's channel
// gate; any other row function the owner.
function test_workspace_ai_module_reads_viewer_runner()
{
	pg_assert_true(ws_report_ai_runner_takes_viewer('ws_api_time_list_for'), 'a Workspace route');
	pg_assert_false(ws_report_ai_runner_takes_viewer('api_forms_list_for'), 'a form route takes the owner');
	pg_assert_false(ws_report_ai_runner_takes_viewer('erp_api_dashboard_for'), 'an ERP route takes the owner');

	$bind = workspace_ai_module_reads_function('ws_report_ai_route_for');

	pg_assert_contains('ws_viewer((array) $owner)', $bind, 'the viewer is built from the asker');
	pg_assert_contains("return ws_ai_loop_channel_told(\$channel, \$viewer);", $bind, 'with the assistant\'s channel gate');

	$day = workspace_ai_module_reads_function('ws_api_my_day_get');

	pg_assert_contains("ws_api_is_claude() ? 'ws_claude_channel_allowed' : null", $day, 'the route keeps Claude\'s channel gate');
}

// Two reads speak of profit: the orders' own, and the profit and loss with the
// period's expenses. Each says which it is, and the one without the expenses
// never leaves the reader to think that there are none.
function test_workspace_ai_module_reads_profit_says_what_it_leaves_out()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');

	$orders = ws_ai_module_reads_catalogue()['profitability']['about'];
	pg_assert_contains('expenses left out', $orders);
	pg_assert_contains('read_report profit', $orders);

	$books = ws_report_ai_catalogue()['profit']['about'];
	pg_assert_contains('expenses and net profit', $books);
	pg_assert_contains('not profit', ws_report_ai_catalogue()['sales']['about']);

	foreach (array('profitability', 'order_profit') as $kind) {
		$note = ws_ai_module_reads_note($kind);
		pg_assert_contains('expenses were not read', $note['note'], $kind);
		pg_assert_contains('Never say that no expenses are recorded', $note['note'], $kind);
		pg_assert_contains('read_report profit', $note['note'], $kind);
	}

	pg_assert_same(array(), ws_ai_module_reads_note('invoices'));
}
