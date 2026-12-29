<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A record list compared with a choice that was renamed
 * (includes/fn/form_option_answers.php): the filter, the file access that
 * follows it, the order, the search, the printed answer and the conditions.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_option_answers.php');

function _renamed_option_field($earlier, $type = 'pick list')
{
	$list = array();
	foreach ($earlier as $is => $was) {
		$list[] = array('is' => (string) $is, 'was' => $was);
	}
	return array('id' => '7', 'name' => 'course', 'label' => 'Öğün', 'type' => $type, 'rules' => json_encode(array('earlier' => $list), JSON_UNESCAPED_UNICODE));
}

// Lists over SQLite, whose NOCASE stands for a collation to which two
// spellings are one text. Null without SQLite.
function _renamed_option_run()
{
	static $answer = false;
	if ($answer !== false) {
		return $answer;
	}
	return $answer = pg_test_php_run(<<<'PHP'
if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) { echo 'null'; exit; }
define('PG_FUNCTIONS_DIR', $pg_dir);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE forms (id INTEGER, page_id INTEGER)');
$pdo->exec('CREATE TABLE form_data (id INTEGER PRIMARY KEY, form_id INTEGER, form_field_id INTEGER, data TEXT COLLATE NOCASE)');
$answers = array(
	1 => array(7 => array('Ana yemek')), 2 => array(7 => array('Ana yemekler')), 3 => array(7 => array('Yemek')), 4 => array(7 => array('Tatlı')),
	5 => array(), 6 => array(7 => array('SALATA')), 7 => array(7 => array('Salata')),
	11 => array(8 => array('Vegan', 'Hızlı')), 12 => array(8 => array('Bitkisel')), 13 => array(8 => array('Hızlı')),
	21 => array(9 => array('Gizli')), 22 => array(9 => array('Kapalı')),
);
foreach ($answers as $form => $fields) {
	$pdo->exec("INSERT INTO forms VALUES ($form, 12)");
	foreach ($fields as $field => $texts) foreach ($texts as $text) $pdo->prepare('INSERT INTO form_data (form_id, form_field_id, data) VALUES (?, ?, ?)')->execute(array($form, $field, $text));
}
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function e($text) { return str_replace("'", "''", $text); }
function escape($text) { return e($text); }
function escape_like($text) { return $text; }
function pg_coll_ready() { return true; }
function pg_schema_has($table, $column = null) { return true; }
function pg_coll_field_kind($kind, $type) { return $kind; }
function pg_site_datetime_sql($column) { return $column; }
function pg_cf_type_has_options($type) { return in_array($type, array('pick list', 'radio button', 'check box'), true); }
$rules = function ($earlier) { return json_encode(array('earlier' => $earlier)); };
$GLOBALS['fields'] = array(
	array('id' => '7', 'name' => 'course', 'label' => 'Course', 'type' => 'pick list', 'multiple' => '0', 'office_use_only' => '0', 'collection_kind' => '', 'reference_page_id' => '0',
		'rules' => $rules(array(array('is' => 'Ana yemekler', 'was' => array('Ana yemek', 'Yemek')), array('is' => 'Yeşillik', 'was' => array('SALATA'))))),
	array('id' => '8', 'name' => 'diet', 'label' => 'Diet', 'type' => 'check box', 'multiple' => '0', 'office_use_only' => '0', 'collection_kind' => '', 'reference_page_id' => '0',
		'rules' => $rules(array(array('is' => 'Bitkisel', 'was' => array('Vegan'))))),
	array('id' => '9', 'name' => 'state', 'label' => 'State', 'type' => 'radio button', 'multiple' => '0', 'office_use_only' => '1', 'collection_kind' => '', 'reference_page_id' => '0',
		'rules' => $rules(array(array('is' => 'Kapalı', 'was' => array('Gizli'))))),
);
function _options($sql) {
	foreach (array(7 => array('Ana yemekler', 'Tatlı', 'Yeşillik', 'Salata'), 8 => array('Bitkisel', 'Hızlı'), 9 => array('Kapalı', 'Açık')) as $id => $values) {
		if (strpos($sql, "form_field_id = '$id'") !== false) return array_map(function ($value) { return array('value' => $value); }, $values);
	}
	return array();
}
function db_items($sql) { return (strpos($sql, 'form_field_options') !== false) ? _options($sql) : $GLOBALS['fields']; }
require $pg_dir . '/includes/fn/forms.php';
require $pg_dir . '/includes/fn/duration_field.php';
require $pg_dir . '/includes/fn/content.php';
require $pg_dir . '/includes/fn/widgets.php';
$found = function ($where) use ($pdo, $answers) {
	$from = preg_match("/form_field_id = '(\d)'/", $where, $m) ? array(7 => array(1, 9), 8 => array(11, 19), 9 => array(21, 29))[(int) $m[1]] : array(0, 99);
	// SQLite holds the number 0 and the text '0' apart.
	return implode(',', $pdo->query(str_replace(array('AS BINARY)', "= '0')"), array('AS BLOB)', '= 0)'), "SELECT id FROM forms WHERE id BETWEEN $from[0] AND $from[1] $where ORDER BY id"))->fetchAll(PDO::FETCH_COLUMN));
};
$out = array();
foreach (array(
	array('course', 'Ana yemekler'), array('course', 'Ana yemek'), array('course', 'Yemek'), array('course', 'ana yemekler'), array('course', 'Tatlı'),
	array('course', 'Yeşillik'), array('course', 'Salata'), array('course', 'Çorba'), array('diet', 'Bitkisel'), array('diet', 'Vegan'), array('state', 'Gizli'),
) as $ask) {
	foreach (array('is equal to', 'is not equal to') as $operator) {
		$fixed = array('field' => $ask[0], 'operator' => $operator, 'value' => $ask[1], 'dynamic_value' => '', 'dynamic_value_attribute' => '');
		$address = array('value' => '', 'dynamic_value' => 'url parameter', 'dynamic_value_attribute' => 'x') + $fixed;
		$sql = pg_sw_form_list_filter_sql(12, array($fixed));
		$url = pg_sw_form_list_filter_sql(12, array($address), array('x' => $ask[1]));
		$out[implode(':', $ask)][$operator] = array($found($sql['where']), $found($url['where']) === $found($sql['where']), $url['params']['x'],
			$url['exact'] === '' ? null : $found($url['where'] . $url['exact']));
	}
}
$out['contains'] = pg_sw_form_list_filter_sql(12, array(array('field' => 'course', 'operator' => 'contains', 'value' => 'Ana yemek')))['where'];
echo json_encode($out);
PHP
	);
}

