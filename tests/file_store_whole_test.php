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

	foreach (array(
		'an upload' => pg_test_function_source('pg_file_store_upload'),
		'a paste'   => substr($paste, $start, (int) strpos($paste, "\n}\n", $start) - $start),
	) as $door => $source) {
		$copy = strpos($source, 'pg_file_copy_new(');
		$record = strpos($source, 'pg_file_record_new(');

		pg_assert_true(($copy !== false) && ($record !== false) && ($copy < $record), $door . ': the copy, then its record');
		pg_assert_false(strpos($source, '@copy('), $door . ': no copy that leaves a cut-off file');
		pg_assert_false(strpos($source, 'INSERT INTO files'), $door . ': no record written past the helper');
	}
}
