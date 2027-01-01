<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the panel's AJAX door (api.php, every action named ws_*).
 *
 * api.php has already checked the session and the form token; everything the
 * workspace itself decides - who may read, write, manage - is decided here and
 * in access.php. Every answer is JSON, errors included.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

/**
 * @param string $message
 * @param string $field
 * @return array
 */
function ws_action_error($message, $field = '')
{
    return array('status' => 'error', 'message' => $message, 'field' => $field);
}

/**
 * The refusal of a note behind the person's closed notes lock (code
 * note_locked, with the note's id and title for the lock pane); null when
 * the person may go on (note_lock.php's ws_note_lock_gate()).
 *
 * @param array $viewer
 * @param array $note
 * @return array|null
 */
function ws_action_note_locked($viewer, $note)
{
    $error = (is_array($note) && function_exists('ws_note_lock_gate')) ? ws_note_lock_gate($viewer, $note) : '';

    if ($error === '') {
        return null;
    }

    $title = trim((string) $note['title']);

    return ws_action_error($error) + array(
        'code' => 'note_locked',
        'note' => array('id' => (int) $note['id'], 'name' => ($title !== '') ? $title : lang('Locked note')),
    );
}

/**
 * @param array $data
 * @return array
 */
function ws_action_ok($data = array())
{
    return array('status' => 'success', 'data' => $data);
}

/**
 * The records a decision in the Workspace has just written, for the panel
 * screens open in the person's other tabs (change_open_records.php).
 *
 * @param int[]|null $ids    ws_ai_changes; null for those of a job
 * @param int        $job_id the assistant's job
 * @return array[] kind and id, no value
 */
function ws_action_changed($ids, $job_id = 0)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_open_records.php');

    if (($ids === null) && ((int) $job_id > 0)) {
        $ids = (array) db_values("SELECT id FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job_id . "' AND status IN ('applied', 'undone')");
    }

    return ws_change_open_records_told((array) $ids);
}

/**
 * A guest link as an inline SVG QR code, for the screen that shows the link
 * once. Drawn here so the token never goes into an image URL.
 *
 * @param string $url
 * @return string '' for an empty link (an ended one).
 */
function ws_action_link_qr($url)
{
    $url = (string) $url;

    return ($url !== '') ? pg_qr_svg($url, 0, array('label' => lang('QR code for the link'), 'class' => 'd-block w-100')) : '';
}

/**
 * The action ws_handle_action() is answering in this request, for the checks
 * that hang on it (ws_action_channel()).
 *
 * @param string|null $action set it; null to read it
 * @return string '' outside ws_handle_action()
 */
function ws_action_current($action = null)
{
    static $current = '';

    if ($action !== null) {
        $current = (string) $action;
    }

    return $current;
}

/**
 * The channel an action is about, checked for what the action needs.
 *
 * @param array  $viewer
 * @param array  $request
 * @param string $need read | post | manage
 * @return array|string the channel, or the error message
 */
function ws_action_channel($viewer, $request, $need = 'read')
{
    $channel = ws_channel((int) ($request['channel_id'] ?? 0));

    if (!$channel || !ws_can_read_channel($viewer, $channel)) {
        return lang('That channel could not be found.');
    }

    // A direct message answers only the actions classed as messages
    // (ws_direct_action_classes()); any other is refused, an action not
    // classed as well.
    $direct_refused = function_exists('ws_direct_refusal') ? ws_direct_refusal($channel, ws_action_current()) : '';

    if ($direct_refused !== '') {
        return $direct_refused;
    }

    // A talk with an assistant answers the same way
    // (ws_assistant_talk_action_classes()).
    $talk_refused = function_exists('ws_assistant_talk_refusal') ? ws_assistant_talk_refusal($channel, ws_action_current()) : '';

    if ($talk_refused !== '') {
        return $talk_refused;
    }

    if (($need === 'post') && !ws_can_post_channel($viewer, $channel)) {
        return lang('You cannot post in that channel.');
    }

    if (($need === 'manage') && !ws_can_manage_channel($viewer, $channel)) {
        return lang('Only the owner of the channel can change it.');
    }

    return $channel;
}

/**
 * The deadline of an approval request as the forms send it: a day and a
 * time (18:00 when the time is left out).
 *
 * @param array $request closes_date, closes_time
 * @return int|false the moment, 0 for none, false for a day that cannot be read
 */
function ws_action_approval_deadline($request)
{
    $day = ws_date_or_null((string) ($request['closes_date'] ?? ''));

    if ($day === false) {
        return false;
    }

    if ($day === null) {
        return 0;
    }

    $time = preg_match('/^[0-9]{1,2}:[0-9]{2}$/', (string) ($request['closes_time'] ?? '')) ? $request['closes_time'] : '18:00';

    return (int) strtotime($day . ' ' . $time . ':00');
}

/**
 * Only the fields a task save may carry, in the shape ws_task_create() and
 * ws_task_update() read.
 *
 * @param array $request
 * @return array
 */
function ws_action_task_fields($request)
{
    $fields = array();

    foreach (array('title', 'description', 'status', 'priority', 'start_date', 'due_date', 'due_time', 'remind_minutes', 'estimate_minutes', 'department_id', 'channel_id') as $field) {
        if (array_key_exists($field, $request)) {
            $fields[$field] = $request[$field];
        }
    }

    if (isset($request['assignees'])) {
        $fields['assignees'] = array_values(array_filter(array_map('intval', (array) $request['assignees'])));
    }

    if (isset($request['refs'])) {
        $fields['refs'] = (array) $request['refs'];
    }

    if (!empty($request['checklist_message_id'])) {
        $fields['checklist_message_id'] = (int) $request['checklist_message_id'];
    }

    return $fields;
}

/**
 * Only the fields a flow save may carry, in the shape ws_flow_save() reads.
 * draft_rev is always passed, so a save that does not say which draft it
 * was made on meets "changed meanwhile" rather than writing over it.
 *
 * @param array $request
 * @return array
 */
function ws_action_flow_fields($request)
{
    $data = array('draft_rev' => (int) ($request['draft_rev'] ?? 0));

    foreach (array('name', 'channel_id', 'graph') as $field) {
        if (array_key_exists($field, $request)) {
            $data[$field] = $request[$field];
        }
    }

    return $data;
}

/**
 * A refused flow write as the screen reads it: a draft saved meanwhile from
 * another screen is told apart (field changed_meanwhile), so the editor
 * offers to load it again instead of saving over it.
 *
 * @param array $result a ws_flow_*() result
 * @return array
 */
function ws_action_flow_refused($result)
{
    return ws_action_error($result['error'], ((int) $result['status'] === 409) ? 'changed_meanwhile' : (string) $result['field']);
}

/**
 * Only what a start of a run may carry: the client's token, which makes a
 * start sent twice (a double click, a request sent again after its answer
 * was lost) one run. It comes as start_token: `token` of a panel request is
 * the CSRF token api.php checks, and is never a run's. Passed on as it came,
 * so ws_flow_run_start_check() refuses a token of the wrong shape instead of
 * a new run starting without one.
 *
 * @param array $request
 * @return array token, when one was sent
 */
function ws_action_flow_run_fields($request)
{
    $fields = array_key_exists('start_token', $request) ? array('token' => $request['start_token']) : array();

    // The composer's Start a flow names the channel the run opens its tasks in.
    if ((int) ($request['channel_id'] ?? 0) > 0) {
        $fields['channel_id'] = (int) $request['channel_id'];
    }

    // Run's optional customer: the run is about that contact.
    if ((int) ($request['contact_id'] ?? 0) > 0) {
        $fields['contact_id'] = (int) $request['contact_id'];
    }

    return $fields;
}

/**
 * A run as the canvas reads it: in the shape the API's run routes answer
 * with (ws_api_flow_run_present()), so the screen and an application read a
 * run alike. A single run carries its boxes and the graph of its version.
 *
 * @param array $viewer
 * @param array $run  ws_flow_runs row with access
 * @param int   $n    the number of the version it follows
 * @param bool  $full its boxes and graph too
 * @return array
 */
function ws_action_flow_run_present($viewer, $run, $n, $full = false)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_flows.php');

    return $full
        ? ws_api_flow_run_present($viewer, $run, $n, ws_flow_run_steps($run['id']), ws_flow_run_graph($run))
        : ws_api_flow_run_present($viewer, $run, $n);
}

/**
 * Only what a share may carry, in the shape ws_flow_share_set() reads: the
 * kind (user or channel), the id and the level (view when left out). The
 * share writer's own check refuses a kind or a level it does not know.
 *
 * @param array $request
 * @return array target_type, target_id, level
 */
function ws_action_flow_share_fields($request)
{
    return array(
        'target_type' => is_string($request['target_type'] ?? null) ? $request['target_type'] : '',
        'target_id'   => (int) ($request['target_id'] ?? 0),
        'level'       => is_string($request['level'] ?? null) ? $request['level'] : 'view',
    );
}

/**
 * The shares of a flow as the canvas's Share dialog reads them: in the shape
 * the API's share routes answer with (ws_api_flow_share_present()), with
 * whether the person manages them (the owner) and who the owner is.
 *
 * @param array $viewer
 * @param array $flow ws_flow_for()
 * @return array shares, manage, owner_id
 */
function ws_action_flow_shares_answer($viewer, $flow)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_flows.php');

    return array(
        'shares'   => array_map('ws_api_flow_share_present', ws_flow_shares_list($viewer, $flow)),
        'manage'   => ws_flow_share_manager($viewer, $flow),
        'owner_id' => (int) $flow['owner_id'],
    );
}

/**
 * The run as it stands now, read again, with its boxes and the job records
 * of its assistant boxes; null when the person no longer reaches it.
 *
 * @param array $viewer
 * @param int   $run_id
 * @return array|null
 */
function ws_action_flow_run_answer($viewer, $run_id)
{
    $run = ws_flow_run_for($viewer, (int) $run_id);

    if (!$run) {
        return null;
    }

    $version = ws_flow_version($run['version_id']);
    $answer = ws_action_flow_run_present($viewer, $run, is_array($version) ? (int) $version['n'] : 0, true);

    // The job records of its assistant boxes, for the reader who may see
    // the run (assist_record.php).
    $answer['assist'] = function_exists('ws_assist_records_of_run') ? ws_assist_records_of_run($viewer, $run, ws_flow_run_graph($run)) : array();

    return $answer;
}

/**
 * The panel actions the Flows screen (workspace_flows.php) sends, which
 * answer on a site whose Workspace is off while flows run there
 * (pg_flows_enabled()): the list, the canvas, publishing, templates, runs,
 * shares and the web address, Undo this run on an assistant's job record
 * (refused while the Workspace is off), the team the screen picks people from
 * (ws_bootstrap), the screen's run of what is due (ws_tick) and the
 * customer search of Run (ws_ref_search). The flow views that live in a
 * channel stay the Workspace's: a draft's card, the editor over a channel
 * and a scheduled action's card. Pure.
 *
 * @return string[]
 */
function ws_flow_actions_without_workspace()
{
    return array(
        'ws_bootstrap', 'ws_tick', 'ws_ref_search',
        'ws_flow_list', 'ws_flow_get', 'ws_flow_create', 'ws_flow_save',
        'ws_flow_publish', 'ws_flow_pause', 'ws_flow_resume', 'ws_flow_bin', 'ws_flow_take',
        'ws_flow_template_setup', 'ws_flow_quick_setup', 'ws_flow_quick_check',
        'ws_flow_template_save', 'ws_flow_template_update', 'ws_flow_template_bin',
        'ws_flow_run_start', 'ws_flow_run_now', 'ws_flow_runs_list', 'ws_flow_run_get',
        'ws_flow_run_cancel', 'ws_flow_step_mend', 'ws_flow_runs_again', 'ws_flow_box_try', 'ws_flow_trial', 'ws_flow_assist_preview', 'ws_flow_counts', 'ws_flow_tidy', 'ws_flow_web_address', 'ws_flow_variable_set', 'ws_flow_approvers',
        'ws_flow_shares', 'ws_flow_share_set', 'ws_flow_share_remove', 'ws_assist_undo_run',
        'ws_flow_assist_trial', 'ws_flow_assist_notes',
    );
}

/**
 * The panel actions Communication › Incoming e-mail (messages_mail.php,
 * assets/js/workspace_mail.js) sends, which answer on a site whose
 * Workspace is off while mail is on there (ws_mail_on()): the list, the
 * pane and its read marks, status and holder, answers by e-mail, WhatsApp
 * and SMS, Send again, New e-mail and Forward, Check e-mail, and the team the screen
 * picks a holder from (ws_bootstrap) with its run of what is due (ws_tick).
 * Every ws_mail_* action of ws_handle_action() is here
 * (tests/workspace_mail_gate_test.php). Pure.
 *
 * @return string[]
 */
function ws_mail_actions_without_workspace()
{
    return array(
        'ws_bootstrap', 'ws_tick',
        'ws_mail_rows', 'ws_mail_pane', 'ws_mail_read_all', 'ws_mail_conversation', 'ws_mail_check',
        'ws_mail_reply_form', 'ws_mail_reply', 'ws_mail_resend',
        'ws_mail_compose', 'ws_mail_new', 'ws_mail_forward', 'ws_mail_suggest', 'ws_mail_block', 'ws_mail_unblock', 'ws_mail_draft_open', 'ws_mail_draft_save', 'ws_mail_draft_remove', 'ws_mail_later_send', 'ws_mail_later_cancel', 'ws_mail_undo_send',
        'ws_mail_my_settings', 'ws_mail_my_settings_save', 'ws_mail_remind', 'ws_mail_menu_pin',
        'ws_whatsapp_reply_form', 'ws_whatsapp_reply', 'ws_sms_reply_form', 'ws_sms_reply',
    );
}

/**
 * Whether the Workspace's switch lets an action through: every action while
 * it is on; with it off only the Flows screen's own
 * (ws_flow_actions_without_workspace()), once flows run there,
 * Incoming e-mail's (ws_mail_actions_without_workspace()), once mail is on,
 * and a direct message's (ws_talk_actions_without_workspace()), once direct
 * messages are on: such an action names a channel, a message or a call, or
 * is one that may name none (ws_talk_actions_without_channel()); that the
 * one named is a direct message ws_talk_request_refusal() asks.
 * Of the Flows screen's, the search reads contacts only and a share goes to
 * a person only: a channel is the Workspace's. Pure.
 *
 * @param string $action
 * @param array  $request
 * @param bool   $workspace_on ws_enabled()
 * @param bool   $flows_on     pg_flows_enabled()
 * @param bool   $mail_on      ws_mail_on()
 * @param bool   $talks_on     ws_direct_on()
 * @return bool
 */
function ws_action_switch_allows($action, $request, $workspace_on, $flows_on, $mail_on = false, $talks_on = false)
{
    if ($workspace_on) {
        return true;
    }

    if ($mail_on && in_array((string) $action, ws_mail_actions_without_workspace(), true)) {
        return true;
    }

    if ($talks_on && in_array((string) $action, ws_talk_actions_without_workspace(), true)) {
        $request = is_array($request) ? $request : array();
        $named = ((int) ($request['channel_id'] ?? 0) > 0) || ((int) ($request['message_id'] ?? 0) > 0) || ((int) ($request['call_id'] ?? 0) > 0);

        if ($named || in_array((string) $action, ws_talk_actions_without_channel(), true)) {
            return true;
        }
    }

    if (!$flows_on || !in_array((string) $action, ws_flow_actions_without_workspace(), true)) {
        return false;
    }

    if ($action === 'ws_ref_search') {
        return ((string) ($request['type'] ?? '') === 'contact');
    }

    if ($action === 'ws_flow_share_set') {
        return ((string) ($request['target_type'] ?? '') !== 'channel');
    }

    return true;
}

/**
 * The entry point api.php calls.
 *
 * @param string $action
 * @param array  $request
 * @return array
 */
