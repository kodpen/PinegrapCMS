<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Theatre design template's shop
 * (includes/design_templates/pinegrap-theatre/shop.php): the catalog has a
 * product for each ticket band, each friends tier, each gift card and each gift at
 * the prices the visit and support pages show, none shipped; every page
 * and widget needs the shop, the listings and the shop pages point at each
 * other, every link names a page of the finished template, the ids and
 * classes are the template's own and every literal has its Turkish.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The page keys (_test_th_page_keys()) and the node helper
// (_test_thx_nodes()).
require_once __DIR__ . '/design_template_theatre_productions_test.php';

// The shop as the template file reads it: parts.php, mail.php, then
// shop.php in the same scope. Read once per run.
function _test_ths_load()
{
	static $out = null;
	if ($out !== null) return $out;
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-theatre';
	include $dir . '/parts.php';
	include $dir . '/mail.php';
	$before = array($tickets, $ticket_prices, $tiers, $tier_prices);
	$shop = include $dir . '/shop.php';
	$pages = array();
	foreach ($shop['pages'] as $p) $pages[$p['key']] = $p;
	$cards = array();
	foreach ($gift_cards as $key => $v) $cards[$key] = $v['price'];
	$gifts = array();
	foreach ($theatre_gifts as $key => $g) $gifts[$key] = $g['price'];
	$out = array('shop' => $shop, 'pages' => $pages, 'before' => $before,
		'after' => array($tickets, $ticket_prices, $tiers, $tier_prices),
		'tickets' => $tickets, 'ticket_prices' => $ticket_prices, 'tiers' => $tiers, 'tier_prices' => $tier_prices,
		'cards' => $cards, 'gifts' => $gifts, 'money' => $money);
	return $out;
}

function test_theatre_shop_catalog_follows_the_data()
{
	$d = _test_ths_load();
	pg_assert_same($d['before'], $d['after'], 'shop.php leaves the data as it is');
	$catalog = $d['shop']['catalog'];
	pg_assert_same('pinegrap_theatre_catalog', $catalog['folder']);
	pg_assert_same(3, count($catalog['details']), 'the Details tab');
	pg_assert_same(array('tickets', 'seats', 'concessions', 'friends', 'gift_cards', 'gifts'), array_keys($catalog['groups']), 'four groups, two inside the tickets');
	$want = array(
		'tickets'    => array('THEATRE-TICKET-', $d['ticket_prices']),
		'friends'    => array('THEATRE-FRIEND-', $d['tier_prices']),
		'gift_cards' => array('THEATRE-GIFTCARD-', $d['cards']),
		'gifts'      => array('THEATRE-DONATE-', $d['gifts']),
	);
	$skus = array();
	foreach ($want as $g => list($prefix, $prices)) {
		$group = $catalog['groups'][$g];
		pg_assert_same('root', $group['parent'], "$g under the site's top group");
		pg_assert_true($group['title'] !== '' && $group['description'] !== '', "$g: title and description");
		$expect = array();
		foreach ($prices as $key => $price) $expect[$prefix . strtoupper($key)] = $price;
		$got = array();
		$featured = 0;
		foreach ($group['products'] as $p) {
			pg_assert_false(isset($skus[$p['sku']]), $p['sku'] . ': no SKU twice');
			$skus[$p['sku']] = true;
			$got[$p['sku']] = $p['price'];
			pg_assert_true($p['title'] !== '' && $p['description'] !== '' && $p['keywords'] !== '', $p['sku'] . ': title, description and keywords');
			$columns = array_merge(_pg_tpl_product_kind($p), _pg_tpl_gift_card_columns($p));
			pg_assert_same('0', $columns['shippable'], $p['sku'] . ': nothing is shipped');
			pg_assert_same($g === 'tickets', !empty($p['gives_tickets']), $p['sku'] . ': only a ticket gives a ticket');
			pg_assert_same($g === 'gift_cards', isset($p['gift_card']), $p['sku'] . ': only a gift card is one');
			pg_assert_same($g === 'gifts', !empty($p['donation']), $p['sku'] . ': only a gift is a donation');
			if (!empty($p['featured'])) $featured++;
		}
		pg_assert_same($expect, $got, "$g: a product per item in the data's order, at its prices");
		pg_assert_same(1, $featured, "$g: one product featured");
	}
	// The seat plan's levels and the concessions hold the tickets' own
	// products, found again by their SKU, each ticket in one of them.
	$tickets = array_column($catalog['groups']['tickets']['products'], null, 'sku');
	$held = array();
	foreach (array('seats' => array('STALLS', 'CIRCLE', 'BALCONY'), 'concessions' => array('CONCESSION', 'YOUNG')) as $g => $keys) {
		pg_assert_same('tickets', $catalog['groups'][$g]['parent'], "$g inside the tickets");
		$got = array();
		foreach ($catalog['groups'][$g]['products'] as $p) {
			$got[] = str_replace('THEATRE-TICKET-', '', $p['sku']);
			$held[] = $p['sku'];
			pg_assert_same($tickets[$p['sku']], $p, $p['sku'] . ': the same product');
		}
		pg_assert_same($keys, $got, "$g: its tickets in order");
	}
	pg_assert_same(array_keys($tickets), $held, 'every ticket in one of the two');
	foreach (array_merge($d['cards'], $d['gifts']) as $key => $p) {
		foreach (array('USD', 'EUR', 'GBP', 'TRY') as $c) pg_assert_true(isset($p[$c]) && $p[$c] > 0, "$key: $c price");
	}
}

