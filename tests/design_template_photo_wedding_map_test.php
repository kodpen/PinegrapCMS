<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the map of places on the contact page of the Photography
 * Studio and the Wedding Planner and Venue templates
 * (includes/design_templates/pinegrap-photo/, pinegrap-wedding/): the
 * marks assets/js/pg_map.js reads, the list the map takes its places from,
 * the private staff form behind it with every field of the sample places,
 * and the links that lead to the map.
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

function _test_pwm_templates()
{
	return array(
		'pinegrap-photo'   => array('list' => 'studio_places', 'prefix' => 'ph'),
		'pinegrap-wedding' => array('list' => 'venue_places', 'prefix' => 'wd'),
	);
}

// The contact page carries the block and, right after it, the list the
// block reads: the page's first form list, every place on one page.
function test_photo_wedding_map_block_and_its_list()
{
	foreach (_test_pwm_templates() as $id => $t) {
		$tpl = _tpl_threads_tpl($id);
		$contact = json_encode(_tpl_threads_page($tpl, 'contact')['tree']);
		foreach (array('data-pg-map', 'data-pg-map-search', 'data-pg-map-picture', 'data-pg-map-status', 'data-pg-map-list', 'data-pg-map-sample') as $mark) {
			pg_assert_same(1, substr_count($contact, '"name":"' . $mark . '"'), "$id: one $mark");
		}
		pg_assert_contains('"id":"' . $t['prefix'] . '-map-q"', $contact, "$id: the search box");
		pg_assert_contains('"value":"' . $t['prefix'] . '-map-q"', $contact, "$id: its label");
		pg_assert_contains('"id":"getting-here"', $contact, "$id: the section's address");
		pg_assert_contains('"href":"#getting-here"', $contact, "$id: the contact details lead to it");
		pg_assert_true(strpos($contact, '"data-pg-map"') !== false && strpos($contact, '"templateWidget":"' . $t['list'] . '"') !== false, "$id: the block and the list");
		$lists = array();
		foreach ($tpl['widgets'] as $key => $w) {
			if (isset($w['page'], $w['config']['regionType']) && $w['page'] === 'contact' && $w['config']['regionType'] === 'form_list_view') $lists[] = $key;
		}
		pg_assert_same(array($t['list']), $lists, "$id: the page's only form list");
		$c = $tpl['widgets'][$t['list']]['config'];
		pg_assert_same('{{tab:place_entry}}', $c['custom_form_page_id'], "$id: its places come from the staff's form");
		pg_assert_same(array(50, 'submitted_form_id', 'ASC'), array($c['items_per_page'], $c['order_by_field'], $c['order_by_direction']), "$id: every place, in the order added");
		pg_assert_contains('.pg-map-list', json_decode($tpl['assets']['css'], true)[0]['content'], "$id: the block's rules ship");
		pg_assert_contains('{{page:contact}}#getting-here', json_encode($tpl['shared']['footer']['tree'], JSON_UNESCAPED_SLASHES), "$id: the footer's address leads to the map");
	}
}

// The form is private, linked for the staff, and has a field for every
// value of the sample places; the coordinates are number fields.
function test_photo_wedding_map_places_form()
{
	foreach (_test_pwm_templates() as $id => $t) {
		$tpl = _tpl_threads_tpl($id);
		$entry = _tpl_threads_page($tpl, 'place_entry');
		pg_assert_same('private', $entry['folder'], "$id: private");
		pg_assert_same(1, $entry['form']['collection'], "$id: a collection");
		pg_assert_same('{{tab:contact}}', $entry['form']['confirmation_page_id'], "$id: opens the contact page");
		pg_assert_contains('{{page:place_entry}}', json_encode($tpl['shared']['staff_bar']['tree']), "$id: in the staff bar");
		pg_assert_contains('{{page:place_entry}}', json_encode(_tpl_threads_page($tpl, 'staff')['tree']), "$id: in the staff area");
		$form = json_encode($tpl['widgets']['place_form']['tree']);
		$places = $entry['form']['sample_records'];
		pg_assert_same(2, count($places), "$id: two sample places");
		foreach ($places as $p) {
			pg_assert_same(array('name', 'address', 'hours', 'phone', 'latitude', 'longitude', 'getting_here'), array_keys($p), $p['name'] . ': its values');
			foreach (array_keys($p) as $field) pg_assert_contains('"value":"' . $field . '"', $form, "$id: a field for $field");
			pg_assert_true(is_numeric($p['latitude']) && abs($p['latitude']) <= 90 && is_numeric($p['longitude']) && abs($p['longitude']) <= 180, $p['name'] . ': coordinates');
		}
		pg_assert_same(2, substr_count($form, '"kind":"number"'), "$id: latitude and longitude are numbers");
	}
}

// The venue page leads the guests to the map, and the wedding shop's cards
// carry the reference price line.
function test_wedding_venue_link_and_reference_price()
{
	$tpl = _tpl_threads_tpl('pinegrap-wedding');
	pg_assert_contains('{{page:contact}}#getting-here', json_encode(_tpl_threads_page($tpl, 'venue')['tree'], JSON_UNESCAPED_SLASHES), 'the venue page links the map');
	$cards = 0;
	foreach ($tpl['widgets'] as $key => $w) {
		if (!is_array($w['tree']) || !isset($w['config']['regionType']) || $w['config']['regionType'] !== 'catalog_listing') continue;
		$cards++;
		$json = json_encode($w['tree']);
		pg_assert_contains('"__reference_label"', $json, $key . ': the label');
		pg_assert_contains('"__reference_price"', $json, $key . ': the price');
	}
	pg_assert_true($cards >= 1, 'a product list');
}
