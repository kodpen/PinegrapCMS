<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the scheduled mails that call a customer into the shop while it
 * is switched off (Site Settings > Commerce): back-in-stock notices and
 * expiring store credit wait (pg_cron_waits()), a due abandoned order mail
 * is cancelled (email_campaign_job.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_cron_shop_off_customer_notices_wait()
{
	foreach (array('stock_notify', 'store_credit_notice', 'order_proof_reminder') as $name) {
		pg_assert_true(pg_cron_waits_for_shop($name, false), $name . ' waits while the shop is off');
		pg_assert_false(pg_cron_waits_for_shop($name, true), $name . ' goes while it is on');
	}
}

// What is not about the shop, and what an order already placed is owed,
// keeps going.
function test_cron_shop_off_the_rest_keeps_going()
{
	foreach (array('email_campaign_job', 'membership_job', 'erp_overdue_job', 'sms_marketing', 'site_push', 'whatsapp_marketing', 'volunteer_calls', 'mail_job', 'job') as $name) {
		pg_assert_false(pg_cron_waits_for_shop($name, false), $name);
	}
}

function test_cron_waits_asks_both()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/cron.php');
	$body = substr($source, strpos($source, 'function pg_cron_waits('));
	$body = substr($body, 0, strpos($body, "\n}"));

	pg_assert_contains('pg_cron_waits_in_maintenance($name,', $body);
	pg_assert_contains('pg_cron_waits_for_shop($name,', $body);
}

function test_cron_shop_off_abandoned_order_mail_is_cancelled()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/email_campaign_job.php');
	$cancel = strpos($source, "email_campaigns.status = 'cancelled'");
	$read = strpos($source, 'function email_campaign_job_prepare(');

	pg_assert_true(($cancel !== false) && ($cancel < $read));
	pg_assert_contains("(\" . (ECOMMERCE ? '1 = 0' : '1 = 1') . \")", substr($source, $cancel, $read - $cancel));
}