// A gift card sends its recipient a plain-text e-mail with the code; a
// ticket product is marked "Gives tickets" only where the column exists.
function test_theatre_shop_gift_cards_and_tickets()
{
	$d = _test_ths_load();
	foreach ($d['shop']['catalog']['groups']['gift_cards']['products'] as $p) {
		$cols = _pg_tpl_gift_card_columns($p);
		pg_assert_same('1', $cols['gift_card'], $p['sku'] . ': a gift card product');
		pg_assert_true(strpos($cols['gift_card_email_body'], '^^code^^') !== false, $p['sku'] . ': the e-mail carries the code');
		pg_assert_true(strpos($cols['gift_card_email_subject'] . $cols['gift_card_email_body'], '&#') === false, $p['sku'] . ': plain text, no entity');
	}
	foreach ($d['shop']['catalog']['groups']['tickets']['products'] as $p) {
		pg_assert_same(array('gives_tickets' => '1'), _pg_tpl_ticket_columns($p, true), $p['sku'] . ': gives tickets');
		pg_assert_same(array(), _pg_tpl_ticket_columns($p, false), $p['sku'] . ': no column, no mark');
	}
	pg_assert_same(array(), _pg_tpl_ticket_columns(array('sku' => 'X'), true), 'another product gives none');
}

function test_theatre_shop_parts_need_the_shop()
{
	$d = _test_ths_load();
	pg_assert_same(array('tickets', 'friends', 'product', 'cart', 'checkout', 'order', 'email_order'), array_keys($d['pages']), 'the shop\'s pages');
	$all = _test_th_page_keys();
	foreach (array_keys($d['pages']) as $key) {
		pg_assert_true(in_array($key, $all, true), "$key is a page of the template");
		pg_assert_same('ecommerce', $d['pages'][$key]['requires'] ?? '', "$key needs the shop");
	}
	foreach ($d['shop']['widgets'] as $wk => $w) pg_assert_same('ecommerce', $w['requires'], "widget $wk needs the shop");
	pg_assert_same('private', $d['pages']['email_order']['folder'], 'the receipt is private');
	foreach (array('cart', 'checkout', 'order') as $key) pg_assert_true($d['pages'][$key]['noindex'], "$key is not indexed");
	pg_assert_false($d['pages']['product']['noindex'], 'product pages are indexed');
	foreach (array('tickets', 'friends') as $key) {
		pg_assert_false(isset($d['pages'][$key]['noindex']), "$key is indexed");
		pg_assert_true(mb_strlen($d['pages'][$key]['meta_description'], 'UTF-8') <= 160, "$key: meta description fits a result line");
	}
}

