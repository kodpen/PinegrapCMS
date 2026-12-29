<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the new dashboard's shop cards (includes/dashboard/v2/cards/
 * shop.php, salesmap.php, orders.php, offers.php, fx.php): the time windows
 * of the summary, the rows each card hands its renderer, and the queries
 * they share with dashboard widgets 1, 3, 8, 15 and 16.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/sales_map.php');
require_once(PG_FUNCTIONS_DIR . '/edit_offer_f.php');

foreach (array('shop', 'salesmap', 'orders', 'offers', 'fx') as $dashboard_v2_shop_card) {
	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/' . $dashboard_v2_shop_card . '.php');
}

if (!defined('BASE_CURRENCY_SYMBOL')) {
	define('BASE_CURRENCY_SYMBOL', '$');
}

function test_dashboard_v2_shop_cards_are_built()
{
	$cards = pg_dashboard_v2_cards();

	foreach (array('shop', 'salesmap', 'orders', 'offers', 'fx') as $id) {
		pg_assert_true($cards[$id]['built'], $id);
	}

	pg_assert_same(null, $cards['salesmap']['period'], 'the sales map draws the last 30 days only');
}

function test_dashboard_v2_shop_windows_last_7_days()
{
	$midnight = mktime(0, 0, 0, 3, 10, 2026);
	$windows = pg_dashboard_v2_shop_windows(1, 0, $midnight);

	pg_assert_same(array(mktime(0, 0, 0, 3, 4, 2026), mktime(0, 0, 0, 3, 11, 2026)), $windows['now']);
	pg_assert_same(array(mktime(0, 0, 0, 2, 25, 2026), mktime(0, 0, 0, 3, 4, 2026)), $windows['before'], 'the 7 days before');
	pg_assert_same(array(mktime(0, 0, 0, 3, 4, 2026), mktime(0, 0, 0, 3, 5, 2026)), $windows['d0'], 'six days ago first');
	pg_assert_same(array($midnight, mktime(0, 0, 0, 3, 11, 2026)), $windows['d6'], 'today last');
}

function test_dashboard_v2_shop_windows_today_against_last_year()
{
	$midnight = mktime(0, 0, 0, 3, 10, 2026);
	$windows = pg_dashboard_v2_shop_windows(0, 1, $midnight);

	pg_assert_same(array($midnight, mktime(0, 0, 0, 3, 11, 2026)), $windows['now']);
	pg_assert_same(array(mktime(0, 0, 0, 3, 10, 2025), mktime(0, 0, 0, 3, 11, 2025)), $windows['before']);
}

function test_dashboard_v2_shop_columns_name_every_window()
{
	$sql = pg_dashboard_v2_shop_columns(array('now' => array(10, 20), 'd0' => array(30, 40)));

	pg_assert_contains('orders.order_date >= 10 AND orders.order_date < 20 THEN orders.total ELSE 0 END), 0) AS now_total', $sql);
	pg_assert_contains('AS now_count', $sql);
	pg_assert_contains('AS d0_total', $sql);
}

function test_dashboard_v2_shop_order_rows_say_the_state()
{
	$order = array('id' => 7, 'order_number' => 'A-7', 'status' => 'complete', 'total' => 12345, 'timestamp' => time(), 'name' => 'Ayşe', 'shipped' => false);

	$row = pg_dashboard_v2_order_row($order, true);
	pg_assert_same(array('Ayşe', 'A-7', lang('Not shipped yet'), 'warn', 'view_order.php?id=7'), array($row['text'], $row['number'], $row['note'], $row['tone'], $row['url']));
	pg_assert_contains('123', $row['amount']);

	$order['shipped'] = true;
	pg_assert_same(array(lang('Shipped'), 'good'), array_values(array_intersect_key(pg_dashboard_v2_order_row($order, true), array('note' => 1, 'tone' => 1))));

	$order['status'] = 'cancelled';
	pg_assert_same('bad', pg_dashboard_v2_order_row($order, true)['tone'], 'cancelled wins over shipped');

	$order['status'] = 'complete';
	pg_assert_same('', pg_dashboard_v2_order_row($order, false)['note'], 'no shipping, no shipping state');
}

