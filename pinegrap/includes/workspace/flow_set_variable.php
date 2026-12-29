<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the "Set a variable" box of a flow (kind set_variable) and the
 * flow's variables as the run's values. The box names a variable the flow
 * declares, then sets it to a value, or adds a number to it or subtracts one
 * (one UPDATE, ws_flow_variable_add()); its value may read the run's values
 * and the variables. The box gives the value after it as `value`.
 *
 * Every box reads a variable as {{var.<name>}}: the values a box fills its
 * texts with carry the variables under WS_FLOW_VARIABLES_KEY, read from the
 * table when the box runs (ws_flow_variables_now()). A trial reads them too
 * and writes none: a Set a variable box there only says what it would set,
 * and the boxes after it read that value.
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
 * The key the flow's variables ({{var.<name>}}) sit under among the values
 * a box fills its texts with (ws_step_run_values()): never a box id.
 */
define('WS_FLOW_VARIABLES_KEY', '@var');

/** Where a run's values name the variables whose text is private: name => 1. */
define('WS_FLOW_VARIABLES_PRIVATE', '@var_private');

/**
 * What a Set a variable box may do, by its label.
 *
 * @return array op => label
 */
function ws_flow_set_variable_ops()
{
    return array(
        'set'      => lang('Set to'),
        'add'      => lang('Add'),
        'subtract' => lang('Subtract'),
    );
}

/**
 * A Set a variable box's settings as kept: the variable's name, what it
 * does (set when not known) and the value, one line. Pure.
 *
 * @param array $config
 * @return array name, op, value
 */
function ws_flow_set_variable_normalize($config)
{
    $op = is_string($config['op'] ?? null) ? $config['op'] : '';

    return array(
        'name'  => ws_flow_token($config['name'] ?? '', 64),
        'op'    => isset(ws_flow_set_variable_ops()[$op]) ? $op : 'set',
        'value' => ws_flow_line(is_scalar($config['value'] ?? null) ? (string) $config['value'] : '', 1000),
    );
}

/**
 * What a Set a variable box still lacks, in sentences: a variable the flow
 * declares, a number variable for Add and Subtract, a number to add, and a
 * typed value the variable's kind takes. A value that reads the run's
 * values is looked at when the box runs. Pure but for lang().
 *
 * @param array  $config    ws_flow_set_variable_normalize()
 * @param string $name      the box's name in the sentences
 * @param array  $variables ws_flow_variables_normalize() of the graph
 * @return string[]
 */
function ws_flow_set_variable_problems($config, $name, $variables)
{
    if ($config['name'] === '') {
        return array(lang(array('string' => 'The box {var:1} needs a variable to set.', 'vars' => $name)));
    }

    $kind = '';

    foreach ((array) $variables as $variable) {
        if ((string) $variable['name'] === $config['name']) {
            $kind = (string) $variable['kind'];
            break;
        }
    }

    if ($kind === '') {
        return array(lang(array('string' => 'The box {var:1} sets the variable {var:2}, which the flow does not declare.', 'vars' => array($name, $config['name']))));
    }

    $adds = ($config['op'] !== 'set');

    if ($adds && ($kind !== 'number')) {
        return array(lang(array('string' => 'The box {var:1} adds to or subtracts from {var:2}, which is a text: only a number can be added to.', 'vars' => array($name, $config['name']))));
    }

    if ($adds && ($config['value'] === '')) {
        return array(lang(array('string' => 'The box {var:1} needs the number to add or subtract.', 'vars' => $name)));
    }

    if (($kind === 'number') && ($config['value'] !== '') && (strpos($config['value'], '{{') === false) && (ws_flow_set_variable_number($config['value']) === null)) {
        return array(lang(array('string' => 'The box {var:1} needs a number for {var:2}.', 'vars' => array($name, $config['name']))));
    }

    return array();
}

/**
 * A number a box's value gives: a plain decimal (1500.5), else one written
 * as the site writes numbers (1.500,50); null for no number. One typed in
 * the box is read the site's way first (ws_flow_typed_number()): where a
 * comma marks decimals 1.500 is fifteen hundred, while a run's 1.500 is a
 * machine number. Pure but for the site's decimal mark.
 *
 * @param string $text
 * @param bool   $typed written in the box, not filled in from the run
 * @return string|null ws_flow_variable_number()
 */
