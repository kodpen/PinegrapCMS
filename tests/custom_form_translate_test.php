<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the per-field "Include in translation" switch of custom forms
 * (form_fields.translate_values): the three-state `_cf.translate` record
 * (_pg_cf_node_record(), _pg_cf_controls()), the column it writes
 * (pg_cf_translate_flag()), the flag a record's values carry to the widgets
 * (pg_sw_index_form_data()) and which values the page translates
 * (pg_tr_record_field_translatable()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A semantic form control with the given attributes and `_cf` record.
function _test_cf_translate_control($tag, $attrs, $cf = null)
{
	$list = array();
	foreach ($attrs as $name => $value) {
		$list[] = array('name' => $name, 'value' => $value);
	}
	$props = array('tag' => $tag, '_attrs' => $list);
	if ($cf !== null) {
		$props['_cf'] = $cf;
	}
	return array('type' => 'semantic', 'props' => $props, 'children' => array());
}

// The control says switched off, switched on by hand, the default or nothing.
function test_custom_form_translate_controls_three_state()
{
	$tree = array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array(
		_test_cf_translate_control('input', array('type' => 'text', 'name' => 'icon'), array('translate' => false)),
		_test_cf_translate_control('textarea', array('name' => 'body'), array('translate' => true)),
		_test_cf_translate_control('input', array('type' => 'text', 'name' => 'title')),
		_test_cf_translate_control('input', array('type' => 'text', 'name' => 'opened'), array('translate' => 2)),
	));
	$fields = _pg_cf_controls($tree, 0);
	pg_assert_same(0, $fields['icon']['translate'], 'switch off');
	pg_assert_same(1, $fields['body']['translate'], 'a converted layout says true: the default');
	pg_assert_same(2, $fields['opened']['translate'], 'switched on by hand');
	pg_assert_same(null, $fields['title']['translate'], 'no key: the row keeps its flag');
}

function test_custom_form_translate_node_record_key()
{
	$off = _pg_cf_node_record(_test_cf_translate_control('input', array(), array('translate' => 0)));
	$on = _pg_cf_node_record(_test_cf_translate_control('input', array(), array('translate' => true)));
	$none = _pg_cf_node_record(_test_cf_translate_control('input', array()));
	pg_assert_same(0, $off['translate']);
	pg_assert_same(1, $on['translate']);
	pg_assert_true(array_key_exists('translate', $none), 'the key is always present');
	pg_assert_same(null, $none['translate']);
}

// The row is the record: what the control says is the first value of a new
// row and never changes one that is there.
function test_custom_form_translate_flag()
{
	$off_row = array('type' => 'text box', 'translate_values' => '0');
	pg_assert_same(0, pg_cf_translate_flag(false, 'text box'));
	pg_assert_same(0, pg_cf_translate_flag(true, 'text area', $off_row), 'the design does not turn it on again');
	pg_assert_same(1, pg_cf_translate_flag(false, 'text box', array('type' => 'text box', 'translate_values' => '1')), 'nor off');
	pg_assert_same(0, pg_cf_translate_flag(false, 'text box', array('type' => 'text box')), 'a row read without the column: the control');
	pg_assert_same(0, pg_cf_translate_flag(null, 'text box', $off_row), 'kept from the row');
	pg_assert_same(1, pg_cf_translate_flag(null, 'text area', null), 'a new field is included');
	pg_assert_same(1, pg_cf_translate_flag(null, 'text box', array('type' => 'text box')), 'a row read without the column');
	pg_assert_same(1, pg_cf_translate_flag(false, 'pick list'), 'only text fields can be left out');
	pg_assert_same(1, pg_cf_translate_flag(null, 'date', $off_row), 'a field that is no longer a text field');
	pg_assert_same(2, pg_cf_translate_flag(0, 'text box', array('translate_values' => '2')), 'opened by hand stays opened by hand');
	pg_assert_same(2, pg_cf_translate_flag('2', 'text box'), 'a new field opened by hand');
	pg_assert_same(1, pg_cf_translate_flag(2, 'pick list'), 'which a pick list cannot be');
}

// Every reader's one answer: value, only staff see it, the form is a collection.
function test_custom_form_translate_field_on()
{
	foreach (_test_cf_translate_answers() as $case) {
		pg_assert_same($case[3], pg_tr_field_on($case[0], $case[1], $case[2]), json_encode($case));
	}

	pg_assert_same(true, pg_tr_field_on(null, '1', '0'), 'before the upgrade adds the switch');
}

function _test_cf_translate_answers()
{
	return array(
		array('0', '0', '0', false), array('0', '1', '0', false), array('0', '0', '1', false), array('0', '1', '1', false),
		array('1', '0', '0', true), array('1', '1', '0', false), array('1', '0', '1', true), array('1', '1', '1', true),
		array('2', '0', '0', true), array('2', '1', '0', true), array('2', '0', '1', true), array('2', '1', '1', true),
	);
}

