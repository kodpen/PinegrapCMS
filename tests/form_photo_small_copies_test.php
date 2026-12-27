<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The smaller copies of a photo sent through a form's image field: asked for
 * on the photo's own address and answered after its access check alone, sent
 * private, without the camera's data, gone with the photo, and never a way to
 * fill the server; and the photo a reviewer sees in an entry.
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
require_once(PG_FUNCTIONS_DIR . '/includes/record_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_my_reviews.php');

/** A folder of its own for one test. */
function form_photo_folder()
{
	$folder = sys_get_temp_dir() . '/pg_form_photo_' . getmypid() . '_' . mt_rand();
	mkdir($folder . '/img', 0777, true);

	return $folder;
}

/** A 1200 x 900 JPEG with an Exif block that names its camera. */
function form_photo_jpeg($path)
{
	$image = imagecreatetruecolor(1200, 900);

	for ($i = 0; $i < 900; $i++) {
		imagefilledellipse($image, mt_rand(0, 1200), mt_rand(0, 900), 60, 60, mt_rand(0, 0xFFFFFF));
	}

	ob_start();
	imagejpeg($image, null, 95);
	$bytes = (string) ob_get_clean();
	pg_image_destroy($image);

	$make = "SecretCamera\0\0";
	$tiff = "II*\0" . pack('V', 8) . pack('v', 1) . pack('vvVV', 0x010F, 2, strlen($make), 26) . pack('V', 0) . $make;
	$block = "Exif\0\0" . $tiff;
	file_put_contents($path, "\xFF\xD8\xFF\xE1" . pack('n', strlen($block) + 2) . $block . substr($bytes, 2));
}

function form_photo_clean($folder)
{
	pg_image_derivative_remove_tree($folder, microtime(true) + 5);
}

function test_form_photo_copy_is_decided_after_the_one_access_check()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_file.php');
	$refusal = strpos($source, "'Sorry, you do not have access to view this file attachment.'), 403);\n}\n\n// The visitor may open the file");
	$photo = strpos($source, '$form_photo = (pg_record_file_photo_ids(');
	$made = strpos($source, 'pg_image_derivative_waited(');

	pg_assert_true(($refusal !== false) && ($photo !== false) && ($made !== false), 'the three places');
	pg_assert_true(($refusal < $photo) && ($photo < $made), 'refused before a copy is thought of');
	pg_assert_same(1, substr_count($source, 'pg_record_file_photo_ids('), 'asked in one place');
	pg_assert_contains("&& ((\$file['attachment'] != 1) || \$form_photo)", $source, 'no other attachment has copies');

	foreach (array('erp_document', 'workspace_file', 'chat_attachment', 'product_form_upload', 'volunteer_document') as $kind) {
		pg_assert_contains('($' . $kind . ' === false)', substr($source, strpos($source, '$form_photo = false;'), 400), $kind . ' is no form photo');
	}

	pg_assert_contains("if ((\$file['attachment'] == 1) || \$file_open['upload']) {\n    \$cache_control_type = 'private';", $source, 'copy and original alike');
}

function test_form_photo_is_an_image_field_and_nothing_else()
{
	$source = pg_test_function_source('pg_record_file_photo_ids');

	pg_assert_contains("form_fields.collection_kind = 'image'", $source);
	pg_assert_contains("form_fields.type = 'file upload'", $source, 'no signature');
	pg_assert_contains('form_data.form_id > 0', $source, 'no product form answer');
	pg_assert_contains('INNER JOIN files ON comments.file_id = files.id', $source, 'a comment\'s');
	pg_assert_contains("files.type IN ('" . implode("', '", pg_review_photo_extensions()) . "')", $source, 'and of those the photos alone');
	pg_assert_same(array(), pg_record_file_photo_ids(array()));
	pg_assert_same(array(), pg_record_file_photo_ids(array(0, 'x')));
	pg_assert_contains("(!empty(\$row['attachment']) && !\$row['form_photo'])", pg_test_function_source('pg_img_responsive'), 'the markup asks the same');
}

function test_form_photo_srcset_ends_at_the_widest_copy()
{
	$none = array('webp' => false, 'avif' => false);

	pg_assert_same('/a.jpg?w=480 480w, /a.jpg?w=960 960w, /a.jpg?w=1440 1440w, /a.jpg?w=1920 1920w', pg_img_responsive_sets('/a.jpg', 4000, 'jpg', $none, false)['srcset'], 'a wide window is not sent the camera\'s file');
	pg_assert_contains(', /a.jpg 4000w', pg_img_responsive_sets('/a.jpg', 4000, 'jpg', $none)['srcset'], 'a File Manager picture as before');
	pg_assert_same('/a.jpg?w=480 480w, /a.jpg 900w', pg_img_responsive_sets('/a.jpg', 900, 'jpg', $none, false)['srcset'], 'a small photo is its own widest');
}

