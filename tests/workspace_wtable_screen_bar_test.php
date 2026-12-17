<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests: the bar of one Data table's screen
 * (includes/workspace/wtable_screen_bar.php): the count and the tags of
 * what "Filter" sets, the one-line bar, the "⋯" menu and the drawers it
 * opens.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// A table's columns: a text, a status, a checkbox and a person.
function ws_wtable_screen_bar_test_columns()
{
	$columns = array(
		'1' => array('Name', 'text', array()),
		'5' => array('State', 'status', array('choices' => array(array('key' => 'open', 'label' => 'Open'), array('key' => 'done', 'label' => 'Done')))),
		'6' => array('Paid', 'checkbox', array()),
		'8' => array('Owner', 'person', array()),
	);
	$out = array();

	foreach ($columns as $id => $column) {
		$out[$id] = array('id' => (int) $id, 'name' => $column[0], 'type' => $column[1], 'options' => ws_wtable_column_options_check($column[1], $column[2])['value']);
	}

	return $out;
}

// The count on "Filter": a condition each, and the order when it is not the
// table's own.
function test_ws_wtable_screen_query_count()
{
	pg_assert_same(0, ws_wtable_screen_query_count(ws_wtable_query_from_get(array())));
	pg_assert_same(1, ws_wtable_screen_query_count(ws_wtable_query_from_get(array('sort' => '5'))));
	pg_assert_same(1, ws_wtable_screen_query_count(ws_wtable_query_from_get(array('dir' => 'desc'))), 'the table order turned round');
	pg_assert_same(3, ws_wtable_screen_query_count(ws_wtable_query_from_get(array('q' => array(array('c' => '1', 'o' => 'contains', 'v' => 'a'), array('c' => '5', 'o' => 'eq', 'v' => 'Done')), 'sort' => '1'))));
}

// A tag a condition in the column's words, then the order; each takes
// itself away and keeps the rest and the totals switch.
function test_ws_wtable_screen_query_tags()
{
	$columns = ws_wtable_screen_bar_test_columns();
	$team = array(array('id' => 12, 'name' => 'Ayşe Kaya'));
	$screen = ws_wtable_query_from_get(array('q' => array(
		array('c' => '5', 'o' => 'eq', 'v' => 'done'),
		array('c' => '6', 'o' => 'eq', 'v' => '1'),
		array('c' => '8', 'o' => 'eq', 'v' => '12'),
		array('c' => '1', 'o' => 'empty', 'v' => ''),
	), 'sort' => '1', 'dir' => 'desc'));
	$tags = ws_wtable_screen_query_tags($columns, $screen, $team, 'workspace_wtables.php?id=7', true);

	pg_assert_same(5, count($tags));
	pg_assert_same('State ' . lang('is') . ' Done', $tags[0]['text'], 'a status by its label');
	pg_assert_same('Paid ' . lang('is') . ' ' . lang('Ticked'), $tags[1]['text']);
	pg_assert_same('Owner ' . lang('is') . ' Ayşe Kaya', $tags[2]['text'], 'a person by name');
	pg_assert_same('Name ' . lang('is empty'), $tags[3]['text'], 'no value for is empty');
	pg_assert_same(lang(array('string' => 'Sorted by {var:1}, {var:2}', 'vars' => array('Name', lang('Descending')))), $tags[4]['text']);

	// The first tag's address keeps the other three lines, the order and the totals.
	parse_str((string) parse_url(str_replace('#ws-wt-rows', '', $tags[0]['url']), PHP_URL_QUERY), $kept);
	pg_assert_same('7', $kept['id']);
	pg_assert_same(3, count($kept['q']));
	pg_assert_same('6', $kept['q'][0]['c']);
	pg_assert_same('1', $kept['sort']);
	pg_assert_same('all', $kept['totals']);

	// The order's tag keeps the conditions and drops the sort.
	parse_str((string) parse_url(str_replace('#ws-wt-rows', '', $tags[4]['url']), PHP_URL_QUERY), $unsorted);
	pg_assert_same(4, count($unsorted['q']));
	pg_assert_false(isset($unsorted['sort']) || isset($unsorted['dir']));

	pg_assert_same(array(), ws_wtable_screen_query_tags($columns, ws_wtable_query_from_get(array()), $team, 'workspace_wtables.php?id=7', false));
}

