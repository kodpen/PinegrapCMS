<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the 2026 upgrade steps can be run again on a database that has
 * already passed them (Settings > Jobs > Repair Software, "Run the database
 * upgrade steps again"). A table a 2026 step drops or renames is gone on such
 * a database, so every earlier step that touches it has to ask
 * install_table_exists() first; without the check its ALTER or SELECT stops
 * the chain with MySQL error 1146. The runner cannot be loaded without the
 * upgrade's gate, so the steps are read from their source.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The 2026 migration files in version order.
function migration_rerun_test_files()
{
	$files = glob(PG_FUNCTIONS_DIR . '/includes/migrations/2026*.php');
	$versions = array();

	foreach ($files as $file) {
		$versions[basename($file, '.php')] = $file;
	}

	uksort($versions, 'version_compare');

	return $versions;
}

// Source without comments, so a comment naming a table counts for nothing.
function migration_rerun_test_code($source)
{
	$code = '';

	foreach (token_get_all($source) as $token) {
		if (is_array($token)) {
			if (($token[0] == T_COMMENT) || ($token[0] == T_DOC_COMMENT)) {
				$code .= "\n";
				continue;
			}
			$code .= $token[1];
		} else {
			$code .= $token;
		}
	}

	return $code;
}

// Every top-level function of the 2026 steps, in version order and, inside a
// file, in the order they are written.
function migration_rerun_test_functions()
{
	$functions = array();

	foreach (migration_rerun_test_files() as $version => $file) {
		$code = migration_rerun_test_code((string) file_get_contents($file));
		$parts = preg_split('/^function\s+(\w+)\s*\(/m', $code, -1, PREG_SPLIT_DELIM_CAPTURE);

		for ($i = 1; $i + 1 < count($parts); $i += 2) {
			$functions[] = array('version' => $version, 'name' => $parts[$i], 'body' => $parts[$i + 1]);
		}
	}

	return $functions;
}

// The tables a step leaves gone: dropped and not created again later in the
// same function, or renamed away. Each entry says which step does it and which
// table names a guard may ask about.
function migration_rerun_test_gone_tables($functions)
{
	$gone = array();

	foreach ($functions as $index => $function) {
		$body = $function['body'];

		preg_match_all("/install_drop_table\\('([a-z_0-9]+)'\\)|DROP TABLE (?:IF EXISTS )?`?([a-z_0-9]+)/", $body, $drops, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

		foreach ($drops as $drop) {
			$table = ($drop[1][0] !== '') ? $drop[1][0] : $drop[2][0];
			$after = substr($body, $drop[0][1]);

			if (preg_match("/install_create_table\\('" . preg_quote($table, '/') . "'/", $after)) {
				continue;
			}

			$gone[] = array('table' => $table, 'guards' => array($table), 'index' => $index);
		}

		preg_match_all("/install_rename_table\\('([a-z_0-9]+)',\\s*'([a-z_0-9]+)'\\)/", $body, $renames, PREG_SET_ORDER);

		foreach ($renames as $rename) {
			$gone[] = array('table' => $rename[1], 'guards' => array($rename[1], $rename[2]), 'index' => $index);
		}
	}

	return $gone;
}

function test_migration_rerun_finds_the_tables_2026_drops_and_renames()
{
	$functions = migration_rerun_test_functions();
	$tables = array();

	foreach (migration_rerun_test_gone_tables($functions) as $entry) {
		$tables[] = $entry['table'];
	}

	// The reader still sees the cases that broke a rerun, so the next test
	// does not pass by finding nothing.
	pg_assert_true(in_array('custom_apps', $tables, true), '2026.4.4 drops custom_apps');
	pg_assert_true(in_array('erp_parasut_log', $tables, true), '2026.4.4 renames erp_parasut_log');
	pg_assert_false(in_array('waf_log', $tables, true), 'waf_log is created again after 2026.2.6 drops it');
}

function test_migration_rerun_earlier_steps_check_a_table_before_touching_it()
{
	$functions = migration_rerun_test_functions();

	foreach (migration_rerun_test_gone_tables($functions) as $entry) {
		$pattern = '/\b' . preg_quote($entry['table'], '/') . '\b/';

		for ($j = 0; $j < $entry['index']; $j++) {
			$body = $functions[$j]['body'];

			if (!preg_match($pattern, $body)) {
				continue;
			}

			$guarded = false;

			foreach ($entry['guards'] as $guard) {
				if (strpos($body, "install_table_exists('" . $guard . "')") !== false) {
					$guarded = true;
				}
			}

			pg_assert_true($guarded, $functions[$j]['version'] . ' ' . $functions[$j]['name'] . '() touches ' . $entry['table'] . ', which ' . $functions[$entry['index']]['version'] . ' removes, without install_table_exists()');
		}
	}
}
