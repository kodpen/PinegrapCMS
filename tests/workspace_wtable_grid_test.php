<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests: the grid of one Data table's screen
 * (includes/workspace/wtable_screen_grid.php): the width and alignment a
 * column's type gives its cells, the one-line cell with its whole text in
 * the title, the rows a long text takes in the row drawer, and the drawer
 * itself.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_screen_grid.php');

// Numbers, money, a plain date and a checkbox are narrow; text is wide;
// figures stand right; a date with its time takes a middle width.
function test_ws_wtable_grid_shape()
{
	pg_assert_same(array('width' => 'narrow', 'end' => true), ws_wtable_grid_shape('number'));
	pg_assert_same(array('width' => 'narrow', 'end' => true), ws_wtable_grid_shape('money'));
	pg_assert_same(array('width' => 'medium', 'end' => true), ws_wtable_grid_shape('formula'));
	pg_assert_same(array('width' => 'narrow', 'end' => false), ws_wtable_grid_shape('date'));
	pg_assert_same(array('width' => 'medium', 'end' => false), ws_wtable_grid_shape('date', array('time' => 1)));
	pg_assert_same(array('width' => 'narrow', 'end' => false), ws_wtable_grid_shape('checkbox'));
	pg_assert_same(array('width' => 'wide', 'end' => false), ws_wtable_grid_shape('text'));
	pg_assert_same(array('width' => 'wide', 'end' => false), ws_wtable_grid_shape('list'));

	foreach (array('status', 'person', 'row', 'link', '') as $type) {
		pg_assert_same(array('width' => 'medium', 'end' => false), ws_wtable_grid_shape($type), $type);
	}
}

// A cell is one line inside its width class; its whole text is the title,
// escaped; no title when there is no text.
function test_ws_wtable_grid_cell_html()
{
	pg_assert_same('<td class="ws-wt-c ws-wt-c-wide"><div class="ws-wt-cell" title="a &lt;b&gt;&#10;two">a &lt;b&gt; two</div></td>',
		ws_wtable_grid_cell_html(ws_wtable_grid_shape('text'), 'a &lt;b&gt; two', "a <b>\ntwo"));
	pg_assert_same('<td class="ws-wt-c ws-wt-c-narrow text-end"><div class="ws-wt-cell">12</div></td>',
		ws_wtable_grid_cell_html(ws_wtable_grid_shape('number'), '12', ''));
}

// The row drawer shows a long text whole: a line each, a long line
// wrapped at the drawer's width, two at least, a cap far above a note.
function test_ws_wtable_grid_text_rows()
{
	pg_assert_same(2, ws_wtable_grid_text_rows(''));
	pg_assert_same(2, ws_wtable_grid_text_rows('one'));
	pg_assert_same(3, ws_wtable_grid_text_rows("one\ntwo\r\nthree"));
	pg_assert_same(3, ws_wtable_grid_text_rows(str_repeat('a', 112) . 'b'));
	pg_assert_same(2, ws_wtable_grid_text_rows(str_repeat('ğ', 56)), 'letters, not bytes');
	pg_assert_same(30, ws_wtable_grid_text_rows(str_repeat("line\n", 80)));
}

// The page's notice stands behind the open drawer: the drawer that a refused
// save comes back to says why itself, above its fields.
function test_ws_wtable_grid_row_drawer_says_a_refusal()
{
	$drawer = array('action' => 'workspace_wtables.php', 'title' => 'Row 4', 'icon' => 'bi-pencil', 'form' => '<input name="x">', 'submit' => 'Save', 'delete' => '<button>Delete</button>');
	$html = ws_wtable_grid_row_drawer($drawer + array('refused' => 'Changed <meanwhile>'));

	pg_assert_contains('role="alert">Changed &lt;meanwhile&gt;</div><input name="x">', $html, 'the reason above the fields');
	pg_assert_same(false, strpos(ws_wtable_grid_row_drawer($drawer), 'role="alert"'), 'nothing refused, nothing said');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace_wtables.php');
	pg_assert_contains("'text'   => ws_wtable_screen_refusal_text(\$result),", $screen, 'the refusal is kept for the drawer');
	pg_assert_contains("'refused' => (string) (\$mine['text'] ?? ''),", $screen, 'and handed to it');
}

