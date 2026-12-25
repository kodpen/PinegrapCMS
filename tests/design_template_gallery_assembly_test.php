<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the assembled Art Gallery design template
 * (includes/design_templates/pinegrap-gallery.php): it is offered as a
 * template that opens without the shop, with the shop's catalog, carries
 * every part's pages in order (exactly the plan's pages) and each widget
 * once, only shop pages need the shop, every placed widget, shared part
 * and page placeholder names something the template defines, the contact
 * page's parts are search sections, the pgl- classes equal their rules,
 * the two fonts pair as no other template does, the comment threads run
 * on the Comments widget with the reply e-mail's card, and the sample
 * artists, exhibitions, works and products survive the assembly.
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
require_once(__DIR__ . '/design_template_gallery_test.php');

function _test_gl_asm_tpl()
{
	static $tpl = null;
	if ($tpl === null) $tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-gallery.php');
	return $tpl;
}

// Every node of a tree, depth first.
function _test_gl_asm_tpl_nodes($node, &$out)
{
	if (!is_array($node)) return;
	if (isset($node['props'])) $out[] = $node;
	if (!empty($node['children']) && is_array($node['children'])) {
		foreach ($node['children'] as $child) _test_gl_asm_tpl_nodes($child, $out);
	}
}

function test_gallery_assembly_template_offered()
{
	$all = pg_design_templates();
	pg_assert_true(isset($all['pinegrap-gallery']), 'the template is offered');
	pg_assert_true(!isset($all['parts']) && !isset($all['cards']) && !isset($all['requests']), 'the parts folder is not read as a template');
	$tpl = _test_gl_asm_tpl();
	pg_assert_true(version_compare($tpl['version'], '1.0.0', '>='), 'a version');
	pg_assert_same('bootstrap5', $tpl['framework']);
	pg_assert_same('bi-easel2', $tpl['icon']);
	pg_assert_same(133, $tpl['order']);
	pg_assert_true(!isset($tpl['requires']), 'the template opens without the shop');
	pg_assert_true(!empty($tpl['catalog']), 'the shop\'s catalog');
	pg_assert_same(6, count($tpl['highlights']));
	pg_assert_true(version_compare($tpl['version'], '1.1.0', '>='), 'raised for the calendar, the reviews, Favourites and Google reviews');
	pg_assert_true(version_compare($tpl['version'], '1.2.0', '>='), 'raised for the home drawn on the Art Gallery blocks');
	pg_assert_true(version_compare($tpl['version'], '1.3.0', '>='), 'raised for the artists and exhibitions pages drawn on the Art Gallery blocks');
	pg_assert_same(array('calendars', 'commerce', 'forms', 'maps'), pg_design_template_features($tpl), 'Publish switches on the calendars, the shop, the forms and the map');
	pg_assert_same(array(), pg_design_template_features_unknown($tpl), 'every name known');
	pg_assert_same(array('root', 'public', 'registration', 'private'), array_keys($tpl['folders']));
	pg_assert_same('precision', $tpl['look']);
	pg_assert_same('graphite', $tpl['palette']);
	pg_assert_same(array('newsletter'), array_keys($tpl['contact_groups']), 'the newsletter is the only contact group');
	pg_assert_true(!empty($tpl['contact_groups']['newsletter']['subscription']), 'the newsletter takes subscriptions');
}

