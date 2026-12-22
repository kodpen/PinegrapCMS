<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Data widget's opened chart (includes/fn/
 * widgets_data_view.php, data_view.php, widgets_lists_data.php): the
 * heading, the legend and the empty words as the layout's own elements,
 * the drawing in one part; a layout without that part draws as before.
 * The editor's half runs under Node (style_designer.js).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/data_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_data_view.php');
require_once(__DIR__ . '/data_view_rows_test.php');

// A chart of two values by region, North and East in two series.
function data_view_chart_parts_cfg($changes = array())
{
	return array_merge(array(
		'table' => 7, 'show' => 'chart', 'kind' => 'bar', 'label' => '11', 'values' => array('12', '13'), 'title' => 'Sales <b>2026</b>',
	), $changes);
}

function data_view_chart_parts_reader($rows = null)
{
	$rows = ($rows !== null) ? $rows : array(
		array('id' => 1, 'created_by' => 3, 'cells' => array('11' => 'North', '12' => 1200, '13' => 800)),
		array('id' => 2, 'created_by' => 4, 'cells' => array('11' => 'East', '12' => 900, '13' => 400)),
	);

	return array(
		'people' => function ($table_id, $action) {
			return array();
		},
		'columns' => function ($table_id) {
			return array(
				'11' => array('name' => 'Region', 'type' => 'text', 'options' => array()),
				'12' => array('name' => 'Revenue & more', 'type' => 'number', 'options' => array()),
				'13' => array('name' => 'Cost', 'type' => 'number', 'options' => array()),
			);
		},
		'rows' => function ($table_id, $columns) use ($rows) {
			return $rows;
		},
	);
}

function data_view_chart_parts_table($changes = array())
{
	return data_view_rows_test_table(array_merge(array('site_rules' => json_encode(array('columns' => array(11, 12, 13)))), $changes));
}

// The tree the editor's _sdDataViewChartTree() makes, node for node
// (test_data_view_chart_parts_editor_tree() keeps them the same).
function data_view_chart_parts_tree($legend = 'top')
{
	$el = function ($tag, $class, $props = array(), $children = array()) {
		return array('type' => 'semantic', 'props' => array('tag' => $tag, 'cssClass' => $class) + $props, 'children' => $children);
	};
	$list = $el('ul', 'list-inline small mb-2', array('_bindings' => array('eo_visible_if' => 'has_data_series')), array(
		array('type' => 'loop_area', 'props' => array('source' => 'data.series'), 'children' => array(
			$el('li', 'list-inline-item me-3', array(), array(
				$el('span', 'me-1', array('text' => '', '_bindings' => array('text' => '__series_mark_html'))),
				$el('span', '', array('text' => 'Series', '_bindings' => array('text' => '__series_name'))),
			)),
		)),
	));
	$drawing = $el('div', 'pg-data-view-chart', array('_bindings' => array('section' => 'data_chart')));
	$parts = array($el('figcaption', 'h5 mb-2 pg-hide-if-empty', array('text' => 'Title', '_bindings' => array('text' => '__data_heading'))));

	if ($legend === 'bottom') {
		array_push($parts, $drawing, $list);
	} elseif ($legend === 'top') {
		array_push($parts, $list, $drawing);
	} else {
		$parts[] = $drawing;
	}

	$parts[] = $el('p', 'text-body-secondary small mb-0', array('text' => 'No rows to show.', '_bindings' => array('eo_visible_if' => 'no_data_rows')));

	return array('type' => 'root', 'props' => array(), 'children' => array(
		$el('div', 'pg-data-view-place', array('_bindings' => array('section' => 'data_view')), array($el('figure', 'pg-data-view mb-0', array(), $parts))),
	));
}

