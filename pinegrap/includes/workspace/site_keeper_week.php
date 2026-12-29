<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Site keeper's week ahead: which wakes are due and "Skip",
 * which holds one of them; what a duty costs in a month against its estimate;
 * and "Copy the duties", their text and rhythm as one text for another site.
 * A preview asks for nothing: no answer means that the duty goes on.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_duties.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_wakes.php');

/** The row of config_text with the skipped wakes: duty key => times. */
define('WS_KEEPER_SKIPS_ROW', 'ws_site_keeper_skips');

/** Wakes of one duty the week names one by one; a duty with more is told as a rhythm. */
define('WS_KEEPER_WEEK_WAKES', 14);

/** The mark and the shape of copied duties. */
define('WS_KEEPER_COPY_MARK', 'pinegrap-site-keeper-duties');
define('WS_KEEPER_COPY_VERSION', 1);

// ----------------------------------------------------------------------------
// This week
// ----------------------------------------------------------------------------

/**
 * The times a rhythm falls on after a moment. Pure but for the scheduler's
 * own reads.
 *
 * @param array $rule  type at with its first day
 * @param int   $from
 * @param int   $to
 * @param int   $most
 * @return int[]
 */
function ws_keeper_wake_times($rule, $from, $to, $most)
{
    $times = array();

    for ($at = ws_scheduled_next_run($rule, (int) $from); ($at > 0) && ($at < (int) $to) && (count($times) < (int) $most); $at = ws_scheduled_next_run($rule, $at)) {
        $times[] = $at;
    }

    return $times;
}

/**
 * "This week": every allowed duty with the wakes of the next seven days.
 *
 * @param array $keeper ws_site_keeper()
 * @param int   $now
 * @return array[] key, name, does, paused (bool), often (more wakes than are
 *                 named), wakes (at, skipped), events (names of what wakes it),
 *                 made (false where its times are the plan's alone and no row starts it)
 */
function ws_keeper_week($keeper, $now)
{
    $plan = ws_keeper_permission($keeper)['allowed'];
    $paused = ws_keeper_stops($keeper['id'])['stops']['paused'];
    $skips = ws_keeper_skips($keeper['id'])['skips'];
    $rules = $plan ? ws_site_keeper_wake_rules() : array();
    $out = array();

    foreach ($plan ? $plan['duties'] : array() as $duty) {
        if (!$duty['can']) {
            continue;
        }

        $line = array('key' => $duty['key'], 'name' => ws_site_keeper_duty_name($duty), 'does' => $duty['does'], 'paused' => isset($paused[$duty['key']]), 'often' => false, 'wakes' => array(), 'events' => array());
        $times = array();
        $planned = array();

        foreach ($duty['wakes'] as $wake) {
            if ($wake['type'] === 'event') {
                $line['events'][] = $wake['event'];
            } else {
                $planned[] = array('rule' => $wake + array('date' => ws_site_keeper_duty_date($wake, (int) $keeper['allowed_at'])), 'next_at' => 0);
            }
        }

        $line['made'] = !$planned || !empty($rules[$duty['key']]);

        // The rows the scheduler starts by, as a time that is skipped has to be
        // the one it asks with; the plan's own while the duty has none.
        foreach ($rules[$duty['key']] ?? $planned as $row) {
            $due = (int) $row['next_at'];
            $first = (($due > (int) $now) && ($due < (int) $now + 7 * 86400)) ? array($due) : array();
            $next = array_merge($first, ws_keeper_wake_times($row['rule'], max($due, (int) $now), (int) $now + 7 * 86400, WS_KEEPER_WEEK_WAKES + 1));
            $line['often'] = $line['often'] || (count($next) > WS_KEEPER_WEEK_WAKES);
            $times = array_merge($times, $next);
        }

        $times = array_unique($times);
        sort($times);

        foreach (array_slice($times, 0, WS_KEEPER_WEEK_WAKES) as $at) {
            $line['wakes'][] = array('at' => $at, 'skipped' => in_array($at, $skips[$duty['key']] ?? array(), true));
        }

        $out[] = $line;
    }

    return $out;
}

/**
 * The skipped wakes, read anew, with the text they stand in.
 *
 * @param int $keeper_id another keeper's count as none
 * @return array text, skips (key => times)
 */
function ws_keeper_skips($keeper_id)
{
    $text = ws_keeper_text_now(WS_KEEPER_SKIPS_ROW);
    $kept = json_decode($text, true);
    $skips = array();

    if (is_array($kept) && ((int) ($kept['keeper'] ?? 0) === (int) $keeper_id)) {
        foreach ((array) ($kept['skips'] ?? array()) as $key => $times) {
            $skips[$key] = array_map('intval', (array) $times);
        }
    }

    return array('text' => $text, 'skips' => $skips);
}

