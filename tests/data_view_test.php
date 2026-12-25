<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a Data table shown on a site page (includes/fn/data_view.php):
 * the description's check with its columns and filter, the site reader that
 * hands out only the columns the table opens and the description names, each
 * level of view, every case of the shared data-layer fixture written as SVG,
 * the HTML table, and the line staff see where a visitor sees nothing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/data_view.php');

function data_view_test_fixture()
{
	return json_decode((string) file_get_contents(dirname(__FILE__) . '/fixtures/canvas_data/layers.json'), true);
}

// A table open to everyone for viewing; 11 to 13 open to the site, 14 and 15 closed.
function data_view_test_table($changes = array())
{
	return array_merge(array(
		'id' => '7',
		'name' => 'Regions',
		'deleted_at' => '0',
		'site_view' => '3',
		'site_add' => '0',
		'site_update' => '0',
		'site_delete' => '0',
		'site_rules' => json_encode(array('columns' => array(11, 12, 13, 16))),
	), $changes);
}

function data_view_test_columns()
{
	return array(
		'11' => array('name' => 'Region', 'type' => 'text', 'options' => array()),
		'12' => array('name' => 'Revenue', 'type' => 'number', 'options' => array()),
		'13' => array('name' => 'Cost', 'type' => 'number', 'options' => array()),
		'14' => array('name' => 'Secret note', 'type' => 'text', 'options' => array()),
		'15' => array('name' => 'Owner', 'type' => 'person', 'options' => array()),
		'16' => array('name' => 'Opened', 'type' => 'date', 'options' => array()),
	);
}

function data_view_test_rows()
{
	return array(
		array('id' => 1, 'created_by' => 3, 'cells' => array('11' => 'North', '12' => 1200, '13' => 800, '14' => 'hidden-north', '15' => 3, '16' => '2026-12-01')),
		array('id' => 2, 'created_by' => 4, 'cells' => array('11' => 'South <b>&</b>', '12' => 900.5, '13' => 300, '14' => 'hidden-south', '15' => 4, '16' => '2026-12-17 09:30')),
		array('id' => 3, 'created_by' => 3, 'cells' => array('11' => 'East', '12' => 15250, '13' => 9000, '14' => 'hidden-east', '15' => 3, '16' => '')),
	);
}

// A reader over the rows above, the people named for viewing given.
function data_view_test_reader($people = array())
{
	return array(
		'people' => function ($table_id, $action) use ($people) {
			return ($action === 'view') ? $people : array();
		},
		'columns' => function ($table_id) {
			return data_view_test_columns();
		},
		'rows' => function ($table_id, $columns) {
			return data_view_test_rows();
		},
	);
}

function test_data_view_check_takes_the_layer_description_and_its_two_fields()
{
	$ok = pg_data_view_check(array('table' => 7, 'show' => 'table', 'columns' => array(11, '12', 13), 'where' => array(array('column' => 12, 'op' => 'gt', 'value' => 100))));

	pg_assert_true($ok['ok'], 'a table with its columns and a filter passes');
	pg_assert_same(array('11', '12', '13'), $ok['data']['columns'], 'column ids as text, in order');
	pg_assert_same('11', $ok['data']['label'], 'a table without a label takes its first column');
	pg_assert_same(1, count($ok['data']['where']));
	pg_assert_same(array('column' => 12, 'op' => 'gt', 'value' => '100'), $ok['data']['where'][0]);

	$chart = pg_data_view_check(array('table' => 7, 'label' => 11, 'values' => array(12)));
	pg_assert_true($chart['ok'], 'a chart as a layer describes it');
	pg_assert_same(array(), $chart['data']['columns']);
	pg_assert_same(array(), $chart['data']['where']);

	$bad = array(
		'data_table'        => array(null, 'x', array(1, 2), array('table' => 0, 'label' => 1, 'values' => array(2))),
		'data_columns'      => array(array('table' => 7, 'values' => array(12))),
		'data_view_columns' => array(
			array('table' => 7, 'show' => 'table', 'columns' => 'all'),
			array('table' => 7, 'show' => 'table', 'columns' => range(1, 13)),
			array('table' => 7, 'show' => 'table', 'columns' => array(11, '<b>')),
			array('table' => 7, 'show' => 'table', 'columns' => array('x' => 11)),
		),
		'data_view_where'   => array(
			array('table' => 7, 'label' => 11, 'values' => array(12), 'where' => 'x'),
			array('table' => 7, 'label' => 11, 'values' => array(12), 'where' => array(array('column' => 0, 'op' => 'eq', 'value' => 1))),
			array('table' => 7, 'label' => 11, 'values' => array(12), 'where' => array(array('column' => 12, 'op' => 'drop', 'value' => 1))),
			array('table' => 7, 'label' => 11, 'values' => array(12), 'where' => array_fill(0, 4, array('column' => 12, 'op' => 'gt', 'value' => 1))),
		),
		'data_limit'        => array(
			array('table' => 7, 'label' => 11, 'values' => array(12), 'limit' => 51),
			array('table' => 7, 'show' => 'table', 'columns' => array(11), 'limit' => 101),
			array('table' => 7, 'show' => 'table', 'columns' => array(11), 'limit' => -1),
			array('table' => 7, 'show' => 'table', 'columns' => array(11), 'limit' => '5'),
		),
	);

	foreach ($bad as $code => $cases) {
		foreach ($cases as $i => $cfg) {
			$got = pg_data_view_check($cfg);
			pg_assert_same(array('ok' => false, 'error' => $code), $got, $code . ' #' . $i);
		}
	}

	pg_assert_true(pg_data_view_check(array('table' => 7, 'show' => 'table', 'columns' => array(11), 'limit' => 100))['ok'], 'a table shows up to 100 rows');
}