// The opened chart as the page prints it: the widget's own finish pass draws
// the legend's rows.
function data_view_chart_parts_draw($cfg, $tree = null, $reader = null, $table = null, $options = array(), $staff = false, $widget_id = 41)
{
	pg_sw_finish_open(array('sid' => $widget_id, 'kind' => 'data_view'));
	$scope = pg_sw_finish_scope();
	$html = pg_data_view_widget_chart_view($tree ?: data_view_chart_parts_tree(), $cfg, 0, $staff, $reader ?: data_view_chart_parts_reader(), $table ?: data_view_chart_parts_table(), $options, $widget_id);
	$published = pg_sw_list_take($scope);
	pg_sw_finish_close();
	$cut = false;

	return pg_sw_lists_expand($html, pg_sw_marker_nonce(), $scope, $published, $cut);
}

// The words and shapes a chart draws, its texts in the order they stand.
function data_view_chart_parts_texts($html)
{
	preg_match_all('~<text [^>]*>([^<]*)</text>~', $html, $m);

	return $m[1];
}

// The parts say what the closed chart says: the same heading, the same
// series in the same colours, the same axis words; the drawing keeps none
// of the heading and the legend, and its title for screen readers stays.
function test_data_view_chart_parts_say_what_the_closed_chart_says()
{
	$cfg = data_view_chart_parts_cfg();
	$closed = pg_data_view_html($cfg, 0, false, data_view_chart_parts_reader(), data_view_chart_parts_table());
	$html = data_view_chart_parts_draw($cfg);
	$svg = substr($html, (int) strpos($html, '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . PG_DATA_VIEW_CHART_W));
	$inside = data_view_chart_parts_texts($svg);
	$before = data_view_chart_parts_texts($closed);

	pg_assert_same(array('Sales &lt;b&gt;2026&lt;/b&gt;', 'Revenue &amp; more', 'Cost'), array_values(array_diff($before, $inside)), 'only the heading and the legend left the drawing');
	pg_assert_true(preg_match('~<figcaption[^>]*>\s*Sales &lt;b&gt;2026&lt;/b&gt;\s*</figcaption>~', $html) === 1, 'the heading is a text element, escaped once: ' . $html);
	pg_assert_same(1, preg_match('~<title id="pg-data-view-\d+">Sales &lt;b&gt;2026&lt;/b&gt;</title>~', $html), 'the drawing is named');
	pg_assert_same(2, substr_count($html, '<li'), 'one row a series');
	pg_assert_true(strpos($html, 'Revenue &amp; more') !== false && strpos($html, 'Cost') !== false, 'the names');
	pg_assert_same(2, substr_count($html, 'width="1em"'), 'one mark a series');

	foreach (array_slice(pg_image_draw_data_guide()['palettes']['light']['series'], 0, 2) as $hex) {
		$colour = 'fill="' . $hex . '" style="fill:' . h(pg_data_view_paint()[$hex]) . '"';
		pg_assert_true(strpos($closed, $colour) !== false, 'the closed chart draws ' . $hex);
		pg_assert_true(strpos($html, '<rect width="16" height="16" ' . $colour) !== false, 'the mark follows the theme as the drawing does');
	}

	pg_assert_true(strpos($html, 'No rows to show.') === false, 'the empty words are away');
	pg_assert_true(strpos($html, '^^') === false && strpos($html, '<!--') === false, 'nothing is left unfilled');
	pg_assert_true(strpos($html, 'class="pg-data-view mb-0"') !== false && strpos($html, 'pg-data-view-chart') !== false, 'the figure and the drawing keep their names');
}

// A chart converted from a layout saved before draws as it did: the closed
// drawing is the same but for the title's number.
function test_data_view_chart_parts_a_saved_layout_is_not_opened()
{
	$old = array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => 'pg-data-view-place', '_bindings' => array('section' => 'data_view')), 'children' => array()),
	));
	$cfg = data_view_chart_parts_cfg();
	pg_assert_same(false, pg_data_view_widget_chart_open($old, $cfg), 'no drawing part: closed');
	pg_assert_same(true, pg_data_view_widget_chart_open(data_view_chart_parts_tree(), $cfg), 'opened');
	unset($cfg['show']);
	pg_assert_same(true, pg_data_view_widget_chart_open(data_view_chart_parts_tree(), $cfg), 'a chart when nothing is said');

	foreach (array('table', 'json', 'rows') as $show) {
		pg_assert_same(false, pg_data_view_widget_chart_open(data_view_chart_parts_tree(), array('show' => $show)), $show);
	}

	$view = pg_data_view_html($cfg, 0, false, data_view_chart_parts_reader(), data_view_chart_parts_table());
	pg_assert_same(1, preg_match('~^<figure class="pg-data-view mb-0"><svg [^>]*class="d-block w-100 h-auto"><title id="pg-data-view-\d+">.*</svg></figure>\n$~s', $view), 'the closed view');
	$drawn = pg_data_view_widget_closed_view($old, $view, 41);
	pg_assert_same(1, preg_match('~^<div class="pg-data-view-place"[^>]*>\s*' . preg_quote(trim($view), '~') . '\s*</div>$~', trim($drawn)), 'the view stands in its part: ' . substr($drawn, 0, 200));
}

