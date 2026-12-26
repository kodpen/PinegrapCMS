<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Creating forms and fields" area of the assistant box
 * (includes/workspace/assist_form_new.php): the check of the fields a job
 * proposes for a new form.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_form_new.php');

function test_workspace_flow_assist_form_new_fields_kept()
{
	$fields = ws_assist_fn_fields(array(
		array('label' => 'Full name', 'type' => 'text box', 'required' => true),
		array('label' => 'Session', 'type' => 'radio button', 'required' => 'yes', 'choices' => array('Morning', ' Afternoon ', 'Morning')),
		array('label' => 'Note', 'type' => 'text area'),
	));

	pg_assert_true(is_array($fields));
	pg_assert_same(3, count($fields));
	pg_assert_same(array('label' => 'Full name', 'name' => 'Full name', 'type' => 'text box', 'required' => true, 'choices' => array()), $fields[0]);
	pg_assert_same(array('Morning', 'Afternoon'), $fields[1]['choices']);
	pg_assert_same(true, $fields[1]['required']);
	pg_assert_same(false, $fields[2]['required']);
}

function test_workspace_flow_assist_form_new_fields_refused()
{
	pg_assert_same('fields: give at least one field.', ws_assist_fn_fields(array()));
	pg_assert_same('fields: give at least one field.', ws_assist_fn_fields('Name'));
	pg_assert_same('fields[1]: "colour wheel" is not a field type. Use one of: ' . implode(', ', ws_assist_fn_types()) . '.',
		ws_assist_fn_fields(array(array('label' => 'Name', 'type' => 'text box'), array('label' => 'Colour', 'type' => 'colour wheel'))));
	pg_assert_same('fields[0]: give the field a label.', ws_assist_fn_fields(array(array('label' => '  ', 'type' => 'text box'))));
	pg_assert_same('fields[0]: a label is at most 255 characters.', ws_assist_fn_fields(array(array('label' => str_repeat('a', 256), 'type' => 'text box'))));

	$many = array_fill(0, WS_ASSIST_FN_FIELDS_MAX + 1, array('label' => 'x', 'type' => 'text box'));
	pg_assert_same('fields: at most ' . WS_ASSIST_FN_FIELDS_MAX . ' fields in one form.', ws_assist_fn_fields($many));
}

function test_workspace_flow_assist_form_new_fields_names()
{
	// Two labels that make one name are refused, as the form editor keeps
	// a field name unique within its form.
	pg_assert_same('fields[1]: "e-mail" is the label of fields[0] already.',
		ws_assist_fn_fields(array(array('label' => 'E-mail', 'type' => 'email address'), array('label' => 'e-mail', 'type' => 'text box'))));

	// Characters a field name cannot hold are left out of the name only.
	$fields = ws_assist_fn_fields(array(array('label' => 'Size [cm]', 'type' => 'text box')));
	pg_assert_same('Size cm', $fields[0]['name']);
	pg_assert_same('Size [cm]', $fields[0]['label']);

	// Markup is refused, in a label and in a choice.
	pg_assert_same('fields[0]: a label cannot hold < or >.', ws_assist_fn_fields(array(array('label' => 'Size <cm>', 'type' => 'text box'))));
	pg_assert_same('fields[0]: a choice cannot hold < or >.', ws_assist_fn_fields(array(array('label' => 'Size', 'type' => 'pick list', 'choices' => array('<b>S</b>')))));
}

