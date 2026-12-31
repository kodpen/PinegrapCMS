<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the number boxes of designed forms (includes/fn/form_number_box.php):
 * the kind a design save writes and takes off, how an answer is read as a
 * number, what the answers come to, their card in the Summary, and the step
 * that marks the fields saved before.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_summary.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_copy_parts.php');

function form_number_box_test_input($name, $type, $cf = array())
{
	return array('type' => 'semantic', 'props' => array('tag' => 'input', '_cf' => $cf, '_attrs' => array(
		array('name' => 'type', 'value' => $type), array('name' => 'name', 'value' => $name))), 'children' => array());
}

function form_number_box_test_tree($children)
{
	return array('type' => 'root', 'props' => array(), 'children' => $children);
}

function form_number_box_test_rows($answers)
{
	$rows = array();

	foreach ($answers as $answer) {
		$rows[] = array('answer' => $answer[0], 'answers' => (string) ($answer[1] ?? 1));
	}

	return $rows;
}

function test_form_number_box_design_save_writes_the_kind()
{
	$stale = array('rules' => array('kind' => array('is' => 'number'), 'required_when' => array('field' => 'guests', 'answers' => array('2'))));
	$controls = _pg_cf_controls(form_number_box_test_tree(array(
		form_number_box_test_input('guests', 'number'),
		form_number_box_test_input('upper', 'NUMBER'),
		form_number_box_test_input('phone', 'tel'),
		form_number_box_test_input('postcode', 'text'),
		form_number_box_test_input('was_number', 'text', $stale),
		form_number_box_test_input('level', 'range'),
		form_number_box_test_input('video', 'text', array('rules' => array('kind' => array('is' => 'video')))),
	)));

	pg_assert_same(array('kind' => array('is' => 'number')), $controls['guests']['rules']);
	pg_assert_same('text box', $controls['guests']['type'], 'the type stays');
	pg_assert_same('number', pg_cf_field_kind($controls['upper'])['is']);

	foreach (array('phone', 'postcode', 'level') as $name) {
		pg_assert_same(array(), $controls[$name]['rules'], $name . ' never has it');
	}

	pg_assert_same(array('required_when'), array_keys($controls['was_number']['rules']), 'turned into a text box it loses the kind alone');
	pg_assert_same('video', pg_cf_field_kind($controls['video'])['is'], 'another kind stays');
	pg_assert_same('{"kind":{"is":"number"}}', pg_cf_rules_json($controls['guests']['rules'], 'text box'));
	pg_assert_same(null, pg_cf_kind_clean(array('is' => 'number'), 'text area'), 'a text box only');
}

// A draft written onto its live page: the kind alone is a reason to write,
// and a field the draft draws no more keeps it, its answers are still there.
function test_form_number_box_kind_goes_with_a_draft()
{
	$field = function ($name, $kind, $id = 0) {
		return array('id' => $id, 'name' => $name, 'type' => 'text box', 'required' => 0, 'rules' => $kind ? array('kind' => array('is' => $kind)) : array());
	};

	$out = pg_page_copy_form_fields(array($field('guests', 'number')), array($field('guests', '', 5)), false);
	pg_assert_same('number', pg_cf_field_kind($out[0])['is'] ?? null, 'text to number');
	$out = pg_page_copy_form_fields(array($field('guests', '')), array($field('guests', 'number', 5)), false);
	pg_assert_same('text box', pg_cf_field_kind($out[0])['is'] ?? null, 'number to text');
	pg_assert_same(array(), pg_page_copy_form_fields(array($field('guests', 'number')), array($field('guests', 'number', 5)), false), 'nothing to write');
	pg_assert_same(array(), pg_page_copy_form_fields(array($field('guests', 'number')), array($field('guests', 'number', 5), $field('old', 'number', 6)), false),
		'an undrawn number box that asks nothing is no change');

	$required = array('required' => 1) + $field('old', 'number', 6);
	$out = pg_page_copy_form_fields(array($field('guests', 'number')), array($field('guests', 'number', 5), $required), false);
	pg_assert_same(array(0, array('kind' => array('is' => 'number'))), array($out[1]['required'], $out[1]['rules']));
}

