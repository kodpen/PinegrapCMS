<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The calendar event form, shared by the create and the edit screens.
 *
 * Both screens check a submitted event the same way: the schedule (all day or
 * date and time), the repeat settings, the chosen locations against the other
 * events booked there for every repeating instance, at least one calendar the
 * user may post to, and the reservation fields. That check used to be written
 * out twice; add_calendar_event.php and edit_calendar_event.php now call
 * pg_calendar_event_form_validate(), and the edit screen passes the event's id
 * so the event does not collide with itself and its cancelled instances
 * (calendar_event_exceptions) are not checked.
 *
 * The form's cards are drawn here too (pg_calendar_event_form_cards(), from
 * the lists of pg_calendar_event_form_choices()); the screens keep their
 * gates, the form tag, their hidden fields and the buttons.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/calendar_event_kinds_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');

// The fields the form draws as lists, one box a ticket kind
// (pg_request_refuse_lists()).
if (!defined('PG_CALENDAR_EVENT_LISTS')) {
    define('PG_CALENDAR_EVENT_LISTS', array('kind_product' => 1, 'kind_places' => 1, 'kind_max' => 1));
}

// The largest count the nine-digit spots fields take.
if (!defined('PG_CALENDAR_EVENT_MAX_NUMBER')) {
    define('PG_CALENDAR_EVENT_MAX_NUMBER', 999999999);
}

// The most repeats ("Up To") a calendar event takes. A larger count built
// every instance and checked each one against its rooms, so the save ran out
// of memory or time. Events stored with a larger count before the limit keep
// it and still show; their edit screen asks for a lower one.
if (!defined('PG_CALENDAR_EVENT_MAX_REPEATS')) {
    define('PG_CALENDAR_EVENT_MAX_REPEATS', 999);
}

/**
 * Whether a typed number is a whole number from $min to $max: digits only,
 * so a sign, a decimal separator or a letter is refused.
 *
 * @param mixed $value
 * @param int   $min
 * @param int   $max
 * @return bool
 */
function pg_calendar_event_whole_number_ok($value, $min, $max)
{
    if (!is_scalar($value)) {
        return false;
    }

    $value = trim((string) $value);

    if (($value === '') || !ctype_digit($value) || (strlen(ltrim($value, '0')) > 10)) {
        return false;
    }

    return ((int) $value >= $min) && ((int) $value <= $max);
}

/**
 * What is wrong with a typed repeat count: '' when it is a whole number from
 * 1 to PG_CALENDAR_EVENT_MAX_REPEATS, 'too_many' for a larger whole number,
 * 'invalid' otherwise.
 *
 * @param mixed $value
 * @return string
 */
function pg_calendar_event_repeat_number_error($value)
{
    if (pg_calendar_event_whole_number_ok($value, 1, PG_CALENDAR_EVENT_MAX_REPEATS)) {
        return '';
    }

    if (pg_calendar_event_whole_number_ok($value, PG_CALENDAR_EVENT_MAX_REPEATS + 1, PG_CALENDAR_EVENT_MAX_NUMBER)) {
        return 'too_many';
    }

    return 'invalid';
}

/**
 * The repeat count field's maxlength: three digits, or the length of a larger
 * count stored before the limit, so the field shows that count whole (the
 * input mask would cut it to three digits and save it lowered without a
 * word) and the save asks for it to be lowered.
 *
 * @param mixed $value the stored or posted count
 * @return string
 */
function pg_calendar_event_repeat_number_maxlength($value)
{
    $length = strlen((string) PG_CALENDAR_EVENT_MAX_REPEATS);

    if (pg_calendar_event_repeat_number_error($value) === 'too_many') {
        $length = strlen(ltrim(trim((string) $value), '0'));
    }

    return (string) $length;
}

/**
 * The event's start and end as the location check reads them: 'Y-m-d H:i',
 * from the values as entered in the site's date order (an all day event
 * carries 12:00 AM and 11:59 PM).
 *
 * @param string $start_time
 * @param string $end_time
 * @return array  'start' and 'end'
 */
function pg_calendar_event_form_check_window($start_time, $end_time)
{
    return array(
        'start' => prepare_form_data_for_input($start_time, 'date and time'),
        'end' => prepare_form_data_for_input($end_time, 'date and time'),
    );
}

/**
 * Finds, for each chosen location, the first booking that clashes with an
 * instance of a repeating event.
 *
 * Each instance starts on its own date at the event's start time and ends at
 * the event's end time as many days later as the event's end is after its
 * start (pg_calendar_occurrence_window()), so an overnight or multi-day
 * event is checked to its real end. An instance cancelled on its own
 * ($exceptions, instance numbers) is skipped.
 *
 * Every instance is checked, but each location's bookings are read once
 * ($bookings, from the first instance's start to the last one's end) and
 * walked once beside the instances, both in start order: the cost grows with
 * the instances plus the bookings, not with their product. A booking clashes
 * when it starts before an instance ends and ends after it starts; one that
 * only touches an instance does not.
 *
 * @param array    $dates      instance number => 'Y-m-d' (pg_calendar_event_recurrence_dates())
 * @param array    $exceptions instance numbers to skip
 * @param array    $locations  the chosen locations (id, name)
 * @param string   $start      the event's start, 'Y-m-d H:i'
 * @param string   $end        the event's end, 'Y-m-d H:i'
 * @param callable $bookings   function ($location, $from, $until): array of
 *                             array(start timestamp, end timestamp, event id)
 * @return array  location id => id of the event holding it, only for taken locations
 */
function pg_calendar_event_form_instance_conflicts(array $dates, array $exceptions, array $locations, $start, $end, callable $bookings)
{
    $skipped = array_flip(array_map('strval', $exceptions));
    $instances = array();

    foreach ($dates as $i => $instance_date) {
        if (isset($skipped[(string) $i])) {
            continue;
        }

        $instances[] = pg_calendar_occurrence_window($instance_date, $start, $end);
    }

    $taken = array();

    if (!$instances) {
        return $taken;
    }

    // Instances come in date order and all last as long, so their ends rise
    // with their starts: a booking that starts before one instance's end
    // starts before every later one's.
    usort($instances, function ($a, $b) {
        return $a[0] - $b[0];
    });

    $from = $instances[0][0];
    $until = $instances[count($instances) - 1][1];

    foreach ($locations as $location) {
        $windows = $bookings($location, $from, $until);

        usort($windows, function ($a, $b) {
            return $a[0] - $b[0];
        });

        $next = 0;
        $count = count($windows);
        $latest_end = null;
        $latest_id = null;

        foreach ($instances as $instance) {
            // Take in every booking that starts before this instance ends,
            // keeping the one that ends last.
            while (($next < $count) && ($windows[$next][0] < $instance[1])) {
                if (($latest_end === null) || ($windows[$next][1] > $latest_end)) {
                    $latest_end = $windows[$next][1];
                    $latest_id = $windows[$next][2];
                }

                $next++;
            }

            if (($latest_end !== null) && ($latest_end > $instance[0])) {
                $taken[(string) $location['id']] = (string) $latest_id;
                break;
            }
        }
    }

    return $taken;
}

/**
 * The bookings of a location from $from to $until, as
 * pg_calendar_event_form_instance_conflicts() reads them: every other event
 * held there, a repeating one expanded only up to $until, its own cancelled
 * instances left out. Two queries, whatever the number of instances.
 *
 * @param string $location_id
 * @param string $calendar_event_id the event being edited ('0' for a new one), left out
 * @param int    $from              timestamp
 * @param int    $until             timestamp
 * @return array  array(start timestamp, end timestamp, event id) per booking
 */
function pg_calendar_event_form_location_bookings($location_id, $calendar_event_id, $from, $until)
{
    $result = db_q(
        "SELECT
            calendar_events.id,
            calendar_events.start_time,
            calendar_events.end_time,
            calendar_events.recurrence,
            calendar_events.recurrence_number,
            calendar_events.recurrence_type,
            calendar_events.recurrence_day_sun,
            calendar_events.recurrence_day_mon,
            calendar_events.recurrence_day_tue,
            calendar_events.recurrence_day_wed,
            calendar_events.recurrence_day_thu,
            calendar_events.recurrence_day_fri,
            calendar_events.recurrence_day_sat,
            calendar_events.recurrence_month_type
        FROM calendar_events
        JOIN calendar_events_calendar_event_locations_xref ON calendar_events.id = calendar_events_calendar_event_locations_xref.calendar_event_id
        WHERE
            (calendar_events_calendar_event_locations_xref.calendar_event_location_id = ?)
            AND (calendar_events.id != ?)",
        array((string) $location_id, (string) $calendar_event_id)) or output_error('Query failed.');

    $events = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $events[$row['id']] = $row;
    }

    $exceptions = array();

    if ($events) {
        $result = db_q(
            "SELECT calendar_event_exceptions.calendar_event_id, calendar_event_exceptions.recurrence_number
            FROM calendar_event_exceptions
            JOIN calendar_events_calendar_event_locations_xref ON calendar_event_exceptions.calendar_event_id = calendar_events_calendar_event_locations_xref.calendar_event_id
            WHERE calendar_events_calendar_event_locations_xref.calendar_event_location_id = ?",
            array((string) $location_id));

        while ($result && ($row = mysqli_fetch_assoc($result))) {
            $exceptions[$row['calendar_event_id']][(string) (int) $row['recurrence_number']] = true;
        }
    }

    return pg_calendar_event_form_booking_windows($events, $exceptions, $from, $until);
}

/**
 * The times a location is held from $from to $until by the given events
 * (pg_calendar_event_form_location_bookings() reads them): a repeating event
 * expanded only up to $until without the instances removed from the
 * calendar, the first one included, as check_calendar_event_location_availability()
 * and the calendar leave them out; a one-off event whole, whatever exception
 * rows were left from when it repeated. Pure.
 *
 * @param array $events     id => calendar_events row
 * @param array $exceptions event id => array(instance number => true)
 * @param int   $from       timestamp
 * @param int   $until      timestamp
 * @return array  array(start timestamp, end timestamp, event id) per booking
 */