function test_dashboard_v2_shop_offer_rows()
{
	$lists = array(
		'expiring'  => array(array('id' => 1, 'code' => 'SPRING', 'end_date' => '2026-03-12'), array('id' => 2, 'code' => '', 'end_date' => '2026-03-16')),
		'active'    => array(array('id' => 3, 'code' => 'ALWAYS', 'end_date' => PG_OFFER_OPEN_END_DATE)),
		'expired'   => array(array('id' => 4, 'code' => 'OLD', 'end_date' => '2026-01-01')),
		'sentences' => array(1 => '10% off', 3 => 'Free shipping'),
	);

	$rows = pg_dashboard_v2_offer_rows($lists, '2026-03-10');

	pg_assert_same(array('SPRING', lang('(no code)'), 'ALWAYS'), array_column($rows, 'code'), 'running offers only, ending soonest first');
	pg_assert_same(array('bad', 'warn', 'good'), array_column($rows, 'tone'));
	pg_assert_same(lang('Open-ended'), $rows[2]['days']);
	pg_assert_same('10% off', $rows[0]['note']);

	// The last day is a day the offer runs on: "0 days left" read as ended.
	$last = pg_dashboard_v2_offer_rows(array('expiring' => array(array('id' => 5, 'code' => 'LAST', 'end_date' => '2026-03-10'))), '2026-03-10');
	pg_assert_same(lang('Ends today'), $last[0]['days']);
	pg_assert_same('bad', $last[0]['tone']);
	pg_assert_same('', $rows[1]['note']);
	pg_assert_same(1, count(pg_dashboard_v2_offer_rows($lists, '2026-03-10', 1)), 'the limit holds');
}

// The coupon's figure: what the first action takes off.
function test_dashboard_v2_shop_offer_off()
{
	$pct = function ($n) {
		return lang(array('string' => '{var:1}%', 'vars' => $n));
	};

	pg_assert_same($pct('15'), pg_dashboard_v2_offer_off(array('type' => 'discount order', 'discount_order_percentage' => 15, 'discount_order_amount' => 0)));
	pg_assert_same(pg_dashboard_v2_money(500), pg_dashboard_v2_offer_off(array('type' => 'discount product', 'discount_product_percentage' => 0, 'discount_product_amount' => 500)));
	pg_assert_same($pct('10'), pg_dashboard_v2_offer_off(array('type' => 'add product', 'add_product_discount_percentage' => 10)));
	pg_assert_same('$0', pg_dashboard_v2_offer_off(array('type' => 'discount shipping', 'discount_shipping_percentage' => 100)), 'free shipping');
	pg_assert_same($pct('50'), pg_dashboard_v2_offer_off(array('type' => 'discount shipping', 'discount_shipping_percentage' => 50)));
	pg_assert_same('', pg_dashboard_v2_offer_off(array('type' => 'add product', 'add_product_discount_percentage' => 0, 'add_product_discount_amount' => 0)), 'a free gift has no figure');
	pg_assert_same('', pg_dashboard_v2_offer_off(array('type' => null)));
	pg_assert_same(array(), pg_dashboard_v2_offer_offs(array()), 'no offers, no query');
}

function test_dashboard_v2_shop_fx_rows_carry_the_last_rate()
{
	$currencies = array(
		array('id' => 1, 'base' => 1, 'code' => 'TRY', 'name' => 'Turkish Lira', 'exchange_rate' => 1),
		array('id' => 2, 'base' => 0, 'code' => 'usd', 'name' => 'US Dollar', 'exchange_rate' => 0.025),
	);
	$dates = array('2026-03-04', '2026-03-05', '2026-03-06', '2026-03-07', '2026-03-08', '2026-03-09', '2026-03-10');
	$history = array('USD' => array('2026-03-03' => 40.0, '2026-03-06' => 41.0, '2026-03-10' => 42.0));

	$rows = pg_dashboard_v2_fx_rows($currencies, $history, $dates, '₺');

	pg_assert_same(1, count($rows), 'the base currency is not a row');
	pg_assert_same('USD', $rows[0]['code']);
	pg_assert_same(array(40.0, 40.0, 41.0, 41.0, 41.0, 41.0, 42.0), $rows[0]['points'], 'a day without a rate takes the last earlier one');
	pg_assert_same('up', $rows[0]['tone']);
	pg_assert_contains('40', $rows[0]['rate'], 'one unit in the base currency: 1 / 0.025');
	pg_assert_same(lang(array('string' => 'up {var:1}%', 'vars' => pg_format_number(5, 2))), $rows[0]['change']);
}

function test_dashboard_v2_shop_fx_rows_without_history()
{
	$rows = pg_dashboard_v2_fx_rows(array(array('id' => 2, 'base' => 0, 'code' => 'EUR', 'name' => 'Euro', 'exchange_rate' => 0)), array(), array('2026-03-10'), '₺');

	pg_assert_same(array(), $rows[0]['points']);
	pg_assert_same('-', $rows[0]['rate']);
	pg_assert_same('', $rows[0]['change']);
}

// A currency worth a small part of the base (VND on a USD store) keeps four
// significant figures, as the currency list's reverse rate does; four fixed
// decimals printed 0.0000 $.
function test_dashboard_v2_shop_fx_rows_keep_a_small_rate_readable()
{
	$rows = pg_dashboard_v2_fx_rows(array(array('id' => 3, 'base' => 0, 'code' => 'VND', 'name' => 'Dong', 'exchange_rate' => 25000)), array(), array('2026-03-10'), '$');

	pg_assert_same(pg_format_number(0.00004, 8) . ' $', $rows[0]['rate']);

	$rows = pg_dashboard_v2_fx_rows(array(array('id' => 2, 'base' => 0, 'code' => 'USD', 'name' => 'US Dollar', 'exchange_rate' => 0.025)), array(), array('2026-03-10'), '₺');

	pg_assert_same(pg_format_number(40, 4) . ' ₺', $rows[0]['rate'], 'a rate above 0.001 keeps four decimals');
}

