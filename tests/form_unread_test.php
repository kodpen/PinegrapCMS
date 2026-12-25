<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the person's unread form submissions (includes/fn/form_unread.php):
 * the condition run on an in-memory SQLite copy of the tables, the Forms
 * panel's "Unread" entry address, and the places that use them (the main
 * menu's Forms row, the Submitted Forms filter, Edit Submitted Form).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_unread.php');

/**
 * The form ids the condition keeps on a sample: forms 1 to 5; notifications
 * as id => array(action, form_id, target_user_id, readed); reads as
 * array(notification_id, user_id).
 */
function _form_unread_kept($user_id, $reads_ready, $targets_ready)
{
	$db = new PDO('sqlite::memory:');
	$db->exec('CREATE TABLE forms (id INTEGER PRIMARY KEY)');
	$db->exec('CREATE TABLE notifications (id INTEGER PRIMARY KEY, action TEXT, form_id TEXT, target_user_id INT, readed INT)');
	$db->exec('CREATE TABLE notification_reads (notification_id INT, user_id INT)');

	foreach (array(1, 2, 3, 4, 5) as $id) {
		$db->exec('INSERT INTO forms VALUES (' . $id . ')');
	}

	$notifications = array(
		10 => array('form_submited', '1', 0, 0),
		11 => array('form_submited', '2', 0, 1),
		12 => array('form_submited', '3', 0, 0),
		13 => array('new_comment', '4', 0, 0),
		14 => array('form_submited', '5', 9, 0),
	);

	foreach ($notifications as $id => $n) {
		$db->prepare('INSERT INTO notifications VALUES (?, ?, ?, ?, ?)')->execute(array($id, $n[0], $n[1], $n[2], $n[3]));
	}

	// Person 7 read form 2's row; person 8 read form 1's.
	$db->exec('INSERT INTO notification_reads VALUES (11, 7)');
	$db->exec('INSERT INTO notification_reads VALUES (10, 8)');

	$result = $db->query('SELECT forms.id FROM forms WHERE ' . pg_form_unread_condition($user_id, $reads_ready, $targets_ready) . ' ORDER BY forms.id');
	pg_assert_true($result !== false, 'the condition runs');

	return $result ? array_map('intval', $result->fetchAll(PDO::FETCH_COLUMN)) : array();
}

// A person's own read marks count, another's do not; a comment's row and a
// row addressed to someone else are never counted.
function test_form_unread_condition()
{
	pg_assert_same(array(1, 3), _form_unread_kept(7, true, true), 'person 7: read form 2, form 5 is addressed to 9');
	pg_assert_same(array(2, 3), _form_unread_kept(8, true, true), 'person 8: read form 1');
	pg_assert_same(array(1, 2, 3, 5), _form_unread_kept(9, true, true), 'person 9 sees all four');
	pg_assert_same(array(1, 3, 5), _form_unread_kept(7, true, false), 'without targets every row is unaddressed');
	pg_assert_same(array(1, 3, 5), _form_unread_kept(7, false, false), 'without the reads table the shared flag');
}

// The entry opens the list on the filter with the others cleared; the
// period reaches back to the oldest unread submission past the default month.
function test_form_unread_menu_url()
{
	$now = mktime(12, 0, 0, 11, 28, 2026);
	$base = 'view_submitted_forms.php?unread=1&custom_form=%5BAll%5D&query=&payment=any&advanced_filters=false&answered=any&recent=0&sender=any';
	$month_ago = $now - 2678400;
	$default_start = '&start_month=' . date('m', $month_ago) . '&start_day=' . date('d', $month_ago) . '&start_year=' . date('Y', $month_ago);
	$stop = '&stop_month=11&stop_day=28&stop_year=2026';

	pg_assert_same($base . $default_start . $stop, pg_form_unread_menu_url(0, $now), 'none unread');
	pg_assert_same($base . $default_start . $stop, pg_form_unread_menu_url(mktime(9, 0, 0, 11, 20, 2026), $now), 'inside the default month');
	pg_assert_same($base . '&start_month=03&start_day=05&start_year=2025' . $stop, pg_form_unread_menu_url(mktime(9, 0, 0, 3, 5, 2025), $now), 'older than the default month');

	// The list keeps every filter in the session: a Not answered or a Last
	// 24 hours kept from the dashboard's Reply link hid unread rows the
	// count named.
	parse_str((string) parse_url(pg_form_unread_menu_url(0, $now), PHP_URL_QUERY), $query);
	pg_assert_same('any', $query['answered'] ?? null, 'Not answered is cleared');
	pg_assert_same('0', $query['recent'] ?? null, 'Last 24 hours is cleared');
}

