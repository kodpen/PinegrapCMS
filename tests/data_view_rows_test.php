<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Data widget's designed rows (show 'rows'): the description's
 * sort by a column, the row and static tokens, the layout's main loop
 * printed once per visible row, closed columns and refused readers, escaping
 * once, the row limit, both languages, and a finished table left as it was.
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

// A table open to everyone for viewing; 11, 12 and 16 open to the site, 14 closed.
function data_view_rows_test_table($changes = array())
{
	return array_merge(array(
		'id' => '7',
		'name' => 'Regions',
		'deleted_at' => '0',
		'site_view' => '3',
		'site_add' => '0',
		'site_update' => '0',
		'site_delete' => '0',
		'site_rules' => json_encode(array('columns' => array(11, 12, 16))),
	), $changes);
}

function data_view_rows_test_reader($rows = null, $people = array())
{
	$rows = ($rows !== null) ? $rows : array(
		array('id' => 1, 'created_by' => 3, 'cells' => array('11' => 'North', '12' => 1200, '14' => 'hidden-north', '16' => '2026-12-01')),
		array('id' => 2, 'created_by' => 4, 'cells' => array('11' => 'South <b>&</b> ^^__data_title^^', '12' => 900.5, '14' => 'hidden-south', '16' => '2026-12-17 09:30')),
		array('id' => 3, 'created_by' => 3, 'cells' => array('11' => 'East', '12' => 15250, '14' => 'hidden-east', '16' => '')),
	);

	return array(
		'people' => function ($table_id, $action) use ($people) {
			return ($action === 'view') ? $people : array();
		},
		'columns' => function ($table_id) {
			return array(
				'11' => array('name' => 'Region', 'type' => 'text', 'options' => array()),
				'12' => array('name' => 'Revenue', 'type' => 'number', 'options' => array()),
				'14' => array('name' => 'Secret note', 'type' => 'text', 'options' => array()),
				'16' => array('name' => 'Opened', 'type' => 'date', 'options' => array()),
			);
		},
		'rows' => function ($table_id, $columns) use ($rows) {
			return $rows;
		},
	);
}

// A designed table: a caption, a heading row, one loop row of cells (one
// reading the closed column 14), an empty-state line and a more-rows line.
function data_view_rows_test_tree()
{
	$el = function ($tag, $props = array(), $children = array()) {
		return array('type' => 'semantic', 'props' => array('tag' => $tag) + $props, 'children' => $children);
	};
	$bound = function ($tag, $token, $extra = array()) use ($el) {
		return $el($tag, array('text' => 'x', '_bindings' => array('text' => $token) + $extra));
	};

	return array('type' => 'root', 'props' => array(), 'children' => array(
		$el('table', array('cssClass' => 'table'), array(
			$bound('caption', '__data_title'),
			$el('thead', array(), array($el('tr', array(), array(
				$bound('th', '__data_head_11'), $bound('th', '__data_head_12'), $bound('th', '__data_head_14'),
			)))),
			$el('tbody', array(), array(
				array('type' => 'loop_area', 'props' => array(), 'children' => array(
					$el('tr', array('cssClass' => 'pg-row', 'id' => 'cell'), array(
						$bound('td', '__data_col_11'), $bound('td', '__data_col_12'), $bound('td', '__data_col_16'), $bound('td', '__data_col_14'),
					)),
				)),
			)),
		)),
		$el('p', array('text' => 'No rows to show.', '_bindings' => array('eo_visible_if' => 'no_data_rows'))),
		$el('p', array('text' => 'Has rows', '_bindings' => array('eo_visible_if' => 'has_data_rows'))),
		$bound('p', '__data_more_rows'),
	));
}

function data_view_rows_test_draw($cfg, $user_id = 0, $staff = false, $reader = null, $table = null, $options = array())
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_data_view.php');

	return pg_data_view_widget_rows_view(data_view_rows_test_tree(), $cfg, $user_id, $staff, $reader ?: data_view_rows_test_reader(), $table ?: data_view_rows_test_table(), $options, 41);
}

function test_data_view_rows_check()
{
	$ok = pg_data_view_check(array('table' => 7, 'show' => 'rows'));
	pg_assert_true($ok['ok'], 'rows with no column, label or sort pass');
	pg_assert_same('rows', $ok['data']['show']);
	pg_assert_same('none', $ok['data']['sort'], 'no sort: rows as the table stands');
	pg_assert_true(pg_data_view_rowed($ok['data']), 'rows read as a table view does');

	$by = pg_data_view_check(array('table' => 7, 'show' => 'rows', 'sort' => '12', 'dir' => 'desc'));
	pg_assert_true($by['ok'], 'sort by a column');
	pg_assert_same('12', $by['data']['sort']);
	pg_assert_same('desc', $by['data']['dir']);
	pg_assert_same('12', pg_data_view_check(array('table' => 7, 'show' => 'rows', 'sort' => 12))['data']['sort'], 'a column id as a number');
	pg_assert_same('label', pg_data_view_check(array('table' => 7, 'show' => 'rows', 'columns' => array(11), 'sort' => 'label'))['data']['sort'], 'a table\'s label sort stays');

	pg_assert_same(array('ok' => false, 'error' => 'data_sort'), pg_data_view_check(array('table' => 7, 'show' => 'rows', 'sort' => '<b>')), 'a sort that is no column');
	pg_assert_same(array('ok' => false, 'error' => 'data_sort'), pg_data_view_check(array('table' => 7, 'show' => 'rows', 'sort' => '12', 'dir' => 'up')), 'a direction that is none');
	pg_assert_same(array('ok' => false, 'error' => 'data_sort'), pg_data_view_check(array('table' => 7, 'show' => 'table', 'columns' => array(11), 'sort' => '12')), 'a table sorts by label or value only, as before');
	pg_assert_same(array('ok' => false, 'error' => 'data_show'), pg_data_view_check(array('table' => 7, 'show' => 'cards')), 'an unknown show');
}

