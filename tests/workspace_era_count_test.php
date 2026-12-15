<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a version of a cleared conversation counts its messages as the
 * conversation shows them (includes/workspace/eras.php): files sent together
 * are one message, counted by their group's head, in the version kept by
 * Clear, the current conversation's count in Channel settings and the API's
 * eras route.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/eras.php');

function test_workspace_era_written_sql_counts_a_file_group_once()
{
	$grouped = ' AND (file_group = 0 OR file_group = id)';

	pg_assert_same("SUM(deleted_at = 0 AND sender_kind <> 'system' AND (file_group = 0 OR file_group = id))", ws_era_written_sql($grouped), 'a group counts once, by its head');
	pg_assert_same("SUM(deleted_at = 0 AND sender_kind <> 'system')", ws_era_written_sql(''), 'before the group column every file is a message');

	// The test runner has no database, so the column reads as missing.
	pg_assert_same("SUM(deleted_at = 0 AND sender_kind <> 'system')", ws_era_written_sql(), 'the schema is read when no condition is given');
}

function test_workspace_era_counts_use_the_group_rule()
{
	$read = function ($file) {
		return (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
	};

	pg_assert_true(strpos($read('eras.php'), 'MAX(id) AS last_id, MIN(created_at) AS started_at, " . ws_era_written_sql() . " AS written') !== false, 'the version Clear keeps');
	pg_assert_true(strpos($read('actions.php'), 'SELECT MIN(created_at) AS since, " . ws_era_written_sql() . " AS written') !== false, 'the current conversation in Channel settings');
	pg_assert_true(strpos($read('api_channel_reads.php'), 'SELECT MIN(created_at) AS since, " . ws_era_written_sql() . " AS written') !== false, 'the current conversation in the API');

	foreach (array('eras.php', 'actions.php', 'api_channel_reads.php') as $file) {
		pg_assert_same(false, strpos($read($file), "SUM(deleted_at = 0 AND sender_kind <> 'system') AS written"), $file . ' counts no file of a group alone');
	}
}