function ws_flow_set_variable_number($text, $typed = false)
{
    // Its dots group thousands: taken out, so a long number keeps every digit.
    if ($typed && ws_calc_decimal_comma() && (preg_match('/^[+-]?[1-9][0-9]{0,2}(\.[0-9]{3})+$/', trim((string) $text)) === 1)) {
        $text = str_replace('.', '', (string) $text);
    }

    $number = ws_flow_variable_number((string) $text);

    if ($number !== null) {
        return $number;
    }

    $typed = function_exists('ws_flow_typed_number') ? ws_flow_typed_number((string) $text) : null;

    return ($typed !== null) ? ws_flow_variable_number((float) $typed) : null;
}

/**
 * What a Set a variable box does to a variable whose value now is known:
 * the value after it, the amount Add and Subtract add, and the sentence
 * the box keeps. A value its kind does not take refuses. Pure but for
 * lang().
 *
 * @param array  $config ws_flow_set_variable_normalize()
 * @param string $kind   the variable's kind
 * @param string $now    its value now
 * @param string $filled the box's value with the run's values in it
 * @return array ok, error, value (after), amount (Add and Subtract, signed), text
 */
function ws_flow_set_variable_outcome($config, $kind, $now, $filled)
{
    $name = $config['name'];
    // Typed as it is, or filled in with a value of the run or a variable.
    $typed = (strpos((string) ($config['value'] ?? ''), '{{') === false);
    $refused = function ($error) {
        return array('ok' => false, 'error' => $error, 'value' => '', 'amount' => '', 'text' => '');
    };

    if ($config['op'] === 'set') {
        $value = ($kind === 'number') ? (($filled === '') ? '0' : ws_flow_set_variable_number($filled, $typed)) : ws_flow_variable_value($kind, $filled);

        if ($value === null) {
            return $refused(lang(array('string' => 'The variable {var:1} takes a number, not “{var:2}”.', 'vars' => array($name, $filled))));
        }

        return array('ok' => true, 'error' => '', 'value' => $value, 'amount' => '',
            'text' => lang(array('string' => 'Set {var:1} to “{var:2}”.', 'vars' => array($name, $value))));
    }

    if ($kind !== 'number') {
        return $refused(lang(array('string' => 'The variable {var:1} is a text: only a number can be added to.', 'vars' => $name)));
    }

    $amount = ws_flow_set_variable_number($filled, $typed);

    if ($amount === null) {
        return $refused(lang(array('string' => 'The variable {var:1} takes a number, not “{var:2}”.', 'vars' => array($name, $filled))));
    }

    $amount = ($config['op'] === 'subtract') ? ws_flow_variable_negated($amount) : $amount;
    $after = ws_flow_variable_number((float) $now + (float) $amount);

    if ($after === null) {
        return $refused(lang(array('string' => 'The variable {var:1} would grow past the largest number it holds.', 'vars' => $name)));
    }

    return array('ok' => true, 'error' => '', 'value' => $after, 'amount' => $amount, 'text' => ws_flow_set_variable_said($config, $amount, $after));
}

/**
 * A Set a variable box's value with the run's values and the variables in
 * it, trimmed, each as it was given: a variable is data, so the word joiner
 * a text people read gets after each brace (ws_step_fill_value()) is not
 * kept; wherever the variable is placed later it is made safe there. Pure.
 *
 * @param string $value  the box's value
 * @param array  $values the run's values, the variables under WS_FLOW_VARIABLES_KEY
 * @return string
 */
function ws_flow_set_variable_filled($value, $values)
{
    return trim(str_replace("{\u{2060}", '{', ws_step_fill_nodes((string) $value, $values, 'text')));
}

/**
 * The sentence a Set a variable box that added or subtracted keeps. Pure
 * but for lang().
 *
 * @param array  $config ws_flow_set_variable_normalize()
 * @param string $amount the amount added, signed
 * @param string $after  the value after it
 * @return string
 */
function ws_flow_set_variable_said($config, $amount, $after)
{
    return ($config['op'] === 'subtract')
        ? lang(array('string' => 'Subtracted {var:2} from {var:1}: it is “{var:3}”.', 'vars' => array($config['name'], ws_flow_variable_negated($amount), $after)))
        : lang(array('string' => 'Added {var:2} to {var:1}: it is “{var:3}”.', 'vars' => array($config['name'], $amount, $after)));
}