function pg_calendar_event_form_booking_windows(array $events, array $exceptions, $from, $until)
{
    $until_date = date('Y-m-d', $until);
    $windows = array();

    foreach ($events as $id => $event) {
        $start_date = substr((string) $event['start_time'], 0, 10);

        // An unknown repeat type was never expanded: the event alone.
        $repeating = ((string) $event['recurrence'] === '1');
        $repeats = ($repeating && in_array((string) $event['recurrence_type'], array('day', 'week', 'month', 'year'), true))
            ? (int) $event['recurrence_number'] : 0;

        $dates = pg_calendar_event_recurrence_dates($start_date, $repeats, $event['recurrence_type'], array(
            'sun' => $event['recurrence_day_sun'],
            'mon' => $event['recurrence_day_mon'],
            'tue' => $event['recurrence_day_tue'],
            'wed' => $event['recurrence_day_wed'],
            'thu' => $event['recurrence_day_thu'],
            'fri' => $event['recurrence_day_fri'],
            'sat' => $event['recurrence_day_sat'],
        ), $event['recurrence_month_type'], $until_date);

        foreach ($dates as $i => $date) {
            if ($repeating && isset($exceptions[$id][(string) $i])) {
                continue;
            }

            $window = pg_calendar_occurrence_window($date, $event['start_time'], $event['end_time']);

            if (($window[1] > $from) && ($window[0] < $until)) {
                $windows[] = array($window[0], $window[1], (string) $id);
            }
        }
    }

    return $windows;
}

/**
 * Marks a location as taken by another event, named only when the user may
 * open it.
 *
 * @return void
 */
function pg_calendar_event_form_mark_location_taken($liveform, $calendar_event_location, $taken_by)
{
    if (validate_calendar_event_access($taken_by) == false) {
        $existing_calendar_name_statement = '';
    } else {
        $result = db_q("SELECT name FROM calendar_events WHERE id = ?", array((string) $taken_by)) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);
        $existing_calendar_name_statement = lang(array('string'=>' by the event, {var:1}','vars'=>h($row['name'])));
    }

    $liveform->mark_error('calendar_event_location_' . $calendar_event_location['id'], lang(array('string'=>'The location, {var:1}, is already in use during this time{var:2}. Please choose a different time or location.','vars'=>array(h($calendar_event_location['name']),$existing_calendar_name_statement) )) );
}

/**
 * Marks a location as taken when another event holds it during the given time.
 *
 * The other event is named only when the user may open it.
 *
 * @return bool  True when the location is taken
 */
function pg_calendar_event_form_check_location($liveform, $calendar_event_location, $start, $end, $calendar_event_id)
{
    $check_availability = check_calendar_event_location_availability($calendar_event_location['id'], $start, $end, escape($calendar_event_id));

    if ($check_availability == 'available') {
        return false;
    }

    pg_calendar_event_form_mark_location_taken($liveform, $calendar_event_location, $check_availability);

    return true;
}

/**
 * Whether saving the form clears the event's removed instances: the stored
 * first day or repeat pattern differs from the posted one, so the instance
 * numbers would point at other days (pg_calendar_event_exceptions_moved()).
 * The room check then checks every instance, and edit_calendar_event.php
 * deletes the removed ones. False when the event is not found.
 *
 * @param liveform $liveform          the posted form
 * @param mixed    $calendar_event_id the edited event
 * @param string   $posted_start      the posted start, 'Y-m-d H:i'
 * @return bool
 */
