<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A system widget that needs something set up elsewhere draws nothing (or no
 * products) on the site while it is missing: the Language Switcher without a
 * second language, Booking without a bookable service, Google Reviews without
 * its key and Place ID, the Order Form without an enabled product in its
 * group. The designer badges it and its panel says so
 * (pg_sw_widget_setup_missing(), its JS twin _sdWidgetSetupMissing()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _widget_setup_none()
{
	return array('languages' => false, 'booking' => false, 'google_reviews' => false, 'order_form_groups' => array());
}

function _widget_setup_all()
{
	return array('languages' => true, 'booking' => true, 'google_reviews' => true, 'order_form_groups' => array(4, 9));
}

function test_setup_missing_names_what_is_missing()
{
	$none = _widget_setup_none();
	pg_assert_same('languages', pg_sw_widget_setup_missing('language_switcher', array(), $none), 'language_switcher');
	pg_assert_same('booking', pg_sw_widget_setup_missing('booking', array(), $none), 'booking');
	pg_assert_same('google_reviews', pg_sw_widget_setup_missing('google_reviews', array(), $none), 'google_reviews');
	pg_assert_same('order_form_group', pg_sw_widget_setup_missing('order_form', array(), $none), 'order_form with no group');
}

function test_setup_missing_is_quiet_once_set_up()
{
	$all = _widget_setup_all();
	foreach (array('language_switcher', 'booking', 'google_reviews') as $kind) {
		pg_assert_same('', pg_sw_widget_setup_missing($kind, array(), $all), $kind);
	}
	pg_assert_same('', pg_sw_widget_setup_missing('order_form', array('product_group_id' => 9), $all), 'order_form, its group holds products');
}

// The order form reads its own group, else the page's stored one, as
// _render_system_widget_order_form() does (pg_of_page_row_changes()).
function test_order_form_group_comes_from_the_widget_or_the_page()
{
	$all = _widget_setup_all();
	pg_assert_same('order_form_products', pg_sw_widget_setup_missing('order_form', array('product_group_id' => 7), $all), 'own group without products');
	pg_assert_same('', pg_sw_widget_setup_missing('order_form', array('product_group_id' => '4'), $all), 'own group as a string');
	pg_assert_same('', pg_sw_widget_setup_missing('order_form', array(), $all, 4), 'the page\'s group');
	pg_assert_same('order_form_products', pg_sw_widget_setup_missing('order_form', array('product_group_id' => 0), $all, 7), 'the page\'s group without products');
	pg_assert_same('', pg_sw_widget_setup_missing('order_form', array('product_group_id' => 9), $all, 7), 'the widget\'s group over the page\'s');
	pg_assert_same('order_form_group', pg_sw_widget_setup_missing('order_form', array('product_group_id' => 0), $all, 0), 'neither chooses one');
}

function test_other_widgets_need_no_setup()
{
	$none = _widget_setup_none();
	foreach (array('custom_form', 'catalog_listing', 'ad_region', '', null) as $kind) {
		pg_assert_same('', pg_sw_widget_setup_missing($kind, array(), $none), var_export($kind, true));
	}
}

// A state not sent (an older siteFlags) is not read as missing.
function test_unknown_state_is_not_missing()
{
	foreach (array('language_switcher', 'booking', 'google_reviews', 'order_form') as $kind) {
		pg_assert_same('', pg_sw_widget_setup_missing($kind, array('product_group_id' => 3), array()), $kind);
	}
}

function test_setup_links_follow_the_categories()
{
	$all = pg_sw_feature_setting_links(array('languages', 'bookings', 'api'));
	pg_assert_same('welcome.php#settings/languages/pgset-languages', $all['languages'] ?? '', 'languages');
	pg_assert_same('welcome.php#settings/bookings/pgset-booking-services', $all['booking'] ?? '', 'booking');
	pg_assert_same('welcome.php#settings/api/pgset-google-reviews', $all['google_reviews'] ?? '', 'google_reviews');
	pg_assert_same(array(), pg_sw_feature_setting_links(array('features')) ? array_intersect_key(pg_sw_feature_setting_links(array('features')), array_flip(array('languages', 'booking', 'google_reviews'))) : array(), 'not for another category');
}

// The designer is told each state: siteFlags carries every key.
function test_site_flags_carry_the_setup_state()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	foreach (array('languages', 'booking', 'google_reviews', 'order_form_groups', 'order_form_group') as $key) {
		pg_assert_true(preg_match("~'" . $key . "'\s*=>~", $screen) === 1, 'designer_screen sends ' . $key);
	}
}

// The JavaScript twin lists the same kinds with the same needs.
function test_js_twin_matches_the_setup_list()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_true(preg_match('~var _SD_WIDGET_SETUP = \{(.*?)\};~s', $js, $m) === 1, '_SD_WIDGET_SETUP found');
	preg_match_all("~([a-z_]+)\s*:\s*'([a-z_]+)'~", $m[1], $pairs, PREG_SET_ORDER);
	$twin = array();
	foreach ($pairs as $pair) {
		$twin[$pair[1]] = $pair[2];
	}
	$php = pg_sw_widget_setups();
	ksort($php);
	ksort($twin);
	pg_assert_same($php, $twin, 'JS twin of pg_sw_widget_setups()');
	foreach (array('languages', 'booking', 'google_reviews', 'order_form_group', 'order_form_products') as $state) {
		pg_assert_true(strpos($js, "missing === '" . $state . "'") !== false, 'JS badge for ' . $state);
	}
}
