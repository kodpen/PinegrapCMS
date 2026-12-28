<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The shop moves one booking: to another staff member who gives its
 * service, to another day or time, or both ("Move or hand over" on
 * edit_booking.php). The booking keeps its id, status, customer, notes,
 * source, deposit order and paid mark. The customer's own move is in
 * includes/fn/booking_manage.php.
 *
 * The free times are the agenda's (pg_booking_agenda_free_slots()): the
 * visitors' lead time and horizon do not hold staff. The booking's own time
 * is not counted busy.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

/**
 * Whether a booking may still be moved (pure): requested or confirmed, not
 * started, and its service is still there to give the new time its length.
 *
 * @param array      $booking a bookings row
 * @param array|null $service the booking's booking_services row
 * @param int        $now
 * @return bool
 */
function pg_booking_move_open($booking, $service, $now)
{
    return in_array((string) ($booking['status'] ?? ''), array('requested', 'confirmed'), true)
        && ((int) $now < (int) ($booking['start_at'] ?? 0))
        && is_array($service)
        && ((int) ($service['length_minutes'] ?? 0) > 0);
}

/**
 * The staff members a booking may go to (pure): those who take bookings and
 * give its service, the present one first. A viewer who sees only their own
 * bookings gets themselves alone, so they hand none over; a present member
 * who takes no bookings any more is not among them, so their booking moves
 * only together with a hand-over. A service no staff member takes has the
 * stand-in 0 (pg_booking_agenda_takers()), after the member of a booking made
 * before that.
 *
 * @param array      $staff   pg_booking_agenda_staff()
 * @param array      $booking a bookings row
 * @param int|null   $scope   pg_booking_agenda_user_scope()'s answer (not false)
 * @param array|null $service the booking's booking_services row
 * @return array id => row
 */
function pg_booking_move_targets($staff, $booking, $scope, $service)
{
    if (pg_booking_unstaffed($service)) {
        return array_intersect_key(pg_booking_offered_staff($staff, $scope), array((int) $booking['staff_id'] => true))
            + pg_booking_agenda_takers($service, array(), $scope);
    }

    $targets = array();

    foreach (pg_booking_offered_staff($staff, $scope) as $id => $member) {
        if (in_array((int) $booking['service_id'], (array) ($member['service_ids'] ?? array()), true)) {
            $targets[(int) $id] = $member;
        }
    }

    $present = (int) $booking['staff_id'];

    return isset($targets[$present]) ? array($present => $targets[$present]) + $targets : $targets;
}

/**
 * The staff member the step shows (pure): the one asked for, else the
 * present one, else the only one there is; null when one must be chosen.
 *
 * @param int|null $asked   null for none
 * @param array    $targets pg_booking_move_targets()
 * @param int      $present bookings.staff_id
 * @return int|null
 */
function pg_booking_move_target($asked, $targets, $present)
{
    foreach (array($asked, $present) as $id) {
        if (($id !== null) && isset($targets[(int) $id])) {
            return (int) $id;
        }
    }

    return (count($targets) === 1) ? (int) key($targets) : null;
}

/**
 * Whether a booking stands with a member who takes no bookings any more
 * (pure): switched off for bookings, their panel account off or deleted, or
 * taken off the staff list. The edit screen asks to hand it over. A booking
 * no staff member takes has none to be gone.
 *
 * @param array $staff    pg_booking_agenda_staff()
 * @param int   $staff_id bookings.staff_id
 * @return bool
 */
function pg_booking_move_member_gone($staff, $staff_id)
{
    $offered = pg_booking_offered_staff($staff, null);

    return ((int) $staff_id > 0) && !isset($offered[(int) $staff_id]);
}

/**
 * The starts a booking may move to out of a member's free ones (pure): its
 * own start with its own member is no move.
 *
 * @param int[] $starts
 * @param array $booking  a bookings row
 * @param int   $staff_id the member the starts belong to
 * @return int[]
 */
function pg_booking_move_other_starts($starts, $booking, $staff_id)
{
    if ((int) $staff_id !== (int) $booking['staff_id']) {
        return array_values((array) $starts);
    }

    return array_values(array_diff((array) $starts, array((int) $booking['start_at'])));
}

