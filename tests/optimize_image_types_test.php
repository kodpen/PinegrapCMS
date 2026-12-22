<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_optimizable_image_types(), pg_optimize_unsupported_message()
 * and pg_optimize_failure_message() in includes/fn/image.php: the types the
 * image optimizer accepts, the answer for any other file, and the answer
 * for a picture it left alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// WebP is optimized as well; 'tif' is not (optimize_image() never took it).
function test_optimizable_image_types()
{
	pg_assert_same(array('jpg', 'jpeg', 'png', 'gif', 'bmp', 'tiff', 'webp'), pg_optimizable_image_types(), 'types');
}

// The sentence names the file and its type apart and lists every accepted
// type, webp included.
function test_optimize_unsupported_message()
{
	$message = pg_optimize_unsupported_message('example-doc.pdf', 'PDF');

	pg_assert_true(strpos($message, 'example-doc.pdf') !== false, 'name');
	pg_assert_true(strpos($message, '(pdf)') !== false, 'type');
	pg_assert_true(strpos($message, 'jpg, jpeg, png, gif, bmp, tiff, webp') !== false, 'list');
}

// A file that is not a readable picture is said to be one, not a download
// from a service (#9022); every reason names the file, and a reason with no
// sentence of its own gets the neutral one.
function test_optimize_failure_message()
{
	$unreadable = pg_optimize_failure_message('unsupported', 'test.jpg');

	pg_assert_contains('test.jpg', $unreadable, 'names the file');
	pg_assert_contains('could not be read as a picture', $unreadable);

	foreach (array('unsupported', 'animated', 'orientation_unreadable', 'color_profile', 'too_large_to_process', 'missing', 'failed', 'write_failed', 'no_webp', 'no_color', '') as $reason) {
		$message = pg_optimize_failure_message($reason, 'photo.png');

		pg_assert_contains('photo.png', $message, $reason . ' names the file');
		pg_assert_true(stripos($message, 'service') === false, $reason . ' blames no service');
	}

	pg_assert_same(pg_optimize_failure_message('', 'photo.png'), pg_optimize_failure_message('no_webp', 'photo.png'), 'one neutral sentence');
	pg_assert_contains('could not be optimized', pg_optimize_failure_message('no_color', 'photo.png'));
	pg_assert_contains('Imagick or GD', pg_optimize_failure_message('no_library', 'photo.png'));
}

// optimize_image() answers through the helper; the catch-all sentence about
// an image optimization service is gone.
function test_optimize_image_answers_through_the_helper()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/optimize_image.php');

	pg_assert_contains("pg_optimize_failure_message(\$report['reason'], \$file['name'])", $source);
	pg_assert_true(strpos($source, 'image optimization service') === false, 'no service sentence');
}

// A document the ERP module keeps and a file in the Recycle Bin are never
// written over, whichever screen names them: refused before the file is read.
function test_optimize_refuses_erp_documents_and_binned_files()
{
	$file = array('id' => 7, 'name' => 'pgbin_7_photo.jpg');

	pg_assert_same('', pg_optimize_refusal($file, false, false), 'an ordinary file');
	pg_assert_same(lang('ERP documents are read-only in the file manager.'), pg_optimize_refusal($file, true, false), 'an ERP document');
	pg_assert_same(lang('ERP documents are read-only in the file manager.'), pg_optimize_refusal($file, true, true), 'the document rule comes first');

	$binned = pg_optimize_refusal($file, false, true);
	pg_assert_contains('photo.jpg', $binned, 'names the file');
	pg_assert_true(strpos($binned, 'pgbin_') === false, 'by its own name');
	pg_assert_contains('holiday.png', pg_optimize_refusal(array('id' => 8, 'name' => 'holiday.png'), false, true), 'a file inside a binned folder keeps its name');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/optimize_image.php');
	$gate = strpos($source, 'pg_optimize_refusal($file, pg_files_include_erp_document(array($file[\'id\'])), pg_recycle_file_binned($file[\'id\']))');
	pg_assert_true($gate !== false, 'optimize_image() asks');
	pg_assert_true($gate < strpos($source, 'pg_process_image_file('), 'before the file is written');
}

// Resize on a picture that is optimized and within the trigger has nothing
// to scale and nothing left to compress: it was encoded again on every
// press, and lost a little of the picture each time.
function test_resize_leaves_a_small_optimized_picture_alone()
{
	pg_assert_true(pg_optimize_resize_done(1, 1500, 1000, 2000), 'optimized, within the trigger');
	pg_assert_true(pg_optimize_resize_done('1', 1000, 2000, 2000), 'on the trigger, as the engine counts');
	pg_assert_false(pg_optimize_resize_done(1, 2001, 100, 2000), 'above it: scaled');
	pg_assert_false(pg_optimize_resize_done(1, 100, 2001, 2000), 'the longer edge counts');
	pg_assert_false(pg_optimize_resize_done(0, 1500, 1000, 2000), 'not optimized yet: compressed once');
	pg_assert_false(pg_optimize_resize_done(1, 0, 0, 2000), 'an unreadable size is the engine\'s to answer');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/optimize_image.php');
	$ask = strpos($source, "pg_optimize_resize_done(\$file['optimized'], ");
	pg_assert_true($ask !== false, 'optimize_image() asks');
	pg_assert_true($ask < strpos($source, 'pg_process_image_file('), 'before the file is written');
}
