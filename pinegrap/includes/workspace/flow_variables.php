<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a flow's variables: named values kept on the flow between its
 * runs. The graph declares them ("variables": {name, kind, start}); a number
 * or a text of up to 255 characters, twenty a flow at most. The values live
 * in ws_flow_variables, one row a variable of the live version: publishing
 * writes a new variable at its start value, keeps the value of one with the
 * same name and kind, starts again one whose kind changed and drops those the
 * version no longer declares (ws_flow_variables_plan()).
 *
 * A box reads a variable as {{var.<name>}} (with a fallback as a box's value
 * takes one); the graph check refuses a name the flow does not declare. A
 * run sets a value, or adds to or takes from a number; Add and Subtract are
 * one UPDATE of the stored number, so two runs at once both count. A person
 * who may change the flow corrects a value, and each correction is a line of
 * the Site Log.
 *
 * A text a run writes from private material keeps that mark with it, for the
 * content rules (ws_flow_variable_private()): the row's num_value, which a
 * text does not use, is 1. A number holds no words and is never marked.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most variables a flow declares. */
define('WS_FLOW_MAX_VARIABLES', 20);

/** The longest text a variable holds, in characters. */
define('WS_FLOW_VARIABLE_TEXT', 255);

/** The largest number a variable holds, in either direction (DECIMAL(24,6)). */
define('WS_FLOW_VARIABLE_LIMIT', 1.0E18);

/**
 * A variable a box's text reads: {{var.<name>}} (group 1 the name), which may
 * end in "|" and what to write when the value is empty (group 2), escaped as
 * WS_STEP_VALUE_PATTERN's fallback is.
 */
define('WS_FLOW_VARIABLE_PATTERN', '/\{\{var\.([a-z][a-z0-9_]{0,31})(?:\|((?:[^\\\\{}\r\n]|\\\\[\\\\{}|]){0,400}))?\}\}/');

/* ---------------------------------------------------------------------------
   The declarations and values (pure)
   --------------------------------------------------------------------------- */

/**
 * The kinds a variable may be.
 *
 * @return string[]
 */
function ws_flow_variable_kinds()
{
    return array('number', 'text');
}

/**
 * Whether a variable's name is one a box can read: small letters, digits and
 * _, starting with a letter, at most 32 characters. Pure.
 *
 * @param mixed $name
 * @return bool
 */
function ws_flow_variable_name_valid($name)
{
    return is_string($name) && (preg_match('/^[a-z][a-z0-9_]{0,31}$/', $name) === 1);
}

/**
 * A number as a variable keeps it: a plain decimal of up to six places, no
 * trailing zeros, '0' for minus zero; null for anything that is not a number
 * or lies beyond WS_FLOW_VARIABLE_LIMIT. Pure.
 *
 * @param mixed $value
 * @return string|null
 */
function ws_flow_variable_number($value)
{
    if (is_int($value)) {
        $value = (string) $value;
    }

    if (is_string($value)) {
        $value = trim($value);

        if (preg_match('/^([+-]?)([0-9]{1,30})(?:\.([0-9]{1,6}))?$/', $value, $parts) === 1) {
            $whole = ltrim($parts[2], '0');

            if (strlen($whole) > 18) {
                return null;
            }

            $fraction = rtrim($parts[3] ?? '', '0');
            $out = (($whole === '') ? '0' : $whole) . (($fraction !== '') ? '.' . $fraction : '');

            return (($parts[1] === '-') && ($out !== '0')) ? '-' . $out : $out;
        }

        if (!is_numeric($value)) {
            return null;
        }

        $value = (float) $value;
    }

    if (!is_float($value) || !is_finite($value) || (abs($value) >= WS_FLOW_VARIABLE_LIMIT)) {
        return null;
    }

    // sprintf() with F ignores the locale, as the database needs.
    return ws_flow_variable_number(sprintf('%.6F', round($value, 6)));
}

/**
 * A number with its sign turned: what Subtract adds. Pure.
 *
 * @param string $number ws_flow_variable_number()
 * @return string
 */
