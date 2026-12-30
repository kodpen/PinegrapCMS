<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pictures a translated page's head names: the JSON-LD image
 * and the share picture follow the language's drawn picture as the page
 * itself does, with that picture's own width and height, the 1,440 px share
 * copy asked by that picture's width, a picture with no drawn row kept, the
 * custom structured data left alone, and no query added.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function picture_translation_data_hosts()
{
	return array('example.com' => true);
}

// A page's head with a share picture and one JSON-LD block, as
// get_page_content.php writes them, and a body.
function picture_translation_data_page($data, $body = '', $size = array(1440, 756), $url = 'https://example.com/cover.jpg?w=1440')
{
	return '<head>' . "\n" . '        <meta property="og:image" content="' . $url . '">' . "\n"
		. ($size ? '        <meta property="og:image:width" content="' . $size[0] . '">' . "\n" . '        <meta property="og:image:height" content="' . $size[1] . '">' . "\n" : '')
		. '<script type="application/ld+json">' . pg_jsonld_script_json($data) . '</script>' . "\n" . '</head><body>' . $body . '</body>';
}

// The files row of cover.jpg with a Turkish picture.
function picture_translation_data_row($more = array())
{
	return $more + array('id' => '1', 'name' => 'cover.jpg', 'folder' => '5', 'attachment' => '0', 'state' => '1', 'drawn_at' => '42',
		'picture' => 'cover-tr.jpg', 'picture_width' => '1080', 'picture_height' => '1350', 'has_uses' => '1');
}

// The pass over a page with the given rows; the statements asked go to $calls.
function picture_translation_data_apply($html, $rows, &$calls = array())
{
	$calls = array();

	return pg_picture_tr_page_apply($html, 'tr', '/', picture_translation_data_hosts(), false, function ($sql) use ($rows, &$calls) {
		$calls[] = $sql;

		return (strpos($sql, 'SELECT') === 0) ? $rows : true;
	});
}

// The first JSON-LD block of a page.
function picture_translation_data_block($html)
{
	preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html, $m);

	return json_decode($m[1], true);
}

function picture_translation_data_cover()
{
	return array('@type' => 'ImageObject', 'url' => 'https://example.com/cover.jpg?w=1440', 'width' => 1440, 'height' => 756);
}

// An article's block and its share picture name the language's picture with
// that picture's size; it is narrower than 1,440 px, so no copy is asked.
function test_picture_translation_data_article()
{
	$html = picture_translation_data_page(array('@type' => 'BlogPosting', 'headline' => 'A < B & C', 'image' => picture_translation_data_cover()));
	$out = picture_translation_data_apply($html, array(picture_translation_data_row()), $calls);

	pg_assert_same(array('@type' => 'ImageObject', 'url' => 'https://example.com/cover-tr.jpg?v=42', 'width' => 1080, 'height' => 1350),
		picture_translation_data_block($out)['image'], 'the JSON-LD image');
	pg_assert_contains('<meta property="og:image" content="https://example.com/cover-tr.jpg?v=42">', $out, 'the share picture');
	pg_assert_contains('<meta property="og:image:width" content="1080">' . "\n" . '        <meta property="og:image:height" content="1350">', $out, 'its size');
	pg_assert_contains('A \u003C B \u0026 C', $out, 'the block is written as Pinegrap writes it');
	pg_assert_same(1, count($calls), 'one query');
}

// Only a drawn row is named: a waiting or out of date one, a picture not in
// the source's folder and a picture with no row keep the page as it was.
function test_picture_translation_data_only_drawn()
{
	$html = picture_translation_data_page(array('@type' => 'BlogPosting', 'image' => picture_translation_data_cover()), '<img src="/cover.jpg">');

	foreach (array(
		'waiting' => array('state' => '0'),
		'out of date' => array('state' => '2'),
		'not in the folder of its source' => array('picture' => null),
		'no row' => array('state' => null, 'picture' => null, 'has_uses' => null),
	) as $label => $row) {
		pg_assert_same($html, picture_translation_data_apply($html, array(picture_translation_data_row($row))), $label);
	}
}

