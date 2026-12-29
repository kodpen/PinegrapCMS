<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Registration Entrance's default screen
 * (get_registration_entrance(), system layout): what a query string or a
 * refused submit puts back on it, and the login form's account field.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Draws the default screen in a PHP process of its own and returns its
// markup, or the error that stopped it. Its own process, because the screen
// reads REMEMBER_ME, CAPTCHA, HOSTNAME and other constants only a site's
// configuration defines, which the tests after this one must not find
// defined. $session is the liveform state a refused submit leaves
// ($_SESSION['software']['liveforms']). Null when PHP cannot be started again.
function registration_entrance_test_draw($get, $session = array())
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgregent');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, '<?php' . "\n"
		. "define('PG_TEST_RUNNER', true);\n"
		. 'require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . ";\n"
		. 'require_once ' . var_export(PG_FUNCTIONS_DIR . '/liveform.class.php', true) . ";\n"
		. 'require_once ' . var_export(PG_FUNCTIONS_DIR . '/get_registration_entrance.php', true) . ";\n"
		. "foreach (array('REMEMBER_ME' => true, 'FORGOT_PASSWORD_LINK' => true, 'STRONG_PASSWORD' => false,\n"
		. "\t'PASSWORD_HINT' => false, 'CAPTCHA' => false, 'OPT_IN_LABEL' => 'News', 'URL_SCHEME' => 'https://',\n"
		. "\t'HOSTNAME' => 'example.org', 'PATH' => '/', 'OUTPUT_PATH' => '/', 'SOFTWARE_DIRECTORY' => 'pinegrap',\n"
		. "\t'OUTPUT_SOFTWARE_DIRECTORY' => 'pinegrap') as \$name => \$value) {\n"
		. "\tif (!defined(\$name)) define(\$name, \$value);\n"
		. "}\n"
		. "\$_SESSION = array('software' => array('token' => 't', 'liveforms' => " . var_export($session, true) . "));\n"
		. '$_GET = ' . var_export($get, true) . ";\n"
		. "pg_render_layout_type('system');\n"
		. "try {\n"
		. "\techo get_registration_entrance();\n"
		. "} catch (Throwable \$e) {\n"
		. "\techo 'STOPPED: ' . get_class(\$e) . ' ' . \$e->getMessage();\n"
		. "}\n");

	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $output);
	@unlink($file);

	return implode("\n", $output);
}

// The liveform state of a refused submit: every posted field as a value,
// the token among them.
function registration_entrance_test_refused($fields)
{
	$form = array('token' => array('value' => 't'), '__prefill' => false);

	foreach ($fields as $name => $value) {
		$form[$name] = array('value' => $value);
	}

	return array(0 => $form);
}

// The page itself (get_page.php draws it, with no clean-up of the query
// string) opened with ?send_to[]=x: the screen stopped on urlencode() and
// h() with a TypeError instead of drawing the forms.
function test_registration_entrance_send_to_list_counts_as_none()
{
	$html = registration_entrance_test_draw(array('send_to' => array('/shop'), 'allow_guest' => 'true'));

	if ($html === null) {
		return;
	}

	pg_assert_false(strpos($html, 'STOPPED') !== false, 'the screen is drawn');
	pg_assert_contains('id="register-form"', $html, 'the register form is drawn');
	pg_assert_contains('<input type="hidden" name="send_to" value="">', $html, 'a list is no address to go on to');

	$html = registration_entrance_test_draw(array('send_to' => '/shop?a=1&b=2'));
	pg_assert_contains('name="send_to" value="/shop?a=1&amp;b=2"', $html, 'a single address is kept, escaped');
	pg_assert_contains('forgot_password.php?send_to=%2Fshop%3Fa%3D1%26b%3D2"', $html, 'and carried to Forgot password');
}

