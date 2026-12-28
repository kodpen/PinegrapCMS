<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - flows whose box writes the answer of an AI or assistant box
 * where people outside the team may read it.
 *
 * The wiring is the choice of the person who runs the flow, so it stops
 * nothing: the check before a flow is turned on names it, an assistant's
 * proposal says it on its card, and only a person turns such a flow on. A
 * connection is refused with a code of its own, and a duty of the Site
 * keeper holds no such wiring.
 *
 * Which kinds of change count is read of ws_outside_texts_kinds() alone.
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
 * The boxes that write a text of a fixed kind: the kind of change it is in
 * ws_outside_texts_kinds(), and the settings the text is in. `only`: a
 * setting that has to be on. A Change a record box names its kind itself
 * (ws_flow_unread_box()). Pure.
 *
 * @return array box kind => record, keys, only (optional)
 */
function ws_flow_unread_writers()
{
    return array(
        'post'       => array('record' => 'channel_message', 'keys' => array('body')),
        'checkin'    => array('record' => 'channel_message', 'keys' => array('question')),
        'report'     => array('record' => 'channel_message', 'keys' => array('title')),
        'agent'      => array('record' => 'channel_message', 'keys' => array('prompt')),
        'task'       => array('record' => 'task', 'keys' => array('title')),
        'task_open'  => array('record' => 'task', 'keys' => array('title')),
        'approval'   => array('record' => 'approval', 'keys' => array('title', 'text')),
        'row_add'    => array('record' => 'table_row', 'keys' => array('cells')),
        'row_set'    => array('record' => 'table_row', 'keys' => array('cells')),
        'write_post' => array('record' => 'page_new', 'keys' => array('prompt'), 'only' => 'publish'),
    );
}

/**
 * The boxes with texts that write no kind of the list, and why. Pure.
 *
 * @return array box kind => why
 */
function ws_flow_unread_others()
{
    return array(
        'email'         => 'a mail to people the box names, no text of the site',
        'sms'           => 'a message to people the box names',
        'whatsapp'      => 'an approved template to people the box names',
        'notify'        => 'a notice to people of the team',
        'task_digest'   => 'a mail to people of the team',
        'webhook'       => 'a call of another system',
        'mcp'           => 'a call of a tool, asked by its own rule',
        'change'        => 'its kind and fields are in its settings (ws_flow_unread_box())',
        'contact_group' => 'names a contact, writes no text',
        'row_get'       => 'only reads',
        'rows_get'      => 'only reads',
        'record_get'    => 'only reads',
        'records_find'  => 'only reads',
        'ai'            => 'what it is asked; its answer is what is followed',
        'assist'        => 'what it is asked; its changes are held by their own rules',
    );
}

/**
 * The kinds of the list whose text no visitor reads: its `team`, a list of
 * kinds or kind => why. Pure.
 *
 * @param array $kinds ws_outside_texts_kinds()
 * @return string[]
 */
function ws_flow_unread_team_kinds($kinds)
{
    $out = array();

    foreach ((array) ($kinds['team'] ?? array()) as $key => $value) {
        $out[] = (string) (is_int($key) ? $value : $key);
    }

    return $out;
}

/**
 * What a box writes: the kind of change and the texts that count, null for
 * a box that writes no kind of the list. Pure.
 *
 * @param array $node  ws_flow_graph_normalize() box
 * @param array $kinds ws_outside_texts_kinds()
 * @return string[]
 */
