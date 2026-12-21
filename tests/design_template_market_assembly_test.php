<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the assembled Marketplace design template
 * (includes/design_templates/pinegrap-market.php): it is offered with the
 * shop's catalog, carries every part's pages in order and each widget
 * once, every placed widget, shared part and page placeholder names
 * something the template defines, only the shop pages need the shop, the
 * contact page's parts are search sections, the pmk- classes equal their
 * rules, the comment threads run on the Comments widget with the reply
 * e-mail's card, and the sample makers and products survive the assembly.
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

function _test_mk_asm_tpl()
{
	static $tpl = null;
	if ($tpl === null) $tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-market.php');
	return $tpl;
}

// Every node of a tree, depth first.
function _test_mk_asm_tpl_nodes($node, &$out)
{
	if (!is_array($node)) return;
	if (isset($node['props'])) $out[] = $node;
	if (!empty($node['children']) && is_array($node['children'])) {
		foreach ($node['children'] as $child) _test_mk_asm_tpl_nodes($child, $out);
	}
}

function test_market_assembly_template_offered()
{
	$all = pg_design_templates();
	pg_assert_true(isset($all['pinegrap-market']), 'the template is offered');
	pg_assert_true(!isset($all['parts']) && !isset($all['shop']) && !isset($all['sellers']), 'the parts folder is not read as a template');
	$tpl = _test_mk_asm_tpl();
	pg_assert_true(version_compare($tpl['version'], '1.0.0', '>='), 'a version');
	pg_assert_same('bootstrap5', $tpl['framework']);
	pg_assert_same('bi-shop', $tpl['icon']);
	pg_assert_same(77, $tpl['order']);
	pg_assert_true(!isset($tpl['requires']), 'the template opens without the shop');
	pg_assert_same(5, count($tpl['highlights']));
	pg_assert_true(version_compare($tpl['version'], '1.1.0', '>='), 'raised for the reviews, Favourites and Google reviews');
	pg_assert_same(array('commerce', 'forms'), pg_design_template_features($tpl), 'Publish switches on the shop and the forms');
	pg_assert_same(array(), pg_design_template_features_unknown($tpl), 'every name known');
	pg_assert_same(array('root', 'public', 'registration', 'private'), array_keys($tpl['folders']));
	pg_assert_same('organic', $tpl['look']);
	pg_assert_same('sunset', $tpl['palette'], 'the palette the e-mails\' orange is made for');
	pg_assert_same(array('newsletter'), array_keys($tpl['contact_groups']), 'the newsletter is the only contact group');
	pg_assert_true(!empty($tpl['contact_groups']['newsletter']['subscription']), 'the newsletter takes subscriptions');
}

