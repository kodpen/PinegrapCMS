<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what My Account shows of a member although the page has no place
 * for it: the subscriptions and the store credit under the orders of a
 * designed page (pg_acct_unplaced_html(), pg_acct_place_bought_access()), and
 * the subscriptions on the classic page, whatever layout draws it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/my_account_orders.php');
pg_widget_load('account');

function _test_maps_section($name)
{
	return array('type' => 'semantic', 'props' => array('tag' => 'div', '_bindings' => array('section' => $name)), 'children' => array());
}

function _test_maps_root($children)
{
	return array('type' => 'root', 'props' => array(), 'children' => $children);
}

function _test_maps_html($tree, $subscriptions, $credit = '', $note = '', $bought = '')
{
	return pg_acct_unplaced_html($tree, array('subscriptions' => $subscriptions, 'store_credit' => $credit), $note, $bought);
}

function test_maps_a_saved_layout_gets_what_it_names_nowhere()
{
	$tree = _test_maps_root(array(_test_maps_section('order_history'), _test_maps_section('tickets')));

	pg_assert_same('', _test_maps_html($tree, ''), 'nothing to show');
	$html = _test_maps_html($tree, '<p>rows</p>', '<p>45</p>', '50 < 60', '<p>access</p>');
	pg_assert_contains(h(lang('My Subscriptions')) . '</h2><div class="small text-muted mb-2">50 &lt; 60</div><p>rows</p>', $html, 'the heading, the sentence of a cut list, the section');
	pg_assert_contains(h(lang('Store credit')) . '</h2><p>45</p>', $html);
	pg_assert_true(strpos($html, 'rows') < strpos($html, 'access') && strpos($html, 'access') < strpos($html, '45'), 'subscriptions, bought access, store credit');

	pg_assert_true(pg_acct_place_bought_access($tree, $html));
	pg_assert_same(3, count($tree['children']));
	pg_assert_same($html, $tree['children'][1]['props']['html'], 'under the orders');
}

function test_maps_a_page_with_a_place_keeps_it()
{
	$orders = _test_maps_section('order_history');
	$list = array('type' => 'loop_area', 'props' => array('source' => 'account.subscriptions'), 'children' => array());
	$box = array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array($list));

	pg_assert_same('', _test_maps_html(_test_maps_root(array($orders, _test_maps_section('subscriptions'))), '<p>rows</p>'), 'the section');
	pg_assert_same('', _test_maps_html(_test_maps_root(array($orders, $box)), '<p>rows</p>'), 'opened into elements');
	pg_assert_same('', _test_maps_html(_test_maps_root(array($orders, _test_maps_section('store_credit'))), '', '<p>45</p>'), 'the store credit');

	// Words, a link or a condition about them are no way to cancel one.
	$only_said = array('type' => 'semantic', 'props' => array('tag' => 'a', 'text' => 'subscriptions', 'href' => '/subscriptions',
		'_bindings' => array('eo_visible_if' => 'has_subscriptions')), 'children' => array());
	pg_assert_contains('rows', _test_maps_html(_test_maps_root(array($orders, $only_said)), '<p>rows</p>'), 'only spoken of');
}

function test_maps_a_greeting_in_a_header_gets_nothing()
{
	$tree = $before = _test_maps_root(array(array('type' => 'semantic', 'props' => array('tag' => 'span', 'text' => 'Hi'), 'children' => array())));
	pg_assert_false(pg_acct_place_bought_access($tree, _test_maps_html($tree, '<p>rows</p>')));
	pg_assert_same($before, $tree);
}

// Every shipped design: its My Account page names the subscriptions or takes
// them, never both, and no account widget in a shared part takes them.
function test_maps_every_design_shows_them_once()
{
	$named = array();
	$placed = array();
	$faults = array();
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$id = basename($file, '.php');
		foreach (_tpl_threads_tpl($id)['widgets'] as $key => $widget) {
			if (($widget['config']['regionType'] ?? '') !== 'my_account' || !is_array($widget['tree'] ?? null)) continue;
			$tree = $widget['tree'];
			if (pg_acct_names_subscriptions($tree)) {
				$named[$id] = true;
				if (_test_maps_html($tree, '<p>rows</p>') !== '') $faults[] = $id . ' ' . $key . ': twice';
			} elseif (pg_acct_place_bought_access($tree, _test_maps_html($tree, '<p>rows</p>'))) {
				$placed[$id] = true;
			} else {
				$faults[] = $id . ' ' . $key . ': nowhere';
			}
		}
	}
	pg_assert_same(array(), $faults);
	pg_assert_true(count($named) >= 10 && isset($placed['pinegrap-store'], $placed['pinegrap-bookshop'], $placed['pinegrap-boutique'], $placed['hello-pinegrap']),
		'designs of both kinds were read: ' . count($named) . ' and ' . count($placed));
}

function test_maps_the_classic_page_in_every_layout()
{
	pg_assert_same('', pg_my_account_subscriptions_block(''), 'no subscription, no heading');
	$block = pg_my_account_subscriptions_block('<p>rows</p>');
	pg_assert_contains(h(lang('My Subscriptions')), $block);
	pg_assert_contains('<p>rows</p>', $block);

	$starter = (string) file_get_contents(PG_FUNCTIONS_DIR . '/data/backups/english_default/layouts/971.php');
	pg_assert_same($block, pg_my_account_subscriptions_under('<p>rows</p>', $starter), 'a layout of the site\'s own gets the block');
	pg_assert_same('', pg_my_account_subscriptions_under('<p>rows</p>', ''), 'a shipped layout prints it itself');
	pg_assert_same('', pg_my_account_subscriptions_under('<p>rows</p>', '<?=$subscriptions_html?>'), 'the file decides');
	pg_assert_same('', pg_my_account_subscriptions_under('', $starter));

	foreach (array('my_account.php', 'my_account_system.php') as $layout) {
		pg_assert_contains('<?php if (!empty($subscriptions_html)): ?>', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/templates/' . $layout), $layout);
	}
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_my_account.php');
	pg_assert_contains("if (pg_shop_part_open('subscriptions') && empty(\$render_context['email'])) {", $page, 'never in an e-mail');
	pg_assert_contains('pg_acct_subscriptions_view(USER_ID, ', $page, 'the rows of the signed-in member');
}
