<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source check for the rounder look of the Workspace channel's head, tabs
 * and side list: the card is a .pg-round scope, the name stands over a
 * muted line of its people, the members' faces end in "+N", "New task" is
 * a pill, the tabs are the look's segmented track spanning the card under
 * 576 px, and the side list's rows have the surface corner, the raised
 * chosen row, round counts and "New channel" as a pill at the foot.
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

function workspace_rounder_head_js($file = 'workspace.js')
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $file);
}

function workspace_rounder_head_css()
{
	return (string) pg_test_css_bundle_text('assets/css/backend.min.css');
}

// The body of a method of the screen object in workspace.js, any arguments.
function workspace_rounder_head_method($name)
{
	preg_match('/\n        ' . preg_quote($name, '/') . ': function \([^)]*\) \{\n(.*?)\n        \},\n/s', workspace_rounder_head_js(), $match);

	return $match[1] ?? '';
}

// The declarations of the first block whose selector is exactly $selector.
function workspace_rounder_head_block($css, $selector)
{
	if (!preg_match('/\n\s*' . preg_quote($selector, '/') . ' \{([^}]*)\}/', $css, $match)) {
		return '';
	}

	return $match[1];
}

function test_workspace_rounder_head_name_over_members_line()
{
	$title = workspace_rounder_head_method('headTitle');

	pg_assert_contains("var names = el('span', 'ws-head-names');", $title, 'the name and its line are one column');
	pg_assert_contains("names.appendChild(el('span', 'ws-head-sub', line));", $title, 'the muted line stands under the name');
	pg_assert_contains("t('head_members', members.length)", $title, 'it counts the members');
	pg_assert_contains("t('head_online', online)", $title, 'and, when any, those online');
	pg_assert_contains("member.presence === 'online'", $title, 'online is the members\' presence');

	$strings = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/screen.php');

	pg_assert_contains("'head_members'           => ws_js_template('{var:1} member{suffix:1}', 1),", $strings, 'the words reach the script translated');
	pg_assert_contains("'head_online'            => ws_js_template('{var:1} online', 1),", $strings);

	$css = workspace_rounder_head_css();

	pg_assert_contains('flex-direction: column;', workspace_rounder_head_block($css, '.ws-head-names'), 'name over line');
	pg_assert_contains('color: var(--pg-fg-2);', workspace_rounder_head_block($css, '.ws-head-sub'), 'the line is muted');
}

function test_workspace_rounder_head_actions()
{
	$center = workspace_rounder_head_method('drawCenter');

	pg_assert_contains("var card = el('div', 'ws-channel-card pg-round');", $center, 'the card is the rounder scope: its icon buttons are circles');
	pg_assert_contains("var addTask = button('pg-button pg-button-quiet pg-button-sm ws-head-wide', t('new_task'), 'bi-plus-lg');", $center, 'New task is a quiet pill with its word and a plus');

	// At the head's end: the faces, New task, search, channel info, the calls, the tour, the menu.
	$order = array('actions.appendChild(faces);', 'actions.appendChild(addTask);', 'actions.appendChild(find);', 'actions.appendChild(info);', 'actions.appendChild(callTools);', 'actions.appendChild(tour);', 'actions.appendChild(self.channelMenu());');
	$at = -1;

	foreach ($order as $step) {
		$next = strpos($center, $step);
		pg_assert_true($next !== false && $next > $at, 'the head\'s end in the drawn order: ' . $step);
		$at = (int) $next;
	}

	$js = workspace_rounder_head_js();

	preg_match('/\n    function memberFaces\(node, channel, total\) \{\n(.*?)\n    \}\n/s', $js, $faces);
	pg_assert_contains("el('span', 'ws-head-faces-rest', '+' + rest)", $faces[1] ?? '', 'the faces end in "+N" for the rest');

	$css = workspace_rounder_head_css();

	pg_assert_contains('border-radius: var(--pg-radius-card);', workspace_rounder_head_block($css, '.ws-channel-card'), 'the card reads the card token');

	$button = workspace_rounder_head_block($css, '.ws-head-actions .pg-icon-button');

	pg_assert_contains('width: var(--pg-icon-button-round);', $button, 'a head icon button is the rounder circle');
	pg_assert_contains('height: var(--pg-icon-button-round);', $button);
	pg_assert_contains('background: var(--pg-quiet);', $button, 'with the quiet fill at rest');

	$toggle = workspace_rounder_head_block($css, '.ws-channels-toggle');

	pg_assert_contains('border-radius: var(--pg-radius-round);', $toggle, 'the way back on a phone is the quiet pill');
	pg_assert_contains('background: var(--pg-quiet);', $toggle);
	pg_assert_contains('color: var(--pg-fg-body);', $toggle, 'with no violet');
}

