<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The register of what holds the number of a message or of an assistant's
 * request: every column of the schema and every file under data/. A
 * conversation deleted for good
 * (includes/workspace/assistant_conversation_delete.php) leaves nothing that
 * names a deleted line, so each stands here as emptied by the deletion or as
 * kept, with the reason. One that stands in neither list is red here, with
 * no other sign: a new table meets no conflict.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * The columns the deletion empties: row (the row goes) or number (the row
 * stays without it).
 *
 * @return string[] table.column => row | number
 */
function assistant_conversation_delete_register_emptied()
{
	return array(
		'design_proposals.message_id' => 'number',
		'ws_ack_requests.message_id' => 'row',
		'ws_acks.message_id' => 'row',
		'ws_agent_feedback.message_id' => 'row',
		'ws_agent_feedback.request_id' => 'row',
		'ws_ai_changes.decision_message_id' => 'number',
		'ws_ai_changes.message_id' => 'number',
		'ws_ai_drafts.message_id' => 'row',
		'ws_ai_drafts.request_id' => 'row',
		'ws_ai_requests.message_id' => 'number',
		'ws_ai_requests.reply_message_id' => 'number',
		'ws_approval_agents.request_id' => 'row',
		'ws_approvals.message_id' => 'row',
		'ws_approvals.result_message_id' => 'number',
		'ws_assist_jobs.message_id' => 'number',
		'ws_blocks.source_id' => 'row',
		'ws_canvas_consents.message_id' => 'row',
		'ws_canvas_parts.message_id' => 'row',
		'ws_canvas_tables.message_id' => 'row',
		'ws_channel_eras.first_message_id' => 'row',
		'ws_channel_eras.last_message_id' => 'row',
		'ws_channels.last_message_id' => 'number',
		'ws_channels.pinned_message_id' => 'number',
		'ws_checks.message_id' => 'row',
		'ws_file_edits.message_id' => 'row',
		'ws_highlights.message_id' => 'row',
		'ws_inbox.message_id' => 'row',
		'ws_link_previews.message_id' => 'row',
		'ws_mcp_calls.message_id' => 'number',
		'ws_message_forwards.message_id' => 'row',
		'ws_message_forwards.source_message_id' => 'number',
		'ws_message_hides.message_id' => 'row',
		'ws_message_quotes.message_id' => 'row',
		'ws_message_quotes.quoted_id' => 'row',
		'ws_messages.parent_id' => 'number',
		'ws_note_group_shares.message_id' => 'row',
		'ws_note_shares.message_id' => 'row',
		'ws_notes.source_message_id' => 'number',
		'ws_polls.message_id' => 'row',
		'ws_polls.result_message_id' => 'number',
		'ws_reactions.message_id' => 'row',
		'ws_refs.ref_id' => 'row',
		'ws_refs.source_id' => 'row',
		'ws_scheduled_actions.message_id' => 'number',
		'ws_scheduled_runs.message_id' => 'number',
		'ws_share_links.message_id' => 'row',
		'ws_tasks.checklist_message_id' => 'number',
		'ws_tasks.source_message_id' => 'number',
		'ws_voice.message_id' => 'row',
		'ws_wtable_row_bin.via_message_id' => 'number',
		'ws_wtable_rows.via_message_id' => 'number',
		'ws_wtables.card_message_id' => 'number',
	);
}

/**
 * The columns that keep what they hold.
 *
 * @return string[] table.column => why
 */
function assistant_conversation_delete_register_kept()
{
	return array(
		'cart_recovery_touch.source_id' => 'the campaign or flow a reminder came from',
		'chat_conversations.last_message_id' => 'the site chat\'s own messages',
		'contact_journey.ref_id' => 'the record a contact met, never a message',
		'design_proposals.request_id' => 'the request stays as a bare row of numbers, without a word of the talk',
		'site_push_queue.message_id' => 'a notification to browsers (site_push_message)',
		'users_messages_xref.message_id' => 'the panel\'s welcome messages (messages)',
		'ws_ai_changes.request_id' => 'the request stays as a bare row of numbers, without a word of the talk',
		'ws_assist_items.request_id' => 'the request stays as a bare row of numbers, without a word of the talk',
		'ws_channel_members.last_read_id' => 'how far a person has read, compared and never opened',
		'ws_checkins.message_id' => 'cannot arise in a talk: a channel\'s check-in',
		'ws_mail_conversations.message_id' => 'cannot arise in a talk: a mailbox\'s line',
		'ws_mail_conversations.source_id' => 'cannot arise in a talk: what an e-mail conversation came from',
		'ws_mail_items.message_id' => 'cannot arise in a talk: a mailbox\'s line',
		'ws_mcp_calls.request_id' => 'the request stays as a bare row of numbers, without a word of the talk',
		'ws_status_updates.message_id' => 'cannot arise in a talk: a channel\'s status update',
		'ws_thread_copies.channel_message_id' => 'cannot arise in a talk: it has no discussions',
		'ws_thread_copies.thread_message_id' => 'cannot arise in a talk: it has no discussions',
		'ws_threads.message_id' => 'cannot arise in a talk: it has no discussions',
	);
}

