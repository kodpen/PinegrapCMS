<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the presentation writer (includes/fn/office_pptx_write.php):
 * the slide's size from the picture's, and a written file read back by the
 * house's .pptx readers: slide count, size, order, names and the picture
 * filling each slide; a plain scene's boxes checked, written as
 * PowerPoint's own and read back to the same layers.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/office_pptx_canvas.php');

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

// A small PNG of one colour, on the disk; '' without GD.
function office_pptx_write_test_png($width, $height)
{
	if (!function_exists('imagecreatetruecolor') || !function_exists('imagepng')) {
		return '';
	}

	$image = imagecreatetruecolor($width, $height);
	imagefill($image, 0, 0, imagecolorallocate($image, 20, 160, 90));
	$path = tempnam(sys_get_temp_dir(), 'pg_pptx_write_test_');
	imagepng($image, $path);

	return $path;
}

// A plain scene's boxes as the editor sends them: a rounded rectangle, a
// text of three lines, a picture and an outlined ellipse.
function office_pptx_write_test_boxes()
{
	return array('background' => '#112233', 'items' => array(
		array('kind' => 'rect', 'x' => 0, 'y' => 0, 'w' => 200, 'h' => 100, 'opacity' => 1, 'fill' => '#FF0000', 'fillAlpha' => 1, 'line' => '', 'lineWidth' => 0, 'radius' => 20),
		array('kind' => 'text', 'x' => 100, 'y' => 200, 'w' => 600, 'h' => 180, 'opacity' => 0.5, 'text' => "Hello & <you>\n\nWorld", 'font' => 'Roboto',
			'size' => 48, 'bold' => true, 'italic' => false, 'align' => 'center', 'lineHeight' => 1.25, 'spacing' => 0.05, 'color' => '#ffffff'),
		array('kind' => 'picture', 'x' => 960, 'y' => 540, 'w' => 400, 'h' => 200, 'opacity' => 0.8, 'data' => 'data:image/png;base64,AAAA'),
		array('kind' => 'ellipse', 'x' => 1500, 'y' => 100, 'w' => 200, 'h' => 200, 'opacity' => 1, 'fill' => '', 'line' => '#00ff00', 'lineWidth' => 4),
	));
}

function test_office_pptx_write_boxes_clean()
{
	$clean = pg_pptx_write_boxes_clean(office_pptx_write_test_boxes(), 1920, 1080);

	pg_assert_true(is_array($clean), 'a plain scene is taken');
	pg_assert_same('#112233', $clean['background'], 'its background');
	pg_assert_same(array('rect', 'text', 'picture', 'ellipse'), array_column($clean['items'], 'kind'), 'its boxes in layer order');
	pg_assert_same('#ff0000', $clean['items'][0]['fill'], 'colours in lower case');
	pg_assert_same(1.0, $clean['items'][3]['fillAlpha'], 'a missing field takes its default');
	pg_assert_same('Roboto', pg_pptx_write_boxes_clean(array('background' => '#ffffff', 'items' => array(array('kind' => 'text', 'x' => 0, 'y' => 0, 'w' => 9, 'h' => 9,
		'text' => 'a', 'font' => 'Rob<o>to"', 'size' => 9, 'align' => 'left', 'color' => '#000000'))), 9, 9)['items'][0]['font'], 'a family name keeps letters, digits and spaces');

	$refused = array(
		'a star' => array('kind' => 'star'),
		'no size' => array('w' => 0),
		'a colour name' => array('fill' => 'red'),
		'an opacity past one' => array('opacity' => 2),
		'a picture that is no PNG or JPEG' => array('data' => 'data:image/svg+xml;base64,AAAA'),
		'a text with no font' => array('font' => '<>'),
		'a place far off the board' => array('x' => 1e9),
		'a number that is no number' => array('y' => 'NaN'),
	);
	$targets = array('a star' => 0, 'no size' => 0, 'a colour name' => 0, 'an opacity past one' => 1, 'a picture that is no PNG or JPEG' => 2,
		'a text with no font' => 1, 'a place far off the board' => 3, 'a number that is no number' => 3);

	foreach ($refused as $why => $change) {
		$boxes = office_pptx_write_test_boxes();
		$boxes['items'][$targets[$why]] = $change + $boxes['items'][$targets[$why]];
		pg_assert_false(pg_pptx_write_boxes_clean($boxes, 1920, 1080), 'the whole scene refused: ' . $why);
	}

	pg_assert_false(pg_pptx_write_boxes_clean(array('background' => 'none', 'items' => office_pptx_write_test_boxes()['items']), 1920, 1080), 'a background that is no colour');
	pg_assert_false(pg_pptx_write_boxes_clean(array('background' => '#ffffff', 'items' => array()), 1920, 1080), 'no box');
	pg_assert_false(pg_pptx_write_boxes_clean(array('background' => '#ffffff', 'items' => array_fill(0, PG_PPTX_WRITE_MAX_BOXES + 1, office_pptx_write_test_boxes()['items'][0])), 1920, 1080), 'too many boxes');
	pg_assert_true(is_array(pg_pptx_write_boxes_clean(json_decode(json_encode(office_pptx_write_test_boxes())), 1920, 1080)), 'the object decode alike');
}

