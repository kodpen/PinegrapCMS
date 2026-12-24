<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Faults of the SEO structure analysis (seo_structure.php): what the markup
 * rules read as a finding and what they let through.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/seo.php');
require_once(PG_FUNCTIONS_DIR . '/seo_structure.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/a11y.php');

// rel="noreferrer" implies noopener (HTML standard), and the visual editor's
// own check accepts either word: the stored finding must agree with it.
function test_seo_structure_noreferrer_counts_as_noopener()
{
	$findings = pg_seo_analyze_html('<p><a href="https://example.com/" target="_blank" rel="noreferrer">Example site</a></p>', 'fragment');
	pg_assert_true(!isset($findings['link_blank_no_noopener']), 'noreferrer is enough');

	$findings = pg_seo_analyze_html('<p><a href="https://example.com/" target="_blank" rel="nofollow">Example site</a></p>', 'fragment');
	pg_assert_true(isset($findings['link_blank_no_noopener']), 'nofollow alone is still a finding');
}

// An AggregateOffer names its price as lowPrice, and an Offer may give it in
// a priceSpecification: both are a price.
function test_seo_structure_product_offer_price_forms()
{
	$aggregate = '<script type="application/ld+json">{"@type":"Product","name":"A","offers":{"@type":"AggregateOffer","lowPrice":"5.00","highPrice":"9.00","priceCurrency":"TRY","availability":"https://schema.org/InStock"}}</script>';
	pg_assert_true(!isset(pg_seo_analyze_html($aggregate, 'fragment')['product_schema_incomplete']), 'lowPrice is a price');

	$specification = '<script type="application/ld+json">{"@type":"Product","name":"A","offers":{"@type":"Offer","priceSpecification":{"@type":"PriceSpecification","price":"5.00","priceCurrency":"TRY"},"availability":"https://schema.org/InStock"}}</script>';
	pg_assert_true(!isset(pg_seo_analyze_html($specification, 'fragment')['product_schema_incomplete']), 'a price specification is a price');

	$none = '<script type="application/ld+json">{"@type":"Product","name":"A","offers":{"@type":"Offer","availability":"https://schema.org/InStock"}}</script>';
	$findings = pg_seo_analyze_html($none, 'fragment');
	pg_assert_same('price', $findings['product_schema_incomplete']['detail'] ?? '', 'an offer with no price is still a finding');
}

// Menu items, list items and paragraphs written with no whitespace between
// them are separate words: the rendered menus are (</li><li>), and reading
// them as one word undercounted every page and ran words of headings and
// links together.
function test_seo_structure_visible_text_separates_blocks()
{
	$xpath = pg_seo_html_xpath('<div id="t"><ul><li>Home</li><li>About</li></ul><p>One</p><p>Two <b>bold</b>ly<br>three</p><table><tr><td>a</td><td>b</td></tr></table><script>var x;</script></div>');
	$text = pg_seo_visible_text($xpath, $xpath->query('//div[@id="t"]')->item(0));

	pg_assert_same('Home About One Two boldly three a b', $text, 'blocks split words, inline elements do not, scripts are left out');
	pg_assert_same(8, pg_seo_count_words($text), 'eight words');

	$xpath = pg_seo_html_xpath('<h2><span>Spring</span> <span>sale</span></h2>');
	pg_assert_same('Spring sale', pg_seo_visible_text($xpath, $xpath->query('//h2')->item(0)), 'inline text is read as written');
}

// Two breaks in a row are a paragraph faked with <br><br>; breaks with text
// between them are lines (an address, a signature) and no finding.
function test_seo_structure_breaks_between_lines_are_not_stacked()
{
	$findings = pg_seo_analyze_html('<p>Enjoy!<br />Camelback Web Architects<br />Phoenix</p>', 'fragment');
	pg_assert_true(!isset($findings['br_as_paragraph']), 'lines of text');

	$findings = pg_seo_analyze_html('<p>One<br> <!-- gap --> <br>Two<br><br>Three</p>', 'fragment');
	pg_assert_same(2, $findings['br_as_paragraph']['occurrences'] ?? 0, 'whitespace and comments between breaks still stack');
}

