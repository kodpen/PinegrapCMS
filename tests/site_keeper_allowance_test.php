<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the Site keeper may spend and what stops it
 * (includes/workspace/site_keeper_allowance.php): its share of the day, a
 * run's ceiling, the one mail a day, its tokens on nobody's name, the pause
 * after three failed runs, and a stop read before each tool call and write.
 * The files are the real ones over tables in SQLite; the mail server and the
 * assistant are stand-ins.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');
require_once(__DIR__ . '/helpers/php_run.php');

/**
 * Runs $script with a keeper allowed by a person. job() adds a job and its
 * request, turn() asks what a job's next turn is told, $mails is what went
 * out, $noon a moment of the day.
 *
 * @param string $script fills $out
 * @param bool   $open   WS_SITE_KEEPER_OPEN
 * @return mixed $out, null where PHP cannot be started again
 */
function site_keeper_allowance_test_run($script, $open = true)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	$ran = pg_test_php_run('define("WS_SITE_KEEPER_OPEN", ' . ($open ? 'true' : 'false') . '); define("PG_TEST_RUNNER", 1); define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/../tests/helpers/sqlite.php"; require $pg_dir . "/../tests/helpers/function_text.php";' . "\n" . <<<'PHP'
define('WS_ASSIST_SECOND_MARK', '[second pair of eyes]');
foreach (array('URL_SCHEME' => 'https://', 'HOSTNAME_SETTING' => 'shop.example', 'PATH' => '/', 'SOFTWARE_DIRECTORY' => 'pinegrap', 'EMAIL_ADDRESS' => 'site@shop.example',
	'ORGANIZATION_NAME' => 'Shop', 'TIMEZONE' => 'Europe/Berlin') as $name => $value) { define($name, $value); }
date_default_timezone_set('Europe/Berlin');
$noon = mktime(12, 0, 0, 3, 10, 2026); $mails = array(); $config = array(); $quota = null; $licence = ''; $month = array(0, 0); $refusal = ''; $paused = array(); $told = array(); $delivered = array(); $changed = 0;
$state_file = tempnam(sys_get_temp_dir(), 'pgkeep');
register_shutdown_function(function () use ($state_file) { @unlink($state_file); });
$pdo = pg_test_sqlite();
$pdo->exec("CREATE TABLE ws_assist_jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, run_id INTEGER DEFAULT 0, flow_id INTEGER DEFAULT 1, node_id TEXT, actor_id INTEGER, assistant TEXT, mode TEXT, status TEXT, outcome TEXT, config TEXT, log TEXT, trial INTEGER, tokens_in INTEGER, tokens_out INTEGER, started_at INTEGER, finished_at INTEGER)");
$pdo->exec("CREATE TABLE ws_ai_requests (id INTEGER PRIMARY KEY AUTOINCREMENT, assist_job_id INTEGER, agent TEXT, status TEXT, requested_by INTEGER, note_text TEXT DEFAULT '', message_id INTEGER, mcp_task_note TEXT, tokens_in INTEGER, tokens_out INTEGER, created_at INTEGER)");
$pdo->exec("CREATE TABLE ws_assist_items (id INTEGER PRIMARY KEY AUTOINCREMENT, job_id INTEGER, record_type TEXT, record_id INTEGER, title TEXT, position INTEGER)");
$pdo->exec("CREATE TABLE ws_flow_runs (id INTEGER, start_key TEXT)");
$pdo->exec("CREATE TABLE ws_site_keeper_wakes (id INTEGER, job_id INTEGER, duty TEXT DEFAULT '', matter TEXT DEFAULT '', note TEXT DEFAULT '', outside INTEGER DEFAULT 0, chain INTEGER DEFAULT 0, due_at INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE ws_ai_changes (id INTEGER PRIMARY KEY AUTOINCREMENT, assist_job_id INTEGER)");
$pdo->exec("CREATE TABLE ws_site_keepers (id INTEGER, living INTEGER, state TEXT, assistant TEXT, permission TEXT, share INTEGER, report TEXT, allowed_by INTEGER, allowed_at INTEGER, created_by INTEGER, created_at INTEGER, updated_by INTEGER, updated_at INTEGER, ended_at INTEGER)");
$pdo->prepare("INSERT INTO ws_site_keepers VALUES (3, 1, 'set_up', 'ai', ?, 30, ?, 7, 1000, 7, 1000, 7, 1000, 0)")->execute(array(json_encode(array('v' => 1, 'allowed' => array('v' => 1, 'assistant' => 'ai', 'report_to' => array('out@else.example'), 'duties' => array()))), json_encode(array('to' => array('out@else.example'), 'whose' => array('out@else.example' => 0)))));
function lang($text) { return is_array($text) ? preg_replace_callback('/\{var:(\d)\}/', function ($m) use ($text) { return ((array) $text['vars'])[$m[1] - 1]; }, $text['string'] ?? '') : $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function e($text) { return str_replace("'", "''", (string) $text); }
function escape($text) { return e($text); }
function plain($sql) { return str_replace('USE INDEX (idx_status)', '', $sql); }
function db_items($sql) { return $GLOBALS['pdo']->query(plain($sql))->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { return $GLOBALS['pdo']->query(plain($sql))->fetchColumn(); }
function db_values($sql) { return array(); }
function ws_team_members() { return array(); }
function db_q($sql, $values = array()) { return $GLOBALS['pdo']->prepare($sql)->execute($values); }
function pg_schema_has() { return true; }
function pg_format_number($number, $places = 2) { return number_format($number, $places, ',', '.'); }
function &pg_config_texts_kept() { static $kept = array(); return $kept; }
function pg_config_text($name) { return $GLOBALS['config'][$name] ?? ''; }
function pg_config_text_save($name, $value) { $GLOBALS['config'][$name] = $value; return true; }
function pg_config_text_claim($name, $was, $value) { if (pg_config_text($name) !== $was) { return false; } $GLOBALS['config'][$name] = $value; return true; }
// Person 7 asked for run 61 ("Run now") and, with an order, for those from 70 on.
function ws_flow_run($id) { return array('context' => ((int) $id >= 70) ? '{"by_hand":7,"told":"Look at the prices"}' : (((int) $id === 61) ? '{"by_hand":7}' : '{}')); }
function ws_flow_run_context($run) { return (array) json_decode($run['context'], true); }
function pg_code_version() { return '1.0'; }
function pg_extract_archive_claim($parent) { return null; }
function pg_extract_archive_claimed($claim, $key, $now) { return false; }
function pg_staff_lang($build) { return $build(); }
function pg_site_lang($build) { return $build(); }
function pg_guest_page_html_attrs() { return ''; }
function pg_email_one_spelling($address) { return $address; }
function pg_email_address_sql($column, $address) { return $address; }
function pg_user_enabled_sql() { return ''; }
function pg_hosted() { return false; }
function pg_base_move_sale_url() { return ''; }
function create_notification() { return 1; }
function log_activity() {}
function email($mail) { $GLOBALS['mails'][] = $mail['subject']; return true; }
function ws_scheduled_draft_int($value) { return is_numeric($value) ? (int) $value : 0; }
function ws_scheduled_draft_line($text) { return $text; }
function ws_scheduled_draft_addresses($list) { return array_values(array_filter((array) $list, 'is_string')); }
function ws_ai_tokens_ready() { return true; }
function ws_ai_license_problem() { return $GLOBALS['licence']; }
// The site's one assistant beside the model 4 is Pinegrap AI.
function ws_ai_config() { return array('enabled' => true, 'app_id' => 5, 'license_set' => true); }
function ws_agent_face() { return array('avatar' => ''); }
function ws_agent_assistants() { return array('model:4' => array('key' => 'model:4'), 'model:5' => array('key' => 'model:5')); }
function ws_model_test_passed() { return true; }
function waf_table_has_column() { return true; }
function ws_ai_schema_ready() { return true; }
function ws_claude_schema_ready() { return true; }
function ws_claude_config() { return array('enabled' => false, 'app_id' => 0); }
function ws_agent_token_limit() { return $GLOBALS['month'][0]; }
function ws_agent_month_tokens() { return $GLOBALS['month'][1]; }
function ws_agent_token_refusal() { return $GLOBALS['refusal']; }
function ws_model_agent_row($id) { return ($id === 4) ? array('id' => 4) : null; }
function ws_ai_quota_refresh() { $GLOBALS['asked']++; if ($GLOBALS['gateway']) { pg_ai_quota_kept($GLOBALS['gateway'] + pg_ai_quota()); } }
$asked = 0; $gateway = null;
function ws_flow($id) { return array('id' => $id, 'name' => 'Watch', 'owner_id' => PG_SITE_KEEPER_ID); }
function ws_flow_run_graph($run) { return array('nodes' => array(array('kind' => 'assist', 'id' => 'd_' . $run['key']))); }
function ws_flow_pause_write($flow, $by) { $GLOBALS['paused'][] = $flow['id']; return true; }
function ws_flow_start_missed($flow, $graph, $text) { $GLOBALS['told'][] = $text; return 1; }
function ws_assist_job($id) { return db_item("SELECT * FROM ws_assist_jobs WHERE id = " . (int) $id); }
function ws_assist_second_is($row) { return strpos((string) ($row['note_text'] ?? ''), WS_ASSIST_SECOND_MARK) === 0; }
function ws_keeper_job_duty($job) { return $GLOBALS['duty'] ?? array(); }
function ws_assist_second_ids($note) { return ws_assist_second_is(array('note_text' => $note)) ? array_map('intval', array_slice(explode('#', $note), 1)) : null; }
function ws_assist_log($id, $kind, $values = array()) { db_q("UPDATE ws_assist_jobs SET log = log || ? WHERE id = ?", array(json_encode(array('kind' => $kind, 'values' => $values)) . "\n", $id)); }
function ws_assist_log_lines($text) { return array_values(array_filter(array_map(function ($line) { return json_decode($line, true); }, explode("\n", $text)), 'is_array')); }
function ws_ai_new_agreed($row, $state) { return array('proposals' => $state['proposals']); }
function ws_ai_deliver($row, $said, $proposals) { $GLOBALS['delivered'][] = array($said, count($proposals['changes'] ?? array())); return array('ok' => true); }
function ws_assist_job_settings() { return array('areas' => array('page' => 'apply', 'post' => 'propose')); }
function ws_assist_area_level($areas, $type) { return $areas[$type]; }
function ws_assist_gate($job, $type) { return ws_site_keeper_acts(ws_site_keeper()) ? ws_assist_area_level(ws_assist_job_settings()['areas'], $type) : 'off'; }
function ws_assist_change_fields() { return array(); }
function ws_assist_cut_once() { return false; }
function ws_assist_finishing() { return null; }
function ws_assist_pn_held_why() { return ''; }
function ws_change_apply() { $GLOBALS['changed']++; return array('ok' => true); }
require $pg_dir . '/includes/fn/quiet_hours.php';
eval(str_replace("PG_FUNCTIONS_DIR . '/data/temp/ops_alerts_state.json'", '$GLOBALS["state_file"]', substr((string) file_get_contents($pg_dir . '/includes/fn/ops_alerts.php'), 5)));
require $pg_dir . '/includes/fn/ai_quota.php';
require $pg_dir . '/includes/workspace/site_keeper_allowance.php';
eval(implode("\n", array(pg_test_function_text('includes/workspace/assist_jobs.php', 'ws_assist_turn_verdict'), pg_test_function_text('includes/workspace/assist_jobs.php', 'ws_assist_tokens_spent'),
	str_replace(array("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_new_records.php');", "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');"), '', pg_test_function_text('includes/workspace/assist_jobs.php', 'ws_assist_turn_ends')),
	str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_waiting.php');", '', pg_test_function_text('includes/workspace/assist_jobs.php', 'ws_assist_apply_at_once')), pg_test_function_text('includes/workspace/site_keeper_apply.php', 'ws_keeper_stop_holds'), str_replace(array("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');", "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_rehearsal.php');"), '', pg_test_function_text('includes/workspace/assist_jobs.php', 'ws_assist_tool_run')),
	pg_test_function_text('includes/workspace/site_keeper_gate.php', 'ws_keeper_job_is'), pg_test_function_text('includes/workspace/site_keeper_gate.php', 'ws_keeper_call_refused'),
	pg_test_function_text('includes/workspace/assist_card.php', 'ws_assist_card_stop_reason'))));
function quota($limit, $used, $resets) { pg_ai_quota_kept(array('enabled' => true, 'limit' => $limit, 'used' => $used, 'resets_at' => $resets, 'checked' => $GLOBALS['noon'])); }
function graph($tokens = 0) { return array('nodes' => array(array('kind' => 'schedule', 'config' => array()), array('kind' => 'assist', 'config' => array('tokens' => array('kind' => 'number', 'value' => $tokens))))); }
function job($at, $tokens, $set = array(), $request = array()) {
	$row = $set + array('node_id' => 'd_a', 'actor_id' => PG_SITE_KEEPER_ID, 'assistant' => 'ai', 'mode' => 'single', 'status' => 'running', 'config' => '{}', 'log' => '', 'trial' => 0, 'tokens_in' => 0, 'tokens_out' => 0, 'started_at' => $at, 'finished_at' => 0);
	db_q('INSERT INTO ws_assist_jobs (' . implode(',', array_keys($row)) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')', array_values($row));
	$id = (int) $GLOBALS['pdo']->lastInsertId();
	$row = $request + array('assist_job_id' => $id, 'agent' => $row['assistant'], 'status' => 'running', 'requested_by' => $row['actor_id'], 'message_id' => 0, 'mcp_task_note' => '', 'tokens_in' => $tokens - 1, 'tokens_out' => 1, 'created_at' => $at);
	db_q('INSERT INTO ws_ai_requests (' . implode(',', array_keys($row)) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')', array_values($row));
	return $id;
}
function keeper($set) { foreach ($set as $name => $value) { db_q("UPDATE ws_site_keepers SET " . $name . " = ?", array($value)); } return ws_site_keeper(); }
$admin = array('id' => 7, 'role' => 0, 'member' => true);
$out = array();
PHP
		. "\n" . $script . "\n" . 'echo json_encode($out);');

	if ($ran !== null) {
		pg_assert_false(is_array($ran) && isset($ran['error']), substr((string) ($ran['error'] ?? ''), 0, 900));
	}

	return $ran;
}

