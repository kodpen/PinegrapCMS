<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The work card of a run of the Site keeper (site_keeper_run_card.php): posted
 * when there is something on it, none for a run that found nothing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/site_keeper_allowance_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_run_card.php');

function site_keeper_run_card_test_job($set = array())
{
	return $set + array('actor_id' => PG_SITE_KEEPER_ID, 'trial' => 0, 'assistant' => 'ai', 'config' => '{}');
}

function test_site_keeper_run_card_is_late_for_its_own_runs_alone()
{
	pg_assert_true(ws_keeper_card_late(site_keeper_run_card_test_job()));
	pg_assert_true(ws_keeper_card_late(site_keeper_run_card_test_job(array('assistant' => 'model:4'))));

	foreach (array('a person\'s flow' => array('actor_id' => 7), 'a trial' => array('trial' => 1), 'Claude' => array('assistant' => 'claude'), 'an agent' => array('assistant' => 'mcp:3'), 'a run a person asked for' => array('config' => '{"asked_by":7}')) as $who => $set) {
		pg_assert_false(ws_keeper_card_late(site_keeper_run_card_test_job($set)), $who);
	}
}

// No card needs both: the site's own reading that nothing came of the run,
// and the answer's plain no.
function test_site_keeper_run_card_none_for_a_run_that_found_nothing()
{
	$none = site_keeper_run_card_test_job(array('config' => '{"found":false}'));
	pg_assert_true(ws_keeper_card_none($none, 'nothing'));

	foreach (array('changed', 'question', 'partial', 'rejected', 'failed') as $outcome) {
		pg_assert_false(ws_keeper_card_none($none, $outcome), $outcome);
	}

	foreach (array('{"found":true}', '{}', '', '{"found":0}') as $config) {
		pg_assert_false(ws_keeper_card_none(site_keeper_run_card_test_job(array('config' => $config)), 'nothing'), $config);
	}
}

function test_site_keeper_run_card_asks_the_answer_whether_it_found_anything()
{
	$tools = array(array('function' => array('name' => 'answer', 'parameters' => array('properties' => (object) array('text' => array())))), array('function' => array('name' => 'fail', 'parameters' => array('properties' => (object) array()))));
	$with = ws_keeper_found_tools($tools);
	pg_assert_same(array('text', 'found'), array_keys((array) $with[0]['function']['parameters']['properties']));
	pg_assert_same(array(), array_keys((array) $with[1]['function']['parameters']['properties']));
}

// What the answer says is kept with the job; its card is posted once.
function test_site_keeper_run_card_is_posted_once_and_the_answer_is_kept()
{
	$out = site_keeper_allowance_test_run('
		$pdo->exec("ALTER TABLE ws_assist_jobs ADD COLUMN message_id INTEGER DEFAULT 0"); $pdo->exec("ALTER TABLE ws_assist_jobs ADD COLUMN channel_id INTEGER DEFAULT 5"); $posts = array();
		function ws_assist_config_change($id, $with) { db_q("UPDATE ws_assist_jobs SET config = ? WHERE id = ?", array(json_encode($with(json_decode(ws_assist_job($id)["config"], true))), $id)); }
		function ws_channel($id) { return array("id" => $id); }
		function ws_assist_card_post($job, $channel, $config) { $GLOBALS["posts"][] = array((int) $job["id"], $channel["id"], $config["assistant"], $config["flow_name"] ?? ""); db_q("UPDATE ws_assist_jobs SET message_id = 90 WHERE id = ?", array($job["id"])); return 90; }
		require_once PG_FUNCTIONS_DIR . "/includes/workspace/site_keeper_run_card.php";
		job($noon, 0, array("config" => json_encode(array("flow_name" => "Watch"))));
		foreach (array(array("found" => false), array("found" => false, "tell" => true), array("found" => "false"), array(), array("found" => true)) as $args) {
			ws_keeper_found_keep(array("assist_job_id" => 1, "note_text" => ""), $args); $out["found"][] = json_decode(ws_assist_job(1)["config"], true)["found"];
		}
		$out["ids"] = array(ws_keeper_card_post(1), ws_keeper_card_post(1)); $out["posts"] = $posts;');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(false, true, true, true, true), $out['found'] ?? $out);
	pg_assert_same(array(array(90, 90), array(array(1, 5, 'ai', 'Watch'))), array($out['ids'], $out['posts']));
}

// Where the card comes: with the first change, while the job waits, at its
// end, at a stop and at a start that failed.
function test_site_keeper_run_card_has_its_places()
{
	foreach (array('ws_assist_job_begin', 'ws_assist_job_end_with_run', 'ws_assist_deliver') as $name) {
		pg_assert_same(1, substr_count(pg_test_function_source($name), 'ws_keeper_card_post('), $name);
	}

	foreach (array('ws_assist_job_waits', 'ws_assist_job_ended') as $name) {
		pg_assert_contains($name . '(', pg_test_function_source('ws_assist_job_settle'));
		pg_assert_same(1, substr_count(pg_test_function_source($name), 'ws_keeper_card_post('), $name);
	}

	$deliver = pg_test_function_source('ws_assist_deliver');
	pg_assert_true(strpos($deliver, 'ws_keeper_card_post(') < strpos($deliver, 'ws_changes_store('), 'a change names its card');
	$finish = pg_test_function_source('ws_ai_finish_answer');
	pg_assert_true(strpos($finish, 'ws_keeper_found_keep(') < strpos($finish, 'ws_ai_deliver($row, $agreed'), 'the job ends in the delivery');
}