function test_data_view_rows_reads_every_open_column_sorted()
{
	$read = pg_data_view_rows(data_view_rows_test_table(), array('table' => 7, 'show' => 'rows', 'sort' => '12', 'dir' => 'desc'), 0, data_view_rows_test_reader());
	pg_assert_same('', $read['state']);
	pg_assert_same(array('11', '12', '16'), array_map('strval', array_keys($read['columns'])), 'every open column, in the table\'s order');
	pg_assert_same(array('East', 'North'), array($read['rows'][0]['cells']['11'], $read['rows'][1]['cells']['11']), 'sorted by the column, largest first');

	$closed = pg_data_view_rows(data_view_rows_test_table(), array('table' => 7, 'show' => 'rows', 'sort' => '14'), 0, data_view_rows_test_reader());
	pg_assert_same('North', $closed['rows'][0]['cells']['11'], 'a closed sort column leaves the rows as they stand');
}

function test_data_view_rows_prints_one_row_per_visible_row()
{
	$html = data_view_rows_test_draw(array('table' => 7, 'show' => 'rows', 'title' => 'By <region>', 'format' => 'en'));

	pg_assert_same(3, substr_count($html, 'class="pg-row"'), 'one loop row per row');
	pg_assert_contains('By &lt;region&gt;', $html, 'the title, escaped');
	pg_assert_contains('>Region</th>', $html, 'a heading');
	pg_assert_contains('>North</td>', $html);
	pg_assert_contains('>1,200</td>', $html, 'a number as the table writes it');
	pg_assert_contains('>Dec 17, 2026 09:30</td>', $html, 'a date as the table writes it');
	pg_assert_contains('Has rows', $html, 'has_data_rows');
	pg_assert_true(strpos($html, 'No rows to show.') === false, 'no_data_rows off');
	pg_assert_true(strpos($html, 'more rows') === false, 'no more rows');
	pg_assert_true(strpos($html, '^^') === false, 'no token left');
	preg_match_all('/id="(cell_pgw41r[^"]+)"/', $html, $ids);
	pg_assert_same(3, count(array_unique($ids[1])), 'each row its own placement id');
	pg_assert_true(strpos($html, 'pg-edit') === false && strpos($html, 'data-pg-edit') === false, 'no edit pencil');

	$untitled = data_view_rows_test_draw(array('table' => 7, 'show' => 'rows'));
	pg_assert_contains('>Regions</caption>', $untitled, 'no title: the table\'s name');
}

function test_data_view_rows_a_closed_column_is_never_in_the_output()
{
	$html = data_view_rows_test_draw(array('table' => 7, 'show' => 'rows'));
	pg_assert_true(strpos($html, 'hidden-') === false, 'a closed column\'s cells');
	pg_assert_true(strpos($html, 'Secret note') === false, 'a closed column\'s name');
	pg_assert_same(3, substr_count($html, 'data_col_14"></td>'), 'its token reads empty');
	pg_assert_same(1, substr_count($html, 'data_head_14"></th>'), 'its heading too');
}

function test_data_view_rows_a_refused_reader_gets_no_layout()
{
	$members = data_view_rows_test_table(array('site_view' => '2'));
	pg_assert_same('', data_view_rows_test_draw(array('table' => 7, 'show' => 'rows'), 0, false, null, $members), 'a visitor: nothing, no layout');
	$staff = data_view_rows_test_draw(array('table' => 7, 'show' => 'rows'), 0, true, null, $members);
	pg_assert_contains(h(lang('Only signed-in members see this Data table.')), $staff, 'staff: the line');
	pg_assert_true(strpos($staff, '<table') === false && strpos($staff, 'Has rows') === false, 'and no layout');
	pg_assert_same('', data_view_rows_test_draw(array('table' => 7, 'show' => 'rows'), 0, false, null, data_view_rows_test_table(array('site_view' => '0'))), 'a closed table');
	pg_assert_contains('North', data_view_rows_test_draw(array('table' => 7, 'show' => 'rows'), 5, false, null, $members), 'a member reads it');

	$designing = data_view_rows_test_draw(array('table' => 7, 'show' => 'rows'), 0, true, null, $members, array('designing' => true));
	pg_assert_contains('North', $designing, 'drawn for the person designing');
	pg_assert_contains(h(lang('On the site: every signed-in member')), $designing, 'with the line saying who sees it');
}

function test_data_view_rows_escapes_once()
{
	$html = data_view_rows_test_draw(array('table' => 7, 'show' => 'rows', 'title' => 'T & U'));
	pg_assert_contains('South &lt;b&gt;&amp;&lt;/b&gt; &#94;&#94;__data_title&#94;&#94;', $html, 'a cell escaped once, its carets never a token');
	pg_assert_true(strpos($html, '&amp;amp;') === false && strpos($html, '&amp;lt;') === false, 'never twice');
	pg_assert_contains('>T &amp; U</caption>', $html);
}

function test_data_view_rows_holds_100_rows_at_most()
{
	$rows = array();

	for ($i = 1; $i <= 130; $i++) {
		$rows[] = array('id' => $i, 'created_by' => 0, 'cells' => array('11' => 'R' . $i, '12' => $i));
	}

	$html = data_view_rows_test_draw(array('table' => 7, 'show' => 'rows'), 0, false, data_view_rows_test_reader($rows));
	pg_assert_same(100, substr_count($html, 'class="pg-row"'), '100 rows');
	pg_assert_contains('>' . h(str_replace('%d', '30', lang('%d more rows'))) . '</p>', $html, 'the rows left out');

	$five = data_view_rows_test_draw(array('table' => 7, 'show' => 'rows', 'limit' => 5), 0, false, data_view_rows_test_reader($rows));
	pg_assert_same(5, substr_count($five, 'class="pg-row"'), 'the limit');

	$none = data_view_rows_test_draw(array('table' => 7, 'show' => 'rows'), 0, false, data_view_rows_test_reader(array()));
	pg_assert_same(0, substr_count($none, 'class="pg-row"'), 'no row');
	pg_assert_contains('No rows to show.', $none, 'no_data_rows');
	pg_assert_true(strpos($none, 'Has rows') === false, 'has_data_rows off');
	pg_assert_contains('>Region</th>', $none, 'the headings still print');
}

function test_data_view_rows_both_languages()
{
	$tr = data_view_rows_test_draw(array('table' => 7, 'show' => 'rows', 'format' => 'tr'));
	pg_assert_contains('>15.250</td>', $tr, 'tr: a figure');
	pg_assert_contains('>900,5</td>', $tr);
	pg_assert_contains('>01.12.2026</td>', $tr, 'tr: a date');
	$en = data_view_rows_test_draw(array('table' => 7, 'show' => 'rows', 'format' => 'en'));
	pg_assert_contains('>15,250</td>', $en, 'en: a figure');
	pg_assert_contains('>Dec 1, 2026</td>', $en, 'en: a date');
}

