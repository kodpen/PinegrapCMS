<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - task labels in the external API and MCP
 * (includes/workspace/labels.php): list the team's labels and a channel's,
 * make, change and archive them with the rights the panel asks, and set a
 * task's labels. Every write has a dry run.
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
 * The label routes, merged into ws_api_routes().
 *
 * @return array[]
 */
function ws_label_api_routes()
{
    $id = array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true);
    $tones = implode(', ', ws_label_tones());
    $fields = array(
        array('name' => 'name', 'in' => 'body', 'type' => 'string', 'max_length' => WS_LABEL_NAME_MAX, 'description' => 'The label\'s name, ' . WS_LABEL_NAME_MAX . ' characters at most; another label of the same place may not carry it (409 name_taken, case not counted).'),
        array('name' => 'tone', 'in' => 'body', 'type' => 'enum', 'values' => ws_label_tones(), 'description' => 'One of the look\'s eight tones: ' . $tones . '.'),
    );
    $errors = ' A refused value answers 422 validation_failed naming the field; a place at its limit is 409 limit_reached; a label of the team without the Workspace settings right, or of a channel the owner does not manage, is 403 forbidden.';

    $create_fields = $fields;
    $create_fields[0]['required'] = true;
    $create_fields[1]['description'] .= ' gray when left out.';
    $create_fields[] = array('name' => 'channel_id', 'in' => 'body', 'type' => 'int', 'min' => 0, 'description' => 'The channel the label is of, offered on its tasks only; 0 or left out for a label of the whole team.');

    return array(
        array(
            'id'          => 'workspace.labels.list',
            'method'      => 'GET',
            'path'        => '/workspace/labels',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_labels_list',
            'returns'     => array('list' => 'WorkspaceLabel'),
            'summary'     => 'Task labels',
            'description' => 'The labels tasks carry: the team\'s, offered on every task, then with channel_id the channel\'s own, offered on its tasks only, each in its order. The team keeps ' . WS_LABELS_TEAM_MAX . ' at most, a channel ' . WS_LABELS_CHANNEL_MAX . ', all in one page. An archived label stays on its tasks and is listed only with archived true. A channel the owner does not read is 404.',
            'params'      => array(
                array('name' => 'channel_id', 'in' => 'query', 'type' => 'int', 'min' => 0, 'description' => 'Add this channel\'s own labels after the team\'s.'),
                array('name' => 'archived', 'in' => 'query', 'type' => 'bool', 'default' => false, 'description' => 'Also the archived labels, after the others.'),
            ),
        ),

        array(
            'id'          => 'workspace.labels.create',
            'method'      => 'POST',
            'path'        => '/workspace/labels',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_labels_create',
            'dry_run'     => true,
            'status'      => 201,
            'returns'     => 'WorkspaceLabel',
            'summary'     => 'Make a label',
            'description' => 'Makes a label of the team, or of a channel with channel_id, at the end of its place\'s order.' . $errors,
            'params'      => $create_fields,
        ),

        array(
            'id'           => 'workspace.labels.update',
            'method'       => 'POST',
            'also_accepts' => array('PATCH'),
            'path'         => '/workspace/labels/{id}',
            'scope'        => 'workspace:write',
            'handler'      => 'ws_api_labels_update',
            'dry_run'      => true,
            'returns'      => 'WorkspaceLabel',
            'summary'      => 'Change a label',
            'description'  => 'Renames a label or gives it another tone; only the fields sent change, and every task carrying it shows the change. A label keeps its place. PATCH is accepted beside POST.' . $errors,
            'params'       => array_merge(array($id), $fields),
        ),

        array(
            'id'          => 'workspace.labels.archive',
            'method'      => 'POST',
            'path'        => '/workspace/labels/{id}/archive',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_labels_archive',
            'dry_run'     => true,
            'returns'     => 'WorkspaceLabel',
            'summary'     => 'Archive a label, or bring it back',
            'description' => 'Moves a label to the archive: it stays on the tasks that carry it and is no longer offered. archived false brings it back, which counts against its place\'s limit (409 limit_reached) and is refused while another active label of the place carries its name (409 name_taken). Labels are never deleted.' . $errors,
            'params'      => array($id, array('name' => 'archived', 'in' => 'body', 'type' => 'bool', 'default' => true, 'description' => 'false brings the label back.')),
        ),

        array(
            'id'           => 'workspace.tasks.labels.set',
            'method'       => 'POST',
            'also_accepts' => array('PUT'),
            'path'         => '/workspace/tasks/{id}/labels',
            'scope'        => 'tasks:write',
            'handler'      => 'ws_api_task_labels_set',
            'dry_run'      => true,
            'returns'      => 'WorkspaceTask',
            'summary'      => 'Set a task\'s labels',
            'description'  => 'Replaces the labels a task carries with the list sent (an empty list takes them all off), ' . WS_TASK_LABELS_MAX . ' at most. A label is the team\'s or the task\'s channel\'s own; an archived label may stay where it is but is not put on anew. Who may change the task may set its labels (403 forbidden otherwise). A refused list answers 422 validation_failed on labels. A change is announced as workspace.task.labels_changed. PUT is accepted beside POST.',
            'params'       => array(
                $id,
                array('name' => 'labels', 'in' => 'body', 'type' => 'list', 'of' => 'integer', 'max_items' => 50, 'required' => true, 'description' => 'The label ids the task carries afterwards, see GET /workspace/labels?channel_id=.'),
            ),
        ),
    );
}