function test_workspace_flow_assist_form_new_fields_choices()
{
	pg_assert_same('fields[0]: a "pick list" field needs its choices.',
		ws_assist_fn_fields(array(array('label' => 'Day', 'type' => 'pick list'))));
	pg_assert_same('fields[0]: a "text box" field takes no choices.',
		ws_assist_fn_fields(array(array('label' => 'Day', 'type' => 'text box', 'choices' => array('Mon')))));
	pg_assert_same('fields[0]: at most ' . WS_ASSIST_FN_CHOICES_MAX . ' choices.',
		ws_assist_fn_fields(array(array('label' => 'Day', 'type' => 'check box', 'choices' => range(1, WS_ASSIST_FN_CHOICES_MAX + 1)))));
	// A check box of several choices is never required; one alone may be.
	$fields = ws_assist_fn_fields(array(
		array('label' => 'Days', 'type' => 'check box', 'required' => true, 'choices' => array('Mon', 'Tue')),
		array('label' => 'I agree', 'type' => 'check box', 'required' => true, 'choices' => array('Yes')),
	));
	pg_assert_same(false, $fields[0]['required']);
	pg_assert_same(true, $fields[1]['required']);

	pg_assert_same('fields[0]: a choice is at most 255 characters.',
		ws_assist_fn_fields(array(array('label' => 'Day', 'type' => 'check box', 'choices' => array(str_repeat('b', 256))))));
}

function test_workspace_flow_assist_form_new_types()
{
	// The types the form editor offers, without the information block, which
	// asks nothing; the upload's folder is chosen on the field's screen.
	// The number box is a text box drawn for a number.
	pg_assert_same(array_values(array_diff(pg_cf_field_types(), array('information', 'file upload'))), array_values(array_diff(ws_assist_fn_types(), array('number box'))));
	pg_assert_true(in_array('number box', ws_assist_fn_types(), true));

	foreach (ws_assist_fn_types() as $type) {
		pg_assert_true(($type === 'signature') || (ws_assist_fn_type_label($type) !== $type), 'the drawer has a word for ' . $type);
	}
}

// Made, saved and read back a number box is the one proposed, or its undo
// would find another form than it made.
function test_workspace_flow_assist_form_new_number_box()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/layout_convert.php');
	$fields = ws_assist_fn_fields(array(
		array('label' => 'Guests', 'type' => 'number box', 'required' => true),
		array('label' => 'Phone', 'type' => 'text box'),
	));
	pg_assert_same('number box', $fields[0]['type']);
	pg_assert_contains('takes no choices', ws_assist_fn_fields(array(array('label' => 'Guests', 'type' => 'number box', 'choices' => array('1')))));

	$tree = ws_assist_fn_tree($fields, 'Send');
	pg_assert_contains('{"name":"type","value":"number"}', json_encode($tree));
	$rows = array_values(_pg_cf_controls($tree, 0));
	pg_assert_same(array('text box', 'text box'), array_column($rows, 'type'));
	pg_assert_same(array('number', 'text box'), array(pg_cf_field_kind($rows[0])['is'], pg_cf_field_kind($rows[1])['is']));

	foreach ($rows as $i => $row) {
		$rows[$i]['rules'] = (string) pg_cf_rules_json($row['rules'], $row['type']);
	}

	pg_assert_same($fields, ws_assist_fn_read_fields($rows));
}

function workspace_flow_assist_form_new_test_fields()
{
	return ws_assist_fn_fields(array(
		array('label' => 'Full name', 'type' => 'text box', 'required' => true),
		array('label' => 'E-mail', 'type' => 'email address', 'required' => true),
		array('label' => 'People', 'type' => 'text box'),
		array('label' => 'Session', 'type' => 'radio button', 'required' => true, 'choices' => array('Morning', 'Afternoon')),
		array('label' => 'Day', 'type' => 'pick list', 'choices' => array('Mon', 'Tue')),
		array('label' => 'Note', 'type' => 'text area'),
		array('label' => 'Starts', 'type' => 'date and time'),
	));
}

function test_workspace_flow_assist_form_new_tree_reads_back()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/layout_convert.php');
	$fields = workspace_flow_assist_form_new_test_fields();
	$tree = ws_assist_fn_tree($fields, 'Send');

	pg_assert_same('root', $tree['type']);

	// The form's own reader finds every field as the form editor saves it.
	$read = array_values(_pg_cf_controls($tree, 0));
	pg_assert_same(count($fields), count($read));

	foreach ($fields as $n => $field) {
		pg_assert_same($field['name'], $read[$n]['name']);
		pg_assert_same($field['label'], $read[$n]['label']);
		pg_assert_same($field['type'], $read[$n]['type']);
		pg_assert_same($field['required'], !empty($read[$n]['required']));
		pg_assert_same($field['choices'], array_map(function ($option) {
			return (string) $option['label'];
		}, (array) ($read[$n]['options'] ?? array())));
	}

	// A submit button closes it, with the words given.
	pg_assert_true(strpos(json_encode($tree), '"Send"') !== false);
	pg_assert_true(strpos(json_encode($tree), '"submit"') !== false);
}

