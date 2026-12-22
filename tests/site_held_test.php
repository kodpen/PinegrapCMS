<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Build the site from a description" in a design that has pages
 * (includes/fn/site_held.php, pg_site_plan_run()): the plan handed to the
 * run with its kit and capabilities, the kit pages and capabilities the
 * design already has told by its widgets, the kit cut by them, and in Node
 * the run's own side (style_designer_siterun.js).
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
require_once(__DIR__ . '/site_run_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_plan.php');

function _site_held_tab($tab, $name, $widgets, $more = array())
{
	return $more + array('tab' => $tab, 'id' => ($tab[0] === 'p') ? (int) substr($tab, 1) : 0, 'name' => $name, 'title' => '', 'key' => '',
		'widgets' => array_map(function ($w) {
			return (strpos($w, '/') !== false) ? array('kind' => '', 'origin' => $w) : array('kind' => $w, 'origin' => '');
		}, $widgets));
}

// The key of the kit template's widget that stands on page $page.
function _site_held_widget($id, $page)
{
	foreach (_tpl_threads_tpl($id)['widgets'] as $wkey => $w) {
		if (isset($w['page']) && $w['page'] === $page) {
			return $id . '/' . $wkey;
		}
	}
	return '';
}

/**
 * The plan is handed over as the plan screen hands it: a row a plan page
 * stands for is left out and names the plan page's place.
 */
function test_site_held_plan_for_the_run()
{
	$pages = array(array('name' => 'Home', 'address' => 'home'), array('name' => 'Products', 'address' => 'products'), array('name' => 'Forum', 'address' => 'topluluk'));
	$kit = pg_site_plan_kit_rows(pg_site_kit_template(_tpl_threads_tpl(pg_site_kit_source_id()), array('account', 'shop')), $pages);
	$caps = pg_site_capability_rows(array('forum', 'booking'), array(
		'pinegrap-forum' => _tpl_threads_tpl('pinegrap-forum'), 'pinegrap-salon' => _tpl_threads_tpl('pinegrap-salon')), $pages);
	$caps['cannot'] = array('Live chat');
	$run = pg_site_plan_run($pages, $kit, $caps);

	pg_assert_same(array('account', 'shop'), $run['kit']['parts']);
	pg_assert_same(array('shop' => 1), $run['kit']['stands'], 'the products page is the shop, by its place');
	$keys = array_column($run['kit']['pages'], 'key');
	pg_assert_true(in_array('login', $keys, true) && in_array('cart', $keys, true) && !in_array('shop', $keys, true), 'sign-in and cart are made, the shop is not');
	pg_assert_same(array('key', 'name', 'address'), array_keys($run['kit']['pages'][0]));

	$c = $run['capabilities'];
	pg_assert_same(array('forum', 'booking'), $c['keys']);
	pg_assert_same(array('forum' => 2), $c['stands']);
	pg_assert_same('pinegrap-salon', $c['templates']['booking']);
	pg_assert_same(pg_site_capability_names()['forum'], $c['names']['forum']);
	pg_assert_same(array('Live chat'), $c['cannot']);
	pg_assert_true(!in_array('forum', array_column($c['pages'], 'key'), true) && in_array('book_online', array_column($c['pages'], 'key'), true));

	$none = pg_site_plan_run($pages, null, array('caps' => array(), 'rows' => array(), 'stands' => array(), 'cannot' => array()));
	pg_assert_same(null, $none['kit'], 'no kit without its template');
}

/**
 * Which kit page and which capability a tab already is.
 */