// The tag line: each tag with its "×" named, then Clear; nothing set, none.
function test_ws_wtable_screen_tags_html()
{
	pg_assert_same('', ws_wtable_screen_tags_html(array(), 'x'));

	$html = ws_wtable_screen_tags_html(array(array('text' => 'A <b>', 'url' => '?id=7&sort=1')), '?id=7');

	pg_assert_contains('<div class="ws-bar-tags">', $html);
	pg_assert_contains('A &lt;b&gt;', $html, 'escaped');
	pg_assert_contains('href="?id=7&amp;sort=1"', $html);
	pg_assert_contains(h(lang(array('string' => 'Remove the filter: {var:1}', 'vars' => array('A <b>')))), $html);
	pg_assert_contains('>' . lang('Clear') . '</a>', $html);
}

// The head's host: the options as JSON, the slot with the views as a
// segmented control and "Filter" with its count and its box, the hidden rows
// of "⋯", the New row link the main button follows, the tags under it; no
// #button_bar and no old buttons.
function test_ws_wtable_screen_bar()
{
	$html = ws_wtable_screen_bar(array(
		'new_row' => 'workspace_wtables.php?id=7#ws-wt-row-form',
		'views'   => array(
			array('label' => 'Table', 'icon' => 'bi-table', 'url' => '?id=7', 'here' => true),
			array('label' => 'Board', 'icon' => 'bi-kanban', 'url' => '?id=7&view=board&by=5', 'here' => false),
		),
		'filter'  => '<form></form>',
		'count'   => 2,
		'menu'    => ws_wtable_screen_menu(array(array('label' => 'Columns', 'icon' => 'bi-layout-three-columns', 'drawer' => 'ws-wt-columns'))),
		'tags'    => '<div class="ws-bar-tags"></div>',
		'head'    => array('name' => 'Le<ads', 'meta' => '3 rows'),
	));

	pg_assert_true(strpos($html, '<div class="ws-bar-frame ws-wt-bar-frame"><div class="ws-wt-head pg-round" data-ws-wt-head="') === 0, 'the head\'s host in its frame, in the rounder look');
	pg_assert_false(strpos($html, 'button_bar') !== false);
	pg_assert_false((bool) preg_match('/btn btn-|nav-tabs|nav-pills/', $html));
	pg_assert_false(strpos($html, 'pg-button-fill') !== false, 'New row is the head\'s main button');

	preg_match('/data-ws-wt-head="([^"]*)"/', $html, $match);
	$options = json_decode(html_entity_decode($match[1], ENT_QUOTES, 'UTF-8'), true);
	pg_assert_same('Le<ads', $options['name']);
	pg_assert_same(true, $options['newRow']);
	pg_assert_false(strpos($match[1], '<') !== false, 'the JSON is escaped');

	pg_assert_contains('<span class="pg-doc-head-slot-items ws-wt-head-slot"><div class="pg-seg ws-wt-head-views"', $html);
	pg_assert_contains('<a class="pg-seg-item is-active" href="?id=7" aria-current="page">', $html);
	pg_assert_contains('class="pg-button pg-button-ghost pg-button-sm ws-bar-filter-button" id="ws-wt-filter-button"', $html);
	pg_assert_contains('aria-label="' . h(lang(array('string' => 'Filter, {var:1} set', 'vars' => array(2)))) . '"', $html);
	pg_assert_contains('<span class="ws-bar-count" aria-hidden="true">2</span>', $html);
	// The word stays seen in the head's menu on a phone: not the Workspace
	// bar's label, which a phone keeps for screen readers only.
	pg_assert_contains('<i class="bi bi-funnel" aria-hidden="true"></i><span>' . h(lang('Filter')) . '</span>', $html);
	pg_assert_false(strpos($html, 'ws-bar-filter-label') !== false, 'no bar label hidden on a phone');
	pg_assert_contains('id="ws-wt-filter-box" role="dialog"', $html);
	pg_assert_true(strpos($html, 'ws-bar-filter') < strpos($html, 'ws-wt-head-rows'), 'the rows after the slot');
	pg_assert_contains('<a class="ws-wt-head-new" href="workspace_wtables.php?id=7#ws-wt-row-form" hidden tabindex="-1">', $html);
	pg_assert_true(strpos($html, '</div><div class="ws-bar-tags">') !== false, 'the tags under the head');

	// No views, no filter, no row form: neither is drawn; the head has no main button.
	$bare = ws_wtable_screen_bar(array('new_row' => '', 'views' => array(), 'filter' => '', 'count' => 0, 'menu' => '', 'tags' => ''));
	pg_assert_false(strpos($bare, 'ws-wt-head-new') !== false || strpos($bare, 'pg-seg') !== false || strpos($bare, 'ws-bar-filter') !== false);
	pg_assert_contains('&quot;newRow&quot;:false', $bare);
}

