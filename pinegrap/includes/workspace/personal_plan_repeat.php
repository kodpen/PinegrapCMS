<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - repeating personal plans: every day, week, month or year,
 * until a day or for a number of times. The rule sits on the plan's own row
 * (repeat_frequency, repeat_interval, repeat_until, repeat_count); each time
 * is worked out on every read from the plan's first time, moved by whole
 * calendar days so a time of day survives a clock change. A time deleted or
 * changed alone ("This one") leaves its day in ws_personal_plan_skips; a
 * changed one becomes a plan of its own naming its series (repeat_of). A
 * series cut on a short month's last day keeps the day of the month it
 * repeats on (repeat_day, ws_personal_plan_kept_day()).
 *
 * The times are read only from rows the plan's gate let through
 * (ws_personal_plan_can_see()): a time is the plan itself, on another day.
 * A roadmap does not repeat.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/repeat_date.php');

/** The most times a reader is given at once. */
const WS_PERSONAL_PLAN_TIMES_MAX = 1000;

/** The most times "for N times" may ask for. */
const WS_PERSONAL_PLAN_REPEAT_COUNT_MAX = 999;

/** The longest step between two times, in units. */
const WS_PERSONAL_PLAN_REPEAT_INTERVAL_MAX = 99;

/**
 * Whether the database has the repeat columns and the skipped days
 * (2026.11.0, 11.0.209).
 *
 * @return bool
 */
function ws_personal_plan_repeat_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('ws_personal_plans_ready') && ws_personal_plans_ready()
            && pg_schema_has('ws_personal_plans', 'repeat_frequency') && pg_schema_has('ws_personal_plan_skips');
    }

    return $ready;
}

/**
 * Whether the database has the kept day of the month (2026.11.0, 11.0.460).
 *
 * @return bool
 */
function ws_personal_plan_repeat_day_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = ws_personal_plan_repeat_ready() && pg_schema_has('ws_personal_plans', 'repeat_day');
    }

    return $ready;
}

/**
 * The frequencies a plan may repeat by.
 *
 * @return string[]
 */
function ws_personal_plan_repeat_frequencies()
{
    return array('daily', 'weekly', 'monthly', 'yearly');
}

/**
 * Whether a plan row repeats. Pure.
 *
 * @param array $plan
 * @return bool
 */
function ws_personal_plan_repeats($plan)
{
    return is_array($plan) && in_array((string) ($plan['repeat_frequency'] ?? ''), ws_personal_plan_repeat_frequencies(), true);
}

/**
 * A rule with its step in words: "Every week", "Every 2 weeks".
 *
 * @param string $frequency
 * @param int    $interval
 * @return string '' for a plan that does not repeat
 */
function ws_personal_plan_repeat_label($frequency, $interval)
{
    $interval = max(1, (int) $interval);

    switch ($frequency) {
        case 'daily':
            return ($interval === 1) ? lang('Every day') : lang(array('string' => 'Every {var:1} days', 'vars' => $interval));

        case 'weekly':
            return ($interval === 1) ? lang('Every week') : lang(array('string' => 'Every {var:1} weeks', 'vars' => $interval));

        case 'monthly':
            return ($interval === 1) ? lang('Every month') : lang(array('string' => 'Every {var:1} months', 'vars' => $interval));

        case 'yearly':
            return ($interval === 1) ? lang('Every year') : lang(array('string' => 'Every {var:1} years', 'vars' => $interval));
    }

    return '';
}

/**
 * The shortest and the longest step of a rule, in days. Pure.
 *
 * @param string $frequency
 * @param int    $interval
 * @return int[] array(shortest, longest)
 */
function ws_personal_plan_repeat_step_days($frequency, $interval)
{
    $interval = max(1, (int) $interval);
    $units = array('daily' => array(1, 1), 'weekly' => array(7, 7), 'monthly' => array(28, 31), 'yearly' => array(365, 366));
    $unit = $units[$frequency] ?? array(1, 1);

    return array($unit[0] * $interval, $unit[1] * $interval);
}

/**
 * The day of the k-th time (k = 0 is the first). A month or a year with no
 * such day takes its last day, as task series do. Pure.
 *
 * @param string $first     Y-m-d
 * @param string $frequency
 * @param int    $interval
 * @param int    $k
 * @param int    $day       ws_personal_plan_kept_day(); 0 when the first
 *                          day says it
 * @return string Y-m-d
 */
