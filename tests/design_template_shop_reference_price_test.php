<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the shop templates' own product cards and links
 * (includes/design_templates/pinegrap-store.php, pinegrap-boutique.php,
 * pinegrap-bookshop.php, hello-pinegrap.php): every own card prints the
 * reference price line under the price, in a box that is left out when the
 * product has none; the footer links the guest parcel lookup; the store
 * sells gift cards.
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

// The address of the guest parcel lookup as the templates write it.
function _test_shop_reference_track_url()
{
	return (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : 'pinegrap') . '/track_shipment.php';
}

// Every node bound to the price is followed, in the same box, by a hidden-
// when-empty line holding the reference label and the reference price; the
// box is the price's parent.
function test_design_template_shop_cards_show_the_reference_price()
{
	foreach (array('pinegrap-store' => 3, 'pinegrap-boutique' => 5, 'pinegrap-bookshop' => 3) as $id => $min_cards) {
		$tpl = _tpl_threads_tpl($id);
		$cards = 0;
		foreach ($tpl['widgets'] as $key => $w) {
			if (!is_array($w['tree']) || !isset($w['config']['regionType']) || $w['config']['regionType'] !== 'catalog_listing') {
				continue;
			}
			foreach (_tpl_threads_nodes($w['tree']) as $box) {
				$kids = isset($box['children']) && is_array($box['children']) ? $box['children'] : array();
				if (count($kids) !== 2 || _tpl_threads_binding($kids[0], 'text') !== '__price_formatted') {
					continue;
				}
				$cards++;
				$line = $kids[1];
				pg_assert_contains('pg-hide-if-empty', $line['props']['cssClass'], "$id $key: the line goes when empty");
				pg_assert_same(array('__reference_label', '__reference_price'), array(
					_tpl_threads_binding($line['children'][0], 'text'),
					_tpl_threads_binding($line['children'][1], 'text'),
				), "$id $key: the label, then the amount");
			}
			// No price outside such a box.
			$prices = 0;
			foreach (_tpl_threads_nodes($w['tree']) as $n) {
				if (_tpl_threads_binding($n, 'text') === '__price_formatted') $prices++;
			}
			$refs = substr_count(json_encode($w['tree']), '"__reference_price"');
			pg_assert_same($prices, $refs, "$id $key: a reference line beside every price");
		}
		pg_assert_true($cards >= $min_cards, "$id: its own cards carry the line ($cards)");
		pg_assert_true(version_compare($tpl['version'], $id === 'pinegrap-bookshop' ? '1.6.0' : '1.5.0', '>='), "$id: the version moved");
	}
}

// The footer of every shop template links the guest parcel lookup; Hello
// only with the shop on (checked without it in design_template_hello_test).
function test_design_template_shop_footer_links_parcel_lookup()
{
	$url = json_encode(_test_shop_reference_track_url());
	foreach (array('pinegrap-store', 'pinegrap-boutique', 'pinegrap-bookshop', 'hello-pinegrap') as $id) {
		$tpl = _tpl_threads_tpl($id);
		$footer = json_encode($tpl['shared']['footer']['tree']);
		pg_assert_contains('"href":' . $url, $footer, "$id: the footer links the lookup");
		pg_assert_contains(json_encode(lang('Track Your Shipment')), $footer, "$id: named as the page is");
		pg_assert_true(in_array('commerce', pg_design_template_features($tpl), true) || $id === 'hello-pinegrap', "$id: Publish switches the shop on");
	}
	pg_assert_true(version_compare(_tpl_threads_tpl('hello-pinegrap')['version'], '2.8.0', '>='), 'hello: the version moved');
}

// The store's gift cards: a group under the store, two gift card products
// with the e-mail that carries the code, linked from the footer.
function test_design_template_store_gift_cards()
{
	$tpl = _tpl_threads_tpl('pinegrap-store');
	$group = $tpl['catalog']['groups']['gift_cards'];
	pg_assert_same('store', $group['parent']);
	pg_assert_same(2, count($group['products']));
	foreach ($group['products'] as $p) {
		$cols = _pg_tpl_gift_card_columns($p);
		pg_assert_same('1', $cols['gift_card'], $p['sku'] . ': a gift card');
		pg_assert_contains('^^code^^', $p['gift_card']['body'], $p['sku'] . ': the e-mail gives the code');
		pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-store/' . $p['image']), $p['sku'] . ': its picture ships');
	}
	pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-store/' . $group['image']), 'the group picture ships');
	pg_assert_contains('{{product_group_path:gift_cards}}', json_encode($tpl['shared']['footer']['tree']), 'the footer links the group');
}
