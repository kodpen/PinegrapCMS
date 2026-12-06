<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for formats written on Word runs that carry Word 2010 text effects
 * (w14 run properties, includes/fn/office_docx_format.php): a property
 * placed before them, as the run properties' order requires.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Formats one paragraph and gives it back as text, without the borrowed
// namespace declarations.
function office_docx_text_effects_test_apply($inner, $format)
{
	$w = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
	$w14 = 'http://schemas.microsoft.com/office/word/2010/wordml';
	$document = new DOMDocument('1.0', 'UTF-8');
	$document->loadXML('<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="' . $w . '" xmlns:w14="' . $w14 . '"><w:body><w:p>'
		. $inner . '</w:p></w:body></w:document>', LIBXML_NONET);
	$paragraph = $document->getElementsByTagNameNS($w, 'p')->item(0);
	$code = pg_office_docx_paragraph_format($paragraph, pg_office_docx_format_request($format));

	if ($code !== '') {
		return $code;
	}

	return str_replace(array(' xmlns:w="' . $w . '"', ' xmlns:w14="' . $w14 . '"'), '', $document->saveXML($paragraph));
}

function test_office_docx_text_effects_order()
{
	pg_assert_same('<w:p><w:r><w:rPr><w:sz w:val="24"/><w:szCs w:val="24"/><w:u w:val="single"/><w14:ligatures w14:val="standardContextual"/></w:rPr><w:t>Metin</w:t></w:r></w:p>',
		office_docx_text_effects_test_apply('<w:r><w:rPr><w:sz w:val="24"/><w:szCs w:val="24"/><w14:ligatures w14:val="standardContextual"/></w:rPr><w:t>Metin</w:t></w:r>',
			array(array('start' => 0, 'end' => 5, 'set' => array('underline' => true)))),
		'underline before the Word 2010 property, not after it');

	pg_assert_same('<w:p><w:r><w:rPr><w:color w:val="C00000"/><w:highlight w:val="yellow"/><w14:shadow w14:blurRad="38100"/></w:rPr><w:t>Gölge</w:t></w:r></w:p>',
		office_docx_text_effects_test_apply('<w:r><w:rPr><w14:shadow w14:blurRad="38100"/></w:rPr><w:t>Gölge</w:t></w:r>',
			array(array('start' => 0, 'end' => 5, 'set' => array('color' => 'C00000', 'highlight' => 'yellow')))),
		'w14:shadow is not w:shadow: colour and highlight go before it');
}

function test_office_docx_text_effects_fill()
{
	$fill = '<w14:textFill><w14:solidFill><w14:schemeClr w14:val="accent1"/></w14:solidFill></w14:textFill>';

	pg_assert_same('<w:p><w:r><w:rPr><w:b/><w:color w:val="C00000"/><w14:textOutline w14:w="9525"/></w:rPr><w:t>Renk</w:t></w:r></w:p>',
		office_docx_text_effects_test_apply('<w:r><w:rPr><w:b/><w:color w:val="4472C4" w:themeColor="accent1"/><w14:textOutline w14:w="9525"/>' . $fill . '</w:rPr><w:t>Renk</w:t></w:r>',
			array(array('start' => 0, 'end' => 4, 'set' => array('color' => 'C00000')))),
		'a colour set: the text fill that Word draws over it goes, the outline stays');

	pg_assert_same('<w:p><w:r><w:t>Renk</w:t></w:r></w:p>',
		office_docx_text_effects_test_apply('<w:r><w:rPr><w:color w:val="4472C4"/>' . $fill . '</w:rPr><w:t>Renk</w:t></w:r>',
			array(array('start' => 0, 'end' => 4, 'set' => array('color' => false)))),
		'the colour taken off: the fill goes with it');

	pg_assert_same('<w:p><w:r><w:rPr><w:b/><w:bCs/>' . $fill . '</w:rPr><w:t>Renk</w:t></w:r></w:p>',
		office_docx_text_effects_test_apply('<w:r><w:rPr>' . $fill . '</w:rPr><w:t>Renk</w:t></w:r>',
			array(array('start' => 0, 'end' => 4, 'set' => array('bold' => true)))),
		'bold alone leaves the fill');
}
