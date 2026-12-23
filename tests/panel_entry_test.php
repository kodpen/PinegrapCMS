<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for who enters the panel (includes/fn/panel_entry.php): a booking
 * staff row, a coordinated volunteer programme and a reviewed application
 * programme on every User-role ladder, the bell of an account raised to the
 * panel, and the rights that open nothing yet.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// The sign-in landing, the site's toolbar and the password mails ask
// pg_waiting_user_is_staff() (tests/walk_in_queue_desk_test.php pins the
// calls), so the three records that open a menu entry are asked there.
function test_panel_entry_every_ladder_asks_the_records_the_menu_asks()
{
	$ladder = pg_test_function_source('pg_waiting_user_is_staff');
	$record = pg_test_function_source('pg_panel_entry_by_record');

	pg_assert_contains('pg_panel_entry_by_record($user)', $ladder);
	pg_assert_contains('pg_menu_bookings_open($person)', $record);
	pg_assert_contains("pg_volunteer_coordinator(\$person['id'])", $record);
	pg_assert_contains("pg_application_review_member(\$person['id'])", $record);

	// A site without the queue's tables still asks the other three.
	pg_assert_true(preg_match('/!pg_waiting_ready\(\)\)\s*\{\s*return false;/', $ladder) === 0, 'the queue\'s schema ends only the queue\'s own check');
}

function test_panel_entry_by_record_is_for_a_user_role_account_only()
{
	pg_assert_false(pg_panel_entry_by_record(array('id' => 5, 'role' => 2)), 'the role lets a manager in');
	pg_assert_false(pg_panel_entry_by_record(array('id' => 0, 'role' => 3)), 'no account');
	pg_assert_false(pg_panel_entry_by_record(null), 'nobody');
}

function test_panel_entry_by_row_reads_the_role_and_every_right()
{
	pg_assert_true(pg_panel_entry_by_row(array('user_role' => 2)), 'manager');
	pg_assert_false(pg_panel_entry_by_row(array('user_role' => 3, 'user_manage_forms' => 'no', 'manage_erp' => '0')), 'a member of the site');
	pg_assert_true(pg_panel_entry_by_row(array('user_role' => 3, 'user_manage_forms' => 'yes')), 'a yes/no right');
	pg_assert_true(pg_panel_entry_by_row(array('user_role' => 3, 'manage_packing' => '1')), 'a 0/1 right');
	pg_assert_false(pg_panel_entry_by_row(array()), 'no row');
}

// The bell of a member raised to the panel opened onto every order notice the
// site had kept. Read before the save, marked after it.
function test_panel_entry_raised_account_starts_with_a_read_bell()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_user.php');
	$before = strpos($source, '$was_in_panel = pg_panel_entry_open($audit_user_id);');
	$save = strpos($source, 'pg_user_update($audit_user_id, $_POST');
	$seed = strpos($source, 'pg_notification_seed_user($audit_user_id);');

	pg_assert_true(($before !== false) && ($save !== false) && ($seed !== false), 'the three steps are there');
	pg_assert_true(($before < $save) && ($save < $seed), 'asked before the save, marked after it');
	pg_assert_contains('if (!$was_in_panel && pg_panel_entry_open($audit_user_id)) {', $source);
}

function test_panel_entry_a_right_with_nothing_chosen_is_named()
{
	$none = array('calendars' => 0, 'contacts' => 0, 'forms' => 0);

	pg_assert_same(array('calendars', 'contacts', 'forms'), pg_user_empty_rights(array('calendars' => true, 'contacts' => true, 'forms' => true), $none));
	pg_assert_same(array(), pg_user_empty_rights(array('calendars' => false, 'contacts' => false, 'forms' => false), $none), 'a right that is off asks nothing');
	pg_assert_same(array('contacts'), pg_user_empty_rights(array('calendars' => true, 'contacts' => true), array('calendars' => '2', 'contacts' => '0')));
}

function test_panel_entry_both_user_screens_say_what_opens_nothing()
{
	foreach (array('add_user.php' => '$user_id', 'edit_user.php' => '$audit_user_id') as $file => $id) {
		pg_assert_contains('foreach (pg_user_rights_warnings(' . $id . ') as $rights_warning) {', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

// The users list's quick edit raises a member as the edit screen does.
function test_panel_entry_quick_edit_raises_with_a_read_bell()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/user_list_edit.php');
	$before = strpos($source, '$was_in_panel = pg_panel_entry_open($user_id);');
	$save = strpos($source, '"UPDATE user SET "');
	$asked = strpos($source, 'if (!$was_in_panel && pg_panel_entry_open($user_id)) {');
	$seed = strpos($source, 'pg_notification_seed_user($user_id);');

	pg_assert_true(($before !== false) && ($save !== false) && ($asked !== false) && ($seed !== false), 'the steps are there');
	pg_assert_true(($before < $save) && ($save < $asked) && ($asked < $seed), 'asked before the save, marked after it');
}
