<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the default value _pg_cf_controls() (includes/fn/custom_form.php)
 * reads from a form tree: the value of a text control, the text of a text
 * area, and the answer a single pick list marks selected - what an
 * office-use-only field stores for a visitor who never sees it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _test_cf_default_node($tag, $attrs, $children = array(), $props = array())
{
	$a = array();
	foreach ($attrs as $k => $v) $a[] = array('name' => $k, 'value' => $v);
	return array('type' => 'semantic', 'props' => array_merge(array('tag' => $tag, '_attrs' => $a), $props), 'children' => $children);
}

function _test_cf_default_option($value, $selected = false)
{
	$attrs = array('value' => $value);
	if ($selected) $attrs['selected'] = '';
	return _test_cf_default_node('option', $attrs, array(), array('text' => $value));
}

function _test_cf_default_fields($controls)
{
	return _pg_cf_controls(array('type' => 'semantic', 'props' => array('tag' => 'form'), 'children' => $controls));
}

// The selected answer of a single pick list is its default.
function test_custom_form_default_select_selected_option()
{
	$fields = _test_cf_default_fields(array(
		_test_cf_default_node('select', array('name' => 'status'), array(
			_test_cf_default_option('Requested', true),
			_test_cf_default_option('Confirmed'),
		), array('_cf' => array('office_use_only' => true))),
	));
	pg_assert_same('Requested', $fields['status']['default_value'], 'selected answer');
	pg_assert_true($fields['status']['office_use_only'], 'office use only kept');
	pg_assert_true($fields['status']['options'][0]['default'], 'option still marked default');
}

// No answer selected, a prompt only, or a multiple list: no default.
function test_custom_form_default_select_without_selection()
{
	$fields = _test_cf_default_fields(array(
		_test_cf_default_node('select', array('name' => 'topic'), array(
			_test_cf_default_option(''),
			_test_cf_default_option('Billing'),
		)),
		_test_cf_default_node('select', array('name' => 'days', 'multiple' => ''), array(
			_test_cf_default_option('Monday', true),
			_test_cf_default_option('Tuesday', true),
		)),
	));
	pg_assert_same('', $fields['topic']['default_value'], 'nothing selected');
	pg_assert_same('', $fields['days']['default_value'], 'multiple list');
}

// An option without a value attribute answers with its text.
function test_custom_form_default_select_option_text()
{
	$fields = _test_cf_default_fields(array(
		_test_cf_default_node('select', array('name' => 'size'), array(
			array('type' => 'semantic', 'props' => array('tag' => 'option', 'text' => 'Large', '_attrs' => array(array('name' => 'selected', 'value' => ''))), 'children' => array()),
		)),
	));
	pg_assert_same('Large', $fields['size']['default_value']);
}

// Text controls keep their own rule.
function test_custom_form_default_text_controls()
{
	$fields = _test_cf_default_fields(array(
		_test_cf_default_node('input', array('type' => 'text', 'name' => 'city', 'value' => 'Istanbul')),
		_test_cf_default_node('textarea', array('name' => 'note'), array(), array('text' => 'Hello')),
	));
	pg_assert_same('Istanbul', $fields['city']['default_value']);
	pg_assert_same('Hello', $fields['note']['default_value']);
}

// A body the operator wrote is sent as written.
function test_custom_form_default_email_body_kept()
{
	$fields = array(array('name' => 'email', 'label' => 'E-mail'));
	pg_assert_same("Hi ^^email^^", pg_cf_email_body_fallback("Hi ^^email^^", $fields));
	pg_assert_same('Hi', pg_cf_email_body_or_default(0, 'Hi'), 'no field read for a written body');
}

// An empty body lists the form's fields; a label left empty or ending in a
// colon still reads as one label.
function test_custom_form_default_email_body_from_fields()
{
	$fields = array(
		array('name' => 'first_name', 'label' => 'First Name:'),
		array('name' => 'email', 'label' => ''),
		array('name' => '', 'label' => 'Intro'),
	);
	pg_assert_same("First Name: ^^first_name^^\nemail: ^^email^^", pg_cf_email_body_fallback(" \n ", $fields));
}

// A form without a named field still says which submission the e-mail is about.
function test_custom_form_default_email_body_without_fields()
{
	$body = pg_cf_email_body_fallback('', array());
	pg_assert_contains('^^reference_code^^', $body);
	pg_assert_contains('^^submitted_date_and_time^^', $body);
	pg_assert_same($body, pg_cf_email_body_or_default(0, ''), 'no page, no fields');
}

