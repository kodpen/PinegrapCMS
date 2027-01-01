<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the sentences of a list of inbox lines need beside the
 * records they name, read together: the conversation of a mail, the last a
 * guest wrote, a call and who joined it, the newest note of a task, the run
 * of an assistant, a stopped timer. ws_inbox_words_ahead() (rows_ahead.php)
 * loads this file when lines are drawn, never when they are only asked for.
 *
 * Each reader of one line (ws_inbox_describe() and the describers it calls)
 * asks ws_row_ahead() first and reads by itself when nothing was read ahead.
 * Nothing here decides who may see a line: ws_inbox_row_visible() does, and a
 * line it refuses is never drawn from what was read. An answer that hangs on
 * the person or the moment of a line is kept under the line's own number, so
 * no other line can be given it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Reads that stop at the first rows they meet, joined into one query.
define('WS_BELL_WORDS_PARTS', 50);

/**
 * Reads what the sentences of these lines need, one read a kind that occurs.
 * The messages, tasks, notes and plans the lines name are read already.
 *
 * @param callable $of the rows of some kinds
 * @return int[] the channels the words point at
 */
function ws_bell_words_ahead($of)
{
    ws_bell_words_mail($of);
    ws_bell_words_guests($of(array('guest_message')));
    ws_bell_words_calls($of(array('call')));
    ws_bell_words_messages($of);
    ws_bell_words_notes($of);
    ws_bell_words_task_work($of);
    ws_bell_words_approvals($of);
    ws_bell_words_runs($of(array('flow_finished')));

    $decide = ws_rows_ahead_ids(array_column($of(array('assist_decide')), 'message_id'));

    if ($decide && function_exists('ws_assist_ready') && ws_assist_ready()) {
        ws_rows_ahead_read('assist_card_job', "SELECT * FROM ws_assist_jobs", 'message_id', $decide, '', 'message_id');
    }

    $away = $of(array('stand_in_named', 'stand_in_moved'));

    if ($away && function_exists('ws_mail_away_ready') && ws_mail_away_ready()) {
        ws_rows_ahead_read('mail_away', "SELECT user_id, mail_away FROM ws_profiles", 'user_id', array_column($away, 'actor_id'), '', 'user_id');
    }

    $plans = ws_rows_ahead_ids(array_column($of(array('plan_reminder')), 'plan_id'));

    if ($plans && function_exists('ws_personal_plan_skips_ahead')) {
        ws_personal_plan_skips_ahead($plans);
    }

    return ws_bell_words_handed($of);
}

/**
 * The rows of many small queries, WS_BELL_WORDS_PARTS of them at a time.
 *
 * @param string[] $parts SELECTs of the same columns
 * @return array[]
 */
function ws_bell_words_union($parts)
{
    $rows = array();

    foreach (array_chunk($parts, WS_BELL_WORDS_PARTS) as $some) {
        $rows = array_merge($rows, (array) db_items('(' . implode(') UNION ALL (', $some) . ')'));
    }

    return $rows;
}

/**
 * The lines by the person they belong to.
 *
 * @param array[] $rows ws_inbox rows
 * @return array user id => rows
 */
function ws_bell_words_by_person($rows)
{
    $out = array();

    foreach ($rows as $row) {
        $out[(int) $row['user_id']][] = $row;
    }

    return $out;
}

/**
 * Keeps under each line's number what was found for the record it names.
 *
 * @param string  $kind
 * @param array[] $rows   ws_inbox rows
 * @param string  $column the line's column that names the record
 * @param array   $found  record id => what was found
 */
function ws_bell_words_keep_lines($kind, $rows, $column, $found)
{
    $lines = array();

    foreach ($rows as $row) {
        $lines[(int) $row['id']] = $found[(int) $row[$column]] ?? null;
    }

    ws_rows_ahead_keep($kind, array_keys($lines), $lines);
}

/**
 * The conversations of the lines about mail (mail_status.php, mail_remind.php,
 * mail_send.php, mail_later.php).
 *
 * @param callable $of
 */
