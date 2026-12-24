<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source tests for the Workspace's states without a side bar (Look A's
 * "State badge"): each state keeps its own tone wherever it is drawn, and a
 * state shown without its word still has one a screen reader reads.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function workspace_state_looks_source($path)
{
	return (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $path);
}

// A task card in a conversation (ws_task_card_html()) draws its priority as
// the Today card and the task lists do: high amber, urgent rose.
function test_workspace_task_card_priority_tones()
{
	$php = workspace_state_looks_source('includes/workspace/tasks.php');

	pg_assert_contains("(\$task['priority'] === 'urgent') ? 'pg-tone-rose' : 'pg-tone-amber'", $php, 'high and urgent have their own tones on the task card');
	pg_assert_same(0, preg_match("/=== 'high'\) \? '<span class=\"pg-pill pg-tone-rose/", $php), 'high is not drawn in urgent\'s rose');
}

// The channel's state beside its name (pill() in workspace_status.js) keeps
// only its icon on a phone; its name and tooltip still say the state.
function test_workspace_status_pill_names_its_state()
{
	$js = workspace_state_looks_source('assets/js/workspace_status.js');
	$css = workspace_state_looks_source('assets/css/backend.src.css');

	pg_assert_contains('.ws-head-channel .ws-status-pill .ws-status-text {', $css, 'the word is hidden on a phone');
	pg_assert_contains("node.title = state.label + ' · ' + h.t('st_pill_title');", $js, 'the tooltip starts with the state');
	pg_assert_contains("node.setAttribute('aria-label', node.title);", $js, 'a screen reader hears the state when its word is hidden');
}

// A note with news in the notes list: its unread dot is a named image, as
// the other unread dots of the Workspace are; an aria-label on a plain span
// is not read.
function test_workspace_notes_unread_dot_is_named()
{
	$js = workspace_state_looks_source('assets/js/workspace.js');
	$at = strpos($js, "var dot = el('span', 'pg-unread-dot ws-nb-item-dot');");

	pg_assert_true($at !== false, 'the notes list draws its unread dot');
	pg_assert_contains("dot.setAttribute('role', 'img');", substr($js, (int) $at, 300), 'the dot is an image a screen reader names');
}

// The pinned message's line (drawPinBar()): the button's name is what is
// pinned, who wrote it and its words; "Go to the message" and who pinned it
// stay its tooltip. An aria-label would replace the words for a screen
// reader.
function test_workspace_pinned_message_reads_its_words()
{
	$js = workspace_state_looks_source('assets/js/workspace.js');
	$at = strpos($js, 'barPin: function (facts) {');

	pg_assert_true($at !== false, 'the bar\'s panel draws the pinned message');
	$block = substr($js, (int) $at, 1800);
	pg_assert_contains('document.createTextNode(' ' + pin.text)', $block, 'its words are read as they stand');
	pg_assert_contains("part.act('pin-go', t('pin_go')", $block, 'the button says where it goes');
	pg_assert_same(0, preg_match("/part\.line\.setAttribute\('aria-label'/", $block), 'no aria-label hides the pinned words');
}
