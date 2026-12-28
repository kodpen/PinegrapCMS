<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a form's answers in the workspace's flows
 * (includes/workspace/flow_record_get.php): Read a record gives each answer
 * of the form picked on it as a value of its own, an answer is read for the
 * table column it goes into, and the row Add a row to a table writes from
 * answers keeps the submission's link.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_quick.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// form_fields rows as the reader gets them.
function workspace_flow_form_answers_test_rows()
{
	$row = function ($id, $name, $label, $type, $more = array()) {
		return $more + array('id' => $id, 'name' => $name, 'label' => $label, 'type' => $type, 'multiple' => 0, 'wysiwyg' => 0, 'collection_kind' => '', 'rules' => null);
	};

	return array(
		$row(11, 'name', 'Your <b>name</b>:', 'text box'),
		$row(12, 'note', '', 'text area'),
		$row(13, 'cv', 'CV', 'file upload'),
		$row(14, 'sign', 'Signature', 'signature'),
		$row(15, 'info', 'Read this', 'information'),
		$row(16, 'topics', 'Topics', 'check box'),
		$row(17, 'day', 'Day', 'date'),
		$row(18, 'phone', 'Phone', 'text box'),
		$row(19, 'phone', 'Phone', 'text box'),
		$row(20, 'phone_2', 'Phone', 'text box'),
		$row(21, 'price', 'Price', 'text box', array('collection_kind' => 'number')),
	);
}

// The form is kept by its page; no other kind of record has one.
function test_workspace_flow_form_answers_config()
{
	pg_assert_same(array('record' => 'form', 'id' => '4', 'page_id' => 7), ws_step_config_normalize('record_get', array('record' => 'form', 'id' => 4, 'page_id' => '7')));
	pg_assert_same(0, ws_step_config_normalize('record_get', array('record' => 'order', 'id' => 4, 'page_id' => 7))['page_id']);
	pg_assert_same(0, ws_step_config_normalize('record_get', array('record' => 'form', 'id' => 4))['page_id'], 'a box saved without a form');
}

// Every type but a file, a signature and an information block, each by its
// id: a renamed field keeps its value, two of one name are two, one added
// is offered, one removed is not.
function test_workspace_flow_form_answers_fields()
{
	$rows = workspace_flow_form_answers_test_rows();
	$fields = ws_flow_form_answer_fields_pick($rows);

	pg_assert_same(array(11, 12, 16, 17, 18, 19, 20, 21), array_keys($fields));
	pg_assert_same(array('Your name', 'note', 'Topics', 'Day', 'Phone', 'Phone (2)', 'Phone (phone_2)', 'Price'), array_column($fields, 'label'));

	$config = array('record' => 'form', 'id' => '4', 'page_id' => 7, 'fields' => $fields);
	$outputs = array_column(ws_step_outputs('record_get', $config), 'type', 'key');

	pg_assert_same('text', $outputs['form_answer_11'] ?? null);
	pg_assert_same('number', $outputs['form_answer_21'] ?? null, 'a number field compares as a number');
	pg_assert_true(isset($outputs['answers']), 'the one text stays');
	pg_assert_same(1, preg_match(WS_STEP_VALUE_PATTERN, '{{node.read.form_answer_4294967295}}'));

	$rows[0]['name'] = 'full_name';
	$rows[0]['label'] = 'Full name';
	pg_assert_same('Full name', ws_flow_form_answer_fields_pick($rows)[11]['label'], 'renamed, the same value');

	unset($rows[0]);
	pg_assert_false(isset(ws_flow_form_answer_fields_pick($rows)[11]), 'removed');
	pg_assert_same(array(), array_filter(array_column(ws_step_outputs('record_get', array('record' => 'form', 'id' => '4', 'page_id' => 0)), 'key'), function ($key) {
		return strpos($key, 'form_answer_') === 0;
	}), 'none without a form');
}

