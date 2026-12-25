<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the way a room is asked for on the Hotel design template: a
 * board plan chosen on a room's page keeps the room, the lists of booking
 * requests show the children beside the adults and the staff's list is searched
 * by the days of the stay.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/design_template_hotel_assembly_test.php');

function _test_shh_nodes($widget)
{
	$tpl = _test_ht_asm_tpl();
	$nodes = array();
	_test_ht_asm_tpl_nodes($tpl['widgets'][$widget]['tree'], $nodes);
	return $nodes;
}

function test_small_hotel_plan_on_a_room_page_keeps_the_room()
{
	$plans = array();
	foreach (_test_shh_nodes('room_detail') as $node) {
		if (($node['props']['text'] ?? '') !== lang('Ask with this plan')) continue;
		pg_assert_same('__page_link', $node['props']['_bindings']['href'] ?? '', 'the link takes the record\'s values');
		$params = array();
		foreach (pg_sw_page_link_spec($node['props']['_bindParams']['href'])['params'] as $p) $params[$p['name']] = $p['token'] ?? ('text:' . $p['text']);
		pg_assert_same('name', $params['room'] ?? '', 'this room');
		$plans[] = $params['plan'] ?? '';
	}
	pg_assert_same(array('text:' . lang('Room Only'), 'text:' . lang('Bed and Breakfast'), 'text:' . lang('Half Board')), $plans);
}

function test_small_hotel_request_lists_show_the_children()
{
	foreach (array('my_bookings_list', 'staff_bookings_list') as $widget) {
		$bound = array();
		foreach (_test_shh_nodes($widget) as $node) $bound[] = $node['props']['_bindings']['text'] ?? '';
		pg_assert_true(in_array('adults', $bound, true) && in_array('children', $bound, true), $widget);
	}
}

function test_small_hotel_desk_searches_by_the_day()
{
	$tpl = _test_ht_asm_tpl();
	$fields = $tpl['widgets']['staff_bookings_list']['config']['search_fields'];
	pg_assert_true(in_array('arrival_date', $fields, true) && in_array('departure_date', $fields, true));
}
