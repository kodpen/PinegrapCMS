<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the filling of the open form by an assistant
 * (includes/workspace/ai_screen_fill.php, assets/js/pg_assistant_fill.js):
 * which fields of a look the server lets through, the values' shapes, the
 * screens nothing is filled on, the answer's part and the column's report,
 * and the parts of the writer that need no page.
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

function assistant_screen_fill_test_look($change = array())
{
	return json_encode($change + array('look' => 'abcdef12-1', 'screen' => 'edit_contact.php', 'title' => 'Edit Contact', 'fields' => array(
		array('key' => 'first_name', 'label' => 'First Name', 'type' => 'text'),
		array('key' => 'price', 'label' => 'Price', 'type' => 'money'),
		array('key' => 'country', 'label' => 'Country', 'type' => 'select', 'choices' => array(array('TR', 'Turkey'), array('DE', 'Germany')), 'more' => 0),
		array('key' => 'tags', 'label' => 'Tags', 'type' => 'chips'),
		array('key' => 'about', 'label' => 'About', 'type' => 'rich'),
		array('key' => 'affiliate_approved', 'label' => 'E-mail', 'type' => 'checkbox'),
		array('key' => 'groups[]', 'label' => 'Groups', 'type' => 'multi', 'choices' => array(array('1', 'A'), array('2', 'B'))),
		array('key' => 'photo', 'label' => 'Photo', 'type' => 'file'),
		array('key' => 'pass', 'label' => 'Password', 'type' => 'password'),
	)));
}

// A file, a password and a field of no known type are never in the look.
function test_assistant_screen_fill_look_is_cleaned()
{
	$look = ws_ai_fill_look_clean(assistant_screen_fill_test_look());

	pg_assert_same(array('first_name', 'price', 'country', 'tags', 'about', 'affiliate_approved', 'groups[]'), array_keys($look['fields']));
	pg_assert_same('edit_contact.php', $look['screen']);
	pg_assert_same(null, ws_ai_fill_look_clean('no json'));
	pg_assert_same(null, ws_ai_fill_look_clean(array('fields' => array())));
	pg_assert_same(null, ws_ai_fill_look_clean(assistant_screen_fill_test_look(array('look' => '../x'))));
	pg_assert_same(null, ws_ai_fill_look_clean(assistant_screen_fill_test_look(array('screen' => ''))), 'a screen without a name');
	pg_assert_same(null, ws_ai_fill_look_clean(assistant_screen_fill_test_look(array('fields' => array(array('key' => 'a b', 'type' => 'text'), array('key' => array(), 'type' => 'text'))))), 'no key');

	$many = array();
	for ($i = 0; $i < 70; $i++) {
		$many[] = array((string) $i, 'Choice ' . $i);
	}
	$look = ws_ai_fill_look_clean(assistant_screen_fill_test_look(array('fields' => array(array('key' => 'x', 'label' => "A\nB", 'type' => 'select', 'choices' => $many, 'more' => 5)))));
	pg_assert_same(50, count($look['fields']['x']['choices']));
	pg_assert_same(25, $look['fields']['x']['more']);
	pg_assert_same('A B', $look['fields']['x']['label'], 'one line');
}

