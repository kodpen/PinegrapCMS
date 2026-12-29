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
require_once(__DIR__ . '/helpers/php_run.php');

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

// Both logs name a closed address in the panel's language, whatever language
// the sign-in page of the visitor speaks; an account by what was typed.
function test_login_lockout_names_the_address_for_the_shop()
{
	$out = pg_test_php_run('
		$page = "de:";
		$out = array();
		class LockedOut extends Exception {}
		function lang($text) { global $page; return $page . (is_array($text) ? str_replace(array("{var:1}", "{var:2}"), $text["vars"] ?? array("", ""), $text["string"]) : $text); }
		function pg_staff_lang($build) { global $page; $was = $page; $page = ""; $said = $build(); $page = $was; return $said; }
		function pg_log_lang($text) { return pg_staff_lang(function () use ($text) { return lang($text); }); }
		function pg_login_throttle_enabled() { return true; }
		function pg_login_throttle_limits() { return array("attempts" => 10, "attempts_address" => 50, "window" => 900, "lockout" => 3600); }
		function pg_login_throttle_subjects($name) { return ($name === "") ? array("a" => "203.0.113.9") : array("a" => "203.0.113.9", "u" => $name); }
		function pg_login_throttle_deny($limits) { throw new LockedOut(); }
		function waf_rate_sweep() {}
		function waf_rate_record($subject, $bucket, $window) { return 51; }
		function waf_rate_hold($subject, $bucket) {}
		function log_activity($text, $user) { $GLOBALS["out"][] = $text; }
		function waf_log_event($action, $rule, $category, $score, $target, $matched) { $GLOBALS["out"][] = $target; }
		' . pg_test_function_source('pg_login_record_failure') . '
		foreach (array("", "ada") as $name) { try { pg_login_record_failure($name); } catch (LockedOut $e) {} }
		echo json_encode($out);');

	pg_assert_same(array('sign-in locked for this address after 50 failed attempts', 'this address', 'sign-in locked for ada after 10 failed attempts', 'ada'), $out);
}
