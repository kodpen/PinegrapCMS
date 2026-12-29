<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of a reply's box (quoteBox() in assets/js/workspace.js, the guest
 * page's quote in includes/workspace/guests.php): where a click on it goes
 * and how the answered words are cut.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// The body of one method of the channel screen in workspace.js, or ''.
function workspace_reply_box_test_method($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	if (!preg_match('/\n        ' . preg_quote($name, '/') . ': function \([^)]*\) \{\n(.*?)\n        \},\n/s', $source, $match)) {
		return '';
	}

	return $match[1];
}

// A decision the Decisions tab gathered from another agent channel answers
// a message of that channel: its box opens that channel, not the one on
// screen with a message id it does not hold.
function test_workspace_reply_box_opens_the_answered_messages_channel()
{
	$node = workspace_reply_box_test_method('messageNode');
	$box = workspace_reply_box_test_method('quoteBox');

	pg_assert_true(($node !== '') && ($box !== ''), 'messageNode() and quoteBox() are found');
	pg_assert_same(2, preg_match_all('/channel: message\.channel_id \|\| 0/', $node), 'the parent and each further answered message carry the reply\'s channel');
	pg_assert_true(strpos($box, 'self.open(item.channel, item.id)') !== false, 'a box of another channel opens that channel at the answered message');
	pg_assert_true(strpos($box, 'self.flashAfterOpen = [item.id]') !== false, 'the answered message is lit up once that channel stands');
}

// The guest page's box: words longer than the excerpt end with "…", as the
// panel's do, so a cut sentence does not read as the whole message.
function test_workspace_reply_box_guest_excerpt_marks_its_cut()
{
	pg_assert_true(function_exists('ws_guest_quote_excerpt'), 'ws_guest_quote_excerpt() exists');
	pg_assert_same('Short words', ws_guest_quote_excerpt('Short words'), 'short words stay whole');
	pg_assert_same(str_repeat('a', 120), ws_guest_quote_excerpt(str_repeat('a', 120)), 'exactly 120 characters stay whole');

	$cut = ws_guest_quote_excerpt(str_repeat('ğ', 130));

	pg_assert_same(120, mb_strlen($cut), 'a longer one is 120 characters with its mark');
	pg_assert_same('…', mb_substr($cut, -1), 'and ends with "…"');
	pg_assert_same('Tom & Jerry', ws_guest_quote_excerpt('Tom &amp; Jerry'), 'entities are read before counting');
}

// The box touched the name row above it (a role badge most of all) and the
// answer's text followed it as tightly: it keeps the .3rem the other parts of
// a message keep, over and under it, on every screen that draws a message.
function test_workspace_reply_box_keeps_its_room_over_and_under()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	pg_assert_same(1, preg_match('/^\.ws-msg-replyto\s*\{([^}]*)\}/m', $css, $rule), 'the box\'s row has its rule');
	pg_assert_same(1, preg_match('/margin-block:\s*\.3rem;/', $rule[1]), 'the row keeps .3rem over and under it');
	pg_assert_same(0, preg_match('/^\S.* \.ws-msg-replyto\s*\{[^}]*margin/m', $css), 'no tab sets a room of its own');
	pg_assert_contains('!message.parent_id', workspace_reply_box_test_method('messageNode'), 'an answer never joins the group above, so its name row always stands over the box');
}