function test_data_view_rows_tokens()
{
	$read = pg_data_view_rows(data_view_rows_test_table(), array('table' => 7, 'show' => 'rows', 'format' => 'en'), 0, data_view_rows_test_reader());
	pg_assert_same(array('__data_col_11' => 'North', '__data_col_12' => '1,200', '__data_col_16' => 'Dec 1, 2026'), pg_data_view_row_tokens($read, $read['rows'][0]), 'a row\'s cells as the table writes them');
	pg_assert_same(array(
		'__data_title' => 'Regions',
		'__data_more_rows' => '',
		'__data_head_11' => 'Region',
		'__data_head_12' => 'Revenue',
		'__data_head_16' => 'Opened',
	), pg_data_view_static_tokens($read), 'the static tokens, raw');
}

function test_data_view_rows_leave_a_finished_table_as_it_was()
{
	$cfg = array('table' => 7, 'show' => 'table', 'columns' => array(11, 12, 16), 'title' => 'By <region>', 'format' => 'en', 'json' => 1);
	$reader = data_view_rows_test_reader(array(
		array('id' => 1, 'created_by' => 3, 'cells' => array('11' => 'North', '12' => 1200, '13' => 800, '14' => 'hidden-north', '15' => 3, '16' => '2026-12-01')),
		array('id' => 2, 'created_by' => 4, 'cells' => array('11' => 'South <b>&</b>', '12' => 900.5, '13' => 300, '14' => 'hidden-south', '15' => 4, '16' => '2026-12-17 09:30')),
		array('id' => 3, 'created_by' => 3, 'cells' => array('11' => 'East', '12' => 15250, '13' => 9000, '14' => 'hidden-east', '15' => 3, '16' => '')),
	));
	$html = pg_data_view_html($cfg, 0, false, $reader, data_view_rows_test_table(), array('json' => 41));
	pg_assert_same('273e38c8c6f956f708dddbaed74082c3', md5($html), 'byte for byte as before designed rows');
}

// ---------------------------------------------------------------------------
// The designed table starter (show 'rows'): the PHP tree, the editor's twin,
// the server's fallback, the panel's fit and the starter's refill.
// ---------------------------------------------------------------------------

// Every node of a tree as "tag|cssClass|bindings|attrs" in document order.
function data_view_rows_test_walk($node, &$out)
{
	if (!is_array($node)) {
		return;
	}

	$p = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
	$b = (isset($p['_bindings']) && is_array($p['_bindings'])) ? $p['_bindings'] : array();
	ksort($b);
	$a = array();

	foreach ((array) ($p['_attrs'] ?? array()) as $attr) {
		$a[] = $attr['name'] . '=' . $attr['value'];
	}

	$out[] = ($node['type'] === 'semantic' ? (string) ($p['tag'] ?? '') : $node['type']) . '|' . (string) ($p['cssClass'] ?? '') . '|' . http_build_query($b) . '|' . implode(',', $a);

	foreach ((array) ($node['children'] ?? array()) as $child) {
		data_view_rows_test_walk($child, $out);
	}
}

// Runs $script under Node with the named functions taken from the editor's
// core and its designed rows part; createNode() and _sdT() are stubs. null when Node is missing.
function data_view_rows_test_node($names, $script)
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js')
		. (string) @file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer_dataviewrows.js');
	$code = 1;
	$out = array();

	if (!function_exists('exec') || (@exec('node --version 2>&1', $out, $code) === false) || ($code !== 0)) {
		return null;
	}

	$js = "function createNode(type, props, children) { return { type: type, props: props || {}, children: children || [] }; }\n"
		. "function _sdT(s, v) { return v === undefined ? s : s.replace('{var}', v); }\n";

	foreach ($names as $name) {
		$at = strpos($src, 'function ' . $name . '(');
		pg_assert_true($at !== false, $name . '() is in the editor');

		if ($at === false) {
			return null;
		}

		$depth = 0;

		for ($i = strpos($src, '{', $at), $n = strlen($src); $i < $n; $i++) {
			if ($src[$i] === '{') {
				$depth++;
			} elseif (($src[$i] === '}') && (--$depth === 0)) {
				break;
			}
		}

		$js .= substr($src, $at, $i - $at + 1) . "\n";
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgdr');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $js . "var out = null;\n" . $script . "\nconsole.log(JSON.stringify(out));\n");
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return ($code === 0) ? json_decode(implode("\n", $out), true) : null;
}

function data_view_rows_test_columns()
{
	return array(
		array('id' => '11', 'name' => 'Region', 'type' => 'text'),
		array('id' => '12', 'name' => 'Revenue', 'type' => 'number'),
		array('id' => '16', 'name' => 'Opened', 'type' => 'date'),
	);
}

function test_data_view_rows_default_tree_holds_the_designed_table()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_data_view.php');
	pg_assert_true(function_exists('pg_data_view_rows_default_tree'), 'the PHP starter exists');

	if (!function_exists('pg_data_view_rows_default_tree')) {
		return;
	}

	$walk = array();
	data_view_rows_test_walk(pg_data_view_rows_default_tree(data_view_rows_test_columns()), $walk);
	pg_assert_same(array(
		'root|||',
		'div|table-responsive||',
		'table|table table-sm align-middle||',
		'caption|caption-top|text=__data_title|',
		'thead|||',
		'tr|||',
		'th||text=__data_head_11|scope=col',
		'th|text-end|text=__data_head_12|scope=col',
		'th||text=__data_head_16|scope=col',
		'tbody|||',
		'loop_area|||',
		'tr|||',
		'td||text=__data_col_11|',
		'td|text-end|text=__data_col_12|',
		'td||text=__data_col_16|',
		'p|text-body-secondary small mb-0|eo_visible_if=no_data_rows|',
		'p|text-body-secondary small mb-0 pg-hide-if-empty|text=__data_more_rows|',
	), $walk, 'the ready table\'s look, each cell bound to its column');

	$split = _split_widget_tree(pg_data_view_rows_default_tree());
	pg_assert_true(is_array($split['loop_children']) && (count($split['loop_children']) === 1), 'one main loop, one row in it');
	$samples = array();
	data_view_rows_test_walk(pg_data_view_rows_default_tree(), $samples);
	pg_assert_same(3, count(preg_grep('/^th\|/', $samples)), 'no table chosen: three sample columns');
	pg_assert_same(0, count(preg_grep('/__data_(col|head)_/', $samples)), 'samples bind no column');
	pg_assert_false(strpos(json_encode(pg_data_view_rows_default_tree()), '"style"'), 'no inline style');

	$many = array();

	for ($i = 1; $i <= 15; $i++) {
		$many[] = array('id' => (string) $i, 'name' => 'C' . $i, 'type' => 'text');
	}

	$walk = array();
	data_view_rows_test_walk(pg_data_view_rows_default_tree($many), $walk);
	pg_assert_same(12, count(preg_grep('/^td\|/', $walk)), 'twelve columns at most');
}

