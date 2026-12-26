<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The columns with a collation of their own (includes/fn/exact_columns.php):
 * the list is the one of includes/install/baseline.sql and of the migration
 * steps, and the conversion of a loaded dump keeps them.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/exact_columns.php');

// The collation a column definition names, null when it has none of its own.
// CHARACTER SET ascii alone is the character set's default collation.
function exact_columns_test_collation($definition)
{
	if (preg_match('/\bCOLLATE\s+(\w+)/i', $definition, $match) === 1) {
		$collation = strtolower($match[1]);
	} elseif (preg_match('/\bCHARACTER\s+SET\s+(\w+)/i', $definition, $match) === 1) {
		$collation = strtolower($match[1]) . '_general_ci';
	} else {
		return null;
	}

	return ($collation === 'utf8mb4_unicode_ci') ? null : $collation;
}

// The columns of the CREATE TABLE statements in a text: table.column => collation.
function exact_columns_test_created($sql)
{
	$found = array();
	$table = '';

	foreach (explode("\n", $sql) as $line) {
		if (preg_match('/CREATE TABLE (?:IF NOT EXISTS )?`?(\w+)`?\s*\(/', $line, $match) === 1) {
			$table = $match[1];
		} elseif (preg_match('/^\s*\)/', $line) === 1) {
			$table = '';
		} elseif (($table !== '') && (preg_match('/^\s*`?(\w+)`?\s+(\w.*)$/', $line, $match) === 1)) {
			$collation = exact_columns_test_collation($match[2]);

			if ($collation !== null) {
				$found[$table . '.' . $match[1]] = $collation;
			}
		}
	}

	return $found;
}

function exact_columns_test_list()
{
	$list = array();

	foreach (pg_exact_columns() as $table => $columns) {
		foreach ($columns as $column => $collation) {
			$list[$table . '.' . $column] = $collation;
		}
	}

	ksort($list);

	return $list;
}

