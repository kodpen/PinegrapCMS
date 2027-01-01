<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Runs" on the Site keeper's screen (includes/workspace/
 * site_keeper_runs.php): the list and its next part, what woke a run, that
 * only a run of this keeper opens, and where the reason of an Undo goes.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_runs.php');
require_once(__DIR__ . '/helpers/php_run.php');

function site_keeper_runs_test_run($id, $more = array())
{
	return $more + array('id' => $id, 'node_id' => 'd_a1', 'status' => 'done', 'outcome' => 'nothing', 'proposed' => 0, 'applied' => 0, 'error' => '', 'tokens_in' => 0, 'tokens_out' => 0, 'created_at' => 1000, 'started_at' => 0, 'finished_at' => 0);
}

function test_site_keeper_runs_list_names_the_duty_and_goes_on()
{
	$names = array('a1' => '<b>Watch</b>', 'b2' => 'Orders');
	$html = ws_keeper_runs_html(array(site_keeper_runs_test_run(9, array('outcome' => 'failed', 'status' => 'failed')), site_keeper_runs_test_run(8, array('node_id' => 'd_gone'))), $names);

	pg_assert_contains('&lt;b&gt;Watch&lt;/b&gt;', $html);
	pg_assert_same(false, strpos($html, '<b>Watch'));
	pg_assert_contains(h(lang('A duty that is no longer there')), $html);
	pg_assert_contains(h(lang('Failed')), $html);
	pg_assert_same(array(2, 0, 1), array(substr_count($html, 'data-ws-keeper-run="'), substr_count($html, 'data-ws-keeper-older'), substr_count($html, 'data-ws-keeper-runs-of')));

	$many = ws_keeper_runs_rows_html(array_map('site_keeper_runs_test_run', range(60, 60 - WS_KEEPER_RUNS_SHOWN)), $names);
	pg_assert_same(WS_KEEPER_RUNS_SHOWN, substr_count($many, 'data-ws-keeper-run="'), 'the one more only says that there are more');
	pg_assert_contains('data-ws-keeper-runs="' . (61 - WS_KEEPER_RUNS_SHOWN) . '"', $many);

	$none = ws_keeper_runs_html(array(), $names);
	pg_assert_contains(h(lang('No run yet. Each run stands here with what it read, changed and left.')), $none);
	pg_assert_same(false, strpos($none, '<select'));
	pg_assert_same(false, strpos(ws_keeper_runs_html(array(site_keeper_runs_test_run(9)), array('a1' => 'One')), '<select'), 'one duty has nothing to choose');
}

// A run taken back says so in the list too, and one of another year carries it.
function test_site_keeper_runs_list_says_what_stands_and_when()
{
	$row = function ($more) {
		return ws_keeper_runs_rows_html(array(site_keeper_runs_test_run(9, $more)), array('a1' => 'Watch'));
	};
	$changed = array('outcome' => 'changed', 'proposed' => 2, 'applied' => 2);

	pg_assert_contains(h(lang('Undone')), $row($changed + array('undone' => 2)));
	pg_assert_same(array('applied' => 1, 'undone' => 1), ws_keeper_run_stands(array('applied' => 2, 'undone' => 1)));
	pg_assert_same(false, strpos($row($changed), h(lang('Undone'))));

	$now = mktime(16, 5, 0, 3, 4, (int) date('Y'));
	$before = mktime(16, 5, 0, 12, 24, (int) date('Y') - 1);
	pg_assert_same(array(pg_short_time_text($now, 'day_and_time'), pg_short_time_text($before, 'date_and_time')), array(ws_keeper_run_time($now), ws_keeper_run_time($before)));
	pg_assert_contains((string) (date('Y') - 1), $row(array('started_at' => $before)));
}