/**
 * The first start of a duty that is not skipped. Pure but for the scheduler's
 * own reads.
 *
 * @param array[] $rows  of one duty, ws_site_keeper_wake_rules()
 * @param int[]   $skips its skipped times
 * @return int 0 for none
 */
function ws_keeper_wake_unskipped($rows, $skips)
{
    $first = array();

    foreach ($rows as $row) {
        // No more times are skipped than the list holds, so the loop ends.
        for ($at = (int) $row['next_at']; ($at > 0) && in_array($at, $skips, true); $at = ws_scheduled_next_run($row['rule'], $at)) {
            continue;
        }

        if ($at > 0) {
            $first[] = $at;
        }
    }

    return $first ? min($first) : 0;
}

/**
 * "Skip" beside a wake of the week, or its taking back. Times that are past
 * for two days go with the write.
 *
 * @param array|null $viewer
 * @param string     $key  the duty's
 * @param int        $at   the wake's time
 * @param bool       $skip
 * @param int        $now
 * @return array ok, error
 */
function ws_keeper_skip($viewer, $key, $at, $skip, $now)
{
    if (!ws_site_keeper_may($viewer)) {
        return array('ok' => false, 'error' => lang('Only an administrator sets up or changes the Site keeper.'));
    }

    $keeper = ws_site_keeper();
    $known = false;

    foreach (($keeper && $keeper['living']) ? ws_keeper_week($keeper, $now) : array() as $line) {
        $known = $known || (((string) $line['key'] === (string) $key) && in_array((int) $at, array_column($line['wakes'], 'at'), true));
    }

    for ($try = 0; $known && ($try < 5); $try++) {
        $was = ws_keeper_skips($keeper['id']);
        $next = array();

        foreach ($was['skips'] + array($key => array()) as $of => $times) {
            $times = array_filter($times, function ($time) use ($now) {
                return $time > (int) $now - 2 * 86400;
            });

            if ((string) $of === (string) $key) {
                $times = array_diff($times, array((int) $at));

                if ($skip) {
                    $times[] = (int) $at;
                }
            }

            if ($times) {
                $next[$of] = array_values($times);
            }
        }

        if (($next === $was['skips']) || pg_config_text_claim(WS_KEEPER_SKIPS_ROW, $was['text'], (string) json_encode(array('keeper' => $keeper['id'], 'skips' => (object) $next)))) {
            return array('ok' => true, 'error' => '');
        }
    }

    return array('ok' => false, 'error' => lang('The Site keeper has changed in the meantime. Look again.'));
}

/**
 * Whether the wake a duty's start stands for was skipped. A late tick asks
 * with the time the start was due, not with the time it is. Only a start at
 * its own time can be: an event, a single wake or a person comes through the
 * same row, whose next time is still ahead.
 *
 * @param array $graph the flow's live version
 * @param array $row   the start's row (next_run_at)
 * @param array $fill  what started it (ws_flow_anchor_start())
 * @param int   $now
 * @return bool
 */
function ws_keeper_wake_skipped($graph, $row, $fill, $now)
{
    $due = (int) ($row['next_run_at'] ?? 0);

    if (($due <= 0) || ($due > (int) $now) || !empty($fill['by_hand']) || ((string) ($fill['event'] ?? '') !== '') || ((string) ($fill['start_key'] ?? '') !== '')) {
        return false;
    }

    $keeper = ws_site_keeper();

    return $keeper && in_array($due, ws_keeper_skips($keeper['id'])['skips'][ws_site_keeper_duty_of($graph)] ?? array(), true);
}

// ----------------------------------------------------------------------------
// What it costs
// ----------------------------------------------------------------------------

/**
 * About how often a duty wakes in a month of 30 days. Pure.
 *
 * @param array $duty ws_keeper_duty()
 * @return float
 */
function ws_keeper_runs_month($duty)
{
    $runs = 0.0;

    foreach ($duty['can'] ? $duty['wakes'] : array() as $wake) {
        $every = max(1, (int) ($wake['every'] ?? 1));

        switch (($wake['type'] === 'event') ? 'event' : $wake['repeat']) {
            case 'event':
                $runs += 30 * $duty['events_day'];
                break;

            case 'minutes':
                $runs += 30 * 1440 / $every;
                break;

            case 'hourly':
                $runs += 30 * 24 / $every;
                break;

            case 'workdays':
                $runs += 30 * 5 / 7;
                break;

            case 'weekly':
                $runs += 30 / 7 * count($wake['days']) / $every;
                break;

            case 'monthly':
                $runs += 1 / $every;
                break;

            default:
                $runs += 30 / $every;
        }
    }

    return $runs;
}

/**
 * What a duty is estimated to take in a month. Pure.
 *
 * @param array $duty ws_keeper_duty()
 * @return array runs, tokens
 */
function ws_keeper_cost_expected($duty)
{
    $runs = ws_keeper_runs_month($duty);

    return array('runs' => (int) ceil($runs), 'tokens' => (int) ceil($runs * $duty['tokens_run']));
}

