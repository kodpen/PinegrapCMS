<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a task's own checklist item by item in the external API and
 * MCP (includes/workspace/task_work.php): the items GET /workspace/tasks/{id}
 * answers with their ticks and the sub-tasks made of them, an item ticked or
 * cleared, and an item added, as the task drawer's list does. Every write has
 * a dry run and goes through the panel's own check.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL') && !defined('PG_INIT_LOADED')) {
    exit;
}

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The checklist routes, merged into ws_api_routes().
 *
 * @return array[]
 */
function ws_task_checklist_api_routes()
{
    $id = array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true);
    $refused = ' Whoever may change the task may (403 forbidden otherwise). A dry run makes the same checks.';

    return array(
        array(
            'id'          => 'workspace.tasks.check',
            'method'      => 'POST',
            'path'        => '/workspace/tasks/{id}/check',
            'scope'       => 'tasks:write',
            'handler'     => 'ws_api_task_checklist_tick',
            'dry_run'     => true,
            'returns'     => 'WorkspaceTaskChecklist',
            'summary'     => 'Tick an item of a task\'s checklist',
            'description' => 'Ticks one item of the task\'s own checklist (a "- [ ] " line of its description), or clears it with checked false, as the box in the task drawer does; answers with the checklist. The tick is the owner\'s, whatever the caller, and moves checklist_done. Refused (422): an item the list no longer has, an item made a sub-task (it is ticked while its sub-task is done).' . $refused . ' A dry run\'s detail.changes is false when the item already is as asked.',
            'details'     => 'items on GET /workspace/tasks/{id} counts the items from 0 in the order of the description; an item with follows true is refused, one of a cancelled sub-task (follows false) is accepted. A list the task carries from a channel message (checklist_message_id) is ticked on the message with POST /workspace/messages/{id}/checks. A tick or clear that changes the item is announced as workspace.task.updated with changed ticks; asking for what the item already is writes nothing and announces nothing.',
            'params'      => array(
                $id,
                array('name' => 'item', 'in' => 'body', 'type' => 'int', 'min' => 0, 'required' => true, 'description' => 'The item, counted from 0 in the order of the description.'),
                array('name' => 'checked', 'in' => 'body', 'type' => 'bool', 'description' => 'true (the default) ticks the item, false clears it.'),
            ),
        ),

        array(
            'id'          => 'workspace.tasks.items.create',
            'method'      => 'POST',
            'path'        => '/workspace/tasks/{id}/items',
            'scope'       => 'tasks:write',
            'handler'     => 'ws_api_task_checklist_add',
            'dry_run'     => true,
            'status'      => 201,
            'returns'     => 'WorkspaceTaskChecklist',
            'summary'     => 'Add an item to a task\'s checklist',
            'description' => 'Adds one unticked item after the last item of the task\'s own checklist, or at the end of its description when it has none, as "Add an item" in the task drawer does; answers with the checklist. The description is saved as POST /workspace/tasks/{id} saves it (workspace.task.updated), so the ticks keep their items. Refused (422 on text): empty text, a description that would pass 8000 characters.' . $refused . ' A dry run\'s detail gives the new item\'s number.',
            'params'      => array(
                $id,
                array('name' => 'text', 'in' => 'body', 'type' => 'string', 'max_length' => 500, 'required' => true, 'description' => 'The item\'s words, on one line: runs of spaces and line breaks are made one space.'),
            ),
        ),
    );
}

/**
 * The items of a task's own checklist as the API answers them. Pure.
 *
 * @param array[] $items    ws_checklist_items() of the description
 * @param array   $ticks    item => [checked, user_id, name, updated_at] (ws_task_checks_map())
 * @param array   $subtasks item => the sub-task row made of it (ws_subtask_items_of())
 * @return array[]
 */
function ws_api_task_checklist_items($items, $ticks, $subtasks)
{
    $out = array();

    foreach ($items as $item) {
        $index = (int) $item['index'];
        $sub = $subtasks[$index] ?? null;
        $tick = $ticks[$index] ?? null;
        $follows = $sub && ws_subtask_follows($sub);

        if ($follows) {
            // A sub-task's item follows the sub-task and takes no tick; a
            // cancelled one's item counts by its own tick.
            $checked = ((string) $sub['status'] === 'done');
            $tick = null;
        } else {
            $checked = $tick ? (bool) $tick['checked'] : (bool) $item['checked'];
        }

        $out[] = array(
            'item'           => $index,
            'text'           => (string) $item['text'],
            'checked'        => $checked,
            'by'             => ($tick && ((int) $tick['user_id'] > 0)) ? array('id' => (int) $tick['user_id'], 'name' => (string) $tick['name']) : null,
            'at'             => $tick ? api_time((int) ($tick['updated_at'] ?? 0)) : null,
            'task_id'        => $sub ? (int) $sub['id'] : null,
            'follows'        => $follows,
            'subtask_status' => $sub ? (string) ($sub['status'] ?? '') : null,
        );
    }

    return $out;
}

