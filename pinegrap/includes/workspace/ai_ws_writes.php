<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Workspace's writes an assistant proposes through the kinds
 * of changes.php: a task made, changed, given to people or closed (its parts
 * and its check: task_whole.php), a file or a note put on a task, a note
 * written or changed in place. Pinegrap AI proposes one with
 * propose_change only while its application holds the permission the Site
 * API's own route asks (ws_ai_ws_writes_scope_refusal()); the person who
 * asked applies it with their own rights, through the checks the task and
 * note screens make (ws_ai_ws_task_check(), ws_ai_ws_note_check()).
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
 * The permission each kind is written with: the scope of the Site API's
 * routes that write it (workspace.tasks.*, workspace.notes.*). Pure.
 *
 * @return array kind => scope
 */
function ws_ai_ws_writes_scopes()
{
    return array(
        'task'      => 'tasks:write',
        'task_note' => 'tasks:write',
        'task_file' => 'tasks:write',
        'note'      => 'workspace:write',
    );
}

/**
 * Why Pinegrap AI may not propose a change of this kind: its application
 * lacks the permission the kind is written with. The words name it and
 * where it is granted, with the hint Claude gets for an insufficient_scope
 * answer. Pure.
 *
 * @param string   $type   a kind of ws_change_types()
 * @param string[] $scopes the application's permissions
 * @return string the refusal, '' when it may
 */