// The head's options: no Back (the shell's arrow and breadcrumb lead to the
// list), the teal table tile, the name, the row count; a save's toast makes the state Saved, a refusal Could not save
// with its words, a notice with a link changes nothing.
function test_ws_wtable_screen_head_options()
{
	$options = ws_wtable_screen_head_options('Leads', 124, array());

	pg_assert_false(array_key_exists('back', $options));
	pg_assert_same(array('icon' => 'bi-table', 'tone' => 'teal', 'label' => lang('Table')), $options['kind']);
	pg_assert_same('Leads', $options['name']);
	pg_assert_same(lang(array('string' => '{var:1} rows', 'vars' => array(124))), $options['meta']);
	pg_assert_same('', $options['state']);

	$saved = ws_wtable_screen_head_options('A', 1, array(array('variant' => 'success', 'message' => 'The row was added.')));
	pg_assert_same('saved', $saved['state']);

	$link = ws_wtable_screen_head_options('A', 1, array(array('variant' => 'success', 'message' => 'Made.', 'link' => array('url' => '/x', 'label' => 'Open'))));
	pg_assert_same('', $link['state']);

	$failed = ws_wtable_screen_head_options('A', 1, array(array('variant' => 'success', 'message' => 'x'), array('variant' => 'danger', 'message' => 'Too long.')));
	pg_assert_same('failed', $failed['state']);
	pg_assert_same('Too long.', $failed['reason']);
}

// The toasts the page keeps: a save's success without a link goes to the
// head's state; refusals, warnings and a notice with a link stay.
function test_ws_wtable_screen_head_toasts()
{
	$kept = ws_wtable_screen_head_toasts(array(
		array('variant' => 'success', 'message' => 'Saved.'),
		array('variant' => 'danger', 'message' => 'No.'),
		array('variant' => 'warning', 'message' => 'Mind.'),
		array('variant' => 'success', 'message' => 'Made.', 'link' => array('url' => '/x', 'label' => 'Open')),
	));

	pg_assert_same(array('danger', 'warning', 'success'), array_column($kept, 'variant'));
	pg_assert_same(array(), ws_wtable_screen_head_toasts(array(array('variant' => 'success', 'message' => 'Saved.'))));
}

