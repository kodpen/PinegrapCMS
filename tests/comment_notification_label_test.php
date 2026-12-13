<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the bell's words for a new comment (pg_notification_comment_texts(),
 * includes/notifications.php): a page that keeps the default label (empty,
 * or the English word Edit Page once saved) names its comments "Comment" in
 * the panel language, as the site does, instead of an empty gap.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

// The default label reads as the word the site shows.
function test_comment_notification_default_label()
{
	$word = lang('Comment');

	foreach (array('', 'Comment', ' Comment ') as $stored) {
		$texts = pg_notification_comment_texts(array('comments_label' => $stored, 'kind' => 'comment'), 'Hello');

		pg_assert_same(lang(array('string' => 'There is a new {var:1} exist.', 'vars' => array(h($word)))), $texts['title'], 'title for ' . var_export($stored, true));
		pg_assert_same(h($word) . ': Hello', $texts['description'], 'description for ' . var_export($stored, true));
	}
}

// A page's own label is kept, escaped, and so is the message.
function test_comment_notification_own_label()
{
	$texts = pg_notification_comment_texts(array('comments_label' => 'Review <b>', 'kind' => 'comment'), '<i>x</i>');

	pg_assert_same(lang(array('string' => 'There is a new {var:1} exist.', 'vars' => array('Review &lt;b&gt;'))), $texts['title'], 'title');
	pg_assert_same('Review &lt;b&gt;: &lt;i&gt;x&lt;/i&gt;', $texts['description'], 'description');
	pg_assert_same(lang('New comment'), $texts['short'], 'short');
}

// A comment that is gone still reads with the default word.
function test_comment_notification_gone_comment()
{
	$texts = pg_notification_comment_texts(null, 'Hi');

	pg_assert_true(strpos($texts['title'], h(lang('Comment'))) !== false, 'title names the word');
	pg_assert_same(h(lang('Comment')) . ': Hi', $texts['description'], 'description');
}

// A product question says it waits for an answer.
function test_comment_notification_question()
{
	$texts = pg_notification_comment_texts(array('comments_label' => '', 'kind' => 'question'), 'Size?');

	pg_assert_same(lang('A product question is waiting for an answer.'), $texts['title'], 'title');
	pg_assert_same(lang('New product question'), $texts['short'], 'short');
}
