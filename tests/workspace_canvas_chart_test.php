<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the chart canvas operation (includes/workspace/canvas_chart.php):
 * the checks and their refusals, the channel's tone of a one-series chart,
 * numbers and axis steps, each kind drawn as layers the editor's model opens
 * (run in Node), and the route and tool rows that offer it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_split.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_edit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai.php');

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_canvas.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');

// One operation of each kind, as an agent writes it.
function workspace_canvas_chart_ops()
{
	$days = array('Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun');

	return array(
		'bar'         => array('op' => 'chart', 'kind' => 'bar', 'title' => 'Sales this week', 'subtitle' => 'Daily revenue', 'labels' => $days, 'values' => array(18400, 22100, 19800, 24600, 31200, 27400, 15900), 'note' => 'Source: orders'),
		'stacked_bar' => array('op' => 'chart', 'kind' => 'stacked_bar', 'title' => 'Orders by channel', 'labels' => $days, 'series' => array(
			array('name' => 'Site', 'values' => array(42, 51, 47, 58, 66, 61, 38)), array('name' => 'Market', 'values' => array(18, 22, 25, 21, 30, 34, 26)), array('name' => 'Store', 'values' => array(9, 12, 10, 14, 17, 15, 11)))),
		'line'        => array('op' => 'chart', 'kind' => 'line', 'theme' => 'dark', 'title' => 'Visitors', 'labels' => array('W1', 'W2', 'W3', 'W4', 'W5'), 'series' => array(
			array('name' => 'This year', 'values' => array(8200, 8900, 8600, 9400, 10100)), array('name' => 'Last year', 'values' => array(7400, 7600, 7900, 7700, 8300)))),
		'area'        => array('op' => 'chart', 'kind' => 'area', 'board' => 'slide', 'title' => 'Stock value', 'labels' => array('May', 'Jun', 'Jul'), 'values' => array(412000, 398000, 431000)),
		'donut'       => array('op' => 'chart', 'kind' => 'donut', 'board' => 'square', 'title' => 'Payment methods', 'labels' => array('Card', 'Transfer', 'Cash', 'Other'), 'values' => array(612, 214, 98, 41)),
		'sparkline'   => array('op' => 'chart', 'kind' => 'sparkline', 'label' => 'Left in cart', 'value' => '214', 'values' => array(180, 192, 176, 201, 214)),
		'figure_tile' => array('op' => 'chart', 'kind' => 'figure_tile', 'theme' => 'dark', 'label' => 'Revenue this week', 'value' => '$159,400', 'delta' => '+12.4%', 'vs' => 'on last week', 'values' => array(98, 104, 101, 112, 159)),
	);
}

// Runs a script with the editor's model as M; its JSON, null without Node.
function workspace_canvas_chart_node($script)
{
	$out = array();
	$code = 1;

	if (!function_exists('exec')) {
		return null;
	}

	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgcanvaschart');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n" . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$json = ($code === 0) ? json_decode(implode("\n", $out), true) : null;

	pg_assert_true(is_array($json), ($code === 0) ? 'node ran' : implode("\n", $out));

	return $json;
}

// A one-layer canvas to draw on.
function workspace_canvas_chart_doc()
{
	$made = ws_canvas_from_svg('<svg xmlns="http://www.w3.org/2000/svg" width="400" height="200"><rect width="400" height="200" fill="#123456"/></svg>', '#ffffff', false, null);

	return json_decode(json_encode($made['doc']), true);
}

