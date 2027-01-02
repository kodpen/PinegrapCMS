<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The part of the Workspace the general job loads (part "job" of
 * includes/workspace/parts.php): every pass of job.php loads the module only
 * behind a look that says something is due, each look asks what its pass
 * asks, the part and the module load after each other in either order, and
 * the shared code that runs later in the tick loads the module it needs
 * instead of taking one of its functions for all of it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/function_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/parts.php');

// The source of one part of job.php, from its pg_job_part() to the next.
function workspace_part_job_test_pass($name)
{
	$job = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/job.php');
	$at = strpos($job, "pg_job_part('" . $name . "');");

	pg_assert_true($at !== false, 'job.php has the part ' . $name);

	return substr($job, (int) $at, (int) strpos($job, "pg_job_part('", (int) $at + 10) - (int) $at);
}

function test_workspace_part_job_loads_the_module_behind_a_look()
{
	$module = "require_once(dirname(__FILE__) . '/includes/workspace/bootstrap.php');\n        ";
	$passes = array(
		'workspace_scheduled' => array(
			'ws_scheduled_due()' => 'ws_scheduled_run(',
			'ws_agent_wakes_due()' => 'ws_agent_wakes_run(',
			'ws_agent_waiting_due()' => 'ws_agent_waiting_run(',
			'ws_ref_sources_backfill_due()' => 'ws_ref_sources_backfill_run(',
			'ws_link_preview_due()' => 'ws_link_preview_run(',
		),
		'workspace_mail_send' => array(
			'ws_mail_send_orphans_due(time())' => 'ws_mail_send_orphans_run(',
			'ws_mail_later_due(time())' => 'ws_mail_later_run(',
		),
	);
	$doors = ws_parts()['job']['doors'];

	foreach ($passes as $pass => $runs) {
		$source = workspace_part_job_test_pass($pass);
		$runners = array();

		pg_assert_contains("ws_part('job');", $source, $pass . ' loads the part');

		foreach ($runs as $look => $runner) {
			pg_assert_contains($look . ") {\n        " . $module . $runner, $source, $runner . ' has its look, then the module');
			$runners[] = substr($runner, 0, -1);
		}

		pg_assert_same(count($runs), substr_count($source, '/includes/workspace/bootstrap.php\');'), $pass . ' loads the module nowhere else');

		$code = '';

		foreach (token_get_all('<?php ' . $source) as $token) {
			$code .= (is_array($token) && ($token[0] === T_COMMENT)) ? '' : (is_array($token) ? $token[1] : $token);
		}

		preg_match_all('/\b(ws_[a-z_]+)\(/', $code, $calls);

		// ws_mail_on() and ws_mail_in_use() are in functions.php.
		pg_assert_same(array(), array_values(array_diff(array_unique($calls[1]), $doors, $runners, array('ws_part', 'ws_mail_on', 'ws_mail_in_use'))), $pass . ' calls only the doors before the module is there');
	}
}

// A look that asks for less than its pass leaves work undone in silence: both
// take the condition from one function.
function test_workspace_part_job_look_and_pass_share_their_condition()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/job_looks.php');

	foreach (array(
		array('ws_agent_wakes_due_where($now)', 'ws_agent_wakes_due', 'ws_agent_wakes_run', array('ws_agents_ready()')),
		array('ws_agent_waiting_where()', 'ws_agent_waiting_due', 'ws_agent_waiting_hand_over', array('ws_agents_ready()')),
		array('ws_answer_wakes_where(', 'ws_agent_waiting_due', 'ws_agent_waiting_hand_over', array('ws_agents_ready()')),
		array('ws_mail_send_orphans_from($now)', 'ws_mail_send_orphans_due', 'ws_mail_send_orphans_run', array('ws_mail_send_ready()', 'pg_mail_queue_ready()')),
		array('ws_mail_later_due_where($now)', 'ws_mail_later_due', 'ws_mail_later_run', array('ws_mail_later_ready()')),
		array('ws_scheduled_due_where($now)', 'ws_scheduled_due', 'ws_scheduled_run', array('ws_scheduled_ready()')),
		array('ws_scheduled_queue_due_where(', 'ws_scheduled_due', 'ws_scheduled_run', array('ws_scheduled_chains_ready()')),
	) as $case) {
		$look = str_replace('time()', '$now', (string) pg_test_function_source($case[1]));
		$pass = (string) pg_test_function_source($case[2]);

		foreach (array_merge(array($case[0]), $case[3]) as $condition) {
			pg_assert_contains($condition, $look, $case[1] . ' asks it');
			pg_assert_contains($condition, $pass, $case[2] . ' asks it');
		}
	}

	pg_assert_contains('if (!ws_ref_sources_backfill_due()) {', (string) pg_test_function_source('ws_ref_sources_backfill_run'), 'the backfill asks its own look');
}