// The fields of a label as ws_label_present() gives them, with can_change.
function ws_api_label_schema()
{
    return array(
        'id'         => 'integer',
        'name'       => 'string',
        'tone'       => 'string',
        'scope'      => 'string',
        'channel_id' => 'integer?',
        'position'   => 'integer',
        'archived'   => 'boolean',
        'can_change' => 'boolean',
    );
}

/**
 * The refusal for a label write.
 *
 * @param array $check ws_label_check() or ws_label_archive()
 */
function ws_api_label_refuse($check)
{
    $message = ws_label_error_text($check['error'], (int) ($check['channel_id'] ?? 0));
    $field = ((string) ($check['field'] ?? '') !== '') ? (string) $check['field'] : null;

    switch ((int) $check['status']) {
        case 403:
            api_fail(403, 'forbidden', $message);
            break;

        case 503:
            api_fail(503, 'service_unavailable', $message);
            break;

        case 500:
            api_fail(500, 'server_error', $message);
            break;

        case 409:
            api_fail(409, (string) $check['error'], $message, $field);
            break;

        default:
            api_fail_validation($message, $field);
    }
}

/**
 * A label the owner may see, or 404 (a channel's label of a channel the
 * owner does not read too).
 *
 * @param array $viewer
 * @param mixed $id
 * @return array
 */
function ws_api_label_or_404($viewer, $id)
{
    if (!ws_labels_ready()) {
        ws_api_label_refuse(array('status' => 503, 'error' => 'not_ready'));
    }

    $label = ws_label((int) $id);

    if (($label === null) || !ws_label_can_read($viewer, (int) $label['channel_id'])) {
        api_fail_not_found(lang('Label'));
    }

    if ((int) $label['channel_id'] > 0) {
        ws_api_claude_channel_stop(ws_channel((int) $label['channel_id']));
    }

    return $label;
}

/**
 * The fields of a label write that were sent.
 *
 * @param array $params
 * @return array
 */
function ws_api_label_input($params)
{
    $data = array();

    foreach (array('name', 'tone') as $field) {
        if (array_key_exists($field, $params) && ($params[$field] !== null)) {
            $data[$field] = $params[$field];
        }
    }

    return $data;
}

