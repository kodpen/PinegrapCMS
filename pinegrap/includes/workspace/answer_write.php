<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - an assistant's answer and the close of the request it answers,
 * written together or not at all, and the wake of the agents an app agent's
 * answer names, finished when the process that wrote the answer ended before
 * it. Loaded by whoever calls it: ws_message_send() with its closes option
 * and the answer routes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// A wake left unfinished is taken up again at most this many times, so one
// that ends its process every time does not hold up the general job.
if (!defined('WS_ANSWER_WAKE_TRIES')) {
    define('WS_ANSWER_WAKE_TRIES', 3);
}

/**
 * Closes a request as answered: only an open one, so of two answers sent at
 * once, or one racing a person's Cancel, the day's expiry or a clear, one
 * closes it. Pure.
 *
 * @param int $request_id
 * @param int $now
 * @return string SQL
 */
function ws_answer_close_sql($request_id, $now)
{
    return "UPDATE ws_ai_requests SET status = 'answered', reply_message_id = 0,
            answered_at = '" . (int) $now . "', claimed_at = IF(claimed_at = 0, '" . (int) $now . "', claimed_at), error = ''
        WHERE id = '" . (int) $request_id . "' AND status IN ('queued', 'sent', 'running')";
}

/**
 * Writes an answer's message and closes its request in one transaction: a
 * process that ends half way leaves the request open and no message. Nothing
 * that reaches outside the database and no other transaction may run in
 * here; a START TRANSACTION in a callback would commit this one.
 *
 * @param string $insert the INSERT of the message
 * @param array  $closes request_id; wake_by: the writer's user id when the
 *                       answer wakes the agents it names (ws_answer_wake());
 *                       before: callable, run once the request is closed,
 *                       its text refuses the answer ('' lets it on);
 *                       after: callable given the message's id, for the rows
 *                       that belong to the answer
 * @return array ok, message_id, code ('' | closed | refused | failed), error
 */
