<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the condition box of a flow: one rule of a scheduled action's
 * conditions (a working day, days of the week, hours of the day, a count,
 * a record's field), a value of the run ({{node.*}}, {{trigger.*}}) or a
 * label on the task a value of the run names, checked with the flow owner's rights when the flow is
 * published and again each time the box runs (ws_scheduled_rule_input()),
 * and looked at by ws_scheduled_rules_hold() unchanged. The box leaves on
 * yes when the rule holds and on no when it does not, keeping the reason; a
 * no that no arrow leaves on ends that branch, its boxes skipped, as a
 * scheduled action whose condition does not hold skips its run.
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
 * The rules a condition box may hold: the conditions of a scheduled action.
 * The ones that start it (a time, an event, a join) are the anchor's.
 *
 * @return string[]
 */
function ws_flow_condition_types()
{
    return array('workday', 'weekdays', 'hours', 'metric', 'record', 'value', 'task_label');
}

/**
 * The comparisons a value rule takes: a number's and a text's (the canvas
 * offers each type its own).
 *
 * @return string[]
 */
function ws_flow_condition_value_operators()
{
    return array('eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'contains', 'empty', 'not_empty');
}

/**
 * The outcomes an arrow may leave a condition box on; the first is the one
 * an arrow sent without one takes.
 *
 * @return string[]
 */
function ws_flow_condition_outcomes()
{
    return array('yes', 'no');
}

/**
 * The settings of a condition box: its one rule, as the scheduled form sends
 * it. Pure: whether the owner may read the count or the record is asked by
 * ws_flow_condition_check().
 *
 * rule: type (ws_flow_condition_types(), '' for none chosen) and
 *   weekdays: days (1 Monday - 7 Sunday)
 *   hours:    from, to (HH:MM)
 *   metric:   metric, param (a channel or a threshold), op, value (the number
 *             as written; money is turned into minor units by the check)
 *   record:   record, id, field, op, value
 *   value:    ref (one {{node.<id>.<field>}} or {{trigger.<field>}}), op,
 *             value
 *   task_label: task (one such reference naming a task id), label (a
 *             label id)
 *
 * @param mixed $config
 * @return array rule
 */
function ws_flow_condition_normalize($config)
{
    $rule = (is_array($config) && is_array($config['rule'] ?? null)) ? $config['rule'] : array();
    $type = ws_flow_token($rule['type'] ?? '', 16);
    // An id, a day or a label: a figure past an integer (1e999, 1e30) is
    // none, never cast to a wrong or a version-dependent one.
    $number = function ($value) {
        if (is_bool($value) || !is_numeric($value)) {
            return 0;
        }

        $float = (float) $value;

        return (is_finite($float) && ($float < PHP_INT_MAX)) ? max(0, (int) $value) : 0;
    };

    switch ($type) {
        case 'workday':
            return array('rule' => array('type' => 'workday'));

        case 'weekdays':
            $days = array();

            foreach ((is_array($rule['days'] ?? null) ? $rule['days'] : array()) as $day) {
                if (($number($day) >= 1) && ($number($day) <= 7)) {
                    $days[$number($day)] = $number($day);
                }
            }

            sort($days);

            return array('rule' => array('type' => 'weekdays', 'days' => array_values($days)));

        case 'hours':
            return array('rule' => array('type' => 'hours', 'from' => ws_flow_token($rule['from'] ?? '', 5), 'to' => ws_flow_token($rule['to'] ?? '', 5)));

        case 'metric':
            return array('rule' => array(
                'type'   => 'metric',
                'metric' => ws_flow_token($rule['metric'] ?? '', 40),
                'param'  => $number($rule['param'] ?? 0),
                'op'     => ws_flow_token($rule['op'] ?? 'gt', 16),
                'value'  => ws_flow_token($rule['value'] ?? '', 32),
            ));

        case 'record':
            return array('rule' => array(
                'type'   => 'record',
                'record' => ws_flow_token($rule['record'] ?? '', 32),
                'id'     => $number($rule['id'] ?? 0),
                'field'  => ws_flow_token($rule['field'] ?? '', 64),
                'op'     => ws_flow_token($rule['op'] ?? 'eq', 16),
                'value'  => ws_flow_line($rule['value'] ?? '', 500),
            ));

        case 'value':
            $op = ws_flow_token($rule['op'] ?? 'eq', 16);

            return array('rule' => array(
                'type'  => 'value',
                'ref'   => ws_flow_condition_ref($rule['ref'] ?? ''),
                'op'    => in_array($op, ws_flow_condition_value_operators(), true) ? $op : 'eq',
                'value' => ws_flow_line($rule['value'] ?? '', 500),
            ));

        case 'task_label':
            return array('rule' => array('type' => 'task_label', 'task' => ws_flow_condition_ref($rule['task'] ?? ''), 'label' => $number($rule['label'] ?? 0)));
    }

    return array('rule' => array('type' => ''));
}

/**
 * One value of the run as a rule keeps it: a whole {{node.<id>.<field>}},
 * {{trigger.<field>}} or {{var.<name>}} (a variable of the flow), else ''.
 * Pure.
 *
 * @param mixed $ref
 * @return string
 */
function ws_flow_condition_ref($ref)
{
    $ref = is_string($ref) ? trim($ref) : '';

    return (preg_match('/^\{\{(?:(?:node\.[a-z][a-z0-9_]{0,31}|trigger)\.[a-z_][a-z0-9_]{0,31}|var\.[a-z][a-z0-9_]{0,31})\}\}$/', $ref) === 1) ? $ref : '';
}

/**
 * What a condition box still lacks, in sentences. Pure.
 *
 * @param array  $config ws_flow_condition_normalize()
 * @param string $name   the box's name in the sentences
 * @return string[]
 */
function ws_flow_condition_problems($config, $name)
{
    $rule = $config['rule'];

    switch ($rule['type']) {
        case '':
            return array(lang(array('string' => 'The box {var:1} needs the condition it checks.', 'vars' => $name)));

        case 'weekdays':
            return empty($rule['days']) ? array(lang(array('string' => 'The box {var:1} needs at least one day of the week.', 'vars' => $name))) : array();

        case 'hours':
            return (($rule['from'] === '') || ($rule['to'] === '')) ? array(lang(array('string' => 'The box {var:1} needs the hours it holds in.', 'vars' => $name))) : array();

        case 'metric':
            return ($rule['metric'] === '')
                ? array(lang(array('string' => 'The box {var:1} needs the count it looks at.', 'vars' => $name)))
                : ws_flow_condition_money_problems($rule, $name);

        case 'record':
            return (($rule['record'] === '') || ((int) $rule['id'] <= 0) || ($rule['field'] === ''))
                ? array(lang(array('string' => 'The box {var:1} needs the record and the field it looks at.', 'vars' => $name)))
                : ws_flow_condition_money_problems($rule, $name);

        case 'value':
            if ($rule['ref'] === '') {
                return array(lang(array('string' => 'The box {var:1} needs the value it looks at.', 'vars' => $name)));
            }

            return ws_flow_condition_number_missing($rule)
                ? array(lang(array('string' => 'The box {var:1} compares sizes: {var:2} is not a number.', 'vars' => array($name, $rule['value']))))
                : array();

        case 'task_label':
            $problems = array();

            if ($rule['task'] === '') {
                $problems[] = lang(array('string' => 'The box {var:1} needs the task it looks at.', 'vars' => $name));
            }

            if ((int) $rule['label'] <= 0) {
                $problems[] = lang(array('string' => 'The box {var:1} needs the label it looks for.', 'vars' => $name));
            }

            return $problems;
    }

    return array();
}

/**
 * Whether a condition compares money: a count kept in money, or a record's
 * amount.
 *
 * @param array $rule ws_flow_condition_normalize()'s rule
 * @return bool
 */
function ws_flow_condition_money($rule)
{
    if (($rule['type'] ?? '') === 'metric') {
        $metrics = function_exists('ws_scheduled_metrics') ? ws_scheduled_metrics() : array();

        return ($metrics[$rule['metric'] ?? '']['kind'] ?? '') === 'money';
    }

    $types = (($rule['type'] ?? '') === 'record') && function_exists('ws_scheduled_record_types') ? ws_scheduled_record_types() : array();

    return ($types[$rule['record'] ?? '']['fields'][$rule['field'] ?? ''][0] ?? '') === 'money';
}

/**
 * What a money condition cannot be compared with: an amount with a third
 * decimal in a currency counted in thousandths, which the canvas keeps as it
 * was typed. Any other amount of a record is in minor units, with no decimals.
 *
 * @param array  $rule
 * @param string $name the box's name
 * @return string[]
 */
function ws_flow_condition_money_problems($rule, $name)
{
    if (!pg_currency_thousandths(pg_shop_currency_code()) || !ws_flow_condition_money($rule)) {
        return array();
    }

    $refusal = pg_money_thousandth_refusal($name, $rule['value'] ?? '', pg_shop_currency_code());

    return ($refusal === '') ? array() : array($refusal);
}

/**
 * Checks a condition box's rule with somebody's rights, as a scheduled
 * action's condition is checked: the owner as they publish, and again as
 * the box runs.
 *
 * @param array $viewer
 * @param array $config ws_flow_condition_normalize()
 * @return array ok, error, rule
 */
function ws_flow_condition_check($viewer, $config)
{
    $rule = (array) ($config['rule'] ?? array());

    if (!in_array((string) ($rule['type'] ?? ''), ws_flow_condition_types(), true)) {
        return array('ok' => false, 'error' => lang('Choose the condition the box checks.'), 'rule' => null);
    }

    // A value of the run reads no record: the reference check
    // (ws_flow_reference_problems()) answers for the box it names, the
    // trigger's values for the owner's rights (ws_step_trigger_values_for()).
    if ($rule['type'] === 'value') {
        $config = ws_flow_condition_normalize(array('rule' => $rule));

        if ($config['rule']['ref'] === '') {
            return array('ok' => false, 'error' => lang('Choose the value the box looks at.'), 'rule' => null);
        }

        // A flow published before typed numbers were checked fails the box
        // rather than leaving on no without a word.
        return ws_flow_condition_number_missing($config['rule'])
            ? array('ok' => false, 'error' => lang(array('string' => 'The condition compares sizes: {var:1} is not a number.', 'vars' => $config['rule']['value'])), 'rule' => null)
            : array('ok' => true, 'error' => '', 'rule' => $config['rule']);
    }

    if ($rule['type'] === 'task_label') {
        return ws_flow_condition_label_check($viewer, ws_flow_condition_normalize(array('rule' => $rule))['rule']);
    }

    // The canvas keeps a count's number as typed and it is read here. It goes
    // on as a float: the scheduled check reads a text the site's way again,
    // and the 1.234 read from a Turkish 1,234 would become 1234 there.
    if ($rule['type'] === 'metric') {
        $number = ws_flow_condition_count_number($rule['value'] ?? '');
        $rule['value'] = is_numeric($number) ? (float) $number : $number;

        // A flow published before a third decimal was refused runs on with
        // the amount it compared with; publishing names it
        // (ws_flow_condition_money_problems()).
        if (is_float($rule['value']) && pg_currency_thousandths(pg_shop_currency_code()) && ws_flow_condition_money($rule)) {
            $rule['value'] = round($rule['value'] * 100) / 100;
        }
    }

    return ws_scheduled_rule_input($viewer, $rule);
}

/**
 * A count's number as typed, read the way the site writes it
 * (ws_flow_typed_number(): in Turkish 1.500 is fifteen hundred, 2,5 two and
 * a half) and given as a machine number; a text that is no number is
 * returned as it is, for the check to refuse. Pure but for the site's
 * language.
 *
 * @param mixed $value
 * @return string
 */
function ws_flow_condition_count_number($value)
{
    $text = is_scalar($value) ? trim((string) $value) : '';
    $number = ws_flow_typed_number($text);
    $machine = ($number === null) ? '' : ws_flow_derived_number($number);

    return ($machine === '') ? $text : $machine;
}

/**
 * Checks a task label rule with somebody's rights: the task is one value of
 * the run (the reference check answers for its box), the label must exist,
 * be active and be the team's or one of a channel they read.
 *
 * @param array $viewer
 * @param array $rule ws_flow_condition_normalize() task_label rule
 * @return array ok, error, rule
 */
function ws_flow_condition_label_check($viewer, $rule)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'rule' => null);
    };

    if ($rule['task'] === '') {
        return $fail(lang('Choose the task the box looks at.'));
    }

    if ((int) $rule['label'] <= 0) {
        return $fail(lang('Choose the label the box looks for.'));
    }

    $label = function_exists('ws_label') ? ws_label((int) $rule['label']) : null;

    // A channel's label the person cannot read counts as missing.
    if (!$label || (((int) $label['channel_id'] > 0) && !ws_label_can_read($viewer, (int) $label['channel_id']))) {
        return $fail(lang('The label the box looks for no longer exists.'));
    }

    if ((int) $label['archived_at'] > 0) {
        return $fail(lang(array('string' => 'The label “{var:1}” the box looks for is archived.', 'vars' => (string) $label['name'])));
    }

    return array('ok' => true, 'error' => '', 'rule' => $rule + array('name' => (string) $label['name']));
}

