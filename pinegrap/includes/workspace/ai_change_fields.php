<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the fields one propose_change call sets (ws_ai_propose_change()
 * in ai.php): one in field and value, or everything the record is given in
 * fields. What is wrong with them is told together, so a call is put right
 * once and not once for each field.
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
 * The fields of a call by the names it gave them, "product.name" as name. A
 * call that names no field (a delete) has the one with an empty name. Pure.
 *
 * @param array $args the call's arguments: field, value, fields
 * @return array|null name => value, null when fields is no JSON object
 */
function ws_ai_fields_sent($args)
{
    $sent = $args['fields'] ?? null;
    $sent = (is_string($sent) && (trim($sent) !== '')) ? json_decode($sent, true) : $sent;
    $field = is_scalar($args['field'] ?? null) ? (string) $args['field'] : '';

    if (in_array($sent, array(null, '', array()), true)) {
        if (is_string($args['fields'] ?? null) && !in_array(trim($args['fields']), array('', '{}', '[]', 'null'), true)) {
            return null;
        }

        $sent = array($field => $args['value'] ?? '');
    } elseif (!is_array($sent) || isset($sent[0])) {
        return null;
    } elseif (trim($field) !== '') {
        $sent += array($field => $args['value'] ?? '');
    }

    $out = array();

    foreach ($sent as $name => $value) {
        $name = strtolower(trim((string) $name));
        $name = (strpos($name, '.') !== false) ? substr($name, strrpos($name, '.') + 1) : $name;

        if (!array_key_exists($name, $out)) {
            $out[$name] = $value;
        }
    }

    return $out;
}

/**
 * The field that tells which new record a call is about: one a new record of
 * the kind needs (its name or title), else the first. Pure.
 *
 * @param array    $fields   name => value
 * @param string[] $required
 * @return string
 */
function ws_ai_fields_lead($fields, $required)
{
    foreach ((array) $required as $name) {
        if (array_key_exists($name, $fields)) {
            return (string) $name;
        }
    }

    return (string) key($fields);
}

/**
 * Why a value does not fit its field, '' when it does, as ws_changes_input()
 * reads it. That one stops at the first.
 *
 * @param array  $field a field of ws_change_types()
 * @param string $name
 * @param mixed  $value
 * @return string
 */
function ws_ai_field_value_refusal($field, $name, $value)
{
    // New records of the answer are held against its list afterwards.
    if (ws_change_new_split($field, $value) !== null) {
        return '';
    }

    $to = ws_change_value($field, $value);

    if ($to === null) {
        return (string) ws_change_value_refusal($field, $value, $name);
    }

    return (($field[0] === 'email') && ($to !== '') && !validate_email_address($to)) ? $name . ': ' . lang('That is not an e-mail address.') : '';
}

/**
 * A field of a call in the shape its kind keeps, as ws_changes_input() turns
 * it before it checks it: a label, a column or a department by name, an
 * estimate in words, a table row's cells by their columns, an amount in
 * another currency. Only this one field is read, so each of the call is told
 * its own refusal; what is proposed stays as it was sent.
 *
 * @param array  $row    the request: requested_by
 * @param array  $change type, action, id
 * @param string $name
 * @param mixed  $value
 * @param array  $beside the fields of the change, name => value: the task's
 *                       channel, the row's table
 * @param mixed  $currency the call's currency
 * @return array|null error ('' or why not), value; null when only the check
 *                    of the whole can tell
 */
function ws_ai_field_kept($row, $change, $name, $value, $beside, $currency = '')
{
    $type = (string) $change['type'];
    $action = (string) $change['action'];
    $asker_id = (int) ($row['requested_by'] ?? 0);
    $one = array($name => $value);
    $sent = array('error' => '', 'fields' => $one);

    if ($type === 'own_status') {
        $sent = ws_ai_pk_sent(ws_change_viewer_for_id($asker_id), $type, $action, $one + $beside);
    } elseif (($type === 'short_link') && ($name === 'name')) {
        $stored = pg_short_link_name_from_address($value);
        $sent['fields'][$name] = ($stored !== '') ? $stored : $value;
    } elseif (($type === 'task') || (($type === 'table_row') && ($name === 'cells'))) {
        $asker = ws_change_viewer_for_id($asker_id);
        $record = ($action === 'create') ? null : ws_change_record($type, (int) $change['id']);

        // The names there are, only to who may make the change.
        if ((($action !== 'create') && ($record === null)) || !ws_change_allowed($asker, $type, (int) $change['id'])) {
            return null;
        }

        // Names of a channel or a table that is not told yet.
        $of = ($type === 'task') ? 'channel_id' : 'table_id';

        if (($record === null) && empty($beside[$of]) && (($type !== 'task') || in_array($name, array('labels', 'column', 'fields'), true))) {
            return null;
        }

        $place = array_intersect_key($beside, array($of => 1));

        // With a title a task's one field that changes nothing is no refusal.
        $sent = ($type === 'task')
            ? ws_task_whole_sent($asker, $action, $record, $one + $place + array('title' => ''))
            : ws_ai_wk_cells_taken($asker, $record, $one + $place);
    } elseif (!empty($currency)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency.php');
        $said = ws_change_currency_said($currency, array($name), $type);
        $sent = $said ? ws_change_currency_apply($type, $action, ($action === 'create') ? null : ws_change_record($type, (int) $change['id']), $one + $beside, $said) : $sent;

        // Whether the person named that currency is asked before its rate.
        if ($sent['error'] !== '') {
            return null;
        }
    }

    if ($sent['error'] !== '') {
        return array('error' => $sent['error'], 'value' => $value);
    }

    // One that left (nothing to clear, ticked already) has nothing to check.
    return array_key_exists($name, $sent['fields']) ? array('error' => '', 'value' => $sent['fields'][$name]) : null;
}