function pg_calendar_event_form_exceptions_cleared($liveform, $calendar_event_id, $posted_start)
{
    $result = db_q(
        "SELECT start_time, recurrence_type, recurrence_month_type,
            recurrence_day_sun, recurrence_day_mon, recurrence_day_tue, recurrence_day_wed,
            recurrence_day_thu, recurrence_day_fri, recurrence_day_sat
        FROM calendar_events
        WHERE id = ?", array((string) $calendar_event_id));
    $row = $result ? mysqli_fetch_assoc($result) : null;

    if (!$row) {
        return false;
    }

    $stored = array(
        'start_time' => $row['start_time'],
        'recurrence_type' => $row['recurrence_type'],
        'recurrence_month_type' => $row['recurrence_month_type'],
        'recurrence_days' => array(),
    );
    $posted = array(
        'start_time' => (string) $posted_start,
        'recurrence_type' => $liveform->get_field_value('recurrence_type'),
        'recurrence_month_type' => $liveform->get_field_value('recurrence_month_type'),
        'recurrence_days' => array(),
    );

    foreach (array('sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat') as $day) {
        $stored['recurrence_days'][$day] = $row['recurrence_day_' . $day];
        $posted['recurrence_days'][$day] = $liveform->get_field_value('recurrence_day_' . $day);
    }

    return pg_calendar_event_exceptions_moved($stored, $posted);
}

/**
 * The product a stored event sells its reservations with.
 *
 * @param int|string $calendar_event_id the event being edited, 0 for a new one
 * @return string the product's id, '' for none
 */
function pg_calendar_event_form_stored_product($calendar_event_id)
{
    if ((int) $calendar_event_id <= 0) {
        return '';
    }

    $result = db_q("SELECT product_id FROM calendar_events WHERE id = ?", array((string) $calendar_event_id));
    $row = $result ? mysqli_fetch_assoc($result) : null;

    return ((int) ($row['product_id'] ?? 0) > 0) ? (string) $row['product_id'] : '';
}

/**
 * The Reservation Product select's options. Every product needs the shop:
 * while it is switched off only the one the stored event has is left, marked.
 *
 * @param array     $options label => product id, '' for the empty choice
 * @param string    $stored  the stored event's product, '' for none
 * @param bool|null $shop_on null reads the site's switch
 * @return array label => product id
 */
function pg_calendar_event_form_product_options(array $options, $stored, $shop_on = null)
{
    if (!pg_shop_off($shop_on)) {
        return $options;
    }

    $options = array_map('strval', $options);

    return pg_shop_choices($options, array_values(array_diff($options, array(''))), $stored, $shop_on);
}

/**
 * Whether the Reservation Product is searched on the server: the user may
 * ask the picker for products and the shop is on. The others get the select.
 *
 * @param array     $user    The signed-in user (validate_user())
 * @param bool|null $shop_on null reads the site's switch
 * @return bool
 */
function pg_calendar_event_form_product_searched($user, $shop_on = null)
{
    return !pg_shop_off($shop_on)
        && (pg_picker_access_verdict('product', $user['role'], pg_picker_role_rights('product', $user)) === 'ok');
}

/**
 * The Reservation Product field: a picker field that carries only the chosen
 * product, or a select of every product for a user the picker refuses and
 * while the shop is off. The stored event's own product stays in the picker
 * field and is posted however it is, a deleted one too, so an event can be
 * saved without its product being chosen again.
 *
 * @param liveform   $liveform
 * @param array      $user    The signed-in user (validate_user())
 * @param string     $stored  the stored event's product, '' for none
 * @param int|string $product_id the product the select lists though it is binned, 0 for none
 * @param array      $kind    name, id and value of the field of a further
 *                            ticket kind; empty for the event's own product
 * @return string
 */
function pg_calendar_event_form_product_field($liveform, $user, $stored, $product_id, array $kind = array())
{
    if ($kind) {
        if (pg_calendar_event_form_product_searched($user)) {
            return pg_picker_product_field($kind['name'], $kind['value'], $stored, array('id' => $kind['id'], 'aria_required' => true, 'describedby' => 'product_id_help'));
        }

        $options = '';

        foreach (pg_calendar_event_form_product_options(get_product_options(true, $product_id), $stored) as $label => $value) {
            $options .= '<option value="' . h((string) $value) . '"' . (((string) $value === (string) $kind['value']) ? ' selected' : '') . '>' . h((string) $label) . '</option>';
        }

        return '<select class="form-control" name="' . h($kind['name']) . '" id="' . h($kind['id']) . '" aria-required="true" aria-describedby="product_id_help">' . $options . '</select>';
    }

    if (!pg_calendar_event_form_product_searched($user)) {
        return $liveform->output_field(array('type'=>'select', 'name'=>'product_id', 'id'=>'product_id', 'class'=>'form-control', 'aria-required'=>'true', 'aria-describedby'=>'product_id_help', 'options'=>pg_calendar_event_form_product_options(get_product_options(true, $product_id), $stored)));
    }

    $value = $liveform->get_field_value('product_id');
    $options = array('invalid' => $liveform->check_field_error('product_id'), 'aria_required' => true, 'describedby' => 'product_id_help');

    if (($stored !== '') && is_scalar($value) && ((string) $value === $stored)) {
        return pg_picker_field('product', 'product_id', $value, $options + array(
            'title' => lang('Choose a product'),
            'browse' => false));
    }

    return pg_picker_product_field('product_id', $value, $stored, $options);
}

/**
 * Whether the save refuses a Reservation Product: the shop is switched off
 * and the stored event does not have the product already.
 *
 * @param mixed     $product_id the product sent
 * @param string    $stored     the stored event's product, '' for none
 * @param bool|null $shop_on    null reads the site's switch
 * @return bool
 */
function pg_calendar_event_form_product_refused($product_id, $stored, $shop_on = null)
{
    $product_id = is_scalar($product_id) ? (string) $product_id : '';

    if (($product_id === '') || ($product_id === '0')) {
        return false;
    }

    return pg_shop_choice_refused($product_id, array($product_id), $stored, $shop_on);
}

/**
 * Checks a submitted calendar event and marks every error on the form.
 *
 * @param liveform $liveform          The submitted form (fields in session)
 * @param string   $calendar_event_id The event being edited, '0' for a new one
 * @return array  'start_time' and 'end_time' as entered (an all day event gets
 *                12:00 AM and 11:59 PM; null when they have an error),
 *                'calendars' every calendar's id, and
 *                'calendar_event_locations' every location (id, name; empty
 *                when the schedule has an error)
 */
function pg_calendar_event_form_validate($liveform, $calendar_event_id = '0')
{
    $start_time = null;
    $end_time = null;

    $liveform->validate_required_field('name', lang('Name is required.'));

    // The column lengths: a longer text was stored cut without an error.
    pg_calendar_form_check_lengths($liveform, array(
        'name' => array(lang('Name'), 100),
        'location' => array(lang('Location'), 100),
        'short_description' => array(lang('Short Description'), 255),
        'reserve_button_label' => array(lang('Reserve Button Label'), 50),
    ));

    // An all day event is entered as two dates; a time is added for storage.
    if ($liveform->get_field_value('all_day') == 1) {
        $liveform->validate_required_field('start_time', lang('Start Date is required.'));
        $liveform->validate_required_field('end_time', lang('End Date is required.'));

        if (($liveform->check_field_error('start_time') == false) && (validate_date($liveform->get_field_value('start_time')) == false)) {
            $liveform->mark_error('start_time', lang('Please enter a valid start date.'));
        }

        if (($liveform->check_field_error('end_time') == false) && (validate_date($liveform->get_field_value('end_time')) == false)) {
            $liveform->mark_error('end_time', lang('Please enter a valid end date.'));
        }

        if (
            ($liveform->check_field_error('start_time') == false)
            && ($liveform->check_field_error('end_time') == false)
            && (prepare_form_data_for_input($liveform->get_field_value('end_time'), 'date') < prepare_form_data_for_input($liveform->get_field_value('start_time'), 'date'))
        ) {
            $liveform->mark_error('end_time', lang('Please enter an end date that is on or after the start date.'));
        }

        if (($liveform->check_field_error('start_time') == false) && ($liveform->check_field_error('end_time') == false)) {
            $start_time = $liveform->get_field_value('start_time') . ' 12:00 AM';
            $end_time = $liveform->get_field_value('end_time') . ' 11:59 PM';
        }

    } else {
        $liveform->validate_required_field('start_time', lang('Start Date &amp; Time is required.'));
        $liveform->validate_required_field('end_time', lang('End Date & Time is required.'));

        if (($liveform->check_field_error('start_time') == false) && (validate_date_and_time($liveform->get_field_value('start_time')) == false)) {
            $liveform->mark_error('start_time', lang('Please enter a valid start date & time.'));
        }

        if (($liveform->check_field_error('end_time') == false) && (validate_date_and_time($liveform->get_field_value('end_time')) == false)) {
            $liveform->mark_error('end_time', lang('Please enter a valid end date & time.'));
        }

        if (
            ($liveform->check_field_error('start_time') == false)
            && ($liveform->check_field_error('end_time') == false)
            && (prepare_form_data_for_input($liveform->get_field_value('end_time'), 'date and time') <= prepare_form_data_for_input($liveform->get_field_value('start_time'), 'date and time'))
        ) {
            $liveform->mark_error('end_time', lang('Please enter an end date & time that is after the start date & time.'));
        }

        if (($liveform->check_field_error('start_time') == false) && ($liveform->check_field_error('end_time') == false)) {
            $start_time = $liveform->get_field_value('start_time');
            $end_time = $liveform->get_field_value('end_time');
        }
    }

    if ($liveform->get_field_value('recurrence') == 1) {
        $liveform->validate_required_field('total_recurrence_number', lang('Repeat number is required when you enable Repeat.'));
        $liveform->validate_required_field('recurrence_type', lang('Repeat type is required when you enable Repeat.'));

        // Only the types the calendar expands: another value was stored as ''
        // and drew the event again and again on its start day.
        if (
            ($liveform->check_field_error('recurrence_type') == false)
            && !in_array((string) $liveform->get_field_value('recurrence_type'), array('day', 'week', 'month', 'year'), true)
        ) {
            $liveform->mark_error('recurrence_type', lang('Repeat type is required when you enable Repeat.'));
        }

        // A whole number ('2.5' passed is_numeric() and was stored as 3) of
        // at most PG_CALENDAR_EVENT_MAX_REPEATS; a larger count stored
        // before the limit is refused here until it is lowered.
        if ($liveform->check_field_error('total_recurrence_number') == false) {
            $repeat_number_error = pg_calendar_event_repeat_number_error($liveform->get_field_value('total_recurrence_number'));

            if ($repeat_number_error === 'too_many') {
                $liveform->mark_error('total_recurrence_number', lang(array('string' => 'A calendar event repeats at most {var:1} times. Please lower the repeat number.', 'vars' => array((string) PG_CALENDAR_EVENT_MAX_REPEATS))));
            } elseif ($repeat_number_error !== '') {
                $liveform->mark_error('total_recurrence_number', lang('Please enter a valid number that is greater than 0 for the repeat number.'));
            }
        }

        if (
            ($liveform->get_field_value('recurrence_type') == 'day')
            && ($liveform->get_field_value('recurrence_day_sun') == 0)
            && ($liveform->get_field_value('recurrence_day_mon') == 0)
            && ($liveform->get_field_value('recurrence_day_tue') == 0)
            && ($liveform->get_field_value('recurrence_day_wed') == 0)
            && ($liveform->get_field_value('recurrence_day_thu') == 0)
            && ($liveform->get_field_value('recurrence_day_fri') == 0)
            && ($liveform->get_field_value('recurrence_day_sat') == 0)
        ) {
            $liveform->mark_error('recurrence_days_of_the_week', lang('Please select at least one day of the week for the daily repeat.'));
        }

        if ($liveform->get_field_value('recurrence_type') == 'month') {
            $liveform->validate_required_field('recurrence_month_type', lang('Repeat month type is required.'));

            if (
                ($liveform->check_field_error('recurrence_month_type') == false)
                && !in_array((string) $liveform->get_field_value('recurrence_month_type'), array('day_of_the_month', 'day_of_the_week'), true)
            ) {
                $liveform->mark_error('recurrence_month_type', lang('Repeat month type is required.'));
            }
        }
    }

    $calendar_event_locations = array();

    // Location conflicts are checked only on a valid schedule.
    if (
        ($liveform->check_field_error('start_time') == false)
        && ($liveform->check_field_error('end_time') == false)
        && ($liveform->check_field_error('total_recurrence_number') == false)
        && ($liveform->check_field_error('recurrence_type') == false)
        && ($liveform->check_field_error('recurrence_days_of_the_week') == false)
        && ($liveform->check_field_error('recurrence_month_type') == false)
    ) {
        $result = db_q("SELECT id, name FROM calendar_event_locations ORDER BY name") or output_error('Query failed.');

        while ($row = mysqli_fetch_assoc($result)) {
            $calendar_event_locations[] = $row;
        }

        $selected_locations = array();

        foreach ($calendar_event_locations as $calendar_event_location) {
            if ($liveform->get_field_value('calendar_event_location_' . $calendar_event_location['id']) == 1) {
                $selected_locations[] = $calendar_event_location;
            }
        }

        if (($selected_locations) && ($liveform->get_field_value('recurrence') == 0)) {
            // The availability check reads the time with strtotime(), which
            // cannot read the site's day/month order: '15/12/2026 10:00' is
            // false and '05/12/2026' is read as 12 May.
            $check_window = pg_calendar_event_form_check_window($start_time, $end_time);

            foreach ($selected_locations as $calendar_event_location) {
                pg_calendar_event_form_check_location($liveform, $calendar_event_location, $check_window['start'], $check_window['end'], $calendar_event_id);
            }

        // A repeating event is checked instance by instance; on the edit
        // screen an instance cancelled on its own is skipped. Each location's
        // bookings are read once for all instances.
        } elseif ($selected_locations) {
            $calendar_event_exceptions = array();
            $check_window = pg_calendar_event_form_check_window($start_time, $end_time);

            // The save clears the removed instances when the instances move
            // to other days (pg_calendar_event_exceptions_moved()): every
            // instance is checked then, as every one will take place.
            if (($calendar_event_id != '0') && !pg_calendar_event_form_exceptions_cleared($liveform, $calendar_event_id, $check_window['start'])) {
                $result = db_q("SELECT recurrence_number FROM calendar_event_exceptions WHERE calendar_event_id = ?", array((string) $calendar_event_id));

                while ($result && ($row = mysqli_fetch_assoc($result))) {
                    $calendar_event_exceptions[] = $row['recurrence_number'];
                }
            }

            $dates = pg_calendar_event_recurrence_dates(
                substr($check_window['start'], 0, 10),
                $liveform->get_field_value('total_recurrence_number'),
                $liveform->get_field_value('recurrence_type'),
                array(
                    'sun' => $liveform->get_field_value('recurrence_day_sun'),
                    'mon' => $liveform->get_field_value('recurrence_day_mon'),
                    'tue' => $liveform->get_field_value('recurrence_day_tue'),
                    'wed' => $liveform->get_field_value('recurrence_day_wed'),
                    'thu' => $liveform->get_field_value('recurrence_day_thu'),
                    'fri' => $liveform->get_field_value('recurrence_day_fri'),
                    'sat' => $liveform->get_field_value('recurrence_day_sat'),
                ),
                $liveform->get_field_value('recurrence_month_type'));

            $taken = pg_calendar_event_form_instance_conflicts($dates, $calendar_event_exceptions, $selected_locations, $check_window['start'], $check_window['end'],
                function ($calendar_event_location, $from, $until) use ($calendar_event_id) {
                    return pg_calendar_event_form_location_bookings($calendar_event_location['id'], $calendar_event_id, $from, $until);
                });

            foreach ($selected_locations as $calendar_event_location) {
                if (isset($taken[(string) $calendar_event_location['id']])) {
                    pg_calendar_event_form_mark_location_taken($liveform, $calendar_event_location, $taken[(string) $calendar_event_location['id']]);
                }
            }
        }
    }

    $calendars = array();

    $result = db_q("SELECT id FROM calendars ORDER BY name") or output_error('Query failed.');

    while ($row = mysqli_fetch_assoc($result)) {
        $calendars[] = $row;
    }

    $calendar_offered = false;
    $calendar_selected = false;

    foreach ($calendars as $calendar) {
        if (validate_calendar_access($calendar['id']) == true) {
            $calendar_offered = true;

            if ($liveform->get_field_value('calendar_' . $calendar['id']) == 1) {
                $calendar_selected = true;
                break;
            }
        }
    }

    if ($calendar_selected == false) {
        // Marked on the list itself (the cards print it under the list).
        $liveform->mark_error('calendars', pg_calendar_event_form_calendar_error($calendar_offered, USER_ROLE < 3));
    }

    // The session runs without strict SQL mode, so a value its column
    // cannot hold was cut or rounded silently: 99999 unpublish days became
    // 65535 and -12 spots became 0.
    $whole_numbers = array();

    if ($liveform->get_field_value('published') == 1) {
        $whole_numbers['unpublish_days'] = array(lang('Unpublish'), 65535);
    }

    if (($liveform->get_field_value('reservations') == 1) && ($liveform->get_field_value('limit_reservations') == 1)) {
        $whole_numbers['number_of_initial_spots'] = array(lang('Number Of Initial Spots'), PG_CALENDAR_EVENT_MAX_NUMBER);
        $whole_numbers['number_of_remaining_spots'] = array(lang('Remaining Spots'), PG_CALENDAR_EVENT_MAX_NUMBER);
    }

    foreach ($whole_numbers as $field => $rule) {
        $value = trim((string) $liveform->get_field_value($field));

        // Empty: no unpublishing, or no spots.
        if (($value !== '') && !pg_calendar_event_whole_number_ok($value, 0, $rule[1])) {
            $liveform->mark_error($field, lang(array('string' => '{var:1} must be a whole number from {var:2} to {var:3}.', 'vars' => array($rule[0], '0', (string) $rule[1]))));
        }
    }

    if ($liveform->get_field_value('reservations') == 1) {
        $liveform->validate_required_field('reserve_button_label', lang('Reserve Button Label is required.'));
        $liveform->validate_required_field('product_id', lang('Reservation Product is required.'));
        $liveform->validate_required_field('next_page_id', lang('Next Page is required.'));
    }

    // After the required check, which clears the error of a field that has a
    // value, and with reservations off as well: the product is stored either way.
    $stored_product_id = pg_calendar_event_form_stored_product($calendar_event_id);

    if (pg_calendar_event_form_product_refused($liveform->get_field_value('product_id'), $stored_product_id)) {
        $liveform->mark_error('product_id', lang('E-commerce is not enabled on this site.'));
    }

    // Stored with reservations off as well, as the product is.
    pg_calendar_event_form_kinds_validate($liveform, $calendar_event_id);

    return array(
        'start_time' => $start_time,
        'end_time' => $end_time,
        'calendars' => $calendars,
        'calendar_event_locations' => $calendar_event_locations,
    );
}

/**
 * Why a save without a ticked calendar is refused. "Select one" is no help
 * to a person whose list is empty.
 *
 * Roles above User may post to every calendar, so an empty list means for
 * them that the site has none; a User's list is empty as well when the
 * calendars are not open to them, and the text for them is true for both.
 *
 * @param bool $offered    whether the person may post to any calendar
 * @param bool $may_create whether add_calendar.php admits the person
 * @return string
 */
function pg_calendar_event_form_calendar_error($offered, $may_create)
{
    if ($offered) {
        return lang('Please select at least one calendar.');
    }

    return $may_create ? lang('There is no calendar to post to yet.') : lang('No calendar is open to you.');
}

/**
 * What the create screen shows in place of the form to a person with no
 * calendar to post to: the event could not be saved.
 *
 * @param bool $may_create whether add_calendar.php admits the person
 * @return string  HTML
 */
function pg_calendar_event_form_no_calendar_screen($may_create)
{
    return $may_create
        ? pg_empty_state('bi-calendar3', lang('No calendar yet'), lang('An event is posted to a calendar, so create the calendar first.'), lang('Create Calendar'), 'add_calendar.php')
        : pg_empty_state('bi-calendar3', lang('No calendar is open to you'), lang('An event is posted to a calendar. Ask a manager to open one to you.'));
}

/**
 * What stands in place of the calendar list when the form is drawn without
 * a calendar to offer: on the edit screen, and after a refused save. The
 * link opens a new tab, because the form holds what was typed.
 *
 * @param bool $may_create whether add_calendar.php admits the person
 * @return string  HTML
 */
function pg_calendar_event_form_no_calendar_list($may_create)
{
    return '<div class="form-text" id="calendars-feedback">' . ($may_create
        ? h(lang('There is no calendar to post to yet.')) . ' <a href="add_calendar.php" target="_blank" rel="noopener">' . h(lang('Create Calendar')) . '</a><br>'
            . h(lang('Then press Save here to choose it: what you typed is kept.'))
        : h(lang('An event is posted to a calendar. Ask a manager to open one to you.'))) . '</div>';
}

/**
 * The calendars a new event starts on: the requested one (the calendar the
 * user came from) when it is offered, else the only offered calendar when
 * there is exactly one, else none. Without a ticked calendar the first save
 * is refused.
 *
 * @param array $offered_ids   ids of the calendars the user may post to
 * @param mixed $requested_id  ?calendar_id from the link, or null
 * @return array  ids (strings) to tick
 */
function pg_calendar_event_form_start_calendars(array $offered_ids, $requested_id)
{
    $offered_ids = array_map('strval', array_values($offered_ids));

    if (is_string($requested_id) && $requested_id !== '' && in_array($requested_id, $offered_ids, true)) {
        return array($requested_id);
    }

    if (count($offered_ids) == 1) {
        return $offered_ids;
    }

    return array();
}

/**
 * The day a new event is asked for (?date=YYYY-MM-DD from a day of the
 * panel's calendar grid), or '' when the value is not a real ISO day.
 *
 * @param mixed $value the query string value
 * @return string YYYY-MM-DD or ''
 */
function pg_calendar_event_form_requested_day($value)
{
    if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts)) {
        return '';
    }

    if (((int) $parts[1] < 1000) || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
        return '';
    }

    return $value;
}

