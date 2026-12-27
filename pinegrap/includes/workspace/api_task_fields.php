<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a channel's own task fields in the external API and MCP
 * (includes/workspace/task_fields.php): list a channel's fields, add,
 * change, move and delete them with the right to change the channel's
 * settings. A task's values are read and written as fields on the task
 * routes. Every write has a dry run.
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
 * The task field routes, merged into ws_api_routes().
 *
 * @return array[]
 */
function ws_task_field_api_routes()
{
    $id = array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true);
    $field_id = array('name' => 'field_id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true);
    $types = implode(', ', array_keys(ws_task_field_types()));
    $name = array('name' => 'name', 'in' => 'body', 'type' => 'string', 'max_length' => 120, 'description' => 'The field\'s name, 120 characters at most; another field of the channel may not carry it (409 name_taken, case not counted).');
    $options = array('name' => 'options', 'in' => 'body', 'type' => 'object', 'description' => 'What the type takes, as a workflow table column of the type: number {decimals 0-6}; money {currency, three capitals or empty for the site\'s; decimals 0-3, how many minor units make one}; date {time, true to keep a time of day}; status {choices, 1-50 of {key, label, color}}. text, person and checkbox take none. On a change the options sent are laid over the field\'s.');
    $on_card = array('name' => 'on_card', 'in' => 'body', 'type' => 'bool', 'description' => 'Shown wherever the task is drawn as a card or a row, and given in the task\'s field_line; as many fields as wanted. A new field starts with it: send false to make one that does not show.');
    $errors = 'Who may change the channel\'s settings manages its fields (403 forbidden otherwise); a channel the owner does not read is 404. A refused value answers 422 validation_failed naming the field; a channel at ' . WS_TASK_FIELDS_MAX . ' fields is 409 limit_reached.';

    $add_name = array('required' => true) + $name;
    $add_type = array('name' => 'type', 'in' => 'body', 'type' => 'enum', 'values' => array_keys(ws_task_field_types()), 'required' => true, 'description' => 'One of ' . $types . '. Chosen once: a field\'s type never changes.');
    $change_type = array('name' => 'type', 'in' => 'body', 'type' => 'string', 'max_length' => 16, 'description' => 'Refused (422 type_fixed) when it is not the field\'s own type.');

    return array(
        array(
            'id'          => 'workspace.channels.task_fields.list',
            'method'      => 'GET',
            'path'        => '/workspace/channels/{id}/task-fields',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_task_fields_list',
            'returns'     => array('list' => 'WorkspaceTaskField'),
            'summary'     => 'A channel\'s task fields',
            'description' => 'The fields a channel defines for its tasks, in their order, ' . WS_TASK_FIELDS_MAX . ' at most, all in one page. A task\'s values are fields on GET /workspace/tasks/{id}, an object by field id; field_line there has the ones marked on_card that hold a value, in this order, as the card reads them. A channel the owner does not read is 404.',
            'params'      => array($id),
        ),

        array(
            'id'          => 'workspace.channels.task_fields.create',
            'method'      => 'POST',
            'path'        => '/workspace/channels/{id}/task-fields',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_task_fields_create',
            'dry_run'     => true,
            'status'      => 201,
            'returns'     => 'WorkspaceTaskField',
            'summary'     => 'Add a task field',
            'description' => 'Adds a field to the channel\'s tasks, after its last one. ' . $errors,
            'params'      => array($id, $add_name, $add_type, $options, $on_card),
        ),

        array(
            'id'           => 'workspace.channels.task_fields.update',
            'method'       => 'POST',
            'also_accepts' => array('PATCH'),
            'path'         => '/workspace/channels/{id}/task-fields/{field_id}',
            'scope'        => 'workspace:write',
            'handler'      => 'ws_api_task_fields_update',
            'dry_run'      => true,
            'returns'      => 'WorkspaceTaskField',
            'summary'      => 'Change a task field',
            'description'  => 'Renames a field, changes its options (a status field\'s choices) or whether it shows on the card; only the fields sent change. PATCH is accepted beside POST. ' . $errors,
            'params'       => array($id, $field_id, $name, $change_type, $options, $on_card),
        ),

        array(
            'id'          => 'workspace.channels.task_fields.move',
            'method'      => 'POST',
            'path'        => '/workspace/channels/{id}/task-fields/{field_id}/move',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_task_fields_move',
            'dry_run'     => true,
            'returns'     => array('list' => 'WorkspaceTaskField'),
            'summary'     => 'Move a task field',
            'description' => 'Moves a field one place up or down; answers with the channel\'s fields. A field at that edge is 422. ' . $errors,
            'params'      => array($id, $field_id, array('name' => 'direction', 'in' => 'body', 'type' => 'enum', 'values' => array('up', 'down'), 'required' => true)),
        ),

        array(
            'id'          => 'workspace.channels.task_fields.delete',
            'method'      => 'POST',
            'path'        => '/workspace/channels/{id}/task-fields/{field_id}/delete',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_task_fields_delete',
            'dry_run'     => true,
            'returns'     => array('list' => 'WorkspaceTaskField'),
            'summary'     => 'Delete a task field',
            'description' => 'Deletes a field; its values leave every task at once and are dropped from a task when its fields are next written. A dry run\'s detail says how many tasks hold a value (tasks). Answers with the channel\'s fields. ' . $errors,
            'params'      => array($id, $field_id),
        ),
    );
}