function ws_personal_plan_repeat_day($first, $frequency, $interval, $k, $day = 0)
{
    // A rule that is none of the first three is a yearly one here.
    $frequency = in_array($frequency, array('daily', 'weekly', 'monthly'), true) ? $frequency : 'yearly';

    return pg_repeat_date($first, $frequency, $interval, $k, ((int) $day > 0) ? (int) $day : null);
}

/**
 * The day of the month a monthly or yearly plan repeats on when its first
 * day does not say it: the 31st of a series that starts on 28 February
 * because it was cut there. 0 when the first day says it, as on every plan
 * whose first day is not its month's last. The one reader of repeat_day.
 * Pure.
 *
 * @param array $plan starts_at, repeat_frequency, repeat_day
 * @return int 0, or 29 to 31
 */
function ws_personal_plan_kept_day($plan)
{
    $day = is_array($plan) ? (int) ($plan['repeat_day'] ?? 0) : 0;

    if (($day < 1) || ($day > 31) || !in_array((string) ($plan['repeat_frequency'] ?? ''), array('monthly', 'yearly'), true)) {
        return 0;
    }

    $first = (int) date('j', (int) $plan['starts_at']);

    return (($day > $first) && ($first === (int) date('t', (int) $plan['starts_at']))) ? $day : 0;
}

/**
 * The kept day of a series after a change: the one it had while its first
 * day, frequency and step are the same, whatever else changed; 0 otherwise.
 * Pure.
 *
 * @param array $from the series before
 * @param array $to   the series after (starts_at, rule)
 * @return int
 */
function ws_personal_plan_kept_day_after($from, $to)
{
    if (!ws_personal_plan_repeats($from) || !ws_personal_plan_repeats($to) || ws_personal_plan_rule_changed($from, $to)
        || (date('Y-m-d', (int) $from['starts_at']) !== date('Y-m-d', (int) $to['starts_at']))) {
        return 0;
    }

    return ws_personal_plan_kept_day($from);
}

/**
 * The k-th time of a plan: its start and end moved by as many calendar days
 * as its day lies after the first. Pure.
 *
 * @param array $plan ws_personal_plans row with a rule
 * @param int   $k
 * @return array k, day (Y-m-d), starts_at, ends_at
 */
function ws_personal_plan_time($plan, $k)
{
    $first = date('Y-m-d', (int) $plan['starts_at']);
    $day = ws_personal_plan_repeat_day($first, (string) $plan['repeat_frequency'], (int) $plan['repeat_interval'], $k, ws_personal_plan_kept_day($plan));
    $days = (int) round((gmmktime(0, 0, 0, (int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4))
        - gmmktime(0, 0, 0, (int) substr($first, 5, 2), (int) substr($first, 8, 2), (int) substr($first, 0, 4))) / 86400);
    $move = function ($ts) use ($days) {
        return ($days === 0) ? (int) $ts : (int) strtotime(date('Y-m-d H:i:s', (int) $ts) . ' +' . $days . ' days');
    };

    $starts_at = $move($plan['starts_at']);
    $ends_at = $move($plan['ends_at']);

    // A start inside the hour the clocks skip moves an hour on, past an end
    // that does exist: such a time keeps the first time's length instead.
    if ($ends_at <= $starts_at) {
        $ends_at = $starts_at + max(0, (int) $plan['ends_at'] - (int) $plan['starts_at']);
    }

    return array('k' => (int) $k, 'day' => $day, 'starts_at' => $starts_at, 'ends_at' => $ends_at);
}

/**
 * The times of a plan touching a span (end exclusive), skipped days left
 * out. A plan that does not repeat has its one time. Pure.
 *
 * @param array    $plan
 * @param int      $from_ts
 * @param int      $to_ts
 * @param string[] $skips days (Y-m-d) taken out of the series
 * @param int      $limit
 * @return array[] ws_personal_plan_time() rows
 */
function ws_personal_plan_times($plan, $from_ts, $to_ts, $skips = array(), $limit = WS_PERSONAL_PLAN_TIMES_MAX)
{
    if (!ws_personal_plan_repeats($plan)) {
        return (((int) $plan['starts_at'] < $to_ts) && ((int) $plan['ends_at'] > $from_ts))
            ? array(array('k' => 0, 'day' => date('Y-m-d', (int) $plan['starts_at']), 'starts_at' => (int) $plan['starts_at'], 'ends_at' => (int) $plan['ends_at']))
            : array();
    }

    $until = (int) ($plan['repeat_until'] ?? 0);
    $length = max(0, (int) $plan['ends_at'] - (int) $plan['starts_at']);
    $longest = ws_personal_plan_repeat_step_days((string) $plan['repeat_frequency'], (int) $plan['repeat_interval'])[1];
    // The first time that may touch the span: never later than the real one.
    $k = max(0, (int) floor(($from_ts - $length - (int) $plan['starts_at']) / ($longest * 86400)) - 1);
    $skipped = array_flip($skips);
    $out = array();

    for ($guard = 0; $guard < 100000; $guard++, $k++) {
        $time = ws_personal_plan_time($plan, $k);

        if (($time['starts_at'] >= $to_ts) || (($until > 0) && ($time['starts_at'] >= $until))) {
            break;
        }

        if (($time['ends_at'] > $from_ts) && !isset($skipped[$time['day']])) {
            $out[] = $time;

            if (count($out) >= $limit) {
                break;
            }
        }
    }

    return $out;
}