// What the box gives of a submission.
function test_workspace_flow_form_answers_text()
{
	$fields = ws_flow_form_answer_fields_pick(workspace_flow_form_answers_test_rows());
	$row = array('id' => 4, 'page_id' => 7, '__answers' => array(), '__form_answers' => array(
		11 => array(' Ada '), 12 => array("two\r\nlines"), 16 => array('Tea', 'Milk, warm'), 17 => array('2026-10-29'), 19 => array('2')));
	$data = ws_step_record_get_data('form', $row, $fields);

	pg_assert_same('Ada', $data['form_answer_11']);
	pg_assert_same("two\nlines", $data['form_answer_12']);
	pg_assert_same('Tea, Milk, warm', $data['form_answer_16']);
	pg_assert_same('2026-10-29', $data['form_answer_17']);
	pg_assert_same('', $data['form_answer_18'], 'not answered');
	pg_assert_same('2', $data['form_answer_19']);
	pg_assert_same('', ws_step_record_get_data('form', null, $fields)['form_answer_11'], 'no record, every value empty');

	$text = function ($type, $value, $more = array()) {
		return ws_flow_form_answer_text($more + array('type' => $type, 'html' => false), array($value));
	};

	pg_assert_same('', $text('date', '0000-00-00'));
	pg_assert_same('2026-10-29 14:30', $text('date and time', '2026-10-29 14:30:00'));
	pg_assert_same('', $text('date and time', '0000-00-00 00:00:00'));
	pg_assert_same('14:30', $text('time', '14:30:00'));
	pg_assert_same('2 < 3 <b>', $text('text area', '2 < 3 <b>'), 'typed into a plain field');

	// Kept with the box as the text it fills in.
	$kept = ws_step_result_data('record_get', array('record' => 'form', 'id' => '4', 'page_id' => 7, 'fields' => $fields), array('ok' => true, 'record_id' => 4, 'data' => $data));

	pg_assert_same('Ada', $kept['form_answer_11']);
	pg_assert_same('2', $kept['form_answer_19'], 'a figure stays a text');

	pg_assert_true(ws_flow_form_answers_fit($data));
	pg_assert_false(ws_flow_form_answers_fit(array('form_answer_12' => str_repeat('a', WS_FLOW_RESULT_BYTES))), 'one the run would leave out');
}

// An answer that points at a record keeps its code, with the title in a value
// beside it: a flow may compare the code or read a product by its id.
function test_workspace_flow_form_answers_titles()
{
	$row = function ($id, $name, $type, $kind, $page = 0) {
		return array('id' => $id, 'name' => $name, 'label' => ucfirst($name), 'type' => $type, 'multiple' => 0, 'wysiwyg' => 0, 'collection_kind' => $kind, 'reference_page_id' => $page, 'rules' => null);
	};
	$fields = ws_flow_form_answer_fields_pick(array(
		$row(31, 'home', 'pick list', 'reference', 9), $row(32, 'extra', 'pick list', 'product'), $row(33, 'where', 'pick list', 'page'),
		$row(34, 'note', 'text box', 'product'), $row(35, 'name', 'text box', ''),
	));

	pg_assert_same(array('kind' => 'reference', 'reference_page_id' => 9), $fields[31]['reference']);
	pg_assert_same(null, $fields[34]['reference'], 'a text box holds no product');

	$outputs = array_column(ws_flow_form_answer_outputs($fields), 'label', 'key');

	pg_assert_same(array('form_answer_31', 'form_answer_31_title', 'form_answer_32', 'form_answer_32_title', 'form_answer_33', 'form_answer_33_title', 'form_answer_34', 'form_answer_35'), array_keys($outputs));
	pg_assert_same('Home', $outputs['form_answer_31']);
	pg_assert_same(1, preg_match(WS_STEP_VALUE_PATTERN, '{{node.read.form_answer_4294967295_title}}'));

	$stored = array(31 => array('AAA'), 32 => array('12'), 35 => array('Ada'));
	$titles = array(31 => 'Flat by the sea', 32 => '12');
	$data = ws_step_record_get_data('form', array('id' => 4, '__form_answers' => $stored, '__form_titles' => $titles), $fields);

	pg_assert_same('AAA', $data['form_answer_31'], 'the code stays what a flow compares');
	pg_assert_same('Flat by the sea', $data['form_answer_31_title']);
	pg_assert_same('12', $data['form_answer_32_title'], 'no title to tell');
	pg_assert_same('', $data['form_answer_33_title'], 'not answered');
	pg_assert_false(isset($data['form_answer_35_title']));
	pg_assert_same('AAA', ws_step_record_get_data('form', array('id' => 4, '__form_answers' => $stored), $fields)['form_answer_31_title'], 'titles left out for their length: the code');
	pg_assert_same('', ws_step_record_get_data('form', null, $fields)['form_answer_31_title']);

	$named = ws_flow_form_answers_named($fields, $stored, $titles);

	pg_assert_same('AAA (Flat by the sea)', $named['home']);
	pg_assert_same('12', $named['extra']);
	pg_assert_same('', $named['where']);

	// Which answer goes into which column offers the answers alone.
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	pg_assert_contains('answersByName(columns, outputs)', $js);
	pg_assert_contains("/^form_answer_\\d+$/.test(output.key)", $js);
}

