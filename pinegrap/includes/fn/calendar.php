<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: Calendars, events and event location availability.
//
// Loaded by functions.php through require_once, never on its own. The
// functions were moved here from functions.php as they were; PG_FUNCTIONS_DIR
// is the software directory (what dirname(__FILE__) was in functions.php),
// see the note at the top of functions.php.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/ics_text.php');

/**
 * The name of a duplicated calendar event: the original's with the copy
 * suffix, the original cut so the suffix still fits the column.
 *
 * @param string $name
 * @param int    $max   calendar_events.name length
 * @return string
 */
function pg_calendar_event_copy_name($name, $max = 100)
{
    $name = (string) $name;
    $suffix_length = mb_strlen(lang(array('string' => '{var:1} (copy)', 'vars' => '')));
    $copy = lang(array('string' => '{var:1} (copy)', 'vars' => $name));

    if (mb_strlen($copy) <= $max) {
        return $copy;
    }

    return lang(array('string' => '{var:1} (copy)', 'vars' => rtrim(mb_substr($name, 0, max(0, $max - $suffix_length)))));
}

/**
 * Stops a calendar event copy whose query failed after the copy's row was
 * written: the copy's rows are removed first, so no half-made event (one
 * without its calendars, repeats or locations) is left behind.
 *
 * @param int $new_calendar_event_id the copy's id
 * @return void
 */
function pg_calendar_event_copy_failed($new_calendar_event_id)
{
    $id = (string) (int) $new_calendar_event_id;

    if ($id !== '0') {
        db_q("DELETE FROM calendar_events WHERE id = ?", array($id));
        db_q("DELETE FROM calendar_events_calendars_xref WHERE calendar_event_id = ?", array($id));
        db_q("DELETE FROM calendar_event_exceptions WHERE calendar_event_id = ?", array($id));
        db_q("DELETE FROM calendar_events_calendar_event_locations_xref WHERE calendar_event_id = ?", array($id));
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');
        pg_event_ticket_kinds_forget_event($id);
    }

    output_error(lang('Query failed.'));
}

/**
 * The seven days of a calendar row in column order, as date('w') counts
 * them (0 = Sunday), for a week that starts on the given day.
 *
 * @param int $first_day the day the week starts on, 0 (Sunday) to 6
 * @return int[] e.g. array(1, 2, 3, 4, 5, 6, 0) for a Monday start
 */
function pg_calendar_day_order($first_day)
{
    $order = array();

    for ($i = 0; $i < 7; $i++) {
        $order[] = ($first_day + $i) % 7;
    }

    return $order;
}

/**
 * The calendar condition of the check that a calendar event view page may
 * show an event: the event's calendars as a placeholder list. An event in no
 * calendar answers null, so the caller denies without running a query (an
 * empty list would build "WHERE ()", which fails).
 *
 * @param array $calendar_ids the ids of the calendars the event belongs to
 * @return array|null array($sql, $values) for db_q(), or null for no calendar
 */
function pg_calendar_event_view_calendar_condition($calendar_ids)
{
    $values = array();

    foreach ((array) $calendar_ids as $calendar_id) {
        $calendar_id = (string) $calendar_id;

        if (($calendar_id === '') || ($calendar_id === '0') || in_array($calendar_id, $values, true)) {
            continue;
        }

        $values[] = $calendar_id;
    }

    if (!$values) {
        return null;
    }

    return array('calendar_id IN (' . implode(', ', array_fill(0, count($values), '?')) . ')', $values);
}

/**
 * Whether the occurrence an event page is asked for takes place: the same
 * rule as reserving it (pg_calendar_reserve_occurrence_ok()). A repeating
 * event has its first date (no number, or 0) and each repeat up to its
 * stored count, less the dates removed from the calendar; a single event
 * has its one date whatever number the address carries. Pure.
 *
 * @param array $event             get_calendar_event()'s row: recurrence,
 *                                 total_recurrence_number, separate_reservations
 * @param mixed $recurrence_number the occurrence asked for, '' for the first
 * @param array $exceptions        the event's removed occurrence numbers
 * @return bool
 */
function pg_calendar_event_occurrence_shown(array $event, $recurrence_number, array $exceptions)
{
    return pg_calendar_reserve_occurrence_ok(
        (string) $recurrence_number,
        $event['recurrence'] ?? 0,
        $event['total_recurrence_number'] ?? 0,
        $event['separate_reservations'] ?? 0,
        $exceptions);
}

/**
 * pg_calendar_event_occurrence_shown() with the event's removed occurrences
 * read from calendar_event_exceptions (only a repeating event has any).
 *
 * @param array $event             get_calendar_event()'s row
 * @param mixed $recurrence_number the occurrence asked for, '' for the first
 * @return bool
 */
function pg_calendar_event_occurrence_takes_place(array $event, $recurrence_number)
{
    $exceptions = array();

    if ((string) ($event['recurrence'] ?? '') === '1') {
        $result = db_q("SELECT recurrence_number FROM calendar_event_exceptions WHERE calendar_event_id = ?", array((string) $event['id'])) or output_error(lang('Query failed.'));

        while ($row = mysqli_fetch_assoc($result)) {
            $exceptions[] = $row['recurrence_number'];
        }
    }

    return pg_calendar_event_occurrence_shown($event, $recurrence_number, $exceptions);
}

/**
 * How many times a stored event repeats after its first date, as the
 * calendar view and the calendar view feed expand it: the stored count for
 * a repeat type they can expand (day, week, month, year), else 0, so an
 * event with an empty type shows once instead of on its start day again
 * and again.
 *
 * @param mixed $recurrence_number calendar_events.recurrence_number
 * @param mixed $recurrence_type   calendar_events.recurrence_type
 * @return int 0 or more
 */
function pg_calendar_repeat_count($recurrence_number, $recurrence_type)
{
    if (!in_array((string) $recurrence_type, array('day', 'week', 'month', 'year'), true)) {
        return 0;
    }

    return max(0, (int) $recurrence_number);
}

/**
 * The start date of every instance of a repeating event.
 *
 * Instance 0 is the event itself; instances 1 to $recurrence_number follow by
 * day (only on the chosen weekdays), week, month (same day of the month, or
 * the same weekday of the same week, the fifth week read as the last) or year.
 * A day of the month the target month lacks becomes that month's last day.
 * When no weekday is chosen for a daily repeat the list stops at the first
 * instance that cannot be placed.
 *
 * @param string $start_date        'Y-m-d'
 * @param mixed  $recurrence_number The number of repeats (compared, not cast)
 * @param string $recurrence_type   'day', 'week', 'month' or 'year'
 * @param array  $days              'sun' ... 'sat' => 1 when the daily repeat runs that day
 * @param string $month_type        'day_of_the_month' or 'day_of_the_week'
 * @param string|null $until_date   'Y-m-d': the list stops before the first
 *                                  instance later than this day, so an event
 *                                  stored with a huge count is expanded only
 *                                  as far as a check needs
 * @return array  Instance number => start date
 */
function pg_calendar_event_recurrence_dates($start_date, $recurrence_number, $recurrence_type, $days, $month_type, $until_date = null)
{
    $event_start_date = $start_date;
    $dates = array();

    if ($recurrence_number > 0) {
        $event_start_date_parts = explode('-', $event_start_date);
        $event_start_year = $event_start_date_parts[0];
        $event_start_month = $event_start_date_parts[1];
        $event_start_day = $event_start_date_parts[2];

        // A monthly "day of the week" repeat keeps the week of the month the
        // event is in: 1 to 4, or the last week when it falls on the fifth.
        if (($recurrence_type == 'month') && ($month_type == 'day_of_the_week')) {
            $day_of_the_week = date('l', strtotime($event_start_date));
            $first_day_of_the_month_timestamp = strtotime($event_start_year . '-' . $event_start_month . '-01');

            $week = '';

            for ($week_index = 0; $week_index <= 3; $week_index++) {
                if ($event_start_date == date('Y-m-d', strtotime('+' . $week_index . ' week ' . $day_of_the_week, $first_day_of_the_month_timestamp))) {
                    $week = $week_index + 1;
                    break;
                }
            }

            if ($week == '') {
                $week = 'last';
            }
        }
    }

    for ($i = 0; $i <= $recurrence_number; $i++) {
        if ($i > 0) {
            switch ($recurrence_type) {
                case 'day':
                    $count = 0;

                    // Move on day by day to the next chosen weekday; seven
                    // misses mean no weekday is chosen, so stop the list.
                    while (true) {
                        $new_time = strtotime('+1 day', strtotime($event_start_date));
                        $event_start_date = date('Y-m-d', $new_time);
                        $day_of_the_week = strtolower(date('D', $new_time));

                        if (isset($days[$day_of_the_week]) && ($days[$day_of_the_week] == 1)) {
                            break;
                        }

                        $count++;

                        if ($count == 7) {
                            return $dates;
                        }
                    }

                    break;

                case 'week':
                    $new_time = mktime(0, 0, 0, $event_start_month, $event_start_day + (7 * $i), $event_start_year);
                    $event_start_date = date('Y', $new_time) . '-' . date('m', $new_time) . '-' . date('d', $new_time);
                    break;

                case 'month':
                    switch ($month_type) {
                        case 'day_of_the_month':
                            $new_time = mktime(0, 0, 0, $event_start_month + $i, 1, $event_start_year);
                            $new_event_start_year = date('Y', $new_time);
                            $new_event_start_month = date('m', $new_time);
                            $new_event_start_day = $event_start_day;

                            if (checkdate($new_event_start_month, $new_event_start_day, $new_event_start_year) == false) {
                                $new_event_start_day = date('t', mktime(0, 0, 0, $new_event_start_month, 1, $new_event_start_year));
                            }

                            $event_start_date = $new_event_start_year . '-' . $new_event_start_month . '-' . $new_event_start_day;
                            break;

                        case 'day_of_the_week':
                            $first_day_of_the_month_timestamp = mktime(0, 0, 0, $event_start_month + $i, 1, $event_start_year);

                            if ($week != 'last') {
                                $week_index = $week - 1;
                                $new_time = strtotime('+' . $week_index . ' week ' . $day_of_the_week, $first_day_of_the_month_timestamp);
                            } else {
                                $last_day_of_the_month_timestamp = strtotime(date('Y-m-t', $first_day_of_the_month_timestamp));

                                if (date('l', $last_day_of_the_month_timestamp) == $day_of_the_week) {
                                    $new_time = $last_day_of_the_month_timestamp;
                                } else {
                                    $new_time = strtotime('last ' . $day_of_the_week, $last_day_of_the_month_timestamp);
                                }
                            }

                            $event_start_date = date('Y-m-d', $new_time);
                            break;
                    }

                    break;

                case 'year':
                    $new_event_start_year = $event_start_year + $i;
                    $new_event_start_month = $event_start_month;
                    $new_event_start_day = $event_start_day;

                    if (checkdate($new_event_start_month, $new_event_start_day, $new_event_start_year) == false) {
                        $new_event_start_day = date('t', mktime(0, 0, 0, $new_event_start_month, 1, $new_event_start_year));
                    }

                    $event_start_date = $new_event_start_year . '-' . $new_event_start_month . '-' . $new_event_start_day;
                    break;
            }
        }

        if (($until_date !== null) && (strcmp($event_start_date, $until_date) > 0)) {
            break;
        }

        $dates[$i] = $event_start_date;
    }

    return $dates;
}

/**
 * The days of the week a stored event's daily repeat runs on, as the
 * functions that work its dates out take them.
 *
 * @param array $event calendar_events row: recurrence_day_sun..sat
 * @return array 'sun' ... 'sat' => 1 or 0
 */
function pg_calendar_event_repeat_days(array $event)
{
    $days = array();

    foreach (array('sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat') as $day) {
        $days[$day] = (int) ($event['recurrence_day_' . $day] ?? 0);
    }

    return $days;
}

/**
 * The dates of a stored event from its first one up to a day, by
 * pg_calendar_event_recurrence_dates(). The removed dates are among them: a
 * site page leaves them out, the panel's calendar still lists them. Pure.
 *
 * @param array       $event      calendar_events row: recurrence_number,
 *                                recurrence_type, recurrence_month_type,
 *                                recurrence_day_sun..sat
 * @param string      $start_date the event's first date, YYYY-MM-DD
 * @param string|null $until_date the last day wanted, YYYY-MM-DD, null for all
 * @return array occurrence number (0 for the first) => YYYY-MM-DD
 */
function pg_calendar_event_dates(array $event, $start_date, $until_date = null)
{
    return pg_calendar_event_recurrence_dates(
        $start_date,
        pg_calendar_repeat_count($event['recurrence_number'], $event['recurrence_type']),
        (string) $event['recurrence_type'],
        pg_calendar_event_repeat_days($event),
        (string) $event['recurrence_month_type'],
        $until_date);
}

/**
 * The query of the RSS feed of a calendar view page (get_page.php ?rss=true):
 * the published events of the page's calendars. A page with no calendar
 * chosen answers null, so the feed lists no event; without a calendar
 * condition the query would read every published event of every calendar.
 *
 * @param array $calendar_ids the ids of the page's calendars
 * @return array|null array($sql, $values) for db_q(), or null for no calendar
 */
function pg_calendar_view_feed_events_query($calendar_ids)
{
    $condition = pg_calendar_event_view_calendar_condition($calendar_ids);

    if ($condition === null) {
        return null;
    }

    return array(
        "SELECT
            calendar_events.id,
            calendar_events.name,
            calendar_events.short_description,
            calendar_events.all_day,
            calendar_events.start_time,
            calendar_events.end_time,
            calendar_events.recurrence_number,
            calendar_events.recurrence_type,
            calendar_events.recurrence_day_sun,
            calendar_events.recurrence_day_mon,
            calendar_events.recurrence_day_tue,
            calendar_events.recurrence_day_wed,
            calendar_events.recurrence_day_thu,
            calendar_events.recurrence_day_fri,
            calendar_events.recurrence_day_sat,
            calendar_events.recurrence_month_type
        FROM calendar_events
        LEFT JOIN calendar_events_calendars_xref ON calendar_events_calendars_xref.calendar_event_id = calendar_events.id
        WHERE
            (calendar_events.published = '1')
            AND (calendar_events_calendars_xref." . $condition[0] . ")",
        $condition[1],
    );
}

/**
 * The inactive cells a month grid needs before its first day and after its
 * last day so that every row starts on the week's first day.
 *
 * @param int $start_timestamp any moment of the month's first day
 * @param int $stop_timestamp  any moment of the month's last day
 * @param int $first_day       the day the week starts on, 0 (Sunday) to 6
 * @return array array('before' => int, 'after' => int), each 0 to 6
 */
