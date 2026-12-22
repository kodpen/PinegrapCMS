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

require_once(__DIR__ . '/helpers/source_reader.php');

function chat_site_notes_source($file = 'chat_site.src.js')
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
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

function test_chat_site_offline_strip_gives_way_to_the_offline_line()
{
	$online = chat_site_notes_function('setOperatorOnline');
	pg_assert_contains("(state.operatorOnline || state.offlineLine) ? 'none' : 'block'", $online, 'the strip stays hidden while the thread shows the offline line');

	$append = chat_site_notes_function('appendMessages');
	pg_assert_contains('message.body === STR.offline_note', $append, 'the offline line is recognised by its words');
	pg_assert_contains('state.offlineLine = true;', $append, 'drawing the offline line marks it');

	$new = chat_site_notes_function('startNewChat');
	pg_assert_contains('state.offlineLine = false;', $new, 'a new conversation starts without the offline line');
	pg_assert_contains('setOperatorOnline(state.operatorOnline);', $new, 'a new conversation shows the strip again while nobody is online');

	$min = chat_site_notes_source('chat_site.min.js');
	pg_assert_true(strpos($min, 'o.operatorOnline||o.offlineLine?"none":"block"') !== false, 'chat_site.min.js hides the strip for the offline line');
	// Inside the minified appendMessages the strings' name is taken by the
	// row; the strip's own text is the same words.
	pg_assert_true(strpos($min, 'a.body===C.textContent&&(o.offlineLine=!0') !== false, 'chat_site.min.js recognises the offline line');
	pg_assert_true(strpos($min, 'o.offlineLine=!1,ie=null,k.textContent="",Oe(o.operatorOnline),') !== false, 'chat_site.min.js resets it on a new conversation');
}
