<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a booking's move proposed on a change card (includes/workspace/
 * change_booking_move.php).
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_booking_move.php');

// A staff member or a start makes a change a move; the tick alone does not.
function test_ws_booking_move_asked()
{
	pg_assert_true(ws_booking_move_asked(array('staff_id' => 4)));
	pg_assert_true(ws_booking_move_asked(array('start_at' => '2027-01-05 10:00:00', 'notify' => 0)));
	pg_assert_false(ws_booking_move_asked(array('notify' => 0)));
	pg_assert_false(ws_booking_move_asked(array('status' => 'cancelled')));
}
