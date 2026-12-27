<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source check for the Workspace channel screen's shell: the header, the
 * bars under it and the tabs are one card (.ws-channel-card, drawn by
 * drawCenter() in workspace.js) with no fill, line or shadow of its own,
 * the channel's colour is three tones of it on the tile, the chosen tab and
 * the chosen side row,
 * the tabs are the rounder look's track, the day mark is a chip without rules and the writing
 * box is a card.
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

function workspace_channel_look_css()
{
	return (string) pg_test_css_bundle_text('assets/css/backend.min.css');
}

// The body of a method of the screen object in workspace.js.
function workspace_channel_look_method($name)
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	preg_match('/\n        ' . preg_quote($name, '/') . ': function \(\) \{\n(.*?)\n        \},\n/s', $js, $match);

	return $match[1] ?? '';
}

// The declarations of every top-level block whose selector list is exactly $selector.
function workspace_channel_look_block($css, $selector)
{
	if (!preg_match('/\n' . preg_quote($selector, '/') . ' \{([^}]*)\}/', $css, $match)) {
		return '';
	}

	return $match[1];
}

function test_workspace_channel_look_has_no_top_stripe()
{
	$css = workspace_channel_look_css();

	pg_assert_false(strpos($css, 'inset 0 3px 0 var(--ws-ch)') !== false, 'the colour stripe on top of the header is gone');
	pg_assert_false(strpos($css, '.ws-head[data-ws-colored] {') !== false, 'no rule colours the header box itself');
	pg_assert_contains('.ws-channel-card[data-ws-colored] .ws-head-icon {', $css, 'the icon tile keeps its wash');
}

function test_workspace_channel_look_card_holds_header_bars_and_tabs()
{
	$center = workspace_channel_look_method('drawCenter');

	pg_assert_contains("var card = el('div', 'ws-channel-card pg-round');", $center, 'drawCenter() builds the card, in the rounder look');
	pg_assert_contains("var head = el('div', 'ws-head ws-head-channel');", $center, 'the header keeps its classes for the tour and the menu');
	pg_assert_contains('card.appendChild(head);', $center, 'the header is in the card');
	pg_assert_contains('card.appendChild(auditBar);', $center, 'the audit bar is a row of the card');
	pg_assert_contains('card.appendChild(joinBar);', $center, 'and the join bar');
	pg_assert_contains('card.appendChild(self.guestBar(channel));', $center, 'and the guest bar');
	pg_assert_contains('card.appendChild(self.barHolder());', $center, 'and the chips right of the tabs');
	pg_assert_contains('card.appendChild(eraBar);', $center, 'and the era bar');
	pg_assert_contains('card.appendChild(tabs);', $center, 'the tabs close the card');
	pg_assert_false(strpos($center, 'center.appendChild(head)') !== false, 'the header is not a loose child of the pane');
	pg_assert_false(strpos($center, 'center.appendChild(tabs)') !== false, 'nor are the tabs');

	$css = workspace_channel_look_css();
	$card = workspace_channel_look_block($css, '.ws-channel-card');

	pg_assert_contains('border: 1px solid transparent;', $card, 'the head and tabs have no card: no line');
	pg_assert_contains('background: none;', $card, 'no fill');
	pg_assert_contains('box-shadow: none;', $card, 'no shadow');
	pg_assert_contains('border-radius:', $card, 'its corners stay for the bars inside it');
	pg_assert_contains('flex-shrink: 0;', $card, 'and keeps its height when the screen is short');
	pg_assert_false(strpos($card, 'max-width') !== false, 'panel screens stay full width');
	pg_assert_contains('.ws-channel-card > .alert', $css, 'the bars are drawn as rows of the card');
	pg_assert_contains('body.ws-keyboard .ws-center > .ws-tabs,', $css, 'the tabs of other screens still wait for the keyboard');
	pg_assert_contains('body.ws-keyboard .ws-channel-card > :is(.ws-tabs, .ws-chbar-chips) {', $css, 'and so do the card\'s tabs and chips');
}

