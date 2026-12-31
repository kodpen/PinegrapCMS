<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a system widget's settings changed in two windows of the Page
 * Design Studio: a row of the widget's panel changes its own value or entry
 * in the stored settings and leaves what another window saved. The editor's
 * functions are cut out of assets/js/style_designer.src.js and run under
 * Node; on a machine without Node those cases are skipped.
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

// What $steps leaves in `out`, run after the named functions of the editor.
function widget_settings_two_windows_test_node($names, $steps)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$js = '';

	foreach ($names as $name) {
		$found = preg_match('/\n    function ' . $name . '\([^)]*\) \{\n.*?\n    \}\n/s', $source, $match);
		pg_assert_same(1, $found, $name . '() is in the editor');
		$js .= $found ? $match[0] : '';
	}

	$file = tempnam(sys_get_temp_dir(), 'pgwset');
	file_put_contents($file, $js . "\nvar out = {};\n" . $steps . "\nconsole.log(JSON.stringify(out));\n");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

function test_widget_settings_form_binding_changes_the_form_alone()
{
	$answer = widget_settings_two_windows_test_node(array('_swFormBound', '_swNewRecordWidget'), <<<'JS'
out.other = _swFormBound({ regionType: 'form_item_view', custom_form_page_id: 3, detail_page_id: 9, items_per_page: 33, filters: [1] }, 4);
out.same = _swFormBound({ regionType: 'form_list_view', custom_form_page_id: 4, detail_page_id: 9 }, 4);
out.older = _swFormBound({ regionType: 'blog_list', form_page_id: 3, detail_page_id: 9 }, 4);
out.tab = _swFormBound({}, 'tab:p1');
JS
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('regionType' => 'form_item_view', 'custom_form_page_id' => 4, 'items_per_page' => 33, 'filters' => array(1)), $answer['other'], 'only the old form\'s detail page goes');
	pg_assert_same(9, $answer['same']['detail_page_id'], 'a form another window bound keeps the detail page picked for it');
	pg_assert_same(array('regionType' => 'form_list_view', 'custom_form_page_id' => 4), $answer['older']);
	pg_assert_same(array('custom_form_page_id' => 'tab:p1', 'regionType' => 'form_list_view'), $answer['tab']);
}

function test_widget_settings_a_tick_changes_its_own_entry()
{
	$answer = widget_settings_two_windows_test_node(array('_swListSwitched'), <<<'JS'
var all = [1, 2, 3, 5];
out.on = _swListSwitched([1, 2], all, 3, true, [1], 0);
out.off = _swListSwitched([1, 2, 5], all, 1, false, [1], 0);
out.order = _swListSwitched(['5', 1], all, 2, true, [5, 1], 0);
out.gone = _swListSwitched([1, 9], all, 1, false, [1, 9], 0);
out.newer = _swListSwitched([1, 8], all, 1, false, [1], 0);
out.full = _swListSwitched([1, 2], all, 3, true, [1], 2);
out.none = _swListSwitched(undefined, all, 3, true, [], 0);
JS
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(1, 2, 3), $answer['on'], 'a tick of the other window stays');
	pg_assert_same(array(2, 5), $answer['off']);
	pg_assert_same(array(1, 2, 5), $answer['order'], 'in the order of the panel, as its boxes write them');
	pg_assert_same(array(), $answer['gone'], 'a deleted calendar this window knew of goes');
	pg_assert_same(array(8), $answer['newer'], 'one made since the panel was drawn stays');
	pg_assert_same(array(1, 2), $answer['full'], 'a list the other window filled takes no other');
	pg_assert_same(array(3), $answer['none']);
}

