<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the software directory's screens which draw a page of a given
 * type (includes/fn/forms.php get_*_screen()) keep a visitor held off the
 * site's pages (maintenance mode, the country restriction) on their built-in
 * form instead of the site's page, while the mail bodies built from the same
 * functions keep the designed page.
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

// Held while maintenance mode holds, never for a mail body.
function test_maintenance_entrance_screens_kept_to_panel()
{
	$now = 2000000000;
	$on = array('on' => true, 'until' => 0, 'allow' => array());
	$off = array('on' => false, 'until' => 0, 'allow' => array());

	pg_assert_true(pg_page_type_screen_kept_to_panel(false, $on, $now));
	pg_assert_true(pg_page_type_screen_kept_to_panel(false, array('on' => true, 'until' => $now + 600, 'allow' => array()), $now));
	pg_assert_false(pg_page_type_screen_kept_to_panel(false, $off, $now));
	pg_assert_false(pg_page_type_screen_kept_to_panel(false, array('on' => true, 'until' => $now - 60, 'allow' => array()), $now));
	pg_assert_false(pg_page_type_screen_kept_to_panel(true, $on, $now));
}

// Every get_*_screen() that draws a page of a type through
// pg_page_type_live_row() asks the gate first, so its page is never drawn
// for a visitor kept to the panel; the affiliate welcome is only a mail body.
function test_maintenance_entrance_screens_source_asks_gate()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/forms.php');

	preg_match_all('/\nfunction (get_[a-z_]+_screen)\(([^)]*)\)\s*\{(.*?)\n\}/s', $source, $matches, PREG_SET_ORDER);

	$checked = array();
	foreach ($matches as $match) {
		$name = $match[1];
		$body = $match[3];
		if ((strpos($body, 'pg_page_type_live_row(') === false)) {
			continue;
		}
		$checked[] = $name;
		$asks = (strpos($body, 'pg_page_type_screen_kept_to_panel(') !== false)
			|| (strpos($body, 'pg_sign_in_kept_to_panel()') !== false);
		if ($name === 'get_affiliate_welcome_screen') {
			pg_assert_false($asks, $name . ' is a mail body and keeps its page');
			continue;
		}
		pg_assert_true($asks, $name . ' asks whether the visitor is kept to the panel');
		if ($asks && ($name !== 'get_error_screen')) {
			pg_assert_true(strpos($body, 'pg_page_type_screen_kept_to_panel(') < strpos($body, 'pg_page_type_live_row(')
				|| strpos($body, 'pg_sign_in_kept_to_panel()') < strpos($body, 'pg_page_type_live_row('),
				$name . ' asks before it reads the page');
		}
	}

	// The error screen asks before it reads either the designed or the legacy
	// error page.
	$error = (string) strstr($source, 'function get_error_screen(');
	pg_assert_true(strpos($error, 'pg_page_type_screen_kept_to_panel()') < strpos($error, 'pg_sw_error_page_id()'), 'get_error_screen asks before the designed error page');

	foreach (array(
		'get_registration_entrance_screen', 'get_membership_entrance_screen',
		'get_registration_confirmation_screen', 'get_membership_confirmation_screen',
		'get_my_account_profile_screen', 'get_email_preferences_screen',
		'get_view_order_screen', 'get_update_address_book_screen',
		'get_forgot_password_screen', 'get_login_screen', 'get_logout_screen',
		'get_affiliate_sign_up_form_screen', 'get_affiliate_sign_up_confirmation_screen',
		'get_affiliate_welcome_screen', 'get_error_screen') as $name) {
		pg_assert_true(in_array($name, $checked, true), $name . ' is checked');
	}
}

// The mail bodies built from these screens say so, and keep the designed page.
function test_maintenance_entrance_screens_mail_bodies_keep_page()
{
	$root = PG_FUNCTIONS_DIR;

	pg_assert_contains('get_affiliate_sign_up_confirmation_screen(true)', (string) pg_test_read_source($root . '/affiliate_sign_up_form.php'));
	pg_assert_contains('get_registration_confirmation_screen(HOSTNAME_SETTING)', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/auth.php'));
	pg_assert_contains('get_membership_confirmation_screen(HOSTNAME_SETTING)', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/auth.php'));
}

// logout.php sends a signed-out visitor to the designed logout page only when
// that visitor may see the site's pages.
function test_maintenance_entrance_screens_logout_redirect_asks_gate()
{
	pg_assert_contains("(function_exists('pg_sw_page_type_widget_url') && !pg_page_type_screen_kept_to_panel())",
		(string) pg_test_read_source(PG_FUNCTIONS_DIR . '/logout.php'));
}

// The form handlers send a visitor kept off the site's pages back to the
// software directory's screen, never to the site's page of the type.
function test_maintenance_entrance_screens_handlers_return_to_screen()
{
	foreach (array(
		'email_preferences.php' => "pg_page_type_screen_kept_to_panel() ? null : pg_page_type_live_row('email preferences', 'page_name')",
		'my_account_profile.php' => "pg_page_type_screen_kept_to_panel() ? null : pg_page_type_live_row('my account profile')",
		'update_address_book.php' => "pg_page_type_screen_kept_to_panel() ? null : pg_page_type_live_row('update address book')") as $file => $needle) {
		pg_assert_contains($needle, (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file));
	}
}
