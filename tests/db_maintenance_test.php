<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pure helpers of includes/fn/db_maintenance.php: which tables
 * are worth an OPTIMIZE, and the order and limits of the findings the
 * Database Engine screen lists.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A catalog row as pg_db_table_catalog() returns it.
function pg_test_db_catalog_row($engine, $bytes, $free, $rows = 0)
{
	return array(
		'engine' => $engine,
		'rows' => $rows,
		'data' => (float) $bytes,
		'index' => 0.0,
		'bytes' => (float) $bytes,
		'free' => (float) $free,
		'collation' => 'utf8mb4_unicode_ci',
		'row_format' => 'Dynamic',
		'auto_increment' => null,
		'updated' => null,
	);
}

// At least 10 MB free and at least a fifth of the file.
function test_db_maintenance_optimize_candidates_thresholds()
{
	$mb = 1048576;

	$catalog = array(
		'large_table' => pg_test_db_catalog_row('innodb', 1024 * $mb, 50 * $mb),
		'holey_table' => pg_test_db_catalog_row('myisam', 50 * $mb, 15 * $mb),
		'small_free' => pg_test_db_catalog_row('myisam', 10 * $mb, 9 * $mb),
		'clean_table' => pg_test_db_catalog_row('innodb', 5 * $mb, 0),
	);

	pg_assert_same(array('holey_table'), pg_db_optimize_candidates($catalog));

	pg_assert_same(array(), pg_db_optimize_candidates(array()), 'empty catalog');
}

// MyISAM and Aria count the holes inside the data file (DATA_FREE is part
// of DATA_LENGTH); InnoDB's free extents come on top of the table's pages.
// The share is taken of the file either way.
function test_db_maintenance_myisam_free_space_is_inside_the_data_file()
{
	$mb = 1048576;

	$catalog = array(
		// 11 MB of holes in a 50 MB data file: 22 %, worth an OPTIMIZE.
		'holey_myisam' => pg_test_db_catalog_row('myisam', 50 * $mb, 11 * $mb),
		'holey_aria' => pg_test_db_catalog_row('aria', 50 * $mb, 11 * $mb),
		// 11 MB free beside 50 MB of pages: 18 %, not worth it.
		'tight_innodb' => pg_test_db_catalog_row('innodb', 50 * $mb, 11 * $mb),
	);

	pg_assert_same(array('holey_myisam', 'holey_aria'), pg_db_optimize_candidates($catalog));

	$texts = array();

	foreach (pg_db_table_findings(array('half_myisam' => pg_test_db_catalog_row('myisam', 40 * $mb, 20 * $mb)), array(), array('issues' => array()), array()) as $finding) {
		if ($finding['kind'] === 'fragmented') {
			$texts[] = $finding['text'];
		}
	}

	pg_assert_same(1, count($texts), 'one fragmented finding');
	pg_assert_true(strpos($texts[0], '(50 %)') !== false, 'share of the data file: ' . $texts[0]);
}

// With innodb_file_per_table off every InnoDB table reports the shared
// tablespace's free space as its own: none of them is a candidate, and no
// fragmented finding is written for them. MyISAM tables still are.
function test_db_maintenance_shared_tablespace_is_not_a_candidate()
{
	$mb = 1048576;

	$catalog = array(
		'shared_innodb' => pg_test_db_catalog_row('innodb', 20 * $mb, 64 * $mb),
		'holey_myisam' => pg_test_db_catalog_row('myisam', 50 * $mb, 15 * $mb),
	);

	pg_assert_same(array('shared_innodb', 'holey_myisam'), pg_db_optimize_candidates($catalog), 'file per table');
	pg_assert_same(array('shared_innodb', 'holey_myisam'), pg_db_optimize_candidates($catalog, array('file_per_table' => '1')), 'file per table on');
	pg_assert_same(array('holey_myisam'), pg_db_optimize_candidates($catalog, array('file_per_table' => '0')), 'shared tablespace');
	pg_assert_same(array('holey_myisam'), pg_db_optimize_candidates($catalog, array('file_per_table' => 'OFF')), 'shared tablespace, OFF');

	$findings = pg_db_table_findings($catalog, array(), array('issues' => array()), array('file_per_table' => '0'));

	$kinds = array();

	foreach ($findings as $finding) {
		$kinds[] = $finding['kind'] . ':' . $finding['table'];
	}

	pg_assert_same(array('fragmented:holey_myisam', 'file_per_table:'), $kinds, 'findings with a shared tablespace');
}

