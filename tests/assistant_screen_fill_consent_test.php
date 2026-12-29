<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a fill of the open screen leaves to the person
 * (includes/workspace/ai_screen_fill.php): the box a statement is made with
 * and a contact's agreement to marketing e-mail.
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

// Putting a contact into a mailing group turns that group's own opt-in off
// (pg_assistant_fill.js): the assistant is told to say so.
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
	pg_assert_contains('the person turns it on if the contact agreed', $got['unsure']['contact_group_7']);
	pg_assert_same(array(), ws_ai_fill_check($look, array(array('key' => 'contact_group_7', 'value' => false)))['unsure']);
}
