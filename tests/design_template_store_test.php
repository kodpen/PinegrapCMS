<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the store template (includes/design_templates/
 * pinegrap-store.php): the features Publish switches on, the Google
 * reviews section of the home page, the affiliate sign-up page with the
 * links that lead to it, the theme pass and the pages on the Online Store
 * block family.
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

function test_design_template_store_version_and_features()
{
	$tpl = _tpl_threads_tpl('pinegrap-store');
	pg_assert_true(version_compare($tpl['version'], '1.3.0', '>='), 'the version moved with the change');
	pg_assert_same(array('commerce', 'forms'), pg_design_template_features($tpl), 'the shop and the forms');
	pg_assert_same(array(), pg_design_template_features_unknown($tpl), 'every name is a known switch');
}

function test_design_template_store_google_reviews()
{
	// A section of its own on the home page, inside the widget: before the
	// store's promises, after the blog.
	_tpl_threads_check_google_reviews('pinegrap-store', 'google_reviews', 'home', lang('Main Content'));
	$tpl = _tpl_threads_tpl('pinegrap-store');
	$order = _tpl_threads_order(_tpl_threads_page($tpl, 'home')['tree']);
	$posts = array_search('home_posts', $order, true);
	$reviews = array_search('google_reviews', $order, true);
	pg_assert_true($posts !== false && $reviews === $posts + 1, 'right after the blog\'s posts');
	$section = $tpl['widgets']['google_reviews']['tree']['children'][0];
	pg_assert_same('section', $section['props']['tag'], 'the whole section is the widget\'s, so it goes with it');
}

function test_design_template_store_affiliate_page()
{
	$tpl = _tpl_threads_tpl('pinegrap-store');
	$page = _tpl_threads_page($tpl, 'affiliate');
	pg_assert_true(is_array($page), 'the affiliate page');
	pg_assert_same('registration', $page['folder'], 'signed-in members only: the handler asks a visitor to sign in first');
	pg_assert_same('ecommerce', $page['requires']);
	pg_assert_false($page['sitemap'], 'not in the sitemap');

	$w = $tpl['widgets']['affiliate_sign_up'];
	pg_assert_same('affiliate_sign_up_form', pg_sw_widget_kind($w['config']), 'the Affiliate Sign Up Form widget');
	pg_assert_same('affiliate', $w['page']);
	pg_assert_true(trim((string)$w['config']['confirmation_message']) !== '', 'a confirmation once sent');
	pg_assert_true(in_array('affiliate_sign_up', _tpl_threads_order($page['tree']), true), 'placed on its page');

	// Reached from the footer of every page and from My Account.
	$footer = json_encode($tpl['shared']['footer']['tree'], JSON_UNESCAPED_UNICODE);
	pg_assert_contains('{{page:affiliate}}', $footer, 'a footer link');
	pg_assert_contains('{{page:affiliate}}', json_encode(_tpl_threads_page($tpl, 'my_account')['tree'], JSON_UNESCAPED_UNICODE) . json_encode($tpl['widgets']['my_account']['tree'], JSON_UNESCAPED_UNICODE), 'a My Account card');

	// The steps beside the form slide in.
	$fx = 0;
	foreach (_tpl_threads_nodes($page['tree']) as $n) {
		$fx += isset($n['props']['_fx']['effect']) ? 1 : 0;
	}
	pg_assert_same(1, $fx, 'one moving part: the steps');
}

// The theme pass of 1.3.1: no sample colour of one palette, no fixed
// status tint for a note, primary text on the grey surfaces readable in a
// light design too, and the Online Store family's rules left to the
// family file.
function test_design_template_store_follows_the_theme()
{
	$tpl = _tpl_threads_tpl('pinegrap-store');
	pg_assert_true(version_compare($tpl['version'], '1.3.1', '>='), 'the version moved for the theme pass');
	$json = json_encode(array($tpl['pages'], $tpl['widgets'], $tpl['shared']));
	pg_assert_same(false, strpos($json, 'e11d48\/ffffff'), 'no Berry-red sample portrait');
	pg_assert_true(strpos($json, 'f1f5f9\/334155') !== false, 'a neutral sample portrait');
	pg_assert_same(0, preg_match('/"cssClass":"[^"]*\\b(alert-info|alert-light|alert-warning)\\b/', $json), 'no fixed-colour note');
	pg_assert_same(0, preg_match('/"cssClass":"[^"]*\\bbtn\\b[^"]*\\brounded-pill\\b/', $json), 'no button with rounded-pill: the look gives the corner');

	$css = $tpl['assets']['css'];
	pg_assert_true(strpos($css, '.bg-body-tertiary :is(.text-primary,.link-primary){color:var(--bs-primary-text-emphasis)!important}') !== false, 'primary text on grey in a light design');
	pg_assert_true(strpos($css, 'color-mix(in srgb,var(--bs-primary) 85%,var(--bs-emphasis-color))') !== false, 'darkened a seventh where colours mix');
	pg_assert_true(strpos($css, '[data-bs-theme=dark] .bg-body-tertiary :is(.text-primary,.link-primary)') !== false, 'the dark rule stays');
	// The family's rules come from the family file through the reader, never
	// a copy; the template's own styles only place the look's pins.
	$styles = json_decode($css, true);
	$block_css = pg_designer_block_css(array('store-campaign', 'store-look'));
	pg_assert_true($block_css !== '' && strpos($styles[0]['content'], $block_css) === 0, 'the family\'s rules come first, from the family file');
	$own = substr($styles[0]['content'], strlen($block_css));
	pg_assert_same(0, preg_match('/(?<!\.ps-look )\.pg-store-[a-z0-9-]+\s*\{/', $own), 'no family rule copied into the template\'s own styles');
}