// Danger before warning before info, the larger first within a level; the
// large-table findings stop at five.
function test_db_maintenance_findings_order_and_large_limit()
{
	$mb = 1048576;

	$catalog = array();

	for ($i = 1; $i <= 7; $i++) {
		$catalog['big_' . $i] = pg_test_db_catalog_row('innodb', (100 + $i) * $mb, 0, 1000 * $i);
	}

	$catalog['holey'] = pg_test_db_catalog_row('myisam', 40 * $mb, 20 * $mb);
	$catalog['broken'] = pg_test_db_catalog_row('', 0, 0);
	$catalog['repaired_one'] = pg_test_db_catalog_row('myisam', 2 * $mb, 0);

	$pending = array(
		'holey' => array('engine' => 'myisam', 'rows' => 0, 'bytes' => 40.0 * $mb, 'row_estimate' => null),
	);

	$health = array(
		'checked_at' => 0,
		'tables' => 3,
		'issues' => array(
			'broken' => array('error'),
			'repaired_one' => array('repaired'),
		),
	);

	$facts = array('file_per_table' => '1', 'strict_mode' => '0');

	$findings = pg_db_table_findings($catalog, $pending, $health, $facts);

	$kinds = array();

	foreach ($findings as $finding) {
		$kinds[] = $finding['kind'] . ':' . $finding['table'];
	}

	pg_assert_same(array(
		'unreadable:broken',
		'fragmented:holey',
		'health:repaired_one',
		'large:big_7',
		'large:big_6',
		'large:big_5',
		'large:big_4',
		'large:big_3',
		'myisam:',
		'strict_mode:',
	), $kinds, 'kinds in order');

	pg_assert_same('danger', $findings[0]['level'], 'first level');
	pg_assert_same('info', $findings[count($findings) - 1]['level'], 'last level');
	pg_assert_contains('broken', $findings[0]['text']);
}

// A pending table whose row does not fit is a warning; one without an
// estimate is not.
function test_db_maintenance_findings_too_wide()
{
	$estimate = array('bytes' => 14342, 'limit' => 8126, 'fits' => false, 'columns' => 91, 'inline_columns' => 91, 'external_columns' => 0, 'fixed_columns' => 0, 'nullable' => 91, 'widest' => array());

	$catalog = array(
		'config' => pg_test_db_catalog_row('myisam', 65536, 0),
		'page' => pg_test_db_catalog_row('myisam', 32768, 0),
	);

	$pending = array(
		'config' => array('engine' => 'myisam', 'rows' => 1, 'bytes' => 65536.0, 'row_estimate' => $estimate),
		'page' => array('engine' => 'myisam', 'rows' => 1, 'bytes' => 32768.0, 'row_estimate' => null),
	);

	$findings = pg_db_table_findings($catalog, $pending, array('issues' => array()), array());

	pg_assert_same('too_wide', $findings[0]['kind'], 'first kind');
	pg_assert_same('config', $findings[0]['table'], 'first table');
	pg_assert_same('warning', $findings[0]['level'], 'first level');
	pg_assert_same('myisam', $findings[1]['kind'], 'second kind');
	pg_assert_same(2, count($findings), 'findings');
}