/**
 * Whether a task carries a label. Pure.
 *
 * @param int[] $task_label_ids ws_task_label_ids()
 * @param int   $label_id
 * @return bool
 */
function ws_flow_condition_label_holds($task_label_ids, $label_id)
{
    return ((int) $label_id > 0) && in_array((int) $label_id, array_map('intval', (array) $task_label_ids), true);
}

/**
 * The task id a task label rule reads from the run's values: a whole
 * number above 0, else 0 (a box skipped, a value that is no task). Pure.
 *
 * @param string $ref    {{node.<id>.<field>}} or {{trigger.<field>}}
 * @param array  $values ws_step_node_values(), the trigger's under WS_STEP_TRIGGER
 * @return int
 */
function ws_flow_condition_task_id($ref, $values)
{
    if (preg_match(WS_STEP_VALUE_PATTERN, (string) $ref, $match) !== 1) {
        return 0;
    }

    $value = trim((string) ($values[ws_step_value_box($match)][$match[2]] ?? ''));

    return (preg_match('/^\d{1,10}$/', $value) === 1) ? (int) $value : 0;
}

/**
 * Whether the task a value of the run names carries the rule's label, with
 * the owner's rights: a task they may not see carries none for the box.
 *
 * @param array $owner
 * @param array $rule   ws_flow_condition_label_check() rule
 * @param array $values the run's values (ws_step_run_values())
 * @return array holds, text
 */
