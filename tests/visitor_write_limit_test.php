<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Comments and new accounts from one address
 * (includes/fn/visitor_write_limit.php): counted per address before anything
 * is stored, and checked against StopForumSpam with the CAPTCHA off too.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/waf.php');

// The module's counting function run against stand-in counters.
function visitor_write_limit_test_load()
{
	if (function_exists('visitor_write_limit_test_run')) {
		return;
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_write_limit.php');

	eval(str_replace(
		array('waf_rate_hits(', 'function pg_visitor_write_throttled(', 'pg_user_has_panel_access()', 'waf_client_ip()', 'waf_ip_is_counted(', 'waf_rate_exceeded(', 'waf_log_event(', 'waf_text_log('),
		array('visitor_write_limit_test_hits(', 'function visitor_write_limit_test_run(', "\$GLOBALS['visitor_write_limit_test']['staff']", "\$GLOBALS['visitor_write_limit_test']['ip']", 'visitor_write_limit_test_counted(', 'visitor_write_limit_test_exceeded(', 'visitor_write_limit_test_noop(', 'visitor_write_limit_test_noop('),
		pg_test_function_source('pg_visitor_write_throttled')
	));
}

function visitor_write_limit_test_reset($ip, $staff = false, $counted = true)
{
	visitor_write_limit_test_load();
	$GLOBALS['visitor_write_limit_test'] = array('ip' => $ip, 'staff' => $staff, 'counted' => $counted, 'hits' => array());
}

function visitor_write_limit_test_counted($ip)
{
	return $GLOBALS['visitor_write_limit_test']['counted'];
}

function visitor_write_limit_test_exceeded($subject, $scope, $limit, $window)
{
	$hits = &$GLOBALS['visitor_write_limit_test']['hits'];
	$key = $subject . '|' . $scope . '|' . $window;
	$hits[$key] = ($hits[$key] ?? 0) + 1;

	return $hits[$key] > $limit;
}

function visitor_write_limit_test_hits($subject, $scope, $window)
{
	return $GLOBALS['visitor_write_limit_test']['hits'][$subject . '|' . $scope . '|' . $window] ?? 0;
}

function visitor_write_limit_test_noop()
{
}

// Ten comments in ten minutes and twenty accounts an hour from one address
// pass, the next one is refused; the two are counted apart.
function test_visitor_write_limit_refuses_past_the_limit()
{
	foreach (array('comment' => 10, 'account' => 20) as $kind => $limit) {
		visitor_write_limit_test_reset('203.0.113.7');

		for ($i = 1; $i <= $limit; $i++) {
			pg_assert_false(visitor_write_limit_test_run($kind), $kind . ' ' . $i . ' passes');
		}

		pg_assert_true(visitor_write_limit_test_run($kind), 'the next ' . $kind . ' is refused');
		pg_assert_false(visitor_write_limit_test_run($kind === 'comment' ? 'account' : 'comment'), 'the other kind still passes');
	}
}

// Asked without counting, the answer is the one the next record would get.
function test_visitor_write_limit_asks_without_counting()
{
	visitor_write_limit_test_reset('203.0.113.7');

	for ($i = 1; $i <= 20; $i++) {
		pg_assert_false(visitor_write_limit_test_run('account', false), 'asked before account ' . $i);
		pg_assert_false(visitor_write_limit_test_run('account'), 'account ' . $i);
	}

	pg_assert_true(visitor_write_limit_test_run('account', false), 'the twenty-first is refused');
	pg_assert_same(20, array_sum($GLOBALS['visitor_write_limit_test']['hits']), 'asking counts nothing');
}

// One IPv6 subscriber is one visitor, whichever address of the /64 it uses.
function test_visitor_write_limit_counts_the_ipv6_subject()
{
	visitor_write_limit_test_reset('2001:db8:1:2::1');

	for ($i = 1; $i <= 10; $i++) {
		visitor_write_limit_test_run('comment');
	}

	$GLOBALS['visitor_write_limit_test']['ip'] = '2001:db8:1:2:ffff::9';
	pg_assert_true(visitor_write_limit_test_run('comment'), 'another address of the /64 is refused');
}

// Staff, an address the firewall does not count and an unknown kind are
// neither refused nor counted.
function test_visitor_write_limit_leaves_staff_and_proxies_alone()
{
	foreach (array(array('203.0.113.7', true, true, 'comment'), array('10.0.0.5', false, false, 'comment'), array('', false, true, 'comment'), array('203.0.113.7', false, true, 'order')) as $case) {
		visitor_write_limit_test_reset($case[0], $case[1], $case[2]);

		for ($i = 1; $i <= 30; $i++) {
			pg_assert_false(visitor_write_limit_test_run($case[3]));
		}

		pg_assert_same(array(), $GLOBALS['visitor_write_limit_test']['hits'], 'nothing is counted');
	}
}

// The window outlives no counter: the sweep keeps rows at least an hour.
function test_visitor_write_limit_windows_within_the_sweep()
{
	visitor_write_limit_test_load();

	foreach (pg_visitor_write_limits() as $kind => $limit) {
		pg_assert_true($limit['window'] <= waf_rate_retention_seconds(1, 1), $kind . ' is counted for its whole window');
	}
}

// A comment is counted once every check passed and before anything of it is
// stored; a refusal goes back to the form with what was typed.
function test_visitor_write_limit_comment_place()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_comment.php');
	$gate = strpos($source, "pg_visitor_write_throttled('comment')");
	$access = strpos($source, "\$comment_thread['refusal'] === 'item')");
	$file = strpos($source, 'pg_photo_copy_new($file_temp_name');
	$insert = strpos($source, 'INSERT INTO comments (');

	pg_assert_true($gate !== false, 'comments are counted');
	pg_assert_true(($access < $gate) && ($gate < $file) && ($file < $insert), 'after the checks, before the file and the row');
	pg_assert_contains('pg_visitor_write_spam_check($liveform);', $source);
}

// A sign-up is counted only when an account was opened, so a mistyped
// password costs nothing, and the next one is refused before it is opened.
function test_visitor_write_limit_account_place()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/registration_entrance.php');
	$gate = strpos($source, "pg_visitor_write_throttled('account', \$every_try)");
	$count = strpos($source, "pg_visitor_write_throttled('account');");
	$spam = strpos($source, 'pg_visitor_write_spam_check($register_form);');
	$register = strpos($source, 'pg_member_register($register_form');

	pg_assert_true(($gate !== false) && ($spam !== false), 'accounts are counted and checked');
	pg_assert_true(($spam < $register) && ($gate < $register), 'before the account is opened');
	pg_assert_true($count > strpos($source, "if (\$registered['ok']) {"), 'only an opened account is counted');
}
