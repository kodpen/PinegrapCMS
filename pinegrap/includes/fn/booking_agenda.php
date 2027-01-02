<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The staff agenda of appointment bookings (view_bookings.php,
 * edit_booking.php): the views and their periods, the status chips, who
 * sees which staff member, the edit form's checks, and the readers of the
 * three booking tables the screens, the list action and the panel search
 * share. The model and the slot engine are in includes/fn/bookings.php.
 *
 * Times are unix seconds (UTC) in the tables and are shown in the site's
 * zone; a day of the agenda is a wall-clock day of that zone, so a day
 * across a clock change is 23 or 25 hours long.
 *
 * Who sees what: roles 0-2 every staff member; a role-3 user who is a staff
 * member (an enabled booking_staff row) their own bookings only; anyone else
 * none.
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

// The agenda narrowed to the bookings no staff member takes. Not 0, which is
// every booking.
const PG_BOOKING_AGENDA_UNSTAFFED = -1;

/**
 * The agenda view asked for: 'day', 'week' or 'list'; anything else is the
 * week.
 *
 * @param mixed $value
 * @return string
 */
function pg_booking_agenda_view($value)
{
    return (is_string($value) && in_array($value, array('day', 'week', 'list'), true)) ? $value : 'week';
}

/**
 * The period a view shows around a date, in the site's zone: one day, the
 * week the date falls in (from the week's first day), or the date's month
 * for the list. The navigator's previous and next dates step one period.
 *
 * @param string $view      pg_booking_agenda_view()'s answer
 * @param mixed  $date      'YYYY-MM-DD'; anything else is today
 * @param int    $now       unix time
 * @param int    $first_day the week's first day as date('w') counts it
 * @param string $zone      the site's zone
 * @return array date, today, days (list of 'YYYY-MM-DD'), start, end (unix,
 *               end exclusive), previous, next ('YYYY-MM-DD')
 */
function pg_booking_agenda_period($view, $date, $now, $first_day, $zone)
{
    $zone = new DateTimeZone((string) $zone);
    $today = new DateTime('@' . (int) $now);
    $today->setTimezone($zone);
    $today = $today->format('Y-m-d');

    if (!is_string($date) || !pg_booking_date_valid($date)) {
        $date = $today;
    }

    $day = new DateTime($date . ' 00:00:00', $zone);

    if ($view === 'day') {
        $first = clone $day;
        $count = 1;
        $step = '1 day';
    } elseif ($view === 'list') {
        $first = new DateTime($day->format('Y-m-01') . ' 00:00:00', $zone);
        $count = (int) $first->format('t');
        $step = '1 month';
    } else {
        $back = ((int) $day->format('w') - (int) $first_day + 7) % 7;
        $first = clone $day;
        $first->modify('-' . $back . ' days');
        // Built again from its wall-clock date: a date whose clock skips
        // midnight opens at 01:00, and the days back keep that hour.
        $first = new DateTime($first->format('Y-m-d') . ' 00:00:00', $zone);
        $count = 7;
        $step = '7 days';
    }

    $days = array();
    $cursor = clone $first;

    for ($index = 0; $index < $count; $index++) {
        $days[] = $cursor->format('Y-m-d');
        $cursor->modify('+1 day');
    }

    // The end is the midnight after the last day, built from its wall-clock
    // date so a clock change inside the period moves only the real length.
    $end = new DateTime($cursor->format('Y-m-d') . ' 00:00:00', $zone);

    $previous = clone $first;
    $previous->modify('-' . $step);
    $next = clone $first;
    $next->modify('+' . $step);

    return array(
        'date'     => $date,
        'today'    => $today,
        'days'     => $days,
        'start'    => $first->getTimestamp(),
        'end'      => $end->getTimestamp(),
        'previous' => $previous->format('Y-m-d'),
        'next'     => $next->format('Y-m-d'),
    );
}

/**
 * Booking rows laid out on every day they touch in the site's zone, each day
 * in start order; rows outside the days are left out. The end is the moment
 * a booking stops, so one until midnight stays on its own day. A row carries
 * piece_start: where it begins on that day, the day's first minute when it
 * began on an earlier one.
 *
 * @param array  $rows rows with start_at and end_at
 * @param array  $days list of 'YYYY-MM-DD'
 * @param string $zone
 * @return array 'YYYY-MM-DD' => list of rows
 */
function pg_booking_agenda_by_day($rows, $days, $zone)
{
    $zone = new DateTimeZone((string) $zone);
    $by_day = array_fill_keys($days, array());

    foreach (array_keys($by_day) as $day) {
        $day_start = pg_booking_wall_time($day, '00:00', $zone);
        $day_end = pg_booking_wall_time($day, '24:00', $zone);

        foreach ((array) $rows as $row) {
            $start = (int) $row['start_at'];
            $goes_on = ($start < $day_start) && ((int) ($row['end_at'] ?? 0) > $day_start);

            if ($goes_on || (($start >= $day_start) && ($start < $day_end))) {
                $row['piece_start'] = max($start, $day_start);
                $by_day[$day][] = $row;
            }
        }
    }

    foreach ($by_day as $key => $list) {
        usort($list, function ($a, $b) {
            return ((int) $a['start_at'] <=> (int) $b['start_at']) ?: ((int) ($a['id'] ?? 0) <=> (int) ($b['id'] ?? 0));
        });
        $by_day[$key] = $list;
    }

    return $by_day;
}

/**
 * When a booking drawn on a later day than its first began, '' on the day it
 * starts.
 *
 * @param array $row a row of pg_booking_agenda_by_day()
 * @return string plain text
 */
function pg_booking_agenda_began($row)
{
    if ((int) $row['piece_start'] <= (int) $row['start_at']) {
        return '';
    }

    return lang(array('string' => 'Started at {var:1}', 'vars' => pg_booking_agenda_time($row['start_at'], true)));
}

/**
 * The statuses the chips select, in the ENUM's order. Without a choice: the
 * bookings people made and kept or ended (requested, confirmed, no-show,
 * done); a cancelled booking and a visitor's hold show when chosen.
 *
 * @param mixed $value a status or a list of them
 * @return string[]
 */
function pg_booking_agenda_status_filter($value)
{
    $chosen = is_array($value) ? $value : (is_string($value) && ($value !== '') ? array($value) : array());
    $statuses = array();

    foreach (pg_booking_statuses() as $status) {
        if (in_array($status, $chosen, true)) {
            $statuses[] = $status;
        }
    }

    return $statuses ? $statuses : array('requested', 'confirmed', 'no_show', 'done');
}

/**
 * The status label and badge class of each status.
 *
 * @return array status => array(label, class)
 */
function pg_booking_agenda_status_badges()
{
    return array(
        'held'      => array(lang('On hold'), 'theme-secondary'),
        'requested' => array(lang('Requested'), 'theme-warning'),
        'confirmed' => array(lang('Confirmed'), 'theme-success'),
        'cancelled' => array(lang('Cancelled'), 'theme-danger'),
        'no_show'   => array(lang('No-show'), 'theme-inverse'),
        'done'      => array(lang('Done'), 'theme-info'),
    );
}

/**
 * The statuses a booking may move to from the edit screen, in the order
 * they are offered.
 *
 * @param string $from
 * @return string[]
 */
function pg_booking_agenda_moves($from)
{
    $moves = array();

    foreach (array('confirmed', 'cancelled', 'no_show', 'done') as $to) {
        if (pg_booking_can_move((string) $from, $to)) {
            $moves[] = $to;
        }
    }

    return $moves;
}

/**
 * Which staff member's bookings a user sees: null for every one (roles
 * 0-2), the user's own staff id for a role-3 staff member, false for none.
 *
 * @param int $role     users.role
 * @param int $staff_id the user's enabled booking_staff id, 0 without one
 * @return int|null|false
 */