// The row drawer: the post goes through the screen's form, Delete at the
// left of an existing row, Save or Add at the right; no Cancel.
function test_ws_wtable_grid_row_drawer()
{
	$new = ws_wtable_grid_row_drawer(array('action' => 'workspace_wtables.php', 'title' => 'New row', 'icon' => 'bi-plus-lg', 'form' => '<input name="x">', 'submit' => 'Add', 'delete' => ''));
	pg_assert_contains('<dialog class="drawer drawer-end ws-wt-drawer" id="ws-wt-row-form" aria-labelledby="ws-wt-row-form-title" data-ws-wt-new="1">', $new);
	pg_assert_contains('<form method="post" action="workspace_wtables.php" class="d-contents disable_shortcut">', $new);
	pg_assert_contains('<input name="x">', $new);
	pg_assert_contains('<button type="submit" class="pg-button pg-button-fill pg-button-sm">Add</button>', $new);
	pg_assert_false(strpos($new, 'pg-button-danger') !== false);
	pg_assert_false((bool) preg_match('/btn btn-|Cancel/', $new));

	$edit = ws_wtable_grid_row_drawer(array('action' => 'workspace_wtables.php', 'title' => 'Row 4', 'icon' => 'bi-pencil', 'form' => '', 'submit' => 'Save', 'delete' => '<button class="pg-button pg-button-danger">Delete</button>'));
	pg_assert_false(strpos($edit, 'data-ws-wt-new') !== false);
	pg_assert_true(strpos($edit, 'pg-button-danger') < strpos($edit, 'type="submit"'), 'Delete at the left');
}

// A text, number, money, date, checkbox or status cell is changed in the
// grid; the others, and a text of more than one line, open the drawer.
function test_ws_wtable_grid_cell_editor()
{
	pg_assert_same('text', ws_wtable_grid_cell_editor(array('type' => 'text'), 'one line'));
	pg_assert_same('text', ws_wtable_grid_cell_editor(array('type' => 'text'), null));
	pg_assert_same('', ws_wtable_grid_cell_editor(array('type' => 'text'), "two\nlines"), 'one line would lose the break');
	pg_assert_same('number', ws_wtable_grid_cell_editor(array('type' => 'number')));
	pg_assert_same('money', ws_wtable_grid_cell_editor(array('type' => 'money')));
	pg_assert_same('date', ws_wtable_grid_cell_editor(array('type' => 'date', 'options' => array())));
	pg_assert_same('datetime', ws_wtable_grid_cell_editor(array('type' => 'date', 'options' => array('time' => true))));
	pg_assert_same('checkbox', ws_wtable_grid_cell_editor(array('type' => 'checkbox')));
	pg_assert_same('status', ws_wtable_grid_cell_editor(array('type' => 'status')));
	pg_assert_same('person', ws_wtable_grid_cell_editor(array('type' => 'person')), 'the people picker');
	pg_assert_same('link', ws_wtable_grid_cell_editor(array('type' => 'link')), 'the record search');

	foreach (array('formula', 'lookup', 'rollup', 'row', 'list', '') as $type) {
		pg_assert_same('', ws_wtable_grid_cell_editor(array('type' => $type)), $type);
	}
}

