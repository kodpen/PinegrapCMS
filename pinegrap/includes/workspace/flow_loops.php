<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the For each loop of a flow. A For each box reads a list (a
 * JSON array kept by a box before it, such as a webhook's answer) and its
 * each arrow leads into the loop's body: the boxes between it and its End
 * for each box. The body runs once per item, one item after another, its
 * boxes' steps carrying pass = the item's place (1, 2, ...); boxes outside
 * a loop keep pass 0. The End box settles once every item has, and the flow
 * goes on from it once, with what the items gave (count, done, failed and
 * the list of one value per item).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The most items one For each box goes through; a longer list fails it.
define('WS_FLOW_LOOP_ITEMS_MAX', 50);

// The most bytes the items a For each box keeps for its body may take.
define('WS_FLOW_LOOP_ITEMS_BYTES', 32768);

// The most bytes of the list an End box gives, as the webhook's answer.
define('WS_FLOW_LOOP_LIST_BYTES', 16384);

// The most tasks, approvals and e-mails the boxes inside loops open in a run.
define('WS_FLOW_LOOP_EFFECTS_MAX', 20);

// The most fields of an item a For each box gives by name.
define('WS_FLOW_LOOP_FIELDS_MAX', 10);

/**
 * The settings of a For each box (list: the one value holding the list, path:
 * where the list sits inside it, as data.items; fields: the keys of an item
 * it gives by name; mode: list, or count to repeat its body count times;
 * count: a whole number from 1 to WS_FLOW_LOOP_ITEMS_MAX or one value, read
 * in count mode only, where an item gives no fields) or of an End for each box (for_each: the box whose loop
 * it ends; collect: the one value of the body it gathers per item). Pure.
 *
 * @param string $kind for_each | for_each_end
 * @param array  $config
 * @return array
 */
function ws_flow_loop_normalize($kind, $config)
{
    $config = is_array($config) ? $config : array();

    if ($kind === 'for_each_end') {
        return array(
            'for_each' => ws_flow_token($config['for_each'] ?? '', 32),
            'collect'  => ws_flow_line($config['collect'] ?? '', 200),
        );
    }

    $fields = array();

    foreach ((is_array($config['fields'] ?? null) ? $config['fields'] : array()) as $field) {
        $field = substr((string) preg_replace('/[^a-z0-9_]/', '', strtolower(ws_flow_text($field))), 0, 32);

        if (($field !== '') && !in_array($field, $fields, true)) {
            $fields[] = $field;
        }
    }

    $mode = (($config['mode'] ?? '') === 'count') ? 'count' : 'list';
    $count = $config['count'] ?? '';

    return array(
        'list'   => ws_flow_line($config['list'] ?? '', 200),
        'path'   => substr((string) preg_replace('/[^A-Za-z0-9_.\-]/', '', ws_flow_text($config['path'] ?? '')), 0, 200),
        'fields' => ($mode === 'count') ? array() : array_slice($fields, 0, WS_FLOW_LOOP_FIELDS_MAX),
        'mode'   => $mode,
        'count'  => ws_flow_line((is_int($count) || is_string($count)) ? (string) $count : '', 200),
    );
}

/**
 * The setting a For each box reads its items from: count in count mode,
 * else list. Pure.
 *
 * @param array $config ws_flow_loop_normalize()
 * @return string list | count
 */
function ws_flow_loop_source_key($config)
{
    return ((string) ($config['mode'] ?? '') === 'count') ? 'count' : 'list';
}

/**
 * The items of a For each box in count mode: 1 to the count, kept as the
 * items of a list are, so the body reads index and item alike. A count that
 * is no whole number from 1 to WS_FLOW_LOOP_ITEMS_MAX fails the box with the
 * reason. Pure.
 *
 * @param string|null $text the count as written or filled in
 * @return array ok, items, json, error (as ws_flow_loop_items())
 */
function ws_flow_loop_count_items($text)
{
    $text = trim((string) $text);

    if (!preg_match('/^[0-9]{1,4}$/', $text) || ((int) $text < 1) || ((int) $text > WS_FLOW_LOOP_ITEMS_MAX)) {
        return array('ok' => false, 'items' => array(), 'json' => '',
            // The value read stays out of the reason: it may come from a box
            // whose outputs a reader of the run does not see.
            'error' => lang(array('string' => 'The count the box read is not a whole number from 1 to {var:1}.', 'vars' => WS_FLOW_LOOP_ITEMS_MAX)));
    }

    $items = range(1, (int) $text);

    return array('ok' => true, 'items' => $items, 'json' => (string) json_encode($items), 'error' => '');
}

/**
 * What is wrong with a For each box's count as written, '' for nothing: a
 * whole number from 1 to WS_FLOW_LOOP_ITEMS_MAX, or one value alone, read
 * as it is. Pure.
 *
 * @param string $count the box's count setting
 * @param string $name  the box's name
 * @return string
 */
function ws_flow_loop_count_problem($count, $name)
{
    $count = trim((string) $count);

    if ($count === '') {
        return lang(array('string' => 'The box {var:1} needs the number of times it repeats.', 'vars' => $name));
    }

    if (ws_step_value_has_fallback($count)) {
        return lang(array('string' => 'The count of {var:1} cannot have a “When empty, write” text: remove it, the count is read as it is.', 'vars' => $name));
    }

    if (ws_step_value_single($count)) {
        return '';
    }

    if (!ws_flow_loop_count_items($count)['ok']) {
        return lang(array('string' => 'The box {var:1} repeats a whole number of times from 1 to {var:2}, or as many as one value says.', 'vars' => array($name, WS_FLOW_LOOP_ITEMS_MAX)));
    }

    return '';
}

/**
 * The values a For each box gives the boxes of its body: the number of
 * items, the place and the whole of the current one, and each field it
 * names. Pure.
 *
 * @param array $config ws_flow_loop_normalize()
 * @return array[] key, type, label
 */
function ws_flow_loop_outputs($config)
{
    $out = array(
        array('key' => 'count', 'type' => 'number', 'label' => lang('Item count')),
        array('key' => 'index', 'type' => 'number', 'label' => lang('Item number')),
        array('key' => 'item', 'type' => 'text', 'label' => (lang(array('string' => 'Item (of a list)', 'if_known' => true)) ?? lang('Item'))),
    );

    foreach ((array) ($config['fields'] ?? array()) as $field) {
        $out[] = array('key' => (string) $field, 'type' => 'text', 'label' => (string) $field);
    }

    return $out;
}

/**
 * The values of a For each box that have a value only inside its loop. Pure.
 *
 * @param array $config ws_flow_loop_normalize()
 * @return string[]
 */
function ws_flow_loop_item_keys($config)
{
    return array_merge(array('index', 'item'), array_map('strval', (array) ($config['fields'] ?? array())));
}

/**
 * The kinds of box whose work inside a loop counts against
 * WS_FLOW_LOOP_EFFECTS_MAX: those that open a task, ask for an approval,
 * send an e-mail or write a post.
 *
 * @return string[]
 */
function ws_flow_loop_effect_kinds()
{
    return array('task', 'task_open', 'approval', 'email', 'write_post');
}

/**
 * The loops of a graph: each For each box with its End box and its body,
 * the boxes its each arrows lead into and the boxes after them up to the
 * End box (which is not in it, nor any box after it). An End box is the one naming the For each
 * box; the first such counts. Pure.
 *
 * @param array $graph ws_flow_graph_normalize()
 * @return array for_each id => end ('' for none), each (ids its each arrows lead into), body (ids)
 */
function ws_flow_loops($graph)
{
    $kinds = array();
    $ends = array();

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        $kinds[(string) $node['id']] = (string) $node['kind'];

        if (((string) $node['kind'] === 'for_each_end') && !isset($ends[(string) ($node['config']['for_each'] ?? '')])) {
            $ends[(string) ($node['config']['for_each'] ?? '')] = (string) $node['id'];
        }
    }

    $next = array();

    // An arrow that leads back neither starts nor ends a body.
    foreach ((array) ($graph['edges'] ?? array()) as $edge) {
        if (!isset($edge['back'])) {
            $next[(string) $edge['from']][] = array((string) $edge['to'], (string) $edge['on']);
        }
    }

    $out = array();

    foreach ($kinds as $id => $kind) {
        if ($kind !== 'for_each') {
            continue;
        }

        $end = $ends[$id] ?? '';
        $each = array();

        foreach ($next[$id] ?? array() as $arrow) {
            if (($arrow[1] === 'each') && !in_array($arrow[0], $each, true)) {
                $each[] = $arrow[0];
            }
        }

        // The boxes after the End box are outside the body, also where an
        // arrow from the body leads to them.
        $after = array();
        $queue = ($end !== '') ? array($end) : array();

        while (!empty($queue)) {
            foreach ($next[array_shift($queue)] ?? array() as $arrow) {
                if (!isset($after[$arrow[0]])) {
                    $after[$arrow[0]] = true;
                    $queue[] = $arrow[0];
                }
            }
        }

        $body = array();
        $queue = array();

        foreach ($each as $to) {
            if (($to !== $end) && ($to !== $id) && !isset($body[$to]) && !isset($after[$to])) {
                $body[$to] = true;
                $queue[] = $to;
            }
        }

        while (!empty($queue)) {
            foreach ($next[array_shift($queue)] ?? array() as $arrow) {
                $to = $arrow[0];

                if (($to !== $end) && ($to !== $id) && !isset($body[$to]) && !isset($after[$to])) {
                    $body[$to] = true;
                    $queue[] = $to;
                }
            }
        }

        $out[$id] = array('end' => $end, 'each' => $each, 'body' => array_keys($body));
    }

    return $out;
}

