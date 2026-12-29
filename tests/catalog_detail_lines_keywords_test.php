<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Catalog Item Detail widget's product lines and keywords: the
 * sections print what they always printed, the elements they open into
 * (pg_civ_part()) print the same from the lists product.lines and
 * product.keywords, and the editor's twins build the same elements.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_donation_box.php');

// The lines each product page draws: name, price markup, out of stock
// message, pre-order note.
function civ_parts_test_lines()
{
	$price = '<span style="white-space: nowrap">$4.00</span>';

	return array(
		'no line'           => array(),
		'one product'       => array(array('Linen shirt', $price, '', '')),
		'several variants'  => array(array('Shirt, S', $price, '', ''), array('Shirt, M', $price, '', ''), array('Shirt, L', $price, '<p>Back in <b>May</b></p>', '')),
		'no name'           => array(array('', $price, '', '')),
		'no price'          => array(array('Free sample', '', '', '')),
		'a long value'      => array(array(str_repeat('Uzun ürün adı ', 40) . 'son', $price, '<p>' . str_repeat('ş', 60) . '</p>', '')),
		'fifty letters'     => array(array('Mug', $price, str_repeat('ğ', 50), '')),
		'markup and script' => array(array('<script>alert(1)</script> & "cup"', $price, '<p>&lt;img src=x onerror=alert(1)&gt; <script>x</script></p>', '<b>soon</b>')),
		'a value like a token' => array(array('{var:1} $1 \\1', $price, '{var:1}', '')),
		'an offer'          => array(array('Mug', '<span class="pg-price-old"><del>$5.00</del></span> <span class="pg-price-new">$4.00</span>', '', '')),
		'tax included'      => array(array('Mug', $price . ' <small class="pg-tax-note text-body-secondary">Fiyata KDV dahildir</small>', '', '')),
		'a pre-order'       => array(array('Mug', $price, '', 'Ships on 1 May'), array('Cup', $price, 'Sold out', 'Ships on 2 May')),
	);
}

function civ_parts_test_keywords()
{
	return array(
		'none'        => '',
		'blanks only' => ' , ,',
		'one'         => 'linen',
		'many'        => 'linen, wool ,cotton shirt,,silk',
		'marks'       => 'salt & pepper, 24" cup, it\'s, <b>bold</b>, a+b, 100%, c/d',
		'letters'     => 'çanta, ığdır, İpek, şal, gömlek',
		'script'      => 'javascript:alert(1), "><script>alert(1)</script>',
	);
}

// The sections as the widget has always printed them; a line without a price
// has no brackets.
function civ_parts_test_line_before($name, $price, $message, $preorder)
{
	$line = h((string) $name) . (((string) $price === '') ? '' : ' (' . (string) $price . ')');
	$words = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $message), ENT_QUOTES, 'UTF-8')));
	if ($words !== '') {
		if (mb_strlen($words, 'UTF-8') > 50) $words = mb_substr($words, 0, 50, 'UTF-8') . '...';
		$line .= ' - ' . h($words);
	}

	return $line . h(($preorder === '') ? '' : ' - ' . $preorder);
}

function civ_parts_test_lines_before($lines)
{
	if (!$lines) return '';
	$html = '';
	foreach ($lines as $l) $html .= '<li>' . civ_parts_test_line_before($l[0], $l[1], $l[2], $l[3]) . '</li>';

	return '<ul>' . $html . '</ul>';
}

function civ_parts_test_keywords_before($keywords, $search_url)
{
	$out = array();
	foreach (explode(',', (string) $keywords) as $word) {
		$word = trim($word);
		if ($word === '') continue;
		$out[] = ((string) $search_url !== '') ? '<a href="' . h($search_url . rawurlencode($word)) . '">' . h($word) . '</a>' : h($word);
	}

	return implode("\n", $out);
}

function civ_parts_test_rows($lines)
{
	return array_map(function ($l) { return pg_civ_product_line_row($l[0], $l[1], $l[2], $l[3]); }, $lines);
}

// The opened part in its box as the widget draws it, its list filled from
// $rows; $picker stands for a page whose variant script is printed with it.
function civ_parts_test_draw($section, $source, $rows, $picker = '')
{
	static $sid = 4700;
	$tree = array('type' => 'root', 'props' => array(), 'children' => array(
		pg_sw_part_el('div', 'card pg-hide-if-empty', 'Box', array('id' => 'side'), pg_civ_part($section))));
	$scope = pg_sw_finish_open(array('sid' => ++$sid, 'kind' => 'catalog_item_view', 'email' => false));
	try {
		$html = trim(_render_tree_node($tree, 0, 0));
		pg_assert_same(array($source), array_keys(pg_sw_list_wanted('product')), 'the list it asks for');
		pg_sw_list_publish('product', array($source => array(12 => $rows)));
		$html = pg_sw_sweep_tokens(pg_sw_fill_longest($html, pg_sw_escape_token_values(array('__id' => '12'))));
	} finally {
		pg_sw_finish_close();
	}

	return pg_sw_finish_widget_html($html . $picker, $scope);
}