function pg_booking_agenda_scope($role, $staff_id)
{
    if ((int) $role <= 2) {
        return null;
    }

    if (((int) $role === 3) && ((int) $staff_id > 0)) {
        return (int) $staff_id;
    }

    return false;
}

/**
 * Whether a scope (pg_booking_agenda_scope()) reaches a booking of a staff
 * member: every booking for null, the staff member's own for an id, none
 * for false. Pure: the Workspace's tags and event rules ask it per row.
 *
 * @param int|null|false $scope
 * @param int            $staff_id bookings.staff_id
 * @return bool
 */
function pg_booking_agenda_scope_allows($scope, $staff_id)
{
    if ($scope === null) {
        return true;
    }

    return ($scope !== false) && ((int) $scope > 0) && ((int) $scope === (int) $staff_id);
}

/**
 * The staff member the agenda is narrowed to: the one asked for when the
 * viewer may see them, the viewer's own when they see only themselves,
 * PG_BOOKING_AGENDA_UNSTAFFED for the bookings no staff member takes, else 0
 * (every booking).
 *
 * @param mixed    $value     the filter's value
 * @param int|null $scope     pg_booking_agenda_scope()'s answer (not false)
 * @param int[]    $staff_ids the staff ids that exist
 * @return int
 */
function pg_booking_agenda_staff_filter($value, $scope, $staff_ids)
{
    if ($scope !== null) {
        return (int) $scope;
    }

    if ($value === (string) PG_BOOKING_AGENDA_UNSTAFFED) {
        return PG_BOOKING_AGENDA_UNSTAFFED;
    }

    $id = (is_scalar($value) && ctype_digit((string) $value)) ? (int) $value : 0;

    return in_array($id, array_map('intval', (array) $staff_ids), true) ? $id : 0;
}

/**
 * The notes of a cancelled booking: the reason added as its own paragraph
 * after the notes there were; no reason leaves them as they were.
 *
 * @param string $notes  bookings.notes
 * @param string $reason the reason typed
 * @param string $label  the translated "Cancelled" word
 * @return string
 */
function pg_booking_cancel_notes($notes, $reason, $label)
{
    $notes = rtrim((string) $notes);
    $reason = trim((string) $reason);

    if ($reason === '') {
        return $notes;
    }

    $line = $label . ': ' . $reason;

    return ($notes === '') ? $line : $notes . "\n\n" . $line;
}

/**
 * The errors of a staff-made booking's fields: the staff member exists and
 * gives the service, a start is chosen, a name, and an e-mail address or a
 * phone to reach the customer (a typed address must be valid).
 *
 * @param array $fields   service_id, staff_id, start_at, name, email, phone
 * @param array $services id => service row
 * @param array $staff    id => array('service_ids' => int[]), as
 *                        pg_booking_agenda_takers() gives them
 * @return array field => message
 */
function pg_booking_agenda_check($fields, $services, $staff)
{
    $errors = array();
    $service_id = (int) ($fields['service_id'] ?? 0);
    $staff_id = (int) ($fields['staff_id'] ?? 0);

    if (($staff_id > 0) && pg_booking_unstaffed($services[$service_id] ?? array())) {
        $errors['staff_id'] = lang('No staff member takes this service: leave the staff member out.');
    } elseif (!isset($staff[$staff_id])) {
        $errors['staff_id'] = lang('Choose a staff member.');
    } elseif (!isset($services[$service_id]) || !in_array($service_id, array_map('intval', (array) $staff[$staff_id]['service_ids']), true)) {
        $errors['service_id'] = lang('Choose a service this staff member gives.');
    }

    if ((int) ($fields['start_at'] ?? 0) <= 0) {
        $errors['start_at'] = lang('Choose a time.');
    }

    if (trim((string) ($fields['name'] ?? '')) === '') {
        $errors['name'] = lang('Enter the customer\'s name.');
    }

    $contact_error = pg_booking_agenda_contact_error($fields['email'] ?? '', $fields['phone'] ?? '');

    if ($contact_error !== '') {
        $errors[pg_booking_agenda_contact_box($fields['email'] ?? '', $fields['phone'] ?? '')] = $contact_error;
    }

    return $errors;
}

/**
 * The box the contact error belongs to: the phone when only that is filled
 * in, else the e-mail address. Pure.
 *
 * @param string $email
 * @param string $phone
 * @return string email or phone
 */
function pg_booking_agenda_contact_box($email, $phone)
{
    return ((trim((string) $email) === '') && (trim((string) $phone) !== '')) ? 'phone' : 'email';
}

/**
 * The error of a booking's contact fields, '' when they are fine: a typed
 * e-mail address must be valid, and an address or a phone must be there,
 * or no confirmation, reminder or cancellation can reach the customer. A
 * phone that stands alone must hold a number, as the contact of Settings,
 * Bookings does (pg_booking_contact_posted()).
 * Shared by a new booking and a change to one.
 *
 * @param string $email
 * @param string $phone
 * @return string the message for pg_booking_agenda_contact_box(), or ''
 */
