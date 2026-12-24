<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a comment's announcement to its topic's author and followers
 * (includes/fn/comment_announce.php): once, at the first publishing, whatever
 * path publishes it. The claim, the stamps written without a mail, who is
 * written to, the messages kept while they are built, the general job's read
 * of what a cut run left, and the paths, before the column is there too. What
 * needs a database (two saves at once, a run cut in between) is run in a
 * sandbox instead.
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

function comment_announce_test_source($relative)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative);
}

function comment_announce_test_flat($sql)
{
	return trim((string) preg_replace('/\s+/', ' ', $sql));
}

// One UPDATE asks and answers, so of two saves at once one changes the row.
function test_comment_announce_claim_asks_and_stamps_in_one_update()
{
	pg_assert_same("UPDATE comments SET announced_timestamp = UNIX_TIMESTAMP() WHERE (id = '42') AND (published = '1') AND (announced_timestamp = 0)",
		comment_announce_test_flat(pg_comment_announce_claim_sql(42)));
	pg_assert_contains("(id = '7')", pg_comment_announce_claim_sql('7 OR 1=1'), 'the id is a number');
}

function test_comment_announce_stamp_of_a_row_written_without_a_mail()
{
	pg_assert_same(1700000000, pg_comment_announce_stamp('1', '1700000000'), 'a published comment counts as announced');
	pg_assert_same(1, pg_comment_announce_stamp(1, 0), 'without a time it is still not 0, which reads as not announced');
	pg_assert_same(0, pg_comment_announce_stamp('0', '1700000000'), 'a waiting one is announced when it is first published');
}

function test_comment_announce_stamp_of_a_copied_comment()
{
	pg_assert_same(500, pg_comment_announce_copy_stamp(array('announced_timestamp' => '500', 'published' => '1', 'created_timestamp' => '400')), 'the original\'s own');
	pg_assert_same(500, pg_comment_announce_copy_stamp(array('announced_timestamp' => '500', 'published' => '0', 'created_timestamp' => '400')), 'hidden after it was announced');
	pg_assert_same(400, pg_comment_announce_copy_stamp(array('announced_timestamp' => '0', 'published' => '1', 'created_timestamp' => '400')), 'the copy of a published comment never mails');
	pg_assert_same(0, pg_comment_announce_copy_stamp(array('announced_timestamp' => '0', 'published' => '0', 'created_timestamp' => '400')), 'one still waiting');

	$columns = pg_comment_copy_columns(array('announced_timestamp' => '500', 'published' => '1'), array(), false, false);
	pg_assert_same(array('announced_timestamp' => 500), $columns, 'the copied page writes it');
	pg_assert_same(array(), pg_comment_copy_columns(array('published' => '1'), array(), false, false), 'not before the upgrade added the column');
}

function test_comment_announce_targets()
{
	$row = array('item_type' => 'submitted_form', 'item_id' => '12', 'created_user_id' => '4', 'submitter_user_id' => '8',
		'comments_submitter_email_page_id' => '5', 'comments_watcher_email_page_id' => '9');

	pg_assert_same(array('submitter' => true, 'watchers' => true), pg_comment_announce_targets($row), 'the author and the followers');
	pg_assert_same(array('submitter' => false, 'watchers' => true), pg_comment_announce_targets(array('created_user_id' => '8') + $row), 'an author is not told of their own reply');
	pg_assert_same(array('submitter' => false, 'watchers' => true), pg_comment_announce_targets(array('item_type' => '', 'item_id' => '0') + $row), 'a page\'s comment has no author');
	pg_assert_same(array('submitter' => false, 'watchers' => false),
		pg_comment_announce_targets(array('comments_submitter_email_page_id' => null, 'comments_watcher_email_page_id' => null) + $row), 'a page without the e-mails, or no page');
	pg_assert_same(array('submitter' => false, 'watchers' => false), pg_comment_announce_targets(null));
}

// The two comment e-mails hand their message over; nothing else is kept.
function test_comment_announce_keeps_messages_only_while_it_builds()
{
	$message = array('to' => 'one@example.test', 'queue' => true);

	pg_assert_same(false, pg_comment_announce_list('add', $message), 'nothing is kept outside');
	pg_comment_announce_list('open');
	pg_assert_same(true, pg_comment_announce_mail($message), 'kept, not sent');
	pg_assert_same(array($message), pg_comment_announce_list('close'), 'handed over');
	pg_assert_same(false, pg_comment_announce_list('add', $message), 'closed again');

	foreach (array('send_comment_email_to_custom_form_submitter', 'send_comment_email_to_watchers') as $function) {
		$source = pg_test_function_source($function);
		pg_assert_same(1, substr_count($source, 'pg_comment_announce_mail(array('), $function . ' hands its message over');
		pg_assert_same(0, preg_match('/(?<![\w])email\(/', $source), $function . ' sends nothing itself');
	}
}

