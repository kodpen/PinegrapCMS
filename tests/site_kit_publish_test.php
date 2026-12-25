<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a "Describe it" run's site kit sets up beyond its tabs:
 * the switches Publish turns on for it (pg_site_kit_features(),
 * pg_site_kit_setup_template()), the contact form a plan page that stands
 * for the kit's contact page gets (pg_site_kit_for_plan()'s stood forms
 * and tab links), the kit's widget rows by key, and in Node the header's
 * sign-in region and cart link and the form placed in a tree; then the
 * wiring of the action, the Publish sheet and the editor.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_publish.php');

function _site_kit_publish_kit($parts)
{
	return pg_site_kit_template(_tpl_threads_tpl(pg_site_kit_source_id()), $parts);
}

// The forms switch with a part that has a form, commerce with the shop.
function test_site_kit_publish_features()
{
	pg_assert_same(array('forms'), pg_site_kit_features(_site_kit_publish_kit(array('account', 'inbox'))), 'the contact form needs the forms switch');
	pg_assert_same(array(), pg_site_kit_features(_site_kit_publish_kit(array('account', 'search', 'error'))), 'sign-in and search need no switch');
	pg_assert_same(array('commerce', 'forms'), pg_site_kit_features(array('kit_parts' => array('account', 'shop'), 'pages' => array(array('key' => 'x', 'form' => array())))), 'the shop needs commerce, in the switches\' order');
	pg_assert_same(array(), pg_site_kit_features(null), 'nothing for no kit');

	$tpl = pg_site_kit_setup_template(array('kit_parts' => array('inbox'), 'pages' => array(array('key' => 'contact', 'form' => array()))));
	pg_assert_same(array('forms'), pg_design_template_features($tpl), 'the set-up template carries the switches Publish reads');
	pg_assert_true(!isset($tpl['id']), 'it is no template of the list');
	pg_assert_true(isset($tpl['name']) && $tpl['name'] !== '', 'it is named for the activity log');
}

// A stood-for contact page keeps its form for the plan page: the widget
// rehomed, the page's form settings, the plan tab its links reach.
function test_site_kit_publish_stood_form()
{
	$kit = _site_kit_publish_kit(array('account', 'inbox'));
	$plan_kit = array('parts' => array('account', 'inbox'), 'pages' => array(), 'stands' => array('contact' => 1));
	$plan_pages = array(array('name' => 'Home', 'address' => 'home', 'tab' => 'new1_1'), array('name' => 'İletişim', 'address' => 'iletisim', 'tab' => 'new2_2'));
	$out = pg_site_kit_for_plan($kit, $plan_kit, $plan_pages);

	pg_assert_same(array('contact' => 'new2_2'), $out['tab_links'], 'a setting naming the contact page names the plan page\'s tab');
	pg_assert_true(isset($out['stood_forms']['contact']['confirmation_page_id']), 'the contact page\'s form settings are kept for the plan page');
	pg_assert_same('{{tab:conversation}}', $out['stood_forms']['contact']['confirmation_page_id'], 'unfilled until prepared');
	$form = null;
	foreach ($out['widgets'] as $wkey => $w) {
		if ($wkey === 'contact_form') $form = $w;
	}
	pg_assert_true(is_array($form), 'the contact form widget stays');
	pg_assert_same('', $form['page'], 'on no kit page');
	pg_assert_same('contact', $form['stood'], 'marked for the page it stood on');
	foreach ($out['pages'] as $p) pg_assert_true($p['key'] !== 'contact', 'the contact page is still not made');

	$bad = pg_site_kit_for_plan($kit, $plan_kit, array(array('address' => 'a'), array('address' => 'iletisim', 'tab' => 'x"; y')));
	pg_assert_same(array(), $bad['tab_links'], 'a tab key that is not one is ignored');
	pg_assert_same(array('contact' => 'iletisim'), $bad['page_links'], 'the address still links');

	$src = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
	pg_assert_true(strpos($src, "\$tpl['tab_links']") !== false, 'pg_design_template_prepare_from() reads tab_links');
}

