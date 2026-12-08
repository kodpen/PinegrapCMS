<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A system widget whose site feature is switched off draws nothing:
 * the calendar widgets while Calendars is off, the catalog listing and
 * Favourites while the shop is off (pg_sw_feature_off()).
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
	pg_assert_same('', pg_sw_feature_off('calendar_view', $off), 'calendar_view keeps drawing');
}

function test_widgets_draw_with_their_feature_on()
{
	$on = array('calendars' => true, 'ecommerce' => true);
	foreach (array('calendar_view', 'calendar_event_view', 'catalog_listing', 'wishlist') as $kind) {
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
