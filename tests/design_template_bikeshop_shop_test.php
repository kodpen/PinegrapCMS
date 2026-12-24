<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Bike Shop design template's shop
 * (includes/design_templates/pinegrap-bikeshop/shop.php): the catalog has
 * the four groups of the data with one product for each item, a bike in
 * every frame size, at the prices the public pages show; a card prints its
 * product's own description; the home's shop sections are listings; only parts and accessories are posted; every page and widget needs
 * the shop, the listings and the shop pages point at each other, every
 * link names a page of the finished template, the ids and classes are the
 * template's own, no fixed date and every literal has its Turkish.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/design_template_bikeshop_test.php');

// The shop as the template file reads it: parts.php, cards.php, mail.php,
// then shop.php in the same scope. Read once per run.
// The loop areas of a tree.
function _test_bikeshops_loops($tree)
{
	$nodes = array();
	_test_bikeshop_nodes($tree, $nodes);
	return array_values(array_filter($nodes, function ($n) { return ($n['type'] ?? '') === 'loop_area'; }));
}

function _test_bikeshops_load()
{
	static $out = null;
	if ($out !== null) return $out;
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-bikeshop';
	include $dir . '/parts.php';
	include $dir . '/cards.php';
	include $dir . '/mail.php';
	$data = function () use (&$products, &$product_prices, &$product_groups, &$frame_sizes, &$shop) {
		return array($products, $product_prices, $product_groups, $frame_sizes, $shop);
	};
	$before = $data();
	$part = include $dir . '/shop.php';
	$pages = array();
	foreach ($part['pages'] as $p) $pages[$p['key']] = $p;
	$out = array('part' => $part, 'pages' => $pages, 'before' => $before, 'after' => $data(),
		'products' => $products, 'product_prices' => $product_prices, 'product_groups' => $product_groups,
		'frame_sizes' => $frame_sizes, 'money' => $money, 'sku' => $product_sku);
	return $out;
}

function test_bikeshop_shop_catalog_follows_the_data()
{
	$d = _test_bikeshops_load();
	pg_assert_same($d['before'], $d['after'], 'shop.php leaves the data as it is');
	$catalog = $d['part']['catalog'];
	pg_assert_same('pinegrap_bikeshop_catalog', $catalog['folder']);
	pg_assert_same(2, count($catalog['details']), 'the Details tab');
	pg_assert_same(array('bikes', 'parts', 'accessories', 'vouchers'), array_keys($catalog['groups']), 'the four groups');
	$skus = array();
	foreach ($catalog['groups'] as $g => $group) {
		pg_assert_same('root', $group['parent'], "$g under the site's top group");
		pg_assert_same($d['product_groups'][$g]['title'], $group['title'], "$g: the data's title");
		pg_assert_true($group['description'] !== '' && $group['keywords'] !== '', "$g: description and keywords");
		$expect = array();
		$lead = array();
		foreach ($d['products'] as $key => $p) {
			if ($p['group'] !== $g) continue;
			$code = call_user_func($d['sku'], $key);
			// The featured bikes lead the group.
			if ($g === 'bikes' && !empty($p['featured'])) $lead[$code] = $d['product_prices'][$key];
			$expect[$code] = $d['product_prices'][$key];
		}
		$got = array();
		foreach ($group['products'] as $p) {
			pg_assert_true(strpos($p['sku'], $d['product_groups'][$g]['sku']) === 0, $p['sku'] . ': the group\'s code');
			pg_assert_true((bool)preg_match('/^BKS-(BIKE|PART|ACC|GIFT)-[A-Z0-9-]+$/', $p['sku']), $p['sku'] . ': a SKU of letters, digits and hyphens');
			pg_assert_false(isset($skus[$p['sku']]), $p['sku'] . ': no SKU twice');
			$skus[$p['sku']] = true;
			$got[$p['sku']] = $p['price'];
			pg_assert_true($p['title'] !== '' && $p['description'] !== '' && $p['keywords'] !== '', $p['sku'] . ': title, description and keywords');
			pg_assert_same(in_array($g, array('parts', 'accessories'), true), $p['shippable'], $p['sku'] . ': only parts and accessories are posted');
			pg_assert_true(empty($p['donation']), $p['sku'] . ': a voucher has its price');
		}
		$expect = array_merge($lead, array_diff_key($expect, $lead));
		pg_assert_same($expect, $got, "$g: one product per item in the data's order, the featured bikes first, at its prices");
	}
	// A bike is one product: its name is the bike's, its words list every
	// frame size with its riders; the newest bikes of the home are featured.
	$featured = array();
	foreach ($catalog['groups']['bikes']['products'] as $p) {
		pg_assert_false((bool)preg_match('/-(S|M|L|XL)$/', $p['sku']), $p['sku'] . ': no size in the code');
		foreach ($d['frame_sizes'] as $size => $riders) pg_assert_contains(sprintf(lang('%1$s: %2$s'), $size, $riders), $p['description'], $p['sku'] . ": size $size and its riders");
		if (!empty($p['featured'])) $featured[] = $p['sku'];
	}
	$want = array();
	foreach ($d['products'] as $key => $p) {
		if ($p['group'] === 'bikes' && !empty($p['featured'])) $want[] = call_user_func($d['sku'], $key);
	}
	pg_assert_same($want, $featured, 'the newest bikes featured');
	$titles = array();
	foreach ($catalog['groups'] as $group) foreach ($group['products'] as $p) $titles[] = $p['title'];
	pg_assert_same(count($titles), count(array_unique($titles)), 'no two products share a name');
	foreach (array('parts', 'accessories', 'vouchers') as $g) {
		foreach ($catalog['groups'][$g]['products'] as $p) pg_assert_true(empty($p['featured']), $p['sku'] . ': not featured');
	}
}

