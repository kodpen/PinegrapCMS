<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The text the site search reads out of a document
 * (includes/fn/document_text.php): a word Word or PowerPoint keeps in several
 * pieces is one word, a workbook's text wherever it is kept, and the text of
 * the older .doc and .ppt files in every script.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/document_text.php');

// The bytes as an open file.
function _document_text_file($bytes)
{
	$file = fopen('php://temp', 'w+b');
	fwrite($file, $bytes);

	return $file;
}

// A package on disk: part name => its text. Returns the path.
function _document_text_package($parts)
{
	$path = tempnam(sys_get_temp_dir(), 'pgdoc');
	$zip = new ZipArchive();
	$zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
	foreach ($parts as $name => $text) {
		$zip->addFromString($name, $text);
	}
	$zip->close();

	return $path;
}

// Word cuts a word into runs at every edit, spelling mark and format: a
// space in place of each tag made "yönet melik" of "yönetmelik".
function test_document_text_word_in_pieces()
{
	$xml = '<w:document><w:body><w:p><w:pPr><w:tabs><w:tab w:val="left" w:pos="720"/></w:tabs></w:pPr>'
		. '<w:r><w:t>Arşiv yönet</w:t></w:r><w:proofErr w:type="spellStart"/><w:r><w:rPr><w:b/></w:rPr><w:t xml:space="preserve">meliği </w:t></w:r><w:r><w:t/></w:r>'
		. '<w:r><w:t>R&amp;D &#351;ube</w:t></w:r></w:p>'
		. '<w:p><w:r><w:t>ikinci</w:t><w:tab/><w:t>sekme</w:t><w:br/><w:t>satır</w:t><w:t>non</w:t><w:noBreakHyphen/><w:t>stop</w:t></w:r></w:p>'
		. '<w:tbl><w:tr><w:tc><w:p><w:r><w:t>sol</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>sağ</w:t></w:r></w:p></w:tc></w:tr></w:tbl></w:body></w:document>';

	pg_assert_same('Arşiv yönetmeliği R&D şube ikinci sekme satırnon-stop sol sağ', pg_document_xml_text($xml));
}

// What a tracked change took out, a field's code and a picture's measures
// are not the document's text.
function test_document_text_only_what_is_read()
{
	$xml = '<w:p><w:r><w:t>kalan</w:t></w:r><w:del><w:r><w:delText>silinen</w:delText></w:r></w:del>'
		. '<w:r><w:instrText> HYPERLINK "x" </w:instrText></w:r><w:r><w:drawing><wp:posOffset>12345</wp:posOffset></w:drawing></w:r><w:r><w:t>metin</w:t></w:r></w:p>';

	pg_assert_same('kalanmetin', pg_document_xml_text($xml));
}

function test_document_text_slides_and_strings()
{
	pg_assert_same('kütüphane ayrı', pg_document_xml_text('<a:p><a:r><a:t>kütüp</a:t></a:r><a:r><a:t>hane</a:t></a:r></a:p><a:p><a:r><a:t>ayrı</a:t></a:r></a:p>'));
	pg_assert_same('Demirbaş Karteks', pg_document_xml_text('<sst><si><t>Demirbaş</t></si><si><r><t>Kart</t></r><r><t>eks</t></r><rPh sb="0" eb="1"><t>okunuş</t></rPh></si></sst>'));
	pg_assert_same('bir iki', pg_document_xml_text('<c t="inlineStr"><is><t>bir</t></is></c><c t="inlineStr"><is><t>iki</t></is></c><c><v>42</v></c>'));
	pg_assert_same('', pg_document_xml_text(''));
}

