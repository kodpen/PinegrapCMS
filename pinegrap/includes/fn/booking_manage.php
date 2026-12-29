<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a customer does with their own booking: the manage page
 * (booking_manage.php), opened from the signed link of the booking's mails
 * without an account, and the bookings section of the my_account widget,
 * whose items open the same page. The customer may cancel, move the booking
 * to another free time of the same service and staff member, and download
 * it as an .ics file.
 *
 * The policy of Settings › Bookings decides: a requested or confirmed
 * booking may be cancelled until cancel_hours before its start, and moved
 * in the same window while reschedule is on. A new time is one the slot
 * engine offers a visitor now (lead time, horizon, step), with the booking
 * itself left out of the busy times; the move is written under the staff
 * member's lock and the unique key refuses a time taken meanwhile.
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
 * What the customer may do with a booking now (pure): cancel and move a
 * requested or confirmed booking until cancel_hours before its start; move
 * only while the policy allows it. A request whose deposit awaits a refund
 * (pg_booking_deposit_view() state 'refund') is never cancelled by the
 * customer: the cancel would turn its badge into "Deposit paid" and the
 * refund owed would leave the staff's agenda. A move keeps the request and
 * its paid deposit, so the refund state stays in sight and the move stays.
 * Once the refund is on the order, the request is the customer's again.
 *
 * @param array $booking with status, start_at, order_id, paid_at,
 *                       deposit_back (pg_booking_deposit_rows())
 * @param array $policy  cancel_hours, reschedule (pg_booking_policy())
 * @param int   $now
 * @return array cancel (bool), reschedule (bool), until (the last moment,
 *               unix), refund (bool: the deposit awaits a refund)
 */
function pg_booking_manage_rights($booking, $policy, $now)
{
    $until = (int) ($booking['start_at'] ?? 0) - ((int) ($policy['cancel_hours'] ?? 0) * 3600);
    $open = in_array((string) ($booking['status'] ?? ''), array('requested', 'confirmed'), true)
        && ((int) $now < (int) ($booking['start_at'] ?? 0))
        && ((int) $now <= $until);
    $refund = (pg_booking_deposit_view($booking)['state'] === 'refund');

    return array(
        'cancel'     => $open && !$refund,
        'reschedule' => $open && !empty($policy['reschedule']),
        'until'      => $until,
        'refund'     => $refund,
    );
}

/**
 * The words a customer reads in the cancel button's place while the
 * booking's deposit awaits a refund, also the answer to a cancel posted
 * anyway: the closing sentence of the pay page's late-payment text.
 *
 * @return string
 */
function pg_booking_manage_refund_text()
{
    return lang('Our team will get in touch with you about your deposit.');
}

/**
 * A customer's bookings split for the account (pure): upcoming ones (a
 * request or a confirmed booking that has not ended), soonest first, and the
 * rest, latest first. Holds, and holds given back (cancelled with their
 * hold_until kept), are left out.
 *
 * @param array $rows bookings rows
 * @param int   $now
 * @return array upcoming, past
 */
function pg_booking_customer_split($rows, $now)
{
    $upcoming = array();
    $past = array();

    foreach ((array) $rows as $row) {
        $status = (string) ($row['status'] ?? '');

        // A hold given back (cancelled with its hold_until kept) never was a
        // booking of the customer's.
        if (($status === 'held') || (($status === 'cancelled') && ((int) ($row['hold_until'] ?? 0) > 0))) {
            continue;
        }

        if (in_array($status, array('requested', 'confirmed'), true) && ((int) $row['end_at'] > (int) $now)) {
            $upcoming[] = $row;
        } else {
            $past[] = $row;
        }
    }

    usort($upcoming, function ($a, $b) {
        return ((int) $a['start_at'] - (int) $b['start_at']) ?: ((int) $a['id'] - (int) $b['id']);
    });
    usort($past, function ($a, $b) {
        return ((int) $b['start_at'] - (int) $a['start_at']) ?: ((int) $b['id'] - (int) $a['id']);
    });

    return array('upcoming' => $upcoming, 'past' => $past);
}

/**
 * The months the reschedule calendar may show (pure): from this month to the
 * month of the horizon's last day, in the site's zone.
 *
 * @param int    $now
 * @param int    $horizon_days
 * @param string $zone
 * @return string[] 'YYYY-MM', ascending
 */
