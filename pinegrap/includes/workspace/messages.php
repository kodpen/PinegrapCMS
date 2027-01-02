<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - messages: what is said in a channel, what was decided and what
 * was noted for later.
 *
 * A message can be marked as a decision or a note; those gather on the
 * channel's Decisions tab, which is the channel's memory once the scrolling
 * has buried the conversation that produced them. A message a task was made
 * from carries the task as a live card.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The longest message, in characters.
 */
define('WS_MESSAGE_MAX', 4000);

/**
 * How many levels of later messages, each deleted before the one above it,
 * ws_message_delete_traces_map() reads; one query a level.
 */
define('WS_DELETE_TRACE_DEPTH', 8);

/**
 * The most messages read after a given one at once: a look's new messages
 * (ws_sync), and what may lie between a message a link points at and the
 * newest one for the screen to open on both.
 */
define('WS_MESSAGES_SINCE_MAX', 200);

/**
 * How many task cards one look of the panel (ws_sync) may ask for by name;
 * CARDS_ASKED_MAX in assets/js/workspace.js.
 */
define('WS_SYNC_CARDS_MAX', 200);

/**
 * How many decisions the Decisions tab reads at once.
 */
define('WS_DECISIONS_PAGE', 300);

/**
 * One message row.
 *
 * @param int $message_id
 * @return array|null
 */
function ws_message($message_id)
{
    $ahead = ws_row_ahead('message', $message_id);

    if ($ahead !== false) {
        return $ahead;
    }

    $row = db_item("SELECT * FROM ws_messages WHERE id = '" . (int) $message_id . "'");

    return is_array($row) ? $row : null;
}

/**
 * The newest messages of a channel, or the page before a given one, oldest
 * first.
 *
 * @param int $channel_id
 * @param int $before_id 0 for the newest
 * @param int $limit
 * @return array[]
 */
