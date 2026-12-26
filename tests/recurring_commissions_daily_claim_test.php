<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for update_recurring_commissions() in includes/fn/ecommerce.php: of
 * two requests that meet at the daily check only one writes the commissions
 * due, and a check that stopped half way loses no period.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/clock_turn.php');

// The function reads and writes the database, so it runs here in a namespace
// of its own whose database functions keep the rows in an array.
function recurring_commissions_daily_claim_test_load()
{
	if (function_exists('PgTestRecurringCommissions\update_recurring_commissions')) {
		return;
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	$start = strpos($source, 'function update_recurring_commissions(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) + 3 - $start);

	eval('namespace PgTestRecurringCommissions;
		const LAST_RECURRING_COMMISSION_CHECK_TIMESTAMP = "1000";
		class db { public static $con = null; }
		class store { public static $stored = 1000; public static $changed = 0; public static $profiles = array(); public static $commissions = array(); }
		function lang($text) { return $text; }
		function output_error($text) { throw new \Exception($text); }
		function pg_schema_has($name) { return false; }
		function pg_recurring_commission_store_run_sql($subscriptions) { return "(1 = 0)"; }
		function generate_commission_reference_code() { return "R"; }
		function mysqli_query($con, $sql) { return db_q($sql); }
		function mysqli_affected_rows($con) { return store::$changed; }
		function mysqli_fetch_assoc($rows) { $row = $rows->current(); $rows->next(); return $row; }
		function db_q($sql, $values = array()) {
			if (strpos($sql, "UPDATE config") === 0) {
				$claims = (strpos($sql, "WHERE last_recurring_commission_check_timestamp = ?") === false) || ((int) $values[0] === store::$stored);
				store::$changed = $claims ? 1 : 0;
				store::$stored = $claims ? time() : store::$stored;
				return true;
			}
			if (strpos($sql, "FROM recurring_commission_profiles") !== false) { return new \ArrayIterator(store::$profiles); }
			if (strpos($sql, "FROM commissions") !== false) { return new \ArrayIterator(store::$commissions); }
			store::$commissions[] = array("created_timestamp" => $values[5]);
			return true;
		}
		' . $body);
}

// A monthly profile whose third period falls due this month, and the stored
// check time as the request that reads it finds it.
function recurring_commissions_daily_claim_test_run($stored, $commissions)
{
	recurring_commissions_daily_claim_test_load();

	$store = 'PgTestRecurringCommissions\store';
	$store::$stored = $stored;
	$store::$commissions = $commissions;
	$store::$profiles = array(array(
		'id' => '4',
		'affiliate_code' => 'A1',
		'order_id' => '9',
		'amount' => '500',
		'start_date' => date('Y-m-d', mktime(0, 0, 0, (int) date('n') - 2, 1, (int) date('Y'))),
		'period' => 'monthly',
		'number_of_commissions' => '0',
	));

	call_user_func('PgTestRecurringCommissions\update_recurring_commissions');

	return count($store::$commissions);
}

function test_recurring_commissions_the_request_that_claims_the_day_writes()
{
	$count = pg_test_in_one(PG_TEST_ONE_DAY, function () {
		return recurring_commissions_daily_claim_test_run(1000, array());
	});
	pg_assert_same(3, $count, 'one commission a period');
}

function test_recurring_commissions_the_other_request_writes_nothing()
{
	// Another request moved the stored time on after this one read it.
	pg_assert_same(0, recurring_commissions_daily_claim_test_run(time(), array()), 'the day is already claimed');
}

function test_recurring_commissions_a_check_that_stopped_half_way_is_completed()
{
	// The run before stopped after its first period.
	$count = pg_test_in_one(PG_TEST_ONE_DAY, function () {
		$first = mktime(0, 0, 0, (int) date('n') - 2, 1, (int) date('Y'));

		return recurring_commissions_daily_claim_test_run(1000, array(array('created_timestamp' => (string) $first)));
	});
	pg_assert_same(3, $count, 'the next check writes the missing periods only');
}