/**
 * The values of the variables a graph declares, by name, as a box reads
 * them: the stored value of a variable of the same kind, else its start
 * value (a draft's new variable, a flow not yet published). Pure.
 *
 * @param array $declared ws_flow_variables_normalize() of the graph
 * @param array $rows     name => ws_flow_variables row
 * @return array name => value
 */
function ws_flow_variables_now($declared, $rows)
{
    $out = array();

    foreach ((array) $declared as $variable) {
        $name = (string) $variable['name'];

        if (!ws_flow_variable_name_valid($name) || isset($out[$name])) {
            continue;
        }

        $row = $rows[$name] ?? null;
        $out[$name] = (is_array($row) && ((string) $row['kind'] === (string) $variable['kind'])) ? ws_flow_variable_present($row)['value'] : (string) $variable['start'];
    }

    return $out;
}

/**
 * The same variables as a run's values hold them, with those whose text a run
 * wrote from private material: the value and its mark are of one read.
 *
 * @param int   $flow_id
 * @param array $graph ws_flow_graph_normalize()
 * @return array WS_FLOW_VARIABLES_KEY => name => value, WS_FLOW_VARIABLES_PRIVATE => name => 1
 */
function ws_flow_variables_in_run($flow_id, $graph)
{
    $declared = (array) ($graph['variables'] ?? array());
    $rows = empty($declared) ? array() : ws_flow_variable_rows((int) $flow_id);
    $private = array();

    foreach ($declared as $variable) {
        $name = (string) $variable['name'];

        if (((string) $variable['kind'] === 'text') && ws_flow_variable_private($rows[$name] ?? null)) {
            $private[$name] = 1;
        }
    }

    return array(WS_FLOW_VARIABLES_KEY => ws_flow_variables_now($declared, $rows), WS_FLOW_VARIABLES_PRIVATE => $private);
}

/**
 * The variables of a flow as its graph's boxes read them now.
 *
 * @param int   $flow_id
 * @param array $graph ws_flow_graph_normalize()
 * @return array name => value
 */
function ws_flow_variables_for($flow_id, $graph)
{
    $declared = (array) ($graph['variables'] ?? array());

    return empty($declared) ? array() : ws_flow_variables_now($declared, ws_flow_variable_rows((int) $flow_id));
}

/**
 * The stored variables of a flow as the editor's name window lists them:
 * each answered as the API answers it, with the name of the person who
 * changed it last ('' for a run or publishing).
 *
 * @param int $flow_id
 * @return array[] ws_flow_variable_present() plus changed_by_name
 */
function ws_flow_variables_shown($flow_id)
{
    $out = array();

    foreach (ws_flow_variable_rows((int) $flow_id) as $row) {
        $shown = ws_flow_variable_present($row);
        $shown['changed_by_name'] = ($shown['changed_by'] !== null) ? (string) ws_person_name($shown['changed_by']) : '';
        $out[] = $shown;
    }

    return $out;
}

/**
 * Fills the {{var.<name>}} of a text with the variables among the values;
 * one with no value, or an empty one, gives its fallback. Each value is
 * made safe for where the text lands (ws_step_fill_value()). Pure.
 *
 * @param string $text
 * @param array  $values the box's values, the variables under WS_FLOW_VARIABLES_KEY
 * @param string $target ws_step_fill_target(); '' leaves the values as they are
 * @return string
 */
function ws_flow_variables_fill($text, $values, $target = 'text')
{
    $text = (string) $text;

    if (strpos($text, '{{var.') === false) {
        return $text;
    }

    $variables = is_array($values[WS_FLOW_VARIABLES_KEY] ?? null) ? $values[WS_FLOW_VARIABLES_KEY] : array();

    return (string) preg_replace_callback(WS_FLOW_VARIABLE_PATTERN, function ($match) use ($variables, $target) {
        $value = $variables[$match[1]] ?? '';
        $value = is_scalar($value) ? (string) $value : '';

        if ($value === '') {
            $value = (string) preg_replace('/\\\\([\\\\{}|])/', '$1', (string) ($match[2] ?? ''));
        }

        return ($target === '') ? $value : ws_step_fill_value($value, $target);
    }, $text);
}

/**
 * A text with its {{var.<name>}} filled (ws_flow_variables_fill()) and each
 * part between them handed to $rest, which fills the run's values: one pass
 * over the text, so a variable's value is never read again as a value of the
 * run, nor a run's value as a variable, whatever the target does to braces.
 * Pure when $rest is.
 *
 * @param string   $text
 * @param array    $values the variables under WS_FLOW_VARIABLES_KEY
 * @param string   $target ws_step_fill_target(); '' leaves the values as they are
 * @param callable $rest   string => string, for the parts between the variables
 * @return string
 */
