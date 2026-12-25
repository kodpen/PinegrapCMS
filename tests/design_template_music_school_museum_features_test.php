<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the product features the Music Artist, School and Museum design
 * templates carry (includes/design_templates/pinegrap-music.php,
 * pinegrap-school.php, pinegrap-museum.php): the shop's reference price
 * line, favourites and parcel lookup of the music template, the sample
 * events of the three calendars, the school tour booked online, and the
 * map of the school and the museum.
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

// A template read in a process of its own with the shop on or off: the
// constant is fixed for the length of a process.
function _test_msm_with_shop($id, $on)
{
	if (!function_exists('exec')) {
		return null;
	}
	$file = tempnam(sys_get_temp_dir(), 'pgt');
	file_put_contents($file, "<?php\n"
		. "define('PG_TEST_RUNNER', true);\n"
		. "define('ECOMMERCE', " . ($on ? 'true' : 'false') . ");\n"
		. 'require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . ";\n"
		. '$tpl = _pg_tpl_include(' . var_export(PG_FUNCTIONS_DIR . '/includes/design_templates/' . $id . '.php', true) . ");\n"
		. "echo json_encode(\$tpl);\n");
	$out = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$tpl = json_decode(implode("\n", $out), true);
	pg_assert_same(0, $code, "$id loads: " . substr(implode("\n", $out), 0, 300));
	return is_array($tpl) ? $tpl : null;
}

// Every price of a template's own product cards has the reference line
// after it, in a box left out while the product has none.
function _test_msm_reference_lines($id, $min)
{
	$cards = 0;
	foreach (_tpl_threads_tpl($id)['widgets'] as $key => $w) {
		if (!is_array($w['tree']) || !isset($w['config']['regionType']) || $w['config']['regionType'] !== 'catalog_listing') {
			continue;
		}
		$prices = 0;
		$paired = 0;
		foreach (_tpl_threads_nodes($w['tree']) as $box) {
			if (_tpl_threads_binding($box, 'text') === '__price_formatted') $prices++;
			$kids = isset($box['children']) && is_array($box['children']) ? array_values($box['children']) : array();
			if (count($kids) !== 3 || _tpl_threads_binding($kids[0], 'text') !== '__price_formatted') {
				continue;
			}
			$paired++;
			pg_assert_contains('pg-hide-if-empty', $kids[1]['props']['cssClass'], "$id $key: the line goes when empty");
			pg_assert_same(array('__reference_label', '__reference_price'), array(
				_tpl_threads_binding($kids[1]['children'][0], 'text'),
				_tpl_threads_binding($kids[1]['children'][1], 'text'),
			), "$id $key: the label, then the amount");
		}
		pg_assert_same($prices, $paired, "$id $key: a reference line beside every price");
		$cards += $paired;
	}
	pg_assert_true($cards >= $min, "$id: its own cards carry the line ($cards)");
}

function test_music_cards_show_the_reference_price_and_the_heart()
{
	_test_msm_reference_lines('pinegrap-music', 2);
	$w = _tpl_threads_tpl('pinegrap-music')['widgets'];
	foreach (array('merch_catalog', 'gift_card_catalog') as $key) {
		pg_assert_same(1, substr_count(json_encode($w[$key]['tree']), '"catalog_wishlist"'), "$key: one heart a card");
	}
}