// Nothing is filled where a user, a right, a key, a sign-in, the firewall or
// a payment account is set.
function test_assistant_screen_fill_security_screens()
{
	foreach (array('add_user.php', 'edit_user.php', 'import_users.php', 'api_settings.php', 'connected_apps.php', 'connections.php', 'mfa.php', 'change_password.php', 'view_waf_log.php', 'marketplace_settings.php', 'smtp_settings.php', 'backups.php', 'software_update.php', 'settings_security.php', 'settings_firewall.php', 'settings_api.php', 'settings_commerce.php', 'settings_mail_sending.php', 'settings_workspace_assistants.php', 'settings_something_new.php', 'settings_.php', 'edit_role.php', 'user_permissions.php', '', '../edit_contact.php') as $screen) {
		pg_assert_true(ws_ai_fill_screen_closed($screen), $screen . ' is closed');
		pg_assert_same(null, ws_ai_fill_look_clean(assistant_screen_fill_test_look(array('screen' => $screen))), $screen);
	}
	foreach (array('edit_contact.php', 'add_product.php', 'edit_page.php', 'edit_key_code.php', 'add_calendar_event.php', 'settings_seo.php', 'settings_appearance.php', 'edit_application_program.php') as $screen) {
		pg_assert_false(ws_ai_fill_screen_closed($screen), $screen . ' is open');
	}
	foreach (array_merge(ws_ai_fill_screens_closed(), array_map(function ($key) { return 'settings_' . $key . '.php'; }, ws_ai_fill_settings_open())) as $screen) {
		pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/' . $screen), $screen . ' is a screen');
	}

	// A closed category open in the Site Settings window over an open screen.
	$look = ws_ai_fill_look_clean(assistant_screen_fill_test_look(array('fields' => array(
		array('key' => 'a', 'type' => 'text', 'screen' => 'settings_firewall.php'),
		array('key' => 'b', 'type' => 'text', 'screen' => 'settings_seo.php'),
		array('key' => 'c', 'type' => 'text', 'screen' => array()),
	))));
	pg_assert_same(array('b'), array_keys($look['fields']));
}

function test_assistant_screen_fill_check()
{
	$look = ws_ai_fill_look_clean(assistant_screen_fill_test_look());
	$got = ws_ai_fill_check($look, array(
		array('key' => 'first_name', 'value' => " Ada\n Lovelace "),
		array('key' => 'photo', 'value' => 'x.png'),
		array('key' => 'token', 'value' => 'x'),
		array('key' => 'tags', 'value' => '["red", "blue", "red"]'),
		array('key' => 'groups[]', 'value' => 'A, 2'),
		array('key' => 'affiliate_approved', 'value' => true),
		array('key' => 'country', 'value' => 'france'),
		array('key' => 'about', 'value' => '<p onclick="x()">Hi<script>alert(1)</script></p>'),
	));

	pg_assert_same('', $got['error']);
	pg_assert_same('Ada Lovelace', $got['fields']['first_name']);
	pg_assert_same(array('red', 'blue'), $got['fields']['tags']);
	pg_assert_same(array('A', '2'), $got['fields']['groups[]']);
	pg_assert_same('on', $got['fields']['affiliate_approved']);
	pg_assert_same('<p>Hi</p>', $got['fields']['about'], 'rich text is cleaned');
	pg_assert_same(array('photo', 'token'), array_keys($got['refused']));
	pg_assert_same(array('country'), array_keys($got['unsure']));

	pg_assert_same(array('price' => '12.5'), ws_ai_fill_check($look, '{"price": 12.5}')['fields'], 'a map as text');
	pg_assert_true(ws_ai_fill_check($look, array(array('key' => 'nope', 'value' => 1)))['error'] !== '');
	pg_assert_true(ws_ai_fill_check($look, 'junk')['error'] !== '');
	pg_assert_true(ws_ai_fill_check(null, array(array('key' => 'price', 'value' => 1)))['error'] !== '');
	pg_assert_false(ws_ai_fill_value('checkbox', 'maybe')['ok']);
	pg_assert_false(ws_ai_fill_value('text', array('a' => array()))['ok']);
	pg_assert_same("a\nb", ws_ai_fill_value('textarea', "a\r\nb")['value']);
	pg_assert_same('<p>One &amp; two</p><p>Three</p>', ws_ai_fill_value('rich', "One & two\n\nThree")['value']);
	pg_assert_same(array(), ws_ai_fill_value('chips', '')['value']);
}

