<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the assembled Real Estate Agency design template
 * (includes/design_templates/pinegrap-realestate.php): it is offered as a
 * template without a catalog, carries every part's pages in order and each
 * widget once, every placed widget, shared part and page placeholder names
 * something the template defines, the contact page's parts are search
 * sections, the pre- classes equal their rules, the comment threads run on
 * the Comments widget with the reply e-mail's card, the sample listings
 * survive the assembly, and the home page's Google Reviews come after the
 * sample words. Since 1.1.0 a viewing is booked at a free time on its own
 * page beside the request, the contact page carries the Map of places block
 * over the Office Places list, and Publish switches on the forms and the
 * map.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/place_list.php');

function _test_re_asm_tpl()
{
	static $tpl = null;
	if ($tpl === null) $tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-realestate.php');
	return $tpl;
}

// Every node of a tree, depth first.
function _test_re_asm_tpl_nodes($node, &$out)
{
	if (!is_array($node)) return;
	if (isset($node['props'])) $out[] = $node;
	if (!empty($node['children']) && is_array($node['children'])) {
		foreach ($node['children'] as $child) _test_re_asm_tpl_nodes($child, $out);
	}
}

function test_realestate_assembly_template_offered()
{
	$all = pg_design_templates();
	pg_assert_true(isset($all['pinegrap-realestate']), 'the template is offered');
	pg_assert_true(!isset($all['parts']) && !isset($all['listings']) && !isset($all['requests']), 'the parts folder is not read as a template');
	$tpl = _test_re_asm_tpl();
	pg_assert_true(version_compare($tpl['version'], '1.0.0', '>='), 'a version');
	pg_assert_same('bootstrap5', $tpl['framework']);
	pg_assert_same('bi-house-door', $tpl['icon']);
	pg_assert_same(69, $tpl['order']);
	pg_assert_true(!isset($tpl['requires']), 'the template opens without the shop');
	pg_assert_true(!isset($tpl['catalog']), 'no catalog: a home is not bought through a cart');
	pg_assert_same(5, count($tpl['highlights']));
	pg_assert_same(array('root', 'public', 'registration', 'private'), array_keys($tpl['folders']));
	pg_assert_same('ocean', $tpl['palette'], 'the palette the e-mails\' teal is made for');
	pg_assert_same(array('listing_alerts'), array_keys($tpl['contact_groups']), 'the listing alerts are the only contact group');
	pg_assert_true(!empty($tpl['contact_groups']['listing_alerts']['subscription']), 'listing alerts take subscriptions');
}

