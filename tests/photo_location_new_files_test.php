<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A photo's location data is removed when it is uploaded
 * (includes/fn/photo_location.php): every place that stores a new file from
 * a person, run with a photo that names a place. The rest of the photo
 * stays, a file that is no picture stays as it is, and the size recorded is
 * the stored file's.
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
require_once(__DIR__ . '/photo_location_test.php');
require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/document_start.php');
require_once(PG_FUNCTIONS_DIR . '/includes/designer_import.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/archive.php');

// What the stand-ins below answer and what was recorded.
class PgTestPhotoFiles
{
	public static $clean = true;
	public static $sizes = array();
	public static $picture = '';
}

// The code between two texts of a file, $start included.
function photo_location_new_files_part($file, $start, $end)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$from = strpos($source, $start);
	$to = ($from === false) ? false : strpos($source, $end, $from);
	pg_assert_true($to !== false, $file . ': the part that stores the file was not found');

	return substr($source, $from, $to - $from);
}

// The functions, and the parts of the screens that store a file, read into a
// namespace whose stand-ins keep what would be recorded instead of asking a
// database; every other call is the product's.
function photo_location_new_files_load()
{
	if (defined('PgTestPhotoFilesRun\FILE_DIRECTORY_PATH')) {
		return;
	}

	$dir = sys_get_temp_dir() . '/pg_photo_files_' . getmypid() . '_' . mt_rand();
	mkdir($dir);
	define('PgTestPhotoFilesRun\FILE_DIRECTORY_PATH', $dir);

	$code = 'namespace PgTestPhotoFilesRun; use \PgTestPhotoFiles as S;
		const USER_ID = 7; const PATH = "/"; const OUTPUT_PATH = "/"; const URL_SCHEME = "https://"; const HOSTNAME_SETTING = "example.com";
		class Row { public static $con = null; }
		class_alias("PgTestPhotoFilesRun\\\\Row", "PgTestPhotoFilesRun\\\\db");
		function pg_photo_location_clean_file($path) { return S::$clean && \pg_photo_location_clean_file($path); }
		function pg_photo_copy_new($from, $to) { return S::$clean && \pg_photo_copy_new($from, $to); }
		function pg_photo_write_new($path, $bytes) { return S::$clean && \pg_photo_write_new($path, $bytes); }
		function pg_file_record_new($path, $name, $extension, $row) { S::$sizes[] = $row["size"]; return 7; }
		function pg_image_editor_record($kind, $name) { S::$sizes[] = filesize(FILE_DIRECTORY_PATH . "/" . $name); return array(array("status" => "success", "id" => 7)); }
		function db_q($sql, $values) { S::$sizes[] = $values[4]; return true; }
		function db($sql) {
			if (preg_match("/VALUES\s*\((.*)\)/s", $sql, $match)) {
				S::$sizes[] = (int) trim(explode(",", $match[1])[3], " \n\'");
			}
			return true;
		}
		function db_value($sql) { return 5; }
		function db_item($sql) { return null; }
		function escape($text) { return $text; }
		function e($text) { return $text; }
		function mysqli_insert_id($con) { return 7; }
		function mysqli_error($con) { return ""; }
		function get_unique_name($options) { return $options["name"]; }
		function pg_audit_record() {}
		function pg_announce() {}
		function log_activity() {}
		function pg_db_guard_wait_back() { return true; }
		function check_edit_access() { return true; }
		function pg_recycle_is_inside() { return false; }
		function pg_folder_binned() { return false; }
		function pg_image_settings() { return array("upload_max_dimension" => 0, "resize_quality" => 80); }
		function pg_process_image_file() { return array("status" => "skipped"); }
		function pg_video_upload_warning() { return ""; }
		function respond($answer) { throw new \Exception($answer["message"]); }
		function api_fail_server($message) { throw new \Exception($message); }
		function editor_add_file_refuse($message) { throw new \Exception($message); }
		function pg_document_start_keep_dir() { return FILE_DIRECTORY_PATH; }
		function pg_document_picture($path, $part) { return array("name" => S::$picture[0], "bytes" => S::$picture[1]); }
		function pg_di_folder_path() { return 5; }
		function ws_folder_fault() { return ""; }
		function ws_channel_folder_id() { return 5; }
		function ws_note_folder_id() { return 5; }
		function ws_note_folders_ready() { return true; }
		function ws_upload_max_bytes() { return 9000000; }
		function erp_archive_ready() { return true; }
		function erp_archive_file() { return S::$sizes ? array("id" => 7) : null; }
		function ws_canvas_pictures_point() {}
		';

	foreach (array('pg_file_store_upload', 'pg_explorer_upload_store', 'pg_document_start_store', 'pg_di_store_file', 'ws_store_file_bytes',
		'ws_note_file_store_bytes', 'erp_archive_store', 'pg_image_editor_pictures_saved', 'ws_canvas_pictures_keep', 'pg_image_editor_keep_picture') as $function) {
		$code .= pg_test_function_source($function) . "\n";
	}

	$parts = array(
		'design_file' => array('add_design_file.php', '// A failed copy writes no row.', 'if (!$inserted) {'),
		'editor'      => array('editor_add_file.php', '$file_type = $_FILES', 'if (!$file_id) {'),
		'api'         => array('includes/api/resources/files.php', '$destination = FILE_DIRECTORY_PATH', 'if (!$id) {'),
		'content'     => array('includes/panel/content.php', '// Write the file as a whole;', 'if (!$file_id) {'),
		'unzip'       => array('includes/explorer/handle_zip.php', '$new_path = FILE_DIRECTORY_PATH', '// Named in the answer'),
		'site_zip'    => array('import_zip.php', "\$not_stored = '';", "if (\$not_stored !== '') {"),
		'site_design' => array('import_design.php', '// A failed write leaves the old file', 'if ($saved === false)'));

	foreach ($parts as $name => $part) {
		$code .= 'function part_' . $name . '($given) { extract($given); foreach (array(0) as $index) { '
			. photo_location_new_files_part($part[0], $part[1], $part[2]) . " } }\n";
	}

	eval($code);
}

