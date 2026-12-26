<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the flows that name a person: who gets a flow's task, who
 * approves, who is told or gets a digest. Read when an account is about to be
 * disabled or deleted (includes/fn/user_left_behind.php), so whoever does it
 * knows whose flows still send work there. Nothing is changed or taken over.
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
 * The people a flow's boxes name one by one. A role, a department, a variable
 * or the person an event names is nobody in particular; the ones a task falls
 * back on when its event names nobody are named. Pure.
 *
 * @param mixed $graph a version's graph, decoded
 * @return int[]
 */
function ws_flow_graph_people($graph)
{
    $people = array();

    foreach ((array) (is_array($graph) ? ($graph['nodes'] ?? array()) : array()) as $node) {
        $kind = (string) ($node['kind'] ?? '');
        $config = is_array($node['config'] ?? null) ? $node['config'] : array();
        $keys = array_keys(ws_flow_template_setting_keys()[$kind] ?? array(), 'person', true);

        if (($kind === 'task') && ((string) ($config['assign'] ?? '') === 'event_person')) {
            $keys[] = 'fallback';
        }

        foreach ($keys as $key) {
            foreach (is_array($config[$key] ?? null) ? $config[$key] : array() as $user_id) {
                if ((int) $user_id > 0) {
                    $people[(int) $user_id] = (int) $user_id;
                }
            }
        }
    }

    return array_values($people);
}

/**
 * The running flows of other people whose version in use names the person. A
 * draft, a paused flow and an older version send nobody work.
 *
 * @param int $user_id
 * @return array[] ws_flows rows: id, owner_id, channel_id, name, status
 */
function ws_flows_naming($user_id)
{
    $user_id = (int) $user_id;

    if (($user_id <= 0) || !ws_flows_ready()) {
        return array();
    }

    // The number standing in a graph at all, before the graphs are decoded.
    $rows = (array) db_items("SELECT f.id, f.owner_id, f.channel_id, f.name, f.status, v.graph
        FROM ws_flows f INNER JOIN ws_flow_versions v ON v.id = f.version_id
        WHERE f.status = 'live' AND f.owner_id <> '" . $user_id . "' AND v.graph LIKE '%" . $user_id . "%'
        ORDER BY f.name, f.id");
    $out = array();

    foreach ($rows as $row) {
        if (in_array($user_id, ws_flow_graph_people(json_decode((string) $row['graph'], true)), true)) {
            unset($row['graph']);
            $out[] = $row;
        }
    }

    return $out;
}
