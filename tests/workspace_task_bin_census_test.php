<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The bin of Workspace tasks (includes/fn/ws_task_bin.php): a deleted task
 * keeps its row with ws_tasks.deleted_at set, so every query that reads
 * ws_tasks must add ws_task_live_sql() or the task shows up again in a list,
 * a count, a reminder or a flow. The census reads the product's source and
 * fails on a function that reads ws_tasks (FROM or JOIN ws_tasks in a string)
 * with fewer gate calls than reads, unless it is named here with the reason
 * it reads binned tasks too, or with the reason one gate covers its reads.
 * The pure rules of the bin are tested too.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The readers that read binned tasks on purpose: file::function => reason.
function workspace_task_bin_census_allowed()
{
	return array(
		'includes/erp/hours_list.php::erp_hours_list_may_read'           => 'an invoice bills the hours of a binned task too, and only the people of its channel may read them',
		'includes/fn/privacy_ws_records.php::_pg_privacy_ws_notes_or_board' => 'an erasure asks whether a board has a card, and a binned one still holds its words and may be restored',
		'includes/fn/ws_task_bin.php::ws_task_binned'                    => 'reads the bin itself: restore and the purge',
		'includes/fn/ws_task_bin.php::ws_task_bin_purge'                 => 'the sweep reads the binned tasks whose days are over',
		'includes/fn/ws_task_bin.php::ws_task_bin_list'                  => 'the "Deleted tasks" view reads the bin itself',
		'includes/fn/ws_task_bin.php::ws_task_bin_mine_sql'              => 'which channels have a task in the bin, for the reads of the bin',
		'includes/fn/ws_task_bin.php::ws_task_bin_count'                 => 'the count on "Deleted tasks" counts the bin itself',
		'includes/fn/privacy_mail_conversations.php::pg_privacy_mail_conversations_kept' => 'the dry run counts the tasks that stay when a conversation goes, and a binned one stays too',
		'includes/workspace/assistant_conversation_delete.php::ws_conversation_delete_lines' => 'a task in the bin takes the checklist over too before its line is deleted, as it can come back',
		'includes/workspace/recurrence.php::ws_recurrence_spawn'         => 'a photo in a note of a binned copy stays with that copy too, so its notes are read as well',
		'includes/workspace/api_task_bin.php::ws_api_tasks_binned_list'  => 'GET /workspace/tasks?deleted=1 lists the bin itself',
		'includes/workspace/claude.php::ws_claude_draft_orphan_task'     => 'finds the task a stuck draft already made, binned or not, so it is never made twice',
		'includes/workspace/content_rules.php::ws_content_rules_task_private' => 'a binned task read by a list of the bin is judged by its channel, as a live one is',
		'includes/workspace/flow_runs.php::ws_flow_step_task_find'       => 'a retried flow step finds the task it made, binned or not, so it is never made twice',
		'includes/workspace/guests.php::ws_guest_check'                  => 'a checklist made into a task stays the task\'s while it is in the bin, so a restore finds it as it was',
		'includes/workspace/ai_board_kinds.php::ws_ai_bk_choice_tasks'   => 'a binned task\'s field values count, as a restore brings them back',
		'includes/workspace/change_open.php::ws_change_task_channels'     => 'a task a change put into the bin is told by the channel it stood in',
		'includes/workspace/guests.php::ws_guest_earlier_changed'        => 'a task put into the bin or taken out of it changes its card, so the guest\'s open page reads the card again',
		'includes/workspace/guests.php::ws_guest_messages'               => 'a checklist made into a task stays the task\'s while it is in the bin, so a restore finds it as it was',
		'includes/workspace/notify.php::ws_inbox_reach_lost'             => 'a lost channel takes the inbox lines of its binned tasks too, so a restore never shows them to who lost it',
		'includes/workspace/notify.php::ws_inbox_reach_regained'         => 'a regained channel gives back the inbox lines of its binned tasks too',
		'includes/workspace/task_fields.php::ws_task_field_held_values'  => 'a binned task\'s field values count, as a restore brings them back',
		'includes/workspace/task_fields.php::ws_task_field_value_count'  => 'a binned task\'s field values count, as a restore brings them back',
		'includes/workspace/task_time.php::ws_task_time_lineless_of'     => 'time whose invoice line was taken off is freed for a binned task too, as the unlink frees it',
		'includes/workspace/task_time.php::ws_task_time_unlink'          => 'a removed invoice frees the time of every task it held, a binned one too',
		'includes/workspace/task_time.php::ws_task_time_with_holds'      => 'an invoice holds the time of a binned task too, and only the channel the task stands in is read',
		'includes/workspace/task_work.php::ws_checklist_tasks_detach'    => 'a deleted checklist hands its items to every task made of it, a binned one too',
		'includes/workspace/task_work.php::ws_checklist_tasks_refresh'   => 'a binned task\'s progress stays true for a restore',
	);
}

// The functions whose reads share one gated condition: file::function => reason.
function workspace_task_bin_census_shared()
{
	return array(
		'includes/workspace/scheduled.php::ws_scheduled_metric_value' => 'the gate is added to $channel, which every count appends',
		'includes/workspace/scheduled.php::ws_scheduled_task_digest'  => 'the gate is in $where, which every read implodes',
		'includes/workspace/status.php::ws_status_facts'              => 'the gate is in $open, which the open count, the overdue and the stale lists share',
	);
}

