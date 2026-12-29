<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Panel actions - the panel's Assistant column (includes/fn/assistant_panel.php).
 *
 *   pg_panel_assistant_panel_state  the column open or shut for the session
 *   pg_panel_assistant_talk_plans   "Read my plans" on or off for the session
 *   pg_panel_assistant_talk_past    "Look in my past conversations" on or off
 *   pg_panel_assistant_leaves       what the person allowed the assistant for
 *                                   good, and one of them taken back
 *   pg_panel_assistant_talk_open    the talk as the column first draws it
 *   pg_panel_assistant_talk_send    a line into the talk
 *   pg_panel_assistant_talk_attach  a file into the talk ("+")
 *   pg_panel_assistant_talk_sync    the lines after the last one drawn
 *   pg_panel_assistant_talk_stop    the talk's open requests stopped
 *   pg_panel_assistant_talk_short   the short answer under a line written while it works
 *   pg_panel_assistant_talk_command a command typed with "/", run for the talk
 *   pg_panel_assistant_conversations the person's conversations, a page of the list
 *   pg_panel_assistant_conversation one of them opened to read
 *   pg_panel_assistant_conversation_rename its name
 *   pg_panel_assistant_conversation_pin keeps it at the top, or no more
 *   pg_panel_assistant_conversation_continue goes on with it, with the same assistant or another
 *   pg_panel_assistant_conversation_delete deletes one, or all of them, for good
 *   pg_panel_assistant_conversation_note "Save as note"
 *   pg_panel_assistant_talk_decide  Apply, Dismiss or Undo on a proposal's card
 *   pg_panel_assistant_permission_give  "Give the permission" on the card
 *                                   "Permission needed", confirmed
 *   pg_panel_assistant_talk_filled  what the column wrote of an answer's fill
 *   pg_panel_assistant_screen       a look at the screen from outside the talk
 *                                   answered, its waiting fill drawn or decided
 *   pg_panel_assistant_talk_leave   a button of a job's leave card
 *   pg_panel_assistant_talk_piece   a piece drawn in the background by this tab
 *   pg_panel_assistant_talk_canvas  an assistant's operations taken and answered by the open canvas
 *   pg_panel_assistant_channel_sync  the reader's pieces waiting in a channel or on a task
 *   pg_panel_assistant_channel_again "Draw again" under an answer in a channel or a run on a task
 *   pg_panel_assistant_setup        the assistants an @ list names that are not set up
 *   pg_panel_assistant_talk_download a design's, a presentation's or a document's download
 *
 * Every role with a seat in the Workspace may use them: they are exempt
 * from the general gate and check the session, the token and the
 * Workspace's gate here, in that order; the talk's own gates
 * (ws_can_read_channel(), ws_talk_open()) decide the rest.
 *
 * Called by pg_panel_dispatch() (includes/panel/actions.php); see that file
 * for the contract.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_PANEL_ACTIONS')) {
    exit;
}

// Loaded with the file: a handler names its function before the gate runs.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');

/**
 * The session before anything else: a request without one gets the JSON
 * refusal, never a redirect to the sign-in page.
 *
 * @return void
 */
function pg_panel_assistant_session()
{
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
}

/**
 * After the session and the token (checked by each handler): the person
 * with a seat in the Workspace, or a refusal answered and the request
 * ended.
 *
 * @param bool $session_kept keep the session open to write it
 * @return array validate_user()
 */
