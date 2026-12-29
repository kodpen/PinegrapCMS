<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Studio Assistant's operations that add to the site
 * (includes/fn/designer_ai_site.php): add_site_part, add_folder, add_form
 * and add_page checked, the page left as it is with what the Studio is
 * handed, the card's lines, the template each opens as, the tools, and
 * that only the Studio applies them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(__DIR__ . '/helpers/template_threads.php');

function _designer_ai_site_add_tree()
{
	return pg_design_ai_tree(array('type' => 'root', '_id' => 'sd_1', 'props' => array(), 'children' => array(
		array('type' => 'content', '_id' => 'sd_2', 'props' => array('contentType' => 'heading', 'text' => 'Home'), 'children' => array()),
	)));
}

// Every node of a tree, flat.
function _designer_ai_site_add_nodes($node, &$out)
{
	if (!is_array($node)) return;
	$out[] = $node;
	foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
		_designer_ai_site_add_nodes($child, $out);
	}
}

// The name attribute of a node, or ''.
function _designer_ai_site_add_attr($node, $name)
{
	foreach ((array) ($node['props']['_attrs'] ?? array()) as $a) {
		if (($a['name'] ?? '') === $name) return (string) $a['value'];
	}
	return '';
}

function test_designer_ai_site_add_parts_come_with_what_they_need()
{
	$check = pg_design_ai_site_check(array('op' => 'add_site_part', 'parts' => array('blog')), false);
	pg_assert_true($check['ok'], 'a blog is added');
	pg_assert_same(array('account', 'staff', 'comment', 'blog'), $check['add']['parts'], 'with the staff area, the account and the comment e-mail it needs, in kit order');
	pg_assert_same(array('blog'), $check['add']['asked']);

	$words = pg_design_ai_site_check(array('op' => 'add_site_part', 'parts' => 'account, search'), false);
	pg_assert_same(array('account', 'search'), $words['add']['parts'], 'parts written as words');

	$unknown = pg_design_ai_site_check(array('op' => 'add_site_part', 'parts' => array('forum')), false);
	pg_assert_false($unknown['ok']);
	pg_assert_true(strpos($unknown['error'], 'account, inbox, staff, comment, blog, shop, search, error') !== false, 'the refusal names the parts');

	pg_assert_false(pg_design_ai_site_check(array('op' => 'add_site_part', 'parts' => array()), false)['ok'], 'no part given');
}

function test_designer_ai_site_add_shop_only_with_the_shop_on()
{
	$off = pg_design_ai_site_check(array('op' => 'add_site_part', 'parts' => array('shop')), false);
	pg_assert_false($off['ok'], 'the shop is refused while it is off');
	pg_assert_true(strpos($off['error'], 'Site Settings › Ecommerce') !== false, 'and the refusal says where it is switched on');

	$on = pg_design_ai_site_check(array('op' => 'add_site_part', 'parts' => array('shop')), true);
	pg_assert_same(array('account', 'shop'), $on['add']['parts']);

	pg_assert_false(pg_design_ai_site_check(array('op' => 'add_page', 'type' => 'cart'), false)['ok'], 'a shop page too');
	pg_assert_true(pg_design_ai_site_check(array('op' => 'add_page', 'type' => 'cart'), true)['ok']);
}

function test_designer_ai_site_add_folder_with_its_access()
{
	$check = pg_design_ai_site_check(array('op' => 'add_folder', 'name' => ' Members ', 'access' => 'registration'), false);
	pg_assert_same(array('kind' => 'folder', 'name' => 'Members', 'access' => 'registration'), $check['add']);

	pg_assert_same('public', pg_design_ai_site_check(array('op' => 'add_folder', 'name' => 'Open'), false)['add']['access'], 'everyone by default');
	pg_assert_false(pg_design_ai_site_check(array('op' => 'add_folder', 'name' => 'a/b'), false)['ok'], 'no slash in a name');
	pg_assert_false(pg_design_ai_site_check(array('op' => 'add_folder', 'name' => ''), false)['ok']);

	$bad = pg_design_ai_site_check(array('op' => 'add_folder', 'name' => 'X', 'access' => 'friends'), false);
	pg_assert_false($bad['ok']);
	pg_assert_true(strpos($bad['error'], 'registration (signed-in members)') !== false, 'the refusal names who may open');
}

