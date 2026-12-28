<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a detail widget keeps back what its list keeps back: the date
 * fields a form's lists hold records by, the widgets that lack such a filter,
 * the Site health hint and the upgrade step.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/functions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/detail_date_filter.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/health_gauge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/migration_step_run.php');

function detail_date_filter_test_until($field = 'Release', $operator = 'is less than or equal to', $dynamic = 'current date')
{
	return array('field' => $field, 'operator' => $operator, 'value' => '', 'dynamic_value' => $dynamic);
}

function detail_date_filter_test_list(array $filters, array $more = array())
{
	return array('form' => 8, 'cfg' => $more + array('regionType' => 'form_list_view', 'custom_form_page_id' => 8, 'filters' => $filters));
}

function detail_date_filter_test_view(array $more = array())
{
	return array('form' => 8, 'cfg' => $more + array('regionType' => 'form_item_view', 'custom_form_page_id' => 8, 'access_control' => 'public'));
}

function test_detail_date_filter_missing()
{
	$until = detail_date_filter_test_until();
	$list = detail_date_filter_test_list(array($until));
	$view = detail_date_filter_test_view();

	foreach (array(
		'no filter'                        => array(array(2), array(1 => $list, 2 => $view)),
		'another filter'                   => array(array(2), array(1 => $list, 2 => detail_date_filter_test_view(array('filters' => array(array('field' => 'status', 'operator' => 'is equal to', 'value' => 'Open')))))),
		'the same filter'                  => array(array(), array(1 => $list, 2 => detail_date_filter_test_view(array('filters' => array(detail_date_filter_test_until('release')))))),
		'the same field, another clock'    => array(array(), array(1 => $list, 2 => detail_date_filter_test_view(array('filters' => array(detail_date_filter_test_until('release', 'is less than', 'current date and time')))))),
		'the older name of a list'         => array(array(2), array(1 => detail_date_filter_test_list(array($until), array('regionType' => 'blog_list')), 2 => $view)),
		'a list of another form'           => array(array(), array(1 => array('form' => 9) + $list, 2 => $view)),
		'a list without a date'            => array(array(), array(1 => detail_date_filter_test_list(array()), 2 => $view)),
		'a list up to a fixed day'         => array(array(), array(1 => detail_date_filter_test_list(array(array('value' => '2026-01-01', 'dynamic_value' => '') + $until)), 2 => $view)),
		'a list of what is coming beside'  => array(array(), array(1 => $list, 3 => detail_date_filter_test_list(array(detail_date_filter_test_until('Release', 'is greater than'))), 2 => $view)),
		'a list for its viewer alone'      => array(array(), array(1 => detail_date_filter_test_list(array($until), array('viewer_filter' => 1)), 2 => $view)),
		'a view for the submitter alone'   => array(array(), array(1 => $list, 2 => detail_date_filter_test_view(array('access_control' => 'submitter_only')))),
		'a view of no form yet'            => array(array(), array(1 => $list, 2 => array('form' => 0) + $view)),
		'two views, one with the filter'   => array(array(4), array(1 => $list, 2 => detail_date_filter_test_view(array('filters' => array($until))), 4 => $view)),
	) as $what => $case) {
		pg_assert_same($case[0], pg_detail_date_filter_missing($case[1]), $what);
	}
}

// No shipped template opens with a widget the hint names.
function test_detail_date_filter_no_template_is_named()
{
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$template = pg_design_template(basename($file, '.php'));
		$widgets = array();
		$forms = array();

		foreach (is_array($template) ? (array) ($template['widgets'] ?? array()) : array() as $widget) {
			$form = (string) ($widget['config']['custom_form_page_id'] ?? '');

			if ($form !== '') {
				$forms[$form] = $forms[$form] ?? count($forms) + 1;
				$widgets[] = array('form' => $forms[$form], 'cfg' => $widget['config']);
			}
		}

		pg_assert_same(array(), pg_detail_date_filter_missing($widgets), basename($file, '.php'));
		gc_collect_cycles();
	}
}