// The grid's change is the one cell, read as the row drawer reads its
// field, on the row's revision; a column the grid does not change has none.
function test_ws_wtable_grid_cell_change()
{
	pg_assert_same(array('cells' => array('7' => '2026-11-20 14:30'), 'revision' => 3),
		ws_wtable_grid_cell_change(7, array('type' => 'date', 'options' => array('time' => true)), '2026-11-20T14:30', '3'));
	pg_assert_same(array('cells' => array('7' => '2026-11-20 14:30'), 'revision' => 3),
		ws_wtable_grid_cell_change('7', array('type' => 'date', 'options' => array('time' => true)), '2026-11-20T14:30', 3));
	pg_assert_same(array('cells' => array('2' => true), 'revision' => 1), ws_wtable_grid_cell_change(2, array('type' => 'checkbox'), '1', 1));
	pg_assert_same(array('cells' => array('2' => false), 'revision' => 1), ws_wtable_grid_cell_change(2, array('type' => 'checkbox'), '0', 1));
	pg_assert_same(array('cells' => array('4' => null), 'revision' => 5), ws_wtable_grid_cell_change(4, array('type' => 'text'), '  ', 5), 'emptied');
	pg_assert_same(array('cells' => array('4' => 'ab'), 'revision' => 5), ws_wtable_grid_cell_change(4, array('type' => 'text'), ' ab ', 5));
	pg_assert_same(array('cells' => array('5' => 's2'), 'revision' => 2), ws_wtable_grid_cell_change(5, array('type' => 'status'), 's2', 2));
	pg_assert_same(array('cells' => array('6' => 'abc'), 'revision' => 2), ws_wtable_grid_cell_change(6, array('type' => 'number'), 'abc', 2), 'unread: the store refuses it');
	pg_assert_same(array('cells' => array('6' => null), 'revision' => 0), ws_wtable_grid_cell_change(6, array('type' => 'text'), array('x'), array()), 'no scalar');
	pg_assert_same(null, ws_wtable_grid_cell_change(8, array('type' => 'formula'), '1', 1));
	pg_assert_same(array('cells' => array('8' => 12), 'revision' => 1), ws_wtable_grid_cell_change(8, array('type' => 'person'), '12', 1));
	pg_assert_same(array('cells' => array('8' => null), 'revision' => 1), ws_wtable_grid_cell_change(8, array('type' => 'person'), '', 1), 'taken off');
	pg_assert_same(array('cells' => array('9' => array('kind' => 'contact', 'id' => 12)), 'revision' => 2), ws_wtable_grid_cell_change(9, array('type' => 'link', 'options' => array()), 'contact:12', 2));
	pg_assert_same(array('cells' => array('9' => 'contact'), 'revision' => 2), ws_wtable_grid_cell_change(9, array('type' => 'link', 'options' => array()), 'contact', 2), 'unread: the store refuses it');
	pg_assert_same(null, ws_wtable_grid_cell_change(8, array('type' => 'list'), 'a', 1));

	// Money to minor units, rounded, as the drawer reads it.
	$money = array('type' => 'money', 'options' => array('decimals' => 2));
	pg_assert_same(ws_wtable_screen_cell_from_form($money, '12.345'), ws_wtable_grid_cell_change(9, $money, '12.345', 1)['cells']['9']);
}

// Two people on one row: what a person changed since the form was drawn is
// laid over the row as it is now; a cell both changed is named, and one
// both gave the same value is neither.
function test_ws_wtable_grid_cells_onto()
{
	$columns = array(
		'5' => array('type' => 'text', 'options' => array()),
		'6' => array('type' => 'number', 'options' => array()),
		'7' => array('type' => 'number', 'options' => array()),
		'9' => array('type' => 'checkbox', 'options' => array()),
		'10' => array('type' => 'formula', 'options' => array()),
	);
	$was = array('5' => "Oak\r\nRovers", '6' => '', '7' => '', '9' => '');
	$typed = array('5' => "Oak\nRovers", '6' => '', '7' => '2', '9' => '0');

	$pick = function ($stored) use ($columns, $was, $typed) {
		return ws_wtable_grid_cells_onto($columns, $stored, $was, $typed);
	};

	pg_assert_same(array('changed' => array('7'), 'cells' => array('7' => 2.0), 'clash' => array()),
		ws_wtable_grid_cells_onto($columns, array('5' => "Oak\nRovers", '6' => 0), $was, $typed), 'the other goal stays 0');
	pg_assert_same(array('changed' => array('7'), 'cells' => array(), 'clash' => array('7')), $pick(array('7' => 0)), 'both changed it');
	pg_assert_same(array('changed' => array('7'), 'cells' => array(), 'clash' => array()), $pick(array('7' => 2)), 'both typed the same');
	pg_assert_same(array('changed' => array('9'), 'cells' => array('9' => true), 'clash' => array()),
		ws_wtable_grid_cells_onto($columns, array('6' => 1), array('9' => ''), array('9' => '1')), 'a box alone');
	pg_assert_same(array('changed' => array('6'), 'cells' => array('6' => null), 'clash' => array()),
		ws_wtable_grid_cells_onto($columns, array('6' => 0), array('6' => '0'), array('6' => '')), 'emptied');

	// A cell whose earlier value the form did not say is never written over.
	pg_assert_same(array('changed' => array('6'), 'cells' => array(), 'clash' => array('6')),
		ws_wtable_grid_cells_onto($columns, array('6' => 3), array(), array('6' => '1')));
	pg_assert_same(array('changed' => array(), 'cells' => array(), 'clash' => array()),
		ws_wtable_grid_cells_onto($columns, array('6' => 3), array('6' => array('x')), array('6' => array('y'))), 'no text');
}