function ws_answer_write($insert, $closes)
{
    $id = (int) $closes['request_id'];
    $not = function ($code, $error) {
        return array('ok' => false, 'message_id' => 0, 'code' => $code, 'error' => $error);
    };
    // A failed query is thrown, not shown: everything before it is undone.
    $throws = pg_error_throws();
    pg_error_throws(true);

    try {
        db("START TRANSACTION");
        db(ws_answer_close_sql($id, time()));

        if (mysqli_affected_rows(db::$con) < 1) {
            db("ROLLBACK");

            return $not('closed', lang('This request is already closed.'));
        }

        $refused = isset($closes['before']) ? (string) call_user_func($closes['before']) : '';

        if ($refused !== '') {
            db("ROLLBACK");

            return $not('refused', $refused);
        }

        db($insert);
        $message_id = (int) mysqli_insert_id(db::$con);

        if ($message_id <= 0) {
            throw new RuntimeException('No message id.');
        }

        // The answer takes the progress note's place. Read here, as a note
        // may have been written since the caller read the request.
        $state = ws_agent_progress_state(db_value("SELECT ai_state FROM ws_ai_requests WHERE id = '" . $id . "'"), '', 0);
        $state = isset($closes['wake_by']) ? ws_answer_wake_state($state, array('by' => (int) $closes['wake_by'], 'tries' => 0)) : $state;

        db("UPDATE ws_ai_requests SET reply_message_id = '" . $message_id . "', ai_state = " . (($state === null) ? 'NULL' : "'" . e($state) . "'") . "
            WHERE id = '" . $id . "'");

        if (isset($closes['after'])) {
            call_user_func($closes['after'], $message_id);
        }

        db("COMMIT");
    } catch (\Throwable $error) {
        @mysqli_query(db::$con, "ROLLBACK");
        error_log('Pinegrap: the answer to request ' . $id . ' was not written: ' . $error->getMessage());

        return $not('failed', lang('The message could not be saved.'));
    } finally {
        pg_error_throws($throws);
    }

    return array('ok' => true, 'message_id' => $message_id, 'code' => '', 'error' => '');
}

/**
 * The ai_state with the mark of an answer whose agents are still to be
 * woken, or without it when $mark is null; the rest of the state is kept and
 * null is left when nothing is. Pure.
 *
 * @param string|null $ai_state
 * @param array|null  $mark by (the user id the wakes are asked as), tries
 * @return string|null
 */
function ws_answer_wake_state($ai_state, $mark)
{
    $state = json_decode((string) $ai_state, true);
    $state = is_array($state) ? $state : array();

    unset($state['answer_wake']);

    if ($mark !== null) {
        $state['answer_wake'] = array('by' => (int) $mark['by'], 'tries' => (int) $mark['tries']);
    }

    return $state ? json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
}

/**
 * The mark ws_answer_wake_state() put on an answered request, or null. Pure.
 *
 * @param array $row ws_ai_requests: status, reply_message_id, ai_state
 * @return array|null by, tries
 */
function ws_answer_wake_of($row)
{
    $state = json_decode((string) ($row['ai_state'] ?? ''), true);

    if (((string) ($row['status'] ?? '') !== 'answered') || ((int) ($row['reply_message_id'] ?? 0) <= 0) || !isset($state['answer_wake']['by'])) {
        return null;
    }

    return array('by' => (int) $state['answer_wake']['by'], 'tries' => (int) ($state['answer_wake']['tries'] ?? 0));
}

/** Writes the mark of an answered request, or takes it off with null. */
function ws_answer_wake_mark($request_id, $mark)
{
    $state = ws_answer_wake_state(db_value("SELECT ai_state FROM ws_ai_requests WHERE id = '" . (int) $request_id . "'"), $mark);

    db("UPDATE ws_ai_requests SET ai_state = " . (($state === null) ? 'NULL' : "'" . e($state) . "'") . " WHERE id = '" . (int) $request_id . "'");
}

/**
 * Takes the lock a request is answered and its agents are woken under. The
 * database gives it back when the process that holds it ends, so a mark whose
 * lock is free was left by a process that is gone.
 *
 * @param int $request_id
 * @param int $wait seconds
 * @return bool
 */
function ws_answer_lock($request_id, $wait)
{
    return (int) db_value("SELECT GET_LOCK(" . ws_answer_lock_name($request_id) . ", " . (int) $wait . ")") === 1;
}

function ws_answer_unlock($request_id)
{
    db_value("SELECT RELEASE_LOCK(" . ws_answer_lock_name($request_id) . ")");
}

// GET_LOCK names belong to the whole database server, hence the database.
function ws_answer_lock_name($request_id)
{
    return "CONCAT('pg_ws_answer_', MD5(CONCAT(DATABASE(), ':', " . (int) $request_id . ")))";
}

/**
 * The agents that have a request for a message already: made for it, waiting
 * at the hourly brake, or handed over with later messages. Pure.
 *
 * @param array[] $rows       ws_ai_requests: agent, message_id, task_id, note_text
 * @param int     $message_id
 * @return string[] agent:<id> | model:<id>
 */
function ws_answer_wake_had($rows, $message_id)
{
    $had = array();

    foreach ($rows as $row) {
        $asks = array_merge(array((int) $row['message_id']), array_map('intval', array_column(ws_agent_waited_of($row), 'message_id')));

        if (in_array((int) $message_id, $asks, true)) {
            $had[] = ws_agent_wait_target($row['agent']) ?: (string) $row['agent'];
        }
    }

    return array_values(array_unique($had));
}

/**
 * Wakes the agents an answer names, the asking one included, or the one whose
 * rule wakes it on answers to its messages, and turns the eye on the question
 * into a tick. Under ws_answer_lock(); the mark goes last.
 *
 * @param array    $row      ws_ai_requests, answered
 * @param int      $app_id   the answering agent's application
 * @param array    $writer   id: who the answer was written through
 * @param array    $channel
 * @param int      $reply_id
 * @param string   $text
 * @param string[] $had      agents not to wake again
 * @return array ws_agent_after_app_send()'s
 */
function ws_answer_wake($row, $app_id, $writer, $channel, $reply_id, $text, $had = array())
{
    $asked = ws_agent_after_app_send($writer, $channel, $reply_id, $text, $had);

    ws_agent_react((int) $app_id, (int) $row['message_id'], '👀', false);
    ws_agent_react((int) $app_id, (int) $row['message_id'], '✅', true);
    ws_answer_wake_mark((int) $row['id'], null);

    return $asked;
}

/**
 * Finishes what the process that wrote an answer did not come to: the agents
 * without a request are woken, a push door not knocked since its request was
 * made is, and the question gets its tick. Nothing while that process is
 * still at work, and nothing without the mark.
 *
 * @param int $request_id
 * @return string[] the agents woken
 */
function ws_answer_wake_finish($request_id)
{
    $request_id = (int) $request_id;

    if (!ws_answer_lock($request_id, 0)) {
        return array();
    }

    try {
        $row = db_item("SELECT * FROM ws_ai_requests WHERE id = '" . $request_id . "'");
        $mark = is_array($row) ? ws_answer_wake_of($row) : null;

        if (!$mark) {
            return array();
        }

        $reply = ws_message((int) $row['reply_message_id']);
        $channel = $reply ? ws_channel((int) $reply['channel_id']) : null;

        // Deleted, cleared away or given up: nobody is woken for it.
        if (!$channel || ((int) $reply['deleted_at'] > 0) || ws_message_kept((int) $reply['id']) || ($mark['tries'] >= WS_ANSWER_WAKE_TRIES)) {
            ws_answer_wake_mark($request_id, null);

            return array();
        }

        ws_answer_wake_mark($request_id, array('by' => $mark['by'], 'tries' => $mark['tries'] + 1));

        $rows = (array) db_items("SELECT id, agent, status, message_id, task_id, note_text, created_at FROM ws_ai_requests
            WHERE channel_id = '" . (int) $channel['id'] . "' AND message_id >= '" . (int) $reply['id'] . "' ORDER BY id LIMIT 500");

        foreach ($rows as $made) {
            $parsed = (((int) $made['message_id'] === (int) $reply['id']) && ((string) $made['status'] === 'queued')) ? ws_agent_request_parse((string) $made['agent']) : null;
            $door = $parsed ? db_item("SELECT * FROM ws_agents WHERE id = '" . $parsed['id'] . "' AND kind = 'app' AND status = 'active' AND door_kind = 'push'
                AND door_last_knock < '" . (int) $made['created_at'] . "'") : null;

            if (is_array($door)) {
                ws_agent_knock($door, (int) $made['id']);
            }
        }

        $asked = ws_answer_wake($row, (int) $reply['sender_id'], array('id' => $mark['by']), $channel, (int) $reply['id'], (string) $reply['body'],
            ws_answer_wake_had($rows, (int) $reply['id']));

        // A flow's agent box waiting on this request goes on (flow_agent_box.php).
        if (function_exists('ws_step_agent_request_closed')) {
            ws_step_agent_request_closed($request_id);
        }

        ws_claude_added_settle($row);

        return $asked['agents'];
    } finally {
        ws_answer_unlock($request_id);
    }
}
