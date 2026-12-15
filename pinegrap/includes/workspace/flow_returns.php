<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - arrows that lead back. A return arrow (an arrow with back =
 * the most times it is taken, 1 to WS_FLOW_BACK_MAX) leads from a box to a
 * box before it. The boxes between its ends (the returned boxes) run again,
 * each pass at pass = the number of returns so far (1, 2, ...), as a For
 * each body runs per item; the boxes outside keep pass 0. A pass starts
 * once every returned box of the pass before it has settled and the box the
 * arrow leaves ended on its outcome; after the last return the arrow is not
 * taken and the box's other arrows go on, from its last pass.
 *
 * The returned boxes are those reached from the arrow's end without going
 * on from its start: only that box leads out of them, and only the end box
 * is entered from outside. Return arrows and For each loops do not share
 * boxes, so a step's pass belongs to one of the two.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The most times one return arrow is taken in a run.
define('WS_FLOW_BACK_MAX', 50);

// The id of the start of a pass's walk: no box id can take it
// (ws_flow_node_id_valid()).
define('WS_FLOW_BACK_START', '#back');

/**
 * The return arrows of a graph, each with the boxes it returns over. An
 * arrow whose end does not lead to its start is listed with no boxes. Pure.
 *
 * @param array $graph ws_flow_graph_normalize()
 * @return array[] edge (its place in edges), from, to, on, times, boxes (node ids, the end first)
 */
function ws_flow_returns($graph)
{
    $next = array();
    $out = array();

    foreach ((array) ($graph['edges'] ?? array()) as $edge) {
        if (!isset($edge['back'])) {
            $next[(string) $edge['from']][] = (string) $edge['to'];
        }
    }

    foreach ((array) ($graph['edges'] ?? array()) as $index => $edge) {
        if (!isset($edge['back'])) {
            continue;
        }

        $from = (string) $edge['from'];
        $to = (string) $edge['to'];
        $boxes = array($to => true);
        $queue = ($to !== $from) ? array($to) : array();

        // The box the arrow leaves is reached, never gone on from.
        while (!empty($queue)) {
            foreach ($next[array_shift($queue)] ?? array() as $box) {
                if (!isset($boxes[$box])) {
                    $boxes[$box] = true;

                    if ($box !== $from) {
                        $queue[] = $box;
                    }
                }
            }
        }

        $out[] = array(
            'edge'  => $index,
            'from'  => $from,
            'to'    => $to,
            'on'    => (string) $edge['on'],
            'times' => ws_flow_edge_back($edge),
            'boxes' => isset($boxes[$from]) ? array_keys($boxes) : array(),
        );
    }

    return $out;
}

/**
 * What stops the return arrows of a graph from being published (code
 * bad_return): a count of times not from 1 to WS_FLOW_BACK_MAX; an arrow
 * whose end does not lead to its start; two arrows over the same boxes; an
 * arrow over boxes of a For each loop; an arrow from outside into a
 * returned box but the arrow's end. Pure.
 *
 * @param array $graph ws_flow_graph_normalize()
 * @param array $nodes node id => box (the first box of each id)
 * @param array $names ws_flow_box_names()
 * @return array[] ws_flow_problem()
 */