function ws_bell_words_mail($of)
{
    if (!function_exists('ws_mail_ready') || !ws_mail_ready()) {
        return;
    }

    $ids = ws_rows_ahead_ids(array_column($of(array('mail_assigned', 'mail_customer', 'mail_unheld')), 'message_id'));

    if ($ids && function_exists('ws_mail_message_conversations')) {
        $conversations = ws_mail_message_conversations($ids);
        ws_rows_ahead_keep('mail_conversation', $ids, $conversations);

        // A conversation with no subject and a number: its last message's words.
        $phones = array();

        foreach ($conversations as $conversation) {
            if (((string) $conversation['subject'] === '') && ((string) ($conversation['customer_phone'] ?? '') !== '')) {
                $phones[] = (int) $conversation['id'];
            }
        }

        $phones = ws_rows_ahead_ids($phones);

        if ($phones) {
            $last = array_column((array) db_items("SELECT i.conversation_id, i.message_id FROM ws_mail_items i
                INNER JOIN (SELECT MAX(id) AS id FROM ws_mail_items
                    WHERE conversation_id IN (" . implode(',', $phones) . ") AND direction = 'in' GROUP BY conversation_id) AS newest ON newest.id = i.id"), 'message_id', 'conversation_id');
            ws_rows_ahead_keep('mail_phone_last', $phones, $last, 0);
            ws_rows_ahead_read('message', "SELECT * FROM ws_messages", 'id', $last);
        }
    }

    $unsent = ws_rows_ahead_ids(array_column($of(array('mail_unsent')), 'message_id'));
    $ids = ws_rows_ahead_ids(array_merge($ids, $unsent));

    if ($ids && function_exists('ws_mail_message_rooms')) {
        ws_rows_ahead_keep('mail_rooms', $ids, ws_mail_message_rooms($ids), array());
    }

    if ($unsent && function_exists('ws_mail_unsent_mails')) {
        ws_rows_ahead_keep('mail_unsent', $unsent, ws_mail_unsent_mails($unsent), null);
    }

    // Read from the highest number down, so the lowest of a card stays: the
    // one the index gives a single read.
    ws_rows_ahead_read('mail_card', "SELECT * FROM ws_mail_conversations", 'message_id',
        array_column($of(array('mail_remind', 'mail_no_answer')), 'message_id'), " ORDER BY id DESC", 'message_id');

    $items = ws_rows_ahead_read('mail_held', "SELECT m.id, i.subject, i.box_id FROM ws_messages m INNER JOIN ws_mail_items i ON i.id = m.sender_id",
        'm.id', array_column($of(array('mail_held')), 'message_id'), " AND m.sender_kind = 'mail'");
    ws_rows_ahead_read('mail_box', "SELECT * FROM ws_mail_boxes", 'id', array_column($items, 'box_id'));
}

/**
 * The approvals the lines name, read already: every answer to them, the boxes
 * of flows that wait on the open ones, and who outside the team had answered
 * when a line was written (approvals.php).
 *
 * @param callable $of
 */
function ws_bell_words_approvals($of)
{
    $told = array();
    $open = array();
    $answered = array();

    foreach ($of(array('approval_requested', 'approval_reminder', 'approval_decided', 'approval_answered')) as $row) {
        $approval = ws_row_ahead('approval', $row['message_id']);

        if (!is_array($approval)) {
            continue;
        }

        if ((string) $row['kind'] === 'approval_answered') {
            $answered[(int) $row['id']] = "SELECT " . (int) $row['id'] . " AS line_id, g.name, g.decision FROM ws_approval_guests g
                WHERE g.approval_id = '" . (int) $approval['id'] . "' AND g.decision <> 'pending' AND g.decided_at <= '" . (int) $row['created_at'] . "'
                ORDER BY g.decided_at DESC, g.id DESC LIMIT 1";
            continue;
        }

        $told[(int) $approval['id']] = (int) $approval['closed_by'];

        if (((int) $approval['closed_at'] <= 0) && ((string) $row['kind'] !== 'approval_decided')) {
            $open[(int) $approval['id']] = (int) $approval['channel_id'];
        }
    }

    if ($answered && function_exists('ws_approval_guests_ready') && ws_approval_guests_ready()) {
        ws_rows_ahead_keep('approval_answered', array_keys($answered), array_column(ws_bell_words_union($answered), null, 'line_id'));
    }

    if ($told) {
        $answers = ws_approval_answer_rows(array_keys($told));
        ws_rows_ahead_keep('approval_answers', array_keys($told), $answers, array());
        ws_people(array_merge(array_values($told), $answers ? array_column(array_merge(...array_values($answers)), 'user_id') : array()));
    }

    if (!$open) {
        return;
    }

    ws_rows_ahead_keep('approval_waits', array_keys($open), ws_approval_waits(array_keys($open)), array());

    // Whether the request is in an earlier version of its conversation.
    $rooms = ws_rows_ahead_ids($open);

    if ($rooms && function_exists('ws_eras_ready') && ws_eras_ready()) {
        ws_rows_ahead_keep('channel_floor', $rooms,
            array_column((array) db_items("SELECT id, era_floor FROM ws_channels WHERE id IN (" . implode(',', $rooms) . ")"), 'era_floor', 'id'), 0);
    }
}

/**
 * What decides whether a run that failed may be tried again: the run, its
 * flow and the box that failed last (ws_bell_act()). Of what a run knows only
 * the two values the decision asks for are kept.
 *
 * @param array[] $rows ws_inbox rows of flow_finished
 */
function ws_bell_words_runs($rows)
{
    $failed = array();

    foreach ($rows as $row) {
        $run = ws_row_ahead('flow_run', $row['id']);

        if (is_array($run) && (ws_bell_act_kind('flow_finished', (string) $run['status']) !== '')) {
            $failed[] = (int) $run['id'];
        }
    }

    $failed = ws_rows_ahead_ids($failed);

    if (!$failed) {
        return;
    }

    $runs = array();

    foreach (array_chunk($failed, WS_BELL_WORDS_PARTS) as $some) {
        foreach ((array) db_items("SELECT id, flow_id, status, started_by, actor_id, context FROM ws_flow_runs WHERE id IN (" . implode(',', $some) . ")") as $run) {
            $run['context'] = json_encode(array_intersect_key(ws_flow_run_context($run), array('channel_id' => 1, 'erased' => 1)));
            $runs[(int) $run['id']] = $run;
        }
    }

    ws_rows_ahead_keep('flow_run_brief', $failed, $runs);
    ws_rows_ahead_read('flow_brief', "SELECT id, owner_id, channel_id, status FROM ws_flows", 'id', array_column($runs, 'flow_id'));
    ws_rows_ahead_keep('flow_run_failed', $failed, array_column((array) db_items("SELECT s.run_id, s.node_id FROM ws_flow_run_steps s
        INNER JOIN (SELECT MAX(id) AS id FROM ws_flow_run_steps
            WHERE run_id IN (" . implode(',', $failed) . ") AND status = 'failed' GROUP BY run_id) AS newest ON newest.id = s.id"), null, 'run_id'));
}

/**
 * The last message of a room's guest, who wrote it and how many wait.
 *
 * @param array[] $rows ws_inbox rows of guest_message
 */
function ws_bell_words_guests($rows)
{
    $rooms = ws_rows_ahead_ids(array_column($rows, 'channel_id'));

    if (!$rooms) {
        return;
    }

    $last = array_column(ws_bell_words_union(array_map(function ($room) {
        return "SELECT channel_id, id FROM ws_messages
            WHERE channel_id = '" . $room . "' AND sender_kind = 'guest' AND deleted_at = 0
            ORDER BY id DESC LIMIT 1";
    }, $rooms)), 'id', 'channel_id');
    ws_rows_ahead_keep('guest_last', $rooms, $last, 0);

    $messages = ws_rows_ahead_read('message', "SELECT * FROM ws_messages", 'id', $last);

    if (function_exists('ws_guests_ready') && ws_guests_ready()) {
        ws_rows_ahead_read('guest', "SELECT * FROM ws_guests", 'id', array_column($messages, 'sender_id'));
    }

    // Only a line that is not read yet counts what waits.
    $unread = array_filter($rows, function ($row) {
        return ((int) ($row['read_at'] ?? 0) <= 0) && ((int) $row['channel_id'] > 0);
    });

    if (!$unread) {
        return;
    }

    $marks = array();

    foreach ((array) db_items("SELECT channel_id, user_id, last_read_id FROM ws_channel_members
        WHERE channel_id IN (" . implode(',', $rooms) . ") AND user_id IN (" . implode(',', array_map('intval', array_unique(array_column($unread, 'user_id')))) . ")") as $mark) {
        $marks[(int) $mark['channel_id'] . '.' . (int) $mark['user_id']] = (int) $mark['last_read_id'];
    }

    $floors = (function_exists('ws_guest_room_floor') && function_exists('ws_eras_ready') && ws_eras_ready())
        ? array_column((array) db_items("SELECT id, era_floor FROM ws_channels WHERE id IN (" . implode(',', $rooms) . ")"), 'era_floor', 'id')
        : array();

    $waiting = array_column(ws_bell_words_union(array_map(function ($row) use ($marks, $floors) {
        $room = (int) $row['channel_id'];
        $after = max($marks[$room . '.' . (int) $row['user_id']] ?? 0, (int) ($floors[$room] ?? 0));

        return "SELECT " . (int) $row['id'] . " AS line_id, COUNT(*) AS waiting FROM (SELECT 1 FROM ws_messages
            WHERE channel_id = '" . $room . "' AND id > " . $after . " AND sender_kind = 'guest' AND deleted_at = 0
            LIMIT 100) AS waiting";
    }, array_values($unread))), 'waiting', 'line_id');
    ws_rows_ahead_keep('guest_waiting', array_column($unread, 'id'), $waiting, 0);
}

/**
 * The call each line rang for, whether its person joined it and how many
 * people its channel has.
 *
 * @param array[] $rows ws_inbox rows of call
 */
function ws_bell_words_calls($rows)
{
    $rows = array_values(array_filter($rows, function ($row) {
        return (int) $row['channel_id'] > 0;
    }));

    if (!$rows || !function_exists('ws_calls_on') || !ws_calls_on()) {
        return;
    }

    $calls = array_column(ws_bell_words_union(array_map(function ($row) {
        return "SELECT " . (int) $row['id'] . " AS line_id, c.* FROM ws_calls c
            WHERE c.channel_id = '" . (int) $row['channel_id'] . "' AND c.started_at <= '" . (int) $row['created_at'] . "'
            ORDER BY c.id DESC LIMIT 1";
    }, $rows)), null, 'line_id');
    ws_rows_ahead_keep('call', array_column($rows, 'id'), $calls);

    if (!$calls) {
        return;
    }

    $joined = array();

    foreach ((array) db_items("SELECT DISTINCT call_id, user_id FROM ws_call_members
        WHERE call_id IN (" . implode(',', array_unique(array_map('intval', array_column($calls, 'id')))) . ") AND guest_id = 0
        AND user_id IN (" . implode(',', array_unique(array_map('intval', array_column($rows, 'user_id')))) . ")") as $member) {
        $joined[(int) $member['call_id'] . '.' . (int) $member['user_id']] = 1;
    }

    $lines = array();

    foreach ($rows as $row) {
        $call = $calls[(int) $row['id']] ?? null;
        $lines[(int) $row['id']] = $call ? ($joined[(int) $call['id'] . '.' . (int) $row['user_id']] ?? 0) : 0;
    }

    ws_rows_ahead_keep('call_joined', array_keys($lines), $lines, 0);

    $rooms = ws_rows_ahead_ids(array_column($calls, 'channel_id'));
    ws_rows_ahead_keep('call_people', $rooms, array_column((array) db_items("SELECT channel_id, COUNT(*) AS people FROM ws_channel_members
        WHERE channel_id IN (" . implode(',', $rooms) . ") GROUP BY channel_id"), 'people', 'channel_id'), 0);
}

/**
 * What the messages the lines name need to be told: the client a proposal
 * came from, the words of a recording, the MCP server that answered and the
 * people tagged in the text.
 *
 * @param callable $of
 */
function ws_bell_words_messages($of)
{
    $named = function ($kinds) use ($of) {
        $messages = array();

        foreach (ws_rows_ahead_ids(array_column($of($kinds), 'message_id')) as $id) {
            $message = ws_row_ahead('message', $id);

            if (is_array($message)) {
                $messages[$id] = $message;
            }
        }

        return $messages;
    };

    $told = $named(array('mention', 'question_asked', 'ack_reminder'));
    $answers = $named(array('agent_answer'));

    ws_bell_words_people(array_column(array_merge($told, $answers), 'body'));

    $proposed = array_keys(array_filter($named(array('mention')), function ($message) {
        return $message['sender_kind'] === 'app';
    }));

    if ($proposed && function_exists('ws_proposals_by_reply')) {
        ws_rows_ahead_keep('proposal_by', $proposed, ws_proposals_by_reply($proposed), '');
    }

    // A deleted message's recording is told by nobody, so it is not looked for.
    $files = ws_rows_ahead_ids(array_column(array_filter($told, function ($message) {
        return (int) $message['deleted_at'] === 0;
    }), 'file_id'));

    if ($files && function_exists('ws_voice_transcripts')) {
        ws_rows_ahead_keep('voice_words', $files, ws_voice_transcripts($told), '');
    }

    if ($answers && function_exists('ws_mcp_agent_answers_map')) {
        ws_rows_ahead_keep('mcp_answer', array_keys($answers), ws_mcp_agent_answers_map(array_keys($answers)));
    }
}

/**
 * Reads the people tagged in these texts, whom drawing them asks for.
 *
 * @param string[] $texts
 */
function ws_bell_words_people($texts)
{
    $people = array();

    foreach ($texts as $text) {
        foreach (ws_tokens($text) as $token) {
            if ($token['type'] === 'user') {
                $people[] = (int) $token['id'];
            }
        }
    }

    ws_people($people);
}

/**
 * Whose locked groups hold the notes the lines name, and which model answered
 * in one.
 *
 * @param callable $of
 */
function ws_bell_words_notes($of)
{
    $notes = ws_rows_ahead_ids(array_column($of(array('note_shared', 'note_group_added', 'note_updated', 'note_answer', 'note_answer_ai')), 'note_id'));

    if ($notes && function_exists('ws_note_lock_ready') && ws_note_lock_ready()) {
        $places = array();

        foreach ((array) db_items("SELECT DISTINCT p.note_id, p.user_id FROM ws_note_places p
            INNER JOIN ws_note_groups g ON g.id = p.group_id AND g.user_id = p.user_id
            WHERE p.note_id IN (" . implode(',', $notes) . ") AND g.locked = 1") as $place) {
            $places[(int) $place['note_id']][] = (int) $place['user_id'];
        }

        ws_rows_ahead_keep('note_locked_places', $notes, $places, array());
    }

    foreach (ws_bell_words_by_person($of(array('note_answer_ai'))) as $user_id => $rows) {
        $ids = ws_rows_ahead_ids(array_column($rows, 'note_id'));

        if (!$ids) {
            continue;
        }

        $agents = array();

        // The newest last, so it stays.
        foreach ((array) db_items("SELECT note_id, agent FROM ws_ai_requests
            WHERE note_id IN (" . implode(',', $ids) . ") AND requested_by = '" . $user_id . "' AND status = 'answered' AND agent <> 'claude'
            ORDER BY answered_at, id") as $request) {
            $agents[(int) $request['note_id']] = (string) $request['agent'];
        }

        ws_bell_words_keep_lines('note_agent', $rows, 'note_id', $agents);
    }
}

/**
 * The newest note, the last run and the stopped timer of the tasks the lines
 * name, and the task whose end freed one.
 *
 * @param callable $of
 */
function ws_bell_words_task_work($of)
{
    $freed = ws_rows_ahead_ids(array_column($of(array('unblocked')), 'task_id'));

    if ($freed && function_exists('ws_task_links_ready') && ws_task_links_ready()) {
        // The last one done comes last, so it stays.
        ws_rows_ahead_keep('task_freed_by', $freed, array_column((array) db_items("SELECT l.task_id, b.id FROM ws_task_links l
            INNER JOIN ws_tasks b ON b.id = l.blocked_by_task_id AND b.status = 'done' AND " . ws_task_live_sql('b') . "
            WHERE l.task_id IN (" . implode(',', $freed) . ") ORDER BY b.completed_at, b.id"), 'id', 'task_id'), 0);
    }

    // The newest row a task has under a condition, for each person's lines.
    $newest = function ($kind, $rows, $table, $columns, $where) {
        $found = array();

        foreach (ws_bell_words_by_person($rows) as $user_id => $own) {
            $ids = ws_rows_ahead_ids(array_column($own, 'task_id'));

            if (!$ids) {
                continue;
            }

            $of_tasks = array_column((array) db_items("SELECT t.task_id, " . $columns . " FROM " . $table . " t
                INNER JOIN (SELECT MAX(id) AS id FROM " . $table . "
                    WHERE task_id IN (" . implode(',', $ids) . ") AND " . $where($user_id) . "
                    GROUP BY task_id) AS newest ON newest.id = t.id"), null, 'task_id');
            ws_bell_words_keep_lines($kind, $own, 'task_id', $of_tasks);
            $found = array_merge($found, array_values($of_tasks));
        }

        return $found;
    };

    $rows = $of(array('task_note'));

    if ($rows && function_exists('ws_task_work_ready') && ws_task_work_ready()) {
        $notes = $newest('task_last_note', $rows, 'ws_task_notes', 't.sender_kind, t.sender_id, t.body, t.created_at', function ($user_id) {
            return "deleted_at = 0 AND NOT (sender_kind = 'user' AND sender_id = '" . (int) $user_id . "')";
        });

        ws_people(array_column(array_filter($notes, function ($note) {
            return $note['sender_kind'] !== 'app';
        }), 'sender_id'));
        ws_bell_words_people(array_column($notes, 'body'));
    }

    $rows = $of(array('task_assistant'));

    if ($rows && function_exists('ws_delegation_ready') && ws_delegation_ready()) {
        $newest('task_run', $rows, 'ws_ai_requests', 't.agent, t.status' . ws_delegation_server_column(), function ($user_id) {
            return "requested_by = '" . (int) $user_id . "' AND status IN ('answered', 'failed')";
        });

        $tasks = ws_rows_ahead_ids(array_column($rows, 'task_id'));
        ws_rows_ahead_keep('task_waiting', $tasks, ws_task_delegation_waiting_map($tasks), 0);
    }

    $rows = $of(array('timer_kept'));

    if ($rows && function_exists('ws_task_time_ready') && ws_task_time_ready()) {
        $newest('task_timer', $rows, 'ws_task_time', 't.minutes', function ($user_id) {
            return "user_id = '" . (int) $user_id . "' AND minutes > 0 AND billable = " . WS_TASK_TIME_KEPT;
        });
    }
}

/**
 * The people and the one task named in the words of work handed on or taken
 * (work_handed.php, task_taken.php); those words are read already.
 *
 * @param callable $of
 * @return int[] the channels of those tasks
 */
function ws_bell_words_handed($of)
{
    $people = array();
    $tasks = array();

    foreach ($of(array('work_handed', 'task_taken')) as $row) {
        $notice = ws_row_ahead('notice', (int) $row['id']);
        $said = is_array($notice) ? json_decode((string) $notice['text'], true) : null;

        if (!is_array($said)) {
            continue;
        }

        if ((string) $row['kind'] === 'work_handed') {
            $people[] = (int) ($said['from'] ?? 0);
            $people[] = (int) ($said['to'] ?? 0);
            continue;
        }

        $people = array_merge($people, array_map('intval', (array) ($said['by'] ?? array())));

        // Of more than one only the numbers are told.
        if ((int) ($said['count'] ?? 0) <= 1) {
            $tasks[] = (int) (((array) ($said['tasks'] ?? array()))[0] ?? 0);
        }
    }

    ws_people($people);

    $rows = ws_rows_ahead_read('task', "SELECT * FROM ws_tasks", 'id', $tasks, " AND " . ws_task_live_sql());

    if (!$rows) {
        return array();
    }

    ws_rows_ahead_keep('task_people', array_keys($rows), ws_task_assignees_map(array_keys($rows)), array());

    return array_map('intval', array_column($rows, 'channel_id'));
}
