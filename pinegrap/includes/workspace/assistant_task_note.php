<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: what an assistant proposes when it is asked on a task or in a
 * note.
 *
 * On a task the cards wait on the task, under the run that made them
 * (ws_ai_changes.task_id, no channel), and are decided by whoever may see
 * the task as a channel's are by whoever may post in it
 * (ws_change_place_open()).
 *
 * A note stays text: it is read and printed by people who may not do what a
 * card does. The cards of a request asked in a note stand in the asker's own
 * talk with that assistant, under a line that names the note, with what it
 * made (assistant_note_cards.php), and the answer in the note ends with one
 * line that links it. The request's
 * reply_message_id is that line of the talk; the card "Permission needed"
 * stands under it as well.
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
 * The channel a request's proposals belong to (a new task, a drafted flow):
 * the one it was asked in, or its task's; 0 for a note and for a task whose
 * channel the asker or the assistant may not read.
 *
 * @param array      $row   ws_ai_requests
 * @param array|null $asker
 * @return int
 */
function ws_ai_request_channel_id($row, $asker = null)
{
    if (((int) ($row['task_id'] ?? 0) <= 0) && ((int) ($row['note_id'] ?? 0) <= 0)) {
        return (int) ($row['channel_id'] ?? 0);
    }

    $channel = ws_ai_request_channel($row, $asker);

    return $channel ? (int) $channel['id'] : 0;
}

/**
 * Whether an assistant proposes anything for a request: everywhere but in a
 * note of a person who has no talk with it, where no card could stand.
 *
 * @param array      $row
 * @param array|null $asker ws_ai_viewer() of the person who asked
 * @return bool
 */
function ws_ai_request_proposes($row, $asker)
{
    return ((int) ($row['note_id'] ?? 0) <= 0) || ws_ai_talk_holds($row, $asker);
}

/**
 * Whether the person who asked has a talk with the request's assistant, where
 * a card can stand.
 *
 * @param array      $row
 * @param array|null $asker ws_ai_viewer() of the person who asked
 * @return bool
 */
function ws_ai_talk_holds($row, $asker)
{
    $assistant = (string) ($row['agent'] ?? 'claude');

    return is_array($asker) && ws_changes_ready() && ws_talk_ready()
        && (ws_talk_open_refusal(true, $assistant, !empty($asker['member']), ws_user_may_use_assistants((int) $asker['id']), ws_talk_assistant_on($assistant)) === '');
}

/**
 * Whether a person may decide a proposal where it stands: on a task whoever
 * may see it, in a channel or a talk whoever may post there.
 *
 * @param array $viewer
 * @param array $change ws_ai_changes
 * @return bool
 */
function ws_change_place_open($viewer, $change)
{
    $task_id = ((int) $change['channel_id'] === 0) ? (int) ($change['task_id'] ?? 0) : 0;

    return ($task_id > 0) ? (bool) ws_can_see_task($viewer, ws_task($task_id)) : (bool) ws_can_post_channel($viewer, ws_channel($change['channel_id']));
}

/**
 * Proposed tasks as an answer sends them, as new records of the task kind:
 * a proposed task's own row (ws_ai_drafts) stands only under a message. One
 * given to nobody is the asker's own. Pure.
 *
 * @param array[] $drafts   ws_api_claude_drafts_input()
 * @param int     $asker_id
 * @return array[] changes for ws_changes_input()
 */
function ws_ai_drafts_as_changes($drafts, $asker_id)
{
    $out = array();

    foreach ((array) $drafts as $draft) {
        $people = array_values(array_filter(array_map('intval', explode(',', (string) ($draft['assignees'] ?? '')))));
        $fields = array('title' => (string) $draft['title'], 'assignees' => $people ?: array((int) $asker_id), 'priority' => (string) $draft['priority']);

        foreach (array('description', 'due_date') as $name) {
            if ((string) ($draft[$name] ?? '') !== '') {
                $fields[$name] = (string) $draft[$name];
            }
        }

        $out[] = array('type' => 'task', 'action' => 'create', 'fields' => $fields) + array_intersect_key($draft, array('new' => 1, 'replaces' => 1));
    }

    return $out;
}

