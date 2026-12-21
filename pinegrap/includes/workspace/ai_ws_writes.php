<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Workspace's writes an assistant proposes through the kinds
 * of changes.php: a task made, changed, given to people or closed, a note on
 * a task, a note written or changed in place. Pinegrap AI proposes one with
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

    $hint = function_exists('pg_agent_guide_hint') ? pg_agent_guide_hint('insufficient_scope') : null;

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

    if (array_key_exists('assignees', (array) $values)) {
        $data['assignees'] = array_values(array_map('intval', (array) $values['assignees']));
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
    $data = ws_ai_ws_task_data($values);
    $check = ($action === 'create') ? ws_task_create_check($viewer, $data) : ws_task_update_check($viewer, (array) $record, $data);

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
            return '. assignees is the whole list of people on it, user ids from the list of people (members of the team only). Close a task with status done, or cancelled when it will not be done. A new one stands in this channel when channel_id is the id of this channel; use create when the request asks for a task to be made, propose_task when it asks for tasks to be suggested';

        case 'note':
            return '. update changes a note in place: read it with read_record type note first and send body as the whole new text, the parts left as they were included; title alone renames it';
    }

    return '';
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
