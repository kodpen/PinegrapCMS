<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the assembled Law Firm design template
 * (includes/design_templates/pinegrap-law.php): it is offered as a
 * template without a catalog, carries every part's pages in order and each
 * widget once, every placed widget, shared part and page placeholder names
 * something the template defines, the contact page's parts are search
 * sections, the offices' map reads the Offices collection, the plw-
 * classes equal their rules, the comment threads run on
 * the Comments widget with the reply e-mail's card, and the home page's
 * Google Reviews come after the sample words.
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

function _test_law_tpl()
{
	static $tpl = null;
	if ($tpl === null) $tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-law.php');
	return $tpl;
}

// Every node of a tree, depth first.
function _test_law_tpl_nodes($node, &$out)
{
	if (!is_array($node)) return;
	if (isset($node['props'])) $out[] = $node;
	if (!empty($node['children']) && is_array($node['children'])) {
		foreach ($node['children'] as $child) _test_law_tpl_nodes($child, $out);
	}
}

function test_law_template_offered()
{
	$all = pg_design_templates();
	pg_assert_true(isset($all['pinegrap-law']), 'the template is offered');
	pg_assert_true(!isset($all['parts']) && !isset($all['consultation']), 'the parts folder is not read as a template');
	$tpl = _test_law_tpl();
	pg_assert_true(version_compare($tpl['version'], '1.0.0', '>='), 'a version');
	pg_assert_same('bootstrap5', $tpl['framework']);
	pg_assert_same('bi-bank', $tpl['icon']);
	pg_assert_same(68, $tpl['order']);
	pg_assert_true(!isset($tpl['requires']), 'the template opens without the shop');
	pg_assert_true(!isset($tpl['catalog']), 'no catalog: the firm sells nothing online');
	pg_assert_same(5, count($tpl['highlights']));
	pg_assert_same(array('forms', 'maps'), $tpl['features'], 'Publish switches on the forms and the map');
	pg_assert_same(array(), pg_design_template_features_unknown($tpl), 'every feature name is known');
	pg_assert_same(array('root', 'public', 'registration', 'private'), array_keys($tpl['folders']));
	pg_assert_same('midnight', $tpl['palette'], 'the palette the e-mails\' navy is made for');
	pg_assert_true(!empty($tpl['contact_groups']['newsletter']['subscription']), 'the newsletter contact group');
}

// The first consultation booked online is the one every page offers: thirty
// minutes, free of charge.
function test_law_online_booking_keeps_the_free_first_consultation()
{
	$services = array();
	foreach (pg_design_template_booking(_test_law_tpl())['services'] as $service) $services[$service['name']] = $service;
	$first = lang('First consultation');
	pg_assert_true(isset($services[$first]), 'the first consultation goes by the name the pages use');
	pg_assert_same(30, $services[$first]['minutes'], 'thirty minutes, as on the home and fees pages');
	pg_assert_same(0, $services[$first]['price'], 'free, as on the home and fees pages');
}