function pg_calendar_month_padding($start_timestamp, $stop_timestamp, $first_day)
{
    return array(
        'before' => ((int) date('w', $start_timestamp) - $first_day + 7) % 7,
        'after'  => 6 - (((int) date('w', $stop_timestamp) - $first_day + 7) % 7),
    );
}

/**
 * The date a calendar view is asked for, as MM-DD-YYYY with a two-digit
 * month and day and a four-digit year, or '' when it is not a real date in
 * that order. The monthly and weekly views compare event dates with the
 * range as text, so an unpadded month or day ("3-1-2026") would leave every
 * event outside the range.
 *
 * @param mixed $date the date from the query string or the session
 * @return string e.g. '03-01-2026', or ''
 */
function pg_calendar_view_date($date)
{
    if (!is_string($date) || $date === '') {
        return '';
    }

    $parts = explode('-', $date);

    if ((count($parts) != 3)
        || !ctype_digit($parts[0]) || !ctype_digit($parts[1]) || !ctype_digit($parts[2])
        || !checkdate((int) $parts[0], (int) $parts[1], (int) $parts[2])
        || ((int) $parts[2] < 1000) || ((int) $parts[2] > 9999)) {
        return '';
    }

    return sprintf('%02d-%02d-%04d', (int) $parts[0], (int) $parts[1], (int) $parts[2]);
}

/**
 * The view a calendar view page draws. An upcoming page always draws the
 * upcoming list; any other page takes the view asked for in the address,
 * then the week on a phone, then the view kept in the session, then the
 * page's default. The upcoming list draws no view picker, so a month or
 * week page never takes it from the address or the session: a visitor
 * would be held in it with no way back.
 *
 * @param mixed  $default_view the page's default view
 * @param mixed  $asked_view   ?view= from the address, null when not given
 * @param mixed  $kept_view    the view kept in the session, null when none
 * @param string $device_type  'mobile' on a phone
 * @return string '', 'monthly', 'weekly' or 'upcoming'
 */
function pg_calendar_view_kind($default_view, $asked_view, $kept_view, $device_type)
{
    if ($default_view === 'upcoming') {
        return 'upcoming';
    }

    $views = array('', 'monthly', 'weekly');

    if (is_string($asked_view) && in_array($asked_view, $views, true)) {
        return $asked_view;
    }

    if ($device_type === 'mobile') {
        return 'weekly';
    }

    if (is_string($kept_view) && in_array($kept_view, $views, true)) {
        return $kept_view;
    }

    return in_array($default_view, $views, true) ? $default_view : 'monthly';
}

/**
 * Whether the days of a calendar grid are links that start an event: only
 * in the panel's full calendar (a user is given, not the dashboard's small
 * one), for a person who may manage calendars. Never on a site page.
 *
 * @param mixed $user    the panel user, or a false value on a site page
 * @param bool  $minimal the dashboard's small calendar
 * @return bool
 */
function pg_calendar_day_add_allowed($user, $minimal)
{
    if (!is_array($user) || $minimal) {
        return false;
    }

    return ((isset($user['role']) && ((int) $user['role'] < 3)) || !empty($user['manage_calendars']));
}

/**
 * A day of the panel's calendar grid as a link to Create Event on that day,
 * with the viewed calendar ticked when one is viewed.
 *
 * @param string $day         YYYY-MM-DD
 * @param string $calendar_id the viewed calendar, '' for All Calendars
 * @param string $day_text   the day in the site's date order, plain text
 * @param string $inner_html  what the link shows (the day number)
 * @param string $class       the link's classes
 * @return string
 */
function pg_calendar_day_add_link($day, $calendar_id, $day_text, $inner_html, $class = 'pg-cal-day-add')
{
    $url = 'add_calendar_event.php?date=' . rawurlencode((string) $day);

    if ((string) $calendar_id !== '') {
        $url .= '&calendar_id=' . rawurlencode((string) $calendar_id);
    }

    $label = lang(array('string' => 'Create an event on {var:1}', 'vars' => (string) $day_text));

    return '<a href="' . h($url) . '" class="' . h($class) . '" aria-label="' . h($label) . '" title="' . h($label) . '">' . $inner_html . '</a>';
}

/**
 * The mark before an unpublished event's name in a day of the panel's month:
 * the star, named for a screen reader. The event's tooltip says it to a
 * pointer (pg_calendar_occurrence_states()): a title here opened a second one
 * over it.
 *
 * @return string
 */
function pg_calendar_unpublished_mark()
{
    return '<span class="pg-cal-unpublished"><span aria-hidden="true">*</span><span class="visually-hidden">' . h(lang('Not published')) . ': </span></span>';
}

/**
 * The line under the panel's month that says what the star means, only
 * when an unpublished event is shown.
 *
 * @param bool $shown an unpublished event is in the view
 * @return string
 */
function pg_calendar_unpublished_legend($shown)
{
    if (!$shown) {
        return '';
    }

    return '<p class="pg-cal-legend small text-body-secondary px-3 mb-3"><span aria-hidden="true">*</span> ' . h(lang('Not published')) . '</p>';
}

/**
 * What a panel user may do with an event they see on the calendar: a user
 * who may not publish events neither opens a published one nor removes one
 * of its dates.
 *
 * @param array $event published
 * @param array $user  role, publish_calendar_events
 * @return array array('opens' => bool, 'changes' => bool)
 */
function pg_calendar_event_panel_rights($event, $user)
{
    $allowed = ($event['published'] == 0) || ($user['role'] < 3) || ($user['publish_calendar_events'] == true);

    return array('opens' => $allowed, 'changes' => $allowed);
}

/**
 * The reservation dot before an occurrence's name: a published date that
 * takes reservations through an enabled product, open while it is not over,
 * its sale has not closed, it has places left and its product can be bought;
 * '' for any other date.
 *
 * @param array       $event  get_calendar()'s row
 * @param array       $detail get_calendar_event()'s answer for the date
 * @param array|false $user   the panel user, false on the site
 * @return string HTML
 */
function pg_calendar_occurrence_availability($event, $detail, $user)
{
    $open = pg_calendar_occurrence_open($event, $detail, $user);

    return ($open === null) ? '' : pg_calendar_availability_icon($open, $user);
}

/**
 * Whether an occurrence takes reservations now.
 *
 * @param array       $event  get_calendar()'s row
 * @param array       $detail get_calendar_event()'s answer
 * @param array|false $user   the panel user, false on the site
 * @return bool|null null for one that offers none, is not published or is removed
 */
function pg_calendar_occurrence_open($event, $detail, $user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');

    if (($event['published'] != 1) || ($event['hidden_exception'] != 0) || ($event['reservations'] != 1) || ($detail['product_id'] == '') || ($detail['product_enabled'] != 1)) {
        return null;
    }

    // On the site the dot turns by the clock: a kept page ends there.
    if (!$user) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_event.php');
        pg_page_cache_ends_by(pg_page_cache_event_turns_at($detail, pg_page_cache_drawn_at()));
    }

    $open = (strtotime($detail['end_date_and_time']) >= time())
        && empty($detail['sale_closed']) && !pg_event_date_full($detail)
        && (($detail['inventory'] == 0) || ($detail['inventory_quantity'] > 0) || ($detail['backorder'] == 1));

    return $open && !pg_shop_off();
}

/**
 * A day as the upcoming list heads it: "Tuesday, January 5", with the year of
 * a day that is not in this one, in the order of the language the page is in
 * (pg_date_reader_order()) and with its punctuation.
 *
 * @param string      $date        YYYY-MM-DD
 * @param string      $date_format DATE_FORMAT, 'month_day' or 'day_month'
 * @param string      $year        this year
 * @param string|null $locale      the language's date format; pg_tr_locale()'s when null
 * @return string plain text
 */
function pg_calendar_upcoming_day($date, $date_format, $year, $locale = null)
{
    $day = strtotime($date);
    $pattern = pg_date_pattern('long', pg_date_reader_order($date_format, $locale), date('Y', $day) !== (string) $year);

    return strtr(date($pattern, $day), array(
        date('l', $day) => lang(date('l', $day)),
        date('F', $day) => lang(date('F', $day)),
    ));
}

/**
 * The calendars each of some events is in, read for all of them together. The
 * rows come unsorted, so an event's calendars stand in the order they were
 * ticked, the order of the classes the site prints.
 *
 * @param array    $event_ids the events' ids, one may come several times
 * @param callable $fetch     runs a SELECT and returns its rows (db_items)
 * @return array event id => calendar ids, as texts; an event in no calendar is
 *               left out
 */