function pg_booking_agenda_contact_error($email, $phone)
{
    // Kept in its one spelling by pg_booking_customer().
    $email = pg_email_one_spelling(trim((string) $email));
    $phone = trim((string) $phone);

    if (($email !== '') && (filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
        return lang('Enter a valid e-mail address.');
    }

    if (($email === '') && ($phone === '')) {
        return lang('Enter an e-mail address or a phone number.');
    }

    if (($email === '') && (pg_phone_call_address($phone) === '')) {
        return lang('Type a phone number of at least three digits.');
    }

    return '';
}

/**
 * Whether a booking has no customer yet: a visitor's hold is written before
 * the details step, with no name, e-mail address or phone.
 *
 * @param array $booking the bookings row read before
 * @return bool
 */
function pg_booking_agenda_without_customer($booking)
{
    foreach (array('name', 'email', 'phone') as $field) {
        if (trim((string) ($booking[$field] ?? '')) !== '') {
            return false;
        }
    }

    return true;
}

/**
 * The errors of a change to a booking's customer fields: a name, and the
 * contact rule of a new booking (pg_booking_agenda_contact_error()). A
 * booking with no customer yet (a visitor's hold) that is kept or cancelled
 * asks for neither, as there is nobody to write to; a typed address is still
 * checked. Nor does the booking of an erased person ask how to reach them.
 *
 * @param array  $booking the bookings row read before
 * @param string $status  the status it moves to (or keeps)
 * @param string $name
 * @param string $email
 * @param string $phone
 * @return array field => message
 */
function pg_booking_agenda_change_errors($booking, $status, $name, $email, $phone)
{
    $errors = array();
    $spared = in_array((string) $status, array('held', 'cancelled'), true) && pg_booking_agenda_without_customer($booking);

    if (!$spared && (trim((string) $name) === '')) {
        $errors['name'] = lang('Enter the customer\'s name.');
    }

    $erased = pg_privacy_is_person_token($booking['email'] ?? '') && (trim((string) $email . $phone) === '');
    $contact_error = $erased ? '' : pg_booking_agenda_contact_error($email, $phone);
    $box = pg_booking_agenda_contact_box($email, $phone);

    // A booking that was made with a phone box without a number keeps it, or
    // its visit could not be marked as done.
    if (($box === 'phone') && (trim((string) $phone) === trim((string) ($booking['phone'] ?? '')))) {
        $contact_error = '';
    }

    if (($contact_error !== '') && (!$spared || (trim((string) $email) !== ''))) {
        $errors[$box] = $contact_error;
    }

    return $errors;
}

/**
 * The label of where a booking was made (bookings.source): the site's
 * booking widget, a staff member's meeting link, the panel's agenda or the
 * external API; an unknown value shows as stored.
 *
 * @param string $source
 * @return string
 */
function pg_booking_agenda_source_label($source)
{
    $source = (string) $source;
    $labels = array(
        'site'  => lang('Online booking'),
        'link'  => lang('Meeting link'),
        'panel' => lang('Panel'),
        'api'   => lang('API'),
    );

    return $labels[$source] ?? $source;
}

/**
 * The fields of a booking an audit trail line compares: what the booking is
 * and where it stands. The customer's name, address, phone and the notes
 * stay out of the trail (only the notes' length shows a change), so a
 * person's erasure need not reach the trail for a booking.
 *
 * @param array $row a bookings row; with resources, the names of the rooms
 *                   and devices it took (pg_booking_agenda_with_rooms()), too
 * @return array
 */
function pg_booking_agenda_audit_fields($row)
{
    if (!$row) {
        return array();
    }

    $notes = (string) ($row['notes'] ?? '');

    return array(
        'service_id'   => (int) $row['service_id'],
        'staff_id'     => (int) $row['staff_id'],
        'start_at'     => (int) $row['start_at'],
        'end_at'       => (int) $row['end_at'],
        'status'       => (string) $row['status'],
        'source'       => (string) $row['source'],
        'notes_length' => function_exists('mb_strlen') ? mb_strlen($notes, 'UTF-8') : strlen($notes),
    ) + (((string) ($row['resources'] ?? '') !== '') ? array('resources' => (string) $row['resources']) : array())
        + (pg_booking_time_freed($row) ? array('time_freed' => 1) : array());
}

/**
 * Writes the audit trail line of a booking change.
 *
 * @param string $action create, update or cancel
 * @param int    $id
 * @param array  $before the row before (empty for a create)
 * @param array  $after  the row after
 * @return void
 */
function pg_booking_agenda_audit($action, $id, $before, $after)
{
    if (function_exists('pg_audit')) {
        pg_audit($action, 'booking', (int) $id, pg_booking_agenda_audit_fields($before), pg_booking_agenda_audit_fields($after), '#' . (int) $id);
    }
}

/**
 * The staff members, by id, with the panel user's name and the services
 * they give. Disabled staff members come too (their old bookings still
 * show); new bookings offer the enabled ones only.
 *
 * @return array id => array(id, user_id, name, service_ids, hours,
 *               exceptions, enabled)
 */
function pg_booking_agenda_staff()
{
    $staff = array();

    $rows = db_items(
        "SELECT
            booking_staff.id, booking_staff.user_id, booking_staff.service_ids, booking_staff.hours,
            booking_staff.exceptions, booking_staff.enabled,
            user.user_id AS account_user_id, user.user_username" . (pg_user_has_disabled_at() ? ', user.user_disabled_at' : '') . ",
            contacts.first_name, contacts.last_name, contacts.business_country
        FROM booking_staff
        LEFT JOIN user ON user.user_id = booking_staff.user_id
        LEFT JOIN contacts ON contacts.id = user.user_contact
        ORDER BY booking_staff.id");

    foreach ((array) $rows as $row) {
        $ids = json_decode((string) $row['service_ids'], true);

        $staff[(int) $row['id']] = array(
            'id'          => (int) $row['id'],
            'user_id'     => (int) $row['user_id'],
            'name'        => pg_user_display_name($row['first_name'], $row['last_name'], $row['user_username'], $row['business_country']),
            'service_ids' => is_array($ids) ? array_values(array_filter(array_map('intval', $ids))) : array(),
            'hours'       => (string) $row['hours'],
            'exceptions'  => (string) $row['exceptions'],
            'enabled'     => (int) $row['enabled'] === 1,
            'account_enabled' => pg_booking_agenda_account_enabled(array(
                'user_id'          => $row['account_user_id'],
                'user_disabled_at' => $row['user_disabled_at'] ?? 0,
            )),
        );
    }

    uasort($staff, function ($a, $b) {
        return pg_geo_label_compare($a['name'], $b['name']) ?: ($a['id'] <=> $b['id']);
    });

    return $staff;
}

/**
 * The name the panel shows for a booking's staff member (pure but for
 * lang()): a member whose panel account was deleted is named by its number,
 * one taken off the staff list as removed, and 0 is a booking no staff member
 * takes, so no booking stands without a word on whose it was.
 *
 * @param array $staff    pg_booking_agenda_staff()
 * @param int   $staff_id bookings.staff_id
 * @return string
 */
function pg_booking_agenda_staff_label($staff, $staff_id)
{
    if ((int) $staff_id === 0) {
        return lang('No staff member');
    }

    if (!isset($staff[(int) $staff_id])) {
        return lang('Removed staff member');
    }

    $member = $staff[(int) $staff_id];
    $name = trim((string) ($member['name'] ?? ''));

    return ($name !== '') ? $name : lang(array('string' => 'Deleted user #{var:1}', 'vars' => (int) ($member['user_id'] ?? 0)));
}

/**
 * What stands in the way of a booking's staff member (pure but for lang()):
 * their panel account deleted or switched off, '' when nothing does.
 *
 * @param array $staff    pg_booking_agenda_staff()
 * @param int   $staff_id bookings.staff_id
 * @return string
 */
function pg_booking_agenda_staff_state($staff, $staff_id)
{
    $member = $staff[(int) $staff_id] ?? array();

    if (!isset($member['account_enabled']) || $member['account_enabled']) {
        return '';
    }

    return (trim((string) ($member['name'] ?? '')) === '') ? lang('Panel account deleted') : lang('Panel account switched off');
}

/**
 * Is the staff member's panel account there and switched on (pure)? A
 * disabled account (user.user_disabled_at > 0) or a deleted user takes no new
 * booking; a row read before the column existed is enabled.
 *
 * @param array $row user_id (null when the user row is gone), user_disabled_at
 * @return bool
 */
function pg_booking_agenda_account_enabled($row)
{
    if (array_key_exists('user_id', $row) && ($row['user_id'] === null)) {
        return false;
    }

    return !pg_user_is_disabled($row);
}

/**
 * The staff members a new booking may be made for (pure): switched on for
 * bookings, with an enabled panel account, and the scoped one alone when the
 * viewer sees only their own.
 *
 * @param array    $staff pg_booking_agenda_staff()
 * @param int|null $scope the one staff id the viewer sees, null for all
 * @return array id => row
 */
function pg_booking_offered_staff($staff, $scope)
{
    $out = array();

    foreach ((array) $staff as $id => $member) {
        if (empty($member['enabled']) || (isset($member['account_enabled']) && !$member['account_enabled'])) {
            continue;
        }

        if (($scope === null) || ((int) $id === (int) $scope)) {
            $out[$id] = $member;
        }
    }

    return $out;
}

/**
 * The staff members a new booking of a service may be made for: those offered
 * to the viewer, or the one stand-in with id 0 when no staff member takes the
 * service (pg_booking_service_staff()), for a viewer who sees every booking.
 *
 * @param array|null $service pg_booking_agenda_services()'s row
 * @param array      $offered pg_booking_offered_staff()
 * @param int|null   $scope   the one staff id the viewer sees, null for all
 * @return array id => row
 */
function pg_booking_agenda_takers($service, $offered, $scope)
{
    if (!pg_booking_unstaffed($service)) {
        return $offered;
    }

    $takers = ($scope === null) ? pg_booking_service_staff($service, array()) : array();

    return $takers ? array(array('name' => lang('No staff member')) + $takers[0]) : array();
}

/**
 * Is there anything the agenda's "No staff member" would show: a service that
 * needs none, or a booking of one from before.
 *
 * @return bool
 */
function pg_booking_agenda_unstaffed_used()
{
    return (pg_schema_has('booking_services', 'own_hours') && (bool) db_value("SELECT 1 FROM booking_services WHERE own_hours <> '' LIMIT 1"))
        || (bool) db_value("SELECT 1 FROM bookings WHERE staff_id = '0' LIMIT 1");
}

/**
 * The services, by id, in their order.
 *
 * @return array id => row
 */
function pg_booking_agenda_services()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resources.php');
    $services = array();

    foreach ((array) db_items("SELECT booking_services.*" . pg_booking_service_needs_sql() . " FROM booking_services ORDER BY sort_order, name, id") as $row) {
        $services[(int) $row['id']] = $row;
    }

    return $services;
}

/**
 * The enabled staff row of a panel user, 0 when the user is no staff
 * member.
 *
 * @param int $user_id
 * @return int
 */
function pg_booking_agenda_user_staff_id($user_id)
{
    return (int) db_value("SELECT id FROM booking_staff WHERE user_id = '" . (int) $user_id . "' AND enabled = 1");
}

/**
 * Which staff member's bookings the signed-in user sees
 * (pg_booking_agenda_scope()).
 *
 * @param array $user validate_user()'s answer
 * @return int|null|false
 */
function pg_booking_agenda_user_scope($user)
{
    $role = (int) $user['role'];

    return pg_booking_agenda_scope($role, ($role === 3) ? pg_booking_agenda_user_staff_id($user['id']) : 0);
}

/**
 * The SQL condition that keeps bookings to a scope, for a query on the
 * bookings table.
 *
 * @param int|null $scope pg_booking_agenda_scope()'s answer (not false)
 * @return string
 */
function pg_booking_agenda_scope_sql($scope)
{
    return ($scope === null) ? '' : " AND (bookings.staff_id = '" . (int) $scope . "')";
}

/**
 * The condition of a period on the bookings table, kept to a staff member
 * (pure). With $under_way the bookings begun before the period and still on
 * in it come too; the longest service is a day (25 hours when the clocks go
 * back), so two days before the period bound the read on start_at's index.
 *
 * @param int  $start     unix, inclusive
 * @param int  $end       unix, exclusive
 * @param int  $staff_id  as pg_booking_agenda_staff_filter() answers
 * @param bool $under_way
 * @return array sql, params
 */
function pg_booking_agenda_rows_where($start, $end, $staff_id, $under_way)
{
    $start = (int) $start;
    $sql = 'bookings.start_at >= ? AND bookings.start_at < ?';
    $params = array($under_way ? $start - 172800 : $start, (int) $end);

    if ($under_way) {
        $sql .= ' AND (bookings.start_at >= ? OR bookings.end_at > ?)';
        $params[] = $start;
        $params[] = $start;
    }

    if ((int) $staff_id > 0) {
        $sql .= " AND bookings.staff_id = '" . (int) $staff_id . "'";
    } elseif ((int) $staff_id === PG_BOOKING_AGENDA_UNSTAFFED) {
        $sql .= " AND bookings.staff_id = '0'";
    }

    return array('sql' => $sql, 'params' => $params);
}

/**
 * The bookings that start in a period, with their service's name, kept to
 * a staff member and to statuses; with $under_way also those begun before it
 * and still on in it, as a day's view shows them.
 *
 * @param int      $start    unix, inclusive
 * @param int      $end      unix, exclusive
 * @param int      $staff_id 0 for every booking, PG_BOOKING_AGENDA_UNSTAFFED
 *                           for those no staff member takes
 * @param string[] $statuses
 * @param bool     $under_way
 * @param int|null $resource_id the room or device they took, 0 for any; the
 *                              rows then have took_resources (null: not read)
 * @return array
 */
function pg_booking_agenda_rows($start, $end, $staff_id, $statuses, $under_way = false, $resource_id = null)
{
    $statuses = array_values(array_intersect((array) $statuses, pg_booking_statuses()));

    if (!$statuses) {
        return array();
    }

    $where = pg_booking_agenda_rows_where($start, $end, $staff_id, $under_way);

    if ($resource_id !== null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resources.php');
        $where['sql'] .= ((int) $resource_id > 0) ? ' AND ' . pg_booking_took_one_sql($resource_id) : '';
    }

    $result = db_q(
        "SELECT bookings.id, bookings.service_id, bookings.staff_id, bookings.name, bookings.email, bookings.phone,
            bookings.start_at, bookings.end_at, bookings.status, bookings.hold_until, bookings.source,"
            . (pg_booking_deposit_ready() ? ' bookings.order_id, bookings.paid_at,' : '') . "
            booking_services.name AS service_name" . (($resource_id !== null) ? pg_booking_row_took_sql() : '') . "
        FROM bookings
        LEFT JOIN booking_services ON booking_services.id = bookings.service_id
        WHERE " . $where['sql'] . "
            AND bookings.status IN ('" . implode("', '", $statuses) . "')
        ORDER BY bookings.start_at, bookings.id",
        $where['params']);

    $rows = array();

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = $row;
    }

    return pg_booking_deposit_rows($rows);
}

