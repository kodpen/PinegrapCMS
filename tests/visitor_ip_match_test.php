<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how a visit without a session is found again when its address is
 * not an IPv4 one: by a keyed digest (visitors.ip_match), never by the 0
 * every IPv6 visitor is stored as, and for when the digest leaves the row.
 * No database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_visitor_ip_match_digest()
{
	$one = pg_visitor_ip_match('2001:db8::1', 'key');

	pg_assert_same(1, preg_match('/^[0-9a-f]{16}$/', $one), 'eight bytes as hex');
	pg_assert_same($one, pg_visitor_ip_match('2001:0DB8:0:0::1', 'key'), 'one address in any spelling');
	pg_assert_same(substr(hash_hmac('sha256', 'visitor-ip:2001:db8::1', 'key'), 0, 16), $one);
	pg_assert_true($one !== pg_visitor_ip_match('2001:db8::2', 'key'), 'another visitor');
	pg_assert_true($one !== pg_visitor_ip_match('2001:db8::1', 'other'), 'the site\'s own key');

	foreach (array('192.0.2.7', '::ffff:192.0.2.7') as $ip) {
		pg_assert_same(null, pg_visitor_ip_match($ip, 'key'), $ip . ' is matched by its address');
	}

	pg_assert_same(null, pg_visitor_ip_match('2001:db8::1', ''), 'a site without a key');
}

function test_visitor_ip_match_lookup_column()
{
	$digest = str_repeat('ab', 8);
	$six = pg_visitor_same_visit_query('2001:db8::1', 1000, 'mail-1', 'p', array('utm_source' => 'x'), $digest);

	pg_assert_contains('(ip_match = UNHEX(?))', $six[0]);
	pg_assert_false(strpos($six[0], 'ip_address') !== false, 'never by the 0 all of them share');
	pg_assert_same(array($digest, '1000', 'mail-1', 'p', 'x', '', ''), $six[1], 'the same codes, tags and time');
	pg_assert_same(substr_count($six[0], '?'), count($six[1]));

	$four = pg_visitor_same_visit_query('192.0.2.7', 1000, 'mail-1', 'p');

	pg_assert_contains('(ip_address = IFNULL(INET_ATON(?), 0))', $four[0], 'IPv4 as before');
	pg_assert_false(strpos($four[0], 'ip_match') !== false);
}

function test_visitor_ip_match_is_cleared_with_the_address()
{
	$with = preg_replace('/\s+/', ' ', pg_visitor_ip_clear_sql(1, 9, 1760000000, true));

	pg_assert_contains('SET ip_address = 0, ip_match = NULL WHERE', $with);
	pg_assert_contains('((ip_address <> 0) OR (ip_match IS NOT NULL))', $with);
	pg_assert_false(strpos(pg_visitor_ip_clear_sql(1, 9, 1760000000), 'ip_match') !== false, 'a site before the column');
}

function test_visitor_ip_match_leaves_when_the_visit_returns()
{
	$seo = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/seo.php');
	$init = substr($seo, (int) strpos($seo, 'function init_tracking()'));
	$page = substr($seo, (int) strpos($seo, 'function update_visitor_page_data('), 3500);

	pg_assert_true(strpos($init, 'pg_visitor_visit_returned($visit_is_open)') < strpos($init, 'pg_visitor_same_visit_query('), 'known before a visit is looked for');
	pg_assert_contains("(pg_visitor_visit_returned() && pg_visitor_ip_match_ready()) ? 'ip_match = NULL,' : ''", $page);

	pg_assert_false(pg_visitor_visit_returned(), 'a first request');
	pg_visitor_visit_returned(true);
	pg_assert_true(pg_visitor_visit_returned());
	pg_visitor_visit_returned(false);
}

function test_visitor_ip_match_is_shown_nowhere()
{
	foreach (array('view_visitor.php', 'view_visitor_report.php', 'includes/api/resources/visitors.php', 'includes/fn/visitor_report.php') as $file) {
		pg_assert_false(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), 'ip_match') !== false, $file);
	}
}
