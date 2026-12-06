<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a channel's own task fields. A channel defines up to
 * WS_TASK_FIELDS_MAX fields for its tasks (ws_channel_task_fields), each of
 * one of the simple types of the workflow tables (text, number, money, date,
 * person, status, checkbox); a task keeps its values in ws_tasks.fields, one
 * JSON object by field id, as a workflow table row keeps its cells. The
 * options and the value checks are the workflow tables' own
 * (ws_wtable_column_options_check(), ws_wtable_cell_check()), called here.
 *
 * A field's type is chosen once. "On the card" is the key card of its
 * options, on two fields at most. Fields are made and changed by who may
 * change the channel's settings; values are written on the task's own write
 * path (ws_task_update()) by whoever may change the task. A deleted field's
 * values, and a moved task's values of its old channel, are left out on read
 * and dropped at the task's next write of its fields; nothing sweeps them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most fields one channel defines for its tasks. */
if (!defined('WS_TASK_FIELDS_MAX')) {
    define('WS_TASK_FIELDS_MAX', 10);
}

/** The most fields of a channel shown on the Board's card. */
if (!defined('WS_TASK_FIELDS_ON_CARD_MAX')) {
    define('WS_TASK_FIELDS_ON_CARD_MAX', 2);
}

/**
 * Has the database the field table and the task's column (2026.11.0,
 * 11.0.317)?
 *
 * @return bool
 */
function ws_task_fields_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('pg_schema_has') && pg_schema_has('ws_channel_task_fields', 'options') && pg_schema_has('ws_tasks', 'fields');
    }

    return $ready;
}

/**
 * The types a task field takes, each with the workflow tables' label.
 * Formula, lookup, rollup, list and the links stay with the tables.
 *
 * @return array type => label
 */
function ws_task_field_types()
{
    $all = ws_wtable_column_types();
    $out = array();

    foreach (array('text', 'number', 'money', 'date', 'person', 'status', 'checkbox') as $type) {
        $out[$type] = $all[$type];
    }

    return $out;
}

/**
 * A field as the workflow tables' validators read a column: its type and
 * its options without the card key. Pure.
 *
 * @param array $field type, options (array)
 * @return array type, options
 */
function ws_task_field_column($field)
{
    $options = (isset($field['options']) && is_array($field['options'])) ? $field['options'] : array();
    unset($options['card'], $options['key']);

    return array('type' => (string) ($field['type'] ?? ''), 'options' => $options);
}

/**
 * Whether a field is shown on the Board's card. Pure.
 *
 * @param array $field
 * @return bool
 */
function ws_task_field_on_card($field)
{
    return !empty($field['options']['card']);
}

/**
 * Checks a field to add or change against the channel's other fields,
 * without the database. A new field needs a name and a type; a field's type
 * never changes; the eleventh field and a third "On the card" are refused.
 * Options sent for a field that has some are laid over them, then checked
 * as a workflow table column of the type (ws_wtable_column_options_check()).
 *
 * @param array[]    $fields the channel's fields (options decoded)
 * @param array      $data   name, type, options, on_card
 * @param array|null $field  the field changed, null for a new one
 * @return array ok, error, param, sets (name, type, options)
 */