/**
 * Whether a series still has a time that is not skipped. A plan that does
 * not repeat is its own time. Pure.
 *
 * @param array    $plan
 * @param string[] $skips
 * @return bool
 */
function ws_personal_plan_has_time($plan, $skips = array())
{
    if (!ws_personal_plan_repeats($plan)) {
        return true;
    }

    return !empty(ws_personal_plan_times($plan, (int) $plan['starts_at'], PHP_INT_MAX, $skips, 1));
}

/**
 * The time of a plan that starts on a day, or null. Pure.
 *
 * @param array    $plan
 * @param string   $day   Y-m-d
 * @param string[] $skips
 * @return array|null
 */
function ws_personal_plan_time_on($plan, $day, $skips = array())
{
    $ts = strtotime($day . ' 00:00:00');

    foreach (ws_personal_plan_times($plan, $ts, $ts + 86400 * 2, $skips, 5) as $time) {
        if ($time['day'] === $day) {
            return $time;
        }
    }

    return null;
}

/**
 * Where a series ends (repeat_until): the end of its last time, 0 for no
 * end. Worked out on save from a last day or a number of times, so readers
 * never count. Pure.
 *
 * @param array  $plan  starts_at, ends_at, repeat_frequency, repeat_interval,
 *                      repeat_day
 * @param string $end   never, until or count
 * @param string $day   the last day a time may start on (until)
 * @param int    $count the number of times (count)
 * @return int|array the moment, or array('error' => text)
 */
function ws_personal_plan_repeat_until($plan, $end, $day, $count)
{
    if ($end === 'count') {
        return ws_personal_plan_time($plan, max(1, (int) $count) - 1)['ends_at'];
    }

    if ($end !== 'until') {
        return 0;
    }

    $first = date('Y-m-d', (int) $plan['starts_at']);

    if ($day < $first) {
        return array('error' => lang('The repeat cannot end before the plan starts.'));
    }

    $shortest = ws_personal_plan_repeat_step_days((string) $plan['repeat_frequency'], (int) $plan['repeat_interval'])[0];
    $span = (int) round((strtotime($day . ' 12:00:00') - strtotime($first . ' 12:00:00')) / 86400);
    $k = (int) floor($span / $shortest) + 1;

    // From the highest k that may still start on or before the day, back.
    for (; $k > 0; $k--) {
        $time = ws_personal_plan_time($plan, $k);

        if ($time['day'] <= $day) {
            return $time['ends_at'];
        }
    }

    return ws_personal_plan_time($plan, 0)['ends_at'];
}

/**
 * A plan's length on the wall clock, in seconds: the local date and time of
 * its end less those of its start, so an all-day plan on a day with a clock
 * change lasts 86400. Pure.
 *
 * @param array $plan starts_at, ends_at
 * @return int
 */
function ws_personal_plan_wall_length($plan)
{
    $wall = function ($ts) {
        return gmmktime((int) date('G', $ts), (int) date('i', $ts), (int) date('s', $ts), (int) date('n', $ts), (int) date('j', $ts), (int) date('Y', $ts));
    };

    return $wall((int) $plan['ends_at']) - $wall((int) $plan['starts_at']);
}

/**
 * Reads and checks the rule the drawer sends, for a plan already cleaned by
 * ws_personal_plan_clean(). Pure.
 *
 * @param array $clean the clean plan (starts_at, ends_at)
 * @param array $data  repeat ('' none, daily, weekly, monthly, yearly),
 *                     repeat_every, repeat_end (never, until, count),
 *                     repeat_until (Y-m-d), repeat_count
 * @param array|null $from the series the plan goes on from, whose day of
 *                     the month it keeps while its day and rule are the
 *                     same; never read from $data
 * @return array repeat_frequency, repeat_interval, repeat_until,
 *               repeat_count, repeat_day; or error
 */