// Rows and stamp in one transaction, the stamp last.
function test_comment_announce_store_is_all_or_nothing()
{
	$source = pg_test_function_source('pg_comment_announce_store');
	$last = -1;

	foreach (array('START TRANSACTION', 'pg_mail_enqueue(', 'pg_comment_announce_claim(', '"COMMIT"', '"ROLLBACK"') as $step) {
		$at = strpos($source, $step);
		pg_assert_true(($at !== false) && ($at > $last), $step . ' comes in its place');
		$last = (int) $at;
	}

	$announce = pg_test_function_source('pg_comment_announce');
	pg_assert_true(strpos($announce, 'pg_comment_announce_store(') < strpos($announce, 'pg_comment_announce_send_row('), 'sent only from the stored rows');
}

function test_comment_announce_missed_sql()
{
	$sql = comment_announce_test_flat(pg_comment_announce_missed_sql(1000000));

	pg_assert_same(2, substr_count($sql, "(created_timestamp <= 999400) AND (last_modified_timestamp <= 999400) AND (published = '1') AND (announced_timestamp = 0) AND (page_id > 0)"), 'untouched for ten minutes, on a page');
	pg_assert_contains('(created_timestamp >= 913600)', $sql, 'one half by the writing time');
	pg_assert_contains('(last_modified_timestamp >= 913600)', $sql, 'one by the last change');
	pg_assert_contains(' UNION ', $sql);
	pg_assert_contains(' LIMIT 20', $sql);

	$missed = pg_test_function_source('pg_comment_announce_missed');
	pg_assert_contains('pg_schema_upgrade_pending()', $missed, 'not while an upgrade is under way');
	pg_assert_contains("array('claim_first' => true)", $missed, 'each is tried once more only');
	pg_assert_contains('pg_comment_announce_missed();', comment_announce_test_source('job.php'), 'the general job calls it');
}

// The two e-mails are sent from the one function that asks the stamp.
function test_comment_announce_is_the_only_sender()
{
	$senders = array();
	$callers = array();
	$dir = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($dir as $file) {
		$path = str_replace('\\', '/', substr((string) $file, strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) !== '.php') || (strpos($path, 'data/') === 0)) {
			continue;
		}

		$source = (string) file_get_contents((string) $file);

		if (preg_match('/(?<!function )\bsend_comment_email_to_(?:custom_form_submitter|watchers)\(\$/', $source)) {
			$senders[] = $path;
		}

		if (preg_match('/(?<!function )\bpg_comment_announce\(\$/', $source)) {
			$callers[] = $path;
		}
	}

	sort($callers);
	pg_assert_same(array('includes/fn/comment_announce.php'), $senders, 'nothing else sends them');
	pg_assert_same(array('add_comment.php', 'includes/api/resources/comments.php', 'includes/fn/activitypub_comments.php', 'includes/fn/comment_announce.php',
		'includes/fn/order_completion.php', 'includes/forms/comment_form.php', 'includes/workspace/assist_upkeep.php', 'job.php'), $callers, 'the paths that announce');
}

// A path that publishes without a mail writes the stamp with the row.
function test_comment_announce_silent_paths_stamp()
{
	pg_assert_contains('pg_comment_announce_stamp($published, $time)', comment_announce_test_source('includes/import/write_comment.php'), 'an imported comment');
	pg_assert_contains('", announced_timestamp"', pg_test_function_source('pg_product_question_answer_save'), 'a staff answer');
	pg_assert_contains('", UNIX_TIMESTAMP()"', pg_test_function_source('pg_product_question_answer_save'));
}

function test_comment_announce_api_dry_run_asks_the_stamp()
{
	$source = comment_announce_test_source('includes/api/resources/comments.php');

	pg_assert_contains("'emails'  => \$publishing && pg_comment_announce_would_mail(\$id)", $source);
	pg_assert_contains("(int) \$row['announced_timestamp'] === 0", pg_test_function_source('pg_comment_announce_would_mail'));
}

// Files land before the upgrade adds the column: until then the e-mails go
// out as they did, and no statement names it.
function test_comment_announce_without_the_column()
{
	$announce = pg_test_function_source('pg_comment_announce');
	$ready = strpos($announce, 'if (!pg_comment_announce_ready()) {');
	$claim = strpos($announce, 'pg_comment_announce_claim(');

	pg_assert_true(($ready !== false) && ($claim !== false) && ($ready < $claim), 'the stamp is asked only once the column is there');
	pg_assert_contains("(pg_comment_announce_ready() ? 'comments.announced_timestamp' : '0 AS announced_timestamp')", pg_test_function_source('pg_comment_announce_row'));
	pg_assert_contains('if (!pg_comment_announce_ready() ||', pg_test_function_source('pg_comment_announce_missed'), 'the general job waits for it');
	pg_assert_contains('if (pg_comment_announce_ready()) {', comment_announce_test_source('includes/import/write_comment.php'));
}
