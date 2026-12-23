<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a page opened from an old e-mail says when the thing it was
 * about is gone (includes/fn/mail_link_gone.php): the web version of a deleted
 * campaign, a deleted event's e-mail, a removed or switched-off product.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/mail_link_gone.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_link_gone.php');
}

// A recipient's tab was opened from the e-mail: "Go back" has nowhere to go.
function test_mail_link_gone_web_version()
{
	if (!function_exists('pg_mail_web_version_gone_html')) {
		pg_assert_true(false, 'pg_mail_web_version_gone_html() exists');

		return;
	}

	$html = pg_mail_web_version_gone_html();

	pg_assert_contains('<a href="' . h(defined('PATH') ? PATH : '/') . '">', $html, 'a link to the site');
	pg_assert_true(strpos($html, 'history.go') === false, 'no dead "Go back"');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_email_campaign.php');

	pg_assert_same(3, substr_count($source, 'output_error(pg_mail_web_version_gone_html(), 410);'), 'an unknown code, a missing campaign and a plain text one');
}
