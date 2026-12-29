<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A parcel whose row names no carrier shows the same carrier in every place:
 * the one chosen on its address's shipping method, else the one the method's
 * code spells, the site's default, the number's shape (pg_shipment_methods()
 * and pg_shipment_view(), includes/fn/shipping.php). The link reported to a
 * marketplace keeps its own rule (mp_sync_shipment_link()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The outbound files only declare functions behind init.php's gate.
if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/sync.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_payments_bulk.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/delivery_scorecard.php');

function shipment_method_test_view($carrier, $code, $row, $default = '')
{
	return pg_shipment_view($row, pg_shipment_method($carrier, $code), $default)['carrier'];
}

function test_shipment_method_the_order_carriers_are_read_in()
{
	$ups_shape = array('number' => '12345678901', 'carrier' => '');

	pg_assert_same('dhl', shipment_method_test_view('dhl', 'STD', $ups_shape, 'yurtici'), 'chosen on the method: before the default and the shape');
	pg_assert_same('dhl', shipment_method_test_view(' dhl ', 'Aras Kargo', $ups_shape), 'and before the code');
	pg_assert_same('aras', shipment_method_test_view('', 'Aras Kargo', $ups_shape, 'yurtici'), 'none chosen: the code');
	pg_assert_same('aras', shipment_method_test_view(null, 'Aras Kargo', $ups_shape, 'yurtici'), 'the method was deleted since: the code the address kept');
	pg_assert_same('aras', shipment_method_test_view('gone-courier', 'Aras Kargo', $ups_shape), 'a carrier the store no longer knows: the code');
	pg_assert_same('yurtici', shipment_method_test_view('gone-courier', 'STD', $ups_shape, 'yurtici'), 'nor the code: the default');
	pg_assert_same('ups', shipment_method_test_view('', 'STD', $ups_shape), 'nothing named: the shape');
	pg_assert_same('mng', shipment_method_test_view('dhl', 'STD', array('number' => '12345678901', 'carrier' => 'mng'), 'yurtici'), 'the parcel\'s own carrier first');

	$typed = pg_shipment_view(array('number' => '12345678901', 'carrier' => 'Corner Courier'), pg_shipment_method('dhl', 'STD'), 'yurtici');
	pg_assert_same(array('Corner Courier', ''), array($typed['carrier_name'], $typed['url']), 'a carrier typed on the parcel is not replaced');

	$link = pg_shipment_view(array('number' => '1', 'tracking_url' => 'https://parcels.example/1'), pg_shipment_method('dhl', 'STD'), '');
	pg_assert_same('https://parcels.example/1', $link['url'], 'nor its own link');
}

// The readers with the database replaced: addresses 1 to 5 of one order, all
// with a parcel. 1 and 4 have two methods of the same code, 2's method was
// deleted, 3's carrier is no longer known, 5's parcel has its own carrier.
function shipment_method_test_run($steps)
{
	$functions = array(
		'pg_email_idn_ready', 'pg_email_domain_ascii', 'pg_email_one_spelling',
		'pg_transliterate_ascii_table', 'pg_transliterate_to_ascii', 'pg_shipping_carriers', 'pg_shipping_carrier_exists', 'pg_shipping_carrier', 'pg_shipping_method_carrier',
		'pg_shipping_carrier_text', 'pg_shipping_carrier_names', 'pg_shipping_default_carrier', 'pg_shipment_tracking_url_clean',
		'pg_shipment_statuses', 'pg_shipment_rows', 'pg_shipment_rows_told', 'pg_shipment_method', 'pg_shipment_methods', 'pg_shipment_view', 'pg_shipment_api_parcel',
		'pg_shipment_api_parcels', 'pg_shipment_merge_fields', 'pg_shipment_mail_fields', 'pg_sms_order_shipped_fields',
		'pg_shipment_lookup', 'pg_shipment_lookup_pick_order', 'pg_shipment_lookup_matches', 'pg_shipment_lookup_email', 'pg_shipment_lookup_parcels',
		'pg_order_payments_carrier', 'pg_sw_order_parcels', 'pg_order_page_parcels',
	);

	$source = '';

	foreach ($functions as $function) {
		$source .= pg_test_function_source($function) . "\n";
	}

	return pg_test_php_run('define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ");\n" . $source . <<<'PHP'
$ready = true;
$asked = array();
function e($text) { return addslashes($text); }
function pg_shipment_rows_ready() { return $GLOBALS['ready']; }
function pg_shipment_recipient_names($ship_to_ids) { return ''; }
function pg_shipment_still_to_come($ship_to_ids) { return ''; }
function db_items($sql) {
	if (strpos($sql, 'shipping_method_code') !== false) {
		$GLOBALS['asked'][] = preg_replace('/\s+/', ' ', $sql);
		$all = array(
			1 => array('dhl', 'STD'), 2 => array(null, 'Aras Kargo'), 3 => array('gone-courier', 'STD'), 4 => array('dpd', 'STD'), 5 => array('dhl', 'STD'));
		preg_match('/ship_tos\.id IN \(([\d, ]+)\)/', $sql, $ids);
		$rows = array();
		// The database answers in its own order.
		foreach (array_reverse($all, true) as $id => $method) {
			if (in_array((string) $id, explode(', ', $ids[1]), true)) {
				$rows[] = array('id' => (string) $id, 'shipping_method_code' => $method[1], 'method_carrier' => $GLOBALS['ready'] ? $method[0] : '');
			}
		}
		return $rows;
	}
	if (strpos($sql, 'FROM orders') !== false) {
		return array(array('id' => 7, 'status' => 'complete', 'billing_email_address' => 'buyer@example.com'));
	}
	if (strpos($sql, 'SELECT id FROM ship_tos') !== false) {
		return array(array('id' => '1'), array('id' => '2'), array('id' => '3'), array('id' => '4'), array('id' => '5'));
	}
	$parcel = function ($id) { return array('id' => $id, 'order_id' => '7', 'ship_to_id' => $id, 'number' => '1234567890' . $id, 'carrier' => ($id === '5') ? 'mng' : ''); };
	if (preg_match("/ship_to_id = '(\d+)'/", $sql, $id)) {
		return array($parcel($id[1]));
	}
	return array($parcel('1'), $parcel('1'));
}

PHP
	. $steps . "\necho json_encode(\$out);");
}

function shipment_method_test_check($steps, $expected, $label)
{
	$run = shipment_method_test_run($steps);

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same($expected, $run, $label);
}

function test_shipment_methods_are_read_at_once_by_the_methods_id()
{
	shipment_method_test_check('
		$fifty = array();
		for ($i = 0; $i < 50; $i++) { $fifty[] = array("5", 4, "2", 1, 3)[$i % 5]; }
		$methods = pg_shipment_methods($fifty);
		$out = array(array_keys($methods), array_values($methods), count($asked), strpos($asked[0], "ON shipping_methods.id = ship_tos.shipping_method_id") !== false);',
		array(array(5, 4, 2, 1, 3), array('dhl', 'dpd', 'Aras Kargo', 'dhl', 'STD'), 1, true),
		'fifty parcels, one query; the order asked; two methods of one code keep their own carriers');

	shipment_method_test_check('
		$out = array(pg_shipment_methods(array()), pg_shipment_methods(array("0", null, -3, "x")), count($asked), pg_shipment_methods(array(0, 9, 1)));',
		array(array(), array(), 0, array('9' => '', '1' => 'dhl')),
		'a digital order asks nothing; an address that is gone has no method');

	shipment_method_test_check('
		$ready = false;
		$out = array(pg_shipment_methods(array(1)), strpos($asked[0], "shipping_methods") !== false);',
		array(array('1' => 'STD'), false),
		'before the carrier column the code alone, and the column is not named');
}

function test_shipment_method_every_reader_names_the_same_carrier()
{
	$named = array('DHL', 'Aras Kargo', 'Yurtiçi Kargo', 'DPD', 'MNG Kargo');

	shipment_method_test_check('
		define("ECOMMERCE_DEFAULT_TRACKING_PROVIDER", "yurtici");
		$fields = array_column(pg_shipment_mail_fields(array(1, 2, 3, 4, 5)), "data", "name");
		$mail_queries = count($asked);
		$sms = $api = $page = $widget = array();
		$methods = pg_shipment_methods(array(1, 2, 3, 4, 5));
		foreach (array(1, 2, 3, 4, 5) as $id) {
			$sms[] = pg_sms_order_shipped_fields($id, array("1234567890" . $id))["carrier"];
			$api[] = pg_shipment_api_parcels($id)[0]["carrier_name"];
			$page[] = pg_order_page_parcels(pg_shipment_rows($id), $methods[$id], "yurtici")[0]["carrier_name"];
			$widget[] = pg_sw_order_parcels(array(array("number" => "1234567890" . $id, "ship_to_id" => (string) $id, "carrier" => ($id === 5) ? "mng" : "")), "yurtici", $methods)[0]["carrier"];
		}
		$found = pg_shipment_lookup("1001", "buyer@example.com");
		$out = array(explode(", ", $fields["carrier_name"]), $mail_queries, $sms, $api, $page, $widget, array_column($found, "carrier_name"), pg_order_payments_carrier(array(7)));',
		array($named, 1, $named, $named, $named, $named, $named, 'DHL'),
		'e-mail, SMS, API and webhook, order page, widget, parcel lookup, the bulk payment\'s fee');

	shipment_method_test_check('
		$found = pg_shipment_lookup("1001", "buyer@example.com");
		$out = array(array_column($found, "carrier_name"), array_unique(array_map(function ($parcel) { return implode(",", array_keys($parcel)); }, $found)));',
		array(array('DHL', 'Aras Kargo', 'UPS', 'DPD', 'MNG Kargo'), array('number,carrier_name,url,status,shipped_at,delivered_at')),
		'without a site default the shape; a guest is told no more than before');
}

// The screens that cannot be drawn without a database: none hands the
// method's code to the readers.
function test_shipment_method_no_place_passes_the_code_itself()
{
	$places = array(
		'view_order.php', 'print_order.php', 'get_view_order_screen_content.php', 'update_order.php', 'shipworks.php',
		'includes/fn/widgets.php', 'includes/fn/delivery_problems.php', 'includes/fn/returns.php', 'includes/fn/order_payments_bulk.php',
		'includes/fn/sms_messages.php', 'includes/fn/shipment_lookup.php', 'includes/fn/shipping.php', 'includes/api/resources/orders.php',
	);

	foreach ($places as $place) {
		foreach (pg_test_read_source_lines(PG_FUNCTIONS_DIR . '/' . $place) as $number => $line) {
			if (preg_match('/(pg_shipment_view|pg_order_page_parcels|pg_shipment_api_parcels?)\(/', $line) && (strpos($line, 'function ') === false)) {
				pg_assert_true(strpos($line, 'method_code') === false, $place . ':' . ($number + 1) . ' reads pg_shipment_methods()');
			}
		}
	}

	foreach (array('view_order.php', 'print_order.php', 'get_view_order_screen_content.php', 'includes/fn/widgets.php', 'includes/fn/delivery_problems.php', 'includes/fn/returns.php', 'includes/api/resources/orders.php') as $place) {
		pg_assert_contains('pg_shipment_methods(array', pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $place), $place);
	}
}

