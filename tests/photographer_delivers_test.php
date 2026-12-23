<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A whole shoot delivered through the site: the small pictures of a classic
 * photo gallery page, a photo uploaded in the File Manager that visitors
 * will not see whole (HEIC, cut short), and an upload notice that names
 * every renamed file yet stays inside the window.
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

// A JPEG as a camera writes it: an APP1 block holding a small picture that
// ends in its own end mark, then the scan and, unless cut, the end mark.
function photographer_jpeg($scan, $end)
{
	$thumbnail = "\xFF\xD8\xFF\xDA\x00\x02tiny\xFF\xD9";

	return "\xFF\xD8\xFF\xE1" . pack('n', strlen($thumbnail) + 2) . $thumbnail
		. "\xFF\xDA\x00\x04ab" . $scan . $end;
}

function photographer_warning_of($bytes)
{
	$path = tempnam(sys_get_temp_dir(), 'pg_shoot_');
	file_put_contents($path, $bytes);
	$warning = pg_explorer_upload_picture_warning($path);
	unlink($path);

	return $warning;
}

function test_photographer_upload_says_a_photo_is_cut_short()
{
	$scan = str_repeat("data\xFF\x00", 20);

	pg_assert_same('', photographer_warning_of(photographer_jpeg($scan, "\xFF\xD9")), 'a whole photo');
	pg_assert_same('', photographer_warning_of(photographer_jpeg($scan, "\xFF\xD9") . 'a phone writes more here'), 'bytes after the end');
	pg_assert_contains('end of this photo is missing', photographer_warning_of(photographer_jpeg($scan, '')), 'cut in the scan');
	pg_assert_contains('end of this photo is missing', photographer_warning_of(substr(photographer_jpeg($scan, ''), 0, 12)), 'cut before the scan');
	// The end mark may stand across two reads of the file.
	foreach (array(65520, 65521, 65522, 65523, 65524) as $length) {
		pg_assert_same('', photographer_warning_of(photographer_jpeg(str_repeat('x', $length), "\xFF\xD9")), 'a scan of ' . $length);
	}
	pg_assert_same('', photographer_warning_of("\x89PNG\r\n\x1a\n"), 'no JPEG');
	pg_assert_same('', photographer_warning_of(''), 'an empty file');
}

function test_photographer_upload_says_a_photo_is_heic()
{
	pg_assert_contains('HEIC', photographer_warning_of(pack('N', 24) . 'ftypheic' . "\0\0\0\0" . 'mif1heic'));

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_upload.php');
	$asked = strpos($source, '$picture_warning = pg_explorer_upload_picture_warning($file_path);');
	pg_assert_true($asked !== false, 'the upload asks');
	pg_assert_true($asked < strpos($source, 'pg_image_upload_cap_apply($file_path'), 'before the engine writes the photo again, whole');
	pg_assert_contains("\$answer['warning'] = \$codec_warning . \$picture_warning;", $source, 'and answers it');
}

// Both layouts hand the browser the small copies; a small picture's width is
// a whole number, or its sizes would say the width of the file.
function test_photographer_classic_gallery_sends_small_pictures()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_photo_gallery.php');

	pg_assert_same(2, substr_count($source, 'pg_img_responsive_html('), 'the system and the custom layout');
	pg_assert_same(2, substr_count($source, "' width=\"' . (int) \$thumbnail_dimensions['width'] . '\"'"), 'an album and a photo');
	pg_assert_contains('<img id="photo_\' . $photo[\'id\'] . \'" class="image" loading="lazy"', $source, 'a photo is asked for when it is near');
}

function test_photographer_long_notice_stays_in_the_window()
{
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');
	pg_assert_true((bool) preg_match('/\.pg-toast-text \{[^}]*max-height: [^;}]*dvh[^;}]*;[^}]*overflow-y: auto;/', $css));
}
