<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source test for the parts of a Workspace message in a narrow column (the
 * discussion panel on a wide window, a phone): each follows the width of
 * the column it stands in, never the window's alone. The message head
 * wraps, the file card and the voice player give their buttons the next
 * line, and the poll box reads its narrow layout from its own width
 * through the ws-poll container.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The declarations of the first rule written at the line's start whose
// selector is exactly $selector, or '' when there is none.
function workspace_narrow_rule($css, $selector)
{
	if (!preg_match('/^' . preg_quote($selector, '/') . '\s*\{([^}]*)\}/m', $css, $match)) {
		return '';
	}

	return $match[1];
}

// The body of the first @container block with this prelude, or ''.
function workspace_narrow_container($css, $prelude)
{
	$at = strpos($css, '@container ' . $prelude . ' {');

	if ($at === false) {
		return '';
	}

	$start = strpos($css, '{', $at) + 1;
	$depth = 1;
	$length = strlen($css);

	for ($i = $start; $i < $length; $i++) {
		if ($css[$i] === '{') {
			$depth++;
		} elseif ($css[$i] === '}') {
			$depth--;

			if ($depth === 0) {
				return substr($css, $start, $i - $start);
			}
		}
	}

	return '';
}

function workspace_narrow_css()
{
	return (string) pg_css_bundle_text('assets/css/backend.min.css');
}

function test_workspace_narrow_message_head_wraps()
{
	$css = workspace_narrow_css();

	pg_assert_true(strpos(workspace_narrow_rule($css, '.ws-msg-meta'), 'flex-wrap: wrap') !== false, 'the head line wraps by its column');
	pg_assert_true(strpos(workspace_narrow_rule($css, '.ws-msg-meta > .badge'), 'text-overflow: ellipsis') !== false, 'a mark wider than the column is cut');
}

function test_workspace_narrow_file_and_voice_wrap()
{
	$css = workspace_narrow_css();

	pg_assert_true(strpos(workspace_narrow_rule($css, '.ws-file-card'), 'flex-wrap: wrap') !== false, 'the file card wraps');
	pg_assert_true(strpos(workspace_narrow_rule($css, '.ws-file-card > .ws-grow'), 'flex: 1 1 8rem') !== false, 'the file name keeps 8rem');
	pg_assert_true(strpos(workspace_narrow_rule($css, '.ws-voice'), 'flex-wrap: wrap') !== false, 'the voice player wraps');
	pg_assert_true(strpos(workspace_narrow_rule($css, '.ws-voice-main'), 'flex: 1 1 7rem') !== false, 'the voice name keeps 7rem');
	// The buttons wrap as one group, never one by one.
	pg_assert_true(strpos(workspace_narrow_rule($css, '.ws-file-tools'), 'flex: none') !== false, 'the file card buttons are one group');
	pg_assert_true(strpos(workspace_narrow_rule($css, '.ws-voice-tools'), 'flex: none') !== false, 'the voice player buttons are one group');
}

function test_workspace_narrow_poll_reads_its_own_width()
{
	$css = workspace_narrow_css();
	$narrow = workspace_narrow_container($css, 'ws-poll (max-width: 30rem)');

	pg_assert_true(strpos(workspace_narrow_rule($css, '.ws-poll'), 'container: ws-poll / inline-size') !== false, 'the poll box is its own container');
	pg_assert_true($narrow !== '', 'a narrow poll box has its own layout');
	pg_assert_true(strpos($narrow, '.ws-poll-meta') !== false, 'the counts go under the option');
	// After the base .ws-poll-split rule in the file, so it needs the
	// higher specificity to win.
	pg_assert_true(strpos($narrow, '.ws-poll .ws-poll-split') !== false, 'a picture beside the options goes above them');
	pg_assert_true(strpos(workspace_narrow_rule($css, '.ws-poll-text'), 'overflow-wrap: break-word') !== false, 'a long word in an option wraps');
}