function pg_booking_manage_months($now, $horizon_days, $zone)
{
    try {
        $tz = new DateTimeZone((string) $zone);
    } catch (Exception $exception) {
        $tz = new DateTimeZone(date_default_timezone_get());
    }

    $month = (new DateTime('@' . (int) $now))->setTimezone($tz)->format('Y-m');
    $last = (new DateTime('@' . (int) $now))->setTimezone($tz)->modify('+' . max(1, (int) $horizon_days) . ' days')->format('Y-m');
    $months = array();

    while (($month <= $last) && (count($months) < 25)) {
        $months[] = $month;
        $month = (new DateTime($month . '-01 00:00:00', $tz))->modify('+1 month')->format('Y-m');
    }

    return $months;
}

/**
 * The month the reschedule calendar opens at: the one asked for, else the
 * booking's own in the site's zone, else the first. Pure.
 *
 * @param mixed    $asked    the address's month
 * @param string[] $months   pg_booking_manage_months()
 * @param int      $start_at the booking's start
 * @param string   $zone
 * @return string 'YYYY-MM'
 */
function pg_booking_manage_month($asked, array $months, $start_at, $zone)
{
    if (is_string($asked) && in_array($asked, $months, true)) {
        return $asked;
    }

    try {
        $tz = new DateTimeZone((string) $zone);
    } catch (Exception $exception) {
        $tz = new DateTimeZone(date_default_timezone_get());
    }

    $own = (new DateTime('@' . (int) $start_at))->setTimezone($tz)->format('Y-m');

    return in_array($own, $months, true) ? $own : $months[0];
}

/**
 * The words a customer reads for a booking's status.
 *
 * @param string $status
 * @return string
 */
function pg_booking_customer_status_label($status)
{
    $labels = array(
        'requested' => lang('Requested'),
        'confirmed' => lang('Confirmed'),
        'cancelled' => lang('Cancelled'),
        'no_show'   => lang('No-show'),
        'done'      => lang('Done'),
    );

    return isset($labels[$status]) ? $labels[$status] : '';
}

/**
 * The booking a manage link opens: its row with the service's and staff
 * member's names while the token matches and the booking has not ended.
 * Null for anything else, a wrong token and an unknown id alike.
 *
 * @param mixed $id
 * @param mixed $token
 * @param int   $now
 * @return array|null
 */
function pg_booking_manage_find($id, $token, $now)
{
    if (!is_scalar($id) || !is_scalar($token) || (pg_encryption_key_own() === '') || (preg_match('/^\d{1,10}$/', (string) $id) !== 1)) {
        return null;
    }

    $row = pg_booking_message_row((int) $id);

    if (!$row || ((string) $row['status'] === 'held')
        || !pg_booking_manage_token_valid((string) $token, $row, pg_booking_key(), $now)) {
        return null;
    }

    return $row;
}

/**
 * Whether a manage link pg_booking_manage_find() refused is a past booking's
 * own link.
 *
 * @param mixed $id
 * @param mixed $token
 * @param int   $now
 * @return bool
 */
function pg_booking_manage_ended($id, $token, $now)
{
    if (!is_scalar($id) || !is_scalar($token) || (pg_encryption_key_own() === '') || (preg_match('/^\d{1,10}$/', (string) $id) !== 1)) {
        return false;
    }

    $row = pg_booking_message_row((int) $id);

    return $row && ((string) $row['status'] !== 'held')
        && pg_booking_manage_token_ended((string) $token, $row, pg_booking_key(), $now);
}

/**
 * The service and staff member a booking may be moved with: the same ones,
 * while the service is still offered and the staff member still gives it. A
 * booking made before its service went without staff keeps its member.
 *
 * @param array $row
 * @return array|null array(service row, staff row)
 */
function pg_booking_manage_engine($row)
{
    pg_widget_load('booking');
    list($services, $staff) = pg_booking_widget_data();

    foreach ($services as $service) {
        if ((int) $service['id'] !== (int) $row['service_id']) {
            continue;
        }

        $members = (pg_booking_unstaffed($service) && ((int) $row['staff_id'] > 0)) ? $staff : pg_booking_service_staff($service, $staff);

        foreach ($members as $member) {
            if ((int) $member['id'] === (int) $row['staff_id']) {
                return array($service, $member);
            }
        }
    }

    return null;
}

/**
 * The staff member's busy ranges around a booking with the booking itself
 * taken out: pg_booking_busy_between() lists the bookings' ranges first, so
 * the first range equal to the booking's own times is its own.
 *
 * @param array $row
 * @param array $staff booking_staff row
 * @param int   $from
 * @param int   $until
 * @param int   $now
 * @return array list of array(start, end)
 */
