<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Takes one date of a repeating event off the calendar, for "Remove" on the
 * Calendars screen (update_calendar_event_exception.php) and for "Close this
 * day" (calendar_day_close.php): who held a place is kept for the day the
 * date is put back, and the waiting reminders move with the series. Asking,
 * the rights and telling the people are the caller's.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_notice.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_back.php');

/**
 * Whether a date has been taken off the calendar.
 *
 * @param int $event_id
 * @param int $number
 * @return bool
 */
function pg_calendar_event_date_removed($event_id, $number)
{
    return (int) db_value("SELECT COUNT(*) FROM calendar_event_exceptions WHERE (calendar_event_id = '" . (int) $event_id . "') AND (recurrence_number = '" . (int) $number . "')") > 0;
}

/**
 * Marks an event as saved when one of its dates is taken off or put back.
 * Its .ics file counts SEQUENCE from this time and the API's updated_since
 * reads it: without it a calendar keeps the older copy of the event. At
 * least a second later than the save before, so the number always grows.
 *
 * @param int $event_id
 * @return bool
 */
function pg_calendar_event_dates_changed($event_id)
{
    return (bool) db_q("UPDATE calendar_events
        SET last_modified_timestamp = GREATEST(UNIX_TIMESTAMP(), last_modified_timestamp + 1), last_modified_user_id = ?
        WHERE id = ?", array((string) (int) USER_ID, (string) (int) $event_id));
}

/**
 * Takes a date off. The table has no unique key on the pair, so requests
 * that would both find it missing take turns under one lock.
 *
 * @param int  $event_id
 * @param int  $number
 * @param bool $notify  whether those who hold a place are to be told
 * @return array state: 'removed', 'already' (it was off), 'gone' (the event
 *               has no such date) or 'busy' (the lock was not free); places
 *               (reserved until now) and before, for
 *               pg_calendar_event_notice_send()
 */
function pg_calendar_event_date_remove($event_id, $number, $notify = false)
{
    $answer = array('state' => 'busy', 'places' => 0, 'before' => null);

    // GET_LOCK names belong to the whole database server, hence the database.
    $lock = "CONCAT('pg_event_date_', MD5(DATABASE()))";

    if ((int) db_value("SELECT GET_LOCK(" . $lock . ", 10)") !== 1) {
        return $answer;
    }

    try {
        $event = db_item("SELECT recurrence, recurrence_number FROM calendar_events WHERE id = '" . (int) $event_id . "'");

        if (!is_array($event) || !$event || !pg_calendar_event_exception_number_ok($number, $event['recurrence'], $event['recurrence_number'])) {
            return array('state' => 'gone') + $answer;
        }

        // A second click or a reload removes nothing more.
        if (pg_calendar_event_date_removed($event_id, $number)) {
            return array('state' => 'already') + $answer;
        }

        $answer['places'] = pg_calendar_event_places_reserved($event_id, $number);
        $answer['before'] = pg_calendar_event_notice_before($event_id, $notify);
        // Kept whether they are told or not, for the day the date is put back.
        pg_calendar_event_back_keep($event_id, $number, $answer['places']);

        // A whole series starts with its first date left, so its waiting
        // reminders move on when the first one is removed.
        $waiting_messages = pg_calendar_event_messages_waiting($event_id);

        db_q("INSERT INTO calendar_event_exceptions (calendar_event_id, recurrence_number) VALUES (?, ?)",
            array((string) (int) $event_id, (string) (int) $number)) or output_error('Query failed.');
        pg_calendar_event_dates_changed($event_id);

        // The calendar's link removes a date with GET, which marks nothing.
        pg_page_cache_mark_dirty();

        pg_calendar_event_messages_follow($event_id, $waiting_messages);

        return array('state' => 'removed') + $answer;
    } finally {
        db_value("SELECT RELEASE_LOCK(" . $lock . ")");
    }
}