function test_form_number_box_reads_what_people_type()
{
	$read = function ($text, $comma) {
		$number = pg_form_number_read($text, $comma);
		return ($number === null) ? null : $number['value'];
	};

	foreach (array('4' => 4.0, '0' => 0.0, '-3' => -3.0, '+3' => 3.0, '-0' => 0.0, '12.5' => 12.5, '.5' => 0.5, ' 7 ' => 7.0, "\u{00A0}7" => 7.0, '1e3' => 1000.0, '1.5E2' => 150.0,
		'1.234.567' => 1234567.0, '1,234,567' => 1234567.0, '1.234,50' => 1234.5, '1,234.50' => 1234.5, '1 250' => 1250.0,
		'3 kişi' => 3.0, '12kg' => 12.0, '12,5 kg' => 12.5, '250 TL' => 250.0, '₺250' => 250.0, '$ 1,250.50' => 1250.5, '40 m²' => 40.0, '%20' => 20.0, '20%' => 20.0) as $text => $value) {
		foreach (array(true, false) as $comma) {
			pg_assert_same($value, $read((string) $text, $comma), $text . ($comma ? ' (comma)' : ' (point)'));
		}
	}

	pg_assert_same(1.0, $read('1.000', true), 'a lone point is the decimal mark, as a number box sends it');
	pg_assert_same(1.25, $read('1,250', true), 'the site\'s decimal comma');
	pg_assert_same(1250.0, $read('1,250', false), 'the site\'s thousands');

	foreach (array('', '  ', 'none', 'two', '-', '3-4', '3 or 4', '2+1', '1/2', '10 bin', '10k', '2 milyon', '2 Million', '5 dozen', '12:30', '05.06.2026', '192.168.1.10',
		'3 big tables', '12 Elm street', '3?', '1e99', '9999999999999999', "3\n4", '<b>3</b>') as $text) {
		pg_assert_same(null, pg_form_number_read($text, true), $text . ' is no number');
	}

	pg_assert_same('0', (string) pg_form_number_read('-0', false)['value'], 'no minus zero');
}

function test_form_number_box_totals()
{
	$guests = pg_form_number_totals(form_number_box_test_rows(array(array('2'), array('4'), array('1'), array('3'), array('0'))), false);
	pg_assert_same(array(5, 5, 0, 10.0, 2.0, 0.0, 4.0, 0), array($guests['answers'], $guests['numbers'], $guests['unread'], $guests['total'], $guests['average'], $guests['smallest'], $guests['largest'], $guests['places']));

	// Each text once with how often it was given.
	$many = pg_form_number_totals(form_number_box_test_rows(array(array('2', 3), array('-1', 2), array('none', 4), array('0', 1), array("\u{00A0}", 9))), true);
	pg_assert_same(array(10, 6, 4, 4.0, 0.67, -1.0, 2.0), array($many['answers'], $many['numbers'], $many['unread'], $many['total'], $many['average'], $many['smallest'], $many['largest']),
		'what is no number is apart and no 0');

	$parts = pg_form_number_totals(form_number_box_test_rows(array(array('0.1'), array('0.2'), array('12,50'))), true);
	pg_assert_same(array(12.8, 1), array($parts['total'], $parts['places']), 'no rounding dust');

	$none = pg_form_number_totals(form_number_box_test_rows(array(array('none', 2))), true);
	pg_assert_same(array(2, 0, 2, null, null, null, null), array($none['answers'], $none['numbers'], $none['unread'], $none['total'], $none['average'], $none['smallest'], $none['largest']));
	pg_assert_same(0, pg_form_number_totals(array(), true)['answers']);

	$points = form_number_box_test_rows(array(array('1.000', 2), array('2.5')));
	pg_assert_same(array(2, '1.000'), array(pg_form_number_totals($points, true)['points'], pg_form_number_totals($points, true)['point']));
	pg_assert_same(0, pg_form_number_totals($points, false)['points'], 'a site with the decimal point has no doubt');
}

