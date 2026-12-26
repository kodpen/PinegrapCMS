<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Data system widget (includes/fn/widgets_data_view.php): who
 * a view is read for and who sees its staff line, which page the cache may
 * keep, where the view is placed in the layout, and the places the kind is
 * registered in.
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

function test_data_view_widget_viewer()
{
	$visit = array('preview' => false, 'signed_in' => true, 'id' => 7, 'role' => 3);
	pg_assert_same(array('user_id' => 7, 'staff' => false), pg_data_view_widget_viewer($visit, 0, true), 'a signed-in member reads as themselves, no staff line');
	pg_assert_same(array('user_id' => 7, 'staff' => true), pg_data_view_widget_viewer(array('role' => 2) + $visit, 0, true), 'a Manager sees the staff line');
	pg_assert_same(array('user_id' => 7, 'staff' => true), pg_data_view_widget_viewer(array('role' => 1) + $visit, 0, true), 'a Designer too');
	pg_assert_same(array('user_id' => 7, 'staff' => false), pg_data_view_widget_viewer(array('role' => 2) + $visit, 0, false), 'not in a background render');
	pg_assert_same(array('user_id' => 0, 'staff' => false), pg_data_view_widget_viewer(array('preview' => false, 'signed_in' => false, 'id' => 0, 'role' => null), 0, false), 'a signed-out visitor');
	pg_assert_same(array('user_id' => 0, 'staff' => true), pg_data_view_widget_viewer(array('preview' => true, 'signed_in' => false, 'id' => 0), 9, false), 'a Preview as signed out reads as nobody, with the staff line');
	pg_assert_same(array('user_id' => 9, 'staff' => true), pg_data_view_widget_viewer(array('preview' => true, 'signed_in' => true, 'id' => 0), 9, false), 'a Preview as signed in reads as its operator');
	pg_assert_same(array('user_id' => 0, 'staff' => false), pg_data_view_widget_viewer(null, 5, true), 'no viewer');
}

function test_data_view_widget_personal()
{
	$table = function ($view) {
		return array('id' => 3, 'site_view' => $view, 'site_add' => 0, 'site_update' => 0, 'site_delete' => 0, 'site_rules' => null);
	};
	pg_assert_false(pg_data_view_widget_personal($table(PG_DATA_SITE_EVERYONE), 7), 'a view open to everyone stays cacheable');
	pg_assert_true(pg_data_view_widget_personal($table(PG_DATA_SITE_MEMBERS), 7), 'a members view read by a member is personal');
	pg_assert_true(pg_data_view_widget_personal($table(PG_DATA_SITE_NAMED), 7), 'a named view read by a member is personal');
	pg_assert_false(pg_data_view_widget_personal($table(PG_DATA_SITE_MEMBERS), 0), 'an anonymous visitor\'s page stays cacheable');
	pg_assert_false(pg_data_view_widget_personal($table(PG_DATA_SITE_NOBODY), 7), 'a closed table');
	pg_assert_false(pg_data_view_widget_personal(null, 7), 'no table');
}

function test_data_view_widget_place()
{
	$tree = array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'h2', 'text' => 'Sales'), 'children' => array()),
		array('type' => 'semantic', 'props' => array('tag' => 'div', '_bindings' => array('section' => 'data_view')), 'children' => array(
			array('type' => 'semantic', 'props' => array('tag' => 'p', 'text' => 'old'), 'children' => array()),
		)),
	));
	pg_assert_true(pg_data_view_widget_mark($tree, '<!--m-->'), 'the bound part is found');
	pg_assert_same('<!--m-->', $tree['children'][1]['children'][0]['props']['html'], 'its children become the marker');
	pg_assert_same(1, count($tree['children'][1]['children']), 'and only the marker');
	$plain = array('type' => 'root', 'children' => array(array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array())));
	pg_assert_false(pg_data_view_widget_mark($plain, '<!--m-->'), 'no bound part');

	pg_assert_same('<h2>S</h2><div><svg/></div>', pg_data_view_widget_place('<h2>S</h2><div><!--m--></div>', '<!--m-->', '<svg/>'), 'the view in its part');
	pg_assert_same('<h2>S</h2><svg/>', pg_data_view_widget_place('<h2>S</h2>', '<!--m-->', '<svg/>'), 'after the layout without a part');
	pg_assert_same('', pg_data_view_widget_place('<h2>S</h2><div><!--m--></div>', '<!--m-->', ''), 'a view that prints nothing prints no layout either');
	pg_assert_same('', pg_data_view_widget_place('<h2>S</h2>', '<!--m-->', "\n"), 'nor does a blank one');
}