function test_bikeshop_shop_parts_need_the_shop()
{
	$d = _test_bikeshops_load();
	pg_assert_same(array('pages', 'widgets', 'catalog'), array_keys($d['part']));
	pg_assert_same(array('shop', 'product', 'cart', 'checkout', 'order', 'email_order'), array_keys($d['pages']), 'the shop\'s pages');
	$shop_keys = _test_bikeshop_shop_keys();
	foreach ($d['pages'] as $key => $p) {
		pg_assert_true(in_array($key, $shop_keys, true), "$key is a shop page of the template");
		pg_assert_same('ecommerce', $p['requires'] ?? '', "$key needs the shop");
		pg_assert_true((bool)preg_match('/^[a-z0-9-]+$/', $p['name']), "$key: the page name is an address");
		pg_assert_same('root', $p['tree']['type'], "$key: a page tree");
	}
	foreach ($d['part']['widgets'] as $wk => $w) pg_assert_same('ecommerce', $w['requires'], "widget $wk needs the shop");
	pg_assert_same('private', $d['pages']['email_order']['folder'], 'the receipt is private');
	foreach (array('cart', 'checkout', 'order') as $key) pg_assert_true($d['pages'][$key]['noindex'], "$key is not indexed");
	pg_assert_false($d['pages']['product']['noindex'], 'product pages are indexed');
	pg_assert_false(isset($d['pages']['shop']['noindex']), 'the shop is indexed');
	pg_assert_true(mb_strlen($d['pages']['shop']['meta_description'], 'UTF-8') <= 160, 'shop: meta description fits a result line');
}

