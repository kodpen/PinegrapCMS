<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a duty of the Site keeper is worth: the readings of the
 * records it made, its changes that stand, and whether its last four weeks
 * brought nothing. Such a duty is named in the summary mail and on the
 * keeper's screen with "Close this duty?"; the mail only leads to the screen,
 * where the closing is the keeper's own way of removing a duty. Every figure
 * is counted from the site's own rows, never taken from an assistant's text.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The days a duty has to bring something in before it is asked about. */
define('WS_KEEPER_WORTH_DAYS', 28);

/** The newest records of all duties whose readings are counted. */
define('WS_KEEPER_WORTH_RECORDS', 500);

/**
 * Whether a duty's last four weeks brought nothing: it ran, no change of it
 * stands or waits, and no record it made was read. Never said of a duty
 * - that only looks, or besides looking only hands work over in the
 *   Workspace: one that found nothing wrong did its work;
 * - whose work leaves no row of a change (a picture, a page's design);
 * - younger than four weeks, paused, or that does not run;
 * - that wakes more rarely than every four weeks, or whose runs began late in
 *   them, as after a long pause of the keeper: it had no four weeks.
 * Pure.
 *
 * @param array $duty  ws_keeper_duty()
 * @param array $facts since (ws_keeper_duty_since()), paused, runs, first (the
 *                     end of its first run in the four weeks), made, read
 * @param int   $now
 * @return bool
 */
function ws_keeper_brought_nothing($duty, $facts, $now)
{
    $start = (int) $now - WS_KEEPER_WORTH_DAYS * 86400;
    $makes = false;

    foreach (ws_assist_area_rows() as $area => $row) {
        if (($area === 'workspace') || !in_array($duty['areas'][$area] ?? 'off', array('propose', 'apply'), true)) {
            continue;
        }

        if (!$row['kinds']) {
            return false;
        }

        $makes = true;
    }

    if (!$makes || !$duty['can'] || $facts['paused'] || ($facts['since'] > $start) || ($facts['runs'] < 1) || ($facts['made'] > 0) || ($facts['read'] > 0)) {
        return false;
    }

    // The days its first run may take to come. Of something that happens on
    // the site nobody knows when: it had to be seen in the first half.
    $days = array('minutes' => 1, 'hourly' => 1, 'daily' => 1, 'workdays' => 3, 'weekly' => 7, 'monthly' => 31);
    $gap = WS_KEEPER_WORTH_DAYS + 1;

    foreach ($duty['wakes'] as $wake) {
        if ($wake['type'] === 'event') {
            $gap = min($gap, (int) (WS_KEEPER_WORTH_DAYS / 2));
        } elseif (isset($days[$wake['repeat']])) {
            $gap = min($gap, $days[$wake['repeat']] * (in_array($wake['repeat'], array('daily', 'weekly', 'monthly'), true) ? max(1, (int) $wake['every']) : 1));
        }
    }

    return ($gap <= WS_KEEPER_WORTH_DAYS) && ($facts['first'] <= $start + ($gap + 1) * 86400);
}

/**
 * Since when a duty works as it is allowed now: the last time a person
 * allowed it, other words or a wider right of it, and not before the end of
 * the trial week. One the history does not name is as young as the last
 * permission. Pure.
 *
 * @param array      $permission ws_keeper_permission()
 * @param string|int $key
 * @param int        $allowed_at the keeper's last permission
 * @return int unix time
 */
function ws_keeper_duty_since($permission, $key, $allowed_at)
{
    $since = 0;

    foreach ($permission['history'] as $entry) {
        foreach (($entry['code'] === 'allowed') ? $entry['lines'] : array() as $line) {
            if ((($line['side'] ?? '') === 'came') && ((string) ($line['key'] ?? '') === (string) $key)) {
                $since = max($since, $entry['at']);
            }
        }
    }

    return max($since ?: (int) $allowed_at, $permission['trial_until']);
}

/**
 * What the duties did in a period: the runs that did not fail, the first of
 * them, the tokens of all runs, and the changes that stand or wait. A change
 * a person accepted in the period counts there too.
 *
 * @param int $actor the keeper's number
 * @param int $from  first second counted
 * @param int $now
 * @return array duty key => runs, first, tokens, made
 */
