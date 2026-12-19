<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the server's draw of a data layer (includes/fn/image_draw_data.php
 * and its place in includes/fn/image_draw.php's plan): the description's
 * check as the model's, the rows grouped and cut, the numbers and guide of
 * the chart operation, the marks of every kind against the fixture the
 * model is held to (tests/fixtures/canvas_data/layers.json), the plan's
 * verdicts, and the row read's shape (includes/workspace/canvas_tables.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_draw.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_guide.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_chart.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_tables.php');

function image_draw_data_test_fixture()
{
	return json_decode((string) file_get_contents(dirname(__FILE__) . '/fixtures/canvas_data/layers.json'), true);
}

// Two mark lists alike: the same keys and words, numbers within a rounding.
function image_draw_data_test_same($a, $b)
{
	if (is_array($a) && is_array($b)) {
		if (array_keys($a) !== array_keys($b)) {
			return false;
		}

		foreach ($a as $k => $v) {
			if (!image_draw_data_test_same($v, $b[$k])) {
				return false;
			}
		}

		return true;
	}

	if ((is_int($a) || is_float($a)) && (is_int($b) || is_float($b))) {
		return abs($a - $b) < 1e-9;
	}

	return $a === $b;
}

// Every case of the shared fixture gives the marks the browser's model gives.
function test_image_draw_data_marks_match_the_fixture()
{
	$f = image_draw_data_test_fixture();

	foreach ($f['cases'] as $case) {
		$read = !empty($case['refused']) ? array('state' => 'refused') : array('columns' => $f['columns'], 'rows' => !empty($case['empty']) ? array() : ($case['rows'] ?? $f['rows']));
		$drawn = pg_image_draw_data_layer_marks($case['data'], $case['w'], $case['h'], $read, $f['words']);

		pg_assert_true(image_draw_data_test_same($case['marks'], $drawn['marks']), $case['name'] . ' draws the fixture\'s marks');
		$unread = pg_image_draw_data_layer_marks($case['data'], $case['w'], $case['h'], null, $f['words'])['marks'];
		pg_assert_same('No rows to show.', end($unread)['v'], $case['name'] . ' unread says so');
	}

	$bad = pg_image_draw_data_layer_marks(array('table' => 0), 400, 240, array('state' => 'refused'), $f['words']);
	pg_assert_same('No rows to show.', end($bad['marks'])['v'], 'a description that fails its check draws as an empty layer');
	pg_assert_same('g:Inter', $bad['font']);
}

