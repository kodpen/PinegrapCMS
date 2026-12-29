<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Undo of a new task, note or calendar event that an
 * assistant's job, the Site keeper or an application's agent made at once
 * (agent_tiers.php). A field that only a new record has (the channel of a
 * task, the calendars of an event) keeps these kinds from the comparison
 * other records go back by, so they go back by their own rule: as long as
 * nobody worked on the record since; otherwise it is said who did. A task
 * goes to the Recycle Bin, a note and an event have none.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');

/**
 * Is a change one of the new records that go back by this file's rule? Pure.
 *
 * @param array $row ws_ai_changes
 * @return bool
 */
function ws_made_undo_is($row)
{
    return ((string) ($row['action'] ?? '') === 'create') && ((int) ($row['record_id'] ?? 0) > 0)
        && in_array((string) ($row['record_type'] ?? ''), array('task', 'note', 'calendar_event'), true);
}

/**
 * What the Undo of such a record asks first, '' for one that goes to a
 * Recycle Bin. Pure but for lang().
 *
 * @param array $row ws_ai_changes
 * @return string
 */
function ws_made_undo_asks($row)
{
    if (!ws_made_undo_is($row) || ((string) $row['record_type'] === 'task')) {
        return '';
    }

    return ((string) $row['record_type'] === 'note')
        ? lang('Undo deletes this note for good, as notes have no Recycle Bin.')
        : lang('Undo deletes this calendar event for good, as events have no Recycle Bin.');
}

/**
 * Who of the people and applications that left a sign on a record worked on
 * it after it was made. The one who made it leaves signs as well, up to the
 * moment the last change was written; the Site keeper's own never count. Pure.
 *
 * @param array[] $signs  kind (user | app | guest | mail), id, at
 * @param int     $maker  the person whose name the record was made in
 * @param int     $since  when the last write of its maker's run was decided
 * @return string[] kind:id, each once, in the order found
 */
function ws_made_undo_others($signs, $maker, $since)
{
    $out = array();

    foreach ((array) $signs as $sign) {
        $kind = (string) $sign['kind'];
        $user = ($kind === 'user');
        $id = (int) $sign['id'];

        if (($id <= 0) || ($user && pg_user_id_is_keeper($id))
            || ((!$user || ($id === (int) $maker)) && ((int) $sign['at'] <= (int) $since + WS_AGENT_UNDO_WRITE_SECONDS))) {
            continue;
        }

        $out[$kind . ':' . $id] = true;
    }

    return array_keys($out);
}

/**
 * The signs of work on a record: who, and when.
 *
 * @param string $type   task | note | calendar_event
 * @param array  $record its row
 * @return array[] kind, id, at
 */