/**
 * The For each box whose body holds a box, '' for a box outside every loop.
 * Pure.
 *
 * @param array  $loops ws_flow_loops()
 * @param string $node_id
 * @return string
 */
function ws_flow_loop_of($loops, $node_id)
{
    foreach ($loops as $id => $loop) {
        if (in_array((string) $node_id, $loop['body'], true)) {
            return (string) $id;
        }
    }

    return '';
}

/**
 * What is wrong with the loops of a graph: bad_loop for an End box without
 * its For each box, a For each box without its End box or without an arrow
 * on each, a body that is empty or never reaches its End box, a loop inside
 * another (not supported), an arrow that enters a body other than from its
 * For each box or leaves it other than into its End box, an End box reached
 * from outside its body; bad_config for a list or a gathered value that is
 * not one value; bad_reference for a box outside a loop reading a box of its
 * body or an item; loop_size, a warning, for loops whose items can pass the
 * run's box limit (ws_flow_loop_size_warnings()); loop_effects, a warning,
 * for loops that can open more tasks, approvals, e-mails and posts than a
 * run may (ws_flow_loop_effects_warnings()). Pure.
 *
 * @param array $graph ws_flow_graph_normalize()
 * @param array $nodes node id => box
 * @param array|null $names ws_flow_box_names()
 * @return array[] ws_flow_problem()
 */
