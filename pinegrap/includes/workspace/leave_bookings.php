<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a leave or a holiday saved on the plan over bookings already
 * made: the item is saved as it is, and the answer says how many bookings of
 * the people it covers have a part inside its days, with the way to them on the
 * bookings agenda. Only somebody who may see those bookings there is told.
 *
 *   ws_leave_bookings_answer($answer, $user)   the calendar's save, called by
 *                                              pg_panel_ws() (includes/panel/workspace.php)
 *   ws_leave_bookings_of($item, $user)         an item checked, not saved yet
 *   ws_leave_bookings_saved($event_id, $user)  /away, a holiday added in the
 *                                              settings, a Pinegrap AI card
 *
 * The count is the one of Settings > Bookings' days off
 * (includes/fn/booking_settings.php).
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
 * The booking staff a plan item is about, kept to those whose bookings the
 * reader may see. Pure.
 *
 * @param array          $staff  pg_booking_settings_staff(): user id => row
 * @param string         $item   the item's scope: people, department, company
 * @param int[]          $people the people it names, or the department's
 * @param int|null|false $scope  pg_booking_agenda_user_scope() of the reader
 * @return array rows of $staff
 */
function ws_leave_bookings_staff($staff, $item, $people, $scope)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

    $people = array_map('intval', (array) $people);
    $found = array();

    foreach (($scope === false) ? array() : (array) $staff as $user_id => $member) {
        if ((($item === 'company') || in_array((int) $user_id, $people, true)) && pg_booking_agenda_scope_allows($scope, (int) $member['id'])) {
            $found[(int) $user_id] = $member;
        }
    }

    return $found;
}

/**
 * The sentence and the link of the notice. Pure.
 *
 * @param array        $found rows with staff_id, person, count, first; each
 *                            with a booking
 * @param DateTimeZone $zone
 * @return array|null text, label, url (from the panel's folder); null for no
 *                    booking
 */
function ws_leave_bookings_notice($found, $zone)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

    if (!$found) {
        return null;
    }

    $count = pg_format_number(array_sum(array_column($found, 'count')), 0);
    $one = (count($found) === 1) ? reset($found) : null;

    return array(
        'text'  => $one
            ? lang(array('string' => 'Saved, but bookings already made with {var:1} fall on these days: {var:2}. They still stand and the customers were told nothing.', 'vars' => array($one['person'], $count)))
            : lang(array('string' => 'Saved, but bookings already made fall on these days: {var:1}. They still stand and the customers were told nothing.', 'vars' => $count)),
        'label' => lang('Open the bookings'),
        'url'   => pg_booking_agenda_link(array(
            'view'  => 'list',
            'date'  => (new DateTime('@' . (int) min(array_column($found, 'first'))))->setTimezone($zone)->format('Y-m-d'),
            'staff' => $one ? (int) $one['staff_id'] : 0,
        )),
    );
}

/**
 * What a leave or a holiday says of the bookings it falls on, for the person
 * who saves it; null for another kind, for no booking and for somebody who
 * may not see them.
 *
 * @param array         $item   kind, scope, department_id, people (user ids),
 *                              starts_at, ends_at: saved, or only checked
 * @param array         $user   id, role
 * @param string[]|null $scopes the scopes of the key that asks, null outside
 *                              the API
 * @return array|null ws_leave_bookings_notice(), its url from the site's root
 */
function ws_leave_bookings_of($item, $user, $scopes = null)
{
    if (!in_array((string) ($item['kind'] ?? ''), array('leave', 'holiday'), true)
        || (($scopes !== null) && !in_array('bookings:read', (array) $scopes, true)) || !pg_booking_ready()) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

    $viewer_scope = pg_booking_agenda_user_scope($user);

    if ($viewer_scope === false) {
        return null;
    }

    $people = ($item['scope'] === 'people') ? (array) ($item['people'] ?? array()) : array();

    if ($item['scope'] === 'department') {
        $people = (array) db_values("SELECT user_id FROM ws_department_members WHERE department_id = '" . (int) $item['department_id'] . "'");
    }

    $zone = new DateTimeZone(date_default_timezone_get());
    $from = date('Y-m-d', (int) $item['starts_at']);
    $to = date('Y-m-d', (int) $item['ends_at']);
    $found = array();

    foreach (ws_leave_bookings_staff(pg_booking_settings_staff(), (string) $item['scope'], $people, $viewer_scope) as $member) {
        $bookings = pg_booking_settings_leave_bookings(pg_booking_settings_ahead_rows((int) $member['id'], time()), $member['exceptions'], (string) $item['kind'], $from, $to, $zone);

        if ($bookings['count'] > 0) {
            $found[] = array('staff_id' => (int) $member['id'], 'person' => (string) $member['person']) + $bookings;
        }
    }

    $notice = ws_leave_bookings_notice($found, $zone);

    return ($notice === null) ? null : array('url' => PATH . SOFTWARE_DIRECTORY . '/' . $notice['url']) + $notice;
}

/**
 * The same of an item already saved, by its id.
 *
 * @param int           $event_id
 * @param array         $user   id, role
 * @param string[]|null $scopes as in ws_leave_bookings_of()
 * @return array|null
 */
function ws_leave_bookings_saved($event_id, $user, $scopes = null)
{
    $event = db_item("SELECT kind, scope, department_id, starts_at, ends_at FROM ws_events WHERE id = '" . (int) $event_id . "' AND kind IN ('leave', 'holiday')");

    return is_array($event)
        ? ws_leave_bookings_of($event + array('people' => ws_event_named_ids($event_id)), $user, $scopes)
        : null;
}

/**
 * The sentence with its link, for a notice drawn by the server. Pure.
 *
 * @param array|null $notice ws_leave_bookings_of()
 * @return string HTML, '' for null
 */
function ws_leave_bookings_html($notice)
{
    return ($notice === null) ? '' : h($notice['text']) . ' <a href="' . h($notice['url']) . '">' . h($notice['label']) . '</a>';
}

/**
 * The answer of ws_event_save with what the saved item says of bookings:
 * bookings (text, label, url) in its data when there are any the user may see.
 *
 * @param array $answer ws_handle_action()'s
 * @param array $user   id, role
 * @return array
 */
function ws_leave_bookings_answer($answer, $user)
{
    if (((string) ($answer['status'] ?? '') !== 'success') || empty($answer['data']['event_id'])) {
        return $answer;
    }

    $notice = ws_leave_bookings_saved((int) $answer['data']['event_id'], $user);

    if ($notice !== null) {
        $answer['data']['bookings'] = $notice;
    }

    return $answer;
}