function test_workspace_flow_assist_form_new_read_fields()
{
	$rows = array(
		array('name' => 'Full name', 'label' => 'Full name', 'type' => 'text box', 'required' => true, 'options' => array()),
		array('name' => 'Session', 'label' => 'Session', 'type' => 'radio button', 'required' => false,
			'options' => array(array('label' => 'Morning', 'value' => 'Morning'), array('label' => '', 'value' => 'Afternoon'))),
		array('name' => 'Intro', 'label' => 'Intro', 'type' => 'information', 'required' => false, 'options' => array()),
	);

	// As a proposal holds them; a block that asks nothing is left out.
	pg_assert_same(array(
		array('label' => 'Full name', 'name' => 'Full name', 'type' => 'text box', 'required' => true, 'choices' => array()),
		array('label' => 'Session', 'name' => 'Session', 'type' => 'radio button', 'required' => false, 'choices' => array('Morning', 'Afternoon')),
	), ws_assist_fn_read_fields($rows));
}

function test_workspace_flow_assist_form_new_address()
{
	pg_assert_same('bahar-atolyesi-kayit-formu', ws_assist_fn_address('Bahar atölyesi kayıt formu'));
	pg_assert_same('form', ws_assist_fn_address('!!!'));
	// Cut at 60 characters, never on a hyphen.
	pg_assert_same(rtrim(substr(str_repeat('ab-', 20), 0, 60), '-'), ws_assist_fn_address(str_repeat('ab ', 40)));
}

function test_workspace_flow_assist_form_new_kind()
{
	$kind = ws_assist_fn_kinds()['form_new'];

	// A page holding the form; a delete only takes back what was made.
	pg_assert_same('page', $kind['tag']);
	pg_assert_same(array('create', 'delete'), $kind['actions']);
	pg_assert_same(array('name', 'fields', 'message', 'notify_email'), array_keys($kind['fields']));
	pg_assert_same('form_fields', $kind['fields']['fields'][0]);
	pg_assert_true(!empty($kind['create_reversible']));

	// Its area is ready, creating only.
	$area = ws_assist_area_rows()['form_new'];
	pg_assert_true($area['ready']);
	pg_assert_same(array('form_new' => array('create')), $area['kinds']);

	// Every field is kept on the record, so undo can lay it against the form.
	foreach ($kind['fields'] as $field) {
		pg_assert_true($field[3] !== '');
	}
}

function test_workspace_flow_assist_form_new_value()
{
	$field = ws_assist_fn_kinds()['form_new']['fields']['fields'];
	$list = array(array('label' => 'Name', 'type' => 'text box', 'required' => true));
	$kept = ws_assist_fn_fields($list);

	pg_assert_same($kept, ws_assist_fn_value($field, $list));
	pg_assert_same($kept, ws_assist_fn_value($field, json_encode($list)));
	pg_assert_same(null, ws_assist_fn_value($field, array(array('label' => '', 'type' => 'text box'))));
	pg_assert_same(null, ws_assist_fn_value($field, 'Name'));
}

function test_workspace_flow_assist_form_new_on_submit()
{
	pg_assert_same('the record goes into the form “Spring workshop”; no e-mail is sent.',
		ws_assist_fn_on_submit('Spring workshop', '', ''));
	pg_assert_same('the record goes into the form “Spring workshop”; an e-mail goes to team@example.com; the visitor reads “Thank you, see you there.”',
		ws_assist_fn_on_submit('Spring workshop', 'team@example.com', 'Thank you, see you there.'));
}