function ws_flow_loop_problems($graph, $nodes, $names = null)
{
    $problems = array();
    $loops = ws_flow_loops($graph);
    $kinds = ws_flow_kinds();
    $names = $names ?? ws_flow_box_names($nodes, $kinds);
    $name = function ($id) use ($nodes, $names, $kinds) {
        return $names[(string) $id] ?? (isset($nodes[$id]) ? ws_flow_box_kind_name($nodes[$id], $kinds) : lang('a box that is not in the flow'));
    };
    // A value a box reads, by its box and label.
    $value = function ($match) use ($nodes, $names, $kinds) {
        return ws_flow_value_label((string) $match[1], (string) $match[2], $nodes, $names, $kinds);
    };
    // A list or a gathered value is read as it is: no fallback.
    $single = function ($text) {
        return ws_step_value_single($text);
    };

    foreach ($nodes as $id => $node) {
        if (((string) $node['kind'] === 'for_each_end') && !isset($loops[(string) $node['config']['for_each']])) {
            $problems[] = ws_flow_problem('bad_loop', (string) $id, null, lang(array('string' => 'The box {var:1} ends no loop: choose the loop it ends.', 'vars' => $name($id))));
        }

        if (((string) $node['kind'] === 'for_each_end') && isset($loops[(string) $node['config']['for_each']]) && ($loops[(string) $node['config']['for_each']]['end'] !== (string) $id)) {
            $problems[] = ws_flow_problem('bad_loop', (string) $id, null, lang(array('string' => 'The loop of {var:1} has a second End box, {var:2}.', 'vars' => array($name($node['config']['for_each']), $name($id)))));
        }

        if ((string) $node['kind'] === 'for_each') {
            $refused = (ws_flow_loop_source_key($node['config']) === 'count')
                ? ws_flow_loop_count_problem((string) ($node['config']['count'] ?? ''), $name($id))
                : ws_flow_loop_list_problem((string) $node['config']['list'], $name($id));

            if ($refused !== '') {
                $problems[] = ws_flow_problem('bad_config', (string) $id, null, $refused);
            }

            foreach ((array) $node['config']['fields'] as $field) {
                if (in_array($field, array('count', 'index', 'item', 'text', 'outcome', 'status', 'items'), true)) {
                    $problems[] = ws_flow_problem('bad_config', (string) $id, null, lang(array('string' => 'The box {var:1} cannot give a field named {var:2}: the box has a value of that name already.', 'vars' => array($name($id), $field))));
                }
            }
        }
    }

    // Which loop's body each box is in; a box in two is a loop inside or
    // across another.
    $member = array();

    foreach ($loops as $id => $loop) {
        foreach ($loop['body'] as $box) {
            $member[$box][] = (string) $id;
        }
    }

    foreach ($loops as $id => $loop) {
        $end = $loop['end'];

        if ($end === '') {
            $problems[] = ws_flow_problem('bad_loop', (string) $id, null, lang(array('string' => 'The loop of {var:1} has no End box: add one after the boxes it repeats.', 'vars' => $name($id))));
        }

        if (empty($loop['each'])) {
            $problems[] = ws_flow_problem('bad_loop', (string) $id, null, lang(array('string' => 'The loop of {var:1} needs an arrow on each into the boxes it repeats.', 'vars' => $name($id))));
            continue;
        }

        if (empty($loop['body'])) {
            $problems[] = ws_flow_problem('bad_loop', (string) $id, null, lang(array('string' => 'The loop of {var:1} has no box in it.', 'vars' => $name($id))));
            continue;
        }

        foreach ($loop['body'] as $box) {
            $kind = (string) ($nodes[$box]['kind'] ?? '');

            if (in_array($kind, array('for_each', 'for_each_end'), true) || (count($member[$box]) > 1)) {
                $problems[] = ws_flow_problem('bad_loop', (string) $box, null, lang(array('string' => 'The box {var:1} is in the loop of {var:2} and starts, ends or is in another loop too; a loop inside or across another is not supported yet.', 'vars' => array($name($box), $name($id)))));
            }
        }

        if ($end === '') {
            continue;
        }

        $reaches = false;

        foreach ((array) $graph['edges'] as $index => $edge) {
            $from = (string) $edge['from'];
            $to = (string) $edge['to'];
            $from_in = in_array($from, $loop['body'], true);
            $to_in = in_array($to, $loop['body'], true);

            if ($from_in && ($to === $end)) {
                $reaches = true;
            } elseif ($from_in && !$to_in && ($to !== (string) $id)) {
                $problems[] = ws_flow_problem('bad_loop', $from, $index, lang(array('string' => 'An arrow leaves the loop of {var:1} from {var:2} to {var:3}; a loop is left through its End box only.', 'vars' => array($name($id), $name($from), $name($to)))));
            } elseif (!$from_in && $to_in && !(($from === (string) $id) && ($edge['on'] === 'each'))) {
                $problems[] = ws_flow_problem('bad_loop', $from, $index, lang(array('string' => 'An arrow from {var:1} leads into the loop of {var:2}; a loop is entered through its each arrow only.', 'vars' => array($name($from), $name($id)))));
            } elseif (!$from_in && ($to === $end)) {
                $problems[] = ws_flow_problem('bad_loop', $from, $index, lang(array('string' => 'Only the boxes inside the loop may lead into its End box {var:1}.', 'vars' => $name($end))));
            }
        }

        if (!$reaches) {
            $problems[] = ws_flow_problem('bad_loop', (string) $id, null, lang(array('string' => 'The loop of {var:1} never reaches its End box {var:2}.', 'vars' => array($name($id), $name($end)))));
        }

        $collect = (string) ($nodes[$end]['config']['collect'] ?? '');

        if ($collect !== '') {
            $box = (preg_match(WS_STEP_VALUE_PATTERN, $collect, $match) === 1) ? (string) $match[1] : '';

            if (ws_step_value_has_fallback($collect)) {
                $problems[] = ws_flow_problem('bad_config', $end, null, lang(array('string' => 'The value {var:1} gathers cannot have a “When empty, write” text: remove it, the value is gathered as it is.', 'vars' => $name($end))));
            } elseif (!$single($collect) || !in_array($box, $loop['body'], true)) {
                $problems[] = ws_flow_problem('bad_config', $end, null, lang(array('string' => 'The End box {var:1} gathers one value of a box inside its loop, not {var:2}.', 'vars' => array($name($end), preg_replace_callback(WS_STEP_VALUE_PATTERN, $value, $collect)))));
            }
        }
    }

    // A value of the body, or of the current item, has no meaning outside
    // its loop: the End box gives what the items gave. A value box takes the
    // loop of the boxes reading it (ws_flow_loop_pure_of()).
    $pure = ws_flow_loop_pure_of($nodes, $loops);

    foreach ($nodes as $id => $node) {
        $own = $pure[(string) $id] ?? ws_flow_loop_of($loops, $id);

        foreach (ws_flow_node_texts($node) as $text) {
            if (!preg_match_all(WS_STEP_VALUE_PATTERN, (string) $text, $found, PREG_SET_ORDER)) {
                continue;
            }

            foreach ($found as $match) {
                $box = (string) $match[1];

                if (($box === '') || ((string) $node['kind'] === 'for_each_end')) {
                    continue;
                }

                $loop = ws_flow_loop_of($loops, $box);

                if (($loop !== '') && ($loop !== $own)) {
                    $problems[] = ws_flow_problem('bad_reference', (string) $id, null, lang(array('string' => 'The box {var:1} reads {var:2} from inside the loop of {var:3}; outside the loop, read what the items gave through its End box.', 'vars' => array($name($id), $value($match), $name($loop)))));
                } elseif (isset($loops[$box]) && ($own !== $box) && in_array((string) $match[2], ws_flow_loop_item_keys($nodes[$box]['config']), true)) {
                    $problems[] = ws_flow_problem('bad_reference', (string) $id, null, lang(array('string' => 'The box {var:1} reads {var:2}, which has a value only inside the loop of {var:3}.', 'vars' => array($name($id), $value($match), $name($box)))));
                }
            }
        }
    }

    return array_merge($problems, ws_flow_loop_size_warnings($nodes, $loops, $name), ws_flow_loop_effects_warnings($nodes, $loops, $name));
}

/**
 * The loop each value box (constants, derived value) counts as in: a value
 * box never runs, it is worked out at the pass of the box reading it
 * (ws_step_run_values()), so it is in the loop whose body holds every box
 * that reads it, directly or through other value boxes; read inside and
 * outside a loop, in two loops, or by nothing, it is in none (''), and a
 * value of a body it reads is refused there as from any box outside. Pure.
 *
 * @param array $nodes node id => box
 * @param array $loops ws_flow_loops()
 * @return array value box id => loop id ('' for none)
 */
function ws_flow_loop_pure_of($nodes, $loops)
{
    $kinds = ws_flow_kinds();
    $readers = array();
    $out = array();

    foreach ($nodes as $id => $node) {
        if (!empty($kinds[(string) $node['kind']]['pure'])) {
            $out[(string) $id] = '';
            $readers[(string) $id] = array();
        }
    }

    if (empty($out)) {
        return array();
    }

    foreach ($nodes as $id => $node) {
        foreach (ws_flow_node_texts($node) as $text) {
            if (preg_match_all(WS_STEP_VALUE_PATTERN, (string) $text, $found, PREG_SET_ORDER)) {
                foreach ($found as $match) {
                    if (isset($readers[(string) $match[1]]) && ((string) $match[1] !== (string) $id)) {
                        $readers[(string) $match[1]][(string) $id] = true;
                    }
                }
            }
        }
    }

    // A value box read only by value boxes takes their loop once theirs is
    // known: as many rounds as there are value boxes settle every chain.
    for ($round = 0; $round <= count($out); $round++) {
        $changed = false;

        foreach ($readers as $id => $by) {
            $seen = array();

            foreach (array_keys($by) as $reader) {
                $seen[array_key_exists($reader, $out) ? $out[$reader] : ws_flow_loop_of($loops, $reader)] = true;
            }

            $loop = ((count($seen) === 1) && (key($seen) !== '')) ? (string) key($seen) : '';

            if ($loop !== $out[$id]) {
                $out[$id] = $loop;
                $changed = true;
            }
        }

        if (!$changed) {
            break;
        }
    }

    return $out;
}

/**
 * The most items a For each box can take: a count typed as a whole number
 * in Repeat N times mode is that number (at most WS_FLOW_LOOP_ITEMS_MAX);
 * the rows a Read rows box listed, and the records a Find records box did,
 * are at most its limit; another list, or a
 * count read from a value, may be as long as the cap. Pure.
 *
 * @param array $config the For each box's settings
 * @param array $nodes  node id => box, for the box the list comes from
 * @return int
 */
