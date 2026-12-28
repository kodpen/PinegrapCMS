<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Site keeper while its assistant's service does not answer
 * (includes/workspace/site_keeper_silent.php): such a run counts for no
 * pause, one mail goes out after a day, and an answer ends it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_silent.php');

function test_site_keeper_silent_an_answer_with_an_error_is_an_answer()
{
	foreach (array('Pinegrap AI answered with HTTP 503.', 'It timed out (HTTP 408).', 'Could not connect.', '') as $error) {
		pg_assert_same(false, ws_keeper_service_answered($error), $error);
	}

	pg_assert_same(true, ws_keeper_service_answered('The key was refused (HTTP 401).'));
}

function test_site_keeper_silent_the_mark_is_told_after_a_day_once()
{
	pg_assert_same(array('mark' => array('since' => 100, 'told' => 0), 'tell' => false), ws_keeper_silent_after(array(), true, 100, 1900));
	pg_assert_same(false, ws_keeper_silent_after(array('since' => 100, 'told' => 0), true, 86000, 86499)['tell']);
	pg_assert_same(true, ws_keeper_silent_after(array('since' => 100, 'told' => 0), true, 86400, 86500)['tell']);
	pg_assert_same(false, ws_keeper_silent_after(array('since' => 100, 'told' => 1), true, 86400, 96500)['tell']);
	pg_assert_same(array('since' => 0, 'told' => 0), ws_keeper_silent_after(array('since' => 100, 'told' => 1), false, 5, 9)['mark']);
}

// Hourly runs through a day and a half without an answer: no pause, one
// mail; two failures of the duty itself before still count after it.
function test_site_keeper_silent_an_outage_pauses_no_duty()
{
	$out = site_keeper_allowance_test_run('
		$run = function ($state, $at, $kind = "") { static $id = 0; $id++;
			job($at - 1800, 10, array("run_id" => $id, "started_at" => $at - 1800, "config" => json_encode(array("failed_by" => $kind))));
			ws_keeper_run_ended(array("id" => $id, "flow_id" => 1, "key" => "a"), $state, $at); };
		$run("failed", $noon); $run("failed", $noon + 1);
		for ($hour = 1; $hour <= 36; $hour++) { $run("failed", $noon + $hour * 3600, "provider"); if ($hour === 23) { $out["before"] = $mails; } }
		$out["mails"] = $mails; $out["paused"] = $paused; $out["marks"] = ws_keeper_stops(3)["stops"]["failed"];
		$out["silent"] = json_decode($config["ws_site_keeper_silent"], true);
		$run("done", $noon + 37 * 3600); $out["after"] = array(json_decode($config["ws_site_keeper_silent"], true), ws_keeper_stops(3)["stops"]["failed"]);
		$run("failed", $noon + 38 * 3600); $run("failed", $noon + 39 * 3600); $run("failed", $noon + 40 * 3600); $out["own"] = $paused;');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(), $out['before']);
	pg_assert_same(1, count($out['mails']), json_encode($out['mails']));
	pg_assert_contains('has answered no run for a day', $out['mails'][0]);
	pg_assert_same(array(array(), array('a' => 2)), array($out['paused'], $out['marks']));
	pg_assert_same(array(3, 1), array($out['silent']['keeper'], $out['silent']['told']));
	pg_assert_same(array(array('keeper' => 3, 'since' => 0, 'told' => 0), array()), $out['after']);
	pg_assert_same(array(1), $out['own'], 'three failures of its own pause it as before');
}

// A run whose time ran out counts as unanswered only while the service is
// held back after a failed call.
function test_site_keeper_silent_a_late_run_is_read_by_the_hold()
{
	$read = 'function held($hold, $error) { return array("hold_until" => $hold, "error" => $error); }';
	$out = site_keeper_allowance_test_run($read . '
		eval(str_replace(array("function ws_keeper_unanswered(", "ws_ai_config(true)"), array("function unanswered(", "\$GLOBALS[\"held\"]"), pg_test_function_text("includes/workspace/site_keeper_silent.php", "ws_keeper_unanswered"))); function ws_model_agent_id_of($assistant) { return 0; } function ws_keeper_service_answered($error) { return strpos($error, "HTTP 4") === 0; };
		$job = array("assistant" => "ai", "config" => json_encode(array("failed_by" => "limit")));
		foreach (array(held(0, ""), held(50, "HTTP 503"), held(50, "HTTP 401")) as $held) { $out[] = unanswered($job); }
		$out[] = unanswered(array("assistant" => "claude") + $job);');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(false, true, false, false), $out);
}