function test_workspace_canvas_chart_check_defaults_and_refusals()
{
	$ops = workspace_canvas_chart_ops();
	$bar = ws_canvas_chart_check($ops['bar']);

	pg_assert_same('', $bar['error']);
	pg_assert_same(array('light', 'en', 'card', 1200, 675), array($bar['chart']['theme'], $bar['chart']['format'], $bar['chart']['board']['name'], $bar['chart']['board']['width'], $bar['chart']['board']['height']), 'defaults');
	pg_assert_same('figure_tile', ws_canvas_chart_check($ops['figure_tile'])['chart']['board']['name'], 'a tile has its own board');

	$refused = array(
		'chart_kind'  => array('kind' => 'pie'),
		'chart_theme' => array('theme' => 'blue'),
		'chart_board' => array('board' => 'figure_tile'),
		'chart_words' => array('title' => ''),
		'chart_data'  => array('values' => array(1, 2)),
	);

	foreach ($refused as $code => $change) {
		pg_assert_same($code, ws_canvas_chart_check(array_merge($ops['bar'], $change))['error'], $code);
		pg_assert_true(ws_canvas_edit_error_text($code) !== '', $code . ' has its words');
	}

	pg_assert_same('chart_data', ws_canvas_chart_check(array_merge($ops['bar'], array('values' => array(1, 2, 3, 4, 5, 6, -1))))['error'], 'no negative value');
	pg_assert_same('chart_data', ws_canvas_chart_check(array_merge($ops['bar'], array('values' => array(1, 2, 3, 4, 5, 6, '7'))))['error'], 'numbers only');
	pg_assert_same('chart_data', ws_canvas_chart_check(array_merge($ops['bar'], array('highlight' => 7)))['error'], 'a highlight inside the labels');
	pg_assert_same('chart_board', ws_canvas_chart_check(array_merge($ops['sparkline'], array('board' => 'card')))['error'], 'a strip stays a strip');
	pg_assert_same('chart_data', ws_canvas_chart_check(array_merge($ops['donut'], array('series' => array(array('values' => array(1, 1, 1, 1)), array('values' => array(1, 1, 1, 1))))))['error'], 'a donut is one series');
	pg_assert_same('chart_words', ws_canvas_chart_check(array_merge($ops['figure_tile'], array('value' => '')))['error'], 'a tile needs its value');
}

function test_workspace_canvas_chart_tone_of_the_channel()
{
	$v = ws_canvas_guide_values();

	foreach ($v['palettes'] as $board => $p) {
		pg_assert_same($p['series'][0], ws_canvas_chart_tone('', $p), $board . ': no channel colour, the guide\'s first');
		pg_assert_same($p['series'][0], ws_canvas_chart_tone('red', $p), $board . ': no colour code, the guide\'s first');

		foreach (ws_palette_hexes() as $hex) {
			$tone = ws_canvas_chart_tone($hex, $p);

			pg_assert_true(ws_canvas_chart_contrast($tone, $p['background']) >= 3, $board . ' ' . $hex . ' reads as a mark (' . $tone . ')');

			if (ws_canvas_chart_contrast($hex, $p['background']) >= 3) {
				pg_assert_same($hex, $tone, $board . ' ' . $hex . ' kept as it is');
			}
		}
	}

	$dark = ws_canvas_chart_tone('#3f4a5a', $v['palettes']['dark']);
	$lab = ws_canvas_chart_oklab($dark);
	$from = ws_canvas_chart_oklab('#3f4a5a');

	pg_assert_true($lab[0] > $from[0], 'lightened on a dark board');
	pg_assert_true(abs(atan2($lab[2], $lab[1]) - atan2($from[2], $from[1])) < 0.2, 'its own hue');
	pg_assert_same('#5892ea', ws_canvas_chart_hex(ws_canvas_chart_oklab('#5892ea')), 'OKLab there and back');
}

function test_workspace_canvas_chart_numbers_and_steps()
{
	pg_assert_same('31.2K', ws_canvas_chart_number(31200, 'en'));
	pg_assert_same('31,2 B', ws_canvas_chart_number(31200, 'tr'));
	pg_assert_same('9,900', ws_canvas_chart_number(9900, 'en'));
	pg_assert_same('9.900', ws_canvas_chart_number(9900, 'tr'));
	pg_assert_same('40K', ws_canvas_chart_number(40000, 'en'));
	pg_assert_same(10000.0, ws_canvas_chart_step(31200, 5));
	pg_assert_same(20.0, ws_canvas_chart_step(66, 5));
	pg_assert_same(2.5, ws_canvas_chart_step(12, 5));
}