// A refused cell is told in the store's words: its own code, else the
// refusal as a whole.
function test_ws_wtable_grid_cell_refusal_text()
{
	pg_assert_same(ws_wtable_screen_error_text('not_a_number'), ws_wtable_grid_cell_refusal_text(array('error' => 'cells_invalid', 'errors' => array('6' => 'not_a_number')), 6));
	pg_assert_same(ws_wtable_screen_error_text('changed_meanwhile'), ws_wtable_grid_cell_refusal_text(array('error' => 'changed_meanwhile'), 6));
	pg_assert_same(ws_wtable_screen_error_text('cells_invalid'), ws_wtable_grid_cell_refusal_text(array('error' => 'cells_invalid', 'errors' => array('9' => 'not_a_number')), 6), 'another cell');
}

// A writer's cells carry their column, and the cells the grid changes
// their field and opening value; a reader's carry nothing to edit.
function test_ws_wtable_grid_row_cells()
{
	$columns = array(
		'1' => array('type' => 'text', 'name' => 'Name', 'options' => array()),
		'2' => array('type' => 'status', 'name' => 'Stage', 'options' => array('choices' => array(array('key' => 's1', 'label' => 'Open', 'color' => '#123456')))),
		'3' => array('type' => 'formula', 'name' => 'Sum', 'options' => array()),
		'4' => array('type' => 'date', 'name' => 'Due', 'options' => array('time' => true)),
	);
	$shapes = array();

	foreach ($columns as $id => $column) {
		$shapes[$id] = ws_wtable_grid_shape($column['type'], $column['options']);
	}

	$row = array('cells' => array('1' => 'a "b"', '2' => 's1', '3' => null, '4' => '2026-11-20 14:30'), 'formula_errors' => array('3' => 'div_zero'));
	$cells = ws_wtable_grid_row_cells($columns, $shapes, $row, array(), true);

	pg_assert_same(array(1, 2, 3, 4), array_keys($cells));
	pg_assert_contains(' data-ws-wt-col="1" tabindex="-1" data-ws-wt-edit="text" data-ws-wt-value="a &quot;b&quot;">', $cells['1']);
	pg_assert_contains('data-ws-wt-edit="status" data-ws-wt-value="s1"', $cells['2']);
	pg_assert_contains('style="background: #123456; color: #fff;">Open</span>', $cells['2']);
	pg_assert_contains(' data-ws-wt-col="3" tabindex="-1">', $cells['3']);
	pg_assert_false(strpos($cells['3'], 'data-ws-wt-edit') !== false, 'a formula opens the drawer');
	pg_assert_contains('#DIV_ZERO', $cells['3']);
	pg_assert_contains('data-ws-wt-edit="datetime" data-ws-wt-value="2026-11-20T14:30"', $cells['4']);

	$read = ws_wtable_grid_row_cells($columns, $shapes, $row, array(), false);
	pg_assert_false(strpos(implode('', $read), 'data-ws-wt-') !== false, 'a reader changes nothing');
	pg_assert_same('<td class="ws-wt-c ws-wt-c-wide"><div class="ws-wt-cell" title="a &quot;b&quot;">a &quot;b&quot;</div></td>', $read['1']);
}

