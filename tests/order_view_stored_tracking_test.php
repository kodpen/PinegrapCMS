<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_ov_stamp_tracking_block() in includes/fn/widgets.php: the old
 * default "Shipment Tracking" block of a stored order view shows the parcel
 * numbers without a known carrier; a block somebody changed stays as it is.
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

// A stored order view with the block every release shipped, in a card beside
// the shipping method.
function _order_view_stored_tracking_tree()
{
	return array('type' => 'container', 'props' => array(), 'children' => array(
		array('type' => 'content', 'props' => array('contentType' => 'paragraph', 'text' => 'Standard', '_bindings' => array('text' => '__shipping_method')), 'children' => array()),
		array('type' => 'semantic', 'props' => array('tag' => 'div', 'customName' => 'Shipment Tracking', '_bindings' => array('eo_visible_if' => 'has_tracking_link')), 'children' => array(
			array('type' => 'content', 'props' => array('contentType' => 'paragraph', 'text' => 'Tracking number', 'cssClass' => 'text-muted small mb-1'), 'children' => array()),
			array('type' => 'content', 'props' => array('contentType' => 'paragraph', 'text' => 'TRK-000123', 'cssClass' => 'font-monospace small mb-2', '_bindings' => array('text' => '__tracking_code')), 'children' => array()),
			array('type' => 'content', 'props' => array('contentType' => 'link', 'text' => 'Track the Shipment', 'href' => '#', 'cssClass' => 'btn btn-sm btn-outline-primary',
				'_attrs' => array(array('name' => 'target', 'value' => '_blank'), array('name' => 'rel', 'value' => 'noopener')),
				'_bindings' => array('href' => '__tracking_link', 'text' => '__tracking_company_name')), 'children' => array()),
		)),
	));
}

// The tracking tokens left in the tree with these flags, in order.
function _order_view_stored_tracking_tokens($tree, $code, $link)
{
	_eo_apply_visibility_bindings($tree, array('has_tracking_code' => $code, 'has_tracking_link' => $link));
	preg_match_all('/"(?:text|href)":"(__tracking_[a-z_]+)"/', json_encode($tree), $m);
	return $m[1];
}

function _order_view_stored_tracking_kept($tree, $message)
{
	$before = $tree;
	pg_ov_stamp_tracking_block($tree);
	pg_assert_same($before, $tree, $message);
}

function test_order_view_stored_tracking_old_default()
{
	$tree = _order_view_stored_tracking_tree();
	$before = $tree;
	pg_ov_stamp_tracking_block($tree);
	pg_assert_same(array('__tracking_codes'), _order_view_stored_tracking_tokens($tree, true, false), 'an unknown carrier: the numbers, no link');
	pg_assert_same(array('__tracking_codes', '__tracking_link', '__tracking_company_name'), _order_view_stored_tracking_tokens($tree, true, true), 'a known carrier: the numbers and the link');
	pg_assert_same(array(), _order_view_stored_tracking_tokens($tree, false, false), 'no parcel: no block');
	pg_assert_same($before['children'][0], $tree['children'][0], 'the node beside it');

	$again = $tree;
	pg_ov_stamp_tracking_block($again);
	pg_assert_same($tree, $again, 'a second run changes nothing');
}

// Words, classes, a missing label and a link with its own words are still the block.
function test_order_view_stored_tracking_own_words()
{
	$tree = _order_view_stored_tracking_tree();
	$tree['children'][1]['props']['cssClass'] = 'mt-3';
	$tree['children'][1]['children'][2]['props']['text'] = 'Follow my parcel';
	unset($tree['children'][1]['children'][2]['props']['_bindings']['text']);
	array_shift($tree['children'][1]['children']);
	pg_ov_stamp_tracking_block($tree);
	pg_assert_same(array('__tracking_codes'), _order_view_stored_tracking_tokens($tree, true, false), 'an unknown carrier');
	pg_assert_same(array('__tracking_codes', '__tracking_link'), _order_view_stored_tracking_tokens($tree, true, true), 'a known carrier');
	pg_assert_same('mt-3', $tree['children'][1]['props']['cssClass']);
}

function test_order_view_stored_tracking_new_block_kept()
{
	$tree = _order_view_stored_tracking_tree();
	pg_ov_stamp_tracking_block($tree);
	_order_view_stored_tracking_kept($tree, 'the block of today');

	$tree['children'][] = _order_view_stored_tracking_tree()['children'][1];
	_order_view_stored_tracking_kept($tree, 'an old block in a tree that holds the new one');
}

function test_order_view_stored_tracking_changed_block_kept()
{
	$set = function ($change) {
		$tree = _order_view_stored_tracking_tree();
		$change($tree['children'][1]);
		return $tree;
	};
	_order_view_stored_tracking_kept($set(function (&$b) { $b['props']['_bindings']['eo_visible_if'] = 'has_shipping'; }), 'another condition');
	_order_view_stored_tracking_kept($set(function (&$b) { unset($b['props']['_bindings']); }), 'no condition');
	_order_view_stored_tracking_kept($set(function (&$b) { $b['props']['_bindings']['show_if'] = '__tracking_link'; }), 'a second condition');
	_order_view_stored_tracking_kept($set(function (&$b) { $b['children'][0]['props']['_bindings'] = array('text' => '__shipping_method'); }), 'another token');
	_order_view_stored_tracking_kept($set(function (&$b) { $b['children'][0]['props']['text'] = 'Order ^^__order_number^^'; }), 'a token inside a text');
	_order_view_stored_tracking_kept($set(function (&$b) { $b['children'][1]['props']['_bindings']['title'] = '__tracking_link'; }), 'a second binding on the number');
	_order_view_stored_tracking_kept($set(function (&$b) { $b['children'][1]['props']['_bindParams'] = array('text' => array('max' => 5)); }), 'a setting of the binding');
	_order_view_stored_tracking_kept($set(function (&$b) { $b['children'] = array_reverse($b['children']); }), 'another order');
	_order_view_stored_tracking_kept($set(function (&$b) { array_pop($b['children']); }), 'no link');
	_order_view_stored_tracking_kept($set(function (&$b) { array_splice($b['children'], 1, 1); }), 'no number');
	_order_view_stored_tracking_kept($set(function (&$b) { $b['children'][] = $b['children'][0]; }), 'a part after the link');
	_order_view_stored_tracking_kept($set(function (&$b) { $b['children'][1] = array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array($b['children'][1])); }), 'the number inside a box');
}

function test_order_view_stored_tracking_no_block()
{
	$tree = _order_view_stored_tracking_tree();
	array_pop($tree['children']);
	_order_view_stored_tracking_kept($tree, 'a tree with no tracking block');
	_order_view_stored_tracking_kept(array(), 'an empty tree');
	_order_view_stored_tracking_kept(null, 'no tree');
}

// Run beside the other two stamps, before the conditions are applied.
function test_order_view_stored_tracking_wiring()
{
	pg_assert_contains("pg_ov_stamp_payment_card(\$tree_decoded);\n    pg_ov_stamp_tracking_block(\$tree_decoded);\n    pg_ov_stamp_surcharge_row(\$tree_decoded);",
		pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/fn/widgets.php'));
}