function test_data_view_each_level_of_view()
{
	$cfg = array('table' => 7, 'show' => 'table', 'columns' => array(11, 12));
	$levels = array(
		// level => [signed out, a member not named, a named member]
		'0' => array('closed', 'closed', 'closed'),
		'1' => array('refused', 'refused', ''),
		'2' => array('refused', '', ''),
		'3' => array('', '', ''),
	);

	foreach ($levels as $level => $want) {
		$table = data_view_test_table(array('site_view' => (string) $level));

		pg_assert_same($want[0], pg_data_view_rows($table, $cfg, 0, data_view_test_reader(array(9)))['state'], 'level ' . $level . ': signed out');
		pg_assert_same($want[1], pg_data_view_rows($table, $cfg, 8, data_view_test_reader(array(9)))['state'], 'level ' . $level . ': a member not named');
		pg_assert_same($want[2], pg_data_view_rows($table, $cfg, 9, data_view_test_reader(array('9')))['state'], 'level ' . $level . ': a named member');
	}

	$refused = pg_data_view_rows(data_view_test_table(array('site_view' => '1')), $cfg, 8, data_view_test_reader(array(9)));
	pg_assert_same(array(), $refused['rows'], 'a refused read hands out no row');
	pg_assert_same(array(), $refused['columns'], 'nor a column name');

	pg_assert_same('gone', pg_data_view_rows(null, $cfg, 9, data_view_test_reader())['state'], 'no table');
	pg_assert_same('gone', pg_data_view_rows(data_view_test_table(array('deleted_at' => '1765900000')), $cfg, 9, data_view_test_reader())['state'], 'a binned table');
	pg_assert_same('description', pg_data_view_rows(data_view_test_table(), array('table' => 7), 9, data_view_test_reader())['state'], 'a broken description');
	pg_assert_same('gone', pg_data_view_rows(data_view_test_table(array('id' => '8')), $cfg, 9, data_view_test_reader())['state'], 'the description names another table');
	pg_assert_same('closed', pg_data_view_rows(data_view_test_table(array('site_rules' => null)), $cfg, 9, data_view_test_reader())['state'], 'no column open');
	pg_assert_same('closed', pg_data_view_rows(data_view_test_table(), array('table' => 7, 'show' => 'table', 'columns' => array(14, 15)), 9, data_view_test_reader())['state'], 'only closed columns named');
}

function test_data_view_a_closed_column_is_never_in_the_output()
{
	$cfg = array('table' => 7, 'show' => 'table', 'columns' => array(11, 14, 15, 12), 'title' => 'Regions');
	$read = pg_data_view_rows(data_view_test_table(), $cfg, 0, data_view_test_reader());

	pg_assert_same('', $read['state']);
	pg_assert_same(array('11', '12'), array_map('strval', array_keys($read['columns'])), 'only the open columns the description names');

	foreach ($read['rows'] as $row) {
		pg_assert_same(array('11', '12'), array_map('strval', array_keys($row['cells'])), 'a row holds only those cells');
	}

	$html = pg_data_view_html($cfg, 0, false, data_view_test_reader(), data_view_test_table());
	pg_assert_true(strpos($html, 'hidden-') === false, 'a closed text column is not printed');
	pg_assert_true(strpos($html, 'Secret note') === false, 'nor its name');
	pg_assert_true(strpos($html, 'Owner') === false, 'a person column is never open');
	pg_assert_true(strpos($html, 'Cost') === false, 'an open column the description does not name is not printed');

	// A chart naming a closed column draws it as empty, not with its cells.
	$chart = pg_data_view_html(array('table' => 7, 'label' => 14, 'values' => array(12)), 0, false, data_view_test_reader(), data_view_test_table());
	pg_assert_true(strpos($chart, 'hidden-') === false, 'a chart does not print a closed label');

	// A filter on a closed column holds for no row: nothing is learnt of its cells.
	$filtered = pg_data_view_rows(data_view_test_table(), array('table' => 7, 'show' => 'table', 'columns' => array(11), 'where' => array(array('column' => 14, 'op' => 'contains', 'value' => 'north'))), 0, data_view_test_reader());
	pg_assert_same(array(), $filtered['rows'], 'a filter on a closed column keeps no row');

	$open = pg_data_view_rows(data_view_test_table(), array('table' => 7, 'show' => 'table', 'columns' => array(11), 'where' => array(array('column' => 12, 'op' => 'gt', 'value' => '1000'))), 0, data_view_test_reader());
	pg_assert_same(array('North', 'East'), array_map(function ($r) {
		return $r['cells']['11'];
	}, $open['rows']), 'a filter on an open column keeps its rows');
}

