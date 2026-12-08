<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a task's files, cover and Duplicate in the external API and
 * MCP: the files GET /workspace/tasks/{id} answers as objects with the
 * message a token fetches each through, the cover chosen or cleared as the
 * drawer's "Use as cover" does, and a copy made as the task menu's
 * "Duplicate" fills New task. Every write has a dry run and goes through the
 * panel's own check.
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
 * The cover and Duplicate routes, merged into ws_api_routes().
 *
 * @return array[]
 */
function ws_task_files_api_routes()
{
    $id = array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true);

    return array(
        array(
            'id'          => 'workspace.tasks.cover',
            'method'      => 'POST',
            'path'        => '/workspace/tasks/{id}/cover',
            'scope'       => 'tasks:write',
            'handler'     => 'ws_api_task_cover',
            'dry_run'     => true,
            'returns'     => 'WorkspaceTask',
            'summary'     => 'Choose or clear a task\'s cover',
            'description' => 'Sets the picture its Board card shows, as "Use as cover" in the task drawer\'s Files does: file_id a picture the task tags (an id of its files), 0 back to the first picture it tags (or its first product\'s), -1 no cover. Answers with the task; cover says what shows now. Refused (422 on file_id): a file the task does not tag, one that is not a picture (jpg, png, gif, webp, avif), one the owner may not open; a site whose database is not upgraded yet. Whoever may change the task may (403 forbidden otherwise). A dry run makes the same checks; its detail.changes is false when the choice already is as asked.',
            'details'     => 'Announced as workspace.task.updated with changed cover. A file stops being the cover when the task no longer tags it; the choice falls back to the first picture.',
            'params'      => array(
                $id,
                array('name' => 'file_id', 'in' => 'body', 'type' => 'int', 'min' => -1, 'required' => true, 'description' => 'A picture of the task\'s files, 0 for the first picture, -1 for none.'),
            ),
        ),

        array(
            'id'          => 'workspace.tasks.duplicate',
            'method'      => 'POST',
            'path'        => '/workspace/tasks/{id}/duplicate',
            'scope'       => 'tasks:write',
            'handler'     => 'ws_api_task_duplicate',
            'dry_run'     => true,
            'returns'     => 'WorkspaceTask',
            'status'      => 201,
            'summary'     => 'Duplicate a task',
            'description' => 'Makes a new task from one the owner may see, as "Duplicate" in the task menu fills New task: title, description (its checklist unticked), people, priority, department, channel, labels, its values of the channel\'s own fields and the chosen cover, in its column while that column is a to do one. Never copied: dates, repeat, reminder, estimate, notes, time spent, links, approvals, sub-tasks; the copy starts todo. It is made as POST /workspace/tasks makes a task (its card posted in the channel, workspace.task.created), with the same refusals. Send an Idempotency-Key so a retried call does not make two copies.',
            'details'     => 'title replaces the copy\'s title. A dry run makes the same checks as POST /workspace/tasks and its detail adds copy_of, the task copied.',
            'params'      => array(
                $id,
                array('name' => 'title', 'in' => 'body', 'type' => 'string', 'max_length' => 255, 'description' => 'The copy\'s title; left out, the task\'s own.'),
                array('name' => 'force', 'in' => 'body', 'type' => 'bool', 'description' => 'Hand the copy to people on leave anyway, for an owner who may override, as POST /workspace/tasks takes it.'),
            ),
        ),
    );
}

/**
 * A task's files as the API answers them: in tag order, the deleted ones
 * left out, each with the message a token fetches it through. Pure.
 *
 * @param array[] $files    ws_task_files_detail() files
 * @param array   $messages file id => message id (ws_task_files_messages())
 * @param callable $url     message id => the address a token fetches it at
 * @return array[]
 */
function ws_api_task_files($files, $messages, $url = 'ws_api_file_url')
{
    $out = array();

    foreach ((array) $files as $file) {
        $file_id = (int) $file['id'];
        $message_id = (!empty($file['known']) && isset($messages[$file_id])) ? (int) $messages[$file_id] : null;

        $out[] = array(
            'id'         => $file_id,
            'name'       => (string) $file['name'],
            'kind'       => ws_file_kind($file['name']),
            'size'       => (int) $file['size'],
            'picture'    => !empty($file['picture']),
            'cover'      => !empty($file['cover']),
            'message_id' => $message_id,
            'api_url'    => ($message_id !== null) ? call_user_func($url, $message_id) : null,
        );
    }

    return $out;
}