function test_site_keeper_allowance_share_is_taken_from_a_number()
{
	$quota = array('enabled' => true, 'limit' => 5000);

	pg_assert_same(array('tokens' => 5000, 'from' => 'licence'), ws_keeper_day_base('ai', $quota, null, 0, 900));
	pg_assert_same(array('tokens' => 900, 'from' => 'setting'), ws_keeper_day_base('ai', array('limit' => 0) + $quota, null, 0, 900), 'no daily limit');
	pg_assert_same(array('tokens' => 0, 'from' => 'unread'), ws_keeper_day_base('ai', null, null, 0, 900), 'nothing known is not without a limit');
	pg_assert_same(array('tokens' => 0, 'from' => 'unread'), ws_keeper_day_base('ai', array('enabled' => false) + $quota, null, 0, 900));
	pg_assert_same(array('tokens' => 0, 'from' => 'unread'), ws_keeper_day_base('model:4', $quota, null, 0, 900), 'the assistant is gone');
	pg_assert_same(array('tokens' => 100, 'from' => 'month'), ws_keeper_day_base('model:4', $quota, 3000, 0, 900), 'its own key, not the licence');
	pg_assert_same(array('tokens' => 40, 'from' => 'month'), ws_keeper_day_base('model:4', null, 3000, 2960, 900), 'less is left than the day\'s part');
	pg_assert_same(array('tokens' => 0, 'from' => 'month'), ws_keeper_day_base('model:4', null, 3000, 3200, 900));
	pg_assert_same(array('tokens' => 900, 'from' => 'setting'), ws_keeper_day_base('model:4', $quota, 0, 0, 900));
}

function test_site_keeper_allowance_ceiling_is_tied_to_the_duty()
{
	pg_assert_same(150000, ws_keeper_run_ceiling(50000, 400000), 'three times the estimate');
	pg_assert_same(100000, ws_keeper_run_ceiling(50000, 100000), 'at most the setting');
	pg_assert_same(150000, ws_keeper_run_ceiling(150000, 100000), 'never below the estimate');
	pg_assert_same(100000, ws_keeper_run_ceiling(0, 100000), 'no estimate');
	pg_assert_same(array(135000, 135000), array(ws_keeper_run_ceiling(2000, 400000), ws_keeper_run_ceiling(20000, 400000)), 'a duty allowed with a low figure gets through as well');
	pg_assert_same(60000, ws_keeper_run_ceiling(2000, 60000), 'and keeps to the setting');
	pg_assert_same(array('day_tokens' => 1000000, 'run_tokens' => 300000), ws_keeper_allowance_settings(null));
	pg_assert_same(array('day_tokens' => 1000000, 'run_tokens' => 100000), ws_keeper_allowance_settings(array('run_tokens' => 100000)), 'a site\'s own figure stands');
	pg_assert_same(array('day_tokens' => 10000, 'run_tokens' => 10000000), ws_keeper_allowance_settings(array('day_tokens' => 1, 'run_tokens' => '99999999999')));
}

