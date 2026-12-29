<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests what a person asks of the Site keeper on its screen
 * (includes/workspace/site_keeper_asks.php): "Run now", "Tell the keeper",
 * the judgement of a run, how an urgent mail goes on, and which function of
 * the keeper each act reaches.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/delegation.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_running.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_asks.php');

function test_site_keeper_asks_start_a_duty_only_while_the_keeper_works()
{
	$duty = array('key' => 'a1', 'text' => 'Look', 'name' => '<i>Watch</i>', 'can' => true, 'wakes' => array(array('type' => 'at', 'repeat' => 'hourly', 'every' => 1)));
	$plan = array('duties' => array(ws_keeper_duty($duty), ws_keeper_duty(array('key' => 'b2', 'can' => false, 'cannot' => array('No')) + $duty)));
	$html = function ($live, $stops = array('paused' => array())) use ($plan) {
		$html = ws_keeper_duties_html(array('id' => 1), $plan, array(), array(), $stops, true, array(), 10000, $live);

		return array(substr_count($html, 'ws_site_keeper_run_now'), substr_count($html, 'ws_site_keeper_tell'), substr_count($html, '<option value="a1">&lt;i&gt;Watch'));
	};

	pg_assert_same(array(1, 1, 1), $html(array('a1', 'b2')), 'the duty that can be done, once');
	pg_assert_same(array(0, 0, 0), $html(array('b2')), 'a duty with no live flow is not offered: its start is refused');
	pg_assert_same(array(0, 0, 0), $html(array()), 'a paused keeper starts nothing');
	pg_assert_same('', ws_keeper_tell_html(array()));
	pg_assert_contains('maxlength="' . WS_KEEPER_ORDER_MAX . '"', ws_keeper_tell_html(array('a1' => 'Watch')));
}

// An act comes alone (api.php) and the page draws the cards alone, so the file
// brings what its functions stand on.
function test_site_keeper_asks_load_what_they_call()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_asks.php');

	foreach (array('fn/site_keeper_heartbeat', 'workspace/site_keeper_report', 'workspace/site_keeper_person', 'workspace/site_keeper_lesson', 'workspace/site_keeper_seen') as $file) {
		pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/" . $file . ".php');", $source);
	}
}

function test_site_keeper_asks_judge_only_a_run_that_ended()
{
	pg_assert_same('', ws_keeper_judge_html(array('id' => 7, 'finished_at' => 0), 'a1', ''), 'at work');
	pg_assert_same('', ws_keeper_judge_html(array('id' => 7, 'finished_at' => 9), '', ''), 'its duty is gone');

	$html = ws_keeper_judge_html(array('id' => 7, 'finished_at' => 9), 'a1', '<b>said</b>');
	pg_assert_same(array(1, 1), array(substr_count($html, 'data-ws-keeper-run-judge="1"'), substr_count($html, 'data-ws-keeper-run-judge="0"')));
	pg_assert_contains('&lt;b&gt;said', $html);
	pg_assert_contains(h(lang('It stands in the notebook, and the next runs of the duty read it.')), ws_keeper_judge_html(array('id' => 7, 'finished_at' => 9), 'a1', ''));
}

function test_site_keeper_asks_who_an_urgent_mail_goes_to()
{
	$now = mktime(12, 0, 0, 1, 4, 2027);
	$row = array('wait' => 90, 'away' => array('until' => mktime(0, 0, 0, 1, 9, 2027), 'deputy' => 'b@example.test'), 'mails' => array());

	pg_assert_same('', ws_keeper_seen_html(array(), $row, $now), 'nobody is mailed');

	$html = ws_keeper_seen_html(array('a@example.test', 'b@example.test'), $row, $now);
	pg_assert_contains(h(lang('Only an administrator of this site can mark it as seen, after signing in: at any other address it is read, and still goes on.')), $html);
	pg_assert_contains('value="90"', $html);
	pg_assert_contains('value="2027-01-08"', $html, 'the last day of it, not the midnight after');
	pg_assert_contains('<option value="b@example.test" selected>', $html);

	$over = ws_keeper_seen_html(array('a@example.test', 'b@example.test'), $row, mktime(12, 0, 0, 1, 9, 2027));
	pg_assert_same(array(false, false), array(strpos($over, 'value="2027-01-08"'), strpos($over, ' selected')), 'back again');
	pg_assert_same(false, strpos(ws_keeper_seen_html(array('a@example.test'), $row, $now), 'name="until"'), 'one address has no deputy');
}

