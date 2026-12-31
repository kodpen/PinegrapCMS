<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Site keeper's own calls to the Pinegrap AI gateway: the mark by which
 * the gateway takes them from the keeper's extra allowance, what is left of
 * that allowance, and how the keeper goes on with it while the day's hold
 * (ai_allowance.php) stops everybody else. Loaded only where a request of
 * the keeper's job is met.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_allowance.php');

// ----------------------------------------------------------------------------
// The mark
// ----------------------------------------------------------------------------

/**
 * Whether the call made now is the keeper's own. ws_ai_kick() sets it around
 * a step of the keeper's request (ws_keeper_gateway_run()); it is off
 * everywhere else.
 *
 * @param bool|null $set with an argument, the mark from now on
 * @return bool
 */
function ws_keeper_gateway_mark($set = null)
{
    static $mark = false;

    if ($set !== null) {
        $mark = (bool) $set;
    }

    return $mark;
}

/**
 * Runs $work with the mark on or off and puts back what was there before,
 * also when $work throws.
 *
 * @param bool     $mark
 * @param callable $work
 * @return mixed what $work returns
 */
function ws_keeper_gateway_run($mark, $work)
{
    $was = ws_keeper_gateway_mark();
    ws_keeper_gateway_mark($mark);

    try {
        return $work();
    } finally {
        ws_keeper_gateway_mark($was);
    }
}

/**
 * The header of a call to the gateway, for the two addresses that spend. Pure
 * but for the mark.
 *
 * @param string $method GET | POST
 * @param string $path   after /v1
 * @return string[]
 */
function ws_keeper_gateway_headers($method, $path)
{
    return (ws_keeper_gateway_mark() && ($method === 'POST') && in_array($path, array('/chat/completions', '/search'), true))
        ? array('X-Pinegrap-Actor: site-keeper') : array();
}

/**
 * The requests that are the keeper's own, as a condition on ws_ai_requests:
 * asked by the keeper, for a job of the keeper. A question a person asked on
 * the job's card is that person's.
 *
 * @return string starts with a space
 */
function ws_keeper_gateway_sql()
{
    return " AND requested_by = '" . PG_SITE_KEEPER_ID . "' AND assist_job_id IN (SELECT id FROM ws_assist_jobs WHERE actor_id = '" . PG_SITE_KEEPER_ID . "')";
}

/**
 * Is a request the keeper's own? Read from the site's rows, not from the
 * array given.
 *
 * @param array $row ws_ai_requests, with id
 * @return bool
 */
function ws_keeper_gateway_is($row)
{
    return ((int) ($row['id'] ?? 0) > 0)
        && ((int) db_value("SELECT id FROM ws_ai_requests WHERE id = '" . (int) $row['id'] . "'" . ws_keeper_gateway_sql()) > 0);
}

// ----------------------------------------------------------------------------
// The extra allowance
// ----------------------------------------------------------------------------

/**
 * What is left of the keeper's extra allowance today. A figure kept from a
 * day that has ended tells nothing of this one. Pure.
 *
 * @param array|null $quota pg_ai_quota()
 * @param int        $now
 * @return int
 */
function ws_keeper_extra_left($quota, $now)
{
    if (!is_array($quota) || empty($quota['enabled']) || !isset($quota['site_keeper'])
        || (((int) $quota['resets_at'] > 0) && ((int) $now >= (int) $quota['resets_at']))) {
        return 0;
    }

    return max(0, (int) $quota['site_keeper']['extra_tokens'] - (int) $quota['site_keeper']['extra_used']);
}

/**
 * Whether the day is spent for the keeper: the licence's day is, and what is
 * left of the extra allowance is less than it needs. Pure.
 *
 * @param array|null $quota pg_ai_quota()
 * @param int        $needs the tokens of the work, 1 for any
 * @param int        $now
 * @return bool
 */
function ws_keeper_day_spent($quota, $needs, $now)
{
    return ws_assist_tokens_spent('', $quota, $now) && (ws_keeper_extra_left($quota, $now) < max(1, (int) $needs));
}