// An article read, written and looked at a second time takes more than its
// estimate: with the settings as they come, the write after it still goes.
function test_site_keeper_allowance_an_article_past_its_estimate_is_written()
{
	$out = site_keeper_allowance_test_run('
		$stop = function ($tokens) { return ws_keeper_job_stop(ws_assist_job(job(time(), $tokens, array("config" => json_encode(array("token_budget" => 112000))))), 1, time()); };
		foreach (array(114054, 203183, 299999, 300000) as $tokens) { $pdo->exec("DELETE FROM ws_ai_requests"); quota(0, 0, time() + 90000); $out[] = $stop($tokens); }
		$pdo->exec("DELETE FROM ws_ai_requests"); $config[WS_KEEPER_ALLOWANCE_ROW] = json_encode(array("run_tokens" => 100000)); $out[] = $stop(114054);');

	if ($out !== null) {
		pg_assert_same(array('', '', '', 'ceiling', 'ceiling'), $out, 'the last one is a site that set its own 100,000');
	}
}

function test_site_keeper_allowance_says_its_day_and_what_is_left_for_people()
{
	pg_assert_same('', ws_keeper_day_said(array('from' => 'licence', 'day' => 300000), 'ai'));
	pg_assert_contains('a day.', ws_keeper_day_said(array('from' => 'setting', 'day' => 300000), 'ai'));
	pg_assert_contains('on your own key.', ws_keeper_day_said(array('from' => 'month', 'day' => 300000), 'model:4'));
	pg_assert_same(array(20, ''), array(ws_keeper_people_left(30, 50)['percent'], ws_keeper_people_left(30, 50)['tone']));
	pg_assert_same(array(0, 'warning'), array(ws_keeper_people_left(60, 50)['percent'], ws_keeper_people_left(60, 50)['tone']));
}

// Its own requests alone, of its assistant and of the site's day; what a
// person asked, on its card too, and the flows' work change nothing.
function test_site_keeper_allowance_counts_its_own_requests_of_the_day()
{
	$out = site_keeper_allowance_test_run('
		quota(1000, 0, $noon + 90000); $night = mktime(0, 0, 0, 3, 10, 2026);
		job($noon, 100); job($night, 20); job($night - 1, 5000); job($noon, 5000, array("actor_id" => 7)); job($noon, 5000, array("assistant" => "model:4"));
		job($noon, 5000, array(), array("assist_job_id" => 0, "requested_by" => 7)); job($noon, 5000, array(), array("message_id" => 12, "requested_by" => 7));
		$pick = function ($at) { return array_intersect_key(ws_keeper_allowance(ws_site_keeper(), $at), array_flip(array("base", "day", "used", "left", "spent"))); };
		$out["ai"] = $pick($noon); $out["turned"] = $pick($night + 86400);
		keeper(array("assistant" => "model:4")); $month = array(30000, 0);
		$out["key"] = $pick($noon);');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('base' => 1000, 'day' => 300, 'used' => 120, 'left' => 180, 'spent' => false), $out['ai']);
	pg_assert_same(array(0, false), array($out['turned']['used'], $out['turned']['spent']));
	pg_assert_same(array('base' => 1000, 'day' => 300, 'used' => 5000, 'left' => 0, 'spent' => true), $out['key']);
}

// An assistant whose test holds no more starts nothing, and one mail says so;
// it is asked before the licence and the share.
function test_site_keeper_allowance_starts_no_duty_with_an_untested_assistant()
{
	$out = site_keeper_allowance_test_run('
		quota(1000, 0, $noon + 5 * 86400); $licence = "gone";
		$ask = function ($at) { return array(ws_keeper_start_waits(graph(), $at), count($GLOBALS["mails"])); };
		keeper(array("assistant" => "agent:9"));
		$out[] = $ask($noon); $out[] = $ask($noon + 60);
		keeper(array("assistant" => "ai")); $licence = "";
		$out[] = $ask($noon + 120); $out[] = $mails[0];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array('Choose an assistant of this site.', 1), array('Choose an assistant of this site.', 1), array('', 1),
		'Shop: Its assistant has not passed its test, or its model changed since, so no duty starts'), $out);
}

// What an application agent uses is not seen here: the setting is its day and
// each of its runs counts as the duty's estimate.
function test_site_keeper_allowance_counts_an_agents_runs_by_the_estimate()
{
	$out = site_keeper_allowance_test_run('
		function ws_assist_agent_row($assistant) { return ($assistant === "agent:4") ? array("id" => 4) : null; }
		$as = array("assistant" => "agent:4"); $night = mktime(0, 0, 0, 3, 10, 2026);
		job($noon, 1, $as + array("config" => json_encode(array("token_budget" => 7000)))); job($noon, 1, $as); job($night - 1, 1, $as); job($noon, 1, $as + array("trial" => 1)); job($noon, 9, array("assistant" => "agent:5"));
		keeper($as); $day = ws_keeper_allowance(ws_site_keeper(), $noon);
		$out["day"] = array($day["from"], $day["day"], $day["used"]); $out["said"] = ws_keeper_day_said($day, "agent:4");
		job($noon, 500, array("trial" => 1) + $as, array("agent" => "ai", "note_text" => WS_ASSIST_SECOND_MARK . " 9")); $out["checked"] = ws_keeper_spent("agent:4", $night) - $day["used"];
		keeper(array("assistant" => "agent:9")); $out["gone"] = ws_keeper_allowance(ws_site_keeper(), $noon)["from"];');

	if ($out === null) {
		return;
	}

	pg_assert_same(500, $out['checked'], 'the second check of its changes runs on the site\'s own assistant and is counted');
		pg_assert_same(array('setting', 300000, 52000), $out['day']);
	pg_assert_contains('cannot count what the agent uses', $out['said']);
	pg_assert_same('unread', $out['gone'], 'an agent that is gone starts nothing');
}

// No duty begins with less left than its own figure; a smaller one still
// does. One mail a day says so, and the next day it goes on.
function test_site_keeper_allowance_waits_until_the_day_turns()
{
	$out = site_keeper_allowance_test_run('
		quota(1000, 0, $noon + 5 * 86400); $night = mktime(0, 0, 0, 3, 11, 2026);
		$ask = function ($at, $tokens = 150) { return array(ws_keeper_start_waits(graph($tokens), $at), count($GLOBALS["mails"])); };
		$out[] = $ask($noon); job($noon, 200);
		$out[] = $ask($noon); $out[] = $ask($noon + 50); $out[] = $ask($noon + 50, 100);
		$out[] = $ask($night); job($night + 50, 300);
		$out[] = $ask($night + 60); $out[] = $ask($night + 70);
		$out[] = $mails[0];');

	if ($out === null) {
		return;
	}

	$said = 'Too little is left of the Site keeper\'s share of the day for this duty. It goes on when the day turns.';
	pg_assert_same(array(array('', 0), array($said, 1), array($said, 1), array('', 1), array('', 1), array($said, 2), array($said, 2),
		'Shop: Too little is left of its share of the day\'s tokens, so a duty waits until the day turns'), $out);
}

// A person's run goes on when the keeper's share ends; its own ceiling and a
// pause cut it as any other.
function test_site_keeper_allowance_a_persons_run_goes_past_the_share()
{
	$out = site_keeper_allowance_test_run('
		quota(1000, 0, time() + 90000); job(time(), 400);
		$stop = function ($run, $tokens) { return ws_keeper_job_stop(ws_assist_job(job(time(), $tokens, array("run_id" => $run), ($run === 61) ? array("mcp_task_note" => "person:7") : array())), 0, time()); };
		$out[] = array($stop(61, 10), $stop(62, 10), $stop(61, 900000));
		keeper(array("state" => "paused")); $out[] = $stop(61, 10);');

	if ($out !== null) {
		pg_assert_same(array(array('', 'share', 'ceiling'), 'paused'), $out);
	}
}

// What a person asks for is not held by the keeper's share and does not count
// on it; the licence's own day holds it, and they read why without a mail.
function test_site_keeper_allowance_leaves_a_persons_run_to_them()
{
	$out = site_keeper_allowance_test_run('
		quota(1000, 0, $noon + 5 * 86400); job($noon, 200); job($noon, 700, array(), array("mcp_task_note" => "person:7"));
		$out[] = ws_keeper_allowance(ws_site_keeper(), $noon)["used"];
		$out[] = array(ws_keeper_start_waits(graph(150), $noon) === "", ws_keeper_start_waits(graph(150), $noon, true)); $mails = array();
		quota(1000, 1000, $noon + 5 * 86400); $out[] = array(ws_keeper_start_waits(graph(150), $noon, true), count($mails));');

	if ($out !== null) {
		pg_assert_same(array(200, array(false, ''), array('The assistant\'s allowance is used up, so the Site keeper starts no duty.', 0)), $out);
	}
}

function test_site_keeper_allowance_names_what_stands_first_in_the_way()
{
	$out = site_keeper_allowance_test_run('
		quota(1000, 1000, $noon + 3600); job($noon, 300);
		$ask = function ($at) { $GLOBALS["mails"] = array(); ws_keeper_start_waits(graph(), $at); return array(ws_keeper_start_code(ws_site_keeper(), ws_keeper_allowance(ws_site_keeper(), $at), 0, $at), count($GLOBALS["mails"])); };
		$licence = "expired"; $out[] = $ask($noon); $out[] = $ask($noon + 50); $licence = "";
		$out[] = $ask($noon); $out[] = $ask($noon + 3600); $out[] = $asked;
		$gateway = array("used" => 0, "resets_at" => $noon + 90000); $out[] = $ask($noon + 3600);
		keeper(array("assistant" => "model:4")); $out[] = $ask($noon);
		$refusal = "used up"; $out[] = $ask($noon); keeper(array("assistant" => "model:5")); $out[] = $ask($noon + 86400);');

	if ($out !== null) {
		pg_assert_same(array(array('licence_ended', 1), array('licence_ended', 0), array('allowance_spent', 1), array('allowance_unread', 1), 1,
			array('share_spent', 1), array('', 0), array('allowance_spent', 0), array('allowance_unread', 1)), $out);
	}
}

// A duty whose figure is the most one run may spend begins on a free day.
function test_site_keeper_allowance_starts_a_duty_of_the_highest_figure()
{
	$out = site_keeper_allowance_test_run('
		quota(1000000, 0, $noon + 3600); keeper(array("share" => 30));
		$ask = function ($estimate) use ($noon) { $allowance = ws_keeper_allowance(ws_site_keeper(), $noon); return ws_keeper_start_code(ws_site_keeper(), $allowance, $estimate, $noon); };
		$out = array($ask(WS_KEEPER_RUN_TOKENS), $ask(WS_KEEPER_RUN_TOKENS + 1)); job($noon, 1); $out[] = $ask(WS_KEEPER_RUN_TOKENS);');

	if ($out !== null) {
		pg_assert_same(array('', 'share_spent', 'share_spent'), $out);
	}
}

// The licence's extra allowance for the keeper: its share is made larger by
// it, and a day everybody has spent stops it only when that is gone too.
function test_site_keeper_allowance_with_the_licences_extra()
{
	$out = site_keeper_allowance_test_run('
		$ask = function ($extra, $used = 1000, $estimate = 0) use ($noon) {
			pg_ai_quota_kept(array("enabled" => true, "limit" => 1000, "used" => $used, "resets_at" => $noon + 3600, "checked" => $noon) + ($extra ? array("site_keeper" => array("extra_tokens" => $extra[0], "extra_used" => $extra[1])) : array()));
			$allowance = ws_keeper_allowance(ws_site_keeper(), $noon);
			return array($allowance["day"], ws_keeper_start_code(ws_site_keeper(), $allowance, $estimate, $noon));
		};
		$out = array($ask(null, 5), $ask(null), $ask(array(500, 0)), $ask(array(500, 499)), $ask(array(500, 500)), $ask(array(500, 500), 5), $ask(array(500, 400), 1000, 200));
		keeper(array("assistant" => "model:4")); $out[] = $ask(array(500, 0))[0] === $ask(null)[0];');

	if ($out !== null) {
		pg_assert_same(array(array(300, ''), array(300, 'allowance_spent'), array(800, ''), array(800, ''), array(800, 'allowance_spent'), array(800, ''), array(800, 'allowance_spent'), true), $out);
	}
}

// A run past its ceiling writes where it stands and ends with the proposals
// it has; the next wake reads the line. A person's job beside it goes on.
function test_site_keeper_allowance_run_ends_at_its_ceiling()
{
	$out = site_keeper_allowance_test_run('
		quota(1500000, 0, time() + 90000);
		$state = array("proposals" => array("changes" => array(1, 2)));
		$ends = function ($id, $steps = 2) use ($state) { return ws_assist_turn_ends(array("assist_job_id" => $id, "message_id" => 0), $state, $steps, 12); };
		$set = array("config" => json_encode(array("token_budget" => 20000)));
		$out["under"] = $ends(job(time(), 134999, $set));
		$id = job(time(), 135000, $set + array("finished_at" => 5));
		foreach (array(array("page", 4, "Home"), array("page", 9, "About")) as $n => $item) { db_q("INSERT INTO ws_assist_items (job_id, record_type, record_id, title, position) VALUES (?, ?, ?, ?, ?)", array_merge(array($id), $item, array($n))); }
		$out["over"] = $ends($id); $out["said"] = $delivered; $out["stood"] = array("ended_at" => (int) ws_assist_job($id)["finished_at"]) + ws_keeper_job_cut($id);
		$out["person"] = array($ends(job(time(), 60000, array("actor_id" => 7) + $set)), $ends(job(time(), 900000, array("actor_id" => 7))));
		$delivered = array(); $id = job(time(), 10, $set); $out["turns"] = array($ends($id, 11), $delivered, ws_keeper_job_cut($id)); $out["turns"][] = ws_keeper_cut_said($out["turns"][2]);
		$id = job(time(), 10, array("actor_id" => 7) + $set); $ends($id, 11); $out["turns"][] = ws_keeper_job_cut($id);
		job(time(), 200000); $id = job(time(), 10, $set); $delivered = array();
		$out["share"] = array($ends($id, 0), $delivered, ws_assist_log_lines(ws_assist_job($id)["log"])[0]["values"]["why"]);
');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(false, true), array($out['under'], $out['over']));
	pg_assert_same(array(array('It stopped at its ceiling of 135.000 tokens; it had spent 135.000. Records it had opened: 2, the last one “About”. Changes it proposed: 2.', 2)), $out['said']);
	pg_assert_same(array('ended_at' => 5, 'why' => 'ceiling', 'ceiling' => 135000, 'spent' => 135000, 'looked' => 2, 'changes' => 2, 'at' => 'page:9', 'title' => 'About'), $out['stood']);
	pg_assert_same(array(true, false), $out['person'], 'a person\'s box keeps its own budget, and none is none');
	pg_assert_same(array(true, array(array('The Site keeper used its share of the day\'s tokens. It had opened no record yet.', 2)), 'share'), $out['share']);
	$stood = array('why' => 'steps', 'ceiling' => 12, 'looked' => 0, 'changes' => 2, 'at' => '', 'title' => '');
	pg_assert_same(array(false, array(), $stood, 'It stopped at its ceiling of 12 turns. It had opened no record yet.', array('why' => 'steps')), $out['turns'], 'at its last turn it still writes its answer, and its record keeps where it stood; a person\'s job as before');
}

// The check asks while a question and a run fit in what is left, so only the
// writer comes to the ceiling, and it goes past it by no more than one call.
function test_site_keeper_allowance_a_run_goes_past_its_ceiling_by_one_call()
{
	$out = site_keeper_allowance_test_run('
		foreach (array("news_read", "news_check", "research_check") as $file) { require_once($pg_dir . "/includes/workspace/site_keeper_" . $file . ".php"); }
		defined("WS_AI_STALE") || define("WS_AI_STALE", 900);
		quota(1000000, 0, time() + 90000);
		$day = ws_keeper_allowance(ws_site_keeper(), time());
		$out["the whole share"] = array($day["day"], ws_keeper_start_code(ws_site_keeper(), $day, 300000, time()));
		$id = job(time(), 2, array("config" => json_encode(array("token_budget" => 300000))));
		$spend = function ($tokens) use ($id) { db_q("UPDATE ws_ai_requests SET tokens_in = tokens_in + ? WHERE assist_job_id = ?", array($tokens, $id)); };
		$left = function () use ($id) { return ws_keeper_run_left(ws_assist_job($id), time()); };
		$asked = 0;
		while (ws_keeper_news_check_room(0, $left())) { $spend(13000); $asked++; }
		$out["the check"] = array($asked, $left());
		$turns = 0;
		while (ws_keeper_job_stop(ws_assist_job($id), 0, time()) === "") { $spend(20000); $turns++; }
		$out["the writer"] = array($turns, $left());');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(300000, ''), $out['the whole share']);
	pg_assert_same(array(19, 52998), $out['the check'], 'it stops with a whole run left');
	pg_assert_same(array(3, -7002), $out['the writer'], 'the call under way is the one that crosses');
}

// The answer itself may be what crosses the ceiling: such a run ended by
// itself. What it left unwritten waits, and no line says that it was cut.
function test_site_keeper_allowance_an_answer_that_crosses_the_ceiling_ends_the_run()
{
	$out = site_keeper_allowance_test_run('
		quota(10000000, 0, time() + 90000);
		$ask = function ($why, $request, $extra = "") {
			$id = job(time(), WS_KEEPER_RUN_TIMES * WS_KEEPER_DUTY_TOKENS, array("config" => json_encode(array("token_budget" => 20000))) + $why);
			db_q("UPDATE ws_ai_requests SET message_id = 0, status = ? WHERE assist_job_id = ?", array($request, $id));
			if ($extra !== "") { db_q("INSERT INTO ws_ai_requests (assist_job_id, status, note_text, message_id, requested_by, tokens_in, tokens_out) VALUES (?, ?, ?, 0, 1, 0, 0)", array($id, ($extra === "again") ? "running" : "answered", ($extra === "again") ? "" : WS_ASSIST_SECOND_MARK)); }
			return array(ws_keeper_job_stop(ws_assist_job($id), 0, time()), count(ws_assist_log_lines((string) ws_assist_job($id)["log"])));
		};
		$out["answered"] = $ask(array(), "answered");
		$out["at work"] = $ask(array(), "running");
		$out["a list"] = $ask(array("mode" => "list"), "answered");
		$out["asked again"] = $ask(array(), "answered", "again");
		$out["only the second check"] = $ask(array(), "running", "second");
		quota(100000, 0, time() + 90000);
		$out["paused"] = (keeper(array("state" => "paused")) === 0) ?: $ask(array(), "answered");');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('ceiling', 0), $out['answered'], 'it is told to write no more, and was not cut');
	pg_assert_same(array('ceiling', 1), $out['at work']);
	pg_assert_same(array('ceiling', 1), $out['a list'], 'a list has records left');
	pg_assert_same(array('ceiling', 1), $out['asked again']);
	pg_assert_same(array('ceiling', 1), $out['only the second check']);
	pg_assert_same(array('paused', 1), $out['paused'], 'a pause is told either way');
}

function test_site_keeper_allowance_only_its_own_ceiling_is_a_failure()
{
	pg_assert_same(true, ws_keeper_run_failed('failed', '', 9));
	pg_assert_same(false, ws_keeper_run_failed('done', '', 9));
	pg_assert_same(true, ws_keeper_run_failed('failed', '', 0), 'it failed before it had a job');
	pg_assert_same(null, ws_keeper_run_failed('done', '', 0), 'the job before still held the box');

	foreach (array('share', 'tokens', 'paused', 'person') as $why) {
		pg_assert_same(null, ws_keeper_run_failed('done', $why, 9), $why);
		pg_assert_same(null, ws_keeper_run_failed('failed', $why, 9), $why);
	}
}

// A duty that tells at once tells of its failed run too, once a day a kind;
// the third in a row goes as the pause alone, and another duty is silent.
function test_site_keeper_allowance_tells_a_failed_run_at_once()
{
	$out = site_keeper_allowance_test_run('
		require $pg_dir . "/../tests/helpers/keeper_plan_run.php";
		$duty = function ($key, $report) { return array("key" => $key, "name" => "Duty " . $key, "text" => "x", "can" => true, "report" => $report); };
		keeper(array("permission" => json_encode(array("v" => 1, "allowed" => array("v" => 1, "report_to" => array("out@else.example"), "duties" => array($duty("a", "at_once"), $duty("b", "summary")))))));
		$run = function ($key, $state, $kind, $log = "") use ($noon) { static $id = 0; $id++; $GLOBALS["mails"] = array();
			job($noon, 10, array("run_id" => $id, "config" => json_encode(array("failed_by" => $kind)), "log" => $log));
			ws_keeper_run_ended(array("id" => $id, "flow_id" => 1, "key" => $key), $state, $noon); return $GLOBALS["mails"]; };
		$out = array($run("a", "failed", "right"), $run("a", "failed", "right"), $run("a", "failed", "right"), $run("b", "failed", "right"));
		ws_keeper_stops_change(3, function () { return array("failed" => array(), "paused" => array(), "by" => array()); });
		$cut = json_encode(array("kind" => "stopped", "values" => array("why" => "ceiling", "looked" => 0))) . "\n";
		$out[] = $run("a", "done", "", $cut); $out[] = $run("a", "done", "", $cut);');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(1, 0, 1, 0, 0, 1), array_map('count', $out), json_encode($out));
	pg_assert_contains('The duty could not finish: A record or a permission the job needs is not open to it.', $out[0][0]);
	pg_assert_contains('A duty failed three times in a row', $out[2][0]);
	pg_assert_contains('The job reached a limit.', $out[5][0], 'cut twice and no further than before');
}

// The third failure in a row pauses that duty alone, told once; one that
// went well begins the count anew, and a wait changes nothing.
function test_site_keeper_allowance_pauses_a_failing_duty()
{
	$out = site_keeper_allowance_test_run('
		$run = function ($key, $state, $why = "") use ($noon) { static $id = 0; $id++;
			job($noon, 10, array("run_id" => $id, "log" => ($why === "") ? "" : json_encode(array("kind" => "stopped", "values" => array("why" => $why, "looked" => 0))) . "\n"));
			ws_keeper_run_ended(array("id" => $id, "flow_id" => ($key === "a") ? 1 : 2, "key" => $key), $state, $noon); return count($GLOBALS["paused"]); };
		$out["first"] = array($run("a", "failed"), $run("a", "failed"), $run("a", "done"), $run("b", "failed"), $run("a", "failed", "ceiling"), $run("a", "done", "ceiling"), $run("a", "done", "share"), $run("a", "failed", "tokens"));
		keeper(array("state" => "paused")); $out["halted"] = $run("a", "failed"); keeper(array("state" => "set_up"));
		$out["third"] = $run("a", "failed"); $out["again"] = $run("a", "failed");
		$out["paused"] = $paused; $out["told"] = $told; $out["mails"] = $mails; $out["marks"] = ws_keeper_stops(3)["stops"]; $out["other"] = ws_keeper_stops(4)["stops"];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(0, 0, 0, 0, 0, 0, 0, 0), $out['first']);
	pg_assert_same(array(0, 1, 1), array($out['halted'], $out['third'], $out['again']));
	pg_assert_same(array(1), $out['paused']);
	pg_assert_same(array('The Site keeper\'s duty “Watch” failed 3 times in a row and is paused. The other duties go on.'), $out['told']);
	pg_assert_same(1, count($out['mails']));
	pg_assert_same(1, $out['marks']['failed']['b']);
	pg_assert_same(array('a'), array_keys($out['marks']['paused']));
	pg_assert_same(array('failed' => array(), 'paused' => array(), 'by' => array(), 'undone' => array()), $out['other']);
	pg_assert_same(array(), $out['marks']['by'], 'no person paused it');
}

// An order a person wrote neither adds to the duty's failures nor ends their
// row, nor does a wake its run set; "Run now" does the duty's own work and counts as its own wake does.
function test_site_keeper_allowance_an_order_is_no_run_of_the_duty()
{
	$out = site_keeper_allowance_test_run('
		$run = function ($id, $state) use ($noon) { job($noon, 10, array("run_id" => $id));
			ws_keeper_run_ended(array("id" => $id, "flow_id" => 1, "key" => "a"), $state, $noon); return ws_keeper_stops(3)["stops"]["failed"]["a"] ?? 0; };
		$out["orders"] = array($run(70, "failed"), $run(71, "failed"), $run(72, "failed"), count($paused));
		$out["between"] = array($run(1, "failed"), $run(2, "failed"), $run(73, "done"), $run(74, "failed"), count($paused));
		// Ended before they had a job: orders, and the run of wake 8 that order 70 set.
		db_q("INSERT INTO ws_flow_runs VALUES (30, \'wake:8\')"); db_q("INSERT INTO ws_site_keeper_wakes (id, job_id) VALUES (8, 1)");
		foreach (array(75, 76, 77, 30) as $id) { ws_keeper_run_ended(array("id" => $id, "flow_id" => 1, "key" => "a"), "failed", $noon); }
		$out["no job"] = array(ws_keeper_stops(3)["stops"]["failed"]["a"], count($paused));
		// Wake 5 was set by run 73 with an order, wake 6 by the run of wake 5, wake 7 by run 1 of the duty.
		$of = function ($id) { return (int) db_value("SELECT id FROM ws_assist_jobs WHERE run_id = " . $id); };
		foreach (array(array(20, 5, 73), array(21, 6, 20), array(22, 7, 1)) as $wake) {
			db_q("INSERT INTO ws_flow_runs VALUES (?, ?)", array($wake[0], "wake:" . $wake[1])); db_q("INSERT INTO ws_site_keeper_wakes (id, job_id) VALUES (?, ?)", array($wake[1], $of($wake[2])));
			$out["wakes"][] = array($run($wake[0], "failed"), count($paused)); }
		ws_keeper_stops_change(3, function () { return array("failed" => array("a" => 2), "paused" => array(), "by" => array()); }); $paused = array();
		$run(61, "failed"); $out["run now"] = count($paused);
		ws_keeper_stops_change(3, function () { return array("failed" => array("a" => 2), "paused" => array(), "by" => array()); });
		$out["run now went well"] = $run(61, "done");');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('orders' => array(0, 0, 0, 0), 'between' => array(1, 2, 2, 2, 0), 'no job' => array(2, 0),
		'wakes' => array(array(2, 0), array(2, 0), array(0, 1)), 'run now' => 1, 'run now went well' => 0), $out);
}

// A person's pause of one duty: a run at work stops at its next step, which
// is no failure; another duty goes on; "Go on" takes the whole mark back.
function test_site_keeper_allowance_a_person_pauses_one_duty()
{
	$out = site_keeper_allowance_test_run('
		quota(10000000, 0, time() + 90000);
		$admin = array("id" => 7, "role" => 0, "member" => true);
		function ws_flows_ready() { return false; }
		function ws_keeper_plan($plan) { return $plan; }
		function ws_keeper_plan_duty($plan, $key) { foreach ($plan["duties"] as $duty) { if ($duty["key"] === $key) { return $duty; } } }
		eval(preg_replace("/require_once\\(PG_FUNCTIONS_DIR \\. .\\/includes\\/workspace\\/site_keeper_plan\\.php.\\);/", "", str_replace("function ws_keeper_duty_pause(", "function pause(", pg_test_function_text("includes/workspace/site_keeper_allowance.php", "ws_keeper_duty_pause"))));
		keeper(array("permission" => json_encode(array("v" => 1, "allowed" => array("duties" => array(array("key" => "a"), array("key" => "b")))))));
		$a = ws_assist_job(job(time(), 10)); $b = ws_assist_job(job(time(), 10, array("node_id" => "d_b")));
		$out["before"] = ws_keeper_job_stop($a, 0, time());
		$out["refused"] = array(pause(array("id" => 8, "role" => 2, "member" => true), "a", 50)["ok"], pause($admin, "none", 50)["ok"], ws_keeper_stops(3)["stops"]["paused"]);
		$out["pause"] = array(pause($admin, "a", 50), pause($admin, "a", 60)["ok"], ws_keeper_stops(3)["stops"]);
		$out["run"] = array(ws_keeper_job_stop($a, 0, time()), ws_keeper_job_stop($b, 0, time()), ws_keeper_run_failed("done", "duty_held", 9), ws_assist_card_stop_reason(ws_assist_log_lines(ws_assist_job($a["id"])["log"])));
		$out["on"] = array(ws_keeper_duty_resume($admin, "a", 70)["ok"], ws_keeper_stops(3)["stops"], ws_keeper_job_stop($a, 0, time()));');

	if ($out === null) {
		return;
	}

	$none = array('failed' => array(), 'paused' => array(), 'by' => array(), 'undone' => array());
	pg_assert_same('', $out['before']);
	pg_assert_same(array(false, false, array()), $out['refused'], 'an administrator alone, and a duty that is allowed');
	pg_assert_same(array(array('ok' => true, 'error' => ''), false, array('failed' => array(), 'paused' => array('a' => 50), 'by' => array('a' => 7), 'undone' => array())), $out['pause']);
	pg_assert_same(array('duty_held', '', null, 'A person paused this duty.'), $out['run']);
	pg_assert_same(array(true, $none, ''), $out['on']);
}

// A run cut by a ceiling, whichever of the three, failed only when it opened
// no record the cut run before it had not opened.
function test_site_keeper_allowance_a_cut_run_that_moved_on_is_no_failure()
{
	$out = site_keeper_allowance_test_run('
		$cut = function ($of, $opened) use ($noon) { $id = job($noon, 10, array("config" => json_encode(array("keeper" => array("calls" => 9, "opened" => $opened))), "log" => json_encode(array("kind" => "stopped", "values" => array("why" => "ceiling", "looked" => 1) + $of)) . "\n"));
			return ws_keeper_run_failed("done", "ceiling", $id); };
		$out = array($cut(array(), array("order:1")), $cut(array("of" => "records"), array("order:1", "order:2")), $cut(array("of" => "calls"), array("order:2")), $cut(array(), array("order:1")));
		$out[] = ws_keeper_cut_said(array("why" => "ceiling", "of" => "records", "ceiling" => 50)); $out[] = ws_keeper_cut_said(array("why" => "ceiling", "of" => "calls", "ceiling" => 80));');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(false, false, true, false), array_slice($out, 0, 4), 'the first has nothing to compare with; the third opened nothing new');
	pg_assert_same('It stopped at its ceiling of 50 opened records. It had opened no record yet.', $out[4]);
	pg_assert_same('It stopped at its ceiling of 80 tool calls. It had opened no record yet.', $out[5]);
}

// A pause, or its ceiling, between two tool calls or two writes stops the
// next one; a person's job is asked nothing.
function test_site_keeper_allowance_stop_is_read_before_each_call_and_write()
{
	$out = site_keeper_allowance_test_run('
		quota(10000000, 0, time() + 90000);
		function ws_keeper_apply_why() { return "second_waits"; }
		$ask = function ($job) { $state = array(); $GLOBALS["changed"] = 0; $told = ws_assist_tool_run(array("assist_job_id" => $job["id"]), $state, "read_record", array("type" => "page", "id" => 4));
			foreach (array("page" => 5, "post" => 6) as $type => $id) { ws_assist_apply_at_once($job, array("id" => 1), array("id" => $id, "status" => "pending", "record_type" => $type, "record_id" => 4, "action" => "update"), 0); }
			$held = array(); foreach (ws_assist_log_lines(ws_assist_job($job["id"])["log"]) as $line) { $held[] = $line["kind"] . " " . ($line["values"]["change"] ?? "") . " " . $line["values"]["why"]; }
			return array($told["error"], $GLOBALS["changed"], $held); };
		$out["ceiling"] = $ask(ws_assist_job(job(time(), 300000)));
		$job = ws_assist_job(job(time(), 10)); $person = ws_assist_job(job(time(), 900000, array("actor_id" => 7)));
		$out["goes"] = array(ws_keeper_job_stop($job, 0, time()), ws_keeper_job_stop($person, 0, time()));
		keeper(array("state" => "paused"));
		$out["paused"] = $ask($job); $out["person"] = ws_keeper_job_stop($person, 0, time()); $out["why"] = ws_keeper_job_cut($job["id"])["why"];');

	if ($out === null) {
		return;
	}

	// The change it would have applied is named with the cut; the one it may
	// only propose is a person's anyway.
	$stopped = function ($why) {
		return array('The site stopped this run. Call no more tools.', 0, array('stopped  ' . $why, 'not_applied 5 ' . $why));
	};
	pg_assert_same(array($stopped('ceiling'), array('', ''), $stopped('paused'), '', 'paused'), array($out['ceiling'], $out['goes'], $out['paused'], $out['person'], $out['why']));
}

/**
 * Runs $script with the guard before a write and the second check as they
 * stand in the source: write() applies an article of a run that spent $tokens,
 * with the verdict $seen (null: not read yet), and gives what was written,
 * whether the check was asked afterwards, and the log's lines.
 *
 * @param string $script fills $out
 * @return mixed $out, null where PHP cannot be started again
 */
function site_keeper_allowance_test_writes($script)
{
	return site_keeper_allowance_test_run('
		quota(10000000, 0, time() + 90000);
		$pdo->exec("ALTER TABLE ws_flow_runs ADD COLUMN status TEXT"); $pdo->exec("INSERT INTO ws_flow_runs (id, status) VALUES (5, \'running\')");
		foreach (array("request_id INTEGER", "status TEXT", "chain_id INTEGER DEFAULT 0", "record_type TEXT", "record_id INTEGER", "action TEXT", "fields TEXT") as $column) { $pdo->exec("ALTER TABLE ws_ai_changes ADD COLUMN " . $column); }
		foreach (array("ws_assist_second_did_job", "ws_change_deletes_upload", "ws_change_takes_canvas", "ws_keeper_older_aside", "ws_assist_applying", "ws_keeper_written", "ws_keeper_after_web_follow", "ws_keeper_article_wake_set", "ws_keeper_after_web_unheard",
			"ws_outside_words_read", "ws_keeper_look_mend_is", "ws_keeper_look_mending", "ws_keeper_outside_waits", "ws_content_rules_job_unseen", "ws_keeper_record_open", "ws_keeper_made_already", "ws_keeper_mailed_already", "ws_keeper_second_hidden",
			"ws_keeper_pictures_unread", "ws_keeper_second_made", "ws_keeper_leave", "ws_keeper_hold", "ws_keeper_held_now", "ws_keeper_one_article") as $name) { if (!function_exists($name)) { eval("function " . $name . "() { return false; }"); } }
		foreach (array("ws_agent_undo_ready" => "true", "ws_keeper_second_needed" => "true", "ws_keeper_duty_of" => "array(\"key\" => \"a\")", "ws_keeper_job_duty" => "array()", "ws_change_types" => "array()", "ws_flow_run_open" => "true", "ws_site_keeper_assistant_refusal" => "\"\"", "ws_keeper_permission" => "array(\"trial_until\" => 0)", "ws_keeper_why_whose" => "\"\"",
			"ws_keeper_facts_why" => "\"\"", "ws_keeper_news_alone_why" => "\"\"", "ws_keeper_own_words_why" => "\"\"", "ws_keeper_own_words_named" => "\"\"", "ws_keeper_own_words_told" => "null", "ws_keeper_facts_mark" => "\"f\"", "ws_keeper_held_act" => "\"publish\"", "ws_keeper_held_until" => "\$GLOBALS[\"night\"]", "ws_keeper_second_assistant" => "\$GLOBALS[\"checks\"]", "ws_keeper_words_pages" => "array()") as $name => $gives) { if (!function_exists($name)) { eval("function " . $name . "() { return " . $gives . "; }"); } }
		function ws_keeper_research_check_log($job) { }
		function ws_keeper_as_run($job, $work) { return $work(); }
		function ws_keeper_words_within($job, $pages, $work) { return $work(); }
		function ws_keeper_held_more($job, $change, $duty, $now) { return ws_keeper_held_why($job, $change, array(), $now); }
		function ws_assist_second_request($job, $second, $ids) { $GLOBALS["second"][] = $ids; return true; }
		foreach (array("ws_keeper_apply_why" => "apply", "ws_keeper_apply" => "apply", "ws_keeper_why_said" => "apply", "ws_keeper_held_why" => "second", "ws_keeper_second_ask" => "second", "ws_keeper_second_ask_of" => "second") as $name => $file) { eval(preg_replace("/^\s*require_once\(.*$/m", "", pg_test_function_text("includes/workspace/site_keeper_" . $file . ".php", $name))); }
		$night = 0; $checks = "ai"; $second = array();
		$write = function ($tokens, $seen, $kept = array(), $request = "answered") {
			$GLOBALS["changed"] = 0; $GLOBALS["second"] = array();
			db_q("INSERT INTO ws_ai_changes (assist_job_id, request_id, status, record_type, record_id, action, fields) VALUES (0, 9, \'pending\', \'page\', 0, \'create\', \'[]\')"); $id = (int) $GLOBALS["pdo"]->lastInsertId();
			$job = job(time(), $tokens, array("run_id" => 5, "config" => json_encode($kept + array("second_seen" => ($seen === null) ? array() : array($id => array("ok" => $seen, "reason" => "", "twice" => 1)), "second_given" => array($id => "f")))), array("status" => $request));
			db_q("UPDATE ws_ai_changes SET assist_job_id = ? WHERE id = ?", array($job, $id));
			ws_assist_apply_at_once(ws_assist_job($job), array("id" => 1), db_item("SELECT * FROM ws_ai_changes WHERE id = " . $id), 0);
			ws_keeper_second_ask(ws_assist_job($job), array("id" => 9));
			return array($GLOBALS["changed"], count($GLOBALS["second"]), array_map(function ($line) { return $line["kind"] . " " . $line["values"]["why"]; }, ws_assist_log_lines(ws_assist_job($job)["log"])));
		};
		' . $script);
}

// The second check's own tokens may take the run over its ceiling: what it
// passed is written all the same, as a write costs none.
function test_site_keeper_allowance_what_the_second_check_passed_is_written_over_the_ceiling()
{
	$out = site_keeper_allowance_test_writes('
		$out["under"] = $write(10, true); $out["over"] = $write(300000, true);
		$out["refused"] = $write(300000, false);
		$night = time() + 9000; $out["quiet"] = $write(300000, true); $night = 0;
		quota(1000, 0, time() + 90000); $out["share"] = $write(50000, true);');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(1, 0, array()), $out['under']);
	pg_assert_same(array(1, 0, array()), $out['over'], 'written, nothing more is asked, and no line says that the run was cut');
	pg_assert_same(array(0, 0, array('not_applied keeper_second')), $out['refused'], 'what the check held is still held');
	pg_assert_same(array(0, 0, array('not_applied keeper_quiet')), $out['quiet'], 'and so is what the quiet hours hold');
	pg_assert_same(array(1, 0, array()), $out['share'], 'the share of the day is a stop for tokens as well');
}

// A check not asked yet would cost tokens: it is not asked over the ceiling,
// and the change waits with the stop as its reason.
function test_site_keeper_allowance_what_the_second_check_did_not_read_waits_over_the_ceiling()
{
	$out = site_keeper_allowance_test_writes('
		$out["under"] = $write(10, null); $out["over"] = $write(300000, null); $out["at work"] = $write(300000, null, array(), "running");
		$checks = ""; $out["nobody"] = $write(300000, null); $checks = "ai";
		$calls = array("keeper" => array("calls" => 81, "over" => "calls"));
		$out["calls"] = $write(10, true, $calls); $out["both"] = $write(300000, true, $calls);
		quota(1000, 0, time() + 90000); $out["share"] = $write(50000, null); quota(10000000, 0, time() + 90000);
		keeper(array("state" => "paused")); $out["paused"] = $write(300000, true);');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(0, 1, array()), $out['under'], 'the check is asked');
	pg_assert_same(array(0, 0, array('not_applied ceiling')), $out['over']);
	pg_assert_same(array(0, 0, array('stopped ceiling', 'not_applied ceiling')), $out['at work'], 'a run cut in the middle says so');
	pg_assert_same(array(0, 0, array('not_applied ceiling')), $out['nobody']);
	pg_assert_same(array(0, 0, array('stopped ceiling', 'not_applied ceiling')), $out['calls'], 'the ceiling of tool calls holds every change');
	pg_assert_same(array(0, 0, array('not_applied ceiling')), $out['both']);
	pg_assert_same(array(0, 0, array('not_applied share')), $out['share']);
	pg_assert_same(array(0, 0, array('stopped paused', 'not_applied paused')), $out['paused'], 'a pause holds what the check passed');
}

// A run the keeper's own wake started stands on nobody, and the flows' share
// counts it neither.
function test_site_keeper_allowance_counts_on_nobody()
{
	$out = site_keeper_allowance_test_run('
		quota(1000, 0, time() + 90000);
		function ws_assist_site_settings() { return array("ai_share" => 50); }
		eval(pg_test_function_text("includes/workspace/assistant_use.php", "ws_assistant_use_sql") . pg_test_function_text("includes/workspace/assist_site.php", "ws_assist_site_ai_share_spent") . pg_test_function_text("includes/workspace/assist_site.php", "ws_assist_site_ai_spent"));
		function ws_proposal_where() { return "1 = 1"; }
		job(time(), 700, array("tokens_in" => 700)); job(time(), 700, array("actor_id" => 7, "trial" => 1, "node_id" => "~k9", "tokens_in" => 700)); job(time(), 700, array("actor_id" => 7, "trial" => 1, "node_id" => "~9")); job(time(), 40, array(), array("assist_job_id" => 0, "requested_by" => 7));
		$out["people"] = array_column(db_items(ws_assistant_use_sql(time() - 100, time() + 100, true)), "tokens", "requested_by");
		$out["flows"] = ws_assist_site_ai_spent(); job(time(), 700, array("actor_id" => 7, "tokens_in" => 700)); $out["person"] = ws_assist_site_ai_spent();');

	if ($out !== null) {
		pg_assert_same(array(7 => 740), array_map('intval', $out['people']), 'a rehearsal is the person\'s who started it, a box\'s trial is not');
		pg_assert_same(array(false, true), array($out['flows'], $out['person']));
	}
}

// A duty paused for its failures stays so at every change of the record until
// an administrator lets it go on; one no longer allowed goes to the bin.
function test_site_keeper_allowance_keeps_a_paused_duty_paused()
{
	$out = site_keeper_allowance_test_run('
		function ws_flows_ready() { return true; }
		function ws_viewer_rights($rights) { return $rights; }
		function ws_channel() { return null; }
		function ws_flow_graph_of($row) { return array("nodes" => array(array("kind" => "assist", "id" => $row["node"]))); }
		function ws_flow_bin_write($flow) { $GLOBALS["binned"][] = $flow["id"]; }
		$pdo->exec("CREATE TABLE ws_flows (id INTEGER, owner_id INTEGER, status TEXT, node TEXT)");
		$pdo->exec("CREATE TABLE ws_scheduled_actions (id INTEGER, flow_id INTEGER, rules TEXT, status TEXT)");
		$pdo->exec("CREATE TABLE IF NOT EXISTS config_text (name TEXT, value TEXT)");
		foreach (array("d_a", "d_b", "d_c") as $n => $node) { db_q("INSERT INTO ws_flows VALUES (?, ?, ?, ?)", array($n + 1, PG_SITE_KEEPER_ID, "live", $node)); }
		require $pg_dir . "/includes/workspace/site_keeper_duties.php";
		function ws_keeper_plan($plan) { return $plan; }
		function ws_keeper_plan_duty($plan, $key) { foreach ($plan["duties"] as $duty) { if ($duty["key"] === $key) { return $duty; } } }
		eval(preg_replace("/require_once\\(PG_FUNCTIONS_DIR \\. .\\/includes\\/workspace\\/(site_keeper_plan|flow_versions)\\.php.\\);/", "", str_replace("function ws_site_keeper_duties_sync(", "function synced(", pg_test_function_text("includes/workspace/site_keeper_duties.php", "ws_site_keeper_duties_sync"))));
		keeper(array("permission" => json_encode(array("v" => 1, "allowed" => array("duties" => array(array("key" => "a", "wakes" => array()), array("key" => "b", "wakes" => array())))))));
		ws_keeper_stops_change(3, function ($stops) { $stops["paused"] = array("a" => 5, "c" => 5); return $stops; });
		$out["duties"] = synced($noon)["duties"]; $out["paused"] = $paused; $out["binned"] = array_map("intval", $binned);
		$out["not"] = ws_keeper_duty_resume(array("role" => 1) + $admin, "a", $noon)["ok"]; $out["none"] = ws_keeper_duty_resume($admin, "b", $noon)["ok"];');

	if ($out === null) {
		return;
	}

	pg_assert_same('This duty failed several times in a row and is paused.', $out['duties']['a']);
	pg_assert_same('The channel the Site keeper reports to is not there.', str_replace('No channel is chosen for the Site keeper to report to.', 'The channel the Site keeper reports to is not there.', $out['duties']['b']));
	pg_assert_same(array(1, 2), array_map('intval', $out['paused']));
	pg_assert_same(array(3), $out['binned']);
	pg_assert_same(array(false, false), array($out['not'], $out['none']));
}

function test_site_keeper_allowance_is_saved_by_an_administrator()
{
	$out = site_keeper_allowance_test_run('
		$out[] = ws_keeper_allowance_save(array("role" => 1) + $admin, array("share" => 50), $noon)["ok"];
		$out[] = ws_keeper_allowance_save($admin, array("share" => "1.5"), $noon)["ok"];
		$out[] = ws_keeper_allowance_save($admin, array("share" => "50", "run_tokens" => 250000), $noon)["ok"];
		$now = ws_keeper_allowance(ws_site_keeper(), $noon); quota(0, 0, $noon + 90000); $now = ws_keeper_allowance(ws_site_keeper(), $noon); $out[] = array($now["share"], $now["day_tokens"], $now["run_tokens"], $now["day"]);
		$out[] = ws_keeper_allowance_save($admin, array("share" => 0), $noon)["ok"]; $out[] = ws_site_keeper()["share"];
		keeper(array("living" => 0)); $out[] = ws_keeper_allowance_save($admin, array("share" => 10), $noon)["ok"];');

	if ($out !== null) {
		pg_assert_same(array(false, false, true, array(50, 1000000, 250000, 500000), true, 1, false), $out);
	}
}

// Paused in the middle of a turn, the keeper is no asker any more: the run
// says that it was paused, not that somebody left the workspace.
function test_site_keeper_allowance_a_pause_in_a_turn_is_the_reason()
{
	require_once(__DIR__ . '/helpers/php_run.php');
	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
$stop = 'paused'; $cut = array('why' => 'paused', 'looked' => 0); $sql = array(); $log = array(); $settled = 0; $spent = false;
function e($text) { return $text; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function db($sql) { $GLOBALS['sql'][] = $sql; }
function ws_assist_job($id) { return array('id' => $id, 'status' => 'running', 'mode' => 'single', 'actor_id' => 900, 'log' => ''); }
function ws_assist_followup_failed($row, $job, $reason) { return false; }
function ws_assist_second_failed($row, $reason) { return false; }
function ws_fail_short($reason, $most = 300) { return $reason; }
function ws_assist_request_tokens($row) {}
function ws_assist_log($id, $kind, $values = array(), $item = 0) { $GLOBALS['log'][] = $kind; }
function ws_assist_tokens_spent($refusal, $quota) { return $GLOBALS['spent']; }
function ws_keeper_extra_lasts() { return !empty($GLOBALS['lasts']); }
function pg_user_id_is_keeper($id) { return true; }
function ws_ai_loop_sentence($code) { return $code; }
function ws_ai_premium_sentence() { return ''; }
function ws_assist_told_kind($reason) { return 'x'; }
function ws_assist_told_kind_said($kind) { return 'Kind ' . $kind; }
function ws_keeper_server_cut($row) { return !empty($row['ended']); }
function ws_assist_log_lines($text) { return array(); }
function ws_assist_config_change($id, $change) { $GLOBALS['kind'] = $change(array())['failed_by']; }
function ws_keeper_job_stop($job, $changes, $now) { if ($GLOBALS['stop'] !== '') { $GLOBALS['log'][] = 'stopped'; } return $GLOBALS['stop']; }
function ws_keeper_job_cut($id) { return $GLOBALS['cut']; }
function ws_keeper_cut_line($job, $values) { return $values; }
function ws_keeper_cut_said($cut) { return ($cut['why'] === 'steps') ? 'Out of turns.' : 'The Site keeper was paused.'; }
function ws_assist_job_settle($id) { $GLOBALS['settled']++; }
PHP;
	$script .= "\n" . preg_replace('/^\s*require_once\([^;]*\);$/m', '', pg_test_function_source('ws_assist_request_failed')) . "\n" . <<<'PHP'
$row = array('assist_job_id' => 7, 'agent' => 'ai');
ws_assist_request_failed($row, 'The person who asked is no longer a member of the workspace.');
$out = array('paused' => array(implode($sql), $log, $settled));
$stop = ''; $cut = array('why' => 'steps', 'looked' => 9); $sql = array(); $log = array();
ws_assist_request_failed($row, 'Nova could not finish the answer.');
$out['turns'] = array(implode($sql), $log); $settled--;
$cut = array(); $sql = array(); $log = array();
ws_assist_request_failed($row, 'No answer.');
$out['failed'] = array(implode($sql), $log, $settled);
$sql = array();
ws_assist_request_failed(array('ended' => 1) + $row, 'No answer.');
$out['server'] = array(implode($sql), $kind); $settled--;
$spent = true; $stop = 'share'; $sql = array(); $log = array();
ws_assist_request_failed($row, 'No tokens.');
$out['spent'] = array(implode($sql), $log, $settled); $settled--;
$lasts = true; $stop = ''; $sql = array(); $log = array();
ws_assist_request_failed($row, 'No answer.');
$out['extra'] = array($log, $settled);
echo json_encode($out);
PHP;
	$out = pg_test_php_run($script);

	pg_assert_same(false, isset($out['error']), substr((string) ($out['error'] ?? ''), 0, 600));
	pg_assert_contains('The Site keeper was paused.', $out['paused'][0]);
	pg_assert_same(array(array('stopped'), 1), array_slice($out['paused'], 1), 'one line says why, and the job ends');
	pg_assert_contains('Out of turns.', $out['turns'][0], 'not what the last turn lacked');
	pg_assert_same(array(), $out['turns'][1], 'it did not fail');
	pg_assert_contains('No answer.', $out['failed'][0]);
	pg_assert_same(array(array('failed'), 2), array_slice($out['failed'], 1));
	pg_assert_contains('Kind server', $out['server'][0], 'the server that ended its calls is the reason');
	pg_assert_same('server', $out['server'][1]);
	pg_assert_contains('No tokens.', $out['spent'][0]);
	pg_assert_same(array(array('failed', 'stopped'), 3), array_slice($out['spent'], 1), 'a refusal for the tokens is told as before');
	pg_assert_same(array(array('failed'), 3), $out['extra'], 'a failed call beside a spent day is no spent allowance while the extra one lasts');
}

// A site whose line says false hears nothing of its keeper's standstill: no
// reason but the line itself would be true.
function test_site_keeper_shut_by_its_line_mails_no_other_reason()
{
	$out = site_keeper_allowance_test_run('
		$licence = "expired"; quota(1000, 1000, $noon + 5 * 86400);
		$ask = function ($at, $person = false) { return ws_keeper_start_waits(graph(45000), $at, $person); };
		$out["said"] = array_values(array_unique(array($ask($noon), $ask($noon + 86400), $ask($noon + 2 * 86400), $ask($noon, true))));
		// An assistant that may not be the keeper is told of as well.
		keeper(array("assistant" => "model:9")); $out["unfit"] = $ask($noon + 3 * 86400);
		$out["mails"] = $mails;', false);

	if ($out !== null) {
		$shut = 'The Site keeper is not open on this site yet.';
		pg_assert_same(array('said' => array($shut), 'unfit' => $shut, 'mails' => array()), $out);
	}

	// Its channel is no reason either, and is asked before the start is.
	pg_assert_contains("WS_SITE_KEEPER_OPEN && ((\$viewer['report_channel'] ?? 0) <= 0)", pg_test_function_source('ws_flow_anchor_start'));
}

// A subscription that really is not valid is told of once a day where the
// line says true.
function test_site_keeper_open_by_its_line_mails_that_the_subscription_ended()
{
	$out = site_keeper_allowance_test_run('
		$licence = "expired"; quota(10000000, 0, $noon + 5 * 86400);
		$ask = function ($at) { return array(ws_keeper_start_waits(graph(45000), $at), count($GLOBALS["mails"])); };
		$out = array($ask($noon), $ask($noon + 60), $ask($noon + 86400), $mails[0]);');

	if ($out !== null) {
		$said = 'The subscription is not valid now, so the Site keeper starts no duty.';
		pg_assert_same(array(array($said, 1), array($said, 1), array($said, 2), 'Shop: The subscription is not valid now, so no duty starts'), $out);
	}
}

// A site that wrote WS_SITE_KEEPER_OPEN as false before it updated, with a
// keeper that was allowed earlier: no duty starts by its rhythm, by a wake or
// by a person's press, and no request that would use tokens is written.
function test_site_keeper_shut_by_its_line_starts_nothing()
{
	$script = '
		$licence = ""; quota(10000000, 0, time() + 90000);
		$pdo->exec("DROP TABLE ws_site_keeper_wakes"); $pdo->exec("DROP TABLE ws_flow_runs");
		$pdo->exec("CREATE TABLE ws_site_keeper_wakes (id INTEGER PRIMARY KEY, keeper_id INTEGER, duty TEXT, matter TEXT, note TEXT, job_id INTEGER, run_id INTEGER DEFAULT 0, living INTEGER, status TEXT, due_at INTEGER, taken_at INTEGER DEFAULT 0, ended_at INTEGER DEFAULT 0)");
		$pdo->exec("CREATE TABLE ws_flow_runs (id INTEGER PRIMARY KEY, flow_id INTEGER, start_key TEXT, status TEXT, started_at INTEGER)");
		$pdo->exec("INSERT INTO ws_site_keeper_wakes (id, keeper_id, duty, matter, note, job_id, living, status, due_at) VALUES (1, 3, \'a\', \'Order 1042\', \'Has it shipped?\', 0, 1, \'waiting\', 1000)");
		function db($sql) { $GLOBALS["hit"] = $GLOBALS["pdo"]->exec(preg_replace("/(^DELETE .*) LIMIT [0-9]+$/s", "$1", $sql)); }
		function ws_site_keeper_live_flows() { return array("a" => array("id" => 8, "version_id" => 1)); }
		function ws_flow_version($id) { return array("id" => $id); }
		function ws_flow_graph_of($version) { return graph(45000); }
		function ws_flow_run_open($status) { return in_array($status, array("running", "waiting"), true); }
		function ws_flow_anchor($flow_id) { return array("id" => 1); }
		// The start box asks as ws_flow_anchor_start() does; the run it writes asks the assistant.
		function start($person, $key) { $waits = ws_keeper_start_waits(graph(45000), time(), $person); if ($waits === "") { db_q("INSERT INTO ws_flow_runs (flow_id, start_key, status, started_at) VALUES (8, ?, \'done\', 1)", array($key)); job(time(), 500); } return $waits; }
		function ws_scheduled_execute($id, $by_hand, $context) { start(false, $context["start_key"]); }
		define("WS_SITE_KEEPER_BUSY_LOOK", 300); define("WS_SITE_KEEPER_SPENT_LOOK", 3600);
		$code = array_map(function ($name) { return pg_test_function_text("includes/workspace/site_keeper_wakes.php", $name); }, array("ws_site_keeper_works", "ws_site_keeper_start_until"));
		$code[] = substr((string) file_get_contents($pg_dir . "/includes/workspace/site_keeper_single_wakes.php"), 5);
		eval(preg_replace(array("/^\s*require_once.*$/m", "/mysqli_affected_rows\([^)]*\)/"), array("", "\$GLOBALS[\'hit\']"), implode("\n", $code)));
		require_once $pg_dir . "/includes/workspace/site_keeper_guards.php";
		// The hour an article waits for has a test of its own.
		function ws_keeper_article_until() { return 0; }
		$count = function ($table) { return (int) db_value("SELECT COUNT(*) FROM " . $table); };
		$out["wake"] = ws_site_keeper_wakes_run(array("id" => PG_SITE_KEEPER_ID), time());
		$out["left"] = db_value("SELECT status FROM ws_site_keeper_wakes");
		// Looked at and put off, so it does not count as one nobody looked at.
		$out["later"] = db_value("SELECT due_at FROM ws_site_keeper_wakes") > time();
		$out["rhythm"] = (start(false, "sched:1") === "");
		$out["press"] = (start(true, "hand:1") === "");
		$out["runs"] = $count("ws_flow_runs"); $out["requests"] = $count("ws_ai_requests");
		$out["tokens"] = (int) db_value("SELECT COALESCE(SUM(tokens_in + tokens_out), 0) FROM ws_ai_requests");';

	$shut = site_keeper_allowance_test_run($script, false);
	$open = site_keeper_allowance_test_run($script);

	if (($shut === null) || ($open === null)) {
		return;
	}

	pg_assert_same(array('wake' => 0, 'left' => 'waiting', 'later' => true, 'rhythm' => false, 'press' => false, 'runs' => 0, 'requests' => 0, 'tokens' => 0), $shut);
	pg_assert_same(array('wake' => 1, 'left' => 'taken', 'later' => false, 'rhythm' => true, 'press' => true, 'runs' => 3, 'requests' => 3, 'tokens' => 1500), $open, 'the same site with the line true');
	pg_assert_contains('ws_keeper_start_waits($graph, time(), ', pg_test_function_source('ws_flow_anchor_start'), 'each start of a duty asks');
}

// Room is asked for a step of one kind, in the run and in the day.
function test_site_keeper_allowance_room_for_a_step()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_step_room.php');
	pg_assert_same(array('', '', 'ceiling', 'ceiling', 'share', 'share', ''), array(ws_keeper_room_short(0, -5, 0), ws_keeper_room_short(100, 100, null), ws_keeper_room_short(101, 100, null),
		ws_keeper_room_short(101, 100, 100), ws_keeper_room_short(101, 500, 100), ws_keeper_room_short(101, 90, 80), ws_keeper_room_short(101, 500, 101)), 'the smaller one gives its name');
}

// A turn that writes begins only where what is left covers the dearest one so
// far and both questions about one article; before the first, the questions alone.
function test_site_keeper_allowance_a_step_begins_only_where_it_fits()
{
	$out = site_keeper_allowance_test_run('
		quota(10000000, 0, time() + 90000); $duty = array("areas" => array("records" => "apply"));
		$ends = function ($spent, $most, $set = array(), $checks = array(), $state = array()) {
			$id = job(time(), $spent, $set + array("config" => json_encode(array("token_budget" => 20000) + ($most ? array("step_most" => $most) : array()))));
			foreach ($checks as $note => $tokens) { db_q("INSERT INTO ws_ai_requests (assist_job_id, requested_by, message_id, note_text, tokens_in, tokens_out) VALUES (?, 0, 0, ?, ?, 0)", array($id, WS_ASSIST_SECOND_MARK . $note, $tokens)); }
			$GLOBALS["delivered"] = array();
			$over = ws_assist_turn_ends(array("assist_job_id" => $id, "message_id" => 0), $state + array("proposals" => array("changes" => array(1))), 2, 12);
			return array($over, $GLOBALS["delivered"][0][0] ?? "", array_intersect_key(ws_keeper_job_cut($id), array("why" => 1, "rest" => 1, "step" => 1, "room" => 1)));
		};
		$out["first"] = $ends(111000, 0); $out["first short"] = $ends(111001, 0); $out["fits"] = $ends(81000, 30000); $out["short"] = $ends(81001, 30000);
		$out["own"] = $ends(75000, 30000, array(), array(" #4" => 15000)); $out["own short"] = $ends(75001, 30000, array(), array(" #4" => 15000, " second try" => 90000, " news alone" => 90000));
		$out["research"] = $ends(130000, 30000, array(), array(), array("research" => array(1))); $out["person"] = $ends(134000, 30000, array("actor_id" => 7, "config" => json_encode(array("step_most" => 30000))));
		$duty = array("areas" => array("records" => "propose")); $out["no article, first"] = $ends(134000, 0); $out["no article"] = $ends(105000, 30000); $out["no article, short"] = $ends(105001, 30000);
		quota(1000000, 0, time() + 90000); $out["share"] = $ends(50000, 200000); $out["card"] = ws_assist_card_stop_reason(array(array("kind" => "stopped", "values" => array("why" => "share", "rest" => 5))));');

	if ($out === null) {
		return;
	}

	$goes = array(false, '', array());
	$cut = function ($rest, $step, $room, $why = 'ceiling') {
		return array(true, 'It stopped writing: the ' . $rest . ' tokens it had left do not cover another step' . ($room ? ' and the check of an article' : '') . '. It had opened no record yet.',
			array('why' => $why, 'rest' => (int) str_replace('.', '', $rest), 'step' => $step, 'room' => $room));
	};
	pg_assert_same(array($goes, $cut('23.999', 0, 24000)), array($out['first'], $out['first short']), 'room for the check is kept before the first one too');
	pg_assert_same(array($goes, $cut('53.999', 30000, 24000)), array($out['fits'], $out['short']));
	pg_assert_same(array($goes, $cut('59.999', 30000, 30000)), array($out['own'], $out['own short']), 'the run\'s own check is the measure once there is one; the second try and the question about one source are none');
	pg_assert_same(array($goes, $goes), array($out['research'], $out['person']));
	pg_assert_same(array($goes, $goes, $cut('29.999', 30000, 0)), array($out['no article, first'], $out['no article'], $out['no article, short']), 'a duty that publishes no article keeps no room');
	pg_assert_same('share', $out['share'][2]['why']);
	pg_assert_same('It stopped writing: the tokens it had left did not cover another step.', $out['card']);
}

// The check is judged by its own dearest question; what it has passed is
// written, and a question that does not fit any more is not asked.
function test_site_keeper_allowance_a_question_is_asked_only_where_it_fits()
{
	$out = site_keeper_allowance_test_writes('
		$spent = function ($tokens, $seen, $check) use ($write) {
			$GLOBALS["pdo"]->exec("DROP TRIGGER IF EXISTS checked");
			$GLOBALS["pdo"]->exec("CREATE TRIGGER checked AFTER INSERT ON ws_ai_requests WHEN NEW.note_text = \'\' BEGIN INSERT INTO ws_ai_requests (assist_job_id, requested_by, message_id, note_text, tokens_in, tokens_out) VALUES (NEW.assist_job_id, 0, 0, \'" . WS_ASSIST_SECOND_MARK . " #1\', " . $check . ", 0); END");
			return $write($tokens, $seen);
		};
		$ceiling = ws_keeper_run_spent(array("id" => 0, "config" => "{}"), ws_keeper_allowance(ws_site_keeper(), time()))[0];
		$out["fits"] = $spent($ceiling - 9000, null, 9000); $out["short"] = $spent($ceiling - 8999, null, 9000); $out["passed"] = $spent($ceiling - 8999, true, 9000);');

	if ($out !== null) {
		pg_assert_same(array(0, 1, array()), $out['fits']);
		pg_assert_same(array(0, 0, array('not_applied ceiling')), $out['short']);
		pg_assert_same(array(1, 0, array()), $out['passed'], 'a fully checked one is written at once');
	}
}

// Only a turn of the keeper's own writing is measured, and the dearest stays.
function test_site_keeper_allowance_keeps_the_dearest_step()
{
	$out = site_keeper_allowance_test_run('
		require $pg_dir . "/includes/workspace/site_keeper_step_room.php";
		function ws_ai_usage_tokens($json) { return array("in" => $json["in"] ?? 0, "out" => $json["out"] ?? 0); }
		function ws_assist_config_change($id, $change) { $GLOBALS["kept"] = $change($GLOBALS["kept"]); }
		$kept = array("a" => 1); $row = array("assist_job_id" => 3, "message_id" => 0, "requested_by" => PG_SITE_KEEPER_ID, "note_text" => "");
		foreach (array(array(), array("requested_by" => 7), array("message_id" => 4), array("assist_job_id" => 0), array("note_text" => WS_ASSIST_SECOND_MARK . " #1")) as $at => $other) { ws_keeper_step_cost($other + $row, array("in" => 100 * ($at + 1), "out" => 5)); $out[] = $kept["step_most"]; }
		ws_keeper_step_cost($row, null); $out[] = $kept["step_most"]; ws_keeper_step_cost($row, array("in" => 90)); $out[] = $kept["step_most"]; ws_keeper_step_cost($row, array("in" => 190)); $out[] = $kept;');

	if ($out !== null) {
		pg_assert_same(array(105, 105, 105, 105, 105, 105, 105, array('a' => 1, 'step_most' => 190)), $out);
	}
}
