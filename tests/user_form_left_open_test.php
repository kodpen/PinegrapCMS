<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Edit User: a save leaves the account fields nobody changed on
 * the form as they are stored (includes/forms/user_form.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php');
}
require_once(PG_FUNCTIONS_DIR . '/includes/forms/user_form.php');

function test_a_user_field_nobody_changed_takes_what_is_stored_now()
{
	$opened = pg_form_opened_text(array('username' => 'ann', 'email' => 'ann@example.com', 'password_hint' => '', 'home_page' => null, 'badge' => '0', 'badge_label' => ''), pg_user_form_opened_kinds());
	$stored = array('username' => 'anna', 'email' => 'anna@example.com', 'password_hint' => '', 'home_page' => '5', 'badge' => '1', 'badge_label' => 'Staff');
	$post = pg_user_form_keep_unchanged(array('username' => 'ann', 'email' => 'typed@example.com', 'home_page' => '', 'role' => '3', 'opened_values' => $opened), $stored);

	pg_assert_same('anna', $post['username']);
	pg_assert_same('typed@example.com', $post['email']);
	pg_assert_same('5', $post['home_page']);
	pg_assert_same('1', $post['badge']);
	pg_assert_same('3', $post['role']);
}

function test_a_user_form_without_the_field_stays_as_posted()
{
	$post = array('username' => 'ann', 'email' => 'ann@example.com');
	pg_assert_same($post, pg_user_form_keep_unchanged($post, array('username' => 'anna', 'email' => 'x@example.com')));
}