function ws_flow_variable_negated($number)
{
    $number = (string) $number;

    if (($number === '0') || ($number === '')) {
        return '0';
    }

    return ($number[0] === '-') ? substr($number, 1) : '-' . $number;
}

/**
 * A value as a variable of a kind keeps it: a number as
 * ws_flow_variable_number(), else as the site writes it (12,5), a text on one line cut to
 * WS_FLOW_VARIABLE_TEXT characters; null for a value the kind does not take
 * or a kind the flow does not know. Pure but for the site's decimal mark.
 *
 * @param string $kind
 * @param mixed  $value
 * @return string|null
 */
function ws_flow_variable_value($kind, $value)
{
    if ($kind === 'number') {
        $number = ws_flow_variable_number($value);

        return (($number === null) && is_string($value) && function_exists('ws_flow_set_variable_number')) ? ws_flow_set_variable_number($value) : $number;
    }

    if (($kind !== 'text') || !is_scalar($value) || is_bool($value)) {
        return null;
    }

    return ws_flow_line($value, WS_FLOW_VARIABLE_TEXT);
}

/**
 * The declarations as the graph keeps them, in their order: each {name,
 * kind, start}, the start value in its kind (0 for a number, '' for a text
 * when the one written is not one). A name or a kind that is wrong, or a
 * name written twice, is kept for ws_flow_variable_problems() to name.
 * Pure.
 *
 * @param mixed $variables
 * @return array[] name, kind, start
 */
function ws_flow_variables_normalize($variables)
{
    $out = array();

    foreach (is_array($variables) ? $variables : array() as $variable) {
        if (!is_array($variable)) {
            continue;
        }

        $kind = ws_flow_token($variable['kind'] ?? '', 8);
        $start = ws_flow_variable_value($kind, $variable['start'] ?? null);

        $out[] = array(
            'name'  => ws_flow_token($variable['name'] ?? '', 64),
            'kind'  => $kind,
            'start' => ($start !== null) ? $start : (($kind === 'number') ? '0' : ''),
        );
    }

    return $out;
}

/**
 * What is wrong with a graph's declarations: more than
 * WS_FLOW_MAX_VARIABLES, a name a box cannot read, a name written twice, a
 * kind the flow does not know. Pure.
 *
 * @param array $variables ws_flow_variables_normalize()
 * @return array[] ws_flow_problem()
 */
function ws_flow_variable_problems($variables)
{
    $problems = array();
    $seen = array();

    if (count($variables) > WS_FLOW_MAX_VARIABLES) {
        $problems[] = ws_flow_problem('too_many', null, null, lang(array('string' => 'A flow can hold at most {var:1} variables.', 'vars' => WS_FLOW_MAX_VARIABLES)));
    }

    foreach ($variables as $variable) {
        $name = (string) $variable['name'];

        if (!ws_flow_variable_name_valid($name)) {
            $problems[] = ws_flow_problem('bad_variable', null, null, lang(array('string' => 'The variable {var:1} needs a name of small letters, digits and _ that starts with a letter, at most 32 characters.', 'vars' => ($name !== '') ? $name : '?')));
        } elseif (isset($seen[$name])) {
            $problems[] = ws_flow_problem('bad_variable', null, null, lang(array('string' => 'Two variables are called {var:1}.', 'vars' => $name)));
        } elseif (!in_array($variable['kind'], ws_flow_variable_kinds(), true)) {
            $problems[] = ws_flow_problem('bad_variable', null, null, lang(array('string' => 'The variable {var:1} needs to be a number or a text.', 'vars' => $name)));
        }

        $seen[$name] = true;
    }

    return $problems;
}

/**
 * The variables a text reads ({{var.<name>}}), each once, in the order
 * read. Pure.
 *
 * @param string $text
 * @return string[]
 */
