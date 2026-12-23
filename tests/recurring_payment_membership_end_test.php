<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * When a recurring payment ends, the membership ends for every contact on the
 * member ID. recurring_payment_job.php itself runs here, in a PHP process of
 * its own: the gateway's answer and the rows are made up, the functions that
 * decide and write the membership are the real ones.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

/**
 * Runs the job with one profile the gateway calls cancelled.
 *
 * @param array $contacts id => array(member_id, end as days from today or '' for none)
 * @param array $options  expire (the product's Expire Membership), member (the buyer has a contact)
 * @return array ends (id => days from today or ''), left (contacts taken out of the membership
 *               group), log (activity lines), disabled (profiles turned off)
 */
function _recurring_membership_end_run(array $contacts, array $options = array())
{
	$options += array('expire' => 1, 'member' => true);

	return pg_test_php_run('
		date_default_timezone_set("Europe/Istanbul");
		define("PG_FUNCTIONS_DIR", $pg_dir);
		define("PG_CRON_DISPATCH", true);
		define("ECOMMERCE_CREDIT_DEBIT_CARD", true);
		define("ECOMMERCE_PAYMENT_GATEWAY", "PayPal Payments Pro");
		define("ECOMMERCE_PAYMENT_GATEWAY_MODE", "test");
		define("ECOMMERCE_PAYPAL_PAYMENTS_PRO_API_PASSWORD", "x");
		define("ECOMMERCE_PAYPAL_PAYMENTS_PRO_API_USERNAME", "x");
		define("ECOMMERCE_PAYPAL_PAYMENTS_PRO_API_SIGNATURE", "x");
		define("PROXY_ADDRESS", "");
		define("MEMBERSHIP_CONTACT_GROUP_ID", 7);

		$options = ' . var_export($options, true) . ';
		$contacts = array();
		$log = array();
		$left = array();
		$disabled = 0;

		foreach (' . var_export($contacts, true) . ' as $id => $contact) {
			$contacts[$id] = array(
				"id" => $id,
				"member_id" => $contact[0],
				"expiration_date" => ($contact[1] === "") ? "0000-00-00" : date("Y-m-d", strtotime($contact[1] . " days", strtotime(date("Y-m-d")))));
		}

		class db { public static $con = null; }

		function pg_cron_is_background_run() { return true; }
		function pg_audit_as_job($on) {}
		function pg_subscription_cancelled_ends_run($now) {}
		function pg_cron_ran($name) {}
		function pg_curl_tls($ch) {}
		function pg_audit_fetch($table, $id) { return array(); }
		function pg_audit_fetch_by($table, $column, $value) { return array(); }
		function pg_audit_record() {}
		function pg_audit_record_many() {}
		function pg_audience_ready() { return true; }
		function lang($line) { return is_array($line) ? strtr($line["string"], array("{var:1}" => $line["vars"][0])) : $line; }
		function log_activity($line) { $GLOBALS["log"][] = $line; }
		function e($value) { return $value; }

		function db_items($sql) {
			preg_match("/member_id = \'([^\']*)\'/", $sql, $member);
			return array_values(array_filter($GLOBALS["contacts"], function ($contact) use ($member) {
				return $contact["member_id"] === $member[1];
			}));
		}
		function db($sql) {
			preg_match("/id IN \(([^)]*)\)/", $sql, $ids);
			$ids = array_map("intval", explode(",", $ids[1]));
			if (strpos($sql, "DELETE FROM contacts_contact_groups_xref") === 0) {
				$GLOBALS["left"] = $ids;
				return true;
			}
			preg_match("/SET expiration_date = \'([^\']*)\'/", $sql, $set);
			foreach ($ids as $id) {
				$GLOBALS["contacts"][$id]["expiration_date"] = $set[1];
			}
			return true;
		}
		function db_q($sql, $values = array()) {
			if (strpos($sql, "UPDATE order_items SET recurring_profile_enabled") !== false) {
				$GLOBALS["disabled"]++;
			} elseif (strpos($sql, "UPDATE contacts SET expiration_date") !== false) {
				$GLOBALS["contacts"][$values[1]]["expiration_date"] = $values[0];
			}
			return true;
		}

		require($pg_dir . "/includes/fn/order_completion.php");
		require($pg_dir . "/includes/fn/subscription_renewal.php");

		$profiles = array(array(
			"order_item_id" => 100, "id" => "I-1", "order_id" => 10, 
			"recurring_profile_disabled_perform_actions" => 1,
			"recurring_profile_disabled_expire_membership" => $options["expire"],
			"recurring_profile_disabled_revoke_private_access" => 0,
			"recurring_profile_disabled_email" => 0,
			"grant_private_access" => 0,
			"user_id" => 5,
			"contact_id" => $options["member"] ? 1 : null,
			"member_id" => $options["member"] ? $contacts[1]["member_id"] : null,
			"expiration_date" => $options["member"] ? $contacts[1]["expiration_date"] : null));

		// The job in a namespace, where the database read, the gateway call
		// and the renewals run are the ones below.
		$job = (string) file_get_contents($pg_dir . "/recurring_payment_job.php");
		$job = str_replace(array("require(\'init.php\');", "db::\$con"), array("", "\\\\db::\$con"), substr($job, strlen("<?php")));

		eval(\'namespace job;
			function mysqli_query($con, $sql) { return true; }
			function mysqli_fetch_assoc($result) { return array_shift($GLOBALS["profiles"]); }
			function pg_subscription_renewals_run($now) {}
			function pg_base_move_settle($table) { return true; }
			function curl_init() { return true; }
			function curl_setopt() {}
			function curl_errno() { return 0; }
			function curl_error() { return ""; }
			function curl_exec() { return "ACK=Success&STATUS=Cancelled"; }
			\' . $job);

		$ends = array();

		foreach ($contacts as $id => $contact) {
			$ends[$id] = ($contact["expiration_date"] === "0000-00-00")
				? ""
				: (int) round((strtotime($contact["expiration_date"]) - strtotime(date("Y-m-d"))) / 86400);
		}

		echo json_encode(array("ends" => $ends, "left" => $left, "log" => $log, "disabled" => $disabled));
	');
}

function test_recurring_payment_end_closes_every_contact_on_the_member_id()
{
	$run = _recurring_membership_end_run(array(1 => array('M1', 20), 2 => array('M1', 300), 3 => array('M2', 20), 4 => array('M1', '')));

	pg_assert_same(array(1 => -1, 2 => -1, 3 => 20, 4 => ''), $run['ends'] ?? $run, 'the ones with an end closed yesterday; another member and one with no end stay');
	pg_assert_same(array(1, 2), $run['left'] ?? null, 'they leave the membership group');
	pg_assert_same(1, $run['disabled'] ?? null, 'the profile is turned off');
	pg_assert_contains('expired membership for 2 user(s)', implode("\n", $run['log'] ?? array()), 'each closed contact is counted');
}

function test_recurring_payment_end_asks_the_product_and_needs_a_member()
{
	foreach (array(array('expire' => 0), array('member' => false)) as $options) {
		$run = _recurring_membership_end_run(array(1 => array('M1', 20)), $options);

		pg_assert_same(array(1 => 20), $run['ends'] ?? $run, 'nothing closes');
		pg_assert_same(array(), $run['log'] ?? $run, 'nor is said to have');
	}

	$run = _recurring_membership_end_run(array(1 => array('', 20), 2 => array('', 20)));
	pg_assert_same(array(1 => 20, 2 => 20), $run['ends'] ?? $run, 'contacts without a member id are no members');
}

function _recurring_membership_end_contacts(array $ends)
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_membership_back.php');

	$contacts = array();

	foreach ($ends as $id => $end) {
		$contacts[] = array('id' => (string) $id, 'expiration_date' => $end);
	}

	return pg_order_membership_payment_ended_contacts('1', $contacts, '2026-12-23');
}

function test_recurring_payment_end_closes_an_end_that_is_today_or_later()
{
	pg_assert_same(array(1, 2, 3), _recurring_membership_end_contacts(array(1 => '2027-01-20', 2 => '2026-12-23', 3 => '2030-01-01')), 'also with another end than the buyer');
}

function test_recurring_payment_end_closes_the_buyer_with_no_end()
{
	foreach (array('0000-00-00', '', null) as $end) {
		pg_assert_same(array(1), _recurring_membership_end_contacts(array(1 => $end)), var_export($end, true));
	}
}

function test_recurring_payment_end_leaves_another_contact_with_no_end()
{
	foreach (array('0000-00-00', '', null) as $end) {
		pg_assert_same(array(1), _recurring_membership_end_contacts(array(1 => '2027-01-20', 2 => $end)), var_export($end, true));
	}
}

function test_recurring_payment_end_leaves_one_that_has_ended()
{
	pg_assert_same(array(), _recurring_membership_end_contacts(array(1 => '2026-12-22', 2 => '2025-01-01')), 'its date does not change');
}