// Widget 16 writes the reverse rate the same way.
function test_dashboard_widget_16_reverse_rate_keeps_a_small_rate_readable()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_16.php');

	pg_assert_contains('pg_currency_list_inverse_decimals(', $source);
	pg_assert_true(strpos($source, 'pg_format_number((1 / $currency[\'exchange_rate\']), 5)') === false, 'no fixed five decimals');
}

function test_dashboard_v2_shop_salesmap_data_shades_the_home_country()
{
	$collect = array(
		'status' => 'ok', 'home' => 'TR', 'home_name' => 'Turkey', 'home_map' => 'tr-regions.svg',
		'periods' => array('d30' => array(
			'total' => 90000, 'count' => 9,
			'countries' => array('TR' => array('code' => 'TR', 'name' => 'Turkey', 'total' => 80000, 'count' => 8)),
			'regions' => array(
				'TR|TR-34' => array('code' => 'TR-34', 'name' => 'İstanbul', 'country' => 'TR', 'total' => 60000, 'count' => 6),
				'TR|TR-06' => array('code' => 'TR-06', 'name' => 'Ankara', 'country' => 'TR', 'total' => 20000, 'count' => 2),
				'DE|BE' => array('code' => '', 'name' => 'Berlin', 'country' => 'DE', 'total' => 10000, 'count' => 1),
			),
		)),
	);

	$data = pg_dashboard_v2_salesmap_data($collect, '/pg/assets/maps/');

	pg_assert_same('/pg/assets/maps/tr-regions.svg', $data['map_url']);
	pg_assert_same(array('İstanbul', 'Ankara'), array_column($data['rows'], 'text'), 'the home country\'s regions only');
	$shades = (array) $data['shades'];
	ksort($shades);
	pg_assert_same(array('TR-06', 'TR-34'), array_keys($shades), 'a step for each region of the map, none for Berlin');
	pg_assert_true($shades['TR-34'] > $shades['TR-06'], 'the bigger region is the darker step');
}

function test_dashboard_v2_shop_salesmap_data_without_a_home_map()
{
	$collect = array(
		'status' => 'ok', 'home' => 'DE', 'home_name' => 'Germany', 'home_map' => '',
		'periods' => array('d30' => array(
			'total' => 10000, 'count' => 1,
			'countries' => array('DE' => array('code' => 'DE', 'name' => 'Germany', 'total' => 10000, 'count' => 1)),
			'regions' => array(),
		)),
	);

	$data = pg_dashboard_v2_salesmap_data($collect, '/m/');

	pg_assert_same('/m/world-countries.svg', $data['map_url'], 'the world map instead');
	pg_assert_same('world', $data['map']);
	pg_assert_same(lang('Sales by country, last 30 days'), $data['map_label']);
	pg_assert_same(array('DE' => 4), (array) $data['shades']);
	pg_assert_same(array('Germany'), array_column($data['rows'], 'text'), 'countries instead');
	pg_assert_same(lang('Countries'), $data['rows_title']);
}

// A store without a home map shades each country that sold on the world
// map; a sale with no known country stays in the rows and moves no step.
function test_dashboard_v2_shop_salesmap_data_shades_the_world()
{
	$collect = array(
		'status' => 'ok', 'home' => 'US', 'home_name' => 'United States', 'home_map' => '',
		'periods' => array('d30' => array(
			'total' => 160000, 'count' => 16,
			'countries' => array(
				'US' => array('code' => 'US', 'name' => 'United States', 'total' => 90000, 'count' => 9),
				'?' => array('code' => '', 'name' => lang('Unknown'), 'total' => 40000, 'count' => 4),
				'DE' => array('code' => 'DE', 'name' => 'Germany', 'total' => 20000, 'count' => 2),
				'NL' => array('code' => 'NL', 'name' => 'Netherlands', 'total' => 10000, 'count' => 1),
			),
			'regions' => array(),
		)),
	);

	$data = pg_dashboard_v2_salesmap_data($collect, '/m/');
	$shades = (array) $data['shades'];

	pg_assert_same(array('US', 'DE', 'NL'), array_keys($shades), 'every country with a code, none for the unknown');
	pg_assert_true($shades['US'] > $shades['DE'] && $shades['DE'] > $shades['NL'], 'the bigger country is the darker step');
	pg_assert_same(array('US', 'DE', 'NL'), array_column($data['places'], 'id'), 'the countries name themselves, by sales');
	pg_assert_same(pg_geo_country_label('Germany', 'DE') . "\n" . pg_dashboard_v2_money(20000) . ' · ' . lang(array('string' => '{var:1} order{suffix:1}', 'vars' => '2', 'suffix' => 's')), $data['places'][1]['text']);
	pg_assert_same(4, count($data['rows']), 'the unknown keeps its row');
}

