<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the database answer time of includes/fn/db_maintenance.php: the
 * median and the slow threshold, the table and the ids the measure reads,
 * the screen's label, and the two findings it gives the Database Engine
 * screen.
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
function pg_test_answer_catalog_row($engine, $data, $index = 0)
{
	return array(
		'engine' => $engine,
		'rows' => 0,
		'data' => (float) $data,
		'index' => (float) $index,
		'bytes' => (float) ($data + $index),
		'free' => 0.0,
		'collation' => 'utf8mb4_unicode_ci',
		'row_format' => 'Dynamic',
		'auto_increment' => null,
		'updated' => null,
		'comment' => '',
	);
}

function pg_test_answer_finding_kinds($findings)
{
	$kinds = array();
	foreach ($findings as $finding) {
		$kinds[] = $finding['kind'];
	}
	return $kinds;
}

function test_db_answer_time_median()
{
	pg_assert_same(null, pg_db_answer_median(array()), 'no reads');
	pg_assert_same(3.0, pg_db_answer_median(array(3)), 'one read');
	pg_assert_same(2.0, pg_db_answer_median(array(9, 1, 2)), 'odd count, unsorted');
	pg_assert_same(2.5, pg_db_answer_median(array(4, 1, 3, 2)), 'even count: the middle two');
	pg_assert_same(0.2, pg_db_answer_median(array(0.1, 0.2, 40.0)), 'one slow read does not move it');
}

// 5 ms and up is slow; a measure that could not be taken is not.
function test_db_answer_time_slow_threshold()
{
	pg_assert_same(5.0, pg_db_answer_slow_ms());
	pg_assert_false(pg_db_answer_slow(null), 'no figure');
	pg_assert_false(pg_db_answer_slow(0.1), 'a local server');
	pg_assert_false(pg_db_answer_slow(4.99), 'just under');
	pg_assert_true(pg_db_answer_slow(5.0), 'at the threshold');
	pg_assert_true(pg_db_answer_slow(25.0), 'the shared host of 2026-12');
}

function test_db_answer_time_summary()
{
	pg_assert_same(null, pg_db_answer_time_summary(array()), 'nothing read');
	pg_assert_same(
		array('median' => 6.2, 'slowest' => 41.0, 'reads' => 3),
		pg_db_answer_time_summary(array(6.2, 41, 5.0))
	);
}

// The largest InnoDB table with a one-column whole-number key; a table
// without one falls to the next largest; none gives nothing.
function test_db_answer_time_pick_table()
{
	$catalog = array(
		'log_text' => pg_test_answer_catalog_row('innodb', 900),
		'old_myisam' => pg_test_answer_catalog_row('myisam', 800),
		'pairs' => pg_test_answer_catalog_row('innodb', 700),
		'page' => pg_test_answer_catalog_row('innodb', 600),
		'style' => pg_test_answer_catalog_row('innodb', 100),
	);

	$keys = array(
		'log_text' => array(array('column' => 'code', 'type' => 'varchar')),
		'old_myisam' => array(array('column' => 'id', 'type' => 'int')),
		'pairs' => array(array('column' => 'a', 'type' => 'int'), array('column' => 'b', 'type' => 'int')),
		'page' => array(array('column' => 'page_id', 'type' => 'INT')),
		'style' => array(array('column' => 'style_id', 'type' => 'bigint')),
	);

	pg_assert_same(array('table' => 'page', 'column' => 'page_id'), pg_db_answer_time_pick($catalog, $keys));

	unset($keys['page'], $keys['style']);
	pg_assert_same(null, pg_db_answer_time_pick($catalog, $keys), 'no numeric key anywhere');
	pg_assert_same(null, pg_db_answer_time_pick(array(), array()), 'empty catalog');
}

// Twenty ids spread over the range, ends included; a short range is read
// round again, so there are always twenty reads.
function test_db_answer_time_ids()
{
	$ids = pg_db_answer_time_ids(1, 1000, 20);
	pg_assert_same(20, count($ids));
	pg_assert_same(1, $ids[0]);
	pg_assert_same(1000, $ids[19]);
	pg_assert_same($ids, array_values(array_unique($ids)), 'no id twice on a long range');

	pg_assert_same(array(5, 6, 7, 5, 6, 7), pg_db_answer_time_ids(5, 7, 6), 'a range shorter than the count');
	pg_assert_same(array_fill(0, 20, 42), pg_db_answer_time_ids(42, 42, 20), 'one row: twenty reads of it');
	pg_assert_same(array(), pg_db_answer_time_ids(10, 1, 20), 'an empty table');
}