/**
 * The start and end a new event's form opens with: 09:00 to 10:00 on the
 * day asked for from the calendar grid; on today, or with no valid day, the
 * next half hour and one hour later.
 *
 * @param mixed $requested_day ?date from the link, or null
 * @param int   $now           the current timestamp
 * @return int[] array(start timestamp, end timestamp)
 */
function pg_calendar_event_form_default_times($requested_day, $now)
{
    $day = pg_calendar_event_form_requested_day($requested_day);

    if (($day !== '') && ($day !== date('Y-m-d', $now))) {
        $parts = explode('-', $day);
        $start = mktime(9, 0, 0, (int) $parts[1], (int) $parts[2], (int) $parts[0]);

        return array($start, mktime(10, 0, 0, (int) $parts[1], (int) $parts[2], (int) $parts[0]));
    }

    $current_minute = (int) date('i', $now);
    $minutes_to_add = ($current_minute < 30) ? (30 - $current_minute) : (60 - $current_minute);
    $start = $now + ($minutes_to_add * 60);

    return array($start, $start + 3600);
}

/**
 * Every calendar and every event location (id, name, by name), the lists
 * the form's checkboxes are drawn from.
 *
 * @return array  'calendars' and 'calendar_event_locations'
 */
function pg_calendar_event_form_choices()
{
    $choices = array('calendars' => array(), 'calendar_event_locations' => array());

    $result = db_q("SELECT id, name FROM calendars ORDER BY name") or output_error('Query failed.');

    while ($row = mysqli_fetch_assoc($result)) {
        $choices['calendars'][] = $row;
    }

    $result = db_q("SELECT id, name FROM calendar_event_locations ORDER BY name") or output_error('Query failed.');

    while ($row = mysqli_fetch_assoc($result)) {
        $choices['calendar_event_locations'][] = $row;
    }

    return $choices;
}

/**
 * The Edit screen's fields as the event is stored now, but for the switch
 * "Publish to Calendar Pages" and Remaining Spots, which have rules of their
 * own (pg_calendar_event_published_kept(), pg_calendar_event_spots_decision()).
 * Of the calendars only those the person may post to are named: what the
 * event has beside them is none of the form's.
 *
 * @param int   $calendar_event_id
 * @param array $choices           pg_calendar_event_form_choices()
 * @return array field => value; empty for an event that is not there
 */