function test_designer_ai_site_add_form_fields()
{
	$check = pg_design_ai_site_check(array('op' => 'add_form', 'title' => 'Send a recipe', 'access' => 'registration', 'fields' => array(
		array('label' => 'Recipe name', 'type' => 'text', 'required' => true),
		array('label' => 'Recipe name', 'type' => 'textarea'),
		array('label' => 'Kind', 'type' => 'select', 'options' => array('Soup', 'Dessert', 'Soup', '')),
		array('label' => 'Şeker var mı?', 'type' => 'checkbox'),
	)), false);

	pg_assert_true($check['ok']);
	$add = $check['add'];
	pg_assert_same('send-a-recipe', $add['address'], 'the address is made of the title');
	pg_assert_same(array('recipe_name', 'recipe_name_2', 'kind', 'seker_var_mi'), array_column($add['fields'], 'name'), 'each answer kept under a name of its own');
	pg_assert_same(array('Soup', 'Dessert'), $add['fields'][2]['options'], 'an answer once, none empty');
	pg_assert_true($add['fields'][0]['required']);
	pg_assert_false($add['fields'][1]['required']);

	pg_assert_false(pg_design_ai_site_check(array('op' => 'add_form', 'title' => 'X', 'fields' => array()), false)['ok'], 'no fields');
	pg_assert_false(pg_design_ai_site_check(array('op' => 'add_form', 'fields' => array(array('label' => 'A'))), false)['ok'], 'no title');
	pg_assert_false(pg_design_ai_site_check(array('op' => 'add_form', 'title' => 'X', 'fields' => array(array('label' => 'A', 'type' => 'select', 'options' => array('one')))), false)['ok'], 'a pick list of one answer');
	pg_assert_false(pg_design_ai_site_check(array('op' => 'add_form', 'title' => 'X', 'fields' => array(array('label' => 'A', 'type' => 'password'))), false)['ok'], 'an unknown kind');
	pg_assert_false(pg_design_ai_site_check(array('op' => 'add_form', 'title' => 'X', 'fields' => array_fill(0, PG_DESIGN_AI_SITE_FIELDS + 1, array('label' => 'A'))), false)['ok'], 'too many fields');
}

function test_designer_ai_site_add_page_types()
{
	$types = pg_design_ai_site_page_types();
	pg_assert_same('', $types['standard']);
	pg_assert_same('account', $types['login']);
	pg_assert_same('blog', $types['blog']);
	pg_assert_false(isset($types['email_order']), 'no e-mail page');

	$plain = pg_design_ai_site_check(array('op' => 'add_page', 'title' => 'Hakkımızda', 'access' => 'private'), false);
	pg_assert_same(array('kind' => 'page', 'type' => 'standard', 'part' => '', 'title' => 'Hakkımızda', 'address' => 'hakkimizda', 'access' => 'private'), $plain['add']);

	pg_assert_false(pg_design_ai_site_check(array('op' => 'add_page'), false)['ok'], 'a plain page needs its title');
	pg_assert_false(pg_design_ai_site_check(array('op' => 'add_page', 'type' => 'login', 'access' => 'private'), false)['ok'], 'a kit page keeps its folder');

	$login = pg_design_ai_site_check(array('op' => 'add_page', 'type' => 'login', 'address' => 'Giriş Yap'), false);
	pg_assert_same('giris-yap', $login['add']['address']);
	pg_assert_same('', $login['add']['access']);
}

