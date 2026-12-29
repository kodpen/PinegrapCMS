<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what flows typed for a workflow table column, carried to the
 * column's new type with its cells (ws_wtable_column_retype()): the
 * conditions of the boxes that read rows ("Read rows", "Read a row" by
 * conditions) and the cells of the boxes that write one ("Add a row",
 * "Change a row"). A money column reads 500 as 5.00, so a condition or a
 * value left as typed would mean another amount. Each is converted as a
 * cell is (ws_wtable_retype_cell()), in the flow's draft and in its
 * published versions; one that does not convert refuses the change. A value
 * worked out as the flow runs, and a box that reads the column's value,
 * cannot be converted: they are named, and the change goes on only by the
 * person's yes (run_values).
 *
 * The graph of a published version is rewritten in place rather than
 * published again: it means what it meant, the runs that are open on it go
 * on with it, and a version brought back into the draft is right as well.
 * No right on the flow is asked, since nothing it does changes; a flow the
 * person does not reach is only counted, or named by its owner when it
 * refuses, and what was typed is shown only to whoever may change the flow.
 *
 * The first part is pure; the second reads and writes the flows inside the
 * type change's transaction.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_choices.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_retype_widgets.php');

/**
 * Does the same figure mean something else in the new type? Another type,
 * a list of another kind and money at other decimals do that; a number with
 * fewer decimals and a date without its time do not. Pure.
 *
 * @param array $from column: type, options
 * @param array $to   column: type, options
 * @return bool
 */
function ws_wtable_retype_moves($from, $to)
{
    $type = (string) ($from['type'] ?? '');

    return ($type !== (string) ($to['type'] ?? ''))
        || (($type === 'list') && (ws_wtable_list_of($from) !== ws_wtable_list_of($to)))
        || (($type === 'money') && (ws_wtable_retype_unit($from) !== ws_wtable_retype_unit($to)))
        || (($type === 'status') && !empty(array_filter($to['moves'] ?? array(), 'is_string')));
}

/**
 * A converted value as a flow's settings hold it: a machine figure, 1 or 0
 * for a box, a text as it is. Pure.
 *
 * @param mixed $value
 * @return string
 */
function ws_wtable_retype_typed_text($value)
{
    if (is_bool($value)) {
        return $value ? '1' : '0';
    }

    // Never as 1.0E-5, and with the point whatever the server's locale.
    if (is_float($value)) {
        return rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');
    }

    return is_scalar($value) ? (string) $value : '';
}

/**
 * One condition on the column in the column's new type. One that is only
 * half written stays as it is, and a comparison without a value needs only
 * to exist in the new type. A text looked for inside a text and an item
 * looked for in a list are not the same question, so they never turn into
 * each other. Pure but for the site's decimal mark.
 *
 * @param array $from
 * @param array $to
 * @param array $condition ws_wtable_where_list() item
 * @return array op, value, error ('' when it converts), run (the value is known only as the flow runs),
 *               left (it names a status choice that goes and nothing takes its place)
 */
