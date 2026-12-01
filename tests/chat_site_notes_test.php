<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source checks for the site bubble's notes (chat_site.src.js and its
 * hand-kept chat_site.min.js): a note the thread already shows is not
 * drawn a second time. A unit test cannot open the bubble, so these pin
 * the source.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function chat_site_notes_source($file = 'chat_site.src.js')
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function chat_site_notes_function($name)
{
	$source = chat_site_notes_source();
	$start = strpos($source, "\n    function " . $name . '(');
	if ($start === false) {
		return '';
	}
	$end = strpos($source, "\n    function ", $start + 1);

	return $end === false ? substr($source, $start) : substr($source, $start, $end - $start);
}

function test_chat_site_close_draws_one_closing_note()
{
	$mark = chat_site_notes_function('markConversationClosed');

	pg_assert_contains('function markConversationClosed(lineShown)', $mark, 'the close knows whether the closing line was drawn');
	pg_assert_contains('if (!lineShown) {', $mark, 'the second note is left out after the server\'s closing line');

	pg_assert_contains("markConversationClosed(fetched.length > 0 && fetched[fetched.length - 1].kind === 'system')", chat_site_notes_function('poll'), 'the open window\'s poll says when it drew the closing line');

	$min = chat_site_notes_source('chat_site.min.js');
	pg_assert_true(strpos($min, 'function Ve(u){') !== false && strpos($min, 'u||ie.appendChild(') !== false, 'chat_site.min.js leaves the second note out');
	pg_assert_true(strpos($min, 'Ve(t.length>0&&"system"===t[t.length-1].kind)') !== false, 'chat_site.min.js passes the drawn closing line');
}
