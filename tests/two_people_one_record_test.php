<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Two people on one record: a save of a panel form opened earlier keeps what
 * somebody else, or the customer, changed meanwhile where the old value does
 * harm (an unsubscribe, a right taken away, an offer switched off, an event
 * unpublished) and sends no e-mail a second time.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/contact_form.php');

function test_two_people_contact_unsubscribed_meanwhile_stays_unsubscribed()
{
	$states = array(4 => array('in' => true, 'opt_in' => false));
	$post = array(
		'mobile_phone' => '555',
		'opt_in' => '1', 'opt_in_was' => '1',
		'contact_group_4' => '1', 'contact_group_4_was' => '1',
		'contact_group_opt_in_4' => '1', 'contact_group_opt_in_4_was' => '1');

	$kept = pg_contact_form_keep_unmoved($post, '0', $states);

	pg_assert_false(isset($kept['opt_in']), 'the opt-in nobody moved stays off');
	pg_assert_false(isset($kept['contact_group_opt_in_4']), 'the group opt-in nobody moved stays off');
	pg_assert_same('1', $kept['contact_group_4'], 'the group stays');
	pg_assert_same('555', $kept['mobile_phone'], 'the rest is saved as typed');
}

function test_two_people_contact_group_left_or_joined_meanwhile_is_kept()
{
	$states = array(4 => array('in' => false, 'opt_in' => true), 5 => array('in' => true, 'opt_in' => true));
	$post = array('opt_in_was' => '0', 'contact_group_4' => '1', 'contact_group_4_was' => '1', 'contact_group_5_was' => '0');

	$kept = pg_contact_form_keep_unmoved($post, '0', $states);

	pg_assert_false(isset($kept['contact_group_4']), 'taken out meanwhile: stays out');
	pg_assert_same('1', $kept['contact_group_5'], 'put in meanwhile: stays in');
}

function test_two_people_contact_moved_switch_is_saved()
{
	$states = array(4 => array('in' => true, 'opt_in' => true));

	$kept = pg_contact_form_keep_unmoved(array('opt_in' => '1', 'opt_in_was' => '0', 'contact_group_4_was' => '1'), '0', $states);

	pg_assert_same('1', $kept['opt_in'], 'switched on here');
	pg_assert_false(isset($kept['contact_group_4']), 'unticked here');

	$kept = pg_contact_form_keep_unmoved(array('opt_in' => '1'), '0', $states);
	pg_assert_same('1', $kept['opt_in'], 'a form without the field writes as before');
}

function test_two_people_contact_was_fields_keep_the_first_opening()
{
	$groups = array(array('id' => 4), array('id' => 6, 'kind' => 'dynamic'));
	$states = array(4 => array('in' => true, 'opt_in' => false), 6 => array('in' => true, 'opt_in' => true));

	$html = pg_contact_form_was_fields('1', $groups, $states);
	pg_assert_contains('name="opt_in_was" value="1"', $html, 'opt-in');
	pg_assert_contains('name="contact_group_4_was" value="1"', $html, 'in the group');
	pg_assert_contains('name="contact_group_opt_in_4_was" value="0"', $html, 'not opted in');
	pg_assert_false(strpos($html, 'contact_group_6') !== false, 'a group filled by rules has no switch');

	$html = pg_contact_form_was_fields('0', $groups, $states, array('opt_in_was' => '1'));
	pg_assert_contains('name="opt_in_was" value="1"', $html, 'after a refused save the first value is carried on');

	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/edit_contact.php');
	pg_assert_contains('pg_contact_form_was_fields($stored_opt_in, $contact_groups, $stored_group_states, $sent)', $screen, 'the form posts them');
	pg_assert_contains('pg_contact_form_keep_unmoved(', $screen, 'the save reads them');
}
