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