function test_form_number_box_never_adds_two_units()
{
	$weights = pg_form_number_totals(form_number_box_test_rows(array(array('500 g', 1), array('2 kg', 3), array('3 KG.', 1), array('4', 2))), true);
	pg_assert_same(array(6, 1, 17.0), array($weights['numbers'], $weights['unread'], $weights['total']), 'the unit most answers carry, and the plain numbers');

	$rows = form_number_box_test_rows(array(array('2 kg'), array('500 g')));
	pg_assert_same(500.0, pg_form_number_totals($rows, true)['total']);
	pg_assert_same(500.0, pg_form_number_totals(array_reverse($rows), true)['total'], 'a tie does not hang on the order');
}

function form_number_box_test_summary($pages, $fields, $answers, &$log, $more = array())
{
	$log = array();
	$run = function ($sql, $params) use ($fields, $answers, $more, &$log) {
		$log[] = $sql;

		if (strpos($sql, 'FROM form_fields') !== false) {
			return $fields;
		}

		if (strpos($sql, 'GROUP BY forms.page_id') !== false) {
			return $more['page_totals'];
		}

		if (strpos($sql, 'COUNT(*) AS total') !== false) {
			return array(array('total' => $more['total'] ?? '7'));
		}

		return (strpos($sql, 'GROUP BY answer') !== false) ? $answers : array();
	};

	return pg_form_summary(array('role' => 3), $pages, array('run' => $run, 'rules' => true, 'kinds' => array(), 'comma' => true, 'waits' => $more['waits'] ?? null,
		'filter' => array('tables' => 'forms', 'condition' => '(page.page_folder IN (?))', 'params' => array(12))));
}

function form_number_box_test_field($over = array())
{
	return $over + array('id' => '2', 'page_id' => '44', 'name' => 'guests', 'label' => 'Guests', 'type' => 'text box', 'office_use_only' => '0', 'rules' => '{"kind":{"is":"number"}}');
}

function test_form_number_box_summary_entry_and_card()
{
	$rows = form_number_box_test_rows(array(array('2'), array('4'), array('1.000'), array('lots', 2)));
	$summary = form_number_box_test_summary(44, array(form_number_box_test_field()), $rows, $log);
	$entry = $summary['fields'][0];

	pg_assert_same(array('total', 5, 3, 2, 2, 7.0), array($entry['shape'], $entry['answers'], $entry['numbers'], $entry['unread'], $entry['empty'], $entry['total']));
	pg_assert_same(3, count($log), 'one query for the box beside the fields and the total');
	pg_assert_contains('(page.page_folder IN (?))', $log[2], 'the viewer\'s folders and the filters narrow it');
	pg_assert_contains("forms.complete = '1'", $log[2]);

	$html = pg_form_summary_cards_html($summary, '');
	pg_assert_contains('<p class="pg-figure-value">7 <small class="pg-text-meta">in total</small>', $html);
	pg_assert_contains('Left empty</span><span class="pg-text-meta pg-tabular">2<', $html);
	pg_assert_contains('Average</span><span class="pg-text-meta pg-tabular">' . pg_format_number(2.33, 2), $html);
	pg_assert_contains('2 answers left out: not written as a number.', $html);
	pg_assert_contains('A point is read as the decimal mark: 1 answer written like 1.000.', $html);

	$empty = form_number_box_test_summary(44, array(form_number_box_test_field()), array(), $log)['fields'][0];
	pg_assert_same(array(null, 7), array($empty['total'], $empty['empty']));
	pg_assert_contains('–', pg_form_summary_card_body($empty, ''));
}

function test_form_number_box_only_a_marked_field_is_added_up()
{
	$rows = form_number_box_test_rows(array(array('5551234')));

	foreach (array(
		array(form_number_box_test_field(array('rules' => '')), 'text'),
		array(form_number_box_test_field(array('type' => 'text area')), 'text'),
		array(form_number_box_test_field(array('rules' => '', 'collection_kind' => 'number')), 'total'),
		array(form_number_box_test_field(array('collection_kind' => 'reference')), 'text'),
		array(form_number_box_test_field(array('collection_kind' => 'duration:minutes')), 'duration'),
	) as $case) {
		pg_assert_same($case[1], form_number_box_test_summary(44, array($case[0]), $rows, $log)['fields'][0]['shape'], json_encode($case[0]));
	}
}

