<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the operations-alert e-mail's link to the Backup Manager
 * (includes/fn/ops_alerts.php): it follows the backup rule
 * (pg_backup_role_allowed()). An address whose account the rule allows gets
 * the link; every other address gets the same alert without it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Which codes link to the Backup Manager.
function test_ops_alert_backup_email_codes()
{
	pg_assert_true(pg_ops_alert_links_backups('backup_failed'));
	pg_assert_true(pg_ops_alert_links_backups('backup_stale'));
	pg_assert_false(pg_ops_alert_links_backups('backup_remote_failed'), 'the backup settings card');
	pg_assert_false(pg_ops_alert_links_backups('cron_stalled'));
	pg_assert_false(pg_ops_alert_links_backups('no_such_code'));
}

// An address is allowed when one of its accounts has a role the rule allows;
// an address without an account is not.
function test_ops_alert_backup_email_address_allowed()
{
	$roles = array('admin@example.com' => array(2, 0), 'staff@example.com' => array('2'), 'designer@example.com' => array('1'), 'user@example.com' => array(3));

	pg_assert_true(pg_ops_alert_address_backup_allowed('Admin@Example.com', $roles), 'case is ignored');
	pg_assert_true(pg_ops_alert_address_backup_allowed('designer@example.com', $roles), 'a designer sees backups');
	pg_assert_false(pg_ops_alert_address_backup_allowed('staff@example.com', $roles), 'a manager does not');
	pg_assert_false(pg_ops_alert_address_backup_allowed('user@example.com', $roles));
	pg_assert_false(pg_ops_alert_address_backup_allowed('site@example.com', $roles), 'no account');
}

// A code that does not link to the Backup Manager goes out as one e-mail
// with its link.
function test_ops_alert_backup_email_batches_other_code()
{
	$url = 'https://example.com/pinegrap/mail_queue.php';

	pg_assert_same(
		array(array('to' => array('a@example.com', 'b@example.com'), 'url' => $url)),
		pg_ops_alert_email_batches(array('a@example.com', 'b@example.com'), $url, false, array())
	);
}

// A backup code: the allowed addresses get the link, the rest the same alert
// without it; a batch with nobody in it is not sent.
function test_ops_alert_backup_email_batches_backup_code()
{
	$url = 'https://example.com/pinegrap/backups.php';
	$roles = array('admin@example.com' => array(0), 'staff@example.com' => array(2));

	pg_assert_same(
		array(
			array('to' => array('admin@example.com'), 'url' => $url),
			array('to' => array('staff@example.com', 'site@example.com'), 'url' => ''),
		),
		pg_ops_alert_email_batches(array('admin@example.com', 'staff@example.com', 'site@example.com'), $url, true, $roles),
		'mixed list'
	);

	pg_assert_same(
		array(array('to' => array('admin@example.com'), 'url' => $url)),
		pg_ops_alert_email_batches(array('admin@example.com'), $url, true, $roles),
		'only allowed addresses'
	);

	pg_assert_same(
		array(array('to' => array('site@example.com'), 'url' => '')),
		pg_ops_alert_email_batches(array('site@example.com'), $url, true, $roles),
		'nobody allowed: the alert still goes, without the link'
	);

	pg_assert_same(array(), pg_ops_alert_email_batches(array(), $url, true, $roles), 'no recipient');
}

// The body without a link has no "Open it in the panel" line.
function test_ops_alert_backup_email_body_without_link()
{
	$with = pg_ops_alert_email_html('No recent backup', '', 'https://example.com/pinegrap/backups.php');
	$without = pg_ops_alert_email_html('No recent backup', '', '');

	pg_assert_contains('backups.php', $with);
	pg_assert_false(strpos($without, '<a ') !== false, 'no link');
	pg_assert_contains('No recent backup', $without);
}