// One suffix per step of a thousand, the carry into the next step and the operation's limit.
function test_workspace_canvas_chart_numbers_past_thousands()
{
	$table = array(
		array(31200, '31.2K', '31,2 B'),
		array(1500000, '1.5M', '1,5 Mn'),
		array(1200000000, '1.2B', '1,2 Mr'),
		array(3400000000000, '3.4T', '3,4 Tn'),
		array(9999, '9,999', '9.999'),
		array(10000, '10K', '10 B'),
		array(999949, '999.9K', '999,9 B'),
		array(999960, '1M', '1 Mn'),
		array(999500000000, '999.5B', '999,5 Mr'),
		array(999960000000, '1T', '1 Tn'),
		array(1e15, '1,000T', '1.000 Tn'),
		array(1234567, '1.2M', '1,2 Mn'),
	);

	foreach ($table as $row) {
		pg_assert_same($row[1], ws_canvas_chart_number($row[0], 'en'), 'en ' . $row[0]);
		pg_assert_same($row[2], ws_canvas_chart_number($row[0], 'tr'), 'tr ' . $row[0]);
	}

	// An axis label keeps the decimals its step needs, two at most, without trailing noughts.
	pg_assert_same(array('250K', '500K', '750K', '1M', '1.25M', '1.5M'), array_map(function ($n) {
		return ws_canvas_chart_number($n, 'en', 0);
	}, array(250000, 500000, 750000, 1000000, 1250000, 1500000)));
	pg_assert_same('1,25 Mn', ws_canvas_chart_number(1250000, 'tr', 0));
	pg_assert_same('12.5K', ws_canvas_chart_number(12500, 'en', 0));
	pg_assert_same('0.25', ws_canvas_chart_number(0.25, 'en', 2), 'below 10,000 the step\'s decimals');
}

// The axis texts of a drawn chart: [x, words], in the board's base units.
function workspace_canvas_chart_axis_texts($svg)
{
	preg_match_all('/<text id="axis[^"]*" x="([0-9.\-]+)"[^>]*>([^<]*)<\/text>/', $svg, $m, PREG_SET_ORDER);

	return array_map(function ($one) {
		return array((float) $one[1], html_entity_decode($one[2], ENT_QUOTES | ENT_XML1, 'UTF-8'));
	}, $m);
}

function test_workspace_canvas_chart_big_values_stay_on_the_board()
{
	$v = ws_canvas_guide_values();
	$x0 = $v['grid']['margin'] + $v['grid']['axis_gutter'];
	$em = $v['type']['axis']['size'] * 0.6;

	$chart = ws_canvas_chart_check(array('op' => 'chart', 'kind' => 'bar', 'title' => 'Turnover', 'labels' => array('2024', '2025'), 'values' => array(1000000, 1200000)))['chart'];
	$words = array_column(workspace_canvas_chart_axis_texts(ws_canvas_chart_svg($chart)['svg']), 1);

	pg_assert_contains('1.25M', $words, 'a step of 250K keeps two decimals');
	pg_assert_same(array('0', '250K', '500K', '750K', '1M', '1.25M', '1.5M'), $words, 'an axis up to 1.5 million');

	foreach (array('en', 'tr') as $format) {
		foreach (array(array(1e15, 999500000000), array(1200000000, 1500000000)) as $values) {
			$chart = ws_canvas_chart_check(array('op' => 'chart', 'kind' => 'bar', 'title' => 'Turnover', 'labels' => array('2024', '2025'), 'values' => $values, 'format' => $format))['chart'];
			$svg = ws_canvas_chart_svg($chart)['svg'];
			$texts = workspace_canvas_chart_axis_texts($svg);

			pg_assert_true(count($texts) >= 3, $format . ': axis labels drawn');

			foreach ($texts as $text) {
				pg_assert_true($text[0] < $x0, $format . ': ' . $text[1] . ' left of the plot');
				pg_assert_true($text[0] - mb_strlen($text[1]) * $em >= 0, $format . ': ' . $text[1] . ' inside the board');
			}
		}

		pg_assert_true(strpos($svg, ($format === 'tr') ? '>1,5 Mr<' : '>1.5B<') !== false, $format . ': the highest bar\'s value');
	}

	pg_assert_same('1,000T', ws_canvas_chart_number(1e15, 'en'), 'the longest en label');
	pg_assert_same('999,5 Mr', ws_canvas_chart_number(999500000000, 'tr'), 'a long tr label');
}

