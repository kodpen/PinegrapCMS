<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Search Results widget's "Order of results" setting
 * (includes/fn/site_search_order.php): products first, pages first or by
 * relevance. How a title is matched is tried in several languages, scripts
 * without spaces between words among them.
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

// The rows as the widget lines them up: featured, catalog, pages.
function _site_search_order_rows()
{
	return array(
		array('title' => 'Opening hours', 'group' => 'featured'),
		array('title' => 'Oak Table', 'group' => 'catalog'),
		array('title' => 'Return Label Holder', 'group' => 'catalog'),
		array('title' => 'Linen Shirt', 'group' => 'catalog'),
		array('title' => 'Policy on a return', 'group' => 'pages'),
		array('title' => 'About us', 'group' => 'pages'),
		array('title' => 'Our Return Policy', 'group' => 'pages'),
	);
}

function _site_search_order_titles($query, $order)
{
	return array_column(pg_search_order_rows(_site_search_order_rows(), $query, $order), 'title');
}

// A missing or unknown value lists as a site made before the setting did.
function test_site_search_order_setting()
{
	pg_assert_same('products', pg_search_order_setting(array()));
	pg_assert_same('products', pg_search_order_setting(null));
	pg_assert_same('products', pg_search_order_setting(array('result_order' => 'price')));
	pg_assert_same('products', pg_search_order_setting(array('result_order' => array('pages'))));
	pg_assert_same('pages', pg_search_order_setting(array('result_order' => 'pages')));
	pg_assert_same('relevance', pg_search_order_setting(array('result_order' => 'relevance')));
}

function test_site_search_order_products_first_changes_nothing()
{
	pg_assert_same(_site_search_order_rows(), pg_search_order_rows(_site_search_order_rows(), 'return', 'products'));
	pg_assert_same(array(), pg_search_order_rows(array(), 'return', 'relevance'));
}

function test_site_search_order_pages_first()
{
	pg_assert_same(
		array('Opening hours', 'Policy on a return', 'About us', 'Our Return Policy', 'Oak Table', 'Return Label Holder', 'Linen Shirt'),
		_site_search_order_titles('return', 'pages')
	);
}

// Featured, the whole query, every word, the rest; ties keep their order.
function test_site_search_order_relevance()
{
	pg_assert_same(
		array('Opening hours', 'Our Return Policy', 'Policy on a return', 'Oak Table', 'Return Label Holder', 'Linen Shirt', 'About us'),
		_site_search_order_titles('return policy', 'relevance')
	);
	pg_assert_same(
		array('Opening hours', 'Return Label Holder', 'Policy on a return', 'Our Return Policy', 'Oak Table', 'Linen Shirt', 'About us'),
		_site_search_order_titles('RETURN', 'relevance')
	);
}

// Nothing to compare: the order stays.
function test_site_search_order_query_without_a_word()
{
	foreach (array('', '   ', '*', '""', '-', '?!', '-return') as $q) {
		pg_assert_same(array_column(_site_search_order_rows(), 'title'), _site_search_order_titles($q, 'relevance'), var_export($q, true));
	}
}

function _site_search_order_rank($title, $query)
{
	return pg_search_title_rank($title, pg_search_order_terms($query));
}

function test_site_search_order_rank_in_languages()
{
	$cases = array(
		// Turkish: i, ı, I and İ are one letter to a visitor's keyboard.
		array(1, 'İade ve Değişim', 'iade'),
		array(1, 'İADE KOŞULLARI', 'iade koşulları'),
		array(1, 'Kahvaltı Tabağı', 'KAHVALTI'),
		array(1, 'Kahvaltı Tabağı', 'kahvalti'),
		array(2, 'Ücretsiz Kargo ve İade', 'iade kargo'),
		array(3, 'Meşe Masa', 'iade'),
		// German: ß is ss, in capitals too; a compound holds its word.
		array(1, 'Größentabelle', 'GRÖSSE'),
		array(1, 'Straßenschuhe', 'strassenschuhe'),
		array(1, 'Rückgabe und Umtausch', 'RÜCKGABE'),
		array(1, 'Expressversand', 'Versand'),
		array(2, 'Umtausch & Rückgabe', 'Rückgabe Umtausch'),
		// French and English apostrophes, typed either way.
		array(1, "L\u{2019}échange d\u{2019}un article", "l'échange"),
		array(1, "Men\u{2019}s Shoes", "men's shoes"),
		array(1, 'T-Shirt', 't shirt'),
		// Arabic: the article is written on the word, vowel marks are not typed.
		array(1, 'سياسة الشحن', 'شحن'),
		array(1, 'سِيَاسَة الإرجاع', 'سياسة الارجاع'),
		array(2, 'الشحن والإرجاع', 'إرجاع شحن'),
		// Persian: an Arabic keyboard's yeh and kaf, and the joiner inside a word.
		array(1, 'شرایط بازگشت کالا', 'شرايط بازگشت كالا'),
		array(1, "هزینه\u{200C}های ارسال", 'هزینههای ارسال'),
		// Greek: the last letter's own form.
		array(1, 'ΕΠΙΣΤΡΟΦΕΣ', 'επιστροφες'),
		// Japanese and Chinese: no spaces between words.
		array(1, '返品方法について', '返品方法'),
		array(2, '商品の返品の方法', '返品方法'),
		array(2, '方法と返品', '返品の方法'),
		array(2, '返品と交換の方法', '返品　方法'),
		array(3, '返金について', '返品方法'),
		array(1, 'ギフトカード', 'ギフト'),
		array(3, 'かぎ', 'かき'),
		array(2, '关于政策与退货', '退货政策'),
		array(3, '配送政策', '退货政策'),
		// Korean: a particle is written on the word.
		array(2, '배송 및 반품은', '반품 배송'),
		// Thai: a run of letters is one word.
		array(1, 'นโยบายการคืนสินค้า', 'คืนสินค้า'),
		array(3, 'ติดต่อเรา', 'คืนสินค้า'),
	);
	foreach ($cases as $c) {
		pg_assert_same($c[0], _site_search_order_rank($c[1], $c[2]), $c[2] . ' in ' . $c[1]);
	}
}

