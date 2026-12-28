<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the wakes of the Site keeper's duties that its flow's start
 * box does not make. A flow has one start box and so one hidden scheduled
 * action (flow_anchors.php); each further wake a person allowed is one more
 * such row of the same flow, so the engine keeps its time, hears its event,
 * claims it and runs a missed one once, as it does for the start box.
 * A start by event that may not run yet is kept, one a duty, until it may.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_duties.php');

/** How long a kept start waits for the duty's job before it asks again, in seconds. */
define('WS_SITE_KEEPER_BUSY_LOOK', 300);

/** How long it waits where nobody knows when the allowance comes back, in seconds. */
define('WS_SITE_KEEPER_SPENT_LOOK', 3600);

/**
 * The keeper's live flows by the duty each is made of.
 *
 * @return array duty key => ws_flows row
 */
function ws_site_keeper_live_flows()
{
    $flows = array();

    foreach ((array) db_items("SELECT * FROM ws_flows WHERE owner_id = '" . PG_SITE_KEEPER_ID . "' AND status = 'live'") as $flow) {
        $flows[ws_site_keeper_duty_of(ws_flow_graph_of($flow))] = $flow;
    }

    return $flows;
}

/**
 * When each live duty wakes next at a time of its own, for the keeper's
 * screen: its caller asks who reads. A duty that waits for events alone is
 * not in it.
 *
 * @return array duty key => unix time
 */