function ws_wtable_retype_condition($from, $to, $condition)
{
    $op = (string) ($condition['op'] ?? '');
    $value = trim((string) ($condition['value'] ?? ''));
    $give = function ($op, $value, $error = '', $run = false) {
        return array('op' => $op, 'value' => $value, 'error' => $error, 'run' => $run, 'left' => false);
    };

    if (ws_wtable_choice_change($from, $to)) {
        return ws_wtable_choice_condition($to['moves'] ?? array(), $op, $value) + $give($op, $value);
    }

    $same = $give($op, (string) ($condition['value'] ?? ''));

    if (($op === '') || (ws_wtable_where_takes_value($op) && ($value === ''))) {
        return $same;
    }

    $from_type = (string) $from['type'];
    $to_type = (string) $to['type'];

    if (!in_array($op, ws_wtable_where_type_operators($to_type), true)
        || (in_array($op, array('contains', 'not_contains', 'starts'), true) && ($from_type !== $to_type))) {
        return $give($op, $value, 'operator');
    }

    if (!ws_wtable_where_takes_value($op)) {
        return $same;
    }

    if (ws_step_row_value_in($value)) {
        return $give($op, $value, '', true);
    }

    // A condition may be finer than the decimals its column keeps.
    if (($from_type === 'number') && ($to_type === 'number')) {
        return $same;
    }

    $fault = ws_wtable_where_value_fault($from, $op, $value);

    if ($fault !== '') {
        return $give($op, $value, $fault);
    }

    // The text as written: the value a text is compared by is folded.
    $typed = ($from_type === 'text') ? $value : ws_wtable_where_value($from, $value);

    if ($from_type === 'checkbox') {
        // An unticked box becomes an empty cell.
        if (($typed === 0) && ($to_type !== 'checkbox')) {
            return $give(($op === 'eq') ? 'empty' : 'not_empty', '');
        }

        $typed = ($typed === 1);
    }

    // A day alone takes every time of it, which a text does not.
    if (($from_type === 'date') && ($to_type === 'text') && !empty($from['options']['time']) && (strlen((string) $typed) === 10)) {
        return $give($op, $value, 'no_conversion');
    }

    $list = ($from_type === 'list');

    if ($list && (ws_wtable_list_of($from) === 'text')) {
        $typed = $value;
    }

    $converted = ws_wtable_retype_cell($from, $to, $list ? array($typed) : $typed);

    if (!$converted['ok']) {
        return $give($op, $value, $converted['error']);
    }

    $kept = $list ? (((array) $converted['value'])[0] ?? null) : $converted['value'];

    return ($kept === null) ? $give($op, $value, 'no_conversion') : $give($op, ws_wtable_retype_typed_text($kept));
}

/**
 * The value a box writes into the column, in the column's new type. An
 * empty one empties the cell in either; "+3" of a box that changes a row
 * keeps adding, in a number or an amount alone. A text stays a text, so the
 * settings read as they did. Pure but for the site's decimal mark.
 *
 * @param array  $from
 * @param array  $to
 * @param mixed  $value as written in the cells
 * @param string $kind  row_add | row_set
 * @return array value, error, run, left
 */
function ws_wtable_retype_typed_cell($from, $to, $value, $kind)
{
    $give = function ($value, $error = '', $run = false) {
        return array('value' => $value, 'error' => $error, 'run' => $run, 'left' => false);
    };

    if (ws_wtable_choice_change($from, $to)) {
        $moves = $to['moves'] ?? array();
        $named = is_scalar($value) && array_key_exists((string) $value, $moves);

        return array('left' => $named && ($moves[(string) $value] === null)) + $give($named ? ($moves[(string) $value] ?? $value) : $value);
    }

    if (($value === null) || ($value === '')) {
        return $give($value);
    }

    if (ws_step_row_value_in($value)) {
        return $give($value, '', true);
    }

    $id = (string) (int) ($from['id'] ?? 0);
    $adds = ($kind === 'row_set') && !empty(ws_step_row_adds(array($id => $from), array($id => $value)));

    if ($adds && !in_array((string) $to['type'], array('number', 'money'), true)) {
        return $give($value, 'no_conversion');
    }

    $check = $adds ? ws_step_row_addend($from, $value) : ws_wtable_cell_check($from, $value);

    if (!$check['ok']) {
        return $give($value, $check['error']);
    }

    $converted = ws_wtable_retype_cell($from, $to, $check['value']);

    if (!$converted['ok']) {
        return $give($value, $converted['error']);
    }

    $kept = $converted['value'];

    if ($adds) {
        return $give('+' . ws_wtable_retype_typed_text($kept));
    }

    if ($kept === null) {
        return $give('');
    }

    return $give((is_string($value) && !is_array($kept)) ? ws_wtable_retype_typed_text($kept) : $kept);
}

/**
 * Does a box read the column's value: {{node.<box>.cell_<id>}} or
 * {{trigger.cell_<id>}}, or its sum, average, smallest or largest? A column
 * id is never given twice, so the field alone names the column. Pure.
 *
 * @param string $text
 * @param int    $column_id
 * @return bool
 */
function ws_wtable_retype_reads($text, $column_id)
{
    return preg_match('/\{\{(?:node\.[a-z][a-z0-9_]{0,31}|trigger)\.(?:cell|sum|avg|min|max)_' . (int) $column_id . '(?:\||\}\})/', (string) $text) === 1;
}

/**
 * Does a box read the column's value as the table writes it
 * ({{node.<box>.cell_<id>_text}} or {{trigger.cell_<id>_text}}), or a total
 * of it ({{node.<box>.sum_<id>_text}} …, of money alone), which the new
 * type no longer has? Between two types that have one it is still written
 * right. Pure.
 *
 * @param string $text
 * @param int    $column_id
 * @param array  $to        the column's new type
 * @return bool
 */