// No country that sold has a code: nothing to draw, the rows alone.
function test_dashboard_v2_shop_salesmap_data_world_without_a_country()
{
	$collect = array(
		'status' => 'ok', 'home' => '', 'home_name' => '', 'home_map' => '',
		'periods' => array('d30' => array(
			'total' => 10000, 'count' => 1,
			'countries' => array('?' => array('code' => '', 'name' => lang('Unknown'), 'total' => 10000, 'count' => 1)),
			'regions' => array(),
		)),
	);

	$data = pg_dashboard_v2_salesmap_data($collect, '/m/');

	pg_assert_same('', $data['map_url']);
	pg_assert_same('', $data['map']);
	pg_assert_same(array(), $data['places']);
}

function test_dashboard_v2_shop_salesmap_data_empty()
{
	$data = pg_dashboard_v2_salesmap_data(array('status' => 'empty', 'periods' => array()), '/m/');

	pg_assert_same(lang('There are no sales in this period.'), $data['empty']);
}

function pg_test_dashboard_v2_salesmap_collect()
{
	$region = function ($code, $name, $state, $country, $country_name, $total, $count, $cities) {
		return array('code' => $code, 'name' => $name, 'state' => $state, 'country' => $country, 'country_name' => $country_name,
			'total' => $total, 'count' => $count, 'cities' => $cities);
	};

	return array(
		'status' => 'ok', 'home' => 'TR', 'home_name' => 'Turkey', 'home_map' => 'tr-regions.svg', 'first' => 1700000000,
		'periods' => array('d30' => array(
			'from' => 1790000000, 'total' => 90000, 'count' => 9,
			'countries' => array(
				'TR' => array('code' => 'TR', 'name' => 'Turkey', 'total' => 80000, 'count' => 8),
				'DE' => array('code' => 'DE', 'name' => 'Germany', 'total' => 10000, 'count' => 1),
			),
			'regions' => array(
				'TR|TR-34' => $region('TR-34', 'İstanbul', 'Istanbul', 'TR', 'Turkey', 60000, 6,
					array(array('name' => 'Kadıköy', 'total' => 30000), array('name' => '', 'total' => 20000), array('name' => 'Beşiktaş', 'total' => 10000))),
				'TR|TR-06' => $region('TR-06', 'Ankara', 'Ankara', 'TR', 'Turkey', 20000, 1, array()),
				'DE|berlin' => $region('', 'Berlin', 'Berlin', 'DE', 'Germany', 10000, 1, array()),
			),
		)),
	);
}

// Every province of the map names itself under the pointer and the
// keyboard: the ones that sold first, in sales order, with their figures
// and best cities; the rest, in the map's own order, with "No sales".
function test_dashboard_v2_shop_salesmap_data_names_every_place()
{
	$data = pg_dashboard_v2_salesmap_data(pg_test_dashboard_v2_salesmap_collect(), '/m/');
	$places = $data['places'];

	pg_assert_same(count(pg_sales_map_tr_regions()), count($places), 'every province of the map');
	pg_assert_same(array('TR-34', 'TR-06', 'TR-01'), array_slice(array_column($places, 'id'), 0, 3), 'sold first, by sales');
	pg_assert_same("İstanbul\n" . pg_dashboard_v2_money(60000) . ' · ' . lang(array('string' => '{var:1} order{suffix:1}', 'vars' => '6', 'suffix' => 's')) . "\nKadıköy, Beşiktaş", $places[0]['text']);
	pg_assert_same("Ankara\n" . pg_dashboard_v2_money(20000) . ' · ' . lang(array('string' => '{var:1} order{suffix:1}', 'vars' => '1', 'suffix' => '')), $places[1]['text'], 'no city line without cities');
	pg_assert_same("Adana\n" . lang('No sales'), $places[2]['text']);
	pg_assert_same(array(), array_filter(array_column($places, 'url')), 'nothing opens without the orders screen');
	pg_assert_same(array(), array_filter(array_column($data['rows'], 'url')), 'nor do the rows');
	pg_assert_same(lang(array('string' => 'Sales by region in {var:1}, last 30 days', 'vars' => pg_geo_country_name('TR'))), $data['map_label'], 'the country in the reader\'s language');
}

