<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the firewall's self-rescue and self-lockout guards: which block
 * entries of a Settings save cover the operator's own address
 * (pg_waf_own_address_blocks()), how waf_unban.php reads its arguments
 * (pg_waf_unban_parse_args()) and which ban rows it removes
 * (pg_waf_unban_rows()), all in includes/fn/waf_rescue.php, and the sign-in
 * throttle's address subject sparing an allowed address
 * (pg_login_throttle_address_subject() in includes/fn/auth.php).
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

// A block entry covering the operator's address is named, whatever its form.
function test_waf_own_address_blocks_ipv4()
{
	$blocks = array('198.51.100.9', '203.0.113.0/24', '203.0.*.*', '0.0.0.0/0', '*.*.*.*', '192.0.2.1');

	pg_assert_same(
		array('203.0.113.0/24', '203.0.*.*', '0.0.0.0/0', '*.*.*.*'),
		pg_waf_own_address_blocks('203.0.113.7', $blocks, array())
	);
	pg_assert_same(array('203.0.113.7'), pg_waf_own_address_blocks('203.0.113.7', array(' 203.0.113.7 '), array()));
	pg_assert_same(array(), pg_waf_own_address_blocks('203.0.113.7', array('198.51.100.0/24', '203.0.114.0/24'), array()));
}

function test_waf_own_address_blocks_ipv6()
{
	$blocks = array('2001:db8:1:2::/64', '2001:db8::/32', '::/0', '2001:db8:9::/48', '2001:DB8:1:2:0:0:0:7');

	pg_assert_same(
		array('2001:db8:1:2::/64', '2001:db8::/32', '::/0', '2001:DB8:1:2:0:0:0:7'),
		pg_waf_own_address_blocks('2001:db8:1:2::7', $blocks, array())
	);

	// The IPv4 wildcard for everything covers IPv6 too.
	pg_assert_same(array('*.*.*.*'), pg_waf_own_address_blocks('2001:db8:1:2::7', array('*.*.*.*', '10.0.0.0/8'), array()));
}

// An allow entry covering the address wins, as it does at request time.
function test_waf_own_address_blocks_allow_wins()
{
	pg_assert_same(array(), pg_waf_own_address_blocks('203.0.113.7', array('203.0.113.0/24'), array('203.0.113.7')));
	pg_assert_same(array(), pg_waf_own_address_blocks('2001:db8:1:2::7', array('::/0'), array('2001:db8:1::/48')));
	pg_assert_same(
		array('203.0.113.0/24'),
		pg_waf_own_address_blocks('203.0.113.7', array('203.0.113.0/24'), array('203.0.113.8', '203.0.113.7/'))
	);
}

// No address, or an entry that is not a pattern, blocks nothing.
function test_waf_own_address_blocks_rejects()
{
	pg_assert_same(array(), pg_waf_own_address_blocks('', array('0.0.0.0/0'), array()));
	pg_assert_same(array(), pg_waf_own_address_blocks('not-an-ip', array('0.0.0.0/0'), array()));
	pg_assert_same(array(), pg_waf_own_address_blocks('203.0.113.7', array('203.0.113.7/', '203.0.113.7/abc', '', 'x'), array()));
}

// One address or range, or --all; anything else is the usage text.
function test_waf_unban_parse_args()
{
	pg_assert_same(array('mode' => 'address', 'target' => '203.0.113.7'), pg_waf_unban_parse_args(array('203.0.113.7')));
	pg_assert_same(array('mode' => 'address', 'target' => '2001:db8:1:2::7'), pg_waf_unban_parse_args(array(' 2001:db8:1:2::7 ')));
	pg_assert_same(array('mode' => 'entry', 'target' => '2001:db8:1:2::/64'), pg_waf_unban_parse_args(array('2001:db8:1:2::/64')));
	pg_assert_same(array('mode' => 'entry', 'target' => '203.0.113.*'), pg_waf_unban_parse_args(array('203.0.113.*')));
	pg_assert_same(array('mode' => 'all', 'target' => ''), pg_waf_unban_parse_args(array('--all')));

	pg_assert_same(null, pg_waf_unban_parse_args(array()));
	pg_assert_same(null, pg_waf_unban_parse_args(array('')));
	pg_assert_same(null, pg_waf_unban_parse_args(array('203.0.113.7', '198.51.100.1')));
	pg_assert_same(null, pg_waf_unban_parse_args(array('203.0.113.7/')));
	pg_assert_same(null, pg_waf_unban_parse_args(array('--help')));
	pg_assert_same(null, pg_waf_unban_parse_args(array('example.com')));
}

