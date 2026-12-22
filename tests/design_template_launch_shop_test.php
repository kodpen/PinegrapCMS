<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Phone Launch Site design template's shop
 * (includes/design_templates/pinegrap-launch/shop.php): the catalog has a
 * product for each model and storage size at the price table's figures and
 * the accessories, the buy page stands without the shop and carries the
 * anchors the other parts link to, only the shop's pages and widgets need
 * the shop, the listings and the shop pages point at each other, every
 * link names a page of the finished template, and every literal has its
 * Turkish.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/language_map.php');
require_once(__DIR__ . '/design_template_launch_test.php');

// The shop as the template file reads it: parts.php, the e-mail parts,
// then shop.php in the same scope. Read once per run.
function _test_launch_shop_load()
{
	static $out = null;
	if ($out !== null) return $out;
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-launch';
	include $dir . '/parts.php';
	if (is_file($dir . '/mail.php')) {
		include $dir . '/mail.php';
	} else {
		// The e-mail parts' shapes, until the template's own mail.php is in.
		$mail_style = function ($css) use ($attr) {
			return array('_attrs' => array($attr('style', $css)));
		};
		$mail_page = function ($children) use ($root) {
			return $root($children);
		};
		$mail_heading = function ($text) use ($heading) {
			return $heading('h1', $text, 'h4');
		};
		$mail_para = function ($text, $class = 'mb-3', $style = '') use ($para) {
			return $para($text, $class);
		};
		$mail_button = function ($text, $href) use ($link) {
			return $link($text, $href, 'btn btn-primary');
		};
		$mail_box = function ($children, $name) use ($el) {
			return $el('div', 'p-3', $name, $children);
		};
		$mail_settings = array('folder' => 'private', 'search' => false, 'sitemap' => false, 'noindex' => true);
	}
	$shop = include $dir . '/shop.php';
	$out = array(
		'shop'     => $shop,
		'models'   => $models,
		'prices'   => $phone_prices,
		'sku'      => $phone_sku,
		'acc'      => $accessories,
		'money'    => $money,
		'track_url' => $track_url,
		'footer'   => $footer(),
	);
	return $out;
}

function _test_launch_shop_page($key)
{
	$d = _test_launch_shop_load();
	foreach ($d['shop']['pages'] as $p) {
		if ($p['key'] === $key) return $p;
	}
	return null;
}

function test_launch_shop_catalog_follows_the_price_table()
{
	$d = _test_launch_shop_load();
	$groups = $d['shop']['catalog']['groups'];
	pg_assert_same(array('phones', 'phone_mini', 'phone_one', 'phone_plus', 'accessories'), array_keys($groups), 'the phones, a group for each model, the accessories');
	$phones = array();
	foreach ($groups as $key => $g) {
		$model = strpos($key, 'phone_') === 0;
		pg_assert_same($model ? 'phones' : 'root', $g['parent'], "$key: its parent");
		if ($model) $phones = array_merge($phones, $g['products']);
		pg_assert_true($g['title'] !== '', "$key: title");
	}

	pg_assert_same(array(), $groups['phones']['products'], 'a phone sits in its model\'s group alone');

	$want = array();
	foreach ($d['models'] as $mk => $m) {
		foreach ($m['storage'] as $gb) $want[call_user_func($d['sku'], $mk, $gb)] = $d['prices'][$mk][$gb];
	}
	$got = array();
	foreach ($phones as $p) {
		$got[$p['sku']] = $p['price'];
		pg_assert_true($p['title'] !== '' && $p['description'] !== '', $p['sku'] . ': title and description');
		pg_assert_false(isset($p['shippable']), $p['sku'] . ': a phone is shipped');
	}
	pg_assert_same($want, $got, 'a phone product for each model and size, smallest first, at its price');

	$featured = array();
	foreach ($phones as $p) {
		if (!empty($p['featured'])) $featured[] = $p['sku'];
	}
	pg_assert_true(count($featured) > 0, 'the most chosen model is featured');
	foreach ($featured as $sku) pg_assert_contains('-ONE-', $sku, 'only the featured model');

	$acc = array();
	foreach ($groups['accessories']['products'] as $p) $acc[$p['sku']] = $p['price'];
	$want_acc = array();
	foreach ($d['acc'] as $a) $want_acc[$a['sku']] = $a['price'];
	pg_assert_same($want_acc, $acc, 'every accessory at its price');
	pg_assert_same('pinegrap_launch_catalog', $d['shop']['catalog']['folder']);
}

