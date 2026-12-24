<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The "Duration" kind (includes/fn/duration_field.php): its unit in the
 * kind's value, one reading for every door, what is shown, the order and the
 * filters by seconds, the hint under the box, the answers summary and the
 * designer's twins. The API's facts are in api_forms_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_duration_unit_rides_in_the_kind()
{
	foreach (array('duration:minutes' => 'minutes', 'duration:seconds' => 'seconds', ' Duration:Milliseconds ' => 'milliseconds', 'duration' => 'seconds', 'duration:weeks' => 'seconds') as $kind => $unit) {
		pg_assert_same($unit, pg_duration_unit($kind), $kind);
	}
	foreach (array('', 'number', 'durations', 'xduration', 'rows:minutes', null, array('duration')) as $kind) {
		pg_assert_same('', pg_duration_unit($kind));
	}

	pg_assert_same('duration:minutes', pg_coll_field_kind('duration:minutes', 'text box'));
	pg_assert_same('duration:seconds', pg_coll_field_kind('duration', 'text box'), 'a kind without a unit gets one');
	pg_assert_same('', pg_coll_field_kind('duration:minutes', 'time'), 'only a text box');
	pg_assert_same('', pg_coll_field_kind('number:minutes', 'text box'));
	pg_assert_true(strlen('duration:milliseconds') <= 32, 'fits collection_kind');
}

function test_duration_read()
{
	$cases = array(
		'minutes' => array('1:30' => '01:30:00', '0:45' => '00:45:00', '01:30:00' => '01:30:00', '1250:00' => '1250:00:00', '26:10' => '26:10:00', '' => '', '  ' => ''),
		'seconds' => array('59:07' => '00:59:07', '1:59:07' => '01:59:07', '75:30' => '01:15:30', '0:9' => '00:00:09', '26:10:03' => '26:10:03', '59:07.0' => '00:59:07', '00:59:07,000' => '00:59:07'),
		'milliseconds' => array('59:07,25' => '00:59:07.25', '59:07.250' => '00:59:07.25', '9.58' => '00:00:09.58', '9,58' => '00:00:09.58', '1:04:05.125' => '01:04:05.125', '4:05' => '00:04:05'),
	);
	foreach ($cases as $unit => $texts) {
		foreach ($texts as $text => $stored) {
			pg_assert_same($stored, pg_duration_read((string) $text, $unit), $unit . ' ' . $text);
			pg_assert_same($stored, pg_duration_read($stored, $unit), 'what is stored reads as itself');
		}
	}

	$refused = array(
		'minutes' => array('90', '1.5', '1:75', '1:30:45', '1h30', '-1:30', '1:30 pm', '1:2:3:4'),
		'seconds' => array('45', '59:75', '1:75:00', '59:07.25', '9.58', 'fast', '1:', ':30', '1,250:00:00', '59 07'),
		'milliseconds' => array('45', '59:07.1234', '75.5', '1.234,5'),
	);
	foreach ($refused as $unit => $texts) {
		foreach ($texts as $text) {
			pg_assert_same(null, pg_duration_read($text, $unit), $unit . ' ' . $text);
		}
	}
	pg_assert_same(null, pg_duration_read(array('1:30'), 'minutes'), 'a list');
	pg_assert_same('00:59:07.25', pg_duration_read('00:59:07.25', 'minutes', true), 'kept from a finer unit');
}

function test_duration_read_other_keyboards()
{
	pg_assert_same('01:30:00', pg_duration_read("\u{0661}:\u{0663}\u{0660}", 'minutes'), 'Arabic digits');
	pg_assert_same('00:59:07.25', pg_duration_read("\u{06F5}\u{06F9}:\u{06F0}\u{06F7}\u{066B}\u{06F2}\u{06F5}", 'milliseconds'), 'Persian digits and mark');
	pg_assert_same('01:39:00', pg_duration_read("\u{FF11}\u{FF1A}\u{FF13}\u{FF19}", 'minutes'), 'full-width digits and colon');
}