function ws_flow_condition_label_looked($owner, $rule, $values)
{
    $task_id = ws_flow_condition_task_id($rule['task'], $values);
    $task = ($task_id > 0) ? ws_task($task_id) : null;
    $ids = ($task && ws_can_see_task($owner, $task)) ? ws_task_label_ids($task_id) : array();
    $holds = ws_flow_condition_label_holds($ids, $rule['label']);

    return array('holds' => $holds, 'text' => ws_flow_condition_label_text($holds, ($task_id > 0) ? ws_task_number($task_id) : '', (string) $rule['name']));
}

/**
 * The sentence a task label rule's box keeps. Pure.
 *
 * @param bool   $holds
 * @param string $task  the task's number as shown (T-12), '' for none named
 * @param string $label the label's name
 * @return string
 */
function ws_flow_condition_label_text($holds, $task, $label)
{
    if ($task === '') {
        return lang('The condition did not hold: the run named no task.');
    }

    return $holds
        ? lang(array('string' => 'The condition held: task {var:1} carries the label “{var:2}”.', 'vars' => array($task, $label)))
        : lang(array('string' => 'The condition did not hold: task {var:1} does not carry the label “{var:2}”.', 'vars' => array($task, $label)));
}

/**
 * Whether a value rule's operator compares sizes (more, less), which hold
 * only between two numbers. Pure.
 *
 * @param string $op
 * @return bool
 */
