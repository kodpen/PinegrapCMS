<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Data widget's panel: the tables it offers a person
 * (pg_data_view_widget_tables_shape(), only the columns a table opens to
 * the site, a closed table with none), the description held to the chosen
 * table (_sdDataViewFit() in style_designer.src.js, under Node; skipped
 * without it) and the places the panel is wired in.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The columns of the sample table, as ws_wtable_columns() gives them.
function data_view_panel_columns()
{
	return array(
		'11' => array('id' => 11, 'name' => 'Month', 'type' => 'text', 'options' => array()),
		'12' => array('id' => 12, 'name' => 'Sales', 'type' => 'number', 'options' => array()),
		'13' => array('id' => 13, 'name' => 'Email', 'type' => 'text', 'options' => array()),
		'14' => array('id' => 14, 'name' => 'State', 'type' => 'status', 'options' => array('choices' => array(
			array('key' => 'open', 'label' => 'Open', 'color' => ''),
			array('key' => 'done', 'label' => 'Done', 'color' => ''),
		))),
		'15' => array('id' => 15, 'name' => 'Owner', 'type' => 'person', 'options' => array()),
	);
}

function test_data_view_panel_tables_shape()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/data_view.php');
	pg_data_view_load();
	$rules = json_encode(array('columns' => array(11, 12, 14, 15)));
	$tables = array(
		array('id' => 3, 'name' => 'Sales', 'site_view' => 3, 'site_add' => 0, 'site_update' => 0, 'site_delete' => 0, 'site_rules' => $rules),
		array('id' => 4, 'name' => 'Private', 'site_view' => 0, 'site_add' => 0, 'site_update' => 0, 'site_delete' => 0, 'site_rules' => $rules),
		array('id' => 5, 'name' => 'Nothing open', 'site_view' => 2, 'site_add' => 0, 'site_update' => 0, 'site_delete' => 0, 'site_rules' => null),
		array('id' => 0, 'name' => 'No id'),
	);
	$asked = array();
	$shape = pg_data_view_widget_tables_shape($tables, function ($id) use (&$asked) {
		$asked[] = $id;

		return data_view_panel_columns();
	});

	pg_assert_same(array(3, 4, 5), array_column($shape, 'id'), 'every table with an id, in order');
	pg_assert_same(array('open', 'closed', 'closed'), array_column($shape, 'state'), 'View open with an open column; closed otherwise');
	pg_assert_same(array(3, 5), $asked, 'a table whose View is closed has its columns never read');
	pg_assert_same(array('11', '12', '14'), array_column($shape[0]['columns'], 'id'), 'only the columns the rules open and the site reads (a person column is not read)');
	pg_assert_same(array(), $shape[1]['columns'], 'a closed table lists no column');
	pg_assert_same(array(), $shape[2]['columns'], 'a table that opens no column lists none');
	pg_assert_false(strpos(json_encode($shape), 'Email') !== false, 'a closed column\'s name never leaves the server');
	pg_assert_same(array(false, true, false), array_column($shape[0]['columns'], 'number'), 'a number column is a chart value');
	pg_assert_same(array(array('open', 'Open'), array('done', 'Done')), $shape[0]['columns'][2]['choices'], 'a status column carries its choices');
	pg_assert_same(ws_wtable_where_type_operators('number'), array_column($shape[0]['columns'][1]['ops'], 0), 'a column carries the comparisons its kind takes');
	pg_assert_same(3, $shape[0]['view'], 'the View level');
}

// Runs $script with _sdDataViewFit() taken from the editor's source.
function data_view_panel_fit_run($script)
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$at = strpos($src, 'function _sdDataViewFit(');
	pg_assert_true($at !== false, '_sdDataViewFit() is in the editor');
	$out = array();
	$code = 1;

	if ($at === false || !function_exists('exec') || (@exec('node --version 2>&1', $out, $code) === false) || ($code !== 0)) {
		return null;
	}

	$depth = 0;
	$end = strpos($src, '{', $at);

	for ($i = $end, $n = strlen($src); $i < $n; $i++) {
		if ($src[$i] === '{') {
			$depth++;
		} elseif (($src[$i] === '}') && (--$depth === 0)) {
			break;
		}
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgdv');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, substr($src, $at, $i - $at + 1) . "\nvar out = null;\n" . $script . "\nconsole.log(JSON.stringify(out));\n");
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return ($code === 0) ? json_decode(implode("\n", $out), true) : null;
}