function ws_flow_unread_box($node, $kinds)
{
    $config = (array) ($node['config'] ?? array());
    $kind = (string) ($node['kind'] ?? '');
    $texts = array();

    if ($kind === 'change') {
        $record = (string) ($config['record'] ?? '');
        $fields = (($config['action'] ?? '') === 'delete') ? array() : (array) ($config['fields'] ?? array());
        $named = $kinds['waits'][$record] ?? null;
        $texts = is_array($named) ? array_intersect_key($fields, array_flip($named)) : $fields;
    } else {
        $write = ws_flow_unread_writers()[$kind] ?? null;

        if (!$write || (isset($write['only']) && empty($config[$write['only']]))) {
            return array();
        }

        $record = $write['record'];
        $texts = array_intersect_key($config, array_flip($write['keys']));
    }

    if (!array_key_exists($record, (array) $kinds['waits']) || in_array($record, ws_flow_unread_team_kinds($kinds), true)) {
        return array();
    }

    $out = array();

    // A field may be a set of values.
    array_walk_recursive($texts, function ($text) use (&$out) {
        if (is_string($text) && (strpos($text, '{{') !== false)) {
            $out[] = $text;
        }
    });

    return $out;
}

/**
 * The AI and assistant boxes whose words a text holds, read back through
 * the boxes and variables that only hand a value on. How a box ended and a
 * number are no words of theirs. Pure but for the catalogue.
 *
 * @param string $text
 * @param array  $boxes id => box
 * @param array  $kinds ws_flow_kinds()
 * @param array  $seen  the boxes passed, as keys
 * @return string[] ids
 */
function ws_flow_unread_givers($text, $boxes, $kinds, &$seen = array())
{
    $out = array();
    $through = array();

    preg_match_all(WS_STEP_VALUE_PATTERN, $text, $values, PREG_SET_ORDER);

    foreach ($values as $value) {
        $id = (string) ($value[1] ?? '');
        $field = (string) ($value[2] ?? '');
        $kind = (string) ($boxes[$id]['kind'] ?? '');

        if (($kind === '') || in_array($field, array('outcome', 'status'), true) || (ws_flow_node_field_type($boxes[$id], $field, $kinds) === 'number')) {
            continue;
        }

        if (in_array($kind, array('ai', 'agent', 'assist'), true) || (($kind === 'write_post') && ($field === 'title'))) {
            $out[] = $id;
        } elseif (in_array($kind, array('value', 'for_each', 'for_each_end'), true)) {
            $through[] = $id;
        }
    }

    preg_match_all(WS_FLOW_VARIABLE_PATTERN, $text, $variables);

    foreach ($boxes as $id => $box) {
        if (((string) $box['kind'] === 'set_variable') && in_array((string) ($box['config']['name'] ?? ''), $variables[1], true)) {
            $through[] = (string) $id;
        }
    }

    foreach (array_unique($through) as $id) {
        if (isset($seen[$id])) {
            continue;
        }

        $seen[$id] = true;

        foreach (ws_flow_node_texts($boxes[$id]) as $read) {
            $out = array_merge($out, ws_flow_unread_givers($read, $boxes, $kinds, $seen));
        }
    }

    return array_values(array_unique($out));
}

/**
 * The boxes of a flow that write the answer of an AI or assistant box where
 * people outside the team may read it. Pure but for the catalogue.
 *
 * @param array      $graph ws_flow_graph_normalize()
 * @param array|null $kinds ws_outside_texts_kinds()
 * @return array[] node (id), givers (ids)
 */
function ws_flow_unread_answers($graph, $kinds = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_texts.php');
    $boxes = array_column((array) ($graph['nodes'] ?? array()), null, 'id');

    // Most flows hold no such box, and the lists below are not read then.
    if (!array_intersect(array_column($boxes, 'kind'), array('ai', 'agent', 'assist', 'write_post'))) {
        return array();
    }

    $kinds = $kinds ?? ws_outside_texts_kinds();
    $catalogue = ws_flow_kinds();
    $out = array();

    foreach ($boxes as $id => $node) {
        $givers = array();

        foreach (ws_flow_unread_box($node, $kinds) as $text) {
            $seen = array();
            $givers = array_merge($givers, ws_flow_unread_givers($text, $boxes, $catalogue, $seen));
        }

        if ($givers) {
            $out[] = array('node' => (string) $id, 'givers' => array_values(array_unique($givers)));
        }
    }

    return $out;
}