/**
 * How many requested bookings, waiting to be confirmed, start at or after a
 * moment, kept to a staff member: the dashboard's Bookings card. The range
 * on start_at uses its index; only bookings ahead are read.
 *
 * @param int $from     unix, inclusive
 * @param int $staff_id 0 for every staff member
 * @return int
 */
function pg_booking_agenda_requested_count($from, $staff_id)
{
    return (int) db_value(
        "SELECT COUNT(*) FROM bookings
        WHERE bookings.start_at >= '" . (int) $from . "'
            AND bookings.status = 'requested'"
        . (((int) $staff_id > 0) ? " AND bookings.staff_id = '" . (int) $staff_id . "'" : ''));
}

/**
 * The busy ranges of a staff member's Workspace calendar between two
 * moments: their own events, their departments' and the company's, with
 * the later years' copies of a holiday marked yearly (pg_booking_ws_yearly()).
 * Without a staff member the company's holidays alone.
 *
 * @param int   $user_id    0 for no staff member
 * @param int   $from
 * @param int   $until
 * @param mixed $exceptions the staff member's booking_staff.exceptions
 * @return array list of pg_booking_ws_ranges() ranges
 */
function pg_booking_agenda_ws_busy($user_id, $from, $until, $exceptions = '')
{
    if (!function_exists('pg_schema_has') || !pg_schema_has('ws_events', 'scope') || ((int) $user_id < 0)) {
        return array();
    }

    $departments = ((int) $user_id <= 0) ? array() : array_map('intval', (array) db_values("SELECT department_id FROM ws_department_members WHERE user_id = '" . (int) $user_id . "'"));

    // skipped arrived with the holiday calendars' "Do not count".
    $skipped = pg_schema_has('ws_events', 'skipped') ? 'ws_events.skipped' : '0 AS skipped';
    $whose = ((int) $user_id <= 0) ? "ws_events.scope = 'company' AND ws_events.kind = 'holiday'" : "(
                ws_events.scope = 'company'
                " . ($departments ? "OR (ws_events.scope = 'department' AND ws_events.department_id IN (" . implode(', ', $departments) . "))" : '') . "
                OR (ws_events.scope = 'people' AND EXISTS (SELECT 1 FROM ws_event_people WHERE ws_event_people.event_id = ws_events.id AND ws_event_people.user_id = '" . (int) $user_id . "'))
            )";
    $rows = (array) db_items(
        "SELECT ws_events.kind, ws_events.starts_at, ws_events.ends_at, ws_events.all_day, " . $skipped . "
        FROM ws_events
        WHERE
            ws_events.starts_at < '" . (int) $until . "'
            AND ws_events.ends_at >= '" . (int) $from . "'
            AND " . $whose);

    // A holiday marked "Every year" is a day off in every later year too.
    if (pg_schema_has('ws_events', 'yearly')) {
        $yearly = (array) db_items(
            "SELECT ws_events.kind, ws_events.starts_at, ws_events.ends_at, ws_events.all_day, ws_events.yearly, " . $skipped . "
            FROM ws_events
            WHERE
                ws_events.yearly = 1
                AND ws_events.starts_at < '" . (int) $until . "'
                AND " . $whose);
        pg_widget_load('booking');
        $rows = array_merge($rows, pg_booking_ws_yearly($yearly, $from, $until, new DateTimeZone(date_default_timezone_get())));
    }

    return pg_booking_agenda_ws_ranges($rows, $exceptions);
}

/**
 * The busy ranges of Workspace calendar rows in the site's zone (pure):
 * pg_booking_ws_ranges(), as the site's booking pages read them.
 *
 * @param array $rows       rows with kind, starts_at, ends_at, all_day, skipped
 * @param mixed $exceptions the staff member's booking_staff.exceptions
 * @return array list of pg_booking_ws_ranges() ranges
 */
function pg_booking_agenda_ws_ranges($rows, $exceptions = '')
{
    return pg_booking_ws_ranges($rows, $exceptions, new DateTimeZone(date_default_timezone_get()));
}

/**
 * The free starts of a day for a staff-made booking: the slot engine over
 * the staff member's hours, their other bookings and their Workspace
 * calendar. Staff are not held to the visitors' lead time and horizon; a
 * start already past is not offered. The times the site offers a customer
 * ("Times offered" in the booking rules) are among them.
 *
 * @param array  $service a booking_services row
 * @param array  $staff   pg_booking_agenda_staff()'s row
 * @param string $day     'YYYY-MM-DD'
 * @param int    $now
 * @param int    $except  a booking whose own time is not busy (0: none): the
 *                        one being moved
 * @param int[]  $also    unix starts asked for beside the steps
 * @return int[]
 */
function pg_booking_agenda_free_slots($service, $staff, $day, $now, $except = 0, $also = array())
{
    $zone = date_default_timezone_get();

    try {
        $from = (new DateTime($day . ' 00:00:00', new DateTimeZone($zone)))->getTimestamp();
    } catch (Exception $exception) {
        return array();
    }

    // A day and its neighbours' edges: buffers reach past midnight.
    $window_from = $from - 86400;
    $window_until = $from + (2 * 86400);

    // Each booking keeps its service's buffers, as the save checks them.
    $rows = ((int) $staff['id'] <= 0) ? array() : (array) db_items(
        "SELECT bookings.start_at, bookings.end_at, bookings.status, bookings.hold_until, bookings.slot_at,
            COALESCE(booking_services.buffer_before, 0) AS buffer_before,
            COALESCE(booking_services.buffer_after, 0) AS buffer_after
        FROM bookings
        LEFT JOIN booking_services ON booking_services.id = bookings.service_id
        WHERE bookings.staff_id = '" . (int) $staff['id'] . "'
            AND bookings.start_at < '" . $window_until . "' AND bookings.end_at > '" . $window_from . "'
            AND bookings.id <> '" . (int) $except . "'
            AND bookings.status <> 'cancelled'");

    return pg_booking_agenda_free_from_rows(pg_booking_service_at($service, $window_from, $window_until, $now, (int) $except), $staff, $day, $rows, pg_booking_agenda_ws_busy($staff['user_id'], $window_from, $window_until, $staff['exceptions']), $now, $zone,
        (int) pg_booking_policy()['step_minutes'], $also);
}

/**
 * The free starts of a day from the staff member's booking rows (each with
 * its service's buffer_before / buffer_after in minutes) and their other
 * busy ranges, which carry no buffers. Pure.
 *
 * @param array  $service a booking_services row
 * @param array  $staff   pg_booking_agenda_staff()'s row
 * @param string $day     'YYYY-MM-DD'
 * @param array  $rows    bookings rows
 * @param array  $busy    [start, end] ranges
 * @param int    $now
 * @param string $zone
 * @param int    $step    the site's distance between the times offered; its
 *                        times are added to those one service length apart
 *                        (0: the site offers those alone)
 * @param int[]  $also    unix starts asked for beside the steps
 * @return int[]
 */
function pg_booking_agenda_free_from_rows($service, $staff, $day, $rows, $busy, $now, $zone, $step = 0, $also = array())
{
    $busy = array_merge(pg_booking_busy_from_rows((array) $rows, $now), (array) $busy);

    $slots = pg_booking_slots($service, $staff, $day, $busy, $now, array('zone' => $zone, 'starts' => $also));

    if ((int) $step > 0) {
        $slots = array_values(array_unique(array_merge($slots, pg_booking_slots($service, $staff, $day, $busy, $now, array('zone' => $zone, 'step_minutes' => (int) $step)))));
        sort($slots);
    }

    return $slots;
}

/**
 * A moment as the agenda writes it: the time alone ('14:30' or '2:30 PM')
 * or with the date. In the hour the clocks repeat it names which of the two
 * it is (pg_booking_repeated_zone()).
 *
 * @param int  $timestamp
 * @param bool $with_date
 * @return string
 */
function pg_booking_agenda_time($timestamp, $with_date = false)
{
    $repeated = pg_booking_repeated_zone($timestamp, date_default_timezone_get());

    return pg_booking_agenda_clock($timestamp, $with_date) . (($repeated !== '') ? ' ' . $repeated : '');
}

/**
 * pg_booking_agenda_time() without the zone of a repeated hour, for a range,
 * which names it for both its ends.
 *
 * @param int  $timestamp
 * @param bool $with_date
 * @return string
 */
function pg_booking_agenda_clock($timestamp, $with_date = false)
{
    $time = date(pg_time_format_code(), (int) $timestamp);

    return $with_date ? prepare_form_data_for_output(date('Y-m-d', (int) $timestamp), 'date') . ' ' . $time : $time;
}

/**
 * From when to when a booking lasts, as every staff screen writes it. The
 * end names its day when the range is a whole day (23 to 25 hours, as in
 * pg_booking_message_times()) or ends on another date; an evening until
 * exactly midnight keeps its two times. A range that touches the hour the
 * clocks repeat names its zone (pg_booking_range_zones()).
 *
 * @param int  $start     unix
 * @param int  $end       unix
 * @param bool $with_date the start with its date too
 * @return string
 */
function pg_booking_agenda_range($start, $end, $with_date = false)
{
    $start = (int) $start;
    $end = (int) $end;

    if ($end <= $start) {
        return pg_booking_agenda_time($start, $with_date);
    }

    $same_day = (date('Y-m-d', $start) === date('Y-m-d', $end));
    $dated = ($end - $start >= 82800) || (!$same_day && (date('H:i', $end) !== '00:00'));
    $zones = pg_booking_range_zones($start, $end, date_default_timezone_get());

    return pg_booking_agenda_clock($start, $with_date) . $zones[0] . ' – ' . pg_booking_agenda_clock($end, $dated) . $zones[1];
}

/**
 * The site's time zone in words on a staff screen, for a reader whose own
 * clock differs from the site's now or in half a year. The heading's note
 * says it already where the bar has room, so this one is drawn below that
 * width alone (lg). Pure but for lang().
 *
 * @param string $reader_zone the reader's own zone, '' for none
 * @param string $site_zone
 * @param int    $now
 * @return string HTML, '' when both clocks agree
 */
function pg_booking_agenda_zone_note($reader_zone, $site_zone, $now)
{
    try {
        $reader = new DateTimeZone((string) $reader_zone);
        $site = new DateTimeZone((string) $site_zone);
    } catch (\Exception $exception) {
        return '';
    }

    foreach (array((int) $now, (int) $now + 15768000) as $moment) {
        $at = new DateTime('@' . $moment);

        if ($reader->getOffset($at) !== $site->getOffset($at)) {
            return '<p class="fg-secondary small mb-5 lg:d-none">' . h(lang(array('string' => 'Times are in the site\'s time zone ({var:1}).', 'vars' => array((string) $site_zone)))) . '</p>';
        }
    }

    return '';
}

/**
 * The free times staff choose from, each until the end the booking is stored
 * with (pg_booking_end_at()).
 *
 * @param int[] $starts         unix starts
 * @param int   $length_minutes booking_services.length_minutes
 * @return string[] start => text
 */
function pg_booking_agenda_slot_labels($starts, $length_minutes)
{
    $labels = array();

    foreach ((array) $starts as $start) {
        $labels[(int) $start] = pg_booking_agenda_range($start, pg_booking_end_at($start, $length_minutes));
    }

    return $labels;
}

/**
 * A status badge.
 *
 * @param string $status
 * @return string HTML
 */
function pg_booking_agenda_badge($status)
{
    $badges = pg_booking_agenda_status_badges();
    $badge = isset($badges[$status]) ? $badges[$status] : array((string) $status, 'theme-secondary');

    return '<span class="badge badge-subtle ' . h($badge[1]) . '">' . h($badge[0]) . '</span>';
}

/**
 * The list view's columns, as pg_list_table_printed() takes them: the
 * month's bookings are printed whole, so the browser sorts and searches
 * them. Pure.
 *
 * @return array key => spec
 */
function pg_booking_agenda_list_columns()
{
    return array(
        'time'     => array('heading' => lang('Time'), 'kind' => 'link'),
        'status'   => array('heading' => lang('Status'), 'kind' => 'badge'),
        'customer' => array('heading' => lang('Customer')),
        'contact'  => array('heading' => lang('Contact')),
        'service'  => array('heading' => (lang(array('string' => 'Service (booked)', 'if_known' => true)) ?? lang('Service'))),
        'staff'    => array('heading' => lang('Staff')),
    );
}

/**
 * One booking of the list view, as pg_list_table_printed() takes a row:
 * the time opens the booking and sorts by its Unix time, the status by its
 * label.
 *
 * @param array  $row     pg_booking_agenda_rows()'s booking
 * @param array  $staff   pg_booking_agenda_staff()'s answer
 * @param string $deposit the booking's deposit badge, HTML ('' for none)
 * @return array array('id', 'cells')
 */
function pg_booking_agenda_list_row(array $row, array $staff, $deposit = '')
{
    $id = (int) $row['id'];
    $who = pg_booking_agenda_staff_label($staff, (int) $row['staff_id']);
    $email = pg_privacy_shown_address($row['email'], 'words');
    $phone = (string) $row['phone'];
    $contact = h($email) . ((($email !== '') && ($phone !== '')) ? '<br>' : '') . pg_phone_call_link($phone);
    $badges = pg_booking_agenda_status_badges();
    $status = isset($badges[$row['status']]) ? $badges[$row['status']][0] : (string) $row['status'];

    return array('id' => $id, 'cells' => array(
        'time'     => pg_list_cell('<a href="edit_booking.php?id=' . $id . '" class="pg-link-body-emphasis" data-pg-open>' . h(pg_booking_agenda_time($row['start_at'], true)) . '</a>', 'align-middle text-nowrap', array('data-pg-sort-value' => (string) (int) $row['start_at'])),
        'status'   => pg_list_cell(pg_booking_agenda_badge($row['status']) . $deposit, 'align-middle', array('data-pg-sort-value' => $status)),
        'customer' => pg_list_cell(h($row['name']), 'align-middle text-wrap text-break'),
        'contact'  => pg_list_cell($contact, 'align-middle small text-wrap text-break'),
        'service'  => pg_list_cell(h((string) $row['service_name']), 'align-middle'),
        'staff'    => pg_list_cell(h($who), 'align-middle'),
    ));
}

/**
 * The customer card of a booking: the contact with the booking's e-mail
 * address, of several the person it names (pg_contact_of_person()), else the
 * one a contact with that address was merged into, else the
 * linked account's contact, else, for a booking without an address, the one
 * with its phone number and name; 0 when there is none.
 *
 * @param array $booking
 * @return int contact id
 */
function pg_booking_agenda_contact_id($booking)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_of_person.php');

    $id = pg_contact_of_person($booking['email'] ?? '', $booking['name'] ?? '', (int) ($booking['user_id'] ?? 0));

    if (($id === 0) && (trim((string) ($booking['email'] ?? '')) !== '')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_booking_addresses.php');

        $id = pg_contact_booking_merged_ids(array($booking))[0] ?? 0;
    }

    if ($id > 0) {
        return $id;
    }

    if ((int) ($booking['user_id'] ?? 0) > 0) {
        return (int) db_value("SELECT user_contact FROM user WHERE user_id = '" . (int) $booking['user_id'] . "'");
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_phone_person.php');

    return pg_booking_phone_contact_id($booking);
}

/**
 * The weekday name of a day, 'Monday' to 'Sunday' in the panel language.
 *
 * @param string $day 'YYYY-MM-DD'
 * @return string
 */
function pg_booking_agenda_weekday($day)
{
    $names = array(lang('Sunday'), lang('Monday'), lang('Tuesday'), lang('Wednesday'), lang('Thursday'), lang('Friday'), lang('Saturday'));

    return $names[(int) date('w', strtotime($day . ' 12:00:00'))];
}

/**
 * The address of the agenda with its view, date, staff member and status
 * chips, any of them replaced.
 *
 * @param array $state   view, date, staff, status
 * @param array $changes
 * @return string
 */
function pg_booking_agenda_link($state, $changes = array())
{
    $query = array_merge($state, $changes);
    $query = array_filter($query, function ($value) {
        return ($value !== '') && ($value !== 0) && ($value !== array()) && ($value !== null);
    });

    return 'view_bookings.php' . ($query ? '?' . http_build_query($query) : '');
}

/**
 * The slot columns a status change writes beside the status. Pure. A cancel
 * frees the slot (slot_at NULL) and ends a hold's time. A request confirmed
 * takes its slot again (slot_at = start_at): a deposit paid after its hold
 * ran out and found the time taken leaves a request without a slot, and
 * confirmed without one, nothing kept another booking off its start. On a
 * request that has its slot the write changes nothing. A booking done before
 * its end frees its slot only when asked to.
 *
 * @param string $from      the status read
 * @param string $to        the status written
 * @param bool   $free_rest whether a booking marked done gives its remaining
 *                          time back
 * @return string SQL, '' or starting with ", "
 */
function pg_booking_agenda_status_sets($from, $to, $free_rest = false)
{
    if (($to === 'cancelled') && ($from !== 'cancelled')) {
        return ', slot_at = NULL, hold_until = 0';
    }

    if ($free_rest && ($to === 'done') && ($from !== 'done')) {
        return ', slot_at = NULL';
    }

    return (($from === 'requested') && ($to === 'confirmed')) ? ', slot_at = start_at' : '';
}

/**
 * The switch that gives back the remaining time of a booking marked done
 * before its end.
 *
 * @param array $booking with end_at
 * @param int   $now
 * @param bool  $on
 * @return string HTML
 */
function pg_booking_free_rest_html($booking, $now, $on)
{
    $end = (int) $booking['end_at'];
    $until = pg_booking_agenda_time($end, date('Y-m-d', $end) !== date('Y-m-d', (int) $now));

    // An unchecked box posts nothing; the hidden field says the switch was there.
    return '<input type="hidden" name="free_rest_shown" value="1"><div class="pg-card-inner mt-5"><div class="pg-card-inner-row">
            <span class="pg-icon-tile pg-tone-green" aria-hidden="true"><i class="bi bi-calendar-check"></i></span>
            <div class="flex-grow-1 min-w-0">
                <label class="pg-list-row-title d-block" for="free_rest">' . h(lang('Free the remaining time')) . '</label>
                <div class="pg-text-meta" id="free_rest_line">' . h(lang(array('string' => 'The time until {var:1} can be booked again. Switched off, it stays taken.', 'vars' => array($until)))) . '</div>
            </div>
            <input type="checkbox" class="pg-switch" id="free_rest" name="free_rest" value="1" aria-describedby="free_rest_line"' . ($on ? ' checked' : '') . '>
        </div></div>';
}

/**
 * Whether the staff member of a request without its slot (a deposit paid
 * after its hold ran out) has its time free, for as long as it was booked:
 * the unique key refuses the same start alone, not a booking that began
 * before it or begins within it. Another request without a slot holds no
 * time. Asked under the staff member's lock.
 *
 * @param array $booking id, service_id, staff_id, start_at, end_at
 * @param int   $now
 * @return bool true for a booking no staff member takes: its rooms say it
 */
function pg_booking_agenda_time_clear($booking, $now)
{
    if ((int) $booking['staff_id'] <= 0) {
        return true;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resources.php');
    $service = (array) db_item("SELECT length_minutes, buffer_before, buffer_after FROM booking_services WHERE id = '" . (int) $booking['service_id'] . "'");
    $service = pg_booking_service_as_booked($service + array('length_minutes' => 0, 'buffer_before' => 0, 'buffer_after' => 0), $booking);
    $rows = array_filter(pg_booking_rows_near($booking['staff_id'], $booking['start_at'], $booking['end_at'], $service, $booking['id']), function ($row) {
        return ($row['status'] !== 'requested') || ($row['slot_at'] !== null);
    });

    return !pg_booking_overlaps((int) $booking['start_at'], $service, pg_booking_busy_from_rows($rows, $now));
}

/**
 * Writes a booking's status, customer details and notes as one UPDATE that
 * names the status it moves from, so a booking changed meanwhile (by another
 * screen or the API) is not overwritten. A cancel frees the slot in the same
 * UPDATE (slot_at NULL); a confirmed request takes it again
 * (pg_booking_agenda_status_sets()), refused with 1062 when another booking
 * sits on the start. A hold becoming a request or a confirmed booking goes
 * through pg_booking_confirm() instead, which stores the manage token. A
 * booking handed to another customer (pg_booking_customer_replaced()) gets a
 * link of its own in the same UPDATE and leaves the account of the one before.
 * A request that has no slot (a deposit paid after its hold ran out) has no
 * room or device either: confirmed, it takes them again with the slot, or is
 * refused like a start that is taken; so it is where another booking of its
 * staff member overlaps it (pg_booking_agenda_time_clear()). Why a write was refused is
 * pg_booking_agenda_write_errno().
 *
 * @param array  $booking  the bookings row read before
 * @param string $status   the status it moves to (or keeps)
 * @param array  $customer pg_booking_customer()'s answer
 * @param int    $now
 * @param array  $rooms    another room or device chosen for a need, need group
 *                         => id; written with the rest or not at all, and only
 *                         while the booking is as it was read
 * @param bool   $free_rest a booking marked done before its end gives its
 *                          remaining time back; without effect on another move
 * @return bool false when the query failed or the row was changed meanwhile
 */
function pg_booking_agenda_status_write($booking, $status, $customer, $now, $rooms = array(), $free_rest = false)
{
    $sets = pg_booking_agenda_status_sets((string) $booking['status'], (string) $status, $free_rest && pg_booking_rest_can_be_freed($booking, $status, $now));
    $values = array((string) $status, $customer['name'], $customer['email'], $customer['phone'], $customer['notes'], (int) $now);

    $replaced = pg_booking_customer_replaced($booking, $customer);

    if ($replaced) {
        $sets .= ', user_id = 0';

        if ((string) ($booking['manage_token'] ?? '') !== '') {
            $sets .= ', manage_token = ?';
            $values[] = pg_booking_manage_stored($customer + $booking, pg_booking_key());
        }
    }

    $write = function ($and, $lane = '') use ($booking, $sets, $values) {
        $result = db_q(
            "UPDATE bookings
            SET status = ?, name = ?, email = ?, phone = ?, notes = ?, updated_at = ?" . $sets . $lane . "
            WHERE id = ? AND status = ?" . $and,
            array_merge($values, array((int) $booking['id'], (string) $booking['status'])));
        $answer = pg_booking_insert_answer($result, mysqli_errno(db::$con));

        return (($answer === 'ok') && (mysqli_affected_rows(db::$con) !== 1)) ? 'changed' : $answer;
    };

    $takes_slot = ((string) $status === 'confirmed') && ((string) $booking['status'] === 'requested') && !isset($booking['slot_at']);
    $locked = $takes_slot && pg_booking_staff_lock($booking['staff_id']);

    if ($takes_slot && !$locked) {
        $answer = 'error';
    } elseif ($takes_slot && !pg_booking_agenda_time_clear($booking, $now)) {
        $answer = 'taken';
    } elseif ($rooms) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resource_take.php');
        $answer = pg_booking_resource_own_write($booking['id'], $now, false, function ($lane = '') use ($write, $booking) {
            return $write(' AND updated_at = ' . (int) $booking['updated_at'], $lane);
        }, $rooms);
    } elseif ($takes_slot) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resources.php');
        $answer = pg_booking_row_write($booking['id'], $write, function ($write) use ($booking, $now) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resource_take.php');
            return pg_booking_resource_own_write($booking['id'], $now, false, $write);
        });
    } else {
        $answer = $write('');
    }

    pg_booking_agenda_write_errno($answer);

    if ($locked) {
        pg_booking_staff_unlock($booking['staff_id']);
    }

    $written = ($answer === 'ok');

    // What still waits is addressed to the customer before, and would be
    // written again from the booking as it is now.
    if ($written && $replaced) {
        pg_booking_messages_withdraw((int) $booking['id'], 'cancelled');
    }

    return $written;
}