// A compound file with one stream a name, each in sectors of its own; a
// stream under 4,096 bytes is padded so no small-stream table is needed.
function _document_text_ole($streams)
{
	$body = '';
	$fat = array();
	$entries = array();
	$sector = 0;
	foreach ($streams as $name => $bytes) {
		$bytes = str_pad($bytes, max(4096, (int) (ceil(strlen($bytes) / 512) * 512)), "\0");
		$count = (int) (strlen($bytes) / 512);
		$entries[] = array($name, 2, $sector, strlen($bytes));
		for ($i = 0; $i < $count; $i++) {
			$fat[] = ($i === $count - 1) ? 0xFFFFFFFE : ($sector + $i + 1);
		}
		$body .= $bytes;
		$sector += $count;
	}
	array_unshift($entries, array('Root Entry', 5, 0xFFFFFFFE, 0));
	$directory = '';
	foreach ($entries as $entry) {
		$name = mb_convert_encoding($entry[0], 'UTF-16LE', 'UTF-8') . "\0\0";
		$directory .= str_pad($name, 64, "\0") . pack('v', strlen($name)) . chr($entry[1]) . str_repeat("\0", 49) . pack('V', $entry[2]) . pack('V', $entry[3]) . pack('V', 0);
	}
	$directory = str_pad($directory, 512, "\0");
	$directory_sector = $sector;
	$fat[] = 0xFFFFFFFE;
	$fat[] = 0xFFFFFFFD;
	$table = '';
	for ($i = 0; $i < 128; $i++) {
		$table .= pack('V', isset($fat[$i]) ? $fat[$i] : 0xFFFFFFFF);
	}
	$header = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1" . str_repeat("\0", 16) . pack('v5', 0x3E, 3, 0xFFFE, 9, 6) . str_repeat("\0", 6)
		. pack('V', 0) . pack('V', 1) . pack('V', $directory_sector) . pack('V', 0) . pack('V', 4096)
		. pack('V', 0xFFFFFFFE) . pack('V', 0) . pack('V', 0xFFFFFFFE) . pack('V', 0) . pack('V', $directory_sector + 1);

	return str_pad($header, 512, "\xFF") . $body . $directory . $table;
}

function _document_text_doc($flags = 0x0200, $version = 0x00C1)
{
	$wide = "Şube yönet\x1Fmeliği e\x1Eposta\r";
	$narrow = "caf\xE9 \x13 HYPERLINK x \x14link\x15\x07";
	$main = str_repeat("\0", 1024) . mb_convert_encoding($wide, 'UTF-16LE', 'UTF-8');
	$at = strlen($main);
	$main .= $narrow;
	$characters = mb_strlen($wide, 'UTF-8');
	$pieces = pack('V3', 0, $characters, $characters + strlen($narrow))
		. pack('v', 0) . pack('V', 1024) . pack('v', 0)
		. pack('v', 0) . pack('V', ($at * 2) | 0x40000000) . pack('v', 0);
	$clx = "\x01" . pack('v', 2) . 'zz' . "\x02" . pack('V', strlen($pieces)) . $pieces;
	$main = substr_replace($main, pack('v2', 0xA5EC, $version), 0, 4);
	$main = substr_replace($main, pack('v', $flags), 0x0A, 2);
	$main = substr_replace($main, pack('V2', 0, strlen($clx)), 0x01A2, 8);

	return _document_text_ole(array('WordDocument' => $main, '1Table' => $clx));
}

// A Turkish .doc keeps its text two bytes a letter: the reader took every
// line with a zero byte for no text and the document was found by nothing.
function test_document_text_older_word_file()
{
	pg_assert_same('Şube yönetmeliği e-posta café link', pg_document_doc_text(_document_text_file(_document_text_doc())));
}

function test_document_text_older_word_file_not_readable()
{
	pg_assert_same(null, pg_document_doc_text(_document_text_file('{\rtf1 not a compound file}')), 'no compound file');
	pg_assert_same(null, pg_document_doc_text(_document_text_file(_document_text_doc(0x0200, 0x0065))), 'an older Word has no piece table');
	pg_assert_same('', pg_document_doc_text(_document_text_file(_document_text_doc(0x0300))), 'an encrypted document has no text to read');
	pg_assert_same('', pg_document_doc_text(_document_text_file(substr(_document_text_doc(), 0, 700))), 'cut short');
}

