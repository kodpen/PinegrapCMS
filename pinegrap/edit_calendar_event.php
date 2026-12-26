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
require_once(PG_FUNCTIONS_DIR . '/includes/forms/calendar_event_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_notice.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_back.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_waits.php');
$user = validate_user();
validate_calendars_access($user);

// Stop early when the screen is opened without an existing record (stale
// link, hand-typed URL, row deleted meanwhile): a "not found" screen instead
// of a half-empty form and PHP notices from the unchecked row below.
$id = is_scalar($_REQUEST['id'] ?? null) ? (int) $_REQUEST['id'] : 0;
if (($id < 1) || ((int) db_value("SELECT COUNT(*) FROM calendar_events WHERE id = '" . $id . "'") < 1)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

// The recurring instance being edited: the edit button on a calendar event
// page adds ?recurrence_number=N and the form posts it back. Opened from the
// calendars list it is not given, so it stays empty; an array counts as not
// given. Any other value is read as a number, the same way the calendar
// event page reads it.
pg_request_single_values(array('recurrence_number'));

$requested_recurrence_number = '';

if (isset($_GET['recurrence_number']) && ($_GET['recurrence_number'] !== '')) {
    $requested_recurrence_number = (string) max(0, (int) $_GET['recurrence_number']);
}

// if user does not have access to calendar event, then output error
if (validate_calendar_event_access($_REQUEST['id']) == false) {
    log_activity(lang('access denied to edit calendar event because user does not have access to calendar that the calendar event is in'), $_SESSION['sessionusername']);
    output_error(lang('Access denied.'));
}

// if user is a basic user and user does not have access to publish calendar events then check if calendar event is published
// in order to check if the user should be able to edit this calendar event
if (($user['role'] == 3) && ($user['publish_calendar_events'] == FALSE)) {
    // check to see if the calendar event has been published
    $query = "SELECT published FROM calendar_events WHERE id = ?";
    $result = db_q($query, array((string) $_REQUEST['id'])) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);
    
    // if the event has been published then log and output error
    if ($row['published'] == '1') {
        log_activity(lang('access denied to edit published calendar event because user does not have publish rights to calendar events'), $_SESSION['sessionusername']);
        output_error(lang('Access denied.'));
    }
}

// Opening the event reads its bell row for the person who opened it.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');
pg_notification_record_opened('calendar_event', $id, $user);

include_once('liveform.class.php');
$liveform = new liveform('edit_calendar_event', $_REQUEST['id']);