// For a person who may work the orders, a province that sold and its row
// open the orders it counted: its country and the spelling that sold most,
// over the card's 30 days.
function test_dashboard_v2_shop_salesmap_data_links_the_orders()
{
	$data = pg_dashboard_v2_salesmap_data(pg_test_dashboard_v2_salesmap_collect(), '/m/', 6, true);
	$url = $data['places'][0]['url'];
	parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

	pg_assert_same('view_orders.php', (string) parse_url($url, PHP_URL_PATH));
	pg_assert_same('Turkey', $query['billing_country']);
	pg_assert_same('Istanbul', $query['billing_state']);
	pg_assert_same('TR', $query['billing_country_code'] ?? null, 'a province opens its own country exactly');
	pg_assert_same(date('Y', 1790000000), $query['start_year']);
	pg_assert_same('any', $query['type']);
	pg_assert_same($url, $data['rows'][0]['url'], 'the row opens the same orders');
	pg_assert_same('', $data['places'][2]['url'], 'a province that sold nothing opens nothing');

	$collect = pg_test_dashboard_v2_salesmap_collect();
	$collect['home_map'] = '';
	$data = pg_dashboard_v2_salesmap_data($collect, '/m/', 6, true);
	parse_str((string) parse_url($data['rows'][1]['url'], PHP_URL_QUERY), $query);

	pg_assert_same(array('TR', 'DE'), array_column($data['places'], 'id'), 'the world map names the countries');
	pg_assert_same($data['rows'][1]['url'], $data['places'][1]['url'], 'a country opens the same orders as its row');
	pg_assert_same(pg_geo_country_label('Germany', 'DE'), $data['rows'][1]['text'], 'a country row in the panel language');
	pg_assert_same('Germany', $query['billing_country'], 'a country row opens its country by the stored name');
	pg_assert_same('DE', $query['billing_country_code'] ?? null, 'and by its code, so the list matches that one country');
	pg_assert_false(isset($query['billing_state']));
}

// A home region of no known province ("Unknown", orders without a state)
// opens nothing: with no state to filter on, its link listed every order
// of the country, not the ones the row counted.
function test_dashboard_v2_shop_salesmap_unknown_region_opens_nothing()
{
	$collect = pg_test_dashboard_v2_salesmap_collect();
	$collect['periods']['d30']['regions']['TR|'] = array('code' => '', 'name' => lang('Unknown'), 'state' => '', 'country' => 'TR', 'country_name' => 'Turkey',
		'total' => 5000, 'count' => 1, 'cities' => array());
	$data = pg_dashboard_v2_salesmap_data($collect, '/m/', 6, true);
	$rows = array_column($data['rows'], null, 'text');

	pg_assert_true(isset($rows[lang('Unknown')]), 'the unknown keeps its row');
	pg_assert_false(isset($rows[lang('Unknown')]['url']), 'and opens nothing');
	pg_assert_true(isset($rows['Ankara']['url']), 'a province still opens its orders');
}

// EH is Western Sahara, as the shipped countries table names it: under
// "Western Samoa" an order to Western Sahara went to "Unknown" and one
// typed "Western Samoa" shaded Western Sahara instead of Samoa.
function test_dashboard_v2_shop_sales_map_western_sahara_and_samoa()
{
	pg_assert_same('Western Sahara', pg_sales_map_iso_countries()['EH']);
	pg_assert_same('EH', pg_sales_map_iso_code('Western Sahara'));
	pg_assert_same('WS', pg_sales_map_iso_code('Western Samoa'), 'Samoa\'s former name');
}

// The home map's steps rank only the provinces it draws, as the world map
// ranks only countries with a code: a big "Unknown" region (orders without
// a state) pushed the only province that sold down to a pale step.
function test_dashboard_v2_shop_salesmap_steps_rank_drawn_regions_only()
{
	$collect = pg_test_dashboard_v2_salesmap_collect();
	$collect['periods']['d30']['regions'] = array(
		'TR|' => array('code' => '', 'name' => lang('Unknown'), 'state' => '', 'country' => 'TR', 'country_name' => 'Turkey', 'total' => 60000, 'count' => 6, 'cities' => array()),
		'TR|TR-34' => array('code' => 'TR-34', 'name' => 'İstanbul', 'state' => 'Istanbul', 'country' => 'TR', 'country_name' => 'Turkey', 'total' => 10000, 'count' => 1, 'cities' => array()),
	);
	$data = pg_dashboard_v2_salesmap_data($collect, '/m/');

	pg_assert_same(array('TR-34' => 4), (array) $data['shades'], 'the one province drawn is the darkest step');
	pg_assert_same(2, count($data['rows']), 'the unknown keeps its row');
}

