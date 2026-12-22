<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the layout file of a page's copy (duplicate_page() in
 * duplicate_page_f.php): a file that cannot be written whole is refused and
 * leaves nothing behind, and the copy made for it is taken back, so nobody is
 * told of a copy that opens without its layout or with a cut-off one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/duplicate_page_f.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A new folder with a page's layout of $bytes in 12.php.
function duplicate_page_layout_test_folder($bytes)
{
	$folder = sys_get_temp_dir() . '/pg_duplicate_layout_' . uniqid();
	mkdir($folder);
	file_put_contents($folder . '/12.php', str_repeat('x', $bytes));

	return $folder;
}

// Removes the folder and lists what was in it, name => size.
function duplicate_page_layout_test_clean($folder)
{
	$left = array();

	foreach (array_diff(scandir($folder), array('.', '..')) as $name) {
		$left[$name] = filesize($folder . '/' . $name);
		unlink($folder . '/' . $name);
	}

	rmdir($folder);

	return $left;
}

// Runs $code in a PHP process whose files cannot grow past 8 KB, the short
// write a full disk gives. Null where the limit cannot be set.
function duplicate_page_layout_test_full_disk($code, $arguments)
{
	if ((DIRECTORY_SEPARATOR === '\\') || !function_exists('exec')) {
		return null;
	}

	$runner = tempnam(sys_get_temp_dir(), 'pg_duplicate_layout_');
	file_put_contents($runner, '<?php error_reporting(0); require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . '; ' . $code);

	// ulimit -f counts 512 byte blocks in sh; the trap keeps the signal that
	// comes with the limit from ending the process.
	$command = "trap '' XFSZ; ulimit -f 16; exec " . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($runner);

	foreach ($arguments as $argument) {
		$command .= ' ' . escapeshellarg($argument);
	}

	$lines = array();
	exec('sh -c ' . escapeshellarg($command) . ' 2>&1', $lines);
	unlink($runner);

	return implode("\n", $lines);
}

// The layout is copied with the field ids of the copy.
function test_duplicate_page_layout_is_copied()
{
	$folder = duplicate_page_layout_test_folder(0);
	file_put_contents($folder . '/12.php', '<?=$field[5]?> text');

	pg_assert_same(true, pg_duplicate_page_layout_copy($folder . '/12.php', $folder . '/13.php', array(5 => 9), 'custom form'));
	pg_assert_same(pg_layout_remap_field_ids('<?=$field[5]?> text', array(5 => 9), 'custom form'), file_get_contents($folder . '/13.php'));
	pg_assert_same(array('12.php', '13.php'), array_keys(duplicate_page_layout_test_clean($folder)), 'no temporary file is left');
}

// A folder that takes no file and a layout that cannot be read are failures,
// not an empty layout.
function test_duplicate_page_layout_refusals()
{
	$folder = duplicate_page_layout_test_folder(10);

	pg_assert_same(false, pg_duplicate_page_layout_copy($folder . '/12.php', $folder . '/none/13.php', array(), 'login'), 'nowhere to write');
	pg_assert_same(false, pg_duplicate_page_layout_copy($folder . '/99.php', $folder . '/13.php', array(), 'login'), 'nothing to read');
	pg_assert_same(array('12.php' => 10), duplicate_page_layout_test_clean($folder), 'no empty layout is made');
}

// On a full disk the copy's layout is refused and no cut-off file is left.
function test_duplicate_page_layout_on_a_full_disk()
{
	$folder = duplicate_page_layout_test_folder(20000);
	$answer = duplicate_page_layout_test_full_disk('require PG_FUNCTIONS_DIR . "/duplicate_page_f.php"; echo json_encode(pg_duplicate_page_layout_copy($argv[1], $argv[2], array(), "login"));',
		array($folder . '/12.php', $folder . '/13.php'));

	pg_assert_true(($answer === null) || ($answer === 'false'), 'refused: ' . var_export($answer, true));
	pg_assert_same(array('12.php' => 20000), duplicate_page_layout_test_clean($folder), 'only the original is there');
}

// The copy without its layout is taken back and an error is answered, before
// the log says the page was duplicated.
function test_duplicate_page_without_layout_is_taken_back()
{
	$copy = pg_test_function_source('duplicate_page');
	$write = strpos($copy, 'if (!pg_duplicate_page_layout_copy(');
	$back = strpos($copy, 'pg_duplicate_page_take_back($new_page[\'id\'], $user);');
	$log = strpos($copy, '{var:1} ({var:2}) was duplicated');

	pg_assert_true(($write !== false) && ($back !== false) && ($log !== false), 'checked, taken back, logged');
	pg_assert_true(($write < $back) && ($back < strpos($copy, 'return error_response(', $write)) && ($back < $log), 'in that order');

	// The draft record of the copy is made only when it stays.
	pg_assert_true($back < strpos($copy, 'INTO page_drafts'), 'no draft record is left behind');

	// Whoever may duplicate a page may lack the right to delete one, or any
	// right on the Drafts folder a variant is copied into.
	$take_back = pg_test_function_source('pg_duplicate_page_take_back');
	pg_assert_contains("'role' => 0, 'delete_pages' => true", $take_back);
	pg_assert_contains("/view_folder_and_files_f.php'", $take_back, 'the bin loads with all it calls');
}
