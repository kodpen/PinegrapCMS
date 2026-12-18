<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a note written as a Word file (includes/fn/note_docx.php): each
 * part of the file read back with the product's own Word reader
 * (pg_office_docx_read()), the file name, and a note the reader may not view.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/render.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/blocks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/note_media.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calc.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes_io.php');

// The file written for a title and a text, read back as the preview reads it
// (for editing, so a refusal would show), with the package's parts.
function note_docx_test_read($title, $text, $files = array(), $base = '')
{
	$bytes = pg_note_docx_document($title, $text, $files, $base);
	$path = tempnam(sys_get_temp_dir(), 'pg_note_docx_test_');
	file_put_contents($path, $bytes);
	$read = pg_office_docx_read($path, true);
	$parts = array();
	$zip = new ZipArchive();

	if ($zip->open($path) === true) {
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$parts[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
		}

		$zip->close();
	}

	@unlink($path);

	return array('bytes' => $bytes, 'read' => $read, 'html' => (string) $read['html'], 'parts' => $parts);
}

// A picture of one pixel, as a file of the note's own.
function note_docx_test_picture()
{
	$path = tempnam(sys_get_temp_dir(), 'pg_note_docx_png_');
	file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));

	return $path;
}

function test_note_docx_title_and_text_in_order()
{
	$out = note_docx_test_read('Plan <A> & B', "First line\nsecond line\n\nNext paragraph");

	pg_assert_true($out['read']['ok'], 'the preview reads the file');
	pg_assert_true(!empty($out['read']['edit']['ok']), 'and may edit it, as any Word file');
	pg_assert_same(0, strpos($out['html'], '<h1 data-p="0">Plan &lt;A&gt; &amp; B</h1>'), 'the title first, as the document\'s title');
	pg_assert_contains('<p data-p="1">First line<br>second line</p><p data-p="2">Next paragraph</p>', $out['html'], 'lines of a paragraph kept, paragraphs apart, in order');
	pg_assert_contains('<w:pStyle w:val="Title"/>', $out['parts']['word/document.xml'], 'the title in Word\'s Title style');
	pg_assert_contains('<dc:title>Plan &lt;A&gt; &amp; B</dc:title>', $out['parts']['docProps/core.xml'], 'and in the document\'s properties');
}

function test_note_docx_headings_and_text_looks()
{
	$out = note_docx_test_read('T', "# One\n## Two\n### Three\n\n**bold** _italic_ ~~struck~~ ==marked== `code` [Site](https://a.test/x) and https://b.test/y.");

	pg_assert_contains('<h1 data-p="1">One</h1><h2 data-p="2">Two</h2><h3 data-p="3">Three</h3>', $out['html'], 'headings of level 1 to 3');
	pg_assert_contains('<strong>bold</strong> <em>italic</em> <s>struck</s> <span style="background-color:#FFFF00">marked</span>', $out['html'], 'bold, italic, strike and highlight');
	pg_assert_contains('<a href="https://a.test/x" target="_blank" rel="noopener noreferrer">Site</a>', $out['html'], 'a link with its words');
	pg_assert_contains('<a href="https://b.test/y" target="_blank" rel="noopener noreferrer">https://b.test/y</a>.', $out['html'], 'a bare address is a link, its full stop outside');
	pg_assert_contains('<w:rFonts w:ascii="Consolas" w:hAnsi="Consolas" w:cs="Consolas"/></w:rPr><w:t xml:space="preserve">code</w:t>', $out['parts']['word/document.xml'], 'inline code in a fixed-width font');
}

function test_note_docx_lists_with_levels()
{
	$out = note_docx_test_read('T', "- a\n- b\n\n1. one\n2. two\n\n1. again\n2. more\n\nList:\n- top\n  - sub\n    - deeper\n- top two");

	pg_assert_contains('<ul class="office-list"><li class="office-lvl-0" data-p="1">a</li><li class="office-lvl-0" data-p="2">b</li></ul>', $out['html'], 'a bulleted list');
	pg_assert_contains('<ol class="office-list"><li class="office-lvl-0" data-p="3">one</li><li class="office-lvl-0" data-p="4">two</li></ol>', $out['html'], 'a numbered list');
	pg_assert_contains('<ol class="office-list"><li class="office-lvl-0" data-p="5">again</li>', $out['html'], 'a second numbered list is a list of its own');
	pg_assert_contains('<w:lvlOverride w:ilvl="0"><w:startOverride w:val="1"/>', $out['parts']['word/numbering.xml'], 'numbered from 1 again');
	pg_assert_contains('<p data-p="7">List:</p><ul class="office-list"><li class="office-lvl-0" data-p="8">top</li><li class="office-lvl-1" data-p="9">sub</li><li class="office-lvl-2" data-p="10">deeper</li><li class="office-lvl-0" data-p="11">top two</li></ul>', $out['html'], 'sub-items keep their levels');
}