function test_workspace_channel_look_colour_is_on_the_card()
{
	$center = workspace_channel_look_method('drawCenter');

	pg_assert_contains("card.style.setProperty('--ws-ch', channel.hex);", $center, 'drawCenter() puts the colour on the card');
	pg_assert_contains("card.setAttribute('data-ws-colored', '1');", $center, 'and marks it coloured');
	pg_assert_false(strpos($center, "head.style.setProperty('--ws-ch'") !== false, 'not on the header alone, which the tabs do not see');

	$refresh = workspace_channel_look_method('refreshHead');

	pg_assert_contains("var card = head.closest('.ws-channel-card');", $refresh, 'refreshHead() finds the card');
	pg_assert_contains("card.style.setProperty('--ws-ch', channel.hex);", $refresh, 'sets the colour there');
	pg_assert_contains("card.style.removeProperty('--ws-ch');", $refresh, 'and takes it away there');
	pg_assert_contains("card.removeAttribute('data-ws-colored');", $refresh, 'with the mark');

	$css = workspace_channel_look_css();

	pg_assert_false(strpos($css, '.ws-channel-card[data-ws-colored] {') !== false, 'no wash or coloured line across the head');
	pg_assert_false(strpos($css, '--ws-wash') !== false, 'the wash strengths are gone');

	// The channel's colour in three tones: the tile strongest, the chosen tab soft, the chosen side row softest.
	$tile = workspace_channel_look_block($css, '.ws-channel-card[data-ws-colored] .ws-head-icon');

	pg_assert_contains('color-mix(in srgb, var(--ws-ch) var(--pg-tint-from), transparent)', $tile, 'the tile is the strongest tone');
	pg_assert_contains('color-mix(in srgb, var(--ws-ch) 75%, var(--pg-fg-emphasis))', $tile, 'its sign drawn toward the text colour');

	$tab = workspace_channel_look_block($css, '.ws-channel-card[data-ws-colored] .ws-tabs > .pg-seg-item.active');

	pg_assert_contains('color-mix(in srgb, var(--ws-ch) var(--pg-tint-to), transparent)', $tab, 'the chosen tab the soft tone');
	pg_assert_contains('inset 0 0 0 1px color-mix(in srgb, var(--ws-ch) var(--pg-tint-line), transparent)', $tab, 'with a line of it');

	$side = workspace_channel_look_block($css, '.ws-menu-side .ws-channel-link.active[data-ws-colored]');

	pg_assert_contains('color-mix(in srgb, var(--ws-ch) var(--pg-tint-select), transparent)', $side, 'the chosen side row the softest');
	pg_assert_contains('box-shadow: none;', $side, 'with no line');
	pg_assert_false(strpos($tile . $tab . $side, 'ws-accent') !== false, 'the Workspace violet is on none of them');
}

function test_workspace_channel_look_tabs_are_pills()
{
	$css = workspace_channel_look_css();
	$center = workspace_channel_look_method('drawCenter');

	pg_assert_contains("var tabs = el('div', 'ws-tabs pg-seg');", $center, 'the tabs are the look\'s track');
	pg_assert_contains("button('pg-seg-item' + (on ? ' active' : ''), tab[1]);", $center, 'each tab a segment; the chosen one the raised pill');
	pg_assert_false(strpos($css, '.ws-channel-card .ws-tabs button') !== false, 'no rule of the card draws its own tab pills');
	pg_assert_contains('.ws-channel-card .ws-tabs > .pg-seg-item:focus-visible {', $css, 'the keyboard focus shows inside the track');
	pg_assert_contains('.ws-tabs:not(.pg-seg) button.active .ws-tab-mark {', $css, 'other screens\' strips keep their marks');
}

function test_workspace_channel_look_day_mark_is_a_chip()
{
	$css = workspace_channel_look_css();

	pg_assert_false(strpos($css, '.ws-day::before') !== false, 'no rule before the day');
	pg_assert_false(strpos($css, '.ws-day::after') !== false, 'nor after it');

	$day = workspace_channel_look_block($css, '.ws-day');
	pg_assert_contains('border-radius: var(--pg-radius-round);', $day, 'the day is a pill chip');
	pg_assert_contains('width: fit-content;', $day, 'as wide as its words');

	$composer = workspace_channel_look_block($css, '.ws-composer');
	pg_assert_contains('background: var(--pg-card-bg);', $composer, 'the writing box is a card');
}