function test_market_assembly_template_pages_and_widgets()
{
	$tpl = _test_mk_asm_tpl();
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-market';
	include $dir . '/parts.php';
	include $dir . '/mail.php';
	$parts = array(
		include $dir . '/pages_public.php',
		include $dir . '/shop.php',
		include $dir . '/sellers.php',
		include $dir . '/requests.php',
		include $dir . '/standard.php',
		include $dir . '/account.php',
	);
	$expected = array();
	$widget_count = 0;
	foreach ($parts as $part) {
		foreach ($part['pages'] as $p) $expected[] = $p['key'];
		$widget_count += count($part['widgets']);
	}
	$keys = array();
	foreach ($tpl['pages'] as $p) $keys[] = $p['key'];
	pg_assert_same($expected, $keys, 'every part\'s pages, in order');
	pg_assert_same(count($keys), count(array_unique($keys)), 'page keys are unique');
	pg_assert_same($widget_count, count($tpl['widgets']), 'every widget once');
	pg_assert_same(array('account_bar', 'notice', 'header', 'footer', 'staff_bar', 'maker_band', 'email_header', 'email_footer'), array_keys($tpl['shared']));
	pg_assert_same($parts[1]['catalog'], $tpl['catalog'], 'the shop\'s catalog');
	$shop_keys = array();
	foreach ($parts[1]['pages'] as $p) $shop_keys[] = $p['key'];
	$shop_keys[] = 'address_book';
	foreach ($tpl['pages'] as $p) {
		pg_assert_same(in_array($p['key'], $shop_keys, true), isset($p['requires']), $p['key'] . ': needs the shop only if it is a shop page');
	}
	foreach (array('home', 'categories', 'sellers', 'seller', 'apply', 'help') as $key) {
		pg_assert_true(in_array($key, $keys, true) && !in_array($key, $shop_keys, true), $key . ': stands without the shop');
	}

	// Every placed widget and shared part is defined, every page and tab
	// placeholder names a page, every folder placeholder a folder, every
	// group placeholder a group of the catalog.
	$trees = array();
	foreach ($tpl['pages'] as $p) $trees[] = $p['tree'];
	foreach ($tpl['widgets'] as $w) if (isset($w['tree'])) $trees[] = $w['tree'];
	foreach ($tpl['shared'] as $s) $trees[] = $s['tree'];
	$placed = array();
	foreach ($trees as $tree) {
		$nodes = array();
		_test_mk_asm_tpl_nodes($tree, $nodes);
		foreach ($nodes as $n) {
			if (isset($n['props']['templateWidget'])) $placed[$n['props']['templateWidget']] = true;
			if (isset($n['props']['templateShared'])) pg_assert_true(isset($tpl['shared'][$n['props']['templateShared']]), 'shared part ' . $n['props']['templateShared']);
		}
	}
	foreach (array_keys($placed) as $key) pg_assert_true(isset($tpl['widgets'][$key]), 'placed widget ' . $key . ' is defined');
	foreach (array_keys($tpl['widgets']) as $key) pg_assert_true(isset($placed[$key]), 'widget ' . $key . ' is placed');
	$json = json_encode(array($tpl['pages'], $tpl['widgets'], $tpl['shared']));
	preg_match_all('/\{\{(?:page|tab):([a-z0-9_]+)\}\}/', $json, $m);
	foreach (array_unique($m[1]) as $key) pg_assert_true(in_array($key, $keys, true), 'placeholder names page ' . $key);
	preg_match_all('/\{\{folder:([a-z0-9_]+)\}\}/', $json, $m);
	foreach (array_unique($m[1]) as $key) pg_assert_true(isset($tpl['folders'][$key]), 'placeholder names folder ' . $key);
	preg_match_all('/\{\{product_group(?:_path)?:([a-z0-9_]+)\}\}/', $json, $m);
	foreach (array_unique($m[1]) as $key) pg_assert_true($key === 'root' || isset($tpl['catalog']['groups'][$key]), 'placeholder names group ' . $key);
	foreach ($tpl['pages'] as $p) {
		if (isset($p['folder'])) pg_assert_true(isset($tpl['folders'][$p['folder']]), $p['key'] . ': its folder exists');
	}
}

function test_market_assembly_template_search_and_look()
{
	$tpl = _test_mk_asm_tpl();
	foreach ($tpl['pages'] as $p) {
		$nodes = array();
		_test_mk_asm_tpl_nodes($p['tree'], $nodes);
		$ids = array();
		foreach ($nodes as $n) if (!empty($n['props']['searchSection'])) $ids[] = $n['props']['id'];
		pg_assert_same(count($ids), count(array_unique($ids)), $p['key'] . ': unique search anchors');
		if ($p['key'] === 'contact') {
			pg_assert_true(in_array('contact-details', $ids, true) && in_array('inbox-note', $ids, true), 'contact search sections');
		}
	}

	$styles = json_decode($tpl['assets']['css'], true);
	$css = $styles[0]['content'];
	preg_match_all('/\.(pmk-[a-z0-9-]+)/', $css, $m);
	$ruled = array_values(array_unique($m[1]));
	$classes = '';
	foreach (array($tpl['pages'], $tpl['widgets'], $tpl['shared']) as $set) {
		foreach ($set as $item) {
			if (!isset($item['tree']) || !is_array($item['tree'])) continue;
			$nodes = array();
			_test_mk_asm_tpl_nodes($item['tree'], $nodes);
			foreach ($nodes as $n) if (isset($n['props']['cssClass']) && is_string($n['props']['cssClass'])) $classes .= ' ' . $n['props']['cssClass'];
		}
	}
	preg_match_all('/\bpmk-[a-z0-9-]+/', $classes, $m);
	$used = array_values(array_unique($m[0]));
	sort($ruled);
	sort($used);
	pg_assert_same($ruled, $used, 'pmk- classes and rules match');
	pg_assert_same(2, count(json_decode($tpl['assets']['fonts'], true)), 'two fonts');
}

