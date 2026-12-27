<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the line a channel is given when a scheduled action ran
 * (ws_scheduled_report()), as it is read: “Scheduled action “name” was
 * skipped: what its steps said”. Those words name the records of its
 * conditions and steps, so they are told to a person who may see all of them
 * and to an application with the scopes that read them (flow_scopes.php);
 * else, or where the action can no longer be told for sure, the line ends
 * after how it went. The action's name is its owner's and stays.
 *
 * Loaded by ws_rows_as_read() and the API's message lists.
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
 * What stands before and after the action's name in such a line, in every
 * language the product ships and in the site's own: a line keeps the words
 * of the language it was written in.
 *
 * @return array[] before, after
 */
function ws_scheduled_line_forms()
{
    static $forms = null;

    if ($forms === null) {
        $forms = array();

        foreach (array(
            lang('Scheduled action “{var:1}” ran: {var:2}'),
            lang('Scheduled action “{var:1}” was skipped: {var:2}'),
            lang('Scheduled action “{var:1}” failed: {var:2}'),
            'Scheduled action “{var:1}” ran: {var:2}',
            'Scheduled action “{var:1}” was skipped: {var:2}',
            'Scheduled action “{var:1}” failed: {var:2}',
            'Geplante Aktion „{var:1}“ wurde ausgeführt: {var:2}',
            'Geplante Aktion „{var:1}“ wurde übersprungen: {var:2}',
            'Geplante Aktion „{var:1}“ ist fehlgeschlagen: {var:2}',
            'La acción programada “{var:1}” se ejecutó: {var:2}',
            'La acción programada “{var:1}” se omitió: {var:2}',
            'La acción programada “{var:1}” falló: {var:2}',
            'L’action planifiée « {var:1} » s’est exécutée : {var:2}',
            'L’action planifiée « {var:1} » a été ignorée : {var:2}',
            'L’action planifiée « {var:1} » a échoué : {var:2}',
            '“{var:1}” programlanmış işlemi çalıştı: {var:2}',
            '“{var:1}” programlanmış işlemi atlandı: {var:2}',
            '“{var:1}” programlanmış işlemi başarısız oldu: {var:2}',
        ) as $form) {
            if (preg_match('/^(.*)\{var:1\}(.+)\{var:2\}/su', $form, $parts)) {
                $forms[$form] = array($parts[1], $parts[2]);
            }
        }
    }

    return $forms;
}

/**
 * The action a line tells of, and the line without what its steps said. A
 * name that holds the words after it is cut at the first of them: no action
 * has the name left, so its line is held.
 *
 * @param string $text
 * @return array|null name, said; null for any other line
 */
function ws_scheduled_line_parts($text)
{
    $found = null;

    foreach (ws_scheduled_line_forms() as $form) {
        list($before, $after) = $form;

        if (($before !== '') && (strpos($text, $before) !== 0)) {
            continue;
        }

        $at = strpos($text, $after, strlen($before));

        if (($at !== false) && (($found === null) || ($at < $found[0]))) {
            $found = array($at, array(
                'name' => substr($text, strlen($before), $at - strlen($before)),
                'said' => preg_replace('/[\s:\x{A0}\x{202F}]+$/u', '', substr($text, 0, $at) . $after) . '.',
            ));
        }
    }

    return $found[1] ?? null;
}

/**
 * The rows of messages with the lines of scheduled actions as this reader is
 * given them. The actions, the flows that carry them out and the records
 * they name are read once for all the lines.
 *
 * @param array         $viewer
 * @param array[]       $rows   ws_messages rows, or parts of them with their id
 * @param string[]|null $scopes ws_change_reader_scopes()
 * @return array[]
 */
