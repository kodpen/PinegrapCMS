<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rooms and devices of bookings
 * (includes/fn/booking_resources.php): the step that creates the three
 * tables, a service's needs, what is busy (bookings with the larger buffer of
 * the two, days out of use, a resource switched off) and the pick.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resources.php');

function booking_resources_test_zone()
{
	return new DateTimeZone('Europe/Istanbul');
}

function booking_resources_test_at($local)
{
	return (new DateTime($local, booking_resources_test_zone()))->getTimestamp();
}

function booking_resources_test_service($length, $before = 0, $after = 0)
{
	return array('length_minutes' => $length, 'buffer_before' => $before, 'buffer_after' => $after);
}

function booking_resources_test_resource($id, $values = array())
{
	return $values + array('id' => $id, 'name' => 'Room ' . $id, 'enabled' => 1, 'exceptions' => null);
}

// A booking that took a resource, as pg_booking_resource_rows() reads it.
function booking_resources_test_row($resource_id, $from, $until, $values = array())
{
	return $values + array('resource_id' => $resource_id, 'start_at' => booking_resources_test_at($from), 'end_at' => booking_resources_test_at($until),
		'status' => 'confirmed', 'hold_until' => 0, 'buffer_before' => 0, 'buffer_after' => 0);
}

// The pick on a day, from resources and rows.
function booking_resources_test_pick($needs, $resources, $rows, $start, $service, $now = 0)
{
	$busy = pg_booking_resource_busy($resources, $rows, $now, booking_resources_test_zone());

	return pg_booking_resource_pick($needs, $busy, booking_resources_test_at($start), $service, booking_resources_test_zone());
}

function test_booking_resources_step_and_baseline()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	$baseline = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
	$install = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');

	pg_assert_same(1, preg_match('/upgrade_2026_11_0_booking_resources\(\);\s+\/\/ (11\.0\.\d+)\n/', $source, $label), 'called with its label');
	pg_assert_same(2, preg_match_all('/\/\/ ' . preg_quote($label[1], '/') . '\b/', $source), 'the label stands beside the call and over the step, nowhere else');

	$keys = array(
		'booking_resources' => array('PRIMARY KEY (id)'),
		'booking_service_resources' => array('PRIMARY KEY (service_id, resource_id)', 'KEY idx_resource (resource_id)'),
		'booking_resource_uses' => array('PRIMARY KEY (booking_id, resource_id)', 'KEY idx_resource (resource_id)'),
	);

	foreach ($keys as $table => $lines) {
		pg_assert_same(1, preg_match('/install_create_table\(\'' . $table . '\', "CREATE TABLE ' . $table . ' \((.*?)\) ENGINE=InnoDB/s', $source, $step), $table . ' in the step');
		pg_assert_same(1, preg_match('/^CREATE TABLE `' . $table . '` \((.*?)^\) ENGINE=InnoDB/ms', $baseline, $new), $table . ' in the baseline');
		pg_assert_contains("'" . $table . "',", $install, 'a reinstallation drops ' . $table);

		foreach ($lines as $line) {
			pg_assert_contains($line, $step[1]);
			pg_assert_contains(str_replace(' ', '', $line), str_replace(array('`', ' '), '', $new[1]));
		}

		preg_match_all('/^\s*([a-z_]+)\s+(?:INT|TINYINT|SMALLINT|VARCHAR|TEXT)/m', $step[1], $made);
		preg_match_all('/^\s*`([a-z_]+)`/m', $new[1], $held);
		pg_assert_same($held[1], $made[1], $table . ': the same columns in the same order');
	}
}

function test_booking_resources_no_other_file_names_the_tables()
{
	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) !== '.php') || preg_match('~^(data|vendor|includes/migrations|install)/~', $path)) {
			continue;
		}

		if (preg_match('/(?<!\$)\bbooking_(resources|service_resources|resource_uses)\b(?!\.php)/', (string) file_get_contents($file->getPathname()))) {
			$found[] = $path;
		}
	}

	sort($found);

	pg_assert_same(array('includes/fn/booking_resource_settings.php', 'includes/fn/booking_resource_take.php', 'includes/fn/booking_resources.php'), $found);
}