function ws_flow_return_problems($graph, $nodes, $names)
{
    $problems = array();
    $held = array();
    $loop_boxes = array();
    $name = function ($id) use ($names) {
        return $names[(string) $id] ?? (string) $id;
    };

    foreach ((function_exists('ws_flow_loops') ? ws_flow_loops($graph) : array()) as $id => $loop) {
        foreach (array_merge(array((string) $id, (string) $loop['end']), $loop['body']) as $box) {
            if ($box !== '') {
                $loop_boxes[$box] = (string) $id;
            }
        }
    }

    foreach (ws_flow_returns($graph) as $return) {
        $from = $return['from'];
        $to = $return['to'];

        // An arrow joining boxes that are not there is bad_edge already.
        if (!isset($nodes[$from], $nodes[$to]) || ($from === $to)) {
            continue;
        }

        $vars = array($name($from), $name($to));

        if (($return['times'] < 1) || ($return['times'] > WS_FLOW_BACK_MAX)) {
            $problems[] = ws_flow_problem('bad_return', $from, $return['edge'], lang(array('string' => 'The arrow from {var:1} back to {var:2} needs how many times at most it leads back, from 1 to {var:3}.', 'vars' => array($vars[0], $vars[1], WS_FLOW_BACK_MAX))));
        }

        if (empty($return['boxes'])) {
            $problems[] = ws_flow_problem('bad_return', $from, $return['edge'], lang(array('string' => 'The arrow from {var:1} to {var:2} is set to lead back, but {var:2} does not come before {var:1}.', 'vars' => $vars)));
            continue;
        }

        $boxes = array_fill_keys($return['boxes'], true);
        if (!empty(array_intersect_key($boxes, $held))) {
            $problems[] = ws_flow_problem('bad_return', $from, $return['edge'], lang(array('string' => 'The arrow from {var:1} back to {var:2} goes over boxes another arrow already leads back over; one arrow may lead back over a box.', 'vars' => $vars)));
            continue;
        }

        $held += $boxes;
        $loops = array_values(array_unique(array_intersect_key($loop_boxes, $boxes)));

        if (!empty($loops)) {
            $problems[] = ws_flow_problem('bad_return', $from, $return['edge'], lang(array('string' => 'The arrow from {var:1} back to {var:2} goes over boxes of the loop of {var:3}; an arrow may lead back only outside a For each loop.', 'vars' => array($vars[0], $vars[1], $name($loops[0])))));
        }

        foreach ((array) $graph['edges'] as $index => $edge) {
            $into = (string) $edge['to'];

            if (isset($boxes[$into]) && ($into !== $to) && !isset($boxes[(string) $edge['from']]) && isset($nodes[(string) $edge['from']])) {
                $problems[] = ws_flow_problem('bad_return', $into, $index, lang(array('string' => 'The arrow back to {var:1} runs {var:2} again, so no arrow from outside may lead into {var:2}; lead it into {var:1}.', 'vars' => array($vars[1], $name($into)))));
            }
        }
    }

    return $problems;
}

/**
 * The return arrows a run walks: those of a graph that may be published,
 * with their boxes. Pure.
 *
 * @param array $graph ws_flow_graph_normalize()
 * @return array[] ws_flow_returns() entries
 */
function ws_flow_returns_walked($graph)
{
    $nodes = array();
    $taken = array();
    $out = array();

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        $nodes[(string) $node['id']] = true;
    }

    foreach (ws_flow_returns($graph) as $return) {
        if (empty($return['boxes']) || ($return['times'] < 1) || !isset($nodes[$return['from']], $nodes[$return['to']])) {
            continue;
        }

        $boxes = array_fill_keys($return['boxes'], true);

        if (!empty(array_intersect_key($boxes, $taken))) {
            continue;
        }

        $taken += $boxes;
        $return['times'] = min(WS_FLOW_BACK_MAX, $return['times']);
        $out[] = $return;
    }

    return $out;
}

/**
 * The graph one pass of a return arrow walks: its boxes with the arrows
 * between them, and a start leading into the arrow's end. Pure.
 *
 * @param array $graph
 * @param array $return ws_flow_returns() entry
 * @return array
 */
function ws_flow_return_frame($graph, $return)
{
    $in = array_fill_keys($return['boxes'], true);
    $frame = array('nodes' => array(), 'edges' => array(array('from' => WS_FLOW_BACK_START, 'to' => $return['to'], 'on' => 'always')));

    foreach ((array) $graph['nodes'] as $node) {
        if (isset($in[(string) $node['id']])) {
            $frame['nodes'][] = $node;
        }
    }

    foreach ((array) $graph['edges'] as $edge) {
        if (isset($in[(string) $edge['from']], $in[(string) $edge['to']]) && !isset($edge['back'])) {
            $frame['edges'][] = $edge;
        }
    }

    return $frame;
}