// The legend: none for one series or a donut, whose keys are in the
// drawing; an own colour stays as chosen.
function test_data_view_chart_parts_legend_rows()
{
	$one = data_view_chart_parts_draw(data_view_chart_parts_cfg(array('values' => array('12'))));
	pg_assert_true(strpos($one, '<ul') === false && strpos($one, '<li') === false, 'one series has no legend');

	$donut = data_view_chart_parts_draw(data_view_chart_parts_cfg(array('kind' => 'donut', 'values' => array('12'))));
	pg_assert_true(strpos($donut, '<ul') === false, 'a donut has no list');
	pg_assert_true(in_array('North', array_map(function ($t) {
		return trim(preg_replace('~\s.*~', '', $t));
	}, data_view_chart_parts_texts($donut)), true), 'a donut keeps its keys in the drawing');

	$own = data_view_chart_parts_draw(data_view_chart_parts_cfg(array('colours' => array('#AA1122', '#33bb44'))));
	pg_assert_true(strpos($own, 'height="16" fill="#aa1122"/>') !== false && strpos($own, 'height="16" fill="#33bb44"/>') !== false, 'own colours');

	$bottom = data_view_chart_parts_draw(data_view_chart_parts_cfg(array('legendAt' => 'bottom')), data_view_chart_parts_tree('bottom'));
	pg_assert_true(strpos($bottom, 'pg-data-view-chart') < strpos($bottom, '<ul'), 'the list stands where the layout has it');
}

// Nothing to draw: the empty words, no drawing and no legend; the heading
// stays. A donut with no value above zero is empty as its drawing is.
function test_data_view_chart_parts_empty()
{
	$zero = array(array('id' => 1, 'created_by' => 3, 'cells' => array('11' => 'North', '12' => 0)));

	foreach (array(
		'no rows' => array(data_view_chart_parts_cfg(), array()),
		'a donut of zeros' => array(data_view_chart_parts_cfg(array('kind' => 'donut', 'values' => array('12'))), $zero),
	) as $name => $case) {
		$html = data_view_chart_parts_draw($case[0], null, data_view_chart_parts_reader($case[1]));
		pg_assert_same(1, substr_count($html, 'No rows to show.'), $name . ': the words once');
		pg_assert_true(strpos($html, '<svg') === false && strpos($html, '<ul') === false && strpos($html, 'pg-data-view-chart') === false, $name . ': no drawing, no legend');
		pg_assert_true(strpos($html, 'Sales &lt;b&gt;') !== false, $name . ': the heading');
	}
}

// Without a title the heading is empty, and the drawing is named by the
// table.
function test_data_view_chart_parts_without_a_title()
{
	$html = data_view_chart_parts_draw(data_view_chart_parts_cfg(array('title' => '')));
	pg_assert_same(1, preg_match('~<figcaption[^>]*>\s*</figcaption>~', $html), 'an empty heading, hidden by its class');
	pg_assert_same(1, substr_count($html, 'Regions'), 'the table name only names the drawing');
}