// The product and version are read from what VERSION() and
// mysqli_get_server_info() return, including MariaDB's replication prefix.
function test_db_maintenance_server_version()
{
	pg_assert_same(array('product' => 'MySQL', 'version' => '5.7.44', 'label' => 'MySQL 5.7.44'), pg_db_server_version('5.7.44-log'), 'MySQL 5.7');
	pg_assert_same(array('product' => 'MySQL', 'version' => '8.0.12', 'label' => 'MySQL 8.0.12'), pg_db_server_version('8.0.12'), 'MySQL 8.0.12');
	pg_assert_same(array('product' => 'MariaDB', 'version' => '10.3.39', 'label' => 'MariaDB 10.3.39'), pg_db_server_version('5.5.5-10.3.39-MariaDB-1:10.3.39+maria~ubu2004'), 'MariaDB with the prefix');
	pg_assert_same(array('product' => 'MariaDB', 'version' => '11.8.9', 'label' => 'MariaDB 11.8.9'), pg_db_server_version('11.8.9-MariaDB-ubu2404'), 'MariaDB 11');
	pg_assert_same(array('product' => 'MariaDB', 'version' => '10.3.28', 'label' => 'MariaDB 10.3.28'), pg_db_server_version('10.3.28-MariaDB-cll-lve'), 'MariaDB on a shared host');
	pg_assert_same('5.6.0', pg_db_server_version('5.6')['version'], 'two parts');
	pg_assert_same(array('product' => 'MySQL', 'version' => '', 'label' => 'MySQL'), pg_db_server_version(''), 'nothing to read');
}

// MySQL 5.7 and MariaDB 10.2 are the oldest servers the schema is built on;
// a version that cannot be read is not refused.
function test_db_maintenance_server_supported()
{
	pg_assert_false(pg_db_server_supported(pg_db_server_version('5.6.51')), 'MySQL 5.6');
	pg_assert_true(pg_db_server_supported(pg_db_server_version('5.7.44')), 'MySQL 5.7');
	pg_assert_true(pg_db_server_supported(pg_db_server_version('8.0.12')), 'MySQL 8.0.12');
	pg_assert_true(pg_db_server_supported(pg_db_server_version('9.4.0')), 'MySQL 9.4');
	pg_assert_false(pg_db_server_supported(pg_db_server_version('5.5.5-10.1.48-MariaDB-1~bionic')), 'MariaDB 10.1');
	pg_assert_true(pg_db_server_supported(pg_db_server_version('5.5.5-10.2.44-MariaDB-1:10.2.44+maria~bionic')), 'MariaDB 10.2');
	pg_assert_true(pg_db_server_supported(pg_db_server_version('11.8.9-MariaDB')), 'MariaDB 11.8');
	pg_assert_true(pg_db_server_supported(pg_db_server_version('unknown')), 'unreadable');
	pg_assert_true(pg_db_server_supported(null), 'no server');
}

// "Check all tables" counts an error and a check that could not run as
// issues, a repair as a repair, a healthy table as neither.
function test_db_maintenance_check_summary()
{
	$report = array(
		'a' => array('error'),
		'b' => array('check_failed'),
		'c' => array('repaired'),
		'd' => array('healthy'),
	);
	pg_assert_same(array('issues' => 2, 'repaired' => 1), pg_db_check_summary($report), 'one of each');
	pg_assert_same(array('issues' => 0, 'repaired' => 0), pg_db_check_summary(array('d' => array('healthy'))), 'all healthy');
	pg_assert_same(array('issues' => 0, 'repaired' => 0), pg_db_check_summary(array()), 'nothing checked');
}

