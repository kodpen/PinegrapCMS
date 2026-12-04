<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * pg_screen_toolbar(): the toolbar under a panel screen's heading, drawn from
 * its slots in the order of a phone's two rows (head: primary, search field,
 * overflow; tools: secondary, a grow of controls, the rest of the search
 * slot, view; a grow of words last), each part naming its slot's place on a
 * wide screen, nothing at all when no slot is filled, and every label and
 * attribute it builds itself escaped.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_screen_toolbar_empty_slots_draw_nothing()
{
	pg_assert_same('', pg_screen_toolbar(array()), 'no slots');
	pg_assert_same('', pg_screen_toolbar(array('primary' => '', 'secondary' => array(), 'grow' => '', 'search' => null, 'view' => array('', null), 'overflow' => '')), 'empty slots');
	pg_assert_same('', pg_screen_toolbar(array('primary' => array('label' => '')), array('label' => 'x')), 'button without a label');
}

function test_screen_toolbar_is_the_button_bar_component()
{
	$html = pg_screen_toolbar(array('primary' => '<a class="btn" href="a.php">A</a>'));
	pg_assert_contains('<nav id="button_bar" class="pg-toolbar pg-toolbar-rows"', $html, 'nav#button_bar.pg-toolbar in rows');
	pg_assert_contains('aria-label="', $html, 'named landmark');
	pg_assert_contains('<a class="btn" href="a.php">A</a>', $html, 'markup slot kept as given');
	pg_assert_same(1, substr_count($html, '</nav>'), 'one bar');
}

function test_screen_toolbar_slot_order()
{
	// Passed in reverse; drawn in the order of a phone's rows.
	$html = pg_screen_toolbar(array(
		'overflow'  => '<i data-bs-toggle="menu">overflow</i>',
		'view'      => '<i>view</i>',
		'search'    => array('<i>sort</i>', '<label class="pg-toolbar-search">field</label>'),
		'grow'      => '<i>grow</i>',
		'secondary' => '<i>secondary</i>',
		'primary'   => '<i>primary</i>',
	));

	pg_assert_contains(
		'<div class="pg-toolbar-head">'
		. '<div class="pg-toolbar-part pg-toolbar-at-1"><i>primary</i></div>'
		. '<div class="pg-toolbar-part pg-toolbar-at-4"><label class="pg-toolbar-search">field</label></div>'
		. '<div class="pg-toolbar-part pg-toolbar-at-7"><i data-bs-toggle="menu">overflow</i></div>'
		. '</div>'
		. '<div class="pg-toolbar-tools">'
		. '<div class="pg-toolbar-part pg-toolbar-at-2"><i>secondary</i></div>'
		. '<div class="pg-toolbar-part pg-toolbar-at-5"><i>sort</i></div>'
		. '<div class="pg-toolbar-part pg-toolbar-at-6"><i>view</i></div>'
		. '</div>'
		. '<div class="pg-toolbar-grow"><i>grow</i></div></nav>',
		$html,
		'head row, tools row, then the fact'
	);
}

function test_screen_toolbar_grow_of_controls_is_a_tool()
{
	foreach (array('<select name="a"></select>', '<form><input name="q"></form>', '<div class="pg-seg">x</div>', '<button type="button">Next</button>') as $grow) {
		$html = pg_screen_toolbar(array('primary' => '<i>p</i>', 'grow' => $grow, 'search' => '<i>sort</i>'));
		pg_assert_contains('<div class="pg-toolbar-tools"><div class="pg-toolbar-grow">' . $grow . '</div><div class="pg-toolbar-part pg-toolbar-at-5"><i>sort</i></div></div></nav>', $html, $grow . ': in the tools row, before the search slot\'s tools');
	}

	$html = pg_screen_toolbar(array('grow' => '<span>12 items, <a href="x.php">see all</a></span>'));
	pg_assert_contains('<nav id="button_bar" class="pg-toolbar pg-toolbar-rows" aria-label="Button Bar"><div class="pg-toolbar-grow"><span>', $html, 'a fact keeps its own line');
}