// The Tasks, Decisions and Files panes of the channel as cards. My tasks and
// a record's window keep their rows: they draw through the same taskRows().
function test_workspace_channel_panes_tasks_are_cards_in_a_grid()
{
	$tasks = workspace_channel_look_method('drawTasks');

	pg_assert_contains("self.taskListInto(pane, { status: self.taskStatus || 'open', stamped: true });", $tasks, 'the Tasks tab draws the list the Board tab\'s List view draws');
	pg_assert_contains("el('div', 'pg-toolbar ws-pane-toolbar mb-3')", $tasks, 'under a quiet toolbar');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	pg_assert_contains("var list = el('div', 'ws-task-grid');", $js, 'the channel\'s tasks are drawn into a grid');
	pg_assert_contains("var row = el('div', 'ws-list-row ws-row-task' + (task.open ? '' : ' ws-row-done'));", $js, 'each task stays one ws-list-row, so My tasks and the record window keep their rows');
	pg_assert_same(1, substr_count($js, "'ws-task-grid'"), 'only the channel\'s tab draws the grid');

	$css = workspace_channel_look_css();
	$grid = workspace_channel_look_block($css, '.ws-task-grid');
	pg_assert_contains('columns: var(--ws-flow-col);', $grid, 'the tasks flow in columns, top to bottom, as the decisions do');
	pg_assert_contains('.ws-task-grid > .ws-empty {' . "\n" . '  column-span: all;', $css, 'the empty state spans the columns');

	$card = workspace_channel_look_block($css, '.ws-task-grid > .ws-list-row');
	pg_assert_contains('break-inside: avoid;', $card, 'a card is never cut between two columns');
	pg_assert_contains('border: 1px solid', $card, 'a task is a card');
	pg_assert_contains('border-radius:', $card, 'with round corners');
	pg_assert_contains('box-shadow: var(--ws-shadow-soft);', $card, 'and a soft shadow');
	pg_assert_false(strpos($card, 'border-bottom') !== false, 'and no rule under it');
	pg_assert_false(strpos($grid . $card, 'max-width') !== false, 'the columns fill the pane');
}

// The width of a card in the flowing columns of Decisions and Tasks: about
// twice the 22rem and 20rem the grids had, columns growing up to twice that
// to fill the pane, one column on a phone.
function test_workspace_channel_panes_flow_width()
{
	$css = workspace_channel_look_css();
	pg_assert_true((bool) preg_match('/--ws-flow-col: (\d+)rem;/', $css, $m), 'one column width for both panes');
	pg_assert_true(isset($m[1]) && (int) $m[1] >= 28 && (int) $m[1] <= 44, 'about twice the old card');
	pg_assert_contains('--ws-shadow-soft:', $css, 'the soft card shadow is a token, light and dark');
	pg_assert_same(2, substr_count($css, '--ws-shadow-soft: '), 'defined for the light and the dark theme');
}

// The question stack is a little wider than a poll, which keeps the panes'
// column; the example on the Design examples screen stands in the same host.
function test_workspace_channel_question_stack_width()
{
	$css = workspace_channel_look_css();
	pg_assert_contains('max-width: 38rem;', workspace_channel_look_block($css, '.ws-qs-host'));
	pg_assert_contains('--ws-flow-col: 34rem;', $css);

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/look_examples.php');
	$html = pg_look_examples_question_stack_pattern()['html'];
	pg_assert_same(2, substr_count($html, '<div class="ws-qs-host">'), 'the card and the folded line');
	pg_assert_same(false, strpos($html, '34rem'));
}

