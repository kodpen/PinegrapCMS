<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the feature pages a new design gets whatever its start
 * (includes/fn/feature_pages.php): which page types a start leaves without a
 * page, with the shop on and off, which hello-pinegrap pages stand in for
 * them, how they are cut out of the template and framed in the new design,
 * and what my_account.php answers on a site without the page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The account and search types always, the shop's three only with the shop.
function test_feature_page_types()
{
	$off = pg_feature_page_types(false);
	foreach (array('login', 'registration entrance', 'my account', 'forgot password', 'set password', 'change password', 'search results') as $type) {
		pg_assert_true(in_array($type, $off, true), $type . ' is a feature page');
	}
	foreach (array('shopping cart', 'express order', 'view order', 'update address book') as $type) {
		pg_assert_true(!in_array($type, $off, true), $type . ' is not one without the shop');
		pg_assert_true(in_array($type, pg_feature_page_types(true), true), $type . ' is one with the shop');
	}
}

// A template start carries its own widgets' types; every other start none.
function test_feature_pages_start_types()
{
	$tpl = array('widgets' => array(
		'a' => array('config' => array('regionType' => 'login_form')),
		'b' => array('config' => array('regionType' => 'my_account')),
		'c' => array('config' => array('regionType' => 'shopping_cart'), 'requires' => 'ecommerce'),
		'd' => array('config' => array('regionType' => 'custom_form')),
	));
	$types = pg_feature_pages_start_types('template', $tpl);
	sort($types);
	pg_assert_same(array('login', 'my account', 'shopping cart'), $types);
	foreach (array('blank', 'describe', 'figma', 'canva', 'document', 'zip', 'paste') as $start) {
		pg_assert_same(array(), pg_feature_pages_start_types($start, $tpl), $start . ' writes no feature page');
	}
	pg_assert_same(array(), pg_feature_pages_start_types('template', null), 'no template, nothing');
}

// What a start leaves without a page: every feature type a blank site lacks
// on any start but a whole template, the shop's only with the shop, and
// nothing the site already has (a classic starter site, an earlier design).
function test_feature_pages_left_each_start()
{
	$all_types = array();
	foreach (pg_sw_page_type_widgets() as $type => $kind) $all_types[] = $type;
	$whole = array('widgets' => array());
	foreach (pg_sw_page_type_widgets() as $type => $kind) $whole['widgets'][$kind] = array('config' => array('regionType' => $kind));
	foreach (array(false, true) as $shop) {
		foreach (array('blank', 'describe', 'figma', 'canva', 'document', 'zip', 'paste') as $start) {
			pg_assert_same(pg_feature_page_types($shop), pg_feature_pages_left(array(), pg_feature_pages_start_types($start, $whole), $shop), $start . ($shop ? ' with' : ' without') . ' the shop');
		}
		pg_assert_same(array(), pg_feature_pages_left(array(), pg_feature_pages_start_types('template', $whole), $shop), 'a template with every page leaves none');
		pg_assert_same(array(), pg_feature_pages_left($all_types, array(), $shop), 'a site that has them all gets none');
	}
	pg_assert_same(array('shopping cart', 'express order', 'view order', 'update address book'),
		pg_feature_pages_left(pg_feature_page_types(false), array(), true), 'a template without shop pages leaves the shop\'s');
	$left = pg_feature_pages_left(array('login', 'search results'), array('my account'), false);
	pg_assert_true(!in_array('login', $left, true) && !in_array('my account', $left, true) && !in_array('search results', $left, true), 'the site\'s and the start\'s count');
	pg_assert_true(in_array('registration entrance', $left, true), 'the rest is left');
}

// Each type to the hello-pinegrap page that stands in for it, in the
// template's order, a type without one dropped.
function test_feature_pages_template_keys()
{
	pg_assert_same(array('login', 'my_account'), pg_feature_pages_template_keys(array('my account', 'login', 'calendar view')));
	pg_assert_same(array('cart', 'checkout', 'order'), pg_feature_pages_template_keys(array('view order', 'express order', 'shopping cart')));
	pg_assert_same('search', pg_feature_pages_template_key('search results'));
	pg_assert_same('register', pg_feature_pages_template_key('registration entrance'));
	pg_assert_same('', pg_feature_pages_template_key('photo gallery'));
}