// A blank line typed in a rich-text editor is often written <br>&nbsp;<br>:
// a non-breaking space or other Unicode space between two breaks is no text.
function test_seo_structure_breaks_around_unicode_space_stack()
{
	$cases = array(
		'<p>a<br>&nbsp;<br>b</p>' => 'non-breaking space entity',
		"<p>a<br> \u{00A0} <br>b</p>" => 'non-breaking space with spaces',
		'<p>a<br><br>b</p>' => 'two breaks',
		"<p>a<br>\u{2003}\u{3000}\u{FEFF}<br>b</p>" => 'other Unicode spaces',
		'<p>a<br>&nbsp;<!-- gap -->&nbsp;<br>b</p>' => 'non-breaking spaces around a comment',
	);

	foreach ($cases as $html => $label) {
		$findings = pg_seo_analyze_html($html, 'fragment');
		pg_assert_same(1, $findings['br_as_paragraph']['occurrences'] ?? 0, $label);
	}

	$findings = pg_seo_analyze_html('<p>Street&nbsp;1<br>&nbsp;Ankara<br>Turkey</p>', 'fragment');
	pg_assert_true(!isset($findings['br_as_paragraph']), 'text next to a non-breaking space is a line');
}

// Generic link texts are matched with the Turkish dotted and dotless i made
// one letter: mb_strtolower() turns I into i, so "TIKLA" never met "tıkla",
// while a Turkish-only fold (I to ı) would break "CLICK HERE".
function test_seo_structure_generic_anchor_folds_turkish_capitals()
{
	foreach (array('DEVAMINI OKU', 'TIKLA', 'Tıkla', 'READ MORE', 'CLICK HERE', 'İNCELE', 'Daha  Fazla') as $text) {
		$findings = pg_seo_analyze_html('<p><a href="/a">' . $text . '</a></p>', 'fragment');
		pg_assert_true(isset($findings['link_generic_anchor']), $text . ' is a generic link text');
	}

	$findings = pg_seo_analyze_html('<p><a href="/a">KIŞ İNDİRİMİ ÜRÜNLERİ</a></p>', 'fragment');
	pg_assert_true(!isset($findings['link_generic_anchor']), 'a descriptive text is no finding');

	pg_assert_true(pg_seo_is_generic_anchor('TIKLAYIN'), 'the helper folds I to the dotless i');
	pg_assert_true(!pg_seo_is_generic_anchor('Kış koleksiyonu'), 'the helper keeps other texts apart');
}

// A trailing arrow, ellipsis or guillemet is button decoration: "DEVAMINI OKU
// →" is as generic as "DEVAMINI OKU". The SEO structure check, the
// accessibility rule and the visual editor strip the same characters.
function test_seo_structure_generic_anchor_ignores_edge_punctuation()
{
	foreach (array('DEVAMINI OKU →', 'Daha fazla…', 'Read more »', '» Detaylar', 'İncele ›', 'Tıkla:') as $text) {
		$findings = pg_seo_analyze_html('<p><a href="/a">' . $text . '</a></p>', 'fragment');
		pg_assert_true(isset($findings['link_generic_anchor']), $text . ' is a generic link text for SEO');

		$findings = pg_a11y_check_html('<!DOCTYPE html><html lang="tr"><head><title>T</title></head><body><main><a href="/a">' . $text . '</a></main></body></html>');
		pg_assert_true(isset($findings['a11y_link_generic']), $text . ' is a generic link text for accessibility');
	}

	foreach (array('KIŞ İNDİRİMİ →', 'Yeni ürünler »') as $text) {
		pg_assert_true(!pg_seo_is_generic_anchor($text), $text . ' stays descriptive');
	}

	pg_assert_same('daha fazla', pg_seo_fold_anchor_text('  Daha   fazla… '), 'the fold strips the edge characters');

	// The editor's link_generic rule carries a copy of the edge characters.
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_true(strpos($source, '[\\s' . pg_seo_anchor_edge_chars() . ']') !== false, 'the editor strips the same edge characters');
}

