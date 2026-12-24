<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the assembled Car Dealership design template
 * (includes/design_templates/pinegrap-dealership.php): it is offered as a
 * template without a shop, carries every part's pages in order and each
 * widget once, every placed widget, shared part and page placeholder names
 * something the template defines, the contact page's parts are search
 * sections, the pdl- classes equal their rules, the comment threads run on
 * the Comments widget with the reply e-mail's card, and the sample
 * vehicles survive the assembly. Since 2.1.0 a test drive or a service
 * visit is booked at a free time on its own page beside the test drive
 * request, the contact page carries the Map of places block over the
 * Showroom Places list, and Publish switches on the forms and the map.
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

function _test_dl_asm_tpl()
{
	static $tpl = null;
	if ($tpl === null) $tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-dealership.php');
	return $tpl;
}

// Every node of a tree, depth first.
function _test_dl_asm_tpl_nodes($node, &$out)
{
	if (!is_array($node)) return;
	if (isset($node['props'])) $out[] = $node;
	if (!empty($node['children']) && is_array($node['children'])) {
		foreach ($node['children'] as $child) _test_dl_asm_tpl_nodes($child, $out);
	}
}

function test_dealership_assembly_template_offered()
{
	$all = pg_design_templates();
	pg_assert_true(isset($all['pinegrap-dealership']), 'the template is offered');
	pg_assert_true(!isset($all['parts']) && !isset($all['vehicles']) && !isset($all['requests']), 'the parts folder is not read as a template');
	$tpl = _test_dl_asm_tpl();
	pg_assert_true(version_compare($tpl['version'], '1.0.0', '>='), 'a version');
	pg_assert_same('bootstrap5', $tpl['framework']);
	pg_assert_same('bi-car-front', $tpl['icon']);
	pg_assert_same(75, $tpl['order']);
	pg_assert_true(!isset($tpl['requires']), 'the template opens without the shop');
	pg_assert_true(!isset($tpl['catalog']), 'no catalog: a car is sold in the showroom');
	pg_assert_same(5, count($tpl['highlights']));
	pg_assert_same(array('root', 'public', 'registration', 'private'), array_keys($tpl['folders']));
	pg_assert_same('corporate', $tpl['look']);
	pg_assert_same('cobalt', $tpl['palette'], 'the palette the e-mails\' blue is made for');
	pg_assert_same(array('newsletter'), array_keys($tpl['contact_groups']), 'the newsletter is the only contact group');
	pg_assert_true(!empty($tpl['contact_groups']['newsletter']['subscription']), 'the newsletter takes subscriptions');
}