function test_data_view_rows_default_tree_matches_the_editor()
{
	if (!function_exists('pg_data_view_rows_default_tree')) {
		pg_assert_true(false, 'the PHP starter exists');

		return;
	}

	$cols = json_encode(array_map(function ($c) {
		return $c + array('number' => $c['type'] === 'number');
	}, data_view_rows_test_columns()));
	$out = data_view_rows_test_node(array('_sdDataViewSampleText', '_sdDataViewRowsTree'),
		'out = { cols: _sdDataViewRowsTree(' . $cols . '), samples: _sdDataViewRowsTree(null) };');

	if ($out === null) {
		return;
	}

	foreach (array('cols' => data_view_rows_test_columns(), 'samples' => null) as $key => $columns) {
		$php = array();
		$js = array();
		data_view_rows_test_walk(pg_data_view_rows_default_tree($columns), $php);
		data_view_rows_test_walk($out[$key], $js);
		pg_assert_same($php, $js, 'the editor\'s starter is the PHP tree, node for node: ' . $key);
	}

	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("if (cfg.show === undefined) cfg.show = 'rows';", $src, 'a new widget starts with designed rows');
}

function test_data_view_rows_fallback_for_a_layout_without_a_loop()
{
	if (!function_exists('pg_data_view_rows_default_tree')) {
		pg_assert_true(false, 'the PHP starter exists');

		return;
	}

	$place = array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => 'pg-data-view-place', '_bindings' => array('section' => 'data_view')), 'children' => array()),
	));
	$html = pg_data_view_widget_rows_view($place, array('table' => 7, 'show' => 'rows', 'format' => 'en'), 0, false, data_view_rows_test_reader(), data_view_rows_test_table(), array(), 41);
	pg_assert_same(3, substr_count($html, 'data-pg-bind="text:data_col_11"'), 'one row per visible row');
	pg_assert_contains('>North</td>', $html, 'a row\'s cell filled');
	pg_assert_contains('>Region</th>', $html, 'the open columns\' heads');
	pg_assert_false(strpos($html, 'Secret note'), 'a closed column stays out');
	pg_assert_false(strpos($html, 'pg-data-view-place'), 'the default layout, not the place part');

	$picked = pg_data_view_widget_rows_view(array(), array('table' => 7, 'show' => 'rows', 'columns' => array(16, 11), 'format' => 'en'), 0, false, data_view_rows_test_reader(), data_view_rows_test_table(), array(), 41);
	pg_assert_true(strpos($picked, 'Opened</th>') < strpos($picked, 'Region</th>'), 'the chosen columns in their order');
	pg_assert_false(strpos($picked, 'Revenue</th>'), 'only the chosen ones');
}

function test_data_view_rows_fit_keeps_designed_rows()
{
	$out = data_view_panel_test_fit_rows();

	if ($out === null) {
		return;
	}

	pg_assert_same('rows', $out['rows']['show'], 'designed rows stay designed rows');
	pg_assert_same(array(), $out['rows']['columns'], 'no column is added to designed rows');
	pg_assert_same('12', $out['sorted']['sort'], 'a sort by an open column stays');
	pg_assert_same('none', $out['closed']['sort'], 'a sort by a closed column goes');
	pg_assert_same(100, $out['sorted']['limit'], 'rows up to 100');
}

function data_view_panel_test_fit_rows()
{
	$table = '{ columns: [{ id: "11", type: "text", number: false, ops: [] }, { id: "12", type: "number", number: true, ops: [] }] }';

	return data_view_rows_test_node(array('_sdDataViewFit'),
		'out = { rows: _sdDataViewFit({ table: 3, show: "rows" }, ' . $table . '),'
		. ' sorted: _sdDataViewFit({ table: 3, show: "rows", sort: "12", limit: 250 }, ' . $table . '),'
		. ' closed: _sdDataViewFit({ table: 3, show: "rows", sort: "14" }, ' . $table . ') };');
}

function test_data_view_rows_refill_only_an_unchanged_row()
{
	$a = '[{ id: "11", name: "Region", type: "text", number: false }, { id: "12", name: "Revenue", type: "number", number: true }]';
	$b = '[{ id: "21", name: "City", type: "text", number: false }]';
	$out = data_view_rows_test_node(array('_sdDataViewSampleText', '_sdDataViewRowsTree', '_sdDataViewRowsParts', '_sdDataViewRowsSig', '_sdDataViewRowsFill', '_sdListIsSourced'),
		'var t1 = _sdDataViewRowsTree(null); var r1 = _sdDataViewRowsFill(t1, null, ' . $a . ');' .
		'var r2 = _sdDataViewRowsFill(t1, ' . $a . ', ' . $b . ');' .
		'var t3 = _sdDataViewRowsTree(' . $a . '); t3.children[0].children[0].children[2].children[0].children[0].children[0].props.cssClass = "fw-bold";' .
		'var r3 = _sdDataViewRowsFill(t3, ' . $a . ', ' . $b . ');' .
		'out = { r1: r1, r2: r2, r3: r3, t1: JSON.stringify(t1), t3: JSON.stringify(t3) };');

	if ($out === null) {
		return;
	}

	pg_assert_true($out['r1'], 'the samples give way to the chosen table\'s columns');
	pg_assert_true($out['r2'], 'a row the starter wrote follows another table');
	pg_assert_contains('__data_col_21', $out['t1'], 'the new table\'s column bound');
	pg_assert_false(strpos($out['t1'], '__data_col_11'), 'the old table\'s columns gone');
	pg_assert_false($out['r3'], 'a row the person changed is kept');
	pg_assert_contains('__data_col_11', $out['t3'], 'its bindings kept');
}