function test_detail_date_filter_site_health()
{
	$widget = array('name' => 'course-detail <b>', 'page' => 'course', 'href' => '/pinegrap/edit_system_style.php?id=3&page=5');
	$rows = pg_detail_date_filter_rows(array($widget));

	pg_assert_same(1, count($rows));
	pg_assert_same(PG_DETAIL_DATE_FILTER_NAMED + 1, count(pg_detail_date_filter_rows(array_fill(0, PG_DETAIL_DATE_FILTER_NAMED + 3, $widget))), 'the rest are one row');

	$html = pg_system_status_chips(array(array(
		'key' => 'Detail Date Filters', 'state' => 'info', 'icon' => 'bi-calendar-check', 'title' => 'Detail Date Filters', 'label' => 'Date filters',
		'message' => 'What it means', 'value' => '1 widget', 'generic' => false, 'href' => '', 'detail' => $rows,
	)), 2);

	pg_assert_contains('course-detail &lt;b&gt; (course)', $html);
	pg_assert_contains('edit_system_style.php?id=3&amp;page=5', $html);
	pg_assert_contains('What it means', $html);

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/system_status.php');
	pg_assert_contains("'Detail Date Filters'", $source);
	pg_assert_same(0, preg_match("/'Detail Date Filters'\s*=> \\\$weights/", $source), 'reported, not scored');
	pg_assert_true(isset(pg_maintenance_scan_fix_map()['check']['Detail Date Filters']));
	pg_assert_same(2, substr_count(pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/shared_component.php'), 'pg_system_status_forget();'), 'a saved widget drops the kept answer');
}

// The step over a stored widget. $config and $tree are the template's own;
// put(id, config, tree) stores a widget of form 8, held() tells whether
// widget 2 has the filter.
function detail_date_filter_step_run($body)
{
	return pg_test_migration_step_run('$shipped = json_decode(file_get_contents(' . var_export(__DIR__ . '/fixtures/detail_widget_shipped.json', true) . "), true);\n" . <<<'PHP'
$pdo->exec("CREATE TABLE shared_components (id INTEGER PRIMARY KEY, name TEXT, tree_json TEXT, system_region_config TEXT, updated_at INTEGER)");
$pdo->exec("CREATE TABLE form_fields (id INTEGER PRIMARY KEY, page_id INTEGER, name TEXT, type TEXT)");
$pdo->exec("INSERT INTO form_fields VALUES (1, 8, 'aired', 'date')");
$step = 'upgrade_2026_11_0_detail_date_filter';
$until = array('field' => 'aired', 'operator' => 'is less than or equal to', 'value' => '', 'dynamic_value' => 'current date');
$config = array('custom_form_page_id' => 8) + $shipped['config'];
$tree = $shipped['tree'];
$list = array('regionType' => 'form_list_view', 'custom_form_page_id' => 8, 'filters' => array($until));
function put($id, $config, $tree = array()) {
	$GLOBALS['pdo']->prepare('REPLACE INTO shared_components VALUES (?, ?, ?, ?, 77)')->execute(array($id, 'widget-' . $id, json_encode($tree), json_encode($config)));
}
function held() {
	$row = db_item('SELECT * FROM shared_components WHERE id = 2');
	$stored = json_decode($row['system_region_config'], true);
	return (($stored['filters'] ?? array()) === array($GLOBALS['until'])) && ((int) $row['updated_at'] === 77) && ($row['tree_json'] === json_encode($GLOBALS['stored_tree'])) && ($stored['template_origin'] === $GLOBALS['config']['template_origin']);
}
$stored_tree = $tree;
put(1, $list);
PHP
		. "\n" . $body);
}

function test_detail_date_filter_step_fills_the_shipped_widget_once()
{
	$run = detail_date_filter_step_run(<<<'PHP'
put(2, $config, $tree);
$out['first'] = array(count(run($step)), count($writes), held());
$out['second'] = array(count(run($step)), count($writes), held());

// The order of the keys, the ids, the date and the names of the pages are not the owner's.
$writes = array();
$turn = function ($node) use (&$turn) {
	foreach ($node as $key => $value) { if (is_array($value)) { $node[$key] = $turn($value); } }
	if (isset($node['_id'])) { $node['_id'] = 'x' . $node['_id']; }
	if (isset($node['page_id'])) { $node['page_id'] = '412'; }
	if (isset($node['href']) && (strpos($node['href'], '/') === 0)) { $node['href'] = '/site/episodes-12'; }
	if (($node['_bindings']['text'] ?? '') === 'aired') { $node['text'] = '2025-02-28'; }
	return (array_keys($node) === range(0, count($node) - 1)) ? $node : array_reverse($node, true);
};
$stored_tree = $turn($tree);
put(2, array_reverse($config, true), $stored_tree);
run($step);
$out['turned'] = array(count($writes), held());
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(2, 1, true), $run['first'] ?? $run, 'the filter and nothing else of the widget');
	pg_assert_same(array(1, 1, true), $run['second'], 'a rerun writes nothing');
	pg_assert_same(array(1, true), $run['turned']);
}

function test_detail_date_filter_step_leaves_a_changed_widget_and_names_it()
{
	$run = detail_date_filter_step_run(<<<'PHP'
$try = function ($config, $tree) use ($step) {
	$GLOBALS['writes'] = array();
	put(2, $config, $tree);
	$notes = run($step);
	return array(count($GLOBALS['writes']), (count($notes) === 1) && (strpos($notes[0], '"widget-2"') !== false));
};
$text = $tree;
$text['children'][0]['children'][0]['children'][1]['props']['text'] = 'Nothing here';
$link = $tree;
$link['children'][0]['children'][0]['children'][3]['props']['href'] = '/archive';
$short = $tree;
array_pop($short['children'][0]['children']);
$out['text'] = $try($config, $text);
$out['link'] = $try($config, $link);
$out['part'] = $try($config, $short);
$out['setting'] = $try(array('not_found_message' => 'Gone') + $config, $tree);
$out['emptied filters'] = $try($config + array('filters' => array()), $tree);
put(3, array('filters' => array()) + $list);
$out['another list shows every date'] = $try($config, $tree);
$pdo->exec('DELETE FROM shared_components WHERE id = 3');
$pdo->exec("UPDATE form_fields SET type = 'text box'");
$out['the field is no date'] = $try($config, $tree);
PHP
	);

	if ($run === null) {
		return;
	}

	foreach (isset($run['text']) ? $run : array('run' => $run) as $what => $answer) {
		pg_assert_same(array(0, true), $answer, $what);
	}
}

// Two detail widgets of one form with two lists: each takes the filter of the
// lists, and neither waits for the other. The lists are only read.
function test_detail_date_filter_step_fills_every_detail_widget_of_a_form()
{
	$run = detail_date_filter_step_run(<<<'PHP'
put(2, $config, $tree);
put(3, $list);
put(4, $config, $tree);
$read = function ($ids) { return array_column(db_items('SELECT system_region_config FROM shared_components WHERE id IN (' . $ids . ') ORDER BY id'), 'system_region_config'); };
$lists = $read('1, 3');
run($step);
$views = $read('2, 4');
$out = array(count($writes), held(), $views[0] === $views[1], $read('1, 3') === $lists);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(2, true, true, true), $run);
}

// No list keeps a record back, the page is not published yet, or the widget
// is for some visitors alone: nothing to add and nothing to name.
function test_detail_date_filter_step_has_nothing_to_say()
{
	$run = detail_date_filter_step_run(<<<'PHP'
$try = function ($config) use ($step, $tree) {
	$GLOBALS['writes'] = array();
	put(2, $config, $tree);
	$notes = count(run($step));
	return array(count($GLOBALS['writes']), $notes);
};
$out[] = $try(array('custom_form_page_id' => 'tab:tpl1_new') + $config);
$out[] = $try(array('access_control' => 'submitter_only') + $config);
put(1, array('filters' => array()) + $list);
$out[] = $try($config);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array(0, 1), array(0, 1), array(0, 1)), $run);
}

// A new site has no such widget: the step leaves before it loads a file.
function test_detail_date_filter_step_leaves_a_new_site_at_once()
{
	$run = detail_date_filter_step_run(<<<'PHP'
$files = count(get_included_files());
$memory = memory_get_usage();
run($step);
$out = array(count($writes), count(get_included_files()) - $files, (memory_get_usage() - $memory) < 100000);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(0, 0, true), $run);
}
