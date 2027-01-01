<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pure parts of a content import's media path in
 * includes/import/media.php: the address an <img> shows, the rewrite to the
 * stored file, the full-size picture of a WordPress size variant, the
 * offered file name and the refusal of a fetch over the cap.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/import/media.php');

function test_import_media_normal()
{
	pg_assert_same('https://old.example/a.jpg', pg_import_media_normal('http://old.example/a.jpg'), 'http asked over https');
	pg_assert_same('https://old.example/a.jpg', pg_import_media_normal('//old.example/a.jpg#top'), 'protocol-relative, fragment dropped');
	pg_assert_same('https://old.example/a.jpg?x=1&y=2', pg_import_media_normal('https://old.example/a.jpg?x=1&amp;y=2'), 'entities decoded');
	pg_assert_same('', pg_import_media_normal('data:image/gif;base64,R0lGOD'), 'data');
	pg_assert_same('', pg_import_media_normal('/wp-content/a.jpg'), 'relative');
	pg_assert_same('', pg_import_media_normal('javascript:alert(1)'), 'script');
}

function test_import_media_original()
{
	pg_assert_same('https://old.example/up/photo.jpg', pg_import_media_original('https://old.example/up/photo-300x200.jpg'), 'size variant');
	pg_assert_same('https://old.example/up/photo.jpg?v=2', pg_import_media_original('https://old.example/up/photo-scaled.jpg?v=2'), 'scaled, query kept');
	pg_assert_same('', pg_import_media_original('https://old.example/up/photo.jpg'), 'no variant');
}

function test_import_media_img_sources()
{
	$html = '<p>One <img src="http://old.example/a-150x150.jpg" srcset="http://old.example/a-150x150.jpg 150w, http://old.example/a.jpg 900w" alt="A"></p>'
		. '<img class="lazy" src="data:image/gif;base64,R0lGODlhAQABAAAAACw=" data-src="https://old.example/b.png">'
		. '<img srcset="//cdn.example/c.jpg 1x, //cdn.example/c@2x.jpg 2x">'
		. '<img src="/local.jpg"><IMG SRC=\'https://old.example/a-150x150.jpg\'/>';

	pg_assert_same(array(
		'https://old.example/a-150x150.jpg',
		'https://old.example/b.png',
		'https://cdn.example/c@2x.jpg',
	), pg_import_media_img_sources($html), 'sources');
}

function test_import_media_rewrite()
{
	$html = '<p>One <img class="size-medium" src="http://old.example/a-150x150.jpg" srcset="http://old.example/a.jpg 900w" sizes="(max-width: 150px) 100vw" alt="A &amp; B" width="150"></p>'
		. '<img data-src="https://old.example/b.png" src="data:image/gif;base64,R0lGOD" class="lazy" />'
		. '<img src="https://other.example/x.jpg" alt="kept">';

	$map = array(
		'https://old.example/a-150x150.jpg' => '/a.jpg',
		'https://old.example/b.png'         => '/b[1].png',
	);

	pg_assert_same(
		'<p>One <img src="/a.jpg" class="size-medium" alt="A &amp; B" width="150"></p>'
		. '<img src="/b[1].png" class="lazy" />'
		. '<img src="https://other.example/x.jpg" alt="kept">',
		pg_import_media_rewrite($html, $map),
		'rewritten');

	pg_assert_same($html, pg_import_media_rewrite($html, array()), 'nothing to rewrite');
}

function test_import_media_name()
{
	pg_assert_same('my photo.jpg', pg_import_media_name('https://old.example/up/my%20photo.jpg?x=1'), 'decoded last segment');
	pg_assert_same('image.png', pg_import_media_name('https://old.example/image', 'image/png; charset=binary'), 'extension from the type');
	pg_assert_same('file', pg_import_media_name('https://old.example/'), 'no segment');
}

