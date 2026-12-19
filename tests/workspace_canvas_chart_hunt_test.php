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
			$width = workspace_canvas_chart_hunt_ems($line[0]) * $size;
			$left = ($anchor === 'end') ? $x - $width : (($anchor === 'middle') ? $x - $width / 2 : $x);
			$out[] = array('id' => $text->getAttribute('id'), 'left' => $left, 'right' => $left + $width, 'top' => $line[1] - $size, 'bottom' => $line[1], 'board' => (float) $box[2], 'height' => (float) $box[3]);
		}
	}

	return $out;
}

// The width of words in em: 0.56 a character, a wide (East Asian Wide or Fullwidth) character 1.
function workspace_canvas_chart_hunt_ems($words)
{
	$wide = preg_match_all('/[\x{1100}-\x{115F}\x{2E80}-\x{303E}\x{3041}-\x{33FF}\x{3400}-\x{4DBF}\x{4E00}-\x{9FFF}\x{AC00}-\x{D7A3}\x{F900}-\x{FAFF}\x{FF01}-\x{FF60}]/u', $words);

	return (mb_strlen($words) - $wide) * 0.56 + $wide;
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

function test_workspace_canvas_chart_hunt_long_head_keeps_the_plot()
{
	$title = mb_substr(str_repeat('Revenue by month and region ', 5), 0, 120);
	$subtitle = mb_substr(str_repeat('Every store in every region, net of returns and discounts ', 3), 0, 160);
	$note = mb_substr(str_repeat('Source: the shop orders table, read on the first of the month ', 3), 0, 160);

	foreach (array('card', 'slide', 'square', 'portrait', 'story') as $board) {
		foreach (array('bar', 'stacked_bar', 'line', 'area') as $kind) {
			$series = ($kind === 'stacked_bar') ? array('series' => array(array('name' => 'North', 'values' => array(1, 2, 3)), array('name' => 'South', 'values' => array(2, 1, 1)))) : array('values' => array(1, 2, 3));
			$svg = workspace_canvas_chart_hunt_svg(array('kind' => $kind, 'board' => $board, 'title' => $title, 'subtitle' => $subtitle, 'note' => $note, 'labels' => array('a', 'b', 'c')) + $series);
			preg_match_all('/<text id="axis[^"]*" x="[^"]*" y="([^"]*)"/', $svg, $axis);
			$ys = array_map('floatval', $axis[1]);

			for ($i = 1; $i < count($ys); $i++) {
				pg_assert_true($ys[$i - 1] - $ys[$i] >= 30, $board . ' ' . $kind . ': axis label ' . $i . ' at least 30 above the one before (' . implode(', ', $ys) . ')');
			}

			pg_assert_same(array(), workspace_canvas_chart_hunt_outside($svg), $board . ' ' . $kind . ': the head stays on the board');
			pg_assert_true(workspace_canvas_chart_hunt_find($svg, 'subtitle')['bottom'] < min($ys) - 18, $board . ' ' . $kind . ': the plot starts below the subtitle');
		}

		$donut = workspace_canvas_chart_hunt_svg(array('kind' => 'donut', 'board' => $board, 'title' => $title, 'subtitle' => $subtitle, 'note' => $note, 'labels' => array('a', 'b', 'c', 'd', 'e', 'f'), 'values' => array(6, 5, 4, 3, 2, 1)));

		pg_assert_true(!preg_match('/A-|font-size="-/', $donut), $board . ': no negative radius or font size');
		pg_assert_same(array(), workspace_canvas_chart_hunt_outside($donut), $board . ': the donut\'s words stay on the board');
		preg_match('/<path id="slice" d="M[^A]*A([-\d.]+) /', $donut, $radius);
		pg_assert_true((float) $radius[1] >= 95, $board . ': the donut keeps at least half its radius');

		$top = workspace_canvas_chart_hunt_find($donut, 'subtitle')['bottom'];

		foreach (workspace_canvas_chart_hunt_lines($donut) as $line) {
			if (in_array($line['id'], array('total', 'legend'), true)) {
				pg_assert_true($line['top'] > $top, $board . ': the donut\'s ' . $line['id'] . ' below the subtitle');
			}
		}
	}
}

function test_workspace_canvas_chart_hunt_short_head_is_not_cut()
{
	$svg = workspace_canvas_chart_hunt_svg(array('kind' => 'bar', 'board' => 'card', 'title' => 'Quarterly revenue by sales region for the fiscal year compared with the year before it', 'subtitle' => 'Net of returns', 'note' => 'Source: orders', 'labels' => array('a', 'b'), 'values' => array(1, 2)));

	pg_assert_true(strpos($svg, "\u{2026}") === false, 'a title of two lines is not cut');
	pg_assert_contains('compared with the year before it</tspan>', $svg, 'its last words are written');
}

function test_workspace_canvas_chart_hunt_wide_characters_stay_on_the_board()
{
	$title = mb_substr(str_repeat('四半期売上高地域別', 7), 0, 60);
	$labels = array('東京都と神奈川県の全店舗合計売上高', '大阪', '名古屋', '福岡', '札幌支店と東北地方の全店舗合計売上');

	foreach (array('card', 'square') as $board) {
		foreach (array('bar', 'line') as $kind) {
			$svg = workspace_canvas_chart_hunt_svg(array('kind' => $kind, 'board' => $board, 'title' => $title, 'subtitle' => '서울과 부산의 모든 매장 순매출', 'labels' => $labels, 'values' => array(5, 3, 2, 2, 4)));

			pg_assert_same(array(), workspace_canvas_chart_hunt_outside($svg), $board . ' ' . $kind . ': a CJK title and edge labels stay on the board');
		}

		$donut = workspace_canvas_chart_hunt_svg(array('kind' => 'donut', 'board' => $board, 'title' => '支払方法', 'labels' => $labels, 'values' => array(1612000, 214, 98, 5, 4)));

		pg_assert_same(array(), workspace_canvas_chart_hunt_outside($donut), $board . ': a CJK donut legend stays on the board');
		pg_assert_true(workspace_canvas_chart_hunt_find($donut, 'legend')['right'] < workspace_canvas_chart_hunt_find($donut, 'legend-count')['left'], $board . ': a CJK legend label ends before its count');
	}

	$label = str_repeat('月間アクティブユーザー', 4);
	$tile = workspace_canvas_chart_hunt_svg(array('kind' => 'figure_tile', 'label' => $label, 'value' => '1,234', 'delta' => '+12%', 'vs' => '前年同週比の全地域合計と比較', 'values' => array(1, 3, 2)));
	$spark = workspace_canvas_chart_hunt_svg(array('kind' => 'sparkline', 'label' => $label, 'value' => '1,234', 'values' => array(1, 3, 2)));

	pg_assert_same(array(), workspace_canvas_chart_hunt_outside($tile), 'a tile\'s CJK words stay on its board');
	pg_assert_same(array(), workspace_canvas_chart_hunt_outside($spark), 'a sparkline\'s CJK words stay on its board');
	preg_match('/<path id="trend" d="M([\d.]+) /', $spark, $start);
	pg_assert_true(workspace_canvas_chart_hunt_find($spark, 'label')['right'] < (float) $start[1], 'a sparkline\'s CJK label ends before its trend');
}

function test_workspace_canvas_chart_hunt_latin_measure_unchanged()
{
	// The drawing of Latin and Turkish words as the 0.56 em estimate laid it out before wide characters were counted.
	$svg = workspace_canvas_chart_hunt_svg(array('kind' => 'bar', 'title' => 'Quarterly revenue by sales region for the fiscal year compared with the year before it', 'labels' => array('İstanbul ve Ankara şubeleri toplam satış', 'İzmir', 'Bursa', 'Antalya', 'Eskişehir ve Kütahya bölgesi satışları'), 'values' => array(1, 2, 3, 4, 5)));

	pg_assert_contains('<tspan x="48">Quarterly revenue by sales region for the</tspan><tspan x="48" dy="55">fiscal year compared with the year before it</tspan>', $svg, 'the title wraps where it did');
	pg_assert_contains('<text id="label" x="249.6" y="627"', $svg, 'the first label is moved in as far as it was');
	pg_assert_contains('<text id="label-2" x="960.48" y="627"', $svg, 'the next label shown is the last, as before');

	$spark = workspace_canvas_chart_hunt_svg(array('kind' => 'sparkline', 'label' => 'Aylık aktif kullanıcı sayısı tüm bölgelerde', 'value' => '1.234', 'values' => array(1, 3, 2)));

	pg_assert_contains('font-size="14" font-weight="600" fill="#58606a">Aylık aktif kullanıcı sayısı tüm bö…</text>', $spark, 'a sparkline label shrinks and is cut where it was');
	pg_assert_contains('<path id="trend" d="M336 94', $spark, 'its trend starts where it did');
}

function test_workspace_canvas_chart_hunt_cut_donut_labels_stay_apart()
{
	$labels = array();

	foreach (array('Google', 'Bing', 'Yandex', 'DuckDuckGo', 'Ecosia', 'Others') as $engine) {
		$labels[] = mb_substr('Organic search traffic from engine ' . $engine, 0, 40);
	}

	foreach (array('card', 'square', 'portrait') as $board) {
		$svg = workspace_canvas_chart_hunt_svg(array('kind' => 'donut', 'board' => $board, 'title' => 'Traffic', 'labels' => $labels, 'values' => array(6, 5, 4, 3, 2, 1)));
		preg_match_all('/<text id="legend(?:-\d+)?" [^>]*>([^<]*)</u', $svg, $found);

		pg_assert_same(6, count(array_unique($found[1])), $board . ': six cut labels that read apart (' . implode(' | ', $found[1]) . ')');
		pg_assert_same(array(), workspace_canvas_chart_hunt_outside($svg), $board . ': on the board');

		foreach (array('', '-2', '-3', '-4', '-5', '-6') as $n) {
			pg_assert_true(workspace_canvas_chart_hunt_find($svg, 'legend' . $n)['right'] < workspace_canvas_chart_hunt_find($svg, 'legend-count' . $n)['left'], $board . ': legend' . $n . ' ends before its count');
		}
	}

	$svg = workspace_canvas_chart_hunt_svg(array('kind' => 'donut', 'board' => 'square', 'title' => 'Payment methods', 'labels' => array('Credit and debit cards from every bank', 'Bank transfer', 'Cash on delivery'), 'values' => array(5, 3, 2)));

	pg_assert_contains('>Credit and…<', $svg, 'labels cut to different words are cut as before');
	pg_assert_contains('>Bank transf…<', $svg, 'each at its own end');
}

// The value a line or area chart writes and the point its dot marks, per series.
function workspace_canvas_chart_hunt_marked($svg)
{
	preg_match_all('/<text id="value(?:-\d+)?" [^>]*>([^<]*)</u', $svg, $values);
	preg_match_all('/<circle id="(?:end|mark)(?:-\d+)?" cx="([^"]+)"/', $svg, $dots);

	return array('values' => $values[1], 'dots' => $dots[1]);
}

function test_workspace_canvas_chart_hunt_line_writes_the_highlighted_value()
{
	$op = array('kind' => 'line', 'title' => 'Visits', 'labels' => array('Mon', 'Tue', 'Wed', 'Thu', 'Fri'), 'values' => array(10, 40, 25, 30, 20));
	$last = workspace_canvas_chart_hunt_marked(workspace_canvas_chart_hunt_svg($op));
	$svg = workspace_canvas_chart_hunt_svg(array_merge($op, array('highlight' => 'Wed')));
	$mid = workspace_canvas_chart_hunt_marked($svg);

	pg_assert_same(array('20'), $last['values'], 'with no highlight a line writes its last value, as before');
	pg_assert_same(array('25'), $mid['values'], 'a highlight in the middle writes that label\'s value');
	pg_assert_same(1, count($mid['dots']), 'one dot, on the highlighted point');
	pg_assert_true((float) $mid['dots'][0] < (float) $last['dots'][0], 'the dot moves from the end to the highlighted point');
	pg_assert_same($svg, workspace_canvas_chart_hunt_svg(array_merge($op, array('highlight' => 2))), 'a highlight by its place draws the same');
	pg_assert_same(workspace_canvas_chart_hunt_svg($op), workspace_canvas_chart_hunt_svg(array_merge($op, array('highlight' => 'Fri'))), 'the last label highlighted draws as no highlight');
	pg_assert_same(array(), workspace_canvas_chart_hunt_outside($svg), 'the value stays on the board');

	$first = workspace_canvas_chart_hunt_svg(array_merge($op, array('highlight' => 0, 'board' => 'story')));

	pg_assert_same(array('10'), workspace_canvas_chart_hunt_marked($first)['values'], 'the first label too');
	pg_assert_same(array(), workspace_canvas_chart_hunt_outside($first), 'its value stays on a narrow board');
}

function test_workspace_canvas_chart_hunt_area_writes_the_highlighted_value()
{
	$op = array('kind' => 'area', 'theme' => 'dark', 'title' => 'Orders', 'labels' => array('Jan', 'Feb', 'Mar', 'Apr'), 'values' => array(120, 340, 210, 180));

	pg_assert_same(array('180'), workspace_canvas_chart_hunt_marked(workspace_canvas_chart_hunt_svg($op))['values'], 'with no highlight an area writes its last value');
	pg_assert_same(array('340'), workspace_canvas_chart_hunt_marked(workspace_canvas_chart_hunt_svg(array_merge($op, array('highlight' => 'Feb'))))['values'], 'an area writes the highlighted value');

	$series = array('kind' => 'line', 'title' => 'Visits', 'labels' => array('Q1', 'Q2', 'Q3'), 'series' => array(array('name' => 'Web', 'values' => array(5, 9, 7)), array('name' => 'Shop', 'values' => array(3, 4, 8))));

	pg_assert_same(array('9', '4'), workspace_canvas_chart_hunt_marked(workspace_canvas_chart_hunt_svg(array_merge($series, array('highlight' => 1))))['values'], 'each series writes its value at the highlighted label');
}

function test_workspace_canvas_chart_hunt_line_highlight_naming_no_label()
{
	$op = array('kind' => 'line', 'title' => 'Visits', 'labels' => array('Mon', 'Tue', 'Wed'), 'values' => array(1, 2, 3));

	foreach (array('line', 'area', 'bar') as $kind) {
		pg_assert_same('chart_data', workspace_canvas_chart_hunt_svg(array_merge($op, array('kind' => $kind, 'highlight' => 'Holiday'))), $kind . ': a highlight naming no label is refused, as for the bar');
		pg_assert_same('chart_data', workspace_canvas_chart_hunt_svg(array_merge($op, array('kind' => $kind, 'highlight' => 3))), $kind . ': a place past the labels too');
	}

	pg_assert_same(array('2'), workspace_canvas_chart_hunt_marked(workspace_canvas_chart_hunt_svg(array_merge($op, array('highlight' => ' Tue '))))['values'], 'a label with spaces around it is found, as for the bar');
}

function test_workspace_canvas_chart_hunt_line_highlight_turkish_and_cjk_labels()
{
	$tr = array('kind' => 'line', 'format' => 'tr', 'title' => 'Ziyaretler', 'labels' => array('Pazartesi', 'Salı', 'Çarşamba', 'Perşembe'), 'values' => array(1200, 4500, 3100, 2800));
	$svg = workspace_canvas_chart_hunt_svg(array_merge($tr, array('highlight' => 'Çarşamba')));

	pg_assert_same(array('3.100'), workspace_canvas_chart_hunt_marked($svg)['values'], 'a Turkish label highlights its value');
	pg_assert_same(array(), workspace_canvas_chart_hunt_outside($svg), 'on the board');

	$cjk = array('kind' => 'area', 'title' => '訪問数', 'labels' => array('月曜日', '火曜日', '水曜日', '木曜日'), 'values' => array(7, 9, 4, 6));
	$svg = workspace_canvas_chart_hunt_svg(array_merge($cjk, array('highlight' => '火曜日', 'board' => 'square')));

	pg_assert_same(array('9'), workspace_canvas_chart_hunt_marked($svg)['values'], 'a CJK label highlights its value');
	pg_assert_same(array(), workspace_canvas_chart_hunt_outside($svg), 'on the board');
}
