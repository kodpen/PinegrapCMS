<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the lookup of a page type's single page (login, logout, forgot
 * password, registration entrance): a page in the Recycle Bin keeps its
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