// The same refusal codes and defaults as M.dataCheck() (tests/image_editor_data_test.php).
function test_image_draw_data_check()
{
	$base = array('table' => 1, 'label' => 'a', 'values' => array('b'));
	$bad = array(
		'table'   => array(array('table' => 0) + $base, array('table' => 1.5) + $base, null, array(1, 2)),
		'show'    => array(array('show' => 'picture') + $base),
		'kind'    => array(array('kind' => 'pie') + $base),
		'columns' => array(array('table' => 1, 'values' => array('b')), array('values' => array()) + $base, array('values' => array('b c')) + $base,
			array('values' => array('1', '2', '3', '4', '5', '6')) + $base, array('kind' => 'donut', 'values' => array('b', 'c')) + $base, array('values' => array('x' => 'b')) + $base),
		'group'   => array(array('group' => 'max') + $base),
		'sort'    => array(array('sort' => 'random') + $base, array('dir' => 'up') + $base),
		'format'  => array(array('format' => 'de') + $base),
		'title'   => array(array('title' => "a\nb") + $base, array('title' => str_repeat('x', 121)) + $base, array('title' => 5) + $base),
		'colours' => array(array('colours' => array('red')) + $base, array('colours' => array_fill(0, 6, '#000000')) + $base),
		'theme'   => array(array('theme' => 'blue') + $base),
		'font'    => array(array('font' => 'g:') + $base, array('font' => 'Comic') + $base, array('font' => 'g:Bad!Name') + $base),
		'legend'  => array(array('legendAt' => 'left') + $base),
		'limit'   => array(array('limit' => -1) + $base, array('limit' => 51) + $base, array('limit' => 2.5) + $base, array('limit' => '3') + $base),
		'size'    => array(array('size' => 'xl') + $base, array('size' => 1) + $base),
	);

	foreach ($bad as $part => $list) {
		foreach ($list as $i => $d) {
			pg_assert_same('data_' . $part, pg_image_draw_data_check($d)['error'] ?? 'passed', $part . ' ' . $i);
		}
	}

	pg_assert_same(array('table' => 4, 'show' => 'chart', 'kind' => 'bar', 'group' => 'none', 'values' => array('12'), 'label' => '11', 'sort' => 'none', 'dir' => 'asc',
		'format' => 'en', 'title' => 'Sales', 'colours' => array('#aabbcc'), 'theme' => 'light', 'font' => 'g:Inter', 'legend' => true,
		'legendAt' => 'top', 'limit' => 0, 'size' => 'm'),
		pg_image_draw_data_check(array('table' => '4', 'label' => 11, 'values' => array('12', 12), 'title' => '  Sales ', 'colours' => array('#AABBCC')))['data'], 'defaults, ids as strings, a value once');

	$table = pg_image_draw_data_check(array('table' => 4, 'show' => 'table', 'kind' => 'pie', 'label' => '11'));
	pg_assert_true($table['ok'] && ($table['data']['kind'] === 'table') && ($table['data']['values'] === array()), 'a plain table needs no value column and takes no chart kind');
	pg_assert_same(array(), pg_image_draw_data_check(array('group' => 'count') + $base)['data']['values'], 'count takes no value column');
	pg_assert_true(pg_image_draw_data_check(array('legend' => '0') + $base)['data']['legend'], 'the legend is tested as the browser tests it');
	pg_assert_false(pg_image_draw_data_check(array('legend' => 0) + $base)['data']['legend']);
	pg_assert_same(array('bottom', 3, 'l'), array_values(array_intersect_key(pg_image_draw_data_check(array('legendAt' => 'bottom', 'limit' => 3.0, 'size' => 'l') + $base)['data'],
		array('legendAt' => 1, 'limit' => 1, 'size' => 1))), 'the legend under the plot, a row limit and a type size are kept');
}

// A title is measured as the browser measures it: in UTF-16 units, so a
// letter outside the Basic Multilingual Plane counts two.
function test_image_draw_data_title_length_as_the_browser()
{
	$base = array('table' => 1, 'label' => 'a', 'values' => array('b'));
	$face = "\u{1F600}";

	pg_assert_same('data_title', pg_image_draw_data_check(array('title' => str_repeat($face, 61)) + $base)['error'] ?? 'passed', '61 emoji are 122 units');
	pg_assert_true(pg_image_draw_data_check(array('title' => str_repeat($face, 60)) + $base)['ok'], '60 emoji are 120 units');
	pg_assert_true(pg_image_draw_data_check(array('title' => str_repeat('ş', 120)) + $base)['ok'], 'a Turkish letter counts one');
}

// Spaces are the ones JavaScript's \s and trim() know: a no-break space
// around a figure still leaves a number, a next-line control is no space.
function test_image_draw_data_spaces_as_the_browser()
{
	$base = array('table' => 1, 'label' => 'a', 'values' => array('b'));

	pg_assert_same(array(5.0, 7.0, null), array(pg_image_draw_data_number("5\u{A0}"), pg_image_draw_data_number("\u{3000} 7"), pg_image_draw_data_number("\u{85}7")));
	pg_assert_same(array('a b', 'x', "a\u{85}b"), array(pg_image_draw_data_text("a\u{A0}\u{A0}b "), pg_image_draw_data_text("\u{FEFF}x"), pg_image_draw_data_text("a\u{85}b")));
	pg_assert_same('Sales', pg_image_draw_data_check(array('title' => "\u{FEFF}Sales\u{A0}") + $base)['data']['title'], 'the title is trimmed as trim() does');

	$d = pg_image_draw_data_check(array('table' => 1, 'label' => 'a', 'values' => array('b'), 'group' => 'sum'))['data'];
	$read = pg_image_draw_data_series($d, array(), array(array('cells' => array('a' => 'x', 'b' => "1\u{A0}250")), array('cells' => array('a' => 'x', 'b' => "5\u{A0}"))), array());
	pg_assert_same(5.0, (float) $read['series'][0]['values'][0], 'a figure with a no-break space after it is summed');
}

