<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Site keeper's week, "Skip", a duty's cost a month, "Copy the
 * duties" (includes/workspace/site_keeper_week.php) and the look at its
 * permission every 90 days (site_keeper_rights_look.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_week.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_rights_look.php');
require_once(__DIR__ . '/helpers/php_run.php');

function site_keeper_week_test_plan($duty = array())
{
	return ws_keeper_plan(array('v' => 1, 'assistant' => 'ai', 'report_to' => array('owner@shop.example'), 'report_channel' => 4, 'duties' => array($duty + array('key' => 'a', 'name' => 'Watch', 'text' => 'Look at the pages.', 'does' => 'Looks.',
		'can' => true, 'areas' => array('page_info' => 'apply', 'comments' => 'propose', 'redirects' => 'read'), 'tier3' => array('page.update.name'), 'reads' => array('order', 'contact'), 'publish' => true, 'web' => array('https://private.example/x'),
		'tokens_run' => 2000, 'events_day' => 3, 'wakes' => array(array('type' => 'at', 'repeat' => 'daily', 'every' => 1, 'time' => '08:00'), array('type' => 'event', 'event' => 'form.submitted', 'page_id' => 77, 'channel_id' => 5))))));
}

function test_site_keeper_week_names_the_times_of_a_rhythm()
{
	$noon = mktime(12, 0, 0, 3, 10, 2026);
	$rule = array('type' => 'at', 'repeat' => 'daily', 'every' => 2, 'time' => '08:00', 'date' => '2026-03-10');

	pg_assert_same(array('03-12 08:00', '03-14 08:00', '03-16 08:00'), array_map(function ($at) { return date('m-d H:i', $at); }, ws_keeper_wake_times($rule, $noon, $noon + 7 * 86400, 15)));
	pg_assert_same(4, count(ws_keeper_wake_times(array('repeat' => 'hourly', 'every' => 1) + $rule, $noon, $noon + 7 * 86400, 4)), 'no more than asked for');
	pg_assert_same(array(), ws_keeper_wake_times(array('repeat' => 'daily', 'every' => 30) + $rule, $noon, $noon + 7 * 86400, 4));
}

function test_site_keeper_week_what_a_duty_costs_in_a_month()
{
	$runs = function ($wakes) { return (int) round(ws_keeper_runs_month(site_keeper_week_test_plan(array('wakes' => $wakes))['duties'][0])); };
	$at = function ($repeat, $more = array()) { return $more + array('type' => 'at', 'repeat' => $repeat, 'every' => 1, 'time' => '08:00'); };

	pg_assert_same(array(30, 15, 720, 21, 4, 13, 1, 90, 120), array($runs(array($at('daily'))), $runs(array($at('daily', array('every' => 2)))), $runs(array($at('hourly'))), $runs(array($at('workdays'))), $runs(array($at('weekly', array('days' => array(1))))),
		$runs(array($at('weekly', array('days' => array(1, 3, 5))))), $runs(array($at('monthly', array('day' => 1)))), $runs(array(array('type' => 'event', 'event' => 'form.submitted'))), $runs(array($at('daily'), array('type' => 'event', 'event' => 'form.submitted')))));
	pg_assert_same(0.0, ws_keeper_runs_month(array('can' => false) + site_keeper_week_test_plan()['duties'][0]));
}

// The words and the rhythm travel; no right, address, number or channel does.
function test_site_keeper_week_copies_words_and_no_rights()
{
	$text = ws_keeper_duties_copy(site_keeper_week_test_plan(), 'Never swears.');

	foreach (array('owner@shop.example', 'private.example', 'page_info', 'page.update.name', '"order"', 'page_id', 'channel_id', '77', 'tokens') as $secret) {
		pg_assert_same(false, strpos($text, $secret), $secret);
	}

	$back = ws_keeper_duties_paste($text);
	pg_assert_same(array(true, 'Never swears.', 'Look at the pages.', 'Watch', 2), array($back['ok'], $back['voice'], $back['duties'][0]['text'], $back['duties'][0]['name'], count($back['duties'][0]['wakes'])));
	pg_assert_same(array('name', 'text', 'wakes'), array_keys($back['duties'][0]), 'nothing else is taken over');

	$long = ws_keeper_duties_paste(ws_keeper_duties_copy(site_keeper_week_test_plan(), str_repeat('a', WS_CONTENT_RULES_MAX + 1)));
	pg_assert_same(array(true, ''), array($long['ok'], $long['voice']), 'too long: left out, not cut');
	pg_assert_true($long['voice_error'] !== '');
	pg_assert_same('', $back['voice_error']);

	$odd = json_encode(array(WS_KEEPER_COPY_MARK => 1, 'voice' => array('x'), 'duties' => array('x', array('text' => '  '), array('text' => array('y')), array('text' => 'Fine', 'areas' => array('page_info' => 'apply'), 'wakes' => array('z', array('type' => 'at', 'repeat' => 'never'))))));
	pg_assert_same(array(array('name' => '', 'text' => 'Fine', 'wakes' => array())), ws_keeper_duties_paste($odd)['duties']);

	foreach (array('', 'hello', '{"duties":[]}', json_encode(array(WS_KEEPER_COPY_MARK => 2, 'duties' => array(array('text' => 'x')))), json_encode(array(WS_KEEPER_COPY_MARK => 1, 'duties' => array()))) as $bad) {
		pg_assert_same(false, ws_keeper_duties_paste($bad)['ok'], $bad);
	}
}

// What no run used is offered in the shape "Remove" hands over; what was used
// stays, and a duty paused all the time goes whole.
function test_site_keeper_week_offers_what_was_never_used()
{
	$plan = site_keeper_week_test_plan();
	$used = array('a' => array('areas' => array('page_info' => true), 'kinds' => array('page' => true, 'order' => true), 'names' => array('page.update' => true, 'page.update.title' => true), 'publish' => false));
	$off = ws_keeper_rights_unused($plan, $used)['duties']['a'];

	pg_assert_same(array('comments' => 'off', 'redirects' => 'off'), $off['areas']);
	pg_assert_same($plan['duties'][0]['tier3'], $off['tier3'] ?? array());
	pg_assert_same(array('contact'), $off['reads']);
	pg_assert_same($plan['duties'][0]['publish'], $off['publish'] ?? false);
	pg_assert_same(array('duties' => array('a' => true)), ws_keeper_rights_unused($plan, $used, array('a')));

	$after = ws_keeper_plan_narrow($plan, array('duties' => array('a' => $off)));
	pg_assert_same(array('page_info'), array_keys($after['duties'][0]['areas']));
	pg_assert_same(array('order'), $after['duties'][0]['reads']);
	pg_assert_same(array(), ws_keeper_rights_unused($after, $used), 'then nothing is left to offer');
	pg_assert_same(array('at' => 0, 'days' => 90), ws_keeper_rights_look_kept('', 3));
	pg_assert_same(array('at' => 0, 'days' => 7), ws_keeper_rights_look_kept('{"keeper":2,"at":50,"days":1}', 3), 'another keeper\'s look');
}

// A rehearsal holds the duty's plan and nothing beside it; one whose duty
// cannot be read holds nothing, and another job rehearses none.
function test_site_keeper_week_rehearses_with_the_plan_alone()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_rehearsal.php');
	$duty = site_keeper_week_test_plan()['duties'][0];
	$job = array('trial' => 1, 'node_id' => '~k9', 'config' => json_encode(array('rehearses' => $duty)));
	$types = ws_change_types();
	$level = function ($job, $type, $action, $fields = array()) use ($types) { return ws_keeper_gate_allows(ws_keeper_rehearsed($job), $type, $action, $fields, null, $types); };

	pg_assert_same($duty['areas'], ws_keeper_rehearsed($job)['areas']);
	pg_assert_same(array('apply', 'read', 'off', 'read', 'off'), array($level($job, 'page', 'update', array('title')), $level($job, 'redirect', 'read'), $level($job, 'product', 'read'), $level($job, 'order', 'read'), $level($job, 'erp_invoice', 'read')));
	pg_assert_same('off', $level(array('config' => 'x') + $job, 'page', 'read'));

	foreach (array(array('trial' => 0), array('node_id' => '~9'), array('node_id' => 'd_a')) as $other) {
		pg_assert_same(null, ws_keeper_rehearsed($other + $job));
	}

	pg_assert_same(null, ws_keeper_rehearsed(null));
	pg_assert_contains('Look at the pages.', ws_keeper_rehearsal_text('Look at the pages.', 1000000));
	pg_assert_contains('from 1970-01-05 to 1970-01-12', ws_keeper_rehearsal_text('x', 1000000));
}

