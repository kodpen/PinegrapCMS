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
 *         php tools/check_exact_columns.php earlier-site <file>
 *         php tools/check_exact_columns.php updated <file>
 *         php tools/check_exact_columns.php shape <file>
 *         php tools/check_exact_columns.php same-shape <file>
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
 * earlier-site writes the shape of every table to <file>, then makes the
 * database one that was installed before the installer kept these columns: each
 * table of the list widened as a whole, one column with a character outside
 * ASCII, iyzipay_3ds_state.created_at taking NULL, with a row that has none,
 * two text columns in their older shape, and config.version at the version before the newest. updated is run
 * after the upgrade: every table must have the shape of <file> again, but for
 * that one column, whose value and one line in the Site Log must be there.
 * Neither is ever run on a site.
 *
 * shape writes the shape of every table to <file>; same-shape fails on a table,
 * column, key or option that differs from it, the order of the lines left
 * aside. Both only read.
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

if (($mode !== 'check') && (($mode !== 'old-backup') || (preg_match('/^[a-z0-9_]+$/', $folder) !== 1))
	&& (!in_array($mode, array('earlier-site', 'updated', 'shape', 'same-shape'), true) || ($folder === ''))) {
	fwrite(STDERR, "Usage: php tools/check_exact_columns.php check | old-backup <folder> | earlier-site <file> | updated <file> | shape <file> | same-shape <file>\n");
	exit(1);
}

$file = $folder;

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

// table => its SHOW CREATE TABLE without the counter
function check_exact_columns_shape()
{
	$shape = array();

	foreach ((array) db_values("SELECT TABLE_NAME FROM information_schema.TABLES WHERE (TABLE_SCHEMA = DATABASE()) AND (TABLE_TYPE = 'BASE TABLE') ORDER BY TABLE_NAME") as $table) {
		$row = db_item("SHOW CREATE TABLE `$table`");
		$shape[$table] = preg_replace('/ AUTO_INCREMENT=\d+/', '', $row['Create Table']);
	}

	return $shape;
}

// What two shapes do not have in common, a line each.
function check_exact_columns_differences(array $wanted, array $now)
{
	$found = array();
	$lines = function ($create) {
		$lines = array();

		foreach (explode("\n", $create) as $line) {
			// a partition a month that has visitors: its data, not its shape
			if (preg_match('/^\s*\(?PARTITION `?p\w+`? VALUES LESS THAN/', $line) === 1) {
				continue;
			}

			$line = rtrim(trim($line), ',');

			// MySQL 8 names the table's own character set and collation only
			// where a statement did; the table's line carries both
			if (strpos($line, '`') === 0) {
				$line = preg_replace('/ CHARACTER SET (\w+)(?= COLLATE \1_)/', '', $line, 1);
				$line = preg_replace('/ COLLATE utf8mb4_unicode_ci\b/', '', $line, 1);
			}

			$lines[] = $line;
		}

		return $lines;
	};

	foreach ($wanted + $now as $table => $unused) {
		$a = isset($wanted[$table]) ? $lines($wanted[$table]) : array();
		$b = isset($now[$table]) ? $lines($now[$table]) : array();

		foreach (array_diff($a, $b) as $line) {
			$found[] = "$table lacks: $line";
		}

		foreach (array_diff($b, $a) as $line) {
			$found[] = "$table has: $line";
		}
	}

	return $found;
}

// Two texts of ASCII characters that are equal under a collation of the list
// are equal under utf8mb4_unicode_ci: a column that gets its own comparison
// back can only tell more values apart, so no unique key refuses a row.
function check_exact_columns_only_finer()
{
	$found = array();
	$values = array();

	for ($i = 1; $i < 128; $i++) {
		foreach (array('', 'a', ' ') as $after) {
			$values[] = "SELECT CONVERT(X'" . bin2hex(chr($i) . $after) . "' USING utf8mb4) AS v";
		}
	}

	db("DROP TEMPORARY TABLE IF EXISTS check_finer_a");
	db("DROP TEMPORARY TABLE IF EXISTS check_finer_b");
	db("CREATE TEMPORARY TABLE check_finer_a (v VARCHAR(4) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci) " . implode(' UNION ALL ', $values));
	db("CREATE TEMPORARY TABLE check_finer_b (v VARCHAR(4) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci) SELECT v FROM check_finer_a");

	foreach (array('ascii_bin', 'ascii_general_ci', 'utf8mb4_bin') as $collation) {
		$charset = pg_exact_columns_charset($collation);
		$equal = "(CONVERT(a.v USING $charset) COLLATE $collation) = (CONVERT(b.v USING $charset) COLLATE $collation)";

		if ((int) db_value("SELECT COUNT(*) FROM check_finer_a a, check_finer_b b WHERE $equal") < 381) {
			$found[] = "$collation was not compared";
		}

		if ((string) db_value("SELECT COUNT(*) FROM check_finer_a a, check_finer_b b WHERE $equal AND (a.v <> b.v)") !== '0') {
			$found[] = "$collation joins values that utf8mb4_unicode_ci tells apart";
		}
	}

	return $found;
}

