<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the panel's Duplicate link pressed twice
 * (includes/fn/duplicate_once.php): the second press lands on the link of
 * the copy just made and copied the copy.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/duplicate_once.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/duplicate_once.php');
}

function pg_test_duplicate_once_last()
{
	return array('kind' => 'menu', 'source' => 13, 'copy' => 19, 'at' => 1000, 'url' => '/pinegrap/edit_menu.php?id=19');
}

function test_duplicate_once_second_press_opens_the_copy_already_made()
{
	$last = pg_test_duplicate_once_last();

	pg_assert_same(true, pg_duplicate_is_repeat($last, 'menu', 13, 1000), 'the same link, before the copy was drawn');
	pg_assert_same(true, pg_duplicate_is_repeat($last, 'menu', 19, 1001), 'the link of the copy, at the same place');
	pg_assert_same(true, pg_duplicate_is_repeat($last, 'menu', 19, 1003), 'the last second of the window');
}

function test_duplicate_once_a_later_or_other_copy_is_made()
{
	$last = pg_test_duplicate_once_last();

	pg_assert_same(false, pg_duplicate_is_repeat($last, 'menu', 13, 1004), 'a copy asked for later');
	pg_assert_same(false, pg_duplicate_is_repeat($last, 'menu', 14, 1001), 'another menu');
	pg_assert_same(false, pg_duplicate_is_repeat($last, 'product', 13, 1001), 'another kind with the same id');
	pg_assert_same(false, pg_duplicate_is_repeat($last, 'menu', 13, 999), 'a clock set back');
	pg_assert_same(false, pg_duplicate_is_repeat(null, 'menu', 13, 1001), 'nothing copied yet');
	pg_assert_same(false, pg_duplicate_is_repeat(array('kind' => 'menu'), 'menu', 0, 1), 'half a record');
}

function test_duplicate_once_every_copy_screen_asks_before_and_remembers_after()
{
	foreach (array('calendar_event', 'common_region', 'designer_region', 'email_campaign_profile', 'menu', 'page', 'product', 'style') as $name) {
		$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/duplicate_' . $name . '.php');
		$token = strpos($code, 'validate_token_field();');
		$asked = strpos($code, 'pg_duplicate_open_repeat(');
		$kept = strpos($code, 'pg_duplicate_remember(');

		pg_assert_same(true, ($token !== false) && ($asked !== false) && ($asked > $token), 'duplicate_' . $name . '.php asks after the token');
		pg_assert_same(true, ($kept !== false) && ($kept > $asked), 'duplicate_' . $name . '.php remembers its copy');
	}
}