function pg_calendar_ids_of_events(array $event_ids, $fetch = 'db_items')
{
    $calendar_ids = array();

    foreach (array_chunk(array_values(array_unique(array_map('intval', $event_ids))), 1000) as $ids) {
        $rows = call_user_func($fetch, "SELECT calendar_event_id, calendar_id
            FROM calendar_events_calendars_xref
            WHERE calendar_event_id IN (" . implode(',', $ids) . ")");

        foreach ((array) $rows as $row) {
            $calendar_ids[(int) $row['calendar_event_id']][] = (string) $row['calendar_id'];
        }
    }

    return $calendar_ids;
}

function get_calendar($calendar_id, $calendars, $view, $status, $user, $date, $link, $number_of_upcoming_events = '', $return = 'html', $output_minimal_calendar = false)
{
    $sql_join = '';
    // The weekly view only appends to the calendar, and the back-end upcoming
    // view prints a date selection it never builds: both start out empty.
    $output_calendar = '';
    $output_date_selection = '';
    // if at least one calendar was supplied, continue
    if ($calendars) {
        // assume that calendar id has not been verified until we find out otherwise
        $calendar_id_verified = false;
        // loop through calendars in order to verify if supplied calendar is one of the supplied calendars
        foreach ($calendars as $calendar) {
            if ($calendar['id'] == $calendar_id) {
                $calendar_id_verified = true;
            }
        }
        // clear calendar id if it was not verified
        if ($calendar_id_verified == false) {
            $calendar_id = '';
        }
        // The date is MM-DD-YYYY, as the month/week navigation links build it,
        // but it also arrives from the query string and is kept in the session.
        // Anything else is dropped so the views fall back to the current date:
        // mktime() below rejects non-integer parts (a TypeError on PHP 8), and a
        // bad value that stuck in the session would break every later request.
        // A date that is not text (an array kept by an older version) is
        // dropped the same way.
        // The views compare dates as text, so the month and day are written
        // with two digits ("3-1-2026" showed an empty month).
        $date = pg_calendar_view_date($date);
        // Panel only: a day starts an event, and a star names an unpublished one.
        $day_add = pg_calendar_day_add_allowed($user, $output_minimal_calendar);
        $unpublished_shown = false;
        // The dots drawn, for the line under the site's calendar.
        $availability_icons = array();
        // The Calendars screen draws an event on each of its days, its month
        // in whole weeks; the dashboard's Calendars card reads the same rows
        // as an array, and the classic dashboard's small table marks each of
        // the days. The site's page draws it on each of its days too, in the
        // month and in the week. The rows handed to the calendar system widget
        // keep an event on its first day: it finds the later days itself.
        $by_day = $user && !$output_minimal_calendar && ($view != 'upcoming');
        $site_by_day = !$user && ($return != 'array') && ($view != 'upcoming');
        $last_day_known = $by_day || $output_minimal_calendar || $site_by_day;
        // An event stands on several days and in the month and its list: its
        // details are read once.
        $event_details = array();
        $event_detail = function ($event) use (&$event_details) {
            $key = $event['id'] . '-' . $event['recurrence_number'];

            if (!isset($event_details[$key])) {
                $event_details[$key] = get_calendar_event($event['id'], $event['recurrence_number']);
            }

            return $event_details[$key];
        };
        if ($last_day_known) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_month.php');
        }
        switch ($view) {
            case '':
            case 'monthly':
                // if date is supplied, then use date
                if ($date) {
                    // Split date into parts.
                    $date_parts = explode('-', $date);
                    $start_month = $date_parts[0];
                    $start_day = '01';
                    $start_year = $date_parts[2];
                    $start_timestamp = mktime(0, 0, 0, $start_month, $start_day, $start_year);
                    $stop_month = $start_month;
                    $stop_day = date('t', $start_timestamp);
                    $stop_year = $start_year;
                    $stop_timestamp = mktime(0, 0, 0, $stop_month, $stop_day, $stop_year);
                    // else date is not supplied, so use current month
                } else {
                    $timestamp = time();
                    $start_month = date('m', $timestamp);
                    $start_day = '01';
                    $start_year = date('Y', $timestamp);
                    $start_timestamp = mktime(0, 0, 0, $start_month, $start_day, $start_year);
                    $stop_month = date('m', $timestamp);
                    $stop_day = date('t', $timestamp);
                    $stop_year = date('Y', $timestamp);
                    $stop_timestamp = mktime(0, 0, 0, $stop_month, $stop_day, $stop_year);
                }
                $decrease_timestamp = mktime(0, 0, 0, $start_month - 1, 1, $start_year);
                $decrease_date = date('m', $decrease_timestamp) . '-' . date('d', $decrease_timestamp) . '-' . date('Y', $decrease_timestamp);
                $increase_timestamp = mktime(0, 0, 0, $start_month + 1, 1, $start_year);
                $increase_date = date('m', $increase_timestamp) . '-' . date('d', $increase_timestamp) . '-' . date('Y', $increase_timestamp);
                // If we are in softwares backend, then prepare items that only appear in the backend
                if ($user) {
                    // One row on a phone (.pg-toolbar-head): the stepper and
                    // the month's name, which goes under the stepper when a
                    // large text size leaves it no room; a block as before
                    // from 768 px up.
                    $output_date_selection = '
                    <div class="pg-toolbar-head flex-wrap">
                    <div class="pg-cal-nav md:my-3">
                        <a href="?date=' . h($decrease_date) . '&amp;calendar_id=' . h($calendar_id) . '&amp;view=' . h($view) . '&amp;status=' . h($status) . '" class="pg-button pg-button-quiet pg-button-sm pg-button-icon previous" aria-label="' . h(lang('Previous month')) . '"><span class="bi bi-chevron-left" aria-hidden="true"></span></a>
                        <a href="?date" class="pg-button pg-button-quiet pg-button-sm this_month">' . lang('This Month') . '</a>
                        <a href="?date=' . h($increase_date) . '&amp;calendar_id=' . h($calendar_id) . '&amp;view=' . h($view) . '&amp;status=' . h($status) . '" class="pg-button pg-button-quiet pg-button-sm pg-button-icon next" aria-label="' . h(lang('Next month')) . '"><span class="bi bi-chevron-right" aria-hidden="true"></span></a>
                    </div>
                    <span class="fw-bolder text-nowrap">' . h(lang(date('F', $start_timestamp))) . ' ' . h(date('Y', $start_timestamp)) . '</span>
                    </div>';
                } else {
                    // else this is for a front-end view
                    $output_date_selection = '<a href="?date=' . h($decrease_date) . '&amp;calendar_id=' . h($calendar_id) . '&amp;view=' . h($view) . '&amp;status=' . h($status) . '" class="button_3d_secondary software_button_small_secondary previous">&lt;</a> 

                    <a href="?date" class="button_3d_secondary software_button_small_secondary this_month">' . lang('This Month') . '</a>

                    <a href="?date=' . h($increase_date) . '&amp;calendar_id=' . h($calendar_id) . '&amp;view=' . h($view) . '&amp;status=' . h($status) . '" class="button_3d_secondary software_button_small_secondary next">&gt;</a> &nbsp; 

                    <span style="font-weight: bold; vertical-align: middle; font-size: 150%">' . h(lang(date('F', $start_timestamp))) . ' ' . h(date('Y', $start_timestamp)) . '</span>';
                }
                break;
            case 'weekly':
                // if date is supplied, then use date
                if ($date) {
                    // Split date into parts.
                    $date_parts = explode('-', $date);
                    $date_month = $date_parts[0];
                    $date_day = $date_parts[1];
                    $date_year = $date_parts[2];
                    $date_timestamp = mktime(0, 0, 0, $date_month, $date_day, $date_year);
                    // else date is not supplied, so use current week
                } else {
                    $date_timestamp = time();
                }
                // The week starts on the panel or site language's first day
                // (Monday in Turkish), like the date pickers and the list
                // screens' period navigator.
                $first_day = pg_list_period_week_first_day();
                $week = pg_list_period_week($date_timestamp, 0, $first_day);
                $previous_week = pg_list_period_week($date_timestamp, -1, $first_day);
                $next_week = pg_list_period_week($date_timestamp, 1, $first_day);
                $week_start_time = mktime(0, 0, 0, $week['start_month'], $week['start_day'], $week['start_year']);
                $week_stop_time = mktime(0, 0, 0, $week['stop_month'], $week['stop_day'], $week['stop_year']);
                $start_month = $week['start_month'];
                $start_day = $week['start_day'];
                $start_year = $week['start_year'];
                $start_timestamp = $week_start_time;
                $stop_month = $week['stop_month'];
                $stop_day = $week['stop_day'];
                $stop_year = $week['stop_year'];
                $stop_timestamp = $week_stop_time;
                $decrease_date = $previous_week['start_month'] . '-' . $previous_week['start_day'] . '-' . $previous_week['start_year'];
                $increase_date = $next_week['start_month'] . '-' . $next_week['start_day'] . '-' . $next_week['start_year'];
                // If we are in softwares backend, then prepare items that only appear in the backend
                if ($user) {
                    // One row on a phone (.pg-toolbar-head): the stepper and
                    // the week as its short range ('30 Nov – 6 Dec 2026'),
                    // beside it, or under it when a large text size leaves it
                    // no room; the long dates above the stepper from 768 px
                    // up, as before.
                    $output_date_selection = '
                    <div class="pg-toolbar-head flex-wrap">
                    <span class="d-none md:d-block fw-bold mb-2">
                        ' . get_absolute_time(array(
                            'timestamp' => $week_start_time,
                            'type' => 'date',
                            'size' => 'long'
                        )) . ' - ' . get_absolute_time(array(
                            'timestamp' => $week_stop_time,
                            'type' => 'date',
                            'size' => 'long'
                        )) . '
                    </span>
                    <div class="pg-cal-nav">
                        <a href="?date=' . h($decrease_date) . '&amp;calendar_id=' . h($calendar_id) . '&amp;view=' . h($view) . '&amp;status=' . h($status) . '" class="pg-button pg-button-quiet pg-button-sm pg-button-icon" aria-label="' . h(lang('Previous week')) . '"><span class="bi bi-chevron-left" aria-hidden="true"></span></a>
                        <a href="?date" class="pg-button pg-button-quiet pg-button-sm this_week">' . lang('This Week') . '</a>
                        <a href="?date=' . h($increase_date) . '&amp;calendar_id=' . h($calendar_id) . '&amp;view=' . h($view) . '&amp;status=' . h($status) . '" class="pg-button pg-button-quiet pg-button-sm pg-button-icon" aria-label="' . h(lang('Next week')) . '"><span class="bi bi-chevron-right" aria-hidden="true"></span></a>
                    </div>
                    <span class="md:d-none small fw-bold lh-sm">' . h(pg_list_period_heading($week, null, true)) . '</span>
                    </div> ';
                } else {
                    // else this is for a front-end view
                    $output_date_selection = '<a href="?date=' . h($decrease_date) . '&amp;calendar_id=' . h($calendar_id) . '&amp;view=' . h($view) . '&amp;status=' . h($status) . '" class="software_button_small_secondary">&lt;</a> <span style="font-weight: bold; vertical-align: middle;">' . get_absolute_time(array(
                        'timestamp' => $week_start_time,
                        'type' => 'date',
                        'size' => 'long'
                    )) . ' - ' . get_absolute_time(array(
                            'timestamp' => $week_stop_time,
                            'type' => 'date',
                            'size' => 'long'
                        )) . '</span> <a href="?date=' . h($increase_date) . '&amp;calendar_id=' . h($calendar_id) . '&amp;view=' . h($view) . '&amp;status=' . h($status) . '" class="software_button_small_secondary">&gt;</a> <a href="?date" class="software_button_small_secondary this_week">' . lang('This Week') . '</a>';
                }


                break;
            case 'upcoming':
                // set current timestamp
                $date_timestamp = time();
                // set start date
                $start_month = date('m', $date_timestamp);
                $start_day = date('d', $date_timestamp);
                $start_year = date('Y', $date_timestamp);
                // set end date
                $stop_month = '99';
                $stop_day = '99';
                $stop_year = '9999';
                break;
        }
        $start_date = $start_month . '-' . $start_day . '-' . $start_year;
        $start_date_for_comparison = $start_year . '-' . $start_month . '-' . $start_day;
        $stop_date = $stop_month . '-' . $stop_day . '-' . $stop_year;
        $stop_date_for_comparison = $stop_year . '-' . $stop_month . '-' . $stop_day;
        // The days drawn: a month's whole weeks reach into its neighbours.
        $drawn_dates = array();
        if ($by_day) {
            $drawn_dates = pg_list_period_whole_weeks(($view == 'weekly') ? $start_date_for_comparison : $start_year . '-' . $start_month);
            $start_date_for_comparison = $drawn_dates[0];
            $stop_date_for_comparison = $drawn_dates[count($drawn_dates) - 1];
        } else if ($site_by_day) {
            // The site's month leaves the neighbour months' days empty.
            $whole_weeks = pg_list_period_whole_weeks(($view == 'weekly') ? $start_date_for_comparison : $start_year . '-' . $start_month);
            foreach ($whole_weeks as $day) {
                if (($start_date_for_comparison <= $day) && ($day <= $stop_date_for_comparison)) {
                    $drawn_dates[] = $day;
                }
            }
        }
        $output_calendar_pick_list = '';
        $output_update_calendar_view_form = '';
        // if the view is monthly, weekly, or if we are in the backend, then prepare calendar update form
        if (($view == 'monthly') || ($view == 'weekly') || ($user)) {
            // if there is more than one calendar, then prepare to output calendar pick list
            if (count($calendars) > 1) {
                $output_calendar_options = '<option value="">-' . lang('All Calendars') . '-</option>';
                // loop through all calendars in order to prepare calendar pick list
                foreach ($calendars as $calendar) {
                    // if calendar is the current selected calendar, prepare to select calendar
                    if ($calendar['id'] == $calendar_id) {
                        $selected = ' selected="selected"';
                    } else {
                        $selected = '';
                    }
                    // prepare to output calendar option
                    $output_calendar_options .= '<option value="' . h($calendar['id']) . '"' . $selected . '>' . h($calendar['name']) . '</option>';
                }
                // if this is for a back-end view then set the update button class
                if ($user) {
                    $output_calendar_pick_list = '<select name="calendar_id" class="form-control my-1" aria-label="' . h(lang('Calendar')) . '" onchange="submit_form(\'form\')">' . $output_calendar_options . '</select>';
                } else {
                    // else this is for a front-end view
                    $output_calendar_pick_list = '<select name="calendar_id" class="software_select" aria-label="' . h(lang('Calendar')) . '">' . $output_calendar_options . '</select>';
                }

            }

            $output_view_monthly_selected = '';
            $output_view_weekly_selected = '';
            switch ($view) {
                case 'monthly':
                    $output_view_monthly_selected = ' selected="selected"';
                    break;
                case 'weekly':
                    $output_view_weekly_selected = ' selected="selected"';
                    break;
            }

            $output_status_pick_list = '';

            // if this is for a back-end view then set the update button class
            if ($user) {

                $all_selected = '';
                $published_selected = '';
                $not_published_selected = '';
                switch ($status) {
                    case '':
                        $all_selected = ' selected="selected"';
                        break;
                    case 'published':
                        $published_selected = ' selected="selected"';
                        break;
                    case 'not_published':
                        $not_published_selected = ' selected="selected"';
                        break;
                }

                $output_update_calendar_view_form = '
                    <div class="card-header">
                        <div class="calendar_view row gx-0 md:gx-7 my-2 md:my-3">
                            <div class="col-12 xl:col-4 text-center xl:text-start">
                                ' . $output_date_selection . '
                            </div>
                            <div class="col-12 xl:col-8 text-center xl:text-start">
                                <form id="form" method="get" class="row gx-0 md:gx-7 md:justify-content-end pg-toolbar-tools">
                                    <input type="hidden" name="date" value="' . h($date) . '">
                                    <div class="col-auto align-self-center">
                                        ' . $output_calendar_pick_list . '
                                    </div>
                                    <div class="col-auto align-self-center">
                                        <select name="view" class="form-control my-1" aria-label="' . h(lang('View')) . '" onchange="submit_form(\'form\')">
                                            <option value="monthly"' . $output_view_monthly_selected . '>' . lang('Monthly') . '</option>
                                            <option value="weekly"' . $output_view_weekly_selected . '>' . lang('Weekly') . '</option>
                                        </select>
                                    </div>
                                    <div class="col-auto align-self-center">
                                        <div class="input-group flex-wrap">
                                            <div class="input-group-text my-1">' . lang('Status') . ':</div>
                                            <select name="status" class="form-control w-auto my-1" aria-label="' . h(lang('Status')) . '" onchange="submit_form(\'form\')"><option value=""' . $all_selected . '>-' . lang('All') . '-</option><option value="published"' . $published_selected . '>' . lang('Published') . '</option><option value="not_published"' . $not_published_selected . '>' . lang('Not published') . '</option></select>
                                        </div>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>';


            } else {
                // else this is for a front-end view

                $output_update_calendar_view_form = '<div class="calendar_view">

                    <div style="float: left; padding-right: 1em; padding-bottom: .5em; margin-top: .25em;">' . $output_date_selection . '</div>

                    <div class="desktop_right" style="float: right">

                        <form method="get">

                            <input type="hidden" name="date" value="' . h($date) . '">

                            <table>

                                <tr>

                                    <td class="mobile_left mobile_width" style="padding-right: 1em; padding-bottom: .5em;">

                                        ' . $output_calendar_pick_list . '

                                    </td>

                                    <td class="mobile_left mobile_width" style="padding-right: 1em; padding-bottom: .5em;">

                                        <select name="view" class="software_select" aria-label="' . h(lang('View')) . '">

                                            <option value="monthly"' . $output_view_monthly_selected . '>' . lang('Monthly') . '</option>

                                            <option value="weekly"' . $output_view_weekly_selected . '>' . lang('Weekly') . '</option>

                                        </select>

                                    </td>

                                        ' . $output_status_pick_list . '

                                    <td class="mobile_left mobile_width" style="padding-right: 0; padding-bottom: .5em;">
                                        <button type="submit" name="submit_update" value="Update" class="software_input_submit_small_secondary">' . lang('Update') . '</button>
                                    </td>

                                </tr>

                            </table>

                        </form>

                    </div>

                    <div style="clear: both"></div>

                </div>';
            }
        }
        // prepare sql for status
        $sql_status = "";
        switch ($status) {
            case 'published':
                $sql_status = "(calendar_events.published = '1')";
                break;
            case 'not_published':
                $sql_status = "(calendar_events.published = '0')";
                break;
        }
        $sql_calendar = "";
        // if a calendar was supplied, prepare SQL to only get calendar events for that calendar
        if ($calendar_id) {
            // if there is sql for the status, then prepare AND
            if ($sql_status != '') {
                $sql_calendar .= "AND ";
            }
            $sql_join = "LEFT JOIN calendar_events_calendars_xref ON calendar_events.id = calendar_events_calendars_xref.calendar_event_id";
            $sql_calendar .= "(calendar_events_calendars_xref.calendar_id = '" . escape($calendar_id) . "')";
            // else a calendar was not supplied, so prepare SQL to only get calendars that were supplied
        } else {
            // If this is not the back end
            if (!$user) {
                // if there is sql for the status, then prepare AND
                if ($sql_status != '') {
                    $sql_calendar .= "AND ";
                }
                $sql_calendars = "";
                // For each calendar, create an or sql statement
                foreach ($calendars as $calendar) {
                    if ($sql_calendars) {
                        $sql_calendars .= " OR ";
                    }
                    $sql_calendars .= "(calendar_events_calendars_xref.calendar_id = '" . escape($calendar['id']) . "')";
                }
                $sql_calendar .= "($sql_calendars)";
                $sql_join = "LEFT JOIN calendar_events_calendars_xref ON calendar_events.id = calendar_events_calendars_xref.calendar_event_id";
            }
        }
        $sql_where = "";
        if (($sql_status != '') || ($sql_calendar != '')) {
            $sql_where = "WHERE

                    $sql_status

                    $sql_calendar";
        }
        // get calendar event exceptions
        $query = "SELECT

                calendar_event_id,

                recurrence_number

            FROM calendar_event_exceptions";
        $result = mysqli_query(db::$con, $query);
        // The removed occurrences of each event, by its id.
        $calendar_event_exceptions = array();
        while ($row = mysqli_fetch_assoc($result)) {
            $calendar_event_exceptions[$row['calendar_event_id']][] = $row['recurrence_number'];
        }
        // get calendar events
        $query = "SELECT

                calendar_events.id,

                calendar_events.name,

                calendar_events.published,

                calendar_events.short_description,

                calendar_events.all_day,

                calendar_events.start_time,

                calendar_events.end_time,

                calendar_events.show_start_time,

                calendar_events.recurrence_number,

                calendar_events.recurrence_type,

                calendar_events.recurrence_day_sun,

                calendar_events.recurrence_day_mon,

                calendar_events.recurrence_day_tue,

                calendar_events.recurrence_day_wed,

                calendar_events.recurrence_day_thu,

                calendar_events.recurrence_day_fri,

                calendar_events.recurrence_day_sat,

                calendar_events.recurrence_month_type,

                calendar_events.reservations

            FROM calendar_events

            $sql_join

            $sql_where";
        $result = mysqli_query(db::$con, $query);
        $calendar_events = array();
        // Add each event information to an array
        while ($row = mysqli_fetch_assoc($result)) {
            $calendar_events[] = $row;
        }
        $events = array();
        $processed_events = array();
        // loop through all calendar events
        foreach ($calendar_events as $calendar_event) {
            $id = $calendar_event['id'];
            // The site's calendar in the page's language: a widget prints the
            // time and the name as one text. The panel's keeps the stored one.
            $name = $user ? $calendar_event['name'] : pg_tr_data_text((string) $calendar_event['name']);
            $published = $calendar_event['published'];
            $short_description = $user ? $calendar_event['short_description'] : pg_tr_data_text((string) $calendar_event['short_description']);
            $all_day = $calendar_event['all_day'];
            $event_start_date_and_time = $calendar_event['start_time'];
            // A stored repeat type the calendar cannot expand (an empty enum
            // value) shows the event once instead of on its start day again
            // and again.
            $recurrence_number = pg_calendar_repeat_count($calendar_event['recurrence_number'], $calendar_event['recurrence_type']);
            $reservations = $calendar_event['reservations'];
            // An event in several calendars has a row for each. The ids seen are
            // the keys, so a long calendar is not searched again for each event.
            if (!isset($processed_events[$id])) {
                $processed_events[$id] = true;
                // if a user was not supplied or user has access to calendar event, then continue
                if (!$user || (validate_calendar_event_access($id) == true)) {
                    // split event start date and time into parts
                    $event_start_date_and_time_parts = explode(' ', $event_start_date_and_time);
                    $event_start_date = $event_start_date_and_time_parts[0];
                    $event_start_time = $event_start_date_and_time_parts[1];
                    $calendar_exceptions = array();
                    if ($recurrence_number > 0) {
                        $calendar_exceptions = $calendar_event_exceptions[$id] ?? array();
                    }
                    // Create a new event for each recurrence up to the last day of the view.
                    foreach (pg_calendar_event_dates($calendar_event, $event_start_date, $stop_date_for_comparison) as $i => $event_start_date) {
                        // We will use this variable to stop the calculations if the recurrence number is hidden by an exception
                        $halt_on_exception = '0';
                        $hidden_exception = '0';
                        // If calendar_exceptions is not empty.
                        if (count($calendar_exceptions) > 0) {
                            // Check if this recurrence is an exception.
                            if (in_array($i, $calendar_exceptions)) {
                                // If we are not in software's backend, do not worry about this date anymore.
                                if (!$user) {
                                    $halt_on_exception = '1';
                                    // else, we are in softwares backend, so print the correct link (remove, unremove) to all the user to make an exception
                                } else {
                                    $halt_on_exception = '0';
                                    $hidden_exception = '1';
                                }
                                // The recurrence was not an exception, so do not hide it.
                            } else {
                                $hidden_exception = '0';
                            }
                        }
                        if ($halt_on_exception == '0') {
                            $event_end_date = $last_day_known ? pg_calendar_occurrence_last_day($event_start_date, $event_start_date_and_time, (string) $calendar_event['end_time'], $all_day) : $event_start_date;
                            // The upcoming list keeps an occurrence until it ends; the
                            // other views take one with a day in the selected date range.
                            $in_view = ($view == 'upcoming')
                                ? !pg_calendar_occurrence_ended($event_start_date, $event_start_date_and_time, (string) $calendar_event['end_time'], $date_timestamp)
                                : (($start_date_for_comparison <= $event_end_date) && ($event_start_date <= $stop_date_for_comparison));
                            if ($in_view) {
                                $events[] = array(
                                    'id' => $id,
                                    'name' => $name,
                                    'published' => $published,
                                    'short_description' => $short_description,
                                    'event_start_date' => $event_start_date,
                                    'event_end_date' => $event_end_date,
                                    'event_start_time' => $event_start_time,
                                    'show_start_time' => $calendar_event['show_start_time'],
                                    'event_start_date_and_time' => $event_start_date . ' ' . $event_start_time,
                                    'recurring_event' => $recurrence_number,
                                    'recurrence_number' => $i,
                                    'all_day' => $all_day,
                                    'hidden_exception' => $hidden_exception,
                                    'reservations' => $reservations
                                );
                            }
                        }
                    }
                }
            }
        }
        // sort events by date and time
        array_multisort(array_column($events, 'event_start_date_and_time'), SORT_ASC, $events);
        // The upcoming list ends at the number asked for: nothing is read for
        // the events after it.
        if (($view == 'upcoming') && ($number_of_upcoming_events > 0)) {
            $events = array_slice($events, 0, (int) $number_of_upcoming_events);
        }
        // The site prints a class for each calendar an event is in (e.g. for a
        // background color of its own), so its events carry their calendars.
        if (!$user) {
            $calendars_of_events = pg_calendar_ids_of_events(array_column($events, 'id'));
            foreach ($events as $key => $event) {
                $events[$key]['calendars'] = $calendars_of_events[$event['id']] ?? array();
            }
        }
        // The calendar system widget lays the occurrences out itself: the
        // monthly and weekly views hand back the expanded, sorted events
        // instead of markup, as the upcoming view already could. For a panel
        // user they are the screen's rows: of whole weeks, each with the last
        // day it stands on as event_end_date.
        if (($return == 'array') && ($view != 'upcoming')) {
            return $events;
        }
        // The ticket kinds of the events drawn are read at once.
        if ($events && ($return != 'array')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');
            pg_event_ticket_kinds_prime(array_column($events, 'id'));
        }
        // Output Calendar based on View
        if ($view == 'upcoming') {
            // If the request asked for the data as an array instead of HTML, then just return that.
            if ($return == 'array') {
                if ($number_of_upcoming_events) {
                    return array_slice($events, 0, $number_of_upcoming_events);
                } else {
                    return $events;
                }
            }
            // Output Upcoming View
            // if there is at least one event, prepare to list events
            if ($events) {
                $output_calendar_data = '';
                $event_counter = 0;
                // loop through all events in order to build list
                foreach ($events as $key => $event) {
                    // increment the event counter
                    $event_counter++;
                    // if event start date is not equal to previous event start date, then open new container for this day
                    if (!isset($events[$key - 1]) || ($event['event_start_date'] != $events[$key - 1]['event_start_date'])) {
                        $output_day = h(pg_calendar_upcoming_day($event['event_start_date'], DATE_FORMAT, date('Y')));
                        $output_calendar_data .= '<p class="row_' . ($event_counter % 2) . '"><span style="font-weight:bold;">' . $output_day . '</span><br>';
                    }
                    $output_calendar_classes = '';
                    // Loop through the calendars for this event in order to add a class for calendar that the event is assigned to.
                    // (e.g. in order to add a different background color behind each event based on the calendar that the event is in).
                    foreach (($event['calendars'] ?? array()) as $calendar) {
                        // If a class has already been added, then add a space for separation.
                        if ($output_calendar_classes != '') {
                            $output_calendar_classes .= ' ';
                        }
                        $output_calendar_classes .= 'calendar_' . $calendar;
                    }
                    $recurring_query_string = pg_calendar_occurrence_query($event['recurrence_number']);
                    // One that began on an earlier day stands under that day, so
                    // it says from when to when it runs.
                    $began_earlier = ($event['event_start_date'] < $start_date_for_comparison);
                    // get additional calendar event data
                    $calendar_event = ($link || $began_earlier) ? get_calendar_event($event['id'], $event['recurrence_number']) : array();
                    // if there should be a link, then prepare link
                    if ($link) {
                        $output_availability_icon = pg_calendar_occurrence_availability($event, $calendar_event, $user);
                        $availability_icons[] = $output_availability_icon;
                        $output_link = $output_availability_icon . '<a href="' . h(escape_url($link)) . '?id=' . h($event['id']) . h($recurring_query_string) . '">' . h($event['name']) . '</a>';
                        // else there should not be a link, so prepare plain text
                    } else {
                        $output_link = h($event['name']);
                    }
                    // output event on it's own line
                    $output_calendar_data .= '<span class="' . $output_calendar_classes . '">' . $output_link . '</span><br />';
                    if ($began_earlier) {
                        $output_calendar_data .= h($calendar_event['date_and_time_range']) . '<br />';
                    }
                    // if next event start date is not equal to current event start date, or if this is the last event to be outputted, then close container for this day
                    if (!isset($events[$key + 1]) || ($events[$key + 1]['event_start_date'] != $event['event_start_date']) || ($event_counter == $number_of_upcoming_events)) {
                        $output_calendar_data .= '</p>';
                    }
                    // if the number of upcoming events is greater than zero, and if the event counter is equal to the number of upcoming events
                    // then break loop.
                    if (($number_of_upcoming_events > 0) && ($event_counter == $number_of_upcoming_events)) {
                        break;
                    }
                }
                // else there are no events, so prepare notice
            } else {
                $output_calendar_data = '<div>' . lang('There are no upcoming calendar events.') . '</div>';
            }
            $output_calendar = '<div class="upcoming">' . $output_calendar_data . '</div>';
        } else {
            // Only the month draws the star the line explains.
            foreach (($by_day && ($view != 'weekly')) ? $events : array() as $event) {
                $unpublished_shown = $unpublished_shown || ($event['published'] == 0);
            }
            if ($by_day && ($view != 'weekly')) {
                $output_calendar = pg_calendar_month_html($start_year . '-' . $start_month, $events, array(
                    'user'        => $user,
                    'link'        => $link,
                    'calendar_id' => $calendar_id,
                    'day_add'     => $day_add,
                    'details'     => function ($event) use ($user) {
                        $detail = get_calendar_event($event['id'], $event['recurrence_number']);

                        return array(
                            'clock'        => (!$event['all_day'] && $event['show_start_time'])
                                ? date((TIME_FORMAT == 'twelve_hours') ? 'g:i A' : 'H:i', strtotime($event['event_start_date_and_time'])) : '',
                            'range'        => $detail['date_and_time_range'],
                            'open'         => pg_calendar_occurrence_open($event, $detail, $user),
                            'over'         => strtotime($detail['end_date_and_time']) < time(),
                        );
                    },
                ));
                // Output Monthly View
            } else if ($view != 'weekly') {
                $days = pg_calendar_small_month_days($events, $start_year, $start_month);
                $output_calendar_data = '';
                // Rows start on the language's first day of the week (Monday
                // in Turkish), like the date pickers.
                $first_day = pg_list_period_week_first_day();
                $padding = pg_calendar_month_padding($start_timestamp, $stop_timestamp, $first_day);
                $output_calendar_data .= '<tr class="data">';

                // loop through all days from month before that appear greyed-out on calendar
                for ($i = 1; $i <= $padding['before']; $i++) {
                    $output_calendar_data .= '<td class="inactive">&nbsp;</td>';
                }
                // loop through all days in the month
                for ($i = 1; $i <= $stop_day; $i++) {
                    $day_timestamp = mktime(0, 0, 0, $start_month, $i, $start_year);
                    $current_day_timestamp = mktime(0, 0, 0, date('m'), date('d'), date('Y'));
                    // date('w') is a number whatever the language: 0 = Sunday.
                    $day_of_week = (int) date('w', $day_timestamp);
                    // if this day is the week's first day and this is not the first day of the month, then start new row
                    if (($day_of_week === $first_day) && ($i != 1)) {
                        $output_calendar_data .= '<tr class="data">';
                    }
                    if ($day_timestamp == $current_day_timestamp) {
                        $output_day_number = '<span class="today">' . $i . '</span>';
                        $output_today_class = 'today';
                    } else {
                        $output_day_number = $i;
                        $output_today_class = '';
                    }
                    // start cell
                    $output_calendar_data .= '<td class="' . $output_today_class . '"><div ' . ($user ? 'class="calendar-day-wrapper text-end"' : 'style="text-align: right;" class="calendar-day-wrapper"') . '>' . $output_day_number . '</div>';
                    // if there are events for this day
                    if (isset($days[$i]) && $days[$i]) {

                        $output_calendar_data .= '<span class="calendar-events">';

                        // loop through all events for this day
                        foreach ($days[$i] as $event) {
                            // The dashboard's small card marks an event with a star.
                            if ($output_minimal_calendar == true) {
                                $output_calendar_data .= '<span class="calendar-event-icon">*</span>';
                                continue;
                            }
                            // A class for each calendar that the event is in (e.g. in order to add a
                            // different background color behind each event based on its calendar).
                            $output_calendar_classes = implode(' ', array_map(function ($calendar) {
                                return 'calendar_' . $calendar;
                            }, $event['calendars'] ?? array()));
                            // get additional calendar event data
                            $calendar_event = $event_detail($event);
                            $recurring_query_string = pg_calendar_occurrence_query($event['recurrence_number']);
                            $output_availability_icon = pg_calendar_occurrence_availability($event, $calendar_event, $user);
                            $availability_icons[] = $output_availability_icon;
                            // If there is a page to link, then prepare to output the event name with a link
                            if ($link) {
                                $output_link = '<a href="' . h(escape_url($link)) . '?id=' . h($event['id']) . h($recurring_query_string) . '">' . $output_availability_icon . '<strong>' . h($event['name']) . '</strong></a><br>';
                                // Else there should not be a link, so prepare to just output the event name
                            } else {
                                $output_link = $output_availability_icon . '<strong>' . h($event['name']) . '</strong><br>';
                            }
                            $output_time = '';
                            // If there is a time range, then output it on the day the event starts:
                            // on a later one it would read as the hour it begins that day.
                            if (($calendar_event['time_range'] != '') && ($event['event_start_date'] === date('Y-m-d', $day_timestamp))) {
                                $output_time = $calendar_event['time_range'] . '<br>';
                            }

                            $output_calendar_data .= '<div class="' . $output_calendar_classes . ' calendar-event" style="margin-bottom: .8em">
                                        ' . $output_link . '
                                        ' . $output_time . '
                                    </div>';
                        }
                        $output_calendar_data .= '</span>';
                    }
                    // end cell
                    $output_calendar_data .= '</td>';
                    // if this day is the week's last day and this is not the last day of the month, then close row
                    if (($day_of_week === ($first_day + 6) % 7) && ($i != $stop_day)) {
                        $output_calendar_data .= '</tr>';
                    }
                }
                // loop through all days from month after that appear greyed-out on calendar
                for ($i = 1; $i <= $padding['after']; $i++) {
                    $output_calendar_data .= '<td class="inactive">&nbsp;</td>';
                }
                $output_calendar_data .= '</tr>';
                // if this is for a back-end view
                if ($user) {
                    $output_monthly_calendar_class = ' class="monthly_calendar"';
                    // else this is for a front-end view
                } else {
                    $output_monthly_calendar_class = ' class="software_monthly_calendar"';
                }
                // The dashboard card is too narrow for full day names, which
                // it cut to "Cu…" for both Friday and Saturday: it gets the
                // short ones, with the full name for screen readers.
                $output_day_headings = '';

                $day_names = array(
                    array(lang('Sunday'), lang('Sun')),
                    array(lang('Monday'), lang('Mon')),
                    array(lang('Tuesday'), lang('Tue')),
                    array(lang('Wednesday'), lang('Wed')),
                    array(lang('Thursday'), lang('Thu')),
                    array(lang('Friday'), lang('Fri')),
                    array(lang('Saturday'), lang('Sat')),
                );

                foreach (pg_calendar_day_order($first_day) as $day_number) {
                    $day_name = $day_names[$day_number];
                    $output_day_headings .= ($output_minimal_calendar == true)
                        ? '<th><abbr class="text-decoration-none" title="' . h($day_name[0]) . '">' . h($day_name[1]) . '</abbr></th>'
                        : '<th>' . h($day_name[0]) . '</th>';
                }

                // In the panel the month scrolls sideways inside this box
                // (.monthly, overflow auto) on a narrow screen. Positioned, it
                // is the containing block of the absolutely positioned
                // visually-hidden labels in its cells ("Removed: " before a
                // removed occurrence): the outer card was, so such a label
                // stood at its place in the wide grid outside the box and the
                // whole page scrolled sideways.
                $output_calendar = '<div class="monthly' . ($user ? ' position-relative' : '') . '">

                        <table' . $output_monthly_calendar_class . '>

                        <tr class="heading">' . $output_day_headings . '

                        </tr>

                        ' . $output_calendar_data . '

                        </table>

                    </div>';
            }
            // The week lists an event under each of its days, and so does the
            // list a phone gets of the site's month; the panel's month needs no
            // such list beside it.
            if ($by_day || $site_by_day) {
                $listed = array();
                foreach (($site_by_day || ($view == 'weekly')) ? pg_calendar_occurrences_by_day($events, $drawn_dates) : array() as $date => $on_day) {
                    foreach ($on_day as $event) {
                        $listed[] = array('event_start_date' => $date, 'several_days' => ($event['event_start_date'] < $event['event_end_date'])) + $event;
                    }
                }
                $events = $listed;
            }
            // Output Weekly View (including Monthly View for responsive designs)
            // if there is at least one event, prepare to list events
            if ($events) {
                $output_fieldset_class = '';
                // if this is for a front-end view
                if (!$user) {
                    $output_fieldset_class = ' class="software_fieldset"';
                }
                $output_legend_class = '';
                // if this is for a front-end view
                if (!$user) {
                    $output_legend_class = ' class="software_legend"';
                }
                $output_calendar_data = '';
                // loop through all events in order to build list
                foreach ($events as $key => $event) {
                    // if event start date is not equal to previous event start date, then open new container for this day
                    if (!isset($events[$key - 1]) || ($event['event_start_date'] != $events[$key - 1]['event_start_date'])) {
                        $output_day_title = get_absolute_time(array(
                            'timestamp' => strtotime($event['event_start_date']),
                            'type' => 'date',
                            'size' => 'long'
                        ));

                        if ($user) {
                            $output_day_add = '';

                            if ($day_add) {
                                $output_day_add = pg_calendar_day_add_link($event['event_start_date'], $calendar_id, get_absolute_time(array('timestamp' => strtotime($event['event_start_date']), 'type' => 'date', 'size' => 'long', 'format' => 'plain_text')), '<span class="bi bi-plus-circle" aria-hidden="true"></span>', 'pg-cal-day-add pg-icon-button');
                            }

                            // The dashboard's small calendar has no window to open.
                            if ($by_day && pg_calendar_day_close_offered($events, $event['event_start_date'], $user, date('Y-m-d'), function ($event) use ($event_detail) {
                                return strtotime($event_detail($event)['end_date_and_time']) < time();
                            })) {
                                $output_day_add = '<span class="d-flex align-items-center gap-2">' . $output_day_add . pg_calendar_day_close_menu_html($event['event_start_date'], get_absolute_time(array('timestamp' => strtotime($event['event_start_date']), 'type' => 'date', 'size' => 'long', 'format' => 'plain_text'))) . '</span>';
                            }

                            $output_calendar_data .= '<section class="card pg-cal-day mb-3"><div class="card-header d-flex align-items-center justify-content-between gap-3"><h3 class="h6 mb-0">' . $output_day_title . '</h3>' . $output_day_add . '</div><div class="card-body">';
                        } else {
                            $output_calendar_data .= '<fieldset style="margin-bottom: 15px"' . $output_fieldset_class . '>

                                    <legend' . $output_legend_class . '>' . $output_day_title . '</legend>

                                    <div style="margin: 10px">';
                        }
                    }
                    // Initialize variables
                    $start_strikethrough_tag = '';
                    $end_strikethrough_tag = '';
                    $exception_link = '';
                    $recurring_query_string = '';
                    $output_states = '';
                    $link_access = true;
                    $output_calendar_classes = '';
                    // If this is for the front-end, then output a class for each calendar that the event is in
                    // (e.g. in order to add a different background color behind each event based on the calendar that the event is in).
                    if (!$user) {
                        // Loop through the calendars for this event in order to prepare classes.
                        foreach (($event['calendars'] ?? array()) as $calendar) {
                            // If a class has already been added, then add a space for separation.
                            if ($output_calendar_classes != '') {
                                $output_calendar_classes .= ' ';
                            }
                            $output_calendar_classes .= 'calendar_' . $calendar;
                        }
                    }
                    // get additional calendar event data
                    $calendar_event = $event_detail($event);
                    // If we are in softwares backend, then prepare items that only appear in the backend
                    if ($user) {
                        // If this event is an exception, then prepare to output strikethrough tag and remove exception link
                        if ($event['hidden_exception'] == '1') {
                            $start_strikethrough_tag = '<span class="calendar_event_exception">';
                            $end_strikethrough_tag = '</span>';
                            // If the calendar event is not published, or the user is greater than a basic user, or the user has publish rights, then prepare to output exception link
                            if (($event['published'] == 0) || ($user['role'] < 3) || ($user['publish_calendar_events'] == true)) {
                                $exception_link = '<a href="update_calendar_event_exception.php?action=delete&amp;calendar_event_id=' . h($event['id']) . '&amp;recurrence_number=' . h($event['recurrence_number']) . get_token_query_string_field() . '">' . lang('Unremove') . '</a><br>';
                            }
                            // Else this event is not an exception, so if it is a recurring event, then prepare to output add exception link
                        } else if ($event['recurring_event'] > 0) {
                            // If the calendar event is not published, or the user is greater than a basic user, or the user has publish rights, then prepare to output exception link
                            if (($event['published'] == 0) || ($user['role'] < 3) || ($user['publish_calendar_events'] == true)) {
                                $exception_link = '<a href="update_calendar_event_exception.php?action=create&amp;calendar_event_id=' . h($event['id']) . '&amp;recurrence_number=' . h($event['recurrence_number']) . get_token_query_string_field() . '">' . lang('Remove') . '</a><br>';
                            }
                        }
                        // if user is a basic user, and does not have rights to publish calendar events then the user should not have access to the link of a published event
                        if (($event['published'] != 0) && ($user['role'] == 3) && ($user['publish_calendar_events'] == false)) {
                            $link_access = false;
                        }
                        // The list has room for the words a day of the month says with a mark.
                        // They stand outside the line that strikes a removed event through.
                        $output_states = $end_strikethrough_tag . pg_calendar_state_pills_html(pg_calendar_occurrence_states($event, pg_calendar_occurrence_open($event, $calendar_event, $user))) . $start_strikethrough_tag;
                    }
                    // The panel's link opens the same occurrence as the
                    // site's: without its number Edit Calendar Event edited
                    // the first one (its Remaining Spots).
                    $recurring_query_string = pg_calendar_occurrence_query($event['recurrence_number']);
                    $output_availability_icon = $user ? '' : pg_calendar_occurrence_availability($event, $calendar_event, $user);
                    $availability_icons[] = $output_availability_icon;
                    // If there is a page to link and the user has access to the link, then prepare to output the event name with a link
                    if ($link && ($link_access == true)) {
                        $output_link = '<a href="' . h(escape_url($link)) . '?id=' . h($event['id']) . h($recurring_query_string) . '">' . $output_availability_icon . '<strong>' . h($event['name']) . '</strong></a>' . $output_states . '<br>';
                        // Else there should not be a link, so prepare to just output the event name
                    } else {
                        $output_link = $output_availability_icon . '<strong>' . h($event['name']) . '</strong>' . $output_states . '<br>';
                    }
                    $output_time = '';
                    // If there is a time range, then output it.
                    // One of several days says from when to when, under each of them.
                    if (!empty($event['several_days'])) {
                        $output_time = h($calendar_event['date_and_time_range']) . '<br>';
                    } else if ($calendar_event['time_range'] != '') {
                        $output_time = $calendar_event['time_range'] . '<br>';
                    }
                    $output_calendar_data .= '<p class="' . $output_calendar_classes . '">

                                ' . $start_strikethrough_tag . '

                                ' . $output_link . '

                                ' . $output_time . '

                                ' . $end_strikethrough_tag . '

                                ' . $exception_link . '

                                ' . h($event['short_description']) . '

                            </p>';
                    // if next event start date is not equal to current event start date, then close container for this day
                    if (!isset($events[$key + 1]) || ($events[$key + 1]['event_start_date'] != $event['event_start_date'])) {
                        $output_calendar_data .= $user ? '</div></section>' : '   </div>

                                </fieldset>';
                    }
                }
                // else there are no events, so prepare notice
            } else {
                $output_calendar_data = '<div>' . lang('There are no calendar events for your selection.') . '</div>';
            }

            $output_weekly_class = '';
            // if this is for a back-end view then set the update button class
            if ($user) {
                $output_weekly_class = ' p-3';
            }

            // if monthly or backend screen (null)
            if (!$by_day && (($view == 'monthly') || ($view == ''))) {
                // hide weekly output if monthly is present (and display using media queries for responsive designs)

                $output_calendar .= '<div class="weekly' . $output_weekly_class . '" style="display: none;">' . $output_calendar_data . '</div>';
            } else if (!$by_day || ($view == 'weekly')) {
                $output_calendar .= '<div class="weekly' . $output_weekly_class . '">' . $output_calendar_data . '</div>';
            }
        }
        if ($output_minimal_calendar == true) {
            $output_update_calendar_view_form = '';
        }

        return '<div class="software_calendar">

                ' . $output_update_calendar_view_form . '

                ' . $output_calendar . '

                ' . ($output_minimal_calendar ? '' : pg_calendar_unpublished_legend($unpublished_shown)) . ($user ? '' : pg_calendar_availability_legend($availability_icons)) . '

            </div>';
        // else no calendars were supplied, so output error
    } else {
        // if this view is for the back-end
        if ($user) {
            return lang('There are no calendars, so no calendar events could be displayed.');
            // else this view is for the front-end
        } else {
            return lang('There are no calendars selected for this view, so no calendar events could be displayed.');
        }
    }
}
/**
 * The query string part that opens one occurrence of a repeating event from
 * a calendar view ('&recurrence_number=N'), '' for the first one. Pure.
 *
 * @param mixed $recurrence_number the occurrence, 0 for the first
 * @return string
 */