/**
 * The functions that name a file under data/ after a line, a request or a
 * talk, or that stand in data/assistant_talk/.
 *
 * @return string[] function => what the deletion does with the file
 */
function assistant_conversation_delete_register_files()
{
	return array(
		'ws_talk_work_path'          => 'emptied: request-<request>.json',
		'ws_talk_canvas_line_path'   => 'emptied: notes-<line>.json, canvas-<line>.json',
		'ws_conversation_delete_work' => 'the deletion itself',
		'ws_run_lock_file_take' => 'kept: a lock named after an assistant',
		'ws_run_slot_take' => 'kept: three numbered places that name nobody',
		'ws_talk_canvas_outline_write' => 'emptied: writes canvas-<line>.json and clears old ones',
		'ws_talk_canvas_picture_path' => 'emptied: canvas-<line>.jpg',
		'ws_talk_picture_copy_path' => 'emptied with its file: copy-<file>.json',
		'ws_talk_piece_doc_path' => 'emptied: piece-<piece>.json of a deleted request\'s piece',
		'ws_talk_pieces_job' => 'kept: walks the lists of pieces',
		'ws_talk_pieces_path' => 'emptied: the pieces of a deleted request leave pieces-<person>.json',
		'ws_talk_screen_asks_path' => 'emptied: the deleted lines leave asked-screen-<talk>.json',
		'ws_talk_screen_picture_path' => 'emptied: screen-<line>.jpg, look-<request>-<n>.jpg',
	);
}

/**
 * The columns that by their name or their comment can hold such a number.
 *
 * @param string $baseline   includes/install/baseline.sql
 * @param string $migrations the steps, joined
 * @return string[] table.column
 */
function assistant_conversation_delete_register_columns($baseline, $migrations)
{
	$columns = array();
	$tables = array();
	preg_match_all('/CREATE TABLE (?:IF NOT EXISTS )?`?(\w+)`?\s*\((.*?)\n\s*\)/s', $baseline . "\n" . $migrations, $tables, PREG_SET_ORDER);

	foreach ($tables as $table) {
		preg_match_all('/^\s*`?(\w+)`?\s+([a-z]+\b[^\n]*)/mi', $table[2], $found, PREG_SET_ORDER);

		foreach ($found as $column) {
			$columns[] = array($table[1], $column[1], $column[2]);
		}
	}

	preg_match_all('/install_add_column\(\s*[\'"](\w+)[\'"],\s*[\'"](\w+)[\'"],\s*("[^"]*"|\'[^\']*\')/', $migrations, $found, PREG_SET_ORDER);

	foreach ($found as $column) {
		$columns[] = array($column[1], $column[2], trim($column[3], '"\''));
	}

	$out = array();

	foreach ($columns as $column) {
		list($table, $name, $type) = $column;
		$called = preg_match('/(?:^|_)(?:message|msg|request|quoted|reply|answer|question)(?:_\w+)?_ids?$/', $name)
			|| in_array($name, array('source_id', 'ref_id', 'last_read_id'), true) || (($name === 'parent_id') && ($table === 'ws_messages'));
		$said = preg_match('/COMMENT\s+\'[^\']*\b(?:message|request|line)(?:\'s)?\s+(?:id|number)\b/i', $type);

		// A web request's or a mail's own number is a text.
		if ($said || ($called && (preg_match('/^(?:big|medium|small|tiny)?int\b/i', $type) || (substr($name, -4) === '_ids')))) {
			$out[$table . '.' . $name] = true;
		}
	}

	ksort($out);

	return array_keys($out);
}

