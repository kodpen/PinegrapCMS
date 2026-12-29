<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Site keeper's screen once something is allowed (includes/workspace/
 * site_keeper_running.php): when it is shown, what the band and a duty's row
 * say in each state, and that its acts reach the keeper's own functions.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_running.php');
require_once(__DIR__ . '/helpers/php_run.php');

function site_keeper_running_test_band($more = array(), $use = array())
{
	return ws_keeper_band_html($more + array('alone' => true, 'on' => true, 'name' => '<b>Writer</b>', 'trial' => '', 'waits' => false, 'offered' => true, 'lack' => null, 'stop' => '', 'next' => null, 'day' => 'Up to 300 tokens a day.', 'people' => null,
		'allowance' => $use + array('from' => 'setting', 'day' => 300, 'used' => 60, 'share' => 30)));
}

function site_keeper_running_test_duty($more = array())
{
	return ws_keeper_duty($more + array('key' => 'a1', 'text' => 'Look', 'name' => '<i>Watch</i>', 'can' => true, 'wakes' => array(array('type' => 'at', 'repeat' => 'hourly', 'every' => 1))));
}

// Where a keeper is no longer offered, what is allowed is still seen, so that
// it can be paused and taken away.
function test_site_keeper_running_is_seen_wherever_something_is_allowed()
{
	$plan = ws_keeper_plan(array('v' => WS_KEEPER_PLAN_VERSION, 'assistant' => 'ai', 'duties' => array(array('key' => 'a1', 'text' => 'Look', 'can' => true))));
	$keeper = array('id' => 3, 'living' => true, 'state' => 'set_up', 'assistant' => 'ai', 'share' => 30, 'permission' => array());
	$keeper['permission'] = array('v' => WS_KEEPER_PERMISSION_VERSION, 'rev' => 1) + ws_keeper_permission_propose($keeper, $plan, 1, 1000);
	$both = $keeper;
	$both['permission']['allowed'] = $plan;
	$view = function ($keeper, $step, $offered = true, $open = true) {
		return ws_keeper_screen_view(array('ready' => true, 'open' => $open, 'offered' => $offered), $keeper, $step);
	};

	pg_assert_same(array('allowed', 'allowed', '3', '2'), array($view($both, ''), $view($both, 'x'), $view($both, '3'), $view($both, '2')), 'a changed plan that waits does not hide the keeper');
	$asked = function ($step) use ($both) {
		return ws_keeper_screen_view(array('ready' => true, 'open' => true, 'offered' => true, 'asked' => true), $both, $step);
	};
	pg_assert_same(array('allowed', 'waiting', '1', '2'), array($asked(''), $asked('3'), $asked('1'), $asked('2')), 'nor does a question an agent still works on');
	pg_assert_same(array('allowed', 'allowed', 'offer', 'offer'), array($view($both, '', false), $view($both, '2', false), $view($keeper, '', false), $view(null, '', false)));
	pg_assert_same('offer', $view(array('living' => false) + $both, '', false), 'a removed keeper is none');
	pg_assert_same('closed', $view($both, '', false, false));
}

function test_site_keeper_running_band_says_its_state()
{
	$on = site_keeper_running_test_band();
	pg_assert_contains('&lt;b&gt;Writer&lt;/b&gt;', $on);
	pg_assert_contains('aria-valuenow="20"', $on);
	pg_assert_contains('data-ws-keeper-do="ws_site_keeper_state" checked', $on);
	pg_assert_same(0, substr_count($on, 'alert'));

	$paused = site_keeper_running_test_band(array('on' => false, 'trial' => '3 January', 'waits' => true, 'stop' => 'It is used up.'), array('used' => 900));
	pg_assert_same(4, substr_count($paused, 'class="alert'));
	pg_assert_same(false, strpos($paused, '" checked'));
	pg_assert_contains('aria-valuenow="100"', $paused, 'a run that finished its turn over the day does not break the bar');
	pg_assert_contains('is-high', $paused);
	pg_assert_contains('href="site_keeper.php?step=3"', $paused);
	pg_assert_same(false, strpos(site_keeper_running_test_band(array('waits' => true, 'offered' => false)), 'step=3'));

	// Not read is no day used up.
	pg_assert_same(false, strpos(site_keeper_running_test_band(array(), array('from' => 'unread', 'day' => 0)), 'progressbar'));
	pg_assert_contains('aria-valuenow="0"', site_keeper_running_test_band(array(), array('day' => 0, 'used' => 0)));
}

