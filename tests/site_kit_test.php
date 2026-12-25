<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the site kit (includes/fn/site_kit.php): the parts and what they
 * need, and the kit compared with hello-pinegrap's own pages: the same
 * keys, folders, settings, forms, comments and e-mail pages, every widget a
 * page places carried, no link to a page outside the kit, and the plain
 * widgets left to the editor's starters.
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

function _site_kit_hello()
{
	return _tpl_threads_tpl(pg_site_kit_source_id());
}

function _site_kit_pages_by_key($tpl)
{
	$out = array();
	foreach ($tpl['pages'] as $p) $out[$p['key']] = $p;
	return $out;
}

// Every page link and settings link of a tree or config, as page keys.
function _site_kit_links($value, &$keys)
{
	if (is_string($value)) {
		if (preg_match_all('/\{\{(?:page|tab):([a-z0-9_-]+)\}\}/', $value, $m)) {
			foreach ($m[1] as $k) $keys[$k] = true;
		}
		return;
	}
	if (is_array($value)) {
		foreach ($value as $v) _site_kit_links($v, $keys);
	}
}

// A part brings the parts it needs; an unknown one is dropped.
function test_site_kit_resolve_parts()
{
	pg_assert_same(array('account', 'staff', 'comment', 'blog'), pg_site_kit_resolve_parts(array('blog')));
	pg_assert_same(array('account', 'inbox'), pg_site_kit_resolve_parts(array('inbox', 'nope')));
	pg_assert_same(array('search', 'error'), pg_site_kit_resolve_parts(array('error', 'search')));
	pg_assert_same(array(), pg_site_kit_resolve_parts(array()));
	$keys = pg_site_kit_page_keys(array('inbox', 'blog'));
	pg_assert_same(count($keys), count(array_unique($keys)), 'a page shared by two parts comes once');
	pg_assert_true(in_array('email_reply', $keys, true) && in_array('login', $keys, true), 'with the account the parts need');
}

// Every kit page is one of hello's, with the same settings; its form has no
// sample records; every page of the parts is made.
function test_site_kit_pages_match_hello()
{
	$hello = _site_kit_hello();
	$by_key = _site_kit_pages_by_key($hello);
	$all = array_keys(pg_site_kit_parts());
	$kit = pg_site_kit_template($hello, $all);
	pg_assert_same($all, $kit['kit_parts']);
	$made = _site_kit_pages_by_key($kit);
	foreach (pg_site_kit_page_keys($all) as $key) {
		pg_assert_true(isset($by_key[$key]), $key . ' is a hello page');
		pg_assert_true(isset($made[$key]), $key . ' is made');
	}
	pg_assert_same(count(pg_site_kit_page_keys($all)), count($kit['pages']), 'each page once');
	foreach ($made as $key => $p) {
		$h = $by_key[$key];
		// The search page is no support centre here: a name of its own.
		$own = ($key === 'search') ? array('name' => lang('search'), 'title' => pg_site_kit_search_title()) : array();
		$h = array_merge($h, $own);
		foreach (array('name', 'folder', 'title', 'requires', 'search', 'sitemap', 'noindex', 'comments') as $field) {
			pg_assert_same(isset($h[$field]) ? $h[$field] : null, isset($p[$field]) ? $p[$field] : null, $key . ': ' . $field);
		}
		pg_assert_true(isset($hello['folders'][$p['folder']]) && isset($kit['folders'][$p['folder']]), $key . ': its folder is made');
		if (isset($h['form'])) {
			$form = $h['form'];
			unset($form['sample_records']);
			pg_assert_same($form, $p['form'], $key . ': its form settings');
		}
	}
	pg_assert_true(!isset($made['blog_new']['form']['sample_records']), 'the blog starts without sample posts');
	pg_assert_same('registration', $made['inbox']['folder']);
	pg_assert_same('private', $made['staff']['folder']);
	pg_assert_same('ecommerce', $made['cart']['requires']);
	pg_assert_same('site', $kit['folders']['root']['name']);
	foreach (array('public', 'registration', 'private') as $f) {
		pg_assert_same($hello['folders'][$f]['access'], $kit['folders'][$f]['access'], $f . ' keeps its access');
	}
}

