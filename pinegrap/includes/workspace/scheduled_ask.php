<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a scheduled action whose step completes a submitted form
 * (ws_scheduled_completes_form()). Completing writes to people, so at its hour
 * the action asks the person who set it up: one approval request in the
 * action's channel, that person its only approver. While it waits, later hours
 * add none. The press runs the action as it is then, with that person's rights
 * as they are then. scheduled.php and approvals.php load this file where a row
 * needs it.
 *
 * The request names its action in ws_approvals.record_type and record_id:
 * "scheduled" for the action's own step, "scheduled:<n>" for its n-th
 * follow-up.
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
 * Which step of its action a request asks for. Pure.
 *
 * @param array|null $approval ws_approvals row
 * @return int|null -1 for the action's own step, the follow-up's place from 0,
 *                  null for a request no scheduled action asked
 */
function ws_scheduled_asked_step($approval)
{
    if (!is_array($approval) || !preg_match('/^scheduled(?::(\d{1,3}))?$/', (string) ($approval['record_type'] ?? ''), $found)) {
        return null;
    }

    return isset($found[1]) ? (int) $found[1] : -1;
}

/**
 * The step a request asks for, as the action holds it now.
 *
 * @param array      $row ws_scheduled()
 * @param int|null   $place ws_scheduled_asked_step()
 * @return array|null null when the action has no completing step there. Pure.
 */
function ws_scheduled_asked_action($row, $place)
{
    if (!is_array($row) || ($place === null)) {
        return null;
    }

    $action = ($place < 0) ? ($row['action'] ?? null) : (array_values((array) ($row['follow'] ?? array()))[$place]['do'] ?? null);

    return (is_array($action) && ws_scheduled_completes_form($action)) ? $action : null;
}

/**
 * The open request of an action.
 *
 * @param int $action_id
 * @return array|null ws_approvals row
 */