if ($mode === 'shape') {
	$shape = check_exact_columns_shape();
	file_put_contents($file, json_encode($shape));
	echo count($shape) . " tables.\n";
	exit(0);
}

if ($mode === 'same-shape') {
	$now = check_exact_columns_shape();
	$wrong = check_exact_columns_differences((array) json_decode((string) file_get_contents($file), true), $now);

	if ($wrong) {
		fwrite(STDERR, implode("\n", $wrong) . "\n");
		exit(1);
	}

	echo count($now) . " tables have the same shape.\n";
	exit(0);
}

if ($mode === 'earlier-site') {

	file_put_contents($file, json_encode(check_exact_columns_shape()));

	$versions = pg_upgrade_versions_from_source((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/versions.php'));
	$before = $versions[count($versions) - 2];

	// a passkey, so that a value stands in the column whose type grew
	db("DELETE FROM user_passkeys WHERE credential_hash = REPEAT('a', 64)");
	db("INSERT INTO user_passkeys (user_id, credential_hash, credential_id, public_key, alg, user_handle) VALUES (1, REPEAT('a', 64), 'Check', 'Key', -7, 'handle')");

	foreach (array_keys(pg_exact_columns()) as $table) {
		db("ALTER TABLE `$table` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
	}

	db("REPLACE INTO page_click_daily (id, day, area) VALUES ('check', '2026-01-02', '\xc3\xa9')");
	db("DELETE FROM log WHERE log_description LIKE '%page_click_daily.area%'");

	// the shape a server with explicit_defaults_for_timestamp gave the column
	db("ALTER TABLE iyzipay_3ds_state MODIFY created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP");
	db("DELETE FROM iyzipay_3ds_state WHERE conversation_id LIKE 'check-%'");
	db("INSERT INTO iyzipay_3ds_state (conversation_id, order_id, subtotal_cents) VALUES ('check-none', 0, 0), ('check-dated', 0, 0)");
	db("UPDATE iyzipay_3ds_state SET created_at = NULL WHERE conversation_id = 'check-none'");
	db("UPDATE iyzipay_3ds_state SET created_at = '2026-01-02 03:04:05' WHERE conversation_id = 'check-dated'");

	// the shapes older releases gave two text columns
	db("ALTER TABLE key_codes MODIFY notes MEDIUMTEXT NOT NULL");
	db("ALTER TABLE config MODIFY product_image_code_template TEXT NULL");
	db("UPDATE config SET product_image_code_template = NULL");
	db("UPDATE config SET version = '" . e($before) . "'");

	echo "The database is one installed earlier, at $before.\n";
	exit(0);
}

if ($mode === 'updated') {

	$wrong = check_exact_columns_only_finer();
	$wanted = json_decode((string) file_get_contents($file), true);
	$now = check_exact_columns_shape();

	// the one column that had to stay: its line is compared by itself
	$area = '/^  `area` varchar\(8\) .*$/m';

	if (preg_match('/^  `area` varchar\(8\) (CHARACTER SET utf8mb4 )?COLLATE utf8mb4_unicode_ci NOT NULL|^  `area` varchar\(8\) NOT NULL/m', $now['page_click_daily']) !== 1) {
		$wrong[] = 'page_click_daily.area was changed';
	}

	foreach (array('wanted', 'now') as $name) {
		${$name}['page_click_daily'] = preg_replace($area, '  `area`', ${$name}['page_click_daily']);
	}

	$wrong = array_merge($wrong, check_exact_columns_differences($wanted, $now));

	// the row without a time is gone, the other keeps its time through an update
	db("UPDATE iyzipay_3ds_state SET payment_id = 'check' WHERE conversation_id = 'check-dated'");

	if ((string) db_value("SELECT GROUP_CONCAT(conversation_id, ' ', created_at) FROM iyzipay_3ds_state WHERE conversation_id LIKE 'check-%'") !== 'check-dated 2026-01-02 03:04:05') {
		$wrong[] = 'the rows of iyzipay_3ds_state are not as they should be';
	}

	if ((preg_match('/`created_at` timestamp NOT NULL DEFAULT current_timestamp(\(\))?,?$/mi', $now['iyzipay_3ds_state']) !== 1) || (stripos($now['iyzipay_3ds_state'], 'ON UPDATE') !== false)) {
		$wrong[] = 'iyzipay_3ds_state.created_at has another shape';
	}

	if ((string) db_value("SELECT HEX(area) FROM page_click_daily WHERE id = 'check'") !== 'C3A9') {
		$wrong[] = 'the value of page_click_daily.area was changed';
	}

	if ((string) db_value("SELECT COUNT(*) FROM log WHERE log_description LIKE '%page_click_daily.area%'") !== '1') {
		$wrong[] = 'page_click_daily.area does not have one line in the Site Log';
	}

	if ($wrong) {
		fwrite(STDERR, implode("\n", $wrong) . "\n");
		exit(1);
	}

	echo count($now) . " tables have the shape of a new site.\n";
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