function test_workspace_canvas_chart_each_kind_is_drawn()
{
	$v = ws_canvas_guide_values();

	foreach (workspace_canvas_chart_ops() as $kind => $op) {
		$edited = ws_canvas_edit_apply(workspace_canvas_chart_doc(), array($op), null, null, '#3e8a7a');

		pg_assert_same('', $edited['error'], $kind . ' drawn');

		if ($edited['error'] !== '') {
			continue;
		}

		$doc = $edited['doc'];
		$chart = ws_canvas_chart_check($op)['chart'];
		$p = $v['palettes'][$chart['theme']];

		pg_assert_same(array($chart['board']['width'], $chart['board']['height'], $p['background']), array($doc['artboard']['width'], $doc['artboard']['height'], $doc['artboard']['background']), $kind . ': the board');

		$texts = array_values(array_filter($doc['layers'], function ($layer) {
			return $layer['type'] === 'text';
		}));

		pg_assert_true(count($texts) >= 2, $kind . ': its words are text layers');

		foreach ($texts as $text) {
			pg_assert_same('g:Inter', $text['font'], $kind . ': ' . $text['text'] . ' in the guide\'s font');
			pg_assert_contains((int) $text['weight'], array(300, 400, 500, 600, 700, 800, 900), $kind . ': a weight the editor keeps');
		}

		pg_assert_true(count($doc['layers']) <= 200, $kind . ': a sensible number of layers');

		$svg = ws_canvas_chart_svg($chart, '#3e8a7a')['svg'];
		$one = in_array($kind, array('bar', 'area', 'sparkline', 'figure_tile'), true);

		pg_assert_same($one, strpos($svg, ws_canvas_chart_tone('#3e8a7a', $p)) !== false, $kind . ': the channel\'s tone only for one series');
		pg_assert_false(strpos($svg, 'opacity') !== false, $kind . ': solid colours');
	}
}

function test_workspace_canvas_chart_layers_open_in_the_editor_model()
{
	$docs = array();

	foreach (workspace_canvas_chart_ops() as $kind => $op) {
		$doc = ws_canvas_edit_apply(workspace_canvas_chart_doc(), array($op))['doc'];
		$docs[$kind] = array('doc' => $doc, 'layers' => count($doc['layers']));
	}

	$node = workspace_canvas_chart_node('var docs = ' . json_encode($docs) . ', out = {};' . "\n"
		. 'Object.keys(docs).forEach(function (k) { var d = M.canvasOpenDoc(docs[k].doc); out[k] = d ? d.layers.length : -1; });' . "\n"
		. 'console.log(JSON.stringify(out));');

	if (!is_array($node)) {
		return;
	}

	foreach ($docs as $kind => $row) {
		pg_assert_same($row['layers'], $node[$kind], $kind . ': the model opens every layer');
	}
}

function test_workspace_canvas_chart_redraw_changes_the_data()
{
	$op = workspace_canvas_chart_ops()['bar'];
	$first = ws_canvas_edit_apply(workspace_canvas_chart_doc(), array($op))['doc'];
	$op['values'][6] = 40000;
	$op['title'] .= ' (edited)';
	$second = ws_canvas_edit_apply($first, array($op))['doc'];
	$words = array_column(array_filter($second['layers'], function ($layer) {
		return $layer['type'] === 'text';
	}), 'text');

	pg_assert_contains('Sales this week (edited)', $words, 'the new title');
	pg_assert_contains('40K', $words, 'the axis reaches the new top');
	pg_assert_contains('40K', $words, 'and the new highest bar is labelled');
}