function pg_booking_manage_busy($row, $staff, $from, $until, $now)
{
    pg_widget_load('booking');
    $busy = pg_booking_busy_between(array($staff), $from, $until, $now);
    $ranges = isset($busy[(int) $staff['id']]) ? array_values($busy[(int) $staff['id']]) : array();

    return pg_booking_without_range($ranges, (int) $row['start_at'], (int) $row['end_at']);
}

/**
 * A list of busy ranges without the first one equal to start and end (pure).
 *
 * @param array $ranges list of array(start, end)
 * @param int   $start
 * @param int   $end
 * @return array
 */
function pg_booking_without_range($ranges, $start, $end)
{
    foreach ((array) $ranges as $index => $range) {
        $range = array_values((array) $range);
        if ((count($range) >= 2) && ((int) $range[0] === (int) $start) && ((int) $range[1] === (int) $end)) {
            unset($ranges[$index]);
            break;
        }
    }

    return array_values((array) $ranges);
}

/**
 * The days of a month a booking could move to.
 *
 * @param array  $row
 * @param array  $engine pg_booking_manage_engine()
 * @param string $month  'YYYY-MM'
 * @param int    $now
 * @return string[] 'YYYY-MM-DD'
 */
function pg_booking_manage_days($row, $engine, $month, $now)
{
    pg_widget_load('booking');

    if (!pg_booking_month_valid($month)) {
        return array();
    }

    $policy = pg_booking_widget_policy();
    $first = new DateTime($month . '-01 00:00:00', new DateTimeZone($policy['zone']));
    $from = $first->getTimestamp() - 86400;
    $until = $first->modify('+1 month')->getTimestamp() + 86400;
    $busy = array((int) $engine[1]['id'] => pg_booking_manage_busy($row, $engine[1], $from, $until, $now));
    $days = pg_booking_month_days(pg_booking_service_at($engine[0], $from, $until, $now, (int) $row['id']), array($engine[1]), $month, $busy, $now, $policy);

    // The booking's own day stays only with a time other than its own.
    $own = (new DateTime('@' . (int) $row['start_at']))->setTimezone(new DateTimeZone($policy['zone']))->format('Y-m-d');

    if (in_array($own, $days, true) && !pg_booking_manage_times($row, $engine, $own, $now)) {
        $days = array_values(array_diff($days, array($own)));
    }

    return $days;
}

/**
 * The times of a day a booking could move to.
 *
 * @param array  $row
 * @param array  $engine pg_booking_manage_engine()
 * @param string $day    'YYYY-MM-DD'
 * @param int    $now
 * @return int[] unix starts
 */
function pg_booking_manage_times($row, $engine, $day, $now)
{
    pg_widget_load('booking');

    if (!pg_booking_date_valid($day)) {
        return array();
    }

    $policy = pg_booking_widget_policy();
    $midnight = new DateTime($day . ' 00:00:00', new DateTimeZone($policy['zone']));
    $from = $midnight->getTimestamp() - 86400;
    $until = $midnight->modify('+1 day')->getTimestamp() + 86400;
    $starts = pg_booking_slots(pg_booking_service_at($engine[0], $from, $until, $now, (int) $row['id']), $engine[1], $day, pg_booking_manage_busy($row, $engine[1], $from, $until, $now), $now, $policy);

    return pg_booking_manage_other_starts($starts, (int) $row['start_at']);
}

/**
 * Free starts without the booking's own (pure): its range is taken out of
 * the busy ones, so its start comes back free, and a move to it would move
 * nothing yet send the rescheduled mail and text.
 *
 * @param int[] $starts
 * @param int   $own
 * @return int[]
 */
function pg_booking_manage_other_starts($starts, $own)
{
    $other = array();

    foreach ((array) $starts as $start) {
        if ((int) $start !== (int) $own) {
            $other[] = $start;
        }
    }

    return $other;
}

/**
 * Cancels a booking for its customer: one UPDATE from the status read, the
 * slot freed in it, then booking.cancelled with its mail and text. Its unpaid
 * deposit order goes with it (pg_booking_cancel_order_end()).
 *
 * @param array $row
 * @param int   $now
 * @return bool false when the row was changed meanwhile or the query failed
 */
