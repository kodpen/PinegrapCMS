<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the recipients of the site's own e-mails
 * (includes/fn/mail_recipients.php): every setting and record that holds
 * one is named after a changed e-mail address and a deleted account.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/company_renamed.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_recipients.php');

function test_mail_recipients_every_recipient_setting_is_named()
{
	$settings = pg_company_renamed_settings();

	foreach (array('ops_alert_recipients', 'erp_overdue_notify_recipients', 'erp_accountant_email', 'ecommerce_reward_program_email_bcc_email_address',
		'ecommerce_email_address', 'registration_email_address', 'membership_email_address', 'affiliate_email_address') as $column) {
		pg_assert_true(isset($settings[$column]), $column . ' is looked at after a changed e-mail address');
	}

	pg_assert_same(count($settings), count(array_unique($settings)), 'each label names one setting');
}

function test_mail_recipients_whole_addresses_only()
{
	$wanted = array('can@agency.test', 'info@agency.test');

	pg_assert_same(array('can@agency.test'), pg_mail_recipients_named('Shop@site.test; CAN@agency.test', $wanted), 'any case, any separator');
	pg_assert_same(array(), pg_mail_recipients_named('turcan@agency.test', $wanted), 'a longer address is another one');
	pg_assert_same(array(), pg_mail_recipients_named(null, $wanted), 'an empty field');
}

function test_mail_recipients_lines()
{
	$lines = pg_mail_recipients_left_lines(array('can@agency.test' => array('Alert recipients' => 0, 'Order Receipt BCC' => 13)));

	pg_assert_same(1, count($lines));
	pg_assert_contains('Alert recipients, Order Receipt BCC (13)', $lines[0]);
	pg_assert_same(array(), pg_mail_recipients_left_lines(array()), 'nothing left, nothing said');
}

function test_mail_recipients_said_when_accounts_are_deleted()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/delete_users.php');
	$kept = strpos($source, "\$deleted_addresses[] = \$row['user_email'];");

	pg_assert_true(($kept !== false) && ($kept < strpos($source, 'pg_mail_recipients_left($deleted_addresses)')), 'the addresses of the deleted accounts are looked for');
}