function test_import_media_refusal_cap()
{
	$max = 1048576;
	$ok = array('ok' => true, 'status' => 200, 'received' => 2048, 'capped' => false, 'write_failed' => false, 'content_type' => 'image/jpeg');

	pg_assert_same('', pg_import_media_refusal($ok, $max, true), 'kept');

	$capped = array('ok' => false, 'status' => 200, 'received' => $max, 'capped' => true, 'error' => 'Failure writing output') + $ok;
	pg_assert_true(pg_import_media_refusal($capped, $max, true) !== '', 'over the cap');

	pg_assert_true(pg_import_media_refusal(array('ok' => false, 'status' => 404) + $ok, $max, false) !== '', 'not found');
	pg_assert_true(pg_import_media_refusal(array('received' => 0) + $ok, $max, false) !== '', 'empty');
	pg_assert_true(pg_import_media_refusal(array('content_type' => 'text/html') + $ok, $max, true) !== '', 'no picture for an img');
	pg_assert_same('', pg_import_media_refusal(array('content_type' => 'application/pdf') + $ok, $max, false), 'an attachment of any type');
}

// The bytes say what a picture is: an error page called .jpg is none.
function test_import_media_kind()
{
	foreach (array(
		'jpg'  => "\xFF\xD8\xFF\xE0\0\x10JFIF",
		'png'  => "\x89PNG\r\n\x1A\n\0\0\0\rIHDR",
		'gif'  => 'GIF89a',
		'webp' => "RIFF\x10\0\0\0WEBPVP8 ",
		'avif' => "\0\0\0\x20ftypmif1\0\0\0\0mif1avifmiaf",
		'heic' => "\0\0\0\x18ftypheic\0\0\0\0mif1heic",
		'tif'  => "II*\0\x08\0\0\0",
	) as $kind => $head) {
		pg_assert_same($kind, pg_import_media_kind($head), $kind);
	}

	pg_assert_same('svg', pg_import_media_kind("\xEF\xBB\xBF<?xml version=\"1.0\"?>\n<!-- Logo -->\n<!DOCTYPE svg PUBLIC \"-//W3C//DTD SVG 1.1//EN\" \"x\">\n<svg xmlns=\"x\">"), 'svg');
	pg_assert_same('', pg_import_media_kind("<!DOCTYPE html>\n<html><body><svg></svg></body></html>"), 'a page with a drawing in it');
	pg_assert_same('', pg_import_media_kind('<?php echo 1;'), 'a script');
	pg_assert_same('', pg_import_media_kind("\0\0\0\x18ftypisom\0\0\0\0mp41"), 'a film');
	pg_assert_same('', pg_import_media_kind(''), 'nothing');
}

function test_import_media_kind_name()
{
	pg_assert_same('photo.webp', pg_import_media_kind_name('photo.jpg', 'webp'), 'a WebP called .jpg');
	pg_assert_same('photo.JPEG', pg_import_media_kind_name('photo.JPEG', 'jpg'), 'the same kind keeps its name');
	pg_assert_same('image.jpg', pg_import_media_kind_name('image.php', 'jpg'), 'a script that answers a picture');
	pg_assert_same('sku-1.5.png', pg_import_media_kind_name('sku-1.5', 'png'), 'a dot in the name');
	pg_assert_same('file.gif', pg_import_media_kind_name('.php', 'gif'), 'nothing left');
}

// The content import, a product's picture and the supplier feed ask the one
// rule: the bytes name the kind.
function test_import_media_picture_by_its_bytes()
{
	$temp = tempnam(sys_get_temp_dir(), 'pgm');

	file_put_contents($temp, '<svg xmlns="http://www.w3.org/2000/svg"/>');
	pg_assert_same(array('mug.svg', ''), pg_import_media_picture($temp, 'mug.jpg', pg_product_picture_kinds()), 'a drawing, as an upload takes it');

	file_put_contents($temp, '<!DOCTYPE html><title>Not found</title>');
	list(, $refusal) = pg_import_media_picture($temp, 'mug.jpg', pg_product_picture_kinds());
	pg_assert_true($refusal !== '', 'a page named .jpg');

	file_put_contents($temp, "II*\0" . str_repeat("\0", 60));
	list(, $refusal) = pg_import_media_picture($temp, 'mug.jpg', pg_product_picture_kinds());
	pg_assert_true($refusal !== '', 'a kind not every browser shows');

	unlink($temp);

	$feed = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/supplier_feed_drafts.php');
	pg_assert_true(strpos($feed, 'pg_import_media_store(') !== false, 'the feed fetches by the function that asks it');
	pg_assert_true(strpos($feed, 'pg_curl_run(') === false, 'and has no request of its own');
}