// A link a marketplace was given cannot be taken back: a carrier chosen on
// the shipping method is not one somebody named for this parcel.
function test_shipment_method_carrier_is_not_reported_to_a_marketplace()
{
	$row = array('id' => 1, 'number' => '9988776655', 'carrier' => '', 'tracking_url' => '', 'source' => 'panel');

	pg_assert_same('dhl', shipment_method_test_view('dhl', 'STD', $row), 'the screens name the method\'s carrier');
	pg_assert_same(null, mp_sync_shipment_link(array($row), 'STD', ''), 'the job waits');
	pg_assert_same(null, mp_sync_shipment_link(array($row), 'STD', 'yurtici'), 'also with a site default');
	pg_assert_same('dhl', mp_sync_shipment_link(array(array('carrier' => 'dhl') + $row), 'STD', '')['carrier'], 'named on the parcel: reported');

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/outbound/sync.php');
	pg_assert_contains("mp_sync_shipment_link(pg_shipment_rows((int)\$ship_to['id']), (string)\$ship_to['shipping_method_code'], \$default)", $source, 'the job passes the code');
	pg_assert_same(false, strpos(preg_replace('~^\s*//.*$~m', '', $source), 'pg_shipment_methods('), 'and never the method\'s carrier');
}

// What a list and a report count a parcel under is what the order screen
// names, for every way a carrier is found.
function test_shipment_method_a_report_counts_what_the_screens_name()
{
	$numbers = array('12345678901', '1z999aa10123456784', '9400 1000 0000 0000 0000 00', 'ea123456789us', 'AB-1', '');

	foreach (array('', 'dhl', 'DHL', 'Corner Courier') as $own) {
		foreach (array('dhl', '', null, 'gone-courier') as $chosen) {
			foreach (array('STD', 'Aras Kargo', 'UPS-5DAY', '') as $code) {
				foreach (array('', 'yurtici') as $default) {
					foreach ($numbers as $number) {
						$row  = array('number' => $number, 'carrier' => $own, 'method_carrier' => $chosen, 'shipping_method_code' => $code);
						$view = pg_shipment_view($row, pg_shipment_method($chosen, $code), $default);
						pg_assert_same(($view['carrier'] !== '') ? $view['carrier'] : $view['carrier_name'],
							pg_shipment_carrier_shown($row, $default), json_encode($row) . ' default ' . $default);
					}
				}
			}
		}
	}

	$state = array();
	$parcel = array('number' => 'AB-1', 'shipped_at' => 1764547200, 'delivered_at' => 0, 'status' => 'in_transit', 'shipping_method_code' => 'STD');
	pg_delivery_scorecard_add($state, pg_shipment_carriers_shown(array(
		$parcel + array('carrier' => 'dhl', 'method_carrier' => ''),
		$parcel + array('carrier' => 'DHL', 'method_carrier' => ''),
		$parcel + array('carrier' => '', 'method_carrier' => 'dhl'),
		$parcel + array('carrier' => '', 'method_carrier' => null),
	)), false, 'UTC');
	pg_assert_same(array('dhl' => 3, '' => 1), array_map(function ($carrier) { return $carrier['all']['parcels']; }, $state['2025-12']), 'the scorecard\'s rows');
}

