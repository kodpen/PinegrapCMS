<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rows of the System Status card's Alerts chip
 * (includes/fn/ops_alerts.php, includes/fn/health_gauge.php): a row's state
 * from the alert's type and whether its problem still holds, the chip's tone
 * from its rows, the link by the reader's role, and a detail row that wraps
 * instead of being cut.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Still open while the problem holds, Resolved once it is gone, Sent when the
// site cannot tell.
function test_ops_alert_status_row_state()
{
	pg_assert_same('open', pg_ops_alert_row_state(true));
	pg_assert_same('resolved', pg_ops_alert_row_state(false));
	pg_assert_same('sent', pg_ops_alert_row_state(null));
}

// The dot: the alert's tone while open, success once resolved, neutral when
// it cannot be told.
function test_ops_alert_status_row_dot()
{
	pg_assert_same('fail', pg_ops_alert_row_dot('error', 'open'));
	pg_assert_same('warn', pg_ops_alert_row_dot('warning', 'open'));
	pg_assert_same('ok', pg_ops_alert_row_dot('error', 'resolved'));
	pg_assert_same('ok', pg_ops_alert_row_dot('warning', 'resolved'));
	pg_assert_same('', pg_ops_alert_row_dot('error', 'sent'));
	pg_assert_same('', pg_ops_alert_row_dot('warning', 'sent'));
}

// The chip warns only while a row is still open.
function test_ops_alert_status_chip_tone()
{
	pg_assert_same('fg-warning', pg_ops_alert_chip_color(array('resolved', 'open', 'sent')));
	pg_assert_same('fg-secondary', pg_ops_alert_chip_color(array('resolved', 'sent')));
	pg_assert_same('fg-secondary', pg_ops_alert_chip_color(array('sent')));
	pg_assert_same('fg-secondary', pg_ops_alert_chip_color(array()));
}

// Whether the problem holds is read only for a code that names its fact, and
// only when the reading has that fact.
function test_ops_alert_status_holds_by_catalogue()
{
	$facts = array('backup_age' => false, 'cron' => true, 'security' => false);

	pg_assert_same(false, pg_ops_alert_holds('backup_stale', $facts));
	pg_assert_same(true, pg_ops_alert_holds('cron_stalled', $facts));
	pg_assert_same(false, pg_ops_alert_holds('security_finding', $facts));
	pg_assert_same(null, pg_ops_alert_holds('storage_unreachable', $facts), 'the reading has no storage fact');
	pg_assert_same(null, pg_ops_alert_holds('error_spike', $facts), 'a code without a fact');
	pg_assert_same(null, pg_ops_alert_holds('no_such_code', $facts));
}

// The link follows the bell: the code's screen, the dashboard for a screen
// the reader would be refused, none for a shop alert while commerce is off or
// for a reader below manager.
function test_ops_alert_status_row_href_by_role()
{
	pg_assert_same('backups.php', pg_ops_alert_row_href('backup_stale', 0, true, false));
	pg_assert_same('welcome.php', pg_ops_alert_row_href('backup_stale', 2, true, false), 'the backup rule refuses a manager');
	pg_assert_same('backups.php', pg_ops_alert_row_href('backup_failed', 1, true, false), 'a designer sees backups');
	pg_assert_same('settings_maintenance.php#pgset-backup', pg_ops_alert_row_href('backup_remote_failed', 2, true, false), 'the backup settings card is not the Backup Manager');
	pg_assert_same('software_repair.php', pg_ops_alert_row_href('integrity', 0, true, false));
	pg_assert_same('welcome.php', pg_ops_alert_row_href('integrity', 1, true, false), 'Repair Software refuses a designer');
	pg_assert_same('welcome.php', pg_ops_alert_row_href('integrity', 0, true, true), 'and everyone on a hosted site');
	pg_assert_same('view_returns.php?status=all', pg_ops_alert_row_href('return_spike', 2, true, false));
	pg_assert_same('', pg_ops_alert_row_href('return_spike', 0, false, false), 'a shop alert while commerce is off');
	pg_assert_same('', pg_ops_alert_row_href('backup_stale', 3, true, false), 'a reader below manager');
}

// A chip's rows reach a link for the reader only at drawing time: the cached
// row carries the code, never an address.
function test_ops_alert_status_chip_links_by_reader()
{
	$checks = array(array(
		'key' => 'Operations Alerts', 'icon' => 'bi-bell-fill', 'state' => 'warn', 'title' => 'Operations Alerts',
		'label' => 'Alerts', 'message' => '', 'value' => '1 in 7 days', 'generic' => false, 'href' => '', 'priority' => false,
		'detail' => array(array('label' => 'Software files were changed', 'state' => 'fail', 'word' => 'Still open', 'when' => 'Sent 2 hours ago', 'alert_code' => 'integrity')),
	));

	$admin = pg_system_status_chips($checks, 0);
	$designer = pg_system_status_chips($checks, 1);

	pg_assert_contains('Still open · Sent 2 hours ago', $admin);
	pg_assert_true(
		(strpos($admin, 'software_repair.php') !== false) || (strpos($admin, 'welcome.php') !== false),
		'the administrator gets a link'
	);
	pg_assert_false(strpos($designer, 'software_repair.php') !== false, 'Repair Software is not linked for a designer');
}

// A row's sentence wraps: no text-truncate, the time on the right, and the
// word a row brings replaces the generic one.
function test_ops_alert_status_detail_row_wraps()
{
	$row = pg_system_status_detail_row(array('label' => 'A long sentence', 'state' => '', 'word' => 'Sent', 'when' => '12 hours ago', 'href' => 'backups.php'));

	pg_assert_false(strpos($row, 'text-truncate') !== false, 'the sentence is not cut');
	pg_assert_contains('Sent · 12 hours ago', $row);
	pg_assert_contains('href="backups.php"', $row);
	pg_assert_contains('fg-secondary', $row, 'a neutral dot');

	$plain = pg_system_status_detail_row(array('label' => 'Job', 'state' => 'ok', 'when' => '3 minutes ago'));

	pg_assert_false(strpos($plain, '<a ') !== false, 'a row without an address is not a link');
}
