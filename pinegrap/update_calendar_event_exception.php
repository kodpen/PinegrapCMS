<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
include_once('liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');
$user = validate_user();
validate_calendars_access($user);

validate_token_field();

// The calendar's Remove and Unremove links pass all three; anything else
// (a missing id, an unknown action) gets an error screen, not a warning and
// a blank page.
$request = pg_calendar_event_exception_request($_GET);

if ($request === null) {
    output_error(lang('Record not found.'));
}

$action = $request['action'];
$calendar_event_id = $request['calendar_event_id'];
$recurrence_number = $request['recurrence_number'];

// Make sure that the user should be able to update a calendar exception before any data is processed.
if (validate_calendar_event_access($calendar_event_id) == false) {
    log_activity(lang('access denied to edit calendar event exception because user does not have access to calendar that the calendar event is in'), $_SESSION['sessionusername']);
    output_error(lang('Access denied.'));
}

$result = db_q("SELECT published, recurrence, recurrence_number FROM calendar_events WHERE id = ?", array((string) $calendar_event_id)) or output_error('Query failed.');
$event = mysqli_fetch_assoc($result);

// Only an instance the repeating event has can be removed or unremoved.
if (!$event || !pg_calendar_event_exception_number_ok($recurrence_number, $event['recurrence'], $event['recurrence_number'])) {
    output_error(lang('Record not found.'));
}

// if user is a basic user and user does not have access to publish calendar events then check if calendar event is published
// in order to check if the user should be able to edit exceptions for this calendar event
if (($user['role'] == 3) && ($user['publish_calendar_events'] == FALSE)) {
    // if the event has been published then log and output error
    if ($event['published'] == '1') {
        log_activity(lang('access denied to edit calendar event exception for a published calendar event because user does not have publish rights to calendar events'), $_SESSION['sessionusername']);
        output_error(lang('Access denied.'));
    }
}

