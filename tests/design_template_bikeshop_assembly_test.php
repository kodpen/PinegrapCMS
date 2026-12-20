<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the assembled Bike Shop design template
 * (includes/design_templates/pinegrap-bikeshop.php): it is offered without
 * a shop requirement and with its catalog, in its own place of the list;
 * every part's pages come in order, only the shop pages and the address
 * book need the shop; every widget is defined once and placed;
 * placeholders name pages, folders and contact groups; the contact page's
 * search sections; the pbs- classes and their rules match, the bike block
 * rules the pages use are shipped and the fonts follow the look; the
 * comment threads and the reply e-mail card; the booking services; the
 * sample rides and products kept; the home's sections.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_booking.php');
require_once(__DIR__ . '/helpers/template_threads.php');
// The page keys of the finished template and the shop's pages.
require_once(__DIR__ . '/design_template_bikeshop_test.php');

function _test_pbs_asm_tpl()
{
	static $tpl = null;
	if ($tpl === null) $tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-bikeshop.php');
	return $tpl;
}

// Every node of a tree, depth first.
function _test_pbs_asm_nodes($node, &$out)
{
	if (!is_array($node)) return;
	if (isset($node['props'])) $out[] = $node;
	if (!empty($node['children']) && is_array($node['children'])) {
		foreach ($node['children'] as $child) _test_pbs_asm_nodes($child, $out);
	}
}

function test_bikeshop_assembly_template_offered()
{
	$all = pg_design_templates();
	pg_assert_true(isset($all['pinegrap-bikeshop']), 'the template is offered');
	pg_assert_true(!isset($all['parts']) && !isset($all['rides']) && !isset($all['requests']), 'the parts folder is not read as a template');
	$tpl = _test_pbs_asm_tpl();
	pg_assert_true(version_compare($tpl['version'], '1.0.0', '>='), 'a version');
	pg_assert_same('bootstrap5', $tpl['framework']);
	pg_assert_same('bi-bicycle', $tpl['icon']);
	pg_assert_same(147, $tpl['order']);
	pg_assert_true(!isset($tpl['requires']), 'the template opens without the shop');
	pg_assert_true(!empty($tpl['catalog']), 'the bikes, parts, accessories and vouchers catalog');
	pg_assert_same(5, count($tpl['highlights']));
	pg_assert_same(array('root', 'public', 'registration', 'private'), array_keys($tpl['folders']));
	pg_assert_same('private', $tpl['folders']['private']['access'], 'the private folder stays private');
	pg_assert_same('technical', $tpl['look']);
	pg_assert_same(array('technical', 'layered'), $tpl['looks']);
	pg_assert_same(array('terracotta', 'warm-mono', 'amber'), $tpl['palettes']);
	pg_assert_same(array('commerce', 'forms'), $tpl['features']);
	pg_assert_same(array('workshop', 'sizes', 'fit', 'rides'), $tpl['signature_pages']);
	pg_assert_same(array('newsletter'), array_keys($tpl['contact_groups']), 'the newsletter is the only contact group');
	pg_assert_true(!empty($tpl['contact_groups']['newsletter']['subscription']), 'the newsletter takes subscriptions');
	// No other template takes the same place in the installer's list.
	foreach ($all as $id => $other) {
		if ($id === 'pinegrap-bikeshop' || !isset($other['order'])) continue;
		pg_assert_true($other['order'] !== $tpl['order'], $id . ' has another order');
	}
}

