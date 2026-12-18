<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in a picture put into a Word document
 * (includes/fn/office_docx_picture.php): a picture taller than the page's
 * text is made as tall as the text, and a JPEG turned by its EXIF
 * orientation (a phone photo) is drawn the way it is shown, turned in the
 * drawing with its pixels left as they are.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/office_docx_picture_test.php');

// The 4 by 3 test JPEG with an Exif block giving the orientation.
function office_docx_picture_hunt_test_jpeg($orientation)
{
	$tiff = "MM\x00\x2A\x00\x00\x00\x08" . pack('n', 1) . pack('nnN', 0x0112, 3, 1) . pack('n', $orientation) . "\x00\x00" . "\x00\x00\x00\x00";
	$app1 = "Exif\x00\x00" . $tiff;
	$jpeg = office_docx_picture_test_jpeg();

	return "\xFF\xD8" . "\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . substr($jpeg, 2);
}

function office_docx_picture_hunt_test_save($body, $bytes, $extra = array())
{
	list($path) = office_docx_picture_test_file($body, '', '', $extra);
	$read = pg_office_read($path, 'hunt.docx', true);
	$saved = pg_office_docx_save($path, array(array('after' => 0, 'picture' => array('data' => base64_encode($bytes)))), $read['version'], sys_get_temp_dir());
	$xml = office_docx_picture_test_part($path, 'word/document.xml');
	$settings = isset($extra['word/settings.xml']) ? office_docx_picture_test_part($path, 'word/settings.xml') : '';
	office_docx_picture_test_done($path);

	return array($saved, $xml, $settings);
}

function test_office_docx_picture_hunt_tall_extent()
{
	// A phone screenshot on A4 with 1-inch margins: as wide as the text it
	// would be 13.6 inches tall on a page of 9.7 inches of text.
	pg_assert_same(array(4095615, 8863330), pg_office_docx_picture_extent(1170, 2532, 9026, 13958), 'a tall picture as tall as the text, keeping its shape');
	pg_assert_same(array(5731510, 2865755), pg_office_docx_picture_extent(2000, 1000, 9026, 13958), 'a wide one still as wide as the text');
	pg_assert_same(array(300 * 9525, 200 * 9525), pg_office_docx_picture_extent(300, 200, 9026, 13958), 'a small one at its own size');
}

function test_office_docx_picture_hunt_text_height()
{
	$w = office_docx_picture_test_w();
	$document = new DOMDocument();
	$document->loadXML('<w:document xmlns:w="' . $w . '"><w:body>'
		. '<w:p><w:pPr><w:sectPr><w:pgSz w:w="16838" w:h="11906" w:orient="landscape"/><w:pgMar w:top="720" w:right="720" w:bottom="-1080" w:left="720"/></w:sectPr></w:pPr></w:p>'
		. '<w:tbl><w:tr><w:tc><w:p/></w:tc></w:tr></w:tbl>'
		. '<w:p/><w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1440" w:right="1440" w:bottom="1440" w:left="1440"/></w:sectPr></w:body></w:document>');
	$paragraphs = iterator_to_array($document->getElementsByTagNameNS($w, 'p'));

	pg_assert_same(10106, pg_office_docx_picture_text_height($paragraphs[0]), 'a landscape section, a negative margin counted by its size');
	pg_assert_same(13958, pg_office_docx_picture_text_height($paragraphs[1]), 'a cell: the page\'s text');
	pg_assert_same(13958, pg_office_docx_picture_text_height($paragraphs[2]), 'the body\'s own section');

	$document->loadXML('<w:document xmlns:w="' . $w . '"><w:body><w:p/></w:body></w:document>');
	pg_assert_same(13958, pg_office_docx_picture_text_height($document->getElementsByTagNameNS($w, 'p')->item(0)), 'no section: A4 less 1-inch margins');
}

function test_office_docx_picture_hunt_tall_saved()
{
	if (!pg_office_ready()) {
		pg_assert_true(true, 'no zip extension here: the save is not run');
		return;
	}

	list($saved, $xml) = office_docx_picture_hunt_test_save(array('<w:p><w:r><w:t>Ekran</w:t></w:r></w:p>'), office_docx_picture_test_png(1170, 2532));

	pg_assert_true($saved['ok'], 'saved: ' . $saved['error']);
	pg_assert_contains('<wp:extent cx="4095615" cy="8863330"/>', $xml, 'the screenshot fits the page');
}

