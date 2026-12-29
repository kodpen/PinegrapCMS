<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Close this day" of the Calendars screen: the dates that begin on one day
 * are taken off the calendar, each as "Remove" does, and then each person who
 * reserved gets one message for all their dates of that day. A museum has 60
 * dates and 1,500 buyers a day, so the work goes in slices, one a request.
 * Where it stands is one config_text row a day, written before each step
 * that must not run twice: whoever opens the day again sees what is open and
 * goes on. The row holds dates, counts and order ids, nobody's address, and
 * goes once staff have read the result.
 *
 * Loaded where it is needed (require_once), not by functions.php. Every
 * function takes the user; the screen's parts are calendar_day_close_html.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/config_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_remove.php');

/** How long one request works before it answers, in seconds. */
const PG_CALENDAR_DAY_CLOSE_SECONDS = 3;

/** The most order ids kept of people a message was refused for. */
const PG_CALENDAR_DAY_CLOSE_LEFT = 4000;

/**
 * A day as it was sent. Pure.
 *
 * @param mixed $day
 * @return string YYYY-MM-DD, '' for anything else
 */
function pg_calendar_day_close_day($day)
{
    if (!is_string($day) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $day, $part) || !checkdate((int) $part[2], (int) $part[3], (int) $part[1])) {
        return '';
    }

    return $day;
}

/**
 * The config_text row a day's closing is kept in. Pure.
 *
 * @param string $day YYYY-MM-DD
 * @return string
 */
function pg_calendar_day_close_name($day)
{
    return 'event_day_close_' . str_replace('-', '', $day);
}

/**
 * The dates sent as "event:number", each once. Pure.
 *
 * @param mixed $sent
 * @return string[]
 */
function pg_calendar_day_close_keys($sent)
{
    return array_values(array_unique(array_filter(is_array($sent) ? $sent : array(), function ($key) {
        return is_string($key) && (preg_match('/^[1-9]\d{0,9}:\d{1,10}$/', $key) === 1);
    })));
}

/**
 * Which of some events a person may change, as "Remove" asks it: an event of
 * a calendar that is theirs (validate_calendar_event_access()), and a
 * published one only with the right to publish.
 *
 * @param array $published event id => published
 * @param array $user      id, role, publish_calendar_events
 * @return array event id => true
 */