// A number cell is written as JavaScript's String() writes it, the
// exponent forms and a negative zero included.
function test_image_draw_data_numbers_as_the_browser()
{
	$in = array(1e21, 1e-7, -0.0, 1.5e-7, 123e20, 0.000001, 1e20, 12345678901234567890, -2.5e-9, 0.1 + 0.2, 900.5, 1200.0, -3);
	$out = array('1e+21', '1e-7', '0', '1.5e-7', '1.23e+22', '0.000001', '100000000000000000000', '12345678901234567000', '-2.5e-9', '0.30000000000000004', '900.5', '1200', '-3');

	pg_assert_same($out, array_map('pg_image_draw_data_text', $in));
}

// A colour or a column id ending in a line break is refused, as the
// browser's $ refuses it (PCRE's $ alone lets one final "\n" through).
function test_image_draw_data_check_refuses_a_final_line_break()
{
	$base = array('table' => 1, 'label' => 'a', 'values' => array('b'));

	pg_assert_same('data_colours', pg_image_draw_data_check(array('colours' => array("#aabbcc\n")) + $base)['error'] ?? 'passed', 'a colour');
	pg_assert_same('data_columns', pg_image_draw_data_check(array('label' => "a\n") + $base)['error'] ?? 'passed', 'a label column');
	pg_assert_same('data_columns', pg_image_draw_data_check(array('values' => array("b\n")) + $base)['error'] ?? 'passed', 'a value column');
	pg_assert_false(pg_image_draw_data_column_id("a\n"));
}

// Only ASCII digits make a number, as JavaScript's \d: Arabic-Indic or
// other digits are words (PCRE's \d under /u takes them, and (float)
// read them as 0).
function test_image_draw_data_number_takes_ascii_digits_only()
{
	pg_assert_same(array(null, null, 12.0), array(pg_image_draw_data_number("\u{0661}\u{0662}"), pg_image_draw_data_number("\u{06F5}"), pg_image_draw_data_number('12')));

	$d = pg_image_draw_data_check(array('table' => 1, 'show' => 'table', 'label' => 'a', 'values' => array('b')))['data'];
	$read = pg_image_draw_data_series($d, array(), array(array('cells' => array('a' => 'x', 'b' => "\u{0661}\u{0662}"))), array());
	pg_assert_same("\u{0661}\u{0662}", $read['series'][0]['texts'][0], 'a plain table shows the cell as written');
}

// Rounded as Math.round(): the largest double under a half goes down, and
// a whole number above 2^52 stays itself (floor(n + 0.5) rounds the sum).
function test_image_draw_data_js_round_as_the_browser()
{
	pg_assert_same(array(0.0, 4503599627370497.0, -2.0, 3.0, -3.0), array(pg_image_draw_data_js_round(0.49999999999999994), pg_image_draw_data_js_round(4503599627370497.0),
		pg_image_draw_data_js_round(-2.5), pg_image_draw_data_js_round(2.5), pg_image_draw_data_js_round(-2.6)));
	pg_assert_same('45,035,996,273,704.97', pg_image_draw_data_format(45035996273704.97, 'en', true), 'a plain table cell keeps its cents');
}

