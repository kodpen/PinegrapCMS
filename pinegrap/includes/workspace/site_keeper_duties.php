<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Site keeper's duties as flows. The stored permission is
 * the one source: ws_site_keeper_duties_sync() brings the keeper's flows
 * into line with it, and nobody makes, changes or removes one by hand
 * (ws_flow_access()). A duty's flow has one start box and one assistant box;
 * that box's id names the duty, so the journal and a job's log do too. What
 * the box may do is ws_keeper_duty_box()'s (site_keeper_plan.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_actor.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_channel.php');

/**
 * The id of a duty's assistant box; '' for a key that makes no box id. Pure.
 *
 * @param string $key
 * @return string
 */
function ws_site_keeper_duty_node($key)
{
    $length = strlen((string) $key);

    return (($length >= 1) && ($length <= 30) && (strspn((string) $key, 'abcdefghijklmnopqrstuvwxyz0123456789') === $length)) ? 'd_' . $key : '';
}

/**
 * The duty a flow is made of, by its assistant box; '' for none. Pure.
 *
 * @param array $graph
 * @return string its key
 */
function ws_site_keeper_duty_of($graph)
{
    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        $key = (strncmp((string) ($node['id'] ?? ''), 'd_', 2) === 0) ? (string) substr((string) $node['id'], 2) : '';

        if (((string) $node['kind'] === 'assist') && (ws_site_keeper_duty_node($key) !== '')) {
            return $key;
        }
    }

    return '';
}

/**
 * Which of a duty's wakes is its flow's start box: the first at a time, else
 * the first event. A flow has one start box. Pure.
 *
 * @param array[] $wakes
 * @return int|null its place in the list
 */
function ws_site_keeper_duty_start($wakes)
{
    foreach (array('at', 'event') as $type) {
        foreach (array_values((array) $wakes) as $place => $wake) {
            if ((string) ($wake['type'] ?? '') === $type) {
                return $place;
            }
        }
    }

    return null;
}

/**
 * The first day of a rhythm: today, and for a day of the month the last one
 * that had that day, so that the rhythm keeps it. Pure but for the clock's
 * zone.
 *
 * @param array $wake repeat, day
 * @param int   $now
 * @return string Y-m-d
 */
function ws_site_keeper_duty_date($wake, $now)
{
    $day = (int) ($wake['day'] ?? 0);

    if (((string) ($wake['repeat'] ?? '') !== 'monthly') || ($day < 1) || ($day > 31)) {
        return date('Y-m-d', $now);
    }

    $year = (int) date('Y', $now);
    $month = (int) date('n', $now);

    while (!checkdate($month, $day, $year) || (mktime(0, 0, 0, $month, $day, $year) > $now)) {
        $month--;

        if ($month < 1) {
            $month = 12;
            $year--;
        }
    }

    return sprintf('%04d-%02d-%02d', $year, $month, $day);
}

/**
 * A duty's flow. The first day of its rhythm is $date's when the flow is
 * there already, so that an unchanged duty stays the same flow. Pure but for
 * ws_keeper_duty_box().
 *
 * @param array  $duty       ws_keeper_plan_duty(): key, text, wakes, assistant, tokens_run …
 * @param int    $channel_id where it reports
 * @param string $date       Y-m-d
 * @return array|null a graph; null for a duty that makes no flow
 */