// Every wake of a duty is named by the row the scheduler starts it by, so
// that "Skip" holds the time that row asks with.
function test_site_keeper_week_names_every_wake_by_its_row()
{
	eval('namespace PgKeeperWeek; class S { public static $w; } ' . pg_test_function_text('includes/workspace/site_keeper_week.php', 'ws_keeper_week') . '
		function ws_keeper_permission($keeper) { return array("allowed" => S::$w["plan"]); }
		function ws_keeper_stops($id) { return array("stops" => array("paused" => array())); }
		function ws_keeper_skips($id) { return array("skips" => S::$w["skips"]); }
		function ws_site_keeper_wake_rules() { return S::$w["rules"]; }');
	$now = mktime(12, 0, 0, 3, 10, 2026);
	$at = function ($day, $hour) { return mktime($hour, 0, 0, 3, $day, 2026); };
	$rule = function ($time) { return array('type' => 'at', 'repeat' => 'weekly', 'every' => 1, 'time' => $time, 'date' => '2026-03-04'); };
	$duty = ws_keeper_duty(array('key' => 'a', 'name' => 'A', 'can' => true, 'wakes' => array($rule('08:00'), $rule('15:00'))));
	$week = function ($rules) use ($duty, $now, $at) {
		\PgKeeperWeek\S::$w = array('plan' => array('duties' => array($duty)), 'rules' => $rules, 'skips' => array('a' => array($at(11, 15))));

		return array_map(function ($wake) { return array(date('d H', $wake['at']), $wake['skipped']); }, \PgKeeperWeek\ws_keeper_week(array('id' => 3, 'allowed_at' => $now - 86400), $now)[0]['wakes']);
	};

	pg_assert_same(array(array('11 08', false), array('11 15', true)), $week(array('a' => array(array('rule' => $rule('08:00'), 'next_at' => $at(11, 8)), array('rule' => $rule('15:00'), 'next_at' => $at(11, 15))))));
	pg_assert_same(array(array('11 15', true)), $week(array('a' => array(array('rule' => $rule('08:00'), 'next_at' => $at(18, 8)), array('rule' => $rule('15:00'), 'next_at' => $at(11, 15))))), 'a row that is held until later is not due this week');
	pg_assert_same(2, count($week(array())), 'without a live flow the plan says when');
	pg_assert_same(false, \PgKeeperWeek\ws_keeper_week(array('id' => 3, 'allowed_at' => $now - 86400), $now)[0]['made'], 'and that no row starts it');
}

// A rehearsal publishes nothing: it runs as the person who started it, so the
// road of the keeper's own writes is not taken, and its changes are kept as a
// trial's, which no road applies, however much the gate would allow.
function test_site_keeper_week_a_rehearsal_publishes_nothing()
{
	eval('namespace PgKeeperRehearsal; class S { public static $did = array(); } ' . str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');", '', str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_waiting.php');", '', pg_test_function_text('includes/workspace/assist_jobs.php', 'ws_assist_apply_at_once'))) . '
		function ws_assist_cut_once() { return false; }
		function ws_assist_finishing() { return null; }
		function ws_assist_pn_held_why() { return ""; }
		function ws_keeper_job_stop() { return ""; }
		function ws_assist_second_did_job() { return false; }
		function ws_agent_undo_ready() { return true; }
		function ws_change_deletes_upload() { return false; }
		function ws_change_takes_canvas() { return false; }
		function ws_assist_change_fields() { return array(); }
		function ws_assist_applying() {}
		function ws_assist_log() {}
		function ws_assist_gate() { return "apply"; }
		function pg_user_id_is_keeper($id) { return $id === 900; }
		function ws_keeper_older_aside() {}
		function ws_keeper_apply() { S::$did[] = "keeper"; return true; }
		function ws_change_apply() { S::$did[] = "written"; return array("ok" => true); }');
	$try = function ($actor, $status) {
		\PgKeeperRehearsal\S::$did = array();
		$job = array('id' => 9, 'actor_id' => $actor, 'trial' => 1, 'node_id' => '~k9', 'config' => json_encode(array('rehearses' => site_keeper_week_test_plan()['duties'][0])));

		return array(\PgKeeperRehearsal\ws_assist_apply_at_once($job, array('id' => $actor), array('id' => 1, 'status' => $status, 'record_type' => 'page_publish', 'record_id' => 5, 'action' => 'update'), 0), \PgKeeperRehearsal\S::$did);
	};

	pg_assert_same(array(false, array()), $try(7, 'stale'), 'nothing is written or published');
	pg_assert_same(array(true, array('keeper')), $try(900, 'pending'), 'the road is there for a run of the keeper itself');
	pg_assert_contains("'stale'", pg_test_function_text('includes/workspace/assist_trial.php', 'ws_assist_trial_keep'));
}

/** Runs $script with the skips, the use and the look over tables in SQLite. */
function site_keeper_week_test_run($script)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); define("PG_TEST_RUNNER", 1); require $pg_dir . "/../tests/helpers/sqlite.php"; require $pg_dir . "/../tests/helpers/function_text.php";' . "\n" . <<<'PHP'
define('PG_SITE_KEEPER_ID', 900); $config = array(); $mails = array(); $mail_works = true; $day = 86400; $now = 200 * $day;
$keeper = array('id' => 3, 'living' => true, 'allowed_at' => 10 * $day); $week = array(array('key' => 'a', 'wakes' => array(array('at' => $now + 50), array('at' => $now + 90)))); $paused = array();
$plan = array('duties' => array(array('key' => 'a', 'can' => true, 'areas' => array('page_info' => 'apply', 'comments' => 'read'), 'tier3' => array(), 'reads' => array('order'), 'publish' => false)));
$pdo = pg_test_sqlite();
$pdo->exec("CREATE TABLE ws_assist_jobs (id INTEGER, node_id TEXT, actor_id INTEGER, trial INTEGER, started_at INTEGER)");
$pdo->exec("CREATE TABLE ws_assist_items (job_id INTEGER, record_type TEXT)"); $pdo->exec("CREATE TABLE ws_ai_changes (assist_job_id INTEGER, record_type TEXT, action TEXT, fields TEXT)");
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function pg_config_text($name) { return $GLOBALS['config'][$name] ?? ''; }
function pg_config_text_save($name, $value) { $GLOBALS['config'][$name] = $value; return true; }
function pg_config_text_claim($name, $was, $value) { if (pg_config_text($name) !== $was) { return false; } $GLOBALS['config'][$name] = $value; return true; }
function ws_keeper_text_now($name) { return pg_config_text($name); }
function ws_site_keeper() { return $GLOBALS['keeper']; }
function ws_site_keeper_acts($keeper) { return empty($keeper['paused']); }
function ws_site_keeper_may($viewer) { return $viewer === 'admin'; }
function ws_site_keeper_duty_of($graph) { return $graph; }
function ws_keeper_week() { return $GLOBALS['week']; }
function ws_keeper_permission() { return array('allowed' => $GLOBALS['plan']); }
function ws_keeper_stops() { return array('stops' => array('paused' => $GLOBALS['paused'])); }
function ws_site_keeper_administrators() { return array(7, 8); }
function ws_flow_start_missed($flow) { if (!$GLOBALS['mail_works']) { return 0; } $GLOBALS['mails'][] = $flow['owner_id']; return 40 + count($GLOBALS['mails']); }
function ws_assist_area_of($type) { return array('page' => 'page_info', 'comment' => 'comments')[$type] ?? ''; }
function ws_assist_pn_publishes() { return false; }
function ws_assist_change_fields($change) { return array_column(json_decode($change['fields'], true), 'name'); }
define('WS_KEEPER_SKIPS_ROW', 'skips');
foreach (array('ws_keeper_skips', 'ws_keeper_skip', 'ws_keeper_wake_skipped') as $name) { eval(pg_test_function_text('includes/workspace/site_keeper_week.php', $name)); }
eval(preg_replace('/^\s*require_once\(.*$/m', '', substr((string) file_get_contents($pg_dir . '/includes/workspace/site_keeper_rights_look.php'), 5)));
function job($id, $age, $type, $change = '') { $GLOBALS['pdo']->exec("INSERT INTO ws_assist_jobs VALUES ($id, 'd_a', 900, 0, " . ($GLOBALS['now'] - $age * 86400) . ")"); $GLOBALS['pdo']->exec("INSERT INTO ws_assist_items VALUES ($id, '$type')"); if ($change !== '') { $GLOBALS['pdo']->exec("INSERT INTO ws_ai_changes VALUES ($id, '$type', 'update', '[{\"name\":\"$change\"}]')"); } }
$out = array();
PHP
		. "\n" . $script . "\n" . 'echo json_encode($out);');

	if ($ran !== null) {
		pg_assert_false(is_array($ran) && isset($ran['error']), substr((string) ($ran['error'] ?? ''), 0, 900));
	}

	return $ran;
}