function ws_flow_variable_names_read($text)
{
    if (!is_string($text) || (strpos($text, '{{var.') === false) || !preg_match_all(WS_FLOW_VARIABLE_PATTERN, $text, $found)) {
        return array();
    }

    return array_values(array_unique($found[1]));
}

/**
 * Is a text one variable alone ({{var.<name>}}, a fallback allowed), which
 * a box that takes one value reads as it is? Pure.
 *
 * @param string $text
 * @return bool
 */
function ws_flow_variable_alone($text)
{
    $text = trim((string) $text);

    return (preg_match(WS_FLOW_VARIABLE_PATTERN, $text, $match) === 1) && ($match[0] === $text);
}

/**
 * bad_reference for each box that reads a variable the flow does not
 * declare, or puts a text variable into an address, which takes numbers
 * only, once per box and name. Pure.
 *
 * @param array $nodes     node id => box
 * @param array $variables ws_flow_variables_normalize()
 * @param array $names     ws_flow_box_names()
 * @return array[] ws_flow_problem()
 */
function ws_flow_variable_reference_problems($nodes, $variables, $names)
{
    $declared = array_column($variables, 'kind', 'name');
    $steps = function_exists('ws_step_kinds') ? ws_step_kinds() : array();
    $problems = array();

    foreach ($nodes as $id => $node) {
        $read = array();
        $in_address = array();

        foreach ($steps[$node['kind']]['urls'] ?? array() as $key) {
            $in_address = array_merge($in_address, ws_flow_variable_names_read((string) ($node['config'][$key] ?? '')));
        }

        foreach (ws_flow_node_texts($node) as $text) {
            $read = array_merge($read, ws_flow_variable_names_read($text));
        }

        foreach (array_unique($read) as $name) {
            if (!isset($declared[$name])) {
                $problems[] = ws_flow_problem('bad_reference', (string) $id, null, lang(array('string' => 'The box {var:1} reads the variable {var:2}, which the flow does not declare.', 'vars' => array($names[(string) $id] ?? ws_flow_box_name($node), $name))));
            } elseif (($declared[$name] === 'text') && in_array($name, $in_address, true)) {
                $problems[] = ws_flow_problem('bad_reference', (string) $id, null, lang(array('string' => 'The box {var:1} puts {var:2} into its address, which takes only a number.', 'vars' => array($names[(string) $id] ?? ws_flow_box_name($node), lang('Variables') . ' › ' . $name))));
            }
        }
    }

    return $problems;
}

/**
 * What publishing a version does to the stored values: the variables to
 * write at their start value (insert), those whose kind changed and start
 * again (reset), the names whose value is kept (keep) and the names the
 * version no longer declares (delete). A declaration that is wrong, or a
 * name's second one, is left out: a published version has none. Pure.
 *
 * @param array $declared ws_flow_variables_normalize() of the version
 * @param array $rows     name => ws_flow_variables row
 * @return array insert, reset, keep, delete
 */
function ws_flow_variables_plan($declared, $rows)
{
    $plan = array('insert' => array(), 'reset' => array(), 'keep' => array(), 'delete' => array());
    $seen = array();

    foreach ($declared as $variable) {
        $name = (string) $variable['name'];

        if (!ws_flow_variable_name_valid($name) || isset($seen[$name]) || !in_array($variable['kind'], ws_flow_variable_kinds(), true)) {
            continue;
        }

        $seen[$name] = true;

        if (!isset($rows[$name])) {
            $plan['insert'][] = $variable;
        } elseif ((string) $rows[$name]['kind'] !== $variable['kind']) {
            $plan['reset'][] = $variable;
        } else {
            $plan['keep'][] = $name;
        }
    }

    foreach (array_keys($rows) as $name) {
        if (!isset($seen[(string) $name])) {
            $plan['delete'][] = (string) $name;
        }
    }

    return $plan;
}

/**
 * A stored variable as it is answered: its value in its kind, who changed
 * it last (a person, a run, or null for either when publishing wrote it).
 * Pure.
 *
 * @param array $row ws_flow_variables row
 * @return array name, kind, value, changed_at, changed_by, changed_run
 */
