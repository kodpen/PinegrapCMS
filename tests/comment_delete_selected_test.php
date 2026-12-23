<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Delete Selected of the Comments list (view_comments.php,
 * delete_comments.php): a day of junk comments is cleaned up in one press,
 * each comment with the right its own screen asks and all that hangs on it.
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

function comment_delete_selected_test_source($file)
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

	return is_string($source) ? $source : '';
}

// The list offers it in its selection bar, asks first and posts the
// selection as one field with the form token.
function test_comment_delete_selected_on_the_list()
{
	$list = comment_delete_selected_test_source('view_comments.php');

	pg_assert_contains('action="delete_comments.php" method="post"', $list);
	pg_assert_contains('get_token_field()', $list);
	pg_assert_contains('<input type="hidden" name="selection">', $list);
	pg_assert_contains('value="Delete Selected" class="pg-button pg-button-ghost pg-button-sm is-deleting" data-confirm-content="', $list);
	pg_assert_contains('JSON.stringify(event.detail.payload)', $list);
}

// The endpoint checks the token and, for each comment, the page's folder.
function test_comment_delete_selected_checks_each_comment()
{
	$delete = comment_delete_selected_test_source('delete_comments.php');
	$token = strpos($delete, 'validate_token_field();');
	$right = strpos($delete, "check_edit_access(\$comment['page_folder']) != true");
	$gone = strpos($delete, 'pg_comment_delete($comment)');

	pg_assert_true(($token !== false) && ($right !== false) && ($gone !== false), 'the token, the right and the delete');
	pg_assert_true(($token < $right) && ($right < $gone), 'in this order');
	pg_assert_contains("validate_area_access(\$user, 'user');", $delete);
}

// The screen's Delete and the list's are one function.
function test_comment_delete_selected_shares_the_screens_delete()
{
	pg_assert_contains('pg_comment_delete(array(', comment_delete_selected_test_source('edit_comment.php'));

	$shared = comment_delete_selected_test_source('includes/fn/comment_delete.php');

	foreach (array('DELETE FROM files WHERE id', 'pg_comment_likes_forget_ids(', "pg_notification_delete_for_record('comment_id'", 'pg_product_question_delete_answers(', 'pg_comment_refresh_record_info(', 'pg_review_comment_changed(') as $part) {
		pg_assert_contains($part, $shared);
	}
}
