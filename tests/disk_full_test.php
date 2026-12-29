<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for writing on a full disk: a stored file keeps its content when the
 * new one does not fit, a file that did not fit is never reported as stored,
 * and nothing cut off is left behind. The files are written in a process that
 * runs out of space (tests/helpers/full_disk.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/full_disk.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// config.php keeps its text when the new one does not fit: emptied or cut, it
// would take the whole site down.
function test_disk_full_config_file_is_kept()
{
	$folder = pg_test_full_disk_folder();
	$file = $folder . '/config.php';
	$old = "<?php\n// " . str_repeat('a', 6000) . "\ndefine('PG_A', 'old');\n?>";
	file_put_contents($file, $old);

	$answer = pg_test_full_disk_run('echo json_encode(pg_write_config_file("<?php\n// " . str_repeat("b", 20000), $argv[1]));', array($file));

	if ($answer !== null) {
		pg_assert_same(false, $answer, 'the save is refused');
		pg_assert_true(file_get_contents($file) === $old, 'the stored text is whole');
	}

	pg_assert_same(array('config.php'), array_keys(pg_test_full_disk_clean($folder)), 'no temporary file is left');
}

// Writing in place, for a file PHP may write in a folder it may not: the new
// text replaces the old one, shorter or longer, and one that does not fit
// changes nothing.
function test_disk_full_write_in_place()
{
	$folder = pg_test_full_disk_folder();
	$file = $folder . '/rules.txt';

	pg_assert_true(pg_file_write_in_place($file, 'a longer first text'), 'a new file');
	pg_assert_same('a longer first text', file_get_contents($file));
	pg_assert_true(pg_file_write_in_place($file, 'short'), 'a shorter text');
	pg_assert_same('short', file_get_contents($file));
	pg_assert_true(pg_file_write_in_place($file, 'longer again'), 'a longer text');
	pg_assert_same('longer again', file_get_contents($file));

	$code = 'echo json_encode(array(pg_file_write_in_place($argv[1], str_repeat("b", 20000)), pg_file_write_in_place($argv[2], str_repeat("b", 20000))));';
	$answer = pg_test_full_disk_run($code, array($file, $folder . '/new.txt'));

	if ($answer !== null) {
		pg_assert_same(array(false, false), $answer, 'both are refused');
		pg_assert_same('longer again', file_get_contents($file), 'the stored text is whole');
	}

	pg_assert_same(array('rules.txt'), array_keys(pg_test_full_disk_clean($folder)), 'no cut-off new file is left');
}

// Web Server Rules on a full disk: the server's own rules stay as they were,
// and a file that could not be created whole is not left there. The rules file
// is one of the test's own (HTACCESS_FILE_PATH).
function test_disk_full_server_rules_are_kept()
{
	$folder = pg_test_full_disk_folder();
	$file = $folder . '/.htaccess';
	$old = "# the site's own rules\nOptions -Indexes\n" . str_repeat("# a line kept by hand\n", 40);
	$code = '$_SERVER["SERVER_SOFTWARE"] = "Apache"; define("PATH", "/"); define("SOFTWARE_DIRECTORY", "pinegrap"); define("HTACCESS_FILE_PATH", $argv[1]);'
		. ' echo json_encode(pg_server_config_repair());';

	file_put_contents($file, $old);
	$answer = pg_test_full_disk_run($code, array($file), 2);

	if ($answer !== null) {
		pg_assert_same('error', is_array($answer) ? $answer['status'] : $answer, 'the operator is told');
		pg_assert_true(file_get_contents($file) === $old, 'the stored rules are whole');

		if (is_array($answer) && ($answer['backup'] !== '')) {
			@unlink($answer['backup']);
			@rmdir(dirname($answer['backup']));
		}

		unlink($file);
		$answer = pg_test_full_disk_run($code, array($file), 2);
		pg_assert_same('error', is_array($answer) ? $answer['status'] : $answer, 'a new file: the operator is told');
		pg_assert_false(file_exists($file), 'no cut-off rules file is left');
	}

	pg_test_full_disk_clean($folder);
}

// A File Manager upload whose last piece did not fit is refused and removed.
// It was stored cut off, with a record and a success message.
function test_disk_full_upload_is_not_stored_cut_off()
{
	require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

	$folder = pg_test_full_disk_folder();
	$code = 'require PG_FUNCTIONS_DIR . "/view_folder_and_files_f.php"; $data = "data:text/plain;base64," . base64_encode(str_repeat("x", 20000));'
		. ' echo json_encode(pg_explorer_write_base64($data, $argv[1]));';
	$answer = pg_test_full_disk_run($code, array($folder . '/cut.txt'));

	pg_assert_true(($answer === null) || ($answer === false), 'refused: ' . var_export($answer, true));
	pg_assert_same(3, pg_explorer_write_base64('data:text/plain;base64,YWJj', $folder . '/whole.txt'), 'one that fits');
	pg_assert_same(array('whole.txt' => 3), pg_test_full_disk_clean($folder), 'only the whole file is there');
}

// The File Manager window's Save writes the text whole or not at all, and a
// new name is taken back when it does not, so the record still finds its file.
function test_disk_full_file_window_save_keeps_the_file()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_file_window.php');
	$start = strpos($source, "// Text is written only for a format the editor may write");
	$block = substr($source, $start, strpos($source, '$content_digest = pg_file_opened_digest($new_path);', $start) - $start);

	pg_assert_contains("if (!pg_file_write_whole(\$new_path, \$request['content'])) {", $block, 'written whole');
	pg_assert_contains('@rename($new_path, $old_path);', $block, 'the old name comes back');
	pg_assert_true(strpos($block, '@rename($new_path, $old_path);') < strpos($block, "'status' => 'error'"), 'before the answer');
}

