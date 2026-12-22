<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the site kit a "Describe it" run adds: the kit named by the
 * plan (pg_site_kit_for_plan(): addresses, titles, a page a plan page
 * stands for), the links to such a page in the template writer, and in
 * Node the run's last step against a stand-in host (the kit after every
 * page, its count apart on the last line, a refusal and "Try again");
 * then the wiring of the editor's host and the action.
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

function _site_kit_run_kit($parts)
{
	return pg_site_kit_template(_tpl_threads_tpl(pg_site_kit_source_id()), $parts);
}

// The plan's rows name each kit page; a stood-for page is left out with
// its widgets and its links go to the plan page.
function test_site_kit_run_for_plan()
{
	$kit = _site_kit_run_kit(array('account', 'inbox', 'search'));
	$plan_kit = array(
		'parts'  => array('account', 'inbox', 'search'),
		'pages'  => array(
			array('key' => 'login', 'name' => 'Giriş', 'address' => 'giris'),
			array('key' => 'search', 'name' => 'Arama', 'address' => 'Arama Sayfası'),
			array('key' => 'inbox', 'name' => '', 'address' => ''),
		),
		'stands' => array('contact' => 1),
	);
	$plan_pages = array(array('name' => 'Home', 'address' => 'home'), array('name' => 'İletişim', 'address' => 'iletisim'));
	$out = pg_site_kit_for_plan($kit, $plan_kit, $plan_pages);

	$by = array();
	foreach ($out['pages'] as $p) $by[$p['key']] = $p;
	pg_assert_same('giris', $by['login']['name'], 'the row\'s address is the page name');
	pg_assert_same('Giriş', $by['login']['title'], 'the row\'s name is the title');
	pg_assert_same('arama-sayfasi', $by['search']['name'], 'an address is folded as the plan folds it');
	$inbox = _site_kit_run_kit(array('inbox'));
	$hello_inbox = null;
	foreach ($inbox['pages'] as $p) if ($p['key'] === 'inbox') $hello_inbox = $p;
	pg_assert_same($hello_inbox['name'], $by['inbox']['name'], 'an empty row keeps the template\'s name');
	pg_assert_true(!isset($by['contact']), 'the page a plan page stands for is not made');
	pg_assert_same(array('contact' => 'iletisim'), $out['page_links'], 'links to it reach the plan page');
	foreach ($out['widgets'] as $w) {
		pg_assert_true(!isset($w['page']) || $w['page'] !== 'contact', 'its widgets go with it');
	}
	pg_assert_true(isset($by['email_new_message']), 'a page the plan does not list stays');

	$none = pg_site_kit_for_plan($kit, array('stands' => array('contact' => 9, 'search' => 'x')), $plan_pages);
	pg_assert_same(array(), $none['page_links'], 'a stand that names no plan page is ignored');
	pg_assert_same(count($kit['pages']), count($none['pages']), 'every page stays');
}

// The template writer fills a link to a stood-for page with its address.
function test_site_kit_run_prepare_links()
{
	$src = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
	pg_assert_true(strpos($src, "\$tpl['page_links']") !== false, 'pg_design_template_prepare_from() reads page_links');
	$vars = array('pages' => array('contact' => '/iletisim'), 'tabs' => array());
	pg_assert_same('/iletisim', _pg_tpl_fill('{{page:contact}}', $vars), 'a page link takes the address');

	$kit_src = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/site_kit.php');
	pg_assert_true(strpos($kit_src, "\$tp['home_key'] = '';") !== false, 'the kit never takes the home page');
	$panel = file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/designer.php');
	pg_assert_true(strpos($panel, "case 'site_kit':") !== false && strpos($panel, 'pg_site_kit_prepare(') !== false, 'the action answers the kit');
	pg_assert_true(in_array('site_kit', pg_page_cache_panel_sub_actions()['designer']['clean'], true), 'it writes no page');
}