function test_document_text_older_presentation()
{
	$atom = function ($type, $body, $version = 0) {
		return pack('v', $version) . pack('v', $type) . pack('V', strlen($body)) . $body;
	};
	$stream = $atom(0x03F8, $atom(0x0FA8, 'Click to edit Master title style'), 0x0F) . $atom(0x03E8, $atom(0x0FA0, mb_convert_encoding("Kütüphanecilik\rğüş", 'UTF-16LE', 'UTF-8')) . $atom(0x0FA8, "caf\xE9") . $atom(0x1234, 'not text'), 0x0F);

	pg_assert_same('Kütüphanecilik ğüş café', pg_document_ppt_text(_document_text_file(_document_text_ole(array('PowerPoint Document' => $stream)))));
	pg_assert_same(null, pg_document_ppt_text(_document_text_file('no compound file')));
}

// The notes and the lists of the master and the notes are not the slides' text.
function test_document_text_older_presentation_without_notes()
{
	$atom = function ($type, $body, $version = 0) {
		return pack('v', $version) . pack('v', $type) . pack('V', strlen($body)) . $body;
	};
	$stream = $atom(0x0FF0, $atom(0x0FA8, 'slide'), 0x0F) . $atom(0x0FF0, $atom(0x0FA8, 'master'), 0x1F) . $atom(0x0FF0, $atom(0x0FA8, 'note'), 0x2F) . $atom(0x03F0, $atom(0x0FA8, 'note'), 0x0F);

	pg_assert_same('slide', pg_document_ppt_text(_document_text_file(_document_text_ole(array('PowerPoint Document' => $stream)))));
	pg_assert_same('', pg_document_ppt_text(_document_text_file(_document_text_ole(array('Current User' => str_repeat("\0", 12) . "\xDF\xC4\xD1\xF3", 'PowerPoint Document' => $stream)))), 'encrypted');
}

// Slides in the order of their numbers, a gap in them no end; a workbook's
// strings, then those its sheets hold themselves.
function test_document_text_package()
{
	$slides = _document_text_package(array('ppt/slides/slide10.xml' => '<a:p><a:t>on</a:t></a:p>', 'ppt/slides/slide2.xml' => '<a:p><a:t>iki</a:t></a:p>', 'ppt/notesSlides/notesSlide1.xml' => '<a:t>not</a:t>'));
	pg_assert_same('iki on', pg_document_package_text($slides, array('~^ppt/slides/slide\d+\.xml$~')));

	$book = _document_text_package(array('xl/worksheets/sheet1.xml' => '<c t="inlineStr"><is><t>sayfa</t></is></c><c><v>42</v></c>', 'xl/sharedStrings.xml' => '<sst><si><t>ortak</t></si></sst>'));
	pg_assert_same('ortak sayfa', pg_document_package_text($book, array('~^xl/sharedStrings\.xml$~i', '~^xl/worksheets/[^/]+\.xml$~')));

	unlink($slides);
	unlink($book);
}

// A word at the border of two pieces of the stream stays one word.
function test_document_text_read_in_pieces()
{
	$xml = '<w:p>' . str_repeat('<w:r><w:t>yönet</w:t></w:r><w:r><w:t>melik </w:t></w:r>', 9000) . '</w:p>';
	$path = _document_text_package(array('word/document.xml' => $xml));

	pg_assert_same(trim(str_repeat('yönetmelik ', 9000)), pg_document_package_text($path, array('~^word/document\d*\.xml$~')));
	unlink($path);
}

// Reading an empty file as an archive opened to be written deletes it.
function test_document_text_leaves_an_empty_file()
{
	foreach (array('', "PK\x05\x06" . str_repeat("\0", 18)) as $bytes) {
		$path = tempnam(sys_get_temp_dir(), 'pgdoc');
		file_put_contents($path, $bytes);
		pg_assert_same('', pg_document_package_text($path, array('~.~')));
		clearstatcache();
		pg_assert_true(is_file($path), 'still there');
		unlink($path);
	}
}

