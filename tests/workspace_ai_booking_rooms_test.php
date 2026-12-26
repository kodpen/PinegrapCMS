<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rooms and devices of bookings as the assistants read and
 * propose them: Pinegrap AI's reads of the rooms, a room's day and the
 * services' needs (ai_module_reads.php), and the change kinds booking_room
 * and booking_needs (ai_booking_room_kinds.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/booking_rooms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resource_settings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');

function test_workspace_ai_booking_rooms_reads()
{
	$kinds = ws_ai_module_reads_catalogue();

	pg_assert_same(array('limit' => '20'), ws_ai_module_reads_query($kinds['booking_rooms'], array(), array('limit', 'cursor')));
	pg_assert_same('bookings.resources.get', $kinds['booking_rooms']['get'], 'one by its id');
	pg_assert_same(array('day' => '2027-03-02'), ws_ai_module_reads_query($kinds['booking_room_day'], array('of_id' => 4, 'from' => '2027-03-02'), array('day')), 'the room is in the path');
	pg_assert_same(array('resource_id' => '4', 'from' => '2027-03-02'), ws_ai_module_reads_query($kinds['bookings'], array('of_id' => 4, 'from' => '2027-03-02'), array()), 'the bookings of one room');

	foreach (array('booking_rooms', 'booking_room_day', 'booking_services') as $kind) {
		pg_assert_same('bookings:read', $kinds[$kind]['scope'], $kind);
		pg_assert_same(array('area' => '', 'about' => 'bookings'), ws_assist_reading_of('read_module', $kind), $kind . ' is told as a booking read');
	}
}

function test_workspace_ai_booking_rooms_day_in_the_sites_time()
{
	$told = ws_booking_move_times_told(array(
		'bookings'   => array(array('id' => 7, 'start_at' => gmdate('Y-m-d\TH:i:s\Z', strtotime('2027-03-02 10:00')), 'end_at' => gmdate('Y-m-d\TH:i:s\Z', strtotime('2027-03-02 11:30')))),
		'out_of_use' => array(),
	));

	pg_assert_same(array('id' => 7, 'start' => '2027-03-02 10:00', 'end' => '2027-03-02 11:30'), $told['bookings'][0]);
}

function test_workspace_ai_booking_rooms_kinds()
{
	$kinds = ws_ai_br_kinds(true);

	pg_assert_same(array(), ws_ai_br_kinds(false), 'none before the upgrade');
	pg_assert_same(array('create', 'update'), $kinds['booking_room']['actions'], 'switched off, never deleted');
	pg_assert_same(array('update'), $kinds['booking_needs']['actions']);

	foreach ($kinds as $type => $kind) {
		pg_assert_true(!empty($kind['ask_always']), $type . ' is asked every time');
		pg_assert_same(array_keys($kind['fields']), $kind['tier3'], $type . ': every field');
		pg_assert_same('asks', ws_talk_leave_kinds()[$type], $type . ' under no leave');
		pg_assert_same('', ws_ai_store_scope_refusal($type, array('bookings:read', 'bookings:write')));
		pg_assert_contains('bookings:write', ws_ai_store_scope_refusal($type, array('bookings:read')), $type . ' asks the write');
		pg_assert_false(isset(ws_change_moves()[$type]), $type . ' has a stored value for each field');
	}

	$routes = array_column(api_schema(), null, 'id');
	$body = array();

	foreach ($routes['bookings.resources.update']['params'] as $param) {
		if ($param['in'] === 'body') {
			$body[] = $param['name'];
		}
	}

	sort($body);
	$fields = array_keys($kinds['booking_room']['fields']);
	sort($fields);
	pg_assert_same($body, $fields, 'the fields are the route\'s');
}

function test_workspace_ai_booking_rooms_only_for_who_opens_the_settings()
{
	foreach (array('booking_room', 'booking_needs') as $type) {
		pg_assert_same(true, ws_ai_br_allowed(array('id' => 1, 'role' => 2), $type));
		pg_assert_same(false, ws_ai_br_allowed(array('id' => 1, 'role' => 3), $type));
		pg_assert_same(lang('Access denied.'), ws_change_check(array('id' => 1, 'role' => 3), $type, 'update', array('id' => 4), array()), $type . ' is sent to its check');
	}

	pg_assert_same(null, ws_ai_br_allowed(array('id' => 1, 'role' => 0), 'booking'));
}

function test_workspace_ai_booking_rooms_lines_go_both_ways()
{
	$lines = array('2027-03-02', '2027-03-05 to 2027-03-07', '2027-03-09 09:00-12:00', '2027-03-09 13:00-15:00');
	$rows = api_booking_room_day_rows(ws_ai_br_days($lines));
	$read = pg_booking_settings_exceptions_from_rows($rows['x_from'], $rows['x_to'], $rows['x_open'], $rows['x_close'], '2027-03-01');

	pg_assert_same(array(), $read['bad']);
	pg_assert_same($lines, ws_ai_br_day_lines($read['exceptions'], '2027-03-01'));

	$rows = api_booking_room_day_rows(ws_ai_br_days(array('next week')));
	pg_assert_same(array(0), pg_booking_settings_exceptions_from_rows($rows['x_from'], $rows['x_to'], $rows['x_open'], $rows['x_close'], '2027-03-01')['bad'], 'no day is refused');

	pg_assert_same(array('1 or 2', '3'), ws_ai_br_need_lines(array(0 => array(1, 2), 4 => array(3))));
	pg_assert_same(array(array('resource_ids' => array('1', '2')), array('resource_ids' => array('3'))), ws_ai_br_needs(array('1 or #2', '3')));

	$checked = pg_booking_needs_checked(array(7 => array('seen' => 1, 0 => ws_ai_br_needs(array('Room 1'))[0]['resource_ids'])), array(7), array(), array(array('id' => 1, 'name' => 'Room 1')));
	pg_assert_same('2027-03-02, 2027-03-05 – 2027-03-07', ws_change_show('booking_room', 'days_out_of_use', array_slice($lines, 0, 2)), 'on the card');
	pg_assert_same('unknown', $checked['errors'][0][2], 'a name is no id');
}