/* ---------------------------------------------------------------------------
   A request asked in a note
   ------------------------------------------------------------------------ */

/**
 * The words a request failed with, within what its line leaves of a message:
 * one longer than a message is refused, and nobody would be told.
 *
 * @param string $line the line's own text
 * @param string $said
 * @return string
 */
function ws_ai_note_said_fit($line, $said)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/fail_words.php');

    return ws_fail_cut($said, max(WS_FAIL_COLUMN_MAX, WS_MESSAGE_MAX - mb_strlen((string) $line) - 40));
}

/**
 * The line of the asker's talk a note's cards stand under, with the cards of
 * what is proposed: the one something was made under already
 * (assistant_note_cards.php), else written now.
 *
 * @param array   $row     ws_ai_requests, of a note
 * @param array[] $rows    ws_changes_input() rows, flow drafts among them
 * @param array   $options app_id, via_client_id of the assistant's words
 * @param string  $said    a sentence under the line ('' for none)
 * @return int the line's message id, 0 when it could not be written
 */
function ws_ai_note_talk_post($row, $rows, $options, $said = '')
{
    $asker = ws_ai_viewer((int) $row['requested_by']);
    $line = ws_message((int) (ws_talk_work_file((int) $row['id'])['note_line'] ?? 0));

    if ($line && ((int) $line['deleted_at'] <= 0)) {
        if ($said !== '') {
            $said = ws_ai_note_said_fit((string) $line['body'], $said);
            db("UPDATE ws_messages SET body = '" . e((string) $line['body'] . "\n\n" . $said) . "' WHERE id = '" . (int) $line['id'] . "'");
        }

        ws_changes_store(array('channel_id' => (int) $line['channel_id']) + $row, (int) $line['id'], $rows);

        return (int) $line['id'];
    }

    // A note the asker may no longer read, or locked after it asked, is not
    // named (note_lock.php).
    $note = $asker ? ws_note_for($asker, (int) $row['note_id'], 'view') : null;

    if (!$note || ws_note_locked_by_owner($note) || !ws_ai_request_proposes($row, $asker)) {
        return 0;
    }

    $title = str_replace(array('[', ']'), array('(', ')'), ws_note_title($asker, $note));
    $asked = trim(mb_substr(preg_replace('/\s+/u', ' ', ws_plain_text($asker, (string) $row['note_text'])), 0, 300));
    $text = lang(array('string' => 'Asked in the note {var:1}: {var:2}', 'vars' => array(
        '[' . $title . '](' . ws_talk_screens_base() . 'workspace_notes.php?note=' . (int) $note['id'] . ')', $asked)));

    $line = ws_ai_talk_line_send($row, $asker, $text . (($said !== '') ? "\n\n" . ws_ai_note_said_fit($text, $said) : ''), $options);

    if ($line <= 0) {
        return 0;
    }

    ws_talk_work_file_change((int) $row['id'], function ($file) use ($line) {
        $file['note_line'] = $line;

        return $file;
    });
    ws_changes_store(array('channel_id' => (int) (ws_message($line)['channel_id'] ?? 0)) + $row, $line, $rows);

    return $line;
}

/**
 * Writes a line of the asker's talk that says where something was asked.
 * Without the talk's own bell line (ws_talk_answer_send()): the asker is
 * told of the note's or the task's answer, which links here.
 *
 * @param array  $row     ws_ai_requests
 * @param array  $asker
 * @param string $text
 * @param array  $options app_id, via_client_id of the assistant's words
 * @return int the line's message id, 0 when it could not be written
 */
