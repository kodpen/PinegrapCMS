<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Calendar writes: one write path the calendar screens (add_calendar.php,
 * edit_calendar.php, add_calendar_event_location.php,
 * edit_calendar_event_location.php) and the external API (/calendars,
 * /calendars/locations) share, so a calendar or an event location written
 * from either place is written the same way.
 *
 * Nothing here checks who is asking: the screens gate on
 * validate_calendars_access() and validate_calendar_access() (the location
 * screens on a role below the user role), the API on calendars:write, the
 * owner's assigned calendars and, for locations, the same role. Every function returns
 * 0/false when a query failed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * Whether another calendar already has this name. Names are unique: the
 * calendar pick lists on pages and in the event screen show only the name.
 *
 * @param string $name
 * @param int    $except_id the calendar being edited, 0 on create
 * @return bool|null null when the query failed
 */
function pg_calendar_name_taken($name, $except_id = 0)
{
    $except_id = (int) $except_id;

    if ($except_id > 0) {
        $result = db_q("SELECT id FROM calendars WHERE (name = ?) AND (id != ?)", array((string) $name, $except_id));
    } else {
        $result = db_q("SELECT id FROM calendars WHERE (name = ?)", array((string) $name));
    }

    if (!$result) {
        return null;
    }

    return mysqli_num_rows($result) > 0;
}

/**
 * Creates (id 0) or renames a calendar.
 *
 * @param int    $calendar_id 0 to create
 * @param string $name checked by the caller (required, not taken)
 * @param int    $user_id the user the change is recorded for
 * @return int the calendar's id, 0 when a query failed
 */
