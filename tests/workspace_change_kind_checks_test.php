<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the checks a change meets when it is proposed
 * (ws_change_check() and ws_changes_input() in includes/workspace/changes.php)
 * and for the words an own status and a plan item are shown by.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Every kind an assistant's own files add is sent to the check of its file.
function test_workspace_change_kind_checks_are_asked()
{
	$source = pg_test_function_source('ws_change_check');
	$checks = array(
		'ws_ai_nk_check'       => array('note_keep', 'note_copy', 'channel_note', 'channel_message', 'note_word', 'note_group'),
		'ws_ai_wf_check'       => array('channel_file', 'message_file'),
		'ws_ai_pk_check'       => array('own_status', 'own_quiet_hours', 'own_plan'),
		'ws_ai_campaign_check' => array('campaign', 'contact_group', 'event_location'),
		'ws_ai_cm_check'       => array('glossary_term', 'translation_update', 'group_members'),
	);

	foreach ($checks as $function => $kinds) {
		pg_assert_true(function_exists($function), $function);

		foreach ($kinds as $kind) {
			$case = strpos($source, "case '" . $kind . "':");
			$return = ($case === false) ? false : strpos($source, 'return ', $case);
			pg_assert_true(($return !== false) && (strpos($source, "return function_exists('" . $function . "') ? " . $function . '($viewer, $type, $action, $record, (array) $values)', $case) === $return), $kind . ' asks ' . $function);
		}
	}

	// Run, for the refusals that need no database.
	pg_assert_same(lang('Only the team\'s members post files in its channels.'), ws_change_check(array('id' => 5, 'role' => 3), 'channel_file', 'create', null, array('channel_id' => 8)));
	pg_assert_same(lang('This campaign has been sent, so it can no longer be changed.'),
		ws_change_check(array('id' => 1, 'role' => 0), 'campaign', 'update', array('id' => 4, 'status' => 'complete'), array('status' => 'paused')));
}

// The person's own status, quiet hours and plans are proposed only in their own
// talk, whoever proposes them.
function test_workspace_change_kind_checks_own_talk()
{
	$input = pg_test_function_source('ws_changes_input');
	$own = strpos($input, 'in_array($type, ws_ai_pk_own_kinds(), true)');

	pg_assert_true($own !== false);
	pg_assert_contains('ws_ai_pk_talk_refusal($type, ((int) $task_id !== 0) ? null : ws_channel($channel_id), $asker_id)', $input);
	pg_assert_true($own < strpos($input, "if (\$action === 'bulk')"), 'before anything else is read of it');
}

// A status, its end and a plan item's kind in the words of their screens.
function test_workspace_change_kind_checks_words()
{
	pg_assert_same(lang('Busy'), ws_change_enum_label('own_status', 'busy'));
	pg_assert_same(lang('On leave'), ws_change_enum_label('own_status', 'leave'));
	pg_assert_same(lang('No status'), ws_change_enum_label('own_status', 'clear'));
	pg_assert_same(lang('1 hour'), ws_change_enum_label('own_status', '1h'));
	pg_assert_same(lang('Until morning'), ws_change_enum_label('own_status', 'morning'));
	pg_assert_same(lang('Leave'), ws_change_enum_label('plan_item', 'leave'));
	pg_assert_same(lang('Customer visit'), ws_change_enum_label('plan_item', 'visit'));

	foreach (array_merge(array_keys(pg_person_status_kinds()), array_diff(pg_person_status_ends(), array('at'))) as $value) {
		pg_assert_true(ws_change_enum_label('own_status', $value) !== $value, $value . ' has words');
	}
}