function ws_keeper_worth_counts($actor, $from, $now)
{
    $mine = "j.actor_id = '" . (int) $actor . "' AND j.trial = 0";
    $out = array();

    foreach ((array) db_items("SELECT j.node_id, SUM(CASE WHEN j.outcome = 'failed' THEN 0 ELSE 1 END) AS runs, MIN(CASE WHEN j.outcome = 'failed' THEN NULL ELSE j.finished_at END) AS first_at, SUM(j.tokens_in + j.tokens_out) AS tokens
        FROM ws_assist_jobs j WHERE " . $mine . " AND j.finished_at >= '" . (int) $from . "' AND j.finished_at < '" . (int) $now . "' GROUP BY j.node_id") as $row) {
        $out[ws_keeper_worth_key($row['node_id'])] = array('runs' => (int) $row['runs'], 'first' => (int) $row['first_at'], 'tokens' => (int) $row['tokens'], 'made' => 0);
    }

    foreach ((array) db_items("SELECT j.node_id, COUNT(*) AS made FROM ws_assist_jobs j INNER JOIN ws_ai_changes c ON c.assist_job_id = j.id
        WHERE " . $mine . " AND c.status IN ('pending', 'applying', 'applied')
            AND (j.finished_at >= '" . (int) $from . "' OR j.status IN ('running', 'waiting') OR c.decided_at >= '" . (int) $from . "') GROUP BY j.node_id") as $row) {
        $key = ws_keeper_worth_key($row['node_id']);
        $out += array($key => array('runs' => 0, 'first' => 0, 'tokens' => 0, 'made' => 0));
        $out[$key]['made'] = (int) $row['made'];
    }

    return $out;
}

/**
 * How often people read the records the duties made, by the site's own count
 * of a record's readings, which leaves crawlers out. It is kept by day: a
 * summary counts the days that are over, so each day stands in one summary.
 *
 * @param int  $actor the keeper's number
 * @param int  $from
 * @param int  $now
 * @param bool $today whether the day that is not over counts too
 * @return array duty key => readings; none for a duty that made no record
 */
function ws_keeper_worth_readings($actor, $from, $now, $today)
{
    $first = date('Y-m-d', (int) $from);
    $end = date('Y-m-d', (int) $now);

    if (!$today && ($first === $end)) {
        return array();
    }

    $owners = array();
    $out = array();

    foreach ((array) db_items("SELECT j.node_id, c.record_id FROM ws_assist_jobs j INNER JOIN ws_ai_changes c ON c.assist_job_id = j.id
        WHERE j.actor_id = '" . (int) $actor . "' AND j.trial = 0 AND c.record_type = 'record_new' AND c.action = 'create' AND c.status = 'applied' AND c.record_id > 0
        ORDER BY c.id DESC LIMIT " . WS_KEEPER_WORTH_RECORDS) as $row) {
        $key = ws_keeper_worth_key($row['node_id']);
        $owners[(int) $row['record_id']] = $key;
        $out[$key] = 0;
    }

    // A site whose readings are not kept by day has none to say.
    if ($owners && !pg_sfv_stats_ready()) {
        return array();
    }

    foreach ($owners ? (array) db_items("SELECT submitted_form_id, SUM(views) AS views FROM submitted_form_view_stats
        WHERE submitted_form_id IN (" . implode(', ', array_keys($owners)) . ") AND view_date >= '" . $first . "' AND view_date " . ($today ? '<=' : '<') . " '" . $end . "' GROUP BY submitted_form_id") : array() as $row) {
        $out[$owners[(int) $row['submitted_form_id']]] += (int) $row['views'];
    }

    return $out;
}

/**
 * A duty's key from its job's box. Pure.
 *
 * @param string $node_id
 * @return string
 */
function ws_keeper_worth_key($node_id)
{
    return (string) preg_replace('/^d_/', '', (string) $node_id);
}

/**
 * The allowed duties whose last four weeks brought nothing. Nothing is
 * counted while no duty could be one, nor for a keeper that is not at work.
 *
 * @param array|null $keeper ws_site_keeper()
 * @param int        $actor  the keeper's number
 * @param int        $now
 * @return array duty key => name, tokens
 */
function ws_keeper_worth_nothing($keeper, $actor, $now)
{
    if (empty($keeper['living']) || ($keeper['state'] !== 'set_up')) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');

    $permission = ws_keeper_permission($keeper);
    $from = (int) $now - WS_KEEPER_WORTH_DAYS * 86400;
    $asked = array();
    $paused = null;

    foreach ($permission['allowed'] ? $permission['allowed']['duties'] : array() as $duty) {
        $facts = array('since' => ws_keeper_duty_since($permission, $duty['key'], $keeper['allowed_at']), 'paused' => false, 'runs' => 1, 'first' => $from, 'made' => 0, 'read' => 0);

        // Were it idle, would it be one? If not, its rows are not read.
        if (!ws_keeper_brought_nothing($duty, $facts, $now)) {
            continue;
        }

        if ($paused === null) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');
            $paused = ws_keeper_stops($keeper['id'])['stops']['paused'];
        }

        $asked[] = array($duty, array('paused' => isset($paused[$duty['key']])) + $facts);
    }

    if (!$asked) {
        return array();
    }

    $counts = ws_keeper_worth_counts($actor, $from, $now);
    $read = ws_keeper_worth_readings($actor, $from, $now, true);
    $names = ws_keeper_report_duties($keeper);
    $out = array();

    foreach ($asked as $one) {
        list($duty, $facts) = $one;
        $key = $duty['key'];
        $did = $counts[$key] ?? array('runs' => 0, 'first' => 0, 'tokens' => 0, 'made' => 0);

        if (ws_keeper_brought_nothing($duty, array('read' => $read[$key] ?? 0) + $did + $facts, $now)) {
            $out[$key] = array('name' => $names[$key] ?? '', 'tokens' => $did['tokens']);
        }
    }

    return $out;
}

/**
 * What a summary says of the duties' worth.
 *
 * @param array  $keeper ws_site_keeper()
 * @param int    $actor  the keeper's number
 * @param array  $report ws_keeper_report()
 * @param string $zone
 * @param int    $from   the summary's first second
 * @param int    $now
 * @return array readings (duty key => count), nothing (duty key => tokens), url
 *               (the keeper's screen, where the closing is asked)
 */
function ws_keeper_worth($keeper, $actor, $report, $zone, $from, $now)
{
    return array(
        'readings' => ws_keeper_worth_readings($actor, $from, $now, false),
        'nothing'  => ws_keeper_worth_day($report, $zone, $now) ? array_map(function ($duty) {
            return $duty['tokens'];
        }, ws_keeper_worth_nothing($keeper, $actor, $now)) : array(),
        'url'      => URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/site_keeper.php#ws-keeper-worth',
    );
}

/**
 * The figures of a summary with the worth of each duty beside them: readings,
 * nothing (tokens) and close_url, each only where there is one. A duty without
 * a row there gets none: it did not run in that time. Pure.
 *
 * @param array $figures ws_keeper_figures()
 * @param array $worth   ws_keeper_worth()
 * @return array
 */
function ws_keeper_worth_into($figures, $worth)
{
    foreach (array_keys($figures) as $key) {
        if (isset($worth['readings'][$key])) {
            $figures[$key]['readings'] = $worth['readings'][$key];
        }

        if (isset($worth['nothing'][$key])) {
            $figures[$key]['nothing'] = $worth['nothing'][$key];
            $figures[$key]['close_url'] = $worth['url'];
        }
    }

    return $figures;
}

/**
 * Whether a summary sent now asks "Close this duty?": once a week, so a
 * daily one asks on the report's weekday. Pure.
 *
 * @param array  $report ws_keeper_report()
 * @param string $zone
 * @param int    $now
 * @return bool
 */
function ws_keeper_worth_day($report, $zone, $now)
{
    $day = new DateTime('@' . (int) $now);
    $day->setTimezone(pg_timezone_object($zone));

    return ($report['every'] !== 'daily') || ((int) $day->format('N') === (int) $report['day']);
}

/**
 * Why a duty is asked about. Pure but for lang().
 *
 * @param int $tokens
 * @return string
 */
function ws_keeper_worth_said($tokens)
{
    return lang(array('string' => 'It brought nothing in four weeks: no change of it stands or waits for you, and nobody read a record it made. It spent {var:1} tokens.', 'vars' => pg_format_number((int) $tokens, 0)));
}

/**
 * The keeper's screen with the duties that brought nothing above it. Both
 * stand in one root, the first of the page: the screen's script listens
 * there, so its own question and act close a duty here too. Pure but for
 * lang().
 *
 * @param string $html    ws_keeper_running_html()
 * @param array  $nothing ws_keeper_worth_nothing()
 * @return string HTML
 */
function ws_keeper_worth_around($html, $nothing)
{
    if (!$nothing) {
        return $html;
    }

    $rows = '';

    foreach ($nothing as $key => $duty) {
        $rows .= '<div class="ws-agset-row ws-mcp-row ws-keeper-duty-row"><span class="pg-icon-tile ws-agset-face pg-tone-amber" aria-hidden="true"><i class="bi bi-hourglass-bottom"></i></span>'
            . '<div class="ws-agset-main"><div class="ws-agset-name"><strong class="pg-list-row-title">' . h($duty['name']) . '</strong></div><div class="pg-text-meta">' . h(ws_keeper_worth_said($duty['tokens'])) . '</div></div>'
            . '<div class="d-flex flex-wrap gap-2"><button type="button" class="pg-button pg-button-quiet pg-button-sm" data-ws-keeper-do="ws_site_keeper_duty_remove" data-key="' . h($key) . '" aria-label="' . h(lang('Close this duty') . ': ' . $duty['name'])
            . '" data-title="' . h(lang(array('string' => 'Close “{var:1}”?', 'vars' => $duty['name']))) . '" data-message="' . h(lang('It stops at once and its permission goes. What it changed stays. To have it again you write it and allow it anew.'))
            . '" data-confirm="' . h(lang('Close this duty')) . '" data-variant="danger"><i class="bi bi-x-circle" aria-hidden="true"></i>' . h(lang('Close this duty')) . '</button></div></div>';
    }

    return '<div class="ws-keeper-running" data-ws-keeper-running data-lost="' . h(lang('The connection was lost. Try again.')) . '"><section class="pg-card ws-keeper-card" id="ws-keeper-worth" aria-labelledby="ws-keeper-worth-title">'
        . '<h2 class="pg-title-section mb-0" id="ws-keeper-worth-title">' . h(lang('Close this duty?')) . '</h2><p class="pg-text-2 mb-0">' . h(lang('A duty stays until you close it. Closing it asks for no new permission.')) . '</p>'
        . '<div class="pg-card-inner ws-agset-list">' . $rows . '</div></section>' . $html . '</div>';
}
