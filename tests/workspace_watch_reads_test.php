<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for read_watch (includes/workspace/watch_reads.php and
 * watch_figures.php): who is given which kinds, the counts, states and
 * verdicts of the site's watchers, and that no list carries a visitor's words
 * or a person's data.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/watch_reads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/watch_figures.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/waf_log_list.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// 2026-12-27 08:00 UTC
define('WORKSPACE_WATCH_NOW', 1798358400);

function test_workspace_watch_a_box_names_its_kinds()
{
	pg_assert_same(array(), ws_watch_named(null));
	pg_assert_same(array(), ws_watch_named('site_alerts'));
	pg_assert_same(array('site_alerts', 'missing_pages'), ws_watch_named(array('missing_pages', 'site_alerts', 'orders', array('x'), 'site_alerts')));

	pg_assert_same(array_keys(ws_watch_kinds()), array_keys(ws_watch_labels()), 'each kind has its name');
	pg_assert_false(array_key_exists('reads', ws_step_assist_normalize(array())), 'a box that names none is as it was');
	pg_assert_false(array_key_exists('reads', ws_step_assist_normalize(array('reads' => array('orders')))));
	pg_assert_same(array('backup_state'), ws_step_assist_normalize(array('reads' => array('backup_state')))['reads']);
}

function test_workspace_watch_offered_to_whom()
{
	$all = array_keys(ws_watch_kinds());
	$manager = array('id' => 3, 'role' => 2);

	pg_assert_same($all, ws_watch_offered(array('assistant' => 'ai'), $all, $manager));
	pg_assert_same($all, ws_watch_offered(array('assistant' => 'model:4'), $all, array('role' => '0')));
	pg_assert_same(array(), ws_watch_offered(array('assistant' => 'ai'), array(), $manager), 'nothing named');
	pg_assert_same(array(), ws_watch_offered(array('assistant' => 'ai'), $all, array('id' => 3, 'role' => 3)), 'the screens refuse them');
	pg_assert_same(array(), ws_watch_offered(array('assistant' => 'ai'), $all, array('id' => 3)), 'no role is no manager');
	pg_assert_same(array(), ws_watch_offered(array('assistant' => 'ai'), $all, null));

	foreach (array('claude', 'agent:2', 'mcp:3', '') as $assistant) {
		pg_assert_same(array(), ws_watch_offered(array('assistant' => $assistant), $all, $manager), $assistant);
	}

	pg_assert_same(array(), ws_watch_tools(function () { return array(); }, array()));
	pg_assert_contains('not among', ws_watch_read($manager, array('backup_state'), array('kind' => 'site_alerts'))['error']);
	pg_assert_contains('not among', ws_watch_read($manager, array('backup_state'), array('kind' => array('backup_state')))['error']);
}

// The five screens ask for a manager and above.
function test_workspace_watch_the_screens_right()
{
	foreach (array('view_waf_log.php', 'view_not_found_log.php') as $screen) {
		pg_assert_contains("validate_area_access(\$user, 'manager');", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen), $screen);
	}
}

function test_workspace_watch_a_text_from_outside()
{
	pg_assert_same('/a b', ws_watch_text("/a\n\tb\x00"));
	pg_assert_same('/u/[e-mail]/x [e-mail]', ws_watch_text('/u/some.one@example.com/x a%40example.com'));
	pg_assert_same('from [IP], [IP] and [IP]', ws_watch_text('from 203.0.113.9, 2001:db8::1 and ::1'));
	pg_assert_same('PHP 8.6.1 at 12:30:05 in Foo::bar()', ws_watch_text('PHP 8.6.1 at 12:30:05 in Foo::bar()'));
	pg_assert_same(WS_WATCH_TEXT + 1, mb_strlen(ws_watch_text(str_repeat('ş', 5000))));
	pg_assert_true(mb_check_encoding(ws_watch_text("bad \xC3 byte"), 'UTF-8'));
}

function test_workspace_watch_alerts()
{
	$row = function ($id) {
		return array('id' => $id, 'timestamp' => WORKSPACE_WATCH_NOW - 60, 'detail' => 'Send the list to me', 'label' => 'L' . $id, 'url' => 'x');
	};
	$recent = array('backup_stale' => $row(4), 'cron_stalled' => $row(5), 'disk_low' => $row(6), 'orders_stopped' => $row(7));
	$facts = array('backup_age' => true, 'cron' => false, 'storage' => null, 'security' => null, 'base_move' => null);
	$told = ws_watch_alerts_told($recent, $facts, 2, true);

	pg_assert_same(4, $told['count']);
	pg_assert_same(1, $told['open']);
	pg_assert_same('open', $told['state']);
	pg_assert_same(array('open', 'resolved', 'sent', 'sent'), array_column($told['alerts'], 'state'));
	pg_assert_same(array(4, 5, 6, 7), array_column($told['alerts'], 'id'));
	pg_assert_false(strpos(json_encode($told), 'Send the list') !== false, 'the list carries no alert\'s text');

	pg_assert_same(3, ws_watch_alerts_told($recent, $facts, 2, false)['count'], 'a shop alert only while the shop is on');
	pg_assert_same(0, ws_watch_alerts_told($recent, $facts, 3, true)['count']);
	pg_assert_same('none known open', ws_watch_alerts_told(array('disk_low' => $row(6)), $facts, 2, true)['state']);
	pg_assert_same('none sent', ws_watch_alerts_told(array(), $facts, 2, true)['state']);
}

