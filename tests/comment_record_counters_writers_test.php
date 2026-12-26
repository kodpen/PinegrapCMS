<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a new comment leaves the counter row of its form record to
 * pg_comment_refresh_record_info(): Add Comment (add_comment.php) and a
 * product that comments on order (pg_order_complete_line_comments() in
 * includes/fn/order_completion.php) never delete the row, which holds the
 * record's number of views, and no other file writes the comment counters.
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

function test_comment_record_counters_writers_use_the_one_rebuild()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_comment.php');

	pg_assert_contains("if ((\$published == '1') && (\$page_type == 'form item view')) {\n    pg_comment_refresh_record_info(\$page_id, \$item_type, \$item_id);\n}", $source, 'Add Comment, for a published comment on a record');

	$insert = strpos($source, 'INSERT INTO comments');
	$refresh = strpos($source, 'pg_comment_refresh_record_info(');
	$mail = strpos($source, 'pg_comment_announce(');

	pg_assert_true(($insert !== false) && ($refresh !== false) && ($insert < $refresh), 'after the comment is stored');
	pg_assert_true(($mail === false) || ($refresh < $mail), 'before the e-mails, whose subject reads the counters');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');
	preg_match('/^function pg_order_complete_line_comments\(.*?^\}/ms', $source, $match);
	$body = isset($match[0]) ? $match[0] : '';
	$insert = strpos($body, 'INSERT INTO comments');
	$refresh = strpos($body, 'pg_comment_refresh_record_info($page_id, $item_type, $item_id);');
	$mail = strpos($body, 'send_comment_email_to_administrators(');

	pg_assert_true(($insert !== false) && ($refresh !== false) && ($mail !== false) && ($insert < $refresh) && ($refresh < $mail), 'the order\'s comment: stored, counted, mailed');
}

function test_comment_record_counters_writers_never_replace_the_row()
{
	foreach (array('/add_comment.php', '/includes/fn/order_completion.php') as $file) {
		pg_assert_false(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . $file), 'submitted_form_info') !== false, $file . ' does not touch the row itself');
	}
}