function ws_scheduled_lines_as_read($viewer, $rows, $scopes)
{
    $lines = array();
    $partial = array();

    foreach ($rows as $key => $row) {
        $parts = (!isset($row['kind']) || ((string) $row['kind'] === 'system')) ? ws_scheduled_line_parts((string) ($row['body'] ?? '')) : null;

        if ($parts !== null) {
            $lines[$key] = $parts;

            if (!isset($row['kind'], $row['channel_id'], $row['created_at'])) {
                $partial[(int) ($row['id'] ?? 0)] = array();
            }
        }
    }

    if (!$lines) {
        return $rows;
    }

    foreach ($partial ? (array) db_items("SELECT id, kind, channel_id, created_at FROM ws_messages WHERE id IN (" . implode(',', array_keys($partial)) . ")") : array() as $row) {
        $partial[(int) $row['id']] = $row;
    }

    $channels = array();

    foreach ($lines as $key => $parts) {
        $message = $rows[$key] + ($partial[(int) ($rows[$key]['id'] ?? 0)] ?? array());

        // A person may write such words.
        if (isset($message['kind']) && ((string) $message['kind'] !== 'system')) {
            unset($lines[$key]);
            continue;
        }

        $channel = (int) ($message['channel_id'] ?? 0);
        $lines[$key] += array('channel' => $channel, 'at' => (int) ($message['created_at'] ?? 0));
        $channels[$channel] = $channel;
    }

    if (!$lines) {
        return $rows;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_scopes.php');
    $actions = ws_scheduled_line_verdicts($viewer, ws_scheduled_line_actions(array_column($lines, 'name'), $channels, min(array_column($lines, 'at'))), $scopes);

    foreach ($lines as $key => $line) {
        if (!ws_scheduled_line_read($line, $actions)) {
            $rows[$key] = array('body' => $line['said']) + $rows[$key];
            unset($lines[$key]);
        }
    }

    // A channel is named to those who may open it.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_names.php');
    $ids = array_map(function ($line) use ($actions) {
        return array_merge(array(), ...array_map(function ($action) use ($line) {
            return (($action['name'] === $line['name']) && ($action['channel'] === $line['channel'])) ? ws_channel_ids_in($action['graph']) : array();
        }, $actions));
    }, $lines);
    $held = ws_channel_names_held($viewer, array_map(function ($row) {
        return (string) $row['body'];
    }, array_intersect_key($rows, $lines)), array_merge(array(), ...array_values($ids)));

    foreach ($lines as $key => $line) {
        $rows[$key] = array('body' => ws_channel_names_read($rows[$key]['body'], $held, $ids[$key]) ?? $line['said']) + $rows[$key];
    }

    return $rows;
}

/**
 * The scheduled actions the lines of these channels may tell of: the ones of
 * these names, each with the graph of its steps, and the ones changed since
 * the oldest line, which may have had such a name then.
 *
 * @param string[] $names
 * @param int[]    $channels
 * @param int      $oldest   when the oldest line was written
 * @return array[] name, channel, made, since (every line after it tells of the graph), graph (null where it cannot be told)
 */
function ws_scheduled_line_actions($names, $channels, $oldest)
{
    $rows = (array) db_items("SELECT id, name, channel_id, rules, action, then_action, follow, created_at, updated_at, flow_id FROM ws_scheduled_actions
        WHERE channel_id IN (" . implode(',', array_map('intval', $channels)) . ") AND kind = 'action'
            AND (name IN ('" . implode("','", array_map('e', array_unique($names))) . "') OR updated_at > '" . ((int) $oldest - WS_SCHEDULED_LOCK) . "')");
    $flows = implode(',', array_filter(array_map('intval', array_column($rows, 'flow_id'))));
    $versions = array();

    // A run keeps the version it began with: the last to end on another one
    // is found with the version in use.
    foreach (($flows !== '') ? (array) db_items("SELECT f.id AS flow_id, v.n, v.graph, v.published_at,
            (SELECT MAX(r.finished_at) FROM ws_flow_runs r WHERE r.flow_id = f.id AND r.version_id <> f.version_id) AS other_at
        FROM ws_flows f INNER JOIN ws_flow_versions v ON v.id = f.version_id WHERE f.id IN (" . $flows . ")") : array() as $version) {
        $versions[(int) $version['flow_id']] = $version;
    }

    $actions = array();

    foreach ($rows as $row) {
        $row = ws_scheduled_decode($row);
        // A run under way when the action was changed did what it said before.
        $since = ((int) $row['updated_at'] > (int) $row['created_at']) ? (int) $row['updated_at'] + WS_SCHEDULED_LOCK : (int) $row['updated_at'];
        $graph = null;

        if ((int) $row['flow_id'] <= 0) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates.php');

            $graph = ws_flow_graph_from_scheduled($row)['graph'];
        } elseif (isset($versions[(int) $row['flow_id']])) {
            // The first version is the action as it was drawn from its form.
            $version = $versions[(int) $row['flow_id']];
            $since = max($since, ((int) $version['n'] > 1) ? max((int) $version['published_at'], (int) $version['other_at'] + 60) : 0);
            $graph = ws_flow_graph_of($version);
        }

        $actions[] = array('name' => (string) $row['name'], 'channel' => (int) $row['channel_id'],
            'made' => (int) $row['created_at'], 'since' => $since, 'graph' => (is_array($graph) && !empty($graph['nodes'])) ? $graph : null);
    }

    return $actions;
}

/**
 * The actions, each with whether this reader reads every record its steps
 * may name: the person by what they may see, and an application by its
 * scopes as well.
 *
 * @param array         $viewer
 * @param array[]       $actions ws_scheduled_line_actions()
 * @param string[]|null $scopes
 * @return array[] with read
 */
function ws_scheduled_line_verdicts($viewer, $actions, $scopes)
{
    $graphs = array_filter(array_column($actions, 'graph'));
    $person = $graphs ? ws_flow_person_reads($viewer, $graphs) : array();

    foreach ($actions as $index => $action) {
        $graph = $action['graph'];
        // The box an action starts at says only what starts it.
        $actions[$index]['read'] = ($graph !== null)
            && !array_filter(ws_flow_boxes_unread($graph, $person['whole'], null, array(), $person['records']), function ($kind) {
                return !ws_flow_box_says_counts($kind);
            })
            && (ws_change_kinds_all_read($scopes) || !ws_flow_boxes_unread($graph, $scopes));
    }

    return $actions;
}

/**
 * Whether every record the steps of a line's action may name is read: of
 * each action of that name. An action of the channel changed since may have
 * been the one, under this name.
 *
 * @param array   $line    name, channel, at
 * @param array[] $actions ws_scheduled_line_verdicts()
 * @return bool
 */
function ws_scheduled_line_read($line, $actions)
{
    $known = false;

    foreach ($actions as $action) {
        if (($action['channel'] !== $line['channel']) || ($action['made'] > $line['at'])) {
            continue;
        }

        if ($action['since'] > $line['at']) {
            return false;
        }

        if ($action['name'] !== $line['name']) {
            continue;
        }

        if (!$action['read']) {
            return false;
        }

        $known = true;
    }

    return $known;
}
