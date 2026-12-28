<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - who writes today's daily digest while the Site keeper has the
 * ready duty "Daily digest" in its permission. The keeper holds the day from
 * midnight until an hour after the duty's time; the setting's own run
 * (digest_ai.php, claude.php) waits that long. A day the keeper did not
 * write goes back to it, and its digest ends with a line that says so.
 * Nothing is stored about it: the permission and today's job are read each
 * time a digest is about to be asked for.
 *
 * A caller loads this file itself, after bootstrap.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Seconds after the duty's time its digest is waited for. */
define('WS_KEEPER_DIGEST_WAIT', 3600);

/**
 * The duty of a plan made from a ready one, when it can run and the plan's
 * assistant is one the site itself asks. Pure.
 *
 * @param array|null $plan  the allowed plan of ws_keeper_permission()
 * @param string     $ready
 * @return array|null
 */
function ws_keeper_ready_duty($plan, $ready)
{
    if (!preg_match('/\A(ai|model:[1-9][0-9]*)\z/', (string) ($plan['assistant'] ?? ''))) {
        return null;
    }

    foreach ((array) ($plan['duties'] ?? array()) as $duty) {
        if (!empty($duty['can']) && ((string) ($duty['ready'] ?? '') === (string) $ready)) {
            return array('assistant' => (string) $plan['assistant']) + $duty;
        }
    }

    return null;
}

/**
 * When a duty wakes on the day of $now; null on a day it does not, or when
 * its rhythm does not tell the day by itself. Pure.
 *
 * @param array $duty
 * @param int   $now
 * @return int|null
 */
function ws_keeper_digest_time($duty, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_duties.php');
    $wakes = array_values((array) ($duty['wakes'] ?? array()));
    $wake = $wakes[(int) ws_site_keeper_duty_start($wakes)] ?? array();
    $weekday = (int) date('N', (int) $now);

    if ((string) ($wake['type'] ?? '') !== 'at') {
        return null;
    }

    $days = array(
        'daily'    => range(1, 7),
        'workdays' => range(1, 5),
        'weekly'   => array_map('intval', (array) ($wake['days'] ?? array())),
    );

    if (((int) ($wake['every'] ?? 1) > 1) || !in_array($weekday, $days[(string) ($wake['repeat'] ?? '')] ?? array(), true)) {
        return null;
    }

    return (int) strtotime(date('Y-m-d', (int) $now) . ' ' . (((string) ($wake['time'] ?? '') !== '') ? $wake['time'] : '00:00'));
}

/**
 * Whose is today's digest: 'none' (no keeper has the duty, or it was allowed
 * after today's time), 'holds' (the keeper's; the setting's own run waits)
 * or 'missed' (the keeper's that did not come: the setting's own run writes
 * it and says so). Asked only while no digest is written today. Pure.
 *
 * @param array|null $duty  ws_keeper_ready_duty()
 * @param array      $facts acts (the keeper is not paused), allowed_at, job
 *                          (the status of today's job of the duty, '' for none)
 * @param int        $now
 * @return string
 */
function ws_keeper_digest_state($duty, $facts, $now)
{
    if (!$duty) {
        return 'none';
    }

    $midnight = (int) strtotime(date('Y-m-d', (int) $now));
    $time = ws_keeper_digest_time($duty, $now);

    if (((int) $facts['allowed_at'] >= $midnight) && (($time === null) || ((int) $facts['allowed_at'] > $time))) {
        return 'none';
    }

    if (empty($facts['acts']) || ($time === null) || in_array((string) $facts['job'], array('done', 'failed', 'stopped'), true)) {
        return 'missed';
    }

    // Never so late that the setting's own run finds no room in the day.
    $until = max($time + 60, min($time + WS_KEEPER_DIGEST_WAIT, (int) strtotime(date('Y-m-d', (int) $now) . ' 23:45')));

    return ((int) $now < $until) ? 'holds' : 'missed';
}

/**
 * Today's digest as the keeper's record and its jobs have it now.
 *
 * @param int $now
 * @return array state (ws_keeper_digest_state()), time (when the duty wakes
 *               today, null when it does not), duty (null for none)
 */
function ws_keeper_digest_today($now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_actor.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_duties.php');
    $keeper = ws_site_keeper();
    $duty = ($keeper && $keeper['living']) ? ws_keeper_ready_duty(ws_keeper_permission($keeper)['allowed'], 'daily_digest') : null;

    if (!$duty) {
        return array('state' => 'none', 'time' => null, 'duty' => null);
    }

    $job = pg_schema_has('ws_assist_jobs') ? (string) db_value("SELECT status FROM ws_assist_jobs
        WHERE actor_id = '" . PG_SITE_KEEPER_ID . "' AND node_id = '" . e(ws_site_keeper_duty_node($duty['key'])) . "' AND trial = 0
            AND created_at >= '" . (int) strtotime(date('Y-m-d', (int) $now)) . "'
        ORDER BY id DESC LIMIT 1") : '';

    return array(
        'state' => ws_keeper_digest_state($duty, array('acts' => ws_site_keeper_acts($keeper), 'allowed_at' => (int) $keeper['allowed_at'], 'job' => $job), $now),
        'time'  => ws_keeper_digest_time($duty, $now),
        'duty'  => $duty,
    );
}

/**
 * Does the keeper hold today's digest, so that the setting's own run waits?
 *
 * @param int $now
 * @return bool
 */
function ws_keeper_digest_holds($now)
{
    return ws_keeper_digest_today($now)['state'] === 'holds';
}

/**
 * A digest the site wrote itself, with the line that the keeper did not
 * write today's where it should have.
 *
 * @param string $text
 * @param int    $now
 * @return string
 */
function ws_keeper_digest_missed_said($text, $now)
{
    return (ws_keeper_digest_today($now)['state'] === 'missed') ? $text . "\n" . lang('The Site keeper did not write today\'s digest.') : $text;
}

/**
 * The setting's row and card while the keeper writes the digest: when, and
 * that its writer and hour are for the days it does not.
 *
 * @param array $digest ws_digest_config()
 * @param int   $now
 * @return array|null state (ws_keeper_digest_state()), when (a time of day,
 *                    '' when it does not write every day), before (today's
 *                    time is still ahead), avatar; null while the site
 *                    writes it
 */
function ws_keeper_digest_setting($digest, $now)
{
    $today = !empty($digest['on']) ? ws_keeper_digest_today($now) : array('duty' => null);

    $channel = $today['duty'] ? ws_channel((int) $digest['channel_id']) : null;

    if (!$channel || !ws_site_keeper_acts(ws_site_keeper()) || !ws_digest_channel_allowed($today['duty']['assistant'], $channel)) {
        return null;
    }

    $wake = array_values((array) $today['duty']['wakes'])[(int) ws_site_keeper_duty_start($today['duty']['wakes'])] ?? array();
    $daily = (((string) ($wake['type'] ?? '') === 'at') && ((string) $wake['repeat'] === 'daily') && ((int) $wake['every'] === 1));

    return array(
        'state'  => $today['state'],
        'when'   => $daily ? pg_form_output_time((string) $wake['time']) : '',
        'before' => ($today['time'] !== null) && ((int) $now < $today['time']),
        'avatar' => ws_site_keeper_brief()['avatar'],
    );
}
