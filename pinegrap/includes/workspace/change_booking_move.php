<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the booking kind's move (ws_ai_agenda_kinds(),
 * ai_agenda_kinds.php): a booking moved to another day or time, handed to
 * another staff member, or both, proposed on a card and written as "Move or
 * hand over" on edit_booking.php writes it (pg_booking_move()), with the
 * rights of the person who applies the card.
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
 * Whether a booking's change is a move: it names a staff member or a start.
 * The customer's tick alone moves nothing. Pure.
 *
 * @param array $values the change's fields
 * @return bool
 */
function ws_booking_move_asked($values)
{
    return array_key_exists('staff_id', (array) $values) || array_key_exists('start_at', (array) $values);
}

/**
 * A moment written with its offset ("2027-03-02T09:00:00Z", as the Site API
 * writes one) as the site's local date and time; any other value as it came.
 * '' for one the local clock shows twice and would read as the earlier: the
 * card could not tell them apart. Pure but for the zone.
 *
 * @param mixed $value
 * @return mixed
 */
function ws_change_local_moment($value)
{
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})$/i', trim($value))) {
        return $value;
    }

    try {
        $moment = (new DateTime(trim($value)))->getTimestamp();
        $local = date('Y-m-d H:i:s', $moment);

        return ((new DateTime($local, new DateTimeZone(date_default_timezone_get())))->getTimestamp() === $moment) ? $local : '';
    } catch (Exception $exception) {
        return '';
    }
}

/* ---------------------------------------------------------------------------
   Pure parts
   --------------------------------------------------------------------------- */

/**
 * Where a booking stands: what a move is laid against. A confirmation or a
 * note since leaves the card as it was read. Pure.
 *
 * @param array $record a bookings row
 * @return string
 */
function ws_booking_move_state($record)
{
    return implode('|', array((int) ($record['service_id'] ?? 0), (int) ($record['staff_id'] ?? 0), (int) ($record['start_at'] ?? 0)));
}

/**
 * A move's fields as they are stored: the staff member, the start, then
 * whether the customer is told, always named and on when the proposal leaves
 * it out. Pure.
 *
 * @param string  $action
 * @param array[] $list   name, from, to
 * @return array[]
 */
function ws_booking_move_fill($action, $list)
{
    if (((string) $action !== 'update') || !ws_booking_move_asked(array_column((array) $list, 'to', 'name'))) {
        return $list;
    }

    $by_name = array_column($list, null, 'name') + array('notify' => array('name' => 'notify', 'from' => null, 'to' => true));
    $out = array();

    foreach (array('staff_id', 'start_at', 'notify') as $name) {
        if (isset($by_name[$name])) {
            $out[] = $by_name[$name];
            unset($by_name[$name]);
        }
    }

    // A field that goes with no move stays for the check to refuse.
    return array_merge($out, array_values($by_name));
}

/**
 * Where the change takes the booking, as pg_booking_move() reads it: what it
 * leaves out stays as the booking has it. Pure but for the zone.
 *
 * @param array $record a bookings row
 * @param array $values the change's fields
 * @return array staff_id, start_at (0 for a time that is none), day
 */
function ws_booking_move_choice($record, $values)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
    $start = array_key_exists('start_at', (array) $values) ? ws_ai_agenda_start((string) $values['start_at']) : (int) $record['start_at'];

    return array(
        'staff_id' => (int) ($values['staff_id'] ?? $record['staff_id']),
        'start_at' => $start,
        'day'      => date('Y-m-d', $start),
    );
}

/**
 * Why these fields are no move of a booking: a status goes on a card of its
 * own, a reason with a cancellation, the customer's tick with a move. Pure
 * but for lang().
 *
 * @param array $values
 * @return string why not, or ''
 */
function ws_booking_move_fields_refusal($values)
{
    if (!ws_booking_move_asked($values)) {
        if ((string) (((array) $values)['status'] ?? '') === 'cancelled') {
            return lang('The customer is always told of a cancellation, so “Tell the customer” (notify) is not chosen for it. Leave it out.');
        }

        return lang('Whether the customer is told is chosen for a move only.');
    }

    if (array_key_exists('status', (array) $values)) {
        return lang('A booking is moved and its status changed in two changes.');
    }

    return array_key_exists('reason', (array) $values) ? lang('A reason goes with a cancellation only.') : '';
}

/**
 * What the card says to an answer of pg_booking_move() or
 * pg_booking_move_refusal(): the words of Edit Booking, and for a staff
 * member who cannot take it why, since the card has no list to choose from.
 * Pure but for lang().
 *
 * @param string $answer
 * @return string
 */
