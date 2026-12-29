<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source pins for the rounder look on My Tasks, the flow list and the
 * Decision Timeline: their bars take .pg-round and the list bar's phone row,
 * My Tasks' "⋯" holds "Filter" and the views, the flow list keeps one "new"
 * and puts Quick setup in "⋯" on a phone, the timeline's "Filter" follows
 * its search; every corner reads a token.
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

// The text of one function of a script, up to the next function at the
// same indent.
function workspace_rounder_lists_body($file, $head, $indent = '    ')
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/' . $file);
	$start = strpos($source, $indent . $head);

	pg_assert_true($start !== false, $head . ' found');

	$end = strpos($source, "\n" . $indent . 'function ', $start + 10);

	return substr($source, $start, ($end === false ? strlen($source) : $end) - $start);
}

function test_workspace_rounder_lists_my_tasks_bar()
{
	$body = workspace_rounder_lists_body('js/workspace.js', 'function startTasks(root) {');

	pg_assert_contains("var frame = el('div', 'ws-bar-frame pg-round');", $body);
	pg_assert_contains("var list = el('div', 'card pg-round');", $body);
	pg_assert_contains("bar.classList.add('ws-bar-list', 'ws-bar-tasks');", $body);
	pg_assert_contains("barViews(t('tasks_views'), scopeList, state.scope, function (name) {\n            pickScope(name);", $body);
	// Under 576 px the views are chosen in the bar's "⋯".
	pg_assert_contains("items.push({ label: scope[1], checked: state.scope === scope[0], action: function () {\n                        views.set(scope[0]);\n                        pickScope(scope[0]);", $body);
	// The worded pill from 576 px, the round filled icon button under it.
	pg_assert_contains("lookButton('pg-button pg-button-fill ws-bar-new-word d-none sm:d-inline-flex', t('new_task'), 'bi-plus-lg')", $body);
	pg_assert_contains("button('pg-icon-button pg-icon-button-fill ws-bar-new sm:d-none', '', 'bi-plus-lg', t('new_task'))", $body);
	// The views leave the filter's box: they are in "⋯".
	pg_assert_contains('phone: [{ node: agents }],', $body);
	pg_assert_contains("menuButton(button('pg-icon-button ws-more sm:d-none', '', 'bi-three-dots', t('more')))", $body);
	// "Filter" only while the view reads filters (not in My time).
	pg_assert_contains('if (!filter.slot.hidden && opener) {', $body);
	pg_assert_contains("action: function () { filterUnder(opener, more); }", $body);
	pg_assert_contains("var box = document.querySelector('.ws-float.ws-bar-box');", $body);
}

function test_workspace_rounder_lists_flow_list_bar()
{
	$new = workspace_rounder_lists_body('js/workspace_flow.js', 'function newFlowButton() {');

	pg_assert_contains("K.lookButton(BAR_FILL + ' wsf-bar-new d-none sm:d-inline-flex', t('fl_new'), 'bi-plus-lg')", $new);
	pg_assert_contains("K.button('pg-icon-button pg-icon-button-fill wsf-bar-new sm:d-none', '', 'bi-plus-lg', t('fl_new'))", $new);
	pg_assert_contains("quick.classList.add('d-none', 'sm:d-inline-flex');", $new);
	pg_assert_contains('ui.bar.appendChild(quickMenu());', $new);

	$menu = workspace_rounder_lists_body('js/workspace_flow.js', 'function quickMenu() {');

	pg_assert_contains("el('span', 'pg-menu-wrap ws-more sm:d-none')", $menu);
	pg_assert_contains("K.button('menu-item pg-link-body-emphasis', t('fl_quick_title'), 'bi-magic')", $menu);
	pg_assert_contains('openQuick(opener);', $menu);

	// An empty list: the bar has no New flow, the card's filled one is the
	// screen's only one.
	$none = workspace_rounder_lists_body('js/workspace_flow.js', 'function drawFlowsNone(shown) {');

	pg_assert_contains("ui.bar.querySelectorAll('.wsf-bar-new').forEach(function (node) {\n                node.hidden = none;", $none);
	pg_assert_contains("{ label: t('fl_new'), icon: 'bi-plus-lg', fill: true, onClick: newFlow }", $none);

	// The rounder look only while the list is shown, not on an open flow.
	$listing = workspace_rounder_lists_body('js/workspace_flow.js', 'function listing(on) {');

	pg_assert_contains("ui.bar.classList.toggle('pg-round', on);", $listing);
	pg_assert_contains("ui.flows.classList.toggle('pg-round', on);", $listing);
}

