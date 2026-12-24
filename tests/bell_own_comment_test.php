<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The bell leaves out a comment for the account that wrote it
 * (pg_notification_comment_own(), includes/notifications.php): its colleagues
 * see it, and a comment written signed out is nobody's own.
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
require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

// The writer's own comment, as the database hands the id: a string.
function test_bell_own_comment_is_the_writers()
{
	pg_assert_true(pg_notification_comment_own('7', 7), 'the writer');
	pg_assert_true(pg_notification_comment_own(7, '7'), 'the writer, the other way round');
	pg_assert_false(pg_notification_comment_own('7', 8), 'a colleague');
}

// Signed out, brought in from the Fediverse, or gone: nobody's own.
function test_bell_own_comment_without_an_account()
{
	foreach (array(0, '0', '', null, false) as $writer) {
		pg_assert_false(pg_notification_comment_own($writer, 7), 'no account: ' . var_export($writer, true));
		pg_assert_false(pg_notification_comment_own($writer, 0), 'no account, no reader: ' . var_export($writer, true));
	}
}

// The ladder reads the writer with the page's folder and asks the rule before
// the folder, so the bell, its count, the device banner and the API agree.
function test_bell_own_comment_ladder_asks_it()
{
	$visible = pg_test_function_source('pg_notification_comment_visible');

	pg_assert_contains('comments.created_user_id', $visible, 'the writer is read');
	pg_assert_contains("!pg_notification_comment_own(", $visible, 'the writer does not see it');
	pg_assert_contains('pg_folder_edit_access(', $visible, 'the folder is still asked');
	pg_assert_contains('return pg_notification_comment_visible($notification, $rights);', pg_test_function_source('pg_notification_visible'), 'the one ladder');
}