/** The functions of the software that name such a file. */
function assistant_conversation_delete_register_file_functions()
{
	$found = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes', FilesystemIterator::SKIP_DOTS)) as $file) {
		$source = (substr($file->getFilename(), -4) === '.php') ? (string) file_get_contents($file->getPathname()) : '';

		if (strpos($source, "'/data/") === false) {
			continue;
		}

		foreach (preg_split('/^(?=function \w+\()/m', $source) as $part) {
			if (preg_match('/^function (\w+)\(/', $part, $name)
				&& preg_match('/\'\/data\/(?:assistant_talk\b|[^;]{0,160}\$(?:message|line|request|talk|asked)(?:_id)?\b)/', $part)) {
				$found[$name[1]] = true;
			}
		}
	}

	ksort($found);

	return array_keys($found);
}

function test_assistant_conversation_delete_register_names_every_column()
{
	$migrations = implode("\n", array_map('file_get_contents', glob(PG_FUNCTIONS_DIR . '/includes/migrations/*.php')));
	$columns = assistant_conversation_delete_register_columns((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql'), $migrations);
	$emptied = assistant_conversation_delete_register_emptied();
	$kept = assistant_conversation_delete_register_kept();

	pg_assert_true(count($columns) > 60, 'the schema is read');
	pg_assert_same(array(), array_values(array_diff($columns, array_keys($emptied + $kept))),
		'holds the number of a message or of an assistant\'s request: empty it in ws_conversation_delete_lines() (includes/workspace/assistant_conversation_delete.php) and name it in assistant_conversation_delete_register_emptied() of this test, or name it in assistant_conversation_delete_register_kept() with the reason');
	pg_assert_same(array(), array_values(array_diff(array_keys($emptied + $kept), $columns)), 'named here and no longer in the schema: take it off its list');
	pg_assert_same(array(), array_keys(array_intersect_key($emptied, $kept)), 'one list alone');
}

function test_assistant_conversation_delete_register_is_what_the_deletion_does()
{
	$source = '';

	foreach (preg_split('/^(?=function \w+\()/m', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_conversation_delete.php')) as $part) {
		$source .= preg_match('/^function ws_conversation_delete_(?:run|lines|requests_emptied)\(/', $part) ? $part : '';
	}

	foreach (assistant_conversation_delete_register_emptied() as $column => $how) {
		list($table, $name) = explode('.', $column);

		if ($how === 'row') {
			$does = '/\'' . $table . '\'(?!\s*=>)|DELETE FROM ' . $table . '\b' . (($table === 'ws_inbox') ? '|ws_inbox_delete\(' : '') . '/';
		} elseif ($table === 'ws_ai_requests') {
			$does = '/\'' . $name . ' = (?:0\'|CASE )/';
		} else {
			$does = '/\'' . $table . '\'\s*=> array\([^)]*\'' . $name . '\'|UPDATE ' . $table . ' SET ' . $name . ' = /';
		}

		pg_assert_same(1, preg_match($does, $source), $column . (($how === 'row') ? ': the deletion takes its row' : ': the deletion takes the number out'));
	}
}

function test_assistant_conversation_delete_register_names_every_file()
{
	$listed = array_keys(assistant_conversation_delete_register_files());
	sort($listed);

	pg_assert_same(array(), array_values(array_diff(assistant_conversation_delete_register_file_functions(), $listed)),
		'names a file under data/ after a line, a request or a talk: delete it in ws_conversation_delete_work() (includes/workspace/assistant_conversation_delete.php) and name the function in assistant_conversation_delete_register_files() of this test, or name it there as kept with the reason');
	pg_assert_same(array(), array_values(array_diff($listed, assistant_conversation_delete_register_file_functions())), 'named here and no longer there: take it off the list');
}

// The reader sees a table that comes: by a new table, a new column, a comment.
function test_assistant_conversation_delete_register_sees_a_new_one()
{
	$steps = 'install_create_table(\'ws_new\', "CREATE TABLE ws_new (
		id INT UNSIGNED NOT NULL AUTO_INCREMENT,
		job_id INT UNSIGNED NOT NULL DEFAULT 0,
		message_id INT UNSIGNED NOT NULL DEFAULT 0,
		about INT NOT NULL DEFAULT 0 COMMENT \'the message id it is about\',
		read_message_ids TEXT NULL,
		request_id CHAR(32) NOT NULL DEFAULT \'\'
	) ENGINE=InnoDB"); install_add_column(\'ws_old\', \'reply_message_id\', "INT UNSIGNED NOT NULL DEFAULT 0");';

	pg_assert_same(array('ws_new.about', 'ws_new.message_id', 'ws_new.read_message_ids', 'ws_old.reply_message_id'), assistant_conversation_delete_register_columns('', $steps));
}
