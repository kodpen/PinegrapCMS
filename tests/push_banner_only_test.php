<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a bell row that exists only to carry a device banner (the
 * overdue digest with Panel notification off and Device notification on):
 * it is read for everybody from the start, by a read mark with no time, and
 * the push queue and the service worker still take it.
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

// The rows the worker may still draw: this person's, read by the timeless
// mark, waiting in the push queue or written within the hour.
function test_push_banner_only_rows()
{
	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec('CREATE TABLE notifications (id INTEGER, action TEXT, timestamp INTEGER)');
	$db->exec('CREATE TABLE notification_reads (notification_id INTEGER, user_id INTEGER, timestamp INTEGER)');
	$db->exec('CREATE TABLE push_queue (user_id INTEGER, source TEXT, reference_id INTEGER)');

	$now = 1800000000;
	$db->exec("INSERT INTO notifications VALUES
		(1, 'erp_overdue', " . ($now - 60) . "),
		(2, 'erp_overdue', " . ($now - 60) . "),
		(3, 'erp_overdue', " . ($now - 7200) . "),
		(4, 'erp_overdue', " . ($now - 7200) . "),
		(5, 'erp_overdue', " . ($now - 60) . ")");
	// 2 was read by the person, 5 is somebody else's mark.
	$db->exec("INSERT INTO notification_reads VALUES (1, 7, 0), (2, 7, " . ($now - 30) . "), (3, 7, 0), (4, 7, 0), (5, 8, 0)");
	// 4 is still being retried.
	$db->exec("INSERT INTO push_queue VALUES (7, 'notification', 4), (8, 'notification', 3)");

	$ids = array();

	foreach ($db->query(pg_notification_banner_only_sql(7, $now)) as $row) {
		$ids[] = (int) $row['id'];
	}

	sort($ids);
	pg_assert_same(array(1, 4), $ids);
}

// The queue does not drop such a row as read, the worker's list has it, and
// the digest writes the timeless mark.
function test_push_banner_only_rows_are_asked_for()
{
	$push = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/push.php');
	$panel = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/notifications.php');
	$digest = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/notify.php');

	pg_assert_contains('!pg_notification_banner_only($reference_id, $user_id)', $push, 'the push queue');
	pg_assert_contains('pg_notification_banner_only_rows($user[\'id\'])', $panel, 'the worker\'s list');
	pg_assert_contains("SELECT '\" . (int) \$notification_id . \"', user_id, 0 FROM user", $digest, 'the digest\'s mark');
}