// Rows grouped, averaged, sorted and cut as the model's (the same cases as its test).
function test_image_draw_data_series()
{
	$f = image_draw_data_test_fixture();
	$s = function ($d, $rows = null) use ($f) {
		return pg_image_draw_data_series(pg_image_draw_data_check($d)['data'], $f['columns'], ($rows === null) ? $f['rows'] : $rows, $f['words']);
	};
	$many = array();
	$huge = array();

	for ($i = 0; $i < 30; $i++) {
		$many[] = array('cells' => array('11' => 'L' . $i, '12' => $i));
	}

	for ($i = 0; $i < 6000; $i++) {
		$huge[] = array('cells' => array('11' => 'x', '12' => 1));
	}

	$sum = $s(array('table' => 7, 'label' => '11', 'values' => array('12', '13'), 'group' => 'sum'));
	pg_assert_same(array('North', 'South', 'East', 'West'), $sum['labels'], 'in the order a label first comes');
	pg_assert_true(image_draw_data_test_same(array(1500, 940.5, 15250, 0), $sum['series'][0]['values']));
	pg_assert_true(image_draw_data_test_same(array(800, 300, 9000, 120), $sum['series'][1]['values']), 'a cell that is no number adds nothing');

	$count = $s(array('table' => 7, 'label' => '11', 'group' => 'count', 'sort' => 'value', 'dir' => 'desc'));
	pg_assert_same(array('North', 'South', 'East', 'West'), $count['labels'], 'equal counts keep their order');
	pg_assert_same(array(2, 2, 1, 1), $count['series'][0]['values']);

	$average = $s(array('table' => 7, 'label' => '11', 'values' => array('13'), 'group' => 'average', 'sort' => 'label'));
	pg_assert_same(array('East', 'North', 'South', 'West'), $average['labels']);
	pg_assert_true(image_draw_data_test_same(array(9000, 800, 300, 120), $average['series'][0]['values']), 'over the cells that are numbers');

	pg_assert_same(array('first', '', 'a, b', '', '', ''), $s(array('table' => 7, 'show' => 'table', 'label' => '11', 'values' => array('14')))['series'][0]['texts'], 'a plain table keeps the words');

	$donut = $s(array('table' => 7, 'kind' => 'donut', 'label' => '11', 'values' => array('12')), $many);
	pg_assert_same(array('L0', 'L1', 'L2', 'L3', 'L4', 'Other'), $donut['labels'], 'a donut keeps five slices and Other');
	pg_assert_same(25, $donut['cut']);
	pg_assert_same(6, $s(array('table' => 7, 'label' => '11', 'values' => array('12')), $many)['cut'], 'a chart keeps 24 labels');
	pg_assert_true(image_draw_data_test_same(array(5000), $s(array('table' => 7, 'label' => '11', 'values' => array('12'), 'group' => 'sum'), $huge)['series'][0]['values']), 'no more than 5000 rows are read');

	pg_assert_same(array(12.5, null, null, null, -3), array(pg_image_draw_data_number(' 12.5 '), pg_image_draw_data_number('1,5'), pg_image_draw_data_number(true),
		pg_image_draw_data_number(INF), pg_image_draw_data_number(-3)));
	pg_assert_same(array('900.5', '0.3', '1200', '1, 2'), array(pg_image_draw_data_text(900.5), pg_image_draw_data_text(0.3), pg_image_draw_data_text(1200.0), pg_image_draw_data_text(array(1, '', 2))));
}

// A date label column writes its labels by the format once sorted on the stored text; the canvas's columns (a name only) keep them as stored.
function test_image_draw_data_series_writes_a_date_label_by_the_format()
{
	$rows = array(
		array('cells' => array('16' => '2026-12-17 09:30', '12' => 5)),
		array('cells' => array('16' => '2026-02-01', '12' => 3)),
		array('cells' => array('16' => 'soon', '12' => 1)),
	);
	$typed = array('16' => array('name' => 'Opened', 'type' => 'date'), '12' => array('name' => 'Revenue', 'type' => 'number'));
	$d = function ($format) {
		return pg_image_draw_data_check(array('table' => 7, 'label' => '16', 'values' => array('12'), 'sort' => 'label', 'format' => $format))['data'];
	};

	pg_assert_same(array('01.02.2026', '17.12.2026 09:30', 'soon'), pg_image_draw_data_series($d('tr'), $typed, $rows, array())['labels'], 'tr: sorted on the stored date, written 01.02.2026');
	pg_assert_same(array('Feb 1, 2026', 'Dec 17, 2026 09:30', 'soon'), pg_image_draw_data_series($d('en'), $typed, $rows, array())['labels'], 'en: Feb 1, 2026');
	pg_assert_same(array('2026-02-01', '2026-12-17 09:30', 'soon'), pg_image_draw_data_series($d('tr'), array('16' => array('name' => 'Opened'), '12' => array('name' => 'Revenue')), $rows, array())['labels'], 'a column without a type keeps the stored text');
	pg_assert_same(array('Opened', '2026-13-01'), array(pg_image_draw_data_date('Opened', 'tr'), pg_image_draw_data_date('2026-13-01', 'tr')), 'no date is written as it is');
}