// An address lifts every block row covering it, automatic or manual; a range
// lifts the row that names it; --all lifts the automatic bans only.
function test_waf_unban_rows()
{
	$rows = array(
		array('ip_address' => '203.0.113.7', 'source' => 'auto'),
		array('ip_address' => '203.0.113.0/24', 'source' => 'manual'),
		array('ip_address' => '198.51.100.1', 'source' => 'auto'),
		array('ip_address' => '2001:db8:1:2::/64', 'source' => 'auto'),
		array('ip_address' => '::/0', 'source' => 'manual'),
	);

	pg_assert_same(
		array($rows[0], $rows[1]),
		pg_waf_unban_rows($rows, array('mode' => 'address', 'target' => '203.0.113.7'))
	);
	pg_assert_same(
		array($rows[3], $rows[4]),
		pg_waf_unban_rows($rows, array('mode' => 'address', 'target' => '2001:db8:1:2::7'))
	);
	pg_assert_same(
		array($rows[3]),
		pg_waf_unban_rows($rows, array('mode' => 'entry', 'target' => '2001:DB8:1:2::/64'))
	);
	pg_assert_same(
		array($rows[0], $rows[2], $rows[3]),
		pg_waf_unban_rows($rows, array('mode' => 'all', 'target' => ''))
	);
	pg_assert_same(array(), pg_waf_unban_rows($rows, array('mode' => 'address', 'target' => '192.0.2.1')));

	// --all lifts the bans in force only: an expired automatic row bans nobody
	// and is the memory the ban ladder climbs from.
	$rows = array(
		array('ip_address' => '203.0.113.7', 'source' => 'auto', 'expires_at' => 5000),
		array('ip_address' => '198.51.100.1', 'source' => 'auto', 'expires_at' => 900),
		array('ip_address' => '198.51.100.2', 'source' => 'auto', 'expires_at' => 0),
		array('ip_address' => '198.51.100.3', 'source' => 'auto', 'expires_at' => 1000),
	);
	pg_assert_same(array($rows[0], $rows[2]), pg_waf_unban_rows($rows, array('mode' => 'all', 'target' => ''), 1000));
}

// Each picked row is deleted by its entry and its source: a hand-written
// block row on the address of an automatic ban stays when --all lifts that
// ban (the unique key is entry, list and source, so both rows can exist).
function test_waf_unban_delete_keeps_the_other_source()
{
	pg_assert_same(
		array(
			"DELETE FROM banned_ip_addresses WHERE ip_address = ? AND list_type = 'block' AND source = ?",
			array('203.0.113.7', 'auto'),
		),
		pg_waf_unban_delete(array('ip_address' => '203.0.113.7', 'source' => 'auto'), true)
	);

	// Before the list columns every row is a hand-written block entry.
	pg_assert_same(
		array("DELETE FROM banned_ip_addresses WHERE ip_address = ?", array('203.0.113.7')),
		pg_waf_unban_delete(array('ip_address' => '203.0.113.7', 'source' => 'manual'), false)
	);
}

// The command the ban e-mail and the usage text name.
function test_waf_unban_command()
{
	pg_assert_same('php waf_unban.php 203.0.113.7', pg_waf_unban_command('203.0.113.7'));
	pg_assert_same('php waf_unban.php 2001:db8:1:2::/64', pg_waf_unban_command('2001:db8:1:2::/64'));
}

