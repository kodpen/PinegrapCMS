<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source check for the rounder look of a channel's Board tab: the pane is
 * a .pg-round scope, a column, a card, a label chip and the drop place read
 * the look's corner tokens, "New task in this column" is a quiet pill
 * across the column, and under 768 px the toolbar is two rows, the search
 * with "New task" and one tools row that scrolls sideways.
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

function workspace_rounder_board_js()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js');
}

function workspace_rounder_board_css()
{
	return (string) pg_test_css_bundle_text('assets/css/backend.min.css');
}

// The declarations of the first block whose selector is exactly $selector.
function workspace_rounder_board_block($css, $selector)
{
	if (!preg_match('/\n\s*' . preg_quote($selector, '/') . ' \{([^}]*)\}/', $css, $match)) {
		return '';
	}

	return $match[1];
}

function test_workspace_rounder_board_pane_is_round_scope()
{
	$js = workspace_rounder_board_js();

	pg_assert_contains("pane.classList.add('pg-round');", $js, 'the Board tab takes the rounder look');
	pg_assert_contains("k.form.seg(t('cb_view')", $js, 'the view switch is the Segmented control');
	pg_assert_contains("'pg-button pg-button-quiet pg-button-sm ws-cb-add-foot'", $js, 'the add line is a quiet button');
}

function test_workspace_rounder_board_corners_are_tokens()
{
	$css = workspace_rounder_board_css();

	pg_assert_contains('border-radius: var(--pg-radius-column);', workspace_rounder_board_block($css, '.ws-pane-board .ws-cb-col'), 'a column has the column corner');
	pg_assert_contains('--ws-cb-radius: var(--pg-radius-task-card);', $css, 'a card has the task card corner');
	pg_assert_contains('border-radius: var(--pg-radius-task-card);', workspace_rounder_board_block($css, '.ws-cb-slot'), 'the drop place has the card\'s corner');
	pg_assert_contains('border-radius: var(--pg-radius-chip);', workspace_rounder_board_block($css, '.ws-pane-board .ws-lb-chip'), 'a label chip has the chip corner');
	pg_assert_contains('border-radius: var(--pg-radius-round);', workspace_rounder_board_block($css, '.ws-cb-chip'), 'a grouping chip is a pill');
	pg_assert_contains('border-radius: var(--pg-radius-menu);', workspace_rounder_board_block($css, '.ws-cb-menu'), 'a column\'s menu has the menu corner');
	pg_assert_contains('align-self: stretch;', workspace_rounder_board_block($css, '.ws-cb-add-foot'), 'the add line spans the column');
}

function test_workspace_rounder_board_phone_bar_two_rows()
{
	$js = workspace_rounder_board_js();
	$css = workspace_rounder_board_css();

	pg_assert_contains("window.matchMedia('(max-width: 767.98px)')", $js, 'the rows follow the 768 px break');
	pg_assert_contains('barRows(bar, [views.node, groups, scale.node, status, grow, search, mine, self.filter.slot, auto, add, more], [search, add, more], [views.node, groups, scale.node, status, mine, self.filter.slot, auto]);', $js, 'the head holds the search, New task and the board\'s menu, the tools the rest');

	$tools = workspace_rounder_board_block($css, '.ws-cb-bar-tools');

	pg_assert_contains('flex-wrap: nowrap;', $tools, 'the tools row never wraps');
	pg_assert_contains('overflow-x: auto;', $tools, 'it scrolls sideways');
	pg_assert_contains('flex-wrap: nowrap;', workspace_rounder_board_block($css, '.ws-cb-bar-head'), 'the head row never wraps');
	pg_assert_contains('min-width: var(--pg-icon-button-touch);', $css, 'an icon-only tool is a touch-size round button');
}
