<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An event that waits for being published: when somebody who may not publish
 * calendar events adds or changes one, those who may publish it get one line
 * in the bell for the event, however many dates it has. The line is shared
 * and is drawn only while the event is unpublished, so publishing it from
 * any screen takes it away.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');

/**
 * What a save does to an event's line. Pure.
 *
 * @param array|false|null $event published and over (its last date has ended)
 * @param array            $user  who saved: role, publish_calendar_events
 * @return string 'note' (somebody has to publish it), 'forget' (it is
 *                published or gone) or 'keep' (a draft of somebody who may
 *                publish, or an event of the past)
 */
function pg_calendar_event_waits_step($event, array $user)
{
    if (!is_array($event) || ((int) $event['published'] === 1)) {
        return 'forget';
    }

    if (!empty($event['over']) || pg_calendar_event_panel_rights(array('published' => 1), $user)['opens']) {
        return 'keep';
    }

    return 'note';
}

/**
 * Whether a person is shown an event's line: it is unpublished, and they may
 * publish events and open this one. Pure.
 *
 * @param array|false|null $event  published
 * @param array            $person role, publishes, manages, and calendar: whether
 *                                 one of the event's calendars is theirs
 * @return bool
 */
function pg_calendar_event_waits_shown($event, array $person)
{
    if (!is_array($event) || ((int) $event['published'] === 1)) {
        return false;
    }

    return ((int) $person['role'] < 3) || ($person['publishes'] && $person['manages'] && $person['calendar']);
}

/**
 * Brings the bell in line with an event that was just saved, copied or
 * deleted. A line that is there already stays the one line of the event and
 * only takes its new name.
 *
 * @param int   $event_id
 * @param array $user     who saved it, validate_user()
 */
function pg_calendar_event_waits_saved($event_id, array $user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

    if (((int) $event_id <= 0) || !pg_notification_targets_available()) {
        return;
    }

    $event = db_item("SELECT name, published, recurrence, recurrence_number FROM calendar_events WHERE id = '" . (int) $event_id . "'");

    if (is_array($event) && $event) {
        $last = get_calendar_event((int) $event_id, ((int) $event['recurrence'] === 1) ? (int) $event['recurrence_number'] : 0);
        $event['over'] = is_array($last) && ((int) strtotime((string) $last['end_date_and_time']) < time());
    } else {
        $event = null;
    }

    $step = pg_calendar_event_waits_step($event, $user);

    if ($step === 'keep') {
        return;
    }

    if ($step === 'forget') {
        pg_notification_delete_for_record('calendar_event', $event_id);
        return;
    }

    $title = mb_substr((string) $event['name'], 0, 250);

    if (db_value("SELECT id FROM notifications WHERE (action = 'event_waits') AND (reference_id = '" . (int) $event_id . "') LIMIT 1")) {
        db_q("UPDATE notifications SET title = ? WHERE (action = 'event_waits') AND (reference_id = ?)", array($title, (string) (int) $event_id));
        return;
    }

    db_q("INSERT INTO notifications (action, type, title, target_user_id, reference_id, user, readed, timestamp)
        VALUES ('event_waits', 'info', ?, 0, ?, ?, '0', UNIX_TIMESTAMP())",
        array($title, (string) (int) $event_id, (string) ($user['username'] ?? '')));
}

/**
 * Whether a person's bell shows an 'event_waits' line, for
 * pg_notification_visible(). Read once a request for each event and person.
 *
 * @param array $notification reference_id
 * @param array $rights       id, role
 * @return bool
 */
function pg_calendar_event_waits_visible($notification, $rights)
{
    static $seen = array();

    $event_id = (int) ($notification['reference_id'] ?? 0);
    $user_id = (int) $rights['id'];
    $key = $user_id . ':' . $event_id;

    if (!isset($seen[$key])) {
        $event = db_item("SELECT published FROM calendar_events WHERE id = '" . $event_id . "'");
        $person = array('role' => (int) $rights['role'], 'publishes' => false, 'manages' => false, 'calendar' => false);

        if ($person['role'] >= 3) {
            $row = db_item("SELECT user_manage_calendars, user_publish_calendar_events FROM user WHERE user_id = '" . $user_id . "'");
            $person['publishes'] = (($row['user_publish_calendar_events'] ?? '') === 'yes');
            $person['manages'] = (($row['user_manage_calendars'] ?? '') === 'yes');
            $person['calendar'] = (int) db_value(
                "SELECT COUNT(*)
                FROM calendar_events_calendars_xref
                INNER JOIN users_calendars_xref ON users_calendars_xref.calendar_id = calendar_events_calendars_xref.calendar_id
                WHERE (calendar_events_calendars_xref.calendar_event_id = '" . $event_id . "')
                    AND (users_calendars_xref.user_id = '" . $user_id . "')") > 0;
        }

        $seen[$key] = pg_calendar_event_waits_shown($event ? $event : null, $person);
    }

    return $seen[$key];
}

/**
 * The words of the line and where it leads, for pg_notification_display().
 * Plain text.
 *
 * @param array $notification title (the event's name), reference_id
 * @return array title, short, description, url
 */
function pg_calendar_event_waits_display($notification)
{
    $name = (string) ($notification['title'] ?? '');

    return array(
        'title'       => lang(array('string' => 'The event "{var:1}" waits for being published.', 'vars' => array($name))),
        'short'       => lang('Event waits for being published'),
        'description' => $name,
        'url'         => 'edit_calendar_event.php?id=' . (int) ($notification['reference_id'] ?? 0),
    );
}
