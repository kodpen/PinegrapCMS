<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Checks on a real database server that an installed or restored site has the
 * character set and collation of every column as an upgraded one has
 * (includes/fn/exact_columns.php). tools/check_install.sh runs it.
 *
 * Usage:  php tools/check_exact_columns.php check
 *         php tools/check_exact_columns.php old-backup <folder>
 *
 * check reads the database data/config.php names and fails on a text column
 * with another collation than pg_exact_columns() gives it, or
 * utf8mb4_unicode_ci for one that is not listed.
 *
 * old-backup changes that database into what a restore has to put right, then
 * writes it with the software's own backup into data/backups/<folder>: the
 * exact columns widened to utf8mb4_unicode_ci (but in user_passkeys), one
 * table in latin1, one in utf8 and user_passkeys' other columns in utf8. Never
 * run it on a site.
 *
 * Exit:   0 when all is right, 1 otherwise.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit(1);
}

$mode = isset($argv[1]) ? $argv[1] : '';
$folder = isset($argv[2]) ? $argv[2] : '';

if (($mode !== 'check') && (($mode !== 'old-backup') || (preg_match('/^[a-z0-9_]+$/', $folder) !== 1))) {
	fwrite(STDERR, "Usage: php tools/check_exact_columns.php check | old-backup <folder>\n");
	exit(1);
}

// Started like job.php, without HTTP_HOST: init.php then takes the run for a
// scheduled one and redirects nowhere.
chdir(dirname(__DIR__) . '/pinegrap');
unset($_SERVER['HTTP_HOST']);
require './init.php';
require_once(PG_FUNCTIONS_DIR . '/includes/fn/exact_columns.php');

function check_exact_columns_now()
{
	$columns = array();

	foreach ((array) db_items(
		"SELECT TABLE_NAME AS t, COLUMN_NAME AS c, COLLATION_NAME AS n
		FROM information_schema.COLUMNS
		WHERE (TABLE_SCHEMA = DATABASE()) AND (COLLATION_NAME IS NOT NULL)") as $row) {

		$columns[$row['t']][$row['c']] = $row['n'];
	}

	return $columns;
}

if ($mode === 'check') {

	$now = check_exact_columns_now();
	$wrong = array();
	$exact = 0;

	foreach ($now as $table => $columns) {
		foreach ($columns as $column => $collation) {
			$wanted = pg_exact_columns_target($table, $column, $collation);
			$exact += ($wanted !== 'utf8mb4_unicode_ci') ? 1 : 0;

			if ($collation !== $wanted) {
				$wrong[] = "$table.$column is $collation, not $wanted";
			}
		}
	}

	foreach (pg_exact_columns() as $table => $columns) {
		foreach ($columns as $column => $collation) {
			if (!isset($now[$table][$column])) {
				$wrong[] = "$table.$column is not in the database";
			}
		}
	}

	if ($wrong) {
		fwrite(STDERR, implode("\n", $wrong) . "\n");
		exit(1);
	}

	echo "$exact columns with a character set or comparison of their own are as on an upgraded site.\n";
	exit(0);
}

foreach (array_keys(pg_exact_columns()) as $table) {
	if ($table !== 'user_passkeys') {
		db("ALTER TABLE `$table` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
	}
}

db("ALTER TABLE `user_passkeys` MODIFY `name` VARCHAR(100) CHARACTER SET utf8 NOT NULL DEFAULT '', DEFAULT CHARACTER SET utf8");
db("ALTER TABLE `dregion` CONVERT TO CHARACTER SET latin1");
db("ALTER TABLE `folder` CONVERT TO CHARACTER SET utf8 COLLATE utf8_general_ci");

$path = pg_backup_directory() . '/' . $folder;

if (!is_dir($path) && !mkdir($path, 0755, true)) {
	fwrite(STDERR, "The folder $path could not be made.\n");
	exit(1);
}

try {
	pg_backup_dump_database($path . '/sql.sql');
} catch (Exception $e) {
	fwrite(STDERR, $e->getMessage() . "\n");
	exit(1);
}

echo "Wrote $path/sql.sql.\n";