function test_renamed_option_filter_finds_every_name()
{
	$run = _renamed_option_run();
	if ($run === null) {
		return;
	}
	pg_assert_false(isset($run['error']), isset($run['error']) ? (string) $run['error'] : '');
	$equal = function ($ask) use ($run) { return $run[$ask]['is equal to']; };
	$other = function ($ask) use ($run) { return $run[$ask]['is not equal to']; };

	pg_assert_same(array('1,2,3', true, 'Ana yemekler', '1,2,3'), $equal('course:Ana yemekler'), 'today\'s name, renamed twice');
	pg_assert_same(array('1,2,3', true, 'Ana yemekler', '1,2,3'), $equal('course:Ana yemek'), 'the old address, printed as today\'s name');
	pg_assert_same(array('1,2,3', true, 'Ana yemekler', '1,2,3'), $equal('course:Yemek'), 'the first name');
	pg_assert_same(array('1,2,3', true, 'ana yemekler', ''), $equal('course:ana yemekler'), 'another case lists them and is not printed');
	pg_assert_same('4,5,6,7', $other('course:Ana yemekler')[0], 'not equal: the others and the unanswered');
	pg_assert_same('4,5,6,7', $other('course:Yemek')[0]);
	pg_assert_same('4', $equal('course:Tatlı')[0], 'an option never renamed');
	pg_assert_same('6', $equal('course:Yeşillik')[0], 'not the answers of the option the collation holds for the same text');
	pg_assert_same('7', $equal('course:Salata')[0]);
	pg_assert_same('1,2,3,4,5,7', $other('course:Yeşillik')[0]);
	pg_assert_same('', $equal('course:Çorba')[0], 'no option');
	pg_assert_same('1,2,3,4,5,6,7', $other('course:Çorba')[0]);
}

function test_renamed_option_filter_of_several_answers()
{
	$run = _renamed_option_run();
	if ($run === null) {
		return;
	}
	pg_assert_same('11,12', $run['diet:Bitkisel']['is equal to'][0]);
	pg_assert_same('11,12', $run['diet:Vegan']['is equal to'][0]);
	pg_assert_same('13', $run['diet:Bitkisel']['is not equal to'][0]);
	pg_assert_same(array('21,22', true, 'Gizli', '21,22'), $run['state:Gizli']['is equal to'], 'an office use field is filtered and tells no name of today');
	pg_assert_true(strpos($run['contains'], 'BINARY') === false, 'a part of a text is compared as before');
}