function test_data_view_svg_writes_every_case_of_the_fixture()
{
	$f = data_view_test_fixture();

	foreach ($f['cases'] as $case) {
		$read = !empty($case['refused']) ? array('state' => 'refused') : array('columns' => $f['columns'], 'rows' => !empty($case['empty']) ? array() : ($case['rows'] ?? $f['rows']));
		$marks = pg_image_draw_data_layer_marks($case['data'], $case['w'], $case['h'], $read, $f['words'])['marks'];
		$svg = pg_data_view_svg($marks, $case['w'], $case['h'], 'A <chart> & more', 'pg-data-view-t');

		pg_assert_same(1, preg_match('~^<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $case['w'] . ' ' . $case['h'] . '" role="img" aria-labelledby="pg-data-view-t"~', $svg), $case['name'] . ': svg head');
		pg_assert_contains('<title id="pg-data-view-t">A &lt;chart&gt; &amp; more</title>', $svg, $case['name'] . ': title escaped');
		pg_assert_true(substr($svg, -6) === '</svg>', $case['name'] . ': closed');
		pg_assert_true(strpos($svg, 'font-family') === false, $case['name'] . ': the page\'s own font');

		$counts = array('poly' => 0, 'line' => 0, 'text' => 0);

		foreach ($marks as $mark) {
			$counts[$mark['t']]++;
		}

		pg_assert_same($counts['poly'], substr_count($svg, '<polygon '), $case['name'] . ': one polygon a filled mark');
		pg_assert_same($counts['line'], substr_count($svg, '<polyline '), $case['name'] . ': one polyline a line');
		pg_assert_same($counts['text'], substr_count($svg, '<text '), $case['name'] . ': one text a word mark');

		foreach ($marks as $mark) {
			if ($mark['t'] === 'text') {
				pg_assert_contains('>' . htmlspecialchars($mark['v'], ENT_QUOTES, 'UTF-8') . '</text>', $svg, $case['name'] . ': ' . $mark['v']);
			}
		}

		$doc = new DOMDocument();
		pg_assert_true(@$doc->loadXML($svg) !== false, $case['name'] . ': well-formed XML');
	}
}

function test_data_view_svg_escapes_what_a_mark_carries()
{
	$marks = array(
		array('t' => 'poly', 'pts' => array(array(0, 0), array(10, '5"/><script>'), array(5, 5)), 'fill' => '"><script>alert(1)</script>'),
		array('t' => 'line', 'pts' => array(array(0, 0), array(10, 10)), 'stroke' => 'url(javascript:x)', 'width' => '2" onload="x'),
		array('t' => 'text', 'x' => 1, 'y' => 2, 'v' => '</text><script>alert(1)</script>', 'size' => 12, 'weight' => '700" onclick="x', 'fill' => '#12151a', 'anchor' => 'end" onclick="x'),
	);
	$svg = pg_data_view_svg($marks, 100, 50, '', 'pg-data-view-x');

	pg_assert_true(strpos($svg, '<script') === false, 'no element is let in');
	pg_assert_true(strpos($svg, 'onload') === false && strpos($svg, 'onclick') === false, 'no attribute is let in');
	pg_assert_true(strpos($svg, 'javascript') === false, 'a colour is a colour or none');
	pg_assert_contains('&lt;/text&gt;&lt;script&gt;', $svg, 'words are escaped');
	pg_assert_contains('text-anchor="start"', $svg, 'an unknown anchor is start');
	pg_assert_contains('font-weight="400"', $svg, 'an unknown weight is plain');

	$doc = new DOMDocument();
	pg_assert_true(@$doc->loadXML($svg) !== false, 'still well-formed');
}

function test_data_view_html_table()
{
	$cfg = array('table' => 7, 'show' => 'table', 'columns' => array(11, 12, 16), 'title' => 'By <region>', 'format' => 'tr', 'sort' => 'value', 'dir' => 'desc', 'label' => 11, 'values' => array(12));
	$html = pg_data_view_html($cfg, 0, false, data_view_test_reader(), data_view_test_table());

	pg_assert_contains('<table class="table table-sm', $html);
	pg_assert_contains('<caption', $html);
	pg_assert_contains('By &lt;region&gt;</caption>', $html, 'the caption escaped');
	pg_assert_contains('<th scope="col">Region</th>', $html);
	pg_assert_contains('South &lt;b&gt;&amp;&lt;/b&gt;', $html, 'a cell escaped');
	pg_assert_contains('15.250', $html, 'a number by the tr format');
	pg_assert_contains('900,5', $html);
	pg_assert_contains('17.12.2026 09:30', $html, 'a date by the tr format');
	pg_assert_true(strpos($html, 'East') < strpos($html, 'North'), 'sorted by value, largest first');

	$en = pg_data_view_html(array('format' => 'en', 'sort' => 'none') + $cfg, 0, false, data_view_test_reader(), data_view_test_table());
	pg_assert_contains('15,250', $en, 'a number by the en format');
	pg_assert_contains('Dec 1, 2026', $en, 'a date by the en format');

	$doc = new DOMDocument();
	pg_assert_true(@$doc->loadXML($html) !== false, 'well-formed');

	$untitled = pg_data_view_html(array('title' => '') + $cfg, 0, false, data_view_test_reader(), data_view_test_table());
	pg_assert_contains('Regions</caption>', $untitled, 'no title: the table\'s name');
}

function test_data_view_html_table_holds_100_rows_at_most()
{
	$rows = array();

	for ($i = 1; $i <= 130; $i++) {
		$rows[] = array('id' => $i, 'created_by' => 0, 'cells' => array('11' => 'R' . $i, '12' => $i));
	}

	$reader = data_view_test_reader();
	$reader['rows'] = function () use ($rows) {
		return $rows;
	};
	$read = pg_data_view_rows(data_view_test_table(), array('table' => 7, 'show' => 'table', 'columns' => array(11, 12)), 0, $reader);
	pg_assert_same(100, count($read['rows']));
	pg_assert_same(30, $read['cut']);

	$five = pg_data_view_rows(data_view_test_table(), array('table' => 7, 'show' => 'table', 'columns' => array(11), 'limit' => 5), 0, $reader);
	pg_assert_same(5, count($five['rows']), 'the limit');
}

function test_data_view_html_chart()
{
	$cfg = array('table' => 7, 'label' => 11, 'values' => array(12), 'title' => 'Revenue');
	$html = pg_data_view_html($cfg, 0, false, data_view_test_reader(), data_view_test_table());

	pg_assert_contains('<figure class="pg-data-view', $html);
	pg_assert_contains('<svg ', $html);
	pg_assert_contains('South &lt;b&gt;&amp;&lt;/b&gt;', $html, 'a label escaped');
	pg_assert_true(strpos($html, '<b>') === false, 'never as markup');
}


// A chart whose label is a date writes it by the page's language: Turkish on a Turkish page, the English page unchanged.
function test_data_view_chart_writes_a_date_label_by_the_page_language()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_data_view.php');
	$cfg = array('table' => 7, 'label' => 16, 'values' => array(12));
	$tr = pg_data_view_html(pg_data_view_widget_format($cfg, 'tr'), 0, false, data_view_test_reader(), data_view_test_table());
	$en = pg_data_view_html(pg_data_view_widget_format($cfg, 'en'), 0, false, data_view_test_reader(), data_view_test_table());

	pg_assert_contains('>01.12.2026</text>', $tr, 'tr: a date label');
	pg_assert_true(strpos($tr, '2026-12-01') === false, 'tr: never as stored');
	pg_assert_contains('>Dec 1, 2026</text>', $en, 'en: as the table writes it');
}
// A value below zero is drawn below the zero line with its sign, not as a column of no height.
function test_data_view_html_chart_below_zero()
{
	$reader = data_view_test_reader();
	$reader['rows'] = function ($table_id, $columns) {
		return array(
			array('id' => 1, 'created_by' => 3, 'cells' => array('11' => 'North', '12' => -120)),
			array('id' => 2, 'created_by' => 3, 'cells' => array('11' => 'South', '12' => -45)),
			array('id' => 3, 'created_by' => 3, 'cells' => array('11' => 'East', '12' => -310)),
		);
	};
	$cfg = array('table' => 7, 'label' => 11, 'values' => array(12), 'title' => 'Refunds');
	$html = pg_data_view_html($cfg, 0, false, $reader, data_view_test_table());

	pg_assert_contains('>-310</text>', $html, 'the lowest column\'s figure keeps its sign');
	pg_assert_contains('>-400</text>', $html, 'the scale reaches below the minimum');
	pg_assert_contains('>0</text>', $html, 'the zero line has its figure');
	pg_assert_true(strpos($html, '>100</text>') === false, 'no empty step above zero when nothing rises above it');
}

function test_data_view_a_visitor_sees_nothing_staff_see_why()
{
	$cfg = array('table' => 7, 'show' => 'table', 'columns' => array(11));
	$closed = data_view_test_table(array('site_view' => '0'));

	pg_assert_same('', pg_data_view_html($cfg, 0, false, data_view_test_reader(), $closed), 'a closed table prints nothing for a visitor');
	pg_assert_same('', pg_data_view_html($cfg, 8, false, data_view_test_reader(), data_view_test_table(array('site_view' => '1'))), 'nor a refused one');
	pg_assert_same('', pg_data_view_html(array('table' => 7), 0, false, data_view_test_reader(), data_view_test_table()), 'nor a broken description');

	foreach (array('off', 'gone', 'description', 'closed', 'refused') as $state) {
		$line = pg_data_view_staff_line($state);
		pg_assert_true(($line !== '') && (strpos($line, 'text-body-secondary') !== false), $state . ': one muted line');
	}

	pg_assert_contains('text-body-secondary', pg_data_view_html($cfg, 0, true, data_view_test_reader(), $closed), 'staff see the line');
	pg_assert_same('', pg_data_view_staff_line(''), 'nothing to say when it is shown');
}

function test_data_view_drawn_for_the_person_designing()
{
	$cfg = array('table' => 7, 'show' => 'table', 'columns' => array(11, 14, 15, 12));

	foreach (array('2' => 'On the site: every signed-in member', '1' => 'On the site: the people named under Site access', '3' => 'On the site: everyone') as $level => $line) {
		$table = data_view_test_table(array('site_view' => $level));
		$read = pg_data_view_rows($table, $cfg, 0, data_view_test_reader(array(9)), true);
		pg_assert_same('', $read['state'], 'level ' . $level . ': drawn for the person designing');
		pg_assert_same(array('11', '12'), array_map('strval', array_keys($read['columns'])), 'level ' . $level . ': only the open columns');

		$html = pg_data_view_html($cfg, 0, true, data_view_test_reader(array(9)), $table, array('designing' => true));
		pg_assert_contains('North', $html, 'level ' . $level . ': the rows the site reads');
		pg_assert_contains(h(lang($line)), $html, 'level ' . $level . ': the line under it says who sees it');
		pg_assert_true(strpos($html, 'hidden-') === false && strpos($html, 'Secret note') === false && strpos($html, 'Owner') === false, 'level ' . $level . ': a closed column never in the output');
	}

	$members = data_view_test_table(array('site_view' => '2'));
	pg_assert_same('refused', pg_data_view_rows($members, $cfg, 0, data_view_test_reader(), false)['state'], 'a person who does not read the table is still refused');
	pg_assert_contains(h(lang('Only signed-in members see this Data table.')), pg_data_view_html($cfg, 0, true, data_view_test_reader(), $members), 'and sees the staff line');
	pg_assert_same('', pg_data_view_html($cfg, 0, false, data_view_test_reader(), $members, array('designing' => true)), 'designing is never taken from a visitor');
	pg_assert_same('closed', pg_data_view_rows(data_view_test_table(array('site_view' => '0')), $cfg, 0, data_view_test_reader(), true)['state'], 'a closed table stays closed on the canvas');
	pg_assert_same('closed', pg_data_view_rows(data_view_test_table(array('site_view' => '2', 'site_rules' => null)), $cfg, 0, data_view_test_reader(), true)['state'], 'and a table with no open column');
	pg_assert_true(strpos(pg_data_view_html(array('table' => 7, 'label' => 11, 'values' => array(12)), 0, true, data_view_test_reader(), $members, array('designing' => true)), '<figcaption>') !== false, 'a chart carries the line in its caption');
}

function test_data_view_staff_line_names_the_level()
{
	pg_assert_contains(h(lang('Only signed-in members see this Data table.')), pg_data_view_staff_line('refused', PG_DATA_SITE_MEMBERS), 'members');
	pg_assert_contains(h(lang('Only the people named under Site access see this Data table.')), pg_data_view_staff_line('refused', PG_DATA_SITE_NAMED), 'named people');
	pg_assert_contains(h(lang('Choose Visitor › Signed in in the bar above to see it.')), pg_data_view_staff_line('refused', PG_DATA_SITE_MEMBERS, true), 'the hint');
	pg_assert_true(strpos(pg_data_view_staff_line('closed', PG_DATA_SITE_NOBODY, true), h(lang('Choose Visitor › Signed in in the bar above to see it.'))) === false, 'no hint on a closed table');

	$cfg = array('table' => 7, 'show' => 'table', 'columns' => array(11));
	$hint = h(lang('Choose Visitor › Signed in in the bar above to see it.'));
	pg_assert_contains($hint, pg_data_view_html($cfg, 0, true, data_view_test_reader(), data_view_test_table(array('site_view' => '2')), array('operator' => 5)), 'a Preview signed out: the operator, a member, would see it');
	pg_assert_contains($hint, pg_data_view_html($cfg, 0, true, data_view_test_reader(array(5)), data_view_test_table(array('site_view' => '1')), array('operator' => 5)), 'a named operator would see it');
	pg_assert_true(strpos(pg_data_view_html($cfg, 0, true, data_view_test_reader(array(9)), data_view_test_table(array('site_view' => '1')), array('operator' => 5)), $hint) === false, 'an operator not named gets no hint');
	pg_assert_true(strpos(pg_data_view_html($cfg, 0, true, data_view_test_reader(), data_view_test_table(array('site_view' => '2'))), $hint) === false, 'no operator, no hint');
}

function test_data_view_chart_takes_the_page_colours()
{
	$cfg = array('table' => 7, 'label' => 11, 'values' => array(12, 13), 'kind' => 'area');
	$html = pg_data_view_html($cfg, 0, false, data_view_test_reader(), data_view_test_table());
	$light = pg_image_draw_data_guide()['palettes']['light'];

	pg_assert_contains('style="fill:var(--bs-body-color, ' . $light['ink'] . ')"', $html, 'the words take the body colour');
	pg_assert_contains('var(--bs-border-color', $html, 'the grid and baseline the border colours');
	pg_assert_contains('stroke:var(--bs-primary, ' . $light['series'][0] . ')', $html, 'the first series the primary colour');
	pg_assert_contains('stroke:var(--bs-success, ' . $light['series'][1] . ')', $html, 'the second the success colour');
	pg_assert_contains('color-mix(in srgb, var(--bs-primary', $html, 'an area\'s wash is mixed from the token and the ground');
	pg_assert_true(strpos($html, '<polygon points="0,0 ' . PG_DATA_VIEW_CHART_W) === false, 'the ground rectangle is left out');

	$chosen = pg_data_view_html(array('colours' => array('#123456', '#abcdef')) + $cfg, 0, false, data_view_test_reader(), data_view_test_table());
	pg_assert_contains('stroke="#123456"', $chosen, '"Colours" keeps choosing the series colours');
	pg_assert_true(strpos($chosen, 'var(--bs-primary') === false, 'and no token stands over them');

	$paint = pg_data_view_paint();
	foreach ($paint as $hex => $css) {
		pg_assert_true(preg_match('/^#[0-9a-f]{6}$/', $hex) === 1, $hex . ': a palette colour');
		pg_assert_true(strpos($css, '"') === false && strpos($css, ';') === false, $hex . ': a plain CSS value');
	}
}

function test_data_view_takes_the_page_language_form()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_data_view.php');
	$cfg = array('table' => 7, 'show' => 'table', 'columns' => array(11, 12, 16));

	pg_assert_same('tr', pg_data_view_widget_format($cfg, 'tr')['format'], 'a Turkish page writes the Turkish form');
	pg_assert_same('en', pg_data_view_widget_format($cfg, 'en')['format'], 'an English page the English one');
	pg_assert_same('en', pg_data_view_widget_format($cfg, 'xx')['format'], 'a language nobody knows too');
	pg_assert_same('en', pg_data_view_widget_format(array('format' => 'en') + $cfg, 'tr')['format'], 'a description\'s own format stays');

	$tr = pg_data_view_html(pg_data_view_widget_format($cfg, 'tr'), 0, false, data_view_test_reader(), data_view_test_table());
	$en = pg_data_view_html(pg_data_view_widget_format($cfg, 'en'), 0, false, data_view_test_reader(), data_view_test_table());
	pg_assert_contains('15.250', $tr, 'tr: a figure');
	pg_assert_contains('01.12.2026', $tr, 'tr: a date');
	pg_assert_contains('15,250', $en, 'en: a figure');
	pg_assert_contains('Dec 1, 2026', $en, 'en: a date');

	foreach (array('de' => '15.250', 'pl' => "15\u{00A0}250", 'ja' => '15,250') as $language => $figure) {
		$format = pg_data_view_widget_format($cfg, $language);
		pg_assert_contains($figure, pg_data_view_html($format, 0, false, data_view_test_reader(), data_view_test_table()), $language . ': a figure');
		pg_assert_same(str_replace('15', '12', $figure) . (($language === 'ja') ? '.5' : ',5'), pg_data_view_cell_text('number', 12250.5, $format['format']), $language . ': a decimal');
		pg_assert_same(($language === 'ja') ? '1.5M' : '1,5M', pg_image_draw_data_format(1500000, $format['format']), $language . ': a chart\'s figure');
	}

	$chart = pg_data_view_html(pg_data_view_widget_format(array('table' => 7, 'label' => 11, 'values' => array(12)), 'tr'), 0, false, data_view_test_reader(), data_view_test_table());
	pg_assert_true(preg_match('/>\d{1,3}\.\d{3}</', $chart) === 1, 'tr: a chart\'s axis');
}

