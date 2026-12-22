<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for shared note groups found by reading them through: the count of
 * an own group tells only of the notes its owner reads in it, and a
 * discussion thread purged takes the group shares made in it along.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/note_groups.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/note_group_shares.php');

/**
 * A function's source, from its file.
 *
 * @param string $file relative to pinegrap/
 * @param string $name
 * @return string
 */
function workspace_note_group_shares_hunt_source($file, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, "\nfunction " . $name . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\n}\n", $start);

	return substr($source, $start, ($end === false) ? strlen($source) : $end - $start);
}

function test_workspace_note_group_owner_count_sql()
{
	pg_assert_true(function_exists('ws_note_group_owner_count_sql'), 'the owner\'s count has one place');

	if (!function_exists('ws_note_group_owner_count_sql')) {
		return;
	}

	$sql = ws_note_group_owner_count_sql('g');

	pg_assert_true(strpos($sql, 'p.group_id = g.id') !== false, 'counts the places of the group');
	pg_assert_true(strpos($sql, 'p.user_id = g.user_id') !== false, 'a note the owner keeps there counts');
	pg_assert_true(strpos($sql, 's.via_group = g.id') !== false && strpos($sql, 's.user_id = g.user_id') !== false,
		'a member\'s note counts only while the group passes it on to the owner (not locked, not kept back)');
	pg_assert_true(strpos(ws_note_group_owner_count_sql('x'), 'p.group_id = x.id') !== false, 'the alias is the caller\'s');
}

function test_workspace_note_group_counts_use_the_owner_count()
{
	pg_assert_true(strpos(workspace_note_group_shares_hunt_source('includes/workspace/note_groups.php', 'ws_note_groups'), 'ws_note_group_owner_count_sql(') !== false,
		'the folder of an own group counts what its owner reads');
	pg_assert_true(strpos(workspace_note_group_shares_hunt_source('includes/workspace/api_note_groups.php', 'ws_api_note_groups_reached'), 'ws_note_group_owner_count_sql(') !== false,
		'and so does GET /workspace/note-groups/{id} for the owner');
}

function test_workspace_note_group_shares_leave_with_a_purged_thread()
{
	pg_assert_true(function_exists('ws_note_group_shares_channel_gone'), 'a channel gone forgets the group shares in it');

	$purge = workspace_note_group_shares_hunt_source('includes/workspace/threads.php', 'ws_threads_purge');

	pg_assert_true(strpos($purge, 'ws_note_group_shares_channel_gone(') !== false, 'a purged thread takes its group shares along');

	$gone = workspace_note_group_shares_hunt_source('includes/workspace/note_group_shares.php', 'ws_note_group_shares_channel_gone');

	pg_assert_true(strpos($gone, 'DELETE FROM ws_note_group_shares WHERE channel_id') !== false, 'the share rows of that channel go');
	pg_assert_true(strpos($gone, 'ws_note_groups_ready()') !== false, 'only once the schema is there');
}
