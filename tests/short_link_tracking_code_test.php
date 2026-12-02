<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the tracking code a short link keeps: only a link that shows a
 * page, a product group or a product adds it to the address as ?t=, so a
 * link to a URL or a file keeps none, whatever a hidden field still posts.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/short_link_form.php');

function test_short_link_tracking_code_only_for_a_page_destination()
{
	pg_assert_same('mail', pg_short_link_tracking_code_kept('page', 'mail'), 'page');
	pg_assert_same('mail', pg_short_link_tracking_code_kept('product_group', 'mail'), 'product group');
	pg_assert_same('mail', pg_short_link_tracking_code_kept('product', 'mail'), 'product');
	pg_assert_same('', pg_short_link_tracking_code_kept('url', 'mail'), 'url');
	pg_assert_same('', pg_short_link_tracking_code_kept('file', 'mail'), 'file');
	pg_assert_same('', pg_short_link_tracking_code_kept('', 'mail'), 'no type');
	pg_assert_same('', pg_short_link_tracking_code_kept('page', array('x')), 'a list is no code');
}

// The File Manager wizard keeps the tracking field filled when the type
// changes to a URL; the code went into the row, shown on the list and used
// nowhere.
function test_short_link_wizard_drops_the_tracking_code_of_a_url_link()
{
	$result = pg_short_link_read_request(array('destination_type' => 'url', 'url' => '/about-us', 'tracking_code' => 'instagram'), null);

	pg_assert_false(isset($result['error']), 'saved');
	pg_assert_same('', $result['tracking_code'] ?? null, 'no tracking code for a url');
}

// A file link without its file was refused with the URL field's message.
function test_short_link_wizard_file_required_message()
{
	$result = pg_short_link_read_request(array('destination_type' => 'file', 'file_id' => ''), null);

	pg_assert_same('file_id', $result['error'] ?? '', 'the file field');
	pg_assert_same(lang('File is required.'), $result['message'] ?? '', 'says the file is required');
}

// The classic screens and the list's quick edit save through the form: a
// hidden tracking code is neither checked nor written for a URL or a file.
function test_short_link_form_saves_the_kept_tracking_code()
{
	$form = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/short_link_form.php');
	$add = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_short_link.php');

	pg_assert_true(strpos($form, "pg_short_link_form_tracking_code(\$liveform), (string) \$destination['file_id']") !== false, 'the edit save writes the kept code');
	pg_assert_true(strpos($form, 'pg_short_link_form_tracking_code_problem(pg_short_link_form_tracking_code($liveform))') !== false, 'only the kept code is checked');
	pg_assert_true(strpos($add, 'array((string) pg_short_link_form_tracking_code($liveform), (string) USER_ID') !== false, 'the create insert writes the kept code');
	pg_assert_false(strpos($add, "\$liveform->get_field_value('tracking_code')") !== false, 'create never writes the posted code');
}