// Every walk that groups parcels by carrier reads the method with the row.
function test_shipment_method_the_delivery_walks_read_the_method()
{
	foreach (array('pg_delivery_scorecard_read', 'pg_delivery_tower_summary_run', 'pg_delivery_tower_parcel_query') as $name) {
		$source = pg_test_function_source($name);
		pg_assert_contains('shipping_methods.carrier AS method_carrier', $source, $name);
		pg_assert_contains('ship_tos.shipping_method_code', $source, $name);
		pg_assert_contains('shipping_methods.id = ship_tos.shipping_method_id', $source, $name . ': by the method\'s id');
		pg_assert_contains('shipping_tracking_numbers.number,', $source, $name . ': the shape needs the number');
	}
	foreach (array('pg_delivery_scorecard_read', 'pg_delivery_tower_summary_run', 'pg_delivery_tower_pass_run') as $name) {
		pg_assert_contains('pg_shipment_carriers_shown(', pg_test_function_source($name), $name);
	}
}

// The number patterns in SQL's own words match what the PHP ones match.
function test_shipment_method_sql_patterns_match_the_php_ones()
{
	$numbers = array('12345678901', '1234 5678 901', '1Z999AA10123456784', '1Z 999 AA1 01 2345 678 4', '1z999aa10123456784', 'T1234567890', 'x12345678901', '-12345678901-',
		'123456789012', '123456789012345', '9612345678901234567890', '98001234567', '9800 1234 5678', '9800 1234 5678 901', '9274891234567890123456', '9261291234567890123456',
		'123456789012345678901234567890', '91123', '12345678901234567890', 'EA123456789CH', 'E1123456789CH', '9123456789012345', '9400100000000000000000', 'RR123456789US', 'RR123456789us',
		"\xC3\xBC12345678901", '12345678901_', 'AB-1', '2');
	$tried = 0;

	foreach (pg_shipping_carriers() as $carrier => $entry) {
		foreach ($entry['patterns'] as $pattern) {
			$sql = pg_shipping_carrier_sql_pattern($pattern);
			pg_assert_same(0, preg_match('/[\\\\?\']/', $sql), $sql . ': nothing SQL or db_q() reads for itself');
			foreach ($numbers as $number) {
				pg_assert_same(preg_match($pattern, $number), preg_match('/' . $sql . '/', $number), $carrier . ' ' . $pattern . ' on ' . $number);
				$tried++;
			}
		}
	}

	pg_assert_true($tried > 200);
}

