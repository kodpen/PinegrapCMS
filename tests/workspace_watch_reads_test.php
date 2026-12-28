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

// The screens behind the kinds ask for a manager and above.
function test_workspace_watch_the_screens_right()
{
	foreach (array('view_waf_log.php', 'view_not_found_log.php', 'view_log.php', 'software_update.php') as $screen) {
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

function test_workspace_watch_an_unnamed_kind_leaves_all_as_it_was()
{
	$tool = function ($name, $about, $fields) {
		return array('name' => $name, 'about' => $about, 'kinds' => $fields['kind']['enum']);
	};
	$five = array('site_alerts', 'firewall_counts', 'backup_state', 'missing_pages', 'scheduled_jobs');
	$told = json_encode(ws_watch_tools($tool, ws_watch_offered(array('assistant' => 'ai'), $five, array('role' => 2))));

	foreach (array('sign_in_counts', 'file_integrity', 'update_state') as $kind) {
		pg_assert_false(strpos($told, $kind) !== false, $kind . ' is not told where it is not named');
		pg_assert_contains('not among', ws_watch_read(array('id' => 3, 'role' => 2), $five, array('kind' => $kind))['error'], $kind);
		pg_assert_contains($kind, json_encode(ws_watch_tools($tool, array($kind))));
		pg_assert_same(array('area' => '', 'about' => 'watch'), ws_assist_reading_of('read_watch', $kind), $kind . ' is what the site watches');
		pg_assert_false(ws_outside_words_tool('read_watch', array('kind' => $kind)), $kind . ' as counts');
		pg_assert_true(ws_outside_words_tool('read_watch', array('kind' => $kind, 'id' => '4')));
	}

	// Who did what is the Site Log's, so its reading has the log's own scope.
	pg_assert_same('site_log:read', ws_watch_kinds()['sign_in_counts']['scope']);
}

// Every sentence a sign-in writes is known here, and every one known here is
// written somewhere: a new or changed line fails until it is counted.
function test_workspace_watch_sign_in_sentences_are_the_logs_own()
{
	$known = ws_watch_sign_in_sentences();
	$road = pg_test_function_source('pg_sign_in_log_text');

	preg_match_all("/'string' => '((?:user|User) [^']+)'/", $road, $written);
	$written = array_unique($written[1]);
	$counted = $known['successful'];
	sort($written);
	sort($counted);
	pg_assert_same($written, $counted);

	$all = '';

	foreach (array('index.php', 'registration_entrance.php', 'membership_entrance.php', 'mfa.php', 'includes/fn/auth.php', 'includes/fn/mfa.php', 'includes/fn/passkeys.php', 'includes/fn/signin.php', 'includes/api/resources/account.php', 'includes/api/storefront_limits.php') as $file) {
		$all .= (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	}

	preg_match_all("/['\"]((?:access denied \\(|access denied from a device|[^'\"\\n]{0,20}sign-in (?:refused|failed|locked))[^'\"\\n]*)['\"]/", $all, $written);
	$written = array_values(array_unique($written[1]));
	$counted = array_merge($known['locks'], ...array_values($known['refused']));
	sort($written);
	sort($counted);
	pg_assert_same($written, $counted);
}

// What the query's CASE answers for a line, by the same patterns.
function workspace_watch_counted_as($line, $user = 'someone')
{
	foreach (ws_watch_sign_in_patterns() as $pattern) {
		$regex = '/^' . str_replace('%', '.*', preg_quote(stripslashes($pattern['like']), '/')) . '$/isu';

		if (preg_match($regex, $line) && (($pattern['as'] !== 'successful') || !in_array($user, array('', 'UNKNOWN'), true))) {
			return $pattern['as'];
		}
	}

	return '';
}

function test_workspace_watch_a_line_is_counted_once_in_every_language()
{
	$known = ws_watch_sign_in_sentences();

	foreach (array('successful' => $known['successful'], 'locks' => $known['locks']) + $known['refused'] as $as => $texts) {
		foreach ($texts as $text) {
			foreach (pg_lang_wordings($text) as $wording) {
				pg_assert_same($as, workspace_watch_counted_as(str_replace(array('{var:1}', '{var:2}'), array('Acme', '3'), $wording)), $wording);
			}
		}
	}

	// A visitor who types a line of the log as their name moves no count.
	foreach (array('user signed in with a password', 'x sign-in refused: y', 'sign-in locked for a after 3 failed attempts', '%') as $name) {
		pg_assert_same('unknown account', workspace_watch_counted_as('access denied (email or username invalid: ' . $name . ')', 'UNKNOWN'), $name);
	}

	pg_assert_same('', workspace_watch_counted_as('user signed in', 'UNKNOWN'));
	pg_assert_same('', workspace_watch_counted_as('user was modified'));
	pg_assert_same('', workspace_watch_counted_as('access denied to forms'));
}

function test_workspace_watch_sign_ins()
{
	$told = ws_watch_sign_ins_told(array('successful' => '7', 'wrong password' => '2', 'unknown account' => '5', 'other' => '9'), true);

	pg_assert_same(array(7, 7, 0, 'some refused', 'on'), array($told['successful'], $told['refused'], $told['locks'], $told['state'], $told['lock_after_failures']));
	pg_assert_same(array('unknown account' => 5, 'wrong password' => 2), $told['refused_by_reason']);
	pg_assert_same(array(WS_WATCH_NOT_COUNTED, WS_WATCH_NOT_COUNTED), array($told['verdict'], $told['refused_while_locked']), 'the site judges no count and keeps no line of a try at a locked door');
	pg_assert_same('sign-ins were locked', ws_watch_sign_ins_told(array('locks' => 1), true)['state']);
	pg_assert_same(array('none refused', 'off'), array(ws_watch_sign_ins_told(array(), false)['state'], ws_watch_sign_ins_told(array(), false)['lock_after_failures']));

	// The query answers a reason and a number: no line, name or address.
	$source = pg_test_function_source('ws_watch_sign_ins');
	pg_assert_same(0, preg_match('/log_ip|SELECT[^"]*log_user[^"]*FROM|SELECT \*/', $source));
	pg_assert_contains('SELECT counted, COUNT(*)', $source);
	pg_assert_contains('do not take it for zero', $source);
}

function test_workspace_watch_file_integrity()
{
	$at = WORKSPACE_WATCH_NOW;
	$names = ws_watch_integrity_line('Tampered or missing files detected:  index.php,  includes/fn/a.php (missing), ');

	pg_assert_same(array('index.php', 'includes/fn/a.php (missing)'), $names);

	foreach (pg_lang_wordings('Tampered or missing files detected: {var:1}') as $wording) {
		pg_assert_same($names, ws_watch_integrity_line(str_replace('{var:1}', ' index.php,  includes/fn/a.php (missing), ', $wording)), $wording);
	}

	pg_assert_same(null, ws_watch_integrity_line('user signed in'), 'an id of another line opens nothing');

	$told = ws_watch_integrity_told('missing_or_tampered_files', $at, false, array('id' => 9, 'names' => $names));
	pg_assert_same(array('changed', 2, 1, 1, 9), array($told['state'], $told['files'], $told['changed'], $told['missing'], $told['id']));
	pg_assert_false(strpos(json_encode($told), 'index.php') !== false, 'a path only when its record is opened');

	$told = ws_watch_integrity_told('missing_or_tampered_files', $at, false, null);
	pg_assert_same(array('changed', WS_WATCH_NOT_COUNTED, null), array($told['state'], $told['files'], $told['id']), 'an emptied log');

	$never = ws_watch_integrity_told('', 0, false, null);
	pg_assert_same(array('never checked', WS_WATCH_NOT_COUNTED, null), array($never['state'], $never['verdict'], $never['last_check']));
	pg_assert_same('intact', ws_watch_integrity_told('success', $at, false, null)['state']);
	pg_assert_same('not known', ws_watch_integrity_told('unable_to_fetch_reference', $at, false, null)['state']);
	pg_assert_same('not known', ws_watch_integrity_told('something_new', $at, false, null)['state']);
	pg_assert_same('off', ws_watch_integrity_told('success', $at, true, null)['state'], 'development mode checks nothing');
}

function test_workspace_watch_update_state()
{
	$at = WORKSPACE_WATCH_NOW;
	$told = ws_watch_update_told('available', $at, $at + 1, '');

	pg_assert_same(array('available', 'A software update is available.', WS_WATCH_NOT_COUNTED), array($told['state'], $told['verdict'], $told['waiting_version']));
	pg_assert_same(false, array_key_exists('warning', $told));
	pg_assert_same('W', ws_watch_update_told('current', $at, $at, 'W')['warning']);
	pg_assert_same(null, ws_watch_update_told('never', 0, 0, '')['last_check']);
}

// The verdicts are System Status' own words, and nothing here starts a scan
// or asks the update server.
function test_workspace_watch_security_verdicts_and_no_scan()
{
	$panel = str_replace("\\'", "'", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/system_status.php'));
	$verdicts = array(ws_watch_integrity_told('success', 1, true, null)['verdict']);

	foreach (array('success', 'missing_or_tampered_files', 'unable_to_fetch_reference', 'unable_to_resolve_directory') as $result) {
		$verdicts[] = ws_watch_integrity_told($result, 1, false, null)['verdict'];
	}

	foreach (array('available', 'off', 'never', 'failed', 'stale', 'current') as $state) {
		$verdicts[] = ws_watch_update_told($state, 1, 1, '')['verdict'];
	}

	foreach ($verdicts as $verdict) {
		pg_assert_contains("'" . $verdict . "'", $panel, $verdict);
	}

	$figures = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/watch_figures.php');

	foreach (array('check_directory_file_integrity(', 'software_update_check(', 'pg_integrity_github', 'curl_', 'log_ip', 'file_get_contents(') as $call) {
		pg_assert_false(strpos($figures, $call) !== false, $call);
	}
}