/**
 * The error number of the last refused write of a booking's status, for
 * pg_booking_agenda_write_error(): the locks given back after the write leave
 * none on the connection. A room or device that is not free counts as the
 * start does (1062).
 *
 * @param string|null $answer what a write answered, to be kept; null to read
 * @return int
 */
function pg_booking_agenda_write_errno($answer = null)
{
    static $errno = 0;

    if ($answer !== null) {
        $errno = ($answer === 'taken') ? 1062 : (($answer === 'error') ? max(1, (int) mysqli_errno(db::$con)) : 0);
    }

    return $errno;
}

/**
 * Whether a posted booking form was drawn from an older state of the row
 * (pure): the form carries the updated_at it was drawn from. A second press
 * of Save, or a form drawn before another screen or the API changed the
 * booking, would otherwise write its old notes over what was written since,
 * such as the cancel reason the first save kept. A form drawn without the
 * field (no value) is not refused.
 *
 * @param mixed $posted  the posted updated_at
 * @param array $booking the bookings row read now
 * @return bool
 */
function pg_booking_agenda_form_stale($posted, $booking)
{
    if (($posted === null) || ($posted === '')) {
        return false;
    }

    if (!is_string($posted) && !is_int($posted)) {
        return true;
    }

    return !ctype_digit((string) $posted) || ((int) $posted !== (int) ($booking['updated_at'] ?? 0));
}