function test_site_keeper_asks_reach_the_keepers_own_functions()
{
	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); $calls = array();' . "\n" . <<<'PHP'
function lang($text) { return $text; }
function ws_action_ok($data) { return isset($data['said']) ? 'said' : $data['url']; }
function ws_action_error($message) { return $message; }
function said($call, $more = array()) { $GLOBALS['calls'][] = $call; return $GLOBALS['answer'] + $more; }
function ws_keeper_run_for($viewer, $key, $order, $token, $now) { return said(array('run', $key, $order, $token), array('run_id' => 31)); }
function ws_keeper_seen_save($viewer, $wait, $until, $deputy, $now) { return said(array('seen', $wait, $until, $deputy)); }
function pg_keeper_beat_save($viewer, $on) { return said(array('beat', $on)); }
PHP
	. "\n" . preg_replace('/^<\?php|^\s*require_once\([^;]*\);$/m', '', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_asks.php')) . "\n" . <<<'PHP'
$answer = array('ok' => true, 'error' => '');
$out = array();
foreach (array(array('run_now', array('key' => 'a', 'order' => 'not sent', 'token' => 'the panel\'s', 'start_token' => 't')), array('tell', array('key' => 'a', 'order' => 'Look at it', 'start_token' => 'u')), array('tell', array('key' => 'a', 'order' => ' ')),
	array('tell', array('key' => 'a', 'order' => array('x'))), array('run_now', array('key' => array('a'))), array('seen', array('wait' => '60', 'until' => '', 'deputy' => 'x')), array('seen', array('wait' => '60')), array('beat', array('on' => true)), array('beat', array())) as $one) {
	$out[] = ws_keeper_asks_action('ws_site_keeper_' . $one[0], array(), $one[1], 5);
}
$answer = array('ok' => false, 'error' => 'no'); $out[] = ws_keeper_asks_action('ws_site_keeper_run_now', array(), array('key' => 'a'), 5);
echo json_encode(array($out, $calls));
PHP
	);

	if ($ran === null) {
		return;
	}

	$page = 'site_keeper.php';
	pg_assert_same(array('said', 'said', 'Write what it should do.', 'Write what it should do.', 'said', $page, $page, $page, $page, 'no'), $ran[0] ?? $ran);
	pg_assert_same(array(array('run', 'a', '', 't'), array('run', 'a', 'Look at it', 'u'), array('run', '', '', ''), array('seen', '60', '', 'x'), array('seen', '60', null, ''), array('beat', true), array('beat', false), array('run', 'a', '', '')), $ran[1] ?? null);
}

// `token` of a panel request is the CSRF token: pgTokenFetch() writes over it,
// so a mark sent under that name never arrives.
function test_site_keeper_asks_one_press_has_a_mark_that_arrives()
{
	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/site_keeper.js');

	pg_assert_contains('body.start_token = once(control, body);', $script);
	pg_assert_same(false, strpos($script, 'body.token'));
}

// What an act on a run answered stands in that run, not above the page.
function test_site_keeper_asks_answer_beside_the_run()
{
	$row = ws_keeper_runs_rows_html(array(array('id' => 7, 'node_id' => 'd_a1', 'run_id' => 3, 'status' => 'done', 'outcome' => 'done', 'started_at' => 9, 'created_at' => 9, 'finished_at' => 10, 'log' => '', 'undone' => 0, 'pending' => 0, 'proposed' => 0, 'applied' => 0)), array('a1' => 'Watch'));

	pg_assert_true(strpos($row, 'data-ws-keeper-run-body') < strpos($row, '<div role="status" data-ws-keeper-run-says></div></details>'));
}
