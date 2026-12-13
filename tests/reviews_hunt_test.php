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