// An answer as its column takes it.
function test_workspace_flow_form_answers_cell()
{
	$cell = function ($type, $text, $field = array(), $options = array(), $choices = array()) {
		$column = array('type' => $type, 'options' => $options);
		$value = ws_flow_form_answer_cell($column, $field + array('type' => 'text box', 'kind' => '', 'several' => false), $text, $choices);
		$check = ws_wtable_cell_check($column, $value);

		return $check['ok'] ? $check['value'] : $check['error'];
	};

	pg_assert_same('=1+1', $cell('text', '=1+1'), 'a text that begins like a formula is a text');
	pg_assert_same('too_long', $cell('text', str_repeat('a', 10001)), 'never cut');
	pg_assert_same(null, $cell('number', ''));
	pg_assert_same(1234.5, $cell('number', '1.234,5', array(), array('decimals' => 1)));
	pg_assert_same(1.25, $cell('number', '1.250', array('kind' => 'number'), array('decimals' => 2)), 'a number field keeps a plain decimal');
	pg_assert_same('not_number', $cell('number', 'about ten'));
	pg_assert_same(1250, $cell('money', '12.50', array(), array('decimals' => 2, 'currency' => 'TRY')));
	pg_assert_same(1250, $cell('money', '12,50 TL', array(), array('decimals' => 2, 'currency' => 'TRY')));
	pg_assert_same('not_minor_units', $cell('money', '$12.50', array(), array('decimals' => 2, 'currency' => 'TRY')), 'another currency');
	pg_assert_same(1999, $cell('money', '19.99', array('kind' => 'number'), array('decimals' => 2)), 'rounded, not cut');

	$date = array('type' => 'date');

	pg_assert_same('2026-10-29', $cell('date', '2026-10-29', $date));
	pg_assert_same('2026-10-29', $cell('date', '2026-10-29 14:30', array('type' => 'date and time')), 'the day alone');
	pg_assert_same('2026-10-29 14:30', $cell('date', '2026-10-29 14:30', array('type' => 'date and time'), array('time' => true)));
	pg_assert_same('2026-10-29', $cell('date', '2026-10-29', $date, array('time' => true)));
	pg_assert_same((DATE_FORMAT === 'month_day') ? '2026-03-04' : '2026-04-03', $cell('date', '03/04/2026'), 'the site\'s order');
	pg_assert_same('not_date', $cell('date', 'soon'));

	$box = array('type' => 'check box', 'several' => true);

	pg_assert_same(true, $cell('checkbox', 'I agree', $box));
	pg_assert_same(false, $cell('checkbox', '', $box));
	pg_assert_same('not_checkbox', $cell('checkbox', 'perhaps'));
	pg_assert_same(array('Tea', 'Milk, warm'), $cell('list', 'Tea, Milk, warm', $box, array(), array('Tea', 'Milk', 'Milk, warm')));
	pg_assert_same(array('Yes, please'), $cell('list', 'Yes, please', array('type' => 'radio button')), 'one choice is one item');
	pg_assert_same(array('Gone', 'Tea'), ws_flow_form_answer_items('Gone, Tea', array('Tea')), 'a choice the form lost');

	$status = array('choices' => array(array('key' => 'k1', 'label' => 'New'), array('key' => 'k2', 'label' => 'Old')));

	pg_assert_same('k2', $cell('status', 'old', array(), $status));
	pg_assert_same('not_status', $cell('status', 'other', array(), $status));
}