function ws_personal_plan_repeat_clean($clean, $data, $from = null)
{
    $text = function ($value) {
        return is_scalar($value) ? trim((string) $value) : '';
    };
    $frequency = $text($data['repeat'] ?? '');
    $none = array('repeat_frequency' => '', 'repeat_interval' => 1, 'repeat_until' => 0, 'repeat_count' => 0, 'repeat_day' => 0);

    if ($frequency === '') {
        return $none;
    }

    if (!in_array($frequency, ws_personal_plan_repeat_frequencies(), true)) {
        return array('error' => lang('Choose how the plan repeats.'));
    }

    $every = $text($data['repeat_every'] ?? '1');
    $every = ($every === '') ? '1' : $every;

    if (!ctype_digit($every) || ((int) $every < 1) || ((int) $every > WS_PERSONAL_PLAN_REPEAT_INTERVAL_MAX)) {
        return array('error' => lang('Choose how often the plan repeats.'));
    }

    $rule = array('starts_at' => $clean['starts_at'], 'ends_at' => $clean['ends_at'], 'repeat_frequency' => $frequency, 'repeat_interval' => (int) $every);
    $rule['repeat_day'] = is_array($from) ? ws_personal_plan_kept_day_after($from, $rule) : 0;

    // Two times never overlap: the plan ends before its next time starts.
    // Times move by calendar days, so the length is read on the wall clock:
    // a day holding a clock change is still one day.
    if (ws_personal_plan_wall_length($clean) > ws_personal_plan_repeat_step_days($frequency, (int) $every)[0] * 86400) {
        return array('error' => lang('A repeating plan has to end before its next time starts.'));
    }

    $end = $text($data['repeat_end'] ?? 'never');
    $count = 0;
    $day = '';

    if ($end === 'count') {
        $count = $text($data['repeat_count'] ?? '');

        if (!ctype_digit($count) || ((int) $count < 1) || ((int) $count > WS_PERSONAL_PLAN_REPEAT_COUNT_MAX)) {
            return array('error' => lang('Choose how many times the plan repeats.'));
        }

        $count = (int) $count;
    } elseif ($end === 'until') {
        $day = $text($data['repeat_until'] ?? '');

        if (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $day, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return array('error' => lang('Choose the last day of the repeat.'));
        }
    } else {
        $end = 'never';
    }

    $until = ws_personal_plan_repeat_until($rule, $end, $day, $count);

    if (is_array($until)) {
        return $until;
    }

    return array('repeat_frequency' => $frequency, 'repeat_interval' => (int) $every, 'repeat_until' => (int) $until, 'repeat_count' => $count,
        'repeat_day' => $rule['repeat_day']);
}

/**
 * The rule as the drawer reads it. Pure.
 *
 * @param array $plan
 * @return array repeat, repeat_every, repeat_end, repeat_until (the day the
 *               last time starts on), repeat_count, repeat_day (read only:
 *               ws_personal_plan_kept_day())
 */
function ws_personal_plan_repeat_present($plan)
{
    if (!ws_personal_plan_repeats($plan)) {
        return array('repeat' => '', 'repeat_every' => 1, 'repeat_end' => 'never', 'repeat_until' => '', 'repeat_count' => '', 'repeat_day' => 0);
    }

    $until = (int) ($plan['repeat_until'] ?? 0);
    $count = (int) ($plan['repeat_count'] ?? 0);
    $last = '';

    if ($until > 0) {
        // The last time is the one ending at the series' end. Its start is
        // read on the wall clock: a last time on a day the clocks go forward
        // lasts an hour less than the first, so the elapsed length taken off
        // its end would land on the evening before.
        $wall_end = gmmktime((int) date('G', $until), (int) date('i', $until), (int) date('s', $until), (int) date('n', $until), (int) date('j', $until), (int) date('Y', $until));
        $last = gmdate('Y-m-d', $wall_end - max(1, ws_personal_plan_wall_length($plan)));
    }

    return array(
        'repeat'       => (string) $plan['repeat_frequency'],
        'repeat_every' => max(1, (int) $plan['repeat_interval']),
        'repeat_end'   => ($count > 0) ? 'count' : (($until > 0) ? 'until' : 'never'),
        'repeat_until' => $last,
        'repeat_count' => ($count > 0) ? (string) $count : '',
        'repeat_day'   => ws_personal_plan_kept_day($plan),
    );
}

/**
 * The moment a time reminds: its start, or 09:00 of its first day when it
 * lasts all day, less the lead. Pure.
 *
 * @param array $plan
 * @param array $time ws_personal_plan_time()
 * @return int
 */