// A province whose orders came to nothing (a full discount) still sold:
// its tip counts its orders and it opens them, as its row does, instead of
// reading "No sales". It takes no step, as the steps rank revenue.
function test_dashboard_v2_shop_salesmap_free_orders_are_not_no_sales()
{
	$collect = pg_test_dashboard_v2_salesmap_collect();
	$collect['periods']['d30']['regions']['TR|TR-06']['total'] = 0;
	$data = pg_dashboard_v2_salesmap_data($collect, '/m/', 6, true);
	$places = array_column($data['places'], null, 'id');

	pg_assert_same("Ankara\n" . pg_dashboard_v2_money(0) . ' · ' . lang(array('string' => '{var:1} order{suffix:1}', 'vars' => '1', 'suffix' => '')), $places['TR-06']['text']);
	pg_assert_same($data['rows'][1]['url'], $places['TR-06']['url'], 'it opens the same orders as its row');
	pg_assert_false(isset(((array) $data['shades'])['TR-06']), 'no step without revenue');
}

// A country the store's countries table does not list is collected under
// its code alone (an imported order to Germany on a store listing only its
// own country); its row and tip name the country, not "DE".
function test_dashboard_v2_shop_salesmap_world_names_a_country_missing_from_the_table()
{
	$collect = array(
		'status' => 'ok', 'home' => 'US', 'home_name' => 'United States', 'home_map' => '',
		'periods' => array('d30' => array(
			'total' => 30000, 'count' => 3,
			'countries' => array(
				'US' => array('code' => 'US', 'name' => 'United States', 'total' => 20000, 'count' => 2),
				'DE' => array('code' => 'DE', 'name' => 'DE', 'total' => 10000, 'count' => 1),
			),
			'regions' => array(),
		)),
	);
	$data = pg_dashboard_v2_salesmap_data($collect, '/m/', 6, true);
	$name = pg_geo_country_label('', 'DE');

	pg_assert_true($name !== 'DE', 'the code has a name');
	pg_assert_same($name, $data['rows'][1]['text'], 'the row names the country');
	pg_assert_same($name, explode("\n", $data['places'][1]['text'])[0], 'so does its tip');
	parse_str((string) parse_url($data['rows'][1]['url'], PHP_URL_QUERY), $query);
	pg_assert_same('DE', $query['billing_country_code'] ?? null, 'the link still opens that country');
}

// A two-letter value no country has ("EU" from a marketplace, a typo) is
// kept as its own row but is no country of the world map: it took the
// darkest step from the countries drawn, and alone it drew an empty map.
function test_dashboard_v2_shop_salesmap_world_skips_codes_of_no_country()
{
	$collect = array(
		'status' => 'ok', 'home' => 'US', 'home_name' => 'United States', 'home_map' => '',
		'periods' => array('d30' => array(
			'total' => 310000, 'count' => 6,
			'countries' => array(
				'EU' => array('code' => 'EU', 'name' => 'EU', 'total' => 200000, 'count' => 3),
				'US' => array('code' => 'US', 'name' => 'United States', 'total' => 90000, 'count' => 2),
				'DE' => array('code' => 'DE', 'name' => 'Germany', 'total' => 20000, 'count' => 1),
			),
			'regions' => array(),
		)),
	);
	$data = pg_dashboard_v2_salesmap_data($collect, '/m/');

	pg_assert_same(array('US' => 4, 'DE' => 2), (array) $data['shades'], 'only countries are ranked');
	pg_assert_same(3, count($data['rows']), 'EU keeps its row');

	unset($collect['periods']['d30']['countries']['US'], $collect['periods']['d30']['countries']['DE']);
	$data = pg_dashboard_v2_salesmap_data($collect, '/m/');

	pg_assert_same('', $data['map_url'], 'no empty world map');
	pg_assert_same(array(), $data['places']);
}

// Greece is EL in EU VAT and customs data: an imported order carrying it is
// Greece, not a country of its own beside GR.
function test_dashboard_v2_shop_sales_map_greece_el()
{
	pg_assert_same('GR', pg_sales_map_iso_code('EL'));
	pg_assert_same('GR', pg_sales_map_iso_code('el'));
	pg_assert_same('GB', pg_sales_map_iso_code('UK'), 'the United Kingdom\'s UK as before');
}

// The cards read the widgets' own queries: one definition of an order, an
// offer list and a currency list.
function test_dashboard_v2_shop_cards_share_the_widget_queries()
{
	$read = function ($path) {
		return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);
	};

	pg_assert_contains('$orders = pg_dashboard_recent_orders(50);', $read('includes/dashboard/widgets/widget_8.php'));
	pg_assert_contains("pg_order_list_quick_sql('sent'", $read('includes/dashboard/widgets/widget_8.php'), 'Shipped as the orders list says it');
	pg_assert_contains('pg_dashboard_recent_orders(3)', $read('includes/dashboard/v2/cards/orders.php'));
	pg_assert_contains('$offer_lists = pg_dashboard_offer_lists($today, $deadline);', $read('includes/dashboard/widgets/widget_15.php'));
	pg_assert_contains('pg_dashboard_offer_lists(', $read('includes/dashboard/v2/cards/offers.php'));
	pg_assert_contains('$currencies = pg_dashboard_currencies();', $read('includes/dashboard/widgets/widget_16.php'));
	pg_assert_contains('pg_dashboard_best_sellers(', $read('includes/dashboard/v2/cards/shop.php'));
	pg_assert_contains('pg_sales_map_collect()', $read('includes/dashboard/v2/cards/salesmap.php'));
}

