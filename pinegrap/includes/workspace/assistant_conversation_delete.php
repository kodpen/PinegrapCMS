<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: a person deletes a conversation with an assistant for good, or
 * all of them. One function takes its parts, whichever assistant held them:
 * the lines and what hangs on them, the proposals not applied, the work files
 * of its requests under data/assistant_talk/, the files of the talk's own
 * folder that nothing else names, and the kept rows (ws_channel_eras).
 *
 * What stays: an applied change with its Site Log line, notes, tasks and
 * records made from it, a copy forwarded elsewhere, and of each request the
 * bare numbers the allowance and the use figures are summed from: who, which
 * assistant, when, how many tokens. Nothing that stays names a deleted line.
 * A thing in doubt stays: a part another conversation goes on from, a file
 * that is named anywhere or stands outside the talks' folders.
 *
 * It goes a few hundred lines at a time, each time whole, the kept row last:
 * cut short, the conversation is still in the list and is deleted again.
 *
 * Loaded by its callers, never with the module.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_continue.php');

/** Lines deleted at a time. */
define('WS_CONVERSATION_DELETE_LINES', 500);

/** How long after its request was stopped a run may still be at work, in seconds. */
define('WS_CONVERSATION_DELETE_RUN', 120);

/**
 * Every talk of this person's own, also with an assistant that is switched
 * off: a part held there goes with its conversation.
 *
 * @param array $viewer
 * @return array[] talk id => id, assistant, era_floor, era_continues, folder_id
 */