function ws_wtable_retype_written_lost($text, $column_id, $to)
{
    $lost = ws_flow_row_written_type($to['type'] ?? '') ? array() : array('cell');

    if (($to['type'] ?? '') !== 'money') {
        array_push($lost, 'sum', 'avg', 'min', 'max');
    }

    return !empty($lost)
        && (preg_match('/\{\{(?:node\.[a-z][a-z0-9_]{0,31}|trigger)\.(?:' . implode('|', $lost) . ')_' . (int) $column_id . '_text(?:\||\}\})/', (string) $text) === 1);
}

/**
 * A box's settings with what it typed for the column in the new type. Pure
 * but for the site's decimal mark.
 *
 * @param array $from     the column as it is: id, type, options
 * @param array $to       type, options
 * @param int   $table_id
 * @param array $node     kind, config
 * @return array config, changed, faults (value, error), run (value), left (value)
 */
function ws_wtable_retype_node($from, $to, $table_id, $node)
{
    $config = (array) ($node['config'] ?? array());
    $kind = (string) ($node['kind'] ?? '');
    $column_id = (int) $from['id'];
    $out = array('config' => $config, 'changed' => false, 'faults' => array(), 'run' => array(), 'left' => array());
    $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
    $key = '';

    if ((int) ($config['table_id'] ?? 0) === (int) $table_id) {
        if (($kind === 'rows_get') || (($kind === 'row_get') && (($config['by'] ?? '') === 'match'))) {
            $key = 'where';
        } elseif (in_array($kind, ws_step_row_kinds(), true)) {
            $key = 'cells';
        }
    }

    $text = ($key === '') ? '' : (string) ($config[$key] ?? '');

    if ($key === 'where') {
        $list = ws_wtable_where_list($text);
        $kept = json_decode($text, true);

        // A text that is no list of conditions keeps the box from running.
        foreach ((array) $list as $place => $condition) {
            if ((int) $condition['column'] !== $column_id) {
                continue;
            }

            $converted = ws_wtable_retype_condition($from, $to, $condition);
            $said = trim((ws_wtable_where_operators()[$condition['op']] ?? '') . ' ' . ws_wtable_choice_said($from, $condition['value']));

            if ($converted['error'] !== '') {
                $out['faults'][] = array('value' => $said, 'error' => $converted['error']);
            } elseif ($converted['run']) {
                $out['run'][] = $said;
            } elseif ($converted['left']) {
                $out['left'][] = $said;
            } elseif (($converted['op'] !== $condition['op']) || ($converted['value'] !== $condition['value'])) {
                $kept[$place]['op'] = $converted['op'];
                $kept[$place]['value'] = $converted['value'];
                $out['changed'] = true;
            }
        }

        if ($out['changed']) {
            $text = (string) json_encode($kept, $flags);
        }
    } elseif ($key === 'cells') {
        $cells = ws_step_row_cells($text);

        if (is_array($cells) && array_key_exists((string) $column_id, $cells)) {
            $value = $cells[(string) $column_id];
            $converted = ws_wtable_retype_typed_cell($from, $to, $value, $kind);

            if ($converted['error'] !== '') {
                $out['faults'][] = array('value' => $value, 'error' => $converted['error']);
            } elseif ($converted['run']) {
                $out['run'][] = $value;
            } elseif ($converted['left']) {
                $out['left'][] = ws_wtable_choice_said($from, $value);
            } elseif ($converted['value'] !== $value) {
                $cells[(string) $column_id] = $converted['value'];
                $text = (string) json_encode((object) $cells, $flags);
                $out['changed'] = true;
            }
        }
    }

    if ($out['changed']) {
        // A text past its limit would be cut as the settings are next read.
        if (ws_wtable_length($text) > (($key === 'where') ? WS_STEP_WHERE_TEXT_MAX : WS_STEP_ROW_CELLS_MAX)) {
            return array('config' => $config, 'changed' => false, 'run' => $out['run'], 'left' => $out['left'],
                'faults' => array_merge($out['faults'], array(array('value' => '', 'error' => 'too_long'))));
        }

        $out['config'][$key] = $text;
    }

    // The column's value read anywhere in the box: a condition box, a text,
    // a cell of another column.
    $text = (string) json_encode($config, $flags);

    if (empty($out['run']) && (ws_wtable_retype_reads($text, $column_id) || ws_wtable_retype_written_lost($text, $column_id, $to))) {
        $out['run'][] = '';
    }

    if (!ws_wtable_retype_moves($from, $to)) {
        $out['run'] = array();
    }

    return $out;
}