function test_workspace_canvas_chart_routes_and_tools_offer_it()
{
	$routes = array_column(ws_canvas_api_routes(), null, 'id');
	$edit = array_column($routes['workspace.messages.canvas.edit']['params'], null, 'name');

	foreach (array('kind', 'theme', 'board', 'title', 'subtitle', 'note', 'labels', 'values', 'series', 'highlight', 'label', 'value', 'delta', 'vs', 'format') as $key) {
		pg_assert_true(isset($edit['operations']['of'][$key]), 'the operation list declares ' . $key);
	}

	pg_assert_contains('chart (kind', api_openapi_operation_description($routes['workspace.messages.canvas.edit']));
	pg_assert_contains('chart (the chart parameter', $edit['operations']['description'], 'the tool points at the chart parameter');
	pg_assert_contains('chart', ws_canvas_edit_ops());

	$tools = array();

	ws_canvas_ai_tools(function ($name, $description) use (&$tools) {
		$tools[$name] = $description;

		return $name;
	});

	pg_assert_contains('chart (kind', $tools['edit_canvas']);
}

function test_workspace_canvas_chart_drawn_on_create_and_by_assistants()
{
	$routes = array_column(ws_canvas_api_routes(), null, 'id');
	$create = array_column($routes['workspace.channels.canvases.create']['params'], null, 'name');

	pg_assert_same('object', $create['chart']['type'], 'create takes a chart');
	pg_assert_contains('chart (kind', $create['chart']['description']);

	$op = workspace_canvas_chart_ops()['bar'];
	unset($op['op']);

	pg_assert_same(null, ws_canvas_ai_chart(null), 'no chart given');
	pg_assert_same('bar', ws_canvas_ai_chart(json_encode($op))['kind'], 'a JSON object in a string');
	pg_assert_same(ws_canvas_edit_error_text('chart_kind'), ws_canvas_ai_chart('{"kind": "pie"}')['error']);
	pg_assert_same(ws_canvas_edit_error_text('chart_kind'), ws_canvas_ai_chart('not json')['error']);
	pg_assert_contains('channel it is drawn in', ws_canvas_guide_text(), 'the guide says a one-series chart takes the channel\'s colour');
}

function test_workspace_canvas_chart_channel_tone_of_a_row()
{
	pg_assert_same('', ws_canvas_chart_channel_tone(array()), 'no colour');
	pg_assert_same('', ws_canvas_chart_channel_tone(array('color' => 0)), 'none chosen');
	pg_assert_same(ws_palette_hex(11), ws_canvas_chart_channel_tone(array('color' => '11')), 'its place in the palette');
	pg_assert_same('#6b5ca5', ws_canvas_chart_channel_tone(array('color' => '#6B5CA5')), 'a colour code');
}

function test_workspace_canvas_chart_leaves_room_above_the_top_value()
{
	$op = workspace_canvas_chart_ops()['bar'];
	$op['values'][6] = 40000;
	$svg = ws_canvas_chart_svg(ws_canvas_chart_check($op)['chart'])['svg'];

	pg_assert_contains('>50K</text>', $svg, 'a step above a top value of 40K');

	$op['values'][6] = 15900;
	$svg = ws_canvas_chart_svg(ws_canvas_chart_check($op)['chart'])['svg'];

	pg_assert_contains('>40K</text>', $svg, '31.2K keeps its axis to 40K');
	pg_assert_false(strpos($svg, '>50K</text>') !== false, 'with no step to spare');
}

function test_workspace_canvas_chart_line_widths()
{
	$v = ws_canvas_guide_values();
	$line = ws_canvas_chart_svg(ws_canvas_chart_check(workspace_canvas_chart_ops()['line'])['chart'])['svg'];
	$tile = ws_canvas_chart_svg(ws_canvas_chart_check(workspace_canvas_chart_ops()['figure_tile'])['chart'])['svg'];

	pg_assert_contains('stroke-width="' . $v['marks']['line'] . '"', $line, 'a line on a card board');
	pg_assert_contains('stroke-width="' . $v['marks']['trend_line'] . '"', $tile, 'a tile\'s trend on its own board');
	pg_assert_true($v['marks']['line'] === 2 * $v['marks']['trend_line'], 'a card shown at half size reads as wide as the tile\'s trend');
}

