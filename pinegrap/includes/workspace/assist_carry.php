<?php

/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: the assistants' requests nobody's screen carries on.
 *
 * A request of Pinegrap AI or a model assistant is a conversation of many
 * calls. A screen that waits for the answer makes them; a job of a flow or
 * of the Site keeper has no screen. The general job goes on with what is
 * open in every tick, before the scheduled job it hands out, for a part of
 * the time the server gives it (ws_requests_carry_first()). What is left waits
 * for the next tick: it is no failure, and what ends a job stays its own
 * budget of calls, tokens and time at work.
 *
 * One carrier works on an assistant's requests at a time: ws_ai_kick() and
 * ws_model_agent_run() take the assistant's lock (run_lock.php), whoever
 * calls them, and a call that finds it held returns at once.
 *
 * Loaded by its callers: job.php loads it alone, so nothing here may need
 * the module before ws_requests_carry().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Seconds after which a tick begins no further call: from the command line, and in a web request. */
define('WS_CARRY_SECONDS', 240);
define('WS_CARRY_SECONDS_WEB', 20);

/** The scheduled job has its turn after the calls where this part of the tick's time is left, as a divisor. */
define('WS_CARRY_ROOM', 3);

/** With less than this left of the server's time a tick begins no call, as it would be cut off. */
define('WS_CARRY_SECONDS_MIN', 5);

/** How long a request may stand without a step before it is given up, in seconds. */
define('WS_CARRY_WAIT', 86400);

/** The row of config_text with the time of the last look of ws_carry_upkeep(), and how often one is made. */
define('WS_CARRY_UPKEEP_ROW', 'ws_carry_upkeep');
define('WS_CARRY_UPKEEP', 600);

/**
 * Seconds a tick may begin calls in: half of what the server leaves it, as
 * the call begun last needs its time too. Pure.
 *
 * @param int  $left seconds the process has left, 480 where nothing limits it
 * @param bool $cli  from the command line
 * @return int 0 for none
 */
function ws_requests_carry_budget($left, $cli)
{
    $budget = min($cli ? WS_CARRY_SECONDS : WS_CARRY_SECONDS_WEB, (int) floor((int) $left / 2));

    return ($budget >= WS_CARRY_SECONDS_MIN) ? $budget : 0;
}

/**
 * Whether a request only waits for its next carrier. One with no call begun
 * hangs in nothing. A job's whose call was begun was cut off with its
 * process or refused by the provider: it is asked again, and its attempts
 * end it. Pure.
 *
 * @param array $row ws_ai_requests: sent_at, claimed_at, ai_attempts, assist_job_id
 * @param int   $now
 * @return bool false once a day went by without a step
 */
function ws_request_waits_carrier($row, $now)
{
    if (!isset($row['ai_attempts']) || (max((int) ($row['sent_at'] ?? 0), (int) ($row['claimed_at'] ?? 0)) < (int) $now - WS_CARRY_WAIT)) {
        return false;
    }

    return ((int) $row['ai_attempts'] === 0) || ((int) ($row['assist_job_id'] ?? 0) > 0);
}

/**
 * Whether the site itself makes a request's calls: Pinegrap AI's and the
 * model assistants'. Claude and the application agents take theirs
 * elsewhere. Pure.
 *
 * @param array|null $request ws_ai_requests: agent
 * @return bool
 */
function ws_request_is_carried($request)
{
    $agent = (string) ($request['agent'] ?? '');

    return ($agent === 'ai') || (strpos($agent, 'model:') === 0);
}

/**
 * Adds the seconds a step took to its job's time at work: "Longest time" is
 * held against it, not against the clock, which also counts the wait for the
 * next tick.
 *
 * @param array $row     ws_ai_requests
 * @param int   $seconds
 */
function ws_request_worked($row, $seconds)
{
    if (((int) ($row['assist_job_id'] ?? 0) < 1) || ((int) $seconds < 1)) {
        return;
    }

    $id = (int) $row['id'];

    ws_assist_config_change((int) $row['assist_job_id'], function ($config) use ($id, $seconds) {
        $last = ws_request_worked_of($config, $id);
        $config['worked'] = (int) ($config['worked'] ?? 0) + (int) $seconds;
        $config['worked_last'] = array($id, $last + (int) $seconds);

        return $config;
    });
}

