<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the software directory's default page-type screens drawn in the
 * panel frame (a site without the page, or a visitor kept to the panel):
 * the registration and membership entrance and email preferences are drawn
 * on look A's recipes, keep the field names their handlers read, fit a
 * phone (no fixed-size field), and never print a refused password back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $code (PHP, after functions.php and the site constants a screen
// reads) in a PHP process of its own and returns what it printed. Its own
// process, because the constants must not be defined for the tests after
// this one. Null when PHP cannot be started again.
function default_page_type_screens_test_run($code, $session = array())
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgdefscr');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, '<?php' . "\n"
		. "define('PG_TEST_RUNNER', true);\n"
		. 'require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . ";\n"
		. 'require_once ' . var_export(PG_FUNCTIONS_DIR . '/liveform.class.php', true) . ";\n"
		. "foreach (array('REMEMBER_ME' => true, 'FORGOT_PASSWORD_LINK' => true, 'STRONG_PASSWORD' => true,\n"
		. "\t'PASSWORD_HINT' => true, 'CAPTCHA' => false, 'OPT_IN_LABEL' => 'News', 'URL_SCHEME' => 'https://',\n"
		. "\t'MEMBER_ID_LABEL' => 'Member ID', 'HOSTNAME' => 'example.org', 'PATH' => '/', 'OUTPUT_PATH' => '/',\n"
		. "\t'SOFTWARE_DIRECTORY' => 'pinegrap', 'OUTPUT_SOFTWARE_DIRECTORY' => 'pinegrap') as \$name => \$value) {\n"
		. "\tif (!defined(\$name)) define(\$name, \$value);\n"
		. "}\n"
		. "\$_SESSION = array('software' => array('token' => 't', 'liveforms' => " . var_export($session, true) . "));\n"
		. "\$_GET = array('send_to' => '/shop');\n"
		. "pg_render_layout_type('system');\n"
		. "try {\n"
		. $code . "\n"
		. "} catch (Throwable \$e) {\n"
		. "\techo 'STOPPED: ' . get_class(\$e) . ' ' . \$e->getMessage();\n"
		. "}\n");

	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $output);
	@unlink($file);

	return implode("\n", $output);
}

// What every default screen shares: look A's fields and buttons, none of
// the system layout's fixed-width inputs and tables.
function default_page_type_screens_test_in_look($html, $what)
{
	pg_assert_false(strpos($html, 'STOPPED') !== false, $what . ': drawn');
	pg_assert_contains('class="pg-input', $html, $what . ': look A fields');
	pg_assert_contains('pg-button pg-button-fill', $html, $what . ': look A buttons');
	pg_assert_false(strpos($html, 'software_input_') !== false, $what . ': no system layout fields');
	pg_assert_false(strpos($html, '<table') !== false, $what . ': no layout table');
	pg_assert_false((bool) preg_match('/<input[^>]*\ssize="/', $html), $what . ': no fixed-size field (390 px)');
}

function test_default_screen_rows_tie_help_to_the_field()
{
	$row = pg_secure_field_row('Password', 'pw', '<input type="password" name="password" id="pw" class="pg-input">', 'Ten characters');

	pg_assert_contains('<label class="pg-field-label" for="pw">Password</label>', $row, 'the label names the field');
	pg_assert_contains('<input aria-describedby="pw_help" type="password"', $row, 'the help is tied to the field');
	pg_assert_contains('<div class="pg-field-help" id="pw_help">Ten characters</div>', $row, 'the help line');
	pg_assert_false(strpos(pg_secure_field_row('A', 'a', '<input id="a">'), 'aria-describedby') !== false, 'no help, no tie');

	$check = pg_secure_check_row('n', '<input type="checkbox" id="n" class="pg-checkbox">', 'News');
	pg_assert_contains('<label class="pg-text-2" for="n">News</label>', $check, 'the box and its label');
}

function test_default_registration_entrance_in_the_look()
{
	$html = default_page_type_screens_test_run(
		'require_once ' . var_export(PG_FUNCTIONS_DIR . '/get_registration_entrance.php', true) . ";\n"
		. "echo get_registration_entrance();");

	if ($html === null) {
		return;
	}

	default_page_type_screens_test_in_look($html, 'registration entrance');
	pg_assert_contains('<h1 class="h4 mb-5"><i class="bi bi-box-arrow-in-right', $html, 'Login is the heading');
	pg_assert_contains('<h2 class="h4 mb-5"><i class="bi bi-person-plus', $html, 'Register a card of its own');

	foreach (array('id="login-form"', 'id="register-form"', 'name="login" value="true"', 'name="register" value="true"',
		'name="email" id="login_email"', 'name="password" id="login_password"', 'name="login_remember_me"',
		'name="first_name"', 'name="last_name"', 'name="username"', 'name="email" id="register_email"',
		'name="password" id="register_password"', 'name="password_verify"', 'name="password_hint"',
		'name="register_remember_me"', 'name="opt_in"', 'name="submit_register"',
		'name="send_to" value="/shop"', 'forgot_password.php?send_to=%2Fshop') as $needle) {
		pg_assert_contains($needle, $html, 'registration entrance keeps ' . $needle);
	}

	pg_assert_contains('aria-describedby="register_password_help"', $html, 'the strong password rules under the new password');
}