// A donut with no value above zero is the empty chart; one slice below zero leaves a whole ring and no NaN; ordinary values keep their slices.
function test_image_draw_data_donut_with_nothing_above_zero()
{
	$f = image_draw_data_test_fixture();
	$data = array('table' => 7, 'kind' => 'donut', 'label' => '11', 'values' => array('12'), 'title' => 'Share');
	$rows = function ($values) {
		return array_map(function ($v, $i) {
			return array('cells' => array('11' => 'R' . $i, '12' => $v));
		}, $values, array_keys($values));
	};
	$draw = function ($values) use ($f, $data, $rows) {
		return pg_image_draw_data_layer_marks($data, 800, 450, array('columns' => $f['columns'], 'rows' => $rows($values)), $f['words'])['marks'];
	};
	$empty = $draw(array());

	pg_assert_true(image_draw_data_test_same($empty, $draw(array(0, 0, 0))), 'all zero: the empty chart');
	pg_assert_true(image_draw_data_test_same($empty, $draw(array(-5, 0, -2))), 'all below zero: the empty chart');
	pg_assert_contains('No rows to show.', json_encode($draw(array(0, 0))));

	$one = json_encode($draw(array(40, -10, 60)));
	pg_assert_true(($one !== false) && (stripos($one, 'nan') === false) && (stripos($one, 'inf') === false), 'one slice below zero: no NaN');
	pg_assert_contains('"\u2013"', $one, 'its share a dash');
	pg_assert_contains('"40 %"', $one, 'the others share the whole');
	pg_assert_contains('"60 %"', $one);
	pg_assert_true(strpos(json_encode($draw(array(40, 60))), 'No rows to show.') === false, 'ordinary values: slices, no empty line');
}

// Sorted by label as the browser's model: numbers first, then words, one order whatever the rows' order (the fixture's label_sort).
function test_image_draw_data_label_sort()
{
	$f = image_draw_data_test_fixture();

	foreach ($f['label_sort']['orders'] as $o) {
		$name = implode(', ', array_map('strval', $o['labels']));
		$rows = array();

		foreach ($o['labels'] as $label) {
			$rows[] = array('cells' => array('11' => $label, '12' => 1));
		}

		foreach (array('asc', 'desc') as $dir) {
			$d = pg_image_draw_data_check(array('table' => 7, 'label' => '11', 'values' => array('12'), 'sort' => 'label', 'dir' => $dir))['data'];
			pg_assert_same($o[$dir], pg_image_draw_data_series($d, $f['columns'], $rows, $f['words'])['labels'], $name . ' ' . $dir);
		}
	}
}

// Numbers, axis steps and the guide's values are the chart operation's.
function test_image_draw_data_matches_the_chart_guide()
{
	foreach (array(0, 7, 12.5, 999, 1234, 9999, 10000, 12345, 15250, 250000, 1234567, -1500, 999949, 999960, 1500000, 1200000000, 999500000000, 999960000000, 3400000000000, 1e15) as $n) {
		pg_assert_same(ws_canvas_chart_number($n, 'en'), pg_image_draw_data_format($n, 'en'), 'en ' . $n);
		pg_assert_same(ws_canvas_chart_number($n, 'tr'), pg_image_draw_data_format($n, 'tr'), 'tr ' . $n);
	}

	// An axis label above 10,000 keeps up to two decimals in both.
	foreach (array(12500, 250000, 1250000, 2750000000, 1e15) as $n) {
		pg_assert_same(ws_canvas_chart_number($n, 'en', 0), pg_image_draw_data_format($n, 'en', false, true), 'axis en ' . $n);
		pg_assert_same(ws_canvas_chart_number($n, 'tr', 0), pg_image_draw_data_format($n, 'tr', false, true), 'axis tr ' . $n);
	}

	pg_assert_same(array('0.25', '1,000T', '-1.5M'), array(pg_image_draw_data_format(0.25, 'en', false, true), pg_image_draw_data_format(1e15, 'en'), pg_image_draw_data_format(-1500000, 'en')));

	pg_assert_same(array('1,234.5', '1.234,56', '12,345', '0.1'), array(pg_image_draw_data_format(1234.5, 'en', true), pg_image_draw_data_format(1234.555, 'tr', true),
		pg_image_draw_data_format(12345, 'en', true), pg_image_draw_data_format(0.1, 'en', true)), 'a plain table writes every digit');

	foreach (array(0.5, 1, 7, 42, 99, 1500, 15250, 87654) as $n) {
		pg_assert_same((float) ws_canvas_chart_step($n, 5), (float) pg_image_draw_data_step($n, 5), 'step ' . $n);
	}

	$v = ws_canvas_guide_values();
	$g = pg_image_draw_data_guide();

	pg_assert_same($v['scale_base'], $g['base']);
	pg_assert_same(array($v['grid']['margin'], $v['grid']['gutter'], $v['grid']['axis_gutter']), array($g['grid']['margin'], $g['grid']['gutter'], $g['grid']['axis']));

	foreach ($g['type'] as $role => $type) {
		pg_assert_same(array($v['type'][$role]['size'], $v['type'][$role]['weight'], $v['type'][$role]['ink']), $type, 'type ' . $role);
	}

	foreach ($g['palettes'] as $theme => $palette) {
		foreach ($palette as $role => $colour) {
			pg_assert_same($v['palettes'][$theme][$role], $colour, $theme . ' ' . $role);
		}
	}

	$names = array('barMax' => 'bar_max', 'barBand' => 'bar_band', 'barRadius' => 'bar_radius', 'groupGap' => 'group_gap', 'stackGap' => 'stack_gap', 'line' => 'line', 'dot' => 'dot',
		'ring' => 'ring', 'areaMix' => 'area_mix', 'grid' => 'grid', 'baseline' => 'baseline', 'ticksMax' => 'ticks_max', 'donutOuter' => 'donut_outer', 'donutInner' => 'donut_inner');

	foreach ($names as $php => $guide) {
		pg_assert_same($v['marks'][$guide], $g['marks'][$php], 'mark ' . $guide);
	}

	$model = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js');
	pg_assert_contains('rows: 5000', $model, 'the model reads as many rows as the server');
	pg_assert_same(5000, pg_image_draw_data_max()['rows']);
}