// The round trip: a plain scene written as boxes reads back through the
// house reader as the same layers; a scene beside it stays its picture.
function test_office_pptx_write_boxes_read_back()
{
	$png = office_pptx_write_test_png(40, 20);
	$jpeg = office_pptx_write_test_jpeg(192, 108, 200);

	if (($png === '') || ($jpeg === '')) {
		pg_assert_true(true, 'no GD: nothing to draw');
		return;
	}

	$boxes = pg_pptx_write_boxes_clean(office_pptx_write_test_boxes(), 1920, 1080);
	$boxes['items'][2] += array('file' => $png, 'ext' => 'png');
	$path = tempnam(sys_get_temp_dir(), 'pg_pptx_write_test_');
	@unlink($path);
	$path .= '.pptx';

	pg_assert_true(pg_pptx_write_slides($path, 1920, 1080, array(array('name' => 'Plain', 'jpeg' => $jpeg, 'boxes' => $boxes), array('name' => 'Rich', 'jpeg' => $jpeg)), 'Deck'), 'written');

	$read = pg_pptx_design_read($path);

	pg_assert_true($read['ok'], 'read by the design reader');
	pg_assert_same(2, count($read['slides']), 'two slides');

	$slide = $read['slides'][0];
	$elements = $slide['elements'];

	pg_assert_same(array('type' => 'color', 'color' => '#112233', 'opacity' => 1.0), $slide['background'], 'the board\'s background');
	pg_assert_same(array('shape', 'text', 'picture', 'shape'), array_column($elements, 'type'), 'the boxes in layer order');
	pg_assert_same(array(), $slide['left'], 'nothing left out');
	pg_assert_same(array('roundRect', array('adj' => 20000)), array($elements[0]['geometry'], $elements[0]['adjust']), 'a rounded rectangle');
	pg_assert_same(array('color' => '#ff0000', 'opacity' => 1.0), $elements[0]['fill'], 'its fill');
	pg_assert_same(array("Hello & <you>", '', 'World'), array_column($elements[1]['paragraphs'], 'text'), 'a paragraph a line, an empty one kept');
	pg_assert_same(array('ctr', 'ctr', 'ctr'), array_column($elements[1]['paragraphs'], 'align'), 'centred');
	pg_assert_same(array('font' => 'Roboto', 'size' => 3600, 'bold' => true, 'italic' => false, 'underline' => false,
		'color' => array('color' => '#ffffff', 'opacity' => 0.5), 'spacing' => 180), $elements[1]['style'], 'the family by name, 48 px as 36 pt, bold, the colour and its opacity');
	pg_assert_same(array(false, 'none', 't'), array($elements[1]['wrap'], $elements[1]['autofit'], $elements[1]['anchor']), 'no wrap, no autofit, from the top');
	pg_assert_same(array('ppt/media/slide1-1.png', 'png', 0.8), array($elements[2]['part'], $elements[2]['ext'], $elements[2]['opacity']), 'the picture as a picture');
	pg_assert_same(array(9144000, 5143500, 3810000, 1905000), array($elements[2]['x'], $elements[2]['y'], $elements[2]['w'], $elements[2]['h']), 'in its place');
	pg_assert_same(array('ellipse', null), array($elements[3]['geometry'], $elements[3]['fill']), 'an ellipse with no fill');
	pg_assert_same(array('#00ff00', 38100), array($elements[3]['stroke']['color'], $elements[3]['stroke']['width']), 'its outline');

	// Read on into canvas layers: the same layers the editor wrote.
	$layers = pg_pptx_canvas_slide($read, $slide, array('fonts' => array('Roboto')))['doc']['layers'];
	$text = $layers[1];

	pg_assert_same(array('rect', 'text', 'image', 'ellipse'), array_column($layers, 'type'), 'the same layer types');
	pg_assert_same(array(0.0, 0.0, 200.0, 100.0, 20.0, '#ff0000', 'solid'), array($layers[0]['x'], $layers[0]['y'], $layers[0]['w'], $layers[0]['h'], $layers[0]['radius'], $layers[0]['color'], $layers[0]['fill']), 'the rectangle');
	pg_assert_same(array("Hello & <you>\n\nWorld", 'g:Roboto', 48.0, 700, false, 'center', 1.25, 0.05, '#ffffff', 0.5),
		array($text['text'], $text['font'], $text['size'], $text['weight'], $text['italic'], $text['align'], $text['lineHeight'], $text['spacing'], $text['color'], $text['opacity']), 'the text');
	pg_assert_same(array(100.0, 200.0, 600.0, 180.0), array($text['x'], $text['y'], $text['w'], $text['h']), 'in its box');
	pg_assert_same(array(960.0, 540.0, 400.0, 200.0, 0.8), array($layers[2]['x'], $layers[2]['y'], $layers[2]['w'], $layers[2]['h'], $layers[2]['opacity']), 'the picture');
	pg_assert_same(array('none', 4.0, '#00ff00'), array($layers[3]['fill'], $layers[3]['stroke'], $layers[3]['color']), 'the ellipse\'s outline');

	$rich = $read['slides'][1]['elements'];

	pg_assert_same(1, count($rich), 'the other scene is one element');
	pg_assert_same(array('picture', 'ppt/media/image2.jpeg', 18288000), array($rich[0]['type'], $rich[0]['part'], (int) $rich[0]['w']), 'its picture filling the slide');

	@unlink($path);
	@unlink($png);
	@unlink($jpeg);
}