function test_launch_buy_page_stands_without_the_shop()
{
	$buy = _test_launch_shop_page('buy');
	pg_assert_true($buy !== null, 'buy page');
	pg_assert_false(isset($buy['requires']), 'buy page without the shop');
	$json = json_encode($buy['tree']);
	foreach (array('buy_mini', 'buy_one', 'buy_plus', 'accessory_catalog') as $wk) {
		pg_assert_contains('"templateWidget":"' . $wk . '"', $json, "buy page places $wk");
	}
	foreach (array('buy-mini', 'buy-one', 'buy-plus', 'accessories') as $id) {
		pg_assert_contains('"id":"' . $id . '"', $json, "anchor #$id the cards and the footer link to");
	}
	pg_assert_contains('{{page:newsletter}}', $json, 'the launch list');
	pg_assert_contains('{{page:contact}}', $json, 'a question');
	pg_assert_contains('{{page:tradein}}?model=one', $json, 'a trade-in quote names the model');
	// Without the shop the page links to none of its pages; the widget that
	// does is left out with it.
	foreach (_test_launch_shop_keys() as $key) {
		pg_assert_false(strpos($json, '{{page:' . $key . '}}') !== false, "buy page does not link to $key");
	}
	// The page names the sizes; every price on it is a listing's.
	$d = _test_launch_shop_load();
	pg_assert_contains(json_encode('256 GB · 512 GB', JSON_UNESCAPED_UNICODE), json_encode($buy['tree'], JSON_UNESCAPED_UNICODE), 'the sizes of a model');
	pg_assert_false(strpos($json, json_encode(call_user_func($d['money'], $d['prices']['plus']['512']))) !== false, 'no price of its own');
}

function test_launch_shop_parts_need_the_shop()
{
	$d = _test_launch_shop_load();
	$keys = array();
	foreach ($d['shop']['pages'] as $p) {
		$keys[] = $p['key'];
		if ($p['key'] === 'buy') continue;
		pg_assert_same('ecommerce', $p['requires'] ?? '', $p['key'] . ' needs the shop');
	}
	pg_assert_same(array('buy', 'accessories', 'product', 'cart', 'checkout', 'order', 'email_order'), $keys);
	foreach ($d['shop']['widgets'] as $wk => $w) {
		pg_assert_same('ecommerce', $w['requires'], "widget $wk needs the shop");
	}
	pg_assert_same('private', _test_launch_shop_page('email_order')['folder'], 'the receipt is private');
	pg_assert_true(_test_launch_shop_page('cart')['noindex'], 'cart is not indexed');
	pg_assert_false(_test_launch_shop_page('product')['noindex'], 'product pages are indexed');
}