function pg_calendar_event_form_stored($calendar_event_id, array $choices)
{
    $columns = array_merge(
        array('name', 'unpublish_days', 'short_description', 'full_description', 'notes'),
        pg_calendar_event_form_time_fields(),
        array('show_start_time', 'show_end_time'),
        array_diff(pg_calendar_event_form_repeat_fields(), array('total_recurrence_number')),
        array('recurrence_number', 'location', 'reservations', 'separate_reservations', 'limit_reservations', 'number_of_initial_spots',
            'no_remaining_spots_message', 'reserve_button_label', 'product_id', 'next_page_id'));
    $result = db_q("SELECT " . implode(', ', $columns) . " FROM calendar_events WHERE id = ?", array((string) $calendar_event_id)) or output_error('Query failed.');
    $fields = mysqli_fetch_assoc($result);

    if (!$fields) {
        return array();
    }

    foreach (array('full_description', 'notes', 'no_remaining_spots_message') as $name) {
        $fields[$name] = prepare_rich_text_editor_content_for_output($fields[$name]);
    }

    foreach (array('start_time', 'end_time') as $name) {
        $fields[$name] = prepare_form_data_for_output($fields[$name], 'date and time', false);
    }

    foreach (array_keys($fields) as $name) {
        if (preg_match('/^(all_day|recurrence|recurrence_day_\w+|show_\w+|\w*reservations)$/', $name)) {
            $fields[$name] = ((int) $fields[$name] === 1);
        }
    }

    $fields['unpublish_days'] = (int) $fields['unpublish_days'];
    $fields['number_of_initial_spots'] = (int) $fields['number_of_initial_spots'];

    // recurrence_number is the date the screen was opened for; the count of
    // an event that does not repeat is offered as 1.
    $fields['total_recurrence_number'] = ((int) $fields['recurrence_number'] === 0) ? '1' : $fields['recurrence_number'];
    unset($fields['recurrence_number']);
    $fields = pg_calendar_event_form_kinds_fields($calendar_event_id) + $fields;

    foreach (array(
        array('calendar_', 'calendars', 'calendar_id', 'calendar_events_calendars_xref'),
        array('calendar_event_location_', 'calendar_event_locations', 'calendar_event_location_id', 'calendar_events_calendar_event_locations_xref'),
    ) as $list) {
        $result = db_q("SELECT " . $list[2] . " FROM " . $list[3] . " WHERE calendar_event_id = ?", array((string) $calendar_event_id)) or output_error('Query failed.');
        $chosen = array();

        while ($row = mysqli_fetch_row($result)) {
            $chosen[(int) $row[0]] = true;
        }

        foreach ($choices[$list[1]] as $choice) {
            if (($list[1] !== 'calendars') || validate_calendar_access($choice['id'])) {
                $fields[$list[0] . $choice['id']] = isset($chosen[(int) $choice['id']]);
            }
        }
    }

    return $fields;
}

/** The fields that together say when the event is. */
function pg_calendar_event_form_time_fields()
{
    return array('all_day', 'start_time', 'end_time');
}

/** The fields that together say how it repeats. */
function pg_calendar_event_form_repeat_fields()
{
    return array('recurrence', 'total_recurrence_number', 'recurrence_type', 'recurrence_month_type',
        'recurrence_day_sun', 'recurrence_day_mon', 'recurrence_day_tue', 'recurrence_day_wed', 'recurrence_day_thu', 'recurrence_day_fri', 'recurrence_day_sat');
}

/**
 * The form's fields as a save compares them: a time in one spelling (the box
 * of an all day event posts the day alone), an unset repeat as the select
 * draws it, the ticket kinds and the closing time each as one value. Pure.
 *
 * @param array $fields pg_calendar_event_form_stored(), or the same as posted
 * @return array name => value
 */
function pg_calendar_event_form_compared(array $fields)
{
    $all_day = ((string) ($fields['all_day'] ?? '') === '1');

    foreach (array('start_time', 'end_time') as $name) {
        $value = trim((string) $fields[$name]);
        $fields[$name] = $all_day
            ? prepare_form_data_for_input(explode(' ', $value)[0], 'date')
            : prepare_form_data_for_input($value, 'date and time');
    }

    $fields['recurrence_type'] = ((string) $fields['recurrence_type'] === '') ? 'day' : $fields['recurrence_type'];
    $fields['ticket_kinds'] = json_encode(array_map(function ($row) {
        return array((int) $row['product_id'], ($row['places'] === '') ? 1 : (int) $row['places'], (int) $row['max_per_date']);
    }, pg_calendar_event_form_kind_rows($fields['product_id'] ?? '', $fields['kind_product'] ?? null, $fields['kind_places'] ?? null, $fields['kind_max'] ?? null)));
    $fields['close'] = (string) pg_event_sale_close_minutes($fields['close_number'] ?? '', $fields['close_unit'] ?? '');

    return array_diff_key($fields, array_flip(array('product_id', 'kind_product', 'kind_places', 'kind_max', 'close_number', 'close_unit')));
}

/**
 * What the Edit screen remembers of the event it opened with (the hidden
 * field opened_values). Pure.
 *
 * @param array $stored  pg_calendar_event_form_stored()
 * @param mixed $carried what a refused save left
 * @return string HTML
 */
function pg_calendar_event_form_opened_field(array $stored, $carried = '')
{
    return pg_form_opened_fields(pg_calendar_event_form_compared($stored), pg_calendar_event_form_editor_fields(), $carried);
}

/** The texts of the rich text editor: pg_form_opened_field_kinds(). Pure. */
function pg_calendar_event_form_editor_fields()
{
    return array('full_description' => 'html', 'notes' => 'html', 'no_remaining_spots_message' => 'html');
}

/**
 * The posted fields that take what is stored now: the event was moved, given
 * another room or another text while the form stood open, and nobody changed
 * that field on it. The time goes as one, and so does the repeat. Pure.
 *
 * @param mixed $opened the posted opened_values
 * @param array $posted field => value
 * @param array $stored pg_calendar_event_form_stored()
 * @return array field => value as the form posts it, null for a switch that
 *               is off; with opened_values for a form drawn again
 */
function pg_calendar_event_form_moved($opened, array $posted, array $stored)
{
    $now = pg_calendar_event_form_compared($stored);
    $values = pg_calendar_event_form_compared($posted);
    $own = pg_calendar_event_form_editor_fields();
    $groups = array(pg_calendar_event_form_time_fields(), pg_calendar_event_form_repeat_fields());
    $drawn_again = pg_form_opened_post(array('opened_values' => $opened) + $values, $now, $own, $groups);
    $fields = array('opened_values' => $drawn_again['opened_values']);
    $parts = array('ticket_kinds' => array('product_id', 'kind_product', 'kind_places', 'kind_max'), 'close' => array('close_number', 'close_unit'));

    // The box of an all day event posts the day alone.
    if ($stored['all_day']) {
        $stored['start_time'] = explode(' ', $stored['start_time'])[0];
        $stored['end_time'] = explode(' ', $stored['end_time'])[0];
    }

    foreach (pg_form_opened_names($opened, $values, $now, $own, $groups) as $name) {
        foreach ($parts[$name] ?? array($name) as $field) {
            $value = $stored[$field] ?? null;
            $fields[$field] = is_bool($value) ? ($value ? '1' : null) : $value;
        }
    }

    return $fields;
}

/**
 * Whether a save of Edit Calendar Event leaves "Publish to Calendar Pages" as
 * stored: nobody moved the switch on the screen, so an event taken off the
 * calendars meanwhile (a colleague, the unpublish job) does not come back
 * with a save of its text. A form without published_was writes the switch.
 * Pure.
 *
 * @param mixed $posted  the posted published
 * @param mixed $was     published_was, '1' or '0' (the switch on opening)
 * @return bool
 */
function pg_calendar_event_published_kept($posted, $was)
{
    $was = (string) $was;

    return ($was !== '') && (((string) $posted === '1') === ($was === '1'));
}

/**
 * What the edit screen does with an instance's Remaining Spots on save.
 * A reservation takes spots off relatively while the screen is open, so the
 * field is written only when the operator changed it, and only over the
 * value the screen opened with.
 *
 * @param mixed $posted  the posted number_of_remaining_spots
 * @param mixed $was     number_of_remaining_spots_was (value on opening)
 * @param mixed $stored  the instance's spots now (row, or initial spots)
 * @return string 'keep' (leave the row alone), 'write', or 'stale' (refuse)
 */
function pg_calendar_event_spots_decision($posted, $was, $stored)
{
    $was = trim((string) $was);

    // A form opened before the field existed writes as before.
    if (!is_numeric($was)) {
        return 'write';
    }

    $posted = trim((string) $posted);

    if (($posted === $was) || (is_numeric($posted) && ((int) $posted === (int) $was))) {
        return 'keep';
    }

    return ((int) $stored === (int) $was) ? 'write' : 'stale';
}

/**
 * An instance's remaining spots as stored now: its remaining_reservation_spots
 * row, or the event's stored initial spots when it has no row yet (the
 * first reservation creates it from them).
 *
 * @param int $calendar_event_id
 * @param int $recurrence_number
 * @return int
 */
function pg_calendar_event_stored_spots($calendar_event_id, $recurrence_number)
{
    $result = db_q(
        "SELECT number_of_remaining_spots
        FROM remaining_reservation_spots
        WHERE
            (calendar_event_id = ?)
            AND (recurrence_number = ?)",
        array((string) (int) $calendar_event_id, (string) (int) $recurrence_number)) or output_error('Query failed.');

    if ($row = mysqli_fetch_assoc($result)) {
        return (int) $row['number_of_remaining_spots'];
    }

    return (int) db_value("SELECT number_of_initial_spots FROM calendar_events WHERE id = '" . (int) $calendar_event_id . "'");
}

/**
 * Why "Manage Reservations Separately" cannot be changed.
 *
 * @return string
 */
function pg_calendar_event_form_separate_locked_text()
{
    return lang('Places of this event are sold, so this cannot be changed.');
}

/**
 * Refuses a changed "Manage Reservations Separately" while places of the
 * event are sold: marks the error and puts the stored value back into the
 * form, everything else typed stays.
 *
 * @param liveform $liveform
 * @param int      $calendar_event_id
 */
function pg_calendar_event_form_separate_check($liveform, $calendar_event_id)
{
    $stored = (string) (int) db_value("SELECT separate_reservations FROM calendar_events WHERE id = '" . (int) $calendar_event_id . "'");

    if (!pg_calendar_event_separate_change_ok($stored, $liveform->get_field_value('separate_reservations'), pg_calendar_event_places_sold($calendar_event_id))) {
        $liveform->assign_field_value('separate_reservations', $stored);
        $liveform->mark_error('separate_reservations', pg_calendar_event_form_separate_locked_text());
    }
}

/**
 * The "Manage Reservations Separately" switch with its label and, while it
 * is locked, the reason. A disabled box posts nothing, and neither does an
 * unticked one, so a locked switch has the stored value beside it in a
 * hidden field.
 *
 * @param liveform $liveform
 * @param bool     $edit     the edit screen, whose script follows the switch
 * @param bool     $locked   places of the event are sold
 * @return string  HTML
 */
