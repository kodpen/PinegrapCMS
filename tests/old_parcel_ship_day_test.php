<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The day an old parcel left stays the same day after the update, whatever
 * the site's time zone is (upgrade_2026_11_0_shipped_days()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/migration_step_run.php');

/**
 * The parcels of a shop in $zone after one or more runs of the step, the
 * server's own zone being UTC: in the order of the ids, the day the site reads ('' for none).
 *
 * @param string $zone one PHP does not know leaves the site in its server's
 * @param int    $runs
 * @return array|null null when PHP or SQLite is not there
 */
function pg_test_old_parcel_days($zone, $runs = 1)
{
	return pg_test_migration_step_run('$zone = ' . var_export($zone, true) . '; $runs = ' . (int) $runs . ';' . <<<'PHP'

date_default_timezone_set('UTC');
pg_test_sqlite_function($pdo, 'TO_DAYS', function ($day) { return (int) (strtotime($day . ' UTC') / 86400) + 719528; });
pg_test_sqlite_function($pdo, 'UNIX_TIMESTAMP', function ($day) { return strtotime($day . ' UTC'); });
pg_test_sqlite_function($pdo, 'LEAST', function ($a, $b) { return min($a, $b); });
$pdo->exec('CREATE TABLE config (timezone TEXT)');
$pdo->prepare('INSERT INTO config VALUES (?)')->execute(array($zone));
$pdo->exec('CREATE TABLE ship_tos (id INTEGER, ship_date TEXT)');
$pdo->exec('CREATE TABLE shipping_tracking_numbers (id INTEGER, ship_to_id INTEGER, number TEXT, shipped_at INTEGER, created_at INTEGER)');
$rows = array(
	1 => array('2026-01-15', 'A', 0, 0),
	2 => array('2026-07-15', 'B', 0, 0),
	3 => array('0000-00-00', 'C', 0, 0),
	4 => array(date('Y-m-d', time() + 5 * 86400), 'D', 0, 0),
	5 => array('2026-01-15', '', 0, 0),
	6 => array('2026-01-15', 'E', strtotime('2026-01-15 UTC'), 0),
	7 => array('2026-01-15', 'F', 1234567890, 5),
);
foreach ($rows as $id => $row) {
	$pdo->exec("INSERT INTO ship_tos VALUES ($id, '$row[0]')");
	$pdo->exec("INSERT INTO shipping_tracking_numbers VALUES ($id, $id, '$row[1]', $row[2], $row[3])");
}
for ($i = 0; $i < $runs; $i++) { upgrade_2026_11_0_shipped_days(); }
if (in_array($zone, timezone_identifiers_list(), true)) { date_default_timezone_set($zone); }
$out = array();
foreach (db_items('SELECT id, shipped_at FROM shipping_tracking_numbers ORDER BY id') as $row) {
	$out[] = ((int) $row['shipped_at'] === 1234567890) ? 'as saved' : ($row['shipped_at'] ? date('Y-m-d', $row['shipped_at']) : '');
}
PHP
	);
}

function test_old_parcel_ship_day_in_the_sites_zone()
{
	if (pg_test_old_parcel_days('UTC') === null) {
		return;
	}

	$days = array('2026-01-15', '2026-07-15', '', '', '', '2026-01-15', 'as saved');

	foreach (array('America/Chicago', 'Pacific/Honolulu', 'Europe/Istanbul', 'Pacific/Auckland', 'Pacific/Kiritimati', 'UTC', '', 'No/Such_Zone') as $zone) {
		pg_assert_same($days, pg_test_old_parcel_days($zone), 'the ship days on a site in ' . ($zone ?: 'the zone of its server'));
	}

	pg_assert_same($days, pg_test_old_parcel_days('America/Chicago', 2), 'a second run changes no ship day');
}
