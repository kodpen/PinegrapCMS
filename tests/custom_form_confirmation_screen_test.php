<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the parts of a custom form's classic confirmation screen
 * (get_custom_form_confirmation_screen_content.php): the link of a file
 * field and the Continue button to the next page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A stored file is linked by its name, escaped once.
function test_cf_confirmation_file_link_names_the_file()
{
	pg_assert_same(
		'<a href="/files/a&amp;b.pdf" target="_blank">a&amp;b.pdf</a>',
		pg_cf_confirmation_file_link_html('a&b.pdf', '/files/'));
}

// A file field sent without a file, or whose file was deleted since, shows
// nothing: it was an empty link to the site's home page.
function test_cf_confirmation_file_link_empty_without_file()
{
	pg_assert_same('', pg_cf_confirmation_file_link_html('', '/'));
	pg_assert_same('', pg_cf_confirmation_file_link_html(null, '/'));
}

// The page's own Continue label is escaped once: "Q&A" read "Q&amp;A".
function test_cf_confirmation_continue_label_escaped_once()
{
	$html = pg_cf_confirmation_continue_html('next-page', 'Q&A <b>', '/');
	pg_assert_true(strpos($html, '>Q&amp;A &lt;b&gt;</a>') !== false, $html);
	pg_assert_true(strpos($html, 'href="/next-page"') !== false, $html);
}

// No label set: the translated default.
function test_cf_confirmation_continue_default_label()
{
	$html = pg_cf_confirmation_continue_html('next-page', '', '/');
	pg_assert_true(strpos($html, '>' . h(lang('Continue')) . '</a>') !== false, $html);
}

// No next page (none set, deleted or in the Recycle Bin): no button.
function test_cf_confirmation_continue_without_page()
{
	pg_assert_same('', pg_cf_confirmation_continue_html('', 'Go on', '/'));
}