// "On" beside an assistant that cannot be called: the band says what it lacks
// and leads to where that is set.
function test_site_keeper_running_says_what_its_assistant_lacks()
{
	$ran = pg_test_php_run(<<<'PHP'
class S { public static $lack = ''; public static $house = array(); }
function lang($k) { return is_array($k) ? str_replace(array('{var:1}', '{var:2}'), $k['vars'], $k['string']) : $k; }
function pg_settings_return_url($pane, $section) { return $pane . '/' . $section; }
function ws_model_agent_row($id) { return ($id === 4) ? array('id' => 4, 'name' => 'Writer') : null; }
function ws_model_agent_missing($agent) { return S::$lack; }
function ws_ai_missing() { return S::$house; }
PHP
	. "\n" . pg_test_function_source('ws_keeper_running_lack') . "\n" . <<<'PHP'
$out = array('nothing' => ws_keeper_running_lack('model:4'), 'gone' => ws_keeper_running_lack('model:9'), 'house' => ws_keeper_running_lack('ai'));
S::$lack = 'Paste its key again.';
S::$house = array('Pinegrap AI is switched off.', 'No application is chosen.');
$out['key'] = ws_keeper_running_lack('model:4');
$out['house off'] = ws_keeper_running_lack('ai');
$out['agent'] = ws_keeper_running_lack('agent:4');
echo json_encode($out);
PHP
	);

	if ($ran !== null) {
		pg_assert_same(array('nothing' => null, 'gone' => null, 'house' => null,
			'key' => array('text' => 'Writer cannot answer yet: Paste its key again.', 'settings' => 'workspace_assistants/pgset-ws-agents'),
			'house off' => array('text' => 'Pinegrap AI is switched off.', 'settings' => 'workspace_assistants/pgset-ws-ai'), 'agent' => null), $ran);
	}

	$band = site_keeper_running_test_band(array('lack' => array('text' => '<b>Writer</b> has no key', 'settings' => 'welcome.php#settings/a'), 'stop' => 'It is used up.'));
	pg_assert_contains('&lt;b&gt;Writer&lt;/b&gt; has no key', $band);
	pg_assert_contains('href="welcome.php#settings/a"', $band);
	pg_assert_same(1, substr_count($band, 'class="alert'), 'one reason at a time, the one a person has to mend');
	pg_assert_contains("'lack'      => ws_keeper_running_lack((string) \$keeper['assistant'])", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_running.php'));
}

// The time comes from the engine's own rows; a duty a person or its failures
// paused keeps its row there and still does not wake.
function test_site_keeper_running_names_the_next_wake_of_what_can_wake()
{
	$wakes = array('a1' => 20000, 'b2' => 15000, 'c3' => 9000, 'gone' => 11000);
	$duties = array(array('key' => 'a1'), array('key' => 'b2'), array('key' => 'c3'), array('key' => 'd4'));

	pg_assert_same(array('b2' => 15000, 'a1' => 20000), ws_keeper_wakes_ahead($wakes, $duties, array(), 10000), 'the soonest first; one already due and one not allowed are left out');
	pg_assert_same(array('a1' => 20000), ws_keeper_wakes_ahead($wakes, $duties, array('b2' => 1), 10000));
	pg_assert_same(array(), ws_keeper_wakes_ahead(array(), $duties, array(), 10000));

	$said = h(lang(array('string' => 'Next wake: {var:1}', 'vars' => pg_short_time_text(20000))));
	pg_assert_contains($said, ws_keeper_duty_row_html(array('id' => 1), site_keeper_running_test_duty(), null, null, '', 20000, 10000));
	pg_assert_same(false, strpos(ws_keeper_duty_row_html(array('id' => 1), site_keeper_running_test_duty(), null, null, '', 0, 10000), $said));

	$band = site_keeper_running_test_band(array('next' => array('at' => 20000, 'name' => '<i>Watch</i>')));
	pg_assert_contains($said . ' · &lt;i&gt;Watch&lt;/i&gt;', $band);
	pg_assert_same(false, strpos(site_keeper_running_test_band(), 'ws-keeper-next'));
}

// With an assistant whose test does not hold no duty starts, for days: the
// band says so and promises no wake.
function test_site_keeper_running_says_that_its_assistant_does_not_pass()
{
	pg_assert_same(lang('Its assistant has not passed its test, or its model changed since, so no duty starts') . '.', ws_keeper_running_stop('assistant_unfit', array('from' => 'licence')));

	$screen = pg_test_function_source('ws_keeper_running_html');
	pg_assert_contains("ws_site_keeper_assistant_refusal((string) \$keeper['assistant']) !== ''", $screen);
	pg_assert_contains("\$unfit ? 'assistant_unfit' : ws_keeper_start_code(", $screen);
	pg_assert_contains('$ahead = $unfit ? array() : $ahead;', $screen, 'no wake is ahead that would start nothing');
}

function test_site_keeper_running_an_old_figure_is_no_failed_reading()
{
	pg_assert_same('', ws_keeper_running_stop('', array('from' => 'licence')));
	pg_assert_same('', ws_keeper_running_stop('allowance_unread', array('from' => 'licence')), 'the day has turned and nothing was asked yet');
	pg_assert_same(ws_keeper_stop_sentence('allowance_unread'), ws_keeper_running_stop('allowance_unread', array('from' => 'unread')));
	pg_assert_same(lang('The Site keeper used its share of the day\'s tokens.'), ws_keeper_running_stop('share_spent', array('from' => 'setting')), 'said of the keeper, not of one duty');
}

function test_site_keeper_running_row_says_what_paused_a_duty()
{
	$row = function ($paused, $last = null, $week = null, $duty = array()) {
		return ws_keeper_duty_row_html(array('id' => 1), site_keeper_running_test_duty($duty), $last, $week, $paused, 0, 10000);
	};
	$new = $row('');

	pg_assert_contains('&lt;i&gt;Watch&lt;/i&gt;', $new);
	pg_assert_contains(h(lang('Not run yet')), $new);
	pg_assert_same(array(1, 0, 1), array(substr_count($new, 'ws_site_keeper_duty_pause'), substr_count($new, 'ws_site_keeper_duty_resume'), substr_count($new, 'ws_site_keeper_duty_remove')));

	foreach (array('person' => 'A person paused this duty.', 'failed' => 'This duty failed several times in a row and is paused.') as $who => $said) {
		$html = $row($who);
		pg_assert_contains(h(lang($said)), $html);
		pg_assert_same(array(0, 1), array(substr_count($html, 'ws_site_keeper_duty_pause'), substr_count($html, 'ws_site_keeper_duty_resume')));
	}

	// The worth of the week stands with it, only where the duty made records.
	$read = h(lang('Readings of the records it made') . ': ' . pg_format_number(12, 0));
	pg_assert_contains($read, $row('', null, array('runs' => 1, 'changes' => 1, 'waits' => 0, 'readings' => 12)));
	pg_assert_same(false, strpos($row('', null, array('runs' => 1, 'changes' => 1, 'waits' => 0)), h(lang('Readings of the records it made'))));

	$ran = $row('', array('status' => 'done', 'outcome' => 'changed', 'applied' => 2, 'at' => 9400), array('runs' => 5, 'changes' => 2, 'waits' => 1));
	pg_assert_contains('pg-tone-teal', $ran);
	pg_assert_contains(h(lang(array('string' => 'Last run: {var:1}', 'vars' => ws_seen_ago_words(9400, 10000)))), $ran);
	pg_assert_contains(h(lang('Failed')), $row('', array('status' => 'failed', 'outcome' => 'failed', 'applied' => 0, 'at' => 9400)));

	$cannot = $row('', null, null, array('can' => false, 'cannot' => array('No list of it')));
	pg_assert_contains('No list of it', $cannot);
	pg_assert_same(array(0, 1), array(substr_count($cannot, 'ws_site_keeper_duty_pause'), substr_count($cannot, 'ws_site_keeper_duty_remove')));
}

function test_site_keeper_running_acts_reach_the_keepers_own_functions()
{
	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); $calls = array();' . "\n" . <<<'PHP'
function lang($text) { return $text; }
function ws_action_ok($data) { return 'ok'; }
function ws_action_error($message) { return $message; }
function said($call) { $GLOBALS['calls'][] = $call; return $GLOBALS['answer']; }
function ws_site_keeper_move($viewer, $to, $now) { return said(array('move', $to)); }
function ws_keeper_trial_end($viewer, $now) { return said(array('trial')); }
function ws_keeper_allowance_save($viewer, $input, $now) { return said(array('share', $input)); }
function ws_keeper_alone_allow($viewer, $mark, $now) { return said(array('alone', $mark)); }
function ws_keeper_duty_pause($viewer, $key, $now) { return said(array('pause', $key)); }
function ws_keeper_duty_resume($viewer, $key, $now) { return said(array('resume', $key)); }
function ws_keeper_report_save($viewer, $fields, $now) { return said(array('report', $fields)); }
function ws_keeper_narrow($viewer, $off, $now) { return said(array('narrow', $off)); }
PHP
	. "\n" . preg_replace('/^<\?php|^\s*require_once\([^;]*\);$/m', '', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_running.php')) . "\n" . <<<'PHP'
$answer = array('ok' => true, 'error' => '');
$out = array();
foreach (array(array('state', array('on' => true)), array('state', array('on' => false)), array('trial_end', array()), array('alone', array('key' => 'm')), array('share', array('value' => '40')), array('duty_pause', array('key' => 'a')),
	array('duty_resume', array('key' => 'a')), array('duty_remove', array('key' => 'a')), array('duty_remove', array('key' => array('a'))), array('remove', array()),
	array('report', array('every' => 'daily', 'day' => array(1), 'hour' => '7', 'to' => 'x@example.test')), array('else', array())) as $one) {
	$out[] = ws_keeper_running_action('ws_site_keeper_' . $one[0], array(), $one[1], 5);
}
$answer = array('ok' => false, 'error' => 'no'); $out[] = ws_keeper_running_action('ws_site_keeper_trial_end', array(), array(), 5);
echo json_encode(array($out, $calls));
PHP
	);

	if ($ran === null) {
		return;
	}

	pg_assert_same(array('ok', 'ok', 'ok', 'ok', 'ok', 'ok', 'ok', 'ok', 'ok', 'ok', 'ok', 'Invalid action.', 'no'), $ran[0] ?? $ran);
	pg_assert_same(array(array('move', 'set_up'), array('move', 'paused'), array('trial'), array('alone', 'm'), array('share', array('share' => '40')), array('pause', 'a'), array('resume', 'a'),
		array('narrow', array('duties' => array('a' => true))), array('narrow', array('duties' => array('' => true))), array('move', 'ended'), array('report', array('every' => 'daily', 'hour' => '7')), array('trial')), $ran[1] ?? null);
}

// A run that waits for an answer is among the runs of the week already, and
// is counted once.
function test_site_keeper_running_row_counts_a_run_that_waits()
{
	$row = ws_keeper_duty_row_html(array('id' => 1), site_keeper_running_test_duty(array()), null, array('runs' => 1, 'changes' => 0, 'waits' => 1), '', 0, 10000);
	pg_assert_contains(h(lang(array('string' => 'In 7 days: {var:1} run{suffix:1}, {var:2} change{suffix:2}, {var:3} waiting for you', 'vars' => array(1, 0, 1), 'suffix' => array('', 's')))), $row);
	pg_assert_same(false, strpos(pg_test_function_source('ws_keeper_duty_row_html'), "['open']"));
}