// The column that keeps the submission's link, known as the box is
// published: one of the box's own cells, else a free one.
function test_workspace_flow_form_answers_link()
{
	$columns = array(
		'1' => array('name' => 'Name', 'type' => 'text', 'options' => array()),
		'2' => array('name' => 'Contact', 'type' => 'link', 'options' => array('kinds' => array('contact'))),
		'3' => array('name' => 'Any', 'type' => 'link', 'options' => array()),
		'4' => array('name' => 'Form', 'type' => 'link', 'options' => array('kinds' => array('form'))),
	);
	$answer = array('1' => 'Hi {{node.read.form_answer_11}}');

	pg_assert_same('4', ws_flow_form_answer_link_check($columns, $answer)['column'], 'one for forms alone first');
	pg_assert_same('3', ws_flow_form_answer_link_check($columns, $answer + array('4' => array('kind' => 'contact', 'id' => 1)))['column'], 'a filled one is not free');
	pg_assert_same(array('error' => '', 'column' => ''), ws_flow_form_answer_link_check($columns, $answer + array('3' => array('kind' => 'form', 'id' => '{{trigger.record_id}}'))), 'linked by the box');
	pg_assert_contains('record link column', ws_flow_form_answer_link_check(array_slice($columns, 0, 2, true), $answer)['error']);
	pg_assert_same(array('error' => '', 'column' => ''), ws_flow_form_answer_link_check(array_slice($columns, 0, 1, true), array('1' => '{{node.read.reference_code}}')), 'no answer, no link asked');
}

// Whose answers a row reads: straight, through a derived value box, and as
// the one text of a box with a form picked; a value box that reads itself
// ends.
function test_workspace_flow_form_answers_boxes()
{
	$nodes = array(
		'read' => array('id' => 'read', 'kind' => 'record_get', 'config' => array('record' => 'form', 'page_id' => 7)),
		'old'  => array('id' => 'old', 'kind' => 'record_get', 'config' => array('record' => 'form', 'page_id' => 0)),
		'cap'  => array('id' => 'cap', 'kind' => 'value', 'config' => array('rule' => 'upper', 'a' => '{{node.read.form_answer_11}}', 'b' => '{{node.cap.value}}')),
		'loop' => array('id' => 'loop', 'kind' => 'for_each', 'config' => array('fields' => array('form_answer_1'))),
	);

	pg_assert_same(array('read'), ws_flow_form_answer_boxes('{{node.read.form_answer_11|none}}', $nodes));
	pg_assert_same(array('read'), ws_flow_form_answer_boxes('{{node.cap.value}}', $nodes));
	pg_assert_same(array('read'), ws_flow_form_answer_boxes('{{node.read.answers}}', $nodes));
	pg_assert_same(array(), ws_flow_form_answer_boxes('{{node.old.answers}} {{node.read.reference_code}} {{node.loop.form_answer_1}} {{trigger.record_id}}', $nodes));
}

// A flow made before this one goes on as it was: a row without an answer is
// handed on untouched.
function test_workspace_flow_form_answers_put_untouched()
{
	$action = array('type' => 'row_add', 'table_id' => 5, 'cells' => '{"1":"x"}');

	pg_assert_same(array('ok' => true, 'error' => '', 'action' => $action), ws_flow_form_answers_put($action, array('cells' => '{"1":"{{trigger.record_id}}"}'), array(), array('nodes' => array())));
}

// The quick setup: a start narrowed to one form reads that form's answers.
function test_workspace_flow_form_answers_quick()
{
	$catalogue = ws_flow_quick_catalogue(array('me' => 5, 'events' => array('form.submitted' => array('label' => 'A form is submitted', 'when' => 'When a form is submitted', 'record' => 'form'))));
	$make = function ($config) use ($catalogue) {
		$made = ws_flow_quick_graph($catalogue, array('start' => 'event:form.submitted', 'config' => $config,
			'steps' => array(array('kind' => 'notify', 'config' => array('user_ids' => array(5), 'text' => '{{node.read.form_answer_11}}')))));

		return array_column($made['graph']['nodes'], null, 'id');
	};

	pg_assert_same(7, $make(array('page_id' => 7))['read']['config']['page_id']);
	pg_assert_same(7, $make(array('page_id' => 7))['start']['config']['page_id']);
	pg_assert_same(0, $make(array())['read']['config']['page_id']);
}