// The plan draws a data layer only with a reader of its rows, in faces the server holds.
function test_image_draw_data_plan()
{
	$can = array('shapes' => true, 'text' => true, 'icons' => false, 'svg' => false, 'pictures' => array());
	$layer = array('type' => 'data', 'x' => 10, 'y' => 10, 'w' => 400, 'h' => 240, 'rot' => 0, 'data' => array('table' => 7, 'label' => '11', 'values' => array('12')));
	$doc = function ($l) {
		return array('artboard' => array('width' => 500, 'height' => 300, 'background' => '#ffffff'), 'layers' => array($l));
	};
	$asked = array();
	$reader = function ($table) use (&$asked) {
		$asked[] = $table;

		return array('state' => 'refused');
	};

	pg_assert_same('data', pg_image_draw_plan($doc($layer), $can)['error'], 'without a reader a data layer waits for a browser');
	pg_assert_same('data', pg_image_draw_plan($doc($layer), array('text' => false) + $can, null, 0.0, $reader)['error'], 'a host that draws no text leaves it');
	pg_assert_same('data', pg_image_draw_plan($doc($layer + array('shadow' => array('blur' => 4))), $can, null, 0.0, $reader)['error'], 'an unknown field leaves it');
	pg_assert_same('', pg_image_draw_plan($doc($layer + array('hidden' => true)), $can, null, 0.0, $reader)['error'], 'a hidden one is not read');
	pg_assert_same(array(), $asked);

	// Its labels are 600 and Roboto's bundled files have no 600: the face waits.
	$roboto = $layer;
	$roboto['data']['font'] = 'g:Roboto';
	pg_assert_same('font', pg_image_draw_plan($doc($roboto), $can, null, 0.0, $reader)['error'], 'a face the server has no file of');
	pg_assert_same(array(7), $asked, 'the rows are asked for its table');

	$two = $doc($roboto);
	$two['layers'][] = $roboto;
	$asked = array();
	pg_image_draw_plan($two, $can, null, 0.0, $reader);
	pg_assert_same(array(7), $asked, 'one table is read once a drawing');

	$item = pg_image_draw_data_item(array('kind' => 'data', 'x' => 0, 'y' => 0, 'w' => 400, 'h' => 240, 'rot' => 0, 'opacity' => 1), array('table' => 0), null);
	pg_assert_same(null, $item, 'the empty board\'s words need a face too');

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/image_draw.php');
	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_draw_data.php');", $js);
}