function ws_site_keeper_duty_graph($duty, $channel_id, $date)
{
    $node = ws_site_keeper_duty_node($duty['key'] ?? '');
    $start = ws_site_keeper_duty_start($duty['wakes'] ?? array());

    if (($node === '') || ($start === null)) {
        return null;
    }

    $wake = array_values($duty['wakes'])[$start];
    $timed = ((string) $wake['type'] === 'at');

    if ($timed) {
        $wake = array('date' => $date, 'time' => ((string) ($wake['time'] ?? '') !== '') ? (string) $wake['time'] : '00:00') + $wake;
    }

    unset($wake['type'], $wake['day']);
    $tokens = (int) ($duty['tokens_run'] ?? 0);

    return ws_flow_graph_normalize(array(
        'nodes' => array(
            array('id' => 'start', 'kind' => $timed ? 'schedule' : 'event', 'x' => 0, 'y' => 0, 'config' => $wake),
            array('id' => $node, 'kind' => 'assist', 'x' => 0, 'y' => 200, 'config' => array(
                'assistant'   => (string) ($duty['assistant'] ?? ''),
                'instruction' => (string) ($duty['text'] ?? ''),
                'channel_id'  => (int) $channel_id,
                // The box's working notes are the channel's, which any of its
                // members may change.
                'notes'       => false,
                'tokens'      => ($tokens > 0) ? array('kind' => 'number', 'value' => $tokens) : null,
            ) + ws_keeper_duty_box($duty)),
        ),
        'edges' => array(array('id' => 'e1', 'from' => 'start', 'to' => $node, 'outcome' => 'next')),
    ));
}

/**
 * What a duty's flow is called where its runs are named: the duty's name, or
 * the first line of its text. Pure.
 *
 * @param array $duty
 * @return string
 */
function ws_site_keeper_duty_name($duty)
{
    $name = trim((string) ($duty['name'] ?? ''));
    $name = ($name !== '') ? $name : trim((string) strtok(trim((string) ($duty['text'] ?? '')), "\n"));

    return mb_substr($name, 0, 160);
}

/**
 * The keeper's flows by the duty each is made of: the newest live one of a
 * key, else the newest. The others, and those of no duty, are over. Pure.
 *
 * @param array[] $rows ws_flows rows with graph
 * @return array by_key (key => row), over (rows)
 */
function ws_site_keeper_flows_sorted($rows)
{
    $by_key = array();
    $over = array();

    usort($rows, function ($a, $b) {
        $live = (int) ((string) $b['status'] === 'live') - (int) ((string) $a['status'] === 'live');

        return ($live !== 0) ? $live : (int) $b['id'] - (int) $a['id'];
    });

    foreach ($rows as $row) {
        $key = ws_site_keeper_duty_of($row['graph']);

        if (($key === '') || isset($by_key[$key])) {
            $over[] = $row;
        } else {
            $by_key[$key] = $row;
        }
    }

    return array('by_key' => $by_key, 'over' => $over);
}

/**
 * Brings the keeper's flows into line with its record: one that acts has a
 * live flow for each duty of its permission and no other; a paused one has
 * them paused, start boxes too; one that ended has none. Called after every
 * change of the record.
 *
 * @param int $now
 * @return array duties (key => '' or why it has no flow), waiting (key =>
 *               how many of its wakes could not be made)
 */