// Its twin in SQL, and without a collection column no form is one. A product
// form has no row of custom_form_pages.
function test_custom_form_translate_field_on_sql()
{
	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec('CREATE TABLE form_fields (id INTEGER, page_id INTEGER, office_use_only INTEGER, translate_values INTEGER)');
	$db->exec('CREATE TABLE custom_form_pages (page_id INTEGER, collection INTEGER)');
	$db->exec('INSERT INTO custom_form_pages VALUES (100, 0), (101, 1)');
	$cases = _test_cf_translate_answers();

	foreach ($cases as $id => $case) {
		$db->exec("INSERT INTO form_fields VALUES ($id, 10$case[2], $case[1], $case[0])");
	}

	$db->exec('INSERT INTO form_fields VALUES (90, 0, 1, 1), (91, 0, 1, 2), (92, 0, 0, 1)');

	foreach (array(true, false) as $collections) {
		$want = array_keys(array_filter($cases, function ($case) use ($collections) {
			return pg_tr_field_on($case[0], $case[1], $collections && $case[2]);
		}));
		$got = $db->query('SELECT id FROM form_fields WHERE ' . pg_tr_field_on_sql($collections) . ' ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
		pg_assert_same(array_merge($want, array(91, 92)), array_map('intval', $got), $collections ? 'with collections' : 'without the column');
	}

	// An answer whose field is gone says nothing.
	$none = $db->query('SELECT ' . pg_tr_field_on_sql(true) . ' FROM custom_form_pages LEFT JOIN form_fields ON form_fields.id = 999 LIMIT 1')->fetchColumn();
	pg_assert_same(null, $none);
}

// The editor's twin, asked with the values its rows and controls hold.
function test_custom_form_translate_field_on_js()
{
	$js = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));
	$from = strpos($js, '    function _cfTranslateAnswer(');
	$to = strpos($js, '    // What the default of a field');
	pg_assert_true(($from !== false) && ($to > $from), 'the functions are there');
	$cases = _test_cf_translate_answers();
	$run = substr($js, $from, $to - $from) . 'console.log(JSON.stringify([' . json_encode($cases)
		. ".map(function (c) { return _cfTranslateAnswer(c[0], c[1] === '1', c[2] === '1'); }),"
		. '[true, false, 0, 1, 2, "2", "0", null, undefined].map(_cfTranslateValue), _cfTranslateAnswer(undefined, true, false)]));';
	$out = json_decode((string) shell_exec('node -e ' . escapeshellarg($run) . ' 2>&1'), true);
	pg_assert_same(array(array_column($cases, 3), array(1, 0, 0, 1, 2, 2, 0, 1, 1), true), $out);
}

// The real writer of a designed form. Field 1 was switched off in a widget's
// list and field 2 on, while the design still says the opposite: an open tab
// that never touched the switch, or an earlier version of the page put back.
// Fields 3 to 5 are staff-only: the default, opened and closed by hand.
// Field 0 is a new control.
function test_custom_form_translate_design_save_keeps_the_row()
{
	$field = function ($id, $name, $translate) {
		return array('id' => $id, 'name' => $name, 'label' => $name, 'type' => 'text box', 'translate' => $translate);
	};
	$row = function ($id, $name, $on) {
		return array('id' => $id, 'name' => $name, 'label' => $name, 'type' => 'text box', 'wysiwyg' => 0, 'rss_field' => '', 'office_use_only' => ($id > 2) ? 1 : 0, 'translate_values' => $on);
	};
	$input = array('columns' => array('translate_values'), 'answers' => array(),
		'rows'   => array($row(1, 'icon', '0'), $row(2, 'title', '1'), $row(3, 'staff', '1'), $row(4, 'staff_open', '2'), $row(5, 'staff_shut', '0')),
		'fields' => array($field(1, 'icon', true), $field(2, 'title', false),
			$field(3, 'staff', 2), $field(4, 'staff_open', 0), $field(5, 'staff_shut', 2),
			$field(0, 'code', false), $field(0, 'note', null), $field(0, 'opened', 2)));
	$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/form_answers_run.php') . ' ' . escapeshellarg(json_encode($input)));
	$ran = json_decode($out, true);
	pg_assert_true(is_array($ran), 'the writer ran: ' . substr($out, 0, 300));

	$updated = array();
	$created = array();
	foreach (is_array($ran) ? $ran['writes'] : array() as $sql) {
		if (preg_match("/^UPDATE form_fields SET .*`translate_values` = '(\d)'.* WHERE id = '(\d+)'$/", $sql, $m)) {
			$updated[(int) $m[2]] = $m[1];
		}
		if (preg_match('/^INSERT INTO form_fields \((.*?)\) VALUES ?\((.*)\)$/', $sql, $m)) {
			$created[] = array_combine(array_map('trim', explode(',', str_replace('`', '', $m[1]))), array_map('trim', str_getcsv($m[2], ',', "'", '\\')));
		}
	}
	pg_assert_same(array(1 => '0', 2 => '1', 3 => '1', 4 => '2', 5 => '0'), $updated, 'the rows keep what they hold');
	pg_assert_same(array('0', '1', '2'), array_column($created, 'translate_values'), 'a new row starts as its control says');
}