function test_site_held_told_by_the_widgets()
{
	$kit = pg_site_kit_source_id();
	$held = pg_site_held(array(
		_site_held_tab('p3', 'home', array($kit . '/login_region')),
		_site_held_tab('p5', 'giris', array(_site_held_widget($kit, 'login')), array('named' => array('staff' => 9, 'blog' => 77))),
		_site_held_tab('p6', 'sepetim', array('shopping_cart')),
		_site_held_tab('p7', 'haberler', array(_site_held_widget('pinegrap-salon', 'blog'), 'form_list_view')),
		_site_held_tab('p8', 'randevu', array(_site_held_widget('pinegrap-salon', 'appointment'))),
		_site_held_tab('p9', 'ekip', array()),
		_site_held_tab('p10', 'book', array(_site_held_widget('pinegrap-salon', 'book_online'))),
		_site_held_tab('tplab_search', 'ara', array(), array('key' => 'search')),
		_site_held_tab('tplab_events', 'events', array(), array('key' => 'events')),
	), '_tpl_threads_tpl');

	pg_assert_same('p5', $held['pages']['login']['tab'], 'by the template widget, whatever the page is called');
	pg_assert_same('sepetim', $held['pages']['cart']['name'], 'by a widget of its own kind, placed by hand');
	pg_assert_same('p9', $held['pages']['staff']['tab'], 'a page of no widget by the settings that name it');
	pg_assert_same('tplab_search', $held['pages']['search']['tab'], 'an unsaved tab by its template page');
	pg_assert_true(!isset($held['pages']['blog']), 'another template\'s blog lists other posts, and a page out of the design is not its own');
	pg_assert_same(array('booking'), array_keys($held['caps']), 'a page only named as a capability\'s is none');
	pg_assert_same('book', $held['caps']['booking']['name'], 'led to by its first page');
}

/**
 * A design opened from a template of the site's own: its page keys are made
 * of the pages' names, so the widget's kind says what the page is.
 */
function test_site_held_told_in_a_template_of_the_site()
{
	$read = function ($id) {
		return ($id === 'custom-3') ? array('widgets' => array('login-2' => array('page' => 'uye-girisi'), 'giris' => array('page' => ''))) : null;
	};
	$tab = function ($tab, $origin, $kind) {
		return array('tab' => $tab, 'id' => 0, 'name' => $tab, 'title' => '', 'key' => '', 'widgets' => array(array('kind' => $kind, 'origin' => $origin)));
	};
	$held = pg_site_held(array(
		$tab('new1', 'custom-3/giris', ''),
		$tab('new2', 'custom-3/login-2', 'login_form'),
		$tab('new3', 'custom-9/sepet', 'shopping_cart'),
		$tab('new4', 'custom-3/list', 'form_list_view'),
	), $read);

	pg_assert_same('new2', $held['pages']['login']['tab'] ?? '', 'the sign-in page under its own name');
	pg_assert_same('new3', $held['pages']['cart']['tab'] ?? '', 'the cart of a template deleted since');
	pg_assert_same(2, count($held['pages']), 'a sign-in inside a shared header and a list make no page');
}

/**
 * A page saved before pages kept their own layout has it on its design:
 * the saved pages are read with that fallback.
 */
function test_site_held_reads_the_layout_kept_on_the_design()
{
	$src = pg_test_function_source('pg_site_held_saved');

	pg_assert_contains('pg_page_tree_sql_expr()', $src, 'the page\'s layout, else its design\'s');
	pg_assert_contains('LEFT JOIN style ON page.page_style = style.style_id', $src, 'the design the fallback reads');
}

/**
 * The kit without them: links and settings lead to the pages there; the
 * page a plan page stands for stays the plan page's; an unsaved tab's part
 * stays for Publish.
 */