function ws_task_field_rules($fields, $data, $field = null)
{
    $fail = function ($error, $param) {
        return array('ok' => false, 'error' => $error, 'param' => $param, 'sets' => array());
    };
    $data = (array) $data;
    $others = array();

    foreach ((array) $fields as $row) {
        if (($field === null) || ((int) $row['id'] !== (int) $field['id'])) {
            $others[] = $row;
        }
    }

    if (($field === null) && (count($others) >= WS_TASK_FIELDS_MAX)) {
        return $fail('limit_reached', '');
    }

    $sets = array();

    if (($field === null) || array_key_exists('name', $data)) {
        $name = ws_wtable_name_check($data['name'] ?? '');

        if (!$name['ok']) {
            return $fail($name['error'], 'name');
        }

        $lower = function_exists('mb_strtolower') ? mb_strtolower($name['value'], 'UTF-8') : strtolower($name['value']);

        foreach ($others as $row) {
            if ((function_exists('mb_strtolower') ? mb_strtolower((string) $row['name'], 'UTF-8') : strtolower((string) $row['name'])) === $lower) {
                return $fail('name_taken', 'name');
            }
        }

        $sets['name'] = $name['value'];
    }

    $type = ($field !== null) ? (string) $field['type'] : (is_string($data['type'] ?? null) ? $data['type'] : '');

    if (($field !== null) && array_key_exists('type', $data) && ((string) $data['type'] !== $type)) {
        return $fail('type_fixed', 'type');
    }

    if (!isset(ws_task_field_types()[$type])) {
        return $fail('type_unknown', 'type');
    }

    $kept = ($field !== null) ? ws_task_field_column($field)['options'] : array();
    $card = ($field !== null) && ws_task_field_on_card($field);

    if (($field === null) || array_key_exists('options', $data)) {
        $sent = is_array($data['options'] ?? null) ? $data['options'] : array();
        unset($sent['card'], $sent['key']);
        $options = ws_wtable_column_options_check($type, array_merge($kept, $sent));

        if (!$options['ok']) {
            return $fail($options['error'], 'options');
        }

        $kept = $options['value'];
    }

    if (array_key_exists('on_card', $data)) {
        $card = !empty($data['on_card']) && ($data['on_card'] !== 'false');
    }

    if ($card && (($field === null) || !ws_task_field_on_card($field))) {
        $shown = 0;

        foreach ($others as $row) {
            $shown += ws_task_field_on_card($row) ? 1 : 0;
        }

        if ($shown >= WS_TASK_FIELDS_ON_CARD_MAX) {
            return $fail('card_full', 'on_card');
        }
    }

    if ($card) {
        $kept['card'] = true;
    }

    $sets['type'] = $type;
    $sets['options'] = $kept;

    return array('ok' => true, 'error' => '', 'param' => '', 'sets' => $sets);
}

/**
 * The fields' ids in their order after one moves a place up or down; null
 * when it is not among them or stands at that edge. Pure.
 *
 * @param array[] $fields in their order
 * @param int     $field_id
 * @param string  $direction up or down
 * @return int[]|null
 */
function ws_task_field_move_order($fields, $field_id, $direction)
{
    $ids = array_map('intval', array_column(array_values((array) $fields), 'id'));
    $at = array_search((int) $field_id, $ids, true);
    $to = ($at === false) ? false : (($direction === 'up') ? $at - 1 : (($direction === 'down') ? $at + 1 : false));

    if (($to === false) || ($to < 0) || ($to >= count($ids))) {
        return null;
    }

    $ids[$at] = $ids[$to];
    $ids[$to] = (int) $field_id;

    return $ids;
}

/**
 * A task's values that belong to the fields given: the stored JSON read and
 * every key that is not one of them (a deleted field, a field of the
 * channel the task left) left out. Pure.
 *
 * @param array[]      $fields the fields of the task's channel
 * @param string|array $stored ws_tasks.fields
 * @return array field id (string) => value
 */
function ws_task_field_values_kept($fields, $stored)
{
    $values = is_array($stored) ? $stored : json_decode((string) $stored, true);
    $out = array();

    if (!is_array($values)) {
        return $out;
    }

    foreach ((array) $fields as $field) {
        $key = (string) (int) $field['id'];

        if (array_key_exists($key, $values) && ($values[$key] !== null)) {
            $out[$key] = $values[$key];
        }
    }

    return $out;
}

