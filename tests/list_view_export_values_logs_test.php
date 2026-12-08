<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the typed export values of the logs: Site Log, Audit Trail and the
 * firewall log, from made-up records.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/list_view_export_rows.php');

function test_list_view_export_values_site_log()
{
	$at = list_view_export_rows_time();
	$cells = list_view_export_rows_site_log()['cells'];

	pg_assert_same(array('type' => 'datetime', 'value' => date('Y-m-d H:i:s', $at)), $cells['time']['export'] ?? null, 'the entry\'s moment, not "3 days ago"');
	pg_assert_same((string) $at, $cells['time']['attributes']['data-pg-sort-value'] ?? null, 'the cell still sorts by its time');
}

function test_list_view_export_values_audit()
{
	$at = list_view_export_rows_time();
	$cells = list_view_export_rows_audit()['cells'];

	pg_assert_same(array('type' => 'datetime', 'value' => date('Y-m-d H:i:s', $at)), $cells['date']['export'] ?? null, 'the line\'s moment');
}

function test_list_view_export_values_waf()
{
	$at = list_view_export_rows_time();
	$cells = pg_waf_log_list_row(list_view_export_rows_waf_event(), $at + 120)['cells'];

	pg_assert_same(array('type' => 'datetime', 'value' => date('Y-m-d H:i:s', $at)), $cells['time']['export'] ?? null, 'the first hit\'s moment');
	pg_assert_same(array('type' => 'number', 'value' => 12), $cells['hits']['export'] ?? null, 'the hits, not "×12"');
	pg_assert_same(array('type' => 'number', 'value' => 8), $cells['score']['export'] ?? null, 'the score');

	$cells = pg_waf_log_list_row(list_view_export_rows_waf_event(array('hit_count' => '1')), $at + 120)['cells'];
	pg_assert_same(array('type' => 'number', 'value' => 1), $cells['hits']['export'] ?? null, 'one hit');
}