// The message is shown unless a next page is chosen.
function test_custom_form_default_confirmation_shows_message()
{
	pg_assert_true(pg_cf_confirmation_shows_message('message', 5), 'message type');
	pg_assert_true(pg_cf_confirmation_shows_message('', 5), 'no type');
	pg_assert_true(pg_cf_confirmation_shows_message('page', 0), 'next page never chosen');
	pg_assert_true(pg_cf_confirmation_shows_message('page', ''), 'next page empty');
}

// An empty confirmation message falls back to the thank-you text.
function test_custom_form_default_confirmation_message()
{
	pg_assert_same('<p>Thanks!</p>', pg_cf_confirmation_message_or_default('<p>Thanks!</p>'));
	pg_assert_same('<img src="x.png">', pg_cf_confirmation_message_or_default('<img src="x.png">'), 'an image is content');
	pg_assert_same(lang('Thank you. Your message has been received.'), pg_cf_confirmation_message_or_default('<p>&nbsp;</p>'));
	pg_assert_same(lang('Thank you. Your message has been received.'), pg_cf_confirmation_message_or_default(''));
}

function _test_cf_default_settings($overrides = array())
{
	return array_merge(array(
		'submitter_email' => 0, 'submitter_email_format' => 'plain_text', 'submitter_email_body' => '', 'submitter_email_page_id' => '',
		'administrator_email' => 0, 'administrator_email_format' => 'plain_text', 'administrator_email_body' => '', 'administrator_email_page_id' => '',
		'confirmation_type' => 'message', 'confirmation_page_id' => '',
	), $overrides);
}

function _test_cf_default_page_exists($page_id)
{
	return in_array((int) $page_id, array(7, 9), true);
}

// E-mails that are off and a message confirmation need nothing more.
function test_custom_form_default_settings_clean()
{
	pg_assert_same(array(), pg_cf_legacy_settings_errors(_test_cf_default_settings(), '_test_cf_default_page_exists'));
	pg_assert_same(array(), pg_cf_legacy_settings_errors(_test_cf_default_settings(array(
		'submitter_email' => '1', 'submitter_email_body' => 'Thanks ^^name^^',
		'administrator_email' => '1', 'administrator_email_format' => 'html', 'administrator_email_page_id' => '7',
		'confirmation_type' => 'page', 'confirmation_page_id' => '9',
	)), '_test_cf_default_page_exists'), 'complete settings');
}

// An e-mail that is on needs a body (plain text) or an existing page (HTML).
function test_custom_form_default_settings_email_errors()
{
	$errors = pg_cf_legacy_settings_errors(_test_cf_default_settings(array(
		'submitter_email' => '1', 'submitter_email_body' => "  \n",
		'administrator_email' => '1', 'administrator_email_format' => 'html', 'administrator_email_page_id' => '8',
	)), '_test_cf_default_page_exists');
	pg_assert_same(array('custom_form_submitter_email_body', 'custom_form_administrator_email_page_id'), array_keys($errors));
	pg_assert_contains(lang('E-mail Submitter'), $errors['custom_form_submitter_email_body']);
	pg_assert_contains(lang('E-mail Administrator'), $errors['custom_form_administrator_email_page_id']);
}

// "Next Page" without a page, or with a page that no longer exists, is refused.
function test_custom_form_default_settings_confirmation_page()
{
	foreach (array('', '0', '8') as $page_id) {
		$errors = pg_cf_legacy_settings_errors(_test_cf_default_settings(array(
			'confirmation_type' => 'page', 'confirmation_page_id' => $page_id,
		)), '_test_cf_default_page_exists');
		pg_assert_same(array('custom_form_confirmation_page_id'), array_keys($errors), 'page ' . $page_id);
	}
}

// An empty or missing confirmation type is the message, as on submit, so it
// needs no next page.
function test_custom_form_default_settings_empty_confirmation_type()
{
	pg_assert_same(array(), pg_cf_legacy_settings_errors(_test_cf_default_settings(array(
		'confirmation_type' => '', 'confirmation_page_id' => '',
	)), '_test_cf_default_page_exists'), 'empty type');
	$settings = _test_cf_default_settings();
	unset($settings['confirmation_type'], $settings['confirmation_page_id']);
	pg_assert_same(array(), pg_cf_legacy_settings_errors($settings, '_test_cf_default_page_exists'), 'no type posted');
}