function test_booking_resources_needs_from_rows()
{
	$rows = array(
		array('service_id' => '3', 'resource_id' => '8', 'need_group' => '2'),
		array('service_id' => '3', 'resource_id' => '5', 'need_group' => '1'),
		array('service_id' => '3', 'resource_id' => '4', 'need_group' => '1'),
		array('service_id' => '7', 'resource_id' => '4', 'need_group' => '1'),
	);

	pg_assert_same(array(3 => array(1 => array(5, 4), 2 => array(8)), 7 => array(1 => array(4))), pg_booking_needs_from_rows($rows), 'the rows\' order is the list\'s order, groups by their number');
	pg_assert_same(array(), pg_booking_needs_from_rows(array()));
}

function test_booking_resources_no_need_is_met_and_takes_nothing()
{
	$service = booking_resources_test_service(60);

	pg_assert_same(array(), pg_booking_resource_pick(array(), array(), 0, $service));
	pg_assert_true(pg_booking_needs_met(array(), array(), 0, $service));
}

function test_booking_resources_pick_takes_the_first_free_of_each_group()
{
	$resources = array(booking_resources_test_resource(1), booking_resources_test_resource(2), booking_resources_test_resource(9));
	$needs = array(1 => array(1, 2), 2 => array(9));
	$service = booking_resources_test_service(60);
	$rows = array(booking_resources_test_row(1, '2027-03-02 10:00', '2027-03-02 11:00'));

	pg_assert_same(array(1 => 1, 2 => 9), booking_resources_test_pick($needs, $resources, $rows, '2027-03-02 11:00', $service), 'a range that ended is free at its end');
	pg_assert_same(array(1 => 2, 2 => 9), booking_resources_test_pick($needs, $resources, $rows, '2027-03-02 10:30', $service), 'the first is taken, the next one is free');
	pg_assert_same(array(1 => 2, 2 => 9), booking_resources_test_pick(array(1 => array(2, 1), 2 => array(9)), $resources, array(), '2027-03-02 10:30', $service), 'the order of the list decides');

	$rows[] = booking_resources_test_row(2, '2027-03-02 10:15', '2027-03-02 10:45');
	pg_assert_same(null, booking_resources_test_pick($needs, $resources, $rows, '2027-03-02 10:30', $service), 'nobody of the first group is free');

	$rows = array(booking_resources_test_row(9, '2027-03-02 10:00', '2027-03-02 11:00'));
	pg_assert_same(null, booking_resources_test_pick($needs, $resources, $rows, '2027-03-02 10:30', $service), 'one group without a free one is enough to refuse');
	pg_assert_false(pg_booking_needs_met($needs, pg_booking_resource_busy($resources, $rows, 0, booking_resources_test_zone()), booking_resources_test_at('2027-03-02 10:30'), $service, booking_resources_test_zone()));
}

function test_booking_resources_one_never_fills_two_groups()
{
	$resources = array(booking_resources_test_resource(1), booking_resources_test_resource(2));
	$service = booking_resources_test_service(30);

	pg_assert_same(array(1 => 1, 2 => 2), booking_resources_test_pick(array(1 => array(1, 2), 2 => array(1, 2)), $resources, array(), '2027-03-02 10:00', $service));
	pg_assert_same(null, booking_resources_test_pick(array(1 => array(1), 2 => array(1)), $resources, array(), '2027-03-02 10:00', $service));
}

function test_booking_resources_larger_buffer_counts_in_either_order()
{
	$resources = array(booking_resources_test_resource(1));
	$needs = array(1 => array(1));
	$rows = array(booking_resources_test_row(1, '2027-03-02 10:00', '2027-03-02 11:00', array('buffer_before' => 10, 'buffer_after' => 20)));

	$free = function ($start, $service) use ($needs, $resources, $rows) {
		return booking_resources_test_pick($needs, $resources, $rows, $start, $service) !== null;
	};

	pg_assert_false($free('2027-03-02 11:15', booking_resources_test_service(30)), 'the earlier one\'s 20 minutes after');
	pg_assert_true($free('2027-03-02 11:20', booking_resources_test_service(30)));
	pg_assert_true($free('2027-03-02 11:20', booking_resources_test_service(30, 15)), 'the two do not add up');
	pg_assert_false($free('2027-03-02 11:20', booking_resources_test_service(30, 30)), 'the later one\'s 30 minutes before are larger');
	pg_assert_true($free('2027-03-02 11:30', booking_resources_test_service(30, 30)));
	pg_assert_false($free('2027-03-02 09:25', booking_resources_test_service(30)), 'ends 5 minutes before one that asks for 10');
	pg_assert_true($free('2027-03-02 09:20', booking_resources_test_service(30)));
	pg_assert_false($free('2027-03-02 09:20', booking_resources_test_service(30, 0, 15)));
}