function pg_calendar_occurrence_query($recurrence_number)
{
    return ((int) $recurrence_number > 0) ? '&recurrence_number=' . (int) $recurrence_number : '';
}

/**
 * The parameters of a Remove / Unremove link of a repeating event's
 * instance (update_calendar_event_exception.php), or null when one is
 * missing or wrong: action 'create' or 'delete', the event id (from 1) and
 * the instance number (from 0), each as one value of digits.
 *
 * @param array $get  the query string ($_GET)
 * @return array|null  'action', 'calendar_event_id', 'recurrence_number'
 */
function pg_calendar_event_exception_request($get)
{
    foreach (array('action', 'calendar_event_id', 'recurrence_number') as $name) {
        if (!isset($get[$name]) || !is_string($get[$name])) {
            return null;
        }
    }

    if (!in_array($get['action'], array('create', 'delete'), true)) {
        return null;
    }

    if (!ctype_digit($get['calendar_event_id']) || !ctype_digit($get['recurrence_number'])
        || (strlen($get['calendar_event_id']) > 10) || (strlen($get['recurrence_number']) > 10)
        || ((int) $get['calendar_event_id'] < 1)) {
        return null;
    }

    return array(
        'action' => $get['action'],
        'calendar_event_id' => (int) $get['calendar_event_id'],
        'recurrence_number' => (int) $get['recurrence_number'],
    );
}