// The fields of a task field as ws_task_field_present() gives them.
function ws_api_task_field_schema()
{
    return array(
        'id'         => 'integer',
        'channel_id' => 'integer',
        'name'       => 'string',
        'type'       => 'string',
        'type_label' => 'string',
        'options'    => 'object',
        'on_card'    => 'boolean',
        'position'   => 'integer',
    );
}

/**
 * The card parts of a task's fields as the API gives them, on a task and on
 * the board read's cards. Pure.
 *
 * @param array[] $parts ws_task_field_card_parts()
 * @return array[]
 */
function ws_api_task_field_line($parts)
{
    return array_map(function ($part) {
        return array(
            'name'    => (string) $part['name'],
            'text'    => (string) $part['text'],
            'tone'    => (string) $part['tone'],
            'status'  => !empty($part['status']),
            'tick'    => !empty($part['tick']),
            'type'    => (string) ($part['type'] ?? ''),
            'user_id' => ((int) ($part['user_id'] ?? 0) > 0) ? (int) $part['user_id'] : null,
        );
    }, array_values((array) $parts));
}

// The fields of one part as ws_api_task_field_line() gives them.
function ws_api_task_field_line_schema()
{
    return array('name' => 'string', 'text' => 'string', 'tone' => 'string', 'status' => 'boolean', 'tick' => 'boolean', 'type' => 'string', 'user_id' => 'integer?');
}

/**
 * The refusal for a field write.
 *
 * @param array $check ws_task_field_write_check()
 */
function ws_api_task_field_refuse($check)
{
    $message = ws_task_field_error_text($check['error']);
    $param = ((string) ($check['param'] ?? '') !== '') ? (string) $check['param'] : null;

    switch ((int) $check['status']) {
        case 403:
            api_fail(403, 'forbidden', $message);
            break;

        case 503:
            api_fail(503, 'service_unavailable', $message);
            break;

        case 409:
            api_fail(409, (string) $check['error'], $message, $param);
            break;

        default:
            api_fail_validation($message, $param);
    }
}

/**
 * field and field_value of the task reads, checked: a field that is not one
 * of these, of a type that is not filtered by, or a value it does not take
 * is refused here, where the screen's read narrows nothing.
 *
 * @param array[] $fields the channel's fields the caller may read
 * @param array   $params field, field_value
 * @return array|null ws_task_field_filter_check()'s filter; null when no
 *                    field is asked for
 */
function ws_api_task_field_filter($fields, $params)
{
    $value = $params['field_value'] ?? '';
    $field_id = (int) ($params['field'] ?? 0);

    if ($field_id <= 0) {
        if ((string) $value !== '') {
            api_fail_validation(lang('Send field with field_value: the id of the field the value is of.'), 'field');
        }

        return null;
    }

    $check = ws_task_field_filter_check($fields, $field_id, $value);

    if ($check['error'] === 'field_value') {
        $taken = array('checkbox' => 'true, false', 'person' => '-1, <user id>', 'status' => implode(', ', $check['keys']));
        api_fail_validation(lang(array('string' => '{var:1} must be one of: {var:2}', 'vars' => array('field_value', $taken[$check['type']]))), 'field_value');
    } elseif ($check['error'] !== '') {
        api_fail_validation(ws_task_field_error_text($check['error']), 'field');
    }

    return $check['filter'];
}

/**
 * The fields of the channel a field id belongs to, for a read that may name
 * no channel: none when the owner may not read that channel, or when it is
 * not the channel asked for.
 *
 * @param array $viewer
 * @param int   $field_id
 * @param int   $channel_id 0 for any
 * @return array[]
 */
function ws_api_task_fields_of($viewer, $field_id, $channel_id)
{
    $of = (($field_id > 0) && ws_task_fields_ready()) ? (int) db_value("SELECT channel_id FROM ws_channel_task_fields WHERE id = '" . (int) $field_id . "'") : 0;
    $channel = ($of > 0) ? ws_channel($of) : null;

    if (!is_array($channel) || (($channel_id > 0) && ($channel_id !== $of)) || !ws_can_read_channel($viewer, $channel)) {
        return array();
    }

    return ws_task_fields($of);
}

/**
 * The channel of a field route the owner reads, or 404.
 *
 * @param array $viewer
 * @param mixed $id
 * @return array
 */