function ws_flow_condition_sized($op)
{
    return in_array((string) $op, array('gt', 'gte', 'lt', 'lte'), true);
}

/**
 * Whether a value rule compares sizes with a typed value that is no number
 * as the site writes it (ws_flow_typed_number()).
 *
 * @param array $rule ws_flow_condition_normalize() value rule
 * @return bool
 */
function ws_flow_condition_number_missing($rule)
{
    // A task field's value is checked as its column's (ws_flow_condition_field_fault()).
    return ws_flow_condition_sized($rule['op'] ?? '') && (ws_flow_task_field_ref($rule['ref'] ?? '') === 0) && (ws_flow_typed_number($rule['value'] ?? '') === null);
}

/**
 * How a condition box settles: done, leaving on yes or on no. Pure.
 *
 * @param bool $holds
 * @return array status, outcome
 */
function ws_flow_condition_settlement($holds)
{
    return array('status' => 'done', 'outcome' => $holds ? 'yes' : 'no');
}

/**
 * A condition box's settings as somebody who may not change the flow reads
 * them: the record a rule looks at may be one they may not open, and the
 * value it is compared with a customer's data or a figure of the business.
 * They read the kind of rule, the count or the kind of record and field, and
 * the comparison. A task label rule is read whole: the label is one the
 * team sees on its tasks, the task a value of the run. Pure.
 *
 * @param array $config ws_flow_condition_normalize()
 * @return array
 */
