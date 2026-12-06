<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Boutique design template (includes/design_templates/
 * pinegrap-boutique.php) since 1.3.0: the gift cards sold in the shop (a
 * Gift Cards group of gift card products, the gift guide's last tab, the
 * footer's link), the boutique's Google reviews on the home page and the
 * features Publish switches on, and since 1.3.1 its pages following the
 * theme. Its comment threads are tested in
 * design_template_shop_comments_test.php.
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

// The Gift Cards group sits under the Boutique group, after the four
// categories; each card is a gift card product whose plain-text e-mail
// carries the code, with a USD price and its picture shipped beside the
// template. The gift guide lists the group in a tab of its own, which links
// the group; the footer's shop links name it too.
function test_boutique_gift_cards()
{
	$tpl = _tpl_threads_tpl('pinegrap-boutique');
	$group = $tpl['catalog']['groups']['gift_cards'];
	pg_assert_same('boutique', $group['parent']);
	pg_assert_same(5, $group['sort_order'], 'after the four categories');
	pg_assert_true(count($group['products']) >= 1, 'gift cards on sale');
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-boutique/';
	pg_assert_true(is_file($dir . $group['image']), 'the group picture ships with the template');
	$skus = array();
	foreach ($tpl['catalog']['groups'] as $g) {
		foreach ($g['products'] as $p) $skus[] = $p['sku'];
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

	$w = $tpl['widgets']['gift_cards'];
	pg_assert_same('gift_guide', $w['page']);
	pg_assert_same('ecommerce', $w['requires']);
	pg_assert_same('{{product_group:gift_cards}}', $w['config']['product_group_id']);
	$guide = _tpl_threads_page($tpl, 'gift_guide');
	pg_assert_true(in_array('gift_cards', _tpl_threads_order($guide['tree']), true), 'the gift guide places the gift cards');
	$json = json_encode($guide['tree']);
	pg_assert_true(strpos($json, '{{product_group_path:gift_cards}}') !== false, 'its tab links the group');
	pg_assert_same(4, substr_count($json, '"role","value":"tab"'), 'four tabs');
	pg_assert_true(strpos(json_encode($tpl['shared']['footer']['tree']), '{{product_group_path:gift_cards}}') !== false, 'the footer links the gift cards');
}

// The home page's Google reviews: the section is the widget's own, so
// nothing is drawn until Google Reviews is set up and Google returns
// reviews.
function test_boutique_google_reviews()
{
	_tpl_threads_check_google_reviews('pinegrap-boutique', 'google_reviews', 'home', lang('Google Reviews'));
}

function test_boutique_features_and_version()
{
	$tpl = _tpl_threads_tpl('pinegrap-boutique');
	pg_assert_same(array('forms', 'commerce'), pg_design_template_features($tpl), 'Publish switches on the forms and the shop');
	pg_assert_true(version_compare($tpl['version'], '1.3.0', '>='), 'the version is raised');
}

// 1.3.1: every note, button and colour of the pages follows the palette and
// the look; the family's rules come from the palette, not the template.
function test_boutique_follows_the_theme()
{
	$tpl = _tpl_threads_tpl('pinegrap-boutique');
	pg_assert_true(version_compare($tpl['version'], '1.3.1', '>='), 'the version moved for the theme pass');
	$json = json_encode(array($tpl['pages'], $tpl['widgets'], $tpl['shared']));
	pg_assert_same(0, preg_match('/"cssClass":"[^"]*\\b(alert-info|alert-light|alert-warning|alert-dark)\\b/', $json), 'no fixed-colour note');
	pg_assert_same(0, preg_match('/"cssClass":"[^"]*\\b(bg-light|bg-dark|bg-white|text-white|text-dark|btn-light|btn-dark)\\b/', $json), 'no fixed-colour surface or text');
	pg_assert_same(0, preg_match('/"cssClass":"[^"]*\\bbtn\\b[^"]*\\brounded-pill\\b/', $json), 'no button with rounded-pill: the look gives the corner');
	pg_assert_same(false, strpos($tpl['assets']['css'], 'pg-boutique-'), 'the family\'s rules are not copied into the template\'s own styles');
}