// if the form has not been submitted
if (!$_POST) {
    // Every calendar and location, for the checkboxes and to tick the event's own.
    $choices = pg_calendar_event_form_choices();
    $calendars = $choices['calendars'];
    $calendar_event_locations = $choices['calendar_event_locations'];
    
    // if edit calendar event screen has not been submitted already, pre-populate fields with data
    if ($liveform->field_in_session('name') == FALSE) {
        // get calendar event data
        $query =
            "SELECT
                name,
                published,
                unpublish_days,
                short_description,
                full_description,
                notes,
                all_day,
                start_time,
                end_time,
                show_start_time,
                show_end_time,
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
                recurrence_month_type,
                location,
                reservations,
                separate_reservations,
                limit_reservations,
                number_of_initial_spots,
                no_remaining_spots_message,
                reserve_button_label,
                product_id,
                next_page_id
            FROM calendar_events
            WHERE id = ?";
        $result = db_q($query, array((string) $_GET['id'])) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);
        
        $liveform->assign_field_value('name', $row['name']);
        $liveform->assign_field_value('published', $row['published']);
        $liveform->assign_field_value('published_was', ((string) $row['published'] === '1') ? '1' : '0');
        $liveform->assign_field_value('unpublish_days', $row['unpublish_days']);
        $liveform->assign_field_value('short_description', $row['short_description']);
        $liveform->assign_field_value('full_description', prepare_rich_text_editor_content_for_output($row['full_description']));
        $liveform->assign_field_value('notes', prepare_rich_text_editor_content_for_output($row['notes']));
        $liveform->assign_field_value('all_day', $row['all_day']);
        $liveform->assign_field_value('start_time', prepare_form_data_for_output($row['start_time'], 'date and time', $prepare_for_html = false));
        $liveform->assign_field_value('end_time', prepare_form_data_for_output($row['end_time'], 'date and time', $prepare_for_html = false));
        $liveform->assign_field_value('show_start_time', $row['show_start_time']);
        $liveform->assign_field_value('show_end_time', $row['show_end_time']);
        $liveform->assign_field_value('recurrence', $row['recurrence']);

        // If the recurrence number is 0, then set a default value of 1.
        if ($row['recurrence_number'] == 0) {
            $liveform->assign_field_value('total_recurrence_number', 1);
        } else {
            $liveform->assign_field_value('total_recurrence_number', $row['recurrence_number']);
        }

        $liveform->assign_field_value('recurrence_type', $row['recurrence_type']);
        $liveform->assign_field_value('recurrence_day_sun', $row['recurrence_day_sun']);
        $liveform->assign_field_value('recurrence_day_mon', $row['recurrence_day_mon']);
        $liveform->assign_field_value('recurrence_day_tue', $row['recurrence_day_tue']);
        $liveform->assign_field_value('recurrence_day_wed', $row['recurrence_day_wed']);
        $liveform->assign_field_value('recurrence_day_thu', $row['recurrence_day_thu']);
        $liveform->assign_field_value('recurrence_day_fri', $row['recurrence_day_fri']);
        $liveform->assign_field_value('recurrence_day_sat', $row['recurrence_day_sat']);
        $liveform->assign_field_value('recurrence_month_type', $row['recurrence_month_type']);
        $liveform->assign_field_value('location', $row['location']);
        $liveform->assign_field_value('reservations', $row['reservations']);
        $liveform->assign_field_value('separate_reservations', $row['separate_reservations']);
        $liveform->assign_field_value('limit_reservations', $row['limit_reservations']);
        $liveform->assign_field_value('number_of_initial_spots', $row['number_of_initial_spots']);
        $liveform->assign_field_value('no_remaining_spots_message', prepare_rich_text_editor_content_for_output($row['no_remaining_spots_message']));
        $liveform->assign_field_value('reserve_button_label', $row['reserve_button_label']);
        $liveform->assign_field_value('product_id', $row['product_id']);
        $liveform->assign_field_value('next_page_id', $row['next_page_id']);
        pg_calendar_event_form_kinds_fill($liveform, (int) $_GET['id']);
        
        // get all calendars that this event is in
        $query =
            "SELECT calendar_id
            FROM calendar_events_calendars_xref
            WHERE calendar_event_id = ?";
        $result = db_q($query, array((string) $_GET['id'])) or output_error('Query failed.');
        
        $selected_calendars = array();
        
        // loop through all selected calendars in order to build array
        while ($row = mysqli_fetch_assoc($result)) {
            $selected_calendars[] = $row['calendar_id'];
        }
        
        // loop through all calendars in order to prepare to check selected calendars
        foreach ($calendars as $calendar) {
            // if user has access to calendar and calendar event is in this calendar, then prepare to check calendar checkbox
            if ((validate_calendar_access($calendar['id']) == true) && (in_array($calendar['id'], $selected_calendars) == true)) {
                $liveform->assign_field_value('calendar_' . $calendar['id'], 1);
            }
        }
        
        // get all calendars event locations that this event is at
        $query =
            "SELECT calendar_event_location_id
            FROM calendar_events_calendar_event_locations_xref
            WHERE calendar_event_id = ?";
        $result = db_q($query, array((string) $_GET['id'])) or output_error('Query failed.');
        
        $selected_calendar_event_locations = array();
        
        // loop through all selected calendar event locations in order to build array
        while ($row = mysqli_fetch_assoc($result)) {
            $selected_calendar_event_locations[] = $row['calendar_event_location_id'];
        }
        
        // loop through all calendar event locations in order to prepare to check selected calendar event locations
        foreach ($calendar_event_locations as $calendar_event_location) {
            // if calendar event is at this location, then prepare to check calendar checkbox
            if (in_array($calendar_event_location['id'], $selected_calendar_event_locations) == true) {
                $liveform->assign_field_value('calendar_event_location_' . $calendar_event_location['id'], 1);
            }
        }
        
        // if the event repeats and reservations are separated for each recurring instance then prepare to look for remaining spots for this recurrence number
        if (($liveform->get_field_value('recurrence') == 1) && ($liveform->get_field_value('separate_reservations') == 1)) {
            $recurrence_number = $requested_recurrence_number;
            
        // else reservations are not separated for each recurring instance so look for remaining spots for the 0 recurrence number
        } else {
            $recurrence_number = 0;
        }
        
        // get number of remaining spots for this calendar event and recurrence number
        $query =
            "SELECT number_of_remaining_spots
            FROM remaining_reservation_spots
            WHERE
                (calendar_event_id = ?)
                AND (recurrence_number = ?)";
        $result = db_q($query, array((string) $_GET['id'], (string) $recurrence_number)) or output_error('Query failed.');
        
        // if a remaining spots record was found then use it to populate the remaining spots
        if (mysqli_num_rows($result) > 0) {
            $row = mysqli_fetch_assoc($result);
            $liveform->assign_field_value('number_of_remaining_spots', $row['number_of_remaining_spots']);
            $liveform->assign_field_value('number_of_remaining_spots_was', (string) $row['number_of_remaining_spots']);
            
        // else a remaining spots record was not found, so use initial spots
        } else {
            $liveform->assign_field_value('number_of_remaining_spots', $liveform->get_field_value('number_of_initial_spots'));
            $liveform->assign_field_value('number_of_remaining_spots_was', (string) $liveform->get_field_value('number_of_initial_spots'));
        }
    }

    // Where it was talked about in the workspace, and the tasks about it.
    $output_workspace_button = '';

    if (defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
        $output_workspace_button = ws_record_button($user, 'calendar_event', (int) $_GET['id'], (string) db_value("SELECT name FROM calendar_events WHERE id = '" . (int) $_GET['id'] . "'"), 'btn btn-sm btn-text theme-secondary');
    }

    // The record this screen shows, named to the top bar's "Ask the assistant".
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
    pg_assistant_panel_subject('calendar_event', $_GET['id'] ?? 0);

    // Staff choose in the Delete question whether those who reserved are told.
    $places_reserved = pg_calendar_event_places_reserved($id);
    $delete_question = lang(array('string'=>'WARNING: This {var:1} will be permanently deleted.','vars'=>array(lang('event'))));
    $output_delete_notice = ($places_reserved > 0)
        ? ' data-confirm-check-name="notify_reserved_delete" data-confirm-check-label="' . h(lang('Notify the people who reserved')) . '" data-confirm-check-content="' . h($delete_question . ' ' . pg_calendar_event_reserved_text($places_reserved, true, pg_calendar_event_texts_on())) . '"'
        : '';

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_check_in.php');

    // Who reserved the date and who came.
    $check_in_url = pg_check_in_event_link($id, $requested_recurrence_number);
    $output_check_in_button = ($check_in_url !== '')
        ? '<a class="pg-button pg-button-ghost" href="' . h($check_in_url) . '"><i class="bi bi-person-check" aria-hidden="true"></i>' . lang('Guests and check-in') . '</a>'
        : '';

    print
     
    pg_page_shell(
        array(
            'title'=> lang(array('string'=>'Edit {var:1}','vars'=>lang('Event'))),
            'extra classes'=>'calendar pg-measure-edit',
            'icon'=>'calendar', 
            'heading'=> lang(array('string'=>'Edit {var:1}','vars'=>lang('Event'))),
            'heading_description' => lang('View, edit, or publish this calendar event.'),
            'cancel'=>array('enable'=>'true','url'=>pg_send_to_url('calendars.php')),
        
            'breadcrumb' => array(array('label' => lang('Calendars'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_calendars.php'), array('label' => lang('View Calendars'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/calendars.php'), array('label' => lang(array('string'=>'Edit {var:1}','vars'=>lang('Event'))))),
        )
    ) . '
<main id="content" class="container-fluid">
    ' . pg_screen_toolbar(array(
        'secondary' => array(
            '<a class="btn btn-sm btn-text theme-secondary" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/duplicate_calendar_event.php?id=' . h(escape_javascript($_GET['id'])) . get_token_query_string_field() . '"><i class="bi bi-copy me-1" aria-hidden="true"></i>' . lang('Duplicate') . '</a>',
            $output_workspace_button,
            $output_check_in_button,
        ),
    )) . '
    ' . get_date_time_picker_format() . '
    ' . get_wysiwyg_editor_code(array('full_description', 'notes', 'no_remaining_spots_message')) . '
    ' . $liveform->output_errors() . '
    ' . $liveform->output_notices() . '
    <form name="form" action="edit_calendar_event.php" method="post">
        ' . get_token_field() . '
        <input type="hidden" name="id" value="' . h($_GET['id']) . '" />
        ' . $liveform->output_field(array('type'=>'hidden', 'name'=>'send_to', 'value'=>($_GET['send_to'] ?? ''))) . '
        ' . $liveform->output_field(array('type'=>'hidden', 'name'=>'recurrence_number', 'value'=>$requested_recurrence_number)) . '
        ' . $liveform->output_field(array('type'=>'hidden', 'name'=>'number_of_remaining_spots_was')) . '
        ' . $liveform->output_field(array('type'=>'hidden', 'name'=>'published_was')) . '
        <div class="row">
            ' . pg_calendar_event_form_cards($liveform, $user, $calendars, $calendar_event_locations, $id) . '
            <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                    <div class="container">
                        <div class="btn-group flex-wrap justify-content-center">
                            ' . pg_save_bar_return_button() . '
                            <button type="submit" name="submit_delete" value="Delete" formnovalidate class="btn my-1 btn-solid theme-danger" data-confirm-content="' . h(trim($delete_question . ' ' . pg_calendar_event_reserved_text($places_reserved))) . '"' . $output_delete_notice . '><span class="material-icons me-3">delete</span><span class="pg-btn-label">' . lang(array('string'=>'Delete') ) . '</span></button>
                            <button type="submit" id="submit_save" name="submit_save" value="Save" class="btn my-1 btn-solid theme-success"><span class="material-icons me-3">save</span><span class="pg-btn-label">' . lang(array('string'=>'Save') ) . '</span></button>
                        </div>
                    </div>
                </nav>
            </div>
        </div>
    </form>