// The script's settings: the columns the grid changes, a money column's
// currency, a status column's choices, a record link's kinds the reader
// may search, and the team for a person column; nothing of the others.
function test_ws_wtable_grid_script_config()
{
	$types = array(
		'contact' => array('label' => 'Contact', 'record' => true),
		'product' => array('label' => 'Product', 'record' => true),
	);
	$team = array(
		array('id' => 5, 'name' => 'Ayşe', 'username' => 'ayse', 'title' => 'Sales'),
		array('id' => 9, 'name' => 'Can', 'username' => 'can', 'title' => ''),
	);
	$config = ws_wtable_grid_script_config('workspace_wtables.php', 4, 'tok', array(
		'1' => array('type' => 'money', 'name' => 'Price', 'options' => array('currency' => 'EUR')),
		'2' => array('type' => 'status', 'name' => 'Stage', 'options' => array('choices' => array(array('key' => 's1', 'label' => 'Open', 'color' => 'red')))),
		'3' => array('type' => 'person', 'name' => 'Owner', 'options' => array()),
		'4' => array('type' => 'link', 'name' => 'Customer', 'options' => array('kinds' => array('contact', 'order'))),
		'5' => array('type' => 'formula', 'name' => 'Sum', 'options' => array()),
	), $types, $team);

	pg_assert_same(4, $config['table']);
	pg_assert_same('tok', $config['token']);
	pg_assert_same(array(
		'1' => array('name' => 'Price', 'currency' => 'EUR'),
		'2' => array('name' => 'Stage', 'choices' => array(array('key' => 's1', 'label' => 'Open'))),
		'3' => array('name' => 'Owner'),
		'4' => array('name' => 'Customer', 'kinds' => array(array('key' => 'contact', 'label' => 'Contact'))),
	), $config['columns']);
	pg_assert_same(array(array('id' => 5, 'name' => 'Ayşe', 'detail' => 'Sales'), array('id' => 9, 'name' => 'Can', 'detail' => '')), $config['people']);
	pg_assert_same(array('none', 'saving', 'saved', 'error', 'keys', 'date', 'search', 'searching', 'nothing', 'remove', 'kind', 'pick_keys'), array_keys($config['texts']));
	pg_assert_same('Write a date.', $config['texts']['date']);

	// No person column: the team is not printed.
	pg_assert_same(array(), ws_wtable_grid_script_config('u', 4, 't', array('1' => array('type' => 'text', 'name' => 'A', 'options' => array())), $types, $team)['people']);
}

// The kinds a record link's picker searches: the column's own, in its
// order, among those the reader may tag; every kind the reader may tag
// when the column names none.
function test_ws_wtable_pick_kinds()
{
	$types = array(
		'order'   => array('label' => 'Order', 'record' => true),
		'contact' => array('label' => 'Contact', 'record' => true),
		'channel' => array('label' => 'Channel', 'record' => false),
	);

	pg_assert_same(array(array('key' => 'contact', 'label' => 'Contact'), array('key' => 'order', 'label' => 'Order')),
		ws_wtable_pick_kinds(array('type' => 'link', 'options' => array('kinds' => array('contact', 'invoice', 'order'))), $types));
	pg_assert_same(array(array('key' => 'order', 'label' => 'Order'), array('key' => 'contact', 'label' => 'Contact')),
		ws_wtable_pick_kinds(array('type' => 'link', 'options' => array()), $types), 'every record kind');
	pg_assert_same(array(), ws_wtable_pick_kinds(array('type' => 'link', 'options' => array('kinds' => array('channel'))), $types), 'not a record');
	pg_assert_same(array(), ws_wtable_pick_kinds(array('type' => 'text', 'options' => array()), $types), 'not a link');
}

// The search's rows as the picker draws them: the value a cell takes, the
// name, the detail; anything with no kind or id is left out.
function test_ws_wtable_pick_rows()
{
	pg_assert_same(array(
		array('value' => 'contact:12', 'kind' => 'contact', 'id' => 12, 'label' => 'Ayşe Kaya', 'detail' => 'ACME'),
		array('value' => 'order:7', 'kind' => 'order', 'id' => 7, 'label' => 'Order #7', 'detail' => ''),
	), ws_wtable_pick_rows(array(
		array('type' => 'contact', 'id' => '12', 'label' => 'Ayşe Kaya', 'meta' => 'ACME'),
		array('type' => 'order', 'id' => 7, 'label' => 'Order #7'),
		array('type' => '', 'id' => 3, 'label' => 'x'),
		array('type' => 'product', 'id' => 0, 'label' => 'y'),
		'junk',
	)));
}

