<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the gym, magazine, charity and travel templates place of
 * the system's features (includes/design_templates/pinegrap-gym.php,
 * pinegrap-magazine.php, pinegrap-charity.php, pinegrap-travel.php): every
 * own product card prints the reference price line under the price, the shop
 * is switched on by Publish, and the products each one sells beside its
 * plans.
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

function test_design_template_member_gift_shop_is_switched_on()
{
	foreach (array('pinegrap-gym', 'pinegrap-magazine', 'pinegrap-charity', 'pinegrap-travel') as $id) {
		pg_assert_true(in_array('commerce', pg_design_template_features(_tpl_threads_tpl($id)), true), "$id: Publish switches the shop on");
	}
}

// Every price of an own listing has, in the same box, a line that is left
// out while the product has no reference price.
function test_design_template_member_gift_cards_show_the_reference_price()
{
	foreach (array('pinegrap-gym', 'pinegrap-magazine', 'pinegrap-charity', 'pinegrap-travel') as $id) {
		$tpl = _tpl_threads_tpl($id);
		$cards = 0;
		foreach ($tpl['widgets'] as $key => $w) {
			if (!is_array($w['tree']) || !isset($w['config']['regionType']) || $w['config']['regionType'] !== 'catalog_listing') continue;
			$prices = 0;
			foreach (_tpl_threads_nodes($w['tree']) as $box) {
				if (_tpl_threads_binding($box, 'text') === '__price_formatted') $prices++;
				$kids = isset($box['children']) && is_array($box['children']) ? $box['children'] : array();
				if (count($kids) !== 2 || _tpl_threads_binding($kids[0], 'text') !== '__price_formatted') continue;
				if (empty($kids[1]['children']) || count($kids[1]['children']) !== 2) continue;
				$cards++;
				pg_assert_contains('pg-hide-if-empty', $kids[1]['props']['cssClass'], "$id $key: the line goes when empty");
				pg_assert_same(array('__reference_label', '__reference_price'), array(
					_tpl_threads_binding($kids[1]['children'][0], 'text'),
					_tpl_threads_binding($kids[1]['children'][1], 'text'),
				), "$id $key: the label, then the amount");
			}
			pg_assert_same($prices, substr_count(json_encode($w['tree']), '"__reference_price"'), "$id $key: a reference line beside every price");
		}
		pg_assert_true($cards >= 1, "$id: its own cards carry the line");
	}
}