function test_form_photo_copy_carries_no_camera_data()
{
	$folder = form_photo_folder();
	form_photo_jpeg($folder . '/p.jpg');
	pg_assert_contains('SecretCamera', (string) file_get_contents($folder . '/p.jpg'));

	$copy = pg_image_derivative(7, $folder . '/p.jpg', array('width' => 480, 'format' => ''), $folder . '/img');
	pg_assert_same('derivative', $copy['status']);
	$bytes = (string) file_get_contents($copy['path']);
	pg_assert_false(strpos($bytes, 'SecretCamera') !== false, 'no camera');
	pg_assert_false(strpos($bytes, 'Exif') !== false, 'no Exif block at all');

	form_photo_clean($folder);
}

function test_form_photo_copies_go_with_the_photo()
{
	$folder = form_photo_folder();
	form_photo_jpeg($folder . '/p.jpg');
	mkdir($folder . '/img.old-1-1/7', 0777, true);
	file_put_contents($folder . '/img.old-1-1/7/480-0123456789ab.jpg', 'x');

	foreach (array(7, 8) as $id) {
		pg_image_derivative($id, $folder . '/p.jpg', array('width' => 480, 'format' => ''), $folder . '/img');
	}

	pg_image_derivative_forget(array(7, 0, ''), $folder . '/img');
	pg_assert_false(is_dir($folder . '/img/7'), 'every copy');
	pg_assert_false(is_dir($folder . '/img.old-1-1/7'), 'those Clear caches set aside too');
	pg_assert_same(1, count((array) glob($folder . '/img/8/*.jpg')), 'another photo keeps its own');

	form_photo_clean($folder);
}

/** Every door that deletes such a file: the file first, then its copies. */
function test_form_photo_every_delete_door_takes_the_copies()
{
	$doors = array(
		'pg_record_files_delete()' => pg_test_function_source('pg_record_files_delete'),
		'_pg_privacy_erase_apply_files()' => pg_test_function_source('_pg_privacy_erase_apply_files'),
	);

	foreach (array('/includes/explorer/handle_files.php', '/includes/explorer/recycle_bin.php', '/includes/panel/explorer.php', '/edit_files.php') as $file) {
		$doors[$file] = (string) pg_test_read_source(PG_FUNCTIONS_DIR . $file);
	}

	foreach ($doors as $door => $source) {
		pg_assert_same(1, preg_match('/@unlink\(FILE_DIRECTORY_PATH [^\n]+\n[\s}]*pg_image_derivative_forget\(array\(/', $source), $door);
	}
}

/** A file that is deleted while its copy is made: gone once the encode is over. */
class Form_Photo_Going_Stream
{
	public static $file = '';
	public static $cache = '';
	public static $encoding = false;
	public static $gone = false;
	public $context;
	private $handle;

	public function stream_open($path, $mode, $options, &$opened)
	{
		// The .try mark stands while the copy is encoded.
		self::$encoding = self::$encoding || (bool) glob(self::$cache . '/*/*.try');
		$this->handle = fopen(self::$file, 'rb');

		return true;
	}

	public function stream_read($count) { return fread($this->handle, $count); }
	public function stream_eof() { return feof($this->handle); }
	public function stream_tell() { return ftell($this->handle); }
	public function stream_seek($offset, $whence) { return fseek($this->handle, $offset, $whence) === 0; }
	public function stream_stat() { return fstat($this->handle); }
	public function stream_set_option($option, $arg1, $arg2) { return false; }
	public function stream_close() { fclose($this->handle); }

	public function url_stat($path, $flags)
	{
		self::$gone = self::$gone || (self::$encoding && !glob(self::$cache . '/*/*.try'));

		return self::$gone ? false : stat(self::$file);
	}
}

function test_form_photo_deleted_while_its_copy_is_made_leaves_none()
{
	$folder = form_photo_folder();
	form_photo_jpeg($folder . '/p.jpg');
	Form_Photo_Going_Stream::$file = $folder . '/p.jpg';
	Form_Photo_Going_Stream::$cache = $folder . '/img';
	Form_Photo_Going_Stream::$encoding = false;
	Form_Photo_Going_Stream::$gone = false;
	stream_wrapper_register('pgformphoto', 'Form_Photo_Going_Stream');

	$copy = pg_image_derivative(7, 'pgformphoto://p.jpg', array('width' => 480, 'format' => ''), $folder . '/img');

	stream_wrapper_unregister('pgformphoto');

	pg_assert_true(Form_Photo_Going_Stream::$gone, 'the photo went while its copy was made');
	pg_assert_same('original', $copy['status']);
	pg_assert_false(is_dir($folder . '/img/7'), 'nothing is left behind');

	form_photo_clean($folder);
}