// A link to a template page that is not written goes, the card it is
// included; a link to a written page and any other link stay.
function test_feature_pages_prune()
{
	$tree = array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'a', 'href' => '{{page:inbox}}'), 'children' => array(
			array('type' => 'content', 'props' => array('text' => 'Inbox'), 'children' => array()),
		)),
		array('type' => 'semantic', 'props' => array('tag' => 'a', 'href' => '{{page:login}}'), 'children' => array()),
		array('type' => 'content', 'props' => array('contentType' => 'link', 'href' => '#', '_bindings' => array('href' => '__profile_url')), 'children' => array()),
		array('type' => 'content', 'props' => array('contentType' => 'link', 'href' => '{{tab:staff}}'), 'children' => array()),
	));
	$out = pg_feature_pages_prune($tree, array('login'));
	pg_assert_same(2, count($out['children']));
	pg_assert_same('{{page:login}}', $out['children'][0]['props']['href']);
	pg_assert_same('#', $out['children'][1]['props']['href']);
}

// The new design's frame: its header and footer around the page's content,
// the root's classes kept; a design without them gets the content alone.
function test_feature_pages_frame()
{
	$design = array('type' => 'root', 'props' => array('cssClass' => 'd-flex'), 'children' => array(
		array('_id' => 'sd_1', 'type' => 'shared_ref', 'props' => array('sharedId' => 7), 'children' => array(array('type' => 'content'))),
		array('_id' => 'sd_2', 'type' => 'semantic', 'props' => array('tag' => 'nav'), 'children' => array()),
		array('_id' => 'sd_3', 'type' => 'semantic', 'props' => array('tag' => 'section'), 'children' => array()),
		array('_id' => 'sd_4', 'type' => 'shared_ref', 'props' => array('sharedId' => 8), 'children' => array()),
		array('_id' => 'sd_5', 'type' => 'semantic', 'props' => array('tag' => 'footer'), 'children' => array()),
	));
	$frame = pg_feature_pages_frame($design);
	pg_assert_same(2, count($frame['before']));
	pg_assert_same(2, count($frame['after']));
	pg_assert_same(array(), $frame['before'][0]['children'], 'a shared part keeps no children');
	pg_assert_true(!isset($frame['before'][0]['_id']), 'copies get ids of their own');
	$content = array(array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array()));
	$tree = pg_feature_pages_framed_tree($frame, $content);
	pg_assert_same('root', $tree['type']);
	pg_assert_same('d-flex', $tree['props']['cssClass']);
	pg_assert_same(5, count($tree['children']));
	pg_assert_same('main', $tree['children'][2]['props']['tag']);
	pg_assert_same($content, $tree['children'][2]['children']);

	$bare = pg_feature_pages_framed_tree(pg_feature_pages_frame(null), $content);
	pg_assert_same(1, count($bare['children']));
	pg_assert_same('main', $bare['children'][0]['props']['tag']);
	$all_main = pg_feature_pages_frame(array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'header'), 'children' => array()),
	)));
	pg_assert_same(1, count($all_main['before']), 'a header alone is still the frame');
	pg_assert_same(0, count($all_main['after']));
}

// my_account.php: the page when there is one; else a signed-out visitor
// signs in and comes back, a signed-in member gets the built-in screen.
function test_my_account_answer()
{
	pg_assert_same(array('go' => '/my-account'), pg_my_account_answer('/my-account', false, '/login'));
	pg_assert_same(array('go' => '/my-account'), pg_my_account_answer('/my-account', true, '/login'));
	pg_assert_same(array('go' => '/login'), pg_my_account_answer(false, false, '/login'));
	pg_assert_same(array('screen' => true), pg_my_account_answer(false, true, '/login'));
	pg_assert_same(array('screen' => true), pg_my_account_answer('', true, ''));
}
