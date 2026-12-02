<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the read limit of the visitor notifications door
 * (includes/fn/site_push.php, site_push.php): a read with a valid secret is
 * counted against its own subscription, never against the address, so many
 * subscribers behind one shared address all get their message; a read with
 * an unknown secret is counted against the address. The runner has no
 * connection, so the counter is an in-memory stand-in for the waf_rate
 * buckets.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_push.php');

/**
 * An in-memory counter with waf_rate_exceeded()'s rule: this read counted,
 * over the limit when the count passes it.
 */
function _site_push_read_limit_counter(array &$hits)
{
	return function ($subject, $scope) use (&$hits) {
		$key = $subject . '|' . $scope;
		$hits[$key] = isset($hits[$key]) ? $hits[$key] + 1 : 1;

		return $hits[$key] > PG_SITE_PUSH_READ_LIMIT;
	};
}

function test_site_push_read_limit_valid_reads_from_one_address_all_answered()
{
	$hits = array();
	$counter = _site_push_read_limit_counter($hits);
	$refused = 0;

	for ($id = 1; $id <= PG_SITE_PUSH_READ_LIMIT + 1; $id++) {
		if (pg_site_push_read_over($id, '203.0.113.7', $counter)) {
			$refused++;
		}
	}

	pg_assert_same(0, $refused, '121 subscribers behind one address all read their message');
	pg_assert_false(isset($hits['203.0.113.7|site_push_read']), 'a valid secret never counts against the address');
}

function test_site_push_read_limit_unknown_secrets_refused_valid_still_answered()
{
	$hits = array();
	$counter = _site_push_read_limit_counter($hits);
	$refused_at = 0;

	for ($i = 1; $i <= PG_SITE_PUSH_READ_LIMIT + 1; $i++) {
		if (pg_site_push_read_over(0, '203.0.113.7', $counter) && !$refused_at) {
			$refused_at = $i;
		}
	}

	pg_assert_same(PG_SITE_PUSH_READ_LIMIT + 1, $refused_at, 'unknown secrets from one address are refused from the 121st on');
	pg_assert_false(pg_site_push_read_over(5, '203.0.113.7', $counter), 'a valid secret from that address is still answered');
}

function test_site_push_read_limit_one_key_held_by_itself()
{
	$hits = array();
	$counter = _site_push_read_limit_counter($hits);
	$refused_at = 0;

	for ($i = 1; $i <= PG_SITE_PUSH_READ_LIMIT + 1; $i++) {
		$ip = '198.51.100.' . ($i % 200);

		if (pg_site_push_read_over(9, $ip, $counter) && !$refused_at) {
			$refused_at = $i;
		}
	}

	pg_assert_same(PG_SITE_PUSH_READ_LIMIT + 1, $refused_at, 'one valid secret past its own limit is refused, from any address');
	pg_assert_false(pg_site_push_read_over(10, '198.51.100.1', $counter), 'another subscription is not held by it');
}

function test_site_push_read_limit_nothing_to_count_by()
{
	$hits = array();
	$counter = _site_push_read_limit_counter($hits);

	pg_assert_false(pg_site_push_read_over(0, '', $counter), 'no subscription and no address: not refused, as the door before');
	pg_assert_same(array(), $hits, 'and nothing counted');
}

function test_site_push_read_limit_bucket_fits_the_rate_table()
{
	// waf_rate.bucket_key is VARCHAR(64): a 40-character hash, '|' and the scope.
	pg_assert_true(41 + strlen(PG_SITE_PUSH_READ_KEY_SCOPE) <= 64, 'the subscription bucket needs no schema change');
}

function test_site_push_read_limit_door_counts_with_the_secret()
{
	$door = file_get_contents(PG_FUNCTIONS_DIR . '/site_push.php');

	pg_assert_contains("pg_site_push_throttled(\$kind, \$_POST['secret'] ?? '')", $door, 'the door hands the secret to the read limit');
	pg_assert_true(strpos($door, 'pg_site_push_door_refusal(') < strpos($door, 'pg_site_push_waiting_message('), 'a refused read is answered before the message is marked read');
}
