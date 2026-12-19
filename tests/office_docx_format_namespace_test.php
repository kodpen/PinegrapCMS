<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Word format and link writers on a main part in the default
 * namespace, without the w: prefix (includes/fn/office_docx_format.php,
 * includes/fn/office_docx_link.php): bold, a colour, a size, an alignment
 * and a link keep every attribute they write in the WordprocessingML
 * namespace, and a prefixed document is written as before.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function office_docx_format_namespace_test_w()
{
	return 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
}

// Saves the changes into a package holding only the main part given;
// returns the main part as saved and the file read back.
function office_docx_format_namespace_test_save($document, $changes)
{
	$parts = array(
		'[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
			. '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
			. '<Default Extension="xml" ContentType="application/xml"/>'
			. '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>',
		'_rels/.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>',
		'word/_rels/document.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"></Relationships>',
		'word/document.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" . $document,
	);

	$path = tempnam(sys_get_temp_dir(), 'pg_office_docx_format_namespace_test_');
	$zip = new ZipArchive();
	$zip->open($path, ZipArchive::OVERWRITE);

	foreach ($parts as $name => $xml) {
		$zip->addFromString($name, $xml);
	}

	$zip->close();

	$read = pg_office_read($path, 'metin.docx', true);
	$saved = pg_office_docx_save($path, $changes, $read['version'], sys_get_temp_dir());
	pg_assert_true($saved['ok'], 'saved: ' . $saved['error']);

	$zip = new ZipArchive();
	$zip->open($path);
	$xml = $zip->getFromName('word/document.xml');
	$zip->close();

	$back = pg_office_read($path, 'metin.docx', true);
	@unlink(sys_get_temp_dir() . '/office_edit_' . sha1($path) . '.lock');
	@unlink($path);

	return array($xml, $back);
}