// get_file.php opens an upload for whom a list or a record page shows the
// record: its copy of the filter must ask the same.
function test_renamed_option_record_files_ask_the_same()
{
	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
class db { public static $con = null; }
function escape($text) { return addslashes($text); }
function e($text) { return addslashes($text); }
function lang($text) { return $text; }
function escape_like($text) { return $text; }
function pg_coll_ready() { return true; }
function pg_schema_has($table, $column = null) { return true; }
function pg_coll_field_kind($kind, $type) { return ''; }
function pg_site_datetime_sql($column) { return $column; }
function db_items($sql) { return (strpos($sql, 'form_field_options') !== false) ? array() : array($GLOBALS['row']); }
$GLOBALS['row'] = array('id' => '7', 'name' => 'course', 'label' => '', 'type' => 'check box', 'multiple' => '0', 'office_use_only' => '0', 'collection_kind' => '', 'reference_page_id' => '0',
	'rules' => json_encode(array('earlier' => array(array('is' => 'New', 'was' => array('Old')), array('is' => 'B', 'was' => array('A'))))));
require $pg_dir . '/includes/record_files.php';
$ask = array();
foreach (array('is equal to', 'is not equal to') as $operator) $ask[] = array(array('field' => 'course', 'operator' => $operator, 'value' => 'New', 'dynamic_value' => '', 'dynamic_value_attribute' => ''));
$out = array('alone' => array());
// Without custom_form.php, as get_file.php calls it.
foreach ($ask as $filters) $out['alone'][] = pg_record_file_filter_sql($filters, array('course' => $GLOBALS['row']));
function pg_cf_type_has_options($type) { return true; }
require $pg_dir . '/includes/fn/forms.php';
require $pg_dir . '/includes/fn/duration_field.php';
require $pg_dir . '/includes/fn/content.php';
require $pg_dir . '/includes/fn/widgets.php';
foreach ($ask as $filters) $out['list'][] = pg_sw_form_list_filter_sql(12, $filters)['where'];
echo json_encode($out);
PHP
	);
	if ($run === null) {
		return;
	}
	pg_assert_false(isset($run['error']), isset($run['error']) ? (string) $run['error'] : '');
	pg_assert_contains("'Old'", $run['list'][0]);
	pg_assert_same($run['list'], array_column($run['alone'], 'where'));
}

function test_renamed_option_names()
{
	$field = _renamed_option_field(array('Başlangıç' => array('Meze'), '2' => array('1')));
	$options = array('Başlangıç', '2', 'Çay');
	pg_assert_same(array('names' => array('Başlangıç', 'Meze'), 'others' => array('2', '1', 'Çay'), 'today' => 'Başlangıç'), pg_cf_option_answers($field, $options, 'Meze'));
	pg_assert_same(array('2', '1'), pg_cf_option_answers($field, $options, '1')['names'], 'a number as a value');
	pg_assert_same(array(array('Çay'), ''), array_values(array_intersect_key(pg_cf_option_answers($field, $options, 'cay'), array('names' => 1, 'today' => 1))), 'an accent apart, as the collation');
	pg_assert_same(null, pg_cf_option_answers($field, $options, 'Bilinmeyen'));
	pg_assert_same(null, pg_cf_option_answers($field, $options, ''));
	pg_assert_same(null, pg_cf_option_answers(_renamed_option_field(array()), $options, '2'), 'no renamed option');

	// Two options swapped: the save leaves no earlier name, so nothing mixes.
	pg_assert_same(null, pg_cf_option_answers(_renamed_option_field(array()), array('B', 'A'), 'A'));
	// A name given to another option later is that one's alone.
	$taken = _renamed_option_field(array('Yeni' => array('Eski', 'Başka')));
	pg_assert_same(array(array('Eski'), array('Yeni', 'Başka')), array(pg_cf_option_answers($taken, array('Yeni', 'Eski'), 'Eski')['names'], pg_cf_option_answers($taken, array('Yeni', 'Eski'), 'Yeni')['names']));
	// Turkish capitals.
	$city = _renamed_option_field(array('İzmir' => array('Izmir merkez')));
	pg_assert_same('İzmir', pg_cf_option_answers($city, array('İzmir'), 'İzmir')['today']);
	pg_assert_same(array('İzmir', 'Izmir merkez'), pg_cf_option_answers($city, array('İzmir'), 'izmir')['names']);
	pg_assert_same(null, pg_cf_option_answers($city, array('İzmir'), 'ızmir'), 'the dotless ı is another letter');
}

