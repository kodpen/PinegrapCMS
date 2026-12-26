<?php

/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings - what the Bookings screen writes: the rows of
 * booking_services and booking_staff its cards drew, the rooms and devices and
 * what each service needs of them, and the booking_policy, booking_contact and
 * booking_texts rows of config_text.
 *
 * Runs in the scope of includes/settings/screen.php, after the token check and
 * after post_value() is defined. Every box is checked before anything is
 * written, so a refused save leaves every service, staff member and rule as
 * it was. Only the rows the cards drew are written: an id that is not a
 * service, or a staff block without its seen marker, is passed over.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_SETTINGS_ENTRY')) {
    exit;
}

// Before the upgrade the cards draw no control (includes/settings/bookings.php).
if (!function_exists('pg_booking_ready') || !pg_booking_ready()) {
    return;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resources.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resource_settings.php');

$booking_now = time();
$booking_today = date('Y-m-d');

$booking_resources_ready = pg_booking_resources_ready();

// A new service's needs, chosen before its name was typed, are not dropped
// without a word: the add drawer is then no longer blank.
$booking_need_posted = ($booking_resources_ready && isset($_POST['booking_need']) && is_array($_POST['booking_need'])) ? $_POST['booking_need'] : array();
$booking_need_new = isset($booking_need_posted['new']) && pg_booking_needs_any($booking_need_posted['new']);

// ── Services ──
$booking_known = pg_booking_settings_services();
$booking_posted = (isset($_POST['booking_service']) && is_array($_POST['booking_service'])) ? $_POST['booking_service'] : array();
$booking_service_rows = array();
$booking_service_new = array();

$booking_service_errors = array(
    'name'   => lang('Type a name for the service.'),
    'length' => lang('A service lasts from 5 to 1440 minutes.'),
    'price'  => lang('The price is too large.'),
    'deposit' => lang('The deposit must be a part of the price: no more than the price, and only for a service with a price.'),
    'deposit_product' => lang('Choose the product the deposit is charged as.'),
    'hours'  => lang('Type the hours in which the service can be booked.'),
);

foreach ($booking_posted as $key => $row) {

    $key = (string) $key;

    if ($key === 'new') {
        if (!is_array($row) || (pg_booking_settings_service_blank($row) && !$booking_need_new)) {
            unset($booking_need_posted['new']);
            continue;
        }
    } elseif ((preg_match('/^[1-9]\d*$/', $key) !== 1) || !isset($booking_known[(int) $key])) {
        continue;
    }

    $answer = pg_booking_settings_service_clean($row);

    if ($answer['error'] === 'hours') {
        $answer['error'] = 'h1a';
        $booking_service_errors['h1a'] = $booking_service_errors['hours'];
    }

    if ($answer['error'] !== '') {
        $liveform->mark_error('booking_service[' . $key . '][' . $answer['error'] . ']', $booking_service_errors[$answer['error']] ?? lang('Type a time, and an end after the start.'));
        pg_settings_drawer_refused(pg_booking_settings_error_drawer('booking_service', $key, $answer['error']));
    } elseif ($key === 'new') {
        $booking_service_new[] = $answer['values'];
    } else {
        $booking_service_rows[(int) $key] = $answer['values'];
    }
}

// ── Rooms and equipment, and what a service needs ──
// Only the drawers that were opened are posted; the others stay as they are.
$booking_resources = pg_booking_resources();
$booking_resource_rows = pg_booking_resources_checked($booking_resources_ready ? ($_POST['booking_resource'] ?? array()) : array(), $booking_resources, $booking_today, (bool) post_value('booking_resource_add_save'));
$booking_resource_places = pg_booking_resources_places(post_value('booking_resource_order'), $booking_resources);

$booking_resource_errors = array(
    'name'    => lang('Type a name for the room or device.'),
    'twice'   => lang('Another room or device has this name: give each its own.'),
    'unknown' => lang('This room or device is no longer there. Open Bookings again.'),
    'days'    => lang('A row of the days out of use is not right: the first day must be a date, the last day not before it, and the hours must end after they start.'),
    'long'    => lang('A row of the days out of use covers a year at most. Split a longer time into rows of up to a year, or switch off Can be booked.'),
);

foreach ($booking_resource_rows['errors'] as $refused) {
    $liveform->mark_error('booking_resource[' . $refused[0] . '][' . $refused[1] . ']' . (($refused[1] === 'x_from') ? '[]' : ''), $booking_resource_errors[$refused[2]]);
    pg_settings_drawer_refused(pg_booking_resource_drawer($refused[0]));
}

$booking_need_rows = pg_booking_needs_checked($booking_need_posted, array_keys($booking_known), pg_booking_service_needs(array_keys($booking_known)), $booking_resources);

$booking_need_errors = array(
    'empty'   => lang('Choose at least one room or device, or remove this need.'),
    'unknown' => lang('This room or device is no longer there. Open Bookings again.'),
    'many'    => lang(array('string' => 'A service has {var:1} needs at most.', 'vars' => PG_BOOKING_NEEDS_MAX)),
);

foreach ($booking_need_rows['errors'] as $refused) {
    $liveform->mark_error('booking_need[' . $refused[0] . '][' . $refused[1] . '][]', ($refused[2] === 'twice')
        ? h(lang(array('string' => '{var:1} stands in two needs of this service: leave it in one.', 'vars' => $refused[3])))
        : $booking_need_errors[$refused[2]]);
    pg_settings_drawer_refused(pg_booking_settings_service_drawer($refused[0]));
}

// A service nobody takes is offered by its rooms and devices alone.
$booking_unstaffed = pg_booking_settings_unstaffed($booking_service_rows + ($booking_service_new ? array('new' => $booking_service_new[0]) : array()), $booking_known);

if ($booking_unstaffed && !$booking_need_rows['errors']) {
    foreach (pg_booking_needs_missing($booking_unstaffed, $booking_need_rows['needs'], pg_booking_service_needs(array_keys($booking_known))) as $key) {
        $liveform->mark_error('booking_service[' . $key . '][alone]', lang('A service no staff member takes needs a room or device: add one under Needs, or let staff members take it.'));
        pg_settings_drawer_refused(pg_booking_settings_service_drawer($key));
    }
}

// ── Staff ──
$booking_staff = pg_booking_settings_staff();
$booking_service_ids = array_values(array_diff(array_map('intval', array_keys($booking_known)), $booking_unstaffed));
$booking_posted = (isset($_POST['booking_staff']) && is_array($_POST['booking_staff'])) ? $_POST['booking_staff'] : array();
$booking_staff_rows = array();
$booking_staff_remove = 0;

foreach ($booking_posted as $user_id => $row) {

    if (!is_array($row) || empty($row['seen']) || (preg_match('/^[1-9]\d*$/', (string) $user_id) !== 1) || !isset($booking_staff[(int) $user_id])) {
        continue;
    }

    // Remove, on the row of a member whose panel account was deleted or
    // switched off: refused while a booking of theirs is still ahead, so no
    // booking to come loses its staff member. The rest of the save goes on.
    if (!empty($row['remove'])) {

        $member = $booking_staff[(int) $user_id];

        if ($member['account'] === '') {
            continue;
        }

        if (pg_booking_settings_upcoming_bookings((int) $member['id'], $booking_now) > 0) {
            $liveform->mark_error('booking_staff[' . (int) $user_id . '][enabled]', lang('This staff member still has bookings ahead: cancel them in Bookings, then remove the member.'));
            pg_settings_drawer_refused(pg_booking_settings_error_drawer('booking_staff', (int) $user_id, 'enabled'));
        } else {
            $booking_staff_remove = (int) $user_id;
        }

        continue;
    }

    $name = 'booking_staff[' . (int) $user_id . ']';
    $hours = pg_booking_settings_hours_from_fields($row);

    foreach ($hours['bad'] as $box) {
        $liveform->mark_error($name . '[' . $box . ']', lang('Type a time, and an end after the start.'));
        pg_settings_drawer_refused(pg_booking_settings_error_drawer('booking_staff', (int) $user_id, $box));
    }

    $list = function ($key) use ($row) {
        return (isset($row[$key]) && is_array($row[$key])) ? array_values($row[$key]) : array();
    };

    $exceptions = pg_booking_settings_exceptions_from_rows($list('x_from'), $list('x_to'), $list('x_open'), $list('x_close'), $booking_today);

    if ($exceptions['bad']) {
        $liveform->mark_error($name . '[x_from][]', lang('A day off or special hours row is not right: the first day must be a date, the last day not before it, and the hours must end after they start.'));
        pg_settings_drawer_refused(pg_booking_settings_error_drawer('booking_staff', (int) $user_id, 'x_from'));
    } elseif ($exceptions['long']) {
        // A longer time off was cut at a year without a word; it is refused.
        $liveform->mark_error($name . '[x_from][]', lang('A day off or special hours row covers a year at most. Split a longer time off into rows of up to a year, or switch off Takes bookings.'));
        pg_settings_drawer_refused(pg_booking_settings_error_drawer('booking_staff', (int) $user_id, 'x_from'));
    }

    $booking_staff_rows[(int) $user_id] = array(
        'service_ids' => pg_booking_settings_service_ids(isset($row['services']) ? $row['services'] : array(), $booking_service_ids),
        'hours'       => $hours['hours'],
        'exceptions'  => $exceptions['exceptions'],
        'enabled'     => !empty($row['enabled']) ? 1 : 0,
    );
}

// A user picked to be added must be a panel user who is not staff yet.
$booking_add = (int) post_value('booking_staff_add');

$booking_candidates = ($booking_add > 0) ? pg_booking_settings_candidates($booking_staff) : array();

if (($booking_add > 0) && !isset($booking_candidates[$booking_add])) {
    $liveform->mark_error('booking_staff_add', lang('Choose a panel user who does not take bookings yet.'));
    pg_settings_drawer_refused(pg_booking_settings_error_drawer('booking_staff_add', '', ''));
} elseif (($booking_add <= 0) && post_value('booking_staff_add_save')) {
    // The add drawer's own Save with nobody chosen: with the pane's Save the
    // same empty picker says nobody is being added.
    $liveform->mark_error('booking_staff_add', lang('Choose the panel user to add.'));
    pg_settings_drawer_refused(pg_booking_settings_error_drawer('booking_staff_add', '', ''));
}

// The new member's weekly hours are the add drawer's grid as it was posted,
// checked as a member's grid is; without the grid, the hours it is
// prefilled with.
$booking_add_hours = array();

if ($booking_add > 0) {

    $booking_add_grid = (isset($_POST['booking_staff']['new']) && is_array($_POST['booking_staff']['new'])) ? $_POST['booking_staff']['new'] : null;

    if ($booking_add_grid === null) {
        $booking_add_own = pg_booking_settings_own_workdays(array($booking_add));
        $booking_add_hours = pg_booking_settings_new_member_hours($booking_add_own[$booking_add] ?? 0, pg_booking_settings_workweek());
    } else {
        $hours = pg_booking_settings_hours_from_fields($booking_add_grid);

        foreach ($hours['bad'] as $box) {
            $liveform->mark_error('booking_staff[new][' . $box . ']', lang('Type a time, and an end after the start.'));
            pg_settings_drawer_refused(pg_booking_settings_error_drawer('booking_staff', 'new', $box));
        }

        $booking_add_hours = $hours['hours'];
    }
}

// ── Booking rules and the widget's texts ──
// An emptied number box keeps its stored value; one that is not a whole
// number inside its bounds is refused rather than saved as its lowest value.
$booking_numbers = pg_booking_settings_policy_numbers(array(
    'lead_minutes' => post_value('booking_lead_minutes'),
    'horizon_days' => post_value('booking_horizon_days'),
    'hold_minutes' => post_value('booking_hold_minutes'),
    'cancel_hours' => post_value('booking_cancel_hours'),
), pg_booking_policy());

foreach ($booking_numbers['bad'] as $key => $range) {
    $liveform->mark_error('booking_' . $key, lang(array('string' => 'Type a whole number from {var:1} to {var:2}.', 'vars' => $range)));
}

// A lead time as long as the horizon leaves the widget no time to offer.
if (!$booking_numbers['bad'] && pg_booking_settings_lead_beyond_horizon($booking_numbers['values']['lead_minutes'], $booking_numbers['values']['horizon_days'])) {
    $liveform->mark_error('booking_lead_minutes', lang('The lead time must be shorter than the booking horizon, or no time can be booked.'));
}

// A Reminders figure the reader would drop is refused, not saved as fewer
// reminders.
if (pg_booking_settings_reminders_bad((string) post_value('booking_reminder_hours'))) {
    $liveform->mark_error('booking_reminder_hours', lang('Type up to three whole numbers from 1 to 168, separated by commas.'));
}

$booking_policy = pg_booking_settings_policy_clean(array(
    'lead_minutes'   => $booking_numbers['values']['lead_minutes'],
    'horizon_days'   => $booking_numbers['values']['horizon_days'],
    'cancel_hours'   => $booking_numbers['values']['cancel_hours'],
    'reschedule'     => post_value('booking_reschedule') ? 1 : 0,
    'hold_minutes'   => $booking_numbers['values']['hold_minutes'],
    'reminder_hours' => (string) post_value('booking_reminder_hours'),
    'auto_confirm'   => post_value('booking_auto_confirm') ? 1 : 0,
    'step_minutes'   => post_value('booking_step_minutes'),
));

$booking_texts_before = pg_booking_texts();
$booking_texts = array();

foreach (array_keys(pg_booking_settings_text_fields()) as $key) {
    $booking_texts[$key] = (string) post_value('booking_text_' . $key);
}

$booking_texts = pg_booking_settings_texts_clean($booking_texts);

$booking_contact = pg_booking_contact_posted(post_value('booking_contact_email'), post_value('booking_contact_phone'));

foreach ($booking_contact['errors'] as $key => $refusal) {
    $liveform->mark_error('booking_contact_' . $key, $refusal);
}

if ($liveform->check_form_errors()) {
    return;
}

// Each write says whether it went through: a failed query returns false
// without a word, and the screen then said Saved over unchanged rows.
$booking_written = pg_booking_settings_save_services(pg_booking_settings_services_to_write($booking_service_rows, $booking_known), $booking_service_new, $booking_now);

$booking_resources_written = pg_booking_resources_save($booking_resource_rows['rows'], $booking_resource_rows['new'], $booking_resource_places, $booking_now);

foreach ($booking_need_rows['needs'] as $service_id => $booking_need_list) {

    if ($service_id === 'new') {
        $service_id = $booking_service_new ? pg_booking_needs_new_service($booking_service_new[0]['name'], $booking_now) : 0;
    }

    $booking_resources_written = pg_booking_needs_save($service_id, $booking_need_list) && $booking_resources_written;
}

// Translate on save: the services that are new or whose texts changed go to
// the engine.
if (function_exists('pg_tr_owner_auto_saved')) {
    foreach (pg_booking_settings_services_changed($booking_known, pg_booking_settings_services()) as $service_id) {
        pg_tr_owner_auto_saved('booking_service', $service_id, (int) $user['id']);
    }
}

$booking_enabled_services = array();

foreach ($booking_known as $service_id => $service) {
    if (in_array((int) $service_id, $booking_service_ids, true)
        && (isset($booking_service_rows[(int) $service_id]) ? $booking_service_rows[(int) $service_id]['enabled'] : !empty($service['enabled']))) {
        $booking_enabled_services[] = (int) $service_id;
    }
}

$booking_written = pg_booking_settings_save_staff($booking_staff_rows, $booking_add, $booking_enabled_services, $booking_now, $booking_add_hours) && $booking_written;

if ($booking_staff_remove > 0) {
    $booking_written = pg_booking_settings_remove_staff($booking_staff_remove) && $booking_written;
}

// A day off keeps new bookings away only: what is booked already is named.
foreach (pg_booking_settings_time_off_warnings($booking_staff, $booking_written ? $booking_staff_rows : array(), $booking_now) as $booking_warning) {
    $liveform->add_warning(h($booking_warning));
}

if (!$booking_written) {
    $liveform->add_warning(lang('Some services or staff members could not be saved. Open Bookings again to see what was kept.'));
}

if (!$booking_resources_written) {
    $liveform->add_warning(lang('Some rooms, devices or needs could not be saved. Open Bookings again to see what was kept.'));
}

// Translate on save: once the texts a visitor reads are written, they are
// read again with the services, in one job a language.
if (!pg_config_text_save('booking_policy', json_encode($booking_policy))
    || (isset($_POST['booking_contact_email']) && !pg_config_text_save('booking_contact', array_filter($booking_contact['contact'], 'strlen') ? json_encode($booking_contact['contact'], JSON_UNESCAPED_UNICODE) : ''))
    || !pg_config_text_save('booking_texts', $booking_texts ? json_encode($booking_texts, JSON_UNESCAPED_UNICODE) : '')) {
    $liveform->add_warning(lang('The booking rules could not be saved: the settings texts table is missing. Run the upgrade.'));
} elseif (pg_booking_widget_texts_changed($booking_texts_before, $booking_texts) && pg_tr_ready() && ($booking_auto = pg_tr_auto_languages())) {
    pg_tr_load();
    pg_tr_auto_update($booking_auto, 'group:services', (int) $user['id']);
}

// The button of the Messages row: the reminder's e-mail, which no booking
// makes by itself.
if (!empty($_POST['booking_reminder_mail']) && pg_booking_mail_profile_due('booking_reminder', true)) {
    if (pg_booking_mail_profile_ensure('booking_reminder', (int) $user['id'], true) > 0) {
        $liveform->add_notice(lang('The reminder e-mail is made and switched on. Change its words in Communication, Automatic sends.'));
    } else {
        $liveform->add_warning(lang('The reminder e-mail could not be made. Check that the site has an e-mail address in its settings.'));
    }
}
