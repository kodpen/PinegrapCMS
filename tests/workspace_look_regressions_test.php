<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source test for what the Workspace's move to the panel look must keep:
 * a disabled icon button or segment shows faded, the command palette's
 * "Only in #channel" segment fits a phone, a table board's Group by row
 * wraps, and the composer's Send stands alone, Send later a plain tool.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function workspace_look_regressions_source($path)
{
	return (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $path);
}

// The rule whose selector list ends with $selector, from its first selector
// line to its closing brace.
function workspace_look_regressions_rule($css, $selector)
{
	$at = strpos($css, $selector . ' {');

	if ($at === false) {
		return '';
	}

	$start = strrpos(substr($css, 0, (int) $at), '}');

	return substr($css, (int) $start, (int) strpos($css, '}', (int) $at) - (int) $start);
}

function test_workspace_look_disabled_icon_button_and_segment()
{
	$rule = workspace_look_regressions_rule(pg_css_bundle_text('assets/css/backend.min.css'), '.pg-seg-item:has(> input:disabled)');

	pg_assert_true($rule !== '', 'the disabled rule is found');

	foreach (array('.pg-icon-button:disabled,', '.pg-icon-button.disabled,', '.pg-seg-item:disabled,', 'opacity: 0.5;', 'pointer-events: none;') as $part) {
		pg_assert_contains($part, $rule);
	}
}

function test_workspace_look_palette_scope_fits()
{
	$css = pg_css_bundle_text('assets/css/backend.min.css');

	pg_assert_contains('min-width: 0;', workspace_look_regressions_rule($css, '.pg-search-window-scope > .pg-seg-item'));
	pg_assert_contains('max-width: 100%;', workspace_look_regressions_rule($css, '.pg-search-window-scope'));

	$script = workspace_look_regressions_source('assets/js/pg_search_window.js');

	pg_assert_contains("item.appendChild(el('span', 'text-truncate', option.label));", $script);
	pg_assert_contains('item.title = option.label;', $script);
}

function test_workspace_look_board_group_by_wraps()
{
	pg_assert_contains('<div class="pg-seg pg-seg-wrap" role="group" aria-label="\' . h(lang(\'Group by\'))', workspace_look_regressions_source('workspace_wtables.php'));
}

// The composer's Send stands alone at the row's end and Send later is a
// plain round tool of the row: no split button and no Bootstrap button
// group joins them, so a thumb aiming at Send cannot land on the clock.
function test_workspace_look_send_stands_alone()
{
	$script = workspace_look_regressions_source('assets/js/workspace.js');
	$from = strpos($script, 'if (CFG.scheduled_messages && !self.era && !direct) {');

	pg_assert_true($from !== false, 'the scheduled send branch is found');

	$branch = substr($script, (int) $from, (int) strpos($script, 'parts.push(later);', (int) $from) - (int) $from);

	pg_assert_same(0, preg_match('/(?<![\w-])btn-group(?![\w-])/', $branch), 'no Bootstrap button group');
	pg_assert_same(false, strpos($branch, 'pg-button-split'), 'the clock is no half of a split button');
	pg_assert_contains("button('pg-icon-button pg-icon-button-sm ws-send-later', '', 'bi-clock', t('sm_send_later'))", $branch);
	pg_assert_contains('parts.push(send);', $script);
	pg_assert_contains('self.sendNode = send;', $script);
}
