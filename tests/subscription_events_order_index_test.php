<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the step that gives subscription_events its index on order_id
 * (upgrade_2026_11_0_subscription_events_order(), 11.0.470): added once, left
 * alone where the table was created with it, and the same index in the step
 * that creates the table and in the install baseline. The step runs in a PHP
 * process of its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The indexes two runs add to a table that has the given ones.
function subscription_events_order_index_test_runs(array $there)
{
	return pg_test_php_run('
define("INSTALL_OR_UPDATE", true);
$there = ' . var_export($there, true) . ';
$added = array();
function lang($text) { return is_array($text) ? $text["string"] : $text; }
function install_note($text) {}
function install_add_index($table, $index, $definition) {
	if (!in_array($index, $GLOBALS["there"], true)) {
		$GLOBALS["there"][] = $index;
		$GLOBALS["added"][] = array($table, $index, $definition);
	}
}
require $pg_dir . "/includes/migrations/2026.11.0.php";
upgrade_2026_11_0_subscription_events_order();
upgrade_2026_11_0_subscription_events_order();
echo json_encode($added);');
}

function test_subscription_events_order_index_is_added_once()
{
	$added = subscription_events_order_index_test_runs(array('idx_subscription'));

	if ($added === null) {
		return;
	}

	pg_assert_same(array(array('subscription_events', 'idx_order', 'INDEX idx_order (order_id)')), $added, 'a table of the earlier shape');
	pg_assert_same(array(), subscription_events_order_index_test_runs(array('idx_subscription', 'idx_order')), 'a table created with the index');
}

function test_subscription_events_order_index_is_the_same_everywhere()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	$baseline = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');

	pg_assert_same(1, preg_match('/CREATE TABLE subscription_events \((.*?)\) ENGINE=/s', $source, $created));
	pg_assert_same(1, preg_match('/KEY idx_subscription \(subscription_id, id\),\s+KEY idx_order \(order_id\)\s*$/', $created[1]), 'the step that creates the table, as its last index');

	pg_assert_same(1, preg_match('/CREATE TABLE `subscription_events` \((.*?)\) ENGINE=/s', $baseline, $new_site));
	pg_assert_same(1, preg_match('/KEY `idx_subscription` \(`subscription_id`,`id`\),\s+KEY `idx_order` \(`order_id`\)\s*$/', $new_site[1]), 'the install baseline, as its last index');

	pg_assert_same(1, preg_match_all('/^\tupgrade_2026_11_0_subscription_events_order\(\);\s+\/\/ 11\.0\.470$/m', $source), 'called once, its label beside the call');
}