// The submitter's copy leaves out fields hidden from the submitter; the
// administrator's copy keeps them.
function test_custom_form_default_email_body_hidden_fields()
{
	$fields = array(
		array('name' => 'email', 'label' => 'E-mail', 'office_use_only' => '0'),
		array('name' => 'internal_note', 'label' => 'Internal Note', 'office_use_only' => '1'),
	);
	pg_assert_same("E-mail: ^^email^^", pg_cf_email_body_fallback('', $fields, true), 'submitter');
	pg_assert_same("E-mail: ^^email^^\nInternal Note: ^^internal_note^^", pg_cf_email_body_fallback('', $fields, false), 'administrator');
	pg_assert_same("E-mail: ^^email^^\nInternal Note: ^^internal_note^^", pg_cf_email_body_fallback('', $fields), 'administrator by default');

	$hidden_only = array(array('name' => 'internal_note', 'label' => 'Internal Note', 'office_use_only' => 1));
	$body = pg_cf_email_body_fallback('', $hidden_only, true);
	pg_assert_contains('^^reference_code^^', $body, 'only hidden fields');
	pg_assert_true(strpos($body, 'internal_note') === false, 'hidden field not named');
}

// The fields of the lists below: two the visitor sees, two for the office.
function _test_cf_default_list_fields()
{
	return array(
		array('name' => 'email', 'label' => 'E-mail', 'office_use_only' => '0'),
		array('name' => 'result', 'label' => 'Result', 'office_use_only' => '1'),
		array('name' => 'phone', 'label' => 'Phone', 'office_use_only' => '0'),
		array('name' => 'desk', 'label' => 'Desk', 'office_use_only' => '1'),
	);
}

// The sender's copy of a form holds only the fields the visitor sees: a body
// of nothing but `label: ^^field^^` lines is an automatic list.
function test_custom_form_default_field_list_shape()
{
	$lists = array(
		'one line'            => 'E-mail: ^^email^^',
		'windows line ends'   => "E-mail: ^^email^^\r\nResult: ^^result^^\r\n",
		'blank lines'         => "\nE-mail: ^^email^^\n\n \nResult: ^^result^^\n\n",
		'a colon in a label'  => 'Time: from: ^^start^^',
		'an empty label'      => ': ^^email^^',
		'no such field'       => "E-mail: ^^email^^\nGone: ^^gone^^",
		'a French colon'      => "R\xC3\xA9sultat\xC2\xA0: ^^result^^",
		'a wide colon'        => "\xE7\xB5\x90\xE6\x9E\x9C\xEF\xBC\x9A^^result^^",
		'a format'            => "Date: ^^date^^%%d.m.Y%%\nAgreed: ^^agreed^^%%Yes|No%% ",
		'an empty format'     => 'Date: ^^date^^%%%%',
		'a field alone'       => "^^email^^\n^^date^^%%relative%%",
		'a direction mark'    => "Result: ^^result^^\xE2\x80\x8F",
	);
	foreach ($lists as $case => $body) pg_assert_true(pg_cf_is_field_list($body), $case);

	$texts = array(
		'empty'               => '',
		'blank'               => " \r\n ",
		'a greeting'          => "Hello\nE-mail: ^^email^^",
		'one own word'        => "E-mail: ^^email^^\nResult: ^^result^^\nThanks",
		'words after a field' => "E-mail: ^^email^^ thanks",
		'two fields a line'   => 'Name: ^^first^^ ^^last^^',
		'a condition'         => '[[Result: ^^result^^ || -]]',
		'two fields alone'    => '^^first^^ ^^last^^',
		'a word before'       => 'Dear ^^name^^',
		'an open format'      => 'Date: ^^date^^%%d.m.Y',
		'a format apart'      => 'Date: ^^date^^ %%d.m.Y%%',
		'words after a format' => 'Date: ^^date^^%%d.m.Y%% at noon',
		'no name'             => 'E-mail: ^^^^',
	);
	foreach ($texts as $case => $body) pg_assert_true(!pg_cf_is_field_list($body), $case);
}