function test_designer_ai_site_add_leaves_the_page_and_hands_the_studio()
{
	$tree = _designer_ai_site_add_tree();
	$result = pg_design_ai_apply_ops($tree, array(
		array('op' => 'add_folder', 'name' => 'Members', 'access' => 'registration'),
		array('op' => 'add_page', 'title' => 'Members area', 'access' => 'registration'),
	));

	pg_assert_true($result['ok'], $result['error']);
	pg_assert_same(pg_design_ai_hash($tree), pg_design_ai_hash($result['tree']), 'the page is as it was');
	pg_assert_same(2, count($result['site']));
	pg_assert_same('site', $result['place'][0]['kind']);
	pg_assert_same('folder', $result['place'][0]['add']['kind']);
	pg_assert_same('members-area', $result['place'][1]['add']['address']);
	pg_assert_true(strpos($result['lines'][0], 'add_folder: folder Members') === 0);

	$bad = pg_design_ai_apply_ops($tree, array(array('op' => 'add_folder')));
	pg_assert_false($bad['ok']);
	pg_assert_same('design_op_invalid', $bad['code']);

	$ops = array(array('op' => 'add_form', 'title' => 'X', 'fields' => array(array('label' => 'A'))));
	pg_assert_true(pg_design_ai_site_any($ops));
	pg_assert_true(pg_design_ai_place_in_studio($ops), 'only the Studio applies it');
	pg_assert_false(pg_design_ai_site_any(array(array('op' => 'css', 'css' => ''))));
}

function test_designer_ai_site_add_card_lines()
{
	$lines = pg_design_ai_site_present(array(
		array('kind' => 'part', 'parts' => array('account', 'search')),
		array('kind' => 'folder', 'name' => 'Members', 'access' => 'registration'),
		array('kind' => 'form', 'title' => 'Recipe', 'address' => 'recipe', 'access' => 'public', 'fields' => array(
			array('label' => 'Name', 'required' => true), array('label' => 'Notes', 'required' => false))),
		array('kind' => 'page', 'type' => 'login', 'title' => '', 'address' => '', 'access' => ''),
	));

	pg_assert_same(4, count($lines));
	pg_assert_same('Pages the site needs to work', $lines[0]['line']);
	pg_assert_same('Sign-in and account, Search', $lines[0]['values'][0]['value']);
	$turkish = pg_tr_hold_language('tr', function () {
		return pg_design_ai_site_present(array(array('kind' => 'part', 'parts' => array('search'))));
	});
	pg_assert_same('Arama', $turkish[0]['values'][0]['value'], 'the search page by its name, not the button\'s verb');
	pg_assert_same((string) count(pg_site_kit_page_keys(array('account', 'search'))), $lines[0]['values'][1]['value'], 'the pages counted');
	pg_assert_same('Folder “Members”', $lines[1]['line']);
	pg_assert_same('Members', $lines[1]['values'][0]['value']);
	pg_assert_same('Name *, Notes', $lines[2]['values'][0]['value'], 'a required field is marked');
	pg_assert_same('Page “login”', $lines[3]['line']);
}

