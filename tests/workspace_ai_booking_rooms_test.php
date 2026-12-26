<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rooms and devices of bookings as the assistants read and
 * propose them: Pinegrap AI's reads of the rooms, a room's day and the
 * services' needs (ai_module_reads.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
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
