<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a task's files, cover and Duplicate in the external API and
 * MCP: the files GET /workspace/tasks/{id} answers as objects with the
 * message a token fetches each through, a file added as the drawer's "Add a
 * file" adds it, the cover chosen or cleared as the drawer's "Use as cover"
 * does, and a copy made as the task menu's "Duplicate" fills New task. Every write has a dry run and goes through the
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
 * The file, cover and Duplicate routes, merged into ws_api_routes().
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
            'id'          => 'workspace.tasks.files.create',
            'method'      => 'POST',
            'path'        => '/workspace/tasks/{id}/files',
            'scope'       => 'tasks:write',
            'handler'     => 'ws_api_task_files_create',
            'dry_run'     => true,
            'returns'     => 'WorkspaceTask',
            'status'      => 201,
            'form_file'   => 'file',
            'summary'     => 'Add a file to a task',
            'description' => 'Adds a file to a task as "Add a file" in the task drawer does: the file is posted in the task\'s channel with the task\'s tag for words, then tagged at the end of its description (the checklist keeps its ticks); cover true chooses it as the cover in the same call. Send the file as a form part named file, as content_base64 with name (at most 1 MB as an MCP tool), or file_id, a file of the site the owner may open, of which a copy is posted. Answers with the task. Whoever may change the task and post in its channel may (403 otherwise). A dry run makes the same checks and keeps nothing.',
            'details'     => 'A task in no channel is 422 on id. The file meets the checks POST /workspace/channels/{id}/files makes (size limit, refused types, a picture that is a picture), 422 on file, content_base64 or file_id; a file not found, in the Recycle Bin or that the owner may not open is 422 on file_id. cover with a file that is no picture (jpg, png, gif, webp, avif) is 422 on cover. A description with no room for the tag (8000 characters) is 422. The message is written as POST /workspace/channels/{id}/files writes it; the task is announced as workspace.task.updated, the cover with changed cover. Send an Idempotency-Key so a retry does not add the file twice. A dry run\'s detail gives the channel and the file\'s name, kind and size.',
            'params'      => array(
                $id,
                array('name' => 'name', 'in' => 'body', 'type' => 'string', 'max_length' => 200, 'description' => 'The file\'s name with its extension. Required with content_base64; a form part\'s own file name is used when it is left out.'),
                array('name' => 'content_base64', 'in' => 'body', 'type' => 'string', 'description' => 'The file, base64 encoded, in a JSON body. Leave it out when the file is a form part named file or file_id.'),
                array('name' => 'file_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'description' => 'A file of the site the owner may open (a channel\'s file, the file manager\'s), posted again as a copy.'),
                array('name' => 'cover', 'in' => 'body', 'type' => 'bool', 'description' => 'true chooses the file, a picture, as the task\'s cover.'),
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

/**
 * Adds a file to a task as the drawer's "Add a file" does
 * (ws_task_file_add()): an upload, or a copy of a file the owner may open.
 */
function ws_api_task_files_create($params)
{
    $viewer = ws_api_viewer();
    $task = ws_api_task_or_404($viewer, $params['id']);
    $writer = ws_api_message_writer();
    $options = array('app_id' => $writer['app_id'], 'via_client_id' => $writer['via_client_id']);

    // The person's limit is met before the file is read, as a post's is.
    if (($writer['app_id'] === 0) && ws_rate_limited($viewer['id'])) {
        api_fail_validation(lang('You are sending messages too quickly. Please wait a moment.'));
    }

    $file_id = (int) ($params['file_id'] ?? 0);

    if ($file_id > 0) {
        if (((string) ($params['content_base64'] ?? '') !== '') || ((api_send_hook() === null) && isset($_FILES['file']))) {
            api_fail_validation(lang('Send the file once: as a form part, as content_base64 or as file_id.'), 'file_id');
        }

        $file = array('file_id' => $file_id);
    } else {
        $upload = ws_api_upload_input($params);
        $file = array(
            'name'  => $upload['name'],
            'bytes' => isset($upload['bytes']) ? $upload['bytes'] : ws_upload_decode($upload['base64']),
            'field' => $upload['field'],
        );
    }

    $cover = !empty($params['cover']);
    $check = ws_task_file_add_check($viewer, $task, $file, $cover, $options);

    if (!$check['ok'] && $check['forbidden']) {
        api_fail(403, 'forbidden', $check['error']);
    }

    if (!$check['ok']) {
        api_fail_validation($check['error'], ($check['field'] !== '') ? $check['field'] : null);
    }

    api_dry_run_stop('created', 'workspace_task_file', array(
        'task_id'    => (int) $task['id'],
        'channel_id' => (int) $check['channel']['id'],
        'file'       => array('name' => mb_substr((string) $check['name'], 0, 200), 'kind' => ws_file_kind($check['name']), 'size' => strlen((string) $check['binary'])),
        'cover'      => $cover,
    ));

    unset($check);

    $result = ws_task_file_add($viewer, $task, $file, $cover, $options);

    if (!$result['ok']) {
        if ($result['error'] === lang('The file could not be saved.')) {
            api_fail_server($result['error']);
        }

        api_fail_validation($result['error'], ($result['field'] !== '') ? $result['field'] : null);
    }

    api_ok(ws_api_task_present($viewer, ws_task($task['id'])), 201);
}