// The Decisions tab is one list of cards down the pane, as wide as the pane
// up to about 72rem: the columns it flowed in grew the pane sideways.
function test_workspace_channel_panes_decisions_are_one_list()
{
	$css = workspace_channel_look_css();
	$pane = workspace_channel_look_block($css, '.ws-pane-decisions');

	pg_assert_false(strpos($pane, 'columns:') !== false, 'the decisions no longer flow in columns');
	pg_assert_false(strpos($css, '.ws-pane-decisions > :is(.ws-empty, .ws-skeleton) {') !== false, 'so nothing has to span them');
	pg_assert_contains('flex-direction: column;', $pane, 'one card under the other');
	pg_assert_contains('overflow-x: hidden;', $pane, 'and the pane never scrolls sideways');
	pg_assert_true((bool) preg_match('/--ws-decision-max: (\d+)rem;/', $pane, $m) && (int) $m[1] >= 64 && (int) $m[1] <= 80, 'a card is at most about 72rem wide');

	$child = workspace_channel_look_block($css, '.ws-pane-decisions > *');
	pg_assert_contains('width: 100%;', $child, 'as wide as the pane');
	pg_assert_contains('max-width: var(--ws-decision-max);', $child, 'up to the cap');

	$card = workspace_channel_look_block($css, '.ws-pane-decisions > .ws-msg');
	pg_assert_contains('border: 1px solid var(--pg-border-color);', $card, 'each decision is a card framed on four sides');
	pg_assert_contains('box-shadow: var(--ws-shadow-soft);', $card, 'with a soft shadow');
	pg_assert_false(strpos($css, '.ws-pane-decisions > .ws-msg-decision') !== false, 'no green start edge on a decision');
	pg_assert_false(strpos($css, '.ws-pane-decisions > .ws-msg-note') !== false, 'no blue one on a note');
	pg_assert_false((bool) preg_match('/\.ws-pane-decisions[^{]*\{[^}]*border-(inline-start|left)/', $css), 'no coloured start edge on the tab at all');
	pg_assert_false((bool) preg_match('/\.ws-msg-status[^{]*\{[^}]*border-left/', $css), 'a status update in the conversation has no coloured edge');
	$status = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/assets/js/workspace_status.js');
	pg_assert_contains("h.el('div', 'pg-status-line ws-msg-status-line ' + TONES[info.health])", $status, 'it says its state in a status line under the text');
	pg_assert_contains('margin-inline-start: auto;', workspace_channel_look_block($css, '.ws-pane-decisions > .ws-msg .ws-msg-meta > .btn'), 'Show in conversation ends the head line');
	pg_assert_false((bool) preg_match('/\.ws-pane-decisions[^{]*\.btn[^{]*\{[^}]*(opacity: 0|visibility: hidden|display: none)/', $css), 'and is always shown, not only on hover');

	$list = workspace_channel_look_list();
	pg_assert_contains("var node = self.messageNode(message, null);", $list, 'a decision is still drawn as the conversation draws it');
	pg_assert_contains("t('show_in_conversation')", $list, 'with its way back to the conversation');
}

