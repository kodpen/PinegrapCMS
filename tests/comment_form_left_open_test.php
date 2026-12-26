<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Edit Comment saved after a colleague moderated the comment
 * (includes/forms/comment_form.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php');
}
require_once(PG_FUNCTIONS_DIR . '/includes/forms/comment_form.php');

function pg_comment_left_open($change)
{
	$drawn = array('name' => 'Ann', 'message' => 'Words', 'published' => '1', 'publish_date_and_time' => '0000-00-00 00:00:00', 'publish_cancel' => '0', 'seller_reply' => '');

	return pg_comment_form_untouched(pg_form_opened_text($drawn, pg_comment_form_opened_kinds()), array_merge(
		array('name' => 'Ann', 'message' => 'Words', 'published' => '1', 'publish_date_and_time' => '', 'publish_cancel' => '0', 'seller_reply' => '', 'seller_reply_at' => 0), $change));
}

function test_a_comment_unpublished_meanwhile_is_not_published_again()
{
	pg_assert_same(array('name', 'published', 'publish_date_and_time', 'publish_cancel', 'seller_reply', 'seller_reply_at'), pg_comment_left_open(array('message' => 'New words')));
}

function test_a_comment_choice_and_a_reply_are_written_whole()
{
	pg_assert_same(array('name', 'message'), pg_comment_left_open(array('published' => '0', 'publish_date_and_time' => '2027-01-10 10:00:00', 'seller_reply' => 'Thanks')));
}