function pg_calendar_event_form_separate_field($liveform, $edit, $locked)
{
    $attributes = array('type' => 'checkbox', 'id' => 'separate_reservations', 'name' => 'separate_reservations', 'value' => '1', 'class' => 'no-bs', 'feedback_id' => 'separate_reservations-feedback');

    if ($edit) {
        $attributes['onclick'] = 'toggle_calendar_event_recurrence()';
    }

    $feedback = $liveform->field_feedback('separate_reservations', 'separate_reservations-feedback');
    $hidden = '';

    if ($locked) {
        // The refusal is the same sentence, so it is not printed twice.
        if ($feedback === '') {
            $attributes['aria-describedby'] = 'separate_reservations-help';
            $feedback = '<div class="form-text" id="separate_reservations-help">' . h(pg_calendar_event_form_separate_locked_text()) . '</div>';
        }

        $hidden = '<input type="hidden" name="separate_reservations" value="' . (((int) $liveform->get_field_value('separate_reservations') === 1) ? '1' : '0') . '">';
    }

    // The switch around the box draws the invalid frame; the box's own inline
    // red border would be a second, square one inside it.
    $box = str_replace(' style="border: red 1px solid"', '', $liveform->output_field($attributes));

    if ($locked) {
        $box = preg_replace('/^<input /', '<input disabled ', $box);
    }

    return '
                                                            <div class="form-field">
                                                                <div class="switch">' . $box . '</div>
                                                                <label class="" for="separate_reservations">' . lang('Manage Reservations Separately for each Repeating Instance') . '</label>' . $feedback . '
                                                            </div>' . $hidden;
}

/**
 * The form's two columns: the form column (main information, schedule,
 * locations, reservations) and the status column (publishing and the
 * calendars), then the script that sets the repeat rows. The screens print
 * the form tag, their hidden fields, the row and the save bar around it.
 *
 * The edit screen passes the event's id, which changes four things: no
 * default start and end time, a remaining spots field (whose presence the
 * reservation script reads), the initial spots field hidden until the
 * script shows it, and the stored product kept in the product picker.
 *
 * @param liveform $liveform
 * @param array    $user                     The signed-in user (validate_user())
 * @param array    $calendars                pg_calendar_event_form_choices()['calendars']
 * @param array    $calendar_event_locations pg_calendar_event_form_choices()['calendar_event_locations']
 * @param int      $calendar_event_id        The event being edited, 0 on the create screen
 * @return string  HTML
 */
