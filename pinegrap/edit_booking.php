<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One appointment booking of the staff agenda. Without an id it makes a
 * booking for a customer: the service, the staff member and the day are
 * chosen first, then one of the day's free times the slot engine offers
 * (the staff member's hours, their other bookings and their Workspace
 * calendar) and the customer's details; the INSERT is the same as a
 * visitor's (pg_booking_confirm()), so a slot taken meanwhile is refused.
 * With an id it shows the booking and changes its status, its customer
 * details and notes; a cancel keeps the reason in the notes and frees the
 * slot. "Move or hand over" (&move=1) is a step of its own: another staff
 * member, day or time for the booking (includes/fn/booking_move.php). Every
 * change writes an audit trail line (type booking).
 *
 * Roles 0-2 work on every staff member's bookings; a role-3 staff member on
 * their own (includes/fn/booking_agenda.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda_rooms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_move.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_link_again.php');

$user = validate_user();

if (!pg_booking_ready()) {
    output_error(lang('The database has not been upgraded yet. Run the software update first.'));
}

$booking_scope = pg_booking_agenda_user_scope($user);

if ($booking_scope === false) {
    log_activity('access denied to bookings');
    output_error(lang('Access denied'), 403);
}

include_once('liveform.class.php');
$liveform = new liveform('edit_booking');

$booking_staff = pg_booking_agenda_staff();
$booking_services = pg_booking_agenda_services();
$booking_now = time();
$booking_id = is_scalar($_REQUEST['id'] ?? null) ? (int) $_REQUEST['id'] : 0;
$booking = array();

// Any id but 0 (a new booking) names an existing one: a negative id ends on
// "Record not found." like an unknown one, not on the form with an empty row.
if ($booking_id !== 0) {
    $booking = pg_booking_agenda_with_rooms(db_item("SELECT *" . pg_booking_row_took_sql() . " FROM bookings WHERE id = '" . $booking_id . "'" . pg_booking_agenda_scope_sql($booking_scope)));

    if (!$booking) {
        output_error(lang('Record not found.') . ' <a href="view_bookings.php">' . h(lang('Go back')) . '</a>.', 404);
    }

    // Opening the booking reads its bell rows for the person who opened it.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');
    pg_notification_record_opened('booking', $booking_id, $user);
}

// The staff members a new booking may be made for: the enabled ones with an
// enabled account the viewer sees.
$booking_offered_staff = pg_booking_offered_staff($booking_staff, $booking_scope);

$booking_offered_services = array();

foreach ($booking_services as $booking_service_id => $booking_service) {
    if ((int) $booking_service['enabled'] === 1) {
        $booking_offered_services[$booking_service_id] = $booking_service;
    }
}

$booking_zone = date_default_timezone_get();
$booking_zone_note = pg_booking_agenda_zone_note(defined('USER_TIMEZONE') ? USER_TIMEZONE : '', $booking_zone, time());

// The staff members the booking may go to, and whether it may move at all.
$move_service = $booking ? ($booking_services[(int) $booking['service_id']] ?? null) : null;
$move_open = $booking && pg_booking_move_open($booking, $move_service, $booking_now);
$move_step = $booking && !empty($_REQUEST['move']);
// Every room and device, where the booking has one or its service needs one.
$booking_resources = ($booking && (isset($booking['rooms']) || ((int) ($move_service['needs_resources'] ?? 0) === 1))) ? array_column(pg_booking_resources(), null, 'id') : array();
$move_targets = $move_step ? pg_booking_move_targets($booking_staff, $booking, $booking_scope, $move_service) : array();

// ---------------------------------------------------------------------------
// The submitted forms.
// ---------------------------------------------------------------------------

if ($_POST) {
    validate_token_field();
    $liveform->add_fields_to_session();

    // A new booking for a customer.
    if ($booking_id === 0) {
        $fields = array(
            'service_id' => (int) $liveform->get_field_value('service_id'),
            'staff_id'   => (int) $liveform->get_field_value('staff_id'),
            'start_at'   => (int) $liveform->get_field_value('start_at'),
            'name'       => trim((string) $liveform->get_field_value('name')),
            'email'      => trim((string) $liveform->get_field_value('email')),
            'phone'      => trim((string) $liveform->get_field_value('phone')),
            'notes'      => trim((string) $liveform->get_field_value('notes')),
        );
        $day = (string) $liveform->get_field_value('day');
        $booking_takers = pg_booking_agenda_takers($booking_offered_services[$fields['service_id']] ?? null, $booking_offered_staff, $booking_scope);
        $back = 'edit_booking.php?' . http_build_query(array('service_id' => $fields['service_id'], 'staff_id' => isset($booking_takers[$fields['staff_id']]) ? $fields['staff_id'] : '', 'date' => $day));

        foreach (pg_booking_agenda_check($fields, $booking_offered_services, $booking_takers) as $field => $message) {
            $liveform->mark_error($field, $message);
        }

        // The time must still be one the slot engine offers for that day.
        if (!$liveform->check_form_errors()
            && !in_array($fields['start_at'], pg_booking_agenda_free_slots($booking_offered_services[$fields['service_id']], $booking_takers[$fields['staff_id']], $day, $booking_now), true)) {
            $liveform->mark_error('start_at', pg_booking_agenda_taken_text($booking_offered_services[$fields['service_id']], $booking_takers[$fields['staff_id']], $day, $fields['start_at'], $booking_now));
        }

        if ($liveform->check_form_errors()) {
            go($back);
        }

        $status = ($liveform->get_field_value('status') === 'requested') ? 'requested' : 'confirmed';

        $written = pg_booking_confirm(array(
            'service'    => $booking_offered_services[$fields['service_id']],
            'service_id' => $fields['service_id'],
            'staff_id'   => $fields['staff_id'],
            'start_at'   => $fields['start_at'],
            'name'       => $fields['name'],
            'email'      => $fields['email'],
            'phone'      => $fields['phone'],
            'notes'      => $fields['notes'],
        ), $status, $booking_now, 'panel');

        if ($written['answer'] === 'taken') {
            $liveform->mark_error('start_at', pg_booking_agenda_taken_text($booking_offered_services[$fields['service_id']], $booking_takers[$fields['staff_id']], $day, $fields['start_at'], $booking_now));
            go($back);
        }

        if ($written['answer'] !== 'ok') {
            $liveform->add_error(lang('The booking could not be saved.'));
            go($back);
        }

        $after = pg_booking_agenda_with_rooms((array) db_item("SELECT *" . pg_booking_row_took_sql() . " FROM bookings WHERE id = '" . (int) $written['id'] . "'"));
        pg_booking_agenda_audit('create', $written['id'], array(), $after);
        log_activity('booking #' . (int) $written['id'] . ' was created');

        $liveform->remove_form();
        $notice = new liveform('edit_booking');
        $notice->add_notice(lang('The booking has been created.') . (isset($after['resources']) ? ' ' . h(pg_booking_agenda_rooms_moved_text('', $after['resources'])) : ''));
        go('edit_booking.php?id=' . (int) $written['id']);
    }

    // A change to a booking.
    $back = 'edit_booking.php?id=' . $booking_id;

    // "Send the link again" sends what is stored: nothing of the form is
    // saved with it.
    if (isset($_POST['submit_send_link'])) {
        $link_answer = pg_booking_link_again_send($booking_id, $booking_now);
        $link_text = pg_booking_link_again_text($link_answer, trim((string) $booking['email']));

        $liveform->remove_form();
        $notice = new liveform('edit_booking');

        if ($link_answer === 'sent') {
            $notice->add_notice(h($link_text));
        } else {
            $notice->add_error(h($link_text));
        }

        go($back);
    }

    // The move: a refusal stays on the step with its choices, a finished one
    // and a booking that cannot move any more go back to the booking.
    if ($move_step) {
        $move_choice = array(
            'staff_id' => is_scalar($_POST['staff_id'] ?? null) ? (int) $_POST['staff_id'] : 0,
            'day'      => is_string($_POST['date'] ?? null) ? $_POST['date'] : '',
            'start_at' => is_scalar($_POST['start_at'] ?? null) ? (int) $_POST['start_at'] : 0,
        );
        $move_tell = !empty($_POST['tell']);
        $move_answer = pg_booking_agenda_form_stale($_POST['updated_at'] ?? null, $booking)
            ? 'changed'
            : pg_booking_move($booking, $move_service, $move_targets, $move_choice, $booking_now, $move_tell);

        $liveform->remove_form();
        $notice = new liveform('edit_booking');

        if ($move_answer === 'ok') {
            // Without a need and without a room there is nothing to compare.
            $move_rooms = $booking_resources
                ? pg_booking_agenda_rooms_moved_text($booking['resources'] ?? '', pg_booking_agenda_with_rooms(array('id' => $booking_id))['resources'] ?? '')
                : '';
            $notice->add_notice(pg_booking_move_answer_text($move_answer) . (($move_rooms !== '') ? ' ' . h($move_rooms) : ''));

            if ($move_tell) {
                pg_booking_message_told_notice($notice, $booking, 'rescheduled', $booking_now, $user);
            }

            go($back);
        }

        $notice->add_error((($move_answer === 'taken') && isset($move_targets[$move_choice['staff_id']]))
            ? pg_booking_agenda_taken_text($move_service, $move_targets[$move_choice['staff_id']], $move_choice['day'], $move_choice['start_at'], $booking_now, $booking_id)
            : pg_booking_move_answer_text($move_answer));
        go(($move_answer === 'closed') ? $back : pg_booking_move_url($booking_id, array(
            'staff_id' => $move_choice['staff_id'],
            'date'     => $move_choice['day'],
            'start_at' => $move_choice['start_at'],
            'quiet'    => $move_tell ? 0 : 1,
        )));
    }

    // A form drawn before the booking last changed (a second press of Save,
    // another screen or the API) shows the booking as it is now instead of
    // writing its old notes and details over the change.
    if (pg_booking_agenda_form_stale($_POST['updated_at_was'] ?? $_POST['updated_at'] ?? null, $booking)) {
        $liveform->remove_form();
        $notice = new liveform('edit_booking');
        $notice->add_error(lang('The booking was changed meanwhile. Check it and save again.'));
        go($back);
    }

    // A booking in a final status has no status field: it keeps its own.
    $status = (string) $liveform->get_field_value('status');
    $status = ($status === '') ? (string) $booking['status'] : $status;
    $name = trim((string) $liveform->get_field_value('name'));
    $email = trim((string) $liveform->get_field_value('email'));
    $phone = trim((string) $liveform->get_field_value('phone'));
    $notes = rtrim((string) $liveform->get_field_value('notes'));

    if (($status !== $booking['status']) && !in_array($status, pg_booking_agenda_moves_now($booking, $booking_now), true)) {
        $status_wait = pg_booking_agenda_move_wait($booking, $status, $booking_now);
        $liveform->mark_error('status', ($status_wait !== '') ? $status_wait : lang('This status cannot be chosen for the booking.'));
    }

    // The same rule as a new booking: a name, a valid address, and an
    // address or a phone to reach the customer; a visitor's hold with no
    // details yet is cancelled or kept without them.
    foreach (pg_booking_agenda_change_errors($booking, $status, $name, $email, $phone) as $field => $message) {
        $liveform->mark_error($field, $message);
    }

    // Another room or device chosen for a need. A booking that is cancelled or
    // ended by the same save keeps what it had.
    $rooms = array('chosen' => array(), 'gone' => array());

    if ($booking_resources && in_array($status, array('requested', 'confirmed'), true)) {
        $rooms_posted = array();
        $rooms_needs = pg_booking_agenda_booking_needs($booking, $move_service, $booking_resources, $booking_now)['needs'];

        foreach (array_keys($rooms_needs) as $group) {
            $rooms_posted[$group] = $liveform->get_field_value('need_' . $group);
        }

        $rooms = pg_booking_agenda_rooms_chosen($rooms_needs, $rooms_posted);

        foreach ($rooms['gone'] as $group) {
            $liveform->mark_error('need_' . $group, lang('This room or device has just been taken. Choose another one.'));
        }
    }

    if ($liveform->check_form_errors()) {
        go($back);
    }

    $customer = pg_booking_customer(array('user_id' => $booking['user_id'], 'name' => $name, 'email' => pg_privacy_kept_address($email, $booking['email']), 'phone' => $phone, 'notes' => $notes));
    $cancel = ($status === 'cancelled') && ($booking['status'] !== 'cancelled');

    if ($cancel) {
        $customer['notes'] = pg_booking_cancel_notes($customer['notes'], (string) $liveform->get_field_value('cancel_reason'), lang('Cancelled'));
    }

    // A live hold confirmed or requested here goes through the visitor's
    // confirm, which also stores the manage link's token.
    if (($booking['status'] === 'held') && in_array($status, array('requested', 'confirmed'), true)) {
        $written = pg_booking_confirm(array('id' => $booking_id) + $customer, $status, $booking_now, 'panel');

        if ($written['answer'] !== 'ok') {
            $liveform->add_error(pg_booking_agenda_write_error(pg_booking_agenda_write_errno($written['answer'])));
            go($back);
        }

        $after = pg_booking_agenda_with_rooms((array) db_item("SELECT *" . pg_booking_row_took_sql() . " FROM bookings WHERE id = '" . $booking_id . "'"));
        pg_booking_agenda_audit('update', $booking_id, $booking, $after);
        log_activity('booking #' . $booking_id . ' was modified');

        $liveform->remove_form();
        $notice = new liveform('edit_booking');
        $notice->add_notice(lang('The booking has been saved.'));

        if ($status === 'confirmed') {
            pg_booking_message_told_notice($notice, $after, 'confirmed', $booking_now, $user);
        }

        go($back);
    }

    // The status it moves from is part of the write, so two screens cannot
    // both move it.
    if (!pg_booking_agenda_status_write($booking, $status, $customer, $booking_now, $rooms['chosen'], !empty($_POST['free_rest']))) {
        // Taken between the check above and the write.
        if ($rooms['chosen'] && (pg_booking_agenda_write_errno() === 1062)) {
            $rooms_gone = pg_booking_agenda_rooms_chosen(pg_booking_agenda_booking_needs($booking, $move_service, $booking_resources, $booking_now)['needs'], $rooms['chosen'])['gone'];

            foreach ($rooms_gone ? $rooms_gone : array_keys($rooms['chosen']) as $group) {
                $liveform->mark_error('need_' . $group, lang('This room or device has just been taken. Choose another one.'));
            }

            go($back);
        }

        // 1062: a request without its slot (a deposit paid after its hold ran
        // out) was confirmed while another booking sits on its start; any
        // other error number is a failed query, no number a change meanwhile.
        $liveform->add_error(pg_booking_agenda_write_error(pg_booking_agenda_write_errno()));
        go($back);
    }

    $after = pg_booking_agenda_with_rooms((array) db_item("SELECT *" . pg_booking_row_took_sql() . " FROM bookings WHERE id = '" . $booking_id . "'"));
    pg_booking_agenda_audit($cancel ? 'cancel' : 'update', $booking_id, $booking, $after);
    log_activity('booking #' . $booking_id . ' was ' . ($cancel ? 'cancelled' : 'modified'));

    // A request confirmed or a booking cancelled here tells the customer and
    // announces booking.confirmed / booking.cancelled; one marked done
    // announces booking.completed. A booking cancelled after its end is a
    // record correction: announced, but no message to the customer.
    // Its unpaid deposit order goes with it unless the switch was turned off.
    $booking_event = pg_booking_agenda_move_announce($booking, $status, $booking_now,
        array('keep' => !empty($_POST['cancel_order_shown']) && empty($_POST['cancel_order'])));
    $cancel_quiet = $cancel && !pg_booking_cancel_tells_customer($booking, $booking_now);

    $liveform->remove_form();
    $notice = new liveform('edit_booking');
    $notice->add_notice($cancel
        ? ($cancel_quiet ? lang('The booking has been cancelled. It had already ended, so the customer was sent no message.') : lang('The booking has been cancelled.'))
        : lang('The booking has been saved.') . ((pg_booking_time_freed($after) && !pg_booking_time_freed($booking)) ? ' ' . lang('The remaining time was freed.') : ''));

    $order_notice = $cancel ? pg_booking_cancel_order_notice(pg_booking_cancel_order_result($booking_id), pg_booking_cancel_order_named($user)) : null;

    if ($order_notice !== null) {
        if ($order_notice['warning']) {
            $notice->add_warning(h($order_notice['text']));
        } else {
            $notice->add_notice(h($order_notice['text']));
        }
    }

    if (in_array($booking_event, array('confirmed', 'cancelled'), true) && !$cancel_quiet) {
        pg_booking_message_told_notice($notice, $after, $booking_event, $booking_now, $user);
    }

    go($back);
}

// ---------------------------------------------------------------------------
// The screen.
// ---------------------------------------------------------------------------

$booking_breadcrumb = array(array('label' => lang('Bookings'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_bookings.php'));

$booking_save_bar = function ($label, $second = '') {
    return '
            <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                    <div class="container">
                        <div class="d-flex flex-wrap justify-content-center gap-3 py-1">
                            <button type="submit" name="submit_save" value="Save" class="pg-button pg-button-fill"><span class="bi bi-check-lg" aria-hidden="true"></span>' . h($label) . '</button>' . $second . '
                        </div>
                    </div>
                </nav>
            </div>';
};

// One labelled form-field box; $help prints a form-text the field names
// with aria-describedby ($extra may already name another one).
$booking_field = function ($name, $label, $type = 'text', $extra = array(), $help = '', $help_link = '') use ($liveform) {
    if ($help !== '') {
        $extra['aria-describedby'] = trim((isset($extra['aria-describedby']) ? $extra['aria-describedby'] . ' ' : '') . $name . '_help');
    }

    return '
                        <div class="form-field mb-5">
                            <label class="form-label" for="' . h($name) . '">' . h($label) . '</label>
                            ' . $liveform->output_field(array_merge(array('type' => $type, 'id' => $name, 'name' => $name, 'class' => 'form-control'), $extra)) . '
                            ' . (($help !== '') ? '<div class="form-text" id="' . h($name) . '_help">' . h($help) . $help_link . '</div>' : '') . '
                        </div>';
};

if ($booking_id === 0) {

    // The choice of service, staff member and day (a GET form: each change
    // draws the day's free times again).
    $choice_service = (int) ($_GET['service_id'] ?? 0);
    $choice_staff = ($booking_scope !== null) ? (int) $booking_scope : (is_numeric($_GET['staff_id'] ?? null) ? (int) $_GET['staff_id'] : null);
    // The agenda links with an ISO date; the picker sends the site's order.
    $choice_day = (isset($_GET['date']) && is_string($_GET['date'])) ? trim($_GET['date']) : '';

    if (!pg_booking_date_valid($choice_day)) {
        $choice_day = pg_date_input_iso($choice_day);
    }

    if (!pg_booking_date_valid($choice_day)) {
        $choice_day = date('Y-m-d', $booking_now);
    }

    // The services no staff member takes stand under "No staff member", after
    // the members; one of them chosen says it by itself.
    $choice_open = array_filter($booking_offered_services, 'pg_booking_unstaffed');
    $choice_offered = $booking_offered_staff;

    if ($choice_open && ($booking_scope === null)) {
        $choice_offered[0] = array('id' => 0, 'name' => lang('No staff member'), 'service_ids' => array_keys($choice_open));

        if (!isset($choice_offered[$choice_staff ?? -1]) && isset($choice_open[$choice_service])) {
            $choice_staff = 0;
        }
    }

    // One staff member or one service only: chosen already.
    if (!isset($choice_offered[$choice_staff ?? -1]) && (count($choice_offered) === 1)) {
        $choice_staff = (int) key($choice_offered);
    }

    $choice_known = isset($choice_offered[$choice_staff ?? -1]);
    $choice_staff_services = $choice_known ? array_intersect_key(($choice_staff === 0) ? $choice_open : array_diff_key($booking_offered_services, $choice_open), array_flip($choice_offered[$choice_staff]['service_ids'])) : $booking_offered_services;

    if (!isset($choice_staff_services[$choice_service]) && (count($choice_staff_services) === 1)) {
        $choice_service = (int) key($choice_staff_services);
    }

    $staff_options = '<option value="">' . h(lang('Choose a staff member')) . '</option>';

    foreach ($choice_offered as $booking_member) {
        $staff_options .= '<option value="' . (int) $booking_member['id'] . '"' . (($booking_member['id'] === $choice_staff) ? ' selected' : '') . '>' . h($booking_member['name']) . '</option>';
    }

    $service_options = '<option value="">' . h(lang('Choose a service')) . '</option>';

    foreach ($choice_staff_services as $booking_service_id => $booking_service) {
        $service_options .= '<option value="' . (int) $booking_service_id . '"' . (($booking_service_id === $choice_service) ? ' selected' : '') . '>' . h($booking_service['name']) . ' (' . h(lang(array('string' => '{var:1} min', 'vars' => array((int) $booking_service['length_minutes'])))) . ')</option>';
    }

    $choice_takers = ($choice_known && isset($choice_staff_services[$choice_service])) ? pg_booking_agenda_takers($choice_staff_services[$choice_service], $booking_offered_staff, $booking_scope) : array();
    $slots_service = isset($choice_takers[$choice_staff ?? -1]) ? pg_booking_agenda_service_on($choice_staff_services[$choice_service], $choice_day, $booking_now) : null;
    $slots = ($slots_service !== null)
        ? pg_booking_agenda_free_slots($slots_service, $choice_takers[$choice_staff], $choice_day, $booking_now)
        : null;

    $choice_card = '
                <form action="edit_booking.php" method="get" id="booking_choice" class="card mb-7">
                    <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Service and time')) . '</h2>
                    <div class="card-body">
                        <div class="row g-5 align-items-end">
                            <div class="col-12 md:col-6">
                                <div class="form-field">
                                    <label class="form-label" for="choice_staff">' . h(lang('Staff')) . '</label>
                                    <select class="form-control" id="choice_staff" name="staff_id" data-pg-combobox' . (($booking_scope !== null) ? ' disabled' : '') . '>' . $staff_options . '</select>
                                </div>
                            </div>
                            <div class="col-12 md:col-6">
                                <div class="form-field">
                                    <label class="form-label" for="choice_service">' . h((lang(array('string' => 'Service (booked)', 'if_known' => true)) ?? lang('Service'))) . '</label>
                                    <select class="form-control" id="choice_service" name="service_id">' . $service_options . '</select>
                                </div>
                            </div>
                            <div class="col-12 md:col-3">
                                <div class="form-field">
                                    <label class="form-label" for="choice_date">' . h(lang('Date')) . '</label>
                                    <input type="text" class="form-control" id="choice_date" name="date" value="' . h(prepare_form_data_for_output($choice_day, 'date', false)) . '" autocomplete="off" data-pg-date>
                                </div>
                            </div>
                        </div>
                        <noscript><button type="submit" class="pg-button pg-button-fill mt-5">' . h(lang('Show free times')) . '</button></noscript>
                    </div>
                </form>
                <script>
                    document.getElementById("booking_choice").addEventListener("change", function (event) {
                        // The staff search box (it has no name) changes as
                        // the operator types; only a pick reloads.
                        if (event.target.closest(".pg-combobox-menu")) {
                            return;
                        }

                        // The reload draws the day again; the customer details
                        // typed so far wait in this tab and are put back.
                        var details = document.getElementById("booking_details"), draft = {};

                        if (details) {
                            ["name", "email", "phone", "notes", "status"].forEach(function (name) {
                                if (details.elements[name]) {
                                    draft[name] = details.elements[name].value;
                                }
                            });

                            try {
                                sessionStorage.setItem("pg_booking_draft", JSON.stringify(draft));
                            } catch (e) {}
                        }

                        this.submit();
                    });
                </script>';

    // Puts back the details the choice card's reload kept (read once).
    $draft_script = '
    <script>
        (function () {
            var details = document.getElementById("booking_details"), draft = null;

            try {
                draft = JSON.parse(sessionStorage.getItem("pg_booking_draft") || "null");
                sessionStorage.removeItem("pg_booking_draft");
            } catch (e) {}

            if (!details || !draft || (typeof draft !== "object")) {
                return;
            }

            Object.keys(draft).forEach(function (name) {
                var field = details.elements[name];

                if (field && (typeof draft[name] === "string") && ((field.value === "") || (name === "status"))) {
                    field.value = draft[name];
                }
            });
        })();
    </script>';

    if ($slots === null) {
        $slot_field = '<p class="fg-secondary mb-5">' . h(lang('Choose a staff member and a service to see the free times.')) . '</p>';
    } elseif (!$slots) {
        $slot_field = '<p class="fg-secondary mb-5">' . h(lang('No free time on this day. Choose another day.')) . '</p>';
    } else {
        $slot_options = array(h(lang('Choose a time')) => '');

        // What it will take: one line when it is the same at every time, else
        // beside each.
        $slot_takes = pg_booking_agenda_takes($slots_service, $slots);
        $slot_same = (count(array_unique($slot_takes)) === 1) ? (string) reset($slot_takes) : '';

        foreach (pg_booking_agenda_takes_labels(pg_booking_agenda_slot_labels($slots, $choice_staff_services[$choice_service]['length_minutes']), $slot_takes, $slot_same) as $slot => $slot_label) {
            $slot_options[h($slot_label)] = (string) $slot;
        }

        $slot_field = $booking_field('start_at', lang('Time'), 'select', array('options' => $slot_options, 'required' => 'required'),
            ($slot_same !== '') ? lang(array('string' => 'The booking will take: {var:1}', 'vars' => $slot_same)) : '');
    }

    if (!$liveform->field_in_session('status')) {
        $liveform->assign_field_value('status', 'confirmed');
    }

    $status_options = array(h(lang('Confirmed')) => 'confirmed', h(lang('Requested')) => 'requested');

    $no_staff = !$choice_offered || !$booking_offered_services;
    $output_no_staff = '';

    // With nothing to book, the way to the settings where a service and the
    // staff who take it are added, for a reader who may open them.
    if ($no_staff) {
        $bookings_url = pg_settings_link('bookings');
        $bookings_open = pg_settings_may_open('bookings', $user);
        $output_no_staff = pg_empty_state(
            'bi-calendar2-check',
            lang('There is no enabled service or staff member to book yet.'),
            $bookings_open
                ? lang('Add a service and a staff member who takes it in the booking settings first.')
                : lang('Ask an administrator to add a service and a staff member who takes it.'),
            $bookings_open ? lang('Open booking settings') : '',
            $bookings_open ? $bookings_url : '');
    }

    echo
    pg_page_shell(array(
        'title'               => lang('New booking'),
        'extra classes'       => 'calendar pg-measure-edit',
        'icon'                => 'calendar',
        'heading'             => lang('New booking'),
        'heading_description' => lang(array('string' => 'Book a free time for a customer. Times are in the site\'s time zone ({var:1}).', 'vars' => array($booking_zone))),
        'breadcrumb'          => array_merge($booking_breadcrumb, array(array('label' => lang('New booking')))),
    )) . '
<main id="content" class="container-fluid">
    ' . $liveform->output_errors() . '
    ' . $liveform->output_notices() . '
    ' . $booking_zone_note . '
    ' . ($no_staff ? $output_no_staff : $choice_card . '
    <form action="edit_booking.php" method="post" id="booking_details">
        ' . get_token_field() . '
        <input type="hidden" name="service_id" value="' . (int) $choice_service . '">
        <input type="hidden" name="staff_id" value="' . h((string) $choice_staff) . '">
        <input type="hidden" name="day" value="' . h($choice_day) . '">
        <div class="row">
            <div class="col-12 lg:col-8 2xl:col-9 order-1">
                <div class="card mb-7">
                    <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Customer')) . '</h2>
                    <div class="card-body">
                        ' . $slot_field . '
                        ' . $booking_field('name', lang('Name'), 'text', array('maxlength' => '100', 'required' => 'required', 'autocomplete' => 'off')) . '
                        <div class="row g-5">
                            <div class="col-12 md:col-6">' . $booking_field('email', lang('E-mail'), 'email', array('maxlength' => '191', 'autocomplete' => 'off', 'aria-describedby' => 'booking_reach_help')) . '</div>
                            <div class="col-12 md:col-4">' . $booking_field('phone', lang('Phone'), 'tel', array('maxlength' => '40', 'autocomplete' => 'off', 'aria-describedby' => 'booking_reach_help')) . '</div>
                        </div>
                        <div class="form-text mb-5" id="booking_reach_help">' . h(lang('An e-mail address or a phone number is needed to reach the customer.')) . '</div>
                        ' . $booking_field('notes', lang('Notes'), 'textarea', array('rows' => '3')) . '
                    </div>
                </div>
            </div>
            <div class="col-12 lg:col-4 2xl:col-3 order-2">
                <div class="position-sticky" style="top:3.3rem;">
                    <div class="card mb-7">
                        <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Status')) . '</h2>
                        <div class="card-body">
                            ' . $booking_field('status', lang('Status'), 'select', array('options' => $status_options)) . '
                        </div>
                    </div>
                </div>
            </div>
            ' . ($slots ? $booking_save_bar(lang('Create booking')) : '') . '
        </div>
    </form>' . $draft_script) . '
    ' . get_date_picker_format() . pg_fields_script() . '
</main>' .
    output_footer();

    $liveform->remove_form();
    exit();
}

// "Move or hand over": the booking's own step.
if ($move_step) {
    if (!$move_open) {
        $notice = new liveform('edit_booking');
        $notice->add_error(pg_booking_move_answer_text('closed'));
        go('edit_booking.php?id=' . $booking_id);
    }

    // The picker sends the site's order, a link or a plain date field ISO.
    $move_day = is_string($_GET['date'] ?? null) ? trim($_GET['date']) : '';
    $move_day = pg_booking_date_valid($move_day) ? $move_day : pg_date_input_iso($move_day);
    $move_day = pg_booking_date_valid($move_day) ? $move_day : date('Y-m-d', (int) $booking['start_at']);
    $move_target = pg_booking_move_target(is_numeric($_GET['staff_id'] ?? null) ? (int) $_GET['staff_id'] : null, $move_targets, (int) $booking['staff_id']);
    $move_slots_service = pg_booking_agenda_service_on($move_service, $move_day, $booking_now, $booking_id);
    $move_starts = ($move_target !== null) ? pg_booking_move_slots($booking, $move_slots_service, $move_targets[$move_target], $move_day, $booking_now) : null;
    $move_ways = pg_booking_message_ways_now('rescheduled', $booking);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');

    echo
    pg_page_shell(array(
        'title'               => lang('Move or hand over'),
        'extra classes'       => 'calendar pg-measure-edit',
        'icon'                => 'calendar',
        'heading'             => lang('Move or hand over'),
        'heading_description' => lang(array('string' => 'The booking keeps its number, status and deposit. Times are in the site\'s time zone ({var:1}).', 'vars' => array($booking_zone))),
        'breadcrumb'          => array_merge($booking_breadcrumb, array(
            array('label' => lang('Booking') . ' #' . $booking_id, 'url' => 'edit_booking.php?id=' . $booking_id),
            array('label' => lang('Move or hand over')),
        )),
    )) . '
<main id="content" class="container-fluid">
    ' . $liveform->output_errors() . '
    ' . $liveform->output_notices() . '
    ' . $booking_zone_note . '
    ' . pg_booking_move_step_html(array(
        'id'         => $booking_id,
        'updated_at' => (int) $booking['updated_at'],
        'follow'     => pg_record_form_attributes('booking', $booking_id),
        'service'    => (string) $move_service['name'],
        'customer'   => (string) $booking['name'],
        'time'       => pg_booking_agenda_range($booking['start_at'], $booking['end_at'], true),
        'staff'      => pg_booking_agenda_staff_label($booking_staff, (int) $booking['staff_id']),
        'present'    => (int) $booking['staff_id'],
        'scoped'     => ($booking_scope !== null),
        'targets'    => $move_targets,
        'target'     => $move_target,
        'day'        => $move_day,
        'warning'    => ($move_target !== null) ? pg_booking_move_meeting_warning($booking, $booking_staff, $move_target) : '',
        'starts'     => $move_starts,
        'rooms'      => $booking['resources'] ?? '',
        'takes'      => pg_booking_agenda_takes($move_slots_service, (array) $move_starts, array_column($booking['rooms'] ?? array(), 'id')),
        'minutes'    => (int) $move_service['length_minutes'],
        'start'      => is_scalar($_GET['start_at'] ?? null) ? (int) $_GET['start_at'] : 0,
        'tell'       => empty($_GET['quiet']),
        'told'       => pg_booking_message_ahead_text($move_ways),
        'messages'   => pg_booking_messages_link($move_ways, $user),
        'token'      => get_token_field(),
    )) . '
    ' . get_date_picker_format() . pg_fields_script() . '
</main>' .
    output_footer();

    $liveform->remove_form();
    exit();
}

// An existing booking. The stored values come in unless a refused save left
// the typed ones; a final status posts no status field, the name always.
$typed = $liveform->field_in_session('name');

if (!$typed) {
    $liveform->assign_field_value('status', $booking['status']);
    $liveform->assign_field_value('name', $booking['name']);
    $liveform->assign_field_value('email', pg_privacy_shown_address($booking['email']));
    $liveform->assign_field_value('phone', $booking['phone']);
    $liveform->assign_field_value('notes', (string) $booking['notes']);
}

$badges = pg_booking_agenda_status_badges();
$status_options = array(h($badges[$booking['status']][0] ?? $booking['status']) => (string) $booking['status']);

foreach (pg_booking_agenda_moves_now($booking, $booking_now) as $to) {
    $status_options[h($badges[$to][0])] = $to;
}

// No-show and Done before the start: drawn disabled, the reason under the
// field (the server refuses them too).
$waiting_moves = pg_booking_agenda_moves_waiting($booking, $booking_now);

foreach (array_keys($waiting_moves) as $to) {
    $status_options[h($badges[$to][0])] = $to;
}

$final = (count($status_options) === 1);
$service_name = isset($booking_services[(int) $booking['service_id']]) ? $booking_services[(int) $booking['service_id']]['name'] : '';
$staff_name = pg_booking_agenda_staff_label($booking_staff, (int) $booking['staff_id']);
$staff_state = pg_booking_agenda_staff_state($booking_staff, (int) $booking['staff_id']);

// The customer card: the contact the booking's address belongs to, for
// those who may open contacts.
$contact_link = '';

if (((int) $user['role'] <= 2) || !empty($user['manage_contacts'])) {
    $contact_id = pg_booking_agenda_contact_id($booking);

    if ($contact_id > 0) {
        $contact_link = '<a class="pg-button pg-button-quiet pg-button-sm" href="edit_contact.php?id=' . (int) $contact_id . '"><span class="bi bi-person-vcard" aria-hidden="true"></span>' . h(lang('Customer card')) . '</a>';
    }
}

// The confirmation e-mail once more, with a manage link that opens. The
// button belongs to a form of its own: Enter in a field of the booking has
// to save, not send.
$link_button = pg_booking_link_again_open($booking, pg_booking_key(), $booking_now)
    ? '<button type="submit" name="submit_send_link" value="1" form="booking_link_form" class="pg-button pg-button-quiet pg-button-sm"><span class="bi bi-envelope" aria-hidden="true"></span>' . h(lang('Send the link again')) . '</button>'
    : '';

$facts = array(
    lang('Time')    => h(pg_booking_agenda_range($booking['start_at'], $booking['end_at'], true)) . (pg_booking_time_freed($booking) ? '<div class="small fg-secondary">' . h(lang('The remaining time was freed.')) . '</div>' : ''),
    (lang(array('string' => 'Service (booked)', 'if_known' => true)) ?? lang('Service')) => h($service_name),
    lang('Staff')   => h($staff_name) . (($staff_state !== '') ? '<div class="small fg-secondary">' . h($staff_state) . '</div>' : ''),
    lang('Source')  => h(pg_booking_agenda_source_label($booking['source'])),
    lang('Created') => h(pg_booking_agenda_time($booking['created_at'], true)),
);

// The rooms and devices: a select for a need with something to choose from,
// the rest as text.
$rooms_view = pg_booking_agenda_booking_needs($booking, $move_service, $booking_resources, $booking_now);
$rooms_text = $rooms_view['rest'];
$rooms_fields = '';
$rooms_open = array_filter($rooms_view['needs'], function ($need) {
    return count($need['options']) > 1;
});
$rooms_number = 0;

foreach ($rooms_view['needs'] as $group => $need) {
    $rooms_name = 'need_' . $group;

    if (!isset($rooms_open[$group])) {
        $rooms_text[] = (string) current($need['options']) . (($need['others'] && ($need['had'] > 0)) ? ' (' . lang('no other one is free') . ')' : '');
        continue;
    }

    // A choice that was taken meanwhile stands in the list no more.
    if (!$typed || !isset($need['options'][(int) $liveform->get_field_value($rooms_name)])) {
        $liveform->assign_field_value($rooms_name, (string) $need['had']);
    }

    $rooms_told = array_filter(array_intersect_key($booking_resources, $need['options']), function ($resource) {
        return (int) $resource['customer_sees'] === 1;
    });
    $rooms_fields .= $booking_field($rooms_name, (count($rooms_open) > 1) ? lang(array('string' => 'Room or device {var:1}', 'vars' => ++$rooms_number)) : lang('Room or device'), 'select',
        array('options' => array_map('strval', array_flip(array_map('h', $need['options'])))),
        $rooms_told ? lang('The customer is not written to about a change.') : '');
}

if ($rooms_text) {
    $facts[lang('Room or device')] = h(implode(', ', $rooms_text));
}

$rooms_faults = pg_booking_agenda_faults_html(pg_booking_agenda_room_faults($booking['rooms'] ?? array(), $booking_resources, $booking, $booking_now));

// The deposit: paid or not, when, and its order for those who may open orders.
$deposit = pg_booking_deposit_view(pg_booking_deposit_rows(array($booking))[0]);

if ($deposit['state'] !== 'none') {
    $order_label = h(lang('Order')) . ' ' . h(($deposit['order_number'] !== '') ? '#' . $deposit['order_number'] : '#' . $deposit['order_id']);
    $facts[lang(array('string' => 'Deposit (of a booking)', 'if_known' => true)) ?? lang('Deposit')] = '<span class="badge badge-subtle ' . pg_booking_deposit_tone($deposit) . '">' . h(pg_booking_deposit_label($deposit)) . '</span>'
        . (($deposit['paid_at'] > 0) ? (in_array($deposit['state'], array('paid', 'refund'), true) ? ' ' : '<br>' . h(lang('Paid')) . ': ') . h(pg_booking_agenda_time($deposit['paid_at'], true)) : '')
        . ((pg_booking_deposit_amounts($deposit) !== '') ? '<br>' . h(pg_booking_deposit_amounts($deposit)) : '')
        . (pg_booking_cancel_order_named($user) ? '<br><a href="view_order.php?id=' . (int) $deposit['order_id'] . '">' . $order_label . '</a>' : '')
        . (($deposit['state'] === 'refund')
            ? '<div class="small fg-secondary mt-4">' . h(lang('It was paid after its hold ran out, when the time had been taken. Get in touch with the customer: refund the deposit, or confirm this booking if its time is free again.')) . '</div>'
            : '');
}

// The status select; a move that waits is a disabled option (liveform has
// no option attributes) with its reason as the field's help, left out when
// a refused save already prints the same reason as the field's error.
$status_field = $booking_field('status', lang('Status'), 'select', array('options' => $status_options), $liveform->check_field_error('status') ? '' : implode(' ', array_unique($waiting_moves)));

foreach (array_keys($waiting_moves) as $to) {
    $status_field = preg_replace('/<option value="' . preg_quote(h($to), '/') . '"/', '$0 disabled', $status_field, 1);
}

// A stored number is called from its own box, as on the contact form.
$phone_field = $booking_field('phone', lang('Phone'), 'tel', array('maxlength' => '40', 'autocomplete' => 'off', 'aria-describedby' => 'booking_reach_help'));
$phone_call = pg_phone_call_address($booking['phone']);

if ($phone_call !== '') {
    $phone_field = preg_replace_callback('/<input[^>]*>/', function ($found) use ($phone_call) {
        return '<span class="pg-input">' . str_replace('class="form-control', 'class="', $found[0])
            . '<a class="pg-icon-button pg-icon-button-sm" href="' . h($phone_call) . '" aria-label="' . h(lang('Call this number')) . '"><span class="bi bi-telephone" aria-hidden="true"></span></a></span>';
    }, $phone_field, 1);
}

$facts_html = '';

foreach ($facts as $label => $value) {
    $facts_html .= '<dt class="col-5 fw-normal fg-secondary">' . h($label) . '</dt><dd class="col-7 text-break">' . $value . '</dd>';
}

// How the customer hears of a cancel. A booking already over is cancelled
// without a message to them.
$cancel_help = lang('Kept in the notes when the status becomes Cancelled.');
$cancel_link = '';

if (!pg_booking_cancel_tells_customer($booking, $booking_now)) {
    $cancel_help .= ' ' . lang('The booking has ended: cancelling corrects the record and sends the customer no message.');
} elseif (!in_array($booking['status'], array('held', 'cancelled'), true)) {
    $cancel_ways = pg_booking_message_ways_now('cancelled', $booking);
    $cancel_help .= ' ' . pg_booking_message_ahead_text($cancel_ways);
    $cancel_link = pg_booking_messages_link($cancel_ways, $user);
}

// The reason is kept only by a cancel, so it shows only while Cancelled is
// the chosen status.
$cancel_field = in_array('cancelled', $status_options, true) && ($booking['status'] !== 'cancelled')
    ? '<div id="booking_cancel_reason"' . (($liveform->get_field_value('status') === 'cancelled') ? '' : ' hidden') . '>' . $booking_field('cancel_reason', lang('Reason for cancelling'), 'textarea', array('rows' => '2'), $cancel_help, $cancel_link)
        // A save that was refused shows the switch as it was left.
        . pg_booking_cancel_order_html(pg_booking_cancel_order_read($booking), empty($liveform->get_field_value('cancel_order_shown')) || !empty($liveform->get_field_value('cancel_order')), pg_booking_cancel_order_named($user))
        . '</div>'
    : '';

// The switch that frees the remaining time of a booking marked done before its
// end is on until it is switched off; it shows only while Done is the chosen
// status, and a save that was refused shows it as it was left.
$free_field = (in_array('done', $status_options, true) && pg_booking_rest_can_be_freed($booking, 'done', $booking_now))
    ? '<div id="booking_free_rest"' . (($liveform->get_field_value('status') === 'done') ? '' : ' hidden') . '>'
        . pg_booking_free_rest_html($booking, $booking_now, empty($liveform->get_field_value('free_rest_shown')) || !empty($liveform->get_field_value('free_rest')))
        . '</div>'
    : '';

// Where it was talked about in the workspace, and the tasks about it.
$workspace_button = '';

if (defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED) {
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    $workspace_button = ws_record_button($user, 'booking', (int) $booking['id'], lang('Booking') . ' #' . (int) $booking['id'], 'pg-button pg-button-quiet pg-button-sm');
}

// "Move or hand over" beside Save, and above the form of a booking whose
// member takes no bookings any more.
$move_button = $move_open
    ? '<a class="pg-button pg-button-quiet" href="' . h(pg_booking_move_url($booking_id)) . '"><span class="bi bi-arrow-left-right" aria-hidden="true"></span>' . h(lang('Move or hand over')) . '</a>'
    : '';
$move_notice = ($move_open && ($booking_scope === null) && pg_booking_move_member_gone($booking_staff, (int) $booking['staff_id']))
    ? '<div class="alert theme-warning d-flex flex-wrap align-items-center gap-3 mb-7" role="status"><span class="flex-grow-1">' . h(lang(array('string' => '{var:1} no longer takes bookings. Hand this booking over.', 'vars' => array($staff_name)))) . '</span>' . $move_button . '</div>'
    : '';

// The record this screen shows, named to the top bar's "Ask the assistant".
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
pg_assistant_panel_subject('booking', (int) ($booking['id'] ?? 0));

echo
pg_page_shell(array(
    'title'               => lang('Booking') . ' #' . (int) $booking['id'],
    'extra classes'       => 'calendar pg-measure-edit',
    'icon'                => 'calendar',
    'heading'             => lang('Booking') . ' #' . (int) $booking['id'],
    'heading_description' => lang(array('string' => 'Times are in the site\'s time zone ({var:1}).', 'vars' => array($booking_zone))),
    'breadcrumb'          => array_merge($booking_breadcrumb, array(array('label' => lang('Booking') . ' #' . (int) $booking['id']))),
)) . '
<main id="content" class="container-fluid">
    ' . (($workspace_button !== '') ? pg_screen_toolbar(array('secondary' => array($workspace_button))) : '') . '
    ' . $liveform->output_errors() . '
    ' . $liveform->output_notices() . '
    ' . $booking_zone_note . '
    ' . $liveform->get_warnings() . '
    <div data-pg-records-part="notice">' . $move_notice . (($link_button !== '') ? '<form action="edit_booking.php" method="post" id="booking_link_form">
        ' . get_token_field() . '
        <input type="hidden" name="id" value="' . (int) $booking['id'] . '">
    </form>' : '') . '</div>
    <form action="edit_booking.php" method="post"' . pg_record_form_attributes('booking', $booking['id'], $typed) . '>
        ' . get_token_field() . '
        <input type="hidden" name="id" value="' . (int) $booking['id'] . '">
        <input type="hidden" name="updated_at_was" value="' . (int) $booking['updated_at'] . '">
        <div class="row">
            <div class="col-12 lg:col-8 2xl:col-9 order-1">
                <div class="card mb-7">
                    <div class="card-header bg-reset border-0 pg-title-section d-flex justify-content-between align-items-center flex-wrap gap-3"><h2 class="pg-title-section">' . h(lang('Customer')) . '</h2>' . '<div class="d-flex flex-wrap gap-3" data-pg-records-part="links">' . $link_button . $contact_link . '</div></div>
                    <div class="card-body">
                        ' . $booking_field('name', lang('Name'), 'text', array('maxlength' => '100', 'autocomplete' => 'off') + (pg_booking_agenda_without_customer($booking) ? array() : array('required' => 'required'))) . '
                        <div class="row g-5">
                            <div class="col-12 md:col-6">' . $booking_field('email', lang('E-mail'), 'email', array('maxlength' => '191', 'autocomplete' => 'off', 'aria-describedby' => 'booking_reach_help')) . '</div>
                            <div class="col-12 md:col-4" data-pg-records-part="phone">' . $phone_field . '</div>
                        </div>
                        <div class="form-text mb-5" id="booking_reach_help">' . h(lang('An e-mail address or a phone number is needed to reach the customer.')) . '</div>
                        ' . $booking_field('notes', lang('Notes'), 'textarea', array('rows' => '4')) . '
                    </div>
                </div>
            </div>
            <div class="col-12 lg:col-4 2xl:col-3 order-2">
                <div class="position-sticky" style="top:3.3rem;">
                    <div class="card mb-7" data-pg-records-part="booking">
                        <div class="card-header bg-reset border-0 pg-title-section d-flex justify-content-between align-items-center"><h2 class="pg-title-status">' . h(lang('Booking')) . '</h2>' . pg_booking_agenda_badge($booking['status']) . '</div>
                        <div class="card-body">
                            <dl class="row small mb-5">' . $facts_html . '</dl>' . (($rooms_faults !== '') ? '<div class="mb-5">' . $rooms_faults . '</div>' : '') . $rooms_fields . '
                            ' . ($final ? '<p class="small fg-secondary mb-0">' . h(lang('This status is final.')) . '</p>' : $status_field . $cancel_field . $free_field) . '
                        </div>
                    </div>
                </div>
            </div>
            ' . $booking_save_bar(lang('Save'), '<div class="d-contents" data-pg-records-part="move">' . $move_button . '</div>') . '
        </div>
    </form>
    <script>
        // Heard on the document: the card with the status is drawn again
        // when the booking changed meanwhile.
        document.addEventListener("change", function (event) {
            var reason = document.getElementById("booking_cancel_reason"),
                rest = document.getElementById("booking_free_rest");

            if (event.target.id !== "status") {
                return;
            }

            if (reason) {
                reason.hidden = (event.target.value !== "cancelled");
            }

            if (rest) {
                rest.hidden = (event.target.value !== "done");
            }
        });
    </script>
</main>' .
output_footer();

$liveform->remove_form();