// The texts of a drawing that reach past its viewBox, by the guide's rough width of a character.
function workspace_canvas_chart_texts_outside($svg)
{
	preg_match('/viewBox="0 0 ([\d.]+) ([\d.]+)"/', $svg, $box);
	preg_match_all('/<text id="([^"]+)" x="([-\d.]+)" y="([-\d.]+)"[^>]*font-size="(\d+)"[^>]*?(?: text-anchor="(\w+)")?>([^<]*)</', $svg, $found, PREG_SET_ORDER);
	$out = array();

	foreach ($found as $t) {
		$width = mb_strlen(html_entity_decode($t[6], ENT_QUOTES | ENT_XML1, 'UTF-8')) * $t[4] * 0.56;
		$anchor = $t[5] ?? '';
		$left = ($anchor === 'end') ? $t[2] - $width : (($anchor === 'middle') ? $t[2] - $width / 2 : (float) $t[2]);

		if (($left < 0) || ($left + $width > $box[1]) || ($t[3] > $box[2]) || ($t[3] - $t[4] < 0)) {
			$out[] = $t[1];
		}
	}

	return $out;
}

function test_workspace_canvas_chart_donut_legend_stays_on_the_board()
{
	foreach (array('card', 'slide', 'square', 'portrait', 'story') as $board) {
		foreach (array(array(), array('subtitle' => 'Last 30 days', 'note' => 'Source: orders')) as $words) {
			$op = array_merge(array('kind' => 'donut', 'board' => $board, 'title' => 'Payment methods', 'labels' => array('Card', 'Transfer', 'Cash', 'Wallet', 'Gift', 'Other'), 'values' => array(612, 214, 98, 41, 20, 12)), $words);
			$svg = ws_canvas_chart_svg(ws_canvas_chart_check($op)['chart'])['svg'];

			pg_assert_same(array(), workspace_canvas_chart_texts_outside($svg), $board . (($words !== array()) ? ' with a subtitle and a note' : '') . ': every word on the board');
		}
	}
}

function test_workspace_canvas_chart_series_legend_wraps_on_the_board()
{
	$series = array();

	foreach (array('Online store', 'Marketplace', 'Retail shops', 'Wholesale', 'Phone orders') as $name) {
		$series[] = array('name' => $name, 'values' => array(12, 18, 15));
	}

	foreach (array('line', 'bar', 'stacked_bar') as $kind) {
		foreach (array('card', 'square', 'story') as $board) {
			$op = array('kind' => $kind, 'board' => $board, 'title' => 'Orders by channel', 'labels' => array('Jan', 'Feb', 'Mar'), 'series' => $series);
			$svg = ws_canvas_chart_svg(ws_canvas_chart_check($op)['chart'])['svg'];

			pg_assert_same(array(), workspace_canvas_chart_texts_outside($svg), $kind . ' on ' . $board . ': every legend entry on the board');
			preg_match_all('/<text id="legend(?:-\d+)?" x="[\d.]+" y="([\d.]+)"/', $svg, $legend);
			pg_assert_true(max(array_map('floatval', $legend[1])) + 20 < workspace_canvas_chart_plot_top($svg), $kind . ' on ' . $board . ': the plot starts under the legend');
		}
	}
}

// The top gridline of a drawing.
function workspace_canvas_chart_plot_top($svg)
{
	preg_match_all('/<rect id="grid(?:-\d+)?" x="[\d.]+" y="([\d.]+)"/', $svg, $grid);

	return min(array_map('floatval', $grid[1]));
}

// The two angles (from the donut's centre) an SVG arc between two points sweeps through, by its flags.
function workspace_canvas_chart_slice_arcs($d)
{
	preg_match_all('/A([\d.]+) [\d.]+ 0 (\d) (\d) ([-\d.]+) ([-\d.]+)/', $d, $arcs, PREG_SET_ORDER);

	return array_map(function ($a) {
		return array('large' => (int) $a[2], 'sweep' => (int) $a[3]);
	}, $arcs);
}