function ws_flow_loop_items_most($config, $nodes = array())
{
    $count = trim((string) ($config['count'] ?? ''));

    if ((($config['mode'] ?? '') === 'count') && preg_match('/^[1-9][0-9]*$/', $count)) {
        return min((int) $count, WS_FLOW_LOOP_ITEMS_MAX);
    }

    if ((($config['mode'] ?? 'list') !== 'count') && (trim((string) ($config['path'] ?? '')) === '')
        && preg_match('/^\s*\{\{node\.([A-Za-z0-9_]+)\.(rows|list)\}\}\s*$/', (string) ($config['list'] ?? ''), $match)) {
        $read = $nodes[$match[1]] ?? array();
        $from = (string) ($read['kind'] ?? '') . '.' . $match[2];

        if ($from === 'rows_get.rows') {
            return (int) ws_step_rows_get_normalize($read['config'] ?? array())['limit'];
        }

        if ($from === 'records_find.list') {
            return (int) ws_step_records_find_normalize($read['config'] ?? array())['limit'];
        }
    }

    return WS_FLOW_LOOP_ITEMS_MAX;
}

/**
 * The most boxes a run of a graph can start: each box that runs once (not
 * the start, not a value box, which never runs), and each box of a loop's
 * body once per item, up to the most items its For each box takes
 * (ws_flow_loop_items_most()). A box behind a condition counts as if it
 * ran. Pure.
 *
 * @param array $nodes node id => box
 * @param array $loops ws_flow_loops()
 * @return array total, loops (for_each id => boxes, items, runs)
 */
function ws_flow_loop_box_runs($nodes, $loops)
{
    $kinds = ws_flow_kinds();
    $runs = function ($id) use ($nodes, $kinds) {
        $kind = $kinds[(string) ($nodes[$id]['kind'] ?? '')] ?? null;

        return ($kind && empty($kind['trigger']) && empty($kind['pure'])) ? 1 : 0;
    };
    $in_body = array();
    $out = array('total' => 0, 'loops' => array());

    foreach ($loops as $id => $loop) {
        $boxes = 0;

        foreach ($loop['body'] as $box) {
            if (!isset($in_body[$box])) {
                $in_body[$box] = true;
                $boxes += $runs($box);
            }
        }

        $items = ws_flow_loop_items_most($nodes[$id]['config'] ?? array(), $nodes);
        $out['loops'][(string) $id] = array('boxes' => $boxes, 'items' => $items, 'runs' => $boxes * $items);
        $out['total'] += $boxes * $items;
    }

    foreach (array_keys($nodes) as $id) {
        if (!isset($in_body[(string) $id])) {
            $out['total'] += $runs((string) $id);
        }
    }

    return $out;
}

/**
 * A warning on each loop of a graph whose runs, at the most items a loop
 * takes, can pass the run's limit of WS_FLOW_MAX_BOX_RUNS boxes. A warning,
 * not a refusal: a list is often far shorter than the cap, and the flow
 * works for it; the run otherwise learns of the limit only on its last
 * items, after the work before them is done. Pure.
 *
 * @param array    $nodes node id => box
 * @param array    $loops ws_flow_loops()
 * @param callable $name  a box's name by its id
 * @return array[] ws_flow_problem(), warning true
 */
function ws_flow_loop_size_warnings($nodes, $loops, $name)
{
    $limit = defined('WS_FLOW_MAX_BOX_RUNS') ? (int) WS_FLOW_MAX_BOX_RUNS : 200;
    $runs = ws_flow_loop_box_runs($nodes, $loops);
    $warnings = array();

    if ($runs['total'] <= $limit) {
        return $warnings;
    }

    foreach ($runs['loops'] as $id => $loop) {
        if ($loop['boxes'] > 0) {
            $warnings[] = ws_flow_problem('loop_size', (string) $id, null, lang(array(
                'string' => 'The loop of {var:1} can run {var:2} boxes ({var:3} items × {var:4} boxes in it); with the rest of the flow a run can pass its limit of {var:5} boxes, and a long list then fails on its last items.',
                'vars'   => array($name($id), $loop['runs'], $loop['items'], $loop['boxes'], $limit),
            )), true);
        }
    }

    return $warnings;
}

/**
 * A warning on each loop of a graph that opens tasks, asks for approvals,
 * sends e-mails or writes posts, when all loops together can pass the
 * WS_FLOW_LOOP_EFFECTS_MAX a run may. A warning, as for the run's box limit:
 * an item past it fails alone and the run still ends as done, so its author
 * would otherwise find the missing work by chance. Pure.
 *
 * @param array    $nodes node id => box
 * @param array    $loops ws_flow_loops()
 * @param callable $name  a box's name by its id
 * @return array[] ws_flow_problem(), warning true
 */
function ws_flow_loop_effects_warnings($nodes, $loops, $name)
{
    $kinds = ws_flow_loop_effect_kinds();
    $counted = array();
    $most = array();

    foreach ($loops as $id => $loop) {
        $boxes = 0;

        foreach ($loop['body'] as $box) {
            if (!isset($counted[$box]) && in_array((string) ($nodes[$box]['kind'] ?? ''), $kinds, true)) {
                $counted[$box] = true;
                $boxes++;
            }
        }

        if ($boxes > 0) {
            $most[(string) $id] = $boxes * ws_flow_loop_items_most($nodes[$id]['config'] ?? array(), $nodes);
        }
    }

    if (array_sum($most) <= WS_FLOW_LOOP_EFFECTS_MAX) {
        return array();
    }

    $warnings = array();

    foreach ($most as $id => $opened) {
        $warnings[] = ws_flow_problem('loop_effects', (string) $id, null, lang(array(
            'string' => 'The loop of {var:1} can open {var:2} tasks, approvals, e-mails or posts, and the loops of a run open at most {var:3}: the items after that fail. Read fewer rows at a time, or split the work into several flows.',
            'vars'   => array($name($id), $opened, WS_FLOW_LOOP_EFFECTS_MAX),
        )), true);
    }

    return $warnings;
}

/**
 * The items of a list value: the JSON array the text holds, or the one at
 * path inside it (keys joined with dots, a digit taking an array's place).
 * A text that is not such a list, a longer list than WS_FLOW_LOOP_ITEMS_MAX
 * or items too large to keep fail the box with the reason; an empty list is
 * a list of no items, and so is an empty text read without a path: a
 * table's list cell with no item gives '' (ws_flow_row_cell_text()). No
 * value at all (null) is no list. Pure.
 *
 * @param string|null $text
 * @param string      $path
 * @return array ok, items (the list), json (it as kept), error
 */
