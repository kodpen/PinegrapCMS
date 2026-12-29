<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the visitor password pages (forgot, set and change password):
 * the reset link carries the page the visitor came from, a link opens one
 * password change only, a refused post prints no password back, and a
 * disabled account's link draws no form.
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
require_once(__DIR__ . '/helpers/php_run.php');

// The forgot password form's send_to (the widget's redirect page, or the
// ?send_to= of the page that linked to it) reaches the set password page,
// which reads it from its own address. The home page is the default and
// adds nothing; a foreign or protocol-relative target is dropped.
function test_password_reset_link_carries_send_to()
{
	$base = 'https://example.com/set-password';
	$home = defined('PATH') ? PATH : '/';

	pg_assert_same($base . '?k=abc123', pg_password_reset_link($base, 'abc123', ''), 'no send_to');
	pg_assert_same($base . '?k=abc123', pg_password_reset_link($base, 'abc123', $home), 'the home page adds nothing');
	pg_assert_same($base . '?k=abc123&send_to=%2Fcheckout%3Fstep%3D2', pg_password_reset_link($base, 'abc123', '/checkout?step=2'), 'a same-site path rides along');
	pg_assert_same($base . '?k=abc123', pg_password_reset_link($base, 'abc123', 'https://evil.example/'), 'another site is dropped');
	pg_assert_same($base . '?k=abc123', pg_password_reset_link($base, 'abc123', '//evil.example/'), 'a protocol-relative target is dropped');
	pg_assert_same($base . '?k=abc123', pg_password_reset_link($base, 'abc123', array('/x')), 'an array counts as none');

	$code = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/password_reset_request.php');
	pg_assert_contains("\$reset_link = pg_password_reset_link(URL_SCHEME . HOSTNAME_SETTING . \$set_password_url, \$token['token'], \$send_to);", $code, 'the request builds its link with send_to');
	pg_assert_contains('pg_password_reset_request($email, $send_to,', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/forgot_password.php'), 'and forgot_password.php hands it over');
}

// The token is read, then cleared by the password write. Two posts of one
// link sent together both passed the read; the write now names the token
// too, and the post whose write changed no row answers as an invalid token.
function test_set_password_spends_the_token_once()
{
	$code = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/set_password.php');

	pg_assert_contains("WHERE user_id = '\" . e(\$user['id']) . \"' AND token = '\" . e(\$token_hash) . \"'\");", $code, 'the write names the token it spends');

	$write = strpos($code, "AND token = '\" . e(\$token_hash) . \"'\");");
	$check = strpos($code, 'if (mysqli_affected_rows(db::$con) < 1) {');
	$revoke = strpos($code, 'pg_auth_token_revoke_user($user[\'id\']);');
	pg_assert_true($write !== false && $check !== false && $check > $write, 'the write is checked');
	pg_assert_true($revoke !== false && $check < $revoke, 'before anything else runs');
}

// A refused post goes back to the form with its fields in the session, and
// the classic screens' prepare() writes a password field's value back into
// the page: a refused hint printed the new password into the HTML, a
// mismatched new password printed the current one. Every way back empties
// the password fields first (the widgets never fill them).
function test_refused_password_posts_print_no_password_back()
{
	$form = new liveform('pg_test_password_back');
	$form->assign_field_value('current_password', 'old secret');
	$form->assign_field_value('new_password', 'new secret');
	$form->assign_field_value('email_address', 'jane@example.com');
	pg_password_fields_clear($form, array('current_password', 'new_password'));
	pg_assert_same('', (string) $form->get_field_value('current_password'));
	pg_assert_same('', (string) $form->get_field_value('new_password'));
	pg_assert_same('jane@example.com', (string) $form->get_field_value('email_address'), 'other fields stay');
	$form->remove();

	$set = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/set_password.php');
	$at = strpos($set, 'if ($form->check_form_errors()) {');
	$clear = strpos($set, "pg_password_fields_clear(\$form, array('new_password'));", (int) $at);
	$back = strpos($set, 'go(($pg_return_to !== \'\')', (int) $at);
	pg_assert_true($at !== false && $clear !== false && $back !== false && $clear < $back, 'set password empties the password before going back');

	$change = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/change_password.php');
	$clear = "pg_password_fields_clear(\$liveform, array('current_password', 'new_password', 'new_password_verify'));\n";
	pg_assert_same(substr_count($change, 'go($pg_error_url);'), substr_count($change, $clear . '    go($pg_error_url);') + substr_count($change, $clear . '        go($pg_error_url);'), 'every way back empties the three fields first');
	pg_assert_same(2, substr_count($change, 'go($pg_error_url);'), 'the throttle refusal and the field errors');
}

// set_password.php and the classic screen answer a disabled account's link
// as an invalid one. The set password widget looked the token up without
// that condition, drew the form with the account's address, and the post
// was then refused.
function test_set_password_widget_refuses_a_disabled_account_link()
{
	$code = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_account.php');
	$at = strpos($code, 'function _render_system_widget_set_password(');
	$end = strpos($code, "\n}\n", (int) $at);
	$body = substr($code, (int) $at, (int) $end - (int) $at);
	pg_assert_contains("WHERE token = '\" . e(hash('sha256', \$token)) . \"'\" . pg_user_enabled_sql() . \" LIMIT 1\");", $body, 'a disabled account has no live link');
}

// The link of a "Forgot password" e-mail in German opened the page in the
// site's own language: the builder of the e-mail makes it for the language
// held. The panel's own screen takes none.
function test_password_reset_link_opens_the_page_in_the_language_of_the_mail()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/password_reset_request.php');
	$code = pg_test_function_source('pg_password_reset_request');
	$start = strpos($code, 'pg_outside_mail_account_lang(');
	$built = substr($code, $start, strpos($code, 'We received a request to reset your password', $start) - $start);

	pg_assert_contains('if (!$kept_to_panel) {', $built);
	pg_assert_contains('pg_confirm_address_path($set_password_url)', $built, 'a page in its language\'s directory');
	pg_assert_contains("pg_tr_redirect_script_url(\$reset_link, pg_tr_active() ? pg_tr_language() : '')", $built, 'the built-in screen with pg_lang');
	pg_assert_true(in_array('set_password.php', pg_tr_visitor_scripts(), true));
}