function test_data_view_widget_renders_starter_layout()
{
	$tree = array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => 'pg-data-view-place', '_bindings' => array('section' => 'data_view')), 'children' => array()),
	));
	$html = _render_system_widget_data_view(json_encode($tree), 41, array('regionType' => 'data_view', 'show' => 'chart'));
	pg_assert_same('', $html, 'no table chosen: a visitor gets nothing');
}

function test_data_view_widget_registered()
{
	pg_assert_true(isset(pg_sw_type_labels()['data_view']), 'panel label');
	$designer = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
	pg_assert_contains('_render_system_widget_data_view(', $designer, 'dispatched by _expand_system_widgets()');
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("{ type: 'data_view'", $js, 'in SW_TYPES');
	pg_assert_contains("case 'data_view': {", $js, 'has a starter tree');
	pg_assert_contains("newType === 'data_view'", $js, 'has its defaults');
	pg_assert_contains('cart_link: 1, data_view: 1, login_region: 1,', $js, 'draws no Messages block');
	pg_assert_contains('_sdAppendDataView(doc, inner, sid, cached, _sysCfg);', $js, 'the canvas draws the view or its sample');
}

function test_data_view_money_cell_keeps_two_cents()
{
	pg_assert_same('1,200.50', pg_data_view_cell_text('money', 1200.5, 'en'), 'en money with one decimal digit gets its second');
	pg_assert_same('1.200,50', pg_data_view_cell_text('money', 1200.5, 'tr'), 'tr too');
	pg_assert_same('49', pg_data_view_cell_text('money', 49, 'en'), 'a whole amount stays whole');
	pg_assert_same('3.25', pg_data_view_cell_text('money', 3.25, 'en'), 'two digits stay');
	pg_assert_same('1,200.5', pg_data_view_cell_text('number', 1200.5, 'en'), 'a number keeps every digit as it is');
}

function test_data_view_cell_keeps_the_column_decimals()
{
	pg_assert_same('0.125', pg_data_view_cell_text('number', 0.125, 'en'), 'a number of three decimals keeps them');
	pg_assert_same('3,141592', pg_data_view_cell_text('number', 3.141592, 'tr'), 'six decimals, tr');
	pg_assert_same('0.3', pg_data_view_cell_text('number', 0.1 + 0.2, 'en'), 'no float noise');
	pg_assert_same('-250.5', pg_data_view_cell_text('formula', -250.5, 'en'), 'a negative formula figure');
	pg_assert_same('1.234', pg_data_view_cell_text('money', 1.234, 'en', 3), 'a money column of three decimals keeps them');
	pg_assert_same('1,000.500', pg_data_view_cell_text('money', 1000.5, 'en', 3), 'and pads to them');
	pg_assert_same('1.235', pg_data_view_cell_text('money', 1234.6, 'tr', 0), 'a money column of no decimals shows none');
	pg_assert_same('-9.90', pg_data_view_cell_text('money', -9.9, 'en'), 'a negative amount keeps two cents');
	pg_assert_same('1,000,000,000', pg_data_view_cell_text('money', 1000000000.0, 'en'), 'a large whole amount stays whole');
	pg_assert_same('', pg_data_view_cell_text('money', null, 'en'), 'an empty cell stays empty');

	$read = array(
		'data'    => array('title' => '', 'format' => 'en'),
		'name'    => 'T',
		'columns' => array('3' => array('name' => 'Price', 'type' => 'money', 'decimals' => 3)),
		'rows'    => array(array('cells' => array('3' => 1.5))),
		'cut'     => 0,
	);
	pg_assert_contains('>1.500</td>', pg_data_view_table_html($read), 'the table writes a money cell by its column decimals');
}