function ws_handle_action($action, $request)
{
    $request = is_array($request) ? $request : array();
    ws_action_current($action);

    // With the Workspace off ws_ready() is still asked: the Flows screen's
    // and Incoming e-mail's actions read the team, the flows and the
    // conversations from the Workspace's tables.
    if (!ws_action_switch_allows($action, $request, ws_enabled(), ws_ready() && pg_flows_enabled(), ws_ready() && ws_mail_on(), ws_direct_on())) {
        return ws_action_error(lang('The workspace is not switched on.'));
    }

    // Let through for a direct message only, with the Workspace off: an
    // action the Flows screen or Incoming e-mail sends answers by their own
    // gates.
    if (!ws_enabled() && !ws_action_switch_allows($action, $request, false, ws_ready() && pg_flows_enabled(), ws_ready() && ws_mail_on(), false)) {
        $talk_refused = ws_talk_request_refusal($action, $request);

        if ($talk_refused !== '') {
            return ws_action_error($talk_refused);
        }
    }

    $user = validate_user();
    $viewer = ws_viewer($user);

    if (!$viewer['member']) {
        return ws_action_error(lang('Access denied.'));
    }

    // The session lock is only needed by the actions that write to it
    // (connecting an MCP account keeps its pending state there; the notes
    // lock keeps its open state and e-mailed code there, ws_note_lock_*).
    if (!in_array($action, array('ws_channel_audit', 'ws_mcp_connect'), true) && (strpos((string) $action, 'ws_note_lock_') !== 0)) {
        session_write_close();
    }

    // An earlier version of a conversation is kept as it was: nothing in it
    // is edited, marked, reacted to, ticked or voted on any more. Deleting a
    // message there for oneself only still hides it from one's own view.
    // An action that makes an item or manages a channel, named on a direct
    // message by the channel or by one of its messages, is refused before it
    // starts; ws_action_channel() holds the actions that resolve their
    // channel there.
    if (function_exists('ws_direct_request_refusal')) {
        $direct_refused = ws_direct_request_refusal($action, $request);

        if ($direct_refused !== '') {
            return ws_action_error($direct_refused);
        }
    }

    // The same for a talk with an assistant, which refuses a call and
    // forwarding into it as well.
    if (function_exists('ws_assistant_talk_request_refusal')) {
        $talk_refused = ws_assistant_talk_request_refusal($action, $request);

        if ($talk_refused !== '') {
            return ws_action_error($talk_refused);
        }
    }

    if (function_exists('ws_message_in_past') && ws_eras_ready()) {
        $touched = null;

        if (in_array($action, array('ws_edit', 'ws_canvas_undo', 'ws_page_undo', 'ws_canvas_restore', 'ws_canvas_binding_undo', 'ws_mark', 'ws_react', 'ws_check', 'ws_check_task', 'ws_ack', 'ws_ack_request', 'ws_link_preview_remove'), true)
            || (($action === 'ws_delete') && ((string) ($request['scope'] ?? '') !== 'me'))) {
            $touched = ws_message((int) ($request['message_id'] ?? 0));
        } elseif (in_array($action, array('ws_poll_edit', 'ws_poll_vote', 'ws_poll_close', 'ws_poll_withdraw', 'ws_poll_again'), true)) {
            $poll = db_item("SELECT message_id FROM ws_polls WHERE id = '" . (int) ($request['poll_id'] ?? 0) . "'");
            $touched = is_array($poll) ? ws_message((int) $poll['message_id']) : null;
        } elseif (in_array($action, array('ws_approval_decide', 'ws_approval_close', 'ws_approval_guest_resend', 'ws_approval_guests_send'), true)) {
            $approval = function_exists('ws_approval') ? ws_approval((int) ($request['approval_id'] ?? 0)) : null;
            $touched = $approval ? ws_message((int) $approval['message_id']) : null;
        }

        if ($touched && ws_message_in_past($touched)) {
            return ws_action_error(lang('This message is in an earlier version of the conversation, which is kept as it was.'));
        }
    }

    switch ($action) {

        // What runs where no scheduler does: repeating tasks come due, and
        // requests to Claude that waited are sent. The screen asks for it once
        // it is drawn, so neither holds up its first answer (a call to
        // claude.ai may take seconds).
        case 'ws_tick':
            // With the Workspace off the Flows screen's look moves only the
            // flows on (ws_scheduled_run() keeps to their anchors there);
            // Incoming e-mail's look, on a site without flows, nothing.
            if (!ws_enabled()) {
                if (pg_flows_enabled() && function_exists('ws_scheduled_run')) {
                    ws_request_carry(function () {
                        ws_scheduled_run();
                    });
                }

                return ws_action_ok();
            }

            if (function_exists('ws_recurrence_tick')) {
                ws_recurrence_tick();
            }

            if (function_exists('ws_claude_tick')) {
                ws_claude_tick();
            }

            // Pinegrap AI's watchdog only: its model calls come from
            // ws_ai_kick, never on the way to a screen.
            if (function_exists('ws_ai_tick')) {
                ws_ai_tick();
            }

            // Scheduled actions whose time has come (scheduled.php).
            if (function_exists('ws_scheduled_run')) {
                ws_request_carry(function () {
                    ws_scheduled_run();
                });
            }

            // Task reminders whose time has come, and the tasks that went
            // overdue since the last look (reminders.php), told without the
            // inspections of whoever's screen this is.
            if (function_exists('ws_task_reminders_run')) {
                ws_request_carry(function () {
                    ws_task_reminders_run();
                });
            }

            if (function_exists('ws_task_overdue_run')) {
                ws_request_carry(function () {
                    ws_task_overdue_run();
                });
            }

            // Guests' links that ran out since the last look write their
            // line once (channel_tie_lines.php).
            if (function_exists('ws_guest_links_ran_out_run')) {
                ws_guest_links_ran_out_run();
            }

            // Concluded discussions whose time is up (threads.php).
            if (function_exists('ws_threads_purge')) {
                ws_threads_purge();
            }

            // Bulk changes a closed screen left half done (bulk.php).
            if (function_exists('ws_bulk_continue')) {
                ws_bulk_continue(1);
            }

            // A board import a press began (ai_board_kinds.php).
            if (ws_ai_bk_import_waiting()) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
                ws_ai_bk_import_continue(1);
            }

            // Proposals whose write died after Apply took them (changes.php).
            if (function_exists('ws_change_sweep_stuck')) {
                ws_change_sweep_stuck(5);
            }

            return ws_action_ok();

        // Scheduled actions (includes/workspace/scheduled.php): staff only.
        case 'ws_scheduled_list':
            if (!ws_can_schedule($viewer)) {
                return ws_action_error(lang('Only staff can schedule actions.'));
            }

            $items = ws_scheduled_list($viewer, array(
                'status'     => (string) ($request['status'] ?? ''),
                'channel_id' => (int) ($request['channel_id'] ?? 0),
            ));

            // Where Flows lists them, this list is the flow list's "Not
            // converted" group: a converted action is a row of its own
            // there and a cancelled one never converted is not listed.
            if (ws_flows_scheduled($viewer)) {
                $items = array_values(array_filter($items, function ($item) {
                    return empty($item['flow']) && ((string) $item['status'] !== 'cancelled');
                }));
            }

            return ws_action_ok(array('items' => $items));

        case 'ws_scheduled_get':
            $scheduled = ws_can_schedule($viewer) ? ws_scheduled_action((int) ($request['id'] ?? 0)) : null;

            if (!$scheduled) {
                return ws_action_error(lang('That scheduled action could not be found.'));
            }

            $item = ws_scheduled_present($viewer, $scheduled, true);

            // The graph "Show on canvas" draws (ws_scheduled_graph()).
            return ws_action_ok(array('item' => $item, 'graph' => ws_scheduled_graph($item)));

        case 'ws_scheduled_status':
            $scheduled = ws_can_schedule($viewer) ? ws_scheduled_action((int) ($request['id'] ?? 0)) : null;

            if (!$scheduled) {
                return ws_action_error(lang('That scheduled action could not be found.'));
            }

            $result = ws_scheduled_set_status($viewer, $scheduled, (string) ($request['status'] ?? ''));

            return $result['ok'] ? ws_action_ok(array('item' => ws_scheduled_present($viewer, ws_scheduled($scheduled['id']), true))) : ws_action_error($result['error']);

        case 'ws_scheduled_run_now':
            $scheduled = ws_can_schedule($viewer) ? ws_scheduled_action((int) ($request['id'] ?? 0)) : null;

            if (!$scheduled) {
                return ws_action_error(lang('That scheduled action could not be found.'));
            }

            $ran = ws_request_carry(function () use ($scheduled, $viewer) {
                return ws_scheduled_execute($scheduled['id'], true, array('by_user' => (int) $viewer['id']));
            });

            if ($ran === '') {
                return ws_action_error(lang('It is running already, or it cannot run any more.'));
            }

            return ws_action_ok(array('result' => $ran, 'item' => ws_scheduled_present($viewer, ws_scheduled($scheduled['id']), true)));

        // Messages written now and posted later (scheduled_messages.php):
        // anybody in the team, each their own.
        case 'ws_scheduled_message_save':
            $result = ws_scheduled_message_save($viewer, array(
                'id'         => (int) ($request['id'] ?? 0),
                'channel_id' => (int) ($request['channel_id'] ?? 0),
                'body'       => (string) ($request['body'] ?? ''),
                'parent_id'  => isset($request['parent_id']) ? (int) $request['parent_id'] : null,
                'date'       => (string) ($request['date'] ?? ''),
                'time'       => (string) ($request['time'] ?? ''),
                'in_minutes' => (int) ($request['in_minutes'] ?? 0),
            ));

            if (!$result['ok']) {
                return ws_action_error($result['error'], $result['field']);
            }

            $saved = ws_scheduled_message_mine($viewer, $result['id']);

            return ws_action_ok(array('item' => $saved ? ws_scheduled_message_present($viewer, $saved) : null));

        case 'ws_scheduled_messages':
            return ws_action_ok(array('items' => ws_scheduled_messages_list($viewer, (int) ($request['channel_id'] ?? 0))));

        case 'ws_scheduled_message_delete':
        case 'ws_scheduled_message_send':
            $scheduled = ws_scheduled_message_mine($viewer, (int) ($request['id'] ?? 0));

            if (!$scheduled) {
                return ws_action_error(lang('That scheduled message could not be found.'));
            }

            if ($action === 'ws_scheduled_message_delete') {
                $result = ws_scheduled_message_delete($viewer, $scheduled);

                return $result['ok'] ? ws_action_ok() : ws_action_error($result['error']);
            }

            $result = ws_scheduled_message_send_now($viewer, $scheduled);

            return $result['ok'] ? ws_action_ok() : ws_action_error($result['error']);

        // Works out a table as it is typed (the table window), the lines of a
        // writing box that end with "=", or draws a text the way a message
        // would show it, formulas worked out.
        case 'ws_calc':
            if (isset($request['lines']) && is_array($request['lines'])) {
                return ws_action_ok(array('lines' => ws_calc_inline_lines($request['lines'])));
            }

            // A reader's own figures in the blocks of a message or a note:
            // its blocks and tables worked out again, nothing stored.
            if (isset($request['live']) && is_array($request['live'])) {
                return ws_action_ok(array('units' => ws_calc_live($request['live'])));
            }

            // The text a table or a block is written into: the names its
            // hesap blocks give are known to what is being written.
            $calc_scope = array();

            if (isset($request['scope']) && is_string($request['scope']) && (strpos($request['scope'], '```') !== false)) {
                $calc_scope = ws_calc_body_scope(preg_split('/\r\n|\r|\n/', mb_substr($request['scope'], 0, WS_NOTE_MAX)))['all'];
            }

            if (isset($request['grid']) && is_array($request['grid'])) {
                $cells = array();

                foreach (ws_calc_grid($request['grid'], $calc_scope) as $r => $row) {
                    foreach ($row as $c => $cell) {
                        if ($cell['formula'] || ($cell['value'] !== null)) {
                            $cells[] = array(
                                'r'       => (int) $r,
                                'c'       => (int) $c,
                                'formula' => $cell['formula'],
                                'display' => $cell['formula'] ? $cell['display'] : ws_calc_format($cell['value']),
                                'error'   => ($cell['error'] !== '') ? ws_calc_error_help($cell['error']) : '',
                            );
                        }
                    }
                }

                return ws_action_ok(array('cells' => $cells));
            }

            // The blocks of a note (a table, a calculation, a list, code), each
            // drawn as in a message, for the note's writing box to show them.
            if (isset($request['blocks']) && is_array($request['blocks'])) {
                $blocks = array();
                $left = WS_NOTE_MAX;

                foreach (array_slice(array_values($request['blocks']), 0, 100) as $block) {
                    $block = is_string($block) ? mb_substr($block, 0, max(0, $left)) : '';
                    $left -= mb_strlen($block);
                    $blocks[] = $block;
                }

                $refs = ws_refs_resolve($viewer, ws_tokens(implode("\n", $blocks)));
                $html = array();

                // Drawn one by one, but as parts of one note: a block knows
                // the names of the hesap blocks above it, a table them all.
                $seeds = array();
                $running = array();

                foreach ($blocks as $index => $block) {
                    $seeds[$index] = $running;

                    if (strpos($block, '```') !== false) {
                        $running = ws_calc_body_scope(preg_split('/\r\n|\r|\n/', $block), $running)['all'];
                    }
                }

                foreach ($blocks as $index => $block) {
                    $html[] = ($block === '') ? '' : ws_render_body($block, $refs, null, false, array('seed' => $seeds[$index], 'all' => $running), null, true);
                }

                return ws_action_ok(array('blocks' => $html));
            }

            $body = mb_substr((string) ($request['body'] ?? ''), 0, WS_NOTE_MAX);

            // A Markdown file's headings read as bold lines; a message has no
            // headings, and "#" in it tags a record.
            if (!empty($request['markdown'])) {
                $body = ws_markdown_headings($body);
            }

            // The names known from the rest of the text, for the calculation
            // window to offer.
            $names = array();

            foreach ($calc_scope as $entry) {
                if (substr($entry['text'], 0, 1) !== '_') {
                    $names[] = $entry['text'];
                }
            }

            return ws_action_ok(array(
                'html'  => ws_render_body($body, ws_refs_resolve($viewer, ws_tokens($body)), null, false, empty($calc_scope) ? null : array('seed' => $calc_scope, 'all' => $calc_scope)),
                'names' => array_values(array_unique($names)),
            ));

        // Flows (includes/workspace/flows.php), drawn on workspace_flows.php:
        // the owner's own, the live ones of the channels the person reads and
        // the ones shared with them. Every write goes through the store's
        // *_check(), the same the API's flow routes make.
        case 'ws_flow_list':
            if (!ws_flows_ready()) {
                return ws_action_error(lang('The database has to be updated first.'));
            }

            // With a channel: only the flows the person may start there
            // (the composer's Add › Start a flow). The Flows table also
            // lists to staff the converted flows somebody else owns.
            $runnable = ((int) ($request['runnable_in'] ?? 0) > 0);
            $rows = $runnable ? ws_flows_runnable_in($viewer, (int) $request['runnable_in']) : ws_flows_with_converted($viewer, ws_flows_list($viewer));
            // A manager also gets the flows whose owner is gone, those they
            // do not reach as a row that does not open (gone_flows.php).
            $closed = $runnable ? array() : array_column(ws_flows_gone_rows($viewer), null, 'id');
            $all = ws_flows_rows_merge($rows, $closed);
            $closed = array_diff_key($closed, array_column($rows, null, 'id'));
            $numbers = ws_flow_version_numbers($all);
            // How each flow starts (its kind and the list's sentence) and
            // the name of its home channel, each read once for the list.
            $starts = empty($rows) ? array() : ws_flows_starts($viewer, $rows);
            $channels = empty($rows) ? array() : ws_flows_channel_names($viewer, $rows);
            // The next run of a live flow that starts at a time, from its
            // anchor, in one read; it joins the start words, so the search
            // and the phone's stacked row say it too.
            $next = $runnable ? array() : ws_flows_next_runs(ws_flows_next_run_ids($rows, $starts));
            // Each flow's last run, for its flag in the list and on the canvas.
            $last = ws_flow_last_runs($viewer, $rows);
            $run_numbers = ws_flow_version_numbers($last);
            // What a flow without one says: runs are swept after a while.
            $no_run = ws_flows_no_run_texts($rows, $last);
            // The flows that start on a record that is not there any more.
            $start_gone = ws_flows_start_gone_texts($rows);
            // The rows whose owner is gone say so.
            $gone = ws_flow_owners_gone($all);

            // The flow list opened: what the Flows cell counts for it alone
            // is read (notice_places.php), and the cell's count comes back.
            $cell = null;

            // The flows whose finished runs hold an unread line carry the
            // unread dot.
            $noticed = array();

            if (!$runnable && ws_enabled()) {
                ws_notice_tool_read($viewer, 'flows');
                $cell = ws_notice_cell_count($viewer, 'flows');
                $noticed = ws_notice_records($viewer)['flows'];
            }

            // The scheduled actions the conversion refused are the
            // Workspace's: with it off the list does not end with them.
            return ws_action_ok(array('cell_notices' => $cell, 'menu_notices' => ws_notice_menu_count($viewer, $cell), 'scheduled' =>($runnable || !ws_enabled()) ? null : ws_flows_scheduled_rows($viewer), 'flows' => ws_notice_mark_rows(array_map(function ($row) use ($viewer, $numbers, $starts, $channels, $next, $last, $run_numbers, $no_run, $start_gone, $gone, $closed) {
                if (isset($closed[(int) $row['id']])) {
                    return ws_flow_gone_brief($viewer, $row, $numbers[(int) $row['version_id']] ?? 0, $gone[(int) $row['owner_id']] ?? '');
                }

                $run = $last[(int) $row['id']] ?? null;
                $start = $starts[(int) $row['id']] ?? array('kind' => '', 'text' => '');
                $moment = isset($next[(int) $row['id']]) ? ws_scheduled_moment($next[(int) $row['id']]) : '';

                return ws_flow_brief($viewer, $row, $numbers[(int) $row['version_id']] ?? 0, $start['kind']) + array(
                    'start_text'   => ws_flow_start_with_next($start['text'], $moment),
                    'channel_name' => $channels[(int) $row['channel_id']] ?? '',
                    'last_run'     => $run ? ws_action_flow_run_present($viewer, $run, $run_numbers[(int) $run['version_id']] ?? 0) : null,
                    'no_run'       => $no_run[(int) $row['id']] ?? '',
                    'start_gone'   => $start_gone[(int) $row['id']] ?? '',
                ) + ws_flow_gone_words($viewer, $row, $gone[(int) $row['owner_id']] ?? '');
            }, $all), $noticed)));

        case 'ws_flow_get':
            $flow = ws_flow_for($viewer, (int) ($request['flow_id'] ?? 0), 'view');

            if (!$flow) {
                return ws_action_error(lang('That flow could not be found.'));
            }

            // What the inbox said of its finished runs is read, and the
            // Flows cell's count comes back (notice_places.php).
            ws_notice_flow_read((int) $viewer['id'], (int) $flow['id']);

            $cell = ws_enabled() ? ws_notice_cell_count($viewer, 'flows') : null;

            // Whether its owner is gone, as its row in the list says it.
            $detail = ws_flow_detail($viewer, $flow) + ws_flow_gone_words($viewer, $flow, ws_flow_owners_gone(array($flow))[(int) $flow['owner_id']] ?? '');

            return ws_action_ok(array('flow' => $detail, 'cell_notices' => $cell, 'menu_notices' => ws_notice_menu_count($viewer, $cell)));

        // Take over on the row of a flow whose owner is gone
        // (flow_takeover.php): the flow, now the person's own and paused.
        case 'ws_flow_take':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_takeover.php');

            $result = ws_flow_take($viewer, (int) ($request['flow_id'] ?? 0));

            if (!$result['ok']) {
                return ws_action_flow_refused($result);
            }

            $flow = ws_flow_for($viewer, $result['flow_id'], 'edit');

            return ws_action_ok(array('flow' => ws_flow_detail($viewer, $flow) + ws_flow_gone_words($viewer, $flow, '')));

        // A flow an application proposed (flow_draft.php) or a scheduled
        // action drafted on a card (scheduled_draft.php) opened as a new flow
        // of the person it waits for.
        case 'ws_flow_from_draft':
            $result = ws_flow_draft_open($viewer, (int) ($request['change_id'] ?? 0));

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            return ws_action_ok(array('flow_id' => $result['flow_id'], 'left' => $result['left']));

        // The graph a flow draft's card draws small (flow_draft.php), read
        // with the rights opening it asks; nothing is written.
        case 'ws_flow_draft_graph':
            $result = ws_flow_draft_card_graph_read($viewer, (int) ($request['change_id'] ?? 0));

            return $result['ok'] ? ws_action_ok(array('graph' => $result['graph'])) : ws_action_error($result['error']);

        // What the read-only Flows canvas of a flow draft's card draws
        // (flow_draft.php): the graph at its real places with each box's dry
        // run, read with the same rights; nothing is written.
        case 'ws_flow_draft_view':
            $result = ws_flow_draft_card_view_read($viewer, (int) ($request['change_id'] ?? 0));

            return $result['ok'] ? ws_action_ok(array('view' => $result['view'])) : ws_action_error($result['error']);

        // The lists a read-only Flows canvas outside the Flows screen reads,
        // labels only (flows.php), read once per page.
        case 'ws_flow_embed_config':
            return ws_action_ok(array('config' => ws_flow_embed_config($viewer)));

        // What the whole Flows editor needs on a page other than the Flows
        // screen (the layer over a channel, flows.php), read once per page:
        // the screen's own config and texts, with its rights.
        case 'ws_flow_editor_config':
            return ws_action_ok(ws_flow_editor_config($viewer));

        // Duplicate on a scheduled action's card: a new draft flow, opened
        // on the canvas (scheduled_convert.php).
        case 'ws_flow_scheduled_copy':
            $scheduled = ws_can_schedule($viewer) ? ws_scheduled_action((int) ($request['id'] ?? 0)) : null;

            if (!$scheduled) {
                return ws_action_error(lang('That scheduled action could not be found.'));
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled_convert.php');

            $result = ws_scheduled_flow_copy($viewer, $scheduled);

            return $result['ok'] ? ws_action_ok(array('flow_id' => $result['flow_id'], 'left' => $result['left'])) : ws_action_error($result['error']);

        // Edit on a scheduled action's card: its flow, the row converted
        // first when it is not yet, or what keeps it from becoming one.
        case 'ws_flow_scheduled_edit':
            $scheduled = ws_can_schedule($viewer) ? ws_scheduled_action((int) ($request['id'] ?? 0)) : null;

            if (!$scheduled || !in_array((string) $scheduled['status'], array('active', 'paused', 'failed'), true)) {
                return ws_action_error(lang('That scheduled action could not be found.'));
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled_convert.php');

            return ws_action_ok(ws_scheduled_flow_edit($scheduled));

        case 'ws_flow_create':
        case 'ws_flow_save':
            $flow = null;

            if ($action === 'ws_flow_save') {
                $flow = ws_flow_for($viewer, (int) ($request['flow_id'] ?? 0), 'edit');

                if (!$flow) {
                    return ws_action_error(lang('Only the owner of a flow can change it.'));
                }
            }

            $result = ws_flow_save($viewer, ws_action_flow_fields($request), $flow);

            if (!$result['ok']) {
                return ws_action_flow_refused($result);
            }

            if ($flow === null) {
                return ws_action_ok(array('flow' => ws_flow_detail($viewer, ws_flow_for($viewer, $result['flow_id'], 'edit'))));
            }

            return ws_action_ok(array('draft_rev' => $result['draft_rev'], 'problems' => $result['problems'], 'warnings' => $result['warnings']));

        case 'ws_flow_publish':
        case 'ws_flow_pause':
        case 'ws_flow_resume':
        case 'ws_flow_bin':
            // The paused flow of a deleted account: any manager deletes it.
            if (($action === 'ws_flow_bin') && ws_flow_gone_bin($viewer, (int) ($request['flow_id'] ?? 0))) {
                return ws_action_ok(array());
            }

            $flow = ws_flow_for($viewer, (int) ($request['flow_id'] ?? 0), 'edit');

            if (!$flow) {
                return ws_action_error(lang('Only the owner of a flow can change it.'));
            }

            if ($action === 'ws_flow_publish') {
                $result = ws_flow_publish($viewer, $flow, array('draft_rev' => (int) ($request['draft_rev'] ?? 0), 'web_address' => $request['web_address'] ?? ''));
            } elseif ($action === 'ws_flow_pause') {
                $result = ws_flow_pause($viewer, $flow);
            } elseif ($action === 'ws_flow_resume') {
                // The version it was paused at, not the draft
                // (ws_flow_resume_check()).
                $result = ws_flow_resume($viewer, $flow, array('web_address' => $request['web_address'] ?? ''));
            } else {
                $result = ws_flow_bin($viewer, $flow);
            }

            if (!$result['ok']) {
                return ws_action_flow_refused($result);
            }

            return ws_action_ok(($action === 'ws_flow_bin') ? array() : array('flow' => ws_flow_detail($viewer, ws_flow_for($viewer, $flow['id'], 'edit'))));

        // A channel's own board columns, managed from the Board tab's column
        // menu and "Add a column" (channel_stages.php). stage is a column's
        // id, or a status key on a board that made no column yet.
        case 'ws_channel_stage_add':
        case 'ws_channel_stage_change':
        case 'ws_channel_stage_move':
        case 'ws_channel_stage_delete':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $ref = (string) ($request['stage'] ?? '');

            if ($action === 'ws_channel_stage_add') {
                $result = ws_channel_stage_add($viewer, $channel, array(
                    'name'   => (string) ($request['name'] ?? ''),
                    'status' => (string) ($request['status'] ?? ''),
                    'tone'   => (string) ($request['tone'] ?? ''),
                ));
            } elseif ($action === 'ws_channel_stage_change') {
                // Only the parts sent change.
                $data = array();

                foreach (array('name', 'tone', 'work_limit') as $field) {
                    if (array_key_exists($field, $request)) {
                        $data[$field] = (string) $request[$field];
                    }
                }

                $result = ws_channel_stage_change($viewer, $channel, $ref, $data);
            } elseif ($action === 'ws_channel_stage_move') {
                $result = ws_channel_stage_move($viewer, $channel, $ref, ((int) ($request['direction'] ?? 1) < 0) ? -1 : 1);
            } else {
                $result = ws_channel_stage_delete($viewer, $channel, $ref);
            }

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            return ws_action_ok(array('stages' => ws_channel_stages($channel['id'])));

        // A card put in another column of its channel's board: a column of
        // another status changes the status through the one door
        // (ws_task_set_status()), one of the same status only the column.
        case 'ws_task_stage':
            $task = ws_task((int) ($request['task_id'] ?? 0));

            if (!$task || !ws_can_see_task($viewer, $task)) {
                return ws_action_error(lang('That task could not be found.'));
            }

            $result = ws_task_set_stage($viewer, $task, (string) ($request['stage'] ?? ''));

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            return ws_action_ok(array('task' => ws_task_brief_reader(ws_task($task['id']))));

        // A card dropped at a place of a column on its channel's Board: the
        // column as ws_task_stage writes it, then the place
        // (board_place.php). after / before: the cards it lands between.
        // mine: a status column of My Tasks' "Mine", the reader's own place.
        case 'ws_task_place':
            $task = ws_task((int) ($request['task_id'] ?? 0));

            if (!$task || !ws_can_see_task($viewer, $task)) {
                return ws_action_error(lang('That task could not be found.'));
            }

            $place = empty($request['mine']) ? 'ws_board_place' : 'ws_board_mine';
            $result = $place($viewer, $task, (string) ($request['stage'] ?? ''), (int) ($request['after'] ?? 0), (int) ($request['before'] ?? 0));

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            return ws_action_ok(array('task' => ws_task_brief_reader(ws_task($task['id']))));

        // The rules of a channel's board: its flows that start on a task
        // event and the ready rules, turned on and off (channel_board_rules.php).
        case 'ws_channel_board_rules':
        case 'ws_channel_board_rule_set':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            if ($action === 'ws_channel_board_rule_set') {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_board_rules.php');

                $result = ws_board_rule_set($viewer, $channel, array(
                    'key'     => (string) ($request['key'] ?? ''),
                    'flow_id' => (int) ($request['flow_id'] ?? 0),
                    'on'      => !empty($request['on']),
                    'answer'  => $request['answer'] ?? null,
                ));

                if (!$result['ok']) {
                    return ws_action_flow_refused($result);
                }
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_board_rules.php');

            // The drawer asks for the week's counts and the last runs; the
            // board alone for the count on its button and the rule lines.
            $rules = ws_board_rules_for($viewer, $channel, !empty($request['runs']) || ($action === 'ws_channel_board_rule_set'));

            if (!$rules['ok']) {
                return ws_action_error($rules['error']);
            }

            unset($rules['ok'], $rules['error']);

            return ws_action_ok($rules);

        // The setup panel of a template just placed (flow_templates.php): its
        // answers checked here, written into the draft and, with publish,
        // published through Publish's own checks.
        case 'ws_flow_template_setup':
            $flow = ws_flow_for($viewer, (int) ($request['flow_id'] ?? 0), 'edit');

            if (!$flow) {
                return ws_action_error(lang('Only the owner of a flow can change it.'));
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates.php');

            $result = ws_flow_template_setup($viewer, $flow, array(
                'key'       => (string) ($request['key'] ?? ''),
                'answers'   => is_array($request['answers'] ?? null) ? $request['answers'] : array(),
                'draft_rev' => (int) ($request['draft_rev'] ?? 0),
                'publish'   => !empty($request['publish']),
            ));

            if (!$result['ok']) {
                return ws_action_flow_refused($result);
            }

            return ws_action_ok(array('flow' => ws_flow_detail($viewer, ws_flow_for($viewer, $flow['id'], 'edit')),
                'published' => $result['published'], 'publish_error' => $result['publish_error']));

        // The quick setup (flow_quick.php): a new flow from the dialog's
        // choices, a draft or, with publish, published through Publish's
        // own checks; a refused publish keeps the draft.
        case 'ws_flow_quick_setup':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_quick.php');

            $result = ws_flow_quick_setup($viewer, array(
                'start'      => (string) ($request['start'] ?? ''),
                'config'     => is_array($request['config'] ?? null) ? $request['config'] : array(),
                'only_when'  => is_array($request['only_when'] ?? null) ? $request['only_when'] : array(),
                'steps'      => is_array($request['steps'] ?? null) ? $request['steps'] : array(),
                'name'       => (string) ($request['name'] ?? ''),
                'channel_id' => (int) ($request['channel_id'] ?? 0),
                'publish'    => !empty($request['publish']),
            ));

            if (!$result['ok']) {
                return ws_action_flow_refused($result);
            }

            return ws_action_ok(array('flow' => ws_flow_detail($viewer, ws_flow_for($viewer, $result['flow_id'], 'edit')),
                'published' => $result['published'], 'publish_error' => $result['publish_error']));

        // The Summary's dry check: what publishing the same choices would
        // refuse, each with its box; nothing is saved.
        case 'ws_flow_quick_check':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_quick.php');

            $result = ws_flow_quick_check($viewer, array(
                'start'     => (string) ($request['start'] ?? ''),
                'config'    => is_array($request['config'] ?? null) ? $request['config'] : array(),
                'only_when' => is_array($request['only_when'] ?? null) ? $request['only_when'] : array(),
                'steps'     => is_array($request['steps'] ?? null) ? $request['steps'] : array(),
                'channel_id' => (int) ($request['channel_id'] ?? 0),
            ));

            if (!$result['ok']) {
                return ws_action_flow_refused($result);
            }

            return ws_action_ok(array('problems' => $result['problems']));

        // A flow's draft saved as a template of the site, and a saved
        // template's title, help and group changed or binned by its saver or
        // a Manager and above (flow_templates_saved.php).
        case 'ws_flow_template_save':
            $flow = ws_flow_for($viewer, (int) ($request['flow_id'] ?? 0), 'edit');

            if (!$flow) {
                return ws_action_error(lang('Only the owner of a flow can change it.'));
            }

            $result = ws_flow_template_save($viewer, $flow, array_intersect_key($request, array('title' => true, 'help' => true, 'category' => true)));

            if (!$result['ok']) {
                return ws_action_flow_refused($result);
            }

            return ws_action_ok(array('template' => $result['template']));

        case 'ws_flow_template_update':
            $result = ws_flow_template_update($viewer, ws_flow_template_saved_id((string) ($request['key'] ?? '')),
                array_intersect_key($request, array('title' => true, 'help' => true, 'category' => true)));

            if (!$result['ok']) {
                return ws_action_flow_refused($result);
            }

            return ws_action_ok(array('template' => $result['template']));

        case 'ws_flow_template_bin':
            $result = ws_flow_template_bin($viewer, ws_flow_template_saved_id((string) ($request['key'] ?? '')));

            if (!$result['ok']) {
                return ws_action_flow_refused($result);
            }

            return ws_action_ok(array());


        // canvas: started, listed, read and cancelled through the runner's
        // own checks, the ones the API's run routes make, and answered in
        // the shape those routes give.
        case 'ws_flow_run_start':
            $flow = ws_flow_for($viewer, (int) ($request['flow_id'] ?? 0), 'view');

            if (!$flow) {
                return ws_action_error(lang('That flow could not be found.'));
            }

            $fields = ws_action_flow_run_fields($request);

            // Started in a channel about a customer (the composer's Start a
            // flow, the "/" list, /flow): the run is about them, as a run the
            // canvas starts for a picked customer is, when the starter reads
            // the contact.
            if (isset($fields['channel_id']) && !isset($fields['contact_id'])) {
                $contact_id = ws_flow_run_channel_contact($viewer, ws_channel($fields['channel_id']));

                if ($contact_id > 0) {
                    $fields['contact_id'] = $contact_id;
                }
            }

            $result = ws_flow_run_start($viewer, $flow, $fields);

            if (!$result['ok']) {
                return ws_action_error($result['error'], (string) $result['field']);
            }

            // Started from a channel's composer: the run's card goes there,
            // once (a retried token answers the run it started, no card);
            // never with the Workspace off.
            if ($result['started'] && ((int) ($request['channel_id'] ?? 0) > 0) && ws_enabled()) {
                ws_flow_run_card_post($viewer, $flow, $result['run_id'], (int) $request['channel_id']);
            }

            return ws_action_ok(array('run' => ws_action_flow_run_answer($viewer, $result['run_id']), 'started' => (bool) $result['started']));

        // Run now on the canvas of a flow that starts at a time: through its
        // anchor, by hand (flow_anchors.php); the same token answers the run
        // it started.
        case 'ws_flow_run_now':
            $flow = ws_flow_for($viewer, (int) ($request['flow_id'] ?? 0), 'view');

            if (!$flow) {
                return ws_action_error(lang('That flow could not be found.'));
            }

            $result = ws_flow_run_now($viewer, $flow, ws_action_flow_run_fields(array_intersect_key($request, array('start_token' => true))));

            if (!$result['ok']) {
                return ws_action_error($result['error'], (string) $result['field']);
            }

            // run_now: whether it is offered still (a flow that starts once
            // has had its run).
            $after = ws_flow_for($viewer, $flow['id'], 'view');

            return ws_action_ok(array('run' => ws_action_flow_run_answer($viewer, $result['run_id']), 'started' => (bool) $result['started'],
                'run_now' => $after ? ws_flow_run_now_offered($after, 'time') : false));

        // Who an approval box may ask in the channel it names (approvals.php).
        case 'ws_flow_approvers':
            $people = function_exists('ws_approval_choices')
                ? ws_approval_choices($viewer, ws_channel((int) ($request['channel_id'] ?? 0))) : null;

            return ($people === null) ? ws_action_error(lang('That channel could not be found.')) : ws_action_ok(array('people' => $people));

        case 'ws_flow_runs_list':
            $flow = ws_flow_for($viewer, (int) ($request['flow_id'] ?? 0), 'view');

            if (!$flow) {
                return ws_action_error(lang('That flow could not be found.'));
            }

            // A small page, newest first: the side panel of the canvas.
            // status keeps the open or the failed ones; node and state narrow
            // it to the runs behind a box's count.
            $node = (string) ($request['node'] ?? '');
            $state = (string) ($request['state'] ?? '');
            $page = ws_flow_runs_list($viewer, $flow, array('status' => (string) ($request['status'] ?? ''), 'before_id' => (int) ($request['before_id'] ?? 0), 'limit' => 20,
                'node' => $node, 'state' => $state, 'days' => $request['days'] ?? null));
            $numbers = ws_flow_version_numbers($page['rows']);
            $results = ws_flow_runs_results($viewer, $page['rows']);
            // A count's list: each run with the box's pass.
            $at = ws_flow_runs_at_node($page['rows'], $node, $state);
            // The contact each run is about, by name.
            $about = ws_flow_runs_about($viewer, $page['rows']);

            return ws_action_ok(array(
                'runs' => array_map(function ($run) use ($viewer, $numbers, $results, $at, $about) {
                    $shown = ws_action_flow_run_present($viewer, $run + array('result' => $results[(int) $run['id']]), $numbers[(int) $run['version_id']] ?? 0);

                    $shown['about'] = $about[(int) $run['id']] ?? '';

                    if ($at) {
                        $shown['at'] = $at[(int) $run['id']] ?? null;
                    }

                    return $shown;
                }, $page['rows']),
                'next' => $page['next'],
            ));

        case 'ws_flow_run_get':
            $run = ws_action_flow_run_answer($viewer, (int) ($request['run_id'] ?? 0));

            if (!$run) {
                return ws_action_error(lang('That run could not be found.'));
            }

            return ws_action_ok(array(
                'run' => $run,
                // The boxes of an open run move on with the screen's ws_tick
                // (ws_scheduled_run()), which the canvas sends when this says
                // something is due, as the channel screen does after ws_sync.
                'due' => ws_flow_run_open($run['status']) && function_exists('ws_scheduled_due') && ws_scheduled_due(),
            ));

        case 'ws_flow_run_cancel':
            $run = ws_flow_run_for($viewer, (int) ($request['run_id'] ?? 0));

            if (!$run) {
                return ws_action_error(lang('That run could not be found.'));
            }

            $result = ws_flow_run_cancel($viewer, $run);

            if (!$result['ok']) {
                return ws_action_error($result['error'], (string) $result['field']);
            }

            return ws_action_ok(array('run' => ws_action_flow_run_answer($viewer, $run['id'])));

        // A failed box of a run tried again or skipped by the flow's owner
        // (flow_runs.php); the check the API's retry and skip routes make.
        case 'ws_flow_step_mend':
            $run = ws_flow_run_for($viewer, (int) ($request['run_id'] ?? 0));

            if (!$run) {
                return ws_action_error(lang('That run could not be found.'));
            }

            $result = ws_flow_step_mend($viewer, $run, (string) ($request['node_id'] ?? ''), ((string) ($request['how'] ?? '') === 'skip') ? 'skip' : 'retry');

            if (!$result['ok']) {
                return ws_action_error($result['error'], (string) $result['field']);
            }

            return ws_action_ok(array('run' => ws_action_flow_run_answer($viewer, $run['id'])));

        // The failed runs of one box tried again together, those of the days
        // named (flow_runs_again.php). check only looks: the question the
        // canvas asks first, with the days it begins with when none are sent.
        case 'ws_flow_runs_again':
            $flow = ws_flow_for($viewer, (int) ($request['flow_id'] ?? 0), 'view');

            if (!$flow) {
                return ws_action_error(lang('That flow could not be found.'));
            }

            $check = !empty($request['check']);
            $asked = array(
                'node' => (string) ($request['node'] ?? ''),
                'from' => (string) ($request['from'] ?? ''),
                'to'   => (string) ($request['to'] ?? ''),
            );

            if ($check && ($asked['from'] === '')) {
                $asked['from'] = date('Y-m-d', strtotime('-' . ws_flow_counts_days($request['days'] ?? null) . ' days'));
                $asked['to'] = date('Y-m-d');
            }

            $result = $check ? ws_flow_runs_again_check($viewer, $flow, $asked) : ws_flow_runs_again($viewer, $flow, $asked);

            if (!$result['ok']) {
                // The question goes on with other days or another box.
                return ($check && ((int) $result['status'] !== 403)) ? ws_action_ok($asked + array('runs' => 0, 'said' => $result['error'], 'warning' => '')) : ws_action_error($result['error'], (string) $result['field']);
            }

            return ws_action_ok($asked + array('runs' => $result['runs'], 'said' => ws_flow_runs_again_said($result, !$check), 'warning' => $result['warning']));

        // One box of the draft tried on the canvas (steps.php): what it would
        // do, nothing sent or written; the check the API's try route makes.
        case 'ws_flow_box_try':
            $flow = ws_flow_for($viewer, (int) ($request['flow_id'] ?? 0), 'edit');

            if (!$flow) {
                return ws_action_error(lang('Only the owner of a flow can change it.'));
            }

            $result = ws_flow_box_try($viewer, $flow, array(
                'node_id' => (string) ($request['node_id'] ?? ''),
                'run_id'  => (int) ($request['run_id'] ?? 0),
            ));

            if (!$result['ok']) {
                return ws_action_error($result['error'], (string) $result['field']);
            }

            unset($result['ok'], $result['error'], $result['status'], $result['field']);
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_scopes.php');

            return ws_action_ok(array('try' => ws_flow_tried_as_read($viewer, array($result), ws_flow_graph_of($flow), null,
                ws_flow_run((int) ($request['run_id'] ?? 0)))[0]));

        // The records the list of an assistant's job box would go through
        // (assist_list.php), with the settings the editor holds: how many and
        // the first titles; no assistant is asked.
        case 'ws_flow_assist_preview':
            $flow = ws_flow_for($viewer, (int) ($request['flow_id'] ?? 0), 'edit');

            if (!$flow) {
                return ws_action_error(lang('Only the owner of a flow can change it.'));
            }

            $preview = ws_assist_list_preview($viewer, (int) $flow['id'], ws_flow_line($request['node_id'] ?? '', 32), is_array($request['config'] ?? null) ? $request['config'] : array());

            if (!$preview['ok']) {
                return ws_action_error($preview['error']);
            }

            return ws_action_ok(array('count' => $preview['count'], 'titles' => $preview['titles']));

        // The trial of an assistant's job box (assist_trial.php): its cost
        // before the start, a job on the first three records with nothing
        // written or sent, and its result.
        case 'ws_flow_assist_trial':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_trial.php');

            $result = ws_assist_trial_action($viewer, $request);

            return $result['ok'] ? ws_action_ok(array('trial' => $result['trial'])) : ws_action_error($result['error']);

        // The working notes kept with an assistant's job box, and one of
        // them deleted (assist_notes.php).
        case 'ws_flow_assist_notes':
            $result = ws_assist_notes_kept_action($viewer, $request);

            return $result['ok'] ? ws_action_ok(array('notes' => $result['notes'])) : ws_action_error($result['error']);

        // The whole draft tried from its start (flow_trial.php): the record
        // and the outcomes chosen so far in, every step out; nothing sent or
        // written. The check the API's trial route makes.
        case 'ws_flow_trial':
            $flow = ws_flow_for($viewer, (int) ($request['flow_id'] ?? 0), 'edit');

            if (!$flow) {
                return ws_action_error(lang('Only the owner of a flow can change it.'));
            }

            $result = ws_flow_trial($viewer, $flow, array(
                'run_id'     => (int) ($request['run_id'] ?? 0),
                'contact_id' => (int) ($request['contact_id'] ?? 0),
                'outcomes'   => $request['outcomes'] ?? null,
            ));

            if (!$result['ok']) {
                return ws_action_error($result['error'], (string) $result['field']);
            }

            unset($result['ok'], $result['error'], $result['status'], $result['field']);
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_scopes.php');
            $result['steps'] = ws_flow_tried_as_read($viewer, $result['steps'], ws_flow_graph_of($flow), null,
                ws_flow_trial_about(ws_flow_run((int) ($request['run_id'] ?? 0)), (int) ($request['contact_id'] ?? 0)));

            return ws_action_ok(array('trial' => $result));

        // The counts of the flow's boxes (flow_counts.php): the runs waiting
        // at each now and its passes done and failed in the days, over the
        // runs the person reads, as the runs list reads them.
        case 'ws_flow_counts':
            $flow = ws_flow_for($viewer, (int) ($request['flow_id'] ?? 0), 'view');

            if (!$flow) {
                return ws_action_error(lang('That flow could not be found.'));
            }

            $counts = ws_flow_counts($viewer, $flow, $request['days'] ?? null);

            if (!$counts['ok']) {
                return ws_action_error($counts['error']);
            }

            return ws_action_ok(array('counts' => array('days' => $counts['days'], 'since' => $counts['since'], 'boxes' => $counts['boxes'], 'left' => $counts['left'], 'partial' => $counts['partial'])));

        // Tidy on the canvas (flow_draft.php): the places of the boxes of the
        // draft as the editor holds it, laid out again; nothing is saved here,
        // the editor's autosave keeps the new places.
        case 'ws_flow_tidy':
            $flow = ws_flow_for($viewer, (int) ($request['flow_id'] ?? 0), 'edit');

            if (!$flow) {
                return ws_action_error(lang('Only the owner of a flow can change it.'));
            }

            return ws_action_ok(array('places' => (object) ws_flow_tidy($request['graph'] ?? null, $request['chosen'] ?? array())));

        // The web address of a flow started by one (flow_web_start.php):
        // shown to and renewed by those who may edit the flow; a renewed
        // address ends the old one.
        // A variable of the live version corrected by whoever may change
        // the flow (flow_variables.php), with a Site Log line.
        case 'ws_flow_variable_set':
            $flow = ws_flow_for($viewer, (int) ($request['flow_id'] ?? 0), 'edit');

            if (!$flow) {
                return ws_action_error(lang('Only the owner of a flow can change it.'));
            }

            $result = ws_flow_variable_correct($viewer, $flow, (string) ($request['name'] ?? ''), (string) ($request['value'] ?? ''), true);

            if (!$result['ok']) {
                return ws_action_error($result['error'], (string) $result['field']);
            }

            return ws_action_ok(array('variables' => ws_flow_variables_shown($flow['id'])));

        case 'ws_flow_web_address':
            $flow = ws_flow_for($viewer, (int) ($request['flow_id'] ?? 0), 'edit');

            if (!$flow) {
                return ws_action_error(lang('Only the owner of a flow can change it.'));
            }

            if (empty($request['renew'])) {
                return ws_action_ok(array('url' => ws_flow_web_address($flow)));
            }

            $result = ws_flow_web_renew($viewer, $flow);

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            return ws_action_ok(array('url' => (string) $result['url']));

        // The shares of a flow (includes/workspace/flow_shares.php), in the
        // canvas's Share dialog: whoever reaches the flow reads them, the
        // share writers' own checks decide who changes them (its owner), the
        // ones the API's share routes make.
        case 'ws_flow_shares':
            $flow = ws_flow_for($viewer, (int) ($request['flow_id'] ?? 0), 'view');

            if (!$flow) {
                return ws_action_error(lang('That flow could not be found.'));
            }

            return ws_action_ok(ws_action_flow_shares_answer($viewer, $flow));

        case 'ws_flow_share_set':
            $flow = ws_flow_for($viewer, (int) ($request['flow_id'] ?? 0), 'view');

            if (!$flow) {
                return ws_action_error(lang('That flow could not be found.'));
            }

            $result = ws_flow_share_set($viewer, $flow, ws_action_flow_share_fields($request));

            if (!$result['ok']) {
                return ws_action_error($result['error'], (string) $result['field']);
            }

            return ws_action_ok(array('share_id' => (int) $result['share_id'], 'created' => (bool) $result['created']) + ws_action_flow_shares_answer($viewer, $flow));

        case 'ws_flow_share_remove':
            $flow = ws_flow_for($viewer, (int) ($request['flow_id'] ?? 0), 'view');

            if (!$flow) {
                return ws_action_error(lang('That flow could not be found.'));
            }

            $result = ws_flow_share_remove($viewer, $flow, (int) ($request['share_id'] ?? 0));

            if (!$result['ok']) {
                return ws_action_error($result['error'], (string) $result['field']);
            }

            return ws_action_ok(ws_action_flow_shares_answer($viewer, $flow));

        // Personal notes (includes/workspace/notes.php): the person's own and
        // the ones shared with them; nobody else's, whatever their role.
        case 'ws_notes':
            // The screen's first load, not its poll: what the Notes cell
            // counts for the screen alone is read (notice_places.php).
            $cell = null;

            if (!empty($request['screen'])) {
                ws_notice_tool_read($viewer, 'notes');
                $cell = ws_notice_cell_count($viewer, 'notes');
            }

            return ws_action_ok(array(
                'cell_notices' => $cell,
                'menu_notices' => ws_notice_menu_count($viewer, $cell),
                'ready' => ws_notes_ready(),
                // Whether My Notes is pinned to the person's panel menu.
                'menu'  => array('ready' => ws_notes_menu_ready(), 'pinned' => ws_notes_menu_pinned((int) $viewer['id'])),
            ) + ws_notes_list($viewer, (string) ($request['search'] ?? '')));

        // Note groups (includes/workspace/note_groups.php): the person's own
        // folders in My Notes and where they keep each note. Every answer
        // carries the groups again, so the screen redraws the folders.
        case 'ws_note_groups':
            return ws_action_ok(array('groups' => ws_note_groups($viewer)));

        case 'ws_note_group_save':
            $group = null;

            if ((int) ($request['group_id'] ?? 0) > 0) {
                $group = ws_note_group_for($viewer, (int) $request['group_id']);

                if (!$group) {
                    return ws_action_error(lang('That group could not be found.'));
                }
            }

            $data = array();

            foreach (array('name', 'color') as $key) {
                if (array_key_exists($key, $request)) {
                    $data[$key] = $request[$key];
                }
            }

            $result = ws_note_group_save($viewer, $data, $group);

            if (!$result['ok']) {
                return ws_action_error($result['error'], (string) $result['field']);
            }

            return ws_action_ok(array('group_id' => (int) $result['group_id'], 'groups' => ws_note_groups($viewer)));

        case 'ws_note_group_order':
            $result = ws_note_groups_order($viewer, array_map('intval', (array) ($request['group_ids'] ?? array())));

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            return ws_action_ok(array('groups' => ws_note_groups($viewer)));

        case 'ws_note_group_delete':
            // A locked group behind the closed lock asks for the PIN (code
            // note_locked), sent again as pin: its notes would come out.
            $result = ws_note_group_delete($viewer, ws_note_group_for($viewer, (int) ($request['group_id'] ?? 0)), is_string($request['pin'] ?? null) ? $request['pin'] : '');

            if (!$result['ok']) {
                return ws_action_error($result['error'], (string) ($result['field'] ?? '')) + array(
                    'code' => (string) ($result['code'] ?? ''),
                    'wait' => (int) ($result['wait'] ?? 0),
                );
            }

            return ws_action_ok(array('groups' => ws_note_groups($viewer)));

        // A note kept in one of the person's groups at a place in its order
        // (position: 0 the first, -1 the last), or in no group (group_id 0).
        case 'ws_note_place':
            $note = ws_note_for($viewer, (int) ($request['note_id'] ?? 0), 'view');

            if (!$note) {
                return ws_action_error(lang('That note could not be found.'));
            }

            // A note behind the closed lock is not moved; a shared note of
            // the person's own asks before it goes into their locked group,
            // which takes its shares back (note_lock.php).
            $locked = ws_action_note_locked($viewer, $note);

            if ($locked) {
                return $locked;
            }

            $refusal = ws_note_lock_place_check($viewer, $note, (int) ($request['group_id'] ?? 0), !empty($request['confirm']));

            if ($refusal) {
                return ws_action_error($refusal['error']) + array('code' => $refusal['code'], 'shares' => (int) ($refusal['shares'] ?? 0));
            }

            $result = ws_note_place($viewer, $note, (int) ($request['group_id'] ?? 0), (int) ($request['position'] ?? -1));

            if (!$result['ok']) {
                return ws_action_error($result['error'], (string) $result['field']);
            }

            ws_note_lock_place_after($viewer, ws_note($note['id']), (int) $result['group_id']);

            return ws_action_ok(array(
                'note_id'  => (int) $note['id'],
                'group_id' => (int) $result['group_id'],
                'groups'   => ws_note_groups($viewer),
            ));

        // The notes lock (includes/workspace/note_lock.php): the person's
        // PIN, the time an opened lock stays open, Lock now, a new PIN by the
        // old one or a code by e-mail. Every answer carries the lock's state
        // again; a refusal carries its code and the pause left.
        case 'ws_note_lock':
        case 'ws_note_lock_setup':
        case 'ws_note_lock_open':
        case 'ws_note_lock_now':
        case 'ws_note_lock_change':
        case 'ws_note_lock_time':
        case 'ws_note_lock_off':
        case 'ws_note_lock_code':
            $pin = is_string($request['pin'] ?? null) ? $request['pin'] : '';
            $result = array('ok' => true);

            if ($action === 'ws_note_lock_setup') {
                $result = ws_note_lock_setup($viewer, $pin, is_string($request['pin2'] ?? null) ? $request['pin2'] : '', $request['minutes'] ?? 5);
            } elseif ($action === 'ws_note_lock_open') {
                $result = ws_note_lock_open($viewer, $pin, (int) ($request['note_id'] ?? 0));
            } elseif ($action === 'ws_note_lock_now') {
                ws_note_lock_close();
            } elseif ($action === 'ws_note_lock_change') {
                $code = is_string($request['code'] ?? null) ? $request['code'] : '';
                $result = ws_note_lock_change($viewer, ($code !== '') ? 'code' : 'pin', ($code !== '') ? $code : (is_string($request['current'] ?? null) ? $request['current'] : ''),
                    $pin, is_string($request['pin2'] ?? null) ? $request['pin2'] : '');
            } elseif ($action === 'ws_note_lock_time') {
                $result = ws_note_lock_set_time($viewer, $pin, $request['minutes'] ?? '');
            } elseif ($action === 'ws_note_lock_off') {
                $result = ws_note_lock_turn_off($viewer, $pin);
            } elseif ($action === 'ws_note_lock_code') {
                $result = ws_note_lock_code_send($viewer);
            }

            if (!$result['ok']) {
                return ws_action_error($result['error'], (string) $result['field']) + array(
                    'code' => (string) $result['code'],
                    'wait' => (int) $result['wait'],
                    'lock' => ws_note_lock_state($viewer),
                );
            }

            return ws_action_ok(array('lock' => ws_note_lock_state($viewer)) + (isset($result['email']) ? array('email' => $result['email']) : array()));

        // A note or a group of the person's own locked or unlocked. Locking
        // a shared one answers code confirm (with how many shares) until it
        // is asked again with confirm; unlocking needs the lock open or the
        // PIN (note_lock.php).
        case 'ws_note_lock_note':
        case 'ws_note_group_lock':
            if ($action === 'ws_note_lock_note') {
                $note = ws_note_for($viewer, (int) ($request['note_id'] ?? 0), 'owner');
                $result = ws_note_lock_note($viewer, $note, !empty($request['locked']), !empty($request['confirm']), is_string($request['pin'] ?? null) ? $request['pin'] : '');
            } else {
                $group = ws_note_group_for($viewer, (int) ($request['group_id'] ?? 0));
                $result = ws_note_lock_group($viewer, $group, !empty($request['locked']), !empty($request['confirm']), is_string($request['pin'] ?? null) ? $request['pin'] : '');
            }

            if (!$result['ok']) {
                return ws_action_error($result['error'], (string) $result['field']) + array(
                    'code'   => (string) $result['code'],
                    'wait'   => (int) $result['wait'],
                    'shares' => (int) ($result['shares'] ?? 0),
                );
            }

            return ws_action_ok(array('shares' => (int) $result['shares'], 'groups' => ws_note_groups($viewer), 'lock' => ws_note_lock_state($viewer)));

        // Shared note groups (includes/workspace/note_group_shares.php):
        // who has a group, sharing it with people or in a channel, taking a
        // share back or leaving, and a note taken out of a group by whoever
        // may.
        case 'ws_note_group_shares':
            $group = ws_note_group_reached($viewer, (int) ($request['group_id'] ?? 0));

            if (!$group) {
                return ws_action_error(lang('That group could not be found.'));
            }

            return ws_action_ok(array('group_id' => (int) $group['id'], 'reach' => $group['reach'], 'shares' => ws_note_group_shares_present($viewer, $group)));

        case 'ws_note_group_share':
            $group = ws_note_group_for($viewer, (int) ($request['group_id'] ?? 0));

            if (!$group) {
                return ws_action_error(lang('Only the owner of a group can share it.'));
            }

            if ((int) ($request['channel_id'] ?? 0) > 0) {
                $channel = ws_action_channel($viewer, $request, 'post');

                if (!is_array($channel)) {
                    return ws_action_error($channel);
                }

                $result = ws_note_group_share_channel($viewer, $group, $channel);
            } else {
                $result = ws_note_group_share_people($viewer, $group, (array) ($request['user_ids'] ?? array()), !empty($request['can_edit']));
            }

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            return ws_action_ok(array('group_id' => (int) $group['id'], 'shares' => ws_note_group_shares_present($viewer, $group + array('reach' => 'owner'))));

        case 'ws_note_group_unshare':
            $group = ws_note_group_reached($viewer, (int) ($request['group_id'] ?? 0));
            $result = ws_note_group_unshare($viewer, $group, (int) ($request['share_id'] ?? 0));

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            return ws_action_ok(array('groups' => ws_note_groups($viewer)));

        case 'ws_note_group_take_out':
            $group = ws_note_group_reached($viewer, (int) ($request['group_id'] ?? 0));
            $note = ws_note_for($viewer, (int) ($request['note_id'] ?? 0), 'view');

            if (!$group || !$note) {
                return ws_action_error(lang('That note is not in the group.'));
            }

            $locked = ws_action_note_locked($viewer, $note);

            if ($locked) {
                return $locked;
            }

            $result = ws_note_group_take_out($viewer, $group, $note);

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            return ws_action_ok(array('note_id' => (int) $note['id'], 'groups' => ws_note_groups($viewer)));

        // My Notes pinned to the panel menu, right under the workspace, or
        // taken off it: the person's own choice.
        case 'ws_note_menu_pin':
            if (!ws_notes_menu_pin($viewer, !empty($request['pinned']))) {
                return ws_action_error(lang('The workspace is not installed yet: the database has to be updated first.'));
            }

            // The row's drawn icon, for the screen to add the row without a reload.
            return ws_action_ok(array(
                'pinned' => !empty($request['pinned']),
                'icon'   => function_exists('pg_menu_icon_tile') ? pg_menu_icon_tile(pg_menu_icon('notes', '', ''), pg_menu_category_tone(24)) : '',
            ));

        case 'ws_note_get':
            $note = ws_note_for($viewer, (int) ($request['note_id'] ?? 0), 'view');

            if (!$note) {
                return ws_action_error(lang('That note could not be found.'));
            }

            $locked = ws_action_note_locked($viewer, $note);

            if ($locked) {
                return $locked;
            }

            // Its earlier versions, or one of them: for whoever may read it.
            if (!empty($request['versions'])) {
                return ws_action_ok(array('versions' => ws_note_versions($viewer, $note)));
            }

            if (!empty($request['version'])) {
                $version = ws_note_version($viewer, $note, (int) $request['version']);

                return $version ? ws_action_ok(array('version' => $version)) : ws_action_error(lang('That version could not be found.'));
            }

            // Open in front of the person: what the inbox said about it is
            // read, and the Notes cell's count comes back (notice_places.php).
            $cell = null;

            if (!empty($request['seen'])) {
                ws_note_mark_seen($viewer, $note['id']);
                $cell = ws_notice_cell_count($viewer, 'notes');
            }

            $present = ws_note_present($viewer, $note);
            $present = ws_note_places_add($viewer, array($present))[0];
            $present['scheduled'] = function_exists('ws_scheduled_for_note') ? ws_scheduled_for_note($viewer, $note['id']) : array();

            return ws_action_ok(array('note' => $present, 'cell_notices' => $cell, 'menu_notices' => ws_notice_menu_count($viewer, $cell)));

        case 'ws_note_save':
            $data = array('note_id' => (int) ($request['note_id'] ?? 0));
            $locked = ($data['note_id'] > 0) ? ws_action_note_locked($viewer, ws_note_for($viewer, $data['note_id'], 'view')) : null;

            if ($locked) {
                return $locked;
            }

            foreach (array('title', 'body', 'pinned', 'base', 'revision', 'version', 'keep_before') as $field) {
                if (array_key_exists($field, $request)) {
                    $data[$field] = $request[$field];
                }
            }

            $result = ws_note_save($viewer, $data);

            if (!$result['ok']) {
                return ws_action_error($result['error'], $result['conflict'] ? 'conflict' : '');
            }

            return ws_action_ok(array('note' => ws_note_present($viewer, ws_note_for($viewer, $result['note_id'], 'view'))));

        case 'ws_note_delete':
            // ws_note_delete() checks who may: a person's note its owner, a
            // channel's note its writer or the channel's managers.
            $note = ws_note_for($viewer, (int) ($request['note_id'] ?? 0), 'view');

            if (!$note) {
                return ws_action_error(lang('Only the one who wrote a note can delete it.'));
            }

            $locked = ws_action_note_locked($viewer, $note);

            if ($locked) {
                return $locked;
            }

            $result = ws_note_delete($viewer, $note);

            return $result['ok'] ? ws_action_ok() : ws_action_error($result['error']);

        case 'ws_note_from_message':
            $message = ws_message((int) ($request['message_id'] ?? 0));

            if (!$message) {
                return ws_action_error(lang('That message could not be found.'));
            }

            $result = ws_note_from_message($viewer, $message);

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            return ws_action_ok(array('note_id' => $result['note_id'], 'existing' => $result['existing']));

        // Shared with colleagues (to read or to edit), or in a channel (to be
        // read there); a share taken back, or left by the one it was for.
        case 'ws_note_share':
            $note = ws_note_for($viewer, (int) ($request['note_id'] ?? 0), 'owner');

            if (!$note) {
                return ws_action_error(lang('Only the one who wrote a note can share it.'));
            }

            if ((int) ($request['channel_id'] ?? 0) > 0) {
                $channel = ws_action_channel($viewer, $request, 'post');

                if (!is_array($channel)) {
                    return ws_action_error($channel);
                }

                $result = ws_note_share_channel($viewer, $note, $channel);

                return $result['ok'] ? ws_action_ok(array('channel_id' => (int) $channel['id'], 'message_id' => $result['message_id'])) : ws_action_error($result['error']);
            }

            $result = ws_note_share_people($viewer, $note, (array) ($request['user_ids'] ?? array()), !empty($request['can_edit']));

            return $result['ok'] ? ws_action_ok(array('shared' => $result['shared'])) : ws_action_error($result['error']);

        case 'ws_note_unshare':
            $note = ws_note_for($viewer, (int) ($request['note_id'] ?? 0), 'view');

            if (!$note) {
                return ws_action_error(lang('That note could not be found.'));
            }

            $result = ws_note_unshare($viewer, $note, (int) ($request['share_id'] ?? 0));

            return $result['ok'] ? ws_action_ok() : ws_action_error($result['error']);

        case 'ws_note_channel':
            $note = ws_note_for($viewer, (int) ($request['note_id'] ?? 0), 'owner');

            if (!$note) {
                return ws_action_error(lang('Only the one who wrote a note can share it.'));
            }

            $result = ws_note_to_channel($viewer, $note, array(
                'name'          => $request['name'] ?? '',
                'kind'          => $request['kind'] ?? 'public',
                'topic'         => $request['topic'] ?? '',
                'contact_id'    => $request['contact_id'] ?? 0,
                'customer_type' => $request['customer_type'] ?? '',
                'customer_id'   => $request['customer_id'] ?? 0,
                'department_id' => $request['department_id'] ?? 0,
                'members'       => (array) ($request['members'] ?? array()),
                'color'         => $request['color'] ?? 0,
                'icon'          => $request['icon'] ?? '',
                'contact_groups' => true,
            ));

            if (!$result['ok']) {
                return ws_action_error($result['error'], $result['field']);
            }

            return ws_action_ok(array('channel_id' => $result['channel_id'], 'warning' => $result['error']));

        // A note written in a channel from the composer: the note and its
        // card in one move; channel_edit lets the channel's posters change it.
        case 'ws_note_channel_write':
            $channel = ws_action_channel($viewer, $request, 'post');

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $result = ws_note_channel_write($viewer, $channel, array(
                'title'        => (string) ($request['title'] ?? ''),
                'body'         => (string) ($request['body'] ?? ''),
                'channel_edit' => !empty($request['channel_edit']),
            ));

            if (!$result['ok']) {
                return ws_action_error($result['error'], $result['field']);
            }

            return ws_action_ok(array('note_id' => $result['note_id'], 'message_id' => $result['message_id'], 'revision' => $result['revision']));

        // A Data table made in a channel from the composer's "Table" window:
        // the table and its card in one move (wtable_card.php).
        case 'ws_wtable_channel_new':
            $channel = ws_action_channel($viewer, $request, 'post');

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $result = ws_wtable_channel_new($viewer, $channel, array(
                'name'    => is_string($request['name'] ?? null) ? $request['name'] : '',
                'starter' => is_string($request['starter'] ?? null) ? $request['starter'] : '',
                'samples' => !empty($request['samples']),
            ));

            if (!$result['ok']) {
                return ws_action_error(ws_wtable_card_refusal_text($result), (string) $result['field']);
            }

            return ws_action_ok(array('table_id' => $result['table_id'], 'message_id' => $result['message_id']));

        // A channel's table that has no card: its "Show in the channel".
        case 'ws_wtable_card_post':
            $result = ws_wtable_card_post($viewer, ws_wtable((int) ($request['table_id'] ?? 0)));

            if (!$result['ok']) {
                return ws_action_error(ws_wtable_card_refusal_text($result), (string) $result['field']);
            }

            return ws_action_ok(array('message_id' => $result['message_id']));

        // "Send as Word" of a note's card: the note's newest text posted as
        // a .docx file message; the note stays.
        case 'ws_note_card_word':
            $channel = ws_action_channel($viewer, $request, 'post');

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $result = ws_note_card_word($viewer, $channel, (int) ($request['note_id'] ?? 0));

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            return ws_action_ok(array('message_id' => $result['message_id']));

        // "Send as Word" of the same window: the text posted as a .docx file
        // message, no note kept.
        case 'ws_note_channel_word':
            $channel = ws_action_channel($viewer, $request, 'post');

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $result = ws_note_channel_word($viewer, $channel, array(
                'title' => (string) ($request['title'] ?? ''),
                'body'  => (string) ($request['body'] ?? ''),
            ));

            if (!$result['ok']) {
                return ws_action_error($result['error'], $result['field']);
            }

            return ws_action_ok(array('message_id' => $result['message_id']));

        // The owner's switch on a channel card: may the channel's posters edit?
        case 'ws_note_channel_edit':
            $note = ws_note_for($viewer, (int) ($request['note_id'] ?? 0), 'owner');

            if (!$note) {
                return ws_action_error(lang('Only the one who wrote a note can share it.'));
            }

            $result = ws_note_channel_edit_set($viewer, $note, (int) ($request['channel_id'] ?? 0), !empty($request['can_edit']));

            return $result['ok'] ? ws_action_ok(array('message_id' => $result['message_id'])) : ws_action_error($result['error']);

        // A person's own note shared in a channel becomes the channel's.
        case 'ws_note_move':
            $note = ws_note_for($viewer, (int) ($request['note_id'] ?? 0), 'owner');

            if (!$note) {
                return ws_action_error(lang('Only the one who wrote a note can move it to a channel.'));
            }

            $result = ws_note_move($viewer, $note, ws_channel((int) ($request['channel_id'] ?? 0)));

            return $result['ok'] ? ws_action_ok(array('message_id' => $result['message_id'])) : ws_action_error($result['error']);

        // A channel's note copied into the reader's own notes.
        case 'ws_note_copy_mine':
            $note = ws_note_for($viewer, (int) ($request['note_id'] ?? 0), 'view');

            if (!$note) {
                return ws_action_error(lang('That note could not be found.'));
            }

            $result = ws_note_copy_mine($viewer, $note);

            return $result['ok'] ? ws_action_ok(array('note_id' => $result['note_id'])) : ws_action_error($result['error']);

        // A file attached to a note, kept for those who may read it.
        case 'ws_note_file':
            $note = ws_note_for($viewer, (int) ($request['note_id'] ?? 0), 'edit');

            if (!$note) {
                return ws_action_error(lang('That note could not be found.'));
            }

            $locked = ws_action_note_locked($viewer, $note);

            if ($locked) {
                return $locked;
            }

            // A form part as the screen sends it, or base64 (ws_upload_request_file()).
            $file = ws_upload_request_file($request);

            if (!$file['ok']) {
                return ws_action_error($file['error']);
            }

            $result = ws_note_file_store_bytes($viewer, $note, $file['name'], (string) $file['binary']);

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            return ws_action_ok(array('file' => array('id' => $result['id'], 'name' => $result['name'], 'url' => $result['url'], 'image' => $result['image'])));

        // Claude asked in a note, and its answer written into it.
        case 'ws_note_claude':
            $note = ws_note_for($viewer, (int) ($request['note_id'] ?? 0), 'edit');

            if (!$note) {
                return ws_action_error(lang('That note could not be found.'));
            }

            $locked = ws_action_note_locked($viewer, $note);

            if ($locked) {
                return $locked;
            }

            $asked = array();

            foreach (array_slice((array) ($request['lines'] ?? array()), 0, 5) as $line) {
                $result = ws_note_claude_ask($viewer, $note, (string) $line);

                if (!$result['ok']) {
                    return ws_action_error($result['error']);
                }

                $asked[] = $result['request_id'];
            }

            if (!empty($asked) && function_exists('ws_claude_dispatch')) {
                ws_claude_dispatch();
            }

            return ws_action_ok(array('requests' => $asked, 'claude' => ws_note_claude_state($viewer, $note['id'])));

        case 'ws_note_claude_deliver':
            $note = ws_note_for($viewer, (int) ($request['note_id'] ?? 0), 'edit');

            if (!$note) {
                return ws_action_error(lang('That note could not be found.'));
            }

            $locked = ws_action_note_locked($viewer, $note);

            if ($locked) {
                return $locked;
            }

            $changed = ws_note_claude_deliver($viewer, $note, (int) ($request['request_id'] ?? 0));

            return ws_action_ok(array('changed' => $changed, 'note' => ws_note_present($viewer, ws_note_for($viewer, $note['id'], 'view'))));

        // A Word or Excel file of a message, read on the server for the
        // preview window (includes/fn/office.php); whoever may read the
        // channel may look. Asked with edit, a workbook also says which of
        // its cells may be changed, and a document which paragraphs, for
        // someone who may write in the channel, and whether the edited file
        // takes the old one's place (their own message) or goes as an
        // edited copy. A .csv or .tsv is drawn as a sheet and only looked
        // at, read with the separator and character set the choice above
        // it sends (delimiter, encoding). An .xls is only looked at too;
        // can_copy says whether the viewer may send a copy as .xlsx
        // (ws_file_office_copy).
        case 'ws_file_office':
            pg_office_load();

            $message = ws_message((int) ($request['message_id'] ?? 0));
            $channel = $message ? ws_channel($message['channel_id']) : null;

            if (!$message || !$channel || !ws_can_read_channel($viewer, $channel) || ((int) $message['deleted_at'] > 0)) {
                return ws_action_error(lang('That message could not be found.'));
            }

            $stored = ((int) $message['file_id'] > 0) ? (string) db_value("SELECT name FROM files WHERE id = '" . (int) $message['file_id'] . "'") : '';

            if (($stored === '') && ((int) $message['file_id'] > 0)) {
                return ws_action_error(lang('The file could not be found.'));
            }

            if (($stored === '') || (pg_office_preview_kind($message['file_name']) === '')) {
                return ws_action_error(lang('There is no preview for this kind of file.'));
            }

            // A presentation's Slides tab asks for one slide's pictures at a
            // time (slide), read with the channel reader's rights and never
            // kept as files; with the stamp of the read that drew it, a file
            // changed since says so.
            if (isset($request['slide']) && (pg_office_preview_kind($message['file_name']) === 'pptx')) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/office_pptx_slides.php');
                $pictures = pg_office_pptx_slide_pictures(pg_file_reader_path($stored), $request['slide'], $request['stamp'] ?? null);

                if (!$pictures['ok']) {
                    return ws_action_error($pictures['error']);
                }

                return ws_action_ok(array('pictures' => (object) $pictures['pictures'], 'lost' => $pictures['lost'], 'changed' => $pictures['changed']));
            }

            // A macro file posted before channels refused them opens read only: its edit would be refused.
            $editing = !empty($request['edit']) && (pg_office_kind($message['file_name']) !== '') && ws_can_post_channel($viewer, $channel) && !ws_upload_refused($message['file_name']);
            // The file may be in the object store: the reader gets a copy.
            $office = pg_office_read(pg_file_reader_path($stored), $message['file_name'], $editing, pg_office_csv_choice($request));

            if (!$office['ok']) {
                return ws_action_error($office['error']);
            }

            unset($office['ok'], $office['error']);

            $answer = array('name' => (string) $message['file_name'], 'office' => $office);

            if ($office['kind'] === 'xls') {
                $answer['can_copy'] = ws_can_post_channel($viewer, $channel);
            }

            if ($editing) {
                $answer['can_replace'] = ws_file_can_replace($viewer, $message, $channel);
                $answer['can_send'] = true;
                // A document's Picture button lists this channel's pictures.
                $answer['channel_id'] = (int) $channel['id'];
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');

            // "Save as data" for a sheet: the Data tables' import reads the
            // sheet shown (workspace_wtables.php, import_read with message)
            // into a new table of this channel or a table the person may write.
            if (ws_wtables_ready() && ws_wtable_import_file_offered($message['file_name'], ws_can_post_channel($viewer, $channel), ws_wtable_home_writable($viewer, (int) $channel['id']) !== null)) {
                $answer['table_import'] = array(
                    'url'     => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace_wtables.php',
                    'channel' => (string) $channel['name'],
                    'tables'  => ws_wtable_import_file_targets(ws_wtables_reached($viewer, 'all')),
                );
            }

            return ws_action_ok($answer);

        // The cells changed in a workbook's preview, or the paragraphs in a
        // document's, written into a copy of the file: saved over the
        // person's own file (the old one stays as an earlier version) or
        // sent as an edited copy of somebody else's, the way a text file is.
        case 'ws_file_office_save':
            pg_office_load();

            $target = ws_file_edit_target($viewer, (int) ($request['message_id'] ?? 0), 'office');

            if (!is_array($target)) {
                return ws_action_error($target);
            }

            list($message, $channel) = $target;

            if (!ws_can_post_channel($viewer, $channel)) {
                return ws_action_error(lang('You cannot post in that channel.'));
            }

            // A large sheet takes a few seconds to rewrite.
            pg_time_limit(120);

            $changes = (pg_office_kind($message['file_name']) === 'docx') ? ($request['paragraphs'] ?? null) : ($request['cells'] ?? null);
            $edited = ws_file_office_edited($message, $changes, (string) ($request['office_version'] ?? ''));

            if (!$edited['ok']) {
                return ws_action_error($edited['error']);
            }

            if (($request['as'] ?? '') === 'replace') {
                $result = ws_message_file_replace($viewer, $message, $channel, (string) $message['file_name'], $edited['data']);

                if (!$result['ok']) {
                    return ws_action_error($result['error']);
                }

                $payload = ws_message_payloads($viewer, array(ws_message($message['id'])));

                return ws_action_ok(array('message' => $payload[0]));
            }

            $result = ws_message_file_send($viewer, $message, $channel, (string) $message['file_name'], $edited['data']);

            return $result['ok'] ? ws_action_ok(array('message_id' => $result['message_id'])) : ws_action_error($result['error']);

        // An .xls written again as .xlsx by the shared writer
        // (pg_office_xls_copy()) and sent as a new message's file, in reply
        // to the original, for whoever may read and post in the channel; the
        // copy is then changed as any workbook is.
        case 'ws_file_office_copy':
            pg_office_load();

            $message = ws_message((int) ($request['message_id'] ?? 0));
            $channel = $message ? ws_channel($message['channel_id']) : null;

            if (!$message || !$channel || !ws_can_read_channel($viewer, $channel) || ((int) $message['deleted_at'] > 0)) {
                return ws_action_error(lang('That message could not be found.'));
            }

            if (!ws_can_post_channel($viewer, $channel)) {
                return ws_action_error(lang('You cannot post in that channel.'));
            }

            $stored = ((int) $message['file_id'] > 0) ? (string) db_value("SELECT name FROM files WHERE id = '" . (int) $message['file_id'] . "'") : '';

            if (($stored === '') || (pg_office_preview_kind($message['file_name']) !== 'xls')) {
                return ws_action_error(lang('Only an .xls file is saved as a copy here.'));
            }

            pg_time_limit(120);

            $target = tempnam(sys_get_temp_dir(), 'pg_xls_copy_');
            // The writer makes the archive itself: an empty file left in its
            // place is no zip.
            @unlink($target);
            $copied = pg_office_xls_copy(pg_file_reader_path($stored), $target);
            $bytes = $copied['ok'] ? @file_get_contents($target) : false;
            @unlink($target);

            if (!$copied['ok']) {
                return ws_action_error($copied['error']);
            }

            $result = ws_message_send_file_bytes($viewer, $channel, '', pg_office_xls_copy_name($message['file_name']), $bytes, array('parent_id' => (int) $message['id']));

            return $result['ok'] ? ws_action_ok(array('message_id' => $result['message_id'])) : ws_action_error($result['error']);

        // "New spreadsheet" or "New document" of the attach menu: an empty
        // workbook or document written by the product's own writer
        // (pg_office_new_bytes()) and posted as the person's message, with
        // the upload checks of any file; the screen then opens it for
        // editing, where saving puts the edited file in its place.
        case 'ws_file_office_new':
            pg_office_load();

            $channel = ws_action_channel($viewer, $request, 'post');

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $kind = (string) ($request['kind'] ?? '');
            $bytes = pg_office_new_bytes($kind);

            if ($bytes === '') {
                return ws_action_error(lang('Only a spreadsheet or a document is made here.'));
            }

            $result = ws_message_send_file_bytes($viewer, $channel, '', pg_office_new_name($kind), $bytes);

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            $payload = ws_message_payloads($viewer, array(ws_message($result['message_id'])));

            return ws_action_ok(array('message_id' => (int) $result['message_id'], 'message' => isset($payload[0]) ? $payload[0] : null));

        // Text files in a conversation (includes/workspace/file_edits.php):
        // read, and saved over the person's own file or sent as an edited
        // copy of somebody else's.
        case 'ws_file_text':
            $target = ws_file_edit_target($viewer, (int) ($request['message_id'] ?? 0), 'text');

            if (!is_array($target)) {
                return ws_action_error($target);
            }

            list($message, $channel) = $target;
            $text = ws_file_text_read((int) $message['file_id'], true);

            if ($text === null) {
                return ws_action_error(lang('This file is too large, or is not text, to be opened here.'));
            }

            return ws_action_ok(array(
                'name'        => (string) $message['file_name'],
                // The version opened, sent back with the save.
                'file_id'     => (int) $message['file_id'],
                'text'        => $text,
                'markdown'    => ws_file_is_markdown($message['file_name']),
                'can_replace' => ws_file_can_replace($viewer, $message, $channel),
                'can_send'    => ws_can_post_channel($viewer, $channel),
            ));

        case 'ws_file_text_save':
            $target = ws_file_edit_target($viewer, (int) ($request['message_id'] ?? 0), 'text');

            if (!is_array($target)) {
                return ws_action_error($target);
            }

            list($message, $channel) = $target;
            $text = str_replace("\r\n", "\n", (string) ($request['text'] ?? ''));

            if (strlen($text) > WS_FILE_TEXT_MAX) {
                return ws_action_error(lang(array('string' => 'The file is larger than {var:1} MB.', 'vars' => round(WS_FILE_TEXT_MAX / 1048576, 1))));
            }

            if (trim($text) === '') {
                return ws_action_error(lang('The file is empty.'));
            }

            // Written back in the encoding it was read in, byte order mark
            // and all, so the program it came from opens it as before.
            $made = ws_file_text_save_bytes($text, (string) $message['file_name'], ws_file_text_source_encoding((int) $message['file_id']), ($request['encoding'] ?? '') === 'utf-8',
                (($request['as'] ?? '') === 'replace') ? ws_file_can_replace($viewer, $message, $channel) : ws_can_post_channel($viewer, $channel));

            if (!$made['ok']) {
                return ws_action_error($made['error']) + array('code' => $made['code']);
            }

            $bytes = $made['bytes'];

            // UTF-16 takes two bytes a letter: the file must still open.
            if (strlen($bytes) > WS_FILE_TEXT_MAX) {
                return ws_action_error(lang(array('string' => 'The file is larger than {var:1} MB.', 'vars' => round(WS_FILE_TEXT_MAX / 1048576, 1))));
            }

            if (($request['as'] ?? '') === 'replace') {
                // Saved over a newer version than the window was opened on
                // (another tab, a second save), the outdated words would
                // replace it unseen.
                if (ws_file_edit_stale($message, (int) ($request['file_id'] ?? 0))) {
                    return ws_action_error(lang('This file was changed meanwhile. Open it again to see its newest version.'));
                }

                $result = ws_message_file_replace($viewer, $message, $channel, (string) $message['file_name'], base64_encode($bytes));

                if (!$result['ok']) {
                    return ws_action_error($result['error']);
                }

                $payload = ws_message_payloads($viewer, array(ws_message($message['id'])));

                return ws_action_ok(array('message' => $payload[0]));
            }

            $result = ws_message_file_send($viewer, $message, $channel, (string) $message['file_name'], base64_encode($bytes));

            return $result['ok'] ? ws_action_ok(array('message_id' => $result['message_id'])) : ws_action_error($result['error']);

        case 'ws_file_history':
            $message = ws_message((int) ($request['message_id'] ?? 0));

            if (!$message || ((int) $message['deleted_at'] > 0) || !ws_can_read_channel($viewer, ws_channel($message['channel_id']))) {
                return ws_action_error(lang('That message could not be found.'));
            }

            return ws_action_ok(array('versions' => ws_file_history($message['id'], (int) $viewer['id'])));

        // The message a tag points at, for its popup: only for a reader of
        // its channel (message_refs.php).
        case 'ws_message_ref':
            return ws_action_ok(ws_message_ref_popup($viewer, (int) ($request['message_id'] ?? 0)));

        // The # list's Message kind: the box's channel's messages by number,
        // words or as the latest, behind the tag's right (message_refs.php).
        case 'ws_message_ref_search':
            return ws_action_ok(array('items' => ws_message_ref_search($viewer, (string) ($request['q'] ?? ''), (int) ($request['channel_id'] ?? 0))));

        // The overview: what is coming, what was written to the person, the
        // latest decisions, the channels they could join and the tables
        // they opened last (ids kept by their browser).
        case 'ws_home':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/home.php');

            return ws_action_ok(ws_home($viewer, $request['tables'] ?? array()));

        case 'ws_bootstrap':
            $me = ws_people(array($viewer['id']));

            // A screen that printed the Workspace list's data with the page
            // (ws_side_inline()) already holds the channels, groups,
            // discussions and notification counts: they are not read twice. With the
            // Workspace off only the Flows screen asks: none of them.
            $workspace = ws_enabled();
            $lean = !empty($request['lean']);
            $places = ($workspace && !$lean)
                ? ws_notice_apply($viewer, ws_channels_for($viewer, false, WS_SIDE_UNREAD_CAP), ws_threads_for($viewer))
                : array('channels' => array(), 'threads' => array(), 'tool_notices' => array(), 'sum' => 0);

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

            return ws_action_ok(array(
                'me'          => ($me[$viewer['id']] ?? array()) + array('rights' => array(
                    'assign'   => $viewer['assign'],
                    'board'    => $viewer['board'],
                    'settings' => $viewer['settings'],
                    'staff'    => ($viewer['role'] < 3),
                    'leads'    => ws_lead_departments($viewer['id']),
                )),
                'people'      => ws_team_members(),
                'departments' => array_values(ws_departments(true)),
                'channels'    => !$workspace ? array() : ($lean ? null : $places['channels']),
                'groups'      => !$workspace ? array() : ($lean ? null : ws_groups_for($viewer)),
                'threads'     => !$workspace ? array() : ($lean ? null : $places['threads']),
                'notices'     => !$workspace ? 0 : ($lean ? null : $places['sum']),
                // The part of it each tools dock cell counts.
                'tool_notices' => !$workspace ? array() : ($lean ? null : $places['tool_notices']),
                'statuses'    => ws_task_statuses(),
                'priorities'  => ws_task_priorities(),
                'ref_types'   => ws_ref_types($viewer),
                // The kinds of record this person edits from the drawer.
                'quick_edit'  => array_values(array_filter(ws_quick_edit_types(), function ($type) use ($viewer) {
                    return ws_change_allowed($viewer, $type, 0);
                })),
                'commands'    => ws_command_help($viewer),
                // The order of the "/" list's groups, as /help has them.
                'command_groups' => array_keys(ws_command_group_labels()),
                // The days, estimates and priorities the argument popup
                // offers after a command.
                'command_values' => ws_command_suggestions(null, $viewer),
                // The screen sends files as form parts (apiUpload()) and
                // says a refusal it knows when a file is added.
                'upload'      => array_merge(array('accept' => ''), ws_upload_browser_rules()),
                'interact'    => ws_interact_ready(),
                'reactions'   => ws_reaction_quick(),
                'claude'      => function_exists('ws_claude_boot') ? ws_claude_boot() : null,
                'ai'          => function_exists('ws_ai_boot') ? ws_ai_boot() : null,
                'agent_face'  => function_exists('ws_agent_face') ? ws_agent_face(array()) : null,
                'models'      => ws_talk_models_boot($viewer),
                'mcp'         => function_exists('ws_mcp_boot') ? ws_mcp_boot() : array(),
                'now'         => time(),
            ));

        // The Workspace list of the main menu, asked for the first time its
        // panel opens on a page that did not print it (ws_side_payload()).
        // It only reads: the person is not marked as looking at the
        // workspace (no ws_sync_seen()), so their push messages still come.
        case 'ws_side':
            if (!headers_sent()) {
                header('Cache-Control: private, no-store');
            }

            return ws_action_ok(ws_side_payload($viewer, ''));

        // "Mark as unread" on a message: the person's own read mark goes to
        // the message before it (ws_channel_unread_check()); the screen holds
        // it until the channel is left or written in.
        case 'ws_channel_unread':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $checked = ws_channel_unread_check($viewer, $channel, (int) ($request['message_id'] ?? 0));

            if (!$checked['ok']) {
                return ws_action_error($checked['error']);
            }

            ws_channel_mark_unread($channel['id'], $viewer['id'], $checked['mark']);

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/briefing.php');

            return ws_action_ok(array(
                'read_mark' => $checked['mark'],
                'new_count' => ws_channel_new_since($viewer['id'], $channel['id'], $checked['mark'])['count'],
                'newest_id' => (int) db_value("SELECT MAX(id) FROM ws_messages WHERE channel_id = '" . (int) $channel['id'] . "'"),
            ));

        // "Mark all as read" of the list's Unread filter (ws_read_all()):
        // the list is asked again after it.
        case 'ws_read_all':
            return ws_action_ok(array('marked' => ws_read_all($viewer)));

        case 'ws_channels':
            return ws_action_ok(array(
                'channels' => ws_channels_for($viewer, false, WS_SIDE_UNREAD_CAP),
                'groups'   => ws_groups_for($viewer),
                'threads'  => ws_threads_for($viewer),
                'archived' => !empty($request['archived']) ? ws_channels_for($viewer, true, WS_SIDE_UNREAD_CAP) : array(),
            ));

        // A channel's settings, asked for from the sidebar without opening
        // the conversation.
        case 'ws_channel_get':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            return ws_action_ok(array('channel' => ws_channel_detail($viewer, $channel)));

        // "New direct message": the people of the team the reader may
        // write to, those online first (direct.php).
        case 'ws_direct_people':
            if (!ws_direct_on()) {
                return ws_action_error(lang('Direct messages are not switched on.'));
            }

            $direct_people = ws_direct_people($viewer);

            return ws_action_ok(array(
                'people' => $direct_people,
                // Nobody else in the team: what to say, and the way to
                // Create User for a person who may add one.
                'empty'  => ws_direct_picker_empty(count($direct_people), (int) $user['role'], OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_user.php'),
                // For staff, the accounts outside the team: a chat
                // conversation in the frame.
                'others' => ws_direct_others_offered((int) $user['role'], ws_direct_on()) ? ws_direct_others() : array(),
            ));

        case 'ws_channel_open':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            // The room of a mailbox kept in no channel never opens as a
            // channel (mail_room.php): its mail is on the E-mails screen.
            if (ws_channel_is_mailbox($channel)) {
                return ws_action_error(lang('This mailbox is read and answered on the Incoming e-mail screen.'));
            }

            // A discussion opens beside its channel (threads.php): asked for
            // as a channel - a link, a search, a mention - it says where.
            if (ws_channel_is_thread($channel) && empty($request['as_thread'])) {
                return ws_action_ok(array('thread_of' => array(
                    'channel_id' => ws_thread_parent_id($channel),
                    'thread_id'  => (int) $channel['id'],
                    'message_id' => (int) ($request['message_id'] ?? 0),
                )));
            }

            ws_polls_autoclose($channel['id']);
            ws_approvals_autoclose($channel['id']);

            // Nothing below changes the channel's row, or a settings text.
            ws_channel_hold($channel['id']);
            pg_config_text_ahead(array('ws_voice_url', 'ws_voice_key', 'ws_voice_model', 'ws_voice_error', 'ws_calls', 'ws_calls_turn_secret', 'ws_delete_trace_from', 'ws_link_preview_off', 'ws_model_tests',
                'ws_voice_speech_url', 'ws_voice_speech_key', 'ws_voice_speech_enabled', 'ws_voice_speech_model', 'ws_voice_speech_voice', 'ws_voice_speech_error'));

            $around = (int) ($request['message_id'] ?? 0);

            // A link to a file of a group lands on its head, the message drawn.
            if (($around > 0) && ws_file_group_ready()) {
                $around_row = db_item("SELECT id, file_group FROM ws_messages WHERE id = '" . $around . "' AND channel_id = '" . (int) $channel['id'] . "'");
                $around = is_array($around_row) ? ws_file_group_target_id($around_row) : $around;
            }

            // An earlier version of the conversation, asked for or holding
            // the message a link points at: read as it was, nothing marked
            // read (includes/workspace/eras.php).
            $era = ((int) ($request['era_id'] ?? 0) > 0) ? ws_channel_era($channel['id'], (int) $request['era_id']) : (($around > 0) ? ws_channel_era_of($channel['id'], $around) : null);

            if ($era) {
                $rows = ($around > 0) ? ws_messages_era_around($era, $around) : ws_messages_era_page($era, 0, 50);
                $detail = ws_channel_detail($viewer, $channel);
                $detail['can_post'] = false;

                return ws_action_ok(array(
                    'briefing' => null,
                    'channel'  => $detail,
                    'era'      => ws_era_present($era),
                    'messages' => ws_message_payloads($viewer, $rows),
                    'has_more' => !empty($rows) && ws_era_has_more($era, (int) $rows[0]['id']),
                    'has_newer' => !empty($rows) && ws_era_has_newer($era, (int) $rows[count($rows) - 1]['id']),
                    'last_id'  => empty($rows) ? 0 : (int) $rows[count($rows) - 1]['id'],
                    'now'      => time(),
                ));
            }

            // Around an old message only its part of the conversation is read;
            // the screen reads on from there (ws_messages_after).
            $window = ($around > 0) ? ws_messages_window($channel['id'], $around) : array('rows' => ws_messages_page($channel['id'], 0, 50), 'has_newer' => false);
            $rows = $window['rows'];
            $last_id = empty($rows) ? 0 : (int) $rows[count($rows) - 1]['id'];

            // The greeting reads the visit as it was before this one marked
            // anything read.
            $membership_before = ws_channel_membership($channel['id'], $viewer['id']);
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/briefing.php');

            $briefing = ws_channel_briefing($viewer, $channel, $membership_before);

            // A reader who is no member keeps no read mark, but the
            // notifications of the place are done once it is opened. A
            // screen holding the mark "Mark as unread" left (a jump to a
            // message of the same channel) reads nothing.
            if (empty($request['keep_unread'])) {
                if ($membership_before) {
                    ws_channel_mark_read($channel['id'], $viewer['id'], $last_id);
                } else {
                    ws_channel_notices_read($channel['id'], $viewer['id'], $last_id);
                }
            }

            // A mailbox's card or mails shown here are read (mail_reads.php).
            if (function_exists('ws_mail_read_rows')) {
                ws_mail_read_rows($viewer, $rows);
            }

            $flows_here = empty($request['as_thread']) ? ws_flows_here($viewer, $channel) : array();

            return ws_action_ok(array(
                'briefing'   => $briefing,
                // The reader's read mark before this visit moved it: the
                // channel's "New" line stands over what came after it.
                'read_mark'  => $membership_before ? (int) $membership_before['last_read_id'] : 0,
                // How many came after it, up to which message: the line's
                // count while only a part of them is loaded.
                'new_count'  => (int) ($briefing['new_count'] ?? 0),
                'newest_id'  => $window['has_newer'] ? (int) db_value("SELECT MAX(id) FROM ws_messages WHERE channel_id = '" . (int) $channel['id'] . "'") : $last_id,
                'channel'    => ws_channel_detail($viewer, $channel),
                // The message a discussion is about, which the channel beside
                // it may not have loaded.
                'about'      => ws_channel_is_thread($channel) ? ws_thread_about($viewer, $channel) : null,
                // Polls, agent questions, the check-in and approval requests
                // still open, over the conversation (open_items.php).
                'open_items' => ws_channel_open_items($viewer, $channel),
                // The agent questions waiting for the reader here and in the
                // channel's discussions (agent_question_stack.php).
                'question_stack' => ws_question_stack($viewer, $channel),
                // Add › Start a flow is offered only where it lists a flow;
                // the same flows, read once here, are the "/" list's and
                // /flow's (ws_flows_here()).
                'flows_here' => !empty($flows_here),
                'flows'      => $flows_here,
                // For whoever may edit agents: the push doors agents ask for
                // here (agent_door_ask.php).
                'door_asks'  => ws_agent_door_asks_here($viewer, $channel),
                'messages'   => ws_message_payloads($viewer, $rows),
                'has_more'   => !empty($rows) && ws_messages_has_older($channel['id'], (int) $rows[0]['id']),
                // Messages are left between the last one read and the newest.
                'has_newer'  => $window['has_newer'],
                'era'        => null,
                'last_id'    => $last_id,
                'now'        => time(),
            ));

        // Pinegrap AI's few sentences on what the reader missed, asked from
        // the channel's greeting. Opening the channel marked everything
        // read, so the greeting hands back the message the visit began
        // after (briefing.php).
        case 'ws_brief_recap':
            $channel = ws_action_channel($viewer, $request);

            if (is_string($channel)) {
                return ws_action_error($channel);
            }

            if (function_exists('set_time_limit')) {
                pg_time_limit(WS_AI_CALL_TIMEOUT + 30);
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/briefing.php');

            $recap = ws_recap_ai($viewer, $channel, max(0, (int) ($request['since_id'] ?? 0)));

            if (!$recap['ok']) {
                return ws_action_error($recap['error']);
            }

            return ws_action_ok(array('text' => $recap['text']));

        case 'ws_sync':
            $out = array('messages' => array(), 'tasks' => array(), 'now' => time());
            $channel_id = (int) ($request['channel_id'] ?? 0);

            // The screen is in front of this person (see ws_notify()), and
            // banners whose wait is over go out.
            ws_sync_seen($viewer['id']);

            if ($channel_id > 0) {
                $channel = ws_channel($channel_id);

                if ($channel && ws_can_read_channel($viewer, $channel)) {
                    // An earlier version open on the screen takes nothing
                    // new, nor does a part of the conversation that does not
                    // reach its newest message (window). Messages the reader already has that changed since
                    // the last look come as well: an edit, a reaction, a tick,
                    // a vote, and one they deleted for themselves elsewhere.
                    $news = ws_channel_news($channel_id, (int) ($request['since_id'] ?? 0), (int) ($request['since_ts'] ?? 0), array(
                        'new'     => ((int) ($request['era_id'] ?? 0) <= 0) && empty($request['window']),
                        'user_id' => (int) $viewer['id'],
                    ));
                    $rows = $news['new'];

                    // The pinned message, as somebody may have changed it.
                    $out['pin'] = ws_channel_pin_present($viewer, $channel, ws_channel_membership($channel_id, $viewer['id']));

                    // A discussion whose follow started or ended since the
                    // panel drew it: its head and its agents, read again.
                    if (isset($request['follow']) && ws_channel_is_thread($channel) && ws_thread_follow_ready()
                        && ws_thread_follow_sync_changed((string) $request['follow'], ws_thread_follow_agent($channel_id))) {
                        $thread = ws_thread($channel_id);

                        if ($thread) {
                            $out['thread'] = ws_thread_present($viewer, $thread, $channel);
                            $out['agents'] = ws_channel_member_agents($channel, time());
                        }
                    }

                    // The marks on the tabs, every so often (the screen asks).
                    if (!empty($request['counts'])) {
                        $out['tab_counts'] = ws_channel_tab_counts($channel);
                    }

                    // The board open on the screen, or the Tasks tab of a
                    // room without one: a mark that moves when a card of it
                    // would (channel_board.php).
                    if (!empty($request['board']) && !ws_channel_is_thread($channel)) {
                        $out['board_stamp'] = ws_channel_board_stamp($channel);
                    }

                    // The reader's own messages waiting to be posted here.
                    if (ws_can_schedule_messages($viewer)) {
                        $out['scheduled_mine'] = (int) db_value("SELECT COUNT(*) FROM ws_scheduled_actions
                            WHERE channel_id = '" . (int) $channel_id . "' AND kind = 'message' AND created_by = '" . (int) $viewer['id'] . "' AND status IN ('active', 'failed')");
                    }

                    // A guest's link and whether they are here (guests.php).
                    if (((string) $channel['kind'] === 'guest') && function_exists('ws_guest_channel_state')) {
                        $out['guest'] = ws_guest_channel_state($viewer, $channel);
                    } elseif (function_exists('ws_channel_shares_state')) {
                        $out['shares'] = ws_channel_shares_state($viewer, $channel);
                    }
                    // The channel's live call and the reader's signals in it;
                    // nothing is asked while no call is live (calls.php).
                    $call_part = ws_call_live_part(ws_call_party_person($viewer, $channel), $channel_id, (int) ($request['call_after'] ?? 0));

                    if ($call_part !== null) {
                        $out['call'] = $call_part;
                    }

                    // Who else is writing here, after the reader's own mark
                    // as their browser sent it; one file check while nobody
                    // writes (typing.php).
                    $typing = ws_typing_sync($viewer, $channel, isset($request['typing']) ? (int) $request['typing'] : null);

                    if ($typing !== null) {
                        $out['typing'] = $typing;
                    }

                    // Applications' answers to the reader's own / commands
                    // here, after the last one the window has (app_answers.php).
                    if (isset($request['answer_after']) && function_exists('ws_app_answers_for')) {
                        $out['answers'] = ws_app_answers_for($viewer, $channel_id, (int) $request['answer_after']);
                    }

                    $out['messages'] = ws_message_payloads($viewer, $rows);
                    // More came than one look reads (a screen asleep for
                    // days): the screen reads on from the last one.
                    $out['has_newer'] = (count($rows) >= WS_MESSAGES_SINCE_MAX) && (ws_messages_newer_count($channel_id, (int) $rows[count($rows) - 1]['id']) > 0);
                    $out['changed'] = ws_message_payloads($viewer, $news['changed'], array('hidden_as_deleted' => true));

                    // The open items line follows what redraws their cards: a
                    // new or changed message, and the look every so often.
                    if (!empty($rows) || !empty($news['changed']) || !empty($request['counts'])) {
                        $out['open_items'] = ws_channel_open_items($viewer, $channel);
                        // Whether a link of the channel was made, taken back
                        // or ended since: each made or taken back one writes
                        // a line here or changes a message.
                        $out['share_links_stamp'] = ws_share_links_stamp($channel);
                    }

                    // The stack of agent questions, given the mark of the one
                    // the screen holds: only when it moved. Asked on every
                    // look, as a discussion's question changes no message here.
                    if (isset($request['question_stack']) && ((int) ($request['era_id'] ?? 0) <= 0)) {
                        $stack = ws_question_stack($viewer, $channel, (string) $request['question_stack']);

                        if ($stack !== null) {
                            $out['question_stack'] = $stack;
                        }
                    }

                    // The cards of the agents' push doors, by the same mark.
                    if (isset($request['door_asks']) && ((int) ($request['era_id'] ?? 0) <= 0)) {
                        $asks = ws_agent_door_asks_here($viewer, $channel, (string) $request['door_asks']);

                        if ($asks !== null) {
                            $out['door_asks'] = $asks;
                        }
                    }

                    if (!empty($rows) && !empty($request['read'])) {
                        if (ws_channel_membership($channel_id, $viewer['id'])) {
                            ws_channel_mark_read($channel_id, $viewer['id'], (int) $rows[count($rows) - 1]['id']);
                        } else {
                            ws_channel_notices_read($channel_id, $viewer['id'], (int) $rows[count($rows) - 1]['id']);
                        }
                    }

                    if (!empty($rows) && !empty($request['read']) && function_exists('ws_mail_read_rows')) {
                        ws_mail_read_rows($viewer, $rows);
                    }

                    // Task cards in this channel that changed since the last
                    // look, drawn again with their new state; also the cards
                    // the screen names, once, after a change of the task
                    // fields made on it, which changes no task.
                    $since = (int) ($request['since_ts'] ?? 0);
                    $cards = array_slice(array_filter(array_map('intval', is_array($request['cards'] ?? null) ? $request['cards'] : array())), -WS_SYNC_CARDS_MAX);

                    if ($since > 0) {
                        $changed = (array) db_items("SELECT t.* FROM ws_tasks t
                            INNER JOIN ws_messages m ON m.task_id = t.id AND m.channel_id = '" . $channel_id . "' AND m.kind = 'task'
                            WHERE " . (empty($cards) ? "t.updated_at >= '" . $since . "'" : "(t.updated_at >= '" . $since . "' OR t.id IN (" . implode(',', $cards) . "))") . " AND " . ws_task_live_sql('t') . "
                            LIMIT " . (50 + count($cards)));

                        $drawn = ws_task_cards($viewer, $changed);

                        foreach ($changed as $task) {
                            $out['tasks'][] = array('id' => (int) $task['id'], 'html' => $drawn[(int) $task['id']]['html']);
                        }
                    }
                } else {
                    $out['gone'] = true;
                }
            }

            // The discussion panel beside a channel leaves the sidebar to the
            // channel screen's own look.
            if (empty($request['panel'])) {
                // With the Workspace off the list holds talks only: no
                // channel, discussion, group or count of the Workspace.
                $places = ws_enabled() ? ws_notice_apply($viewer, ws_channels_for($viewer, false, WS_SIDE_UNREAD_CAP), ws_threads_for($viewer))
                    : array('channels' => array(), 'threads' => array(), 'tool_notices' => array(), 'sum' => 0);
                $out['channels'] = $places['channels'];
                $out['groups'] = ws_enabled() ? ws_groups_for($viewer) : array();
                $out['threads'] = $places['threads'];
                $out['notices'] = $places['sum'];
                $out['tool_notices'] = $places['tool_notices'];
                // The list's "Direct messages" (direct.php).
                $out['directs'] = ws_direct_on() ? ws_direct_side(ws_directs_for($viewer)) : null;

                // The count on My Tasks, with the counts the screen asks for
                // after something changed there (a task made, finished or
                // moved) and every half minute.
                if (!empty($request['due']) && ws_enabled()) {
                    $out['tasks_due'] = ws_tasks_due_counts((int) $viewer['id'], ws_task_reader_today())['due'];
                }

                // The person's new inbox lines, for the sound when one is
                // for them (asked only while their switch is on).
                if (!empty($request['sound'])) {
                    $out['sound'] = ws_sound_lines($viewer['id'], (int) ($request['sound_after'] ?? -1));
                }

                // A call that rings the person in any channel of theirs; no
                // query while no call is live on the site (calls.php).
                $rings = ws_call_rings_for($viewer);

                if ($rings) {
                    $out['rings'] = $rings;
                }
            }

            // A scheduled action is due: the screen starts a run (ws_tick)
            // rather than this answer waiting for an e-mail to go out.
            $out['scheduled_due'] = ws_enabled() && (function_exists('ws_scheduled_due') && ws_scheduled_due())
                || (function_exists('ws_task_reminders_due') && ws_task_reminders_due())
                || (function_exists('ws_task_overdue_due') && ws_task_overdue_due());

            return ws_action_ok($out);

        case 'ws_messages_before':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $era = ((int) ($request['era_id'] ?? 0) > 0) ? ws_channel_era($channel['id'], (int) $request['era_id']) : null;

            if ($era) {
                $rows = ws_messages_era_page($era, (int) ($request['before_id'] ?? 0), 50);

                return ws_action_ok(array(
                    'messages' => ws_message_payloads($viewer, $rows),
                    'has_more' => !empty($rows) && ws_era_has_more($era, (int) $rows[0]['id']),
                ));
            }

            $rows = ws_messages_page($channel['id'], (int) ($request['before_id'] ?? 0), 50);
            ws_channel_hold($channel['id']);

            return ws_action_ok(array(
                'messages' => ws_message_payloads($viewer, $rows),
                'has_more' => !empty($rows) && ws_messages_has_older($channel['id'], (int) $rows[0]['id']),
            ));

        // The messages after the last one a screen holds, for a screen opened
        // on an old message; after_id 0 gives the newest page. What is read
        // is marked read as a look marks it (read).
        case 'ws_messages_after':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $after = max(0, (int) ($request['after_id'] ?? 0));
            $era = ((int) ($request['era_id'] ?? 0) > 0) ? ws_channel_era($channel['id'], (int) $request['era_id']) : null;

            if ($era) {
                $rows = ($after > 0) ? ws_messages_era_after($era, $after, 50) : ws_messages_era_page($era, 0, 50);
            } else {
                $rows = ($after > 0) ? ws_messages_since($channel['id'], $after, 50) : ws_messages_page($channel['id'], 0, 50);
            }

            $last_id = empty($rows) ? $after : (int) $rows[count($rows) - 1]['id'];

            if (!$era && !empty($rows) && !empty($request['read'])) {
                if (ws_channel_membership($channel['id'], $viewer['id'])) {
                    ws_channel_mark_read($channel['id'], $viewer['id'], $last_id);
                } else {
                    ws_channel_notices_read($channel['id'], $viewer['id'], $last_id);
                }

                if (function_exists('ws_mail_read_rows')) {
                    ws_mail_read_rows($viewer, $rows);
                }
            }

            $first_id = empty($rows) ? 0 : (int) $rows[0]['id'];

            return ws_action_ok(array(
                'messages'  => ws_message_payloads($viewer, $rows),
                'last_id'   => $last_id,
                'has_newer' => $era ? ws_era_has_newer($era, $last_id) : (ws_messages_newer_count($channel['id'], $last_id) > 0),
                // Only the newest page starts the list anew.
                'has_more'  => ($first_id > 0) && ($after === 0) && ($era ? ws_era_has_more($era, $first_id)
                    : ((int) db_value("SELECT id FROM ws_messages WHERE channel_id = '" . (int) $channel['id'] . "' AND id < '" . $first_id . "' AND id > '" . ws_channel_floor($channel['id']) . "' LIMIT 1") > 0)),
            ));

        case 'ws_send':
            $channel = ws_action_channel($viewer, $request, 'post');

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $body = (string) ($request['body'] ?? '');

            // job_for: a job given to one assistant from the dashboard's card.
            // Refused before it is written where that one cannot take it
            // (job_send.php).
            if (isset($request['job_for'])) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/job_send.php');
                $refused = ws_job_refusal($viewer, $channel, $request['job_for']);

                if ($refused !== '') {
                    return ws_action_error($refused);
                }

                $body = ws_job_body($request['job_for'], $body);
            }

            // as_text: the body is posted as written, never run as a / command
            // nor rewritten for /claude or /ai (a record shared from its drawer).
            $as_text = !empty($request['as_text']);

            if (!$as_text) {
                // "/claude ..." asks Claude, like writing @Claude.
                if (function_exists('ws_claude_command_body')) {
                    $body = ws_claude_command_body($body);
                }

                // "/ai ..." asks Pinegrap AI, like writing @ai.
                if (function_exists('ws_ai_command_body')) {
                    $body = ws_ai_command_body($body);
                }

                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

                $command = ws_command_run($viewer, $channel, $body, array(
                    'confirm'   => !empty($request['confirm']),
                    'force'     => !empty($request['force']),
                    'assignees' => isset($request['assignees']) ? (array) $request['assignees'] : null,
                    'from'      => (isset($request['from']) && is_scalar($request['from'])) ? $request['from'] : null,
                    'decision'  => !empty($request['decision']),
                    'on_sale'   => !empty($request['on_sale']),
                    'table_id'  => (int) ($request['table_id'] ?? 0),
                    'cells'     => (array) ($request['cells'] ?? array()),
                    'parent_id' => (int) ($request['parent_id'] ?? 0),
                    // /recap: the last message read before this visit, as
                    // the catch-up line hands it.
                    'since_id'  => max(0, (int) ($request['since_id'] ?? 0)),
                ));

                if ($command !== null) {
                    if ($command['type'] === 'error') {
                        return ws_action_error($command['error']);
                    }

                    return ws_action_ok(array('command' => $command));
                }

                // "//word ..." is the text "/word ..." posted as a message.
                $body = ws_command_unescape($body);
            }

            $result = ws_message_send($viewer, $channel, $body, array(
                'parent_id' => (int) ($request['parent_id'] ?? 0),
                // An answer to several: the others after the parent.
                'quote_ids' => is_array($request['quote_ids'] ?? null) ? $request['quote_ids'] : array(),
                // A talk's line: where it was asked, as the server knows the
                // screen that says it (assistant_talk_ask.php).
                'asked_place' => ws_channel_is_assistant_talk($channel) ? ws_talk_place_for($viewer, $request) : '',
            ));

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            // Sending ends the writer's typing line at once (typing.php).
            ws_typing_mark((int) $channel['id'], (int) $viewer['id'], '', false);

            // Requests to Claude, an MCP agent or Pinegrap AI are queued here
            // and carried on by the screen's next call (ws_claude_kick,
            // ws_mcp_agent_kick, ws_ai_kick), so the message is on the screen
            // without waiting for an answer.
            // A person's first naming of an assistant in a channel waits for
            // their choice whether it may remember their talk there: the
            // request is held, and a card only they see asks
            // (assistant_talk_channel.php).
            $held = function_exists('ws_talk_channel_hold') ? ws_talk_channel_hold($viewer, $channel, $result['message_id'], $body) : array();
            $asked = ws_message_ask_assistants($viewer, $channel, $result['message_id'], $body, array(), $held);

            // A flow its words mention by name in this channel (flow_mention.php).
            if (function_exists('ws_flow_mention_after_send')) {
                ws_flow_mention_after_send($viewer, $channel, $result['message_id'], $body);
            }

            // Applications it mentions that were not told, and assistants
            // not asked while "May use assistants" is off: a line for the
            // writer alone (ws_message_writer_notice()).
            return ws_action_ok(array('message_id' => $result['message_id'], 'claude' => $asked['claude'], 'ai' => $asked['ai'] || !empty($asked['models']), 'agent' => $asked['agent'], 'notice' => ws_message_writer_notice($result['apps_unread'] ?? array(), $asked, $result['apps_untold'] ?? array()),
                'memory_ask' => $held ? ws_talk_memory_cards($held, $channel, $result['message_id']) : array()));

        case 'ws_edit':
            $message = ws_message((int) ($request['message_id'] ?? 0));

            if (!$message) {
                return ws_action_error(lang('That message could not be found.'));
            }

            $result = ws_message_edit($viewer, $message, (string) ($request['body'] ?? ''));

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            $edited = ws_message($message['id']);

            // A tag the edit adds asks as it would in a new message; the
            // tags it kept asked already.
            $asked = ws_message_ask_added($viewer, ws_channel($message['channel_id']), $message['id'], (string) $message['body'], (string) $edited['body']);

            if (!empty($asked['claude']) && function_exists('ws_claude_dispatch')) {
                ws_claude_dispatch();
            }

            $payload = ws_message_payloads($viewer, array($edited));

            return ws_action_ok(array('message' => $payload[0], 'ai' => !empty($asked['ai']) || !empty($asked['models']), 'agent' => !empty($asked['agent']), 'notice' => ws_message_writer_notice($result['apps_unread'] ?? array(), $asked, $result['apps_untold'] ?? array())));

        // The writer's edit box of a message that asked an agent is open,
        // or they typed (beat), or they closed it unsaved (release): the
        // agents wait meanwhile (edit_hold.php).
        case 'ws_edit_hold':
            $message = ws_message((int) ($request['message_id'] ?? 0));

            // Only the writer, while they may still read the channel.
            $channel = $message ? ws_channel((int) $message['channel_id']) : null;

            if (!$channel || !ws_can_read_channel($viewer, $channel) || !function_exists('ws_edit_hold_beat')
                || ((string) $message['sender_kind'] !== 'user') || ((int) $message['sender_id'] !== (int) $viewer['id'])) {
                return ws_action_ok(array('held' => 0));
            }

            if (!empty($request['release'])) {
                ws_edit_hold_release((int) $message['id'], false);

                return ws_action_ok(array('held' => 0));
            }

            return ws_action_ok(array('held' => ws_edit_hold_beat($viewer, $message)));

        // Undo of an agent's edit on a person's canvas (canvas.php): the
        // version before comes back as the newest one.
        case 'ws_canvas_undo':
            $message = ws_message((int) ($request['message_id'] ?? 0));

            if (!$message) {
                return ws_action_error(lang('That message could not be found.'));
            }

            $result = ws_canvas_undo($viewer, $message, (int) ($request['version'] ?? 0));

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            $payload = ws_message_payloads($viewer, array(ws_message($message['id'])));

            return ws_action_ok(array('message' => $payload[0]));

        // A live page's source, one version of it (page_card.php).
        case 'ws_page_source':
            $message = ws_message((int) ($request['message_id'] ?? 0));

            if (!$message || ((int) $message['deleted_at'] > 0) || !ws_can_read_channel($viewer, ws_channel($message['channel_id']))) {
                return ws_action_error(lang('That message could not be found.'));
            }

            // The page part: the message's own page, or one added beside
            // its drawing (canvas_parts.php).
            $result = ws_page_source(ws_canvas_part_message($message, 'page') ?: $message, (int) ($request['version'] ?? 0));

            return $result['ok'] ? ws_action_ok(array('html' => $result['html'], 'version' => $result['version'], 'versions' => $result['versions']))
                : ws_action_error($result['error']);

        // One call of a live page through its bridge (page_bridge.php): the
        // card names the canvas, the page never does. A refused call is an
        // answer for the page, not an error of the panel.
        // The first-write question (canvas_consents.php) goes to the card
        // as ask, never to the page.
        case 'ws_page_call':
            $answer = ws_page_bridge_answer($viewer, ws_message((int) ($request['message_id'] ?? 0)),
                $request['call'] ?? null, $request['args'] ?? null);
            $ask = $answer['ask'] ?? null;
            unset($answer['ask']);

            return ws_action_ok(array('answer' => $answer, 'ask' => $ask));

        // The reader's answer to a page's first write, for the page version
        // the question named.
        case 'ws_page_consent':
            $result = ws_canvas_consent_answer($viewer, ws_message((int) ($request['message_id'] ?? 0)),
                (string) ($request['answer'] ?? ''), (int) ($request['version'] ?? 0));

            return $result['ok'] ? ws_action_ok(array()) : ws_action_error($result['text']);

        // The tables a person may bind to a live page's canvas, and binding
        // or taking one off (canvas_tables.php); the card is sent back.
        case 'ws_page_tables':
            $message = ws_message((int) ($request['message_id'] ?? 0));

            if (!ws_canvas_tables_ready() || !ws_canvas_page_reach($viewer, $message)) {
                return ws_action_error(lang('That message could not be found.'));
            }

            return ws_action_ok(array('tables' => ws_canvas_tables_choices($viewer, $message)));

        case 'ws_page_bind':
        case 'ws_page_unbind':
            $message = ws_message((int) ($request['message_id'] ?? 0));
            $result = ($action === 'ws_page_bind')
                ? ws_canvas_table_bind($viewer, $message, (int) ($request['table_id'] ?? 0), (string) ($request['access'] ?? ''))
                : ws_canvas_table_unbind($viewer, $message, (int) ($request['table_id'] ?? 0));

            if (!$result['ok']) {
                return ws_action_error($result['text']);
            }

            $payload = ws_message_payloads($viewer, array(ws_message($message['id'])));

            return ws_action_ok(array('message' => $payload[0]));

        // Undo of an agent's edit on a live page (page_card.php).
        case 'ws_page_undo':
            $message = ws_message((int) ($request['message_id'] ?? 0));

            if (!$message) {
                return ws_action_error(lang('That message could not be found.'));
            }

            $result = ws_page_undo($viewer, ws_canvas_part_message($message, 'page') ?: $message, (int) ($request['version'] ?? 0));

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            $payload = ws_message_payloads($viewer, array(ws_message($message['id'])));

            return ws_action_ok(array('message' => $payload[0]));

        // Undo of an application's binding, from its line in the channel
        // (canvas_binding_lines.php); the line is sent back.
        case 'ws_canvas_binding_undo':
            $result = ws_canvas_binding_undo($viewer, (int) ($request['message_id'] ?? 0));

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            $payload = ws_message_payloads($viewer, array(ws_message((int) $request['message_id'])));

            return ws_action_ok(array('message' => $payload[0]));

        // The versions of a canvas of any kind, for the drawer its message's
        // menu opens (canvas_card.php).
        case 'ws_canvas_versions':
            $message = ws_message((int) ($request['message_id'] ?? 0));

            if (!$message || ((int) $message['deleted_at'] > 0) || !ws_can_read_channel($viewer, ws_channel($message['channel_id']))) {
                return ws_action_error(lang('That message could not be found.'));
            }

            $result = ws_canvas_versions_open($viewer, $message);

            return $result ? ws_action_ok($result) : ws_action_error(lang('That version could not be read.'));

        // A chosen version of a canvas's part put back (canvas_card.php).
        case 'ws_canvas_restore':
            $message = ws_message((int) ($request['message_id'] ?? 0));

            if (!$message || !ws_can_read_channel($viewer, ws_channel($message['channel_id']))) {
                return ws_action_error(lang('That message could not be found.'));
            }

            // Only what the drawer offers this person: a drawing in another
            // person's message is its writer's to put back, as Undo is.
            $payload = ws_message_payloads($viewer, array($message));

            if (empty($payload[0]['file']['canvas_versions']['can_restore'])) {
                return ws_action_error(lang('You can only change your own messages.'));
            }

            $result = ws_canvas_part_restore($viewer, $message, (string) ($request['part'] ?? ''), (int) ($request['version'] ?? 0));

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            $payload = ws_message_payloads($viewer, array(ws_message($message['id'])));

            return ws_action_ok(array('message' => $payload[0]));

        // "Remove preview": the writer takes a message's link card away for
        // everyone (link_preview.php); the message is sent back.
        case 'ws_link_preview_remove':
            $message = ws_message((int) ($request['message_id'] ?? 0));

            if (!$message || !ws_can_read_channel($viewer, ws_channel($message['channel_id']))) {
                return ws_action_error(lang('That message could not be found.'));
            }

            $result = ws_link_preview_remove($viewer, $message);

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            $payload = ws_message_payloads($viewer, array(ws_message($message['id'])));

            return ws_action_ok(array('message' => $payload[0]));

        // Share by link: the item of a message of an agent channel gets an
        // address with an end (share_links.php). The address is answered
        // this once; the message comes back with its mark.
        case 'ws_share_link_make':
            $message = ws_message((int) ($request['message_id'] ?? 0));

            if (!$message || !ws_can_read_channel($viewer, ws_channel($message['channel_id']))) {
                return ws_action_error(lang('That message could not be found.'));
            }

            // The message's file, the note whose card it is, or a table or a
            // checklist of its text by its number.
            $kind = in_array(($request['kind'] ?? ''), array('note', 'table', 'list'), true) ? (string) $request['kind'] : 'file';
            $item_id = ($kind === 'file') ? (int) $message['file_id'] : (int) ($request['item_id'] ?? 0);
            $maker = ws_share_link_maker((int) $viewer['id']);
            $checked = ws_share_link_make_check($viewer, $message, $kind, $item_id, (string) ($request['days'] ?? ''), $maker);

            if (!$checked['ok']) {
                return ws_action_error($checked['error']);
            }

            // Only a checklist's link takes the switch "Show people's names".
            $made = ws_share_link_make($message, $checked, $kind, $item_id, $maker, null, ws_share_link_board_flag($request['show_people'] ?? 0));

            if (!$made['ok']) {
                return ws_action_error($made['error']);
            }

            $payload = ws_message_payloads($viewer, array(ws_message($message['id'])));

            return ws_action_ok(array('message' => $payload[0], 'url' => $made['url'], 'until' => pg_short_time_text((int) $checked['expires_at'])));

        // Stop sharing: the address stops working at once.
        case 'ws_share_link_revoke':
            $link = function_exists('ws_share_link') ? ws_share_link((int) ($request['link_id'] ?? 0)) : null;
            $channel = $link ? ws_channel((int) $link['channel_id']) : null;
            $maker = ws_share_link_maker((int) $viewer['id']);

            if (!$link || !is_array($channel) || !ws_can_read_channel($viewer, $channel)) {
                return ws_action_error(lang('That link could not be found.'));
            }

            if (!ws_share_link_can_revoke($viewer, $link, $channel, $maker)) {
                return ws_action_error(lang('Only who made the link or manages the channel can take it back.'));
            }

            ws_share_link_revoke($link, null, $maker);

            $message = ws_message((int) $link['message_id']);
            $payload = $message ? ws_message_payloads($viewer, array($message)) : array();

            return ws_action_ok(array('message' => $payload ? $payload[0] : null));

        // Stop all: every link of the channel at once, by who manages it
        // (ws_share_links_stop_all() asks). A person's act, with no route.
        case 'ws_share_links_stop_all':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $answer = ws_share_links_stop_all($viewer, $channel);

            return $answer['ok'] ? ws_action_ok(array('stopped' => $answer['stopped'])) : ws_action_error($answer['error']);

        // Share the board: a read-only link of the channel's board
        // (share_links_board.php). The address is answered this once; the
        // board's menu comes back with the open link.
        case 'ws_share_link_board_make':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $maker = ws_share_link_maker((int) $viewer['id']);
            $checked = ws_share_link_board_make_check($viewer, $channel, (string) ($request['days'] ?? ''), $maker);

            if (!$checked['ok']) {
                return ws_action_error($checked['error']);
            }

            $made = ws_share_link_board_make($checked, ws_share_link_board_flag($request['show_people'] ?? 0), $maker);

            if (!$made['ok']) {
                return ws_action_error($made['error']);
            }

            return ws_action_ok(array('url' => $made['url'], 'until' => pg_short_time_text((int) $checked['expires_at']),
                'share' => ws_share_link_board_menu($viewer, $channel)));

        // What a delete for everyone would say before it is asked: the
        // tasks that keep the message's file, and whether the line "This
        // message was deleted." stays (ws_message_delete_check()).
        case 'ws_delete_check':
            $message = ws_message((int) ($request['message_id'] ?? 0));

            if (!$message) {
                return ws_action_error(lang('That message could not be found.'));
            }

            $checked = ws_message_delete_check($viewer, $message);

            return $checked['ok'] ? ws_action_ok(array('kept' => $checked['kept'], 'trace' => $checked['trace'])) : ws_action_error($checked['error']);

        case 'ws_delete':
            $message = ws_message((int) ($request['message_id'] ?? 0));

            if (!$message) {
                return ws_action_error(lang('That message could not be found.'));
            }

            // For the person alone, or for everyone; file takes one file out
            // of a group of files, its head keeping its words
            // (ws_file_groups.php). trace: a message deleted for everyone
            // after somebody else wrote stays as "This message was deleted."
            $trace = false;

            if ((string) ($request['scope'] ?? '') === 'me') {
                $result = ws_message_hide($viewer, $message);
            } elseif (!empty($request['file'])) {
                $result = ws_file_group_take_out($viewer, $message);
            } else {
                $result = ws_message_delete($viewer, $message);
                $trace = $result['ok'] && !empty(ws_message_delete_traces_map(array(ws_message($message['id'])))[(int) $message['id']]);
            }

            return $result['ok'] ? ws_action_ok(array('trace' => $trace)) : ws_action_error($result['error']);

        // Who has read as far as a message.
        case 'ws_message_seen':
            $message = ws_message((int) ($request['message_id'] ?? 0));

            if (!$message) {
                return ws_action_error(lang('That message could not be found.'));
            }

            $result = ws_message_seen_by($viewer, $message);

            return $result['ok'] ? ws_action_ok(array('seen' => $result['seen'], 'unseen' => $result['unseen'],
                'agents_seen' => $result['agents_seen'], 'agents_waiting' => $result['agents_waiting'], 'agents_quiet' => $result['agents_quiet'])) : ws_action_error($result['error']);

        case 'ws_mark':
            $message = ws_message((int) ($request['message_id'] ?? 0));

            if (!$message) {
                return ws_action_error(lang('That message could not be found.'));
            }

            $result = ws_message_mark($viewer, $message, (string) ($request['kind'] ?? ''));

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            $payload = ws_message_payloads($viewer, array(ws_message($message['id'])));

            return ws_action_ok(array('message' => $payload[0]));

        case 'ws_react':
            $message = ws_message((int) ($request['message_id'] ?? 0));

            if (!$message || !ws_can_read_channel($viewer, ws_channel($message['channel_id']))) {
                return ws_action_error(lang('That message could not be found.'));
            }

            // "on" leaves the emoji whatever was there (the picker); without
            // it a click on an emoji left before takes it back.
            $on = isset($request['on']) ? !empty($request['on']) : null;
            $result = ws_reaction_set($viewer, $message, (string) ($request['emoji'] ?? ''), 0, $on);

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            $payload = ws_message_payloads($viewer, array(ws_message($message['id'])));

            return ws_action_ok(array('message' => $payload[0]));

        // A reader's highlight on a message (highlights.php): made, its
        // scope changed, its note written, removed. Nobody is told; the
        // message comes back drawn with it.
        case 'ws_highlight_set':
            $message = ws_message((int) ($request['message_id'] ?? 0));

            if (!$message || !ws_can_read_channel($viewer, ws_channel($message['channel_id']))) {
                return ws_action_error(lang('That message could not be found.'));
            }

            $result = ws_highlight_set($viewer, $message, (string) ($request['quote'] ?? ''), (int) ($request['occurrence'] ?? 0),
                (string) ($request['scope'] ?? ''), isset($request['note']) ? (string) $request['note'] : null);

            if (!$result['ok']) {
                return ws_action_error($result['error'], $result['field']);
            }

            $payload = ws_message_payloads($viewer, array(ws_message($message['id'])));

            return ws_action_ok(array('id' => $result['id'], 'message' => $payload[0]));

        case 'ws_highlight_note':
        case 'ws_highlight_remove':
            $result = ($action === 'ws_highlight_note')
                ? ws_highlight_note($viewer, (int) ($request['id'] ?? 0), (string) ($request['note'] ?? ''))
                : ws_highlight_remove($viewer, (int) ($request['id'] ?? 0));

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            $payload = ws_message_payloads($viewer, array(ws_message($result['message_id'])));

            return ws_action_ok(array('message' => $payload[0] ?? null));

        // My highlights: the person's own, a page at a time, and removing
        // many at once (the ids ticked, or every one of a filter).
        case 'ws_highlights_mine':
            return ws_action_ok(ws_highlights_mine($viewer, (string) ($request['filter'] ?? ''), (int) ($request['after'] ?? 0)));

        case 'ws_highlights_remove':
            $ids = is_array($request['ids'] ?? null) ? $request['ids'] : explode(',', (string) ($request['ids'] ?? ''));
            $result = ws_highlights_remove_many($viewer, $ids, isset($request['every']) ? (string) $request['every'] : null);

            return $result['ok'] ? ws_action_ok(array('removed' => $result['removed'], 'kept' => $result['kept'])) : ws_action_error($result['error']);

        case 'ws_check':
            $message = ws_message((int) ($request['message_id'] ?? 0));

            if (!$message || !ws_can_read_channel($viewer, ws_channel($message['channel_id']))) {
                return ws_action_error(lang('That message could not be found.'));
            }

            $result = ws_check_set($viewer, $message, ws_checklist_item_now((string) $message['body'], (int) ($request['item'] ?? -1), (string) ($request['mark'] ?? '')), !empty($request['checked']));

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            $payload = ws_message_payloads($viewer, array(ws_message($message['id'])));

            return ws_action_ok(array('message' => $payload[0]));

        // One checklist item made into a task (task_work.php).
        case 'ws_check_task':
            $message = ws_message((int) ($request['message_id'] ?? 0));

            if (!$message || !ws_can_read_channel($viewer, ws_channel($message['channel_id']))) {
                return ws_action_error(lang('That message could not be found.'));
            }

            $result = ws_checklist_item_task($viewer, $message, ws_checklist_item_now((string) $message['body'], (int) ($request['item'] ?? -1), (string) ($request['mark'] ?? '')));

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            $payload = ws_message_payloads($viewer, array(ws_message($message['id'])));

            return ws_action_ok(array('message' => $payload[0], 'task_id' => $result['task_id']));

        case 'ws_poll_create':
            $channel = ws_action_channel($viewer, $request, 'post');

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            // The closing moment comes as a day and a time, as the form asks.
            $closes_at = 0;
            $closes_day = ws_date_or_null((string) ($request['closes_date'] ?? ''));

            if ($closes_day === false) {
                return ws_action_error(lang('Write the date as day.month.year.'), 'closes_date');
            }

            if ($closes_day !== null) {
                $closes_time = preg_match('/^[0-9]{1,2}:[0-9]{2}$/', (string) ($request['closes_time'] ?? '')) ? $request['closes_time'] : '18:00';
                $closes_at = (int) strtotime($closes_day . ' ' . $closes_time . ':00');
            }

            // The question's own picture, sent with it (poll_picture.php).
            $form_picture = ws_poll_picture_from_form($request);

            if ($form_picture['error'] !== '') {
                return ws_action_error($form_picture['error'], $form_picture['field']);
            }

            $result = ws_poll_create($viewer, $channel, array(
                'question'  => ws_tokens_normalise((string) ($request['question'] ?? '')),
                'options'   => (array) ($request['options'] ?? array()),
                'multiple'  => !empty($request['multiple']),
                'anonymous' => !empty($request['anonymous']),
                'closes_at' => $closes_at,
                'picture'   => $form_picture['picture'],
            ));

            return $result['ok']
                ? ws_action_ok(array('message_id' => $result['message_id'], 'poll_id' => $result['poll_id']))
                : ws_action_error($result['error'], $result['field']);

        case 'ws_poll_edit':
            $poll = ws_poll((int) ($request['poll_id'] ?? 0));

            if (!$poll || !ws_can_read_channel($viewer, ws_channel($poll['channel_id']))) {
                return ws_action_error(lang('That poll could not be found.'));
            }

            // The closing moment comes as a day and a time, as the form asks;
            // no day leaves it open until somebody closes it.
            $closes_at = 0;
            $closes_day = ws_date_or_null((string) ($request['closes_date'] ?? ''));

            if ($closes_day === false) {
                return ws_action_error(lang('Write the date as day.month.year.'), 'closes_date');
            }

            if ($closes_day !== null) {
                $closes_time = preg_match('/^[0-9]{1,2}:[0-9]{2}$/', (string) ($request['closes_time'] ?? '')) ? $request['closes_time'] : '18:00';
                $closes_at = (int) strtotime($closes_day . ' ' . $closes_time . ':00');
            }

            // A new picture or its removal: refused once somebody has
            // answered, so it is checked before the edit and written after it
            // (an edit never adds an answer).
            $form_picture = ws_poll_picture_from_form($request);

            if ($form_picture['error'] !== '') {
                return ws_action_error($form_picture['error'], $form_picture['field']);
            }

            if ($form_picture['sent']) {
                $pictured = ws_poll_picture_change_check($viewer, $poll, $form_picture['picture']);

                if (!$pictured['ok']) {
                    return ws_action_error($pictured['error'], 'picture');
                }
            }

            $result = ws_poll_edit($viewer, $poll, array(
                'question'  => (string) ($request['question'] ?? ''),
                'options'   => (array) ($request['options'] ?? array()),
                'multiple'  => !empty($request['multiple']),
                'anonymous' => !empty($request['anonymous']),
                'closes_at' => $closes_at,
            ));

            if (!$result['ok']) {
                return ws_action_error($result['error'], $result['field']);
            }

            if ($form_picture['sent']) {
                $changed = ws_poll_picture_change($viewer, $poll, $form_picture['picture']);

                if (!$changed['ok']) {
                    return ws_action_error($changed['error'], 'picture');
                }
            }

            $payload = ws_message_payloads($viewer, array(ws_message($poll['message_id'])));

            return ws_action_ok(array('message' => $payload[0]));

        // The asker takes the poll back, or asks it again as a new poll
        // naming it (poll_again.php); the answer is the old poll's message,
        // and for an ask-again the new one's id.
        case 'ws_poll_withdraw':
        case 'ws_poll_again':
            $poll = ws_poll((int) ($request['poll_id'] ?? 0));

            if (!$poll || !ws_can_read_channel($viewer, ws_channel($poll['channel_id']))) {
                return ws_action_error(lang('That poll could not be found.'));
            }

            if ($action === 'ws_poll_withdraw') {
                $result = ws_poll_withdraw($viewer, $poll);
            } else {
                $sent = array();

                foreach (array('question', 'options', 'multiple', 'anonymous') as $key) {
                    if (array_key_exists($key, $request)) {
                        $sent[$key] = $request[$key];
                    }
                }

                // The old question's picture is carried unless a new one is
                // sent or it is removed.
                $form_picture = ws_poll_picture_from_form($request);

                if ($form_picture['error'] !== '') {
                    return ws_action_error($form_picture['error'], $form_picture['field']);
                }

                if ($form_picture['sent']) {
                    $sent['picture'] = $form_picture['picture'];
                }

                $result = ws_poll_ask_again($viewer, $poll, $sent);
            }

            if (!$result['ok']) {
                return ws_action_error($result['error'], (string) ($result['field'] ?? ''));
            }

            $payload = ws_message_payloads($viewer, array(ws_message($poll['message_id'])));

            return ws_action_ok(array('message' => $payload[0], 'message_id' => (int) ($result['message_id'] ?? 0), 'poll_id' => (int) ($result['poll_id'] ?? 0)));

        case 'ws_poll_vote':
        case 'ws_poll_close':
            $poll = ws_poll((int) ($request['poll_id'] ?? 0));

            if (!$poll || !ws_can_read_channel($viewer, ws_channel($poll['channel_id']))) {
                return ws_action_error(lang('That poll could not be found.'));
            }

            // A form of before the sentence stood under its field.
            $untold = ($action === 'ws_poll_vote') ? ws_poll_words_untold($poll, ws_poll_other_text($request['other_text'] ?? ''), !empty($request['other_shown'])) : '';

            if ($untold !== '') {
                return ws_action_error($untold);
            }

            $result = ($action === 'ws_poll_vote')
                ? ws_poll_vote($viewer, $poll, (array) ($request['option_ids'] ?? array()), $request['other_text'] ?? '', 0, isset($request['words_mark']) ? (string) $request['words_mark'] : null)
                : ws_poll_close($viewer, $poll);

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            $payload = ws_message_payloads($viewer, array(ws_message($poll['message_id'])));

            return ws_action_ok(array('message' => $payload[0]));

        // Status updates and check-ins (includes/workspace/status.php).
        case 'ws_status_facts':
        case 'ws_status_ai':
        case 'ws_status_post':
        case 'ws_checkin_start':
        case 'ws_checkin_answer':
            return ws_status_action($viewer, $action, $request);

        // Approval requests (includes/workspace/approvals.php).
        case 'ws_approval_create':
            $channel = ws_action_channel($viewer, $request, 'post');

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            // The deadline comes as a day and a time, as the form asks.
            $closes_at = ws_action_approval_deadline($request);

            if ($closes_at === false) {
                return ws_action_error(lang('Write the date as day.month.year.'), 'closes_date');
            }

            $result = ws_approval_create($viewer, $channel, array(
                'title'     => (string) ($request['title'] ?? ''),
                'text'      => (string) ($request['text'] ?? ''),
                'approvers' => (array) ($request['approvers'] ?? array()),
                'agents'    => (array) ($request['agents'] ?? array()),
                'guests'    => (array) ($request['guests'] ?? array()),
                'rule'      => (string) ($request['rule'] ?? 'any'),
                'closes_at' => $closes_at,
                // The form is a person's own: it may ask the channel's agents.
                'may_ask_agents' => true,
            ));

            return $result['ok']
                ? ws_action_ok(array('message_id' => $result['message_id'], 'approval_id' => $result['approval_id'], 'unsent' => implode(', ', $result['unsent'])))
                : ws_action_error($result['error'], $result['field']);

        // A customer asked from a task's drawer, and a new link for somebody
        // outside the team who has not answered (approval_guests.php).
        case 'ws_task_approval_create':
            $task = ws_task((int) ($request['task_id'] ?? 0));

            if (!$task || !ws_can_see_task($viewer, $task)) {
                return ws_action_error(lang('That task could not be found.'));
            }

            $closes_at = ws_action_approval_deadline($request);

            if ($closes_at === false) {
                return ws_action_error(lang('Write the date as day.month.year.'), 'closes_date');
            }

            $result = ws_task_approval_create($viewer, $task, array(
                'title'     => (string) ($request['title'] ?? ''),
                'text'      => (string) ($request['text'] ?? ''),
                'guests'    => array(array('name' => (string) ($request['guest_name'] ?? ''), 'email' => (string) ($request['guest_email'] ?? ''))),
                'closes_at' => $closes_at,
            ));

            return $result['ok']
                ? ws_action_ok(array('approvals' => ws_task_approvals_detail($viewer, ws_task($task['id'])), 'unsent' => implode(', ', $result['unsent'])))
                : ws_action_error($result['error'], $result['field']);

        case 'ws_approval_guest_resend':
            $approval = ws_approval((int) ($request['approval_id'] ?? 0));

            if (!$approval || !ws_can_read_channel($viewer, ws_channel($approval['channel_id']))) {
                return ws_action_error(lang('That approval request could not be found.'));
            }

            $result = ws_approval_guest_resend($viewer, $approval, (int) ($request['guest_id'] ?? 0));

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            // Asked from a task's drawer: the drawer's list comes back.
            $task = ((int) ($request['task_id'] ?? 0) > 0) ? ws_task((int) $request['task_id']) : null;

            if ($task && ws_can_see_task($viewer, $task)) {
                return ws_action_ok(array('approvals' => ws_task_approvals_detail($viewer, $task)));
            }

            $payload = ws_message_payloads($viewer, array(ws_message($approval['message_id'])));

            return ws_action_ok(array('message' => $payload[0]));

        // The waiting e-mails of an application's request, sent by a person.
        // A card that no longer says what would go comes back drawn anew.
        case 'ws_approval_guests_send':
            $approval = ws_approval((int) ($request['approval_id'] ?? 0));

            if (!$approval || !ws_can_read_channel($viewer, ws_channel($approval['channel_id']))) {
                return ws_action_error(lang('That approval request could not be found.'));
            }

            $result = ws_approval_guests_send($viewer, $approval, (string) ($request['seal'] ?? ''));

            if (!$result['ok'] && !$result['stale']) {
                return ws_action_error($result['error']);
            }

            $payload = ws_message_payloads($viewer, array(ws_message($approval['message_id'])));

            return ws_action_ok(array(
                'message' => $payload[0] ?? null,
                'problem' => $result['unsent']
                    ? lang(array('string' => 'The e-mail to {var:1} could not be sent. Send the link again from the card.', 'vars' => implode(', ', $result['unsent'])))
                    : $result['error'],
            ));

        case 'ws_approval_decide':
        case 'ws_approval_close':
            $approval = ws_approval((int) ($request['approval_id'] ?? 0));

            if (!$approval || !ws_can_read_channel($viewer, ws_channel($approval['channel_id']))) {
                return ws_action_error(lang('That approval request could not be found.'));
            }

            $result = ($action === 'ws_approval_decide')
                ? ws_approval_decide($viewer, $approval, (string) ($request['decision'] ?? ''), (string) ($request['note'] ?? ''))
                : ws_approval_close($viewer, $approval);

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            $payload = ws_message_payloads($viewer, array(ws_message($approval['message_id'])));

            return ws_action_ok(array('message' => $payload[0]));

        // Read receipts (includes/workspace/acks.php).
        case 'ws_ack_request':
        case 'ws_ack':
        case 'ws_ack_people':
            $message = ws_message((int) ($request['message_id'] ?? 0));

            if (!$message || ((int) $message['deleted_at'] > 0) || !ws_can_read_channel($viewer, ws_channel($message['channel_id']))) {
                return ws_action_error(lang('That message could not be found.'));
            }

            if ($action === 'ws_ack_people') {
                $result = ws_ack_people($viewer, $message);

                return $result['ok'] ? ws_action_ok(array('read' => $result['read'], 'unread' => $result['unread'])) : ws_action_error($result['error']);
            }

            if ($action === 'ws_ack') {
                $result = ws_ack_set($viewer, $message);
            } elseif (!empty($request['again'])) {
                $result = ws_ack_again($viewer, $message);
            } else {
                $result = ws_ack_request($viewer, $message, !empty($request['on']));
            }

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            $payload = ws_message_payloads($viewer, array(ws_message($message['id'])));

            return ws_action_ok(array('message' => $payload[0]));

        // An answer to an e-mail conversation, with copies and files, through
        // the mail queue like a new mail (mail_send.php, ws_mail_send() with
        // the conversation); ws_mail_reply_form is what the drawer shows first.
        case 'ws_mail_reply_form':
        case 'ws_mail_reply':
            if (!function_exists('ws_mail_send') || !ws_mail_send_ready()) {
                return ws_action_error(lang('The database has not been upgraded yet.'));
            }

            $conversation_id = (int) ($request['conversation_id'] ?? 0);

            if ($action === 'ws_mail_reply_form') {
                $form = ws_mail_answer_form($viewer, $conversation_id);

                return $form['ok']
                    ? ws_action_ok(array('to' => $form['to'], 'name' => $form['name'], 'others' => $form['others'], 'notice' => $form['notice'], 'seen' => $form['seen'], 'sender_note' => $form['sender_note'], 'file_field' => ws_mail_file_field('ws-mail-reply-file'),
                        'box' => $form['box'], 'writer' => ws_person_name((int) $viewer['id']), 'own_signature' => ws_mail_own_signature((int) $viewer['id'])))
                    : ws_action_error(ws_mail_reply_error_text($form['error']));
            }

            $files = ws_mail_compose_files($_FILES['files'] ?? null);
            $library = $files['ok'] ? ws_mail_compose_library_files($viewer, $request) : $files;

            if (!$library['ok']) {
                return ws_action_error($library['error'], 'files');
            }

            // Send later (mail_later.php): the time read in the writer's zone.
            $later = ws_mail_later_request($request, time());

            if (!$later['ok']) {
                return ws_action_error($later['error'], 'send_later');
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_drafts_screen.php');

            // Sent from a draft: claimed first, so that a draft another form
            // sends or sent already, or one deleted, is refused and the
            // customer never gets it twice.
            $claim = ws_mail_draft_send_claim($viewer, $request);

            if ($claim === false) {
                return ws_action_error(lang('This draft was already sent or deleted.'));
            }

            // The customer or a colleague wrote after this form's screen was
            // drawn: said once, and sent when the person says so (seen).
            $moved = ws_mail_reply_moved($viewer, $conversation_id, $request['seen'] ?? 0);

            if ($moved) {
                ws_mail_draft_release($claim);

                return ws_action_error($moved['text']) + array('code' => 'moved', 'seen' => $moved['seen']);
            }

            $mail = ws_mail_markup_apply($viewer, ws_mail_compose_mail($request, array_merge($library['files'], $files['files'])), $request);
            // Sent from a draft: its own HTML while the text is unchanged.
            $mail = ws_mail_draft_sent_mail($viewer, $mail, $request);
            $result = ws_mail_send($viewer, array('conversation_id' => $conversation_id, 'cc' => $mail['cc'], 'bcc' => $mail['bcc'],
                'text' => $mail['text'], 'html' => $mail['html'] ?? '', 'files' => $mail['files'], 'send_anyway' => $mail['send_anyway'],
                'send_at' => ws_mail_undo_send_at($request, $later['at'], ws_mail_later_ready(), time())));

            if (!$result['ok']) {
                // Not stored: the draft can be sent again.
                ws_mail_draft_release($claim);

                return ws_action_error(ws_mail_send_error_text($result['error'], $result['detail']), in_array($result['error'], array('empty', 'too_long'), true) ? 'text' : '')
                    + array('code' => $result['error']);
            }

            // The draft this answer was written from goes once it is stored.
            if (!empty($request['draft_id'])) {
                ws_mail_draft_remove($viewer, (int) $request['draft_id'], $conversation_id);
            }

            // Remind me if no answer comes (mail_remind.php).
            if (function_exists('ws_mail_no_answer_set')) {
                ws_mail_no_answer_set($viewer, $result, $request['remind_days'] ?? 0, time());
            }

            return ws_action_ok(array('message_id' => $result['message_id'], 'item_id' => $result['item_id'], 'state' => $result['state'],
                'undo' => ws_mail_undo_offered($request, $later['at'], $result['state'])));

        // Send again: an outgoing mail that could not leave (mail_send.php).
        // Reply by WhatsApp inside the customer's 24 hours (mail_phone.php):
        // whom it goes to and the time left first, then the answer, queued.
        // Reply by SMS within 7 days of the number's last SMS, in the same
        // drawer and the same way, queued in sms_outbox as the kind reply.
        case 'ws_whatsapp_reply_form':
        case 'ws_whatsapp_reply':
        case 'ws_sms_reply_form':
        case 'ws_sms_reply':
            if (!function_exists('ws_mail_phone_reply_send') || !ws_mail_phone_ready()) {
                return ws_action_error(lang('The database has not been upgraded yet.'));
            }

            $conversation_id = (int) ($request['conversation_id'] ?? 0);
            $transport = (strpos($action, 'ws_sms_') === 0) ? 'sms' : 'whatsapp';

            if (($action === 'ws_whatsapp_reply_form') || ($action === 'ws_sms_reply_form')) {
                $form = ws_mail_phone_reply_form($viewer, $conversation_id, $transport);

                return $form['ok']
                    ? ws_action_ok(array('to' => $form['to'], 'name' => $form['name'], 'seconds' => $form['seconds'], 'window' => $form['window'], 'number_left' => $form['number_left'],
                        'templates' => $form['templates'], 'file_field' => $form['file_field'], 'max' => $form['max']))
                    : ws_action_error(ws_mail_phone_reply_error_text($form['error']));
            }

            // One file at most, as New e-mail's files are read; a template
            // with its values (JSON) after the 24 hours. An SMS takes no file.
            $files = ($transport === 'sms') ? array('ok' => true, 'files' => array()) : ws_mail_compose_files($_FILES['files'] ?? null);

            if (!$files['ok']) {
                return ws_action_error($files['error'], 'files');
            }

            $result = ws_mail_phone_reply_send($viewer, $conversation_id, $request, $files['files'], $transport);

            if (!$result['ok']) {
                $fields = array('empty' => 'text', 'too_long' => 'text', 'caption_long' => 'text', 'one_file' => 'files', 'file_type' => 'files',
                    'file_size' => 'files', 'file_refused' => 'files', 'file_not_kept' => 'files', 'no_template' => 'template', 'sms_too_long' => 'text');

                return ws_action_error(ws_mail_phone_reply_error_text($result['error'], $result['detail']), $fields[$result['error']] ?? '');
            }

            return ws_action_ok(array('message_id' => $result['message_id'], 'state' => $result['state']));

        case 'ws_mail_resend':
            if (!function_exists('ws_mail_resend') || !ws_mail_send_ready()) {
                return ws_action_error(lang('The database has not been upgraded yet.'));
            }

            $result = ws_mail_resend($viewer, (int) ($request['item_id'] ?? 0));

            // A WhatsApp answer's refusal says its own reason (mail_phone.php).
            if (!$result['ok']) {
                return ws_action_error(($result['error'] === 'phone') ? (string) $result['detail'] : ws_mail_send_error_text($result['error'], $result['detail']));
            }

            return ws_action_ok(array('state' => $result['state']));

        // Incoming e-mail pinned to the person's own main menu, or taken
        // off it (mail_menu.php): only whoever may open the tab, which the
        // menu row follows. The answer carries the row's drawing and its
        // unread count, for the screen to add the row without a reload; the
        // next page draws it on the server (output_menu()).
        case 'ws_mail_menu_pin':
            if (!function_exists('ws_mail_menu_ready') || !ws_mail_menu_ready()) {
                return ws_action_error(lang('The database has not been upgraded yet.'));
            }

            if (!ws_mail_list_visible($viewer)) {
                return ws_action_error(lang('Access denied'));
            }

            ws_mail_menu_pin($viewer, !empty($request['pinned']));

            $unread = !empty($request['pinned']) ? ws_mail_unread_count($viewer) : 0;

            return ws_action_ok(array(
                'pinned' => !empty($request['pinned']),
                'icon'   => pg_menu_icon_tile(pg_menu_icon('mail', '', ''), pg_menu_category_tone(27)),
                'badge'  => pg_menu_count_badge($unread, lang(array('string' => '{var:1} unread e-mail conversation(s)', 'vars' => $unread))),
            ));

        // My e-mail settings: the person's own signature, which stands in
        // place of their name in every mail they send (mail_signature.php).
        // People only; whoever may open the E-mails screen keeps their own.
        case 'ws_mail_my_settings':
        case 'ws_mail_my_settings_save':
            if (!function_exists('ws_mail_own_signature_ready') || !ws_mail_own_signature_ready()) {
                return ws_action_error(lang('The database has not been upgraded yet.'));
            }

            if (empty($viewer['member'])) {
                return ws_action_error(lang('Only team members have e-mail settings.'));
            }

            // "I am away" (mail_away.php) is offered once its column is there.
            $away_ready = function_exists('ws_mail_away_ready') && ws_mail_away_ready();

            if ($action === 'ws_mail_my_settings') {
                return ws_action_ok(array('signature' => ws_mail_own_signature((int) $viewer['id']), 'writer' => ws_person_name((int) $viewer['id']),
                    'max' => WS_MAIL_SIGNATURE_MAX, 'lines' => WS_MAIL_SIGNATURE_LINES,
                    'away_ready' => $away_ready, 'away' => $away_ready ? ws_mail_away_offer((int) $viewer['id']) : null,
                    'people' => $away_ready ? ws_mail_away_people($viewer) : array(), 'away_max' => WS_MAIL_AUTO_REPLY_MAX));
            }

            // Both parts are checked before either is kept.
            $signature = ws_mail_signature_input($request['signature'] ?? '');

            if (!$signature['ok']) {
                return ws_action_error($signature['error'], 'signature');
            }

            if ($away_ready && isset($request['away_start'])) {
                $away = ws_mail_away_save($viewer, $request);

                if (!$away['ok']) {
                    return ws_action_error($away['error'], 'away_' . $away['field']);
                }
            }

            $saved = ws_mail_own_signature_save($viewer, $request['signature'] ?? '');

            return $saved['ok'] ? ws_action_ok(array('signature' => $saved['signature'])) : ws_action_error($saved['error'], 'signature');

        // New e-mail: the mailboxes the person may send from with their
        // channels and Signatures, and the form sent through the queue
        // (mail_compose.php, ws_mail_send()). People only; a guest has no
        // mailbox to send from.
        case 'ws_mail_compose':
        case 'ws_mail_new':
            if (!function_exists('ws_mail_send') || !ws_mail_send_ready()) {
                return ws_action_error(lang('The database has not been upgraded yet.'));
            }

            if (empty($viewer['member'])) {
                return ws_action_error(ws_mail_send_error_text('no_box'));
            }

            if ($action === 'ws_mail_compose') {
                return ws_action_ok(array('boxes' => ws_mail_compose_boxes(ws_mail_send_boxes($viewer)), 'writer' => ws_person_name((int) $viewer['id']),
                    'own_signature' => ws_mail_own_signature((int) $viewer['id']), 'file_field' => ws_mail_file_field('ws-mail-new-file')));
            }

            $files = ws_mail_compose_files($_FILES['files'] ?? null);
            $library = $files['ok'] ? ws_mail_compose_library_files($viewer, $request) : $files;

            if (!$library['ok']) {
                return ws_action_error($library['error'], 'files');
            }

            $files['files'] = array_merge($library['files'], $files['files']);

            // A forward's source is read again; its files go first (mail_forward.php).
            $forward = ws_mail_forward_request($viewer, $request);

            if (!$forward['ok']) {
                return ws_action_error($forward['error']);
            }

            // Send later (mail_later.php): the time read in the writer's zone.
            $later = ws_mail_later_request($request, time());

            if (!$later['ok']) {
                return ws_action_error($later['error'], 'send_later');
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_drafts_screen.php');

            // Sent from a draft: claimed first, so that a draft another form
            // sends or sent already, or one deleted, is refused and the
            // customer never gets it twice.
            $claim = ws_mail_draft_send_claim($viewer, $request);

            if ($claim === false) {
                return ws_action_error(lang('This draft was already sent or deleted.'));
            }

            $mail = ws_mail_markup_apply($viewer, ws_mail_compose_mail($request, array_merge($forward['files'], $files['files'])), $request);
            // Sent from a draft: its own HTML while the text is unchanged.
            $mail = ws_mail_draft_sent_mail($viewer, $mail, $request);
            // Undo send (mail_later.php): the panel's Send waits a few seconds.
            $result = ws_mail_send($viewer, $mail + array('send_at' => ws_mail_undo_send_at($request, $later['at'], ws_mail_later_ready(), time())));

            if (!$result['ok']) {
                // Not stored: the draft can be sent again.
                ws_mail_draft_release($claim);

                return ws_action_error(ws_mail_send_error_text($result['error'], $result['detail']), ws_mail_send_error_field($result['error'], $result['detail'], $mail))
                    + array('code' => $result['error']);
            }

            ws_mail_forward_line($viewer, $forward['source'], (int) $result['item_id']);

            // The new mail's draft goes once the mail is stored.
            if (!empty($request['draft_id'])) {
                ws_mail_draft_remove($viewer, (int) $request['draft_id'], 0);
            }

            // Remind me if no answer comes (mail_remind.php).
            if (function_exists('ws_mail_no_answer_set')) {
                ws_mail_no_answer_set($viewer, $result, $request['remind_days'] ?? 0, time());
            }

            return ws_action_ok(array(
                'conversation_id' => $result['conversation_id'],
                'message_id'      => $result['message_id'],
                'channel_id'      => $mail['channel_id'],
                'item_id'         => $result['item_id'],
                'state'           => $result['state'],
                'undo'            => ws_mail_undo_offered($request, $later['at'], $result['state']),
            ));

        // Forward as e-mail: the New e-mail form filled from chosen channel
        // messages or one mail (mail_forward.php); sent by ws_mail_new.
        case 'ws_mail_forward':
            if (!function_exists('ws_mail_send') || !ws_mail_send_ready()) {
                return ws_action_error(lang('The database has not been upgraded yet.'));
            }

            if (empty($viewer['member'])) {
                return ws_action_error(ws_mail_send_error_text('no_box'));
            }

            $source = ws_mail_forward_source($viewer, is_scalar($request['kind'] ?? '') ? (string) ($request['kind'] ?? '') : '', $request['ids'] ?? '');

            if (!$source['ok']) {
                return ws_action_error($source['error']);
            }

            return ws_action_ok(array(
                'boxes'   => ws_mail_compose_boxes(ws_mail_send_boxes($viewer)),
                'writer'  => ws_person_name((int) $viewer['id']),
                'own_signature' => ws_mail_own_signature((int) $viewer['id']),
                'forward' => ws_mail_forward_fill($source),
            ));

        // A conversation's status, holder or priority (mail_status.php).
        case 'ws_mail_conversation':
            if (!function_exists('ws_mail_conversation_set') || !ws_mail_ready()) {
                return ws_action_error(lang('The database has not been upgraded yet.'));
            }

            $result = ws_mail_conversation_set($viewer, (int) ($request['conversation_id'] ?? 0), array(
                'status' => is_scalar($request['status'] ?? '') ? (string) ($request['status'] ?? '') : '',
                'assign' => is_scalar($request['assign'] ?? '') ? (string) ($request['assign'] ?? '') : '',
                'priority' => is_scalar($request['priority'] ?? '') ? (string) ($request['priority'] ?? '') : '',
                // What the screen showed (ws_mail_state_stale()).
                'seen_in' => is_scalar($request['seen_in'] ?? '') ? (string) ($request['seen_in'] ?? '') : '',
                'holder_was' => is_scalar($request['holder_was'] ?? '') ? (string) ($request['holder_was'] ?? '') : '',
            ));

            if (!$result['ok']) {
                return ws_action_error(ws_mail_conversation_error_text($result['error'])) + array('code' => $result['error']);
            }

            return ws_action_ok();

        // Recipient suggestions for To, Cc and Bcc (mail_suggest.php): read
        // only; a guest never reaches here (ws_handle_action()).
        case 'ws_mail_suggest':
            if (!function_exists('ws_mail_send') || !ws_mail_send_ready()) {
                return ws_action_ok(array('items' => array()));
            }

            return ws_action_ok(array('items' => ws_mail_suggest($viewer, $request['q'] ?? '')));

        // Block sender, from a mail of the E-mails screen's pane
        // (mail_blocks.php): the address or its domain, for this box or
        // every box.
        case 'ws_mail_block':
            if (!function_exists('ws_mail_block_add')) {
                return ws_action_error(lang('The database has not been upgraded yet.'));
            }

            $result = ws_mail_block_add($viewer, (int) ($request['item_id'] ?? 0), $request, (string) ($_SESSION['sessionusername'] ?? ''));

            // A domain holding team addresses is asked first: the script
            // shows the question and posts again with force.
            if (!$result['ok'] && !empty($result['confirm'])) {
                return ws_action_ok(array('confirm' => array('title' => $result['confirm']['title'], 'message' => $result['confirm']['message'],
                    'button' => $result['confirm']['button'], 'count' => $result['confirm']['count'])));
            }

            return $result['ok'] ? ws_action_ok(array('text' => $result['text'])) : ws_action_error($result['error']);

        // Move to the inbox: a blocked mail brought in as a conversation, its
        // sender left on the list (mail_blocks.php). A demonstration site
        // takes no mail in.
        case 'ws_mail_unblock':
            if (!function_exists('ws_mail_unblock')) {
                return ws_action_error(lang('The database has not been upgraded yet.'));
            }

            if (pg_demo()) {
                return ws_action_error(lang('A demonstration site reads no mailbox.'));
            }

            $result = ws_mail_unblock($viewer, (int) ($request['item_id'] ?? 0), (string) ($_SESSION['sessionusername'] ?? ''));

            return $result['ok'] ? ws_action_ok(array('conversation_id' => $result['conversation_id'])) : ws_action_error($result['error']);

        // A mail that waits for its time (mail_later.php): Send now hands it
        // to the queue at once, Cancel leaves it unsent under Not sent.
        case 'ws_mail_later_send':
        case 'ws_mail_later_cancel':
            if (!function_exists('ws_mail_later_send_now')) {
                return ws_action_error(lang('The database has not been upgraded yet.'));
            }

            $result = ($action === 'ws_mail_later_send')
                ? ws_mail_later_send_now($viewer, (int) ($request['item_id'] ?? 0))
                : ws_mail_later_cancel($viewer, (int) ($request['item_id'] ?? 0));

            return $result['ok'] ? ws_action_ok(array('state' => $result['state'] ?? 'failed')) : ws_action_error($result['error']);

        // Undo, while a mail the panel sent still waits (mail_later.php):
        // the mail turns back into its draft, which the form opens again.
        case 'ws_mail_undo_send':
            if (!function_exists('ws_mail_undo_send')) {
                return ws_action_error(lang('The database has not been upgraded yet.'));
            }

            $result = ws_mail_undo_send($viewer, (int) ($request['item_id'] ?? 0));

            return $result['ok'] ? ws_action_ok(array('draft' => $result['draft'])) : ws_action_error($result['error']);

        // Remind me later on the reading pane (mail_remind.php): a time, or
        // Cancel reminder; the pane is read again after either.
        case 'ws_mail_remind':
            if (!function_exists('ws_mail_remind_set')) {
                return ws_action_error(lang('The database has not been upgraded yet.'));
            }

            $result = ws_mail_remind_set($viewer, (int) ($request['conversation_id'] ?? 0), (string) ($request['choice'] ?? ''), $request['at'] ?? '', time());

            return $result['ok'] ? ws_action_ok(array('at' => $result['at'], 'unread' => ws_mail_unread_count($viewer))) : ws_action_error($result['error'], 'at');

        // The Drafts view (mail_drafts_screen.php): a draft opened into its
        // form, its changes saved there, or deleted without being sent.
        case 'ws_mail_draft_open':
        case 'ws_mail_draft_save':
        case 'ws_mail_draft_remove':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_drafts_screen.php');

            if ($action === 'ws_mail_draft_open') {
                $opened = ws_mail_draft_open($viewer, (int) ($request['draft_id'] ?? 0));

                return $opened['ok'] ? ws_action_ok(array('draft' => $opened['draft'])) : ws_action_error($opened['error']);
            }

            if ($action === 'ws_mail_draft_save') {
                $saved = ws_mail_draft_save($viewer, (int) ($request['draft_id'] ?? 0), $request);

                return $saved['ok'] ? ws_action_ok() : ws_action_error($saved['error']);
            }

            return ws_mail_draft_remove($viewer, (int) ($request['draft_id'] ?? 0))
                ? ws_action_ok() : ws_action_error(lang('This draft cannot be deleted.'));

        // Check e-mail: the person's IMAP boxes read now (mail_check.php);
        // when mail came, the list is drawn again with the screen's filters.
        case 'ws_mail_check':
            if (!function_exists('ws_mail_reads_ready') || !ws_mail_reads_ready()) {
                return ws_action_error(lang('The database has not been upgraded yet.'));
            }

            $result = ws_mail_check_run($viewer, (int) ($request['box_id'] ?? 0));

            if ($result['error'] === 'demo') {
                return ws_action_error(lang('A demonstration site reads no mailbox.'));
            }

            if ($result['error'] === 'limit') {
                return ws_action_error(lang('You checked for e-mail several times this minute. Try again in a minute.'));
            }

            if ($result['error'] === 'no_box') {
                return ws_action_error(lang('None of your mailboxes is read from a server.'));
            }

            $answer = array('stored' => $result['stored'], 'html' => ws_mail_check_line_html($result));

            if ($result['stored'] > 0) {
                $filters = ws_mail_list_filters($request);
                $answer['list'] = ws_mail_list_html(ws_mail_list($viewer, $filters, time()), $filters, time(), (int) ($request['conversation'] ?? 0));
                // The main menu's number: the mail that came in is unread.
                $answer['unread'] = ws_mail_unread_count($viewer);
            }

            return ws_action_ok($answer);

        // The E-mails screen: the next page of the list (or the whole list
        // after a change in the pane), a conversation in the reading pane (read from then on), Mark all as read
        // (mail_list.php, mail_pane.php, mail_reads.php).
        case 'ws_mail_rows':
        case 'ws_mail_pane':
        case 'ws_mail_read_all':
            if (!function_exists('ws_mail_reads_ready') || !ws_mail_reads_ready()) {
                return ws_action_error(lang('The database has not been upgraded yet.'));
            }

            if ($action === 'ws_mail_read_all') {
                ws_mail_read_all($viewer);

                return ws_action_ok(array('unread' => 0));
            }

            if ($action === 'ws_mail_rows') {
                $filters = ws_mail_list_filters($request);
                $list = ws_mail_list($viewer, $filters, time());

                return ws_action_ok(ws_mail_rows_answer($list, $filters, time(), !empty($request['whole']), (int) ($request['conversation'] ?? 0)));
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_pane.php');

            $pane = ws_mail_pane_open($viewer, (int) ($request['conversation_id'] ?? 0));

            if (!$pane) {
                return ws_action_error(lang('This conversation cannot be opened.'));
            }

            return ws_action_ok(array_merge(ws_mail_pane_tools($pane, $viewer), array(
                'html'   => ws_mail_pane_html($pane, OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/', '', ws_enabled()),
                'unread' => ws_mail_unread_count($viewer),
            )));

        case 'ws_attach':
            $channel = ws_action_channel($viewer, $request, 'post');

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            // Sent for a task: refused before it is posted when the task
            // could not take its tag (ws_task_files.php).
            $task_refusal = ws_task_file_send_refusal($viewer, $request);

            if ($task_refusal !== '') {
                return ws_action_error($task_refusal);
            }

            // The message it answers (a voice reply): one the API's upload
            // would take (ws_message_parent_check()). Any other - deleted or
            // cleared away while the recording ran - is left out and the
            // file posted on its own, rather than lost.
            $parent_id = (int) ($request['parent_id'] ?? 0);

            if (ws_message_parent_check($channel, $parent_id) !== '') {
                $parent_id = 0;
            }

            $body = (string) ($request['body'] ?? '');

            // A form part as the screen sends it, or base64 as older screens
            // and scripts do (ws_upload_request_file()).
            $file = ws_upload_request_file($request);

            if (!$file['ok']) {
                return ws_action_error($file['error']);
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

            // "/create product" sent with a CSV or spreadsheet: the file is
            // posted on its own, then made into one bulk card of drafts
            // (ws_command_product_file()). Refused before the file is posted
            // when it could not be, so the command stays in the box.
            $product_file = ws_command_is_product_file($body);

            if ($product_file) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_sources.php');

                if (!ws_bulk_file_is_table($file['name'])) {
                    return ws_action_error(lang('Products are made from a CSV, Excel or OpenDocument file.'));
                }

                if (!function_exists('ws_bulk_ready') || !ws_bulk_ready()) {
                    return ws_action_error(lang('This site cannot take proposed changes yet: its database has to be upgraded.'));
                }

                if (!ws_change_allowed($viewer, 'product', 0)) {
                    return ws_action_error(lang('You may not change a record of this kind.'));
                }

                $body = '';
            }

            // A message that could not be written (too many too fast, too
            // long) keeps no file, as the external API does.
            // A recording also carries the length and waveform its recorder
            // measured, and where no service writes it out the text the
            // sender's browser wrote, cleaned before they are kept
            // (ws_voice_queue()).
            // follow: the files of the same send still to come; the
            // assistants the words ask wait for them (ws_file_groups.php).
            $asked_group = $product_file ? 0 : (int) ($request['group'] ?? 0);
            $follow = $product_file ? 0 : ws_file_group_follow_count($request['follow'] ?? 0);
            ws_file_group_sending($follow > 0);
            $result = ws_message_send_file_bytes($viewer, $channel, $body, $file['name'], $file['binary'], array(
                'parent_id' => $parent_id,
                'file_group' => $asked_group,
                // A talk's file: where it was sent from, as for a line (ws_send).
                'asked_place' => ws_channel_is_assistant_talk($channel) ? ws_talk_place_for($viewer, $request) : '',
                'voice'     => array(
                    'duration_ms' => $request['voice_duration_ms'] ?? 0,
                    'peaks'       => $request['voice_peaks'] ?? '',
                    'transcript'  => $request['voice_transcript'] ?? '',
                ),
            ));
            ws_file_group_sending(false);

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            $released = ws_file_group_follow_after(ws_file_group_sender_for($channel, $viewer, 0), (int) $result['message_id'], (int) ($result['file_group'] ?? 0), $asked_group, $follow);

            // The file is posted whatever its rows say; a refusal of them
            // comes back as the command's error.
            if ($product_file) {
                return ws_action_ok(array('message_id' => $result['message_id'], 'command' => ws_command_product_file($viewer, $channel, (int) $result['message_id'])));
            }

            // A recording that asked an assistant without waiting for its
            // transcript (ws_voice_posted()): Claude's run starts now, the
            // screen carries Pinegrap AI on as after a message.
            $asked = (array) ($result['asked'] ?? array());

            if ((!empty($asked['claude']) || $released) && function_exists('ws_claude_dispatch')) {
                ws_claude_dispatch();
            }

            return ws_action_ok(array('message_id' => $result['message_id'], 'file_id' => (int) ($result['file_id'] ?? 0), 'file_group' => (int) ($result['file_group'] ?? 0), 'ai' => !empty($asked['ai']) || !empty($asked['models']), 'agent' => !empty($asked['agent'])));

        // A file of the file manager in a conversation (library.php): the
        // channels the file manager's "Send to a channel" offers, and the
        // copy posted from it or from the picker under the paperclip
        // (picker.php, kind channel_file).
        case 'ws_library_channels':
            return ws_action_ok(array('channels' => ws_library_channels($viewer)));

        case 'ws_library_attach':
            $channel = ws_action_channel($viewer, $request, 'post');

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            // Sent for a task: refused before it is posted when the task
            // could not take its tag (ws_task_files.php).
            $task_refusal = ws_task_file_send_refusal($viewer, $request);

            if ($task_refusal !== '') {
                return ws_action_error($task_refusal);
            }

            // group: the message of a file sent before it in the same send,
            // joined when it may be (ws_file_group_head()), else the file is
            // posted alone; ws_attach takes it the same way but for a /create
            // command's file.
            // parent_id: the message a reply answers, checked as ws_attach
            // checks it; one deleted or cleared away meanwhile is left out
            // and the copy posted on its own.
            $parent_id = (int) ($request['parent_id'] ?? 0);

            if (ws_message_parent_check($channel, $parent_id) !== '') {
                $parent_id = 0;
            }

            $asked_group = (int) ($request['group'] ?? 0);
            $follow = ws_file_group_follow_count($request['follow'] ?? 0);
            ws_file_group_sending($follow > 0);
            $result = ws_library_send($viewer, $channel, (int) ($request['file_id'] ?? 0), (string) ($request['body'] ?? ''), array(
                'parent_id'  => $parent_id,
                'file_group' => $asked_group,
                // A talk's file: where it was sent from, as for a line (ws_send).
                'asked_place' => ws_channel_is_assistant_talk($channel) ? ws_talk_place_for($viewer, $request) : '',
            ));
            ws_file_group_sending(false);

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            $released = ws_file_group_follow_after(ws_file_group_sender_for($channel, $viewer, 0), (int) $result['message_id'], (int) ($result['file_group'] ?? 0), $asked_group, $follow);

            // Its words asked as a message's (ws_voice_posted()): Claude's
            // run starts now, the screen carries the others on.
            $asked = (array) ($result['asked'] ?? array());

            if ((!empty($asked['claude']) || $released) && function_exists('ws_claude_dispatch')) {
                ws_claude_dispatch();
            }

            return ws_action_ok(array(
                'ai'         => !empty($asked['ai']) || !empty($asked['models']),
                'agent'      => !empty($asked['agent']),
                'message_id' => $result['message_id'],
                // The copy kept, for a caller that tags it elsewhere (a
                // task's cover from the file manager).
                'file_id'    => (int) ($result['file_id'] ?? 0),
                'file_group' => (int) ($result['file_group'] ?? 0),
                'channel'    => array('id' => (int) $channel['id'], 'name' => (string) $channel['name']),
                'url'        => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace.php?channel=' . (int) $channel['id'] . '&message=' . (int) $result['message_id'],
            ));

        // A send of files ended before the files it announced (a file
        // refused, Cancel): the assistants its head asked wait no longer
        // (ws_file_groups.php). Only the head's sender ends its hold.
        case 'ws_file_group_done':
            $channel = ws_action_channel($viewer, $request, 'post');

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $released = ws_file_group_follow_after(ws_file_group_sender_for($channel, $viewer, 0), 0, 0, (int) ($request['group'] ?? 0), 0);

            if ($released && function_exists('ws_claude_dispatch')) {
                ws_claude_dispatch();
            }

            return ws_action_ok();

        // A conversation with a guest (guests.php): started, a new link
        // given, ended. Staff in the room only; the functions check.
        case 'ws_guest_start':
            $result = ws_guest_start($viewer, array(
                'guest_name' => $request['guest_name'] ?? '',
                'topic'      => $request['topic'] ?? '',
                'mode'       => $request['mode'] ?? 'once',
                'duration'   => $request['duration'] ?? 0,
                'members'    => (array) ($request['members'] ?? array()),
            ));

            return $result['ok'] ? ws_action_ok(array('channel_id' => $result['channel_id'], 'url' => $result['url'], 'qr' => ws_action_link_qr($result['url']))) : ws_action_error($result['error'], $result['field']);

        case 'ws_guest_relink':
        case 'ws_guest_end':
            $channel = ws_action_channel($viewer, $request, 'read');

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $result = ($action === 'ws_guest_relink')
                ? ws_guest_relink($viewer, $channel, (string) ($request['mode'] ?? 'once'), (int) ($request['duration'] ?? 0))
                : ws_guest_end($viewer, $channel);

            return $result['ok'] ? ws_action_ok(array('url' => (string) ($result['url'] ?? ''), 'qr' => ws_action_link_qr($result['url'] ?? ''))) : ws_action_error($result['error']);

        // Discussions (threads.php): started from a message, joined by staff
        // who read the channel, concluded, renamed, left.
        case 'ws_thread_start':
            $message = ws_message((int) ($request['message_id'] ?? 0));

            if (!$message) {
                return ws_action_error(lang('That message could not be found.'));
            }

            $result = ws_thread_start($viewer, $message, (string) ($request['title'] ?? ''));

            return $result['ok'] ? ws_action_ok(array('thread_id' => $result['thread_id'], 'existing' => $result['existing'])) : ws_action_error($result['error']);

        case 'ws_thread_join':
        case 'ws_thread_close':
        case 'ws_thread_rename':
        case 'ws_thread_leave':
            $channel = ws_channel((int) ($request['thread_id'] ?? 0));

            if (!ws_channel_is_thread($channel) || !ws_can_read_channel($viewer, ws_thread_parent_channel($channel))) {
                return ws_action_error(lang('That discussion could not be found.'));
            }

            if ($action === 'ws_thread_join') {
                $result = ws_thread_join($viewer, $channel);
            } elseif ($action === 'ws_thread_close') {
                $result = ws_thread_close($viewer, $channel);
            } elseif ($action === 'ws_thread_rename') {
                $result = ws_thread_rename($viewer, $channel, (string) ($request['title'] ?? ''));
            } else {
                $result = ws_thread_leave($viewer, $channel);
            }

            return $result['ok'] ? ws_action_ok() : ws_action_error($result['error']);

        // The assistant a discussion follows: stopped, or brought back, by
        // anybody in it.
        case 'ws_thread_follow':
            $channel = ws_channel((int) ($request['thread_id'] ?? 0));

            if (!ws_channel_is_thread($channel) || !ws_can_read_channel($viewer, ws_thread_parent_channel($channel))) {
                return ws_action_error(lang('That discussion could not be found.'));
            }

            $result = ws_thread_follow_change($viewer, $channel, !empty($request['follow']));

            return $result['ok'] ? ws_action_ok(array('follow' => $result['follow'])) : ws_action_error($result['error']);

        // A channel of the team shared with a guest (guests.php): shared, a
        // guest given a new link, a share ended.
        case 'ws_channel_share':
            $channel = ws_action_channel($viewer, $request, 'manage');

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $result = ws_channel_share($viewer, $channel, array(
                'guest_name' => $request['guest_name'] ?? '',
                'access'     => $request['access'] ?? 'read',
                'mode'       => $request['mode'] ?? 'once',
                'duration'   => $request['duration'] ?? 0,
            ));

            return $result['ok'] ? ws_action_ok(array('url' => $result['url'], 'qr' => ws_action_link_qr($result['url']))) : ws_action_error($result['error'], $result['field']);

        case 'ws_share_relink':
        case 'ws_share_end':
            $channel = ws_action_channel($viewer, $request, 'manage');

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $result = ws_channel_share_change($viewer, $channel, (int) ($request['guest_id'] ?? 0), ($action === 'ws_share_relink') ? 'relink' : 'end',
                (string) ($request['mode'] ?? 'once'), (int) ($request['duration'] ?? 0));

            return $result['ok'] ? ws_action_ok(array('url' => (string) $result['url'], 'qr' => ws_action_link_qr($result['url']))) : ws_action_error($result['error']);

        case 'ws_channel_create':
            // Made from a template (templates.php): the template is looked up
            // before the channel is made, and applied once it is.
            $template = null;

            if (((string) ($request['template_id'] ?? '') !== '') && ((string) $request['template_id'] !== '0')) {
                $template = ws_template((string) $request['template_id']);

                if (!$template || $template['archived']) {
                    return ws_action_error(lang('That template could not be found.'));
                }
            }

            $result = ws_channel_create($viewer, array(
                'name'       => $request['name'] ?? '',
                'kind'       => $request['kind'] ?? 'public',
                'topic'      => $request['topic'] ?? '',
                'contact_id' => $request['contact_id'] ?? 0,
                'customer_type' => $request['customer_type'] ?? '',
                'customer_id' => $request['customer_id'] ?? 0,
                'department_id' => $request['department_id'] ?? 0,
                'members'    => (array) ($request['members'] ?? array()),
                'color'      => $request['color'] ?? 0,
                'icon'       => $request['icon'] ?? '',
                'group_id'   => $request['group_id'] ?? 0,
                'contact_groups' => true,
            ));

            if (!$result['ok']) {
                return ws_action_error($result['error'], $result['field']);
            }

            $made = array('channel_id' => $result['channel_id']);

            // The form's Agent channel switch: the maker manages the new
            // channel, so the same switch as /agent-channel on.
            if (!empty($request['agent_channel']) && ws_agent_channel_ready()) {
                $switched = ws_agent_channel_set($viewer, ws_channel($result['channel_id']), true);

                if (!$switched['ok']) {
                    $made['warning'] = $switched['error'];
                }
            }

            if ($template) {
                $applied = ws_template_apply($viewer, ws_channel($result['channel_id']), $template, array('new_channel' => true));
                $made[($applied['ok'] && !$applied['warning']) ? 'notice' : 'warning'] = $applied['ok'] ? $applied['message'] : $applied['error'];
                $made['clashes_url'] = $applied['away_url'];
            }

            return ws_action_ok($made);

        // Channel templates (includes/workspace/templates.php): the list for
        // the pickers, applying one to an open channel, and the draft a
        // channel makes for the template screen.
        case 'ws_templates':
            return ws_action_ok(array(
                'templates' => array_map('ws_template_present', ws_templates_list($viewer)),
                'manage'    => ws_can_write_templates($viewer),
            ));

        case 'ws_template_apply':
            $channel = ws_action_channel($viewer, $request, 'post');

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $template = ws_template((string) ($request['template_id'] ?? ''));

            if (!$template || $template['archived']) {
                return ws_action_error(lang('That template could not be found.'));
            }

            $result = ws_template_apply($viewer, $channel, $template);

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            return ws_action_ok(array(
                'message'    => $result['message'],
                'warning'    => $result['warning'],
                'clashes_url' => $result['away_url'],
                'tasks'      => $result['tasks'],
                'notes'      => $result['notes'],
                'unassigned' => $result['unassigned'],
                'task_ids'   => $result['task_ids'],
            ));

        case 'ws_template_from_channel':
            if (!ws_can_write_templates($viewer)) {
                return ws_action_error(lang('Only staff and the people who may change the workspace settings can keep templates.'));
            }

            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            return ws_action_ok(array(
                'draft' => ws_template_from_channel($viewer, $channel),
                'url'   => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace_template.php?channel=' . (int) $channel['id'],
            ));

        case 'ws_channel_update':
            $channel = ws_action_channel($viewer, $request, 'manage');

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $data = array();

            foreach (array('name', 'topic', 'contact_id', 'customer_type', 'customer_id', 'department_id', 'color', 'icon', 'watch') as $field) {
                if (array_key_exists($field, $request)) {
                    $data[$field] = $request[$field];
                }
            }

            $result = ws_channel_update($viewer, $channel, $data);

            if (!$result['ok']) {
                return ws_action_error($result['error'], $result['field']);
            }

            // Channel settings' Agent channel switch, as /agent-channel on|off.
            if (array_key_exists('agent_channel', $request)) {
                $switched = ws_agent_channel_set($viewer, ws_channel($channel['id']), !empty($request['agent_channel']));

                if (!$switched['ok']) {
                    return ws_action_error($switched['error'], 'agent_channel');
                }
            }

            return ws_action_ok();

        // A customer and the records tied to it, for the channel form to show
        // before it is saved (includes/workspace/customer.php).
        case 'ws_customer_links':
            $type = (string) ($request['type'] ?? '');

            if (!isset(ws_ref_types($viewer)[$type]) || !in_array($type, ws_customer_types(), true)) {
                return ws_action_error(lang('That record could not be found.'));
            }

            return ws_action_ok(array('customer' => ws_customer_present($viewer, $type, (int) ($request['id'] ?? 0))));

        // The customer of a channel and where they stand, for the card on its
        // Summary tab: the API's customer summary, read for the same reader.
        case 'ws_channel_customer':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            return ws_action_ok(array('card' => ws_customer_card($viewer, $channel)));

        // A page of what happened with the channel's customer, for the
        // History part of that card (includes/workspace/customer_history.php).
        case 'ws_channel_customer_history':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $identity = ws_customer_identity($viewer, $channel);
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/customer_history.php');

            $history = is_array($identity)
                ? ws_customer_history($viewer, $channel, $identity, (int) ($request['before'] ?? 0), ws_customer_history_limit($request['limit'] ?? null))
                : array('entries' => array(), 'more' => false, 'before' => 0);

            // An all-day roadmap says its day alone.
            foreach ($history['entries'] as $index => $entry) {
                $history['entries'][$index]['at_text'] = empty($entry['day_only'])
                    ? ws_time_label($entry['at'])
                    : pg_short_time_text((int) $entry['at'], (date('Y', (int) $entry['at']) === date('Y')) ? 'day' : 'date');
            }

            return ws_action_ok(array('history' => $history));

        // "Remind me about this customer" on that card: a follow-up task for
        // the person asking (includes/workspace/followups.php).
        case 'ws_channel_customer_followup':
            $channel = ws_action_channel($viewer, $request, 'post');

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $made = ws_customer_followup_open($viewer, $channel, $request);

            return $made['ok'] ? ws_action_ok(array('task' => $made['task'])) : ws_action_error($made['error'], $made['field']);

        // "Remind me" on the contacts list's Hot Contacts view: a follow-up
        // of the contact for the person asking, on no channel.
        case 'ws_contact_followup':
            $made = ws_contact_followup_open($viewer, (int) ($request['contact_id'] ?? 0), $request);

            return $made['ok'] ? ws_action_ok(array('task' => $made['task'])) : ws_action_error($made['error'], $made['field']);

        case 'ws_channel_members_add':
            $channel = ws_action_channel($viewer, $request, 'post');

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            // Anyone in a private channel may bring a colleague in; nobody
            // outside it can.
            if (($channel['kind'] !== 'public') && !ws_channel_membership($channel['id'], $viewer['id'])) {
                return ws_action_error(lang('Access denied.'));
            }

            $added = ws_channel_add_members($viewer, $channel, (array) ($request['user_ids'] ?? array()));

            return ws_action_ok(array('added' => $added));

        // The people a message mentions who were not in its channel, brought
        // in; the mention reaches them with it.
        case 'ws_mention_invite':
            $message = ws_message((int) ($request['message_id'] ?? 0));

            if (!$message) {
                return ws_action_error(lang('That message could not be found.'));
            }

            $result = ws_message_mention_invite($viewer, $message, isset($request['user_ids']) ? (array) $request['user_ids'] : null);

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            $payload = ws_message_payloads($viewer, array(ws_message($message['id'])));

            return ws_action_ok(array('added' => $result['added'], 'message' => $payload[0]));

        case 'ws_channel_member_remove':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $result = ws_channel_leave($viewer, $channel, (int) ($request['user_id'] ?? 0));

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_channel.php');

            // The open tasks of a private channel they stay assigned to.
            return ws_action_ok(array('stays_on' => ws_channel_left_tasks($viewer, $channel, (int) ($request['user_id'] ?? 0) ?: (int) $viewer['id'])));

        // "Make the owner" in Channel settings' People and agents: the
        // channel handed to one of its members (ws_channel_make_owner()).
        case 'ws_channel_owner':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $result = ws_channel_make_owner($viewer, $channel, (int) ($request['user_id'] ?? 0));

            return $result['ok'] ? ws_action_ok() : ws_action_error($result['error']);

        case 'ws_channel_join':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $result = ws_channel_join($viewer, $channel);

            return $result['ok'] ? ws_action_ok() : ws_action_error($result['error']);

        case 'ws_channel_leave':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $result = ws_channel_leave($viewer, $channel);

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_channel.php');

            return ws_action_ok(array('stays_on' => ws_channel_left_tasks($viewer, $channel, (int) $viewer['id'])));

        case 'ws_channel_make_public':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $result = ws_channel_make_public($viewer, $channel);

            return $result['ok'] ? ws_action_ok() : ws_action_error($result['error']);

        case 'ws_channel_make_private':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $result = ws_channel_make_private($viewer, $channel);

            return $result['ok'] ? ws_action_ok() : ws_action_error($result['error']);

        // The message pinned to the top of a channel (pins.php).
        case 'ws_pin':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            // shown: with a take-off, the pin the person saw, so a newer
            // pin their screen had not drawn yet stays.
            $result = ws_channel_pin_message($viewer, $channel, (int) ($request['message_id'] ?? 0), (int) ($request['shown'] ?? 0));

            return $result['ok'] ? ws_action_ok(array('pin' => ws_channel_pin_present($viewer, ws_channel($channel['id']), ws_channel_membership($channel['id'], $viewer['id'])))) : ws_action_error($result['error']);

        case 'ws_pin_hide':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $result = ws_channel_pin_hide($viewer, $channel, (int) ($request['message_id'] ?? 0));

            return $result['ok'] ? ws_action_ok() : ws_action_error($result['error']);

        // Titled blocks: found by their title, pulled as a copy (blocks.php).
        case 'ws_block_search':
            return ws_action_ok(array('items' => ws_blocks_search($viewer, (string) ($request['q'] ?? ''), 20)));

        case 'ws_block_pull':
            $result = ws_block_pull($viewer, (int) ($request['id'] ?? 0));

            return $result['ok'] ? ws_action_ok(array('kind' => $result['kind'], 'markup' => $result['markup'], 'from' => $result['from'])) : ws_action_error($result['error']);

        // Saved replies (saved_replies.php): the person's own and the team's,
        // for the composer's ; list (filled for the channel written in) and
        // the list that manages them. A team reply is written only with the
        // right to manage them (ws_saved_reply_save_check()).
        case 'ws_saved_replies':
            $channel = null;

            // An answer to an e-mail, WhatsApp or SMS conversation is filled
            // for the conversation's own sender, not for the box's channel.
            if ((int) ($request['conversation_id'] ?? 0) > 0) {
                $channel = ws_saved_reply_conversation_channel($viewer, (int) $request['conversation_id']);

                if (!is_array($channel)) {
                    return ws_action_error(function_exists('ws_mail_reply_error_text') ? ws_mail_reply_error_text('no_access') : lang('That channel could not be found.'));
                }
            } elseif ((int) ($request['channel_id'] ?? 0) > 0) {
                $channel = ws_action_channel($viewer, $request);

                if (!is_array($channel)) {
                    return ws_action_error($channel);
                }
            }

            return ws_action_ok(array(
                'items'       => ws_saved_replies_for_box($viewer, $channel),
                'ready'       => ws_saved_replies_ready(),
                'manage_team' => ws_saved_reply_can_manage_team($viewer),
            ));

        case 'ws_saved_reply_save':
            $row = null;
            $scope = ws_saved_reply_scope($request['scope'] ?? null);

            if ((int) ($request['id'] ?? 0) > 0) {
                $row = ws_saved_reply_find((int) $viewer['id'], (int) $request['id'], $scope);

                if (!$row) {
                    return ws_action_error(lang('That saved reply could not be found.'));
                }
            }

            $input = array();

            foreach (array('shortcut', 'title', 'body') as $field) {
                $input[$field] = (string) ($request[$field] ?? '');
            }

            $result = ws_saved_reply_save($viewer, $input, $row, $scope);

            return $result['ok'] ? ws_action_ok(array('id' => $result['id'])) : ws_action_error(ws_saved_reply_error_text($result['error'], $scope), (string) ($result['field'] ?? ''));

        case 'ws_saved_reply_delete':
            $scope = ws_saved_reply_scope($request['scope'] ?? null);
            $row = ws_saved_reply_find((int) $viewer['id'], (int) ($request['id'] ?? 0), $scope);

            if (!$row) {
                return ws_action_error(lang('That saved reply could not be found.'));
            }

            if (($scope === WS_SAVED_REPLY_TEAM) && !ws_saved_reply_can_manage_team($viewer)) {
                return ws_action_error(ws_saved_reply_error_text('not_allowed', $scope));
            }

            return ws_saved_reply_delete($viewer, $row) ? ws_action_ok() : ws_action_error(lang('The saved reply could not be deleted.'));

        // Messages chosen together, forwarded (forward.php).
        case 'ws_forward':
            $ids = is_array($request['message_ids'] ?? null) ? $request['message_ids'] : array();

            if ((string) ($request['target'] ?? 'channel') === 'note') {
                $result = ws_forward_to_note($viewer, $ids, (int) ($request['note_id'] ?? 0), (string) ($request['comment'] ?? ''));

                return $result['ok'] ? ws_action_ok(array('note_id' => $result['note_id'])) : ws_action_error($result['error']);
            }

            $target = ws_channel((int) ($request['channel_id'] ?? 0));

            if (!$target || !ws_can_read_channel($viewer, $target)) {
                return ws_action_error(lang('That channel could not be found.'));
            }

            $result = ws_forward_to_channel($viewer, $ids, $target, (string) ($request['comment'] ?? ''));

            return $result['ok'] ? ws_action_ok(array('message_id' => $result['message_id'], 'channel_id' => (int) $target['id'])) : ws_action_error($result['error']);

        // Versions of a conversation (includes/workspace/eras.php).
        case 'ws_channel_eras':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            // The current conversation: since when, and how many messages
            // written in it, counted as a version kept counts them.
            $span = db_item("SELECT MIN(created_at) AS since, " . ws_era_written_sql() . " AS written
                FROM ws_messages WHERE channel_id = '" . (int) $channel['id'] . "' AND id > '" . ws_channel_floor($channel['id']) . "'");

            $since = is_array($span) ? (int) $span['since'] : 0;

            return ws_action_ok(array(
                'eras'      => array_map('ws_era_present', ws_channel_eras($channel['id'])),
                'count'     => is_array($span) ? (int) $span['written'] : 0,
                'since'     => $since,
                'since_text' => ($since > 0) ? trim(strip_tags(get_absolute_time(array('timestamp' => $since, 'type' => 'date', 'size' => 'short')))) : '',
                'can_clear' => ws_can_clear_channel($viewer, $channel),
            ));

        // A talk with an assistant: Compress, New conversation and its limit,
        // for its person only (assistant_talk_told.php).
        case 'ws_talk_compress':
        case 'ws_talk_new':
        case 'ws_talk_limit':
            $channel = ws_action_channel($viewer, $request, 'post');

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $result = ws_talk_action($action, $viewer, $channel, $request);

            return $result['ok'] ? ws_action_ok(array_diff_key($result, array('ok' => true))) : ws_action_error($result['error']);

        // A document card's "Save as a draft post": the document written in
        // one of the reader's homes as a draft, never live (ai_posts.php).
        case 'ws_talk_post_draft':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_posts.php');

            if (!function_exists('ws_ai_posts_document_draft')) {
                return ws_action_error(lang('Posts cannot be written here.'));
            }

            $result = ws_ai_posts_document_draft($viewer, (int) ($request['home'] ?? 0), (string) ($request['title'] ?? ''), (string) ($request['text'] ?? ''));

            return $result['ok'] ? ws_action_ok(array('post' => $result['post'], 'removed' => count($result['removed']))) : ws_action_error($result['error']);

        // Whether an assistant may remember the person's talk in a channel:
        // the card under their message, and Channel info's group
        // (assistant_talk_channel.php). Only the viewer's own choices.
        case 'ws_talk_memory_choose':
        case 'ws_talk_memory_list':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            if ($action === 'ws_talk_memory_list') {
                return ws_action_ok(ws_talk_memory_list($viewer, $channel));
            }

            $result = ws_talk_memory_choose($viewer, $channel, $request);

            return $result['ok'] ? ws_action_ok(array_diff_key($result, array('ok' => true, 'error' => true))) : ws_action_error($result['error']);

        case 'ws_channel_clear':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $result = ws_channel_clear($viewer, $channel, (string) ($request['title'] ?? ''));

            return $result['ok'] ? ws_action_ok(array('era' => $result['era'])) : ws_action_error($result['error']);

        case 'ws_channel_era_rename':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $era = ws_channel_era($channel['id'], (int) ($request['era_id'] ?? 0));

            if (!$era) {
                return ws_action_error(lang('That version of the conversation could not be found.'));
            }

            $result = ws_channel_era_rename($viewer, $channel, $era, (string) ($request['title'] ?? ''));

            return $result['ok'] ? ws_action_ok() : ws_action_error($result['error']);

        // Groups of channels (includes/workspace/groups.php).
        case 'ws_group_save':
            $result = ws_group_save($viewer, array_intersect_key($request, array_flip(array('id', 'name', 'color', 'parent_id'))));

            return $result['ok'] ? ws_action_ok(array('id' => $result['id'], 'groups' => ws_groups_for($viewer))) : ws_action_error($result['error'], $result['field']);

        case 'ws_group_move':
            $result = ws_group_move($viewer, (int) ($request['group_id'] ?? 0), (int) ($request['parent_id'] ?? 0), (int) ($request['before_id'] ?? 0));

            return $result['ok'] ? ws_action_ok(array('groups' => ws_groups_for($viewer), 'channels' => ws_channels_for($viewer, false, WS_SIDE_UNREAD_CAP))) : ws_action_error($result['error']);

        case 'ws_group_remove':
            $result = ws_group_remove($viewer, (int) ($request['group_id'] ?? 0));

            return $result['ok'] ? ws_action_ok(array('groups' => ws_groups_for($viewer), 'channels' => ws_channels_for($viewer, false, WS_SIDE_UNREAD_CAP))) : ws_action_error($result['error']);

        case 'ws_group_access':
            if (!ws_can_manage_groups($viewer)) {
                return ws_action_error(lang('Only staff can give access on a group.'));
            }

            $group = ws_group((int) ($request['group_id'] ?? 0));

            if (!$group) {
                return ws_action_error(lang('That group could not be found.'));
            }

            $above = array();

            foreach (array_slice(ws_group_chain($group['id']), 1) as $parent_id) {
                foreach (ws_group_access_people($parent_id) as $person) {
                    $above[] = $person + array('group' => ws_group_path($parent_id));
                }
            }

            // Who would come in if these were given access: asked while the
            // people are being chosen.
            $preview = ws_group_access_preview($group['id'], (array) ($request['user_ids'] ?? array()));

            return ws_action_ok(array(
                'people'  => ws_group_access_people($group['id']),
                'above'   => $above,
                'reach'   => $preview['reach'],
                'joining' => $preview['joining'],
                'path'    => ws_group_path($group['id']),
            ));

        case 'ws_group_access_grant':
            $result = ws_group_access_grant($viewer, (int) ($request['group_id'] ?? 0), (array) ($request['user_ids'] ?? array()));

            return $result['ok'] ? ws_action_ok(array('added' => $result['added'], 'groups' => ws_groups_for($viewer))) : ws_action_error($result['error']);

        case 'ws_group_access_revoke':
            $result = ws_group_access_revoke($viewer, (int) ($request['group_id'] ?? 0), (array) ($request['user_ids'] ?? array()));

            return $result['ok'] ? ws_action_ok(array('removed' => $result['removed'], 'groups' => ws_groups_for($viewer))) : ws_action_error($result['error']);

        case 'ws_channel_group':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $result = ws_channel_move_group($viewer, $channel, (int) ($request['group_id'] ?? 0), !empty($request['preview']));

            return $result['ok']
                ? ws_action_ok(array('joining' => $result['joining'], 'leaving' => $result['leaving'], 'path' => $result['path'], 'private' => ($channel['kind'] === 'private')))
                : ws_action_error($result['error']);

        case 'ws_channel_archive':
            $channel = ws_channel((int) ($request['channel_id'] ?? 0));

            if (!$channel || !ws_can_read_channel($viewer, $channel)) {
                return ws_action_error(lang('That channel could not be found.'));
            }

            // Without an answer about the links that would work again, a
            // channel that has one stays archived and ask names them.
            $links = in_array(($request['links'] ?? ''), array('end', 'keep'), true) ? (string) $request['links'] : 'ask';
            $result = ws_channel_archive($viewer, $channel, !empty($request['archive']), $links);

            return $result['ok'] ? ws_action_ok(array('ask' => $result['ask'] ?? null)) : ws_action_error($result['error']);

        case 'ws_channel_audit':
            $channel = ws_channel((int) ($request['channel_id'] ?? 0));

            if (!$channel) {
                return ws_action_error(lang('That channel could not be found.'));
            }

            $result = ws_channel_audit_open($viewer, $channel);

            return $result['ok'] ? ws_action_ok() : ws_action_error($result['error']);

        case 'ws_audit_list':
            return ws_action_ok(array('channels' => ws_private_channels_for_audit($viewer)));

        // The decision timeline: a page of decisions from every channel the
        // person may read, and on the first page what the filters cover.
        case 'ws_timeline':
            return ws_action_ok(ws_timeline_page($viewer, $request));

        case 'ws_channel_pin':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $result = ws_channel_pin($viewer, $channel, !empty($request['pinned']));

            return $result['ok'] ? ws_action_ok() : ws_action_error($result['error']);

        case 'ws_channel_order':
            $result = ws_channel_order($viewer, array_map('intval', (array) ($request['ids'] ?? array())));

            return $result['ok'] ? ws_action_ok() : ws_action_error($result['error']);

        case 'ws_channel_notify':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $result = ws_channel_set_notify($viewer, $channel, (string) ($request['notify'] ?? ''));

            return $result['ok'] ? ws_action_ok() : ws_action_error($result['error']);

        // The person's own quiet hours (notify.php): their own session only,
        // never for another person; no MCP tool (the API route is the team
        // devices session's own, api_quiet_hours.php).
        case 'ws_quiet_hours_save':
            $result = ws_quiet_hours_save($viewer, $request);

            return $result['ok'] ? ws_action_ok(array('quiet_hours' => $result['value'])) : ws_action_error($result['error'], $result['field']);

        // The person's own status (people.php): their own session only, never
        // for another person; the API route answers their team devices
        // session and their own connection (api_person_status.php).
        case 'ws_person_status_save':
            $result = ws_person_status_save($viewer, $request);

            return $result['ok'] ? ws_action_ok(array('status' => $result['value'])) : ws_action_error($result['error'], $result['field']);

        // Whether Claude may be asked in a channel.
        case 'ws_channel_claude':
            $channel = ws_action_channel($viewer, $request, 'manage');

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $result = ws_claude_channel_set($viewer, $channel, !empty($request['allowed']));

            return $result['ok'] ? ws_action_ok() : ws_action_error($result['error']);

        // A task Claude proposed, opened or set aside by somebody in the channel.
        case 'ws_ai_draft_accept':
            $result = ws_claude_draft_accept($viewer, (int) ($request['draft_id'] ?? 0));

            return $result['ok'] ? ws_action_ok(array('task_id' => $result['task_id'])) : ws_action_error($result['error']);

        case 'ws_ai_draft_dismiss':
            $result = ws_claude_draft_dismiss($viewer, (int) ($request['draft_id'] ?? 0));

            return $result['ok'] ? ws_action_ok() : ws_action_error($result['error']);

        // A record change Claude proposed: applied by the person who asked,
        // with their own rights, or set aside.
        case 'ws_ai_change_apply':
            // choices: what the person set on the card (change_choices.php);
            // for_good: "Allow for good" was pressed (standing_leave.php).
            if (!empty($request['for_good'])) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/standing_leave.php');
                $result = ws_standing_allow($viewer, (int) ($request['change_id'] ?? 0), $request['choices'] ?? array());
            } else {
                $result = ws_change_apply($viewer, (int) ($request['change_id'] ?? 0), false, $request['choices'] ?? array());
            }

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            return ws_action_ok(array('decision_id' => $result['decision_id'], 'warnings' => $result['warnings'] ?? array(), 'bookings' => $result['bookings'] ?? null,
                'changed' => ws_action_changed(array((int) ($request['change_id'] ?? 0)))));

        // One press on a chain of changes (change_chain_apply.php): the next
        // step, the stopped one once more, the one left out, or the rest
        // left. The answer carries the chain as it stands after it, also
        // when the step was refused.
        case 'ws_ai_chain_step':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_apply.php');
            $result = ws_change_chain_act($viewer, (int) ($request['chain_id'] ?? 0), (string) ($request['do'] ?? ''), (int) ($request['position'] ?? 0), $request['choices'] ?? array(), is_bool($request['files'] ?? null) ? $request['files'] : null);
            $step = array_column((array) ($result['chain']['steps'] ?? array()), 'change_id', 'position')[(int) ($request['position'] ?? 0)] ?? 0;
            $said = ws_change_chain_said($result['chain']) + array('warnings' => $result['warnings'], 'changed' => ws_action_changed(array((int) $step)));

            return $result['ok'] ? ws_action_ok($said) : ws_action_error($result['error']) + $said;

        // The next slice of a bulk change being applied (bulk.php): the
        // screen of the person who applied it carries it on.
        case 'ws_ai_bulk_step':
            $change = db_item("SELECT requested_by FROM ws_ai_changes WHERE id = '" . (int) ($request['change_id'] ?? 0) . "' AND action = 'bulk'");

            if (!is_array($change) || ((int) $change['requested_by'] !== (int) $viewer['id'])) {
                return ws_action_error(lang('That proposal could not be found.'));
            }

            $step = ws_bulk_step((int) ($request['change_id'] ?? 0));

            return ws_action_ok($step + array('changed' => (($step['status'] ?? '') === 'applied') ? ws_action_changed(array((int) $request['change_id'])) : array()));

        // "Compare" on a card: the values whole, what differs marked.
        case 'ws_change_compare':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_difference.php');
            $result = ws_change_compare($viewer, (int) ($request['change_id'] ?? 0), is_string($request['keys'] ?? null) ? $request['keys'] : null);

            return $result['ok'] ? ws_action_ok(array_diff_key($result, array('ok' => 1, 'error' => 1))) : ws_action_error($result['error']);

        case 'ws_ai_change_dismiss':
            $result = ws_change_dismiss($viewer, (int) ($request['change_id'] ?? 0));

            return $result['ok'] ? ws_action_ok() : ws_action_error($result['error']);

        // The work card of an assistant's job (assist_card.php): Approve all
        // and Dismiss all decide each pending change the person may decide,
        // through the routes above; Stop leaves the records not reached for
        // the next run.
        case 'ws_assist_decide_all':
            $result = ws_assist_decide_all($viewer, (int) ($request['job_id'] ?? 0), ((string) ($request['decision'] ?? '') === 'apply') ? 'apply' : 'dismiss',
                isset($request['listed']) ? (string) $request['listed'] : null);

            return $result['ok'] ? ws_action_ok(array('done' => $result['done'], 'waiting' => $result['waiting'], 'left' => $result['left'], 'failed' => $result['failed'], 'nothing' => $result['nothing'], 'writing' => $result['writing'], 'refused' => $result['refused'], 'text' => $result['text'],
                'changed' => ws_action_changed(null, (int) ($request['job_id'] ?? 0)))) : ws_action_error($result['error']);

        case 'ws_assist_stop':
            $result = ws_assist_card_stop($viewer, (int) ($request['job_id'] ?? 0));

            return $result['ok'] ? ws_action_ok() : ws_action_error($result['error']);

        // A question of an assistant's job answered on its card by a choice,
        // a typed answer or "Leave it" (assist_answers.php).
        case 'ws_assist_answer':
            $result = ws_assist_answer($viewer, (int) ($request['job_id'] ?? 0), (int) ($request['item_id'] ?? 0), (string) ($request['answer'] ?? ''), !empty($request['leave']));

            return $result['ok'] ? ws_action_ok() : ws_action_error($result['error']);

        // The difference drawer of one proposal of an assistant's job, and
        // Edit in it: a person who may approve it types a value again
        // (assist_diff.php).
        case 'ws_assist_diff':
            $result = ws_assist_diff($viewer, (int) ($request['change_id'] ?? 0));

            return $result['ok'] ? ws_action_ok(array('job_id' => $result['job_id'], 'head' => $result['head'], 'body' => $result['body'], 'foot' => $result['foot'])) : ws_action_error($result['error']);

        case 'ws_assist_change_edit':
            $result = ws_assist_change_edit($viewer, (int) ($request['change_id'] ?? 0), (string) ($request['field'] ?? ''), (string) ($request['value'] ?? ''));

            return $result['ok'] ? ws_action_ok() : ws_action_error($result['error']);

        // Undo this run: every change an assistant's job applied that is
        // still open, undone newest first (assist_card.php).
        case 'ws_assist_undo_run':
            $result = ws_assist_undo_run($viewer, (int) ($request['job_id'] ?? 0));

            return $result['ok'] ? ws_action_ok(array('done' => $result['done'], 'failed' => $result['failed'], 'text' => $result['text'],
                'changed' => ws_action_changed(null, (int) ($request['job_id'] ?? 0)))) : ws_action_error($result['error']);

        // "Add to memory" on a done card: the rule offered goes into the
        // box's working notes (assist_notes.php).
        case 'ws_assist_rule_add':
            $result = ws_assist_notes_rule_add($viewer, (int) ($request['job_id'] ?? 0));

            return $result['ok'] ? ws_action_ok() : ws_action_error($result['error']);

        // A change an agent or an assistant's job applied at once, put back
        // by a member (agent_tiers.php).
        case 'ws_agent_change_undo':
            $result = ws_agent_change_undo($viewer, (int) ($request['change_id'] ?? 0));

            $said = array();

            // A step of a chain: its card as it stands after.
            if ($result['ok'] && pg_schema_has('ws_ai_changes', 'chain_id') && ($chain_id = (int) db_value("SELECT chain_id FROM ws_ai_changes WHERE id = '" . (int) $request['change_id'] . "'"))) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_card.php');
                $said = ws_change_chain_said(ws_change_chain_card($viewer, $chain_id));
            }

            return $result['ok'] ? ws_action_ok(array('decision_id' => $result['decision_id'], 'warnings' => $result['warnings'] ?? array(), 'bookings' => $result['bookings'] ?? null, 'changed' => ws_action_changed(array((int) $request['change_id']))) + $said) : ws_action_error($result['error']);

        // "Fix what is found" on an applied card in a channel.
        case 'ws_ai_found_fix':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_after_look.php');
            $result = ws_after_look_fix($viewer, (int) ($request['request_id'] ?? 0));

            return $result['ok'] ? ws_action_ok() : ws_action_error($result['error']);

        // A person's own account on an MCP server (mcp.php): connecting one
        // sends them to the service and back to the channel they were in, or
        // to the task whose drawer offered it.
        case 'ws_mcp_connect':
        case 'ws_mcp_disconnect_me':
            $server = ws_mcp_ready() ? ws_mcp_server((int) ($request['server_id'] ?? 0)) : null;

            if (!$server || ($server['auth_kind'] !== 'oauth')) {
                return ws_action_error(lang('That MCP server could not be found.'));
            }

            if ($action === 'ws_mcp_disconnect_me') {
                ws_mcp_person_disconnect($viewer, $server);

                return ws_action_ok();
            }

            $task = ((int) ($request['task_id'] ?? 0) > 0) ? ws_task((int) $request['task_id']) : null;

            if ($task && ws_can_see_task($viewer, $task)) {
                $return = 'workspace_tasks.php?task=' . (int) $task['id'] . '&mcp_connected=' . (int) $server['id'];
            } else {
                $channel = ws_channel((int) ($request['channel_id'] ?? 0));
                $channel_id = ($channel && ws_can_read_channel($viewer, $channel)) ? (int) $channel['id'] : 0;
                $return = 'workspace.php?' . (($channel_id > 0) ? 'channel=' . $channel_id . '&' : '') . 'mcp_connected=' . (int) $server['id'];
            }

            $start = ws_mcp_person_connect_start($viewer, $server, $return);

            return $start['ok'] ? ws_action_ok(array('url' => $start['url'])) : ws_action_error($start['error']);

        // A page change an answer proposes: written to the saved page by the
        // person who asked, taken back by whoever applied it, or set aside.
        case 'ws_ai_design_apply':
        case 'ws_ai_design_revert':
        case 'ws_ai_design_dismiss':
            if (!ws_design_ai()) {
                return ws_action_error(lang('Sorry, we could not accept your request.'));
            }

            // Whatever PHP reports while the page is written stays out of
            // the answer (pg_error_json_action()).
            $result = pg_error_json_action(function () use ($viewer, $action, $request) {
                return pg_design_ai_ws_action($viewer, substr($action, strlen('ws_ai_design_')), (int) ($request['proposal_id'] ?? 0));
            }, array('ok' => false, 'error' => pg_error_json_action_sentence()));

            return $result['ok'] ? ws_action_ok(array('said' => (string) ($result['said'] ?? ''))) : ws_action_error($result['error']);

        // Starts a run for what is queued, after a message asked Claude. Does
        // nothing when the queue is empty or a run is under way, so a second
        // call costs a query, never a second run.
        case 'ws_claude_kick':
            $dispatch = function_exists('ws_claude_dispatch') ? ws_claude_dispatch() : array('status' => 'idle');

            return ws_action_ok(array('status' => (string) $dispatch['status']));

        // Carries the requests to Pinegrap AI on: one model call, then back.
        // A call that finds the work under way on another screen returns at
        // once (ai.php).
        case 'ws_ai_kick':
            $kick = function_exists('ws_ai_kick') ? ws_ai_kick() : array('status' => 'idle');

            return ws_action_ok(array('status' => (string) $kick['status']));

        // The short answer under a reply of the viewer's own written while
        // the assistant works (assistant_channel_added.php).
        case 'ws_added_short':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_channel_added.php');
            $short = ws_channel_added_short($viewer, (int) ($request['message_id'] ?? 0));

            return ($short === null) ? ws_action_error(lang('That message could not be found.')) : ws_action_ok(array('short' => $short));

        // Writes out the voice messages waiting for a transcript, one call
        // to the service at most, for servers that cannot carry it on after
        // the upload's answer (voice.php). Another screen's call that finds
        // the work under way returns at once.
        case 'ws_voice_kick':
            return ws_action_ok(array('status' => function_exists('ws_voice_kick') ? (string) ws_voice_kick(1) : 'idle'));

        // Sends the oldest request waiting for an MCP agent and posts its
        // answer (mcp_agent.php). Another screen's call takes the next one.
        case 'ws_mcp_agent_kick':
            $kick = function_exists('ws_mcp_agent_kick') ? ws_mcp_agent_kick() : array('status' => 'idle');

            return ws_action_ok(array('status' => (string) $kick['status']));

        // Stops a request to an MCP agent that waits or runs, and the task
        // its agent works on (mcp_agent.php): the one who asked, or an
        // administrator.
        case 'ws_mcp_agent_cancel':
            $error = function_exists('ws_mcp_agent_cancel') ? ws_mcp_agent_cancel($viewer, (int) ($request['request_id'] ?? 0)) : lang('That request could not be found.');

            return ($error === '') ? ws_action_ok() : ws_action_error($error);

        // Right or Wrong on an agent's reply, or the mark taken back
        // (verdict ''): the asker and the channel's managers only
        // (agent_feedback.php).
        case 'ws_agent_feedback':
            $verdict = (string) ($request['verdict'] ?? '');
            $marked = ws_agent_feedback_mark($viewer, (int) ($request['message_id'] ?? 0), ($verdict === '') ? null : $verdict, (string) ($request['reason'] ?? ''));

            if (!$marked['ok']) {
                return ws_action_error($marked['error']);
            }

            return ws_action_ok(array('feedback' => array('verdict' => $verdict, 'reason' => ($verdict === '') ? '' : (string) ($marked['reason'] ?? ''))));

        // Whether Pinegrap AI may be asked in a channel.
        case 'ws_channel_ai':
            $channel = ws_action_channel($viewer, $request, 'manage');

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            if (!function_exists('ws_ai_channel_set')) {
                return ws_action_error(lang('Invalid request.'));
            }

            $result = ws_ai_channel_set($viewer, $channel, !empty($request['allowed']));

            return $result['ok'] ? ws_action_ok() : ws_action_error($result['error']);

        // Whether the voice messages of a channel are transcribed.
        case 'ws_channel_voice':
            $channel = ws_action_channel($viewer, $request, 'manage');

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            if (!function_exists('ws_voice_channel_set')) {
                return ws_action_error(lang('Invalid request.'));
            }

            $result = ws_voice_channel_set($viewer, $channel, !empty($request['allowed']));

            return $result['ok'] ? ws_action_ok() : ws_action_error($result['error']);

        case 'ws_channel_summary':
            $channel = ws_action_channel($viewer, $request, 'post');

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $result = ws_channel_set_summary($viewer, $channel, (string) ($request['summary'] ?? ''));

            return $result['ok'] ? ws_action_ok(array('channel' => ws_channel_detail($viewer, ws_channel($channel['id'])))) : ws_action_error($result['error']);

        // The conversation timeline of the tabs row and of Channel info
        // (conversation_timeline.php): every reader of the channel, the
        // current conversation only.
        case 'ws_conversation_timeline':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/conversation_timeline.php');

            return ws_action_ok(array('timeline' => ws_conversation_timeline($viewer, $channel)));

        case 'ws_channel_decisions':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            // An agent channel's tab may ask for every agent channel's
            // decisions (scope=agents), each named by its channel.
            $scope = ws_agent_channel_scope($request['scope'] ?? '');
            $readable = (ws_agent_channel_is($channel) && ($scope === 'agents')) ? ws_agent_channel_readable($viewer) : array();
            $ids = ws_agent_channel_decision_ids($channel, $readable, $scope);

            $page = ws_channel_decisions_page($viewer, $channel['id'], $ids, (int) ($request['from'] ?? 0));

            return ws_action_ok(array(
                'messages' => ws_agent_channel_decision_names($page['messages'], $channel['id'], $readable),
                'more'     => $page['more'],
                'next'     => $page['next'],
                'scope'    => (count($ids) > 1) ? 'agents' : 'channel',
            ));

        // The Memory screen (channel_memory_panel.php): the general memory
        // (general=1), the viewer's own (mine=1) or a channel's.
        case 'ws_memory_list':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_memory_panel.php');

            return ws_memory_panel_list($viewer, $request);

        case 'ws_memory_save':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_memory_panel.php');

            return ws_memory_panel_save($viewer, $request);

        // "Use my memory", for the viewer's own memory alone.
        case 'ws_memory_use':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_my_memory.php');
            $kept = ws_my_memory_keep($viewer, !empty($request['on']));

            return ($kept === null) ? ws_action_error(lang('That could not be saved.')) : ws_action_ok(array('on' => $kept));

        case 'ws_memory_delete':
            $row = ws_memory_row((int) ($request['id'] ?? 0));

            if (!$row || !ws_memory_can_read($viewer, $row)) {
                return ws_action_error(lang('That memory entry could not be found.'));
            }

            $result = ws_memory_delete($viewer, $row);

            return $result['ok'] ? ws_action_ok() : ws_action_error($result['error']);

        // A channel's record moved to the general memory (GM2's check).
        case 'ws_memory_move':
            $row = ws_memory_row((int) ($request['id'] ?? 0));

            if (!$row || !ws_memory_can_read($viewer, $row)) {
                return ws_action_error(lang('That memory entry could not be found.'));
            }

            $check = ws_memory_move_check($viewer, $row);

            if (!$check['ok']) {
                return ws_action_error($check['error']);
            }

            ws_memory_move_general($row, 'user', $viewer['id']);

            return ws_action_ok(array('entry' => ws_memory_present(ws_memory_row($row['id']))));

        case 'ws_channel_files':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            // A page at a time: before is where the last page ended.
            return ws_action_ok(ws_channel_files_page($viewer, $channel['id'], (int) ($request['before'] ?? 0)));

        case 'ws_channel_notes':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            // The Notes tab: a page at a time, the latest change first; after
            // and after_id are where the last page ended.
            $after = ((int) ($request['after_id'] ?? 0) > 0)
                ? array('group' => 0, 'updated_at' => (int) ($request['after'] ?? 0), 'id' => (int) $request['after_id'])
                : null;
            $page = ws_note_channel_page($viewer, $channel, array(
                'search' => (string) ($request['q'] ?? ''),
                'after'  => $after,
                'limit'  => 50,
            ));

            return ws_action_ok(array(
                'notes'    => $page['rows'],
                'total'    => (int) $page['total'],
                'after'    => ($page['next'] !== null) ? (int) $page['next']['updated_at'] : 0,
                'after_id' => ($page['next'] !== null) ? (int) $page['next']['id'] : 0,
            ));

        case 'ws_channel_tasks':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            // The stamp the Tasks tab compares its look's with (ws_sync),
            // read before the tasks: a change between the two is seen.
            $stamp = !empty($request['stamp']) ? array('stamp' => ws_channel_board_stamp($channel)) : array();

            // after is where the batch before ended.
            return ws_action_ok($stamp + ws_channel_board_list($viewer, $channel, array(
                'status'   => (string) ($request['status'] ?? 'all'),
                'q'        => trim((string) ($request['q'] ?? '')),
                'priority' => (string) ($request['priority'] ?? ''),
                'person'   => (int) ($request['person'] ?? 0),
                'mine'     => !empty($request['mine']),
                'label'    => (int) ($request['label'] ?? 0),
                'field'    => (int) ($request['field'] ?? 0),
                'field_value' => (string) ($request['field_value'] ?? ''),
                'figure'   => (string) ($request['figure'] ?? ''),
                'after'    => (string) ($request['after'] ?? ''),
                // The day My Tasks calls today.
                'today'    => ws_task_reader_today(),
            )));

        case 'ws_search':
            return ws_action_ok(array('messages' => ws_message_search($viewer, (string) ($request['q'] ?? ''), (int) ($request['channel_id'] ?? 0))));

        // The search box of every workspace screen (palette.php): channel_id
        // keeps it to one channel, here is the channel open on the screen.
        case 'ws_palette':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/palette.php');

            return ws_action_ok(ws_palette_search($viewer, (string) ($request['q'] ?? ''), array(
                'channel_id' => (int) ($request['channel_id'] ?? 0),
                'here'       => (int) ($request['here'] ?? 0),
                'types'      => is_array($request['types'] ?? null) ? $request['types'] : array(),
                'limit'      => (int) ($request['limit'] ?? WS_PALETTE_LIMIT),
            )));

        // A channel's tasks, decisions and files as a board
        // (channel_board.php).
        case 'ws_channel_board':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            if (!ws_channel_board_available($channel)) {
                return ws_action_error(lang('This channel has no board.'));
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_board_rules.php');

            // Whether the toolbar offers "Automations" (channel_board_rules.php)
            // and the board's share link in its "⋯" menu (share_links_board.php).
            return ws_action_ok(array('automations' => ws_board_rules_gate($viewer, $channel), 'share' => ws_share_link_board_menu($viewer, $channel)) + ws_channel_board($viewer, $channel, array(
                'group_by'  => (string) ($request['group_by'] ?? 'status'),
                'priority'  => (string) ($request['priority'] ?? ''),
                'person'    => (int) ($request['person'] ?? 0),
                'mine'      => !empty($request['mine']),
                'q'         => (string) ($request['q'] ?? ''),
                'label'     => (int) ($request['label'] ?? 0),
                'field'     => (int) ($request['field'] ?? 0),
                'field_value' => (string) ($request['field_value'] ?? ''),
                'cancelled' => !empty($request['cancelled']),
                'done_all'  => !empty($request['done_all']),
                'figure'    => (string) ($request['figure'] ?? ''),
                'figures_only' => !empty($request['figures_only']),
                'rows'      => is_array($request['rows'] ?? null) ? $request['rows'] : array(),
                // The day My Tasks calls today.
                'today'     => ws_task_reader_today(),
            )));

        case 'ws_command_suggest':
            $channel = ws_action_channel($viewer, $request, 'post');

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

            return ws_action_ok(ws_command_suggest($viewer, $channel, (string) ($request['body'] ?? '')));

        case 'ws_ref_search':
            $only = is_array($request['types'] ?? null) ? array_values(array_map('strval', $request['types'])) : null;

            // The # list's words with no kind: every kind's own matches,
            // drawn under its label (ws_ref_search_grouped()).
            if (((string) ($request['type'] ?? '') === 'all') && ((int) ($request['per'] ?? 0) > 0) && ($only === null)) {
                return ws_action_ok(array('items' => ws_ref_search_grouped($viewer, (string) ($request['q'] ?? ''), (int) $request['per'])));
            }

            return ws_action_ok(array('items' => ws_ref_search($viewer, (string) ($request['type'] ?? ''), (string) ($request['q'] ?? ''), 8, $only)));

        case 'ws_record_refs':
            $type = (string) ($request['type'] ?? '');

            if (!in_array($type, ws_record_type_keys(), true)) {
                return ws_action_error(lang('Invalid request.'));
            }

            $refs = ws_record_refs($viewer, $type, (int) ($request['id'] ?? 0));

            // The channels this person could share the record in.
            $refs['post_channels'] = array();

            foreach (ws_channels_for($viewer, false, WS_SIDE_UNREAD_CAP) as $channel) {
                if ($channel['joined'] || ($channel['kind'] === 'public')) {
                    $refs['post_channels'][] = array('id' => $channel['id'], 'name' => $channel['name'], 'kind' => $channel['kind']);
                }
            }

            return ws_action_ok($refs);

        // A record's fields, edited by the person from the drawer with no
        // assistant in between (quick_edit.php). No id: the empty form of a
        // new record, the drawer's new mode.
        case 'ws_record_fields':
            $type = (string) ($request['type'] ?? '');
            $id = (int) ($request['id'] ?? 0);
            $fields = ($id === 0) ? ws_quick_create_fields($viewer, $type) : ws_quick_edit_fields($viewer, $type, $id);

            if (!$fields['ok']) {
                $error = ws_action_error($fields['error']);
                $error['code'] = $fields['code'];

                return $error;
            }

            return ws_action_ok($fields);

        case 'ws_record_fields_save':
            $saved = ws_quick_edit_save(
                $viewer,
                (string) ($request['type'] ?? ''),
                (int) ($request['id'] ?? 0),
                is_array($request['fields'] ?? null) ? $request['fields'] : array(),
                is_array($request['from'] ?? null) ? $request['from'] : array(),
                (int) ($request['channel_id'] ?? 0),
                !empty($request['decision'])
            );

            if (!$saved['ok']) {
                $error = ws_action_error($saved['error']);
                $error['stale'] = $saved['stale'];

                return $error;
            }

            return ws_action_ok(array('lines' => $saved['lines'], 'warnings' => $saved['warnings'], 'decision_id' => $saved['decision_id'], 'off_sale' => $saved['off_sale']));

        // A new product or product group from the drawer's new mode
        // (quick_edit.php): off sale unless ticked, kept as an applied
        // create, and as a decision in the channel when asked.
        case 'ws_record_create':
            $created = ws_quick_create_save(
                $viewer,
                (string) ($request['type'] ?? ''),
                is_array($request['fields'] ?? null) ? $request['fields'] : array(),
                (int) ($request['channel_id'] ?? 0),
                !empty($request['decision'])
            );

            if (!$created['ok']) {
                return ws_action_error($created['error']);
            }

            return ws_action_ok(array(
                'id'          => $created['id'],
                'name'        => $created['name'],
                'tag'         => $created['tag'],
                'lines'       => $created['lines'],
                'decision_id' => $created['decision_id'],
                'warnings'    => $created['warnings'],
            ));

        // "Delete" in a task's menu puts it in the bin (ws_task_bin.php);
        // the toast's "Undo" and "Restore" in "Deleted tasks" bring it back;
        // "Delete for good" in that view's row menu ends it at once.
        case 'ws_task_delete':
            $task = ws_task((int) ($request['task_id'] ?? 0));

            // "ask": what the question before it says of the repeat; nothing
            // is deleted.
            if (!empty($request['ask'])) {
                $check = ws_task_delete_check($viewer, $task);

                return $check['ok']
                    ? ws_action_ok(array('repeat' => ws_task_bin_repeat_line($task['id'], ((int) ($task['recurrence_id'] ?? 0) > 0) ? ws_recurrence($task['recurrence_id']) : null)))
                    : ws_action_error($check['error']);
            }

            $result = ws_task_delete($viewer, $task);

            return $result['ok'] ? ws_action_ok(array('task_id' => (int) $request['task_id'], 'days' => ws_task_bin_days())) : ws_action_error($result['error']);

        case 'ws_task_restore':
        case 'ws_task_purge':
            $task = ws_task_binned((int) ($request['task_id'] ?? 0));
            $result = ($action === 'ws_task_purge') ? ws_task_purge($viewer, $task) : ws_task_restore($viewer, $task);

            return $result['ok'] ? ws_action_ok(array('task_id' => (int) $request['task_id'])) : ws_action_error($result['error']);

        case 'ws_task_bin':
            $channel_id = (int) ($request['channel_id'] ?? 0);

            if ($channel_id > 0) {
                $channel = ws_action_channel($viewer, $request);

                if (!is_array($channel)) {
                    return ws_action_error($channel);
                }
            }

            return ws_action_ok(array('tasks' => ws_task_bin_list($viewer, $channel_id), 'days' => ws_task_bin_days()));

        case 'ws_task_duplicate':
            // "Duplicate" in a task's menu: the values "New task" opens with.
            // Nothing is written here; ws_task_save makes the copy.
            $task = ws_task((int) ($request['task_id'] ?? 0));

            if (!$task || !ws_can_see_task($viewer, $task)) {
                return ws_action_error(lang('That task could not be found.'));
            }

            $labels = array();

            if (function_exists('ws_task_labels_map')) {
                foreach ((array) (ws_task_labels_map(array((int) $task['id']))[(int) $task['id']] ?? array()) as $label) {
                    $labels[] = is_array($label) ? (int) ($label['id'] ?? 0) : (int) $label;
                }
            }

            $description = ws_recurrence_description($task);

            return ws_action_ok(array('defaults' => ws_task_duplicate_defaults(
                $task,
                $description,
                ws_task_assignees_map(array((int) $task['id']))[(int) $task['id']] ?? array(),
                $labels,
                ws_refs_resolve($viewer, ws_tokens($description)),
                ws_task_field_values($task)
            )));

        case 'ws_task_get':
            $task = ws_task((int) ($request['task_id'] ?? 0));

            if (!$task || !ws_can_see_task($viewer, $task)) {
                return ws_action_error(lang('That task could not be found.'));
            }

            // Open in front of the person: what the inbox said about it is
            // read, and the My Tasks cell's count comes back
            // (notice_places.php).
            ws_inbox_mark_task_read($viewer['id'], $task['id']);

            $cell = ws_notice_cell_count($viewer, 'tasks');

            return ws_action_ok(array('task' => ws_task_detail($viewer, $task), 'cell_notices' => $cell, 'menu_notices' => ws_notice_menu_count($viewer, $cell)));

        // "Use as cover" in the task drawer's "Files" (ws_task_files.php):
        // the pressed picture, or none when it was the cover shown. With
        // restore, the value given is stored as it is (a tagged picture, 0
        // or -1), as POST /workspace/tasks/{id}/cover stores it: the Board's
        // "Undo" after a file dropped on a card puts back the choice held.
        case 'ws_task_cover':
            $task = ws_task((int) ($request['task_id'] ?? 0));

            if (!$task || !ws_can_see_task($viewer, $task)) {
                return ws_action_error(lang('That task could not be found.'));
            }

            $result = !empty($request['restore'])
                ? ws_task_cover_restore($viewer, $task, (int) ($request['file_id'] ?? 0))
                : ws_task_cover_set($viewer, $task, (int) ($request['file_id'] ?? 0));

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            return ws_action_ok(array('task' => ws_task_detail($viewer, ws_task($task['id']))));

        // Task labels (labels.php): the labels offered on a channel's tasks
        // with what the person may make, a label made, changed or moved to
        // the archive from the drawer's "Labels" picker, and a task's labels
        // set as a whole (labels) or moved by the Board's "By label" (add,
        // remove).
        case 'ws_labels':
            return ws_action_ok(ws_labels_panel_list($viewer, (int) ($request['channel_id'] ?? 0)));

        case 'ws_label_save':
        case 'ws_label_archive':
            $label = null;

            if ((int) ($request['label_id'] ?? 0) > 0) {
                $label = ws_label((int) $request['label_id']);

                if (!$label || !ws_label_can_read($viewer, (int) $label['channel_id'])) {
                    return ws_action_error(lang('That label could not be found.'));
                }
            }

            if ($action === 'ws_label_archive') {
                if (!$label) {
                    return ws_action_error(lang('That label could not be found.'));
                }

                $result = ws_label_archive($viewer, $label, empty($request['restore']));
            } else {
                $data = array();

                foreach (array('name', 'tone') as $field) {
                    if (array_key_exists($field, $request)) {
                        $data[$field] = (string) $request[$field];
                    }
                }

                $result = ws_label_save($viewer, $data, $label, (($request['scope'] ?? '') === 'team') ? 0 : (int) ($request['channel_id'] ?? 0));
            }

            if (!$result['ok']) {
                return ws_action_error(ws_label_error_text($result['error'], $result['channel_id']), $result['field']);
            }

            $saved = ws_label((int) ($result['id'] ?? $label['id']));

            return ws_action_ok(array('label' => $saved ? ws_label_present($saved, $viewer) : null));

        case 'ws_task_labels':
            $task = ws_task((int) ($request['task_id'] ?? 0));

            if (!$task || !ws_can_see_task($viewer, $task)) {
                return ws_action_error(lang('That task could not be found.'));
            }

            $ids = array_key_exists('labels', $request)
                ? (is_array($request['labels']) ? $request['labels'] : array())
                : ws_task_labels_moved(ws_task_label_ids($task['id']), (int) ($request['add'] ?? 0), (int) ($request['remove'] ?? 0));
            $result = ws_task_update($viewer, $task, array('labels' => $ids));

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            $task = ws_task($task['id']);

            return ws_action_ok(array('task' => ws_task_brief_reader($task)));

        case 'ws_task_check':
            $fields = ws_action_task_fields($request);
            $task = array(
                'id'               => (int) ($request['task_id'] ?? 0),
                'start_date'       => ws_date_or_null($fields['start_date'] ?? '') ?: null,
                'due_date'         => ws_date_or_null($fields['due_date'] ?? '') ?: null,
                'estimate_minutes' => (int) ($fields['estimate_minutes'] ?? 0),
                'department_id'    => (int) ($fields['department_id'] ?? 0),
                'title'            => (string) ($fields['title'] ?? ''),
            );

            // A repeat gives a task with no date its day.
            if (isset($request['recurrence']) && function_exists('ws_recurrence_task_after')) {
                $task = ws_recurrence_task_after($task, $request['recurrence'], ($task['id'] > 0) ? ws_task($task['id']) : null);
            }

            return ws_action_ok(array('check' => ws_task_handover($viewer, $task, $fields['assignees'] ?? array())));

        case 'ws_task_save':
            $task_id = (int) ($request['task_id'] ?? 0);
            $current = ($task_id > 0) ? ws_task($task_id) : null;

            if (($task_id > 0) && (!$current || !ws_can_see_task($viewer, $current))) {
                return ws_action_error(lang('That task could not be found.'));
            }

            // Only what the person changed on the form is written.
            if ($current) {
                $request = ws_task_form_request($request, ws_task_assignee_ids($task_id), ws_task_form_refs($task_id));
            }

            $fields = ws_action_task_fields($request);

            // Files just posted for the task: their tags go at the end of the
            // description as it is stored now, so words somebody changed
            // while the files were on their way stay.
            if ($current && isset($request['add_files'])) {
                $fields = array('description' => ws_task_files_tagged($current['description'], $request['add_files']));

                if (mb_strlen($fields['description']) > 8000) {
                    return ws_action_error(lang('The description is full: the file\'s tag does not fit.'), 'description');
                }
            }

            // Files whose tags were taken out of the description leave the
            // records the form still holds.
            if ($current && !empty($request['files_out']) && isset($fields['refs']) && ws_task_work_ready()) {
                $fields['refs'] = ws_task_refs_without_files($fields['refs'], $request['files_out'], (array) db_values("SELECT body FROM ws_task_notes
                    WHERE task_id = '" . $task_id . "' AND deleted_at = 0 AND body LIKE '%<#file:%'"));
            }

            // The repeat is checked before anything is written, and set once
            // the task is saved (ws_recurrence_save()).
            $recurrence = (array_key_exists('recurrence', $request) && function_exists('ws_recurrence_validate'))
                ? $request['recurrence'] : null;

            if ($recurrence !== null) {
                $recurrence_check = ws_recurrence_validate($recurrence);

                if (!$recurrence_check['ok']) {
                    return ws_action_error($recurrence_check['error'], $recurrence_check['field']);
                }
            }

            // New task's channel field values (its part "Fields"), checked
            // before anything is written; a refusal is said under the
            // field's control ('tf-<id>').
            $field_values = array();

            if (!$current && isset($request['field_values']) && ((int) ($fields['channel_id'] ?? 0) > 0) && ws_task_fields_ready()) {
                $field_check = ws_task_field_new_check((int) $fields['channel_id'], (string) $request['field_values']);

                if (!$field_check['ok']) {
                    return ws_action_error($field_check['error'], $field_check['key']);
                }

                $field_values = $field_check['values'];
            }

            // What the task would look like after the save, for the check.
            $after = array(
                'id'               => $task_id,
                'start_date'       => array_key_exists('start_date', $fields) ? (ws_date_or_null($fields['start_date']) ?: null) : ($current['start_date'] ?? null),
                'due_date'         => array_key_exists('due_date', $fields) ? (ws_date_or_null($fields['due_date']) ?: null) : ($current['due_date'] ?? null),
                'estimate_minutes' => array_key_exists('estimate_minutes', $fields) ? (int) $fields['estimate_minutes'] : (int) ($current['estimate_minutes'] ?? 0),
                'department_id'    => array_key_exists('department_id', $fields) ? (int) $fields['department_id'] : (int) ($current['department_id'] ?? 0),
                'title'            => (string) ($fields['title'] ?? ($current['title'] ?? '')),
                'status'           => (string) ($fields['status'] ?? ($current['status'] ?? 'todo')),
            );

            // A repeat gives a task with no date its day.
            if ($recurrence !== null) {
                $after = ws_recurrence_task_after($after, $recurrence, $current);
            }

            $people = array_key_exists('assignees', $fields) ? $fields['assignees'] : ($current ? ws_task_assignee_ids($task_id) : array());
            $check = ws_task_handover($viewer, $after, $people);

            if (empty($request['force']) && !empty($check['items'])) {
                return ws_action_ok(array('needs_confirm' => true, 'check' => $check));
            }

            if ($check['refusal'] !== '') {
                return ws_action_error($check['refusal']);
            }

            if ($current) {
                $result = ws_task_update($viewer, $current, $fields);

                // The task as it was goes along: a due date moved on the
                // newest copy moves its series.
                if ($result['ok'] && ($recurrence !== null)) {
                    $repeat = ws_recurrence_save($viewer, ws_task($task_id), $recurrence, $current);

                    if (!$repeat['ok']) {
                        return ws_action_error($repeat['error'], $repeat['field']);
                    }
                }

                // Whether every copy of the series is reminded (reminders.php);
                // a reminder that went with the due date stays off.
                if ($result['ok'] && empty($result['reminder_cleared']) && array_key_exists('remind_each', $request) && function_exists('ws_task_reminder_series_set')) {
                    ws_task_reminder_series_set($task_id, !empty($request['remind_each']));
                }

                return $result['ok'] ? ws_action_ok(array('task_id' => $task_id, 'reminder_cleared' => !empty($result['reminder_cleared']))) : ws_action_error($result['error'], $result['field']);
            }

            $result = ws_task_create($viewer, $fields);

            if (!$result['ok']) {
                return ws_action_error($result['error'], $result['field']);
            }

            // The values go in on the task's own write path, as the task
            // drawer's part "Fields" writes them (ws_task_update()). They
            // were checked above: the task is made either way, so a second
            // press never makes it twice.
            $made = empty($field_values) ? null : ws_task($result['task_id']);

            if (is_array($made)) {
                ws_task_update($viewer, $made, array('fields' => $field_values));
            }

            // A duplicate wears its source's chosen cover, or none, while
            // its description still tags that picture (ws_task_duplicate_cover()).
            if (array_key_exists('cover_file_id', $request) && ws_task_cover_ready()) {
                $cover = ws_task_duplicate_cover($request['cover_file_id'], (string) ($fields['description'] ?? ''));

                if ($cover !== 0) {
                    db("UPDATE ws_tasks SET cover_file_id = '" . (int) $cover . "' WHERE id = '" . (int) $result['task_id'] . "'");
                }
            }

            if ($recurrence !== null) {
                $repeat = ws_recurrence_save($viewer, ws_task($result['task_id']), $recurrence);

                if (!$repeat['ok']) {
                    return ws_action_error($repeat['error'], $repeat['field']);
                }
            }

            if (array_key_exists('remind_each', $request) && function_exists('ws_task_reminder_series_set')) {
                ws_task_reminder_series_set($result['task_id'], !empty($request['remind_each']));
            }

            // Made from a channel's task tab or from a record's drawer: the
            // channel gets the card. A checklist that became the task gets it
            // as a reply, under the list.
            $channel_id = (int) ($fields['channel_id'] ?? 0);

            if ($channel_id > 0) {
                $channel = ws_channel($channel_id);
                $thread_id = (int) ($request['thread_id'] ?? 0);

                // Made in a discussion of that channel: the card is posted in
                // the discussion, and ws_thread_copy_sync() writes its copy
                // into the channel and makes the copy the task's message.
                if (($thread_id > 0) && function_exists('ws_channel_is_thread')) {
                    $thread = ws_channel($thread_id);

                    if (ws_channel_is_thread($thread) && (ws_thread_parent_id($thread) === $channel_id) && ws_can_post_channel($viewer, $thread)) {
                        $channel = $thread;
                    }
                }

                $list_id = (int) ($fields['checklist_message_id'] ?? 0);
                $parent_id = (($list_id > 0) && is_array($channel) && ((int) db_value("SELECT channel_id FROM ws_messages WHERE id = '" . $list_id . "'") === (int) $channel['id'])) ? $list_id : 0;
                $sent = ws_message_send($viewer, $channel, '', array('kind' => 'task', 'task_id' => $result['task_id'], 'parent_id' => $parent_id));

                // In a discussion the task's message is the channel's copy
                // of the card (threads.php), which outlives the discussion.
                if ($sent['ok'] && !ws_channel_is_thread($channel)) {
                    db("UPDATE ws_tasks SET source_message_id = '" . (int) $sent['message_id'] . "' WHERE id = '" . (int) $result['task_id'] . "'");
                }

                // Its card written: the task's tags may wake (agent channels).
                $made = ws_task($result['task_id']);
                ws_task_ask_tags($viewer, $made, '', ws_task_tag_text($made));
            }

            return ws_action_ok(array('task_id' => $result['task_id']));

        // A tick on a task's own checklist (its description's items).
        case 'ws_task_tick':
            $task = ws_task((int) ($request['task_id'] ?? 0));

            if (!$task || !ws_can_see_task($viewer, $task)) {
                return ws_action_error(lang('That task could not be found.'));
            }

            $result = ws_task_check_set($viewer, $task, ws_checklist_item_now((string) $task['description'], (int) ($request['item'] ?? -1), (string) ($request['mark'] ?? '')), !empty($request['checked']));

            return $result['ok'] ? ws_action_ok(array('task' => ws_task_detail($viewer, ws_task($task['id'])))) : ws_action_error($result['error']);

        // One more item at the end of the task's own checklist.
        case 'ws_task_item_add':
            $task = ws_task((int) ($request['task_id'] ?? 0));

            if (!$task || !ws_can_see_task($viewer, $task)) {
                return ws_action_error(lang('That task could not be found.'));
            }

            $result = ws_task_item_add($viewer, $task, (string) ($request['text'] ?? ''));

            return $result['ok'] ? ws_action_ok(array('task' => ws_task_detail($viewer, ws_task($task['id'])))) : ws_action_error($result['error'], 'text');

        // One item of the task's own checklist made a sub-task (subtasks.php).
        case 'ws_task_item_task':
            $task = ws_task((int) ($request['task_id'] ?? 0));

            if (!$task || !ws_can_see_task($viewer, $task)) {
                return ws_action_error(lang('That task could not be found.'));
            }

            $result = ws_subtask_create($viewer, $task, ws_checklist_item_now((string) $task['description'], (int) ($request['item'] ?? -1), (string) ($request['mark'] ?? '')));

            return $result['ok'] ? ws_action_ok(array('task' => ws_task_detail($viewer, ws_task($task['id'])), 'task_id' => $result['task_id'])) : ws_action_error($result['error']);

        case 'ws_task_note_add':
            $task = ws_task((int) ($request['task_id'] ?? 0));

            if (!$task || !ws_can_see_task($viewer, $task)) {
                return ws_action_error(lang('That task could not be found.'));
            }

            $result = ws_task_note_add($viewer, $task, (string) ($request['body'] ?? ''));

            // notice: the assistant the note called could not be asked.
            return $result['ok']
                ? ws_action_ok(array('task' => ws_task_detail($viewer, ws_task($task['id'])), 'notice' => (string) ($result['notice'] ?? '')))
                : ws_action_error($result['error'], 'body');

        // A task handed to an assistant or written to again, its part of the
        // drawer read while a run is under way, a run stopped and the task
        // taken back (includes/workspace/delegation.php).
        case 'ws_task_delegate':
        case 'ws_task_delegation':
        case 'ws_task_delegation_stop':
            $task = ws_task((int) ($request['task_id'] ?? 0));

            if (!$task || !ws_can_see_task($viewer, $task) || !function_exists('ws_delegation_ready') || !ws_delegation_ready()) {
                return ws_action_error(lang('That task could not be found.'));
            }

            if ($action === 'ws_task_delegation') {
                return ws_action_ok(array('delegation' => ws_task_delegation_detail($viewer, $task)));
            }

            if ($action === 'ws_task_delegation_stop') {
                $result = ws_task_delegation_stop($viewer, $task, !empty($request['undelegate']));

                return $result['ok'] ? ws_action_ok(array('task' => ws_task_detail($viewer, ws_task($task['id'])))) : ws_action_error($result['error']);
            }

            $agent = (string) ($request['agent'] ?? '');
            $result = ws_task_delegate($viewer, $task, $agent, (string) ($request['text'] ?? ''));

            if (!$result['ok']) {
                return ws_action_error($result['error'], 'text');
            }

            ws_task_delegation_start($agent);

            return ws_action_ok(array('task' => ws_task_detail($viewer, ws_task($task['id'])), 'request_id' => (int) $result['request_id']));

        case 'ws_task_note_edit':
        case 'ws_task_note_delete':
            $note = ws_task_note((int) ($request['note_id'] ?? 0));
            $task = $note ? ws_task($note['task_id']) : null;

            if (!$note || ((int) $note['deleted_at'] > 0) || !$task || !ws_can_see_task($viewer, $task)) {
                return ws_action_error(lang('That note could not be found.'));
            }

            $result = ($action === 'ws_task_note_edit')
                ? ws_task_note_edit($viewer, $task, $note, (string) ($request['body'] ?? ''))
                : ws_task_note_delete($viewer, $task, $note);

            return $result['ok'] ? ws_action_ok(array('task' => ws_task_detail($viewer, ws_task($task['id'])))) : ws_action_error($result['error'], 'body');

        case 'ws_task_recurrence_end':
            // Completing a repeating task for good, or only stopping its
            // copies (includes/workspace/recurrence.php).
            $task = ws_task((int) ($request['task_id'] ?? 0));

            if (!$task || !ws_can_see_task($viewer, $task) || !function_exists('ws_recurrence_end')) {
                return ws_action_error(lang('That task could not be found.'));
            }

            $result = ws_recurrence_end($viewer, $task, ((string) ($request['mode'] ?? '') === 'complete') ? 'complete' : 'stop');

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            return ws_action_ok(array('task' => ws_task_detail($viewer, ws_task($task['id']))));

        // The time spent on a task (includes/workspace/task_time.php): the
        // timer, time written by hand, a row deleted.
        case 'ws_task_time_start':
        case 'ws_task_time_add':
            $task = ws_task((int) ($request['task_id'] ?? 0));

            if (!$task || !ws_can_see_task($viewer, $task)) {
                return ws_action_error(lang('That task could not be found.'));
            }

            if ($action === 'ws_task_time_start') {
                $result = ws_task_time_start($viewer, $task);
                $result['field'] = '';
            } else {
                $result = ws_task_time_add($viewer, $task, array(
                    'text'      => (string) ($request['text'] ?? ''),
                    'worked_on' => (string) ($request['worked_on'] ?? ''),
                    'note'      => (string) ($request['note'] ?? ''),
                    'billable'  => !empty($request['billable']),
                    'user_id'   => (int) ($request['user_id'] ?? 0),
                ));
            }

            if (!$result['ok']) {
                return ws_action_error($result['error'], $result['field']);
            }

            return ws_action_ok(array(
                'stopped' => (string) ($result['stopped'] ?? ''),
                'time'    => ws_task_time_detail($viewer, ws_task($task['id']), ws_task_assignee_ids($task['id'])),
            ));

        case 'ws_task_time_stop':
            // A page that can ask sends ask, and the typed answer with it.
            $result = ws_task_time_stop($viewer, (int) ($request['task_id'] ?? 0), !empty($request['ask']) ? (string) ($request['text'] ?? '') : null);

            if (!$result['ok']) {
                return ws_action_error($result['error'], $result['field']);
            }

            if ($result['ask'] !== null) {
                return ws_action_ok(array('ask' => $result['ask']));
            }

            $task = ws_task((int) ($request['task_id'] ?? 0) ?: $result['task_id']);

            return ws_action_ok(array(
                'minutes' => $result['minutes'],
                'time'    => ($task && ws_can_see_task($viewer, $task)) ? ws_task_time_detail($viewer, $task, ws_task_assignee_ids($task['id'])) : null,
            ));

        // A row changed in place from the task's time list, through the
        // same check as the API's update route, or deleted.
        case 'ws_task_time_update':
        case 'ws_task_time_delete':
            $entry = ws_task_time_ready() ? ws_task_time_entry((int) ($request['entry_id'] ?? 0)) : null;
            $task = $entry ? ws_task($entry['task_id']) : null;

            if (!$entry || !$task || !ws_can_see_task($viewer, $task)) {
                return ws_action_error(lang('That time entry could not be found.'));
            }

            if ($action === 'ws_task_time_update') {
                $result = ws_task_time_update($viewer, $entry, ws_task_time_panel_changes($request));

                if (!$result['ok']) {
                    return ws_action_error($result['error'], $result['field']);
                }
            } else {
                $result = ws_task_time_delete($viewer, $entry);

                if (!$result['ok']) {
                    return ws_action_error($result['error']);
                }
            }

            return ws_action_ok(array('time' => ws_task_time_detail($viewer, $task, ws_task_assignee_ids($task['id']))));

        // The time on a channel's tasks, for its Summary tab; the invoice
        // draft made of it, and the tie to a draft undone (staff).
        case 'ws_task_time_channel':
        case 'ws_task_time_invoice':
        case 'ws_task_time_unlink':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            if ($action === 'ws_task_time_invoice') {
                $result = ws_task_time_invoice($viewer, $user, $channel, array(
                    'from'     => (string) ($request['from'] ?? ''),
                    'to'       => (string) ($request['to'] ?? ''),
                    'rate'     => (string) ($request['rate'] ?? ''),
                    'rates'    => is_array($request['rates'] ?? null) ? $request['rates'] : (array) json_decode((string) ($request['rates'] ?? ''), true),
                    'tax_rate' => (string) ($request['tax_rate'] ?? ''),
                ));

                if (!$result['ok']) {
                    return ws_action_error($result['error'], $result['field']);
                }

                return ws_action_ok(array(
                    'invoice_id' => $result['invoice_id'],
                    'entries'    => $result['entries'],
                    'url'        => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice_draft.php?id=' . (int) $result['invoice_id'],
                    'card'       => ws_task_time_channel($viewer, $user, $channel),
                ));
            }

            if ($action === 'ws_task_time_unlink') {
                $result = ws_task_time_unlink($viewer, $channel, (int) ($request['invoice_id'] ?? 0));

                if (!$result['ok']) {
                    return ws_action_error($result['error']);
                }
            }

            // The draft form asks whose time its days hold.
            if (($action === 'ws_task_time_channel') && !empty($request['people'])) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_time_rates.php');

                return ws_action_ok(ws_task_time_can_invoice($viewer, $user, $channel)
                    ? ws_task_time_invoice_people($channel, (string) ($request['from'] ?? ''), (string) ($request['to'] ?? '')) : array('people' => array()));
            }

            return ws_action_ok(array('card' => ws_task_time_channel($viewer, $user, $channel)));

        // The stored hourly rates of a channel, and a person's own (time_rates.php).
        case 'ws_time_rates':
        case 'ws_time_rates_save':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/time_rates.php');

            return ws_time_rates_answer($viewer, $user, $request, ($action === 'ws_time_rates_save'));

        // The reader's own time, week by week (My time on the tasks screen).
        case 'ws_task_time_mine':
            return ws_action_ok(array('mine' => ws_task_time_mine($viewer, (int) ($request['weeks'] ?? 8))));

        // Tasks that wait for other tasks (includes/workspace/task_links.php).
        case 'ws_task_link_add':
        case 'ws_task_link_remove':
            $task = ws_task((int) ($request['task_id'] ?? 0));

            if (!$task || !ws_can_see_task($viewer, $task)) {
                return ws_action_error(lang('That task could not be found.'));
            }

            $result = ($action === 'ws_task_link_add')
                ? ws_task_link_add($viewer, $task, (int) ($request['blocker_id'] ?? 0))
                : ws_task_link_remove($viewer, $task, (int) ($request['blocker_id'] ?? 0));

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            return ws_action_ok(array('links' => ws_task_links_detail($viewer, $task, ws_can_edit_task($viewer, $task))));

        case 'ws_task_status':
            $task = ws_task((int) ($request['task_id'] ?? 0));

            if (!$task || !ws_can_see_task($viewer, $task)) {
                return ws_action_error(lang('That task could not be found.'));
            }

            // The task drawer's status menu names a column of the channel's
            // own board (channel_stages.php): the column's status through the
            // same door, the task in that column.
            $stage_ref = (string) ($request['stage'] ?? '');
            $result = (ctype_digit($stage_ref) && ((int) $stage_ref > 0))
                ? ws_task_set_stage($viewer, $task, $stage_ref)
                : ws_task_set_status($viewer, $task, (string) ($request['status'] ?? ''));

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            // How a survey follow-up ended, asked by the drawer as it closes
            // the task (includes/fn/feedback_followup.php).
            if (function_exists('pg_feedback_outcome_set')) {
                pg_feedback_outcome_set($task['id'], pg_feedback_outcome_valid($request['outcome'] ?? ''));
            }

            $task = ws_task($task['id']);

            return ws_action_ok(array(
                'task' => ws_task_brief_reader($task),
                'html' => ws_task_card_html($viewer, $task, ws_task_assignee_ids($task['id'])),
            ));

        case 'ws_task_move':
            // The board's drag and drop: onto another day, or onto another
            // person's row. series 'following' takes the copies after the
            // newest copy of a repeating task along.
            $task = ws_task((int) ($request['task_id'] ?? 0));

            if (!$task || !ws_can_edit_task($viewer, $task)) {
                return ws_action_error(lang('You cannot change this task.'));
            }

            $date = ws_date_or_null($request['date'] ?? '');

            if (!$date) {
                return ws_action_error(lang('Invalid request.'));
            }

            $fields = ws_task_move_dates($task, $date);

            // My calendar's week: a task with a due time dropped on an hour.
            $time = ws_task_moved_time((string) ($task['due_time'] ?? ''), isset($request['hour']) ? (int) $request['hour'] : -1);

            if ($time !== '') {
                $fields['due_time'] = $time;
            }

            $people = ws_task_assignee_ids($task['id']);
            $from_user = (int) ($request['from_user_id'] ?? 0);
            $to_user = (int) ($request['to_user_id'] ?? 0);

            if (($to_user > 0) && ($to_user !== $from_user)) {
                $people = array_values(array_unique(array_merge(array_diff($people, array($from_user)), array($to_user))));
                $fields['assignees'] = $people;
            }

            $check = ws_task_handover($viewer, array_merge($task, $fields), $people);

            if (empty($request['force']) && !empty($check['items'])) {
                return ws_action_ok(array('needs_confirm' => true, 'check' => $check));
            }

            if ($check['refusal'] !== '') {
                return ws_action_error($check['refusal']);
            }

            $result = ws_task_update($viewer, $task, $fields);

            if (!$result['ok']) {
                return ws_action_error($result['error']);
            }

            if (function_exists('ws_recurrence_moved')) {
                ws_recurrence_moved($viewer, $task, ws_task($task['id']), ((string) ($request['series'] ?? '') === 'following'));
            }

            return ws_action_ok();

        case 'ws_tasks':
            // Only My Tasks reads past the limit, so the file loads here.
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/my_tasks_over_limit.php');

            $filters = array(
                'scope'         => (string) ($request['scope'] ?? 'mine'),
                'status'        => (string) ($request['status'] ?? 'open'),
                'department_id' => (int) ($request['department_id'] ?? 0),
                'search'        => trim((string) ($request['search'] ?? '')),
                'priority'      => (string) ($request['priority'] ?? ''),
                'soon'          => min(90, max(0, (int) ($request['soon'] ?? 0))),
                'agent_channels' => ws_agent_channel_mode($request['agent_channels'] ?? ''),
                'made_by'        => ws_task_made_by_mode($request['made_by'] ?? ''),
                // The "Label" of Filter: one of the team's labels, or -1 for none.
                'label'          => (int) ($request['label'] ?? 0),
                // The "Team member" of Filter: whose tasks, 0 for anybody's.
                'people'         => array(max(0, (int) ($request['person'] ?? 0))),
                // As many as a channel's Board reads, the most a list gives
                // at once; the rest follow it (my_tasks_over_limit.php).
                'limit'          => WS_CHANNEL_BOARD_READ_LIMIT,
            );

            // "Everything" is the board holder's view.
            if (($filters['scope'] === 'all') && !$viewer['board']) {
                $filters['scope'] = 'mine';
            }

            // The agent channels the reader may read: the toggle shows when
            // there is one, and a task row names its agent channel.
            $agent_names = ws_tasks_agent_readable($viewer);

            // Each task's date group (My Tasks gathers the open ones under
            // them), and its due label, on the reader's own day.
            $filters['today'] = ws_task_reader_today();
            $first_day = pg_list_period_week_first_day();
            $on_board = (($request['layout'] ?? '') === 'board');
            // after is where the List's batch before ended; the Board reads
            // the first batch and what its columns lack.
            $page = $on_board ? ws_my_tasks_page($viewer, $filters) : ws_my_tasks_page($viewer, $filters, (string) ($request['after'] ?? ''));
            $whole = $on_board ? ws_my_tasks_columns($viewer, $filters, $page, is_array($request['rows'] ?? null) ? $request['rows'] : array()) : null;
            $tasks = $on_board ? $whole['tasks'] : $page['tasks'];

            foreach ($tasks as $index => $task) {
                $tasks[$index]['due_group'] = ws_task_due_group($task['due_date'], $filters['today'], $first_day);
            }

            // The tasks the My Tasks cell counts a notification on: a dot on
            // their rows, and the group "With a notification" over the date
            // groups, whatever the view, the state or the filters
            // (notice_places.php). A task the reader may no longer see is
            // left out by ws_tasks_list().
            $noticed_lines = ws_notice_records($viewer)['tasks'];
            $tasks = ws_notice_mark_rows($tasks, $noticed_lines);
            $noticed = empty($noticed_lines) ? array() : ws_notice_mark_rows(ws_tasks_list($viewer, array(
                'scope'  => 'all',
                'status' => 'all',
                'ids'    => array_keys($noticed_lines),
                'today'  => $filters['today'],
                'limit'  => count($noticed_lines),
            )), $noticed_lines);

            // The Board layout: the same tasks, a column a status, each card
            // with the cover the reader may open (ws_task_files.php); "Mine"
            // in the reader's own order (board_place.php).
            $board = null;

            if ($on_board) {
                $places = (($filters['scope'] === 'mine') && ws_board_mine_ready()) ? ws_board_mine_places($viewer['id'], array_column($tasks, 'id')) : null;
                $board = ws_my_tasks_board_totals(ws_tasks_status_board($tasks, $filters['status'], $filters['today'], ws_task_covers_map($viewer, $tasks), $places), $whole['totals']);
            }

            // Every view's count with what the bar sets, and how many agent
            // channels' tasks the pressed one holds, toggle on or off.
            $counts = ws_tasks_view_counts($viewer, $filters, array('mine', 'created', 'department', 'all'));

            if (ws_task_bin_days() > 0) {
                $counts['views']['deleted'] = ws_task_bin_count($viewer);
            }

            return ws_action_ok(array(
                'tasks'          => $tasks,
                // Every task the view holds, among these or not; the List's
                // next batch starts at after, '' when nothing follows, and
                // while something does its date groups count them all.
                'total'          => max(count($tasks), (int) ($counts['views'][$filters['scope']] ?? 0)),
                'after'          => $on_board ? '' : $page['after'],
                'due_counts'     => (!$on_board && ($page['after'] !== '') && ($filters['status'] === 'open') && ($filters['search'] === '')) ? ws_my_tasks_due_counts($viewer, $filters, $first_day) : null,
                'noticed'        => $noticed,
                'board'          => $board,
                'agent_channels' => ws_tasks_agent_count($agent_names),
                'agent_names'    => (object) $agent_names,
                'view_counts'    => (object) $counts['views'],
                'agent_tasks'    => $counts['agents'],
                // The finished tasks a search of the open ones leaves out.
                'finished'       => ws_my_tasks_finished_found($viewer, $filters),
                // The "Made by agents" filter shows once tasks carry the mark.
                'made_by_ready'  => ws_task_app_ready(),
                // The Workspace list's count of tasks due today or before
                // (as ws_side_payload() and ws_sync count it), so a task
                // finished on My Tasks no longer counts there.
                'tasks_due'      => ws_tasks_due_counts((int) $viewer['id'], ws_task_reader_today())['due'],
            ));

        case 'ws_board':
            return ws_action_ok(ws_board($viewer, (string) ($request['from'] ?? ''), (int) ($request['days'] ?? 7), (int) ($request['department_id'] ?? 0), !empty($request['only_me']), (int) ($request['person_id'] ?? 0), ws_agent_channel_mode($request['agent_channels'] ?? '')));

        // A calendar opened reads its cell's lines (notice_places.php): the
        // meetings about to start, the reminders of the person's plans.
        case 'ws_calendar':
            ws_notice_tool_read($viewer, 'calendar');

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calendar.php');

            return ws_action_ok(ws_calendar($viewer, (string) ($request['month'] ?? ''), (int) ($request['person_id'] ?? 0), (int) ($request['department_id'] ?? 0), ws_agent_channel_mode($request['agent_channels'] ?? '')) + ws_notice_cell_answer($viewer, 'calendar'));

        case 'ws_my_calendar':
            ws_notice_tool_read($viewer, 'my_calendar');

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/my_calendar.php');

            // Always the reader's own: no person is taken from the request.
            return ws_action_ok(ws_my_calendar($viewer, $request['view'] ?? '', $request['date'] ?? '') + ws_notice_cell_answer($viewer, 'my_calendar'));

        // Either calendar with the site's calendars laid on it
        // (site_calendars.php): only those the reader may open.
        case 'ws_site_calendars':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_calendars.php');

            return ws_action_ok(ws_site_calendars_answer($viewer, $request));

        // A person's own plans (personal_plans.php): theirs alone, so no
        // other id than the plan's is taken from the request.
        case 'ws_personal_plan_get':
            $plan = ws_personal_plan((int) $viewer['id'], (int) ($request['plan_id'] ?? 0));
            // A repeating plan opened on one of its times.
            $plan = ($plan && is_scalar($request['day'] ?? null) && ws_personal_plan_repeat_ready()) ? (ws_personal_plan_at_time($plan, (string) $request['day']) ?: $plan) : $plan;

            return $plan ? ws_action_ok(array('plan' => ws_personal_plan_for_reader((int) $viewer['id'], $plan, $viewer))) : ws_action_error(lang('This plan cannot be found.'));

        case 'ws_personal_plan_save':
            $result = ws_personal_plan_save($viewer, $request, (int) ($request['plan_id'] ?? 0));

            return isset($result['error']) ? ws_action_error($result['error']) : ws_action_ok(array('plan' => $result['plan']));

        // A plan moved on My calendar by a drag or "Move to…", through its
        // own save; the answer carries the move back for Undo.
        case 'ws_personal_plan_move':
            $result = ws_personal_plan_move($viewer, (int) ($request['plan_id'] ?? 0), is_scalar($request['day'] ?? '') ? (string) ($request['day'] ?? '') : '',
                max(-3660, min(3660, (int) ($request['days'] ?? 0))), max(-1, min(23, (int) ($request['hour'] ?? -1))), is_scalar($request['mode'] ?? '') ? (string) ($request['mode'] ?? '') : '',
                max(0, min(31, (int) ($request['repeat_day'] ?? 0))));

            return isset($result['error']) ? ws_action_error($result['error']) : ws_action_ok(array('plan' => $result['plan'], 'undo' => $result['undo']));

        // Add to my calendar: the drawer filled from a mail the reader may read.
        case 'ws_personal_plan_mail':
            $result = ws_personal_plan_mail_draft($viewer, (int) ($request['item_id'] ?? 0), is_scalar($request['mode'] ?? '') ? (string) ($request['mode'] ?? '') : '');

            return isset($result['error']) ? ws_action_error($result['error']) : ws_action_ok($result);

        case 'ws_personal_plan_delete':
            $result = ws_personal_plan_delete($viewer, (int) ($request['plan_id'] ?? 0), is_scalar($request['mode'] ?? '') ? (string) ($request['mode'] ?? '') : '', is_scalar($request['day'] ?? '') ? (string) ($request['day'] ?? '') : '');

            return isset($result['error']) ? ws_action_error($result['error']) : ws_action_ok();

        // A plan's roadmap (personal_plan_steps.php): read through the plan's
        // gate, changed by its owner alone.
        case 'ws_personal_plan_roadmap':
            $roadmap = ws_personal_plan_roadmap($viewer, (int) ($request['plan_id'] ?? 0));

            return $roadmap ? ws_action_ok(array('roadmap' => $roadmap)) : ws_action_error(lang('This plan cannot be found.'));

        case 'ws_personal_plan_steps_save':
            $result = ws_personal_plan_steps_save($viewer, (int) ($request['plan_id'] ?? 0), $request['steps'] ?? array(), isset($request['known']) ? (array) $request['known'] : null);

            return isset($result['error']) ? ws_action_error($result['error']) : ws_action_ok(array('roadmap' => $result['roadmap']));

        case 'ws_personal_plan_step_task':
            $result = ws_personal_plan_step_task($viewer, (int) ($request['plan_id'] ?? 0), (int) ($request['step_id'] ?? 0), (int) ($request['task_id'] ?? 0));

            return isset($result['error']) ? ws_action_error($result['error']) : ws_action_ok(array('roadmap' => $result['roadmap']));

        // The customer a plan is made for (personal_plan_contact.php).
        case 'ws_personal_plan_contact':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/personal_plan_contact.php');

            // A plan's customer, or (no plan yet) the one "New roadmap" names.
            $contact = ((int) ($request['plan_id'] ?? 0) > 0)
                ? ws_personal_plan_contact($viewer, (int) $request['plan_id'])
                : ws_event_contact_of($viewer, array('contact_id' => (int) ($request['contact_id'] ?? 0)));

            return ws_action_ok(array('contact' => $contact));

        case 'ws_personal_plan_contact_save':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/personal_plan_contact.php');

            $result = ws_personal_plan_contact_save($viewer, (int) ($request['plan_id'] ?? 0), (int) ($request['contact_id'] ?? 0));

            return isset($result['error']) ? ws_action_error($result['error'], $result['field'] ?? '') : ws_action_ok(array('contact' => $result['contact']));

        case 'ws_personal_plan_copy_draft':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/personal_plan_contact.php');

            $result = ws_personal_plan_copy_draft($viewer, (int) ($request['plan_id'] ?? 0));

            return isset($result['error']) ? ws_action_error($result['error']) : ws_action_ok(array('draft' => $result['draft']));

        // The team's roadmap templates (roadmap_templates.php).
        case 'ws_roadmap_templates':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/roadmap_templates.php');

            return ws_action_ok(array('templates' => ws_roadmap_templates_list($viewer, !empty($request['mine']))));

        case 'ws_roadmap_template_save':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/roadmap_templates.php');

            $result = ws_roadmap_template_save($viewer, (int) ($request['plan_id'] ?? 0), (int) ($request['template_id'] ?? 0));

            return isset($result['error']) ? ws_action_error($result['error']) : ws_action_ok(array('template_id' => $result['template_id'], 'title' => $result['title']));

        case 'ws_roadmap_template_delete':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/roadmap_templates.php');

            $result = ws_roadmap_template_delete($viewer, (int) ($request['template_id'] ?? 0));

            return isset($result['error']) ? ws_action_error($result['error']) : ws_action_ok(array());

        case 'ws_roadmap_template_draft':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/roadmap_templates.php');

            $result = ws_roadmap_template_draft($viewer, (int) ($request['template_id'] ?? 0));

            return isset($result['error']) ? ws_action_error($result['error']) : ws_action_ok(array('draft' => $result['draft']));

        case 'ws_conflicts':
            $from = ws_date_or_null($request['from'] ?? '') ?: date('Y-m-d');
            $to = ws_date_or_null($request['to'] ?? '') ?: date('Y-m-d', strtotime('+13 days'));

            return ws_action_ok(array('conflicts' => ws_conflicts($viewer, $from, $to, ws_agent_channel_mode($request['agent_channels'] ?? ''))));

        case 'ws_event_save':
            $event = isset($request['was']) ? db_item("SELECT * FROM ws_events WHERE id = '" . (int) ($request['id'] ?? 0) . "'") : null;

            // What the form left as it opened keeps what is stored now.
            if (is_array($event)) {
                $request = ws_event_form_request($request, ws_event_form_stored($event, ws_event_named_ids($event['id'])));
            }

            $result = ws_event_save($viewer, $request);

            return $result['ok'] ? ws_action_ok(array('event_id' => $result['event_id'])) : ws_action_error($result['error'], $result['field']);

        case 'ws_event_get':
            $event = db_item("SELECT * FROM ws_events WHERE id = '" . (int) ($request['event_id'] ?? 0) . "'");

            if (!is_array($event)) {
                return ws_action_error(lang('Invalid request.'));
            }

            $event['people'] = array_map('intval', (array) db_values("SELECT user_id FROM ws_event_people WHERE event_id = '" . (int) $event['id'] . "'"));
            $event['left'] = ws_people_left($event['people']);
            $event['start'] = date('Y-m-d', (int) $event['starts_at']);
            $event['end'] = date('Y-m-d', (int) $event['ends_at']);
            $event['start_time'] = date('H:i', (int) $event['starts_at']);
            $event['end_time'] = date('H:i', (int) $event['ends_at']);
            $event['can_edit'] = ws_can_edit_event($viewer, $event);
            $event['closed_reason'] = $event['can_edit'] ? '' : ws_event_closed_reason();
            $event['department'] = ws_event_department_of($event['scope'], ws_department((int) $event['department_id']), $event['can_edit']);
            $event['contact'] = ws_event_contacts_ready() ? ws_event_contact_of($viewer, $event) : null;
            unset($event['contact_id']);

            // Why the kind and the people are closed to them; '' where they are not.
            $event['kept_reason'] = (ws_event_edit_right_of($viewer, $event) === 'leave') ? ws_leave_kept_reason() : '';

            return ws_action_ok(array('event' => $event));

        case 'ws_event_delete':
            $result = ws_event_delete($viewer, (int) ($request['event_id'] ?? 0));

            return $result['ok'] ? ws_action_ok() : ws_action_error($result['error']);

        // A plan item's meeting note, found or written from the template
        // (meetings.php).
        case 'ws_meeting_note':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/meetings.php');

            $result = ws_meeting_note_open($viewer, (int) ($request['event_id'] ?? 0));

            return $result['ok'] ? ws_action_ok(array('note_id' => $result['note_id'], 'created' => $result['created'])) : ws_action_error($result['error']);

        // A meeting note's decisions and action items: shown first, brought
        // into the channel on confirmation (meetings.php).
        case 'ws_meeting_transfer':
            $note = ws_note_for($viewer, (int) ($request['note_id'] ?? 0), 'edit');

            if (!$note) {
                return ws_action_error(lang('That note could not be found.'));
            }

            $locked = ws_action_note_locked($viewer, $note);

            if ($locked) {
                return $locked;
            }

            $channel = ((int) ($request['channel_id'] ?? 0) > 0) ? ws_action_channel($viewer, $request, 'post') : null;

            if (is_string($channel)) {
                return ws_action_error($channel);
            }

            if (empty($request['confirm']) || ($channel === null)) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/meetings.php');

                return ws_action_ok(ws_meeting_note_preview(ws_meeting_note_read($viewer, $note, $channel)));
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/meetings.php');

            $result = ws_meeting_note_bring($viewer, (int) $note['id'], $channel, (array) ($request['decisions'] ?? array()), (array) ($request['actions'] ?? array()), (string) ($request['seen'] ?? ''));

            return $result['ok'] ? ws_action_ok($result) : ws_action_error($result['error'], empty($result['changed']) ? '' : 'changed_meanwhile');

        case 'ws_call_start':
        case 'ws_call_join':
            $channel = ws_action_channel($viewer, $request);

            if (!is_array($channel)) {
                return ws_action_error($channel);
            }

            $party = ws_call_party_person($viewer, $channel, $action === 'ws_call_start');
            $result = ($action === 'ws_call_start')
                ? ws_call_start($party, $channel, (string) ($request['kind'] ?? ''))
                : ws_call_join($party, $channel, (int) ($request['call_id'] ?? 0), !empty($request['again']));

            if (!$result['ok']) {
                return ws_action_error($result['error']) + array('code' => (string) ($result['code'] ?? ''));
            }

            // The relay's short-lived credentials go to a member of the
            // call only, with the start or join that made it one; away: the
            // person a call of two rings was not at the Workspace lately.
            return ws_action_ok(array('call_id' => $result['call_id'], 'member_id' => $result['member_id'], 'ice' => ws_call_member_ice(), 'away' => !empty($result['away'])));

        case 'ws_calls_test_ice':
            $result = ws_calls_test_ice($viewer, $request);

            return $result['ok'] ? ws_action_ok(array('ice' => $result['ice'], 'turn' => $result['turn'])) : ws_action_error($result['error']);

        case 'ws_call_leave':
        case 'ws_call_end':
        case 'ws_call_signal':
        case 'ws_call_decline':
        case 'ws_call_sync':
            $call = ws_calls_ready() ? ws_call((int) ($request['call_id'] ?? 0)) : null;
            $channel = $call ? ws_channel((int) $call['channel_id']) : null;

            if (!$channel || !ws_can_read_channel($viewer, $channel)) {
                // Taken out of a private channel during the call: the
                // person's place goes with this refusal, so the others stop
                // connecting to it at once.
                if ($call && in_array($action, array('ws_call_leave', 'ws_call_signal', 'ws_call_sync'), true)) {
                    ws_call_leave(ws_call_party_person($viewer, null), (int) $call['id']);
                }

                return ws_action_error(lang('This call has ended.'));
            }

            $party = ws_call_party_person($viewer, $channel);

            // The look of a browser in the call, every second: the call and
            // the signals sent to it, whichever channel is open on the
            // screen; nothing of the channel's own look.
            if ($action === 'ws_call_sync') {
                $part = ws_call_live_part($party, (int) $channel['id'], (int) ($request['call_after'] ?? 0));
                $answer = array('call' => $part);

                // A live member's relay credentials, renewed before they
                // expire: a call may outlast them (ice_until: the expiry of
                // the ones its browser holds).
                if ($part && !empty($part['member_id']) && ws_call_ice_renew_due((int) ($request['ice_until'] ?? 0), time())) {
                    $answer['ice'] = ws_call_member_ice();
                }

                return ws_action_ok($answer);
            }

            if ($action === 'ws_call_decline') {
                $result = ws_call_decline($party, $call);

                return $result['ok'] ? ws_action_ok(array()) : ws_action_error($result['error']);
            }

            if ($action === 'ws_call_leave') {
                $result = ws_call_leave($party, (int) $call['id'], (int) ($request['member_id'] ?? 0));

                return ws_action_ok(array('ended' => $result['ended']));
            }

            $result = ($action === 'ws_call_end')
                ? ws_call_end($party, $call, ws_can_manage_channel($viewer, $channel))
                : ws_call_signal_send($party, (int) $call['id'], (int) ($request['to_member_id'] ?? 0), (string) ($request['kind'] ?? ''), (string) ($request['body'] ?? ''),
                    (int) ($request['member_id'] ?? 0));

            return $result['ok'] ? ws_action_ok(array('signal_id' => (int) ($result['signal_id'] ?? 0))) : ws_action_error($result['error']);

        case 'ws_inbox':
            return ws_action_ok(array('items' => ws_inbox_list($viewer), 'unread' => ws_inbox_unread_count($viewer['id'])));

        case 'ws_inbox_read':
            ws_inbox_mark_read($viewer['id'], (($request['ids'] ?? '') === 'all') ? 'all' : (array) ($request['ids'] ?? array()));

            return ws_action_ok();
    }

    return ws_action_error(lang('Invalid request.'));
}
