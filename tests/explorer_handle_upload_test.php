<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the explorer's upload, optimize and WebP sub-action handlers
 * (includes/explorer/handle_upload.php, includes/explorer/handle_files_media.php):
 * the handlers live there, behind the gate, pg_explorer_handle() calls each
 * one for its sub-action, and the pure parts (the image options an upload is
 * processed with, the name a WebP copy is built from, the status a batch
 * answers with) give the answers the case bodies gave.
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
require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

// Each sub-action has its own handler, loaded by the explorer's functions and
// called from pg_explorer_handle().
function test_explorer_upload_and_image_handlers_live_in_their_own_files()
{
	$explorer = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

	$files = array(
		'handle_upload.php' => array(
			"case 'explorer_upload':" => 'pg_explorer_handle_upload'),
		'handle_files_media.php' => array(
			"case 'explorer_optimize':" => 'pg_explorer_handle_optimize',
			"case 'explorer_webp':" => 'pg_explorer_handle_webp'));

	foreach ($files as $file => $actions) {

		$handlers = (string) @pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/' . $file);

		foreach ($actions as $case => $function) {
			pg_assert_contains('function ' . $function . '(', $handlers, $function);
			pg_assert_true(function_exists($function), $function . ' loaded');
			pg_assert_contains($case . "\n            " . $function . '($type, $request, $user);' . "\n            break;", $explorer, $function . ' is called by its case');
		}

		pg_assert_contains("if (!defined('PG_FUNCTIONS_DIR')) {", $handlers, $file . ' gate');
		pg_assert_false(strpos($handlers, '__FILE__') !== false, $file . ' paths built from PG_FUNCTIONS_DIR');
		pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/explorer/" . $file . "');", $explorer, $file . ' loaded by the explorer');
	}
}

// Optimize applies the site's picture profile; WebP alone changes only the
// format (and keeps the quality); a WebP file is not converted to itself.
function test_explorer_upload_image_options()
{
	$settings = array(
		'product_max_dimension' => 2000,
		'product_min_dimension' => 300,
		'resize_quality' => 82);

	pg_assert_same(
		array('max_dimension' => 2000, 'min_dimension' => 300, 'quality' => 82),
		pg_explorer_upload_image_options($settings, true, false, 'jpg'),
		'optimize');

	pg_assert_same(
		array('max_dimension' => 2000, 'min_dimension' => 300, 'quality' => 82, 'format' => 'webp'),
		pg_explorer_upload_image_options($settings, true, true, 'jpg'),
		'optimize and webp');

	pg_assert_same(
		array('quality' => 82, 'format' => 'webp'),
		pg_explorer_upload_image_options($settings, false, true, 'png'),
		'webp only: nothing scaled');

	pg_assert_same(
		array('quality' => 82),
		pg_explorer_upload_image_options($settings, false, true, 'webp'),
		'a webp file keeps its format');

	pg_assert_same(
		array('format' => 'webp'),
		pg_explorer_upload_image_options(array(), false, true, 'jpg'),
		'no quality setting');
}

// The WebP copy is named after everything before the last dot.
function test_explorer_webp_base_name()
{
	pg_assert_same('cat', pg_explorer_webp_base_name('cat.jpg'), 'one extension');
	pg_assert_same('cat.old', pg_explorer_webp_base_name('cat.old.png'), 'only the last one goes');
	pg_assert_same('cat', pg_explorer_webp_base_name('cat'), 'no extension');
	pg_assert_same('kedi-ğ', pg_explorer_webp_base_name('kedi-ğ.jpeg'), 'multibyte name');
}

// A batch with no errors succeeds; errors after some work are partial;
// errors with no work done are an error.
function test_explorer_batch_status()
{
	pg_assert_same('success', pg_explorer_batch_status(0, 3), 'all done');
	pg_assert_same('success', pg_explorer_batch_status(0, 0), 'nothing to do, nothing wrong');
	pg_assert_same('partial', pg_explorer_batch_status(2, 1), 'some done');
	pg_assert_same('error', pg_explorer_batch_status(1, 0), 'none done');
}

