<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Edge cases of the pure parts of includes/fn/shipping_methods.php: the
 * list's state word at the exact start and end second and for a row
 * missing its fields, the service list against the column, the carrier a
 * link sets, the services a driver lists, and the real-time rate rule
 * without a service.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Checkout offers a method while start_time <= NOW() <= end_time: the list
// calls it offered on both edge seconds and Inactive one second outside.
function test_shipping_method_state_on_the_edges()
{
	$method = array('status' => 'enabled', 'start_time' => '2026-12-01 00:00:00', 'end_time' => '2026-12-31 23:59:59');

	pg_assert_same('', pg_shipping_method_list_state($method, '2026-12-01 00:00:00'), 'the start second');
	pg_assert_same('', pg_shipping_method_list_state($method, '2026-12-31 23:59:59'), 'the end second');
	pg_assert_same('Inactive', pg_shipping_method_list_state($method, '2026-11-30 23:59:59'), 'a second early');
	pg_assert_same('Inactive', pg_shipping_method_list_state($method, '2027-01-01 00:00:00'), 'a second late');
}

// A row missing its status is not offered; one switched off is Disabled
// whatever its times; an enabled row without times reads as checkout's
// query reads it (no end: never offered).
function test_shipping_method_state_of_missing_fields()
{
	$now = '2026-12-19 12:00:00';

	pg_assert_same('Disabled', pg_shipping_method_list_state(array(), $now), 'empty row');
	pg_assert_same('Disabled', pg_shipping_method_list_state(array('status' => ''), $now), 'blank status');
	pg_assert_same('Disabled', pg_shipping_method_list_state(array('status' => 'disabled', 'start_time' => '2030-01-01 00:00:00', 'end_time' => '2020-01-01 00:00:00'), $now), 'off wins over times');
	pg_assert_same('Inactive', pg_shipping_method_list_state(array('status' => 'enabled'), $now), 'no times');
	pg_assert_same('Inactive', pg_shipping_method_list_state(array('status' => 'enabled', 'start_time' => '1000-01-01 00:00:00', 'end_time' => '0000-00-00 00:00:00'), $now), 'a zero end');
	pg_assert_same('', pg_shipping_method_list_state(array('status' => 'enabled', 'start_time' => '1000-01-01 00:00:00', 'end_time' => '9999-12-31 23:59:59'), $now), 'the screen defaults');
}

// The service picker offers exactly the column's ENUM values, each once,
// none blank; FedEx has no real-time rate, USPS and UPS have.
function test_shipping_method_services_and_realtime_rule()
{
	$services = pg_shipping_method_services();

	pg_assert_same(count($services), count(array_unique($services)), 'no service twice');
	pg_assert_false(in_array('', $services, true), 'no blank service');

	foreach ($services as $service) {
		pg_assert_same(strpos($service, 'fedex') !== 0, pg_shipping_method_has_realtime_rate($service, ''), $service);
	}

	pg_assert_false(pg_shipping_method_has_realtime_rate('', ''), 'no service, no link');
	pg_assert_false(pg_shipping_method_has_realtime_rate(null, null), 'null');
}

// The carrier a link sets, when the service code is blank, odd or names a
// carrier the driver does not ship with; an unlinked method keeps its own
// carrier only when no link had set it.
function test_shipping_method_link_carrier_edges()
{
	$carriers = array('yurtici', 'aras', 'ptt');

	pg_assert_same('', pg_shipping_method_link_carrier('geliver', '', $carriers, 'aras', ''), 'the cheapest of any carrier');
	pg_assert_same('', pg_shipping_method_link_carrier('geliver', '---', $carriers, '', ''), 'no word in the code');
	pg_assert_same('ptt', pg_shipping_method_link_carrier('geliver', ' PTT-standart ', $carriers, '', ''), 'case and spaces');
	pg_assert_same('', pg_shipping_method_link_carrier('geliver', 'mng_standart', $carriers, 'mng', ''), 'a carrier the driver does not list');
	pg_assert_same('', pg_shipping_method_link_carrier('geliver', 'standart_yurtici', $carriers, '', ''), 'the carrier must lead the code');
	pg_assert_same('', pg_shipping_method_link_carrier('geliver', 'aras', null, '', ''), 'no carrier list');
	pg_assert_same('aras', pg_shipping_method_link_carrier('', '', $carriers, 'aras', ''), 'unlinked keeps a carrier set by hand');
	pg_assert_same('', pg_shipping_method_link_carrier('', 'aras', $carriers, 'aras', 'geliver'), 'a removed link takes its carrier');
}

// A driver's service list: non-array answers give none; blank and long
// codes are dropped; a missing or non-text name is the code.
function test_shipping_method_label_services_clean_edges()
{
	pg_assert_same(array(), pg_shipping_method_label_services_clean(null), 'null info');
	pg_assert_same(array(), pg_shipping_method_label_services_clean(array('services' => 'x')), 'services not a list');
	pg_assert_same(array(), pg_shipping_method_label_services_clean(array()), 'no services key');

	$clean = pg_shipping_method_label_services_clean(array('services' => array(
		' A ' => ' Standard ',
		''    => 'Blank code',
		'   ' => 'Spaces code',
		str_repeat('x', 65) => 'Too long',
		str_repeat('ş', 64) => 'Longest',
		'B'   => array('not text'),
		'C'   => '  ',
		7     => 'Numeric',
	)));

	pg_assert_same(array('A' => 'Standard', str_repeat('ş', 64) => 'Longest', 'B' => 'B', 'C' => 'C', '7' => 'Numeric'), $clean);
}

// A posted link with an empty driver or only a colon links nothing; the
// service is cut to the column after it is trimmed.
function test_shipping_method_label_link_decide_edges()
{
	$drivers = array('geliver' => array('name' => 'Geliver', 'services' => array('YURTICI_STANDART' => 'Yurtiçi')));
	$none = array('label_driver' => '', 'label_service' => '');

	pg_assert_same($none, pg_shipping_method_label_link_decide(':', '', $drivers, array('geliver')), 'only a colon');
	pg_assert_same($none, pg_shipping_method_label_link_decide(':x', '', $drivers, array('geliver')), 'no driver');
	pg_assert_same($none, pg_shipping_method_label_link_decide('geliver', '', $drivers, array('geliver')), 'no colon');
	pg_assert_same($none, pg_shipping_method_label_link_decide(null, '', $drivers, array('geliver')), 'null');
	pg_assert_same(array('label_driver' => 'geliver', 'label_service' => 'a:b'), pg_shipping_method_label_link_decide(' geliver:a:b ', '', $drivers, array()), 'a colon inside the service');
	pg_assert_same(64, strlen(pg_shipping_method_label_link_decide('geliver:' . str_repeat('x', 70), '', $drivers, array())['label_service']), 'cut to 64');
}