// Each place: the kinds of file it takes, and how it is handed one.
function photo_location_new_files_doors()
{
	$run = 'PgTestPhotoFilesRun\\';
	$user = array('id' => 7, 'role' => 1);
	$all = array('jpg', 'png', 'webp', 'pdf');
	$url = function ($name, $bytes) {
		return array(array('id' => 'a', 'name' => $name, 'data' => 'data:image/' . ((substr($name, -3) === 'png') ? 'png' : 'jpeg') . ';base64,' . base64_encode($bytes)));
	};
	$upload = function ($bytes, $use) {
		$path = photo_location_file($bytes);

		try {
			$use($path);
		} finally {
			@unlink($path);
		}
	};
	$common = array('sql_folder_id' => 5, 'sql_description' => '', 'sql_design' => 0, 'old_file_backed_up' => false, 'url' => '', 'failed_files' => array(),
		'upload_folder_id' => 5, 'upload_description' => '', 'folder_id' => 5, 'folder' => 5, 'extract_folder_id' => 5, 'user' => $user, 'app' => array('owner' => $user),
		'attachment' => 0, 'dimensions' => false, 'params' => array(), 'skipped_items' => array(), 'failed_message' => '');

	return array(
		'design file' => array($all, function ($name, $bytes) use ($run, $common, $upload) {
			$upload($bytes, function ($path) use ($run, $common, $name, $bytes) {
				$_FILES = array('file' => array('tmp_name' => array($path), 'size' => array(strlen($bytes))));
				call_user_func($run . 'part_design_file', $common + array('file_name' => $name, 'original_name' => $name, 'file_extension' => 'x'));
			});
		}),
		'editor' => array($all, function ($name, $bytes) use ($run, $common, $upload) {
			$upload($bytes, function ($path) use ($run, $common, $name, $bytes) {
				$_FILES = array('upload' => array('name' => $name, 'type' => '', 'tmp_name' => $path, 'size' => strlen($bytes)));
				call_user_func($run . 'part_editor', $common + array('file_name' => $name));
			});
		}),
		'API' => array($all, function ($name, $bytes) use ($run, $common, $upload) {
			$upload($bytes, function ($path) use ($run, $common, $name) {
				call_user_func($run . 'part_api', $common + array('file_name' => $name, 'temporary' => $path, 'extension' => 'x'));
			});
		}),
		'panel content' => array($all, function ($name, $bytes) use ($run, $common) {
			call_user_func($run . 'part_content', $common + array('file_name' => $name, 'file_extension' => 'x', 'image_data' => $bytes));
		}),
		'archive in the File Manager' => array($all, function ($name, $bytes) use ($run, $common, $upload) {
			$upload('', function ($path) use ($run, $common, $name, $bytes) {
				$zip = new ZipArchive();
				$zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
				$zip->addFromString($name, $bytes);
				$zip->close();
				$zip->open($path);
				call_user_func($run . 'part_unzip', $common + array('zip' => $zip, 'new_name' => $name));
				$zip->close();
			});
		}),
		'site from an archive' => array($all, function ($name, $bytes) use ($run, $common) {
			call_user_func($run . 'part_site_zip', $common + array('name' => $name, 'entry_name' => $name, 'extension' => 'x', 'content' => $bytes));
		}),
		'site from an address' => array($all, function ($name, $bytes) use ($run, $common) {
			call_user_func($run . 'part_site_design', $common + array('name' => $name, 'extension' => 'x', 'content' => $bytes));
		}),
		'file library' => array($all, function ($name, $bytes) use ($run, $upload) {
			$upload($bytes, function ($path) use ($run, $name, $bytes) {
				$stored = call_user_func($run . 'pg_file_store_upload', $path, $name, strlen($bytes), array('folder' => 5));

				if ($stored['ok']) {
					pg_assert_same(PgTestPhotoFiles::$sizes[0], $stored['file']['size'], 'the size answered');
				}
			});
		}),
		'File Manager' => array($all, function ($name, $bytes) use ($run, $user) {
			call_user_func($run . 'pg_explorer_upload_store', 'explorer_upload', array('target_folder_id' => 5, 'name' => $name, 'data' => 'data:;base64,' . base64_encode($bytes)), $user);
		}),
		'document' => array(array('jpg', 'png'), function ($name, $bytes) use ($run) {
			$token = str_repeat('a', 32);
			$document = constant($run . 'FILE_DIRECTORY_PATH') . '/' . $token . '.docx';
			file_put_contents($document, 'x');
			PgTestPhotoFiles::$picture = array($name, $bytes);
			$_SESSION['software']['document_keep'][$token] = array('pictures' => array(1 => array('n' => 1, 'part' => 'word/media/a', 'alt' => '')));
			call_user_func($run . 'pg_document_start_store', $token, array(1), 'brief', 7);
		}),
		'designer import' => array($all, function ($name, $bytes) use ($run) {
			$context = (object) array('files' => array($name => array('name' => $name, 'ext' => 'x')), 'project' => 'a', 'user_id' => 7, 'warnings' => array());
			call_user_func($run . 'pg_di_store_file', $name, $bytes, $context);
		}),
		'Workspace' => array($all, function ($name, $bytes) use ($run) {
			call_user_func($run . 'ws_store_file_bytes', array('id' => 3), $name, 'x', $bytes, 7);
		}),
		'note' => array($all, function ($name, $bytes) use ($run) {
			call_user_func($run . 'ws_note_file_store_bytes', array('id' => 7), array('id' => 3), $name, $bytes);
		}),
		'ERP document' => array($all, function ($name, $bytes) use ($run) {
			call_user_func($run . 'erp_archive_store', 'expense', 3, $bytes, 'A1', substr($name, 2), 7);
		}),
		'picture of an edited picture' => array(array('jpg', 'png'), function ($name, $bytes) use ($run, $url, $user) {
			$request = array('pictures' => $url($name, $bytes));
			call_user_func_array($run . 'pg_image_editor_pictures_saved', array(array(array('status' => 'success')), &$request, 5, $user));
		}),
		'picture of a canvas' => array(array('jpg', 'png'), function ($name, $bytes) use ($run, $url) {
			call_user_func($run . 'ws_canvas_pictures_keep', 3, new stdClass(), $url($name, $bytes), 7);
		}),
		'picture of a design file' => array(array('jpg', 'png', 'webp'), function ($name, $bytes) use ($run, $user) {
			call_user_func($run . 'pg_image_editor_keep_picture', $bytes, substr($name, 2), 5, $user, 'a');
		}));
}

