<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the developer lock (includes/fn/auth.php, developer_lock.php):
 * which DEVELOPER_PIN counts as configured, when a page in LOCKED_PAGES
 * sends a user to the lock, and who may open the lock screen.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// An empty or blank PIN is no PIN: nothing is locked and the lock screen
// says so instead of drawing a form nobody can fill.
function test_developer_pin_blank_is_not_configured()
{
	pg_assert_same('', pg_developer_pin(''));
	pg_assert_same('', pg_developer_pin('   '));
	pg_assert_same('', pg_developer_pin(" \t\n"));
	pg_assert_same('', pg_developer_pin(null));
	pg_assert_same('', pg_developer_pin(array('1234')));
	pg_assert_same('', pg_developer_pin(false));
}

// Spaces around the PIN cannot be typed into its digit slots.
function test_developer_pin_is_trimmed_text()
{
	pg_assert_same('1234', pg_developer_pin('1234'));
	pg_assert_same('1234', pg_developer_pin(' 1234 '));
	pg_assert_same('123456', pg_developer_pin(123456));
}

function test_developer_page_locked()
{
	$pages = array('welcome.php', 'barcode_menu.php');

	pg_assert_true(pg_developer_page_locked('welcome.php', $pages, '1234', ''), 'locked page, not unlocked');
	pg_assert_true(pg_developer_page_locked('welcome.php', $pages, '1234', md5('9999')), 'unlocked with an older PIN');
	pg_assert_true(pg_developer_page_locked('welcome.php', $pages, '1234', null), 'no stored unlock');
	pg_assert_same(false, pg_developer_page_locked('welcome.php', $pages, '1234', md5('1234')), 'unlocked with this PIN');
	pg_assert_same(false, pg_developer_page_locked('pages.php', $pages, '1234', ''), 'page not in the list');
	pg_assert_same(false, pg_developer_page_locked('welcome.php', $pages, '', ''), 'no PIN configured');
	pg_assert_same(false, pg_developer_page_locked('welcome.php', 'welcome.php', '1234', ''), 'a list that is not an array');
}

// A User role account with edit rights opens welcome.php, which the default
// configuration locks: the lock screen must let it enter the PIN instead of
// refusing it, or the panel's home page is shut to it for good.
function test_developer_lock_screen_admits_what_a_locked_page_admits()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/developer_lock.php');

	pg_assert_true(strpos($source, "validate_area_access(\$user, 'user')") !== false, 'the lock screen takes the User role');
	pg_assert_same(false, strpos($source, "validate_area_access(\$user, 'manager')"), 'not only Manager and above');
	pg_assert_true(strpos($source, 'pg_developer_pin(') !== false, 'a blank PIN is read as not configured');
}