function test_duration_shown_and_seconds()
{
	pg_assert_same('1:59:07', pg_duration_shown('01:59:07', 'seconds'));
	pg_assert_same('59:07', pg_duration_shown('00:59:07', 'seconds'));
	pg_assert_same('0:09,58', pg_duration_shown('00:00:09.58', 'milliseconds', ','));
	pg_assert_same('0:09.58', pg_duration_shown('00:00:09.58', 'milliseconds', '.'));
	pg_assert_same('1:30', pg_duration_shown('01:30:00', 'minutes'));
	pg_assert_same('1250:00', pg_duration_shown('1250:00:00', 'minutes'));
	pg_assert_same('0:59:07', pg_duration_shown('00:59:07', 'minutes'), 'no 59 hours');
	pg_assert_same('two hours', pg_duration_shown('two hours', 'minutes'), 'an old free text');
	pg_assert_same('', pg_duration_shown('', 'minutes'));

	pg_assert_same('3547.25', pg_duration_seconds('00:59:07.25', 'milliseconds'));
	pg_assert_same('4500000', pg_duration_seconds('1250:00:00', 'minutes'));
	pg_assert_same('0', pg_duration_seconds('0:00', 'seconds'));
	pg_assert_same(null, pg_duration_seconds('two hours', 'seconds'));
	pg_assert_same(null, pg_duration_seconds('', 'seconds'));

	pg_assert_same('00:59:08', pg_duration_of_seconds('3547.6250', 'seconds'));
	pg_assert_same('00:59:07.625', pg_duration_of_seconds('3547.6250', 'milliseconds'));
	pg_assert_same('01:00:00', pg_duration_of_seconds('3570', 'minutes'));
}

function _duration_form($values)
{
	$form = new class {
		public $values = array();
		public $errors = array();
		public function get_field_value($id) { return $this->values[$id] ?? ''; }
		public function assign_field_value($id, $value) { $this->values[$id] = $value; }
		public function check_field_error($id) { return isset($this->errors[$id]); }
		public function mark_error($id, $text) { $this->errors[$id] = $text; }
	};
	$form->values = $values;
	return $form;
}

function test_duration_field_is_checked_with_the_others()
{
	$field = array('id' => 7, 'label' => 'Finish <time>', 'default_value' => '');
	$kinds = array(7 => array('kind' => 'duration:seconds', 'reference_page_id' => 0));

	$form = _duration_form(array(7 => ' 59:07 '));
	pg_coll_check_field($form, $field, $kinds);
	pg_assert_same('00:59:07', $form->values[7]);
	pg_assert_same(array(), $form->errors);

	$form = _duration_form(array(7 => 'fast'));
	pg_coll_check_field($form, $field, $kinds);
	pg_assert_same('fast', $form->values[7], 'comes back as typed');
	pg_assert_contains('Finish &lt;time&gt;', $form->errors[7]);
	pg_assert_contains('1:04:05', $form->errors[7], 'the refusal says how to write it');

	// Changed from seconds to minutes: a save that leaves it alone keeps it.
	$minutes = array(7 => array('kind' => 'duration:minutes', 'reference_page_id' => 0));
	$form = _duration_form(array(7 => '00:59:07', '7_was' => '["00:59:07"]'));
	pg_coll_check_field($form, $field, $minutes);
	pg_assert_same(array(), $form->errors);
	pg_assert_same('00:59:07', $form->values[7]);
	$form = _duration_form(array(7 => '00:59:08', '7_was' => '["00:59:07"]'));
	pg_coll_check_field($form, $field, $minutes);
	pg_assert_true(isset($form->errors[7]), 'seconds typed anew are refused, not cut off');

	$form = _duration_form(array(7 => ''));
	pg_coll_check_field($form, $field, $kinds);
	pg_assert_same(array(), $form->errors, 'empty: the required check is the form\'s');
}

function test_duration_import()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_import.php';
	$field = array('type' => 'text box', 'multiple' => 0, 'kind' => 'duration:seconds', 'options' => array());
	pg_assert_same(array('values' => array('00:59:07'), 'problem' => ''), pg_submitted_form_import_values('59:07', $field));
	pg_assert_same(array('values' => array('26:10:03'), 'problem' => ''), pg_submitted_form_import_values('26:10:03', $field));
	pg_assert_same(array('values' => array(''), 'problem' => ''), pg_submitted_form_import_values('', $field));
	pg_assert_same(array('values' => array(), 'problem' => 'duration'), pg_submitted_form_import_values('DNF', $field));
}

