<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Two people on one record: a save of a panel form opened earlier keeps what
 * somebody else, or the customer, changed meanwhile where the old value does
 * harm (an unsubscribe, a right taken away, an offer switched off, an event
 * unpublished).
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
require_once(PG_FUNCTIONS_DIR . '/includes/forms/user_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/calendar_event_form.php');
require_once(PG_FUNCTIONS_DIR . '/edit_offer_f.php');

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

// Moved is measured against the value the form was drawn with, not the row.
function test_edit_contact_opt_in_moved_only_against_the_drawn_value()
{
	pg_assert_false(pg_contact_form_opt_in_moved(array('opt_in' => '1', 'opt_in_was' => '1')), 'left on');
	pg_assert_false(pg_contact_form_opt_in_moved(array('opt_in_was' => '0')), 'left off: an unticked box posts nothing');
	pg_assert_true(pg_contact_form_opt_in_moved(array('opt_in' => '1', 'opt_in_was' => '0')), 'switched on');
	pg_assert_true(pg_contact_form_opt_in_moved(array('opt_in_was' => '1')), 'switched off');
	pg_assert_false(pg_contact_form_opt_in_moved(array('opt_in' => '1')), 'no drawn value: nobody is known to have moved it');
	pg_assert_false(pg_contact_form_opt_in_moved(array('opt_in' => '1', 'opt_in_was' => array('0'))), 'a drawn value that is no text');
}

// A phone number corrected on one contact leaves the status of the address's
// other contacts, and its own, as they are.
function test_edit_contact_passes_on_only_a_moved_opt_in()
{
	$screen = (string) preg_replace('/\s+/', ' ', (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_contact.php'));

	$moved = strpos($screen, '$opt_in_moved = pg_contact_form_opt_in_moved($_POST);');
	$kept = strpos($screen, '$_POST = pg_contact_form_keep_unmoved(');
	pg_assert_true(($moved !== false) && ($kept !== false) && ($moved < $kept), 'read from the form as it was posted');
	pg_assert_contains("if (!\$opt_in_moved) { unset(\$columns['opt_in']); }", $screen, 'its own status is not written again');
	pg_assert_contains("if (\$opt_in_moved) { pg_contact_form_sync_opt_in((int) \$contact_id, \$_POST['email_address'], \$columns['opt_in']); }", $screen, 'the others take a moved one only');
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

function test_two_people_user_rights_digest_follows_what_the_account_may_do()
{
	$account = array('user_username' => 'ayse', 'user_role' => '3', 'manage_erp' => '1', 'user_delete_pages' => 'yes',
		'user_disabled_at' => '0', 'use_assistants' => '1', 'user_created' => '5', 'user_reward_points' => '10');
	$folders = array(array('aclfolder_folder' => 7, 'aclfolder_rights' => 2, 'expiration_date' => '0000-00-00'));
	$items = array('users_menus_xref' => array('3', '1'));
	$digest = pg_user_form_rights_digest($account, $folders, $items);

	pg_assert_same($digest, pg_user_form_rights_digest(
		array('user_username' => 'ayse2', 'user_reward_points' => '90', 'user_created' => '6') + $account,
		array_merge($folders, array(array('aclfolder_folder' => 8, 'aclfolder_rights' => 0, 'expiration_date' => '0000-00-00'))),
		array('users_menus_xref' => array('1', '3'))), 'a name, points, a folder row without a right and the order of items are no right');

	foreach (array('user_role' => '2', 'manage_erp' => '0', 'user_delete_pages' => '', 'user_disabled_at' => '99', 'use_assistants' => '0') as $column => $value) {
		pg_assert_true($digest !== pg_user_form_rights_digest(array($column => $value) + $account, $folders, $items), $column . ' is a right');
	}

	pg_assert_true($digest !== pg_user_form_rights_digest($account, array(), $items), 'a folder taken away');
	pg_assert_true($digest !== pg_user_form_rights_digest($account, array(array('expiration_date' => '2027-01-01') + $folders[0]), $items), 'an end date');
	pg_assert_true($digest !== pg_user_form_rights_digest($account, $folders, array('users_menus_xref' => array('3'))), 'a menu taken away');
}

function test_two_people_user_refused_save_draws_the_stored_rights()
{
	$html = '<input type="text" name="email" value="old" /><input type="checkbox" name="manage_erp" value="1" /><select name="role"><option value="3" selected="selected"></select>';
	$sent = array('email' => 'new', 'manage_erp' => '1', 'role' => '0');
	$out = pg_user_form_refill($html, $sent, pg_user_form_account_fields());

	pg_assert_contains('value="new"', $out, 'the typed address stays');
	pg_assert_false(strpos($out, 'checked') !== false, 'the right taken away is not ticked again');
	pg_assert_contains('value="3" selected', $out, 'a list not named keeps the stored choice');
	pg_assert_contains('checked', pg_user_form_refill($html, $sent), 'any other refusal refills everything');

	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/edit_user.php');
	$check = strpos($screen, '$rights_was !== pg_user_form_stored_rights_digest($audit_user_id)');
	pg_assert_true(($check !== false) && ($check < strpos($screen, 'foreach (pg_user_form_field_problems($_POST)')), 'compared before any other refusal');
	pg_assert_true($check < strpos($screen, 'pg_user_update($audit_user_id'), 'and before the write');
	pg_assert_contains('name="rights_was"', $screen, 'the form posts the digest');
}

function test_two_people_offer_switched_off_meanwhile_stays_off()
{
	pg_assert_same(0, _pg_offer_enabled_kept(1, 1, 'disabled'), 'switched off meanwhile');
	pg_assert_same(1, _pg_offer_enabled_kept(0, 0, 'enabled'), 'switched on meanwhile');
	pg_assert_same(1, _pg_offer_enabled_kept(1, 0, 'disabled'), 'switched on here');
	pg_assert_same(0, _pg_offer_enabled_kept(0, 1, 'enabled'), 'switched off here');
	pg_assert_same(1, _pg_offer_enabled_kept(1, null, 'disabled'), 'an editor without the value writes the switch');
	pg_assert_same(1, _pg_offer_enabled_kept(1, 1, ''), 'a new offer has no stored state');

	pg_assert_contains("\$state['offer']['enabled_was'] = \$state['offer']['enabled'];", file_get_contents(PG_FUNCTIONS_DIR . '/edit_offer.php'), 'the editor carries it');
	pg_assert_contains("\$request['offer']['enabled_was']", file_get_contents(PG_FUNCTIONS_DIR . '/edit_offer_f.php'), 'the save reads it');
}

function test_two_people_event_unpublished_meanwhile_stays_off_the_calendar()
{
	pg_assert_same(true, pg_calendar_event_published_kept('1', '1'), 'nobody moved it: published stays as stored');
	pg_assert_same(true, pg_calendar_event_published_kept('', '0'), 'nobody moved it: unpublished');
	pg_assert_same(false, pg_calendar_event_published_kept('1', '0'), 'published here');
	pg_assert_same(false, pg_calendar_event_published_kept('', '1'), 'taken off here');
	pg_assert_same(false, pg_calendar_event_published_kept('1', ''), 'a form without the field writes the switch');

	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/edit_calendar_event.php');
	pg_assert_contains("'name'=>'published_was'", $screen, 'the form posts it');
	pg_assert_contains("if (!pg_calendar_event_published_kept(\$liveform->get('published'), \$liveform->get('published_was')))", $screen, 'the save reads it');
}