function ws_api_labels_list($params)
{
    $viewer = ws_api_viewer();
    $channel_id = (int) ($params['channel_id'] ?? 0);

    if (($channel_id > 0) && !ws_label_can_read($viewer, $channel_id)) {
        api_fail_not_found(lang('Channel'));
    }

    if ($channel_id > 0) {
        ws_api_claude_channel_stop(ws_channel($channel_id));
    }

    $archived = !empty($params['archived']);
    $rows = ws_labels_rows(0, $archived);

    if ($channel_id > 0) {
        $rows = array_merge($rows, ws_labels_rows($channel_id, $archived));
    }

    $out = array();

    foreach ($rows as $row) {
        $out[] = ws_label_present($row, $viewer);
    }

    api_ok_list($out, WS_LABELS_TEAM_MAX + WS_LABELS_CHANNEL_MAX, null, count($out));
}

function ws_api_labels_create($params)
{
    $viewer = ws_api_viewer();
    $channel_id = (int) ($params['channel_id'] ?? 0);

    if (($channel_id > 0) && !ws_label_can_read($viewer, $channel_id)) {
        api_fail_not_found(lang('Channel'));
    }

    if ($channel_id > 0) {
        ws_api_claude_channel_stop(ws_channel($channel_id));
    }

    $data = ws_api_label_input($params);
    $check = ws_label_check($viewer, $data, null, $channel_id);

    if (!$check['ok']) {
        ws_api_label_refuse($check);
    }

    api_dry_run_stop('created', 'workspace_label', array('name' => $check['sets']['name'], 'channel_id' => $channel_id));

    $saved = ws_label_save($viewer, $data, null, $channel_id);

    if (!$saved['ok']) {
        ws_api_label_refuse($saved);
    }

    api_ok(ws_label_present(ws_label($saved['id']), $viewer), 201);
}

function ws_api_labels_update($params)
{
    $viewer = ws_api_viewer();
    $label = ws_api_label_or_404($viewer, $params['id']);
    $data = ws_api_label_input($params);
    $check = ws_label_check($viewer, $data, $label);

    if (!$check['ok']) {
        ws_api_label_refuse($check);
    }

    api_dry_run_stop('updated', 'workspace_label', array('id' => (int) $label['id'], 'fields' => array_keys($check['sets'])));

    $saved = ws_label_save($viewer, $data, $label);

    if (!$saved['ok']) {
        ws_api_label_refuse($saved);
    }

    api_ok(ws_label_present(ws_label($label['id']), $viewer));
}

function ws_api_labels_archive($params)
{
    $viewer = ws_api_viewer();
    $label = ws_api_label_or_404($viewer, $params['id']);
    $archive = !array_key_exists('archived', $params) || ($params['archived'] === null) || !empty($params['archived']);
    $check = ws_label_archive($viewer, $label, $archive, false);

    if (!$check['ok']) {
        ws_api_label_refuse($check);
    }

    api_dry_run_stop($archive ? 'archived' : 'restored', 'workspace_label', array('id' => (int) $label['id']));

    $done = ws_label_archive($viewer, $label, $archive);

    if (!$done['ok']) {
        ws_api_label_refuse($done);
    }

    api_ok(ws_label_present(ws_label($label['id']), $viewer));
}

function ws_api_task_labels_set($params)
{
    $viewer = ws_api_viewer();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

    $task = ws_api_task_or_404($viewer, $params['id']);
    $data = array('labels' => (array) ($params['labels'] ?? array()));
    $checked = ws_task_update_check($viewer, $task, $data);

    if (!$checked['ok']) {
        ws_api_task_refused($checked);
    }

    api_dry_run_stop('updated', 'workspace_task', array('id' => (int) $task['id'], 'fields' => array('labels'), 'labels' => $checked['clean']['labels']));

    $result = ws_task_update($viewer, $task, $data, ws_api_writer_app_id());

    if (!$result['ok']) {
        ws_api_task_refused($result);
    }

    api_ok(ws_api_task_present($viewer, ws_task($task['id'])));
}