/**
 * The free starts of a day a booking may move to with a staff member. Its
 * own time is asked for too, so a colleague whose hours start at another
 * minute can take it over without moving the customer.
 *
 * @param array  $booking a bookings row
 * @param array  $service its booking_services row
 * @param array  $member  pg_booking_agenda_staff()'s row
 * @param string $day     'YYYY-MM-DD'
 * @param int    $now
 * @return int[]
 */
function pg_booking_move_slots($booking, $service, $member, $day, $now)
{
    return pg_booking_move_other_starts(
        pg_booking_agenda_free_slots($service, $member, $day, $now, (int) $booking['id'], array((int) $booking['start_at'])),
        $booking,
        (int) $member['id']);
}

/**
 * Why a chosen move is refused before it is written (pure).
 *
 * @param array      $booking a bookings row
 * @param array|null $service its booking_services row
 * @param array      $targets pg_booking_move_targets()
 * @param array      $choice  staff_id, start_at
 * @param int[]      $starts  pg_booking_move_slots() of the chosen member and day
 * @param int        $now
 * @return string closed, staff, time, taken, or '' when nothing stands in the way
 */
function pg_booking_move_refusal($booking, $service, $targets, $choice, $starts, $now)
{
    if (!pg_booking_move_open($booking, $service, $now)) {
        return 'closed';
    }

    if (!isset($targets[(int) ($choice['staff_id'] ?? 0)])) {
        return 'staff';
    }

    if ((int) ($choice['start_at'] ?? 0) <= 0) {
        return 'time';
    }

    return in_array((int) $choice['start_at'], (array) $starts, true) ? '' : 'taken';
}

/**
 * What the screen says to an answer of pg_booking_move() (pure but for
 * lang()).
 *
 * @param string $answer
 * @return string
 */
function pg_booking_move_answer_text($answer)
{
    $texts = array(
        'ok'      => lang('The booking was moved.'),
        'closed'  => lang('This booking can no longer be moved.'),
        'staff'   => lang('Choose a staff member'),
        'time'    => lang('Choose a time'),
        'taken'   => lang('This time has just been taken. Choose another one.'),
        'changed' => lang('The booking was changed meanwhile. Check it and save again.'),
    );

    return $texts[(string) $answer] ?? lang('The booking could not be saved.');
}

/**
 * The staff members whose locks a move holds, in the order they are taken
 * (pure): the lower id first, so two moves between the same two members
 * never wait for each other.
 *
 * @param int $from
 * @param int $to
 * @return int[]
 */
function pg_booking_move_lock_order($from, $to)
{
    $ids = array_values(array_unique(array((int) $from, (int) $to)));
    sort($ids);

    return $ids;
}

/**
 * Writes the move under the locks of both staff members: the overlap check
 * without the booking's own row, then one UPDATE that names the status, the
 * start and the member it was read with. The customer's link is not touched:
 * it opens the booking until its new end. The booking keeps its room or
 * device where that is free at the new time, else another of the same need is
 * taken; with none free the move is refused, as an overlap is.
 *
 * @param array $booking  the bookings row read before
 * @param array $service  its booking_services row
 * @param int   $staff_id
 * @param int   $start
 * @param int   $now
 * @return string ok, taken, changed or error
 */
