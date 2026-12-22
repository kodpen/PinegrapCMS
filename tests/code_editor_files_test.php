<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the design file code editors (edit_javascript.php,
 * editor_edit_file.php): a file whose text is not UTF-8 is never shown as an
 * empty editor that Save would write back, a body over post_max_size is
 * refused, a send_to sent as an array is dropped, and a leading line break
 * survives the textarea.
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

function test_design_file_text_editable_reads_the_disk()
{
	$folder = sys_get_temp_dir() . '/pg_code_editor_files_' . bin2hex(random_bytes(4));
	mkdir($folder);

	file_put_contents($folder . '/plain.js', "var a = 1;\n");
	file_put_contents($folder . '/turkish.js', "// \xC3\xA7\xC4\x9F\xC4\xB1\n");
	file_put_contents($folder . '/bom.js', "\xEF\xBB\xBFvar a;\n");
	file_put_contents($folder . '/cp1254.js', "// \xE7\xF0\xFD\n");
	file_put_contents($folder . '/empty.js', '');

	pg_assert_same(true, pg_design_file_text_editable($folder . '/plain.js'), 'ASCII text is editable');
	pg_assert_same(true, pg_design_file_text_editable($folder . '/turkish.js'), 'UTF-8 text is editable');
	pg_assert_same(true, pg_design_file_text_editable($folder . '/bom.js'), 'a byte order mark is fine');
	pg_assert_same(true, pg_design_file_text_editable($folder . '/empty.js'), 'an empty file is editable');
	pg_assert_same(true, pg_design_file_text_editable($folder . '/missing.js'), 'a missing file is written again by Save');
	pg_assert_same(false, pg_design_file_text_editable($folder . '/cp1254.js'), 'Windows-1254 text is not editable');

	foreach (glob($folder . '/*') as $path) {
		unlink($path);
	}

	rmdir($folder);
}

function test_code_editor_screens_guard_the_file_and_the_request()
{
	foreach (array('edit_javascript.php', 'editor_edit_file.php') as $screen) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $screen);

		$refuse = strpos($source, 'pg_upload_refuse_discarded_body();');
		$post = strpos($source, 'if (!$_POST)');
		pg_assert_same(true, ($refuse !== false) && ($post !== false) && ($refuse < $post), $screen . ': a body over post_max_size is refused before the form is drawn again');

		pg_assert_contains("pg_request_single_values(array('send_to'));", $source, $screen . ': a send_to array is dropped');
		pg_assert_contains('wrap="off">\' . "\\n" . h($code)', $source, $screen . ': a line break after the textarea tag keeps a leading line break');

		$editable = strpos($source, 'pg_design_file_text_editable(FILE_DIRECTORY_PATH');
		$write = strpos($source, 'pg_file_write_whole(');
		pg_assert_same(true, ($editable !== false) && ($write !== false) && ($editable < $write), $screen . ': text that is not UTF-8 is never written over');
		pg_assert_contains("lang('The text of this file is not saved as UTF-8, so it is not shown here and cannot be saved from this screen.')", $source, $screen . ': the note names why');
	}
}