function ws_made_undo_signs($type, $record)
{
    $id = (int) $record['id'];
    $signs = array();
    $add = function ($kind, $who, $at) use (&$signs) {
        $signs[] = array('kind' => (string) $kind, 'id' => (int) $who, 'at' => (int) $at);
    };

    if ($type === 'note') {
        $app = (int) ($record['updated_app_id'] ?? 0);
        $add(($app > 0) ? 'app' : 'user', ($app > 0) ? $app : $record['updated_by'], $record['updated_at']);

        foreach ((array) db_items("SELECT shared_by, created_at FROM ws_note_shares WHERE note_id = '" . $id . "'") as $row) {
            $add('user', $row['shared_by'], $row['created_at']);
        }

        return $signs;
    }

    if ($type === 'calendar_event') {
        $add('user', $record['last_modified_user_id'], $record['last_modified_timestamp']);

        return $signs;
    }

    $add('user', $record['completed_by'] ?? 0, $record['completed_at'] ?? 0);

    // Handed to an assistant or an application, which works on it from there.
    if ((string) ($record['delegate'] ?? '') !== '') {
        $add('user', $record['delegated_by'] ?? 0, $record['delegated_at'] ?? 0);
    }

    // Each place a person works on a task at: its notes, time, checklist,
    // people, links, repeat and steps.
    foreach (array(
        'ws_task_notes'     => "SELECT sender_kind AS kind, sender_id AS who, created_at AS at FROM ws_task_notes WHERE task_id = '" . $id . "' AND deleted_at = 0",
        'ws_task_time'      => "SELECT 'user' AS kind, user_id AS who, created_at AS at FROM ws_task_time WHERE task_id = '" . $id . "'",
        'ws_task_checks'    => "SELECT 'user' AS kind, user_id AS who, updated_at AS at FROM ws_task_checks WHERE task_id = '" . $id . "'",
        'ws_task_assignees' => "SELECT 'user' AS kind, assigned_by AS who, assigned_at AS at FROM ws_task_assignees WHERE task_id = '" . $id . "'",
        'ws_task_links'     => "SELECT 'user' AS kind, created_by AS who, created_at AS at FROM ws_task_links WHERE task_id = '" . $id . "' OR blocked_by_task_id = '" . $id . "'",
        'ws_task_recurrences' => "SELECT 'user' AS kind, created_by AS who, created_at AS at FROM ws_task_recurrences WHERE id = '" . (int) ($record['recurrence_id'] ?? 0) . "'",
    ) as $table => $sql) {
        foreach (pg_schema_has($table) ? (array) db_items($sql) : array() as $row) {
            $add($row['kind'], $row['who'], $row['at']);
        }
    }

    if (pg_schema_has('ws_tasks', 'parent_task_id')) {
        foreach ((array) db_items("SELECT creator_id, created_at FROM ws_tasks WHERE parent_task_id = '" . $id . "' AND " . ws_task_live_sql()) as $row) {
            $add('user', $row['creator_id'], $row['created_at']);
        }
    }

    // What was written on it in its channel, under its card or tied to it.
    $cards = array_map('intval', (array) db_values("SELECT id FROM ws_messages WHERE task_id = '" . $id . "' AND kind = 'task'"));

    foreach ((array) db_items("SELECT sender_kind, sender_id, created_at FROM ws_messages WHERE (task_id = '" . $id . "'" . ($cards ? ' OR parent_id IN (' . implode(',', $cards) . ')' : '') . ")
        AND kind IN ('message', 'note') AND sender_kind <> 'system' AND deleted_at = 0 ORDER BY id LIMIT 200") as $row) {
        $add($row['sender_kind'], $row['sender_id'], $row['created_at']);
    }

    return $signs;
}

/**
 * Why a record made here is not taken away, '' when nobody worked on it.
 *
 * @param array $change  ws_ai_changes
 * @param array $record  the record as it is now
 * @param array $reverse ws_agent_undo_reverse()
 * @return string
 */
function ws_made_undo_worked($change, $record, $reverse)
{
    $type = (string) $change['record_type'];
    $id = (int) $change['record_id'];
    $since = (int) $change['decided_at'];

    // The same run may have written a note on its own new task.
    if (($type === 'task') && ((int) ($change['assist_job_id'] ?? 0) > 0)) {
        $since = max($since, (int) db_value("SELECT MAX(decided_at) FROM ws_ai_changes WHERE assist_job_id = '" . (int) $change['assist_job_id'] . "' AND record_id = '" . $id . "'
            AND record_type IN ('task', 'task_note', 'task_file') AND status = 'applied' AND applied_by_kind = 'assist'"));
    }

    // An account that is gone has no name, and what it did stands.
    $others = array_unique(array_map(function ($who) {
        list($kind, $one) = explode(':', $who);
        $name = ($kind === 'user') ? ws_person_name((int) $one) : (($kind === 'app') ? (string) (ws_app_sender((int) $one)['name'] ?? '') : lang('a guest'));

        return ($name !== '') ? $name : lang('somebody');
    }, ws_made_undo_others(ws_made_undo_signs($type, $record), (int) $change['requested_by'], $since)));

    if ($others) {
        return lang(array('string' => 'Not undone: {var:1} worked on this since.', 'vars' => implode(', ', array_slice($others, 0, 5))));
    }

    if ($type === 'calendar_event') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_orders.php');

        if (pg_calendar_event_orders_reserved($id)) {
            return lang('Not undone: somebody has reserved a place at this event since.');
        }

        return ws_agent_undo_touched($type, $record, $since) ? lang('The record changed after this change, so it cannot be undone.') : '';
    }

    // Changed with no name kept: a field of the task, or its channel.
    if (($type === 'task') && isset($reverse['task'])
        && (ws_task_whole_moved_on($id, $reverse['task']['after']) || (isset($reverse['task']['channel']) && ((int) $reverse['task']['channel'] !== (int) $record['channel_id'])))) {
        return lang('The record changed after this change, so it cannot be undone.');
    }

    return '';
}

/**
 * The record of such an Undo and whether it may go, in the shape of
 * ws_change_apply_record_check(). Who may press was asked before, as for
 * every change of the run (ws_agent_change_undo_check()).
 *
 * @param array $change  ws_ai_changes
 * @param array $reverse ws_agent_undo_reverse()
 * @return array ok, error, stale, record, fields, values
 */
function ws_made_undo_check($change, $reverse)
{
    $out = array('ok' => false, 'error' => '', 'stale' => false, 'record' => null, 'fields' => array(), 'values' => array());
    $record = ws_change_record((string) $change['record_type'], (int) $change['record_id']);

    if (!is_array($record) || ((int) ($record['deleted_at'] ?? 0) > 0)) {
        return array('error' => lang('The record is gone.')) + $out;
    }

    $worked = ws_made_undo_worked($change, $record, $reverse);

    return ($worked !== '') ? array('error' => $worked) + $out : array('ok' => true, 'record' => $record) + $out;
}

/**
 * Takes the record away: a task to the Recycle Bin, a note and an event for
 * good. A person's own note stays theirs to delete.
 *
 * @param array $viewer
 * @param array $change ws_ai_changes
 * @param array $record ws_made_undo_check()
 * @return array ok, error
 */
function ws_made_undo_write($viewer, $change, $record)
{
    $type = (string) $change['record_type'];

    if ($type === 'task') {
        $done = ws_task_delete($viewer, ws_task((int) $record['id']), true);

        return array('ok' => (bool) $done['ok'], 'error' => (string) $done['error']);
    }

    if ($type === 'calendar_event') {
        return ws_change_write($viewer, 'calendar_event', 'delete', $record, array(), false);
    }

    $note = ws_note((int) $record['id']);
    $may = !is_array($note) ? array('ok' => false, 'error' => lang('The record is gone.'))
        : ((ws_note_channel_of($note) > 0) ? array('ok' => true, 'error' => '') : ws_note_delete_check($viewer, $note));

    if ($may['ok']) {
        ws_note_delete_rows($note, (int) $viewer['id']);
        ws_change_log(lang('A note was deleted in the Workspace: the change that added it was undone.'));
    }

    return $may;
}
