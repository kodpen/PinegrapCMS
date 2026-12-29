<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Panel actions - a write sent again after its answer was lost.
 *
 * A connection that drops after the server has done the work leaves the
 * screen without an answer, and the person (or the screen itself, once)
 * sends the same thing again. The Workspace screens, the talks with an
 * assistant and the File Manager's upload name each such write with a send_key
 * (assets/js/workspace_send_key.js); the first request's
 * answer is kept under that key, and the same key again is given that answer
 * instead of a second message, task, note or file.
 *
 *   pg_panel_sent_once($action, $request, $user_id, $run)
 *
 * The answers lie in the API's short-lived store api_idempotency as app_id 0
 * (no application has it), marked in request_hash. A row with status_code 0
 * is a write still running. A store that cannot be read or written never
 * refuses a write: it runs as it did without a key.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// How long an answer is kept, in seconds.
define('PG_PANEL_SENT_ONCE_TTL', 900);

// How long a write that has not answered is believed to be running.
define('PG_PANEL_SENT_ONCE_RUNNING', 300);

// How long a request waits for the first one's answer.
define('PG_PANEL_SENT_ONCE_WAIT', 20);

/**
 * The actions that make a record each time they are asked. The others may be
 * asked twice without harm.
 *
 * @return string[]
 */
function pg_panel_sent_once_actions()
{
    return array(
        'ws_mail_new',
        'ws_mail_reply',
        'ws_sms_reply',
        'ws_whatsapp_reply',
        'ai_ask',
        'assistant_talk_attach',
        'assistant_talk_send',
        'chat_attach',
        'chat_send',
        'explorer_upload',
        'ws_approval_create',
        'ws_attach',
        'ws_channel_create',
        'ws_channel_customer_followup',
        'ws_contact_followup',
        'ws_event_save',
        'ws_file_office_copy',
        'ws_file_office_new',
        'ws_file_office_save',
        'ws_file_text_save',
        'ws_flow_create',
        'ws_forward',
        'ws_guest_send',
        'ws_library_attach',
        'ws_memory_save',
        'ws_note_file',
        'ws_note_save',
        'ws_personal_plan_save',
        'ws_poll_again',
        'ws_poll_create',
        'ws_record_create',
        'ws_saved_reply_save',
        'ws_scheduled_message_save',
        'ws_send',
        'ws_task_approval_create',
        'ws_task_item_add',
        'ws_task_note_add',
        'ws_task_save',
        'ws_task_time_add',
        'ws_template_apply',
        'design_save',
    );
}

/**
 * The store's name of a request: '' for an action or a key that takes no
 * part. The person is in it, so nobody is given another one's answer; the
 * person of ws_guest_send is a guest of a Workspace room (ws_guests).
 *
 * @param mixed $action
 * @param array $request
 * @param int   $user_id
 * @return string
 */
function pg_panel_sent_once_slot($action, $request, $user_id)
{
    $key = $request['send_key'] ?? '';

    if (((int) $user_id < 1) || !is_string($key) || !preg_match('/^[A-Za-z0-9_-]{16,64}\z/', $key)
        || !in_array($action, pg_panel_sent_once_actions(), true)) {
        return '';
    }

    return hash('sha256', 'panel:' . (int) $user_id . ':' . $action . ':' . $key);
}

/**
 * What the row on file for a slot says: 'run' (none, or one too old),
 * 'wait' (the first request still runs) or 'answer'.
 *
 * @param array|null $row status_code, created_timestamp
 * @param int        $now
 * @return string
 */
function pg_panel_sent_once_decision($row, $now)
{
    if (!is_array($row)) {
        return 'run';
    }

    $age = (int) $now - (int) $row['created_timestamp'];

    if ((int) $row['status_code'] === 0) {
        return ($age > PG_PANEL_SENT_ONCE_RUNNING) ? 'run' : 'wait';
    }

    return ($age > PG_PANEL_SENT_ONCE_TTL) ? 'run' : 'answer';
}

/**
 * Runs a write once per send_key and answers what it answered.
 *
 * @param mixed    $action
 * @param mixed    $request
 * @param int      $user_id
 * @param callable $run     does the write, returns the action's answer
 * @return array
 */
function pg_panel_sent_once($action, $request, $user_id, $run)
{
    $slot = pg_panel_sent_once_slot($action, is_array($request) ? $request : array(), $user_id);

    if ($slot === '') {
        return $run();
    }

    $until = time() + PG_PANEL_SENT_ONCE_WAIT;

    while (true) {
        $result = db_q("SELECT status_code, response, created_timestamp FROM api_idempotency WHERE app_id = 0 AND idem_key = ?", array($slot));

        if (!$result) {
            return $run();
        }

        $row = mysqli_fetch_assoc($result);
        $decision = pg_panel_sent_once_decision($row ? $row : null, time());

        if ($decision === 'answer') {
            $answer = json_decode((string) $row['response'], true);

            return is_array($answer) ? $answer : $run();
        }

        if ($decision === 'run') {
            break;
        }

        if (time() >= $until) {
            return array('status' => 'error', 'code' => 'still_running', 'message' => lang('The first request is still being carried out. Look in a moment whether it is done.'));
        }

        // The session's lock is not held while waiting.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        usleep(250000);
    }

    // Answers past their time, this slot's own among them.
    db_q("DELETE FROM api_idempotency WHERE app_id = 0 AND request_hash = 'panel' AND created_timestamp < ? AND status_code <> 0", array(time() - PG_PANEL_SENT_ONCE_TTL));
    db_q("DELETE FROM api_idempotency WHERE app_id = 0 AND request_hash = 'panel' AND created_timestamp < ? AND status_code = 0", array(time() - PG_PANEL_SENT_ONCE_RUNNING));

    // The unique key lets one of two requests at the same moment in.
    $taken = db_q("INSERT IGNORE INTO api_idempotency (app_id, idem_key, request_hash, status_code, response, created_timestamp) VALUES (0, ?, 'panel', 0, NULL, ?)", array($slot, time()));

    if ($taken && (mysqli_affected_rows(db::$con) === 0)) {
        return pg_panel_sent_once($action, $request, $user_id, $run);
    }

    $kept = false;

    // A refusal, a fatal error or a body that ends the request itself keeps
    // nothing: sent again, the write is tried again.
    $forget = function () use ($slot, &$kept) {
        if (!$kept) {
            $kept = true;
            db_q("DELETE FROM api_idempotency WHERE app_id = 0 AND idem_key = ? AND status_code = 0", array($slot));
        }
    };

    register_shutdown_function($forget);

    $answer = $run();
    $json = (is_array($answer) && (($answer['status'] ?? '') === 'success')) ? json_encode($answer) : false;

    if (is_string($json) && db_q("UPDATE api_idempotency SET status_code = 200, response = ?, created_timestamp = ? WHERE app_id = 0 AND idem_key = ?", array($json, time(), $slot))) {
        $kept = true;
    } else {
        $forget();
    }

    return $answer;
}
