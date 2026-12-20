<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The new dashboard's card menu: the three dots always open one menu
 * (Card settings; the card's own items between two lines; Edit dashboard;
 * Remove from dashboard), a locked dashboard keeps the card's own items
 * alone, and Remove saves at once with an Undo chip.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Runs pgDash.cardMenuItems() from pg_dash.js in Node for each case and
// returns each menu as a list of texts ("-" for a line, "!" before a
// danger row). null without Node.
function dashboard_v2_card_menu_rows(array $cases)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return null;
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_dash.js');
	$script = "'use strict';\n"
		. "global.window = global;\n"
		. "global.document = { readyState: 'complete', getElementById: function () { return null; }, addEventListener: function () {} };\n"
		. $source . "\n"
		. 'var cases = ' . json_encode($cases) . ";\n"
		. <<<'JS'
var fixed = {settings: {text: 'Card settings'}, edit: {text: 'Edit dashboard'}, remove: {text: 'Remove from dashboard', danger: true}};
console.log(JSON.stringify(cases.map(function (c) {
    return pgDash.cardMenuItems(c.locked ? null : fixed, c.own.map(function (t) { return {text: t}; }), c.editing).map(function (row) {
        return row.line ? '-' : (row.danger ? '!' : '') + row.text;
    });
})));
JS;

	$file = tempnam(sys_get_temp_dir(), 'pgcardmenu');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

function test_dashboard_v2_card_menu_rows()
{
	$rows = dashboard_v2_card_menu_rows(array(
		array('own' => array(), 'locked' => false, 'editing' => false),
		array('own' => array('Change purpose', 'Hide set-up'), 'locked' => false, 'editing' => false),
		array('own' => array(), 'locked' => false, 'editing' => true),
		array('own' => array('Hide'), 'locked' => true, 'editing' => false),
		array('own' => array(), 'locked' => true, 'editing' => false),
	));
	if ($rows === null) {
		return;
	}

	pg_assert_same(array('Card settings', 'Edit dashboard', '-', '!Remove from dashboard'), $rows[0], 'a card without items: board 5\'s first menu');
	pg_assert_same(array('Card settings', '-', 'Change purpose', 'Hide set-up', '-', 'Edit dashboard', '!Remove from dashboard'), $rows[1], 'own items between two lines');
	pg_assert_same(array('Card settings', '-', '!Remove from dashboard'), $rows[2], 'edit mode leaves Edit dashboard out');
	pg_assert_same(array('Hide'), $rows[3], 'locked: the card\'s own items alone');
	pg_assert_same(array(), $rows[4], 'locked without own items: nothing');
}

// The menu's texts come from the page; Remove goes through the layout
// save with a way back, and the chip stays while it has the focus.
function test_dashboard_v2_card_menu_texts_and_undo()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/page_grid.php');

	$grid = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_dash.js');
	$edit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_edit.js');
	$strings = pg_dashboard_v2_edit_strings();

	preg_match_all('/config\.strings\.([a-z_]+)/', $grid, $found);
	foreach (array_unique($found[1]) as $key) {
		pg_assert_true(isset($strings[$key]) || in_array($key, array('error', 'retry', 'loading', 'period', 'all', 'empty'), true), 'grid text ' . $key);
	}
	foreach (array('card_settings', 'edit', 'remove_card', 'card_menu', 'undo', 'removed') as $key) {
		pg_assert_true(isset($strings[$key]), 'menu text ' . $key);
	}

	pg_assert_contains('var list = el("div", "menu pg-menu-end");', $grid, 'rows are the menu\'s own children, so the arrow keys walk them');
	pg_assert_true(strpos($grid, 'el("li")') === false, 'no list item wraps a row');
	pg_assert_contains('drop: drop,', $edit, 'the menu reaches Remove');
	pg_assert_contains('save(true, null, back, null, id);', $edit, 'Remove saves at once and a failed save puts the card back');
	pg_assert_contains('}, 8000);', $edit, 'the chip stays eight seconds');
	pg_assert_contains('chip.contains(document.activeElement)', $edit, 'and longer while it has the focus');
	pg_assert_contains('undoClose();', $edit, 'entering edit mode drops a waiting Undo');
}

// Card settings opens on the card outside edit mode: one function draws
// the groups for the popover and for edit mode, and each choice in the
// popover saves the layout at once, as the period pill does.
function test_dashboard_v2_card_settings_on_card()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/page_grid.php');

	$grid = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_dash.js');
	$edit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_edit.js');
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/pg_dash.src.css');
	$strings = pg_dashboard_v2_edit_strings();

	pg_assert_contains('run: run("settings")', $grid, 'the menu\'s Card settings goes to pgDash.edit.settings');
	pg_assert_contains('settingsGroups(item, panel, false);', $edit, 'edit mode draws the shared groups, width in its tool row');
	pg_assert_contains('settingsGroups(item, groups, true, function () {', $edit, 'the popover draws the same groups with Width');
	pg_assert_contains('save(true, null, null, function () {', $edit, 'a popover choice saves at once and the foot says Saved');
	pg_assert_contains('item.box.setAttribute("data-width", item.entry.w);', $edit, 'Width reflows the grid at once');
	pg_assert_contains('popClose(true);', $edit, 'entering edit mode closes the popover');
	pg_assert_contains('.pg-dash-pop.pg-dash-pop-sheet', $css, 'a phone gets the sheet');
	pg_assert_contains('width: 19.5rem;', $css, 'the popover is 312 px wide');
	foreach (array('close', 'done', 'saved', 'width', 'narrow', 'medium', 'full') as $key) {
		pg_assert_true(isset($strings[$key]), 'popover text ' . $key);
	}
}