function test_dealership_assembly_template_pages_and_widgets()
{
	$tpl = _test_dl_asm_tpl();
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-dealership';
	include $dir . '/parts.php';
	include $dir . '/mail.php';
	$parts = array(
		array('pages' => include $dir . '/pages_public.php', 'widgets' => array()),
		include $dir . '/vehicles.php',
		include $dir . '/requests.php',
		include $dir . '/finance_requests.php',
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
	pg_assert_same(array('account_bar', 'notice', 'header', 'footer', 'staff_bar', 'test_drive_band', 'email_header', 'email_footer'), array_keys($tpl['shared']));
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
		_test_dl_asm_tpl_nodes($tree, $nodes);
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

function test_dealership_assembly_template_search_and_look()
{
	$tpl = _test_dl_asm_tpl();
	foreach ($tpl['pages'] as $p) {
		$nodes = array();
		_test_dl_asm_tpl_nodes($p['tree'], $nodes);
		$ids = array();
		foreach ($nodes as $n) if (!empty($n['props']['searchSection'])) $ids[] = $n['props']['id'];
		pg_assert_same(count($ids), count(array_unique($ids)), $p['key'] . ': unique search anchors');
		if ($p['key'] === 'contact') {
			pg_assert_true(in_array('contact-details', $ids, true) && in_array('inbox-note', $ids, true), 'contact search sections');
		}
	}

	$styles = json_decode($tpl['assets']['css'], true);
	$css = $styles[0]['content'];
	preg_match_all('/\.(pdl-[a-z0-9-]+)/', $css, $m);
	$ruled = array_values(array_unique($m[1]));
	$classes = '';
	foreach (array($tpl['pages'], $tpl['widgets'], $tpl['shared']) as $set) {
		foreach ($set as $item) {
			$nodes = array();
			_test_dl_asm_tpl_nodes($item['tree'], $nodes);
			foreach ($nodes as $n) if (isset($n['props']['cssClass']) && is_string($n['props']['cssClass'])) $classes .= ' ' . $n['props']['cssClass'];
		}
	}
	preg_match_all('/\bpdl-[a-z0-9-]+/', $classes, $m);
	$used = array_values(array_unique($m[0]));
	sort($ruled);
	sort($used);
	pg_assert_same($ruled, $used, 'pdl- classes and rules match');
	pg_assert_same(2, count(json_decode($tpl['assets']['fonts'], true)), 'two fonts');
}

function _test_dl_asm_threads()
{
	$request = array('reply' => false, 'watch' => false,
		'options' => array('order' => 'oldest', 'featured' => 'none', 'layout' => 'flat', 'max_depth' => 1, 'per_page' => 0, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false));
	return array(
		'post_comments' => array('page' => 'blog_post', 'view' => 'blog_post', 'reply' => true, 'watch' => true,
			'options' => array('order' => 'oldest', 'featured' => 'first', 'layout' => 'threaded', 'max_depth' => 2, 'per_page' => 20, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false)),
		'test_drive_messages' => array('page' => 'test_drive_view', 'view' => 'test_drive_detail') + $request,
		'tradein_messages' => array('page' => 'tradein_view', 'view' => 'tradein_detail') + $request,
		'finance_messages' => array('page' => 'finance_view', 'view' => 'finance_detail') + $request,
		'conversation_replies' => array('page' => 'conversation', 'view' => 'conversation') + $request,
	);
}

// No fixed comments block; each thread keeps its page's settings, is drawn
// for a member, a visitor and the staff, and a request's messages are as
// private as the request.
function test_dealership_assembly_comment_threads()
{
	$tpl = _tpl_threads_tpl('pinegrap-dealership');
	_tpl_threads_check_no_fixed_block('pinegrap-dealership', array(
		'conversation_replies' => 'comments', 'email_comment' => 'comments', 'email_post_comment' => 'comments', 'finance_messages' => 'comments',
		'post_comments' => 'comments', 'test_drive_messages' => 'comments', 'tradein_messages' => 'comments',
	));
	$labels = array('blog_post' => lang('Comment'), 'test_drive_view' => lang('Message'), 'tradein_view' => lang('Message'),
		'finance_view' => lang('Message'), 'conversation' => lang('reply'));
	foreach ($labels as $key => $label) {
		$c = _tpl_threads_page($tpl, $key)['comments'];
		pg_assert_same($label, $c['label'], $key . ': its label');
		pg_assert_true($c['login'] && $c['auto_publish'], $key . ': signed in, published at once');
	}
	foreach (_test_dl_asm_threads() as $key => $t) {
		_tpl_threads_check_thread('pinegrap-dealership', $key, $t);
		_tpl_threads_check_draws('pinegrap-dealership', $key, $t);
	}
	foreach (array('test_drive_detail', 'tradein_detail', 'finance_detail', 'conversation') as $view) {
		pg_assert_same('submitter_only', $tpl['widgets'][$view]['config']['access_control'], $view . ': the customer\'s own');
	}
	_tpl_threads_check_email_card('pinegrap-dealership', 'email_comment', 'email_reply',
		array('test_drive_view', 'tradein_view', 'finance_view', 'conversation'));
	_tpl_threads_check_email_card('pinegrap-dealership', 'email_post_comment', 'email_comment', array('blog_post'));
}

// The sample vehicles are parts.php's $vehicles; the assembly keeps every
// part's return under another name, so the collection still seeds all of
// them.
function test_dealership_assembly_samples()
{
	$tpl = _test_dl_asm_tpl();
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-dealership';
	include $dir . '/parts.php';
	pg_assert_true(count($vehicles) >= 6, 'sample vehicles in parts.php');
	$json = json_encode(array($tpl['pages'], $tpl['widgets']), JSON_UNESCAPED_UNICODE);
	foreach ($vehicles as $key => $v) {
		pg_assert_contains(json_encode($v['summary'], JSON_UNESCAPED_UNICODE), $json, $key . ': its summary is in the template');
	}
}

// The dealer's Google reviews sit under the sample testimonials on the
// home page, with the layout Google asks for.
function test_dealership_assembly_google_reviews()
{
	_tpl_threads_check_google_reviews('pinegrap-dealership', 'google_reviews', 'home', lang('Testimonials'));
	$tpl = _tpl_threads_tpl('pinegrap-dealership');
	$home = json_encode(_tpl_threads_page($tpl, 'home')['tree'], JSON_UNESCAPED_UNICODE);
	pg_assert_true(strpos($home, '"templateWidget":"google_reviews"') !== false, 'the home places the Google reviews');
	pg_assert_true(strpos($home, '"templateWidget":"home_featured"') !== false && strpos($home, '"templateWidget":"home_used"') !== false, 'the home places the featured and the used cars');
}

// The home is built on the Car Dealership blocks and CTA: Sticky Bar: every
// pg-dl- and pg-sticky- class's rule ships in the User Styles, the
// interactions are kept as written, one h1 (the first showroom panel, on
// load), three panels with their photos, the bar sticking through the rest
// of the page, the finder's filters and the three ways' requests.
function test_dealership_assembly_home_on_dealership_blocks()
{
	$tpl = _test_dl_asm_tpl();
	pg_assert_true(version_compare($tpl['version'], '2.0.0', '>='), 'version raised');
	$styles = json_decode($tpl['assets']['css'], true);
	$css = $styles[0]['content'];
	$home = null;
	foreach ($tpl['pages'] as $p) if ($p['key'] === 'home') $home = $p['tree'];
	$nodes = array();
	_test_dl_asm_tpl_nodes($home, $nodes);
	$classes = '';
	$effects = array();
	$h1 = 0;
	$panels = 0;
	foreach ($nodes as $n) {
		$class = isset($n['props']['cssClass']) && is_string($n['props']['cssClass']) ? $n['props']['cssClass'] : '';
		$classes .= ' ' . $class;
		if ((isset($n['props']['tag']) ? $n['props']['tag'] : '') === 'h1') $h1++;
		if (strpos(' ' . $class . ' ', ' pg-dl-panel ') !== false) {
			$panels++;
			pg_assert_true(strpos($n['props']['_attrs'][0]['value'], 'background-image: url(https://picsum.photos/seed/pinegrap-dealership-panel-') === 0, 'a panel\'s photo is its background');
		}
		if (!isset($n['props']['_fx'])) continue;
		$effects[] = $n['props']['_fx']['effect'];
		$kept = pg_fx_normalize($n['props']['_fx']);
		foreach ($n['props']['_fx'] as $field => $value) {
			pg_assert_true(is_array($kept) && isset($kept[$field]) && $kept[$field] === $value, 'home: ' . $field . ' is kept as written');
		}
	}
	preg_match_all('/(?<![\w-])pg-(dl|sticky)-[a-z0-9-]+/', $classes, $m);
	foreach (array_unique($m[0]) as $class) pg_assert_contains('.' . $class, $css, 'the rule of ' . $class . ' ships');
	pg_assert_contains('.pg-shade-bottom', $css, 'the core scrim of the tiles ships');
	pg_assert_same(1, $h1, 'one h1');
	pg_assert_same(3, $panels, 'three showroom panels');
	pg_assert_same(1, count(array_keys($effects, 'sticky', true)), 'one sticky bar');
	pg_assert_true(count($effects) >= 8, 'the home moves');

	$json = json_encode($home, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	pg_assert_contains('"tag":"h1","text":"Velo Volt Long Range"', $json, 'the first panel is the page\'s title');
	pg_assert_contains('"trigger":"load"', $json, 'the first panel comes in on load');
	pg_assert_contains('{{page:test_drive}}?vehicle=Velo%20Volt%20Long%20Range', $json, 'a panel books a test drive of its car');
	pg_assert_contains('{{page:vehicles}}?body=SUV', $json, 'a panel opens the stock of its body style');
	pg_assert_contains('"id":"car-velo-volt"', $json, 'a panel is a search section');
	pg_assert_contains('"id":"stock"', $json, 'the finder is a search section');
	pg_assert_contains('"id":"ways"', $json, 'the three ways are a search section');
	foreach (array('{{page:new_cars}}', '{{page:used_cars}}', '{{page:tradein}}', '{{page:finance}}') as $href) {
		pg_assert_contains('"href":"' . $href . '"', $json, 'the home links ' . $href);
	}
	pg_assert_false(strpos($classes, 'btn-light') !== false, 'no fixed light button on the home');
}

function _test_dl_asm_page($key)
{
	foreach (_test_dl_asm_tpl()['pages'] as $p) {
		if ($p['key'] === $key) return $p;
	}
	return null;
}

// The booking page (2.1.0): public, the booking widget's starter on its
// own page with motion, the test drive request, the service page and the
// booking page linking each other, the sample services within the showroom
// hours, the footer's link and the search section.
function test_dealership_assembly_booking()
{
	$tpl = _test_dl_asm_tpl();
	$page = _test_dl_asm_page('book_online');
	pg_assert_same('public', $page['folder'], 'anyone may book');
	pg_assert_same(array('regionType' => 'booking'), $tpl['widgets']['booking_slots']['config']);
	pg_assert_same('book_online', $tpl['widgets']['booking_slots']['page']);
	pg_assert_same('starter', $tpl['widgets']['booking_slots']['tree']);
	$json = json_encode($page['tree']);
	pg_assert_contains('{{page:test_drive}}', $json, 'the booking page offers the request');
	pg_assert_contains('"_fx":{"effect":"fade","trigger":"view"}', $json, 'the booking page moves');
	pg_assert_contains('"searchSection":true', $json, 'the booking page is a search section');
	pg_assert_contains('{{page:book_online}}', json_encode(_test_dl_asm_page('test_drive')['tree']), 'the request offers the booking page');
	pg_assert_contains('{{page:book_online}}', json_encode(_test_dl_asm_page('service')['tree']), 'Book a Service opens the booking page');
	pg_assert_contains('{{page:book_online}}', json_encode($tpl['shared']['footer']['tree']), 'the footer links the booking page');

	$booking = pg_design_template_booking($tpl);
	pg_assert_same(4, count($booking['services']), 'a test drive and three workshop visits');
	pg_assert_same(0, $booking['services'][0]['price'], 'a test drive is free');
	pg_assert_same(array(1, 2, 3, 4, 5, 6), array_keys($booking['hours']), 'Monday to Saturday, as the workshop');
	pg_assert_same(array(array('10:00', '16:00')), $booking['hours'][6], 'Saturday as the showroom hours');
	pg_assert_same(array('forms', 'maps'), pg_design_template_features($tpl), 'Publish switches on the forms and the map');
	pg_assert_true(version_compare($tpl['version'], '2.1.0', '>='), 'the version moved');
}

// The map (2.1.0): the contact page carries the Map of places block with
// the data attributes pg_map.js reads, its first form list is the public
// Showroom Places list, whose form has the two number fields and the
// dealer's showroom; the block's rules are in User Styles; the staff reach
// the form.
function test_dealership_assembly_showrooms_map()
{
	$tpl = _test_dl_asm_tpl();
	$json = json_encode(_test_dl_asm_page('contact')['tree']);
	foreach (array('data-pg-map', 'data-pg-map-search', 'data-pg-map-picture', 'data-pg-map-status', 'data-pg-map-list', 'data-pg-map-sample') as $a) {
		pg_assert_true(strpos($json, '"' . $a . '"') !== false, "the block carries $a");
	}
	pg_assert_true(pg_place_list_tree_holds_block($json, function () { return ''; }), 'places.php finds the block on the page');
	pg_assert_true(strpos($json, '"templateWidget":"showroom_places"') !== false, 'the page places the showrooms list');
	pg_assert_true(strpos($json, '"templateWidget":"contact_form"') < strpos($json, '"templateWidget":"showroom_places"'), 'the form comes first, the map after it');
	pg_assert_contains('"id":"getting-here"', $json, 'the map\'s section is a search section');
	pg_assert_contains('#getting-here', $json, 'the contact details lead to the map');

	$w = $tpl['widgets']['showroom_places'];
	pg_assert_same('form_list_view', $w['config']['regionType']);
	pg_assert_same('contact', $w['page']);
	pg_assert_same('{{tab:place_entry}}', $w['config']['custom_form_page_id']);
	pg_assert_true(pg_sw_form_widget_public($w['config']), 'the list is public');

	$entry = _test_dl_asm_page('place_entry');
	pg_assert_same('private', $entry['folder'], 'the staff add a showroom');
	pg_assert_same(1, $entry['form']['collection']);
	$sample = $entry['form']['sample_records'][0];
	pg_assert_true(is_numeric($sample['latitude']) && is_numeric($sample['longitude']), 'the showroom has coordinates');
	$form = json_encode($tpl['widgets']['place_form']['tree']);
	foreach (array('name', 'address', 'hours', 'phone', 'latitude', 'longitude', 'getting_here') as $name) {
		pg_assert_contains('"value":"' . $name . '"', $form, "the form asks for $name");
	}
	pg_assert_contains('{{page:place_entry}}', json_encode($tpl['shared']['staff_bar']['tree']), 'the staff bar links the form');
	pg_assert_contains('.pg-map-list', $tpl['assets']['css'], 'the block\'s rules ship');
}

// The signature pages (2.2.0): the stock lists, the vehicle page, the
// service centre and finance are built on the Dealership blocks and the
// general ones, move, ship the rules of what they place, have one h1 and
// no fixed colour class.
function test_dealership_assembly_signature_pages_on_blocks()
{
	$tpl = _test_dl_asm_tpl();
	pg_assert_true(version_compare($tpl['version'], '2.2.0', '>='), 'version raised for the signature pages');
	$styles = json_decode($tpl['assets']['css'], true);
	$css = $styles[0]['content'];
	$trees = array();
	foreach (array('vehicles', 'new_cars', 'used_cars', 'service', 'finance') as $key) $trees[$key] = _test_dl_asm_page($key)['tree'];
	$trees['vehicle'] = $tpl['widgets']['vehicle_detail']['tree'];
	foreach ($trees as $key => $tree) {
		$nodes = array();
		_test_dl_asm_tpl_nodes($tree, $nodes);
		$classes = '';
		$h1 = 0;
		$moves = 0;
		foreach ($nodes as $n) {
			$class = isset($n['props']['cssClass']) && is_string($n['props']['cssClass']) ? $n['props']['cssClass'] : '';
			$classes .= ' ' . $class;
			if ((isset($n['props']['tag']) ? $n['props']['tag'] : '') === 'h1') $h1++;
			if (!isset($n['props']['_fx'])) continue;
			$moves++;
			$kept = pg_fx_normalize($n['props']['_fx']);
			foreach ($n['props']['_fx'] as $field => $value) {
				pg_assert_true(is_array($kept) && isset($kept[$field]) && $kept[$field] === $value, "$key: $field is kept as written");
			}
		}
		preg_match_all('/(?<![\w-])pg-(dl|hero|shade)-[a-z0-9-]+/', $classes, $m);
		foreach (array_unique($m[0]) as $class) pg_assert_contains('.' . $class, $css, "$key: the rule of $class ships");
		pg_assert_same(1, $h1, "$key: one h1");
		pg_assert_true($moves >= 3, "$key: the page moves");
		pg_assert_false((bool)preg_match('/(?<![\w-])(text-white|text-dark|bg-dark|bg-white|bg-light|btn-light|btn-dark|alert-light)(?![\w-])/', $classes), "$key: no fixed colour class");
	}

	// The lists open on the Stock Finder: the title is the h1 and the body
	// styles and makes filter the page itself.
	foreach (array('vehicles', 'new_cars', 'used_cars') as $key) {
		$json = json_encode($trees[$key], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		pg_assert_contains('pg-dl-shapes', $json, "$key: the body styles");
		pg_assert_contains('{{page:' . $key . '}}?body=SUV', $json, "$key: a body style filters this page");
		pg_assert_contains('{{page:' . $key . '}}?make=Aster', $json, "$key: a make filters this page");
		pg_assert_contains('{{page:' . $key . '}}?fuel=', $json, "$key: the fuel links stay");
	}

	// The vehicle page: the figures read the record, the photo is wide.
	$json = json_encode($trees['vehicle'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	pg_assert_contains('pg-dl-figures', $json, 'vehicle: the showroom figures');
	foreach (array('year', 'mileage', 'power', 'title', 'price_label', 'photo_1') as $token) {
		pg_assert_contains('"' . $token . '"', $json, "vehicle: $token is bound");
	}
	pg_assert_contains('ratio ratio-16x9', $json, 'vehicle: the first photo is wide');
	pg_assert_contains('"effect":"sticky"', $json, 'vehicle: the price card stays in view');

	pg_assert_contains('pg-hero-tall', json_encode($trees['service']), 'service: Hero (Image Background)');
	$json = json_encode($trees['finance'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	pg_assert_contains('pg-dl-figures', $json, 'finance: the desk\'s figures');
	pg_assert_same(3, substr_count($json, '"_label":"Step Card"'), 'finance: three steps');
}