function ws_flow_variables_around($text, $values, $target, $rest)
{
    $text = (string) $text;

    if ((strpos($text, '{{var.') === false) || !preg_match_all(WS_FLOW_VARIABLE_PATTERN, $text, $found, PREG_OFFSET_CAPTURE)) {
        return (string) $rest($text);
    }

    $out = '';
    $at = 0;

    foreach ($found[0] as $token) {
        $out .= (string) $rest(substr($text, $at, $token[1] - $at)) . ws_flow_variables_fill($token[0], $values, $target);
        $at = $token[1] + strlen($token[0]);
    }

    return $out . (string) $rest(substr($text, $at));
}

/**
 * A formula with each {{var.<name>}} that holds a number put in as that
 * number, with the decimal mark the calculator reads formulas by (1.125 is
 * 1,125 where a comma marks decimals, else it would read 1125) and inside
 * brackets, so a comma after it separates arguments; one that holds none is
 * left, so the formula gives no value, as for a value of a box that is not
 * a number. Pure but for the site's decimal mark.
 *
 * @param string $formula
 * @param array  $values the variables under WS_FLOW_VARIABLES_KEY
 * @return string
 */
function ws_flow_variables_fill_numbers($formula, $values)
{
    $formula = (string) $formula;

    if (strpos($formula, '{{var.') === false) {
        return $formula;
    }

    return (string) preg_replace_callback(WS_FLOW_VARIABLE_PATTERN, function ($match) use ($values) {
        $number = ws_flow_variable_number($values[WS_FLOW_VARIABLES_KEY][$match[1]] ?? null);

        return ($number === null) ? $match[0] : '(' . (ws_calc_decimal_comma() ? str_replace('.', ',', $number) : $number) . ')';
    }, $formula);
}

/**
 * The value a reference that is one whole {{var.<name>}} reads among the
 * values, null when the reference is no variable (a condition's value).
 * Pure.
 *
 * @param string $ref
 * @param array  $values the variables under WS_FLOW_VARIABLES_KEY
 * @return string|null
 */
function ws_flow_variable_ref_value($ref, $values)
{
    if (preg_match('/^\{\{var\.([a-z][a-z0-9_]{0,31})\}\}$/', (string) $ref, $match) !== 1) {
        return null;
    }

    $value = $values[WS_FLOW_VARIABLES_KEY][$match[1]] ?? '';

    return is_scalar($value) ? (string) $value : '';
}

/**
 * The kind a graph declares a variable as, '' for none. Pure.
 *
 * @param array  $graph
 * @param string $name
 * @return string
 */
function ws_flow_variable_kind_in($graph, $name)
{
    foreach ((array) ($graph['variables'] ?? array()) as $variable) {
        if ((string) $variable['name'] === (string) $name) {
            return (string) $variable['kind'];
        }
    }

    return '';
}

/**
 * What a Set a variable box would do, without doing it, as Try and a trial
 * show it: the value read with the values known, the value after. A try
 * without a run knows no value of the run: a box that reads one says so and
 * is not refused for it. Pure but for lang().
 *
 * @param array $node   the box
 * @param array $graph  ws_flow_graph_normalize()
 * @param array $values the values known, the variables under WS_FLOW_VARIABLES_KEY
 * @param bool  $known  the values are a run's, or a trial's
 * @return array outcome ('' when it would fail), refusal, said, data (value), empty (values the run would give)
 */