function test_workspace_rounder_head_tabs_track()
{
	$js = workspace_rounder_head_js();

	pg_assert_contains("var notesTab = button('pg-seg-item', t('cn_tab'));", $js, 'a Notes tab added later is a segment too');
	pg_assert_contains("(mark[0] === 'summary' ? ' ws-tab-dot' : ' pg-seg-badge')", $js, 'a tab\'s count is the round badge');
	pg_assert_contains("tabs.setAttribute('aria-label', channel.name);", $js, 'the tab list is named');

	$css = workspace_rounder_head_css();
	$track = workspace_rounder_head_block($css, '.ws-channel-card > .ws-tabs');

	pg_assert_contains('justify-self: start;', $track, 'on a wide screen as wide as its tabs');
	pg_assert_contains('.ws-channel-card.pg-round > .ws-tabs.pg-seg[role="tablist"] {', $css, 'under 576 px it stretches');
	pg_assert_true((bool) preg_match('/@media \(max-width: 575\.98px\) \{[^@]*\.ws-channel-card\.pg-round > \.ws-tabs\.pg-seg\[role="tablist"\] \{[^}]*justify-self: stretch;[^}]*width: auto;/', $css), 'the phone track takes what the chips leave without overflowing');
	pg_assert_true((bool) preg_match('/@media \(max-width: 575\.98px\) \{[^@]*\.ws-channel-card > \.ws-ctl \{\s*display: none;/', $css), 'and the timeline holder steps aside to Channel info');
	pg_assert_contains('.ws-tabs:not(.pg-seg) button {', $css, 'the old strip rules stay off the track');
}

function test_workspace_rounder_head_side_list()
{
	$css = workspace_rounder_head_css();

	pg_assert_contains('border-radius: var(--pg-radius-surface);', workspace_rounder_head_block($css, '.ws-menu-side .ws-channel-link'), 'a row has 12 px corners');

	$active = workspace_rounder_head_block($css, '.ws-menu-side .ws-channel-link.active');

	pg_assert_contains('background: var(--pg-thumb);', $active, 'the chosen row takes the raised fill');
	pg_assert_contains('box-shadow: var(--pg-thumb-shadow);', $active);
	pg_assert_false(strpos($active, 'var(--pg-accent)') !== false, 'no accent line at its side');
	pg_assert_contains('border-radius: var(--pg-radius-round);', workspace_rounder_head_block($css, '.ws-menu-side .ws-count'), 'a count is a round badge');
	pg_assert_contains('flex: 1 1 auto;', workspace_rounder_head_block($css, '.ws-menu-side .ws-side-new'), 'New channel spans the list');

	$side = workspace_rounder_head_js('workspace_side.js');

	pg_assert_contains("button('pg-button pg-button-quiet pg-button-sm ws-side-new no-popover', t('new_channel'), 'bi-plus-lg')", $side, 'New channel is a pill at the foot');
	pg_assert_contains("link('pg-button pg-button-quiet pg-button-sm ws-side-new no-popover', workspaceUrl('view=home&new=channel'))", $side, 'off the channel screen a link to the same window');
	pg_assert_contains("var footRow = el('div', 'ws-side-new-row pg-round');", $side, 'in the rounder scope');
	pg_assert_contains("add = button('pg-icon-button pg-icon-button-sm ws-side-tool', '', 'bi-plus-lg', t('new_channel'));", $side, 'the head\'s "+" stays');
}
