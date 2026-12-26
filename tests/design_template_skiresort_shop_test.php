<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Ski Resort design template's shop
 * (includes/design_templates/pinegrap-skiresort/shop.php): the catalog has
 * a product for each lift pass, season pass and rental item at the prices
 * the passes and rental pages show, none shipped; every page and widget
 * needs the shop, the listings and the shop pages point at each other,
 * every link names a page of the finished template, the ids and classes
 * are the template's own, no fixed date and every literal has its Turkish.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The page keys of the finished template (_test_sk_page_keys()).
require_once __DIR__ . '/design_template_skiresort_test.php';

// The shop as the template file reads it: parts.php, cards.php, mail.php,
// then shop.php in the same scope. Read once per run.
function _test_skshop_load()
{
	static $out = null;
	if ($out !== null) return $out;
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-skiresort';
	include $dir . '/parts.php';
	include $dir . '/cards.php';
	include $dir . '/mail.php';
	$data = function () use (&$lift_passes, &$lift_pass_prices, &$season_passes, &$season_pass_prices, &$rental, &$rental_prices) {
		return array($lift_passes, $lift_pass_prices, $season_passes, $season_pass_prices, $rental, $rental_prices);
	};
	$before = $data();
	$shop = include $dir . '/shop.php';
	$pages = array();
	foreach ($shop['pages'] as $p) $pages[$p['key']] = $p;
	$out = array('shop' => $shop, 'pages' => $pages, 'before' => $before, 'after' => $data(),
		'lift_passes' => $lift_passes, 'lift_pass_prices' => $lift_pass_prices,
		'season_passes' => $season_passes, 'season_pass_prices' => $season_pass_prices,
		'rental' => $rental, 'rental_prices' => $rental_prices, 'money' => $money);
	return $out;
}

function test_skiresort_shop_catalog_follows_the_data()
{
	$d = _test_skshop_load();
	pg_assert_same($d['before'], $d['after'], 'shop.php leaves the data as it is');
	$catalog = $d['shop']['catalog'];
	pg_assert_same('pinegrap_skiresort_catalog', $catalog['folder']);
	pg_assert_same(3, count($catalog['details']), 'the Details tab');
	pg_assert_same(array('lift_passes', 'season_passes', 'rental', 'gift_cards'), array_keys($catalog['groups']), 'four groups');
	$want = array(
		'lift_passes'   => array('SKI-PASS-', $d['lift_passes'], $d['lift_pass_prices']),
		'season_passes' => array('SKI-SEASON-', $d['season_passes'], $d['season_pass_prices']),
		'rental'        => array('SKI-RENT-', $d['rental'], $d['rental_prices']),
	);
	$skus = array();
	foreach ($want as $g => list($prefix, $items, $prices)) {
		$group = $catalog['groups'][$g];
		pg_assert_same('root', $group['parent'], "$g under the site's top group");
		pg_assert_true($group['title'] !== '' && $group['description'] !== '', "$g: title and description");
		$expect = array();
		foreach ($items as $key => $item) $expect[$prefix . strtoupper(str_replace('_', '-', $key))] = $prices[$key];
		$got = array();
		$featured = 0;
		foreach ($group['products'] as $p) {
			pg_assert_true((bool)preg_match('/^SKI-(PASS|SEASON|RENT)-[A-Z0-9-]+$/', $p['sku']), $p['sku'] . ': a SKU of letters, digits and hyphens');
			pg_assert_false(isset($skus[$p['sku']]), $p['sku'] . ': no SKU twice');
			$skus[$p['sku']] = true;
			$got[$p['sku']] = $p['price'];
			pg_assert_true($p['title'] !== '' && $p['description'] !== '' && $p['keywords'] !== '', $p['sku'] . ': title, description and keywords');
			pg_assert_same(false, $p['shippable'], $p['sku'] . ': nothing is shipped');
			if (!empty($p['featured'])) $featured++;
		}
		pg_assert_same($expect, $got, "$g: a product per item in the data's order, at its prices");
		pg_assert_same(1, $featured, "$g: one product featured");
	}
}