function test_launch_shop_widgets_point_at_each_other()
{
	$d = _test_launch_shop_load();
	$w = $d['shop']['widgets'];
	$placed = array();
	foreach ($d['shop']['pages'] as $p) {
		preg_match_all('/"templateWidget":"([a-z_]+)"/', json_encode($p['tree']), $m);
		foreach ($m[1] as $k) $placed[$k] = $p['key'];
	}
	foreach ($w as $wk => $def) {
		// The "From" prices sit on the public pages (the assembly test).
		if ($def['page'] === '' || strpos($wk, 'price_') === 0) continue;
		pg_assert_same($def['page'], $placed[$wk] ?? '', "widget $wk sits on its page");
	}
	foreach (array('buy_mini' => 'phone_mini', 'buy_one' => 'phone_one', 'buy_plus' => 'phone_plus', 'accessory_catalog' => 'accessories') as $wk => $group) {
		$c = $w[$wk]['config'];
		pg_assert_same('catalog_listing', $c['regionType']);
		pg_assert_same('{{product_group:' . $group . '}}', $c['product_group_id']);
		pg_assert_same('{{tab:product}}', $c['detail_page_id']);
		pg_assert_same('{{tab:cart}}', $c['add_to_cart_next_page_id'], "$wk: the notice names this shop's cart");
		pg_assert_contains('"catalog_add_to_cart"', json_encode($w[$wk]['tree']), "$wk: Add to cart");
	}
	foreach (array('mini', 'one', 'plus') as $mk) {
		$c = $w['price_' . $mk]['config'];
		pg_assert_same(array('{{product_group:phone_' . $mk . '}}', 1, 'price', 'ASC'), array($c['product_group_id'], $c['max_results'], $c['order_by_field'], $c['order_by_direction']), "price_$mk: the model's cheapest size");
		pg_assert_same('', trim($c['empty_message']), "price_$mk: no sentence with nothing on sale");
		pg_assert_true($c['empty_message'] !== '', "price_$mk: '' would print the listing's own sentence");
	}
	pg_assert_same('{{tab:buy}}', $w['product_detail']['config']['catalog_listing_page_id'], 'the breadcrumb starts at the buy page');
	pg_assert_same('{{tab:checkout}}', $w['cart']['config']['next_page_id_with_shipping']);
	pg_assert_same('{{tab:order}}', $w['checkout']['config']['next_page_id']);
	pg_assert_same('{{tab:email_order}}', $w['checkout']['config']['order_receipt_email_page_id']);
	pg_assert_same('order_view', $w['email_order']['config']['regionType']);
	$receipt = json_encode($w['email_order']['tree']);
	foreach (array('__order_no', '__order_total', '__billing_address_html', '__shipping_address_html', '__item_short_description') as $t) {
		pg_assert_contains('"' . $t . '"', $receipt, "receipt shows $t");
	}
}

// Every price of a listing has the reference price line under it, in a box
// that goes when the product has none.
function test_launch_shop_cards_show_the_reference_price()
{
	$d = _test_launch_shop_load();
	$listings = 0;
	foreach ($d['shop']['widgets'] as $wk => $w) {
		if ($w['config']['regionType'] !== 'catalog_listing') continue;
		$listings++;
		$json = json_encode($w['tree']);
		pg_assert_same(1, substr_count($json, '"__price_formatted"'), "$wk: one price");
		$nodes = array();
		_test_launch_nodes($w['tree'], $nodes);
		$lines = 0;
		foreach ($nodes as $n) {
			if (($n['props']['_label'] ?? '') !== lang('Reference Price')) continue;
			$lines++;
			pg_assert_contains('pg-hide-if-empty', $n['props']['cssClass'], "$wk: the line goes when empty");
			pg_assert_same(array('__reference_label', '__reference_price'), array($n['children'][0]['props']['_bindings']['text'], $n['children'][1]['props']['_bindings']['text']), "$wk: the label, then the amount");
		}
		pg_assert_same(1, $lines, "$wk: the reference line");
	}
	pg_assert_same(7, $listings, 'the sizes and the From price of each model, the accessories');
}

// Every accessory brings a picture of its own, and the card shows the
// product's picture in a frame that goes when the product has none.
function test_launch_accessories_show_their_pictures()
{
	$d = _test_launch_shop_load();
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-launch';
	$products = $d['shop']['catalog']['groups']['accessories']['products'];
	$pictures = array();
	foreach ($products as $p) {
		$path = $dir . '/' . ($p['image'] ?? '');
		pg_assert_true(!empty($p['image']) && is_file($path), $p['sku'] . ': its picture is in the template\'s folder');
		// _pg_tpl_catalog_file() takes no other name, and files it under this
		// name for the whole site, so the template's own word stands in it.
		pg_assert_true((bool)preg_match('/^launch-[a-z0-9-]+\.jpg$/', $p['image'] ?? ''), $p['sku'] . ': a name of its own on the site');
		if (is_file($path)) $pictures[$p['sku']] = md5_file($path);
	}
	pg_assert_same(count($products), count(array_unique($pictures)), 'no picture on two products');

	$nodes = array();
	_test_launch_nodes($d['shop']['widgets']['accessory_catalog']['tree'], $nodes);
	$frames = 0;
	foreach ($nodes as $n) {
		if (($n['props']['_bindings']['eo_visible_if'] ?? '') !== 'catalog_item_has_image') continue;
		$frames++;
		pg_assert_same(array('src' => '__image_url', 'alt' => '__short_description'), $n['children'][0]['props']['_bindings'], 'the product\'s picture, named by the product');
	}
	pg_assert_same(1, $frames, 'one picture frame, drawn only with a picture');
	pg_assert_false(strpos(json_encode($d['shop']['widgets']['accessory_catalog']['tree']), 'bi-bag') !== false, 'no icon shared by every card');
}

