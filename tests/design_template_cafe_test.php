<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Cafe design template (includes/design_templates/pinegrap-cafe.php)
 * and the parts the Clinic template shares with it: the sample events fall
 * on their weekdays and are still to come, the catering guest count is a
 * whole number from 1, the menu price field explains its format, the
 * consent boxes link the privacy page both templates carry, the Cafe's
 * comment threads are drawn by the Comments widget (the post's comments,
 * the messages of a booking and of a catering request, a conversation's
 * replies, the reply e-mail's card) and its Google Reviews widget stands
 * beside the sample words of the home page.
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

// A template as the loader reads it, read once per run.
function _test_tpl_cafe_load($id)
{
	static $out = array();
	if (!isset($out[$id])) {
		$out[$id] = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/' . $id . '.php');
	}
	return $out[$id];
}

// A page of a template by its key, or null.
function _test_tpl_cafe_page($tpl, $key)
{
	foreach ($tpl['pages'] as $p) {
		if (isset($p['key']) && $p['key'] === $key) return $p;
	}
	return null;
}

// Every node of a tree, depth first.
function _test_tpl_cafe_nodes($node, &$out)
{
	if (!is_array($node)) return;
	if (isset($node['props'])) $out[] = $node;
	if (!empty($node['children']) && is_array($node['children'])) {
		foreach ($node['children'] as $child) _test_tpl_cafe_nodes($child, $out);
	}
}

// The node with an id in a page's tree or in any widget's tree, or null.
function _test_tpl_cafe_node_by_id($tpl, $id)
{
	$trees = array();
	foreach ($tpl['pages'] as $p) $trees[] = isset($p['tree']) ? $p['tree'] : null;
	foreach ((isset($tpl['widgets']) ? $tpl['widgets'] : array()) as $w) $trees[] = isset($w['tree']) ? $w['tree'] : null;
	foreach ($trees as $tree) {
		$nodes = array();
		_test_tpl_cafe_nodes($tree, $nodes);
		foreach ($nodes as $n) {
			if (isset($n['props']['id']) && $n['props']['id'] === $id) return $n;
		}
	}
	return null;
}

// The parent of the node with an id, searched in pages and widgets, or null.
function _test_tpl_cafe_parent_of($tpl, $id)
{
	$trees = array();
	foreach ($tpl['pages'] as $p) $trees[] = isset($p['tree']) ? $p['tree'] : null;
	foreach ((isset($tpl['widgets']) ? $tpl['widgets'] : array()) as $w) $trees[] = isset($w['tree']) ? $w['tree'] : null;
	foreach ($trees as $tree) {
		$nodes = array();
		_test_tpl_cafe_nodes($tree, $nodes);
		foreach ($nodes as $n) {
			foreach ((isset($n['children']) && is_array($n['children'])) ? $n['children'] : array() as $c) {
				if (isset($c['props']['id']) && $c['props']['id'] === $id) return $n;
			}
		}
	}
	return null;
}

function _test_tpl_cafe_attr($node, $name)
{
	foreach ((isset($node['props']['_attrs']) ? $node['props']['_attrs'] : array()) as $a) {
		if (isset($a['name']) && $a['name'] === $name) return (string)$a['value'];
	}
	return null;
}

// The sample events of the Events form.
function _test_tpl_cafe_events()
{
	$page = _test_tpl_cafe_page(_test_tpl_cafe_load('pinegrap-cafe'), 'event_new');
	return $page['form']['sample_records'];
}

function test_design_template_cafe_event_weekdays()
{
	$by_title = array();
	foreach (_test_tpl_cafe_events() as $e) $by_title[$e['title']] = $e;
	pg_assert_true(isset($by_title[lang('Acoustic Friday')]), 'Acoustic Friday is a sample event');
	pg_assert_same('5', date('N', strtotime($by_title[lang('Acoustic Friday')]['event_date'])), 'Acoustic Friday falls on a Friday');
	$found = false;
	foreach ($by_title as $e) {
		if ($e['cafe'] !== lang('Business District')) continue;
		$found = true;
		pg_assert_true((int)date('N', strtotime($e['event_date'])) <= 5, $e['title'] . ': the Business District café is open on its day');
	}
	pg_assert_true($found, 'an event is at the Business District café');
}

function test_design_template_cafe_event_dates_ahead()
{
	$today = strtotime(pg_design_template_today());
	foreach (_test_tpl_cafe_events() as $e) {
		$day = strtotime($e['event_date']);
		pg_assert_true($day > $today, $e['title'] . ': after today');
		pg_assert_true($day <= $today + 35 * 86400, $e['title'] . ': within 35 days');
	}
}

function test_design_template_cafe_guests_pattern()
{
	$node = _test_tpl_cafe_node_by_id(_test_tpl_cafe_load('pinegrap-cafe'), 'cf-quote-guests');
	pg_assert_true($node !== null, 'the guests control exists');
	$pattern = _test_tpl_cafe_attr($node, 'pattern');
	pg_assert_true($pattern !== null && $pattern !== '', 'the guests control has a pattern');
	pg_assert_true(!empty($node['props']['_cf']['validation_message']), 'the guests control has a validation message');
	// As custom_form.php checks a submitted value.
	$re = '/^(?:' . str_replace('/', '\\/', (string)$pattern) . ')$/u';
	pg_assert_same(1, preg_match($re, '12'), '12 guests');
	foreach (array('0', '-5', '1.5', '') as $bad) {
		pg_assert_same(0, preg_match($re, $bad), '"' . $bad . '" is refused');
	}
}

function test_design_template_cafe_price_hint()
{
	$tpl = _test_tpl_cafe_load('pinegrap-cafe');
	$node = _test_tpl_cafe_node_by_id($tpl, 'cf-dish-price');
	pg_assert_same('cf-dish-price-help', _test_tpl_cafe_attr($node, 'aria-describedby'), 'the price input names its hint');
	pg_assert_true(_test_tpl_cafe_node_by_id($tpl, 'cf-dish-price-help') !== null, 'the hint element exists');
}

function test_design_template_cafe_clinic_privacy_page()
{
	$consents = array(
		'pinegrap-appstudio' => array('ma-st-consent', 'ma-pj-consent', 'ma-beta-consent'),
		'pinegrap-cafe'   => array('cf-res-consent', 'cf-quote-consent'),
		'pinegrap-clinic' => array('cl-appt-consent'),
		'pinegrap-courses' => array('pco-enrol-consent'),
		'pinegrap-events' => array('ev-reg-consent'),
		'pinegrap-law'    => array('lw-con-consent', 'lw-app-consent'),
		'pinegrap-portfolio' => array('pd-br-consent'),
		'pinegrap-realestate' => array('re-vw-consent', 're-va-consent'),
		'pinegrap-salon'  => array('sl-book-consent'),
		'pinegrap-launch' => array('lx-ti-consent', 'lx-sr-consent'),
		'pinegrap-dealership' => array('dl-td-consent', 'dl-ti-consent', 'dl-fi-consent'),
		'pinegrap-hotel' => array('ht-bk-consent', 'ht-ev-consent'),
		'pinegrap-market' => array('mk-ap-consent', 'mk-hp-consent'),
		'pinegrap-photo' => array('ph-bk-consent', 'ph-sel-consent'),
		'pinegrap-charity' => array('ch-pl-consent', 'ch-vo-consent', 'ch-su-consent', 'ch-contact-consent'),
		'pinegrap-travel' => array('tv-bk-consent', 'tv-eq-consent'),
		'pinegrap-wedding' => array('wd-enq-consent'),
		'pinegrap-construction' => array('cn-qt-consent', 'cn-app-consent'),
		'pinegrap-school' => array('sh-ap-consent', 'sh-vs-consent'),
		'pinegrap-gym' => array('gy-cb-consent', 'gy-jn-consent'),
		'pinegrap-museum' => array('mz-eb-consent', 'mz-sv-consent'),
		'pinegrap-music' => array('mu-bk-consent'),
		'pinegrap-architecture' => array('ai-enq-consent', 'ai-con-consent', 'ai-app-consent'),
		'pinegrap-campsite' => array('cp-rq-consent', 'cp-gr-consent'),
		'pinegrap-cityhall' => array('cy-rq-consent', 'cy-mt-consent'),
		'pinegrap-library' => array('lib-eb-consent', 'lib-mb-consent', 'lib-rs-consent', 'lib-rb-consent'),
		'pinegrap-marina' => array('mn-rq-consent', 'mn-ce-consent', 'mn-ev-consent'),
		'pinegrap-theatre' => array('th-hire-consent', 'th-sg-consent', 'th-yp-consent'),
		'pinegrap-restaurant' => array('rt-rs-consent', 'rt-pd-consent'),
		'pinegrap-drivingschool' => array('drv-en-consent', 'drv-ls-consent'),
		'pinegrap-sportsclub' => array('sp-rg-consent', 'sp-tr-consent', 'sp-sp-consent'),
		'pinegrap-pharmacy' => array('rx-pr-consent', 'rx-aq-consent'),
		'pinegrap-ferry' => array('fy-bk-consent', 'fy-gr-consent'),
		'pinegrap-coworking' => array('cw-tr-consent', 'cw-oe-consent', 'cw-su-consent'),
		'pinegrap-carrental' => array('cr-bk-consent', 'cr-be-consent', 'cr-contact-consent'),
		'pinegrap-recruitment' => array('rc-app-consent', 'rc-enq-consent'),
		'pinegrap-florist' => array('fl-ord-consent', 'fl-evt-consent', 'fl-sub-consent'),
		'pinegrap-homeservices' => array('hs-bk-consent', 'hs-es-consent'),
		'pinegrap-veterinary' => array('vt-ap-consent', 'vt-pj-consent'),
		'pinegrap-filmstudio' => array('fm-enq-consent', 'fm-hire-consent', 'fm-app-consent'),
		'pinegrap-gallery' => array('gl-enq-consent', 'gl-vw-consent'),
		'pinegrap-brewery' => array('bw-tb-consent'),
		'pinegrap-skiresort' => array('skr-lr-consent', 'skr-ge-consent'),
		'pinegrap-bakery' => array('bky-co-consent', 'bky-cb-consent', 'bky-we-consent'),
		'pinegrap-podcast' => array('pd-se-consent', 'pd-gp-consent'),
		'pinegrap-planetarium' => array('plm-vr-consent'),
		'pinegrap-zoo' => array('zoo-vr-consent'),
		'pinegrap-bikeshop' => array('bikeshop-sr-consent', 'bikeshop-fr-consent'),
	);
	foreach ($consents as $id => $boxes) {
		$tpl = _test_tpl_cafe_load($id);
		pg_assert_true(_test_tpl_cafe_page($tpl, 'privacy') !== null, $id . ': a privacy page');
		foreach ($boxes as $box) {
			$parent = _test_tpl_cafe_parent_of($tpl, $box);
			pg_assert_true($parent !== null, $id . '/' . $box . ': the consent box exists');
			$nodes = array();
			_test_tpl_cafe_nodes($parent, $nodes);
			$linked = false;
			foreach ($nodes as $n) {
				if (isset($n['props']['href']) && $n['props']['href'] === '{{page:privacy}}') $linked = true;
			}
			pg_assert_true($linked, $id . '/' . $box . ': the consent links the privacy page');
		}
	}
}

// The Cafe's threads: widget key => its page, the record view above it,
// its options, Reply and Share, the follow boxes.
function _test_tpl_cafe_threads()
{
	$private = array('order' => 'oldest', 'featured' => 'none', 'layout' => 'flat', 'max_depth' => 1, 'per_page' => 0, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false);
	return array(
		'post_comments' => array('page' => 'blog_post', 'view' => 'blog_post', 'reply' => true, 'watch' => true,
			'options' => array('order' => 'oldest', 'featured' => 'first', 'layout' => 'threaded', 'max_depth' => 2, 'per_page' => 20, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false)),
		'reservation_messages' => array('page' => 'reservation_view', 'view' => 'reservation_detail', 'reply' => false, 'watch' => false, 'options' => $private),
		'quote_messages' => array('page' => 'quote_view', 'view' => 'quote_detail', 'reply' => false, 'watch' => false, 'options' => $private),
		'conversation_replies' => array('page' => 'conversation', 'view' => 'conversation', 'reply' => false, 'watch' => false, 'options' => $private),
	);
}

// No fixed comments block is left; the widget kinds the Cafe ships.
function test_design_template_cafe_comment_widgets()
{
	$tpl = _tpl_threads_tpl('pinegrap-cafe');
	pg_assert_true(version_compare($tpl['version'], '1.2.0', '>='), 'the version moved');
	_tpl_threads_check_no_fixed_block('pinegrap-cafe', array(
		'conversation_replies' => 'comments', 'email_comment' => 'comments', 'email_post_comment' => 'comments', 'post_comments' => 'comments',
		'quote_messages' => 'comments', 'reservation_messages' => 'comments',
	));
	pg_assert_same('google_reviews', pg_sw_widget_kind($tpl['widgets']['google_reviews']['config']), 'and a Google Reviews widget');
	// Each thread keeps its page's comment settings: signed-in writers,
	// published at once, its label and its e-mail.
	$labels = array('blog_post' => lang('Comment'), 'reservation_view' => lang('Message'), 'quote_view' => lang('Message'), 'conversation' => lang('reply'));
	foreach ($labels as $key => $label) {
		$c = _tpl_threads_page($tpl, $key)['comments'];
		pg_assert_same($label, $c['label'], $key . ': its label');
		pg_assert_true($c['login'] && $c['auto_publish'], $key . ': signed in, published at once');
	}
}

function test_design_template_cafe_comment_threads()
{
	foreach (_test_tpl_cafe_threads() as $key => $t) {
		_tpl_threads_check_thread('pinegrap-cafe', $key, $t);
		_tpl_threads_check_draws('pinegrap-cafe', $key, $t);
	}
	// A booking's and a request's messages are as private as the record:
	// the view above them shows it to its guest only.
	$tpl = _tpl_threads_tpl('pinegrap-cafe');
	foreach (array('reservation_detail', 'quote_detail', 'conversation') as $view) {
		pg_assert_same('submitter_only', $tpl['widgets'][$view]['config']['access_control'], $view . ': the guest\'s own');
	}
}

function test_design_template_cafe_comment_email()
{
	_tpl_threads_check_email_card('pinegrap-cafe', 'email_comment', 'email_reply', array('reservation_view', 'quote_view', 'conversation'));
	_tpl_threads_check_email_card('pinegrap-cafe', 'email_post_comment', 'email_comment', array('blog_post'));
}

function test_design_template_cafe_google_reviews()
{
	_tpl_threads_check_google_reviews('pinegrap-cafe', 'google_reviews', 'home', lang('Testimonials'));
	// The sample words stay, before the widget.
	$tpl = _tpl_threads_tpl('pinegrap-cafe');
	$home = json_encode(_tpl_threads_page($tpl, 'home')['tree'], JSON_UNESCAPED_UNICODE);
	$sample = strpos($home, lang('“Friday evenings at Riverside: live music, a cold brew and the sea. Hard to beat.”'));
	$widget = strpos($home, '"templateWidget":"google_reviews"');
	pg_assert_true($sample !== false && $widget !== false && $sample < $widget, 'the sample words stay, the widget after them');
}

// The contact page's Map of places block over the Café Places list, the
// staff form with the coordinates as numbers, the three cafés as samples
// and the block's rules in the User Styles.
function test_design_template_cafe_places_map()
{
	$tpl = _test_tpl_cafe_load('pinegrap-cafe');
	$json = json_encode(_test_tpl_cafe_page($tpl, 'contact')['tree']);
	foreach (array('data-pg-map', 'data-pg-map-search', 'data-pg-map-picture', 'data-pg-map-status', 'data-pg-map-list', 'data-pg-map-sample') as $a) {
		pg_assert_true(strpos($json, '"' . $a . '"') !== false, "the block carries $a");
	}
	pg_assert_true(pg_place_list_tree_holds_block($json, function () { return ''; }), 'places.php finds the block on the page');
	pg_assert_true(strpos($json, '"templateWidget":"cafe_places"') !== false, 'the page places the places list');
	pg_assert_true(strpos($json, '"href":"#getting-here"') !== false, 'the contact box links the section');
	pg_assert_true(_test_tpl_cafe_node_by_id($tpl, 'getting-here') !== null, 'the section is a search section');

	$w = $tpl['widgets']['cafe_places'];
	pg_assert_same('form_list_view', $w['config']['regionType']);
	pg_assert_same('contact', $w['page']);
	pg_assert_same('{{tab:place_entry}}', $w['config']['custom_form_page_id']);
	pg_assert_true(pg_sw_form_widget_public($w['config']), 'the list is public');

	$entry = _test_tpl_cafe_page($tpl, 'place_entry');
	pg_assert_same('private', $entry['folder']);
	pg_assert_same(1, $entry['form']['collection']);
	$form = json_encode($tpl['widgets']['place_form']['tree']);
	foreach (array('name', 'address', 'hours', 'phone', 'latitude', 'longitude', 'getting_here') as $name) {
		pg_assert_true(strpos($form, '{"name":"name","value":"' . $name . '"}') !== false, "the form has $name");
	}
	pg_assert_same(2, substr_count($form, '"kind":"number"'), 'the coordinates are number fields');
	pg_assert_same(3, count($entry['form']['sample_records']), 'the three cafés');
	foreach ($entry['form']['sample_records'] as $r) {
		pg_assert_true(is_numeric($r['latitude']) && abs((float)$r['latitude']) <= 90, $r['name'] . ': latitude');
		pg_assert_true(is_numeric($r['longitude']) && abs((float)$r['longitude']) <= 180, $r['name'] . ': longitude');
	}

	$styles = json_decode($tpl['assets']['css'], true);
	pg_assert_contains('.pg-map-list', $styles[0]['content'], 'the cards\' grid rule');
	pg_assert_contains('.pg-map-picture', $styles[0]['content'], 'the picture rule');
	pg_assert_same(array('forms', 'maps', 'calendars'), $tpl['features']);
}

// The booking page is linked from the footer and the reservation page;
// its sample tables lie within the hours the cafés keep.
function test_design_template_cafe_book_online()
{
	$tpl = _test_tpl_cafe_load('pinegrap-cafe');
	pg_assert_true(strpos(json_encode($tpl['shared']['footer']['tree']), '{{page:book_online}}') !== false, 'the footer links the booking page');
	pg_assert_same(3, count($tpl['booking']['services']));
	foreach ($tpl['booking']['staff']['hours'] as $day => $ranges) {
		foreach ($ranges as $r) {
			pg_assert_true($r[0] >= '07:30' && $r[1] <= '22:00', "day $day: within the Old Town café's hours");
		}
	}
	pg_assert_true(_test_tpl_cafe_node_by_id($tpl, 'book-online') !== null, 'the booking section is a search section');
}

// The pages follow the palette and the look (1.3.1): no button carries a
// pill corner the look cannot change, no status yellow stands in for the
// palette (the "New" badge, the stamp card's free coffee; the diet key's
// tones carry a meaning beside their icons and stay), the home hero's
// second button is never an outline primary, and the sample
// portraits are neutral instead of the old brown.
function test_design_template_cafe_follows_the_theme()
{
	$tpl = _test_tpl_cafe_load('pinegrap-cafe');
	pg_assert_true(version_compare($tpl['version'], '1.3.1', '>='), 'the version moved');
	$nodes = array();
	foreach (array($tpl['pages'], $tpl['widgets'], $tpl['shared']) as $list) {
		foreach ($list as $item) {
			if (isset($item['tree'])) _test_tpl_cafe_nodes($item['tree'], $nodes);
		}
	}
	$pill_buttons = array();
	$warning = array();
	foreach ($nodes as $n) {
		$cls = ' ' . (isset($n['props']['cssClass']) ? $n['props']['cssClass'] : '') . ' ';
		// An e-mail's button keeps its inline look: a mail client reads no theme.
		$inline = false;
		foreach (isset($n['props']['_attrs']) ? $n['props']['_attrs'] : array() as $a) {
			if ($a['name'] === 'style') $inline = true;
		}
		if (!$inline && strpos($cls, ' btn ') !== false && strpos($cls, ' rounded-pill ') !== false) $pill_buttons[] = trim($cls);
		if (preg_match('/ (text-bg-warning|border-warning) /', $cls)) $warning[] = trim($cls);
	}
	pg_assert_same(array(), $pill_buttons, 'no button with rounded-pill: the look gives the corner');
	pg_assert_same(array(), $warning, 'no status yellow in place of the palette');

	// Since 1.4.0 the hero is the Counter Hero on the page background: its
	// Book a Table is the block's outline secondary, never outline primary.
	$home = json_encode(_test_tpl_cafe_page($tpl, 'home')['tree']);
	pg_assert_true(strpos($home, '"btn btn-outline-secondary btn-lg px-4"') !== false, 'the hero\'s Book a Table is the block\'s outline secondary');
	pg_assert_same(0, strpos($home, 'btn-outline-primary btn-lg') !== false ? 1 : 0, 'no outline primary button on the hero');

	$json = json_encode(array($tpl['pages'], $tpl['widgets'], $tpl['shared']));
	pg_assert_same(0, preg_match('/f1e6dc|6f4e37\\\\\/ffffff/', $json), 'no brown sample portrait');
	pg_assert_true(strpos($json, 'f1f5f9\/334155') !== false, 'neutral sample portraits');
}

// A page header sits on the palette's tint: its second button is a solid
// secondary and its breadcrumb link the body's emphasis colour, both
// readable in every palette (link-secondary measured 4.03:1 in cocoa, an
// outline button 4.3:1 in clay-sky and terracotta).
function test_design_template_cafe_page_header_on_the_tint()
{
	$tpl = _test_tpl_cafe_load('pinegrap-cafe');
	foreach (array('corporate', 'careers', 'menu') as $key) {
		$json = json_encode(_test_tpl_cafe_page($tpl, $key)['tree']);
		pg_assert_true(strpos($json, '"link-body-emphasis text-decoration-none"') !== false, $key . ': the breadcrumb link');
		pg_assert_same(0, strpos($json, '"link-secondary text-decoration-none"') !== false ? 1 : 0, $key . ': no secondary breadcrumb link');
	}
	foreach (array('corporate', 'careers') as $key) {
		$page = _test_tpl_cafe_page($tpl, $key);
		$nodes = array();
		_test_tpl_cafe_nodes($page['tree'], $nodes);
		$outline = 0;
		foreach ($nodes as $n) {
			if (isset($n['props']['cssClass']) && $n['props']['cssClass'] === 'py-4 py-lg-5 border-bottom bg-primary-subtle') {
				$inside = array();
				_test_tpl_cafe_nodes($n, $inside);
				foreach ($inside as $m) {
					if (isset($m['props']['cssClass']) && strpos(' ' . $m['props']['cssClass'] . ' ', ' btn-outline-primary ') !== false) $outline++;
				}
			}
		}
		pg_assert_same(0, $outline, $key . ': no outline button on the header\'s tint');
	}
}

// 1.4.0 (cafe-2): the home opens on the Cafe family's Counter Hero and
// places its Brew Guide, both with the block's structure and rules; the
// home and the signature pages move (each interaction kept as written by
// pg_fx_normalize()); every pg-cafe- class's rule ships in the User Styles;
// the board is dark by the palette, the body scales are named, and the
// links and widgets the pages carried stay.
function test_design_template_cafe_pages_on_the_cafe_blocks()
{
	$tpl = _test_tpl_cafe_load('pinegrap-cafe');
	pg_assert_true(version_compare($tpl['version'], '1.4.0', '>='), 'the version moved');
	$styles = json_decode($tpl['assets']['css'], true);
	$css = $styles[0]['content'];
	$labels_on = array(
		'home'      => array('Cafe Hero', 'Cafe (Brew Guide)', 'Favourites', 'Our Cafés', 'Coffee Club', 'Corporate Catering', 'Coming Events', 'Testimonials', 'From the Blog'),
		'menu'      => array('Diet Key', 'This Season\'s Coffee', 'Before You Order'),
		'locations' => array('Opening Hours'),
		'corporate' => array('Catering Packages', 'Request a Quote'),
		'events'    => array('Coming Events', 'Private Events'),
	);
	foreach ($labels_on as $key => $want) {
		$page = _test_tpl_cafe_page($tpl, $key);
		pg_assert_true($page !== null, "$key is a page");
		$nodes = array();
		_test_tpl_cafe_nodes($page['tree'], $nodes);
		$labels = array();
		$h1 = $effects = 0;
		$classes = '';
		foreach ($nodes as $n) {
			$classes .= ' ' . (isset($n['props']['cssClass']) ? $n['props']['cssClass'] : '');
			if (isset($n['props']['_label'])) $labels[] = $n['props']['_label'];
			if ((isset($n['props']['tag']) ? $n['props']['tag'] : '') === 'h1' || (isset($n['props']['contentType'], $n['props']['tag']) && $n['props']['tag'] === 'h1')) $h1++;
			if (!isset($n['props']['_fx'])) continue;
			$effects++;
			$kept = pg_fx_normalize($n['props']['_fx']);
			foreach ($n['props']['_fx'] as $field => $value) {
				pg_assert_true(is_array($kept) && isset($kept[$field]) && $kept[$field] === $value, "$key: $field is kept as written");
			}
		}
		pg_assert_same(1, $h1, "$key: one h1");
		pg_assert_true($effects > 0, "$key: the page moves");
		foreach ($want as $label) pg_assert_true(in_array(lang($label), $labels, true), "$key: places $label");
		preg_match_all('/(?<![\w-])pg-cafe-[a-z0-9-]+(?![\w-])/', $classes, $m);
		foreach (array_unique($m[0]) as $c) pg_assert_contains('.' . $c, $css, "$key: the rule of $c ships");
	}

	$home = _test_tpl_cafe_page($tpl, 'home');
	$json = json_encode($home['tree'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	// The hero's two ways in, and the brew guide's way to the menu.
	pg_assert_true(strpos($json, '"text":"' . lang('See the Menu') . '","href":"{{page:menu}}"') !== false, 'the hero opens the menu');
	pg_assert_true(strpos($json, '"text":"' . lang('Book a Table') . '","href":"{{page:reservation}}"') !== false, 'the hero opens the reservation form');
	pg_assert_true(strpos($json, '"text":"' . lang('See the coffee menu') . '","href":"{{page:menu}}"') !== false, 'the brew guide opens the menu');
	// The widgets the home placed stay.
	foreach (array('home_favourites', 'home_events', 'home_posts', 'google_reviews') as $w) {
		pg_assert_true(strpos($json, '"templateWidget":"' . $w . '"') !== false, "the home places $w");
	}

	$nodes = array();
	_test_tpl_cafe_nodes($home['tree'], $nodes);
	$board = null;
	$scales = array();
	$dots = $on = 0;
	foreach ($nodes as $n) {
		$cls = ' ' . (isset($n['props']['cssClass']) ? $n['props']['cssClass'] : '') . ' ';
		if (strpos($cls, ' pg-cafe-board ') !== false) $board = $n;
		if (strpos($cls, ' pg-cafe-body ') !== false) $scales[] = _test_tpl_cafe_attr($n, 'aria-label');
		if (strpos($cls, ' pg-cafe-dot ') !== false) $dots++;
		if (strpos($cls, ' pg-cafe-on ') !== false) $on++;
	}
	pg_assert_true($board !== null, 'today\'s board is on the hero');
	pg_assert_same('dark', _test_tpl_cafe_attr($board, 'data-bs-theme'), 'the board takes the palette\'s dark colours');
	pg_assert_contains('bg-body text-body', $board['props']['cssClass'], 'no fixed black on the board');
	pg_assert_same(array(lang('Body: 5 of 5'), lang('Body: 2 of 5'), lang('Body: 3 of 5'), lang('Body: 4 of 5')), $scales, 'four named body scales');
	pg_assert_same(20, $dots, 'five dots a method');
	pg_assert_same(14, $on, 'the filled dots');
	// The hero's h1 comes before the board's h2.
	$h1 = strpos($json, '"tag":"h1"');
	$h2 = strpos($json, '"text":"' . lang('Today at the counter') . '"');
	pg_assert_true($h1 !== false && $h2 !== false && $h1 < $h2, 'the h1 before the board\'s heading');
}

// The calendar: a page of the month with the calendar widget (every
// calendar of the site), its event page out of the sitemap, links from the
// events page and the footer, and sample events Publish makes in a calendar
// of their own.
function test_design_template_cafe_calendar()
{
	$tpl = _test_tpl_cafe_load('pinegrap-cafe');
	pg_assert_true(version_compare($tpl['version'], '1.5.0', '>='), 'the version moved');

	$cal = $tpl['widgets']['calendar'];
	pg_assert_same('calendar', $cal['page']);
	pg_assert_same('calendar_view', $cal['config']['regionType']);
	pg_assert_false(isset($cal['config']['calendar_ids']), 'every calendar of the site');
	pg_assert_same('{{tab:calendar_event}}', $cal['config']['event_page_id']);
	pg_assert_same('calendar_event_view', $tpl['widgets']['calendar_event']['config']['regionType']);

	pg_assert_contains('"templateWidget":"calendar"', json_encode(_test_tpl_cafe_page($tpl, 'calendar')['tree']), 'the page places the month');
	$event = _test_tpl_cafe_page($tpl, 'calendar_event');
	pg_assert_contains('"templateWidget":"calendar_event"', json_encode($event['tree']), 'the event page places the event');
	pg_assert_false($event['sitemap'], 'the event page stays out of the sitemap');

	pg_assert_contains('"href":"{{page:calendar}}"', json_encode(_test_tpl_cafe_page($tpl, 'events')['tree']), 'the events page links the month');
	pg_assert_contains('"href":"{{page:calendar}}"', json_encode($tpl['shared']['footer']['tree']), 'the footer links the month');

	$events = pg_design_template_events($tpl);
	pg_assert_same(lang('Café Events'), $events['calendar']);
	pg_assert_same(4, count($events['items']));
}