function ws_scheduled_asked_open($action_id)
{
    if (!ws_approvals_ready()) {
        return null;
    }

    $row = db_item("SELECT * FROM ws_approvals WHERE closed_at = 0 AND record_id = '" . (int) $action_id . "'
        AND (record_type = 'scheduled' OR record_type LIKE 'scheduled:%') ORDER BY id LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * Asks the person who set the action up to approve the step, in the action's
 * channel, once: while a request of the action waits, none is added. Nobody
 * is asked for a change that person may not make any more, or that the record
 * refuses or already holds.
 *
 * @param array $viewer the creator
 * @param array $row    the action, decoded
 * @param array $action the completing step
 * @param int   $place  -1 for the action's own step, else the follow-up's place
 * @return array ok, text, message_id; waits where a person is asked
 */
function ws_scheduled_ask($viewer, $row, $action, $place)
{
    $fail = function ($text) {
        return array('ok' => false, 'text' => $text, 'message_id' => 0);
    };

    $check = ws_scheduled_action_input($viewer, $action, (int) $row['channel_id'], (int) $row['id']);

    if (!$check['ok']) {
        return $fail($check['error']);
    }

    $action = $check['action'];
    $input = ws_changes_input(array(array(
        'type'   => (string) $action['record'],
        'action' => (string) $action['action'],
        'id'     => (int) $action['id'],
        'fields' => (array) $action['fields'],
    )), (int) $viewer['id'], (int) $row['channel_id'], 0, false, false, array(), null, array(), true);

    if (!$input['ok']) {
        $held = ws_scheduled_change_held($viewer, (int) $row['channel_id'], $action, $input);

        return ($held !== '')
            ? array('ok' => true, 'text' => $held, 'message_id' => 0)
            : $fail(preg_replace('/^changes\[0\]: /', '', (string) $input['error']));
    }

    $channel = ((int) $row['channel_id'] > 0) ? ws_channel((int) $row['channel_id']) : null;

    if (!$channel) {
        return $fail(ws_change_form_scheduled_refusal());
    }

    if (!ws_can_post_channel($viewer, $channel)) {
        return $fail(lang(array('string' => 'Could not ask for approval in #{var:1}: {var:2}', 'vars' => array($channel['name'], lang('You cannot post in that channel.')))));
    }

    if (ws_scheduled_asked_open($row['id']) !== null) {
        return array('ok' => true, 'text' => lang('its earlier request still waits for an answer, so none was added'), 'message_id' => 0, 'waits' => true);
    }

    $told = ws_step_change_told($viewer, array('channel_id' => (int) $channel['id']) + $action);
    $title = mb_substr(lang(array('string' => 'Approve the change: {var:1}', 'vars' => $told['name'])), 0, 255);
    $intro = lang(array('string' => 'Scheduled action “{var:1}” proposes this change and waits for {var:2} to approve it. It is made with their rights.', 'vars' => array($row['name'], ws_person_name((int) $viewer['id']))));
    $created = ws_approval_create($viewer, $channel, array(
        'title'     => $title,
        'text'      => ws_step_change_asked_words($intro, $told['text'], WS_MESSAGE_MAX - mb_strlen($title) - 6),
        'approvers' => array((int) $viewer['id']),
        'rule'      => 'any',
    ), 0, true, true);

    if (!$created['ok']) {
        return $fail(lang(array('string' => 'Could not ask for approval in #{var:1}: {var:2}', 'vars' => array($channel['name'], $created['error']))));
    }

    db("UPDATE ws_approvals SET record_type = '" . (($place < 0) ? 'scheduled' : 'scheduled:' . (int) $place) . "', record_id = '" . (int) $row['id'] . "'
        WHERE id = '" . (int) $created['approval_id'] . "'");
    ws_notify((int) $viewer['id'], 'approval_requested', array('channel_id' => (int) $channel['id'], 'message_id' => (int) $created['message_id'], 'actor_id' => (int) $viewer['id']));

    return array('ok' => true, 'text' => lang(array('string' => 'proposed the change for approval in #{var:1}', 'vars' => $channel['name'])), 'message_id' => (int) $created['message_id'], 'waits' => true);
}

/**
 * The whole change a request of a scheduled action asks for, for the one who
 * is to approve it alone, read with the rights they hold now.
 *
 * @param array $viewer   the reader
 * @param array $approval ws_approvals row
 * @return string '' for anybody else, or a change they may not make any more
 */
function ws_scheduled_asked_whole($viewer, $approval)
{
    $row = ws_scheduled((int) $approval['record_id']);
    $action = ws_scheduled_asked_action($row, ws_scheduled_asked_step($approval));

    if (($action === null) || ((int) $approval['closed_at'] > 0) || ((int) $row['created_by'] !== (int) $viewer['id'])) {
        return '';
    }

    $check = ws_scheduled_action_input($viewer, $action, (int) $row['channel_id'], (int) $row['id']);

    if (!$check['ok'] || !ws_step_change_asked_read($viewer, $check['action'])) {
        return '';
    }

    $sends = ws_step_change_sends($check['action'], ws_change_record((string) $check['action']['record'], (int) $check['action']['id']));

    return ws_scheduled_action_text($viewer, $check['action']) . (($sends !== '') ? '. ' . $sends : '');
}

/**
 * What follows a request of a scheduled action once it is settled
 * (ws_approval_settle()). Approved by the person who set the action up, the
 * action runs now, with its conditions, rights and values as they are now; a
 * follow-up's request does that follow-up alone. Any other end is kept in the
 * action's history, with nothing written.
 *
 * @param array  $approval ws_approvals row
 * @param string $outcome  approved | rejected | expired | withdrawn
 * @param int    $actor_id whoever settled it
 */
function ws_scheduled_asked_settled($approval, $outcome, $actor_id)
{
    $place = ws_scheduled_asked_step($approval);
    $row = ($place === null) ? null : ws_scheduled((int) $approval['record_id']);

    if (!is_array($row) || ((int) $row['created_by'] !== (int) $approval['created_by'])) {
        return;
    }

    $note = function ($status, $text, $message_id = 0) use ($row, $place) {
        ws_scheduled_record_run($row, $status, array(array('step' => ($place < 0) ? 'action' : 'follow', 'ok' => $status === 'done', 'text' => $text)), array('by_hand' => true), $message_id, time());

        if ((int) $row['message_id'] > 0) {
            ws_message_touch($row['message_id']);
        }
    };

    if (($outcome !== 'approved') || ((int) $actor_id !== (int) $row['created_by'])) {
        $note('skipped', lang('The change was not approved, so nothing was changed.'));

        return;
    }

    $action = ws_scheduled_asked_action($row, $place);

    if (($action === null) || ((string) $row['status'] === 'cancelled')) {
        $note('skipped', lang('The action was cancelled or changed since it asked, so nothing was changed.'));

        return;
    }

    if ($place < 0) {
        if (ws_scheduled_execute((int) $row['id'], true, array('approved' => true, 'by_user' => (int) $actor_id)) === '') {
            $note('skipped', lang('The action was running at that moment, so nothing was changed.'));
        }

        return;
    }

    $viewer = ws_change_viewer_for_id($row['created_by']);
    $done = (is_array($viewer) && ws_can_schedule($viewer) && !ws_scheduled_creator_disabled($row))
        ? ws_scheduled_do($viewer, $row, array('approved' => true) + $action, array('depth' => 0))
        : array('ok' => false, 'text' => lang('The one who wrote it is no longer on the staff.'), 'message_id' => 0);

    $status = $done['ok'] ? 'done' : 'failed';
    $note($status, $done['text'], (int) $done['message_id']);
    ws_scheduled_report($row, $status, array(array('text' => $done['text'])));
}