function pg_booking_manage_cancel($row, $now)
{
    // A request whose deposit awaits a refund is never cancelled here, even
    // when its deposit was paid after the page was read. One whose deposit had
    // been paid and gone back by then is.
    $settled = ((int) ($row['paid_at'] ?? 0) > 0) && (pg_booking_deposit_view($row)['state'] !== 'refund');
    $refund = (pg_booking_deposit_ready() && !$settled) ? " AND NOT (status = 'requested' AND order_id > 0 AND paid_at > 0)" : '';
    $result = db_q(
        "UPDATE bookings SET status = 'cancelled', slot_at = NULL, hold_until = 0, updated_at = ?
        WHERE id = ? AND status = ?" . $refund,
        array((int) $now, (int) $row['id'], (string) $row['status']));

    if (!$result || (mysqli_affected_rows(db::$con) !== 1)) {
        return false;
    }

    pg_booking_changed((int) $row['id'], 'cancelled', true, array(), array('by_customer' => true));
    pg_booking_staff_bell((int) $row['id'], 'cancelled');

    return true;
}

/**
 * Moves a booking to a new start under the staff member's lock: another
 * live booking overlapping the new time with the service's buffers refuses
 * it, then one UPDATE moves start, end and slot from the times and the staff
 * member read: one handed over meanwhile is 'changed', as nobody asked
 * whether its new member is free. The booking's link stays as it is. 1062 on the unique key is "just taken", and
 * so is a time at which a need of the service has no room or device free; the
 * booking keeps the one it has where that is free then.
 *
 * @param array $row
 * @param array $service booking_services row
 * @param int   $start
 * @param int   $now
 * @return string 'ok', 'taken', 'changed' or 'error'
 */
function pg_booking_manage_move($row, $service, $start, $now)
{
    $id = (int) $row['id'];
    $staff_id = (int) $row['staff_id'];
    $start = (int) $start;
    $end = pg_booking_end_at($start, $service['length_minutes']);

    if (!pg_booking_staff_lock($staff_id)) {
        return 'error';
    }

    // Without a staff member the rooms and devices alone say whether it is free.
    if ($staff_id > 0) {
        pg_booking_clear_expired_hold($staff_id, $start, $now);

        if (pg_booking_overlaps($start, $service, pg_booking_busy_from_rows(pg_booking_rows_near($staff_id, $start, $end, $service, $id), $now))) {
            pg_booking_staff_unlock($staff_id);
            return 'taken';
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resources.php');

    $answer = pg_booking_row_write($id, function ($and, $lane = '') use ($row, $staff_id, $id, $start, $end, $now) {
        $result = db_q(
            "UPDATE bookings SET start_at = ?, end_at = ?, slot_at = ?, updated_at = ?" . $lane . "
            WHERE id = ? AND status = ? AND start_at = ? AND staff_id = ?" . $and,
            array($start, $end, $start, (int) $now, $id, (string) $row['status'], (int) $row['start_at'], $staff_id));
        $answer = pg_booking_insert_answer($result, mysqli_errno(db::$con));

        return (($answer === 'ok') && (mysqli_affected_rows(db::$con) !== 1)) ? 'changed' : $answer;
    }, function ($write) use ($row, $service, $staff_id, $start, $id, $now) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resource_take.php');
        return pg_booking_resource_write(pg_booking_resource_claim($row['service_id'], $service, $start, $id, $now), $staff_id, $write);
    });

    pg_booking_staff_unlock($staff_id);

    if ($answer !== 'ok') {
        return in_array($answer, array('taken', 'changed'), true) ? $answer : 'error';
    }

    pg_booking_changed($id, 'rescheduled', true, $row);
    pg_booking_staff_bell($id, 'rescheduled');

    return 'ok';
}

/**
 * What the page says after a move (pure). A guest no e-mail goes to is told
 * that the link they have stays good.
 *
 * @param bool $mailed pg_booking_message_mailed()
 * @return string plain text
 */
function pg_booking_manage_moved_text($mailed)
{
    return $mailed
        ? lang('Your booking has been moved. An e-mail with the new time is on its way.')
        : lang('Your booking has been moved. The link you have opens it as before.');
}

/**
 * What the page says after a cancel (pure but for lang()).
 *
 * @param bool $mailed pg_booking_message_mailed()
 * @return string plain text
 */
function pg_booking_manage_cancelled_text($mailed)
{
    return $mailed
        ? lang('Your booking has been cancelled. An e-mail about it is on its way.')
        : lang('Your booking has been cancelled.');
}

/**
 * Which of a member's bookings a part of their list reads, and in what order:
 * every one still to come or under way, however many, as each may be moved or
 * cancelled there; of the others the newest 50 by start. A hold, and one given
 * back (cancelled with its hold_until kept), is in neither. Pure.
 *
 * @param int    $user_id
 * @param string $part    'upcoming' or 'past', as pg_booking_customer_split() names them
 * @param int    $now
 * @return string WHERE … ORDER BY …
 */
function pg_booking_customer_part_sql($user_id, $part, $now)
{
    $ahead = "bookings.status IN ('requested', 'confirmed') AND bookings.end_at > " . (int) $now;

    return "WHERE bookings.user_id = '" . (int) $user_id . "' AND bookings.status <> 'held'
            AND (bookings.status <> 'cancelled' OR bookings.hold_until = 0)
            AND " . (($part === 'upcoming')
                ? '(' . $ahead . ') ORDER BY bookings.start_at'
                : 'NOT (' . $ahead . ') ORDER BY bookings.start_at DESC LIMIT 50');
}

