<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Accountant screen's "The accountant" row (includes/fn/erp_accountant_access.php):
 * who may invite, what an invitation is refused for, the account it creates,
 * which accounts the row may touch, and the states it shows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_accountant_access.php');

// An administrator and a manager with the ERP settings right may invite; a
// user (role 3) cannot add users, and nobody may while the read-only column
// is missing, or the account would get the whole ERP.
function test_erp_accountant_access_may_invite()
{
	pg_assert_true(erp_accountant_access_may_invite(0, true, true), 'administrator');
	pg_assert_true(erp_accountant_access_may_invite('2', true, true), 'manager');
	pg_assert_false(erp_accountant_access_may_invite(3, true, true), 'user with the settings right');
	pg_assert_false(erp_accountant_access_may_invite(2, false, true), 'no settings right');
	pg_assert_false(erp_accountant_access_may_invite(1, true, false), 'no read-only column');
	pg_assert_false(erp_accountant_access_may_invite('abc', true, true), 'not a role');
}

// An address a user already has is refused before the name; a blank name
// is no problem, a name another user holds is.
function test_erp_accountant_access_invite_problem()
{
	$holder = array('id' => 7, 'username' => 'ayse');

	pg_assert_same('', erp_accountant_access_invite_problem('Ayşe', 'a@example.com', true, null, null));
	pg_assert_same('', erp_accountant_access_invite_problem('', 'a@example.com', true, null, null));
	pg_assert_same('email_invalid', erp_accountant_access_invite_problem('Ayşe', '', true, null, null));
	pg_assert_same('email_invalid', erp_accountant_access_invite_problem('Ayşe', 'nope', false, null, null));
	pg_assert_same('email_invalid', erp_accountant_access_invite_problem('', str_repeat('a', 95) . '@b.com', true, null, null));
	pg_assert_same('email_taken', erp_accountant_access_invite_problem('Ayşe', 'a@example.com', true, $holder, $holder));
	pg_assert_same('name_taken', erp_accountant_access_invite_problem('ayse', 'a@example.com', true, null, $holder));
	pg_assert_same('', erp_accountant_access_invite_problem('', 'a@example.com', true, null, $holder), 'no name, no name holder asked');
	pg_assert_same('name_long', erp_accountant_access_invite_problem(str_repeat('n', 101), 'a@example.com', true, null, null));
	// The column holds 100 characters, not bytes: a name of 90 Turkish
	// letters (180 bytes) fits, as the box's maxlength lets it be typed.
	pg_assert_same('', erp_accountant_access_invite_problem(str_repeat('ş', 90), 'a@example.com', true, null, null), '90 characters of two bytes');
	pg_assert_same('name_long', erp_accountant_access_invite_problem(str_repeat('ş', 101), 'a@example.com', true, null, null), '101 characters of two bytes');
}

// A user (role 3) with the ERP and its read-only right and nothing else;
// the address names it when no name is given.
function test_erp_accountant_access_invite_fields()
{
	$fields = erp_accountant_access_invite_fields('Ayşe Kaya', 'a@example.com');

	pg_assert_same('Ayşe Kaya', $fields['username']);
	pg_assert_same('a@example.com', $fields['email']);
	pg_assert_same('3', $fields['role']);
	pg_assert_same('1', $fields['manage_erp']);
	pg_assert_same('1', $fields['manage_erp_readonly']);
	pg_assert_false(isset($fields['manage_erp_cash']) || isset($fields['manage_erp_settings']), 'no other ERP right');
	pg_assert_same('a@example.com', erp_accountant_access_invite_fields('', 'a@example.com')['username']);
}

// Only a role 3 account with both rights is the row's to touch.
function test_erp_accountant_access_is_accountant()
{
	pg_assert_true(erp_accountant_access_is_accountant(array('user_role' => '3', 'manage_erp' => '1', 'manage_erp_readonly' => '1')));
	pg_assert_false(erp_accountant_access_is_accountant(array('user_role' => '2', 'manage_erp' => '1', 'manage_erp_readonly' => '1')), 'manager');
	pg_assert_false(erp_accountant_access_is_accountant(array('user_role' => '3', 'manage_erp' => '1', 'manage_erp_readonly' => '0')), 'full ERP user');
	pg_assert_false(erp_accountant_access_is_accountant(array('user_role' => '3', 'manage_erp' => '0', 'manage_erp_readonly' => '1')), 'access removed');
	pg_assert_false(erp_accountant_access_is_accountant(null), 'no such user');
}