// The gift cards: made as gift card products whose e-mail carries the code,
// sold on the buy passes page.
function test_skiresort_shop_gift_cards()
{
	$d = _test_skshop_load();
	$products = $d['shop']['catalog']['groups']['gift_cards']['products'];
	pg_assert_same(array('SKI-GIFT-DAY', 'SKI-GIFT-WEEK'), array_column($products, 'sku'));
	foreach ($products as $p) {
		pg_assert_same('1', _pg_tpl_gift_card_columns($p)['gift_card'], $p['sku'] . ': a gift card');
		pg_assert_contains('^^code^^', $p['gift_card']['body'], $p['sku'] . ': the e-mail gives the code');
		pg_assert_same(false, $p['shippable'], $p['sku'] . ': nothing is shipped');
	}
	pg_assert_same('{{product_group:gift_cards}}', $d['shop']['widgets']['gift_card_catalog']['config']['product_group_id']);
	pg_assert_contains('"id":"skr-shop-gifts"', json_encode($d['pages']['buy_passes']['tree']), 'the footer\'s link has its section');
}

// Every rental item brings a picture of its own; the rental lists show the
// product's picture in a frame that goes when the product has none, and the
// passes and gift cards keep their group's icon.
function test_skiresort_rental_shows_its_pictures()
{
	$d = _test_skshop_load();
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-skiresort';
	$products = $d['shop']['catalog']['groups']['rental']['products'];
	$pictures = array();
	foreach ($products as $p) {
		$path = $dir . '/' . ($p['image'] ?? '');
		pg_assert_true(!empty($p['image']) && is_file($path), $p['sku'] . ': its picture is in the template\'s folder');
		// _pg_tpl_catalog_file() takes no other name, and files it under this
		// name for the whole site, so the template's own word stands in it.
		pg_assert_true((bool)preg_match('/^skiresort-[a-z0-9-]+\.jpg$/', $p['image'] ?? ''), $p['sku'] . ': a name of its own on the site');
		if (is_file($path)) $pictures[$p['sku']] = md5_file($path);
	}
	pg_assert_same(count($products), count(array_unique($pictures)), 'no picture on two products');

	foreach (array('rental_catalog' => 1, 'rental_list' => 1, 'lift_pass_catalog' => 0, 'season_pass_catalog' => 0, 'season_benefits' => 0, 'gift_card_catalog' => 0) as $wk => $want) {
		$nodes = array();
		_test_sk_nodes($d['shop']['widgets'][$wk]['tree'], $nodes);
		$frames = 0;
		$tiles = 0;
		foreach ($nodes as $n) {
			if (($n['props']['tag'] ?? '') === 'i') $tiles++;
			if (($n['props']['_bindings']['eo_visible_if'] ?? '') !== 'catalog_item_has_image') continue;
			$frames++;
			pg_assert_same(array('src' => '__image_url', 'alt' => '__short_description'), $n['children'][0]['props']['_bindings'], "$wk: the product's picture, named by the product");
		}
		pg_assert_same(array($want, 1 - $want), array($frames, $tiles), "$wk: the picture or the group's icon, never both");
	}
}

function test_skiresort_shop_parts_need_the_shop()
{
	$d = _test_skshop_load();
	pg_assert_same(_test_sk_shop_keys(), array_keys($d['pages']), 'the shop\'s pages');
	$all = _test_sk_page_keys();
	foreach (array_keys($d['pages']) as $key) {
		pg_assert_true(in_array($key, $all, true), "$key is a page of the template");
		pg_assert_same('ecommerce', $d['pages'][$key]['requires'] ?? '', "$key needs the shop");
		pg_assert_true((bool)preg_match('/^[a-z0-9-]+$/', $d['pages'][$key]['name']), "$key: the page name is an address");
	}
	foreach ($d['shop']['widgets'] as $wk => $w) pg_assert_same('ecommerce', $w['requires'], "widget $wk needs the shop");
	pg_assert_same('private', $d['pages']['email_order']['folder'], 'the receipt is private');
	foreach (array('cart', 'checkout', 'order') as $key) pg_assert_true($d['pages'][$key]['noindex'], "$key is not indexed");
	pg_assert_false($d['pages']['product']['noindex'], 'product pages are indexed');
	foreach (array('buy_passes', 'rental_shop') as $key) {
		pg_assert_false(isset($d['pages'][$key]['noindex']), "$key is indexed");
		pg_assert_true(mb_strlen($d['pages'][$key]['meta_description'], 'UTF-8') <= 160, "$key: meta description fits a result line");
	}
}

