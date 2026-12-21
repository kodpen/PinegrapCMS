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