/**
 * The values asked for a task, checked: each key a field of the task's
 * channel, each value through ws_wtable_cell_check() as a column of the
 * field's type, a person newly given a member of the team
 * (ws_wtable_person_cells_refusal()). An empty value, and an unticked
 * checkbox, clears the field. Answers the task's whole set afterwards, the
 * values of deleted fields dropped. Pure but for the team read when no
 * ids are given.
 *
 * @param array[]    $fields   the fields of the task's channel
 * @param array      $current  ws_task_field_values_kept()
 * @param mixed      $asked    field id => value
 * @param int[]|null $team_ids
 * @return array ok, error, field_id, values
 */
function ws_task_field_values_rules($fields, $current, $asked, $team_ids = null)
{
    $fail = function ($error, $field_id) {
        return array('ok' => false, 'error' => $error, 'field_id' => (int) $field_id, 'values' => array());
    };

    if (!is_array($asked)) {
        return $fail('fields_invalid', 0);
    }

    $by_id = array();

    foreach ((array) $fields as $field) {
        $by_id[(string) (int) $field['id']] = $field;
    }

    $values = ws_task_field_values_kept($fields, $current);
    $columns = array();
    $given = array();

    foreach ($asked as $key => $value) {
        $key = (string) $key;

        if (!isset($by_id[$key])) {
            return $fail('field_unknown', (int) $key);
        }

        $column = ws_task_field_column($by_id[$key]);
        $cell = ws_wtable_cell_check($column, $value);

        if (!$cell['ok']) {
            return $fail($cell['error'], (int) $key);
        }

        $columns[$key] = $column;
        $given[$key] = $cell['value'];
    }

    $refused = empty($given) ? null : ws_wtable_person_cells_refusal($columns, $given, $values, $team_ids);

    if ($refused !== null) {
        return $fail('not_person', (int) key($refused['errors']));
    }

    foreach ($given as $key => $value) {
        if (($value === null) || ($value === false)) {
            unset($values[$key]);
        } else {
            $values[$key] = $value;
        }
    }

    return array('ok' => true, 'error' => '', 'field_id' => 0, 'values' => $values);
}

/**
 * A value as one line of text, as the channel export writes it: a figure
 * the way the site writes figures, money with its currency, a status by
 * its label, a person by name, a ticked checkbox as a tick.
 *
 * @param array $field
 * @param mixed $value
 * @param array $people user id => name
 * @return string '' for an empty value
 */
function ws_task_field_value_text($field, $value, $people = array())
{
    $options = ws_task_field_column($field)['options'];

    switch ((string) $field['type']) {
        case 'number':
            return is_numeric($value) ? ws_wtable_screen_figure_text(ws_wtable_screen_number_text($value)) : '';
        case 'money':
            $text = ws_wtable_screen_figure_text(ws_wtable_screen_money_text((int) $value, (int) ($options['decimals'] ?? 2)));
            $currency = (string) ($options['currency'] ?? '');

            return ($currency !== '') ? $text . ' ' . $currency : $text;
        case 'person':
            return (string) ($people[(int) $value] ?? ('#' . (int) $value));
        case 'status':
            foreach ((array) ($options['choices'] ?? array()) as $choice) {
                if ((string) $choice['key'] === (string) $value) {
                    return (string) $choice['label'];
                }
            }

            return '';
        case 'checkbox':
            return ($value === true) ? '✓' : '';
    }

    return is_scalar($value) ? (string) $value : '';
}

/**
 * The count in the "Task fields" window's head, "4 of 10". Pure but for
 * lang().
 *
 * @param int $count the channel's fields
 * @return string
 */
function ws_task_fields_count_text($count)
{
    return sprintf(lang('%1$d of %2$d'), max(0, (int) $count), WS_TASK_FIELDS_MAX);
}

/**
 * The fields a Board card shows, in the channel's order: those marked
 * "On the card", never more than WS_TASK_FIELDS_ON_CARD_MAX. Pure.
 *
 * @param array[] $fields the channel's fields (options decoded)
 * @return array[]
 */