function test_duration_answers_of_the_assistants()
{
	$kinds = array(7 => array('kind' => 'duration:minutes'), 8 => array('kind' => 'number'));
	pg_assert_same('01:30:00', pg_duration_answer($kinds, 7, '1:30'));
	pg_assert_same('soon', pg_duration_answer($kinds, 7, 'soon'));
	pg_assert_same('1:30', pg_duration_answer($kinds, 8, '1:30'), 'another kind');
	pg_assert_same('1:30', pg_duration_answer($kinds, 9, '1:30'), 'no kind');
	pg_assert_same('', pg_duration_answer_refusal($kinds, 7, '1:30', 'Cooking'));
	pg_assert_contains('Cooking', pg_duration_answer_refusal($kinds, 7, 'soon', 'Cooking'));
	pg_assert_same('', pg_duration_answer_refusal($kinds, 9, 'soon', 'Cooking'));
}

function test_duration_order_and_filter_sql()
{
	$order = pg_sw_form_list_field_order('sort_data', 7, 'text box', 0, 'duration:seconds', 'ASC');
	pg_assert_contains('LEFT JOIN form_data sort_data', $order['join']);
	pg_assert_true(preg_match('/ IS NULL\) ASC, .* ASC$/', $order['sql']) === 1);
	pg_assert_true(preg_match('/ IS NULL\) ASC, .* DESC$/', pg_duration_order_sql('a', 'seconds', 'desc')) === 1, 'without one last both ways');
	pg_assert_same(0, substr_count($order['sql'], '?'), 'no placeholder of a prepared query');

	pg_assert_contains('< 3600))', pg_duration_filter_sql(7, 'seconds', 'is less than', '1:00:00'));
	pg_assert_contains('NOT EXISTS', pg_duration_filter_sql(7, 'minutes', 'is not equal to', '1:30'));
	pg_assert_same('(TRUE = FALSE)', pg_duration_filter_sql(7, 'seconds', 'is greater than', 'fast'), 'no length matches nothing');
	pg_assert_same('', pg_duration_filter_sql(7, 'seconds', 'contains', '59'), 'the text');
	pg_assert_same('', pg_duration_filter_sql(7, 'seconds', 'is equal to', ''), 'an empty value');
}

function test_duration_record_file_filter()
{
	require_once PG_FUNCTIONS_DIR . '/includes/record_files.php';
	$fields = array('time' => array('id' => 7, 'name' => 'time', 'type' => 'text box', 'multiple' => 0, 'collection_kind' => 'duration:seconds', 'reference_page_id' => 0));
	$out = pg_record_file_filter_sql(array(array('field' => 'time', 'operator' => 'is less than', 'value' => '1:00:00')), $fields);
	pg_assert_same(false, $out['closed']);
	pg_assert_same(' AND ' . pg_duration_filter_sql(7, 'seconds', 'is less than', '1:00:00'), $out['where'], 'the files of the records the list shows');
}

// get_file.php loads the file with nothing of the software beside it.
function test_duration_filter_needs_only_php()
{
	$run = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/includes/fn/duration_field.php";'
		. 'echo json_encode(array(pg_duration_unit("duration:minutes"), pg_duration_filter_sql(7, "minutes", "is less than", "1:30")));');
	if ($run === null) {
		return;
	}
	pg_assert_same('minutes', $run[0] ?? $run);
	pg_assert_contains('< 5400))', $run[1]);
}

// The shapes MySQL is given are the ones PHP reads: PHP can run them too.
function test_duration_sql_patterns_are_php_patterns()
{
	foreach (array('minutes', 'seconds', 'milliseconds') as $unit) {
		foreach (array_filter(pg_duration_patterns($unit)) as $pattern) {
			pg_assert_same(false, strpos($pattern, '?'));
			pg_assert_contains($pattern, pg_duration_seconds_sql('d.data', $unit));
		}
	}
}

