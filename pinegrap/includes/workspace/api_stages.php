<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a channel's own board columns in the external API and MCP
 * (includes/workspace/channel_stages.php): read a channel's columns, add,
 * change, move and delete them with the right the Board tab asks, and put a
 * task in a column. Every write has a dry run and goes through the panel's
 * own check.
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
 * The column routes, merged into ws_api_routes().
 *
 * @return array[]
 */
function ws_stage_api_routes()
{
    $id = array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true);
    $column = array('name' => 'column', 'in' => 'path', 'type' => 'string', 'max_length' => 12, 'required' => true, 'description' => 'The column\'s id, or a status key (todo, doing, waiting, done, cancelled) for the first column of that status, which is how a board that made no column of its own names its five.');
    $tones = implode(', ', ws_channel_stage_tones());
    $name = array('name' => 'name', 'in' => 'body', 'type' => 'string', 'max_length' => WS_CHANNEL_STAGE_NAME_MAX, 'description' => 'The column\'s name, ' . WS_CHANNEL_STAGE_NAME_MAX . ' characters at most; spaces are folded.');
    $tone = array('name' => 'tone', 'in' => 'body', 'type' => 'enum', 'values' => ws_channel_stage_tones(), 'description' => 'The colour of its dot: ' . $tones . '.');
    $limit = array('name' => 'work_limit', 'in' => 'body', 'type' => 'int', 'min' => 0, 'max' => WS_CHANNEL_STAGE_LIMIT_MAX, 'description' => 'The open tasks the column should hold at most, shown as "7/5" over it; nothing is refused. 0 for none; a done or cancelled column takes none.');
    $errors = ' A dry run\'s detail says what would change (for a delete, tasks_go_to names the column that takes the tasks). The first change on a board that made no column writes its five columns first. Who may change the channel\'s settings manages its columns (403 forbidden otherwise); a discussion or a guest\'s room has no board (404). A refused value answers 422 validation_failed naming the field.';

    $add_name = $name;
    $add_name['required'] = true;

    return array(
        array(
            'id'          => 'workspace.channels.columns.list',
            'method'      => 'GET',
            'path'        => '/workspace/channels/{id}/columns',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_channel_columns_list',
            'returns'     => array('list' => 'WorkspaceBoardColumn'),
            'summary'     => 'A channel\'s board columns',
            'description' => 'The columns of a channel\'s Board tab in their order, each tied to one of the five task statuses. Several columns may share todo, doing, waiting or done; cancelled keeps one. A board that made no column of its own lists the five statuses with id 0 (own false); a task\'s stage on GET /workspace/tasks/{id} names its column. At most ' . WS_CHANNEL_STAGES_MAX . ', all in one page. A discussion or a guest\'s room has no board: 404.',
            'params'      => array($id),
        ),

        array(
            'id'          => 'workspace.channels.columns.create',
            'method'      => 'POST',
            'path'        => '/workspace/channels/{id}/columns',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_channel_columns_create',
            'dry_run'     => true,
            'status'      => 201,
            'returns'     => 'WorkspaceBoardColumn',
            'summary'     => 'Add a board column',
            'description' => 'Adds a column after the last column of its status, as "Add a column" on the Board tab does. cancelled keeps a single column; a board holds ' . WS_CHANNEL_STAGES_MAX . ' at most.',
            'details'     => trim($errors),
            'params'      => array(
                $id,
                $add_name,
                array('name' => 'status', 'in' => 'body', 'type' => 'enum', 'values' => array_keys(ws_task_statuses()), 'required' => true, 'description' => 'The task status the column stands for: a task put in it takes this status.'),
                array('description' => $tone['description'] . ' The status\'s colour when left out.') + $tone,
                $limit,
            ),
        ),

        array(
            'id'           => 'workspace.channels.columns.update',
            'method'       => 'POST',
            'also_accepts' => array('PATCH'),
            'path'         => '/workspace/channels/{id}/columns/{column}',
            'scope'        => 'workspace:write',
            'handler'      => 'ws_api_channel_columns_update',
            'dry_run'      => true,
            'returns'      => 'WorkspaceBoardColumn',
            'summary'      => 'Change a board column',
            'description'  => 'Renames a column, gives it another colour or a work limit; only the fields sent change. Its status never changes: add a column of the other status and delete this one. PATCH is accepted beside POST.',
            'details'     => trim($errors),
            'params'       => array($id, $column, $name, $tone, $limit),
        ),

        array(
            'id'          => 'workspace.channels.columns.move',
            'method'      => 'POST',
            'path'        => '/workspace/channels/{id}/columns/{column}/move',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_channel_columns_move',
            'dry_run'     => true,
            'returns'     => array('list' => 'WorkspaceBoardColumn'),
            'summary'     => 'Move a board column',
            'description' => 'Moves a column one place left or right among the columns of its own status (the statuses keep their order); answers with the board\'s columns. A column at the edge of its status is 422.',
            'details'     => trim($errors),
            'params'      => array($id, $column, array('name' => 'direction', 'in' => 'body', 'type' => 'enum', 'values' => array('left', 'right'), 'required' => true)),
        ),

        array(
            'id'          => 'workspace.channels.columns.delete',
            'method'      => 'POST',
            'path'        => '/workspace/channels/{id}/columns/{column}/delete',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_channel_columns_delete',
            'dry_run'     => true,
            'returns'     => array('list' => 'WorkspaceBoardColumn'),
            'summary'     => 'Delete a board column',
            'description' => 'Deletes a column; its tasks go to the nearest column of the same status on its left (else on its right), keep their status and send no event. The last column of a status cannot be deleted (422). Answers with the board\'s columns.',
            'details'     => trim($errors),
            'params'      => array($id, $column),
        ),

        array(
            'id'          => 'workspace.tasks.column.set',
            'method'      => 'POST',
            'path'        => '/workspace/tasks/{id}/column',
            'scope'       => 'tasks:write',
            'handler'     => 'ws_api_task_column_set',
            'dry_run'     => true,
            'returns'     => 'WorkspaceTask',
            'summary'     => 'Put a task in a board column',
            'description' => 'Puts a task in a column of its channel\'s board, as a drop on the Board tab does. A column of another status changes the task\'s status as setting status does (refusals, the people told, workspace.task.status_changed); a column of the same status changes only the column. Either is announced as workspace.task.column_changed. A status set any other way puts the task in the first column of that status. A task whose channel has no board is 422.',
            'params'      => array(
                $id,
                array('name' => 'column', 'in' => 'body', 'type' => 'string', 'max_length' => 12, 'required' => true, 'description' => 'The column\'s id from GET /workspace/channels/{id}/columns, or a status key for the first column of that status.'),
            ),
        ),
    );
}

