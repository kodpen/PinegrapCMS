<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the PDF merger (includes/fn/pdf_merge.php): pages of several
 * documents in one, in order, with what a page inherits from its page tree
 * copied onto it, objects kept in object streams, and documents that cannot
 * be read left out. The documents are written here by hand, plus one dompdf
 * renders.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A document from object bodies (number => body), a classic xref table.
function pdf_merge_test_document($objects, $root)
{
	$out = "%PDF-1.4\n";
	$offsets = array();

	foreach ($objects as $number => $body) {
		$offsets[$number] = strlen($out);
		$out .= $number . " 0 obj\n" . $body . "\nendobj\n";
	}

	$xref = strlen($out);
	$out .= "xref\n0 " . (max(array_keys($objects)) + 1) . "\n0000000000 65535 f \n";

	for ($number = 1; $number <= max(array_keys($objects)); $number++) {
		$out .= sprintf('%010d 00000 n ', isset($offsets[$number]) ? $offsets[$number] : 0) . "\n";
	}

	return $out . "trailer\n<< /Size " . (max(array_keys($objects)) + 1) . " /Root " . $root . " 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
}

// One page, its content stream holding the word "endobj" and its own size.
function pdf_merge_test_one()
{
	$content = "BT /F1 12 Tf 10 10 Td (endobj ONE) Tj ET";

	return pdf_merge_test_document(array(
		1 => "<< /Type /Catalog /Pages 2 0 R >>",
		2 => "<< /Type /Pages /Kids [3 0 R] /Count 1 >>",
		3 => "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 283 425] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>",
		4 => "<< /Length " . strlen($content) . " >>\nstream\n" . $content . "\nendstream",
		5 => "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>",
	), 1);
}

// Two pages under a nested tree that gives them their size and resources;
// the page tree itself sits in a compressed object stream.
function pdf_merge_test_two()
{
	$inner = array(
		2 => "<< /Type /Pages /Kids [6 0 R] /Count 2 /MediaBox [0 0 298 421] /Resources << /Font << /F1 7 0 R >> >> >>",
		6 => "<< /Type /Pages /Parent 2 0 R /Kids [3 0 R 4 0 R] /Count 2 /Rotate 90 >>",
	);
	$header = '';
	$body = '';

	foreach ($inner as $number => $text) {
		$header .= $number . ' ' . strlen($body) . ' ';
		$body .= $text . "\n";
	}

	$stream = gzcompress($header . $body);
	$page = "BT /F1 12 Tf 10 10 Td (TWO) Tj ET";

	return pdf_merge_test_document(array(
		1 => "<< /Type /Catalog /Pages 2 0 R >>",
		3 => "<< /Type /Page /Parent 6 0 R /Contents 5 0 R >>",
		4 => "<< /Type /Page /Parent 6 0 R /Contents 5 0 R /MediaBox [0 0 100 100] >>",
		5 => "<< /Length " . strlen($page) . " >>\nstream\n" . $page . "\nendstream",
		7 => "<< /Type /Font /Subtype /Type1 /BaseFont /Courier >>",
		8 => "<< /Type /ObjStm /N 2 /First " . strlen($header) . " /Filter /FlateDecode /Length " . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream",
	), 1);
}

// The merged file read back: its pages in order, each with its dictionary.
function pdf_merge_test_pages($pdf)
{
	$document = pg_pdf_parse($pdf);
	pg_assert_true($document !== null, 'the merged file reads');

	return array_map(function ($number) use ($document) {
		return $document['objects'][$number];
	}, pg_pdf_page_numbers($document));
}