</main>' .
    output_footer();
    
    $liveform->remove_form();

// else the form has been submitted
} else {
    validate_token_field();
    
    $liveform->add_fields_to_session();
    
    // if calendar event was selected for delete
    if ($liveform->get_field_value('submit_delete') == 'Delete') {
        // get calendar event name for log
        $query = "SELECT name FROM calendar_events WHERE id = ?";
        $result = db_q($query, array((string) $liveform->get_field_value('id'))) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);
        $calendar_event_name = $row['name'];

        // Those who reserved, read while the event is still there.
        $reserved_before = pg_calendar_event_notice_before($liveform->get_field_value('id'), $liveform->get_field_value('notify_reserved_delete') == 1);
        $reserved_orders = pg_calendar_event_orders_reserved($liveform->get_field_value('id'));
        
        // delete calendar event
        $query = "DELETE FROM calendar_events WHERE id = ?";
        $result = db_q($query, array((string) $liveform->get_field_value('id'))) or output_error('Query failed.');
        
        // delete calendar event exceptions if any exist
        $query = "DELETE FROM calendar_event_exceptions WHERE calendar_event_id = ?";
        $result = db_q($query, array((string) $liveform->get_field_value('id'))) or output_error('Query failed.');
        
        // delete calendar event cross reference if any exist
        $query = "DELETE FROM calendar_events_calendars_xref WHERE calendar_event_id = ?";
        $result = db_q($query, array((string) $liveform->get_field_value('id'))) or output_error('Query failed.');
        
        // delete calendar event & calendar event locations cross reference if any exist
        $query = "DELETE FROM calendar_events_calendar_event_locations_xref WHERE calendar_event_id = ?";
        $result = db_q($query, array((string) $liveform->get_field_value('id'))) or output_error('Query failed.');
        
        // delete remaining spots data if any exists
        $query = "DELETE FROM remaining_reservation_spots WHERE calendar_event_id = ?";
        $result = db_q($query, array((string) $liveform->get_field_value('id'))) or output_error('Query failed.');

        pg_event_ticket_kinds_forget_event($liveform->get_field_value('id'));

        // The event's waiting list goes with it.
        pg_stock_notify_forget_event($liveform->get_field_value('id'));

        // So do the people kept of its cancelled dates and its line in the bell.
        pg_calendar_event_back_forget($liveform->get_field_value('id'));
        pg_calendar_event_waits_saved($liveform->get_field_value('id'), $user);

        log_activity(lang(array('string'=>'{var:1} ({var:2}) was deleted','vars'=>array(lang('event'), $calendar_event_name) )), $_SESSION['sessionusername']);
        $reserved_words = pg_calendar_event_notice_words(0, true, true, pg_calendar_event_notice_send($reserved_before, $_SESSION['sessionusername']));
        $liveform->remove_form();
        $liveform_calendars = new liveform('calendars');
        $liveform_calendars->add_notice(lang(array('string'=>'{var:1} was deleted successfully','vars'=>lang('Event') )));
        pg_calendar_event_notice_show($liveform_calendars, $reserved_words, $user);
        $reserved_orders_text = pg_calendar_event_orders_kept($calendar_event_name, $reserved_orders, $_SESSION['sessionusername']);

        if ($reserved_orders_text !== '') {
            $liveform_calendars->add_warning(h($reserved_orders_text));
        }

        header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/calendars.php');
        
        
        
    // else calendar event was not selected for delete
    } else {
        
        $checked = pg_calendar_event_form_validate($liveform, $liveform->get_field_value('id'));
        $start_time = $checked['start_time'];
        $end_time = $checked['end_time'];
        $calendars = $checked['calendars'];
        $calendar_event_locations = $checked['calendar_event_locations'];

        pg_calendar_event_form_separate_check($liveform, $liveform->get_field_value('id'));

        // Remaining Spots is written only when it was changed on this screen,
        // and only over the value the screen opened with: a reservation takes
        // spots off while the screen is open. When checkout moved it meanwhile
        // nothing is saved and the field says what it is now.
        $spots_decision = '';

        if (
            ($liveform->check_form_errors() == false)
            && ($liveform->get_field_value('reservations') == 1)
            && ($liveform->get_field_value('limit_reservations') == 1)
        ) {
            $spots_recurrence_number = 0;

            if (($liveform->get_field_value('recurrence') != 0) && ($liveform->get_field_value('separate_reservations') != 0)) {
                $spots_recurrence_number = (int) $liveform->get_field_value('recurrence_number');
            }

            $spots_now = pg_calendar_event_stored_spots($liveform->get_field_value('id'), $spots_recurrence_number);
            $spots_decision = pg_calendar_event_spots_decision(
                $liveform->get_field_value('number_of_remaining_spots'),
                $liveform->get_field_value('number_of_remaining_spots_was'),
                $spots_now);

            if ($spots_decision === 'stale') {
                $liveform->assign_field_value('number_of_remaining_spots_was', (string) $spots_now);
                $liveform->mark_error('number_of_remaining_spots', lang(array(
                    'string' => 'The remaining spots of this event changed while the screen was open: it is now {var:1}. Check them and save again.',
                    'vars'   => (string) $spots_now)));
            }
        }

        // if there is an error, forward user back to edit calendar event screen
        if ($liveform->check_form_errors() == true) {
            $query_string_recurrence_number = '';
            
            // if there is a recurrence number, then add recurrence number to query string
            if ($liveform->get_field_value('recurrence_number') != '') {
                $query_string_recurrence_number = '&recurrence_number=' . $liveform->get_field_value('recurrence_number');
            }
            
            $query_string_send_to = '';
            
            // if there is a send to, then add send to to query string
            if ($liveform->get_field_value('send_to') != '') {
                $query_string_send_to = '&send_to=' . urlencode($liveform->get_field_value('send_to'));
            }
            
            header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/edit_calendar_event.php?id=' . $liveform->get_field_value('id') . $query_string_recurrence_number . $query_string_send_to);
            exit();
        }

        // The reminders that wait for this event, with the start they were
        // timed from: read before the removed instances are cleared, as a
        // series starts with the first instance left.
        $waiting_messages = pg_calendar_event_messages_waiting($liveform->get_field_value('id'));

        // A removed instance is stored by its number in the series: when the
        // instances move to other days, the numbers would remove other days,
        // so they are cleared. A new clock time keeps them.
        if (pg_calendar_event_form_exceptions_cleared($liveform, $liveform->get_field_value('id'), prepare_form_data_for_input($start_time, 'date and time'))) {
            // delete calendar event exceptions (if any)
            $query = "DELETE FROM calendar_event_exceptions WHERE calendar_event_id = ?";
            $result = db_q($query, array((string) $liveform->get_field_value('id'))) or output_error('Query failed.');
            pg_calendar_event_back_forget($liveform->get_field_value('id'));
        }

        // If recurrence was disabled then set recurrence number to 0,
        // in order to prevent issues with logic that outputs calendar.
        if ($liveform->get_field_value('recurrence') == 0) {
            $liveform->assign_field_value('total_recurrence_number', 0);
        }
        
        // if notes has real content, then use notes content
        if ((strip_tags(escape($liveform->get_field_value('notes'))) != '')
            && (strip_tags(escape($liveform->get_field_value('notes'))) != '&nbsp;')) {
                $notes = prepare_rich_text_editor_content_for_input($liveform->get_field_value('notes'));
                
        // else notes does not have real content, so set to empty string
        } else {
            $notes = '';
        }

        $sql_update_publish_columns = '';
        $publish_values = array();
        
        // If the user has access to publish calendar events then allow
        // publish fields to be updated
        if (($user['role'] < 3) || ($user['publish_calendar_events'] == 'yes')) {
            $sql_update_publish_columns = "unpublish_days = ?,";
            $publish_values = array((string) $liveform->get('unpublish_days'));

            // A switch nobody moved here stays as it is stored now.
            if (!pg_calendar_event_published_kept($liveform->get('published'), $liveform->get('published_was'))) {
                $sql_update_publish_columns .= "
                published = ?,";
                $publish_values[] = (string) $liveform->get('published');
            }
        }
        
        $spots_before = pg_calendar_event_spots_settings($liveform->get_field_value('id'));
        $places_reserved = pg_calendar_event_places_reserved($liveform->get_field_value('id'));
        $when_and_where = pg_calendar_event_when_and_where($liveform->get_field_value('id'));
        $notify_reserved = ($liveform->get_field_value('notify_reserved') == 1);
        $reserved_before = pg_calendar_event_notice_before($liveform->get_field_value('id'), $notify_reserved);

        $kinds_before = pg_calendar_event_form_kinds_stored($liveform->get_field_value('id'));

        // update calendar event
        $query =
            "UPDATE calendar_events
            SET
                name = ?,
                $sql_update_publish_columns
                short_description = ?,
                full_description = ?,
                notes = ?,
                all_day = ?,
                start_time = ?,
                end_time = ?,
                show_start_time = ?,
                show_end_time = ?,
                recurrence = ?,
                recurrence_number = ?,
                recurrence_type = ?,
                recurrence_day_sun = ?,
                recurrence_day_mon = ?,
                recurrence_day_tue = ?,
                recurrence_day_wed = ?,
                recurrence_day_thu = ?,
                recurrence_day_fri = ?,
                recurrence_day_sat = ?,
                recurrence_month_type = ?,
                location = ?,
                reservations = ?,
                separate_reservations = ?,
                limit_reservations = ?,
                number_of_initial_spots = ?,
                no_remaining_spots_message = ?,
                reserve_button_label = ?,
                product_id = ?,
                next_page_id = ?,
                last_modified_user_id = ?,
                last_modified_timestamp = UNIX_TIMESTAMP()
            WHERE id = ?";
        $result = db_q($query, array_merge(
            array((string) $liveform->get_field_value('name')),
            $publish_values,
            array(
                (string) $liveform->get_field_value('short_description'),
                (string) prepare_rich_text_editor_content_for_input($liveform->get_field_value('full_description')),
                (string) $notes,
                (string) $liveform->get_field_value('all_day'),
                (string) prepare_form_data_for_input($start_time, 'date and time'),
                (string) prepare_form_data_for_input($end_time, 'date and time'),
                (string) $liveform->get_field_value('show_start_time'),
                (string) $liveform->get_field_value('show_end_time'),
                (string) $liveform->get_field_value('recurrence'),
                (string) $liveform->get_field_value('total_recurrence_number'),
                (string) $liveform->get_field_value('recurrence_type'),
                (string) $liveform->get_field_value('recurrence_day_sun'),
                (string) $liveform->get_field_value('recurrence_day_mon'),
                (string) $liveform->get_field_value('recurrence_day_tue'),
                (string) $liveform->get_field_value('recurrence_day_wed'),
                (string) $liveform->get_field_value('recurrence_day_thu'),
                (string) $liveform->get_field_value('recurrence_day_fri'),
                (string) $liveform->get_field_value('recurrence_day_sat'),
                (string) $liveform->get_field_value('recurrence_month_type'),
                (string) $liveform->get_field_value('location'),
                (string) $liveform->get_field_value('reservations'),
                (string) $liveform->get_field_value('separate_reservations'),
                (string) $liveform->get_field_value('limit_reservations'),
                (string) $liveform->get_field_value('number_of_initial_spots'),
                (string) prepare_rich_text_editor_content_for_input($liveform->get_field_value('no_remaining_spots_message')),
                (string) $liveform->get_field_value('reserve_button_label'),
                (string) $liveform->get_field_value('product_id'),
                (string) $liveform->get_field_value('next_page_id'),
                (string) $user['id'],
                (string) $liveform->get_field_value('id'))
        )) or output_error('Query failed.');

        pg_calendar_event_form_kinds_save($liveform, $liveform->get_field_value('id'), $kinds_before) or output_error('Query failed.');
        pg_calendar_event_messages_follow($liveform->get_field_value('id'), $waiting_messages);
        
        foreach ($calendars as $calendar) {
            if (validate_calendar_access($calendar['id']) == true) {
                if ($liveform->get_field_value('calendar_' . $calendar['id']) == 1) {
                    // Check to see if the event is already added to the current calendar.
                    $query =
                        "SELECT calendar_event_id
                        FROM calendar_events_calendars_xref
                        WHERE 
                            (calendar_event_id = ?) AND 
                            (calendar_id = ?)";
                    $result = db_q($query, array((string) $liveform->get_field_value('id'), (string) $calendar['id'])) or output_error('Query failed.');
                    
                    if (mysqli_num_rows($result) == 0) {
                        $query =
                            "INSERT INTO calendar_events_calendars_xref (
                                calendar_event_id,
                                calendar_id)
                            VALUES (
                                ?,
                                ?)";
                        $result = db_q($query, array((string) $liveform->get_field_value('id'), (string) $calendar['id'])) or output_error('Query failed.');
                    }
                // Else, the current calendar was not selected for the calendar event, so remove it from the database.
                } else {
                    $query =
                        "DELETE FROM calendar_events_calendars_xref
                        WHERE
                            (calendar_event_id = ?)
                            AND (calendar_id = ?)";
                    $result = db_q($query, array((string) $liveform->get_field_value('id'), (string) $calendar['id'])) or output_error('Query failed.');
                }
            }
        }
        
        // Foreach location
        foreach ($calendar_event_locations as $calendar_event_location) {
            // if a location was selected, add it to the locations xref table.
            if ($liveform->get_field_value('calendar_event_location_' . $calendar_event_location['id']) == 1) {
                // Check to see if the location is already added to the current calendar event
                $query =
                    "SELECT
                        calendar_event_id
                    FROM calendar_events_calendar_event_locations_xref
                    WHERE 
                        (calendar_event_id = ?) AND 
                        (calendar_event_location_id = ?)";
                $result = db_q($query, array((string) $liveform->get_field_value('id'), (string) $calendar_event_location['id'])) or output_error('Query failed.');
                // If not, then add it!
                if (mysqli_num_rows($result) == 0) {
                    $query =
                        "INSERT INTO calendar_events_calendar_event_locations_xref (
                            calendar_event_id,
                            calendar_event_location_id)
                        VALUES (
                            ?,
                            ?)";
                    $result = db_q($query, array((string) $liveform->get_field_value('id'), (string) $calendar_event_location['id'])) or output_error('Query failed.');
                }
            // Else, the location was not selected so remove it if it was previously.
            } else {
                $query =
                    "DELETE FROM calendar_events_calendar_event_locations_xref
                    WHERE
                        (calendar_event_id = ?)
                        AND (calendar_event_location_id = ?)";
                $result = db_q($query, array((string) $liveform->get_field_value('id'), (string) $calendar_event_location['id'])) or output_error('Query failed.');
            }
        }
        
        // Remaining spots are written only when the check above allowed it.
        if ($spots_decision === 'write') {
            // if this is not a recurring event or if separate reservations is disabled, then set recurrence number to 0
            if (
                ($liveform->get_field_value('recurrence') == 0)
                || ($liveform->get_field_value('separate_reservations') == 0)
            ) {
                $liveform->assign_field_value('recurrence_number', 0);
            }
            
            // One row for the date, written under its lock.
            pg_reservation_spots_write($liveform->get_field_value('id'), $liveform->get_field_value('recurrence_number'), 'set', (int) $liveform->get_field_value('number_of_remaining_spots'), (int) $liveform->get_field_value('number_of_initial_spots'));

            // Raised spots free places: those on the date's waiting list are
            // mailed (only with tickets on).
            if ((int) $liveform->get_field_value('number_of_remaining_spots') > (int) $spots_now) {
                pg_stock_notify_event_freed(array(array((int) $liveform->get_field_value('id'), (int) $liveform->get_field_value('recurrence_number'))));
            }

        }

        // The dates already reserved follow a new number of initial spots; the
        // open date keeps the remaining spots typed for it.
        $spots_gained = pg_calendar_event_spots_follow(
            $liveform->get_field_value('id'),
            $spots_before,
            ($spots_decision === 'write') ? (int) $liveform->get_field_value('recurrence_number') : null);

        if ($spots_gained) {
            pg_stock_notify_event_freed(array_map(function ($date) use ($liveform) {
                return array((int) $liveform->get_field_value('id'), $date);
            }, $spots_gained));
        }

        // A changed kind or closing time can open a date others wait for.
        if (pg_calendar_event_form_kinds_stored($liveform->get_field_value('id')) !== $kinds_before) {
            pg_event_ticket_kinds_told($liveform->get_field_value('id'));
        }

        // Those who may publish read in the bell that it waits, or no longer.
        pg_calendar_event_waits_saved($liveform->get_field_value('id'), $user);

        // Translate on save: the event's texts go to the engine.
        pg_tr_owner_auto_saved('calendar_event', (int) $liveform->get_field_value('id'), (int) $user['id']);

        log_activity(lang(array('string'=>'{var:1} ({var:2}) was modified','vars'=>array(lang('Event'), $liveform->get_field_value('name') ) )), $_SESSION['sessionusername']);


        // Those who reserved the event before it moved.
        $reserved_words = pg_calendar_event_notice_words(
            $places_reserved,
            pg_calendar_event_moved($when_and_where, pg_calendar_event_when_and_where($liveform->get_field_value('id'))),
            $notify_reserved,
            pg_calendar_event_notice_send($reserved_before, $_SESSION['sessionusername']));

        // The saved form leaves the session on either way out: left there,
        // the next open showed it instead of the database, and its old
        // number_of_remaining_spots_was refused the next save as stale.
        $send_to = $liveform->get_field_value('send_to');
        $liveform->remove_form();
        $send_to = pg_calendar_event_saved_return($send_to, $reserved_words);

        // if there is a send to, then send user there
        if ($send_to != '') {
            header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($send_to));
            
        // else there is not a send to, so add notice and send user to calendars screen
        } else {
            $liveform_calendars = new liveform('calendars');
           
            $liveform_calendars->add_notice(lang(array('string'=>'{var:1} was edited successfully','vars'=>lang('Event') )));

            pg_calendar_event_notice_show($liveform_calendars, $reserved_words, $user);

            header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/calendars.php');
        }
        
        
    }
}
?>