// Each look against SQLite, with rows that are not due and then one that is.
function test_workspace_part_job_looks_with_a_row_due_and_with_none()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/job_looks.php');

	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	$agent = "INSERT INTO ws_agents (kind, status, wake_next_at) VALUES ";
	$item = "INSERT INTO ws_mail_items (created_at, direction, send_state, outbox_id, send_at) VALUES ";
	$action = "INSERT INTO ws_scheduled_actions (status, next_run_at, running_at) VALUES ";
	$start = "INSERT INTO ws_scheduled_queue (status, due_at) VALUES ";
	$cases = array(
		'ws_agent_wakes_due' => array(
			array($agent . "('app', 'active', 0), ('app', 'active', NOW + 600), ('app', 'paused', NOW - 60), ('model', 'active', NOW - 60)"),
			$agent . "('app', 'active', NOW - 1)",
		),
		'ws_agent_waiting_due' => array(
			array("INSERT INTO ws_ai_requests (agent, status) VALUES ('agent:5', 'queued'), ('await:5', 'done'), ('', 'queued')"),
			"INSERT INTO ws_ai_requests (agent, status) VALUES ('mwait:5', 'queued')",
		),
		'ws_agent_waiting_due, the finish of a job\'s answer left over' => array(
			array("INSERT INTO ws_ai_requests (agent, status, answered_at, assist_job_id, ai_state) VALUES ('claude', 'answered', NOW, 3, NULL), ('claude', 'answered', NOW - 4 * 86400, 3, '{\"assist_finish\":{}}'), ('claude', 'running', NOW, 3, '{\"assist_finish\":{}}')"),
			"INSERT INTO ws_ai_requests (agent, status, answered_at, assist_job_id, ai_state) VALUES ('claude', 'answered', NOW - 60, 3, '{\"assist_finish\":{}}')",
		),
		'ws_agent_waiting_due, a wake left over' => array(
			array("INSERT INTO ws_ai_requests (agent, status, created_at, ai_state) VALUES ('agent:5', 'answered', NOW, NULL), ('agent:5', 'answered', NOW - 4 * 86400, '{\"answer_wake\":{}}'), ('agent:5', 'running', NOW, '{\"answer_wake\":{}}')"),
			"INSERT INTO ws_ai_requests (agent, status, created_at, ai_state) VALUES ('agent:5', 'answered', NOW - 60, '{\"answer_wake\":{}}')",
		),
		'ws_mail_send_orphans_due' => array(
			array('INSERT INTO mail_outbox (id) VALUES (7)', $item . "(NOW - 60, 'out', 'queued', 7, 0), (NOW - 60, 'out', 'queued', 0, 0), (NOW - 60, 'in', 'queued', 8, 0), (NOW - 60, 'out', 'sent', 8, 0), (NOW - 7 * 86400, 'out', 'queued', 8, 0)"),
			$item . "(NOW - 60, 'out', 'queued', 8, 0)",
		),
		'ws_mail_later_due' => array(
			array($item . "(NOW - 60, 'out', 'later', 0, NOW + 600), (NOW - 60, 'out', 'sent', 0, NOW - 60)"),
			$item . "(NOW - 60, 'out', 'later', 0, NOW)",
		),
		'ws_scheduled_due' => array(
			array($action . "('active', 0, 0), ('active', NOW + 600, 0), ('paused', NOW - 60, 0), ('active', NOW - 60, NOW - 5)", $start . "('waiting', NOW + 600), ('done', NOW - 60)"),
			$action . "('active', NOW - 60, 0)",
		),
		'ws_scheduled_due, a queued start' => array(array($start . "('taken', NOW - 60)"), $start . "('waiting', NOW - 60)"),
	);

	$own = '
		define("WS_MAIL_LATER_STATE", "later"); define("WS_MAIL_SEND_ORPHAN_DAYS", 6); define("WS_SCHEDULED_LOCK", 900);
		function db_value($sql) { $row = $GLOBALS["pdo"]->query($sql)->fetch(PDO::FETCH_NUM); return $row ? $row[0] : null; }
		function pg_schema_has($table, $column = null) { return true; }
		function pg_config_text($name) { return $GLOBALS["cursor"]; }
		function ws_scheduled_running_only() { return ""; }
		function ws_scheduled_creator_enabled_only() { return ""; }
		function ws_scheduled_queue_running_only() { return ""; }
		function ws_enabled() { return true; }
		function ws_agents_ready() { return true; }
		function ws_mail_send_ready() { return true; }
		function pg_mail_queue_ready() { return true; }
		function ws_mail_later_ready() { return true; }
		function ws_scheduled_ready() { return true; }
		function ws_scheduled_chains_ready() { return true; }
		function ws_ref_sources_ready() { return true; }
	';
	$source = implode("\n", pg_test_functions_followed(array('ws_agent_wakes_due_where', 'ws_agent_waiting_where', 'ws_answer_wakes_where', 'ws_mail_send_orphans_from', 'ws_mail_later_due_where', 'ws_scheduled_due_where', 'ws_scheduled_queue_due_where',
		'ws_agent_wakes_due', 'ws_agent_waiting_due', 'ws_mail_send_orphans_due', 'ws_mail_later_due', 'ws_scheduled_due', 'ws_ref_backfill_cursor', 'ws_ref_sources_backfill_due'), $own));

	$result = pg_test_php_run($own . $source . '
		$answers = array();
		$now = time();
		foreach (' . var_export($cases, true) . ' as $name => $case) {
			$pdo = new PDO("sqlite::memory:");
			$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
			$pdo->exec("CREATE TABLE ws_agents (id INTEGER PRIMARY KEY, kind TEXT, status TEXT, wake_next_at INT)");
			$pdo->exec("CREATE TABLE ws_ai_requests (id INTEGER PRIMARY KEY, agent TEXT, status TEXT, created_at INT, ai_state TEXT, assist_job_id INT DEFAULT 0, answered_at INT DEFAULT 0)");
			$pdo->exec("CREATE TABLE mail_outbox (id INTEGER PRIMARY KEY)");
			$pdo->exec("CREATE TABLE ws_mail_items (id INTEGER PRIMARY KEY, created_at INT, direction TEXT, send_state TEXT, outbox_id INT, send_at INT)");
			$pdo->exec("CREATE TABLE ws_scheduled_actions (id INTEGER PRIMARY KEY, status TEXT, next_run_at INT, running_at INT)");
			$pdo->exec("CREATE TABLE ws_scheduled_queue (id INTEGER PRIMARY KEY, status TEXT, due_at INT)");
			$look = explode(",", $name)[0];
			foreach ($case[0] as $sql) { $pdo->exec(str_replace("NOW", (string) $now, $sql)); }
			$answers[$name] = array($look($now));
			$pdo->exec(str_replace("NOW", (string) $now, $case[1]));
			$answers[$name][] = $look($now);
		}
		$cursor = "{\"done\":1}";
		$answers["backfill"] = array(ws_ref_sources_backfill_due());
		$cursor = "{\"source\":\"note\",\"after\":40}";
		$answers["backfill"][] = ws_ref_sources_backfill_due();
		echo json_encode($answers);');

	if ($result === null) {
		return;
	}

	foreach (array_merge(array_keys($cases), array('backfill')) as $name) {
		pg_assert_same(array(false, true), $result[$name] ?? $result, $name . ': nothing due, then one row');
	}
}