function test_note_docx_checklist_quote_code_rule()
{
	$out = note_docx_test_read('T', "- [x] done\n- [ ] to do\n\n> quoted\n> on\n\n```php\n\$a = 1;\n  indented\n```\n\n---\n\nafter");
	$xml = $out['parts']['word/document.xml'];

	pg_assert_contains("<p data-p=\"1\">\u{2611} done</p><p data-p=\"2\">\u{2610} to do</p>", $out['html'], 'a checklist line led by a ticked or an empty box sign');
	pg_assert_contains('<blockquote data-p="3">quoted<br>on</blockquote>', $out['html'], 'a quote');
	pg_assert_contains('<p data-p="4">$a = 1;</p><p data-p="5">  indented</p>', $out['html'], 'code line by line, spaces kept');
	pg_assert_contains('<w:pStyle w:val="Code"/>', $xml, 'in the Code style');
	pg_assert_contains('w:ascii="Consolas"', $out['parts']['word/styles.xml'], 'whose font is fixed-width');
	pg_assert_contains('<w:pBdr><w:bottom w:val="single"', $xml, 'a rule as a paragraph\'s bottom border');
	pg_assert_false(strpos($out['html'], '```') !== false, 'no fence left');
}

function test_note_docx_table_with_head_row_and_formula()
{
	$out = note_docx_test_read('T', "| Item | Price |\n|---|--:|\n| Tea | 4 |\n| Total | =SUM(B2:B2) |");
	$xml = $out['parts']['word/document.xml'];

	pg_assert_contains('<table class="office-table office-table-sized" style="width:100%"><colgroup><col style="width:50%"><col style="width:50%"></colgroup><tr><td><p data-p="1"><strong>Item</strong></p></td><td><p style="text-align:end" data-p="2"><strong>Price</strong></p></td></tr>', $out['html'], 'the head row, bold, its alignment kept');
	pg_assert_contains('<td><p style="text-align:end" data-p="6">4</p></td></tr></table>', $out['html'], 'a formula cell as what it comes to');
	pg_assert_contains('<w:trPr><w:tblHeader/></w:trPr>', $xml, 'the head row repeats on each page');
	pg_assert_false(strpos($xml, 'SUM(') !== false, 'no formula written');
}

function test_note_docx_calculation_block_as_the_note_shows_it()
{
	$out = note_docx_test_read('T', "```hesap\nrent = 100\nfee = 20\ntotal = rent + fee\n```\n\nSum 2 + 3 =");

	pg_assert_contains('<p data-p="1">rent = 100</p><p data-p="2">fee = 20</p><p data-p="3">total = 120</p>', $out['html'], 'a calculation block as its results');
	pg_assert_contains('<p data-p="4">Sum 2 + 3 = 5</p>', $out['html'], 'a line ending with "=" with its result');
}

function test_note_docx_pictures_in_or_named()
{
	$png = note_docx_test_picture();
	$large = tempnam(sys_get_temp_dir(), 'pg_note_docx_big_');
	$handle = fopen($large, 'w');
	fwrite($handle, base64_decode('iVBORw0KGgo='));
	ftruncate($handle, PG_NOTE_DOCX_PICTURE_MAX + 1);
	fclose($handle);

	$files = array('dot.png' => $png, 'big.png' => $large);
	$text = "[A dot](https://shop.test/dot.png)\n[Big one](https://shop.test/big.png)\n[Elsewhere](https://shop.test/other.png)";
	$out = note_docx_test_read('T', $text, $files, 'shop.test/');

	pg_assert_contains('<img class="office-img" src="data:image/png;base64,', $out['html'], 'a picture of the note\'s own is put in');
	pg_assert_true(isset($out['parts']['word/media/image1.png']), 'as a part of the file');
	pg_assert_contains('<Default Extension="png" ContentType="image/png"/>', $out['parts']['[Content_Types].xml'], 'with its content type');
	pg_assert_contains('<p data-p="2">Big one</p>', $out['html'], 'a picture over 5 MB: its name in its place');
	pg_assert_contains('<p data-p="3">Elsewhere</p>', $out['html'], 'a picture that is not the note\'s: its name in its place');
	pg_assert_same(2, count(array_filter(array_keys($out['parts']), function ($name) {
		return strpos($name, 'word/media/') === 0 || $name === 'word/document.xml';
	})), 'one picture part only');

	@unlink($png);
	@unlink($large);
}