/**
 * The message of a refused status write (pure): another booking on the start
 * (1062, a request without its slot confirmed), a failed query (any other
 * error number), or no row matched because the booking was changed meanwhile.
 *
 * @param int $errno pg_booking_agenda_write_errno() after the write
 * @return string
 */
function pg_booking_agenda_write_error($errno)
{
    $errno = (int) $errno;

    if ($errno === 1062) {
        return lang('Another booking has this time. Move or cancel it before confirming this one.');
    }

    return ($errno !== 0) ? lang('The booking could not be saved.') : lang('The booking was changed meanwhile. Check it and save again.');
}

/**
 * The statuses a booking may move to now: pg_booking_agenda_moves(), but a
 * visitor's hold that has run out can only be cancelled (its slot is no
 * longer held for anyone), and No-show and Done wait for the start
 * (pg_booking_agenda_move_wait()). The one check of the agenda, the Site API
 * and the MCP tools built on it.
 *
 * @param array $booking with status, hold_until and start_at
 * @param int   $now
 * @return string[]
 */
function pg_booking_agenda_moves_now($booking, $now)
{
    $moves = pg_booking_agenda_moves((string) $booking['status']);

    if (pg_booking_slot_holder($booking, $now) === 'expired') {
        return array_values(array_intersect($moves, array('cancelled')));
    }

    $open = array();

    foreach ($moves as $to) {
        if (pg_booking_agenda_move_wait($booking, $to, $now) === '') {
            $open[] = $to;
        }
    }

    return $open;
}