function test_widget_settings_a_row_changes_itself()
{
	$answer = widget_settings_two_windows_test_node(array('_swRowsChanged'), <<<'JS'
var r = function (f, v, o) { return { field: f, operator: o || 'eq', value: v }; };
var a = r('a', '1'), b = r('b', '2');
var run = function (stored, at, parts, row) { return _swRowsChanged(stored, { at: at, count: 2, seen: [a, b][at], row: row, id: 'field', parts: parts }).map(function (x) { return x.field + ' ' + x.operator + ' ' + x.value; }).join(', '); };
out.alone = run([a, b], 0, ['value'], r('a', 'M'));
out.added = run([a, b, r('c', '3')], 0, ['value'], r('a', 'M'));
out.add = run([a, r('b', 'T')], -1, null, r('', ''));
out.moved = run([b], 1, ['value'], r('b', 'M'));
out.other_part = run([r('a', 'T'), b], 0, ['operator'], r('a', '1', 'neq'));
out.deleted = run([r('a', 'T'), b], 1, null, b);
out.deleted_twice = run([b], 0, null, a);
out.gone = run([b], 0, ['value'], r('a', 'M'));
out.another_field = run([r('z', '7'), b], 0, ['value'], r('a', 'M'));
out.field = run([a, b], 0, ['field', 'value'], r('n', ''));
out.kept = a.value;
JS
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same('a eq M, b eq 2', $answer['alone']);
	pg_assert_same('a eq M, b eq 2, c eq 3', $answer['added'], 'a row the other window added stays');
	pg_assert_same('a eq 1, b eq T,  eq ', $answer['add'], 'a value the other window typed stays');
	pg_assert_same('b eq M', $answer['moved'], 'the row is found where it stands now');
	pg_assert_same('a neq T, b eq 2', $answer['other_part'], 'two parts of one row, one from each window');
	pg_assert_same('a eq T', $answer['deleted']);
	pg_assert_same('b eq 2', $answer['deleted_twice'], 'the row that took its place is not deleted');
	pg_assert_same('b eq 2, a eq M', $answer['gone'], 'a change to a row deleted meanwhile is kept');
	pg_assert_same('z eq 7, b eq 2, a eq M', $answer['another_field'], 'a value is not written under another field');
	pg_assert_same('n eq , b eq 2', $answer['field']);
	pg_assert_same('1', $answer['kept'], 'the rows given are not changed in place');
}

function test_widget_settings_a_column_opened_since_is_known()
{
	$answer = widget_settings_two_windows_test_node(array('_sdDataViewNamesNewer'), <<<'JS'
var T = { columns: [{ id: '11' }, { id: '12' }] };
out.known = _sdDataViewNamesNewer({ columns: ['11'], values: ['12'], where: [{ column: 11 }], label: '11', sort: 'label' }, T);
out.column = _sdDataViewNamesNewer({ columns: ['11', '14'] }, T);
out.condition = _sdDataViewNamesNewer({ where: [{ column: 14 }] }, T);
out.sort = _sdDataViewNamesNewer({ sort: '14' }, T);
out.no_table = _sdDataViewNamesNewer({ columns: ['14'] }, null);
JS
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('known' => false, 'column' => true, 'condition' => true, 'sort' => true, 'no_table' => false), $answer);
}

// Every row writes through the one function that reads the stored settings
// first.
function test_widget_settings_have_one_writer()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_same(1, substr_count($js, "sub_action: 'update_config'"), 'no row sends the settings its window holds');
	pg_assert_contains('_patchSysCfg(sid, function (cfg) { _swFormBound(cfg, newFormId, _swFormCollOn(newFormId)); }', $js, 'the form binding');
	pg_assert_contains('cfg.sort_options = _swListSwitched(had, keys, key, on, seen, 0);', $js, 'the sort options');
	pg_assert_contains('cfg[key] = _swListSwitched(cfg[key], all, value, on, seen, max);', $js, 'the calendars and the comment pages');
	pg_assert_contains('cfg[key] = _swRowsChanged(cfg[key], change);', $js, 'the filters');
	pg_assert_same(2, substr_count($js, 'cfg.where = _swRowsChanged(cfg.where, change);'), 'the conditions of a Data widget');
	pg_assert_contains('if (_elsewhere) { render(); renderProperties(); }', $js, 'the panel shows what the other window saved');
}
