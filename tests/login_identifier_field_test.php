<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The sign-in forms take an email address or a username in the "email"
 * field (index.php, validate_login()). The login page on the system layout
 * and the login region's form drew it as type="email" labelled "Email", so
 * the browser refused a username before it was sent, and an attempt refused
 * for its password came back with the username stuck in a field the browser
 * would not submit.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * The source between two markers of a file.
 */
function _login_identifier_slice($file, $from, $to)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, $from);
	$end = ($start === false) ? false : strpos($source, $to, $start);

	return (($start === false) || ($end === false)) ? '' : substr($source, $start, $end - $start);
}

function _login_identifier_assert_field($slice, $what)
{
	pg_assert_true($slice !== '', $what . ': found');
	pg_assert_false((bool) preg_match("/'type'\s*=>\s*'email'/", $slice), $what . ': the account field takes a username as well');
	pg_assert_contains("lang('Email or username')", $slice, $what . ': the label names both');
	pg_assert_contains("'autocomplete' => 'username'", $slice, $what . ': password managers fill the account name');
}

function test_login_page_system_layout_takes_a_username()
{
	_login_identifier_assert_field(
		_login_identifier_slice('get_login.php', "} elseif (\$layout_type == 'system' || !\$layout_type) {", '// Otherwise the layout is custom.'),
		'system layout login page');
}

function test_login_region_form_takes_a_username()
{
	_login_identifier_assert_field(
		_login_identifier_slice('includes/fn/forms.php', 'function get_login_region_content(', 'function get_salutation_options('),
		'login region form');
}

/**
 * The input tag of one field in a layout template.
 */
function _login_identifier_template_tag($source, $name)
{
	preg_match_all('/<input\s[^>]*>/s', $source, $tags);

	foreach ($tags[0] as $tag) {
		if (preg_match('/\sname="' . preg_quote($name, '/') . '"/', $tag)) {
			return $tag;
		}
	}

	return '';
}

// The installer's lock screen checks an administrator by address or username.
function test_installer_lock_names_both()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/install/states.php');

	pg_assert_contains("pg_install_ui_field(lang('Email or username'), '<input type=\"text\" class=\"pg-input\" id=\"install_unlock_username\"", $source, 'the lock screen');
}

// The layout templates draw a page whose layout nobody edited. Each posts to
// a script that reads an email address or a username.
function test_layout_templates_take_a_username()
{
	$fields = array(
		'login.php'                  => 'email',
		'registration_entrance.php'  => 'email',
		'membership_entrance.php'    => 'u',
		'change_password.php'        => 'email_address',
		'change_password_system.php' => 'email_address',
	);

	foreach ($fields as $file => $name) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/templates/' . $file);
		$tag = _login_identifier_template_tag($source, $name);

		pg_assert_true($tag !== '', $file . ': the account field is found');
		pg_assert_contains('type="text"', $tag, $file . ': the browser lets a username through');
		pg_assert_contains('autocomplete="username"', $tag, $file . ': password managers fill the account name');

		preg_match('/\sid="([^"]+)"/', $tag, $id);
		$label = preg_match('/<label for="' . preg_quote($id[1] ?? '', '/') . '">(.*?)<\/label>/s', $source, $match) ? $match[1] : '';
		pg_assert_contains("lang('Email or username')", $label, $file . ': the label names both');
	}
}

// Text fields that used to be type="email" keep the phone's e-mail keyboard
// and do not start with a capital letter.
function test_layout_templates_keep_the_email_keyboard()
{
	$fields = array(
		'login.php'                  => 'email',
		'change_password.php'        => 'email_address',
		'change_password_system.php' => 'email_address',
	);

	foreach ($fields as $file => $name) {
		$tag = _login_identifier_template_tag((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/templates/' . $file), $name);

		pg_assert_contains('inputmode="email"', $tag, $file . ': e-mail keyboard');
		pg_assert_contains('autocapitalize="none"', $tag, $file . ': no capital letter');
	}
}

function test_membership_entrance_system_layout_names_both()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_membership_entrance.php');

	pg_assert_same(2, preg_match_all("/lang\('Email or username'\) \. ':<\/label><\/td>\s*<td>' \. [^\n]*'name'=>'u'[^\n]*'autocomplete'=>'username'/", $source), 'both system layouts name both beside the account field');
}

// A browser strips the spaces around a type="email" value, not around a text
// one: a pasted address with a space at its end must still sign in.
function test_spaces_around_the_account_name_are_dropped()
{
	$request = $_REQUEST;
	$_REQUEST = array('email' => " admin@example.test \t", 'password' => 'x');

	$form = new liveform('login_identifier_spaces');
	$form->add_fields_to_session();
	$value = $form->get_field_value('email');
	$form->remove();

	$_REQUEST = $request;

	pg_assert_same('admin@example.test', $value, 'the posted name is trimmed');
}