// Bytes kept under a new name (a Workspace attachment, a profile photo, an
// incoming mail) are written whole or leave nothing: a cut-off file holds the
// name, and every later upload of a file with that name was refused.
function test_disk_full_new_files_are_whole_or_absent()
{
	$folder = pg_test_full_disk_folder();
	$answer = pg_test_full_disk_run('echo json_encode(pg_file_write_whole($argv[1], str_repeat("x", 20000)));', array($folder . '/report.pdf'));
	pg_assert_true(($answer === null) || ($answer === false), 'refused');
	pg_assert_same(array(), pg_test_full_disk_clean($folder), 'nothing is left');

	$writers = array(
		'includes/workspace/files.php' => '!pg_photo_write_new($stored_path, $binary)',
		'includes/fn/contacts.php'     => '!pg_file_write_whole($path, $binary)',
		'includes/workspace/mail.php'  => 'pg_file_write_whole($path, (string) $raw) ? $relative',
	);

	foreach ($writers as $file => $call) {
		pg_assert_true(strpos(pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $call) !== false, $file);
	}
}

// A copy that does not fit leaves no file behind; one that was there before
// is not deleted.
function test_disk_full_copy_leaves_nothing()
{
	$folder = pg_test_full_disk_folder();
	file_put_contents($folder . '/big.jpg', str_repeat('x', 20000));

	$answer = pg_test_full_disk_run('echo json_encode(pg_file_copy_new($argv[1], $argv[2]));', array($folder . '/big.jpg', $folder . '/copy.jpg'));
	pg_assert_true(($answer === null) || ($answer === false), 'refused');
	pg_assert_false(file_exists($folder . '/copy.jpg'), 'no cut-off copy');

	pg_assert_true(pg_file_copy_new($folder . '/big.jpg', $folder . '/whole.jpg'), 'one that fits');
	pg_assert_false(pg_file_copy_new($folder . '/missing.jpg', $folder . '/whole.jpg'), 'a source that is not there');
	pg_assert_same(array('big.jpg' => 20000, 'whole.jpg' => 20000), pg_test_full_disk_clean($folder), 'the file under that name stays');

	foreach (array('add_design_file.php', 'editor_add_file.php', 'add_comment.php', 'includes/api/resources/files.php', 'includes/fn/install_samples.php', 'view_folder_and_files_f.php') as $file) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_true(preg_match('/pg_(?:file|photo)_copy_new\(/', $source) === 1, $file . ' copies through it');
	}
}