// The 1,440 px copy follows the language picture's own width, and is never
// asked of an attachment or a file get_file.php makes no copies of.
function test_picture_translation_data_share_copy()
{
	$html = picture_translation_data_page(array('image' => picture_translation_data_cover()));
	$wide = array('picture_width' => '2880', 'picture_height' => '1000');
	$out = picture_translation_data_apply($html, array(picture_translation_data_row($wide)));

	pg_assert_same(array('@type' => 'ImageObject', 'url' => 'https://example.com/cover-tr.jpg?w=1440&v=42', 'width' => 1440, 'height' => 500),
		picture_translation_data_block($out)['image'], 'a wider picture at its copy');
	pg_assert_contains('content="https://example.com/cover-tr.jpg?w=1440&amp;v=42"', $out, 'the share picture, in an attribute');
	pg_assert_contains('og:image:height" content="500"', $out, 'the copy\'s height');

	$small = picture_translation_data_page(array('image' => array('@type' => 'ImageObject', 'url' => 'https://example.com/cover.jpg', 'width' => 800, 'height' => 400)), '', array(800, 400), 'https://example.com/cover.jpg');
	pg_assert_same('https://example.com/cover-tr.jpg?w=1440&v=42', picture_translation_data_block(picture_translation_data_apply($small, array(picture_translation_data_row($wide))))['image']['url'], 'a narrow source, a wide picture');

	foreach (array('an attachment' => array('attachment' => '1'), 'no copies of its type' => array('picture' => 'cover-tr.avif')) as $label => $row) {
		$image = picture_translation_data_block(picture_translation_data_apply($html, array(picture_translation_data_row($row + $wide))))['image'];
		pg_assert_false(strpos($image['url'], 'w=1440'), $label);
		pg_assert_same(2880, $image['width'], $label . ', its full width');
	}
}

// A picture that was not measured goes out without a size, never with the
// source's.
function test_picture_translation_data_unmeasured()
{
	$html = picture_translation_data_page(array('image' => picture_translation_data_cover()));
	$out = picture_translation_data_apply($html, array(picture_translation_data_row(array('picture_width' => null, 'picture_height' => null))));

	pg_assert_same(array('@type' => 'ImageObject', 'url' => 'https://example.com/cover-tr.jpg?v=42'), picture_translation_data_block($out)['image'], 'the JSON-LD image');
	pg_assert_contains('content="https://example.com/cover-tr.jpg?v=42">', $out, 'the share picture');
	pg_assert_false(strpos($out, 'og:image:width'), 'no width');
	pg_assert_false(strpos($out, 'og:image:height'), 'no height');
}

// A product's pictures: one address, or a list of addresses and
// ImageObjects with a caption; a variant's inside the block as well.
function test_picture_translation_data_product()
{
	$row = picture_translation_data_row();
	$page = function ($data) use ($row) {
		return picture_translation_data_block(picture_translation_data_apply(picture_translation_data_page($data, '', null, 'https://example.com/cover.jpg'), array($row)));
	};

	pg_assert_same('https://example.com/cover-tr.jpg?v=42', $page(array('@type' => 'Product', 'image' => 'https://example.com/cover.jpg'))['image'], 'one address');
	pg_assert_same(array('https://example.com/cover-tr.jpg?v=42', array('@type' => 'ImageObject', 'url' => 'https://example.com/cover-tr.jpg?v=42', 'caption' => 'Front'), 'https://example.com/other.jpg', 'https://cdn.example.net/cover.jpg'),
		$page(array('image' => array('https://example.com/cover.jpg', array('@type' => 'ImageObject', 'url' => 'https://example.com/cover.jpg', 'caption' => 'Front'), 'https://example.com/other.jpg', 'https://cdn.example.net/cover.jpg')))['image'], 'a list');
	pg_assert_same('https://example.com/cover-tr.jpg?v=42', $page(array('hasVariant' => array(array('image' => 'https://example.com/cover.jpg'))))['hasVariant'][0]['image'], 'a variant');
	pg_assert_same('https://example.com/cover-tr.jpg?v=42', $page(array('@graph' => array(array('primaryImageOfPage' => array('url' => 'https://example.com/cover.jpg')))))['@graph'][0]['primaryImageOfPage']['url'], 'primaryImageOfPage');
}

