<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the save-time check of an IP list entry (waf_valid_ip_pattern()
 * in waf.php): an IPv4 wildcard entry whose part is past 255, or written with
 * a leading zero the matcher never meets, is refused instead of being stored
 * and never matching anything.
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

// A wildcard entry with a part past 255 can match no address: refused.
function test_waf_ip_pattern_refuses_part_past_255()
{
	foreach (array('999.1.1.1', '10.300.*.*', '256.0.0.0', '*.*.*.256', '1.2.3.1000', '010.*.*.*', '10.00.*.*') as $entry) {
		pg_assert_false(waf_valid_ip_pattern($entry), $entry . ' must be refused');
	}
}

// Every entry the matcher can match is still accepted.
function test_waf_ip_pattern_accepts_valid_entries()
{
	foreach (array('10.0.*.*', '255.255.255.255', '*.*.*.*', '0.*.*.*', '192.168.1.0/24', '::1', '2001:db8::/32', '1.2.3.*') as $entry) {
		pg_assert_true(waf_valid_ip_pattern($entry), $entry . ' must be accepted');
	}
}

// What save accepts in the wildcard form, the matcher matches.
function test_waf_ip_pattern_save_and_match_agree()
{
	pg_assert_true(waf_ip_matches('10.0.5.7', '10.0.*.*'));
	pg_assert_true(waf_ip_matches('255.255.255.255', '255.255.*.255'));
	pg_assert_false(waf_ip_matches('10.1.1.1', '010.*.*.*'));
}