function ws_task_fields_for_card($fields)
{
    $out = array();

    foreach ((array) $fields as $field) {
        if (is_array($field) && ws_task_field_on_card($field)) {
            $out[] = $field;
        }
    }

    usort($out, function ($a, $b) {
        return array((int) ($a['position'] ?? 0), (int) ($a['id'] ?? 0)) <=> array((int) ($b['position'] ?? 0), (int) ($b['id'] ?? 0));
    });

    return array_slice($out, 0, WS_TASK_FIELDS_ON_CARD_MAX);
}

/**
 * The parts of a card's quiet fields line, "Budget 12.000 TRY · Stage
 * Review": the name in quiet text and the value in the card's ink, a
 * status with its tone; an empty value is left out and a ticked checkbox is
 * its name with a tick. Pure.
 *
 * @param array[] $fields the channel's fields
 * @param array   $values field id => value (ws_task_field_values())
 * @param array   $people user id => name
 * @return array[] name, text, tone (a status choice's colour), tick
 */
function ws_task_field_card_parts($fields, $values, $people = array())
{
    $parts = array();

    foreach (ws_task_fields_for_card($fields) as $field) {
        $key = (string) (int) $field['id'];

        if (!array_key_exists($key, (array) $values)) {
            continue;
        }

        $value = $values[$key];

        if ((string) $field['type'] === 'checkbox') {
            if ($value === true) {
                $parts[] = array('name' => (string) $field['name'], 'text' => '', 'tone' => '', 'tick' => true);
            }

            continue;
        }

        $text = ws_task_field_value_text($field, $value, $people);

        if ($text === '') {
            continue;
        }

        $tone = '';

        if ((string) $field['type'] === 'status') {
            foreach ((array) (ws_task_field_column($field)['options']['choices'] ?? array()) as $choice) {
                if ((string) ($choice['key'] ?? '') === (string) $value) {
                    $tone = (string) ($choice['color'] ?? '');
                }
            }
        }

        $parts[] = array('name' => (string) $field['name'], 'text' => $text, 'tone' => $tone, 'tick' => false);
    }

    return $parts;
}

/**
 * A refusal code as a sentence.
 *
 * @param string $error
 * @param string $name  the field's name, for a refused value
 * @return string
 */
function ws_task_field_error_text($error, $name = '')
{
    switch ((string) $error) {
        case 'not_ready':
            return lang('Task fields arrive with the next update.');
        case 'not_allowed':
            return lang('You cannot change this channel\'s settings.');
        case 'not_found':
        case 'field_unknown':
            return lang('This channel has no such task field.');
        case 'limit_reached':
            return lang(array('string' => 'A channel has at most {var:1} task fields.', 'vars' => WS_TASK_FIELDS_MAX));
        case 'card_full':
            return lang(array('string' => 'At most {var:1} fields show on the card: take one off first.', 'vars' => WS_TASK_FIELDS_ON_CARD_MAX));
        case 'type_fixed':
            return lang('A field\'s type cannot change once it is made.');
        case 'type_unknown':
            return lang('Choose the field\'s type: text, number, money, date, person, status or checkbox.');
        case 'name_taken':
            return lang('Another field of this channel has that name.');
        case 'at_edge':
            return lang('The field cannot move further that way.');
        case 'fields_invalid':
            return lang('Send the task fields as an object of values by field id.');
        case 'not_person':
            return lang(array('string' => 'The field "{var:1}" takes a member of the team.', 'vars' => $name));
        case 'too_long':
        case 'not_text':
        case 'not_number':
        case 'out_of_range':
        case 'not_minor_units':
        case 'not_date':
        case 'not_status':
        case 'not_checkbox':
            return lang(array('string' => 'The field "{var:1}" does not take this value.', 'vars' => $name));
    }

    return ws_wtable_screen_error_text($error);
}

/**
 * A channel's fields in their order, their options decoded; read once a
 * request.
 *
 * @param int  $channel_id
 * @param bool $forget read again
 * @return array[]
 */