function test_workspace_flow_assist_form_new_tool_args()
{
	$args = ws_assist_fn_tool_args(array(
		'name'      => ' Spring  workshop ',
		'fields'    => array(array('label' => 'Name', 'type' => 'text box', 'required' => true)),
		'on_submit' => array('message' => 'Thanks.', 'notify_email' => 'team@example.com'),
		'reason'    => 'The event needs sign-ups.',
	));

	// One propose_change a field of the kind, in order, the reason on each.
	pg_assert_same(array('name', 'fields', 'message', 'notify_email'), array_column($args, 'field'));
	pg_assert_same('Spring workshop', $args[0]['value']);
	pg_assert_same('form_new', $args[1]['type']);
	pg_assert_same('create', $args[1]['action']);
	pg_assert_same(0, $args[1]['id']);
	pg_assert_same('The event needs sign-ups.', $args[3]['reason']);

	// The rule followed is logged once, with the first field.
	$ruled = ws_assist_fn_tool_args(array('name' => 'A', 'fields' => array(array('label' => 'Name', 'type' => 'date')), 'rule' => 'Sign-up forms'));
	pg_assert_same(array('Sign-up forms', ''), array_column($ruled, 'rule'));

	// What is left out is not proposed; what is wrong comes back named.
	pg_assert_same(array('name', 'fields'), array_column(ws_assist_fn_tool_args(array('name' => 'A', 'fields' => array(array('label' => 'Name', 'type' => 'date')))), 'field'));
	pg_assert_same(array('error' => 'name: give the form a name.'), ws_assist_fn_tool_args(array('name' => ' ', 'fields' => array())));
	pg_assert_same(array('error' => 'fields: give at least one field.'), ws_assist_fn_tool_args(array('name' => 'A')));
	pg_assert_same(array('error' => 'name: a form name is at most 100 characters.'), ws_assist_fn_tool_args(array('name' => str_repeat('a', 101), 'fields' => array())));
}

function test_workspace_flow_assist_form_new_delete_refusal()
{
	$record = array('__fn_page_form' => true, '__fn_records' => 0);

	// Taken back while nobody has sent it; a page holding no form never.
	pg_assert_same('', ws_assist_fn_delete_refusal($record));
	pg_assert_same('This form has records, so it is not deleted from here.', ws_assist_fn_delete_refusal(array('__fn_page_form' => true, '__fn_records' => 2)));
	pg_assert_same('This page holds no form of its own.', ws_assist_fn_delete_refusal(array('__fn_page_form' => false, '__fn_records' => 0)));
}

function workspace_flow_assist_form_new_test_data($over = array())
{
	return $over + array(
		'change_id' => 7, 'job_id' => 3, 'title' => 'A record', 'kind' => 'New form', 'action' => 'new', 'address' => '', 'edited' => '',
		'url' => '', 'icon' => 'bi-journal-text', 'place' => array('index' => 1, 'total' => 1, 'prev' => 0, 'next' => 0), 'tabs' => array(),
		'hidden' => false, 'reason' => 'The event asks for two sessions.', 'notes' => array(), 'open' => 'Open the page', 'looked' => array(),
		'rule' => '', 'status' => 'pending', 'warning' => '', 'approvals' => '', 'may_apply' => true, 'may_dismiss' => true,
		'may_edit' => true, 'may_correct' => false,
	);
}

function test_workspace_flow_assist_form_new_drawer()
{
	$change = array('record_id' => 0, 'status' => 'pending', 'fields' => json_encode(array(
		array('name' => 'name', 'from' => null, 'to' => 'Spring workshop'),
		array('name' => 'fields', 'from' => null, 'to' => workspace_flow_assist_form_new_test_fields()),
	)));
	$html = ws_assist_fn_diff_html(workspace_flow_assist_form_new_test_data(), $change, '');
	$all = implode('', $html);

	// The head: the form's name, what it is, the pill.
	pg_assert_true(strpos($html['head'], 'Spring workshop') !== false);
	pg_assert_true(strpos($html['head'], 'New form · 7 fields · not made yet') !== false);
	pg_assert_true(strpos($html['head'], '>New</span>') !== false);

	// A row a field, its choices under its label, a mark when required.
	pg_assert_same(7, substr_count($html['body'], '<tr class="ws-fn-row">'));
	pg_assert_true(strpos($html['body'], 'Morning · Afternoon') !== false);
	pg_assert_same(3, substr_count($html['body'], 'bi-check2'));

	// The notes and the foot.
	pg_assert_true(strpos($all, 'Why:') !== false);
	pg_assert_true(strpos($all, 'On submit:') !== false);
	pg_assert_true(strpos($html['foot'], 'Approve and make') !== false);
	pg_assert_true(strpos($html['foot'], 'data-ws-diff="edit"') !== false);
	pg_assert_true(strpos($html['foot'], 'data-ws-diff="dismiss"') !== false);

	// The name is typed again in place; a field not proposed has no box.
	pg_assert_true(strpos($all, 'data-field="name"') !== false);
	pg_assert_true(strpos($all, 'data-field="message"') === false);

	// Nothing made yet: no link to a page.
	pg_assert_true(strpos($html['foot'], 'data-ws-diff="open"') === false);
}