/**
 * The seconds a job's newest request was worked on; 0 for another one. Pure.
 *
 * @param array|null $config the job's
 * @param int        $id     ws_ai_requests
 * @return int
 */
function ws_request_worked_of($config, $id)
{
    $last = $config['worked_last'] ?? null;

    return (is_array($last) && ((int) ($last[0] ?? 0) === (int) $id)) ? (int) ($last[1] ?? 0) : 0;
}

/**
 * The seconds a job has used of its "Longest time": its time at work where
 * the site makes the calls, the clock for an assistant that works elsewhere.
 * Pure.
 *
 * @param array $job    ws_assist_jobs: assistant, started_at
 * @param array $config the job's
 * @param int   $now
 * @return int
 */
function ws_assist_time_used($job, $config, $now)
{
    return ws_request_is_carried(array('agent' => (string) ($job['assistant'] ?? '')))
        ? (int) ($config['worked'] ?? 0)
        : (int) $now - (int) ($job['started_at'] ?? 0);
}

/**
 * Whether the requests may be carried on now: not while the site is in
 * maintenance mode, is a demonstration or is being updated.
 *
 * @param int $now
 * @return bool
 */
function ws_requests_carry_may($now)
{
    if (pg_demo() || pg_maintenance_active()) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_guards.php');

    return !ws_keeper_updating($now);
}

/**
 * Whether a request of the site's own assistants is open: one small read.
 *
 * @return bool
 */