// The kit's widget rows by the template's key, from template_origin.
function test_site_kit_publish_rows_by_key()
{
	$rows = array(
		array('id' => 5, 'name' => 'login-widget', 'system_region_config' => json_encode(array('template_origin' => 'hello-pinegrap/login_region'))),
		array('id' => 6, 'name' => 'cart-widget', 'system_region_config' => json_encode(array('template_origin' => 'hello-pinegrap/cart_link'))),
		array('id' => 7, 'name' => 'other', 'system_region_config' => json_encode(array('template_origin' => 'other/x'))),
		array('id' => 8, 'name' => 'bad', 'system_region_config' => 'nope'),
	);
	pg_assert_same(array(
		'login_region' => array('id' => 5, 'name' => 'login-widget'),
		'cart_link'    => array('id' => 6, 'name' => 'cart-widget'),
	), pg_site_kit_rows_by_key($rows, 'hello-pinegrap'), 'each row under its key; another template\'s and an unreadable one left out');
}

// The header gets the sign-in region and the cart link once; a stood-for
// page's Form band is swapped for the kit's contact form.
function test_site_kit_publish_tree_places()
{
	$out = site_run_test_node(<<<'JS'
var wrap = function (kids) { return { type: 'semantic', props: { tag: 'div', cssClass: 'd-flex' }, children: kids }; };
var ref = function (id) { return { type: 'shared_ref', props: { sharedId: id }, children: [] }; };
var head = { type: 'root', children: [{ type: 'semantic', props: { tag: 'nav', cssClass: 'navbar' }, children: [{ type: 'semantic', props: { cssClass: 'container' }, children: [
	{ type: 'content', props: {} },
	{ type: 'semantic', props: { cssClass: 'collapse navbar-collapse' }, children: [{ type: 'semantic', props: { tag: 'ul' }, children: [] }] }
] }] }] };
var a = part.pure.headerPlace(head, [ref(5), ref(6)], wrap);
var again = part.pure.headerPlace(head, [ref(5), ref(6)], wrap);
var coll = head.children[0].children[0].children[1];
var plain = { type: 'root', children: [{ type: 'semantic', props: { cssClass: 'p-3' }, children: [] }] };
var b = part.pure.headerPlace(plain, [ref(5)], wrap);
var isForm = function (n) { return n.type === 'shared_ref' && n.props.sharedId === 40; };
var page = { type: 'root', children: [ref(1), { type: 'semantic', children: [{ type: 'semantic', children: [ref(40)] }] }, ref(2)] };
var c = part.pure.formPlace(page, ref(9), isForm, wrap, 2);
var bare = { type: 'root', children: [ref(1), { type: 'semantic', children: [] }, ref(2)] };
var d = part.pure.formPlace(bare, ref(9), isForm, wrap, 2);
out = {
	a: a, again: again, collKids: coll.children.length, placed: coll.children[1].children.map(function (n) { return n.props.sharedId; }),
	b: b, plainKids: plain.children.map(function (n) { return n.props.cssClass || n.props.sharedId; }),
	c: c, swapped: page.children[1].children[0].children[0].props.sharedId,
	d: d, bareIds: bare.children.map(function (n) { return n.type === 'shared_ref' ? n.props.sharedId : (n.children[0] && n.children[0].props ? 'w' + n.children[0].props.sharedId : 's'); })
};
JS
	. "\n");

	if ($out === null) {
		return;
	}

	pg_assert_true($out['a'], 'the header takes them');
	pg_assert_true(!$out['again'], 'not twice');
	pg_assert_same(2, $out['collKids'], 'after the menu, in the navbar\'s collapse');
	pg_assert_same(array(5, 6), $out['placed'], 'sign-in region, then cart link');
	pg_assert_true($out['b'], 'a header without a navbar takes them too');
	pg_assert_same(array('p-3', 'd-flex'), $out['plainKids'], 'at its end');
	pg_assert_true($out['c'], 'the Form band is replaced');
	pg_assert_same(9, $out['swapped'], 'by the kit\'s contact form, in its place');
	pg_assert_true($out['d'], 'a page without a Form band takes it too');
	pg_assert_same(array(1, 's', 'w9', 2), $out['bareIds'], 'before the footer');
}

