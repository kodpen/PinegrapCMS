<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Bookshop design template (includes/design_templates/
 * pinegrap-bookshop.php) since 1.4.0: the gift cards sold in the shop (a
 * Gift Cards group of gift card products, linked from the gift card band,
 * the shop's category links and the footer), the bookshop's Google reviews
 * on the home page and the features Publish switches on. Its events are tested in
 * design_template_bookshop_events_test.php.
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

// The Gift Cards group sits under the Bookshop group, after the four
// categories; each card is a gift card product whose plain-text e-mail
// carries the code, with a USD price and its picture shipped beside the
// template. No other product of the catalog is called a gift card without
// being one. The gift card band, the shop's category links and the footer link
// the group.
function test_bookshop_gift_cards()
{
	$tpl = _tpl_threads_tpl('pinegrap-bookshop');
	$group = $tpl['catalog']['groups']['gift_cards'];
	pg_assert_same('bookshop', $group['parent']);
	pg_assert_same(5, $group['sort_order'], 'after the four categories');
	pg_assert_true(count($group['products']) >= 1, 'gift cards on sale');
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-bookshop/';
	pg_assert_true(is_file($dir . $group['image']), 'the group picture ships with the template');
	$skus = array();
	foreach ($tpl['catalog']['groups'] as $key => $g) {
		foreach (isset($g['products']) ? $g['products'] : array() as $p) {
			$skus[] = $p['sku'];
			if ($key !== 'gift_cards') {
				pg_assert_true(empty($p['gift_card']) && stripos($p['title'], lang('Gift Card')) === false, $p['sku'] . ': no gift card outside the group');
			}
		}
	}
	foreach ($group['products'] as $p) {
		$cols = _pg_tpl_gift_card_columns($p);
		pg_assert_same('1', isset($cols['gift_card']) ? $cols['gift_card'] : '', $p['sku'] . ': a gift card product');
		pg_assert_same('0', $cols['shippable'], $p['sku'] . ': not shipped');
		pg_assert_true(strpos($cols['gift_card_email_body'], '^^code^^') !== false, $p['sku'] . ': the e-mail carries the code');
		pg_assert_true(strpos($cols['gift_card_email_subject'] . $cols['gift_card_email_body'], '&#') === false, $p['sku'] . ': plain text, no entity');
		pg_assert_true(isset($p['price']['USD']), $p['sku'] . ': a USD price');
		pg_assert_true(is_file($dir . $p['image']), $p['sku'] . ': its picture ships with the template');
		pg_assert_same(1, count(array_keys($skus, $p['sku'], true)), $p['sku'] . ': one product of that SKU');
	}

	pg_assert_true(strpos(json_encode($tpl['shared']['gift_band']['tree']), '{{product_group_path:gift_cards}}') !== false, 'the gift card band links the gift cards');
	pg_assert_true(strpos(json_encode($tpl['shared']['footer']['tree']), '{{product_group_path:gift_cards}}') !== false, 'the footer links the gift cards');
	pg_assert_true(strpos(json_encode(_tpl_threads_page($tpl, 'shop')['tree']), '{{product_group_path:gift_cards}}') !== false, 'the shop\'s category links name the gift cards');
}

// The home page's Google reviews: the section is the widget's own, so
// nothing is drawn until Google Reviews is set up and Google returns
// reviews.
function test_bookshop_google_reviews()
{
	_tpl_threads_check_google_reviews('pinegrap-bookshop', 'google_reviews', 'home', lang('Google Reviews'));
}

function test_bookshop_features_and_version()
{
	$tpl = _tpl_threads_tpl('pinegrap-bookshop');
	pg_assert_same(array('forms', 'commerce'), pg_design_template_features($tpl), 'Publish switches on the forms and the shop');
	pg_assert_true(version_compare($tpl['version'], '1.4.0', '>='), 'the version is raised');
}

// The theme pass: the corners come from the look, the tiles, notes and
// sample portraits from the palette, and the template's rules stay its own.
function test_bookshop_follows_the_theme()
{
	$tpl = _tpl_threads_tpl('pinegrap-bookshop');
	pg_assert_true(version_compare($tpl['version'], '1.4.1', '>='), 'the version moved for the theme pass');
	$json = json_encode(array($tpl['pages'], $tpl['widgets'], $tpl['shared']));
	pg_assert_same(0, preg_match('/"cssClass":"[^"]*\\brounded-pill\\b/', $json), 'no rounded-pill: the look gives the corner');
	pg_assert_same(0, preg_match('/"cssClass":"[^"]*\\b(alert-info|alert-light|alert-warning|bg-success-subtle)\\b/', $json), 'no fixed-colour note or tile');
	pg_assert_same(false, strpos($json, '3f6212\/ffffff'), 'no forest-green sample portrait');
	pg_assert_true(strpos($json, 'f1f5f9\/334155') !== false, 'a neutral sample portrait');
	pg_assert_true(strpos($json, 'rounded-4 p-3 p-lg-4 bg-body border') !== false, 'the Cards & Gifts tile is the outlined page');
	pg_assert_same(false, strpos($tpl['assets']['css'], 'pg-bookshop-'), 'the family\'s rules are not copied into the template\'s own styles');
}
