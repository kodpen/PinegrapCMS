<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the one write path of a date's remaining places
 * (includes/fn/reservation_spots.php): the named lock's name, the statements
 * a write runs for no row, one row and several rows of one date, and that
 * every writer of remaining_reservation_spots goes through it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_reservation_spots_lock_name()
{
	$name = pg_reservation_spots_lock_name('pinegrap_site', 12, 3);

	pg_assert_same($name, pg_reservation_spots_lock_name('pinegrap_site', '12', '3'), 'the same date gives the same name');
	pg_assert_true($name !== pg_reservation_spots_lock_name('other_site', 12, 3), 'another database, another name');
	pg_assert_true($name !== pg_reservation_spots_lock_name('pinegrap_site', 12, 4), 'another date, another name');
	pg_assert_true($name !== pg_reservation_spots_lock_name('pinegrap_site', 13, 3), 'another event, another name');
	pg_assert_true(strlen(pg_reservation_spots_lock_name(str_repeat('d', 64), 4294967295, 4294967295)) <= 64, 'never past the 64 characters of a lock name');
	pg_assert_same(1, preg_match('/^[a-z0-9_]+$/', $name), 'safe to write into SQL');
}

function test_reservation_spots_no_row_gives_one_row()
{
	$plan = pg_reservation_spots_plan(12, 3, array(), 'take', 2, 10, null);

	pg_assert_same(1, count($plan['sql']), 'one statement');
	pg_assert_contains('INSERT INTO remaining_reservation_spots', $plan['sql'][0], 'the row is inserted');
	pg_assert_contains("VALUES ('12', '3', '8')", $plan['sql'][0], 'initial places less the line');
	pg_assert_true($plan['changed'], 'a write');

	$plan = pg_reservation_spots_plan(12, 3, array(), 'take', 4, 3, null);
	pg_assert_contains("VALUES ('12', '3', '0')", $plan['sql'][0], 'never below 0');

	$plan = pg_reservation_spots_plan(12, 3, array(), 'set', 7, 10, null);
	pg_assert_contains("VALUES ('12', '3', '7')", $plan['sql'][0], 'Edit Event sets the places');

	pg_assert_same(array(), pg_reservation_spots_plan(12, 3, array(), 'give', 2, 10, null)['sql'], 'a date without a row has its initial places already');
	pg_assert_same(array(), pg_reservation_spots_plan(12, 3, array(), 'retake', 2, 10, null)['sql'], 'a restore of a date without a row takes nothing');
}

function test_reservation_spots_one_row()
{
	$plan = pg_reservation_spots_plan(12, 3, array(5), 'take', 2, 10, null);
	pg_assert_same(1, count($plan['sql']), 'one statement');
	pg_assert_contains('IF(number_of_remaining_spots > 2, number_of_remaining_spots - 2, 0)', $plan['sql'][0], 'taken, never below 0');

	$plan = pg_reservation_spots_plan(12, 3, array(5), 'give', 2, 10, null);
	pg_assert_contains('number_of_remaining_spots + 2', $plan['sql'][0], 'given back');

	$plan = pg_reservation_spots_plan(12, 3, array(5), 'set', 9, 10, null);
	pg_assert_contains("SET number_of_remaining_spots = '9'", $plan['sql'][0], 'set');
	pg_assert_same(0, substr_count(implode(' ', $plan['sql']), 'INSERT'), 'no second row');
}

function test_reservation_spots_duplicates_reduced_to_one()
{
	// Two rows, 6 and 4; the orders leave 5 of 10: the smaller of the
	// recount and the smallest row stays, then the line takes 2.
	$plan = pg_reservation_spots_plan(12, 3, array(6, 4), 'take', 2, 10, 5);
	pg_assert_same(2, count($plan['sql']), 'a delete and one insert');
	pg_assert_contains("DELETE FROM remaining_reservation_spots WHERE (calendar_event_id = '12') AND (recurrence_number = '3')", $plan['sql'][0], 'every row of the date goes');
	pg_assert_contains("VALUES ('12', '3', '2')", $plan['sql'][1], 'one row: the smallest row less the line');

	$plan = pg_reservation_spots_plan(12, 3, array(6, 4), 'give', 1, 10, 3);
	pg_assert_contains("VALUES ('12', '3', '4')", $plan['sql'][1], 'the recount when it is lower, plus the place given back');

	$plan = pg_reservation_spots_plan(12, 3, array(6, 4), 'set', 8, 10, null);
	pg_assert_contains("VALUES ('12', '3', '8')", $plan['sql'][1], 'Edit Event sets one row');

	pg_assert_same(0, pg_reservation_spots_merged(array(6, 4), -2), 'never below 0');
	pg_assert_same(4, pg_reservation_spots_merged(array(6, 4), null), 'no recount: the smallest row');
}

function test_reservation_spots_every_writer_goes_through_the_helper()
{
	$writers = array();
	$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($iterator as $file) {
		$path = $file->getPathname();

		if ((substr($path, -4) !== '.php') || (strpos($path, '/data/') !== false) || (strpos($path, '/install/') !== false) || (strpos($path, '/design_templates/') !== false)) {
			continue;
		}

		if (preg_match('/(INSERT INTO|UPDATE)\s+remaining_reservation_spots/', (string) file_get_contents($path))) {
			$writers[] = substr($path, strlen(PG_FUNCTIONS_DIR) + 1);
		}
	}

	pg_assert_same(array('includes/fn/reservation_spots.php'), $writers, 'only the helper inserts or updates a date');
}