function test_form_photo_waits_for_a_slot_and_no_longer()
{
	$folder = form_photo_folder();
	form_photo_jpeg($folder . '/p.jpg');
	$slots = array();

	while (($slot = pg_image_encode_slot_take($folder . '/img')) !== null) {
		$slots[] = $slot;
	}

	$waited = 0;
	$copy = pg_image_derivative_waited(7, $folder . '/p.jpg', array('width' => 480, 'format' => ''), $folder . '/img', null, 1000, function ($ms) use (&$waited) {
		$waited += $ms;
	});
	pg_assert_same(array('busy', 1000), array($copy['status'], $waited), 'past the limit the original goes');

	$copy = pg_image_derivative_waited(7, $folder . '/p.jpg', array('width' => 480, 'format' => ''), $folder . '/img', null, 1000, function () use (&$slots) {
		pg_image_encode_slot_release(array_pop($slots));
	});
	pg_assert_same('derivative', $copy['status'], 'made once a slot is free');

	array_map('pg_image_encode_slot_release', $slots);
	form_photo_clean($folder);
}

function test_form_photo_that_is_no_picture_costs_nothing()
{
	$folder = form_photo_folder();
	file_put_contents($folder . '/fake.jpg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
	file_put_contents($folder . '/a.pdf', '%PDF-1.4');
	file_put_contents($folder . '/a.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');
	file_put_contents($folder . '/a.heic', pack('N', 24) . 'ftypheic' . str_repeat("\0", 40));

	foreach (array('fake.jpg', 'a.pdf', 'a.svg', 'a.heic') as $name) {
		$copy = pg_image_derivative(7, $folder . '/' . $name, array('width' => 480, 'format' => 'webp'), $folder . '/img');
		pg_assert_same('original', $copy['status'], $name);
	}

	pg_assert_same(array(), (array) glob($folder . '/img/7/*.jpg'));
	form_photo_clean($folder);
}

function test_form_photo_in_a_reviewers_entry()
{
	pg_assert_same(array(640, 480), pg_application_entry_photo_box(4000, 3000));
	pg_assert_same(array(360, 480), pg_application_entry_photo_box(3000, 4000), 'a tall one whole');
	pg_assert_same(array(300, 200), pg_application_entry_photo_box(300, 200), 'never enlarged');
	pg_assert_same(array(0, 0), pg_application_entry_photo_box(0, 0));

	$row = array('file_name' => 'no-such-photo.jpg', 'file_type' => 'jpg', 'image_width' => '4000', 'image_height' => '3000');
	$html = pg_application_entry_photo_html($row, 'my_reviews.php?review=1&file=11', 'Photo "A"', '/no/such/photo.jpg');
	pg_assert_contains('href="my_reviews.php?review=1&amp;file=11"', $html, 'pressed, the photo as it was sent');
	pg_assert_contains('src="my_reviews.php?review=1&amp;file=11&amp;w=960"', $html, 'the copy through the same door');
	pg_assert_contains(' width="640" height="480" alt="Photo &quot;A&quot;" loading="lazy"', $html);
	pg_assert_same('', pg_application_entry_photo_html(array('image_width' => '0', 'image_height' => '0') + $row, 'x?a=1', 'Photo', '/no/such/photo.jpg'), 'not measured: the link alone');

	$send = pg_test_function_source('pg_application_review_file_send');
	pg_assert_true(strpos($send, 'pg_application_review_file($mr, $file_id)') < strpos($send, 'pg_image_derivative_waited('), 'the review opens the photo first');
	pg_assert_contains("\$file['photo'] ? pg_image_derivative_request(\$_GET) : null", $send, 'an image field\'s photo alone');
	pg_assert_contains("header('Cache-Control: private, no-store')", $send);
}

// A list asks for the copy; a click opens the photo as it was sent.
function test_comment_photo_is_drawn_from_its_copy()
{
	$html = pg_comment_image_thumbnail_html('a photo.jpg');

	pg_assert_same(1, preg_match('/href="([^"]+)".*src="([^"]+)"/', $html, $found));
	pg_assert_same($found[1] . '?w=480', $found[2]);
	pg_assert_same('', pg_comment_image_thumbnail_html('letter.pdf'), 'no picture of a document');
	pg_assert_contains('?w=320"', pg_comment_image_thumbnail_html('a.png', 50, 'float-start', 'width: 50px', 320));

	foreach (array('includes/fn/comment_list_edit.php', 'edit_comment.php', 'get_page_content.php') as $screen) {
		pg_assert_contains('pg_comment_image_thumbnail_html(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $screen), $screen);
	}
}

// Every door that deletes a comment's file takes its copies away, once the
// file itself is off the disk.
function test_comment_photo_copies_go_with_the_photo()
{
	$doors = array(
		'edit_comment.php' => 2, 'edit_page.php' => 1, 'edit_pages.php' => 1, 'includes/explorer/recycle_bin.php' => 2,
		'includes/api/resources/comments.php' => 1, 'includes/fn/comment_delete.php' => 1, 'includes/fn/comment_own.php' => 1,
		'includes/fn/comments.php' => 1, 'includes/workspace/assist_upkeep.php' => 1,
	);

	foreach ($doors as $file => $count) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_same($count, preg_match_all('/@unlink\(FILE_DIRECTORY_PATH[^\n]+\n(?:\s*\}\n)?\s*pg_image_derivative_forget\(/', $source), $file);
	}
}
