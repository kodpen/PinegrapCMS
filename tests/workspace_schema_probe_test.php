<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Workspace asks whether its tables and columns are there through the
 * cached probe of includes/fn/core.php (pg_schema_has(),
 * pg_schema_column_type()), never with its own information_schema read: two
 * of its checks run on every panel page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/access.php');

// No file of the module reads the schema itself.
function test_workspace_schema_probe_no_direct_read()
{
	$files = array();
	$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes/workspace', FilesystemIterator::SKIP_DOTS));

	foreach ($iterator as $file) {
		if (substr((string) $file, -4) === '.php') {
			$files[] = (string) $file;
		}
	}

	pg_assert_true(count($files) > 100, 'module files found');

	foreach ($files as $file) {
		$source = (string) file_get_contents($file);
		$name = substr($file, strlen(PG_FUNCTIONS_DIR) + 1);

		pg_assert_same(0, preg_match('/information_schema/i', $source), $name . ' reads information_schema');
		pg_assert_same(0, preg_match('/SHOW\s+(FULL\s+)?(COLUMNS|TABLES)\b/i', $source), $name . ' runs SHOW COLUMNS/TABLES');
	}
}

// A column's type is kept beside its table, in lower case; a table or column
// the cache does not hold a type for is unknown (null), a missing table or
// a column the table lacks is false.
function test_workspace_schema_probe_type_lookup()
{
	$cache = pg_schema_cache_store(array(), 'ws_channels', array('id', 'kind'));
	$cache = pg_schema_cache_store($cache, 'ws_threads', false);

	pg_assert_same(null, pg_schema_cache_type_lookup($cache, 'ws_channels', 'kind'), 'type not read yet');
	pg_assert_same(false, pg_schema_cache_type_lookup($cache, 'ws_channels', 'other'), 'no such column');
	pg_assert_same(false, pg_schema_cache_type_lookup($cache, 'ws_threads', 'id'), 'missing table');
	pg_assert_same(null, pg_schema_cache_type_lookup($cache, 'ws_refs', 'source_type'), 'unknown table');

	$cache = pg_schema_cache_type_store($cache, 'ws_channels', 'kind', "ENUM('team','Guest')");

	pg_assert_same("enum('team','guest')", pg_schema_cache_type_lookup($cache, 'ws_channels', 'kind'));
}

// Forgetting a table, or storing it again, drops the types read of it.
function test_workspace_schema_probe_type_forget_and_store()
{
	$cache = pg_schema_cache_store(array(), 'ws_channels', array('kind'));
	$cache = pg_schema_cache_type_store($cache, 'ws_channels', 'kind', "enum('team')");

	pg_assert_same(null, pg_schema_cache_type_lookup(pg_schema_cache_store($cache, 'ws_channels', array('kind')), 'ws_channels', 'kind'), 'stored again');
	pg_assert_same(null, pg_schema_cache_type_lookup(pg_schema_cache_forget($cache, 'ws_channels'), 'ws_channels', 'kind'), 'forgotten');
	pg_assert_same(false, pg_schema_cache_type_lookup(pg_schema_cache_store($cache, 'ws_channels', false), 'ws_channels', 'kind'), 'gone');
}

// Types another request wrote to the file are kept, unless this request
// knows the column's type or forgot the table.
function test_workspace_schema_probe_type_merge()
{
	$ours = pg_schema_cache_store(array(), 'ws_channels', array('kind'));
	$ours = pg_schema_cache_type_store($ours, 'ws_channels', 'kind', "enum('team','thread')");
	$ours = pg_schema_cache_store($ours, 'ws_refs', array('source_type'));
	$stored = array(
		'tables' => array('ws_channels' => array('kind'), 'ws_refs' => array('source_type'), 'recycle_bin' => array('item_type')),
		'missing' => array(),
		'types' => array(
			'ws_channels' => array('kind' => "enum('team')"),
			'ws_refs' => array('source_type' => 'varchar(32)'),
			'recycle_bin' => array('item_type' => "enum('page')"),
		),
	);

	$merged = pg_schema_cache_merge($ours, $stored, array('recycle_bin'));

	pg_assert_same("enum('team','thread')", pg_schema_cache_type_lookup($merged, 'ws_channels', 'kind'), 'ours wins');
	pg_assert_same('varchar(32)', pg_schema_cache_type_lookup($merged, 'ws_refs', 'source_type'), 'theirs kept');
	pg_assert_same(null, pg_schema_cache_type_lookup($merged, 'recycle_bin', 'item_type'), 'forgotten table');
	pg_assert_same($ours['tables'], pg_schema_cache_merge($ours, array('tables' => array(), 'missing' => array(), 'types' => 'x'))['tables'], 'bad types ignored');
}

// pg_schema_column_type() answers from the cache, '' for a column that is not there.
function test_workspace_schema_probe_column_type_from_cache()
{
	$cache = pg_schema_cache_store(array(), 'ws_channels', array('kind'));
	$cache = pg_schema_cache_type_store($cache, 'ws_channels', 'kind', "enum('team','guest')");
	$cache = pg_schema_cache_store($cache, 'ws_threads', false);

	pg_test_workspace_schema_with_cache($cache, function () {
		pg_assert_same("enum('team','guest')", pg_schema_column_type('ws_channels', 'kind'));
		pg_assert_same('', pg_schema_column_type('ws_channels', 'other'), 'no such column');
		pg_assert_same('', pg_schema_column_type('ws_threads', 'kind'), 'missing table');
		pg_assert_same('', pg_schema_column_type('bad name', 'kind'), 'not a plain name');
	});
}

// ws_ready() asks pg_schema_has() for its five tables; with $recheck it
// forgets each first, as pg_schema_has() keeps a "no" for the request too
// (a recheck reads the database, which this runner has none of).
function test_workspace_schema_probe_ws_ready_recheck_forgets()
{
	$function = new ReflectionFunction('ws_ready');
	$lines = file($function->getFileName());
	$body = implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));

	foreach (array('ws_channels', 'ws_messages', 'ws_tasks', 'ws_inbox', 'ws_event_people') as $table) {
		pg_assert_true(strpos($body, "'" . $table . "'") !== false, $table . ' asked');
	}

	pg_assert_same(1, preg_match('/if \(\$recheck\) \{\s*pg_schema_forget\(\$table\);/', $body), 'recheck forgets each table');
	pg_assert_same(1, preg_match('/pg_schema_has\(\$table\)/', $body), 'asked through pg_schema_has()');
}

// Runs $test with a connection set and pg_schema_has() knowing $cache (no
// file), restoring both after.
function pg_test_workspace_schema_with_cache(array $cache, callable $test)
{
	if (!class_exists('db')) {
		eval('class db { public static $con; }');
	}

	$state = &pg_schema_cache_state();
	$saved_state = $state;
	$saved_con = db::$con;
	$state = array('loaded' => true, 'file' => '', 'cache' => $cache, 'forgotten' => array());
	db::$con = new stdClass();

	try {
		$test();
	} finally {
		db::$con = $saved_con;
		$state = $saved_state;
	}
}
