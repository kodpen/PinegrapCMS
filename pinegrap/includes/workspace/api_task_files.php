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
            'description' => 'Sets the picture its Board card shows, as "Use as cover" in the task drawer does: file_id a picture the task tags, 0 back to the first picture, -1 no cover. Answers with the task. Refused (422 on file_id): a file the task does not tag or that is no picture the owner may open. Whoever may change the task may (403 otherwise). A dry run makes the same checks; detail.changes is false when nothing changes.',
            'details'     => 'A picture is jpg, png, gif, webp or avif. 0 falls back to the first picture the task tags, or its first product\'s. A site whose database is not upgraded yet answers 422. Announced as workspace.task.updated with changed cover when the choice changes; the cover already chosen writes nothing. A file stops being the cover when the task no longer tags it; the choice falls back to the first picture.',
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
            'description' => 'Makes a new task from one the owner may see, as "Duplicate" in the task menu does: title, description (checklist unticked), people, priority, department, channel, labels, field values and the chosen cover; it starts todo. Dates, repeat, reminder, estimate, notes, time, links, approvals and sub-tasks are not copied. Made, refused and rehearsed as POST /workspace/tasks. Send an Idempotency-Key so a retry does not make two copies.',
            'details'     => 'The copy stays in its column while that column is a to do one. A label moved to the archive is left out. Its card is posted in the channel and it is announced as workspace.task.created. title replaces the copy\'s title. A dry run\'s detail adds copy_of, the task copied.',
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

    $changes = ws_api_task_cover_changes($task, $file_id);

    api_dry_run_stop('updated', 'workspace_task_cover', array(
        'task_id'       => (int) $task['id'],
        'cover_file_id' => $file_id,
        'changes'       => $changes,
    ));

    // The write moves the task's updated_at and announces
    // workspace.task.updated (cover); the same choice again writes nothing.
    if ($changes) {
        ws_task_cover_write($task, $file_id);
    }

    api_ok(ws_api_task_present($viewer, ws_task($task['id'])));
}

/**
 * Whether a cover choice changes the task's: false when it is the stored
 * one already. Pure.
 *
 * @param array $task    the ws_tasks row
 * @param int   $file_id a tagged picture, 0 the first picture, -1 none
 * @return bool
 */
function ws_api_task_cover_changes($task, $file_id)
{
    return ((int) ($task['cover_file_id'] ?? 0) !== (int) $file_id);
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
