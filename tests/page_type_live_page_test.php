<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the lookup of a page type's single page (the sign-in, account,
 * order, affiliate and error screens): a page in the Recycle Bin keeps its
 * page_type and must not be taken for the site's page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The bin's folders are left out of the query; a site with no bin reads by type alone.
function test_page_type_live_sql_leaves_bin_out()
{
	pg_assert_same(
		"SELECT page_id FROM page WHERE page_type = 'login' AND page_folder NOT IN (4,12) ORDER BY page_id LIMIT 1",
		pg_page_type_live_sql('login', 'page_id', array(4, 12)),
		'bin folders left out'
	);
	pg_assert_same(
		"SELECT page_name FROM page WHERE page_type = 'forgot password' ORDER BY page_id LIMIT 1",
		pg_page_type_live_sql('forgot password', 'page_name', array()),
		'no bin'
	);
}

// Every screen and link that reads a sign-in page type asks the live lookup,
// so a deleted legacy login page is no longer drawn at /pinegrap/ (#12591).
function test_page_type_live_lookups_used()
{
	$forms = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/forms.php');
	foreach (array('login', 'logout', 'forgot password', 'registration entrance') as $type) {
		pg_assert_contains("pg_page_type_live_row('" . $type . "')", $forms, $type . ' screen');
		pg_assert_false(strpos($forms, "WHERE page_type = '" . $type . "'\"") !== false, $type . ' raw lookup gone');
	}
	$widgets = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_account.php');
	pg_assert_false(strpos($widgets, 'FROM page WHERE page_type =') !== false, 'account widgets');
	pg_assert_contains("pg_page_type_live_row('forgot password', 'page_name')", (string) file_get_contents(PG_FUNCTIONS_DIR . '/forgot_password.php'));
	pg_assert_contains("pg_page_type_live_row('registration entrance'", (string) file_get_contents(PG_FUNCTIONS_DIR . '/registration_entrance.php'));
}

// The other system screens of forms.php and the screens that build a link to
// their page read the live lookup too, so a page sent to the Recycle Bin is no
// longer drawn (#14901).
function test_system_screen_live_lookups_used()
{
	$forms = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/forms.php');
	$types = array(
		'membership entrance', 'registration confirmation', 'membership confirmation',
		'my account profile', 'email preferences', 'view order', 'update address book',
		'error', 'affiliate sign up form', 'affiliate sign up confirmation', 'affiliate welcome',
	);
	foreach ($types as $type) {
		pg_assert_contains("pg_page_type_live_row('" . $type . "')", $forms, $type . ' screen');
	}
	pg_assert_false(strpos($forms, "FROM page WHERE page_type = '") !== false, 'no raw page type lookup in forms.php');
	$files = array(
		'my_account_profile.php' => "pg_page_type_live_row('my account profile')",
		'update_address_book.php' => "pg_page_type_live_row('update address book')",
		'membership_entrance.php' => "pg_page_type_live_row('membership entrance'",
		'order_history_view_order.php' => "pg_page_type_live_row('view order')",
		'email_preferences.php' => "pg_page_type_live_row('email preferences'",
	);
	foreach ($files as $file => $call) {
		$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains($call, $code, $file);
		pg_assert_false(strpos($code, 'FROM page WHERE page_type =') !== false, $file . ' raw lookup gone');
	}
}

// Whether a provider sign-in (Google, Microsoft, Apple) may open an account:
// an entrance page in the Recycle Bin does not count, one outside it does,
// and so does a designed page carrying the widget (#17556).
function test_social_signup_needs_an_entrance_page_outside_the_bin()
{
	$auth = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/auth.php');
	preg_match('/function pg_google_signup_allowed\(\)\s*\{(.*?)\n\}/s', $auth, $m);
	pg_assert_true(isset($m[1]), 'the function is found');
	if (!isset($m[1])) {
		return;
	}
	pg_assert_false(stripos($m[1], 'FROM page') !== false, 'no lookup by type alone');
	if (stripos($m[1], 'FROM page') !== false) {
		return;
	}

	// The function as it stands, over a list of live pages and widgets.
	$body = str_replace(
		array("function_exists('pg_member_widget_published')", 'pg_member_widget_published(', 'pg_page_type_live_row('),
		array('true', '$widget(', '$live('),
		$m[1]
	);
	$allowed = eval('return function ($live, $widget) {' . $body . '};');
	$run = function ($pages, $widgets) use ($allowed) {
		return $allowed(
			function ($type) use ($pages) {
				return in_array($type, $pages, true) ? array('page_id' => '7') : null;
			},
			function ($type) use ($widgets) {
				return in_array($type, $widgets, true);
			}
		);
	};
	pg_assert_same(false, $run(array(), array()), 'no page outside the bin, no widget');
	pg_assert_same(true, $run(array('registration entrance'), array()), 'a live registration page, the membership page binned');
	pg_assert_same(true, $run(array('membership entrance'), array()), 'a live membership page, the registration page binned');
	pg_assert_same(false, $run(array('login'), array()), 'a sign-in page opens no account');
	pg_assert_same(true, $run(array(), array('registration')), 'a designed registration page');
	pg_assert_same(true, $run(array(), array('membership')), 'a designed membership page');
}
