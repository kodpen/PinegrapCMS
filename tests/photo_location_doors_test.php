<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The place where a photo was taken is removed when the photo is uploaded
 * (includes/fn/photo_location.php): the places that take a file from a
 * visitor, and the size each records, which is the stored file's.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_jurors.php');

function test_photo_location_doors_record_the_stored_size()
{
	$save = pg_test_function_source('pg_application_fix_save');
	pg_assert_contains("'size'       => (int) @filesize(FILE_DIRECTORY_PATH . '/' . \$file_name)", $save);
	pg_assert_false(strpos($save, "['size']"), 'the size the browser sent is recorded by the correction page');

	$form = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/custom_form.php');
	$place = (int) strpos($form, 'pg_cf_place_upload(');
	$block = substr($form, $place, (int) strpos($form, '$placed_uploads[$field[', $place) - $place);
	pg_assert_contains("(string) (int) @filesize(FILE_DIRECTORY_PATH . '/' . \$file_name),", $block);
	pg_assert_false(strpos($block, "['size']"), 'the size the browser sent is recorded by the form');
}
