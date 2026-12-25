<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The doors that put a new file on the disk write its record through
 * pg_file_record_new() (includes/fn/files.php), which takes the file back
 * when the record cannot be written, and none goes on as if it were stored.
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

// Each file and how many new files it records.
function file_doors_record_test_doors()
{
	return array(
		'includes/explorer/handle_items.php'       => 2,
		'includes/explorer/handle_files_media.php' => 1,
		'includes/explorer/handle_zip.php'         => 2,
		'chat.php'                                 => 1,
		'create_file.php'                          => 1,
		'editor_add_file.php'                      => 1,
		'editor_edit_file.php'                     => 1,
		'edit_javascript.php'                      => 1,
		'edit_theme_css.php'                       => 1,
		'import_zip.php'                           => 1,
		'includes/panel/content.php'               => 1,
		'includes/panel/designer.php'              => 2,
		'includes/designer_import.php'             => 1,
		'includes/fn/designer_library.php'         => 1,
		'includes/fn/document_start.php'           => 1,
		'includes/fn/application_jurors.php'       => 1,
		'includes/workspace/canvas.php'            => 1,
	);
}

function test_file_doors_write_the_record_through_the_helper()
{
	foreach (file_doors_record_test_doors() as $file => $count) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_same($count, substr_count($source, 'pg_file_record_new('), $file . ': the records it writes');
		pg_assert_false(strpos($source, 'INSERT INTO files'), $file . ': no record written past the helper');
	}
}

// The same module's variables file is used with or without its row, so the
// module keeps one INSERT of its own.
function test_file_doors_saved_look_or_palette()
{
	$source = pg_test_function_source('pg_design_theme_save_file');

	pg_assert_contains('$id = pg_file_record_new(', $source);
	pg_assert_contains('if (!$id) return', $source, 'and its refusal is read');
	pg_assert_false(strpos($source, 'INSERT INTO files'), 'no record written past the helper');
}

// What the helper answers is read: a 0 never becomes a file's id.
function test_file_doors_read_the_refusal()
{
	foreach (file_doors_record_test_doors() as $file => $count) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$at = 0;

		for ($i = 1; $i <= $count; $i++) {
			$at = strpos($source, 'pg_file_record_new(', $at + 1);

			if ($at === false) {
				break;
			}

			$line = substr($source, (int) strrpos(substr($source, 0, $at), "\n"), 200);
			pg_assert_same(1, preg_match('/(\$\w+) = pg_file_record_new\(/', $line, $match), $file . ': the id is kept');
			pg_assert_same(1, preg_match('/if \((?:!|\()?\\' . ($match[1] ?? '$none') . '\b/', substr($source, $at, 1200)), $file . ' ' . $i . ': and asked');
		}
	}
}