// A closed table: nothing for a visitor, the one line for staff where the
// widget's part stands, even with the opened parts moved out of it.
function test_data_view_chart_parts_refused()
{
	$table = data_view_chart_parts_table(array('site_view' => '0'));
	pg_assert_same('', data_view_chart_parts_draw(data_view_chart_parts_cfg(), null, null, $table), 'a visitor sees nothing');

	$tree = data_view_chart_parts_tree();
	$moved = $tree['children'][0]['children'][0];
	$tree['children'][0]['children'] = array();
	$tree['children'][] = $moved;
	$line = pg_data_view_html(data_view_chart_parts_cfg(), 0, true, data_view_chart_parts_reader(), $table);
	$html = data_view_chart_parts_draw(data_view_chart_parts_cfg(), $tree, null, $table, array(), true);
	pg_assert_true($line !== '' && substr_count($html, trim($line)) === 1, 'the staff line once: ' . $html);
	pg_assert_true(strpos($html, '^^') === false && strpos($html, 'Sales') === false && strpos($html, '<svg') === false && strpos($html, '<li') === false && strpos($html, 'No rows') === false, 'nothing of the chart');
}

// The rows as JSON follow the layout, as with a closed chart.
function test_data_view_chart_parts_json()
{
	$cfg = data_view_chart_parts_cfg(array('json' => true));
	$html = data_view_chart_parts_draw($cfg, null, null, null, array('json' => 41));
	$closed = pg_data_view_html($cfg, 0, false, data_view_chart_parts_reader(), data_view_chart_parts_table(), array('json' => 41));
	$script = substr($closed, (int) strpos($closed, '<script'));
	pg_assert_true($script !== '' && substr($html, -strlen($script)) === $script, 'the same script element, last');
}

// The list is the Data widget's own, and its mark is markup.
function test_data_view_chart_parts_list_source()
{
	pg_assert_same(array('data.series'), array_keys(pg_sw_kind_lists('data_view')), 'the widget offers its series');
	pg_assert_true(isset(pg_sw_raw_token_keys()['__series_mark_html']), 'the mark is markup');
	$rows = pg_sw_list_data_rows(7, array(array('name' => 'A <i>', 'colour' => '"><script>')));
	pg_assert_same('A <i>', $rows['data.series'][7][0]['__series_name'], 'the name raw, escaped by the list pass');
	pg_assert_true(strpos($rows['data.series'][7][0]['__series_mark_html'], 'script') === false, 'a colour that is none is not written');
}

// A tree without what only the editor reads: the parts' names, the empty
// children and the ids.
function data_view_chart_parts_plain($node)
{
	$props = (array) ($node['props'] ?? array());
	unset($props['customName']);
	ksort($props);

	return array('type' => $node['type'], 'props' => $props, 'children' => array_map('data_view_chart_parts_plain', (array) ($node['children'] ?? array())));
}

