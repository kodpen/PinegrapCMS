<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for E-mail a Friend (email_a_friend.php and
 * get_email_a_friend_screen_content.php): who may send from the page, a field
 * posted as a list, a mail that could not be sent, and the link the mail
 * carries.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function pg_test_eaf_handler_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/email_a_friend.php');
}

// An e-mail a friend page in a private or membership folder sends only for
// a visitor who may view that folder, checked before any mail goes.
function test_eaf_handler_checks_view_access()
{
	$page = pg_test_eaf_handler_source();

	$access = strpos($page, 'check_view_access($folder_id)');
	$send = strpos($page, 'email(array(');

	pg_assert_true($access !== false);
	pg_assert_true($access < $send);
}