function ws_flow_loop_items($text, $path = '')
{
    $fail = function ($error) {
        return array('ok' => false, 'items' => array(), 'json' => '', 'error' => $error);
    };
    // An empty text without a path: an empty list cell. Objects stay
    // objects while the path is walked, so an empty one ({}) is told from
    // an empty list; a whole number past an integer keeps its digits.
    $value = (is_string($text) && (trim($text) === '') && ((string) $path === '')) ? array() : json_decode((string) $text, false, 512, JSON_BIGINT_AS_STRING);

    foreach ((((string) $path !== '') ? explode('.', (string) $path) : array()) as $key) {
        if (is_object($value) && property_exists($value, $key)) {
            $value = $value->{$key};
        } elseif (is_array($value) && array_key_exists($key, $value)) {
            $value = $value[$key];
        } else {
            return $fail(lang(array('string' => 'The value has nothing at {var:1}.', 'vars' => $path)));
        }
    }

    // An object keyed 0, 1, ... in order is read as the list it spells.
    if (is_object($value) && (count((array) $value) > 0)) {
        $value = json_decode((string) json_encode($value), true, 512, JSON_BIGINT_AS_STRING);
    }

    if (!is_array($value) || (!empty($value) && (array_keys($value) !== range(0, count($value) - 1)))) {
        return $fail(lang('The value the box reads is not a list.'));
    }

    $value = (array) json_decode((string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR), true, 512, JSON_BIGINT_AS_STRING);

    if (count($value) > WS_FLOW_LOOP_ITEMS_MAX) {
        return $fail(lang(array('string' => 'The list holds {var:1} items; a loop goes through at most {var:2}.', 'vars' => array(count($value), WS_FLOW_LOOP_ITEMS_MAX))));
    }

    $json = (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);

    if (strlen($json) > WS_FLOW_LOOP_ITEMS_BYTES) {
        return $fail(lang(array('string' => 'The items of the list take more than {var:1} KB; they cannot be kept for the loop.', 'vars' => WS_FLOW_LOOP_ITEMS_BYTES / 1024)));
    }

    return array('ok' => true, 'items' => $value, 'json' => $json, 'error' => '');
}

/**
 * A value of an item as the boxes fill it in: a text or a number as it is,
 * true and false as 1 and 0, null as '', a list or an object as its JSON.
 * Pure.
 *
 * @param mixed $value
 * @return string
 */