function pg_calendar_day_close_allowed(array $published, array $user)
{
    if (!$published) {
        return array();
    }

    $theirs = $published;

    if ((int) $user['role'] >= 3) {
        $theirs = array_flip(array_map('intval', array_column((array) db_items(
            "SELECT DISTINCT calendar_events_calendars_xref.calendar_event_id AS id
            FROM calendar_events_calendars_xref
            INNER JOIN users_calendars_xref ON users_calendars_xref.calendar_id = calendar_events_calendars_xref.calendar_id
            WHERE (users_calendars_xref.user_id = '" . (int) $user['id'] . "')
                AND (calendar_events_calendars_xref.calendar_event_id IN (" . implode(',', array_map('intval', array_keys($published))) . "))"), 'id')));
    }

    $allowed = array();

    foreach ($published as $id => $is) {
        if (isset($theirs[$id]) && pg_calendar_event_panel_rights(array('published' => $is), $user)['changes']) {
            $allowed[(int) $id] = true;
        }
    }

    return $allowed;
}

/**
 * The date of an event that begins on a day. Pure.
 *
 * @param array  $row calendar_events row
 * @param string $day YYYY-MM-DD
 * @return array|null number, repeats (it has other dates, so this one can be
 *                    removed) and window (start and end as timestamps)
 */
function pg_calendar_day_close_date_of(array $row, $day)
{
    $first = substr((string) $row['start_time'], 0, 10);
    $number = array_search($day, pg_calendar_event_dates($row, $first, $day), true);

    if ($number === false) {
        return null;
    }

    return array(
        'number'  => (int) $number,
        'repeats' => ((int) $row['recurrence'] === 1) && (pg_calendar_repeat_count($row['recurrence_number'], $row['recurrence_type']) > 0),
        'window'  => pg_calendar_occurrence_window($day, (string) $row['start_time'], (string) $row['end_time']),
    );
}

/**
 * The dates of an event that began on an earlier day and still run on this
 * one: a course of four days on its second, a night on the day it ends. Pure.
 *
 * @param array  $row calendar_events row
 * @param string $day YYYY-MM-DD
 * @return array lists of number, repeats and window, as
 *               pg_calendar_day_close_date_of()
 */
function pg_calendar_day_close_running_of(array $row, $day)
{
    $first = substr((string) $row['start_time'], 0, 10);
    $last = substr((string) $row['end_time'], 0, 10);

    if (($first >= $day) || ($last <= $first)) {
        return array();
    }

    $noon = strtotime($day . ' 12:00:00');
    $begins = strtotime($day . ' 00:00:00');
    $nights = (int) round((strtotime($last . ' 12:00:00') - strtotime($first . ' 12:00:00')) / 86400);
    $from = date('Y-m-d', strtotime('-' . $nights . ' days', $noon));
    $before = date('Y-m-d', strtotime('-1 day', $noon));
    $running = array();

    foreach (pg_calendar_event_dates($row, $first, $before) as $number => $date) {
        if (($date < $from) || ($date > $before)) {
            continue;
        }

        $window = pg_calendar_occurrence_window($date, (string) $row['start_time'], (string) $row['end_time']);

        // An all day event names its last day at midnight and holds it whole.
        if (($window[1] > $begins) || (((int) $row['all_day'] === 1) && ($window[1] === $begins))) {
            $running[] = array(
                'number'  => (int) $number,
                'repeats' => ((int) $row['recurrence'] === 1) && (pg_calendar_repeat_count($row['recurrence_number'], $row['recurrence_type']) > 0),
                'window'  => $window,
            );
        }
    }

    return $running;
}

/**
 * The dates that begin on a day and are still on the calendar, in order.
 *
 * @param string $day         YYYY-MM-DD, in the site's time zone
 * @param array  $user        validate_user()
 * @param int    $calendar_id one calendar's events only, 0 for all
 * @return array dates: lists of key ("event:number"), event_id, number, name,
 *               published, all_day, window, shared and state: 'open' (can be
 *               closed), 'single' (the event has only this date) or 'over';
 *               running: the same of the dates that began earlier and still
 *               run on this day, state 'running'; they are never closed here;
 *               others: whether the day has events this person may not change
 */
function pg_calendar_day_close_dates($day, array $user, $calendar_id = 0)
{
    $rows = (array) db_items(
        "SELECT id, name, published, all_day, start_time, end_time, separate_reservations, recurrence, recurrence_number, recurrence_type,
            recurrence_day_sun, recurrence_day_mon, recurrence_day_tue, recurrence_day_wed, recurrence_day_thu, recurrence_day_fri, recurrence_day_sat,
            recurrence_month_type
        FROM calendar_events
        WHERE (start_time <= '" . e($day) . " 23:59:59') AND ((start_time >= '" . e($day) . " 00:00:00') OR (end_time >= '" . e($day) . " 00:00:00') OR (recurrence_number > 0))"
            . (((int) $calendar_id > 0) ? " AND id IN (SELECT calendar_event_id FROM calendar_events_calendars_xref WHERE calendar_id = '" . (int) $calendar_id . "')" : ''));
    $found = array();

    foreach ($rows as $row) {
        $date = pg_calendar_day_close_date_of($row, $day);

        if ($date) {
            $found[] = $date + array('running' => false) + $row;
        }

        foreach (pg_calendar_day_close_running_of($row, $day) as $date) {
            $found[] = $date + array('running' => true) + $row;
        }
    }

    if (!$found) {
        return array('dates' => array(), 'running' => array(), 'others' => false);
    }

    $removed = array();

    foreach ((array) db_items("SELECT calendar_event_id, recurrence_number FROM calendar_event_exceptions WHERE calendar_event_id IN (" . implode(',', array_unique(array_map('intval', array_column($found, 'id')))) . ")") as $row) {
        $removed[$row['calendar_event_id'] . ':' . $row['recurrence_number']] = true;
    }

    $found = array_filter($found, function ($row) use ($removed) {
        return !$row['repeats'] || !isset($removed[$row['id'] . ':' . $row['number']]);
    });
    $allowed = pg_calendar_day_close_allowed(array_column($found, 'published', 'id'), $user);
    $list = array('dates' => array(), 'running' => array(), 'others' => false);

    foreach ($found as $row) {
        if (!isset($allowed[(int) $row['id']])) {
            $list['others'] = true;
            continue;
        }

        $list[$row['running'] ? 'running' : 'dates'][] = array(
            'key'       => pg_calendar_event_notice_date_key($row['id'], $row['number']),
            'event_id'  => (int) $row['id'],
            'number'    => $row['number'],
            'name'      => (string) $row['name'],
            'published' => ((int) $row['published'] === 1),
            'all_day'   => ((int) $row['all_day'] === 1),
            'window'    => $row['window'],
            'shared'    => $row['repeats'] && ((int) $row['separate_reservations'] !== 1),
            'state'     => $row['running'] ? 'running' : (($row['window'][1] < time()) ? 'over' : ($row['repeats'] ? 'open' : 'single')),
        );
    }

    foreach (array('dates', 'running') as $part) {
        usort($list[$part], function ($a, $b) {
            return array($a['window'][0], $a['name'], $a['event_id']) <=> array($b['window'][0], $b['name'], $b['event_id']);
        });
    }

    return $list;
}

/**
 * The order lines that hold a place on some dates. A series that shares its
 * places holds them on date 0 for each of its dates.
 *
 * @param array $dates lists of event_id, number and shared
 * @return array pg_calendar_event_notice_holders()
 */
function pg_calendar_day_close_holders(array $dates)
{
    $numbers = array();

    foreach ($dates as $date) {
        $numbers[(int) $date['event_id']] = $date['shared'] ? array_unique(array(0, (int) $date['number'])) : array((int) $date['number']);
    }

    return ($numbers && (!defined('ECOMMERCE') || (ECOMMERCE == true))) ? pg_calendar_event_notice_holders(0, $numbers) : array();
}

/**
 * What a removed or a ticked date means for the places held on it, each
 * event read once.
 *
 * @param array $dates lists of event_id and number
 * @param int   $now
 * @return array changes: a function for pg_calendar_event_notice_people() and
 *               parts: function (array $changes): array, what
 *               pg_calendar_event_notice_deliver_parts() takes, by start
 */
function pg_calendar_day_close_reader(array $dates, $now)
{
    $sides = array();
    $numbers = array_column($dates, 'number', 'event_id');
    $side = function ($event_id) use (&$sides, $numbers) {
        if (!isset($sides[$event_id])) {
            $before = pg_calendar_event_notice_side($event_id, $numbers[$event_id]);

            // Places of their own on each date: the other dates of a long
            // series are not looked at, and 60 series are kept at once.
            if (!$before['shared']) {
                $before['windows'] = array_intersect_key($before['windows'], array($numbers[$event_id] => true));
            }

            $after = $before;
            unset($after['windows'][$numbers[$event_id]]);
            $sides[$event_id] = array('before' => $before, 'after' => $after);
        }

        return $sides[$event_id];
    };

    return array(
        'changes' => function ($key) use ($side, $now) {
            list($event_id, $number) = array_map('intval', explode(':', $key));
            $of = $side($event_id);

            return pg_calendar_event_notice_change($of['before'], $of['after'], $number, $now);
        },
        'parts' => function (array $changes) use ($side) {
            $parts = array();

            foreach ($changes as $key => $change) {
                list($event_id, $number) = array_map('intval', explode(':', $key));
                $parts += array($event_id => $side($event_id) + array('changes' => array()));
                $parts[$event_id]['changes'][$number] = $change;
            }

            uasort($parts, function ($a, $b) {
                return reset($a['changes'])['was'][0][0] <=> reset($b['changes'])['was'][0][0];
            });

            return array_values($parts);
        },
    );
}

/**
 * Who would be told if the given dates were closed, and what they would read.
 *
 * @param array $dates of pg_calendar_day_close_dates()
 * @return array mails and texts (people), calls (people staff have to call)
 *               and samples, the most common first: language => mail (subject, body) and text, each
 *               null when nobody of that language gets one, written for the
 *               person with the most dates, without their tickets' address
 */
function pg_calendar_day_close_look(array $dates)
{
    $found = pg_calendar_event_notice_people(pg_calendar_day_close_holders($dates), function () {
        return array();
    }, true);
    $look = array('mails' => 0, 'texts' => 0, 'calls' => count(pg_calendar_event_text_left($found['unreachable'])), 'samples' => array());
    $most = array();
    $count = array();

    foreach ($found['people'] as $person) {
        $kind = ($person['email'] !== '') ? 'mail' : 'text';
        $language = ($person['language'] !== '') ? $person['language'] : pg_tr_source_language();
        $look[$kind . 's']++;
        $count[$language] = ($count[$language] ?? 0) + 1;

        if (!isset($most[$language][$kind]) || (count($person['changes']) > count($most[$language][$kind]['changes']))) {
            $most[$language][$kind] = $person;
        }
    }

    $reader = pg_calendar_day_close_reader($dates, time());

    arsort($count);

    foreach (array_keys($count) as $language) {
        $kinds = $most[$language];
        $sample = array('mail' => null, 'text' => null);

        foreach ($kinds as $kind => $person) {
            $changes = array();

            foreach (array_keys($person['changes']) as $key) {
                $changes[$key] = call_user_func($reader['changes'], $key);
            }

            $parts = call_user_func($reader['parts'], array_filter($changes));

            if ($parts) {
                $sample[$kind] = pg_tr_hold_language($language, function () use ($parts, $kind) {
                    return ($kind === 'mail') ? pg_calendar_event_notice_mail_of($parts, pg_event_tickets_on() ? array('#') : array()) : pg_calendar_event_notice_text_of($parts);
                });
            }
        }

        $look['samples'][$language] = $sample;
    }

    return $look;
}

/**
 * A closing as its row holds it. Pure.
 *
 * @param string $text
 * @return array|null null for none: at, user (who began), salt, plan (dates
 *                    to take off), now (the date being taken off), off (dates
 *                    this closing took off), sending and told_to (people by
 *                    pg_calendar_day_close_person_key()), told, texted,
 *                    waiting, failed, mails, left (order ids) and done (when)
 */
function pg_calendar_day_close_parse($text)
{
    $state = json_decode((string) $text, true);

    if (!is_array($state) || !isset($state['plan'], $state['off'], $state['salt'])) {
        return null;
    }

    return $state + array('at' => 0, 'user' => 0, 'now' => '', 'sending' => '', 'told_to' => '', 'told' => 0, 'texted' => 0, 'waiting' => 0, 'failed' => 0, 'mails' => 0, 'left' => array(), 'done' => 0);
}

/**
 * A closing that begins. Pure but for its salt.
 *
 * @param string[] $keys    "event:number"
 * @param int      $user_id
 * @return array pg_calendar_day_close_parse()
 */
function pg_calendar_day_close_new(array $keys, $user_id)
{
    return pg_calendar_day_close_parse((string) json_encode(array(
        'at' => time(), 'user' => (int) $user_id, 'salt' => bin2hex(random_bytes(8)), 'plan' => array_values($keys), 'off' => array())));
}

/**
 * Reads a closing from the table, never from the request's memory of it:
 * another request may have gone on with it.
 *
 * @param string $day
 * @return array|null
 */
function pg_calendar_day_close_read($day)
{
    return pg_schema_has('config_text') ? pg_calendar_day_close_parse((string) db_value("SELECT value FROM config_text WHERE name = '" . e(pg_calendar_day_close_name($day)) . "'")) : null;
}

/**
 * Writes a closing. It throws when it could not: what is not written down
 * must not be done, or it would be done again.
 *
 * @param string $day
 * @param array  $state
 */
function pg_calendar_day_close_save($day, array $state)
{
    if (!pg_config_text_save(pg_calendar_day_close_name($day), (string) json_encode($state))) {
        throw new RuntimeException('The state of the closed day could not be written.');
    }
}

/**
 * Runs work on a day's closing while no other request does.
 *
 * @param string   $day
 * @param callable $work returns the answer
 * @return array the answer, or view 'busy'
 */
function pg_calendar_day_close_alone($day, callable $work)
{
    // GET_LOCK names belong to the whole database server, hence the database.
    $lock = "CONCAT('pg_day_close_', MD5(CONCAT(DATABASE(), '" . e($day) . "')))";

    if ((int) db_value("SELECT GET_LOCK(" . $lock . ", " . (PG_CALENDAR_DAY_CLOSE_SECONDS + 2) . ")") !== 1) {
        return array('view' => 'busy');
    }

    // A failed read must stop the work: read as an empty list, it would end
    // the closing with nobody told.
    $throws = pg_error_throws();
    pg_error_throws(true);

    try {
        return $work();
    } finally {
        pg_error_throws($throws);
        db_value("SELECT RELEASE_LOCK(" . $lock . ")");
    }
}

/**
 * The events a closing is about that are still there, with whether they are
 * published and share their places.
 *
 * @param array $state
 * @return array event id => published, shared
 */
function pg_calendar_day_close_events(array $state)
{
    $ids = array_unique(array_map('intval', array_merge($state['plan'], $state['off'])));
    $events = array();

    foreach ($ids ? (array) db_items("SELECT id, published, recurrence, separate_reservations FROM calendar_events WHERE id IN (" . implode(',', $ids) . ")") : array() as $row) {
        $events[(int) $row['id']] = array(
            'published' => (int) $row['published'],
            'shared'    => ((int) $row['recurrence'] === 1) && ((int) $row['separate_reservations'] !== 1),
        );
    }

    return $events;
}

/**
 * The dates a closing took off that are still off: one put back since is no
 * news to anybody.
 *
 * @param array $state
 * @param array $events pg_calendar_day_close_events()
 * @return array lists of event_id, number and shared
 */
function pg_calendar_day_close_off(array $state, array $events)
{
    $off = array();

    foreach ($state['off'] as $key) {
        list($event_id, $number) = array_map('intval', explode(':', $key));

        if (isset($events[$event_id])) {
            $off[$key] = array('event_id' => $event_id, 'number' => $number, 'shared' => $events[$event_id]['shared']);
        }
    }

    if (!$off) {
        return array();
    }

    $still = array();

    foreach ((array) db_items("SELECT calendar_event_id, recurrence_number FROM calendar_event_exceptions WHERE calendar_event_id IN (" . implode(',', array_column($off, 'event_id')) . ")") as $row) {
        $still[$row['calendar_event_id'] . ':' . $row['recurrence_number']] = true;
    }

    return array_values(array_intersect_key($off, $still));
}

/**
 * Whether a person may go on with a closing and read its result: only who
 * may change every one of its events, as one message names several.
 *
 * @param array $events pg_calendar_day_close_events()
 * @param array $user
 * @return bool
 */
function pg_calendar_day_close_mine(array $events, array $user)
{
    return count(pg_calendar_day_close_allowed(array_map(function ($event) {
        return $event['published'];
    }, $events), $user)) === count($events);
}

/**
 * Begins to close a day, or joins the closing of it that is under way.
 *
 * @param string   $day
 * @param string[] $keys        the ticked dates (pg_calendar_day_close_keys())
 * @param array    $user
 * @param int      $calendar_id the calendar the dates were listed for, 0 for all
 * @return array view 'run', 'busy', 'none' (nothing of it can be closed) or
 *               'blocked' (pg_calendar_day_close_mine()), and state
 */
function pg_calendar_day_close_start($day, array $keys, array $user, $calendar_id = 0)
{
    return pg_calendar_day_close_alone($day, function () use ($day, $keys, $user, $calendar_id) {
        $state = pg_calendar_day_close_read($day);

        if ($state) {
            return array('view' => pg_calendar_day_close_mine(pg_calendar_day_close_events($state), $user) ? 'run' : 'blocked', 'state' => $state);
        }

        $open = array();

        foreach (pg_calendar_day_close_dates($day, $user, $calendar_id)['dates'] as $date) {
            if (($date['state'] === 'open') && in_array($date['key'], $keys, true)) {
                $open[] = $date['key'];
            }
        }

        if (!$open || ($day < date('Y-m-d'))) {
            return array('view' => 'none');
        }

        // Results nobody closed after a week have been in the Site Log since.
        foreach (pg_calendar_day_close_all() as $other => $state) {
            if (($state['done'] > 0) && ($state['done'] < time() - 7 * 86400)) {
                pg_config_text_save(pg_calendar_day_close_name($other), '');
            }
        }

        $state = pg_calendar_day_close_new($open, $user['id']);
        pg_calendar_day_close_save($day, $state);

        return array('view' => 'run', 'state' => $state);
    });
}

/**
 * One slice of a closing: dates first, then, once all are off, messages.
 *
 * @param string $day
 * @param array  $user
 * @param string $log_user
 * @return array view: 'run' (go on), 'busy', 'none' (no closing is open),
 *               'blocked' (pg_calendar_day_close_mine()) or 'result'; and
 *               state, with left_to_tell while people are told
 */
function pg_calendar_day_close_step($day, array $user, $log_user)
{
    return pg_calendar_day_close_alone($day, function () use ($day, $user, $log_user) {
        $state = pg_calendar_day_close_read($day);

        if (!$state) {
            return array('view' => 'none');
        }

        $events = pg_calendar_day_close_events($state);

        if (!pg_calendar_day_close_mine($events, $user)) {
            return array('view' => 'blocked', 'state' => $state);
        }

        if ($state['done'] > 0) {
            return array('view' => 'result', 'state' => $state);
        }

        $until = microtime(true) + PG_CALENDAR_DAY_CLOSE_SECONDS;

        if ($state['plan']) {
            return pg_calendar_day_close_step_dates($day, $state, $until);
        }

        return pg_calendar_day_close_step_people($day, $state, pg_calendar_day_close_off($state, $events), $until, $log_user);
    });
}

/**
 * Takes dates off until the time is up. A date is written down as the one
 * at hand before it goes: found gone by the next request, it was this
 * closing that took it off, and its people are told.
 *
 * @param string $day
 * @param array  $state
 * @param float  $until
 * @return array pg_calendar_day_close_step()
 */
function pg_calendar_day_close_step_dates($day, array $state, $until)
{
    do {
        $key = $state['plan'][0];
        $again = ($state['now'] === $key);
        list($event_id, $number) = array_map('intval', explode(':', $key));

        // Taken off by "Remove" meanwhile: whoever did that has told its
        // people, or chose not to.
        if (!$again && !pg_calendar_event_date_removed($event_id, $number)) {
            $state['now'] = $key;
            pg_calendar_day_close_save($day, $state);
            $again = true;
        }

        $went = pg_calendar_event_date_remove($event_id, $number)['state'];

        if ($went === 'busy') {
            return array('view' => 'busy');
        }

        if (($went === 'removed') || (($went === 'already') && $again)) {
            $state['off'][] = $key;
        }

        array_shift($state['plan']);
        $state['now'] = '';
    } while ($state['plan'] && (microtime(true) < $until));

    pg_calendar_day_close_save($day, $state);

    return array('view' => 'run', 'state' => $state);
}

/**
 * The key people are told in the order of: the same however their orders
 * change between two requests, and nobody's address can be read from it. Pure.
 *
 * @param string $salt   the closing's own
 * @param array  $person email and number
 * @return string
 */
function pg_calendar_day_close_person_key($salt, array $person)
{
    return hash('sha256', $salt . '|' . pg_calendar_event_text_key($person));
}

/**
 * The people a closing has still to tell, in its order. Pure.
 *
 * @param array  $people  pg_calendar_event_notice_people()
 * @param string $salt
 * @param string $told_to the last one told
 * @return array key => person
 */
function pg_calendar_day_close_waiting(array $people, $salt, $told_to)
{
    $waiting = array();

    foreach ($people as $person) {
        $key = pg_calendar_day_close_person_key($salt, $person);

        if (strcmp($key, $told_to) > 0) {
            $waiting[$key] = $person;
        }
    }

    ksort($waiting, SORT_STRING);

    return $waiting;
}

/**
 * Tells people until the time is up. Each is written down before their
 * message goes. One found so by the next request may or may not have been
 * told: they are not written to again, and staff read that they have to call.
 *
 * @param string $day
 * @param array  $state
 * @param array  $off      pg_calendar_day_close_off()
 * @param float  $until
 * @param string $log_user
 * @return array pg_calendar_day_close_step()
 */
function pg_calendar_day_close_step_people($day, array $state, array $off, $until, $log_user)
{
    $holders = pg_calendar_day_close_holders($off);
    $reader = pg_calendar_day_close_reader($off, time());
    $found = pg_calendar_event_notice_people($holders, $reader['changes'], true);
    $waiting = pg_calendar_day_close_waiting($found['people'], $state['salt'], $state['told_to']);
    $job = pg_mail_job_alive();
    $unsure = $state['sending'];

    while ($waiting && (microtime(true) < $until)) {
        $key = key($waiting);
        $person = array_shift($waiting);

        // Up to the one found at hand: also whoever came in before them since,
        // or that one's place would be written over and they told again.
        if (strcmp($key, $unsure) <= 0) {
            $went = 'failed';
        } else {
            $state['sending'] = $key;
            $state['mails'] += ($person['email'] !== '') ? 1 : 0;
            pg_calendar_day_close_save($day, $state);
            $went = pg_calendar_event_notice_deliver_parts($person, call_user_func($reader['parts'], $person['changes']), $job, $state['mails']);
        }

        $state[$went]++;
        $state['told_to'] = $key;
        $state['sending'] = (strcmp($key, $unsure) < 0) ? $unsure : '';

        if (($went === 'failed') && (count($state['left']) < PG_CALENDAR_DAY_CLOSE_LEFT)) {
            $state['left'] = array_merge($state['left'], $person['orders']);
        }
    }

    if ($waiting) {
        pg_calendar_day_close_save($day, $state);

        return array('view' => 'run', 'state' => $state, 'left_to_tell' => count($waiting));
    }

    $state['failed'] += count(pg_calendar_event_text_left($found['unreachable']));
    $state['done'] = time();
    pg_calendar_day_close_save($day, $state);
    pg_calendar_day_close_log($day, $state, $log_user);

    if ($state['off']) {
        pg_announce('calendar_day.closed', pg_calendar_day_close_event($day, $state));
    }

    return array('view' => 'result', 'state' => $state);
}

/**
 * What calendar_day.closed carries: the dates this closing took off. Pure.
 *
 * @param string $day
 * @param array  $state
 * @return array day, dates
 */
function pg_calendar_day_close_event($day, array $state)
{
    return array('day' => (string) $day, 'dates' => array_map(function ($key) {
        list($event_id, $number) = array_map('intval', explode(':', $key));

        return array('event_id' => $event_id, 'recurrence_number' => $number);
    }, array_values($state['off'])));
}

/**
 * The Site Log line of a closed day: how many, nobody by name.
 *
 * @param string $day
 * @param array  $state
 * @param string $log_user
 */
function pg_calendar_day_close_log($day, array $state, $log_user)
{
    log_activity(lang(array(
        'string' => 'Day closed on the calendar ({var:1}): dates removed: {var:2}, people who reserved told by e-mail: {var:3}, by text message: {var:4}, not told: {var:5}.',
        'vars'   => array($day, count($state['off']), $state['told'] + $state['waiting'], $state['texted'], $state['failed']))), $log_user);
}

/**
 * Whom the closing concerned, for its result.
 *
 * @param array $state a closing that is done
 * @return array orders (order id => order number) and left
 *               (pg_calendar_event_text_left(), those staff have to call)
 */
function pg_calendar_day_close_orders(array $state)
{
    $holders = pg_calendar_day_close_holders(pg_calendar_day_close_off($state, pg_calendar_day_close_events($state)));
    $left = array_map('intval', $state['left']);

    foreach ($holders as $holder) {
        if (pg_calendar_event_text_key($holder) === '') {
            $left[] = $holder['order_id'];
        }
    }

    return array('orders' => array_column($holders, 'order_number', 'order_id'), 'left' => pg_calendar_event_text_left_of($holders, $left));
}

/**
 * Drops a closing whose result was read.
 *
 * @param string $day
 * @param array  $user
 */
function pg_calendar_day_close_finish($day, array $user)
{
    pg_calendar_day_close_alone($day, function () use ($day, $user) {
        $state = pg_calendar_day_close_read($day);

        if ($state && ($state['done'] > 0) && pg_calendar_day_close_mine(pg_calendar_day_close_events($state), $user)) {
            pg_config_text_save(pg_calendar_day_close_name($day), '');
        }

        return array();
    });
}

/**
 * Every closing that is kept: under way, left half done, or with a result
 * nobody has closed.
 *
 * @return array day (YYYY-MM-DD) => pg_calendar_day_close_parse()
 */
function pg_calendar_day_close_all()
{
    $all = array();

    foreach (pg_schema_has('config_text') ? (array) db_items("SELECT name, value FROM config_text WHERE name LIKE 'event\\_day\\_close\\_%' ORDER BY name") : array() as $row) {
        $day = pg_calendar_day_close_day((string) preg_replace('/^event_day_close_(\d{4})(\d{2})(\d{2})$/', '$1-$2-$3', $row['name']));
        $state = pg_calendar_day_close_parse($row['value']);

        if (($day !== '') && $state) {
            $all[$day] = $state;
        }
    }

    return $all;
}