function test_workspace_flow_assist_form_new_drawer_made()
{
	$change = array('record_id' => 41, 'status' => 'applied', 'fields' => json_encode(array(
		array('name' => 'name', 'from' => null, 'to' => 'Spring workshop'),
		array('name' => 'fields', 'from' => null, 'to' => array_slice(workspace_flow_assist_form_new_test_fields(), 0, 1)),
		array('name' => 'notify_email', 'from' => null, 'to' => 'team@example.com'),
	)));
	$html = ws_assist_fn_diff_html(workspace_flow_assist_form_new_test_data(array('may_apply' => false, 'may_dismiss' => false, 'may_edit' => false, 'status' => 'applied')), $change, 'edit_system_style.php?id=2&page=41');

	pg_assert_true(strpos($html['head'], 'New form · 1 field · made as a draft') !== false);
	pg_assert_true(strpos($html['foot'], 'Approve and make') === false);
	pg_assert_true(strpos($html['foot'], 'href="edit_system_style.php?id=2&amp;page=41"') !== false);
	pg_assert_true(strpos($html['foot'], 'Open the page') !== false);
	pg_assert_true(strpos($html['body'], 'an e-mail goes to team@example.com') !== false);
}

function test_workspace_flow_assist_form_new_message_no_markup()
{
	// The message is shown on the site as markup, so the assistant's words
	// may not carry any: refused from the tool and from the check.
	pg_assert_same(array('error' => 'on_submit.message: the message cannot hold < or >.'), ws_assist_fn_tool_args(array(
		'name' => 'A', 'fields' => array(array('label' => 'Name', 'type' => 'text box')),
		'on_submit' => array('message' => 'Thanks <img src=x onerror=alert(1)>'),
	)));
	pg_assert_same('The message after sending cannot hold < or >.', ws_assist_fn_check('create', null, array(
		'name' => '', 'fields' => array(1), 'message' => '<script>alert(1)</script>',
	)));
}

function test_workspace_flow_assist_form_new_show_one_field()
{
	pg_assert_same('1 field: Name', ws_assist_fn_show(array(array('label' => 'Name'))));
	pg_assert_same('2 fields: Name, Day', ws_assist_fn_show(array(array('label' => 'Name'), array('label' => 'Day'))));
}

function test_workspace_flow_assist_form_new_drawer_undone()
{
	// Undone, the page is in the Recycle Bin: the drawer says so and
	// offers no link to it.
	$change = array('record_id' => 41, 'status' => 'undone', 'fields' => json_encode(array(
		array('name' => 'name', 'from' => null, 'to' => 'Spring workshop'),
		array('name' => 'fields', 'from' => null, 'to' => array_slice(workspace_flow_assist_form_new_test_fields(), 0, 1)),
	)));
	$html = ws_assist_fn_diff_html(workspace_flow_assist_form_new_test_data(array('may_apply' => false, 'may_dismiss' => false, 'may_edit' => false, 'status' => 'undone')), $change, 'edit_system_style.php?id=2&page=41');

	pg_assert_true(strpos($html['head'], 'New form · 1 field · Undone') !== false);
	pg_assert_true(strpos($html['head'], 'made as a draft') === false);
	pg_assert_true(strpos($html['foot'], 'data-ws-diff="open"') === false);
}
