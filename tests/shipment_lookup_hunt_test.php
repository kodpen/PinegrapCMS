<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults a read of the guest parcel lookup found
 * (includes/fn/shipment_lookup.php, track_shipment.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The per-address counter is a fixed window that starts on the hour
// (waf_rate_record()): a visitor refused at 10:59:30 may look up again at
// 11:00, so Retry-After says 30 seconds, not a whole hour.
function test_shipment_lookup_retry_after_ends_with_the_window()
{
	$hour = 3600 * 500000;

	pg_assert_same(3600, pg_shipment_lookup_retry_after($hour));
	pg_assert_same(30, pg_shipment_lookup_retry_after($hour + 3570));
	pg_assert_same(1, pg_shipment_lookup_retry_after($hour + 3599));
	pg_assert_same(2400, pg_shipment_lookup_retry_after($hour + 1200));
}

// The page sends the computed value, not the window's length.
function test_shipment_lookup_page_sends_computed_retry_after()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/track_shipment.php');
	$lookup = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/guest_order_lookup.php');

	pg_assert_same(1, preg_match('/Retry-After: \' \. \$lookup\[\'retry_after\'\]/', $source));
	pg_assert_same(1, preg_match('/\'retry_after\' => pg_shipment_lookup_retry_after\(time\(\)\)/', $lookup));
	pg_assert_same(0, preg_match('/Retry-After: \' \. PG_SHIPMENT_LOOKUP_WINDOW/', $source));
}
