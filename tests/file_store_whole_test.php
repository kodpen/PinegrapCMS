<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An upload or a paste that could not be stored leaves nothing in the files
 * folder: no cut-off copy on a full disk, and no file whose record could not
 * be written (pg_file_record_new() in includes/fn/files.php).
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
require_once(__DIR__ . '/helpers/full_disk.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/files.php');
require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

// In a process of its own, with no database: the INSERT answers false there.
function test_file_store_no_record_no_file()
{
	$folder = pg_test_full_disk_folder();
	file_put_contents($folder . '/new.jpg', 'whole');

	$answer = pg_test_full_disk_run('class db { public static $con = null; } echo json_encode(pg_file_record_new($argv[1], 1, 2, array("size" => 5)));', array($folder . '/new.jpg'));
	$left = pg_test_full_disk_clean($folder);

	if ($answer !== null) {
		pg_assert_same(0, $answer, 'no id');
		pg_assert_same(array(), $left, 'the file is gone');
	}
}

function test_file_store_doors_copy_and_record_through_the_helpers()
{
	$paste = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_files.php');
	$start = (int) strpos($paste, 'function pg_explorer_handle_paste(');

	$window = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_file_window.php');
	$window = substr($window, (int) strpos($window, 'function pg_explorer_handle_file_save('));

	foreach (array(
		'an upload'               => array('pg_photo_copy_new(', pg_test_function_source('pg_file_store_upload')),
		'a paste'                 => array('pg_file_copy_new(', substr($paste, $start, (int) strpos($paste, "\n}\n", $start) - $start)),
		'a folder paste'          => array('pg_file_copy_new(', pg_test_function_source('pg_explorer_copy_folder')),
		'the File Manager upload' => array('pg_explorer_write_base64(', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_upload.php')),
		'an SVG conversion'       => array('pg_file_write_whole($copy_path', $window),
		'the API upload'          => array('pg_photo_copy_new(', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/files.php')),
	) as $door => $parts) {
		list($writer, $source) = $parts;
		$copy = strpos($source, $writer);
		$record = strpos($source, 'pg_file_record_new(');

		pg_assert_true(($copy !== false) && ($record !== false) && ($copy < $record), $door . ': the file, then its record');
		pg_assert_false(strpos($source, '@copy('), $door . ': no copy that leaves a cut-off file');
		pg_assert_false(strpos($source, 'INSERT INTO files'), $door . ': no record written past the helper');
	}
}

// A query that fails ends the request in these helpers, so nothing between the
// written file and its record may ask one.
function test_file_store_no_query_that_ends_the_request_in_between()
{
	$api = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/files.php');
	$start = (int) strpos($api, 'pg_photo_copy_new(');
	$between = substr($api, $start, (int) strpos($api, 'pg_file_record_new(') - $start);

	foreach (array('api_form_picture_folder(', 'api_files_upload_folder(', 'api_files_dimensions_ready(') as $asks) {
		pg_assert_false(strpos($between, $asks), 'the API upload: ' . $asks . ' before the file is written');
	}

	$upload = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_upload.php');
	$probe = strpos($upload, 'if (!pg_db_guard_wait_back(20)) {');
	$name = strpos($upload, '$webp_name = get_unique_name(');

	pg_assert_true(($probe !== false) && ($name !== false) && ($probe < $name), 'a connection lost during the picture work is back before the WebP name');
}

// A refused save of the file window leaves the disk as the record names it.
function test_file_store_refused_window_save_keeps_the_svg()
{
	$window = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_file_window.php');
	$update = (int) strpos($window, '$saved = db_q(');
	$refused = strpos($window, 'if (!$saved) {', $update);
	$svg_gone = strpos($window, '@unlink($old_path);');

	pg_assert_true(($update > 0) && ($refused !== false) && ($svg_gone !== false) && ($refused < $svg_gone), 'the SVG goes after its row is saved');
	pg_assert_contains('@unlink($new_path);', substr($window, (int) $refused, (int) $svg_gone - (int) $refused), 'the picture is taken back');
	pg_assert_contains('@rename($new_path, $old_path);', substr($window, (int) $refused, (int) $svg_gone - (int) $refused), 'a renamed file gets its name back');
}