// A refused submit comes back with what was typed, never with a password:
// the login form refused for an empty address and the register form refused
// for a taken username printed the typed passwords into the page source as
// value="…" (the registration widget leaves them out as well).
function test_registration_entrance_refused_submit_keeps_no_password()
{
	$html = registration_entrance_test_draw(array(), array(
		'login' => registration_entrance_test_refused(array('email' => '', 'password' => 'Login-Secret-1')),
		'register' => registration_entrance_test_refused(array(
			'first_name' => 'Ada', 'last_name' => 'Lovelace', 'username' => 'ada', 'email' => 'ada@example.org',
			'password' => 'Register-Secret-2', 'password_verify' => 'Register-Secret-2', 'opt_in' => '1')),
	));

	if ($html === null) {
		return;
	}

	pg_assert_false(strpos($html, 'STOPPED') !== false, 'the screen is drawn');
	pg_assert_false(strpos($html, 'Login-Secret-1') !== false, 'the login password is not printed back');
	pg_assert_false(strpos($html, 'Register-Secret-2') !== false, 'the new password and its copy are not printed back');
	pg_assert_contains('name="first_name" id="first_name" value="Ada"', $html, 'the other fields are kept');
	pg_assert_contains('value="ada@example.org"', $html, 'the address is kept');
}

// The login form takes an email address or a username (validate_login()),
// but the default screen drew its account field as type="email" labelled
// Email: the browser refused a username before it was sent. The same fault
// the login page and the login region had (login_identifier_field_test.php).
function test_registration_entrance_login_field_takes_a_username()
{
	$html = registration_entrance_test_draw(array());

	if ($html === null) {
		return;
	}

	pg_assert_true((bool) preg_match('/<input type="text" name="email" id="login_email"[^>]*autocomplete="username"/', $html), 'a text field password managers fill with the account name');
	pg_assert_contains('<label class="pg-field-label" for="login_email">Email or username</label>', $html, 'the label names both');
	pg_assert_true((bool) preg_match('/<input type="email" name="email" id="register_email"[^>]*autocomplete="email"/', $html), 'the register form still asks for an address');

	$template = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/templates/registration_entrance.php');
	$login = substr($template, 0, (int) strpos($template, '<?=$login_system?>'));
	pg_assert_false(strpos($login, 'type="email"') !== false, 'the generated layout: the login field takes a username');
	pg_assert_contains("h(lang('Email or username'))", $login, 'the generated layout: the label names both');
	pg_assert_contains('autocomplete="username"', $login, 'the generated layout: filled with the account name');
}

// A custom layout's buttons carry no name, so the KVKK lines went in front
// of the page's first submit button: the login form's. The consent box was
// drawn under Login and never posted with a sign-up. They go in front of the
// first button after the sign-up's password copy (password_verify), which a
// login form never has.
function test_registration_entrance_kvkk_on_the_register_form_of_a_custom_layout()
{
	$layout = '<form id="login-form"><input type="password" name="password"><button type="submit" class="btn">Login</button></form>'
		. '<form id="guest-form"><button type="submit" class="btn">Continue</button></form>'
		. '<form id="register-form"><input type="password" name="password"><input type="password" name="password_verify">'
		. '<button type="submit" class="btn">Register</button></form>';
	$out = pg_legal_kvkk_signup_html($layout, array(), '/kvkk', 'I consent');
	$at = strpos($out, 'pg-legal-kvkk');

	pg_assert_true($at !== false, 'the lines are drawn');
	pg_assert_true($at > strpos($out, 'id="register-form"'), 'not on the login or the guest form');
	pg_assert_true($at < strpos($out, '>Register</button>'), 'in front of the register button');

	$widget = '<form><input name="email"><input type="password" name="password"><button class="btn" type="submit">Sign up</button></form>';
	pg_assert_contains('</div><button class="btn" type="submit">', pg_legal_kvkk_signup_html($widget, array(), '', 'I consent'), 'a form without the copy: its first submit control');
}

// A post that is neither of the screen's forms (a program's, or one whose
// marker is missing) went through every branch and left a blank page.
function test_registration_entrance_post_of_neither_form_goes_back()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/registration_entrance.php');

	pg_assert_same(1, preg_match('~\} else \{\s+header\(\'Location: \' \. URL_SCHEME \. HOSTNAME \. PATH \. SOFTWARE_DIRECTORY \. \'/registration_entrance\.php\' \. \$query_string\);\s+exit\(\);\s+\}\s+\}\s*$~', $source), 'the last branch sends the visitor back');
}