/**
 * Whether a repeating event has the given instance: instance 0 is the event
 * itself, the last is its stored repeat count.
 *
 * @param int   $recurrence_number  the instance asked for
 * @param mixed $recurrence         the event's recurrence flag
 * @param mixed $total              the event's stored repeat count
 * @return bool
 */
function pg_calendar_event_exception_number_ok($recurrence_number, $recurrence, $total)
{
    if ((string) $recurrence !== '1') {
        return false;
    }

    return ((int) $recurrence_number >= 0) && ((int) $recurrence_number <= (int) $total);
}

/**
 * Whether a save moves the days of a repeating event's instances, so that
 * its removed instances (stored by number, not by date) would point at
 * other days and must be cleared. Only the first day and the repeat
 * pattern count: a new clock time or end keeps every instance on its day.
 * The start is compared as text, never as a timestamp: the database
 * session's fixed offset differs from PHP's zone on the other side of a
 * daylight saving change. Pure.
 *
 * @param array $stored start_time ('Y-m-d H:i:s'), recurrence_type,
 *                      recurrence_month_type, recurrence_days (sun..sat => 0/1)
 * @param array $posted the same keys, start_time as 'Y-m-d H:i'
 * @return bool
 */
function pg_calendar_event_exceptions_moved(array $stored, array $posted)
{
    if (substr((string) ($stored['start_time'] ?? ''), 0, 10) !== substr((string) ($posted['start_time'] ?? ''), 0, 10)) {
        return true;
    }

    $type = (string) ($posted['recurrence_type'] ?? '');

    if ((string) ($stored['recurrence_type'] ?? '') !== $type) {
        return true;
    }

    if (($type === 'month') && ((string) ($stored['recurrence_month_type'] ?? '') !== (string) ($posted['recurrence_month_type'] ?? ''))) {
        return true;
    }

    if ($type === 'day') {
        foreach (array('sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat') as $day) {
            if ((int) ($stored['recurrence_days'][$day] ?? 0) !== (int) ($posted['recurrence_days'][$day] ?? 0)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * The start and end of one instance of a repeating event, as the Unremove
 * link's room check (update_calendar_event_exception.php) compares them
 * with the location's other bookings. The date comes from
 * pg_calendar_occurrence_date() and the times from
 * pg_calendar_occurrence_window(), as the calendar and the event form
 * count them, so an overnight or multi-day instance ends on its real last
 * day. Pure.
 *
 * @param array $event             calendar_events row: start_time, end_time,
 *                                 recurrence_type, recurrence_month_type,
 *                                 recurrence_day_sun..sat
 * @param int   $recurrence_number the instance, 0 for the first
 * @return string[] array(start, end), 'Y-m-d H:i:s'
 */
function pg_calendar_event_exception_unremove_window(array $event, $recurrence_number)
{
    $date = pg_calendar_occurrence_date(
        substr((string) $event['start_time'], 0, 10),
        (string) ($event['recurrence_type'] ?? ''),
        (string) ($event['recurrence_month_type'] ?? ''),
        pg_calendar_event_repeat_days($event),
        (int) $recurrence_number);

    $window = pg_calendar_occurrence_window($date, $event['start_time'], $event['end_time']);

    return array(date('Y-m-d H:i:s', $window[0]), date('Y-m-d H:i:s', $window[1]));
}

/**
 * A calendar event as an .ics file (pure), the answer of a calendar event
 * view page to ?icalendar=true. Text values are escaped and long lines
 * folded (pg_ics_text(), pg_ics_fold()), so a comma, a
 * semicolon or a line break in the name, location or short description
 * stays inside its own property. An all-day event is written as dates,
 * its DTEND the day after its last day as RFC 5545 asks; a timed event is
 * written in UTC, so a visitor in another time zone gets the right hour. One
 * with a repeat rule keeps the site's local times: UTC would move its dates
 * by an hour across a clock change. SEQUENCE grows with every save, so a
 * calendar that holds the entry takes the later file.
 *
 * @param array  $event     id, created_timestamp, last_modified_timestamp,
 *                          all_day, start_date_and_time, end_date_and_time,
 *                          location, name, short_description
 * @param string $host      PRODID's host
 * @param string $page_name PRODID's product name
 * @param string $rrule     RRULE value without the name, '' for none
 * @param string[] $removed_dates YYYY-MM-DD of the occurrences removed from
 *                          the calendar, written as EXDATE so a subscribed
 *                          calendar leaves them out too
 * @param int|null $now     DTSTAMP, null for the time now
 * @return string CRLF line endings
 */
function pg_calendar_event_ics($event, $host, $page_name, $rrule, $removed_dates = array(), $now = null)
{
    $start = strtotime((string) $event['start_date_and_time']);
    $end = strtotime((string) $event['end_date_and_time']);
    // PRODID is one line: line breaks in a page name are dropped.
    $product = preg_replace('/[\x00-\x1F\x7F]/', '', (string) $host . '//NONSGML ' . (string) $page_name);

    $lines = array(
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//' . $product . '//EN',
        'METHOD:PUBLISH',
        'BEGIN:VEVENT',
        'UID:' . $event['id'] . $event['created_timestamp'],
        'DTSTAMP:' . gmdate('Ymd\THis\Z', ($now === null) ? time() : (int) $now),
        'SEQUENCE:' . max(0, (int) ($event['last_modified_timestamp'] ?? 0) - (int) $event['created_timestamp']),
    );

    if ((string) $event['all_day'] === '1') {
        $first_day = date('Y-m-d', $start);
        $last_day = date('Y-m-d', $end);

        if ($last_day < $first_day) {
            $last_day = $first_day;
        }

        $lines[] = 'DTSTART;VALUE=DATE:' . str_replace('-', '', $first_day);
        $lines[] = 'DTEND;VALUE=DATE:' . date('Ymd', strtotime($last_day . ' +1 day'));
    } elseif ($rrule === '') {
        $lines[] = 'DTSTART:' . gmdate('Ymd\THis\Z', $start);
        $lines[] = 'DTEND:' . gmdate('Ymd\THis\Z', $end);
    } else {
        $lines[] = 'DTSTART:' . date('Ymd\THis', $start);
        $lines[] = 'DTEND:' . date('Ymd\THis', $end);
    }

    $lines[] = 'LOCATION:' . pg_ics_text(trim((string) $event['location']));
    $lines[] = 'SUMMARY:' . pg_ics_text(trim((string) $event['name']));
    $lines[] = 'DESCRIPTION:' . pg_ics_text(trim((string) $event['short_description']));

    if ($rrule !== '') {
        $lines[] = 'RRULE:' . $rrule;

        // An EXDATE takes the value type of DTSTART: a date for an all-day
        // event, the floating start time on that date for a timed one.
        $exdates = array();

        foreach (array_unique((array) $removed_dates) as $removed) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $removed)) {
                continue;
            }

            $exdates[] = ((string) $event['all_day'] === '1')
                ? str_replace('-', '', $removed)
                : str_replace('-', '', $removed) . 'T' . date('His', $start);
        }

        if ($exdates) {
            sort($exdates);
            $lines[] = (((string) $event['all_day'] === '1') ? 'EXDATE;VALUE=DATE:' : 'EXDATE:') . implode(',', $exdates);
        }
    }

    $lines[] = 'END:VEVENT';
    $lines[] = 'END:VCALENDAR';

    return implode("\r\n", array_map('pg_ics_fold', $lines)) . "\r\n";
}

/**
 * The start and end of one occurrence of a recurring event. The occurrence
 * starts on its own date at the event's start time and ends at the event's
 * end time as many calendar days later as the event's own end is after its
 * start, so an overnight or multi-day event ends on a later day than the
 * one it starts on. The end is counted in days and clock time, not in
 * seconds: an occurrence across a clock change (or an event stored across
 * one) still ends at its clock time, and an all-day occurrence still ends at
 * 23:59 of its last day instead of 00:59 of the day after.
 *
 * @param string $occurrence_date     the occurrence's date, YYYY-MM-DD
 * @param string $start_date_and_time the event's start, YYYY-MM-DD HH:MM:SS
 * @param string $end_date_and_time   the event's end, YYYY-MM-DD HH:MM:SS; ''
 *                                    or a zero date: it ends as it starts
 * @return int[] array(start timestamp, end timestamp)
 */
function pg_calendar_occurrence_window($occurrence_date, $start_date_and_time, $end_date_and_time)
{
    $start_parts = explode(' ', (string) $start_date_and_time);
    $end_parts = explode(' ', (string) $end_date_and_time);
    $start = strtotime($occurrence_date . ' ' . ($start_parts[1] ?? '00:00:00'));

    // No end: it ends as it starts. A clock time without a date would be read
    // as today's, and the end would move with the day it is asked on.
    if ($end_parts[0] === '') {
        return array((int) $start, (int) $start);
    }

    // Noon to noon, rounded: a day across a clock change is 23 or 25 hours.
    $days = (int) round((strtotime($end_parts[0] . ' 12:00:00') - strtotime($start_parts[0] . ' 12:00:00')) / 86400);
    $end_day = date('Y-m-d', strtotime($occurrence_date . ' 12:00:00 ' . (($days < 0) ? '-' : '+') . abs($days) . ' days'));
    $end = strtotime($end_day . ' ' . ($end_parts[1] ?? '00:00:00'));

    if (($start === false) || ($end === false)) {
        return array((int) $start, (int) $start);
    }

    return array($start, max($start, $end));
}

/**
 * Whether one occurrence of an event is over at $now: its end, as
 * pg_calendar_occurrence_window() counts it, has passed. The upcoming list
 * of a calendar and its feed keep an occurrence until then, as
 * GET /calendars/events?upcoming=1 keeps an event. An event stored with no
 * end ends as it starts. Pure.
 *
 * @param string $occurrence_date     the occurrence's date, YYYY-MM-DD
 * @param string $start_date_and_time the event's start, YYYY-MM-DD HH:MM:SS
 * @param string $end_date_and_time   the event's end, YYYY-MM-DD HH:MM:SS
 * @param int    $now                 timestamp
 * @return bool
 */
function pg_calendar_occurrence_ended($occurrence_date, $start_date_and_time, $end_date_and_time, $now)
{
    $window = pg_calendar_occurrence_window($occurrence_date, $start_date_and_time, $end_date_and_time);

    return $window[1] < $now;
}

/**
 * The date of one occurrence of a repeating event, as the calendar views and
 * the event page count it: daily on the chosen days of the week, weekly,
 * monthly on the same date (the month's last day when it has no such date)
 * or on the same weekday of the same week ("the fifth" read as the last),
 * yearly on the same date (28 February for a 29 February). Pure.
 *
 * @param string $start_date        the event's first date, YYYY-MM-DD
 * @param string $type              day, week, month or year
 * @param string $month_type        day_of_the_month or day_of_the_week
 * @param array  $days              sun..sat => 1 for a day a daily repeat runs on
 * @param int    $recurrence_number 0 for the first occurrence
 * @return string YYYY-MM-DD; the first date for an unknown type, or a daily
 *                repeat on no day of the week
 */
function pg_calendar_occurrence_date($start_date, $type, $month_type, $days, $recurrence_number)
{
    $start_date = (string) $start_date;
    $number = max(0, (int) $recurrence_number);

    if ($number === 0) {
        return $start_date;
    }

    $parts = explode('-', $start_date);
    $year = (int) $parts[0];
    $month = (int) ($parts[1] ?? 1);
    $day = (int) ($parts[2] ?? 1);

    switch ((string) $type) {
        case 'day':
            $date = $start_date;

            for ($i = 1; $i <= $number; $i++) {
                $found = false;

                for ($count = 0; $count < 7; $count++) {
                    $time = strtotime('+1 day', strtotime($date));
                    $date = date('Y-m-d', $time);

                    if ((int) ($days[strtolower(date('D', $time))] ?? 0) === 1) {
                        $found = true;
                        break;
                    }
                }

                if (!$found) {
                    return $start_date;
                }
            }

            return $date;

        case 'week':
            return date('Y-m-d', mktime(0, 0, 0, $month, $day + (7 * $number), $year));

        case 'month':
            $first_of_month = mktime(0, 0, 0, $month + $number, 1, $year);

            if ((string) $month_type === 'day_of_the_week') {
                $weekday = date('l', strtotime($start_date));
                $week = (int) ceil($day / 7);

                if ($week <= 4) {
                    return date('Y-m-d', strtotime('+' . ($week - 1) . ' week ' . $weekday, $first_of_month));
                }

                $last_day = strtotime(date('Y-m-t', $first_of_month));

                return date('Y-m-d', (date('l', $last_day) === $weekday) ? $last_day : strtotime('last ' . $weekday, $last_day));
            }

            if ((string) $month_type !== 'day_of_the_month') {
                return $start_date;
            }

            return date('Y-m-', $first_of_month) . sprintf('%02d', min($day, (int) date('t', $first_of_month)));

        case 'year':
            $first_of_month = mktime(0, 0, 0, $month, 1, $year + $number);

            return date('Y-m-', $first_of_month) . sprintf('%02d', min($day, (int) date('t', $first_of_month)));
    }

    return $start_date;
}

/**
 * The number of a repeating event's first repeat (the first date is not one)
 * that has not ended at $now, 0 for none: its date from pg_calendar_occurrence_date() and its
 * end from pg_calendar_occurrence_window(), as the event page counts them,
 * the removed dates left out. The walk stops at the first such repeat, so a
 * huge stored repeat count costs only the dates already past. Pure.
 *
 * @param array $event      calendar_events row: start_time, end_time,
 *                          recurrence, recurrence_number, recurrence_type,
 *                          recurrence_month_type, recurrence_day_sun..sat
 * @param array $exceptions the event's removed occurrence numbers
 * @param int   $now        timestamp
 * @return int
 */
function pg_calendar_event_next_repeat(array $event, array $exceptions, $now)
{
    if ((string) ($event['recurrence'] ?? '') !== '1') {
        return 0;
    }

    $type = (string) ($event['recurrence_type'] ?? '');
    $month_type = (string) ($event['recurrence_month_type'] ?? '');
    $total = pg_calendar_repeat_count($event['recurrence_number'] ?? 0, $type);
    $start_date = substr((string) $event['start_time'], 0, 10);
    $days = pg_calendar_event_repeat_days($event);

    $removed = array_flip(array_map('intval', $exceptions));
    $date = $start_date;

    for ($number = 1; $number <= $total; $number++) {
        // A daily repeat follows from the date before it; counting each one
        // from the first date again would cost the square of the repeats.
        $next = ($type === 'day')
            ? pg_calendar_occurrence_date($date, $type, $month_type, $days, 1)
            : pg_calendar_occurrence_date($start_date, $type, $month_type, $days, $number);

        // A rule that names no further date (no day of the week chosen).
        if ($next === $date) {
            return 0;
        }

        $date = $next;

        if (isset($removed[$number])) {
            continue;
        }

        if (!pg_calendar_occurrence_ended($date, $event['start_time'], $event['end_time'], $now)) {
            return $number;
        }
    }

    return 0;
}

/**
 * Whether a repeating event has a repeat that has not ended at $now
 * (pg_calendar_event_next_repeat()). Pure.
 *
 * @param array $event
 * @param array $exceptions
 * @param int   $now
 * @return bool
 */
function pg_calendar_event_repeat_left(array $event, array $exceptions, $now)
{
    return pg_calendar_event_next_repeat($event, $exceptions, $now) > 0;
}

/**
 * The RRULE value (without the name) of a repeating event's .ics file, or ''
 * for an event that does not repeat. It gives the same dates as
 * pg_calendar_occurrence_date(): a daily repeat names its days of the week,
 * and a monthly or yearly repeat on a date some months lack (the 29th to the
 * 31st, 29 February) falls back to the month's last day, where a bare
 * FREQ=MONTHLY skips those months. A daily repeat whose first date is on a
 * day of the week it does not name also names that day, as a calendar may
 * drop a DTSTART its rule does not give: the dates this adds are left out by
 * pg_calendar_event_rrule_extra_dates(). Pure.
 *
 * @param array $event recurrence, recurrence_type, recurrence_month_type,
 *                     start_date, total_recurrence_number, recurrence_days
 * @return string
 */
function pg_calendar_event_rrule($event)
{
    if ((string) ($event['recurrence'] ?? '') !== '1') {
        return '';
    }

    $start_date = (string) ($event['start_date'] ?? '');
    $day = (int) substr($start_date, 8, 2);
    $rule = '';
    $extra_dates = array();

    switch ((string) ($event['recurrence_type'] ?? '')) {
        case 'day':
            $rule = 'FREQ=DAILY';
            $by_day = array();
            $extra_dates = pg_calendar_event_rrule_extra_dates($event);
            $start_day = strtolower(date('D', strtotime($start_date)));

            foreach (array('sun' => 'SU', 'mon' => 'MO', 'tue' => 'TU', 'wed' => 'WE', 'thu' => 'TH', 'fri' => 'FR', 'sat' => 'SA') as $name => $code) {
                if (((int) ($event['recurrence_days'][$name] ?? 0) === 1) || ($name === $start_day)) {
                    $by_day[] = $code;
                }
            }

            if (in_array(1, array_map('intval', (array) ($event['recurrence_days'] ?? array())), true) && (count($by_day) < 7)) {
                $rule .= ';BYDAY=' . implode(',', $by_day);
            }
            break;

        case 'week':
            $rule = 'FREQ=WEEKLY';
            break;

        case 'month':
            $rule = 'FREQ=MONTHLY';

            if ((string) ($event['recurrence_month_type'] ?? '') === 'day_of_the_week') {
                $week = (int) ceil($day / 7);
                $rule .= ';BYDAY=' . (($week > 4) ? '-1' : (string) $week) . strtoupper(substr(date('D', strtotime($start_date)), 0, 2));
            } elseif ($day >= 29) {
                // The earlier of the date and the month's last day.
                $rule .= ';BYMONTHDAY=' . $day . ',-1;BYSETPOS=1';
            }
            break;

        case 'year':
            $rule = 'FREQ=YEARLY';

            if (substr($start_date, 5, 5) === '02-29') {
                $rule .= ';BYMONTH=2;BYMONTHDAY=29,-1;BYSETPOS=1';
            }
            break;

        default:
            return '';
    }

    // COUNT is taken before EXDATE leaves the extra dates out.
    return $rule . ';COUNT=' . ((int) ($event['total_recurrence_number'] ?? 0) + 1 + count($extra_dates));
}

/**
 * The dates pg_calendar_event_rrule() gives and the event does not have, to
 * be written as EXDATE: a daily repeat that starts on a Friday and is held on
 * Mondays and Wednesdays names Friday too, and these are the Fridays between
 * its first date and its last. None for any other repeat. Pure.
 *
 * @param array $event as pg_calendar_event_rrule() takes it
 * @return string[] YYYY-MM-DD
 */
function pg_calendar_event_rrule_extra_dates($event)
{
    $days = (array) ($event['recurrence_days'] ?? array());
    $start_date = (string) ($event['start_date'] ?? '');

    if (((string) ($event['recurrence'] ?? '') !== '1') || ((string) ($event['recurrence_type'] ?? '') !== 'day')
        || !in_array(1, array_map('intval', $days), true)
        || ((int) ($days[strtolower(date('D', strtotime($start_date)))] ?? 0) === 1)) {
        return array();
    }

    $last_date = pg_calendar_occurrence_date($start_date, 'day', '', $days, (int) ($event['total_recurrence_number'] ?? 0));
    $dates = array();

    for ($week = 1; ($date = date('Y-m-d', strtotime($start_date . ' 12:00:00 +' . $week . ' weeks'))) <= $last_date; $week++) {
        $dates[] = $date;
    }

    return $dates;
}

/**
 * Whether a one-off event already in a location overlaps a new booking.
 * The stored start and end are read as site time here in PHP, like the new
 * booking's times: MySQL's UNIX_TIMESTAMP() would read them at the session's
 * fixed offset of the request day (init.php), an hour off for an event on
 * the other side of a clock change.
 *
 * @param string $start_date_and_time the event's start, YYYY-MM-DD HH:MM:SS
 * @param string $end_date_and_time   the event's end, YYYY-MM-DD HH:MM:SS
 * @param int    $event_start         the new booking's start timestamp
 * @param int    $event_end           the new booking's end timestamp
 * @return bool
 */
function pg_calendar_single_event_conflicts($start_date_and_time, $end_date_and_time, $event_start, $event_end)
{
    $start = strtotime((string) $start_date_and_time);
    $end = strtotime((string) $end_date_and_time);

    if (($start === false) || ($end === false)) {
        return false;
    }

    if (($start <= $event_start) && ($end > $event_start)) {
        return true;
    }
    if (($start > $event_start) && ($start < $event_end)) {
        return true;
    }

    return ($end > $event_start) && ($end <= $event_end);
}

function check_calendar_event_location_availability($location_id, $event_start, $event_end, $event_id = "0")
{



    // Convert the timestamps to seconds
    $event_start = strtotime($event_start);
    $event_end = strtotime($event_end);
    // If they are editing an existing event, this should be > 0
    if ($event_id != "0") {
        $event_id_where_clause = ' AND (id != "' . escape($event_id) . '")';
    } else {
        $event_id_where_clause = '';
    }
    // get calendar event exceptions
    $query = "SELECT

            calendar_event_id,

            recurrence_number

        FROM calendar_event_exceptions";
    $result = mysqli_query(db::$con, $query);
    $calendar_event_exceptions = array();
    while ($row = mysqli_fetch_assoc($result)) {
        $calendar_event_exceptions[] = $row;
    }
    // get calendar events
    $query = "SELECT

            id,

            calendar_events_calendar_event_locations_xref.calendar_event_location_id as calendar_event_location_id, 

            start_time as normal_start_time, 

            end_time as normal_end_time,

            recurrence,

            recurrence_number,

            recurrence_type,

            recurrence_day_sun,

            recurrence_day_mon,

            recurrence_day_tue,

            recurrence_day_wed,

            recurrence_day_thu,

            recurrence_day_fri,

            recurrence_day_sat,

            recurrence_month_type

        FROM calendar_events

        LEFT JOIN calendar_events_calendar_event_locations_xref ON calendar_events.id = calendar_events_calendar_event_locations_xref.calendar_event_id

        WHERE 

            (calendar_events_calendar_event_locations_xref.calendar_event_location_id = '" . escape($location_id) . "')" . $event_id_where_clause;
    $result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
    // Check to see if there is an event using the same room at the same time
    while ($row = mysqli_fetch_assoc($result)) {
        // If this is not a recurring event, then do a simple check
        if ($row['recurrence'] == 0) {
            if (pg_calendar_single_event_conflicts($row['normal_start_time'], $row['normal_end_time'], $event_start, $event_end)) {
                return $row['id'];
            }
        } else {
            // This is a recurring event, check each day to make sure its not conflicting
            $calendar_exceptions = array();
            foreach ($calendar_event_exceptions as $calendar_event_exception) {
                if ($calendar_event_exception['calendar_event_id'] == $row['id']) {
                    $calendar_exceptions[] = $calendar_event_exception['recurrence_number'];
                }
            }
            // Check each recurrence up to the last day of the new booking.
            foreach (pg_calendar_event_dates($row, substr((string) $row['normal_start_time'], 0, 10), date('Y-m-d', $event_end)) as $i => $event_start_date) {
                // We will use this variable to stop the calculations if the recurrence number is hidden by an exception
                $halt_on_exception = '0';
                if (count($calendar_exceptions) > 0) {
                    if (in_array($i, $calendar_exceptions)) {
                        $halt_on_exception = '1';
                    } else {
                        $halt_on_exception = '0';
                    }
                }
                list($event_start_date_and_time, $event_end_date_and_time) = pg_calendar_occurrence_window($event_start_date, $row['normal_start_time'], $row['normal_end_time']);
                // if the event start date is greater than or equal to stop date, then break out of loop,
                // because it is not possible for further recurrences to be in date range
                if ($event_start_date_and_time >= $event_end) {
                    break;
                }
                if ($halt_on_exception == '0') {
                    if (($event_start_date_and_time <= $event_start) && ($event_end_date_and_time > $event_start)) {
                        return $row['id'];
                    }
                    if (($event_start_date_and_time > $event_start) && ($event_start_date_and_time < $event_end)) {
                        return $row['id'];
                    }
                    if (($event_end_date_and_time > $event_start) && ($event_end_date_and_time <= $event_end)) {
                        return $row['id'];
                    }
                }
            }
        }
    }
    // If there was not an overlapped booking, then the room is available.
    return 'available';
}
// create function that gets data for a calendar event and unique data for a recurring instance
/**
 * The words a calendar event's date is written in (get_calendar_event()):
 * the date and time range the event page, the cart, the order and its
 * e-mails print, and the time range. The long date ("Wednesday, 16
 * December, 2026") comes from get_absolute_time(), so its day and month
 * names follow the site's language like the calendar view's, and its order
 * follows the site's date format. A time follows the site's clock.
 *
 * @param mixed  $all_day             1 for an all-day event
 * @param string $start_date          the event's first start date, YYYY-MM-DD
 * @param string $end_date            the event's first end date, YYYY-MM-DD
 * @param string $start_date_and_time the occurrence's start, YYYY-MM-DD HH:MM:SS
 * @param string $end_date_and_time   the occurrence's end, YYYY-MM-DD HH:MM:SS
 * @param mixed  $show_start_time     the event's Show Start Time
 * @param mixed  $show_end_time       the event's Show End Time
 * @return array array('date_and_time_range' => string, 'time_range' => string)
 */
function pg_calendar_event_date_range($all_day, $start_date, $end_date, $start_date_and_time, $end_date_and_time, $show_start_time, $show_end_time)
{
    $long_date = function ($date_and_time) {
        return get_absolute_time(array(
            'timestamp' => strtotime($date_and_time),
            'format' => 'plain_text',
            'type' => 'date',
            'size' => 'long',
        ));
    };
    $date_and_time_range = '';
    $time_range = '';
    // If the time format is twelve hour system, then use that format.
    if (TIME_FORMAT == 'twelve_hours') {
        $hour_system_format = 'g:i A';
        // Otherwise the time format is twenty hour system, so use that format.
    } else {
        $hour_system_format = 'H:i';
    }
    // If this is not an all day event then deal with both dates & times.
    if ($all_day == 0) {
        // if start date is equal to end date, then date and time range and time range in a certain way
        if ($start_date == $end_date) {
            // If the start and end times should both be shown, then do that.
            if ($show_start_time && $show_end_time) {
                $date_and_time_range = $long_date($start_date_and_time) . ' ' . date($hour_system_format, strtotime($start_date_and_time)) . ' - ' . date($hour_system_format, strtotime($end_date_and_time));
                $time_range = date($hour_system_format, strtotime($start_date_and_time)) . ' - ' . date($hour_system_format, strtotime($end_date_and_time));
                // Otherwise if both the start and end times should not be shown, then do that.
            } else if (!$show_start_time && !$show_end_time) {
                $date_and_time_range = $long_date($start_date_and_time);
                $time_range = '';
                // Otherwise if only the start time should be shown, then do that.
            } else if ($show_start_time && !$show_end_time) {
                $date_and_time_range = $long_date($start_date_and_time) . ' ' . date($hour_system_format, strtotime($start_date_and_time));
                $time_range = date($hour_system_format, strtotime($start_date_and_time));
                // Otherwise if only the end time should be shown, then do that.
            } else if (!$show_start_time && $show_end_time) {
                $date_and_time_range = $long_date($start_date_and_time) . ' (' . lang(array('string' => 'ends at {var:1}', 'vars' => date($hour_system_format, strtotime($end_date_and_time)))) . ')';
                $time_range = lang(array('string' => 'Ends at {var:1}', 'vars' => date($hour_system_format, strtotime($end_date_and_time))));
            }
            // else start date is not equal to end date, so prepare date and time range and time range in a certain way
        } else {
            // If the start and end times should both be shown, then do that.
            if ($show_start_time && $show_end_time) {
                $date_and_time_range = $long_date($start_date_and_time) . ' ' . date($hour_system_format, strtotime($start_date_and_time)) . ' - ' . $long_date($end_date_and_time) . ' ' . date($hour_system_format, strtotime($end_date_and_time));
                $time_range = date($hour_system_format, strtotime($start_date_and_time));
                // Otherwise if both the start and end times should not be shown, then do that.
            } else if (!$show_start_time && !$show_end_time) {
                $date_and_time_range = $long_date($start_date_and_time) . ' - ' . $long_date($end_date_and_time);
                $time_range = '';
                // Otherwise if only the start time should be shown, then do that.
            } else if ($show_start_time && !$show_end_time) {
                $date_and_time_range = $long_date($start_date_and_time) . ' ' . date($hour_system_format, strtotime($start_date_and_time)) . ' - ' . $long_date($end_date_and_time);
                $time_range = date($hour_system_format, strtotime($start_date_and_time));
                // Otherwise if only the end time should be shown, then do that.
            } else if (!$show_start_time && $show_end_time) {
                $date_and_time_range = $long_date($start_date_and_time) . ' - ' . $long_date($end_date_and_time) . ' ' . date($hour_system_format, strtotime($end_date_and_time));
                $time_range = '';
            }
        }
        // Otherwise this is an all day event, so just deal with dates.
    } else {
        // if start date is equal to end date, then prepare date and time range with only one date
        if ($start_date == $end_date) {
            $date_and_time_range = $long_date($start_date_and_time);
            $time_range = '';
            // else start date is not equal to end date, so prepare date and time range with two dates
        } else {
            $date_and_time_range = $long_date($start_date_and_time) . ' - ' . $long_date($end_date_and_time);
            $time_range = '';
        }
    }

    return array('date_and_time_range' => $date_and_time_range, 'time_range' => $time_range);
}

/**
 * An event's place in one line, as its pages print it: the names of its
 * locations, then the place typed on the event. Pure.
 *
 * @param array  $rooms  calendar_event_locations names, in order
 * @param string $custom calendar_events.location
 * @return string
 */
function pg_calendar_event_place(array $rooms, $custom)
{
    $rooms[] = $custom;

    return implode(', ', array_filter(array_map('strval', $rooms), 'strlen'));
}

function get_calendar_event($event_id, $recurrence_number)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');

    // get calendar event data
    $query = "SELECT

            calendar_events.id,

            calendar_events.name,

            calendar_events.published,

            calendar_events.unpublish_days,

            calendar_events.short_description,

            calendar_events.full_description,

            calendar_events.notes,

            calendar_events.all_day,

            calendar_events.start_time,

            calendar_events.end_time,

            calendar_events.show_start_time,

            calendar_events.show_end_time,

            calendar_events.recurrence,

            calendar_events.recurrence_number as total_recurrence_number,

            calendar_events.recurrence_type,

            calendar_events.recurrence_day_sun,

            calendar_events.recurrence_day_mon,

            calendar_events.recurrence_day_tue,

            calendar_events.recurrence_day_wed,

            calendar_events.recurrence_day_thu,

            calendar_events.recurrence_day_fri,

            calendar_events.recurrence_day_sat,

            calendar_events.recurrence_month_type,

            calendar_events.location,

            calendar_events.reservations,

            calendar_events.separate_reservations,

            calendar_events.limit_reservations,

            calendar_events.number_of_initial_spots,

            calendar_events.no_remaining_spots_message,

            calendar_events.reserve_button_label,

            calendar_events.next_page_id,

            " . (pg_schema_has('calendar_events', 'reservations_close_minutes') ? 'calendar_events.reservations_close_minutes' : '0') . " AS reservations_close_minutes,

            products.id as product_id,

            products.enabled AS product_enabled,

            products.inventory,

            " . pg_stock_web_sql('products') . " AS inventory_quantity,

            products.backorder,

            products.out_of_stock_message,

            calendar_events.created_timestamp,
            calendar_events.last_modified_timestamp

        FROM calendar_events

        LEFT JOIN products ON calendar_events.product_id = products.id

        WHERE calendar_events.id = ?";
    $result = db_q($query, array((string) $event_id)) or output_error(lang('Query failed.'));
    // if calendar event could not be found, then return false
    if (mysqli_num_rows($result) == 0) {
        return false;
    }
    $row = mysqli_fetch_assoc($result);
    $offered = $row;
    $close_minutes = (int) $row['reservations_close_minutes'];
    $id = $row['id'];
    $name = $row['name'];
    $published = $row['published'];
    $unpublish_days = $row['unpublish_days'];
    $short_description = $row['short_description'];
    $full_description = $row['full_description'];
    $notes_content = $row['notes'];
    $all_day = $row['all_day'];
    $start_date_and_time = $row['start_time'];
    $end_date_and_time = $row['end_time'];
    $show_start_time = $row['show_start_time'];
    $show_end_time = $row['show_end_time'];
    $recurrence = $row['recurrence'];
    $total_recurrence_number = $row['total_recurrence_number'];
    $recurrence_type = $row['recurrence_type'];
    // An unknown repeat type is no repeat: its instance date stayed unset.
    if (!in_array((string) $recurrence_type, array('day', 'week', 'month', 'year'), true)) {
        $recurrence = 0;
    }
    $recurrence_day_sun = $row['recurrence_day_sun'];
    $recurrence_day_mon = $row['recurrence_day_mon'];
    $recurrence_day_tue = $row['recurrence_day_tue'];
    $recurrence_day_wed = $row['recurrence_day_wed'];
    $recurrence_day_thu = $row['recurrence_day_thu'];
    $recurrence_day_fri = $row['recurrence_day_fri'];
    $recurrence_day_sat = $row['recurrence_day_sat'];
    $recurrence_month_type = $row['recurrence_month_type'];
    $recurrence_days = array(
        'sun' => $recurrence_day_sun,
        'mon' => $recurrence_day_mon,
        'tue' => $recurrence_day_tue,
        'wed' => $recurrence_day_wed,
        'thu' => $recurrence_day_thu,
        'fri' => $recurrence_day_fri,
        'sat' => $recurrence_day_sat,
    );
    $location = $row['location'];
    $reservations = $row['reservations'];
    $separate_reservations = $row['separate_reservations'];
    $limit_reservations = $row['limit_reservations'];
    $number_of_initial_spots = $row['number_of_initial_spots'];
    $no_remaining_spots_message = $row['no_remaining_spots_message'];
    $reserve_button_label = $row['reserve_button_label'];
    $next_page_id = $row['next_page_id'];
    $created_timestamp = $row['created_timestamp'];
    $last_modified_timestamp = $row['last_modified_timestamp'];
    $number_of_remaining_spots = 0;
    // if reservations is enabled and limit reservations is enabled, then prepare to get number of remaining spots
    if (($reservations == 1) && ($limit_reservations == 1)) {
        // if this is a recurring event and reservations are separated for each recurring instance
        // then prepare to look for remaining spots for this recurrence number
        if (($recurrence == 1) && ($separate_reservations == 1)) {
            $sql_recurrence_number = $recurrence_number;
            // else this is not a recurring event or reservations are not separated so look for remaining spots for the 0 recurrence number
        } else {
            $sql_recurrence_number = 0;
        }
        // get number of remaining spots for this calendar event and recurrence number
        $query = "SELECT number_of_remaining_spots

            FROM remaining_reservation_spots

            WHERE

                (calendar_event_id = ?)

                AND (recurrence_number = ?)";
        $result = db_q($query, array((string) $event_id, (string) $sql_recurrence_number)) or output_error(lang('Query failed.'));
        // if a remaining spots record was found then use it to populate the remaining spots
        if (mysqli_num_rows($result) > 0) {
            $row = mysqli_fetch_assoc($result);
            $number_of_remaining_spots = $row['number_of_remaining_spots'];
            // else a remaining spots record was not found, so use initial spots
        } else {
            $number_of_remaining_spots = $number_of_initial_spots;
        }
    }
    // The product fields are those of the ticket kind that can still be bought
    // on the date the places are counted on.
    $counted = (($recurrence == 1) && ($separate_reservations == 1)) ? (int) $recurrence_number : 0;
    $offered = pg_event_ticket_offer_row($offered, (($reservations == 1) && ($limit_reservations == 1)) ? (int) $number_of_remaining_spots : null, $counted);
    $kind = $offered['kind'];
    $kind_left = $kind ? pg_event_kind_left($kind, $event_id, $counted) : null;
    // Get the locations that this event will use in alphabetical order.
    $query = "SELECT

            calendar_event_locations.name

        FROM calendar_events_calendar_event_locations_xref

        LEFT JOIN calendar_event_locations ON calendar_events_calendar_event_locations_xref.calendar_event_location_id = calendar_event_locations.id

        WHERE calendar_event_id = ?

        ORDER BY calendar_event_locations.name";
    $result = db_q($query, array((string) $event_id)) or output_error(lang('Query failed.'));
    $rooms = array();
    while ($row = mysqli_fetch_assoc($result)) {
        $rooms[] = $row['name'];
    }
    $location = pg_calendar_event_place($rooms, $location);
    // split start date and time in order to get date and time
    $start_date_and_time_parts = explode(' ', $start_date_and_time);
    $start_date = $start_date_and_time_parts[0];
    $start_time = $start_date_and_time_parts[1];
    // split end date and time in order to get date and time
    $end_date_and_time_parts = explode(' ', $end_date_and_time);
    $end_date = $end_date_and_time_parts[0];
    $end_time = $end_date_and_time_parts[1];
    // if this is a recurring event and this is a recurring instance,
    // then adjust start date & time and end date & time for this recurring instance
    if (($recurrence == 1) && ($recurrence_number)) {
        $event_start_date = pg_calendar_occurrence_date($start_date, $recurrence_type, $recurrence_month_type, $recurrence_days, (int) $recurrence_number);
        // The end at its clock time, the event's number of days later.
        list(, $occurrence_end) = pg_calendar_occurrence_window($event_start_date, $start_date_and_time, $end_date_and_time);
        $start_date_and_time = $event_start_date . ' ' . $start_time;
        $end_date_and_time = date('Y-m-d H:i:s', $occurrence_end);
    }
    // The dates in the site's language (day and month names through lang()).
    $ranges = pg_calendar_event_date_range($all_day, $start_date, $end_date, $start_date_and_time, $end_date_and_time, $show_start_time, $show_end_time);
    $date_and_time_range = $ranges['date_and_time_range'];
    $time_range = $ranges['time_range'];
    // return array
    return array(
        'id' => $id,
        'name' => $name,
        'published' => $published,
        'unpublish_days' => $unpublish_days,
        'short_description' => $short_description,
        'full_description' => $full_description,
        'notes_content' => $notes_content,
        'all_day' => $all_day,
        'show_start_time' => $show_start_time,
        'show_end_time' => $show_end_time,
        'start_date' => $start_date,
        'end_date' => $end_date,
        'start_date_and_time' => $start_date_and_time,
        'end_date_and_time' => $end_date_and_time,
        'date_and_time_range' => $date_and_time_range,
        'time_range' => $time_range,
        'recurrence' => $recurrence,
        'total_recurrence_number' => $total_recurrence_number,
        'recurrence_type' => $recurrence_type,
        'recurrence_month_type' => $recurrence_month_type,
        'recurrence_days' => $recurrence_days,
        'location' => $location,
        'reservations' => $reservations,
        'separate_reservations' => $separate_reservations,
        'limit_reservations' => $limit_reservations,
        'number_of_initial_spots' => $number_of_initial_spots,
        'number_of_remaining_spots' => $number_of_remaining_spots,
        'piece_places' => $kind ? $kind['places'] : 1,
        'kind_left' => $kind_left,
        'reservations_close_minutes' => $close_minutes,
        'sale_closed' => pg_event_sale_closed($start_date_and_time, $close_minutes, time()),
        'no_remaining_spots_message' => $no_remaining_spots_message,
        'reserve_button_label' => $reserve_button_label,
        'next_page_id' => $next_page_id,
        'product_id' => $offered['product_id'],
        'product_enabled' => $offered['product_enabled'],
        'inventory' => $offered['inventory'],
        'inventory_quantity' => $offered['inventory_quantity'],
        'backorder' => $offered['backorder'],
        'out_of_stock_message' => $offered['out_of_stock_message'],
        'created_timestamp' => $created_timestamp,
        'last_modified_timestamp' => $last_modified_timestamp
    );
}