function test_designer_ai_site_add_templates()
{
	$src = _tpl_threads_tpl(pg_site_kit_source_id());

	// A form page: its form settings and a widget whose controls are the fields.
	$form = pg_design_ai_site_check(array('op' => 'add_form', 'title' => 'Recipe', 'access' => 'registration', 'submit' => 'Share', 'fields' => array(
		array('label' => 'Name', 'type' => 'text', 'required' => true),
		array('label' => 'Kind', 'type' => 'select', 'options' => array('Soup', 'Dessert')),
	)), false)['add'];
	$tpl = pg_design_ai_site_template($form, $src);
	pg_assert_same(pg_site_kit_source_id(), $tpl['id']);
	pg_assert_same(array('root', 'registration'), array_keys($tpl['folders']), 'the kit\'s folder of its access');
	pg_assert_same('site', $tpl['folders']['root']['name']);
	pg_assert_same('registration', $tpl['pages'][0]['folder']);
	pg_assert_same('recipe', $tpl['pages'][0]['name']);
	pg_assert_same('Recipe', $tpl['pages'][0]['form']['form_name']);
	pg_assert_true($tpl['pages'][0]['noindex'], 'a members page is kept out of search engines');
	pg_assert_same('custom_form', $tpl['widgets']['form']['config']['regionType']);

	$nodes = array();
	_designer_ai_site_add_nodes($tpl['widgets']['form']['tree'], $nodes);
	$names = array();
	$button = '';
	foreach ($nodes as $n) {
		$tag = $n['props']['tag'] ?? '';
		if (in_array($tag, array('input', 'select', 'textarea'), true)) $names[] = _designer_ai_site_add_attr($n, 'name');
		if ($tag === 'button') $button = $n['props']['text'];
	}
	pg_assert_same(array('name', 'kind'), $names, 'one control a field, named as kept');
	pg_assert_same('Share', $button);

	$page_nodes = array();
	_designer_ai_site_add_nodes($tpl['pages'][0]['tree'], $page_nodes);
	pg_assert_same(1, count(array_filter($page_nodes, function ($n) { return ($n['props']['templateWidget'] ?? '') === 'form'; })), 'the page places the widget');

	// A folder: no page.
	$folder = pg_design_ai_site_template(array('kind' => 'folder', 'name' => 'Members', 'access' => 'registration'), $src);
	pg_assert_same(array(), $folder['pages']);
	pg_assert_same(array('folder' => array('name' => 'Members', 'access' => 'registration')), $folder['folders']);

	// A kit page alone, with its own widgets and the address given.
	$login = pg_design_ai_site_template(pg_design_ai_site_check(array('op' => 'add_page', 'type' => 'login', 'address' => 'sign-in'), false)['add'], $src);
	pg_assert_same(array('login'), array_column($login['pages'], 'key'));
	pg_assert_same('sign-in', $login['pages'][0]['name']);
	foreach ($login['widgets'] as $w) pg_assert_same('login', $w['page']);

	// A part: the kit's own cut.
	$part = pg_design_ai_site_template(array('kind' => 'part', 'parts' => array('search')), $src);
	pg_assert_same(array('search'), array_column($part['pages'], 'key'));
	pg_assert_same(array('search'), $part['kit_parts']);
}

function test_designer_ai_site_add_pages_held_are_not_added_twice()
{
	$src = _tpl_threads_tpl(pg_site_kit_source_id());
	$shop = pg_design_ai_site_template(array('kind' => 'part', 'parts' => array('account', 'shop')), $src);
	$held = array();

	foreach (pg_site_kit_parts()['account']['pages'] as $key) {
		$held[] = array('key' => $key, 'tab' => 'tplab12_' . $key, 'name' => 'acc-' . $key);
	}

	$held[] = array('key' => 'Bad Key', 'tab' => 'x');
	$tpl = pg_design_ai_site_link_held($shop, $held);
	$keys = array_column($tpl['pages'], 'key');

	pg_assert_same(array(), array_values(array_intersect($keys, pg_site_kit_parts()['account']['pages'])), 'the account the design holds is not added again');
	pg_assert_true(in_array('cart', $keys, true), 'the shop is');

	foreach ($tpl['widgets'] as $w) {
		pg_assert_true($w['page'] === '' || in_array($w['page'], $keys, true), 'a widget goes with its page');
	}

	$json = json_encode(array($tpl['pages'], $tpl['widgets']));
	pg_assert_true(strpos($json, '{{tab:login}}') === false, 'no setting names the login page the design does not get');

	if (strpos(json_encode(array($shop['pages'], $shop['widgets'])), '{{tab:login}}') !== false) {
		pg_assert_true(strpos($json, 'tab:tplab12_login') !== false, 'it names the open tab');
	}

	pg_assert_same('acc-login', $tpl['page_links']['login'], 'a link reaches the open page by its address');
	pg_assert_same($shop, pg_design_ai_site_link_held($shop, array()), 'nothing held, nothing changed');
}

