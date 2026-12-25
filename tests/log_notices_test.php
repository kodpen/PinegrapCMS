<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a log screen shows when it could not be read
 * (includes/fn/log_notices.php): the notice of a read that did not finish,
 * the notice of a missing table, the dash in place of a list, and that the
 * log screens use them instead of an error page or a zero.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/log_notices.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/log_notices.php');
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/messages_sends.php');

function test_log_unread_notice_only_when_unread()
{
	pg_assert_same('', pg_log_unread_notice(false), 'everything was read');

	$notice = pg_log_unread_notice(true);
	pg_assert_contains('class="alert theme-warning" role="alert"', $notice);
	pg_assert_contains(lang('The database did not finish reading these records. Try again, or choose a shorter period.'), $notice);
}

// A screen without a period to choose does not offer one.
function test_log_unread_notice_without_a_period()
{
	$notice = pg_log_unread_notice(true, false);
	pg_assert_contains('role="alert"', $notice);
	pg_assert_contains(lang('The database did not finish reading these records. Try again.'), $notice);
	pg_assert_same('', pg_log_unread_notice(false, false));
}

function test_log_missing_table_notice_escapes_and_warns()
{
	$notice = pg_log_missing_table_notice('No <table> yet.');
	pg_assert_contains('alert theme-warning', $notice);
	pg_assert_contains('bi-exclamation-triangle', $notice);
	pg_assert_contains('No &lt;table&gt; yet.', $notice);
}

function test_log_unread_list_is_a_dash()
{
	pg_assert_contains('—', pg_log_unread_list());
	pg_assert_contains('class="card', pg_log_unread_list(), 'a list with no card of its own gets one');
	pg_assert_false(strpos(pg_log_unread_list(false), 'class="card') !== false, 'one inside a card does not');
}

// No screen writes the notice itself or answers a failed list with an error.
function test_log_screens_share_the_notices()
{
	foreach (array('view_performance_log.php', 'view_waf_log.php', 'view_not_found_log.php', 'view_log.php', 'messages_sends.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains('pg_log_unread_notice(', $source, $file);
		pg_assert_false(strpos($source, "lang('The database did not finish reading") !== false, $file . ' does not write the sentence itself');
	}

	foreach (array('view_performance_log.php', 'view_waf_log.php', 'view_not_found_log.php') as $file) {
		pg_assert_contains('pg_log_missing_table_notice(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}

	foreach (array('view_waf_log.php', 'view_not_found_log.php', 'view_log.php', 'messages_sends.php') as $file) {
		pg_assert_contains('pg_log_unread_list(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file . ' draws a dash for a list not read');
	}

	pg_assert_same(0, preg_match('/=== false\) \{\s*output_error\(/', (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_log.php')), 'Site Log: no error page for its list');
	pg_assert_same(0, preg_match('/or output_error\(/', strstr((string) file_get_contents(PG_FUNCTIONS_DIR . '/view_log.php'), 'validate_token_field();', true)), 'Site Log: no error page for its oldest entry');

	// The Audit trail: a missing table, a list or a filter's choices not read.
	$audit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_audit_log.php');
	pg_assert_contains('pg_log_missing_table_notice(', $audit);
	pg_assert_contains('pg_log_unread_notice(', $audit);
	pg_assert_contains('pg_log_unread_list(', $audit);
	// The CSV export stands first and answers with a file, so a failed one has
	// no screen to show a notice on; the list is everything after it.
	$list = (string) strstr($audit, 'fclose($audit_view_file);');
	pg_assert_contains('pg_log_unread_list(', $list, 'Audit trail: the list comes after the export');
	pg_assert_same(0, preg_match('/=== false\) \{\s*output_error\(/', $list), 'Audit trail: no error page for its list');
	pg_assert_same(0, preg_match('/\bdb_(values|items|item|value)\(/', $audit), 'a read that may fail uses db_q()');
	pg_assert_same(0, preg_match('/=== false\) \{\s*output_error\(/', (string) file_get_contents(PG_FUNCTIONS_DIR . '/messages_sends.php')), 'Sends: no error page for its list');
}

// A figure is the sum of its reads; one read that failed leaves it unknown,
// since a part of the sum would read as the whole.
function test_messages_sends_counts_total()
{
	$none = array('queued' => 0, 'sending' => 0, 'sent' => 0, 'failed' => 0, 'uncertain' => 0);

	pg_assert_same($none, pg_messages_sends_counts_total(array()), 'no queue set up: zeros');

	pg_assert_same(
		array('queued' => 6, 'sending' => 1, 'sent' => 0, 'failed' => 2, 'uncertain' => 3),
		pg_messages_sends_counts_total(array(
			array('queued' => '1', 'sending' => '1', 'sent' => null, 'failed' => '2'),
			array('queued' => 2, 'uncertain' => 3),
			array('queued' => 3),
		)),
		'an empty queue sums to null, which is none'
	);

	pg_assert_same(
		array('queued' => null, 'sending' => 1, 'sent' => 0, 'failed' => 0, 'uncertain' => 0),
		pg_messages_sends_counts_total(array(array('queued' => 4, 'sending' => 1), array('queued' => false))),
		'the waiting recipients were not read'
	);

	pg_assert_same(
		array('queued' => null, 'sending' => null, 'sent' => null, 'failed' => null, 'uncertain' => 5),
		pg_messages_sends_counts_total(array(array('queued' => false, 'sending' => false, 'sent' => false, 'failed' => false), array('queued' => 4, 'uncertain' => 5))),
		'a later read does not bring an unknown figure back'
	);
}