// A later call goes over an earlier one; another loading of the page starts
// anew.
function test_assistant_screen_fill_merge()
{
	$look = ws_ai_fill_look_clean(assistant_screen_fill_test_look());
	$fill = ws_ai_fill_merge(null, $look, array('first_name' => 'Ada', 'price' => '1'));
	$fill = ws_ai_fill_merge($fill, array('look' => 'abcdef12-2') + $look, array('price' => '2'));
	pg_assert_same('abcdef12-2', $fill['look']);
	pg_assert_same(array('Ada', '2'), array_column($fill['fields'], 'value'));

	$fill = ws_ai_fill_merge($fill, array('look' => 'zzzzzz99-1') + $look, array('price' => '3'));
	pg_assert_same(array('3'), array_column($fill['fields'], 'value'));
	pg_assert_same(null, ws_ai_fill_merge(null, $look, array('first_name' => str_repeat('a', 300000))));
}

function test_assistant_screen_fill_line_and_report()
{
	$look = ws_ai_fill_look_clean(assistant_screen_fill_test_look());
	$fill = ws_ai_fill_merge(null, $look, array('first_name' => 'Ada', 'price' => '1'));

	pg_assert_same(null, ws_ai_fill_line(7, array('lines' => array())));
	$line = ws_ai_fill_line(7, array('screen_fill' => $fill));
	pg_assert_same(2, count($line['fields']));
	pg_assert_same(null, $line['result']);
	pg_assert_true(in_array('edit_user.php', $line['closed']['screens'], true));

	$report = ws_ai_fill_report_clean($fill, json_encode(array('state' => 'done', 'rows' => array(
		array('key' => 'first_name', 'label' => 'Forged', 'from' => 'Eda', 'to' => 'Ada'),
		array('key' => 'other', 'from' => '', 'to' => 'x'),
	), 'left' => array(array('key' => 'price', 'why' => '<b>')))));
	pg_assert_same(array(array('key' => 'first_name', 'label' => 'First Name', 'from' => 'Eda', 'to' => 'Ada')), $report['rows'], 'its own fields under their own labels');
	pg_assert_same('failed', $report['left'][0]['why']);
	pg_assert_same(null, ws_ai_fill_report_clean($fill, '{"state":"other"}'));
	pg_assert_same(null, ws_ai_fill_report_clean($fill, array()));

	$line = ws_ai_fill_line(7, array('screen_fill' => $fill, 'screen_filled' => $report));
	pg_assert_same(array(), $line['fields'], 'written once: no values any more');
	pg_assert_same('done', $line['result']['state']);
}

function test_assistant_screen_fill_told()
{
	$look = ws_ai_fill_look_clean(assistant_screen_fill_test_look());
	$text = ws_ai_fill_look_text($look);
	pg_assert_contains('first_name | text | First Name', $text);
	pg_assert_contains('country | select | Country | choices: "TR" = Turkey; "DE" = Germany', $text);

	$fields = array();
	for ($i = 0; $i < 300; $i++) {
		$fields[] = array('key' => 'field_' . $i, 'label' => str_repeat('Label ', 15), 'type' => 'text');
	}
	$text = ws_ai_fill_look_text(ws_ai_fill_look_clean(assistant_screen_fill_test_look(array('fields' => $fields))));
	pg_assert_true(mb_strlen($text) <= WS_AI_FILL_TOLD);
	pg_assert_true((bool) preg_match('/\n\d+ more fields$/', $text));
}