function test_workspace_canvas_chart_donut_slices_keep_their_shape()
{
	$v = ws_canvas_guide_values();

	foreach (array(array(1000, 1), array(502, 498), array(498, 502), array(1, 1, 1000)) as $values) {
		$labels = array_slice(array('A', 'B', 'C'), 0, count($values));
		$svg = ws_canvas_chart_svg(ws_canvas_chart_check(array('kind' => 'donut', 'title' => 'Share', 'labels' => $labels, 'values' => $values))['chart'])['svg'];
		preg_match_all('/<path id="slice(?:-\d+)?" d="M([-\d.]+) ([-\d.]+)A[^L]* ([-\d.]+) ([-\d.]+)L([-\d.]+) ([-\d.]+)A[^Z]* ([-\d.]+) ([-\d.]+)Z/', $svg, $slices, PREG_SET_ORDER);
		preg_match('/<text id="total" x="([\d.]+)" y="([\d.]+)"/', $svg, $total);
		$cx = (float) $total[1];
		$cy = (float) $total[2] - 20;
		pg_assert_same(count($values), count($slices), implode('/', $values) . ': one slice each');

		foreach ($slices as $k => $slice) {
			$share = $values[$k] / array_sum($values);
			$turn = function ($x1, $y1, $x2, $y2) use ($cx, $cy) {
				$t = atan2($y2 - $cy, $x2 - $cx) - atan2($y1 - $cy, $x1 - $cx);

				return ($t < 0) ? $t + 2 * M_PI : $t;
			};
			$outer = $turn($slice[1], $slice[2], $slice[3], $slice[4]);
			$inner = $turn($slice[7], $slice[8], $slice[5], $slice[6]);
			$arcs = workspace_canvas_chart_slice_arcs($slice[0]);

			pg_assert_true(abs($outer - 2 * M_PI * $share) < 0.05, implode('/', $values) . ' slice ' . $k . ': the outer arc runs forward through its share');
			pg_assert_true(abs($inner - 2 * M_PI * $share) < 0.08, implode('/', $values) . ' slice ' . $k . ': the inner arc runs back through its share');
			pg_assert_same(array((int) ($outer > M_PI), (int) ($inner > M_PI)), array($arcs[0]['large'], $arcs[1]['large']), implode('/', $values) . ' slice ' . $k . ': each arc\'s large flag fits its turn');
		}
	}
}

// The axis labels of a drawing, bottom up.
function workspace_canvas_chart_axis_words($svg)
{
	preg_match_all('/<text id="axis(?:-\d+)?"[^>]*>([^<]*)</', $svg, $found);

	return $found[1];
}

function test_workspace_canvas_chart_axis_writes_its_steps_exactly()
{
	$svg = ws_canvas_chart_svg(ws_canvas_chart_check(array('kind' => 'bar', 'title' => 'Rate', 'labels' => array('A', 'B'), 'values' => array(1.2, 0.5)))['chart'])['svg'];
	pg_assert_same(array('0', '0.25', '0.50', '0.75', '1.00', '1.25', '1.50'), workspace_canvas_chart_axis_words($svg), 'steps of a quarter keep two decimals');

	$svg = ws_canvas_chart_svg(ws_canvas_chart_check(array('kind' => 'line', 'title' => 'Rate', 'format' => 'tr', 'labels' => array('A', 'B'), 'values' => array(0.04, 0.03)))['chart'])['svg'];
	pg_assert_same(array('0', '0,01', '0,02', '0,03', '0,04', '0,05'), workspace_canvas_chart_axis_words($svg), 'small steps in the tr format');

	$svg = ws_canvas_chart_svg(ws_canvas_chart_check(workspace_canvas_chart_ops()['bar'])['chart'])['svg'];
	pg_assert_same(array('0', '10K', '20K', '30K', '40K'), workspace_canvas_chart_axis_words($svg), 'whole steps as before');
}

