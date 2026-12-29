<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Rehearse" on the Site keeper's screens (includes/workspace/
 * site_keeper_rehearsal_screen.php): what stands there before the press, what
 * a rehearsal's short says, and what of its changes a person may read.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_rehearsal_screen.php');
require_once(__DIR__ . '/helpers/php_run.php');

function site_keeper_rehearsal_screen_test_found($more = array())
{
	return $more + array('ended' => true, 'failed' => false, 'error' => '', 'summary' => '', 'read' => array(), 'changes' => array(), 'mails' => 0, 'not_done' => array(), 'tokens' => 4200, 'month' => 126000);
}

// The person reads that nothing is changed before the press.
function test_site_keeper_rehearsal_screen_says_first_that_it_only_reads()
{
	$duty = ws_keeper_duty(array('key' => 'a', 'name' => '<b>Watch</b>', 'text' => 'Look', 'can' => true));
	$html = ws_keeper_rehearsal_place_html(array('id' => 1), $duty, null);

	pg_assert_true(strpos($html, h(lang('Does this duty once, now, over the last seven days. It only reads: it changes nothing and sends nothing. Its tokens count as yours.'))) < strpos($html, '<button'));
	pg_assert_contains('data-ws-keeper-rehearsal="a"', $html);
	pg_assert_contains('&lt;b&gt;Watch&lt;/b&gt;', $html);
	pg_assert_same(false, strpos($html, 'data-job'));
	pg_assert_same(false, strpos($html, ' disabled'));

	$open = ws_keeper_rehearsal_place_html(array('id' => 1), $duty, array('id' => 9, 'status' => 'running'));
	pg_assert_contains(' data-job="9"', $open, 'one under way as the page opens is asked for');
	pg_assert_contains(' disabled', $open);
	pg_assert_contains(h(ws_keeper_rehearsal_said(true, false)), $open);
}

function test_site_keeper_rehearsal_screen_tells_what_it_would_have_done()
{
	$none = ws_keeper_rehearsal_summary_html(site_keeper_rehearsal_screen_test_found(), 0, '', false);
	pg_assert_contains(h(lang('It would have changed nothing.')), $none);
	pg_assert_contains(pg_format_number(126000, 0), $none);
	pg_assert_same(false, strpos($none, 'alert'));

	// What it would have made counts beside its proposals.
	$three = ws_keeper_rehearsal_summary_html(site_keeper_rehearsal_screen_test_found(array('changes' => array(1, 2), 'mails' => 1)), 1, "A <b>word</b>\nmore", false);
	pg_assert_contains(h(lang(array('string' => 'It would have made {var:1} change{suffix:1}.', 'vars' => 3, 'suffix' => 's'))), $three);
	pg_assert_contains(h(lang(array('string' => 'It would have written to customers {var:1} time{suffix:1}.', 'vars' => 1, 'suffix' => ''))), $three);
	pg_assert_contains('A &lt;b&gt;word&lt;/b&gt;<br', $three);

	$bad = ws_keeper_rehearsal_summary_html(site_keeper_rehearsal_screen_test_found(array('failed' => true, 'error' => 'No <answer>.', 'not_done' => array('publish'))), 0, '', true);
	pg_assert_same(2, substr_count($bad, 'theme-warning'));
	pg_assert_contains('No &lt;answer&gt;.', $bad);
	pg_assert_contains(h(ws_keeper_named('publish')), $bad);
	pg_assert_contains(h(lang('It read records you may not open, so what it wrote is not shown.')), $bad);
}

// A record the person may not open shows no field of it.
function test_site_keeper_rehearsal_screen_keeps_hidden_what_is_hidden()
{
	$entry = array('record_html' => '', 'record_label' => 'A <record>', 'type_label' => 'Page', 'hidden' => false, 'fields' => array(array('label' => 'Title', 'to' => '<p>New & bold</p>'), array('label' => 'Text', 'to' => str_repeat('a', 500))));
	$html = ws_keeper_rehearsal_changes_html(array($entry));

	pg_assert_contains('A &lt;record&gt;', $html);
	pg_assert_contains('Title: New &amp; bold', $html);
	pg_assert_same(false, strpos($html, str_repeat('a', 201)));
	pg_assert_same(false, strpos(ws_keeper_rehearsal_changes_html(array(array('hidden' => true) + $entry)), 'Title'));
	pg_assert_same('', ws_keeper_rehearsal_changes_html(array()));
}

function test_site_keeper_rehearsal_screen_takes_the_chosen_channel_and_only_its_own_job()
{
	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); define("WS_ASSIST_TIME", 600);' . "\n" . <<<'PHP'
function lang($text) { return $text; }
function ws_action_ok($data) { return $data; }
function ws_action_error($message) { return $message; }
function ws_request_carry($step) { return $step(); }
function ws_scheduled_draft_int($value) { return is_scalar($value) ? (int) $value : 0; }
function ws_keeper_rehearse($viewer, $key, $now, $channel) { $GLOBALS['calls'][] = array($key, $channel); return array('ok' => $key !== '', 'error' => 'no', 'job_id' => 9); }
function ws_keeper_rehearsal($viewer, $job_id) { return ($viewer === 'other') ? null : array('ended' => false); }
function ws_assist_job($id) { return array('id' => $id, 'status' => $GLOBALS['status'], 'outcome' => '', 'started_at' => 1000, 'config' => '{}'); }
function ws_assist_job_stop($job, $why) { $GLOBALS['calls'][] = array('stop', $why); $GLOBALS['status'] = 'done'; }
function ws_assist_job_settle($id) { }
function ws_assist_kick_later() { $GLOBALS['calls'][] = array('kick'); }
PHP
	. "\n" . preg_replace('/^<\?php|^\s*require_once\([^;]*\);$/m', '', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_rehearsal_screen.php')) . "\n" . <<<'PHP'
$status = 'running'; $calls = array(); $out = array();
$out[] = ws_keeper_rehearsal_action('ws_site_keeper_rehearse', 'me', array('key' => 'a', 'channel_id' => '4'), 1100)['job'];
$out[] = ws_keeper_rehearsal_action('ws_site_keeper_rehearse', 'me', array('key' => array('a')), 1100);
$out[] = ws_keeper_rehearsal_action('ws_site_keeper_rehearsal', 'other', array('key' => '9'), 1100);
$out[] = ws_keeper_rehearsal_action('ws_site_keeper_rehearsal', 'me', array('key' => '9'), 1100)['open'];
$out[] = ws_keeper_rehearsal_action('ws_site_keeper_rehearsal', 'me', array('key' => '9'), 1601)['open'];
echo json_encode(array($out, $calls));
PHP
	);

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(9, 'no', 'That job could not be found.', true, false), $ran[0] ?? $ran);
	pg_assert_same(array(array('a', 4), array('', 0), array('kick'), array('stop', 'time')), $ran[1]);
}

function test_site_keeper_rehearsal_screen_acts_are_reachable()
{
	$panel = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');

	foreach (array('ws_site_keeper_rehearse', 'ws_site_keeper_rehearsal') as $action) {
		pg_assert_true(in_array($action, ws_keeper_screen_actions(), true), $action);
		pg_assert_contains("'" . $action . "'", $panel);
	}
}