function test_data_view_rows_loop_is_protected()
{
	$out = data_view_rows_test_node(array('_sdDataViewSampleText', '_sdDataViewRowsTree', '_sdListIsSourced', '_subtreeContainsLoopArea', '_sdRequiredSectionIn', '_isDeleteProtected'),
		'var _SD_REQUIRED_SECTIONS = { data_view: 1 }; var t = _sdDataViewRowsTree(null); var tbody = t.children[0].children[0].children[2];' .
		'out = { loop: _isDeleteProtected(tbody.children[0]), body: _isDeleteProtected(tbody), table: _isDeleteProtected(t.children[0]),' .
		' cell: _isDeleteProtected(tbody.children[0].children[0].children[0]), empty: _isDeleteProtected(t.children[1]) };');

	if ($out === null) {
		return;
	}

	pg_assert_true($out['loop'] && $out['body'] && $out['table'], 'the loop and what holds it cannot be deleted');
	pg_assert_false($out['cell'] || $out['empty'], 'a cell or the empty line can');

	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains('Only ONE loop_area per system widget', $src, 'the one-loop drop rule holds for every system widget');
}

// The column binding list: the tokens' columns, the columns parts read, a
// part reading a column closed to the site, Bind Data's groups, the type
// words, and "Add to the row".
function data_view_rows_test_bind($script)
{
	return data_view_rows_test_node(array('_sdDataViewColumnOf', '_sdDataViewReadIds', '_sdDataViewClosedRead', '_sdDataViewBindGroups', '_sdDataViewTypeWord',
		'_sdDataViewSampleText', '_sdDataViewRowsTree', '_sdDataViewRowsParts', '_sdDataViewAddPart', '_sdListIsSourced', '_sdDataViewFit'),
		'var table = { state: "open", columns: [{ id: "11", name: "Region", type: "text", number: false, ops: [] }, { id: "12", name: "Revenue", type: "money", number: true, ops: [] }] };' . $script);
}

function test_data_view_rows_column_tokens_and_reads()
{
	$out = data_view_rows_test_bind(
		'var t = _sdDataViewRowsTree([{ id: "11", name: "Region", type: "text" }, { id: "14", name: "Secret", type: "text" }]);' .
		'var p = { tag: "p", _bindings: { text: "__data_col_14" } };' .
		'out = { col: _sdDataViewColumnOf("__data_col_12"), head: _sdDataViewColumnOf("__data_head_7"), title: _sdDataViewColumnOf("__data_title"),' .
		' odd: _sdDataViewColumnOf("__data_col_x"), reads: _sdDataViewReadIds(t),' .
		' closed: _sdDataViewClosedRead(p._bindings, table), open: _sdDataViewClosedRead({ text: "__data_col_11" }, table),' .
		' head14: _sdDataViewClosedRead({ text: "__data_head_14" }, table), none: _sdDataViewClosedRead({ text: "__data_title" }, table),' .
		' unknown: _sdDataViewClosedRead(p._bindings, null), shut: _sdDataViewClosedRead(p._bindings, { state: "closed", columns: [] }) };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('kind' => 'col', 'id' => '12'), $out['col'], 'a row token names its column');
	pg_assert_same(array('kind' => 'head', 'id' => '7'), $out['head'], 'a heading token names its column');
	pg_assert_same(null, $out['title'], 'the title reads no column');
	pg_assert_same(null, $out['odd'], 'only digits are a column id');
	pg_assert_same(array('11' => true, '14' => true), $out['reads']['col'], 'the cells the row reads');
	pg_assert_same(array('11' => true, '14' => true), $out['reads']['head'], 'the headings the layout reads');
	pg_assert_true($out['closed'], 'a part reading a column the table does not open reads a closed column');
	pg_assert_true($out['head14'], 'so does a heading of one');
	pg_assert_false($out['open'] || $out['none'], 'an open column or the title is fine');
	pg_assert_false($out['unknown'] || $out['shut'], 'without the table\'s columns, or on a closed table, nothing is judged');
}

function test_data_view_rows_bind_groups()
{
	$out = data_view_rows_test_bind('out = { loop: _sdDataViewBindGroups(table, true), outside: _sdDataViewBindGroups(table, false), none: _sdDataViewBindGroups(null, true),' .
		' words: ["text", "number", "formula", "money", "date", "checkbox", "status", "person"].map(_sdDataViewTypeWord) };');

	if ($out === null) {
		return;
	}

	pg_assert_same('Columns of the Data table', $out['loop'][0]['label'], 'inside the loop the row\'s columns come first');
	pg_assert_same(array(array('__data_col_11', 'Region'), array('__data_col_12', 'Revenue')), $out['loop'][0]['tokens'], 'each open column by its name');
	pg_assert_same(array('Column headings', 'This view'), array_column($out['outside'], 'label'), 'outside it the headings and the view');
	pg_assert_same(array('__data_head_11', '__data_head_12'), array_column($out['outside'][0]['tokens'], 0), 'a heading per open column');
	pg_assert_same(array('__data_title', '__data_more_rows'), array_column($out['outside'][1]['tokens'], 0), 'the title and the rows left out');
	pg_assert_same(array('This view'), array_column($out['none'], 'label'), 'no table at hand: the view alone');
	pg_assert_same(array('Text', 'Number', 'Number', 'Money', 'Date', 'Tick', 'Status', 'Text'), $out['words'], 'the type badge\'s words');
}

function test_data_view_rows_add_to_the_row()
{
	$out = data_view_rows_test_bind(
		'var t = _sdDataViewRowsTree([{ id: "11", name: "Region", type: "text" }]); var a = _sdDataViewAddPart(t, table.columns[1]);' .
		'var tr = t.children[0].children[0].children[2].children[0].children[0]; var head = t.children[0].children[0].children[1].children[0];' .
		'var card = { type: "root", props: {}, children: [{ type: "loop_area", props: {}, children: [{ type: "semantic", props: { tag: "div", cssClass: "card" }, children: [] }] }] };' .
		'var b = _sdDataViewAddPart(card, table.columns[0]);' .
		'var bare = { type: "root", props: {}, children: [{ type: "loop_area", props: {}, children: [] }] }; var c = _sdDataViewAddPart(bare, table.columns[0]);' .
		'var noLoop = _sdDataViewAddPart({ type: "root", props: {}, children: [] }, table.columns[0]);' .
		'out = { a: a, td: tr.children[1].props, th: head.children[1].props, b: b, p: card.children[0].children[0].children[0].props, c: c, bare: bare.children[0].children[0].props, noLoop: noLoop };');

	if ($out === null) {
		return;
	}

	pg_assert_true($out['a'] && $out['b'] && $out['c'], 'a part is added');
	pg_assert_same('td', $out['td']['tag'], 'a table row gets a cell');
	pg_assert_same(array('text' => '__data_col_12'), $out['td']['_bindings'], 'bound to the column');
	pg_assert_same('text-end', $out['td']['cssClass'], 'a money cell to the end, as the starter writes it');
	pg_assert_same(array('text' => '__data_head_12'), $out['th']['_bindings'], 'its heading beside the others');
	pg_assert_same('p', $out['p']['tag'], 'any other row gets a paragraph, inside the row');
	pg_assert_same(array('text' => '__data_col_11'), $out['p']['_bindings'], 'bound to the column');
	pg_assert_same('p', $out['bare']['tag'], 'an empty loop gets it straight in');
	pg_assert_false($out['noLoop'], 'nothing without the main loop');
}

function test_data_view_rows_fit_keeps_bindings()
{
	$out = data_view_rows_test_bind(
		'var t = _sdDataViewRowsTree([{ id: "11", name: "Region", type: "text" }, { id: "14", name: "Secret", type: "text" }]); var before = JSON.stringify(t);' .
		'var cfg = _sdDataViewFit({ table: 3, show: "rows", sort: "14", columns: ["14"] }, table);' .
		'out = { same: JSON.stringify(t) === before, cfg: cfg };');

	if ($out === null) {
		return;
	}

	pg_assert_true($out['same'], 'the fit never touches the layout: bindings kept, no part deleted');
	pg_assert_same('none', $out['cfg']['sort'], 'a sort by a closed column goes back to the table\'s order');
	pg_assert_same(array(), $out['cfg']['columns'], 'a closed column leaves the description');
}

function test_data_view_rows_binding_list_wired()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$part = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer_dataviewrows.js');

	pg_assert_contains('data-sw-dv-bind-add', $src, 'the panel draws "Add to the row"');
	pg_assert_contains("_sdPartCall('dataviewrows', 'addColumn'", $src, 'which the part carries out');
	pg_assert_contains('addColumn: addColumn', $part, 'the part answers it');
	pg_assert_contains("_sdT('A part reads a column closed to the site')", $src, 'the amber band\'s words');
	pg_assert_contains("regionType === 'data_view'", $src, 'Bind Data has a branch for the Data widget');
	pg_assert_contains("if (cfg && cfg.regionType === 'data_view')         return 'data_view';", $src, 'a part of a Data widget is known as one, not as a form list');
}