function test_site_keeper_runs_open_the_one_a_link_leads_to()
{
	$names = array('a1' => 'Watch');
	$runs = array(site_keeper_runs_test_run(9), site_keeper_runs_test_run(8));

	$in = ws_keeper_runs_html($runs, $names, $runs[1]);
	pg_assert_same(array(2, 1), array(substr_count($in, 'data-ws-keeper-run="'), substr_count($in, 'data-ws-keeper-run="8" open')));

	$older = ws_keeper_runs_html($runs, $names, site_keeper_runs_test_run(3));
	pg_assert_same(3, substr_count($older, 'data-ws-keeper-run="'));
	pg_assert_true(strpos($older, 'data-ws-keeper-run="3" open') < strpos($older, 'data-ws-keeper-run="9"'));
	pg_assert_same(false, strpos(ws_keeper_runs_html($runs, $names), ' open'));
}

function test_site_keeper_runs_say_what_woke_them()
{
	pg_assert_same(array(lang('Woken at its time'), lang('Woken by an event on the site'), lang('Woken by a wake it had set itself'), '', ''), array_map('ws_keeper_run_woke', array('at:5:1798470000', 'event:order:12', 'wake:8', 'person', '')));
}

// A run's number comes from the browser: one of a person's flow, a trial and
// one of the keeper before are not found.
function test_site_keeper_runs_acts_ask_whose_run_it_is()
{
	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); $calls = array();' . "\n" . <<<'PHP'
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function h($text) { return $text; }
function ws_action_ok($data) { return array('ok') + $data; }
function ws_action_error($message) { return $message; }
function pg_user_id_is_keeper($id) { return (int) $id === 77; }
function ws_site_keeper() { return array('living' => true, 'created_at' => 500); }
function ws_site_keeper_offered() { return true; }
function ws_assist_job($id) { $of = array(1 => array(77, 0, 900), 2 => array(5, 0, 900), 3 => array(77, 1, 900), 4 => array(77, 0, 400)); return isset($of[$id]) ? array('id' => $id, 'actor_id' => $of[$id][0], 'trial' => $of[$id][1], 'created_at' => $of[$id][2], 'status' => 'done', 'outcome' => 'changed', 'proposed' => 2, 'applied' => 2) : null; }
function db_value($sql) { return 2; }
function ws_assist_card_state($run) { return $run['status']; }
function ws_assist_job_pill($job, $state, $counts) { return $counts['applied'] . '/' . $counts['undone']; }
function ws_assist_undo_run($viewer, $id) { $GLOBALS['calls'][] = array('undo', $id); return array('ok' => $GLOBALS['works'], 'error' => 'Nothing', 'text' => '2 undone.'); }
function ws_keeper_lesson_why($viewer, $id, $why) { $GLOBALS['calls'][] = array('why', $id, $why); return array('ok' => true, 'error' => ''); }
function ws_keeper_lines($keeper) { return array(array('kind' => 'lesson', 'job' => 1, 'about' => 'page.update'), array('kind' => 'lesson', 'job' => 6, 'about' => 'page.delete')); }
function db_items($sql) { return $GLOBALS['undone']; }
PHP
	. "\n" . str_replace('function ws_keeper_run_html(', 'function ws_keeper_run_html_real(', preg_replace('/^<\?php|^\s*require_once\([^;]*\);$/m', '', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_runs.php'))) . "\n" . <<<'PHP'
function ws_keeper_run_html($viewer, $keeper, $job, $offered) { return 'run ' . $job['id']; }
$works = true; $viewer = array('id' => 3); $out = array();
$undone = array(array('id' => 31, 'record_type' => 'page', 'action' => 'update'), array('id' => 32, 'record_type' => 'page', 'action' => 'update'), array('id' => 33, 'record_type' => 'page', 'action' => 'delete'));
foreach (array(1, 2, 3, 4, 5, array(1)) as $key) { $out[] = ws_keeper_runs_action('ws_site_keeper_run_undo', $viewer, array('key' => $key)); }
$out[] = ws_keeper_runs_action('ws_site_keeper_run', $viewer, array('key' => '1'));
$out[] = ws_keeper_runs_action('ws_site_keeper_run_why', $viewer, array('key' => 1, 'value' => 'Too dear'));
$undone = array(); $out[] = ws_keeper_runs_action('ws_site_keeper_run_why', $viewer, array('key' => 1, 'value' => 'Too dear'));
$out[] = ws_keeper_runs_action('ws_site_keeper_run_why', $viewer, array('key' => 1, 'value' => '  '));
$works = false; $out[] = ws_keeper_runs_action('ws_site_keeper_run_undo', $viewer, array('key' => 1));
echo json_encode(array($out, $calls));
PHP
	);

	if ($ran === null) {
		return;
	}

	$gone = 'That job could not be found.';
	pg_assert_same(array(array('ok', 'html' => 'run 1', 'said' => '2 undone.', 'state' => '0/2'), $gone, $gone, $gone, $gone, $gone, array('ok', 'html' => 'run 1', 'said' => '', 'state' => '0/2'), array('ok', 'html' => 'run 1', 'said' => 'The reason is in the notebook.', 'state' => '0/2'),
		'That line is no longer in the notebook.', 'Write the reason first.', 'Nothing'), $ran[0] ?? $ran);
	pg_assert_same(array(array('undo', 1), array('why', 32, 'Too dear'), array('undo', 1)), $ran[1] ?? null, 'one lesson a kind of change, of this run alone');
}

