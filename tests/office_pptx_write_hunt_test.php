<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in the presentation writer
 * (includes/fn/office_pptx_write.php): values PowerPoint's schema
 * (ECMA-376) refuses, written for boards and layers the canvas allows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/office_pptx_write.php');

// A small JPEG on the disk; '' without GD.
function office_pptx_write_hunt_test_jpeg($width, $height)
{
	if (!function_exists('imagecreatetruecolor') || !function_exists('imagejpeg')) {
		return '';
	}

	$image = imagecreatetruecolor($width, $height);
	imagefill($image, 0, 0, imagecolorallocate($image, 200, 40, 80));
	$path = tempnam(sys_get_temp_dir(), 'pg_pptx_hunt_test_');
	imagejpeg($image, $path, 90);

	return $path;
}

// One plain text box on a white board.
function office_pptx_write_hunt_test_text($size, $spacing)
{
	return array('background' => '#ffffff', 'items' => array(array('kind' => 'text', 'x' => 0, 'y' => 0, 'w' => 100, 'h' => 50,
		'text' => 'Wide', 'font' => 'Arial', 'size' => $size, 'align' => 'left', 'spacing' => $spacing, 'color' => '#000000')));
}

function test_office_pptx_write_hunt_size_long_thin_board()
{
	// The canvas takes a board of 16 to 8000 px a side; a slide's side is
	// 914400 to 51206400 EMU (ST_SlideSizeCoordinate) whatever its shape.
	foreach (array(array(8000, 16), array(16, 8000), array(4000, 16), array(3000, 50)) as $board) {
		$size = pg_pptx_write_size($board[0], $board[1]);

		foreach (array('cx', 'cy') as $side) {
			pg_assert_true(($size[$side] >= PG_PPTX_WRITE_SIDE_MIN) && ($size[$side] <= PG_PPTX_WRITE_SIDE_MAX),
				$side . ' of a ' . $board[0] . ' x ' . $board[1] . ' board lies in PowerPoint\'s range (' . $size[$side] . ')');
		}
	}

	pg_assert_same(array('cx' => 18288000, 'cy' => 10287000), pg_pptx_write_size(1920, 1080), '16:9 keeps its size');
}

function test_office_pptx_write_hunt_long_thin_board_boxes_stay_picture()
{
	$jpeg = office_pptx_write_hunt_test_jpeg(4000, 16);

	if (($jpeg === '') || !class_exists('ZipArchive')) {
		pg_assert_true(true, 'GD or ZipArchive missing: skipped');
		return;
	}

	$boxes = pg_pptx_write_boxes_clean(office_pptx_write_hunt_test_text(10, 0), 4000, 16);
	$path = tempnam(sys_get_temp_dir(), 'pg_pptx_hunt_out_');
	$written = pg_pptx_write_slides($path, 4000, 16, array(array('name' => 'Strip', 'jpeg' => $jpeg, 'boxes' => $boxes)), 'Strip');
	$zip = new ZipArchive();
	$zip->open($path);
	$slide = (string) $zip->getFromName('ppt/slides/slide1.xml');
	$picture = $zip->locateName('ppt/media/image1.jpeg');
	$zip->close();
	@unlink($path);
	@unlink($jpeg);

	pg_assert_true($written, 'written');
	pg_assert_true($picture !== false, 'a slide whose shape could not be kept is its picture, stretched to it');
	pg_assert_true(strpos($slide, 'txBox="1"') === false, 'no text box placed at the wrong height');
}