function test_pdf_merge_keeps_every_page_in_order()
{
	$merged = pg_pdf_merge(array(pdf_merge_test_one(), pdf_merge_test_two(), pdf_merge_test_one()));
	$pages = pdf_merge_test_pages($merged);

	pg_assert_same(4, count($pages), 'four pages');
	pg_assert_same(0, strpos($merged, '%PDF-'), 'a PDF');
	pg_assert_true(pg_label_document_valid($merged, 'pdf'), 'a label document');
	pg_assert_same(1, preg_match('#/MediaBox \[0 0 283 425\]#', $pages[0]), 'first page keeps its size');
	pg_assert_same(1, preg_match('#/MediaBox \[0 0 298 421\]#', $pages[1]), 'inherited size copied on');
	pg_assert_same(1, preg_match('#/Rotate 90#', $pages[1]), 'inherited rotation copied on');
	pg_assert_same(1, preg_match('#/Resources#', $pages[1]), 'inherited resources copied on');
	pg_assert_same(1, preg_match('#/MediaBox \[0 0 100 100\]#', $pages[2]), 'own size wins');
	pg_assert_same(0, preg_match('#/MediaBox \[0 0 298 421\]#', $pages[2]), 'and is not doubled');
	pg_assert_same(1, preg_match('#/MediaBox \[0 0 283 425\]#', $pages[3]), 'third document');

	foreach ($pages as $index => $page) {
		pg_assert_same(1, preg_match_all('#/Parent\s+\d+\s+0\s+R#', $page), 'one parent on page ' . $index);
	}

	pg_assert_true(strpos($merged, '(endobj ONE)') !== false, 'stream content kept whole');
	pg_assert_true(strpos($merged, '/ObjStm') === false, 'object streams unpacked');
}

// A document whose page tree lists its pages in another order than the
// objects stand in the file keeps the page tree's order.
function test_pdf_merge_keeps_the_page_tree_order()
{
	$one = "BT /F1 12 Tf 10 10 Td (PAGE ONE) Tj ET";
	$two = "BT /F1 12 Tf 10 10 Td (PAGE TWO) Tj ET";
	$pdf = pdf_merge_test_document(array(
		1 => "<< /Type /Catalog /Pages 2 0 R >>",
		2 => "<< /Type /Pages /Kids [4 0 R 3 0 R] /Count 2 /MediaBox [0 0 100 100] >>",
		3 => "<< /Type /Page /Parent 2 0 R /Contents 6 0 R >>",
		4 => "<< /Type /Page /Parent 2 0 R /Contents 5 0 R >>",
		5 => "<< /Length " . strlen($one) . " >>\nstream\n" . $one . "\nendstream",
		6 => "<< /Length " . strlen($two) . " >>\nstream\n" . $two . "\nendstream",
	), 1);

	$merged = pg_pdf_merge(array($pdf, pdf_merge_test_one()));
	$document = pg_pdf_parse($merged);
	$texts = array();

	foreach (pg_pdf_page_numbers($document) as $number) {
		preg_match('#/Contents\s+(\d+)\s+0\s+R#', $document['objects'][$number], $match);
		preg_match('#\((PAGE ONE|PAGE TWO|endobj ONE)\)#', $document['objects'][(int) $match[1]], $text);
		$texts[] = $text[1];
	}

	pg_assert_same(array('PAGE ONE', 'PAGE TWO', 'endobj ONE'), $texts, 'pages in page tree order, documents in the order given');
}

// Every reference points at an object the file has, and the xref table
// points at each object's first byte.
function test_pdf_merge_references_and_xref_agree()
{
	$merged = pg_pdf_merge(array(pdf_merge_test_two(), pdf_merge_test_one()));

	preg_match('#startxref\s+(\d+)#', $merged, $match);
	$xref = (int) $match[1];
	pg_assert_same('xref', substr($merged, $xref, 4), 'startxref points at the table');

	preg_match_all('#^(\d{10}) 00000 n #m', substr($merged, $xref), $entries);

	foreach ($entries[1] as $index => $offset) {
		pg_assert_same(($index + 1) . ' 0 obj', substr($merged, (int) $offset, strlen(($index + 1) . ' 0 obj')), 'object ' . ($index + 1));
	}

	preg_match_all('#(\d+) 0 R#', $merged, $references);

	foreach (array_unique($references[1]) as $number) {
		pg_assert_true((int) $number >= 1 && (int) $number <= count($entries[1]), 'reference ' . $number . ' resolves');
	}
}