/**
 * The passes of each return arrow of a run, walked on: the boxes ready or
 * skipped at a pass after the first, and how each returned box reads to
 * the walk of pass 0. A box of a pass still on its way, or that leads back
 * again, reads as running there, so the boxes after it wait; once the
 * arrow is done, each returned box reads as it ended in its last pass.
 * Pass 0 itself is walked with the rest of the graph. Pure.
 *
 * @param array   $graph  ws_flow_graph_normalize()
 * @param array   $passes pass => node id => row (status, outcome)
 * @param array   $outer  node id => status, outcome: the pass 0 states
 * @return array ready, skipped (lists of array(node id, pass)), outer (the pass 0 states, changed)
 */
function ws_flow_return_walk($graph, $passes, $outer)
{
    $out = array('ready' => array(), 'skipped' => array(), 'outer' => $outer);

    foreach (ws_flow_returns_walked($graph) as $return) {
        $frame = null;
        $from = $return['from'];

        for ($pass = 0; $pass <= $return['times']; $pass++) {
            $states = array();

            foreach ($return['boxes'] as $box) {
                $row = ($pass === 0) ? ($outer[$box] ?? null) : ($passes[$pass][$box] ?? null);

                if ($row !== null) {
                    $states[$box] = array('status' => (string) $row['status'], 'outcome' => (string) $row['outcome']);
                }
            }

            if ($pass > 0) {
                $frame = $frame ?? ws_flow_return_frame($graph, $return);
                $walk = ws_flow_walk($frame, $states + array(WS_FLOW_BACK_START => array('status' => 'done', 'outcome' => 'next')));

                foreach ($walk['ready'] as $box) {
                    $out['ready'][] = array($box, $pass);
                    $states[$box] = array('status' => 'ready', 'outcome' => '');
                }

                foreach ($walk['skipped'] as $box) {
                    $out['skipped'][] = array($box, $pass);
                    $states[$box] = array('status' => 'skipped', 'outcome' => '');
                }
            }

            $settled = true;

            foreach ($return['boxes'] as $box) {
                if (!isset($states[$box]) || !ws_flow_step_settled($states[$box]['status'])) {
                    $settled = false;
                    break;
                }
            }

            $back = $settled && ($pass < $return['times']) && ($states[$from]['status'] === 'done') && ws_flow_edge_takes($return['on'], $states[$from]['outcome']);

            if (!$settled || $back) {
                // The box leading out waits for the pass, or for the next.
                if (isset($out['outer'][$from]) || $back) {
                    $out['outer'][$from] = array('status' => 'running', 'outcome' => '');
                }

                if (!$settled) {
                    break;
                }

                continue;
            }

            // Done: each returned box as its last pass left it.
            foreach ($states as $box => $state) {
                $out['outer'][$box] = $state;
            }

            break;
        }
    }

    return $out;
}

/**
 * Which box of a run a box at a pass reads the values of: of a returned
 * box, its row at the latest pass up to the reader's own when the reader is
 * returned over by the same arrow, else its latest; of another box, pass 0
 * and the reader's own pass (a For each item). The rows keep their order,
 * later rows standing for earlier ones in ws_step_node_values(). Pure.
 *
 * @param array   $graph   ws_flow_graph_normalize()
 * @param string  $node_id the box reading
 * @param array[] $rows    node_id, pass, ...; in pass, id order
 * @param int     $pass    the reader's pass
 * @return array[]
 */
function ws_flow_return_value_rows($graph, $node_id, $rows, $pass)
{
    $returned = array();
    $own = -1;

    foreach (ws_flow_returns_walked($graph) as $index => $return) {
        foreach ($return['boxes'] as $box) {
            $returned[$box] = $index;
        }
    }

    if (isset($returned[(string) $node_id])) {
        $own = $returned[(string) $node_id];
    }

    $pass = (int) $pass;

    return array_values(array_filter((array) $rows, function ($row) use ($returned, $own, $pass) {
        $row_pass = (int) ($row['pass'] ?? 0);
        $box = (string) $row['node_id'];

        if (!isset($returned[$box])) {
            return ($row_pass === 0) || ($row_pass === $pass);
        }

        return ($returned[$box] !== $own) || ($row_pass <= $pass);
    }));
}