// Read from the source: the picked form is asked with the owner's rights at
// publish and at each run, and a run puts the answers in after the fill, so
// a visitor's braces are never read as a value.
function test_workspace_flow_form_answers_source()
{
	pg_assert_contains('ws_flow_form_answer_forms($viewer, $page_id)', pg_test_function_source('ws_step_record_get_check'));
	pg_assert_contains('pg_page_person_edit_access(', pg_test_function_source('ws_flow_form_answer_forms'));

	$run = pg_test_function_source('ws_step_run');

	pg_assert_true(strpos($run, 'ws_step_fill_action(') < strpos($run, 'ws_flow_form_answers_put('));
	pg_assert_contains('ws_flow_form_answers_put(', pg_test_function_source('ws_flow_box_try'));
}

function test_workspace_flow_form_answers_text_has_the_choices()
{
	$fields = ws_flow_form_answer_fields_pick(array(
		array('id' => 1, 'name' => 'email', 'label' => 'E-mail:', 'type' => 'email address'),
		array('id' => 2, 'name' => 'topic', 'label' => 'Topic', 'type' => 'pick list', 'multiple' => 0),
		array('id' => 3, 'name' => 'days', 'label' => 'Days', 'type' => 'check box'),
		array('id' => 4, 'name' => 'visit', 'label' => 'Visit', 'type' => 'date'),
		array('id' => 5, 'name' => 'photo', 'label' => 'Photo', 'type' => 'file upload'),
		array('id' => 6, 'name' => 'message', 'label' => 'Message', 'type' => 'text area'),
	));
	$answers = ws_flow_form_answers_named($fields, array(1 => array('a@example.test'), 2 => array('Şikâyet'), 3 => array('Mon', 'Tue'), 4 => array('2027-01-15'), 5 => array('x')));

	pg_assert_same(array('email' => 'a@example.test', 'topic' => 'Şikâyet', 'days' => 'Mon, Tue', 'visit' => '2027-01-15', 'message' => ''), $answers,
		'the one text of all answers names the choices and dates as well as the typed ones');
	pg_assert_contains('ws_flow_form_answers_named(', pg_test_function_source('ws_step_record_get_do'), 'the box reads the submission through it');
}

// The text typed beside "Other", and an option renamed since, are one item
// of a list column.
function test_workspace_flow_form_answers_other_is_one_item()
{
	pg_assert_same(array('Tea', 'Other: milk, warm'), ws_flow_form_answer_items('Tea, Other: milk, warm', array('Tea'), array('Other')));
	pg_assert_same(array('Other: milk, warm', 'Tea, black'), ws_flow_form_answer_items('Other: milk, warm, Tea, black', array('Tea, black'), array('Other')));

	$rows = workspace_flow_form_answers_test_rows();
	$rows[5]['rules'] = json_encode(array('other' => array('label' => 'Something else', 'earlier' => array('Other')), 'earlier' => array(array('is' => 'Black tea', 'was' => array('Tea, black')))));
	$fields = ws_flow_form_answer_fields_pick($rows);

	pg_assert_same(array('Something else', 'Other'), $fields[16]['other']);
	pg_assert_same(array(), $fields[11]['other']);

	$column = array('type' => 'list', 'options' => array());

	pg_assert_same(array('Tea, black', 'Other: milk, warm'), ws_flow_form_answer_cell($column, $fields[16], 'Tea, black, Other: milk, warm', array_merge(array('Black tea'), $fields[16]['earlier'])));
}

// Words given before a text box became a date or a time are not cut to a
// date's length.
function test_workspace_flow_form_answers_older_than_the_type()
{
	$text = function ($type, $value) {
		return ws_flow_form_answer_text(array('type' => $type, 'html' => false), array($value));
	};

	pg_assert_same('as soon as possible', $text('date', 'as soon as possible'));
	pg_assert_same('2026-10-29 or later', $text('date', '2026-10-29 or later'));
	pg_assert_same('the first week of November', $text('date and time', 'the first week of November'));
	pg_assert_same('5:05 PM', $text('time', '5:05 PM'));
	pg_assert_same('2026-10-29', $text('date', '2026-10-29 14:30:00'), 'once a date and time');
	pg_assert_same('09:05', $text('time', '09:05:00'));
}