/**
 * What a call is told when fields of it are refused: every one with its
 * reason, a reason they share once. Pure.
 *
 * @param array $errors name => why
 * @param int   $sent   the fields the call gave
 * @return array error
 */
function ws_ai_fields_refused($errors, $sent)
{
    if ($sent < 2) {
        return array('error' => (string) reset($errors));
    }

    $names = array();

    foreach ($errors as $name => $why) {
        $names[(string) $why][] = (string) $name;
    }

    $lines = array();

    foreach ($names as $why => $of) {
        $lines[] = implode(', ', $of) . ' - ' . $why;
    }

    return array('error' => 'Nothing of this call is kept. Put these right and send all the fields again in one call: ' . implode(' | ', $lines));
}

/**
 * The fields kept from earlier calls that a call proposing the record again
 * leaves out, and that keep it from standing: once the kept change was
 * refused, they leave it, and every other kept field stays. Pure but for
 * $check.
 *
 * @param bool     $refused the kept change was refused as it stands
 * @param array    $change  the change with this call's fields laid over the kept ones
 * @param string[] $given   the fields of this call
 * @param callable $check   change => ws_changes_input()
 * @return string[] none when leaving them out does not mend it
 */
function ws_ai_fields_let_go($refused, $change, $given, $check)
{
    $earlier = $refused ? array_values(array_diff(array_keys($change['fields']), $given)) : array();
    $stands = function ($without) use ($change, $check) {
        $fields = array_diff_key($change['fields'], array_flip($without));

        return $fields && $check(array('fields' => $fields) + $change)['ok'];
    };

    foreach ($earlier as $name) {
        if ($stands(array($name))) {
            return array($name);
        }
    }

    // More than one: those that cannot be laid back over this call's own.
    if ((count($earlier) < 2) || !$stands($earlier)) {
        return array();
    }

    $out = $earlier;

    foreach ($earlier as $name) {
        $fewer = array_values(array_diff($out, array($name)));
        $out = $stands($fewer) ? $fewer : $out;
    }

    return $out;
}

/**
 * What the model is told of fields that left the kept change. Pure.
 *
 * @param string   $type
 * @param string[] $names ws_ai_fields_let_go()
 * @param string   $why   the refusal they caused
 * @return string '' for none
 */
function ws_ai_fields_let_go_told($type, $names, $why)
{
    return $names ? 'Taken out of it, since an earlier call gave it and it was refused: ' . implode(', ', array_map(function ($name) use ($type) {
        return ws_change_field_called($type, $name);
    }, $names)) . ' (' . rtrim(preg_replace('/^changes\[0\]: /', '', (string) $why), '. ') . '). If the person asked for that, say in your answer that it is not part of the proposal. ' : '';
}

/**
 * The fields a new record still needs, all of them; "a or b" where one of
 * several does. ws_change_create_check() names the first alone. Pure.
 *
 * @param string   $type
 * @param string[] $required the kind's required fields, one of which does
 * @param array    $fields   given so far
 * @return string[]
 */
function ws_ai_fields_missing($type, $required, $fields)
{
    $needs = array(
        'file'        => array('canvas', 'folder_id', 'format'),
        'task_note'   => array('task_id'),
        'task_file'   => array('task_id'),
        'variant_set' => array('variants'),
        'erp_quote'   => array('account_id', 'lines'),
    );
    $lacks = function ($name) use ($fields) {
        $value = $fields[$name] ?? '';

        return is_array($value) ? empty($value) : (trim((string) $value) === '');
    };
    $out = array();

    if ($required && !array_diff($required, array_filter($required, $lacks))) {
        $out[] = implode(' or ', $required);
    }

    return array_values(array_unique(array_merge($out, array_filter($needs[(string) $type] ?? array(), $lacks))));
}