function test_gallery_assembly_template_pages_and_widgets()
{
	$tpl = _test_gl_asm_tpl();
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-gallery';
	include $dir . '/parts.php';
	include $dir . '/cards.php';
	include $dir . '/mail.php';
	$parts = array(
		include $dir . '/pages_public.php',
		include $dir . '/artists.php',
		include $dir . '/exhibitions.php',
		include $dir . '/requests.php',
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
	pg_assert_same($expected, $keys, 'every part\'s pages, in order');
	$plan = _test_gl_page_keys();
	sort($plan);
	$sorted = $keys;
	sort($sorted);
	pg_assert_same($plan, $sorted, 'exactly the plan\'s pages');
	pg_assert_same(count($keys), count(array_unique($keys)), 'page keys are unique');
	pg_assert_same($widget_count, count($tpl['widgets']), 'every widget once');
	pg_assert_same(array('account_bar', 'notice', 'header', 'footer', 'staff_bar', 'viewing_band', 'email_header', 'email_footer'), array_keys($tpl['shared']));
	// Only the shop's pages and the address book need the shop.
	$shop_keys = array('address_book');
	foreach ($parts[4]['pages'] as $p) $shop_keys[] = $p['key'];
	foreach ($tpl['pages'] as $p) {
		pg_assert_same(in_array($p['key'], $shop_keys, true), isset($p['requires']), $p['key'] . ': needs the shop only if it is a shop page');
	}

	// Every placed widget and shared part is defined, every page and tab
	// placeholder names a page, every folder placeholder a folder.
	$trees = array();
	foreach ($tpl['pages'] as $p) $trees[] = $p['tree'];
	foreach ($tpl['widgets'] as $w) if (isset($w['tree'])) $trees[] = $w['tree'];
	foreach ($tpl['shared'] as $s) $trees[] = $s['tree'];
	$placed = array();
	foreach ($trees as $tree) {
		$nodes = array();
		_test_gl_asm_tpl_nodes($tree, $nodes);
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

function test_gallery_assembly_template_search_and_look()
{
	$tpl = _test_gl_asm_tpl();
	foreach ($tpl['pages'] as $p) {
		$nodes = array();
		_test_gl_asm_tpl_nodes($p['tree'], $nodes);
		$ids = array();
		foreach ($nodes as $n) if (!empty($n['props']['searchSection'])) $ids[] = $n['props']['id'];
		pg_assert_same(count($ids), count(array_unique($ids)), $p['key'] . ': unique search anchors');
		if ($p['key'] === 'contact') {
			pg_assert_true(in_array('contact-details', $ids, true) && in_array('inbox-note', $ids, true), 'contact search sections');
		}
	}

	$styles = json_decode($tpl['assets']['css'], true);
	$css = $styles[0]['content'];
	preg_match_all('/\.(pgl-[a-z0-9-]+)/', $css, $m);
	$ruled = array_values(array_unique($m[1]));
	$classes = '';
	foreach (array($tpl['pages'], $tpl['widgets'], $tpl['shared']) as $set) {
		foreach ($set as $item) {
			$nodes = array();
			_test_gl_asm_tpl_nodes($item['tree'], $nodes);
			foreach ($nodes as $n) if (isset($n['props']['cssClass']) && is_string($n['props']['cssClass'])) $classes .= ' ' . $n['props']['cssClass'];
		}
	}
	preg_match_all('/\bpgl-[a-z0-9-]+/', $classes, $m);
	$used = array_values(array_unique($m[0]));
	sort($ruled);
	sort($used);
	pg_assert_same($ruled, $used, 'pgl- classes and rules match');
	// The Art Gallery blocks the pages place bring their rules in the same
	// User Styles entry, from the family file, never a copy.
	preg_match_all('/\bpg-ag-[a-z0-9-]+/', $classes, $m);
	pg_assert_true(count($m[0]) > 0, 'the pages place Art Gallery blocks');
	$block_css = pg_designer_block_css(array('artgallery-wall', 'artgallery-roster', 'artgallery-invitation'));
	foreach (array('pg-ag-wall', 'pg-ag-label', 'pg-ag-dot', 'pg-ag-roster', 'pg-ag-card') as $rule) {
		pg_assert_true(strpos($css, '.' . $rule . ' ') !== false, 'the User Styles carry ' . $rule);
	}
	pg_assert_true(strpos($css, trim($block_css)) !== false, 'the block rules are the family file\'s own');
	$fonts = json_decode($tpl['assets']['fonts'], true);
	pg_assert_same(array('DM Serif Display', 'Inter'), array($fonts[0]['family'], $fonts[1]['family']), 'a display serif and a clean sans');
	// No other template pairs the same two fonts.
	foreach (pg_design_templates() as $id => $other) {
		if ($id === 'pinegrap-gallery' || empty($other['assets']['fonts'])) continue;
		$families = array();
		foreach ((array)json_decode($other['assets']['fonts'], true) as $f) if (isset($f['family'])) $families[] = $f['family'];
		pg_assert_false(in_array('DM Serif Display', $families, true) && in_array('Inter', $families, true), $id . ': another pair of fonts');
	}
}

function _test_gl_asm_threads()
{
	$request = array('reply' => false, 'watch' => false,
		'options' => array('order' => 'oldest', 'featured' => 'none', 'layout' => 'flat', 'max_depth' => 1, 'per_page' => 0, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false));
	return array(
		'post_comments' => array('page' => 'blog_post', 'view' => 'blog_post', 'reply' => true, 'watch' => true,
			'options' => array('order' => 'oldest', 'featured' => 'first', 'layout' => 'threaded', 'max_depth' => 2, 'per_page' => 20, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false)),
		'enquiry_messages' => array('page' => 'enquiry_view', 'view' => 'enquiry_detail') + $request,
		'viewing_messages' => array('page' => 'viewing_view', 'view' => 'viewing_detail') + $request,
		'conversation_replies' => array('page' => 'conversation', 'view' => 'conversation') + $request,
	);
}

// No fixed comments block; each thread keeps its page's settings, is drawn
// for a member, a visitor and the staff, and a request's messages are as
// private as the request.
function test_gallery_assembly_comment_threads()
{
	$tpl = _tpl_threads_tpl('pinegrap-gallery');
	_tpl_threads_check_no_fixed_block('pinegrap-gallery', array(
		'enquiry_messages' => 'comments', 'conversation_replies' => 'comments', 'email_comment' => 'comments', 'email_post_comment' => 'comments',
		'viewing_messages' => 'comments', 'post_comments' => 'comments', 'product_reviews' => 'comments',
	));
	$labels = array('blog_post' => lang('Comment'), 'enquiry_view' => lang('Message'), 'viewing_view' => lang('Message'),
		'conversation' => lang('reply'), 'product' => lang('Review'));
	foreach ($labels as $key => $label) {
		$c = _tpl_threads_page($tpl, $key)['comments'];
		pg_assert_same($label, $c['label'], $key . ': its label');
		pg_assert_true($c['login'] && $c['auto_publish'], $key . ': signed in, published at once');
	}
	pg_assert_true(!empty(_tpl_threads_page($tpl, 'product')['comments']['rating']), 'a product\'s reviews carry stars');
	foreach (_test_gl_asm_threads() as $key => $t) {
		_tpl_threads_check_thread('pinegrap-gallery', $key, $t);
		_tpl_threads_check_draws('pinegrap-gallery', $key, $t);
	}
	foreach (array('enquiry_detail', 'viewing_detail', 'conversation') as $view) {
		pg_assert_same('submitter_only', $tpl['widgets'][$view]['config']['access_control'], $view . ': the owner\'s own');
	}
	_tpl_threads_check_email_card('pinegrap-gallery', 'email_comment', 'email_reply',
		array('enquiry_view', 'viewing_view', 'conversation'));
	_tpl_threads_check_email_card('pinegrap-gallery', 'email_post_comment', 'email_comment', array('blog_post'));
}

// The gallery's Google reviews follow the collectors' words on the home
// page and show only once Google Reviews is set up; they stand without the
// shop.
function test_gallery_assembly_google_reviews()
{
	_tpl_threads_check_google_reviews('pinegrap-gallery', 'google_reviews', 'home', lang('Collector Stories'));
	pg_assert_false(isset(_test_gl_asm_tpl()['widgets']['google_reviews']['requires']), 'no shop needed');
}

// Favourites is linked from My Account and the footer only while the shop
// is on, so a site without it has no dead link.
function test_gallery_assembly_favourites_links()
{
	$tpl = _test_gl_asm_tpl();
	$account = json_encode($tpl['widgets']['my_account']['tree']);
	pg_assert_same(defined('ECOMMERCE') && ECOMMERCE, strpos($account, '"__my_account_wishlist_url"') !== false, 'My Account links Favourites with the shop on');
	pg_assert_same(defined('ECOMMERCE') && ECOMMERCE, strpos(json_encode($tpl['shared']['footer']['tree']), '{{page:favourites}}') !== false, 'and the footer');
}

// The sample artists, exhibitions and works are parts.php's $artists,
// $exhibitions and $works; the assembly keeps every part's return under
// another name, so the pages still show every artist, exhibition and work,
// and the catalog carries every range.
function test_gallery_assembly_samples()
{
	$tpl = _test_gl_asm_tpl();
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-gallery';
	include $dir . '/parts.php';
	pg_assert_true(count($artists) >= 5 && count($works) >= 6, 'sample artists and works in parts.php');
	$json = json_encode(array($tpl['pages'], $tpl['widgets'], $tpl['shared']), JSON_UNESCAPED_UNICODE);
	foreach ($artists as $key => $a) {
		pg_assert_contains(json_encode($a['name'], JSON_UNESCAPED_UNICODE), $json, $key . ': the artist is in the template');
	}
	foreach ($exhibitions as $key => $x) {
		pg_assert_contains(json_encode($x['title'], JSON_UNESCAPED_UNICODE), $json, $key . ': the exhibition is in the template');
	}
	foreach ($works as $key => $w) {
		pg_assert_contains(json_encode($w['title'], JSON_UNESCAPED_UNICODE), $json, $key . ': the work is in the template');
	}
	$catalog = json_encode($tpl['catalog'], JSON_UNESCAPED_UNICODE);
	foreach (array(lang('Signed Editions'), lang('Small Works'), lang('Exhibition Catalogues')) as $range) {
		pg_assert_contains(json_encode($range, JSON_UNESCAPED_UNICODE), $catalog, $range . ': the range is in the catalog');
	}
}

// The home places the exhibitions, the artists and the Journal's newest
// posts.
function test_gallery_assembly_home()
{
	$tpl = _tpl_threads_tpl('pinegrap-gallery');
	$home = json_encode(_tpl_threads_page($tpl, 'home')['tree'], JSON_UNESCAPED_UNICODE);
	foreach (array('home_exhibitions', 'home_artists', 'home_posts') as $key) {
		pg_assert_true(strpos($home, '"templateWidget":"' . $key . '"') !== false, 'the home places ' . $key);
	}
}

// The visit page's map: the marks pg_map.js reads, the list under it over
// the staff's Gallery Places form, the sample places with coordinates, the
// block's styles and the Maps feature; the footer's address opens it.
function test_gallery_assembly_places_map()
{
	$tpl = _tpl_threads_tpl('pinegrap-gallery');
	$tree = json_encode(_tpl_threads_page($tpl, 'visit')['tree']);
	foreach (array('data-pg-map', 'data-pg-map-search', 'data-pg-map-status', 'data-pg-map-list', 'data-pg-map-sample') as $mark) {
		pg_assert_contains('"' . $mark . '"', $tree, "the map carries $mark");
	}
	pg_assert_contains('"id":"gl-places-map"', $tree);
	pg_assert_contains('{{page:visit}}#gl-places-map', json_encode($tpl['shared']['footer']['tree']));
	$list = $tpl['widgets']['gallery_places'];
	pg_assert_same(array('visit', 'form_list_view', '{{tab:place_entry}}'), array($list['page'], $list['config']['regionType'], $list['config']['custom_form_page_id']));
	$form = json_encode($tpl['widgets']['place_form']['tree']);
	$records = _tpl_threads_page($tpl, 'place_entry')['form']['sample_records'];
	pg_assert_same(2, count($records), 'two sample places');
	foreach ($records as $r) {
		pg_assert_true(is_numeric($r['latitude']) && is_numeric($r['longitude']), $r['name'] . ' is on the map');
		foreach (array_keys($r) as $field) pg_assert_contains('"' . $field . '"', $form, "the form asks $field");
	}
	pg_assert_contains('.pg-map-', $tpl['assets']['css'], 'the map\'s styles');
}

// The sample events and private viewings: free viewings within the opening
// hours, closed on Sunday and Monday, and the calendar the page lists.
function test_gallery_assembly_events_and_viewings()
{
	$tpl = _tpl_threads_tpl('pinegrap-gallery');
	pg_assert_same(array(2, 3, 4, 5, 6), array_keys($tpl['booking']['staff']['hours']), 'the opening days');
	foreach ($tpl['booking']['services'] as $s) pg_assert_same(0, $s['price'], $s['name'] . ': free');
	pg_assert_same(4, count($tpl['events']['items']));
	pg_assert_same(array(), $tpl['widgets']['exhibition_calendar']['config']['calendar_ids'], 'the page lists every calendar, the sample one too');
}