// The fields of a column as ws_api_stage_present() gives them.
function ws_api_stage_schema()
{
    return array(
        'id'         => 'integer',
        'name'       => 'string',
        'status'     => 'string',
        'position'   => 'integer',
        'tone'       => 'string',
        'work_limit' => 'integer',
        'own'        => 'boolean',
    );
}

/**
 * A column as the API gives it: own is false for the five a board that made
 * no column draws (id 0). Pure.
 *
 * @param array $stage a row of ws_channel_stages_view()
 * @return array
 */
function ws_api_stage_present($stage)
{
    return array(
        'id'         => (int) $stage['id'],
        'name'       => (string) $stage['name'],
        'status'     => (string) $stage['status'],
        'position'   => (int) $stage['position'],
        'tone'       => (string) $stage['tone'],
        'work_limit' => (int) $stage['work_limit'],
        'own'        => (int) $stage['id'] > 0,
    );
}

/**
 * A task's column as WorkspaceTask carries it in stage: null when its
 * channel made no column of its own or has no board. Pure.
 *
 * @param array|null $stage ws_task_stage()
 * @return array|null id, name, status, tone
 */
function ws_api_task_stage_present($stage)
{
    if (!is_array($stage) || ((int) ($stage['id'] ?? 0) <= 0)) {
        return null;
    }

    return array(
        'id'     => (int) $stage['id'],
        'name'   => (string) $stage['name'],
        'status' => (string) $stage['status'],
        'tone'   => (string) $stage['tone'],
    );
}

/**
 * A move's direction as channel_stages.php takes it. Pure.
 *
 * @param string $direction left or right
 * @return int -1 or 1
 */
function ws_api_stage_direction($direction)
{
    return ((string) $direction === 'left') ? -1 : 1;
}

/**
 * The channel of a column route: readable and with a board, or 404.
 *
 * @param array $viewer
 * @param mixed $id
 * @return array
 */
function ws_api_stage_channel_or_404($viewer, $id)
{
    $channel = ws_api_channel_or_404($viewer, $id);

    if (!ws_channel_board_available($channel)) {
        api_fail_not_found(lang('Board'));
    }

    return $channel;
}

/**
 * The refusal of a column write: the right to manage the channel is 403, a
 * board before the upgrade 503, anything else 422.
 *
 * @param array  $viewer
 * @param array  $channel
 * @param array  $check a *_check() of channel_stages.php
 */
function ws_api_stage_refuse($viewer, $channel, $check)
{
    if (!ws_channel_stages_ready()) {
        api_fail(503, 'service_unavailable', $check['error']);
    }

    if (!ws_can_manage_channel($viewer, $channel)) {
        api_fail(403, 'forbidden', $check['error']);
    }

    api_fail_validation($check['error'], ((string) ($check['field'] ?? '') !== '') ? (string) $check['field'] : null);
}

/**
 * The board's columns as a list answer.
 *
 * @param array $channel
 */
function ws_api_stages_answer($channel)
{
    $out = array_map('ws_api_stage_present', ws_channel_stages_view($channel));

    api_ok_list($out, WS_CHANNEL_STAGES_MAX, null, count($out));
}

/**
 * The fields of a column write that were sent.
 *
 * @param array    $params
 * @param string[] $fields
 * @return array
 */