function _test_mk_asm_threads()
{
	$request = array('reply' => false, 'watch' => false,
		'options' => array('order' => 'oldest', 'featured' => 'none', 'layout' => 'flat', 'max_depth' => 1, 'per_page' => 0, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false));
	return array(
		'post_comments' => array('page' => 'blog_post', 'view' => 'blog_post', 'reply' => true, 'watch' => true,
			'options' => array('order' => 'oldest', 'featured' => 'first', 'layout' => 'threaded', 'max_depth' => 2, 'per_page' => 20, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false)),
		'seller_reviews' => array('page' => 'seller', 'view' => 'seller_detail', 'reply' => true, 'watch' => true,
			'options' => array('order' => 'newest', 'featured' => 'none', 'layout' => 'threaded', 'max_depth' => 1, 'per_page' => 10, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false)),
		'application_messages' => array('page' => 'application_view', 'view' => 'application_detail') + $request,
		'help_messages' => array('page' => 'help_view', 'view' => 'help_detail') + $request,
		'conversation_replies' => array('page' => 'conversation', 'view' => 'conversation') + $request,
	);
}

// No fixed comments block; each thread keeps its page's settings, is drawn
// for a member, a visitor and the staff, and a request's messages are as
// private as the request.
function test_market_assembly_comment_threads()
{
	$tpl = _tpl_threads_tpl('pinegrap-market');
	_tpl_threads_check_no_fixed_block('pinegrap-market', array(
		'application_messages' => 'comments', 'conversation_replies' => 'comments', 'email_comment' => 'comments',
		'help_messages' => 'comments', 'post_comments' => 'comments', 'product_reviews' => 'comments', 'seller_reviews' => 'comments',
	));
	$labels = array('blog_post' => lang('Comment'), 'seller' => lang('Review'), 'product' => lang('Review'), 'application_view' => lang('Message'),
		'help_view' => lang('Message'), 'conversation' => lang('reply'));
	foreach ($labels as $key => $label) {
		$c = _tpl_threads_page($tpl, $key)['comments'];
		pg_assert_same($label, $c['label'], $key . ': its label');
		pg_assert_true($c['login'] && $c['auto_publish'], $key . ': signed in, published at once');
	}
	pg_assert_true(!empty(_tpl_threads_page($tpl, 'seller')['comments']['rating']), 'a maker\'s reviews carry stars');
	pg_assert_true(!empty(_tpl_threads_page($tpl, 'product')['comments']['rating']), 'a product\'s reviews carry stars');
	// The shared drawing check's sample thread goes two answers deep; a
	// maker's reviews take one (the maker's answer), so they are checked
	// for their settings only.
	foreach (_test_mk_asm_threads() as $key => $t) {
		_tpl_threads_check_thread('pinegrap-market', $key, $t);
		if ($key !== 'seller_reviews') _tpl_threads_check_draws('pinegrap-market', $key, $t);
	}
	foreach (array('application_detail', 'help_detail', 'conversation') as $view) {
		pg_assert_same('submitter_only', $tpl['widgets'][$view]['config']['access_control'], $view . ': the customer\'s own');
	}
	pg_assert_same('public', $tpl['widgets']['seller_detail']['config']['access_control'], 'a maker\'s page is public');
	_tpl_threads_check_email_card('pinegrap-market', 'email_comment', 'email_reply',
		array('blog_post', 'seller', 'application_view', 'help_view', 'conversation'));
}

// The market's Google reviews follow the promises on the home page and show
// only once Google Reviews is set up; they stand without the shop.
function test_market_assembly_google_reviews()
{
	_tpl_threads_check_google_reviews('pinegrap-market', 'google_reviews', 'home', lang('Promises'));
	$tpl = _tpl_threads_tpl('pinegrap-market');
	pg_assert_true(empty($tpl['widgets']['google_reviews']['requires']), 'also without the shop');
}

