<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the site's look at its Site keeper: a due wake of a duty that
 * never became a run. The site looks, not the keeper, as one that fell
 * silent says nothing. Asked by the operations alerts
 * (pg_ops_alerts_check_site_keeper()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_wakes.php');

/** The least time a due wake is waited for, in seconds. */
define('WS_SITE_KEEPER_SILENT_LEAST', 21600);

/**
 * When a rhythm's first time after $since counts as missed: once two more of
 * its times have passed, and six hours at least. Counted by the rhythm's own
 * times, so a weekend and a clock change are no silence. Pure but for the
 * clock's zone and the company's days off.
 *
 * @param array $rule  type at
 * @param int   $since
 * @return int unix time, 0 for a rhythm that is over
 */
function ws_site_keeper_missed_at($rule, $since)
{
    $due = ws_scheduled_next_run($rule, (int) $since);
    $next = $due ? ws_scheduled_next_run($rule, $due) : 0;
    $last = $next ? ws_scheduled_next_run($rule, $next) : 0;

    return $last ? max($last, $due + WS_SITE_KEEPER_SILENT_LEAST) : 0;
}

/**
 * The duties whose due wake did not become a run. A duty was heard of when a
 * job of it was made or ended, or a start was skipped with a reason; one whose job
 * is at work or whose run just began works. Paused duties are not asked.
 *
 * @param int $now
 * @return array[] name, due_at (the oldest wake missed), one a duty
 */
function ws_site_keeper_silent($now)
{
    $silent = array();

    foreach ((array) db_items("SELECT a.id, a.flow_id, a.rules, a.updated_at, f.name FROM ws_scheduled_actions a INNER JOIN ws_flows f ON f.id = a.flow_id
        WHERE f.owner_id = '" . PG_SITE_KEEPER_ID . "' AND f.status = 'live' AND a.status = 'active' ORDER BY a.id") as $row) {
        $rule = ((array) json_decode((string) $row['rules'], true))[0] ?? array();
        $flow_id = (int) $row['flow_id'];

        if ((($rule['type'] ?? '') !== 'at') || ws_site_keeper_works($flow_id, $now)) {
            continue;
        }

        $since = max((int) $row['updated_at'],
            (int) db_value("SELECT MAX(created_at) FROM ws_assist_jobs WHERE flow_id = '" . $flow_id . "' AND trial = 0"),
            (int) db_value("SELECT MAX(finished_at) FROM ws_assist_jobs WHERE flow_id = '" . $flow_id . "' AND trial = 0"),
            (int) db_value("SELECT MAX(started_at) FROM ws_scheduled_runs WHERE action_id = '" . (int) $row['id'] . "' AND status = 'skipped'"));
        $missed = ws_site_keeper_missed_at($rule, $since);

        if ($missed && ($missed <= (int) $now)) {
            $due = ws_scheduled_next_run($rule, $since);
            $silent[$flow_id] = array('name' => (string) $row['name'], 'due_at' => min($due, $silent[$flow_id]['due_at'] ?? $due));
        }
    }

    // A single wake that is held back gets a later time, so one far past its
    // time was looked at by nobody.
    $waiting = pg_schema_has('ws_site_keeper_wakes') ? (array) db_items("SELECT duty, MIN(due_at) AS due_at FROM ws_site_keeper_wakes
        WHERE status = 'waiting' AND due_at < '" . ((int) $now - WS_SITE_KEEPER_SILENT_LEAST) . "' GROUP BY duty") : array();
    $flows = $waiting ? ws_site_keeper_live_flows() : array();

    foreach ($waiting as $wake) {
        $flow = $flows[(string) $wake['duty']] ?? null;

        if ($flow) {
            $silent += array((int) $flow['id'] => array('name' => (string) $flow['name'], 'due_at' => (int) $wake['due_at']));
        }
    }

    return array_values($silent);
}

/**
 * What the alert says, '' for no silent duty: up to three by their names,
 * which an administrator wrote, with the time each was due. Pure but for
 * lang() and the time's words.
 *
 * @param array[] $silent ws_site_keeper_silent()
 * @return string
 */
function ws_site_keeper_silence_text($silent)
{
    $said = array();

    foreach (array_slice($silent, 0, 3) as $duty) {
        $said[] = lang(array('string' => '“{var:1}” was due on {var:2} and did not run.', 'vars' => array($duty['name'], pg_ops_alert_moment($duty['due_at']))));
    }

    if (count($silent) > 3) {
        $said[] = lang(array('string' => '{var:1} more duties did not run either.', 'vars' => count($silent) - 3));
    }

    return implode(' ', $said);
}