// The throttle's address lock spares an allowed address, IPv4 or IPv6, and
// still counts the /64 of any other IPv6 address.
function test_login_throttle_address_subject_honours_allow_list()
{
	pg_assert_same('203.0.113.7', pg_login_throttle_address_subject('203.0.113.7', true, array()));
	pg_assert_same('', pg_login_throttle_address_subject('203.0.113.7', true, array('203.0.113.0/24')));
	pg_assert_same('203.0.113.7', pg_login_throttle_address_subject('203.0.113.7', true, array('198.51.100.0/24')));

	pg_assert_same('2001:db8:1:2::/64', pg_login_throttle_address_subject('2001:db8:1:2::7', true, array()));
	pg_assert_same('', pg_login_throttle_address_subject('2001:db8:1:2::7', true, array('2001:db8:1:2::7')));
	pg_assert_same('2001:db8:1:2::/64', pg_login_throttle_address_subject('2001:db8:1:2::7', true, array('2001:db8:1:3::/64')));

	pg_assert_same('', pg_login_throttle_address_subject('', true, array()));
	pg_assert_same('', pg_login_throttle_address_subject('10.0.0.5', false, array()));
}

// The ban e-mail names the command with the banned subject, escaped.
function test_waf_ban_notice_names_the_unban_command()
{
	$entry = array('when' => 1700000000, 'ip' => '2001:db8:1:2::9', 'subject' => '2001:db8:1:2::/64', 'rule' => 'rate-sensitive', 'minutes' => 60);

	pg_assert_contains('php waf_unban.php 2001:db8:1:2::/64', pg_waf_ban_notice_email_html($entry, array(), 'https://example.com/log'));
}

// A range names the same row however its base is written: an address inside
// it (copied with the prefix added), the IPv4-mapped form, upper case.
function test_waf_unban_entry_key_masks_the_base()
{
	pg_assert_same(pg_waf_unban_entry_key('2001:db8:1:2::/64'), pg_waf_unban_entry_key('2001:db8:1:2:abcd:ef01:2345:6789/64'));
	pg_assert_same(pg_waf_unban_entry_key('203.0.113.0/24'), pg_waf_unban_entry_key('203.0.113.77/24'));
	pg_assert_same(pg_waf_unban_entry_key('203.0.113.0/24'), pg_waf_unban_entry_key('::FFFF:203.0.113.0/120'));
	pg_assert_same(pg_waf_unban_entry_key('2001:db8::/32'), pg_waf_unban_entry_key('2001:DB8:0:0::/32'));
	pg_assert_same(pg_waf_unban_entry_key('0.0.0.0/0'), pg_waf_unban_entry_key('10.1.2.3/0'));

	pg_assert_true(pg_waf_unban_entry_key('203.0.113.0/24') !== pg_waf_unban_entry_key('203.0.113.0/25'));
	pg_assert_true(pg_waf_unban_entry_key('203.0.113.0/24') !== pg_waf_unban_entry_key('203.0.114.0/24'));
	pg_assert_true(pg_waf_unban_entry_key('2001:db8:1:2::/64') !== pg_waf_unban_entry_key('2001:db8:1:3::/64'));
	pg_assert_true(pg_waf_unban_entry_key('::/0') !== pg_waf_unban_entry_key('0.0.0.0/0'));
	pg_assert_same('203.0.113.*', pg_waf_unban_entry_key('203.0.113.*'));

	$rows = array(array('ip_address' => '2001:db8:1:2::/64', 'source' => 'auto'));
	pg_assert_same($rows, pg_waf_unban_rows($rows, array('mode' => 'entry', 'target' => '2001:db8:1:2:aaaa::/64')));
}

// An address is taken in its one written form, the form the offence counters
// are keyed on: an IPv4 visitor copied as ::ffff:a.b.c.d is a.b.c.d.
function test_waf_unban_parse_args_normalizes_the_address()
{
	pg_assert_same(array('mode' => 'address', 'target' => '203.0.113.7'), pg_waf_unban_parse_args(array('::ffff:203.0.113.7')));
	pg_assert_same(array('mode' => 'address', 'target' => '2001:db8:1:2::7'), pg_waf_unban_parse_args(array('2001:DB8:1:2:0:0:0:7')));
}