function test_db_answer_time_label()
{
	pg_assert_same(pg_format_number(0.04, 2), pg_db_answer_ms(0.043), 'two decimals under 1 ms');
	pg_assert_same(pg_format_number(6.2, 1), pg_db_answer_ms(6.24), 'one decimal under 10 ms');
	pg_assert_same(pg_format_number(41, 0), pg_db_answer_ms(41.3), 'none from 10 ms on');
	pg_assert_same(pg_format_number(10, 0), pg_db_answer_ms(9.97), 'a figure that rounds up to 10 ms prints as 10, not 10.0');
	pg_assert_same(pg_format_number(1.0, 1), pg_db_answer_ms(0.998), 'a figure that rounds up to 1 ms prints as 1.0, not 1.00');
	pg_assert_same('—', pg_db_answer_time_label(null));
	pg_assert_same(
		pg_format_number(6.2, 1) . ' ms (slowest ' . pg_format_number(41, 0) . ' ms)',
		pg_db_answer_time_label(array('median' => 6.2, 'slowest' => 41.0, 'reads' => 20))
	);
	pg_assert_same(
		pg_format_number(0.12, 2) . ' ms (slowest ' . pg_format_number(1.4, 1) . ' ms)',
		pg_db_answer_time_label(array('median' => 0.12, 'slowest' => 1.4, 'reads' => 20)),
		'a fast server'
	);
}

// The two findings from made-up facts: a slow median and a buffer pool
// smaller than this database's InnoDB tables.
function test_db_answer_time_findings()
{
	$mb = 1048576;

	$catalog = array(
		'page' => pg_test_answer_catalog_row('innodb', 200 * $mb, 50 * $mb),
		'visitors' => pg_test_answer_catalog_row('innodb', 40 * $mb, 10 * $mb),
		'old' => pg_test_answer_catalog_row('myisam', 500 * $mb),
	);

	// 300 MB of InnoDB data and index: a 128 MB pool is too small.
	$facts = array(
		'buffer_pool' => (string) (128 * $mb),
		'answer_time' => array('median' => 12.4, 'slowest' => 30.0, 'reads' => 20),
	);

	$findings = pg_db_table_findings($catalog, array(), array(), $facts);
	$kinds = pg_test_answer_finding_kinds($findings);

	pg_assert_true(in_array('answer_slow', $kinds, true), 'slow finding');
	pg_assert_true(in_array('buffer_pool_small', $kinds, true), 'pool finding');

	foreach ($findings as $finding) {
		if ($finding['kind'] == 'answer_slow') {
			pg_assert_same('warning', $finding['level']);
			pg_assert_contains(pg_db_answer_ms(12.4) . ' ms', $finding['text']);
			pg_assert_contains('innodb_buffer_pool_size', $finding['text'], 'says what to do');
		}
		if ($finding['kind'] == 'buffer_pool_small') {
			pg_assert_same('warning', $finding['level']);
			pg_assert_contains(pg_innodb_size_label(128 * $mb), $finding['text']);
			pg_assert_contains(pg_innodb_size_label(300 * $mb), $finding['text']);
			pg_assert_contains('innodb_buffer_pool_size', $finding['text'], 'says what to do');
		}
	}

	// A fast server with room: neither.
	$facts = array(
		'buffer_pool' => (string) (1024 * $mb),
		'answer_time' => array('median' => 0.1, 'slowest' => 0.4, 'reads' => 20),
	);
	$kinds = pg_test_answer_finding_kinds(pg_db_table_findings($catalog, array(), array(), $facts));
	pg_assert_false(in_array('answer_slow', $kinds, true), 'fast');
	pg_assert_false(in_array('buffer_pool_small', $kinds, true), 'large pool');

	// Nothing measured or read: no finding either.
	$kinds = pg_test_answer_finding_kinds(pg_db_table_findings($catalog, array(), array(), array('buffer_pool' => null)));
	pg_assert_false(in_array('answer_slow', $kinds, true), 'no measure');
	pg_assert_false(in_array('buffer_pool_small', $kinds, true), 'no pool size');

	// The MyISAM table does not count towards the InnoDB bytes.
	$kinds = pg_test_answer_finding_kinds(pg_db_table_findings($catalog, array(), array(), array('buffer_pool' => (string) (400 * $mb))));
	pg_assert_false(in_array('buffer_pool_small', $kinds, true), 'only InnoDB counts');
}