function test_data_view_a_chart_whose_label_or_value_column_is_gone()
{
	$table = data_view_test_table();
	$reader = data_view_test_reader();
	$chart = function ($label, $values, $more = array()) {
		return array_merge(array('table' => 7, 'show' => 'chart', 'kind' => 'bar', 'label' => $label, 'values' => $values), $more);
	};

	pg_assert_same('description', pg_data_view_rows($table, $chart(99, array(12)), 0, $reader)['state'], 'a deleted label column: no chart of nameless bars');
	pg_assert_same('closed', pg_data_view_rows($table, $chart(14, array(12)), 0, $reader)['state'], 'a label column closed to the site');
	pg_assert_same('description', pg_data_view_rows($table, $chart(11, array(99)), 0, $reader)['state'], 'its only value column deleted: no chart of zeros');
	pg_assert_same('closed', pg_data_view_rows($table, $chart(11, array(14)), 0, $reader)['state'], 'its only value column closed');
	pg_assert_same('', pg_data_view_rows($table, $chart(11, array(99), array('group' => 'count')), 0, $reader)['state'], 'a count needs no value column');

	$some = pg_data_view_rows($table, $chart(11, array(99, 12)), 0, $reader);
	pg_assert_same('', $some['state'], 'one of two value columns deleted: drawn with the other');
	pg_assert_same(array('12'), array_map('strval', $some['data']['values']), 'the deleted one is no nameless series of zeros');

	pg_assert_same('', pg_data_view_html($chart(99, array(12)), 0, false, $reader, $table), 'a visitor sees nothing');
	pg_assert_contains('choose its table and columns again', pg_data_view_html($chart(99, array(12)), 0, true, $reader, $table), 'staff see why');
	pg_assert_same('description', pg_data_view_rows($table, array('table' => 7, 'show' => 'table', 'columns' => array(98, 99)), 0, $reader)['state'], 'a table view whose columns are all deleted asks to choose them again');
}