// $html as its tags and words: the spans that hold one value, the hook of a
// bound element and the white space beside a tag are left out.
function civ_parts_test_words($html)
{
	$html = preg_replace(array('#^\s*<div\b[^>]*id="side"[^>]*>(.*)</div>\s*$#s', '/ class=""| data-pg-bind="[^"]*"/'), array('$1', ''), $html);
	$html = preg_replace('/\s+/u', ' ', $html);
	do {
		$html = preg_replace('#<span>((?:(?!</?span\b).)*)</span>#u', '$1', $html, -1, $a);
		$html = preg_replace('#<span>((?:(?!</?span\b).|<span [^>]*>(?:(?!</?span\b).)*</span>)*)</span>#u', '$1', $html, -1, $b);
	} while ($a || $b);

	return trim(preg_replace(array('/\s+/u', '#\s*(</?(?:ul|li)>)\s*#'), array(' ', '$1'), $html));
}

function test_civ_sections_print_what_they_printed()
{
	foreach (civ_parts_test_lines() as $case => $lines) {
		$html = array_map(function ($l) { return pg_civ_product_line($l[0], $l[1], $l[2], $l[3]); }, $lines);
		pg_assert_same(civ_parts_test_lines_before($lines), pg_civ_product_lines_html($html), $case);
		pg_assert_same($html, array_map('pg_civ_product_line_markup', civ_parts_test_rows($lines)), $case);
	}
	foreach (civ_parts_test_keywords() as $case => $keywords) {
		foreach (array('', '/shop?query=', '/shop?7_query=') as $url) {
			pg_assert_same(civ_parts_test_keywords_before($keywords, $url), pg_civ_keywords_html($keywords, $url), $case . ' ' . $url);
		}
	}
}

function test_civ_opened_lines_print_the_same()
{
	foreach (civ_parts_test_lines() as $case => $lines) {
		if (!$lines) continue;
		$drawn = civ_parts_test_draw('product_lines', 'product.lines', civ_parts_test_rows($lines));
		pg_assert_same(civ_parts_test_words(civ_parts_test_lines_before($lines)), civ_parts_test_words(pg_product_donation_no_brackets($drawn)), $case);
		pg_assert_false(strpos($drawn, '<script') !== false || strpos($drawn, '^^') !== false || strpos($drawn, 'pg-l') !== false, $case . ': no script, no token, no marker');
	}
}

function test_civ_opened_keywords_print_the_same()
{
	foreach (civ_parts_test_keywords() as $case => $keywords) {
		foreach (array('', '/shop?query=', '/shop?7_query=') as $url) {
			$rows = pg_civ_keyword_rows($keywords, $url);
			if (!$rows) continue;
			$drawn = civ_parts_test_draw('keywords', 'product.keywords', $rows);
			pg_assert_same(civ_parts_test_words(civ_parts_test_keywords_before($keywords, $url)), civ_parts_test_words($drawn), $case . ' ' . $url);
			pg_assert_same(($url === '') ? 0 : count($rows), substr_count($drawn, '<a '), $case . ': links only where a page is searched');
		}
	}
	$rows = pg_civ_keyword_rows('salt & pepper, çanta, 24" cup', '/shop?query=');
	pg_assert_same(array('/shop?query=salt%20%26%20pepper', '/shop?query=%C3%A7anta', '/shop?query=24%22%20cup'), array_column($rows, '__keyword_url'));
}

// Without a row the box goes, also on a page whose variant script keeps
// empty boxes waiting, as the section's box does.
function test_civ_opened_parts_empty_box_goes()
{
	foreach (array('', '<script>window.pgCivVariants.push({});</script>') as $picker) {
		foreach (array('product_lines' => 'product.lines', 'keywords' => 'product.keywords') as $section => $source) {
			pg_assert_false(strpos(civ_parts_test_draw($section, $source, array(), $picker), 'id="side"') !== false, $section);
		}
	}
}