function test_data_view_panel_fit()
{
	$table = json_encode(array('id' => 3, 'columns' => array(
		array('id' => '11', 'number' => false, 'ops' => array(array('eq', 'is'), array('contains', 'contains'))),
		array('id' => '12', 'number' => true, 'ops' => array(array('gt', 'is more than'))),
		array('id' => '16', 'number' => true, 'ops' => array(array('gt', 'is more than'))),
	)));
	$out = data_view_panel_fit_run('var T = ' . $table . ';
		out = {
			fresh: _sdDataViewFit({ table: 3, show: "chart", kind: "bar", group: "none" }, T),
			closed: _sdDataViewFit({ table: 3, show: "chart", kind: "donut", label: "13", values: ["13", "12", "16"], columns: ["13"],
				where: [{ column: 13, op: "eq", value: "x" }, { column: 12, op: "contains", value: "1" }, { column: 12, op: "gt", value: 5 }] }, T),
			table: _sdDataViewFit({ table: 3, show: "table", label: "12", limit: 500, colours: ["#ABCDEF", "red", "#123"] }, T),
			count: _sdDataViewFit({ table: 3, show: "chart", group: "count", values: ["12"] }, T),
			nonum: _sdDataViewFit({ table: 3, show: "chart" }, { columns: [{ id: "11", number: false, ops: [] }] }),
			untouched: _sdDataViewFit({ table: 9, values: ["99"] }, null)
		};');

	if ($out === null) {
		return;
	}

	pg_assert_same('11', $out['fresh']['label'], 'a new chart takes the first column that is no number as its labels');
	pg_assert_same(array('12'), $out['fresh']['values'], 'and the first number column as its value');
	pg_assert_same(array(), $out['fresh']['columns'], 'a chart names no table columns');
	pg_assert_same(array('12'), $out['closed']['values'], 'a closed column is never a value; a donut keeps one');
	pg_assert_same('11', $out['closed']['label'], 'a closed label falls back to an open column');
	pg_assert_same(array(), $out['closed']['columns'], 'a closed column is never listed');
	pg_assert_same(array(array('column' => 12, 'op' => 'gt', 'value' => '5')), $out['closed']['where'], 'a condition on a closed column or with a comparison its column does not take is dropped');
	pg_assert_same(array('11', '12', '16'), $out['table']['columns'], 'a table with no columns shows every open column');
	pg_assert_same('12', $out['table']['label'], 'a table keeps a label among its columns');
	pg_assert_same(100, $out['table']['limit'], 'a table shows 100 rows at most');
	pg_assert_same(array('#abcdef'), $out['table']['colours'], 'colours only as #rrggbb');
	pg_assert_same(array(), $out['count']['values'], 'counting rows takes no value');
	pg_assert_same('count', $out['nonum']['group'], 'a table with no number column counts rows');
	pg_assert_same(array('99'), $out['untouched']['values'], 'without the table\'s columns the description is left as it is');
}

// A checkbox condition holds 1 or 0 as the site reads it: an empty value
// is an unticked box there (ws_wtable_where_value()), never a ticked one.
function test_data_view_panel_fit_checkbox_condition()
{
	$table = json_encode(array('id' => 3, 'columns' => array(
		array('id' => '11', 'type' => 'text', 'number' => false, 'ops' => array(array('eq', 'is'))),
		array('id' => '17', 'type' => 'checkbox', 'number' => false, 'ops' => array(array('eq', 'is'), array('neq', 'is not'))),
	)));
	$out = data_view_panel_fit_run('var T = ' . $table . ';
		out = _sdDataViewFit({ table: 3, show: "table", where: [
			{ column: 17, op: "eq", value: "" }, { column: 17, op: "neq", value: "true" }, { column: 11, op: "eq", value: "" }
		] }, T).where;');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		array('column' => 17, 'op' => 'eq', 'value' => '0'),
		array('column' => 17, 'op' => 'neq', 'value' => '1'),
		array('column' => 11, 'op' => 'eq', 'value' => ''),
	), $out, 'a checkbox condition stores 1 or 0, an empty value as the unticked box the site reads; a text keeps its value');
	pg_assert_same(0, ws_wtable_where_value(array('type' => 'checkbox'), ''), 'the site reads an empty checkbox value as unticked');
}

// An unticked box's condition becomes "is empty" when the column stops being
// a checkbox (ws_wtable_retype_condition()): a panel that still knows the
// column as a checkbox keeps it, or the page would show every row.
function test_data_view_panel_fit_keeps_an_empty_condition()
{
	$table = json_encode(array('id' => 3, 'columns' => array(
		array('id' => '17', 'type' => 'checkbox', 'number' => false, 'ops' => array(array('eq', 'is'), array('neq', 'is not'))),
	)));
	$out = data_view_panel_fit_run('var T = ' . $table . ';
		out = _sdDataViewFit({ table: 3, show: "table", where: [
			{ column: 17, op: "empty", value: "" }, { column: 17, op: "not_empty", value: "" }, { column: 17, op: "gte", value: "5" }
		] }, T).where;');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('empty', 'not_empty'), array_column($out, 'op'));
}

function test_data_view_panel_checkbox_condition_starts_ticked()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_true(strpos($js, 'function _sdDataViewWhereStart(col)') !== false, 'a condition\'s start is one function');
	pg_assert_same(3, substr_count($js, '_sdDataViewWhereStart(col)'), 'a new condition and a condition moved to another column start from it');
	pg_assert_true(strpos($js, "value: (col.type === 'checkbox') ? '1' : ''") !== false, 'a checkbox condition starts as Ticked, the first choice its list shows');
}

