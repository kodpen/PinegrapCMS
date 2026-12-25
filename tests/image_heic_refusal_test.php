<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A HEIC photo at the doors that take pictures alone (includes/fn/image.php):
 * told from its bytes, refused with what to do, the rest of the batch kept.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/** The first box of a file: its main brand, then the ones it goes with. */
function image_heic_head($brand, $compatible)
{
	return pack('N', 16 + strlen($compatible)) . 'ftyp' . $brand . "\0\0\0\0" . $compatible . str_repeat("\0", 32);
}

function test_image_heic_is_read_from_the_bytes()
{
	pg_assert_true(pg_image_bytes_heic(image_heic_head('heic', 'mif1heic')), 'an iPhone photo');
	pg_assert_true(pg_image_bytes_heic(image_heic_head('mif1', 'mif1heic')), 'a HEIF of another phone');
	pg_assert_false(pg_image_bytes_heic(image_heic_head('avif', 'avifmif1miaf')), 'an AVIF picture');
	pg_assert_false(pg_image_bytes_heic(image_heic_head('mif1', 'mif1avif')), 'an AVIF picture named mif1 first');
	pg_assert_false(pg_image_bytes_heic(image_heic_head('isom', 'isommp42')), 'a video');
	pg_assert_false(pg_image_bytes_heic("\xFF\xD8\xFF\xE0" . str_repeat('x', 40)), 'a JPEG');
	pg_assert_false(pg_image_bytes_heic(''), 'an empty file');
	pg_assert_false(pg_image_bytes_heic(pack('N', 4000000000) . 'ftyp'), 'a file cut short');
}

function test_image_heic_split_keeps_the_rest_of_the_batch()
{
	$heic = tempnam(sys_get_temp_dir(), 'pg_heic_');
	$other = tempnam(sys_get_temp_dir(), 'pg_heic_');
	file_put_contents($heic, image_heic_head('heic', 'mif1heic'));
	file_put_contents($other, "\xFF\xD8\xFF\xE0" . str_repeat('x', 40));

	$sent = pg_image_heic_split(array(
		'name'     => array('image.jpg', 'IMG_0002.HEIC', 'broken.jpg'),
		'type'     => array('image/jpeg', '', ''),
		'tmp_name' => array($heic, $other, ''),
		'error'    => array(0, 0, 1),
		'size'     => array(60, 44, 0)));

	pg_assert_same(array(1 => 'IMG_0002.HEIC', 2 => 'broken.jpg'), $sent['files']['name'], 'the name does not decide');
	pg_assert_same(array(1 => 0, 2 => 1), $sent['files']['error'], 'every list loses the same file');
	pg_assert_same(1, count($sent['failed']));
	pg_assert_same('image.jpg', $sent['failed'][0]['name']);
	pg_assert_contains('image.jpg', $sent['failed'][0]['message'], 'the refusal names the file');
	pg_assert_true($sent['failed'][0]['final'], 'sending it again cannot help');

	unlink($heic);
	unlink($other);
}

function test_image_heic_is_refused_at_the_picture_doors()
{
	$root = PG_FUNCTIONS_DIR;
	$code = _pg_wysiwyg_file_properties(true, '/p', 't', 7);

	pg_assert_contains('filebrowserImageUploadUrl: "/p/editor_add_file.php?token=t&folder_id=7&picture=1"', str_replace('/p//', '/p/', $code), 'the Image dialog says it takes a picture');
	pg_assert_same(1, substr_count($code, 'picture=1'), 'the Link dialog takes any file');

	$editor = (string) file_get_contents($root . '/editor_add_file.php');
	pg_assert_true(strpos($editor, 'pg_image_file_heic(') < strpos($editor, 'pg_photo_copy_new('), 'refused before the copy');
	pg_assert_contains('pg_image_heic_split($_FILES[\'file\'])', (string) file_get_contents($root . '/includes/panel/content.php'), 'product pictures');
	pg_assert_contains('pg_image_file_heic(', (string) file_get_contents($root . '/includes/fn/picker.php'), 'the file picker');
	pg_assert_contains('pg_image_file_heic(', (string) file_get_contents($root . '/includes/fn/launch_summary.php'), 'a customer\'s answer');
	pg_assert_true((bool) preg_match("/UPLOAD_TYPES = \[[^\]]*'heic', 'heif'/", (string) file_get_contents($root . '/assets/js/product_builder.js')), 'the tile asks the server, which says why');
}

function test_image_heic_reason_is_said_whole_under_the_tiles()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/product_builder.js');
	pg_assert_contains("label('pics_none_uploaded'), failWhy())", $source, 'none went up');
	pg_assert_contains('rest.push(failWhy());', $source, 'some went up');
	pg_assert_contains('failure.final) ? null : item.file', $source, 'no Try again for it');
}