// 1.4.0 (store-2): the home on the Online Store family (the campaign hero,
// the Home & Living category as a pinned look), the shop with its category
// links, and motion where a page shows products; cart and checkout keep
// their widgets, the look's sums add up.
function test_design_template_store_pages_on_the_store_blocks()
{
	$tpl = _tpl_threads_tpl('pinegrap-store');
	pg_assert_true(version_compare($tpl['version'], '1.4.0', '>='), 'the version moved for the rebuild');
	$styles = json_decode($tpl['assets']['css'], true);
	$css = $styles[0]['content'];

	$moving = array('home', 'shop', 'product', 'cart');
	foreach ($moving as $key) {
		$page = _tpl_threads_page($tpl, $key);
		$h1 = $effects = 0;
		$classes = '';
		foreach (_tpl_threads_nodes($page['tree']) as $n) {
			$classes .= ' ' . (isset($n['props']['cssClass']) ? $n['props']['cssClass'] : '');
			if ((isset($n['props']['tag']) ? $n['props']['tag'] : '') === 'h1') $h1++;
			if (!isset($n['props']['_fx'])) continue;
			$effects++;
			$kept = pg_fx_normalize($n['props']['_fx']);
			foreach ($n['props']['_fx'] as $field => $value) {
				pg_assert_true(is_array($kept) && isset($kept[$field]) && $kept[$field] === $value, "$key: $field is kept as written");
			}
		}
		pg_assert_true($effects > 0, "$key: the page moves");
		if ($key !== 'product' && $key !== 'cart') pg_assert_same(1, $h1, "$key: one h1");
		preg_match_all('/(?<![\w-])pg-store-[a-z0-9-]+(?![\w-])/', $classes, $m);
		foreach (array_unique($m[0]) as $c) pg_assert_contains('.' . $c, $css, "$key: the rule of $c ships");
	}

	// The widgets stay on their pages: the shop, the product, its reviews
	// and questions, cart, checkout and the order.
	$want = array(
		'home'     => array('home_look_pins', 'home_look', 'home_electronics', 'home_fashion', 'home_sports', 'home_posts', 'google_reviews'),
		'shop'     => array('shop_catalog'),
		'product'  => array('product_detail', 'product_reviews', 'product_questions'),
		'cart'     => array('cart'),
		'checkout' => array('checkout'),
		'order'    => array('order_view'),
	);
	foreach ($want as $key => $widgets) {
		$order = _tpl_threads_order(_tpl_threads_page($tpl, $key)['tree']);
		foreach ($widgets as $w) pg_assert_true(in_array($w, $order, true), "$key places $w");
	}
	$checkout = _tpl_threads_page($tpl, 'checkout');
	foreach (_tpl_threads_nodes($checkout['tree']) as $n) {
		pg_assert_false(isset($n['props']['_fx']), 'the checkout stays still');
	}

	// The campaign hero: the shop and the offers, the two offers open
	// their categories with their pictures.
	$home = _tpl_threads_page($tpl, 'home');
	$json = json_encode($home['tree'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	pg_assert_true(strpos($json, '"text":"' . lang('Shop Now') . '","href":"{{page:shop}}"') !== false, 'Shop Now opens the shop');
	$offers = $pics = 0;
	foreach (_tpl_threads_nodes($home['tree']) as $n) {
		$cls = ' ' . (isset($n['props']['cssClass']) ? $n['props']['cssClass'] : '') . ' ';
		if (strpos($cls, ' pg-store-offer-pic ') !== false) {
			$pics++;
			pg_assert_contains('{{product_group_image:', $n['props']['src'], 'an offer shows its category\'s picture');
		}
		if ((isset($n['props']['customName']) ? $n['props']['customName'] : '') === lang('Offer')) {
			$offers++;
			pg_assert_contains('{{product_group_path:', $n['props']['href'], 'an offer opens its category');
		}
	}
	pg_assert_same(2, $offers, 'two offers');
	pg_assert_same(2, $pics, 'each with its picture');

	// The pinned look: two listings of the first three Home & Living
	// products, the pins and the lines beside the picture. A pin and its
	// number belong to the same product, by SKU; the lines show the shop's
	// own names, pictures, prices and addresses, and no total is written.
	$living = array();
	foreach (array_slice($tpl['catalog']['groups']['home']['products'], 0, 3) as $p) $living[] = $p['sku'];
	$marks = array('home_look_pins' => array(), 'home_look' => array());
	$bound = array();
	$lines = array();
	$classes = '';
	foreach (array('home_look_pins' => ' pg-store-pin ', 'home_look' => ' pg-store-num ') as $key => $mark) {
		$w = $tpl['widgets'][$key];
		pg_assert_same('{{product_group:home}}', $w['config']['product_group_id'], "$key lists Home & Living");
		pg_assert_true($w['config']['max_results'] > count($tpl['catalog']['groups']['home']['products']), "$key reads the whole category, so a piece moved down keeps its mark");
		foreach (_tpl_threads_nodes($w['tree']) as $n) {
			$props = $n['props'];
			$cls = ' ' . ($props['cssClass'] ?? '') . ' ';
			$classes .= $cls;
			$b = $props['_bindings'] ?? array();
			foreach (array('text', 'href', 'src') as $k) {
				if ($key === 'home_look' && isset($b[$k])) $bound[] = $b[$k];
			}
			if ($key === 'home_look' && ($props['tag'] ?? '') === 'li') {
				$asked = array();
				foreach (pg_sw_cond_names() as $name) {
					pg_assert_same('__name', $b[$name] ?? '', 'a line asks for the SKU');
					$asked[] = $props['_bindParams'][$name]['value'];
				}
				pg_assert_same('any', $props['_bindParams']['show_if']['join'], 'one of the pieces is enough');
				$lines[] = $asked;
			}
			if (strpos($cls, $mark) === false) continue;
			pg_assert_same('__name', $b['show_if'], "$key: a mark is tied to its product");
			$marks[$key][$props['_bindParams']['show_if']['value']] = $props['text'];
			if ($key === 'home_look_pins') {
				pg_assert_true(in_array(array('name' => 'aria-hidden', 'value' => 'true'), $props['_attrs'], true), 'a pin is hidden from a screen reader');
				pg_assert_contains('.ps-look .pg-store-pin-' . $props['text'] . '{', $css, 'pin ' . $props['text'] . ' is placed on its piece');
			}
		}
	}
	pg_assert_same($living, array_keys($marks['home_look_pins']), 'a pin for each piece');
	pg_assert_same($marks['home_look_pins'], $marks['home_look'], 'a line has the number of its pin');
	pg_assert_same(array($living), $lines, 'only the pieces in the picture are listed: another product of the category has no number');
	foreach (array('__short_description', '__image_url', '__price_formatted', '__reference_price', '__detail_url') as $token) {
		pg_assert_true(in_array($token, $bound, true), "a line shows $token");
	}
	preg_match_all('/(?<![\w-])pg-store-[a-z0-9-]+(?![\w-])/', $classes, $m);
	foreach (array_unique($m[0]) as $c) pg_assert_contains('.' . $c, $css, "the look: the rule of $c ships");
	pg_assert_same(0, preg_match('/"cssClass":"[^"]*\bpg-store-(price|sum)\b/', $json), 'no price or total is written on the page');
}

// A product review's photo is drawn above the attachment's name, in the
// store and the boutique alike (Photo Reviews, comment_has_image).
function test_design_template_shops_draw_the_photo_of_a_review()
{
	foreach (array('pinegrap-store', 'pinegrap-boutique') as $name) {
		$threads = 0;
		foreach (_tpl_threads_tpl($name)['widgets'] as $key => $widget) {
			// The e-mail about a comment names the file and no more.
			if (pg_sw_widget_kind($widget['config']) !== 'comments' || strpos($key, 'email') === 0) {
				continue;
			}
			$threads++;
			$photos = array();
			foreach (_tpl_threads_nodes($widget['tree']) as $node) {
				if (($node['props']['_bindings']['eo_visible_if'] ?? '') === 'comment_has_image') {
					$photos[] = $node;
				}
			}
			pg_assert_same(1, count($photos), $name . ' ' . $key . ': one photo');
			$image = $photos[0]['children'][0]['props'];
			pg_assert_same('image', $image['contentType']);
			pg_assert_same('__comment_file_url', $image['_bindings']['src']);
			pg_assert_same('160px', $image['maxWidth'], 'a thumbnail, whatever the size of the picture');
		}
		pg_assert_true($threads > 0, $name . ' has its comment threads');
	}
}

// My Account names the member's store credit under the orders, only where
// there is some.
function test_design_template_store_account_shows_the_store_credit()
{
	$found = array();
	foreach (_tpl_threads_nodes(_tpl_threads_tpl('pinegrap-store')['widgets']['my_account']['tree']) as $node) {
		$bindings = $node['props']['_bindings'] ?? array();
		if (in_array($bindings['section'] ?? '', array('order_history', 'store_credit'), true)) {
			$found[] = $bindings['section'];
		}
		if (($bindings['section'] ?? '') === 'store_credit') {
			pg_assert_same('has_store_credit', $bindings['eo_visible_if'] ?? '');
		}
	}
	pg_assert_same(array('order_history', 'store_credit'), $found);
}