function test_data_view_panel_wired()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_true(strpos($js, "systemSection += sect('bi-bar-chart-line', _sdT('Data Settings'), _sdDataViewPanel(sid, _cfg));") !== false, 'the panel draws the Data settings card');
	pg_assert_true(strpos($js, "_sdDataViewWire(document.getElementById('sd-properties') || document);") !== false, 'its controls are wired with the widget panel');
	pg_assert_true(strpos($js, "_pgApiPost('data_view_tables'") !== false, 'it asks the server for the tables');

	$panel = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/designer.php');
	pg_assert_true(strpos($panel, "case 'data_view_tables':") !== false, 'designer/data_view_tables answers');
	pg_assert_true(in_array('data_view_tables', pg_page_cache_panel_sub_actions()['designer']['clean'], true), 'a read that leaves stored pages alone');
	pg_assert_false(preg_match("/\\\$content_ok = array\\([^;]*'data_view_tables'/s", $panel) === 1, 'the content roles do not change a widget\'s settings');
}

// Only JSON keeps its show and reads as a table; "Also add as JSON" is json: 1 on a chart or a table, nothing when off.
function test_data_view_panel_fit_json()
{
	$table = json_encode(array('id' => 3, 'columns' => array(
		array('id' => '11', 'number' => false, 'ops' => array()),
		array('id' => '12', 'number' => true, 'ops' => array()),
	)));
	$out = data_view_panel_fit_run('var T = ' . $table . ';
		out = {
			only: _sdDataViewFit({ table: 3, show: "json", json: 1, limit: 500, columns: ["13"] }, T),
			chart: _sdDataViewFit({ table: 3, show: "chart", json: true }, T),
			table: _sdDataViewFit({ table: 3, show: "table", json: "1" }, T),
			off: _sdDataViewFit({ table: 3, show: "table", json: 0 }, T),
			odd: _sdDataViewFit({ table: 3, show: "chart", json: "yes" }, T),
			bad: _sdDataViewFit({ table: 3, show: "csv" }, T)
		};');

	if ($out === null) {
		return;
	}

	pg_assert_same('json', $out['only']['show'], 'Only JSON keeps its show');
	pg_assert_false(array_key_exists('json', $out['only']), 'Only JSON needs no switch');
	pg_assert_same(array('11', '12'), $out['only']['columns'], 'no open column ticked: every open column, as a table');
	pg_assert_same('11', $out['only']['label']);
	pg_assert_same(100, $out['only']['limit'], 'up to 100 rows');
	pg_assert_same(1, $out['chart']['json'], 'the switch on a chart');
	pg_assert_same(1, $out['table']['json'], 'and on a table');
	pg_assert_false(array_key_exists('json', $out['off']), 'off: nothing stored, as before the switch');
	pg_assert_false(array_key_exists('json', $out['odd']), 'an odd value is off');
	pg_assert_same('chart', $out['bad']['show'], 'an unknown show is a chart');

	// What the panel stores, the site's check takes.
	foreach (array('only', 'chart', 'table', 'off') as $name) {
		pg_assert_true(pg_data_view_check($out[$name])['ok'], $name . ': the site takes it');
	}
}

function test_data_view_panel_json_controls()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("['json', _sdT('Only JSON')]", $js, 'Show as offers Only JSON');
	pg_assert_contains('data-sw-dv-json="1"', $js, 'the switch for a chart or a table');
	pg_assert_contains("_sdDataViewWrite(sidOf(el), function (cfg) { cfg.json = on ? 1 : 0; });", $js, 'it writes json');
	pg_assert_contains("_sdDataViewSample(doc, cfg.show === 'json')", $js, 'the canvas says Only JSON draws nothing');

	foreach (array('Only JSON', 'Also add as JSON', 'Anyone can copy these rows from the page\'s source; a cached page keeps them as old as the cache.', 'This Data view is added to the page as JSON only.') as $en) {
		pg_assert_true(isset(pg_lang_map('tr')[$en]), 'Turkish for: ' . $en);
	}
}