function ws_flow_condition_masked($config)
{
    $rule = (array) ($config['rule'] ?? array());

    if (($rule['type'] ?? '') === 'record') {
        $rule['id'] = 0;
        $rule['value'] = '';
    }

    if ((($rule['type'] ?? '') === 'metric') || (($rule['type'] ?? '') === 'value')) {
        $rule['value'] = '';
    }

    return array('rule' => $rule);
}

/**
 * Looks at the rule of a condition box this request claimed, with the
 * owner's rights now. A rule the owner may no longer check (a count or a
 * record kind they lost the right to) fails the box, as a step box's
 * refusal does; one that does not hold leaves on no with its reason.
 *
 * @param array $run   ws_flow_runs row
 * @param array $step  ws_flow_run_steps row, running
 * @param array $node  the box
 * @param array $owner the flow's owner, on the staff
 */
function ws_flow_condition_run($run, $step, $node, $owner)
{
    $check = ws_flow_condition_check($owner, $node['config']);

    if (!$check['ok']) {
        ws_flow_step_settle($step, 'running', 'failed', '', $check['error']);
        return;
    }

    if ($check['rule']['type'] === 'value') {
        // Inside a loop, the boxes of its own item and the current item.
        $graph = ws_flow_run_graph($run);

        // A task field whose type or options changed since the flow was
        // published fails the box with the reason, not a silent no.
        $fault = ws_flow_condition_task_field_fault($node['config'], $graph);

        if ($fault !== '') {
            ws_flow_step_settle($step, 'running', 'failed', '', $fault);
            return;
        }

        $values = ws_step_run_values($run, $graph, $owner, ws_flow_run_context($run), $step);
        $held = ws_flow_condition_value_holds($check['rule'], $values, $graph);
        $end = ws_flow_condition_settlement($held['holds']);

        ws_flow_step_settle($step, 'running', $end['status'], $end['outcome'], $held['text']);
        return;
    }

    if ($check['rule']['type'] === 'task_label') {
        $held = ws_flow_condition_label_looked($owner, $check['rule'], ws_step_run_values($run, ws_flow_run_graph($run), $owner, ws_flow_run_context($run), $step));
        $end = ws_flow_condition_settlement($held['holds']);

        ws_flow_step_settle($step, 'running', $end['status'], $end['outcome'], $held['text']);
        return;
    }

    // A count "since the last run" is read in the run's window, as a text's
    // {{count:…}} is.
    $held = ws_scheduled_rules_hold($owner, array($check['rule']), ws_step_action_row($run, ws_flow_run_context($run), null));
    $end = ws_flow_condition_settlement(!empty($held['ok']));
    $text = !empty($held['ok'])
        ? lang(array('string' => 'The condition held: {var:1}.', 'vars' => ws_scheduled_rule_text($owner, $check['rule'])))
        : (string) $held['reason'];

    ws_flow_step_settle($step, 'running', $end['status'], $end['outcome'], $text);
}

/**
 * Whether a value rule holds against the run's values, and the sentence the
 * box keeps: the rule, the value named as the value picker names it, and
 * the value it read. A value the run lacks (a box skipped, a field it did
 * not give) is ''. A comparison of size holds only between two numbers, so
 * an empty value is never "less than 5". Pure.
 *
 * A task field is compared as a workflow table column of its type
 * (ws_flow_condition_field_holds()); a field deleted since reads as empty.
 *
 * @param array            $rule   ws_flow_condition_normalize() value rule
 * @param array            $values ws_step_node_values(), the trigger's under WS_STEP_TRIGGER
 * @param array            $graph  the graph the run follows, which names the value
 * @param array|null|false $field  the task field the rule names; false: read it by the graph
 * @return array holds, text
 */