function test_form_number_box_empty_counts_the_pages_that_ask()
{
	$fields = array(form_number_box_test_field(), form_number_box_test_field(array('id' => '9', 'page_id' => '45', 'name' => 'other')));
	$more = array('total' => '10', 'page_totals' => array(array('page_id' => '44', 'submissions' => '6'), array('page_id' => '45', 'submissions' => '4')));
	$summary = form_number_box_test_summary(array(44, 45), $fields, form_number_box_test_rows(array(array('2', 3))), $log, $more);

	pg_assert_same(array(3, 1), array_column($summary['fields'], 'empty'), 'a page without the box leaves nothing empty');

	$fields[1]['name'] = 'Guests';
	$summary = form_number_box_test_summary(array(44, 45), $fields, form_number_box_test_rows(array(array('2', 3))), $log, $more);
	pg_assert_same(array(7), array_column($summary['fields'], 'empty'), 'namesakes are one box');
}

function test_form_number_box_summary_says_when_a_design_waits()
{
	$yes = function () { return true; };
	$said = 'If this form has number boxes, their totals come once its design is saved again.';
	$rows = form_number_box_test_rows(array(array('2')));

	$summary = form_number_box_test_summary(44, array(form_number_box_test_field(array('rules' => ''))), $rows, $log, array('waits' => $yes));
	pg_assert_contains($said, pg_form_summary_cards_html($summary, ''));
	$summary = form_number_box_test_summary(44, array(form_number_box_test_field()), $rows, $log, array('waits' => $yes));
	pg_assert_false(strpos(pg_form_summary_cards_html($summary, ''), $said) !== false, 'every text box is told: nothing waits');
}

function test_form_number_box_figures_shown()
{
	pg_assert_same('–', pg_form_number_shown(null, 2));
	pg_assert_same(pg_format_number(1250, 0), pg_form_number_shown(1250.0, 2));
	pg_assert_same(pg_format_number(12.5, 1), pg_form_number_shown(12.5, 2));
	pg_assert_same(pg_format_number(-3, 0), pg_form_number_shown(-3.0, 0));
	pg_assert_same(pg_format_number(100, 0), pg_form_number_shown(100.0, 0), 'the noughts of a whole number stay');
}

// The rows a stored design marks: by the row id of the control, else its name.
function test_form_number_box_lost_rows()
{
	$tree = form_number_box_test_tree(array(
		form_number_box_test_input('renamed', 'number', array('ids' => array('7' => 21))),
		form_number_box_test_input('by_name', 'number'),
		form_number_box_test_input('phone', 'tel'),
		form_number_box_test_input('done', 'number'),
	));
	$row = function ($id, $name, $rules = null, $type = 'text box') {
		return array('id' => (string) $id, 'name' => $name, 'type' => $type, 'rules' => $rules);
	};
	$fields = array($row(21, 'old_name'), $row(22, 'by_name', '{"required_when":{"field":"phone","answers":["1"]}}'), $row(23, 'phone'), $row(24, 'done', '{"kind":{"is":"number"}}'), $row(25, 'renamed'));
	$lost = pg_form_number_box_lost(_pg_cf_wanted_fields(array(array('tree' => $tree)), 7, $fields), $fields);

	pg_assert_same(array(21, 22), array_keys($lost));
	pg_assert_same('{"kind":{"is":"number"}}', $lost[21]);
	pg_assert_same(array('field' => 'phone', 'answers' => array('1')), json_decode($lost[22], true)['required_when'] ?? null, 'its other rules stay');

	$fields[0]['type'] = 'text area';
	pg_assert_same(array(22), array_keys(pg_form_number_box_lost(_pg_cf_wanted_fields(array(array('tree' => $tree)), 7, $fields), $fields)), 'a row of another type is left');
}