function ws_messages_page($channel_id, $before_id = 0, $limit = 50)
{
    // The current conversation only: what came before a clear is an earlier
    // version (includes/workspace/eras.php).
    $floor = ws_channel_floor($channel_id);

    $rows = (array) db_items("SELECT * FROM ws_messages
        WHERE channel_id = '" . (int) $channel_id . "'"
        . (((int) $before_id > 0) ? " AND id < '" . (int) $before_id . "'" : '')
        . (($floor > 0) ? " AND id > '" . $floor . "'" : '') . "
        ORDER BY id DESC
        LIMIT " . max(1, min(200, (int) $limit)));

    // A group of files the page's edge cut is read whole (ws_file_groups.php).
    return ws_file_group_whole(array_reverse($rows), $floor);
}

/**
 * The messages of a channel around one message, for a link that points at it.
 *
 * @param int $channel_id
 * @param int $message_id
 * @return array[]
 */
function ws_messages_around($channel_id, $message_id)
{
    $floor = ws_channel_floor($channel_id);

    $before = (array) db_items("SELECT * FROM ws_messages
        WHERE channel_id = '" . (int) $channel_id . "' AND id <= '" . (int) $message_id . "' AND id > '" . $floor . "'
        ORDER BY id DESC LIMIT 30");

    $after = (array) db_items("SELECT * FROM ws_messages
        WHERE channel_id = '" . (int) $channel_id . "' AND id > '" . (int) $message_id . "'
        ORDER BY id ASC LIMIT 30");

    return ws_file_group_whole(array_merge(array_reverse($before), $after), $floor);
}

/**
 * The messages written after a given one.
 *
 * @param int $channel_id
 * @param int $since_id
 * @param int $limit
 * @return array[]
 */
function ws_messages_since($channel_id, $since_id, $limit = WS_MESSAGES_SINCE_MAX)
{
    // A file joining a group brings its group with it, so the screen
    // redraws the one message.
    $after = max((int) $since_id, ws_channel_floor($channel_id));

    return ws_file_group_whole((array) db_items("SELECT * FROM ws_messages
        WHERE channel_id = '" . (int) $channel_id . "' AND id > '" . $after . "'
        ORDER BY id ASC
        LIMIT " . max(1, min(WS_MESSAGES_SINCE_MAX, (int) $limit))), $after);
}

/**
 * How many messages a channel holds after a given one, counted up to $most
 * and no further.
 *
 * @param int $channel_id
 * @param int $last_id
 * @param int $most
 * @return int
 */
function ws_messages_newer_count($channel_id, $last_id, $most = 1)
{
    return (int) db_value("SELECT COUNT(*) FROM (SELECT 1 FROM ws_messages
        WHERE channel_id = '" . (int) $channel_id . "' AND id > '" . (int) $last_id . "'
        LIMIT " . max(1, (int) $most) . ") AS newer");
}

/**
 * Whether the channel holds a message before a given one, in the version of
 * the conversation it is in now.
 *
 * @param int $channel_id
 * @param int $first_id
 * @return bool
 */
function ws_messages_has_older($channel_id, $first_id)
{
    return (int) db_value("SELECT 1 FROM ws_messages
        WHERE channel_id = '" . (int) $channel_id . "' AND id < '" . (int) $first_id . "' AND id > '" . ws_channel_floor($channel_id) . "'
        LIMIT 1") > 0;
}

/**
 * The messages around one, as the screen opens on it: up to the newest one
 * when WS_MESSAGES_SINCE_MAX or fewer lie between, else the messages around
 * it alone. The screen then holds a window of the conversation and reads on
 * from its end (ws_messages_after); joined to the newest messages, the
 * window would hide the ones left between them.
 *
 * @param int $channel_id
 * @param int $message_id
 * @return array rows, has_newer (messages are left after the last row)
 */
function ws_messages_window($channel_id, $message_id)
{
    $rows = ws_messages_around($channel_id, $message_id);
    $last_id = empty($rows) ? 0 : (int) $rows[count($rows) - 1]['id'];
    $newer = ws_messages_newer_count($channel_id, $last_id, WS_MESSAGES_SINCE_MAX + 1);

    if (($newer > 0) && ($newer <= WS_MESSAGES_SINCE_MAX)) {
        $rows = array_merge($rows, ws_messages_since($channel_id, $last_id));
        $newer = 0;
    }

    return array('rows' => $rows, 'has_newer' => ($newer > 0));
}

/**
 * Messages as the screen draws them, for this reader. Tags, senders and task
 * cards are read once for the whole set.
 *
 * @param array   $viewer
 * @param array[] $rows
 * @param array   $options hidden_as_deleted: the rows are changes of messages
 *                         the screen already shows, so one the person hid
 *                         comes as deleted rather than not at all;
 *                         words: only the text, its writer and its
 *                         highlights are wanted: no card, file, reaction or
 *                         discussion under a message is read, and those keys
 *                         come empty
 * @return array[]
 */
function ws_message_payloads($viewer, $rows, $options = array())
{
    // The messages the person deleted for themselves stay out of their view.
    // Among the changes to messages a screen already shows, one they hid
    // since, on another screen or device, comes as deleted: the screen takes
    // it away as it does a message deleted for everyone.
    $rows = (array) $rows;
    $hidden = ws_message_hidden_ids($viewer['id'], array_map(function ($row) { return (int) $row['id']; }, $rows));

    // Which messages deleted for everyone leave their line, read before a
    // hidden one is made to look deleted: one the reader deleted for
    // themselves never has it.
    $traces = ws_message_delete_traces_map(array_filter($rows, function ($row) use ($hidden) {
        return ((int) $row['deleted_at'] > 0) && !isset($hidden[(int) $row['id']]);
    }));

    if (!empty($hidden) && !empty($options['hidden_as_deleted'])) {
        foreach ($rows as $i => $row) {
            if (isset($hidden[(int) $row['id']]) && ((int) $row['deleted_at'] === 0)) {
                $rows[$i]['deleted_at'] = time();
                $rows[$i]['body'] = '';
            }
        }
    } elseif (!empty($hidden)) {
        $rows = array_values(array_filter($rows, function ($row) use ($hidden) {
            return !isset($hidden[(int) $row['id']]);
        }));
    }

    // The line of an answered agent question reads in the reader's language
    // (agent_question_stack.php).
    $answer_lines = function_exists('ws_agent_question_lines_map') ? ws_agent_question_lines_map($viewer, $rows) : array();

    foreach ($rows as $i => $row) {
        if (isset($answer_lines[(int) $row['id']])) {
            $rows[$i]['body'] = $answer_lines[(int) $row['id']]['body'];
        }
    }

    $rows = ws_rows_as_read($viewer, $rows);
    $tokens = array();
    $senders = array();
    $task_ids = array();

    foreach ($rows as $row) {
        foreach (ws_tokens($row['body']) as $token) {
            $tokens[] = $token;
        }

        if ($row['sender_kind'] === 'user') {
            $senders[] = (int) $row['sender_id'];
        }

        if (($row['kind'] === 'task') && ((int) $row['task_id'] > 0)) {
            $task_ids[] = (int) $row['task_id'];
        }

        if (((int) $row['marked_by'] > 0) && !ws_mark_by_app($row)) {
            $senders[] = (int) $row['marked_by'];
        }
    }

    // The tasks made of checklist items, their tags resolved with the rest.
    $item_tasks = ws_checklist_item_tasks_map($rows);

    foreach ($item_tasks as $pairs) {
        foreach ($pairs as $task_id) {
            $tokens[] = array('sigil' => '#', 'type' => 'task', 'id' => (int) $task_id);
        }
    }

    $refs = ws_refs_resolve($viewer, $tokens);
    $people = ws_people($senders);
    $words = !empty($options['words']);
    $task_cards = (empty($task_ids) || $words) ? array()
        : ws_task_cards($viewer, (array) db_items("SELECT * FROM ws_tasks WHERE id IN (" . implode(',', array_unique($task_ids)) . ") AND " . ws_task_live_sql()));

    // Reactions, ticks and polls: one query each for the whole page.
    $ids = array();
    $can_post = array();

    foreach ($rows as $row) {
        $ids[] = (int) $row['id'];

        if (!isset($can_post[(int) $row['channel_id']])) {
            $can_post[(int) $row['channel_id']] = ws_can_post_channel($viewer, ws_channel($row['channel_id']));
        }
    }

    // What the text itself is drawn from: its ticks, the mail or the agent it
    // is written by, and the marks on its words.
    if ($words) {
        $extra = array(
            'words'        => true,
            'traces'       => $traces,
            'answer_lines' => $answer_lines,
            'highlights'   => function_exists('ws_highlights_map') ? ws_highlights_map($ids, $viewer) : array(),
            'checks'       => ws_checks_map($ids),
            'item_tasks'   => $item_tasks,
            'can_post'     => $can_post,
            'agents'       => function_exists('ws_mcp_agent_answers_map') ? ws_mcp_agent_answers_map($ids) : array(),
            'proposals'    => function_exists('ws_proposals_by_reply') ? ws_proposals_by_reply($ids) : array(),
            'mail'         => function_exists('ws_mail_items_map') ? ws_mail_items_map($rows) : array(),
        );

        return array_map(function ($row) use ($viewer, $refs, $people, $extra) {
            return ws_message_payload($viewer, $row, $refs, $people, array(), $extra);
        }, array_values($rows));
    }

    ws_ai_cards_load();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_answer_model.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_channel_added.php');

    $extra = array(
        'traces'     => $traces,
        'answer_lines' => $answer_lines,
        'reactions'  => ws_reactions_map($ids, $viewer),
        // Readers' highlights: everyone's, and the reader's own (highlights.php).
        'highlights' => function_exists('ws_highlights_map') ? ws_highlights_map($ids, $viewer) : array(),
        'checks'     => ws_checks_map($ids),
        'polls'      => ws_polls_map($ids, $viewer),
        // Approval requests and read receipts (approvals.php, acks.php).
        'approvals'  => function_exists('ws_approvals_map') ? ws_approvals_map($ids, $viewer) : array(),
        'acks'       => function_exists('ws_acks_map') ? ws_acks_map($rows, $viewer) : array(),
        // Status updates and check-ins (status.php).
        'status'     => function_exists('ws_status_cards_map') ? ws_status_cards_map($viewer, $ids) : array(),
        'list_tasks' => ws_checklist_tasks_map($viewer, $ids),
        // The tasks that name the message as their source (talk_work.php).
        'made_tasks' => function_exists('ws_message_made_tasks_map') ? ws_message_made_tasks_map($viewer, $ids) : array(),
        'item_tasks' => $item_tasks,
        'can_post'   => $can_post,
        // Requests to Claude, and the tasks and record changes its answers
        // propose.
        'claude'     => function_exists('ws_claude_requests_map') ? ws_claude_requests_map($ids) : array(),
        // Replies taken into the work of an assistant (assistant_channel_added.php).
        'added'      => ws_channel_added_map($viewer, $rows),
        'drafts'     => function_exists('ws_claude_drafts_map') ? ws_claude_drafts_map($viewer, $ids) : array(),
        // Right or Wrong on an agent's reply, for the asker and the
        // channel's managers only (agent_feedback.php).
        'feedback'   => function_exists('ws_agent_feedback_map') ? ws_agent_feedback_map($viewer, $ids) : array(),
        'changes'    => function_exists('ws_changes_map') ? ws_changes_map_chains($viewer, ws_bulk_pictures_entries(ws_changes_map($viewer, $ids))) : array(),
        // Page changes the answers propose (includes/designer_ai.php).
        'design'     => (function_exists('ws_design_ai') && ws_design_ai()) ? pg_design_ai_proposals_map($viewer, $ids) : array(),
        // A permission an answer's application lacked
        // (assistant_permission_card.php).
        'permission' => function_exists('ws_ai_permission_map') ? ws_ai_permission_map($viewer, $ids) : array(),
        // The model that wrote a model assistant's answer
        // (assistant_answer_model.php).
        'models'     => ws_answer_models_map(array_column(array_filter($rows, function ($row) {
            return ($row['sender_kind'] === 'app');
        }), 'id')),
        // The pictures, videos and documents an answer made
        // (assistant_channel_cards.php).
        'made'       => ws_ai_made_map($viewer, $ids),
        // How many earlier versions of an edited file the viewer may list
        // (file_edits.php).
        // The open share link of a file or a channel's note in an agent
        // channel, and whether the reader may make one (share_links.php).
        'share_links' => function_exists('ws_share_links_map') ? ws_share_links_map($viewer, $rows, $can_post) : array(),
        // The tables and checklists written in a message of an agent channel,
        // each with its open link and can_make (share_links_text.php).
        'text_shares' => function_exists('ws_share_links_text_map') ? ws_share_links_text_map($viewer, $rows, $can_post) : array(),
        'versions'   => function_exists('ws_file_versions_map') ? ws_file_versions_map(array_map(function ($row) {
            return ((int) $row['file_id'] > 0) ? (int) $row['id'] : 0;
        }, $rows), (int) $viewer['id']) : array(),
        'outside'    => array(),
        // Notes shared in the channel, as they are now (notes.php).
        'note_cards' => function_exists('ws_note_cards_map') ? ws_note_cards_map($viewer, $ids) : array(),
        // Channel tables, one card each, as the reader may see them (wtable_card.php).
        'table_cards' => function_exists('ws_wtable_cards_map') ? ws_wtable_cards_map($viewer, $ids) : array(),
        // Note groups shared in the channel, one card each (note_group_shares.php).
        'note_group_cards' => function_exists('ws_note_group_cards_map') ? ws_note_group_cards_map($viewer, $ids) : array(),
        // Scheduled actions written in the channel (scheduled.php).
        'scheduled'  => function_exists('ws_scheduled_cards_map') ? ws_scheduled_cards_map($viewer, $ids) : array(),
        // Flow runs started from the composer (flow_run_cards.php).
        'flow_runs'  => function_exists('ws_flow_run_cards_map') ? ws_flow_run_cards_map($viewer, $ids) : array(),
        // An application's binding of a table to a canvas, with Undo
        // (canvas_binding_lines.php).
        'canvas_bindings' => function_exists('ws_canvas_binding_lines_map') ? ws_canvas_binding_lines_map($viewer, $ids) : array(),
        // Call back or Call again on a missed or declined call's line
        // (call_lines.php).
        'call_backs' => function_exists('ws_call_back_lines_map') ? ws_call_back_lines_map($viewer, $ids) : array(),
        // The other messages an answer answers, and the copies a forward
        // carries (forward.php).
        'quotes'     => function_exists('ws_message_quotes_map') ? ws_message_quotes_map($viewer, $ids) : array(),
        'forwards'   => function_exists('ws_message_forwards_map') ? ws_message_forwards_map($viewer, $ids) : array(),
        // The discussion about a message, and the copies of what was decided
        // in one (threads.php).
        'threads'    => ws_threads_map($viewer, $ids),
        // An agent's offer to conclude the discussion (threads.php).
        'offers'     => ws_thread_offers_map($viewer, $ids),
        'copies'     => ws_thread_copies_map($ids),
        // The answers MCP agents gave, kept in their askers' names
        // (mcp_agent.php).
        'agents'     => function_exists('ws_mcp_agent_answers_map') ? ws_mcp_agent_answers_map($ids) : array(),
        // The proposals of applications whose words these are
        // (proposals.php).
        'proposals'  => function_exists('ws_proposals_by_reply') ? ws_proposals_by_reply($ids) : array(),
        // The mails behind messages a mailbox wrote (mail.php).
        'mail'       => function_exists('ws_mail_items_map') ? ws_mail_items_map($rows) : array(),
        // The OAuth clients people's messages were written through.
        'via'        => ws_message_via_names($rows),
        // The cards of the messages' first web addresses (link_preview.php).
        'link_previews' => function_exists('ws_link_preview_cards_map') ? ws_link_preview_cards_map($ids) : array(),
    );

    // The work cards of assistants' jobs (assist_card.php), drawn from the
    // jobs and the proposals read above.
    $extra['assist'] = function_exists('ws_assist_cards_map') ? ws_assist_cards_map($viewer, $ids, $extra['changes']) : array();

    // The people the reader mentioned in their own messages who are not in
    // the channel: the screen offers to invite them.
    $mentioning = array_filter($rows, function ($row) use ($viewer) {
        return ($row['sender_kind'] === 'user') && ((int) $row['sender_id'] === (int) $viewer['id']) && ((int) $row['deleted_at'] === 0)
            && (strpos((string) $row['body'], '<@user:') !== false);
    });
    $inside = ws_message_mentions_inside($mentioning);

    foreach ($mentioning as $row) {
        $outside = ws_message_mentions_outside($viewer, $row, $inside);

        if (!empty($outside)) {
            $extra['outside'][(int) $row['id']] = array_values(ws_people($outside));
        }
    }

    $extra += ws_message_files_read($rows, $viewer);
    // What a scheduled change had to say, under its line (change_said_line.php).
    $said = array();

    if (in_array('decision', array_column($rows, 'kind'), true) && function_exists('ws_changes_ready')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_said_line.php');
        $said = ws_change_said_lines_map($viewer, $rows);
    }

    $out = array();

    foreach ($rows as $row) {
        $out[] = ws_message_payload($viewer, $row, $refs, $people, $task_cards, $extra)
            + (isset($said[(int) $row['id']]) ? array('said' => $said[(int) $row['id']]) : array());
    }

    return $out;
}

/**
 * What the file cards of a page of messages are drawn from, one query a
 * kind: the files' names as they are stored, the newest version of the
 * pictures that are canvases, the messages whose canvas has parts, and the
 * recordings; for a reader also what the cards of live pages and joined
 * canvases take (canvas_card.php). ws_message_payload() reads for itself
 * what it is not given.
 *
 * @param array[]    $rows   ws_messages rows
 * @param array|null $viewer who reads them; null leaves the cards out
 * @return array file_names (file id => name, none for a file that is gone; a
 *               canvas's part too), canvas_states, canvas_parts (by message
 *               id), voices, and for a reader cards (ws_canvas_cards_read())
 */
function ws_message_files_read($rows, $viewer = null)
{
    $files = array();
    $htmls = array();
    $pictures = array();
    $recordings = array();

    foreach ($rows as $row) {
        $file_id = (int) $row['file_id'];

        if (((int) $row['deleted_at'] > 0) || ($file_id <= 0)) {
            continue;
        }

        $files[(int) $row['id']] = $file_id;
        $kind = ws_file_kind($row['file_name']);

        if (($kind === 'image') && (strtolower((string) pathinfo((string) $row['file_name'], PATHINFO_EXTENSION)) === 'png')) {
            $pictures[] = $file_id;
        } elseif ($kind === 'audio') {
            $recordings[] = $file_id;
        }

        if (strtolower((string) pathinfo((string) $row['file_name'], PATHINFO_EXTENSION)) === 'html') {
            $htmls[(int) $row['id']] = $file_id;
        }
    }

    $names = array();
    $parts = function_exists('ws_canvas_part_rows_map') ? ws_canvas_part_rows_map(array_keys($files)) : array();
    // The messages of a joined canvas, whose either file may be its drawing.
    $joined = array_intersect_key($files, $parts);
    $wanted = array_values($files);

    foreach ($joined as $id => $file_id) {
        $pictures[] = $file_id;
        $pictures[] = (int) ($parts[$id]['drawing'] ?? 0);
        $wanted[] = (int) ($parts[$id]['drawing'] ?? 0);
    }

    if ($files) {
        foreach ((array) db_items("SELECT id, name FROM files WHERE id IN (" . implode(',', array_unique($wanted)) . ")") as $file) {
            $names[(int) $file['id']] = (string) $file['name'];
        }
    }

    $read = array(
        'file_names'    => $names,
        'canvas_states' => function_exists('ws_canvas_card_states') ? ws_canvas_card_states($pictures) : array(),
        'canvas_parts'  => $parts,
        'voices'        => function_exists('ws_voice_panels_present') ? ws_voice_panels_present($recordings) : array(),
    );

    if (is_array($viewer) && function_exists('ws_canvas_cards_read')) {
        $read['cards'] = ($htmls || $joined) ? ws_canvas_cards_read($viewer, $htmls, $joined, $parts) : array();
    }

    return $read;
}

/**
 * One message as the screen draws it; $task_cards is ws_task_cards() of the
 * page's tasks.
 *
 * @return array
 */
function ws_message_payload($viewer, $row, $refs, $people, $task_cards, $extra = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/deleted_agents.php');

    $refs = ws_agent_deleted_refs($refs, (int) $row['created_at']);
    $deleted = ((int) $row['deleted_at'] > 0);
    $id = (int) $row['id'];
    // A message of an earlier version of the conversation is read as it was
    // (includes/workspace/eras.php): nothing in it changes any more.
    $past = ws_message_in_past($row);
    $can_post = !empty($extra['can_post'][(int) $row['channel_id']]) && !$past;
    $mine = ($row['sender_kind'] === 'user') && ((int) $row['sender_id'] === (int) $viewer['id']);
    $sender = ($row['sender_kind'] === 'user') ? ($people[(int) $row['sender_id']] ?? null) : null;

    if ($row['sender_kind'] === 'app') {
        $sender = ws_app_sender((int) $row['sender_id'], (int) $row['created_at']);

        // A proposal an OAuth connection made is shown under the client's
        // own name (proposals.php): every client writes through one
        // application.
        if (isset($extra['proposals'][$id]) && function_exists('ws_proposal_sender')) {
            $sender = ws_proposal_sender($sender, $extra['proposals'][$id]);
        } else {
            $sender = ws_message_client_sender($row, $sender);
        }
    }

    // The guest of a room (guests.php).
    if (($row['sender_kind'] === 'guest') && function_exists('ws_guest_sender')) {
        $sender = ws_guest_sender((int) $row['sender_id']);
    }

    // A mail of a mailbox (mail.php): its sender as the mail names them.
    $mail = (($row['sender_kind'] === 'mail') && function_exists('ws_mail_sender'));

    if ($mail) {
        // Its card names an address in Bcc to its writer alone (mail_missed.php).
        if (isset($extra['mail'][(int) $row['sender_id']])) {
            $extra['mail'][(int) $row['sender_id']]['reader_id'] = (int) ($viewer['id'] ?? 0);
        }

        $sender = ws_mail_sender($extra['mail'][(int) $row['sender_id']] ?? null);

        // The card a retention rule left names nobody.
        if ((int) $row['sender_id'] === 0) {
            $sender = ws_mail_sender(array('from_email' => '', 'from_name' => lang('Customer')));
        }
    }

    // An MCP agent's answer is kept in the name of the person who asked
    // (mcp_agent.php) and drawn under the agent's own: to them too it is an
    // answer that came, not a message of theirs.
    $agent = (($row['sender_kind'] === 'user') && isset($extra['agents'][$id]) && function_exists('ws_mcp_agent_answer_view'))
        ? ws_mcp_agent_answer_view($extra['agents'][$id], (string) $row['body'])
        : null;

    if ($agent) {
        $sender = $agent['sender'];
        $mine = false;
    }

    $labels = array();

    foreach (ws_tokens($row['body']) as $token) {
        $key = $token['type'] . ':' . $token['id'];

        if (isset($refs[$key])) {
            $labels['<' . $token['sigil'] . $key . '>'] = $refs[$key]['label'];
        }
    }

    // Its checklist items show the tasks made of them, and offer to make
    // one where the reader may (task_work.php).
    $item_tasks = $agent ? null : array(
        'tasks' => $extra['item_tasks'][$id] ?? array(),
        'make'  => ws_checklist_item_task_offered($row, $can_post),
    );

    // A message that is one record tag and nothing else is drawn as its card
    // (render.php), with what this reader may see of the record.
    $tag_card = (!$deleted && !$agent && in_array($row['kind'], array('message', 'decision', 'note'), true)
        && in_array($row['sender_kind'], array('user', 'app'), true))
        ? ws_tag_card_html((string) $row['body'], $refs)
        : '';

    $payload = array(
        'id'          => (int) $row['id'],
        'channel_id'  => (int) $row['channel_id'],
        'parent_id'   => (int) $row['parent_id'],
        // The head of the group of files it belongs to; 0 alone.
        'file_group'  => (int) ($row['file_group'] ?? 0),
        'kind'        => (string) $row['kind'],
        'sender_kind' => $agent ? 'app' : (string) $row['sender_kind'],
        'sender'      => $sender,
        // The OAuth client a person's message was written through, drawn
        // as "via <client>" beside their name; '' for none.
        'via'         => ($agent || ($row['sender_kind'] === 'app')) ? '' : (string) ($extra['via'][(int) ($row['via_client_id'] ?? 0)] ?? ''),
        'mine'        => $mine,
        // What a guest wrote is drawn with the few marks a guest may use
        // (guests.php), here as on their own page: a guest adds no table.
        // A mail is plain text from outside, never Workspace markup.
        'html'        => $deleted ? '' : ($mail ? ws_mail_card_html($row, $extra['mail'][(int) $row['sender_id']] ?? null) : ((($row['sender_kind'] === 'guest') && function_exists('ws_guest_render'))
            ? ws_guest_render($row['body'])
            : (($tag_card !== '') ? $tag_card : ws_render_body($agent ? $agent['text'] : $row['body'], $refs, $extra['checks'][$id] ?? array(), $can_post && ws_interact_ready(), null, $item_tasks)))),
        'raw'         => ($mine && !$deleted) ? (string) $row['body'] : '',
        'labels'      => ($mine && !$deleted) ? $labels : array(),
        'deleted'     => $deleted,
        // A message deleted after somebody else wrote: drawn as the line
        // "This message was deleted." (ws_message_delete_traces()).
        'trace'       => $deleted && !empty($extra['traces'][$id]),
        'edited'      => ((int) $row['edited_at'] > 0),
        'edited_time' => ((int) $row['edited_at'] > 0) ? ws_time_label($row['edited_at']) : '',
        'time'        => ws_time_label($row['created_at']),
        'timestamp'   => (int) $row['created_at'],
        'file'        => null,
        // Its file deleted for good: the name alone, null for any other
        // message, so file stays a file that is there.
        'file_gone'   => null,
        'task_id'     => (int) $row['task_id'],
        'task_html'   => '',
        'marked'      => in_array($row['kind'], array('decision', 'note'), true)
            ? lang(array('string' => 'Marked by {var:1}', 'vars' => ws_mark_by_name($row, $people)))
            : '',
        // A locked decision is the trace of a record change: nobody edits it,
        // and only staff may delete it or take its mark off.
        'locked'      => !empty($row['locked']),
        // A scheduled action's card is changed in its own form.
        'past'        => $past,
        // A copy of a decision of a discussion follows the original there.
        // An approval request stays what the people were asked to approve.
        // A note card's or a table card's text is only the card's caption;
        // the note or the table is changed on its own screen.
        'can_edit'    => !$past && $mine && !$deleted && empty($row['locked']) && in_array($row['kind'], array('message', 'note', 'decision'), true) && !isset($extra['scheduled'][$id]) && !isset($extra['copies'][$id]) && !isset($extra['approvals'][$id]) && !isset($extra['note_cards'][$id]) && !isset($extra['note_group_cards'][$id]) && !isset($extra['table_cards'][$id]),
        'can_delete'  => !$past && !$deleted && ((($row['sender_kind'] === 'user') && ($mine || ($viewer['role'] < 3)) && (empty($row['locked']) || ($viewer['role'] < 3)))
            || (($row['sender_kind'] === 'guest') && ($viewer['role'] < 3))),
        // Deleted for the person alone, whoever wrote it.
        'can_hide'    => !$deleted && ($row['kind'] !== 'system') && ws_message_hides_ready(),
        'can_mark'    => !$past && !$deleted && in_array($row['sender_kind'], array('user', 'app'), true) && in_array($row['kind'], array('message', 'note', 'decision'), true) && (empty($row['locked']) || ($viewer['role'] < 3)),
        'can_react'   => !$deleted && $can_post && ($row['kind'] !== 'system') && ws_interact_ready(),
        'reactions'   => $deleted ? array() : ($extra['reactions'][$id] ?? array()),
        'highlights'  => $deleted ? array() : ($extra['highlights'][$id] ?? array()),
        'poll'        => $deleted ? null : ($extra['polls'][$id] ?? null),
        'approval'    => $deleted ? null : ($extra['approvals'][$id] ?? null),
        'status_card' => $deleted ? null : ($extra['status'][$id] ?? null),
        // A read receipt asked for, and whether the reader may ask for one.
        'ack'         => $deleted ? null : ($extra['acks'][$id] ?? null),
        // The conversation a mail card answers by e-mail (mail_reply.php), 0 for none.
        // A WhatsApp conversation is not answered by e-mail (mail_phone.php).
        'mail_reply'  => ($mail && !$deleted && function_exists('ws_mail_reply_offer') && !(function_exists('ws_mail_item_is_phone') && ws_mail_item_is_phone($extra['mail'][(int) $row['sender_id']] ?? null)))
            ? ws_mail_reply_offer($row, $extra['mail'][(int) $row['sender_id']] ?? null, $can_post) : 0,
        // Why that box cannot send now, '' when it can: the offer is drawn disabled with it.
        'mail_reply_off' => ($mail && !$deleted) ? (string) ($extra['mail'][(int) $row['sender_id']]['reply_off'] ?? '') : '',
        // The WhatsApp conversation the card answers by WhatsApp, and the
        // seconds left of the customer's 24 hours (mail_phone.php); 0 for none.
        'whatsapp_reply'  => ($mail && !$deleted && function_exists('ws_mail_phone_reply_offer')) ? ws_mail_phone_reply_offer($row, $extra['mail'][(int) $row['sender_id']] ?? null, $can_post) : 0,
        'whatsapp_window' => ($mail && !$deleted && function_exists('ws_mail_phone_reply_offer') && ws_mail_phone_reply_offer($row, $extra['mail'][(int) $row['sender_id']] ?? null, $can_post))
            ? ws_mail_phone_window($extra['mail'][(int) $row['sender_id']]['conversation'] ?? null, time()) : 0,
        // Reply by SMS: only on an SMS card, and only while the provider receives.
        'sms_reply'       => ($mail && !$deleted && function_exists('ws_mail_phone_reply_offer')
                && ws_mail_phone_reply_offer($row, $extra['mail'][(int) $row['sender_id']] ?? null, $can_post, 'sms') && ws_mail_phone_sms_offered())
            ? ws_mail_phone_reply_offer($row, $extra['mail'][(int) $row['sender_id']] ?? null, $can_post, 'sms') : 0,
        'sms_window'      => ($mail && !$deleted && function_exists('ws_mail_phone_reply_offer')
                && ws_mail_phone_reply_offer($row, $extra['mail'][(int) $row['sender_id']] ?? null, $can_post, 'sms') && ws_mail_phone_sms_offered())
            ? ws_mail_phone_window($extra['mail'][(int) $row['sender_id']]['conversation'] ?? null, time(), 'sms') : 0,
        // An outgoing mail that could not leave, offered to send again (mail_send.php), 0 for none.
        'mail_resend' => ($mail && !$deleted && function_exists('ws_mail_resend_offer')) ? ws_mail_resend_offer($extra['mail'][(int) $row['sender_id']] ?? null, $can_post, $viewer, $row) : 0,
        // The mail its text offers to forward as e-mail (mail_forward.php), 0 for none.
        'mail_forward' => ($mail && !$deleted && function_exists('ws_mail_forward_offer')) ? ws_mail_forward_offer($row, $extra['mail'][(int) $row['sender_id']] ?? null, $viewer) : 0,
        // The mail its text offers to add to the reader's calendar (personal_plan_mail.php), 0 for none.
        'mail_calendar' => ($mail && !$deleted && function_exists('ws_personal_plan_mail_offer'))
            ? ws_personal_plan_mail_offer($row, $extra['mail'][(int) $row['sender_id']] ?? null, $viewer, ws_personal_plans_ready()) : 0,
        // Its invitation card's buttons for this reader (personal_plan_mail.php), '' for none.
        'mail_invite_tools' => ($mail && !$deleted && function_exists('ws_personal_plan_mail_tools_for'))
            ? ws_personal_plan_mail_tools_for($row, $extra['mail'][(int) $row['sender_id']] ?? null, $viewer) : '',
        // Its status and holder, for the same reader (mail_status.php), null for none.
        'mail_state'  => ($mail && !$deleted && function_exists('ws_mail_state_offer'))
            ? ws_mail_state_offer($extra['mail'][(int) $row['sender_id']] ?? null, ws_mail_reply_offer($row, $extra['mail'][(int) $row['sender_id']] ?? null, $can_post), (int) $viewer['id']) : null,
        // Pinegrap AI's reply draft under a conversation's card (mail_triage.php), null for none.
        'mail_draft'  => (!$deleted && function_exists('ws_mail_triage_draft_offer')) ? ws_mail_triage_draft_offer($row, $can_post) : null,
        // The same test as ws_ack_can_request(), from what is known already.
        'ack_can_request' => $can_post && !$deleted && function_exists('ws_acks_ready') && ws_acks_ready()
            && in_array($row['kind'], array('message', 'note', 'decision'), true) && in_array($row['sender_kind'], array('user', 'app'), true)
            && ($mine || ($viewer['role'] < 3)),
        // The tasks this message's checklist became, with their progress.
        'list_tasks'  => $deleted ? array() : ($extra['list_tasks'][$id] ?? array()),
        // The tasks made from the message, each once.
        'made_tasks'  => $deleted ? array() : array_values(array_filter($extra['made_tasks'][$id] ?? array(), function ($task) use ($extra, $id) {
            return !in_array($task['id'], array_column($extra['list_tasks'][$id] ?? array(), 'id'), true);
        })),
        'has_list'    => !$deleted && ws_task_work_ready() && (strpos((string) $row['body'], '[') !== false) && !empty(ws_checklist_items($row['body'])),
        // Every agent the message woke, in the order they were asked; each
        // its newest request's state. null when none.
        'claude'      => (!$deleted && !empty($extra['claude'][$id])) ? array_map(function ($request) use ($viewer, $row) {
            return ws_claude_request_state($viewer, $request, false, $row);
        }, $extra['claude'][$id]) : null,
        'added'       => $deleted ? null : ($extra['added'][$id] ?? null),
        'drafts'      => $deleted ? array() : ($extra['drafts'][$id] ?? array()),
        // The mark on an agent's reply, null for a reader who may not mark
        // it; a job's work card answers its requests but is no reply.
        'feedback'    => ($deleted || isset($extra['assist'][$id])) ? null : ($extra['feedback'][$id] ?? null),
        // A job's proposals are drawn on its work card, not under it.
        'changes'     => ($deleted || isset($extra['assist'][$id])) ? array() : ($extra['changes'][$id] ?? array()),
        'assist'      => $deleted ? null : ($extra['assist'][$id] ?? null),
        'design'      => $deleted ? array() : ($extra['design'][$id] ?? array()),
        'permission'  => $deleted ? null : ($extra['permission'][$id] ?? null),
        'made'        => $deleted ? null : ($extra['made'][$id] ?? null),
        // Mentioned, but not in the channel (see ws_message_mention_invite()).
        'invite'      => $deleted ? array() : ($extra['outside'][$id] ?? array()),
        'note_card'   => ($deleted || !isset($extra['note_cards'][$id])) ? null : $extra['note_cards'][$id] + array(
            // A note of the channel's own in an agent channel: its open link
            // and can_make, as a file's (share_links.php).
            'share' => (($extra['share_links'][$id]['kind'] ?? '') === 'note') ? $extra['share_links'][$id] : null,
        ),
        'note_group_card' => $deleted ? null : ($extra['note_group_cards'][$id] ?? null),
        // A channel table's card: the table as it is now (wtable_card.php).
        'table_card'  => $deleted ? null : ($extra['table_cards'][$id] ?? null),
        // Its tables and checklists that can be shared by link, in their
        // order; empty outside an agent channel and for an agent's answer
        // drawn from another text.
        'text_shares' => ($deleted || $agent || ($tag_card !== '')) ? array() : ($extra['text_shares'][$id] ?? array()),
        'scheduled'   => $deleted ? null : ($extra['scheduled'][$id] ?? null),
        'flow_run'    => $deleted ? null : ($extra['flow_runs'][$id] ?? null),
        'canvas_binding' => $deleted ? null : ($extra['canvas_bindings'][$id] ?? null),
        // The line of an answered agent question: what it shows opened.
        'answer_line' => $deleted ? null : ($extra['answer_lines'][$id]['card'] ?? null),
        'call_back'   => ($deleted || !$can_post) ? null : ($extra['call_backs'][$id] ?? null),
        'conclude_offer' => ($deleted || $past) ? null : ($extra['offers'][$id] ?? null),
        'quotes'      => $deleted ? array() : ($extra['quotes'][$id] ?? array()),
        'forwards'    => $deleted ? array() : ($extra['forwards'][$id] ?? array()),
        'thread'      => $deleted ? null : ($extra['threads'][$id] ?? null),
        'from_thread' => $deleted ? null : ($extra['copies'][$id] ?? null),
        // What the browser needs to fold a run of an application's one-line
        // messages (workspace.js appLineRuns()): set for an application's
        // message only.
        'one_line'    => false,
        'mentions_me' => false,
        // The model that wrote a model assistant's answer, '' for any other.
        'model'       => $deleted ? '' : (string) ($extra['models'][$id] ?? ''),
        // The address of that model's mark, '' for one nobody knows.
        'model_mark'  => '',
    );

    if ($payload['model'] !== '') {
        $payload['model_mark'] = ws_model_mark($payload['model']);
    }

    if (!$deleted && ($row['sender_kind'] === 'app') && !$agent) {
        $line = ws_app_line_flags((string) $row['body'], (int) $viewer['id'], ws_app_line_viewer_departments((int) $viewer['id']));
        $payload['one_line'] = $line['one_line'];
        $payload['mentions_me'] = $line['mentions_me'];
    }

    // The card of its first web address, and whether this reader, its
    // writer, may take it away (link_preview.php); '' and false for none.
    $payload['link_preview'] = (!$deleted && !$agent) ? (string) ($extra['link_previews'][$id] ?? '') : '';
    $payload['can_remove_preview'] = !$past && function_exists('ws_link_preview_can_remove')
        && ws_link_preview_can_remove($viewer, $row, $payload['link_preview'] !== '');

    if (!$deleted && ((int) $row['file_id'] > 0) && empty($extra['words'])) {
        $extension = strtolower((string) pathinfo((string) $row['file_name'], PATHINFO_EXTENSION));
        $stored = isset($extra['file_names']) ? (string) ($extra['file_names'][(int) $row['file_id']] ?? '')
            : (string) db_value("SELECT name FROM files WHERE id = '" . (int) $row['file_id'] . "'");

        if ($stored === '') {
            $payload['file_gone'] = array('name' => (string) $row['file_name']);
        } else {
            $kind = ws_file_kind($row['file_name']);

            // A canvas's picture: shown under its version's address, and
            // drawn here by a member who may write while an agent's version
            // waits for it, or has only the server's picture
            // (assets/js/workspace_canvas_picture.js).
            $canvas = null;

            if (($kind === 'image') && ($extension === 'png') && function_exists('ws_canvas_message_state')) {
                $canvas = isset($extra['canvas_states']) ? ($extra['canvas_states'][(int) $row['file_id']] ?? null) : ws_canvas_message_state((int) $row['file_id']);
            }

            $voice = null;

            if (($kind === 'audio') && function_exists('ws_voice_panel_present')) {
                $voice = isset($extra['voices']) ? ($extra['voices'][(int) $row['file_id']] ?? null) : ws_voice_panel_present((int) $row['file_id']);
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/fn/office.php');

            $payload['file'] = array(
                // The file's own id: a poll option's picture names it.
                'id'       => (int) $row['file_id'],
                'name'     => (string) $row['file_name'],
                'url'      => ws_canvas_picture_url(PATH . encode_url_path($stored), $canvas),
                // A picture's 320 px copy for a tile (the Files tab's
                // gallery); '' for any other file.
                'thumb'    => ($kind === 'image') ? ws_file_thumb_url(ws_canvas_picture_url(PATH . encode_url_path($stored), $canvas)) : '',
                // An MP4's or WebM's frame for the card, a group's tile and
                // the Files tab, where this server reads frames; '' else.
                // Its length in ms once the frame's facts are kept, else 0.
                'frame'    => ($kind === 'video') ? ws_file_frame_url(PATH . encode_url_path($stored), ws_file_frames_read()) : '',
                'length'   => (($kind === 'video') && ws_file_frames_read()) ? ws_file_video_length($stored, (int) $row['file_id']) : 0,
                // The version a browser draws and posts (canvas_picture), 0 for none.
                'canvas_pending' => ($canvas && ($canvas['pending'] || $canvas['server']) && $can_post) ? $canvas['version_no'] : 0,
                // A canvas with a data layer: this browser draws it again
                // from the rows its reader may read (pg_image_editor_data_card_reads()).
                'canvas_data'    => $canvas && !empty($canvas['data']),
                // A canvas with a list of scenes: from two scenes on, the
                // card shows the first with "{n} scenes" and Present, and
                // the Preview its scenes as Slides (workspace_canvas_picture.js).
                'canvas_scenes'  => $canvas && !empty($canvas['scenes']),
                // A person's canvas an agent edited: "Edited by @handle", and
                // Undo for whoever may edit the message (ws_canvas_undo()
                // checks it again).
                'canvas_edit'    => function_exists('ws_canvas_edit_mark') ? ws_canvas_edit_mark($canvas, (string) $row['sender_kind'],
                    !empty($payload['can_edit']) && $can_post) : null,
                // An agent's live page (page_card.php): its card instead of
                // the file line; null for any other file.
                'page'     => (($extension === 'html') && function_exists('ws_page_card'))
                    ? ws_page_card($id, (int) $row['file_id'], $can_post, $viewer, $extra['cards'] ?? null) : null,
                // A canvas with a drawing and a page (canvas_card.php): the
                // joined card instead of either part's own; null otherwise.
                'joined'   => (function_exists('ws_canvas_joined_card') && (!isset($extra['canvas_parts']) || !empty($extra['canvas_parts'][$id]))) ? ws_canvas_joined_card($row, $can_post, !empty($payload['can_edit']), $viewer, $extra) : null,
                'image'    => ($kind === 'image'),
                'kind'     => $kind,
                'ext'      => $extension,
                // A text file opens in the text window; an edited file lists
                // the versions it replaced.
                'text'     => function_exists('ws_file_is_text') && ws_file_is_text($row['file_name']),
                // A Word or Excel file opens in the preview window, read on
                // the server (ws_file_office); a .csv or .tsv too, as a
                // sheet only looked at, beside its text window.
                'office'   => (pg_office_preview_kind($row['file_name']) !== ''),
                'message_id' => (int) $id,
                'versions' => (int) ($extra['versions'][$id] ?? 0),
                // A recording's length, waveform and transcript (voice.php).
                'voice'    => $voice,
                // In an agent channel: the open link to it (its mark, Stop
                // sharing) and can_make (Share by link...); null elsewhere.
                'share'    => (($extra['share_links'][$id]['kind'] ?? '') === 'file') ? $extra['share_links'][$id] : null,
            );
            // Versions in the message's menu, for a canvas with earlier ones
            // (canvas_card.php); null for any other file.
            $payload['file']['canvas_versions'] = function_exists('ws_canvas_versions_offer')
                ? ws_canvas_versions_offer($canvas, $payload['file']['page'], $payload['file']['joined'], (string) $row['sender_kind'], $can_post, !empty($payload['can_edit'])) : null;
        }
    }

    if (!empty($extra['words'])) {
        return $payload;
    }

    if (($row['kind'] === 'task') && isset($task_cards[(int) $row['task_id']])) {
        $payload['task_html'] = $task_cards[(int) $row['task_id']]['html'];
        // "Delete" in the card's menu (ws_task_can_delete()).
        $payload['task_can_delete'] = $task_cards[(int) $row['task_id']]['can_delete'];
    } elseif (($row['kind'] === 'task') && ((int) $row['task_id'] > 0) && !$deleted) {
        // The card of a deleted task says so instead of standing empty.
        $payload['task_html'] = '<div class="ws-task-card ws-task-card-hidden">' . h(ws_task_number($row['task_id']) . ' · ' . lang('This task was deleted.')) . '</div>';
    }

    return $payload;
}

/**
 * Was a message a person's own words: written by a person, not through an
 * OAuth connection (via_client_id), which speaks in their name as a tool
 * does. Pure.
 *
 * @param array|null $message ws_messages row
 * @return bool
 */
function ws_message_by_person($message)
{
    return is_array($message) && ((string) ($message['sender_kind'] ?? '') === 'user') && ((int) ($message['via_client_id'] ?? 0) === 0);
}

/**
 * The names of the OAuth clients messages were written through, read once.
 *
 * @param array[] $rows ws_messages rows
 * @return string[] by oauth_clients id
 */
function ws_message_via_names($rows)
{
    static $cache = array();

    $ids = array();

    foreach ((array) $rows as $row) {
        $id = (int) ($row['via_client_id'] ?? 0);

        if (($id > 0) && !isset($cache[$id])) {
            $ids[$id] = $id;
        }
    }

    if (!empty($ids)) {
        foreach ($ids as $id) {
            $cache[$id] = '';
        }

        foreach ((array) db_items("SELECT id, name FROM oauth_clients WHERE id IN ('" . implode("', '", $ids) . "')") as $client) {
            $cache[(int) $client['id']] = (string) $client['name'];
        }
    }

    $out = array();

    foreach ((array) $rows as $row) {
        $id = (int) ($row['via_client_id'] ?? 0);

        if ($id > 0) {
            $out[$id] = $cache[$id] ?? '';
        }
    }

    return $out;
}

/**
 * The sender of an application's message that came through an OAuth
 * connection: the client's own name, since every client writes through one
 * application. A registered agent keeps its own.
 *
 * @param array      $row    ws_messages row
 * @param array|null $sender ws_app_sender()
 * @return array|null
 */
function ws_message_client_sender($row, $sender)
{
    $client = (int) ($row['via_client_id'] ?? 0);

    return (($client > 0) && is_array($sender) && empty($sender['agent']) && function_exists('ws_proposal_sender')) ? ws_proposal_sender($sender, 'oauth:' . $client) : $sender;
}

/**
 * Who a notice says wrote a person's message: the person and, for one that
 * came through an OAuth connection, the client.
 *
 * @param array $row ws_messages row
 * @return string
 */
function ws_message_person_writer($row)
{
    $name = ws_person_name((int) $row['sender_id']);
    $client = (int) ($row['via_client_id'] ?? 0);

    return ($client > 0) ? lang(array('string' => '{var:1} via {var:2}', 'vars' => array($name, ws_proposal_own_name('oauth:' . $client) ?: lang('OAuth connection')))) : $name;
}

/**
 * How an application that wrote into a channel is shown: its own name, marked
 * as an integration, so nobody mistakes it for a colleague. A line a deleted
 * agent wrote is shown under that agent's name (deleted_agents.php), which
 * only the line's time tells.
 *
 * @param int $app_id
 * @param int $at     created_at of what it wrote, 0 for the application today
 * @return array
 */
function ws_app_sender($app_id, $at = 0)
{
    static $cache = array();
    static $plain = array();

    // The application Claude works through writes as Claude.
    if (!isset($cache[$app_id]) && function_exists('ws_claude_config') && ((int) $app_id > 0) && ((int) $app_id === (int) ws_claude_config()['app_id'])) {
        $cache[$app_id] = array(
            'id'       => 0,
            'app_id'   => (int) $app_id,
            'name'     => 'Claude',
            'username' => '',
            'role'     => 3,
            'title'    => lang('AI assistant'),
            'presence' => 'offline',
            'app'      => true,
            'claude'   => true,
        ) + ws_agent_face(array('kind' => 'claude'));
    }

    // The application Pinegrap AI writes through writes as Pinegrap AI
    // (ai.php).
    if (!isset($cache[$app_id]) && function_exists('ws_ai_is_app') && ws_ai_is_app($app_id)) {
        $cache[$app_id] = array(
            'id'       => 0,
            'app_id'   => (int) $app_id,
            'name'     => 'Pinegrap AI',
            'username' => '',
            'role'     => 3,
            'title'    => lang('AI assistant'),
            'presence' => 'offline',
            'app'      => true,
        ) + ws_agent_face(array('kind' => 'ai'));
    }

    if (!isset($cache[$app_id])) {
        $name = (string) db_value("SELECT name FROM api_apps WHERE id = '" . (int) $app_id . "'");

        $cache[$app_id] = array(
            'id'       => 0,
            'app_id'   => (int) $app_id,
            'name'     => lang(array('string' => '{var:1} (application)', 'vars' => (($name !== '') ? $name : lang('Application')))),
            'username' => '',
            'role'     => 3,
            'title'    => lang('Integration'),
            'avatar'   => function_exists('pg_initials_avatar_url')
                ? pg_initials_avatar_url(pg_initials(($name !== '') ? $name : 'App', ''), 'contact', 'app' . (int) $app_id)
                : PATH . SOFTWARE_DIRECTORY . '/assets/images/person1.png',
            'avatar_kind' => 'contact',
            'presence' => 'offline',
            'app'      => true,
            // A registered agent (ws_agents: an app agent or a model
            // assistant) answers people: its lines never fold.
            'agent'    => ws_app_is_agent($app_id),
        ) + (function_exists('pg_avatar_letters') ? pg_avatar_letters(pg_initials(($name !== '') ? $name : 'App', ''), 'app' . (int) $app_id) : array());

        // A registered agent has its hexagon, any other application its
        // letters.
        if ($cache[$app_id]['agent']) {
            $face = ws_agent_face_of_app((array) db_items("SELECT * FROM ws_agents
                WHERE app_id = '" . (int) $app_id . "' AND kind IN ('app', 'model')
                ORDER BY status <> 'active', id"));

            $plain[$app_id] = array('agent' => false) + $cache[$app_id];
            $cache[$app_id] = (array) $face + $cache[$app_id];
        }
    }

    if (((int) $at > 0) && empty($cache[$app_id]['claude']) && empty($cache[$app_id]['ai'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/deleted_agents.php');
        $line = ws_agent_deleted_line($app_id, $at);

        if (is_array($line)) {
            return ws_agent_deleted_sender($app_id, $line);
        }

        // Written between two agents of it: the application's own.
        if ($line === 'app') {
            return $plain[$app_id] ?? $cache[$app_id];
        }
    }

    return $cache[$app_id];
}

/**
 * Whether an application writes as a registered agent (ws_agents, any kind:
 * an app agent or a model assistant).
 *
 * @param int $app_id
 * @return bool
 */
function ws_app_is_agent($app_id)
{
    if (((int) $app_id <= 0) || !function_exists('ws_agents_ready') || !ws_agents_ready()) {
        return false;
    }

    return (bool) db_value("SELECT id FROM ws_agents WHERE app_id = '" . (int) $app_id . "' LIMIT 1");
}

/**
 * The departments the reader is in, read once per request, for
 * ws_app_line_flags().
 *
 * @param int $user_id
 * @return int[]
 */
function ws_app_line_viewer_departments($user_id)
{
    static $cache = array();

    if (!isset($cache[$user_id])) {
        $cache[$user_id] = function_exists('ws_user_department_ids') ? ws_user_department_ids($user_id) : array();
    }

    return $cache[$user_id];
}

/**
 * Whether an application's message body is a single line, and whether it
 * mentions the reader by name or through one of their departments. Pure.
 *
 * @param string $body
 * @param int    $viewer_id
 * @param int[]  $department_ids the reader's departments
 * @return array one_line, mentions_me
 */
function ws_app_line_flags($body, $viewer_id, $department_ids)
{
    $body = trim(str_replace("\r", '', (string) $body));
    $mentions = false;

    if (preg_match_all('/<@(user|dept):([0-9]{1,10})>/', $body, $matches, PREG_SET_ORDER)) {
        foreach ($matches as $match) {
            if ((($match[1] === 'user') && ((int) $match[2] === (int) $viewer_id))
                || (($match[1] === 'dept') && in_array((int) $match[2], array_map('intval', (array) $department_ids), true))) {
                $mentions = true;
                break;
            }
        }
    }

    return array(
        'one_line'    => ($body !== '') && (strpos($body, "\n") === false),
        'mentions_me' => $mentions,
    );
}

/**
 * The senders a list of message rows names, read once for the whole list:
 * the people (user senders and the team's writers of mail answers) and the
 * mails (ws_mail_items_map()).
 *
 * @param array[] $rows ws_messages rows
 * @return array array(people, mail), for ws_message_row_sender()
 */
function ws_message_rows_senders($rows)
{
    $mail = function_exists('ws_mail_items_map') ? ws_mail_items_map($rows) : array();
    $ids = array();

    foreach ((array) $rows as $row) {
        if ((string) $row['sender_kind'] === 'user') {
            $ids[] = (int) $row['sender_id'];
        }
    }

    foreach ($mail as $item) {
        if (((string) ($item['direction'] ?? 'in') === 'out') && ((int) $item['user_id'] > 0)) {
            $ids[] = (int) $item['user_id'];
        }
    }

    return array(ws_people(array_unique($ids)), $mail);
}

/**
 * Who wrote a message row where it is listed outside its channel (pinned
 * bar, Ctrl+K, Home): a person, an application, a guest of a room or the
 * sender of a mail (an answer the team sent: its writer).
 *
 * @param array $row    ws_messages row
 * @param array $people ws_message_rows_senders() people
 * @param array $mail   ws_message_rows_senders() mail
 * @return array|null
 */
function ws_message_row_sender($row, $people, $mail = array())
{
    $id = (int) $row['sender_id'];

    switch ((string) $row['sender_kind']) {
        case 'user':
            return $people[$id] ?? null;
        case 'app':
            return ws_app_sender($id, (int) ($row['created_at'] ?? 0));
        case 'guest':
            return function_exists('ws_guest_sender') ? ws_guest_sender($id) : null;
        case 'mail':
            // The card a retention rule left names no mail.
            $mail += array(0 => array('from_email' => '', 'from_name' => lang('Customer')));
            return function_exists('ws_mail_sender') ? ws_mail_sender($mail[$id] ?? null, $people) : null;
    }

    return null;
}

/**
 * A line the system writes into a channel: who created it, who joined, which
 * task was finished.
 *
 * @param int    $channel_id
 * @param string $body
 * @param int    $task_id
 * @return int the message id
 */
function ws_message_system($channel_id, $body, $task_id = 0)
{
    $now = time();

    db("INSERT INTO ws_messages (channel_id, sender_kind, sender_id, kind, body, task_id, created_at)
        VALUES ('" . (int) $channel_id . "', 'system', 0, 'system', '" . e($body) . "', '" . (int) $task_id . "', '" . $now . "')");

    $message_id = (int) mysqli_insert_id(db::$con);

    if ($message_id > 0) {
        db("UPDATE ws_channels SET last_message_id = '" . $message_id . "', last_message_at = '" . $now . "'
            WHERE id = '" . (int) $channel_id . "'");
    }

    return $message_id;
}

/** The most messages a person writes by hand in a minute. */
define('WS_MESSAGES_A_MINUTE', 20);

/** How many of the newest ids a count of the last moments looks at first. */
define('WS_MESSAGES_LOOK_BACK', 1000);

/**
 * The tag ws_messages.asked_place keeps for a message nobody typed: a flow, a
 * scheduled action or a clock wrote it in the person's name. What a flow's box
 * wrote names its flow behind it, unattended:<flow id>
 * (ws_message_unattended_tag()). No place of a talk reads like either
 * (ws_talk_place_parse()), so no screen shows it.
 */
define('WS_MESSAGE_UNATTENDED', 'unattended');

/**
 * Can a message say that nobody typed it? Not before the update that adds
 * the column.
 *
 * @return bool
 */
function ws_message_unattended_ready()
{
    return pg_schema_has('ws_messages', 'asked_place');
}

/**
 * The flow whose box is at work in this request, 0 for none: the messages
 * written meanwhile are the flow's. Given an id it takes that flow and answers
 * the one before it, which the caller gives back when the box is done.
 *
 * @param int|null $flow_id null only asks
 * @return int
 */
function ws_flow_writing($flow_id = null)
{
    static $writing = 0;

    $was = $writing;

    if ($flow_id !== null) {
        $writing = max(0, (int) $flow_id);
    }

    return $was;
}

/**
 * Is what is written now the site's own for a press on a card: a change
 * applied, a note's card, a Word file. The person typed none of it, so it is
 * neither held to how fast they write nor counted. Given a value it takes
 * that and answers the one before it, which the caller gives back.
 *
 * @param bool|null $on null only asks
 * @return bool
 */
function ws_message_pressed($on = null)
{
    static $pressed = false;

    $was = $pressed;

    if ($on !== null) {
        $pressed = (bool) $on;
    }

    return $was;
}

/**
 * The tag of a message nobody typed: with the flow that wrote it, whoever it
 * is written as; '' for a message of a person or of an application on its own.
 *
 * @param array $options of ws_message_send(): unattended, flow_id
 * @param int   $app_id  the application it is written as, 0 for the person
 * @return string
 */
function ws_message_unattended_tag($options, $app_id)
{
    if (!ws_message_unattended_ready()) {
        return '';
    }

    $flow_id = ((int) ($options['flow_id'] ?? 0) > 0) ? (int) $options['flow_id'] : ws_flow_writing();

    if ($flow_id > 0) {
        return WS_MESSAGE_UNATTENDED . ':' . $flow_id;
    }

    return (((int) $app_id === 0) && (!empty($options['unattended']) || ws_message_pressed())) ? WS_MESSAGE_UNATTENDED : '';
}

/**
 * An id every message written after a moment stands above, so that a count of
 * the last moments reads the newest rows by the primary key and costs the same
 * however old the Workspace is; ws_messages has no key on its time. Ids rise
 * with the time: the look goes back from the newest id, further each time,
 * until it meets a stretch of rows that are all older. A stretch, not one row,
 * since two requests may write in the other order than they took their time.
 *
 * @param int $since
 * @return int 0 for the whole table
 */
function ws_messages_floor($since)
{
    $newest = (int) db_value("SELECT MAX(id) FROM ws_messages");

    for ($back = WS_MESSAGES_LOOK_BACK; $back < $newest; $back *= 2) {
        $floor = $newest - $back;
        $last = (int) db_value("SELECT MAX(created_at) FROM ws_messages WHERE id > '" . ($floor - 100) . "' AND id <= '" . $floor . "'");

        // 0 for a stretch of ids without a row, which says nothing.
        if (($last > 0) && ($last <= (int) $since)) {
            return $floor;
        }
    }

    return 0;
}

/**
 * How many messages this person wrote by hand in the last minute. Files sent
 * together count once, by their group's head, so a large send is not cut off
 * midway; what a flow or a scheduled action wrote in their name is left out.
 *
 * @param int      $user_id
 * @param int|null $now     the moment, null for this one
 * @return int
 */
function ws_messages_typed_lately($user_id, $now = null)
{
    $since = (($now === null) ? time() : (int) $now) - 60;

    return (int) db_value("SELECT COUNT(*) FROM ws_messages
        WHERE id > '" . ws_messages_floor($since) . "' AND created_at > '" . $since . "' AND sender_kind = 'user' AND sender_id = '" . (int) $user_id . "'"
        . (ws_message_unattended_ready() ? " AND asked_place NOT LIKE '" . WS_MESSAGE_UNATTENDED . "%'" : '')
        . ws_file_group_counted_sql());
}

/**
 * How many messages a flow wrote in the last hour, by the tag each carries
 * (ws_message_unattended_tag()): those of its boxes tried again and of its
 * runs swept since as well.
 *
 * @param int      $flow_id
 * @param int|null $now     the moment, null for this one
 * @return int
 */
function ws_messages_of_flow_lately($flow_id, $now = null)
{
    if (((int) $flow_id <= 0) || !ws_message_unattended_ready()) {
        return 0;
    }

    $since = (($now === null) ? time() : (int) $now) - 3600;

    return (int) db_value("SELECT COUNT(*) FROM ws_messages
        WHERE id > '" . ws_messages_floor($since) . "' AND created_at > '" . $since . "' AND asked_place = '" . WS_MESSAGE_UNATTENDED . ':' . (int) $flow_id . "'");
}

/**
 * Is this person writing too fast? Twenty messages a minute is more than
 * anyone types; beyond it is a stuck key or a script.
 *
 * @param int      $user_id
 * @param int|null $now     the moment, null for this one
 * @return bool
 */
function ws_rate_limited($user_id, $now = null)
{
    return ws_messages_typed_lately($user_id, $now) >= WS_MESSAGES_A_MINUTE;
}

/**
 * Whether this message may be written: the checks of ws_message_send(), made
 * on their own so that the API's dry run meets the same refusals.
 *
 * @param array  $viewer
 * @param array  $channel
 * @param string $body
 * @param array  $options as for ws_message_send()
 * @return array ok, error, body (the text as it would be stored)
 */
function ws_message_send_check($viewer, $channel, $body, $options = array())
{
    if (!ws_can_post_channel($viewer, $channel)) {
        return array('ok' => false, 'error' => lang('You cannot post in that channel.'));
    }

    // A mention typed by hand becomes the tag a pick writes (refs.php).
    $body = ws_mentions_typed_channel(ws_tokens_normalise(trim((string) $body)), $channel);
    $file_id = (int) ($options['file_id'] ?? 0);

    // A forward may carry the messages alone, without words of its own.
    if (($body === '') && ($file_id <= 0) && ((int) ($options['task_id'] ?? 0) <= 0) && ((int) ($options['forwards'] ?? 0) <= 0)) {
        return array('ok' => false, 'error' => lang('The message is empty.'));
    }

    if (mb_strlen($body) > WS_MESSAGE_MAX) {
        return array('ok' => false, 'error' => lang(array('string' => 'A message can be at most {var:1} characters long.', 'vars' => WS_MESSAGE_MAX)));
    }

    if (((int) ($options['app_id'] ?? 0) === 0) && empty($options['unattended']) && !ws_message_pressed() && ws_rate_limited($viewer['id'])) {
        return array('ok' => false, 'error' => lang('You are sending messages too quickly. Please wait a moment.'));
    }

    return array('ok' => true, 'error' => '', 'body' => $body);
}

/**
 * Why a message cannot be answered in a channel, from its row: it is not one
 * of the channel's own (a discussion's own messages for a discussion), it was
 * deleted, or it is in an earlier version of the conversation (eras.php).
 * Pure: the row and the floor are read by ws_message_parent_check().
 *
 * @param array|null $parent     ws_messages row, null when there is none
 * @param int        $channel_id the channel or discussion the answer goes to
 * @param int        $floor      ws_channel_floor() of that channel
 * @return string '' when it may be answered, else the refusal
 */
function ws_message_parent_refusal($parent, $channel_id, $floor)
{
    if (!is_array($parent) || ((int) $parent['channel_id'] !== (int) $channel_id) || ((int) $parent['deleted_at'] > 0)) {
        return lang('That message could not be found.');
    }

    if ((int) $parent['id'] <= (int) $floor) {
        return lang('This message is in an earlier version of the conversation, which is kept as it was.');
    }

    return '';
}

/**
 * Whether a file posted into a channel may answer a message there
 * (parent_id): the external API's upload refuses with it before its dry run
 * stops, and the panel's upload (ws_attach) posts the file without the parent
 * rather than lose a recording. ws_message_send() itself only keeps a parent
 * of another channel out.
 *
 * @param array $channel
 * @param int   $parent_id 0 for none
 * @return string '' when it may (or when none is given), else the refusal
 */
function ws_message_parent_check($channel, $parent_id)
{
    if ((int) $parent_id <= 0) {
        return '';
    }

    return ws_message_parent_refusal(ws_message((int) $parent_id), (int) $channel['id'], ws_channel_floor($channel['id']));
}

/**
 * Writes a message into a channel and tells the people it mentions.
 *
 * @param array  $viewer
 * @param array  $channel
 * @param string $body
 * @param array  $options kind (message | note | decision | task), task_id, file_id,
 *                        file_name, parent_id, app_id (written by an API application
 *                        acting for $viewer), via_client_id (a person's message
 *                        written through that OAuth client, app_id 0),
 *                        file_group (the head a file joins, checked by
 *                        ws_file_group_head(): written into the group, no
 *                        mention, ring or application notice of its own),
 *                        asked_place (in a talk with an assistant: where the
 *                        line was asked, ws_talk_place_for()),
 *                        unattended (nobody typed it: a flow, a scheduled
 *                        action or a clock writes it in $viewer's name; the
 *                        brake on typing neither stops nor counts it. Set by
 *                        that code alone, never from a request),
 *                        flow_id (the flow whose job writes it, where no box
 *                        of the flow is at work: ws_flow_writing()),
 *                        closes (the request this message answers, closed
 *                        with it or not at all: ws_answer_write(); a refusal
 *                        then carries its code)
 * @return array ok, error, message_id, apps_unread (the tags of the applications
 *               it mentions that may not read the channel, for the writer),
 *               apps_untold (the tags of those not told for another cause)
 */
function ws_message_send($viewer, $channel, $body, $options = array())
{
    $checked = ws_message_send_check($viewer, $channel, $body, $options);

    if (!$checked['ok']) {
        return array('ok' => false, 'error' => $checked['error'], 'message_id' => 0);
    }

    $body = $checked['body'];
    $file_id = (int) ($options['file_id'] ?? 0);
    $app_id = (int) ($options['app_id'] ?? 0);
    $kind = (string) ($options['kind'] ?? 'message');

    if (!in_array($kind, array('message', 'note', 'decision', 'task'), true)) {
        $kind = 'message';
    }

    // Writing in a public channel is joining it - for a person, not for the
    // owner of an application that wrote in their name.
    if (($app_id === 0) && ($channel['kind'] === 'public') && !ws_channel_membership($channel['id'], $viewer['id'])) {
        ws_channel_join($viewer, $channel);
    }

    $parent_id = (int) ($options['parent_id'] ?? 0);

    if (($parent_id > 0) && ((int) db_value("SELECT channel_id FROM ws_messages WHERE id = '" . $parent_id . "'") !== (int) $channel['id'])) {
        $parent_id = 0;
    }

    $now = time();
    $marked = in_array($kind, array('note', 'decision'), true);
    // An application posting a decision marks it as itself, never as the
    // person it acts for (channel_memory.php).
    $app_mark = $marked && ($app_id > 0) && ws_marks_kind_ready();
    // The OAuth client it came through: the "via" badge of a person's
    // message, the name an application's is shown under.
    $via = (int) ($options['via_client_id'] ?? 0);
    $via = (($via === 0) && function_exists('ws_api_connection_client')) ? ws_api_connection_client($app_id) : $via;
    $via = (($via > 0) && function_exists('ws_claude_sessions_ready') && ws_claude_sessions_ready()) ? $via : 0;

    // A file joining a group (a head ws_file_group_head() checked) is
    // written into it; it sends no notice of its own.
    $group = (((int) ($options['file_group'] ?? 0) > 0) && ($file_id > 0) && ws_file_group_ready()) ? (int) $options['file_group'] : 0;

    // Where a line of a talk with an assistant was asked: a tag the server
    // built (ws_talk_place_for(), assistant_talk_ask.php).
    $place = (ws_channel_is_assistant_talk($channel) && function_exists('ws_talk_place_clean')) ? ws_talk_place_clean($options['asked_place'] ?? '') : '';

    $unattended = ws_message_unattended_tag($options, $app_id);
    $place = ($unattended !== '') ? $unattended : $place;

    $insert = "INSERT INTO ws_messages (channel_id, parent_id, sender_kind, sender_id, kind, body, task_id, file_id, file_name,
            marked_by, marked_at, created_at" . ($app_mark ? ', marked_by_kind' : '') . (($via > 0) ? ', via_client_id' : '') . (($group > 0) ? ', file_group' : '') . (($place !== '') ? ', asked_place' : '') . ")
        VALUES (
            '" . (int) $channel['id'] . "',
            '" . $parent_id . "',
            '" . (($app_id > 0) ? 'app' : 'user') . "',
            '" . (($app_id > 0) ? $app_id : (int) $viewer['id']) . "',
            '" . $kind . "',
            '" . e($body) . "',
            '" . (int) ($options['task_id'] ?? 0) . "',
            '" . $file_id . "',
            '" . e(mb_substr((string) ($options['file_name'] ?? ''), 0, 255)) . "',
            '" . ($marked ? ($app_mark ? $app_id : (int) $viewer['id']) : 0) . "',
            '" . ($marked ? $now : 0) . "',
            '" . $now . "'" . ($app_mark ? ", 'app'" : '') . (($via > 0) ? ", '" . $via . "'" : '') . (($group > 0) ? ", '" . $group . "'" : '') . (($place !== '') ? ", '" . e($place) . "'" : '') . ")";

    if (isset($options['closes'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_write.php');
        $written = ws_answer_write($insert, $options['closes']);

        if (!$written['ok']) {
            return $written;
        }

        $message_id = $written['message_id'];
    } else {
        db($insert);
        $message_id = (int) mysqli_insert_id(db::$con);
    }

    if ($message_id <= 0) {
        return array('ok' => false, 'error' => lang('The message could not be saved.'), 'message_id' => 0);
    }

    // An answer to several: the first is the parent, the others are kept in
    // their order - messages of the same channel only.
    if (($parent_id > 0) && !empty($options['quote_ids']) && function_exists('ws_message_quotes_store')) {
        $quoted = array_map('intval', (array) db_values("SELECT id FROM ws_messages
            WHERE channel_id = '" . (int) $channel['id'] . "' AND deleted_at = 0
            AND id IN (" . implode(',', array_merge(array(0), array_slice(array_map('intval', (array) $options['quote_ids']), 0, WS_FORWARD_MAX))) . ")"));
        $ordered = array_values(array_filter(array_map('intval', (array) $options['quote_ids']), function ($id) use ($quoted, $parent_id) {
            return ($id !== $parent_id) && in_array($id, $quoted, true);
        }));

        ws_message_quotes_store($message_id, $ordered);
    }

    db("UPDATE ws_channels SET last_message_id = '" . $message_id . "', last_message_at = '" . $now . "'
        WHERE id = '" . (int) $channel['id'] . "'");

    if ($app_id === 0) {
        ws_channel_mark_read($channel['id'], $viewer['id'], $message_id);
    }

    $tokens = ws_tokens($body);
    ws_refs_store('message', $message_id, $channel['id'], $tokens);

    // Its first web address waits for the general job (link_preview.php).
    if (function_exists('ws_link_preview_message_sent')) {
        ws_link_preview_message_sent($message_id, $channel['id'], $body);
    }

    // Its titled blocks, to be found and pulled elsewhere (blocks.php).
    if (function_exists('ws_blocks_index') && (strpos($body, ':::') !== false)) {
        ws_blocks_index('message', $message_id, $body, ($app_id > 0) ? 0 : (int) $viewer['id'], (int) $channel['id']);
    }
    // A line of a direct message tells the other person as a mention does:
    // by their notify choice, quiet hours and status (direct.php).
    $notice_tokens = (function_exists('ws_channel_is_direct') && ws_channel_is_direct($channel))
        ? ws_direct_notice_tokens($tokens, ws_direct_other_id($channel, (int) $viewer['id'])) : $tokens;

    // The people @herkes rang, which an application's write is told
    // (ws_everyone_app_notice()).
    $everyone_rung = 0;

    if ($group === 0) {
        $everyone_rung = ws_message_notify_mentions($viewer, $channel, $message_id, $notice_tokens, $app_id, ws_message_everyone($body));
    }

    // An application asking with a checklist rings the people it asks
    // (interact.php).
    if (($group === 0) && ($app_id > 0) && function_exists('ws_question_ring') && ws_checklist_asks($body)) {
        ws_question_ring($channel, $message_id, $tokens);
    }

    // A decision, a note or a task card of a discussion goes into its
    // channel too, and the bar under the message it talks over counts the
    // new one (threads.php).
    if ($channel['kind'] === 'thread') {
        if (in_array($kind, array('decision', 'note', 'task'), true)) {
            ws_thread_copy_sync($message_id);
        }

        $thread = ws_thread($channel['id']);

        if ($thread) {
            ws_message_touch((int) $thread['message_id']);
        }
    }

    // Announced for public channels only: a webhook receiver is not a member
    // of anything, and a private channel's words must not leave the site
    // through a subscription its members never agreed to. A message tag
    // reads as its number alone: resolved with the writer's right it would
    // carry the words of a private channel the writer reads.
    if ($channel['kind'] === 'public') {
        pg_announce('workspace.message.created', array(
            'id'          => $message_id,
            'channel_id'  => (int) $channel['id'],
            'channel'     => (string) $channel['name'],
            'sender_id'   => ($app_id > 0) ? 0 : (int) $viewer['id'],
            'app_id'      => $app_id,
            'kind'        => $kind,
            'text'        => ws_plain_text($viewer, $body, null, false, true),
            'task_id'     => (int) ($options['task_id'] ?? 0),
            // The group of files it joins: the group's first message; 0 for
            // a message alone or a group's first file (ws_file_groups.php).
            'file_group'  => $group,
        ));
    }

    // An application it mentions hears it through its own subscriptions,
    // in any channel it may read; the writer alone learns which were not told.
    $apps = ($group === 0) ? ws_message_tell_apps($channel, $message_id, $tokens) : array('unread' => array(), 'untold' => array());

    return array('ok' => true, 'error' => '', 'message_id' => $message_id, 'apps_unread' => $apps['unread'], 'apps_untold' => $apps['untold'], 'everyone_rung' => $everyone_rung);
}

/**
 * After a person's message was written: the assistants it asks get the
 * request queued - Claude (claude.php), an MCP server that answers its alias
 * on its own (mcp_agent.php), otherwise Pinegrap AI (ai.php), which also
 * answers an alias with that server's tools. Each one checks whether it may
 * be asked in the channel and leaves a line saying why not when it may not.
 * In a discussion the last agent asked by name is followed, and a person's
 * message that asks nobody and mentions nobody asks it (threads.php,
 * ws_thread_follow_ask()). Nothing is started here; the caller carries the
 * queue on.
 *
 * @param array  $viewer
 * @param array  $channel
 * @param int    $message_id
 * @param string $body as written
 * @param array  $skip request values asked already by the same save (an
 *                     approval's agents, ws_approval_agents_ask()): agent:<id>,
 *                     model:<id>, claude, ai; none of them is asked again
 * @param array  $held ai, claude: assistants whose request waits for the
 *                     writer's "Remember / Do not remember" card
 *                     (ws_talk_channel_hold()); not asked, and not followed
 *                     by this line in a discussion
 * @return array claude, agent, ai: whether a request was queued for each;
 *               agents: the registry agents woken (agent:<id>, model:<id>),
 *               the followed one included; models: a model agent among
 *               them, carried on as ai is; off, only while the writer may
 *               not use the assistants: ws_assistants_off_line()
 */
function ws_message_ask_assistants($viewer, $channel, $message_id, $body, $skip = array(), $held = array())
{
    $body = ws_tokens_normalise(trim((string) $body));
    $held = array_values(array_intersect(array('claude', 'ai'), (array) $held));
    $skip = ws_message_ask_skip(array_merge((array) $skip, $held));

    // A line of a talk with an assistant asks that assistant alone, with no
    // name written; a name of another one asks nobody (assistant_talk_ask.php).
    if (function_exists('ws_talk_ask') && ws_channel_is_assistant_talk($channel)) {
        return ws_talk_ask($viewer, $channel, $message_id, $body, $skip);
    }

    // "May use assistants" switched off for the writer
    // (ws_user_may_use_assistants()): Claude and Pinegrap AI are neither
    // asked nor followed in a discussion and no request is queued. The
    // message stays as written; the answer carries, under off, the line only
    // the writer sees naming the assistants it named.
    $off = '';

    if (((int) ($viewer['id'] ?? 0) > 0) && !ws_user_may_use_assistants($viewer)) {
        $skip['claude'] = true;
        $skip['ai'] = true;
        $off = ws_assistants_off_line(array(
            'claude' => function_exists('ws_claude_asked') && ws_claude_asked($body),
            'ai'     => function_exists('ws_ai_asked') && ws_ai_asked($body),
        ));
    }

    // A reply under an assistant's work card is the job's (a decider's while
    // it waits is a further instruction, assist_answers.php), not a request
    // to Pinegrap AI unless it asks it by name.
    if (function_exists('ws_assist_reply_after_send') && ws_assist_reply_after_send($viewer, $channel, $message_id, $body) && !ws_ai_asked($body)) {
        $skip['ai'] = true;
    }

    // The asker's own reply under a question an assistant works on goes into
    // that work and asks it nothing more (assistant_channel_added.php).
    if ((int) (ws_message($message_id)['parent_id'] ?? 0) > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_channel_added.php');

        foreach (ws_channel_added_join($viewer, $channel, $message_id, $body, array_merge($skip['agents'], array_keys(array_filter(array('claude' => $skip['claude'], 'ai' => $skip['ai']))))) as $joined) {
            if (($joined === 'claude') || ($joined === 'ai')) {
                $skip[$joined] = true;
            } else {
                $skip['agents'][] = $joined;
            }
        }
    }

    $follows = ws_channel_is_thread($channel) && function_exists('ws_thread_follow_ready') && ws_thread_follow_ready();

    // The agents it asks by name, or by answering one of their answers:
    // the last of them is followed from now on.
    $named = $follows ? ws_thread_agents_asked($body, $message_id, $channel) : array();

    $claude = !$skip['claude'] && function_exists('ws_claude_after_send') && ws_claude_after_send($viewer, $channel, $message_id, $body);
    $agent = function_exists('ws_mcp_agent_after_send') ? ws_mcp_agent_after_send($viewer, $channel, $message_id, $body) : null;

    // A message written to an agent's alias is the agent's alone.
    $ai = ($agent === null) && !$skip['ai'] && function_exists('ws_ai_after_send') && ws_ai_after_send($viewer, $channel, $message_id, $body);

    // The registry's agents the channel lets this message wake
    // (agent_queue.php): a model agent is answered by the site's own loop.
    $woken = function_exists('ws_agent_after_send') ? ws_agent_after_send($viewer, $channel, $message_id, $body, '', false, array('skip' => $skip['agents'])) : array();

    if ($follows) {
        $decision = ws_thread_follow_line($channel, $message_id, $body, $named, $held);

        // An agent this message woke or the same save asked already is not
        // asked twice.
        $asked = array_merge($woken, $skip['agents'], array_keys(array_filter(array('claude' => $skip['claude'], 'ai' => $skip['ai']))));
        $ask = in_array($decision['ask'], $asked, true) ? '' : $decision['ask'];
        $kind = ($ask !== '') ? ws_thread_follow_ask($viewer, $channel, $message_id, $body, $ask) : '';
        $claude = $claude || ($kind === 'claude');
        $ai = $ai || ($kind === 'ai');
        $agent = ($kind === 'agent') ? true : $agent;

        if (ws_thread_follow_is_registry($kind)) {
            $woken[] = $kind;
        }
    }

    // A person's @herkes in a discussion that woke nobody says why
    // (everyone_hint.php).
    if (function_exists('ws_everyone_hint_after') && ws_message_everyone($body)) {
        ws_everyone_hint_after($channel, ws_message_by_person(ws_message($message_id)), $body, $woken);
    }

    $models = !empty(array_filter($woken, function ($value) {
        return strpos($value, 'model:') === 0;
    }));

    // Asked in a discussion: its channel's message says so.
    if (($claude || $ai) && ws_channel_is_thread($channel)) {
        ws_thread_assistant_asked($channel, $claude ? 'claude' : 'ai');
    }

    $asked = array('claude' => $claude, 'agent' => ($agent === true), 'ai' => $ai, 'agents' => $woken, 'models' => $models);

    return ($off !== '') ? $asked + array('off' => $off) : $asked;
}

/**
 * The line only the writer sees under a message that named an assistant
 * while "May use assistants" is off for them: the assistants it named, by
 * name; '' when it named none. Pure.
 *
 * @param array $named claude, ai: whether the message named each
 * @return string
 */
function ws_assistants_off_line($named)
{
    $names = array();

    foreach (array('claude' => 'Claude', 'ai' => 'Pinegrap AI') as $key => $name) {
        if (!empty($named[$key])) {
            $names[] = $name;
        }
    }

    if (empty($names)) {
        return '';
    }

    if (count($names) === 1) {
        return lang(array('string' => 'Assistants are switched off for your account, so {var:1} was not asked.', 'vars' => $names[0]));
    }

    return lang(array('string' => 'Assistants are switched off for your account, so {var:1} and {var:2} were not asked.', 'vars' => $names));
}

/**
 * The request values a save asked already, split the way
 * ws_message_ask_assistants() asks: Claude, Pinegrap AI and the registry's
 * agents (agent:<id>, model:<id>), each once. Pure.
 *
 * @param mixed $skip string[]
 * @return array claude, ai: bool; agents: string[]
 */
function ws_message_ask_skip($skip)
{
    $out = array('claude' => false, 'ai' => false, 'agents' => array());

    foreach ((array) $skip as $value) {
        if (!is_string($value) || ($value === '')) {
            continue;
        }

        if (($value === 'claude') || ($value === 'ai')) {
            $out[$value] = true;
        } elseif (!in_array($value, $out['agents'], true)) {
            $out['agents'][] = $value;
        }
    }

    return $out;
}

/**
 * The tags of a text that can ask an assistant or wake an agent: an
 * application's tag (<@app:N>) and an @word (an agent's handle, @ai,
 * @claude, an MCP server's alias), each once, in the order written. An
 * @word is kept lower-case, so a tag written again in other letters is the
 * same tag. Pure.
 *
 * @param string $text
 * @return string[]
 */
function ws_message_tags($text)
{
    $out = array();

    if (!preg_match_all('/<@app:[0-9]{1,10}>|(?<![\w@.<-])@[\p{L}\p{N}_][\p{L}\p{N}_-]*/u', (string) $text, $matches)) {
        return $out;
    }

    foreach ($matches[0] as $tag) {
        $tag = (strpos($tag, '<') === 0) ? $tag : mb_strtolower($tag);

        if (!in_array($tag, $out, true)) {
            $out[] = $tag;
        }
    }

    return $out;
}

/**
 * The tags the new text of an item has that its old text had not, as a
 * text of tags alone ('' for none): what an edit, or an item asked again,
 * asks. A tag that stays asks nobody again. Pure.
 *
 * @param string $old the text before ('' for a new item)
 * @param string $new the text now
 * @return string the added tags, one space apart
 */
function ws_message_tags_added($old, $new)
{
    return implode(' ', array_values(array_diff(ws_message_tags($new), ws_message_tags($old))));
}

/**
 * Who an item's words ask as: a person, whose tags ask Claude, Pinegrap AI,
 * an MCP server and the registry's agents; or an application (written with
 * its key or through an OAuth connection), whose tags wake only the
 * registry's agents (agent_queue.php). Pure.
 *
 * @param int $app_id        the writing application, 0 for none
 * @param int $via_client_id the OAuth client written through, 0 for none
 * @return bool an application wrote it
 */
function ws_message_by_app($app_id, $via_client_id = 0)
{
    return ((int) $app_id > 0) || ((int) $via_client_id > 0);
}

/**
 * After an item that carries its text in a message was written (a message
 * with a file, a note, a decision): its tags ask as a text message's do.
 *
 * @param array  $viewer
 * @param array  $channel
 * @param int    $message_id
 * @param string $body   as written
 * @param bool   $by_app ws_message_by_app()
 * @param array  $skip   values asked already by the same save
 *                       (ws_message_ask_assistants())
 * @return array ws_message_ask_assistants()'s shape
 */
function ws_message_ask_written($viewer, $channel, $message_id, $body, $by_app = false, $skip = array())
{
    // An application asks no agent to approve (ws_approval_agents_allowed()),
    // so its path has nothing to skip.
    if ($by_app) {
        return function_exists('ws_agent_after_app_send') ? ws_agent_after_app_send($viewer, $channel, $message_id, $body) : ws_message_asked_none();
    }

    return ws_message_ask_assistants($viewer, $channel, $message_id, $body, $skip);
}

/**
 * An item written with no writing box to carry the requests on (/note,
 * /decision, a meeting's decisions, a forward's comment, an approval
 * request, a status update, a check-in question, a template's texts, a
 * flow's "Post a message"): its tags ask as a message's do; Claude's run
 * starts here, the screens showing the message carry Pinegrap AI and an
 * MCP agent on.
 *
 * @param array  $viewer
 * @param array  $channel
 * @param int    $message_id
 * @param string $body   as written
 * @param bool   $by_app ws_message_by_app()
 * @param array  $skip   values asked already by the same save (an
 *                       approval's agents): not asked again
 * @return array ws_message_ask_assistants()'s shape
 */
function ws_message_ask_noted($viewer, $channel, $message_id, $body, $by_app = false, $skip = array())
{
    $asked = ws_message_ask_written($viewer, $channel, $message_id, $body, $by_app, $skip);

    // Claude asked by the same save still needs its run started here.
    if ((!empty($asked['claude']) || ws_message_ask_skip($skip)['claude']) && function_exists('ws_claude_dispatch')) {
        ws_claude_dispatch();
    }

    return $asked;
}

/**
 * Nobody asked: ws_message_ask_assistants()'s shape. Pure.
 *
 * @return array
 */
function ws_message_asked_none()
{
    return array('claude' => false, 'agent' => false, 'ai' => false, 'agents' => array(), 'models' => false);
}

/**
 * After an item's text changed (an edit): only the tags it newly adds ask,
 * by name alone. An answer to an assistant's answer, a followed discussion
 * and an agent's all, prefix and replies rules asked when it was written,
 * not again. The brakes stay (ws_agent_after_send()).
 *
 * @param array  $viewer
 * @param array  $channel
 * @param int    $message_id the message the request hangs on
 * @param string $old        the text before
 * @param string $new        the text now
 * @param bool   $by_app     ws_message_by_app()
 * @return array ws_message_ask_assistants()'s shape
 */
function ws_message_ask_added($viewer, $channel, $message_id, $old, $new, $by_app = false)
{
    // Both texts with their typed mentions as tags, so a typed @handle the
    // old text had asks nobody again as <@app:N>.
    $added = ws_message_tags_added(ws_mentions_typed_channel(ws_tokens_normalise((string) $old), $channel), ws_mentions_typed_channel(ws_tokens_normalise((string) $new), $channel));
    $asked = ws_message_asked_none();

    // A talk's line asked its assistant when it was written; a name added
    // later asks nobody (assistant_talk_ask.php).
    if (($added === '') || ws_channel_is_assistant_talk($channel)) {
        return $asked;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_channel_added.php');
    $waits = ws_message_ask_skip(ws_channel_added_waits($message_id));

    $asked['agents'] = function_exists('ws_agent_after_send') ? ws_agent_after_send($viewer, $channel, $message_id, $added, '', true, array('skip' => $waits['agents'])) : array();
    $asked['models'] = !empty(array_filter($asked['agents'], function ($value) {
        return strpos($value, 'model:') === 0;
    }));

    // Claude, Pinegrap AI and the MCP aliases stay a person's to ask.
    if ($by_app) {
        return $asked;
    }

    // An edit that adds a person's @herkes in a discussion and wakes nobody
    // says why, as a send does (everyone_hint.php).
    if (function_exists('ws_everyone_hint_after')) {
        ws_everyone_hint_after($channel, true, $added, $asked['agents']);
    }

    $asked['claude'] = !$waits['claude'] && function_exists('ws_claude_asked') && ws_claude_asked($added) && ws_claude_after_send($viewer, $channel, $message_id, $added);

    // Without a message id only an alias written counts, not an answer.
    $server = function_exists('ws_mcp_ask_server') ? ws_mcp_ask_server($added, 0) : null;
    $agent = ($server && function_exists('ws_mcp_agent_after_send')) ? ws_mcp_agent_after_send($viewer, $channel, $message_id, $added) : null;
    $asked['agent'] = ($agent === true);
    $asked['ai'] = ($agent === null) && !$waits['ai'] && function_exists('ws_ai_asked') && ($server || ws_ai_asked($added)) && ws_ai_after_send($viewer, $channel, $message_id, $added);

    if (($asked['claude'] || $asked['ai']) && ws_channel_is_thread($channel)) {
        ws_thread_assistant_asked($channel, $asked['claude'] ? 'claude' : 'ai');
    }

    return $asked;
}

/**
 * Whether a tag outside a message's body (a poll, a check-in answer, a
 * forwarded copy, a task, a task note, a shared note, a table cell) may
 * wake: only in an agent channel, only when the channel's owner or a
 * manager wrote it, never in a canvas. A tag in a message's body wakes as
 * before, for every team member in every channel. Pure.
 *
 * @param bool $agent_channel the channel's agent switch is on
 * @param bool $manages       the writer is the channel's owner or a manager
 * @param bool $in_canvas     the text is a canvas's
 * @return bool
 */
function ws_message_item_tags_may($agent_channel, $manages, $in_canvas = false)
{
    return $agent_channel && $manages && !$in_canvas;
}

/**
 * The writer's check for a tag outside a message's body: the channel's
 * agent switch on and the writer its owner or a manager
 * (ws_can_manage_channel()). A discussion follows its channel.
 *
 * @param array $viewer    the writer (a person, or an application's owner)
 * @param array $channel
 * @param bool  $in_canvas the text is a canvas's
 * @return bool
 */
function ws_message_item_tags_writer($viewer, $channel, $in_canvas = false)
{
    if (!is_array($channel) || !function_exists('ws_agent_channel_ready') || !ws_agent_channel_ready()) {
        return false;
    }

    $home = ws_channel_is_thread($channel) ? ws_thread_parent_channel($channel) : $channel;

    return is_array($home) && ws_message_item_tags_may(ws_agent_channel_is($home), ws_can_manage_channel($viewer, $home), $in_canvas);
}

/**
 * After a text outside a message's body was written or changed: its added
 * tags ask by name alone (ws_message_ask_added()), hung on the item's
 * message, when the writer's check lets them (ws_message_item_tags_writer()).
 * Claude's run starts here; the screens showing the message carry Pinegrap
 * AI and an MCP agent on.
 *
 * @param array  $viewer
 * @param array  $channel    the channel of the message
 * @param int    $message_id the item's message (poll, check-in, forward, task card)
 * @param string $old        the text before ('' for a new item)
 * @param string $new        the text now
 * @param bool   $by_app     ws_message_by_app()
 * @param bool   $assistants false: the registry's agents alone (a task note,
 *                           whose Claude, AI and MCP go through delegation.php)
 * @param bool   $as_message the text is a message's own, whose tags ask
 *                           whoever wrote it (a poll's question,
 *                           ws_poll_ask_tags())
 * @return array ws_message_ask_assistants()'s shape
 */
function ws_message_ask_item($viewer, $channel, $message_id, $old, $new, $by_app = false, $assistants = true, $as_message = false)
{
    if (((int) $message_id <= 0) || (!$as_message && !ws_message_item_tags_writer($viewer, $channel))) {
        return ws_message_asked_none();
    }

    $asked = ws_message_ask_added($viewer, $channel, $message_id, $old, $new, $by_app || !$assistants);

    if (!empty($asked['claude']) && function_exists('ws_claude_dispatch')) {
        ws_claude_dispatch();
    }

    return $asked;
}

/**
 * The text around the tags of an item, for the brief: the paragraphs that
 * name one of them (the whole text when none does), cut to $cap characters
 * around the first tag. Pure.
 *
 * @param string $text the item's text (a note's body, a row's cells)
 * @param string $tags ws_message_tags_added(): tags one space apart
 * @param int    $cap
 * @return string
 */
function ws_item_tag_excerpt($text, $tags, $cap = 2000)
{
    $text = trim((string) $text);
    $want = ws_message_tags((string) $tags);
    $kept = array();

    foreach (preg_split('/\n\s*\n/', $text) as $paragraph) {
        if (array_intersect($want, ws_message_tags($paragraph))) {
            $kept[] = trim($paragraph);
        }
    }

    $out = empty($kept) ? $text : implode("\n\n", $kept);

    if (mb_strlen($out) <= $cap) {
        return $out;
    }

    $first = empty($want) ? false : mb_stripos($out, $want[0]);
    $start = ($first === false) ? 0 : max(0, min($first - (int) ($cap / 2), mb_strlen($out) - $cap));

    return mb_substr($out, $start, $cap);
}

/**
 * What an agent tagged outside a message is told of the item, in English as
 * the rest of the brief: what it is and its name, where the tag sits, the
 * text around it, who wrote it, the route that reads it whole, and where the
 * answer goes. Pure.
 *
 * @param array $item kind (note, table, task), name, where, text, writer,
 *                    route, under (card, line)
 * @return string[]
 */
function ws_item_brief_lines($item)
{
    $kinds = array('note' => 'a shared note', 'table' => 'a table cell', 'task' => 'a task');
    $kind = $kinds[(string) ($item['kind'] ?? '')] ?? 'an item of the channel';
    $where = trim((string) ($item['where'] ?? ''));
    $lines = array();

    $lines[] = 'You were tagged in ' . $kind . ', not in a message: "' . (string) ($item['name'] ?? '') . '"' . (($where !== '') ? ', ' . $where : '') . '.';
    $lines[] = 'Written by ' . (string) ($item['writer'] ?? '') . '. The text around the tag:';
    $lines[] = pg_ai_data_block('item', (string) ($item['text'] ?? ''));

    if ((string) ($item['route'] ?? '') !== '') {
        $lines[] = 'Read the whole of it with ' . (string) $item['route'] . '.';
    }

    $lines[] = (($item['under'] ?? '') === 'card')
        ? 'Your answer goes under that card in the channel.'
        : 'Your answer goes under that line in the channel.';

    return $lines;
}

/**
 * The ai_state a request made by a tag outside a message carries. Pure.
 *
 * @param array $item ws_item_brief_lines()'s shape
 * @return string JSON
 */
function ws_item_request_state($item)
{
    return (string) json_encode(array('item' => $item), JSON_UNESCAPED_UNICODE);
}

/**
 * The item a request was made for, or null for any other request. Pure.
 *
 * @param array $row ws_ai_requests: ai_state
 * @return array|null
 */
function ws_item_of($row)
{
    $state = json_decode((string) ($row['ai_state'] ?? ''), true);

    return (is_array($state) && isset($state['item']) && is_array($state['item'])) ? $state['item'] : null;
}

/**
 * Asks the channel's agents a tag outside a message names, by name alone,
 * hung on $message_id, with the item told in the brief. Only the registry's
 * agents: Claude, Pinegrap AI and the MCP aliases are asked from messages.
 * The writer's check is the caller's (ws_message_item_tags_writer()).
 *
 * @param array    $viewer the writer
 * @param array    $channel
 * @param int      $message_id the card or the line
 * @param string   $added ws_message_tags_added()
 * @param array    $item  ws_item_brief_lines()'s shape
 * @param string[] $skip  agent values the same save asked already
 * @return string[] the agent values asked
 */
function ws_item_ask($viewer, $channel, $message_id, $added, $item, $skip = array())
{
    if (($added === '') || ((int) $message_id <= 0) || !function_exists('ws_agent_after_send')) {
        return array();
    }

    return ws_agent_after_send($viewer, $channel, $message_id, $added, '', true, array('state' => ws_item_request_state($item), 'skip' => $skip));
}

/**
 * The channel's agents the added tags name, by name alone, as handles:
 * whether a line is worth writing at all.
 *
 * @param array  $channel
 * @param string $added ws_message_tags_added()
 * @return string[] @handles
 */
function ws_item_agents_named($channel, $added)
{
    if (($added === '') || !function_exists('ws_agent_reach_rows') || !ws_agents_ready()) {
        return array();
    }

    $named = array();

    foreach (ws_agent_reach_rows($channel) as $row) {
        if (ws_agent_wake_matches($row, $added, false, true)) {
            $named[] = '@' . (string) $row['handle'];
        }
    }

    return array_values(array_unique($named));
}

/**
 * An item with no message of its own in its channel (a table cell, a task
 * with no card): one system line per save that adds tags, naming the
 * writer, the tagged agents and where the tag sits, without the item's
 * words; the request hangs on the line, asked as the writer. The line
 * itself asks nobody. The writer's check is the caller's.
 *
 * @param array  $viewer
 * @param array  $channel
 * @param string $added ws_message_tags_added()
 * @param array  $item  ws_item_brief_lines()'s shape, under line
 * @param string $place where the tag sits, translated ("table X, row #4, column Y")
 * @return string[] the agent values asked
 */
function ws_item_ask_line($viewer, $channel, $added, $item, $place)
{
    $named = ws_item_agents_named($channel, $added);

    if (empty($named)) {
        return array();
    }

    $line = ws_message_system((int) $channel['id'], lang(array(
        'string' => '{var:1} named {var:2} in {var:3}.',
        'vars'   => array('<@user:' . (int) $viewer['id'] . '>', implode(', ', $named), $place),
    )));

    return ws_item_ask($viewer, $channel, $line, $added, array('under' => 'line') + $item);
}

/**
 * May this person bring others into the channel? Anyone who may write in a
 * public channel; only its members in a private one.
 *
 * @param array $viewer
 * @param array $channel
 * @return bool
 */
function ws_channel_can_invite($viewer, $channel)
{
    return ws_can_post_channel($viewer, $channel)
        && (($channel['kind'] === 'public') || (bool) ws_channel_membership($channel['id'], $viewer['id']));
}

/**
 * The colleagues a message mentions by name who are not in its channel, for
 * somebody who could bring them in. In a private channel the mention has not
 * reached them at all.
 *
 * @param array      $viewer
 * @param array      $message
 * @param array|null $inside  ws_message_mentions_inside() of the messages this
 *                            one is among, when the caller read it; null asks
 *                            each person's membership
 * @return int[]
 */
function ws_message_mentions_outside($viewer, $message, $inside = null)
{
    $channel = ws_channel($message['channel_id']);

    if (!$channel || !empty($channel['archived_at']) || !ws_channel_can_invite($viewer, $channel)) {
        return array();
    }

    $out = array();

    foreach (ws_tokens($message['body']) as $token) {
        $user_id = (int) $token['id'];

        if (($token['type'] !== 'user') || ($user_id === (int) $viewer['id']) || isset($out[$user_id])) {
            continue;
        }

        $is_inside = is_array($inside) ? isset($inside[(int) $channel['id']][$user_id]) : (bool) ws_channel_membership($channel['id'], $user_id);

        if (ws_is_team_member($user_id) && !$is_inside) {
            $out[$user_id] = $user_id;
        }
    }

    return array_values($out);
}

/**
 * Which of the people some messages mention are in the channel each message
 * is in, in one query.
 *
 * @param array[] $messages ws_messages rows
 * @return array channel id => (user id => true)
 */
function ws_message_mentions_inside($messages)
{
    $channels = array();
    $people = array();
    $out = array();

    foreach ((array) $messages as $message) {
        foreach (ws_tokens($message['body']) as $token) {
            if (($token['type'] === 'user') && ((int) $token['id'] > 0)) {
                $channels[(int) $message['channel_id']] = (int) $message['channel_id'];
                $people[(int) $token['id']] = (int) $token['id'];
            }
        }
    }

    if (!empty($people)) {
        foreach ((array) db_items("SELECT channel_id, user_id FROM ws_channel_members
            WHERE channel_id IN (" . implode(',', $channels) . ") AND user_id IN (" . implode(',', $people) . ")") as $row) {
            $out[(int) $row['channel_id']][(int) $row['user_id']] = true;
        }
    }

    return $out;
}

/**
 * Everything bringing a message's mentioned people in is checked against
 * before anything is written, shared by the panel and the external API (its
 * dry run included): a message not deleted in a channel the person reads and
 * may invite into, and who of the people it mentions are outside it.
 *
 * @param array      $viewer
 * @param array      $message
 * @param int[]|null $user_ids some of them only; null for all
 * @return array ok, error, forbidden, channel, user_ids (the ones to bring in)
 */
function ws_message_mention_invite_check($viewer, $message, $user_ids = null)
{
    $channel = ws_channel($message['channel_id']);

    if (!$channel || ((int) $message['deleted_at'] > 0) || !ws_can_read_channel($viewer, $channel)) {
        return array('ok' => false, 'error' => lang('That message could not be found.'), 'forbidden' => false, 'channel' => null, 'user_ids' => array());
    }

    if (!ws_channel_can_invite($viewer, $channel)) {
        return array('ok' => false, 'error' => lang('Access denied.'), 'forbidden' => true, 'channel' => $channel, 'user_ids' => array());
    }

    $outside = ws_message_mentions_outside($viewer, $message);

    if ($user_ids !== null) {
        $outside = array_values(array_intersect($outside, array_map('intval', (array) $user_ids)));
    }

    return array('ok' => true, 'error' => '', 'forbidden' => false, 'channel' => $channel, 'user_ids' => $outside);
}

/**
 * The people a message's tags mention, as ws_message_notify_mentions() rings
 * them: a person, a department's people, with @herkes the room's members;
 * each once, by id. Pure.
 *
 * @param array $tokens       ws_tokens() rows
 * @param bool  $everyone     the text says @herkes (ws_message_everyone())
 * @param array $dept_members department id => its people's ids
 * @param int[] $member_ids   the room's members, read with @herkes
 * @return int[] ascending
 */
function ws_message_mention_people($tokens, $everyone, $dept_members, $member_ids)
{
    $people = array();

    foreach ((array) $tokens as $token) {
        if (($token['type'] ?? '') === 'user') {
            $people[(int) $token['id']] = true;
        } elseif (($token['type'] ?? '') === 'dept') {
            foreach ((array) ($dept_members[(int) $token['id']] ?? array()) as $user_id) {
                $people[(int) $user_id] = true;
            }
        }
    }

    if ($everyone) {
        foreach ((array) $member_ids as $user_id) {
            $people[(int) $user_id] = true;
        }
    }

    unset($people[0]);
    $ids = array_keys($people);
    sort($ids);

    return $ids;
}

/**
 * The people an edit no longer mentions. Pure.
 *
 * @param int[] $before ws_message_mention_people() of the old text
 * @param int[] $after  of the new text
 * @return int[]
 */
function ws_message_mentions_dropped($before, $after)
{
    return array_values(array_diff(array_map('intval', (array) $before), array_map('intval', (array) $after)));
}

/**
 * The people a text mentions in a channel (ws_message_mention_people()),
 * with the departments and the room's members read for it.
 *
 * @param array  $tokens ws_tokens() rows
 * @param string $text
 * @param array  $channel
 * @return int[]
 */
function ws_message_mention_people_of($tokens, $text, $channel)
{
    $depts = array();

    foreach ((array) $tokens as $token) {
        if (($token['type'] ?? '') === 'dept') {
            $depts[(int) $token['id']] = ws_department_member_ids($token['id']);
        }
    }

    $everyone = ws_message_everyone($text);
    $members = $everyone ? (array) db_values("SELECT user_id FROM ws_channel_members WHERE channel_id = '" . (int) $channel['id'] . "'") : array();

    return ws_message_mention_people($tokens, $everyone, $depts, $members);
}

/**
 * Of the people a message mentioned before an edit, those it has told: their
 * mention line is there, read or not. A tag the edit adds that names them
 * another way (@herkes, their department, by name after either) is not news
 * to them, nor is @herkes to the other person of a direct message. Somebody
 * named before who got no line (the channel silenced, not in it yet) is not
 * among them.
 *
 * @param int   $message_id
 * @param int[] $before     ws_message_mention_people_of() of the old text
 * @return int[]
 */
function ws_message_mentions_told($message_id, $before)
{
    $before = array_filter(array_map('intval', (array) $before));

    if (empty($before)) {
        return array();
    }

    return array_map('intval', (array) db_values("SELECT DISTINCT user_id FROM ws_inbox
        WHERE user_id IN (" . implode(',', $before) . ") AND kind = 'mention' AND message_id = '" . (int) $message_id . "'"));
}

/**
 * Brings the people a message mentions into its channel, and hands them the
 * mention they could not have had while they were outside it.
 *
 * @param array      $viewer
 * @param array      $message
 * @param int[]|null $user_ids some of them only; null for all
 * @return array ok, error, added (ids)
 */
function ws_message_mention_invite($viewer, $message, $user_ids = null)
{
    $checked = ws_message_mention_invite_check($viewer, $message, $user_ids);

    if (!$checked['ok']) {
        return array('ok' => false, 'error' => $checked['error'], 'added' => array());
    }

    $channel = $checked['channel'];
    $outside = $checked['user_ids'];

    if (empty($outside)) {
        return array('ok' => true, 'error' => '', 'added' => array());
    }

    $added = ws_channel_add_members($viewer, $channel, $outside);
    $channel = ws_channel($channel['id']);

    foreach ($added as $user_id) {
        ws_notify($user_id, 'mention', array(
            'channel_id' => $channel['id'],
            'message_id' => $message['id'],
            'actor_id'   => ($message['sender_kind'] === 'user') ? (int) $message['sender_id'] : 0,
        ));
    }

    ws_message_touch($message['id']);

    return array('ok' => true, 'error' => '', 'added' => $added);
}

/**
 * Does a text mention everyone in the room: @herkes or @everyone as a
 * word, in any case, as an agent's handle is matched. Pure.
 *
 * @param string $text
 * @return bool
 */
function ws_message_everyone($text)
{
    return (bool) preg_match('/(^|[^\w@.-])@(herkes|everyone)(?![\w-])/iu', (string) $text);
}

/**
 * Is a mention line written to one person: a team member (a guest of a
 * room never is) who may read the channel and, unless @herkes named them,
 * has not silenced it completely. Pure.
 *
 * @param bool   $team     a team member
 * @param bool   $reads    may read the channel
 * @param string $notify   their notify level in the channel ('' for no membership)
 * @param bool   $everyone only @herkes named them
 * @return bool
 */
function ws_mention_line_due($team, $reads, $notify, $everyone)
{
    return $team && $reads && ($everyone || ((string) $notify !== 'none'));
}

/**
 * Tells the people a message mentions - by name, through their department
 * or, with @herkes, as every member of the channel - provided they can read
 * the channel it is in and, unless @herkes named them, have not silenced it
 * completely (ws_mention_line_due()). One line each.
 *
 * @param array $viewer
 * @param array $channel
 * @param int   $message_id
 * @param array $tokens
 * @param int   $app_id   the writing application, 0 for a person
 * @param bool  $everyone the message mentions everyone (ws_message_everyone())
 * @param int[] $told     the people this message has told already, by an edit
 * @return int the people given a line only because @herkes named them
 */
function ws_message_notify_mentions($viewer, $channel, $message_id, $tokens, $app_id = 0, $everyone = false, $told = array())
{
    $people = array();

    foreach ($tokens as $token) {
        if ($token['type'] === 'user') {
            $people[(int) $token['id']] = false;
        } elseif ($token['type'] === 'dept') {
            foreach (ws_department_member_ids($token['id']) as $user_id) {
                $people[(int) $user_id] = false;
            }
        }
    }

    // @herkes: every member of the room, a discussion's people in a
    // discussion; a named member is rung once, as one of everyone.
    if ($everyone) {
        foreach ((array) db_values("SELECT user_id FROM ws_channel_members WHERE channel_id = '" . (int) $channel['id'] . "'") as $user_id) {
            $people[(int) $user_id] = true;
        }
    }

    // Nobody is told about their own words. An application's message is not
    // its owner's: Claude answering the administrator who owns its key still
    // tells them.
    if ((int) $app_id === 0) {
        unset($people[(int) $viewer['id']]);
    }

    foreach ((array) $told as $user_id) {
        unset($people[(int) $user_id]);
    }

    $rung = 0;

    foreach ($people as $user_id => $by_everyone) {
        if (!ws_is_team_member($user_id)) {
            continue;
        }

        $membership = ws_channel_membership($channel['id'], $user_id);

        if (!ws_mention_line_due(true, ws_can_read_channel(ws_rights_for_id($user_id), $channel), $membership ? (string) $membership['notify'] : '', $by_everyone)) {
            continue;
        }

        ws_notify($user_id, 'mention', array(
            'channel_id' => $channel['id'],
            'message_id' => $message_id,
            'actor_id'   => ((int) $app_id > 0) ? 0 : $viewer['id'],
        ));

        $rung += $by_everyone ? 1 : 0;
    }

    return $rung;
}

/**
 * The applications a message's tags mention (<@app:N>), each once, in the
 * order they first appear. A tag written with # mentions nobody.
 *
 * @param array $tokens ws_tokens() rows
 * @return int[]
 */
function ws_mentioned_app_ids($tokens)
{
    $ids = array();

    foreach ((array) $tokens as $token) {
        $id = (int) ($token['id'] ?? 0);

        if ((($token['sigil'] ?? '') === '@') && (($token['type'] ?? '') === 'app') && ($id > 0) && !in_array($id, $ids, true)) {
            $ids[] = $id;
        }
    }

    return $ids;
}

/**
 * The applications a message tells that they were mentioned: the ones its
 * tags mention, less the application that wrote it - its own words never
 * call it, so an answer that repeats its tag does not start it again - and
 * less the assistants that answer their mentions inside the site (Claude
 * and Pinegrap AI, ws_message_ask_assistants()). One application mentioning
 * another is heard; the event says which application wrote it.
 *
 * @param array $tokens        ws_tokens() rows
 * @param int   $writer_app_id the application that wrote the message, 0 for a person
 * @param int[] $assistant_ids the applications Claude and Pinegrap AI write through, 0 for one not set up
 * @return int[]
 */
function ws_app_mention_audience($tokens, $writer_app_id, $assistant_ids)
{
    $leave_out = array_map('intval', (array) $assistant_ids);
    $leave_out[] = (int) $writer_app_id;

    return array_values(array_filter(ws_mentioned_app_ids($tokens), function ($id) use ($leave_out) {
        return !in_array($id, $leave_out, true);
    }));
}

/**
 * Does an application hear its mentions at all: it is active, its key has
 * not run out, its owner is not disabled or deleted (the API refuses such a
 * key, api_authenticate(); api_app_hooks_blocked()) and it
 * may read the workspace (workspace:read, or workspace:write, which includes
 * it), so a channel's words never reach an integration that could not read
 * them through the API. Its owner must also read the channel
 * (ws_app_reads_channel()).
 *
 * @param array    $app api_apps row: the columns of api_app_state_columns(), scopes (the list as stored)
 * @param int|null $now the moment the key's end is compared with; now when null
 * @return bool
 */
function ws_app_hears_mentions($app, $now = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/api/app_access.php');

    if (api_app_hooks_blocked($app, ($now === null) ? time() : (int) $now) !== '') {
        return false;
    }

    $scopes = json_decode((string) ($app['scopes'] ?? ''), true);

    return is_array($scopes) && (in_array('workspace:read', $scopes, true) || in_array('workspace:write', $scopes, true));
}

/**
 * May an application read the channel the way the API lets it
 * (ws_api_channel_or_404()): with its owner's reach - a public channel, and
 * a private channel, a guest's room or a discussion the owner is in. Never
 * through inspection: a private channel an administrator opened for
 * inspection is open in that person's session alone and the API keeps no
 * session, so the owner is asked as somebody who cannot inspect (the role
 * decides nothing else in ws_can_read_channel()).
 *
 * @param array|null $reader  ws_viewer() of the application's owner, null when there is none
 * @param array      $channel
 * @return bool
 */
function ws_app_reads_channel($reader, $channel)
{
    return is_array($reader) && ws_can_read_channel(array('role' => 3) + $reader, $channel);
}

/**
 * Who an assistant's words go into a channel through - Claude's
 * (api_claude.php) and Pinegrap AI's (ai.php): the owner of its application
 * where that person may write, otherwise the person who asked, while they
 * still may. Being asked is the invitation: somebody who asks an assistant in
 * a discussion, or in a private channel that lets it be asked, brings it in
 * for that request, so the owner of its application need not be in the room.
 * The words stay the application's own message; the reader only answers
 * whether they may be written there. A disabled account is neither of the
 * two: nothing is written in its name. Never through inspection: the work is
 * carried on by whichever screen asks for it, and a private channel an
 * administrator opened for inspection in that session must not let anybody
 * in, so each is asked the way an application's reader is
 * (ws_app_reads_channel()). Whether the assistant may be asked there at all
 * is the caller's question (ws_claude_channel_allowed(),
 * ws_ai_channel_allowed()).
 *
 * @param array|null $owner   ws_viewer() of the application's owner, null when there is none
 * @param array|null $asker   ws_viewer() of the person who asked, null when they are gone
 * @param array      $channel the channel or discussion the request was asked in
 * @return array|null the reader to write through, null when neither may write there
 */
function ws_assistant_writer($owner, $asker, $channel)
{
    $owner = (is_array($owner) && pg_user_id_is_disabled((int) ($owner['id'] ?? 0))) ? null : $owner;
    $asker = (is_array($asker) && pg_user_id_is_disabled((int) ($asker['id'] ?? 0))) ? null : $asker;

    // A talk with an assistant is answered through its one person alone
    // (assistant_talk_ask.php).
    if (function_exists('ws_talk_answer_writer') && ws_channel_is_assistant_talk($channel)) {
        return ws_talk_answer_writer($asker, $channel);
    }

    foreach (array($owner, $asker) as $reader) {
        if (is_array($reader) && is_array($channel) && ws_can_post_channel(array('role' => 3) + $reader, $channel)) {
            return $reader;
        }
    }

    return null;
}

/**
 * What workspace.app.mentioned carries: the message the way
 * workspace.message.created has it, where it was written - for a discussion
 * also the channel and the message it is about - and the application it
 * mentions. channel_id is where an answer goes
 * (POST /workspace/channels/{channel_id}/messages).
 *
 * @param array      $message ws_messages row
 * @param array      $channel the channel or discussion it was written in
 * @param array|null $thread  ws_threads row of a discussion, null in a channel
 * @param int        $app_id  the application mentioned
 * @param string     $text    the words as the application's owner reads them
 * @param bool       $edited  an edit added the mention
 * @return array
 */
function ws_app_mention_payload($message, $channel, $thread, $app_id, $text, $edited = false)
{
    $by_app = ((string) $message['sender_kind'] === 'app');

    return array(
        'id'               => (int) $message['id'],
        'channel_id'       => (int) $channel['id'],
        'channel'          => (string) $channel['name'],
        'channel_kind'     => (string) $channel['kind'],
        'thread'           => is_array($thread) ? array('channel_id' => (int) $thread['parent_channel_id'], 'message_id' => (int) $thread['message_id']) : null,
        'parent_id'        => (int) $message['parent_id'],
        'sender_id'        => $by_app ? 0 : (int) $message['sender_id'],
        'app_id'           => $by_app ? (int) $message['sender_id'] : 0,
        'mentioned_app_id' => (int) $app_id,
        'kind'             => (string) $message['kind'],
        'text'             => (string) $text,
        'body'             => (string) $message['body'],
        'task_id'          => (int) $message['task_id'],
        'edited'           => (bool) $edited,
    );
}

/**
 * Tells the applications a message mentions (<@app:N>) through their own
 * webhook subscriptions (workspace.app.mentioned), so a service outside the
 * site can answer in the channel with POST /workspace/channels/{id}/messages
 * and the site holds none of its code.
 *
 * Each application once per message: for the tags of a new message, or the
 * ones an edit adds. Only where it may read the channel
 * (ws_app_hears_mentions(), ws_app_reads_channel()); anywhere else nothing
 * is sent - not the words, not that the channel exists or who wrote in it -
 * and the application could not answer there either. The words go as its
 * owner reads them, so a record tag says no more than the owner may see.
 * Which applications are left out: ws_app_mention_audience(). The queue
 * sends the event to the mentioned application's subscriptions alone
 * (ws_webhook_event_app_id()).
 *
 * @param array $channel    the channel or discussion the message is in
 * @param int   $message_id
 * @param array $tokens     ws_tokens() of the tags to tell about
 * The writer is told which applications were left out, because they may
 * not read the channel (ws_app_mention_unread()) or for any other cause
 * (ws_app_mention_untold()): the line is theirs alone, and the application
 * learns nothing. An application counts as told when the queue took the
 * event for a subscription of its own, the answer the @ list gives before
 * (ws_app_mention_reached()).
 *
 * @param bool  $edited     an edit added them
 * @return array told: the applications an event was queued for;
 *               unread: the tags (@handle) of those that may not read the channel;
 *               untold: the tags of those not told for another cause
 */
function ws_message_tell_apps($channel, $message_id, $tokens, $edited = false)
{
    $none = array('told' => array(), 'unread' => array(), 'untold' => array());

    // Nearly every message mentions no application: settled without a query.
    if (empty(ws_mentioned_app_ids($tokens)) || !function_exists('pg_announce')) {
        return $none;
    }

    $message = ws_message($message_id);

    if (!$message || ((int) $message['deleted_at'] > 0)) {
        return $none;
    }

    $assistants = array(
        function_exists('ws_claude_config') ? (int) ws_claude_config()['app_id'] : 0,
        function_exists('ws_ai_config') ? (int) ws_ai_config()['app_id'] : 0,
    );

    $ids = ws_app_mention_audience($tokens, ((string) $message['sender_kind'] === 'app') ? (int) $message['sender_id'] : 0, $assistants);

    if (empty($ids)) {
        return $none;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/api/app_access.php');

    $apps = db_items("SELECT api_apps.id, api_apps.name, api_apps.owner_user_id, api_apps.scopes, " . api_app_state_columns() . "
        FROM api_apps" . api_app_state_join() . "
        WHERE api_apps.id IN (" . implode(',', $ids) . ")", 'id');
    $thread = ws_channel_is_thread($channel) ? ws_thread($channel['id']) : null;
    $told = array();
    $hears = array();
    $reads = array();

    foreach ($ids as $app_id) {
        $hears[$app_id] = isset($apps[$app_id]) && ws_app_hears_mentions($apps[$app_id]);

        if (!$hears[$app_id]) {
            continue;
        }

        $owner = pg_load_user_row((int) $apps[$app_id]['owner_user_id']);
        $reader = is_array($owner) ? ws_viewer_of_app(ws_viewer($owner), $apps[$app_id]) : null;
        $reads[$app_id] = ws_app_reads_channel($reader, $channel);

        if (!$reads[$app_id]) {
            continue;
        }

        // Announced whether or not it is subscribed: the site's own
        // listeners hear it too. The count is of the queued subscriptions.
        if (pg_announce('workspace.app.mentioned', ws_app_mention_payload($message, $channel, $thread, $app_id, ws_plain_text($reader, $message['body']), $edited)) > 0) {
            $told[] = $app_id;
        }
    }

    // A registry agent the channel allows (in a discussion, the channel it
    // is about too) is reached through the registry (agent_queue.php),
    // whatever its owner reads.
    $allowed = (function_exists('ws_agent_reach_rows') && function_exists('ws_agents_ready') && ws_agents_ready())
        ? array_column(ws_agent_reach_rows($channel), 'app_id')
        : array();
    $unread = ws_app_mention_unread($ids, $hears, $reads, $allowed);

    $untold = ws_app_mention_untold($ids, $told, $unread, $allowed);

    if (empty($unread) && empty($untold)) {
        return array('told' => $told) + $none;
    }

    $taken = function_exists('ws_mcp_servers') ? array_column(ws_mcp_servers(), 'alias') : array();
    $agents = function_exists('ws_agent_tags_drawn') ? ws_agent_tags_drawn($ids) : array();
    $label = function ($app_id) use ($apps, $taken, $agents) {
        return ws_app_tag($app_id, $apps[$app_id] ?? null, 0, 0, $taken, $agents)['label'];
    };

    return array('told' => $told, 'unread' => array_map($label, $unread), 'untold' => array_map($label, $untold));
}

/**
 * The applications a message mentions that would hear it but may not read
 * its channel, so the writer can be told they were not reached. An
 * application that does not hear mentions at all (switched off, no
 * workspace permission) is not listed - reading the channel would not
 * change that, ws_app_mention_untold() has it - and neither is a registry agent the channel allows, which
 * is reached through the registry. Pure.
 *
 * @param int[]  $ids     the applications mentioned (ws_app_mention_audience())
 * @param bool[] $hears   by app id: ws_app_hears_mentions()
 * @param bool[] $reads   by app id: ws_app_reads_channel() for its owner
 * @param int[]  $allowed the registry agents' applications the channel allows
 * @return int[] in the order mentioned
 */
function ws_app_mention_unread($ids, $hears, $reads, $allowed = array())
{
    $allowed = array_map('intval', (array) $allowed);
    $unread = array();

    foreach ((array) $ids as $app_id) {
        $app_id = (int) $app_id;

        if (!empty($hears[$app_id]) && empty($reads[$app_id]) && !in_array($app_id, $allowed, true) && !in_array($app_id, $unread, true)) {
            $unread[] = $app_id;
        }
    }

    return $unread;
}

/**
 * The applications a message mentions that were not told for any other
 * cause than reading the channel: stopped, expired or deleted, a right
 * that is gone, no subscription that hears mentions here. A registry agent
 * the channel allows is reached through the registry. Pure.
 *
 * @param int[] $ids     the applications mentioned (ws_app_mention_audience())
 * @param int[] $told    those an event was queued for
 * @param int[] $unread  ws_app_mention_unread()
 * @param int[] $allowed the registry agents' applications the channel allows
 * @return int[] in the order mentioned
 */
function ws_app_mention_untold($ids, $told, $unread, $allowed = array())
{
    $settled = array_map('intval', array_merge((array) $told, (array) $unread, (array) $allowed));

    return array_values(array_diff(array_unique(array_map('intval', (array) $ids)), $settled));
}

/**
 * The line shown to the writer alone for the applications of
 * ws_app_mention_untold(). It names no cause: why an application is not
 * told is for whoever looks after Application Access. Empty for none.
 *
 * @param string[] $labels the applications' tags (@handle)
 * @return string
 */
function ws_app_mention_untold_line($labels)
{
    $labels = array_values(array_filter(array_map('strval', (array) $labels), 'strlen'));

    if (empty($labels)) {
        return '';
    }

    if (count($labels) === 1) {
        return lang(array('string' => '{var:1} was not told about your message: mentions in this channel do not reach it.', 'vars' => $labels[0]));
    }

    return lang(array('string' => 'These applications were not told about your message, as mentions in this channel do not reach them: {var:1}', 'vars' => implode(', ', $labels)));
}

/**
 * The line shown to the writer alone when applications they mentioned may
 * not read the channel: it names the applications as the message draws
 * them and nothing about the channel reaches the applications. Empty when
 * there are none.
 *
 * @param string[] $labels the applications' tags (@handle)
 * @return string
 */
function ws_app_mention_unread_line($labels)
{
    $labels = array_values(array_filter(array_map('strval', (array) $labels), 'strlen'));

    if (empty($labels)) {
        return '';
    }

    if (count($labels) === 1) {
        return lang(array('string' => '{var:1} cannot read this channel, so it was not told about your message.', 'vars' => $labels[0]));
    }

    return lang(array('string' => 'These applications cannot read this channel, so they were not told about your message: {var:1}', 'vars' => implode(', ', $labels)));
}

/**
 * The line a send's or an edit's answer carries for its writer alone: the
 * applications that may not read the channel (ws_app_mention_unread_line()),
 * those not told for another cause (ws_app_mention_untold_line()) and the
 * assistants not asked while "May use assistants" is off
 * (ws_message_ask_assistants()'s off), one after the other. Pure.
 *
 * @param string[] $labels ws_message_send()'s apps_unread
 * @param array    $asked  ws_message_ask_assistants()
 * @param string[] $untold ws_message_send()'s apps_untold
 * @return string
 */
function ws_message_writer_notice($labels, $asked, $untold = array())
{
    return implode(' ', array_filter(array(
        ws_app_mention_unread_line($labels),
        ws_app_mention_untold_line($untold),
        is_array($asked) ? trim((string) ($asked['off'] ?? '')) : '',
    ), 'strlen'));
}

/**
 * The one application a workspace event is for, as the webhook queue asks
 * it (api_webhook_event_app_id()): the application a mention names
 * (workspace.app.mentioned) or whose command was typed
 * (workspace.app.command, app_id), -1 for one that names none - sent to
 * nobody rather than to every subscriber - and 0 for every other event,
 * which any subscription listening to it hears.
 *
 * @param string $event
 * @param array  $payload
 * @return int
 */
function ws_webhook_event_app_id($event, $payload)
{
    $keys = array('workspace.app.mentioned' => 'mentioned_app_id', 'workspace.app.command' => 'app_id');

    if (!isset($keys[(string) $event])) {
        return 0;
    }

    $payload = (array) $payload;
    $named = $payload[$keys[(string) $event]] ?? 0;
    $app_id = (is_int($named) || (is_string($named) && ctype_digit($named))) ? (int) $named : 0;

    return ($app_id > 0) ? $app_id : -1;
}

/**
 * The messages of a channel that changed after they were written - an edit,
 * a reaction, a tick, a vote - since a moment, up to the newest one the
 * reader already has. With a reader, also the ones that reader deleted for
 * themselves since then: the message stays as it is for everybody else, so
 * hiding it does not stamp touched_at (the others' screens would draw it
 * again for nothing), and only the reader's own row in ws_message_hides says
 * when it went. Their other screens and devices learn it here.
 *
 * @param int $channel_id
 * @param int $since    timestamp
 * @param int $upto_id  the newest message the reader holds
 * @param int $after_id only messages after this one (the API pages with it)
 * @param int $limit
 * @param int $user_id  the reader, 0 for none
 * @return array[]
 */
function ws_messages_touched($channel_id, $since, $upto_id, $after_id = 0, $limit = 50, $user_id = 0)
{
    if (!ws_interact_ready() || ((int) $since <= 0) || ((int) $upto_id <= 0)) {
        return array();
    }

    $limit = max(1, min(200, (int) $limit));
    $hidden = ws_message_hidden_since($user_id, $channel_id, $since, $upto_id, $after_id, $limit);

    return (array) db_items("SELECT * FROM ws_messages
        WHERE " . ws_messages_touched_where($channel_id, $since, $upto_id, $after_id, $hidden) . "
        ORDER BY id
        LIMIT " . $limit);
}

/**
 * The condition ws_messages_touched() reads with: the channel's messages
 * stamped at or after the moment, and the ones given besides (those the
 * reader hid since then), up to the newest one held and after the one given.
 * With none given it is the touched_at range alone, which idx_touched
 * answers.
 *
 * @param int   $channel_id
 * @param int   $since
 * @param int   $upto_id
 * @param int   $after_id
 * @param int[] $also_ids
 * @return string
 */
function ws_messages_touched_where($channel_id, $since, $upto_id, $after_id = 0, $also_ids = array())
{
    $also_ids = array_values(array_unique(array_filter(array_map('intval', (array) $also_ids), function ($id) {
        return $id > 0;
    })));

    $changed = "touched_at >= '" . (int) $since . "'";

    if (!empty($also_ids)) {
        $changed = "(" . $changed . " OR id IN (" . implode(',', $also_ids) . "))";
    }

    return "channel_id = '" . (int) $channel_id . "' AND " . $changed . " AND id <= '" . (int) $upto_id . "'"
        . (((int) $after_id > 0) ? " AND id > '" . (int) $after_id . "'" : '');
}

/**
 * What a screen open on a channel asks for on each look, the panel's
 * (ws_sync) and an app's (GET /workspace/sync) alike: the polls and approval
 * requests whose time ran out are closed first, so they are read closed;
 * then the messages after the newest one the reader holds, and the ones they
 * hold that changed since their previous look.
 *
 * @param int   $channel_id
 * @param int   $held_id the newest message the reader holds, 0 for none
 * @param int   $since   the moment of the previous look, 0 for none
 * @param array $options new: false reads no new messages (an earlier version
 *                       of the conversation is on the screen); first_page:
 *                       with nothing held, the newest this many rather than
 *                       the conversation from its start; after_id, limit,
 *                       user_id (the reader, whose own hidden messages count
 *                       as changed): as ws_messages_touched() takes them
 * @return array new, changed (ws_messages rows, oldest first)
 */
function ws_channel_news($channel_id, $held_id, $since, $options = array())
{
    $channel_id = (int) $channel_id;
    $held_id = (int) $held_id;

    ws_polls_autoclose($channel_id);
    ws_approvals_autoclose($channel_id);

    $new = array();

    if (!isset($options['new']) || $options['new']) {
        $new = (($held_id <= 0) && !empty($options['first_page']))
            ? ws_messages_page($channel_id, 0, (int) $options['first_page'])
            : ws_messages_since($channel_id, $held_id);
    }

    return array(
        'new'     => $new,
        'changed' => ws_messages_touched($channel_id, $since, $held_id, (int) ($options['after_id'] ?? 0), (int) ($options['limit'] ?? 50), (int) ($options['user_id'] ?? 0)),
    );
}

/**
 * Is a message the writer's own: a person's by them, or, with $as_app, the
 * application's. Pure.
 *
 * @param array $message sender_kind, sender_id
 * @param int   $user_id
 * @param int   $as_app  the application writing as itself, 0 for a person
 * @return bool
 */
function ws_message_is_own($message, $user_id, $as_app = 0)
{
    return ((int) $as_app > 0)
        ? (((string) $message['sender_kind'] === 'app') && ((int) $message['sender_id'] === (int) $as_app))
        : (((string) $message['sender_kind'] === 'user') && ((int) $message['sender_id'] === (int) $user_id));
}

/**
 * Whether a message may be changed to this text: the checks of
 * ws_message_edit(), made on their own so that the API's dry run meets the
 * same refusals.
 *
 * @param array  $viewer
 * @param array  $message
 * @param string $body
 * @param int    $as_app an agent's application changing its own message
 *                       (ws_api_agent_own_app()), 0 for a person
 * @return array ok, error, body (the new text as it would be stored), channel
 */
function ws_message_edit_check($viewer, $message, $body, $as_app = 0)
{
    if (!ws_message_is_own($message, $viewer['id'], $as_app)
        || ((int) $message['deleted_at'] > 0) || !in_array($message['kind'], array('message', 'note', 'decision'), true)) {
        return array('ok' => false, 'error' => lang('You can only change your own messages.'));
    }

    // An earlier version of the conversation is kept as it was (eras.php).
    if (function_exists('ws_message_in_past') && ws_message_in_past($message)) {
        return array('ok' => false, 'error' => lang('This message is in an earlier version of the conversation, which is kept as it was.'));
    }

    // A copy of a discussion's decision follows its original (threads.php):
    // an edit here would be written over by the next one there.
    if (!empty(ws_thread_copies_map(array((int) $message['id'])))) {
        return array('ok' => false, 'error' => lang('This message follows its original in a discussion: change it there.'));
    }

    if (!empty($message['locked'])) {
        return array('ok' => false, 'error' => lang('This decision records a change to a record and cannot be edited.'));
    }

    if (function_exists('ws_approval_of_message') && ws_approval_of_message($message['id'])) {
        return array('ok' => false, 'error' => lang('An approval request cannot be edited; take it back and ask again.'));
    }

    $channel = ws_channel($message['channel_id']);

    if (!ws_can_post_channel($viewer, $channel)) {
        return array('ok' => false, 'error' => lang('You cannot post in that channel.'));
    }

    $body = ws_mentions_typed_channel(ws_tokens_normalise(trim((string) $body)), $channel);

    if (($body === '') && ((int) $message['file_id'] <= 0)) {
        return array('ok' => false, 'error' => lang('The message is empty.'));
    }

    if (mb_strlen($body) > WS_MESSAGE_MAX) {
        return array('ok' => false, 'error' => lang(array('string' => 'A message can be at most {var:1} characters long.', 'vars' => WS_MESSAGE_MAX)));
    }

    return array('ok' => true, 'error' => '', 'body' => $body, 'channel' => $channel);
}

/**
 * Changes the text of one's own message.
 *
 * @param array  $viewer
 * @param array  $message
 * @param string $body
 * @param int    $as_app an agent's application changing its own message, 0 for a person
 * @return array ok, error, apps_unread (the tags of the applications the edit
 *               newly mentions that may not read the channel, for the writer),
 *               apps_untold (the tags of those not told for another cause)
 */
function ws_message_edit($viewer, $message, $body, $as_app = 0)
{
    $checked = ws_message_edit_check($viewer, $message, $body, $as_app);

    if (!$checked['ok']) {
        return array('ok' => false, 'error' => $checked['error']);
    }

    $body = $checked['body'];
    $channel = $checked['channel'];
    $before = array();

    // Saved with the same words: nothing is written, so the message gets no
    // edited mark and the agents that waited go on as after a cancel; a run
    // already working is neither started over nor refused as edited.
    if ($body === (string) $message['body']) {
        if (function_exists('ws_edit_hold_release')) {
            ws_edit_hold_release((int) $message['id'], false);
        }

        return array('ok' => true, 'error' => '', 'apps_unread' => array(), 'apps_untold' => array());
    }

    // A line of a direct message tells the other person whatever it says
    // (ws_direct_notice_tokens(), as ws_message_send() does): an edit that
    // takes their tag out keeps their line, one that adds it tells them
    // nothing new.
    $direct_other = (function_exists('ws_channel_is_direct') && ws_channel_is_direct($channel))
        ? ws_direct_other_id($channel, (int) $viewer['id']) : 0;

    // The old text read as it would be written now: a person it named by a
    // typed username is not told again.
    $old_tokens = ws_direct_notice_tokens(ws_tokens(ws_mentions_typed_channel((string) $message['body'], $channel)), $direct_other);

    foreach ($old_tokens as $token) {
        $before[$token['type'] . ':' . $token['id']] = true;
    }

    $mentioned_before = ws_message_mention_people_of($old_tokens, (string) $message['body'], $channel);

    db("UPDATE ws_messages SET body = '" . e($body) . "', edited_at = '" . time() . "' WHERE id = '" . (int) $message['id'] . "'");

    if (function_exists('ws_blocks_index')) {
        ws_blocks_index('message', (int) $message['id'], $body, ((int) $as_app > 0) ? 0 : (int) $message['sender_id'], (int) $message['channel_id']);
    }

    ws_checks_remap($message['id'], $message['body'], $body);

    // Readers' highlights follow their text, or go with it (highlights.php).
    if (function_exists('ws_highlights_remap')) {
        ws_highlights_remap($viewer, $message, $message['body'], $body);
    }

    // The agents that waited while it was edited read the new words.
    if (function_exists('ws_edit_hold_release')) {
        ws_edit_hold_release((int) $message['id'], true);
    }

    ws_message_touch($message['id']);
    ws_checklist_tasks_refresh($message['id']);

    $tokens = ws_tokens($body);
    // A channel table's card line is no word of the text: it stays
    // (wtable_card.php), so a card whose table is deleted for good says so.
    ws_refs_store('message', $message['id'], $message['channel_id'],
        function_exists('ws_wtable_card_edit_tokens') ? array_merge($tokens, ws_wtable_card_edit_tokens((int) $message['id'])) : $tokens,
        (int) $message['created_at'], $old_tokens);

    // Another first web address is read again; none takes the preview away.
    if (function_exists('ws_link_preview_message_edited')) {
        ws_link_preview_message_edited($message['id'], $message['channel_id'], $body);
    }

    // Somebody the edit no longer mentions loses the mention line they have
    // not read yet, as a delete takes it; one read stays as it was.
    $notice_tokens = ws_direct_notice_tokens($tokens, $direct_other);
    $dropped = ws_message_mentions_dropped($mentioned_before, ws_message_mention_people_of($notice_tokens, $body, $channel));

    if (!empty($dropped)) {
        ws_inbox_delete("message_id = '" . (int) $message['id'] . "' AND kind = 'mention' AND read_at = 0 AND user_id IN (" . implode(',', array_map('intval', $dropped)) . ")");
    }

    // Only the people the edit newly mentions are told.
    $new = array();

    foreach ($notice_tokens as $token) {
        if (!isset($before[$token['type'] . ':' . $token['id']])) {
            $new[] = $token;
        }
    }

    // @herkes rings the room only when the edit adds it. An agent's edit is
    // its application's words, as its message was: nobody is named as the
    // writer, and the application's owner is told too.
    ws_message_notify_mentions($viewer, $channel, $message['id'], $new, (int) $as_app, ws_message_everyone($body) && !ws_message_everyone($message['body']),
        ws_message_mentions_told($message['id'], $mentioned_before));

    // So are the applications it mentions for the first time.
    $apps = ws_message_tell_apps($channel, $message['id'], $new, true);

    if ($channel['kind'] === 'thread') {
        ws_thread_copy_sync($message['id']);
    }

    return array('ok' => true, 'error' => '', 'apps_unread' => $apps['unread'], 'apps_untold' => $apps['untold']);
}

/**
 * Whether the person may delete a message for everyone: the checks of
 * ws_message_delete(), made on their own for the API's dry run.
 *
 * @param array $viewer
 * @param array $message
 * @param int   $as_app an agent's application deleting its own message
 *                      (ws_api_agent_own_app()), 0 for a person
 * @return array ok, error, mine, kept (the confirmation's line naming the
 *               tasks that keep the message's file, '' for none: the
 *               delete takes only the message, ws_task_files_kept_line()),
 *               trace (somebody else wrote after it: the line "This
 *               message was deleted." stays in its place)
 */
function ws_message_delete_check($viewer, $message, $as_app = 0)
{
    $mine = ws_message_is_own($message, $viewer['id'], $as_app);

    // Deleted already: a second delete would move its moment and so the
    // trace it leaves. An earlier version of the conversation is kept as it
    // was (eras.php).
    if ((int) $message['deleted_at'] > 0) {
        return array('ok' => false, 'error' => lang('That message could not be found.'), 'mine' => $mine);
    }

    if (function_exists('ws_message_in_past') && ws_message_in_past($message)) {
        return array('ok' => false, 'error' => lang('This message is in an earlier version of the conversation, which is kept as it was.'), 'mine' => $mine);
    }

    // An agent deletes only its own messages, and no locked decision.
    if ((int) $as_app > 0) {
        if (!$mine || !empty($message['locked'])) {
            return array('ok' => false, 'error' => lang('You can only delete your own messages.'), 'mine' => $mine);
        }

        return ws_can_read_channel($viewer, ws_channel($message['channel_id']))
            ? array('ok' => true, 'error' => '', 'mine' => true, 'kept' => ws_task_files_kept_by($viewer, $message), 'trace' => ws_message_delete_check_trace($message))
            : array('ok' => false, 'error' => lang('Access denied.'), 'mine' => true);
    }

    // A guest's message is taken out by staff.
    if (!in_array($message['sender_kind'], array('user', 'guest'), true) || (!$mine && ($viewer['role'] >= 3))) {
        return array('ok' => false, 'error' => lang('You can only delete your own messages.'), 'mine' => $mine);
    }

    if (!empty($message['locked']) && ($viewer['role'] >= 3)) {
        return array('ok' => false, 'error' => lang('This decision records a change to a record. People with the User role cannot delete it.'), 'mine' => $mine);
    }

    if (!ws_can_read_channel($viewer, ws_channel($message['channel_id']))) {
        return array('ok' => false, 'error' => lang('Access denied.'), 'mine' => $mine);
    }

    return array('ok' => true, 'error' => '', 'mine' => $mine, 'kept' => ws_task_files_kept_by($viewer, $message), 'trace' => ws_message_delete_check_trace($message));
}

/**
 * Would a delete for everyone now leave the line "This message was
 * deleted." (ws_message_delete_traces()).
 *
 * @param array $message ws_messages row
 * @return bool
 */
function ws_message_delete_check_trace($message)
{
    return !empty(ws_message_delete_traces_map(array($message))[(int) $message['id']]);
}

/**
 * Deletes a message: the author their own, staff anyone's. The row stays as
 * "message deleted" so the conversation around it still reads; its text,
 * file link and tags go. A task that tags its file keeps the file, the tag
 * and its cover: no task text is rewritten here.
 *
 * @param array $viewer
 * @param array $message
 * @param int   $as_app an agent's application deleting its own message, 0 for a person
 * @return array ok, error
 */
function ws_message_delete($viewer, $message, $as_app = 0)
{
    $checked = ws_message_delete_check($viewer, $message, $as_app);

    if (!$checked['ok']) {
        return array('ok' => false, 'error' => $checked['error']);
    }

    $mine = $checked['mine'];

    // A checklist a task carries moves into the task before the text goes.
    ws_checklist_tasks_detach($message);

    // The line that told the answer of the agent question it carries.
    if (function_exists('ws_agent_question_message_deleted')) {
        ws_agent_question_message_deleted((int) $message['id']);
    }

    // An approval request it carries closes without a decision (approvals.php).
    if (function_exists('ws_approval_message_deleted')) {
        ws_approval_message_deleted((int) $message['id'], (int) $viewer['id']);
    }

    db("UPDATE ws_messages SET body = '', file_id = 0, file_name = '', deleted_at = '" . time() . "' WHERE id = '" . (int) $message['id'] . "'");
    db("DELETE FROM ws_refs WHERE source_type = 'message' AND source_id = '" . (int) $message['id'] . "'");

    // The copies a forward carries go too (forward.php).
    if (function_exists('ws_forward_message_deleted')) {
        ws_forward_message_deleted((int) $message['id']);
    }

    // A table's card goes with the message; the table stays in Data
    // (wtable_card.php).
    if (function_exists('ws_wtable_card_message_deleted')) {
        ws_wtable_card_message_deleted((int) $message['id']);
    }

    // The notes a line from the Artifact Canvas carried
    // (assistant_talk_canvas_notes.php).
    if (function_exists('ws_talk_canvas_notes_forget')) {
        ws_talk_canvas_notes_forget((int) $message['id']);
    }

    if (function_exists('ws_link_preview_message_deleted')) {
        ws_link_preview_message_deleted($message['id']);
    }

    if (function_exists('ws_blocks_index')) {
        ws_blocks_index('message', (int) $message['id'], '');
    }
    ws_inbox_delete(ws_message_deleted_inbox_where($message['id']));

    // Its readers' highlights go with its text (highlights.php).
    if (function_exists('ws_highlights_message_deleted')) {
        ws_highlights_message_deleted($message['id']);
    }

    ws_message_touch($message['id']);

    // A decision of a discussion takes its copy in the channel with it.
    ws_thread_copy_sync($message['id']);

    // A name that started a discussion's follow goes with its message while
    // the agent has not answered (threads.php).
    ws_thread_follow_message_deleted($message);

    // A voice message takes its recording and transcript with it (voice.php).
    if (function_exists('ws_voice_message_deleted')) {
        ws_voice_message_deleted($message);
    }

    // The head of a group of files takes its files with it; a file of a
    // group leaves an emptied head behind it (ws_file_groups.php).
    ws_file_group_message_deleted($message);

    if (!$mine) {
        log_activity(lang(array('string' => 'a workspace message by {var:1} was deleted', 'vars' => (($message['sender_kind'] === 'guest') && function_exists('ws_guest_sender'))
            ? ws_guest_sender((int) $message['sender_id'])['name']
            : ws_person_name($message['sender_id']))), (string) ($_SESSION['sessionusername'] ?? ''));
    }

    return array('ok' => true, 'error' => '');
}

/**
 * The inbox lines a message deleted for everyone takes with it: every line
 * about it, a mention, a read receipt's reminder, an agent's answer or a
 * question, which ws_inbox_row_visible() hides once it is deleted, so the
 * menu's count and an application's inbox sync drop them too; a held mail's
 * line stays, as the inbox shows it. Pure.
 *
 * @param int $message_id
 * @return string the WHERE of ws_inbox_delete()
 */
function ws_message_deleted_inbox_where($message_id)
{
    return "message_id = '" . (int) $message_id . "' AND kind <> 'mail_held'";
}

/**
 * Does a message deleted for everyone leave the line "This message was
 * deleted." in its place: only when somebody else wrote after it, in its
 * place or in the discussion opened on it, before the delete. Somebody else
 * is a person, a guest, an e-mail or an agent; the sender's own messages, a
 * system line and an application that is no agent do not count. A later
 * message itself deleted for everyone at or before this delete counts only
 * when its own line stayed (traced): the readers saw that line, never an
 * answer gone without one. A message deleted before the rule was installed
 * ($from) keeps going without a trace. Pure.
 *
 * @param array   $message ws_messages row: sender_kind, sender_id, deleted_at
 *                         (the moment of a delete still to come for the
 *                         confirmation's question)
 * @param array[] $later   the messages written after it, each sender_kind,
 *                         sender_id, kind, created_at, agent (an
 *                         application that is an agent), answer (an MCP
 *                         agent's answer, kept in the asker's name) and, for
 *                         one deleted for everyone, deleted_at and traced
 *                         (its own line stayed)
 * @param int     $from    ws_message_delete_trace_from(); 0 leaves no trace
 * @return bool
 */
function ws_message_delete_traces($message, $later, $from = 0)
{
    $deleted_at = (int) ($message['deleted_at'] ?? 0);

    if (((int) $from <= 0) || ($deleted_at <= 0) || ($deleted_at < (int) $from)) {
        return false;
    }

    foreach ((array) $later as $row) {
        $kind = (string) ($row['sender_kind'] ?? '');

        if (((int) ($row['created_at'] ?? 0) > $deleted_at) || ($kind === 'system') || ((string) ($row['kind'] ?? '') === 'system')) {
            continue;
        }

        // Deleted before this delete: only its own line was on the screen.
        $gone = (int) ($row['deleted_at'] ?? 0);

        if (($gone > 0) && ($gone <= $deleted_at) && empty($row['traced'])) {
            continue;
        }

        // An MCP agent's answer is stored under the asker's own name
        // (mcp_agent.php), yet the agent wrote it.
        if (!empty($row['answer'])) {
            return true;
        }

        if (($kind === (string) ($message['sender_kind'] ?? '')) && ((int) ($row['sender_id'] ?? 0) === (int) ($message['sender_id'] ?? 0))) {
            continue;
        }

        if (($kind === 'app') && empty($row['agent'])) {
            continue;
        }

        if (in_array($kind, array('user', 'guest', 'mail', 'app'), true)) {
            return true;
        }
    }

    return false;
}

/**
 * The moment deleted messages began to leave a trace: config_text
 * ws_delete_trace_from, written with the time of its first read, so a
 * message deleted before stays without one. 0 while config_text is missing.
 *
 * @return int
 */
function ws_message_delete_trace_from()
{
    static $from = null;

    if ($from === null) {
        $from = (int) pg_config_text('ws_delete_trace_from');

        if (($from <= 0) && pg_schema_has('config_text')) {
            // Of two first reads at once only one write is taken; the other
            // reads the value it wrote.
            pg_config_text_claim('ws_delete_trace_from', '', (string) time());
            $from = (int) db_value("SELECT value FROM config_text WHERE name = 'ws_delete_trace_from'");
        }
    }

    return $from;
}

/**
 * Which of these messages deleted for everyone leave a trace
 * (ws_message_delete_traces()), with the senders written after each read in
 * one query: in its place after it, and in the discussion opened on it.
 *
 * A later message deleted for everyone before the delete is read on its own
 * (gone_id) and its own line asked of this map in turn, a level deeper; a
 * chain deeper than WS_DELETE_TRACE_DEPTH is taken as leaving its lines.
 *
 * @param array[] $rows  ws_messages rows; one with deleted_at 0 is weighed as
 *                       if deleted now (the delete confirmation)
 * @param int     $depth how many levels of later deleted messages deep
 * @return bool[] by message id, for the rows that leave one
 */
function ws_message_delete_traces_map($rows, $depth = 0)
{
    $from = 0;
    $asked = array();

    foreach ((array) $rows as $row) {
        if (is_array($row) && ((int) ($row['id'] ?? 0) > 0) && ((string) ($row['kind'] ?? '') !== 'system')) {
            $asked[(int) $row['id']] = $row;
        }
    }

    if (empty($asked) || (($from = ws_message_delete_trace_from()) <= 0)) {
        return array();
    }

    $now = time();
    $ids = implode(',', array_keys($asked));
    // An MCP agent's answer is kept in the asker's name: told apart by its
    // answered request, so it is not taken for the asker's own line.
    $answer = (function_exists('ws_mcp_agent_ready') && ws_mcp_agent_ready())
        ? "IF(EXISTS (SELECT 1 FROM ws_ai_requests r WHERE r.reply_message_id = m.id AND r.agent = 'mcp' AND r.status = 'answered'), 1, 0)"
        : "0";
    // The senders after each message, once each with their first moment;
    // a system line never counts and is left out here. A later message
    // deleted at or before the delete comes on its own row (gone_id), as
    // its own line decides whether it counts.
    $at = "IF(d.deleted_at > 0, d.deleted_at, " . $now . ")";
    $gone = "(m.deleted_at > 0 AND m.deleted_at <= " . $at . ")";
    $pick = "SELECT d.id AS of_id, m.sender_kind, m.sender_id, " . $answer . " AS answer, MIN(m.created_at) AS created_at,
            IF(" . $gone . ", m.id, 0) AS gone_id, IF(" . $gone . ", m.deleted_at, 0) AS gone_at
        FROM ws_messages d JOIN ws_messages m ON %s
        WHERE d.id IN (" . $ids . ") AND m.sender_kind <> 'system' AND m.kind <> 'system'
            AND m.created_at <= " . $at . "
        GROUP BY d.id, m.sender_kind, m.sender_id, answer, gone_id, gone_at";
    $sql = sprintf($pick, "m.channel_id = d.channel_id AND m.id > d.id");

    if (pg_schema_has('ws_threads')) {
        $sql .= " UNION ALL " . sprintf($pick, "m.channel_id IN (SELECT t.channel_id FROM ws_threads t WHERE t.message_id = d.id)");
    }

    $later = array();
    $gone = array();

    foreach ((array) db_items($sql) as $row) {
        $row['agent'] = false;
        $row['answer'] = !empty($row['answer']);
        $of = $asked[(int) $row['of_id']];

        if ($row['sender_kind'] === 'app') {
            $app = ws_app_sender((int) $row['sender_id'], (int) $row['created_at']);
            // Claude and Pinegrap AI answer people as an agent does.
            $row['agent'] = !empty($app['agent']) || !empty($app['claude']) || !empty($app['ai']);
        }

        if ((int) $row['gone_id'] > 0) {
            // The sender's own line and an application that is no agent
            // never count, whatever their own line: not asked further.
            if ((!$row['answer'] && ($row['sender_kind'] === (string) $of['sender_kind']) && ((int) $row['sender_id'] === (int) $of['sender_id']))
                || (($row['sender_kind'] === 'app') && !$row['agent'])) {
                continue;
            }

            $row['deleted_at'] = (int) $row['gone_at'];
            $gone[(int) $row['gone_id']] = array('id' => (int) $row['gone_id'], 'kind' => 'message', 'sender_kind' => $row['sender_kind'],
                'sender_id' => (int) $row['sender_id'], 'deleted_at' => (int) $row['gone_at']);
        }

        $later[(int) $row['of_id']][] = $row;
    }

    if (!empty($gone)) {
        // A later message's own line depends only on the messages after it.
        $lines = ($depth < WS_DELETE_TRACE_DEPTH) ? ws_message_delete_traces_map(array_values($gone), $depth + 1) : array_fill_keys(array_keys($gone), true);

        foreach ($later as $of_id => $list) {
            foreach ($list as $key => $row) {
                $later[$of_id][$key]['traced'] = ((int) $row['gone_id'] > 0) && !empty($lines[(int) $row['gone_id']]);
            }
        }
    }

    $traces = array();

    foreach ($asked as $id => $row) {
        if ((int) $row['deleted_at'] <= 0) {
            $row['deleted_at'] = $now;
        }

        if (ws_message_delete_traces($row, $later[$id] ?? array(), $from)) {
            $traces[$id] = true;
        }
    }

    return $traces;
}

/**
 * Can a message be deleted for one person only (2026.4.5, 5.80)?
 *
 * @return bool
 */
function ws_message_hides_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('ws_message_hides');
    }

    return $ready;
}

/**
 * Of these messages, the ones the person deleted for themselves.
 *
 * @param int   $user_id
 * @param int[] $message_ids
 * @return array message id => true
 */
function ws_message_hidden_ids($user_id, $message_ids)
{
    $message_ids = array_values(array_unique(array_filter(array_map('intval', (array) $message_ids))));

    if (empty($message_ids) || !ws_message_hides_ready()) {
        return array();
    }

    $out = array();

    foreach ((array) db_values("SELECT message_id FROM ws_message_hides
        WHERE user_id = '" . (int) $user_id . "' AND message_id IN (" . implode(',', $message_ids) . ")") as $id) {
        $out[(int) $id] = true;
    }

    return $out;
}

/**
 * The messages of a channel the person deleted for themselves at or after a
 * moment, up to the newest one they hold and after the one given, lowest
 * first: what ws_messages_touched() adds to the changes for them. A message
 * past the first $limit of these could not make the first $limit of the
 * changes either, so no more are read.
 *
 * @param int $user_id
 * @param int $channel_id
 * @param int $since    timestamp
 * @param int $upto_id
 * @param int $after_id
 * @param int $limit
 * @return int[]
 */
function ws_message_hidden_since($user_id, $channel_id, $since, $upto_id, $after_id = 0, $limit = 200)
{
    if (((int) $user_id <= 0) || ((int) $since <= 0) || ((int) $upto_id <= 0) || !ws_message_hides_ready()) {
        return array();
    }

    return array_map('intval', (array) db_values("SELECT h.message_id FROM ws_message_hides h
        INNER JOIN ws_messages m ON m.id = h.message_id
        WHERE h.user_id = '" . (int) $user_id . "' AND h.hidden_at >= '" . (int) $since . "'
            AND m.channel_id = '" . (int) $channel_id . "' AND m.id <= '" . (int) $upto_id . "'"
            . (((int) $after_id > 0) ? " AND m.id > '" . (int) $after_id . "'" : '') . "
        ORDER BY h.message_id
        LIMIT " . max(1, min(200, (int) $limit))));
}

/**
 * Whether the person may delete a message for themselves: the checks of
 * ws_message_hide(), made on their own for the API's dry run.
 *
 * @param array $viewer
 * @param array $message
 * @return array ok, error
 */
function ws_message_hide_check($viewer, $message)
{
    if (!ws_message_hides_ready()) {
        return array('ok' => false, 'error' => lang('The workspace is not installed yet: the database has to be updated first.'));
    }

    if (($message['kind'] === 'system') || !ws_can_read_channel($viewer, ws_channel($message['channel_id']))) {
        return array('ok' => false, 'error' => lang('That message could not be found.'));
    }

    return array('ok' => true, 'error' => '');
}

/**
 * Deletes a message for the person alone: the others keep it as it is.
 *
 * @param array $viewer
 * @param array $message
 * @return array ok, error
 */
function ws_message_hide($viewer, $message)
{
    $checked = ws_message_hide_check($viewer, $message);

    if (!$checked['ok']) {
        return $checked;
    }

    // touched_at is left alone: nothing changed for anybody else. hidden_at
    // is what the person's other screens and devices look for
    // (ws_messages_touched()).
    // A group's head takes its files with it (ws_file_groups.php).
    $now = time();
    $values = array_map(function ($id) use ($viewer, $now) {
        return "('" . (int) $id . "', '" . (int) $viewer['id'] . "', '" . $now . "')";
    }, ws_file_group_hide_ids($message, ws_file_group_ids((int) $message['id'])));

    db("INSERT IGNORE INTO ws_message_hides (message_id, user_id, hidden_at)
        VALUES " . implode(', ', $values));

    // A mention in it is no longer waiting for them either, in the bell
    // as well.
    db("UPDATE ws_inbox SET read_at = '" . time() . "' WHERE user_id = '" . (int) $viewer['id'] . "' AND message_id = '" . (int) $message['id'] . "' AND read_at = 0");

    if (mysqli_affected_rows(db::$con) > 0) {
        ws_bell_sync_read((int) $viewer['id']);
    }

    return array('ok' => true, 'error' => '');
}

/**
 * Who of the channel's members has read as far as a message, and who has not
 * yet. Read is what the channel keeps for each member: the newest message
 * that was on their screen (ws_channel_members.last_read_id). The one who
 * wrote it is left out; in a public channel only its members are counted,
 * a reader passing through leaves no mark. The channel's agents come
 * apart: seen, woken but not taken yet, and not woken.
 *
 * @param array $viewer
 * @param array $message
 * @return array ok, error, seen, unseen (people), agents_seen, agents_waiting, agents_quiet
 */
function ws_message_seen_by($viewer, $message)
{
    $channel = ws_channel($message['channel_id']);

    if (!$channel || !ws_can_read_channel($viewer, $channel) || ((int) $message['deleted_at'] > 0)) {
        return array('ok' => false, 'error' => lang('That message could not be found.'), 'seen' => array(), 'unseen' => array(),
            'agents_seen' => array(), 'agents_waiting' => array(), 'agents_quiet' => array());
    }

    $sender = ($message['sender_kind'] === 'user') ? (int) $message['sender_id'] : 0;
    $rows = (array) db_items("SELECT user_id, last_read_id FROM ws_channel_members
        WHERE channel_id = '" . (int) $channel['id'] . "' ORDER BY joined_at");
    $people = ws_people(array_map(function ($row) { return (int) $row['user_id']; }, $rows));
    $seen = array();
    $unseen = array();

    foreach ($rows as $row) {
        $user_id = (int) $row['user_id'];

        if (($user_id === $sender) || !isset($people[$user_id])) {
            continue;
        }

        if ((int) $row['last_read_id'] >= (int) $message['id']) {
            $seen[] = $people[$user_id];
        } else {
            $unseen[] = $people[$user_id];
        }
    }

    // The channel's agents beside them, counted from what the message made
    // them do (message_seen_agents.php).
    $agents = ws_message_seen_agents($channel, $message);

    return array('ok' => true, 'error' => '', 'seen' => $seen, 'unseen' => $unseen,
        'agents_seen' => $agents['seen'], 'agents_waiting' => $agents['waiting'], 'agents_quiet' => $agents['quiet']);
}

/**
 * Whether a message may be marked as a decision or a note, or the mark
 * taken off (kind message): a message of a person or of an application
 * (an agent's own agreement too), not deleted, in a channel the viewer may
 * post in. A locked decision keeps its mark against the User role.
 *
 * @param array  $viewer
 * @param array  $message ws_messages
 * @param string $kind    decision | note | message
 * @return array ok, error, forbidden
 */
function ws_message_mark_check($viewer, $message, $kind)
{
    if (!in_array($kind, array('decision', 'note', 'message'), true)
        || !in_array($message['sender_kind'], array('user', 'app'), true) || ((int) $message['deleted_at'] > 0)
        || !in_array($message['kind'], array('message', 'note', 'decision'), true)) {
        return array('ok' => false, 'error' => lang('Invalid request.'), 'forbidden' => false);
    }

    if (!empty($message['locked']) && ($viewer['role'] >= 3)) {
        return array('ok' => false, 'error' => lang('This decision records a change to a record. People with the User role cannot take its mark off.'), 'forbidden' => true);
    }

    if (!ws_can_post_channel($viewer, ws_channel($message['channel_id']))) {
        return array('ok' => false, 'error' => lang('You cannot post in that channel.'), 'forbidden' => true);
    }

    return array('ok' => true, 'error' => '', 'forbidden' => false);
}

/**
 * Whether marking a message with $kind changes it: a message marked again
 * with the mark it carries (or unmarked again) does not, so its marker and
 * the time of its mark stay. Pure.
 *
 * @param array  $message ws_messages (kind)
 * @param string $kind    decision | note | message
 * @return bool
 */
function ws_message_mark_changes($message, $kind)
{
    return (string) ($message['kind'] ?? '') !== (string) $kind;
}

/**
 * The application that wrote a message, 0 when a person (or the system)
 * did: a poll or an approval an agent asked is settled in its name.
 *
 * @param int $message_id
 * @return int
 */
function ws_message_app_id($message_id)
{
    $row = db_item("SELECT sender_kind, sender_id FROM ws_messages WHERE id = '" . (int) $message_id . "'");

    return ws_message_row_app_id($row);
}

/**
 * The application a ws_messages row was written by, 0 for none. Pure.
 *
 * @param array|null $row sender_kind, sender_id
 * @return int
 */
function ws_message_row_app_id($row)
{
    return (is_array($row) && (($row['sender_kind'] ?? '') === 'app')) ? (int) $row['sender_id'] : 0;
}

/**
 * ws_message_app_id() for several messages, in one query.
 *
 * @param int[] $message_ids
 * @return array message id => application id; a message that is not there is left out
 */
function ws_message_app_ids($message_ids)
{
    $ids = array_filter(array_map('intval', (array) $message_ids));
    $out = array();

    if ($ids) {
        foreach ((array) db_items("SELECT id, sender_kind, sender_id FROM ws_messages WHERE id IN (" . implode(',', $ids) . ")") as $row) {
            $out[(int) $row['id']] = ws_message_row_app_id($row);
        }
    }

    return $out;
}

/**
 * Marks a message as a decision or a note, or takes the mark off. With an
 * application id the application (an agent) is the marker, never the person
 * it acts for: a person's mark from the owner's account is an owner
 * decision, an agent's is not.
 *
 * @param array  $viewer
 * @param array  $message
 * @param string $kind   decision | note | message
 * @param int    $app_id the application that marks, 0 for the viewer
 * @return array ok, error, forbidden
 */
function ws_message_mark($viewer, $message, $kind, $app_id = 0)
{
    $check = ws_message_mark_check($viewer, $message, $kind);

    if (!$check['ok']) {
        return $check;
    }

    // The same mark again writes nothing: an agent marking a person's
    // decision again would take the mark over (no longer an owner decision)
    // and move it up the brief's decisions by its new time.
    if (!ws_message_mark_changes($message, $kind)) {
        return $check;
    }

    $marked = ($kind !== 'message');
    $by_app = $marked && ((int) $app_id > 0);

    // Without the column an application's id would read as a person's.
    if ($by_app && !ws_marks_kind_ready()) {
        return array('ok' => false, 'error' => lang('The database has to be updated first.'), 'forbidden' => false);
    }

    db("UPDATE ws_messages SET
            kind = '" . e($kind) . "',
            marked_by = '" . ($marked ? ($by_app ? (int) $app_id : (int) $viewer['id']) : 0) . "',
            marked_at = '" . ($marked ? time() : 0) . "'"
            . (ws_marks_kind_ready() ? ", marked_by_kind = '" . ($by_app ? 'app' : 'user') . "'" : '') . "
        WHERE id = '" . (int) $message['id'] . "'");

    ws_message_touch($message['id']);

    // Marked in a discussion: the channel gets the decision (threads.php).
    ws_thread_copy_sync($message['id']);

    return array('ok' => true, 'error' => '', 'forbidden' => false);
}

/**
 * The rows of a channel's Decisions tab, the last marked first: its decisions
 * and notes, and the agent questions answered in it.
 *
 * @param int[] $channel_ids
 * @param int   $from  how many of them to pass over
 * @param int   $limit
 * @param int   $after only messages newer than this id; 0 for every version
 *                     of the conversation
 * @return array[] ws_messages rows
 */
function ws_channel_decision_rows($channel_ids, $from, $limit, $after = 0)
{
    $ids = array_values(array_unique(array_map('intval', (array) $channel_ids)));

    if (!$ids) {
        return array();
    }

    // The two lists are put together before the cut, so each is read down
    // to the end of the page.
    $end = max(0, (int) $from) + max(1, (int) $limit);
    $rows = (array) db_items("SELECT * FROM ws_messages
        WHERE channel_id IN (" . implode(',', $ids) . ") AND kind IN ('decision', 'note') AND deleted_at = 0"
        . (((int) $after > 0) ? " AND id > '" . (int) $after . "'" : '') . "
        ORDER BY marked_at DESC, id DESC
        LIMIT " . $end);

    if (function_exists('ws_agent_question_decision_messages')) {
        $rows = ws_agent_question_decisions_merge($rows, ws_agent_question_decision_messages($ids, $end, $after), $end);
    }

    return array_slice($rows, max(0, (int) $from));
}

/**
 * The decisions, notes and answered agent questions of a channel, the last
 * marked first.
 *
 * @param array      $viewer
 * @param int        $channel_id
 * @param int[]|null $channel_ids the channels read instead of the one alone
 *                                (an agent channel's All agent channels)
 * @param int        $limit
 * @param int        $after       as for ws_channel_decision_rows()
 * @return array[]
 */
function ws_channel_decisions($viewer, $channel_id, $channel_ids = null, $limit = 5000, $after = 0)
{
    return ws_message_payloads($viewer, ws_channel_decision_rows(($channel_ids === null) ? array($channel_id) : $channel_ids, 0, $limit, $after));
}

/**
 * One page of them for the Decisions tab: a channel some years old has more
 * than one answer should carry.
 *
 * @param array      $viewer
 * @param int        $channel_id
 * @param int[]|null $channel_ids as for ws_channel_decisions()
 * @param int        $from        where the page before ended (its next), 0 for the first
 * @return array messages, more (older ones are left), next
 */
function ws_channel_decisions_page($viewer, $channel_id, $channel_ids = null, $from = 0)
{
    $from = max(0, (int) $from);
    $rows = ws_channel_decision_rows(($channel_ids === null) ? array($channel_id) : $channel_ids, $from, WS_DECISIONS_PAGE + 1);
    $page = array_slice($rows, 0, WS_DECISIONS_PAGE);

    return array(
        'messages' => ws_message_payloads($viewer, $page),
        'more'     => (count($rows) > WS_DECISIONS_PAGE),
        'next'     => $from + count($page),
    );
}

/**
 * The files posted in a channel, newest first.
 *
 * @param array $viewer
 * @param int   $channel_id
 * @return array[]
 */
function ws_channel_files($viewer, $channel_id)
{
    return ws_message_payloads($viewer, ws_channel_file_rows($channel_id));
}

/**
 * One page of the files posted in a channel, newest first, for the panel's
 * Files tab: a channel with thousands of files is read a page at a time, so
 * none is left out and none is read before the reader asks for it.
 *
 * @param array $viewer
 * @param int   $channel_id
 * @param int   $before the id the previous page ended at, 0 for the first
 * @return array messages, more (older files are left), before (the cursor
 *               of the next page)
 */
function ws_channel_files_page($viewer, $channel_id, $before = 0)
{
    $limit = ws_channel_files_page_size();
    $page = ws_channel_files_page_cut(ws_channel_file_rows($channel_id, $before, $limit + 1), $limit);

    return array(
        'messages' => ws_message_payloads($viewer, $page['rows']),
        'more'     => $page['more'],
        'before'   => $page['before'],
    );
}

/**
 * How many files one page of the Files tab reads. Pure.
 *
 * @return int
 */
function ws_channel_files_page_size()
{
    return 200;
}

/**
 * Cuts the rows read for a page (one more than the page holds, to know
 * whether older ones are left) to the page. The cursor is the id of the last
 * row kept, not of the last message drawn: a row whose payload is left out
 * must not make the next page read it again. Pure.
 *
 * @param array[] $rows  ws_messages rows, newest first
 * @param int     $limit the rows a page holds
 * @return array rows, more, before
 */
function ws_channel_files_page_cut($rows, $limit)
{
    $rows = array_values((array) $rows);
    $limit = max(1, (int) $limit);
    $more = count($rows) > $limit;
    $rows = array_slice($rows, 0, $limit);
    $last = end($rows);

    return array(
        'rows'   => $rows,
        'more'   => $more,
        'before' => is_array($last) ? (int) $last['id'] : 0,
    );
}

/**
 * The rows of the messages with a file posted in a channel, newest first:
 * the Files tab's, read by the panel and the API alike.
 *
 * @param int $channel_id
 * @param int $before only rows older than this message id; 0 for the newest
 * @param int $limit  the most rows read
 * @param int $after  only messages newer than this id; 0 for every version
 *                    of the conversation
 * @return array[] ws_messages rows
 */
function ws_channel_file_rows($channel_id, $before = 0, $limit = 300, $after = 0)
{
    $before = (int) $before;
    $after = (int) $after;

    return (array) db_items("SELECT * FROM ws_messages
        WHERE channel_id = '" . (int) $channel_id . "' AND file_id > 0 AND deleted_at = 0"
        . (($before > 0) ? " AND id < '" . $before . "'" : '')
        . (($after > 0) ? " AND id > '" . $after . "'" : '') . "
        ORDER BY id DESC
        LIMIT " . max(1, (int) $limit));
}

/**
 * The newest messages under a condition that this person can read. A channel
 * they cannot read is left out of the next read, so its hits, however many,
 * never use up the places of the ones they can. The mail of a mailbox kept
 * in no channel is left out too: it is searched on the E-mails screen, the
 * only place that opens it.
 *
 * @param array  $viewer
 * @param string $where  built from escaped values
 * @param int    $limit
 * @return array[] ws_messages rows, newest first, each with _channel (its channel row)
 */
function ws_message_readable_rows($viewer, $where, $limit, $query = '')
{
    $channels = array();
    $closed = array();
    $visible = array();
    $before = 0;

    do {
        $rows = (array) db_items("SELECT * FROM ws_messages
            WHERE deleted_at = 0 AND " . $where
            . (($before > 0) ? " AND id < '" . $before . "'" : '')
            . (!empty($closed) ? " AND channel_id NOT IN (" . implode(',', $closed) . ")" : '') . "
            ORDER BY id DESC
            LIMIT 200");

        // A message is found by the words its reader is given of it.
        $read = ws_rows_as_read($viewer, $rows);

        foreach ($rows as $index => $row) {
            $id = (int) $row['channel_id'];
            $before = (int) $row['id'];

            if (!array_key_exists($id, $channels)) {
                $channel = ws_channel($id);
                $channels[$id] = (ws_can_read_channel($viewer, $channel) && !ws_channel_is_mailbox($channel)) ? $channel : null;

                if ($channels[$id] === null) {
                    $closed[] = $id;
                }
            }

            if (($channels[$id] !== null) && (($read[$index]['body'] === $row['body']) || ws_change_scoped_found($viewer, $row, $read[$index], $query))) {
                $row['_channel'] = $channels[$id];
                $visible[] = $row;
            }

            if (count($visible) >= $limit) {
                return $visible;
            }
        }
    } while (count($rows) >= 200);

    return $visible;
}

/**
 * Searches the messages of the channels this person can read, by the rule
 * of the search box (search_words.php): the ones that hold the whole phrase,
 * then the ones that hold its words, the newest first.
 *
 * @param array  $viewer
 * @param string $query
 * @param int    $channel_id 0 for every channel; a channel takes in its
 *                           discussions (ws_channel_search_ids())
 * @return array[]
 */
function ws_message_search($viewer, $query, $channel_id = 0)
{
    $query = trim((string) $query);

    if (pg_search_text_length($query) < 2) {
        return array();
    }

    $visible = ws_search_phrase_first($query, ws_search_message_fields(), 50, function ($found, $limit) use ($viewer, $channel_id, $query) {
        return ws_message_readable_rows($viewer, $found . ws_channel_search_sql(ws_channel_search_ids($channel_id)), $limit, $query);
    });
    $channels = array_column($visible, '_channel', 'channel_id');

    $out = ws_message_payloads($viewer, $visible);

    foreach ($out as $index => $message) {
        $out[$index]['channel'] = $channels[$message['channel_id']]['name'] ?? '';
        // A line of the person's own talk with an assistant is drawn under
        // "Assistants" (assistant_talk_side.php).
        $out[$index] = ws_talk_side_search_hit($out[$index], $channels[$message['channel_id']] ?? null);
    }

    return $out;
}