function _duration_control($attrs)
{
	$list = array();
	foreach ($attrs as $name => $value) $list[] = array('name' => $name, 'value' => $value);
	return array('type' => 'semantic', 'props' => array('tag' => 'input', '_attrs' => $list), 'children' => array());
}

function _duration_row($default = '')
{
	return array('id' => 905, 'name' => 'finish', 'label' => 'Finish', 'type' => 'text box', 'required' => 0,
		'multiple' => 0, 'maxlength' => 0, 'size' => 0, 'rows' => 0, 'cols' => 0, 'default_value' => $default,
		'use_folder_name_for_default_value' => 0, 'contact_field' => '', 'office_use_only' => 0,
		'wysiwyg' => 0, 'information' => '', 'rss_field' => '', 'validation_regex' => '', 'validation_message' => '',
		'collection_kind' => 'duration:minutes', 'reference_page_id' => 0);
}

function test_duration_box_on_the_site()
{
	$draw = function ($attrs, $default = '', $class = '') {
		$tree = array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => $class), 'children' => array(_duration_control($attrs + array('type' => 'number', 'name' => 'finish'))));
		$form = array('type' => 'semantic', 'props' => array('tag' => 'form'), 'children' => array($tree));
		pg_cf_apply_field_bindings($form, array('finish' => _duration_row($default)), null, 0, false, array());
		$box = ($form['children'][0]['children'][0]);
		return array(array_column($box['props']['_attrs'], 'value', 'name'), $form);
	};

	list($attrs, $form) = $draw(array(), '1:30');
	pg_assert_same('text', $attrs['type']);
	pg_assert_same('text', $attrs['inputmode'], 'a number pad has no colon');
	pg_assert_same('1:30', $attrs['value'], 'the default value');
	pg_assert_same('cf_905_hint', $attrs['aria-describedby']);
	pg_assert_contains('id="cf_905_hint"', $form['children'][0]['children'][1]['props']['html']);
	pg_assert_contains('1:30', $form['children'][0]['children'][1]['props']['html']);

	list($attrs) = $draw(array(), 'an hour');
	pg_assert_false(isset($attrs['value']), 'a default the save would refuse is not drawn');

	list($attrs, $form) = $draw(array('aria-describedby' => 'own'));
	pg_assert_same('own', $attrs['aria-describedby']);
	pg_assert_same(1, count($form['children'][0]['children']), 'the designer\'s own words stand');

	list(, $form) = $draw(array(), '', 'form-floating mb-3');
	pg_assert_same(1, count($form['children'][0]['children']), 'nothing inside a floating label\'s group');
	pg_assert_contains('cf_905_hint', $form['children'][1]['props']['html'], 'the hint stands under it');
}

function test_duration_token_prints_the_short_form()
{
	$index = pg_sw_index_form_data(array(
		array('form_id' => 1, 'data' => '00:59:07', 'field_name' => 'finish', 'field_type' => 'text box', 'field_coll_kind' => 'duration:seconds'),
		array('form_id' => 1, 'data' => '00:59:07', 'field_name' => 'note', 'field_type' => 'text box', 'field_coll_kind' => ''),
	));
	pg_assert_same('00:59:07', $index[1]['finish']['data'], 'stored for links and conditions');
	pg_assert_same('59:07 / 00:59:07', pg_sw_apply_tokens('^^finish^^ / ^^note^^', array(), $index[1]));
}