// The canvas's sample shaping: samples by column type (a status its first
// choice) until the answer, then the first row on the card and the next ones
// in the copies, no more than were read; none read keeps the card's samples.
function test_data_view_rows_canvas_sample_shaping()
{
	$out = data_view_rows_test_node(array('_sdDataViewSampleText', '_sdDataViewSampleRow', '_sdDataViewLoopRows'), '
		var cols = [{ id: "11", type: "text" }, { id: "12", type: "number" }, { id: "13", type: "money" },
			{ id: "14", type: "checkbox" }, { id: "15", type: "status", choices: [["open", "Open"], ["done", "Done"]] }, { id: "16", type: "formula" }];
		var read = [{ __data_col_11: "North" }, { __data_col_11: "South" }, { __data_col_11: "East" }];
		out = {
			sample: _sdDataViewSampleRow(cols),
			before: _sdDataViewLoopRows(cols, null, 2),
			read: _sdDataViewLoopRows(cols, read, 5),
			cut: _sdDataViewLoopRows(cols, read, 1),
			none: _sdDataViewLoopRows(cols, [], 2),
			nocount: _sdDataViewLoopRows(cols, read, 0)
		};
	');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('__data_col_11' => 'Sample text', '__data_col_12' => '1,250', '__data_col_13' => '1,250.00', '__data_col_14' => "\u{2713}", '__data_col_15' => 'Open', '__data_col_16' => '1,250'), $out['sample'], 'a sample per column type, a status its first choice');
	pg_assert_same($out['sample'], $out['before']['card'], 'before the answer the card holds samples');
	pg_assert_same(2, count($out['before']['copies']), 'and as many sample copies as asked');
	pg_assert_same('Sample text', $out['before']['copies'][1]['__data_col_11'], 'a sample copy holds the samples');
	pg_assert_same(0, $out['before']['real'], 'no real row before the answer');
	pg_assert_same('North', $out['read']['card']['__data_col_11'], 'the card holds the first row read');
	pg_assert_same(array('South', 'East'), array_column($out['read']['copies'], '__data_col_11'), 'the copies the next rows, no more than were read');
	pg_assert_same(2, $out['read']['real'], 'two real rows after the card');
	pg_assert_same(array('South'), array_column($out['cut']['copies'], '__data_col_11'), 'no more copies than the grid line and the limit allow');
	pg_assert_same($out['sample'], $out['none']['card'], 'no visible row: the card keeps its samples');
	pg_assert_same(array(), $out['none']['copies'], 'and no copy follows');
	pg_assert_same(array(), $out['nocount']['copies'], 'a copy count of none draws the card alone');
}

// The canvas reads its rows through a probe layout drawn by the site's own
// renderer: one span per open column in a main loop, the title and "more
// rows" once; the values come back escaped once, in the view's order.
function test_data_view_rows_canvas_probe_is_filled_as_the_site()
{
	$tree = data_view_rows_test_node(array('_sdDataViewProbeTree'), 'out = _sdDataViewProbeTree(["11", "12", "16"]);');

	if ($tree === null) {
		return;
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_data_view.php');
	$html = pg_data_view_widget_rows_view($tree, array('table' => 7, 'show' => 'rows', 'limit' => 2, 'format' => 'en'), 0, false, data_view_rows_test_reader(), data_view_rows_test_table(), array(), 41);

	pg_assert_same(1, substr_count($html, 'pg-dv-probe-ok'), 'the static part is drawn once');
	pg_assert_same(2, substr_count($html, 'pg-dv-probe-row'), 'one probe row per visible row, after the limit');
	pg_assert_same(6, substr_count($html, 'pg-dv-probe-cell'), 'one span per open column in each row');
	pg_assert_true(preg_match('/pg-dv-probe-title[^>]*>Regions</', $html) === 1, 'the title is the table\'s name');
	pg_assert_true(preg_match('/pg-dv-probe-more[^>]*>1 more rows</', $html) === 1, 'the more rows line is filled');
	pg_assert_true(strpos($html, 'South &lt;b&gt;&amp;&lt;/b&gt;') !== false, 'a value is escaped once');
	pg_assert_false(strpos($html, 'hidden-north') !== false, 'a closed column never comes back');
	pg_assert_false(strpos($html, '^^') !== false, 'no token is left');

	$refused = pg_data_view_widget_rows_view($tree, array('table' => 7, 'show' => 'rows', 'format' => 'en'), 0, false, data_view_rows_test_reader(), data_view_rows_test_table(array('site_view' => '0')), array(), 41);
	pg_assert_false(strpos($refused, 'pg-dv-probe') !== false, 'a refused read draws no probe: the canvas shows what comes instead');
}

// The canvas wiring: data_view among the ghost kinds, drawn by its own path.
function test_data_view_rows_canvas_wiring()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_true(strpos($js, 'catalog_listing: 1, data_view: 1 };') !== false, 'data_view is a ghost kind');
	pg_assert_true(strpos($js, "if (!_SD_GHOST_TYPES[type] || type === 'data_view') return;") !== false, 'its rows never come from widget_ghosts');
	pg_assert_true(strpos($js, "if (cfg.regionType === 'data_view') return _sdDataViewCopyRows(node, cfg);") !== false, 'the copies after the card are its rows');
	pg_assert_true(strpos($js, 'var _dv = _sdDataViewCardValue(fieldName, node);') !== false, 'the card reads its first row');
	pg_assert_true(strpos($js, '_sdDataViewRowsAppend(doc, inner, sid, cached.tree, cfg); return;') !== false, 'designed rows are asked for on the canvas');
	pg_assert_true(strpos($js, "_sdLoopCopyCount(_sdLoopAreaRowCards(node), parseInt(cfg.limit, 10) || 0)") !== false, 'the copies follow one grid line and the row limit');
}

// A Data gallery starter's row (pg_sw_starters('data_view')) filled by the
// editor: a part per chosen column bound to its cell, the first drawn as
// the lead, three sample columns bound to nothing with no table.
function test_data_view_rows_gallery_starter_columns()
{
	$out = data_view_rows_test_node(array('_sdDataViewSampleText', '_sdLgDataColumnNodes'),
		'var spec = { lead: { tag: "h3", cssClass: "h6 card-title" }, rest: { tag: "script", cssClass: "small" } };' .
		'var cols = [{ id: "11", name: "Region", type: "text" }, { id: "12", name: "Revenue", type: "money" }];' .
		'out = { cols: _sdLgDataColumnNodes(spec, cols), none: _sdLgDataColumnNodes(spec, null) };');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('h3', 'p'), array_map(function ($n) { return $n['props']['tag']; }, $out['cols']), 'the lead\'s tag, then a paragraph for a tag the editor does not write');
	pg_assert_same(array('h6 card-title', 'small'), array_map(function ($n) { return $n['props']['cssClass']; }, $out['cols']), 'each part\'s classes');
	pg_assert_same(array(array('text' => '__data_col_11'), array('text' => '__data_col_12')), array_map(function ($n) { return $n['props']['_bindings']; }, $out['cols']), 'each bound to its column\'s cell');
	pg_assert_same(array('Sample text', '1,250.00'), array_map(function ($n) { return $n['props']['text']; }, $out['cols']), 'a sample by the column\'s type');
	pg_assert_same(array('Name', 'Amount', 'Date'), array_map(function ($n) { return $n['props']['customName']; }, $out['none']), 'no table: the three sample columns');
	pg_assert_false(isset($out['none'][0]['props']['_bindings']), 'bound to nothing');
}

