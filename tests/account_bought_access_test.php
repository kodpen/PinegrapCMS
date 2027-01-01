<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the access a member bought in the designed My Account widget
 * (includes/fn/widgets_account.php): the list, and where it stands in a tree
 * that has no element for it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_account.php');

function account_bought_access_test_el($class, $children = array(), $props = array())
{
	return array('type' => 'semantic', 'props' => $props + array('tag' => 'div', 'cssClass' => $class), 'children' => $children);
}

function account_bought_access_test_loop($source = '')
{
	return array('type' => 'loop_area', 'props' => ($source === '') ? array() : array('source' => $source), 'children' => array());
}

// The tree's shape after the list took its place: [class children], L for
// the submissions list, O for the list of orders, * for the bought access.
function account_bought_access_test_shape($children)
{
	$tree = array('type' => 'root', 'props' => array(), 'children' => $children);
	$placed = pg_acct_place_bought_access($tree, '<b>bought</b>');
	$draw = function ($node) use (&$draw) {
		if ($node['type'] === 'loop_area') {
			return isset($node['props']['source']) ? 'O' : 'L';
		}
		if ($node['type'] === 'content') {
			return ($node['props']['html'] === '<b>bought</b>') ? '*' : '?';
		}
		return '[' . trim(($node['props']['cssClass'] ?? '') . ' ' . implode(' ', array_map($draw, $node['children']))) . ']';
	};

	return ($placed ? 'yes ' : 'no ') . $draw($tree);
}

function test_account_bought_access_list()
{
	pg_assert_same('', pg_acct_bought_access_html(array()), 'nothing bought, no heading');

	$html = pg_acct_bought_access_html(array(
		array('name' => 'Course <A>', 'until' => '1/2/2027', 'ended' => false),
		array('name' => 'Course B', 'until' => '1/2/2026', 'ended' => true),
		array('name' => 'Course C', 'until' => '', 'ended' => false)));

	pg_assert_contains(h(lang('Purchased Access')), $html);
	pg_assert_contains('Course &lt;A&gt;', $html);
	pg_assert_contains(h(lang(array('string' => 'Open until {var:1}', 'vars' => array('1/2/2027')))), $html);
	pg_assert_contains(h(lang(array('string' => 'Ended on {var:1}', 'vars' => array('1/2/2026')))), $html);
	pg_assert_contains(h(lang('No end date')), $html);
}

function test_account_bought_access_stands_after_the_orders()
{
	$history = account_bought_access_test_el('history', array(), array('_bindings' => array('section' => 'order_history')));
	$opened = account_bought_access_test_el('list-group', array(account_bought_access_test_loop('account.orders')));

	pg_assert_same('yes [[col [head] [history] * [foot]] L]', account_bought_access_test_shape(array(
		account_bought_access_test_el('col', array(account_bought_access_test_el('head'), $history, account_bought_access_test_el('foot'))),
		account_bought_access_test_loop())), 'the section');
	pg_assert_same('yes [[mb-4 [head] [list-group O] *] L]', account_bought_access_test_shape(array(
		account_bought_access_test_el('mb-4', array(account_bought_access_test_el('head'), $opened)),
		account_bought_access_test_loop())), 'the opened list');
	pg_assert_same('yes [[card [when [list-group O]] *]]', account_bought_access_test_shape(array(
		account_bought_access_test_el('card', array(account_bought_access_test_el('when', array($opened), array('_bindings' => array('eo_visible_if' => 'has_orders'))))))), 'outside a condition');
	pg_assert_same('yes [[responsive [t [b O]] *]]', account_bought_access_test_shape(array(
		account_bought_access_test_el('responsive', array(account_bought_access_test_el('t', array(
			account_bought_access_test_el('b', array(account_bought_access_test_loop('account.orders')), array('tag' => 'tbody'))), array('tag' => 'table')))))), 'outside a table');
	pg_assert_same('yes [O *]', account_bought_access_test_shape(array(account_bought_access_test_loop('account.orders'))), 'a bare list');
	pg_assert_same('yes [[when [head] [history]] * L]', account_bought_access_test_shape(array(
		account_bought_access_test_el('when', array(account_bought_access_test_el('head'), $history), array('_bindings' => array('eo_visible_if' => 'has_orders'))),
		account_bought_access_test_loop())), 'the section in a box shown with orders alone');
}

function test_account_bought_access_without_an_order_history()
{
	$menu = account_bought_access_test_el('menu', array(), array('_bindings' => array('href' => '__change_password_url')));

	pg_assert_same('yes [[container [menu] * L]]', account_bought_access_test_shape(array(
		account_bought_access_test_el('container', array($menu, account_bought_access_test_loop())))), 'an account page');
	pg_assert_same('no [[hello] L]', account_bought_access_test_shape(array(
		account_bought_access_test_el('hello'), account_bought_access_test_loop())), 'a greeting in a header');
}

// Only a signed-in member reads it, and only their own.
function test_account_bought_access_wiring()
{
	$body = pg_test_function_source('_render_system_widget_my_account');
	$place = strpos($body, 'pg_acct_bought_access_html(pg_order_access_bought($viewer[\'id\'], date(\'Y-m-d\')))));');

	pg_assert_true($place !== false, 'the member\'s own rows');
	pg_assert_true($place < strpos($body, 'pg_cf_apply_section_bindings('), 'before an empty order history is dropped');
	pg_assert_contains("if (\$logged_in && \$viewer['id'] > 0) {", $body, 'nobody else');
}