function test_skiresort_shop_widgets_point_at_each_other()
{
	$d = _test_skshop_load();
	$w = $d['shop']['widgets'];
	pg_assert_same(array('lift_pass_catalog', 'season_pass_catalog', 'gift_card_catalog', 'rental_catalog',
		'home_lift', 'home_season', 'home_rental', 'passes_lift', 'passes_season', 'passes_rental', 'season_benefits', 'rental_list', 'cart_link', 'product_detail', 'product_reviews', 'cart', 'checkout', 'order_view', 'email_order'), array_keys($w));
	$placed = array();
	foreach ($d['pages'] as $p) {
		preg_match_all('/"templateWidget":"([a-z_]+)"/', json_encode($p['tree']), $m);
		foreach ($m[1] as $k) $placed[$k] = $p['key'];
	}
	$slugs = array();
	foreach ($w as $wk => $def) {
		if ($def['page'] !== '' && !in_array($def['page'], array('home', 'passes', 'rental'), true)) pg_assert_same($def['page'], $placed[$wk] ?? '', "widget $wk sits on its page");
		$slugs[$def['page'] . '|' . $def['slug']][] = $wk;
	}
	pg_assert_same(count($w), count($slugs), 'a slug of its own on every page');
	$listings = array(
		'lift_pass_catalog'   => array('lift_passes', $d['lift_pass_prices']['day']),
		'season_pass_catalog' => array('season_passes', $d['season_pass_prices']['family']),
		'rental_catalog'      => array('rental', $d['rental_prices']['ski_set']),
	);
	foreach ($listings as $wk => list($group, $price)) {
		$c = $w[$wk]['config'];
		pg_assert_same('catalog_listing', $c['regionType']);
		pg_assert_same('{{product_group:' . $group . '}}', $c['product_group_id'], "$wk lists its group");
		pg_assert_same('{{tab:product}}', $c['detail_page_id']);
		pg_assert_same('{{tab:cart}}', $c['add_to_cart_next_page_id'], 'the notice names this shop\'s cart');
		$tree = json_encode($w[$wk]['tree']);
		foreach (array('"catalog_add_to_cart"', '"__detail_url"', '"__price_formatted"', '"__short_description"') as $t) pg_assert_contains($t, $tree, "$wk card: $t");
		pg_assert_contains(json_encode(call_user_func($d['money'], $price)), $tree, "$wk: the sample card's price");
	}
	// The price lines of the pass cards: each group on the home and on the
	// passes page, the product's name and price from the product.
	foreach (array('lift' => 'lift_passes', 'season' => 'season_passes', 'rental' => 'rental') as $kind => $group) {
		foreach (array('home', 'passes') as $page) {
			$line = $w[$page . '_' . $kind];
			pg_assert_same(array($page, '{{product_group:' . $group . '}}'), array($line['page'], $line['config']['product_group_id']), "$page: the $kind prices");
			$tree = json_encode($line['tree']);
			foreach (array('"__short_description"', '"__detail_url"', '"__price_formatted"', '"tag":"dl"') as $t) pg_assert_contains($t, $tree, "$page $kind line: $t");
		}
	}
	// A reference price line beside every price, each card's own words.
	foreach ($w as $wk => $def) {
		if ($def['config']['regionType'] !== 'catalog_listing') continue;
		$tree = json_encode($def['tree']);
		pg_assert_same(array(1, 1, 1), array(substr_count($tree, '"__price_formatted"'), substr_count($tree, '"__reference_price"'), substr_count($tree, '"__reference_label"')), "$wk: the price and its reference");
	}
	pg_assert_same('{{tab:buy_passes}}', $w['product_detail']['config']['catalog_listing_page_id'], 'the breadcrumb starts at the buy passes page');
	pg_assert_same('{{tab:checkout}}', $w['cart']['config']['next_page_id_without_shipping']);
	pg_assert_same('{{tab:order}}', $w['checkout']['config']['next_page_id']);
	pg_assert_same('{{tab:email_order}}', $w['checkout']['config']['order_receipt_email_page_id']);
	pg_assert_same('order_view', $w['email_order']['config']['regionType']);
	$receipt = json_encode($w['email_order']['tree']);
	foreach (array('__order_no', '__order_date', '__order_total', '__billing_address_html', '__item_short_description', '__item_qty', '__item_total') as $t) {
		pg_assert_contains('"' . $t . '"', $receipt, "receipt shows $t");
	}
	pg_assert_false(strpos($receipt, '__shipping_address_html') !== false, 'nothing shipped, no shipping address');
	// One receipt serves every order: without a gift card, with one for a
	// later day, and one still waiting for its bank transfer.
	pg_assert_false(strpos($receipt, 'already gone') !== false, 'no order is told that its gift card has gone');
	pg_assert_contains('once the payment is in', $receipt);
}