function ws_flow_variable_present($row)
{
    $kind = (string) $row['kind'];
    $value = ($kind === 'number') ? ws_flow_variable_number((string) $row['num_value']) : (string) $row['text_value'];

    return array(
        'name'        => (string) $row['name'],
        'kind'        => $kind,
        'value'       => (string) $value,
        'changed_at'  => (int) $row['changed_at'],
        'changed_by'  => ((int) $row['changed_by'] > 0) ? (int) $row['changed_by'] : null,
        'changed_run' => ((int) $row['changed_run'] > 0) ? (int) $row['changed_run'] : null,
    );
}

/* ---------------------------------------------------------------------------
   The store
   --------------------------------------------------------------------------- */

/**
 * Is the variables' table there (2026.11.0, 11.0.328)?
 *
 * @return bool
 */
function ws_flow_variables_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('pg_schema_has') && pg_schema_has('ws_flow_variables');
    }

    return $ready;
}

/**
 * The stored variables of a flow, by name, in the order they were written.
 *
 * @param int $flow_id
 * @return array name => row
 */
function ws_flow_variable_rows($flow_id)
{
    if (!ws_flow_variables_ready() || ((int) $flow_id <= 0)) {
        return array();
    }

    $out = array();

    foreach ((array) db_items("SELECT * FROM ws_flow_variables WHERE flow_id = '" . (int) $flow_id . "' ORDER BY id") as $row) {
        $out[(string) $row['name']] = $row;
    }

    return $out;
}

/**
 * One stored variable of a flow, null when the live version declares none
 * by that name.
 *
 * @param int    $flow_id
 * @param string $name
 * @return array|null row
 */
function ws_flow_variable_row($flow_id, $name)
{
    if (!ws_flow_variables_ready() || ((int) $flow_id <= 0) || !ws_flow_variable_name_valid($name)) {
        return null;
    }

    $result = db_q("SELECT * FROM ws_flow_variables WHERE flow_id = ? AND name = ?", array((int) $flow_id, (string) $name));
    $row = $result ? mysqli_fetch_assoc($result) : null;

    return is_array($row) ? $row : null;
}

/**
 * The value of a flow's variable now, in its kind; null for a name the live
 * version does not declare.
 *
 * @param int    $flow_id
 * @param string $name
 * @return string|null
 */
function ws_flow_variable_read($flow_id, $name)
{
    $row = ws_flow_variable_row($flow_id, $name);

    return $row ? ws_flow_variable_present($row)['value'] : null;
}

/**
 * Whether a variable's stored value is a text a run wrote from private
 * material (content_rules.php). Pure.
 *
 * @param array|null $row ws_flow_variables row
 * @return bool
 */
function ws_flow_variable_private($row)
{
    return is_array($row) && ((string) ($row['kind'] ?? '') === 'text') && ((float) ($row['num_value'] ?? 0) > 0);
}

/**
 * Writes the variables a version just published declares
 * (ws_flow_variables_plan()): new ones at their start value, one whose kind
 * changed started again, one no longer declared deleted; the value of one
 * with the same name and kind is kept. A row written meanwhile by a second
 * publish is left as that publish wrote it (INSERT IGNORE on the name).
 *
 * @param int   $flow_id
 * @param array $graph ws_flow_graph_normalize() of the version
 * @return bool every statement ran
 */