function test_assistant_screen_fill_is_wired()
{
	pg_assert_true(in_array('fill_screen', ws_ai_screen_tool_names(), true));
	pg_assert_contains('ws_ai_fill_tool($tool)', pg_test_function_source('ws_ai_screen_tools'));
	pg_assert_contains("ws_ai_fill_look_keep(\$ask['request']", pg_test_function_source('ws_ai_screen_sync'));
	pg_assert_contains('$claude ? ws_claude_fill_told($row) : ws_ai_fill_told($row)', pg_test_function_source('ws_ai_screen_told'));
	pg_assert_contains('ws_ai_screen_offered($row, $asker)', pg_test_function_source('ws_ai_fill_tool_run'));
	pg_assert_contains('ws_ai_fill_tool_run($row, $asker, (array) $args, $state)', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php'));
	pg_assert_contains('assets/js/pg_assistant_fill.js', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/asset_lists/js/pg_assistant.txt'));

	// The writer presses nothing and sends nothing.
	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_fill.js');
	pg_assert_true(strpos($script, '.submit(') === false);
	pg_assert_true(strpos($script, 'requestSubmit(') === false);
}

// The writer's parts under Node.
function test_assistant_screen_fill_values_under_node()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgfill');
	file_put_contents($file, 'global.window = {}; global.document = {documentElement: {lang: "tr"}};'
		. 'require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_fill.js') . ');'
		. 'var T = window.pgAssistantFill.told, list = [{value: "1", text: "İstanbul"}, {value: "2", text: "Ankara", off: true}, {value: "3", text: "Aynı"}, {value: "4", text: "Aynı"}];'
		. 'var closed = {screens: ["edit_user.php"], settings: ["seo"]};'
		. 'console.log(JSON.stringify({'
		. 'byValue: T.choice(list, "1").value, byText: T.choice(list, "istanbul").value, off: T.choice(list, "2"), two: T.choice(list, "aynı"), none: T.choice(list, "x"), empty: T.choice(list, ""),'
		. 'money: [T.money("1234.56", ",", 2), T.money("1.234,56", ",", 2), T.money("1,234.56", ".", 2), T.money("1.234", ",", 2), T.money("abc", ".", 2), T.money("", ",", 2), T.money("50", ",", 2)],'
		. 'number: [T.number("1.234,56", ","), T.number("1,234.56", "."), T.number("", ",")],'
		. 'iso: [T.iso("2026-02-29", "date"), T.iso("2026-12-24", "date"), T.iso("24/12/2026", "date"), T.iso("2026-12-24T9:05", "datetime"), T.iso("2026-12-24", "datetime"), T.iso("25:00", "time"), T.iso("9:05", "time"), T.iso("2026-12-24 10:00", "date")],'
		. 'closed: ["edit_user.php", "settings_firewall.php", "settings_seo.php", "edit_contact.php", ""].map(function (one) { return T.closed(one, closed); })'
		. '}));');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	$got = json_decode(implode("\n", $out), true);

	pg_assert_same(0, $code, implode("\n", $out));
	pg_assert_same(array('1', '1', null, null, null, null), array($got['byValue'], $got['byText'], $got['off'], $got['two'], $got['none'], $got['empty']));
	pg_assert_same(array('1234,56', '1234,56', '1234.56', null, null, '', '50'), $got['money'], 'a value that could be a thousand or one and a bit is refused');
	pg_assert_same(array(1234.56, 1234.56, null), $got['number']);
	pg_assert_same(array(null, '2026-12-24', null, '2026-12-24 09:05', '2026-12-24 00:00', null, '09:05', null), $got['iso']);
	pg_assert_same(array(true, true, false, false, true), $got['closed']);
}

// A box a person makes a statement with is neither ticked nor cleared; a
// box of several choices and the panel's own switches are filled as before.
function test_assistant_screen_fill_leaves_a_statement_to_the_person()
{
	$box = function ($key, $label) { return array('key' => $key, 'label' => $label, 'type' => 'checkbox'); };
	$look = function ($screen, $fields) {
		return ws_ai_fill_look_clean(json_encode(array('look' => 'abcdef-1', 'screen' => $screen, 'title' => 'T', 'fields' => $fields)));
	};
	$record = $look('edit_submitted_form.php', array($box('12[]=yes', 'I wrote this article myself'), $box('13[]=vegan', 'Vegan'), $box('14', 'Alone'), $box('complete', 'Complete'), array('key' => '15', 'label' => 'Title', 'type' => 'text')));

	pg_assert_same(array('12[]=yes' => 12, '13[]=vegan' => 13, '14' => 14), ws_ai_fill_form_fields($record));
	pg_assert_same(array('answer_9[]=1' => 9), ws_ai_fill_form_fields($look('edit_order_answers.php', array($box('answer_9[]=1', 'I agree')))));
	pg_assert_same(array(), ws_ai_fill_form_fields($look('edit_page.php', array($box('12[]=yes', 'x')))), 'another screen\'s numbers are no form fields');

	$got = ws_ai_fill_check(ws_ai_fill_statements_mark($record, array(12, 14)), array(
		array('key' => '12[]=yes', 'value' => true), array('key' => '14', 'value' => false), array('key' => '13[]=vegan', 'value' => true),
		array('key' => 'complete', 'value' => true), array('key' => '15', 'value' => 'New')));

	pg_assert_same(array('13[]=vegan', 'complete', 15), array_keys($got['fields']));
	pg_assert_same(array('12[]=yes', 14), array_keys($got['refused']));
	pg_assert_contains('I wrote this article myself', $got['refused']['12[]=yes']);
	pg_assert_same('', $got['error']);
	pg_assert_contains('only the person ticks', ws_ai_fill_check(ws_ai_fill_statements_mark($record, array(12)), array(array('key' => '12[]=yes', 'value' => true)))['error'], 'alone, nothing is written');
}