function test_skiresort_shop_links_ids_and_classes()
{
	$d = _test_skshop_load();
	$known = array_flip(_test_sk_page_keys());
	preg_match_all('/\{\{(?:page|tab):([a-z0-9_]+)\}\}/', json_encode($d['shop']), $m);
	pg_assert_true(count(array_unique($m[1])) >= 9, 'links found');
	foreach (array_unique($m[1]) as $key) pg_assert_true(isset($known[$key]), "link {{page:$key}} names a template page");
	$trees = array();
	foreach ($d['pages'] as $key => $p) $trees[$key] = $p['tree'];
	foreach ($d['shop']['widgets'] as $key => $wd) {
		if (is_array($wd['tree'])) $trees['widget ' . $key] = $wd['tree'];
	}
	$ids = array();
	foreach ($trees as $key => $tree) {
		$nodes = array();
		_test_sk_nodes($tree, $nodes);
		foreach ($nodes as $n) {
			foreach (preg_split('/\s+/', (string)($n['props']['cssClass'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $c) {
				pg_assert_false((bool)preg_match('/^(pgl|pmz|pph|pvt|pre|pev|sk)-/', $c), "$key: class $c is not another template's");
				pg_assert_false((bool)preg_match('/^[pm][trblxy]?(-[a-z]{2,3})?-[6-9]$/', $c), "$key: class $c exists in Bootstrap 5.3");
				pg_assert_false((bool)preg_match('/^(text-)?opacity-/', $c), "$key: no faded text ($c)");
			}
			$id = (string)($n['props']['id'] ?? '');
			if ($id === '') continue;
			// The review form's fields carry the Comments widget's own ids.
			pg_assert_true(strpos($id, 'skr-') === 0 || strpos($id, 'comment_') === 0, "$key: id $id is the template's");
			if (strpos($id, 'comment_') === 0) continue;
			pg_assert_false(isset($ids[$id]), "id $id once");
			$ids[$id] = true;
		}
	}
	foreach (array('buy_passes', 'rental_shop') as $key) {
		$nodes = array();
		_test_sk_nodes($d['pages'][$key]['tree'], $nodes);
		$levels = array();
		foreach ($nodes as $n) {
			if (preg_match('/^h([1-6])$/', (string)($n['props']['tag'] ?? ''), $hm)) $levels[] = (int)$hm[1];
		}
		$set = array_values(array_unique($levels));
		sort($set);
		pg_assert_same(range(1, max($set)), $set, "$key: no heading level skipped");
	}
	// No year or month in the pages' words (an old page a year later); the
	// catalog's prices are figures, not years.
	$json = json_encode(array($d['pages'], $d['shop']['widgets']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	// The review stars are SVG pictures: their namespace address is no date.
	$json = str_replace('http://www.w3.org/2000/svg', '', $json);
	pg_assert_false((bool)preg_match('/\b(19|20)[0-9]{2}\b/', $json), 'no year in the shop');
	pg_assert_false((bool)preg_match('/\b(January|February|March|April|June|July|August|September|October|November|December)\b/', $json), 'no month in the shop');
}

// Every literal has its Turkish; a lift pass reads "skipass", a season pass
// "sezon kartı", rental "kiralama".
function test_skiresort_shop_turkish_words()
{
	$map = pg_test_language_map('tr');
	$src = file_get_contents(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-skiresort/shop.php');
	preg_match_all("/lang\\('((?:[^'\\\\]|\\\\.)*)'\\)/", $src, $m);
	foreach (array_unique($m[1]) as $raw) {
		$key = stripslashes($raw);
		pg_assert_true(isset($map[$key]) && $map[$key] !== '', "Turkish for '$key'");
		if (!isset($map[$key]) || preg_match('/^[a-z0-9-]+$/', $key)) continue;
		$tr = $map[$key];
		if (preg_match('/\blift pass(es)?\b/i', $key)) pg_assert_true(mb_stripos($tr, 'skipass', 0, 'UTF-8') !== false, "'$key' says skipass");
		if (preg_match('/\bseason pass(es)?\b/i', $key)) pg_assert_true(mb_stripos($tr, 'sezon kart', 0, 'UTF-8') !== false, "'$key' says sezon kartı");
		if (preg_match('/^Rental( per\b|$)/', $key)) pg_assert_true(mb_stripos($tr, 'kiralama', 0, 'UTF-8') !== false, "'$key' says kiralama");
	}
}
