<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The "Custom Form Submitted" campaigns of a form with a fee start when its
 * record is paid, once (pg_form_payment_mark_paid()).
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

/** What the payment made (helpers/form_campaign_payment_run.php); null without pdo_sqlite. */
function _form_campaign_payment(array $case)
{
	$output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/form_campaign_payment_run.php') . ' ' . escapeshellarg((string) json_encode($case)) . ' 2>&1');
	$seen = json_decode((string) $output, true);

	return is_array($seen) ? ($seen['made'] ?? null) : (string) $output;
}

function test_form_campaign_starts_at_the_payment_once()
{
	$paid = 'UPDATE orders SET paid_at = 1700000000';
	$campaign = 'campaign de {"action":"custom_form_submitted","action_item_id":4,"contact_id":9,"record":["forms",31]}';
	$all = array('gives', 'form.paid', 'mails', $campaign, 'account');

	foreach (array(
		'paid' => array(array('sql' => $paid), $all),
		'nobody paid' => array(array(), array()),
		'offline: completed, then recorded by staff' => array(array('steps' => array('', $paid)), $all),
		'the payment\'s message twice' => array(array('sql' => $paid, 'steps' => array('', '')), $all),
		'taken back, then paid again' => array(array('sql' => $paid, 'steps' => array('', 'UPDATE orders SET paid_at = 0', $paid)), $all),
		'the record deleted before the payment' => array(array('sql' => $paid . '; DELETE FROM forms'), array()),
		'nobody to write to' => array(array('sql' => $paid . '; UPDATE forms SET contact_id = 0'), array('gives', 'form.paid', 'mails', 'account')),
	) as $name => $case) {
		$seen = _form_campaign_payment($case[0]);

		if ($seen === null) {
			pg_assert_true(true, 'no pdo_sqlite on this runner');
			return;
		}

		pg_assert_same($case[1], $seen, $name);
	}
}

// Every door that starts the campaigns at the send leaves those of a record
// that owes a fee to its payment.
function test_form_campaign_waits_at_every_door()
{
	$site = str_replace("\r", '', pg_test_read_source(PG_FUNCTIONS_DIR . '/custom_form.php'));
	$finish = pg_test_function_source('pg_form_finish_send');
	$staff = pg_test_function_source('pg_send_custom_form_notifications');

	pg_assert_same(1, substr_count($site, 'create_auto_email_campaigns('), 'one place on the site');
	pg_assert_true(preg_match('/if \(\(\$form_address_outcome === \'\'\) && \(\$form_fee === null\)\) \{\s+create_auto_email_campaigns\(/', $site) === 1);
	pg_assert_true(preg_match('/if \(\(\$finish\[\'outcome\'\] === \'\'\) && \(\$finish\[\'fee\'\] === null\)\) \{\s+create_auto_email_campaigns\(/', $finish) === 1, 'a draft its sender or staff finish');
	pg_assert_true(preg_match('/SELECT order_id FROM forms [^\n]+<= 0\)\) \{\s+create_auto_email_campaigns\(/', $staff) === 1, 'a record staff complete again');
}

// The profile's "days after" are counted from the moment it is started.
function test_form_campaign_delay_counts_from_its_start()
{
	$write = pg_test_function_source('pg_auto_campaigns_write');

	pg_assert_true(preg_match('/\$current_timestamp = time\(\);.+case \'action\':\s+\$base_timestamp = \$current_timestamp;/s', $write) === 1);
}
