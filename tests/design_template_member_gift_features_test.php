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
				if (count($kids) !== 3 || _tpl_threads_binding($kids[0], 'text') !== '__price_formatted') continue;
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

// The keys of the widgets a page places, in order.
function _test_dtmg_placed($tpl, $page)
{
	$out = array();
	foreach ($tpl['pages'] as $p) {
		if ($p['key'] !== $page) continue;
		foreach (_tpl_threads_nodes($p['tree']) as $n) if (isset($n['props']['templateWidget'])) $out[] = $n['props']['templateWidget'];
	}
	return $out;
}

// The gym and the charity place a list of places with the map block, read
// from a collection the staff add to.
function test_design_template_member_gift_places_on_a_map()
{
	foreach (array('pinegrap-gym' => array('location', 'gym_places'), 'pinegrap-charity' => array('contact', 'contact_places')) as $id => $want) {
		list($page, $key) = $want;
		$tpl = _tpl_threads_tpl($id);
		pg_assert_true(in_array('maps', pg_design_template_features($tpl), true), "$id: Publish switches the maps on");
		pg_assert_true(in_array($key, _test_dtmg_placed($tpl, $page), true), "$id: $page places $key");
		$w = $tpl['widgets'][$key];
		pg_assert_same('form_list_view', $w['config']['regionType'], "$id: the places are records");
		pg_assert_same('{{tab:place_entry}}', $w['config']['custom_form_page_id'], "$id: of the places form");
		foreach ($tpl['pages'] as $p) if ($p['key'] === $page) pg_assert_contains('data-pg-map', json_encode($p['tree']), "$id: $page has the map block");
	}
}

// The gym's gift cards: products that e-mail their code, in a group of
// their own, listed on the memberships page.
function test_design_template_member_gift_gym_sells_gift_cards()
{
	$tpl = _tpl_threads_tpl('pinegrap-gym');
	$cards = $tpl['catalog']['groups']['gift_cards']['products'];
	pg_assert_true(count($cards) >= 1, 'a gift card on sale');
	foreach ($cards as $p) {
		pg_assert_true(!empty($p['gift_card']['subject']) && !empty($p['gift_card']['body']), $p['sku'] . ': its e-mail is written');
		pg_assert_contains('^^code^^', $p['gift_card']['body'], $p['sku'] . ': the e-mail carries the code');
	}
	pg_assert_same('{{product_group:gift_cards}}', $tpl['widgets']['gift_card_catalog']['config']['product_group_id'], 'the list reads the group');
	pg_assert_true(in_array('gift_card_catalog', _test_dtmg_placed($tpl, 'memberships'), true), 'the memberships page lists them');
}

// The charity's events calendar: sample dates, the calendar and the page of
// one date.
function test_design_template_member_gift_charity_keeps_a_calendar()
{
	$tpl = _tpl_threads_tpl('pinegrap-charity');
	pg_assert_true(in_array('calendars', pg_design_template_features($tpl), true), 'Publish switches the calendars on');
	pg_assert_true(!empty($tpl['events']), 'sample dates');
	foreach (array('event_calendar' => 'calendar_view', 'calendar_event' => 'calendar_event_view') as $page => $kind) {
		$kinds = array();
		foreach (_test_dtmg_placed($tpl, $page) as $key) $kinds[] = $tpl['widgets'][$key]['config']['regionType'];
		pg_assert_true(in_array($kind, $kinds, true), "$page places a $kind");
	}
}

// The magazine's home page: the ad zone and the latest letters are whole
// bands inside their widgets, so an empty one leaves nothing behind.
function test_design_template_member_gift_magazine_ad_zone_and_letters()
{
	$tpl = _tpl_threads_tpl('pinegrap-magazine');
	pg_assert_true(in_array('ads', pg_design_template_features($tpl), true), 'Publish switches the ads on');
	$placed = _test_dtmg_placed($tpl, 'home');
	foreach (array('home_ads' => 'has_ads', 'home_letters' => 'has_comments') as $key => $flag) {
		pg_assert_true(in_array($key, $placed, true), "home places $key");
		$band = $tpl['widgets'][$key]['tree']['children'][0];
		pg_assert_same('section', $band['props']['tag'], "$key: the band is the widget's");
		pg_assert_same($flag, _tpl_threads_binding($band, 'eo_visible_if'), "$key: shown only with $flag");
	}
	pg_assert_same('ad_region', $tpl['widgets']['home_ads']['config']['regionType']);
	pg_assert_same('magazine_home', $tpl['widgets']['home_ads']['config']['ad_region_name']);
	$letters = $tpl['widgets']['home_letters']['config'];
	pg_assert_same(array('comments', 'recent', 'published'), array($letters['regionType'], $letters['mode'], $letters['recent_show']));
	pg_assert_same(array('{{tab:blog_post}}'), $letters['recent_page_ids'], 'the letters under the stories');
	pg_assert_same((int) $letters['recent_limit'], pg_comments_recent_options($letters)['limit'], 'the widget takes the limit it is given');
}

// A person's photo in the staff directory keeps a small circle of equal
// sides: without a size it is drawn as large as the uploaded file.
function test_design_template_member_gift_staff_photos_have_a_size()
{
	foreach (array('pinegrap-gym', 'pinegrap-magazine', 'pinegrap-charity', 'pinegrap-travel') as $id) {
		$photos = 0;
		$tpl = _tpl_threads_tpl($id);
		foreach (_tpl_threads_nodes($tpl['widgets']['staff_directory']['tree']) as $n) {
			if (_tpl_threads_binding($n, 'src') !== 'photo') continue;
			$photos++;
			$class = isset($n['props']['cssClass']) ? $n['props']['cssClass'] : '';
			if (strpos($class, 'pg-circle-') !== false) continue;
			$width = isset($n['props']['width']) ? (int) $n['props']['width'] : 0;
			$height = isset($n['props']['height']) ? (int) $n['props']['height'] : 0;
			pg_assert_true($width > 0 && $width <= 160 && $width === $height, "$id: the photo has a small size of equal sides");
		}
		pg_assert_same(1, $photos, "$id: the directory card shows the photo");
	}
}