// Asserts every attribute under the body, but xml:space and the
// relationship id, is in the main namespace.
function office_docx_format_namespace_test_in_namespace($xml)
{
	$w = office_docx_format_namespace_test_w();
	pg_assert_same(false, strpos($xml, 'default'), 'no made-up default prefix: ' . $xml);

	$dom = new DOMDocument();
	pg_assert_true($dom->loadXML($xml), 'the saved part is well formed');
	$count = 0;

	foreach ($dom->getElementsByTagNameNS($w, 'body')->item(0)->getElementsByTagName('*') as $element) {
		pg_assert_same($w, (string) $element->namespaceURI, 'element in the main namespace: ' . $element->localName);

		foreach ($element->attributes as $attribute) {
			if (in_array((string) $attribute->namespaceURI, array('http://www.w3.org/XML/1998/namespace', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships'), true)) {
				continue;
			}

			pg_assert_same($w, (string) $attribute->namespaceURI, 'attribute in the main namespace: ' . $element->localName . '@' . $attribute->localName);
			$count++;
		}
	}

	pg_assert_true($count > 0, 'attributes were written');

	return $dom;
}

// Bold, italic off, a colour and a size on a run, and a centred paragraph,
// in an unprefixed part: every val in the namespace.
function test_office_docx_format_namespace_format()
{
	if (!pg_office_ready()) {
		pg_assert_true(true, 'no zip extension here: the save is not run');
		return;
	}

	$w = office_docx_format_namespace_test_w();
	$document = '<document xmlns="' . $w . '"><body><p><r><rPr><i/><color val="FF0000" themeColor="accent1"/></rPr><t>Merhaba dünya</t></r></p><sectPr/></body></document>';

	list($xml, $back) = office_docx_format_namespace_test_save($document, array(
		array('p' => 0, 'align' => 'center', 'format' => array(array('start' => 0, 'end' => 13, 'set' => array('bold' => true, 'italic' => false, 'underline' => true, 'color' => '00FF00', 'size' => 14)))),
	));

	$dom = office_docx_format_namespace_test_in_namespace($xml);
	pg_assert_same('center', $dom->getElementsByTagNameNS($w, 'jc')->item(0)->getAttributeNS($w, 'val'), 'jc val in the namespace');
	pg_assert_same('single', $dom->getElementsByTagNameNS($w, 'u')->item(0)->getAttributeNS($w, 'val'), 'u val in the namespace');
	pg_assert_same('00FF00', $dom->getElementsByTagNameNS($w, 'color')->item(0)->getAttributeNS($w, 'val'), 'colour val in the namespace');
	pg_assert_same('28', $dom->getElementsByTagNameNS($w, 'sz')->item(0)->getAttributeNS($w, 'val'), 'size val in the namespace');

	foreach ($dom->getElementsByTagNameNS($w, 'color') as $color) {
		pg_assert_same(1, $color->attributes->length, 'a colour keeps one val, its theme colour gone');
	}

	pg_assert_true($back['ok'], 'read back');
	pg_assert_contains('Merhaba', $back['html'], 'the text read back');
}

// An anchor link and a web link in an unprefixed part: anchor and history
// in the namespace, the id in the relationships namespace.
function test_office_docx_format_namespace_link()
{
	if (!pg_office_ready()) {
		pg_assert_true(true, 'no zip extension here: the save is not run');
		return;
	}

	$w = office_docx_format_namespace_test_w();
	$document = '<document xmlns="' . $w . '"><body><p><r><t>Bir iki</t></r></p><p><r><t>Üç dört</t></r></p><sectPr/></body></document>';

	list($xml, $back) = office_docx_format_namespace_test_save($document, array(
		array('p' => 0, 'format' => array(array('start' => 0, 'end' => 3, 'set' => array('link' => '#bolum')))),
		array('p' => 1, 'format' => array(array('start' => 0, 'end' => 2, 'set' => array('link' => 'https://example.com/')))),
	));

	$dom = office_docx_format_namespace_test_in_namespace($xml);
	$links = $dom->getElementsByTagNameNS($w, 'hyperlink');
	pg_assert_same(2, $links->length, 'two links');
	pg_assert_same('bolum', $links->item(0)->getAttributeNS($w, 'anchor'), 'anchor in the namespace');
	pg_assert_same('1', $links->item(1)->getAttributeNS($w, 'history'), 'history in the namespace');
	pg_assert_true($links->item(1)->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id') !== '', 'the relationship id');
	pg_assert_true($back['ok'], 'read back');
	pg_assert_contains('https://example.com/', $back['html'], 'the web link read back');
}

// A prefixed document writes as before: w: throughout, declared once.
function test_office_docx_format_namespace_prefixed()
{
	if (!pg_office_ready()) {
		pg_assert_true(true, 'no zip extension here: the save is not run');
		return;
	}

	$w = office_docx_format_namespace_test_w();
	list($xml) = office_docx_format_namespace_test_save('<w:document xmlns:w="' . $w . '"><w:body><w:p><w:r><w:t>Bir iki</w:t></w:r></w:p><w:sectPr/></w:body></w:document>', array(
		array('p' => 0, 'align' => 'end', 'format' => array(array('start' => 0, 'end' => 3, 'set' => array('underline' => true, 'link' => '#bolum')))),
	));

	pg_assert_contains('<w:jc w:val="right"/>', $xml, 'jc with the part\'s prefix');
	pg_assert_contains('<w:hyperlink w:anchor="bolum">', $xml, 'the link with the part\'s prefix');
	pg_assert_contains('<w:u w:val="single"/>', $xml, 'u with the part\'s prefix');
	pg_assert_same(1, substr_count($xml, 'xmlns:w='), 'declared once, on the root');
}

// A part whose w prefix is bound to another namespace: the attributes take
// w2 and stay in the main namespace.
function test_office_docx_format_namespace_w_bound_elsewhere()
{
	if (!pg_office_ready()) {
		pg_assert_true(true, 'no zip extension here: the save is not run');
		return;
	}

	$w = office_docx_format_namespace_test_w();
	list($xml) = office_docx_format_namespace_test_save('<document xmlns="' . $w . '" xmlns:w="urn:example:other"><body><p><r><t>Bir iki</t></r></p><sectPr/></body></document>', array(
		array('p' => 0, 'align' => 'center', 'format' => array(array('start' => 0, 'end' => 3, 'set' => array('bold' => false, 'size' => 12, 'link' => '#bolum')))),
	));

	pg_assert_contains('w2:val="center"', $xml, 'jc val under w2');
	pg_assert_contains('w2:anchor="bolum"', $xml, 'anchor under w2');
	office_docx_format_namespace_test_in_namespace($xml);
}