/**
 * What each allowed duty is estimated to cost in a month and what it cost in
 * the last 30 days, in tokens, without the runs a person asked for
 * (site_keeper_person.php). The site knows no price of a token, so no
 * money is told.
 *
 * @param array $plan ws_keeper_plan()
 * @param int   $now
 * @return array key => runs, tokens (the estimate), spent, over (more than
 *               twice the estimate)
 */
function ws_keeper_cost($plan, $now)
{
    $spent = array_column((array) db_items("SELECT node_id, SUM(tokens_in + tokens_out) AS tokens FROM ws_assist_jobs
        WHERE actor_id = '" . PG_SITE_KEEPER_ID . "' AND trial = 0 AND COALESCE(config, '') NOT LIKE '%\"asked_by\":%' AND started_at >= '" . ((int) $now - 30 * 86400) . "' GROUP BY node_id"), 'tokens', 'node_id');
    $out = array();

    foreach ($plan['duties'] as $duty) {
        if ($duty['can']) {
            $expected = ws_keeper_cost_expected($duty);
            $used = (int) ($spent['d_' . $duty['key']] ?? 0);
            $out[$duty['key']] = $expected + array('spent' => $used, 'over' => ($used > 2 * $expected['tokens']));
        }
    }

    return $out;
}

/**
 * The estimate of a duty in a sentence. Pure but for lang().
 *
 * @param array $cost one of ws_keeper_cost()
 * @return string
 */
function ws_keeper_cost_said($cost)
{
    return lang(array('string' => 'About {var:1} runs and {var:2} tokens a month.', 'vars' => array(pg_format_number($cost['runs'], 0), pg_format_number($cost['tokens'], 0))));
}

// ----------------------------------------------------------------------------
// "Copy the duties"
// ----------------------------------------------------------------------------

/**
 * The duties as a text for another site: their words and rhythm, and how the
 * site speaks. No right, address, number of a record or name goes with it: an
 * event keeps its kind and loses the form and the channel it was tied to. Pure.
 *
 * @param array|null $plan  ws_keeper_plan()
 * @param string     $voice ws_content_rules(): the site's own text, '' for none
 * @return string
 */
function ws_keeper_duties_copy($plan, $voice = '')
{
    $duties = array();

    foreach ($plan ? $plan['duties'] : array() as $duty) {
        $wakes = array();

        foreach ($duty['wakes'] as $wake) {
            $wakes[] = array_diff_key($wake, array('page_id' => 1, 'channel_id' => 1));
        }

        $duties[] = array('name' => $duty['name'], 'text' => $duty['text'], 'wakes' => $wakes);
    }

    return (string) json_encode(array(WS_KEEPER_COPY_MARK => WS_KEEPER_COPY_VERSION, 'duties' => $duties) + ((trim((string) $voice) !== '') ? array('voice' => (string) $voice) : array()),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_PARTIAL_OUTPUT_ON_ERROR);
}

/**
 * Pasted duties, for step 2 of the set-up. They are a person's words from
 * elsewhere and allow nothing: this site's keeper works out its own plan.
 * The other site's Content rules come as a text to propose for this site's:
 * they are written nowhere here, and one that is too long is named and left
 * out, not cut. Pure but for lang().
 *
 * @param string $text
 * @return array ok, error, duties (name, text, wakes), voice, voice_error
 */
function ws_keeper_duties_paste($text)
{
    $kept = (strlen((string) $text) <= 500000) ? json_decode(trim((string) $text), true) : null;
    $duties = array();

    if (!is_array($kept) || ((int) ($kept[WS_KEEPER_COPY_MARK] ?? 0) !== WS_KEEPER_COPY_VERSION) || !is_array($kept['duties'] ?? null)) {
        return array('ok' => false, 'error' => lang('This is no text of copied duties.'), 'duties' => array(), 'voice' => '', 'voice_error' => '');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/content_rules.php');
    $rules = ws_content_rules_check($kept['voice'] ?? '');

    foreach (array_slice($kept['duties'], 0, WS_KEEPER_DUTIES_MAX) as $duty) {
        $words = (is_array($duty) && is_string($duty['text'] ?? null)) ? mb_substr(trim($duty['text']), 0, WS_KEEPER_DUTY_TEXT_MAX) : '';

        if ($words !== '') {
            $wakes = array_values(array_filter(array_map('ws_keeper_wake', is_array($duty['wakes'] ?? null) ? array_slice($duty['wakes'], 0, WS_KEEPER_WAKES_MAX) : array())));
            $duties[] = array('name' => ws_scheduled_draft_line($duty['name'] ?? '', 80), 'text' => $words, 'wakes' => $wakes);
        }
    }

    return array('ok' => (bool) $duties, 'error' => $duties ? '' : lang('This is no text of copied duties.'), 'duties' => $duties,
        'voice' => $rules['ok'] ? $rules['text'] : '', 'voice_error' => $rules['error']);
}