function ws_conversation_delete_talks($viewer)
{
    $me = (int) ($viewer['id'] ?? 0);

    return ($me > 0) ? array_column((array) db_items("SELECT id, assistant, era_floor, " . (ws_conversations_linked() ? 'era_continues' : '0 AS era_continues') . ", folder_id
        FROM ws_channels WHERE kind = 'assistant' AND created_by = '" . $me . "'"), null, 'id') : array();
}

/**
 * The parts that go with the conversation a key names: all of it, down to
 * the first part that another conversation goes on from as well. Empty for a
 * key that is not one this person reads in the list, and for one that was
 * continued since.
 *
 * @param array  $viewer ws_viewer()
 * @param string $key    ws_conversation_key()
 * @return array[] ws_conversation_part(), oldest first; the last of one of now is its newest line
 */
function ws_conversation_delete_parts($viewer, $key)
{
    if (!ws_conversation_parts($viewer, $key)) {
        return array();
    }

    $talks = ws_conversation_delete_talks($viewer);
    $chain = ws_conversation_chain($talks, $key);
    $own = array_filter(array_column($chain, 'era'));
    $shared = array();

    if ($own && ws_conversations_linked()) {
        $in = implode(',', array_map('intval', array_keys($talks)));

        foreach ((array) db_items("SELECT id, continues_id FROM ws_channel_eras WHERE continues_id IN (" . implode(',', $own) . ") AND channel_id IN (" . $in . ")") as $later) {
            if (!in_array((int) $later['id'], $own, true)) {
                $shared[(int) $later['continues_id']] = true;
            }
        }

        foreach ($talks as $id => $talk) {
            // The conversation of now of the chain itself names its own part.
            if (((int) $talk['era_continues'] > 0) && ((int) $id !== ws_conversation_key($key)['talk'])) {
                $shared[(int) $talk['era_continues']] = true;
            }
        }
    }

    $parts = array();

    foreach (array_reverse($chain) as $part) {
        if (($part['era'] > 0) && isset($shared[$part['era']])) {
            break;
        }

        array_unshift($parts, ws_conversation_delete_closed($part));
    }

    return $parts;
}

/**
 * All conversations of this person as one part a talk, from its first line
 * to its newest.
 *
 * @param array $viewer ws_viewer()
 * @return array[] as ws_conversation_delete_parts(), with all; empty where the person reads none
 */
function ws_conversation_delete_all_parts($viewer)
{
    $parts = array();

    foreach (ws_conversation_talks($viewer) ? ws_conversation_delete_talks($viewer) : array() as $id => $talk) {
        $parts[] = ws_conversation_delete_closed(array('first' => 1, 'all' => true) + ws_conversation_part(array($id => $talk), null, $id));
    }

    return $parts;
}

/**
 * A part with its last line named: a line written after the person said yes
 * is not in it.
 *
 * @param array $part
 * @return array
 */
function ws_conversation_delete_closed($part)
{
    if ($part['era'] === 0) {
        $part['last'] = (int) db_value("SELECT MAX(id) FROM ws_messages WHERE channel_id = '" . (int) $part['talk'] . "'");
    }

    return $part;
}

/**
 * The files these lines carry or an answer to them made, by their ids.
 *
 * @param int[] $lines
 * @param int[] $requests
 * @return int[]
 */
function ws_conversation_delete_file_ids($lines, $requests)
{
    if (!$lines) {
        return array();
    }

    $in = implode(',', array_map('intval', $lines));
    $ids = (array) db_values("SELECT file_id FROM ws_messages WHERE id IN (" . $in . ") AND file_id > 0");

    if (pg_schema_has('ws_canvas_parts')) {
        $ids = array_merge($ids, (array) db_values("SELECT file_id FROM ws_canvas_parts WHERE message_id IN (" . $in . ")"));
    }

    if (pg_schema_has('ws_file_edits')) {
        foreach ((array) db_items("SELECT original_file_id, edited_file_id FROM ws_file_edits WHERE message_id IN (" . $in . ")") as $edit) {
            $ids[] = $edit['original_file_id'];
            $ids[] = $edit['edited_file_id'];
        }
    }

    foreach ($requests as $request) {
        foreach (array('pictures', 'videos', 'designs') as $kind) {
            $ids = array_merge($ids, array_column((array) (ws_talk_work_file((int) $request)[$kind] ?? array()), 'file_id'));
        }
    }

    return array_values(array_unique(array_filter(array_map('intval', $ids))));
}

/**
 * Those of these files that go: in the folder of one of the talks, named by
 * no row outside the lines that go, tagged nowhere, and written in no text a
 * page, a product, a note, a task or a message elsewhere shows.
 *
 * @param int[]   $ids
 * @param array[] $parts ws_conversation_delete_parts()
 * @return array[] file id => id, name
 */
function ws_conversation_delete_files_free($ids, $parts)
{
    $folders = array_filter(array_map('intval', array_column((array) db_items("SELECT folder_id FROM ws_channels
        WHERE kind = 'assistant' AND id IN (" . (implode(',', array_map('intval', array_column($parts, 'talk'))) ?: '0') . ")"), 'folder_id')));

    if (!$ids || !$folders) {
        return array();
    }

    $files = array_column((array) db_items("SELECT id, name FROM files WHERE id IN (" . implode(',', array_map('intval', $ids)) . ") AND folder IN (" . implode(',', $folders) . ")"), null, 'id');

    if (!$files) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_files.php');

    $lines = "SELECT id FROM (SELECT id FROM ws_messages WHERE " . ws_conversation_spans_sql($parts) . ") gone";
    $named = pg_record_files_named(array_keys($files), '', array(
        'ws_messages'     => ws_conversation_spans_sql($parts),
        'ws_canvas_parts' => 'message_id IN (' . $lines . ')',
        'ws_file_edits'   => 'message_id IN (' . $lines . ')',
        'ws_voice'        => 'message_id IN (' . $lines . ')',
    ));

    if (pg_schema_has('order_item_proofs', 'file_id')) {
        $named = array_merge($named, (array) db_values("SELECT file_id FROM order_item_proofs WHERE file_id IN (" . implode(',', array_keys($files)) . ")"));
    }

    $named = array_merge($named, (array) db_values("SELECT ref_id FROM ws_refs WHERE ref_type = 'file' AND ref_id IN (" . implode(',', array_keys($files)) . ")
        AND NOT (source_type = 'message' AND source_id IN (" . $lines . "))"));

    return ws_conversation_delete_files_unwritten(array_diff_key($files, array_flip(array_map('intval', $named))), ws_conversation_spans_sql($parts));
}

/**
 * Those of these files whose name no text holds. Each table is asked once
 * for all names; only one that holds some is asked for each.
 *
 * @param array[] $files file id => id, name
 * @param string  $gone  the rows of ws_messages that go, SQL
 * @return array[] as $files
 */
function ws_conversation_delete_files_unwritten($files, $gone)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/explorer/handle_file_usage.php');

    $texts = pg_explorer_file_usage_text_columns() + array('ws_notes' => array('body'), 'ws_tasks' => array('description'), 'ws_wtable_rows' => array('cells'), 'ws_messages' => array('body'));

    foreach ($files ? $texts : array() as $table => $columns) {
        $columns = array_filter($columns, function ($column) use ($table) { return pg_schema_has($table, $column); });
        $holds = function ($files) use ($table, $columns, $gone) {
            $likes = array();

            foreach ($files as $file) {
                foreach (pg_explorer_file_usage_name_forms($file['name']) as $form) {
                    $likes[] = '%' . escape_like($form) . '%';
                }
            }

            return (bool) db_value("SELECT 1 FROM " . $table . " WHERE (" . pg_explorer_file_usage_like_where($columns, $likes) . ")" . (($table === 'ws_messages') ? " AND NOT " . $gone : '') . " LIMIT 1");
        };

        if ($files && $columns && $holds($files)) {
            $files = array_filter($files, function ($file) use ($holds) { return !$holds(array($file)); });
        }
    }

    return $files;
}

/**
 * What the question before says: how much goes, how much stays.
 *
 * @param array[] $parts ws_conversation_delete_parts()
 * @return array lines, files, files_kept, proposals, applied, undo (still open), sent (the services that read it)
 */
function ws_conversation_delete_facts($parts)
{
    $spans = ws_conversation_spans_sql($parts);
    $lines = array_map('intval', (array) db_values("SELECT id FROM ws_messages WHERE " . $spans . " AND deleted_at = 0 AND sender_kind <> 'system'"));
    $files = array();
    $changes = array();
    $proposals = 0;
    $designs = 0;
    $sent = array();

    foreach (array_chunk($lines, WS_CONVERSATION_DELETE_LINES) as $chunk) {
        $requests = ws_conversation_delete_requests($chunk);
        $files = array_merge($files, ws_conversation_delete_file_ids($chunk, $requests));
        $sent = array_merge($sent, $requests ? (array) db_values("SELECT DISTINCT agent FROM ws_ai_requests WHERE id IN (" . implode(',', $requests) . ") AND (status = 'answered' OR sent_at > 0 OR claimed_at > 0)") : array());
        $changes = array_merge($changes, (array) db_items("SELECT * FROM ws_ai_changes WHERE message_id IN (" . implode(',', $chunk) . ")"));
        $proposals += (int) db_value("SELECT COUNT(*) FROM ws_ai_drafts WHERE status = 'pending' AND message_id IN (" . implode(',', $chunk) . ")");

        if (pg_schema_has('design_proposals')) {
            $of = "agent <> 'editor' AND message_id IN (" . implode(',', $chunk) . ")";
            $proposals += (int) db_value("SELECT COUNT(*) FROM design_proposals WHERE status = 'pending' AND " . $of);
            $designs += (int) db_value("SELECT COUNT(*) FROM design_proposals WHERE status = 'applied' AND " . $of);
        }
    }

    // A file deleted for good since neither goes nor is kept.
    $files = $files ? array_map('intval', (array) db_values("SELECT id FROM files WHERE id IN (" . implode(',', array_unique($files)) . ")")) : array();
    $free = ws_conversation_delete_files_free($files, $parts);

    // The kinds of change say which can go back.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
    $types = $changes ? ws_change_types() : array();
    $applied = array_filter($changes, function ($change) { return (string) $change['status'] === 'applied'; });

    return array(
        'lines'      => count($lines),
        'files'      => count($free),
        'files_kept' => count($files) - count($free),
        'proposals'  => count(array_filter($changes, function ($change) { return (string) $change['status'] === 'pending'; })) + $proposals,
        'applied'    => count($applied) + $designs,
        'undo'       => count(array_filter($applied, function ($change) use ($types) { return ws_agent_undo_open($change, time(), $types) && (ws_agent_undo_reverse($change, $types) !== null); })),
        'sent'       => array_values(array_unique(array_map('ws_talk_sent_to', array_unique($sent)))),
    );
}

/**
 * The question before a deletion, every sentence of it.
 *
 * @param array $facts ws_conversation_delete_facts()
 * @param int   $all   how many conversations go, 0 for the one that is asked about
 * @return array question, line, go
 */
function ws_conversation_delete_ask($facts, $all = 0)
{
    $count = function ($string, $n) {
        return lang(array('string' => $string, 'vars' => (int) $n, 'suffix' => ((int) $n === 1) ? '' : 's'));
    };
    $gone = array_filter(array(
        $count('{var:1} line{suffix:1}', $facts['lines']),
        ($facts['files'] > 0) ? $count('{var:1} file{suffix:1}', $facts['files']) : '',
        ($facts['proposals'] > 0) ? $count('{var:1} proposal{suffix:1} not applied', $facts['proposals']) : '',
    ), 'strlen');
    $kept = array_filter(array(
        ($facts['files_kept'] > 0) ? $count('{var:1} file{suffix:1} used elsewhere', $facts['files_kept']) : '',
        ($facts['applied'] > 0) ? $count('{var:1} applied change{suffix:1}', $facts['applied']) : '',
        lang('the Site Log, and notes, tasks and records made from it'),
    ), 'strlen');
    $lines = array(
        lang(array('string' => 'Deleted for good: {var:1}.', 'vars' => implode(', ', $gone))),
        lang(array('string' => 'Kept: {var:1}.', 'vars' => implode(', ', $kept))),
    );

    // No other screen offers the undo of an applied change than its card,
    // which goes; only those still open are counted.
    if ($facts['undo'] > 0) {
        $lines[] = $count('{var:1} applied change{suffix:1} can no longer be undone.', $facts['undo']);
    }

    // A copy at a provider is not this site's to delete.
    if ($facts['sent']) {
        $lines[] = lang(array('string' => 'What was sent to {var:1} is not deleted there.', 'vars' => implode(', ', $facts['sent'])));
    }

    return array(
        'question' => ($all > 0) ? lang('Delete all conversations?') : lang('Delete this conversation?'),
        'line'     => implode(' ', $lines),
        'go'       => ($all > 0) ? $count('Delete {var:1} conversation{suffix:1}', $all) : lang('Delete for good'),
    );
}

/**
 * The requests these lines asked or that they answer.
 *
 * @param int[] $lines
 * @return int[]
 */
function ws_conversation_delete_requests($lines)
{
    if (!$lines) {
        return array();
    }

    $in = implode(',', array_map('intval', $lines));

    // Two reads: each has an index of its own.
    return array_values(array_unique(array_map('intval', array_merge(
        (array) db_values("SELECT id FROM ws_ai_requests WHERE message_id IN (" . $in . ")"),
        (array) db_values("SELECT id FROM ws_ai_requests WHERE reply_message_id IN (" . $in . ")")
    ))));
}

/**
 * Stops what still works on these parts, and says whether something may
 * write into them yet: a run that has not seen its stop, or proposals being
 * applied.
 *
 * @param array   $viewer
 * @param array[] $parts
 * @return string why the deletion waits, '' when it may go on
 */
function ws_conversation_delete_stop($viewer, $parts)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/run_lock.php');

    $reason = lang(array('string' => 'Stopped by {var:1}.', 'vars' => ws_person_name((int) $viewer['id'])));
    $agents = array();

    foreach ($parts as $part) {
        $of = "channel_id = '" . (int) $part['talk'] . "' AND message_id >= '" . (int) $part['first'] . "' AND message_id <= '" . (int) $part['last'] . "'";

        foreach ((array) db_values("SELECT id FROM ws_ai_requests WHERE " . $of . " AND status IN ('queued', 'sent', 'running')") as $id) {
            ws_agent_request_cancel((int) $id, $reason);
        }

        $agents = array_merge($agents, (array) db_values("SELECT DISTINCT agent FROM ws_ai_requests WHERE " . $of . " AND status = 'cancelled' AND claimed_at > 0
            AND answered_at > '" . (time() - WS_CONVERSATION_DELETE_RUN) . "'"));

        if ((int) db_value("SELECT COUNT(*) FROM ws_ai_changes WHERE " . $of . " AND status = 'applying'") > 0) {
            return lang('Changes of this conversation are being applied. Try again in a moment.');
        }
    }

    // Claude works elsewhere: what it sends for a stopped request is refused.
    foreach (array_diff(array_unique($agents), array('claude')) as $agent) {
        if (!ws_run_lock_take($agent)) {
            return lang('The assistant is still working. It was asked to stop; try again in a moment.');
        }

        ws_run_lock_leave($agent);
    }

    return '';
}

/**
 * Deletes these parts for good. The caller asked the person first.
 *
 * @param array   $viewer
 * @param array[] $parts ws_conversation_delete_parts() or ws_conversation_delete_all_parts()
 * @return string[] the assistants whose conversation of now begins anew
 */
function ws_conversation_delete_run($viewer, $parts)
{
    $began = array();

    pg_ignore_user_abort(true);

    // The newest part first: cut short, what is left is still a conversation.
    foreach (array_reverse($parts) as $part) {
        $of = ws_conversation_spans_sql(array($part));

        while ($lines = array_map('intval', (array) db_values("SELECT id FROM ws_messages WHERE " . $of . " ORDER BY id DESC LIMIT " . WS_CONVERSATION_DELETE_LINES))) {
            ws_conversation_delete_lines($viewer, $part, $lines, $parts);
        }

        if (!empty($part['all'])) {
            db("DELETE FROM ws_channel_eras WHERE channel_id = '" . (int) $part['talk'] . "'");
        } elseif ($part['era'] > 0) {
            db("DELETE FROM ws_channel_eras WHERE id = '" . (int) $part['era'] . "' AND channel_id = '" . (int) $part['talk'] . "'");
        }

        if ($part['era'] === 0) {
            // A line written since the yes stays, as the conversation of now.
            if ((int) db_value("SELECT MAX(id) FROM ws_messages WHERE channel_id = '" . (int) $part['talk'] . "'") > (int) $part['last']) {
                db("UPDATE ws_channels SET era_continues = 0 WHERE id = '" . (int) $part['talk'] . "'");
            } else {
                ws_talk_begin((int) $part['talk'], 0);
            }

            $began[] = $part['assistant'];
        }

        db("UPDATE ws_channels SET last_message_id = (SELECT COALESCE(MAX(id), 0) FROM ws_messages WHERE channel_id = '" . (int) $part['talk'] . "') WHERE id = '" . (int) $part['talk'] . "'");
    }

    return $began;
}

/**
 * Deletes a talk itself with all its conversations, for an account that goes
 * or is gone. Nothing holds it up: what still works is stopped, and an answer
 * that comes after finds its request closed.
 *
 * @param array $talk id, created_by
 * @return void
 */
function ws_conversation_delete_talk($talk)
{
    $id = (int) $talk['id'];
    $viewer = array('id' => (int) $talk['created_by']);
    $part = array('talk' => $id, 'era' => 0, 'first' => 1, 'last' => 4294967295);

    pg_ignore_user_abort(true);

    foreach ((array) db_values("SELECT id FROM ws_ai_requests WHERE channel_id = '" . $id . "' AND status IN ('queued', 'sent', 'running')") as $request) {
        ws_agent_request_cancel((int) $request, lang('The conversation was deleted.'));
    }

    while ($lines = array_map('intval', (array) db_values("SELECT id FROM ws_messages WHERE channel_id = '" . $id . "' ORDER BY id DESC LIMIT " . WS_CONVERSATION_DELETE_LINES))) {
        ws_conversation_delete_lines($viewer, $part, $lines, array($part));
    }

    ws_inbox_delete("channel_id = '" . $id . "'");

    $folder_id = (int) db_value("SELECT folder_id FROM ws_channels WHERE id = '" . $id . "' AND kind = 'assistant'");

    db("START TRANSACTION");

    // Nobody's right on its folder outlives the talk.
    if (($folder_id > 0) && !db_value("SELECT 1 FROM ws_channels WHERE folder_id = '" . $folder_id . "' AND id <> '" . $id . "' LIMIT 1")) {
        ws_folder_left_behind($folder_id);
    }

    foreach (array('ws_channel_eras', 'ws_channel_members', 'ws_channel_agents') as $table) {
        ws_conversation_delete_from($table, "channel_id = '" . $id . "'");
    }

    db("DELETE FROM ws_channels WHERE id = '" . $id . "' AND kind = 'assistant'");
    db("COMMIT");
    ws_channel_membership_forget();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_screen_question.php');

    if (is_file(ws_talk_screen_asks_path($id))) {
        @unlink(ws_talk_screen_asks_path($id));
    }
}

/**
 * Deletes some lines of a part with everything that hangs on them.
 *
 * @param array $viewer
 * @param array $part
 * @param int[] $lines
 * @param array[] $parts everything that goes in this deletion
 * @return void
 */
function ws_conversation_delete_lines($viewer, $part, $lines, $parts)
{
    $in = implode(',', $lines);
    $requests = ws_conversation_delete_requests($lines);
    $asked = implode(',', $requests);
    // A row of no request holds request_id 0, whoever it belongs to: with no
    // request here nothing is looked for by that column.
    $of_these = "(message_id IN (" . $in . ")" . ($requests ? " OR request_id IN (" . $asked . ")" : '') . ")";
    $files = ws_conversation_delete_files_free(ws_conversation_delete_file_ids($lines, $requests), $parts);

    // A checklist a task carries moves into the task before its text goes.
    foreach ((array) db_items("SELECT m.* FROM ws_messages m INNER JOIN ws_tasks t ON t.checklist_message_id = m.id WHERE m.id IN (" . $in . ")") as $message) {
        ws_checklist_tasks_detach($message);
    }

    // A person's request count leaves out the ones an agent's own question
    // woke, by its question: those two rows stay together, without a word.
    $questions = ws_agent_question_ready() ? (implode(',', array_map('intval', (array) db_values("SELECT DISTINCT p.message_id FROM ws_polls p
        INNER JOIN ws_ai_requests r ON r.message_id = p.message_id WHERE p.agent_question = 1 AND p.message_id IN (" . $in . ")"))) ?: '0') : '0';

    db("START TRANSACTION");

    foreach (array('ws_poll_votes', 'ws_poll_options') as $table) {
        ws_conversation_delete_from($table, "poll_id IN (SELECT id FROM ws_polls WHERE message_id IN (" . $in . "))");
    }

    foreach (array('ws_approval_people', 'ws_approval_agents') as $table) {
        ws_conversation_delete_from($table, "approval_id IN (SELECT id FROM ws_approvals WHERE message_id IN (" . $in . "))");
    }

    ws_conversation_delete_from('ws_polls', "message_id IN (" . $in . ") AND message_id NOT IN (" . $questions . ")");

    foreach (array('ws_reactions', 'ws_checks', 'ws_message_hides', 'ws_message_quotes', 'ws_message_forwards', 'ws_file_edits', 'ws_canvas_tables', 'ws_canvas_parts',
        'ws_canvas_consents', 'ws_highlights', 'ws_link_previews', 'ws_approvals', 'ws_acks', 'ws_ack_requests', 'ws_agent_feedback', 'ws_ai_drafts',
        'ws_note_shares', 'ws_note_group_shares', 'ws_share_links', 'ws_voice') as $table) {
        ws_conversation_delete_from($table, "message_id IN (" . $in . ")");
    }

    ws_conversation_delete_from('ws_message_quotes', "quoted_id IN (" . $in . ")");
    ws_conversation_delete_from('ws_refs', "source_type = 'message' AND source_id IN (" . $in . ")");
    // A text elsewhere that points at one (<#message:N>) keeps its words.
    ws_conversation_delete_from('ws_refs', "ref_type = 'message' AND ref_id IN (" . $in . ")");
    ws_conversation_delete_from('ws_blocks', "source_kind = 'message' AND source_id IN (" . $in . ")");
    ws_inbox_delete("message_id IN (" . $in . ") AND kind <> 'mail_held'");

    // Proposals: what was applied stays as the record of it.
    ws_conversation_delete_from('ws_ai_changes', $of_these . " AND status NOT IN ('applied', 'undone', 'applying')");
    ws_conversation_delete_from('design_proposals', $of_these . " AND agent <> 'editor' AND status NOT IN ('applied', 'reverted')");

    // A tool run with its form has no request, only the line its answer
    // stands on: read before that number is taken away below.
    if (pg_schema_has('ws_mcp_calls', 'arguments')) {
        db("UPDATE ws_mcp_calls SET arguments = '' WHERE " . $of_these);
    }

    // What stays elsewhere names no line that is gone.
    foreach (array(
        'design_proposals'     => array('message_id'), 'ws_ai_changes' => array('message_id', 'decision_message_id'), 'ws_mcp_calls' => array('message_id'),
        'ws_assist_jobs'       => array('message_id'), 'ws_scheduled_actions' => array('message_id'), 'ws_scheduled_runs' => array('message_id'),
        'ws_tasks'             => array('source_message_id', 'checklist_message_id'), 'ws_notes' => array('source_message_id'),
        'ws_message_forwards'  => array('source_message_id'), 'ws_wtables' => array('card_message_id'), 'ws_wtable_rows' => array('via_message_id'),
        'ws_wtable_row_bin'    => array('via_message_id'), 'ws_messages' => array('parent_id'), 'ws_channels' => array('pinned_message_id'),
        'ws_polls'             => array('result_message_id'), 'ws_approvals' => array('result_message_id'),
    ) as $table => $columns) {
        foreach ($columns as $column) {
            if (pg_schema_has($table, $column)) {
                db("UPDATE " . $table . " SET " . $column . " = 0 WHERE " . $column . " IN (" . $in . ")");
            }
        }
    }

    if ($requests) {
        ws_conversation_delete_requests_emptied($asked, $questions);
    }

    db("DELETE FROM ws_messages WHERE id IN (" . $in . ") AND channel_id = '" . (int) $part['talk'] . "'");
    db("COMMIT");

    ws_conversation_delete_work($viewer, (int) $part['talk'], $lines, $requests);

    if ($files) {
        pg_picture_load();

        foreach ($files as $file) {
            pg_file_versions_delete_file((int) $file['id']);

            // Where its public copy is remembered; the copy itself stays.
            if (is_file(ws_talk_picture_copy_path((int) $file['id']))) {
                @unlink(ws_talk_picture_copy_path((int) $file['id']));
            }
        }

        pg_record_files_delete($files);
    }
}

/**
 * Deletes rows of a table that this site's database has.
 *
 * @param string $table
 * @param string $where built from integers
 * @return void
 */
function ws_conversation_delete_from($table, $where)
{
    if (pg_schema_has($table)) {
        db("DELETE FROM " . $table . " WHERE " . $where);
    }
}

/**
 * Leaves of these requests the numbers the allowance and the use figures are
 * summed from. mcp_task_note stays where it says that a person asked, which
 * those figures read.
 *
 * @param string $ids       ids joined by commas
 * @param string $questions the lines whose request keeps its line number
 * @return void
 */
function ws_conversation_delete_requests_emptied($ids, $questions)
{
    $sets = array('ai_state = NULL', 'reply_message_id = 0', 'page_id = 0', 'message_id = CASE WHEN message_id IN (' . $questions . ') THEN message_id ELSE 0 END');

    foreach (array('note_text', 'note_reply', 'error', 'session_url', 'mcp_task', 'mcp_conversation', 'node_id', 'design_base') as $column) {
        if (pg_schema_has('ws_ai_requests', $column)) {
            $sets[] = $column . " = ''";
        }
    }

    if (pg_schema_has('ws_ai_requests', 'mcp_task_note')) {
        $sets[] = "mcp_task_note = CASE WHEN mcp_task_note = 'person' THEN 'person' ELSE '' END";
    }

    db("UPDATE ws_ai_requests SET " . implode(', ', $sets) . " WHERE id IN (" . $ids . ")");
}

/**
 * The files the talk kept beside its lines (data/assistant_talk/): each
 * request's work list and looks, each line's canvas, notes and screen, and
 * the pieces still to be drawn for them; the talk's own list of the lines
 * the question about the screen was asked on loses these.
 *
 * @param array $viewer
 * @param int   $talk_id
 * @param int[] $lines
 * @param int[] $requests
 * @return void
 */
function ws_conversation_delete_work($viewer, $talk_id, $lines, $requests)
{
    $folder = PG_FUNCTIONS_DIR . '/data/assistant_talk/';
    $paths = array();

    foreach ($lines as $id) {
        array_push($paths, $folder . 'canvas-' . $id . '.json', $folder . 'canvas-' . $id . '.jpg', $folder . 'notes-' . $id . '.json', $folder . 'screen-' . $id . '.jpg');
    }

    foreach ($requests as $id) {
        $paths[] = $folder . 'request-' . $id . '.json';
        $paths = array_merge($paths, glob($folder . 'look-' . $id . '-*.jpg') ?: array());
    }

    foreach (array_filter($paths, 'is_file') as $path) {
        @unlink($path);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_screen_question.php');

    if (array_intersect_key(ws_talk_screen_asks($talk_id), array_flip($lines))) {
        ws_talk_screen_asks_change($talk_id, function ($asks) use ($lines) { return array_diff_key($asks, array_flip($lines)); });
    }

    foreach ($requests ? ws_talk_pieces_read((int) $viewer['id']) : array() as $piece) {
        if (in_array((int) ($piece['request'] ?? 0), $requests, true)) {
            @unlink(ws_talk_piece_doc_path($piece['id']));
            ws_talk_piece_change((int) $viewer['id'], (string) $piece['id'], function () { return null; });
        }
    }
}

/**
 * assistant_conversation_delete: the question first, then the deletion. key
 * "now" with assistant is that assistant's conversation of now, all every
 * conversation.
 *
 * @param array $viewer  ws_viewer()
 * @param array $request key, assistant, all, yes (the person said yes), begins (ws_conversation_moved())
 * @return array a respond() answer: ask (ws_conversation_delete_ask()), or
 *               text and began (ws_conversation_delete_run())
 */
function ws_conversation_delete($viewer, $request)
{
    $key = is_string($request['key'] ?? null) ? $request['key'] : '';
    $all = !empty($request['all']);

    if (!$all && ($key === 'now')) {
        $talk = is_string($request['assistant'] ?? null) ? ws_talk_find($viewer, $request['assistant']) : null;
        $key = $talk ? 'now-' . (int) $talk['id'] : '';
    }

    $parts = $all ? ws_conversation_delete_all_parts($viewer) : ws_conversation_delete_parts($viewer, $key);

    if (!$parts) {
        return ws_conversation_missing();
    }

    $moved = $all ? null : ws_conversation_moved($parts, $request);

    if ($moved) {
        return $moved;
    }

    // A kept row whose lines went before is deleted all the same.
    if ($all) {
        $count = ws_conversation_delete_count($viewer);
    } else {
        $count = array_filter(array_column($parts, 'era')) ? 1 : (int) db_value("SELECT COUNT(*) FROM ws_messages WHERE " . ws_conversation_spans_sql($parts) . " AND sender_kind <> 'system'");
    }

    if ($count === 0) {
        return array('status' => 'error', 'message' => lang('There is no line to delete here.'));
    }

    if (empty($request['yes'])) {
        return array('status' => 'success', 'data' => array('ask' => ws_conversation_delete_ask(ws_conversation_delete_facts($parts), $all ? $count : 0)));
    }

    $waits = ws_conversation_delete_stop($viewer, $parts);

    if ($waits !== '') {
        return array('status' => 'error', 'message' => $waits);
    }

    $began = ws_conversation_delete_run($viewer, $parts);
    log_activity(lang('conversations with an assistant were deleted by their person'), (string) ($_SESSION['sessionusername'] ?? ''));

    return array('status' => 'success', 'data' => array(
        'began' => $began,
        'text'  => $all ? lang('All conversations deleted') : lang('Conversation deleted'),
    ));
}

/**
 * How many conversations this person has, those of now with a line included.
 *
 * @param array $viewer
 * @return int
 */
function ws_conversation_delete_count($viewer)
{
    $talks = ws_conversation_delete_talks($viewer);
    $rows = array_column((array) db_items("SELECT " . ws_conversation_columns_sql() . " FROM ws_channel_eras e WHERE e.channel_id IN (" . (implode(',', array_map('intval', array_keys($talks))) ?: '0') . ")"), null, 'id');
    $continued = array_filter(array_merge(array_column($rows, 'continues_id'), array_column($talks, 'era_continues')));

    return count(array_diff(array_map('intval', array_keys($rows)), array_map('intval', $continued))) + count(ws_conversations_now($talks, $rows));
}