function pg_panel_assistant_gate($session_kept = false)
{
    global $user;

    $user = validate_user();

    if (!$session_kept) {
        session_write_close();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');

    if (pg_dashboard_workspace_rights($user) === null) {
        respond(array('status' => 'error', 'message' => lang('Access denied')));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_view.php');

    return $user;
}

function pg_panel_assistant_panel_state($request, $action)
{
    pg_panel_assistant_session();
    validate_token();
    $user = pg_panel_assistant_gate(true);

    // Open or shut, the picker's choice and "Watch my screen" when sent.
    $kept = pg_assistant_panel_state_keep($request, (int) $user['id']);
    // Kept for the process that writes an answer too: it cannot read the session.
    if (isset($request['open'])) {
        pg_assistant_panel_mark((int) $user['id'], !empty($request['open']));
    }

    respond(array('status' => 'success', 'data' => $kept));
}

function pg_panel_assistant_talk_plans($request, $action)
{
    pg_panel_assistant_session();
    validate_token();
    $user = pg_panel_assistant_gate(true);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_own_plans.php');
    respond(array('status' => 'success', 'data' => array('on' => ws_ai_own_plans_keep_switch(!empty($request['on']), (int) $user['id']))));
}

function pg_panel_assistant_talk_past($request, $action)
{
    pg_panel_assistant_session();
    validate_token();
    $user = pg_panel_assistant_gate(true);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_past.php');
    respond(array('status' => 'success', 'data' => array('on' => ws_past_keep((int) $user['id'], !empty($request['on'])))));
}

function pg_panel_assistant_leaves($request, $action)
{
    pg_panel_assistant_session();
    validate_token();
    respond(pg_assistant_panel_leaves(pg_panel_assistant_gate(), $request));
}

function pg_panel_assistant_talk_open($request, $action)
{
    pg_panel_assistant_session();
    validate_token();
    respond(pg_assistant_talk_open(pg_panel_assistant_gate(), $request));
}

/**
 * A line just sent from the column keeps the open form's fields it was sent
 * with, for fill_screen (ai_screen_fill.php).
 *
 * @param array $answer  pg_assistant_talk_send()'s or _attach()'s
 * @param array $request
 * @return array the answer
 */
function pg_panel_assistant_line_fields($answer, $request)
{
    global $user;

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_screen_fill.php');

    if ((($answer['status'] ?? '') === 'success') && function_exists('ws_ai_fill_line_keep')) {
        ws_ai_fill_line_keep((int) ($answer['data']['message_id'] ?? 0), (int) ($user['id'] ?? 0), $request);
    }

    return $answer;
}

function pg_panel_assistant_talk_filled($request, $action)
{
    pg_panel_assistant_session();
    validate_token();
    $user = pg_panel_assistant_gate();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_screen_fill.php');
    respond(ws_ai_fill_report(ws_viewer($user), $request));
}

function pg_panel_assistant_screen($request, $action)
{
    pg_panel_assistant_session();
    validate_token();
    $user = pg_panel_assistant_gate();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_screen_outside.php');
    respond(ws_ai_outside_act(ws_viewer($user), $request));
}

/**
 * A line into the talk, written once: sent again under the same send_key
 * after its answer was lost, it is given that answer (sent_once.php).
 *
 * @param array    $user    pg_panel_assistant_gate()
 * @param string   $action  assistant_talk_send or assistant_talk_attach
 * @param array    $request
 * @param callable $write   pg_assistant_talk_send() or _attach()
 * @return array the answer
 */
function pg_panel_assistant_line_once($user, $action, $request, $write)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/panel/sent_once.php');

    return pg_panel_sent_once($action, $request, (int) $user['id'], function () use ($write, $user, $request) {
        return pg_panel_assistant_line_fields($write($user, $request), $request);
    });
}

function pg_panel_assistant_talk_send($request, $action)
{
    pg_panel_assistant_session();
    validate_token();
    respond(pg_panel_assistant_line_once(pg_panel_assistant_gate(), $action, $request, 'pg_assistant_talk_send'));
}

function pg_panel_assistant_talk_attach($request, $action)
{
    pg_panel_assistant_session();
    validate_token();
    respond(pg_panel_assistant_line_once(pg_panel_assistant_gate(), $action, $request, 'pg_assistant_talk_attach'));
}

function pg_panel_assistant_talk_sync($request, $action)
{
    pg_panel_assistant_session();
    validate_token();
    respond(pg_assistant_talk_sync(pg_panel_assistant_gate(), $request));
}

function pg_panel_assistant_talk_stop($request, $action)
{
    pg_panel_assistant_session();
    validate_token();
    respond(pg_assistant_talk_stop(pg_panel_assistant_gate(), $request));
}

function pg_panel_assistant_talk_short($request, $action)
{
    pg_panel_assistant_session();
    validate_token();
    respond(pg_assistant_talk_short(pg_panel_assistant_gate(), $request));
}

function pg_panel_assistant_talk_decide($request, $action)
{
    pg_panel_assistant_session();
    validate_token();
    respond(pg_assistant_talk_decide(pg_panel_assistant_gate(), $request));
}

function pg_panel_assistant_permission_give($request, $action)
{
    pg_panel_assistant_session();
    validate_token();
    $user = pg_panel_assistant_gate();

    // The same press beside a duty of the Site keeper, which has no request.
    if (isset($request['duty'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_lacking.php');
        respond(ws_keeper_lacking_give(ws_viewer($user), $request));
    }

    $done = ws_ai_permission_give($user, $request['card'] ?? '');

    // A refused press brings the card as it stands now, for the window to
    // draw in place of the one that was pressed.
    respond($done['ok']
        ? array('status' => 'success', 'data' => array('card' => $done['card']))
        : array('status' => $done['card'] ? 'success' : 'error', 'message' => $done['error'], 'data' => array('card' => $done['card'], 'refused' => $done['error'])));
}

function pg_panel_assistant_talk_answers($request, $action)
{
    pg_panel_assistant_session();
    validate_token();
    // A yes to the question about the screen writes the session's switch.
    respond(pg_assistant_talk_answers(pg_panel_assistant_gate(!empty($request['watch'])), $request));
}

function pg_panel_assistant_talk_leave($request, $action)
{
    pg_panel_assistant_session();
    validate_token();
    respond(pg_assistant_talk_leave(pg_panel_assistant_gate(), $request));
}

function pg_panel_assistant_talk_piece($request, $action)
{
    pg_panel_assistant_session();
    validate_token();
    respond(pg_assistant_talk_piece(pg_panel_assistant_gate(), $request));
}

function pg_panel_assistant_talk_canvas($request, $action)
{
    pg_panel_assistant_session();
    validate_token();
    respond(pg_assistant_talk_canvas_live(pg_panel_assistant_gate(), $request));
}

function pg_panel_assistant_channel_sync($request, $action)
{
    pg_panel_assistant_session();
    validate_token();
    // Loads the module, before a function of it is called.
    $user = pg_panel_assistant_gate();
    ws_ai_cards_load();
    respond(ws_ai_made_sync($user, $request));
}

function pg_panel_assistant_channel_again($request, $action)
{
    pg_panel_assistant_session();
    validate_token();
    $user = pg_panel_assistant_gate();
    ws_ai_cards_load();
    $done = ((int) ($request['request_id'] ?? 0) > 0) ? ws_ai_made_again_task($user, (int) $request['request_id'])
        : ws_ai_made_again($user, (int) ($request['message_id'] ?? 0));
    respond(array('status' => $done['ok'] ? 'success' : 'error', 'message' => $done['error']));
}

function pg_panel_assistant_talk_download($request, $action)
{
    pg_panel_assistant_session();
    validate_token();
    $user = pg_panel_assistant_gate();
    respond(ws_talk_download(ws_viewer($user), $request));
}

function pg_panel_assistant_talk_command($request, $action)
{
    pg_panel_assistant_session();
    validate_token();
    respond(pg_assistant_talk_command(pg_panel_assistant_gate(), $request));
}

function pg_panel_assistant_conversations($request, $action)
{
    pg_panel_assistant_session();
    validate_token();
    $user = pg_panel_assistant_gate();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_conversations_view.php');
    respond(ws_conversations_answer(ws_viewer($user), $request));
}

function pg_panel_assistant_conversation($request, $action)
{
    pg_panel_assistant_session();
    validate_token();
    $user = pg_panel_assistant_gate();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_conversations_view.php');
    respond(ws_conversation_answer(ws_viewer($user), $request));
}

function pg_panel_assistant_conversation_rename($request, $action)
{
    pg_panel_assistant_session();
    validate_token();
    $user = pg_panel_assistant_gate();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_conversations_view.php');
    respond(ws_conversation_rename(ws_viewer($user), $request));
}

function pg_panel_assistant_conversation_pin($request, $action)
{
    pg_panel_assistant_session();
    validate_token();
    $user = pg_panel_assistant_gate();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_conversations_view.php');
    respond(ws_conversation_pin(ws_viewer($user), $request));
}

function pg_panel_assistant_conversation_continue($request, $action)
{
    pg_panel_assistant_session();
    validate_token();
    $user = pg_panel_assistant_gate();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_conversations_view.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_continue.php');
    respond(ws_conversation_continue(ws_viewer($user), $request));
}

function pg_panel_assistant_conversation_delete($request, $action)
{
    pg_panel_assistant_session();
    validate_token();
    $user = pg_panel_assistant_gate();
    ws_ai_cards_load();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_conversations_view.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_conversation_delete.php');
    respond(ws_conversation_delete(ws_viewer($user), $request));
}

function pg_panel_assistant_conversation_note($request, $action)
{
    pg_panel_assistant_session();
    validate_token();
    $user = pg_panel_assistant_gate();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_conversations_note.php');
    respond(ws_conversation_note(ws_viewer($user), $request));
}

/**
 * The assistants that are not set up, for the @ list of a channel
 * (channel_id), a note, a task or a talk. Nothing is written: whether the
 * reader may set one up is read from their account here.
 */
function pg_panel_assistant_setup($request, $action)
{
    pg_panel_assistant_session();
    validate_token();
    $user = pg_panel_assistant_gate();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_setup.php');

    respond(array('status' => 'success', 'data' => ws_setup_payload(ws_viewer($user), (int) ($request['channel_id'] ?? 0))));
}