function ws_flow_condition_value_holds($rule, $values, $graph = array(), $field = false)
{
    $current = function_exists('ws_flow_variable_ref_value') ? ws_flow_variable_ref_value((string) $rule['ref'], $values) : null;
    $current = ($current === null) ? '' : $current;

    if (preg_match(WS_STEP_VALUE_PATTERN, (string) $rule['ref'], $match) === 1) {
        $current = (string) ($values[ws_step_value_box($match)][$match[2]] ?? '');
    }

    $op = (string) $rule['op'];
    $value = (string) $rule['value'];
    $shown = in_array($op, array('empty', 'not_empty'), true) ? '' : $value;
    $field = ($field === false) ? ws_flow_condition_task_field((string) $rule['ref'], $graph) : $field;

    if (is_array($field)) {
        $holds = ws_flow_condition_field_holds($field, $current, $op, $value);
        $current = ws_flow_condition_field_text($field, $current);
        $shown = ($shown === '') ? '' : ws_flow_condition_field_text($field, $value);
    } elseif (ws_flow_task_field_ref((string) $rule['ref']) > 0) {
        // A field deleted since: an empty value, compared as a text.
        $holds = ws_scheduled_compare('', $op, $value, 'text');
    } elseif (ws_flow_condition_sized($op)) {
        // The run's value is mostly a machine number (1500); the typed one
        // is read as the site writes it (1.000,50).
        $a = is_numeric(trim($current)) ? (float) trim($current) : ws_flow_typed_number($current);
        // A figure past what a float holds (1e999) is no number.
        $a = (($a === null) || is_finite($a)) ? $a : null;
        $b = ws_flow_typed_number($value);
        // A share (12%) has a size only beside another share: beside a bare
        // number it could mean 12 or 0.12.
        $a = (ws_flow_condition_percent($current) === ws_flow_condition_percent($value)) ? $a : null;
        $holds = ($a !== null) && ($b !== null) && ws_scheduled_compare(ws_flow_derived_number($a), $op, ws_flow_derived_number($b), 'text');
        $shown = ($b === null) ? $value : ws_flow_typed_number_shown($b);
    } else {
        $holds = ws_scheduled_compare($current, $op, $value, 'text');
        $same = ws_flow_condition_same_number($current, $value);

        // "Is" between two numbers compares them: the run gives 1500 or
        // 1500.00, the canvas keeps the number as typed (1.500 in Turkish).
        if ($same !== null) {
            $holds = ($op === 'eq') ? ($holds || $same) : (($op === 'neq') ? ($holds && !$same) : $holds);
        }

        // One of a few values (where a record came from) is said by its label.
        $labels = ws_flow_condition_value_labels((string) $rule['ref'], $graph);
        $current = (string) ($labels[$current] ?? $current);
        $shown = in_array($op, array('eq', 'neq'), true) ? (string) ($labels[$shown] ?? $shown) : $shown;
    }

    $said = trim(ws_flow_condition_value_name((string) $rule['ref'], $graph) . ' ' . (ws_scheduled_operators()[$op] ?? $op) . ' ' . $shown);
    $text = $holds
        ? lang(array('string' => 'The condition held: {var:1} (it was "{var:2}").', 'vars' => array($said, $current)))
        : lang(array('string' => 'The condition did not hold: {var:1} (it was "{var:2}").', 'vars' => array($said, $current)));

    return array('holds' => $holds, 'text' => $text);
}

/**
 * The labels of a value that is one of a few: one of the start (values of
 * ws_flow_event_outputs()) or a field of a record a box read (values of
 * ws_flow_record_get_outputs()); none for any other value. Pure.
 *
 * @param string $ref   {{trigger.<field>}} or any other reference
 * @param array  $graph
 * @return array value => label
 */
function ws_flow_condition_value_labels($ref, $graph)
{
    if (function_exists('ws_flow_record_get_outputs') && (preg_match('/^\{\{node\.([A-Za-z0-9_-]+)\.([a-z_][a-z0-9_]*)\}\}$/', trim((string) $ref), $match) === 1)) {
        foreach ((array) ($graph['nodes'] ?? array()) as $node) {
            if (((string) ($node['id'] ?? '') === $match[1]) && ((string) ($node['kind'] ?? '') === 'record_get')) {
                return (array) (array_column(ws_flow_record_get_outputs((string) ($node['config']['record'] ?? '')), 'values', 'key')[$match[2]] ?? array());
            }
        }

        return array();
    }

    if (!function_exists('ws_flow_event_outputs') || (preg_match('/^\{\{trigger\.([a-z_][a-z0-9_]{0,31})\}\}$/', trim((string) $ref), $match) !== 1)) {
        return array();
    }

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        if ((string) ($node['kind'] ?? '') !== 'event') {
            continue;
        }

        foreach ((array) (ws_flow_event_outputs()[(string) ($node['config']['event'] ?? '')] ?? array()) as $output) {
            if ($output['key'] === $match[1]) {
                return (array) ($output['values'] ?? array());
            }
        }
    }

    return array();
}

/**
 * Whether a run's value and a typed value are the same number: the run's a
 * machine number (1500, 1500.00), the typed one read the way the site
 * writes it (ws_flow_typed_number()); null when either is no number,
 * starts with a zero before a digit (a code such as 007) or carries a %
 * (a share), each compared as a text. Pure but for the site's language.
 *
 * @param string $current the run's value
 * @param string $value   the rule's value as typed
 * @return bool|null
 */