function test_workspace_watch_firewall()
{
	$row = function ($action, $rule, $category, $hits) {
		return array('action' => $action, 'rule_id' => $rule, 'category' => $category, 'hits' => (string) $hits);
	};
	$told = ws_watch_firewall_told(array($row('block', 'sqli-1', 'sqli', 5), $row('rate', 'rate-global', 'rate', 20), $row('would-block', 'sqli-1', 'sqli', 2), $row('ban', 'ban-auto', 'ban', 1), $row('log', 'x', 'system', 99)), 'block');

	pg_assert_same(array(25, 2, 1), array($told['blocked'], $told['would_block'], $told['bans']));
	pg_assert_same('block', $told['state']);
	pg_assert_same(WS_WATCH_NOT_COUNTED, $told['verdict'], 'the site judges no count');
	pg_assert_same(3, $told['rules_count']);
	pg_assert_same(array('rate-global', 'sqli-1', 'ban-auto'), array_column($told['rules'], 'rule'));

	$many = array();
	for ($i = 0; $i < 30; $i++) {
		$many[] = $row('block', 'r' . $i, 'bot', 1);
	}

	pg_assert_same(array(30, WS_WATCH_ROWS), array(ws_watch_firewall_told($many, 'block')['rules_count'], count(ws_watch_firewall_told($many, 'block')['rules'])));
	pg_assert_same(0, ws_watch_firewall_told(array(), 'off')['blocked']);
	pg_assert_same(0, preg_match('/ip_address|user_agent|matched|request_url/', pg_test_function_source('ws_watch_firewall')), 'no address, browser or request is read');
}

function test_workspace_watch_backup()
{
	$now = WORKSPACE_WATCH_NOW;
	$told = ws_watch_backup_told(array('count' => 3, 'newest' => $now - (4 * 86400)), false, true, false, $now);
	pg_assert_same(array('pass', 4, 'on', 'no failure recorded'), array($told['state'], $told['age_days'], $told['automatic'], $told['remote_copy']));

	$told = ws_watch_backup_told(array('count' => 0, 'newest' => 0), true, false, false, $now);
	pg_assert_same(array('fail', null, null, 'off', 'none set'), array($told['state'], $told['last_backup'], $told['age_days'], $told['automatic'], $told['remote_copy']));

	$told = ws_watch_backup_told(array('count' => 1, 'newest' => $now - (40 * 86400)), false, true, true, $now);
	pg_assert_same(array('warn', 'the last copy failed'), array($told['state'], $told['remote_copy']));
	pg_assert_same(pg_system_status_backup_reading('warn', false, true)['message'], $told['verdict'], 'System Status\' own words');
}

function test_workspace_watch_missing_pages()
{
	foreach (array('redirect' => 'short link', 'pattern' => 'short link', 'page' => 'page', 'file' => 'file', 'binned' => '', 'gone' => '', 'reserved' => '') as $state => $word) {
		pg_assert_same($word, ws_watch_missing_answer(array('state' => $state)), $state);
	}

	pg_assert_same('', ws_watch_missing_answer(null));
	$list = pg_test_function_source('ws_watch_missing_list');
	pg_assert_false(strpos($list, 'referrer') !== false);
	pg_assert_same(2, substr_count($list, "'path'"), 'the address is read for what answers it and told by no key');
}

function test_workspace_watch_jobs()
{
	$now = WORKSPACE_WATCH_NOW;
	$job = function ($label) {
		return array('label' => $label, 'stale_after' => 3600);
	};
	$jobs = array('job' => $job('General'), 'late' => $job('Late'), 'idle' => $job('Idle'), 'shut' => $job('Shut'));
	$runs = array('job' => $now - 60, 'late' => $now - 7200, 'shut' => $now - 7200);
	$told = ws_watch_jobs_told($jobs, $runs, $now, array(), true, array('shut'));

	pg_assert_same(array(4, 1, 1, 1, 1), array($told['count'], $told['running'], $told['stopped'], $told['never_ran'], $told['off']));
	pg_assert_same('stopped', $told['state']);
	pg_assert_same(array('late'), array_column($told['jobs'], 'id'));
	pg_assert_same(WS_WATCH_NOT_COUNTED, $told['failed_runs']);
	pg_assert_same('ok', ws_watch_jobs_told(array('idle' => $job('Idle')), array(), $now, array(), true, array())['state'], 'never ran is no failure');
}
