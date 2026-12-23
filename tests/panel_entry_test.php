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