function ws_ai_talk_line_send($row, $asker, $text, $options)
{
    $opened = ws_talk_open($asker, (string) ($row['agent'] ?? 'claude'));
    $talk = $opened['ok'] ? ws_channel($opened['channel_id']) : null;
    $writer = $talk ? ws_talk_answer_writer($asker, $talk) : null;

    if (!$writer) {
        return 0;
    }

    $sent = ws_talk_answering($talk, function () use ($writer, $talk, $text, $options) {
        return ws_message_send($writer, $talk, $text, array('parent_id' => 0) + $options);
    });

    return empty($sent['ok']) ? 0 : (int) $sent['message_id'];
}

/**
 * How many things a note's request made (assistant_note_cards.php).
 *
 * @param array $row
 * @return int
 */
function ws_ai_note_made_of($row)
{
    ws_ai_cards_load();

    return ws_ai_note_made_count(ws_talk_work_file((int) $row['id']), ws_talk_pieces_read((int) $row['requested_by']), (int) $row['id']);
}

/**
 * Takes away the talk's line of a note's request that made nothing after
 * all: a drawing was refused once its line stood.
 *
 * @param array $row
 */
function ws_ai_note_line_drop($row)
{
    $line = (int) (ws_talk_work_file((int) $row['id'])['note_line'] ?? 0);

    if ($line > 0) {
        db("UPDATE ws_messages SET body = '', deleted_at = '" . time() . "' WHERE id = '" . $line . "' AND deleted_at = 0");
        db("DELETE FROM ws_refs WHERE source_type = 'message' AND source_id = '" . $line . "'");
    }
}

/**
 * Closes a request asked in a note with its answer, once: the words are kept
 * for the note; what it proposes and made and a missing permission go to the
 * asker's talk first, so the note is never written without its link.
 *
 * @param array   $row
 * @param string  $text
 * @param array[] $rows    ws_changes_input() rows
 * @param array   $options ws_ai_note_talk_post()
 * @param array[] $pages   Pinegrap AI's page proposals; Claude's are kept already
 * @return array ok, closed (this call closed it), error (what is proposed
 *               has no place to stand)
 */
function ws_ai_note_answer($row, $text, $rows, $options, $pages = array())
{
    $id = (int) $row['id'];
    $lock = 'pg_ws_note_answer_' . $id;

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 10)") !== 1) {
        return array('ok' => true, 'closed' => false, 'error' => '');
    }

    try {
        // Answered by another call, or cancelled, while this one waited.
        if (!in_array((string) db_value("SELECT status FROM ws_ai_requests WHERE id = '" . $id . "'"), array('queued', 'sent', 'running'), true)) {
            return array('ok' => true, 'closed' => false, 'error' => '');
        }

        ws_ai_cards_load();
        $text = ws_answer_tags_said($text, (int) $row['requested_by'], (int) $row['channel_id']);
        $line = 0;
        $kept = ws_ai_pages_unplaced($id);

        if ($rows || $pages || ($kept > 0) || !empty(ws_talk_work_file($id)['permission']) || (ws_ai_note_made_of($row) > 0)) {
            $line = ws_ai_note_talk_post($row, $rows, $options);

            if (($line === 0) && ($rows || $pages)) {
                return array('ok' => false, 'closed' => false, 'error' => lang('What is proposed has no place to stand: the person who asked has no talk with the assistant. Answer with text only.'));
            }

            ws_ai_pages_place($row, $text, $pages, $line, (int) ($options['app_id'] ?? 0));

            if (($line === 0) && ($kept > 0)) {
                ws_ai_pages_drop($id);
                $text = ws_ai_new_worded($text, lang('No proposal stands under this answer.'));
            }
        } else {
            ws_ai_note_line_drop($row);
        }

        db("UPDATE ws_ai_requests SET status = 'answered', note_reply = '" . e(ws_tokens_normalise(trim((string) $text))) . "', reply_message_id = '" . $line . "',
                answered_at = '" . time() . "', claimed_at = IF(claimed_at = 0, '" . time() . "', claimed_at), error = '', ai_state = NULL
            WHERE id = '" . $id . "' AND status IN ('queued', 'sent', 'running')");

        return array('ok' => true, 'closed' => (mysqli_affected_rows(db::$con) > 0), 'error' => '');
    } finally {
        db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");
    }
}

