<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in a Word paragraph's text formatting
 * (includes/fn/office_docx_format.php): a colour value checked to its
 * very end, and the justified alignments Word has beside both read as
 * justified.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function office_docx_format_hunt_test_w()
{
	return 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
}

// One paragraph parsed inside a document element; $props is its pPr.
function office_docx_format_hunt_test_paragraph($inner, $props = '')
{
	$document = new DOMDocument('1.0', 'UTF-8');
	$document->loadXML('<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="' . office_docx_format_hunt_test_w() . '"><w:body><w:p>'
		. $props . $inner . '</w:p></w:body></w:document>', LIBXML_NONET);

	return $document->getElementsByTagNameNS(office_docx_format_hunt_test_w(), 'p')->item(0);
}

function test_office_docx_format_hunt_colour_end()
{
	$one = function ($colour) {
		return pg_office_docx_format_request(array(array('start' => 0, 'end' => 2, 'set' => array('color' => $colour))));
	};

	// A "$" alone lets a line end after the six digits through, and the
	// line end was written into w:color's value.
	pg_assert_same(null, $one("FF0000\n"), 'a colour followed by a line end');
	pg_assert_same(array(array(0, 2, array('color' => 'FF0000'))), $one('ff0000'), 'a colour');

	$paragraph = office_docx_format_hunt_test_paragraph('<w:r><w:rPr><w:color w:val="FF0000&#10;"/></w:rPr><w:t>ab</w:t></w:r>');
	pg_assert_same(array(), pg_office_docx_run_look($paragraph->firstChild), 'a colour in the file followed by a line end is not read');
	pg_assert_same('', pg_office_docx_look_style(array('c' => "FF0000\n")), 'nor drawn');
}

function test_office_docx_format_hunt_justified_kinds()
{
	foreach (array('distribute', 'thaiDistribute', 'lowKashida', 'mediumKashida', 'highKashida') as $kind) {
		$paragraph = office_docx_format_hunt_test_paragraph('<w:r><w:t>ab</w:t></w:r>', '<w:pPr><w:jc w:val="' . $kind . '"/></w:pPr>');

		pg_assert_same('justify', pg_office_docx_paragraph_align($paragraph), $kind . ' is read as justified');
		pg_assert_same('justify', pg_office_docx_paragraph_props($paragraph)['align'], $kind . ' is drawn justified');
		pg_assert_true(pg_office_docx_paragraph_align_set($paragraph, 'start'), $kind . ' can be set to the start');
		pg_assert_same('start', pg_office_docx_paragraph_align($paragraph), $kind . ' is at the start afterwards');

		$paragraph = office_docx_format_hunt_test_paragraph('<w:r><w:t>ab</w:t></w:r>', '<w:pPr><w:jc w:val="' . $kind . '"/></w:pPr>');
		pg_assert_true(!pg_office_docx_paragraph_align_set($paragraph, 'justify'), $kind . ' is kept when justified is asked for');
	}
}