function test_duration_summary()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/form_summary.php';
	$asked = array();
	$run = function ($sql, $params) use (&$asked) {
		$asked[] = $sql;
		if (strpos($sql, 'FROM form_fields') !== false) return array(array('id' => 7, 'page_id' => 5, 'name' => 'finish', 'label' => 'Finish', 'type' => 'text box', 'multiple' => 0, 'office_use_only' => 0, 'collection_kind' => 'duration:seconds', 'rules' => ''));
		if (strpos($sql, 'AS total') !== false) return array(array('total' => 4));
		if (strpos($sql, 'AS lengths') !== false) {
			pg_assert_same(array('5', '7'), $params);
			return array(array('lengths' => '3', 'shortest' => '3547.250', 'longest' => '7147.000', 'average' => '5000.4170000'));
		}
		return array(array('field_id' => 7, 'answers' => 4));
	};
	$summary = pg_form_summary(array(), 5, array('run' => $run, 'filter' => array('tables' => 'forms', 'condition' => '', 'params' => array()), 'rules' => true, 'kinds' => array()));
	$entry = $summary['fields'][0];
	pg_assert_same(array('duration', 4, 3, '00:59:07.25', '01:59:07', '01:23:20'), array($entry['shape'], $entry['answers'], $entry['lengths'], $entry['shortest'], $entry['longest'], $entry['average']));
	$html = pg_form_summary_card_body($entry, 'list');
	pg_assert_contains('1:23:20', $html);
	pg_assert_contains('1:59:07', $html);
	pg_assert_contains('1 answer', $html, 'the answer that is no length is told');
}

function test_duration_editor_twin()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	foreach (array('_cfDurationUnit', '_cfDurationOk') as $name) {
		pg_assert_true(preg_match('/    function ' . $name . '\(.*?\n    \}\n/s', $js, $m) === 1, $name);
		$source[] = $m[0];
	}
	$texts = array('', '1:30', '01:30:00', '1:30:45', '1:75', '59:07', '75:30', '1:59:07', '1:75:00', '59:07.0', '59:07,25', '9.58', '45', '1250:00', '75.5', 'fast', '1:', '59:07.1234');
	$node = trim((string) @shell_exec('command -v node'));
	if ($node === '') return;
	$file = tempnam(sys_get_temp_dir(), 'pgd');
	file_put_contents($file, implode('', $source) . 'var out={};["minutes","seconds","milliseconds"].forEach(function(u){out[_cfDurationUnit("duration:"+u)]=' . json_encode($texts) . '.map(function(t){return _cfDurationOk(t,u);});});console.log(JSON.stringify(out));');
	$out = json_decode((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($file)), true);
	unlink($file);
	foreach (array('minutes', 'seconds', 'milliseconds') as $unit) {
		pg_assert_same(array_map(function ($text) use ($unit) { return pg_duration_read($text, $unit) !== null; }, $texts), $out[$unit], $unit);
	}
}

function test_duration_in_the_api()
{
	require_once PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php';
	$row = array('id' => 7, 'name' => 'finish', 'label' => 'Finish', 'type' => 'text box', 'required' => 0, 'sort_order' => 1,
		'default_value' => '', 'contact_field' => '', 'multiple' => 0, 'office_use_only' => 0, 'kind' => 'duration:milliseconds', 'child_form_id' => 0);
	$field = api_form_field_present($row, array());
	pg_assert_same(array('duration', 'milliseconds', 'HH:MM:SS.mmm', null), array($field['kind'], $field['duration_unit'], $field['format'], $field['child_form_id']));
	$field = api_form_field_present(array('kind' => 'number') + $row, array());
	pg_assert_same(array('number', null, 'decimal'), array($field['kind'], $field['duration_unit'], $field['format']));

	$kinds = array(7 => array('kind' => 'duration:seconds', 'reference_page_id' => 0));
	$values = api_form_values_rows(array(array('field_id' => 7, 'value' => '01:59:07'), array('field_id' => 8, 'value' => '01:59:07'), array('field_id' => 7, 'value' => 'DNF')), $kinds);
	pg_assert_same(array(7147, null, null), array_column($values, 'seconds'));
	pg_assert_same('01:59:07', $values[0]['value'], 'the stored text beside it');
	pg_assert_same(9.58, api_form_value_seconds('00:00:09.58', 'duration:milliseconds'));

	$fields = array(array('id' => 7, 'name' => 'finish', 'label' => 'Finish'));
	pg_assert_same(array(7 => '00:59:07'), api_form_kind_answers(array(7 => '59:07'), $fields, $kinds, 'pg_coll_kind_options'));
	pg_assert_contains('Finish', api_form_kind_answers(array(7 => 'DNF'), $fields, $kinds, 'pg_coll_kind_options'));
	pg_assert_same(array(7 => ''), api_form_kind_answers(array(7 => ''), $fields, $kinds, 'pg_coll_kind_options'));
}