function test_law_template_pages_and_widgets()
{
	$tpl = _test_law_tpl();
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-law';
	include $dir . '/parts.php';
	include $dir . '/mail.php';
	$parts = array(
		array('pages' => include $dir . '/pages_public.php', 'widgets' => array()),
		include $dir . '/consultation.php',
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
	pg_assert_same(array('account_bar', 'notice', 'header', 'footer', 'staff_bar', 'consult_band', 'email_header', 'email_footer'), array_keys($tpl['shared']));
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
		_test_law_tpl_nodes($tree, $nodes);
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

function test_law_template_search_and_look()
{
	$tpl = _test_law_tpl();
	foreach ($tpl['pages'] as $p) {
		$nodes = array();
		_test_law_tpl_nodes($p['tree'], $nodes);
		$ids = array();
		foreach ($nodes as $n) if (!empty($n['props']['searchSection'])) $ids[] = $n['props']['id'];
		pg_assert_same(count($ids), count(array_unique($ids)), $p['key'] . ': unique search anchors');
		if ($p['key'] === 'contact') {
			pg_assert_true(in_array('contact-details', $ids, true) && in_array('inbox-note', $ids, true), 'contact search sections');
			pg_assert_true(in_array('getting-here', $ids, true), 'the map section is the anchor "How to get here" links');
		}
	}

	$styles = json_decode($tpl['assets']['css'], true);
	$css = $styles[0]['content'];
	preg_match_all('/\.(plw-[a-z0-9-]+)/', $css, $m);
	$ruled = array_values(array_unique($m[1]));
	$classes = '';
	foreach (array($tpl['pages'], $tpl['widgets'], $tpl['shared']) as $set) {
		foreach ($set as $item) {
			$nodes = array();
			_test_law_tpl_nodes($item['tree'], $nodes);
			foreach ($nodes as $n) if (isset($n['props']['cssClass']) && is_string($n['props']['cssClass'])) $classes .= ' ' . $n['props']['cssClass'];
		}
	}
	preg_match_all('/\bplw-[a-z0-9-]+/', $classes, $m);
	$used = array_values(array_unique($m[0]));
	sort($ruled);
	sort($used);
	pg_assert_same($ruled, $used, 'plw- classes and rules match');
	pg_assert_same(2, count(json_decode($tpl['assets']['fonts'], true)), 'two fonts');
}

function _test_law_threads()
{
	return array(
		'post_comments' => array('page' => 'blog_post', 'view' => 'blog_post', 'reply' => true, 'watch' => true,
			'options' => array('order' => 'oldest', 'featured' => 'first', 'layout' => 'threaded', 'max_depth' => 2, 'per_page' => 20, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false)),
		'consultation_messages' => array('page' => 'consultation_view', 'view' => 'consultation_detail', 'reply' => false, 'watch' => false,
			'options' => array('order' => 'oldest', 'featured' => 'none', 'layout' => 'flat', 'max_depth' => 1, 'per_page' => 0, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false)),
		'conversation_replies' => array('page' => 'conversation', 'view' => 'conversation', 'reply' => false, 'watch' => false,
			'options' => array('order' => 'oldest', 'featured' => 'none', 'layout' => 'flat', 'max_depth' => 1, 'per_page' => 0, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false)),
	);
}

// No fixed comments block; each thread keeps its page's settings, is drawn
// for a member, a visitor and the staff, and a consultation's messages are
// as private as the consultation.
function test_law_comment_threads()
{
	$tpl = _tpl_threads_tpl('pinegrap-law');
	_tpl_threads_check_no_fixed_block('pinegrap-law', array(
		'consultation_messages' => 'comments', 'conversation_replies' => 'comments', 'email_comment' => 'comments', 'email_post_comment' => 'comments', 'post_comments' => 'comments',
	));
	$labels = array('blog_post' => lang('Comment'), 'consultation_view' => lang('Message'), 'conversation' => lang('reply'));
	foreach ($labels as $key => $label) {
		$c = _tpl_threads_page($tpl, $key)['comments'];
		pg_assert_same($label, $c['label'], $key . ': its label');
		pg_assert_true($c['login'] && $c['auto_publish'], $key . ': signed in, published at once');
	}
	foreach (_test_law_threads() as $key => $t) {
		_tpl_threads_check_thread('pinegrap-law', $key, $t);
		_tpl_threads_check_draws('pinegrap-law', $key, $t);
	}
	foreach (array('consultation_detail', 'conversation') as $view) {
		pg_assert_same('submitter_only', $tpl['widgets'][$view]['config']['access_control'], $view . ': the client\'s own');
	}
	_tpl_threads_check_email_card('pinegrap-law', 'email_comment', 'email_reply', array('consultation_view', 'conversation'));
	_tpl_threads_check_email_card('pinegrap-law', 'email_post_comment', 'email_comment', array('blog_post'));
}

function test_law_google_reviews()
{
	_tpl_threads_check_google_reviews('pinegrap-law', 'google_reviews', 'home', lang('Testimonials'));
	$tpl = _tpl_threads_tpl('pinegrap-law');
	$home = json_encode(_tpl_threads_page($tpl, 'home')['tree'], JSON_UNESCAPED_UNICODE);
	$sample = strpos($home, lang('“They explained the shareholder agreement line by line and the fee never changed from the first quote.”'));
	$widget = strpos($home, '"templateWidget":"google_reviews"');
	pg_assert_true($sample !== false && $widget !== false && $sample < $widget, 'the sample words stay, the widget after them');
}

// The contact page's Map of places block over the Offices list, the form
// that fills it with number coordinates, and the block's rules in the look.
function test_law_template_offices_map()
{
	$tpl = _test_law_tpl();
	$pages = array();
	foreach ($tpl['pages'] as $p) $pages[$p['key']] = $p;
	$json = json_encode($pages['contact']['tree']);
	foreach (array('data-pg-map', 'data-pg-map-search', 'data-pg-map-picture', 'data-pg-map-status', 'data-pg-map-list', 'data-pg-map-sample') as $a) {
		pg_assert_true(strpos($json, '"' . $a . '"') !== false, "the block carries $a");
	}
	pg_assert_true(pg_place_list_tree_holds_block($json, function () { return ''; }), 'places.php finds the block on the page');
	pg_assert_true(strpos($json, '"templateWidget":"firm_offices"') !== false, 'the page places the offices list');

	$w = $tpl['widgets']['firm_offices'];
	pg_assert_same('form_list_view', $w['config']['regionType']);
	pg_assert_same('contact', $w['page']);
	pg_assert_same('{{tab:place_entry}}', $w['config']['custom_form_page_id']);
	pg_assert_true(pg_sw_form_widget_public($w['config']), 'the list is public');

	$entry = $pages['place_entry'];
	pg_assert_same('private', $entry['folder'], 'the form is the staff\'s');
	pg_assert_same(1, $entry['form']['collection']);
	$form = json_encode($tpl['widgets']['place_form']['tree']);
	foreach (array('name', 'address', 'hours', 'phone', 'latitude', 'longitude', 'getting_here') as $name) {
		pg_assert_true(strpos($form, '{"name":"name","value":"' . $name . '"}') !== false, "the form has $name");
	}
	pg_assert_same(2, substr_count($form, '"kind":"number"'), 'the coordinates are number fields');
	$sample = $entry['form']['sample_records'][0];
	pg_assert_true(is_numeric($sample['latitude']) && is_numeric($sample['longitude']), 'the sample office has coordinates');

	pg_assert_contains('{{page:contact}}#getting-here', json_encode($tpl['shared']['footer']['tree']), 'the footer links the map');
	pg_assert_contains('{{page:place_entry}}', json_encode($tpl['shared']['staff_bar']['tree']), 'the staff bar links the form');

	$styles = json_decode($tpl['assets']['css'], true);
	pg_assert_contains('.pg-map-list', $styles[0]['content'], 'the cards\' grid rule');
	pg_assert_contains('.pg-map-picture', $styles[0]['content'], 'the picture rule');
}

// The pages follow the palette and the look: the look gives a button its
// corner, a note sits on the body's own grey, the page header's breadcrumb
// link is the body's emphasis colour and the sample portraits are neutral,
// not the midnight palette's indigo.
function test_law_template_follows_the_theme()
{
	$tpl = _test_law_tpl();
	pg_assert_true(version_compare($tpl['version'], '1.2.1', '>='), 'the version moved');
	$nodes = array();
	foreach (array($tpl['pages'], $tpl['widgets'], $tpl['shared']) as $list) {
		foreach ($list as $item) {
			if (isset($item['tree'])) _test_law_tpl_nodes($item['tree'], $nodes);
		}
	}
	$pill_buttons = array();
	$fixed = array();
	foreach ($nodes as $n) {
		$cls = ' ' . (isset($n['props']['cssClass']) ? $n['props']['cssClass'] : '') . ' ';
		// An e-mail's button keeps its inline look: a mail client reads no theme.
		$inline = false;
		foreach (isset($n['props']['_attrs']) ? $n['props']['_attrs'] : array() as $a) {
			if ($a['name'] === 'style') $inline = true;
		}
		if (!$inline && strpos($cls, ' btn ') !== false && strpos($cls, ' rounded-pill ') !== false) $pill_buttons[] = trim($cls);
		if (strpos($cls, ' alert-light ') !== false) $fixed[] = trim($cls);
	}
	pg_assert_same(array(), $pill_buttons, 'no button with rounded-pill: the look gives the corner');
	pg_assert_same(array(), $fixed, 'no fixed light note');

	$json = json_encode(array($tpl['pages'], $tpl['widgets'], $tpl['shared']));
	pg_assert_same(0, preg_match('/e0e7ff\\\\\/1e3a8a/', $json), 'no indigo sample portrait');
	pg_assert_true(strpos($json, 'f1f5f9\/334155') !== false, 'neutral sample portraits');
	pg_assert_true(strpos($json, '"link-body-emphasis text-decoration-none"') !== false, 'the breadcrumb link');
	pg_assert_same(0, strpos($json, '"link-secondary text-decoration-none"') !== false ? 1 : 0, 'no secondary breadcrumb link');
}

// The value of a node's attribute, or null.
function _test_law_tpl_attr($node, $name)
{
	foreach (isset($node['props']['_attrs']) ? $node['props']['_attrs'] : array() as $a) {
		if ($a['name'] === $name) return $a['value'];
	}
	return null;
}

// 1.3.0 (law-2): the home and the signature pages are built on the Law Firm
// block family with the blocks' structure and rules; each of them moves,
// quietly (fades only, each interaction kept as written by
// pg_fx_normalize()); every pg-law- class's rule ships in the User Styles;
// the links, widgets and the consultation form the pages carried stay.
function test_law_pages_on_the_law_blocks()
{
	$tpl = _test_law_tpl();
	pg_assert_true(version_compare($tpl['version'], '1.3.0', '>='), 'the version moved');
	$styles = json_decode($tpl['assets']['css'], true);
	$css = $styles[0]['content'];
	$pages = array();
	foreach ($tpl['pages'] as $p) $pages[$p['key']] = $p;

	$hero = lang('Law Firm Hero');
	$ledger = lang('Law Firm (Case Results)');
	$conflict = lang('Law Firm (Conflict Check)');
	$labels_on = array(
		'home'         => array($hero, lang('Practice Areas'), $conflict, lang('Our Lawyers'), lang('Testimonials'), $ledger, lang('Insights')),
		'practice'     => array(lang('Practice Areas'), lang('How It Works')),
		'lawyers'      => array(lang('Lawyers')),
		'results'      => array($ledger, lang('Figures')),
		'fees'         => array(lang('Fee Models'), lang('What Is Included')),
		'about'        => array(lang('Our Story'), lang('Our Values')),
		'careers'      => array(lang('Open Positions')),
		'consultation' => array($conflict),
	);
	foreach (array('corporate', 'employment', 'realestate', 'family', 'disputes', 'ip') as $area) {
		$labels_on['area_' . $area] = array(lang('What We Cover'), lang('Our Lawyers'));
	}
	foreach (array('corporate', 'employment', 'realestate', 'disputes') as $area) $labels_on['area_' . $area][] = $ledger;

	foreach ($labels_on as $key => $want) {
		pg_assert_true(isset($pages[$key]), "$key is a page");
		$nodes = array();
		_test_law_tpl_nodes($pages[$key]['tree'], $nodes);
		$labels = array();
		$h1 = $effects = 0;
		$classes = '';
		foreach ($nodes as $n) {
			$classes .= ' ' . (isset($n['props']['cssClass']) ? $n['props']['cssClass'] : '');
			if (isset($n['props']['_label'])) $labels[] = $n['props']['_label'];
			if ((isset($n['props']['tag']) ? $n['props']['tag'] : '') === 'h1') $h1++;
			if (!isset($n['props']['_fx'])) continue;
			$effects++;
			pg_assert_same('fade', $n['props']['_fx']['effect'], "$key: a firm's page only fades");
			$kept = pg_fx_normalize($n['props']['_fx']);
			foreach ($n['props']['_fx'] as $field => $value) {
				pg_assert_true(is_array($kept) && isset($kept[$field]) && $kept[$field] === $value, "$key: $field is kept as written");
			}
		}
		pg_assert_same(1, $h1, "$key: one h1");
		pg_assert_true($effects > 0, "$key: the page moves");
		foreach ($want as $label) pg_assert_true(in_array($label, $labels, true), "$key: places $label");
		preg_match_all('/(?<![\w-])pg-law-[a-z0-9-]+(?![\w-])/', $classes, $m);
		foreach (array_unique($m[0]) as $c) pg_assert_contains('.' . $c, $css, "$key: the rule of $c ships");
	}
	// The family-only areas have no results and no empty ledger.
	foreach (array('family', 'ip') as $area) {
		pg_assert_same(false, strpos(json_encode($pages['area_' . $area]['tree']), 'pg-law-ledger'), "area $area: no empty ledger");
	}

	$home = json_encode($pages['home']['tree'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	pg_assert_true(strpos($home, '"text":"' . lang('Book a Consultation') . '","href":"{{page:consultation}}"') !== false, 'the hero books a consultation');
	pg_assert_true(strpos($home, '"text":"' . lang('Practice Areas') . '","href":"{{page:practice}}"') !== false, 'the hero opens the practice areas');
	pg_assert_true(strpos($home, '"text":"' . lang('All results') . '","href":"{{page:results}}"') !== false, 'the ledger opens the results');
	pg_assert_true(strpos($home, '"href":"tel:+905550000000"') !== false, 'the urgent line calls the firm');
	foreach (array('home_posts', 'google_reviews') as $w) {
		pg_assert_true(strpos($home, '"templateWidget":"' . $w . '"') !== false, "the home places $w");
	}
	$h1 = strpos($home, '"tag":"h1"');
	$h2 = strpos($home, '"text":"' . lang('Your first consultation') . '"');
	pg_assert_true($h1 !== false && $h2 !== false && $h1 < $h2, 'the h1 before the brief\'s heading');

	// The ledger: a row a matter with its area, outcome and length, the note
	// under it read as a note.
	$nodes = array();
	_test_law_tpl_nodes($pages['results']['tree'], $nodes);
	$rows = $areas = $outcomes = 0;
	$note = false;
	foreach ($nodes as $n) {
		$cls = ' ' . (isset($n['props']['cssClass']) ? $n['props']['cssClass'] : '') . ' ';
		if (strpos($cls, ' pg-law-ledger ') !== false) $rows = count($n['children']);
		if (strpos($cls, ' pg-law-area ') !== false) $areas++;
		if (strpos($cls, ' pg-law-outcome ') !== false) $outcomes++;
		if (_test_law_tpl_attr($n, 'role') === 'note') $note = true;
		if (!empty($n['props']['searchSection']) && $n['props']['id'] === 'results') {
			pg_assert_same($ledger, $n['props']['_label'], 'the ledger is the results\' search section');
		}
	}
	pg_assert_same(4, $rows, 'every result in the ledger');
	pg_assert_same(4, $areas, 'each with its area');
	pg_assert_same(4, $outcomes, 'each with its outcome');
	pg_assert_true($note, 'the note that results promise nothing');

	// The consultation page: the form first, then the check without a
	// button back to the same page.
	$consult = json_encode($pages['consultation']['tree'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	$form = strpos($consult, '"templateWidget":"consultation_form"');
	$check = strpos($consult, 'pg-law-checks');
	pg_assert_true($form !== false && $check !== false && $form < $check, 'the form, then the conflict check');
	pg_assert_same(false, strpos(substr($consult, $check), '{{page:consultation}}'), 'no link back to the form\'s own page');
}