// Card texts are written with textContent, so money carries the symbol's
// character, never its HTML entity.
function test_dashboard_v2_shop_money_is_plain_text()
{
	$money = pg_dashboard_v2_money(1234567);

	pg_assert_false(strpos($money, '&#') !== false, 'no entity');
	pg_assert_same(pg_format_money(12345.67, html_entity_decode(BASE_CURRENCY_SYMBOL, ENT_QUOTES | ENT_HTML5, 'UTF-8')), $money);
	pg_assert_same('&#8378;', htmlspecialchars_decode('&#8378;'), 'the entity the store keeps is not decoded by h()-style helpers');
	pg_assert_same('₺', html_entity_decode('&#8378;', ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

// prepare_amount() returns HTML: the pipeline's orders box read
// "Average &#8378;4.180,80". No card sends it.
function test_dashboard_v2_cards_send_no_html_money()
{
	$files = glob(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/*.php');

	pg_assert_true(count($files) > 10, 'the card files are found');
	foreach ($files as $file) {
		pg_assert_false(strpos((string) file_get_contents($file), 'prepare_amount(') !== false, basename($file) . ' sends plain-text money');
	}
}

function test_dashboard_v2_shop_url_opens_a_screen_the_person_may_open()
{
	// Whoever may open the order reports: the ready report, the card's days.
	pg_assert_same('view_order_report.php?ready=sales_over_time&days=7', pg_dashboard_v2_shop_url(true, true, 7));
	pg_assert_same('view_order_report.php?ready=sales_over_time&days=1', pg_dashboard_v2_shop_url(false, true, 1));
	pg_assert_same('view_order_report.php?ready=sales_over_time&days=30', pg_dashboard_v2_shop_url(false, true));
	// The orders list for one who may open only that: a fresh view (the
	// list keeps its last filters in the session) of every type of order
	// over the card's days, as the card counts them.
	$now = strtotime('2026-11-11 15:00:00');
	pg_assert_same('view_orders.php?reset=true&type=any&start_month=11&start_day=05&start_year=2026&stop_month=11&stop_day=11&stop_year=2026', pg_dashboard_v2_shop_url(true, false, 7, $now));
	pg_assert_same('view_orders.php?reset=true&type=any&start_month=11&start_day=11&start_year=2026&stop_month=11&stop_day=11&stop_year=2026', pg_dashboard_v2_shop_url(true, false, 1, $now));
	pg_assert_same('', pg_dashboard_v2_shop_url(false, false, 7, $now));
}

// The Orders card's "See all" starts a fresh view of every type of order:
// without reset the list kept the last filters a link left in the session
// (the Operations Desk's unshipped filter, a sales map region).
function test_dashboard_v2_orders_card_opens_a_fresh_list()
{
	pg_assert_same('view_orders.php?reset=true&status=placed&type=any', pg_dashboard_v2_orders_url(), 'the cancelled orders the card lists too');
}

// A sales map region opens a fresh view of the list: its own filters only,
// none a link before it left in the session.
function test_dashboard_v2_sales_map_region_opens_a_fresh_list()
{
	$url = pg_sales_map_orders_url('Turkey', 'İzmir', strtotime('2026-10-31'), 0);
	parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

	pg_assert_same('true', $query['reset'] ?? null, 'the list starts fresh');
	pg_assert_same(array('complete_or_exported', 'any', 'Turkey', 'İzmir'), array($query['status'], $query['type'], $query['billing_country'], $query['billing_state']));
	pg_assert_false(isset($query['billing_country_code']), 'no code given, none sent');

	parse_str((string) parse_url(pg_sales_map_orders_url('Niger', '', 0, 0, 'NE'), PHP_URL_QUERY), $query);
	pg_assert_same(array('Niger', 'NE'), array($query['billing_country'], $query['billing_country_code']), 'the name for the field, the code for the exact match');
}

// The days the card counts, and the report counting the same first day:
// the card's window starts days - 1 days before today's midnight.
function test_dashboard_v2_shop_days_match_the_ready_report()
{
	pg_assert_same(1, pg_dashboard_v2_shop_days(0));
	pg_assert_same(7, pg_dashboard_v2_shop_days(1));
	pg_assert_same(30, pg_dashboard_v2_shop_days(2));
	pg_assert_same(30, pg_dashboard_v2_shop_days(9));

	$now = strtotime('2026-11-11 15:00:00');
	$midnight = strtotime(date('Y-m-d', $now));

	foreach (array(0, 1, 2) as $period) {
		$days = pg_dashboard_v2_shop_days($period);
		$windows = pg_dashboard_v2_shop_windows($period, 0, $midnight);
		$range = pg_ready_report_range(pg_ready_reports()['sales_over_time'], $days, $now);

		pg_assert_same($windows['now'][0], mktime(0, 0, 0, (int) $range['start_month'], (int) $range['start_day'], (int) $range['start_year']), 'period ' . $period);
	}
}

// The stock figures one query sums (widget 3's and the Stock part's), cleaned
// into integers: the stock value is in minor units, rounded half away from
// zero, never cut.
function test_dashboard_stock_summary_from_row()
{
	dashboard_v2_shop_test_widgets();

	pg_assert_same(
		array('products' => 248, 'pieces' => 9986, 'value' => 128450000, 'out' => 7, 'closed_pieces' => 0, 'closed_value' => 0),
		pg_dashboard_stock_summary_from_row(array('product_count' => '248', 'quantity_total' => '9986', 'stock_value' => '128450000', 'out_of_stock_count' => '7'))
	);
	pg_assert_same(12346, pg_dashboard_stock_summary_from_row(array('stock_value' => '12345.5'))['value'], 'rounded, not cut');
	pg_assert_same(20000, pg_dashboard_stock_summary_from_row(array('stock_value' => '62000', 'supplier_value' => '42000'))['value'], 'what a supplier holds is not worth anything to the shop');
	pg_assert_same(array('products' => 0, 'pieces' => 0, 'value' => 0, 'out' => 0, 'closed_pieces' => 0, 'closed_value' => 0), pg_dashboard_stock_summary_from_row(false), 'a failed query reads as zero');
}

// The Stock part: three tiles from a fixed summary, the out of stock one a
// link in the rose tone for a reader the Operations Desk gives that link.
function test_dashboard_v2_shop_stock_tiles()
{
	$stock = pg_dashboard_v2_shop_stock(array('products' => 248, 'pieces' => 9986, 'value' => 128450000, 'out' => 7), true);

	pg_assert_same(lang('Stock'), $stock['title']);
	pg_assert_same(3, count($stock['tiles']));
	// The count is every product whose stock is tracked, those at zero
	// too: "Products with stock" read 4 beside "Out of Stock 2".
	pg_assert_same(lang('Products tracked'), $stock['tiles'][0]['label'], 'tracked products, not products in stock');
	pg_assert_same(pg_format_number(248, 0), $stock['tiles'][0]['text']);
	pg_assert_same(lang(array('string' => '{var:1} piece{suffix:1}', 'vars' => pg_format_number(9986, 0), 'suffix' => 's')), $stock['tiles'][0]['note']);
	pg_assert_same(pg_dashboard_v2_money(128450000), $stock['tiles'][1]['text'], 'the value in money, as text');
	pg_assert_same('7', $stock['tiles'][2]['text']);
	pg_assert_same('bad', $stock['tiles'][2]['tone'], 'rose above zero');
	pg_assert_same('view_products.php?filter=out_of_stock_products', $stock['tiles'][2]['url']);
	pg_assert_same('', $stock['tiles'][0]['url'] . $stock['tiles'][1]['url'], 'only the out of stock tile links');
}

// Nothing in stock and nothing out: the tiles read zero, the out of stock one
// quiet; a reader without the products list gets no link.
function test_dashboard_v2_shop_stock_zero_and_no_link()
{
	$stock = pg_dashboard_v2_shop_stock(array('products' => 0, 'pieces' => 0, 'value' => 0, 'out' => 0), false);

	pg_assert_same('0', $stock['tiles'][0]['text']);
	pg_assert_same(lang(array('string' => '{var:1} piece{suffix:1}', 'vars' => '0', 'suffix' => 's')), $stock['tiles'][0]['note']);
	pg_assert_same(pg_dashboard_v2_money(0), $stock['tiles'][1]['text']);
	pg_assert_same('', $stock['tiles'][2]['tone'], 'quiet at zero');
	pg_assert_same(lang('All in stock'), $stock['tiles'][2]['note']);
	pg_assert_same('', $stock['tiles'][2]['url'], 'no link without the products list');

	$one = pg_dashboard_v2_shop_stock(array('products' => 1, 'pieces' => 1, 'value' => 0, 'out' => 1), false);
	pg_assert_same(lang(array('string' => '{var:1} piece{suffix:1}', 'vars' => '1', 'suffix' => '')), $one['tiles'][0]['note'], 'one piece');
}

// Ecommerce Summary holds the Stock part, on from the start.
function test_dashboard_v2_shop_holds_the_stock_part()
{
	$parts = pg_dashboard_v2_card_parts();

	pg_assert_same(1, $parts['shop']['stock']['default'] ?? null);
	pg_assert_same(0, $parts['shop']['stock']['every'] ?? null, 'read with the card');
}

function dashboard_v2_shop_test_widgets()
{
	if (!defined('PG_DASHBOARD_WIDGETS')) {
		define('PG_DASHBOARD_WIDGETS', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_9.php');
}
