<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the gallery view of workflow tables
 * (includes/workspace/wtable_gallery.php): which column gives the cover, a
 * row as a card (its title and three value lines), the cards' grid, and the
 * gallery's address kept when a save goes back to it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calc.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtables.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_rows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_screen_grid.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_gallery.php');

// A table's columns by id, each with its options checked.
function ws_wtable_gallery_test_columns()
{
	$columns = array(
		'1' => array('Price', 'money', array('decimals' => 2, 'currency' => 'EUR')),
		'2' => array('Name', 'text', array()),
		'3' => array('Photo', 'link', array('kinds' => array('file'))),
		'4' => array('Customer', 'link', array('kinds' => array('contact'))),
		'5' => array('Anything', 'link', array()),
		'6' => array('Note', 'text', array()),
		'7' => array('Done', 'checkbox', array()),
	);
	$out = array();

	foreach ($columns as $id => $column) {
		$out[$id] = array('id' => (int) $id, 'name' => $column[0], 'type' => $column[1], 'options' => ws_wtable_column_options_check($column[1], $column[2])['value']);
	}

	return $out;
}

function ws_wtable_gallery_test_row($id, $position, $cells)
{
	return array('id' => $id, 'position' => $position, 'revision' => 4, 'cells' => $cells, 'formula_errors' => array());
}

function test_workspace_wtable_gallery_cover_column()
{
	$columns = ws_wtable_gallery_test_columns();

	pg_assert_same(array(3 => 'Photo', 5 => 'Anything'), ws_wtable_gallery_cover_columns($columns), 'record links that may hold a file');
	pg_assert_same(5, ws_wtable_gallery_column_id($columns, '5'));
	pg_assert_same(3, ws_wtable_gallery_column_id($columns, '4'), 'a link to contacts gives no picture: the first');
	pg_assert_same(3, ws_wtable_gallery_column_id($columns, array('x')));
	pg_assert_same(0, ws_wtable_gallery_column_id(array('2' => $columns['2']), 3), 'no such column');
}

function test_workspace_wtable_gallery_card()
{
	$columns = ws_wtable_gallery_test_columns();
	$row = ws_wtable_gallery_test_row(10, 1, array('1' => 1250, '2' => 'Blue chair', '3' => array('kind' => 'file', 'id' => 7), '7' => true));
	$card = ws_wtable_gallery_card($row, $columns, 3, array());

	pg_assert_same(10, $card['id']);
	pg_assert_same('#1', $card['number']);
	pg_assert_same('Blue chair', $card['title'], 'the first text cell');
	pg_assert_same(4, $card['revision']);
	pg_assert_same(array(
		array('label' => 'Price', 'text' => '12.50 EUR'),
		array('label' => 'Customer', 'text' => ''),
		array('label' => 'Anything', 'text' => ''),
	), $card['lines'], 'the first three columns but the title and the cover, empty ones too');
	pg_assert_same(7, ws_wtable_gallery_file_id($row, 3));
	pg_assert_same(0, ws_wtable_gallery_file_id(ws_wtable_gallery_test_row(11, 2, array('3' => array('kind' => 'contact', 'id' => 7))), 3), 'not a file');
	pg_assert_same(0, ws_wtable_gallery_file_id($row, 0), 'no cover column');

	$card = ws_wtable_gallery_card(ws_wtable_gallery_test_row(11, 2, array()), $columns, 0, array());
	pg_assert_same('Row 2', $card['title'], 'no text cell');
	pg_assert_same(array('Price', 'Photo', 'Customer'), array_column($card['lines'], 'label'), 'no cover column: the photo is a value; an empty title column gives no line');

	$card = ws_wtable_gallery_card(ws_wtable_gallery_test_row(12, 3, array('6' => 'Only a note')), $columns, 3, array());
	pg_assert_same('Only a note', $card['title'], 'the first filled text cell');
	pg_assert_same(array('Price', 'Name', 'Customer'), array_column($card['lines'], 'label'));
}

function test_workspace_wtable_gallery_html()
{
	$cards = array(
		array('id' => 10, 'number' => '#1', 'title' => 'Blue <chair>', 'revision' => 4, 'lines' => array(array('label' => 'Price', 'text' => '12.50 EUR'), array('label' => 'Note', 'text' => ''))),
		array('id' => 11, 'number' => '#2', 'title' => 'Row 2', 'revision' => 4, 'lines' => array()),
	);
	$html = ws_wtable_gallery_html($cards, array(10 => 'files/chair.jpg?x=1&y=2'), 'workspace_wtables.php?id=5&view=gallery&row=');

	pg_assert_same(2, substr_count($html, 'role="listitem"'));
	pg_assert_contains('href="workspace_wtables.php?id=5&amp;view=gallery&amp;row=10#ws-wt-row-form"', $html, 'a card opens its row in the drawer');
	pg_assert_contains('<img class="ws-cb-cover" src="files/chair.jpg?x=1&amp;y=2" alt="" loading="lazy" decoding="async">', $html);
	pg_assert_same(1, substr_count($html, '<img'), 'no picture, no cover');
	pg_assert_contains('Blue &lt;chair&gt;', $html);
	pg_assert_contains('<span class="fg-secondary">Price:</span> 12.50 EUR', $html);
	pg_assert_contains('<span class="fg-secondary">Note:</span> —', $html, 'an empty value as a dash');

	$html = ws_wtable_gallery_html($cards, array(), '');
	pg_assert_false(strpos($html, 'href='), 'a reader: no links');
	pg_assert_contains('<div class="ws-cb-card ws-cb-row ws-wt-gallery-card"', $html);
}

function test_workspace_wtable_gallery_back_qs()
{
	pg_assert_same('&view=gallery&by=3', ws_wtable_gallery_qs(3));
	pg_assert_same('&view=gallery', ws_wtable_gallery_qs(0));
	pg_assert_same('&view=gallery&by=3&from=100', ws_wtable_grid_back_qs('view=gallery&by=3&from=100&after=5&evil=1'), 'a save goes back to the gallery page');
	pg_assert_same('&sort=2&view=gallery&by=3', ws_wtable_grid_back_qs('sort=2&view=gallery&by=3'));
	pg_assert_same('&view=calendar&by=3&month=2026-02', ws_wtable_grid_back_qs('view=calendar&by=3&month=2026-02&from=100'), 'the calendar keeps no page');
}