/**
 * Why a move must wait (pure): a booking is marked No-show or Done only from
 * its start, so booking.completed is never announced before it. Times are
 * unix instants of the booking's own moment (stored in UTC, drawn in the
 * site's zone), so the server's zone and a clock change play no part.
 *
 * @param array  $booking with start_at
 * @param string $to
 * @param int    $now
 * @return string the reason, '' when the move need not wait
 */
function pg_booking_agenda_move_wait($booking, $to, $now)
{
    if (in_array((string) $to, array('no_show', 'done'), true) && ((int) $now < (int) ($booking['start_at'] ?? 0))) {
        return lang('No-show and Done can be marked once the booking has started.');
    }

    return '';
}

/**
 * The moves the booking's status allows but that must wait (pure), with
 * their reason: the edit screen draws them disabled.
 *
 * @param array $booking with status, hold_until and start_at
 * @param int   $now
 * @return array status => reason
 */
function pg_booking_agenda_moves_waiting($booking, $now)
{
    $waiting = array();

    if (pg_booking_slot_holder($booking, $now) === 'expired') {
        return $waiting;
    }

    foreach (pg_booking_agenda_moves((string) $booking['status']) as $to) {
        $reason = pg_booking_agenda_move_wait($booking, $to, $now);

        if ($reason !== '') {
            $waiting[$to] = $reason;
        }
    }

    return $waiting;
}