function test_bikeshop_shop_widgets_point_at_each_other()
{
	$d = _test_bikeshops_load();
	$w = $d['part']['widgets'];
	pg_assert_same(array('bike_catalog', 'part_catalog', 'accessory_catalog', 'voucher_catalog', 'home_bikes', 'home_parts', 'cart_link', 'product_detail', 'cart', 'checkout', 'order_view', 'email_order'), array_keys($w));
	$placed = array();
	foreach ($d['pages'] as $p) {
		preg_match_all('/"templateWidget":"([a-z_]+)"/', json_encode($p['tree']), $m);
		foreach ($m[1] as $k) $placed[$k] = $p['key'];
	}
	$slugs = array();
	foreach ($w as $wk => $def) {
		// The home's listings are placed by pages_public.php.
		if ($def['page'] !== '' && $def['page'] !== 'home') pg_assert_same($def['page'], $placed[$wk] ?? '', "widget $wk sits on its page");
		$slugs[$def['slug']][] = $wk;
	}
	pg_assert_same(array('order_view', 'email_order'), $slugs[lang('order')], 'only the order views share a slug');
	pg_assert_same(count($w) - 1, count($slugs), 'every other slug is its own');
	$listings = array('bike_catalog' => 'bikes', 'part_catalog' => 'parts', 'accessory_catalog' => 'accessories', 'voucher_catalog' => 'vouchers');
	foreach ($listings as $wk => $group) {
		$c = $w[$wk]['config'];
		pg_assert_same('catalog_listing', $c['regionType']);
		pg_assert_same('{{product_group:' . $group . '}}', $c['product_group_id'], "$wk lists its group");
		pg_assert_same('{{tab:product}}', $c['detail_page_id']);
		pg_assert_same('{{tab:cart}}', $c['add_to_cart_next_page_id'], 'the notice names this shop\'s cart');
		pg_assert_true($c['empty_message'] !== '', "$wk: words for an empty group");
		$tree = json_encode($w[$wk]['tree']);
		foreach (array('"catalog_add_to_cart"', '"__detail_url"', '"__price_formatted"', '"__short_description"', '"__description"') as $t) pg_assert_contains($t, $tree, "$wk card: $t");
		$loop_nodes = array();
		foreach (_test_bikeshops_loops($w[$wk]['tree']) as $loop) $loop_nodes[] = $loop;
		pg_assert_same(1, count($loop_nodes), "$wk: one loop of the group's products");
		pg_assert_false(strpos(json_encode($loop_nodes), '"contentType":"paragraph"') !== false, "$wk card: no unbound paragraph repeats one product's words");
		foreach ($d['products'] as $key => $p) {
			if ($p['group'] !== $group) continue;
			pg_assert_contains(json_encode(call_user_func($d['money'], $d['product_prices'][$key])), $tree, "$wk: the sample card's price from the table");
			break;
		}
	}
	pg_assert_same('{{tab:shop}}', $w['product_detail']['config']['catalog_listing_page_id'], 'the breadcrumb starts at the shop');
	pg_assert_same('{{tab:checkout}}', $w['cart']['config']['next_page_id_with_shipping']);
	pg_assert_same('{{tab:checkout}}', $w['cart']['config']['next_page_id_without_shipping']);
	pg_assert_same('{{tab:order}}', $w['checkout']['config']['next_page_id']);
	pg_assert_same('{{tab:email_order}}', $w['checkout']['config']['order_receipt_email_page_id']);
	pg_assert_same('order_view', $w['email_order']['config']['regionType']);
	$receipt = json_encode($w['email_order']['tree']);
	foreach (array('__order_no', '__order_date', '__order_total', '__order_shipping', '__billing_address_html', '__shipping_address_html', '__item_short_description', '__item_qty', '__item_total') as $t) {
		pg_assert_contains('"' . $t . '"', $receipt, "receipt shows $t");
	}
	pg_assert_contains('"has_shipping"', $receipt, 'the postage and the delivery address only when posted');
	$page = json_encode($d['pages']['email_order']['tree']);
	pg_assert_contains('"templateShared":"email_header"', $page, 'the shared e-mail header');
	pg_assert_contains('"templateShared":"email_footer"', $page, 'the shared e-mail footer');
}