/**
 * A request asked in a note that was given up: the card of a missing
 * permission and what was made before stand in the asker's talk, and the
 * reason the note's screen shows says so. Any other failure stays the note's
 * alone.
 *
 * @param array  $row
 * @param string $reason
 * @param array  $options ws_ai_note_talk_post()
 */
function ws_ai_note_failed($row, $reason, $options)
{
    if ((int) ($row['note_id'] ?? 0) <= 0) {
        return;
    }

    $made = ws_ai_note_made_of($row);

    if (($made === 0) && empty(ws_talk_work_file((int) $row['id'])['permission'])) {
        ws_ai_note_line_drop($row);

        return;
    }

    $line = ws_ai_note_talk_post($row, array(), $options, (string) $reason);

    if ($line > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/fail_words.php');

        db("UPDATE ws_ai_requests SET reply_message_id = '" . $line . "',
                " . ws_fail_columns(trim($reason . ' ' . ws_ai_note_line_words($row, 0, $made) . '.')) . "
            WHERE id = '" . (int) $row['id'] . "' AND status = 'failed'");
    }
}

/**
 * The words of the note's one line, which names whose talk it is: a shared
 * note is read by others too.
 *
 * @param array $row
 * @param int   $count how many proposals stand there
 * @param int   $made  how many things made stand there; 0 and no proposal is
 *                     a permission asked for alone
 * @return string
 */
function ws_ai_note_line_words($row, $count, $made = 0)
{
    $vars = array(str_replace(array('[', ']'), array('(', ')'), ws_person_name((int) $row['requested_by'])), ws_talk_assistant_name((string) ($row['agent'] ?? 'claude')), (int) $count, (int) $made);

    if ((int) $made > 0) {
        return ((int) $count > 0)
            ? lang(array('string' => 'In the talk of {var:1} with {var:2}: proposals ({var:3}) and what was made ({var:4})', 'vars' => $vars))
            : lang(array('string' => 'Made in the talk of {var:1} with {var:2}: {var:3}', 'vars' => array($vars[0], $vars[1], (int) $made)));
    }

    return ((int) $count > 0)
        ? lang(array('string' => 'Proposals in the talk of {var:1} with {var:2}: {var:3}', 'vars' => $vars))
        : lang(array('string' => 'A permission is asked for in the talk of {var:1} with {var:2}', 'vars' => $vars));
}

/**
 * The line an answer written into a note ends with: a link to the cards in
 * the asker's talk, '' for an answer that has none.
 *
 * @param array $row ws_ai_requests, answered
 * @return string
 */
function ws_ai_note_line($row)
{
    $line = ((int) ($row['reply_message_id'] ?? 0) > 0) ? ws_message((int) $row['reply_message_id']) : null;

    if (!$line) {
        return '';
    }

    ws_ai_cards_load();
    $made = ws_ai_note_made_of($row);
    $count = (int) db_value("SELECT COUNT(*) FROM ws_ai_changes WHERE request_id = '" . (int) $row['id'] . "' AND message_id = '" . (int) $line['id'] . "'")
        + (int) (ws_ai_pages_places(array((int) $row['id']))[(int) $row['id']]['count'] ?? 0);

    return ws_ai_talk_line_link(ws_ai_note_line_words($row, $count, $made), (int) $line['channel_id'], (int) $line['id']);
}

/**
 * A Markdown link to a line of a talk.
 *
 * @param string $words
 * @param int    $channel_id
 * @param int    $message_id
 * @return string
 */
function ws_ai_talk_line_link($words, $channel_id, $message_id)
{
    return '[' . $words . '](' . ws_talk_screens_base() . 'workspace.php?channel=' . (int) $channel_id . '&message=' . (int) $message_id . ')';
}
