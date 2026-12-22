<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The welcome screen's refusal of a User-role person (welcome.php) lets in
 * everyone the main menu draws a row for on their own: a queue desk, booking
 * staff, a volunteer coordinator and an application reviewer.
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

// The condition of the welcome screen's role 3 refusal, the `if (` that
// leads to 'access denied to welcome screen'.
function welcome_role3_gate_condition()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/welcome.php');
	$at = strpos($source, "'access denied to welcome screen'");
	pg_assert_true($at !== false, 'welcome refusal found');
	$before = substr($source, 0, (int) $at);
	$if = strrpos($before, "\nif ((\$user['role'] == 3)");
	pg_assert_true($if !== false, 'role 3 gate found');

	return substr($before, (int) $if);
}

function test_welcome_gate_admits_queue_desk_staff()
{
	pg_assert_true(strpos(welcome_role3_gate_condition(), '!pg_waiting_user_is_staff($user)') !== false, 'queue desk staff pass');
}

function test_welcome_gate_admits_booking_staff()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/welcome.php');
	pg_assert_true(strpos(welcome_role3_gate_condition(), '!$welcome_booking_staff') !== false, 'booking staff pass');
	pg_assert_true(strpos($source, "\$welcome_booking_staff = (pg_booking_agenda_user_scope(\$user) !== false);") !== false, 'booking staff read from the agenda scope');
	pg_assert_true(strpos($source, "if ((\$user['role'] == 3) && pg_booking_ready()) {\n    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');") !== false, 'agenda module loaded only once its schema is there');
}

function test_welcome_gate_admits_volunteer_coordinators()
{
	pg_assert_true(strpos(welcome_role3_gate_condition(), "!pg_volunteer_coordinator((int) \$user['id'])") !== false, 'volunteer coordinators pass');
}

function test_welcome_gate_admits_application_reviewers()
{
	pg_assert_true(strpos(welcome_role3_gate_condition(), "!pg_application_review_member((int) \$user['id'])") !== false, 'application reviewers pass');
}