// The body of loadList() in workspace.js, which draws the Decisions tab.
function workspace_channel_look_list()
{
	preg_match('/\n        loadList: function \(action, emptyText, next\) \{\n(.*?)\n        \},\n/s', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'), $match);

	return $match[1] ?? '';
}

// A decision longer than about eight lines is folded behind Show more /
// Show less; its head line stays above the fold.
function test_workspace_channel_panes_long_decision_is_folded()
{
	$list = workspace_channel_look_list();
	pg_assert_contains("node.querySelector('.ws-msg-main > .ws-msg-body')", $list, 'the decision\'s own text is folded, not a quote in it');
	pg_assert_contains("body.classList.add('ws-folded');", $list, 'every text starts folded for the measure');
	pg_assert_contains('self.foldLong(bodies);', $list, 'and is measured once all are drawn');

	preg_match('/\n        foldLong: function \(bodies\) \{\n(.*?)\n        \},\n/s', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'), $match);
	$fold = $match[1] ?? '';
	pg_assert_contains('body.scrollHeight > body.clientHeight + 2', $fold, 'a text is long when it runs past the cap');
	pg_assert_contains("body.classList.remove('ws-folded');", $fold, 'a short one is opened again');
	pg_assert_contains("lookButton('pg-button pg-button-ghost pg-button-sm ws-fold-toggle', t('pane_show_more')", $fold, 'a long one gets Show more from the look\'s recipes');
	pg_assert_contains("t(open ? 'pane_show_less' : 'pane_show_more')", $fold, 'which turns to Show less once open');
	pg_assert_contains("toggle.setAttribute('aria-expanded'", $fold, 'and says so to a screen reader');
	pg_assert_contains("body.insertAdjacentElement('afterend', toggle);", $fold, 'under the text, so the head line stays above it');

	$css = workspace_channel_look_css();
	$folded = workspace_channel_look_block($css, '.ws-pane-decisions > .ws-msg .ws-msg-main > .ws-msg-body.ws-folded');
	pg_assert_contains('max-height: calc(1.55em * 8);', $folded, 'the fold is at about eight lines');
	pg_assert_contains('overflow: hidden;', $folded, 'and hides the rest');

	$strings = ws_file_edit_js_strings();
	pg_assert_same('Show more', $strings['pane_show_more'] ?? '', 'Show more is a screen text');
	pg_assert_same('Show less', $strings['pane_show_less'] ?? '', 'and Show less');
}

function test_workspace_channel_panes_file_groups_are_cards()
{
	preg_match('/\n        drawFiles: function \(\) \{\n(.*?)\n        \},\n/s', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'), $match);
	$files = $match[1] ?? '';

	pg_assert_same(3, substr_count($files, "el('section', 'ws-file-group')"), 'pictures, videos and the file lists are each drawn in a group card');
	pg_assert_false(strpos($files, "pane.appendChild(el('div', 'ws-section-title'") !== false, 'no group title sits loose in the pane');

	$css = workspace_channel_look_css();
	$group = workspace_channel_look_block($css, '.ws-file-group');
	pg_assert_contains('border: 1px solid', $group, 'a group is a card');
	pg_assert_contains('background: var(--pg-card-bg);', $group, 'on the card background');

	$rows = workspace_channel_look_block($css, '.ws-file-group .ws-file-row');
	pg_assert_contains('border-bottom: 0;', $rows, 'its file rows have no rule between them');
	pg_assert_contains('border: 0;', workspace_channel_look_block($css, '.ws-file-group .ws-file-list'), 'and the list no frame of its own');
}

// The Summary, Board and Memory panes as cards, and the channel panes' empty
// states in a dashed card.
function test_workspace_channel_panes_summary_is_a_card_with_edit_in_its_head()
{
	$summary = workspace_channel_look_method('drawSummary');

	pg_assert_contains("var card = el('section', 'card ws-summary-card');", $summary, 'the summary is a card');
	pg_assert_contains('header.appendChild(edit);', $summary, 'Edit stands in its head');
	pg_assert_contains('clear(body);', $summary, 'the editor opens inside the card');
	pg_assert_false(strpos($summary, 'clear(pane);') !== false, 'not in place of the whole pane');
	pg_assert_contains("var side = el('div', 'ws-summary-side');", $summary, 'the customer and the time spent stand beside it');
	pg_assert_contains('side.appendChild(window.PGWsTaskTime.channelCard(', $summary, 'the time spent among them');

	$css = workspace_channel_look_css();
	pg_assert_contains('grid-template-columns: minmax(0, 3fr) minmax(0, 2fr);', workspace_channel_look_block($css, '.ws-summary-layout'), 'side by side on a wide pane');
	pg_assert_contains("@container (max-width: 48rem) {\n  .ws-summary-layout {\n    grid-template-columns: minmax(0, 1fr);", $css, 'one under the other on a narrow one');

	$stat = workspace_channel_look_block($css, '.ws-task-time-stat');
	pg_assert_contains('border: 1px solid', $stat, 'each figure of Time spent is a tile');

	$time = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_time.js');
	pg_assert_contains("h.el('div', 'card ws-task-time-card')", $time, 'the card takes its place from the layout');
}

function test_workspace_channel_panes_board_toolbar_is_chips_and_columns_cards()
{
	$board = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js');

	pg_assert_contains("k.el('div', 'ws-cb-chips')", $board, 'the grouping is a row of chips');
	pg_assert_contains("var item = k.button('ws-cb-chip', t('cb_by_' + key));", $board, 'each grouping a chip');
	pg_assert_contains("item.setAttribute('aria-pressed', on ? 'true' : 'false');", $board, 'that says whether it is chosen');
	pg_assert_contains("var chip = k.bar.label(k.button('ws-cb-chip', label, 'bi-person'));", $board, 'Only mine is a chip');
	pg_assert_contains("chip.setAttribute('aria-pressed', isOn() ? 'true' : 'false');", $board, 'that says whether it is on');
	pg_assert_false(strpos($board, "'btn-group btn-group-sm'") !== false, 'no button group left');
	pg_assert_false((bool) preg_match('/[\'\s]ws-chip[\'\s]/', $board), 'not the message reference chip\'s class');
	pg_assert_false(strpos($board, "draw(self);\n            load(self);") !== false, 'a switch draws the board once, through load()');

	$css = workspace_channel_look_css();
	pg_assert_same(1, preg_match_all('/\n\.ws-chip(:hover|\.active|:focus-visible)? \{/', $css), 'the message reference chip is the only top-level .ws-chip rule');
	$col = workspace_channel_look_block($css, '.ws-pane-board .ws-cb-col');
	pg_assert_contains('border: 0;', $col, 'a column of the channel\'s board is a surface, not a card');
	pg_assert_contains('background: var(--pg-bg-1);', $col, 'on the gray surface');
	pg_assert_contains('flex: 1 1 17rem;', $col, 'a column of the channel\'s board grows to fill the width');
	pg_assert_contains('max-width: 34rem;', $col, 'up to twice its old width');
	pg_assert_contains('flex: 0 0 17rem;', workspace_channel_look_block($css, '.ws-cb-col'), 'the workflow table\'s board keeps its width');
	pg_assert_contains('border: 2px solid transparent;', workspace_channel_look_block($css, '.ws-cb-col'), 'the workflow table\'s board keeps its columns');
	$card = workspace_channel_look_block($css, '.ws-pane-board .ws-cb-card');
	pg_assert_contains('box-shadow: var(--ws-shadow-soft);', $card, 'a card of the channel\'s board in the panes\' manner');
	pg_assert_contains('content: none;', workspace_channel_look_block($css, '.ws-pane-board .ws-cb-card::before'), 'no priority stripe on the channel\'s board');
	pg_assert_contains('.ws-cb-card.ws-cb-pri-urgent::before {', $css, 'the table\'s board keeps its stripe');
	pg_assert_contains('.ws-cb-priority-urgent {', $css, 'the channel\'s cards show the priority as a chip');
	pg_assert_contains("    .ws-cb-col.ws-cb-col-current {\n        display: flex;", $css, 'a table\'s board on a phone still shows the picked column');
}

function test_workspace_channel_panes_memory_is_rows_under_projects()
{
	$memory = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_memory.js');

	pg_assert_false(strpos($memory, 'list-group') !== false, 'no list-group rows');
	pg_assert_false(strpos($memory, 'btn btn-') !== false, 'buttons from look A only');
	pg_assert_contains("var box = el('details', 'ws-memory-project');", $memory, 'a project heading folds');
	pg_assert_contains("var row = el('div', 'ws-memory-row'", $memory, 'each record is a row');
	pg_assert_contains("el('div', 'ws-memory-line pg-text-meta', entry.first_line)", $memory, 'with the first line of its text');
	pg_assert_contains("el('div', 'ws-memory-date pg-text-meta', dayShown(entry.updated_at))", $memory, 'and its change date');
	pg_assert_contains("var section = el('section', 'ws-memory-part');", $memory, 'a tab\'s records are a part');

	$css = workspace_channel_look_css();
	pg_assert_contains('border: 1px solid', workspace_channel_look_block($css, '.ws-memory-part'), 'a part is a card');
	pg_assert_contains('display: grid;', workspace_channel_look_block($css, '.ws-memory-row'), 'a row lines up its columns');
	pg_assert_contains('transform: rotate(90deg);', workspace_channel_look_block($css, '.ws-memory-project[open] .ws-memory-chevron'), 'an open heading turns its chevron');
}

function test_workspace_channel_panes_memory_form_is_a_drawer_beside_the_list()
{
	$memory = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_memory.js');
	$start = strpos($memory, '        function form(entry, given, info) {');
	$end = strpos($memory, "\n        }\n", (int) $start);

	pg_assert_true(($start !== false) && ($end !== false), 'the form is found');

	$form = substr($memory, (int) $start, (int) $end - (int) $start);

	pg_assert_false(strpos($form, 'h.clear(root)') !== false, 'opening the form no longer clears the list');
	pg_assert_false(strpos($form, 'root.appendChild') !== false, 'nothing of the form is drawn in the list\'s place');
	pg_assert_contains("h.drawer.make('ws-memory-form', entry ? t('mem_edit_title') : t('mem_add'))", $form, 'a new record and a stored one open the form drawer');
	pg_assert_contains("t('mem_lead_' + info.key)", $form, 'its head says who reads the record');
	pg_assert_contains("window.pgUI.drawer.on(node, 'hide'", $form, 'closing with changed fields asks first');
	pg_assert_contains('part.remove(t(\'mem_delete\'))', $form, 'a stored record has Delete in the foot');
	pg_assert_contains('function mount(pane, channel, start, at) {', $memory, 'the /memory filling is not named fill, which the list\'s fill() would hide');
	$listed = strpos($memory, '        list(function (info) {');
	pg_assert_true(($listed !== false) && ($listed < (int) strpos($memory, '        if (start) {')), 'the list is drawn before /memory opens the drawer');
	pg_assert_contains('animation: ws-memory-saved', workspace_channel_look_block(workspace_channel_look_css(), '.ws-memory-row.ws-memory-row-saved'), 'a saved row is lit for a moment');
}

function test_workspace_channel_panes_empty_states_are_dashed_cards()
{
	$css = workspace_channel_look_css();
	$empty = workspace_channel_look_block($css, '.ws-pane:is(.ws-pane-tasks, .ws-pane-decisions, .ws-pane-files, .ws-pane-notes, .ws-pane-summary, .ws-pane-board, .ws-pane-memory) .ws-empty');

	pg_assert_contains('border: 1px dashed', $empty, 'an empty channel pane shows a dashed card');
	pg_assert_same("\n  text-align: center;\n  color: var(--pg-fg-2);\n  padding: 2.5rem 1rem;\n", workspace_channel_look_block($css, '.ws-empty'), 'other screens keep their empty state');
	pg_assert_contains('.ws-task-grid > .ws-empty {', $css, 'the task grid\'s empty state still spans it');
}

// The Notes tab: the bar and the list stand apart, and so do the search
// and Write a note, by the Files tab's gap.
function test_workspace_channel_panes_notes_tab_has_gaps()
{
	$css = workspace_channel_look_css();

	pg_assert_contains('gap: var(--ws-space-3, .75rem);', workspace_channel_look_block($css, '.ws-pane-notes'), 'the bar and the list have a gap');
	pg_assert_contains('flex-direction: column;', workspace_channel_look_block($css, '.ws-pane-notes'), 'the pane stacks its parts');
	pg_assert_contains('gap: var(--ws-space-3, .75rem);', workspace_channel_look_block($css, '.ws-pane-notes .ws-cn-bar'), 'the search and Write a note have a gap');
}

function test_workspace_channel_look_message_has_no_bubble()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$css = workspace_channel_look_css();

	pg_assert_false(strpos($js, 'ws-msg-bubble') !== false, 'no message body is marked as a bubble');
	pg_assert_false(strpos($css, '.ws-msg-bubble') !== false, 'and no rule draws one');
	pg_assert_contains('max-width: 90rem;', workspace_channel_look_block($css, '.ws-pane-messages:not(.ws-thread-pane) > .ws-msg'), 'the message box keeps its width');
}

function test_workspace_channel_look_tick_box_left_of_the_avatar()
{
	$css = workspace_channel_look_css();

	pg_assert_contains('padding-left: 2rem;', workspace_channel_look_block($css, '.ws-pane-selecting .ws-msg.ws-msg-choosable'), 'the tick box has room of its own left of the avatar, past .ws-msg\'s padding');
	pg_assert_false((bool) preg_match('/\n\.ws-msg-choosable \{/', $css), 'no weaker rule that .ws-msg\'s padding beats');
	pg_assert_contains('top: .2rem;', workspace_channel_look_block($css, '.ws-pane-selecting .ws-msg-follow.ws-msg-choosable::before'), 'level with a following line');
}