// The "⋯" rows: headers, dividers, a drawer, a file, an action with its
// confirm and the red Delete last, each keyed for its place in the head;
// printed hidden; nothing but headers, no rows.
function test_ws_wtable_screen_menu()
{
	$html = ws_wtable_screen_menu(array(
		array('header' => 'Show on a canvas'),
		array('label' => 'As a chart', 'icon' => 'bi-bar-chart', 'attrs' => 'data-ws-wt-canvas="chart"'),
		array('divider' => true),
		array('label' => 'Download as Excel', 'icon' => 'bi-file-earmark-spreadsheet', 'href' => '?id=7&download=xlsx', 'download' => true, 'key' => 'download'),
		array('label' => 'Shares', 'icon' => 'bi-share', 'drawer' => 'ws-wt-shares', 'key' => 'share'),
		array('label' => 'Delete table', 'icon' => 'bi-trash', 'danger' => true, 'action' => 'table_delete', 'confirm' => 'Delete "A"?', 'key' => 'delete'),
	));

	pg_assert_true(strpos($html, '<ul class="ws-wt-head-rows" hidden>') === 0, 'hidden rows the head reads');
	pg_assert_false(strpos($html, 'data-bs-toggle="menu"') !== false, 'the head draws its own menu');
	pg_assert_contains('<h6 class="menu-header">Show on a canvas</h6>', $html);
	pg_assert_contains('<button type="button" class="menu-item" data-ws-wt-canvas="chart">', $html);
	pg_assert_contains('<hr class="menu-divider">', $html);
	pg_assert_contains('class="menu-item" data-ws-wt-key="download" href="?id=7&amp;download=xlsx" download>', $html);
	pg_assert_contains('data-ws-wt-key="share" data-bs-toggle="drawer" data-bs-target="#ws-wt-shares" aria-controls="ws-wt-shares"', $html);
	pg_assert_contains('class="menu-item fg-emphasis-danger ws-wt-action" data-ws-wt-key="delete" data-action="table_delete" data-confirm="Delete &quot;A&quot;?"', $html);

	pg_assert_same('', ws_wtable_screen_menu(array(array('header' => 'x'), array('divider' => true))));
}

// A drawer: the old card's anchor as its id, named by its title, the close
// cross and the body as given.
function test_ws_wtable_screen_drawer()
{
	$html = ws_wtable_screen_drawer('ws-wt-columns', 'bi-layout-three-columns', 'blue', 'Columns & more', '<p>x</p>');

	pg_assert_contains('<dialog class="drawer drawer-end ws-wt-drawer" id="ws-wt-columns" aria-labelledby="ws-wt-columns-title">', $html);
	pg_assert_contains('<span class="pg-icon-tile pg-tone-blue" aria-hidden="true"><i class="bi bi-layout-three-columns"></i></span>', $html);
	pg_assert_contains('id="ws-wt-columns-title">Columns &amp; more</h5>', $html);
	pg_assert_contains('data-bs-dismiss="drawer"', $html);
	pg_assert_contains('<div class="drawer-body"><p>x</p></div>', $html);
}

// The screen: the bar drawn by ws_wtable_screen_bar(), the cards that stood
// beside the rows as drawers, the grid on the page's width.
function test_ws_wtable_screen_uses_the_bar()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace_wtables.php');

	pg_assert_contains('$toolbar = ws_wtable_screen_bar(array(', $screen);
	pg_assert_contains("'head'    => ws_wtable_screen_head_options(", $screen);
	pg_assert_contains('pg_doc_head_includes()', $screen);
	pg_assert_contains('/assets/js/pg_wtable_head.js', $screen);
	pg_assert_contains('ws_wtable_screen_head_toasts(ws_screen_message_toasts($liveform))', $screen);
	pg_assert_false(strpos($screen, '<nav id="button_bar"') !== false, 'no #button_bar left');
	pg_assert_false(strpos($screen, 'xl:col-4') !== false, 'no column of cards beside the rows');

	foreach (array('ws-wt-columns', 'ws-wt-shares', 'ws-wt-import-rows', 'ws-wt-details', 'ws-wt-deleted-rows') as $drawer) {
		pg_assert_contains("ws_wtable_screen_drawer('" . $drawer . "'", $screen);
		pg_assert_contains("'drawer' => '" . $drawer . "'", $screen, $drawer . ' opens from "⋯"');
	}

	pg_assert_contains("'drawer' => 'ws-wt-home'", $screen);
}