function ws_flow_set_variable_try($node, $graph, $values, $known = true)
{
    $config = ws_flow_set_variable_normalize((array) ($node['config'] ?? array()));
    $problems = ws_flow_set_variable_problems($config, ws_flow_box_kind_name($node), (array) ($graph['variables'] ?? array()));

    if (!empty($problems)) {
        return array('outcome' => '', 'refusal' => (string) $problems[0], 'said' => '', 'data' => array(), 'empty' => array());
    }

    $kind = ws_flow_variable_kind_in($graph, $config['name']);
    $now = (string) ($values[WS_FLOW_VARIABLES_KEY][$config['name']] ?? (($kind === 'number') ? '0' : ''));
    $filled = ws_flow_set_variable_filled($config['value'], $values);
    $outcome = ws_flow_set_variable_outcome($config, $kind, $now, $filled);
    $missing = $known ? array() : ws_step_fill_missing($config['value'], $values);

    // A value box is known but empty while what it reads is not.
    if (!$known && (!empty($missing) || (!$outcome['ok'] && (preg_match(WS_STEP_VALUE_PATTERN, $config['value']) === 1)))) {
        return array(
            'outcome' => 'done',
            'refusal' => '',
            'said'    => lang(array('string' => 'Changes {var:1} by a value of the run: choose a run to see it.', 'vars' => $config['name'])),
            'data'    => array(),
            'empty'   => $missing,
        );
    }

    if (!$outcome['ok']) {
        return array('outcome' => '', 'refusal' => $outcome['error'], 'said' => '', 'data' => array(), 'empty' => array());
    }

    return array(
        'outcome' => 'done',
        'refusal' => '',
        'said'    => lang(array('string' => 'Would change nothing in a try: {var:1}', 'vars' => $outcome['text'])),
        'data'    => array('value' => $outcome['value']),
        'empty'   => array(),
    );
}

/**
 * Carries out a Set a variable box of a run: never twice (the began mark),
 * the value read with the run's values, then the variable set, or added to
 * in one UPDATE. A variable the flow no longer has, or a value its kind
 * does not take, fails the box.
 *
 * @param array $run   ws_flow_runs row
 * @param array $step  ws_flow_run_steps row, running
 * @param array $node  the box
 * @param array $owner the flow's owner, on the staff
 */
function ws_flow_set_variable_run($run, $step, $node, $owner)
{
    db("UPDATE ws_flow_run_steps SET effect = '" . e(WS_STEP_BEGAN . 'set_variable') . "'
        WHERE id = '" . (int) $step['id'] . "' AND status = 'running'");

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        return;
    }

    $graph = ws_flow_run_graph($run);
    $routed = ws_flow_outcome_routed($graph, $node['id'], 'failed');
    $fail = function ($text) use ($step, $routed) {
        $end = ws_step_settlement(false, $routed);
        ws_flow_step_settle($step, 'running', $end['status'], $end['outcome'], $text);
    };

    $config = ws_flow_set_variable_normalize((array) ($node['config'] ?? array()));
    $problems = ws_flow_set_variable_problems($config, ws_flow_box_kind_name($node), (array) ($graph['variables'] ?? array()));

    if (!empty($problems)) {
        $fail((string) $problems[0]);
        return;
    }

    $flow_id = (int) $run['flow_id'];
    $row = ws_flow_variable_row($flow_id, $config['name']);

    if (!$row) {
        $fail(lang(array('string' => 'The flow has no variable {var:1} now.', 'vars' => $config['name'])));
        return;
    }

    $values = ws_step_run_values($run, $graph, $owner, ws_flow_run_context($run), $step);
    $filled = ws_flow_set_variable_filled($config['value'], $values);
    $outcome = ws_flow_set_variable_outcome($config, (string) $row['kind'], ws_flow_variable_present($row)['value'], $filled);

    if (!$outcome['ok']) {
        $fail($outcome['error']);
        return;
    }

    $data = array();

    if ($config['op'] === 'set') {
        // The mark follows the words into the variable. The step keeps that
        // the value it wrote over was marked: a box before may have read it.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/content_rules.php');
        $private = ((string) $row['kind'] === 'text') && ws_content_rules_brief_private(ws_flow_run_context($run), $graph, $config['value'], $values, (int) $run['id']);
        $data = ws_flow_variable_private($row) ? array('over_private' => array(1)) : array();
        $written = ws_flow_variable_set($flow_id, $config['name'], $outcome['value'], 0, (int) $run['id'], $private);
        $ok = !empty($written['ok']);
        $after = $ok ? ws_flow_variable_present($written['row'])['value'] : '';
        $text = $outcome['text'];
    } else {
        // Another run may have added meanwhile: the value after is read
        // back, never worked out from the one read before.
        $ok = ws_flow_variable_add($flow_id, $config['name'], $outcome['amount'], 0, (int) $run['id']);
        $after = $ok ? (string) ws_flow_variable_read($flow_id, $config['name']) : '';
        $text = ws_flow_set_variable_said($config, $outcome['amount'], $after);
    }

    if (!$ok) {
        $fail(lang(array('string' => 'The variable {var:1} could not be changed.', 'vars' => $config['name'])));
        return;
    }

    ws_flow_step_settle($step, 'running', 'done', 'done', $text, array('value' => $after) + $data);
}