// The row read hands the layer columns by name and cells by id, 5000 rows at most.
function test_image_draw_data_rows_shape()
{
	$columns = array('11' => array('name' => 'Region', 'type' => 'text'), '12' => array('name' => 'Revenue', 'type' => 'number'));
	$rows = array(array('id' => 1, 'cells' => array('11' => 'North', '12' => 5)), array('id' => 2, 'cells' => null));
	$shape = ws_canvas_data_rows_shape($columns, $rows);

	pg_assert_same(array('11' => array('name' => 'Region'), '12' => array('name' => 'Revenue')), $shape['columns']);
	pg_assert_same(array(array('cells' => array('11' => 'North', '12' => 5)), array('cells' => array())), $shape['rows']);
	pg_assert_same(5000, count(ws_canvas_data_rows_shape($columns, array_fill(0, 5100, array('cells' => array())))['rows']));

	$f = image_draw_data_test_fixture();
	$drawn = pg_image_draw_data_layer_marks($f['cases'][0]['data'], $f['cases'][0]['w'], $f['cases'][0]['h'], ws_canvas_data_rows_shape($f['columns'], $f['rows']), $f['words']);
	pg_assert_true(image_draw_data_test_same($f['cases'][0]['marks'], $drawn['marks']), 'the read\'s shape is what the layer draws from');
}

// The value axis: without a value below zero the axis of 0..max as before; below zero both sides on whole steps with zero on a gridline.
function test_image_draw_data_scale()
{
	foreach (array(0.5, 7, 42, 99, 1500, 15250, 87654) as $n) {
		$sc = pg_image_draw_data_scale(0, $n, 5);
		$step = pg_image_draw_data_step($n, 5);
		$k = max(1, (int) ceil($n / $step - 1e-9));
		$k += ($n > $step * ($k - 0.25)) ? 1 : 0;

		pg_assert_same(array(0, 0, $step * $k), array($sc['below'], $sc['lo'], $sc['hi']), 'no value below zero: as before ' . $n);
	}

	$none = pg_image_draw_data_scale(0, 0, 5);
	pg_assert_same(array(1, 0, 1, 0, 1), array($none['step'], $none['lo'], $none['hi'], $none['below'], $none['above']), 'nothing above or below zero: the axis 0 to 1 in one step');
	pg_assert_same($none, pg_image_draw_data_scale(0, 1e-9, 5), 'the draw\'s floor of 1e-9 is nothing above zero');

	$sc = pg_image_draw_data_scale(-900, 1200, 5);
	pg_assert_same(array(500, 3, 3, -1500, 1500), array((int) $sc['step'], $sc['below'], $sc['above'], (int) $sc['lo'], (int) $sc['hi']), 'mixed: both sides with room for their figure');
	pg_assert_true(($sc['lo'] <= -900) && ($sc['hi'] >= 1200), 'the scale holds the minimum and the maximum');

	$sc = pg_image_draw_data_scale(-310, 1e-9, 5);
	pg_assert_same(array(100, 4, 0, -400, 0), array((int) $sc['step'], $sc['below'], $sc['above'], (int) $sc['lo'], (int) $sc['hi']), 'all below zero: no step above the zero line');

	$sc = pg_image_draw_data_scale(-0.3, 0.2, 5);
	pg_assert_true(abs($sc['lo'] / $sc['step'] + $sc['below']) < 1e-9, 'zero falls on a gridline');
}

// The browser's twin gives the same scale (M.dataScale()).
function test_image_draw_data_scale_matches_the_model()
{
	if (!function_exists('exec')) {
		return;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$pairs = array(array(0, 15250), array(0, 0), array(0, 1e-9), array(-900, 1200), array(-310, 1e-9), array(-0.3, 0.2), array(-45, 7));
	$out = array();
	@exec('node -e ' . escapeshellarg('var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . '); console.log(JSON.stringify(' . json_encode($pairs) . '.map(function (p) { return M.dataScale(p[0], p[1], 5); })));') . ' 2>&1', $out, $code);
	pg_assert_same(0, $code, implode("\n", $out));
	$js = json_decode(implode("\n", $out), true);

	foreach ($pairs as $i => $pair) {
		$php = pg_image_draw_data_scale($pair[0], $pair[1], 5);

		foreach (array('step', 'lo', 'hi', 'below', 'above') as $key) {
			pg_assert_true(abs($php[$key] - $js[$i][$key]) < 1e-9, 'scale ' . json_encode($pair) . ' ' . $key);
		}
	}
}
