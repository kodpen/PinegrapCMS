<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults found in the firewall's automatic ban notice
 * (includes/fn/waf_notice.php): a state file written ahead of a clock that
 * went back, a sample request address that is no valid UTF-8 or very long,
 * and the log search of an IPv6 range whose prefix holds a run of zero
 * groups.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/waf.php');

function waf_ban_notice_hunt_entry($when, $ip, $rule)
{
	return array('when' => $when, 'ip' => $ip, 'subject' => $ip, 'rule' => $rule, 'minutes' => 60);
}

// After the clock went back, a burst time and bans remembered from the
// later clock neither silence a new ban nor turn it into a burst.
function test_waf_ban_notice_hunt_plan_clock_went_back()
{
	$now = 1700000000;
	$later = $now + 86400;
	$state = array('rules' => array('rate-sensitive' => array(
		'bans'  => array(array($later, '203.0.113.7', $later + 3600)),
		'burst' => $later,
	)));

	$plan = pg_waf_ban_notice_plan(array(waf_ban_notice_hunt_entry($now, '203.0.113.8', 'rate-sensitive')), $state, $now);

	pg_assert_same(1, count($plan['notices']));
	pg_assert_same('ban', $plan['notices'][0]['kind']);
	pg_assert_same('203.0.113.8', $plan['notices'][0]['entry']['subject']);

	// The state from the later clock is gone; only the new ban is kept.
	pg_assert_same(array(array($now, '203.0.113.8', $now + 3600)), $plan['state']['rules']['rate-sensitive']['bans']);
	pg_assert_same(0, $plan['state']['rules']['rate-sensitive']['burst']);
}

// A few seconds of clock step still count: a ban just ahead of now is
// remembered and a second address makes the burst.
function test_waf_ban_notice_hunt_plan_small_clock_step_kept()
{
	$now = 1700000000;
	$state = array('rules' => array('rate-sensitive' => array(
		'bans'  => array(array($now + 5, '203.0.113.7', $now + 3605)),
		'burst' => 0,
	)));

	$plan = pg_waf_ban_notice_plan(array(waf_ban_notice_hunt_entry($now + 10, '203.0.113.8', 'rate-sensitive')), $state, $now);

	pg_assert_same('burst', $plan['notices'][0]['kind']);
}

// A sample whose stored address holds a byte that is no UTF-8 character is
// printed with the byte replaced, not as nothing; a very long one is cut on
// a character.
function test_waf_ban_notice_hunt_sample_text()
{
	pg_assert_same('/a?b?x=1', pg_waf_ban_notice_sample_text("/a\xffb\xfex=1", 300));
	pg_assert_same('GET', pg_waf_ban_notice_sample_text('GET', 300));

	$long = '/' . str_repeat('ş', 400);
	$cut = pg_waf_ban_notice_sample_text($long, 300);

	pg_assert_true(mb_check_encoding($cut, 'UTF-8'));
	pg_assert_same(300, mb_strlen($cut, 'UTF-8'));

	$entry = waf_ban_notice_hunt_entry(1700000000, '203.0.113.7', 'rate-sensitive');
	$html = pg_waf_ban_notice_email_html($entry, array(array(
		'when'   => 1700000000,
		'rule'   => 'rate-sensitive',
		'method' => 'GET',
		'url'    => pg_waf_ban_notice_sample_text("/x\xff<b>", 300),
		'hits'   => 1,
	)), 'https://example.com/pinegrap/view_waf_log.php');

	pg_assert_true(strpos($html, '/x?&lt;b&gt;') !== false);
}

// The log search of an IPv6 range is a beginning every address of the range
// is written with: a run of zero groups in the prefix may be written as "::"
// in an address of the range, so the search stops before it.
function test_waf_ban_notice_hunt_log_search_ipv6_zero_run()
{
	// 2001:0:0:5:1:2:3:4 is written 2001::5:1:2:3:4.
	$search = pg_waf_ban_log_search('2001:0:0:5::/64');
	pg_assert_same('2001:', $search);
	pg_assert_true(strpos(inet_ntop(inet_pton('2001:0:0:5:1:2:3:4')), $search) === 0);

	// Unchanged where the prefix is written the same in every address.
	pg_assert_same('2001:db8:1:2:', pg_waf_ban_log_search('2001:db8:1:2::/64'));
	pg_assert_same('2001:db8:', pg_waf_ban_log_search('2001:db8::/64'));
	pg_assert_same('2001:db8:0:5:', pg_waf_ban_log_search('2001:db8:0:5::/64'));
	pg_assert_same('2001:db8:1:', pg_waf_ban_log_search('2001:db8:1::/64'));

	// A single address written as a /128 range finds that address.
	pg_assert_same('2001:db8:1:2:3:4:5:6', pg_waf_ban_log_search('2001:db8:1:2:3:4:5:6/128'));

	// Every address of the /64 begins with its search.
	foreach (array('2001:db8:0:5:0:0:0:1', '2001:db8:0:5:1:0:0:0', '2001:db8:0:5:a:b:c:d') as $address) {
		pg_assert_true(strpos(inet_ntop(inet_pton($address)), pg_waf_ban_log_search('2001:db8:0:5::/64')) === 0);
	}

	pg_assert_true(strpos(inet_ntop(inet_pton('2001:db8:0:0:1:2:3:4')), pg_waf_ban_log_search('2001:db8::/64')) === 0);
}