function ws_requests_open()
{
    return pg_schema_has('ws_ai_requests') && (bool) db_value("SELECT id FROM ws_ai_requests
        WHERE status IN ('queued', 'sent', 'running') AND (agent = 'ai' OR agent LIKE 'model:%') LIMIT 1");
}

/**
 * How far the open requests of the site's own assistants have come.
 *
 * @return string '' when none is open
 */
function ws_requests_stand()
{
    $row = db_item("SELECT COUNT(*) AS open, MAX(id) AS last, SUM(ai_steps) AS steps FROM ws_ai_requests
        WHERE status IN ('queued', 'sent', 'running') AND (agent = 'ai' OR agent LIKE 'model:%')");

    return (is_array($row) && ((int) $row['open'] > 0)) ? implode(' ', array_map('intval', $row)) : '';
}

/**
 * The boxes of the Site keeper's runs that are ready: a wake taken earlier in
 * this tick wrote its run only, and its request would wait for the next tick.
 *
 * @param int $now
 */
function ws_requests_keeper_boxes($now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');

    if (!pg_schema_has('ws_flow_run_steps') || !pg_site_keeper_works()) {
        return;
    }

    $runs = (array) db_values("SELECT DISTINCT r.id FROM ws_flow_run_steps s
        INNER JOIN ws_flow_runs r ON r.id = s.run_id INNER JOIN ws_flows f ON f.id = r.flow_id
        WHERE s.status = 'ready' AND s.ready_at <= '" . (int) $now . "' AND f.owner_id = '" . PG_SITE_KEEPER_ID . "' ORDER BY r.id LIMIT 5");

    if ($runs) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

        foreach ($runs as $run_id) {
            ws_flow_advance(WS_FLOW_BUDGET_TICK, (int) $run_id);
        }
    }
}

/**
 * The general job's turn for the assistants, before the scheduled job it
 * hands out. No call is saved for that job: it is left out of a tick whose
 * time the calls used up. A job due longest that had no turn three ticks in a
 * row goes first, and the requests after it; one half a day late does so in two
 * ticks of three (pg_cron_order_job_first(), ws_requests_carry_later()). The
 * count is written before the first call, so a tick the server cuts off in it
 * counts too.
 *
 * @return array waits (work of an assistant was carried on), dispatch (the scheduled job has its turn now)
 */
function ws_requests_carry_first()
{
    $now = time();

    if (!ws_requests_carry_may($now)) {
        return array('waits' => false, 'dispatch' => true);
    }

    $limit = ini_get('max_execution_time');

    try {
        ws_requests_keeper_boxes($now);

        if (!ws_requests_open()) {
            return array('waits' => false, 'dispatch' => true);
        }

        $count = pg_cron_order_now();
        $waited = pg_cron_order_waited();

        if (($waited === null) || !pg_cron_order_job_first($count, $waited)) {
            $left = pg_cron_time_left(2 * WS_CARRY_SECONDS);

            if ($waited !== null) {
                pg_cron_order_count(max(0, $count) + 1);
            }

            $moved = ws_requests_carry();

            if (pg_cron_time_left(2 * WS_CARRY_SECONDS) < (int) floor($left / WS_CARRY_ROOM)) {
                return array('waits' => $moved, 'dispatch' => false);
            }

            if ($moved) {
                return array('waits' => true, 'dispatch' => true);
            }

            pg_cron_order_count(0);
        } else {
            pg_cron_order_count(pg_cron_order_job_went($count, $waited));
        }

        return array('waits' => false, 'dispatch' => true);
    } finally {
        // A call sets a limit of its own; the scheduled job has the one the
        // process began with.
        if (($limit !== false) && (ini_get('max_execution_time') !== $limit)) {
            pg_time_limit((int) $limit);
        }
    }
}

/**
 * Has the general job carry the open requests on once it has done everything
 * else, the job it hands out included, where it did not before that job. A
 * handler that is added while the others run comes after all of them, so the
 * lock of that job is let go before a call that may take minutes.
 *
 * @param bool $asked false only asks whether it will
 * @return bool
 */
function ws_requests_carry_later($asked = true)
{
    static $kept = false;

    if ($asked && !$kept) {
        $kept = true;

        register_shutdown_function(function () {
            register_shutdown_function(function () {
                $error = error_get_last();

                // A process that ended on its memory or time begins nothing.
                if (!$error || !in_array($error['type'], array(E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR), true)) {
                    ws_requests_carry();
                }
            });
        });
    }

    return $kept;
}

/**
 * Carries the open requests on, the oldest first, while the tick's time
 * lasts, once a tick. A job that is not through is told so in its record.
 *
 * @return bool whether a request came further
 */
function ws_requests_carry()
{
    static $carried = false;

    $budget = ws_requests_carry_budget(pg_cron_time_left(2 * WS_CARRY_SECONDS), PHP_SAPI === 'cli');

    if ($carried || ($budget < 1) || !ws_requests_open() || !ws_requests_carry_may(time())) {
        return false;
    }

    $carried = true;

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    $until = time() + $budget;
    $began = ws_requests_stand();

    // One round takes twenty calls of an assistant at most, and a run of the
    // Site keeper may need more: another follows while the last one moved
    // something. One that found them held or under way elsewhere did not.
    do {
        $was = ws_requests_stand();
        ws_ai_kick(max(1, $until - time()));
        $stand = ws_requests_stand();
    } while ((time() < $until) && ($stand !== '') && ($stand !== $was));

    foreach ((array) db_items("SELECT r.id, j.id AS job_id, j.log FROM ws_ai_requests r INNER JOIN ws_assist_jobs j ON j.id = r.assist_job_id
        WHERE r.status IN ('sent', 'running') AND r.ai_steps > 0 AND r.ai_attempts = 0 AND (r.agent = 'ai' OR r.agent LIKE 'model:%') ORDER BY r.id LIMIT 20") as $row) {
        $lines = ws_assist_log_lines((string) $row['log']);

        if ((string) (end($lines)['kind'] ?? '') !== 'waits_tick') {
            ws_assist_log((int) $row['job_id'], 'waits_tick');
        }
    }

    return $stand !== $began;
}

/**
 * What a job left half done and the Site keeper's own upkeep, on a site
 * where the Workspace's scheduled job, which does them too, has not run for
 * a while: a proposal whose write was cut off, the notebook, the look back
 * at mended pages.
 *
 * @param int $now
 * @return bool whether it looked
 */
function ws_carry_upkeep($now)
{
    $last = pg_config_text(WS_CARRY_UPKEEP_ROW);

    // A time ahead of the clock, which was set back since, holds nothing up.
    if ((((int) $last <= (int) $now) && ((int) $last > (int) $now - WS_CARRY_UPKEEP))
        || ((int) db_value("SELECT last_run_at FROM cron_runs WHERE job_name = 'workspace_recurring_job'") > (int) $now - 2 * WS_CARRY_UPKEEP)
        || !pg_config_text_claim(WS_CARRY_UPKEEP_ROW, $last, (string) (int) $now)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    ws_change_sweep_stuck(50);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_upkeep.php');
    ws_keeper_upkeep($now);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_mend.php');
    ws_keeper_mends_look($now);

    return true;
}