// Prepare WebP makes a copy only of a JPEG or PNG that get_file.php gives
// derivatives: never of a form or comment attachment or an ERP document.
function test_explorer_webp_copy_allowed()
{
	$types = pg_explorer_webp_source_types();

	pg_assert_true(pg_explorer_webp_copy_allowed(array('type' => 'JPG', 'attachment' => '0'), $types, false), 'a picture');
	pg_assert_false(pg_explorer_webp_copy_allowed(array('type' => 'gif', 'attachment' => '0'), $types, false), 'not a JPEG or PNG');
	pg_assert_false(pg_explorer_webp_copy_allowed(array('type' => 'png', 'attachment' => '1'), $types, false), 'an attachment');
	pg_assert_false(pg_explorer_webp_copy_allowed(array('type' => 'jpg', 'attachment' => '0'), $types, true), 'an ERP document');
	pg_assert_false(pg_explorer_webp_copy_allowed(null, $types, false), 'no row');
}

// An upload converted to WebP is never written over its own name: the
// engine hands the bytes back and they are stored under the .webp name.
function test_explorer_upload_webp_not_written_over_the_upload()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_upload.php');

	pg_assert_contains("\$image_options['write'] = false;", $source, 'the conversion is handed back');
	pg_assert_contains('pg_image_store_converted($file_path, $webp_path, $image_report[\'data\'])', $source, 'stored under the new name');
	pg_assert_false(strpos($source, '@rename($file_path, $webp_path)') !== false, 'no rename of rewritten bytes');
}

// The converted bytes land under the new name and the source goes; a write
// that fails leaves the source as it was and no target.
function test_image_store_converted()
{
	$folder = sys_get_temp_dir() . '/pg_store_converted_test_' . bin2hex(random_bytes(4));
	@mkdir($folder, 0755, true);

	$jpg = $folder . '/cat.jpg';
	$webp = $folder . '/cat.webp';

	file_put_contents($jpg, 'jpeg bytes');

	pg_assert_true(pg_image_store_converted($jpg, $webp, 'RIFF webp'), 'stored');
	pg_assert_same('RIFF webp', (string) @file_get_contents($webp), 'the new name holds the bytes');
	pg_assert_false(is_file($jpg), 'the source is gone');

	file_put_contents($jpg, 'jpeg bytes');

	pg_assert_false(pg_image_store_converted($jpg, $folder . '/missing/cat.webp', 'RIFF webp'), 'a write that fails');
	pg_assert_same('jpeg bytes', (string) @file_get_contents($jpg), 'the source stays');
	pg_assert_same(array(), array_values(array_diff((array) scandir($folder . ''), array('.', '..', 'cat.jpg', 'cat.webp'))), 'nothing left beside it');

	pg_assert_false(pg_image_store_converted($jpg, $webp, ''), 'no bytes');
	pg_assert_false(pg_image_store_converted($jpg, $jpg, 'RIFF webp'), 'not over itself');
	pg_assert_same('jpeg bytes', (string) @file_get_contents($jpg), 'still the source');

	@unlink($jpg);
	@unlink($webp);
	@rmdir($folder);
}

// The same file sent again after a lost answer is given that answer: the
// storing hands its answer back and never ends the request itself.
function test_explorer_upload_is_stored_once_per_send_key()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_upload.php');
	$store = substr($source, (int) strpos($source, 'function pg_explorer_upload_store('));

	pg_assert_contains("respond(pg_panel_sent_once('explorer_upload', \$request, (int) \$user['id'],", $source);
	pg_assert_same(0, preg_match('/^\s*respond\(/m', $store), 'no answer past the kept one');
	pg_assert_contains('return $answer;', $store);
}

function test_explorer_move_answer_names_what_moved()
{
	pg_assert_same(
		array(array('kind' => 'file', 'id' => 5), array('kind' => 'folder', 'id' => 6)),
		pg_explorer_moved_items_answer(array(array('file', 5, false), array('folder', 6, true))));
	pg_assert_same(array(), pg_explorer_moved_items_answer(array()));
}