// Words taken out of a report, or a change that rested on nothing read, are
// no wish for a wider permission.
function test_site_keeper_runs_says_more_was_wanted_only_when_it_was()
{
	$line = function ($why, $kind = 'refused') {
		return array('kind' => $kind, 'values' => ($why === null) ? array() : array('why' => $why));
	};

	pg_assert_same(false, ws_keeper_run_wanted_more(array($line('unsaid'), $line('unread'), $line('ceiling', 'stopped'))));
	pg_assert_same(false, ws_keeper_run_wanted_more(array($line('twin'), $line('own_twin'), $line('dismissed'), $line('dismissed_twin'), $line('factless'))), 'what stands already or was turned down is no missing right');
	pg_assert_same(true, ws_keeper_run_wanted_more(array($line('unsaid'), $line(null))));
	pg_assert_same(true, ws_keeper_run_wanted_more(array($line('keeper_lists'))));
	pg_assert_same(false, ws_keeper_run_wanted_more(array()));
	pg_assert_contains('ws_keeper_run_wanted_more(', pg_test_function_source('ws_keeper_run_html'));
}

// The closing words name a record as their reader may read it.
function test_site_keeper_runs_words_name_their_records()
{
	require_once(__DIR__ . '/helpers/function_text.php');

	if (!function_exists('PgKeeperRunsTest\\ws_keeper_run_words')) {
		eval('namespace PgKeeperRunsTest; ' . pg_test_function_text('includes/workspace/site_keeper_runs.php', 'ws_keeper_run_words') . '
			function ws_refs_resolve($viewer, $tokens) { return array("form:727" => array("type" => "form", "id" => 727, "label" => "Spring <opening>", "known" => true),
				"page:5" => array("type" => "page", "id" => 5, "label" => "Page", "known" => false)); }');
	}

	$read = function ($words) {
		return \PgKeeperRunsTest\ws_keeper_run_words(array('id' => 1), $words);
	};

	pg_assert_same("Published, but not looked at: Spring <opening>; no answer.\n\nSeen: Page.", $read("Published, but not looked at: <#form:727>; no answer.\n\nSeen: <#page:5>."));
	pg_assert_same('Spring <opening> is up.', $read('Spring <opening> <#form:727> is up.'), 'a tag beside the title goes');
	pg_assert_same("No tag here.\n1 < 2", $read("No tag here.\n1 < 2"));
	pg_assert_contains('nl2br(h($summary))', pg_test_function_source('ws_keeper_run_html'), 'a title is text, never markup');
}