// A contact's opt-in takes a no, never a yes, by value or by label.
function test_assistant_screen_fill_records_no_agreement_to_marketing()
{
	$fills = function ($screen, $field, $value) {
		$look = ws_ai_fill_look_clean(json_encode(array('look' => 'abcdef-1', 'screen' => $screen, 'title' => 'T', 'fields' => array($field + array('key' => 'opt_in', 'label' => 'Opt-In Status')))));

		return ws_ai_fill_check($look, array(array('key' => $field['key'] ?? 'opt_in', 'value' => $value)))['error'] === '';
	};
	$switch = array('type' => 'checkbox');
	$three = array('type' => 'radio', 'choices' => array(array('', 'Not asked yet'), array('1', 'Has agreed'), array('0', 'Has refused')));

	foreach (array(true, 'on', '1') as $yes) {
		pg_assert_same(false, $fills('edit_contact.php', $switch, $yes));
	}

	pg_assert_same(true, $fills('edit_contact.php', $switch, false));

	foreach (array('1' => false, 'Has agreed' => false, 'has AGREED' => false, 'agreed' => false, '0' => true, 'Has refused' => true, 'not asked yet' => true, '' => true) as $value => $may) {
		pg_assert_same($may, $fills('add_contact.php', $three, (string) $value), 'said: ' . $value);
	}

	pg_assert_same(array(false, true), array($fills('edit_contact.php', $switch + array('key' => 'contact_group_opt_in_7'), true), $fills('edit_contact.php', $switch + array('key' => 'contact_group_opt_in_7'), false)), 'a mailing group\'s');
	pg_assert_same(true, $fills('edit_page.php', $switch, true), 'a field of that name on another screen');
}

// Putting a contact into a mailing group shows that group's own opt-in,
// switched on: the assistant is told to say so.
function test_assistant_screen_fill_says_what_a_mailing_group_brings()
{
	$look = ws_ai_fill_look_clean(json_encode(array('look' => 'abcdef-1', 'screen' => 'edit_contact.php', 'title' => 'T', 'fields' => array(
		array('key' => 'contact_group_7', 'label' => 'Newsletter', 'type' => 'checkbox'),
		array('key' => 'contact_group_opt_in_7', 'label' => 'Opted in', 'type' => 'checkbox'),
		array('key' => 'contact_group_8', 'label' => 'Suppliers', 'type' => 'checkbox')))));

	pg_assert_same(array('contact_group_7' => 7, 'contact_group_8' => 8), ws_ai_fill_groups($look));

	$look['fields']['contact_group_7']['mailing'] = true;
	$got = ws_ai_fill_check($look, array(array('key' => 'contact_group_7', 'value' => true), array('key' => 'contact_group_8', 'value' => true)));

	pg_assert_same(array('contact_group_7' => 'on', 'contact_group_8' => 'on'), $got['fields']);
	pg_assert_same(array('contact_group_7'), array_keys($got['unsure']));
	pg_assert_contains('theirs to leave on or turn off', $got['unsure']['contact_group_7']);
	pg_assert_same(array(), ws_ai_fill_check($look, array(array('key' => 'contact_group_7', 'value' => false)))['unsure']);
}
