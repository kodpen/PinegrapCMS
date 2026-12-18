<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what Create Page and Edit Page say when the page name is taken
 * (includes/forms/page_form.php): a name held by a short link in the Recycle
 * Bin is answered with the short link form's message, which names the bin.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/page_form.php');

function test_page_form_name_taken_message_names_the_bin()
{
	pg_assert_same(
		lang('A short link in the Recycle Bin has this name: restore it, or delete it for good, in the File Manager.'),
		pg_page_form_name_taken_message(true),
		'a binned short link is named');
	pg_assert_same(
		lang('The page name that you entered is already in use. Please enter a different page name.'),
		pg_page_form_name_taken_message(false),
		'any other holder keeps the plain message');
}

function test_page_screens_ask_for_the_binned_short_link()
{
	foreach (array('add_page.php', 'edit_page.php') as $file) {
		$body = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains("mark_error('name', pg_page_form_name_taken_error(\$name))", $body, $file . ' asks for the message');
		pg_assert_true(strpos($body, "lang('The page name that you entered is already in use.") === false, $file . ' keeps no plain message of its own');
	}

	$form = file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/page_form.php');
	pg_assert_contains('pg_short_link_form_name_binned($name, null)', $form, 'the short link form\'s check is reused');
}