function _test_seo_structure_picture_size($src)
{
	return ($src === '/photo.jpg') ? array(1200, 800) : null;
}

// How many pictures the rule counts, and the address it names.
function _test_seo_structure_unsized($html, $mode)
{
	$findings = pg_seo_analyze_html($html, $mode, array('image_size_of' => '_test_seo_structure_picture_size'));

	if (!isset($findings['img_no_dimensions'])) {
		return array(0, '');
	}

	return array($findings['img_no_dimensions']['occurrences'], $findings['img_no_dimensions']['detail']);
}

// A finished page keeps the place of a site picture by itself
// (pg_img_place_html()); only a picture it keeps none for makes the text jump.
function test_seo_structure_picture_with_a_kept_place_is_not_counted()
{
	$page = function ($body) {
		return pg_img_place_html('<!DOCTYPE html><html><head><title>A</title></head><body>' . $body . '</body></html>', '_test_seo_structure_picture_size');
	};

	pg_assert_same(array(0, ''), _test_seo_structure_unsized($page('<img class="img-fluid" src="/photo.jpg" alt="A">'), 'document'), 'a site picture');
	pg_assert_same(array(0, ''), _test_seo_structure_unsized($page('<img src="/photo.jpg" alt="A" style="color:red">'), 'document'), 'beside a style of its own');
	pg_assert_same(array(0, ''), _test_seo_structure_unsized($page('<img src="https://example.com/a.jpg" alt="A" width="4" height="3">'), 'document'), 'both attributes');
	pg_assert_same(array(1, 'https://example.com/a.jpg'), _test_seo_structure_unsized($page('<img src="/photo.jpg" alt="A"><img src="https://example.com/a.jpg" alt="B">'), 'document'), 'an address elsewhere is counted, and named');
	pg_assert_same(array(1, '/unknown.jpg'), _test_seo_structure_unsized($page('<img src="/unknown.jpg" alt="A">'), 'document'), 'a file of unknown size');
	pg_assert_same(array(1, '/photo.jpg'), _test_seo_structure_unsized($page('<img src="/photo.jpg" alt="A" width="300">'), 'document'), 'a width alone');
	pg_assert_same(array(1, '/photo.jpg'), _test_seo_structure_unsized('<html><head></head><body><img src="/photo.jpg" alt="A"></body></html>', 'document'), 'a page the pass left as written');
}

// A product's text, a page's layer and an unsaved draft are read as they are
// written, before the page around them is finished: the picture the page will
// keep the place of is told by its markup and its file.
function test_seo_structure_picture_of_a_fragment_is_read_as_its_page_will_draw_it()
{
	pg_assert_same(array(0, ''), _test_seo_structure_unsized('<p><img src="/photo.jpg" alt="A"></p>', 'fragment'), 'a site picture');
	pg_assert_same(array(1, '/photo.jpg'), _test_seo_structure_unsized('<p><img src="/photo.jpg" alt="A" height="300"></p>', 'fragment'), 'a height alone');
	pg_assert_same(array(2, 'https://example.com/a.jpg'), _test_seo_structure_unsized('<p><img src="https://example.com/a.jpg" alt="A"><img src="/unknown.jpg" alt="B"></p>', 'fragment'), 'elsewhere and unknown');
	pg_assert_same(array(1, '/photo.jpg'), _test_seo_structure_unsized('<picture><source srcset="/b.webp"><img src="/photo.jpg" alt="A"></picture>', 'fragment'), 'a picture element written by hand');
	pg_assert_same(array(0, ''), _test_seo_structure_unsized('<picture data-pg-picture><source srcset="/b.webp"><img src="/photo.jpg" alt="A"></picture>', 'fragment'), 'the one the image writer draws');

	$findings = pg_seo_attribute_sources(
		array('img_no_dimensions' => array('code' => 'img_no_dimensions')),
		array('style' => '<img src="/photo.jpg" alt="A">', 'page_region' => '<img src="https://example.com/a.jpg" alt="B">'),
		array('image_size_of' => '_test_seo_structure_picture_size'));
	pg_assert_same('page_region', $findings['img_no_dimensions']['source'], 'the layer whose picture keeps no place is named');
}