// An entity a file declares is not looked up.
function test_document_text_no_entities()
{
	pg_assert_same('a &x; b', pg_document_xml_text('<!DOCTYPE d [<!ENTITY x SYSTEM "file:///etc/hostname">]><w:p><w:t>a &x; b</w:t></w:p>'));
}

// A part built to inflate far past its size: reading ends at the ceiling of
// the text, and of what is read where there is no text.
function test_document_text_bounded()
{
	$path = _document_text_package(array('word/document.xml' => str_repeat('<w:p><w:t>' . str_repeat('ab ', 10000) . '</w:t></w:p>', 150)));
	$text = pg_document_package_text($path, array('~^word/document\d*\.xml$~'));
	pg_assert_true((strlen($text) <= PG_DOCUMENT_TEXT_MAX) && (strlen($text) > PG_DOCUMENT_TEXT_MAX - 1000), 'the text ends at its ceiling');
	unlink($path);

	$stream = _document_text_file(str_repeat('<w:t></w:t>', 20000));
	rewind($stream);
	$room = 100000;
	pg_assert_same('', pg_document_stream_text($stream, $room, 1000));
	pg_assert_same(0, $room, 'no more is read than there is room for');

	pg_assert_same("a", pg_document_text_cut("a"));
	pg_assert_true(mb_check_encoding(pg_document_text_cut("a\xFFb"), 'UTF-8'), 'valid UTF-8');
}

// Tables that turn in circles end, within the ceiling of a stream.
function test_document_text_circular_tables()
{
	$read = function ($sector, $count) {
		return str_repeat('x', $count * 512);
	};

	pg_assert_same(1024, strlen(pg_document_ole_chain($read, array(1, 0), 0, 512, 1048576)));
	pg_assert_same(700, strlen(pg_document_ole_chain($read, array(1, 2, 3, 4, 5), 0, 512, 700)));
	pg_assert_same('', pg_document_ole_chain($read, array(1, 0), 9, 512, 1048576));

	$bytes = _document_text_doc();
	for ($at = 512; $at < strlen($bytes) - 4; $at += 97) {
		$text = pg_document_doc_text(_document_text_file(substr_replace($bytes, "\0\0\0\0", $at, 4)));
		pg_assert_true(($text === null) || is_string($text));
	}
}

// The size is asked before a file is read, or fetched from object storage.
function test_document_text_size_asked_first()
{
	pg_assert_true(pg_document_readable_size('1024'));
	pg_assert_true(pg_document_readable_size(PG_DOCUMENT_FILE_MAX));
	pg_assert_false(pg_document_readable_size(PG_DOCUMENT_FILE_MAX + 1));
	pg_assert_false(pg_document_readable_size(PG_DOCUMENT_GUESS_MAX + 1, PG_DOCUMENT_GUESS_MAX));

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/update_search_index.php');
	$asked = strpos($source, "pg_document_readable_size(is_file(\$file_path) ? filesize(\$file_path) : \$file['size'])");
	pg_assert_true(($asked !== false) && ($asked < strpos($source, 'pg_file_reader_path(')));
	pg_assert_same(2, substr_count($source, 'pg_document_readable_size(@filesize($file_path), PG_DOCUMENT_GUESS_MAX)'));
}

// The index reads through these readers.
function test_document_text_read_by_the_index()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/update_search_index.php');

	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/fn/document_text.php');", $source);
	pg_assert_same(3, substr_count($source, 'pg_document_package_text($file_path'), 'docx, pptx, xlsx');
	pg_assert_contains("pg_document_older_text(\$file_path, 'doc')", $source);
	pg_assert_contains("pg_document_older_text(\$file_path, 'ppt')", $source);
	pg_assert_contains('$content = pg_document_text_cut($content);', $source);
}