// A starter's date sample is the day it was written: a starter saved on an
// earlier day still follows the table chosen later.
function test_data_view_rows_refill_a_starter_written_another_day()
{
	$a = '[{ id: "11", name: "Region", type: "text", number: false }, { id: "16", name: "Opened", type: "date", number: false }]';
	$b = '[{ id: "21", name: "City", type: "text", number: false }]';
	$out = data_view_rows_test_node(array('_sdDataViewSampleText', '_sdDataViewRowsTree', '_sdDataViewRowsParts', '_sdDataViewRowsSig', '_sdDataViewRowsFill', '_sdListIsSourced'),
		'var old = function (t) { t.children[0].children[0].children[2].children[0].children[0].children.forEach(function (c) {' .
		' if (/^[0-9]{4}-/.test(c.props.text)) c.props.text = "2026-01-02"; }); return t; };' .
		'var t1 = old(_sdDataViewRowsTree(null)); var r1 = _sdDataViewRowsFill(t1, null, ' . $a . ');' .
		'var t2 = old(_sdDataViewRowsTree(' . $a . ')); var r2 = _sdDataViewRowsFill(t2, ' . $a . ', ' . $b . ');' .
		'out = { r1: r1, r2: r2, t1: JSON.stringify(t1), t2: JSON.stringify(t2) };');

	if ($out === null) {
		return;
	}

	pg_assert_true($out['r1'], 'the samples of an earlier day give way to the chosen table\'s columns');
	pg_assert_contains('__data_col_11', $out['t1'], 'its column bound');
	pg_assert_true($out['r2'], 'a row written on an earlier day follows another table');
	pg_assert_contains('__data_col_21', $out['t2'], 'the new table\'s column bound');
}

