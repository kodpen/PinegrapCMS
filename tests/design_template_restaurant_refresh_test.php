<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Restaurant template's 1.1.0 additions
 * (includes/design_templates/pinegrap-restaurant.php and its folder): the
 * features Publish switches on, the two gift card products, the reviews
 * with stars on a voucher's page, the Map of places over the Restaurant
 * Places list on the getting-here page with its Add a Place form and
 * links.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/design_template_restaurant_assembly_test.php');

function _test_rtr_page($key)
{
	foreach (_test_rt_asm_tpl()['pages'] as $p) {
		if ($p['key'] === $key) return $p;
	}
	return null;
}

function test_restaurant_refresh_version_and_features()
{
	$tpl = _test_rt_asm_tpl();
	pg_assert_true(version_compare($tpl['version'], '1.1.0', '>='), 'the version is raised');
	pg_assert_same(array('forms', 'commerce', 'maps'), $tpl['features'], 'the forms, the shop and the map');
	pg_assert_contains('.pg-map-list', $tpl['assets']['css'], 'the map block\'s rules come with the template');
}

// The two amounts are gift card products with their e-mail; the tasting
// menu and the class stay vouchers the restaurant sends by hand.
function test_restaurant_refresh_gift_cards()
{
	$products = array();
	foreach (_test_rt_asm_tpl()['catalog']['groups']['vouchers']['products'] as $p) $products[$p['sku']] = $p;
	foreach (array('RESTAURANT-VOUCHER-50', 'RESTAURANT-VOUCHER-100') as $sku) {
		$cols = _pg_tpl_gift_card_columns($products[$sku]);
		pg_assert_same('1', $cols['gift_card'] ?? '', "$sku is a gift card");
		pg_assert_same('0', $cols['shippable'], "$sku is not shipped");
		pg_assert_contains('^^code^^', $cols['gift_card_email_body'], "$sku: its e-mail gives the code");
		pg_assert_contains('^^amount^^', $cols['gift_card_email_subject'], "$sku: its subject names the amount");
	}
	foreach (array('RESTAURANT-TASTING-TWO', 'RESTAURANT-COOKING-CLASS') as $sku) {
		pg_assert_same(array(), _pg_tpl_gift_card_columns($products[$sku]), "$sku stays a voucher");
	}
}

// A voucher's page: the product, then its reviews with stars, signed in,
// the restaurant told; no comment e-mail page, as a product page shows a
// product.
function test_restaurant_refresh_product_reviews()
{
	$page = _test_rtr_page('product');
	$c = $page['comments'];
	pg_assert_same(lang('Review'), $c['label'], 'labelled Review');
	pg_assert_true($c['rating'] && $c['login'] && $c['allow_new'] && $c['auto_publish'], 'stars, signed in, open, published at once');
	pg_assert_false(isset($c['email_page']), 'no comment e-mail page');
	pg_assert_same('{{site_email}}', $c['notify_email'], 'the restaurant is told');

	$nodes = array();
	_test_rt_asm_tpl_nodes($page['tree'], $nodes);
	$order = array();
	$section = null;
	foreach ($nodes as $n) {
		if (isset($n['props']['templateWidget'])) $order[] = $n['props']['templateWidget'];
		if (($n['props']['id'] ?? '') === 'rt-reviews') $section = $n;
	}
	pg_assert_same(array('product_detail', 'product_reviews'), $order, 'the reviews right under the voucher');
	pg_assert_true($section !== null && $section['props']['_fx']['effect'] === 'fade', 'their section fades in');

	$w = _test_rt_asm_tpl()['widgets']['product_reviews'];
	pg_assert_same('product', $w['page']);
	pg_assert_same('ecommerce', $w['requires'], 'only with the shop');
	pg_assert_same(array('order' => 'newest', 'featured' => 'none', 'layout' => 'threaded', 'max_depth' => 1, 'per_page' => 10, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false),
		pg_comments_widget_options($w['config']), 'newest first, one answer deep');
	$json = json_encode($w['tree']);
	pg_assert_contains('"comment_rating_input"', $json, 'the stars to give');
	pg_assert_contains('"comment_has_rating"', $json, 'and the stars given');
}

// The getting-here page: the Map of places block, then the places list it
// reads (the page's first form list), the form on the Add a Place page with
// the restaurant written in, and the ways there.
function test_restaurant_refresh_map()
{
	$tpl = _test_rt_asm_tpl();
	$page = _test_rtr_page('location');
	$nodes = array();
	_test_rt_asm_tpl_nodes($page['tree'], $nodes);
	$attrs = array();
	$widgets = array();
	foreach ($nodes as $n) {
		if (isset($n['props']['templateWidget'])) $widgets[] = $n['props']['templateWidget'];
		foreach ($n['props']['_attrs'] ?? array() as $a) $attrs[] = $a['name'];
	}
	foreach (array('data-pg-map', 'data-pg-map-search', 'data-pg-map-picture', 'data-pg-map-status', 'data-pg-map-list', 'data-pg-map-sample') as $a) {
		pg_assert_true(in_array($a, $attrs, true), "the block's $a");
	}
	pg_assert_same(array('restaurant_places'), $widgets, 'the places list is the page\'s only widget');
	pg_assert_contains('"id":"rt-map"', json_encode($page['tree']), 'the section is a search section');

	$w = $tpl['widgets']['restaurant_places'];
	pg_assert_same('form_list_view', $w['config']['regionType']);
	pg_assert_same('{{tab:place_entry}}', $w['config']['custom_form_page_id'], 'it lists the Restaurant Places');

	$entry = _test_rtr_page('place_entry');
	pg_assert_same('private', $entry['folder'], 'the staff add a place');
	pg_assert_same(1, $entry['form']['collection']);
	$sample = $entry['form']['sample_records'][0];
	pg_assert_true(is_numeric($sample['latitude']) && is_numeric($sample['longitude']), 'the restaurant has its coordinates');
	$form = json_encode($tpl['widgets']['place_form']['tree']);
	foreach (array('name', 'address', 'hours', 'phone', 'latitude', 'longitude', 'getting_here') as $field) {
		pg_assert_contains('"value":"' . $field . '"', $form, "the form asks for $field");
	}
	pg_assert_contains('{{page:place_entry}}', json_encode($tpl['shared']['staff_bar']['tree']), 'the staff bar links Add a Place');
	pg_assert_contains('{{page:location}}', json_encode($tpl['shared']['footer']['tree']), 'the footer links the getting-here page');
}