// The Favourites page comes with the shop and stays out of search; its
// links are written only while the shop is on.
function test_music_favourites_and_parcel_lookup_come_with_the_shop()
{
	$tpl = _tpl_threads_tpl('pinegrap-music');
	pg_assert_same(array('forms', 'calendars', 'commerce', 'tickets'), pg_design_template_features($tpl), 'Publish switches the shop on');
	$page = _tpl_threads_page($tpl, 'favourites');
	pg_assert_true($page !== null, 'a Favourites page');
	if ($page === null) return;
	pg_assert_same('ecommerce', $page['requires'], 'the page comes with the shop');
	pg_assert_true(!empty($page['noindex']) && empty($page['search']) && empty($page['sitemap']), 'out of search and the sitemap');
	$w = $tpl['widgets']['wishlist'];
	pg_assert_same('wishlist', pg_sw_widget_kind($w['config']), 'the Favourites widget');
	pg_assert_same('ecommerce', $w['requires'], 'with the shop');
	pg_assert_same('{{tab:merch}}', $w['config']['shop_page_id'], 'an empty list leads to the merch');
	pg_assert_same('{{tab:login}}', $w['config']['login_page_id'], 'a visitor may sign in to keep it');

	foreach (array(true, false) as $on) {
		$shop = _test_msm_with_shop('pinegrap-music', $on);
		if ($shop === null) return;
		$footer = json_encode($shop['shared']['footer']['tree']);
		$say = $on ? 'the shop on' : 'the shop off';
		foreach (array('{{page:merch}}', '{{page:favourites}}', 'track_shipment.php') as $needle) {
			pg_assert_same($on, strpos($footer, $needle) !== false, "$say: $needle in the footer");
		}
		pg_assert_same($on, strpos(json_encode($shop['widgets']['my_account']['tree']), '__my_account_wishlist_url') !== false, "$say: Favourites in My Account");
	}
}

// The calendars start with sample events, on days a fixed name fits.
function _test_msm_sample_events($id)
{
	$tpl = _tpl_threads_tpl($id);
	pg_assert_true(isset($tpl['events']), "$id: sample events");
	if (!isset($tpl['events'])) return;
	pg_assert_same(array(), pg_design_template_events_problems($tpl), "$id: the key holds");
	pg_assert_true(count($tpl['events']['items']) >= 3, "$id: a few events");
	foreach ($tpl['events']['items'] as $item) {
		pg_assert_false((bool)preg_match('/(Mon|Tues|Wednes|Thurs|Fri|Satur|Sun)day|weekend|spring|summer|autumn|winter/i', $item['name'] . ' ' . $item['description']),
			"$id {$item['name']}: names no day or season");
	}
}

function test_music_sample_events()
{
	_test_msm_sample_events('pinegrap-music');
}

function test_school_sample_events()
{
	_test_msm_sample_events('pinegrap-school');
}

function test_museum_sample_events()
{
	_test_msm_sample_events('pinegrap-museum');
}

function _test_msm_maps()
{
	return array(
		'pinegrap-school' => array('page' => 'contact', 'list' => 'school_places', 'prefix' => 'sh', 'anchor' => 'getting-here'),
		'pinegrap-museum' => array('page' => 'visit', 'list' => 'museum_places', 'prefix' => 'mz', 'anchor' => 'mz-getting-here'),
	);
}

// The page carries the map block and the list the block reads: the page's
// only form list, every place on one page. The footer's address and the
// contact page lead to it.
function test_school_museum_map_block_and_its_list()
{
	foreach (_test_msm_maps() as $id => $t) {
		$tpl = _tpl_threads_tpl($id);
		pg_assert_true(in_array('maps', pg_design_template_features($tpl), true), "$id: Publish switches the maps on");
		$page = json_encode(_tpl_threads_page($tpl, $t['page'])['tree'], JSON_UNESCAPED_SLASHES);
		foreach (array('data-pg-map', 'data-pg-map-search', 'data-pg-map-picture', 'data-pg-map-status', 'data-pg-map-list', 'data-pg-map-sample') as $mark) {
			pg_assert_same(1, substr_count($page, '"name":"' . $mark . '"'), "$id: one $mark");
		}
		pg_assert_contains('"id":"' . $t['prefix'] . '-map-q"', $page, "$id: the search box");
		pg_assert_contains('"value":"' . $t['prefix'] . '-map-q"', $page, "$id: its label");
		pg_assert_contains('"id":"' . $t['anchor'] . '"', $page, "$id: the section's address");
		pg_assert_contains('"templateWidget":"' . $t['list'] . '"', $page, "$id: the list");
		$lists = array();
		foreach ($tpl['widgets'] as $key => $w) {
			if (isset($w['page'], $w['config']['regionType']) && $w['page'] === $t['page'] && $w['config']['regionType'] === 'form_list_view') $lists[] = $key;
		}
		pg_assert_same(array($t['list']), $lists, "$id: the page's only form list");
		$c = $tpl['widgets'][$t['list']]['config'];
		pg_assert_same('{{tab:place_entry}}', $c['custom_form_page_id'], "$id: its places come from the staff's form");
		pg_assert_same(array(50, 'submitted_form_id', 'ASC'), array($c['items_per_page'], $c['order_by_field'], $c['order_by_direction']), "$id: every place, in the order added");
		pg_assert_contains('.pg-map-list', json_decode($tpl['assets']['css'], true)[0]['content'], "$id: the block's rules ship");
		pg_assert_contains('{{page:' . $t['page'] . '}}#' . $t['anchor'], json_encode($tpl['shared']['footer']['tree'], JSON_UNESCAPED_SLASHES), "$id: the footer's address leads to the map");
		pg_assert_contains('#' . $t['anchor'] . '"', json_encode(_tpl_threads_page($tpl, 'contact')['tree'], JSON_UNESCAPED_SLASHES), "$id: the contact details lead to it");
	}
}

