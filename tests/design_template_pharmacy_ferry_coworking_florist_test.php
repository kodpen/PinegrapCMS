<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the product features the Pharmacy, Ferry, Coworking and Florist
 * design templates carry (includes/design_templates/): the pharmacy's
 * Favourites page, and the parcel's page in the footer of the two that post
 * what they sell.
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

// The pharmacy keeps the products a visitor saved with the heart: a page of
// its own, linked from the account menu, and from the footer with the shop
// on, where a visitor who is not signed in finds it.
function test_pharmacy_favourites_page()
{
	$tpl = _tpl_threads_tpl('pinegrap-pharmacy');
	$page = _tpl_threads_page($tpl, 'favourites');
	pg_assert_same('ecommerce', $page['requires'], 'needs the shop');
	pg_assert_same('public', $page['folder'], 'open to a visitor who is not signed in');
	pg_assert_same(true, $page['noindex'], 'out of the search engines');
	pg_assert_contains('"templateWidget":"wishlist"', json_encode($page['tree']), 'places the wishlist');
	$w = $tpl['widgets']['wishlist'];
	pg_assert_same(array('favourites', 'ecommerce', 'wishlist'), array($w['page'], $w['requires'], $w['config']['regionType']));
	pg_assert_same(array('{{tab:login}}', '{{tab:shop}}'), array($w['config']['login_page_id'], $w['config']['shop_page_id']));
	$shop_on = defined('ECOMMERCE') && ECOMMERCE;
	pg_assert_same($shop_on, strpos(json_encode($tpl['shared']['footer']['tree']), '{{page:favourites}}') !== false, 'the footer links it with the shop on');
	pg_assert_same($shop_on, strpos(json_encode($tpl['widgets']['my_account']['tree']), '__my_account_wishlist_url') !== false, 'and so does My Account');
}

// The two that post what they sell lead a buyer without an account to their
// parcel, only while the shop is on.
function test_pharmacy_and_florist_footers_link_the_parcel()
{
	$shop_on = defined('ECOMMERCE') && ECOMMERCE;
	foreach (array('pinegrap-pharmacy', 'pinegrap-florist') as $name) {
		$footer = json_encode(_tpl_threads_tpl($name)['shared']['footer']['tree'], JSON_UNESCAPED_SLASHES);
		pg_assert_same($shop_on, strpos($footer, '/track_shipment.php') !== false, "$name: the parcel's page");
	}
}