// A photo of each kind that names a place, and a file that is no picture.
function photo_location_new_files_samples()
{
	$exif = photo_location_tiff();
	$webp = photo_location_drawn('webp');
	$webp .= 'EXIF' . pack('V', strlen($exif)) . $exif . ((strlen($exif) % 2) ? "\x00" : '');

	return array(
		'jpg'  => photo_location_jpeg(photo_location_segment("Exif\x00\x00" . $exif)),
		'png'  => photo_location_png('iTXt', "XML:com.adobe.xmp\x00\x01\x00\x00\x00" . gzcompress(photo_location_xmp())),
		'webp' => 'RIFF' . pack('V', strlen($webp) - 8) . substr($webp, 8),
		'pdf'  => '%PDF-1.4 ' . $exif . photo_location_xmp());
}

// Hands a file to a place and gives back the files it left.
function photo_location_new_files_hand($hand, $name, $bytes)
{
	$dir = constant('PgTestPhotoFilesRun\FILE_DIRECTORY_PATH');
	$files = $_FILES;
	$session = $_SESSION ?? null;
	$_SESSION = array('sessionusername' => 'a');
	PgTestPhotoFiles::$sizes = array();
	$said = '';

	try {
		$hand($name, $bytes);
	} catch (Exception $refused) {
		$said = $refused->getMessage();
	}

	$_FILES = $files;
	$_SESSION = $session;
	$left = array();

	foreach (array_diff((array) scandir($dir), array('.', '..')) as $file) {
		$left[] = (string) file_get_contents($dir . '/' . $file);
		unlink($dir . '/' . $file);
	}

	return array($left, $said);
}