function test_workspace_part_job_and_the_module_in_either_order()
{
	$part = 'require_once PG_FUNCTIONS_DIR . "/includes/workspace/parts.php"; ws_part("job"); ';
	$module = 'require_once PG_FUNCTIONS_DIR . "/includes/workspace/bootstrap.php"; ';

	foreach (array('the part first' => $part . $module, 'the module first' => $module . $part, 'the part twice' => $part . $part . $module) as $name => $load) {
		$code = 'error_reporting(-1); ini_set("display_errors", "1"); define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . '); define("ECOMMERCE", true); require PG_FUNCTIONS_DIR . "/functions.php"; '
			. $load . 'echo json_encode(array(function_exists("ws_agent_wakes_due"), function_exists("ws_scheduled_run"), function_exists("ws_ai_schema_ready"), function_exists("ws_mail_send_orphans_run")));';
		$lines = array();
		exec(escapeshellarg(PHP_BINARY) . ' -d memory_limit=1G -r ' . escapeshellarg($code) . ' 2>&1', $lines);

		pg_assert_same('[true,true,true,true]', implode("\n", $lines), $name . ': nothing is declared twice or missing');
	}
}

// Shared code the later passes and the dispatched job reach. A function of
// the module that is there says nothing of the others, so each loads the
// module before it asks for one.
function test_workspace_part_job_later_code_loads_the_module_itself()
{
	$places = array(
		'includes/erp/alerts.php' => array('erp_quote_expiry_followups', 'erp_quote_followups_settle'),
		'includes/erp/notify.php' => array('erp_overdue_followups'),
		'includes/notifications.php' => array('pg_notification_ws_line_open'),
		'includes/push.php' => array('pg_push_queue_still_relevant', 'pg_push_queue_run'),
		'includes/fn/campaign_profile_switch.php' => array('pg_profile_flow_switch_tick'),
		'includes/fn/contact_list.php' => array('pg_contact_list_workspace_on'),
		'includes/fn/content_proposals.php' => array('pg_content_proposals_workspace'),
		'includes/fn/feedback_followup.php' => array('pg_feedback_workspace'),
		'includes/fn/support_forms.php' => array('pg_support_form_ready'),
		'includes/fn/support_requests.php' => array('pg_support_request_ready'),
		'includes/fn/system_status.php' => array('get_system_status_checks'),
		'includes/fn/user_write.php' => array('pg_user_ws_load'),
		'includes/fn/whatsapp_media.php' => array('pg_whatsapp_media_run'),
	);

	foreach ($places as $file => $functions) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		foreach ($functions as $function) {
			$at = strpos($source, 'function ' . $function . '(');
			$end = ($at === false) ? false : strpos($source, "\n}", $at);
			$body = ($end === false) ? '' : substr($source, $at, $end - $at);
			$load = strpos($body, '/workspace/bootstrap.php\');');

			pg_assert_true($load !== false, $function . '() in ' . $file . ' loads the module');

			// ws_mail_on() is in functions.php; the bell's row is judged, and
			// the module loaded, before its quiet hours are asked.
			if (preg_match("/function_exists\('ws_(?!mail_on')/", $body, $guard, PREG_OFFSET_CAPTURE)) {
				pg_assert_true($load < $guard[0][1], $function . '() asks for a function of the module after loading it');
			}
		}
	}
}