/**
 * A flow's graph with what its boxes typed for the column in the new type.
 * Pure but for the site's decimal mark.
 *
 * @param array  $from
 * @param array  $to
 * @param int    $table_id
 * @param string $json the graph as kept
 * @return array json (null when it stays as it is), faults and run (box, value, error)
 */
function ws_wtable_retype_graph($from, $to, $table_id, $json)
{
    $graph = json_decode((string) $json, true);
    $out = array('json' => null, 'faults' => array(), 'run' => array(), 'left' => array());

    if (!is_array($graph) || !is_array($graph['nodes'] ?? null)) {
        return $out;
    }

    $names = null;
    $changed = false;

    foreach ($graph['nodes'] as $place => $node) {
        if (!is_array($node)) {
            continue;
        }

        $converted = ws_wtable_retype_node($from, $to, $table_id, $node);

        if ($converted['changed']) {
            $graph['nodes'][$place]['config'] = $converted['config'];
            $changed = true;
        }

        if (empty($converted['faults']) && empty($converted['run']) && empty($converted['left'])) {
            continue;
        }

        $names = ($names === null) ? ws_flow_box_names(ws_flow_graph_normalize($graph)['nodes']) : $names;
        $box = (string) ($names[(string) ($node['id'] ?? '')] ?? ($node['label'] ?? ''));

        foreach ($converted['faults'] as $fault) {
            $out['faults'][] = array('box' => $box, 'value' => ws_wtable_retype_shown($fault['value']), 'error' => $fault['error']);
        }

        foreach (array('run', 'left') as $list) {
            foreach ($converted[$list] as $value) {
                $out[$list][] = array('box' => $box, 'value' => ws_wtable_retype_shown($value), 'error' => '');
            }
        }
    }

    if ($changed) {
        $text = json_encode($graph, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (!is_string($text) || (strlen($text) > WS_FLOW_GRAPH_BYTES)) {
            $out['faults'][] = array('box' => '', 'value' => '', 'error' => 'too_long');
        } else {
            $out['json'] = $text;
        }
    }

    return $out;
}

/**
 * One flow carried: its draft and the versions that count, those live or
 * followed by an open run, each entry once although the draft and the
 * version both hold it. An older version is converted as far as it goes and
 * refuses nothing: it runs no more, and brought back into the draft it is
 * checked again before it is published. Pure but for the site's decimal
 * mark.
 *
 * @param array   $from
 * @param array   $to
 * @param int     $table_id
 * @param string  $draft
 * @param array[] $versions id, graph, counts
 * @return array draft (json or null), versions (id => json), faults, run
 */
function ws_wtable_retype_flow($from, $to, $table_id, $draft, $versions)
{
    $out = array('draft' => null, 'versions' => array(), 'faults' => array(), 'run' => array(), 'left' => array());
    $parts = array(array('id' => 0, 'graph' => $draft, 'counts' => true));

    foreach (array_merge($parts, array_values((array) $versions)) as $part) {
        $converted = ws_wtable_retype_graph($from, $to, $table_id, $part['graph']);

        if ($converted['json'] !== null) {
            if ((int) $part['id'] === 0) {
                $out['draft'] = $converted['json'];
            } else {
                $out['versions'][(int) $part['id']] = $converted['json'];
            }
        }

        if (!empty($part['counts'])) {
            foreach (array('faults', 'run', 'left') as $list) {
                foreach ($converted[$list] as $entry) {
                    $out[$list][implode("\n", $entry)] = $entry;
                }
            }
        }
    }

    $out['faults'] = array_values($out['faults']);
    $out['run'] = array_values($out['run']);
    $out['left'] = array_values($out['left']);

    return $out;
}

/**
 * A flow, or an entry of one, as the person may read it: the flow's id and
 * name only when they reach it, the box and what was typed only when they
 * may change it. Of a flow they do not reach nothing is told; when it
 * refuses the change its owner is named, so that they know whom to ask.
 * Pure.
 *
 * @param array  $flow   id, name, owner (its owner's name), owner_left
 * @param string $access ws_flow_access()
 * @param array  $entry  box, value, error; none for the flow alone
 * @return array flow_id (0 when not reached), flow, box, value, error, owner, owner_left
 */
function ws_wtable_retype_flow_shown($flow, $access, $entry = array())
{
    $reached = ((string) $access !== '');
    $edits = ((string) $access === 'edit');
    $asked = !$reached && ((string) ($entry['error'] ?? '') !== '');

    return array(
        'flow_id' => $reached ? (int) $flow['id'] : 0,
        'flow'    => $reached ? (string) $flow['name'] : '',
        'box'     => $edits ? (string) ($entry['box'] ?? '') : '',
        'value'   => $edits ? (string) ($entry['value'] ?? '') : '',
        'error'   => $reached ? (string) ($entry['error'] ?? '') : '',
        'owner'   => $asked ? (string) ($flow['owner'] ?? '') : '',
        'owner_left' => $asked && !empty($flow['owner_left']),
    );
}

/**
 * Why the type change stops for the flows, '' when it goes on: what does
 * not convert always; a value of the run until the person says yes; and,
 * where the caller asks first (ask_flows, the panel), any flow it would
 * carry. Pure.
 *
 * @param array $plan  faults, run, flows
 * @param mixed $input run_values, ask_flows
 * @return string '' | flows_not_converted | run_values_left | flows_carried
 */
function ws_wtable_retype_flows_stop($plan, $input)
{
    if (!empty($plan['faults'])) {
        return 'flows_not_converted';
    }

    // A yes is true or 1, never the text "false".
    $yes = is_array($input) && in_array($input['run_values'] ?? null, array(true, 1, '1', 'true'), true);

    if (!empty($plan['run']) && !$yes && empty($input['ask_flows'])) {
        return 'run_values_left';
    }

    return (!empty($input['ask_flows']) && (!empty($plan['run']) || !empty($plan['flows']) || !empty($plan['left']))) ? 'flows_carried' : '';
}

/**
 * Why a condition or a value of a flow, or a Data widget's Filter, does not
 * convert. Pure but for lang().
 *
 * @param string $error
 * @return string
 */
function ws_wtable_retype_reason_text($error)
{
    switch ((string) $error) {
        case 'operator':
            return lang('The new type does not take this comparison.');

        case 'too_long':
            return lang('Its settings would be too long.');

        case 'not_minor_units':
            return lang('Money is written in minor units: 1250 for 12.50.');
    }

    return ws_wtable_screen_error_text((string) $error);
}

/**
 * An entry in words: the flow, its box and what was typed, as far as the
 * person may read them, then why it does not convert. Pure but for lang().
 *
 * @param array $entry ws_wtable_retype_flow_shown()
 * @return string
 */
function ws_wtable_retype_flow_text($entry)
{
    if ((int) $entry['flow_id'] <= 0) {
        return !empty($entry['owner_left'])
            ? lang(array('string' => 'A flow of {var:1}, who has left the team: a Manager has to look at it', 'vars' => (string) $entry['owner']))
            : lang(array('string' => 'A flow of {var:1}', 'vars' => (string) $entry['owner']));
    }

    $text = (string) $entry['flow'];

    if ((string) $entry['box'] !== '') {
        $text .= ' › ' . $entry['box'];
    }

    if ((string) $entry['value'] !== '') {
        $text .= ': «' . $entry['value'] . '»';
    }

    return ((string) $entry['error'] === '') ? $text : $text . ' · ' . ws_wtable_retype_reason_text($entry['error']);
}

/**
 * The entries that are only counted: flows the person does not reach that
 * do not refuse the change. Pure.
 *
 * @param array[] $entries
 * @return int
 */
function ws_wtable_retype_flows_closed($entries)
{
    return count(array_filter((array) $entries, function ($entry) {
        return ((int) $entry['flow_id'] <= 0) && ((string) $entry['owner'] === '');
    }));
}

/**
 * The entries in words, each line once, those only counted as one line at
 * the end. Pure but for lang().
 *
 * @param array[] $entries
 * @param int     $most
 * @return string[]
 */
function ws_wtable_retype_flow_lines($entries, $most = 100)
{
    $lines = array();

    foreach ((array) $entries as $entry) {
        if (((int) $entry['flow_id'] > 0) || ((string) $entry['owner'] !== '')) {
            $line = ws_wtable_retype_flow_text($entry);
            $lines[$line] = $line;
        }
    }

    $more = count($lines) - $most;
    $lines = array_slice(array_values($lines), 0, $most);

    if ($more > 0) {
        $lines[] = lang(array('string' => 'And {var:1} more.', 'vars' => $more));
    }

    $closed = ws_wtable_retype_flows_closed($entries);

    if ($closed > 0) {
        $lines[] = lang(array('string' => 'Flows you cannot open: {var:1}', 'vars' => $closed));
    }

    return $lines;
}

/**
 * What the screen adds to a type change: the flows, and the pages whose
 * Data widget filters by the column, are named first, and the second time,
 * sent from that list, the person has said yes. Pure.
 *
 * @param string $seen '1' from the list
 * @return array
 */
function ws_wtable_retype_flows_input($seen)
{
    return ((string) $seen === '1') ? array('run_values' => true) : array('ask_flows' => true);
}

/**
 * What the screen keeps of a type change that stopped, to draw it after the
 * page is loaded again: the entries, and the form's fields when the person
 * can go on by saying yes. Pure.
 *
 * @param array $result ws_wtable_column_retype()
 * @param array $post   the form as posted
 * @return array flows, faults, run, pages, page_faults, post (field name => value, none when it cannot go on)
 */
function ws_wtable_retype_flows_state($result, $post)
{
    $fields = array();

    if (in_array((string) $result['error'], array('flows_carried', 'filters_carried', 'run_values_left', 'choices_held'), true)) {
        foreach (array('wt_action', 'wt_table', 'wt_column', 'to', 'decimals', 'name') as $name) {
            if (isset($post[$name]) && is_scalar($post[$name])) {
                $fields[$name] = (string) $post[$name];
            }
        }

        foreach ((is_array($post['options'] ?? null) ? $post['options'] : array()) as $name => $value) {
            if (is_scalar($value)) {
                $fields['options[' . $name . ']'] = (string) $value;
            }
        }
    }

    return array('flows' => (array) ($result['flows'] ?? array()), 'faults' => (array) ($result['flow_faults'] ?? array()),
        'run' => (array) ($result['flow_run'] ?? array()), 'pages' => (array) ($result['pages'] ?? array()), 'page_faults' => (array) ($result['page_faults'] ?? array()),
        'left' => (array) ($result['flow_left'] ?? array()), 'page_left' => (array) ($result['page_left'] ?? array()),
        'choices' => (array) ($result['choices'] ?? array()), 'kept' => (array) ($result['choices_kept'] ?? array()), 'post' => $fields);
}

/**
 * A title over a list of lines; '' for no line.
 *
 * @param string   $title
 * @param string[] $lines
 * @return string HTML
 */
function ws_wtable_retype_list_html($title, $lines)
{
    if (empty($lines)) {
        return '';
    }

    $items = '';

    foreach ($lines as $line) {
        $items .= '<li class="text-break">' . h($line) . '</li>';
    }

    return '<p class="fw-semibold mb-2">' . h($title) . '</p><ul>' . $items . '</ul>';
}

/**
 * The flows and pages a change concerns, as lists: what is converted with
 * the cells, what follows the rows of a status choice taken away, and what
 * is left as it is for the person to look at.
 *
 * @param array $state  ws_wtable_retype_flows_state()
 * @param bool  $choice a status choice is taken away
 * @return string HTML
 */
function ws_wtable_retype_named_html($state, $choice)
{
    $flows = ws_wtable_retype_flow_lines($state['flows']);
    $pages = ws_wtable_retype_page_lines($state['pages']);

    return ws_wtable_retype_list_html($choice ? lang('These flows name what you take away: their conditions and values follow the rows.')
            : lang('These flows go with the column: their conditions and values are converted with its cells.'), $flows)
        . ws_wtable_retype_list_html($choice ? lang('The Data widget on these pages filters by what you take away: its Filter follows the rows.')
            : lang('The Data widget on these pages filters by the column: its Filter is converted with the cells, so the pages go on showing the same rows.'), $pages)
        . ws_wtable_retype_list_html($choice ? lang('These flows read the column as they run. A choice typed in one of their conditions is not changed: look at them after the save.')
            : lang('These flows use the column with a value known only as they run. It cannot be converted: look at them after the change.'), ws_wtable_retype_flow_lines($state['run']))
        . ws_wtable_retype_list_html(lang('These flows name a choice that goes and that no row holds. Nothing takes its place: look at them after the save.'), ws_wtable_retype_flow_lines($state['left']))
        . ws_wtable_retype_list_html(lang('The Filter of the Data widget on these pages names a choice that goes and that no row holds. Nothing takes its place, so the widget shows nothing until its Filter is changed.'), ws_wtable_retype_page_lines($state['page_left']));
}

/**
 * The flows and pages of a type change that stopped, under the column: what does not
 * convert, else what goes with the cells and what cannot, with the button
 * that goes on and what was asked for.
 *
 * @param array  $state    ws_wtable_retype_flows_state()
 * @param array  $column   the column as it is
 * @param string $self_url
 * @return string HTML, '' for none
 */
function ws_wtable_retype_flows_html($state, $column, $self_url)
{
    if (!empty($state['choices']) && !empty($state['post'])) {
        return '<div class="alert theme-warning small mt-3" role="alert"><p class="mb-3">' . h(ws_wtable_screen_error_text('choices_held')) . '</p>'
            . '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-ws-wt-ask-again="1">' . h(lang('Choose for the rows')) . '</button></div>';
    }

    if (!empty($state['faults']) || !empty($state['page_faults'])) {
        return '<div class="alert theme-danger small mt-3" role="alert">'
            . ws_wtable_retype_list_html(lang('What these flows typed for the column does not fit the new type. Change it there first:'), ws_wtable_retype_flow_lines($state['faults']))
            . ws_wtable_retype_list_html(lang('The Filter of the Data widget on these pages does not fit the new type. It has to be changed there first:'), ws_wtable_retype_page_lines($state['page_faults'], true)) . '</div>';
    }

    if (empty($state['post'])) {
        return '';
    }

    // The form above is drawn anew, so the choice is told here.
    $choice = (string) ($state['post']['to'] ?? '');
    $decimals = trim((string) ($state['post'][($choice !== '') ? 'decimals' : 'options[decimals]'] ?? ''));
    $asked = array_filter(array(
        ($choice !== '') ? lang('New type') . ': ' . (ws_wtable_screen_retype_choices($column)[$choice] ?? $choice) : '',
        ($decimals !== '') ? lang('Decimals') . ': ' . $decimals : '',
    ));
    $fields = '';

    foreach ($state['post'] as $name => $value) {
        $fields .= '<input type="hidden" name="' . h($name) . '" value="' . h($value) . '">';
    }

    return '<div class="alert theme-warning small mt-3" role="alert">'
        . (empty($asked) ? '' : '<p>' . h(implode(' · ', $asked)) . '</p>')
        . ws_wtable_retype_named_html($state, ws_wtable_choice_change($column, $column))
        . '<form method="post" action="' . h($self_url) . '" class="disable_shortcut">' . get_token_field() . $fields
        . '<input type="hidden" name="flows_seen" value="1">'
        . '<button type="submit" class="pg-button pg-button-quiet pg-button-sm">' . h(lang('Go on with the change')) . '</button></form></div>';
}

/* ---------------------------------------------------------------------------
   Store
   --------------------------------------------------------------------------- */

/**
 * What the type change does to the flows, and what it cannot: every flow
 * that is not deleted and names the table or reads the column. $lock holds
 * them, inside the change's transaction.
 *
 * @param array $viewer
 * @param int   $table_id
 * @param array $from the column as it is
 * @param array $to   type, options
 * @param bool  $lock
 * @return array flows, faults, run (each as the person may read it), writes (flow, draft, versions)
 */
function ws_wtable_retype_flows_plan($viewer, $table_id, $from, $to, $lock = false)
{
    $plan = array('flows' => array(), 'faults' => array(), 'run' => array(), 'left' => array(), 'writes' => array());

    if (!ws_flows_ready()) {
        return $plan;
    }

    $names = function ($column) use ($table_id, $from) {
        $likes = array($column . " LIKE '%\"table_id\":" . (int) $table_id . "%'");

        foreach (array('cell', 'sum', 'avg', 'min', 'max') as $field) {
            $likes[] = $column . " LIKE '%." . $field . "\\_" . (int) $from['id'] . "%'";
        }

        return '(' . implode(' OR ', $likes) . ')';
    };
    $held = $lock ? ' FOR UPDATE' : '';

    $ids = array_map('intval', array_column((array) db_items("SELECT f.id FROM ws_flows f
        WHERE f.status <> 'binned' AND (" . $names('f.draft') . "
            OR EXISTS (SELECT 1 FROM ws_flow_versions v WHERE v.flow_id = f.id AND " . $names('v.graph') . "))
        ORDER BY f.id"), 'id'));

    foreach ($ids as $flow_id) {
        $flow = db_item("SELECT * FROM ws_flows WHERE id = '" . $flow_id . "' AND status <> 'binned'" . $held);

        if (!is_array($flow)) {
            continue;
        }

        $followed = array_map('intval', array_column((array) db_items("SELECT DISTINCT version_id FROM ws_flow_runs
            WHERE flow_id = '" . $flow_id . "' AND status IN ('running', 'waiting')"), 'version_id'));
        $followed[] = (int) $flow['version_id'];
        $versions = array();

        foreach ((array) db_items("SELECT id, graph FROM ws_flow_versions WHERE flow_id = '" . $flow_id . "' AND " . $names('graph') . " ORDER BY id" . $held) as $version) {
            $versions[] = array('id' => (int) $version['id'], 'graph' => (string) $version['graph'], 'counts' => in_array((int) $version['id'], $followed, true));
        }

        $carried = ws_wtable_retype_flow($from, $to, $table_id, (string) $flow['draft'], $versions);
        $access = ws_flow_access($viewer, $flow);

        if (($access === '') && !empty($carried['faults'])) {
            $flow['owner'] = ws_person_name((int) $flow['owner_id']);
            $flow['owner_left'] = empty(ws_rights_for_id((int) $flow['owner_id'])['member']);
        }

        foreach (array('faults', 'run', 'left') as $list) {
            // A flow the person does not reach is one entry, whatever it holds.
            foreach (($access === '') ? array_slice($carried[$list], 0, 1) : $carried[$list] as $entry) {
                $plan[$list][] = ws_wtable_retype_flow_shown($flow, $access, $entry);
            }
        }

        if (($carried['draft'] !== null) || !empty($carried['versions'])) {
            $plan['flows'][] = ws_wtable_retype_flow_shown($flow, $access);
            $plan['writes'][] = array('id' => $flow_id, 'name' => (string) $flow['name'], 'draft' => $carried['draft'], 'versions' => $carried['versions']);
        }
    }

    return $plan;
}

/**
 * Writes the flows carried, inside the type change's transaction. A
 * changed draft raises draft_rev, so a canvas open on it reloads rather
 * than saving the old figure back.
 *
 * @param array[] $writes ws_wtable_retype_flows_plan()
 */
function ws_wtable_retype_flows_write($writes)
{
    foreach ((array) $writes as $write) {
        if ($write['draft'] !== null) {
            db("UPDATE ws_flows SET draft = '" . e($write['draft']) . "', draft_rev = draft_rev + 1 WHERE id = '" . (int) $write['id'] . "'");
        }

        foreach ($write['versions'] as $version_id => $json) {
            db("UPDATE ws_flow_versions SET graph = '" . e($json) . "' WHERE id = '" . (int) $version_id . "' AND flow_id = '" . (int) $write['id'] . "'");
        }
    }
}

/**
 * A line in the Site Log for each flow carried, beside those of its
 * publishing, once the change is written.
 *
 * @param array[] $writes ws_wtable_retype_flows_plan()
 * @param array   $table  name
 * @param array   $column name
 */
function ws_wtable_retype_flows_logged($writes, $table, $column)
{
    foreach ((array) $writes as $write) {
        $vars = array($write['name'], (string) $column['name'], (string) $table['name']);

        log_activity(((string) $column['type'] === 'status')
            ? lang(array('string' => 'workspace flow ({var:1}): its conditions and values on the column {var:2} of the table {var:3} follow the rows of a choice taken away', 'vars' => $vars))
            : lang(array('string' => 'workspace flow ({var:1}): its conditions and values on the column {var:2} of the table {var:3} were converted to the column\'s new type', 'vars' => $vars)), (string) ($_SESSION['sessionusername'] ?? ''));
    }
}