function ws_task_fields($channel_id, $forget = false)
{
    static $cache = array();
    $channel_id = (int) $channel_id;

    if ($forget) {
        unset($cache[$channel_id]);
    }

    if (($channel_id <= 0) || !ws_task_fields_ready()) {
        return array();
    }

    if (!isset($cache[$channel_id])) {
        $cache[$channel_id] = array();

        foreach ((array) db_items("SELECT * FROM ws_channel_task_fields WHERE channel_id = '" . $channel_id . "' ORDER BY position, id") as $row) {
            $options = json_decode((string) $row['options'], true);
            $row['options'] = is_array($options) ? $options : array();
            $cache[$channel_id][] = $row;
        }
    }

    return $cache[$channel_id];
}

/**
 * One field of a channel, or null.
 *
 * @param int $channel_id
 * @param int $field_id
 * @return array|null
 */
function ws_task_field($channel_id, $field_id)
{
    foreach (ws_task_fields($channel_id) as $field) {
        if ((int) $field['id'] === (int) $field_id) {
            return $field;
        }
    }

    return null;
}

/**
 * A field as the API and the screens read it.
 *
 * @param array $field
 * @return array
 */
function ws_task_field_present($field)
{
    $types = ws_task_field_types();

    return array(
        'id'         => (int) $field['id'],
        'channel_id' => (int) $field['channel_id'],
        'name'       => (string) $field['name'],
        'type'       => (string) $field['type'],
        'type_label' => (string) ($types[(string) $field['type']] ?? ''),
        'options'    => (object) ws_task_field_column($field)['options'],
        'on_card'    => ws_task_field_on_card($field),
        'position'   => (int) $field['position'],
    );
}

/**
 * A task's values that count now: those of its channel's fields.
 *
 * @param array $task ws_tasks row
 * @return array field id => value
 */
function ws_task_field_values($task)
{
    if (((string) ($task['fields'] ?? '') === '') || ((int) ($task['channel_id'] ?? 0) <= 0)) {
        return array();
    }

    return ws_task_field_values_kept(ws_task_fields((int) $task['channel_id']), (string) $task['fields']);
}

/**
 * Checks a change to a channel's fields, without writing: the person
 * may change the channel's settings and the change keeps the rules.
 *
 * @param array      $viewer
 * @param array      $channel
 * @param string     $action add, change, move or delete
 * @param array|null $field  the field changed
 * @param array      $data   ws_task_field_rules() data; direction for a move
 * @return array ok, status, error, param, sets, order (a move's ids)
 */
function ws_task_field_write_check($viewer, $channel, $action, $field = null, $data = array())
{
    $fail = function ($status, $error, $param = '') {
        return array('ok' => false, 'status' => $status, 'error' => $error, 'param' => $param, 'sets' => array(), 'order' => array());
    };

    if (!ws_task_fields_ready()) {
        return $fail(503, 'not_ready');
    }

    if (!is_array($channel) || !ws_can_manage_channel($viewer, $channel)) {
        return $fail(403, 'not_allowed');
    }

    $fields = ws_task_fields($channel['id']);

    if ($action === 'move') {
        $order = ws_task_field_move_order($fields, (int) $field['id'], (string) ($data['direction'] ?? ''));

        return ($order === null) ? $fail(422, 'at_edge', 'direction') : array('ok' => true, 'status' => 200, 'error' => '', 'param' => '', 'sets' => array(), 'order' => $order);
    }

    if ($action === 'delete') {
        return array('ok' => true, 'status' => 200, 'error' => '', 'param' => '', 'sets' => array(), 'order' => array());
    }

    $rules = ws_task_field_rules($fields, $data, ($action === 'change') ? $field : null);

    if (!$rules['ok']) {
        return $fail(in_array($rules['error'], array('limit_reached', 'name_taken', 'card_full'), true) ? 409 : 422, $rules['error'], $rules['param']);
    }

    return array('ok' => true, 'status' => 200, 'error' => '', 'param' => '', 'sets' => $rules['sets'], 'order' => array());
}