// The process list holds the statements of every database the user can see
// (every one on the server with the PROCESS privilege). Only a statement run
// in this site's own database holds this site's table; another site's ALTER
// on its own `orders` neither blocks this one's nor greys out the screen.
function test_db_maintenance_running_statement_only_in_this_database()
{
	$row = function ($id, $db, $info) {
		return array('ID' => $id, 'TIME' => '42', 'STATE' => 'copy to tmp table', 'INFO' => $info, 'DB' => $db, 'CURRENT_DB' => 'site_a');
	};

	$elsewhere = $row('7', 'site_b', 'ALTER TABLE `orders` ENGINE=InnoDB');
	$here = $row('8', 'site_a', 'ALTER TABLE `orders` ENGINE=InnoDB');

	pg_assert_same(null, pg_db_running_statement_pick(array($elsewhere), 'orders', array('ALTER TABLE')), 'another database\'s ALTER');
	pg_assert_same(null, pg_db_running_statement_pick(array($elsewhere), '', array('ALTER TABLE')), 'another database\'s ALTER, any table');
	pg_assert_same(null, pg_db_running_statement_pick(array($row('9', null, 'CHECK TABLE `orders`')), '', array('CHECK TABLE')), 'a thread with no database');
	pg_assert_same('8', pg_db_running_statement_pick(array($elsewhere, $here), 'orders', array('ALTER TABLE'))['ID'], 'this database\'s ALTER');
	pg_assert_same('8', pg_db_running_statement_pick(array($elsewhere, $here), '', array('ALTER TABLE'))['ID'], 'this database, any table');

	// The table matching itself is unchanged.
	pg_assert_same(null, pg_db_running_statement_pick(array($here), 'order', array('ALTER TABLE')), 'a longer name');
	pg_assert_same('10', pg_db_running_statement_pick(array($row('10', 'site_a', 'CHECK TABLE `page`, `orders` MEDIUM')), 'orders', array('CHECK TABLE'))['ID'], 'a name in a list');
	pg_assert_same(null, pg_db_running_statement_pick(array($here), 'orders', array('OPTIMIZE TABLE')), 'another verb');
}

// OPTIMIZE, CHECK and REPAIR TABLE answer most failures as result rows. An
// error row is a failure, and so is a status row that says the operation
// failed and the note an engine without the operation answers with; OK,
// "Table is already up to date" and InnoDB's "recreate + analyze" note are
// not.
function test_db_maintenance_admin_message_failed()
{
	$message = function ($type, $text) {
		return array('Table' => 'site.page', 'Op' => 'repair', 'Msg_type' => $type, 'Msg_text' => $text);
	};

	pg_assert_true(pg_db_admin_message_failed($message('error', 'Corrupt')), 'an error row');
	pg_assert_true(pg_db_admin_message_failed($message('Error', 'Got error 28 from storage engine')), 'an error row in another case');
	pg_assert_true(pg_db_admin_message_failed($message('status', 'Operation failed')), 'Operation failed');
	pg_assert_true(pg_db_admin_message_failed($message('status', 'Invalid argument')), 'Invalid argument');
	pg_assert_true(pg_db_admin_message_failed($message('status', 'Operation need committed state')), 'committed state');
	pg_assert_true(pg_db_admin_message_failed($message('status', 'Unknown - internal error 12 during operation')), 'internal error');
	pg_assert_true(pg_db_admin_message_failed($message('note', 'The storage engine for the table doesn\'t support repair')), 'MERGE cannot repair');
	pg_assert_true(pg_db_admin_message_failed($message('note', 'The storage engine for the table doesn\'t support optimize')), 'MEMORY cannot optimize');

	pg_assert_false(pg_db_admin_message_failed($message('status', 'OK')), 'OK');
	pg_assert_false(pg_db_admin_message_failed($message('status', 'Table is already up to date')), 'nothing to do');
	pg_assert_false(pg_db_admin_message_failed($message('note', 'Table does not support optimize, doing recreate + analyze instead')), 'InnoDB OPTIMIZE');
	pg_assert_false(pg_db_admin_message_failed($message('warning', 'Number of rows changed from 10 to 9')), 'a repair warning');
	pg_assert_false(pg_db_admin_message_failed($message('status', 'Engine-independent statistics collected')), 'MariaDB statistics');
}

