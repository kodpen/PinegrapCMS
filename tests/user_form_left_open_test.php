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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');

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

// Edit User checks a username or an address only when the save changes it.
function test_a_stored_name_nobody_changed_is_not_checked()
{
	foreach (array('', 'ada at example', 'Ada <ada@example.com>', ' ada@example.com', 'twin@example.com') as $email) {
		foreach (array('', 'ann', 'ann ') as $username) {
			$stored = array('username' => $username, 'email' => $email);
			$post = array('username' => trim($username), 'email' => trim($email), 'badge_label' => 'new', 'opened_values' => pg_form_opened_text($stored, pg_user_form_opened_kinds()));
			$post = pg_user_form_posted_names($post, $stored);

			pg_assert_same($stored, array('username' => $post['username'], 'email' => $post['email']), 'kept as stored: "' . $email . '"');
			pg_assert_same(array(), pg_user_form_names_to_check($post, $stored), 'and not checked');
		}
	}
}

function test_a_changed_name_is_checked()
{
	$stored = array('username' => 'ann', 'email' => 'ada at example');
	$opened = pg_form_opened_text($stored, pg_user_form_opened_kinds());

	foreach (array('', 'still bad', 'ada@example.org') as $email) {
		$post = pg_user_form_posted_names(array('username' => 'ann', 'email' => $email, 'opened_values' => $opened), $stored);
		pg_assert_same($email, $post['email']);
		pg_assert_same(array('email'), pg_user_form_names_to_check($post, $stored), '"' . $email . '"');
	}

	$post = pg_user_form_posted_names(array('username' => '', 'email' => 'ada at example', 'opened_values' => $opened), $stored);
	pg_assert_same(array('username'), pg_user_form_names_to_check($post, $stored));
	pg_assert_same('username_required', pg_user_write_problem($post['username'], $post['email'], 5, array('username')));
	pg_assert_same('email_invalid', pg_user_write_problem('ann', '', 5, array('email')));
}

function test_a_typed_address_is_still_read_as_pasted()
{
	$post = pg_user_form_posted_names(array('username' => ' ann ', 'email' => " a\xE2\x80\x8Bda@example.org "), array('username' => 'ann', 'email' => 'x@example.org'));

	pg_assert_same('ann', $post['username']);
	pg_assert_same('ada@example.org', $post['email']);
}

// A form without the hidden field sent the same address again.
function test_the_same_address_sent_again_is_not_checked()
{
	$stored = array('username' => 'ann', 'email' => 'ada at example');
	pg_assert_same(array(), pg_user_form_names_to_check(pg_user_form_posted_names($stored, $stored), $stored));
}

// What the browser would hold back is drawn as it is stored.
function test_the_boxes_of_an_old_name_hold_nothing_back()
{
	pg_assert_contains('type="email"', pg_user_form_email_attributes('ada@example.com'));
	pg_assert_contains('data-inputmask-alias="email"', pg_user_form_email_attributes('ada@example.com'));
	pg_assert_contains(' required', pg_user_form_email_attributes('ada@example.com'));

	foreach (array('ada at example', 'Ada <ada@example.com>') as $email) {
		$attributes = pg_user_form_email_attributes($email);
		pg_assert_contains('type="text"', $attributes, $email);
		pg_assert_false(strpos($attributes, 'inputmask') !== false, 'a mask would rewrite ' . $email);
		pg_assert_contains(' required', $attributes, 'it cannot be emptied');
	}

	pg_assert_contains('type="email"', pg_user_form_email_attributes(''));
	pg_assert_false(strpos(pg_user_form_email_attributes(''), 'required') !== false, 'an empty one may stay empty');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_user.php');
	pg_assert_contains('pg_user_form_email_attributes($email)', $source);
	pg_assert_contains("((\$username !== '') ? ' required' : '')", $source);
	pg_assert_contains('pg_user_form_names_to_check($_POST, $stored_names)', $source);
}

function test_the_users_list_checks_only_the_name_it_changes()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/user_list_edit.php');
	pg_assert_same(2, substr_count($source, '$user_id, array($field))'), 'the stored other half is not checked');
}