// "Add to the row" on a Data cards or Data list starter: the part goes
// beside the row's column parts, written as they are, never outside the
// card.
function test_data_view_rows_add_part_beside_the_columns()
{
	$out = data_view_rows_test_bind(
		'var sem = function (tag, cls, kids, b) { var p = { tag: tag, cssClass: cls }; if (b) p._bindings = { text: b }; return { type: "semantic", props: p, children: kids || [] }; };' .
		'var cards = function (kids) { return { type: "root", props: {}, children: [{ type: "loop_area", props: {}, children: [sem("div", "col-12 col-md-6", [sem("article", "card h-100", [sem("div", "card-body", kids)])])] }] }; };' .
		'var bound = cards([sem("h3", "h6 card-title", [], "__data_col_11"), sem("p", "card-text small mb-1", [], "__data_col_14")]);' .
		'var a = _sdDataViewAddPart(bound, table.columns[1]);' .
		'var samples = cards([sem("h3", "h6 card-title"), sem("p", "card-text small mb-1"), sem("p", "card-text small mb-1")]);' .
		'var b = _sdDataViewAddPart(samples, table.columns[1]);' .
		'var list = { type: "root", props: {}, children: [{ type: "loop_area", props: {}, children: [sem("li", "list-group-item", [sem("div", "fw-semibold", [], "__data_col_11")])] }] };' .
		'var c = _sdDataViewAddPart(list, table.columns[1]);' .
		'var col = function (t) { return t.children[0].children[0]; }; var body = function (t) { return col(t).children[0].children[0]; };' .
		'out = { a: a, b: b, c: c, colKids: col(bound).children.length, bound: body(bound).children.map(function (n) { return n.props; }),' .
		' samples: body(samples).children.length, sampleCol: col(samples).children.length, list: list.children[0].children[0].children.map(function (n) { return n.props; }) };');

	if ($out === null) {
		return;
	}

	pg_assert_true($out['a'] && $out['b'] && $out['c'], 'a part is added');
	pg_assert_same(1, $out['colKids'], 'nothing beside the card');
	pg_assert_same(3, count($out['bound']), 'the part goes into the card body');
	pg_assert_same('p', $out['bound'][2]['tag'], 'written as the column part before it');
	pg_assert_same('card-text small mb-1', $out['bound'][2]['cssClass'], 'with its classes');
	pg_assert_same(array('text' => '__data_col_12'), $out['bound'][2]['_bindings'], 'bound to the column');
	pg_assert_same(4, $out['samples'], 'with sample parts only, the card body still takes it');
	pg_assert_same(1, $out['sampleCol'], 'nothing beside that card either');
	pg_assert_same('div', $out['list'][1]['tag'], 'a list item gets the tag of its column part');
	pg_assert_same(array('text' => '__data_col_12'), $out['list'][1]['_bindings'], 'bound to the column');
}

// A Data cards or Data list starter chosen before its table: its sample
// parts follow the table chosen later, or every row on the site printed
// "Sample text". A part the person changed is kept.
function test_data_view_rows_refill_a_gallery_starter()
{
	$a = '[{ id: "11", name: "Region", type: "text", number: false }, { id: "12", name: "Revenue", type: "money", number: true }]';
	$b = '[{ id: "21", name: "City", type: "text", number: false }, { id: "22", name: "Opened", type: "date", number: false }, { id: "23", name: "Count", type: "number", number: true }]';
	$out = data_view_rows_test_node(array('_sdDataViewSampleText', '_sdDataViewRowsTree', '_sdDataViewRowsParts', '_sdDataViewRowsSig', '_sdDataViewRowsFill',
		'_sdDataViewColumnsFill', '_sdListIsSourced', '_sdLgDataColumnNodes'),
		'var cards = function (cols) { return { type: "root", props: {}, children: [{ type: "loop_area", props: {}, children: [{ type: "semantic", props: { tag: "div", cssClass: "col-12" }, children: [' .
		' { type: "semantic", props: { tag: "div", cssClass: "card-body" }, children: _sdLgDataColumnNodes({ lead: { tag: "h3", cssClass: "h6 card-title" }, rest: { tag: "p", cssClass: "card-text small mb-1" } }, cols) }] }] }] }; };' .
		'var body = function (t) { return t.children[0].children[0].children[0].children; };' .
		'var t1 = cards(null); body(t1)[2].props.text = "2026-01-02"; var r1 = _sdDataViewColumnsFill(t1, null, ' . $a . ');' .
		'var r2 = _sdDataViewColumnsFill(t1, ' . $a . ', ' . $b . ');' .
		'var t3 = cards(' . $a . '); body(t3)[1].props.text = "Revenue:"; var r3 = _sdDataViewColumnsFill(t3, ' . $a . ', ' . $b . ');' .
		'var t4 = _sdDataViewRowsTree(null); var r4 = _sdDataViewColumnsFill(t4, null, ' . $a . ');' .
		'out = { r1: r1, r2: r2, r3: r3, r4: r4, t1: body(t1).map(function (n) { return n.props; }), t3: JSON.stringify(t3) };');

	if ($out === null) {
		return;
	}

	pg_assert_true($out['r1'], 'the samples give way to the chosen table\'s columns');
	pg_assert_true($out['r2'], 'parts the starter wrote follow another table');
	pg_assert_same(3, count($out['t1']), 'one part per column');
	pg_assert_same('h3', $out['t1'][0]['tag'], 'the first as the lead');
	pg_assert_same('h6 card-title', $out['t1'][0]['cssClass'], 'with its classes');
	pg_assert_same(array('text' => '__data_col_21'), $out['t1'][0]['_bindings'], 'bound to the new table\'s column');
	pg_assert_same('p', $out['t1'][2]['tag'], 'the others as the rest');
	pg_assert_same('card-text small mb-1', $out['t1'][2]['cssClass'], 'with their classes');
	pg_assert_same(array('text' => '__data_col_23'), $out['t1'][2]['_bindings'], 'bound in order');
	pg_assert_false($out['r3'], 'parts the person changed are kept');
	pg_assert_contains('__data_col_11', $out['t3'], 'their bindings kept');
	pg_assert_false($out['r4'], 'a table row is left to the table starter\'s own refill');

	$part = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer_dataviewrows.js');
	pg_assert_contains('_sdDataViewRowsFill(copy, prevCols, nextCols) && !_sdDataViewColumnsFill(copy, prevCols, nextCols)', $part, 'another table refills either starter');
}
