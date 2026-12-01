<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the sign-in lockout's length (includes/fn/auth.php, waf.php):
 * a lockout holds for login_throttle_lockout from the failure that opened
 * it (waf_rate_hold(), waf_rate_hold_active()), not until the next clock
 * boundary of that length, which ended a lock opened at 10:59 at 11:00.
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
require_once(__DIR__ . '/helpers/source_reader.php');

// A lock opened 30 seconds before a whole hour still holds after it.
function test_login_lockout_hold_runs_from_its_start()
{
	$start = 1767225570; // 2025-12-31 23:59:30 UTC, 30 s before an hour boundary

	pg_assert_true(waf_rate_hold_active($start, $start + 60, 3600), 'past the clock boundary');
	pg_assert_true(waf_rate_hold_active($start, $start + 3599, 3600), 'the last second');
	pg_assert_false(waf_rate_hold_active($start, $start + 3600, 3600), 'over after the lockout');
	pg_assert_false(waf_rate_hold_active(0, $start, 3600), 'no row');
	pg_assert_false(waf_rate_hold_active($start, $start, 0), 'no lockout length');
}

// The throttle opens, checks and reports its lock through the hold, never
// through a clock-aligned counter window.
function test_login_lockout_uses_the_hold()
{
	$record = pg_test_function_source('pg_login_record_failure');
	pg_assert_contains("waf_rate_hold(\$subject, 'lock' . \$scope)", $record);
	pg_assert_true(strpos($record, "waf_rate_record(\$subject, 'lock'") === false, 'no aligned lock window');

	$locked = pg_test_function_source('pg_login_throttle_locked');
	pg_assert_contains("waf_rate_hold_state(\$subject, 'lock' . \$scope, \$limits['lockout'])", $locked);

	$state = pg_test_function_source('pg_login_lock_state');
	pg_assert_contains("waf_rate_hold_state(\$subject, 'locku', \$limits['lockout'])", $state);
}