// What cannot be read is left out and said so; nothing readable gives ''.
function test_pdf_merge_leaves_out_what_it_cannot_read()
{
	$encrypted = str_replace('/Root 1 0 R', '/Root 1 0 R /Encrypt 9 0 R', pdf_merge_test_one());
	$skipped = array();
	$merged = pg_pdf_merge(array('not a pdf', pdf_merge_test_one(), $encrypted, ''), $skipped);

	pg_assert_same(1, count(pdf_merge_test_pages($merged)), 'the readable one');
	pg_assert_same(array(0, 2, 3), $skipped, 'the others named by position');
	pg_assert_same('', pg_pdf_merge(array('not a pdf')), 'nothing readable');
	pg_assert_same('', pg_pdf_merge(array()), 'nothing at all');
}

// A document from the bundled renderer, the way the note page is made.
function test_pdf_merge_takes_a_dompdf_document()
{
	$rendered = pg_privacy_export_pdf('<meta charset="utf-8"><p>Kargo etiketi</p>');

	if (!is_string($rendered)) {
		return;
	}

	pg_assert_same(3, count(pdf_merge_test_pages(pg_pdf_merge(array($rendered, pdf_merge_test_two())))), 'one and two pages');
}

// Compressed stream data may end in a CR or LF byte of its own: only the
// one end-of-line before "endstream" is cut, so the object stream still
// inflates and the pages it holds are not lost.
function test_pdf_merge_keeps_an_object_stream_ending_in_a_line_byte()
{
	foreach (array("\n", "\r") as $byte) {
		$stream = '';

		for ($pad = 0; $pad < 100000; $pad++) {
			$text = "2 0 << /Type /Pages /Kids [3 0 R] /Count 1 /MediaBox [0 0 283 425] /Pad (" . $pad . ") >>\n";
			$stream = gzcompress($text);

			if (substr($stream, -1) === $byte) {
				break;
			}
		}

		pg_assert_same($byte, substr($stream, -1), 'a stream ending in ' . bin2hex($byte));
		pg_assert_same($text, pg_pdf_stream_data("<< /Filter /FlateDecode /Length " . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream"), 'inflated whole');
		pg_assert_same($text, pg_pdf_stream_data("<< /Filter /FlateDecode /Length 12 0 R >>\nstream\n" . $stream . "\r\nendstream"), 'inflated whole without a direct length');

		$page = "BT /F1 12 Tf 10 10 Td (LINE) Tj ET";
		$pdf = pdf_merge_test_document(array(
			1 => "<< /Type /Catalog /Pages 2 0 R >>",
			3 => "<< /Type /Page /Parent 2 0 R /Contents 4 0 R >>",
			4 => "<< /Length " . strlen($page) . " >>\nstream\n" . $page . "\nendstream",
			5 => "<< /Type /ObjStm /N 1 /First 4 /Filter /FlateDecode /Length " . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream",
		), 1);
		$skipped = array();
		$merged = pg_pdf_merge(array($pdf), $skipped);

		pg_assert_same(array(), $skipped, 'not left out');
		pg_assert_same(1, count(pdf_merge_test_pages($merged)), 'its page kept');
	}
}

// An incremental update may write a changed object into a new object
// stream: that later copy replaces the plain one the file began with.
function test_pdf_merge_takes_the_later_copy_from_an_object_stream()
{
	$stream = gzcompress("3 0 << /Type /Page /Parent 2 0 R /MediaBox [0 0 500 500] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>\n");
	$update = "6 0 obj\n<< /Type /ObjStm /N 1 /First 4 /Filter /FlateDecode /Length " . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream\nendobj\n"
		. "7 0 obj\n<< /Type /XRef /Size 8 /Root 1 0 R /W [1 4 2] /Length 0 >>\nstream\n\nendstream\nendobj\nstartxref\n0\n%%EOF\n";
	$pages = pdf_merge_test_pages(pg_pdf_merge(array(pdf_merge_test_one() . $update)));

	pg_assert_same(1, count($pages), 'one page');
	pg_assert_same(1, preg_match('#/MediaBox \[0 0 500 500\]#', $pages[0]), 'the updated size');

	// A plain copy written after the object stream still wins.
	$later = "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 600 600] /Contents 4 0 R >>\nendobj\n";
	$pages = pdf_merge_test_pages(pg_pdf_merge(array(pdf_merge_test_one() . $update . $later)));

	pg_assert_same(1, preg_match('#/MediaBox \[0 0 600 600\]#', $pages[0]), 'the last copy');
}

// A nested value ends at its own closing bracket: a hex string just before
// ">>" and brackets inside a literal string do not end it.
function test_pdf_merge_reads_nested_values_around_strings()
{
	pg_assert_same('<</Properties<</MC0<</Metadata<feff0041>>>>>>>', pg_pdf_value('<</Resources<</Properties<</MC0<</Metadata<feff0041>>>>>>>/MediaBox[0 0 9 9]>>', 'Resources'), 'hex string before the end');
	pg_assert_same('<< /Properties << /P0 << /Name (Price >> [TL\\)) >> >> >>', pg_pdf_value('<< /Resources << /Properties << /P0 << /Name (Price >> [TL\\)) >> >> >> >>', 'Resources'), 'brackets in a literal string');
	pg_assert_same('[3 0 R (a]b) 4 0 R]', pg_pdf_value('<< /Kids [3 0 R (a]b) 4 0 R] >>', 'Kids'), 'a bracket in a string in an array');
	pg_assert_same('[(a(b)c) 1]', pg_pdf_value('<< /X [(a(b)c) 1] >>', 'X'), 'balanced parentheses in a string');

	$pdf = pdf_merge_test_document(array(
		1 => "<< /Type /Catalog /Pages 2 0 R >>",
		2 => "<< /Type /Pages /Kids [3 0 R] /Count 1 /MediaBox [0 0 9 9] /Resources <</Properties<</MC0<</Metadata<feff0041>>>>>>> >>",
		3 => "<< /Type /Page /Parent 2 0 R >>",
	), 1);
	$pages = pdf_merge_test_pages(pg_pdf_merge(array($pdf)));

	pg_assert_same(1, substr_count($pages[0], '<</Properties<</MC0<</Metadata<feff0041>>>>>>>'), 'the inherited resources copied whole');
}

// Inherited values are written onto the page as they stand: a backslash
// or a dollar sign in them is not read as a replacement pattern.
function test_pdf_merge_copies_inherited_values_literally()
{
	$resources = '<< /Properties << /P0 << /Name (Price \\\\1 $0 \\0) >> >> >>';
	$pdf = pdf_merge_test_document(array(
		1 => "<< /Type /Catalog /Pages 2 0 R >>",
		2 => "<< /Type /Pages /Kids [3 0 R] /Count 1 /MediaBox [0 0 9 9] /Resources " . $resources . " >>",
		3 => "<< /Type /Page /Parent 2 0 R >>",
	), 1);
	$pages = pdf_merge_test_pages(pg_pdf_merge(array($pdf)));

	pg_assert_same(1, substr_count($pages[0], '/Resources ' . $resources), 'the inherited resources unchanged');
	pg_assert_same(0, strpos($pages[0], '<< /Parent '), 'the page starts with its parent');
}

// A key is read from the dictionary itself, never from a value nested in
// it: the catalog's name tree "/Names << /Pages … >>" is not its page tree,
// and a "/CropBox" inside a page's box colours is not the page's own.
function test_pdf_merge_reads_only_a_dictionary_s_own_keys()
{
	pg_assert_same('2 0 R', pg_pdf_value('<< /Type /Catalog /Names << /Pages 7 0 R >> /Pages 2 0 R >>', 'Pages'), 'the catalog\'s own page tree');
	pg_assert_same('', pg_pdf_value('<< /Type /Pages /Kids [3 0 R] >>', 'Pages'), 'a name value is no key');
	pg_assert_same('', pg_pdf_value('<< /Title (/Rotate 90) /BoxColorInfo << /Rotate 90 >> >>', 'Rotate'), 'nor a string or a nested key');
	pg_assert_same('[0 0 9 9]', pg_pdf_value('<< /Title (a) /ID <0a1b> /Info [(x) <ff>] /MediaBox [0 0 9 9] >>', 'MediaBox'), 'after string values');

	$page = "BT /F1 12 Tf 10 10 Td (NAMED) Tj ET";
	$pdf = pdf_merge_test_document(array(
		1 => "<< /Type /Catalog /Names << /Pages 6 0 R >> /Pages 2 0 R >>",
		2 => "<< /Type /Pages /Kids [3 0 R] /Count 1 /MediaBox [0 0 9 9] /CropBox [1 1 8 8] >>",
		3 => "<< /Type /Page /Parent 2 0 R /Contents 4 0 R /BoxColorInfo << /CropBox << /C [1 0 0] >> >> >>",
		4 => "<< /Length " . strlen($page) . " >>\nstream\n" . $page . "\nendstream",
		6 => "<< /Names [] >>",
	), 1);
	$skipped = array();
	$merged = pg_pdf_merge(array($pdf), $skipped);

	pg_assert_same(array(), $skipped, 'not left out');
	$pages = pdf_merge_test_pages($merged);
	pg_assert_same(1, count($pages), 'its page kept');
	pg_assert_same(1, preg_match('#/CropBox \[1 1 8 8\]#', $pages[0]), 'the inherited crop box copied on');
}

// A page tree node's /Kids may be a reference to the array: such a label
// is merged, not left out.
function test_pdf_merge_follows_an_indirect_kids_array()
{
	$page = "BT /F1 12 Tf 10 10 Td (INDIRECT) Tj ET";
	$pdf = pdf_merge_test_document(array(
		1 => "<< /Type /Catalog /Pages 2 0 R >>",
		2 => "<< /Type /Pages /Kids 6 0 R /Count 1 /MediaBox [0 0 9 9] >>",
		3 => "<< /Type /Page /Parent 2 0 R /Contents 4 0 R >>",
		4 => "<< /Length " . strlen($page) . " >>\nstream\n" . $page . "\nendstream",
		6 => "[3 0 R]",
	), 1);
	$skipped = array();
	$pages = pdf_merge_test_pages(pg_pdf_merge(array($pdf), $skipped));

	pg_assert_same(array(), $skipped, 'not left out');
	pg_assert_same(1, count($pages), 'its page kept');
	pg_assert_same(1, preg_match('#/MediaBox \[0 0 9 9\]#', $pages[0]), 'with its inherited size');
}

// A page tree node's /Type may be left out: readers take a node with /Kids
// as a tree node and one without as a page, and so does the merger.
function test_pdf_merge_takes_tree_nodes_without_a_type()
{
	$page = "BT /F1 12 Tf 10 10 Td (UNTYPED) Tj ET";
	$pdf = pdf_merge_test_document(array(
		1 => "<< /Type /Catalog /Pages 2 0 R >>",
		2 => "<< /Kids [3 0 R 5 0 R] /Count 2 /MediaBox [0 0 9 9] >>",
		3 => "<< /Parent 2 0 R /Contents 4 0 R >>",
		4 => "<< /Length " . strlen($page) . " >>\nstream\n" . $page . "\nendstream",
		5 => "<< /Type /Page /Parent 2 0 R /Contents 4 0 R >>",
	), 1);
	$skipped = array();
	$pages = pdf_merge_test_pages(pg_pdf_merge(array($pdf), $skipped));

	pg_assert_same(array(), $skipped, 'not left out');
	pg_assert_same(2, count($pages), 'both pages kept');
	pg_assert_same(1, preg_match('#/MediaBox \[0 0 9 9\]#', $pages[0]), 'with its inherited size');
}