function ws_personal_plan_time_remind_at($plan, $time)
{
    $at = ((int) $plan['all_day'] === 1) ? strtotime($time['day'] . ' 09:00:00') : (int) $time['starts_at'];

    return max(1, $at - (int) ($plan['remind_minutes'] ?? 0) * 60);
}

/**
 * The next reminder of a repeating plan after a moment: the first time not
 * skipped whose reminder comes later. 0 when the series has no time left.
 * Pure.
 *
 * @param array    $plan  with remind_minutes
 * @param int      $after
 * @param string[] $skips
 * @return int
 */
function ws_personal_plan_next_remind($plan, $after, $skips = array())
{
    $lead = (int) ($plan['remind_minutes'] ?? 0) * 60;

    foreach (ws_personal_plan_times($plan, $after + $lead - 86400, PHP_INT_MAX, $skips, 50) as $time) {
        $at = ws_personal_plan_time_remind_at($plan, $time);

        if ($at > $after) {
            return $at;
        }
    }

    return 0;
}

/**
 * The time a reminder moment belongs to, its day: the lead added back. Pure.
 *
 * @param array $plan
 * @param int   $remind_at
 * @return string Y-m-d
 */
function ws_personal_plan_remind_day($plan, $remind_at)
{
    return date('Y-m-d', (int) $remind_at + (int) ($plan['remind_minutes'] ?? 0) * 60);
}

/**
 * The skipped days of plans, plan id => days.
 *
 * @param int[] $plan_ids
 * @return array
 */
function ws_personal_plan_skips($plan_ids)
{
    $plan_ids = array_values(array_filter(array_map('intval', (array) $plan_ids)));
    $out = array();

    if (empty($plan_ids) || !ws_personal_plan_repeat_ready()) {
        return $out;
    }

    foreach ((array) db_items("SELECT plan_id, day FROM ws_personal_plan_skips WHERE plan_id IN (" . implode(',', $plan_ids) . ")") as $row) {
        $out[(int) $row['plan_id']][] = (string) $row['day'];
    }

    return $out;
}

/**
 * Takes a day out of a series.
 *
 * @param int    $plan_id
 * @param string $day
 */
function ws_personal_plan_skip($plan_id, $day)
{
    db("INSERT IGNORE INTO ws_personal_plan_skips (plan_id, day) VALUES ('" . (int) $plan_id . "', '" . e($day) . "')");
}

/**
 * Reads the left out days of these plans ahead, for a list of inbox lines
 * (bell_words_ahead.php).
 *
 * @param int[] $plan_ids
 */
function ws_personal_plan_skips_ahead($plan_ids)
{
    ws_rows_ahead_keep('plan_skips', $plan_ids, ws_personal_plan_skips($plan_ids), array());
}

/**
 * The skipped days of a series carried to the same times of another one:
 * the series moved to another first day, or the part of it after a cut
 * ("This and the following") moved with it. The k-th time of $from is the
 * (k - $offset)-th of $to, so a time taken out stays out instead of coming
 * back on the new days. A day with no time of $from, or before the offset,
 * is left out. A rule of another frequency or step drops them all: the
 * series starts clean with the new rule. Pure.
 *
 * @param array    $from   the series the days were skipped in
 * @param array    $to     the series they go to (starts_at, rule)
 * @param string[] $skips  days (Y-m-d)
 * @param int      $offset the k in $from of the first time of $to
 * @return string[]
 */
function ws_personal_plan_skips_carried($from, $to, $skips, $offset = 0)
{
    $skips = array_values(array_map('strval', (array) $skips));

    if (!ws_personal_plan_repeats($from) || !ws_personal_plan_repeats($to)) {
        return $skips;
    }

    if (ws_personal_plan_rule_changed($from, $to)) {
        return array();
    }

    $out = array();

    foreach ($skips as $day) {
        $time = ws_personal_plan_time_on($from, $day);

        if ($time && ($time['k'] >= (int) $offset)) {
            $out[] = ws_personal_plan_time($to, $time['k'] - (int) $offset)['day'];
        }
    }

    return array_values(array_unique($out));
}

/**
 * Whether a series goes on with another frequency or step (every week to
 * every two weeks, every day to every month): its times are not the old
 * ones, so the days changed or deleted alone are not carried over. A moved
 * first day or another end is the same rule. False when either does not
 * repeat. Pure.
 *
 * @param array $from
 * @param array $to
 * @return bool
 */
