<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults the bug hunt of the chart canvas operation fixed
 * (includes/workspace/canvas_chart.php): an all-zero axis, characters XML
 * does not allow, long words kept on the board and clear of the marks.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_chart.php');

// The chart of an operation as SVG, or the refusal's code.
function workspace_canvas_chart_hunt_svg($op, $channel = '')
{
	$checked = ws_canvas_chart_check($op);

	return ($checked['error'] !== '') ? $checked['error'] : ws_canvas_chart_svg($checked['chart'], $channel)['svg'];
}

// Every line of every text in a drawing, with its box by the guide's rough width of a character.
function workspace_canvas_chart_hunt_lines($svg)
{
	$dom = new DOMDocument();
	$errors = libxml_use_internal_errors(true);
	$loaded = $dom->loadXML($svg);
	libxml_clear_errors();
	libxml_use_internal_errors($errors);

	if (!$loaded) {
		return null;
	}

	$box = explode(' ', $dom->documentElement->getAttribute('viewBox'));
	$out = array();

	foreach ($dom->getElementsByTagName('text') as $text) {
		$size = (float) $text->getAttribute('font-size');
		$anchor = $text->getAttribute('text-anchor');
		$x = (float) $text->getAttribute('x');
		$y = (float) $text->getAttribute('y');
		$spans = $text->getElementsByTagName('tspan');
		$lines = array();

		if ($spans->length) {
			foreach ($spans as $span) {
				$y += (float) $span->getAttribute('dy');
				$lines[] = array($span->textContent, $y);
			}
		} else {
			$lines[] = array($text->textContent, $y);
		}

		foreach ($lines as $line) {
			$width = mb_strlen($line[0]) * $size * 0.56;
			$left = ($anchor === 'end') ? $x - $width : (($anchor === 'middle') ? $x - $width / 2 : $x);
			$out[] = array('id' => $text->getAttribute('id'), 'left' => $left, 'right' => $left + $width, 'top' => $line[1] - $size, 'bottom' => $line[1], 'board' => (float) $box[2], 'height' => (float) $box[3]);
		}
	}

	return $out;
}

// The ids of the texts that reach past the board.
function workspace_canvas_chart_hunt_outside($svg)
{
	$out = array();

	foreach (workspace_canvas_chart_hunt_lines($svg) as $line) {
		if (($line['left'] < -0.5) || ($line['right'] > $line['board'] + 0.5) || ($line['top'] < 0) || ($line['bottom'] > $line['height'])) {
			$out[] = $line['id'];
		}
	}

	return array_values(array_unique($out));
}

function workspace_canvas_chart_hunt_find($svg, $id)
{
	foreach (workspace_canvas_chart_hunt_lines($svg) as $line) {
		if ($line['id'] === $id) {
			return $line;
		}
	}

	return null;
}

function workspace_canvas_chart_hunt_axis($svg)
{
	preg_match_all('/<text id="axis[^"]*"[^>]*>([^<]*)</', $svg, $found);

	return $found[1];
}

function test_workspace_canvas_chart_hunt_all_zero_axis_counts_up()
{
	foreach (array('bar', 'stacked_bar', 'line', 'area') as $kind) {
		$axis = workspace_canvas_chart_hunt_axis(workspace_canvas_chart_hunt_svg(array('kind' => $kind, 'title' => 'Returns', 'labels' => array('Mon', 'Tue', 'Wed'), 'values' => array(0, 0, 0))));

		pg_assert_same(count($axis), count(array_unique($axis)), $kind . ' of zeros: every gridline has its own number');
		pg_assert_same('0', $axis[0], $kind . ' of zeros: the baseline is 0');
	}
}

function test_workspace_canvas_chart_hunt_words_xml_does_not_allow()
{
	$svg = workspace_canvas_chart_hunt_svg(array('kind' => 'bar', 'title' => "Sales \u{FFFE}week\u{FFFF}", 'subtitle' => "A <b> & \"quoted\" 'one'", 'labels' => array("Mon\u{FFFE}", 'Tue'), 'values' => array(1, 2)));

	pg_assert_true(workspace_canvas_chart_hunt_lines($svg) !== null, 'the drawing parses as XML');
	pg_assert_contains('Sales week', $svg, 'the title without the characters XML does not allow');
	pg_assert_contains('A &lt;b&gt; &amp; &quot;quoted&quot; &apos;one&apos;', $svg, 'markup, an ampersand and quotes written as text');

	$made = ws_canvas_from_svg($svg, '#ffffff', true, null);

	pg_assert_true(is_array($made) && !empty($made['doc']), 'the drawing becomes layers');
}

function test_workspace_canvas_chart_hunt_long_words_stay_on_the_board()
{
	$long = 'Quarterly revenue by sales region for the fiscal year compared with the year before it';
	$word = str_repeat('Supercalifragilistic', 5);

	foreach (array('card', 'slide', 'square', 'portrait', 'story') as $board) {
		foreach (array($long, $word) as $words) {
			$svg = workspace_canvas_chart_hunt_svg(array('kind' => 'bar', 'board' => $board, 'title' => mb_substr($words, 0, 120), 'subtitle' => mb_substr($words . ' ' . $words, 0, 160), 'note' => mb_substr('Source: ' . $words . ' ' . $words, 0, 160), 'labels' => array('Mon', 'Tue'), 'values' => array(1, 2)));

			pg_assert_same(array(), workspace_canvas_chart_hunt_outside($svg), $board . ': a long title, subtitle and note stay on the board');

			$title = workspace_canvas_chart_hunt_find($svg, 'title');
			$plot = workspace_canvas_chart_hunt_find($svg, 'axis');

			pg_assert_true($plot['top'] > $title['bottom'], $board . ': the plot starts below a title of several lines');
		}
	}
}