function ws_site_keeper_next_wakes()
{
    $next = array();

    foreach (ws_site_keeper_live_flows() as $key => $flow) {
        $at = (int) db_value("SELECT MIN(next_run_at) FROM ws_scheduled_actions WHERE flow_id = '" . (int) $flow['id'] . "' AND status = 'active' AND next_run_at > 0");

        if ($at > 0) {
            $next[$key] = $at;
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_week.php');
    $keeper = $next ? ws_site_keeper() : null;
    $skips = $keeper ? array_intersect_key(ws_keeper_skips($keeper['id'])['skips'], $next) : array();

    // A start that is skipped is none: the first one after it is the next.
    foreach ($skips ? ws_site_keeper_wake_rules() : array() as $key => $rows) {
        if (in_array($next[$key] ?? 0, $skips[$key] ?? array(), true)) {
            $next[$key] = ws_keeper_wake_unskipped($rows, $skips[$key]);
        }
    }

    return array_filter($next);
}

/**
 * Every wake at a time of the live duties, the start box's included, with
 * the rule it follows from its first day (ws_scheduled_next_run() gives each
 * further time). Events have no time and are not in it.
 *
 * @return array duty key => list of row (ws_scheduled_actions id), rule, next_at
 */
function ws_site_keeper_wake_rules()
{
    $out = array();

    foreach (ws_site_keeper_live_flows() as $key => $flow) {
        foreach ((array) db_items("SELECT id, rules, next_run_at FROM ws_scheduled_actions WHERE flow_id = '" . (int) $flow['id'] . "' AND status = 'active' AND next_run_at > 0 ORDER BY id") as $row) {
            $rule = ((array) json_decode((string) $row['rules'], true))[0] ?? array();

            if (($rule['type'] ?? '') === 'at') {
                $out[$key][] = array('row' => (int) $row['id'], 'rule' => $rule, 'next_at' => (int) $row['next_run_at']);
            }
        }
    }

    return $out;
}

/**
 * Brings the further wakes of every live duty into line with the permission.
 * The start box's own row, the oldest of the flow, is the publishing's
 * (ws_flow_anchor_sync()); a pause and an end reach every row of the flow
 * (ws_flow_anchor_set_status()).
 *
 * @param array $viewer ws_site_keeper_viewer()
 * @param array $plan   ws_keeper_plan()
 * @param int   $now
 * @return array duty key => how many of its wakes could not be made
 */
function ws_site_keeper_wakes_sync($viewer, $plan, $now)
{
    $missing = array();

    foreach (ws_site_keeper_live_flows() as $key => $flow) {
        $duty = ws_keeper_plan_duty($plan, $key);

        if ($duty) {
            $wakes = array_values((array) $duty['wakes']);
            unset($wakes[(int) ws_site_keeper_duty_start($wakes)]);
            $missing[$key] = ws_site_keeper_wakes_write($viewer, $flow, $wakes, $now);
        }
    }

    return $missing;
}

/**
 * Writes one duty's further wakes: a row that is right already stays as it
 * is, with its time and the day it counts from; one of a wake that is gone
 * takes a new wake, else it ends. Only the keeper's flow may have more than
 * one row: a person's flow has its start box alone.
 *
 * @param array   $viewer
 * @param array   $flow
 * @param array[] $wakes  ws_keeper_wake()
 * @param int     $now
 * @return int how many could not be made
 */
function ws_site_keeper_wakes_write($viewer, $flow, $wakes, $now)
{
    if (!pg_user_id_is_keeper($flow['owner_id'])) {
        return count($wakes);
    }

    $rows = (array) db_items("SELECT id, rules, status FROM ws_scheduled_actions WHERE flow_id = '" . (int) $flow['id'] . "' ORDER BY id");
    array_shift($rows);
    $new = array();
    $missing = 0;

    foreach ($wakes as $wake) {
        $kept = null;

        foreach ($rows as $place => $row) {
            $rule = ((array) json_decode((string) $row['rules'], true))[0] ?? array();
            $made = ws_site_keeper_wake_check($viewer, $wake, (string) ($rule['date'] ?? ''));

            // The rule reads back from its text as it was written.
            if ($made['ok'] && ((string) $row['status'] !== 'cancelled') && (json_decode((string) json_encode($made['rule']), true) === $rule)) {
                $kept = $row;
                unset($rows[$place]);
                break;
            }
        }

        if (!$kept) {
            $new[] = $wake;
        } elseif ((string) $kept['status'] !== 'active') {
            db("UPDATE ws_scheduled_actions SET status = 'active', next_run_at = '" . (int) $made['next_run_at'] . "', updated_at = '" . (int) $now . "' WHERE id = '" . (int) $kept['id'] . "'");
        }
    }

    foreach ($new as $wake) {
        $made = ws_site_keeper_wake_check($viewer, $wake, ws_site_keeper_duty_date($wake, $now));

        if (!$made['ok']) {
            $missing++;
            continue;
        }

        $row = array_shift($rows);
        $rules = e((string) json_encode(array($made['rule']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        if ($row) {
            db("UPDATE ws_scheduled_actions SET rules = '" . $rules . "', status = 'active', next_run_at = '" . (int) $made['next_run_at'] . "', last_run_at = 0, updated_at = '" . (int) $now . "'
                WHERE id = '" . (int) $row['id'] . "'");
        } else {
            db("INSERT INTO ws_scheduled_actions (name, kind, flow_id, channel_id, note_id, created_by, rules, action, follow, anchor, status, next_run_at, updated_by, created_at, updated_at)
                VALUES ('" . e(mb_substr((string) $flow['name'], 0, 160)) . "', 'action', '" . (int) $flow['id'] . "', 0, 0, '" . PG_SITE_KEEPER_ID . "', '" . $rules . "',
                    '" . e((string) json_encode(array('type' => 'flow', 'flow_id' => (int) $flow['id']))) . "', '[]', 'hidden', 'active', '" . (int) $made['next_run_at'] . "',
                    '" . PG_SITE_KEEPER_ID . "', '" . (int) $now . "', '" . (int) $now . "')");
        }
    }

    foreach ($rows as $row) {
        if ((string) $row['status'] !== 'cancelled') {
            db("UPDATE ws_scheduled_actions SET status = 'cancelled', updated_at = '" . (int) $now . "' WHERE id = '" . (int) $row['id'] . "'");
        }
    }

    return $missing;
}

/**
 * A wake as the rule its row keeps, checked as a start box's is.
 *
 * @param array  $viewer
 * @param array  $wake
 * @param string $date   the day a rhythm counts from, '' for today
 * @return array ok, error, rule, next_run_at
 */
function ws_site_keeper_wake_check($viewer, $wake, $date)
{
    $timed = ((string) ($wake['type'] ?? '') === 'at');

    if ($timed) {
        $wake = array('date' => ($date !== '') ? $date : date('Y-m-d')) + $wake;
    }

    $kind = $timed ? 'schedule' : 'event';

    return ws_flow_anchor_check($viewer, $kind, ws_flow_anchor_normalize($kind, $wake));
}

/**
 * Whether a duty is at work: a job of an open run that is queued or running,
 * or a run that began within the hour and has no job yet, whose box the next
 * tick starts. A job that only waits for a person's decision holds nothing.
 *
 * @param int $flow_id
 * @param int $now
 * @return bool
 */
function ws_site_keeper_works($flow_id, $now)
{
    return (bool) db_value("SELECT r.id FROM ws_flow_runs r LEFT JOIN ws_assist_jobs j ON j.run_id = r.id
        WHERE r.flow_id = '" . (int) $flow_id . "' AND r.status IN ('running', 'waiting') AND (j.status IN ('queued', 'running') OR (j.id IS NULL AND r.started_at > '" . ((int) $now - 3600) . "')) LIMIT 1");
}

/**
 * Until when a duty takes no start by event, 0 when it takes one now: while
 * a run of it works, as one more would only end on nothing, or the site is
 * being updated, and while the keeper has spent what it may (which mails that once
 * a day by itself). The share comes back as the day turns; what else is
 * spent is asked again every hour.
 *
 * @param array $flow ws_flows row
 * @param int   $now
 * @return int unix time
 */
function ws_site_keeper_start_until($flow, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_guards.php');

    if (ws_site_keeper_works($flow['id'], $now) || ws_keeper_updating($now)) {
        return (int) $now + WS_SITE_KEEPER_BUSY_LOOK;
    }

    $version = ws_flow_version($flow['version_id']);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');

    if (!is_array($version) || (ws_keeper_start_waits(ws_flow_graph_of($version), $now) === '')) {
        return 0;
    }

    $day = ws_keeper_allowance(ws_site_keeper(), $now);

    return $day['spent'] ? max((int) $now + 60, (int) $day['ends_at']) : (int) $now + WS_SITE_KEEPER_SPENT_LOOK;
}

/**
 * Keeps a start by event for later: the first one of a duty waits, and the
 * others end, as the run that comes reads all that changed since the last.
 *
 * @param array $item   ws_scheduled_queue row, taken by this request
 * @param array $target the wake's row, decoded
 * @param int   $until  ws_site_keeper_start_until()
 * @param int   $now
 * @return bool false when the start goes on now
 */
function ws_site_keeper_start_kept($item, $target, $until, $now)
{
    if ((int) $until <= (int) $now) {
        return false;
    }

    // The oldest start of the duty that still waits is the one kept.
    $first = (int) db_value("SELECT MIN(id) FROM ws_scheduled_queue WHERE status IN ('waiting', 'taken')
        AND action_id IN (SELECT id FROM ws_scheduled_actions WHERE flow_id = '" . (int) $target['flow_id'] . "')");
    $keep = ($first === (int) $item['id']);

    db("UPDATE ws_scheduled_queue SET status = '" . ($keep ? 'waiting' : 'dropped') . "'" . ($keep ? ", due_at = '" . (int) $until . "'" : '') . "
        WHERE id = '" . (int) $item['id'] . "'");

    return true;
}