function pg_calendar_event_form_cards($liveform, $user, $calendars, $calendar_event_locations, $calendar_event_id = 0, $requested_day = null)
{
    $edit = ($calendar_event_id > 0);

    $repeat_number_maxlength = pg_calendar_event_repeat_number_maxlength($liveform->get_field_value('total_recurrence_number'));

    // The repeat rows a stored or posted repeat type needs start visible.
    $output_recurrence_days_of_the_week_row_style = ' style="display: none"';
    $output_recurrence_month_type_row_style = ' style="display: none"';

    if ($liveform->get_field_value('recurrence') == 1) {
        switch ($liveform->get_field_value('recurrence_type')) {
            case 'day':
                $output_recurrence_days_of_the_week_row_style = '';
                break;

            case 'month':
                $output_recurrence_month_type_row_style = '';
                break;
        }
    }

    $output_calendars = '';
    // A save with no calendar ticked marks the list (pg_calendar_event_form_validate()).
    $calendars_invalid = $liveform->check_field_error('calendars');

    // Only the calendars the user may post to are offered.
    foreach ($calendars as $calendar) {
        if (validate_calendar_access($calendar['id']) == true) {
            $output_calendars .= '<div class="form-field">' . $liveform->output_field(array('type'=>'checkbox', 'name'=>'calendar_' . $calendar['id'], 'id'=>'calendar_' . $calendar['id'], 'value'=>'1', 'class'=>'check multiselect-checkbox')) . '<label class="" for="calendar_' . $calendar['id'] . '">' . h($calendar['name']) . '</label></div>';
        }
    }

    if ($output_calendars === '') {
        $output_calendar_list = pg_calendar_event_form_no_calendar_list($user['role'] < 3);
    } else {
        $output_calendar_list = '
        <div class="card multiselect-checkbox-container rounded-0 mb-1' . ($calendars_invalid ? ' border-danger' : '') . '" role="group" aria-labelledby="multiselect-checkbox-checker-1_title"' . ($calendars_invalid ? ' aria-describedby="calendars-feedback"' : '') . '>
            <div class="card-header border-0 bg-reset">
                <div class="form-field">
                    <div class="switch"><input id="multiselect-checkbox-checker-1" class="multiselect-checkbox-checker" type="checkbox" aria-labelledby="multiselect-checkbox-checker-1_label multiselect-checkbox-checker-1_title"></div>
                    <label for="multiselect-checkbox-checker-1" class="" id="multiselect-checkbox-checker-1_label">' . lang('Select All') . '</label>
                </div>
            </div>
            <div class="card-body overflow-auto" style="max-height:300px">
                ' . $output_calendars . '
            </div>
        </div>
        ' . $liveform->field_feedback('calendars', 'calendars-feedback');
    }

    $output_publish_rows = '';

    if (($user['role'] < 3) || ($user['publish_calendar_events'] == 'yes')) {
        // A stored 0 means never unpublish, shown as an empty field.
        if ($edit && !$liveform->get('unpublish_days')) {
            $liveform->set('unpublish_days', '');
        }

        $output_publish_rows =
            '<div class="col-12 mb-3">
                <div class="form-field"><div class="switch">' .
                    $liveform->output_field(array(
                        'type' => 'checkbox',
                        'name' => 'published',
                        'id' => 'published',
                        'value' => '1',
                        'checked' => '',
                        'class' => 'collapse-switcher no-bs',
                        'data-bs-target'=>'#unpublish_days_row')) . '</div>
                        <label class="" for="published">' . lang('Publish to Calendar Pages') . '</label>
                </div>
                <div class="collapse popover fade bs-popover-bottom p-0 mb-3" id="unpublish_days_row">
                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                    <div class="popover-body">
                        <div class="row">
                            <div class="col-12 my-1">
                                <label for="unpublish_days" class="form-label">' . lang('Unpublish') . '</label>
                                <div class="input-group">
                                    ' . $liveform->output_field(array(
                                        'type' => 'text',
                                        'id' => 'unpublish_days',
                                        'name' => 'unpublish_days',
                                        'class' => 'form-control text-end',
                                        'maxlength' => '5',
                                        'inputmode'=>'numeric',
                                        'data-inputmask-alias'=>'integer',
                                        'data-inputmask-allowminus'=>'false')) . '
                                    <span class="input-group-text" title="' . lang('day(s) after event ends') . '">' . lang('day(s)') . '</span>
                                </div>
                                <div class="form-text">' . lang('leave blank to never unpublish automatically') . '</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>';
    }

    $start_time_attributes = array('type'=>'text', 'id'=>'start_time', 'name'=>'start_time', 'class'=>'form-control', 'maxlength'=>'19', 'data-pg-datetime' => '');
    $end_time_attributes = array('type'=>'text', 'id'=>'end_time', 'name'=>'end_time', 'class'=>'form-control', 'maxlength'=>'19', 'data-pg-datetime' => '');

    // A new event opens at the next half hour, or at 09:00 on the day picked
    // in the calendar grid (?date): the screen passes that day.
    if (!$edit) {
        list($default_start_time, $default_end_time) = pg_calendar_event_form_default_times($requested_day, time());
        $month_and_day_format = (DATE_FORMAT == 'month_day') ? 'n/j' : 'j/n';

        $start_time_attributes['value'] = date($month_and_day_format . '/Y ' . pg_time_format_code(), $default_start_time);
        $end_time_attributes['value'] = date($month_and_day_format . '/Y ' . pg_time_format_code(), $default_end_time);
    }

    $recurrence_type_options =
        array(
            lang('Day(s)') => 'day',
            lang('Week(s)') => 'week',
            lang('Month(s)') => 'month',
            lang('Year(s)') => 'year'
        );

    if (count($calendar_event_locations) >= 1) {
        $output_calendar_event_locations = '';

        foreach ($calendar_event_locations as $calendar_event_location) {
            $output_calendar_event_locations .= '<div class="form-field">' . $liveform->output_field(array('type'=>'checkbox', 'name'=>'calendar_event_location_' . $calendar_event_location['id'], 'id'=>'calendar_event_location_' . $calendar_event_location['id'], 'value'=>'1', 'class'=>'check multiselect-checkbox')) . '<label class="" for="calendar_event_location_' . $calendar_event_location['id'] . '">' . h($calendar_event_location['name']) . '</label></div>';
        }

        $output_locations = '
            <div class="col-12 my-3">
                <h3 class="pg-group-label" id="multiselect-checkbox-checker-0_title">' . lang('Available Event Location(s)') . '</h3>
                <div class="card multiselect-checkbox-container rounded-0 mb-1">
                    <div class="card-header border-0 bg-reset">
                        <div class="form-field">
                            <div class="switch"><input id="multiselect-checkbox-checker-0" class="multiselect-checkbox-checker" type="checkbox" aria-labelledby="multiselect-checkbox-checker-0_label multiselect-checkbox-checker-0_title"></div>
                            <label for="multiselect-checkbox-checker-0" class="" id="multiselect-checkbox-checker-0_label">' . lang('Select All') . '</label>
                        </div>
                    </div>
                    <div class="card-body overflow-auto" style="max-height:300px">
                            ' . $output_calendar_event_locations . '
                    </div>
                </div>
            </div>
            <div class="col-12 my-1">
                <label for="location" class="form-label">' . lang('Or enter special Location') . '</label>
                ' . $liveform->output_field(array('type'=>'text', 'name'=>'location', 'id'=>'location', 'class'=>'form-control', 'maxlength'=>'100')) . '
            </div>';
    } else {
        $output_locations = '
        <div class="col-12 my-1">
            <label for="location" class="form-label">' . lang('Enter special Location') . '</label>
            ' . $liveform->output_field(array('type'=>'text', 'name'=>'location', 'id'=>'location', 'class'=>'form-control', 'maxlength'=>'100')) . '
        </div>';
    }

    // Those who reserved can be told when this save moves the event.
    $places_reserved = $edit ? pg_calendar_event_places_reserved($calendar_event_id) : 0;

    if ($places_reserved > 0) {
        $output_locations .= '
                                        <div class="col-12 my-3">
                                            <div class="form-field">
                                                <div class="switch">' . $liveform->output_field(array('type' => 'checkbox', 'id' => 'notify_reserved', 'name' => 'notify_reserved', 'value' => '1', 'class' => 'no-bs', 'aria-describedby' => 'notify_reserved_help')) . '</div>
                                                <label class="" for="notify_reserved">' . lang('Notify the people who reserved') . '</label>
                                            </div>
                                            <div class="form-text" id="notify_reserved_help">' . h(lang(array('string' => pg_calendar_event_texts_on()
                                                ? 'Places reserved here: {var:1}. A message with the old and the new time and place goes out only when one of them changes: by e-mail, or by text message where the order has no e-mail address.'
                                                : 'Places reserved here: {var:1}. An e-mail with the old and the new time and place goes out only when one of them changes.', 'vars' => array($places_reserved)))) . '</div>
                                        </div>';
    }

    $separate_reservations_locked = false;
    $number_of_initial_spots_row_display = 'block';
    $output_number_of_remaining_spots_row = '';
    $product_id = 0;

    // On the edit screen the initial spots only matter for separately
    // managed repeating instances, so toggle_calendar_event_recurrence()
    // shows them then; the remaining spots of this instance are editable.
    if ($edit) {
        // While places are sold the switch shows what is stored, also when the
        // form comes back from a refused save.
        $separate_reservations_locked = pg_calendar_event_places_sold($calendar_event_id);

        if ($separate_reservations_locked) {
            $liveform->assign_field_value('separate_reservations', (string) (int) db_value("SELECT separate_reservations FROM calendar_events WHERE id = '" . (int) $calendar_event_id . "'"));
        }

        $number_of_initial_spots_row_display = 'none';
        $output_number_of_remaining_spots_row = '
                                                                        <div class="col-12 md:col-3 my-3" id="number_of_remaining_spots_row" style="display:block;">
                                                                            <label class="form-label" for="number_of_remaining_spots">' . lang('Remaining Spots') . '</label>
                                                                            ' . $liveform->output_field(array('type'=>'text', 'id'=>'number_of_remaining_spots', 'name'=>'number_of_remaining_spots', 'size'=>'3', 'maxlength'=>'9', 'class' => 'form-control text-end', 'inputmode'=>'numeric', 'data-inputmask-alias'=>'integer', 'data-inputmask-allowminus'=>'false')) . '
                                                                        </div> ';
        $product_id = $liveform->get_field_value('product_id');
    }

    $stored_product_id = pg_calendar_event_form_stored_product($calendar_event_id);
    $output_product_shop_off = '';

    // With no product to choose the empty picker says why.
    if (pg_shop_off() && ($stored_product_id === '')) {
        $output_product_shop_off = '
                                                            <div class="form-text">' . lang('E-commerce is not enabled on this site.') . '</div>';
    }

    // What the product is for goes with whatever stands under its field: the
    // first sentence for one plain product, the second for ticket kinds.
    $output_product_shop_off = '
                                                            <div class="form-text pg-tk-help" id="product_id_help"><span>' . lang('Each place reserved is sold as this product, through the cart. For a free event, choose a product priced 0.') . '</span>
                                                                <span>' . lang('Each ticket is sold as the product of its kind, through the cart. For a free ticket, choose a product priced 0.') . '</span></div>' . $output_product_shop_off;

    // Where a visitor finds a stored event. An event being created has no
    // address yet.
    $output_event_place = '';

    if ($edit) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_pages.php');
        $output_event_place = pg_calendar_event_address_html(pg_calendar_event_address($calendar_event_id, pg_calendar_view_pages()));
    }

    // The form column of the edit screen layout (ui/edit-screen-wide-layout.md)
    // holds the four field cards; the calendars the event is posted to and
    // whether it is published sit in a sticky status column on the right.
    // Below lg the status column follows the form column. The screens put
    // both in their row, before the save bar.
    return '
                        <div class="col-12 lg:col-8 2xl:col-9 order-1">
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Name and description') . '
                                </h2>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-12 my-3">
                                            <label for="name" class="form-label">' . lang(array('string'=>'{var:1} Name','vars'=>lang('Event'))) . '</label>
                                            ' . $liveform->output_field(array('type'=>'text', 'name'=>'name', 'id'=>'name', 'class'=>'form-control', 'maxlength'=>'100', 'required'=>'required')) . '
                                        </div>
                                        <div class="col-12 my-3">
                                            <label for="short_description" class="form-label">' . lang('Short Description') . '</label>
                                            ' . $liveform->output_field(array('type'=>'text', 'name'=>'short_description', 'id'=>'short_description', 'class'=>'form-control', 'maxlength'=>'255')) . '
                                        </div>
                                        <div class="col-12 my-5">
                                            <label for="full_description" class="form-label">' . lang('Full Description') . '</label>
                                            ' . $liveform->output_field(array('type'=>'textarea', 'name'=>'full_description', 'id'=>'full_description', 'class'=>'form-control')) . '
                                        </div>
                                        <div class="col-12 my-5">
                                            <label for="notes" class="form-label">' . lang("Notes shown on the event's page") . '</label>
                                            ' . $liveform->output_field(array('type'=>'textarea', 'name'=>'notes', 'id'=>'notes', 'class'=>'form-control')) . '
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Event Schedule') . '
                                </h2>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-12 my-1">
                                            <div class="form-field">
                                                <div class="switch">' . $liveform->output_field(array('type'=>'checkbox', 'id' => 'all_day', 'name'=>'all_day', 'value'=>'1', 'class'=>'no-bs', 'onclick' => 'toggle_calendar_event_all_day()')) . '</div>
                                                <label class="" for="all_day">' . lang('All Day Event') . '</label>
                                            </div>
                                        </div>
                                        <!-- Half the row each: a third left the date box (min-width 13rem)
                                             wider than its card between 1100 and 1250 px. -->
                                        <div class="col-12 md:col-6 my-3">
                                            <div class="border-1 border p-3 my-3 rounded-4">
                                                <label for="start_time" class="form-label">' . lang('Start Date') . '<span id="start_time_suffix"> ' . lang('& Time') . '</span><span class="pg-required-marker fg-danger ms-1" aria-hidden="true">*</span></label>
                                                ' . $liveform->output_field($start_time_attributes) . '
                                                <span id="show_start_time_container">
                                                    <div class="form-field ms-1 mt-3">
                                                        <div class="switch">' . $liveform->output_field(array('type' => 'checkbox', 'id' => 'show_start_time', 'name' => 'show_start_time', 'value' => '1', 'class' => 'no-bs')) . '</div>
                                                        <label class="" for="show_start_time">' . lang('Show Start Time') . '</label>
                                                    </div>
                                                </span>
                                            </div>
                                        </div>
                                        <div class="col-12 md:col-6 my-3">
                                            <div class="border-1 border p-3 my-3 rounded-4">
                                                <label for="end_time" class="form-label">' . lang('End Date') . '<span id="end_time_suffix"> ' . lang('& Time') . '</span><span class="pg-required-marker fg-danger ms-1" aria-hidden="true">*</span></label>
                                                ' . $liveform->output_field($end_time_attributes) . '
                                                <span id="show_end_time_container">
                                                    <div class="form-field ms-1 mt-3">
                                                        <div class="switch">' . $liveform->output_field(array('type' => 'checkbox', 'id' => 'show_end_time', 'name' => 'show_end_time', 'value' => '1', 'class' => 'no-bs')) . '</div>
                                                        <label class="" for="show_end_time">' . lang('Show End Time') . '</label>
                                                    </div>
                                                </span>
                                            </div>
                                        </div>
                                        ' . pg_fields_script() . '
                                        <script>toggle_calendar_event_all_day()</script>
                                        <div class="col-12 my-3">
                                            <div class="form-field">
                                                <div class="switch">' . $liveform->output_field(array('type' => 'checkbox', 'id' => 'recurrence', 'name' => 'recurrence', 'value' => '1', 'class' => 'collapse-switcher no-bs', 'onclick' => 'toggle_calendar_event_recurrence()', 'data-bs-target'=>'#show_or_hide_calendar_event_recurrence_row')) . '</div>
                                                <label class="" for="recurrence">' . lang('Repeat') . '</label>
                                            </div>
                                            <div class="collapse popover  fade bs-popover-bottom p-0 mb-3" id="show_or_hide_calendar_event_recurrence_row">
                                                <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                                                <div class="popover-body">
                                                    <div class="row">
                                                        <div class="col-auto my-1">
                                                            <div class="input-group">
                                                                <div class="input-group-text">' . lang('Up To') . ':</div>
                                                                ' . $liveform->output_field(array('type'=>'text', 'id'=>'total_recurrence_number', 'name'=>'total_recurrence_number', 'aria-label'=>lang('Up To'), 'size'=>'5', 'maxlength'=>$repeat_number_maxlength, 'class' => 'form-control text-end', 'inputmode'=>'numeric', 'data-inputmask-alias'=>'integer', 'data-inputmask-allowminus'=>'false')) . ' 
                                                                ' . $liveform->output_field(array('type'=>'select', 'id'=>'recurrence_type', 'name'=>'recurrence_type', 'aria-label'=>lang('Repeat'), 'class' => 'form-control', 'options'=>$recurrence_type_options, 'onchange'=>'change_calendar_event_recurrence_type()')) . '
                                                            </div>
                                                        </div>
                                                        <div class="col-12 my-3" id="recurrence_days_of_the_week_row"' . $output_recurrence_days_of_the_week_row_style . '>
                                                            <fieldset>
                                                                <legend class="form-label fs-md">' . lang('On') . '</legend>
                                                            <div class="row row-cols-1 sm:row-cols-2 md:row-cols-3 lg:row-cols-auto">
                                                                <div class="col">
                                                                    <div class="form-field">
                                                                    ' . $liveform->output_field(array(
                                                                        'type' => 'checkbox',
                                                                        'id' => 'recurrence_day_mon',
                                                                        'name' => 'recurrence_day_mon',
                                                                        'value' => '1',
                                                                        'class' => 'check')) . '
                                                                        <label class="" for="recurrence_day_mon">' . lang('Monday') . '</label>
                                                                    </div>
                                                                </div>
                                                                <div class="col">
                                                                    <div class="form-field">
                                                                    ' . $liveform->output_field(array(
                                                                        'type' => 'checkbox',
                                                                        'id' => 'recurrence_day_tue',
                                                                        'name' => 'recurrence_day_tue',
                                                                        'value' => '1',
                                                                        'class' => 'check')) . '
                                                                        <label class="" for="recurrence_day_tue">' . lang('Tuesday') . '</label>
                                                                    </div>
                                                                </div>
                                                                <div class="col">
                                                                    <div class="form-field">
                                                                    ' . $liveform->output_field(array(
                                                                        'type' => 'checkbox',
                                                                        'id' => 'recurrence_day_wed',
                                                                        'name' => 'recurrence_day_wed',
                                                                        'value' => '1',
                                                                        'class' => 'check')) . '
                                                                        <label class="" for="recurrence_day_wed">' . lang('Wednesday') . '</label>
                                                                    </div>
                                                                </div>
                                                                <div class="col">
                                                                    <div class="form-field">
                                                                    ' . $liveform->output_field(array(
                                                                        'type' => 'checkbox',
                                                                        'id' => 'recurrence_day_thu',
                                                                        'name' => 'recurrence_day_thu',
                                                                        'value' => '1',
                                                                        'class' => 'check')) . '
                                                                        <label class="" for="recurrence_day_thu">' . lang('Thursday') . '</label>
                                                                    </div>
                                                                </div>
                                                                <div class="col">
                                                                    <div class="form-field">
                                                                    ' . $liveform->output_field(array(
                                                                        'type' => 'checkbox',
                                                                        'id' => 'recurrence_day_fri',
                                                                        'name' => 'recurrence_day_fri',
                                                                        'value' => '1',
                                                                        'class' => 'check')) . '
                                                                        <label class="" for="recurrence_day_fri">' . lang('Friday') . '</label>
                                                                    </div>
                                                                </div>
                                                                <div class="col">
                                                                    <div class="form-field">
                                                                    ' . $liveform->output_field(array(
                                                                        'type' => 'checkbox',
                                                                        'id' => 'recurrence_day_sat',
                                                                        'name' => 'recurrence_day_sat',
                                                                        'value' => '1',
                                                                        'class' => 'check')) . '
                                                                        <label class="" for="recurrence_day_sat">' . lang('Saturday') . '</label>
                                                                    </div>
                                                                </div>
                                                                <div class="col">
                                                                    <div class="form-field">
                                                                        ' . $liveform->output_field(array(
                                                                            'type' => 'checkbox',
                                                                            'id' => 'recurrence_day_sun',
                                                                            'name' => 'recurrence_day_sun',
                                                                            'value' => '1',
                                                                            'class' => 'check')) . '
                                                                        <label class="" for="recurrence_day_sun">' . lang('Sunday') . '</label>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            </fieldset>
                                                        </div>
                                                        <div class="col-12 my-5" id="recurrence_month_type_row"' . $output_recurrence_month_type_row_style . '>
                                                            <fieldset>
                                                                <legend class="form-label fs-md">' . lang('By') . '</legend>
                                                            <div class="form-field">
                                                                ' . $liveform->output_field(array('type' => 'radio', 'id' => 'recurrence_month_type_day_of_the_month', 'name' => 'recurrence_month_type', 'value' => 'day_of_the_month', 'checked' => 'checked', 'class' => 'radio')) . '
                                                                <label class="" for="recurrence_month_type_day_of_the_month">' . lang('Day of the Month (e.g. 15th)') . '</label> 
                                                            </div>
                                                            <div class="form-field">
                                                                ' . $liveform->output_field(array('type' => 'radio', 'id' => 'recurrence_month_type_day_of_the_week', 'name' => 'recurrence_month_type', 'value' => 'day_of_the_week', 'class' => 'radio')) . '
                                                                <label class="" for="recurrence_month_type_day_of_the_week">' . lang('Day of the Week (e.g. second Sunday)') . '</label>
                                                            </div>
                                                            </fieldset>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Event Location(s)') . '
                                </h2>
                                <div class="card-body">
                                    <div class="row">
                                        ' . $output_locations . '
                                    </div>
                                </div>
                            </div>
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Reservations') . '
                                </h2>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-12 my-3">
                                            <div class="form-field">
                                                <div class="switch">' . $liveform->output_field(array('type' => 'checkbox', 'id' => 'reservations', 'name' => 'reservations', 'value' => '1', 'class' => 'collapse-switcher no-bs', 'onclick' => 'toggle_calendar_event_recurrence()', 'data-bs-target'=>'#show_or_hide_reservations_row')) . '</div>
                                                <label class="" for="reservations">' . lang('Accept Reservations') . '</label>
                                            </div>
                                            <div class="collapse popover  fade bs-popover-bottom p-0 mb-3" id="show_or_hide_reservations_row">
                                                <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                                                <div class="popover-body">
                                                    <div class="row">
                                                        <div class="col-12 my-3" id="separate_reservations_row" style="display: none">' . pg_calendar_event_form_separate_field($liveform, $edit, $separate_reservations_locked) . '
                                                        </div>
                                                        <div class="col-12 my-3">
                                                            <div class="form-field">
                                                                <div class="switch">' . $liveform->output_field(array('type' => 'checkbox', 'id' => 'limit_reservations', 'name' => 'limit_reservations', 'value' => '1', 'class' => 'collapse-switcher no-bs', 'data-bs-target'=>'#show_or_hide_limit_reservations')) . '</div>
                                                                <label class="" for="limit_reservations">' . lang('Limit Reservations') . '</label>
                                                            </div>
                                                            <div class="collapse popover  fade bs-popover-bottom p-0 mb-3" id="show_or_hide_limit_reservations">
                                                                <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                                                                <div class="popover-body">
                                                                    <div class="row">
                                                                        <div class="col-12 md:col-3 my-3" id="number_of_initial_spots_row" style="display:' . $number_of_initial_spots_row_display . ';">
                                                                            <label class="form-label" for="number_of_initial_spots">' . lang('Number Of Initial Spots') . '</label>
                                                                            ' . $liveform->output_field(array('type'=>'text', 'id'=>'number_of_initial_spots', 'name'=>'number_of_initial_spots', 'size'=>'3', 'maxlength'=>'9', 'class' => 'form-control text-end', 'inputmode'=>'numeric', 'data-inputmask-alias'=>'integer', 'data-inputmask-allowminus'=>'false')) . '
                                                                        </div> ' . $output_number_of_remaining_spots_row . '
                                                                        <div class="col-12 my-3">
                                                                            <label class="form-label" for="no_remaining_spots_message">' . lang('No Longer Available Message') . '</label>
                                                                            ' . $liveform->output_field(array('type'=>'textarea', 'id'=>'no_remaining_spots_message', 'name'=>'no_remaining_spots_message', 'class'=>'form-control')) . '
                                                                        </div> 
                                                                    </div> 
                                                                </div> 
                                                            </div> 
                                                        </div> 
                                                        ' . pg_calendar_event_form_close_html($liveform) . '
                                                        <div class="col-12 my-3">
                                                            <label for="reserve_button_label" class="form-label">' . lang('Reserve Button Label') . '</label>
                                                            ' . $liveform->output_field(array('type'=>'text', 'name'=>'reserve_button_label', 'id'=>'reserve_button_label', 'class'=>'form-control', 'maxlength'=>'50', 'aria-required'=>'true')) . '
                                                        </div>
                                                        <div class="col-12 my-3">
                                                            ' . pg_calendar_event_form_kinds_html($liveform, $user, $stored_product_id, $product_id, $calendar_event_id) . $output_product_shop_off . '
                                                        </div>
                                                        <div class="col-12 md:col-6 my-3">
                                                            <label for="next_page_id" class="form-label">' . lang('Next Page') . '</label>
                                                            ' . pg_picker_field('page', 'next_page_id', $liveform->get_field_value('next_page_id'), array('aria_required' => true, 'describedby' => 'next_page_id_help')) . pg_picker_script() . '
                                                            <div class="form-text" id="next_page_id_help">' . lang('The visitor goes to this page after pressing the button: the shopping cart, as a rule.') . '</div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-12 lg:col-4 2xl:col-3 order-2">
                            <!-- 3.3rem: the fixed control panel header covers the top of the window. -->
                            <div class="position-sticky" style="top:3.3rem;">
                                <div class="card mb-7">
                                    <h2 class="card-header bg-reset border-0 pg-title-section">
                                        ' . lang('Event Calendar(s)') . '
                                    </h2>
                                    <div class="card-body">
                                        <div class="row">
                                            ' . $output_publish_rows . $output_event_place . '
                                            <div class="col-12 my-3">
                                                <h3 class="pg-group-label" id="multiselect-checkbox-checker-1_title">' . lang('Post to any of my Calendars') . '<span class="pg-required-marker fg-danger ms-1" aria-hidden="true">*</span></h3>
                                                ' . $output_calendar_list . '
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <script>toggle_calendar_event_recurrence();</script>
';
}