function test_bikeshop_assembly_template_pages_and_widgets()
{
	$tpl = _test_pbs_asm_tpl();
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-bikeshop';
	include $dir . '/parts.php';
	include $dir . '/cards.php';
	include $dir . '/mail.php';
	$parts = array(
		include $dir . '/pages_public.php',
		include $dir . '/requests.php',
		include $dir . '/rides.php',
		include $dir . '/shop.php',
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
	pg_assert_same($expected, $keys, 'every part\'s pages, in order, account.php last');
	pg_assert_same(count($keys), count(array_unique($keys)), 'page keys are unique');
	$all = _test_bikeshop_page_keys();
	$sorted = $keys;
	sort($sorted);
	sort($all);
	pg_assert_same($all, $sorted, 'the finished template\'s pages');
	pg_assert_same($widget_count, count($tpl['widgets']), 'every widget once');
	pg_assert_same(array('account_bar', 'notice', 'header', 'footer', 'staff_bar', 'email_header', 'email_footer'), array_keys($tpl['shared']));
	// Only the shop's pages and the address book need the shop.
	$shop_keys = array();
	foreach ($tpl['pages'] as $p) if (isset($p['requires'])) $shop_keys[] = $p['key'];
	$expected_shop = _test_bikeshop_shop_keys();
	sort($expected_shop);
	sort($shop_keys);
	pg_assert_same($expected_shop, $shop_keys, 'the shop pages');

	// Every placed widget and shared part is defined, every page and tab
	// placeholder names a page, every folder placeholder a folder.
	$trees = array();
	foreach ($tpl['pages'] as $p) $trees[] = $p['tree'];
	foreach ($tpl['widgets'] as $w) if (isset($w['tree']) && is_array($w['tree'])) $trees[] = $w['tree'];
	foreach ($tpl['shared'] as $s) $trees[] = $s['tree'];
	$placed = array();
	foreach ($trees as $tree) {
		$nodes = array();
		_test_pbs_asm_nodes($tree, $nodes);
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
	preg_match_all('/\{\{contact_group:([a-z0-9_]+)\}\}/', $json, $m);
	pg_assert_true(in_array('newsletter', $m[1], true), 'the newsletter form fills its group');
	foreach (array_unique($m[1]) as $key) pg_assert_true(isset($tpl['contact_groups'][$key]), 'placeholder names contact group ' . $key);
	preg_match_all('/\{\{product_group:([a-z0-9_]+)\}\}/', $json, $m);
	foreach (array_unique($m[1]) as $key) pg_assert_true(isset($tpl['catalog']['groups'][$key]), 'placeholder names product group ' . $key);
	foreach ($tpl['pages'] as $p) {
		if (isset($p['folder'])) pg_assert_true(isset($tpl['folders'][$p['folder']]), $p['key'] . ': its folder exists');
	}
}

// No page but the shop's own (and the home, whose links and listing are
// guarded by the shop) links a shop page, and no shared part does.
function test_bikeshop_assembly_shop_links()
{
	$tpl = _test_pbs_asm_tpl();
	foreach ($tpl['pages'] as $p) {
		if (in_array($p['key'], _test_bikeshop_shop_keys(), true) || $p['key'] === 'home') continue;
		$json = json_encode($p['tree']);
		foreach (_test_bikeshop_shop_keys() as $key) {
			pg_assert_true(strpos($json, '{{page:' . $key . '}}') === false, $p['key'] . ': no link to ' . $key . ' without the shop');
		}
	}
	foreach ($tpl['shared'] as $key => $s) {
		foreach (_test_bikeshop_shop_keys() as $page_key) {
			pg_assert_true(strpos(json_encode($s['tree']), '{{page:' . $page_key . '}}') === false, $key . ': no link to ' . $page_key);
		}
	}
	pg_assert_same('ecommerce', $tpl['widgets']['home_bikes']['requires'], 'the home\'s bikes listing needs the shop');
}

function test_bikeshop_assembly_template_search_and_look()
{
	$tpl = _test_pbs_asm_tpl();
	foreach ($tpl['pages'] as $p) {
		$nodes = array();
		_test_pbs_asm_nodes($p['tree'], $nodes);
		$ids = array();
		foreach ($nodes as $n) if (!empty($n['props']['searchSection'])) $ids[] = $n['props']['id'];
		pg_assert_same(count($ids), count(array_unique($ids)), $p['key'] . ': unique search anchors');
		if ($p['key'] === 'contact') {
			pg_assert_true(in_array('contact-details', $ids, true) && in_array('inbox-note', $ids, true), 'contact search sections');
		}
	}

	$styles = json_decode($tpl['assets']['css'], true);
	$css = $styles[0]['content'];
	preg_match_all('/\.(pbs-[a-z0-9-]+)/', $css, $m);
	$ruled = array_values(array_unique($m[1]));
	$classes = '';
	foreach (array($tpl['pages'], $tpl['widgets'], $tpl['shared']) as $set) {
		foreach ($set as $item) {
			if (!isset($item['tree']) || !is_array($item['tree'])) continue;
			$nodes = array();
			_test_pbs_asm_nodes($item['tree'], $nodes);
			foreach ($nodes as $n) if (isset($n['props']['cssClass']) && is_string($n['props']['cssClass'])) $classes .= ' ' . $n['props']['cssClass'];
		}
	}
	preg_match_all('/\bpbs-[a-z0-9-]+/', $classes, $m);
	$used = array_values(array_unique($m[0]));
	sort($ruled);
	sort($used);
	pg_assert_same($ruled, $used, 'pbs- classes and rules match');
	pg_assert_true(strpos($css, 'prefers-reduced-motion') !== false, 'the ride cards keep still when motion is reduced');
	// The pages draw the tabular figures and the keyed markers themselves,
	// so the bike block rules travel with the template.
	foreach (array('pg-bike-num', 'pg-bike-key') as $rule) {
		pg_assert_true(strpos($classes, $rule) !== false, $rule . ' is used');
		pg_assert_true(preg_match('/\\.' . $rule . '(?![\\w-])/', $css) === 1, $rule . ' is shipped');
	}
	$fonts = json_decode($tpl['assets']['fonts'], true);
	pg_assert_same(array('Saira Condensed', 'Schibsted Grotesk'), array_column($fonts, 'family'), 'two fonts');
	pg_assert_contains('[data-pg-look="technical"]', $css, 'the fonts under the template\'s own look');
	pg_assert_contains('[data-pg-look=""]', $css, 'and with no look chosen');
}

// No fixed comments block; each thread keeps its page's settings, is drawn
// for a member, a visitor and the staff, and a request's messages are as
// private as the request.
function test_bikeshop_assembly_comment_threads()
{
	$request = array('reply' => false, 'watch' => false,
		'options' => array('order' => 'oldest', 'featured' => 'none', 'layout' => 'flat', 'max_depth' => 1, 'per_page' => 0, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false));
	$threads = array(
		'post_comments' => array('page' => 'blog_post', 'view' => 'blog_post', 'reply' => true, 'watch' => true,
			'options' => array('order' => 'oldest', 'featured' => 'first', 'layout' => 'threaded', 'max_depth' => 2, 'per_page' => 20, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false)),
		'service_messages' => array('page' => 'service_view', 'view' => 'service_detail') + $request,
		'fit_messages' => array('page' => 'fit_view', 'view' => 'fit_detail') + $request,
		'conversation_replies' => array('page' => 'conversation', 'view' => 'conversation') + $request,
	);
	$tpl = _tpl_threads_tpl('pinegrap-bikeshop');
	_tpl_threads_check_no_fixed_block('pinegrap-bikeshop', array(
		'conversation_replies' => 'comments', 'email_comment' => 'comments', 'fit_messages' => 'comments',
		'post_comments' => 'comments', 'service_messages' => 'comments',
	));
	$labels = array('blog_post' => lang('Comment'), 'service_view' => lang('Message'), 'fit_view' => lang('Message'), 'conversation' => lang('reply'));
	foreach ($labels as $key => $label) {
		$c = _tpl_threads_page($tpl, $key)['comments'];
		pg_assert_same($label, $c['label'], $key . ': its label');
		pg_assert_true($c['login'] && $c['auto_publish'], $key . ': signed in, published at once');
	}
	foreach ($threads as $key => $t) {
		_tpl_threads_check_thread('pinegrap-bikeshop', $key, $t);
		_tpl_threads_check_draws('pinegrap-bikeshop', $key, $t);
	}
	foreach (array('service_detail', 'fit_detail', 'conversation') as $view) {
		pg_assert_same('submitter_only', $tpl['widgets'][$view]['config']['access_control'], $view . ': the rider\'s own');
	}
	_tpl_threads_check_email_card('pinegrap-bikeshop', 'email_comment', 'email_reply',
		array('blog_post', 'service_view', 'fit_view', 'conversation'));
}

// The booking page's services are the fit packages at parts.php's prices,
// in minor units, with the fitting studio's hours.
function test_bikeshop_assembly_booking()
{
	$tpl = _test_pbs_asm_tpl();
	include PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-bikeshop/parts.php';
	pg_assert_same(array(), pg_design_template_booking_problems($tpl), 'the booking key has its shape');
	pg_assert_true(pg_design_template_places_booking($tpl), 'the booking widget is placed');
	$names = array_column($tpl['booking']['services'], 'name');
	pg_assert_same(array($fit_kinds['basic']['title'], $fit_kinds['full']['title'], $fit_kinds['cleat']['title']), $names, 'the fit packages');
	pg_assert_same($fit_prices['full']['USD'] * 100, $tpl['booking']['services'][1]['price'], 'a price in minor units');
}

// The sample rides are parts.php's $rides, the shop's products its bikes,
// parts, accessories and vouchers; the assembly keeps every part's return
// under another name, so the collection still seeds every ride and the
// catalog every product.
function test_bikeshop_assembly_samples()
{
	$tpl = _test_pbs_asm_tpl();
	include PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-bikeshop/parts.php';
	pg_assert_true(count($rides) >= 3, 'sample rides in parts.php');
	$json = json_encode(array($tpl['pages'], $tpl['widgets']), JSON_UNESCAPED_UNICODE);
	foreach ($rides as $key => $r) {
		pg_assert_contains(json_encode($r['title'], JSON_UNESCAPED_UNICODE), $json, $key . ': its title is in the template');
	}
	$catalog = json_encode($tpl['catalog'], JSON_UNESCAPED_UNICODE);
	foreach (array_keys($products) as $key) pg_assert_contains($product_sku($key), $catalog, $key . ': in the catalog');
}

// The home opens on the workbench, then the rides, the fit, the parts and
// the News; the newest bikes, the rides and the posts are the widgets.
function test_bikeshop_assembly_home()
{
	$tpl = _test_pbs_asm_tpl();
	$home = _tpl_threads_page($tpl, 'home')['tree'];
	$json = json_encode($home, JSON_UNESCAPED_UNICODE);
	foreach (array('home_bikes', 'home_rides', 'home_posts') as $w) {
		pg_assert_true(strpos($json, '"templateWidget":"' . $w . '"') !== false, 'the home places ' . $w);
	}
	$main = null;
	foreach ($home['children'] as $c) if (($c['props']['tag'] ?? '') === 'main') $main = $c;
	$labels = array();
	foreach ($main['children'] as $c) $labels[] = $c['props']['_label'] ?? '';
	pg_assert_same(lang('Workbench'), $labels[0], 'the workbench first');
	pg_assert_same(lang('News'), end($labels), 'the News last');
}