function test_data_view_widget_lists_the_tables_the_person_reads()
{
	$rows = array(
		array('id' => 4, 'name' => 'Owned', 'access' => 'owner'),
		array('id' => 5, 'name' => 'Edited', 'access' => 'edit'),
		array('id' => 6, 'name' => 'Read', 'access' => 'view'),
		array('id' => 7, 'name' => 'None', 'access' => ''),
		array('id' => 0, 'name' => 'Broken', 'access' => 'owner'),
	);
	pg_assert_same(array(4, 5, 6), array_keys(pg_data_view_widget_readable($rows)), 'every table the person reads, in order; none they do not');
	pg_assert_same(array(), pg_data_view_widget_readable(null), 'nothing');

	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_data_view.php');
	pg_assert_contains('pg_data_view_widget_read_tables($user)), 0, 200)', $src, 'the panel lists by the rule the canvas draws by');
	pg_assert_contains("'designing' => isset(\$read[\$table_id])", $src, 'the canvas draws only a table the person reads');

	$panel = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/designer.php');
	pg_assert_contains("if (\$pv_canvas) pg_data_view_widget_designer(\$user);", $panel, 'the canvas sets the person designing');
	pg_assert_contains("if (\$pv_canvas) pg_data_view_widget_designer(false);", $panel, 'and clears it');
	pg_assert_same(null, pg_data_view_widget_designer(), 'no one is designing outside that request');

	$designer = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
	pg_assert_contains("if (pg_data_view_widget_offers_visitor(\$cfg)) \$setups[(int)\$sid]['visitor'] = true;", $designer, 'the Preview\'s setups offer "Visitor" for a Data view of members or named people');
	pg_assert_false(pg_data_view_widget_offers_visitor(array('table' => 0)), 'not without a table');
}

function test_data_view_widget_canvas_asks_again()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains('canvas: true,', $js, 'the canvas asks as the person designing');
	pg_assert_contains("window.addEventListener('focus', function () {\n        if (Object.keys(_sdDataViewCache).length || Object.keys(_sdDataViewRowCache).length) _sdDataViewStale();", $js, 'asked again when the window gets the focus back, the designed rows too');
	pg_assert_contains("if (st.tables) _sdDataViewStale();", $js, 'and with the panel\'s table list');
	pg_assert_contains('!!s.visitor ||', $js, 'a Data view\'s visitor offer loads the bar');

	$bar = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer_previewas.js');
	pg_assert_contains('visitor: S.audience || dataVisitor()', $bar, '"Visitor" for a Data view of members or named people');
	pg_assert_true(strpos($bar, "_sdT('Case')") === false, 'the bar\'s case menu has a text of its own');
	pg_assert_same('Durum', pg_lang_map('tr')['Situation'] ?? null, 'whose Turkish is Durum');
}

// Only JSON prints no layout around its script element; the widget hands its id so the JSON can be written and found.
function test_data_view_widget_json_only()
{
	pg_assert_true(pg_data_view_widget_json_only(array('show' => 'json')));
	pg_assert_false(pg_data_view_widget_json_only(array('show' => 'table', 'json' => 1)), 'a table with the switch keeps its layout');
	pg_assert_false(pg_data_view_widget_json_only(null));

	$tree = array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'h2', 'cssClass' => 'pg-data-view-heading'), 'children' => array()),
		array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => 'pg-data-view-place', '_bindings' => array('section' => 'data_view')), 'children' => array()),
	));
	pg_assert_same('', _render_system_widget_data_view(json_encode($tree), 41, array('regionType' => 'data_view', 'show' => 'json')), 'nothing for a visitor when nothing is read');

	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_data_view.php');
	pg_assert_contains("'json'      => (int) \$widget_id,", $src, 'the widget alone hands its id to pg_data_view_html()');
	pg_assert_contains("'canvas'    => \$designer !== null,", $src, 'only the canvas (designer set), never the Preview, marks the Only JSON line');
}