function ws_flow_condition_same_number($current, $value)
{
    $current = trim((string) $current);
    $value = trim((string) $value);
    $lead = '/^[+-]?0[0-9]/';

    // A share (12%) is neither 12 nor 0.12: it is compared as a text.
    if (preg_match($lead, $current) || preg_match($lead, $value) || ws_flow_condition_percent($current) || ws_flow_condition_percent($value)) {
        return null;
    }

    // Both sides are read as the sizes are (ws_flow_condition_value_holds()):
    // the run's value as a machine number when it is one (1e3 too), else the
    // site's way, so 1e3 is 1000 whichever side holds it.
    $run = is_numeric($current) ? (float) $current : ws_flow_typed_number($current);
    $typed = ws_flow_typed_number($value);

    if (($run === null) || ($typed === null) || !is_finite($run)) {
        return null;
    }

    return ws_flow_derived_number($run) === ws_flow_derived_number($typed);
}

/**
 * Whether a value a condition compares is written as a share (12%, %12).
 * Pure.
 *
 * @param string $text
 * @return bool
 */
function ws_flow_condition_percent($text)
{
    return strpos((string) $text, '%') !== false;
}

/**
 * A value a condition reads, named as the value picker's chip names it:
 * "Box name › Value" (a box by its label, a task or approval box by its
 * title, else by its kind; what started the run by its start box). A box
 * the graph no longer has, or a field it does not give, keeps the reference
 * as written. Pure but for a row start box's columns.
 *
 * @param string $ref   {{node.<id>.<field>}} or {{trigger.<field>}}
 * @param array  $graph the graph the run follows
 * @return string
 */
function ws_flow_condition_value_name($ref, $graph)
{
    $fallback = trim(substr((string) $ref, 2, -2));

    // A variable of the flow, as the value picker's chip names it.
    if (preg_match('/^\{\{var\.([a-z][a-z0-9_]{0,31})\}\}$/', (string) $ref, $match) === 1) {
        return lang('Variables') . ' › ' . $match[1];
    }

    if (preg_match(WS_STEP_VALUE_PATTERN, (string) $ref, $match) !== 1) {
        return $fallback;
    }

    $kinds = ws_flow_kinds();
    $trigger = ((string) $match[1] === '');
    $box = null;

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        $kind = (string) ($node['kind'] ?? '');

        if ($trigger ? !empty($kinds[$kind]['trigger']) : ((string) ($node['id'] ?? '') === (string) $match[1])) {
            $box = $node;
            break;
        }
    }

    if ($box === null) {
        return $fallback;
    }

    $label = ws_flow_condition_field_label($box, (string) $match[2], $kinds);

    if ($label === '') {
        return $fallback;
    }

    $kind = (string) $box['kind'];
    $config = (array) ($box['config'] ?? array());
    $name = in_array($kind, array('task', 'task_open', 'approval'), true) ? (string) ($config['title'] ?? '') : '';
    $name = ($name !== '') ? $name : (string) ($box['label'] ?? '');
    $name = ($name !== '') ? $name : (string) ($kinds[$kind]['label'] ?? $kind);

    return $name . ' › ' . $label;
}

/**
 * What the value picker calls a field of a box: text, outcome and status of
 * a box that runs, else the label of the value it declares; '' for a field
 * it does not give. Pure but for a row start box's columns.
 *
 * @param array  $node  a box of the graph
 * @param string $field
 * @param array  $kinds ws_flow_kinds()
 * @return string
 */
function ws_flow_condition_field_label($node, $field, $kinds)
{
    $kind = (string) $node['kind'];
    $config = (array) ($node['config'] ?? array());
    $start = !empty($kinds[$kind]['trigger']);

    if (!$start && ($kind !== 'constants') && ($kind !== 'value')) {
        $own = array('text' => lang('What it did'), 'outcome' => lang('Outcome'), 'status' => lang('Status'));

        if (isset($own[$field])) {
            return $own[$field];
        }
    }

    if ($kind === 'value') {
        return ($field === 'value') ? lang('Value') : '';
    }

    if ($kind === 'constants') {
        $outputs = function_exists('ws_flow_constants_outputs') ? ws_flow_constants_outputs($config) : array();
    } elseif ($start) {
        $outputs = function_exists('ws_flow_trigger_outputs') ? ws_flow_trigger_outputs($kind, $config) : array();
    } elseif (($kind === 'for_each') && function_exists('ws_flow_loop_outputs')) {
        $outputs = ws_flow_loop_outputs($config);
    } else {
        $outputs = (!empty($kinds[$kind]['step']) && function_exists('ws_step_outputs')) ? ws_step_outputs($kind, $config) : ($kinds[$kind]['outputs'] ?? array());
    }

    foreach ($outputs as $output) {
        if ((string) ($output['key'] ?? '') === $field) {
            // A constants row is named by its key, as the picker names it.
            return (string) (($output['label'] ?? '') !== '' ? $output['label'] : $field);
        }
    }

    return '';
}