// A column's head menu: the sorts and Filter for every reader, the
// current sort marked; Rename, Change type, the moves a place allows and
// Delete for a writer, the moves and Delete posted back to the rows.
function test_ws_wtable_grid_column_menu_items()
{
	$sort = array('asc' => 'u?a', 'desc' => 'u?d', 'now' => 'desc');
	$reader = ws_wtable_grid_column_menu_items(7, 1, 3, $sort, true, false, true);
	pg_assert_same(array('Sort ascending', 'Sort descending', 'Filter by this column'), array_column($reader, 'label'));
	pg_assert_same('u?a', $reader[0]['href']);
	pg_assert_true(empty($reader[0]['current']));
	pg_assert_true(!empty($reader[1]['current']));
	pg_assert_true(strpos($reader[2]['attrs'], 'data-ws-wt-filter-col="7"') !== false);

	$first = ws_wtable_grid_column_menu_items(7, 1, 3, $sort, true, true, true);
	pg_assert_same(array('Sort ascending', 'Sort descending', 'Filter by this column', 'Rename', 'Change type', 'Move right', 'Delete'), array_values(array_filter(array_column($first, 'label'))));
	$by = array_column(array_filter($first, function ($item) { return isset($item['label']); }), null, 'label');
	pg_assert_same(array('column' => 7, 'position' => 2, 'target' => 'rows'), $by['Move right']['data']);
	pg_assert_same('column_move', $by['Move right']['action']);
	pg_assert_same('column_delete', $by['Delete']['action']);
	pg_assert_true(!empty($by['Delete']['danger']));
	pg_assert_true(strpos($by['Rename']['attrs'], 'data-ws-wt-goto="ws-wt-col-7"') !== false);
	pg_assert_true(strpos($by['Change type']['attrs'], 'data-ws-wt-focus="ws_wt_col_7_to"') !== false);

	$last = array_column(ws_wtable_grid_column_menu_items(7, 3, 3, null, false, true, false), 'label');
	pg_assert_same(array('Rename', 'Move left', 'Delete'), array_values(array_filter($last)), 'no sort, no filter, no type change, last');

	pg_assert_same(array(), ws_wtable_grid_column_menu_items(7, 1, 1, null, false, false, false), 'a lookup to a reader');
}

// A row's menu: Move up and Move down while the table's order is shown and
// the row is not at that end, then its Delete with the confirm it had.
function test_ws_wtable_grid_row_menu_items()
{
	$row = array('id' => 5, 'position' => 1, 'revision' => 3);
	$labels = function ($items) { return array_values(array_filter(array_column($items, 'label'))); };
	pg_assert_same(array('Move down', 'Delete'), $labels(ws_wtable_grid_row_menu_items($row, 4, true, 'Sure?')));
	pg_assert_same(array('Move up', 'Move down', 'Delete'), $labels(ws_wtable_grid_row_menu_items(array('position' => 2) + $row, 4, true, 'Sure?')));
	pg_assert_same(array('Move up', 'Delete'), $labels(ws_wtable_grid_row_menu_items(array('position' => 4) + $row, 4, true, 'Sure?')));
	pg_assert_same(array('Delete'), $labels(ws_wtable_grid_row_menu_items(array('position' => 2) + $row, 4, false, 'Sure?')), 'sorted or filtered');

	$items = array_column(array_filter(ws_wtable_grid_row_menu_items(array('position' => 2) + $row, 4, true, 'Sure?'), function ($item) { return isset($item['label']); }), null, 'label');
	pg_assert_same(array('row' => 5, 'position' => 1), $items['Move up']['data']);
	pg_assert_same('row_move', $items['Move up']['action']);
	pg_assert_same(array('row' => 5, 'revision' => 3), $items['Delete']['data']);
	pg_assert_same('Sure?', $items['Delete']['confirm']);
}

// A grid menu: its toggle placed fixed on the page so the grid's box does
// not cut it, the entries under it; nothing without an entry.
function test_ws_wtable_grid_menu()
{
	$html = ws_wtable_grid_menu('ws-wt-col-button', 'Name', 'Name<i></i>', array(array('label' => 'Rename', 'icon' => 'bi-pencil', 'attrs' => 'data-x="1"')));
	pg_assert_true(strpos($html, 'data-bs-toggle="menu" data-bs-strategy="fixed"') !== false);
	pg_assert_true(strpos($html, 'class="ws-wt-col-button"') !== false);
	pg_assert_true(strpos($html, 'Rename</button></li></ul>') !== false);
	pg_assert_same('', ws_wtable_grid_menu('x', 'Name', 'Name', array(array('divider' => true))));
}