function ws_site_keeper_duties_sync($now)
{
    $out = array('duties' => array(), 'waiting' => array());

    if (!ws_flows_ready() || !ws_site_keeper_ready()) {
        return $out;
    }

    $keeper = ws_site_keeper();
    $viewer = ws_site_keeper_viewer();
    $rows = array();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_news.php');

    foreach ((array) db_items("SELECT * FROM ws_flows WHERE owner_id = '" . PG_SITE_KEEPER_ID . "' AND status <> 'binned'") as $row) {
        $rows[] = array('graph' => ws_flow_graph_of($row)) + $row;
    }

    $flows = ws_site_keeper_flows_sorted($rows);

    foreach ($flows['over'] as $flow) {
        ws_flow_bin_write($flow, PG_SITE_KEEPER_ID);
    }

    // Paused, or not allowed anything: the flows wait as they are.
    if (!$viewer) {
        foreach ($flows['by_key'] as $flow) {
            if (!$keeper || !$keeper['living']) {
                ws_flow_bin_write($flow, PG_SITE_KEEPER_ID);
            } else {
                ws_flow_pause_write($flow, PG_SITE_KEEPER_ID);
            }
        }

        if (!$keeper || !$keeper['living']) {
            ws_keeper_news_tidy(array());
        }

        return $out;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_versions.php');
    $plan = ws_keeper_permission($keeper)['allowed'];

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');
    $stops = ws_keeper_stops($keeper['id'])['stops'];
    $stopped = $stops['paused'];

    foreach ((array) ($plan['duties'] ?? array()) as $entry) {
        $key = (string) $entry['key'];
        $duty = ws_keeper_plan_duty($plan, $key);

        // Paused by a person or for its failures: it waits for a person
        // (ws_keeper_duty_resume()).
        if ($duty && isset($stopped[$key])) {
            if (isset($flows['by_key'][$key])) {
                ws_flow_pause_write($flows['by_key'][$key], PG_SITE_KEEPER_ID);
            }

            $out['duties'][$key] = ws_keeper_paused_said(ws_keeper_paused_by($stops, $key));
            unset($flows['by_key'][$key]);
        } elseif ($duty) {
            $out['duties'][$key] = ws_site_keeper_duty_write($viewer, $duty, $flows['by_key'][$key] ?? null, $now);
            $out['waiting'][$key] = max(0, count((array) $duty['wakes']) - 1);

            // A flow that could not be brought into line does not go on as
            // it was: it may hold more than is allowed now.
            if (($out['duties'][$key] !== '') && isset($flows['by_key'][$key])) {
                ws_flow_pause_write($flows['by_key'][$key], PG_SITE_KEEPER_ID);
            }

            unset($flows['by_key'][$key]);
        }
    }

    foreach ($flows['by_key'] as $flow) {
        ws_flow_bin_write($flow, PG_SITE_KEEPER_ID);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_wakes.php');
    $out['waiting'] = ws_site_keeper_wakes_sync($viewer, $plan, $now) + $out['waiting'];
    ws_keeper_news_tidy(array_column((array) ($plan['duties'] ?? array()), 'key'));

    return $out;
}

/**
 * Writes one duty's flow: made, published anew where it differs, turned on
 * again where it was paused.
 *
 * @param array      $viewer ws_site_keeper_viewer()
 * @param array      $duty
 * @param array|null $flow   the one it has, with its graph
 * @param int        $now
 * @return string '' or why it could not be
 */
function ws_site_keeper_duty_write($viewer, $duty, $flow, $now)
{
    if ($viewer['report_channel'] <= 0) {
        return ws_site_keeper_channel_refusal(null, (int) (ws_site_keeper()['report']['channel_id'] ?? 0));
    }

    $wake = array_values((array) $duty['wakes'])[(int) ws_site_keeper_duty_start($duty['wakes'])] ?? array();
    $date = ws_site_keeper_duty_date($wake, $now);
    $kept = '';

    foreach (($flow ? $flow['graph']['nodes'] : array()) as $node) {
        $kept = ((string) $node['kind'] === 'schedule') ? (string) $node['config']['date'] : $kept;
    }

    $graph = ws_site_keeper_duty_graph($duty, $viewer['report_channel'], $date);

    if (!$graph) {
        return lang('This duty has no time and no event to wake for.');
    }

    $unread = ws_flow_unread_duty_refusal($graph);

    if ($unread !== '') {
        return $unread;
    }

    // The same duty but for its first day is the same flow.
    $same = $flow && (($graph === $flow['graph']) || (($kept !== '') && (ws_site_keeper_duty_graph($duty, $viewer['report_channel'], $kept) === $flow['graph'])));

    if ($same && ((string) $flow['status'] === 'live')) {
        return '';
    }

    if ($same && ((string) $flow['status'] === 'paused')) {
        $done = ws_flow_resume($viewer, $flow);

        return $done['ok'] ? '' : (string) $done['error'];
    }

    $saved = ws_flow_save($viewer, array('name' => ws_site_keeper_duty_name($duty), 'graph' => $graph), $flow);

    if (!$saved['ok']) {
        return (string) $saved['error'];
    }

    $done = ws_flow_publish($viewer, ws_flow($saved['flow_id']));

    return $done['ok'] ? '' : (string) $done['error'];
}