// A pending panel link is "Invited"; the row is "Has access" once anyone
// has it, "Not invited" with nobody.
function test_erp_accountant_access_states()
{
	pg_assert_same('invited', erp_accountant_access_state(1765400000));
	pg_assert_same('access', erp_accountant_access_state(0));
	pg_assert_same('none', erp_accountant_access_row_state(array()));
	pg_assert_same('invited', erp_accountant_access_row_state(array('invited')));
	pg_assert_same('access', erp_accountant_access_row_state(array('invited', 'access')));
	pg_assert_same('pg-tone-amber', erp_accountant_access_pill('invited')[1]);
	pg_assert_same('pg-tone-teal', erp_accountant_access_pill('access')[1]);
	pg_assert_same('pg-tone-gray', erp_accountant_access_pill('none')[1]);
}

// A taken address links to the user holding it, escaped.
function test_erp_accountant_access_problem_html()
{
	$html = erp_accountant_access_problem_html('email_taken', array('id' => 7, 'username' => 'a<b'));

	pg_assert_contains('href="edit_user.php?id=7"', $html);
	pg_assert_contains('a&lt;b', $html);
	pg_assert_false(strpos(erp_accountant_access_problem_html('email_invalid', null), '<a') !== false, 'no link');
}

// The first screen after the sign-in: a user (role 3) whose only panel right
// is the ERP's read-only one lands on the Accountant screen; everybody else
// keeps the dashboard.
function test_erp_accountant_access_lands_on_screen()
{
	$accountant = array('role' => 3, 'manage_erp' => 1, 'manage_erp_readonly' => 1);

	pg_assert_true(erp_accountant_access_lands_on_screen($accountant, false, true), 'read-only accountant');
	pg_assert_true(erp_accountant_access_lands_on_screen($accountant + array('manage_calendars' => false, 'manage_forms' => 'no', 'manage_workspace' => 0), false, true), 'other rights switched off');
	pg_assert_false(erp_accountant_access_lands_on_screen($accountant, false, false), 'ERP switched off');
	pg_assert_false(erp_accountant_access_lands_on_screen($accountant, true, true), 'edit rights on folders, a desk or ad regions');
	pg_assert_false(erp_accountant_access_lands_on_screen(array('role' => 0, 'manage_erp' => 1, 'manage_erp_readonly' => 1), false, true), 'owner');
	pg_assert_false(erp_accountant_access_lands_on_screen(array('role' => '2', 'manage_erp' => 1, 'manage_erp_settings' => 1), false, true), 'manager with ERP rights');
	pg_assert_false(erp_accountant_access_lands_on_screen(array('role' => 3, 'manage_erp' => 1), false, true), 'ERP user who may write');
	pg_assert_false(erp_accountant_access_lands_on_screen(array('role' => 3, 'manage_contacts' => true, 'manage_ecommerce' => 'yes'), false, true), 'role 3 user with other rights');
	pg_assert_false(erp_accountant_access_lands_on_screen($accountant + array('manage_ecommerce' => 'yes'), false, true), 'accountant who also runs the store');
	pg_assert_false(erp_accountant_access_lands_on_screen($accountant + array('manage_workspace' => '1'), false, true), 'accountant with the Workspace');
	pg_assert_false(erp_accountant_access_lands_on_screen(null, false, true), 'no user');
}

// The pack's e-mail opens the screen on the pack's period.
function test_erp_accountant_access_screen_query()
{
	pg_assert_same('month=2026-11', erp_accountant_access_screen_query('2026-11-01', '2026-11-30'));
	pg_assert_same('month=2024-02', erp_accountant_access_screen_query('2024-02-01', '2024-02-29'));
	pg_assert_same('range=dates&from=2026-11-01&to=2026-11-15', erp_accountant_access_screen_query('2026-11-01', '2026-11-15'));
	pg_assert_same('range=dates&from=2026-10-15&to=2026-11-14', erp_accountant_access_screen_query('2026-10-15', '2026-11-14'));
}

// Only an address one of the row's accountants has gets the screen's link.
function test_erp_accountant_access_address_is_accountant()
{
	$people = array(array('id' => 4, 'username' => 'ayse', 'email' => 'Ayse@Example.com', 'state' => 'access'));

	pg_assert_true(erp_accountant_access_address_is_accountant(' ayse@example.com ', $people), 'case and spaces');
	pg_assert_false(erp_accountant_access_address_is_accountant('office@example.com', $people), 'an address of no accountant');
	pg_assert_false(erp_accountant_access_address_is_accountant('', $people), 'blank');
	pg_assert_false(erp_accountant_access_address_is_accountant('ayse@example.com', array()), 'nobody invited');
}

// The invitation sent again is the first one's mail: its fields carry the
// read-only right, so its Login line names the Accountant screen too.
function test_erp_accountant_access_again_fields()
{
	$fields = erp_accountant_access_again_fields(array('user_username' => 'ayse', 'user_email' => 'a@example.com'));

	pg_assert_same('a@example.com', $fields['email']);
	pg_assert_same('1', $fields['manage_erp_readonly']);
	pg_assert_true(erp_accountant_access_lands_on_screen($fields, false, true), 'the mail sends the accountant to the Accountant screen');
}
