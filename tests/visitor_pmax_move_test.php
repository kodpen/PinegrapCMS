<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the copy-and-rename move of a visitors table already split into
 * months whose partition for later visits (pmax) is too full to be opened
 * into months in place: which move it gets, and when pmax counts as full.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A table split into months gets the 'split' move only while its pmax holds
// more rows than REORGANIZE PARTITION is allowed to copy.
function test_visitor_move_kind_monthly_overflow()
{
	pg_assert_same('split', pg_visitor_move_kind('innodb', 'monthly', true, true), 'a full pmax gets its months back by the move');
	pg_assert_same('', pg_visitor_move_kind('innodb', 'monthly', true, false), 'pmax small enough: the general job opens the months in place');
	pg_assert_same('', pg_visitor_move_kind('innodb', 'monthly', true), 'the full flag defaults to off');
	pg_assert_same('', pg_visitor_move_kind('innodb', 'monthly', false, true), 'the server cannot split');
	pg_assert_same('', pg_visitor_move_kind('innodb', 'other', true, true), 'partitioned another way stays');
	pg_assert_same('split', pg_visitor_move_kind('innodb', 'none', true, false));
	pg_assert_same('engine', pg_visitor_move_kind('myisam', 'monthly', true, true));
}

// pmax is full above PG_VISITOR_PARTITION_OVERFLOW_MAX_ROWS, not at it.
function test_visitor_partition_overflow_full()
{
	pg_assert_same(false, pg_visitor_partition_overflow_full(0));
	pg_assert_same(false, pg_visitor_partition_overflow_full(PG_VISITOR_PARTITION_OVERFLOW_MAX_ROWS));
	pg_assert_same(true, pg_visitor_partition_overflow_full(PG_VISITOR_PARTITION_OVERFLOW_MAX_ROWS + 1));
}