function test_site_held_kit_cut()
{
	$kit = pg_site_kit_for_plan(pg_site_kit_template(_tpl_threads_tpl(pg_site_kit_source_id()), array('account', 'shop')),
		array('stands' => array('shop' => 0)), array(array('address' => 'urunler', 'tab' => 'new1')));
	$row = function ($tab, $id, $name) {
		return array('tab' => $tab, 'id' => $id, 'name' => $name, 'title' => '');
	};
	$out = pg_site_held_cut($kit, array(
		'pages' => array('login' => $row('p5', 5, 'Uye_Girisi'), 'cart' => $row('p6', 6, 'sepetim'), 'shop' => $row('p7', 7, 'magaza'), 'blog' => $row('tplab_blog', 0, 'blog')),
		'caps'  => array('forum' => $row('tplab_forum', 0, 'forum'), 'booking' => $row('p8', 8, 'randevu')),
	));
	$keys = array_column($out['pages'], 'key');

	pg_assert_true(!in_array('login', $keys, true) && !in_array('cart', $keys, true) && in_array('checkout', $keys, true), 'only what the design lacks');
	foreach ($out['widgets'] as $w) {
		pg_assert_true(!isset($w['page']) || !in_array($w['page'], array('login', 'cart'), true), 'a widget goes with its page');
	}
	pg_assert_true(isset($out['widgets']['cart_link']), 'the header\'s cart link stays');
	pg_assert_same('Uye_Girisi', $out['page_links']['login'], 'a link reaches the page by its own name');
	pg_assert_same('p6', $out['tab_links']['cart'], 'a setting names its tab');
	pg_assert_same(array('urunler', 'new1'), array($out['page_links']['shop'], $out['tab_links']['shop']), 'the plan page stays the shop');
	pg_assert_same(array('account', 'shop', 'blog', 'capability:forum'), $out['kit_parts'], 'what an unsaved tab needs is still switched on');

	pg_assert_same($kit, pg_site_kit_held($kit, array('parts' => array('account'))), 'the New design window\'s run names no tabs');
}

/**
 * The request's tabs are checked: a key and an origin hold only names.
 */
function test_site_held_tabs_checked()
{
	$tabs = pg_site_held_tabs(array(
		array('tab' => 'tplab_login', 'name' => 'giris', 'key' => 'login', 'from' => array(array('kind' => 'login_form', 'origin' => '../x/y'), 'no')),
		array('tab' => 'a b', 'name' => 'x'), array('tab' => 'new1', 'name' => ' '), 'no',
	));
	pg_assert_same(1, count($tabs));
	pg_assert_same(array(array('kind' => 'login_form', 'origin' => '')), $tabs[0]['widgets']);
	pg_assert_same(array(), pg_site_held_tabs('no'));
}

/**
 * The run's side: what a tab is told as, a capability the design has left
 * out with its page kept for the menu or the plan page's buttons, and no
 * address an unsaved tab has.
 */