function pg_booking_move_write($booking, $service, $staff_id, $start, $now)
{
    $id = (int) $booking['id'];
    $staff_id = (int) $staff_id;
    $start = (int) $start;
    $end = pg_booking_end_at($start, $service['length_minutes']);
    $held = array();
    $answer = '';

    foreach (pg_booking_move_lock_order($booking['staff_id'], $staff_id) as $member_id) {
        if (!pg_booking_staff_lock($member_id)) {
            $answer = 'error';
            break;
        }

        $held[] = $member_id;
    }

    // Without a staff member the rooms and devices alone say whether it is free.
    if (($answer === '') && ($staff_id > 0)) {
        pg_booking_clear_expired_hold($staff_id, $start, $now);

        if (pg_booking_overlaps($start, $service, pg_booking_busy_from_rows(pg_booking_rows_near($staff_id, $start, $end, $service, $id), $now))) {
            $answer = 'taken';
        }
    }

    if ($answer === '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resources.php');

        $answer = pg_booking_row_write($id, function ($and, $lane = '') use ($booking, $staff_id, $id, $start, $end, $now) {
            if (($staff_id > 0) && ((int) $booking['staff_id'] <= 0)) {
                $lane = ', lane = 0';
            }

            $result = db_q(
                "UPDATE bookings SET staff_id = ?, start_at = ?, end_at = ?, slot_at = ?, updated_at = ?" . $lane . "
                WHERE id = ? AND status = ? AND start_at = ? AND staff_id = ?" . $and,
                array($staff_id, $start, $end, $start, (int) $now,
                    $id, (string) $booking['status'], (int) $booking['start_at'], (int) $booking['staff_id']));
            $answer = pg_booking_insert_answer($result, mysqli_errno(db::$con));

            return (($answer === 'ok') && (mysqli_affected_rows(db::$con) !== 1)) ? 'changed' : $answer;
        }, function ($write) use ($booking, $service, $staff_id, $start, $id, $now) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resource_take.php');
            return pg_booking_resource_write(pg_booking_resource_claim($booking['service_id'], $service, $start, $id, $now), $staff_id, $write);
        });
    }

    foreach (array_reverse($held) as $member_id) {
        pg_booking_staff_unlock($member_id);
    }

    return $answer;
}

/**
 * Moves a booking to a staff member and a start: the checks, the write, the
 * audit trail line, then booking.rescheduled with the customer's mail and
 * text. Without $tell the event is still announced, but the customer is sent
 * nothing.
 *
 * @param array      $booking the bookings row read before
 * @param array|null $service its booking_services row
 * @param array      $targets pg_booking_move_targets() for the viewer
 * @param array      $choice  staff_id, day ('YYYY-MM-DD'), start_at
 * @param int        $now
 * @param bool       $tell
 * @param string     $by      the user name the Site Log line carries where
 *                            nobody is signed in (the API); '' for the one who is
 * @return string ok, closed, staff, time, taken, changed or error
 */