function test_renamed_option_prints_and_sorts_as_today()
{
	$field = _renamed_option_field(array('Ana yemekler' => array('Ana yemek')));
	$row = array('field_type' => 'pick list', 'field_rules' => $field['rules'], 'data' => 'Ana yemek');
	$rows = pg_cf_option_rows_today(array($row, array('data' => 'Tatlı') + $row, array('field_rules' => null, 'data' => 'Ana yemek'), array('field_type' => 'text box') + $row));
	pg_assert_same(array('Ana yemekler', 'Tatlı', 'Ana yemek', 'Ana yemek'), array_column($rows, 'data'), 'a text box has no options');

	pg_assert_same('d.data', pg_cf_option_today_sql('d.data', array()));
	$names = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_contains('$data_rows = pg_cf_option_rows_today($data_rows);', $names);
	pg_assert_same(2, substr_count($names, 'pg_cf_option_rows_today($data_rows)'), 'the list and the record page');
}

function test_renamed_option_conditions_compare_today()
{
	$tokens = pg_cf_option_tokens(array(_renamed_option_field(array('Ana yemekler' => array('Ana yemek')))));
	pg_assert_same(array('course', 'öğün', 'ogun'), array_keys($tokens));
	$node = function ($token, $value) {
		return array('type' => 'badge', 'props' => array('_bindings' => array('show_if' => $token), '_bindParams' => array('show_if' => array('op' => 'eq', 'value' => $value))));
	};
	$tree = array('type' => 'root', 'children' => array(
		$node('course', 'Ana yemek'), $node('Course', 'Tatlı'), $node('title', 'Ana yemek'), $node('__value_text', 'Ana yemek'),
		array('type' => 'loop_area', 'props' => array('source' => 'form_record.values', 'sourceArg' => 'course'), 'children' => array($node('__value_text', 'Ana yemek'))),
	));
	pg_cf_option_tree_today($tree, $tokens);
	$value = function ($node) { return $node['props']['_bindParams']['show_if']['value']; };
	pg_assert_same(array('Ana yemekler', 'Tatlı', 'Ana yemek', 'Ana yemek'), array_map($value, array_slice($tree['children'], 0, 4)));
	pg_assert_same('Ana yemekler', $value($tree['children'][4]['children'][0]), 'a row of the field\'s answers');
}

function test_renamed_option_page_condition_outside_the_widget()
{
	$field = _renamed_option_field(array('Ana yemekler' => array('Ana yemek')));
	$before = pg_page_record_begin();
	pg_page_record_publish('form_record', array('__field_course' => 'Ana yemekler'), array(array('field_name' => 'course', 'field_type' => 'pick list', 'field_rules' => $field['rules'])));
	$wrap = function ($operand) {
		return pg_page_fact_wrap('x', array('join' => 'all', 'conds' => array(array('token' => '__record__field_course', 'op' => 'eq', 'operand' => $operand))));
	};
	$shown = array_map(function ($operand) use ($wrap) { return pg_page_facts_resolve($wrap($operand), pg_page_record_values()); }, array('Ana yemek', 'Ana yemekler', 'Tatlı'));
	pg_page_record_end($before);
	pg_assert_same(array('x', 'x', ''), $shown);
}

function test_renamed_option_is_searched_as_printed()
{
	$fields = array(_renamed_option_field(array('Çorbalar' => array('Sulu yemek'))));
	pg_assert_same(1, count(pg_cf_option_search_sql($fields, array(7), 'fd_q', 'corba')));
	pg_assert_same(array(), pg_cf_option_search_sql($fields, array(8), 'fd_q', 'corba'), 'a field that is not searched');
	pg_assert_same(array(), pg_cf_option_search_sql($fields, array(7), 'fd_q', 'tatlı'));
	pg_assert_same(array(), pg_cf_option_search_sql($fields, array(7), 'fd_q', ' '), 'nothing typed');
}

// The save warns of a filter that still names the old text only where the
// old text no longer finds the option.
function test_renamed_option_save_warns_of_text_filters_only()
{
	$filters = array(array('field' => 'course', 'operator' => 'is equal to', 'value' => 'A'), array('field' => 'course', 'operator' => 'contains', 'value' => 'A'));
	pg_assert_false(pg_cf_option_in_rows(pg_cf_option_filters_by_text(array_slice($filters, 0, 1)), 'course', 'A'));
	pg_assert_true(pg_cf_option_in_rows(pg_cf_option_filters_by_text($filters), 'course', 'A'));
}