if ($request !== null) {
    // Switch based on the action= passed in the query string
    switch ($action) {
        case 'create':
            // A second click or a reload removes nothing more: the table
            // has no unique key on the pair, so it would hold a second row.
            $result = db_q("SELECT 1 FROM calendar_event_exceptions WHERE (calendar_event_id = ?) AND (recurrence_number = ?) LIMIT 1", array((string) $calendar_event_id, (string) $recurrence_number)) or output_error('Query failed.');

            if (mysqli_num_rows($result) > 0) {
                header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/calendars.php');
                break;
            }

            $places_reserved = pg_calendar_event_places_reserved($calendar_event_id, $recurrence_number);

            // Insert the exception into the database.
            $query =
                "INSERT INTO calendar_event_exceptions (
                    calendar_event_id,
                    recurrence_number) 
                VALUES (
                    ?,
                    ?)";
            $result = db_q($query, array((string) $calendar_event_id, (string) $recurrence_number)) or output_error('Query failed.');
            
            // Send a notice to let the user know the exception was created.
            $liveform = new liveform('calendars');
            $liveform->add_notice(lang('The instance of the repeating event has been removed.'));

            if ($places_reserved > 0) {
                $liveform->add_warning(pg_calendar_event_reserved_text($places_reserved));
            }

            // Redirect back to calendars.php
            header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/calendars.php');
            break;

        case 'delete':
            // Get the start time, end time and recurrence information for the event before we remove it.
            $query = 
                "SELECT 
                    start_time,
                    end_time,
                    recurrence,
                    recurrence_number,
                    recurrence_type,
                    recurrence_day_sun,
                    recurrence_day_mon,
                    recurrence_day_tue,
                    recurrence_day_wed,
                    recurrence_day_thu,
                    recurrence_day_fri,
                    recurrence_day_sat,
                    recurrence_month_type
                FROM calendar_events
                WHERE id = ?";
            $result = db_q($query, array((string) $calendar_event_id)) or output_error('Query failed.');
            $row = mysqli_fetch_assoc($result);
            
            // The stored event, read again below for the instance's window.
            $event_row = $row;
            $start_time = $row['start_time'];
            $end_time = $row['end_time'];
            $recurrence = $row['recurrence'];

            // Get all locations used by the selected event
            $query = 
                "SELECT 
                    calendar_event_location_id
                FROM calendar_events_calendar_event_locations_xref
                WHERE calendar_event_id = ?";
            $result = db_q($query, array((string) $calendar_event_id)) or output_error('Query failed.');
            
            $calendar_event_location_ids = array();
            
            while ($row = mysqli_fetch_assoc($result)) {
                $calendar_event_location_ids[] = ['calendar_event_location_id' => $row['calendar_event_location_id']];
            }
            
            // A repeating event's instance is checked from its own start to
            // its own end: an overnight or multi-day instance ends on a later
            // day than it starts.
            if ($recurrence == 1) {
                list($event_start_date_and_time, $event_end_date_and_time) = pg_calendar_event_exception_unremove_window($event_row, $recurrence_number);

                foreach ($calendar_event_location_ids as $calendar_event_location_id) {
                    // Check the availability for each location based on the start time and end time of the event.
                    $check_availability = check_calendar_event_location_availability($calendar_event_location_id['calendar_event_location_id'], $event_start_date_and_time, $event_end_date_and_time, $calendar_event_id);
                    // If the availability check was not available, then display an error.
                    if ($check_availability != 'available') {
                        // If the user does not have access to the calendar event that caused the error, do not print out the event name.
                        if (validate_calendar_event_access($check_availability) == false) {
                            $existing_calendar_name_statement = lang('there is another event');
                        } else {
                            // Query the database for the calendar event name that is using the location.
                            $query =
                                "SELECT name
                                FROM calendar_events
                                WHERE id = ?";
                            $result = db_q($query, array((string) $check_availability)) or output_error('Query failed.');
                            $row = mysqli_fetch_assoc($result);
                            
                            $existing_calendar_name_statement = lang(array('string' => 'the event "{var:1}" is', 'vars' => h($row['name'])));
                        }
                        // Mark the error
                        $liveform = new liveform('calendars');
                        $liveform->mark_error('', lang(array('string' => 'The instance of the repeating event could not be unremoved because {var:1} using the same location during the same time.', 'vars' => $existing_calendar_name_statement)));
                        
                        header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/calendars.php');
                        exit();
                        break;
                    }
                }
            // Else, the event was not a recurring event.
            } else {
                foreach ($calendar_event_location_ids as $calendar_event_location_id) {
                    // Check the availability for each location
                    $check_availability = check_calendar_event_location_availability($calendar_event_location_id['calendar_event_location_id'],$start_time,$end_time,$calendar_event_id);
                    // If the room is not available, display an error to the user
                    if ($check_availability != 'available') {
                        // Check if the user has access to the calendar event, so we can display the name.
                        // If the user does nto have access, do not show the name.
                        if (validate_calendar_event_access($check_availability) == false) {
                            $existing_calendar_name_statement = lang('there is another event');
                        } else {
                            // Query the name of the event so that we can display it to the user.
                            $query =
                                "SELECT name
                                FROM calendar_events
                                WHERE id = ?";
                            $result = db_q($query, array((string) $check_availability)) or output_error('Query failed.');
                            $row = mysqli_fetch_assoc($result);
                            
                            $existing_calendar_name_statement = lang(array('string' => 'the event "{var:1}" is', 'vars' => h($row['name'])));
                        }
                        // Finally, display the error.
                        $liveform = new liveform('calendars');
                        $liveform->mark_error('', lang(array('string' => 'The instance of the repeating event could not be unremoved because {var:1} using the same location during the same time.', 'vars' => $existing_calendar_name_statement)));

                        header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/calendars.php');
                        exit();
                    }
                }
            }
            
            // If there was nothing that stopped us yet, delete the calendar event exception.
            $query =
                "DELETE FROM calendar_event_exceptions 
                WHERE 
                    (calendar_event_id = ?)
                    AND (recurrence_number = ?)";
            $result = db_q($query, array((string) $calendar_event_id, (string) $recurrence_number)) or output_error('Query failed.');
            
            // Mark a notice so that the user knows we did something with the selected event.
            $liveform = new liveform('calendars');
            $liveform->add_notice(lang('The instance of the repeating event has been unremoved.'));
            
            header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/calendars.php');
            
            break;
    }
}
?>