// With the shop on, My Account links Favourites (a guest's way is the
// footer's link).
function test_market_assembly_favourites_links()
{
	$tpl = _test_mk_asm_tpl();
	$account = json_encode($tpl['widgets']['my_account']['tree']);
	pg_assert_same(defined('ECOMMERCE') && ECOMMERCE, strpos($account, '"__my_account_wishlist_url"') !== false, 'My Account links Favourites with the shop on');
	pg_assert_same(defined('ECOMMERCE') && ECOMMERCE, strpos(json_encode($tpl['shared']['footer']['tree']), '{{page:favourites}}') !== false, 'and the footer');
}

// The samples are parts.php's $sellers and $market_products; the assembly
// keeps every part's return under another name, so the pages name every
// maker and the catalog carries every product.
function test_market_assembly_samples_kept()
{
	$tpl = _test_mk_asm_tpl();
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-market';
	include $dir . '/parts.php';
	pg_assert_same(6, count($sellers), 'six makers in parts.php');
	$json = json_encode(array($tpl['pages'], $tpl['widgets']), JSON_UNESCAPED_UNICODE);
	$catalog = json_encode($tpl['catalog'], JSON_UNESCAPED_UNICODE);
	foreach ($sellers as $key => $s) {
		pg_assert_contains(json_encode($s['name'], JSON_UNESCAPED_UNICODE), $json, $key . ': its name is in the template');
		pg_assert_true(isset($tpl['catalog']['groups'][$key]), $key . ': its shop is a group of the catalog');
		foreach ($market_products[$key] as $i => $p) {
			pg_assert_contains($product_sku($key, $i + 1), $catalog, $key . ': product ' . ($i + 1) . ' is in the catalog');
		}
	}
}

// The pages follow the design's look and palette: no button keeps the pill
// corner the look decides, the breadcrumb's link is the body's emphasis
// colour, the sample portraits are a neutral grey instead of the Sunset
// palette's orange, and the page CSS gets the family's rules only through
// the block stylesheet, never in the template's own pmk- rules.
function test_market_assembly_follows_the_theme()
{
	$tpl = _test_mk_asm_tpl();
	pg_assert_true(version_compare($tpl['version'], '1.1.1', '>='), 'the version moved for the theme pass');
	$nodes = array();
	foreach (array($tpl['pages'], $tpl['widgets'], $tpl['shared']) as $list) {
		foreach ($list as $item) {
			if (isset($item['tree'])) _test_mk_asm_tpl_nodes($item['tree'], $nodes);
		}
	}
	$pill_buttons = array();
	$fixed = array();
	foreach ($nodes as $n) {
		$cls = ' ' . (isset($n['props']['cssClass']) ? $n['props']['cssClass'] : '') . ' ';
		if (preg_match('/ (btn|form-control) /', $cls) && preg_match('/ rounded-(start-|end-)?pill /', $cls)) $pill_buttons[] = trim($cls);
		if (preg_match('/ (text-bg-warning|border-warning|bg-warning-subtle|alert-light) /', $cls)) $fixed[] = trim($cls);
	}
	pg_assert_same(array(), $pill_buttons, 'no button or field with a pill of its own: the look gives the corner');
	pg_assert_same(array(), $fixed, 'no status yellow or light alert in place of the palette');
	pg_assert_true(count($nodes) > 1000, 'the trees were walked');

	$json = json_encode(array($tpl['pages'], $tpl['widgets'], $tpl['shared']));
	pg_assert_same(0, preg_match('/ffedd5\\\\\/c2410c/', $json), 'no orange sample portrait');
	pg_assert_true(strpos($json, 'f1f5f9\/334155') !== false, 'neutral sample portraits');

	$about = '';
	foreach ($tpl['pages'] as $p) {
		if ($p['key'] === 'about') $about = json_encode($p['tree']);
	}
	pg_assert_true(strpos($about, 'link-body-emphasis text-decoration-none') !== false, 'the breadcrumb\'s link is the body\'s emphasis colour');
	pg_assert_same(false, strpos($about, 'link-secondary text-decoration-none'), 'no second-colour breadcrumb link');
	$css = json_decode($tpl['assets']['css'], true)[0]['content'];
	$block_css = pg_designer_block_css(array('market-hero', 'market-maker', 'market-basket'));
	pg_assert_same(0, strpos($css, $block_css), 'the family\'s rules come from the block stylesheet');
	pg_assert_same(false, strpos(substr($css, strlen($block_css)), 'pg-market-'), 'the family\'s rules are not copied into the template\'s own styles');
}

