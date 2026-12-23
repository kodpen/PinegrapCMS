<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A phone photo (a JPEG whose EXIF tag says how to turn it) where the reader
 * does not know the tag: the logo of an ERP document's PDF, a note's Word
 * file, the share card's logo box, the classic Search Results page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/share_card.php');

/**
 * A 40 x 20 JPEG, its left half red and its right half blue, with the given
 * EXIF orientation. '' without GD.
 */
function photo_upright_picture($orientation)
{
	if (!function_exists('imagejpeg')) {
		return '';
	}

	$image = imagecreatetruecolor(40, 20);
	imagefilledrectangle($image, 0, 0, 19, 19, imagecolorallocate($image, 255, 0, 0));
	imagefilledrectangle($image, 20, 0, 39, 19, imagecolorallocate($image, 0, 0, 255));
	ob_start();
	imagejpeg($image, null, 95);
	$bytes = (string) ob_get_clean();
	pg_image_destroy($image);

	// One IFD of one entry: tag 0x0112, a short, once.
	$exif = "Exif\0\0" . 'MM' . pack('nNn', 42, 8, 1) . pack('nnNnn', 0x0112, 3, 1, $orientation, 0) . pack('N', 0);
	$path = tempnam(sys_get_temp_dir(), 'pg_upright_');
	file_put_contents($path, "\xFF\xD8\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($bytes, 2));

	return $path;
}

function test_photo_upright_bytes_turn_the_pixels()
{
	$path = photo_upright_picture(6);

	if ($path === '') {
		pg_assert_true(true, 'GD is not installed');
		return;
	}

	$bytes = pg_image_upright_bytes($path);
	$size = getimagesizefromstring($bytes);
	pg_assert_same(array(20, 40), array($size[0], $size[1]), 'a quarter turn swaps the sides');

	$image = imagecreatefromstring($bytes);
	$top = imagecolorsforindex($image, imagecolorat($image, 10, 5));
	pg_assert_true(($top['red'] > 200) && ($top['blue'] < 80), 'the stored left side stands on top');
	pg_image_destroy($image);
	unlink($path);

	$straight = photo_upright_picture(1);
	pg_assert_same('', pg_image_upright_bytes($straight), 'an upright picture is used as it is');
	unlink($straight);
	pg_assert_same('', pg_image_upright_bytes('/no/such/file.jpg'));
	pg_assert_contains('pg_image_upright_bytes($path)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/document.php'), 'the ERP document\'s logo');
}

function test_photo_upright_in_a_notes_word_file()
{
	$path = photo_upright_picture(6);

	if (($path === '') || !class_exists('ZipArchive')) {
		pg_assert_true(true, 'GD or zip is not installed');
		return;
	}

	$out = tempnam(sys_get_temp_dir(), 'pg_upright_docx_');
	file_put_contents($out, pg_note_docx_document('T', '[Photo](https://shop.test/photo.jpg)', array('photo.jpg' => $path), 'shop.test/'));
	$zip = new ZipArchive();
	$zip->open($out);
	$xml = (string) $zip->getFromName('word/document.xml');
	$zip->close();
	unlink($out);
	unlink($path);

	pg_assert_contains('<a:xfrm rot="5400000">', $xml, 'the drawing is turned a quarter');
	pg_assert_true((bool) preg_match('/<wp:extent cx="(\d+)" cy="(\d+)"/', $xml, $extent) && ((int) $extent[1] === 2 * (int) $extent[2]), 'and keeps its stored sides');
}

function test_photo_upright_logo_box_on_the_share_card()
{
	$path = photo_upright_picture(6);

	if ($path === '') {
		pg_assert_true(true, 'GD is not installed');
		return;
	}

	$logo = pg_share_card_logo_file(dirname($path), basename($path), array('pictures' => array('jpeg')));
	pg_assert_same(array(20, 40), array($logo['width'], $logo['height']), 'measured as it is drawn');
	pg_assert_true(substr($logo['stamp'], -8) === '|upright', 'a card drawn squashed gets a new address');
	unlink($path);

	$straight = photo_upright_picture(1);
	$logo = pg_share_card_logo_file(dirname($straight), basename($straight), array('pictures' => array('jpeg')));
	pg_assert_same(array(40, 20), array($logo['width'], $logo['height']));
	pg_assert_false(substr($logo['stamp'], -8) === '|upright', 'an upright logo keeps its address');
	unlink($straight);
}

function test_photo_upright_thumbnail_size_on_search_results()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_search_results.php');
	pg_assert_same(2, substr_count($source, 'pg_image_display_size(FILE_DIRECTORY_PATH'), 'both lists of products');
	pg_assert_false(strpos($source, 'getimagesize(') !== false, 'never the stored sides');
}