// The subject typed in the Forgot Password widget's settings, whose page box
// says "Built-in text e-mail": the text went out as "Reset Password".
function test_password_reset_built_in_text_takes_the_widget_subject()
{
	$got = pg_test_php_run('
		define("PG_FUNCTIONS_DIR", $pg_dir); define("URL_SCHEME", "https://"); define("HOSTNAME_SETTING", "example.test");
		define("ORGANIZATION_NAME", "Shop"); define("EMAIL_ADDRESS", "shop@example.test");
		$sent = array();
		function pg_widget_load($name) { require_once(PG_FUNCTIONS_DIR . "/includes/fn/widgets_account.php"); }
		function e($v) { return addslashes((string) $v); }
		function db($sql) { return strpos($sql, "SELECT") === false; }
		function db_value($sql) { return ""; }
		function db_item($sql) { return array("id" => 5, "username" => "jane", "email" => "jane@example.test", "role" => 3); }
		function pg_email_address_sql($c, $v) { return "1=1"; }
		function pg_user_enabled_sql() { return ""; }
		function pg_email_address_matches($a, $b) { return $a === $b; }
		function get_random_string($o) { return "abcdefgh12345678"; }
		function lang($t) { return is_array($t) ? $t["string"] : $t; }
		function pg_password_reset_link($u, $k, $to) { return $u . "?k=" . $k; }
		function pg_tr_text($t) { return "[" . $t . "]"; }
		function pg_tr_active() { return false; }
		function pg_site_lang($build) { return $build(); }
		function pg_tr_redirect_script_url($u, $l) { return $u; }
		function pg_log_lang($t) { return ""; }
		function log_activity() {}
		function email($m) { global $sent; $sent[] = $m["subject"]; return true; }
		require($pg_dir . "/includes/fn/outside_mail_language.php");
		require($pg_dir . "/includes/fn/password_reset_request.php");
		foreach (array("Own words", "") as $subject) {
			pg_password_reset_request("jane@example.test", "", "/set-password", array("widget_id" => 1, "page_id" => 0, "subject" => $subject, "chosen" => 0));
		}
		pg_password_reset_request("jane@example.test", "", "/set-password", null, true);
		echo json_encode($sent);');

	pg_assert_same(array('[Own words]', 'Reset Password', 'Reset Password'), $got, 'typed; empty; the panel\'s own screen');
}

// The colon of "Your password must contain at least:" is the screen's own: a
// pack that writes one too shows two.
function test_password_rules_line_has_one_colon_in_every_language()
{
	pg_assert_contains("lang('Your password must contain at least') . ':", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/auth.php'));

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/local/*/y.json') as $file) {
		$text = json_decode((string) file_get_contents($file), true)['Your password must contain at least'] ?? '';
		pg_assert_same(0, preg_match('/[:：]\s*$/u', $text), basename(dirname($file)) . ': ' . $text);
	}
}