/**
 * What the check before a flow is turned on says of each such box. Pure but
 * for lang() and the catalogue.
 *
 * @param array $graph ws_flow_graph_normalize()
 * @return array[] as ws_flow_warnings()
 */
function ws_flow_unread_warnings($graph)
{
    $found = ws_flow_unread_answers($graph);
    $names = $found ? ws_flow_box_names($graph['nodes']) : array();

    return array_map(function ($one) use ($names) {
        $givers = implode(', ', array_map(function ($id) use ($names) {
            return (string) ($names[$id] ?? $id);
        }, $one['givers']));

        return ws_flow_problem('unread_answer', $one['node'], null, lang(array(
            'string' => 'The box {var:1} writes the answer of {var:2} where people outside the team may read it. Unless an approval box asks first, nobody reads the text before it is published. What an assistant writes can follow the words it has read, a visitor\'s comment among them.',
            'vars'   => array((string) ($names[$one['node']] ?? $one['node']), $givers),
        )), true);
    }, $found);
}

/**
 * The same as one text, '' for a flow without such a box.
 *
 * @param array $graph ws_flow_graph_normalize()
 * @return string
 */
function ws_flow_unread_line($graph)
{
    return implode(' ', array_column(ws_flow_unread_warnings($graph), 'text'));
}

/**
 * What a change that turns a flow on says of that flow, '' for any other
 * change and for a flow without such a box.
 *
 * @param array $row ws_ai_changes
 * @return string
 */
function ws_flow_unread_turned_on($row)
{
    if (((string) ($row['record_type'] ?? '') !== 'flow_state') || empty(ws_change_row_values($row)['live'])) {
        return '';
    }

    $flow = ws_flow((int) ($row['record_id'] ?? 0));
    $version = $flow ? ws_flow_version((int) $flow['version_id']) : null;

    return $version ? ws_flow_unread_line(ws_flow_graph_of($version)) : '';
}

/**
 * The refusal of anybody but a person who turns such a flow on.
 *
 * @param string $line ws_flow_unread_line()
 * @return string
 */
function ws_flow_unread_refusal($line)
{
    return lang('Only a person turns this flow on.') . ' ' . $line;
}

/**
 * Why a duty of the Site keeper may not be written as this flow, '' when it
 * may: nobody is there to turn it on.
 *
 * @param array $graph
 * @return string
 */
function ws_flow_unread_duty_refusal($graph)
{
    return ws_flow_unread_answers($graph) ? lang('A duty of the Site keeper may not write an assistant\'s answer where people outside the team may read it.') : '';
}

/**
 * Refuses an application key or a connection that turns such a flow on,
 * with a code of its own. A flow the caller may not change is left to the
 * route's own refusal, so nothing is told of it.
 *
 * @param int  $id
 * @param bool $draft the draft is what goes live, else the version kept
 */
function ws_api_flow_unread_gate($id, $draft)
{
    if (ws_api_device_writes_as_person(api_current_device()) || !ws_flows_ready()) {
        return;
    }

    $viewer = ws_api_viewer();
    $flow = ws_flow_for($viewer, (int) $id, 'edit');

    if (!$flow || !ws_api_flow_reachable($viewer, $flow)) {
        return;
    }

    $version = $draft ? null : ws_flow_version((int) $flow['version_id']);
    $line = ws_flow_unread_line($draft ? ws_flow_graph_normalize((string) $flow['draft']) : ($version ? ws_flow_graph_of($version) : array()));

    if ($line !== '') {
        api_fail(403, 'flow_needs_person', ws_flow_unread_refusal($line));
    }
}

/**
 * The same for a proposed change applied over the API.
 *
 * @param array $change ws_ai_changes
 */
function ws_api_change_unread_gate($change)
{
    $line = ws_api_device_writes_as_person(api_current_device()) ? '' : ws_flow_unread_turned_on($change);

    if ($line !== '') {
        api_fail(403, 'flow_needs_person', ws_flow_unread_refusal($line));
    }
}
