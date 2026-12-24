<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The price a new ERP sales line starts with is the one the shop charges the
 * same account: erp_storefront_line_product() (includes/erp/storefront.php)
 * settles the account's terms and the campaign of the product the line
 * editor is given, by erp_storefront_price()'s rule. The line's figure is
 * read here the way the editor fills it (pickFigures() in
 * assets/js/erp_invoice_editor.js).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/storefront.php');

function erp_line_price_test_product($list, $terms, $offer_rate = 0)
{
	return array(
		'id' => 7,
		'price' => $list,
		'offer' => ($offer_rate > 0) ? array('id' => 4, 'code' => '', 'rate' => $offer_rate, 'label' => '') : null,
		'account_terms' => $terms,
	);
}

function erp_line_price_test_terms($price, $rate = 0.0, $source = 'product')
{
	return array('price' => $price, 'discount_rate' => $rate, 'source' => $source);
}

// What one unit comes to on the line: the unit price less the discount or
// the campaign the editor puts in their boxes.
function erp_line_price_test_net($product)
{
	$terms = $product['account_terms'];

	if (is_array($terms) && ($terms['price'] > 0)) {
		return $terms['price'];
	}

	$rate = is_array($terms) ? $terms['discount_rate'] : (is_array($product['offer']) ? $product['offer']['rate'] : 0);

	return $product['price'] - erp_apply_rate($product['price'], $rate);
}

function test_erp_line_price_own_price_against_the_list_price()
{
	$own = erp_line_price_test_terms(9000);

	pg_assert_same(9000, erp_line_price_test_net(erp_storefront_line_product(erp_line_price_test_product(10000, $own))), 'below the list price');

	$lowered = erp_storefront_line_product(erp_line_price_test_product(8000, $own));
	pg_assert_same(8000, erp_line_price_test_net($lowered), 'the list price lowered below it');
	pg_assert_same(null, $lowered['account_terms'], 'terms that do not win are not given to the editor');
	pg_assert_same(null, erp_storefront_line_product(erp_line_price_test_product(9000, $own))['account_terms'], 'an equal one is no price either');
}

function test_erp_line_price_discounts()
{
	foreach (array('product', 'account') as $source) {
		$terms = erp_line_price_test_terms(0, 10.0, $source);

		$product = erp_storefront_line_product(erp_line_price_test_product(10000, $terms));
		pg_assert_same($terms, $product['account_terms'], $source . ' discount kept');
		pg_assert_same(9000, erp_line_price_test_net($product), $source . ' discount');
		pg_assert_same(7200, erp_line_price_test_net(erp_storefront_line_product(erp_line_price_test_product(8000, $terms))), $source . ' discount follows a lowered list price');
	}
}

function test_erp_line_price_campaign_and_terms_do_not_stack()
{
	$own = erp_line_price_test_terms(9000);

	$deeper = erp_storefront_line_product(erp_line_price_test_product(10000, $own, 25.0));
	pg_assert_same(7500, erp_line_price_test_net($deeper), 'the campaign is lower');
	pg_assert_same(4, $deeper['offer']['id'], 'and is the one named on the line');

	$shallower = erp_storefront_line_product(erp_line_price_test_product(10000, $own, 5.0));
	pg_assert_same(9000, erp_line_price_test_net($shallower), 'the agreed price is lower');
	pg_assert_same(null, $shallower['offer'], 'the campaign is left off');

	pg_assert_same(7200, erp_line_price_test_net(erp_storefront_line_product(erp_line_price_test_product(8000, $own, 10.0))), 'an own price above the list price does not hold the campaign off');
}

function test_erp_line_price_without_terms_is_unchanged()
{
	$plain = erp_line_price_test_product(10000, null);
	$campaign = erp_line_price_test_product(10000, null, 10.0);

	pg_assert_same($plain, erp_storefront_line_product($plain));
	pg_assert_same($campaign, erp_storefront_line_product($campaign));
}

function test_erp_line_price_is_the_shops_price()
{
	$terms = array(null, erp_line_price_test_terms(9000), erp_line_price_test_terms(0, 12.5), erp_line_price_test_terms(0, 7.0, 'account'));

	foreach (array(5000, 8000, 9000, 9999, 10000) as $list) {
		foreach (array(0, 5.0, 12.5, 40.0) as $rate) {
			foreach ($terms as $index => $term) {
				$offer = ($rate > 0) ? ($list - erp_apply_rate($list, $rate)) : null;
				$line = erp_storefront_line_product(erp_line_price_test_product($list, $term, $rate));

				pg_assert_same((int) erp_storefront_price($list, $term, $offer)['price'], (int) erp_line_price_test_net($line), 'list ' . $list . ', campaign ' . $rate . ', terms ' . $index);
			}
		}
	}
}

function test_erp_line_price_every_answer_to_the_editor_is_settled()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_erp_products.php');

	pg_assert_contains("array_map('erp_storefront_line_product', erp_products_for_lines(", $source);
	pg_assert_contains('erp_storefront_line_product(erp_product_for_line($row, $account_id))', $source);
	pg_assert_contains("array_map('erp_storefront_line_product', erp_product_search(", $source);
}

// The draft invoice made from a delivery note is written without the editor,
// so its lines take the same figures the editor would put in the boxes.
function test_erp_line_price_figures_a_line_is_written_with()
{
	$figures = function ($product) {
		return erp_storefront_line_figures(erp_storefront_line_product($product));
	};
	$line = function ($price, $discount = 0.0, $offer_id = 0, $offer_rate = 0.0) {
		return array('unit_price' => $price, 'discount_rate' => $discount, 'offer_id' => $offer_id, 'offer_discount_rate' => $offer_rate);
	};
	$own = erp_line_price_test_terms(9000);
	$rate = erp_line_price_test_terms(0, 10.0);

	pg_assert_same($line(10000), $figures(erp_line_price_test_product(10000, null)), 'neither terms nor campaign');
	pg_assert_same($line(9000), $figures(erp_line_price_test_product(10000, $own)), 'an own price');
	pg_assert_same($line(8000), $figures(erp_line_price_test_product(8000, $own)), 'an own price above the list price');
	pg_assert_same($line(10000, 10.0), $figures(erp_line_price_test_product(10000, $rate)), 'a discount');
	pg_assert_same($line(10000, 0.0, 4, 25.0), $figures(erp_line_price_test_product(10000, null, 25.0)), 'a campaign');
	pg_assert_same($line(10000, 0.0, 4, 25.0), $figures(erp_line_price_test_product(10000, $own, 25.0)), 'a campaign below the own price');
	pg_assert_same($line(0), $figures(null), 'a line without a product');
}

function test_erp_line_price_the_draft_of_a_delivery_note_is_settled()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/waybills.php');
	$from = strpos($source, 'function erp_waybill_invoice_locked(');
	$body = substr($source, $from, strpos($source, 'erp_invoice_draft_save(', $from) - $from);

	pg_assert_contains("erp_storefront_line_product(erp_product_for_line(\$product, (int) \$waybill['account_id']))", $body);
	pg_assert_contains('+ erp_storefront_line_figures($start)', $body);
}