function test_default_membership_entrance_in_the_look()
{
	$html = default_page_type_screens_test_run(
		'require_once ' . var_export(PG_FUNCTIONS_DIR . '/get_membership_entrance.php', true) . ";\n"
		. "echo get_membership_entrance();");

	if ($html === null) {
		return;
	}

	default_page_type_screens_test_in_look($html, 'membership entrance');

	foreach (array('name="login" value="true"', 'name="register" value="true"', 'name="u"', 'name="p"',
		'name="member_id"', 'name="first_name"', 'name="last_name"', 'name="username"', 'name="email_address"',
		'name="opt_in"', 'name="submit_register"',
		'<label class="pg-field-label" for="member_id">Member ID' . pg_secure_required_mark() . '</label>') as $needle) {
		pg_assert_contains($needle, $html, 'membership entrance keeps ' . $needle);
	}

	pg_assert_false(strpos($html, 'name="password') !== false, 'the password is asked for after the link');
}

// A refused sign-in or sign-up came back with the typed passwords printed
// into the page source as the fields' values.
function test_default_membership_entrance_refused_submit_keeps_no_password()
{
	$html = default_page_type_screens_test_run(
		'require_once ' . var_export(PG_FUNCTIONS_DIR . '/get_membership_entrance.php', true) . ";\n"
		. "echo get_membership_entrance();",
		array('membership_entrance' => array(0 => array(
			'token' => array('value' => 't'), '__prefill' => false,
			'u' => array('value' => 'ada'), 'p' => array('value' => 'Login-Secret-1'),
			'member_id' => array('value' => 'M-7'), 'password' => array('value' => 'Register-Secret-2'),
			'password_verify' => array('value' => 'Register-Secret-2')))));

	if ($html === null) {
		return;
	}

	pg_assert_false(strpos($html, 'STOPPED') !== false, 'drawn');
	pg_assert_false(strpos($html, 'Login-Secret-1') !== false, 'the login password is not printed back');
	pg_assert_false(strpos($html, 'Register-Secret-2') !== false, 'the new password and its copy are not printed back');
	pg_assert_contains('value="M-7"', $html, 'the other fields are kept');
}

function test_default_email_preferences_in_the_look()
{
	$html = default_page_type_screens_test_run(
		"echo pg_email_preferences_default_form(array(\n"
		. "\t'messages' => '', 'attributes' => 'action=\"/pinegrap/email_preferences.php\" method=\"post\"',\n"
		. "\t'contact_groups' => array(array('id' => 4, 'name' => 'Offers', 'description' => 'Once a month <b>'), array('id' => 5, 'name' => 'News', 'description' => '')),\n"
		. "\t'sms_opt_in' => false, 'my_account_url' => '/my-account', 'system' => '<input type=\"hidden\" name=\"id\" value=\"x\">'));");

	if ($html === null) {
		return;
	}

	default_page_type_screens_test_in_look($html, 'email preferences');

	pg_assert_contains('<span class="d-block pg-text-meta">Once a month &lt;b&gt;</span>', $html, "a list's text, escaped");
	pg_assert_same(1, substr_count($html, 'pg-text-meta">'), 'no line for a list without a text');

	foreach (array('name="email_address"', 'name="opt_in"', 'name="contact_group_4"', 'name="submit" value="Update"',
		'name="id" value="x"', 'class="contact_groups mb-5"', 'href="/my-account" class="pg-button pg-button-quiet cancel_button"') as $needle) {
		pg_assert_contains($needle, $html, 'email preferences keeps ' . $needle);
	}

	pg_assert_false(strpos($html, 'name="opt_in_sms"') !== false, 'no SMS box while it is not offered');
}

// A provider sign-in that matched no account comes back to the membership
// entrance with a notice that explains the step. A Membership Entrance page
// on the system layout printed only output_errors(), so the notice was
// never shown there (desktop or mobile), as on the default screen before.
function test_membership_entrance_system_page_shows_the_sign_in_notice()
{
	foreach (array('desktop', 'mobile') as $device_type) {
		$html = default_page_type_screens_test_run(
			'require_once ' . var_export(PG_FUNCTIONS_DIR . '/includes/fn/signin.php', true) . ";\n"
			. 'require_once ' . var_export(PG_FUNCTIONS_DIR . '/get_membership_entrance.php', true) . ";\n"
			. "\$_SESSION['software']['google_membership_pending'] = array('provider' => 'google', 'time' => time());\n"
			. "echo get_membership_entrance(array('page_id' => '7', 'device_type' => '" . $device_type . "'));",
			array('membership_entrance' => array(0 => array('token' => array('value' => 't'), '__prefill' => false))));

		if ($html === null) {
			return;
		}

		pg_assert_false(strpos($html, 'STOPPED') !== false, $device_type . ': drawn');
		pg_assert_contains('Your Google account is verified.', $html, $device_type . ': the sign-in notice is shown');
	}
}
