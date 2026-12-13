<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults the bug hunt of product reviews fixed: the star field
 * of Comment Moderation, and the store's reply written by the Workspace
 * assistant's site upkeep.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Comment Moderation draws the stars the comment has. A review written
// without stars checks no radio, and the filled star is every label's
// default look, so it read as a five-star review; with no radio checked
// the five stars are drawn as outlines.
function test_reviews_hunt_moderation_no_stars_outlined()
{
	$edit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_comment.php');

	pg_assert_contains('.rating:not(:has(.btn-check:checked)) label::before', $edit, 'no radio checked: outlines');
}

// The Workspace assistant's site upkeep answers a product review the way
// Comment Moderation does: in the store's reply under it. A reply comment
// under a review is a staff comment, which the product's review thread
// hides (verified purchases only), and the review stayed "Unanswered".
function test_reviews_hunt_assist_upkeep_store_reply()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_upkeep.php');

	pg_assert_true(ws_assist_up_store_reply('comment', true), 'a review is answered in the store reply');
	pg_assert_true(ws_assist_up_store_reply('', true), 'a review from before the kind column');
	pg_assert_false(ws_assist_up_store_reply('question', true), 'a product question keeps its staff answer');
	pg_assert_false(ws_assist_up_store_reply('answer', true));
	pg_assert_false(ws_assist_up_store_reply('comment', false), 'a page comment takes a reply under it');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/assist_upkeep.php');
	pg_assert_contains('seller_reply = ?, seller_reply_at = ?', $source, 'the write sets the reply and its date');
	pg_assert_contains('pg_review_reply_time(', $source, 'dated as the moderation screen dates it');
}

// A verified buyer's review keeps their own stars and words (architect,
// 2026-12-13, #15330): no save of the panel writes them, whatever is
// posted; the name, publishing, the schedule, featuring and the store's
// reply stay free, and a comment that is no verified review edits as before.
function test_reviews_hunt_verified_review_words_locked()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/forms/comment_form.php');

	pg_assert_true(pg_comment_review_locked(41), 'a verified review');
	pg_assert_true(pg_comment_review_locked('41'), 'read from the database');
	pg_assert_false(pg_comment_review_locked(0), 'a staff or older comment');
	pg_assert_false(pg_comment_review_locked(null));

	$posted = array('name' => 'Ayşe', 'message' => 'Changed words', 'rating' => '5', 'published' => '1', 'featured' => '0', 'seller_reply' => 'Thanks');

	pg_assert_same(array('name' => 'Ayşe', 'published' => '1', 'featured' => '0', 'seller_reply' => 'Thanks'), pg_comment_review_locked_columns($posted, 41), 'stars and words dropped');
	pg_assert_same($posted, pg_comment_review_locked_columns($posted, 0), 'another comment keeps every column');

	$form = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/comment_form.php');
	pg_assert_contains('pg_comment_review_locked_columns($columns', $form, 'the one writer of the edit screen and the quick edit applies the rule');

	// The Comments list's quick edit offers neither field for such a review.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_list_edit.php');
	$fields = array('name' => 1, 'message' => 1, 'published' => 1, 'rating' => 1);
	$review = array('comments_rating' => '1', 'kind' => 'comment', 'published' => '1', 'verified_order_id' => '41');

	pg_assert_same(array('name' => 1, 'published' => 1), pg_comment_quick_row_fields($review, $fields), 'no quick edit of a verified review\'s words or stars');
	pg_assert_same($fields, pg_comment_quick_row_fields(array('verified_order_id' => '0') + $review, $fields), 'an unverified comment as before');

	// Edit Comment draws them as text.
	$edit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_comment.php');
	pg_assert_contains('$review_locked = pg_comment_review_locked($verified_order_id);', $edit);
	pg_assert_contains('pg_comment_form_validate($liveform, $review_locked);', $edit, 'no message is asked for when it is not a field');
}