// A filter on a column deleted, closed or retyped since: staff are told,
// where the page showed a table with nothing in it. One that compares with
// an empty value still keeps the empty cells.
function test_data_view_a_filter_that_no_longer_fits_is_said()
{
	$state = function ($column, $op, $value) {
		return pg_data_view_rows(data_view_test_table(), array('table' => 7, 'show' => 'table', 'columns' => array(11, 12), 'where' => array(array('column' => $column, 'op' => $op, 'value' => $value))), 0, data_view_test_reader())['state'];
	};

	pg_assert_same('description', $state(99, 'eq', 'x'), 'a deleted column');
	pg_assert_same('closed', $state(14, 'eq', 'x'), 'a column closed to the site');
	pg_assert_same('description', $state(12, 'gt', 'many'), 'a word for a number');
	pg_assert_same('description', $state(12, 'contains', '1'), 'a comparison its type does not take');
	pg_assert_same('', $state(12, 'gt', '1'));
	pg_assert_same('', $state(11, 'eq', ''), 'the empty cells');
}

// The JSON a view puts on the page: read through pg_data_view_rows(), its shape, never a closed column.
function test_data_view_json_holds_only_what_the_site_reads()
{
	$ok = pg_data_view_check(array('table' => 7, 'show' => 'json', 'columns' => array(11, 12)));
	pg_assert_true($ok['ok'], 'Only JSON passes');
	pg_assert_same('json', $ok['data']['show']);
	pg_assert_same(1, $ok['data']['json'], 'Only JSON always writes its JSON');
	pg_assert_same('11', $ok['data']['label'], 'its label is its first column, as a table');
	pg_assert_true(pg_data_view_check(array('table' => 7, 'show' => 'json', 'columns' => array(11), 'limit' => 100))['ok'], 'up to 100 rows');
	pg_assert_same('data_limit', pg_data_view_check(array('table' => 7, 'show' => 'json', 'columns' => array(11), 'limit' => 101))['error']);
	pg_assert_same(0, pg_data_view_check(array('table' => 7, 'label' => 11, 'values' => array(12)))['data']['json'], 'a description without the switch writes no JSON');
	pg_assert_same(1, pg_data_view_check(array('table' => 7, 'label' => 11, 'values' => array(12), 'json' => true))['data']['json']);

	foreach (array('yes', 2, array(1), null) as $i => $bad) {
		pg_assert_same(array('ok' => false, 'error' => 'data_view_json'), pg_data_view_check(array('table' => 7, 'label' => 11, 'values' => array(12), 'json' => $bad)), 'json #' . $i);
	}

	$cfg = array('table' => 7, 'show' => 'json', 'columns' => array(11, 14, 15, 12), 'title' => 'Regions');
	$html = pg_data_view_html($cfg, 0, false, data_view_test_reader(), data_view_test_table(), array('json' => 42));
	pg_assert_same(1, preg_match('~^<script type="application/json" class="pg-data-view-json" data-pg-data-view="42">(.*)</script>\n$~s', $html, $m), 'Only JSON prints the script element alone for a visitor');
	pg_assert_true(strpos($html, 'hidden-') === false && strpos($html, 'Secret note') === false && strpos($html, 'Owner') === false, 'a closed column never in the JSON');
	pg_assert_true(strpos($html, '<table') === false && strpos($html, '<svg') === false, 'no table and no chart');

	$data = json_decode($m[1], true);
	pg_assert_same(array('table', 'name', 'title', 'columns', 'rows', 'more'), array_keys($data));
	pg_assert_same(array(array('id' => '11', 'name' => 'Region', 'type' => 'text'), array('id' => '12', 'name' => 'Revenue', 'type' => 'number')), $data['columns']);
	pg_assert_same(array('11' => 'South <b>&</b>', '12' => 900.5), $data['rows'][1], 'cells by column id, as stored');
	pg_assert_same(0, $data['more']);
	pg_assert_true(strpos($m[1], '<') === false && strpos($m[1], '&') === false, 'every < and & written as \\u00XX');

	// No widget id: no caller but the site widget writes JSON.
	pg_assert_same('', pg_data_view_html($cfg, 0, false, data_view_test_reader(), data_view_test_table()), 'Only JSON without the widget prints nothing');
	pg_assert_true(strpos(pg_data_view_html(array('table' => 7, 'label' => 11, 'values' => array(12), 'json' => 1), 0, false, data_view_test_reader(), data_view_test_table()), 'pg-data-view-json') === false, 'nor a chart with the switch');

	// The line saying what it is shows only on the canvas; a site page,
	// for staff and visitors alike, and the Preview print the element alone.
	$line = h(lang('This Data view is added to the page as JSON only.'));
	$staff = pg_data_view_html($cfg, 0, true, data_view_test_reader(), data_view_test_table(), array('json' => 42));
	pg_assert_true(strpos($staff, $line) === false, 'staff on the site page see no JSON line');
	pg_assert_same(1, preg_match('~^<script type="application/json" class="pg-data-view-json" data-pg-data-view="42">.*</script>\n$~s', $staff), 'staff on the site page get the script element alone');
	pg_assert_true(strpos(pg_data_view_html($cfg, 0, false, data_view_test_reader(), data_view_test_table(), array('json' => 42)), $line) === false, 'a visitor sees no JSON line');
	$designing = pg_data_view_html($cfg, 0, true, data_view_test_reader(), data_view_test_table(), array('json' => 42, 'designing' => true));
	pg_assert_contains($line, $designing, 'the canvas shows the JSON line');
	pg_assert_contains('pg-data-view-json', $designing);
	// On the canvas for a person who does not read the table in the
	// Workspace the view reads as on the site: the line still marks it.
	pg_assert_contains($line, pg_data_view_html($cfg, 0, true, data_view_test_reader(), data_view_test_table(), array('json' => 42, 'canvas' => true)), 'the canvas not designing shows the line too');
	pg_assert_true(strpos(pg_data_view_html($cfg, 0, false, data_view_test_reader(), data_view_test_table(), array('json' => 42, 'canvas' => true)), $line) === false, 'never without staff');
	$members = data_view_test_table(array('site_view' => '2'));
	pg_assert_same('', pg_data_view_html($cfg, 0, false, data_view_test_reader(), $members, array('json' => 42)), 'a refused visitor gets no script element');
	pg_assert_same('', pg_data_view_html(array('json' => 1) + array('table' => 7, 'show' => 'table', 'columns' => array(11)), 0, false, data_view_test_reader(), $members, array('json' => 42)), 'nor a refused table view with the switch');
	pg_assert_true(strpos(pg_data_view_html($cfg, 0, true, data_view_test_reader(), $members, array('json' => 42)), 'pg-data-view-json') === false, 'staff refused see the line, not the rows');

	// Only JSON with no column ticked holds every open column.
	$all = pg_data_view_rows(data_view_test_table(), array('table' => 7, 'show' => 'json', 'label' => 11), 0, data_view_test_reader());
	pg_assert_same(array('11', '12', '13', '16'), array_map('strval', array_keys($all['columns'])));
}