// The form is private, linked for the staff, and has a field for every
// value of the sample places; the coordinates are number fields.
function test_school_museum_map_places_form()
{
	foreach (_test_msm_maps() as $id => $t) {
		$tpl = _tpl_threads_tpl($id);
		$entry = _tpl_threads_page($tpl, 'place_entry');
		pg_assert_true($entry !== null, "$id: a form for the places");
		if ($entry === null) continue;
		pg_assert_same('private', $entry['folder'], "$id: private");
		pg_assert_same(1, $entry['form']['collection'], "$id: a collection");
		pg_assert_same('{{tab:' . $t['page'] . '}}', $entry['form']['confirmation_page_id'], "$id: opens the map's page");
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

// A school tour is booked at a free time on a page of its own, beside the
// visit request; the request, the application and the footer link it, and
// Publish makes the services.
function test_school_tour_is_booked_online()
{
	$tpl = _tpl_threads_tpl('pinegrap-school');
	$page = _tpl_threads_page($tpl, 'book_online');
	pg_assert_true($page !== null, 'a booking page');
	if ($page === null) return;
	pg_assert_same('public', $page['folder']);
	pg_assert_contains('"templateWidget":"booking_slots"', json_encode($page['tree']), 'the page places the booking widget');
	pg_assert_contains('{{page:visit}}', json_encode($page['tree']), 'another day is asked for');
	foreach (array('visit', 'apply') as $key) {
		pg_assert_contains('{{page:book_online}}', json_encode(_tpl_threads_page($tpl, $key)['tree']), "$key links the booking page");
	}
	pg_assert_contains('{{page:book_online}}', json_encode($tpl['shared']['footer']['tree']), 'the footer links the booking page');
	foreach ($tpl['booking']['services'] as $s) pg_assert_same(0, $s['price'], 'free');
	pg_assert_same(array(1, 2, 3, 4, 5), array_keys($tpl['booking']['staff']['hours']), 'the school office\'s days');
}

// The visit and support pages list the tickets and the memberships from
// the catalog, not prices written by hand, and every card of the shop has
// the reference price line.
function test_museum_prices_come_from_the_catalog()
{
	_test_msm_reference_lines('pinegrap-museum', 5);
	$tpl = _tpl_threads_tpl('pinegrap-museum');
	foreach (array('visit' => array('visit_tickets', 'admission'), 'support' => array('support_memberships', 'membership')) as $key => $t) {
		pg_assert_contains('"templateWidget":"' . $t[0] . '"', json_encode(_tpl_threads_page($tpl, $key)['tree']), "$key: the listing");
		$w = $tpl['widgets'][$t[0]];
		pg_assert_same('{{product_group:' . $t[1] . '}}', $w['config']['product_group_id'], "$key: its group");
		pg_assert_same('ecommerce', $w['requires'], "$key: left out while the shop is off");
		pg_assert_contains('"__description"', json_encode($w['tree']), "$key: a card reads the product's words");
	}
}