// "Skip" holds the one wake it stands beside, can be taken back, and is asked
// with the time the start was due.
function test_site_keeper_week_skips_one_wake()
{
	$out = site_keeper_week_test_run('
		$held = function ($at, $fill = array(), $late = 60) { return ws_keeper_wake_skipped("a", array("next_run_at" => $at), $fill, $at + $late); };
		$out[] = array(ws_keeper_skip("else", "a", $now + 50, true, $now)["ok"], ws_keeper_skip("admin", "a", $now + 51, true, $now)["ok"], ws_keeper_skip("admin", "b", $now + 50, true, $now)["ok"]);
		$out[] = array(ws_keeper_skip("admin", "a", $now + 50, true, $now)["ok"], $held($now + 50), $held($now + 90), ws_keeper_wake_skipped("b", array("next_run_at" => $now + 50), array(), $now + 60), ws_keeper_wake_skipped("a", array(), array(), $now + 60));
		$out["other"] = array($held($now + 50, array(), 0), $held($now + 50, array(), -1), $held($now + 50, array("event" => "order.created")), $held($now + 50, array("by_hand" => true)), $held($now + 50, array("start_key" => "wake:7")), $held($now + 50, array("event" => "", "by_hand" => false, "start_key" => "")));
		ws_keeper_skip("admin", "a", $now + 90, true, $now + 3 * $day); $out[] = array($held($now + 50), $held($now + 90));
		ws_keeper_skip("admin", "a", $now + 90, false, $now); $out[] = $held($now + 90);
		ws_keeper_skip("admin", "a", $now + 90, true, $now); $keeper["id"] = 4; $out[] = $held($now + 90);');

	if ($out !== null) {
		// Only the start at its own time: an event, a single wake or a person
		// comes through the same row, whose next time is still ahead.
		pg_assert_same(array(true, false, false, false, false, true), $out['other']);
		unset($out['other']);
		pg_assert_same(array(array(false, false, false), array(true, true, false, false, false), array(false, true), false, false), $out);
	}
}

// Every 90 days, once, not for a young permission or a paused keeper; what
// could not be told is tried again.
function test_site_keeper_week_the_permission_grows_old()
{
	$out = site_keeper_week_test_run('
		job(1, 100, "comment"); job(2, 5, "page", "title");
		$look = ws_keeper_rights_look($keeper, $now); $out["look"] = array($look["due"], $look["unused"]);
		$paused = array("a" => $now - 91 * $day); $out["paused"] = ws_keeper_rights_look($keeper, $now)["unused"]; $paused = array("a" => $now - 5); $out["fresh"] = ws_keeper_rights_look($keeper, $now)["unused"] === $look["unused"];
		$mail_works = false; $out["tell"][] = ws_keeper_rights_look_tell($now); $mail_works = true;
		$keeper["paused"] = 1; $out["tell"][] = ws_keeper_rights_look_tell($now); unset($keeper["paused"]);
		$out["tell"][] = ws_keeper_rights_look_tell($now); $out["tell"][] = ws_keeper_rights_look_tell($now + 89 * $day); $out["tell"][] = ws_keeper_rights_look_tell($now + 90 * $day);
		ws_keeper_rights_looked($keeper, $now + 90 * $day, 30); $out["tell"][] = ws_keeper_rights_look_tell($now + 119 * $day); $out["tell"][] = ws_keeper_rights_look_tell($now + 120 * $day);
		$keeper["allowed_at"] = $now + 119 * $day; $young = ws_keeper_rights_look($keeper, $now + 160 * $day - 20 * $day); $out["young"] = array($young["due"], $young["unused"]); $out["mails"] = $mails; $out["told"] = ws_keeper_rights_look_told(ws_keeper_text_now(WS_KEEPER_RIGHTS_LOOK_ROW));');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(true, array('duties' => array('a' => array('areas' => array('comments' => 'off'), 'reads' => array('order'))))), $out['look'], 'what was used before these 90 days counts as unused');
	pg_assert_same(array('duties' => array('a' => true)), $out['paused']);
	pg_assert_same(true, $out['fresh']);
	pg_assert_same(array(false, false, true, false, true, false, true), $out['tell']);
	pg_assert_same(array(false, array()), $out['young']);
	pg_assert_same(array(7, 8, 7, 8, 7, 8), $out['mails'], 'every administrator, each time');
	pg_assert_same(array(41, 42, 43, 44, 45, 46), $out['told'], 'the lines of every look, a change of the days between them loses none');
}