function test_custom_form_default_sender_list()
{
	$fields = _test_cf_default_list_fields();
	$all = pg_cf_default_email_body($fields);
	$visitor = "E-mail: ^^email^^\nPhone: ^^phone^^";

	pg_assert_same($visitor, pg_cf_sender_list($all, $fields), 'every field');
	pg_assert_same($visitor, pg_cf_sender_list($visitor, $fields), 'none to leave out');
	pg_assert_same("Phone: ^^phone^^\nE-mail: ^^email^^", pg_cf_sender_list("Desk: ^^desk^^\nPhone: ^^phone^^\nE-mail: ^^email^^", $fields), 'moved');
	pg_assert_same("Address: ^^email^^", pg_cf_sender_list("Address: ^^email^^\nScore: ^^result^^", $fields), 'another label');
	pg_assert_same("Old: ^^gone^^\nE-mail: ^^email^^", pg_cf_sender_list("Old: ^^gone^^\nE-mail: ^^email^^\nResult: ^^result^^", $fields), 'a field that is no more');
	pg_assert_same("E-mail: ^^email^^\r\nPhone: ^^phone^^", pg_cf_sender_list(str_replace("\n", "\r\n", $all) . "\r\n", $fields), 'windows line ends');
	pg_assert_same("E-mail: ^^email^^\n\nPhone: ^^phone^^", pg_cf_sender_list("E-mail: ^^email^^\n\nResult: ^^result^^\n\nPhone: ^^phone^^\n\nDesk: ^^desk^^", $fields), 'blank lines between');
	pg_assert_same("Phone: ^^phone^^", pg_cf_sender_list("Result: ^^result^^\n\nPhone: ^^phone^^", $fields), 'the first line');
	pg_assert_same('', pg_cf_sender_list("Result: ^^result^^\nDesk: ^^desk^^", $fields), 'only office fields');
	pg_assert_same('Mine: ^^Result^^', pg_cf_sender_list('Mine: ^^Result^^', $fields), 'names are read as the e-mail reads them');
}

// The body that is sent, read with the stored one and the form's fields.
function test_custom_form_default_sender_body_sent()
{
	$run = function ($body, $stored = null, $for_submitter = true, $fields = null) {
		$input = array('body' => $body, 'stored' => $stored === null ? $body : $stored, 'for_submitter' => $for_submitter,
			'fields' => $fields === null ? _test_cf_default_list_fields() : $fields);
		return json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/form_mail_body_run.php') . ' ' . escapeshellarg(json_encode($input))), true);
	};
	$all = pg_cf_default_email_body(_test_cf_default_list_fields());

	pg_assert_same("E-mail: ^^email^^\nPhone: ^^phone^^", $run($all), 'the list');
	pg_assert_same("Date: ^^date^^%%d.m.Y%%", $run("Date: ^^date^^%%d.m.Y%%\nResult: ^^result^^"), 'a line with a format');
	pg_assert_same("E-mail: ^^email^^", $run("E-mail: ^^email^^\nResult: ^^result^^%%Yes|No%%"), 'an office field with a format');
	pg_assert_same("^^email^^", $run("^^email^^\n^^result^^"), 'fields without a label');
	pg_assert_same("Dear ^^email^^\nResult: ^^result^^", $run("Dear ^^email^^\nResult: ^^result^^"), 'a greeting');
	pg_assert_same($all, $run($all, null, false), 'the administrator\'s copy');
	pg_assert_same("Thanks\n" . $all, $run("Thanks\n" . $all), 'one own word');
	pg_assert_same("E-posta: ^^email^^", $run("E-posta: ^^email^^\nSonuc: ^^result^^", $all), 'a translation');
	pg_assert_same("E-posta ^^email^^", $run("E-posta ^^email^^\nSonuc ^^result^^", $all), 'a translation without its colons');
	pg_assert_same("E-mail: ^^email^^\nPhone: ^^phone^^", $run("Result: ^^result^^\nDesk: ^^desk^^"), 'only office fields named');
	pg_assert_contains('^^reference_code^^', $run('Result: ^^result^^', null, true, array(array('name' => 'result', 'label' => 'Result', 'office_use_only' => '1'))), 'a form of office fields alone');
}