function test_office_docx_picture_hunt_orientation_read()
{
	pg_assert_same(6, pg_office_docx_picture_request(array('data' => base64_encode(office_docx_picture_hunt_test_jpeg(6))))['turn'], 'a phone photo turned a quarter right');
	pg_assert_same(1, pg_office_docx_picture_request(array('data' => base64_encode(office_docx_picture_test_jpeg())))['turn'], 'a JPEG with no Exif block');
	pg_assert_same(1, pg_office_docx_picture_request(array('data' => base64_encode(office_docx_picture_test_png(2, 2))))['turn'], 'a PNG');
}

function test_office_docx_picture_hunt_orientation_saved()
{
	if (!pg_office_ready()) {
		pg_assert_true(true, 'no zip extension here: the save is not run');
		return;
	}

	$body = array('<w:p><w:r><w:t>Fotoğraf</w:t></w:r></w:p>');

	// Stored 4 by 3, shown 3 by 4: the frame keeps the stored size, the
	// turn gives the line the shown one, with no effect extent.
	list($saved, $xml) = office_docx_picture_hunt_test_save($body, office_docx_picture_hunt_test_jpeg(6));
	pg_assert_true($saved['ok'], 'saved: ' . $saved['error']);
	pg_assert_contains('<wp:extent cx="38100" cy="28575"/><wp:effectExtent l="0" t="0" r="0" b="0"/>', $xml, 'the stored size, nothing added for the turn');
	pg_assert_contains('<a:xfrm rot="5400000"><a:off x="0" y="0"/><a:ext cx="38100" cy="28575"/></a:xfrm>', $xml, 'turned a quarter right');

	list($saved, $xml) = office_docx_picture_hunt_test_save($body, office_docx_picture_hunt_test_jpeg(3));
	pg_assert_contains('<wp:extent cx="38100" cy="28575"/><wp:effectExtent l="0" t="0" r="0" b="0"/>', $xml, 'upside down: the same frame');
	pg_assert_contains('<a:xfrm rot="10800000">', $xml, 'turned half round');

	list($saved, $xml) = office_docx_picture_hunt_test_save($body, office_docx_picture_hunt_test_jpeg(8));
	pg_assert_contains('<a:xfrm rot="16200000">', $xml, 'turned a quarter left');

	list($saved, $xml) = office_docx_picture_hunt_test_save($body, office_docx_picture_hunt_test_jpeg(2));
	pg_assert_contains('<a:xfrm flipH="1">', $xml, 'mirrored');

	list($saved, $xml) = office_docx_picture_hunt_test_save($body, office_docx_picture_hunt_test_jpeg(7));
	pg_assert_contains('<a:xfrm rot="5400000" flipH="1">', $xml, 'mirrored and turned');

	list($saved, $xml) = office_docx_picture_hunt_test_save($body, office_docx_picture_test_jpeg());
	pg_assert_contains('<a:xfrm><a:off', $xml, 'an upright photo not turned');
}

// A Word 2010 or later document (compatibility mode 14 or 15) reads the
// effect extent on top of the turned frame: a quarter-turned photo must
// add none, or its line is made taller than the page and it is lost.
function test_office_docx_picture_hunt_orientation_word2010()
{
	if (!pg_office_ready()) {
		pg_assert_true(true, 'no zip extension here: the save is not run');
		return;
	}

	$body = array('<w:p><w:r><w:t>Fotoğraf</w:t></w:r></w:p>');
	$rot = array(5 => '16200000', 6 => '5400000', 7 => '5400000', 8 => '16200000');

	foreach (array(14, 15) as $mode) {
		$extra = array('word/settings.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
			. '<w:settings xmlns:w="' . office_docx_picture_test_w() . '"><w:compat><w:compatSetting w:name="compatibilityMode" w:uri="http://schemas.microsoft.com/office/word" w:val="' . $mode . '"/></w:compat></w:settings>');

		foreach ($rot as $turn => $angle) {
			list($saved, $xml, $settings) = office_docx_picture_hunt_test_save($body, office_docx_picture_hunt_test_jpeg($turn), $extra);
			pg_assert_true($saved['ok'], 'saved: ' . $saved['error']);
			pg_assert_contains('<wp:extent cx="38100" cy="28575"/><wp:effectExtent l="0" t="0" r="0" b="0"/>', $xml, 'mode ' . $mode . ', orientation ' . $turn . ': the stored size, no effect extent');
			pg_assert_contains('<a:xfrm rot="' . $angle . '"', $xml, 'mode ' . $mode . ', orientation ' . $turn . ': turned');
			pg_assert_contains('<a:ext cx="38100" cy="28575"/>', $xml, 'mode ' . $mode . ', orientation ' . $turn . ': the drawing at its stored size');
			pg_assert_contains('w:val="' . $mode . '"', $settings, 'the compatibility mode kept');
		}
	}
}