// One file of a task: message_id is the channel message that carries it,
// null when the owner reads none; api_url fetches it with the same token
// (GET /workspace/messages/{id}/file, scope workspace:read).
function ws_api_task_file_schema()
{
    return array(
        'id'         => 'integer',
        'name'       => 'string',
        'kind'       => 'string',
        'size'       => 'integer',
        'picture'    => 'boolean',
        'cover'      => 'boolean',
        'message_id' => 'integer?',
        'api_url'    => 'string?',
    );
}

function ws_api_task_cover($params)
{
    $viewer = ws_api_viewer();
    $task = ws_api_task_or_404($viewer, $params['id']);
    $file_id = (int) $params['file_id'];

    $check = ws_task_cover_check($viewer, $task, $file_id);

    if (!$check['ok'] && $check['forbidden']) {
        api_fail(403, 'forbidden', $check['error']);
    }

    if (!$check['ok']) {
        api_fail_validation($check['error'], 'file_id');
    }

    api_dry_run_stop('updated', 'workspace_task_cover', array(
        'task_id'       => (int) $task['id'],
        'cover_file_id' => $file_id,
        'changes'       => ((int) ($task['cover_file_id'] ?? 0) !== $file_id),
    ));

    ws_task_cover_write($task, $file_id);

    api_ok(ws_api_task_present($viewer, ws_task($task['id'])));
}

/**
 * The body POST /workspace/tasks is given for a copy: the task menu's
 * Duplicate defaults (ws_task_duplicate_defaults()), its column only while
 * that column holds to do tasks, as the copy starts todo. Pure.
 *
 * @param array      $defaults ws_task_duplicate_defaults()
 * @param array|null $stage    ws_task_stage() of the task copied
 * @param array      $params   the call's own body (title, force)
 * @return array
 */
function ws_api_task_duplicate_body($defaults, $stage, $params)
{
    $body = array(
        'title'       => (string) $defaults['title'],
        'description' => (string) $defaults['description'],
        'status'      => 'todo',
        'priority'    => (string) $defaults['priority'],
        'assignees'   => (array) $defaults['assignees'],
        'labels'      => (array) $defaults['labels'],
        'copy_of'     => (int) $defaults['copy_of'],
    );

    if ((int) $defaults['department_id'] > 0) {
        $body['department_id'] = (int) $defaults['department_id'];
    }

    if ((int) $defaults['channel_id'] > 0) {
        $body['channel_id'] = (int) $defaults['channel_id'];

        if (isset($defaults['fields'])) {
            $body['fields'] = (array) $defaults['fields'];
        }

        if (isset($defaults['stage_id']) && $stage && ((int) $stage['id'] === (int) $defaults['stage_id']) && ((string) $stage['status'] === 'todo')) {
            $body['column'] = (string) (int) $defaults['stage_id'];
        }
    }

    if (isset($defaults['cover_file_id'])) {
        $body['copy_cover'] = (int) $defaults['cover_file_id'];
    }

    if (trim((string) ($params['title'] ?? '')) !== '') {
        $body['title'] = (string) $params['title'];
    }

    if (!empty($params['force'])) {
        $body['force'] = true;
    }

    return $body;
}

function ws_api_task_duplicate($params)
{
    $viewer = ws_api_viewer();
    $task = ws_api_task_or_404($viewer, $params['id']);
    $id = (int) $task['id'];
    $description = ws_recurrence_description($task);
    $labels = array();

    // A label moved to the archive is not given again; POST /workspace/tasks
    // would refuse it.
    foreach ((array) (ws_task_labels_map(array($id))[$id] ?? array()) as $label) {
        if (!is_array($label) || empty($label['archived'])) {
            $labels[] = is_array($label) ? (int) ($label['id'] ?? 0) : (int) $label;
        }
    }

    $defaults = ws_task_duplicate_defaults(
        $task,
        $description,
        ws_task_assignees_map(array($id))[$id] ?? array(),
        $labels,
        ws_refs_resolve($viewer, ws_tokens($description)),
        ws_task_field_values($task)
    );

    // Made, refused and rehearsed as POST /workspace/tasks.
    ws_api_tasks_create(ws_api_task_duplicate_body($defaults, ws_task_stage($task), $params));
}