function _test_mk_asm_page($key)
{
	foreach (_test_mk_asm_tpl()['pages'] as $p) {
		if ($p['key'] === $key) return $p;
	}
	return null;
}

// The nodes of a tree whose layer name is $label.
function _test_mk_asm_labelled($tree, $label)
{
	$nodes = array();
	_test_mk_asm_tpl_nodes($tree, $nodes);
	$out = array();
	foreach ($nodes as $n) {
		if (($n['props']['_label'] ?? '') === $label) $out[] = $n;
	}
	return $out;
}

// The home and the signature pages on the Marketplace blocks (1.2.0): the
// home opens on the Makers' Hero (one h1, the five categories, three pieces
// tagged with their makers, the one-cart note), then the Maker Spotlight
// (the first featured maker, its facts and its three pieces at the shop's
// prices) and the One Cart (the market's steps beside a basket of three
// makers whose total is the subtotal and the delivery); the sell page's
// hero is a collage of three other makers; a maker's page is the
// spotlight's card read from the record. Every pg-market- class has its
// rule, and the motion is the interactions on nodes.
function test_market_assembly_pages_on_the_market_blocks()
{
	$tpl = _test_mk_asm_tpl();
	pg_assert_true(version_compare($tpl['version'], '1.2.0', '>='), 'the version moved');
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-market';
	include $dir . '/parts.php';
	$home = _test_mk_asm_page('home');

	$hero = _test_mk_asm_labelled($home['tree'], lang('Marketplace Hero'));
	pg_assert_same(1, count($hero), 'the makers\' hero');
	$nodes = array();
	_test_mk_asm_tpl_nodes($hero[0], $nodes);
	$h1 = 0;
	$hrefs = array();
	$tags = 0;
	foreach ($nodes as $n) {
		if (($n['props']['tag'] ?? '') === 'h1') $h1++;
		if (isset($n['props']['href'])) $hrefs[] = $n['props']['href'];
		if (($n['props']['cssClass'] ?? '') === 'pg-market-tag') $tags++;
	}
	pg_assert_same(1, $h1, 'one h1 in the hero');
	foreach (array_keys($categories) as $key) {
		pg_assert_true(in_array('{{page:categories}}#category-' . $key, $hrefs, true), "the hero opens $key");
	}
	pg_assert_same(3, $tags, 'three pieces tagged with their makers');
	pg_assert_same(1, count(_test_mk_asm_labelled($hero[0], lang('One Cart Note'))), 'the one-cart note');
	pg_assert_contains('"mk-hero-search"', json_encode($hero[0]), 'the search stays in the hero');

	$spot = _test_mk_asm_labelled($home['tree'], lang('Marketplace (Maker Spotlight)'));
	pg_assert_same(1, count($spot), 'the maker spotlight');
	$spot_json = json_encode($spot[0], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	pg_assert_contains(json_encode($sellers['clay']['name'], JSON_UNESCAPED_UNICODE), $spot_json, 'the first featured maker');
	pg_assert_contains('pg-market-avatar', $spot_json, 'the portrait over the cover');
	pg_assert_same(1, substr_count($spot_json, 'pg-market-facts'), 'its facts');
	foreach ($market_products['clay'] as $p) {
		pg_assert_contains(json_encode($money($p['price']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $spot_json, 'the shop\'s price of ' . $p['title']);
	}
	pg_assert_same(3, substr_count($spot_json, 'pg-market-price'), 'three pieces with their prices');

	$cart = _test_mk_asm_labelled($home['tree'], lang('Marketplace (One Cart)'));
	pg_assert_same(1, count($cart), 'the one cart');
	$cart_json = json_encode($cart[0], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	pg_assert_same(3, substr_count($cart_json, '"pg-market-group"'), 'three makers in the basket');
	pg_assert_same(count($market_steps), count(_test_mk_asm_labelled($cart[0], lang('Steps'))[0]['children']), 'the market\'s steps');
	pg_assert_same(0, preg_match('/\{var\}/', $cart_json), 'the makers\' count filled');
	$sum = 0;
	foreach (array(array('clay', 0), array('silver', 0), array('grove', 0)) as $b) $sum += $market_products[$b[0]][$b[1]]['price']['USD'];
	pg_assert_same(123, $sum, 'the subtotal of the sample basket');
	$values = array();
	foreach (_test_mk_asm_labelled($cart[0], lang('Summary'))[0]['children'] as $cell) {
		if ($cell['props']['tag'] === 'dd') $values[] = $cell['children'][0]['props']['text'];
	}
	pg_assert_same(3, count($values), 'subtotal, delivery and total');
	pg_assert_same($money(array('USD' => $sum, 'EUR' => 99, 'GBP' => 88, 'TRY' => 3590)), $values[0], 'the subtotal adds the pieces');
	pg_assert_same($money(array('USD' => $sum + 6, 'EUR' => 105, 'GBP' => 93, 'TRY' => 3850)), $values[2], 'the total adds the delivery');

	$sell = json_encode(_test_mk_asm_page('sell')['tree'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	pg_assert_same(3, substr_count($sell, '"pg-market-tag"'), 'the sell page\'s collage');
	foreach (array('loom', 'timber', 'grove') as $k) {
		pg_assert_contains(json_encode($sellers[$k]['name'], JSON_UNESCAPED_UNICODE), $sell, "the sell page tags $k");
	}

	$detail = $tpl['widgets']['seller_detail']['tree'];
	$card = _test_mk_asm_labelled($detail, lang('Maker Card'));
	pg_assert_same(1, count($card), 'a maker\'s page is the spotlight\'s card');
	$tokens = array();
	$cn = array();
	_test_mk_asm_tpl_nodes($card[0], $cn);
	foreach ($cn as $n) {
		foreach (($n['props']['_bindings'] ?? array()) as $token) $tokens[$token] = true;
	}
	foreach (array('cover', 'logo', 'shop_name', 'category', 'tagline', 'maker', 'city', 'story') as $t) {
		pg_assert_true(isset($tokens[$t]), "the card reads $t");
	}
	pg_assert_contains('pg-market-avatar', json_encode($card[0]), 'the logo over the cover');
	pg_assert_contains('"shop_url"', json_encode($detail), 'the shop button stays');

	$css = json_decode($tpl['assets']['css'], true)[0]['content'];
	$used = '';
	foreach (array($tpl['pages'], $tpl['widgets']) as $set) {
		foreach ($set as $item) $used .= json_encode($item['tree']);
	}
	preg_match_all('/\bpg-market-[a-z-]+/', $used, $m);
	pg_assert_true(count(array_unique($m[0])) >= 9, 'the blocks\' classes are placed');
	foreach (array_unique($m[0]) as $cls) {
		if ($cls === 'pg-market-group' || $cls === 'pg-market-thumb' || $cls === 'pg-market-sum') {
			pg_assert_contains('.pg-market-basket .' . $cls, $css, "$cls has its rule");
			continue;
		}
		pg_assert_true((bool)preg_match('/\.' . preg_quote($cls, '/') . '(?![\w-])/', $css), "$cls has its rule");
	}

	$moving = 0;
	$hn = array();
	_test_mk_asm_tpl_nodes($home['tree'], $hn);
	foreach ($hn as $n) {
		if (empty($n['props']['_fx'])) continue;
		$moving++;
		$fx = pg_fx_normalize($n['props']['_fx']);
		pg_assert_true(in_array($fx['effect'] ?? '', array('fade', 'slide-up'), true), 'a known entrance');
	}
	pg_assert_true($moving >= 10, 'the home moves where it fits');
}