function test_workspace_canvas_chart_hunt_wrapped_title_is_one_text_layer()
{
	$svg = workspace_canvas_chart_hunt_svg(array('kind' => 'bar', 'title' => 'Quarterly revenue by sales region for the fiscal year compared with the year before it', 'labels' => array('Mon', 'Tue'), 'values' => array(1, 2)));
	$made = json_decode(json_encode(ws_canvas_from_svg($svg, '#ffffff', true, null)), true);
	$titles = array_values(array_filter($made['doc']['layers'], function ($layer) {
		return ($layer['type'] === 'text') && (strpos($layer['text'], 'Quarterly') === 0);
	}));

	pg_assert_same(1, count($titles), 'the title is one text layer');
	pg_assert_true(strpos($titles[0]['text'], "\n") !== false, 'of several lines');
}

function test_workspace_canvas_chart_hunt_long_axis_labels_stay_on_the_board()
{
	$labels = array();

	for ($i = 0; $i < 10; $i++) {
		$labels[] = 'Region number ' . $i . ' of the northern sales';
	}

	foreach (array('bar', 'line', 'area') as $kind) {
		foreach (array(array_slice($labels, 0, 2), $labels) as $some) {
			$svg = workspace_canvas_chart_hunt_svg(array('kind' => $kind, 'title' => 'Sales', 'labels' => $some, 'values' => array_slice(array(3, 5, 2, 8, 4, 6, 1, 7, 9, 5), 0, count($some))));

			pg_assert_same(array(), workspace_canvas_chart_hunt_outside($svg), $kind . ' of ' . count($some) . ' long labels: on the board');

			$shown = array_values(array_filter(workspace_canvas_chart_hunt_lines($svg), function ($line) {
				return strpos($line['id'], 'label') === 0;
			}));

			for ($i = 1; $i < count($shown); $i++) {
				pg_assert_true($shown[$i]['left'] >= $shown[$i - 1]['right'], $kind . ': label ' . $i . ' clear of the one before');
			}
		}
	}
}

function test_workspace_canvas_chart_hunt_tile_and_sparkline_words_fit()
{
	$label = 'Monthly active users of the new mobile shop across every region we sell in';
	$value = '$1,234,567,890.12 thousand';

	foreach (array('light', 'dark') as $theme) {
		$tile = workspace_canvas_chart_hunt_svg(array('kind' => 'figure_tile', 'theme' => $theme, 'label' => $label, 'value' => $value, 'delta' => '+12.4%', 'vs' => 'on the same week of the year before last', 'values' => array(1, 3, 2)));

		pg_assert_same(array(), workspace_canvas_chart_hunt_outside($tile), 'a tile\'s long words stay on its board');

		$spark = workspace_canvas_chart_hunt_svg(array('kind' => 'sparkline', 'theme' => $theme, 'label' => $label, 'value' => $value, 'values' => array(1, 3, 2)));

		pg_assert_same(array(), workspace_canvas_chart_hunt_outside($spark), 'a sparkline\'s long words stay on its board');
		preg_match('/<path id="trend" d="M([\d.]+) /', $spark, $start);

		foreach (array('label', 'figure') as $id) {
			pg_assert_true(workspace_canvas_chart_hunt_find($spark, $id)['right'] < (float) $start[1], 'a sparkline\'s ' . $id . ' ends before its trend');
		}
	}

	foreach (array('Left in cart', 'Monthly active users') as $words) {
		$short = workspace_canvas_chart_hunt_svg(array('kind' => 'sparkline', 'label' => $words, 'value' => '214', 'values' => array(1, 3, 2)));

		pg_assert_contains('font-size="20" font-weight="600" fill="#58606a">' . $words . '</text>', $short, $words . ': as it is, at the guide\'s size');
	}
}

function test_workspace_canvas_chart_hunt_donut_legend_clear_of_its_count()
{
	$labels = array('Credit and debit cards from every bank', 'Bank transfer', 'Cash on delivery');

	foreach (array('card', 'slide', 'square', 'portrait', 'story') as $board) {
		$svg = workspace_canvas_chart_hunt_svg(array('kind' => 'donut', 'board' => $board, 'title' => 'Payment methods', 'labels' => $labels, 'values' => array(1612000, 214, 98)));

		pg_assert_same(array(), workspace_canvas_chart_hunt_outside($svg), $board . ': the legend on the board');

		foreach (array('', '-2', '-3') as $n) {
			pg_assert_true(workspace_canvas_chart_hunt_find($svg, 'legend' . $n)['right'] < workspace_canvas_chart_hunt_find($svg, 'legend-count' . $n)['left'], $board . ': legend' . $n . ' ends before its count');
		}
	}
}

function test_workspace_canvas_chart_hunt_negative_zero_is_zero()
{
	$chart = ws_canvas_chart_check(array('kind' => 'bar', 'title' => 'Returns', 'labels' => array('Mon', 'Tue'), 'values' => array(-0.0, 2)))['chart'];

	pg_assert_same('0', (string) $chart['series'][0]['values'][0], 'a value of -0 is kept as 0, so PHP 7 never writes it -0');

	$tile = ws_canvas_chart_check(array('kind' => 'figure_tile', 'label' => 'Returns', 'value' => '0', 'values' => array(-0.0, 1)))['chart'];

	pg_assert_same('0', (string) $tile['values'][0], 'in a tile\'s trend too');
}