// Create function that can be used to build the options for a pick list of calendar events.
// Properties:
// reservations: true/false. Used to get events that have reservations enabled or disabled.
// Don't pass property in order to get all calendar events.
function get_calendar_event_options($properties)
{
    $reservations = $properties['reservations'];
    $calendar_event_options = array();
    // Add first blank option.
    $calendar_event_options[] = array(
        'label' => '-' . lang(array('string' => 'Select {var:1}', 'vars' => array(lang('calendar event')))) . '-',
        'value' => ''
    );
    $sql_reservations = "";
    // If a reservations property was passed, then filter calendar events.
    if (isset($properties['reservations']) == true) {
        if ($reservations == true) {
            $sql_reservations = "WHERE reservations = '1'";
        } else {
            $sql_reservations = "WHERE reservations = '0'";
        }
    }
    // Get calendar events in order to prepare options.
    $calendar_events = db_items("SELECT id, name, short_description, start_time, all_day
        FROM calendar_events
        $sql_reservations
        ORDER BY name ASC, start_time ASC, id ASC");
    $offered = array();

    foreach ($calendar_events as $calendar_event) {
        // If this user has access to this calendar event, then include it.
        if (validate_calendar_event_access($calendar_event['id']) == true) {
            // If there is a short description and it is not the same as the name, then add it to the label.
            if (($calendar_event['short_description'] != '') && ($calendar_event['short_description'] != $calendar_event['name'])) {
                $calendar_event['name'] .= ' - ' . $calendar_event['short_description'];
            }

            $offered[(int) $calendar_event['id']] = $calendar_event;
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_names.php');

    foreach (pg_calendar_event_names_apart($offered) as $id => $label) {
        $calendar_event_options[] = array(
            'label' => h($label),
            'value' => (string) $id
        );
    }

    return $calendar_event_options;
}

/**
 * The site's reservation dot alone: filled for open, hollow for closed, so
 * the two are told apart without their colours. A theme may move the spans of
 * a calendar's list: the dot stays where the span around it is put.
 *
 * @param bool $available reservations can be made
 * @return string HTML
 */
function pg_calendar_site_dot($available)
{
    return '<span style="position: static; color: ' . ($available ? 'green' : '#6c757d') . '; font-weight: bold; font-size: 130%; margin-right: .25em" aria-hidden="true">' . ($available ? '&#9679;' : '&#9675;') . '</span>';
}

/**
 * The line under the site's calendar that says what its dots mean, only for
 * the kinds the view draws.
 *
 * @param string[] $icons pg_calendar_availability_icon()'s answers for the
 *                        site, '' for an event without reservations
 * @return string HTML
 */
function pg_calendar_availability_legend($icons)
{
    $html = '';

    foreach (array(array(true, lang('Reservations open')), array(false, lang('Reservations closed'))) as $kind) {
        if (in_array(pg_calendar_availability_icon($kind[0], false), $icons, true)) {
            $html .= '<span style="display: inline-block; margin-right: 1.5em">' . pg_calendar_site_dot($kind[0]) . h($kind[1]) . '</span>';
        }
    }

    return ($html === '') ? '' : '<p class="software_calendar_legend" style="margin: .5em 0">' . $html . '</p>';
}

/**
 * The reservation dot before an event's name, with its words for a screen
 * reader. The site's carries its styles, as a theme need not know a class for
 * hidden text; the panel's month gets classes styled on its tokens, and the
 * event's tooltip says it (pg_calendar_occurrence_states()).
 *
 * @param bool        $available  reservations can be made
 * @param array|false $user       the panel user, false on the site
 * @return string
 */
function pg_calendar_availability_icon($available, $user)
{
    $label = $available ? lang('Reservations open') : lang('Reservations closed');

    // Positioned, so the hidden words do not widen the page from inside a
    // calendar that scrolls sideways.
    if (!$user) {
        return '<span style="position: relative">' . pg_calendar_site_dot($available)
            . '<span style="position: absolute; width: 1px; height: 1px; margin: -1px; padding: 0; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0">' . h($label) . ': </span></span>';
    }

    return '<span class="pg-cal-avail ' . ($available ? 'is-open' : 'is-closed') . '"><span aria-hidden="true">&#9679;</span><span class="visually-hidden">' . h($label) . '</span></span>';
}

/**
 * Whether a posted text is longer than its column holds. MySQL in non-strict
 * mode cuts a longer value without an error, so the save screens refuse it
 * instead of storing a shortened name. A non-text value counts as too long.
 *
 * @param mixed $value
 * @param int   $max  characters the column holds
 * @return bool
 */
function pg_calendar_text_too_long($value, $max)
{
    if ($value === null) {
        return false;
    }

    if (!is_scalar($value)) {
        return true;
    }

    return mb_strlen((string) $value, 'UTF-8') > (int) $max;
}

/**
 * Marks an error on every listed field of a calendar form whose text is
 * longer than its column; a field that already has an error is skipped.
 *
 * @param liveform $liveform
 * @param array    $limits  field name => array(label, max characters)
 */
function pg_calendar_form_check_lengths($liveform, $limits)
{
    foreach ($limits as $field => $limit) {
        if (
            ($liveform->check_field_error($field) == false)
            && pg_calendar_text_too_long($liveform->get_field_value($field), $limit[1])
        ) {
            $liveform->mark_error($field, lang(array('string' => '{var:1} can be at most {var:2} characters long.', 'vars' => array($limit[0], (string) $limit[1]))));
        }
    }
}
