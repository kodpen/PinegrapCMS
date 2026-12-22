<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the stock count's line corrections against a screen opened
 * before other scans (includes/erp/stock_counts.php): only the boxes the
 * operator changed are written, so a scan made after the page was drawn is
 * not set back by the figures it showed; the writes lock the open count and
 * answer a failed query as a failure; the API's dry run leaves bundles out
 * of the changes as the apply does.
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

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_counts.php');

function erp_stock_count_stale_test_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

function erp_stock_count_stale_test_function($source, $name)
{
	$body = substr($source, (int) strpos($source, 'function ' . $name . '('));
	$end = strpos($body, "\n}\n");

	return ($end === false) ? $body : substr($body, 0, $end);
}

// Only the boxes whose figure differs from what the screen showed are
// written; an untouched box keeps whatever the line holds now.
function test_erp_stock_count_changed_values()
{
	$typed = array(5 => '12', 6 => '3', 7 => '', 8 => '4');
	$shown = array(5 => '10', 6 => '3', 7 => '2', 8 => '4');

	pg_assert_same(array(5 => '12', 7 => ''), erp_stock_count_changed_values($typed, $shown), 'changed and cleared boxes only');

	// Spaces typed around a figure are no change.
	pg_assert_same(array(), erp_stock_count_changed_values(array(5 => ' 10 '), array(5 => '10')), 'same figure with spaces');

	// A box with no shown figure (an older form) is written as typed.
	pg_assert_same(array(9 => '1'), erp_stock_count_changed_values(array(9 => '1'), array()), 'no shown figure');

	// Without the shown figures (the API) every value is written.
	pg_assert_same(array(5 => '12', 6 => '3'), erp_stock_count_changed_values(array(5 => '12', 6 => '3'), null), 'API writes all');

	// A box posted as an array stays out; a shown figure posted as an array
	// counts as not shown.
	pg_assert_same(array(), erp_stock_count_changed_values(array(5 => array('1')), array(5 => '1')), 'array box');
	pg_assert_same(array(5 => '1'), erp_stock_count_changed_values(array(5 => '1'), array(5 => array('1'))), 'array shown');
}

// The screen sends the figure each box showed, and the save reads it.
function test_erp_stock_count_screen_sends_shown()
{
	$screen = erp_stock_count_stale_test_source('erp_stock_count.php');

	pg_assert_contains('name="counted_shown[', $screen, 'each box carries the figure it showed');
	pg_assert_contains("\$_POST['counted_shown']", $screen, 'save and apply pass it on');
}

// The line writes run with the count row locked, refuse a count no longer
// open and answer a failed query as a failure.
function test_erp_stock_count_writes_lock_the_count()
{
	$source = erp_stock_count_stale_test_source('includes/erp/stock_counts.php');

	foreach (array('erp_stock_count_add', 'erp_stock_count_save') as $name) {
		$body = erp_stock_count_stale_test_function($source, $name);

		pg_assert_contains('erp_stock_count_lock_open(', $body, $name . ' locks the open count');
		pg_assert_contains('=== false', $body, $name . ' checks its writes');
		pg_assert_contains('erp_tx_commit()', $body, $name . ' commits');
	}

	$lock = erp_stock_count_stale_test_function($source, 'erp_stock_count_lock_open');
	pg_assert_contains('FOR UPDATE', $lock, 'the count row is locked');
}

// The dry run of the API's apply counts a bundle as no change.
function test_erp_api_stock_count_dry_run_bundles()
{
	$source = erp_stock_count_stale_test_source('includes/erp/api_stock.php');
	$apply = erp_stock_count_stale_test_function($source, 'erp_api_stock_counts_apply');

	pg_assert_contains('p.bundle', $apply, 'bundles are left out of the changes');
}