function test_realestate_assembly_template_pages_and_widgets()
{
	$tpl = _test_re_asm_tpl();
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-realestate';
	include $dir . '/parts.php';
	include $dir . '/mail.php';
	$parts = array(
		array('pages' => include $dir . '/pages_public.php', 'widgets' => array()),
		include $dir . '/listings.php',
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
	pg_assert_same(array('account_bar', 'notice', 'header', 'footer', 'staff_bar', 'valuation_band', 'email_header', 'email_footer'), array_keys($tpl['shared']));
	foreach ($tpl['pages'] as $p) pg_assert_true(!isset($p['requires']) || $p['key'] === 'address_book', $p['key'] . ': opens without the shop');

	// Every placed widget and shared part is defined, every page and tab
	// placeholder names a page, every folder placeholder a folder.
	$trees = array();
	foreach ($tpl['pages'] as $p) $trees[] = $p['tree'];
	foreach ($tpl['widgets'] as $w) if (isset($w['tree'])) $trees[] = $w['tree'];
	foreach ($tpl['shared'] as $s) $trees[] = $s['tree'];
	$placed = array();
	foreach ($trees as $tree) {
		$nodes = array();
		_test_re_asm_tpl_nodes($tree, $nodes);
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
	foreach ($tpl['pages'] as $p) {
		if (isset($p['folder'])) pg_assert_true(isset($tpl['folders'][$p['folder']]), $p['key'] . ': its folder exists');
	}
}

function test_realestate_assembly_template_search_and_look()
{
	$tpl = _test_re_asm_tpl();
	foreach ($tpl['pages'] as $p) {
		$nodes = array();
		_test_re_asm_tpl_nodes($p['tree'], $nodes);
		$ids = array();
		foreach ($nodes as $n) if (!empty($n['props']['searchSection'])) $ids[] = $n['props']['id'];
		pg_assert_same(count($ids), count(array_unique($ids)), $p['key'] . ': unique search anchors');
		if ($p['key'] === 'contact') {
			pg_assert_true(in_array('contact-details', $ids, true) && in_array('inbox-note', $ids, true), 'contact search sections');
			pg_assert_true(in_array('getting-here', $ids, true), 'the map\'s section is a search section');
		}
		if ($p['key'] === 'book_online') {
			pg_assert_same(array('book-online'), $ids, 'the booking page is a search section');
		}
	}

	$styles = json_decode($tpl['assets']['css'], true);
	$css = $styles[0]['content'];
	preg_match_all('/\.(pre-[a-z0-9-]+)/', $css, $m);
	$ruled = array_values(array_unique($m[1]));
	$classes = '';
	foreach (array($tpl['pages'], $tpl['widgets'], $tpl['shared']) as $set) {
		foreach ($set as $item) {
			$nodes = array();
			_test_re_asm_tpl_nodes($item['tree'], $nodes);
			foreach ($nodes as $n) if (isset($n['props']['cssClass']) && is_string($n['props']['cssClass'])) $classes .= ' ' . $n['props']['cssClass'];
		}
	}
	preg_match_all('/\bpre-[a-z0-9-]+/', $classes, $m);
	$used = array_values(array_unique($m[0]));
	sort($ruled);
	sort($used);
	pg_assert_same($ruled, $used, 'pre- classes and rules match');
	pg_assert_same(2, count(json_decode($tpl['assets']['fonts'], true)), 'two fonts');
}

function _test_re_asm_threads()
{
	$request = array('reply' => false, 'watch' => false,
		'options' => array('order' => 'oldest', 'featured' => 'none', 'layout' => 'flat', 'max_depth' => 1, 'per_page' => 0, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false));
	return array(
		'post_comments' => array('page' => 'blog_post', 'view' => 'blog_post', 'reply' => true, 'watch' => true,
			'options' => array('order' => 'oldest', 'featured' => 'first', 'layout' => 'threaded', 'max_depth' => 2, 'per_page' => 20, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false)),
		'viewing_messages' => array('page' => 'viewing_view', 'view' => 'viewing_detail') + $request,
		'valuation_messages' => array('page' => 'valuation_view', 'view' => 'valuation_detail') + $request,
		'conversation_replies' => array('page' => 'conversation', 'view' => 'conversation') + $request,
	);
}

// No fixed comments block; each thread keeps its page's settings, is drawn
// for a member, a visitor and the staff, and a request's messages are as
// private as the request.
function test_realestate_assembly_comment_threads()
{
	$tpl = _tpl_threads_tpl('pinegrap-realestate');
	_tpl_threads_check_no_fixed_block('pinegrap-realestate', array(
		'conversation_replies' => 'comments', 'email_comment' => 'comments', 'email_post_comment' => 'comments', 'post_comments' => 'comments',
		'valuation_messages' => 'comments', 'viewing_messages' => 'comments',
	));
	$labels = array('blog_post' => lang('Comment'), 'viewing_view' => lang('Message'), 'valuation_view' => lang('Message'), 'conversation' => lang('reply'));
	foreach ($labels as $key => $label) {
		$c = _tpl_threads_page($tpl, $key)['comments'];
		pg_assert_same($label, $c['label'], $key . ': its label');
		pg_assert_true($c['login'] && $c['auto_publish'], $key . ': signed in, published at once');
	}
	foreach (_test_re_asm_threads() as $key => $t) {
		_tpl_threads_check_thread('pinegrap-realestate', $key, $t);
		_tpl_threads_check_draws('pinegrap-realestate', $key, $t);
	}
	foreach (array('viewing_detail', 'valuation_detail', 'conversation') as $view) {
		pg_assert_same('submitter_only', $tpl['widgets'][$view]['config']['access_control'], $view . ': the client\'s own');
	}
	_tpl_threads_check_email_card('pinegrap-realestate', 'email_comment', 'email_reply', array('viewing_view', 'valuation_view', 'conversation'));
	_tpl_threads_check_email_card('pinegrap-realestate', 'email_post_comment', 'email_comment', array('blog_post'));
}

// The sample listings are parts.php's $listings; the assembly keeps every
// part's return under another name, so the listing collection still seeds
// all six and the listing page draws the first one.
function test_realestate_assembly_sample_listings()
{
	$tpl = _test_re_asm_tpl();
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-realestate';
	include $dir . '/parts.php';
	pg_assert_same(6, count($listings), 'six sample listings in parts.php');
	$json = json_encode(array($tpl['pages'], $tpl['widgets']), JSON_UNESCAPED_UNICODE);
	foreach ($listings as $key => $l) {
		pg_assert_contains(json_encode($l['title'], JSON_UNESCAPED_UNICODE), $json, $key . ': its title is in the template');
	}
}

function test_realestate_assembly_google_reviews()
{
	_tpl_threads_check_google_reviews('pinegrap-realestate', 'google_reviews', 'home', lang('Testimonials'));
	$tpl = _tpl_threads_tpl('pinegrap-realestate');
	$home = json_encode(_tpl_threads_page($tpl, 'home')['tree'], JSON_UNESCAPED_UNICODE);
	$sample = strpos($home, lang('“Deniz priced our flat right the first time; it sold in three weeks to a buyer who had already seen the paperwork.”'));
	$widget = strpos($home, '"templateWidget":"google_reviews"');
	pg_assert_true($sample !== false && $widget !== false && $sample < $widget, 'the sample words stay, the widget after them');
}

function _test_re_asm_page($key)
{
	foreach (_test_re_asm_tpl()['pages'] as $p) {
		if ($p['key'] === $key) return $p;
	}
	return null;
}

// The booking page (1.1.0): public, the booking widget's starter on its
// own page, the viewing request and the booking page linking each other,
// the sample viewings within the office hours, and the footer's link.
function test_realestate_assembly_booking()
{
	$tpl = _test_re_asm_tpl();
	$page = _test_re_asm_page('book_online');
	pg_assert_same('public', $page['folder'], 'anyone may book');
	pg_assert_same(array('regionType' => 'booking'), $tpl['widgets']['booking_slots']['config']);
	pg_assert_same('book_online', $tpl['widgets']['booking_slots']['page']);
	pg_assert_same('starter', $tpl['widgets']['booking_slots']['tree']);
	pg_assert_contains('{{page:viewing}}', json_encode($page['tree']), 'the booking page offers the request');
	pg_assert_contains('{{page:book_online}}', json_encode(_test_re_asm_page('viewing')['tree']), 'the request offers the booking page');
	pg_assert_contains('{{page:book_online}}', json_encode($tpl['shared']['footer']['tree']), 'the footer links the booking page');

	$booking = pg_design_template_booking($tpl);
	pg_assert_same(3, count($booking['services']), 'three kinds of viewing');
	foreach ($booking['services'] as $s) pg_assert_same(0, $s['price'], $s['name'] . ': a viewing is free');
	pg_assert_same(array(1, 2, 3, 4, 5, 6), array_keys($booking['hours']), 'Monday to Saturday, as the office');
	pg_assert_same(array(array('10:00', '16:00')), $booking['hours'][6], 'Saturday as the office hours');
	pg_assert_same(array('forms', 'maps'), pg_design_template_features($tpl), 'Publish switches on the forms and the map');
	pg_assert_true(version_compare($tpl['version'], '1.1.0', '>='), 'the version moved');
}

// The map (1.1.0): the contact page carries the Map of places block with
// the data attributes pg_map.js reads, its first form list is the public
// Office Places list, whose form has the two number fields and the
// agency's office; the block's rules are in User Styles.
function test_realestate_assembly_offices_map()
{
	$tpl = _test_re_asm_tpl();
	$json = json_encode(_test_re_asm_page('contact')['tree']);
	foreach (array('data-pg-map', 'data-pg-map-search', 'data-pg-map-picture', 'data-pg-map-status', 'data-pg-map-list', 'data-pg-map-sample') as $a) {
		pg_assert_true(strpos($json, '"' . $a . '"') !== false, "the block carries $a");
	}
	pg_assert_true(pg_place_list_tree_holds_block($json, function () { return ''; }), 'places.php finds the block on the page');
	pg_assert_true(strpos($json, '"templateWidget":"office_places"') !== false, 'the page places the offices list');
	pg_assert_true(strpos($json, '"templateWidget":"contact_form"') < strpos($json, '"templateWidget":"office_places"'), 'the form comes first, the map after it');

	$w = $tpl['widgets']['office_places'];
	pg_assert_same('form_list_view', $w['config']['regionType']);
	pg_assert_same('contact', $w['page']);
	pg_assert_same('{{tab:place_entry}}', $w['config']['custom_form_page_id']);
	pg_assert_true(pg_sw_form_widget_public($w['config']), 'the list is public');

	$entry = _test_re_asm_page('place_entry');
	pg_assert_same('private', $entry['folder']);
	pg_assert_same(1, $entry['form']['collection']);
	$form = json_encode($tpl['widgets']['place_form']['tree']);
	foreach (array('name', 'address', 'hours', 'phone', 'latitude', 'longitude') as $name) {
		pg_assert_true(strpos($form, '{"name":"name","value":"' . $name . '"}') !== false, "the form has $name");
	}
	pg_assert_same(2, substr_count($form, '"kind":"number"'), 'the coordinates are number fields');
	$sample = $entry['form']['sample_records'][0];
	pg_assert_true(is_numeric($sample['latitude']) && is_numeric($sample['longitude']), 'the office has coordinates');
	pg_assert_contains('{{page:place_entry}}', json_encode($tpl['shared']['staff_bar']['tree']), 'the staff bar links the form');

	$styles = json_decode($tpl['assets']['css'], true);
	pg_assert_contains('.pg-map-list', $styles[0]['content'], 'the cards\' grid rule');
	pg_assert_contains('.pg-map-picture', $styles[0]['content'], 'the picture rule');
}

// The template follows the palette and the look (1.1.1): no button keeps a
// pill of its own (the look gives the corner; badges keep theirs), the
// sample portraits are a neutral grey, never the Ocean palette's teal, a
// note is the palette's second-colour alert, not Bootstrap's fixed light
// one, and the page header's breadcrumb is the body's emphasis colour on
// the grey header in every palette. The e-mails keep their inline colours.
function test_realestate_assembly_follows_the_theme()
{
	$tpl = _test_re_asm_tpl();
	pg_assert_true(version_compare($tpl['version'], '1.1.1', '>='), 'the version moved');
	$nodes = array();
	foreach (array($tpl['pages'], $tpl['widgets'], $tpl['shared']) as $list) {
		foreach ($list as $item) {
			if (isset($item['tree'])) _test_re_asm_tpl_nodes($item['tree'], $nodes);
		}
	}
	$pill_buttons = array();
	$fixed = array();
	foreach ($nodes as $n) {
		$cls = ' ' . (isset($n['props']['cssClass']) ? $n['props']['cssClass'] : '') . ' ';
		if (strpos($cls, ' btn ') !== false && strpos($cls, ' rounded-pill ') !== false) $pill_buttons[] = trim($cls);
		if (preg_match('/ (text-bg-warning|border-warning|bg-warning-subtle|alert-light) /', $cls)) $fixed[] = trim($cls);
	}
	pg_assert_same(array(), $pill_buttons, 'no button with rounded-pill: the look gives the corner');
	pg_assert_same(array(), $fixed, 'no status yellow or light alert in place of the palette');
	pg_assert_true(count($nodes) > 1000, 'the trees were walked');

	$json = json_encode(array($tpl['pages'], $tpl['widgets'], $tpl['shared']));
	pg_assert_same(0, preg_match('/ccfbf1\\\\\/115e59/', $json), 'no teal sample portrait');
	pg_assert_true(strpos($json, 'f1f5f9\/334155') !== false, 'neutral sample portraits');

	$about = json_encode(_test_re_asm_page('about')['tree']);
	pg_assert_true(strpos($about, 'link-body-emphasis text-decoration-none') !== false, 'the breadcrumb\'s link is the body\'s emphasis colour');
	pg_assert_same(0, strpos($about, 'link-secondary text-decoration-none') !== false ? 1 : 0, 'no second-colour breadcrumb link');
}

// The nodes of a tree with a label, by the label the layer tree shows.
function _test_re_asm_labelled($tree, $label)
{
	$nodes = array();
	_test_re_asm_tpl_nodes($tree, $nodes);
	$out = array();
	foreach ($nodes as $n) {
		if (isset($n['props']['_label']) && $n['props']['_label'] === $label) $out[] = $n;
	}
	return $out;
}

// The home and the signature pages on the Real Estate blocks (1.2.0): the
// home opens on the Search Hero (one h1, every kind of home and every
// neighbourhood opening the listings with the filter set, the newest
// sample listing pinned with its price), the Neighbourhood Guide shows
// three neighbourhoods on the home and all five on their own page, each
// card linking its page and its homes; the list pages carry the search
// panel aimed at their own list; the listing page is the Key Facts grid of
// the record's fields beside the price card with both ways to a viewing.
// Every pg-realestate- class the template uses has its rule in User
// Styles, and the motion is the interactions on nodes.
function test_realestate_assembly_pages_on_the_realestate_blocks()
{
	$tpl = _test_re_asm_tpl();
	pg_assert_true(version_compare($tpl['version'], '1.2.1', '>='), 'the version moved');
	$home = _test_re_asm_page('home');
	$json = json_encode($home['tree'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

	$hero = _test_re_asm_labelled($home['tree'], lang('Real Estate Hero'));
	pg_assert_same(1, count($hero), 'the search hero');
	$nodes = array();
	_test_re_asm_tpl_nodes($hero[0], $nodes);
	$h1 = 0;
	$hrefs = array();
	$texts = array();
	foreach ($nodes as $n) {
		if (($n['props']['tag'] ?? '') === 'h1') $h1++;
		if (isset($n['props']['href'])) $hrefs[] = $n['props']['href'];
		if (isset($n['props']['text'])) $texts[] = $n['props']['text'];
	}
	pg_assert_same(1, $h1, 'one h1 in the hero');
	foreach (array('{{page:buy}}', '{{page:rent}}', '{{page:listings}}') as $h) pg_assert_true(in_array($h, $hrefs, true), "the hero links $h");
	foreach (array(lang('Apartment'), lang('Shop'), lang('Land')) as $t) {
		pg_assert_true(in_array('{{page:listings}}?type=' . rawurlencode($t), $hrefs, true), "the hero filters by $t");
	}
	foreach (array(lang('Seafront'), lang('Business District')) as $a) {
		pg_assert_true(in_array('{{page:listings}}?area=' . rawurlencode($a), $hrefs, true), "the hero filters by $a");
	}
	pg_assert_true(in_array(lang('Bright two-bedroom flat with a sea view'), $texts, true) && in_array('$385,000', $texts, true), 'the pinned listing and its price');
	pg_assert_same(1, count(_test_re_asm_labelled($home['tree'], lang('Newest Listing'))), 'one pinned listing');
	pg_assert_same(0, strpos($json, 'pre-hero') !== false ? 1 : 0, 'the old hero wash is gone');

	$guide = _test_re_asm_labelled($home['tree'], lang('Real Estate (Neighbourhood Guide)'));
	pg_assert_same(1, count($guide), 'the guide on the home');
	pg_assert_same(3, substr_count(json_encode($guide[0]), 'pg-realestate-area '), 'three neighbourhoods on the home');
	pg_assert_contains('{{page:neighbourhoods}}', json_encode($guide[0], JSON_UNESCAPED_SLASHES), 'the link to all of them');
	$all = json_encode(_test_re_asm_page('neighbourhoods')['tree'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	pg_assert_same(5, substr_count($all, 'pg-realestate-area '), 'five on the neighbourhoods page');
	foreach (array('seafront', 'oldtown', 'parkside', 'hillside', 'business') as $k) {
		pg_assert_contains('{{page:area_' . $k . '}}', $all, "the card links area_$k");
		$area = json_encode(_test_re_asm_page('area_' . $k)['tree'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		pg_assert_contains('pg-realestate-costs', $area, "area_$k: its prices");
		pg_assert_contains('pg-realestate-specs', $area, "area_$k: its walking times");
	}
	pg_assert_same(0, preg_match('/\{var\}/', $all), 'walking times filled');

	foreach (array('buy', 'rent', 'listings') as $k) {
		$list = json_encode(_test_re_asm_page($k)['tree'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		pg_assert_contains('{{page:' . $k . '}}?type=' . rawurlencode(lang('Villa')), $list, "$k: the panel narrows its own list");
		pg_assert_contains(lang('Search Box'), $list, "$k: the search panel");
	}

	$detail = $tpl['widgets']['listing_detail']['tree'];
	$facts = _test_re_asm_labelled($detail, lang('Key Facts'));
	pg_assert_same(1, count($facts), 'the key facts grid');
	pg_assert_same('dl', $facts[0]['props']['tag'], 'a description list');
	$tokens = array();
	foreach ($facts[0]['children'] as $cell) {
		$cn = array();
		_test_re_asm_tpl_nodes($cell, $cn);
		foreach ($cn as $n) if (isset($n['props']['_bindings']['text'])) $tokens[] = $n['props']['_bindings']['text'];
	}
	pg_assert_same(array('deal', 'type', 'status', 'area', 'bedrooms', 'bathrooms', 'size', 'agent'), $tokens, 'eight facts read from the record');
	$aside = json_encode(_test_re_asm_labelled($detail, lang('Price Card')), JSON_UNESCAPED_SLASHES);
	pg_assert_contains('pg-realestate-aside', $aside, 'the sticky price card');
	pg_assert_contains('{{page:book_online}}', $aside, 'the booking link');
	pg_assert_contains('__page_link', $aside, 'the viewing request link');

	$styles = json_decode($tpl['assets']['css'], true);
	$css = $styles[0]['content'];
	$used = '';
	foreach (array($tpl['pages'], $tpl['widgets']) as $set) {
		foreach ($set as $item) $used .= json_encode($item['tree']);
	}
	preg_match_all('/\bpg-realestate-[a-z-]+/', $used, $m);
	pg_assert_true(count(array_unique($m[0])) >= 8, 'the blocks\' classes are placed');
	foreach (array_unique($m[0]) as $cls) {
		if ($cls === 'pg-realestate-fact' || $cls === 'pg-realestate-costs') continue;
		pg_assert_true((bool)preg_match('/\.' . preg_quote($cls, '/') . '(?![\w-])/', $css), "$cls has its rule");
	}
	pg_assert_contains('.pg-ratio-16x9', $css, 'the guide\'s picture ratio');

	$moving = 0;
	$hn = array();
	_test_re_asm_tpl_nodes($home['tree'], $hn);
	foreach ($hn as $n) {
		if (empty($n['props']['_fx'])) continue;
		$moving++;
		pg_assert_true(in_array($n['props']['_fx']['effect'], array('fade', 'slide-up'), true), 'a known entrance');
	}
	pg_assert_true($moving >= 10, 'the home moves where it fits');
}

// The key "viewing" is the presence word ("is viewing this record"): named
// with it, the page's address said "görüntülüyor" on a Turkish site.
function test_realestate_assembly_viewing_page_address()
{
	$names = array();
	foreach (_test_re_asm_tpl()['pages'] as $page) $names[$page['key']] = $page['name'];
	pg_assert_same('viewing-request', $names['viewing_view'], 'a key of its own');

	$tr = json_decode(file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/tr/v.json'), true);
	pg_assert_same('gezme-talebi', $tr['viewing-request'], 'the address says what the page is');
}

// The Law template's sentence about its clients reads "Müvekkillerin…" in
// Turkish, a lawyer's word: the estate agency has a sentence of its own.
function test_realestate_assembly_faq_lead_is_not_the_lawyers()
{
	$json = json_encode(_test_re_asm_tpl()['pages']);
	pg_assert_true(strpos($json, 'What clients ask before they come to us') === false, 'the lawyer\'s sentence');
	pg_assert_contains('What buyers, sellers and tenants ask', $json, 'its own sentence');
}

// "Received" reads "Alınan" in Turkish, the word over a column of what came
// in; as the state of a viewing or a valuation it said nothing.
function test_realestate_assembly_first_status_is_a_sentence()
{
	$json = json_encode(_test_re_asm_tpl()['widgets']);
	pg_assert_true(strpos($json, '"Received"') === false, 'the bare word');
	pg_assert_contains('"Request received"', $json, 'the state of a new request');
}

// The sale prices were plain text, so a Turkish page wrote "$385,000" beside
// "Aylık 1.500 $", the figures' marks read two ways.
function test_realestate_assembly_sale_prices_are_translated()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-realestate/parts.php');
	pg_assert_same(0, preg_match("/'price_label'\s*=>\s*'/", $source), 'no price written without lang()');
	$tr = json_decode(file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/tr/_.json'), true);
	foreach (array('$385,000', '$520,000', '$890,000') as $price) {
		pg_assert_true(isset($tr[$price]) && strpos($tr[$price], ',') === false, "$price has its Turkish form");
	}
}