// The product page takes reviews with stars and questions, each its own
// Comments widget under the product.
function test_launch_product_page_reviews_and_questions()
{
	$d = _test_launch_shop_load();
	$p = _test_launch_shop_page('product');
	pg_assert_true($p['comments']['rating'] && $p['comments']['login'] && $p['comments']['allow_new'], 'stars, signed in, open');
	pg_assert_same(lang('Review'), $p['comments']['label']);
	preg_match_all('/"templateWidget":"(product_[a-z]+)"/', json_encode($p['tree']), $m);
	pg_assert_same(array('product_detail', 'product_reviews', 'product_questions'), $m[1], 'the product, its reviews, its questions');
	$w = $d['shop']['widgets'];
	pg_assert_same('starter', $w['product_detail']['tree'], 'the editor\'s own layout, which draws the reference price line under the price');
	pg_assert_same('questions', pg_product_question_widget_shows($w['product_questions']['config']));
	pg_assert_true(pg_product_question_widget_shows($w['product_reviews']['config']) !== 'questions', 'the reviews are no questions');
}

// The guest parcel lookup: under the order, and in the footer while the
// shop is on.
function test_launch_links_the_parcel_lookup()
{
	$d = _test_launch_shop_load();
	pg_assert_contains('track_shipment.php', $d['track_url']);
	pg_assert_contains(json_encode($d['track_url']), json_encode(_test_launch_shop_page('order')['tree']), 'the order page');
	pg_assert_same(defined('ECOMMERCE') && ECOMMERCE, strpos(json_encode($d['footer']), json_encode($d['track_url'])) !== false, 'the footer only with the shop');
}

function test_launch_shop_links_name_template_pages()
{
	$d = _test_launch_shop_load();
	$known = array_flip(_test_launch_page_keys());
	preg_match_all('/\{\{(?:page|tab):([a-z0-9_]+)\}\}/', json_encode($d['shop']), $m);
	pg_assert_true(count(array_unique($m[1])) >= 8, 'links found');
	foreach (array_unique($m[1]) as $key) pg_assert_true(isset($known[$key]), "link {{page:$key}} names a template page");
	$nodes = array();
	foreach ($d['shop']['pages'] as $p) _test_launch_nodes($p['tree'], $nodes);
	foreach ($d['shop']['widgets'] as $wd) _test_launch_nodes($wd['tree'], $nodes);
	foreach ($nodes as $n) {
		foreach (preg_split('/\s+/', (string)($n['props']['cssClass'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $c) {
			pg_assert_false((bool)preg_match('/^(pre|pev|pf|pdp|pm|pc|pl)-/', $c), "class $c is not another template's");
		}
	}
}

function test_launch_shop_turkish_words()
{
	$map = pg_test_language_map('tr');
	$src = file_get_contents(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-launch/shop.php');
	preg_match_all("/lang\\('((?:[^'\\\\]|\\\\.)*)'\\)/", $src, $m);
	foreach (array_unique($m[1]) as $raw) {
		$key = stripslashes($raw);
		pg_assert_true(isset($map[$key]) && $map[$key] !== '', "Turkish for '$key'");
		if (strpos($key, 'Orbit') !== false && isset($map[$key])) pg_assert_contains('Orbit', $map[$key], "'$key' keeps the name Orbit");
		if (stripos($key, 'trade-in') !== false && isset($map[$key])) pg_assert_true(mb_stripos($map[$key], 'takas', 0, 'UTF-8') !== false, "'$key' says takas");
	}
}