// A save writes a list anew only while it is the one it wrote before.
function test_custom_form_default_list_is_generated()
{
	$fields = _test_cf_default_list_fields();
	$all = pg_cf_default_email_body($fields);
	$office = $gone = $fields;
	foreach ($fields as $i => $f) {
		$office[$i]['optional'] = !empty($f['office_use_only']);
		$gone[$i]['optional'] = ($f['name'] === 'phone');
	}

	pg_assert_true(pg_cf_list_is_generated($all, $fields), 'every field');
	pg_assert_true(pg_cf_list_is_generated(str_replace("\n", "\r\n", $all) . "\r\n", $fields), 'as a text box posts it');
	pg_assert_true(pg_cf_list_is_generated("E-mail: ^^email^^\nPhone: ^^phone^^", $office), 'the visitor\'s fields');
	pg_assert_true(pg_cf_list_is_generated("E-mail: ^^email^^\nResult: ^^result^^\nDesk: ^^desk^^", $gone), 'a field kept for its answers');
	foreach (array('', "Hello\n" . $all, $all . "\nBye", "E-mail: ^^email^^\nResult: ^^result^^", "Phone: ^^phone^^\nE-mail: ^^email^^") as $changed) {
		pg_assert_true(!pg_cf_list_is_generated($changed, $office), 'changed by the operator: ' . $changed);
	}
	pg_assert_true(!pg_cf_list_is_generated('', array()), 'no field, no list');
}

function test_custom_form_default_sender_list_at_save_and_on_the_screen()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');
	foreach (array('$old_list[] = ', '$written_list[] = ') as $list) {
		pg_assert_contains("'office_use_only' =>", substr($source, strpos($source, $list), 160), 'the save knows the staff-only fields: ' . $list);
	}
	pg_assert_contains("'office_use_only' => !empty(\$row['office_use_only'])", $source, 'and reads which ones they were');
	pg_assert_contains("['gone'] = \$row['off'] || !isset(\$kept[", $source, 'and which are no longer drawn, or were not before this save');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/page_form.php');
	pg_assert_contains("pg_cf_sender_list_shortened(\$page_id, \$custom_form_properties['submitter_email_body'] ?? '')", $screen);
}

// A field taken out of the design and kept for its answers leaves the lists
// at one save; the next save still writes them anew.
function test_custom_form_default_save_after_a_field_was_kept()
{
	$input = array(
		'rows' => array(
			array('id' => 1, 'name' => 'email', 'label' => 'E-mail', 'type' => 'email address', 'office_use_only' => '0', 'rss_field' => ''),
			array('id' => 2, 'name' => 'old', 'label' => 'Old', 'type' => 'text box', 'office_use_only' => '0', 'rss_field' => ''),
			array('id' => 3, 'name' => 'desk', 'label' => 'Desk', 'type' => 'text box', 'office_use_only' => '1', 'rss_field' => ''),
		),
		'answers' => array('2' => 4),
		'fields' => array(
			array('id' => 1, 'name' => 'email', 'label' => 'Your e-mail', 'type' => 'email address'),
			array('id' => 3, 'name' => 'desk', 'label' => 'Desk', 'type' => 'text box', 'office_use_only' => true),
		),
	);
	$written = function ($administrator, $submitter) use ($input) {
		$input['bodies'] = array('administrator_email_body' => $administrator, 'submitter_email_body' => $submitter);
		$out = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/form_answers_run.php') . ' ' . escapeshellarg(json_encode($input))), true);
		return implode("\n", preg_grep('/^UPDATE custom_form_pages/', (array) ($out['writes'] ?? array())));
	};

	$sql = $written("E-mail: ^^email^^\nDesk: ^^desk^^", 'E-mail: ^^email^^');
	pg_assert_contains("administrator_email_body = 'Your e-mail: ^^email^^ Desk: ^^desk^^'", $sql, 'the administrator\'s list');
	pg_assert_contains("submitter_email_body = 'Your e-mail: ^^email^^'", $sql, 'the sender\'s list');

	$sql = $written("Mail: ^^email^^", "Mail: ^^email^^\nDesk: ^^desk^^");
	pg_assert_true(strpos($sql, '_email_body') === false, 'lists the operator changed are kept');
}

// A page of the visual editor has no edit mode (get_page.php), so nobody can
// fill a staff-only field on it: the editor sends staff to the submission.
function test_custom_form_default_staff_field_is_filled_in_the_panel()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page.php');
	$editor = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains('A page built in the visual editor has no edit mode', $page);
	pg_assert_contains('Staff see and fill this on the submission in the panel', $editor);
	pg_assert_same(false, strpos($editor, 'Staff who open the page in edit mode'), 'no advice that leads nowhere');
}