/**
 * Whether the keeper's extra allowance still lasts beside a spent day: more
 * of it is left than at its own last refusal under the hold that stands, as
 * what is left then was too little for its call.
 *
 * @return bool
 */
function ws_keeper_extra_lasts()
{
    $left = ws_keeper_extra_left(pg_ai_quota(), time());

    if ($left < 1) {
        return false;
    }

    $hold = ws_ai_config(true)['hold_until'];
    $kept = ws_ai_allowance_hold_read(ws_ai_allowance_hold_text());

    return $left > ((($hold > time()) && ($kept['until'] === (int) $hold)) ? $kept['extra'] : 0);
}

/**
 * May the keeper go on under the day's hold? While more of its extra
 * allowance is left than at its own last refusal (a call that did not fit
 * would only be refused again), and its own wait after a failed call is
 * over. Pure.
 *
 * @param array      $kept  ws_ai_allowance_hold_read()
 * @param int        $hold  config.ws_ai_hold_until
 * @param array|null $quota pg_ai_quota()
 * @param int        $now
 * @return bool
 */
function ws_keeper_hold_passes($kept, $hold, $quota, $now)
{
    return ((int) $hold > 0) && ((int) $kept['until'] === (int) $hold) && ((int) $kept['wait'] <= (int) $now)
        && (ws_keeper_extra_left($quota, $now) > (int) $kept['extra']);
}

/**
 * ws_keeper_hold_passes() for the hold that stands now.
 *
 * @param int $hold config.ws_ai_hold_until
 * @return bool
 */
function ws_keeper_goes_on($hold)
{
    return ws_keeper_hold_passes(ws_ai_allowance_hold_read(ws_ai_allowance_hold_text()), $hold, pg_ai_quota(), time());
}

/**
 * Which waiting requests a refusal of the day's tokens closes, as a further
 * condition: the keeper's own alone when the keeper was refused under a day's
 * hold that stood already, and everybody's but the keeper's when somebody
 * else was refused and the keeper still has an allowance. Asked before the
 * hold is written.
 *
 * @return string '' for every request
 */
function ws_keeper_refused_sql()
{
    $now = time();

    if (ws_keeper_gateway_mark()) {
        $hold = ws_ai_config(true)['hold_until'];

        return (($hold > $now) && ws_ai_allowance_holds($hold)) ? ws_keeper_gateway_sql() : '';
    }

    return (ws_keeper_extra_left(pg_ai_quota(), $now) > 0) ? ' AND NOT (1 = 1' . ws_keeper_gateway_sql() . ')' : '';
}

/**
 * Keeps the keeper's own wait after a failed call it made while the day's
 * hold stands, so that the hold everybody waits for is not made shorter; 0
 * after an answer, which ends the wait and not that hold.
 *
 * @param int $seconds
 * @return bool false when the call was not the keeper's under the day's hold
 */
function ws_keeper_wait($seconds)
{
    $hold = ws_ai_config(true)['hold_until'];

    if (!ws_keeper_gateway_mark() || ($hold <= time()) || !ws_ai_allowance_holds($hold)) {
        return false;
    }

    $kept = ws_ai_allowance_hold_read(ws_ai_allowance_hold_text());
    $wait = ((int) $seconds > 0) ? time() + (int) $seconds : 0;

    if ($wait !== $kept['wait']) {
        pg_config_text_save('ws_ai_allowance_hold', json_encode(array('wait' => $wait) + $kept));
    }

    return true;
}

/**
 * The end of the hold a failed call of the keeper left: its own wait while
 * the day's hold stands and the keeper has an extra allowance, else the
 * site's hold.
 *
 * @param int $hold config.ws_ai_hold_until
 * @return int 0 for none
 */
function ws_keeper_failed_until($hold)
{
    return (((int) $hold > time()) && isset(pg_ai_quota()['site_keeper']) && ws_ai_allowance_holds($hold))
        ? ws_ai_allowance_hold_read(ws_ai_allowance_hold_text())['wait'] : (int) $hold;
}