function ws_flow_loop_value_text($value)
{
    if (is_bool($value)) {
        return $value ? '1' : '0';
    }

    if (is_float($value)) {
        return ws_flow_figure_text($value);
    }

    if (is_scalar($value)) {
        return (string) $value;
    }

    return ($value === null) ? '' : (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/**
 * What is wrong with a For each box's list as written, '' for nothing: it
 * is one value alone, read as it is, so it takes no "When empty, write"
 * text. Pure.
 *
 * @param string $list the box's list setting
 * @param string $name the box's name
 * @return string
 */
function ws_flow_loop_list_problem($list, $name)
{
    if (trim((string) $list) === '') {
        return lang(array('string' => 'The box {var:1} needs the list it goes through.', 'vars' => $name));
    }

    if (ws_step_value_has_fallback($list)) {
        return lang(array('string' => 'The list of {var:1} cannot have a “When empty, write” text: remove it, the list is read as it is.', 'vars' => $name));
    }

    if (!ws_step_value_single($list)) {
        return lang(array('string' => 'The box {var:1} reads its list from one value only, such as a webhook\'s answer.', 'vars' => $name));
    }

    return '';
}

/**
 * "Try this box" for a For each box or its End box, which run nothing:
 * the For each box reads its list from the values given (a chosen run's
 * and the value boxes') and tells how many items it holds or why it cannot
 * be read; the End box tells what it gathers. Never a refusal: the try of
 * these boxes does not fail. Null for another kind. Pure but for a row
 * start box's columns (the value's name).
 *
 * @param array $graph
 * @param array $node   the box
 * @param array $values box id => key => text, WS_STEP_TRIGGER for the start
 * @param bool  $chosen a run was chosen
 * @return array|null said, outcome
 */
function ws_flow_loop_try($graph, $node, $values, $chosen)
{
    $kind = (string) ($node['kind'] ?? '');
    $config = (array) ($node['config'] ?? array());
    $name = ws_flow_graph_box_name($graph, $node);

    if (($kind === 'for_each') && (ws_flow_loop_source_key($config) === 'count')) {
        $refused = ws_flow_loop_count_problem((string) ($config['count'] ?? ''), $name);

        if ($refused !== '') {
            return array('said' => $refused, 'outcome' => '');
        }

        $text = trim((string) $config['count']);

        if (preg_match(WS_STEP_VALUE_PATTERN, $text, $match) === 1) {
            $text = (string) ($values[ws_step_value_box($match)][$match[2]] ?? '');

            if ($text === '') {
                return array('said' => $chosen ? lang('The run chosen gave no value for the count.') : lang('Choose a run to read the count with the values it gave.'), 'outcome' => '');
            }
        }

        $list = ws_flow_loop_count_items($text);

        if (!$list['ok']) {
            return array('said' => $list['error'], 'outcome' => 'failed');
        }

        return array('said' => lang(array('string' => 'Repeats {var:1} time{suffix:1}.', 'vars' => count($list['items']), 'suffix' => (count($list['items']) === 1) ? '' : 's')), 'outcome' => 'each');
    }

    if ($kind === 'for_each') {
        $refused = ws_flow_loop_list_problem((string) ($config['list'] ?? ''), $name);

        if ($refused !== '') {
            return array('said' => $refused, 'outcome' => '');
        }

        preg_match(WS_STEP_VALUE_PATTERN, trim((string) $config['list']), $match);
        $given = $values[ws_step_value_box($match)][$match[2]] ?? null;
        $text = (string) $given;

        // An empty value read without a path is a list of no items, as the
        // run reads it (ws_flow_loop_items()).
        if (($given === null) || (($text === '') && ((string) ($config['path'] ?? '') !== ''))) {
            return array('said' => $chosen ? lang('The run chosen gave no value for the list.') : lang('Choose a run to read the list with the values it gave.'), 'outcome' => '');
        }

        $list = ws_flow_loop_items($text, (string) ($config['path'] ?? ''));

        if (!$list['ok']) {
            return array('said' => lang(array('string' => 'The list cannot be read: {var:1}', 'vars' => $list['error'])), 'outcome' => 'failed');
        }

        return array('said' => lang(array('string' => 'The list holds {var:1} item{suffix:1}.', 'vars' => count($list['items']), 'suffix' => (count($list['items']) === 1) ? '' : 's')), 'outcome' => 'each');
    }

    if ($kind !== 'for_each_end') {
        return null;
    }

    $loops = ws_flow_loops($graph);
    $loop = (string) ($config['for_each'] ?? '');

    if (!isset($loops[$loop])) {
        return array('said' => lang(array('string' => 'The box {var:1} ends no loop: choose the loop it ends.', 'vars' => $name)), 'outcome' => '');
    }

    $start = ws_flow_graph_node($graph, $loop);
    $loop_name = $start ? ws_flow_graph_box_name($graph, $start) : $loop;
    $collect = trim((string) ($config['collect'] ?? ''));

    if ($collect === '') {
        return array('said' => lang(array('string' => 'Counts the items of the loop of {var:1} done and failed; it gathers no value.', 'vars' => $loop_name)), 'outcome' => 'done');
    }

    if (ws_step_value_has_fallback($collect)) {
        return array('said' => lang(array('string' => 'The value {var:1} gathers cannot have a “When empty, write” text: remove it, the value is gathered as it is.', 'vars' => $name)), 'outcome' => '');
    }

    return array(
        'said'    => lang(array('string' => 'For each item of the loop of {var:1}, gathers {var:2} into its list and counts the items done and failed.', 'vars' => array($loop_name, ws_flow_condition_value_name($collect, $graph)))),
        'outcome' => 'done',
    );
}

/**
 * The values of a For each box inside its body at one pass: its place, the
 * item, and each field it names (a key the item does not have is ''). Pure.
 *
 * @param array  $config ws_flow_loop_normalize()
 * @param string $items  the items as the box kept them (JSON)
 * @param int    $pass   the item's place, from 1
 * @return array key => text
 */
function ws_flow_loop_item_values($config, $items, $pass)
{
    $list = json_decode((string) $items, true);
    $item = (is_array($list) && array_key_exists((int) $pass - 1, $list)) ? $list[(int) $pass - 1] : null;
    $out = array('index' => (string) (int) $pass, 'item' => ws_flow_loop_value_text($item));

    foreach ((array) ($config['fields'] ?? array()) as $field) {
        $out[(string) $field] = ws_flow_loop_value_text(is_array($item) ? ($item[$field] ?? null) : null);
    }

    return $out;
}

/**
 * The values the boxes of a run give a box at one pass: the boxes outside
 * the loops (pass 0) and those of the same item, later rows standing for
 * earlier ones, plus, inside a loop, the For each box's place, item and
 * fields at that pass (ws_flow_loop_item_values()) from the items it kept.
 * Pure.
 *
 * @param array   $graph   ws_flow_graph_normalize()
 * @param string  $node_id the box reading them
 * @param array[] $rows    settled steps: node_id, pass, status, outcome, result; in pass, id order
 * @param int     $pass    the box's pass, 0 outside a loop
 * @param string|null $loop the loop the box counts as in, null for the one whose body holds it
 * @return array ws_step_node_values()
 */
function ws_flow_loop_pass_values($graph, $node_id, $rows, $pass, $loop = null)
{
    $pass = (int) $pass;
    $values = ws_step_node_values($rows);

    if ($pass <= 0) {
        return $values;
    }

    $loop = ($loop === null) ? ws_flow_loop_of(ws_flow_loops($graph), (string) $node_id) : (string) $loop;
    $start = ($loop !== '') ? ws_flow_graph_node($graph, $loop) : null;

    foreach ((array) $rows as $row) {
        if ($start && ((string) $row['node_id'] === $loop) && ((int) ($row['pass'] ?? 0) === 0)) {
            $kept = json_decode((string) $row['result'], true)['data']['items'] ?? '';
            $values[$loop] = ws_flow_loop_item_values($start['config'], is_string($kept) ? $kept : '', $pass) + (array) ($values[$loop] ?? array());
        }
    }

    return $values;
}

/**
 * The values a box is tried with against a run (ws_flow_box_try()), as the
 * run view shows it: a box inside a loop at its last pass in that run, so
 * the For each box's place, item and fields are those of that item; a
 * value box read only inside a loop (ws_flow_loop_pure_of()) at the last
 * item its body reached, as its readers worked it out; any other box, or
 * one the run never reached, with every settled box, later rows standing
 * for earlier ones. Pure.
 *
 * @param array   $graph   ws_flow_graph_normalize()
 * @param string  $node_id the box tried
 * @param array[] $rows    the run's steps, oldest first
 * @return array ws_step_node_values()
 */
function ws_flow_loop_try_values($graph, $node_id, $rows)
{
    $pass = 0;
    $loops = ws_flow_loops($graph);
    $loop = ws_flow_loop_of($loops, (string) $node_id);
    $boxes = array((string) $node_id);

    // A value box has no row: its loop's body boxes tell the item reached.
    if (($loop === '') && !empty($loops)) {
        $loop = (string) (ws_flow_loop_pure_of(array_column((array) ($graph['nodes'] ?? array()), null, 'id'), $loops)[(string) $node_id] ?? '');
        $boxes = ($loop !== '') ? $loops[$loop]['body'] : array();
    }

    if ($loop !== '') {
        foreach ((array) $rows as $row) {
            if (in_array((string) $row['node_id'], $boxes, true)) {
                $pass = max($pass, (int) ($row['pass'] ?? 0));
            }
        }
    }

    // Pass 0 first, then the box's item, each oldest first, as the runner
    // reads them (ws_step_run_values()).
    $settled = array(0 => array(), 1 => array());

    foreach ((array) $rows as $row) {
        $row_pass = (int) ($row['pass'] ?? 0);

        if (ws_flow_step_settled((string) $row['status']) && (($pass === 0) || ($row_pass === 0) || ($row_pass === $pass))) {
            $settled[(($pass > 0) && ($row_pass === $pass)) ? 1 : 0][] = $row;
        }
    }

    return ws_flow_loop_pass_values($graph, $node_id, array_merge($settled[0], $settled[1]), $pass, $loop);
}

/**
 * The number of items a For each box went through, from its step's result.
 * Pure.
 *
 * @param string $result the step's result column
 * @return int
 */
function ws_flow_loop_count($result)
{
    $data = json_decode((string) $result, true)['data'] ?? null;

    return is_array($data) ? max(0, min(WS_FLOW_LOOP_ITEMS_MAX, (int) ($data['count'] ?? 0))) : 0;
}

/**
 * The boxes that come next in a run of a graph with loops, by box and pass.
 * Boxes outside the loops walk at pass 0 as ws_flow_walk() walks them, an
 * End box coming right after its For each box. The body of a For each box
 * done on each walks once per item, at the item's pass, as a graph of its
 * own whose start is the For each box: item 2 only once every box of item
 * 1 has settled, and so on. Until every item has settled the For each box
 * reads as still at work, so its End box waits; then the End box is ready.
 * A graph without loops walks exactly as ws_flow_walk(). Pure.
 *
 * @param array   $graph ws_flow_graph_normalize()
 * @param array[] $rows  node_id, pass, status, outcome, result; oldest first
 * @return array ready, skipped: lists of array(node id, pass)
 */
function ws_flow_loop_walk($graph, $rows)
{
    $loops = ws_flow_loops($graph);
    $out = array('ready' => array(), 'skipped' => array());
    $passes = array();

    foreach ((array) $rows as $row) {
        $passes[(int) ($row['pass'] ?? 0)][(string) $row['node_id']] = $row;
    }

    $outer_rows = array();
    $body = array();

    foreach ($loops as $loop) {
        $body += array_fill_keys($loop['body'], true);
    }

    foreach ($passes[0] ?? array() as $id => $row) {
        if (!isset($body[$id])) {
            $outer_rows[$id] = array('status' => (string) $row['status'], 'outcome' => (string) $row['outcome']);
        }
    }

    foreach ($loops as $id => $loop) {
        $start = $outer_rows[$id] ?? null;

        if (($start === null) || ($start['status'] !== 'done') || ($start['outcome'] !== 'each') || empty($loop['body'])) {
            continue;
        }

        $frame = ws_flow_loop_frame($graph, $id, $loop['body']);
        $count = ws_flow_loop_count($passes[0][$id]['result'] ?? '');
        $settled = true;

        for ($pass = 1; $pass <= $count; $pass++) {
            $states = array((string) $id => $start);

            foreach ($loop['body'] as $box) {
                if (isset($passes[$pass][$box])) {
                    $states[$box] = array('status' => (string) $passes[$pass][$box]['status'], 'outcome' => (string) $passes[$pass][$box]['outcome']);
                }
            }

            $walk = ws_flow_walk($frame, $states);

            foreach ($walk['ready'] as $box) {
                $out['ready'][] = array($box, $pass);
                $states[$box] = array('status' => 'ready', 'outcome' => '');
            }

            foreach ($walk['skipped'] as $box) {
                $out['skipped'][] = array($box, $pass);
                $states[$box] = array('status' => 'skipped', 'outcome' => '');
            }

            foreach ($loop['body'] as $box) {
                if (!isset($states[$box]) || !ws_flow_step_settled($states[$box]['status'])) {
                    $settled = false;
                    break 2;
                }
            }
        }

        // Its End box waits while an item is still on its way.
        if (!$settled) {
            $outer_rows[$id] = array('status' => 'running', 'outcome' => '');
        }
    }

    // The boxes an arrow leads back over, at the passes after the first
    // (flow_returns.php).
    if (function_exists('ws_flow_return_walk')) {
        $back = ws_flow_return_walk($graph, $passes, $outer_rows);
        $outer_rows = $back['outer'];
        $out['ready'] = array_merge($out['ready'], $back['ready']);
        $out['skipped'] = array_merge($out['skipped'], $back['skipped']);
    }

    $walk = ws_flow_walk(ws_flow_loop_outer($graph, $loops, $body), $outer_rows);

    foreach ($walk['ready'] as $box) {
        $out['ready'][] = array($box, 0);
    }

    foreach ($walk['skipped'] as $box) {
        $out['skipped'][] = array($box, 0);
    }

    return $out;
}

/**
 * The graph one item of a loop walks: the For each box as its start and the
 * body, with the arrows between them. Pure.
 *
 * @param array    $graph
 * @param string   $id   the For each box
 * @param string[] $body
 * @return array
 */
function ws_flow_loop_frame($graph, $id, $body)
{
    $in = array_fill_keys($body, true);
    $frame = array('nodes' => array(), 'edges' => array());

    foreach ((array) $graph['nodes'] as $node) {
        if (isset($in[(string) $node['id']]) || ((string) $node['id'] === (string) $id)) {
            $frame['nodes'][] = $node;
        }
    }

    foreach ((array) $graph['edges'] as $edge) {
        if (isset($in[(string) $edge['to']]) && (isset($in[(string) $edge['from']]) || ((string) $edge['from'] === (string) $id))) {
            $frame['edges'][] = $edge;
        }
    }

    return $frame;
}

/**
 * The graph the boxes outside the loops walk: the bodies taken out, each End
 * box coming after its For each box on each. Pure.
 *
 * @param array $graph
 * @param array $loops ws_flow_loops()
 * @param array $body  node id => true for every box of a body
 * @return array
 */
function ws_flow_loop_outer($graph, $loops, $body)
{
    if (empty($loops)) {
        return $graph;
    }

    $outer = array('nodes' => array(), 'edges' => array());

    foreach ((array) $graph['nodes'] as $node) {
        if (!isset($body[(string) $node['id']])) {
            $outer['nodes'][] = $node;
        }
    }

    foreach ((array) $graph['edges'] as $edge) {
        if (!isset($body[(string) $edge['from']]) && !isset($body[(string) $edge['to']])) {
            $outer['edges'][] = $edge;
        }
    }

    foreach ($loops as $id => $loop) {
        if ($loop['end'] !== '') {
            $outer['edges'][] = array('from' => (string) $id, 'to' => $loop['end'], 'on' => 'each');
        }
    }

    return $outer;
}

/**
 * The boxes skipped behind a box of a run at one pass, as
 * ws_flow_skipped_behind() finds them, read the way the walk wrote them: at
 * pass 0 on the graph outside the loops, where a For each box leads to its
 * End box (ws_flow_loop_outer()), so a For each box tried again, or a box
 * before it, takes back its End box and what follows it; inside a body on
 * that item's rows alone. A box an arrow leads back over, at a pass after
 * the first, takes back the rest of its pass and, when the box the arrow
 * leaves is the box itself or skipped behind it, the boxes skipped after
 * that one too, which are kept at pass 0. Pure.
 *
 * @param array   $graph   ws_flow_graph_normalize()
 * @param array[] $rows    the run's steps: node_id, pass, status, outcome; oldest first
 * @param string  $node_id the box tried again or skipped
 * @param int     $pass    its pass
 * @return array[] lists of array(node id, pass), as ws_flow_loop_walk() gives them
 */
function ws_flow_loop_skipped_behind($graph, $rows, $node_id, $pass)
{
    $pass = (int) $pass;
    $loops = ws_flow_loops($graph);

    $walked = $graph;

    if (($pass === 0) && !empty($loops)) {
        $body = array();

        foreach ($loops as $loop) {
            $body += array_fill_keys($loop['body'], true);
        }

        $walked = ws_flow_loop_outer($graph, $loops, $body);
    }

    $same = array_filter((array) $rows, function ($row) use ($pass) {
        return (int) ($row['pass'] ?? 0) === $pass;
    });

    $boxes = ws_flow_skipped_behind($walked, ws_flow_step_states($same), (string) $node_id);
    $out = array();

    foreach ($boxes as $box) {
        $out[] = array($box, $pass);
    }

    if (($pass === 0) || !function_exists('ws_flow_returns_walked')) {
        return $out;
    }

    foreach (ws_flow_returns_walked($graph) as $return) {
        if (!in_array((string) $node_id, $return['boxes'], true)
            || (($return['from'] !== (string) $node_id) && !in_array($return['from'], $boxes, true))) {
            continue;
        }

        // A returned box may come after the one the arrow leaves; its row at
        // pass 0 is of the first pass, which has settled and stays.
        foreach (ws_flow_loop_skipped_behind($graph, $rows, $return['from'], 0) as $box) {
            if (!in_array($box[0], $return['boxes'], true)) {
                $out[] = $box;
            }
        }
    }

    return $out;
}

/**
 * How a run of a graph with loops stands, as ws_flow_run_state() says it: a
 * box of a body that failed fails its item, not the run (its End box counts
 * it), so only a failed box outside the loops fails the run. Pure.
 *
 * @param array   $graph
 * @param array[] $rows node_id, pass, status, outcome, result
 * @return string running | waiting | done | failed
 */
function ws_flow_loop_run_state($graph, $rows)
{
    // A box an arrow leads back over fails the run at any pass.
    $body = array();

    foreach (ws_flow_loops($graph) as $loop) {
        $body += array_fill_keys($loop['body'], true);
    }

    $waiting = false;
    $failed = false;

    foreach ((array) $rows as $row) {
        $status = (string) $row['status'];

        if (($status === 'ready') || ($status === 'running')) {
            return 'running';
        }

        $waiting = $waiting || ($status === 'waiting');
        $failed = $failed || (($status === 'failed') && (((int) ($row['pass'] ?? 0) === 0) || !isset($body[(string) $row['node_id']])));
    }

    $walk = ws_flow_loop_walk($graph, $rows);

    if (!empty($walk['ready']) || !empty($walk['skipped'])) {
        return 'running';
    }

    if ($waiting) {
        return 'waiting';
    }

    return $failed ? 'failed' : 'done';
}

/**
 * What an End box gives: the items gone through, those whose boxes all
 * ended well (done) and those with a box that failed (failed), and list,
 * the JSON array of the gathered value of each item (null where the box
 * gave none). The list keeps whole items up to WS_FLOW_LOOP_LIST_BYTES; kept
 * says how many fit. Pure.
 *
 * @param array    $loop    ws_flow_loops() entry
 * @param int      $count   the items gone through
 * @param array[]  $rows    the run's steps: node_id, pass, status, outcome, result
 * @param string   $collect the gathered value ('' for none): {{node.<id>.<field>}}
 * @return array count, done, failed, list, kept
 */
function ws_flow_loop_end_outputs($loop, $count, $rows, $collect)
{
    $body = array_fill_keys($loop['body'], true);
    $failed = array();
    $values = array();
    $box = '';
    $field = '';

    if (preg_match(WS_STEP_VALUE_PATTERN, (string) $collect, $match) === 1) {
        $box = (string) $match[1];
        $field = (string) $match[2];
    }

    foreach ((array) $rows as $row) {
        $pass = (int) ($row['pass'] ?? 0);

        if (($pass < 1) || ($pass > $count) || !isset($body[(string) $row['node_id']])) {
            continue;
        }

        if ((string) $row['status'] === 'failed') {
            $failed[$pass] = true;
        }

        if (((string) $row['node_id'] === $box) && ($field !== '')) {
            $result = json_decode((string) ($row['result'] ?? ''), true);
            $data = is_array($result['data'] ?? null) ? $result['data'] : array();

            if (in_array($field, array('text', 'outcome', 'status'), true)) {
                $values[$pass] = ($field === 'text') ? ws_flow_result_text($row['result'] ?? '') : (string) $row[$field];
            } elseif (isset($data[$field]) && is_scalar($data[$field])) {
                $values[$pass] = $data[$field];
            }
        }
    }

    $list = array();
    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR;
    $json = '[]';

    if ($box !== '') {
        for ($pass = 1; $pass <= $count; $pass++) {
            $list[] = $values[$pass] ?? null;
            $next = (string) json_encode($list, $flags);

            if (strlen($next) > WS_FLOW_LOOP_LIST_BYTES) {
                array_pop($list);
                break;
            }

            $json = $next;
        }
    }

    return array(
        'count'  => (int) $count,
        'done'   => (int) $count - count($failed),
        'failed' => count($failed),
        'list'   => $json,
        'kept'   => count($list),
    );
}

/**
 * Why a box inside a loop may not open a task, ask for an approval or send
 * an e-mail: the run's boxes inside loops did so WS_FLOW_LOOP_EFFECTS_MAX
 * times already; '' when it may. Pure.
 *
 * @param int $opened how many such boxes inside loops began their work
 * @return string
 */
function ws_flow_loop_effects_refusal($opened)
{
    if ((int) $opened < WS_FLOW_LOOP_EFFECTS_MAX) {
        return '';
    }

    return lang(array('string' => 'The boxes inside loops opened {var:1} tasks, approvals, e-mails or posts in this run, its limit; this one was not opened.', 'vars' => WS_FLOW_LOOP_EFFECTS_MAX));
}

/* ---------------------------------------------------------------------------
   Carrying out the two boxes
   --------------------------------------------------------------------------- */

/**
 * A For each box: reads its list, with the owner's rights now, from the
 * values the run has so far, and keeps its items for its body. A value that
 * is no list, or a list over WS_FLOW_LOOP_ITEMS_MAX items, fails the box
 * with the reason (on failed when an arrow leaves on it); nothing is cut.
 *
 * @param array $run
 * @param array $step  ws_flow_run_steps row, running
 * @param array $node  the box
 * @param array $owner the flow's owner, on the staff
 */
function ws_flow_loop_start_run($run, $step, $node, $owner)
{
    $graph = ws_flow_run_graph($run);
    $values = ws_step_run_values($run, $graph, $owner, ws_flow_run_context($run), $step);
    $count = ws_flow_loop_source_key($node['config']) === 'count';
    $source = trim((string) ($count ? ($node['config']['count'] ?? '') : $node['config']['list']));
    $text = ($count && (preg_match(WS_STEP_VALUE_PATTERN, $source) !== 1)) ? $source : null;

    if (preg_match(WS_STEP_VALUE_PATTERN, $source, $match) === 1) {
        $text = $values[ws_step_value_box($match)][$match[2]] ?? null;
    }

    $list = $count ? ws_flow_loop_count_items($text) : ws_flow_loop_items($text, (string) $node['config']['path']);

    if (!$list['ok']) {
        $routed = ws_flow_outcome_routed($graph, $node['id'], 'failed', false);
        ws_flow_step_settle($step, 'running', $routed ? 'done' : 'failed', 'failed', $list['error']);
        return;
    }

    $said = $count ? lang(array('string' => 'Repeats {var:1} time{suffix:1}.', 'vars' => count($list['items']), 'suffix' => (count($list['items']) === 1) ? '' : 's'))
        : lang(array('string' => 'The list holds {var:1} item{suffix:1}.', 'vars' => count($list['items']), 'suffix' => (count($list['items']) === 1) ? '' : 's'));

    ws_flow_step_settle($step, 'running', 'done', 'each', $said, array('count' => count($list['items']), 'items' => $list['json']));
}

/**
 * An End box: counts what the items of its loop gave and gathers its value
 * of each into the list.
 *
 * @param array $run
 * @param array $step ws_flow_run_steps row, running
 * @param array $node the box
 */
function ws_flow_loop_end_run($run, $step, $node)
{
    $graph = ws_flow_run_graph($run);
    $loops = ws_flow_loops($graph);
    $start = (string) $node['config']['for_each'];
    $rows = ws_flow_run_steps($run['id']);
    $count = 0;

    foreach ($rows as $row) {
        if (((string) $row['node_id'] === $start) && ((int) $row['pass'] === 0)) {
            $count = ws_flow_loop_count($row['result']);
        }
    }

    $out = ws_flow_loop_end_outputs($loops[$start] ?? array('body' => array()), $count, $rows, (string) $node['config']['collect']);
    $text = lang(array('string' => 'Went through {var:1} item{suffix:1}: {var:2} done, {var:3} failed.', 'vars' => array($out['count'], $out['done'], $out['failed']), 'suffix' => ((int) $out['count'] === 1) ? '' : 's'));

    if (((string) $node['config']['collect'] !== '') && ($out['kept'] < $out['count'])) {
        $text .= ' ' . lang(array('string' => 'The list keeps the first {var:1} values: the rest pass {var:2} KB.', 'vars' => array($out['kept'], WS_FLOW_LOOP_LIST_BYTES / 1024)));
    }

    unset($out['kept']);

    ws_flow_step_settle($step, 'running', 'done', 'done', $text, $out);
}

/**
 * Whether a box inside a loop may still open a task, ask for an approval
 * or send an e-mail in this run: the boxes inside loops that began such
 * work (their effect written), this one left out, under
 * WS_FLOW_LOOP_EFFECTS_MAX. '' when it may, else why not.
 *
 * @param array $run
 * @param array $step ws_flow_run_steps row
 * @param array $node the box
 * @return string
 */
function ws_flow_loop_effects_check($run, $step, $node)
{
    if (((int) ($step['pass'] ?? 0) === 0) || !in_array((string) $node['kind'], ws_flow_loop_effect_kinds(), true)) {
        return '';
    }

    $ids = array();

    foreach ((array) ws_flow_run_graph($run)['nodes'] as $other) {
        if (in_array((string) $other['kind'], ws_flow_loop_effect_kinds(), true)) {
            $ids[] = "'" . e((string) $other['id']) . "'";
        }
    }

    return ws_flow_loop_effects_refusal((int) db_value("SELECT COUNT(*) FROM ws_flow_run_steps
        WHERE run_id = '" . (int) $run['id'] . "' AND pass > 0 AND id <> '" . (int) $step['id'] . "' AND effect <> ''
        AND node_id IN (" . implode(',', $ids) . ")"));
}