// A chart or a table with "Also add as JSON" prints its view and the JSON after it; a cell cannot end the script element.
function test_data_view_json_beside_a_chart_or_a_table()
{
	$reader = data_view_test_reader();
	$reader['columns'] = function () {
		return data_view_test_columns() + array('17' => array('name' => 'Price', 'type' => 'money', 'options' => array('decimals' => 2)));
	};
	$reader['rows'] = function () {
		return array(
			array('id' => 1, 'created_by' => 0, 'cells' => array('11' => '</script><script>alert(1)</script>', '12' => 5, '17' => 1250)),
			array('id' => 2, 'created_by' => 0, 'cells' => array('11' => "it's \"Ünye\"", '12' => 7, '17' => 49)),
		);
	};
	$table = data_view_test_table(array('site_rules' => json_encode(array('columns' => array(11, 12, 17)))));

	$view = pg_data_view_html(array('table' => 7, 'show' => 'table', 'columns' => array(11, 17), 'json' => 1), 0, false, $reader, $table, array('json' => 5));
	pg_assert_true(strpos($view, '<table') < strpos($view, '<script type="application/json"'), 'the table, then its JSON');
	pg_assert_same(1, substr_count($view, '</script>'), 'a cell holding </script> does not end the element');
	pg_assert_same(1, preg_match('~<script type="application/json" class="pg-data-view-json" data-pg-data-view="5">(.*?)</script>~s', $view, $m));
	$data = json_decode($m[1], true);
	pg_assert_same(array('id' => '17', 'name' => 'Price', 'type' => 'money', 'decimals' => 2), $data['columns'][1]);
	pg_assert_same(1250, $data['rows'][0]['17'], 'money in minor units as stored');
	pg_assert_same(49, $data['rows'][1]['17']);
	pg_assert_same('</script><script>alert(1)</script>', $data['rows'][0]['11'], 'the cell reads back whole');
	pg_assert_contains('Ünye', $m[1], 'letters unescaped');

	$chart = pg_data_view_html(array('table' => 7, 'label' => 11, 'values' => array(12), 'json' => 1), 0, false, $reader, $table, array('json' => 5));
	pg_assert_true(strpos($chart, '</figure>') < strpos($chart, 'pg-data-view-json'), 'the chart, then its JSON');
	preg_match('~data-pg-data-view="5">(.*?)</script>~s', $chart, $c);
	pg_assert_same(array('11', '12'), array_map(function ($col) {
		return $col['id'];
	}, json_decode($c[1], true)['columns']), 'a chart\'s label and value columns');

	pg_assert_true(strpos(pg_data_view_html(array('table' => 7, 'label' => 11, 'values' => array(12)), 0, false, $reader, $table, array('json' => 5)), 'pg-data-view-json') === false, 'without the switch no JSON');

	// A chart's JSON holds the rows it is drawn from, 100 at most.
	$rows = array();

	for ($i = 1; $i <= 130; $i++) {
		$rows[] = array('cells' => array('11' => 'R' . $i, '12' => $i));
	}

	$read = array('data' => array('table' => 7, 'show' => 'chart', 'title' => ''), 'name' => 'Regions', 'cut' => 0, 'rows' => $rows, 'columns' => array('11' => array('name' => 'Region', 'type' => 'text')));
	$big = pg_data_view_json_data($read);
	pg_assert_same(100, count($big['rows']));
	pg_assert_same(30, $big['more']);
}