// The rows card with nothing to show: the Workspace's empty screen (tile,
// title, sentence), never the old 3rem icon and h4; with no column a
// writer gets New column, which opens the Columns drawer at its field.
function test_ws_wtable_screen_rows_empty()
{
	$columns = ws_wtable_screen_rows_empty('columns', true);

	pg_assert_contains('<div class="ws-empty-screen">', $columns);
	pg_assert_contains('<span class="pg-icon-tile ws-empty-screen-tile pg-tone-teal" aria-hidden="true"><i class="bi bi-layout-three-columns"></i></span>', $columns);
	pg_assert_contains('No column yet', $columns);
	pg_assert_contains('Add the table&#039;s columns first: their names and what each holds.', $columns);
	pg_assert_contains('data-ws-wt-goto="ws-wt-new-column" data-ws-wt-focus="ws_wt_new_column_name"', $columns);
	pg_assert_contains('New column', $columns);
	pg_assert_false(strpos($columns, 'pg-empty-state') !== false, 'not the old empty state');

	$reader = ws_wtable_screen_rows_empty('columns', false);

	pg_assert_false(strpos($reader, 'data-ws-wt-goto') !== false, 'a reader gets no New column');
	pg_assert_false(strpos($reader, 'ws-empty-screen-text') !== false, 'a reader gets no sentence');

	pg_assert_contains('bi-funnel', ws_wtable_screen_rows_empty('query', true));
	pg_assert_contains('No row meets the conditions', ws_wtable_screen_rows_empty('query', true));
	pg_assert_contains('No row yet', ws_wtable_screen_rows_empty('rows', true));
	pg_assert_false(strpos(ws_wtable_screen_rows_empty('rows', true), '<button') !== false, 'New row stays the head\'s main button');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace_wtables.php');

	pg_assert_false(strpos($screen, 'pg_empty_state(') !== false, 'the table screen draws no old empty state');
}

// The head's own rules under 576 px: the name line hidden on a table's page,
// New row the round plus, the slot's line that scrolls sideways.
function test_ws_wtable_screen_head_style()
{
	$css = ws_wtable_screen_head_style();

	pg_assert_true(strpos($css, '<style>') === 0);
	pg_assert_contains('@layer custom', $css);
	pg_assert_contains('@media (max-width: 575.98px)', $css);
	pg_assert_contains('.ws-wt-table-page .pg-phone-name', $css);
	pg_assert_contains('width: var(--pg-icon-button-touch);', $css);
	pg_assert_contains('border-radius: var(--pg-radius-round);', $css);
	pg_assert_contains('.ws-wt-head-line > .ws-wt-head-slot', $css);
	pg_assert_false((bool) preg_match('/--bs-|!important/', $css));
}

// A save of the Share window is said in the window, under its title, by the
// key its way back gives (?said=); the head's toast stands behind the
// window. An unknown key says nothing.
function test_ws_wtable_screen_said_html()
{
	pg_assert_same('<div class="pg-sm-saved" data-ws-wt-said="' . h(lang('The site access was saved.')) . '"></div>', ws_wtable_screen_said_html('site_saved'));
	pg_assert_contains(h(lang('The table was shared.')), ws_wtable_screen_said_html('shared'));
	pg_assert_contains(h(lang('The share was taken back.')), ws_wtable_screen_said_html('share_removed'));
	pg_assert_same('', ws_wtable_screen_said_html(''));
	pg_assert_same('', ws_wtable_screen_said_html('<script>'));

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace_wtables.php');
	pg_assert_contains("\$back .= \$result['ok'] ? '&said=site_saved' : '';", $screen, 'a Site access save that went through');
	pg_assert_contains("\$back .= (\$result['ok'] ? '&said=shared' : '') . '#ws-wt-shares';", $screen, 'a share');
	pg_assert_contains("\$back .= (\$result['ok'] ? '&said=share_removed' : '') . '#ws-wt-shares';", $screen, 'a share taken back');
	pg_assert_contains('$shares_said = ws_wtable_screen_said_html((string) ($_GET[\'said\'] ?? \'\'));', $screen);
	pg_assert_contains('window.pgToast({ message: host.dataset.wsWtSaid, variant: "success", delay: 5000, host: host });', $screen, 'drawn as the panel\'s toast in its place');
	pg_assert_contains('params.delete("said");', $screen, 'a reload does not say it again');
	pg_assert_contains("'&site_refused=' . rawurlencode(", $screen, 'any other refusal is said on the tab');
}