function test_site_held_run_beside()
{
	$out = site_run_test_node(<<<'JS'
var P = part.pure;
var ref = function (id) { return { type: 'shared_ref', props: { sharedId: id }, children: [] }; };
var cfg = function (kind, origin) { return JSON.stringify({ regionType: kind, template_origin: origin }); };
var shared = { 1: { system_region_config: cfg('login_form', 'hello-pinegrap/login'), tree: null }, 2: { system_region_config: null, tree: { children: [ref(3), ref(2)] } }, 3: { system_region_config: cfg('form_list_view', 'pinegrap-forum/topics'), tree: null } };
var pages = [
	{ key: 'p4', page_id: 4, page_name: 'about', tree: { children: [ref(1)] } },
	{ key: 'tplab_login', tplKey: 'login', page_id: 0, page_name: 'giris', page_title: 'Giriş', tree: { children: [{ children: [ref(1)] }] } },
	{ key: 'new2', page_id: 0, page_name: 'topluluk', page_title: 'Topluluk', tree: { children: [ref(2)] } }
];
var rows = P.tabRows(pages, function (p) { return p.tree; }, shared);
var plan = {
	pages: [{ name: 'Home', address: 'home' }, { name: 'Randevu', address: 'randevu' }],
	kit: { parts: ['account'], pages: [{ key: 'login', name: 'L', address: 'login' }], stands: {} },
	held: { booking: { tab: 'p8', name: 'book', title: 'Book online' } },
	capabilities: { keys: ['forum', 'booking', 'jobs'], names: {}, templates: { forum: 'pinegrap-forum', booking: 'pinegrap-salon', jobs: 'pinegrap-recruitment' }, stands: { book_online: 1 }, cannot: ['Chat'],
		pages: [{ key: 'forum', cap: 'forum', name: 'F', address: 'forum' }, { key: 'appointment', cap: 'booking', name: 'A', address: 'appointment' }, { key: 'jobs', cap: 'jobs', name: 'Jobs', address: 'jobs' }] }
};
K.sharedCache = { 1: { system_region_config: cfg('login_region', 'a/b') }, 2: { system_region_config: null, tree: { children: [ref(1)] } }, 8: { system_region_config: cfg('login_region', 'c/d') }, 9: { system_region_config: cfg('cart_link', 'c/e') } };
var head = { children: [ref(2)] };
var bar = [P.headerPlace(head, [ref(8), ref(9)], function (r) { return { type: 'semantic', children: r }; }), P.headerPlace({ children: [ref(1)] }, [ref(8)], function (r) { return { children: r }; })];
var b = P.beside(plan, rows);
var a = P.apart(b, ['Home', 'jobs', 'jobs-2', 'login']);
out = {
	bar: [bar, head.children[1].children.map(function (r) { return r.props.sharedId; })], rows: rows, there: b.there, caps: [b.capabilities.keys, b.capabilities.stands, b.capabilities.pages.length, b.capabilities.cannot],
	entry: [P.entryAddress(b, 1, []), P.entryAddress(b, 0, [])], list: P.listAt(b, 1),
	same: P.beside({ pages: [], kit: null }, rows).pages.length === 0 && !P.beside({ pages: [] }, rows).there,
	apart: [a.plan.pages.map(function (p) { return p.address; }), a.moved, a.plan.kit.pages[0].address, a.plan.capabilities.pages[0].address, plan.pages[0].address]
};
JS
	, true);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('tab' => 'p4', 'id' => 4, 'name' => 'about', 'title' => ''), $out['rows'][0], 'the server reads a saved page itself');
	pg_assert_same(array(array('kind' => 'login_form', 'origin' => 'hello-pinegrap/login')), $out['rows'][1]['from']);
	pg_assert_same(array(array('kind' => '', 'origin' => 'pinegrap-forum/topics')), $out['rows'][2]['from'], 'a list inside a shared component');
	pg_assert_same(array(
		array('cap' => 'forum', 'name' => 'Topluluk', 'address' => 'topluluk', 'index' => -1),
		array('cap' => 'booking', 'name' => 'Book online', 'address' => 'book', 'index' => 1),
	), $out['there'], 'an unsaved tab standing for it, and the saved page the server named');
	pg_assert_same(array(array('jobs'), array(), 1, array('Chat')), $out['caps'], 'only the capability the design lacks is made');
	pg_assert_same(array('book', ''), $out['entry'], 'the plan page\'s buttons lead to the page there');
	pg_assert_same('', $out['list'], 'and no second list is kept a place for');
	pg_assert_same(array(array(true, false), array(9)), $out['bar'], 'the design\'s header keeps its own sign-in region; only the cart link it lacks is added');
	pg_assert_true($out['same']);
	pg_assert_same(array(array('home-2', 'randevu'), array('home' => 'home-2'), 'login-2', 'jobs-3', 'home'), $out['apart'], 'an address an unsaved tab has is not given again');
}

/**
 * The wiring: the request's design and the answer's run.
 */
function test_site_held_wiring()
{
	$plan = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/site_plan.php');
	pg_assert_contains("pg_site_held(pg_site_held_saved(\$design), 'pg_design_template')['caps']", $plan, 'the capabilities the open design has');
	pg_assert_contains("+ (\$run !== null ? array('run' => \$run) : array())", $plan, 'only the tab\'s answer carries the run');
	pg_assert_contains('$kit = pg_site_kit_held($kit, $plan_kit);', file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/site_kit.php'), 'the kit is cut before it is opened');
}