function test_workspace_canvas_chart_small_values_keep_their_figures()
{
	pg_assert_same('0.012', ws_canvas_chart_number(0.012, 'en'), 'a rate below one keeps two figures');
	pg_assert_same('0,05', ws_canvas_chart_number(0.05, 'tr'));
	pg_assert_same('0.25', ws_canvas_chart_number(0.25, 'en'));
	pg_assert_same('0.33', ws_canvas_chart_number(1 / 3, 'en'));
	pg_assert_same('2.5', ws_canvas_chart_number(2.5, 'en'), 'one decimal from one up, as before');
	pg_assert_same('0', ws_canvas_chart_number(0, 'en'));
	pg_assert_same('1', ws_canvas_chart_number(0.999, 'en'), 'a value that rounds to a whole number has no decimal');
	pg_assert_same('10K', ws_canvas_chart_number(9999.96, 'en'), 'a value that rounds to 10,000 is written in thousands');

	$svg = ws_canvas_chart_svg(ws_canvas_chart_check(array('kind' => 'bar', 'title' => 'Conversion', 'labels' => array('Mon', 'Tue'), 'values' => array(0.012, 0.034)))['chart'])['svg'];
	pg_assert_contains('>0.034</text>', $svg, 'the highest bar\'s value is written as given');
}

function test_workspace_canvas_chart_tile_reads_every_minus_as_a_fall()
{
	$p = ws_canvas_guide_values()['palettes']['dark'];

	foreach (array('-4%' => 'down', "\u{2212}4%" => 'down', "\u{2013}4%" => 'down', ' -4%' => 'down', '+4%' => 'up', '4%' => 'up') as $delta => $way) {
		$op = array_merge(workspace_canvas_chart_ops()['figure_tile'], array('delta' => $delta));
		$svg = ws_canvas_chart_svg(ws_canvas_chart_check($op)['chart'])['svg'];

		pg_assert_contains('<path id="delta-arrow" d="M40 ' . (($way === 'down') ? '194' : '206') . 'L', $svg, json_encode($delta) . ': the arrow points ' . $way);
		pg_assert_true(preg_match('/<text id="delta"[^>]*fill="' . $p[$way] . '"/', $svg) === 1, json_encode($delta) . ': written in the ' . $way . ' colour');
	}
}

function test_workspace_canvas_chart_axis_labels_never_overlap()
{
	$labels = array();
	$values = array();

	for ($i = 1; $i <= 30; $i++) {
		$labels[] = 'Day ' . $i;
		$values[] = 100 + $i;
	}

	foreach (array('bar', 'line') as $kind) {
		foreach (array('card', 'square') as $board) {
			$svg = ws_canvas_chart_svg(ws_canvas_chart_check(array('kind' => $kind, 'board' => $board, 'title' => 'Orders', 'labels' => $labels, 'values' => $values))['chart'])['svg'];
			preg_match_all('/<text id="label(?:-\d+)?" x="([\d.]+)"[^>]*font-size="(\d+)"[^>]*>([^<]*)</', $svg, $found, PREG_SET_ORDER);
			$right = -1;

			pg_assert_true(count($found) >= 2, $kind . ' on ' . $board . ': labels are written');

			foreach ($found as $t) {
				$half = mb_strlen($t[3]) * $t[2] * 0.56 / 2;
				pg_assert_true($t[1] - $half > $right, $kind . ' on ' . $board . ': ' . $t[3] . ' clear of the label before it');
				$right = $t[1] + $half;
			}
		}
	}
}

function test_workspace_canvas_chart_highlight_by_its_label()
{
	$op = workspace_canvas_chart_ops()['bar'];
	$checked = ws_canvas_chart_check(array_merge($op, array('highlight' => 'Wed')));

	pg_assert_same('', $checked['error'], 'a highlight named by its label');
	pg_assert_same(2, $checked['chart']['highlight'], 'the label\'s place');
	pg_assert_contains('>19.8K</text>', ws_canvas_chart_svg($checked['chart'])['svg'], 'its value is written');
	pg_assert_same('chart_data', ws_canvas_chart_check(array_merge($op, array('highlight' => 'Holiday')))['error'], 'a label the chart does not have');
	pg_assert_same(4, ws_canvas_chart_check(array_merge($op, array('highlight' => 4)))['chart']['highlight'], 'a place as before');
}
