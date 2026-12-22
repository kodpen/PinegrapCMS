<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a poll's result, an approval's result and the approval's note on
 * its task are not written in the name of an asker whose account is disabled:
 * the result is a line of the system's, as for an asker who left the team.
 * Read from the source, as the database is needed to disable an account.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_workspace_poll_result_of_a_disabled_asker_is_the_systems()
{
	$source = pg_test_function_source('ws_poll_close');
	$asked = strpos($source, "!pg_user_id_is_disabled((int) \$poll['created_by'])");

	pg_assert_true($asked !== false, 'the asker\'s account is asked for');
	pg_assert_true($asked < strpos($source, 'ws_message_send($asker'), 'before the decision is written');
	pg_assert_true(strpos($source, 'ws_message_send($asker') < strpos($source, '$result_id = ws_message_system($channel[\'id\'], $body)'), 'the system writes it instead');
}

function test_workspace_approval_result_of_a_disabled_asker_is_the_systems()
{
	$source = pg_test_function_source('ws_approval_settle');
	$asked = strpos($source, "!pg_user_id_is_disabled((int) \$approval['created_by'])");

	pg_assert_true($asked !== false, 'the asker\'s account is asked for');
	pg_assert_true($asked < strpos($source, 'ws_message_send($asker'), 'before the decision is written');
	pg_assert_true(strpos($source, 'ws_message_send($asker') < strpos($source, '$result_id = ws_message_system($channel[\'id\'], $body)'), 'the system writes it instead');
}

function test_workspace_approval_task_note_of_a_disabled_asker_is_not_written()
{
	$source = pg_test_function_source('ws_approval_task_note');
	$asked = strpos($source, "pg_user_id_is_disabled((int) \$approval['created_by'])");

	pg_assert_true($asked !== false, 'the asker\'s account is asked for');
	pg_assert_true($asked < strpos($source, 'ws_task_note_add($asker'), 'before the note is written');
}