// What the migration steps leave: CREATE TABLE, then ADD and MODIFY by name.
function exact_columns_test_steps()
{
	$found = array();

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/migrations/*.php') as $file) {

		$source = (string) pg_test_read_source($file);
		$found = array_merge($found, exact_columns_test_created($source));

		preg_match_all('/install_(?:add|modify)_column\(\s*\'(\w+)\',\s*\'(\w+)\',\s*"([^"]*)"/', $source, $calls, PREG_SET_ORDER);

		foreach ($calls as $call) {
			$collation = exact_columns_test_collation($call[3]);

			if ($collation !== null) {
				$found[$call[1] . '.' . $call[2]] = $collation;
			}
		}
	}

	return $found;
}

// Fails with one line that says what to do and the columns it is about.
function exact_columns_test_none(array $columns, $what_to_do)
{
	$lines = array();

	foreach ($columns as $column => $collation) {
		$lines[] = $column . ' => ' . $collation;
	}

	pg_test_record(!$lines, '', $what_to_do . ': ' . implode(', ', $lines));
}

function test_exact_columns_are_those_of_the_baseline()
{
	$baseline = exact_columns_test_created((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql'));
	$list = exact_columns_test_list();

	pg_assert_true(count($baseline) > 80, 'the baseline is read');
	exact_columns_test_none(array_diff_assoc($baseline, $list), 'Add these columns to pg_exact_columns()');
	exact_columns_test_none(array_diff_key($list, $baseline), 'Take these columns out of pg_exact_columns(), or add them to baseline.sql');
}

function test_exact_columns_hold_every_column_of_the_steps()
{
	$steps = exact_columns_test_steps();

	pg_assert_true(count($steps) > 70, 'the steps are read');
	exact_columns_test_none(array_diff_assoc($steps, exact_columns_test_list()), 'Add these columns to pg_exact_columns()');
}

// The TEXT columns among them, with the type the baseline gives them.
function test_exact_columns_text_types_are_those_of_the_baseline()
{
	$types = array();
	$table = '';

	foreach (explode("\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql')) as $line) {
		if (preg_match('/^CREATE TABLE `(\w+)`/', $line, $match) === 1) {
			$table = $match[1];
		} elseif ((preg_match('/^  `(\w+)` ((?:tiny|medium|long)?text)\b/', $line, $match) === 1) && isset(pg_exact_columns()[$table][$match[1]])) {
			$types[$table][$match[1]] = $match[2];
		}
	}

	pg_assert_same($types, pg_exact_columns_text_types());
}

function test_exact_columns_wanted_collation()
{
	pg_assert_same('ascii_bin', pg_exact_columns_target('user_passkeys', 'credential_id', 'utf8mb4_unicode_ci'));
	pg_assert_same('utf8mb4_unicode_ci', pg_exact_columns_target('user_passkeys', 'name', 'latin1_swedish_ci'));
	pg_assert_same('utf8mb4_unicode_ci', pg_exact_columns_target('page', 'page_name', 'ascii_bin'));
	pg_assert_same('ascii_bin', pg_exact_columns_target('my_table', 'code', 'ascii_bin', true));
	pg_assert_same('utf8mb4_bin', pg_exact_columns_target('my_table', 'code', 'utf8mb4_bin', true));
	pg_assert_same('utf8mb4_unicode_ci', pg_exact_columns_target('my_table', 'code', 'utf8mb3_bin', true));
}

function test_exact_columns_definition_keeps_the_rest()
{
	$create = "CREATE TABLE `t` (\n"
		. "  `id` int(11) NOT NULL AUTO_INCREMENT,\n"
		. "  `code` varchar(40) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL DEFAULT 'a,b' COMMENT 'CHARACTER SET x, (y)',\n"
		. "  `kind` enum('a','it''s','(x)') COLLATE utf8mb4_general_ci DEFAULT NULL,\n"
		. "  `body` text,\n"
		. "  PRIMARY KEY (`id`)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3";

	pg_assert_same("`code` varchar(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'a,b' COMMENT 'CHARACTER SET x, (y)'",
		pg_exact_columns_definition($create, 'code', 'ascii_bin'));
	pg_assert_same("`kind` enum('a','it''s','(x)') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL",
		pg_exact_columns_definition($create, 'kind', 'utf8mb4_unicode_ci', true));
	pg_assert_same('`body` mediumtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
		pg_exact_columns_definition($create, 'body', 'utf8mb4_unicode_ci', true));
	pg_assert_same('', pg_exact_columns_definition($create, 'missing', 'ascii_bin'));
}

function test_exact_columns_statement()
{
	$uni = 'utf8mb4_unicode_ci';
	$create = "CREATE TABLE `t` (\n  `a` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,\n  `b` varchar(10) DEFAULT NULL\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3";
	$right = array('ascii_bin', 'ascii_bin');

	pg_assert_same('', pg_exact_columns_statement('t', $uni, array('a' => $right, 'b' => array($uni, $uni)), $create), 'a right table is not copied');
	pg_assert_same('ALTER TABLE `t` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
		pg_exact_columns_statement('t', 'utf8mb3_general_ci', array('a' => $right), $create), 'only the default');
	pg_assert_same('ALTER TABLE `t` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
		pg_exact_columns_statement('t', 'latin1_swedish_ci', array('b' => array('latin1_swedish_ci', $uni)), ''), 'an old table is converted whole');
	pg_assert_same('ALTER TABLE `t` MODIFY `b` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL, DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
		pg_exact_columns_statement('t', 'utf8mb3_general_ci', array('a' => $right, 'b' => array('utf8mb3_general_ci', $uni)), $create), 'the exact column is not named');
	pg_assert_same(null, pg_exact_columns_statement('t', $uni, array('a' => array($uni, 'ascii_bin')), ''));
}

function test_exact_columns_installer_converts_no_table_as_a_whole()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');

	pg_assert_same(false, stripos($source, 'CONVERT TO CHARACTER SET'));
	pg_assert_true(strpos($source, 'pg_exact_columns_convert(get_tables())') !== false);
}

function test_exact_columns_put_back_plan()
{
	$uni = 'utf8mb4_unicode_ci';
	$wanted = array('name' => 'ascii_bin', 'label' => 'utf8mb4_bin', 'key' => 'ascii_general_ci');
	$asked = array();
	$ascii = function ($column) use (&$asked) {
		$asked[] = $column;

		return $column !== 'name';
	};
	$fits = function ($column, $bytes) {
		return $bytes >= 70000;
	};
	$now = array('name' => array($uni, 'varchar'), 'label' => array($uni, 'varchar'), 'key' => array($uni, 'mediumtext'), 'other' => array($uni, 'text'));

	$plan = pg_exact_columns_put_back_plan($wanted, array('key' => 'text'), $now, $ascii, $fits);
	pg_assert_same(array('label' => array('utf8mb4_bin', ''), 'key' => array('ascii_general_ci', '')), $plan['changes'], 'a longer value keeps the larger type');
	pg_assert_same(array('name'), $plan['left'], 'a value outside ASCII leaves its column as it is');
	pg_assert_same(array('name', 'key'), $asked, 'only a column to become ASCII is looked through');

	$fits = function () {
		return true;
	};
	$plan = pg_exact_columns_put_back_plan($wanted, array('key' => 'text'), array('key' => array('ascii_general_ci', 'mediumtext')), $ascii, $fits);
	pg_assert_same(array('key' => array('ascii_general_ci', 'text')), $plan['changes'], 'the type alone is put back');

	$plan = pg_exact_columns_put_back_plan($wanted, array('key' => 'text'), array('name' => array('ascii_bin', 'varchar'), 'key' => array('ascii_general_ci', 'text')), $ascii, $fits);
	pg_assert_same(array('changes' => array(), 'left' => array()), $plan, 'a right table, and a column that is missing, ask for nothing');
}

function test_exact_columns_put_back_statement()
{
	$create = "CREATE TABLE `t` (\n  `key` mediumtext COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'a, b',\n  `a` char(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,\n  UNIQUE KEY `a` (`a`)\n) ENGINE=InnoDB";

	pg_assert_same("ALTER TABLE `t` MODIFY `key` text CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL COMMENT 'a, b', MODIFY `a` char(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL",
		pg_exact_columns_put_back_statement('t', array('key' => array('ascii_general_ci', 'text'), 'a' => array('ascii_bin', '')), $create));
	pg_assert_same(null, pg_exact_columns_put_back_statement('t', array('gone' => array('ascii_bin', '')), $create));
}

// The step reads the list itself, so a column added to the list later is put
// back too, and it runs after every step that creates or changes one.
function test_exact_columns_step_reads_the_list_last()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	$call = strpos($source, "\tupgrade_2026_11_0_exact_columns_put_back();");
	pg_assert_true($call !== false, 'the step is called');
	pg_assert_true($call > strpos($source, "\tupgrade_2026_11_0_address_columns_exact();"));

	$step = (string) strstr($source, 'function upgrade_2026_11_0_exact_columns_put_back()');
	pg_assert_true(strpos($step, 'pg_exact_columns() as') !== false);
	pg_assert_true(strpos($step, 'STRICT_ALL_TABLES') !== false, 'a character that cannot be kept stops the statement');
}

// iyzipay_3ds_state.created_at has one shape on every site: NOT NULL, the time
// of the insert, never moved by an update. A row without a time goes first, or
// the MODIFY would give it one.
function test_iyzipay_state_time_has_one_shape()
{
	$baseline = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
	$table = substr($baseline, (int) strpos($baseline, 'CREATE TABLE `iyzipay_3ds_state`'), 1200);
	pg_assert_true(strpos($table, "`created_at` timestamp NOT NULL DEFAULT current_timestamp(),\n") !== false, 'the baseline has the shape');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	$step = (string) strstr($source, "function upgrade_2026_11_0_iyzipay_state_time()");
	$guard = strpos($step, "=== 'YES'");
	$delete = strpos($step, 'DELETE FROM iyzipay_3ds_state WHERE created_at IS NULL');
	$modify = strpos($step, "install_modify_column('iyzipay_3ds_state', 'created_at', \"TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP\")");

	pg_assert_true(($guard !== false) && ($delete !== false) && ($modify !== false), 'the step is there');
	pg_assert_true(($guard < $delete) && ($delete < $modify), 'only a column that takes NULL loses rows, before it is changed');
}

// Every server stores "TEXT NOT NULL" alike; a literal default is kept by
// MariaDB, dropped by MySQL and refused by MySQL in strict mode.
function test_text_columns_as_new_have_no_default()
{
	$baseline = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
	pg_assert_same(0, preg_match_all("/^  `\w+` (?:tiny|medium|long)?text\b[^,\n]* DEFAULT '/m", $baseline), 'no TEXT column of the baseline has a literal default');
	pg_assert_true(strpos($baseline, "  `product_image_code_template` text NOT NULL,\n") !== false);

	$step = (string) strstr((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php'), 'function upgrade_2026_11_0_text_columns_as_new()');
	$update = strpos($step, "= '' WHERE ");
	$modify = strpos($step, 'install_modify_column(');
	pg_assert_true(($update !== false) && ($modify !== false) && ($update < $modify), 'a NULL value is emptied before the column refuses it');
}