function ws_booking_move_answer_text($answer)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_move.php');

    return ((string) $answer === 'staff')
        ? lang('The booking cannot be with this staff member: they take no bookings, do not give its service, or you may not hand it over.')
        : pg_booking_move_answer_text($answer);
}

/**
 * Why a booking cannot be moved so, or ''. Pure but for lang().
 *
 * @param array      $record  a bookings row
 * @param array|null $service its booking_services row
 * @param array      $targets pg_booking_move_targets()
 * @param array      $choice  ws_booking_move_choice()
 * @param int[]      $starts  pg_booking_move_slots()
 * @param int        $now
 * @return string
 */
function ws_booking_move_refusal_text($record, $service, $targets, $choice, $starts, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_move.php');

    if (pg_booking_move_open($record, $service, $now)
        && ($choice['staff_id'] === (int) $record['staff_id']) && ($choice['start_at'] === (int) $record['start_at'])) {
        return lang('The booking is already with this staff member at this time.');
    }

    $refusal = pg_booking_move_refusal($record, $service, $targets, $choice, $starts, $now);

    return ($refusal === '') ? '' : ws_booking_move_answer_text($refusal);
}

/**
 * The card's line about the customer while the tick is on. Pure but for
 * lang().
 *
 * @param bool $mail the moved-booking e-mail goes to them
 * @param bool $text the moved-booking text message goes to them
 * @return string
 */
function ws_booking_move_told_text($mail, $text)
{
    if ($mail && $text) {
        return lang('The customer is told of the move by e-mail and text message.');
    }

    if ($mail) {
        return lang('The customer is told of the move by e-mail.');
    }

    return $text
        ? lang('The customer is told of the move by text message.')
        : lang('No message of the move reaches the customer: the booking has no address for one, or the messages are switched off.');
}

/**
 * What a move Pinegrap AI names field by field still needs: a staff member
 * whose hour is taken waits for the start that comes with them. Pure but for
 * lang().
 *
 * @param string $type
 * @param string $action
 * @param array  $fields the fields named so far
 * @param string $error  why they are refused alone
 * @return string for the model, or ''
 */
function ws_booking_move_half($type, $action, $fields, $error)
{
    if (((string) $type !== 'booking') || ((string) $action !== 'update') || !isset($fields['staff_id']) || isset($fields['start_at'])) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_move.php');

    return (strpos((string) $error, pg_booking_move_answer_text('taken')) !== false)
        ? 'start_at, since the booking\'s present time is not free with that staff member (read_module booking_times lists the free ones)'
        : '';
}

/**
 * The free times and a room's day as Pinegrap AI reads them: each time in
 * the site's zone, a start the way start_at takes it. Pure but for the zone.
 *
 * @param array $body the answer of GET /bookings/slots, or of
 *                    GET /bookings/resources/{id}/day
 * @return array
 */
function ws_booking_move_times_told($body)
{
    $local = function ($moment) {
        return date('Y-m-d H:i', (int) strtotime((string) $moment));
    };

    foreach ((array) ($body['slots'] ?? array()) as $i => $slot) {
        $body['slots'][$i]['start'] = $local($slot['start_at']);
        unset($body['slots'][$i]['start_at'], $body['slots'][$i]['end_at']);
    }

    foreach (array('bookings', 'out_of_use') as $list) {
        foreach ((array) ($body[$list] ?? array()) as $i => $range) {
            $body[$list][$i]['start'] = $local($range['start_at']);
            $body[$list][$i]['end'] = $local($range['end_at']);
            unset($body[$list][$i]['start_at'], $body[$list][$i]['end_at']);
        }
    }

    return $body;
}

/* ---------------------------------------------------------------------------
   Check and write
   --------------------------------------------------------------------------- */

/**
 * What pg_booking_move() needs, read for the person who proposes or applies:
 * the service, the staff members they may hand the booking to, the choice.
 *
 * @param array $viewer
 * @param array $record a bookings row
 * @param array $values
 * @return array service (null when it is gone), targets, choice
 */
function ws_booking_move_laid($viewer, $record, $values)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_move.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
    $scope = ws_ai_agenda_booking_scope($viewer);
    $service = pg_booking_agenda_services()[(int) $record['service_id']] ?? null;

    return array(
        'service' => $service,
        'targets' => ($scope === false) ? array() : pg_booking_move_targets(pg_booking_agenda_staff(), $record, $scope, $service),
        'choice'  => ws_booking_move_choice($record, $values),
    );
}

/**
 * Why a booking cannot be moved now, or '': asked when the move is proposed
 * and again when it is applied. Nothing is written.
 *
 * @param array $viewer
 * @param array $record a bookings row
 * @param array $values staff_id, start_at, notify
 * @return string
 */
