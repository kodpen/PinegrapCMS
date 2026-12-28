<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Site keeper's hand-over (site_keeper_hand_over.php): one open
 * task a matter, whom the duty names, and what a task's text never holds.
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

/**
 * site_keeper_notebook_run() with the hand-over's file and stand-ins for the
 * tasks: $made and $notes are what was written, $tasks what stands.
 */
function site_keeper_hand_over_run($script, $alone = 'true')
{
	return site_keeper_notebook_run('
		define("WS_SITE_KEEPER_ALONE", ' . $alone . '); $made = array(); $notes = array(); $tasks = array(); $trial = 0;
		function ws_team_members() { return array(array("id" => 1, "name" => "Erdal Bey", "role" => 0), array("id" => 4, "name" => "Ada Deniz", "role" => 0), array("id" => 5, "name" => "Ali", "role" => 2)); }
		function pg_user_id_is_disabled($id) { return $id === 4; }
		function ws_task($id) { return $GLOBALS["tasks"][$id] ?? null; }
		function ws_task_create($viewer, $data) { $id = 100 + count($GLOBALS["made"]); $GLOBALS["made"][] = $data + array("by" => $viewer["id"]); $GLOBALS["tasks"][$id] = array("id" => $id, "status" => "todo"); return array("ok" => true, "task_id" => $id); }
		function ws_task_note_add($viewer, $task, $body, $app, $ask) { $GLOBALS["notes"][] = array($task["id"], $body, $ask); return array("ok" => true); }
		require_once $pg_dir . "/includes/workspace/site_keeper_hand_over.php";
		function hand($job, $args) { return ws_keeper_hand_over_run(ws_assist_job($job), $args + array("about" => "Late parcel", "saw" => "Nothing moved for a week"), 2000); }
	' . $script);
}

function test_site_keeper_hand_over_makes_one_open_task_a_matter()
{
	$out = site_keeper_hand_over_run('
		$opened = array("opened" => array("order:7", "order:8"));
		$out["first"] = hand(job("orders", $opened), array("records" => array("order:7"), "tried" => "Asked the carrier <@agent:3> <b>"));
		$out["again"] = hand(job("orders", $opened), array("about" => "Other words", "records" => array("order:7")));
		hand(job("orders", $opened), array("records" => array("order:8"))); hand(job("blog"), array()); hand(job("blog"), array("about" => "late parcel"));
		$tasks[100]["status"] = "done"; hand(job("orders", $opened), array("records" => array("order:7")));
		unset($tasks[103]); hand(job("orders", $opened), array("records" => array("order:7")));
		$out["made"] = $made; $out["notes"] = $notes; $out["log"] = array_column(ws_assist_log_lines(ws_assist_job(1)["log"]), "values");');

	if ($out === null) {
		return;
	}

	pg_assert_true(isset($out['first']['ok']) && isset($out['again']['ok']));
	pg_assert_same(5, count($out['made']), 'order 7, order 8, the blog, and order 7 anew after it was closed and after it was binned');
	pg_assert_same(array(100, 102), array_column($out['notes'], 0));
	pg_assert_same(false, $out['notes'][0][2], 'a note calls no assistant');
	pg_assert_same('Orders: Late parcel', $out['made'][0]['title']);
	pg_assert_same(array(1), $out['made'][0]['assignees'], 'the administrators whose accounts are open');
	pg_assert_contains('<#order:7>', $out['made'][0]['description']);
	pg_assert_false((bool) preg_match('/<@|<b>/', $out['made'][0]['description']));
	pg_assert_same(array(array('task' => 100, 'again' => false)), $out['log']);
}

// The duty's own words name whom; else the administrators.
function test_site_keeper_hand_over_finds_its_person()
{
	$out = site_keeper_hand_over_run('
		$people = ws_team_members(); $two = array_merge($people, array(array("id" => 9, "name" => "Ada Deniz")));
		foreach (array("Give it to ada deniz.", "Ask <@user:5> first", "Ali answers", "Ada Denizli knows") as $text) { $out[] = ws_keeper_hand_to($text, $people); }
		$out[] = ws_keeper_hand_to("Give it to Ada Deniz", $two);');

	if ($out !== null) {
		pg_assert_same(array(array(4), array(5), array(), array(), array()), $out);
	}
}

function test_site_keeper_hand_over_refuses()
{
	$out = site_keeper_hand_over_run('
		$job = job("orders", array("opened" => array("order:7"), "outside_words" => 1));
		$out["no"] = array(hand($job, array("saw" => "Ayşe Yılmaz waits")), hand($job, array("tried" => "Rang 0532 123 45 67")), hand($job, array("records" => array("order:9"))), hand($job, array("saw" => " ")), hand(job("orders", array(), array("actor_id" => 5)), array()));
		$out["made"] = count($made);
		for ($n = 0; $n < 4; $n++) { $out["many"] = hand($job, array("about" => "Matter " . $n)); }
		$out["count"] = count($made); $out["text"] = $made[0]["description"]; $out["title"] = $made[0]["title"];');
	$held = site_keeper_hand_over_run('$out["said"] = hand(job("blog"), array()); $out["made"] = count($made);', 'false');

	if ($out === null) {
		return;
	}

	foreach ($out['no'] as $said) {
		pg_assert_true(isset($said['error']), json_encode($said));
	}

	pg_assert_same(array(0, 3), array($out['made'], $out['count']));
	pg_assert_true(isset($out['many']['error']));
	pg_assert_contains('had read words from outside the team', $out['text']);
	pg_assert_same(array('Orders: A matter for a person', true), array($out['title'], strpos($out['text'], 'Matter 0') === 0), 'no visitor\'s words in the title');
	pg_assert_true(isset($held['said']['error']) && ($held['made'] === 0), 'no task while the keeper does nothing by itself');
}