// The expression asks in the order the screens read in, and leaves nothing
// for db_q() to fill.
function test_shipment_method_sql_reads_in_the_same_order()
{
	$methods = array('dhl' => array(1, 4), 'dpd' => array(2));
	$codes   = array('aras' => array('_utf8mb4 0x' . bin2hex('Aras ?')));
	$sql     = pg_shipment_carrier_sql_case('own', $methods, $codes, '');
	$order   = array("own = 'dhl' THEN 'dhl'", "COALESCE(own, '') <> '' THEN own", "shipping_method_id IN (1, 4) THEN 'dhl'", "shipping_method_id IN (2) THEN 'dpd'",
		'shipping_method_code IN (_utf8mb4 0x' . bin2hex('Aras ?') . ") THEN 'aras'", "REGEXP", "THEN 'ups'", "THEN 'fedex'", "THEN 'usps'", "ELSE '' END");
	$at = -1;
	foreach ($order as $piece) {
		$next = strpos($sql, $piece, $at + 1);
		pg_assert_true($next !== false, $piece);
		$at = (int) $next;
	}
	pg_assert_same(false, strpos($sql, '?'));

	$sql = pg_shipment_carrier_sql_case('own', $methods, $codes, 'yurtici');
	pg_assert_contains("ELSE 'yurtici' END", $sql);
	pg_assert_same(false, strpos($sql, 'REGEXP'), 'the default comes before the shape');
}