/**
 * A task's checklist as the API answers it: the counts, its own items, and
 * the channel message whose list it carries when the reader may open it.
 *
 * @param array $viewer
 * @param array $task
 * @return array
 */
function ws_api_task_checklist($viewer, $task)
{
    $ticks = ws_task_checks_map(array($task['id']));
    $message = ws_task_checklist_message($task);

    return array(
        'task_id'              => (int) $task['id'],
        'checklist_done'       => (int) ($task['items_done'] ?? 0),
        'checklist_total'      => (int) ($task['items_total'] ?? 0),
        'items'                => ws_api_task_checklist_items(ws_checklist_items($task['description']), $ticks[(int) $task['id']] ?? array(), ws_subtask_items_of($task)),
        'checklist_message_id' => ($message && ws_can_read_channel($viewer, ws_channel($message['channel_id']))) ? (int) $message['id'] : null,
    );
}

// What the checklist routes answer.
function ws_api_task_checklist_schema()
{
    return array(
        'task_id'              => 'integer',
        'checklist_done'       => 'integer',
        'checklist_total'      => 'integer',
        'items'                => array('WorkspaceTaskChecklistItem'),
        'checklist_message_id' => 'integer?',
    );
}

// One item: by and at are who ticked or cleared it last and when, null for
// an item nobody has touched; task_id is the sub-task made of it. follows is
// true while that sub-task is not cancelled: the item is locked to it and
// takes no tick. A plain item and one of a cancelled sub-task are false and
// take a tick. subtask_status is the sub-task's status, null without one.
function ws_api_task_checklist_item_schema()
{
    return array(
        'item'           => 'integer',
        'text'           => 'string',
        'checked'        => 'boolean',
        'by'             => 'object?',
        'at'             => 'string?',
        'task_id'        => 'integer?',
        'follows'        => 'boolean',
        'subtask_status' => 'string?',
    );
}

function ws_api_task_checklist_tick($params)
{
    $viewer = ws_api_viewer();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

    $task = ws_api_task_or_404($viewer, $params['id']);
    $item = (int) $params['item'];
    $checked = !array_key_exists('checked', $params) || !empty($params['checked']);

    $check = ws_task_check_set_check($viewer, $task, $item);

    if (!$check['ok']) {
        ws_api_task_refused($check);
    }

    $changes = ws_api_task_checklist_tick_changes(ws_api_task_checklist($viewer, $task)['items'], $item, $checked);

    api_dry_run_stop('updated', 'workspace_task_check', array(
        'task_id' => (int) $task['id'],
        'item'    => $item,
        'checked' => $checked,
        'changes' => $changes,
    ));

    // The write stores a new tick row on every call and announces
    // workspace.task.updated (ticks); an item already as asked keeps its tick.
    if ($changes) {
        $result = ws_task_check_set($viewer, $task, $item, $checked);

        if (!$result['ok']) {
            ws_api_task_refused($result);
        }
    }

    api_ok(ws_api_task_checklist($viewer, ws_task($task['id'])));
}

/**
 * Whether ticking or clearing an item changes it: false when the item
 * already is as asked. Pure.
 *
 * @param array[] $items   ws_api_task_checklist_items()
 * @param int     $item
 * @param bool    $checked
 * @return bool
 */
function ws_api_task_checklist_tick_changes($items, $item, $checked)
{
    foreach ((array) $items as $entry) {
        if ((int) $entry['item'] === (int) $item) {
            return ((bool) $entry['checked'] !== (bool) $checked);
        }
    }

    return true;
}

function ws_api_task_checklist_add($params)
{
    $viewer = ws_api_viewer();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

    $task = ws_api_task_or_404($viewer, $params['id']);
    $text = (string) $params['text'];

    $check = ws_task_item_add_check($viewer, $task, $text);

    if (!$check['ok']) {
        ws_api_task_refused(array('error' => $check['error'], 'field' => 'text'));
    }

    api_dry_run_stop('created', 'workspace_task_item', array(
        'task_id' => (int) $task['id'],
        'item'    => (int) $check['item'],
    ));

    $result = ws_task_item_add($viewer, $task, $text, ws_api_writer_app_id());

    if (!$result['ok']) {
        ws_api_task_refused(array('error' => $result['error'], 'field' => 'text'));
    }

    api_ok(ws_api_task_checklist($viewer, ws_task($task['id'])), 201);
}
