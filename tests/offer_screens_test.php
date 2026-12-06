<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the offer editor's pure helpers (edit_offer_f.php) that the
 * offer screens and the dashboard read: the days an offer has left, and
 * which order-discount result carries the offer's tier ladder.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/edit_offer_f.php');

// A range that crosses the autumn clock change is 25 hours longer than its
// days; counted in seconds and rounded up it read one day too many.
function test_offer_days_left_across_a_clock_change()
{
	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Berlin');
	try {
		pg_assert_same(10, _pg_offer_days_left('2026-10-30', '2026-10-20'), 'autumn change (25 October)');
		pg_assert_same(10, _pg_offer_days_left('2026-04-02', '2026-03-23'), 'spring change (29 March)');
		pg_assert_same(1, _pg_offer_days_left('2026-10-26', '2026-10-25'), 'the day of the change');
		pg_assert_same(0, _pg_offer_days_left('2026-10-20', '2026-10-30'), 'ended');
	} finally {
		date_default_timezone_set($zone);
	}
}