// A list field is split on line breaks, commas and semicolons, each entry
// trimmed and written without spaces around its slash, so the ban mirror
// (which splits a line on spaces) reads the range the firewall enforces.
function test_waf_list_entries()
{
	pg_assert_same(
		array('203.0.113.0/24', '198.51.100.1', '2001:db8::/32', '10.0.0.*'),
		pg_waf_list_entries(" 203.0.113.0 / 24 \r\n\r\n198.51.100.1,;2001:db8:: /32\n10.0.0.*")
	);
	pg_assert_same(array(), pg_waf_list_entries(''));
	pg_assert_same(array(), pg_waf_list_entries(" \n , ; "));
	pg_assert_same(array(), pg_waf_list_entries(array('203.0.113.7')));

	// The guard and the save read the same entries.
	pg_assert_same(
		array('203.0.113.0/24'),
		pg_waf_own_address_blocks('203.0.113.7', pg_waf_list_entries('203.0.113.0 / 24'), array())
	);
}

// The addresses a firewall save is judged by: the one this request comes
// from and the one the next request will, under the Trusted Proxies list as
// the save stores it.
function test_waf_save_own_addresses()
{
	$server = array('REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '203.0.113.7');

	// A proxy listed in this save: the next request comes from the visitor.
	pg_assert_same(array('10.0.0.5', '203.0.113.7'), pg_waf_save_own_addresses('10.0.0.5', $server, '10.0.0.5 x-forwarded-for'));

	// A proxy removed in this save: the next request comes from the proxy.
	pg_assert_same(array('203.0.113.7', '10.0.0.5'), pg_waf_save_own_addresses('203.0.113.7', $server, ''));

	// Proxies unchanged: one address, as before.
	pg_assert_same(array('203.0.113.7'), pg_waf_save_own_addresses('203.0.113.7', $server, '10.0.0.0/8'));
	pg_assert_same(array('10.0.0.5'), pg_waf_save_own_addresses('10.0.0.5', $server, ''));

	// In one written form, so a mapped spelling is not a second address.
	pg_assert_same(array('203.0.113.7'), pg_waf_save_own_addresses('203.0.113.7', array('REMOTE_ADDR' => '::ffff:203.0.113.7'), ''));

	// No list column yet (null): the current address alone.
	pg_assert_same(array('10.0.0.5'), pg_waf_save_own_addresses('10.0.0.5', $server, null));
}

// The refusal names the address a block entry covers and the entries.
function test_waf_own_address_refusal()
{
	// A proxy listed in this save, a block entry covering the visitor behind it.
	pg_assert_same(
		array('ip' => '203.0.113.7', 'entries' => array('203.0.113.0/24')),
		pg_waf_own_address_refusal(array('10.0.0.5', '203.0.113.7'), array('198.51.100.0/24', '203.0.113.0/24'), array())
	);

	// A proxy removed in this save while a block entry covers the proxy.
	pg_assert_same(
		array('ip' => '10.0.0.5', 'entries' => array('10.0.0.0/8')),
		pg_waf_own_address_refusal(array('203.0.113.7', '10.0.0.5'), array('10.0.0.0/8'), array())
	);

	// Both covered: the current address is named first.
	pg_assert_same(
		array('ip' => '10.0.0.5', 'entries' => array('*.*.*.*')),
		pg_waf_own_address_refusal(array('10.0.0.5', '203.0.113.7'), array('*.*.*.*'), array())
	);

	// An allow entry covering the address makes it safe.
	pg_assert_same(array(), pg_waf_own_address_refusal(array('10.0.0.5', '203.0.113.7'), array('203.0.113.0/24'), array('203.0.113.7')));

	// Unchanged proxies, nothing covering: nothing refused.
	pg_assert_same(array(), pg_waf_own_address_refusal(array('203.0.113.7'), array('198.51.100.0/24'), array()));
	pg_assert_same(array(), pg_waf_own_address_refusal(array(), array('0.0.0.0/0'), array()));
}
