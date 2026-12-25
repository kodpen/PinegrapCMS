<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Boutique design template (includes/design_templates/
 * pinegrap-boutique.php) since 1.3.0: the gift cards sold in the shop (a
 * Gift Cards group of gift card products, the gift guide's last tab, the
 * footer's link), the boutique's Google reviews on the home page and the
 * features Publish switches on, since 1.3.1 its pages following the theme,
 * and since 1.4.0 its home and gift guide on its block family. Its comment
 * threads are tested in design_template_shop_comments_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/template_threads.php');

// The Gift Cards group sits under the Boutique group, after the four
// categories; each card is a gift card product whose plain-text e-mail
// carries the code, with a USD price and its picture shipped beside the
// template. The gift guide lists the group in a tab of its own, which links
// the group; the footer's shop links name it too.
function test_boutique_gift_cards()
{
	$tpl = _tpl_threads_tpl('pinegrap-boutique');
	$group = $tpl['catalog']['groups']['gift_cards'];
	pg_assert_same('boutique', $group['parent']);
	pg_assert_same(5, $group['sort_order'], 'after the four categories');
	pg_assert_true(count($group['products']) >= 1, 'gift cards on sale');
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-boutique/';
	pg_assert_true(is_file($dir . $group['image']), 'the group picture ships with the template');
	$skus = array();
	foreach ($tpl['catalog']['groups'] as $g) {
		foreach ($g['products'] as $p) $skus[] = $p['sku'];
	}
	foreach ($group['products'] as $p) {
		$cols = _pg_tpl_gift_card_columns($p);
		pg_assert_same('1', isset($cols['gift_card']) ? $cols['gift_card'] : '', $p['sku'] . ': a gift card product');
		pg_assert_same('0', $cols['shippable'], $p['sku'] . ': not shipped');
		pg_assert_true(strpos($cols['gift_card_email_body'], '^^code^^') !== false, $p['sku'] . ': the e-mail carries the code');
		pg_assert_true(strpos($cols['gift_card_email_subject'] . $cols['gift_card_email_body'], '&#') === false, $p['sku'] . ': plain text, no entity');
		pg_assert_true(isset($p['price']['USD']), $p['sku'] . ': a USD price');
		pg_assert_true(is_file($dir . $p['image']), $p['sku'] . ': its picture ships with the template');
		pg_assert_same(1, count(array_keys($skus, $p['sku'], true)), $p['sku'] . ': one product of that SKU');
	}

	$w = $tpl['widgets']['gift_cards'];
	pg_assert_same('gift_guide', $w['page']);
	pg_assert_same('ecommerce', $w['requires']);
	pg_assert_same('{{product_group:gift_cards}}', $w['config']['product_group_id']);
	$guide = _tpl_threads_page($tpl, 'gift_guide');
	pg_assert_true(in_array('gift_cards', _tpl_threads_order($guide['tree']), true), 'the gift guide places the gift cards');
	$json = json_encode($guide['tree']);
	pg_assert_true(strpos($json, '{{product_group_path:gift_cards}}') !== false, 'its tab links the group');
	pg_assert_same(4, substr_count($json, '"role","value":"tab"'), 'four tabs');
	pg_assert_true(strpos(json_encode($tpl['shared']['footer']['tree']), '{{product_group_path:gift_cards}}') !== false, 'the footer links the gift cards');
}

// The home page's Google reviews: the section is the widget's own, so
// nothing is drawn until Google Reviews is set up and Google returns
// reviews.
function test_boutique_google_reviews()
{
	_tpl_threads_check_google_reviews('pinegrap-boutique', 'google_reviews', 'home', lang('Google Reviews'));
}

function test_boutique_features_and_version()
{
	$tpl = _tpl_threads_tpl('pinegrap-boutique');
	pg_assert_same(array('forms', 'commerce'), pg_design_template_features($tpl), 'Publish switches on the forms and the shop');
	pg_assert_true(version_compare($tpl['version'], '1.3.0', '>='), 'the version is raised');
}

// 1.3.1: every note, button and colour of the pages follows the palette and
// the look; the family's rules come from the palette, not the template.
function test_boutique_follows_the_theme()
{
	$tpl = _tpl_threads_tpl('pinegrap-boutique');
	pg_assert_true(version_compare($tpl['version'], '1.3.1', '>='), 'the version moved for the theme pass');
	$json = json_encode(array($tpl['pages'], $tpl['widgets'], $tpl['shared']));
	pg_assert_same(0, preg_match('/"cssClass":"[^"]*\\b(alert-info|alert-light|alert-warning|alert-dark)\\b/', $json), 'no fixed-colour note');
	pg_assert_same(0, preg_match('/"cssClass":"[^"]*\\b(bg-light|bg-dark|bg-white|text-white|text-dark|btn-light|btn-dark)\\b/', $json), 'no fixed-colour surface or text');
	pg_assert_same(0, preg_match('/"cssClass":"[^"]*\\bbtn\\b[^"]*\\brounded-pill\\b/', $json), 'no button with rounded-pill: the look gives the corner');
	// The family's rules come from the family file through the reader, never
	// a copy into the template's own styles.
	$styles = json_decode($tpl['assets']['css'], true);
	$block_css = pg_designer_block_css(array('boutique-edit', 'boutique-wrap', 'boutique-sizes'));
	pg_assert_true($block_css !== '' && strpos($styles[0]['content'], $block_css) === 0, 'the family\'s rules come first, from the family file');
	$own = substr($styles[0]['content'], strlen($block_css));
	pg_assert_same(false, strpos($own, 'pg-boutique-'), 'no family rule copied into the template\'s own styles');
}

// 1.4.0 (boutique-2): the home opens on the Edit Hero, the gift guide places
// the ring size guide and the gift wrapping, and the home, shop, product,
// lookbook and gift guide move; cart and checkout stay still.
function test_boutique_pages_on_the_boutique_blocks()
{
	$tpl = _tpl_threads_tpl('pinegrap-boutique');
	pg_assert_true(version_compare($tpl['version'], '1.4.0', '>='), 'the version moved for the rebuild');
	$styles = json_decode($tpl['assets']['css'], true);
	$css = $styles[0]['content'];

	$labels = array(
		'home'       => array(lang('Boutique (Edit Hero)')),
		'gift_guide' => array(lang('Boutique (Ring Size Guide)'), lang('Boutique (Gift Wrapping)')),
		'shop'       => array(),
		'product'    => array(),
		'lookbook'   => array(),
	);
	foreach ($labels as $key => $want) {
		$page = _tpl_threads_page($tpl, $key);
		$h1 = $effects = 0;
		$classes = '';
		$names = array();
		foreach (_tpl_threads_nodes($page['tree']) as $n) {
			$classes .= ' ' . (isset($n['props']['cssClass']) ? $n['props']['cssClass'] : '');
			if (isset($n['props']['_label'])) $names[] = $n['props']['_label'];
			if ((isset($n['props']['tag']) ? $n['props']['tag'] : '') === 'h1') $h1++;
			if (!isset($n['props']['_fx'])) continue;
			$effects++;
			$kept = pg_fx_normalize($n['props']['_fx']);
			foreach ($n['props']['_fx'] as $field => $value) {
				pg_assert_true(is_array($kept) && isset($kept[$field]) && $kept[$field] === $value, "$key: $field is kept as written");
			}
		}
		pg_assert_true($effects > 0, "$key: the page moves");
		if ($key !== 'product') pg_assert_same(1, $h1, "$key: one h1");
		foreach ($want as $label) pg_assert_true(in_array($label, $names, true), "$key places $label");
		preg_match_all('/(?<![\w-])pg-boutique-[a-z0-9-]+(?![\w-])/', $classes, $m);
		foreach (array_unique($m[0]) as $c) pg_assert_contains('.' . $c, $css, "$key: the rule of $c ships");
	}

	// The widgets stay on their pages; cart and checkout stay still.
	$want = array(
		'home'       => array('home_edit', 'home_new', 'home_jewellery', 'home_bags', 'home_eyewear', 'home_posts', 'google_reviews'),
		'shop'       => array('shop_catalog'),
		'product'    => array('product_detail', 'product_reviews', 'product_questions'),
		'lookbook'   => array('lookbook_products'),
		'gift_guide' => array('gift_jewellery', 'gift_eyewear', 'gift_gifts', 'gift_cards'),
		'cart'       => array('cart'),
		'checkout'   => array('checkout'),
		'order'      => array('order_view'),
	);
	foreach ($want as $key => $widgets) {
		$order = _tpl_threads_order(_tpl_threads_page($tpl, $key)['tree']);
		foreach ($widgets as $w) pg_assert_true(in_array($w, $order, true), "$key places $w");
	}
	foreach (array('cart', 'checkout') as $key) {
		foreach (_tpl_threads_nodes(_tpl_threads_page($tpl, $key)['tree']) as $n) {
			pg_assert_false(isset($n['props']['_fx']), "$key stays still");
		}
	}

	// The hero's buttons open the shop and the lookbook.
	$home = _tpl_threads_page($tpl, 'home');
	$json = json_encode($home['tree'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	pg_assert_true(strpos($json, '"text":"' . lang('Shop the edit') . '","href":"{{page:shop}}"') !== false, 'Shop the edit opens the shop');
	pg_assert_true(strpos($json, '"text":"' . lang('See the lookbook') . '","href":"{{page:lookbook}}"') !== false, 'the lookbook link');

	// The edit's index is a listing of its own group: four products of the
	// catalog, one a category, with the shop's names, prices and addresses.
	$groups = $tpl['catalog']['groups'];
	$pieces = array();
	foreach ($groups['edit']['products'] as $p) $pieces[] = $p['sku'];
	pg_assert_same(4, count($pieces), 'four pieces');
	$edit = $tpl['widgets']['home_edit'];
	pg_assert_same('{{product_group:edit}}', $edit['config']['product_group_id'], 'the listing shows the edit');
	pg_assert_same(4, $edit['config']['max_results'], 'four lines at most');
	$bound = $kinds = array();
	foreach (_tpl_threads_nodes($edit['tree']) as $n) {
		$props = $n['props'];
		$b = isset($props['_bindings']) ? $props['_bindings'] : array();
		foreach (array('text', 'href') as $k) {
			if (isset($b[$k])) $bound[] = $b[$k];
		}
		if (isset($b['show_if']) && $b['show_if'] === '__name') $kinds[$props['_bindParams']['show_if']['value']] = $props['text'];
		if (($props['tag'] ?? '') === 'h2') pg_assert_same(lang('In this edit'), $props['text'], 'the heading goes with the list');
	}
	foreach (array('__loop_index', '__short_description', '__price_formatted', '__reference_price', '__detail_url') as $token) {
		pg_assert_true(in_array($token, $bound, true), "a line shows $token");
	}
	pg_assert_same($pieces, array_keys($kinds), 'each piece has its category line');
	foreach (array('jewellery', 'bags', 'eyewear', 'gifts') as $i => $category) {
		$skus = array();
		foreach ($groups[$category]['products'] as $p) $skus[] = $p['sku'];
		pg_assert_true(in_array($pieces[$i], $skus, true), $pieces[$i] . " is one of $category");
		pg_assert_same($groups[$category]['title'], $kinds[$pieces[$i]], $pieces[$i] . ' names its category');
	}
	$classes = '';
	foreach (_tpl_threads_nodes($edit['tree']) as $n) $classes .= ' ' . ($n['props']['cssClass'] ?? '');
	preg_match_all('/(?<![\w-])pg-boutique-[a-z0-9-]+(?![\w-])/', $classes, $m);
	foreach (array_unique($m[0]) as $c) pg_assert_contains('.' . $c, $css, "the index: the rule of $c ships");

	// The gift guide: six rings with their US sizes, hidden from a screen
	// reader; three free wraps, one marked; both sections found by the
	// site search.
	$guide = _tpl_threads_page($tpl, 'gift_guide');
	$rings = $wraps = $marked = $checks = 0;
	$anchors = array();
	foreach (_tpl_threads_nodes($guide['tree']) as $n) {
		$cls = ' ' . (isset($n['props']['cssClass']) ? $n['props']['cssClass'] : '') . ' ';
		if (strpos($cls, ' pg-boutique-ring ') !== false) {
			$rings++;
			pg_assert_same(array(array('name' => 'aria-hidden', 'value' => 'true')), $n['props']['_attrs'], 'a ring drawing is hidden from a screen reader');
			pg_assert_true((bool)preg_match('/ pg-boutique-ring-(5|6|7|8|9|10) /', $cls), 'a ring drawn at its size');
		}
		if (strpos($cls, ' pg-boutique-ring-check ') !== false) $checks++;
		if (strpos($cls, ' pg-boutique-wrap-pic ') !== false) $wraps++;
		if (strpos($cls, ' badge text-bg-primary ') !== false) $marked++;
		if (!empty($n['props']['searchSection'])) $anchors[] = $n['props']['id'];
	}
	pg_assert_same(6, $rings, 'six rings');
	pg_assert_same(1, $checks, 'one line to check the scale of the screen with');
	pg_assert_same(3, $wraps, 'three wraps');
	pg_assert_same(1, $marked, 'one wrap marked');
	pg_assert_same(array('bq-ring-sizes', 'bq-gift-wrapping'), $anchors, 'the search finds the sizes and the wrapping');
	pg_assert_false(in_array(lang('Service Notes'), array_map(function ($n) {
		return isset($n['props']['_label']) ? $n['props']['_label'] : '';
	}, _tpl_threads_nodes($guide['tree'])), true), 'the wrapping holds the promises on the gift guide');
}