function test_screen_toolbar_overflow_buttons_end_the_tools_row()
{
	$menu = '<div class="pg-menu-wrap"><button type="button" data-bs-toggle="menu">More</button><ul class="menu"></ul></div>';
	$html = pg_screen_toolbar(array(
		'primary'  => '<i>p</i>',
		'view'     => '<i>view</i>',
		'overflow' => array($menu, '<a href="export.php">Export</a>'),
	));

	pg_assert_contains('<div class="pg-toolbar-part pg-toolbar-at-7">' . $menu . '</div></div>', $html, 'the menu ends the head row');
	pg_assert_contains('<div class="pg-toolbar-part pg-toolbar-at-6"><i>view</i></div><div class="pg-toolbar-part pg-toolbar-at-7"><a href="export.php">Export</a></div></div>', $html, 'a plain button ends the tools row');
}

function test_screen_toolbar_tools_beside_a_lone_overflow_menu()
{
	$menu = '<div class="pg-menu-wrap"><button type="button" data-bs-toggle="menu">More</button><ul class="menu"></ul></div>';
	$html = pg_screen_toolbar(array('secondary' => '<i>print</i>', 'overflow' => $menu));

	pg_assert_contains('<div class="pg-toolbar-head"><div class="pg-toolbar-tools"><div class="pg-toolbar-part pg-toolbar-at-2"><i>print</i></div></div><div class="pg-toolbar-part pg-toolbar-at-7">' . $menu . '</div></div>', $html, 'one row: the tools, then the menu');
}

function test_screen_toolbar_empty_rows_are_not_drawn()
{
	$html = pg_screen_toolbar(array('primary' => '<i>p</i>'));
	pg_assert_false(strpos($html, 'pg-toolbar-tools') !== false, 'no tools row without tools');

	$html = pg_screen_toolbar(array('view' => '<i>v</i>'));
	pg_assert_false(strpos($html, 'pg-toolbar-head') !== false, 'no head row without a head');
}

function test_screen_toolbar_right_cluster_gets_a_spacer()
{
	// A search with nothing before it still sits at the right end: the empty
	// grow comes last in the markup and takes its place on a wide screen.
	$html = pg_screen_toolbar(array('search' => '<i>search</i>'));
	pg_assert_contains('<div class="pg-toolbar-part pg-toolbar-at-5"><i>search</i></div></div><div class="pg-toolbar-grow"></div></nav>', $html, 'spacer after the rows');

	$html = pg_screen_toolbar(array('primary' => '<i>p</i>'));
	pg_assert_false(strpos($html, 'pg-toolbar-grow') !== false, 'no spacer without a right cluster');
}

function test_screen_toolbar_button_recipes()
{
	$html = pg_screen_toolbar(array(
		'primary'   => array('label' => 'New', 'url' => 'add.php', 'icon' => 'bi-plus-lg'),
		'secondary' => array(
			array('label' => 'Import', 'url' => 'import.php'),
			'<a class="btn" href="x.php">X</a>',
		),
	));

	pg_assert_contains('<a class="pg-button pg-button-fill" href="add.php"><i class="bi bi-plus-lg" aria-hidden="true"></i>New</a>', $html, 'primary recipe');
	pg_assert_contains('<a class="pg-button pg-button-ghost" href="import.php">Import</a><a class="btn" href="x.php">X</a>', $html, 'secondary recipe, list order kept');
}

function test_screen_toolbar_escaping()
{
	$html = pg_screen_toolbar(
		array('secondary' => array('label' => '<b>"A&B"</b>', 'url' => 'x.php?a=1&b="2"', 'icon' => 'bi-x" onclick="y', 'id' => 'i"d')),
		array('label' => 'Bar "1" <x>', 'class' => 'mb-0" onclick="z', 'id' => 'ignored')
	);

	pg_assert_contains('&lt;b&gt;&quot;A&amp;B&quot;&lt;/b&gt;', $html, 'label escaped');
	pg_assert_contains('href="x.php?a=1&amp;b=&quot;2&quot;"', $html, 'url escaped');
	pg_assert_contains('bi-x&quot; onclick=&quot;y', $html, 'icon escaped');
	pg_assert_contains('id="i&quot;d"', $html, 'button id escaped');
	pg_assert_contains('aria-label="Bar &quot;1&quot; &lt;x&gt;"', $html, 'bar label escaped');
	pg_assert_contains('class="pg-toolbar pg-toolbar-rows mb-0&quot; onclick=&quot;z"', $html, 'extra class escaped');
	pg_assert_false(strpos($html, 'onclick="') !== false, 'no attribute injected');
	pg_assert_same(1, substr_count($html, 'id="button_bar"'), 'the bar keeps its id');
}