/**
 * Adds, changes, moves or deletes a field of a channel, after
 * ws_task_field_write_check(). A deleted field's values stay in the tasks
 * until their next write of fields; reads leave them out.
 *
 * @return array ws_task_field_write_check()'s shape, with id
 */
function ws_task_field_write($viewer, $channel, $action, $field = null, $data = array())
{
    $check = ws_task_field_write_check($viewer, $channel, $action, $field, $data);

    if (!$check['ok']) {
        return $check + array('id' => 0);
    }

    $channel_id = (int) $channel['id'];
    $id = is_array($field) ? (int) $field['id'] : 0;
    $sets = $check['sets'];

    if ($action === 'add') {
        $position = (int) db_value("SELECT MAX(position) FROM ws_channel_task_fields WHERE channel_id = '" . $channel_id . "'") + 1;

        db_q("INSERT INTO ws_channel_task_fields (channel_id, name, type, options, position, created_at) VALUES (?, ?, ?, ?, ?, ?)",
            array($channel_id, $sets['name'], $sets['type'], json_encode((object) $sets['options'], JSON_UNESCAPED_UNICODE), $position, time()));
        $id = (int) mysqli_insert_id(db::$con);
    } elseif ($action === 'change') {
        db_q("UPDATE ws_channel_task_fields SET name = ?, options = ? WHERE id = ? AND channel_id = ?",
            array($sets['name'] ?? (string) $field['name'], json_encode((object) $sets['options'], JSON_UNESCAPED_UNICODE), $id, $channel_id));
    } elseif ($action === 'move') {
        foreach ($check['order'] as $position => $field_id) {
            db_q("UPDATE ws_channel_task_fields SET position = ? WHERE id = ? AND channel_id = ?", array($position + 1, (int) $field_id, $channel_id));
        }
    } elseif ($action === 'delete') {
        db_q("DELETE FROM ws_channel_task_fields WHERE id = ? AND channel_id = ?", array($id, $channel_id));
    }

    ws_task_fields($channel_id, true);

    return $check + array('id' => $id);
}

/**
 * How many tasks of the channel hold a value of a field.
 *
 * @param array $field
 * @return int
 */
function ws_task_field_value_count($field)
{
    if (!ws_task_fields_ready()) {
        return 0;
    }

    $count = 0;
    $key = (string) (int) $field['id'];

    foreach ((array) db_values("SELECT fields FROM ws_tasks WHERE channel_id = '" . (int) $field['channel_id'] . "' AND fields IS NOT NULL AND fields LIKE '%\"" . $key . "\"%'") as $stored) {
        $count += array_key_exists($key, ws_task_field_values_kept(array($field), (string) $stored)) ? 1 : 0;
    }

    return $count;
}

/**
 * Checks the values asked for a task against its channel's fields: called
 * by ws_task_update_check() when its data carries fields.
 *
 * @param array $task  the task as it stands after the change (its channel)
 * @param mixed $asked field id => value
 * @return array ok, error (a sentence), values
 */
function ws_task_fields_check($task, $asked)
{
    if (!ws_task_fields_ready()) {
        return array('ok' => false, 'error' => ws_task_field_error_text('not_ready'), 'values' => array());
    }

    $fields = ws_task_fields((int) $task['channel_id']);
    $rules = ws_task_field_values_rules($fields, (string) ($task['fields'] ?? ''), $asked);

    if (!$rules['ok']) {
        $field = ws_task_field((int) $task['channel_id'], $rules['field_id']);

        return array('ok' => false, 'error' => ws_task_field_error_text($rules['error'], is_array($field) ? (string) $field['name'] : ''), 'values' => array());
    }

    return array('ok' => true, 'error' => '', 'values' => $rules['values']);
}

/**
 * Writes a task's values, the whole set as ws_task_fields_check() gave it,
 * and announces workspace.task.fields_changed when a value changed.
 *
 * @param array $before the task before the write
 * @param array $values field id => value
 * @return string[] the field ids whose value changed
 */