// Typed without the accents: the intl extension takes them off.
function test_site_search_order_rank_without_accents()
{
	$rank = class_exists('Normalizer', false) ? 1 : 3;
	pg_assert_same($rank, _site_search_order_rank('Kargo Ücreti', 'kargo ucreti'));
	pg_assert_same($rank, _site_search_order_rank('Política de devolución', 'devolucion'));
	pg_assert_same(1, _site_search_order_rank("Politica de devolucio\u{301}n", "devolucio\u{301}n"));
}

// An excluded word is no part of the query; quotes and signs are not words.
function test_site_search_order_rank_operators()
{
	pg_assert_same(1, _site_search_order_rank('Return Policy', '"return policy"'));
	pg_assert_same(1, _site_search_order_rank('Return Policy', '+return -shipping'));
	pg_assert_same(1, _site_search_order_rank('Returns', 'return*'));
	pg_assert_same(2, _site_search_order_rank('Policy, Return', 'return policy'));
	// A quoted phrase stays together.
	pg_assert_same(3, _site_search_order_rank('Policy, Return', '"return policy"'));
	pg_assert_same(3, _site_search_order_rank("bad \xFF bytes", 'return'));
}

// The widget orders before it counts, cuts pages and writes the click script.
function test_site_search_order_call_site()
{
	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	$fn = substr($src, (int) strpos($src, 'function _render_system_widget_search_results('));
	$at = strpos($fn, 'pg_search_order_rows($rows, $query, pg_search_order_setting($cfg))');
	pg_assert_true($at !== false, 'the widget orders its rows');
	pg_assert_true($at < strpos($fn, 'array_slice($rows, pg_sw_list_offset($cfg))'), 'before the offset');
	pg_assert_true($at < strpos($fn, '$total = count($rows)'), 'before the count');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_true(strpos($js, 'data-sw-cfg="result_order" data-sw-cfg-kind="choice" data-sw-cfg-choices="products,pages,relevance"') !== false, 'the designer offers the same three values');
}

// The templates whose files still wait for this setting. The list may only
// shrink, and a template made later never joins it.
function _site_search_order_templates_to_come()
{
	return array(
		'pinegrap-appstudio', 'pinegrap-architecture', 'pinegrap-bakery', 'pinegrap-bookshop', 'pinegrap-boutique',
		'pinegrap-brewery', 'pinegrap-cafe', 'pinegrap-campsite', 'pinegrap-carrental', 'pinegrap-charity',
		'pinegrap-cityhall', 'pinegrap-clinic', 'pinegrap-construction', 'pinegrap-dealership', 'pinegrap-drivingschool',
		'pinegrap-events', 'pinegrap-ferry', 'pinegrap-filmstudio', 'pinegrap-florist', 'pinegrap-gallery', 'pinegrap-gym',
		'pinegrap-launch', 'pinegrap-law', 'pinegrap-marina', 'pinegrap-pharmacy', 'pinegrap-planetarium', 'pinegrap-podcast',
		'pinegrap-portfolio', 'pinegrap-realestate', 'pinegrap-recruitment', 'pinegrap-restaurant', 'pinegrap-school',
		'pinegrap-skiresort', 'pinegrap-store', 'pinegrap-wedding',
	);
}

// Whether a search box anywhere in the template sends its words to $page_key:
// a form whose action is that page.
function _site_search_order_has_box($node, $page_key)
{
	if (!is_array($node)) return false;
	if (isset($node['name'], $node['value']) && $node['name'] === 'action'
		&& $node['value'] === '{{page:' . $page_key . '}}') return true;
	foreach ($node as $child) {
		if (is_array($child) && _site_search_order_has_box($child, $page_key)) return true;
	}
	return false;
}

// A page the site's own search boxes lead to is its general search and lists
// products first. A search page no box leads to is the site's help page: the
// visitor came there for an answer, so it lists pages first. A search over
// pages alone has nothing to order.
function test_site_search_order_in_every_template()
{
	$help = $general = $wrong = $done = array();
	$to_come = _site_search_order_templates_to_come();
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$tpl = _pg_tpl_include($file);
		if (!is_array($tpl) || empty($tpl['widgets'])) continue;
		$id = basename($file, '.php');
		foreach ($tpl['widgets'] as $widget) {
			$cfg = isset($widget['config']) ? $widget['config'] : array();
			if (!isset($cfg['regionType']) || $cfg['regionType'] !== 'search_results') continue;
			if (isset($cfg['search_scope']) && $cfg['search_scope'] !== 'all') continue;
			if (_site_search_order_has_box($tpl, $widget['page'])) {
				$general[] = $id;
				$expected = 'products';
			} else {
				$help[] = $id;
				$expected = 'pages';
			}
			if (pg_search_order_setting($cfg) === $expected) {
				if (in_array($id, $to_come, true)) $done[] = $id;
			} elseif (!in_array($id, $to_come, true)) {
				$wrong[] = $id . ' should be ' . $expected;
			}
		}
		unset($tpl);
	}
	pg_assert_same(array(), $wrong);
	pg_assert_same(array(), $done, 'these have the setting: take them off the list');
	pg_assert_same(array('pinegrap-forum', 'pinegrap-magazine', 'pinegrap-market', 'pinegrap-news', 'pinegrap-social'), $general);
	pg_assert_true(count($help) >= 51);
}
