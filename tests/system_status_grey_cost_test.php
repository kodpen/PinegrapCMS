<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a System Status chip's colour costs the score
 * (pg_system_status_cost_share() and pg_system_status_backup_reading() in
 * includes/fn/system_status.php): red takes the whole weight, amber half or a
 * finer share, grey and green nothing, and every charge of
 * get_system_status_checks() is read from the chip's colour.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_system_status_cost_share_by_colour()
{
	pg_assert_same(1.0, pg_system_status_cost_share('fg-danger'), 'red: the whole weight');
	pg_assert_same(0.5, pg_system_status_cost_share('fg-warning'), 'amber: half');
	pg_assert_same(0.3, pg_system_status_cost_share('fg-warning', 0.3), 'amber: a finer share');
	pg_assert_same(0.0, pg_system_status_cost_share('fg-secondary'), 'grey: nothing');
	pg_assert_same(0.0, pg_system_status_cost_share('fg-secondary', 0.5), 'grey: nothing, whatever share is asked');
	pg_assert_same(0.0, pg_system_status_cost_share('fg-success'), 'green: nothing');
	pg_assert_same(1.0, pg_system_status_cost_share('fg-danger', 0.3), 'red stays whole');
}

// Last Backup with automatic backup off reads grey and costs nothing, for a
// missing backup and a month-old one alike.
function test_system_status_backup_off_is_grey_and_free()
{
	foreach (array('fail', 'warn') as $age) {
		$reading = pg_system_status_backup_reading($age, true, false);
		pg_assert_same('fg-secondary', $reading['color'], $age . ': grey');
		pg_assert_same(0.0, $reading['share'], $age . ': grey costs nothing');
		pg_assert_same('Automatic backup is turned off.', $reading['message'], $age . ': says why');
	}

	$fresh = pg_system_status_backup_reading('pass', true, false);
	pg_assert_same('fg-success', $fresh['color'], 'a fresh backup stays green with the schedule off');
	pg_assert_same(0.0, $fresh['share'], 'and costs nothing');
}

function test_system_status_backup_age_costs()
{
	$never = pg_system_status_backup_reading('fail', false, false);
	pg_assert_same(array('fg-danger', 1.0), array($never['color'], $never['share']), 'never backed up: red, whole');

	$old = pg_system_status_backup_reading('warn', false, false);
	pg_assert_same(array('fg-warning', 0.5), array($old['color'], $old['share']), 'a month old: amber, half');

	$fresh = pg_system_status_backup_reading('pass', false, false);
	pg_assert_same(array('fg-success', 0.0), array($fresh['color'], $fresh['share']), 'fresh: green, nothing');
}

// A failed remote copy stays amber and keeps its half charge.
function test_system_status_backup_remote_error_is_amber()
{
	$fresh = pg_system_status_backup_reading('pass', false, true);
	pg_assert_same(array('fg-warning', 0.5), array($fresh['color'], $fresh['share']), 'a fresh backup with a failed copy: amber, half');
	pg_assert_same('The last remote backup copy failed.', $fresh['message'], 'named');
	pg_assert_false($fresh['remote_note'], 'the message is the copy itself');

	$old = pg_system_status_backup_reading('warn', false, true);
	pg_assert_same(array('fg-warning', 1.0), array($old['color'], $old['share']), 'an old backup and a failed copy: half each');
	pg_assert_true($old['remote_note'], 'the copy is added to the age');

	$off = pg_system_status_backup_reading('fail', true, true);
	pg_assert_same(array('fg-secondary', 0.0), array($off['color'], $off['share']), 'grey with the schedule off, as before');
}

// Directory File Integrity in development mode is grey and is charged
// through the colour, so it costs nothing; and no branch of the checks
// charges the score but through the chip's colour.
function test_system_status_every_charge_reads_the_colour()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/system_status.php');
	$start = strpos($source, 'function get_system_status_checks(');
	$end = strpos($source, 'function pg_system_status_score(');
	pg_assert_true(($start !== false) && ($end !== false), 'the function is found');

	$body = substr($source, $start, $end - $start);

	preg_match_all('/\$score\s*[-+]=[^;]*;/', $body, $charges);
	pg_assert_true(count($charges[0]) > 30, 'the charges are found');

	foreach ($charges[0] as $charge) {
		$by_colour = (strpos($charge, 'pg_system_status_cost_share(') !== false) || (strpos($charge, "\$backup_reading['share']") !== false);
		pg_assert_true($by_colour, 'charged by colour: ' . $charge);
	}

	$dev = substr($body, strpos($body, 'if (pg_development_mode()) {'), 600);
	pg_assert_contains("'fg-secondary'", $dev, 'development mode reads grey');
	pg_assert_contains("\$weights['file_integrity'] * pg_system_status_cost_share('fg-secondary')", $dev, 'and is charged as grey');
	pg_assert_same(0.0, 20 * pg_system_status_cost_share('fg-secondary'), 'which is nothing');

	pg_assert_contains('pg_system_status_backup_reading(', $body, 'Last Backup reads its colour and cost from one place');
}