function test_workspace_rounder_lists_timeline_bar()
{
	$body = workspace_rounder_lists_body('js/workspace.js', 'function startTimeline(root) {');

	pg_assert_contains("var frame = el('div', 'ws-bar-frame pg-round');", $body);
	pg_assert_contains("var layout = el('div', 'row g-7 pg-round');", $body);
	pg_assert_contains("bar.classList.add('ws-bar-list', 'ws-bar-tl');", $body);
}

// The stylesheet's rules of the three screens: the phone row's order, and
// corners only from the look's tokens.
function test_workspace_rounder_lists_styles()
{
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	pg_assert_contains(".pg-round .ws-mt-add-field {\n  border-radius: var(--pg-radius-round);", $css);
	pg_assert_contains(".ws-bar-tasks > .ws-bar-views,\n  .ws-bar-tasks > .ws-bar-filter {\n    display: none;", $css);
	pg_assert_contains(".ws-bar-tasks > .ws-mt-layout {\n    order: 2;", $css);
	pg_assert_contains(".ws-bar-tl > .ws-bar-filter {\n    order: 2;", $css);
	pg_assert_contains("min-width: var(--pg-icon-button-touch);\n    height: var(--pg-icon-button-touch);", $css);
	pg_assert_contains(".ws-tl-card {\n  --bs-card-border-radius: var(--pg-radius-card);", $css);
	pg_assert_contains(".pg-round .wsf-flows-tools > .pg-seg-wrap {\n  border-radius: var(--pg-radius-card);", $css);

	foreach (array('.pg-round .ws-mt-add-field {', '.pg-round .ws-bar-tl .ws-bar-filter-button {', '.pg-round .wsf-flows-tools > .pg-seg-wrap {') as $selector) {
		$start = strpos($css, $selector);
		$rule = substr($css, $start, strpos($css, '}', $start) - $start);

		pg_assert_false((bool) preg_match('~border-radius:\s*\d~', $rule), $selector . ' reads a token');
	}
}

// From 576 px My Tasks' bar gives the search and the views' select what the
// line leaves before it goes on to a second row; the views become the select
// by the text's size, earlier beside the Agent channels switch.
function test_workspace_rounder_lists_my_tasks_one_line()
{
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');
	$rule = preg_match('/\n@media \(min-width: 576px\) \{\n  \.pg-toolbar\.ws-bar\.ws-bar-tasks \{.*?\n\}\n/s', $css, $match) ? $match[0] : '';

	pg_assert_true($rule !== '', 'the bar of My Tasks has its own rule from 576 px');
	pg_assert_contains(".pg-toolbar.ws-bar.ws-bar-tasks {\n    flex-wrap: wrap;", $rule, 'a large text takes a second row, no part is squeezed to nothing');
	pg_assert_contains(".ws-bar-tasks > .ws-bar-search {\n    flex: 99 1 6rem;", $rule, 'the search gives way before the line wraps');
	pg_assert_contains('max-width: 230px;', $rule, 'and is never wider than on the other screens');
	pg_assert_contains('@container ws-bar (max-width: 72rem)', $rule, 'the views are a select by the text size');
	pg_assert_contains("@container ws-bar (max-width: 84rem) {\n    .ws-bar-tasks:has(> .ws-bar-agents:not(.d-none)) .ws-bar-views-seg {\n      display: none;", $rule, 'earlier beside the Agent channels switch');
	pg_assert_contains(".ws-bar-list.ws-bar-tasks > .ws-bar-search {\n    min-width: 4rem;", $css, 'on a phone the search leaves the line its other parts at a doubled text');
}

// From 576 px the Decision Timeline's bar goes on to a second row when its
// choices would not fit whole beside the open Assistant column; the shared
// rule's one row squeezed them to "All ch…". The search gives way first.
function test_workspace_rounder_lists_timeline_bar_wraps()
{
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');
	$rule = preg_match('/\n@media \(min-width: 576px\) \{\n  \.pg-toolbar\.ws-bar\.ws-bar-tl \{.*?\n\}\n/s', $css, $match) ? $match[0] : '';

	pg_assert_true($rule !== '', 'the bar of the Decision Timeline has its own rule from 576 px');
	pg_assert_contains(".pg-toolbar.ws-bar.ws-bar-tl {\n    flex-wrap: wrap;", $rule, 'no choice is squeezed, the line wraps');
	pg_assert_contains(".ws-bar-tl > .ws-bar-search {\n    flex: 99 1 6rem;", $rule, 'the search gives way before the line wraps');
	pg_assert_contains('max-width: 230px;', $rule, 'and is never wider than on the other screens');
}