// The run adds the kit after its pages and counts it apart; a refusal
// keeps the pages and "Try again" asks for the kit alone.
function test_site_kit_run_last_step()
{
	$out = site_run_test_node(<<<'JS'
var log = [];
var pages = [{ id: 1, name: 'Home', boxes: [], details: { address: 'home' } }];
var built = {};
var answers = [{ ok: false, message: 'No kit.' }, { ok: true, count: 28 }];
var ai = {
	draw: function (h, f) { log.push('draw'); host.page(f).boxes = [{ id: 1 }]; return Promise.resolve({ ok: true }); },
	write: function () { log.push('write'); return Promise.resolve({ ok: true }); },
	stop: function () {}
};
var build = { auto: function (b, f) { log.push('build'); return b.shared('header', {}).then(function () { pages[0].built = { uid: 'u1' }; built.u1 = true; return { ok: true }; }); } };
var host = {
	pages: function () { return pages; },
	page: function (f) { return pages.filter(function (p) { return 'k:' + p.id === f; })[0] || null; },
	name: function (p) { return p.name; },
	ai: function () { return { pageOf: function (uid) { return built[uid] ? {} : null; } }; },
	build: function () { return { site: function () { return { name: 'S', path: '/' }; }, shared: function (kind) { return Promise.resolve({ props: { sharedId: 11, sharedName: kind } }); } }; },
	aiOn: function () { return true; },
	part: function (n) { return Promise.resolve(n === 'sketchai' ? ai : build); },
	ref: function (id, name) { return { props: { sharedId: id, sharedName: name } }; },
	kit: function (plan, shared) { log.push('kit ' + plan.kit.parts.join(',') + ' ' + JSON.stringify(shared)); return Promise.resolve(answers.shift()); },
	zoom: function () {},
	el: function (tag, cls, text) { var e = new El(tag, cls); if (text) e.textContent = text; return e; },
	announce: function (t) { log.push('say ' + t); }
};
store.pg_site_plan = JSON.stringify({ brief: { name: 'S' }, pages: [{ name: 'Home', address: 'home', purpose: 'Hi.', sections: ['Hero'], menu: 'main' }], kit: { parts: ['account', 'search'], pages: [{ key: 'login', name: 'Sign in', address: 'login' }], stands: {} } });
part.start(host);
setTimeout(function () {
	var first = log.slice();
	var acts = document.body.children[0].children[document.body.children[0].children.length - 1];
	acts.children[0].handlers.click({ stopPropagation: function () {} });
	setTimeout(function () {
		out = { first: first, after: log.slice(first.length), line: document.body.children[0].innerHTML.indexOf('Also 28 pages the site needs to work: sign-in, account and the like. Save keeps them') !== -1, pure: [part.pure.kitDue(null), part.pure.kitDue({ kit: { parts: [], pages: [] } }), part.pure.counted(0), part.pure.counted(1)] };
		console.log(JSON.stringify(out));
	}, 20);
}, 20);
JS
	. "\n");

	if ($out === null) {
		return;
	}

	pg_assert_same(array('draw', 'build', 'write', 'kit account,search {"header":{"id":11,"name":"header"}}', 'say No kit.'), $out['first'], 'the kit comes after every page, with the run\'s header; a refusal ends with its reason');
	pg_assert_same(array('kit account,search {"header":{"id":11,"name":"header"}}', 'say Your site is made: 1 page, as a draft.'), $out['after'], '"Try again" asks for the kit alone');
	pg_assert_true($out['line'], 'the line under the title counts the kit apart');
	pg_assert_same(array(false, false, '', 'Also 1 page the site needs to work.'), $out['pure'], 'no kit, no count');
}

function test_site_kit_run_wiring()
{
	$core = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_true(strpos($core, 'kit: _sdSiteRunKit,') !== false, 'the run\'s host adds the kit');
	pg_assert_true(strpos($core, "_pgApiPost('site_kit', { kit: plan.kit, pages: pages, legal: Array.isArray(plan.legal) ? plan.legal : [] })") !== false, 'from the action, with the plan\'s legal rows');
	pg_assert_true(strpos($core, '_pgTemplateApply(res, { kit: true, frame:') !== false, 'through the template\'s tabs');
	pg_assert_true(strpos($core, "if (!kit) _pages = _pages.filter(") !== false && strpos($core, 'if (firstKey && !kit) _pgTabsSwitch(firstKey)') !== false, 'the run\'s tabs and the active one stay');
	pg_assert_true(strpos($core, "document.getElementById('sd-feature-starters')") !== false, 'the feature pages are not written twice');
}

// A plan page that stands for the shop or the blog shows the kit's list:
// its catalog knows the product page and the cart (#17170).
function test_site_kit_run_stood_lists()
{
	$kit = _site_kit_run_kit(array('shop', 'blog'));
	$pages = array(array('name' => 'Products', 'address' => 'products', 'tab' => 'new1'), array('name' => 'News', 'address' => 'news', 'tab' => 'new2'));
	$out = pg_site_kit_for_plan($kit, array('stands' => array('shop' => 0, 'blog' => 1)), $pages);

	pg_assert_same(array('', '{{tab:product}}', '{{tab:cart}}'), array($out['widgets']['shop_catalog']['page'],
		$out['widgets']['shop_catalog']['config']['detail_page_id'], $out['widgets']['shop_catalog']['config']['add_to_cart_next_page_id']));
	foreach (array('shop', 'blog') as $key) {
		$list = $out['shared']['stood_' . $key];
		$refs = array();
		_pg_site_kit_widget_refs($list['tree'], $refs);
		pg_assert_true(count($refs) > 0, $key . ' has its list');
		foreach ($refs as $ref) pg_assert_true(isset($out['widgets'][$ref]), $ref . ' is made');
		pg_assert_true(strpos((string)json_encode($list['tree']), '"h1"') === false, 'the plan page has its own title');
	}
	pg_assert_same(array(array('key' => 'shop', 'tab' => 'new1', 'widget' => array('id' => 7, 'name' => 'Shop'))),
		pg_site_kit_stood_lists(array(array('key' => 'stood_shop', 'id' => 7, 'name' => 'Shop'), array('key' => 'email_header', 'id' => 8, 'name' => 'x')), $out['tab_links']));
}