// Which posted switches are taken at all.
function test_custom_form_translate_switch_flags()
{
	pg_assert_same(array(12 => array(3 => 0, 4 => 1)), pg_tr_field_switch_flags('{"12":{"3":0,"4":1}}'));
	pg_assert_same(array(12 => array(3 => 0)), pg_tr_field_switch_flags(array('12' => array('3' => '0', '-4' => 1, 'x' => 1, '5' => array(1)), 'y' => array('3' => 1), '9' => 1, '0' => array('3' => 1))));
	pg_assert_same(array(), pg_tr_field_switch_flags('nonsense'));
	pg_assert_same(array(), pg_tr_field_switch_flags(null));

	$many = array(1 => array_fill(1, 1500, 1), 2 => array(5 => 1));
	$taken = pg_tr_field_switch_flags($many);
	pg_assert_same(1000, count($taken[1]), 'at most a thousand fields a save');
	pg_assert_false(isset($taken[2]));
}

// The writer of a posted switch: only the text fields of the form it names,
// only a custom form, only for a person who may change that form.
function test_custom_form_translate_switch_set()
{
	$raw = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/form_field_switch_run.php') . ' 2>&1');
	$out = json_decode($raw, true);
	pg_assert_true(is_array($out), 'the helper answers: ' . $raw);
	if (!is_array($out)) {
		return;
	}
	pg_assert_same(array(1 => 0, 2 => 1), $out['written']['own'], 'a text box and a text area of the form');
	pg_assert_same(array(), $out['written']['refused'], 'no right to that form');
	pg_assert_same(array(), $out['written']['product'], 'product, shipping and billing forms');
	pg_assert_same(array(), $out['written']['none']);
	pg_assert_same(array(1 => array(0, 3), 2 => array(2, 3), 3 => array(1, 0), 4 => array(1, 0), 5 => array(1, 0), 6 => array(1, 0), 8 => array(1, 0), 9 => array(1, 0)), $out['rows'], 'turned by hand is 2 or 0');
	pg_assert_same(1, $out['asked'], 'the texts are looked through once, for the form written');
}

// The save, its answer and the editor's three places that turn the switch.
function test_custom_form_translate_switch_wiring()
{
	$save = file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	pg_assert_contains("pg_tr_field_switch_flags((string)\$_POST['form_translate_fields'])", $save);
	pg_assert_true(strpos($save, "\$_POST['form_translate_fields']") > strpos($save, 'pg_cf_reconcile_page_form($cf_page_id'), 'after the forms of the saved pages are written');
	pg_assert_contains("'form_translate_fields' => (object)", $save, 'and says which were written');

	$js = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("_sdFillSwitches(form, 'form_translate_fields', turned.field)", $js);
	pg_assert_contains('if (Object.keys(_swTrField).length) return true;', $js, 'a switch turned is a change to leave; to save: designer_publish_form_switch_test.php');
	pg_assert_contains('_swTrFieldSet(el.dataset.form, el.dataset.field, el.checked)', $js, 'the list of a record widget');
	pg_assert_contains('_swTrFieldSet(_pgActivePage().page_id, hit.id, el.checked, _cfTranslateAsked(lead, hit.translate_values))', $js, 'the Form Field panel of a field that has a row');
}

// The flag travels with the value; a row read without the column counts as
// included.
function test_custom_form_translate_index_carries_flag()
{
	$base = array(
		'form_id' => 7, 'data_name' => '', 'data_file_id' => 0, 'field_label' => '',
		'field_type' => 'text box', 'field_wysiwyg' => 0, 'file_name' => null,
	);
	$index = pg_sw_index_form_data(array(
		array_merge($base, array('data' => 'bi-star', 'field_name' => 'icon', 'field_translate' => '0')),
		array_merge($base, array('data' => 'Hello', 'field_name' => 'title', 'field_translate' => '1')),
		array_merge($base, array('data' => 'Body', 'field_name' => 'body')),
	));
	pg_assert_same(0, $index[7]['icon']['translate']);
	pg_assert_same(1, $index[7]['title']['translate']);
	pg_assert_same(1, $index[7]['body']['translate']);
}

function test_custom_form_translate_record_field_translatable()
{
	pg_assert_true(pg_tr_record_field_translatable(array('data' => 'Hello', 'type' => 'text box', 'translate' => 1)));
	pg_assert_true(pg_tr_record_field_translatable(array('data' => 'Hello', 'type' => 'text area')), 'no flag: included');
	pg_assert_false(pg_tr_record_field_translatable(array('data' => 'bi-star', 'type' => 'text box', 'translate' => 0)), 'left out');
	pg_assert_false(pg_tr_record_field_translatable(array('data' => '', 'type' => 'text box')), 'empty');
	pg_assert_false(pg_tr_record_field_translatable(array('data' => '2020-01-01', 'type' => 'date')), 'not a text field');
	pg_assert_false(pg_tr_record_field_translatable('x'), 'not a field');
}