// Every function of the product that reads ws_tasks: file::function =>
// reads, gates, lines.
function workspace_task_bin_census_read()
{
	$root = PG_FUNCTIONS_DIR;
	$out = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		$path = str_replace('\\', '/', $file->getPathname());

		if (substr($path, -4) !== '.php') {
			continue;
		}

		$relative = substr($path, strlen($root) + 1);

		// Migrations and the installer build the table; they read no task.
		if (preg_match('#^(includes/migrations/|includes/install/|install/|vendor/|dev/)#', $relative)) {
			continue;
		}

		$source = (string) file_get_contents($path);

		if (stripos($source, 'ws_tasks') === false) {
			continue;
		}

		$depth = 0;
		$stack = array();
		$pending = null;

		foreach (token_get_all($source) as $token) {
			if (!is_array($token)) {
				if ($token === '{') {
					$depth++;

					if (($pending !== null) && ($pending !== '?')) {
						$stack[] = array($pending, $depth);
					}

					$pending = null;
				} elseif ($token === '}') {
					if (!empty($stack) && (end($stack)[1] === $depth)) {
						array_pop($stack);
					}

					$depth--;
				} elseif (($token === ';') && ($pending !== '?')) {
					$pending = null;
				}

				continue;
			}

			if ($token[0] === T_FUNCTION) {
				$pending = '?';
				continue;
			}

			if (($pending === '?') && ($token[0] === T_STRING)) {
				$pending = $token[1];
				continue;
			}

			if (in_array($token[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true)) {
				$depth++;
				continue;
			}

			$key = $relative . '::' . (empty($stack) ? '(file)' : end($stack)[0]);

			if (in_array($token[0], array(T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE), true)) {
				$reads = preg_match_all('/(?<!DELETE )\b(FROM|JOIN)\s+ws_tasks\b/i', $token[1]);

				if ($reads > 0) {
					$out[$key] = ($out[$key] ?? array('reads' => 0, 'gates' => 0, 'lines' => array()));
					$out[$key]['reads'] += $reads;
					$out[$key]['lines'][] = $token[2];
				}
			}

			if (($token[0] === T_STRING) && ($token[1] === 'ws_task_live_sql')) {
				$out[$key] = ($out[$key] ?? array('reads' => 0, 'gates' => 0, 'lines' => array()));
				$out[$key]['gates']++;
			}
		}
	}

	return $out;
}

function test_workspace_task_bin_census_every_reader_gated_or_named()
{
	$allowed = workspace_task_bin_census_allowed();
	$shared = workspace_task_bin_census_shared();
	$bad = array();
	$reads = 0;

	foreach (workspace_task_bin_census_read() as $key => $found) {
		if ($found['reads'] === 0) {
			continue;
		}

		$reads += $found['reads'];

		if (isset($allowed[$key]) || ($found['gates'] >= $found['reads']) || (isset($shared[$key]) && ($found['gates'] > 0))) {
			continue;
		}

		$bad[] = $key . ' (line ' . implode(', ', $found['lines']) . ')';
	}

	pg_assert_same(array(), $bad, 'readers of ws_tasks without ws_task_live_sql() or a named reason');
	pg_assert_true($reads >= 90, 'the census finds the readers (' . $reads . ')');
}

function test_workspace_task_bin_census_names_only_readers()
{
	$found = workspace_task_bin_census_read();
	$stale = array();

	foreach (array_merge(array_keys(workspace_task_bin_census_allowed()), array_keys(workspace_task_bin_census_shared())) as $key) {
		if (empty($found[$key]['reads'])) {
			$stale[] = $key;
		}
	}

	pg_assert_same(array(), $stale, 'named functions that no longer read ws_tasks');
}

function test_workspace_task_bin_census_allowed_are_ungated()
{
	$found = workspace_task_bin_census_read();
	$gated = array();

	foreach (array_keys(workspace_task_bin_census_allowed()) as $key) {
		if (!empty($found[$key]['gates']) && ($found[$key]['gates'] >= $found[$key]['reads'])) {
			$gated[] = $key;
		}
	}

	pg_assert_same(array(), $gated, 'functions named as reading the bin that are gated after all');
}

function test_workspace_task_bin_live_sql_for()
{
	pg_assert_same('(t.deleted_at = 0)', ws_task_live_sql_for('t', true), 'with an alias');
	pg_assert_same('(deleted_at = 0)', ws_task_live_sql_for('', true), 'without an alias');
	pg_assert_same('(ws_tasks.deleted_at = 0)', ws_task_live_sql_for('ws_tasks', true), 'the table as alias');
	pg_assert_same('(tx.deleted_at = 0)', ws_task_live_sql_for("t'x", true), 'an alias keeps word characters only');
	pg_assert_same('1 = 1', ws_task_live_sql_for('t', false), 'before the step every task is live');
}

function test_workspace_task_bin_delete_allowed()
{
	$channel_task = array('id' => 5, 'creator_id' => 7, 'channel_id' => 3);
	$personal_task = array('id' => 6, 'creator_id' => 7, 'channel_id' => 0);

	pg_assert_true(ws_task_delete_allowed(7, $channel_task, false), 'the maker');
	pg_assert_true(ws_task_delete_allowed(8, $channel_task, true), 'who manages the channel');
	pg_assert_false(ws_task_delete_allowed(8, $channel_task, false), 'another member');
	pg_assert_true(ws_task_delete_allowed(7, $personal_task, false), 'a personal task\'s maker');
	pg_assert_false(ws_task_delete_allowed(8, $personal_task, true), 'a personal task is its maker\'s alone');
	pg_assert_false(ws_task_delete_allowed(0, $channel_task, true), 'nobody');
	pg_assert_false(ws_task_delete_allowed(7, null, true), 'no task');
}

function test_workspace_task_bin_expires_at()
{
	pg_assert_same(1000 + 30 * 86400, ws_task_bin_expires_at(1000, 30), 'thirty days');
	pg_assert_same(1000 + 86400, ws_task_bin_expires_at(1000, 0), 'at least a day');
}