// The hourly check's report is up to an hour old. A table dropped since
// (an uninstalled module, an upgrade step) is no danger to list; when the
// catalog could not be read at all, every report entry stays.
function test_db_maintenance_findings_skip_a_dropped_table()
{
	$catalog = array('page' => pg_test_db_catalog_row('myisam', 1048576, 0));

	$health = array(
		'checked_at' => 0,
		'tables' => 2,
		'issues' => array(
			'page' => array('error'),
			'gone_table' => array('check_failed'),
		),
	);

	$tables = function ($findings) {
		$list = array();
		foreach ($findings as $finding) {
			if ($finding['kind'] === 'health') {
				$list[] = $finding['table'];
			}
		}
		return $list;
	};

	pg_assert_same(array('page'), $tables(pg_db_table_findings($catalog, array(), $health, array())), 'the dropped table is left out');
	pg_assert_same(array('page', 'gone_table'), $tables(pg_db_table_findings(array(), array(), $health, array())), 'no catalog: all stay');
}

// REPAIR TABLE is offered for the MyISAM family and for a table whose
// definition the server could not read because the table is marked as
// crashed: MySQL 5.7 and MariaDB answer ENGINE NULL for such a MyISAM table
// and put the error in TABLE_COMMENT.
function test_db_maintenance_repairable_tables()
{
	$crashed = pg_test_db_catalog_row('', 0, 0);
	$crashed['comment'] = 'Table \'./site/page\' is marked as crashed and should be repaired';

	$key_file = pg_test_db_catalog_row('', 0, 0);
	$key_file['comment'] = 'Incorrect key file for table \'page\'; try to repair it';

	$missing = pg_test_db_catalog_row('', 0, 0);
	$missing['comment'] = 'Tablespace is missing for table `site`.`page`.';

	pg_assert_true(pg_db_table_repairable(pg_test_db_catalog_row('myisam', 0, 0)), 'MyISAM');
	pg_assert_true(pg_db_table_repairable(pg_test_db_catalog_row('aria', 0, 0)), 'Aria');
	pg_assert_true(pg_db_table_repairable(pg_test_db_catalog_row('mrg_myisam', 0, 0)), 'MERGE');
	pg_assert_true(pg_db_table_repairable($crashed), 'unreadable, marked as crashed');
	pg_assert_true(pg_db_table_repairable($key_file), 'unreadable, key file to repair');

	pg_assert_false(pg_db_table_repairable(pg_test_db_catalog_row('innodb', 0, 0)), 'InnoDB');
	pg_assert_false(pg_db_table_repairable(pg_test_db_catalog_row('memory', 0, 0)), 'MEMORY');
	pg_assert_false(pg_db_table_repairable($missing), 'unreadable for another reason');
	pg_assert_false(pg_db_table_repairable(pg_test_db_catalog_row('', 0, 0)), 'unreadable, no comment');

	pg_assert_true(pg_db_table_marked_crashed($crashed), 'crashed');
	pg_assert_false(pg_db_table_marked_crashed($missing), 'missing tablespace');
	pg_assert_false(pg_db_table_marked_crashed(array('engine' => 'myisam', 'comment' => 'marked as crashed')), 'a readable table is not unreadable-crashed');
}

// The unreadable finding of a crashed table says so: the server's own
// "cannot read the definition" hides that a REPAIR is the fix.
function test_db_maintenance_crashed_finding_text()
{
	$crashed = pg_test_db_catalog_row('', 0, 0);
	$crashed['comment'] = 'Table \'./site/page\' is marked as crashed and should be repaired';

	$texts = array();

	foreach (pg_db_table_findings(array('page' => $crashed, 'other' => pg_test_db_catalog_row('', 0, 0)), array(), array('issues' => array('page' => array('error'))), array()) as $finding) {
		$texts[$finding['kind'] . ':' . $finding['table']] = $finding['text'];
	}

	pg_assert_same(array('unreadable:page', 'unreadable:other'), array_keys($texts));
	pg_assert_true(strpos($texts['unreadable:page'], 'marked as crashed') !== false, $texts['unreadable:page']);
	pg_assert_true(strpos($texts['unreadable:other'], 'cannot read the table\'s definition') !== false, $texts['unreadable:other']);
}