function ws_flow_variables_declare($flow_id, $graph)
{
    if (!ws_flow_variables_ready() || ((int) $flow_id <= 0)) {
        return false;
    }

    $flow_id = (int) $flow_id;
    $plan = ws_flow_variables_plan((array) ($graph['variables'] ?? array()), ws_flow_variable_rows($flow_id));
    $now = time();
    $ok = true;

    foreach ($plan['insert'] as $variable) {
        $ok = (bool) db_q("INSERT IGNORE INTO ws_flow_variables (flow_id, name, kind, num_value, text_value, changed_at, changed_by, changed_run) VALUES (?, ?, ?, ?, ?, ?, 0, 0)",
            array($flow_id, $variable['name'], $variable['kind'], ($variable['kind'] === 'number') ? $variable['start'] : '0', ($variable['kind'] === 'text') ? $variable['start'] : '', $now)) && $ok;
    }

    foreach ($plan['reset'] as $variable) {
        $ok = (bool) db_q("UPDATE ws_flow_variables SET kind = ?, num_value = ?, text_value = ?, changed_at = ?, changed_by = 0, changed_run = 0 WHERE flow_id = ? AND name = ?",
            array($variable['kind'], ($variable['kind'] === 'number') ? $variable['start'] : '0', ($variable['kind'] === 'text') ? $variable['start'] : '', $now, $flow_id, $variable['name'])) && $ok;
    }

    foreach ($plan['delete'] as $name) {
        $ok = (bool) db_q("DELETE FROM ws_flow_variables WHERE flow_id = ? AND name = ?", array($flow_id, $name)) && $ok;
    }

    return $ok;
}

/**
 * Sets a flow's variable to a value of its kind, as a run's box or a
 * correction does. A text's private mark is written with it, or left as it
 * stands in the row at the moment of the write.
 *
 * @param int    $flow_id
 * @param string $name
 * @param mixed  $value
 * @param int    $by  the person, 0 for a run
 * @param int    $run the run, 0 for a person
 * @param bool|null $private the text comes from private material; null leaves
 *                        the mark as it stands
 * @return array ok, error, row (as stored after the write)
 */
function ws_flow_variable_set($flow_id, $name, $value, $by = 0, $run = 0, $private = false)
{
    $row = ws_flow_variable_row($flow_id, $name);

    if (!$row) {
        return array('ok' => false, 'error' => 'unknown', 'row' => null);
    }

    $kind = (string) $row['kind'];
    $value = ws_flow_variable_value($kind, $value);

    if ($value === null) {
        return array('ok' => false, 'error' => 'bad_value', 'row' => $row);
    }

    $mark = ($private === null) ? '' : 'num_value = ' . ($private ? 1 : 0) . ', ';
    $written = db_q("UPDATE ws_flow_variables SET " . (($kind === 'number') ? 'num_value' : $mark . 'text_value') . " = ?, changed_at = ?, changed_by = ?, changed_run = ? WHERE flow_id = ? AND name = ? AND kind = ?",
        array($value, time(), (int) $by, (int) $run, (int) $flow_id, (string) $name, $kind));

    return $written ? array('ok' => true, 'error' => '', 'row' => ws_flow_variable_row($flow_id, $name)) : array('ok' => false, 'error' => 'not_written', 'row' => $row);
}

/**
 * Adds a number to a flow's number variable in one UPDATE, so two runs
 * adding at once both count; Subtract adds the number negated
 * (ws_flow_variable_negated()). A text variable, or one not declared, is
 * left as it is.
 *
 * @param int    $flow_id
 * @param string $name
 * @param mixed  $amount
 * @param int    $by  the person, 0 for a run
 * @param int    $run the run, 0 for a person
 * @return bool the value was added to (0 added to a number counts)
 */
function ws_flow_variable_add($flow_id, $name, $amount, $by = 0, $run = 0)
{
    $amount = ws_flow_variable_number($amount);

    if (!ws_flow_variables_ready() || ($amount === null) || ((int) $flow_id <= 0) || !ws_flow_variable_name_valid($name)) {
        return false;
    }

    // The amount is bound as a quoted decimal; MySQL reads it exactly.
    $written = db_q("UPDATE ws_flow_variables SET num_value = num_value + ?, changed_at = ?, changed_by = ?, changed_run = ? WHERE flow_id = ? AND name = ? AND kind = 'number'",
        array($amount, time(), (int) $by, (int) $run, (int) $flow_id, (string) $name));

    $changed = $written ? (int) mysqli_affected_rows(db::$con) : 0;

    return ws_flow_variable_add_took((bool) $written, $changed, ($changed > 0) ? null : ws_flow_variable_row($flow_id, $name));
}