// The Forms row, the list's filter and the edit screen use the module.
function test_form_unread_is_wired()
{
	$output = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/output.php');
	pg_assert_contains('$forms_unread = pg_form_unread_menu_count($user);', $output, 'the Forms row reads the count');
	pg_assert_contains("'{var:1} unread submission(s)'", $output, 'its hover sentence');
	pg_assert_contains('pg_form_unread_menu_url($forms_unread[\'oldest\'], time())', $output, 'the Unread entry');

	$list = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');
	pg_assert_contains("pg_submitted_form_list_value(\$state, 'unread') === '1'", $list, 'the list filter');

	$edit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	pg_assert_contains('pg_notification_record_opened(\'form_id\', $id, $user);', $edit, 'opening marks read');
}

// The kept count is the person's own: after "Log in as user" the session
// still holds the operator's count, which another person must not see.
function test_form_unread_kept_is_the_persons()
{
	$now = 1764400000;
	$kept = array('count' => 4, 'oldest' => 1700000000, 'at' => $now - 10, 'user' => 1);

	pg_assert_same(array('count' => 4, 'oldest' => 1700000000), pg_form_unread_kept($kept, 1, $now), 'the same person, inside the minute');
	pg_assert_same(null, pg_form_unread_kept($kept, 2, $now), 'another person counts afresh');
	pg_assert_same(null, pg_form_unread_kept(array('count' => 4, 'oldest' => 0, 'at' => $now - 10), 1, $now), 'a count kept without its person counts afresh');
	pg_assert_same(null, pg_form_unread_kept($kept, 1, $now + 60), 'a minute old');
	pg_assert_same(null, pg_form_unread_kept(null, 1, $now), 'nothing kept');
}

// A read, an unread mark or a delete in the bell, and a deleted submission,
// drop the kept count, so the next page counts again: before, the menu kept
// the old number for a minute and its Unread entry opened an empty list.
function test_form_unread_forget()
{
	$_SESSION['software']['menu_counts']['forms_unread'] = array('count' => 3, 'oldest' => 1, 'at' => time(), 'user' => 1);
	$_SESSION['software']['menu_counts']['to_ship'] = array('count' => 2, 'at' => time());

	pg_form_unread_forget();

	pg_assert_true(!isset($_SESSION['software']['menu_counts']['forms_unread']), 'the Forms count is dropped');
	pg_assert_true(isset($_SESSION['software']['menu_counts']['to_ship']), 'other kept counts stay');
	unset($_SESSION['software']['menu_counts']['to_ship']);

	$bell = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/notifications.php');
	pg_assert_true(substr_count($bell, 'pg_form_unread_forget();') >= 2, 'the bell\'s reads and deletes drop it');

	$writes = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');
	pg_assert_contains("pg_notification_delete_for_record('form_id'", $writes, 'a deleted submission drops it');

	$records = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');
	pg_assert_contains('pg_form_unread_forget();', $records, 'through the helper that deletes its bell rows');
	pg_assert_contains('pg_form_unread_forget();', (string) substr($records, (int) strpos($records, 'function pg_notification_record_opened(')), 'opening a submission drops it');
}