function test_bikeshop_shop_links_ids_and_classes()
{
	$d = _test_bikeshops_load();
	$known = array_flip(_test_bikeshop_page_keys());
	preg_match_all('/\{\{(?:page|tab):([a-z0-9_]+)\}\}/', json_encode($d['part']), $m);
	pg_assert_true(count(array_unique($m[1])) >= 9, 'links found');
	foreach (array_unique($m[1]) as $key) pg_assert_true(isset($known[$key]), "link {{page:$key}} names a template page");
	$trees = array();
	foreach ($d['pages'] as $key => $p) $trees[$key] = $p['tree'];
	foreach ($d['part']['widgets'] as $key => $wd) {
		if (is_array($wd['tree'])) $trees['widget ' . $key] = $wd['tree'];
	}
	$ids = array();
	foreach ($trees as $key => $tree) {
		$nodes = array();
		_test_bikeshop_nodes($tree, $nodes);
		foreach ($nodes as $n) {
			foreach (preg_split('/\s+/', (string)($n['props']['cssClass'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $c) {
				if (preg_match('/^([a-z]{3})-/', $c, $pre) && $pre[1][0] === 'p') pg_assert_true($pre[1] === 'pbs', "$key: class $c is not another template's");
				pg_assert_false((bool)preg_match('/^[pm][trblxy]?(-[a-z]{2,3})?-[6-9]$/', $c), "$key: class $c exists in Bootstrap 5.3");
				pg_assert_false((bool)preg_match('/^(text-)?opacity-/', $c), "$key: no faded text ($c)");
				pg_assert_false((bool)preg_match('/^rounded(-[1-5]|-pill)$/', $c), "$key: square corners ($c)");
			}
			$id = (string)($n['props']['id'] ?? '');
			if ($id === '') continue;
			pg_assert_true(strpos($id, 'bikeshop-') === 0, "$key: id $id is the template's");
			pg_assert_false(isset($ids[$id]), "id $id once");
			$ids[$id] = true;
		}
	}
	foreach (array('bikes', 'parts', 'accessories', 'vouchers', 'workshop') as $s) pg_assert_true(isset($ids['bikeshop-shop-' . $s]), "shop: search section $s");
	$nodes = array();
	_test_bikeshop_nodes($d['pages']['shop']['tree'], $nodes);
	$levels = array();
	foreach ($nodes as $n) {
		if (preg_match('/^h([1-6])$/', (string)($n['props']['tag'] ?? ''), $hm)) $levels[] = (int)$hm[1];
	}
	$set = array_values(array_unique($levels));
	sort($set);
	pg_assert_same(range(1, max($set)), $set, 'shop: no heading level skipped');
	// No year or month in the pages' words; the prices are figures.
	$json = json_encode(array($d['pages'], $d['part']['widgets']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	pg_assert_false((bool)preg_match('/\b(19|20)[0-9]{2}\b/', $json), 'no year in the shop');
	pg_assert_false((bool)preg_match('/\b(January|February|March|April|June|July|August|September|October|November|December)\b/', $json), 'no month in the shop');
}

// Every literal has its Turkish; a voucher reads "hediye çeki", the
// workshop "atölye", a part "parça".
function test_bikeshop_shop_turkish_words()
{
	$map = pg_test_language_map('tr');
	$src = file_get_contents(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-bikeshop/shop.php');
	preg_match_all("/lang\\('((?:[^'\\\\]|\\\\.)*)'\\)/", $src, $m);
	foreach (array_unique($m[1]) as $raw) {
		$key = stripslashes($raw);
		pg_assert_true(isset($map[$key]) && $map[$key] !== '', "shop.php: Turkish for '$key'");
		if (!isset($map[$key]) || preg_match('/^[a-z0-9-]+$/', $key)) continue;
		$tr = mb_strtolower($map[$key], 'UTF-8');
		if (preg_match('/\bvouchers?\b/i', $key)) pg_assert_true(mb_strpos($tr, 'hediye çek', 0, 'UTF-8') !== false, "'$key' says hediye çeki");
		if (preg_match('/\bworkshop\b/i', $key)) pg_assert_true(mb_strpos($tr, 'atölye', 0, 'UTF-8') !== false, "'$key' says atölye");
		if (preg_match('/\bparts?\b/i', $key)) pg_assert_true(mb_strpos($tr, 'parça', 0, 'UTF-8') !== false, "'$key' says parça");
	}
}

// A card's words are its product's own description: the paragraph the
// loop repeats is bound to the description token, and the sample's words
// are the canvas's only.
function test_bikeshop_shop_card_prints_its_products_description()
{
	$d = _test_bikeshops_load();
	foreach (array('bike_catalog', 'part_catalog', 'accessory_catalog', 'voucher_catalog') as $wk) {
		$texts = array();
		$nodes = array();
		_test_bikeshop_nodes($d['part']['widgets'][$wk]['tree'], $nodes);
		foreach ($nodes as $n) {
			if (($n['props']['_label'] ?? '') !== lang('Description')) continue;
			pg_assert_same('__description', $n['props']['_bindings']['text'] ?? '', "$wk: the description is bound");
			pg_assert_contains('pbs-card-text', $n['props']['cssClass'], "$wk: cut to three lines");
			$texts[] = $n['props']['text'];
		}
		pg_assert_same(1, count($texts), "$wk: one description per card");
	}
}

// The home's two shop sections are listings, so a site whose shop is
// switched off draws neither: the newest bikes with their buttons, and the
// parts strip with its way to the shop. Each holds every link to the shop.
function test_bikeshop_shop_home_sections_are_listings()
{
	$d = _test_bikeshops_load();
	$w = $d['part']['widgets'];
	foreach (array('home_bikes' => 'bikes', 'home_parts' => 'parts') as $wk => $group) {
		pg_assert_same('home', $w[$wk]['page'], "$wk sits on the home");
		pg_assert_same('ecommerce', $w[$wk]['requires'], "$wk needs the shop");
		pg_assert_same('catalog_listing', $w[$wk]['config']['regionType'], "$wk is a listing: it draws nothing with the shop off");
		pg_assert_same('{{product_group:' . $group . '}}', $w[$wk]['config']['product_group_id'], "$wk lists its group");
		$tree = json_encode($w[$wk]['tree'], JSON_UNESCAPED_UNICODE);
		pg_assert_contains('"type":"loop_area"', $tree, "$wk: a loop of the group's products");
		pg_assert_contains('{{page:shop}}', $tree, "$wk: its way to the shop goes with it");
	}
	pg_assert_contains('{{page:sizes}}', json_encode($w['home_bikes']['tree']), 'the newest bikes lead to the sizes page');
	pg_assert_contains('"_label":"' . lang('Section Title') . '"', json_encode($w['home_bikes']['tree'], JSON_UNESCAPED_UNICODE), 'the newest bikes\' title is the listing\'s');
	pg_assert_contains('"tag":"section"', json_encode($w['home_parts']['tree']), 'the parts strip is the listing\'s whole section');
	pg_assert_contains('"id":"bikeshop-home-parts"', json_encode($w['home_parts']['tree']), 'the parts strip keeps its anchor');
}

// The shop page's groups and the ordering steps are drawn by its listings,
// so with the shop switched off the page shows nothing that speaks of
// buying; its own tree keeps the header and the way to the workshop.
function test_bikeshop_shop_page_draws_its_shop_inside_listings()
{
	$d = _test_bikeshops_load();
	$w = $d['part']['widgets'];
	$page = json_encode($d['pages']['shop']['tree'], JSON_UNESCAPED_UNICODE);
	$listings = array('bike_catalog' => 'bikes', 'part_catalog' => 'parts', 'accessory_catalog' => 'accessories', 'voucher_catalog' => 'vouchers');
	foreach ($listings as $wk => $group) {
		pg_assert_contains('"templateWidget":"' . $wk . '"', $page, "shop: places $wk");
		$tree = json_encode($w[$wk]['tree'], JSON_UNESCAPED_UNICODE);
		pg_assert_contains('"tag":"section"', $tree, "$wk: the group's whole section is the listing's");
		pg_assert_contains('"id":"bikeshop-shop-' . $group . '"', $tree, "$wk: the section keeps its anchor");
		pg_assert_contains('"_label":"' . lang('Section Title') . '"', $tree, "$wk: the group's header is the listing's");
	}
	pg_assert_false(strpos($page, '"_label":"' . lang('Section Title') . '"') !== false, 'shop: no group header outside a listing');
	foreach (array(lang('Ordering online'), lang('Find Your Frame Size'), lang('Ask for a Bike Fit'), lang('Pay online')) as $words) {
		pg_assert_false(strpos($page, $words) !== false, "shop: '$words' only inside a listing");
	}
	$vouchers = json_encode($w['voucher_catalog']['tree'], JSON_UNESCAPED_UNICODE);
	pg_assert_contains(lang('Ordering online'), $vouchers, 'the ordering steps close the vouchers\' listing');
	pg_assert_contains('{{page:sizes}}', json_encode($w['bike_catalog']['tree']), 'the bikes\' listing leads to the sizes');
	pg_assert_contains('{{page:service_request}}', $page, 'shop: the way to the workshop stays with the shop off');
	pg_assert_contains('{{page:workshop}}', $page, 'shop: the workshop\'s prices');
}

// A bike is one product in every size, so its page leads to the size chart
// and to a fit.
function test_bikeshop_shop_product_page_leads_to_the_sizes()
{
	$d = _test_bikeshops_load();
	$tree = json_encode($d['pages']['product']['tree'], JSON_UNESCAPED_UNICODE);
	pg_assert_contains('"templateWidget":"product_detail"', $tree, 'the product');
	pg_assert_contains('{{page:sizes}}', $tree, 'the size chart');
	pg_assert_contains('{{page:fit_request}}', $tree, 'a fit');
	foreach (array_keys($d['frame_sizes']) as $size) pg_assert_contains($size, $tree, "size $size named");
}