// A placed widget stands inside the page's width: one whose layout has no
// container gets a section with one, a form also a heading (the Form
// band's words, else its own), in place of the band or before the footer.
// One that brings a container, itself or in a component it holds, is
// placed as it is.
function test_site_kit_publish_placed_in_a_section()
{
	$out = site_run_test_node(<<<'JS'
var ref = function (id) { return { type: 'shared_ref', props: { sharedId: id }, children: [] }; };
var wrap = function (kids) { return { type: 'semantic', props: { tag: 'section', cssClass: 'py-5' }, children: [{ type: 'container', props: {}, children: kids }] }; };
var root = function (kids) { return { type: 'root', props: {}, children: kids }; };
K.sharedCache = {
	9: { tree: root([{ type: 'row', props: {}, children: [] }]) },
	20: { tree: root([ref(21)]) },
	21: { tree: root([{ type: 'container', props: {}, children: [] }]) },
	22: { tree: root([{ type: 'semantic', props: { cssClass: 'x container-fluid' }, children: [] }]) },
	23: { tree: root([{ type: 'semantic', props: { cssClass: 'list-group' }, children: [] }]) },
	40: { tree: root([{ type: 'container', props: {}, children: [] }]) }
};
window.PGSketchBuilder = { rhythm: function (n) { n.props.rhythm = true; } };
var isForm = function (n) { return n.type === 'shared_ref' && (n.props.sharedId === 40 || n.props.sharedId === 9); };
var show = function (n) {
	if (n.type === 'shared_ref') return String(n.props.sharedId);
	if (n.props && n.props.contentType === 'heading') return n.props.tag + ':' + n.props.text;
	return (n.type === 'semantic' ? n.props.tag : n.type) + '(' + (n.children || []).map(show).join(',') + ')';
};
var band = ref(40);
band.props._sketchId = '7';
var sketch = { _sketch: { page: { boxes: [{ id: 3, text: 'Other' }, { id: 7, text: 'Bize <yazın>' }] } } };
var a = { type: 'root', props: sketch, children: [ref(1), band, ref(2)] };
part.pure.formPlace(a, ref(9), isForm, wrap, 2);
var b = root([ref(1), ref(2)]);
part.pure.formPlace(b, ref(9), isForm, wrap, 2);
var place = function (id) {
	var p = root([ref(1), { type: 'semantic', props: { tag: 'div', _siteSpot: true }, children: [] }, ref(2)]);
	part.pure.formPlace(p, ref(id), isForm, wrap, 2);
	return p.children.map(show).join(' ');
};
var bare = root([ref(1), ref(2)]);
part.pure.formPlace(bare, ref(20), isForm, wrap, 2);
out = { a: a.children.map(show), rhythm: a.children[1].props.rhythm, b: b.children.map(show), nested: place(20), fluid: place(22), plain: place(23), bare: bare.children.map(show) };
JS
	. "\n");

	if ($out === null) {
		return;
	}

	pg_assert_same(array('1', 'section(container(row(col(h2:Bize &lt;yazın&gt;,9))))', '2'), $out['a'], 'the form in a section, under the band\'s words');
	pg_assert_true($out['rhythm'], 'with the spacing of the built sections');
	pg_assert_same(array('1', 'section(container(row(col(h2:Write to us,9))))', '2'), $out['b'], 'a heading of its own on a page without the band');
	pg_assert_same('1 20 2', $out['nested'], 'a list whose component holds a container is not framed twice');
	pg_assert_same('1 22 2', $out['fluid'], 'nor one with a container class');
	pg_assert_same('1 section(container(23)) 2', $out['plain'], 'a list without one is framed, with no heading');
	pg_assert_same(array('1', '20', '2'), $out['bare'], 'and before the footer the same rule');
}

function test_site_kit_publish_wiring()
{
	$kit_src = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/site_kit.php');
	pg_assert_true(strpos($kit_src, "\$tp['kit_parts']") !== false && strpos($kit_src, "\$tp['stood']") !== false, 'the kit answers its parts and its stood forms');
	$panel = file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/designer.php');
	pg_assert_true(strpos($panel, 'pg_site_kit_setup_template(') !== false, 'template_setup sets the kit up');
	$pub = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_designer_publish.js');
	pg_assert_true(strpos($pub, 'bridge.kit') !== false, 'the Publish sheet asks the editor for the kit');
	$core = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_true(strpos($core, 'api.headerPlace(hc.tree, refs, wrap)') !== false && strpos($core, 'api.formPlace(pt, ') !== false, 'the run places the header widgets and the contact form');
	pg_assert_true(strpos($core, 'kit: function () { return _sdSiteKitParts') !== false, 'the bridge hands the kit\'s parts to Publish');
}