/**
 * A signed-in member's bookings with the service's and staff member's
 * names and those of the rooms and devices they took: all to come, and the
 * newest 50 of the others (pg_booking_customer_part_sql()).
 *
 * @param int $user_id
 * @return array
 */
function pg_booking_customer_rows($user_id)
{
    if (((int) $user_id <= 0) || !pg_booking_ready()) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resources.php');

    $now = time();
    $rows = array();

    foreach (array('upcoming', 'past') as $part) {
        $rows = array_merge($rows, db_items(
            "SELECT
                bookings.*,
                booking_services.name AS service_name,
                user.user_username AS staff_username,
                contacts.first_name AS staff_first_name,
                contacts.last_name AS staff_last_name" . pg_booking_row_took_sql() . "
            FROM bookings
            LEFT JOIN booking_services ON booking_services.id = bookings.service_id
            LEFT JOIN booking_staff ON booking_staff.id = bookings.staff_id
            LEFT JOIN user ON user.user_id = booking_staff.user_id
            LEFT JOIN contacts ON contacts.id = user.user_contact
            " . pg_booking_customer_part_sql($user_id, $part, $now)) ?: array());
    }

    foreach ($rows as $index => $row) {
        // The contact's name only: a login name never reaches the site.
        $name = pg_contact_display_name($row['staff_first_name'], $row['staff_last_name']);
        $rows[$index]['staff_name'] = $name;
    }

    return pg_booking_deposit_rows(pg_booking_rows_took($rows));
}

/**
 * Whom each of a member's bookings is for, where the member booked for more
 * than one person: id => name, none when all are in one name. Pure.
 *
 * @param array $rows pg_booking_customer_rows()
 * @return string[]
 */
function pg_booking_customer_persons($rows)
{
    $names = array_values(array_unique(array_map('strval', array_column($rows, 'name'))));
    $told = array();

    foreach ($names as $name) {
        foreach ($names as $other) {
            if (($name !== $other) && pg_booking_names_differ($name, $other)) {
                $told[$name] = pg_booking_person_text($name);
                break;
            }
        }
    }

    $persons = array();

    foreach ($rows as $row) {
        $person = $told[(string) ($row['name'] ?? '')] ?? '';

        if ($person !== '') {
            $persons[(int) $row['id']] = $person;
        }
    }

    return $persons;
}

/**
 * The member's bookings as the my_account widget shows them, split into
 * upcoming and past: each with its service (and whom it is for, when the
 * member books for several), status (its words and its
 * badge's tone: warning, success or secondary), when it is, its staff, room
 * and deposit in one line, and for an upcoming one with a manage token the
 * manage page's address, its button words and the .ics address. What the
 * bookings section (pg_booking_customer_section_html()) and the booking
 * lists (pg_sw_list_account_booking_rows()) both draw.
 *
 * @param array $rows pg_booking_customer_rows()
 * @param int   $now
 * @return array array('upcoming' => rows, 'past' => rows)
 */
function pg_booking_customer_view_rows($rows, $now)
{
    $split = pg_booking_customer_split($rows, $now);
    $out = array('upcoming' => array(), 'past' => array());
    if (!$split['upcoming'] && !$split['past']) {
        return $out;
    }

    $context = pg_booking_message_context(array('id' => 0, 'end_at' => 0, 'status' => 'cancelled'));
    $policy = pg_booking_policy();
    $tones = array('requested' => 'warning', 'confirmed' => 'success');
    $persons = pg_booking_customer_persons(array_merge($split['upcoming'], $split['past']));

    foreach (array('upcoming', 'past') as $part) {
        foreach ($split[$part] as $row) {
            $times = pg_booking_message_times((int) $row['start_at'], (int) $row['end_at'], $context['zone'], $context['date_code'], $context['time_code']);
            $status = (string) $row['status'];
            $deposit = pg_booking_deposit_words(pg_booking_deposit_view($row));
            $resources = pg_booking_resources_told($row);
            $view = array(
                'id' => (int) $row['id'], 'status' => $status,
                'service' => pg_booking_service_for(pg_tr_data_text((string) $row['service_name']), $persons[(int) $row['id']] ?? ''),
                'status_label' => pg_booking_customer_status_label($status),
                'tone' => isset($tones[$status]) ? $tones[$status] : 'secondary',
                'details' => $times['date'] . ' ' . pg_booking_with_zone($times['time'], $times['zone'])
                    . (((string) $row['staff_name'] !== '') ? ' · ' . (string) $row['staff_name'] : '')
                    . (($resources !== '') ? ' · ' . $resources : '')
                    . (($deposit !== '') ? ' · ' . $deposit : ''),
                'manage_url' => '', 'manage_label' => '', 'ics_url' => '', 'note' => '',
            );
            $url = ($part === 'upcoming') ? pg_booking_manage_url((int) $row['id'], (string) $row['manage_token']) : '';
            if ($url !== '') {
                $rights = pg_booking_manage_rights($row, $policy, $now);
                $view['manage_url'] = $url;
                $view['manage_label'] = $rights['cancel'] ? lang('Change or cancel')
                    : ($rights['reschedule'] ? lang('Change booking') : lang('View booking'));
                $view['note'] = $rights['refund'] ? pg_booking_manage_refund_text() : '';
                $view['ics_url'] = $url . '&ics=1';
            }
            $out[$part][] = $view;
        }
    }

    return $out;
}

/**
 * The bookings section of the my_account widget: upcoming bookings with a
 * link to their manage page (cancel, move, .ics), then past ones. Site
 * output, Bootstrap 5.3.8. '' when the member has none. Pure over
 * pg_booking_customer_view_rows(); the designer canvas draws its twin
 * (_sdAccountBookingsHtml()).
 *
 * @param array $view pg_booking_customer_view_rows()
 * @return string
 */
function pg_booking_customer_view_html($view)
{
    $html = '';

    foreach (array('upcoming' => lang('Upcoming'), 'past' => lang('Past')) as $part => $heading) {
        if (empty($view[$part])) {
            continue;
        }

        $html .= '<h6 class="mt-3 mb-2">' . h($heading) . '</h6><div class="list-group pg-sw-bookings">';

        foreach ($view[$part] as $row) {
            $html .= '<div class="list-group-item">'
                . '<div class="d-flex flex-wrap justify-content-between align-items-center gap-2">'
                . '<span class="fw-semibold">' . h($row['service']) . '</span>'
                . '<span class="badge text-bg-' . $row['tone'] . '">' . h($row['status_label']) . '</span>'
                . '</div>'
                . '<div class="small text-body-secondary">' . h($row['details']) . '</div>'
                . ((($row['note'] ?? '') !== '') ? '<div class="small mt-1">' . h($row['note']) . '</div>' : '');

            if ($row['manage_url'] !== '') {
                $html .= '<div class="d-flex flex-wrap gap-2 mt-2">'
                    . '<a href="' . h($row['manage_url']) . '" class="btn btn-sm btn-outline-primary" rel="nofollow">' . h($row['manage_label']) . '</a>'
                    . '<a href="' . h($row['ics_url']) . '" class="btn btn-sm btn-outline-secondary" rel="nofollow">' . h(lang('Add to calendar')) . '</a>'
                    . '</div>';
            }

            $html .= '</div>';
        }

        $html .= '</div>';
    }

    return $html;
}

/**
 * The bookings section of the my_account widget for the member's booking
 * rows at $now.
 *
 * @param array $rows pg_booking_customer_rows()
 * @param int   $now
 * @return string
 */
function pg_booking_customer_section_html($rows, $now)
{
    return pg_booking_customer_view_html(pg_booking_customer_view_rows($rows, $now));
}