function ws_task_fields_write($before, $values)
{
    $task_id = (int) $before['id'];
    $old = ws_task_field_values_kept(ws_task_fields((int) $before['channel_id']), (string) ($before['fields'] ?? ''));
    $changed = array();

    foreach (array_unique(array_merge(array_keys($old), array_keys($values))) as $key) {
        if (($old[$key] ?? null) !== ($values[$key] ?? null)) {
            $changed[] = (int) $key;
        }
    }

    $stored = empty($values) ? null : json_encode((object) $values, JSON_UNESCAPED_UNICODE);

    if ($stored !== (((string) ($before['fields'] ?? '') === '') ? null : (string) $before['fields'])) {
        db_q("UPDATE ws_tasks SET fields = ?, updated_at = ? WHERE id = ?", array($stored, time(), $task_id));
    }

    $now = empty($changed) ? null : ws_task($task_id);

    if (is_array($now) && function_exists('pg_announce')) {
        pg_announce('workspace.task.fields_changed', ws_task_event_payload($now, ws_task_assignee_ids($task_id)) + array(
            'fields'  => (object) $values,
            'changed' => $changed,
        ));
    }

    return $changed;
}

/**
 * A channel's fields as a channel template keeps them: name, type, options
 * and on_card, in their order.
 *
 * @param array[] $fields
 * @return array[]
 */
function ws_task_fields_template_rows($fields)
{
    $out = array();

    foreach ((array) $fields as $field) {
        $out[] = array('name' => (string) $field['name'], 'type' => (string) $field['type'], 'options' => ws_task_field_column($field)['options'], 'on_card' => ws_task_field_on_card($field));
    }

    return $out;
}

/**
 * The fields of a template's body, checked as fields are when made one by
 * one (ws_task_field_rules()); a field that breaks a rule is left out. Pure.
 *
 * @param mixed $rows
 * @return array[] name, type, options, on_card
 */
function ws_task_fields_template_clean($rows)
{
    $kept = array();

    foreach (is_array($rows) ? array_values($rows) : array() as $index => $row) {
        $rules = is_array($row) ? ws_task_field_rules($kept, array('name' => $row['name'] ?? '', 'type' => $row['type'] ?? '', 'options' => $row['options'] ?? array(), 'on_card' => !empty($row['on_card']))) : array('ok' => false);

        if ($rules['ok']) {
            $kept[] = array('id' => $index + 1, 'name' => $rules['sets']['name'], 'type' => $rules['sets']['type'], 'options' => $rules['sets']['options']);
        }
    }

    return ws_task_fields_template_rows($kept);
}

/**
 * Writes a template's fields to a channel that defines none yet, when the
 * person may change its settings (or made the channel a moment ago). A
 * channel with fields of its own keeps them.
 *
 * @param array   $viewer
 * @param array   $channel
 * @param array[] $rows        ws_task_fields_template_clean()
 * @param bool    $new_channel
 * @return int how many were written
 */
function ws_task_fields_apply_template($viewer, $channel, $rows, $new_channel)
{
    if (empty($rows) || !ws_task_fields_ready() || !empty(ws_task_fields($channel['id'])) || (!$new_channel && !ws_can_manage_channel($viewer, $channel))) {
        return 0;
    }

    $now = time();

    foreach (array_values($rows) as $position => $row) {
        $options = (array) $row['options'] + (!empty($row['on_card']) ? array('card' => true) : array());

        db_q("INSERT INTO ws_channel_task_fields (channel_id, name, type, options, position, created_at) VALUES (?, ?, ?, ?, ?, ?)",
            array((int) $channel['id'], (string) $row['name'], (string) $row['type'], json_encode((object) $options, JSON_UNESCAPED_UNICODE), $position + 1, $now));
    }

    ws_task_fields($channel['id'], true);

    return count($rows);
}