function ws_booking_move_check($viewer, $record, $values)
{
    $refusal = ws_booking_move_fields_refusal($values);

    if ($refusal !== '') {
        return $refusal;
    }

    $now = time();
    $laid = ws_booking_move_laid($viewer, $record, $values);
    $member = $laid['targets'][$laid['choice']['staff_id']] ?? null;
    $starts = ($member && ($laid['choice']['start_at'] > 0) && pg_booking_move_open($record, $laid['service'], $now))
        ? pg_booking_move_slots($record, $laid['service'], $member, $laid['choice']['day'], $now)
        : array();

    return ws_booking_move_refusal_text($record, $laid['service'], $laid['targets'], $laid['choice'], $starts, $now);
}

/**
 * Moves the booking as Edit Booking's "Move or hand over" does, which checks
 * it once more under the staff members' locks.
 *
 * @param array $viewer
 * @param array $record a bookings row
 * @param array $values staff_id, start_at, notify
 * @return array ok, error, id
 */
function ws_booking_move_write($viewer, $record, $values)
{
    $laid = ws_booking_move_laid($viewer, $record, $values);
    $tell = !array_key_exists('notify', (array) $values) || !empty($values['notify']);
    // The Site Log names who is signed in; over the API nobody is.
    $by = defined('USER_USERNAME') ? '' : (string) ($viewer['username'] ?? '');
    $answer = pg_booking_move($record, $laid['service'], $laid['targets'], $laid['choice'], time(), $tell, $by);

    return array('ok' => ($answer === 'ok'), 'error' => ($answer === 'ok') ? '' : ws_booking_move_answer_text($answer), 'id' => (int) $record['id']);
}

/* ---------------------------------------------------------------------------
   The card
   --------------------------------------------------------------------------- */

/**
 * A booking's staff member and service by their names, its time as the
 * agenda writes it (from when to when, so a whole day reads as one); null
 * for a value printed as any other.
 *
 * @param string $name
 * @param mixed  $value
 * @param int    $record_id the booking, 0 for a new one
 * @return string|null
 */
function ws_booking_move_show($name, $value, $record_id = 0)
{
    if (!in_array((string) $name, array('staff_id', 'service_id', 'start_at'), true)) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
    ws_ai_agenda_load();

    if (($name === 'staff_id') && ((int) $value === 0)) {
        return lang('No staff member');
    }

    if ($name !== 'start_at') {
        $rows = ($name === 'staff_id') ? pg_booking_agenda_staff() : pg_booking_agenda_services();
        $text = trim((string) ($rows[(int) $value]['name'] ?? ''));

        return ($text !== '') ? $text : '#' . (int) $value;
    }

    $start = ws_ai_agenda_start((string) $value);
    $minutes = (($start > 0) && ((int) $record_id > 0))
        ? (int) db_value("SELECT s.length_minutes FROM bookings b JOIN booking_services s ON s.id = b.service_id WHERE b.id = '" . (int) $record_id . "'")
        : 0;

    return ($minutes > 0) ? pg_booking_agenda_range($start, pg_booking_end_at($start, $minutes), true) : null;
}

/**
 * The line of a waiting card about the customer: said while the tick is on,
 * by what the site sends for a moved booking and what the booking holds. A
 * hand-over that takes the customer's meeting address away is said with the
 * tick off too. A room or device names the bookings it leaves standing
 * (ws_ai_br_left()). '' for any other kind.
 *
 * @param string $type
 * @param int    $booking_id a room's id for a room
 * @param array  $values     the change's fields
 * @return string
 */
function ws_booking_move_warning($type, $booking_id, $values)
{
    if ((string) $type === 'booking_room') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_booking_room_kinds.php');

        return ((int) $booking_id > 0) ? ws_ai_br_left(ws_ai_br_record('booking_room', (int) $booking_id), $values) : '';
    }

    if (((string) $type !== 'booking') || ((int) $booking_id <= 0) || !ws_booking_move_asked($values)) {
        return '';
    }

    $booking = db_item("SELECT name, email, phone, user_id, staff_id, source FROM bookings WHERE id = '" . (int) $booking_id . "'");

    if (!is_array($booking)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_move.php');
    $meeting = isset($values['staff_id']) ? pg_booking_move_meeting_warning($booking, pg_booking_agenda_staff(), (int) $values['staff_id']) : '';

    if (empty($values['notify'])) {
        return $meeting;
    }

    $ways = pg_booking_message_ways_now('rescheduled', $booking);

    return trim($meeting . ' ' . ws_booking_move_told_text(in_array('mail', $ways, true) || in_array('flow', $ways, true), in_array('text', $ways, true)));
}
