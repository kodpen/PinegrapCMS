<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A system widget whose site feature is switched off draws nothing:
 * the calendar widgets while Calendars is off, the catalog listing and
 * Favourites while the shop is off (pg_sw_feature_off()). The designer badges
 * every widget of a switched-off feature (pg_sw_widget_features(), its JS twin)
 * and links its panel line to the switch (pg_sw_feature_setting_links()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_calendar_widgets_silent_while_calendars_off()
{
	$off = array('calendars' => false, 'ecommerce' => true);
	pg_assert_same('calendars', pg_sw_feature_off('calendar_view', $off), 'calendar_view');
	pg_assert_same('calendars', pg_sw_feature_off('calendar_event_view', $off), 'calendar_event_view');
	pg_assert_same('', pg_sw_feature_off('catalog_listing', $off), 'catalog_listing keeps drawing');
}

function test_shop_widgets_silent_while_shop_off()
{
	$off = array('calendars' => true, 'ecommerce' => false);
	pg_assert_same('ecommerce', pg_sw_feature_off('catalog_listing', $off), 'catalog_listing');
	pg_assert_same('ecommerce', pg_sw_feature_off('wishlist', $off), 'wishlist');
	pg_assert_same('ecommerce', pg_sw_feature_off('catalog_item_view', $off), 'catalog_item_view: its "Add to Cart" has no cart to go to');
	pg_assert_same('', pg_sw_feature_off('calendar_view', $off), 'calendar_view keeps drawing');
}

function test_widgets_draw_with_their_feature_on()
{
	$on = array('calendars' => true, 'ecommerce' => true);
	foreach (array('calendar_view', 'calendar_event_view', 'catalog_listing', 'catalog_item_view', 'wishlist') as $kind) {
		pg_assert_same('', pg_sw_feature_off($kind, $on), $kind);
	}
}

function test_other_widgets_need_no_feature()
{
	$off = array('calendars' => false, 'ecommerce' => false);
	foreach (array('custom_form', 'login_form', 'search_results', '') as $kind) {
		pg_assert_same('', pg_sw_feature_off($kind, $off), $kind);
	}
}

// The designer's list of widgets that belong to a feature keeps the site's
// guard list inside it: every kind the site silences is badged.
function test_designer_list_holds_the_silenced_kinds()
{
	$features = pg_sw_widget_features();
	foreach (array('calendar_view' => 'calendars', 'calendar_event_view' => 'calendars', 'catalog_listing' => 'ecommerce', 'catalog_item_view' => 'ecommerce', 'wishlist' => 'ecommerce') as $kind => $feature) {
		pg_assert_same($feature, $features[$kind] ?? '', $kind);
	}
}

function test_widget_feature_off_names_the_feature()
{
	$off = array('calendars' => true, 'ecommerce' => false, 'ads' => false, 'erp' => false, 'affiliate_program' => false);
	pg_assert_same('ads', pg_sw_widget_feature_off('ad_region', $off), 'ad_region');
	pg_assert_same('erp', pg_sw_widget_feature_off('account_invoices', $off), 'account_invoices');
	pg_assert_same('affiliate_program', pg_sw_widget_feature_off('affiliate_sign_up_form', $off), 'affiliate_sign_up_form');
	foreach (array('shopping_cart', 'express_order', 'cart_link', 'order_view', 'billing_information', 'order_form', 'order_preview', 'shipping_address_and_arrival', 'shipping_method') as $kind) {
		pg_assert_same('ecommerce', pg_sw_widget_feature_off($kind, $off), $kind);
	}
	pg_assert_same('', pg_sw_widget_feature_off('calendar_view', $off), 'calendar_view with Calendars on');
	pg_assert_same('', pg_sw_widget_feature_off('custom_form', $off), 'custom_form needs no feature');
}

function test_widget_feature_off_is_quiet_while_on()
{
	$on = array('calendars' => true, 'ecommerce' => true, 'ads' => true, 'erp' => true, 'affiliate_program' => true);
	foreach (array_keys(pg_sw_widget_features()) as $kind) {
		pg_assert_same('', pg_sw_widget_feature_off($kind, $on), $kind);
	}
}

// The site's guard list is not widened: the shop's checkout widgets, Ad
// Region, My Invoices and the affiliate form keep their own guards.
function test_site_guard_list_unchanged()
{
	$off = array('calendars' => false, 'ecommerce' => false);
	foreach (array('shopping_cart', 'ad_region', 'account_invoices', 'affiliate_sign_up_form') as $kind) {
		pg_assert_same('', pg_sw_feature_off($kind, $off), $kind);
	}
}

// The site's switches and the designer's siteFlags carry the same keys.
function test_site_features_and_site_flags_keys()
{
	$keys = array_keys(pg_sw_site_features());
	pg_assert_same(array('calendars', 'ecommerce', 'ads', 'erp', 'affiliate_program'), $keys, 'pg_sw_site_features keys');
	pg_assert_same(array(), array_values(array_diff(array_unique(array_values(pg_sw_widget_features())), $keys)), 'every widget feature has a switch');
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	foreach ($keys as $key) {
		pg_assert_true(preg_match("~'" . $key . "'\s*=>~", $screen) === 1, 'siteFlags.' . $key);
	}
}

// The JavaScript twin lists the same kinds with the same features.
function test_js_twin_matches_the_php_list()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_true(preg_match('~var _SD_WIDGET_FEATURE = \{(.*?)\};~s', $js, $m) === 1, '_SD_WIDGET_FEATURE found');
	preg_match_all("~([a-z_]+)\s*:\s*'([a-z_]+)'~", $m[1], $pairs, PREG_SET_ORDER);
	$twin = array();
	foreach ($pairs as $pair) {
		$twin[$pair[1]] = $pair[2];
	}
	$php = pg_sw_widget_features();
	ksort($php);
	ksort($twin);
	pg_assert_same($php, $twin, 'JS twin of pg_sw_widget_features()');
}

function test_feature_setting_links_follow_the_categories()
{
	$all = pg_sw_feature_setting_links(array('features', 'commerce', 'accounting'));
	pg_assert_same('welcome.php#settings/features/pgset-features', $all['ads'] ?? '', 'ads');
	pg_assert_same('welcome.php#settings/features/pgset-features', $all['calendars'] ?? '', 'calendars');
	pg_assert_same('welcome.php#settings/commerce', $all['ecommerce'] ?? '', 'ecommerce');
	pg_assert_same('welcome.php#settings/commerce/pgset-affiliate', $all['affiliate_program'] ?? '', 'affiliate_program');
	pg_assert_same('welcome.php#settings/accounting/pgset-erp', $all['erp'] ?? '', 'erp');
	pg_assert_same(array('calendars', 'ads'), array_keys(pg_sw_feature_setting_links(array('features'))), 'only Features');
	pg_assert_same(array(), pg_sw_feature_setting_links(array()), 'no category, no link');
	pg_assert_same(array(), pg_sw_feature_setting_links(null), 'not a list');
}