function test_workspace_narrow_poll_row_picture_above_words()
{
	$narrow = workspace_narrow_container(workspace_narrow_css(), 'ws-poll (max-width: 30rem)');
	$rule = workspace_narrow_rule(preg_replace('/^\s+/m', '', $narrow), '.ws-poll-thumb + .ws-poll-text');

	// A row's thumbnail would leave the words about 90 px in a 320 px
	// panel: they take a line of their own under it.
	pg_assert_true(strpos($rule, 'flex-basis: 100%') !== false, 'the words of a row with a picture take the whole width');
}

function test_workspace_narrow_picture_and_name_keep_the_column()
{
	$css = workspace_narrow_css();
	$link = workspace_narrow_rule($css, '.ws-image-link');

	// The link is shrink-to-fit: the name's nowrap line made it as wide as
	// 26rem, past a phone's column, and the picture's 100% followed it.
	pg_assert_true(strpos($link, 'max-width: 100%') !== false, 'a picture message is never wider than its column');
	pg_assert_true(strpos(workspace_narrow_rule($css, '.ws-image-link .ws-image-name'), 'max-width: min(26rem, 100%)') !== false, 'the file name is cut at the column');
}

// A record's name in a talk (a tag, a tag's card, a link button, a
// proposal's card) is cut inside its line and never widens the talk.
function test_workspace_narrow_record_names_stay_inside()
{
	$css = workspace_narrow_css();

	foreach (array('.pg-assistant-card', '.pg-assistant-steps') as $grid) {
		pg_assert_contains('grid-template-columns: minmax(0, 1fr)', workspace_narrow_rule($css, $grid), $grid . ': the one column is the box, not its longest name');
	}

	pg_assert_contains('min-width: 0', workspace_narrow_rule($css, '.pg-assistant-card-title > span'), 'the title gives way to its line');
	pg_assert_contains('overflow-wrap: anywhere', workspace_narrow_rule($css, '.pg-assistant-card-title'), 'a long word of a title wraps');
	pg_assert_contains('max-width: 100%', workspace_narrow_rule($css, '.ws-chip'), 'a tag is at most its line');
	pg_assert_contains('max-width: 100%', workspace_narrow_rule($css, '.pg-assistant-links > .pg-button'), 'a link button is at most its line');

	foreach (array('.ws-chip > span:not(.avatar)', '.ws-tag-card-head span', '.pg-assistant-links > .pg-button > span') as $name) {
		pg_assert_contains('text-overflow: ellipsis', workspace_narrow_rule($css, $name), $name . ': cut with an ellipsis');
	}

	// From the keyboard the whole name is read in place.
	foreach (array('a.ws-chip:focus-visible', 'a.ws-tag-card-head:focus-visible span', '.pg-assistant-links > .pg-button:focus-visible') as $focused) {
		pg_assert_contains('white-space: normal', workspace_narrow_rule($css, $focused), $focused . ': the name wraps whole');
	}

	// The person's bubble draws its links in its own ink, but a tag's card
	// there keeps the card's, on the card's own surface.
	pg_assert_contains('color: inherit', workspace_narrow_rule($css, '.pg-assistant-me a:not(.ws-tag-card-head)'), 'a card\'s name is not drawn in the bubble\'s ink');
}

function test_workspace_narrow_link_button_says_its_whole_name()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_cards.js');
	$at = strpos($js, 'function links(items)');
	$links = substr($js, $at, strpos($js, 'return row;', $at) - $at);

	pg_assert_contains('link.title = item.text;', $links, 'the whole name on hover');
	pg_assert_contains('link.appendChild(el("span", "", item.text));', $links, 'the name in a part of its own, which the ellipsis needs');
}

function test_workspace_struck_tag_is_struck()
{
	pg_assert_contains('text-decoration: line-through', workspace_narrow_rule(workspace_narrow_css(), 'del .ws-chip > span'), 'the line reaches the name inside the tag');
}