/**
 * Whether an Add's UPDATE took: it changed the row, or it ran and the
 * variable is a number it had nothing to change on (0 added in the same
 * second as the same run's last write: MySQL counts no row changed). Pure.
 *
 * @param bool       $written the UPDATE ran
 * @param int        $changed the rows it changed
 * @param array|null $row     the variable's row, read when none changed
 * @return bool
 */
function ws_flow_variable_add_took($written, $changed, $row)
{
    if (!$written) {
        return false;
    }

    return ($changed > 0) || (is_array($row) && ((string) ($row['kind'] ?? '') === 'number'));
}

/**
 * Whether the person may correct a flow's variable to a value: the flow is
 * theirs to change, its live version declares the variable, and the value
 * is one of its kind.
 *
 * @param array  $viewer
 * @param array  $flow  ws_flow_for() row with access
 * @param string $name
 * @param mixed  $value
 * @return array ok, error, status, field, row, value
 */
function ws_flow_variable_correct_check($viewer, $flow, $name, $value)
{
    $refused = function ($error, $status, $field = '') {
        return ws_flow_refusal($error, $status, $field) + array('row' => null, 'value' => null);
    };

    if (!ws_flow_variables_ready()) {
        return $refused(lang('Flow variables are not set up yet. Run the database upgrade first.'), 503);
    }

    if (($flow['access'] ?? '') !== 'edit') {
        return $refused(lang('Only the owner of a flow can change it.'), 403);
    }

    $row = ws_flow_variable_row($flow['id'], (string) $name);

    if (!$row) {
        return $refused(lang('The flow has no such variable.'), 404, 'name');
    }

    $kept = ws_flow_variable_value((string) $row['kind'], $value);

    if ($kept === null) {
        return $refused(($row['kind'] === 'number') ? lang('The value needs to be a number.') : lang('The value needs to be a text.'), 422, 'value');
    }

    return array('ok' => true, 'error' => '', 'status' => 200, 'field' => '', 'row' => $row, 'value' => $kept);
}

/**
 * A correction of a flow's variable, with a line in the Site Log naming the
 * value before and after. Only the person's own correction clears a text's
 * private mark: an application or a connection leaves it as it stands. The
 * line names the variable alone where the text was marked or still is.
 *
 * @param array  $viewer
 * @param array  $flow
 * @param string $name
 * @param mixed  $value
 * @param bool   $by_person the person themself corrects it, on the canvas or
 *                          from their own devices (ws_api_flow_by_person())
 * @return array ok, error, status, field, variable (ws_flow_variable_present())
 */
function ws_flow_variable_correct($viewer, $flow, $name, $value, $by_person)
{
    $check = ws_flow_variable_correct_check($viewer, $flow, $name, $value);

    if (!$check['ok']) {
        return $check + array('variable' => null);
    }

    $before = ws_flow_variable_present($check['row'])['value'];
    $result = ws_flow_variable_set($flow['id'], $name, $check['value'], (int) $viewer['id'], 0, $by_person ? false : null);

    if (!$result['ok']) {
        return ws_flow_refusal(lang('The variable could not be changed.')) + array('variable' => null);
    }

    // Read after the write too: a run may have marked the text in between.
    $line = (ws_flow_variable_private($check['row']) || ws_flow_variable_private($result['row']))
        ? lang(array('string' => 'workspace flow ({var:1}): the variable {var:2} was changed', 'vars' => array($flow['name'], $name)))
        : lang(array('string' => 'workspace flow ({var:1}): the variable {var:2} was changed from "{var:3}" to "{var:4}"', 'vars' => array($flow['name'], $name, $before, $check['value'])));
    log_activity($line, (string) ($_SESSION['sessionusername'] ?? ''));

    return array('ok' => true, 'error' => '', 'status' => 200, 'field' => '', 'variable' => ws_flow_variable_present($result['row']));
}