// What a row's save or delete, or a column's move or delete from its head,
// comes back to: the page of rows and the query it was posted from, read
// again from what the page sent, anything else dropped.
function test_ws_wtable_grid_back_qs()
{
	pg_assert_same('', ws_wtable_grid_back_qs(''));
	pg_assert_same('', ws_wtable_grid_back_qs(array('after' => '5')));
	pg_assert_same('&after=100&after_id=230', ws_wtable_grid_back_qs('after=100&after_id=230&evil=1'));
	pg_assert_same('&after=100', ws_wtable_grid_back_qs('after=100&from=200'));
	pg_assert_same('&sort=3&dir=desc&from=100', ws_wtable_grid_back_qs('sort=3&dir=desc&from=100&after=50'));
	pg_assert_same('&' . http_build_query(array('q' => array(array('c' => '2', 'o' => 'eq', 'v' => 'Open')), 'totals' => 'all')),
		ws_wtable_grid_back_qs(http_build_query(array('q' => array(array('c' => '2', 'o' => 'eq', 'v' => 'Open')), 'totals' => 'all', 'id' => '9'))));
	pg_assert_same('&sort=3', ws_wtable_grid_back_qs('sort=3&from=-4'));
}

// The totals lines: the word at the left edge in a cell of its own, the
// figures under their columns, a line with no figure anywhere left out, and
// no foot at all when no line has a figure.
function test_ws_wtable_grid_totals_foot()
{
	$names = array('sum' => 'Sum', 'avg' => 'Average', 'min' => 'Smallest', 'max' => 'Largest');
	$texts = array('7' => array('sum' => '9.700,00', 'avg' => '4.850,00', 'min' => '', 'max' => '8.200,00'));
	$foot = ws_wtable_grid_totals_foot(array(5, 7), $texts, $names, 2);

	pg_assert_true(strpos($foot, '<tfoot class="ws-wt-totals">') === 0);
	pg_assert_contains('<tr><th scope="row" class="ws-wt-total-name"><span>Sum</span></th><td></td><td class="text-end text-nowrap">9.700,00</td><td></td><td></td></tr>', $foot);
	pg_assert_contains('<span>Largest</span>', $foot);
	pg_assert_false(strpos($foot, 'Smallest') !== false, 'a line with no figure is not drawn');
	pg_assert_same(3, substr_count($foot, '<tr>'));

	pg_assert_same('', ws_wtable_grid_totals_foot(array(5), array('5' => array('sum' => '', 'avg' => '')), $names));
	pg_assert_contains('<span>A &amp; B</span>', ws_wtable_grid_totals_foot(array(5), array('5' => array('sum' => '1')), array('sum' => 'A & B')));
}

// A table of a money column, a number and their formula, with rows as read.
function ws_wtable_grid_test_totals_table()
{
	$columns = array(
		'1' => array('id' => 1, 'name' => 'Sold', 'type' => 'money', 'options' => array('decimals' => 2, 'currency' => '')),
		'2' => array('id' => 2, 'name' => 'Pieces', 'type' => 'number', 'options' => array('decimals' => 0)),
		'3' => array('id' => 3, 'name' => 'Note', 'type' => 'text', 'options' => array()),
	);
	$rows = array(
		array('id' => 11, 'cells' => array('1' => 1000, '2' => 1, '3' => 'open')),
		array('id' => 12, 'cells' => array('1' => 2000, '2' => 2, '3' => 'closed')),
		array('id' => 13, 'cells' => array('1' => 4000, '2' => 4, '3' => 'open')),
		array('id' => 14, 'cells' => array('1' => 8000, '2' => 8, '3' => 'closed')),
	);

	return array($columns, $rows);
}

