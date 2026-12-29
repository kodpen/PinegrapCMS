<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the explorer's zip, Office preview and rotate sub-action handlers
 * (includes/explorer/handle_zip.php, includes/explorer/handle_files_media.php):
 * the handlers live there, behind the gate, pg_explorer_handle() calls each
 * one for its sub-action, and the pure parts (the archive's name, the file
 * name an archive entry is extracted under, the formats a picture can be
 * turned in) are unchanged by the move.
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
function test_explorer_zip_and_media_handlers_live_in_their_own_files()
{
	$explorer = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

	$files = array(
		'handle_zip.php' => array(
			"case 'explorer_zip_create':" => 'pg_explorer_handle_zip_create',
			"case 'explorer_zip_extract':" => 'pg_explorer_handle_zip_extract'),
		'handle_files_media.php' => array(
			"case 'explorer_office_preview':" => 'pg_explorer_handle_office_preview',
			"case 'explorer_rotate':" => 'pg_explorer_handle_rotate'));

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

// The archive is named as asked, with ".zip" added when the name does not
// already end in it; with no name it is called "archive".
function test_explorer_zip_archive_name()
{
	pg_assert_same('photos.zip', pg_explorer_zip_archive_name('photos'), 'extension added');
	pg_assert_same('photos.zip', pg_explorer_zip_archive_name('  photos.zip '), 'trimmed, extension kept');
	pg_assert_same('photos.ZIP', pg_explorer_zip_archive_name('photos.ZIP'), 'any case of the extension');
	pg_assert_same('photos.tar.zip', pg_explorer_zip_archive_name('photos.tar'), 'another extension');
	pg_assert_same(lang('archive') . '.zip', pg_explorer_zip_archive_name(''), 'no name');
	pg_assert_same(lang('archive') . '.zip', pg_explorer_zip_archive_name('   '), 'only spaces');
}

// An archive entry is extracted under its last segment, either separator; a
// folder entry gives nothing.
function test_explorer_zip_entry_file_name()
{
	pg_assert_same('cat.jpg', pg_explorer_zip_entry_file_name('cat.jpg'), 'a loose file');
	pg_assert_same('cat.jpg', pg_explorer_zip_entry_file_name('photos/2026/cat.jpg'), 'folders flattened');
	pg_assert_same('cat.jpg', pg_explorer_zip_entry_file_name('photos\\cat.jpg'), 'backslashes are separators');
	pg_assert_same('', pg_explorer_zip_entry_file_name('photos/'), 'a folder entry');
	pg_assert_same('', pg_explorer_zip_entry_file_name(''), 'no name');
	pg_assert_same('Özet.pdf', pg_explorer_zip_entry_file_name('raporlar/Özet.pdf'), 'a Turkish first letter is kept');
	pg_assert_same('Şubat.xlsx', pg_explorer_zip_entry_file_name('raporlar\\Şubat.xlsx'), 'kept after a backslash');
	pg_assert_same('отчет.pdf', pg_explorer_zip_entry_file_name('отчет.pdf'), 'a Cyrillic name is kept whole');
	pg_assert_false(pg_explorer_unsafe_archive_name('отчет.pdf'), 'a Cyrillic name is not taken for a dotfile');
	pg_assert_false(pg_explorer_backup_upload_blocked('Şubat.zip'), 'a Turkish backup name is not blocked');
}

// Only the formats the image engine decodes and encodes can be turned; an SVG
// has no pixels to turn.
function test_explorer_rotatable()
{
	foreach (array('a.jpg', 'a.JPEG', 'a.png', 'a.gif', 'a.bmp', 'a.tiff', 'a.tif', 'a.webp') as $name) {
		pg_assert_true(pg_explorer_rotatable($name), $name);
	}

	foreach (array('a.svg', 'a.pdf', 'a', 'jpg') as $name) {
		pg_assert_false(pg_explorer_rotatable($name), $name);
	}
}

// The file window's Rotate answers a refused turn with the turn's own
// sentences (pg_image_rotate_failure_message()), never Optimize's: an animated
// picture is "Turning it would leave only the first frame".
function test_explorer_rotate_refusal_uses_the_turn_sentences()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/handle_files_media.php'));
	$start = strpos($source, 'function pg_explorer_handle_rotate(');
	pg_assert_true($start !== false, 'the rotate handler is found');
	$end = strpos($source, "\nfunction ", (int) $start + 1);
	$body = ($end === false) ? (string) substr($source, (int) $start) : (string) substr($source, (int) $start, $end - (int) $start);

	pg_assert_contains("pg_image_rotate_failure_message(\$report['reason'], \$file['name'])", $body);
	pg_assert_true(strpos($body, 'Optimizing it') === false, 'the rotate handler does not say Optimizing');
}

// A file of the archive that does not come out is named with its reason; it
// used to be left out and the others counted as if nothing were missing.
function test_explorer_zip_extract_names_a_file_that_did_not_come_out()
{
	if (!class_exists('ZipArchive') || !method_exists('ZipArchive', 'setEncryptionName')) {
		return;
	}

	$path = tempnam(sys_get_temp_dir(), 'pgz');
	$out = $path . '.out';
	$zip = new ZipArchive();
	$zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
	$zip->addFromString('photos/open.txt', 'open');
	$zip->addFromString('photos/locked.txt', str_repeat('locked', 50));
	$zip->setEncryptionName('photos/locked.txt', ZipArchive::EM_AES_256, 'word');
	$zip->addFromString('photos/damaged.txt', 'damaged text here');
	$zip->setCompressionName('photos/damaged.txt', ZipArchive::CM_STORE);
	$zip->close();
	file_put_contents($path, str_replace('damaged text here', 'damagad text here', (string) file_get_contents($path)));

	$zip = new ZipArchive();
	pg_assert_true($zip->open($path) === true, 'the archive opens');
	pg_assert_same('', pg_explorer_zip_entry_write($zip, 0, $out), 'a whole file');
	pg_assert_same('open', (string) @file_get_contents($out));
	@unlink($out);
	pg_assert_same(lang(array('string' => '{var:1} is protected with a password.', 'vars' => array('locked.txt'))), pg_explorer_zip_entry_write($zip, 1, $out), 'a locked file');
	pg_assert_contains('damaged.txt', pg_explorer_zip_entry_write($zip, 2, $out), 'a damaged file is named');
	pg_assert_false(is_file($out), 'nothing half written stays');
	$zip->close();
	@unlink($path);

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_zip.php');
	pg_assert_contains('$not_recorded[] = $lost;', $source, 'the answer names it');
}
