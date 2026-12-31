<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the upkeep of the Site keeper's notebook (site_keeper_upkeep.php)
 * and the lesson of an Undo (site_keeper_lesson.php): which lines go and why,
 * how often, what a new keeper finds, and which kind of change is paused.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/site_keeper_notebook_run.php');

// Repeats, replaced lines, closed and gone matters go; a decision, how far a
// run looked and a lesson stay.
function test_site_keeper_upkeep_takes_out_what_no_longer_holds()
{
	$out = site_keeper_notebook_run('
		$gone = array("order:5"); $n = 0;
		$put = function ($kind, $text, $about = "", $record = "", $outside = false, $job = 1) { return ws_keeper_line_write(array("page" => "orders", "about" => $about, "text" => $text, "kind" => $kind, "record" => $record, "outside" => $outside, "job" => $job), "ai", 2000); };
		$put("decided", "No parcel on Sunday", "", "", true); $put("decided", "No parcel on SUNDAY");
		$put("way", "Steps one"); $put("way", "Steps two");
		$put("waits", "Parcel A", "a"); $put("waits", "Parcel B", "a"); $put("decided", "Asked the owner", "a");
		$put("waits", "Closed one", "", "order:8"); $put("decided", "Closed, refunded", "", "order:8"); $put("waits", "Open one", "", "order:7");
		$put("waits", "Gone one", "", "order:5"); $put("seen", "Until gone one", "", "order:5");
		$put("lesson", "Undone", "page.update", "order:5", false, 1); $put("lesson", "Undone", "page.update", "order:5", false, 2);
		$out["count"] = ws_keeper_upkeep(700000); $out["left"] = page("orders"); $out["why"] = removed();
		$out["again"] = ws_keeper_upkeep(700001);
		$out["figures"] = ws_keeper_notebook_figures(ws_site_keeper(), 700000, 700001); $out["later"] = ws_keeper_notebook_figures(ws_site_keeper(), 700001, 700002)["cleaned"];');

	if ($out === null) {
		return;
	}

	pg_assert_same(5, $out['count']);
	pg_assert_same(array('No parcel on Sunday', 'Steps two', 'Parcel B', 'Asked the owner', 'Closed, refunded', 'Open one', 'Until gone one', 'Undone', 'Undone'), $out['left']);
	pg_assert_same(array('No parcel on SUNDAY' => 'repeat', 'Steps one' => 'replaced', 'Parcel A' => 'replaced', 'Closed one' => 'closed', 'Gone one' => 'gone'), $out['why']);
	pg_assert_same(0, $out['again']);
	pg_assert_same(array(5, array('orders' => true), array('orders' => array('Page · Update'))), array($out['figures']['cleaned'], $out['figures']['ways'], $out['figures']['paused']));
	pg_assert_same(0, $out['later']);
}

// Once a week; a removed duty's page goes but for its lessons, which only a
// person takes out, and nothing goes for a record that cannot be read while the keeper is paused.
function test_site_keeper_upkeep_runs_weekly_and_knows_the_duties()
{
	$out = site_keeper_notebook_run('
		$put = function ($page, $kind, $text, $record = "") { ws_keeper_line_write(array("page" => $page, "about" => "", "text" => $text, "kind" => $kind, "record" => $record, "outside" => false, "job" => 1), "ai", 2000); };
		$gone = array("order:5"); $put("orders", "waits", "Gone", "order:5"); $put("blog", "lesson", "Undone"); $put("blog", "seen", "Until 7"); $put("", "seen", "Common");
		$allowed = array(duty("orders"));
		keeper($allowed, array("permission" => "broken")); $out[] = ws_keeper_upkeep(700000);
		keeper($allowed, array("state" => "paused")); $out[] = ws_keeper_upkeep(700000 + 7 * 86400 - 1); $out[] = ws_keeper_upkeep(700000 + 7 * 86400); $out[] = removed();
		keeper($allowed); $out[] = ws_keeper_upkeep(700000 + 14 * 86400); $out[] = page(""); $out[] = page("blog");');

	if ($out !== null) {
		pg_assert_same(array(0, 0, 1, array('Until 7' => 'duty'), 1, array('Common'), array('Undone')), $out);
	}
}

// A keeper set up after another one starts with an empty notebook, and what
// the ended one left goes 30 days later by the memory's sweep.
function test_site_keeper_upkeep_leaves_a_new_keeper_nothing()
{
	$out = site_keeper_notebook_run('
		say(job("blog"), array("text" => "The old keeper\'s"));
		keeper(array(duty("blog")), array("id" => 2, "created_at" => 5000)); $out["new"] = page("blog");
		say(job("blog"), array("text" => "The new one\'s"), 6000); ws_keeper_upkeep(7000);
		$out["rows"] = db_items("SELECT text, expires_at FROM ws_channel_memory");
		keeper(array(duty("blog")), array("id" => 2, "living" => null, "state" => "ended", "created_at" => 5000)); ws_keeper_upkeep(8000);
		$out["ended"] = array_map("intval", db_values("SELECT expires_at FROM ws_channel_memory"));');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(), $out['new']);
	pg_assert_same(array(7000, 0), array((int) $out['rows'][0]['expires_at'], (int) $out['rows'][1]['expires_at']));
	pg_assert_same(array(7000, 8000), $out['ended']);
}

// One lesson a run and kind of change; undone in two runs it is paused in
// that duty alone, and a deleted lesson ends the pause.
function test_site_keeper_lesson_pauses_a_change_undone_twice()
{
	$out = site_keeper_notebook_run('
		$change = function ($job, $record, $type = "page", $action = "update") { return array("record_type" => $type, "action" => $action, "record_id" => $record, "assist_job_id" => $job); };
		$one = job("blog"); $two = job("blog"); $state = function () { return array(ws_keeper_paused("blog", "page", "update"), ws_keeper_paused("blog", "page", "create"), ws_keeper_paused("orders", "page", "update")); };
		$first = ws_keeper_lesson($admin, $change($one, 3), 2000); $out["same"] = ws_keeper_lesson($admin, $change($one, 4), 2000) === $first;
		$out["none"] = array(ws_keeper_lesson(array("id" => PG_SITE_KEEPER_ID), $change($two, 3), 2000), ws_keeper_lesson($admin, $change(job("blog", array(), array("actor_id" => 5)), 3), 2000), ws_keeper_lesson($admin, $change(job("gone"), 3), 2000), ws_keeper_lesson($admin, $change(0, 3), 2000));
		$out["once"] = $state();
		keeper(array(duty("orders"), duty("blog")), array("state" => "paused"));
		$second = ws_keeper_lesson($manager, $change($two, 3), 2000); $out["twice"] = $state();
		keeper(array(duty("orders"), duty("blog")));
		$out["held"] = array(isset(say(job("blog"), array("text" => "", "drop" => array($first, $second)))["ok"]), ws_keeper_upkeep(700000), count(page("blog")));
		$pdo->exec("INSERT INTO ws_ai_changes VALUES (31, \'page\', \'update\', 3, $two, \'undone\', 2)");
		$out["why"] = array(ws_keeper_lesson_why($admin, 31, "Not mine")["ok"], ws_keeper_lesson_why($manager, 31, "Call 0532 123 45 67")["ok"], ws_keeper_lesson_why($manager, 31, "The title was chosen by the owner")["ok"]);
		$out["text"] = page("blog");
		ws_keeper_notebook_delete($admin, $first); $out["deleted"] = $state();');

	if ($out === null) {
		return;
	}

	pg_assert_true($out['same']);
	pg_assert_same(array(0, 0, 0, 0), $out['none']);
	pg_assert_same(array(false, false, false), $out['once']);
	pg_assert_same(array(true, false, false), $out['twice']);
	pg_assert_same(array(true, 0, 2), $out['held']);
	pg_assert_same(array(false, false, true), $out['why']);
	pg_assert_same('A person undid this change: Page · Update. The title was chosen by the owner', $out['text'][1]);
	pg_assert_same(array(false, false, false), $out['deleted']);
}

// An Undo and the hourly job reach it, each loading its file itself.
function test_site_keeper_upkeep_and_lesson_are_reached()
{
	$undo = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/agent_tiers.php');
	$at = strpos($undo, 'function ws_agent_undo_said(');
	pg_assert_true(strpos($undo, 'site_keeper_lesson.php', $at) < strpos($undo, 'ws_keeper_lesson($viewer, $change, time())', $at));
	pg_assert_true(strpos($undo, 'ws_keeper_lesson(', $at) < strpos($undo, 'if (!$channel)', $at), 'before the way out of a change on a task');

	$job = (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace_recurring_job.php');
	pg_assert_true(strpos($job, 'site_keeper_upkeep.php\'') < strpos($job, 'ws_keeper_upkeep(time())'));
	pg_assert_true(strpos($job, 'ws_memory_sweep()') < strpos($job, 'ws_keeper_upkeep(time())'));
}

// The gate lowers a paused kind to reading, and the run's record says why;
// only a keeper's run is offered the notebook's tool.
function test_site_keeper_upkeep_the_gate_and_the_tools()
{
	$gate = pg_test_function_source('ws_assist_gate');
	$at = strpos($gate, "ws_keeper_paused(\$duty['key'], \$type, \$action) ? ws_assist_level_min(\$allowed, 'read')");
	pg_assert_true(($at !== false) && ($at < strpos($gate, 'return ws_keeper_gate_level($allowed')), 'before the level is worked out');
	pg_assert_contains("? 'undone'", pg_test_function_source('ws_keeper_tell_not_done'));

	$tools = pg_test_function_source('ws_assist_job_tools');
	pg_assert_true(strpos($tools, 'if (!$keeper) {') < strpos($tools, 'ws_keeper_note_tool()'));
	pg_assert_true(strpos($tools, 'ws_assist_second_is($row)') < strpos($tools, 'ws_keeper_note_tool()'), 'the second pair of eyes reads only');
	pg_assert_false(strpos(pg_test_function_source('ws_assist_tools'), 'keeper_note'));
}

// A held change of a kind undone in two runs: the card names the pause, by the
// gate's own lines, and the permission where that no longer holds the change.
function test_site_keeper_upkeep_the_pause_is_the_reason_of_a_held_change()
{
	$gate = pg_test_function_source('ws_assist_gate');
	$from = strpos($gate, 'if ($duty && $change');
	$pause = substr($gate, $from, strpos($gate, "\$facts['person'] = ", $from) - $from);
	$plain = function ($source) {
		return preg_replace('~require_once\([^;]*;~', '', $source);
	};
	// What is asked after the gate answers first: the change got past it.
	$out = site_keeper_notebook_run('
		function ws_keeper_duty_of($keeper, $job) { return array("key" => "blog"); }
		function ws_flow_run_open($status) { return true; }
		function ws_keeper_held_now() { return 0; }
		function ws_keeper_publish_after_words($job, $change) { return false; }
		function ws_assist_change_fields($change) { return array("title"); }
		function asked_next($key) { return "asked next"; }
		function ws_assist_gate($job, $type, $action, $id, $fields) { $duty = array("key" => "blog"); $change = true; $allowed = $GLOBALS["holds"] ? "apply" : "read"; ' . $plain($pause) . ' return $allowed; }
		' . str_replace('ws_site_keeper_assistant_refusal(', 'asked_next(', $plain(pg_test_function_source('ws_keeper_apply_why'))) . '
		$pdo->exec("CREATE TABLE IF NOT EXISTS ws_flow_runs (id INTEGER, status TEXT)");
		$change = array("id" => 9, "record_type" => "page", "action" => "update", "record_id" => 5, "fields" => "[]");
		$held = job("blog");
		$pdo->exec("ALTER TABLE ws_assist_jobs ADD status TEXT");
		$pdo->exec("UPDATE ws_assist_jobs SET status = \'running\'");
		$why = function ($holds = true) use ($change, $held) { $GLOBALS["holds"] = $holds; return ws_keeper_apply_why(array("run_id" => 1) + ws_assist_job($held), $change, 3000); };
		ws_keeper_lesson($admin, array("assist_job_id" => job("blog")) + $change, 2000);
		$out["one"] = $why();
		$last = ws_keeper_lesson($admin, array("assist_job_id" => job("blog")) + $change, 2100);
		$out["two"] = $why(); $out["taken away"] = $why(false);
		$out["deleted"] = array(ws_keeper_notebook_delete($admin, $last)["ok"] ?? null, $why());');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('one' => 'assistant', 'two' => 'undone', 'taken away' => 'permission', 'deleted' => array(true, 'assistant')), $out);
}

// "Good" and "Not like this" are lines the later runs read; they pause
// nothing, and one press a morning does not fill the page.
function test_site_keeper_upkeep_a_run_is_judged()
{
	$out = site_keeper_notebook_run('
		$ended = function ($config = array()) use ($pdo) { $id = job("blog", $config); $pdo->exec("UPDATE ws_assist_jobs SET finished_at = 1500 WHERE id = $id"); return $id; };
		$one = $ended(); $two = $ended(); $three = $ended(array("opened" => array("order:7")));
		$out["not ended"] = ws_keeper_judge($admin, job("blog"), true, "", 2000)["ok"]; $out["manager"] = ws_keeper_judge($manager, $one, true, "", 2000)["ok"]; $out["gone"] = ws_keeper_judge($admin, 99, true, "", 2000)["ok"];
		$out["no words"] = ws_keeper_judge($admin, $one, false, " ", 2000)["ok"]; $out["a name"] = ws_keeper_judge($admin, $three, false, "Do not write to Ayşe Yılmaz", 2000)["ok"];
		$out["good"] = array(ws_keeper_judge($admin, $one, true, "", 2000)["ok"], ws_keeper_judge($admin, $two, true, "", 2100)["ok"], page("blog"));
		$out["bad"] = array(ws_keeper_judge($admin, $two, false, "Shorter titles", 2200)["ok"], ws_keeper_judge($admin, $three, false, "Fewer links", 2300)["ok"], page("blog"));
		$out["paused"] = ws_keeper_paused_of(ws_keeper_lines(ws_site_keeper(), "blog"));
		say(job("blog"), array("text" => "New", "drop" => array_column(ws_keeper_lines(ws_site_keeper(), "blog"), "id"))); $out["stays"] = count(page("blog"));');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(false, false, false, false, false), array($out['not ended'], $out['manager'], $out['gone'], $out['no words'], $out['a name']));
	pg_assert_same(array(true, true, array('A person found this run good')), $out['good'], 'a second good takes the place of the first');
	pg_assert_same(array(true, true, array('A person said of this run: not like this: Shorter titles', 'A person said of this run: not like this: Fewer links')), $out['bad'], 'the same run judged anew');
	pg_assert_same(array(), $out['paused']);
	pg_assert_same(3, $out['stays'], 'a run takes none of them out');
}