// A logo, the custom structured data, a block written by hand and one in
// the body keep their bytes, beside a block that changes.
function test_picture_translation_data_left_alone()
{
	$keep = array(
		'<script type="application/ld+json">{"@type":"Organization","logo":"https://example.com/cover.jpg"}</script>',
		"\n<!-- Start Custom Structured Data -->\n" . '<script type="application/ld+json">{"image":"https://example.com/cover.jpg"}</script>' . "\n<!-- End Custom Structured Data -->",
		'<script type="application/ld+json">{ "image": "https://example.com/cover.jpg" }</script>',
		'<script type="application/ld+json">{"image":</script>',
	);
	$body = '<script type="application/ld+json">{"image":"https://example.com/cover.jpg"}</script>';
	$html = '<head>' . implode('', $keep) . '<script type="application/ld+json">{"image":"https://example.com/cover.jpg","offers":{}}</script></head><body><img src="/cover.jpg">' . $body . '</body>';
	$out = picture_translation_data_apply($html, array(picture_translation_data_row()));

	pg_assert_same('<head>' . implode('', $keep) . '<script type="application/ld+json">{"image":"https://example.com/cover-tr.jpg?v=42","offers":{}}</script></head><body><img src="/cover-tr.jpg?v=42">' . $body . '</body>', $out, 'only Pinegrap\'s own block');
}

// A name only the structured data gives joins the page's one query, asks
// none by itself and gets no waiting row.
function test_picture_translation_data_no_query_of_its_own()
{
	$block = '<head><script type="application/ld+json">{"image":["https://example.com/cover.jpg","https://example.com/new.jpg"]}</script></head>';
	$new = array('id' => '7', 'name' => 'new.jpg', 'folder' => '5', 'state' => null, 'picture' => null, 'has_uses' => '1');

	pg_assert_same($block, picture_translation_data_apply($block, array(picture_translation_data_row()), $calls), 'a page that shows no picture');
	pg_assert_same(0, count($calls), 'no query');

	$out = picture_translation_data_apply($block . '<img src="/seen.jpg">', array(picture_translation_data_row(), $new), $calls);
	pg_assert_same(1, count($calls), 'one query, no waiting row');
	pg_assert_contains("'seen.jpg','cover.jpg','new.jpg'", str_replace(' ', '', $calls[0]), 'every name in it');
	pg_assert_contains('cover-tr.jpg?v=42', $out, 'the block follows');

	picture_translation_data_apply($block . '<img src="/new.jpg">', array($new), $calls);
	pg_assert_same(2, count($calls), 'a picture the page shows still gets its waiting row');
}

// A cover taken from a rich text is written with a doubled slash
// (https://host//name.jpg); it is the same picture.
function test_picture_translation_data_doubled_slash()
{
	$html = picture_translation_data_page(array('image' => array('@type' => 'ImageObject', 'url' => 'https://example.com//cover.jpg')), '', null, 'https://example.com//cover.jpg');
	$out = picture_translation_data_apply($html, array(picture_translation_data_row()));

	pg_assert_same('https://example.com/cover-tr.jpg?v=42', picture_translation_data_block($out)['image']['url'], 'the JSON-LD image');
	pg_assert_contains('og:image" content="https://example.com/cover-tr.jpg?v=42"', $out, 'the share picture');
	pg_assert_same('', pg_picture_tr_url_name('https://example.com/folder/cover.jpg', '/', picture_translation_data_hosts()), 'a folder is still no picture');
}

// Every tag that carries the picture's address turns with og:image, a
// twitter:image typed into a page's meta tags too.
function test_picture_translation_data_twitter_image()
{
	foreach (array('name="twitter:image"', 'property="twitter:image"', 'name="twitter:image:src"') as $attribute) {
		$html = '<head><meta property="og:image" content="https://example.com/cover.jpg"><meta ' . $attribute . ' content="https://example.com/cover.jpg"></head>';

		pg_assert_same(str_replace('cover.jpg', 'cover-tr.jpg?v=42', $html), picture_translation_data_apply($html, array(picture_translation_data_row())), $attribute);
		pg_assert_same($html, picture_translation_data_apply($html, array(picture_translation_data_row(array('state' => '2')))), $attribute . ', out of date');
	}

	$text = '<head><meta name="twitter:title" content="/cover.jpg"><meta property="og:image" content="/cover.jpg"></head>';
	pg_assert_contains('twitter:title" content="/cover.jpg"', picture_translation_data_apply($text, array(picture_translation_data_row())), 'another meta stays');
}