function ws_api_task_fields_channel($viewer, $id)
{
    $channel = ws_channel((int) $id);

    if (!is_array($channel) || !ws_can_read_channel($viewer, $channel)) {
        api_fail_not_found(lang('Channel'));
    }

    ws_api_claude_channel_stop($channel);

    if (!ws_task_fields_ready()) {
        ws_api_task_field_refuse(array('status' => 503, 'error' => 'not_ready'));
    }

    return $channel;
}

/**
 * A field of the channel, or 404.
 *
 * @param array $channel
 * @param mixed $field_id
 * @return array
 */
function ws_api_task_field_or_404($channel, $field_id)
{
    $field = ws_task_field((int) $channel['id'], (int) $field_id);

    if ($field === null) {
        api_fail_not_found(lang('Task field'));
    }

    return $field;
}

/**
 * The parts of a field write that were sent.
 *
 * @param array $params
 * @return array
 */
function ws_api_task_field_input($params)
{
    $data = array();

    foreach (array('name', 'type', 'options', 'on_card') as $key) {
        if (array_key_exists($key, $params) && ($params[$key] !== null)) {
            $data[$key] = $params[$key];
        }
    }

    return $data;
}

/**
 * A channel's fields as the API lists them.
 *
 * @param int $channel_id
 * @return array[]
 */
function ws_api_task_fields_out($channel_id)
{
    return array_map('ws_task_field_present', ws_task_fields($channel_id, true));
}

function ws_api_task_fields_list($params)
{
    $channel = ws_api_task_fields_channel(ws_api_viewer(), $params['id']);
    $out = ws_api_task_fields_out((int) $channel['id']);

    api_ok_list($out, WS_TASK_FIELDS_MAX, null, count($out));
}

function ws_api_task_fields_create($params)
{
    $viewer = ws_api_viewer();
    $channel = ws_api_task_fields_channel($viewer, $params['id']);
    $data = ws_api_task_field_input($params);
    $check = ws_task_field_write_check($viewer, $channel, 'add', null, $data);

    if (!$check['ok']) {
        ws_api_task_field_refuse($check);
    }

    api_dry_run_stop('created', 'workspace_task_field', array('name' => $check['sets']['name'], 'type' => $check['sets']['type'], 'channel_id' => (int) $channel['id']));

    $saved = ws_task_field_write($viewer, $channel, 'add', null, $data);

    if (!$saved['ok']) {
        ws_api_task_field_refuse($saved);
    }

    api_ok(ws_task_field_present(ws_task_field((int) $channel['id'], $saved['id'])), 201);
}

function ws_api_task_fields_update($params)
{
    $viewer = ws_api_viewer();
    $channel = ws_api_task_fields_channel($viewer, $params['id']);
    $field = ws_api_task_field_or_404($channel, $params['field_id']);
    $data = ws_api_task_field_input($params);
    $check = ws_task_field_write_check($viewer, $channel, 'change', $field, $data);

    if (!$check['ok']) {
        ws_api_task_field_refuse($check);
    }

    api_dry_run_stop('updated', 'workspace_task_field', array('id' => (int) $field['id'], 'fields' => array_keys($data)));

    ws_task_field_write($viewer, $channel, 'change', $field, $data);

    api_ok(ws_task_field_present(ws_task_field((int) $channel['id'], (int) $field['id'])));
}

function ws_api_task_fields_move($params)
{
    $viewer = ws_api_viewer();
    $channel = ws_api_task_fields_channel($viewer, $params['id']);
    $field = ws_api_task_field_or_404($channel, $params['field_id']);
    $data = array('direction' => (string) ($params['direction'] ?? ''));
    $check = ws_task_field_write_check($viewer, $channel, 'move', $field, $data);

    if (!$check['ok']) {
        ws_api_task_field_refuse($check);
    }

    api_dry_run_stop('moved', 'workspace_task_field', array('id' => (int) $field['id'], 'order' => $check['order']));

    ws_task_field_write($viewer, $channel, 'move', $field, $data);

    $out = ws_api_task_fields_out((int) $channel['id']);
    api_ok_list($out, WS_TASK_FIELDS_MAX, null, count($out));
}

function ws_api_task_fields_delete($params)
{
    $viewer = ws_api_viewer();
    $channel = ws_api_task_fields_channel($viewer, $params['id']);
    $field = ws_api_task_field_or_404($channel, $params['field_id']);
    $check = ws_task_field_write_check($viewer, $channel, 'delete', $field);

    if (!$check['ok']) {
        ws_api_task_field_refuse($check);
    }

    api_dry_run_stop('deleted', 'workspace_task_field', array('id' => (int) $field['id'], 'tasks' => ws_task_field_value_count($field)));

    ws_task_field_write($viewer, $channel, 'delete', $field);

    $out = ws_api_task_fields_out((int) $channel['id']);
    api_ok_list($out, WS_TASK_FIELDS_MAX, null, count($out));
}