// An Excel export whose held-back text did not fit in the temporary folder
// says so; it sent the part that fitted as if it were the whole list.
function test_disk_full_list_excel_is_not_sent_cut_off()
{
	$code = '$_GET["excel"] = "1"; ob_start(); pg_list_excel_capture(); $row = str_repeat("x", 99) . "\n";'
		. ' for ($i = 0; $i < 40000; $i++) { echo $row; if ($i % 500 == 0) { ob_flush(); } }'
		. ' ob_flush(); $GLOBALS["pg_list_excel_test"] = pg_list_excel_whole($GLOBALS["pg_list_excel"]); $GLOBALS["pg_list_excel"] = null;'
		. ' while (ob_get_level()) { ob_end_clean(); } echo json_encode($GLOBALS["pg_list_excel_test"]);';

	$short = pg_test_full_disk_run($code, array(), 100);

	if ($short !== null) {
		pg_assert_same(false, $short, 'a list that did not fit');
		pg_assert_same(true, pg_test_full_disk_run($code, array(), 100000), 'a list that did');
	}

	// The whole way to the answer: what is still held back at the end of the
	// request counts too, so a short list goes out as it was printed.
	$code = '$_GET["excel"] = "1"; pg_list_excel_capture(); echo json_encode("the whole list");';
	$answer = pg_test_full_disk_run($code, array(), 100);
	pg_assert_true(($answer === null) || ($answer === 'the whole list'), 'a short list is sent');

	pg_assert_contains('if (!pg_list_excel_whole($state)) {', pg_test_function_source('pg_list_excel_finish'), 'asked before anything is sent');
}

// A CSV for the accounting program is whole or refused: its records are
// marked as exported once it is written.
function test_disk_full_erp_csv_is_whole_or_refused()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/export.php');

	$folder = pg_test_full_disk_folder();
	$code = 'define("PG_ERP_ENTRY", true); require PG_FUNCTIONS_DIR . "/includes/erp/export.php"; function erp_csv_delimiter() { return ";"; }'
		. ' echo json_encode(erp_export_write_csv(array("a", "b"), array_fill(0, 2000, array("one", "two words")), $argv[1]));';
	$path = $folder . '/export.csv';
	$answer = pg_test_full_disk_run($code, array($path));

	pg_assert_true(($answer === null) || ($answer === false), 'refused: ' . var_export($answer, true));

	$answer = pg_test_full_disk_run($code, array($path), 1000);
	pg_assert_true(($answer === null) || ($answer === true), 'one that fits: ' . var_export($answer, true));
	pg_test_full_disk_clean($folder);
}