function test_booking_resources_which_bookings_hold_one()
{
	$resources = array(booking_resources_test_resource(1));
	$needs = array(1 => array(1));
	$now = booking_resources_test_at('2027-03-01 12:00');

	$answers = array(
		'held' => array('hold_until' => $now + 60),
		'requested' => array(),
		'confirmed' => array(),
		'done' => array(),
	);

	foreach ($answers as $status => $values) {
		$rows = array(booking_resources_test_row(1, '2027-03-02 10:00', '2027-03-02 11:00', $values + array('status' => $status)));
		pg_assert_same(null, booking_resources_test_pick($needs, $resources, $rows, '2027-03-02 10:00', booking_resources_test_service(30), $now), $status . ' holds it');
	}

	foreach (array('cancelled' => 0, 'no_show' => 0, 'held' => $now - 1) as $status => $hold_until) {
		$rows = array(booking_resources_test_row(1, '2027-03-02 10:00', '2027-03-02 11:00', array('status' => $status, 'hold_until' => $hold_until)));
		pg_assert_same(array(1 => 1), booking_resources_test_pick($needs, $resources, $rows, '2027-03-02 10:00', booking_resources_test_service(30), $now), $status . ' gives it back');
	}
}

function test_booking_resources_days_out_of_use()
{
	$needs = array(1 => array(1));
	$service = booking_resources_test_service(60, 30, 30);
	$resources = array(booking_resources_test_resource(1, array('exceptions' => '{"2027-03-02":[],"2027-03-04":[["09:00","12:00"]]}')));

	$free = function ($start, $service) use ($needs, $resources) {
		return booking_resources_test_pick($needs, $resources, array(), $start, $service) !== null;
	};

	pg_assert_false($free('2027-03-02 00:00', $service), 'the day\'s first minute');
	pg_assert_false($free('2027-03-02 23:00', $service), 'the day\'s last hour');
	pg_assert_false($free('2027-03-01 23:30', $service), 'a booking that runs into the day');
	pg_assert_true($free('2027-03-01 23:00', $service), 'up to the day, and it keeps no buffer');
	pg_assert_true($free('2027-03-03 00:00', $service), 'from the day\'s end');
	pg_assert_false($free('2027-03-04 08:30', $service), 'before the hours of a day in use in part');
	pg_assert_true($free('2027-03-04 09:00', $service));
	pg_assert_true($free('2027-03-04 11:00', $service));
	pg_assert_false($free('2027-03-04 11:30', $service), 'past them');

	$whole = array(booking_resources_test_resource(1, array('exceptions' => '{"2027-03-02":[["00:00","24:00"]],"2027-02-30":[]}')));
	pg_assert_same(array(1 => array()), pg_booking_resource_busy($whole, array(), 0, booking_resources_test_zone()), 'a whole day in use and an impossible date close nothing');
}

function test_booking_resources_day_out_of_use_follows_the_clocks()
{
	$zone = new DateTimeZone('Europe/Berlin');

	foreach (array('2027-03-28' => 23, '2027-10-31' => 25) as $day => $hours) {
		$closed = pg_booking_resource_closed(json_encode(array($day => array())), $zone);
		pg_assert_same(1, count($closed));
		pg_assert_same($hours * 3600, $closed[0][1] - $closed[0][0], $day);
	}
}

function test_booking_resources_switched_off_is_free_of_nobody()
{
	$service = booking_resources_test_service(30);
	$off = array(booking_resources_test_resource(1, array('enabled' => '0')), booking_resources_test_resource(2));

	pg_assert_same(array(1 => 2), booking_resources_test_pick(array(1 => array(1, 2)), $off, array(), '2027-03-02 10:00', $service));
	pg_assert_same(null, booking_resources_test_pick(array(1 => array(1)), $off, array(), '2027-03-02 10:00', $service));
	pg_assert_same(null, booking_resources_test_pick(array(1 => array(77)), $off, array(), '2027-03-02 10:00', $service), 'one the site does not have');
}