function ws_personal_plan_rule_changed($from, $to)
{
    if (!ws_personal_plan_repeats($from) || !ws_personal_plan_repeats($to)) {
        return false;
    }

    return ((string) $from['repeat_frequency'] !== (string) $to['repeat_frequency'])
        || (max(1, (int) ($from['repeat_interval'] ?? 1)) !== max(1, (int) ($to['repeat_interval'] ?? 1)));
}

/**
 * Lets the times changed alone out of a series stand as plans of their own
 * (repeat_of = 0), once the series has a new rule and they are no time of it.
 *
 * @param int $plan_id
 * @param int $owner
 * @param int $from_ts only those starting at or after it
 */
function ws_personal_plan_changed_times_free($plan_id, $owner, $from_ts = 0)
{
    db("UPDATE ws_personal_plans SET repeat_of = 0
        WHERE repeat_of = '" . (int) $plan_id . "' AND user_id = '" . (int) $owner . "' AND starts_at >= '" . (int) $from_ts . "'");
}

/**
 * Replaces the skipped days of a series.
 *
 * @param int      $plan_id
 * @param string[] $days
 */
function ws_personal_plan_skips_set($plan_id, $days)
{
    db("DELETE FROM ws_personal_plan_skips WHERE plan_id = '" . (int) $plan_id . "'");

    foreach (array_unique((array) $days) as $day) {
        ws_personal_plan_skip((int) $plan_id, (string) $day);
    }
}

/**
 * Plan rows laid out as their times in a span: each time is a copy of its
 * row with the time's start and end and its day (time_day). Rows already
 * passed the gate. Pure but for the skipped days it reads.
 *
 * @param array[] $plans
 * @param int     $from_ts
 * @param int     $to_ts
 * @return array[]
 */
function ws_personal_plans_as_times($plans, $from_ts, $to_ts)
{
    $repeating = array();

    foreach ($plans as $plan) {
        if (ws_personal_plan_repeats($plan)) {
            $repeating[] = (int) $plan['id'];
        }
    }

    $skips = ws_personal_plan_skips($repeating);
    $out = array();

    foreach ($plans as $plan) {
        foreach (ws_personal_plan_times($plan, $from_ts, $to_ts, $skips[(int) $plan['id']] ?? array()) as $time) {
            $out[] = array_merge($plan, array(
                'starts_at' => $time['starts_at'],
                'ends_at'   => $time['ends_at'],
                'time_day'  => ws_personal_plan_repeats($plan) ? $time['day'] : '',
            ));
        }
    }

    usort($out, function ($a, $b) {
        return ((int) $a['starts_at'] <=> (int) $b['starts_at']) ?: ((int) $a['id'] <=> (int) $b['id']);
    });

    return array_slice($out, 0, WS_PERSONAL_PLAN_TIMES_MAX);
}

/**
 * A series as it stands on one of its times: the row with that time's start
 * and end, its day (time_day), the times left counted from it and the day of
 * the month it repeats on, which that time's own day may not say. Pure.
 *
 * @param array $plan
 * @param array $time ws_personal_plan_time()
 * @return array
 */
function ws_personal_plan_from_time($plan, $time)
{
    $count = (int) ($plan['repeat_count'] ?? 0);

    $out = array_merge($plan, array(
        'starts_at'    => $time['starts_at'],
        'ends_at'      => $time['ends_at'],
        'time_day'     => $time['day'],
        'time_k'       => $time['k'],
        'repeat_count' => ($count > 0) ? max(1, $count - $time['k']) : 0,
        'repeat_day'   => ws_personal_plan_kept_day($plan) ?: (int) date('j', (int) $plan['starts_at']),
    ));
    $out['repeat_day'] = ws_personal_plan_kept_day($out);

    return $out;
}

/**
 * A plan as it stands on one of its times (ws_personal_plan_from_time()). Null
 * when no time starts on the day. Pure but for the skipped days it reads.
 *
 * @param array  $plan a row the gate let through
 * @param string $day  Y-m-d
 * @return array|null
 */
function ws_personal_plan_at_time($plan, $day)
{
    if (!ws_personal_plan_repeats($plan) || !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', (string) $day)) {
        return null;
    }

    $time = ws_personal_plan_time_on($plan, $day, ws_personal_plan_skips(array((int) $plan['id']))[(int) $plan['id']] ?? array());

    if (!$time) {
        return null;
    }

    $out = ws_personal_plan_from_time($plan, $time);

    // Before the update has run a cut series cannot keep the day.
    return ws_personal_plan_repeat_day_ready() ? $out : array_merge($out, array('repeat_day' => 0));
}

/**
 * Where a series cut before one of its times ends (repeat_until): the end
 * of the time before it, as ws_personal_plan_repeat_until() writes it, so
 * the drawer reads its last day back and a save keeps the cut. Pure.
 *
 * @param array $plan
 * @param array $time ws_personal_plan_time(), never the first (k >= 1)
 * @return int
 */
function ws_personal_plan_cut_until($plan, $time)
{
    return (int) ws_personal_plan_time($plan, max(1, (int) $time['k']) - 1)['ends_at'];
}

/**
 * Ends a series before one of its times: the times changed out of it from
 * then on and the days skipped from then on are handed to $to (0 deletes
 * them).
 *
 * @param array $plan
 * @param array $time ws_personal_plan_time()
 * @param int   $to   the series that goes on from the time, or 0
 */
function ws_personal_plan_series_cut($plan, $time, $to)
{
    $plan_id = (int) $plan['id'];
    $owner = (int) $plan['user_id'];

    db("UPDATE ws_personal_plans SET repeat_until = '" . ws_personal_plan_cut_until($plan, $time) . "', repeat_count = 0, updated_at = '" . time() . "'
        WHERE id = '" . $plan_id . "' AND user_id = '" . $owner . "'");

    $later = array_map('intval', (array) db_values("SELECT id FROM ws_personal_plans
        WHERE repeat_of = '" . $plan_id . "' AND user_id = '" . $owner . "' AND starts_at >= '" . (int) $time['starts_at'] . "'"));

    if ($to > 0) {
        // The new series may start on another day: its skipped days are its
        // own times, counted from the time it was cut at. With another
        // frequency or step it starts clean, and the times changed alone
        // stand as plans of their own.
        $next = db_item("SELECT * FROM ws_personal_plans WHERE id = '" . (int) $to . "'");
        $handed = ($next && ws_personal_plan_rule_changed($plan, $next)) ? 0 : (int) $to;

        if (!empty($later)) {
            db("UPDATE ws_personal_plans SET repeat_of = '" . $handed . "' WHERE id IN (" . implode(',', $later) . ")");
        }

        $days = array_filter(ws_personal_plan_skips(array($plan_id))[$plan_id] ?? array(), function ($day) use ($time) {
            return $day >= $time['day'];
        });

        foreach (ws_personal_plan_skips_carried($plan, $next ?: array(), $days, (int) $time['k']) as $day) {
            ws_personal_plan_skip((int) $to, $day);
        }

        ws_personal_plan_rearm((int) $to);
    } else {
        ws_personal_plans_remove($later, $owner);
    }

    db("DELETE FROM ws_personal_plan_skips WHERE plan_id = '" . $plan_id . "' AND day >= '" . e($time['day']) . "'");
    ws_personal_plan_rearm($plan_id);
    ws_personal_plan_drop_if_empty($plan_id);
}

/**
 * Removes a series every time of which was taken out or cut off, so no
 * plan without a time stays on the customer card, in the history or in the
 * API's list. The times changed out of it before stay as plans of their own.
 *
 * @param int $plan_id
 */
function ws_personal_plan_drop_if_empty($plan_id)
{
    $plan = db_item("SELECT * FROM ws_personal_plans WHERE id = '" . (int) $plan_id . "'");

    if (!ws_personal_plan_repeats($plan) || ws_personal_plan_has_time($plan, ws_personal_plan_skips(array((int) $plan_id))[(int) $plan_id] ?? array())) {
        return;
    }

    db("UPDATE ws_personal_plans SET repeat_of = 0 WHERE repeat_of = '" . (int) $plan_id . "' AND user_id = '" . (int) $plan['user_id'] . "'");
    ws_personal_plans_remove(array((int) $plan_id), (int) $plan['user_id']);
}

/**
 * Sets a series' reminder on its next time again after its times changed.
 *
 * @param int $plan_id
 */
function ws_personal_plan_rearm($plan_id)
{
    $plan = db_item("SELECT * FROM ws_personal_plans WHERE id = '" . (int) $plan_id . "'");

    if (!ws_personal_plan_repeats($plan) || ((int) $plan['remind_at'] <= 0)) {
        return;
    }

    $next = ws_personal_plan_next_remind($plan, time(), ws_personal_plan_skips(array((int) $plan_id))[(int) $plan_id] ?? array());

    if ($next > 0) {
        db("UPDATE ws_personal_plans SET remind_at = '" . $next . "', reminded_at = 0 WHERE id = '" . (int) $plan_id . "'");
    } else {
        db("UPDATE ws_personal_plans SET reminded_at = '" . time() . "' WHERE id = '" . (int) $plan_id . "' AND reminded_at = 0");
    }
}

/**
 * Saves a change of one time of a series ("This one"), or of it and the ones
 * after it ("This and the following"). Null when the change is the whole
 * series' (the first time and the following), for the plain save.
 *
 * @param array $viewer
 * @param array $plan   the series, its owner's
 * @param array $data   the drawer's plan, mode and time_day
 * @return array|null ok + plan, or error
 */
function ws_personal_plan_save_time($viewer, $plan, $data)
{
    $mode = (string) $data['mode'];
    $time = ws_personal_plan_time_on($plan, is_scalar($data['time_day'] ?? '') ? (string) ($data['time_day'] ?? '') : '',
        ws_personal_plan_skips(array((int) $plan['id']))[(int) $plan['id']] ?? array());

    if (!$time) {
        return array('error' => lang('This time of the plan cannot be found.'));
    }

    if (($mode === 'following') && ($time['k'] === 0)) {
        return null;
    }

    $new = $data;
    unset($new['mode'], $new['time_day'], $new['mail_item']);

    if ($mode === 'one') {
        // A time of its own: no rule, naming its series.
        $new['repeat'] = '';
        $new['repeat_of'] = (int) $plan['id'];
    }

    $saved = ws_personal_plan_save($viewer, $new, 0, ws_personal_plan_from_time($plan, $time));

    if (isset($saved['error'])) {
        return $saved;
    }

    $new_id = (int) $saved['plan']['id'];
    // The customer goes with it; the drawer sends a changed one after. A
    // number given again since keeps the day that tells whose it was.
    $contact_id = (int) ($plan['contact_id'] ?? 0);
    $made_at = (int) ($plan['created_at'] ?? 0);
    db("UPDATE ws_personal_plans SET contact_id = '" . $contact_id . "'"
        . (pg_contact_since_holds($contact_id, $made_at) ? '' : ", created_at = '" . $made_at . "'") . " WHERE id = '" . $new_id . "'");

    // The time the "I am away" days stand on is a plan of its own now.
    ws_personal_plan_away_time($plan, $time, array('start' => (string) $saved['plan']['start'], 'end' => (string) $saved['plan']['end'], 'plan_id' => $new_id));

    if ($mode === 'one') {
        ws_personal_plan_skip((int) $plan['id'], $time['day']);
        ws_personal_plan_rearm((int) $plan['id']);
        ws_personal_plan_drop_if_empty((int) $plan['id']);
    } else {
        ws_personal_plan_series_cut($plan, $time, $new_id);
    }

    return array('ok' => true, 'plan' => ws_personal_plan_for_reader((int) $viewer['id'], ws_personal_plan((int) $viewer['id'], $new_id), $viewer));
}

/**
 * One time of a repeating "Away" plan was changed or deleted: the "I am
 * away" range (mail_away.php) stands on the first time alone, so only that
 * one takes it along.
 *
 * @param array      $plan the series, its owner's
 * @param array      $time ws_personal_plan_time()
 * @param array|null $days start, end, plan_id; null for a time deleted
 */
function ws_personal_plan_away_time($plan, $time, $days)
{
    if (((int) $time['k'] === 0) && function_exists('ws_mail_away_plan_changed')) {
        ws_mail_away_plan_changed((int) $plan['user_id'], (int) $plan['id'], $days);
    }
}

/**
 * Deletes one time of a series ("This one"), or it and the ones after it
 * ("This and the following"). Null when that is the whole series.
 *
 * @param array  $plan the series, its owner's
 * @param string $mode one or following
 * @param string $day  the time's day
 * @return array|null ok or error
 */
function ws_personal_plan_delete_time($plan, $mode, $day)
{
    $time = ws_personal_plan_time_on($plan, $day, ws_personal_plan_skips(array((int) $plan['id']))[(int) $plan['id']] ?? array());

    if (!$time) {
        return array('error' => lang('This time of the plan cannot be found.'));
    }

    if (($mode === 'following') && ($time['k'] === 0)) {
        return null;
    }

    ws_personal_plan_away_time($plan, $time, null);

    if ($mode === 'one') {
        ws_personal_plan_skip((int) $plan['id'], $time['day']);
        ws_personal_plan_rearm((int) $plan['id']);
        ws_personal_plan_drop_if_empty((int) $plan['id']);
    } else {
        ws_personal_plan_series_cut($plan, $time, 0);
    }

    return array('ok' => true);
}