function ws_api_stage_input($params, $fields)
{
    $data = array();

    foreach ($fields as $field) {
        if (array_key_exists($field, $params) && ($params[$field] !== null)) {
            $data[$field] = $params[$field];
        }
    }

    return $data;
}

function ws_api_channel_columns_list($params)
{
    $viewer = ws_api_viewer();
    $channel = ws_api_stage_channel_or_404($viewer, $params['id']);

    ws_api_stages_answer($channel);
}

function ws_api_channel_columns_create($params)
{
    $viewer = ws_api_viewer();
    $channel = ws_api_stage_channel_or_404($viewer, $params['id']);
    $data = ws_api_stage_input($params, array('name', 'status', 'tone', 'work_limit'));
    $check = ws_channel_stage_add_check($viewer, $channel, $data);

    if (!$check['ok']) {
        ws_api_stage_refuse($viewer, $channel, $check);
    }

    api_dry_run_stop('created', 'workspace_board_column', array('channel_id' => (int) $channel['id'], 'name' => $check['clean']['name'], 'status' => $check['clean']['status'], 'position' => (int) $check['at']));

    $result = ws_channel_stage_add($viewer, $channel, $data);

    if (!$result['ok']) {
        ws_api_stage_refuse($viewer, $channel, $result);
    }

    api_ok(ws_api_stage_present($result['stage']), 201);
}

function ws_api_channel_columns_update($params)
{
    $viewer = ws_api_viewer();
    $channel = ws_api_stage_channel_or_404($viewer, $params['id']);
    $data = ws_api_stage_input($params, array('name', 'tone', 'work_limit'));
    $check = ws_channel_stage_change_check($viewer, $channel, (string) $params['column'], $data);

    if (!$check['ok']) {
        ws_api_stage_refuse($viewer, $channel, $check);
    }

    api_dry_run_stop('updated', 'workspace_board_column', array('channel_id' => (int) $channel['id'], 'id' => (int) $check['stage']['id'], 'fields' => array_keys($check['clean'])));

    $result = ws_channel_stage_change($viewer, $channel, (string) $params['column'], $data);

    if (!$result['ok']) {
        ws_api_stage_refuse($viewer, $channel, $result);
    }

    api_ok(ws_api_stage_present($result['stage']));
}

function ws_api_channel_columns_move($params)
{
    $viewer = ws_api_viewer();
    $channel = ws_api_stage_channel_or_404($viewer, $params['id']);
    $direction = ws_api_stage_direction($params['direction'] ?? 'right');
    $check = ws_channel_stage_move_check($viewer, $channel, (string) $params['column'], $direction);

    if (!$check['ok']) {
        ws_api_stage_refuse($viewer, $channel, $check);
    }

    api_dry_run_stop('moved', 'workspace_board_column', array('channel_id' => (int) $channel['id'], 'column' => (string) $params['column'], 'direction' => (string) $params['direction']));

    $result = ws_channel_stage_move($viewer, $channel, (string) $params['column'], $direction);

    if (!$result['ok']) {
        ws_api_stage_refuse($viewer, $channel, $result);
    }

    ws_api_stages_answer($channel);
}

function ws_api_channel_columns_delete($params)
{
    $viewer = ws_api_viewer();
    $channel = ws_api_stage_channel_or_404($viewer, $params['id']);
    $check = ws_channel_stage_delete_check($viewer, $channel, (string) $params['column']);

    if (!$check['ok']) {
        ws_api_stage_refuse($viewer, $channel, $check);
    }

    api_dry_run_stop('deleted', 'workspace_board_column', array('channel_id' => (int) $channel['id'], 'id' => (int) $check['stage']['id'], 'tasks_go_to' => (int) $check['heir']['id']));

    $result = ws_channel_stage_delete($viewer, $channel, (string) $params['column']);

    if (!$result['ok']) {
        ws_api_stage_refuse($viewer, $channel, $result);
    }

    ws_api_stages_answer($channel);
}

function ws_api_task_column_set($params)
{
    $viewer = ws_api_viewer();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

    $task = ws_api_task_or_404($viewer, $params['id']);
    $check = ws_task_set_stage_check($viewer, $task, (string) $params['column']);

    if (!$check['ok']) {
        // A column found but its status refused is ws_task_set_status_check()
        // speaking, answered as setting the status is.
        if ($check['stage'] !== null) {
            api_fail(403, 'forbidden', $check['error']);
        }

        api_fail_validation($check['error'], 'column');
    }

    api_dry_run_stop('updated', 'workspace_task', array('id' => (int) $task['id'], 'fields' => array('stage'), 'stage_id' => (int) $check['stage']['id'], 'status' => (string) $check['stage']['status']));

    $result = ws_task_set_stage($viewer, $task, (string) $params['column']);

    if (!$result['ok']) {
        api_fail_validation($result['error'], 'column');
    }

    api_ok(ws_api_task_present($viewer, ws_task($task['id'])));
}
