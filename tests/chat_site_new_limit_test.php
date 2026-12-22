<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * New site chats a signed-out visitor starts are counted per address
 * (pg_chat_site_new_throttled() in chat.php): the session's own limit is
 * left behind by dropping the cookie, and every new chat rings the operator.
 * chat.php is a URL-called file, so its function is read out of the source
 * and run against stand-in counters.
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

function chat_site_new_limit_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/chat.php');
}

function chat_site_new_limit_function($name)
{
	preg_match('/^function ' . preg_quote($name, '/') . '\(.*?^\}/ms', chat_site_new_limit_source(), $match);

	return isset($match[0]) ? $match[0] : '';
}

// Stand-ins for the firewall's address and counter.
function chat_site_new_limit_ip()
{
	return $GLOBALS['chat_site_new_limit']['ip'];
}

function chat_site_new_limit_counted($ip)
{
	return $GLOBALS['chat_site_new_limit']['counted'];
}

function chat_site_new_limit_exceeded($subject, $scope, $limit, $window)
{
	$state = &$GLOBALS['chat_site_new_limit'];
	$key = $subject . '|' . $scope;
	$state['hits'][$key] = (isset($state['hits'][$key]) ? $state['hits'][$key] : 0) + 1;
	$state['seen'][] = array($subject, $scope, $limit, $window);

	return $state['hits'][$key] > $limit;
}

function chat_site_new_limit_noop()
{
}

function chat_site_new_limit_load()
{
	if (function_exists('chat_site_new_limit_run')) {
		return true;
	}

	$function = chat_site_new_limit_function('pg_chat_site_new_throttled');

	if ($function === '') {
		return false;
	}

	preg_match_all("/^define\('(PG_CHAT_SITE_NEW_[A-Z]+)', (\d+)\);/m", chat_site_new_limit_source(), $defines, PREG_SET_ORDER);

	foreach ($defines as $define) {
		if (!defined($define[1])) {
			define($define[1], (int) $define[2]);
		}
	}

	eval(str_replace(
		array('function pg_chat_site_new_throttled(', 'waf_client_ip()', 'waf_ip_is_counted(', 'waf_rate_exceeded(', 'waf_log_event(', 'waf_text_log('),
		array('function chat_site_new_limit_run(', 'chat_site_new_limit_ip()', 'chat_site_new_limit_counted(', 'chat_site_new_limit_exceeded(', 'chat_site_new_limit_noop(', 'chat_site_new_limit_noop('),
		$function
	));

	return true;
}

function chat_site_new_limit_reset($ip, $counted = true)
{
	$GLOBALS['chat_site_new_limit'] = array('ip' => $ip, 'counted' => $counted, 'hits' => array(), 'seen' => array());
}

// The eleventh new chat from one address in the hour is refused.
function test_chat_site_new_limit_refuses_past_the_limit()
{
	pg_assert_true(chat_site_new_limit_load(), 'pg_chat_site_new_throttled() is found in chat.php');

	chat_site_new_limit_reset('203.0.113.7');

	for ($i = 1; $i <= 10; $i++) {
		pg_assert_false(chat_site_new_limit_run(), 'new chat ' . $i . ' passes');
	}

	pg_assert_true(chat_site_new_limit_run(), 'the eleventh is refused');
	pg_assert_same(array('203.0.113.7', 'chat_site_new', 10, 3600), $GLOBALS['chat_site_new_limit']['seen'][0], 'counted on the address, 10 an hour');
}

// Addresses of one IPv6 /64 share one allowance.
function test_chat_site_new_limit_counts_the_ipv6_subject()
{
	chat_site_new_limit_load();
	chat_site_new_limit_reset('2001:db8:1:2::1');

	for ($i = 1; $i <= 10; $i++) {
		chat_site_new_limit_run();
	}

	$GLOBALS['chat_site_new_limit']['ip'] = '2001:db8:1:2:ffff::9';

	pg_assert_true(chat_site_new_limit_run(), 'another address of the /64 is refused');
}

// An address the firewall does not count (a trusted proxy, a private
// address) and a missing address are never refused.
function test_chat_site_new_limit_skips_uncounted_addresses()
{
	chat_site_new_limit_load();
	chat_site_new_limit_reset('10.0.0.5', false);

	for ($i = 1; $i <= 20; $i++) {
		pg_assert_false(chat_site_new_limit_run(), 'an uncounted address passes');
	}

	pg_assert_same(array(), $GLOBALS['chat_site_new_limit']['seen'], 'nothing is counted');

	chat_site_new_limit_reset('');
	pg_assert_false(chat_site_new_limit_run(), 'no address passes');
}

// The site send asks before it writes a new chat, and only for a signed-out
// visitor; a message to a chat already open is not counted.
function test_chat_site_new_limit_wired_before_the_row()
{
	$send = chat_site_new_limit_function('pg_chat_site_send');
	$gate = strpos($send, "!\$identity['member'] && pg_chat_site_new_throttled()");
	$insert = strpos($send, 'INSERT INTO chat_conversations');
	$open = strpos($send, 'if (!$conversation) {' . "\n" . '        $operator = pg_chat_site_operator();');

	pg_assert_true($gate !== false && $insert !== false && $open !== false, 'the send has the gate and the insert');
	pg_assert_true($open < $gate && $gate < $insert, 'the gate sits in the new-chat branch, before the row');
}