/**
 * Whether cancelling a booking now tells the customer (pure): until its end
 * it does; a booking already over is cancelled only to correct the record,
 * and no cancellation mail or text goes out. booking.cancelled is announced
 * either way.
 *
 * @param array $booking with end_at
 * @param int   $now
 * @return bool
 */
function pg_booking_cancel_tells_customer($booking, $now)
{
    return (int) $now < (int) ($booking['end_at'] ?? 0);
}

/**
 * Announces a status move written by the agenda or the API: the event of
 * pg_booking_status_event(), and the customer's message unless a cancel
 * comes after the booking's end (pg_booking_cancel_tells_customer()).
 *
 * @param array  $booking the row before the move
 * @param string $to
 * @param int    $now
 * @param array  $order   about the unpaid deposit order a cancel ends
 *                        (pg_booking_changed())
 * @return string the event announced, '' for none
 */
function pg_booking_agenda_move_announce($booking, $to, $now, $order = array())
{
    $event = pg_booking_status_event((string) $booking['status'], (string) $to);

    if ($event !== '') {
        pg_booking_changed((int) $booking['id'], $event, ($event !== 'cancelled') || pg_booking_cancel_tells_customer($booking, $now), array(), $order);
    }

    return $event;
}

// Bookings one read of a member's calendar takes: a month of some forty a day.
// Below WS_CALENDAR_FEED_LIMIT, so the written calendar keeps room for tasks.
define('PG_BOOKING_CALENDAR_READ', 1500);

/**
 * A staff member's confirmed bookings between two moments, as their
 * Workspace calendar shows them: the Work Calendar, Today and the calendar
 * written to their Google or Outlook account all read them here. The
 * booking row is the one source of a booking's time; no copy is written to
 * ws_events.
 *
 * @param int $user_id the panel user the staff row belongs to
 * @param int $from    unix
 * @param int $until   unix
 * @return array[] pg_booking_calendar_item_rows()'s rows
 */
function pg_booking_calendar_items($user_id, $from, $until)
{
    if (((int) $user_id <= 0) || !pg_booking_ready()) {
        return array();
    }

    $rows = db_items(
        "SELECT bookings.id, bookings.name, bookings.start_at, bookings.end_at, booking_services.name AS service_name
        FROM bookings
        INNER JOIN booking_staff ON booking_staff.id = bookings.staff_id
        LEFT JOIN booking_services ON booking_services.id = bookings.service_id
        WHERE booking_staff.user_id = '" . (int) $user_id . "'
            AND bookings.status = 'confirmed'
            AND bookings.start_at < '" . (int) $until . "'
            AND bookings.end_at > '" . (int) $from . "'
        " . pg_booking_calendar_nearest_sql(time()));

    return pg_booking_calendar_item_rows(pg_booking_calendar_by_time((array) $rows));
}

/**
 * Which bookings a member's calendar keeps when it cannot read them all: those
 * not over yet, the nearest first, then the latest of the past. Read from the
 * oldest, a busy member's past days would push out the days ahead, and the
 * calendar written to Google or Outlook would lose them. Pure.
 *
 * @param int $now
 * @return string the query's ORDER BY and LIMIT
 */
function pg_booking_calendar_nearest_sql($now)
{
    return "ORDER BY (bookings.end_at <= '" . (int) $now . "'), ABS(CAST(bookings.start_at AS SIGNED) - " . (int) $now . "), bookings.id LIMIT " . PG_BOOKING_CALENDAR_READ;
}

/**
 * The same rows as a calendar lists them: by time, then by id. Pure.
 *
 * @param array[] $rows id, start_at
 * @return array[]
 */
function pg_booking_calendar_by_time($rows)
{
    usort($rows, function ($a, $b) {
        return array((int) $a['start_at'], (int) $a['id']) <=> array((int) $b['start_at'], (int) $b['id']);
    });

    return $rows;
}

/**
 * The calendar's shape of booking rows: the title is the service and the
 * customer, the address opens the booking on the agenda.
 *
 * @param array[] $rows id, name, start_at, end_at, service_name
 * @return array[] id, starts_at, ends_at, title, service, customer, url
 */
function pg_booking_calendar_item_rows($rows)
{
    $items = array();

    foreach ($rows as $row) {
        $start = (int) $row['start_at'];
        $end = max($start, (int) $row['end_at']);
        $service = trim((string) ($row['service_name'] ?? ''));
        $customer = trim((string) ($row['name'] ?? ''));

        $items[] = array(
            'id'        => (int) $row['id'],
            'starts_at' => $start,
            'ends_at'   => $end,
            'title'     => implode(' · ', array_filter(array($service, $customer), 'strlen')) ?: lang('Booking'),
            'service'   => $service,
            'customer'  => $customer,
            'url'       => 'edit_booking.php?id=' . (int) $row['id'],
        );
    }

    return $items;
}

/**
 * Tells a staff member that the move, or the delete, of a booking in their
 * own Google or Outlook calendar was not kept: a booking's time changes only
 * on the agenda and the manage page, and the event is written back. One bell
 * line aimed at the person, naming the booking by its id.
 *
 * @param int   $user_id
 * @param array $item    pg_booking_calendar_item_rows()'s row
 * @param bool  $deleted the event was deleted there, not moved
 */
function pg_booking_calendar_refused($user_id, $item, $deleted = false)
{
    include_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

    if (((int) $user_id <= 0) || !pg_notification_targets_available()) {
        return;
    }

    $title = $deleted
        ? lang(array('string' => 'Booking #{var:1} was deleted in your calendar and written back: it still stands', 'vars' => (int) $item['id']))
        : lang(array('string' => 'The move of booking #{var:1} in your calendar was not kept', 'vars' => (int) $item['id']));

    db_q("INSERT INTO notifications (action, type, title, target_user_id, reference_id, user, readed, timestamp)
        VALUES ('booking_refused', 'info', ?, ?, ?, '', '0', UNIX_TIMESTAMP())",
        array(mb_substr($title, 0, 250), (int) $user_id, (int) $item['id']));
}