// Passes of the general job outside the Workspace: they read their due rows
// on every tick and load the module only for one.
function test_workspace_part_job_other_passes_read_their_rows_first()
{
	foreach (array(
		array('includes/fn/feedback_followup.php', 'pg_feedback_escalation_run', 'pg_feedback_escalation_query(', 'if (empty($rows) || !pg_feedback_workspace())'),
		array('includes/fn/whatsapp_media.php', 'pg_whatsapp_media_run', 'db_items(', '/workspace/bootstrap.php'),
	) as $case) {
		require_once PG_FUNCTIONS_DIR . '/' . $case[0];

		$body = (string) pg_test_function_source($case[1]);
		$rows = strpos($body, $case[2]);
		$empty = strpos($body, 'empty($rows)');
		$load = strpos($body, $case[3]);

		pg_assert_true(($rows !== false) && ($empty !== false) && ($load !== false), $case[1] . '() reads, asks and loads');
		pg_assert_true(($rows < $empty) && ($empty <= $load + strlen($case[3])), $case[1] . '() loads the module for a row alone');
	}

	pg_assert_false(strpos((string) pg_test_function_source('pg_whatsapp_media_ready'), 'bootstrap.php'), 'whether files can be fetched is asked without the module');
}

// "Load the module unless this function is there": with the part loaded, a
// function of the part would keep the module out.
function test_workspace_part_job_no_loader_is_kept_out_by_the_part()
{
	$own = array();

	foreach (ws_parts()['job']['files'] as $file) {
		preg_match_all('/^function (ws_[a-z0-9_]+)\(/m', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file . '.php'), $names);
		$own += array_flip($names[1]);
	}

	pg_assert_true(count($own) > 300, 'the part\'s functions are read');

	$found = array();
	$loaders = 0;
	$walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($walk as $path) {
		$path = (string) $path;

		if ((substr($path, -4) !== '.php') || (strpos($path, '/data/') !== false)) {
			continue;
		}

		preg_match_all("/!\s*function_exists\('(ws_[a-z0-9_]+)'\)[^{};]*\{\s*(?:\/\/[^\n]*\s*)*require_once\([^;]*workspace\/bootstrap\.php/", (string) file_get_contents($path), $guards);

		foreach ($guards[1] as $name) {
			$loaders++;

			if (isset($own[$name])) {
				$found[] = basename($path) . ': ' . $name;
			}
		}
	}

	pg_assert_true($loaders > 0, 'such loaders are found');
	pg_assert_same(array(), $found, 'ask for a function the part "job" does not hold, or load the module without asking');
}
