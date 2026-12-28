<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the link back to My Account and to the staff page on the pages of
 * the shipped design templates (includes/fn/design_template_way_back.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_way_back.php');

// The links back under $node: address, words and whether they stand under the
// condition of a signed-in visitor.
function _design_template_way_back_found($node, $signed_in = false)
{
	$props = $node['props'] ?? array();
	$signed_in = $signed_in || ((($props['_bindings']['show_if'] ?? '') === '__visit_signed_in') && (($props['_bindParams']['show_if']['op'] ?? '') === 'not_empty'));
	$out = array();

	if (in_array($props['text'] ?? '', array('Back to my account', 'Back to the staff page'), true)) {
		$out[] = array($props['href'], $props['text'], $signed_in);
	}

	foreach ($node['children'] ?? array() as $child) {
		$out = array_merge($out, _design_template_way_back_found($child, $signed_in));
	}

	return $out;
}

function test_design_template_way_back_every_template()
{
	$account = array('{{page:my_account}}', 'Back to my account', false);
	$member = array('{{page:my_account}}', 'Back to my account', true);
	$staff = array('{{page:staff}}', 'Back to the staff page', false);
	$read = 0;

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$tpl = _pg_tpl_include($file);

		if (!is_array($tpl) || empty($tpl['pages'])) {
			continue;
		}

		$read++;
		$name = basename($file, '.php');
		$targets = pg_design_template_way_back_targets($tpl);
		$tpl = pg_design_template_way_back($tpl);
		$expected = array('inbox' => $account, 'staff' => $account, 'staff_entry' => $staff, 'favourites' => $member, 'order' => $member);

		foreach ($tpl['pages'] as $page) {
			$key = $page['key'];
			$found = _design_template_way_back_found($page['tree']);

			pg_assert_same(isset($targets[$key]) ? 1 : 0, count($found), "$name, $key: one link back, or none");

			if (isset($expected[$key])) {
				pg_assert_same(array($expected[$key]), $found, "$name, $key");
			}

			if (in_array($key, array('my_account', 'conversation', 'profile', 'home', 'contact'), true)) {
				pg_assert_same(array(), $found, "$name, $key: no link of this kind");
			}
		}

		unset($tpl);
		gc_collect_cycles();
	}

	pg_assert_true($read > 50, 'the shipped templates were read');
	pg_assert_contains('pg_design_template_way_back($tpl)', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/designer.php'));
}

function test_design_template_way_back_targets()
{
	$link = function ($key) { return array('type' => 'content', 'props' => array('href' => '{{page:' . $key . '}}'), 'children' => array()); };
	$page = function ($key, $folder, $children = array()) { return array('key' => $key, 'folder' => $folder, 'tree' => array('type' => 'root', 'props' => array(), 'children' => $children)); };
	$tpl = array(
		'widgets' => array(
			'my_account' => array('tree' => array('type' => 'root', 'children' => array($link('inbox'), $link('shop'), $link('gone')))),
			'invoices'   => array('tree' => 'starter'),
		),
		'shared' => array(
			'staff_bar' => array('tree' => array('type' => 'root', 'children' => array($link('staff'), $link('inbox'), $link('post_new')))),
			'header'    => array('tree' => array('type' => 'root', 'children' => array($link('members')))),
		),
		'pages' => array(
			$page('shop', 'public'),
			$page('inbox', 'registration'),
			$page('members', 'registration'),
			$page('post_new', 'private'),
			$page('staff_entry', 'private'),
			$page('my_account', 'registration', array(
				array('type' => 'shared_ref', 'props' => array('templateShared' => 'header')),
				array('type' => 'shared_ref', 'props' => array('templateWidget' => 'my_account')),
				array('type' => 'shared_ref', 'props' => array('templateWidget' => 'invoices')),
			)),
			$page('staff', 'private', array(array('type' => 'shared_ref', 'props' => array('templateShared' => 'staff_bar')))),
		),
	);

	pg_assert_same(array('inbox' => 'my_account', 'staff' => 'my_account', 'post_new' => 'staff', 'staff_entry' => 'staff'), pg_design_template_way_back_targets($tpl));
}

function test_design_template_way_back_place()
{
	$main = function ($children) { return array('type' => 'root', 'props' => array(), 'children' => array(array('type' => 'semantic', 'props' => array('tag' => 'main'), 'children' => $children), array('type' => 'shared_ref', 'props' => array('templateShared' => 'footer'), 'children' => array()))); };
	$widget = array('type' => 'shared_ref', 'props' => array('templateWidget' => 'list'), 'children' => array());
	$line = pg_design_template_way_back_line('my_account', true);

	$tree = $main(array(array('type' => 'semantic', 'props' => array('tag' => 'section'), 'children' => array(array('type' => 'container', 'props' => array(), 'children' => array($widget))))));
	pg_assert_true(pg_design_template_way_back_insert($tree, $line));
	pg_assert_same(array($widget, $line), $tree['children'][0]['children'][0]['children'][0]['children'], 'at the end of the last container');

	$tree = $main(array($widget));
	pg_assert_true(pg_design_template_way_back_insert($tree, $line));
	$own = $tree['children'][0]['children'][1];
	pg_assert_same('container', $own['type'], 'in a container of its own after a widget');
	pg_assert_same(array('show_if' => '__visit_signed_in'), $own['props']['_bindings'], 'no empty space for a signed-out visitor');
	pg_assert_same('text-center mt-3 small', $own['children'][0]['props']['cssClass']);
	pg_assert_false(isset($own['children'][0]['props']['_bindings']), 'one condition, on the container');

	$tree = array('type' => 'root', 'props' => array(), 'children' => array($widget));
	pg_assert_false(pg_design_template_way_back_insert($tree, $line), 'no main, no link');
}