function pg_booking_move($booking, $service, $targets, $choice, $now, $tell = true, $by = '')
{
    $staff_id = (int) ($choice['staff_id'] ?? 0);
    $starts = (isset($targets[$staff_id]) && pg_booking_move_open($booking, $service, $now))
        ? pg_booking_move_slots($booking, $service, $targets[$staff_id], (string) ($choice['day'] ?? ''), $now)
        : array();
    $answer = pg_booking_move_refusal($booking, $service, $targets, $choice, $starts, $now);

    if ($answer !== '') {
        return $answer;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda_rooms.php');
    $booking = pg_booking_agenda_with_rooms($booking);
    $answer = pg_booking_move_write($booking, $service, $staff_id, (int) $choice['start_at'], $now);

    if ($answer !== 'ok') {
        return $answer;
    }

    $id = (int) $booking['id'];

    pg_booking_agenda_audit('update', $id, $booking, pg_booking_agenda_with_rooms((array) db_item("SELECT *" . pg_booking_row_took_sql() . " FROM bookings WHERE id = '" . $id . "'")));
    log_activity(pg_log_lang(array('string' => 'booking #{var:1} was moved', 'vars' => array($id))), (string) $by);
    pg_booking_changed($id, 'rescheduled', (bool) $tell, $booking);

    return 'ok';
}

/**
 * The warning of a hand-over that leaves the customer without a meeting
 * address: a booking made through a meeting link shows its staff member's
 * (pg_booking_message_meeting_url()), and the colleague has none. Pure but
 * for lang().
 *
 * @param string $from the present member's address, '' for none or a booking
 *                     made another way
 * @param string $to   the colleague's
 * @param string $name the colleague
 * @return string plain text, '' when nothing is lost
 */
function pg_booking_move_meeting_text($from, $to, $name)
{
    return (((string) $from === '') || ((string) $to !== ''))
        ? ''
        : lang(array('string' => '{var:1} has no meeting address, so the customer is left without one: it is taken off their booking page and their messages. Ask {var:1} to add it on the My meeting link screen.', 'vars' => array($name)));
}

/**
 * That warning for a booking and the member it may go to.
 *
 * @param array $booking  a bookings row
 * @param array $staff    pg_booking_agenda_staff()
 * @param int   $staff_id the member it would go to
 * @return string
 */
function pg_booking_move_meeting_warning($booking, $staff, $staff_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_links.php');

    if (((string) ($booking['source'] ?? '') !== PG_BOOKING_LINK_SOURCE) || ((int) $staff_id === (int) $booking['staff_id']) || !isset($staff[(int) $staff_id])) {
        return '';
    }

    return pg_booking_move_meeting_text(
        pg_booking_link_meeting_url((int) ($staff[(int) $booking['staff_id']]['user_id'] ?? 0)),
        pg_booking_link_meeting_url((int) $staff[(int) $staff_id]['user_id']),
        (string) $staff[(int) $staff_id]['name']);
}

/**
 * The address of a booking's "Move or hand over" step, with the choices
 * made so far (pure).
 *
 * @param int   $id
 * @param array $choice staff_id, date, start_at, quiet; empty ones are left
 *                      out, but staff_id 0 names no staff member
 * @return string
 */
function pg_booking_move_url($id, $choice = array())
{
    return 'edit_booking.php?' . http_build_query(array('id' => (int) $id, 'move' => 1) + array_filter((array) $choice, function ($value, $name) {
        return $value || (($name === 'staff_id') && ($value === 0));
    }, ARRAY_FILTER_USE_BOTH));
}

/**
 * The step itself (pure but for lang()): the booking as it stands, the
 * choice of staff member and day (a GET form: each change draws the free
 * times again), then the times, the customer's tick and the buttons.
 *
 * @param array $view told (pg_booking_message_ahead_text()), messages (the
 *                    link beside it, HTML), id, updated_at, service, customer, time, staff (the
 *                    booking now), present, scoped, targets, target (null for none), day,
 *                    starts (null while no member is chosen), minutes (the service's length),
 *                    start (the time picked before), tell, token (the form
 *                    token's field), rooms (the names of what the booking has
 *                    taken), takes (pg_booking_agenda_takes()), warning
 *                    (pg_booking_move_meeting_warning())
 * @return string
 */
function pg_booking_move_step_html($view)
{
    $target = $view['target'];
    $back = 'edit_booking.php?id=' . (int) $view['id'];
    $cancel = '<a class="pg-button pg-button-quiet" href="' . h($back) . '">' . h(lang('Cancel')) . '</a>';

    $facts = '
            <div class="pg-card-inner mb-5">
                <div class="pg-card-inner-row">
                    <span class="pg-icon-tile" aria-hidden="true"><span class="bi bi-calendar-check"></span></span>
                    <div class="flex-grow-1 min-w-0">
                        <strong class="pg-list-row-title d-block text-wrap text-break">' . h(implode(' · ', array_filter(array($view['service'], $view['customer']), 'strlen'))) . '</strong>
                        <div class="pg-text-meta text-break">' . h(lang(array('string' => 'Now: {var:1}, {var:2}', 'vars' => array($view['time'], $view['staff'])))) . '</div>' . ((($view['rooms'] ?? '') !== '') ? '
                        <div class="pg-text-meta text-break">' . h(lang('Room or device') . ': ' . $view['rooms']) . '</div>' : '') . '
                    </div>
                </div>
            </div>';

    if (!$view['targets']) {
        return '<section class="card mb-7"><div class="card-body">' . $facts
            . '<p class="pg-text-2 mb-5">' . h(lang('No staff member who takes bookings gives this service.')) . '</p>' . $cancel . '</div></section>';
    }

    if ($view['scoped'] || (((int) $view['present'] === 0) && (array_keys($view['targets']) === array(0)))) {
        $staff_field = '<div class="pg-field-label">' . h(lang('Staff member')) . '</div><div class="pg-text-2">' . h($view['targets'][$target]['name'] ?? '') . '</div>';
    } else {
        $options = ($target === null) ? '<option value="">' . h(lang('Choose a staff member')) . '</option>' : '';

        foreach ($view['targets'] as $id => $member) {
            $name = ((int) $id === (int) $view['present'])
                ? lang(array('string' => '{var:1} (now)', 'vars' => array($member['name'])))
                : $member['name'];
            $options .= '<option value="' . (int) $id . '"' . (((int) $id === $target) ? ' selected' : '') . '>' . h($name) . '</option>';
        }

        $staff_field = '<label class="pg-field-label" for="move_staff">' . h(lang('Staff member')) . '</label>'
            . '<select class="pg-input" id="move_staff" name="staff_id" data-pg-combobox>' . $options . '</select>';
    }

    $choice = '
            <form action="edit_booking.php" method="get" id="booking_move_choice" class="mb-5">
                <input type="hidden" name="id" value="' . (int) $view['id'] . '">
                <input type="hidden" name="move" value="1">
                <input type="hidden" name="quiet" value="' . ($view['tell'] ? '' : '1') . '">
                <div class="row gy-5">
                    <div class="col-12 md:col-6">' . $staff_field . '</div>
                    <div class="col-12 md:col-6"><label class="pg-field-label" for="move_date">' . h(lang('Day')) . '</label><input type="date" class="pg-input" id="move_date" name="date" value="' . h($view['day']) . '" autocomplete="off" data-pg-date></div>
                </div>' . ((($view['warning'] ?? '') !== '') ? '
                <p class="pg-text-2 text-break mt-5 mb-0" role="status"><i class="bi bi-exclamation-triangle fg-warning me-1" aria-hidden="true"></i>' . h($view['warning']) . '</p>' : '') . '
                <noscript><button type="submit" class="pg-button pg-button-quiet mt-5">' . h(lang('Show free times')) . '</button></noscript>
            </form>
            <script>
                document.getElementById("booking_move_choice").addEventListener("change", function (event) {
                    // The staff search box (it has no name) changes as the
                    // operator types; only a pick reloads.
                    if (event.target.closest(".pg-combobox-menu")) {
                        return;
                    }

                    var tell = document.getElementById("move_tell");

                    if (tell) {
                        this.elements.quiet.value = tell.checked ? "" : "1";
                    }

                    this.submit();
                });
            </script>';

    if (!$view['starts']) {
        $times = '<p class="pg-text-2 mb-5">' . h(($view['starts'] === null)
            ? lang('Choose a staff member to see the free times.')
            : lang('No free time on this day. Choose another day.')) . '</p>' . $cancel;
    } else {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda_rooms.php');
        $items = '';

        foreach (pg_booking_agenda_takes_labels(pg_booking_agenda_slot_labels($view['starts'], $view['minutes']), $view['takes'] ?? array(), $view['rooms'] ?? '') as $start => $label) {
            // A long name of a room wraps inside its own item.
            $items .= '<label class="pg-seg-item' . ((($view['takes'][$start] ?? '') !== '') ? ' h-auto max-w-100 text-wrap text-break' : '') . '"><input type="radio" class="visually-hidden" name="start_at" value="' . (int) $start . '" required' . (((int) $start === (int) $view['start']) ? ' checked' : '') . '>'
                . h($label) . '</label>';
        }

        $times = '
            <form action="edit_booking.php" method="post"' . ($view['follow'] ?? '') . '>
                ' . $view['token'] . '
                <input type="hidden" name="id" value="' . (int) $view['id'] . '">
                <input type="hidden" name="move" value="1">
                <input type="hidden" name="updated_at" value="' . (int) $view['updated_at'] . '">
                <input type="hidden" name="staff_id" value="' . (int) $target . '">
                <input type="hidden" name="date" value="' . h($view['day']) . '">
                <div class="pg-field-label" id="move_times_label">' . h(lang('Time')) . '</div>
                <div class="pg-seg pg-seg-wrap mb-5" role="radiogroup" aria-labelledby="move_times_label">' . $items . '</div>
                <div class="d-flex align-items-center gap-3"><input type="checkbox" class="pg-checkbox" id="move_tell" name="tell" value="1"' . ($view['tell'] ? ' checked' : '') . ' aria-describedby="move_tell_help"><label class="pg-text-2" for="move_tell">' . h(lang('Tell the customer')) . '</label></div>
                <div class="pg-field-help mb-5" id="move_tell_help">' . h($view['told']) . $view['messages'] . '</div>
                <div class="d-flex flex-wrap gap-3"><button type="submit" name="submit_move" value="1" class="pg-button pg-button-fill">' . h(lang('Move')) . '</button>' . $cancel . '</div>
            </form>';
    }

    return '<section class="card mb-7"><div class="card-body">' . $facts . $choice . $times . '</div></section>';
}