// The step over stored designs: page 1 has a form, page 2 a widget whose
// design is broken, page 3 a broken layout, page 4 no layout, page 5 a form
// whose second box only the variant of a running experiment draws.
function form_number_box_test_step($body)
{
	$tree = function ($names) {
		return json_encode(form_number_box_test_tree(array_map(function ($name) {
			return form_number_box_test_input($name, ($name === 'phone') ? 'tel' : 'number');
		}, $names)));
	};
	$layout = function ($id) {
		return json_encode(form_number_box_test_tree(array(array('type' => 'shared_ref', 'props' => array('sharedId' => $id), 'children' => array()))));
	};
	$data = array(
		'layouts' => array(1 => $layout(11), 2 => $layout(12), 3 => '{"type":', 5 => $layout(11), 50 => $layout(13)),
		'widgets' => array(11 => $tree(array('guests', 'phone')), 12 => '{"type":"root","children":[', 13 => $tree(array('guests', 'phone', 'extra'))),
	);

	require_once(__DIR__ . '/helpers/migration_step_run.php');

	return pg_test_migration_step_run('$data = json_decode(' . var_export(json_encode($data), true) . ', true);' . <<<'PHP'

function pg_schema_has($table, $column = null) { return true; }
function pg_page_tree_json($page) {
	// A pass whose time is used up after the page it is on.
	if (!empty($GLOBALS['slow'])) { $GLOBALS['install_runner']['pass_started'] -= 1000; }
	return isset($GLOBALS['data']['layouts'][$page]) ? $GLOBALS['data']['layouts'][$page] : '';
}
function db_values($sql) { return array_map(function ($row) { return reset($row); }, db_items($sql)); }
require_once $pg_dir . '/includes/fn/custom_form.php';
require_once $pg_dir . '/includes/fn/custom_form_kind.php';
require_once $pg_dir . '/includes/fn/form_date_order.php';
foreach (array('_vt_collect_shared_ids', 'pg_shared_component_reach_read') as $name) {
	preg_match('/^function ' . $name . '\(.*?^\}/ms', file_get_contents($pg_dir . '/includes/fn/designer.php'), $found);
	eval($found[0]);
}
$pdo->exec("CREATE TABLE form_fields (id INTEGER PRIMARY KEY, page_id INT, form_type TEXT, name TEXT, type TEXT, rules TEXT, sort_order INT)");
$pdo->exec("CREATE TABLE shared_components (id INTEGER PRIMARY KEY, tree_json TEXT, system_region_config TEXT)");
$pdo->exec("CREATE TABLE page (page_id INTEGER PRIMARY KEY, page_name TEXT)");
$pdo->exec("CREATE TABLE experiments (id INTEGER PRIMARY KEY, page_id INT, status TEXT)");
$pdo->exec("CREATE TABLE experiment_variants (id INTEGER PRIMARY KEY, experiment_id INT, draft_page_id INT)");
$pdo->exec("CREATE TABLE config_text (name TEXT PRIMARY KEY, value TEXT)");
$pdo->exec("INSERT INTO experiments VALUES (1, 5, 'running'), (2, 1, 'ended')");
$pdo->exec("INSERT INTO experiment_variants VALUES (1, 1, 50), (2, 2, 50)");
foreach ($data['widgets'] as $id => $json) { $pdo->exec("INSERT INTO shared_components VALUES ($id, " . $pdo->quote($json) . ", '{\"regionType\":\"custom_form\"}')"); }
for ($page = 1; $page <= 5; $page++) {
	$pdo->exec("INSERT INTO page VALUES ($page, 'page-$page')");
	foreach (array('guests', 'phone', 'extra') as $i => $name) { $pdo->exec("INSERT INTO form_fields VALUES (" . ($page * 10 + $i) . ", $page, 'custom', '$name', 'text box', NULL, $i)"); }
}
function form_number_box_place() { return (string) db_value("SELECT value FROM config_text WHERE name = 'form_number_boxes'"); }
$marked = function () { return array_map('intval', db_values("SELECT id FROM form_fields WHERE rules = '{\"kind\":{\"is\":\"number\"}}' ORDER BY id")); };
$step = 'upgrade_2026_11_0_form_number_boxes';
PHP
		. "\n" . $body);
}