// Each address a site sends to is asked, and checked, as one of its own.
function test_import_media_redirect()
{
	$answer = array('status' => 302, 'redirect' => 'http://cdn.example.co.uk/a.jpg?w=1&copy=2');

	pg_assert_same('https://cdn.example.co.uk/a.jpg?w=1&copy=2', pg_import_media_redirect($answer, 0), 'followed over https');
	pg_assert_same('', pg_import_media_redirect($answer, 3), 'three times at most');
	pg_assert_same('', pg_import_media_redirect(array('status' => 200) + $answer, 0), 'an answer');
	pg_assert_same('', pg_import_media_redirect(array('status' => 302, 'redirect' => 'ftp://cdn.example.co.uk/a.jpg'), 0), 'no web address');
	pg_assert_same('', pg_import_media_redirect(array('status' => 304, 'redirect' => ''), 0), 'nowhere');
}

function test_import_media_again()
{
	pg_assert_true(pg_import_media_again(array('ok' => false, 'errno' => 28, 'error' => 'Timed out')), 'no answer');
	pg_assert_true(pg_import_media_again(array('ok' => false, 'errno' => 0, 'error' => 'The address does not resolve.')), 'no such name now');
	pg_assert_true(pg_import_media_again(array('ok' => true, 'errno' => 0, 'status' => 429)), 'busy');
	pg_assert_true(pg_import_media_again(array('ok' => true, 'errno' => 0, 'status' => 503)), 'broken');
	pg_assert_true(!pg_import_media_again(array('ok' => true, 'errno' => 0, 'status' => 404)), 'not there');
	pg_assert_true(!pg_import_media_again(array('ok' => false, 'errno' => 23, 'capped' => true)), 'too large');
	pg_assert_true(!pg_import_media_again(array('ok' => false, 'errno' => 0, 'error' => 'That address is inside this network and is not called.')), 'a private address');
}

function test_import_page_name()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/import/write_page.php');

	pg_assert_same('about-us', pg_import_page_name(array('title' => 'About', 'data' => array('slug' => 'about-us'))), 'slug');
	pg_assert_same('hakkimizda', pg_import_page_name(array('title' => 'Hakkımızda', 'data' => array('slug' => ''))), 'title');
	pg_assert_same('page', pg_import_page_name(array('title' => '', 'data' => array())), 'nothing');
}

// Undo keeps a page the pages screen's delete refuses (it took form
// submissions after the import) and names it; it never counts it removed.
function test_import_page_unwrite_answer()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/import/write_page.php');

	pg_assert_same(true, pg_import_page_unwrite_answer(array('status' => 'success', 'message' => ''), 'about'), 'deleted');
	pg_assert_same(array('kept' => 'contact'), pg_import_page_unwrite_answer(array('status' => 'error', 'message' => 'Has submissions'), 'contact'), 'refused');
	pg_assert_same(true, pg_import_page_unwrite_answer(null, 'gone'), 'no answer');
}

// The report's line of a record: how many, why, and which, never cut inside
// an address.
function test_import_media_notes_line()
{
	pg_assert_same('', pg_import_media_notes_line(array()), 'nothing stayed');

	$line = pg_import_media_notes_line(array('https://old.example/a.jpg' => 'Gone.', 'https://old.example/b.jpg' => 'Too large.', 'https://old.example/c.jpg' => 'Gone.'));
	pg_assert_contains(': 3.', $line, 'how many');
	pg_assert_contains("\nGone.\nhttps://old.example/a.jpg\nhttps://old.example/c.jpg\nToo large.\nhttps://old.example/b.jpg", $line, 'each reason once');

	$notes = array();

	for ($i = 100; $i < 140; $i++) {
		$notes['https://old.example/wp-content/uploads/2024/05/a-long-name-of-a-picture-' . $i . '.jpg'] = 'Gone.';
	}

	$line = pg_import_media_notes_line($notes);
	pg_assert_true(mb_strlen($line) <= PG_IMPORT_REASON_LENGTH, 'the report holds it whole');
	pg_assert_contains(': 40.', $line, 'all are counted');
	pg_assert_same(1, preg_match('/\.jpg\n[^ ]+ (\d+) [^ ]+\.$/u', $line, $rest), 'the rest as a number');
	pg_assert_same(40, substr_count($line, 'https://') + (int) $rest[1], 'none is lost');
}