function test_theatre_shop_widgets_point_at_each_other()
{
	$d = _test_ths_load();
	$w = $d['shop']['widgets'];
	pg_assert_same(array('home_seats', 'production_seats', 'visit_seats', 'visit_concessions', 'support_friends', 'ticket_catalog', 'gift_card_catalog', 'gift_catalog', 'friends_catalog', 'cart_link', 'product_detail', 'product_reviews', 'cart', 'checkout', 'order_view', 'email_order'), array_keys($w));
	$placed = array();
	foreach ($d['pages'] as $p) {
		preg_match_all('/"templateWidget":"([a-z_]+)"/', json_encode($p['tree']), $m);
		foreach ($m[1] as $k) $placed[$k] = $p['key'];
	}
	$slugs = array();
	foreach ($w as $wk => $def) {
		// The home, a production, the visit and the support page place theirs
		// (their own tests).
		if ($def['page'] !== '' && isset($d['pages'][$def['page']])) pg_assert_same($def['page'], $placed[$wk] ?? '', "widget $wk sits on its page");
		$slugs[$def['slug']][] = $wk;
	}
	pg_assert_same(array('order_view', 'email_order'), $slugs[lang('order')], 'only the order views share a slug');
	pg_assert_same(count($w) - 1, count($slugs), 'every other slug is its own');
	$listings = array(
		'home_seats'        => array('seats', $d['ticket_prices']['stalls']),
		'production_seats'  => array('seats', $d['ticket_prices']['stalls']),
		'visit_seats'       => array('seats', $d['ticket_prices']['stalls']),
		'visit_concessions' => array('concessions', $d['ticket_prices']['concession']),
		'support_friends'   => array('friends', $d['tier_prices']['best']),
		'ticket_catalog'  => array('tickets', $d['ticket_prices']['stalls']),
		'gift_card_catalog' => array('gift_cards', $d['cards']['two_seats']),
		'gift_catalog'      => array('gifts', $d['gifts']['doors']),
		'friends_catalog' => array('friends', $d['tier_prices']['best']),
	);
	foreach ($listings as $wk => list($group, $price)) {
		$c = $w[$wk]['config'];
		pg_assert_same('catalog_listing', $c['regionType']);
		pg_assert_same('{{product_group:' . $group . '}}', $c['product_group_id'], "$wk lists its group");
		pg_assert_same('{{tab:product}}', $c['detail_page_id']);
		pg_assert_same('{{tab:cart}}', $c['add_to_cart_next_page_id'], 'the notice names this shop\'s cart');
		$tree = json_encode($w[$wk]['tree']);
		// The shop pages sell from the card; the other pages' lists lead to
		// the product.
		pg_assert_same(in_array($wk, array('ticket_catalog', 'gift_card_catalog', 'gift_catalog', 'friends_catalog'), true), strpos($tree, '"catalog_add_to_cart"') !== false, "$wk: Add to cart");
		foreach (array('"__detail_url"', '"__price_formatted"', '"__short_description"', '"__description"') as $t) pg_assert_contains($t, $tree, "$wk card: $t");
		pg_assert_contains(json_encode(call_user_func($d['money'], $price)), $tree, "$wk: the sample card's price");
	}
	// A level's colour is its place in the seat plan: a swatch each for the
	// first three.
	foreach (array('home_seats', 'production_seats', 'visit_seats') as $wk) {
		$tree = json_encode($w[$wk]['tree']);
		foreach (array(1, 2, 3) as $n) {
			pg_assert_contains('pg-theatre-band-' . $n, $tree, "$wk: the colour of level $n");
			pg_assert_contains('"_bindParams":{"show_if":{"op":"eq","value":"' . $n . '"}}', $tree, "$wk: shown on row $n");
		}
	}
	pg_assert_same('{{tab:tickets}}', $w['product_detail']['config']['catalog_listing_page_id'], 'the breadcrumb starts at the tickets page');
	// A product's reviews: with stars, from signed-in buyers, under the
	// product.
	pg_assert_same('comments', $w['product_reviews']['config']['regionType']);
	$c = $d['pages']['product']['comments'];
	pg_assert_true($c['rating'] && $c['login'] && $c['allow_new'], 'reviews with stars from signed-in visitors');
	$product = json_encode($d['pages']['product']['tree']);
	pg_assert_true(strpos($product, '"product_detail"') < strpos($product, '"product_reviews"'), 'the reviews sit under the product');
	pg_assert_same('{{tab:checkout}}', $w['cart']['config']['next_page_id_without_shipping']);
	pg_assert_same('{{tab:order}}', $w['checkout']['config']['next_page_id']);
	pg_assert_same('{{tab:email_order}}', $w['checkout']['config']['order_receipt_email_page_id']);
	pg_assert_same('order_view', $w['email_order']['config']['regionType']);
	$receipt = json_encode($w['email_order']['tree']);
	foreach (array('__order_no', '__order_date', '__order_total', '__billing_address_html', '__item_short_description', '__item_qty', '__item_total') as $t) {
		pg_assert_contains('"' . $t . '"', $receipt, "receipt shows $t");
	}
	pg_assert_false(strpos($receipt, '__shipping_address_html') !== false, 'nothing shipped, no shipping address');
	pg_assert_false(strpos($receipt, '#9f1239') !== false, 'no other template\'s e-mail colour');
}