function pg_calendar_save($calendar_id, $name, $user_id)
{
    $calendar_id = (int) $calendar_id;
    $user_id = (int) $user_id;

    if ($calendar_id > 0) {
        $result = db_q("UPDATE calendars SET
                name = ?,
                last_modified_user_id = ?,
                last_modified_timestamp = UNIX_TIMESTAMP()
            WHERE id = ?", array((string) $name, $user_id, $calendar_id));

        return $result ? $calendar_id : 0;
    }

    $result = db_q("INSERT INTO calendars (name, created_user_id, created_timestamp, last_modified_user_id, last_modified_timestamp)
        VALUES (?, ?, UNIX_TIMESTAMP(), ?, UNIX_TIMESTAMP())", array((string) $name, $user_id, $user_id));

    return $result ? (int) mysqli_insert_id(db::$con) : 0;
}

/**
 * How many events are on a calendar. A calendar is deleted only when it
 * holds none: the events are deleted or moved to another calendar first.
 *
 * @param int $calendar_id
 * @return int|null null when the query failed
 */
function pg_calendar_event_count($calendar_id)
{
    $result = db_q("SELECT COUNT(calendar_event_id) FROM calendar_events_calendars_xref WHERE calendar_id = ?", array((int) $calendar_id));

    if (!$result) {
        return null;
    }

    $row = mysqli_fetch_row($result);

    return (int) $row[0];
}

/**
 * Deletes a calendar with its user assignments and its place in the calendar
 * views and calendar event views. The caller checks that it holds no event
 * (pg_calendar_event_count()).
 *
 * @param int $calendar_id
 * @return bool
 */
function pg_calendar_delete($calendar_id)
{
    $calendar_id = (int) $calendar_id;

    foreach (array(
        'calendars' => 'id',
        'users_calendars_xref' => 'calendar_id',
        'calendar_views_calendars_xref' => 'calendar_id',
        'calendar_event_views_calendars_xref' => 'calendar_id',
        'calendar_events_calendars_xref' => 'calendar_id',
    ) as $table => $column) {
        if (!db_q("DELETE FROM " . $table . " WHERE " . $column . " = ?", array($calendar_id))) {
            return false;
        }
    }

    return true;
}

/**
 * Whether another event location already has this name. Names are unique:
 * the event screen offers the locations (rooms) by name.
 *
 * @param string $name
 * @param int    $except_id the location being edited, 0 on create
 * @return bool|null null when the query failed
 */
function pg_calendar_location_name_taken($name, $except_id = 0)
{
    $except_id = (int) $except_id;

    if ($except_id > 0) {
        $result = db_q("SELECT id FROM calendar_event_locations WHERE (name = ?) AND (id != ?)", array((string) $name, $except_id));
    } else {
        $result = db_q("SELECT id FROM calendar_event_locations WHERE (name = ?)", array((string) $name));
    }

    if (!$result) {
        return null;
    }

    return mysqli_num_rows($result) > 0;
}

/**
 * Creates (id 0) or renames an event location.
 *
 * @param int    $location_id 0 to create
 * @param string $name checked by the caller (required, not taken)
 * @param int    $user_id the user the change is recorded for
 * @return int the location's id, 0 when a query failed
 */
function pg_calendar_location_save($location_id, $name, $user_id)
{
    $location_id = (int) $location_id;
    $user_id = (int) $user_id;

    if ($location_id > 0) {
        $result = db_q("UPDATE calendar_event_locations SET
                name = ?,
                last_modified_user_id = ?,
                last_modified_timestamp = UNIX_TIMESTAMP()
            WHERE id = ?", array((string) $name, $user_id, $location_id));

        return $result ? $location_id : 0;
    }

    $result = db_q("INSERT INTO calendar_event_locations (name, created_user_id, created_timestamp, last_modified_user_id, last_modified_timestamp)
        VALUES (?, ?, UNIX_TIMESTAMP(), ?, UNIX_TIMESTAMP())", array((string) $name, $user_id, $user_id));

    return $result ? (int) mysqli_insert_id(db::$con) : 0;
}

/**
 * Deletes an event location with the rows that book it for events: the
 * events stay, without that room.
 *
 * @param int $location_id
 * @return bool
 */
function pg_calendar_location_delete($location_id)
{
    $location_id = (int) $location_id;

    foreach (array(
        'calendar_event_locations' => 'id',
        'calendar_events_calendar_event_locations_xref' => 'calendar_event_location_id',
    ) as $table => $column) {
        if (!db_q("DELETE FROM " . $table . " WHERE " . $column . " = ?", array($location_id))) {
            return false;
        }
    }

    return true;
}

/**
 * Whether a visitor may reserve the posted occurrence of an event. The number
 * is empty (the first occurrence) or digits. A recurring event takes only an
 * occurrence it has (0 to its repeat count) that was not removed from the
 * calendar. With separate spots any other number has no remaining spots row,
 * so it would offer the initial spots for a date that does not take place;
 * with shared spots the line books number 0, but the posted number still
 * dates the occurrence the "event has ended" check reads, so a number past
 * the last occurrence reopened a series that was over. A single event books
 * the event itself.
 *
 * @param mixed $recurrence_number the posted occurrence
 * @param mixed $recurrence        the event's recurrence flag
 * @param mixed $total             the event's stored repeat count
 * @param mixed $separate          the event's separate_reservations flag
 * @param array $exceptions        the event's removed occurrence numbers
 * @return bool
 */
function pg_calendar_reserve_occurrence_ok($recurrence_number, $recurrence, $total, $separate, array $exceptions)
{
    if (!is_string($recurrence_number) && !is_int($recurrence_number)) {
        return false;
    }

    $recurrence_number = (string) $recurrence_number;

    if ($recurrence_number === '') {
        $recurrence_number = '0';
    }

    if (!ctype_digit($recurrence_number) || (strlen($recurrence_number) > 10)) {
        return false;
    }

    if ((string) $recurrence !== '1') {
        return true;
    }

    if ((int) $recurrence_number > max(0, (int) $total)) {
        return false;
    }

    foreach ($exceptions as $exception) {
        if ((int) $exception === (int) $recurrence_number) {
            return false;
        }
    }

    return true;
}

/**
 * Whether the date a cart line reserves has gone since it was added: a
 * repeating event with separate places whose date was removed from the
 * calendar or lies past a shortened series. Shared places book the series
 * (line date 0), and a single event its one date, so neither has a date to
 * lose here; their end is the cart's "event has ended" check. Pure.
 *
 * @param array $event             get_calendar_event()'s row
 * @param mixed $recurrence_number the line's occurrence
 * @param array $exceptions        the event's removed occurrence numbers
 * @return bool
 */
function pg_calendar_reserved_date_gone(array $event, $recurrence_number, array $exceptions)
{
    if (((string) ($event['recurrence'] ?? '') !== '1') || ((string) ($event['separate_reservations'] ?? '') !== '1')) {
        return false;
    }

    return !pg_calendar_reserve_occurrence_ok((string) (int) $recurrence_number, 1, $event['total_recurrence_number'] ?? 0, 1, $exceptions);
}

/**
 * Whether an event's "Manage Reservations Separately" may be stored with the
 * sent value. Separate places are counted on a row per date and shared places
 * on one row, so a change while places are sold would leave them on rows
 * nobody reads; the value already stored is always fine. Pure.
 *
 * @param mixed $stored the event's separate_reservations flag
 * @param mixed $sent   the value to store ('' for an unticked box)
 * @param bool  $sold   whether an order holds a place of the event
 *                      (pg_calendar_event_places_sold())
 * @return bool
 */
function pg_calendar_event_separate_change_ok($stored, $sent, $sold)
{
    return !$sold || (((int) $stored === 1) === ((int) $sent === 1));
}

/**
 * What staff read when a cancelled date is put back that others had
 * reserved. Plain text.
 *
 * @param int  $people how many people can be told, pg_calendar_event_back_found()
 * @param bool $told   whether they are told
 * @param bool $texts  whether those without an address are told by text
 * @return string '' when there is nobody
 */
function pg_calendar_event_returned_text($people, $told = false, $texts = false)
{
    if ((int) $people <= 0) {
        return '';
    }

    if ($told) {
        return lang(array(
            'string' => $texts
                ? 'People who had reserved this date: {var:1}. They will be told by e-mail, or by text message where their order has no e-mail address, that it takes place again and what their reservation is now.'
                : 'People who had reserved this date: {var:1}. They will be told by e-mail that it takes place again and what their reservation is now.',
            'vars'   => array((int) $people)));
    }

    return lang(array(
        'string' => 'People who had reserved this date: {var:1}. They are not told by themselves that it takes place again: write to them.',
        'vars'   => array((int) $people)));
}

/**
 * Where a saved event leads when Edit Event was opened from the site: back to
 * that page, but to the Calendars screen ('') when there is something to say
 * about those who reserved it, as only that screen shows it. Pure.
 *
 * @param string $send_to the page Edit Event was opened from, '' for none
 * @param array  $words   pg_calendar_event_notice_words()
 * @return string
 */
function pg_calendar_event_saved_return($send_to, array $words)
{
    return (empty($words['notices']) && empty($words['warnings'])) ? (string) $send_to : '';
}

/**
 * What a user who may not publish events reads after creating or duplicating
 * one: it is stored unpublished, and their form has no publish switch. Plain
 * text.
 *
 * @param array $user role, publish_calendar_events
 * @return string '' for a user who may publish it
 */
function pg_calendar_event_draft_text(array $user)
{
    if (pg_calendar_event_panel_rights(array('published' => 1), $user)['opens']) {
        return '';
    }

    return lang('It is not on the site yet: someone who may publish calendar events has to publish it.');
}
