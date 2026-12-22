<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source tests for the task priority badge in workspace.js: the task lists
 * (taskRows(): a channel's Tasks tab, My tasks, the record window) and the
 * Today card (homeDue()) draw the same badge, the kit's .pg-pill with the
 * priority's word, high amber and urgent rose, so the two can be told apart
 * everywhere.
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

function workspace_priority_badge_source($path)
{
	return (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/' . $path);
}

function test_workspace_priority_badge_shared_in_js()
{
	$js = workspace_priority_badge_source('assets/js/workspace.js');
	pg_assert_same(0, preg_match("/'badge theme-danger', BOOT\.priorities\[/", $js), 'taskRows() no longer draws high and urgent as the same danger badge');
	pg_assert_contains("'pg-pill ws-priority ' + (task.priority === 'urgent' ? 'pg-tone-rose' : 'pg-tone-amber')", $js, 'the Today card');
	pg_assert_contains("put(row, parts.priority(task, helpers), 'ws-priority');", $js, 'taskRows() draws the badge My Tasks draws');
	pg_assert_contains("'pg-pill ' + ((task.priority === 'urgent') ? 'pg-tone-rose' : 'pg-tone-amber')", workspace_priority_badge_source('assets/js/workspace_my_tasks.js'), 'the same tones');
	pg_assert_same(0, preg_match('/ws-home-priority/', $js), 'the Today-only badge class is gone');
}

function test_workspace_priority_badge_colours()
{
	$css = pg_test_css_bundle_text('assets/css/backend.min.css');
	pg_assert_same(1, preg_match('/\n\.ws-priority\s*\{[^}]*margin-inline-start/', $css), 'the class only places the badge');
	pg_assert_same(0, preg_match('/\n\.ws-priority\s*\{[^}]*background/', $css), 'its colours come from .pg-pill and the tone');
	pg_assert_same(0, preg_match('/\.ws-priority-urgent/', $css), 'no rule of its own for urgent');
}

function test_workspace_priority_state_dot_where_no_word_fits()
{
	$js = workspace_priority_badge_source('assets/js/workspace.js');
	$mine = workspace_priority_badge_source('assets/js/workspace_my_calendar.js');
	pg_assert_contains("dot.setAttribute('aria-label', word);", $js, 'the dot is named by the state\'s word');
	pg_assert_contains("item.insertBefore(stateDot('pg-tone-rose', urgentWord), item.firstChild);", $js, 'an urgent board card has the dot before its title');
	pg_assert_contains("chip.appendChild(stateDot(task.priority === 'urgent' ? 'pg-tone-rose' : 'pg-tone-amber', hotWord));", $js, 'a calendar task has it too');
	pg_assert_contains("h.stateDot(task.priority === 'urgent' ? 'pg-tone-rose' : 'pg-tone-amber', hotWord)", $mine, 'and My calendar');
	pg_assert_same(0, preg_match('/ws-item-urgent|ws-cal-hot/', $js . $mine), 'no class left for the old edge');
}