function test_theatre_shop_links_ids_and_classes()
{
	$d = _test_ths_load();
	$known = array_flip(_test_th_page_keys());
	preg_match_all('/\{\{(?:page|tab):([a-z0-9_]+)\}\}/', json_encode($d['shop']), $m);
	pg_assert_true(count(array_unique($m[1])) >= 9, 'links found');
	foreach (array_unique($m[1]) as $key) pg_assert_true(isset($known[$key]), "link {{page:$key}} names a template page");
	$nodes = array();
	foreach ($d['pages'] as $p) _test_thx_nodes($p['tree'], $nodes);
	foreach ($d['shop']['widgets'] as $wd) {
		if (is_array($wd['tree'])) _test_thx_nodes($wd['tree'], $nodes);
	}
	foreach ($nodes as $n) {
		foreach (preg_split('/\s+/', (string)($n['props']['cssClass'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $c) {
			pg_assert_false((bool)preg_match('/^(ptv|pht|pre|pev|pgy|pch|plw|pwd|pph|pcn|pmu|psc|psh|pmz|pai)-/', $c), "class $c is not another template's");
			pg_assert_false((bool)preg_match('/^(text-)?opacity-/', $c), "no faded text ($c)");
		}
		$id = (string)($n['props']['id'] ?? '');
		if ($id !== '' && strpos($id, '-') !== false) pg_assert_true(strpos($id, 'th-') === 0, "id $id is the template's");
	}
	// The public pages already use these section ids: the shop's own differ.
	$json = json_encode(array($d['pages'], $d['shop']['widgets']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	foreach (array('"th-tickets"', '"th-friends"') as $id) pg_assert_false(strpos($json, $id) !== false, "$id stays the visit and support pages'");
	// No year in the pages' words (an old page a year later).
	pg_assert_false((bool)preg_match('/\b(1[5-9]|20)[0-9]{2}\b/', str_replace('http://www.w3.org/2000/svg', '', $json)), 'no year in the shop');
}

// Every literal has its Turkish; a ticket reads "bilet", friends "dost",
// a voucher "çek", a gift card "hediye kartı".
function test_theatre_shop_turkish_words()
{
	$map = pg_test_language_map('tr');
	$src = file_get_contents(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-theatre/shop.php');
	preg_match_all("/lang\\('((?:[^'\\\\]|\\\\.)*)'\\)/", $src, $m);
	foreach (array_unique($m[1]) as $raw) {
		$key = stripslashes($raw);
		pg_assert_true(isset($map[$key]) && $map[$key] !== '', "Turkish for '$key'");
		if (!isset($map[$key]) || preg_match('/^[a-z0-9-]+$/', $key)) continue;
		$tr = $map[$key];
		if (preg_match('/\b[Tt]ickets?\b/', $key)) pg_assert_true(mb_stripos($tr, 'bilet', 0, 'UTF-8') !== false, "'$key' says bilet");
		if (preg_match('/\bFriends?\b/', $key)) pg_assert_true(mb_stripos($tr, 'dost', 0, 'UTF-8') !== false, "'$key' says dost");
		if (preg_match('/\b[Vv]ouchers?\b/', $key)) pg_assert_true(mb_stripos($tr, 'çek', 0, 'UTF-8') !== false, "'$key' says çek");
		if (preg_match('/\b[Gg]ift [Cc]ards?\b/', $key)) pg_assert_true(mb_stripos($tr, 'hediye kart', 0, 'UTF-8') !== false, "'$key' says hediye kartı");
	}
}
