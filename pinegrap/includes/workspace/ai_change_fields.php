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
