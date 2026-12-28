<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for columns of 2026.11.0 whose readers come in pull requests
 * of their own: visitors.ip_match, erp_stock_moves.stock_changed,
 * subscriptions.address_book_id, quantity and line_answers, and
 * product_attributes.several. The steps run, a fresh install has the same columns and no row is written.
 * Read from the source; no database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function schema_ahead_of_readers_test_table($table)
{
	$sql = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
	$at = strpos($sql, 'CREATE TABLE `' . $table . '`');

	return ($at === false) ? '' : substr($sql, $at, (int) strpos($sql, ";\n", $at) - $at);
}

function schema_ahead_of_readers_test_step($name)
{
	$file = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_same(1, substr_count($file, "\t" . $name . '();'), $name . ' is called once');

	$at = (int) strpos($file, 'function ' . $name . '()');

	return substr($file, $at, (int) strpos($file, "\n}\n", $at) - $at);
}

function test_schema_ahead_of_readers_new_site_has_the_columns()
{
	$visitors = schema_ahead_of_readers_test_table('visitors');

	pg_assert_contains('`ip_match` binary(8) DEFAULT NULL', $visitors);
	pg_assert_contains('KEY `idx_ip_match` (`ip_match`,`stop_timestamp`)', $visitors);
	pg_assert_contains('`stock_changed` int(11) DEFAULT NULL', schema_ahead_of_readers_test_table('erp_stock_moves'));
	pg_assert_contains('`address_book_id` int(10) unsigned DEFAULT NULL', schema_ahead_of_readers_test_table('subscriptions'));
	pg_assert_contains("`quantity` int(10) unsigned DEFAULT NULL,\n  `line_answers` mediumtext DEFAULT NULL", schema_ahead_of_readers_test_table('subscriptions'));
	pg_assert_contains('`several` tinyint(3) unsigned NOT NULL DEFAULT 0', schema_ahead_of_readers_test_table('product_attributes'));
}

function test_schema_ahead_of_readers_steps_only_add()
{
	foreach (array('visitor_ip_match', 'stock_changed', 'subscription_address', 'subscription_line', 'attribute_several') as $topic) {
		$step = schema_ahead_of_readers_test_step('upgrade_2026_11_0_' . $topic);

		pg_assert_contains('install_note(', $step, $topic);
		pg_assert_false((bool) preg_match('/\bdb(_q)?\(|\bUPDATE\b|\bDELETE\b/', $step), $topic . ' writes no row');
	}

	pg_assert_contains('install_pass_spent()', schema_ahead_of_readers_test_step('upgrade_2026_11_0_visitor_ip_match'), 'the visitor table is not copied twice in one pass');
}

function test_schema_ahead_of_readers_preflight_names_the_growing_tables()
{
	$runner = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/runner.php');

	pg_assert_same(1, preg_match("/'2026\\.11\\.0' => array\\([^)]*'visitors', 'erp_stock_moves'/", $runner));
}
