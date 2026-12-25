<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the author of a public thread as an ordinary follower of it
 * (includes/fn/comments.php).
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

// Whose threads are public: a private folder, the bin and a conversation are not.
function test_comment_thread_public_decision()
{
	foreach (array('public', 'guest', 'registration', 'membership') as $folder) {
		pg_assert_true(pg_comment_thread_public_decision($folder, false, 'public', null), $folder);
	}

	pg_assert_true(pg_comment_thread_public_decision('public', false, 'logged_in', null), 'a record view for members');
	pg_assert_true(pg_comment_thread_public_decision('public', false, null, 0), 'a classic Form Item View');
	pg_assert_false(pg_comment_thread_public_decision('public', false, 'submitter_only', null), 'a conversation');
	pg_assert_false(pg_comment_thread_public_decision('public', false, null, 1), 'a classic conversation');
	pg_assert_false(pg_comment_thread_public_decision('private', false, 'public', null), 'a private folder');
	pg_assert_false(pg_comment_thread_public_decision('public', true, 'public', null), 'the recycle bin');
	pg_assert_false(pg_comment_thread_public_decision('', false, 'public', null), 'no folder');
	pg_assert_false(pg_comment_thread_public_decision('public', false, null, null), 'a page without records');
}

// Each author is made a follower once: only records after the mark, nobody who follows already.
function test_comment_author_follow_sql()
{
	$sql = preg_replace('/\s+/', ' ', pg_comment_author_follow_sql('5', 7, 40, 90));

	pg_assert_contains("SELECT f.user_id, '5', f.id, 'submitted_form' FROM forms f", $sql);
	pg_assert_contains("(f.page_id = '7') AND (f.id > '40') AND (f.id <= '90')", $sql);
	pg_assert_contains("(w.user_id = f.user_id) OR ((w.email_address != '') AND " . pg_email_address_columns_sql('w.email_address', 'u.user_email') . ")", $sql);

	$sql = preg_replace('/\s+/', ' ', pg_comment_author_follow_sql(5, 7, 0, 90, ' AND u.user_disabled_at = 0', true));

	pg_assert_contains('INNER JOIN user u ON u.user_id = f.user_id', $sql, 'an account that is gone follows nothing');
	pg_assert_contains(' AND u.user_disabled_at = 0', $sql, 'nor a disabled one');
	pg_assert_contains("(c.opt_in = 0) AND (l.channel = 'email') AND (l.purpose = 'marketing') AND (l.status = 'refused')", $sql, 'nor somebody who turned e-mails off');

	$who = pg_comment_author_sql();

	pg_assert_contains('(f.contact_id = u.user_contact)', $who, 'a record filled in for somebody else is not its sender\'s');
	pg_assert_contains('(f.contact_id = 0) AND (f.ip_address <> 0)', $who, 'nor one entered in the panel');
}

// The address of the submitter e-mail is left out of the follower e-mail, letter case aside.
function test_comment_watchers_without()
{
	$watchers = array(
		array('user_id' => 7, 'user_email_address' => 'Ali@Example.com', 'watcher_email_address' => ''),
		array('user_id' => 0, 'user_email_address' => null, 'watcher_email_address' => 'ali@example.com '),
		array('user_id' => 8, 'user_email_address' => 'ece@example.com', 'watcher_email_address' => ''),
	);

	pg_assert_same(array($watchers[2]), pg_comment_watchers_without($watchers, 'ali@example.com'));
	pg_assert_same($watchers, pg_comment_watchers_without($watchers, ''), 'no submitter e-mail, nobody left out');
}

// One rule decides in the widget, the classic block and both e-mails.
function test_comment_author_follow_is_asked_everywhere()
{
	$read = function ($file) {
		return file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	};

	pg_assert_contains('!pg_comment_author_follows($page_id, $post_id,', $read('includes/fn/widgets_comments.php'), 'the widget');
	pg_assert_contains('pg_comment_author_follows(', $read('get_page_content.php'), 'the classic block');
	pg_assert_contains('pg_comment_author_follow_sent((int) $_POST[\'page_id\'], (int) $form_id);', $read('custom_form.php'), 'the topic sent');

	$mail = $read('includes/fn/mail.php');

	pg_assert_contains('if (pg_comment_author_follows($page_id, $item_id)) {', $mail, 'no submitter e-mail to an author who follows');
	pg_assert_contains('pg_comment_watchers_without($watchers, pg_comment_submitter_mail_address($page_id, $item_type, $item_id, $writer_user_id))', $mail, 'nobody told twice');
}

// Two visits at once write one row, and a thread seen to before costs a read.
function test_comment_author_follow_sync_is_done_once()
{
	$sync = pg_test_function_source('pg_comment_author_follow_sync');
	$first = strpos($sync, 'pg_comment_author_follow_marks()');
	$lock = strpos($sync, 'GET_LOCK');

	pg_assert_true($first < strpos($sync, 'return true;') && strpos($sync, 'return true;') < $lock, 'no lock once done');
	pg_assert_true(strpos($sync, 'pg_comment_author_follow_marks()', $lock) > $lock, 'the mark is read again under the lock');

	$draw = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_comments.php');

	pg_assert_contains('pg_comment_author_follows($page_id, $post_id, $signed_in && $audience[\'session\'] && !$as[\'sample\'])', $draw, 'a robot\'s visit writes nothing');
}
