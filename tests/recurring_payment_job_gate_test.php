<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the gate of recurring_payment_job.php: a web request must come
 * from a signed-in user with e-commerce access before the job charges due
 * subscriptions, ends cancelled ones or disables PayPal profiles; the
 * scheduler (CLI or the job.php dispatcher) runs it without a session.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

function test_recurring_payment_job_gate_before_work()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/recurring_payment_job.php');

	$gate = strpos($source, 'if (!pg_cron_is_background_run()) {');
	$user = strpos($source, 'validate_user()');
	$access = strpos($source, 'validate_ecommerce_access($user)');
	$work = strpos($source, 'pg_subscription_renewals_run(');

	pg_assert_true($gate !== false, 'the job checks for a background run');
	pg_assert_true(($user !== false) && ($access !== false), 'a web run needs a user with e-commerce access');
	pg_assert_true(($work !== false) && ($gate < $user) && ($user < $access) && ($access < $work), 'the gate comes before any work');
}

// Which GetRecurringPaymentsProfileDetails answers end a legacy PayPal
// profile in the store. The keys PayPal leaves out are read as empty: a
// success has no L_ERRORCODE0, a failure no STATUS, and each read of a
// missing key logged a warning for every enabled profile on every run.
function test_recurring_payment_job_paypal_profile_ended()
{
	pg_assert_true(pg_paypal_recurring_profile_ended(array('ACK' => 'Failure', 'L_ERRORCODE0' => '11552')), 'an unknown profile ID ends it');

	foreach (array('Cancelled', 'CancelledProfile', 'Suspended', 'SuspendedProfile', 'Expired', 'ExpiredProfile') as $status) {
		pg_assert_true(pg_paypal_recurring_profile_ended(array('ACK' => 'Success', 'STATUS' => $status)), $status . ' ends it');
	}

	pg_assert_same(false, pg_paypal_recurring_profile_ended(array('ACK' => 'Success', 'STATUS' => 'Active')), 'an active profile stays');
	pg_assert_same(false, pg_paypal_recurring_profile_ended(array('ACK' => 'Success', 'STATUS' => 'Pending')), 'a pending profile stays');
	pg_assert_same(false, pg_paypal_recurring_profile_ended(array('ACK' => 'Failure', 'L_ERRORCODE0' => '10002')), 'a credentials error ends nothing');
	pg_assert_same(false, pg_paypal_recurring_profile_ended(array()), 'no answer (a cURL error) ends nothing');
	pg_assert_same(false, pg_paypal_recurring_profile_ended(null), 'no array ends nothing');

	set_error_handler(function ($no, $message) {
		throw new ErrorException($message, 0, $no);
	});

	try {
		pg_paypal_recurring_profile_ended(array('ACK' => 'Success', 'STATUS' => 'Active'));
		pg_paypal_recurring_profile_ended(array('ACK' => 'Failure', 'L_ERRORCODE0' => '10002'));
		$warned = '';
	} catch (ErrorException $e) {
		$warned = $e->getMessage();
	}

	restore_error_handler();

	pg_assert_same('', $warned, 'a missing key is read without a warning');
}

// The job uses that rule, and only asks PayPal about lines that hold a
// profile ID: an iyzico recurring line is marked enabled with no ID, and
// after a switch to PayPal Payments Pro the gateway answered 11552 for the
// empty ID, so the job ended the customer's membership and mailed them
// while the store kept charging their card.
function test_recurring_payment_job_asks_only_for_profile_ids()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/recurring_payment_job.php');

	pg_assert_contains("WHERE order_items.recurring_profile_enabled = '1'\n            AND order_items.recurring_profile_id != ''", $source);
	pg_assert_contains('if (pg_paypal_recurring_profile_ended($response)) {', $source);
	pg_assert_same(false, strpos($source, "\$response['L_ERRORCODE0']"), 'the job reads no answer key itself');
}

// A folder whose access was already gone is not counted as revoked in the
// activity log line.
function test_recurring_payment_job_counts_only_revoked_rows()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/recurring_payment_job.php');
	$completion = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');

	pg_assert_same(1, preg_match('/if \(pg_order_folder_access_profile_ended\([^\n]*\)\) \{\s*\$number_of_revoked_private_access\+\+;/', $source), 'counted only when the function says so');
	pg_assert_same(1, preg_match("/AND \(aclfolder_rights = '1'\)\"\);\s*return mysqli_affected_rows\(db::\\\$con\) > 0;/", $completion), 'which is when a row changed');
}