// Page trees: the content in a main element, no header, footer or bar of
// hello's; e-mail pages keep their frame and its shared header and footer.
function test_site_kit_page_trees()
{
	$kit = pg_site_kit_template(_site_kit_hello(), array_keys(pg_site_kit_parts()));
	$made = _site_kit_pages_by_key($kit);
	foreach ($made as $key => $p) {
		$enc = json_encode($p['tree']);
		if (in_array($key, pg_site_kit_email_pages(), true)) {
			pg_assert_true(strpos($enc, '"templateShared":"email_header"') !== false, $key . ': the mail frame');
			continue;
		}
		pg_assert_same(1, count($p['tree']['children']), $key . ': one main');
		pg_assert_same('main', $p['tree']['children'][0]['props']['tag'], $key . ': main');
		pg_assert_true(strpos($enc, 'templateShared') === false, $key . ': no shared part of hello');
	}
	pg_assert_same(array('email_header', 'email_footer'), array_keys($kit['shared']));
	$search = json_encode($made['search']['tree']);
	pg_assert_true(strpos($search, '"templateWidget":"site_search"') !== false, 'the search page keeps its widget');
	pg_assert_true(strpos($search, 'accordion') === false, 'without hello\'s questions');
	pg_assert_true(preg_match('/"text":"' . pg_site_kit_search_title() . '"[^{}]*"tag":"h1"|"tag":"h1"[^{}]*"text":"' . pg_site_kit_search_title() . '"/', $search) === 1, 'the search page\'s heading says Search');
	pg_assert_true(strpos($search, lang('Support Center')) === false, 'and nothing on it says Support Center');
	$bands = $made['search']['tree']['children'][0]['children'];
	pg_assert_same('site_search', isset($bands[1]['props']['templateWidget']) ? $bands[1]['props']['templateWidget'] : '', 'its starter brings a container, so it has no second one around it');
	$bands = $made['contact']['tree']['children'][0]['children'];
	pg_assert_same('section', isset($bands[1]['props']['tag']) ? $bands[1]['props']['tag'] : '', 'the contact form, which brings none, stands in a section');
	$contact = json_encode($made['contact']['tree']);
	pg_assert_true(strpos($contact, '"templateWidget":"contact_form"') !== false, 'the contact page keeps its form');
	pg_assert_true(strpos($contact, 'mailto:') === false, 'without hello\'s sample address');
}

// Widgets: every one a kit page places is carried with hello's settings; a
// plain one opens with the editor's starter, which the editor has; the
// header's are listed.
function test_site_kit_widgets()
{
	$hello = _site_kit_hello();
	$kit = pg_site_kit_template($hello, array_keys(pg_site_kit_parts()));
	$placed = array();
	foreach ($kit['pages'] as $p) _pg_site_kit_widget_refs($p['tree'], $placed);
	foreach (array_unique($placed) as $wkey) {
		pg_assert_true(isset($kit['widgets'][$wkey]), $wkey . ' is carried');
	}
	pg_assert_same(array('login_region', 'cart_link'), $kit['header_widgets']);
	$js = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$own = pg_site_kit_own_tree_kinds();
	foreach ($kit['widgets'] as $wkey => $w) {
		pg_assert_same($hello['widgets'][$wkey]['config'], $w['config'], $wkey . ': hello\'s settings');
		$kind = pg_sw_widget_kind($w['config']);
		if ($w['tree'] === 'starter') {
			pg_assert_true(strpos($js, "case '" . $kind . "':") !== false, $wkey . ': the editor has a starter for ' . $kind);
		} else {
			pg_assert_true(in_array($kind, $own, true) || in_array($w['page'], pg_site_kit_email_pages(), true), $wkey . ': keeps its own tree');
		}
	}
	pg_assert_same('starter', $kit['widgets']['site_search']['tree'], 'the search results take the theme\'s look');
	pg_assert_true(is_array($kit['widgets']['blog_form']['tree']), 'a form keeps its fields');
	pg_assert_true(is_array($kit['widgets']['account_email_reset']['tree']), 'the reset e-mail keeps its open body');
}

// A kit of a few parts links no page it does not make, in trees, forms or
// widget settings; the account's links to them go.
function test_site_kit_links_stay_inside()
{
	$hello = _site_kit_hello();
	foreach (array(array('account'), array('search', 'error'), array('inbox'), array('blog'), array('shop')) as $parts) {
		$kit = pg_site_kit_template($hello, $parts);
		$keys = array_flip(pg_site_kit_page_keys($parts));
		$links = array();
		_site_kit_links($kit['pages'], $links);
		_site_kit_links($kit['widgets'], $links);
		foreach (array_keys($links) as $k) {
			pg_assert_true(isset($keys[$k]), implode('+', $parts) . ': links ' . $k . ' it makes');
		}
	}
	$account = pg_site_kit_template($hello, array('account'));
	pg_assert_same('', $account['widgets']['my_account']['config']['staff_page_id'], 'no staff page, no staff link');
	pg_assert_same(array('login_region'), $account['header_widgets'], 'no cart link without the shop');
	pg_assert_true(strpos(json_encode($account['widgets']['login_region']['tree']), '{{page:inbox}}') === false, 'the menu drops the inbox');
	pg_assert_same(array(), pg_site_kit_template($hello, array('search'))['shared'], 'no e-mail page, no e-mail frame');
}