function ws_ai_ws_writes_scope_refusal($type, $scopes)
{
    $kinds = ws_ai_ws_writes_scopes();

    if (!isset($kinds[(string) $type]) || in_array($kinds[(string) $type], (array) $scopes, true)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide_hints.php');
    $hint = pg_agent_guide_hint('insufficient_scope');

    return 'Pinegrap AI\'s application lacks the permission ' . $kinds[(string) $type] . ' for a ' . $type . ' change. '
        . 'Tell the person who asked that an administrator grants it on the Pinegrap AI row of Site Settings > Assistants and agents, and propose nothing of this kind.'
        . (is_array($hint) ? ' ' . $hint['hint'] : '');
}

/**
 * A task change's values as ws_task_create() and ws_task_update() take
 * them: a channel is one id, people a list of ids, an empty date clears it.
 * Names the task kind does not hold are dropped. Pure.
 *
 * @param array $values field => value, as ws_change_value() gave them
 * @return array
 */
function ws_ai_ws_task_data($values)
{
    $data = array();

    foreach (array('title', 'description', 'status', 'priority') as $name) {
        if (array_key_exists($name, (array) $values)) {
            $data[$name] = (string) $values[$name];
        }
    }

    foreach (array('start_date', 'due_date') as $name) {
        if (array_key_exists($name, (array) $values)) {
            $data[$name] = ((string) $values[$name] === '') ? null : (string) $values[$name];
        }
    }

    // An empty time clears it, as the task's own time box does.
    if (array_key_exists('due_time', (array) $values)) {
        $data['due_time'] = (string) $values['due_time'];
    }

    if (array_key_exists('estimate_minutes', (array) $values)) {
        $data['estimate_minutes'] = (int) $values['estimate_minutes'];
    }

    if (array_key_exists('labels', (array) $values)) {
        $data['labels'] = array_values(array_map('intval', (array) $values['labels']));
    }

    if (array_key_exists('assignees', (array) $values)) {
        $data['assignees'] = array_values(array_map('intval', (array) $values['assignees']));
    }

    if (array_key_exists('department_id', (array) $values)) {
        $data['department_id'] = (int) $values['department_id'];
    }

    // An empty reminder is none.
    if (array_key_exists('remind_minutes', (array) $values)) {
        $data['remind_minutes'] = ((string) $values['remind_minutes'] === '') ? null : (int) $values['remind_minutes'];
    }

    if (array_key_exists('fields', (array) $values)) {
        $data['fields'] = (array) $values['fields'];
    }

    if (array_key_exists('refs', (array) $values)) {
        $data['refs'] = array_map(function ($ref) {
            return '<#' . $ref . '>';
        }, array_values((array) $values['refs']));
    }

    if (array_key_exists('channel_id', (array) $values)) {
        $data['channel_id'] = (int) (((array) $values['channel_id'])[0] ?? 0);
    }

    return $data;
}

/**
 * Why this person may not apply a task change: the checks of New task and
 * of the task's own screen (who may change it, give it to these people,
 * file it in that channel).
 *
 * @param array  $viewer
 * @param string $action create | update
 * @param array  $record the task, for an update
 * @param array  $values
 * @return string why not, or ''
 */
function ws_ai_ws_task_check($viewer, $action, $record, $values)
{
    $check = ($action === 'create') ? ws_task_whole_new($viewer, $values) : ws_task_whole_next($viewer, (array) $record, $values);

    return $check['ok'] ? '' : (string) $check['error'];
}

/**
 * Why this person may not put this file on the task: the task they may
 * see, then the checks of the drawer's "Add a file" (ws_task_file_add_check()).
 *
 * @param array $viewer
 * @param array $values task_id, file_id, cover
 * @return string why not, or ''
 */
function ws_ai_ws_task_file_check($viewer, $values)
{
    $task = ws_task((int) (((array) ($values['task_id'] ?? array()))[0] ?? 0));

    if (!$task || !ws_can_see_task($viewer, $task)) {
        return lang('That task could not be found.');
    }

    $check = ws_task_file_add_check($viewer, $task, array('file_id' => (int) ($values['file_id'] ?? 0)), !empty($values['cover']));

    return $check['ok'] ? '' : (string) $check['error'];
}

/**
 * Why this person may not apply a note change: a new one within their own
 * limit, a change only to a note they own or that is shared with them to
 * change, not behind their notes lock (ws_note_save_check()).
 *
 * @param array  $viewer
 * @param string $action create | update
 * @param array  $record the note, for an update
 * @param array  $values title, body
 * @return string why not, or ''
 */
function ws_ai_ws_note_check($viewer, $action, $record, $values)
{
    $check = ws_note_save_check($viewer, ws_ai_ws_note_data($action, $record, $values));

    return $check['ok'] ? '' : (string) $check['error'];
}

/**
 * A note change's values as ws_note_save() takes them: only the fields
 * sent, and the note's id for a change in place. Pure.
 *
 * @param string $action create | update
 * @param array  $record the note, for an update
 * @param array  $values title, body
 * @return array
 */
function ws_ai_ws_note_data($action, $record, $values)
{
    $data = array();

    foreach (array('title', 'body') as $name) {
        if (array_key_exists($name, (array) $values)) {
            $data[$name] = (string) $values[$name];
        }
    }

    if ($action === 'update') {
        $data['note_id'] = (int) ($record['id'] ?? 0);
    }

    return $data;
}

/**
 * What propose_change's list of kinds says of a task or a note beyond its
 * fields: how a task is given to people and closed, how a note is changed
 * in place. '' for every other kind. Pure.
 *
 * @param string $type a kind of ws_change_types()
 * @return string a clause to add to the kind's line
 */
function ws_ai_ws_writes_guide($type)
{
    switch ((string) $type) {
        case 'task':
            return '. Give everything in one call with fields. assignees is the whole list of people on it, user ids from the list of people (members of the team only). Close a task with status done, or cancelled when it will not be done. A new one stands in this channel when channel_id is the id of this channel; use create when the request asks for a task to be made, propose_task when it asks for tasks to be suggested. Labels, a column, a department and task fields go by name or id; labels, refs and blocked_by are the whole list. A new one takes its steps in checklist. Before changing one read it with read_task: checklist_add adds items, item_checked and item_cleared tick or clear them, several in one change and beside a description too, which then keeps the "- [ ]" lines that stay. due_time HH:MM, estimate_minutes a number or 1.5 h, column not with another status, cover a picture the task tags, 0 its first picture, -1 none (on a task that is there)';

        case 'task_file':
            return '. Puts a file on a task as its "Add a file" does: file_id a file the conversation holds (an attachment, a canvas saved as a picture), task_id the task; cover true makes the picture its cover';

        case 'note':
            return '. update changes a note in place: read it with read_record type note first and send body as the whole new text, the parts left as they were included; title alone renames it';
    }

    return '';
}

/**
 * Labels by their names, for a change's card and its line.
 *
 * @param int[] $ids label ids
 * @return string
 */
function ws_change_label_names($ids)
{
    $ids = array_values(array_filter(array_map('intval', (array) $ids)));

    if (empty($ids) || !function_exists('ws_labels_ready') || !ws_labels_ready()) {
        return '';
    }

    return implode(', ', array_map('strval', (array) db_values("SELECT name FROM ws_labels WHERE id IN (" . implode(',', $ids) . ") ORDER BY name")));
}

/**
 * People by their names, for a change's card and its line: never a mention,
 * which would tell them.
 *
 * @param int[] $ids user ids
 * @return string
 */
function ws_change_people_names($ids)
{
    $names = array();

    foreach (array_filter(array_map('intval', (array) $ids)) as $id) {
        $names[] = ws_person_name($id);
    }

    return implode(', ', $names);
}