function test_photo_location_goes_wherever_a_file_is_stored()
{
	photo_location_new_files_load();
	$samples = photo_location_new_files_samples();

	foreach (photo_location_new_files_doors() as $door => $part) {
		foreach ($part[0] as $kind) {
			$photo = $samples[$kind];
			$what = $door . ', ' . $kind;
			list($left, $said) = photo_location_new_files_hand($part[1], 'a.' . $kind, $photo);

			pg_assert_same('', $said, $what . ': refused');
			pg_assert_same(1, count($left), $what . ': one file is stored');
			pg_assert_same(array(strlen($left[0])), PgTestPhotoFiles::$sizes, $what . ': the recorded size is the stored file\'s');

			if ($kind === 'pdf') {
				pg_assert_true($left[0] === $photo, $what . ': the file changed');
				continue;
			}

			pg_assert_false(pg_photo_location_remove($left[0])['found'], $what . ': the place is still there');
			pg_assert_true($left[0] === pg_photo_location_remove($photo)['bytes'], $what . ': something else changed');

			if ($kind === 'jpg') {
				$picture = strpos($photo, "\xFF\xDB");
				pg_assert_true(substr($left[0], $picture) === substr($photo, $picture), $what . ': the picture data changed');
				pg_assert_contains('2024:01:02 03:04:05', $left[0], $what . ': the date is gone');
			}

			if (($kind === 'jpg') && function_exists('exif_read_data')) {
				$exif = (array) @exif_read_data('data://image/jpeg;base64,' . base64_encode($left[0]));
				pg_assert_same(6, $exif['Orientation'] ?? null, $what . ': the orientation');
			}
		}
	}
}

// A photo that could not be written again leaves no file and no record.
function test_photo_location_not_removed_stores_nothing()
{
	photo_location_new_files_load();
	$samples = photo_location_new_files_samples();
	PgTestPhotoFiles::$clean = false;

	try {
		foreach (photo_location_new_files_doors() as $door => $part) {
			$left = photo_location_new_files_hand($part[1], 'a.jpg', $samples['jpg'])[0];
			pg_assert_same(0, count($left), $door . ': a file is left');
			pg_assert_same(array(), PgTestPhotoFiles::$sizes, $door . ': a file is recorded');
		}
	} finally {
		PgTestPhotoFiles::$clean = true;
	}
}

function test_photo_location_write_new_stores_the_photo_without_it()
{
	$photo = photo_location_new_files_samples()['png'];
	$path = photo_location_file('');

	pg_assert_true(pg_photo_write_new($path, $photo));
	pg_assert_true(file_get_contents($path) === pg_photo_location_remove($photo)['bytes']);
	unlink($path);

	pg_assert_false(pg_photo_write_new($path . '.none/a.png', $photo), 'a folder that is not there');
}

// A picture two layers show is one file, both layers pointing at it.
function test_photo_location_new_files_same_picture_once()
{
	photo_location_new_files_load();

	$run = 'PgTestPhotoFilesRun\\';
	$png = 'data:image/png;base64,' . base64_encode(photo_location_drawn('png'));
	$pictures = array(array('id' => 'l1', 'name' => 'a', 'data' => $png), array('id' => 'l2', 'name' => 'a', 'data' => $png));
	PgTestPhotoFiles::$clean = true;
	PgTestPhotoFiles::$sizes = array();
	$request = array('pictures' => $pictures);
	$record = call_user_func_array($run . 'pg_image_editor_pictures_saved', array(array(array('status' => 'success')), &$request, 5, array('id' => 7, 'role' => 1)));

	pg_assert_same(1, count(PgTestPhotoFiles::$sizes), 'one file of a saved picture');
	pg_assert_same(array('l1', 'l2'), array_keys((array) ($record[0]['pictures'] ?? array())), 'both layers named');

	foreach (glob(constant($run . 'FILE_DIRECTORY_PATH') . '/*') as $file) {
		unlink($file);
	}

	PgTestPhotoFiles::$sizes = array();
	$saved = call_user_func($run . 'ws_canvas_pictures_keep', 3, new stdClass(), $pictures, 7);

	pg_assert_same(1, count(PgTestPhotoFiles::$sizes), 'one file of a canvas\'s picture');
	pg_assert_same($saved['l1'] ?? 1, $saved['l2'] ?? 2, 'both layers point at it');

	foreach (glob(constant($run . 'FILE_DIRECTORY_PATH') . '/*') as $file) {
		unlink($file);
	}
}
