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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/launch_summary.php');
require_once(__DIR__ . '/photo_location_test.php');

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

// What the stand-ins of the two functions below were given.
class PgTestPhotoDoors
{
	public static $clean = true;
	public static $recorded = array();
	public static $stored = array();
}

// The two functions, read into a namespace whose stand-ins keep what would
// be stored instead of asking a database; every other call is the product's.
function photo_location_doors_load()
{
	if (function_exists('PgTestPhotoDoorsRun\pg_chat_store_upload')) {
		return;
	}

	$chat = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/chat.php');
	$at = (int) strpos($chat, 'function pg_chat_store_upload(');
	$chat = substr($chat, $at, (int) strpos($chat, "\n}\n", $at) + 3 - $at);

	$dir = sys_get_temp_dir() . '/pg_photo_doors_' . getmypid() . '_' . mt_rand();
	mkdir($dir);
	define('PgTestPhotoDoorsRun\FILE_DIRECTORY_PATH', $dir);

	eval('namespace PgTestPhotoDoorsRun; use \PgTestPhotoDoors as S;
		function pg_photo_location_clean_file($path) { return S::$clean && \pg_photo_location_clean_file($path); }
		function pg_chat_attachments_ready() { return true; }
		function pg_chat_upload_kind($name) { return (substr($name, -4) === ".pdf") ? "file" : "image"; }
		function get_unique_name($options) { return $options["name"]; }
		function pg_default_upload_folder($setting) { return 5; }
		function pg_file_record_new($path, $name, $extension, $row) {
			S::$recorded[] = array("path" => $path, "size" => $row["size"], "bytes" => file_get_contents($path));
			return 7;
		}
		function is_uploaded_file($path) { return is_file($path); }
		function pg_launch_summary_kind_ready() { return true; }
		function pg_launch_summary_line($id) { return array("answer_kind" => 2, "line_text" => "Photos"); }
		function pg_launch_summary_line_files($line) { return array(); }
		function pg_launch_summary_folder_id() { return 5; }
		function pg_launch_summary_line_files_store($id, $ids) {}
		function pg_launch_summary_bell($line, $files) {}
		function pg_file_store_upload($path, $name, $size, $options) {
			S::$stored[] = array("size" => $size, "bytes" => file_get_contents($path));
			return array("ok" => true, "file" => array("id" => 7));
		}
		' . $chat . pg_test_function_source('pg_launch_summary_files_add_held'));
}

// A PNG whose location goes, which makes the file shorter or longer.
function photo_location_doors_photo()
{
	return photo_location_png('iTXt', "XML:com.adobe.xmp\x00\x01\x00\x00\x00" . gzcompress(photo_location_xmp()));
}

function photo_location_doors_files()
{
	return array_values(array_diff((array) scandir(constant('PgTestPhotoDoorsRun\FILE_DIRECTORY_PATH')), array('.', '..')));
}

function test_photo_location_doors_chat()
{
	photo_location_doors_load();
	$photo = photo_location_doors_photo();
	$send = 'PgTestPhotoDoorsRun\pg_chat_store_upload';

	foreach (array('a.png', 'a.pdf') as $name) {
		PgTestPhotoDoors::$recorded = array();
		$answer = $send($name, base64_encode($photo), true, true);
		pg_assert_same(7, $answer['file_id'] ?? null, $name . ' is stored');

		$kept = PgTestPhotoDoors::$recorded[0];
		pg_assert_false(pg_photo_location_remove($kept['bytes'])['found'], $name . ': the place is still there');
		pg_assert_true($kept['bytes'] !== $photo && $kept['size'] === strlen($kept['bytes']), $name . ': the stored size');
		unlink($kept['path']);
	}

	// A photo that cannot be written again is not kept.
	PgTestPhotoDoors::$recorded = array();
	PgTestPhotoDoors::$clean = false;
	$answer = $send('a.png', base64_encode($photo), true, true);
	PgTestPhotoDoors::$clean = true;

	pg_assert_same(array('error' => lang('The file could not be saved.')), $answer);
	pg_assert_same(array(), PgTestPhotoDoors::$recorded);
	pg_assert_same(array(), photo_location_doors_files(), 'a file is left');

	rmdir(constant('PgTestPhotoDoorsRun\FILE_DIRECTORY_PATH'));
}

function test_photo_location_doors_launch_summary()
{
	photo_location_doors_load();
	$photo = photo_location_doors_photo();
	$path = photo_location_file($photo);
	$send = 'PgTestPhotoDoorsRun\pg_launch_summary_files_add_held';
	$upload = array('name' => 'a.png', 'tmp_name' => $path, 'size' => strlen($photo), 'error' => UPLOAD_ERR_OK);

	PgTestPhotoDoors::$stored = array();
	$out = $send('open', 3, array($upload));
	pg_assert_same(1, $out['kept']);
	pg_assert_same(array(), $out['refused']);

	$kept = PgTestPhotoDoors::$stored[0];
	pg_assert_false(pg_photo_location_remove($kept['bytes'])['found'], 'the place is still there');
	pg_assert_true($kept['bytes'] !== $photo && $kept['size'] === strlen($kept['bytes']), 'the stored size');

	// A photo that cannot be written again is refused, and the reason said.
	PgTestPhotoDoors::$stored = array();
	PgTestPhotoDoors::$clean = false;
	$out = $send('open', 3, array($upload));
	PgTestPhotoDoors::$clean = true;
	unlink($path);

	pg_assert_same(0, $out['kept']);
	pg_assert_same(array(lang(array('string' => 'The server could not accept {var:1}. Please try again.', 'vars' => array('a.png')))), $out['refused']);
	pg_assert_same(array(), PgTestPhotoDoors::$stored);
}