// The totals lines of rows, as the page and the answer of a saved cell draw them.
function test_ws_wtable_grid_totals_html()
{
	list($columns, $rows) = ws_wtable_grid_test_totals_table();
	$html = ws_wtable_grid_totals_html($columns, $rows, true);

	pg_assert_contains(h(ws_wtable_query_total_text($columns['1'], 15000)), $html);
	pg_assert_contains('<td class="text-end text-nowrap">15</td><td></td><td></td><td></td></tr>', $html, 'a writer\'s two columns more');
	pg_assert_contains('<td class="text-end text-nowrap">15</td><td></td></tr>', ws_wtable_grid_totals_html($columns, $rows, false));
	pg_assert_same('', ws_wtable_grid_totals_html(array('3' => $columns['3']), $rows, true), 'no column is totalled');
	pg_assert_same('', ws_wtable_grid_totals_html($columns, array(), true), 'no row');
}

// The rows a cell's save says the grid shows: whole numbers above 0, each once, a page at most.
function test_ws_wtable_grid_shown_ids()
{
	pg_assert_same(array(11, 12), ws_wtable_grid_shown_ids('11,12,11'));
	pg_assert_same(array(7), ws_wtable_grid_shown_ids("0,-3,x,7,8' OR 1"));
	pg_assert_same(array(), ws_wtable_grid_shown_ids(''));
	pg_assert_same(array(), ws_wtable_grid_shown_ids(array('11')));
	pg_assert_same(100, count(ws_wtable_grid_shown_ids(implode(',', range(1, 300)))));
}

// "All matching rows" after a save: the rows the filter keeps, and a row
// the save took out of the filter for as long as the grid still shows it.
function test_ws_wtable_grid_total_rows()
{
	list($columns, $rows) = ws_wtable_grid_test_totals_table();
	$open = ws_wtable_query(array(array('column' => 3, 'op' => 'eq', 'value' => 'open')));

	pg_assert_same(array(11, 13), array_column(ws_wtable_grid_total_rows($columns, $rows, $open, array(11, 13)), 'id'));
	pg_assert_same(array(11, 12, 13), array_column(ws_wtable_grid_total_rows($columns, $rows, $open, array(11, 12)), 'id'), 'row 12 left the filter and is still shown');
	pg_assert_same(array(11, 12, 13, 14), array_column(ws_wtable_grid_total_rows($columns, $rows, null, array(11)), 'id'), 'no filter: every row');
	pg_assert_same(array(11, 12, 13, 14), array_column(ws_wtable_grid_total_rows($columns, $rows, ws_wtable_query(array(), 'all', 1, 'desc'), array(11)), 'id'), 'a sort alone keeps every row');
}

// The filter is read from the page's query as the page reads it.
function test_ws_wtable_grid_back_query()
{
	list($columns) = ws_wtable_grid_test_totals_table();
	$back = ws_wtable_grid_back_qs(http_build_query(array('q' => array(array('c' => '3', 'o' => 'eq', 'v' => 'open')), 'totals' => 'all')));
	parse_str(ltrim($back, '&'), $get);
	$query = ws_wtable_grid_back_query($columns, $get, array(), '');

	pg_assert_same(array(array('column' => 3, 'op' => 'eq', 'value' => 'open')), $query['where']);
	pg_assert_same(null, ws_wtable_grid_back_query($columns, array('sort' => '1'), array(), ''), 'a sort alone filters nothing');
	pg_assert_same(null, ws_wtable_grid_back_query($columns, array('q' => array(array('c' => '9', 'o' => 'eq', 'v' => 'x'))), array(), ''), 'a filter that does not fit the table');
}

// The page and the answer of a saved cell work the totals out in one place;
// the grid says which rows it shows only when it has a totals line.
function test_ws_wtable_grid_saved_cell_answers_totals()
{
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/workspace_wtables.php');
	$script = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_wtable_grid.js');
	$start = strpos($screen, "case 'row_cell':");
	$case = substr($screen, $start, strpos($screen, 'exit;', $start) - $start);

	pg_assert_contains("\$answer['totals'] = ws_wtable_grid_saved_totals(", $case);
	pg_assert_contains('$totals_foot = ws_wtable_grid_totals_html(', $screen);
	pg_assert_contains("body.append('shown', ", $script);
	pg_assert_contains("body.append('wt_back', config.back", $script);

	$config = ws_wtable_grid_script_config('/x.php', 3, 't', array(), array(), array(), 'sort=1&totals=all');
	pg_assert_same('sort=1&totals=all', $config['back']);
}