// The two files a scheduled job writes again and again, the ban mirror and
// the sales watch's norm: the old one stays and no temporary file is left,
// neither when the text does not fit nor when it cannot be put in place.
function test_disk_full_repeated_writers_leave_no_temporary_file()
{
	$writers = array(
		'waf_ban_shield_write' => 'require_once(PG_FUNCTIONS_DIR . "/waf.php"); waf_ban_shield_write($argv[1], str_repeat("B 203.0.113.9 0\n", 2000)); echo "1";',
		'pg_sales_watch_norm_keep' => 'pg_sales_watch_norm_keep($argv[1], array_fill(0, 9000, "count")); echo "1";',
	);

	foreach ($writers as $writer => $code) {
		foreach (array(0, 8) as $kilobytes) {
			$folder = pg_test_full_disk_folder();
			file_put_contents($folder . '/kept.txt', 'old');
			$answer = pg_test_full_disk_run($code, array($folder . '/kept.txt'), $kilobytes);
			$old = file_get_contents($folder . '/kept.txt');
			$left = array_keys(pg_test_full_disk_clean($folder));

			if ($answer !== null) {
				pg_assert_same(1, $answer, $writer . ' ran');
				pg_assert_same('old', $old, $writer . ': the old file stays');
			}

			pg_assert_same(array('kept.txt'), $left, $writer . ': no temporary file is left');
		}

		// There is room, but a folder stands where the file goes.
		$folder = pg_test_full_disk_folder();
		mkdir($folder . '/kept.txt');
		$answer = pg_test_full_disk_run($code, array($folder . '/kept.txt'), 1024);
		rmdir($folder . '/kept.txt');
		$left = array_keys(pg_test_full_disk_clean($folder));

		if ($answer !== null) {
			pg_assert_same(1, $answer, $writer . ' ran');
		}

		pg_assert_same(array(), $left, $writer . ': no temporary file is left when it cannot be put in place');
	}
}

// Writers that put a file in place from a temporary one beside it: a full disk
// leaves the old file and no cut-off temporary one.
function test_disk_full_state_writers_leave_no_temporary_file()
{
	$long = '$long = str_repeat("0123456789abcdef", 2000); ';
	$workspace = 'define("PG_WORKSPACE_ENTRY", true); foreach (array("notes_import", "board_import", "board_import_write") as $part) { require_once(PG_FUNCTIONS_DIR . "/includes/workspace/" . $part . ".php"); } ';
	$writers = array(
		'pg_problem_report_state_write' => array('state.json', 'require_once(PG_FUNCTIONS_DIR . "/includes/fn/problem_report_send.php"); echo json_encode(pg_problem_report_state_write(array("mode" => "off"), $argv[1] . "/state.json"));', 0),
		'ws_note_import_save' => array('stage.json', $workspace . $long . 'echo json_encode(ws_note_import_save(array("dir" => $argv[1], "text" => $long)));', 8),
		'ws_board_import_save' => array('stage.json', $workspace . $long . 'echo json_encode(ws_board_import_save(array("dir" => $argv[1], "text" => $long)));', 8),
		'ws_board_import_progress_save' => array('write.json', $workspace . $long . 'echo json_encode(ws_board_import_progress_save(array("dir" => $argv[1]), array("text" => $long)));', 8),
	);

	foreach ($writers as $writer => $parts) {
		foreach (array($parts[2], 1024) as $kilobytes) {
			$folder = pg_test_full_disk_folder();
			file_put_contents($folder . '/' . $parts[0], 'old');
			$answer = pg_test_full_disk_run($parts[1], array($folder), $kilobytes);
			$kept = file_get_contents($folder . '/' . $parts[0]);
			$left = array_keys(pg_test_full_disk_clean($folder));

			if ($answer !== null) {
				pg_assert_same($kilobytes === 1024, $answer, $writer . ' at ' . $kilobytes . ' KB');
				pg_assert_same($kilobytes !== 1024, $kept === 'old', $writer . ': the old file stays when the new one does not fit');
			}

			pg_assert_same(array($parts[0]), $left, $writer . ': no temporary file is left');
		}
	}
}

// The signature's picture and the token cache are written after a question to
// the database, so what they do with a write that failed is read.
function test_disk_full_signature_and_token_cache_remove_what_fitted()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/parasut.php');

	foreach (array('pg_signature_store' => 'temp_path', '_parasut_token_cache_write' => 'temporary') as $writer => $name) {
		pg_assert_true(
			preg_match('/file_put_contents\(\$' . $name . ',[^{]*=== false\) \{\s*@unlink\(\$' . $name . '\);\s*return/', pg_test_function_source($writer)) === 1,
			$writer);
	}
}
