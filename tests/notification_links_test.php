<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the screens the bell, the device banner and System Status link
 * to: 'Software files were changed' opens Repair Software only for an
 * administrator on a site that is not hosted (pg_software_repair_open_to(),
 * pg_ops_alert_reader_url(), includes/fn/ops_alerts.php), and 'A custom form
 * was submitted' reaches only whoever may edit the form's folder
 * (pg_notification_form_visible(), includes/notifications.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

// Repair Software is an administrator's screen and closed on a hosted site.
function test_notification_links_software_repair_open_to()
{
	pg_assert_true(pg_software_repair_open_to(0, false), 'administrator');
	pg_assert_true(pg_software_repair_open_to('0', false), 'role as read from the user row');
	pg_assert_false(pg_software_repair_open_to(0, true), 'hosted site');
	pg_assert_false(pg_software_repair_open_to(1, false), 'designer');
	pg_assert_false(pg_software_repair_open_to(2, false), 'manager');
	pg_assert_false(pg_software_repair_open_to(null, false), 'a caller with no role');
	pg_assert_false(pg_software_repair_open_to('', false), 'an empty role');
}

// The integrity alert opens Repair Software for whoever may use it, the
// dashboard for everyone else; the other codes keep their own screen.
function test_notification_links_ops_reader_url()
{
	pg_assert_same('software_repair.php', pg_ops_alert_reader_url('integrity', 0, false));
	pg_assert_same('welcome.php', pg_ops_alert_reader_url('integrity', 2, false));
	pg_assert_same('welcome.php', pg_ops_alert_reader_url('integrity', 1, false));
	pg_assert_same('welcome.php', pg_ops_alert_reader_url('integrity', 0, true));
	pg_assert_same('welcome.php', pg_ops_alert_reader_url('integrity', null, false));
	pg_assert_same('backups.php', pg_ops_alert_reader_url('backup_stale', 0, false));
	pg_assert_same('welcome.php', pg_ops_alert_reader_url('backup_stale', 2, false), 'the backup rule refuses a manager');
	pg_assert_same('welcome.php', pg_ops_alert_reader_url('backup_failed', null, false), 'and no reader');
	pg_assert_same('welcome.php', pg_ops_alert_reader_url('no_such_code', 0, false));
}

// The bell row and the banner take the reader's role.
function test_notification_links_display_takes_the_reader()
{
	$row = array('action' => 'ops', 'order_total' => 'integrity', 'title' => 'integrity');

	pg_assert_same('software_repair.php', pg_notification_display($row, 0)['url'], 'administrator');
	pg_assert_same('welcome.php', pg_notification_display($row, 2)['url'], 'manager');
	pg_assert_same('welcome.php', pg_notification_display($row)['url'], 'no reader');
}

// The panel's bell and banner pass the reader; the System Status chip drops
// its link where the screen would refuse.
function test_notification_links_callers_pass_the_reader()
{
	$panel = file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/notifications.php');
	pg_assert_same(2, substr_count($panel, "pg_notification_display(\$notification, \$user['role'])"), 'bell and banner');

	$widget = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/health_gauge.php');
	pg_assert_true(strpos($widget, "pg_software_repair_open_to(\$role, \$hosted)") !== false, 'System Status chip gate');
	pg_assert_true(strpos($widget, "\$role, pg_hosted(), \$mailboxes);") !== false, 'System Status chip passes the reader and hosting');
}

// A form submission is for whoever may edit the form's folder; a manager
// and above passes without a query.
function test_notification_links_form_submitted_folder()
{
	$rights = array('id' => 5, 'role' => 2, 'manage_forms' => true, 'manage_ecommerce' => false, 'manage_erp' => false);

	if (defined('FORMS') && (FORMS === true)) {
		pg_assert_true(pg_notification_visible(array('action' => 'form_submited', 'form_id' => 9), $rights));
	}

	pg_assert_true(pg_notification_form_visible(array('form_id' => 9), $rights));

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/notifications.php');
	pg_assert_true(strpos($source, '$rights[\'manage_forms\'] && pg_notification_form_visible($notification, $rights))') !== false, 'ladder branch');
	pg_assert_true(strpos($source, "'notifications.id, notifications.action, notifications.comment_id, notifications.form_id, notifications.order_total'") !== false, 'badge columns');
	pg_assert_true(strpos($source, "'id, action, comment_id, form_id, order_total, readed'") !== false, 'badge columns before the reads table');
	pg_assert_true(strpos($source, "'id, action, comment_id, form_id, order_total'") !== false, 'ladder columns, with an alert\'s code');

	$core = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/core.php');
	pg_assert_true(strpos($core, "'form_id'    => \$form_id") !== false, 'push queue row');
}

// "An order was not invoiced automatically" opens View Order, which asks for
// the commerce right: a person with only the accounting right would be led to
// "Access denied", so the row is not theirs.
function test_notification_links_auto_invoice_asks_for_the_commerce_right()
{
	pg_assert_true(pg_notification_auto_invoice_open_to(array('manage_erp' => true, 'manage_ecommerce' => true)), 'accounting and commerce');
	pg_assert_false(pg_notification_auto_invoice_open_to(array('manage_erp' => true, 'manage_ecommerce' => false)), 'accounting only');
	pg_assert_false(pg_notification_auto_invoice_open_to(array('manage_erp' => false, 'manage_ecommerce' => true)), 'commerce only');
	pg_assert_contains('pg_notification_auto_invoice_open_to($rights)', pg_test_function_source('pg_notification_visible'), 'the ladder asks it');
}

// An eBay account deletion: a request, one that names no order, and none.
function test_notification_links_ebay_account_deletion()
{
	$row = function ($title, $kind) {
		return pg_notification_display(array('id' => 1, 'action' => 'privacy_request', 'type' => 'warning', 'title' => $title, 'order_total' => $kind, 'timestamp' => (string) time()), 0);
	};

	$named = $row('12', 'marketplace');
	pg_assert_contains('names their orders', $named['description']);
	pg_assert_same('privacy_centre.php?view=requests&request=12', $named['url']);

	$none = $row('12', 'marketplace_none_named');
	pg_assert_false(strpos($none['description'], 'names their orders') !== false, 'no order is named');
	pg_assert_contains('No order here is counted as theirs', $none['description']);
	pg_assert_same($named['url'], $none['url']);

	$no_address = $row('<b>member', 'marketplace_no_address');
	pg_assert_contains('&lt;b&gt;member', $no_address['description'], 'the member is named, as text');
	pg_assert_same('privacy_centre.php?view=requests', $no_address['url'], 'no request to open');
}