function test_note_docx_tags_written_out_for_the_reader()
{
	$refs = array(
		'task:5'   => array('type' => 'task', 'id' => 5, 'label' => 'T-5 Call back', 'url' => '/pinegrap/workspace.php?task=5', 'known' => true),
		'order:9'  => array('type' => 'order', 'id' => 9, 'label' => 'Order', 'url' => '', 'known' => false),
		'user:12'  => array('type' => 'user', 'id' => 12, 'label' => '@Ayşe Yılmaz', 'url' => '', 'known' => true),
	);
	$text = ws_note_export_tokens("Ask <@user:12> about <#task:5> and <#order:9>.", $refs, 'https://shop.test');
	$out = note_docx_test_read('T', $text);

	pg_assert_contains('Ask @Ayşe Yılmaz about <a href="https://shop.test/pinegrap/workspace.php?task=5" target="_blank" rel="noopener noreferrer">T-5 Call back</a> and Order.', $out['html'], 'a mention as its name, a task as its title with the link, a record the reader may not see by its generic name');
	pg_assert_false(strpos($out['parts']['word/document.xml'], 'order:9') !== false, 'no token left');
}

function test_note_docx_a_note_the_reader_may_not_view_gives_no_file()
{
	$viewer = array('id' => 7);
	$row = array('id' => 3, 'user_id' => 8, 'title' => 'Secret', 'body' => 'Not yours');

	pg_assert_same('', pg_note_docx_bytes($viewer, $row, array()), 'a row without the reader\'s access');
	pg_assert_same('', pg_note_docx_bytes($viewer, $row + array('access' => ''), array()), 'no access');
	pg_assert_same('', pg_note_docx_bytes($viewer, null, array()), 'no note');
	pg_assert_false(pg_note_docx_file($viewer, $row, array(), sys_get_temp_dir() . '/pg_note_docx_none.docx'), 'no file written for a row without the reader\'s access');
	pg_assert_false(is_file(sys_get_temp_dir() . '/pg_note_docx_none.docx'), 'and nothing left on the disk');

	// The route reads the note for this reader, behind the person's lock,
	// before the Word file is made.
	$route = (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace_notes_export.php');
	$word = strpos($route, 'pg_note_docx_file(');

	pg_assert_true($word !== false, 'the route makes the Word file');
	pg_assert_true(strpos($route, "ws_note_for(\$viewer, (int) (\$_GET['note'] ?? 0), 'view')") < $word, 'after the view check');
	pg_assert_true(strpos($route, 'ws_note_lock_closed($viewer, $note)') < $word, 'and the lock');
	pg_assert_contains("'', \$docx_path);", $route, 'the file is streamed from the disk');
}

function test_note_docx_name_follows_the_markdown_rules()
{
	$taken = array();

	pg_assert_same('Plan.docx', pg_note_docx_name('Plan', 7, $taken), 'the title with .docx');
	pg_assert_same('plan (8).docx', pg_note_docx_name('plan', 8, $taken), 'a name that collides gets the id');
	pg_assert_same('Plan (8) (9).docx', pg_note_docx_name('Plan (8)', 9, $taken), 'a title that reads like a taken name gets its own id');
	pg_assert_same('PLAN (13).docx', pg_note_docx_name('PLAN', 13, $taken), 'letter case does not tell two names apart');

	$taken = array('memo' => true, 'memo (5)' => true);
	pg_assert_same('Memo (5-1).docx', pg_note_docx_name('Memo', 5, $taken), 'a count after the id while still taken');
	pg_assert_same('Fiyat - not.docx', pg_note_docx_name('Fiyat: not?', 10, $taken), 'characters a desktop refuses replaced');
	pg_assert_same('CON (11).docx', pg_note_docx_name('CON', 11, $taken), 'a Windows device name gets the id');
	pg_assert_same('note-12.docx', pg_note_docx_name('...', 12, $taken), 'nothing left: the id');
}

function test_note_docx_control_characters_never_break_the_file()
{
	$out = note_docx_test_read("Ti\x01tle", "a\x02b\tc\x0B");

	pg_assert_true($out['read']['ok'], 'characters XML refuses are dropped');
	pg_assert_contains('<p data-p="1">ab<span class="office-tabchar"> </span>c</p>', $out['html'], 'a tab is Word\'s own');
}

// A numbered sub-list starts from 1 under each item above it, and in each
// list: a level of a list Word continues unless the list says otherwise.
function test_note_docx_numbered_sub_lists_start_again()
{
	$out = note_docx_test_read('T', "- a\n  1. x\n  2. y\n- b\n  1. z\n  2. w\n\nText\n\n- c\n  1. v");
	preg_match_all('#<w:ilvl w:val="(\d)"/><w:numId w:val="(\d+)"/>#', $out['parts']['word/document.xml'], $found, PREG_SET_ORDER);
	$sub = array();

	foreach ($found as $match) {
		if ($match[1] === '1') {
			$sub[] = $match[2];
		}
	}

	pg_assert_same(5, count($sub), 'five numbered sub-items');
	pg_assert_same($sub[0], $sub[1], 'x and y count on in one list');
	pg_assert_true($sub[2] !== $sub[0], 'z, under b, starts a list of its own');
	pg_assert_same($sub[2], $sub[3], 'z and w count on in one list');
	pg_assert_true(($sub[4] !== $sub[0]) && ($sub[4] !== $sub[2]), 'v, in the next list, starts a list of its own');

	foreach (array_unique($sub) as $num) {
		pg_assert_contains('<w:num w:numId="' . $num . '"><w:abstractNumId w:val="1"/>', $out['parts']['word/numbering.xml'], 'num ' . $num . ' is numbered');
		pg_assert_true((bool) preg_match('#<w:num w:numId="' . $num . '">(?:(?!</w:num>).)*<w:lvlOverride w:ilvl="1"><w:startOverride w:val="1"/>#s', $out['parts']['word/numbering.xml']), 'num ' . $num . ' starts its second level from 1');
	}
}

// A note's pictures go into the file from their own files, and the file is
// written to a path the route streams: memory does not grow with them, so a
// note with many large photos still downloads under a usual memory limit.
function test_note_docx_pictures_are_not_held_in_memory()
{
	$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
	$files = array();
	$text = '';

	for ($i = 0; $i < 4; $i++) {
		$path = tempnam(sys_get_temp_dir(), 'pg_note_docx_mem_');
		file_put_contents($path, $png . str_repeat(chr(65 + $i), 4 * 1048576));
		$files['photo' . $i . '.png'] = $path;
		$text .= '[Photo ' . $i . '](https://shop.test/photo' . $i . ".png)\n";
	}

	$out = tempnam(sys_get_temp_dir(), 'pg_note_docx_out_');
	$reset = function_exists('memory_reset_peak_usage');

	if ($reset) {
		memory_reset_peak_usage();
	}

	$before = memory_get_usage();
	$written = pg_note_docx_write('T', $text, $files, 'shop.test/', $out);
	$grew = memory_get_peak_usage() - $before;

	pg_assert_true($written, 'the file is written');

	$zip = new ZipArchive();
	pg_assert_true($zip->open($out) === true, 'as a Word package');
	pg_assert_same(4, count(array_filter(array_map(array($zip, 'getNameIndex'), range(0, $zip->numFiles - 1)), function ($name) {
		return strpos($name, 'word/media/') === 0;
	})), 'with the four photos');
	pg_assert_same(filesize($files['photo3.png']), strlen((string) $zip->getFromName('word/media/image4.png')), 'each photo whole');
	$zip->close();

	if ($reset) {
		pg_assert_true($grew < 8 * 1048576, 'memory does not grow with 16 MB of photos: grew ' . $grew);
	}

	foreach ($files as $path) {
		@unlink($path);
	}

	@unlink($out);
}

// The title stands as the person wrote it, as the notes screen shows it:
// its signs are no formatting and an address in it is no link.
function test_note_docx_title_is_plain_text()
{
	$out = note_docx_test_read('Q1 **draft** _v2_ see https://shop.test', 'Text');
	$document = $out['parts']['word/document.xml'];

	pg_assert_contains('<w:pStyle w:val="Title"/></w:pPr><w:r><w:t xml:space="preserve">Q1 **draft** _v2_ see https://shop.test</w:t></w:r></w:p>', $document, 'the title as written');
	pg_assert_false(strpos($document, '<w:hyperlink') !== false, 'no link in the title');
}

// A list with sub-items whose numbers are not 1, 2, 3 as written ("3." after
// a paragraph, a skipped number) stays text: Word would count it from 1 and
// the file would say other numbers than the note does.
function test_note_docx_sub_list_keeps_the_numbers_written()
{
	$out = note_docx_test_read('T', "Steps:\n3. c\n  - x\n5. d\n\nMore:\n1. a\n  1. x\n  3. y\n2. b");
	$document = $out['parts']['word/document.xml'];

	pg_assert_contains('3. c', $out['html'], 'the item numbered 3 keeps its number');
	pg_assert_contains('5. d', $out['html'], 'and the one numbered 5');
	pg_assert_contains('3. y', $out['html'], 'a skipped number in a sub-list keeps the paragraph as written');
	pg_assert_false(strpos($document, '<w:numPr>') !== false, 'nothing is renumbered');

	$kept = note_docx_test_read('T', "1. a\n  1. x\n  2. y\n2. b");
	pg_assert_same(4, substr_count($kept['parts']['word/document.xml'], '<w:numPr>'), 'a sub-list numbered 1, 2 as written is still a list');
}

// A picture far taller than wide (a screenshot of a long page) is scaled to
// the page's text height too, not only its width: an inline picture taller
// than the page is cut at the page's foot in Word and LibreOffice.
function test_note_docx_tall_picture_fits_the_page()
{
	$path = tempnam(sys_get_temp_dir(), 'pg_note_docx_tall_');
	$ihdr = 'IHDR' . pack('NN', 400, 8000) . "\x08\x02\x00\x00\x00";
	file_put_contents($path, "\x89PNG\r\n\x1a\n" . pack('N', 13) . $ihdr . pack('N', crc32($ihdr)));
	$out = note_docx_test_read('T', '[Long page](https://shop.test/long.png)', array('long.png' => $path), 'shop.test/');
	@unlink($path);

	pg_assert_true((bool) preg_match('#<wp:extent cx="(\d+)" cy="(\d+)"/>#', $out['parts']['word/document.xml'], $extent), 'the picture is put in');
	pg_assert_true((int) $extent[2] <= PG_NOTE_DOCX_PICTURE_HEIGHT * 635, 'no taller than the page\'s text: ' . $extent[2]);
	pg_assert_same(20, (int) round((int) $extent[2] / (int) $extent[1]), 'its shape kept');
}

// Only a picture that may go in is fetched for the file: a note's video, a
// document or a photo over the limit stays in the object store.
function test_note_docx_only_pictures_are_fetched()
{
	pg_assert_true(pg_note_docx_wanted_file('photo.JPG', 1000), 'a picture under the limit');
	pg_assert_true(pg_note_docx_wanted_file('photo.png', PG_NOTE_DOCX_PICTURE_MAX), 'one of the limit itself');
	pg_assert_false(pg_note_docx_wanted_file('photo.png', PG_NOTE_DOCX_PICTURE_MAX + 1), 'not one over it');
	pg_assert_false(pg_note_docx_wanted_file('film.mp4', 1000), 'not a video');
	pg_assert_false(pg_note_docx_wanted_file('offer.pdf', 1000), 'not a document');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/note_docx.php');
	pg_assert_contains("ws_note_export_attachments(\$note, 'pg_note_docx_wanted_file')", $source, 'the Word file asks for its pictures only');
	$io = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/notes_io.php');
	pg_assert_true((bool) preg_match('#if \(\(\$keep !== null\) && !\$keep\(\$name, \(int\) \$file\[\'size\'\]\)\) \{\s*continue;\s*\}\s*// The export packs the bytes#', $io), 'the files left out are never fetched');
}

// The main part names its pictures and links in the relationships namespace
// exactly as the standard spells it, without a trailing slash: with one,
// r:embed and r:id are foreign attributes, and LibreOffice drew no picture
// and no link target.
function test_note_docx_relationship_ids_in_the_right_namespace()
{
	$png = note_docx_test_picture();
	$out = note_docx_test_read('T', "[A dot](https://shop.test/dot.png)\n\n[Site](https://a.test/x)", array('dot.png' => $png), 'shop.test/');
	@unlink($png);

	$dom = new DOMDocument();
	pg_assert_true($dom->loadXML($out['parts']['word/document.xml']), 'the main part is XML');
	$r = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
	$blip = $dom->getElementsByTagNameNS('http://schemas.openxmlformats.org/drawingml/2006/main', 'blip')->item(0);
	$link = $dom->getElementsByTagNameNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'hyperlink')->item(0);

	pg_assert_true(($blip !== null) && $blip->hasAttributeNS($r, 'embed'), 'the picture names its part by r:embed');
	pg_assert_true(($link !== null) && $link->hasAttributeNS($r, 'id'), 'the link names its address by r:id');
}