// A capability: one of the list, opened after the kit's parts it leads to.
function test_designer_ai_site_add_capability()
{
	$bad = pg_design_ai_site_check(array('op' => 'add_capability', 'capability' => 'auction'), true);
	pg_assert_contains('forum, listings, jobs, fleet, booking, events, courses', $bad['error'], 'the list is named');

	$tree = _designer_ai_site_add_tree();
	$result = pg_design_ai_apply_ops($tree, array(array('op' => 'add_capability', 'capability' => 'forum')));
	pg_assert_true($result['ok'], $result['error']);
	pg_assert_same(pg_design_ai_hash($tree), pg_design_ai_hash($result['tree']), 'the page is as it was');
	pg_assert_same(array('part', 'capability'), array($result['place'][0]['add']['kind'], $result['place'][1]['add']['kind']));
	pg_assert_same(array('account', 'staff', 'comment'), $result['place'][0]['add']['parts']);
	pg_assert_same(1, count($result['site']), 'one line on the card');

	$line = pg_design_ai_site_present($result['site'])[0];
	pg_assert_same('Member posting (forum)', $line['line']);
	pg_assert_same('12', $line['values'][0]['value'], 'its pages counted');
	pg_assert_same('Sign-in and account, Staff area, New Comment E-mail', $line['values'][1]['value']);
}

// A page the site has saved is named by its id, an open one by its tab; a
// folder the site has by its id.
function test_designer_ai_site_add_links_what_the_site_has()
{
	$tpl = array('pages' => array(array('key' => 'login'), array('key' => 'forum')), 'widgets' => array(
		'a' => array('page' => 'forum', 'config' => array('x' => '{{tab:login}}', 'y' => '{{tab:staff}}', 'f' => '{{folder:public}}', 'g' => '{{folder:private}}'))));
	$out = pg_design_ai_site_link_held($tpl, array(array('key' => 'login', 'tab' => '41', 'name' => 'login'), array('key' => 'staff', 'tab' => 'new7', 'name' => 'staff')));
	pg_assert_same(array('forum'), array_column($out['pages'], 'key'));
	pg_assert_same('41', $out['widgets']['a']['config']['x']);
	pg_assert_same('tab:new7', $out['widgets']['a']['config']['y']);
	$out = pg_design_ai_site_link_folders($out['widgets'], array('public' => 9));
	pg_assert_same(9, $out['a']['config']['f']);
	pg_assert_same('{{folder:private}}', $out['a']['config']['g'], 'a folder still to be made stays');
	pg_assert_same(array('staff' => 41), pg_design_ai_site_named_pages(
		array('staff_page_id' => '{{tab:staff}}', 'login_page_id' => '{{tab:login}}', 'x' => 'y'), array('staff_page_id' => '41', 'login_page_id' => 'tab:tplab_login')),
		'a page of no widget is found by the settings that name it');
}

function test_designer_ai_site_add_tools()
{
	foreach (pg_design_ai_site_op_names() as $name) {
		pg_assert_true(in_array($name, pg_design_ai_tool_names(), true), $name . ' is a tool');
	}

	pg_assert_same(array('op' => 'add_page', 'type' => 'search', 'title' => 'Ara'),
		pg_design_ai_tool_op('add_page', array('page_id' => 3, 'type' => 'search', 'title' => 'Ara', 'address' => '', 'name' => 'x')));
	pg_assert_same(array('op' => 'add_site_part', 'parts' => array('blog')), pg_design_ai_tool_op('add_site_part', array('parts' => array('blog'))));

	$guide = implode("\n", pg_design_ai_tools_guide());
	pg_assert_true(strpos($guide, 'never refused') !== false && strpos($guide, 'add_site_part') !== false, 'the instructions say they are done');
}

function test_designer_ai_site_add_wiring()
{
	$panel = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/designer.php');
	pg_assert_true(strpos($panel, "case 'ai_site_add':") !== false && strpos($panel, 'pg_design_ai_site_prepare(') !== false, 'the action opens it');
	pg_assert_true(in_array('ai_site_add', pg_page_cache_panel_sub_actions()['designer']['clean'], true), 'it writes no page');

	$core = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_true(strpos($core, "_pgApiPost('ai_site_add', { add: Object.assign({}, it.add, { held: held }) })") !== false, 'the Studio asks for each, with the kit pages it holds');
	pg_assert_true(strpos($core, 'var added = _sdAiSiteAll(bound.rest.filter(isSite));') !== false, 'from the Apply\'s places');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
	pg_assert_true(strpos($source, '!in_array($name, pg_design_ai_site_op_names(), true)') !== false, 'added without reading the page first');
}