// The h1 texts of a tree, in order.
function _site_kit_h1s($node)
{
	$out = array();
	foreach (_tpl_threads_nodes($node) as $n) {
		if (isset($n['props']['tag']) && $n['props']['tag'] === 'h1') $out[] = isset($n['props']['text']) ? $n['props']['text'] : '';
	}
	return $out;
}

// The h1 count of the editor's starter of a widget kind, read from the
// text of its case.
function _site_kit_starter_h1s($js, $kind)
{
	$at = strpos($js, "case '" . $kind . "':", strpos($js, 'function _buildStarterTree('));
	$body = substr($js, $at, 60000);
	if (preg_match('/\n            case \'[a-z_]+\': \{/', $body, $m, PREG_OFFSET_CAPTURE, 10)) $body = substr($body, 0, $m[0][1]);
	return preg_match_all("/tag: 'h1'/", $body);
}

// Cart, checkout, order, profile, e-mail preferences and address book hold
// a widget whose starter prints no h1: the kit gives each a page header
// with its title. A page with a heading, its own or its widget's, gets no
// second one.
function test_site_kit_every_page_has_one_h1()
{
	$kit = pg_site_kit_template(_site_kit_hello(), array_keys(pg_site_kit_parts()));
	$js = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$headed = array('cart', 'checkout', 'order', 'profile', 'email_preferences', 'address_book');
	foreach ($kit['pages'] as $p) {
		if (in_array($p['key'], pg_site_kit_email_pages(), true)) continue;
		$own = _site_kit_h1s($p['tree']);
		$refs = array();
		_pg_site_kit_widget_refs($p['tree'], $refs);
		$widget = 0;
		foreach ($refs as $ref) {
			$w = $kit['widgets'][$ref];
			$widget += is_array($w['tree']) ? count(_site_kit_h1s($w['tree'])) : _site_kit_starter_h1s($js, pg_sw_widget_kind($w['config']));
		}
		if (in_array($p['key'], $headed, true)) {
			pg_assert_same(array($p['title']), $own, $p['key'] . ': its title is its h1');
			pg_assert_same(0, $widget, $p['key'] . ': its widget prints none');
			$first = $p['tree']['children'][0]['children'][0];
			pg_assert_same('header', isset($first['props']['tag']) ? $first['props']['tag'] : '', $p['key'] . ': in a page header above the widget');
		} else {
			pg_assert_true(count($own) + min(1, $widget) === 1, $p['key'] . ': one h1, the page\'s or its widget\'s');
		}
	}
}

// A page the plan renames shows the new name as its heading too.
function test_site_kit_heading_follows_the_plan_name()
{
	$kit = pg_site_kit_template(_site_kit_hello(), array('shop'));
	$plan = array('pages' => array(array('key' => 'cart', 'name' => 'My Basket', 'address' => 'basket')), 'stands' => array());
	$made = _site_kit_pages_by_key(pg_site_kit_for_plan($kit, $plan, array()));
	pg_assert_same('My Basket', $made['cart']['title']);
	pg_assert_same(array('My Basket'), _site_kit_h1s($made['cart']['tree']));
	pg_assert_same(array($made['checkout']['title']), _site_kit_h1s($made['checkout']['tree']), 'a page the plan does not name keeps its title');
}

// A heading prints its text as markup: the plan's name goes in escaped, and
// a title so written is still the one a new name replaces.
function test_site_kit_heading_shows_the_name_as_typed()
{
	$kit = pg_site_kit_template(_site_kit_hello(), array('shop'));
	$plan = array('pages' => array(array('key' => 'cart', 'name' => 'Basket <24h> & "more"', 'address' => 'basket')), 'stands' => array());
	$made = _site_kit_pages_by_key(pg_site_kit_for_plan($kit, $plan, array()));
	pg_assert_same('Basket <24h> & "more"', $made['cart']['title'], 'the title is plain text');
	pg_assert_same(array('Basket &lt;24h&gt; &amp; "more"'), _site_kit_h1s($made['cart']['tree']));

	$h1 = array('type' => 'content', 'props' => array('tag' => 'h1', 'text' => 'Terms &amp; Returns'));
	pg_assert_same('Terms', _pg_site_kit_retitle($h1, 'Terms & Returns', 'Terms')['props']['text']);
}
