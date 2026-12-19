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

function test_office_pptx_write_hunt_letter_spacing_in_range()
{
	// spc is ST_TextPoint, -400000 to 400000 hundredths of a point; the
	// canvas allows letter spacing from -1 to 2 times a size of up to
	// 4000 px (sz 300000).
	foreach (array(array(4000, 2), array(4000, -1), array(3000, 1.5)) as $case) {
		$boxes = pg_pptx_write_boxes_clean(office_pptx_write_hunt_test_text($case[0], $case[1]), 8000, 8000);
		$xml = pg_pptx_write_boxes_xml($boxes, PG_PPTX_WRITE_EMU_PX, 1);

		preg_match_all('/ spc="(-?\d+)"/', $xml['tree'], $found);
		pg_assert_true(count($found[1]) > 0, 'the spacing is written');

		foreach ($found[1] as $spc) {
			pg_assert_true(abs((int) $spc) <= 400000, 'letter spacing ' . $case[1] . ' at ' . $case[0] . ' px stays in ST_TextPoint (' . $spc . ')');
		}
	}

	$xml = pg_pptx_write_boxes_xml(pg_pptx_write_boxes_clean(office_pptx_write_hunt_test_text(40, 0.1), 1920, 1080), PG_PPTX_WRITE_EMU_PX, 1);
	pg_assert_true(strpos($xml['tree'], ' spc="300"') !== false, 'an ordinary spacing is unchanged (0.1 x 30 pt)');
}

function test_office_pptx_write_hunt_outline_width_in_range()
{
	// a:ln w is ST_LineWidth, at most 20116800 EMU (1584 pt); the canvas
	// takes an outline up to ten times the board's long side.
	$boxes = pg_pptx_write_boxes_clean(array('background' => '#ffffff', 'items' => array(
		array('kind' => 'rect', 'x' => 0, 'y' => 0, 'w' => 4000, 'h' => 4000, 'fill' => '', 'line' => '#000000', 'lineWidth' => 3000),
		array('kind' => 'ellipse', 'x' => 0, 'y' => 0, 'w' => 400, 'h' => 400, 'fill' => '#ff0000', 'line' => '#000000', 'lineWidth' => 4),
	)), 8000, 8000);
	$xml = pg_pptx_write_boxes_xml($boxes, PG_PPTX_WRITE_EMU_PX, 1);

	preg_match_all('/<a:ln w="(\d+)"/', $xml['tree'], $found);
	pg_assert_same(2, count($found[1]), 'both outlines are written');
	pg_assert_true((int) $found[1][0] <= 20116800, 'a very wide outline stays in ST_LineWidth (' . $found[1][0] . ')');
	pg_assert_same('38100', $found[1][1], 'an ordinary outline is unchanged (4 px)');
}