function test_form_number_box_step_marks_once()
{
	$out = form_number_box_test_step('$first = run($step); $done = $marked(); $n = count($writes); $second = run($step); $out = array($done, $first, $second, count($writes) - $n);');

	if ($out === null) {
		return;
	}

	pg_assert_same('', $out['error'] ?? '');

	pg_assert_same(array(10, 50, 52), $out[0], 'the boxes of the readable designs, the variant\'s own among them; no phone, nothing of an ended experiment');
	pg_assert_contains('3 field(s)', implode("\n", $out[1]));
	pg_assert_contains('2 form(s) could not be read (page-2, page-3)', implode("\n", $out[1]));
	pg_assert_same(0, $out[3], 'a second run writes nothing');
}

function test_form_number_box_step_goes_on_after_a_pause()
{
	$out = form_number_box_test_step('$GLOBALS["slow"] = true; $passes = array(); $places = array();
		for ($i = 0; $i < 12; $i++) { $notes = run($step); $passes[] = end($notes); $places[] = form_number_box_place(); if (end($notes) !== "paused") { break; } }
		$out = array($marked(), $passes, $places, $notes);');

	if ($out === null) {
		return;
	}

	pg_assert_same('', $out['error'] ?? '');

	pg_assert_same(array(10, 50, 52), $out[0]);
	pg_assert_true(count($out[1]) > 2, 'several passes');
	pg_assert_same('done', end($out[2]));
	pg_assert_same(1, json_decode($out[2][0], true)['page'] ?? null, 'the place is the form it got to');
	pg_assert_contains('3 field(s)', implode("\n", $out[3]), 'the last pass tells what all of them did');
	pg_assert_contains('page-2, page-3', implode("\n", $out[3]), 'and names the designs met before the pause');
}

function test_form_summary_counted_by_reads_the_address()
{
	pg_assert_same(array(12 => 34, 15 => 34), pg_form_summary_sums('12-34,15-34'));
	pg_assert_same('12-34,15-34', pg_form_summary_sums_text(array(12 => 34, 15 => 34)));
	pg_assert_same('', pg_form_summary_sums_text(array()));

	foreach (array('', null, array('12-34'), '12', '12-', '12-0', '12-34,', "12-34\n", '12-34 OR 1', '-1-2') as $bad) {
		pg_assert_same(array(), pg_form_summary_sums($bad), json_encode($bad));
	}
}

function test_form_summary_weighted_sums()
{
	$numbers = pg_form_number_answers(form_number_box_test_rows(array(array('4'), array('0.1'), array('0.2'), array('lots'))), false);
	$pairs = array(
		array('answer' => 'Fish', 'number' => '4', 'answers' => '1'), array('answer' => 'Fish', 'number' => '', 'answers' => '2'),
		array('answer' => 'Meat', 'number' => '0.1', 'answers' => '1'), array('answer' => 'Meat', 'number' => '0.2', 'answers' => '1'), array('answer' => 'Meat', 'number' => 'lots', 'answers' => '3'),
	);
	$once = array(array('number' => '4', 'answers' => '1'), array('number' => '', 'answers' => '2'), array('number' => '0.1', 'answers' => '1'), array('number' => '0.2', 'answers' => '1'), array('number' => 'lots', 'answers' => '3'));
	$got = pg_form_summary_weighted($pairs, $once, $numbers);

	pg_assert_same(array(array('answer' => 'Fish', 'answers' => 4.0), array('answer' => 'Meat', 'answers' => 0.3)), $got['rows']);
	pg_assert_same(array(4.3, 1, 2, 3), array($got['total'], $got['places'], $got['empty'], $got['unread']), 'empty and unread count 0 and are told apart');
}

// Guests 2, 4 and none; two chose fish and one of them meat beside it.
function form_summary_counted_test_summary($sums, &$log, $type = 'check box')
{
	$log = array();
	$fields = array(
		array('id' => '3', 'name' => 'dish', 'label' => 'Dish', 'type' => $type, 'office_use_only' => '0', 'rules' => ''),
		form_number_box_test_field(array('id' => '5', 'page_id' => null)),
		array('id' => '6', 'name' => 'phone', 'label' => 'Phone', 'type' => 'text box', 'office_use_only' => '0', 'rules' => ''),
	);
	$run = function ($sql, $params) use ($fields, &$log) {
		$log[] = $sql;

		foreach (array(
			'FROM form_fields' => $fields,
			'FROM form_field_options' => array(array('form_field_id' => '3', 'label' => 'Meat', 'value' => 'meat'), array('form_field_id' => '3', 'label' => 'Fish', 'value' => 'fish')),
			'COUNT(*) AS total' => array(array('total' => '3')),
			'GROUP BY form_data.form_field_id' => array(array('field_id' => '3', 'answers' => '3')),
			'GROUP BY answer, number' => array(array('answer' => 'fish', 'number' => '2', 'answers' => '1'), array('answer' => 'fish', 'number' => '', 'answers' => '1'), array('answer' => 'meat', 'number' => '4', 'answers' => '1'), array('answer' => 'meat', 'number' => '2', 'answers' => '1')),
			'GROUP BY number' => array(array('number' => '2', 'answers' => '1'), array('number' => '4', 'answers' => '1'), array('number' => '', 'answers' => '1')),
		) as $pattern => $rows) {
			if (strpos($sql, $pattern) !== false) {
				return $rows;
			}
		}

		if (strpos($sql, 'GROUP BY answer') !== false) {
			return (end($params) === '5') ? form_number_box_test_rows(array(array('2'), array('4')))
				: array(array('answer' => 'fish', 'answers' => '2'), array('answer' => 'meat', 'answers' => '2'));
		}

		return array();
	};

	return pg_form_summary(array('role' => 3), 44, array('run' => $run, 'rules' => true, 'kinds' => array(), 'comma' => false, 'sums' => $sums,
		'filter' => array('tables' => 'forms', 'condition' => '(page.page_folder IN (?))', 'params' => array(12))));
}

function test_form_summary_choice_counted_by_people()
{
	$answers = form_summary_counted_test_summary(array(), $log);
	$plain = count($log);
	pg_assert_false(isset($answers['fields'][0]['counted_by']));
	pg_assert_same(array(2, 2), array_column($answers['fields'][0]['options'], 'count'));

	$entry = form_summary_counted_test_summary(array(3 => 5), $log)['fields'][0];
	pg_assert_same($plain + 2, count($log), 'two queries more: the pairs, and each submission once; the box is read once');
	pg_assert_same(array('meat', 'fish'), array_column($entry['options'], 'value'), 'most people first');
	pg_assert_true(($entry['options'][0]['count'] == 6) && ($entry['options'][1]['count'] == 2));
	pg_assert_same(array(1.0, 0.3333), array_column($entry['options'], 'share'), 'of the six people, not of both dishes added up');
	pg_assert_same(array(1, 0, 3), array($entry['empty'], $entry['unread'], $entry['answers']));

	foreach ($log as $sql) {
		if (strpos($sql, 'counted_by') !== false) {
			pg_assert_contains('(page.page_folder IN (?))', $sql, 'the viewer\'s folders and the filters narrow it');
			pg_assert_contains("forms.complete = '1'", $sql);
		}
	}

	form_summary_counted_test_summary(array(3 => 5), $radio, 'radio button');
	pg_assert_same(1, count(array_filter($radio, function ($sql) { return strpos($sql, 'counted_by') !== false; })), 'one answer a submission: one query');

	$html = pg_form_summary_card_body($entry, '');
	pg_assert_contains('<option value="5" selected>Sum of Guests</option>', $html);
	pg_assert_contains('6 · 100%', $html);
	pg_assert_contains('1 answer counted as 0: the number was left empty.', $html);

	foreach (array(array(3 => 6), array(3 => 99), array(5 => 5), array(99 => 5)) as $sums) {
		pg_assert_false(isset(form_summary_counted_test_summary($sums, $log)['fields'][0]['counted_by']), 'only a number box of the form counts a choice: ' . json_encode($sums));
		pg_assert_same(0, count(array_filter($log, function ($sql) { return strpos($sql, 'counted_by') !== false; })));
	}
}

function test_form_summary_no_select_without_a_number_box()
{
	pg_assert_same('', pg_form_summary_count_select(array('id' => 3, 'boxes' => array())));
	pg_assert_contains('Sum of &lt;b&gt;', pg_form_summary_count_select(array('id' => 3, 'boxes' => array(5 => '<b>'))));
}
