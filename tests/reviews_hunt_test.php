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
