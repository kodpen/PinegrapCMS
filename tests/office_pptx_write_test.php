<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the presentation writer (includes/fn/office_pptx_write.php):
 * the slide's size from the picture's, and a written file read back by the
 * house's .pptx readers: slide count, size, order, names and the picture
 * filling each slide.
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

// A small JPEG of one colour, on the disk; '' without GD.
function office_pptx_write_test_jpeg($width, $height, $red)
{
	if (!function_exists('imagecreatetruecolor') || !function_exists('imagejpeg')) {
		return '';
	}

	$image = imagecreatetruecolor($width, $height);
	imagefill($image, 0, 0, imagecolorallocate($image, $red, 40, 80));
	$path = tempnam(sys_get_temp_dir(), 'pg_pptx_write_test_');
	imagejpeg($image, $path, 90);

	return $path;
}

function test_office_pptx_write_size()
{
	pg_assert_same(array('cx' => 18288000, 'cy' => 10287000), pg_pptx_write_size(1920, 1080), 'a pixel is 9525 EMU: 16:9 is 20 by 11.25 inches');
	pg_assert_same(array('cx' => 51206400, 'cy' => 51206400), pg_pptx_write_size(8000, 8000), 'a side past 56 inches is scaled down');
	pg_assert_same(array('cx' => 51206400, 'cy' => 25603200), pg_pptx_write_size(8000, 4000), 'keeping the shape');
	pg_assert_same(array('cx' => 914400, 'cy' => 1828800), pg_pptx_write_size(50, 100), 'a side under an inch is raised');
}

function test_office_pptx_write_size_small_raises_both_within_limits()
{
	$size = pg_pptx_write_size(1, 1);

	pg_assert_same(914400, $size['cx'], 'a pixel square becomes an inch square');
	pg_assert_same(914400, $size['cy'], 'both sides');
}

function test_office_pptx_write_names_escaped()
{
	$parts = pg_pptx_write_parts(pg_pptx_write_size(1920, 1080), array('A & "B" <c>'), 'T');

	pg_assert_true(strpos($parts['ppt/slides/slide1.xml'], 'name="A &amp; &quot;B&quot; &lt;c&gt;"') !== false, 'a name is escaped');

	foreach ($parts as $part => $xml) {
		$dom = new DOMDocument();
		pg_assert_true(@$dom->loadXML($xml), $part . ' is well-formed');
	}
}

function test_office_pptx_write_read_back()
{
	$jpegs = array(
		office_pptx_write_test_jpeg(192, 108, 200),
		office_pptx_write_test_jpeg(192, 108, 100),
		office_pptx_write_test_jpeg(192, 108, 10),
	);

	if ($jpegs[0] === '') {
		pg_assert_true(true, 'no GD: nothing to draw');
		return;
	}

	$path = tempnam(sys_get_temp_dir(), 'pg_pptx_write_test_');
	@unlink($path);
	$path .= '.pptx';
	$slides = array(
		array('name' => 'Opening', 'jpeg' => $jpegs[0]),
		array('name' => 'Şehir', 'jpeg' => $jpegs[1]),
		array('name' => 'Closing', 'jpeg' => $jpegs[2]),
	);

	pg_assert_true(pg_pptx_write_slides($path, 1920, 1080, $slides, 'Untitled presentation'), 'written');

	$read = pg_pptx_design_read($path);

	pg_assert_true($read['ok'], 'read by the design reader');
	pg_assert_same(18288000, $read['width'], 'the slide is the artboard\'s width');
	pg_assert_same(10287000, $read['height'], 'and height');
	pg_assert_same(3, count($read['slides']), 'a slide per scene');
	pg_assert_same(array(1, 2, 3), array_column($read['slides'], 'n'), 'in order');

	foreach ($read['slides'] as $slide) {
		pg_assert_same(1, count($slide['elements']), 'one element on slide ' . $slide['n']);
		pg_assert_same('picture', $slide['elements'][0]['type'], 'a picture');
		pg_assert_same(0, (int) $slide['elements'][0]['x'], 'from the left edge');
		pg_assert_same(18288000, (int) $slide['elements'][0]['w'], 'filling the slide');
	}

	$zip = new ZipArchive();
	pg_assert_true($zip->open($path) === true, 'a zip');

	foreach (array('Opening', 'Şehir', 'Closing') as $index => $name) {
		pg_assert_true(strpos((string) $zip->getFromName('ppt/slides/slide' . ($index + 1) . '.xml'), '<p:cSld name="' . $name . '">') !== false, 'slide ' . ($index + 1) . ' is named ' . $name);
		pg_assert_same((string) file_get_contents($jpegs[$index]), (string) $zip->getFromName('ppt/media/image' . ($index + 1) . '.jpeg'), 'its own picture');
	}

	$zip->close();

	$office = pg_office_read($path, 'Untitled presentation.pptx');

	pg_assert_true($office['ok'], 'previewed as any .pptx');
	pg_assert_same('pptx', $office['kind'], 'as a presentation');

	@unlink($path);

	foreach ($jpegs as $jpeg) {
		@unlink($jpeg);
	}
}

function test_office_pptx_write_refuses_nothing_or_missing()
{
	$path = tempnam(sys_get_temp_dir(), 'pg_pptx_write_test_');

	pg_assert_false(pg_pptx_write_slides($path, 10, 10, array()), 'no slide');
	pg_assert_false(pg_pptx_write_slides($path, 10, 10, array(array('name' => 'x', 'jpeg' => $path . '.missing'))), 'a missing picture');

	@unlink($path);
}
