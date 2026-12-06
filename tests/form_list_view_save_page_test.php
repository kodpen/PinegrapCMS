<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Guards that the Edit Form List View screen (edit_form_list_view.php) reads
 * and writes the filters, browse fields and page row of the page whose
 * folder rights it checked, and never of a page id taken again from $_GET
 * or $_POST.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_form_list_view_screen_uses_only_the_checked_page_id()
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/edit_form_list_view.php');

	pg_assert_true($source !== false, 'edit_form_list_view.php is readable');
	pg_assert_same(0, preg_match('/\$_POST\[\'page_id\'\]/', $source), 'no write takes the posted page id');
	pg_assert_same(0, preg_match('/\$_GET\[\'page_id\'\]/', $source), 'no read takes the page id from the address again');
	pg_assert_same(1, substr_count($source, "\$_REQUEST['page_id']"), 'the page id is read once, for the access check');
}

function test_form_list_view_save_checks_every_filter_it_writes()
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/edit_form_list_view.php');

	// The check loop and the write loop must run over the same number: a raw
	// "3x" compared as text in the write loop on PHP 8 (10 <= "3x") and saved
	// filter rows the check loop never read.
	pg_assert_same(1, substr_count($source, "\$_POST['last_filter_number']"), 'the filter count is read once');
	pg_assert_same(2, substr_count($source, '$i <= $last_filter_number;'), 'both loops run to the same count');
}
