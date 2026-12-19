<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults a bug hunt found in a Word paragraph's kind
 * (includes/fn/office_docx_kind.php) and in paragraphs added and deleted
 * (includes/fn/office_docx_paragraphs.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function office_docx_kind_hunt_test_w()
{
	return 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
}

// A package from its parts, with the main part's relationships given as
// they stand in the file.
function office_docx_kind_hunt_test_file($document, $relationships, $parts = array())
{
	$types = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
		. '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
		. '<Default Extension="xml" ContentType="application/xml"/>'
		. '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>';
	$parts += array(
		'[Content_Types].xml' => $types,
		'_rels/.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>',
		'word/_rels/document.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $relationships . '</Relationships>',
		'word/document.xml' => $document,
	);

	$path = tempnam(sys_get_temp_dir(), 'pg_office_docx_kind_hunt_test_');
	$zip = new ZipArchive();
	$zip->open($path, ZipArchive::OVERWRITE);

	foreach ($parts as $name => $xml) {
		$zip->addFromString($name, $xml);
	}

	$zip->close();

	return $path;
}

// Saves the changes and returns the package's parts and the kinds read back.
function office_docx_kind_hunt_test_save($path, $changes)
{
	$read = pg_office_read($path, 'hunt.docx', true);
	$saved = pg_office_docx_save($path, $changes, $read['version'], sys_get_temp_dir());
	pg_assert_true($saved['ok'], 'saved: ' . $saved['error']);
	$parts = array();
	$zip = new ZipArchive();
	$zip->open($path);

	for ($index = 0; $index < $zip->numFiles; $index++) {
		$parts[$zip->getNameIndex($index)] = $zip->getFromIndex($index);
	}

	$zip->close();
	$back = pg_office_read($path, 'hunt.docx', true);
	@unlink(sys_get_temp_dir() . '/office_edit_' . sha1($path) . '.lock');
	@unlink($path);

	return array($parts, json_decode(json_encode($back['edit']['kinds']), true));
}

function office_docx_kind_hunt_test_body($paragraphs)
{
	return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" . '<w:document xmlns:w="' . office_docx_kind_hunt_test_w() . '"><w:body>'
		. implode('', $paragraphs) . '<w:sectPr/></w:body></w:document>';
}

// A relationship to the numbering (or the styles) whose part is not in the
// package: the part is written where it names, and no second relationship
// of the same type is added, which Word does not open.
function test_office_docx_kind_hunt_named_part_missing()
{
	if (!pg_office_ready()) {
		pg_assert_true(true, 'no zip extension here: the save is not run');
		return;
	}

	$rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/';
	$path = office_docx_kind_hunt_test_file(office_docx_kind_hunt_test_body(array('<w:p><w:r><w:t>Madde</w:t></w:r></w:p>', '<w:p><w:r><w:t>Başlık</w:t></w:r></w:p>')),
		'<Relationship Id="rId1" Type="' . $rel . 'numbering" Target="numbering.xml"/><Relationship Id="rId2" Type="' . $rel . 'styles" Target="styles.xml"/>');
	list($parts, $kinds) = office_docx_kind_hunt_test_save($path, array(array('p' => 0, 'kind' => 'bullet'), array('p' => 1, 'kind' => 'heading1')));

	pg_assert_same(array('0' => 'bullet', '1' => 'heading1'), $kinds, 'read back with the kinds asked');
	pg_assert_true(isset($parts['word/numbering.xml'], $parts['word/styles.xml']), 'both parts written');
	pg_assert_same(1, substr_count($parts['word/_rels/document.xml.rels'], 'relationships/numbering"'), 'one numbering relationship');
	pg_assert_same(1, substr_count($parts['word/_rels/document.xml.rels'], 'relationships/styles"'), 'one styles relationship');
	pg_assert_same(1, substr_count($parts['[Content_Types].xml'], 'PartName="/word/numbering.xml"'), 'the numbering named once in the content types');
}

// An added relationship takes an id no relationship has, also when the
// file writes its ids in single quotes.
function test_office_docx_kind_hunt_relationship_id()
{
	if (!pg_office_ready()) {
		pg_assert_true(true, 'no zip extension here: the save is not run');
		return;
	}

	$rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/';
	$path = office_docx_kind_hunt_test_file(office_docx_kind_hunt_test_body(array('<w:p><w:r><w:t>Madde</w:t></w:r></w:p>')),
		"<Relationship Id='rId1' Type='" . $rel . "settings' Target='settings.xml'/>",
		array('word/settings.xml' => '<?xml version="1.0"?><w:settings xmlns:w="' . office_docx_kind_hunt_test_w() . '"/>'));
	list($parts, $kinds) = office_docx_kind_hunt_test_save($path, array(array('p' => 0, 'kind' => 'bullet')));

	pg_assert_same(array('0' => 'bullet'), $kinds, 'read back as a bulleted list');
	preg_match_all('/\sId\s*=\s*["\']([^"\']*)["\']/', $parts['word/_rels/document.xml.rels'], $ids);
	pg_assert_same(count($ids[1]), count(array_unique($ids[1])), 'every relationship id unique: ' . implode(', ', $ids[1]));
}

// A main part written in the default namespace, without a prefix: the
// numbering written into a paragraph keeps its values in the namespace,
// or Word reads a list without its numbering.
function test_office_docx_kind_hunt_default_namespace()
{
	if (!pg_office_ready()) {
		pg_assert_true(true, 'no zip extension here: the save is not run');
		return;
	}

	$w = office_docx_kind_hunt_test_w();
	$rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/';
	$path = office_docx_kind_hunt_test_file('<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<document xmlns="' . $w . '"><body><p><r><t>Başlık</t></r></p><p><r><t>Madde</t></r></p><sectPr/></body></document>', '');
	list($parts, $kinds) = office_docx_kind_hunt_test_save($path, array(array('p' => 0, 'kind' => 'heading1'), array('p' => 1, 'kind' => 'number')));

	pg_assert_same(array('0' => 'heading1', '1' => 'number'), $kinds, 'read back with the kinds asked');

	$dom = new DOMDocument();
	$dom->loadXML($parts['word/document.xml']);

	foreach (array('pStyle', 'ilvl', 'numId') as $local) {
		$node = $dom->getElementsByTagNameNS($w, $local)->item(0);
		pg_assert_true(($node !== null) && $node->hasAttributeNS($w, 'val'), $local . ' has its value in the main namespace');
	}

	pg_assert_true(strpos($parts['word/document.xml'], '<w:') === false || strpos($parts['word/document.xml'], 'xmlns:w=') !== false, 'a prefix used is declared');
}
