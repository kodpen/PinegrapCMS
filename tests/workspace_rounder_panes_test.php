<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source check for the rounder look of a channel's Files, Summary and
 * Decisions tabs and of Today: the panes and the view are .pg-round scopes,
 * tiles, cards and chips read the look's corner tokens, a document's row
 * keeps its actions in one "⋯" under 576 px, and Today's start buttons are
 * pills that stand one under the other on a phone.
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

function workspace_rounder_panes_js()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
}

// The declarations of the first block whose selector is exactly $selector.
function workspace_rounder_panes_block($css, $selector)
{
	if (!preg_match('/\n\s*' . preg_quote($selector, '/') . ' \{([^}]*)\}/', $css, $match)) {
		return '';
	}

	return $match[1];
}

function test_workspace_rounder_panes_take_round_scope()
{
	$js = workspace_rounder_panes_js();

	pg_assert_contains("var ROUND_PANES = { files: true, summary: true, decisions: true };", $js, 'the three panes are listed');
	pg_assert_contains("var pane = el('div', 'ws-pane ws-pane-' + self.tab + (ROUND_PANES[self.tab] ? ' pg-round' : ''));", $js, 'the pane takes the rounder look');
	pg_assert_contains("var head = el('div', 'ws-head pg-round');", $js, 'Today\'s head takes it for Density');
	pg_assert_contains("var body = el('div', 'ws-home pg-round');", $js, 'Today takes it');
}

function test_workspace_rounder_panes_file_row_phone_menu()
{
	$js = workspace_rounder_panes_js();

	pg_assert_contains("look.classList.add('d-none', 'sm:d-inline-flex');", $js, 'Preview stands from 576 px');
	pg_assert_contains("var more = menuButton(button('pg-icon-button ws-file-row-more sm:d-none', '', 'bi-three-dots', t('more')));", $js, 'one round more under 576 px');
	pg_assert_contains("{ icon: 'bi-chat-left-text', label: t('show_in_conversation'), action: jumpTo }", $js, 'the menu holds Show in the conversation');
}

function test_workspace_rounder_panes_corners_are_tokens()
{
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');

	pg_assert_contains('border-radius: var(--pg-radius-card);', workspace_rounder_panes_block($css, '.ws-pane-files.pg-round .ws-gallery-tile'), 'a picture tile has the card corner');
	pg_assert_contains('border-radius: var(--pg-radius-card);', workspace_rounder_panes_block($css, '.ws-pane-files.pg-round .ws-file-group'), 'a group card has the card corner');
	pg_assert_contains('border-radius: var(--pg-radius-chip);', workspace_rounder_panes_block($css, '.ws-pane-files.pg-round .ws-file-row .ws-file-ext'), 'the type tile has the chip corner');
	pg_assert_contains('border-radius: var(--pg-radius-card);', workspace_rounder_panes_block($css, '.ws-pane.pg-round:is(.ws-pane-files, .ws-pane-decisions, .ws-pane-summary) .ws-empty'), 'the empty card has the card corner');
	pg_assert_contains('border-radius: var(--pg-radius-card);', workspace_rounder_panes_block($css, '.ws-pane-decisions.pg-round > .ws-msg'), 'a decision has the card corner');
	pg_assert_contains('border-radius: var(--pg-radius-card);', workspace_rounder_panes_block($css, '.ws-pane-summary.pg-round .ws-summary-layout .card'), 'a summary card has the card corner');
	pg_assert_contains('border-radius: var(--pg-radius-chip);', workspace_rounder_panes_block($css, '.ws-pane-summary.pg-round .ws-task-time-stat'), 'a time figure has the chip corner');
	pg_assert_contains('grid-template-columns: repeat(2, minmax(0, 1fr));', workspace_rounder_panes_block($css, '.ws-pane-files.pg-round .ws-gallery'), 'two tiles a row on a phone');
	pg_assert_contains('grid-row: 2;', workspace_rounder_panes_block($css, '.ws-pane-files.pg-round .ws-file-row > .ws-file-meta'), 'who and when on the second line');
}

function test_workspace_rounder_panes_today_buttons()
{
	$css = (string) pg_test_css_bundle_text('assets/css/ws_today.min.css');

	pg_assert_contains('border-radius: var(--pg-radius-round);', workspace_rounder_panes_block($css, '.ws-home.pg-round .pg-dash .pg-dash-btn'), 'a start button is a pill in Today');
	pg_assert_contains('flex-direction: column;', workspace_rounder_panes_block($css, '.ws-home.pg-round .ws-today-start'), 'the buttons stand one under the other on a phone');
	pg_assert_contains('min-height: var(--pg-tap);', workspace_rounder_panes_block($css, '.ws-home.pg-round .ws-today-start > .pg-dash-btn'), 'each is 44 px high');
}
