<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Add shift" with a day that is past: how many of the added shifts are, and
 * the sentence that says so.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_board.php');

function test_volunteer_shifts_past_counts_days_before_today()
{
	pg_assert_same(1, pg_volunteer_shifts_past('2026-12-24 10:00:00', 1, '2026-12-25'), 'yesterday');
	pg_assert_same(0, pg_volunteer_shifts_past('2026-12-25 00:00:00', 1, '2026-12-25'), 'today, started or not');
	pg_assert_same(0, pg_volunteer_shifts_past('2027-01-01 10:00:00', 1, '2026-12-25'), 'a day to come');
	pg_assert_same(2, pg_volunteer_shifts_past('2026-12-14 10:00:00', 4, '2026-12-25'), 'a series: 14 and 21 are past, 28 and 4 are not');
	pg_assert_same(1, pg_volunteer_shifts_past('2026-12-18 10:00:00', 3, '2026-12-25'), 'the week that falls on today is not past');
}

function test_volunteer_shifts_past_text()
{
	pg_assert_same('', pg_volunteer_shifts_past_text(0, 3), 'none');
	pg_assert_same(lang('This shift is on a day already past.'), pg_volunteer_shifts_past_text(1, 1), 'one shift');
	pg_assert_same(lang('1 of these shifts is on a day already past.'), pg_volunteer_shifts_past_text(1, 3), 'one of a series');
	pg_assert_contains('2', pg_volunteer_shifts_past_text(2, 3), 'more of a series say how many');
}

function test_volunteer_past_shift_is_still_saved()
{
	$input = pg_volunteer_shift_input(
		array('place' => 'Depot', 'date' => '2020-01-06', 'start_at' => '10:00', 'end_at' => '12:00', 'count' => array('r1' => 1)),
		array('r1' => array('name' => 'Driver'))
	);
	pg_assert_same(array(), $input['errors'], 'a past day is no error');
}