/**
 * The channel an event start narrowed to a task's event names, whose task
 * fields a condition may compare; 0 for none. Pure.
 *
 * @param array $graph
 * @return int
 */
function ws_flow_condition_task_channel($graph)
{
    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        if ((string) ($node['kind'] ?? '') === 'event') {
            $config = (array) ($node['config'] ?? array());

            return ws_flow_task_field_channel((string) ($config['event'] ?? ''), (int) ($config['channel_id'] ?? 0));
        }
    }

    return 0;
}

/**
 * The task field a value rule names, of the channel the flow's start names;
 * null when it names none or the field was deleted.
 *
 * @param string $ref
 * @param array  $graph
 * @return array|null
 */
function ws_flow_condition_task_field($ref, $graph)
{
    $field_id = ws_flow_task_field_ref($ref);
    $channel_id = ($field_id > 0) ? ws_flow_condition_task_channel($graph) : 0;

    return (($channel_id > 0) && function_exists('ws_task_field')) ? ws_task_field($channel_id, $field_id) : null;
}

/**
 * Whether a task field's value holds against a value rule's comparison, as
 * a condition on a workflow table column of the field's type
 * (ws_wtable_where_holds()): the value as ws_step_task_field_values() gives
 * it, the rule's value as the canvas keeps it (money in minor units, a
 * number as a machine figure, a status by its key, a checkbox 1 or 0).
 * Pure.
 *
 * @param array  $field   ws_task_fields() row
 * @param string $current
 * @param string $op
 * @param string $value
 * @return bool
 */
function ws_flow_condition_field_holds($field, $current, $op, $value)
{
    return ws_wtable_where_holds(ws_task_field_column($field), ($current === '') ? null : $current, $op, $value);
}

/**
 * What is wrong with a value rule on a task field, in a sentence; '' when
 * it fits: a comparison its type does not take, or a value that does not
 * fit it (ws_wtable_where_value_fault()). Pure but for lang().
 *
 * @param array $field ws_task_fields() row
 * @param array $rule  ws_flow_condition_normalize() value rule
 * @return string
 */
function ws_flow_condition_field_fault($field, $rule)
{
    $column = ws_task_field_column($field);
    $fault = ws_wtable_where_value_fault($column, (string) $rule['op'], (string) $rule['value']);

    return ($fault === '') ? '' : ws_wtable_where_fault_text($column + array('name' => (string) $field['name']), $fault, (string) $rule['value']);
}

/**
 * What is wrong with a condition box's rule on a task field, '' when it
 * fits or names none. A field deleted since is the reference check's
 * (ws_flow_reference_problems()).
 *
 * @param array $config the box's settings
 * @param array $graph  the flow's graph, whose start names the channel
 * @return string
 */
function ws_flow_condition_task_field_fault($config, $graph)
{
    $rule = ws_flow_condition_normalize($config)['rule'];
    $field = ($rule['type'] === 'value') ? ws_flow_condition_task_field($rule['ref'], $graph) : null;

    return is_array($field) ? ws_flow_condition_field_fault($field, $rule) : '';
}

/**
 * A task field's value as a condition's sentence shows it
 * (ws_task_field_value_text()): money with its currency, a status by its
 * label; a value it cannot read as it is. Pure but for lang().
 *
 * @param array  $field
 * @param string $value as ws_step_task_field_values() gives it
 * @return string
 */
function ws_flow_condition_field_text($field, $value)
{
    $type = (string) $field['type'];

    if (($value === '') || (in_array($type, array('number', 'money'), true) && !is_numeric($value))) {
        return $value;
    }

    $text = ws_task_field_value_text($field, ($type === 'checkbox') ? ($value === '1') : $value);

    return (($text === '') && ($type !== 'checkbox')) ? $value : $text;
}