// The editor's chart is the tree drawn above, node for node; the settings
// say where the legend stands and whether there is one.
function test_data_view_chart_parts_editor_tree()
{
	$out = data_view_rows_test_node(array('_sdDataViewPlaceTree', '_sdDataViewLegendList', '_sdDataViewChartFigure', '_sdDataViewChartTree', '_sdDataViewHasChart', '_sdDataViewChartOpen', '_sdDataViewOpens', '_sdDataViewChartProbe', '_sdRequiredSectionIn'),
		'var _SD_REQUIRED_SECTIONS = { data_view: 1, data_chart: 1 }; function _sdUsesBootstrap() { return true; }'
		. 'var t = _sdDataViewChartTree({ show: "chart" }), place = t.children[0], empty = _sdDataViewPlaceTree();'
		. 'out = { top: t, bottom: _sdDataViewChartTree({ legendAt: "bottom" }), none: _sdDataViewChartTree({ legend: false }), probe: _sdDataViewChartProbe(),'
		. ' open: [_sdDataViewChartOpen(t, {}), _sdDataViewChartOpen(t, { show: "chart" }), _sdDataViewChartOpen(t, { show: "rows" }), _sdDataViewChartOpen(t, { show: "table" }), _sdDataViewChartOpen(t, { show: "json" }), _sdDataViewChartOpen(empty, {})],'
		. ' offers: [_sdDataViewOpens(empty.children[0], { show: "chart" }), _sdDataViewOpens(place, { show: "chart" }), _sdDataViewOpens(empty.children[0], { show: "table" }), _sdDataViewOpens(empty, { show: "chart" })],'
		. ' kept: place.children[0].children.map(_sdRequiredSectionIn) };');

	if ($out === null) {
		return;
	}

	foreach (array('top', 'bottom', 'none') as $legend) {
		pg_assert_same(data_view_chart_parts_plain(data_view_chart_parts_tree($legend)), data_view_chart_parts_plain($out[$legend]), 'the same tree: ' . $legend);
	}

	pg_assert_same(array(true, true, false, false, false, false), $out['open'], 'opened as the site asks it');
	pg_assert_same(array(true, false, false, false), $out['offers'], 'converted from the closed chart\'s part alone');
	pg_assert_same(array(false, false, true, false), $out['kept'], 'the drawing stays, the words and the legend may go');

	// The canvas reads the parts through the site's own renderer.
	$read = data_view_chart_parts_draw(data_view_chart_parts_cfg(), $out['probe']);
	pg_assert_true(preg_match('~class="pg-dv-probe-rows"~', $read) === 1 && strpos($read, 'pg-dv-probe-none') === false, 'read, with rows');
	pg_assert_same(2, substr_count($read, 'class="pg-dv-probe-name"'), 'each series');
	pg_assert_true(strpos($read, 'class="pg-dv-probe-heading"') !== false && strpos($read, 'viewBox="0 0 ' . PG_DATA_VIEW_CHART_W) !== false, 'the heading and the drawing');
	$none = data_view_chart_parts_draw(data_view_chart_parts_cfg(), $out['probe'], data_view_chart_parts_reader(array()));
	pg_assert_true(strpos($none, 'pg-dv-probe-none') !== false && strpos($none, 'pg-dv-probe-rows') === false && strpos($none, 'pg-dv-probe-chart') === false, 'read, with none');
	$shut = data_view_chart_parts_draw(data_view_chart_parts_cfg(), $out['probe'], null, data_view_chart_parts_table(array('site_view' => '0')), array(), true);
	pg_assert_true(strpos($shut, 'pg-dv-probe-rows') === false && strpos($shut, 'pg-dv-probe-none') === false && trim(strip_tags($shut)) !== '', 'not read: neither, and the staff line');
}

// "Show as" and the bindings: a new chart opens as elements, the person's
// own layout stays; a chart's parts are offered its heading, no column.
function test_data_view_chart_parts_editor_choices()
{
	$out = data_view_rows_test_node(array('_sdDataViewHasPlace', '_sdDataViewPlaceAlone', '_sdDataViewPlaceTree', '_sdDataViewBindGroups'),
		'var alone = _sdDataViewPlaceTree(), more = _sdDataViewPlaceTree(); more.children.unshift(createNode("semantic", { tag: "h2" }));'
		. 'out = { alone: _sdDataViewPlaceAlone(alone), more: _sdDataViewPlaceAlone(more), empty: _sdDataViewPlaceAlone(null),'
		. ' chart: _sdDataViewBindGroups({ state: "open", columns: [{ id: "11", name: "Region" }] }, false, true) };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(true, false, false), array($out['alone'], $out['more'], $out['empty']), 'only the empty part alone is replaced');
	pg_assert_same(array('__data_heading', '__data_title', '__data_more_rows'), array_column($out['chart'][0]['tokens'], 0), 'the view\'s values');
	pg_assert_same(1, count($out['chart']), 'no column of the table');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("if (dvShow === 'chart') return _sdDataViewChartTree(opts.dataView);", $js, 'a new chart starts as elements');
	pg_assert_contains("if (dvShow === 'table') return _sdDataViewPlaceTree();", $js, 'a ready table keeps its one part');
	pg_assert_contains("['has_data_series',", $js, 'the legend\'s condition is offered');
	pg_assert_contains("#sd-properties [data-sd-dv-open]", $js, 'the convert button is wired');
}