// The lines come from the variants of a group, in their order; a product
// alone has one, with its tax note.
function test_civ_line_rows_of_a_group()
{
	$variant = array('short_description' => 'Shirt, S', 'price_formatted' => '$4.00 <small>Tax included</small>', 'out_of_stock' => '0', 'out_of_stock_message' => 'Gone');
	$rows = _civ_product_line_rows(null, array($variant, array('short_description' => 'Shirt, M', 'out_of_stock' => '1', 'preorder_label' => 'Soon') + $variant), '$');
	pg_assert_same(array(
		array('__product_line_name' => 'Shirt, S', '__product_line_price_html' => '$4.00 <small>Tax included</small>', '__product_line_stock' => '', '__product_line_preorder' => ''),
		array('__product_line_name' => 'Shirt, M', '__product_line_price_html' => '$4.00 <small>Tax included</small>', '__product_line_stock' => 'Gone', '__product_line_preorder' => 'Soon'),
	), $rows);
}

function test_civ_part_sources()
{
	$lists = pg_sw_kind_lists('catalog_item_view');
	$rows = array(
		'product.lines'    => pg_civ_product_line_row('Mug', '$4.00'),
		'product.keywords' => pg_civ_keyword_rows('linen', '')[0],
	);
	foreach ($rows as $source => $row) {
		pg_assert_same(array_column($lists[$source]['tokens'], 0), array_keys($row), $source);
		pg_assert_false(isset(pg_sw_kind_lists('catalog_listing')[$source]), $source . ': not in a listing');
	}
	pg_assert_true(isset(pg_sw_raw_token_keys()['__product_line_price_html']), 'the price is markup');
	pg_assert_same(array(), pg_civ_part('group_tree'), 'no other section opens');
}

// The keywords' address needs the catalog page, which is looked for only
// when the design names what uses it: the list's name counts too.
function test_civ_catalog_page_is_read_for_the_list()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php');
	pg_assert_contains("strpos((string)\$tree_json, '\"product.keywords\"') !== false)", $source);
	pg_assert_contains('"product.keywords"', json_encode(pg_civ_part('keywords')));
}

// The body of the named function, up to the next function at the same indentation.
function civ_parts_test_function($source, $name)
{
	$from = strpos($source, '    function ' . $name . '(');
	pg_assert_true($from !== false, 'the designer has ' . $name . '()');

	return substr($source, $from, strpos($source, "\n    function ", $from + 10) - $from);
}

function test_civ_parts_designer_twins()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return;
	}
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$script = "function _sdT(s) { return s; }\nfunction _sdAnyParent() { return null; }\nfunction _getSystemWidgetRegionType() { return 'catalog_item_view'; }\n"
		. "function createNode(type, props, children) { return { type: type, props: props || {}, children: children || [] }; }\n";
	foreach (array('_sdPartEl', '_sdPartWhen', '_sdPartSentence', '_sdCatalogDetailPart', '_sdCatalogDetailOpens', '_sdCatalogDetailSectionToTree') as $fn) {
		$script .= civ_parts_test_function($source, $fn) . "\n";
	}
	$script .= 'var open = function (p) { return _sdCatalogDetailSectionToTree(createNode("semantic", p, [createNode("content", {})])); };'
		. 'console.log(JSON.stringify([_sdCatalogDetailPart("product_lines"), _sdCatalogDetailPart("keywords"), _sdCatalogDetailPart("group_tree"),'
		. ' [_sdCatalogDetailOpens("catalog_item_view", "keywords"), _sdCatalogDetailOpens("catalog_item_view", "group_tree"), _sdCatalogDetailOpens("catalog_listing", "keywords")],'
		. ' open({ tag: "ul", cssClass: "card", text: "sample", _bindings: { section: "keywords", eo_visible_if: "has_keywords" } }),'
		. ' open({ tag: "section", _bindings: { section: "product_lines" } }), open({ tag: "div" })]));';
	$file = tempnam(sys_get_temp_dir(), 'pgcivparts');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));
	$drawn = json_decode(implode("\n", $out), true);
	$part = function ($section) { return json_decode(json_encode(pg_civ_part($section)), true); };
	pg_assert_same($part('product_lines'), $drawn[0]);
	pg_assert_same($part('keywords'), $drawn[1]);
	pg_assert_same(array(), $drawn[2]);
	pg_assert_same(array(true, false, false), $drawn[3], 'what opens, and where');
	pg_assert_same(array('tag' => 'div', 'cssClass' => 'card pg-hide-if-empty', '_bindings' => array('eo_visible_if' => 'has_keywords')), $drawn[4]['props'], 'the box as the site drew it, with its condition');
	pg_assert_same($part('keywords'), $drawn[4]['children']);
	pg_assert_same(array('tag' => 'section', 'cssClass' => 'pg-hide-if-empty'), $drawn[5]['props']);
	pg_assert_same(null, $drawn[6], 'a box without a section does not open');
}
